<?php
/**
 * WooCommerce, only when WooCommerce is active on this site AND Hadir has
 * switched the feature on for this site (both off by default):
 *
 *   Abandoned cart: a consent box at checkout. Only after the shopper ticks
 *                   it is their phone/email and cart sent to Hadir (once they
 *                   typed one), and an order placed afterwards marks the cart
 *                   recovered. Nothing is sent without the tick.
 *   Back in stock: «أعلمني عند التوفر» on a sold-out product: phone, a
 *                   consent box, and Hadir tells them when it is back.
 *
 * Classic and block checkout. The block checkout (Cart & Checkout blocks,
 * Store API) gets the consent box through WooCommerce's additional checkout
 * fields (8.9+); a small script reads the consent and the contact from the
 * block checkout's own data stores and reports the cart through the same
 * admin-ajax action, consent rule, limit and payload as the classic one.
 * Either checkout marks the cart recovered when the order is placed.
 *
 * Every browser call is an admin-ajax action with a nonce and a per-IP limit;
 * the request to Hadir is made by this server with the site token, which
 * never reaches the browser. Connecting the store itself (orders, order
 * actions) is WooCommerce's own REST key grant, made from the admin page.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce features.
 */
final class Hadir_Chat_WooCommerce {

	const SESSION_TOKEN = 'hadir_chat_cart_token';
	const CONSENT_FIELD = 'hadir_chat_cart_consent';
	const BLOCK_FIELD   = 'hadir-chat/cart-consent';
	const RATE_LIMIT    = 20;
	const PLUGIN        = 'woocommerce/woocommerce.php';

	/**
	 * Whether WooCommerce runs on this site.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * WooCommerce's state after a plugin was (de)activated: true or false when
	 * the plugin is WooCommerce itself, null for any other. Pure PHP.
	 *
	 * @param string $plugin    The plugin's basename.
	 * @param bool   $activated Activated (true) or deactivated (false).
	 * @return bool|null
	 */
	public static function state_after( $plugin, $activated ) {
		return self::PLUGIN === $plugin ? (bool) $activated : null;
	}

	/**
	 * `activated_plugin`: WooCommerce came on. Its hooks load from the next
	 * request; the store connection in Hadir is untouched, so no reconnect.
	 *
	 * @param string $plugin The plugin's basename.
	 * @return void
	 */
	public static function plugin_activated( $plugin ) {
		self::report( self::state_after( $plugin, true ) );
	}

	/**
	 * `deactivated_plugin`: WooCommerce went off. The site keeps its
	 * WordPress features; the store features stop with WooCommerce.
	 *
	 * @param string $plugin The plugin's basename.
	 * @return void
	 */
	public static function plugin_deactivated( $plugin ) {
		self::report( self::state_after( $plugin, false ) );
	}

	/**
	 * Tells Hadir at once (without waiting for the answer) and re-reads the
	 * configuration on the next request.
	 *
	 * @param bool|null $active WooCommerce's new state, or null (not WooCommerce).
	 * @return void
	 */
	private static function report( $active ) {
		if ( null === $active ) {
			return;
		}
		Hadir_Chat_Config::flush();
		Hadir_Chat_Api::heartbeat( $active, false );
	}

	/**
	 * The enabled payment methods, for the checkout code picker in Hadir.
	 *
	 * @return array [{id, title}]
	 */
	public static function gateways() {
		if ( ! self::active() || ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		$list = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$list[] = array(
					'id'    => $gateway->id,
					'title' => wp_strip_all_tags( $gateway->get_title() ),
				);
			}
		}
		return $list;
	}

	/**
	 * Hooks, only with WooCommerce.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'consent_box' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'stock_form' ), 31 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'order_placed' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ) );
		add_action( 'woocommerce_init', array( __CLASS__, 'block_consent_field' ) );
		foreach ( array( 'hadir_chat_cart', 'hadir_chat_stock' ) as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $action ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Whether a WooCommerce switch is on in Hadir.
	 *
	 * @param string $key abandoned_cart or back_in_stock.
	 * @return bool
	 */
	public static function on( $key ) {
		return Hadir_Chat_Config::on( 'woocommerce', 'connected' ) && Hadir_Chat_Config::on( 'woocommerce', $key );
	}

	/**
	 * The consent text, the same everywhere.
	 *
	 * @return string
	 */
	public static function consent_text() {
		return __( 'If I do not complete my order, the store may remind me about my cart on WhatsApp or by email.', 'hadir-chat' );
	}

	/**
	 * Classic checkout: the consent box, unticked.
	 *
	 * @return void
	 */
	public static function consent_box() {
		if ( ! self::on( 'abandoned_cart' ) ) {
			return;
		}
		printf(
			'<p class="form-row hadir-chat-consent"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="%1$s" id="%1$s" value="1" /> <span>%2$s</span></label></p>',
			esc_attr( self::CONSENT_FIELD ),
			esc_html( self::consent_text() )
		);
	}

	/**
	 * Block checkout: the same consent as an additional checkout field.
	 *
	 * @return void
	 */
	public static function block_consent_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! self::on( 'abandoned_cart' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_FIELD,
				'label'    => self::consent_text(),
				'location' => 'order',
				'type'     => 'checkbox',
			)
		);
	}

	/**
	 * The two small scripts, only where they are needed.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$data = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'hadir_chat_public' ),
		);
		if ( self::on( 'abandoned_cart' ) && function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() ) {
			$blocks = self::block_checkout();
			$handle = self::checkout_script( $blocks );
			$file   = $blocks ? 'hadir-chat-checkout-blocks.js' : 'hadir-chat-checkout.js';
			$deps   = $blocks ? array( 'wp-data', 'wc-blocks-data-store' ) : array();
			wp_enqueue_script( $handle, HADIR_CHAT_URL . 'assets/js/' . $file, $deps, HADIR_CHAT_VERSION, true );
			wp_localize_script(
				$handle,
				'hadirChatCheckout',
				$data + array(
					'field'      => self::CONSENT_FIELD,
					'blockField' => self::BLOCK_FIELD,
				)
			);
		}
		if ( self::on( 'back_in_stock' ) && function_exists( 'is_product' ) && is_product() ) {
			wp_enqueue_style( 'hadir-chat', HADIR_CHAT_URL . 'assets/css/hadir-chat.css', array(), HADIR_CHAT_VERSION );
			wp_enqueue_script( 'hadir-chat-stock', HADIR_CHAT_URL . 'assets/js/hadir-chat-stock.js', array(), HADIR_CHAT_VERSION, true );
			wp_localize_script(
				'hadir-chat-stock',
				'hadirChatStock',
				$data + array(
					'done'  => __( 'Thank you. We will tell you when it is back.', 'hadir-chat' ),
					'error' => __( 'That did not work. Check your number and try again.', 'hadir-chat' ),
				)
			);
		}
	}

	/**
	 * Whether this checkout page is the block checkout.
	 *
	 * @return bool
	 */
	private static function block_checkout() {
		$page = get_queried_object_id();
		return $page > 0 && function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', $page );
	}

	/**
	 * The abandoned-cart script for a checkout: the block checkout's reads
	 * WooCommerce's data stores, the classic one the form fields. Pure PHP.
	 *
	 * @param bool $blocks The block checkout.
	 * @return string The script handle.
	 */
	public static function checkout_script( $blocks ) {
		return $blocks ? 'hadir-chat-checkout-blocks' : 'hadir-chat-checkout';
	}

	/**
	 * The contact a cart may be reported with, or null: nothing without the
	 * consent, and a phone or an email is enough (an email-only cart is
	 * reported too). The values come sanitised. Pure PHP.
	 *
	 * @param bool  $consent The shopper ticked the consent box.
	 * @param array $fields  phone, email, first_name, last_name, country.
	 * @return array|null {phone, email, name, country}
	 */
	public static function cart_contact( $consent, $fields ) {
		if ( ! $consent || ! is_array( $fields ) ) {
			return null;
		}
		$get   = static function ( $key ) use ( $fields ) {
			return isset( $fields[ $key ] ) && is_string( $fields[ $key ] ) ? trim( $fields[ $key ] ) : '';
		};
		$phone = $get( 'phone' );
		$email = $get( 'email' );
		if ( '' === $phone && '' === $email ) {
			return null;
		}
		return array(
			'phone'   => $phone,
			'email'   => $email,
			'name'    => trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
			'country' => $get( 'country' ),
		);
	}

	/**
	 * «أعلمني عند التوفر» on a product that is out of stock.
	 *
	 * @return void
	 */
	public static function stock_form() {
		global $product;
		if ( ! self::on( 'back_in_stock' ) || ! $product instanceof WC_Product || $product->is_in_stock() ) {
			return;
		}
		?>
		<form class="hadir-chat-stock" data-product="<?php echo esc_attr( $product->get_id() ); ?>">
			<p class="hadir-chat-stock__title"><?php esc_html_e( 'Notify me when available', 'hadir-chat' ); ?></p>
			<label class="screen-reader-text" for="hadir-chat-stock-phone"><?php esc_html_e( 'Your WhatsApp number', 'hadir-chat' ); ?></label>
			<input type="tel" id="hadir-chat-stock-phone" name="phone" dir="ltr" required placeholder="<?php esc_attr_e( 'Your WhatsApp number', 'hadir-chat' ); ?>" />
			<label class="hadir-chat-stock__consent">
				<input type="checkbox" name="consent" value="1" required />
				<span><?php esc_html_e( 'I agree to receive one message from the store when this product is back.', 'hadir-chat' ); ?></span>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Notify me when available', 'hadir-chat' ); ?></button>
			<p class="hadir-chat-stock__result" role="status" aria-live="polite"></p>
		</form>
		<?php
	}

	/**
	 * AJAX: the shopper ticked the consent and typed a phone or an email.
	 *
	 * @return void
	 */
	public static function hadir_chat_cart() {
		self::public_guard();
		if ( ! self::on( 'abandoned_cart' ) || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			wp_send_json_error( null, 404 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in public_guard().
		$contact = self::cart_contact(
			! empty( $_POST['consent'] ),
			array(
				'phone'      => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
				'email'      => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
				'first_name' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
				'last_name'  => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
				'country'    => isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( null === $contact ) {
			wp_send_json_error( null, 400 );
		}
		$cart = WC()->cart;
		if ( $cart->is_empty() ) {
			wp_send_json_error( null, 400 );
		}
		$items = array();
		foreach ( $cart->get_cart() as $line ) {
			$item_product = isset( $line['data'] ) ? $line['data'] : null;
			if ( ! $item_product instanceof WC_Product ) {
				continue;
			}
			$image   = wp_get_attachment_image_url( $item_product->get_image_id(), 'thumbnail' );
			$items[] = array(
				'name'       => $item_product->get_name(),
				'quantity'   => (int) $line['quantity'],
				'total'      => wc_format_decimal( $line['line_total'] + $line['line_tax'], wc_get_price_decimals() ),
				'product_id' => (string) $item_product->get_id(),
				'thumbnail'  => $image ? $image : null,
			);
		}
		$result = Hadir_Chat_Api::event(
			array(
				'type' => 'cart.updated',
				'cart' => array(
					'token'        => self::cart_token(),
					'phone'        => $contact['phone'],
					'email'        => $contact['email'],
					'name'         => $contact['name'],
					'country'      => '' !== $contact['country'] ? $contact['country'] : WC()->countries->get_base_country(),
					'consent'      => true,
					'total'        => wc_format_decimal( $cart->get_total( 'edit' ), wc_get_price_decimals() ),
					'currency'     => get_woocommerce_currency(),
					'checkout_url' => wc_get_checkout_url(),
					'items'        => $items,
				),
			)
		);
		is_wp_error( $result ) ? wp_send_json_error( null, 502 ) : wp_send_json_success();
	}

	/**
	 * AJAX: «أعلمني عند التوفر».
	 *
	 * @return void
	 */
	public static function hadir_chat_stock() {
		self::public_guard();
		if ( ! self::on( 'back_in_stock' ) ) {
			wp_send_json_error( null, 404 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in public_guard().
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$phone      = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$consent    = ! empty( $_POST['consent'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $consent || '' === $phone || ! $product instanceof WC_Product || $product->is_in_stock() ) {
			wp_send_json_error( null, 400 );
		}
		$result = Hadir_Chat_Api::event(
			array(
				'type'    => 'stock.subscribe',
				'request' => array(
					'product_id'   => (string) $product->get_id(),
					'product_name' => $product->get_name(),
					'product_url'  => get_permalink( $product->get_id() ),
					'phone'        => $phone,
					'country'      => WC()->countries->get_base_country(),
					'consent'      => true,
				),
			)
		);
		is_wp_error( $result ) ? wp_send_json_error( null, 502 ) : wp_send_json_success();
	}

	/**
	 * An order was placed: the cart this session reported is recovered.
	 *
	 * @return void
	 */
	public static function order_placed() {
		if ( ! self::on( 'abandoned_cart' ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$token = WC()->session->get( self::SESSION_TOKEN );
		if ( empty( $token ) ) {
			return;
		}
		Hadir_Chat_Api::event(
			array(
				'type'  => 'cart.recovered',
				'token' => (string) $token,
			)
		);
		WC()->session->__unset( self::SESSION_TOKEN );
	}

	/**
	 * This session's cart reference: random, never the session id.
	 *
	 * @return string
	 */
	private static function cart_token() {
		$token = WC()->session->get( self::SESSION_TOKEN );
		if ( empty( $token ) ) {
			$token = wp_generate_password( 32, false, false );
			WC()->session->set( self::SESSION_TOKEN, $token );
		}
		return (string) $token;
	}

	/**
	 * Nonce and a per-IP minute limit for the public AJAX actions.
	 *
	 * @return void
	 */
	private static function public_guard() {
		check_ajax_referer( 'hadir_chat_public', 'nonce' );
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'hadir_chat_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
		$hit = (int) get_transient( $key ) + 1;
		set_transient( $key, $hit, 2 * MINUTE_IN_SECONDS );
		if ( $hit > self::RATE_LIMIT ) {
			wp_send_json_error( null, 429 );
		}
	}
}
