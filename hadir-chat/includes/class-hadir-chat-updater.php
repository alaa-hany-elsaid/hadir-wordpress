<?php
/**
 * Updates from ota.hadir.chat (the build downloaded from hadir.chat; the
 * WordPress.org build ships without this file and updates from WordPress.org).
 *
 * WordPress 5.8+ asks `update_plugins_ota.hadir.chat` for plugins whose
 * `Update URI` header names that host. This class answers from
 * https://ota.hadir.chat/wordpress/hadir-chat.json, fetched with one plain GET
 * (nothing about the site is sent), cached for six hours, and on any failure
 * cached as "nothing" for an hour: no notice, no nag, the site carries on.
 *
 * The package is checked before WordPress unpacks it: the zip is downloaded
 * here and its SHA-256 must equal the published one, else the update stops.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hadir's own update channel.
 */
final class Hadir_Chat_Updater {

	const HOST        = 'ota.hadir.chat';
	const UPDATE_URI  = 'https://ota.hadir.chat/wordpress/hadir-chat';
	const JSON_URL    = 'https://ota.hadir.chat/wordpress/hadir-chat.json';
	const PREFIX      = 'https://ota.hadir.chat/wordpress/hadir-chat-';
	const SLUG        = 'hadir-chat';
	const TRANSIENT   = 'hadir_chat_update';
	const TTL         = 21600;
	const FAIL_TTL    = 3600;
	const TIMEOUT     = 5;
	const MAX_SECTION = 65536;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'update_plugins_' . self::HOST, array( __CLASS__, 'update' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 4 );
	}

	/**
	 * The published release, checked, or null when it is missing or malformed.
	 * Pure PHP (tests/run-unit.php).
	 *
	 * @param mixed $data The decoded hadir-chat.json.
	 * @return array|null
	 */
	public static function validate( $data ) {
		if ( ! is_array( $data ) ) {
			return null;
		}
		foreach ( array( 'version', 'download_url', 'sha256' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
				return null;
			}
		}
		if ( isset( $data['slug'] ) && self::SLUG !== $data['slug'] ) {
			return null;
		}
		if ( ! preg_match( '/^\d+(\.\d+){1,3}$/', $data['version'] ) ) {
			return null;
		}
		$url = $data['download_url'];
		if ( 0 !== strpos( $url, self::PREFIX ) || ! preg_match( '#^[A-Za-z0-9._-]+\.zip$#', substr( $url, strlen( self::PREFIX ) ) ) ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{64}$/', $data['sha256'] ) ) {
			return null;
		}
		$text     = static function ( $key ) use ( $data ) {
			return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		};
		$sections = array();
		if ( isset( $data['sections'] ) && is_array( $data['sections'] ) ) {
			foreach ( array( 'description', 'changelog' ) as $name ) {
				if ( isset( $data['sections'][ $name ] ) && is_string( $data['sections'][ $name ] ) ) {
					$sections[ $name ] = substr( $data['sections'][ $name ], 0, self::MAX_SECTION );
				}
			}
		}
		return array(
			'name'         => '' !== $text( 'name' ) ? $text( 'name' ) : 'Hadir Chat',
			'version'      => $data['version'],
			'download_url' => $url,
			'sha256'       => strtolower( $data['sha256'] ),
			'requires'     => $text( 'requires' ),
			'requires_php' => $text( 'requires_php' ),
			'tested'       => $text( 'tested' ),
			'last_updated' => $text( 'last_updated' ),
			'homepage'     => 0 === strpos( $text( 'homepage' ), 'https://' ) ? $text( 'homepage' ) : 'https://hadir.chat',
			'sections'     => $sections,
		);
	}

	/**
	 * Whether $release is newer than $installed. Pure PHP.
	 *
	 * @param array|null $release   A validated release.
	 * @param string     $installed The running version.
	 * @return bool
	 */
	public static function newer( $release, $installed ) {
		return is_array( $release ) && version_compare( $release['version'], (string) $installed, '>' );
	}

	/**
	 * The published release (cached), or null.
	 *
	 * @return array|null
	 */
	public static function release() {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return isset( $cached['version'] ) ? $cached : null;
		}
		$response = wp_remote_get(
			self::JSON_URL,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		$release  = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$release = self::validate( json_decode( wp_remote_retrieve_body( $response ), true ) );
		}
		if ( null === $release ) {
			// Silent: try again in an hour.
			set_site_transient( self::TRANSIENT, array( 'failed' => true ), self::FAIL_TTL );
			return null;
		}
		set_site_transient( self::TRANSIENT, $release, self::TTL );
		return $release;
	}

	/**
	 * `update_plugins_ota.hadir.chat`: this plugin's entry for WordPress's
	 * update check. A release no newer than this one is still handed back
	 * (WordPress files it under "no update", which keeps the auto-update
	 * toggle); an older one or a failure leaves $update unchanged.
	 *
	 * @param array|false $update      The entry so far.
	 * @param array       $plugin_data The plugin's headers.
	 * @param string      $plugin_file The plugin's basename.
	 * @param string[]    $locales     Installed locales (unused).
	 * @return array|false
	 */
	public static function update( $update, $plugin_data, $plugin_file, $locales ) {
		unset( $locales );
		if ( plugin_basename( HADIR_CHAT_FILE ) !== $plugin_file ) {
			return $update;
		}
		$release   = self::release();
		$installed = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : HADIR_CHAT_VERSION;
		if ( null === $release || version_compare( $release['version'], (string) $installed, '<' ) ) {
			return $update;
		}
		return array(
			'id'           => self::UPDATE_URI,
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['homepage'],
			'package'      => self::newer( $release, $installed ) ? $release['download_url'] : '',
			'requires'     => $release['requires'],
			'requires_php' => $release['requires_php'],
			'tested'       => $release['tested'],
		);
	}

	/**
	 * `plugins_api`: the "View details" window, from the same file.
	 *
	 * @param false|object|array $result The answer so far.
	 * @param string             $action The plugins_api action.
	 * @param object             $args   Its arguments.
	 * @return false|object|array
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::release();
		if ( null === $release ) {
			return $result;
		}
		$sections = array();
		foreach ( $release['sections'] as $name => $text ) {
			$sections[ $name ] = wp_strip_all_tags( $text ) === $text ? wpautop( esc_html( $text ) ) : wp_kses_post( $text );
		}
		return (object) array(
			'name'          => $release['name'],
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://hadir.chat">Hadir</a>',
			'homepage'      => $release['homepage'],
			'requires'      => $release['requires'],
			'requires_php'  => $release['requires_php'],
			'tested'        => $release['tested'],
			'last_updated'  => $release['last_updated'],
			'download_link' => $release['download_url'],
			'sections'      => $sections,
		);
	}

	/**
	 * `upgrader_pre_download`: Hadir's packages are downloaded here and their
	 * SHA-256 checked against the published one before WordPress unpacks them.
	 * Every other package is left to WordPress.
	 *
	 * @param false|string|WP_Error $reply      The answer so far.
	 * @param string                $package    The package URL.
	 * @param object                $upgrader   The upgrader (unused).
	 * @param array                 $hook_extra Extra arguments (unused).
	 * @return false|string|WP_Error
	 */
	public static function pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader, $hook_extra );
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, self::PREFIX ) ) {
			return $reply;
		}
		$release = self::release();
		if ( null === $release || $package !== $release['download_url'] ) {
			// The published file changed since the check: look again once.
			delete_site_transient( self::TRANSIENT );
			$release = self::release();
		}
		if ( null === $release || $package !== $release['download_url'] ) {
			return self::checksum_error();
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$hash = hash_file( 'sha256', $file );
		if ( ! is_string( $hash ) || ! hash_equals( $release['sha256'], strtolower( $hash ) ) ) {
			wp_delete_file( $file );
			return self::checksum_error();
		}
		return $file;
	}

	/**
	 * The refusal.
	 *
	 * @return WP_Error
	 */
	private static function checksum_error() {
		return new WP_Error( 'hadir_chat_checksum', __( 'The Hadir Chat update did not match its published checksum, so it was not installed.', 'hadir-chat' ) );
	}
}
