<?php
/**
 * Plugin bootstrap.
 *
 * @package Verdictly
 */

namespace Verdictly;

use Verdictly\Admin\Editor;
use Verdictly\Admin\SettingsPage;
use Verdictly\Claims\Claims;
use Verdictly\Frontend\Assets;
use Verdictly\Frontend\Display;
use Verdictly\Rest\Controller;
use Verdictly\Schema\Output;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's features into WordPress.
 */
final class Plugin {

	/**
	 * Registers the plugin's hooks.
	 */
	public function register(): void {
		( new Claims() )->register();
		( new Assets() )->register();
		( new Display() )->register();
		( new Output() )->register();
		( new Controller() )->register();

		if ( is_admin() ) {
			( new Editor() )->register();
			( new SettingsPage() )->register();
		}

		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers the Verdictly block from its built metadata.
	 *
	 * The block is skipped when the assets have not been built, so a fresh
	 * clone does not fatal before `npm run build`.
	 */
	public function register_blocks(): void {
		$block_dir = VERDICTLY_DIR . 'build/blocks/fact-check';

		if ( file_exists( $block_dir . '/block.json' ) ) {
			register_block_type(
				$block_dir,
				array( 'render_callback' => array( Display::class, 'render_block' ) )
			);
		}
	}
}
