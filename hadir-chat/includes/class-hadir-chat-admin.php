<?php
/**
 * The plugin's one admin page, «حاضر شات» / "Hadir Chat".
 *
 * Connection only: its status, the Hadir account, «ربط مع حاضر», the
 * fallback «رمز الربط» (paste the code when the way back from Hadir was
 * blocked), «ربط متجر WooCommerce» when WooCommerce runs here, and «فصل».
 * There are NO feature switches here: they are all in the Hadir dashboard,
 * and this page only shows what Hadir has switched on.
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

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_hadir_chat_paste_code', array( __CLASS__, 'paste_code' ) );
		add_action( 'admin_post_hadir_chat_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_hadir_chat_connect_store', array( __CLASS__, 'connect_store' ) );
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
		self::redirect( array( 'hadir_notice' => 'connected' ) );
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
			'connected'          => array( 'success', __( 'Your site is connected to Hadir. Choose what it shows in your Hadir dashboard.', 'hadir-chat' ) ),
			'disconnected'       => array( 'success', __( 'Your site was disconnected from Hadir.', 'hadir-chat' ) ),
			'denied'             => array( 'warning', __( 'The connection was not approved in Hadir.', 'hadir-chat' ) ),
			'state'              => array( 'error', __( 'The connection expired. Press «Connect to Hadir» again.', 'hadir-chat' ) ),
			'invalid_code'       => array( 'error', __( 'This connect code is not valid or has expired. Press «Connect to Hadir» again.', 'hadir-chat' ) ),
			'site_mismatch'      => array( 'error', __( 'This connect code was made for another site.', 'hadir-chat' ) ),
			'not_allowed'        => array( 'error', __( 'Your Hadir account cannot connect this site. Ask an administrator of your Hadir account.', 'hadir-chat' ) ),
			'store_connected'    => array( 'success', __( 'Your WooCommerce store is connected to Hadir. Orders arrive in the background.', 'hadir-chat' ) ),
			'store_no_room'      => array( 'error', __( 'Your Hadir plan has no store left. Add a store to your plan, then try again.', 'hadir-chat' ) ),
			'store_unavailable'  => array( 'error', __( 'WooCommerce stores are not available for your Hadir account yet.', 'hadir-chat' ) ),
			'store_invalid_site' => array( 'error', __( 'Hadir could not reach this site over HTTPS.', 'hadir-chat' ) ),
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
		$https     = 0 === strpos( home_url(), 'https://' ) && 0 === strpos( admin_url(), 'https://' );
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
						$rows = array(
							__( 'Chat window', 'hadir-chat' )         => ! empty( $config['widget']['enabled'] ),
							__( 'Forms to Hadir', 'hadir-chat' )      => ! empty( $config['forms'] ),
							__( 'Hadir AI learns from the site', 'hadir-chat' ) => ! empty( $config['knowledge']['enabled'] ),
							__( 'WhatsApp codes', 'hadir-chat' )      => ! empty( $config['otp']['enabled'] ),
						);
						if ( Hadir_Chat_WooCommerce::active() ) {
							$rows[ __( 'WooCommerce store', 'hadir-chat' ) ]        = ! empty( $config['woocommerce']['connected'] );
							$rows[ __( 'Abandoned cart', 'hadir-chat' ) ]           = ! empty( $config['woocommerce']['abandoned_cart'] );
							$rows[ __( 'Notify me when available', 'hadir-chat' ) ] = ! empty( $config['woocommerce']['back_in_stock'] );
						}
						foreach ( $rows as $label => $on ) :
							?>
							<li>
								<span><?php echo esc_html( $label ); ?></span>
								<span class="<?php echo esc_attr( $on ? 'hadir-chat-on' : 'hadir-chat-off' ); ?>"><?php echo esc_html( $on ? __( 'On', 'hadir-chat' ) : __( 'Off', 'hadir-chat' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<p><?php esc_html_e( 'Every option is chosen in your Hadir dashboard, on the WordPress page. Changes reach this site within a minute.', 'hadir-chat' ); ?></p>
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
}
