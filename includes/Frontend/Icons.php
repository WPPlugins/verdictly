<?php
/**
 * Verdict icons.
 *
 * @package Verdictly
 */

namespace Verdictly\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Inline SVG icons for verdict levels. Icons are decorative: the verdict is
 * always given as text next to them.
 */
final class Icons {

	/**
	 * SVG path data by icon name, drawn on a 24 by 24 grid.
	 */
	private const PATHS = array(
		'check'       => '<path d="M5 12.5l4.2 4.2L19 7"/>',
		'check-minus' => '<path d="M5 12.5l4.2 4.2L19 7"/><path d="M14 18h5"/>',
		'warning'     => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/>',
		'half'        => '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor" stroke="none"/>',
		'cross'       => '<path d="M6 6l12 12M18 6L6 18"/>',
		'question'    => '<circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.5a2.5 2.5 0 1 1 3.4 2.3c-.7.3-1 .8-1 1.5v.4M12 16.8h.01"/>',
		'info'        => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5M12 8h.01"/>',
		'flag'        => '<path d="M6 21V4M6 4h11l-2 4 2 4H6"/>',
	);

	/**
	 * Returns the markup of an icon, or of the `info` icon when the name is unknown.
	 *
	 * @param string $name Icon name.
	 */
	public static function svg( string $name ): string {
		$paths = self::PATHS[ $name ] ?? self::PATHS['info'];

		return '<svg class="verdictly-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
	}

	/**
	 * Returns the allowed icon names.
	 *
	 * @return list<string>
	 */
	public static function names(): array {
		return array_keys( self::PATHS );
	}

	/**
	 * Returns the tags and attributes the icons use, for wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		$shape = array(
			'd'            => true,
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
		);

		return array(
			'svg'    => array(
				'class'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => $shape,
			'circle' => $shape,
		);
	}
}
