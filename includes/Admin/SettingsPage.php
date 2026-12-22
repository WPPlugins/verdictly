<?php
/**
 * Settings → Verdictly.
 *
 * @package Verdictly
 */

namespace Verdictly\Admin;

use Verdictly\Frontend\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the settings screen. Its interface is a script that uses the REST routes.
 */
final class SettingsPage {

	/**
	 * Page slug.
	 */
	public const SLUG = 'verdictly';

	/**
	 * The company website.
	 */
	private const COMPANY_URL = 'https://arathergoodidea.com/';

	/**
	 * Support forum on wordpress.org.
	 */
	private const SUPPORT_URL = 'https://wordpress.org/support/plugin/verdictly/';

	/**
	 * Form for a new review on wordpress.org.
	 */
	private const REVIEW_URL = 'https://wordpress.org/support/plugin/verdictly/reviews/#new-post';

	/**
	 * Admin page hook suffix, once added.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VERDICTLY_FILE ), array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ) );
	}

	/**
	 * Adds the page under Settings.
	 */
	public function add_page(): void {
		$hook_suffix = add_options_page(
			__( 'Verdictly', 'verdictly' ),
			__( 'Verdictly', 'verdictly' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);

		$this->hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Renders the page: a header with the plugin's name and links, and the
	 * mount point of the settings script.
	 */
	public function render(): void {
		?>
		<div class="verdictly-admin-header">
			<div class="verdictly-admin-header__inner">
				<svg class="verdictly-admin-header__logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" aria-hidden="true" focusable="false">
					<rect width="256" height="256" rx="48" fill="#16213e"/>
					<path d="M76 40h104a28 28 0 0 1 28 28v66a28 28 0 0 1-28 28h-62l-40 32v-32h-2a28 28 0 0 1-28-28V68a28 28 0 0 1 28-28z" fill="#ffffff"/>
					<path d="M92 101l24 24 50-50" fill="none" stroke="#16213e" stroke-width="20" stroke-linecap="round" stroke-linejoin="round"/>
					<rect x="48" y="212" width="28" height="12" rx="4" fill="#5cc97e"/>
					<rect x="81" y="212" width="28" height="12" rx="4" fill="#a8d35c"/>
					<rect x="114" y="204" width="28" height="20" rx="5" fill="#f2a93b"/>
					<rect x="147" y="212" width="28" height="12" rx="4" fill="#ff8f5c"/>
					<rect x="180" y="212" width="28" height="12" rx="4" fill="#ff7b7b"/>
				</svg>
				<div class="verdictly-admin-header__title">
					<h1><?php esc_html_e( 'Verdictly', 'verdictly' ); ?></h1>
					<p>
						<?php
						printf(
							/* translators: 1: version number, 2: company name linked to its website. */
							esc_html__( 'Version %1$s · by %2$s', 'verdictly' ),
							esc_html( VERDICTLY_VERSION ),
							self::external_link( self::COMPANY_URL, __( 'A Rather Good Idea', 'verdictly' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by external_link().
						);
						?>
					</p>
				</div>
				<nav class="verdictly-admin-header__links" aria-label="<?php esc_attr_e( 'Verdictly help', 'verdictly' ); ?>">
					<?php
					// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by external_link().
					echo self::external_link( self::SUPPORT_URL, __( 'Support', 'verdictly' ) );
					echo self::external_link( self::REVIEW_URL, __( 'Rate the plugin', 'verdictly' ) );
					// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</nav>
			</div>
		</div>
		<div class="wrap verdictly-settings-wrap">
			<hr class="wp-header-end">
			<div id="verdictly-settings-root"></div>
			<noscript><p><?php esc_html_e( 'The settings screen needs JavaScript.', 'verdictly' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * Credits the plugin's makers in the admin footer of the settings screen.
	 *
	 * @param string|mixed $text Footer text.
	 * @return string|mixed
	 */
	public function footer_text( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( '' === $this->hook_suffix || null === $screen || $screen->id !== $this->hook_suffix ) {
			return $text;
		}

		return sprintf(
			/* translators: 1: company name linked to its website, 2: "rate it on WordPress.org" linked to the review form. */
			esc_html__( 'Verdictly is made by %1$s. If it helps your work, please %2$s.', 'verdictly' ),
			self::external_link( self::COMPANY_URL, __( 'A Rather Good Idea', 'verdictly' ) ),
			self::external_link( self::REVIEW_URL, __( 'rate it on WordPress.org', 'verdictly' ) )
		);
	}

	/**
	 * Adds Support and Rate links under the plugin's description on the Plugins screen.
	 *
	 * @param array<string>|mixed $links Row meta links.
	 * @param string|mixed        $file  Plugin file.
	 * @return array<string>|mixed
	 */
	public function row_meta( $links, $file ) {
		if ( plugin_basename( VERDICTLY_FILE ) !== $file || ! is_array( $links ) ) {
			return $links;
		}

		$links[] = self::external_link( self::SUPPORT_URL, __( 'Support', 'verdictly' ) );
		$links[] = self::external_link( self::REVIEW_URL, __( 'Rate the plugin', 'verdictly' ) );

		return $links;
	}

	/**
	 * Returns an escaped link to another website. It opens in a new tab, and
	 * says so to screen reader users.
	 *
	 * @param string $url  Address.
	 * @param string $text Link text, not escaped.
	 * @return string Link markup.
	 */
	private static function external_link( string $url, string $text ): string {
		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( $url ),
			esc_html( $text ),
			/* translators: Accessibility text after a link. */
			esc_html__( '(opens in a new tab)', 'verdictly' )
		);
	}

	/**
	 * Loads the settings script on the page.
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_media();
		Assets::enqueue_style();
		ScriptData::enqueue( 'settings' );
	}

	/**
	 * Adds a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param array<string> $links Action links.
	 * @return array<string>
	 */
	public function action_links( $links ): array {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ),
			esc_html__( 'Settings', 'verdictly' )
		);

		return array_merge( array( $settings ), (array) $links );
	}
}
