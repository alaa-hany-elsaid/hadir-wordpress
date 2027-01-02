<?php
/**
 * The chat window on the site, only as Hadir's configuration says.
 *
 * Hadir's own widget (the website channel's SDK), started with:
 *
 *   Language: the page's language, WPML and Polylang aware, so an Arabic page
 *   opens the chat in Arabic and right-to-left.
 *   Identity: for a logged-in WordPress user, their name and email with an
 *   identifier hash this SERVER computes with the channel's identity secret
 *   (the widget's identity validation); the secret never reaches a browser.
 *   Context: the page's title and address, the referrer and the UTM tags of
 *   the visit, and on a WooCommerce product page the product, as the
 *   conversation's attributes, so the agent sees where the visitor is.
 *   Where: Hadir's included and excluded pages, and phones on or off.
 *
 * The «تواصل معنا عبر» channel links live INSIDE the chat window (chosen in
 * Hadir); this plugin adds no button of its own. A launcher for inside a page
 * is offered as a shortcode, a block and an Elementor widget
 * (Hadir_Chat_Launcher).
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output.
 */
final class Hadir_Chat_Frontend {

	/**
	 * The admin-ajax action that answers who the visitor is (contract v6).
	 */
	const IDENTITY_ACTION = 'hadir_chat_identity';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Who the visitor is, asked by the chat script after the page loads:
	 * never in the page itself, so a page cache can never serve one
	 * customer's identity to another (owner, 2027-01-02; contract v6).
	 * Registered on every request, not only front-end ones: the question
	 * comes through admin-ajax.php, where is_admin() is true.
	 *
	 * @return void
	 */
	public static function register_identity() {
		add_action( 'wp_ajax_' . self::IDENTITY_ACTION, array( __CLASS__, 'identity' ) );
		add_action( 'wp_ajax_nopriv_' . self::IDENTITY_ACTION, array( __CLASS__, 'identity' ) );
	}

	/**
	 * The multilingual plugin in use, if any.
	 *
	 * @return string|null wpml, polylang or null
	 */
	public static function multilingual() {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		return function_exists( 'pll_current_language' ) ? 'polylang' : null;
	}

	/**
	 * The page's language, two letters: WPML, then Polylang, then WordPress.
	 *
	 * @return string
	 */
	public static function language() {
		$language = '';
		if ( 'wpml' === self::multilingual() ) {
			$language = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		} elseif ( 'polylang' === self::multilingual() ) {
			$language = (string) pll_current_language( 'slug' );
		}
		if ( '' === $language ) {
			$language = (string) determine_locale();
		}
		return strtolower( substr( $language, 0, 2 ) );
	}

	/**
	 * Whether this request may show the chat window.
	 *
	 * @return bool
	 */
	public static function showable() {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		$widget = (array) Hadir_Chat_Config::feature( 'widget' );
		$path   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$home   = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$only   = isset( $widget['included_pages'] ) ? (array) $widget['included_pages'] : array();
		$never  = isset( $widget['excluded_pages'] ) ? (array) $widget['excluded_pages'] : (array) Hadir_Chat_Config::feature( 'excluded_pages' );
		if ( ! empty( $only ) && ! Hadir_Chat_Pages::excluded( $path, $only, $home ) ) {
			return false;
		}
		return ! Hadir_Chat_Pages::excluded( $path, $never, $home );
	}

	/**
	 * The chat window: Hadir's SDK, then hadir-chat-widget.js to start it.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! Hadir_Chat_Config::on( 'widget', 'enabled' ) || ! self::showable() ) {
			return;
		}
		$widget   = (array) Hadir_Chat_Config::feature( 'widget' );
		$base_url = isset( $widget['base_url'] ) ? esc_url_raw( $widget['base_url'] ) : '';
		$token    = isset( $widget['website_token'] ) ? sanitize_text_field( $widget['website_token'] ) : '';
		$sdk_path = isset( $widget['sdk_path'] ) ? (string) $widget['sdk_path'] : '/packs/js/sdk.js';
		if ( '' === $base_url || '' === $token || 0 !== strpos( $base_url, 'https://' ) || 0 !== strpos( $sdk_path, '/' ) ) {
			return;
		}
		$language = self::language();
		// The SDK is the Hadir service's own chat window (disclosed in readme.txt).
		// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the SDK path carries Hadir's own version.
		wp_enqueue_script(
			'hadir-chat-sdk',
			$base_url . $sdk_path,
			array(),
			null,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		// phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_add_inline_script(
			'hadir-chat-sdk',
			'window.hadirSettings = Object.assign({}, window.hadirSettings, ' . wp_json_encode( array( 'locale' => $language ) ) . ');',
			'before'
		);
		wp_enqueue_script( 'hadir-chat-widget', HADIR_CHAT_URL . 'assets/js/hadir-chat-widget.js', array( 'hadir-chat-sdk' ), HADIR_CHAT_VERSION, true );
		wp_localize_script(
			'hadir-chat-widget',
			'hadirChatWidget',
			array(
				'websiteToken' => $token,
				'baseUrl'      => $base_url,
				'locale'       => $language,
				'showOnMobile' => ! isset( $widget['show_on_mobile'] ) || false !== $widget['show_on_mobile'],
				// The same for every visitor (cache-safe): the identity comes from this URL, per request.
				'identityUrl'  => add_query_arg( 'action', self::IDENTITY_ACTION, admin_url( 'admin-ajax.php' ) ),
				'context'      => self::context(),
			)
		);
	}

	/**
	 * The signed-in visitor, signed with the channel's identity secret here on
	 * the server (contract v6): a WooCommerce site's customer as
	 * "woocommerce:<site>:<user id>" (v6.8), so «حاضر AI» answers about their own orders
	 * without the one-time code; any other site's user as before, which signs
	 * the session but proves no store customer. Nothing for a visitor, or
	 * without a secret. The secret itself never leaves the server. Email and
	 * name are for the team only (not signed); no phone number.
	 *
	 * @param string    $secret The website channel's identity secret.
	 * @param bool|null $store  A WooCommerce store (null: whether WooCommerce is active).
	 * @return array|null
	 */
	public static function user( $secret, $store = null ) {
		if ( ! is_user_logged_in() || '' === $secret ) {
			return null;
		}
		$user       = wp_get_current_user();
		$store      = null === $store ? Hadir_Chat_Woocommerce::active() : (bool) $store;
		$identifier = $store
			? self::store_identifier( $user->ID )
			: 'wp-' . wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . $user->ID;
		return array(
			'identifier'      => $identifier,
			'identifier_hash' => hash_hmac( 'sha256', $identifier, $secret ),
			'name'            => $user->display_name,
			'email'           => $user->user_email,
		);
	}

	/**
	 * Contract v6.8: woocommerce:<site>:<customer id>, each part percent-encoded
	 * on its own (RFC 3986, rawurlencode). The site is this site's host,
	 * lower-case, with no scheme, port or path, so two stores never share a
	 * customer even when their customer numbers are the same.
	 *
	 * @param int $user_id The WordPress / WooCommerce customer id.
	 * @return string
	 */
	public static function store_identifier( $user_id ) {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 'woocommerce:' . rawurlencode( $host ) . ':' . rawurlencode( (string) (int) $user_id );
	}

	/**
	 * The admin-ajax answer the chat script reads after every page load:
	 * {user: {...}} for a signed-in visitor, {user: null} otherwise (the
	 * script then resets the chat identity, so the next person on the same
	 * browser is never the last customer). Never cached.
	 *
	 * @return void
	 */
	public static function identity() {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		$widget = (array) Hadir_Chat_Config::feature( 'widget' );
		$user   = Hadir_Chat_Config::on( 'widget', 'enabled' )
			? self::user( isset( $widget['identity_secret'] ) ? (string) $widget['identity_secret'] : '' )
			: null;
		wp_send_json( array( 'user' => $user ) );
	}

	/**
	 * Where the visitor is: the page, and on a product page, the product.
	 * The referrer and UTM tags are read in the browser (first touch kept for
	 * the visit) by hadir-chat-widget.js.
	 *
	 * @return array
	 */
	public static function context() {
		$context = array(
			'page_title' => self::plain( wp_get_document_title() ),
		);
		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product instanceof WC_Product ) {
				$context['product_id']   = (string) $product->get_id();
				$context['product_name'] = self::plain( $product->get_name() );
				$context['product_url']  = get_permalink( $product->get_id() );
			}
		}
		return $context;
	}

	/**
	 * Plain text for the conversation: no tags, and the entities WordPress
	 * puts in titles («&#8211;», «&amp;») turned back into their characters,
	 * so Hadir never shows them escaped twice.
	 *
	 * @param string $text A title.
	 * @return string
	 */
	public static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
