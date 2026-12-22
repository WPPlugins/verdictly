<?php
/**
 * Export and import.
 *
 * @package Verdictly
 */

namespace Verdictly\Tools;

use Verdictly\Claims\ClaimFields;
use Verdictly\Claims\Claims;
use Verdictly\Rating\Scales;
use Verdictly\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Exports claims, scales and settings, and imports them again.
 *
 * JSON holds everything. CSV holds claims only, one row per claim. On import,
 * posts are matched by ID when the slug also matches, and otherwise by slug
 * and post type, so data can move between sites. The claims of every matched
 * post are replaced.
 */
final class Transfer {

	/**
	 * Version of the export format.
	 */
	public const FORMAT_VERSION = 1;

	/**
	 * CSV columns: post fields, then claim fields.
	 */
	private const POST_COLUMNS = array( 'post_id', 'post_slug', 'post_type', 'post_title' );

	/**
	 * Returns everything as an export array.
	 *
	 * @return array<string, mixed>
	 */
	public static function export(): array {
		$posts = array();

		foreach ( self::posts_with_claims() as $post ) {
			$posts[] = array(
				'id'        => $post->ID,
				'slug'      => $post->post_name,
				'post_type' => $post->post_type,
				'title'     => $post->post_title,
				'claims'    => Claims::own( $post->ID ),
			);
		}

		return array(
			'plugin'      => 'verdictly',
			'version'     => self::FORMAT_VERSION,
			'exported_at' => gmdate( 'c' ),
			'site'        => home_url( '/' ),
			'settings'    => Settings::get(),
			'scales'      => Scales::all(),
			'posts'       => $posts,
		);
	}

	/**
	 * Returns every claim as CSV, one row per claim.
	 */
	public static function export_csv(): string {
		$rows = array();

		foreach ( self::posts_with_claims() as $post ) {
			foreach ( Claims::own( $post->ID ) as $claim ) {
				$claim['appearances'] = implode( ' ', (array) $claim['appearances'] );
				$rows[]               = array_merge(
					array(
						'post_id'    => $post->ID,
						'post_slug'  => $post->post_name,
						'post_type'  => $post->post_type,
						'post_title' => $post->post_title,
					),
					$claim
				);
			}
		}

		return Csv::write( self::csv_header(), $rows );
	}

	/**
	 * Imports JSON or CSV, or only reports what an import would change.
	 *
	 * @param string $format  `json` or `csv`.
	 * @param string $content File contents.
	 * @param bool   $dry_run Whether to report without changing anything.
	 * @return array{settings: bool, scales: int, posts: int, claims: int, not_found: list<string>, error: string}
	 */
	public static function import( string $format, string $content, bool $dry_run ): array {
		$summary = array(
			'settings'  => false,
			'scales'    => 0,
			'posts'     => 0,
			'claims'    => 0,
			'not_found' => array(),
			'error'     => '',
		);

		$data = 'csv' === $format ? self::parse_csv( $content ) : self::parse_json( $content );

		if ( null === $data ) {
			$summary['error'] = 'csv' === $format
				? __( 'The file is not a Verdictly CSV export. It needs a header row with post_slug and claim columns.', 'verdictly' )
				: __( 'The file is not a Verdictly JSON export.', 'verdictly' );

			return $summary;
		}

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$summary['settings'] = true;

			if ( ! $dry_run ) {
				Settings::update( $data['settings'] );
			}
		}

		if ( isset( $data['scales'] ) && is_array( $data['scales'] ) ) {
			$summary['scales'] = count( Scales::sanitize_all( $data['scales'] ) );

			if ( ! $dry_run && $summary['scales'] > 0 ) {
				Scales::update( $data['scales'] );
			}
		}

		$same_site = isset( $data['site'] ) && untrailingslashit( (string) $data['site'] ) === untrailingslashit( home_url( '/' ) );

		foreach ( (array) ( $data['posts'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post = self::find_post( $item, $same_site );

			if ( null === $post ) {
				$summary['not_found'][] = (string) ( $item['slug'] ?? $item['id'] ?? '' );
				continue;
			}

			$claims = ClaimFields::sanitize_list( $item['claims'] ?? array() );

			++$summary['posts'];
			$summary['claims'] += count( $claims );

			if ( ! $dry_run ) {
				Claims::save( $post->ID, $claims );
			}
		}

		return $summary;
	}

	/**
	 * Returns the CSV header row.
	 *
	 * @return list<string>
	 */
	public static function csv_header(): array {
		return array_merge( self::POST_COLUMNS, array_keys( ClaimFields::defaults() ) );
	}

	/**
	 * Parses a JSON export.
	 *
	 * @param string $content JSON text.
	 * @return array<string, mixed>|null
	 */
	private static function parse_json( string $content ): ?array {
		$data = json_decode( $content, true );

		if ( ! is_array( $data ) || 'verdictly' !== ( $data['plugin'] ?? '' ) ) {
			return null;
		}

		return $data;
	}

	/**
	 * Parses a CSV export into the same shape as a JSON export, grouping rows by post.
	 *
	 * @param string $content CSV text.
	 * @return array<string, mixed>|null
	 */
	private static function parse_csv( string $content ): ?array {
		$rows = Csv::read( $content );

		if ( array() === $rows || ! array_key_exists( 'post_slug', $rows[0] ) || ! array_key_exists( 'claim', $rows[0] ) ) {
			return null;
		}

		$posts = array();

		foreach ( $rows as $row ) {
			$post_id = $row['post_id'] ?? '';
			$key     = $post_id . '|' . $row['post_slug'] . '|' . ( $row['post_type'] ?? '' );

			if ( ! isset( $posts[ $key ] ) ) {
				$posts[ $key ] = array(
					'id'        => (int) $post_id,
					'slug'      => $row['post_slug'],
					'post_type' => $row['post_type'] ?? 'post',
					'claims'    => array(),
				);
			}

			$claim                = array_diff_key( $row, array_flip( self::POST_COLUMNS ) );
			$claim['appearances'] = preg_split( '/\s+/', trim( $row['appearances'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );

			$posts[ $key ]['claims'][] = $claim;
		}

		return array( 'posts' => array_values( $posts ) );
	}

	/**
	 * Finds the post an imported item belongs to.
	 *
	 * An ID alone, without a matching slug, is trusted only for files exported
	 * from this site, since IDs on another site point at unrelated posts.
	 *
	 * @param array<string, mixed> $item      Imported post.
	 * @param bool                 $same_site Whether the file was exported from this site.
	 */
	private static function find_post( array $item, bool $same_site ): ?WP_Post {
		$post_types = Settings::enabled_post_types();
		$slug       = isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '';
		$post_type  = isset( $item['post_type'] ) ? sanitize_key( (string) $item['post_type'] ) : 'post';
		$post       = isset( $item['id'] ) ? get_post( absint( $item['id'] ) ) : null;

		if ( $post instanceof WP_Post && in_array( $post->post_type, $post_types, true ) ) {
			$slug_matches = '' !== $slug && $post->post_name === $slug;

			if ( $slug_matches || ( $same_site && '' === $slug ) ) {
				return $post;
			}
		}

		if ( '' === $slug || ! in_array( $post_type, $post_types, true ) ) {
			return null;
		}

		$posts = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => $post_type,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'suppress_filters' => false,
			)
		);

		return isset( $posts[0] ) && $posts[0] instanceof WP_Post ? $posts[0] : null;
	}

	/**
	 * Returns every post that has claims saved by this plugin.
	 *
	 * @return list<WP_Post>
	 */
	private static function posts_with_claims(): array {
		$posts = get_posts(
			array(
				'post_type'        => Settings::enabled_post_types(),
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'   => -1,
				'meta_key'         => Claims::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Export runs on demand in the admin.
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		// A saved empty list still leaves a meta row, so check the claims themselves.
		return array_values(
			array_filter(
				$posts,
				static function ( $post ): bool {
					return $post instanceof WP_Post && array() !== Claims::own( $post->ID );
				}
			)
		);
	}
}
