<?php
/**
 * Rating scales.
 *
 * @package Verdictly
 */

namespace Verdictly\Rating;

use Verdictly\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitises and saves the rating scale.
 *
 * A site has one scale. It is stored as a list holding that scale, so claims
 * keep a scale ID and a later version could offer more than one.
 *
 * Until an administrator saves the scales, the translated starter scale is
 * used, so its labels follow the site language.
 *
 * Every scale returned by this class has its numeric values worked out: rated
 * levels count down from the number of rated levels (best) to 1 (worst), in
 * the order they are listed. Unrated levels and every level of an unordered
 * scale have a null value.
 *
 * @phpstan-type Level array{
 *     id: string,
 *     label: string,
 *     description: string,
 *     rated: bool,
 *     value: int|null,
 *     color: string,
 *     color_dark: string,
 *     icon: string
 * }
 * @phpstan-type Scale array{
 *     id: string,
 *     name: string,
 *     ordered: bool,
 *     best: int|null,
 *     worst: int|null,
 *     levels: list<Level>
 * }
 */
final class Scales {

	/**
	 * Option name.
	 */
	public const OPTION = 'verdictly_scales';

	/**
	 * Icons a level can use.
	 */
	public const ICONS = array( 'check', 'check-minus', 'warning', 'half', 'cross', 'question', 'info', 'flag' );

	/**
	 * Colour used for a level without a valid colour.
	 */
	private const FALLBACK_COLOR = '#4a566f';

	/**
	 * Dark-scheme colour used for a level without a valid colour.
	 */
	private const FALLBACK_COLOR_DARK = '#aab6cf';

	/**
	 * Returns the scales: a list holding the site's one scale.
	 *
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Scale>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, null );
		$clean = is_array( $saved ) ? self::sanitize_all( $saved ) : array();

		return array() === $clean ? array( self::sanitize_scale( StarterScale::get(), 0 ) ) : $clean;
	}

	/**
	 * Returns a scale by ID, or the site's scale when the ID is unknown.
	 *
	 * @param string $id Scale ID.
	 * @return array<string, mixed>
	 * @phpstan-return Scale
	 */
	public static function get( string $id ): array {
		$scales = self::all();

		foreach ( $scales as $scale ) {
			if ( $scale['id'] === $id ) {
				return $scale;
			}
		}

		return $scales[0];
	}

	/**
	 * Returns a level of a scale, or null when the scale has no such level.
	 *
	 * @param string $scale_id Scale ID.
	 * @param string $level_id Level ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Level|null
	 */
	public static function find_level( string $scale_id, string $level_id ): ?array {
		if ( '' === $level_id ) {
			return null;
		}

		foreach ( self::get( $scale_id )['levels'] as $level ) {
			if ( $level['id'] === $level_id ) {
				return $level;
			}
		}

		return null;
	}

	/**
	 * Sanitises and saves the scales.
	 *
	 * @param array<mixed> $scales Raw scales.
	 * @return list<array<string, mixed>> The saved scales.
	 * @phpstan-return list<Scale>
	 */
	public static function update( array $scales ): array {
		$clean = self::sanitize_all( $scales );

		if ( array() === $clean ) {
			delete_option( self::OPTION );

			return self::all();
		}

		update_option( self::OPTION, $clean );

		return $clean;
	}

	/**
	 * Sanitises a list of scales, keeping the first one with any verdicts.
	 *
	 * @param array<mixed> $scales Raw scales.
	 * @return list<array<string, mixed>>
	 * @phpstan-return list<Scale>
	 */
	public static function sanitize_all( array $scales ): array {
		foreach ( array_values( $scales ) as $index => $scale ) {
			if ( ! is_array( $scale ) ) {
				continue;
			}

			$scale = self::sanitize_scale( $scale, $index );

			if ( array() !== $scale['levels'] ) {
				return array( $scale );
			}
		}

		return array();
	}

	/**
	 * Sanitises one scale and works out its values.
	 *
	 * @param array<mixed> $scale Raw scale.
	 * @param int          $index Position of the scale, used for a missing ID.
	 * @return array<string, mixed>
	 * @phpstan-return Scale
	 */
	public static function sanitize_scale( array $scale, int $index ): array {
		$id      = Sanitize::key( $scale['id'] ?? '' );
		$name    = Sanitize::text( $scale['name'] ?? '' );
		$ordered = Sanitize::bool( $scale['ordered'] ?? true );
		$levels  = array();
		$ids     = array();
		$raw     = isset( $scale['levels'] ) && is_array( $scale['levels'] ) ? array_values( $scale['levels'] ) : array();

		foreach ( $raw as $level_index => $level ) {
			if ( ! is_array( $level ) ) {
				continue;
			}

			$level = self::sanitize_level( $level, $level_index );

			if ( '' === $level['label'] || in_array( $level['id'], $ids, true ) ) {
				continue;
			}

			$ids[]    = $level['id'];
			$levels[] = $level;
		}

		$rated_count = count(
			array_filter(
				$levels,
				static function ( array $level ): bool {
					return $level['rated'];
				}
			)
		);
		$next_value  = $rated_count;

		foreach ( $levels as &$level ) {
			if ( $ordered && $level['rated'] ) {
				$level['value'] = $next_value;
				--$next_value;
			}
		}
		unset( $level );

		$has_values = $ordered && $rated_count > 0;

		return array(
			'id'      => '' !== $id ? $id : 'scale-' . ( $index + 1 ),
			'name'    => '' !== $name ? $name : __( 'Untitled scale', 'verdictly' ),
			'ordered' => $ordered,
			'best'    => $has_values ? $rated_count : null,
			'worst'   => $has_values ? 1 : null,
			'levels'  => $levels,
		);
	}

	/**
	 * Sanitises one level. Its value is worked out by the scale.
	 *
	 * @param array<mixed> $level Raw level.
	 * @param int          $index Position of the level, used for a missing ID.
	 * @return array<string, mixed>
	 * @phpstan-return Level
	 */
	private static function sanitize_level( array $level, int $index ): array {
		$label = Sanitize::text( $level['label'] ?? '' );
		$id    = Sanitize::key( $level['id'] ?? '' );

		if ( '' === $id ) {
			$id = '' !== Sanitize::key( $label ) ? Sanitize::key( $label ) : 'level-' . ( $index + 1 );
		}

		return array(
			'id'          => $id,
			'label'       => $label,
			'description' => Sanitize::text( $level['description'] ?? '' ),
			'rated'       => Sanitize::bool( $level['rated'] ?? true ),
			'value'       => null,
			'color'       => Sanitize::hex_color( $level['color'] ?? '', self::FALLBACK_COLOR ),
			'color_dark'  => Sanitize::hex_color( $level['color_dark'] ?? '', self::FALLBACK_COLOR_DARK ),
			'icon'        => Sanitize::choice( $level['icon'] ?? null, self::ICONS, 'info' ),
		);
	}
}
