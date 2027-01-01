<?php
/**
 * Uninstall: tell Hadir the site is gone (it disconnects the site and, with
 * it, the WooCommerce store's connection and the webhooks Hadir registered),
 * remove any of those webhooks still on this site, then this plugin's own
 * options, caches, schedules and the WhatsApp numbers it verified. WooCommerce's own data (orders, products, customers,
 * REST keys you created) is never touched.
 *
 * @package HadirChat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$hadir_chat_base  = defined( 'HADIR_CHAT_BASE_URL' ) ? HADIR_CHAT_BASE_URL : 'https://app.hadir.chat';
$hadir_chat_base  = rtrim( (string) $hadir_chat_base, '/' );
$hadir_chat_token = (string) get_option( 'hadir_chat_site_token', '' );

if ( '' !== $hadir_chat_token ) {
	wp_remote_request(
		$hadir_chat_base . '/api/wordpress/v1/site?store=1',
		array(
			'method'      => 'DELETE',
			'timeout'     => 5,
			'redirection' => 0,
			'headers'     => array( 'Authorization' => 'Bearer ' . $hadir_chat_token ),
		)
	);
}

// The webhooks Hadir added to WooCommerce, in case Hadir could not be reached.
if ( class_exists( 'WC_Data_Store' ) && function_exists( 'wc_get_webhook' ) ) {
	try {
		$hadir_chat_ids = WC_Data_Store::load( 'webhook' )->search_webhooks( array( 'limit' => -1 ) );
		foreach ( (array) $hadir_chat_ids as $hadir_chat_id ) {
			$hadir_chat_webhook = wc_get_webhook( $hadir_chat_id );
			if ( $hadir_chat_webhook && 0 === strpos( (string) $hadir_chat_webhook->get_delivery_url(), $hadir_chat_base . '/webhooks/woocommerce/' ) ) {
				$hadir_chat_webhook->delete( true );
			}
		}
	} catch ( Exception $hadir_chat_error ) {
		// Uninstall must finish; WooCommerce disables a webhook whose deliveries
		// keep failing. Said in the debug log rather than hidden.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Hadir Chat uninstall: webhooks not removed: ' . $hadir_chat_error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

foreach ( array( 'hadir_chat_site_token', 'hadir_chat_account', 'hadir_chat_version', 'hadir_chat_knowledge_sync', 'hadir_chat_plan_unavailable', 'hadir_chat_channel_error', 'hadir_chat_company_digest', 'hadir_chat_basics_dismissed' ) as $hadir_chat_option ) {
	delete_option( $hadir_chat_option );
}
delete_transient( 'hadir_chat_config' );
delete_transient( 'hadir_chat_plan_message' );
delete_site_transient( 'hadir_chat_update' );
// The WhatsApp numbers this plugin verified for logins (its own user meta).
delete_metadata( 'user', 0, 'hadir_chat_phone', '', true );
foreach ( array( 'hadir_chat_heartbeat', 'hadir_chat_knowledge_batch', 'hadir_chat_knowledge_page', 'hadir_chat_send_form' ) as $hadir_chat_hook ) {
	wp_clear_scheduled_hook( $hadir_chat_hook );
}
