<?php
/**
 * Plugin Name:       Hadir Chat
 * Plugin URI:        https://hadir.chat/integrations/wordpress
 * Description:       Connects your site to the Hadir service: Hadir's chat window with links to your WhatsApp, Messenger, Telegram and Instagram, forms into conversations, «حاضر AI» that learns from your pages, WhatsApp login codes, and with WooCommerce your orders and carts in Hadir's conversations. Every option is chosen in your Hadir dashboard.
 * Version:           1.0.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Hadir
 * Author URI:        https://hadir.chat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hadir-chat
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 * Update URI:        https://ota.hadir.chat/wordpress/hadir-chat
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

define( 'HADIR_CHAT_VERSION', '1.0.5' );
define( 'HADIR_CHAT_FILE', __FILE__ );
define( 'HADIR_CHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'HADIR_CHAT_URL', plugin_dir_url( __FILE__ ) );

// Where Hadir lives. A staging installation sets HADIR_CHAT_BASE_URL in
// wp-config.php (see e2e/README.md); everything else talks to production.
if ( ! defined( 'HADIR_CHAT_BASE_URL' ) ) {
	define( 'HADIR_CHAT_BASE_URL', 'https://app.hadir.chat' );
}

require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-signature.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-pages.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-api.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-config.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-admin.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-frontend.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-woocommerce.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-launcher.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-forms.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-knowledge.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-otp.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-otp-template.php';
require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-plugin.php';

// hadir-download-build-start: the hadir.chat build only.
// Updates from ota.hadir.chat. The WordPress.org build ships without this
// file (bin/build-zip.sh --wporg) and updates from WordPress.org instead.
if ( file_exists( HADIR_CHAT_DIR . 'includes/class-hadir-chat-updater.php' ) ) {
	require_once HADIR_CHAT_DIR . 'includes/class-hadir-chat-updater.php';
	Hadir_Chat_Updater::init();
}
// hadir-download-build-end.

// WooCommerce's High-Performance Order Storage and its block checkout: this
// plugin reads orders only through WooCommerce's own APIs.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HADIR_CHAT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', HADIR_CHAT_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Hadir_Chat_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Hadir_Chat_Plugin', 'deactivate' ) );

Hadir_Chat_Plugin::instance();
