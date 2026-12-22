<?php
/**
 * Renders the verdict box.
 *
 * @package Verdictly
 */

namespace Verdictly\Frontend;

use Verdictly\Claims\ClaimFields;
use Verdictly\Rating\Scales;
use Verdictly\Settings\Settings;
use Verdictly\Support\Sanitize;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the verdict box markup used by the block, the shortcode, automatic
 * insertion and the editor preview.
 *
 * The verdict is always given as text. Colour and icons only repeat it.
 */
final class Renderer {

	/**
	 * Element IDs already printed on this page, to keep IDs unique.
	 *
	 * @var array<string, true>
	 */
	private static $used_ids = array();

	/**
	 * Renders boxes for the given claims.
	 *
	 * @param WP_Post|null               $post    Post the claims belong to.
	 * @param list<array<string, mixed>> $claims  Claims.
	 * @param array<string, mixed>       $options Display options. Missing or empty values use the site settings.
	 */
	public static function render( ?WP_Post $post, array $claims, array $options = array() ): string {
		if ( array() === $claims ) {
			return '';
		}

		$options = self::options( $options );

		if ( $options['load_css'] && ! is_feed() ) {
			Assets::enqueue_style();
		}

		$html = '';

		foreach ( $claims as $claim ) {
			$html .= is_feed() ? self::render_plain( $claim ) : self::render_claim( $post, $claim, $options );
		}

		return $html;
	}

	/**
	 * Merges display options over the site defaults and sanitises them.
	 *
	 * @param array<string, mixed> $options Display options. Empty strings and nulls use the site settings.
	 * @return array{style: string, layout: string, scheme: string, heading: string, heading_level: string, parts: list<string>, open: bool, load_css: bool}
	 */
	public static function options( array $options ): array {
		$defaults = Settings::get()['display'];
		$options  = array_filter(
			$options,
			static function ( $value ): bool {
				return null !== $value && '' !== $value;
			}
		);

		return array(
			'style'         => Sanitize::choice( $options['style'] ?? null, Settings::STYLES, $defaults['style'] ),
			'layout'        => Sanitize::choice( $options['layout'] ?? null, Settings::LAYOUTS, $defaults['layout'] ),
			'scheme'        => Sanitize::choice( $options['scheme'] ?? null, Settings::SCHEMES, $defaults['scheme'] ),
			'heading'       => Sanitize::text( $options['heading'] ?? $defaults['heading'] ),
			'heading_level' => Sanitize::choice( $options['heading_level'] ?? null, Settings::HEADING_LEVELS, $defaults['heading_level'] ),
			'parts'         => array_key_exists( 'parts', $options ) ? Sanitize::choices( $options['parts'], Settings::PARTS ) : $defaults['parts'],
			'open'          => array_key_exists( 'open', $options ) ? Sanitize::bool( $options['open'] ) : $defaults['open'],
			'load_css'      => $defaults['load_css'],
		);
	}

	/**
	 * Forgets the element IDs printed so far. Used between separate renders, such as previews.
	 */
	public static function reset_ids(): void {
		self::$used_ids = array();
	}

	/**
	 * Renders the box of one claim.
	 *
	 * @param WP_Post|null         $post    Post.
	 * @param array<string, mixed> $claim   Claim.
	 * @param array<string, mixed> $options Sanitised display options.
	 */
	private static function render_claim( ?WP_Post $post, array $claim, array $options ): string {
		$level   = Scales::find_level( (string) $claim['scale_id'], (string) $claim['level_id'] );
		$scale   = Scales::get( (string) $claim['scale_id'] );
		$style   = $options['style'];
		$compact = 'compact' === $options['layout'];
		$parts   = $compact ? array( 'scale' ) : $options['parts'];

		// The scale style needs an ordered scale and a level on it.
		if ( 'scale' === $style && ( null === $level || ! $scale['ordered'] ) ) {
			$style = 'card';
		}

		$verdict    = self::verdict( $claim, $level );
		$box_id     = self::unique_id( (string) $claim['anchor'] );
		$heading_id = self::unique_id( $claim['anchor'] . '-heading' );
		$classes    = array(
			'verdictly-box',
			'verdictly-box--' . $style,
			'verdictly-box--' . $options['layout'],
			'verdictly-scheme-' . $options['scheme'],
			null === $level ? 'verdictly-box--unrated' : '',
		);
		$colors     = null !== $level ? sprintf( '--verdictly-verdict:%s;--verdictly-verdict-dark:%s;', $level['color'], $level['color_dark'] ) : '';
		$heading    = '' !== $options['heading'] ? $options['heading'] : __( 'Fact check', 'verdictly' );
		$label_attr = 'none' === $options['heading_level'] || '' === $heading_id
			/* translators: %s: verdict, such as "False". */
			? sprintf( ' aria-label="%s"', esc_attr( sprintf( __( 'Fact check: %s', 'verdictly' ), $verdict['label'] ) ) )
			: sprintf( ' aria-labelledby="%s"', esc_attr( $heading_id ) );

		$html  = sprintf(
			'<aside%s class="%s"%s%s>',
			'' !== $box_id ? ' id="' . esc_attr( $box_id ) . '"' : '',
			esc_attr( implode( ' ', array_filter( $classes ) ) ),
			'' !== $colors ? ' style="' . esc_attr( $colors ) . '"' : '',
			$label_attr
		);
		$html .= self::heading( $heading, $options['heading_level'], $heading_id );

		switch ( $style ) {
			case 'scale':
				$html .= self::scale_body( $claim, $verdict, $scale, $parts );
				break;
			case 'stamp':
				$html .= self::stamp_body( $claim, $verdict, $parts, $compact, $options['open'] );
				break;
			default:
				$html .= self::card_body( $claim, $verdict, $parts );
		}

		$html .= self::media( $claim, $parts );
		$html .= self::footer( $post, $claim, $parts );
		$html .= '</aside>';

		return $html;
	}

	/**
	 * Renders a claim as plain text, for feeds and other places without CSS.
	 *
	 * @param array<string, mixed> $claim Claim.
	 */
	private static function render_plain( array $claim ): string {
		$level   = Scales::find_level( (string) $claim['scale_id'], (string) $claim['level_id'] );
		$verdict = self::verdict( $claim, $level );

		return sprintf(
			'<p><strong>%1$s</strong><br>%2$s &#8220;%3$s&#8221;<br>%4$s %5$s%6$s</p>',
			esc_html__( 'Fact check', 'verdictly' ),
			esc_html__( 'Claim:', 'verdictly' ),
			esc_html( (string) $claim['claim'] ),
			esc_html__( 'Our verdict:', 'verdictly' ),
			esc_html( $verdict['label'] ),
			'' !== $claim['explanation'] ? '. ' . esc_html( (string) $claim['explanation'] ) : ''
		);
	}

	/**
	 * Renders the Claim card body: the claim on one side, the verdict on the other.
	 *
	 * @param array<string, mixed>               $claim   Claim.
	 * @param array{label: string, icon: string} $verdict Verdict text and icon.
	 * @param string[]                           $parts   Parts to show.
	 */
	private static function card_body( array $claim, array $verdict, array $parts ): string {
		return '<div class="verdictly-box__body">'
			. '<div class="verdictly-box__claim">' . self::claim( $claim, $parts ) . '</div>'
			. '<div class="verdictly-box__verdict">'
			. '<p class="verdictly-box__label">' . esc_html__( 'Our verdict', 'verdictly' ) . '</p>'
			. self::rating( $verdict )
			. self::explanation( $claim, $parts )
			. '</div></div>';
	}

	/**
	 * Renders the Scale body: the claim, every step of the scale, then the verdict.
	 *
	 * @param array<string, mixed>               $claim   Claim.
	 * @param array{label: string, icon: string} $verdict Verdict text and icon.
	 * @param array<string, mixed>               $scale   Scale.
	 * @param string[]                           $parts   Parts to show.
	 */
	private static function scale_body( array $claim, array $verdict, array $scale, array $parts ): string {
		$html = '<div class="verdictly-box__body"><div class="verdictly-box__claim">' . self::claim( $claim, $parts ) . '</div>';

		if ( in_array( 'scale', $parts, true ) ) {
			$steps = array_values(
				array_filter(
					$scale['levels'],
					static function ( array $level ): bool {
						return $level['rated'];
					}
				)
			);

			$html .= sprintf(
				'<ol class="verdictly-box__scale" style="%s" aria-label="%s">',
				esc_attr( '--verdictly-steps:' . count( $steps ) ),
				/* translators: %s: name of the rating scale. */
				esc_attr( sprintf( __( 'Rating scale: %s', 'verdictly' ), $scale['name'] ) )
			);

			foreach ( $steps as $step ) {
				$current = $step['id'] === $claim['level_id'];
				$html   .= sprintf(
					'<li class="verdictly-box__step"%s>%s</li>',
					$current ? ' aria-current="true"' : '',
					esc_html( $step['label'] )
				);
			}

			$html .= '</ol>';
		}

		return $html . '<div class="verdictly-box__verdict">'
			. '<p class="verdictly-box__label">' . esc_html__( 'Our verdict', 'verdictly' ) . '</p>'
			. self::rating( $verdict )
			. self::explanation( $claim, $parts )
			. '</div></div>';
	}

	/**
	 * Renders the Stamp body: a verdict stamp beside the claim, with the explanation behind a disclosure.
	 *
	 * @param array<string, mixed>               $claim   Claim.
	 * @param array{label: string, icon: string} $verdict Verdict text and icon.
	 * @param string[]                           $parts   Parts to show.
	 * @param bool                               $compact Whether the layout is compact.
	 * @param bool                               $open    Whether the explanation starts open.
	 */
	private static function stamp_body( array $claim, array $verdict, array $parts, bool $compact, bool $open ): string {
		$html  = '<div class="verdictly-box__body">';
		$html .= '<div class="verdictly-box__stamp">'
			. '<p class="verdictly-box__label">' . esc_html__( 'Our verdict', 'verdictly' ) . '</p>'
			. self::rating( $verdict )
			. '</div>';
		$html .= '<div class="verdictly-box__claim">' . self::claim( $claim, $parts );

		if ( ! $compact && in_array( 'explanation', $parts, true ) && '' !== $claim['explanation'] ) {
			$html .= sprintf(
				'<details class="verdictly-box__details"%s><summary>%s</summary>%s</details>',
				$open ? ' open' : '',
				esc_html__( 'Why we gave this verdict', 'verdictly' ),
				self::explanation( $claim, $parts )
			);
		}

		return $html . '</div></div>';
	}

	/**
	 * Renders the claim text and, when shown, its source.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @param string[]             $parts Parts to show.
	 */
	private static function claim( array $claim, array $parts ): string {
		$html  = '<p class="verdictly-box__label">' . esc_html__( 'Claim', 'verdictly' ) . '</p>';
		$html .= '<blockquote class="verdictly-box__claim-text"><p>' . nl2br( esc_html( (string) $claim['claim'] ) ) . '</p></blockquote>';

		if ( ! in_array( 'source', $parts, true ) ) {
			return $html;
		}

		$source = array();

		if ( '' !== $claim['claimant_name'] ) {
			$source[] = esc_html( '' !== $claim['claimant_job_title'] ? $claim['claimant_name'] . ', ' . $claim['claimant_job_title'] : (string) $claim['claimant_name'] );
		}

		if ( '' !== $claim['location'] ) {
			$source[] = esc_html( (string) $claim['location'] );
		}

		if ( '' !== $claim['claim_date'] ) {
			$source[] = self::time( (string) $claim['claim_date'] );
		}

		$link = '' !== $claim['first_appearance'] ? (string) $claim['first_appearance'] : (string) ( $claim['appearances'][0] ?? '' );

		if ( '' !== $link ) {
			$source[] = sprintf( '<a href="%s" rel="nofollow noopener">%s</a>', esc_url( $link ), esc_html__( 'Where it appeared', 'verdictly' ) );
		}

		if ( array() === $source ) {
			return $html;
		}

		return $html . '<p class="verdictly-box__source">' . implode( '<span class="verdictly-box__sep" aria-hidden="true"> · </span>', $source ) . '</p>';
	}

	/**
	 * Renders the verdict label with its icon.
	 *
	 * @param array{label: string, icon: string} $verdict Verdict text and icon.
	 */
	private static function rating( array $verdict ): string {
		return '<p class="verdictly-box__rating">' . wp_kses( Icons::svg( $verdict['icon'] ), Icons::allowed_html() ) . '<span>' . esc_html( $verdict['label'] ) . '</span></p>';
	}

	/**
	 * Renders the explanation, when shown.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @param string[]             $parts Parts to show.
	 */
	private static function explanation( array $claim, array $parts ): string {
		if ( ! in_array( 'explanation', $parts, true ) || '' === $claim['explanation'] ) {
			return '';
		}

		return '<p class="verdictly-box__explanation">' . nl2br( esc_html( (string) $claim['explanation'] ) ) . '</p>';
	}

	/**
	 * Renders the media the claim is about, when shown.
	 *
	 * @param array<string, mixed> $claim Claim.
	 * @param string[]             $parts Parts to show.
	 */
	private static function media( array $claim, array $parts ): string {
		if ( empty( $claim['media_enabled'] ) || ! in_array( 'media', $parts, true ) ) {
			return '';
		}

		$items         = array();
		$attachment_id = (int) $claim['media_attachment_id'];

		if ( $attachment_id && wp_attachment_is_image( $attachment_id ) ) {
			$items[] = wp_get_attachment_image( $attachment_id, 'medium', false, array( 'class' => 'verdictly-box__media-image' ) );
		}

		$category = self::media_category_label( (string) $claim['media_category'] );

		if ( '' !== $category ) {
			$items[] = '<p class="verdictly-box__media-category"><span class="verdictly-box__label">' . esc_html__( 'Media', 'verdictly' ) . '</span> ' . esc_html( $category ) . '</p>';
		}

		if ( '' !== $claim['media_url'] ) {
			$items[] = sprintf( '<p><a href="%s" rel="nofollow noopener">%s</a></p>', esc_url( (string) $claim['media_url'] ), esc_html__( 'Where the media appeared', 'verdictly' ) );
		}

		return array() === $items ? '' : '<div class="verdictly-box__media">' . implode( '', $items ) . '</div>';
	}

	/**
	 * Renders the footer: reviewer, date and policy links, when shown.
	 *
	 * @param WP_Post|null         $post  Post.
	 * @param array<string, mixed> $claim Claim.
	 * @param string[]             $parts Parts to show.
	 */
	private static function footer( ?WP_Post $post, array $claim, array $parts ): string {
		$items        = array();
		$organisation = Settings::get()['organisation'];

		if ( in_array( 'reviewer', $parts, true ) ) {
			$reviewer = self::reviewer_name( $post, $claim, $organisation );

			if ( '' !== $reviewer ) {
				/* translators: %s: name of the person or organisation that reviewed the claim. */
				$items[] = esc_html( sprintf( __( 'Reviewed by %s', 'verdictly' ), $reviewer ) );
			}
		}

		if ( in_array( 'date', $parts, true ) ) {
			$date = '' !== $claim['review_date'] ? (string) $claim['review_date'] : ( null !== $post ? (string) get_the_date( 'Y-m-d', $post ) : '' );

			if ( '' !== $date ) {
				$items[] = self::time( $date );
			}
		}

		if ( in_array( 'methodology', $parts, true ) ) {
			$links = array(
				'methodology_page_id' => __( 'How we rate claims', 'verdictly' ),
				'corrections_page_id' => __( 'Corrections policy', 'verdictly' ),
			);

			foreach ( $links as $key => $text ) {
				$page_id = (int) $organisation[ $key ];

				if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
					$items[] = sprintf( '<a href="%s">%s</a>', esc_url( (string) get_permalink( $page_id ) ), esc_html( $text ) );
				}
			}
		}

		if ( array() === $items ) {
			return '';
		}

		return '<footer class="verdictly-box__footer"><ul><li>' . implode( '</li><li>', $items ) . '</li></ul></footer>';
	}

	/**
	 * Returns the verdict text and icon. Claims without a level, such as those
	 * from Full Fact, show their free-text verdict with a neutral icon.
	 *
	 * @param array<string, mixed>      $claim Claim.
	 * @param array<string, mixed>|null $level Level, when the claim has one.
	 * @return array{label: string, icon: string}
	 */
	private static function verdict( array $claim, ?array $level ): array {
		if ( null !== $level ) {
			return array(
				'label' => (string) $level['label'],
				'icon'  => (string) $level['icon'],
			);
		}

		return array(
			'label' => '' !== $claim['alternate_name'] ? (string) $claim['alternate_name'] : __( 'Not rated yet', 'verdictly' ),
			'icon'  => 'info',
		);
	}

	/**
	 * Returns the name shown as the reviewer.
	 *
	 * @param WP_Post|null         $post         Post.
	 * @param array<string, mixed> $claim        Claim.
	 * @param array<string, mixed> $organisation Organisation settings.
	 */
	private static function reviewer_name( ?WP_Post $post, array $claim, array $organisation ): string {
		$mode = 'default' === $claim['reviewer'] ? $organisation['reviewer'] : $claim['reviewer'];

		if ( 'author' === $mode && null !== $post ) {
			$name = (string) get_the_author_meta( 'display_name', (int) $post->post_author );

			if ( '' !== $name ) {
				return $name;
			}
		}

		if ( 'custom' === $mode ) {
			$name = 'default' === $claim['reviewer'] ? (string) $organisation['reviewer_name'] : (string) $claim['reviewer_name'];

			if ( '' !== $name ) {
				return $name;
			}
		}

		return (string) $organisation['name'];
	}

	/**
	 * Returns the heading markup, or nothing when the heading level is `none`.
	 *
	 * @param string $text  Heading text.
	 * @param string $level `h2`, `h3`, `h4` or `none`.
	 * @param string $id    Element ID, or an empty string.
	 */
	private static function heading( string $text, string $level, string $id ): string {
		if ( 'none' === $level ) {
			return '';
		}

		return sprintf(
			'<%1$s class="verdictly-box__heading"%2$s>%3$s %4$s</%1$s>',
			tag_escape( $level ),
			'' !== $id ? ' id="' . esc_attr( $id ) . '"' : '',
			wp_kses( Icons::svg( 'check' ), Icons::allowed_html() ),
			esc_html( $text )
		);
	}

	/**
	 * Returns a `<time>` element for a `YYYY-MM-DD` date, in the site's date format.
	 *
	 * @param string $date Date.
	 */
	private static function time( string $date ): string {
		$timestamp = strtotime( $date . ' 12:00:00' );

		if ( false === $timestamp ) {
			return esc_html( $date );
		}

		return sprintf( '<time datetime="%s">%s</time>', esc_attr( $date ), esc_html( date_i18n( (string) get_option( 'date_format' ), $timestamp ) ) );
	}

	/**
	 * Returns the reader-facing name of a media manipulation category.
	 *
	 * @param string $category schema.org category.
	 */
	public static function media_category_label( string $category ): string {
		$labels = array(
			'OriginalMediaContent'    => __( 'Original, not altered', 'verdictly' ),
			'DecontextualizedContent' => __( 'Shown out of context', 'verdictly' ),
			'EditedOrCroppedContent'  => __( 'Edited or cropped', 'verdictly' ),
			'TransformedContent'      => __( 'Transformed or fabricated', 'verdictly' ),
			'StagedContent'           => __( 'Staged', 'verdictly' ),
			'SatireOrParodyContent'   => __( 'Satire or parody', 'verdictly' ),
		);

		return in_array( $category, ClaimFields::MEDIA_CATEGORIES, true ) ? $labels[ $category ] : '';
	}

	/**
	 * Returns the ID when it has not been printed yet, or an empty string.
	 *
	 * @param string $id Element ID.
	 */
	private static function unique_id( string $id ): string {
		if ( '' === $id || isset( self::$used_ids[ $id ] ) ) {
			return '';
		}

		self::$used_ids[ $id ] = true;

		return $id;
	}
}
