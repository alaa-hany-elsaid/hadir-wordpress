<?php
/**
 * PHPUnit bootstrap for the WordPress test suite.
 *
 * WP_TESTS_DIR points at a checkout of wordpress-develop's tests/phpunit
 * (bin/install-wp-tests.sh in CI); WooCommerce is not needed for these tests.
 *
 * @package HadirChat
 */

$hadir_chat_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $hadir_chat_tests_dir ) {
	$hadir_chat_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}
if ( ! file_exists( $hadir_chat_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find $hadir_chat_tests_dir/includes/functions.php\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}
require_once dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $hadir_chat_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/hadir-chat/hadir-chat.php';
	}
);

require $hadir_chat_tests_dir . '/includes/bootstrap.php';
