<?php
/**
 * The plugin's one admin page, «حاضر شات» / "Hadir Chat".
 *
 * Connection only: its status, the Hadir account, «ربط مع حاضر», the
 * fallback «رمز الربط» (paste the code when the way back from Hadir was
 * blocked), «ربط متجر WooCommerce» when WooCommerce runs here, «إنشاء قالب
 * التحقق» for WhatsApp login codes (Hadir_Chat_Otp_Template), and «فصل».
 * There are NO feature switches here: they are all in the Hadir dashboard,
 * and this page only shows what Hadir has switched on. A feature Hadir lists
 * in the configuration's `locked` (not on the account's plan) shows greyed
 * with «متاح من باقة انطلاقة», and a locked `otp` hides the template card.
 *
 * Every action needs `manage_options` and a nonce; the way back from Hadir
 * carries the `state` this page made for this user, checked before the code
 * is traded.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
final class Hadir_Chat_Admin {

	const PAGE       = 'hadir-chat';
	const CAPABILITY = 'manage_options';
	const STATE_KEY  = 'hadir_chat_state_';

	// Set at activation: the first admin page after it opens this page (owner, 2027-01-01).
	const ACTIVATED = 'hadir_chat_activated';

	// «فعّل الأساسيات» dismissed on this site.
	const BASICS_DISMISSED = 'hadir_chat_basics_dismissed';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'after_activation' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_hadir_chat_basics', array( __CLASS__, 'store_basics' ) );
		add_action( 'admin_post_hadir_chat_basics_dismiss', array( __CLASS__, 'dismiss_basics' ) );
		add_action( 'admin_post_hadir_chat_paste_code', array( __CLASS__, 'paste_code' ) );
		add_action( 'admin_post_hadir_chat_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_hadir_chat_connect_store', array( __CLASS__, 'connect_store' ) );
		add_action( 'admin_post_hadir_chat_otp_template', array( __CLASS__, 'create_otp_template' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HADIR_CHAT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The menu entry.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'Hadir Chat', 'hadir-chat' ),
			__( 'Hadir Chat', 'hadir-chat' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * A "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'hadir-chat' ) . '</a>' );
		return $links;
	}

	/**
	 * The page's own styles (logical properties: right-to-left ready).
	 *
	 * @param string $hook The current admin page.
	 * @return void
	 */
	public static function styles( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'hadir-chat-admin', HADIR_CHAT_URL . 'assets/css/hadir-chat-admin.css', array(), HADIR_CHAT_VERSION );
	}

	/**
	 * This page's URL.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Right after activation, the plugin's page opens (not on a bulk or
	 * network activation, and only for someone who may use it).
	 *
	 * @return void
	 */
	public static function after_activation() {
		if ( ! get_transient( self::ACTIVATED ) ) {
			return;
		}
		delete_transient( self::ACTIVATED );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress's own bulk-activation flag, read only.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * «ربط مع حاضر»: Hadir's consent page, with a state kept for this user
	 * for thirty minutes.
	 *
	 * @return string
	 */
	public static function connect_url() {
		$state = wp_generate_password( 32, false, false );
		set_transient( self::STATE_KEY . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'site'   => rawurlencode( home_url() ),
				'return' => rawurlencode( admin_url( 'admin.php' ) ),
				'state'  => rawurlencode( $state ),
			),
			Hadir_Chat_Api::base_url() . '/connect/wordpress'
		);
	}

	/**
	 * The way back from Hadir's consent page: ?page=hadir-chat&hadir_code=…&state=…
	 * (or hadir_error=access_denied).
	 *
	 * @return void
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the `state` below is this flow's CSRF token.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ! isset( $_GET['state'] ) ) {
			return;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$state    = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$expected = get_transient( self::STATE_KEY . get_current_user_id() );
		delete_transient( self::STATE_KEY . get_current_user_id() );
		if ( ! is_string( $expected ) || '' === $expected || ! hash_equals( $expected, $state ) ) {
			self::redirect( array( 'hadir_notice' => 'state' ) );
		}
		if ( isset( $_GET['hadir_error'] ) ) {
			self::redirect( array( 'hadir_notice' => 'denied' ) );
		}
		$code = isset( $_GET['hadir_code'] ) ? sanitize_text_field( wp_unslash( $_GET['hadir_code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		self::finish_exchange( $code );
	}

	/**
	 * «رمز الربط»: the code pasted by hand.
	 *
	 * @return void
	 */
	public static function paste_code() {
		self::guard( 'hadir_chat_paste_code' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$code = isset( $_POST['hadir_code'] ) ? sanitize_text_field( wp_unslash( $_POST['hadir_code'] ) ) : '';
		self::finish_exchange( $code );
	}

	/**
	 * Trades a code and comes back to the page with the outcome.
	 *
	 * @param string $code The one-time code.
	 * @return void
	 */
	private static function finish_exchange( $code ) {
		if ( '' === $code ) {
			self::redirect( array( 'hadir_notice' => 'invalid_code' ) );
		}
		$result = Hadir_Chat_Api::exchange( $code );
		if ( is_wp_error( $result ) ) {
			self::redirect( array( 'hadir_notice' => $result->get_error_message() ) );
		}
		Hadir_Chat_Config::flush();
		Hadir_Chat_Api::heartbeat();
		// The chat window goes on at «سماح»: cached pages must not hide it.
		Hadir_Chat_Config::purge_page_cache();
		// A WooCommerce site goes straight on to WooCommerce's own approval (owner, 2027-01-01).
		if ( Hadir_Chat_WooCommerce::active() ) {
			$config = Hadir_Chat_Config::get();
			if ( empty( $config['woocommerce']['connected'] ) ) {
				$url = Hadir_Chat_Api::woocommerce_authorize_url();
				if ( ! is_wp_error( $url ) ) {
					// The approval page is on this very site, so a safe redirect allows it.
					wp_safe_redirect( $url );
					exit;
				}
				self::redirect( array( 'hadir_notice' => 'store_' . sanitize_key( $url->get_error_message() ) ) );
			}
		}
		self::redirect( array( 'hadir_notice' => 'connected' ) );
	}

	/**
	 * «فعّل الأساسيات»: order messages and COD confirmation on, in one tap.
	 *
	 * @return void
	 */
	public static function store_basics() {
		self::guard( 'hadir_chat_basics' );
		$result = Hadir_Chat_Api::store_basics();
		if ( is_wp_error( $result ) ) {
			self::redirect( array( 'hadir_notice' => Hadir_Chat_Api::PLAN_ERROR === $result->get_error_message() ? Hadir_Chat_Api::PLAN_ERROR : 'basics_error' ) );
		}
		update_option( self::BASICS_DISMISSED, 1, false );
		Hadir_Chat_Config::flush();
		self::redirect( array( 'hadir_notice' => 'basics_on' ) );
	}

	/**
	 * «لاحقاً» on the basics card.
	 *
	 * @return void
	 */
	public static function dismiss_basics() {
		self::guard( 'hadir_chat_basics_dismiss' );
		update_option( self::BASICS_DISMISSED, 1, false );
		self::redirect( array() );
	}

	/**
	 * Why the chat window is not on, with the one action that fixes it, or null.
	 *
	 * @param array $saved      The exchange's channel_error and upgrade_url.
	 * @param int   $account_id The Hadir account's id.
	 * @return array|null { text, label, url, alt: [label, url]|null }
	 */
	public static function channel_problem( $saved, $account_id ) {
		$settings = Hadir_Chat_Api::base_url() . '/app/accounts/' . absint( $account_id ) . '/settings/integrations/wordpress';
		$billing  = '' !== $saved['upgrade_url'] ? $saved['upgrade_url'] : $settings;
		switch ( $saved['error'] ) {
			case 'limit_reached':
				return array(
					'text'  => __( 'The chat window is not on yet: your Hadir plan has no room for another website channel. Upgrade your plan, or use the website channel you already have for this site.', 'hadir-chat' ),
					'label' => __( 'Upgrade your plan', 'hadir-chat' ),
					'url'   => $billing,
					'alt'   => array( __( 'Use the channel you have', 'hadir-chat' ), $settings ),
				);
			case 'not_in_plan':
				return array(
					'text'  => __( 'The chat window is not on yet: your Hadir plan has no website channel. Upgrade your plan to turn it on.', 'hadir-chat' ),
					'label' => __( 'Upgrade your plan', 'hadir-chat' ),
					'url'   => $billing,
					'alt'   => null,
				);
			case '':
				return null;
			default:
				return array(
					'text'  => __( 'The chat window is not on yet: your Hadir account has several website channels. Pick the one for this site in Hadir and the chat goes on.', 'hadir-chat' ),
					'label' => __( 'Pick the channel in Hadir', 'hadir-chat' ),
					'url'   => $settings,
					'alt'   => null,
				);
		}
	}

	/**
	 * «فصل».
	 *
	 * @return void
	 */
	public static function disconnect() {
		self::guard( 'hadir_chat_disconnect' );
		Hadir_Chat_Api::disconnect( false );
		self::redirect( array( 'hadir_notice' => 'disconnected' ) );
	}

	/**
	 * «ربط متجر WooCommerce»: Hadir builds WooCommerce's own approval URL on
	 * this site (/wc-auth/v1/authorize), and the admin approves it there.
	 *
	 * @return void
	 */
	public static function connect_store() {
		self::guard( 'hadir_chat_connect_store' );
		$url = Hadir_Chat_Api::woocommerce_authorize_url();
		if ( is_wp_error( $url ) ) {
			self::redirect( array( 'hadir_notice' => 'store_' . sanitize_key( $url->get_error_message() ) ) );
		}
		// The approval page is on this very site, so a safe redirect allows it.
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * «إنشاء قالب التحقق»: the administrator's explicit click, the only way the
	 * template is ever created. Hadir allows one attempt per account.
	 *
	 * @return void
	 */
	public static function create_otp_template() {
		self::guard( 'hadir_chat_otp_template' );
		if ( Hadir_Chat_Config::locked( 'otp' ) ) {
			self::redirect( array( 'hadir_notice' => 'template_unavailable' ) );
		}
		$answer = Hadir_Chat_Otp_Template::create();
		if ( is_wp_error( $answer ) ) {
			self::redirect( array( 'hadir_notice' => Hadir_Chat_Api::PLAN_ERROR === $answer->get_error_message() ? Hadir_Chat_Api::PLAN_ERROR : 'template_error' ) );
		}
		self::redirect( array( 'hadir_notice' => Hadir_Chat_Otp_Template::notice_key( $answer ) ) );
	}

	/**
	 * Capability and nonce for a form action.
	 *
	 * @param string $action The nonce action.
	 * @return void
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'hadir-chat' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the page.
	 *
	 * @param array $args Query arguments.
	 * @return void
	 */
	private static function redirect( $args ) {
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * The message for a ?hadir_notice=…, or null.
	 *
	 * @param string $notice The notice key.
	 * @return array|null [ type, text ]
	 */
	private static function notice( $notice ) {
		$texts = array(
			'connected'                         => array( 'success', __( 'Your site is connected to Hadir. The chat window is live on your site, and your team answers its chats in Hadir.', 'hadir-chat' ) ),
			'basics_on'                         => array( 'success', __( 'Order messages and COD confirmation are on. Change them any time in Hadir, in the store\'s notifications.', 'hadir-chat' ) ),
			'basics_error'                      => array( 'error', __( 'The basics could not be turned on. Try again, or turn them on in Hadir, in the store\'s notifications.', 'hadir-chat' ) ),
			'disconnected'                      => array( 'success', __( 'Your site was disconnected from Hadir.', 'hadir-chat' ) ),
			'denied'                            => array( 'warning', __( 'The connection was not approved in Hadir.', 'hadir-chat' ) ),
			'state'                             => array( 'error', __( 'The connection expired. Press «Connect to Hadir» again.', 'hadir-chat' ) ),
			'invalid_code'                      => array( 'error', __( 'This connect code is not valid or has expired. Press «Connect to Hadir» again.', 'hadir-chat' ) ),
			'site_mismatch'                     => array( 'error', __( 'This connect code was made for another site.', 'hadir-chat' ) ),
			'not_allowed'                       => array( 'error', __( 'Your Hadir account cannot connect this site. Ask an administrator of your Hadir account.', 'hadir-chat' ) ),
			'store_connected'                   => array( 'success', __( 'Your WooCommerce store is connected to Hadir. Orders arrive in the background.', 'hadir-chat' ) ),
			'store_no_room'                     => array( 'error', __( 'Your Hadir plan has no store left. Add a store to your plan, then try again.', 'hadir-chat' ) ),
			'store_unavailable'                 => array( 'error', __( 'WooCommerce stores are not available for your Hadir account yet.', 'hadir-chat' ) ),
			'store_invalid_site'                => array( 'error', __( 'Hadir could not reach this site over HTTPS.', 'hadir-chat' ) ),
			'template_created'                  => array( 'success', __( 'Your verification template was sent to Meta for review.', 'hadir-chat' ) ),
			'template_already_attempted'        => array( 'warning', __( 'The verification template was already requested for this Hadir account. It can be requested only once.', 'hadir-chat' ) ),
			'template_already_exists'           => array( 'info', __( 'Your Hadir account already has a verification template.', 'hadir-chat' ) ),
			'template_no_whatsapp'              => array( 'info', __( 'Connect your WhatsApp number in Hadir first. Nothing was requested.', 'hadir-chat' ) ),
			'template_template_create_disabled' => array( 'warning', __( 'Hadir has paused creating WhatsApp templates for now. Nothing was requested; you can try again later.', 'hadir-chat' ) ),
			'template_safety_blocked'           => array( 'warning', __( 'Your WhatsApp number cannot take a new template yet. Nothing was requested; try again in a few days.', 'hadir-chat' ) ),
			'template_unavailable'              => array( 'warning', __( 'The verification template cannot be requested right now. Nothing was requested.', 'hadir-chat' ) ),
			'template_error'                    => array( 'error', __( 'Hadir could not be reached. Try again.', 'hadir-chat' ) ),
		);
		if ( isset( $texts[ $notice ] ) ) {
			return $texts[ $notice ];
		}
		// Not on the account's plan (Hadir decides): a neutral note, not an error.
		if ( Hadir_Chat_Api::PLAN_ERROR === $notice || 'store_' . Hadir_Chat_Api::PLAN_ERROR === $notice ) {
			return array( 'info', Hadir_Chat_Api::plan_notice() );
		}
		return '' === $notice ? null : array( 'error', __( 'Something went wrong. Try again.', 'hadir-chat' ) );
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$notice_key = isset( $_GET['hadir_notice'] ) ? sanitize_key( wp_unslash( $_GET['hadir_notice'] ) ) : '';
		if ( isset( $_GET['hadir_woocommerce'] ) && isset( $_GET['success'] ) ) {
			$notice_key = '1' === $_GET['success'] ? 'store_connected' : 'denied';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$notice    = self::notice( $notice_key );
		$connected = Hadir_Chat_Api::connected();
		$account   = (array) get_option( Hadir_Chat_Api::OPTION_ACCOUNT, array() );
		$config    = $connected ? Hadir_Chat_Config::get() : array();
		$locked    = Hadir_Chat_Config::locked_in( $config );
		$upgrade   = Hadir_Chat_Config::upgrade_text(
			isset( $config['upgrade_label'] ) ? $config['upgrade_label'] : null,
			get_user_locale(),
			__( 'Available from the Start plan', 'hadir-chat' )
		);
		$https     = 0 === strpos( home_url(), 'https://' ) && 0 === strpos( admin_url(), 'https://' );
		if ( $connected && ! empty( $config['widget']['enabled'] ) ) {
			delete_option( Hadir_Chat_Api::OPTION_CHANNEL );
		}
		$problem = $connected ? self::channel_problem( Hadir_Chat_Api::channel_error(), isset( $account['account_id'] ) ? $account['account_id'] : 0 ) : null;
		?>
		<div class="wrap hadir-chat-admin">
			<h1><?php esc_html_e( 'Hadir Chat', 'hadir-chat' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $connected ) : ?>
				<div class="hadir-chat-card">
					<h2><?php esc_html_e( 'Connect to Hadir', 'hadir-chat' ); ?></h2>
					<p><?php esc_html_e( 'Connect this site to your Hadir account in one click. No password is stored on this site: Hadir gives it its own access key, which you can revoke from either side.', 'hadir-chat' ); ?></p>
					<?php if ( $https ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( self::connect_url() ); ?>"><?php esc_html_e( 'Connect to Hadir', 'hadir-chat' ); ?></a></p>
					<?php else : ?>
						<p class="hadir-chat-warning"><?php esc_html_e( 'Your site must use HTTPS before it can be connected to Hadir.', 'hadir-chat' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="hadir-chat-card">
					<h2><?php esc_html_e( 'Connect code', 'hadir-chat' ); ?></h2>
					<p><?php esc_html_e( 'If the way back from Hadir was blocked, copy the value after "hadir_code=" from the address you landed on and paste it here within five minutes.', 'hadir-chat' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'hadir_chat_paste_code' ); ?>
						<input type="hidden" name="action" value="hadir_chat_paste_code" />
						<label for="hadir-chat-code" class="screen-reader-text"><?php esc_html_e( 'Connect code', 'hadir-chat' ); ?></label>
						<input type="text" id="hadir-chat-code" name="hadir_code" class="regular-text" dir="ltr" autocomplete="off" required />
						<?php submit_button( __( 'Connect', 'hadir-chat' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>
			<?php else : ?>
				<?php if ( Hadir_Chat_Api::plan_locked() ) : ?>
					<div class="notice notice-info inline hadir-chat-plan"><p><?php echo esc_html( Hadir_Chat_Api::plan_notice() ); ?></p></div>
				<?php endif; ?>

				<?php if ( $problem ) : ?>
					<div class="notice notice-warning inline hadir-chat-channel-problem">
						<p><?php echo esc_html( $problem['text'] ); ?></p>
						<p>
							<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $problem['url'] ); ?>"><?php echo esc_html( $problem['label'] ); ?></a>
							<?php if ( $problem['alt'] ) : ?>
								<a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $problem['alt'][1] ); ?>"><?php echo esc_html( $problem['alt'][0] ); ?></a>
							<?php endif; ?>
						</p>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $config['woocommerce']['connected'] ) && ! empty( $config['woocommerce']['basics_offered'] ) && ! get_option( self::BASICS_DISMISSED ) ) : ?>
					<div class="hadir-chat-card hadir-chat-basics">
						<h2><?php esc_html_e( 'Turn on the basics', 'hadir-chat' ); ?></h2>
						<p><?php esc_html_e( 'Your store is connected, and nothing is sent to your customers yet. One tap turns on order messages and COD confirmation, on the channels your Hadir plan includes.', 'hadir-chat' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hadir-chat-inline">
							<?php wp_nonce_field( 'hadir_chat_basics' ); ?>
							<input type="hidden" name="action" value="hadir_chat_basics" />
							<?php submit_button( __( 'Turn on the basics', 'hadir-chat' ), 'primary', 'submit', false ); ?>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hadir-chat-inline">
							<?php wp_nonce_field( 'hadir_chat_basics_dismiss' ); ?>
							<input type="hidden" name="action" value="hadir_chat_basics_dismiss" />
							<?php submit_button( __( 'Not now', 'hadir-chat' ), 'secondary', 'submit', false ); ?>
						</form>
					</div>
				<?php endif; ?>

				<div class="hadir-chat-card">
					<h2><?php esc_html_e( 'Connected', 'hadir-chat' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: the Hadir account's name. */
							esc_html__( 'Hadir account: %s', 'hadir-chat' ),
							'<strong>' . esc_html( isset( $account['name'] ) ? $account['name'] : '' ) . '</strong>'
						);
						?>
					</p>
					<ul class="hadir-chat-status">
						<?php
						// [ label, on, the feature Hadir may list in `locked` ].
						$rows = array(
							array( __( 'Chat window', 'hadir-chat' ), ! empty( $config['widget']['enabled'] ), null ),
							array( __( 'Forms to Hadir', 'hadir-chat' ), ! empty( $config['forms'] ), null ),
							array( __( 'Hadir AI learns from the site', 'hadir-chat' ), ! empty( $config['knowledge']['enabled'] ), 'ai_knowledge' ),
							array( __( 'WhatsApp codes', 'hadir-chat' ), ! empty( $config['otp']['enabled'] ), 'otp' ),
						);
						if ( Hadir_Chat_WooCommerce::active() ) {
							$rows[] = array( __( 'WooCommerce store', 'hadir-chat' ), ! empty( $config['woocommerce']['connected'] ), null );
							$rows[] = array( __( 'Abandoned cart', 'hadir-chat' ), ! empty( $config['woocommerce']['abandoned_cart'] ), 'abandoned_cart' );
							$rows[] = array( __( 'Notify me when available', 'hadir-chat' ), ! empty( $config['woocommerce']['back_in_stock'] ), 'back_in_stock' );
						}
						foreach ( $rows as $row ) :
							list( $label, $on, $lock ) = $row;
							if ( null !== $lock && in_array( $lock, $locked, true ) ) :
								?>
								<li class="hadir-chat-locked" aria-disabled="true">
									<span><?php echo esc_html( $label ); ?></span>
									<span class="hadir-chat-off"><?php echo esc_html( $upgrade ); ?></span>
								</li>
								<?php
								continue;
							endif;
							?>
							<li>
								<span><?php echo esc_html( $label ); ?></span>
								<span class="<?php echo esc_attr( $on ? 'hadir-chat-on' : 'hadir-chat-off' ); ?>"><?php echo esc_html( $on ? __( 'On', 'hadir-chat' ) : __( 'Off', 'hadir-chat' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p><?php esc_html_e( 'The chat window works as soon as you connect. Change anything in your Hadir dashboard, on the WordPress page; changes reach this site within a minute.', 'hadir-chat' ); ?></p>
					<?php if ( ! empty( $account['account_id'] ) ) : ?>
						<p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( Hadir_Chat_Api::base_url() . '/app/accounts/' . absint( $account['account_id'] ) . '/settings/integrations/wordpress' ); ?>"><?php esc_html_e( 'Open settings in Hadir', 'hadir-chat' ); ?></a></p>
					<?php endif; ?>
				</div>

				<?php if ( Hadir_Chat_WooCommerce::active() && empty( $config['woocommerce']['connected'] ) ) : ?>
					<div class="hadir-chat-card">
						<h2><?php esc_html_e( 'Connect your WooCommerce store', 'hadir-chat' ); ?></h2>
						<p><?php esc_html_e( 'Your team sees each customer\'s orders in Hadir\'s conversations and can act on them. WooCommerce asks you to approve Hadir on the next page. Connecting uses one store of your Hadir plan.', 'hadir-chat' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'hadir_chat_connect_store' ); ?>
							<input type="hidden" name="action" value="hadir_chat_connect_store" />
							<?php submit_button( __( 'Connect WooCommerce store', 'hadir-chat' ), 'primary', 'submit', false ); ?>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( ! Hadir_Chat_Api::plan_locked() && ! in_array( 'otp', $locked, true ) ) : ?>
					<?php self::render_otp_template(); ?>
				<?php endif; ?>

				<div class="hadir-chat-card">
					<h2><?php esc_html_e( 'Disconnect', 'hadir-chat' ); ?></h2>
					<p><?php esc_html_e( 'The chat window disappears from this site at once and WhatsApp codes stop. Your conversations stay in Hadir.', 'hadir-chat' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'hadir_chat_disconnect' ); ?>
						<input type="hidden" name="action" value="hadir_chat_disconnect" />
						<?php submit_button( __( 'Disconnect', 'hadir-chat' ), 'delete', 'submit', false ); ?>
					</form>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The status label for a template state.
	 *
	 * @param string $state The state.
	 * @return string
	 */
	private static function template_state_label( $state ) {
		$labels = array(
			'not_started' => __( 'Not requested yet', 'hadir-chat' ),
			'no_whatsapp' => __( 'No WhatsApp number connected', 'hadir-chat' ),
			'pending'     => __( 'Under review by Meta', 'hadir-chat' ),
			'approved'    => __( 'Approved', 'hadir-chat' ),
			'rejected'    => __( 'Rejected by Meta', 'hadir-chat' ),
			'failed'      => __( 'Not completed', 'hadir-chat' ),
		);
		return isset( $labels[ $state ] ) ? $labels[ $state ] : __( 'Unknown', 'hadir-chat' );
	}

	/**
	 * «قالب التحقق»: the state, Meta's reason when rejected, and the button
	 * while no attempt was made.
	 *
	 * @return void
	 */
	private static function render_otp_template() {
		$data = Hadir_Chat_Otp_Template::status();
		$view = is_wp_error( $data ) ? null : Hadir_Chat_Otp_Template::view( $data );
		$tone = array(
			'approved' => 'hadir-chat-on',
			'rejected' => 'hadir-chat-warning',
			'failed'   => 'hadir-chat-warning',
		);
		?>
		<div class="hadir-chat-card hadir-chat-template">
			<h2><?php esc_html_e( 'WhatsApp verification template', 'hadir-chat' ); ?></h2>
			<p><?php esc_html_e( 'WhatsApp login codes are sent from your own WhatsApp number with a verification template that Meta must approve first.', 'hadir-chat' ); ?></p>
			<?php if ( null === $view ) : ?>
				<p><?php esc_html_e( 'The template\'s state could not be read from Hadir right now.', 'hadir-chat' ); ?></p>
			<?php else : ?>
				<ul class="hadir-chat-status">
					<li>
						<span><?php esc_html_e( 'Status', 'hadir-chat' ); ?></span>
						<span class="<?php echo esc_attr( isset( $tone[ $view['state'] ] ) ? $tone[ $view['state'] ] : 'hadir-chat-off' ); ?>"><?php echo esc_html( self::template_state_label( $view['state'] ) ); ?></span>
					</li>
					<?php
					$names = array(
						'ar' => __( 'Arabic', 'hadir-chat' ),
						'en' => __( 'English', 'hadir-chat' ),
					);
					foreach ( $view['languages'] as $lang => $row ) :
						?>
						<li>
							<span><?php echo esc_html( $names[ $lang ] ); ?></span>
							<span><?php echo esc_html( self::template_state_label( $row['status'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( 'rejected' === $view['state'] || 'failed' === $view['state'] ) : ?>
					<?php if ( '' !== $view['reason'] ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: Meta's reason, as Meta wrote it. */
								esc_html__( 'Reason: %s', 'hadir-chat' ),
								'<bdi dir="auto">' . esc_html( $view['reason'] ) . '</bdi>'
							);
							?>
						</p>
					<?php endif; ?>
					<p><?php esc_html_e( 'The template is requested only once per Hadir account and is not sent again. Contact Hadir support if you need help.', 'hadir-chat' ); ?></p>
				<?php elseif ( 'pending' === $view['state'] ) : ?>
					<p><?php esc_html_e( 'Meta usually reviews it within minutes, sometimes up to 24 hours. This page shows the result.', 'hadir-chat' ); ?></p>
				<?php elseif ( 'approved' === $view['state'] ) : ?>
					<p><?php esc_html_e( 'WhatsApp login codes can be sent once you switch them on in your Hadir dashboard.', 'hadir-chat' ); ?></p>
				<?php elseif ( 'no_whatsapp' === $view['state'] ) : ?>
					<p><?php esc_html_e( 'Connect your WhatsApp number in your Hadir dashboard to send login codes from it.', 'hadir-chat' ); ?></p>
				<?php endif; ?>
				<?php if ( 'dashboard' === $view['source'] && 'not_started' !== $view['state'] && 'no_whatsapp' !== $view['state'] ) : ?>
					<p><?php esc_html_e( 'This template was created from your Hadir dashboard.', 'hadir-chat' ); ?></p>
				<?php endif; ?>
				<?php if ( 'not_started' === $view['state'] ) : ?>
					<?php if ( $view['create_disabled'] ) : ?>
						<p><?php esc_html_e( 'Hadir has paused creating WhatsApp templates for now. Try again later.', 'hadir-chat' ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'You can request it only once. If Meta rejects it, it is not sent again.', 'hadir-chat' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Request the verification template now? This can be done only once.', 'hadir-chat' ) ); ?>');">
							<?php wp_nonce_field( 'hadir_chat_otp_template' ); ?>
							<input type="hidden" name="action" value="hadir_chat_otp_template" />
							<?php submit_button( __( 'Create verification template', 'hadir-chat' ), 'primary', 'submit', false, $view['can_create'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
						</form>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Normal WordPress login keeps working whatever the template\'s state.', 'hadir-chat' ); ?></p>
		</div>
		<?php
	}
}
