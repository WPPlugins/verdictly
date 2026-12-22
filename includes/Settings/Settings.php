<?php
/**
 * Site-wide settings.
 *
 * @package Verdictly
 */

namespace Verdictly\Settings;

use Verdictly\Compat\FullFact;
use Verdictly\Support\Sanitize;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitises and saves the plugin settings, stored in one option.
 *
 * @phpstan-type SettingsData array{
 *     organisation: array{
 *         name: string,
 *         url: string,
 *         logo_id: int,
 *         same_as: list<string>,
 *         methodology_page_id: int,
 *         corrections_page_id: int,
 *         reviewer: string,
 *         reviewer_name: string,
 *         post_types: list<string>
 *     },
 *     display: array{
 *         style: string,
 *         layout: string,
 *         scheme: string,
 *         heading: string,
 *         heading_level: string,
 *         parts: list<string>,
 *         open: bool,
 *         auto_insert: string,
 *         auto_insert_post_types: list<string>,
 *         load_css: bool
 *     },
 *     schema: array{ enabled: bool },
 *     advanced: array{ delete_data_on_uninstall: bool }
 * }
 */
final class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'verdictly_settings';

	/**
	 * Verdict box styles.
	 */
	public const STYLES = array( 'card', 'scale', 'stamp' );

	/**
	 * Verdict box layouts.
	 */
	public const LAYOUTS = array( 'expanded', 'compact' );

	/**
	 * Verdict box colour schemes.
	 */
	public const SCHEMES = array( 'theme', 'light', 'dark', 'auto' );

	/**
	 * Heading levels, where `none` means no heading element.
	 */
	public const HEADING_LEVELS = array( 'h2', 'h3', 'h4', 'none' );

	/**
	 * Parts of the verdict box that can be hidden.
	 */
	public const PARTS = array( 'source', 'explanation', 'media', 'reviewer', 'date', 'methodology', 'scale' );

	/**
	 * Where the box is inserted automatically.
	 */
	public const AUTO_INSERT = array( 'off', 'before', 'after', 'after_first_paragraph' );

	/**
	 * Who is shown as the reviewer by default.
	 */
	public const REVIEWERS = array( 'organisation', 'author', 'custom' );

	/**
	 * Returns the default settings.
	 *
	 * The organisation defaults to Full Fact's settings when they exist, and
	 * to the site name and address otherwise.
	 *
	 * @return array<string, mixed>
	 * @phpstan-return SettingsData
	 */
	public static function defaults(): array {
		$full_fact = FullFact::organisation();

		return array(
			'organisation' => array(
				'name'                => null !== $full_fact && '' !== $full_fact['name'] ? $full_fact['name'] : (string) get_bloginfo( 'name' ),
				'url'                 => null !== $full_fact && '' !== $full_fact['url'] ? $full_fact['url'] : home_url( '/' ),
				'logo_id'             => 0,
				'same_as'             => array(),
				'methodology_page_id' => 0,
				'corrections_page_id' => 0,
				'reviewer'            => 'organisation',
				'reviewer_name'       => '',
				'post_types'          => array( 'post' ),
			),
			'display'      => array(
				'style'                  => 'card',
				'layout'                 => 'expanded',
				'scheme'                 => 'theme',
				'heading'                => '',
				'heading_level'          => 'h2',
				'parts'                  => self::PARTS,
				'open'                   => false,
				'auto_insert'            => 'off',
				'auto_insert_post_types' => array( 'post' ),
				'load_css'               => true,
			),
			'schema'       => array(
				'enabled' => true,
			),
			'advanced'     => array(
				'delete_data_on_uninstall' => false,
			),
		);
	}

	/**
	 * Returns the saved settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 * @phpstan-return SettingsData
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );

		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Sanitises and saves the settings.
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed> The saved settings.
	 * @phpstan-return SettingsData
	 */
	public static function update( array $settings ): array {
		$clean = self::sanitize( $settings );

		update_option( self::OPTION, $clean );

		return $clean;
	}

	/**
	 * Sanitises raw settings, filling anything missing or invalid with defaults.
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 * @return array<string, mixed>
	 * @phpstan-return SettingsData
	 */
	public static function sanitize( array $raw ): array {
		$defaults     = self::defaults();
		$organisation = self::section( $raw, 'organisation' );
		$display      = self::section( $raw, 'display' );
		$schema       = self::section( $raw, 'schema' );
		$advanced     = self::section( $raw, 'advanced' );
		$post_types   = self::public_post_types();

		return array(
			'organisation' => array(
				'name'                => array_key_exists( 'name', $organisation ) ? Sanitize::text( $organisation['name'] ) : $defaults['organisation']['name'],
				'url'                 => array_key_exists( 'url', $organisation ) ? Sanitize::url( $organisation['url'] ) : $defaults['organisation']['url'],
				'logo_id'             => absint( $organisation['logo_id'] ?? 0 ),
				'same_as'             => self::urls( $organisation['same_as'] ?? array() ),
				'methodology_page_id' => absint( $organisation['methodology_page_id'] ?? 0 ),
				'corrections_page_id' => absint( $organisation['corrections_page_id'] ?? 0 ),
				'reviewer'            => Sanitize::choice( $organisation['reviewer'] ?? null, self::REVIEWERS, 'organisation' ),
				'reviewer_name'       => Sanitize::text( $organisation['reviewer_name'] ?? '' ),
				'post_types'          => array_key_exists( 'post_types', $organisation ) ? Sanitize::choices( $organisation['post_types'], $post_types ) : $defaults['organisation']['post_types'],
			),
			'display'      => array(
				'style'                  => Sanitize::choice( $display['style'] ?? null, self::STYLES, 'card' ),
				'layout'                 => Sanitize::choice( $display['layout'] ?? null, self::LAYOUTS, 'expanded' ),
				'scheme'                 => Sanitize::choice( $display['scheme'] ?? null, self::SCHEMES, 'theme' ),
				'heading'                => Sanitize::text( $display['heading'] ?? '' ),
				'heading_level'          => Sanitize::choice( $display['heading_level'] ?? null, self::HEADING_LEVELS, 'h2' ),
				'parts'                  => array_key_exists( 'parts', $display ) ? Sanitize::choices( $display['parts'], self::PARTS ) : self::PARTS,
				'open'                   => Sanitize::bool( $display['open'] ?? false ),
				'auto_insert'            => Sanitize::choice( $display['auto_insert'] ?? null, self::AUTO_INSERT, 'off' ),
				'auto_insert_post_types' => array_key_exists( 'auto_insert_post_types', $display ) ? Sanitize::choices( $display['auto_insert_post_types'], $post_types ) : $defaults['display']['auto_insert_post_types'],
				'load_css'               => Sanitize::bool( $display['load_css'] ?? true ),
			),
			'schema'       => array(
				'enabled' => Sanitize::bool( $schema['enabled'] ?? true ),
			),
			'advanced'     => array(
				'delete_data_on_uninstall' => Sanitize::bool( $advanced['delete_data_on_uninstall'] ?? false ),
			),
		);
	}

	/**
	 * Returns the post types that can have fact checks.
	 *
	 * @return list<string>
	 */
	public static function enabled_post_types(): array {
		return self::get()['organisation']['post_types'];
	}

	/**
	 * Returns the names of public post types, excluding attachments.
	 *
	 * @return list<string>
	 */
	public static function public_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );

		unset( $types['attachment'] );

		return array_values( $types );
	}

	/**
	 * Returns one section of the raw settings as an array.
	 *
	 * @param array<string, mixed> $raw  Raw settings.
	 * @param string               $name Section name.
	 * @return array<string, mixed>
	 */
	private static function section( array $raw, string $name ): array {
		return isset( $raw[ $name ] ) && is_array( $raw[ $name ] ) ? $raw[ $name ] : array();
	}

	/**
	 * Returns the valid, unique URLs from a list or newline-separated string.
	 *
	 * @param mixed $value Raw value.
	 * @return list<string>
	 */
	private static function urls( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n]+/', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( array( Sanitize::class, 'url' ), $value ) ) ) );
	}
}
