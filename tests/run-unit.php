<?php
/**
 * The plugin's pure-PHP parts, without WordPress: the signature Hadir sends
 * and the excluded-page matching. `php tests/run-unit.php` (CI runs it too).
 *
 * @package HadirChat
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-signature.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-pages.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-otp.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-api.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-woocommerce.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-updater.php';

$failures = 0;
$checks   = 0;

/**
 * One check.
 *
 * @param bool   $ok   Outcome.
 * @param string $what Description.
 */
function hadir_chat_check( $ok, $what ) {
	global $failures, $checks;
	++$checks;
	if ( ! $ok ) {
		++$failures;
		fwrite( STDERR, "FAIL: $what\n" );
	}
}

// Signature: the same as Hadir's Custom::Wordpress::Config.signature
// (base64 HMAC-SHA256 of the body, keyed by sha256 hex of the token).
$token = 'fake-site-token-for-tests';
$body  = '{"site_id":1,"ts":1700000000}';
$key   = hash( 'sha256', $token );
$sig   = base64_encode( hash_hmac( 'sha256', $body, $key, true ) );
hadir_chat_check( Hadir_Chat_Signature::sign( $body, $token ) === $sig, 'sign matches the documented scheme' );
hadir_chat_check( Hadir_Chat_Signature::valid( $body, $sig, $token ), 'a valid signature is accepted' );
hadir_chat_check( ! Hadir_Chat_Signature::valid( $body . ' ', $sig, $token ), 'a changed body is refused' );
hadir_chat_check( ! Hadir_Chat_Signature::valid( $body, $sig, 'another-token' ), 'another token is refused' );
hadir_chat_check( ! Hadir_Chat_Signature::valid( $body, '', $token ), 'a missing signature is refused' );
hadir_chat_check( ! Hadir_Chat_Signature::valid( $body, $sig, '' ), 'no token refuses everything' );

// Excluded pages.
$rules = array( '/checkout', '/my-account/*', '/%D8%B3%D9%84%D8%A9' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/checkout/', $rules ), '/checkout/ is excluded' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/checkout?step=2', $rules ), 'the query string is not part of the page' );
hadir_chat_check( ! Hadir_Chat_Pages::excluded( '/checkout-help/', $rules ), 'a longer path is not the page' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/my-account/orders/12/', $rules ), 'a wildcard covers what is below it' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/my-account', $rules ), 'a wildcard covers the page itself' );
hadir_chat_check( ! Hadir_Chat_Pages::excluded( '/my-accounts/', $rules ), 'a wildcard is not a prefix match' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/shop/checkout/', $rules, '/shop' ), 'a site under a path is matched below it' );
hadir_chat_check( Hadir_Chat_Pages::excluded( '/' . rawurlencode( 'سلة' ) . '/', $rules ), 'Arabic paths are matched decoded' );
hadir_chat_check( ! Hadir_Chat_Pages::excluded( '/', array() ), 'nothing is excluded by default' );

// Phones as E.164 in the site's country (Hadir normalises again; the site
// compares what it verified with what the checkout or the form says).
hadir_chat_check( '+966501234567' === Hadir_Chat_Otp::e164( '0501234567', 'SA' ), 'a Saudi mobile with its 0' );
hadir_chat_check( '+966501234567' === Hadir_Chat_Otp::e164( '٠٥٠١٢٣٤٥٦٧', 'SA' ), 'Arabic-Indic digits' );
hadir_chat_check( '+966501234567' === Hadir_Chat_Otp::e164( '00966 50 123 4567', 'EG' ), '00 keeps its own country' );
hadir_chat_check( '+201001234567' === Hadir_Chat_Otp::e164( '01001234567', 'EG' ), 'an Egyptian mobile' );
hadir_chat_check( '+971501234567' === Hadir_Chat_Otp::e164( '+971 50 123 4567', 'SA' ), '+ keeps its own country' );
hadir_chat_check( '+966501234567' === Hadir_Chat_Otp::e164( '966501234567', 'SA' ), 'the country code typed without +' );
hadir_chat_check( '' === Hadir_Chat_Otp::e164( '12345', 'SA' ), 'too short is no phone' );

// Plans: Hadir's 403 plan_unavailable answer (the plugin never gates itself).
$plan_body = '{"error":"plan_unavailable","message":{"ar":"متاحة في باقات انطلاقة ونمو وأعمال","en":"Available on the Start, Growth and Business plans"}}';
$plan      = Hadir_Chat_Api::plan_unavailable( 403, $plan_body );
hadir_chat_check( is_array( $plan ) && 'Available on the Start, Growth and Business plans' === $plan['en'], 'a 403 plan_unavailable is recognised' );
hadir_chat_check( 'متاحة في باقات انطلاقة ونمو وأعمال' === Hadir_Chat_Api::plan_text( $plan, 'ar' ), 'Arabic for the ar locale' );
hadir_chat_check( 'متاحة في باقات انطلاقة ونمو وأعمال' === Hadir_Chat_Api::plan_text( $plan, 'ar_SA' ), 'Arabic for any ar_* locale' );
hadir_chat_check( 'Available on the Start, Growth and Business plans' === Hadir_Chat_Api::plan_text( $plan, 'en_US' ), 'English otherwise' );
hadir_chat_check( 'Available on the Start, Growth and Business plans' === Hadir_Chat_Api::plan_text( $plan, 'fr_FR' ), 'English for other languages' );
hadir_chat_check( null === Hadir_Chat_Api::plan_unavailable( 200, $plan_body ), 'only a 403 is a plan answer' );
hadir_chat_check( null === Hadir_Chat_Api::plan_unavailable( 403, '{"error":"not_allowed"}' ), 'another 403 is not a plan answer' );
hadir_chat_check( null === Hadir_Chat_Api::plan_unavailable( 403, 'not json' ), 'an unreadable 403 is not a plan answer' );
$bare = Hadir_Chat_Api::plan_unavailable( '403', '{"error":"plan_unavailable"}' );
hadir_chat_check( Hadir_Chat_Api::PLAN_DEFAULT === $bare, 'no message falls back to the documented wording' );
$odd = Hadir_Chat_Api::plan_unavailable( 403, '{"error":"plan_unavailable","message":{"ar":["x"],"en":"  Line\\none  "}}' );
hadir_chat_check( Hadir_Chat_Api::PLAN_DEFAULT['ar'] === $odd['ar'] && 'Line one' === $odd['en'], 'odd messages are cleaned or replaced' );

// WooCommerce switched on/off: only WooCommerce itself counts.
hadir_chat_check( true === Hadir_Chat_WooCommerce::state_after( 'woocommerce/woocommerce.php', true ), 'WooCommerce activated' );
hadir_chat_check( false === Hadir_Chat_WooCommerce::state_after( 'woocommerce/woocommerce.php', false ), 'WooCommerce deactivated' );
hadir_chat_check( null === Hadir_Chat_WooCommerce::state_after( 'akismet/akismet.php', true ), 'another plugin is not WooCommerce' );
hadir_chat_check( null === Hadir_Chat_WooCommerce::state_after( 'woocommerce-extra/woocommerce.php', false ), 'a look-alike is not WooCommerce' );

// Updates from ota.hadir.chat: the published file is checked before use.
$sha     = str_repeat( 'ab', 32 );
$release = array(
	'name'         => 'Hadir Chat',
	'slug'         => 'hadir-chat',
	'version'      => '1.0.1',
	'download_url' => 'https://ota.hadir.chat/wordpress/hadir-chat-1.0.1.zip',
	'sha256'       => $sha,
	'requires'     => '6.0',
	'requires_php' => '7.4',
	'tested'       => '6.7',
	'last_updated' => '2026-12-18',
	'homepage'     => 'https://hadir.chat',
	'sections'     => array(
		'description' => 'D',
		'changelog'   => 'C',
	),
);
$ok      = Hadir_Chat_Updater::validate( $release );
hadir_chat_check( is_array( $ok ) && '1.0.1' === $ok['version'] && $sha === $ok['sha256'], 'a well-formed release is accepted' );
hadir_chat_check( Hadir_Chat_Updater::newer( $ok, '1.0.0' ), '1.0.1 is newer than 1.0.0' );
hadir_chat_check( ! Hadir_Chat_Updater::newer( $ok, '1.0.1' ), 'the same version is not newer' );
hadir_chat_check( ! Hadir_Chat_Updater::newer( $ok, '1.2.0' ), 'an older release is not newer' );
hadir_chat_check( ! Hadir_Chat_Updater::newer( null, '1.0.0' ), 'no release is never newer' );
foreach (
	array(
		'another host'        => array( 'download_url' => 'https://evil.example/wordpress/hadir-chat-1.0.1.zip' ),
		'http'                => array( 'download_url' => 'http://ota.hadir.chat/wordpress/hadir-chat-1.0.1.zip' ),
		'another file'        => array( 'download_url' => 'https://ota.hadir.chat/wordpress/other-1.0.1.zip' ),
		'a path trick'        => array( 'download_url' => 'https://ota.hadir.chat/wordpress/hadir-chat-1/../../x.zip' ),
		'a short sha256'      => array( 'sha256' => 'abc' ),
		'a non-hex sha256'    => array( 'sha256' => str_repeat( 'zz', 32 ) ),
		'a bad version'       => array( 'version' => '1.0.1-beta<script>' ),
		'another slug'        => array( 'slug' => 'other-plugin' ),
		'a missing sha256'    => array( 'sha256' => null ),
	) as $what => $change
) {
	$bad = array_merge( $release, $change );
	if ( null === $change[ key( $change ) ] ) {
		unset( $bad[ key( $change ) ] );
	}
	hadir_chat_check( null === Hadir_Chat_Updater::validate( $bad ), "a release with $what is refused" );
}
hadir_chat_check( null === Hadir_Chat_Updater::validate( 'not an array' ), 'garbage is refused' );

echo "$checks checks, $failures failures\n";
exit( $failures > 0 ? 1 : 0 );
