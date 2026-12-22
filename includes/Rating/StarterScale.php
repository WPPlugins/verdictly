<?php
/**
 * The rating scale a new site starts with.
 *
 * @package Verdictly
 */

namespace Verdictly\Rating;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the starter rating scale.
 *
 * Publishers can rename, recolour, reorder or delete every level, and add
 * their own scales. Levels are ordered best first. Levels that are not rated
 * (such as "Unverified") sit outside the order, so they output no
 * `ratingValue` in ClaimReview.
 */
final class StarterScale {

	/**
	 * Identifier of the starter scale.
	 */
	public const ID = 'standard';

	/**
	 * Returns the starter scale with translated labels, before values are worked out.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		return array(
			'id'      => self::ID,
			'name'    => __( 'Standard', 'verdictly' ),
			'ordered' => true,
			'levels'  => array(
				array(
					'id'          => 'true',
					'label'       => __( 'True', 'verdictly' ),
					'description' => __( 'Accurate, with nothing significant missing.', 'verdictly' ),
					'rated'       => true,
					'color'       => '#17703a',
					'color_dark'  => '#5cc97e',
					'icon'        => 'check',
				),
				array(
					'id'          => 'mostly-true',
					'label'       => __( 'Mostly true', 'verdictly' ),
					'description' => __( 'Accurate, but needs clarification or more context.', 'verdictly' ),
					'rated'       => true,
					'color'       => '#4b7a12',
					'color_dark'  => '#a8d35c',
					'icon'        => 'check-minus',
				),
				array(
					'id'          => 'misleading',
					'label'       => __( 'Misleading', 'verdictly' ),
					'description' => __( 'Partly accurate, but leaves a false impression.', 'verdictly' ),
					'rated'       => true,
					'color'       => '#a65200',
					'color_dark'  => '#f2a93b',
					'icon'        => 'warning',
				),
				array(
					'id'          => 'partly-false',
					'label'       => __( 'Partly false', 'verdictly' ),
					'description' => __( 'Contains significant errors.', 'verdictly' ),
					'rated'       => true,
					'color'       => '#b8410f',
					'color_dark'  => '#ff8f5c',
					'icon'        => 'half',
				),
				array(
					'id'          => 'false',
					'label'       => __( 'False', 'verdictly' ),
					'description' => __( 'Not accurate.', 'verdictly' ),
					'rated'       => true,
					'color'       => '#b3171d',
					'color_dark'  => '#ff7b7b',
					'icon'        => 'cross',
				),
				array(
					'id'          => 'unverified',
					'label'       => __( 'Unverified', 'verdictly' ),
					'description' => __( 'There is not enough evidence either way.', 'verdictly' ),
					'rated'       => false,
					'color'       => '#4a566f',
					'color_dark'  => '#aab6cf',
					'icon'        => 'question',
				),
			),
		);
	}
}
