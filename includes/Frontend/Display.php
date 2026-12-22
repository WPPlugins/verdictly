<?php
/**
 * Shows the verdict box through the shortcode, the block and automatic insertion.
 *
 * @package Verdictly
 */

namespace Verdictly\Frontend;

use Verdictly\Claims\Claims;
use Verdictly\Settings\Settings;
use Verdictly\Support\Sanitize;
use WP_Block;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the renderer to the places a box can appear.
 */
final class Display {

	/**
	 * Shortcode tag.
	 */
	public const SHORTCODE = 'verdictly';

	/**
	 * Block name.
	 */
	public const BLOCK = 'verdictly/fact-check';

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		add_filter( 'the_content', array( $this, 'auto_insert' ), 20 );
	}

	/**
	 * Renders the `[verdictly]` shortcode.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'claim'         => 'all',
				'post'          => '',
				'style'         => '',
				'layout'        => '',
				'scheme'        => '',
				'heading'       => '',
				'heading_level' => '',
				'show'          => '',
				'open'          => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$current = get_post();
		$post    = '' !== $atts['post'] ? get_post( absint( $atts['post'] ) ) : $current;

		if ( ! $post instanceof WP_Post || ! self::can_show( $post ) ) {
			return '';
		}

		// Another post's claims are shown only when the reader may see that post.
		$is_current = $current instanceof WP_Post && $current->ID === $post->ID;

		if ( ! $is_current && ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post->ID ) ) {
			return '';
		}

		$options = array(
			'style'         => $atts['style'],
			'layout'        => $atts['layout'],
			'scheme'        => $atts['scheme'],
			'heading'       => $atts['heading'],
			'heading_level' => $atts['heading_level'],
			'open'          => '' !== $atts['open'] ? Sanitize::bool( $atts['open'] ) : null,
		);

		if ( '' !== $atts['show'] ) {
			$options['parts'] = array_map( 'trim', explode( ',', $atts['show'] ) );
		}

		return Renderer::render( $post, self::select( Claims::for_post( $post->ID ), $atts['claim'] ), $options );
	}

	/**
	 * Renders the Verdictly block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner content. The block has none.
	 * @param WP_Block|null        $block      Block instance.
	 */
	public static function render_block( array $attributes, string $content = '', ?WP_Block $block = null ): string {
		$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		$post    = get_post( $post_id );

		if ( ! $post instanceof WP_Post || ! self::can_show( $post ) ) {
			return '';
		}

		$claims = self::select( Claims::for_post( $post->ID ), (string) ( $attributes['claimId'] ?? '' ) );
		$html   = Renderer::render( $post, $claims, self::block_options( $attributes ) );

		if ( '' === $html ) {
			return '';
		}

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * Converts block attributes into display options.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return array<string, mixed>
	 */
	public static function block_options( array $attributes ): array {
		$options = array(
			'style'         => $attributes['boxStyle'] ?? '',
			'layout'        => $attributes['layout'] ?? '',
			'scheme'        => $attributes['scheme'] ?? '',
			'heading'       => $attributes['heading'] ?? '',
			'heading_level' => $attributes['headingLevel'] ?? '',
		);

		if ( isset( $attributes['parts'] ) && is_array( $attributes['parts'] ) ) {
			$options['parts'] = $attributes['parts'];
		}

		if ( isset( $attributes['open'] ) && is_bool( $attributes['open'] ) ) {
			$options['open'] = $attributes['open'];
		}

		return $options;
	}

	/**
	 * Adds the box to the content of single posts when automatic insertion applies.
	 *
	 * @param string $content Post content.
	 */
	public function auto_insert( $content ): string {
		$content = (string) $content;

		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post = get_post();

		if ( ! $post instanceof WP_Post || get_queried_object_id() !== $post->ID || ! self::can_show( $post ) ) {
			return $content;
		}

		$position = self::auto_insert_position( $post );

		if ( 'off' === $position || has_block( self::BLOCK, $post ) || has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			return $content;
		}

		$box = Renderer::render( $post, Claims::for_post( $post->ID ) );

		if ( '' === $box ) {
			return $content;
		}

		switch ( $position ) {
			case 'before':
				return $box . $content;
			case 'after_first_paragraph':
				return self::insert_after_first_paragraph( $content, $box );
			default:
				return $content . $box;
		}
	}

	/**
	 * Inserts markup after the first top-level paragraph, or at the end when there is none.
	 *
	 * Paragraphs inside quotes, lists, tables and other containers are skipped,
	 * so the box never lands inside them.
	 *
	 * @param string $content Rendered content.
	 * @param string $box     Markup to insert.
	 */
	public static function insert_after_first_paragraph( string $content, string $box ): string {
		$containers = 'blockquote|ul|ol|li|table|figure|details|aside|div|section';

		if ( ! preg_match_all( '#<(/?)(' . $containers . ')\b[^>]*>|</p>#i', $content, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $content . $box;
		}

		$depth = 0;

		foreach ( $tags as $tag ) {
			// Container tags fill the second group. A closing paragraph leaves it unset.
			if ( isset( $tag[2], $tag[1] ) ) {
				$depth = max( 0, $depth + ( '/' === $tag[1][0] ? -1 : 1 ) );
				continue;
			}

			if ( 0 === $depth ) {
				$end = $tag[0][1] + 4;

				return substr( $content, 0, $end ) . $box . substr( $content, $end );
			}
		}

		return $content . $box;
	}

	/**
	 * Returns where the box is inserted automatically on a post, or `off`.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function auto_insert_position( WP_Post $post ): string {
		$choice = Claims::post_options( $post->ID )['show_box'];

		if ( 'hide' === $choice ) {
			return 'off';
		}

		if ( 'default' !== $choice ) {
			return $choice;
		}

		$display = Settings::get()['display'];

		return in_array( $post->post_type, $display['auto_insert_post_types'], true ) ? $display['auto_insert'] : 'off';
	}

	/**
	 * Picks claims by number (from 1), anchor or ID. `all` or an empty value returns every claim.
	 *
	 * @param list<array<string, mixed>> $claims    Claims.
	 * @param string                     $selection Selection.
	 * @return list<array<string, mixed>>
	 */
	public static function select( array $claims, string $selection ): array {
		$selection = trim( $selection );

		if ( '' === $selection || 'all' === $selection ) {
			return $claims;
		}

		if ( ctype_digit( $selection ) ) {
			$index = (int) $selection - 1;

			return isset( $claims[ $index ] ) ? array( $claims[ $index ] ) : array();
		}

		foreach ( $claims as $claim ) {
			if ( $claim['anchor'] === $selection || $claim['id'] === $selection ) {
				return array( $claim );
			}
		}

		return array();
	}

	/**
	 * Whether boxes can be shown for a post.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function can_show( WP_Post $post ): bool {
		return in_array( $post->post_type, Settings::enabled_post_types(), true ) && ! post_password_required( $post );
	}
}
