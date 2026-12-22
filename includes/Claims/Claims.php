<?php
/**
 * Claims stored on posts.
 *
 * @package Verdictly
 */

namespace Verdictly\Claims;

use Verdictly\Compat\FullFact;
use Verdictly\Settings\Settings;
use Verdictly\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and reads the claims and per-post options stored in post meta.
 */
final class Claims {

	/**
	 * Meta key holding the list of claims.
	 */
	public const META_KEY = '_verdictly_claims';

	/**
	 * Meta key holding the per-post display options.
	 */
	public const OPTIONS_META_KEY = '_verdictly_post_options';

	/**
	 * Per-post choices for showing the box automatically. `default` follows the site setting.
	 */
	public const SHOW_BOX = array( 'default', 'hide', 'before', 'after', 'after_first_paragraph' );

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ), 20 );
	}

	/**
	 * Registers the post meta for every post type that can have fact checks.
	 */
	public function register_meta(): void {
		foreach ( Settings::enabled_post_types() as $post_type ) {
			// REST exposes meta only for post types that support custom fields.
			add_post_type_support( $post_type, 'custom-fields' );

			register_post_meta(
				$post_type,
				self::META_KEY,
				array(
					'type'              => 'array',
					'single'            => true,
					'default'           => array(),
					'sanitize_callback' => array( ClaimFields::class, 'sanitize_list' ),
					'auth_callback'     => array( self::class, 'can_edit' ),
					'show_in_rest'      => array(
						// Only in the edit context, so password-protected and draft claims stay private.
						'schema' => array(
							'context' => array( 'edit' ),
							'type'    => 'array',
							'items'   => ClaimFields::rest_schema(),
						),
					),
				)
			);

			register_post_meta(
				$post_type,
				self::OPTIONS_META_KEY,
				array(
					'type'              => 'object',
					'single'            => true,
					'default'           => self::default_post_options(),
					'sanitize_callback' => array( self::class, 'sanitize_post_options' ),
					'auth_callback'     => array( self::class, 'can_edit' ),
					'show_in_rest'      => array(
						'schema' => array(
							'context'              => array( 'edit' ),
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'show_box' => array(
									'type' => 'string',
									'enum' => self::SHOW_BOX,
								),
								'schema'   => array( 'type' => 'boolean' ),
							),
						),
					),
				)
			);
		}
	}

	/**
	 * Whether the current user can edit the meta of a post.
	 *
	 * @param bool   $allowed  Whether the user can edit by default.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ): bool {
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Returns the claims to show for a post.
	 *
	 * Uses the post's own claims, or converted Full Fact claims when the post
	 * has none of its own.
	 *
	 * @param int $post_id Post ID.
	 * @return list<array<string, mixed>>
	 */
	public static function for_post( int $post_id ): array {
		$own = self::own( $post_id );

		return array() !== $own ? $own : FullFact::claims_for_post( $post_id );
	}

	/**
	 * Returns only the claims saved by this plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return list<array<string, mixed>>
	 */
	public static function own( int $post_id ): array {
		return ClaimFields::sanitize_list( get_post_meta( $post_id, self::META_KEY, true ) );
	}

	/**
	 * Sanitises and saves the claims of a post.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $claims  Raw claims.
	 * @return list<array<string, mixed>> The saved claims.
	 */
	public static function save( int $post_id, $claims ): array {
		if ( $post_id < 1 ) {
			return array();
		}

		$clean = ClaimFields::sanitize_list( $claims );

		if ( array() === $clean ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, $clean );
		}

		return $clean;
	}

	/**
	 * Returns the per-post options.
	 *
	 * @param int $post_id Post ID.
	 * @return array{show_box: string, schema: bool}
	 */
	public static function post_options( int $post_id ): array {
		return self::sanitize_post_options( get_post_meta( $post_id, self::OPTIONS_META_KEY, true ) );
	}

	/**
	 * Returns the default per-post options.
	 *
	 * @return array{show_box: string, schema: bool}
	 */
	public static function default_post_options(): array {
		return array(
			'show_box' => 'default',
			'schema'   => true,
		);
	}

	/**
	 * Sanitises the per-post options.
	 *
	 * @param mixed $raw Raw options.
	 * @return array{show_box: string, schema: bool}
	 */
	public static function sanitize_post_options( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();

		return array(
			'show_box' => Sanitize::choice( $raw['show_box'] ?? null, self::SHOW_BOX, 'default' ),
			'schema'   => Sanitize::bool( $raw['schema'] ?? true ),
		);
	}
}
