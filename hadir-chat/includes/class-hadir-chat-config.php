<?php
/**
 * What this site does, as Hadir decides it.
 *
 * Fetched with the site token and Hadir's signature checked
 * (Hadir_Chat_Api::config), cached for about five minutes, and dropped at once
 * when Hadir pings POST /wp-json/hadir-chat/v1/ping after a change in its
 * dashboard. The ping must carry a valid signature and a timestamp no older
 * than five minutes; it carries no settings itself.
 *
 * Every feature the configuration does not switch on is off: with no
 * connection, an unreachable Hadir or an unsigned answer, the plugin shows
 * nothing and sends nothing. The same holds when Hadir answers that the
 * account's plan does not include the plugin (Hadir_Chat_Api::plan_unavailable):
 * the token is kept and the plugin's page says so.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cached, signed configuration.
 */
final class Hadir_Chat_Config {

	const TRANSIENT = 'hadir_chat_config';
	const TTL       = 300;
	const PING_AGE  = 300;

	/**
	 * The configuration array (cached).
	 *
	 * @return array
	 */
	public static function get() {
		if ( ! Hadir_Chat_Api::connected() ) {
			return array();
		}
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$config = Hadir_Chat_Api::config();
		if ( is_wp_error( $config ) && 'hadir_chat_' . Hadir_Chat_Api::PLAN_ERROR === $config->get_error_code() ) {
			// Not on this plan: the connection stays, everything stops, and the
			// next fetch (after the usual cache time or a ping) may lift it.
			$message = $config->get_error_data();
			update_option( Hadir_Chat_Api::OPTION_PLAN, is_array( $message ) ? $message : Hadir_Chat_Api::PLAN_DEFAULT, false );
			set_transient( self::TRANSIENT, array(), self::TTL );
			return array();
		}
		if ( is_wp_error( $config ) ) {
			// A short negative cache, so an unreachable Hadir is not asked on every page view.
			set_transient( self::TRANSIENT, array(), MINUTE_IN_SECONDS );
			return array();
		}
		if ( false !== get_option( Hadir_Chat_Api::OPTION_PLAN ) ) {
			delete_option( Hadir_Chat_Api::OPTION_PLAN );
		}
		$ttl = isset( $config['ttl'] ) ? min( absint( $config['ttl'] ), self::TTL ) : self::TTL;
		set_transient( self::TRANSIENT, $config, max( 60, $ttl ) );
		return $config;
	}

	/**
	 * One value by path, e.g. feature( 'widget', 'enabled' ).
	 *
	 * @param string ...$path Keys.
	 * @return mixed
	 */
	public static function feature( ...$path ) {
		$node = self::get();
		foreach ( $path as $key ) {
			if ( ! is_array( $node ) || ! array_key_exists( $key, $node ) ) {
				return null;
			}
			$node = $node[ $key ];
		}
		return $node;
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string ...$path Keys.
	 * @return bool
	 */
	public static function on( ...$path ) {
		return true === self::feature( ...$path );
	}

	/**
	 * Drops the cache.
	 *
	 * @return void
	 */
	public static function flush() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Registers POST /wp-json/hadir-chat/v1/ping.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'hadir-chat/v1',
			'/ping',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => array( __CLASS__, 'ping_allowed' ),
			)
		);
	}

	/**
	 * Only Hadir may ping: a valid signature over the raw body, and a fresh
	 * timestamp so a captured ping cannot be replayed later.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return bool
	 */
	public static function ping_allowed( $request ) {
		$raw = $request->get_body();
		if ( ! Hadir_Chat_Signature::valid( $raw, $request->get_header( 'x_hadir_signature' ), Hadir_Chat_Api::token() ) ) {
			return false;
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) && isset( $data['ts'] ) && abs( time() - (int) $data['ts'] ) <= self::PING_AGE;
	}

	/**
	 * The ping itself: forget the cached configuration.
	 *
	 * @return WP_REST_Response
	 */
	public static function ping() {
		self::flush();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
