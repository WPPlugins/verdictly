<?php
/**
 * Compatibility with the Full Fact "Claim Review Schema" plugin.
 *
 * @package Verdictly
 */

namespace Verdictly\Compat;

use Verdictly\Claims\ClaimFields;
use Verdictly\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Reads data saved by Full Fact's plugin (version 1.0.5 and earlier).
 *
 * Full Fact stores every claim of a post in one serialised array under
 * `_fullfact_all_claims`, and its organisation settings in `cr-*` options.
 * Nothing here writes to Full Fact's data.
 */
final class FullFact {

	/**
	 * Full Fact's post meta key.
	 */
	public const META_KEY = '_fullfact_all_claims';

	/**
	 * Full Fact's function that prints its JSON-LD on `wp_head`.
	 */
	public const OUTPUT_CALLBACK = 'claim_review_build_json_ld';

	/**
	 * Value of the `source` key on converted claims.
	 */
	public const SOURCE = 'fullfact';

	/**
	 * Converts a post's Full Fact claims into this plugin's claim format.
	 *
	 * Converted claims have no verdict label, because Full Fact's verdicts are
	 * free text. The text becomes the `alternate_name`. They also carry
	 * `source` and `legacy_rating` keys, which are dropped when the claims are
	 * saved.
	 *
	 * @param int $post_id Post ID.
	 * @return list<array<string, mixed>>
	 */
	public static function claims_for_post( int $post_id ): array {
		$raw = get_post_meta( $post_id, self::META_KEY, true );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$claims = array();

		foreach ( array_values( $raw ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$claim = self::convert( $item, $index );

			if ( '' !== $claim['claim'] ) {
				$claims[] = $claim;
			}
		}

		return $claims;
	}

	/**
	 * Whether a post has Full Fact claims.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function has_claims( int $post_id ): bool {
		return array() !== self::claims_for_post( $post_id );
	}

	/**
	 * Returns Full Fact's organisation settings, or null when there are none.
	 *
	 * @return array{name: string, url: string}|null
	 */
	public static function organisation(): ?array {
		$name = Sanitize::text( get_option( 'cr-organisation-name', '' ) );
		$url  = Sanitize::url( get_option( 'cr-organisation-url', '' ) );

		if ( '' === $name && '' === $url ) {
			return null;
		}

		return array(
			'name' => $name,
			'url'  => $url,
		);
	}

	/**
	 * Whether Full Fact's plugin is loaded.
	 */
	public static function is_active(): bool {
		return function_exists( self::OUTPUT_CALLBACK );
	}

	/**
	 * Converts one Full Fact claim.
	 *
	 * @param array<mixed> $item  Full Fact claim.
	 * @param int          $index Position of the claim.
	 * @return array<string, mixed>
	 */
	private static function convert( array $item, int $index ): array {
		$appearance = isset( $item['appearance'] ) && is_array( $item['appearance'] ) ? $item['appearance'] : array();
		// Full Fact saved URLs with esc_url(), which stores & as &#038;.
		$urls  = isset( $appearance['url'] ) && is_array( $appearance['url'] ) ? array_map( array( self::class, 'decode_url' ), $appearance['url'] ) : array();
		$claim = ClaimFields::sanitize(
			array(
				'id'                 => 'fullfact-' . ( $index + 1 ),
				'anchor'             => $item['anchor'] ?? '',
				'claim'              => $item['claimreviewed'] ?? '',
				'claim_date'         => self::date( $item['date'] ?? '' ),
				'claimant_name'      => $item['author'] ?? '',
				'claimant_job_title' => $item['job-title'] ?? '',
				'location'           => $item['location'] ?? '',
				'appearances'        => $urls,
				'alternate_name'     => $item['assessment'] ?? '',
			),
			$index
		);

		if ( ! empty( $appearance['original'] ) && array() !== $claim['appearances'] ) {
			$claim['first_appearance'] = $claim['appearances'][0];
		}

		$claim['source']        = self::SOURCE;
		$claim['legacy_rating'] = self::rating( $item );

		return $claim;
	}

	/**
	 * Returns Full Fact's numeric rating and image, when set.
	 *
	 * @param array<mixed> $item Full Fact claim.
	 * @return array{value: int|null, best: int|null, worst: int|null, image: string}
	 */
	private static function rating( array $item ): array {
		$best  = get_option( 'cr-organisation-max-number-rating', '' );
		$worst = get_option( 'cr-organisation-min-number-rating', '' );
		$value = $item['numeric-rating'] ?? '';
		$valid = is_numeric( $value ) && is_numeric( $best ) && is_numeric( $worst ) && -1 !== (int) $best && -1 !== (int) $worst;

		return array(
			'value' => $valid ? (int) $value : null,
			'best'  => $valid ? (int) $best : null,
			'worst' => $valid ? (int) $worst : null,
			'image' => Sanitize::url( self::decode_url( $item['rating-image'] ?? '' ) ),
		);
	}

	/**
	 * Decodes the HTML entities esc_url() added to a stored URL.
	 *
	 * @param mixed $url Stored URL.
	 */
	private static function decode_url( $url ): string {
		return is_string( $url ) ? html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
	}

	/**
	 * Normalises a Full Fact date, which is usually `YYYY-MM-DD` but is free text.
	 *
	 * @param mixed $value Raw date.
	 */
	private static function date( $value ): string {
		$date = Sanitize::date( $value );

		if ( '' !== $date || ! is_string( $value ) || '' === trim( $value ) ) {
			return $date;
		}

		$timestamp = strtotime( $value );

		return false === $timestamp ? '' : gmdate( 'Y-m-d', $timestamp );
	}
}
