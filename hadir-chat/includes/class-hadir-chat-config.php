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
	 * Features Hadir may list in the configuration's `locked` (not on the
	 * account's plan): shown locked on the settings page, never run.
	 */
	const LOCKABLE = array( 'otp', 'abandoned_cart', 'back_in_stock', 'ai_knowledge' );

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
	 * Whether a switch is on. A switch whose feature Hadir lists in `locked`
	 * (not on the account's plan) is off whatever the switch says.
	 *
	 * @param string ...$path Keys.
	 * @return bool
	 */
	public static function on( ...$path ) {
		$feature = self::lock_key( $path );
		if ( null !== $feature && self::locked( $feature ) ) {
			return false;
		}
		return true === self::feature( ...$path );
	}

	/**
	 * The lockable feature a switch path belongs to, or null. Pure PHP.
	 *
	 * @param array $path Keys, e.g. array( 'otp', 'enabled' ).
	 * @return string|null
	 */
	public static function lock_key( $path ) {
		$path  = array_values( (array) $path );
		$first = isset( $path[0] ) ? $path[0] : null;
		if ( 'otp' === $first ) {
			return 'otp';
		}
		if ( 'knowledge' === $first ) {
			return 'ai_knowledge';
		}
		if ( 'woocommerce' === $first && isset( $path[1] ) && in_array( $path[1], array( 'abandoned_cart', 'back_in_stock' ), true ) ) {
			return $path[1];
		}
		return null;
	}

	/**
	 * The known features a configuration lists as locked. Anything else in
	 * `locked` (an older or newer Hadir, a wrong type) is ignored. Pure PHP.
	 *
	 * @param mixed $config The configuration.
	 * @return string[]
	 */
	public static function locked_in( $config ) {
		if ( ! is_array( $config ) || ! isset( $config['locked'] ) || ! is_array( $config['locked'] ) ) {
			return array();
		}
		$known = array();
		foreach ( $config['locked'] as $feature ) {
			if ( is_string( $feature ) && in_array( $feature, self::LOCKABLE, true ) && ! in_array( $feature, $known, true ) ) {
				$known[] = $feature;
			}
		}
		return $known;
	}

	/**
	 * Whether Hadir lists this feature as locked for the account's plan.
	 *
	 * @param string $feature otp, abandoned_cart, back_in_stock or ai_knowledge.
	 * @return bool
	 */
	public static function locked( $feature ) {
		return in_array( $feature, self::locked_in( self::get() ), true );
	}

	/**
	 * The one line under a locked feature: Hadir's `upgrade_label` in the
	 * admin's language (Arabic for an ar* locale, else English) when it sent
	 * one, otherwise $fallback (the plugin's own translated wording). Pure PHP.
	 *
	 * @param mixed  $label    Hadir's {ar, en}, or anything else.
	 * @param string $locale   The admin's locale.
	 * @param string $fallback The bundled wording.
	 * @return string
	 */
	public static function upgrade_text( $label, $locale, $fallback ) {
		$lang = 0 === strpos( strtolower( (string) $locale ), 'ar' ) ? 'ar' : 'en';
		if ( is_array( $label ) && isset( $label[ $lang ] ) && is_string( $label[ $lang ] ) ) {
			$text = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $label[ $lang ] ) );
			if ( '' !== $text ) {
				return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120 ) : substr( $text, 0, 120 );
			}
		}
		return (string) $fallback;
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
	 * Clears the site's page cache once the chat window is to show (after
	 * connecting), so visitors get the new pages at once. Only the common
	 * cache plugins, each only when active; none active, nothing happens.
	 *
	 * @return string[] The cache plugins that were asked to clear.
	 */
	public static function purge_page_cache() {
		$purged = array();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$purged[] = 'wp-rocket';
		}
		if ( defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
			$purged[] = 'litespeed-cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$purged[] = 'w3-total-cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$purged[] = 'wp-super-cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$purged[] = 'siteground';
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
			$purged[] = 'autoptimize';
		}
		return $purged;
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
