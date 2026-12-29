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
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-otp-template.php';
require __DIR__ . '/../hadir-chat/includes/class-hadir-chat-config.php';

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

// «إنشاء قالب التحقق»: Hadir's answers shown as they are, never trusted blindly.
$pending = Hadir_Chat_Otp_Template::view(
	array(
		'state'      => 'pending',
		'can_create' => false,
		'languages'  => array(
			'ar' => array( 'status' => 'pending', 'reason' => null ),
			'en' => array( 'status' => 'pending' ),
		),
	)
);
hadir_chat_check( 'pending' === $pending['state'] && ! $pending['can_create'], 'pending: no button' );
hadir_chat_check( array( 'ar', 'en' ) === array_keys( $pending['languages'] ), 'both languages are shown' );
$rejected = Hadir_Chat_Otp_Template::view(
	array(
		'state'     => 'rejected',
		'reason'    => "INVALID_FORMAT\n<script>",
		'languages' => array( 'ar' => array( 'status' => 'rejected', 'reason' => 'INVALID_FORMAT' ) ),
	)
);
hadir_chat_check( 'rejected' === $rejected['state'] && 'INVALID_FORMAT <script>' === $rejected['reason'], "rejected keeps Meta's reason on one line (escaped on output)" );
hadir_chat_check( ! $rejected['can_create'], 'rejected: no second attempt offered' );
$fresh = Hadir_Chat_Otp_Template::view( array( 'state' => 'not_started', 'can_create' => true ) );
hadir_chat_check( $fresh['can_create'], 'not started: the button' );
hadir_chat_check( ! Hadir_Chat_Otp_Template::view( array( 'state' => 'not_started', 'can_create' => 'yes' ) )['can_create'], 'only a real true offers the button' );
hadir_chat_check( ! Hadir_Chat_Otp_Template::view( array( 'state' => 'approved', 'can_create' => true ) )['can_create'], 'the button only before any attempt' );
hadir_chat_check( 'unknown' === Hadir_Chat_Otp_Template::view( array( 'state' => 'hacked' ) )['state'], 'an unknown state is not shown as one' );
hadir_chat_check( 'unknown' === Hadir_Chat_Otp_Template::view( 'garbage' )['state'], 'garbage is unknown' );
$odd_lang = Hadir_Chat_Otp_Template::view( array( 'state' => 'pending', 'languages' => array( 'fr' => array( 'status' => 'approved' ), 'ar' => array( 'status' => 'x' ) ) ) );
hadir_chat_check( array( 'ar' ) === array_keys( $odd_lang['languages'] ) && 'pending' === $odd_lang['languages']['ar']['status'], 'only ar/en, known statuses' );
hadir_chat_check( 'no_whatsapp' === Hadir_Chat_Otp_Template::view( array( 'state' => 'no_whatsapp', 'can_create' => true ) )['state'], 'no WhatsApp is its own (neutral) state' );
hadir_chat_check( ! Hadir_Chat_Otp_Template::view( array( 'state' => 'no_whatsapp', 'can_create' => true ) )['can_create'], 'no WhatsApp: no button' );
hadir_chat_check( 'dashboard' === Hadir_Chat_Otp_Template::view( array( 'state' => 'approved', 'source' => 'dashboard' ) )['source'], 'a dashboard template is named' );
hadir_chat_check( Hadir_Chat_Otp_Template::view( array( 'state' => 'not_started', 'create_disabled' => true ) )['create_disabled'], 'the kill switch is shown' );
hadir_chat_check( 'template_created' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => true, 'state' => 'pending' ) ), 'created notice' );
hadir_chat_check( 'template_already_attempted' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => false, 'error' => 'already_attempted' ) ), 'second click notice' );
hadir_chat_check( 'template_no_whatsapp' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => false, 'error' => 'no_whatsapp' ) ), 'no WhatsApp notice' );
hadir_chat_check( 'template_template_create_disabled' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => false, 'error' => 'template_create_disabled' ) ), 'kill switch notice' );
hadir_chat_check( 'template_safety_blocked' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => false, 'error' => 'safety_blocked' ) ), 'safety gate notice' );
hadir_chat_check( 'template_error' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => false, 'error' => '<b>x' ) ), 'an unknown code is a generic error' );
hadir_chat_check( 'template_error' === Hadir_Chat_Otp_Template::notice_key( null ), 'no answer is a generic error' );
hadir_chat_check( 'template_error' === Hadir_Chat_Otp_Template::notice_key( array( 'ok' => 'true' ) ), 'only a real ok is success' );

// Locked features (1.0.3): the configuration's `locked`, from Hadir. Anything
// odd in it is ignored, never an error.
$fallback = 'Available from the Start plan (fallback)';
hadir_chat_check( array( 'otp', 'back_in_stock' ) === Hadir_Chat_Config::locked_in( array( 'locked' => array( 'otp', 'back_in_stock' ) ) ), 'known locked features are read' );
hadir_chat_check( array() === Hadir_Chat_Config::locked_in( array() ), 'no `locked` (older Hadir): nothing locked' );
hadir_chat_check( array() === Hadir_Chat_Config::locked_in( array( 'locked' => 'otp' ) ), '`locked` not a list: nothing locked' );
hadir_chat_check( array() === Hadir_Chat_Config::locked_in( array( 'locked' => null ) ), '`locked` null: nothing locked' );
hadir_chat_check( array() === Hadir_Chat_Config::locked_in( 'garbage' ), 'a config that is not an array: nothing locked' );
hadir_chat_check( array( 'ai_knowledge' ) === Hadir_Chat_Config::locked_in( array( 'locked' => array( 'widget', 42, array( 'otp' ), 'ai_knowledge', 'ai_knowledge', 'OTP' ) ) ), 'unknown, non-string and duplicate values are ignored' );
hadir_chat_check( 'otp' === Hadir_Chat_Config::lock_key( array( 'otp', 'enabled' ) ), 'otp switches belong to otp' );
hadir_chat_check( 'ai_knowledge' === Hadir_Chat_Config::lock_key( array( 'knowledge', 'enabled' ) ), 'knowledge belongs to ai_knowledge' );
hadir_chat_check( 'abandoned_cart' === Hadir_Chat_Config::lock_key( array( 'woocommerce', 'abandoned_cart' ) ), 'abandoned cart' );
hadir_chat_check( 'back_in_stock' === Hadir_Chat_Config::lock_key( array( 'woocommerce', 'back_in_stock' ) ), 'back in stock' );
hadir_chat_check( null === Hadir_Chat_Config::lock_key( array( 'woocommerce', 'connected' ) ), 'the store connection is never locked' );
hadir_chat_check( null === Hadir_Chat_Config::lock_key( array( 'widget', 'enabled' ) ), 'the chat window is never locked' );
hadir_chat_check( null === Hadir_Chat_Config::lock_key( array() ), 'no path, no lock' );
$label = array(
	'ar' => 'متاح من باقة انطلاقة',
	'en' => 'Available from the Start plan',
);
hadir_chat_check( 'متاح من باقة انطلاقة' === Hadir_Chat_Config::upgrade_text( $label, 'ar', $fallback ), "Hadir's Arabic label for ar" );
hadir_chat_check( 'متاح من باقة انطلاقة' === Hadir_Chat_Config::upgrade_text( $label, 'ar_SA', $fallback ), "Hadir's Arabic label for ar_*" );
hadir_chat_check( 'Available from the Start plan' === Hadir_Chat_Config::upgrade_text( $label, 'en_US', $fallback ), "Hadir's English label otherwise" );
hadir_chat_check( $fallback === Hadir_Chat_Config::upgrade_text( null, 'ar', $fallback ), 'no label (older Hadir): the bundled wording' );
hadir_chat_check( $fallback === Hadir_Chat_Config::upgrade_text( 'متاح', 'ar', $fallback ), 'a label that is not {ar, en}: the bundled wording' );
hadir_chat_check( $fallback === Hadir_Chat_Config::upgrade_text( array( 'en' => 'x' ), 'ar', $fallback ), 'no Arabic in the label: the bundled (translated) wording' );
hadir_chat_check( $fallback === Hadir_Chat_Config::upgrade_text( array( 'en' => "  \n " ), 'en_US', $fallback ), 'a blank label: the bundled wording' );
hadir_chat_check( $fallback === Hadir_Chat_Config::upgrade_text( array( 'en' => array( 'x' ) ), 'en_US', $fallback ), 'a non-string label: the bundled wording' );
hadir_chat_check( 'a b' === Hadir_Chat_Config::upgrade_text( array( 'en' => "a\nb" ), 'en_US', $fallback ), 'the label stays on one line' );

// Abandoned cart (1.0.4): the classic and the block checkout report through
// the same rule. Nothing without the consent; a phone or an email is enough.
$full = array(
	'phone'      => ' +966501234567 ',
	'email'      => 'shopper@example.invalid',
	'first_name' => 'Sara',
	'last_name'  => 'Ali',
	'country'    => 'SA',
);
hadir_chat_check( null === Hadir_Chat_WooCommerce::cart_contact( false, $full ), 'no consent: nothing is reported' );
hadir_chat_check( null === Hadir_Chat_WooCommerce::cart_contact( true, array() ), 'consent but no phone and no email: nothing' );
hadir_chat_check( null === Hadir_Chat_WooCommerce::cart_contact( true, array( 'phone' => '  ', 'email' => '' ) ), 'blank phone and email: nothing' );
hadir_chat_check( null === Hadir_Chat_WooCommerce::cart_contact( true, 'garbage' ), 'fields that are not an array: nothing' );
$contact = Hadir_Chat_WooCommerce::cart_contact( true, $full );
hadir_chat_check(
	array(
		'phone'   => '+966501234567',
		'email'   => 'shopper@example.invalid',
		'name'    => 'Sara Ali',
		'country' => 'SA',
	) === $contact,
	'phone, email, name and country, trimmed'
);
$contact = Hadir_Chat_WooCommerce::cart_contact( true, array( 'email' => 'shopper@example.invalid' ) );
hadir_chat_check( is_array( $contact ) && '' === $contact['phone'] && 'shopper@example.invalid' === $contact['email'], 'an email-only cart is reported' );
hadir_chat_check( is_array( $contact ) && '' === $contact['name'] && '' === $contact['country'], 'missing name and country stay empty (the server fills the store country)' );
$contact = Hadir_Chat_WooCommerce::cart_contact( true, array( 'phone' => '0501234567' ) );
hadir_chat_check( is_array( $contact ) && '0501234567' === $contact['phone'] && '' === $contact['email'], 'a phone-only cart is reported' );
$contact = Hadir_Chat_WooCommerce::cart_contact( true, array( 'phone' => array( 'x' ), 'email' => 'a@example.invalid' ) );
hadir_chat_check( is_array( $contact ) && '' === $contact['phone'], 'a non-string field is ignored' );
hadir_chat_check( 'hadir-chat-checkout-blocks' === Hadir_Chat_WooCommerce::checkout_script( true ), 'the block checkout gets the block script' );
hadir_chat_check( 'hadir-chat-checkout' === Hadir_Chat_WooCommerce::checkout_script( false ), 'the classic checkout keeps the classic script' );
hadir_chat_check( 'hadir-chat/cart-consent' === Hadir_Chat_WooCommerce::BLOCK_FIELD, 'the block consent field id is unchanged (sites already store it on orders)' );
// A locked abandoned cart (Free plan) runs nowhere: the switch path maps to the lock.
hadir_chat_check( array( 'abandoned_cart' ) === Hadir_Chat_Config::locked_in( array( 'locked' => array( 'abandoned_cart' ) ) ) && 'abandoned_cart' === Hadir_Chat_Config::lock_key( array( 'woocommerce', 'abandoned_cart' ) ), 'a locked abandoned cart turns its switch off' );

echo "$checks checks, $failures failures\n";
exit( $failures > 0 ? 1 : 0 );
