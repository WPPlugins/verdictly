<?php
/**
 * CSV reading and writing.
 *
 * @package Verdictly
 */

namespace Verdictly\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Converts between CSV text and rows, guarding against formula injection.
 *
 * Spreadsheet programs run cells that start with `=`, `+`, `-` or `@` as
 * formulas, so those cells are written with a leading apostrophe, which is
 * removed again on import.
 */
final class Csv {

	/**
	 * Characters that make a spreadsheet treat a cell as a formula.
	 */
	private const FORMULA_START = array( '=', '+', '-', '@', "\t", "\r" );

	/**
	 * Builds CSV text from a header row and data rows.
	 *
	 * @param string[]                   $header Column names.
	 * @param list<array<string, mixed>> $rows   Rows keyed by column name.
	 */
	public static function write( array $header, array $rows ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream, not a file.

		if ( false === $handle ) {
			return '';
		}

		fputcsv( $handle, $header, ',', '"', '' );

		foreach ( $rows as $row ) {
			$cells = array();

			foreach ( $header as $column ) {
				$cells[] = self::escape_cell( $row[ $column ] ?? '' );
			}

			fputcsv( $handle, $cells, ',', '"', '' );
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.

		return $csv;
	}

	/**
	 * Parses CSV text into rows keyed by the header row.
	 *
	 * @param string $csv CSV text.
	 * @return list<array<string, string>>
	 */
	public static function read( string $csv ): array {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream, not a file.

		if ( false === $handle ) {
			return array();
		}

		fwrite( $handle, self::strip_bom( $csv ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		rewind( $handle );

		$header = fgetcsv( $handle, 0, ',', '"', '' );
		$rows   = array();

		if ( is_array( $header ) ) {
			$header = array_map(
				static function ( $column ): string {
					return trim( (string) $column );
				},
				$header
			);

			while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				if ( array( null ) === $cells ) {
					continue;
				}

				$row = array();

				foreach ( $header as $index => $column ) {
					$row[ $column ] = self::unescape_cell( (string) ( $cells[ $index ] ?? '' ) );
				}

				$rows[] = $row;
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.

		return $rows;
	}

	/**
	 * Converts a value to a cell, prefixing an apostrophe when it would start a formula.
	 *
	 * @param mixed $value Value.
	 */
	private static function escape_cell( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		$value = is_scalar( $value ) ? (string) $value : '';

		return '' !== $value && in_array( $value[0], self::FORMULA_START, true ) ? "'" . $value : $value;
	}

	/**
	 * Removes the apostrophe added by escape_cell().
	 *
	 * @param string $value Cell.
	 */
	private static function unescape_cell( string $value ): string {
		return strlen( $value ) > 1 && "'" === $value[0] && in_array( $value[1], self::FORMULA_START, true ) ? substr( $value, 1 ) : $value;
	}

	/**
	 * Removes a UTF-8 byte order mark, which spreadsheet programs often add.
	 *
	 * @param string $text Text.
	 */
	private static function strip_bom( string $text ): string {
		return 0 === strpos( $text, "\xEF\xBB\xBF" ) ? substr( $text, 3 ) : $text;
	}
}
