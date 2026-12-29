<?php
/**
 * Talking to Hadir, server to server.
 *
 *   POST   /api/wordpress/v1/exchange               the consent's one-time code → the site token
 *   GET    /api/wordpress/v1/config                 what this site does (signed)
 *   POST   /api/wordpress/v1/heartbeat              name, versions, WooCommerce, and what the site can
 *                                                   offer (forms, post types, roles, payment methods)
 *   POST   /api/wordpress/v1/events                 carts, «Notify me», form submissions, pages for «حاضر AI»
 *   POST   /api/wordpress/v1/woocommerce/authorize  WooCommerce's /wc-auth URL to connect the store
 *   POST   /api/wordpress/v1/otp/send|check         WhatsApp codes through «حاضر Verify»
 *   GET    /api/wordpress/v1/otp/template           the verification template's state (signed)
 *   POST   /api/wordpress/v1/otp/template           «إنشاء قالب التحقق»: one attempt per account (signed)
 *   DELETE /api/wordpress/v1/site                   disconnect
 *
 * The site token travels only in the Authorization header, over HTTPS, and is
 * never printed, logged or sent to a browser.
 *
 * Plans are enforced by Hadir, never here. Any of these endpoints may answer
 * 403 {"error":"plan_unavailable","message":{"ar":…,"en":…}}: the connection
 * is kept, the configuration counts as empty (nothing shows, nothing is sent)
 * until a later fetch succeeds, and the message is shown on this plugin's own
 * page only.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Hadir API client.
 */
final class Hadir_Chat_Api {

	const OPTION_TOKEN   = 'hadir_chat_site_token';
	const OPTION_ACCOUNT = 'hadir_chat_account';
	const OPTION_PLAN    = 'hadir_chat_plan_unavailable';
	const PLAN_MESSAGE   = 'hadir_chat_plan_message';
	const PLAN_ERROR     = 'plan_unavailable';
	const TIMEOUT        = 10;

	/**
	 * Hadir's wording, when an answer carries none.
	 */
	const PLAN_DEFAULT = array(
		'ar' => 'متاحة في باقات انطلاقة ونمو وأعمال',
		'en' => 'Available on the Start, Growth and Business plans',
	);

	/**
	 * Hadir's base URL, without a trailing slash.
	 *
	 * @return string
	 */
	public static function base_url() {
		return untrailingslashit( (string) apply_filters( 'hadir_chat_base_url', HADIR_CHAT_BASE_URL ) );
	}

	/**
	 * The site token, or an empty string when the site is not connected.
	 *
	 * @return string
	 */
	public static function token() {
		return (string) get_option( self::OPTION_TOKEN, '' );
	}

	/**
	 * Whether this site is connected to Hadir.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== self::token();
	}

	/**
	 * Trades the consent's one-time code for the site token.
	 *
	 * @param string $code The code from the consent page (or pasted).
	 * @return true|WP_Error
	 */
	public static function exchange( $code ) {
		$response = wp_remote_post(
			self::base_url() . '/api/wordpress/v1/exchange',
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'code' => (string) $code,
						'site' => home_url(),
					)
				),
			)
		);
		$plan     = is_wp_error( $response ) ? null : self::plan_unavailable( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
		if ( null !== $plan ) {
			set_transient( self::PLAN_MESSAGE, $plan, 5 * MINUTE_IN_SECONDS );
			return new WP_Error( 'hadir_chat_exchange', self::PLAN_ERROR );
		}
		$body = self::json( $response );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( empty( $body['ok'] ) || empty( $body['site_token'] ) ) {
			return new WP_Error( 'hadir_chat_exchange', isset( $body['error'] ) ? sanitize_key( $body['error'] ) : 'invalid_code' );
		}
		update_option( self::OPTION_TOKEN, sanitize_text_field( $body['site_token'] ), false );
		update_option(
			self::OPTION_ACCOUNT,
			array(
				'name'       => isset( $body['account_name'] ) ? sanitize_text_field( $body['account_name'] ) : '',
				'account_id' => isset( $body['account_id'] ) ? absint( $body['account_id'] ) : 0,
				'site_id'    => isset( $body['site_id'] ) ? absint( $body['site_id'] ) : 0,
			),
			false
		);
		return true;
	}

	/**
	 * The site's configuration, verified against Hadir's signature.
	 *
	 * @return array|WP_Error
	 */
	public static function config() {
		$response = self::request( 'GET', '/api/wordpress/v1/config' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$raw       = wp_remote_retrieve_body( $response );
		$signature = wp_remote_retrieve_header( $response, 'x-hadir-signature' );
		if ( ! Hadir_Chat_Signature::valid( $raw, $signature, self::token() ) ) {
			return new WP_Error( 'hadir_chat_signature', 'unsigned configuration' );
		}
		$config = json_decode( $raw, true );
		return is_array( $config ) ? $config : new WP_Error( 'hadir_chat_config', 'unreadable configuration' );
	}

	/**
	 * Name, versions and WooCommerce, so Hadir's WordPress page can show them
	 * and offer the WooCommerce integration only while WooCommerce is active.
	 *
	 * @param bool|null $woocommerce_active WooCommerce's state when it is
	 *                                      changing in this very request
	 *                                      (activated_plugin/deactivated_plugin);
	 *                                      anything else = look now.
	 * @param bool      $blocking           Wait for Hadir's answer.
	 * @return void
	 */
	public static function heartbeat( $woocommerce_active = null, $blocking = true ) {
		if ( ! self::connected() ) {
			return;
		}
		// Cron passes '' for a hook without arguments.
		$woocommerce = is_bool( $woocommerce_active ) ? $woocommerce_active : Hadir_Chat_WooCommerce::active();
		self::request(
			'POST',
			'/api/wordpress/v1/heartbeat',
			array(
				'name'               => get_bloginfo( 'name' ),
				'plugin_version'     => HADIR_CHAT_VERSION,
				'wp_version'         => get_bloginfo( 'version' ),
				'woocommerce_active' => $woocommerce,
				'forms'              => Hadir_Chat_Forms::available(),
				'post_types'         => Hadir_Chat_Knowledge::available_types(),
				'roles'              => self::roles(),
				'gateways'           => $woocommerce ? Hadir_Chat_WooCommerce::gateways() : array(),
				'multilingual'       => Hadir_Chat_Frontend::multilingual(),
			),
			false,
			$blocking
		);
	}

	/**
	 * The site's roles, for the 2FA picker.
	 *
	 * @return array
	 */
	private static function roles() {
		$roles = array();
		foreach ( wp_roles()->get_names() as $name => $label ) {
			$roles[] = array(
				'name'  => $name,
				'label' => translate_user_role( $label ),
			);
		}
		return $roles;
	}

	/**
	 * One store event (an abandoned cart, a recovered cart, a «Notify me» request).
	 *
	 * @param array $event The event, with its `type`.
	 * @return true|WP_Error
	 */
	public static function event( $event ) {
		$response = self::request( 'POST', '/api/wordpress/v1/events', $event );
		return is_wp_error( $response ) ? $response : true;
	}

	/**
	 * A WhatsApp code through «حاضر Verify» (send) or its check. Both answers
	 * are signed by Hadir; an unsigned one is treated as a failure.
	 *
	 * @param string $action send or check.
	 * @param array  $body   The request.
	 * @return array {ok, ...}
	 */
	public static function otp( $action, $body ) {
		$response = self::request( 'POST', '/api/wordpress/v1/otp/' . ( 'check' === $action ? 'check' : 'send' ), $body, true );
		if ( is_wp_error( $response ) ) {
			// Hadir unreachable: never a lockout, the site's own flow carries on.
			return array(
				'ok'       => false,
				'error'    => 'unavailable',
				'fallback' => true,
			);
		}
		$raw = wp_remote_retrieve_body( $response );
		if ( ! Hadir_Chat_Signature::valid( $raw, wp_remote_retrieve_header( $response, 'x-hadir-signature' ), self::token() ) ) {
			return array(
				'ok'       => false,
				'error'    => 'unsigned',
				'fallback' => true,
			);
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array(
			'ok'       => false,
			'error'    => 'unreadable',
			'fallback' => true,
		);
	}

	/**
	 * A signed JSON answer from Hadir, whatever its status (a refusal carries
	 * the state too), except 401 (connection forgotten) and 403 plan_unavailable.
	 * An unsigned or unreadable answer is an error.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path under the base URL.
	 * @return array|WP_Error
	 */
	public static function signed_json( $method, $path ) {
		$response = self::request( $method, $path, 'POST' === $method ? array() : null, true );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$raw = wp_remote_retrieve_body( $response );
		if ( ! Hadir_Chat_Signature::valid( $raw, wp_remote_retrieve_header( $response, 'x-hadir-signature' ), self::token() ) ) {
			return new WP_Error( 'hadir_chat_signature', 'unsigned' );
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : new WP_Error( 'hadir_chat_response', 'unreadable response' );
	}

	/**
	 * WooCommerce's /wc-auth URL on this site that connects the store to Hadir.
	 *
	 * @return string|WP_Error
	 */
	public static function woocommerce_authorize_url() {
		$body = self::json( self::request( 'POST', '/api/wordpress/v1/woocommerce/authorize', array() ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		return isset( $body['url'] ) ? esc_url_raw( $body['url'] ) : new WP_Error( 'hadir_chat_authorize', 'no url' );
	}

	/**
	 * Tells Hadir the site is gone (best effort) and forgets the connection.
	 *
	 * @param bool $with_store Also disconnect the site's WooCommerce store in Hadir.
	 * @return void
	 */
	public static function disconnect( $with_store = false ) {
		if ( self::connected() ) {
			self::request( 'DELETE', '/api/wordpress/v1/site' . ( $with_store ? '?store=1' : '' ) );
		}
		self::forget();
	}

	/**
	 * Forgets the connection locally.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::OPTION_TOKEN );
		delete_option( self::OPTION_ACCOUNT );
		delete_option( self::OPTION_PLAN );
		Hadir_Chat_Config::flush();
	}

	/**
	 * An authenticated request. A 401 means the token is no longer valid
	 * (the site was disconnected in Hadir): the connection is forgotten.
	 *
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path under the base URL.
	 * @param array|null $body        JSON body.
	 * @param bool       $keep_status Hand back a non-2xx answer (signed refusals).
	 * @param bool       $blocking    Wait for the answer (false: fire and forget, 3 s).
	 * @return array|WP_Error
	 */
	private static function request( $method, $path, $body = null, $keep_status = false, $blocking = true ) {
		$token = self::token();
		if ( '' === $token ) {
			return new WP_Error( 'hadir_chat_not_connected', 'not connected' );
		}
		$args = array(
			'method'      => $method,
			'timeout'     => $blocking ? self::TIMEOUT : 3,
			'blocking'    => (bool) $blocking,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base_url() . $path, $args );
		if ( is_wp_error( $response ) || ! $blocking ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			self::forget();
		}
		if ( $keep_status && 401 !== $code && 403 !== $code ) {
			return $response;
		}
		$plan = self::plan_unavailable( $code, wp_remote_retrieve_body( $response ) );
		if ( null !== $plan ) {
			// The configuration decides what runs: have it asked again, so the
			// whole plugin stops together (Hadir_Chat_Config::get).
			set_transient( self::PLAN_MESSAGE, $plan, 5 * MINUTE_IN_SECONDS );
			if ( '/api/wordpress/v1/config' !== $path ) {
				Hadir_Chat_Config::flush();
			}
			return new WP_Error( 'hadir_chat_' . self::PLAN_ERROR, self::PLAN_ERROR, $plan );
		}
		if ( $code < 200 || $code > 299 ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			return new WP_Error( 'hadir_chat_http_' . $code, is_array( $data ) && isset( $data['error'] ) ? sanitize_key( $data['error'] ) : (string) $code );
		}
		return $response;
	}

	/**
	 * A response's JSON body, or the error.
	 *
	 * @param array|WP_Error $response A wp_remote_* response.
	 * @return array|WP_Error
	 */
	private static function json( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : new WP_Error( 'hadir_chat_response', 'unreadable response' );
	}

	/**
	 * Hadir's "not on this plan" answer: its message ({ar, en}), or null for
	 * any other answer. Pure PHP (tests/run-unit.php).
	 *
	 * @param int|string $code HTTP status.
	 * @param string     $raw  Response body.
	 * @return array|null
	 */
	public static function plan_unavailable( $code, $raw ) {
		if ( 403 !== (int) $code || ! is_string( $raw ) ) {
			return null;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['error'] ) || self::PLAN_ERROR !== $data['error'] ) {
			return null;
		}
		$message = self::PLAN_DEFAULT;
		if ( isset( $data['message'] ) && is_array( $data['message'] ) ) {
			foreach ( array( 'ar', 'en' ) as $lang ) {
				if ( isset( $data['message'][ $lang ] ) && is_string( $data['message'][ $lang ] ) ) {
					$text = trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $data['message'][ $lang ] ) );
					if ( '' !== $text ) {
						$message[ $lang ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
					}
				}
			}
		}
		return $message;
	}

	/**
	 * The message in the admin's language: Arabic for an ar* locale, else
	 * English. Pure PHP.
	 *
	 * @param mixed  $message {ar, en}.
	 * @param string $locale  The admin's locale.
	 * @return string
	 */
	public static function plan_text( $message, $locale ) {
		$message = is_array( $message ) ? array_merge( self::PLAN_DEFAULT, array_filter( $message, 'is_string' ) ) : self::PLAN_DEFAULT;
		return 0 === strpos( strtolower( (string) $locale ), 'ar' ) ? $message['ar'] : $message['en'];
	}

	/**
	 * The plan message for the current admin, from the last answer that
	 * carried one (or Hadir's default wording).
	 *
	 * @return string
	 */
	public static function plan_notice() {
		$message = get_option( self::OPTION_PLAN );
		if ( ! is_array( $message ) ) {
			$message = get_transient( self::PLAN_MESSAGE );
		}
		return self::plan_text( $message, get_user_locale() );
	}

	/**
	 * Whether Hadir's last configuration answer was "not on this plan".
	 *
	 * @return bool
	 */
	public static function plan_locked() {
		return self::connected() && is_array( get_option( self::OPTION_PLAN ) );
	}
}
