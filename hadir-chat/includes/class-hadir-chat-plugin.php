<?php
/**
 * Wiring.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin.
 */
final class Hadir_Chat_Plugin {

	const CRON_HOOK      = 'hadir_chat_heartbeat';
	const OPTION_VERSION = 'hadir_chat_version';

	/**
	 * The one instance.
	 *
	 * @var Hadir_Chat_Plugin|null
	 */
	private static $instance = null;

	/**
	 * The one instance.
	 *
	 * @return Hadir_Chat_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( 'Hadir_Chat_Config', 'register_routes' ) );
		add_action( self::CRON_HOOK, array( 'Hadir_Chat_Api', 'heartbeat' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgraded' ) );
		// WooCommerce switched on or off: tell Hadir at once (the store's
		// connection in Hadir stays, so switching it back on needs no reconnect).
		add_action( 'activated_plugin', array( 'Hadir_Chat_WooCommerce', 'plugin_activated' ) );
		add_action( 'deactivated_plugin', array( 'Hadir_Chat_WooCommerce', 'plugin_deactivated' ) );

		if ( is_admin() ) {
			Hadir_Chat_Admin::init();
		} else {
			Hadir_Chat_Frontend::init();
		}
		// admin-ajax.php is an admin request: the chat's identity question must be answered there too.
		Hadir_Chat_Frontend::register_identity();
		Hadir_Chat_Launcher::init();
		Hadir_Chat_Forms::init();
		Hadir_Chat_Knowledge::init();
		Hadir_Chat_Otp::init();
		// WooCommerce loads after this file: hook once every plugin is loaded.
		add_action( 'plugins_loaded', array( 'Hadir_Chat_WooCommerce', 'init' ), 20 );
	}

	/**
	 * Arabic and English ship with the plugin.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'hadir-chat', false, dirname( plugin_basename( HADIR_CHAT_FILE ) ) . '/languages' );
	}

	/**
	 * After an update: tell Hadir the new version once.
	 *
	 * @return void
	 */
	public function maybe_upgraded() {
		if ( HADIR_CHAT_VERSION !== get_option( self::OPTION_VERSION ) ) {
			update_option( self::OPTION_VERSION, HADIR_CHAT_VERSION, false );
			Hadir_Chat_Api::heartbeat();
		}
	}

	/**
	 * Activation: a daily heartbeat.
	 *
	 * @return void
	 */
	public static function activate() {
		// The first admin page after activation opens the plugin's page (Hadir_Chat_Admin::after_activation).
		set_transient( Hadir_Chat_Admin::ACTIVATED, 1, 60 );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: the schedule goes; the connection stays (uninstall removes it).
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( Hadir_Chat_Knowledge::BATCH_HOOK );
		Hadir_Chat_Config::flush();
	}
}
