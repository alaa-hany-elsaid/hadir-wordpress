<?php
/**
 * «إنشاء قالب التحقق» / "Create verification template".
 *
 * WhatsApp login codes are sent from the Hadir account's own WhatsApp number
 * with a verification (AUTHENTICATION) template in its own WhatsApp Business
 * account. Hadir creates that template only when an administrator presses the
 * button on this plugin's page, and only ONCE per Hadir account: if Meta
 * rejects it, it is not sent again. Hadir decides and enforces all of it
 * (GET/POST /api/wordpress/v1/otp/template, signed answers); this class asks
 * and shows the state.
 *
 * Normal WordPress login keeps working whatever the template's state: codes
 * are offered only once the template is approved.
 *
 * The parts without WordPress (view, notice_key) are pure PHP for
 * tests/run-unit.php.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * The verification template card.
 */
final class Hadir_Chat_Otp_Template {

	const PATH      = '/api/wordpress/v1/otp/template';
	const CACHE     = 'hadir_chat_otp_template';
	const CACHE_TTL = 60;
	const STATES    = array( 'not_started', 'no_whatsapp', 'pending', 'approved', 'rejected', 'failed' );
	const CODES     = array( 'already_attempted', 'already_exists', 'no_whatsapp', 'template_create_disabled', 'safety_blocked', 'unavailable' );

	/**
	 * The template's state from Hadir (cached for a minute), or a WP_Error.
	 *
	 * @return array|WP_Error
	 */
	public static function status() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$data = Hadir_Chat_Api::signed_json( 'GET', self::PATH );
		if ( ! is_wp_error( $data ) ) {
			set_transient( self::CACHE, $data, self::CACHE_TTL );
		}
		return $data;
	}

	/**
	 * The button: asks Hadir to create the template (one attempt per account).
	 *
	 * @return array|WP_Error Hadir's answer.
	 */
	public static function create() {
		delete_transient( self::CACHE );
		$data = Hadir_Chat_Api::signed_json( 'POST', self::PATH );
		if ( is_array( $data ) ) {
			set_transient( self::CACHE, $data, self::CACHE_TTL );
		}
		return $data;
	}

	/**
	 * Hadir's answer, cleaned for display. Pure PHP.
	 *
	 * @param mixed $data The answer.
	 * @return array {state, can_create, create_disabled, source, reason, languages: {ar|en: {status, reason}}}
	 */
	public static function view( $data ) {
		$data  = is_array( $data ) ? $data : array();
		$state = isset( $data['state'] ) && in_array( $data['state'], self::STATES, true ) ? $data['state'] : 'unknown';
		$view  = array(
			'state'           => $state,
			'can_create'      => 'not_started' === $state && isset( $data['can_create'] ) && true === $data['can_create'],
			'create_disabled' => ! empty( $data['create_disabled'] ),
			'source'          => isset( $data['source'] ) && 'dashboard' === $data['source'] ? 'dashboard' : 'wordpress',
			'reason'          => self::text( isset( $data['reason'] ) ? $data['reason'] : '' ),
			'languages'       => array(),
		);
		if ( isset( $data['languages'] ) && is_array( $data['languages'] ) ) {
			foreach ( array( 'ar', 'en' ) as $lang ) {
				if ( ! isset( $data['languages'][ $lang ] ) || ! is_array( $data['languages'][ $lang ] ) ) {
					continue;
				}
				$row    = $data['languages'][ $lang ];
				$status = isset( $row['status'] ) && in_array( $row['status'], array( 'pending', 'approved', 'rejected' ), true ) ? $row['status'] : 'pending';

				$view['languages'][ $lang ] = array(
					'status' => $status,
					'reason' => self::text( isset( $row['reason'] ) ? $row['reason'] : '' ),
				);
			}
		}
		return $view;
	}

	/**
	 * The page notice for the button's answer. Pure PHP.
	 *
	 * @param mixed $data Hadir's answer to the button.
	 * @return string template_created | template_<code> | template_error
	 */
	public static function notice_key( $data ) {
		if ( ! is_array( $data ) ) {
			return 'template_error';
		}
		if ( isset( $data['ok'] ) && true === $data['ok'] ) {
			return 'template_created';
		}
		if ( isset( $data['error'] ) && in_array( $data['error'], self::CODES, true ) ) {
			return 'template_' . $data['error'];
		}
		return 'template_error';
	}

	/**
	 * Meta's text as plain, short text. Pure PHP; escaped again on output.
	 *
	 * @param mixed $value The text.
	 * @return string
	 */
	private static function text( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$text = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
	}
}
