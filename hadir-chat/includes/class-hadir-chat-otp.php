<?php
/**
 * WhatsApp codes through «حاضر Verify», each use switched on in Hadir (all
 * off by default):
 *
 *   Login        passwordless: wp-login.php («Log in with WhatsApp»), WooCommerce
 *                My Account, and the [hadir_chat_whatsapp_login] shortcode/block
 *   Register     the phone is verified before the WordPress user is created
 *   Reset        a password reset by WhatsApp code
 *   2FA          after the password, a code, for the roles chosen in Hadir
 *   Checkout     WooCommerce: per payment method, required or optional, with a
 *                quick sign-in when the verified phone has an account
 *
 * The code is generated, stored and checked ONLY by Hadir; this site never
 * sees it. Hadir's answers are signed (Hadir_Chat_Api::otp). A phone becomes a
 * login only once verified (user meta hadir_chat_phone, E.164 as Hadir
 * returned it). Answers to visitors are generic: they never say whether a
 * phone has an account (a code is only actually sent when one does, but the
 * visitor is told the same either way).
 *
 * Never a lockout: when Hadir cannot send (not in the plan, a cap, no
 * template, WhatsApp down, Hadir unreachable) the visitor is told to use the
 * normal password, registration goes through unverified, 2FA lets the
 * password login finish, and checkout goes on. Hadir notes the reason for the
 * account's «WordPress» page.
 *
 * State between the two steps is kept server side, in a transient named by a
 * random HttpOnly cookie, for 15 minutes; every AJAX call carries a nonce and
 * passes the per-IP limit.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp codes.
 */
final class Hadir_Chat_Otp {

	const PHONE_META = 'hadir_chat_phone';
	const COOKIE     = 'hadir_chat_otp';
	const STATE_KEY  = 'hadir_chat_otp_';
	const STATE_TTL  = 900;
	const NONCE      = 'hadir_chat_otp';
	const RATE_LIMIT = 10;

	/**
	 * Country calling codes for the countries Hadir's customers are in, plus a
	 * few common ones. A number typed with + or 00 keeps its own code.
	 *
	 * @var array<string,string>
	 */
	const CALLING_CODES = array(
		'SA' => '966',
		'AE' => '971',
		'KW' => '965',
		'QA' => '974',
		'BH' => '973',
		'OM' => '968',
		'EG' => '20',
		'JO' => '962',
		'IQ' => '964',
		'LB' => '961',
		'PS' => '970',
		'SY' => '963',
		'YE' => '967',
		'SD' => '249',
		'LY' => '218',
		'TN' => '216',
		'DZ' => '213',
		'MA' => '212',
		'TR' => '90',
		'PK' => '92',
		'IN' => '91',
		'GB' => '44',
		'US' => '1',
		'CA' => '1',
		'FR' => '33',
		'DE' => '49',
	);

	/**
	 * Set while this plugin signs someone in, so the 2FA step does not ask
	 * again for a login that was a WhatsApp code to begin with.
	 *
	 * @var bool
	 */
	private static $signing_in = false;

	/**
	 * The phone verified at registration, for user_register.
	 *
	 * @var string
	 */
	private static $registered_phone = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'hadir_chat_otp_send', 'hadir_chat_otp_verify', 'hadir_chat_checkout_signin' ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $action ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $action ) );
		}
		add_shortcode( 'hadir_chat_whatsapp_login', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'login_form', array( __CLASS__, 'login_link' ) );
		add_action( 'lostpassword_form', array( __CLASS__, 'reset_link' ) );
		add_action( 'login_form_hadir_chat_login', array( __CLASS__, 'login_page' ) );
		add_action( 'login_form_hadir_chat_reset', array( __CLASS__, 'reset_page' ) );
		add_action( 'login_form_hadir_chat_2fa', array( __CLASS__, 'two_factor_page' ) );
		add_action( 'wp_login', array( __CLASS__, 'maybe_two_factor' ), 10, 2 );
		add_action( 'register_form', array( __CLASS__, 'register_fields' ) );
		add_filter( 'registration_errors', array( __CLASS__, 'registration_errors' ), 10, 3 );
		add_action( 'user_register', array( __CLASS__, 'user_registered' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_section' ) );
		add_action( 'woocommerce_login_form_end', array( __CLASS__, 'woocommerce_login' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'register_fields' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'woocommerce_registration_errors' ), 10, 3 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'user_registered' ) );
		add_action( 'woocommerce_after_checkout_billing_form', array( __CLASS__, 'checkout_box' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'checkout_validation' ), 10, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'checkout_done' ), 10, 3 );
	}

	// ---- configuration ---------------------------------------------------

	/**
	 * Whether a use is on in Hadir.
	 *
	 * @param string $purpose login, register, reset, 2fa or checkout.
	 * @return bool
	 */
	public static function on( $purpose ) {
		if ( ! Hadir_Chat_Config::on( 'otp', 'enabled' ) ) {
			return false;
		}
		if ( '2fa' === $purpose ) {
			return ! empty( Hadir_Chat_Config::feature( 'otp', 'two_factor_roles' ) );
		}
		if ( 'checkout' === $purpose ) {
			return Hadir_Chat_WooCommerce::active() && ! empty( Hadir_Chat_Config::feature( 'otp', 'checkout' ) );
		}
		return Hadir_Chat_Config::on( 'otp', $purpose );
	}

	/**
	 * The checkout mode of a payment method: off, optional or required.
	 *
	 * @param string $gateway The payment method's id.
	 * @return string
	 */
	public static function checkout_mode( $gateway ) {
		$modes = (array) Hadir_Chat_Config::feature( 'otp', 'checkout' );
		return isset( $modes[ $gateway ] ) && in_array( $modes[ $gateway ], array( 'optional', 'required' ), true ) ? $modes[ $gateway ] : 'off';
	}

	/**
	 * The site's country: WooCommerce's store country, else the site
	 * language's region (ar_SA → SA), else Saudi Arabia.
	 *
	 * @return string
	 */
	public static function country() {
		$store = (string) get_option( 'woocommerce_default_country', '' );
		if ( '' !== $store ) {
			return strtoupper( substr( $store, 0, 2 ) );
		}
		$locale = (string) get_locale();
		return preg_match( '/_([A-Z]{2})$/', $locale, $match ) ? $match[1] : 'SA';
	}

	/**
	 * A phone as E.164 in the site's (or the given) country. Hadir normalises
	 * again; this is what the site compares.
	 *
	 * @param string $raw     As typed.
	 * @param string $country ISO-2.
	 * @return string "+966501234567" or ""
	 */
	public static function e164( $raw, $country = '' ) {
		$text   = strtr( (string) $raw, array_combine( preg_split( '//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		$plus   = 0 === strpos( ltrim( $text ), '+' );
		$digits = preg_replace( '/\D+/', '', $text );
		if ( strlen( $digits ) < 7 ) {
			return '';
		}
		if ( $plus ) {
			return '+' . $digits;
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			return '+' . substr( $digits, 2 );
		}
		$country = strtoupper( '' !== $country ? $country : self::country() );
		$code    = isset( self::CALLING_CODES[ $country ] ) ? self::CALLING_CODES[ $country ] : '966';
		if ( 0 === strpos( $digits, $code ) && strlen( $digits ) > strlen( $code ) + 7 ) {
			return '+' . $digits;
		}
		return '+' . $code . ltrim( $digits, '0' );
	}

	/**
	 * The user whose VERIFIED phone this is.
	 *
	 * @param string $phone E.164.
	 * @return WP_User|null
	 */
	public static function user_by_phone( $phone ) {
		if ( '' === $phone ) {
			return null;
		}
		$users = get_users(
			array(
				'meta_key'   => self::PHONE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed lookup per code.
				'meta_value' => $phone, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				'number'     => 2,
			)
		);
		return 1 === count( $users ) ? $users[0] : null;
	}

	// ---- state -----------------------------------------------------------

	/**
	 * This browser's state (the two steps of one code).
	 *
	 * @return array
	 */
	private static function state() {
		$id = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $id ) {
			return array();
		}
		$state = get_transient( self::STATE_KEY . hash( 'sha256', $id ) );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Saves this browser's state, setting the cookie the first time.
	 *
	 * @param array $state The state.
	 * @return void
	 */
	private static function save_state( $state ) {
		$id = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $id ) {
			$id = strtolower( wp_generate_password( 32, false, false ) );
			setcookie(
				self::COOKIE,
				$id,
				array(
					'expires'  => time() + self::STATE_TTL,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE[ self::COOKIE ] = $id;
		}
		set_transient( self::STATE_KEY . hash( 'sha256', $id ), $state, self::STATE_TTL );
	}

	// ---- AJAX ------------------------------------------------------------

	/**
	 * Nonce and the per-IP minute limit.
	 *
	 * @return void
	 */
	private static function guard() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$ip  = self::ip();
		$key = 'hadir_chat_otp_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
		$hit = (int) get_transient( $key ) + 1;
		set_transient( $key, $hit, 2 * MINUTE_IN_SECONDS );
		if ( $hit > self::RATE_LIMIT ) {
			wp_send_json_error( array( 'message' => __( 'Too many attempts. Wait a minute and try again.', 'hadir-chat' ) ), 429 );
		}
	}

	/**
	 * The visitor's address, for Verify's own per-address limits.
	 *
	 * @return string
	 */
	private static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * AJAX: send a code.
	 *
	 * @return void
	 */
	public static function hadir_chat_otp_send() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$purpose = isset( $_POST['purpose'] ) ? sanitize_key( wp_unslash( $_POST['purpose'] ) ) : '';
		$raw     = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$profile = ! empty( $_POST['profile'] ) && is_user_logged_in();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! self::on( $purpose ) ) {
			wp_send_json_error( array( 'fallback' => true ), 400 );
		}
		$state = self::state();
		$phone = '2fa' === $purpose && ! $profile ? self::pending_two_factor_phone( $state ) : self::e164( $raw );
		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Enter your WhatsApp number with its country code if it is not local.', 'hadir-chat' ) ), 400 );
		}
		// Login and reset only for a phone with an account; the visitor is told
		// the same either way, and nothing is sent (or paid for) otherwise.
		if ( in_array( $purpose, array( 'login', 'reset' ), true ) && ! $profile && null === self::user_by_phone( $phone ) ) {
			$state['verification'] = array(
				'purpose' => $purpose,
				'phone'   => $phone,
				'id'      => '',
			);
			self::save_state( $state );
			wp_send_json_success( array( 'message' => self::sent_message() ) );
		}
		$answer = Hadir_Chat_Api::otp(
			'send',
			array(
				'purpose'     => $purpose,
				'phone'       => $phone,
				'country'     => self::country(),
				'locale'      => Hadir_Chat_Frontend::language(),
				'end_user_ip' => self::ip(),
			)
		);
		if ( empty( $answer['ok'] ) ) {
			if ( ! empty( $answer['fallback'] ) ) {
				$state['fallback'] = array(
					'purpose' => $purpose,
					'phone'   => $phone,
				);
				self::save_state( $state );
				wp_send_json_error(
					array(
						'fallback' => true,
						'message'  => self::fallback_message( $purpose ),
					)
				);
			}
			$retry = isset( $answer['retry_after'] ) ? absint( $answer['retry_after'] ) : 0;
			wp_send_json_error(
				array(
					'message'     => $retry ? __( 'A code was just sent. Wait a moment before asking for another.', 'hadir-chat' ) : __( 'The code could not be sent. Check the number and try again.', 'hadir-chat' ),
					'retry_after' => $retry,
				)
			);
		}
		$state['verification'] = array(
			'purpose' => $purpose,
			'phone'   => $phone,
			'id'      => sanitize_text_field( $answer['verification_id'] ),
			'profile' => $profile,
		);
		self::save_state( $state );
		wp_send_json_success( array( 'message' => self::sent_message() ) );
	}

	/**
	 * AJAX: check a code, then do what it was for.
	 *
	 * @return void
	 */
	public static function hadir_chat_otp_verify() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$code  = isset( $_POST['code'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		$state = self::state();
		$sent  = isset( $state['verification'] ) ? (array) $state['verification'] : array();
		if ( '' === $code || empty( $sent['id'] ) ) {
			wp_send_json_error( array( 'message' => self::wrong_message() ) );
		}
		$answer = Hadir_Chat_Api::otp(
			'check',
			array(
				'purpose'         => $sent['purpose'],
				'verification_id' => $sent['id'],
				'code'            => $code,
			)
		);
		if ( empty( $answer['ok'] ) || empty( $answer['phone'] ) ) {
			wp_send_json_error( array( 'message' => self::wrong_message() ) );
		}
		$phone = sanitize_text_field( $answer['phone'] );
		unset( $state['verification'] );
		$state['verified'] = array(
			'purpose' => $sent['purpose'],
			'phone'   => $phone,
			'at'      => time(),
		);
		self::save_state( $state );
		wp_send_json_success( self::after_verified( $sent, $phone, $state ) );
	}

	/**
	 * What a verified code does.
	 *
	 * @param array  $sent  What was sent.
	 * @param string $phone The verified phone (Hadir's E.164).
	 * @param array  $state This browser's state.
	 * @return array The JSON answer.
	 */
	private static function after_verified( $sent, $phone, $state ) {
		if ( ! empty( $sent['profile'] ) && is_user_logged_in() ) {
			return self::save_profile_phone( get_current_user_id(), $phone );
		}
		switch ( $sent['purpose'] ) {
			case 'login':
				$user = self::user_by_phone( $phone );
				if ( ! $user ) {
					return array( 'message' => self::wrong_message() );
				}
				self::sign_in( $user, true );
				return array( 'redirect' => self::redirect_after_login( $user ) );
			case 'reset':
				$user = self::user_by_phone( $phone );
				$key  = $user ? get_password_reset_key( $user ) : null;
				if ( ! $user || is_wp_error( $key ) ) {
					return array( 'message' => self::wrong_message() );
				}
				return array( 'redirect' => network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ), 'login' ) );
			case '2fa':
				$pending = isset( $state['two_factor'] ) ? (array) $state['two_factor'] : array();
				$user    = ! empty( $pending['user_id'] ) ? get_user_by( 'id', (int) $pending['user_id'] ) : null;
				if ( ! $user || self::pending_two_factor_phone( $state ) !== $phone ) {
					return array( 'message' => self::wrong_message() );
				}
				unset( $state['two_factor'] );
				self::save_state( $state );
				self::sign_in( $user, ! empty( $pending['remember'] ) );
				return array( 'redirect' => ! empty( $pending['redirect'] ) ? $pending['redirect'] : admin_url() );
			case 'checkout':
				$user = is_user_logged_in() ? null : self::user_by_phone( $phone );
				return array(
					'verified'    => true,
					'can_sign_in' => null !== $user,
					'message'     => __( 'Your number is verified.', 'hadir-chat' ),
				);
			default:
				return array(
					'verified' => true,
					'message'  => __( 'Your number is verified.', 'hadir-chat' ),
				);
		}
	}

	/**
	 * AJAX: sign in at checkout with the phone just verified there.
	 *
	 * @return void
	 */
	public static function hadir_chat_checkout_signin() {
		self::guard();
		$state    = self::state();
		$verified = isset( $state['verified'] ) ? (array) $state['verified'] : array();
		$fresh    = ! empty( $verified['at'] ) && time() - (int) $verified['at'] < self::STATE_TTL;
		$user     = $fresh && 'checkout' === $verified['purpose'] ? self::user_by_phone( (string) $verified['phone'] ) : null;
		if ( is_user_logged_in() || ! $user ) {
			wp_send_json_error( array( 'message' => self::wrong_message() ) );
		}
		self::sign_in( $user, true );
		wp_send_json_success( array( 'reload' => true ) );
	}

	/**
	 * Signs a user in (no second factor: the code was one).
	 *
	 * @param WP_User $user     The user.
	 * @param bool    $remember Keep them signed in.
	 * @return void
	 */
	private static function sign_in( $user, $remember ) {
		self::$signing_in = true;
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's login action, for other plugins.
		self::$signing_in = false;
	}

	/**
	 * Where a signed-in user goes.
	 *
	 * @param WP_User $user The user.
	 * @return string
	 */
	private static function redirect_after_login( $user ) {
		if ( function_exists( 'wc_get_page_permalink' ) && ! user_can( $user, 'edit_posts' ) ) {
			return wc_get_page_permalink( 'myaccount' );
		}
		return admin_url();
	}

	/**
	 * Saves a verified phone on the current user, if no one else has it.
	 *
	 * @param int    $user_id The user.
	 * @param string $phone   E.164.
	 * @return array The JSON answer.
	 */
	private static function save_profile_phone( $user_id, $phone ) {
		$owner = self::user_by_phone( $phone );
		if ( $owner && (int) $owner->ID !== (int) $user_id ) {
			return array( 'message' => __( 'This number cannot be used for your account.', 'hadir-chat' ) );
		}
		update_user_meta( $user_id, self::PHONE_META, $phone );
		return array(
			'verified' => true,
			'message'  => __( 'Your WhatsApp number is saved.', 'hadir-chat' ),
		);
	}

	// ---- messages --------------------------------------------------------

	/**
	 * After a send (or a non-send for an unknown phone): the same words.
	 *
	 * @return string
	 */
	private static function sent_message() {
		return __( 'If this number can be used here, a code is on its way on WhatsApp.', 'hadir-chat' );
	}

	/**
	 * A wrong, expired or used code.
	 *
	 * @return string
	 */
	private static function wrong_message() {
		return __( 'The code is not right or has expired. Ask for a new one.', 'hadir-chat' );
	}

	/**
	 * Codes are not available right now: the normal way.
	 *
	 * @param string $purpose The use.
	 * @return string
	 */
	private static function fallback_message( $purpose ) {
		switch ( $purpose ) {
			case 'reset':
				return __( 'WhatsApp codes are not available right now. Reset your password by email instead.', 'hadir-chat' );
			case 'register':
			case 'checkout':
				return __( 'WhatsApp codes are not available right now. You can continue without one.', 'hadir-chat' );
			default:
				return __( 'WhatsApp codes are not available right now. Log in with your password.', 'hadir-chat' );
		}
	}

	// ---- the form ---------------------------------------------------------

	/**
	 * The phone → code form, for any purpose.
	 *
	 * @param string $purpose The use.
	 * @param array  $args    phone_name (a field to read the phone from instead), profile, auto_send.
	 * @return string
	 */
	public static function form( $purpose, $args = array() ) {
		wp_enqueue_script( 'hadir-chat-otp', HADIR_CHAT_URL . 'assets/js/hadir-chat-otp.js', array(), HADIR_CHAT_VERSION, true );
		wp_localize_script(
			'hadir-chat-otp',
			'hadirChatOtp',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'sending' => __( 'Sending…', 'hadir-chat' ),
				'error'   => __( 'Something went wrong. Try again.', 'hadir-chat' ),
			)
		);
		wp_enqueue_style( 'hadir-chat', HADIR_CHAT_URL . 'assets/css/hadir-chat.css', array(), HADIR_CHAT_VERSION );
		$id = 'hadir-chat-otp-' . wp_rand( 1000, 999999 );
		ob_start();
		?>
		<div class="hadir-chat-otp" id="<?php echo esc_attr( $id ); ?>" data-purpose="<?php echo esc_attr( $purpose ); ?>"
			data-phone-field="<?php echo esc_attr( isset( $args['phone_name'] ) ? $args['phone_name'] : '' ); ?>"
			data-profile="<?php echo esc_attr( ! empty( $args['profile'] ) ? '1' : '' ); ?>"
			data-auto-send="<?php echo esc_attr( ! empty( $args['auto_send'] ) ? '1' : '' ); ?>">
			<?php if ( empty( $args['phone_name'] ) && '2fa' !== $purpose ) : ?>
				<label class="hadir-chat-otp__label" for="<?php echo esc_attr( $id ); ?>-phone"><?php esc_html_e( 'Your WhatsApp number', 'hadir-chat' ); ?></label>
				<input type="tel" class="input hadir-chat-otp__phone" id="<?php echo esc_attr( $id ); ?>-phone" dir="ltr" autocomplete="tel" />
			<?php endif; ?>
			<button type="button" class="button hadir-chat-otp__send"><?php esc_html_e( 'Send the code on WhatsApp', 'hadir-chat' ); ?></button>
			<div class="hadir-chat-otp__step" hidden>
				<label class="hadir-chat-otp__label" for="<?php echo esc_attr( $id ); ?>-code"><?php esc_html_e( 'The code from WhatsApp', 'hadir-chat' ); ?></label>
				<input type="text" class="input hadir-chat-otp__code" id="<?php echo esc_attr( $id ); ?>-code" dir="ltr" inputmode="numeric" autocomplete="one-time-code" maxlength="8" />
				<button type="button" class="button button-primary hadir-chat-otp__verify"><?php esc_html_e( 'Confirm', 'hadir-chat' ); ?></button>
			</div>
			<p class="hadir-chat-otp__result" role="status" aria-live="polite"></p>
			<button type="button" class="button hadir-chat-otp__signin" hidden><?php esc_html_e( 'Sign in to your account', 'hadir-chat' ); ?></button>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * [hadir_chat_whatsapp_login]: the login form anywhere.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( is_user_logged_in() || ! self::on( 'login' ) ) {
			return '';
		}
		return self::form( 'login' );
	}

	/**
	 * The login form as a block (server-rendered).
	 *
	 * @return void
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'hadir-chat-login-editor',
			HADIR_CHAT_URL . 'assets/blocks/login-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			HADIR_CHAT_VERSION,
			true
		);
		wp_set_script_translations( 'hadir-chat-login-editor', 'hadir-chat', HADIR_CHAT_DIR . 'languages' );
		register_block_type(
			'hadir-chat/whatsapp-login',
			array(
				'api_version'     => 2,
				'editor_script'   => 'hadir-chat-login-editor',
				'render_callback' => array( __CLASS__, 'shortcode' ),
			)
		);
	}

	// ---- wp-login.php -------------------------------------------------------

	/**
	 * «Log in with WhatsApp» under the login form.
	 *
	 * @return void
	 */
	public static function login_link() {
		if ( self::on( 'login' ) ) {
			printf( '<p class="hadir-chat-otp-link"><a href="%s">%s</a></p>', esc_url( wp_login_url() . '?action=hadir_chat_login' ), esc_html__( 'Log in with WhatsApp', 'hadir-chat' ) );
		}
	}

	/**
	 * «Reset with WhatsApp» under the lost-password form.
	 *
	 * @return void
	 */
	public static function reset_link() {
		if ( self::on( 'reset' ) ) {
			printf( '<p class="hadir-chat-otp-link"><a href="%s">%s</a></p>', esc_url( wp_login_url() . '?action=hadir_chat_reset' ), esc_html__( 'Reset your password with a WhatsApp code', 'hadir-chat' ) );
		}
	}

	/**
	 * A page on wp-login.php with the form.
	 *
	 * @param string $title   The heading.
	 * @param string $purpose The use.
	 * @param array  $args    Form arguments.
	 * @return void
	 */
	private static function login_screen( $title, $purpose, $args = array() ) {
		login_header( $title );
		echo '<div id="login-hadir-chat">' . self::form( $purpose, $args ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
		printf( '<p id="nav"><a href="%s">%s</a></p>', esc_url( wp_login_url() ), esc_html__( 'Log in with your password', 'hadir-chat' ) );
		login_footer();
		exit;
	}

	/**
	 * Wp-login.php?action=hadir_chat_login.
	 *
	 * @return void
	 */
	public static function login_page() {
		if ( ! self::on( 'login' ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		self::login_screen( __( 'Log in with WhatsApp', 'hadir-chat' ), 'login' );
	}

	/**
	 * Wp-login.php?action=hadir_chat_reset.
	 *
	 * @return void
	 */
	public static function reset_page() {
		if ( ! self::on( 'reset' ) ) {
			wp_safe_redirect( wp_lostpassword_url() );
			exit;
		}
		self::login_screen( __( 'Reset your password with a WhatsApp code', 'hadir-chat' ), 'reset' );
	}

	/**
	 * Wp-login.php?action=hadir_chat_2fa: the code after the password.
	 *
	 * @return void
	 */
	public static function two_factor_page() {
		$state = self::state();
		if ( empty( $state['two_factor']['user_id'] ) ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		self::login_screen( __( 'Confirm it is you', 'hadir-chat' ), '2fa', array( 'auto_send' => true ) );
	}

	/**
	 * After a password login: a code for the roles Hadir chose. A user with
	 * no verified phone, or a site where codes cannot be sent right now, is
	 * let in (never a lockout).
	 *
	 * @param string  $login The login.
	 * @param WP_User $user  The user.
	 * @return void
	 */
	public static function maybe_two_factor( $login, $user ) {
		unset( $login );
		if ( self::$signing_in || ! self::on( '2fa' ) || ! $user instanceof WP_User ) {
			return;
		}
		$roles = (array) Hadir_Chat_Config::feature( 'otp', 'two_factor_roles' );
		$phone = (string) get_user_meta( $user->ID, self::PHONE_META, true );
		if ( '' === $phone || ! array_intersect( $roles, (array) $user->roles ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- wp-login.php's own login form.
		$remember = ! empty( $_POST['rememberme'] );
		$redirect = isset( $_POST['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), admin_url() ) : admin_url();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		wp_clear_auth_cookie();
		wp_set_current_user( 0 );
		$state               = self::state();
		$state['two_factor'] = array(
			'user_id'  => $user->ID,
			'remember' => $remember,
			'redirect' => $redirect,
		);
		self::save_state( $state );
		wp_safe_redirect( wp_login_url() . '?action=hadir_chat_2fa' );
		exit;
	}

	/**
	 * The phone of the user waiting for their second step.
	 *
	 * @param array $state This browser's state.
	 * @return string
	 */
	private static function pending_two_factor_phone( $state ) {
		$user_id = isset( $state['two_factor']['user_id'] ) ? (int) $state['two_factor']['user_id'] : 0;
		return $user_id ? (string) get_user_meta( $user_id, self::PHONE_META, true ) : '';
	}

	// ---- registration -------------------------------------------------------

	/**
	 * The phone field and its code, on both registration forms.
	 *
	 * @return void
	 */
	public static function register_fields() {
		if ( ! self::on( 'register' ) ) {
			return;
		}
		printf(
			'<p class="form-row form-row-wide"><label for="hadir_chat_phone">%1$s <span class="required">*</span></label><input type="tel" class="input input-text" name="hadir_chat_phone" id="hadir_chat_phone" dir="ltr" autocomplete="tel" /></p>',
			esc_html__( 'Your WhatsApp number', 'hadir-chat' )
		);
		echo self::form( 'register', array( 'phone_name' => 'hadir_chat_phone' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
	}

	/**
	 * Wp-login.php registration: the phone must be the one just verified (or
	 * codes were unavailable for it: then it goes through, unverified).
	 *
	 * @param WP_Error $errors The errors so far.
	 * @return WP_Error
	 */
	public static function registration_errors( $errors ) {
		if ( ! self::on( 'register' ) ) {
			return $errors;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the registration form; the code is the proof.
		$phone = self::e164( isset( $_POST['hadir_chat_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['hadir_chat_phone'] ) ) : '' );
		$state = self::state();
		if ( self::verified_for( $state, 'register', $phone ) ) {
			if ( null !== self::user_by_phone( $phone ) ) {
				$errors->add( 'hadir_chat_phone', __( 'This number cannot be used for a new account.', 'hadir-chat' ) );
			} else {
				self::$registered_phone = $phone;
			}
			return $errors;
		}
		if ( self::fallback_for( $state, 'register', $phone ) ) {
			return $errors;
		}
		$errors->add( 'hadir_chat_phone', __( 'Verify your WhatsApp number with the code to create your account.', 'hadir-chat' ) );
		return $errors;
	}

	/**
	 * WooCommerce registration, the same rule.
	 *
	 * @param WP_Error $errors   The errors so far.
	 * @param string   $username The username.
	 * @param string   $email    The email.
	 * @return WP_Error
	 */
	public static function woocommerce_registration_errors( $errors, $username, $email ) {
		unset( $username, $email );
		return self::registration_errors( $errors );
	}

	/**
	 * The verified phone goes on the new user.
	 *
	 * @param int $user_id The new user.
	 * @return void
	 */
	public static function user_registered( $user_id ) {
		if ( '' !== self::$registered_phone ) {
			update_user_meta( $user_id, self::PHONE_META, self::$registered_phone );
			self::$registered_phone = '';
		}
	}

	/**
	 * Whether this browser verified this phone for this use in the last 15 minutes.
	 *
	 * @param array  $state   This browser's state.
	 * @param string $purpose The use.
	 * @param string $phone   E.164.
	 * @return bool
	 */
	private static function verified_for( $state, $purpose, $phone ) {
		$verified = isset( $state['verified'] ) ? (array) $state['verified'] : array();
		return '' !== $phone && isset( $verified['purpose'], $verified['phone'], $verified['at'] ) && $purpose === $verified['purpose'] &&
			$phone === $verified['phone'] && time() - (int) $verified['at'] < self::STATE_TTL;
	}

	/**
	 * Whether Hadir could not send codes for this phone and use just now.
	 *
	 * @param array  $state   This browser's state.
	 * @param string $purpose The use.
	 * @param string $phone   E.164.
	 * @return bool
	 */
	private static function fallback_for( $state, $purpose, $phone ) {
		$fallback = isset( $state['fallback'] ) ? (array) $state['fallback'] : array();
		return isset( $fallback['purpose'], $fallback['phone'] ) && $purpose === $fallback['purpose'] && $phone === $fallback['phone'];
	}

	// ---- profile -------------------------------------------------------------

	/**
	 * «Your WhatsApp number» on the user's own profile: what 2FA and the
	 * WhatsApp login use.
	 *
	 * @param WP_User $user The user (their own profile only).
	 * @return void
	 */
	public static function profile_section( $user ) {
		$purpose = self::on( '2fa' ) ? '2fa' : ( self::on( 'login' ) ? 'login' : '' );
		if ( '' === $purpose ) {
			return;
		}
		$phone = (string) get_user_meta( $user->ID, self::PHONE_META, true );
		echo '<h2>' . esc_html__( 'Your WhatsApp number', 'hadir-chat' ) . '</h2>';
		echo '<p>' . esc_html( '' !== $phone ? $phone : __( 'Not set yet.', 'hadir-chat' ) ) . '</p>';
		echo self::form( $purpose, array( 'profile' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
	}

	// ---- WooCommerce ---------------------------------------------------------

	/**
	 * My Account: the WhatsApp login under the password form.
	 *
	 * @return void
	 */
	public static function woocommerce_login() {
		if ( self::on( 'login' ) && ! is_user_logged_in() ) {
			echo '<div class="hadir-chat-otp-woocommerce"><p>' . esc_html__( 'Or log in with WhatsApp', 'hadir-chat' ) . '</p>' . self::form( 'login' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
		}
	}

	/**
	 * Checkout: verify the billing phone, shown for the payment methods that
	 * ask for it (hadir-chat-otp.js shows and hides it as the method changes).
	 *
	 * @return void
	 */
	public static function checkout_box() {
		if ( ! self::on( 'checkout' ) ) {
			return;
		}
		$modes = array_filter( (array) Hadir_Chat_Config::feature( 'otp', 'checkout' ) );
		printf(
			'<div class="hadir-chat-otp-checkout" data-modes="%1$s" hidden><h3>%2$s</h3><p class="hadir-chat-otp-checkout__required">%3$s</p>%4$s</div>',
			esc_attr( wp_json_encode( $modes ) ),
			esc_html__( 'Verify your phone', 'hadir-chat' ),
			esc_html__( 'This payment method needs your phone verified with a WhatsApp code.', 'hadir-chat' ),
			self::form( 'checkout', array( 'phone_name' => 'billing_phone' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
		);
	}

	/**
	 * A required method without the billing phone verified (or codes being
	 * unavailable for it) stops the order.
	 *
	 * @param array    $data   The posted checkout data.
	 * @param WP_Error $errors The errors.
	 * @return void
	 */
	public static function checkout_validation( $data, $errors ) {
		if ( ! self::on( 'checkout' ) ) {
			return;
		}
		$gateway = isset( $data['payment_method'] ) ? (string) $data['payment_method'] : '';
		if ( 'required' !== self::checkout_mode( $gateway ) ) {
			return;
		}
		$country = isset( $data['billing_country'] ) ? (string) $data['billing_country'] : '';
		$phone   = self::e164( isset( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '', $country );
		$state   = self::state();
		if ( self::verified_for( $state, 'checkout', $phone ) || self::fallback_for( $state, 'checkout', $phone ) ) {
			return;
		}
		$errors->add( 'hadir_chat_phone', __( 'Verify your phone with the WhatsApp code to use this payment method.', 'hadir-chat' ) );
	}

	/**
	 * A logged-in customer who verified their phone at checkout keeps it.
	 *
	 * @param int      $order_id    The order.
	 * @param array    $posted_data The posted data.
	 * @param WC_Order $order       The order.
	 * @return void
	 */
	public static function checkout_done( $order_id, $posted_data, $order ) {
		unset( $order_id, $posted_data );
		$user_id = $order instanceof WC_Order ? (int) $order->get_customer_id() : 0;
		if ( ! $user_id || '' !== (string) get_user_meta( $user_id, self::PHONE_META, true ) ) {
			return;
		}
		$state = self::state();
		$phone = self::e164( $order->get_billing_phone(), $order->get_billing_country() );
		if ( self::verified_for( $state, 'checkout', $phone ) && null === self::user_by_phone( $phone ) ) {
			update_user_meta( $user_id, self::PHONE_META, $phone );
		}
	}
}
