<?php
/**
 * Builds ClaimReview and MediaReview structured data.
 *
 * @package Verdictly
 */

namespace Verdictly\Schema;

use Verdictly\Claims\Claims;
use Verdictly\Rating\Scales;
use Verdictly\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the claims of a post into schema.org nodes.
 *
 * @see https://developers.google.com/search/docs/appearance/structured-data/factcheck
 * @see https://schema.org/MediaReview
 */
final class JsonLd {

	/**
	 * Returns the nodes for a post, without `@context`.
	 *
	 * @param WP_Post $post Post.
	 * @return list<array<string, mixed>>
	 */
	public static function nodes_for_post( WP_Post $post ): array {
		return self::nodes_for_claims( $post, Claims::for_post( $post->ID ) );
	}

	/**
	 * Returns the nodes for the given claims of a post, without `@context`.
	 *
	 * @param WP_Post                    $post   Post the claims belong to.
	 * @param list<array<string, mixed>> $claims Claims.
	 * @return list<array<string, mixed>>
	 */
	public static function nodes_for_claims( WP_Post $post, array $claims ): array {
		$nodes = array();

		foreach ( $claims as $claim ) {
			if ( ! empty( $claim['exclude_schema'] ) ) {
				continue;
			}

			$claim_review = self::claim_review( $post, $claim );
			$media_review = self::media_review( $post, $claim );

			if ( null !== $claim_review ) {
				$nodes[] = $claim_review;
			}

			if ( null !== $media_review ) {
				$nodes[] = $media_review;
			}
		}

		/**
		 * Filters the structured data nodes of a post.
		 *
		 * @param list<array<string, mixed>> $nodes  ClaimReview and MediaReview nodes, without `@context`.
		 * @param WP_Post                    $post   Post.
		 * @param list<array<string, mixed>> $claims Claims the nodes were built from.
		 */
		$filtered = apply_filters( 'verdictly_schema_nodes', $nodes, $post, $claims );

		return is_array( $filtered ) ? array_values( $filtered ) : $nodes;
	}

	/**
	 * Builds the ClaimReview of a claim, or null when it lacks a claim or verdict.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>|null
	 */
	public static function claim_review( WP_Post $post, array $claim ): ?array {
		$rating = self::rating( $claim );

		if ( '' === trim( (string) $claim['claim'] ) || null === $rating ) {
			return null;
		}

		$node = array(
			'@type'         => 'ClaimReview',
			'url'           => self::url( $post, $claim ),
			'datePublished' => self::review_date( $post, $claim ),
			'author'        => self::reviewer( $post, $claim ),
			'claimReviewed' => self::single_line( (string) $claim['claim'] ),
			'reviewRating'  => $rating,
		);

		$item_reviewed = self::item_reviewed( $claim );

		if ( null !== $item_reviewed ) {
			$node['itemReviewed'] = $item_reviewed;
		}

		return $node;
	}

	/**
	 * Builds the MediaReview of a claim, or null when it has no complete media details.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>|null
	 */
	public static function media_review( WP_Post $post, array $claim ): ?array {
		if ( empty( $claim['media_enabled'] ) || '' === $claim['media_category'] ) {
			return null;
		}

		$appearance = array(
			'@type' => self::media_object_type( (string) $claim['media_type'] ),
		);

		if ( '' !== $claim['media_url'] ) {
			$appearance['url'] = $claim['media_url'];
		}

		$file = $claim['media_attachment_id'] ? wp_get_attachment_url( (int) $claim['media_attachment_id'] ) : false;

		if ( $file ) {
			$appearance['contentUrl'] = $file;
		}

		if ( 1 === count( $appearance ) ) {
			return null;
		}

		$item = array(
			'@type'               => 'MediaReviewItem',
			'mediaItemAppearance' => array( $appearance ),
		);

		$claimant = self::claimant( $claim );

		if ( null !== $claimant ) {
			$item['creator'] = $claimant;
		}

		$node = array(
			'@type'                     => 'MediaReview',
			'url'                       => self::url( $post, $claim ),
			'datePublished'             => self::review_date( $post, $claim ),
			'author'                    => self::reviewer( $post, $claim ),
			'mediaAuthenticityCategory' => 'https://schema.org/' . $claim['media_category'],
			'itemReviewed'              => $item,
		);

		if ( '' !== $claim['explanation'] ) {
			$node['originalMediaContextDescription'] = self::single_line( (string) $claim['explanation'] );
		}

		return $node;
	}

	/**
	 * Returns the organisation that publishes the fact checks.
	 *
	 * @return array<string, mixed>
	 */
	public static function organisation(): array {
		$settings = Settings::get()['organisation'];
		$node     = array(
			'@type' => 'Organization',
			'name'  => '' !== $settings['name'] ? $settings['name'] : (string) get_bloginfo( 'name' ),
			'url'   => '' !== $settings['url'] ? $settings['url'] : home_url( '/' ),
		);

		$logo = $settings['logo_id'] ? wp_get_attachment_image_url( $settings['logo_id'], 'full' ) : false;

		if ( $logo ) {
			$node['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
		}

		if ( array() !== $settings['same_as'] ) {
			$node['sameAs'] = $settings['same_as'];
		}

		return $node;
	}

	/**
	 * Returns the Rating of a claim, or null when it has no verdict.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>|null
	 */
	private static function rating( array $claim ): ?array {
		$level = Scales::find_level( (string) $claim['scale_id'], (string) $claim['level_id'] );
		$scale = Scales::get( (string) $claim['scale_id'] );
		$name  = '' !== $claim['alternate_name'] ? (string) $claim['alternate_name'] : ( null !== $level ? $level['label'] : '' );

		if ( '' === $name ) {
			return null;
		}

		$rating = array(
			'@type'         => 'Rating',
			'alternateName' => $name,
		);

		if ( null !== $level && null !== $level['value'] ) {
			$rating['ratingValue'] = $level['value'];
			$rating['bestRating']  = $scale['best'];
			$rating['worstRating'] = $scale['worst'];
		} elseif ( null === $level && isset( $claim['legacy_rating'] ) && is_array( $claim['legacy_rating'] ) ) {
			$rating = array_merge( $rating, self::legacy_rating( $claim['legacy_rating'] ) );
		}

		return $rating;
	}

	/**
	 * Returns the rating properties kept from Full Fact data.
	 *
	 * @param array<string, mixed> $legacy Legacy rating.
	 * @return array<string, mixed>
	 */
	private static function legacy_rating( array $legacy ): array {
		$properties = array();

		if ( null !== $legacy['value'] ) {
			$properties['ratingValue'] = $legacy['value'];
			$properties['bestRating']  = $legacy['best'];
			$properties['worstRating'] = $legacy['worst'];
		}

		if ( '' !== $legacy['image'] ) {
			$properties['image'] = $legacy['image'];
		}

		return $properties;
	}

	/**
	 * Returns the Claim being reviewed, or null when nothing is known about it.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>|null
	 */
	private static function item_reviewed( array $claim ): ?array {
		$item     = array( '@type' => 'Claim' );
		$claimant = self::claimant( $claim );

		if ( null !== $claimant ) {
			$item['author'] = $claimant;
		}

		if ( '' !== $claim['claim_date'] ) {
			$item['datePublished'] = $claim['claim_date'];
		}

		$appearances = array_values( array_diff( (array) $claim['appearances'], array( $claim['first_appearance'] ) ) );

		if ( array() !== $appearances ) {
			$item['appearance'] = array_map( array( self::class, 'creative_work' ), $appearances );
		}

		if ( '' !== $claim['first_appearance'] ) {
			$item['firstAppearance'] = self::creative_work( (string) $claim['first_appearance'] );
		}

		return count( $item ) > 1 ? $item : null;
	}

	/**
	 * Returns the person or organisation who made the claim, or null when unknown.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>|null
	 */
	private static function claimant( array $claim ): ?array {
		if ( '' === $claim['claimant_name'] ) {
			return null;
		}

		$claimant = array(
			'@type' => $claim['claimant_type'],
			'name'  => $claim['claimant_name'],
		);

		if ( 'Person' === $claim['claimant_type'] && '' !== $claim['claimant_job_title'] ) {
			$claimant['jobTitle'] = $claim['claimant_job_title'];
		}

		if ( '' !== $claim['claimant_url'] ) {
			$claimant['sameAs'] = $claim['claimant_url'];
		}

		return $claimant;
	}

	/**
	 * Returns who reviewed the claim.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 * @return array<string, mixed>
	 */
	private static function reviewer( WP_Post $post, array $claim ): array {
		$settings = Settings::get()['organisation'];
		$mode     = 'default' === $claim['reviewer'] ? $settings['reviewer'] : $claim['reviewer'];

		if ( 'author' === $mode ) {
			$name = get_the_author_meta( 'display_name', (int) $post->post_author );

			if ( '' !== $name ) {
				return array(
					'@type' => 'Person',
					'name'  => $name,
					'url'   => get_author_posts_url( (int) $post->post_author ),
				);
			}
		}

		if ( 'custom' === $mode ) {
			$name = 'default' === $claim['reviewer'] ? $settings['reviewer_name'] : (string) $claim['reviewer_name'];

			if ( '' !== $name ) {
				return array(
					'@type'    => 'Person',
					'name'     => $name,
					'worksFor' => self::organisation(),
				);
			}
		}

		return self::organisation();
	}

	/**
	 * Returns the URL of the claim on the post.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 */
	private static function url( WP_Post $post, array $claim ): string {
		return (string) get_permalink( $post ) . '#' . $claim['anchor'];
	}

	/**
	 * Returns the review date: the claim's own date, or the post's publication date.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 */
	private static function review_date( WP_Post $post, array $claim ): string {
		return '' !== $claim['review_date'] ? (string) $claim['review_date'] : (string) get_the_date( 'Y-m-d', $post );
	}

	/**
	 * Returns a CreativeWork for a URL.
	 *
	 * @param string $url URL.
	 * @return array{"@type": string, url: string}
	 */
	private static function creative_work( string $url ): array {
		return array(
			'@type' => 'CreativeWork',
			'url'   => $url,
		);
	}

	/**
	 * Returns the schema.org type for a kind of media.
	 *
	 * @param string $type `image`, `video` or `audio`.
	 */
	private static function media_object_type( string $type ): string {
		$types = array(
			'image' => 'ImageObject',
			'video' => 'VideoObject',
			'audio' => 'AudioObject',
		);

		return $types[ $type ] ?? 'MediaObject';
	}

	/**
	 * Collapses whitespace so multi-line text fits a single-line property.
	 *
	 * @param string $text Text.
	 */
	private static function single_line( string $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}
}
