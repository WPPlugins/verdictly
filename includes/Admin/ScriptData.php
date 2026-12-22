<?php
/**
 * Data passed to the admin scripts.
 *
 * @package Verdictly
 */

namespace Verdictly\Admin;

use Verdictly\Claims\ClaimFields;
use Verdictly\Claims\Claims;
use Verdictly\Compat\FullFact;
use Verdictly\Frontend\Assets;
use Verdictly\Frontend\Renderer;
use Verdictly\Rating\Scales;
use Verdictly\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `window.verdictlyData` object and enqueues the admin scripts.
 */
final class ScriptData {

	/**
	 * Enqueues a built script with its styles, translations and data.
	 *
	 * @param string       $entry Build entry name, such as `editor`.
	 * @param WP_Post|null $post  Post being edited, if any.
	 */
	public static function enqueue( string $entry, ?WP_Post $post = null ): void {
		$handle = 'verdictly-' . $entry;
		$asset  = Assets::asset( $entry );

		wp_enqueue_script( $handle, plugins_url( "build/{$entry}.js", VERDICTLY_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( $handle, 'verdictly', VERDICTLY_DIR . 'languages' );
		wp_add_inline_script( $handle, 'window.verdictlyData = ' . wp_json_encode( self::data( $post ) ) . ';', 'before' );

		if ( is_readable( VERDICTLY_DIR . "build/{$entry}.css" ) ) {
			wp_enqueue_style( $handle, plugins_url( "build/{$entry}.css", VERDICTLY_FILE ), array( 'wp-components' ), $asset['version'] );
			wp_style_add_data( $handle, 'rtl', 'replace' );
		}
	}

	/**
	 * Returns the data shared by the editor, the Classic metabox and the settings screen.
	 *
	 * @param WP_Post|null $post Post being edited, if any.
	 * @return array<string, mixed>
	 */
	public static function data( ?WP_Post $post = null ): array {
		$settings = Settings::get();
		$legacy   = null !== $post && array() === Claims::own( $post->ID ) ? FullFact::claims_for_post( $post->ID ) : array();

		return array(
			'postId'          => null !== $post ? $post->ID : 0,
			'scales'          => Scales::all(),
			'display'         => $settings['display'],
			'organisation'    => array(
				'name'          => $settings['organisation']['name'],
				'reviewer'      => $settings['organisation']['reviewer'],
				'reviewer_name' => $settings['organisation']['reviewer_name'],
			),
			'schemaEnabled'   => $settings['schema']['enabled'],
			'legacyClaims'    => $legacy,
			'siteUrl'         => home_url( '/' ),
			'mediaCategories' => array_map(
				static function ( string $category ): array {
					return array(
						'value' => $category,
						'label' => Renderer::media_category_label( $category ),
					);
				},
				ClaimFields::MEDIA_CATEGORIES
			),
			'icons'           => Scales::ICONS,
			'postTypes'       => array_map(
				static function ( string $name ): array {
					$object = get_post_type_object( $name );

					return array(
						'value' => $name,
						'label' => null !== $object ? (string) $object->labels->singular_name : $name,
					);
				},
				Settings::public_post_types()
			),
		);
	}
}
