<?php
/**
 * Small sanitising helpers shared by the settings, scales and claims.
 *
 * @package Verdictly
 */

namespace Verdictly\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitises scalar values that WordPress has no single helper for.
 */
final class Sanitize {

	/**
	 * Returns a single-line string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function text( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Returns a multi-line string with tags removed.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function textarea( $value ): string {
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}

	/**
	 * Returns an http(s) URL with a dotted host name, or an empty string.
	 *
	 * The check is on syntax only. It does no DNS lookup, unlike
	 * wp_http_validate_url(), which guards outgoing requests.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function url( $value ): string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}

		$url  = esc_url_raw( self::encode_non_ascii( trim( $value ) ), array( 'http', 'https' ) );
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( '' === $url || ! is_string( $host ) || false === strpos( $host, '.' ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Percent-encodes non-ASCII characters, so URLs in any script validate.
	 *
	 * A non-ASCII host name is converted to its ASCII (punycode) form when
	 * the intl extension is available.
	 *
	 * @param string $url URL.
	 */
	private static function encode_non_ascii( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( is_string( $host ) && preg_match( '/[^\x00-\x7F]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );

			if ( is_string( $ascii ) ) {
				$url = (string) preg_replace( '/' . preg_quote( $host, '/' ) . '/', $ascii, $url, 1 );
			}
		}

		return (string) preg_replace_callback(
			'/[^\x00-\x7F]+/',
			static function ( array $characters ): string {
				return rawurlencode( $characters[0] );
			},
			$url
		);
	}

	/**
	 * Returns a `YYYY-MM-DD` date, or an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function date( $value ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $value ), $parts ) ) {
			return '';
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? trim( $value ) : '';
	}

	/**
	 * Returns a lowercase six-digit hex colour, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Value used when the colour is invalid.
	 */
	public static function hex_color( $value, string $fallback ): string {
		if ( ! is_string( $value ) ) {
			return $fallback;
		}

		$color = sanitize_hex_color( trim( $value ) );

		if ( ! $color ) {
			return $fallback;
		}

		if ( 4 === strlen( $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}

		return strtolower( $color );
	}

	/**
	 * Returns the value when it is one of the allowed values, or the fallback.
	 *
	 * @param mixed         $value    Raw value.
	 * @param array<string> $allowed  Allowed values.
	 * @param string        $fallback Value used when the value is not allowed.
	 */
	public static function choice( $value, array $allowed, string $fallback ): string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Returns a boolean from common truthy and falsy representations.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function bool( $value ): bool {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Returns a slug-like identifier made of lowercase letters, digits and hyphens.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function key( $value ): string {
		return is_scalar( $value ) ? sanitize_title( (string) $value ) : '';
	}

	/**
	 * Returns a list of unique strings that are all in the allowed values.
	 *
	 * @param mixed         $value   Raw value.
	 * @param array<string> $allowed Allowed values.
	 * @return list<string>
	 */
	public static function choices( $value, array $allowed ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$values = array_filter(
			$value,
			static function ( $item ) use ( $allowed ): bool {
				return is_string( $item ) && in_array( $item, $allowed, true );
			}
		);

		return array_values( array_unique( $values ) );
	}
}
