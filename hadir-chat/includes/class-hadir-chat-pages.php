<?php
/**
 * Pages where Hadir's chat window and WhatsApp button are not shown.
 *
 * The list is chosen in Hadir («صفحات بدون نافذة المحادثة والزر») and arrives
 * with the configuration as paths: "/checkout" matches that page exactly (with
 * or without a trailing slash), "/my-account/*" matches it and everything
 * below it. Pure PHP, checked by tests/run-unit.php.
 *
 * @package HadirChat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Excluded-page matching.
 */
final class Hadir_Chat_Pages {

	/**
	 * Whether a request path is excluded.
	 *
	 * @param string   $path     The request path, e.g. "/checkout/".
	 * @param string[] $excluded Paths from Hadir.
	 * @param string   $home     The path WordPress lives under ("" or "/shop").
	 * @return bool
	 */
	public static function excluded( $path, $excluded, $home = '' ) {
		$path = self::normalize( $path );
		$home = rtrim( (string) $home, '/' );
		if ( '' !== $home && 0 === strpos( $path, $home ) ) {
			$path = self::normalize( substr( $path, strlen( $home ) ) );
		}
		foreach ( (array) $excluded as $rule ) {
			$rule = (string) $rule;
			if ( '' === $rule ) {
				continue;
			}
			if ( '/*' === substr( $rule, -2 ) ) {
				$prefix = self::normalize( substr( $rule, 0, -2 ) );
				if ( $path === $prefix || 0 === strpos( $path, rtrim( $prefix, '/' ) . '/' ) ) {
					return true;
				}
			} elseif ( self::normalize( $rule ) === $path ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * "/a/b/" and "/a/b" are the same page; the query string is not part of it.
	 *
	 * @param string $path A path.
	 * @return string
	 */
	public static function normalize( $path ) {
		$path = (string) $path;
		$cut  = strpos( $path, '?' );
		if ( false !== $cut ) {
			$path = substr( $path, 0, $cut );
		}
		$path = '/' . trim( $path, '/' );
		return strtolower( rawurldecode( $path ) );
	}
}
