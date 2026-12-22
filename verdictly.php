<?php
/**
 * Plugin Name:       Verdictly - Fact Check Verdicts for ClaimReview
 * Plugin URI:        https://arathergoodidea.com/plugins/verdictly/
 * Description:       Publish fact checks with ClaimReview structured data and show readers a clear verdict box.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            A Rather Good Idea
 * Author URI:        https://arathergoodidea.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       verdictly
 *
 * @package Verdictly
 */

defined( 'ABSPATH' ) || exit;

define( 'VERDICTLY_VERSION', '1.0.0' );
define( 'VERDICTLY_FILE', __FILE__ );
define( 'VERDICTLY_DIR', plugin_dir_path( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Verdictly\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative_path = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file          = VERDICTLY_DIR . 'includes/' . $relative_path . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

( new Verdictly\Plugin() )->register();
