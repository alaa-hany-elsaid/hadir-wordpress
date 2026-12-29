<?php
/**
 * Signatures between Hadir and this site.
 *
 * Hadir keeps only the SHA-256 of the site token; the plugin keeps the token.
 * Both can therefore derive the same key, sha256_hex( token ), and Hadir signs
 * the configuration it answers and every ping it sends with
 * base64( HMAC-SHA256( raw body, key ) ) in the X-Hadir-Signature header.
 *
 * Pure PHP (no WordPress function), so tests/run-unit.php checks it directly.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * HMAC helpers.
 */
final class Hadir_Chat_Signature {

	/**
	 * The shared key for a site token.
	 *
	 * @param string $token The site token.
	 * @return string
	 */
	public static function key( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * The signature Hadir sends for a body.
	 *
	 * @param string $body  The exact raw body.
	 * @param string $token The site token.
	 * @return string
	 */
	public static function sign( $body, $token ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the header's encoding, not obfuscation.
		return base64_encode( hash_hmac( 'sha256', (string) $body, self::key( $token ), true ) );
	}

	/**
	 * Whether a signature is Hadir's, compared in constant time.
	 *
	 * @param string $body      The exact raw body.
	 * @param string $signature The X-Hadir-Signature header.
	 * @param string $token     The site token.
	 * @return bool
	 */
	public static function valid( $body, $signature, $token ) {
		if ( '' === (string) $token || '' === (string) $signature ) {
			return false;
		}
		return hash_equals( self::sign( $body, $token ), trim( (string) $signature ) );
	}
}
