<?php
/**
 * The fields of a claim.
 *
 * @package Verdictly
 */

namespace Verdictly\Claims;

use Verdictly\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Defines, sanitises and describes the fields of one claim.
 *
 * Claims are flat arrays so they map one to one onto REST, CSV and JSON
 * exports.
 */
final class ClaimFields {

	/**
	 * Types of claimant.
	 */
	public const CLAIMANT_TYPES = array( 'Person', 'Organization' );

	/**
	 * Who is shown as the reviewer. `default` uses the site setting.
	 */
	public const REVIEWERS = array( 'default', 'organisation', 'author', 'custom' );

	/**
	 * Kinds of media a MediaReview can cover.
	 */
	public const MEDIA_TYPES = array( 'image', 'video', 'audio' );

	/**
	 * The schema.org MediaManipulationRatingEnumeration members.
	 *
	 * @see https://schema.org/MediaManipulationRatingEnumeration
	 */
	public const MEDIA_CATEGORIES = array(
		'OriginalMediaContent',
		'DecontextualizedContent',
		'EditedOrCroppedContent',
		'TransformedContent',
		'StagedContent',
		'SatireOrParodyContent',
	);

	/**
	 * Returns an empty claim.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'id'                  => '',
			'anchor'              => '',
			'claim'               => '',
			'claim_date'          => '',
			'claimant_name'       => '',
			'claimant_type'       => 'Person',
			'claimant_job_title'  => '',
			'claimant_url'        => '',
			'location'            => '',
			'appearances'         => array(),
			'first_appearance'    => '',
			'scale_id'            => '',
			'level_id'            => '',
			'explanation'         => '',
			'alternate_name'      => '',
			'reviewer'            => 'default',
			'reviewer_name'       => '',
			'review_date'         => '',
			'media_enabled'       => false,
			'media_url'           => '',
			'media_attachment_id' => 0,
			'media_type'          => 'image',
			'media_category'      => '',
			'exclude_schema'      => false,
		);
	}

	/**
	 * Sanitises one claim.
	 *
	 * @param array<mixed> $raw   Raw claim.
	 * @param int          $index Position of the claim in the post, used for missing IDs and anchors.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw, int $index ): array {
		$id          = Sanitize::key( $raw['id'] ?? '' );
		$anchor      = Sanitize::key( $raw['anchor'] ?? '' );
		$appearances = self::urls( $raw['appearances'] ?? array() );
		$first       = Sanitize::url( $raw['first_appearance'] ?? '' );

		if ( '' !== $first && ! in_array( $first, $appearances, true ) ) {
			array_unshift( $appearances, $first );
		}

		return array(
			'id'                  => '' !== $id ? $id : self::new_id(),
			'anchor'              => '' !== $anchor ? $anchor : 'claim-' . ( $index + 1 ),
			'claim'               => Sanitize::textarea( $raw['claim'] ?? '' ),
			'claim_date'          => Sanitize::date( $raw['claim_date'] ?? '' ),
			'claimant_name'       => Sanitize::text( $raw['claimant_name'] ?? '' ),
			'claimant_type'       => Sanitize::choice( $raw['claimant_type'] ?? null, self::CLAIMANT_TYPES, 'Person' ),
			'claimant_job_title'  => Sanitize::text( $raw['claimant_job_title'] ?? '' ),
			'claimant_url'        => Sanitize::url( $raw['claimant_url'] ?? '' ),
			'location'            => Sanitize::text( $raw['location'] ?? '' ),
			'appearances'         => $appearances,
			'first_appearance'    => $first,
			'scale_id'            => Sanitize::key( $raw['scale_id'] ?? '' ),
			'level_id'            => Sanitize::key( $raw['level_id'] ?? '' ),
			'explanation'         => Sanitize::textarea( $raw['explanation'] ?? '' ),
			'alternate_name'      => Sanitize::text( $raw['alternate_name'] ?? '' ),
			'reviewer'            => Sanitize::choice( $raw['reviewer'] ?? null, self::REVIEWERS, 'default' ),
			'reviewer_name'       => Sanitize::text( $raw['reviewer_name'] ?? '' ),
			'review_date'         => Sanitize::date( $raw['review_date'] ?? '' ),
			'media_enabled'       => Sanitize::bool( $raw['media_enabled'] ?? false ),
			'media_url'           => Sanitize::url( $raw['media_url'] ?? '' ),
			'media_attachment_id' => absint( $raw['media_attachment_id'] ?? 0 ),
			'media_type'          => Sanitize::choice( $raw['media_type'] ?? null, self::MEDIA_TYPES, 'image' ),
			'media_category'      => Sanitize::choice( $raw['media_category'] ?? null, self::MEDIA_CATEGORIES, '' ),
			'exclude_schema'      => Sanitize::bool( $raw['exclude_schema'] ?? false ),
		);
	}

	/**
	 * Sanitises the claims of a post, dropping empty ones and making anchors unique.
	 *
	 * @param mixed $raw Raw list of claims.
	 * @return list<array<string, mixed>>
	 */
	public static function sanitize_list( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$claims  = array();
		$anchors = array();
		$ids     = array();

		foreach ( array_values( $raw ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$claim = self::sanitize( $item, $index );

			if ( '' === $claim['claim'] && '' === $claim['level_id'] && '' === $claim['explanation'] ) {
				continue;
			}

			$claim['anchor'] = self::unique( $claim['anchor'], $anchors );
			$claim['id']     = in_array( $claim['id'], $ids, true ) ? self::new_id() : $claim['id'];
			$anchors[]       = $claim['anchor'];
			$ids[]           = $claim['id'];
			$claims[]        = $claim;
		}

		return $claims;
	}

	/**
	 * Returns the JSON schema of one claim, for REST registration.
	 *
	 * @return array<string, mixed>
	 */
	public static function rest_schema(): array {
		$string = array( 'type' => 'string' );

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'                  => $string,
				'anchor'              => $string,
				'claim'               => $string,
				'claim_date'          => $string,
				'claimant_name'       => $string,
				'claimant_type'       => array(
					'type' => 'string',
					'enum' => self::CLAIMANT_TYPES,
				),
				'claimant_job_title'  => $string,
				'claimant_url'        => $string,
				'location'            => $string,
				'appearances'         => array(
					'type'  => 'array',
					'items' => $string,
				),
				'first_appearance'    => $string,
				'scale_id'            => $string,
				'level_id'            => $string,
				'explanation'         => $string,
				'alternate_name'      => $string,
				'reviewer'            => array(
					'type' => 'string',
					'enum' => self::REVIEWERS,
				),
				'reviewer_name'       => $string,
				'review_date'         => $string,
				'media_enabled'       => array( 'type' => 'boolean' ),
				'media_url'           => $string,
				'media_attachment_id' => array( 'type' => 'integer' ),
				'media_type'          => array(
					'type' => 'string',
					'enum' => self::MEDIA_TYPES,
				),
				'media_category'      => array(
					'type' => 'string',
					'enum' => array_merge( array( '' ), self::MEDIA_CATEGORIES ),
				),
				'exclude_schema'      => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * Returns a new claim ID.
	 */
	public static function new_id(): string {
		return 'c' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
	}

	/**
	 * Returns valid, unique URLs.
	 *
	 * @param mixed $value Raw list.
	 * @return list<string>
	 */
	private static function urls( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( array( Sanitize::class, 'url' ), $value ) ) ) );
	}

	/**
	 * Returns the value, with a numeric suffix when it is already taken.
	 *
	 * @param string        $value Value.
	 * @param array<string> $taken Values in use.
	 */
	private static function unique( string $value, array $taken ): string {
		$candidate = $value;
		$suffix    = 2;

		while ( in_array( $candidate, $taken, true ) ) {
			$candidate = $value . '-' . $suffix;
			++$suffix;
		}

		return $candidate;
	}
}
