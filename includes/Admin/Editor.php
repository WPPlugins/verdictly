<?php
/**
 * Block editor and Classic Editor integration.
 *
 * @package Verdictly
 */

namespace Verdictly\Admin;

use Verdictly\Claims\Claims;
use Verdictly\Settings\Settings;
use WP_Post;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the claim editor in both editors and saves the Classic metabox.
 */
final class Editor {

	/**
	 * Nonce action and field name of the Classic metabox.
	 */
	private const NONCE = 'verdictly_save_claims';

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_editor' ) );
		add_action( 'save_post', array( $this, 'save_classic' ), 10, 2 );
	}

	/**
	 * Loads the Verdictly sidebar in the block editor.
	 */
	public function enqueue_block_editor(): void {
		$post = self::current_post();

		if ( null === $post ) {
			return;
		}

		wp_enqueue_media();
		ScriptData::enqueue( 'editor', $post );
	}

	/**
	 * Adds the metabox. It shows only in the Classic Editor.
	 */
	public function add_meta_box(): void {
		foreach ( Settings::enabled_post_types() as $post_type ) {
			add_meta_box(
				'verdictly-claims',
				__( 'Verdictly', 'verdictly' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'normal',
				'high',
				array( '__back_compat_meta_box' => true )
			);
		}
	}

	/**
	 * Renders the metabox: the claim manager's mount point, the claims field and the post options.
	 *
	 * @param WP_Post $post Post.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$options = Claims::post_options( $post->ID );
		$choices = array(
			'default'               => __( 'Use site setting', 'verdictly' ),
			'hide'                  => __( 'Don’t insert automatically', 'verdictly' ),
			'before'                => __( 'Above the content', 'verdictly' ),
			'after'                 => __( 'Below the content', 'verdictly' ),
			'after_first_paragraph' => __( 'After the first paragraph', 'verdictly' ),
		);

		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div id="verdictly-classic-root" class="verdictly-classic"></div>
		<input type="hidden" id="verdictly-claims-field" name="verdictly_claims" value="<?php echo esc_attr( (string) wp_json_encode( Claims::own( $post->ID ) ) ); ?>">
		<noscript><p><?php esc_html_e( 'The claim editor needs JavaScript.', 'verdictly' ); ?></p></noscript>
		<div class="verdictly-classic__options">
			<p>
				<label for="verdictly-show-box"><?php esc_html_e( 'Show the box automatically', 'verdictly' ); ?></label><br>
				<select id="verdictly-show-box" name="verdictly_post_options[show_box]">
					<?php foreach ( $choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $options['show_box'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<input type="hidden" name="verdictly_post_options[schema]" value="0">
				<input type="checkbox" id="verdictly-schema" name="verdictly_post_options[schema]" value="1" <?php checked( $options['schema'] ); ?>>
				<label for="verdictly-schema"><?php esc_html_e( 'Output ClaimReview structured data for this post', 'verdictly' ); ?></label>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %s: the shortcode. */
					esc_html__( 'To place a box yourself, add %s to the content.', 'verdictly' ),
					'<code>[verdictly]</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Loads the claim manager on Classic Editor screens.
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public function enqueue_classic_editor( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		$post   = self::current_post();

		if ( ! $screen instanceof WP_Screen || $screen->is_block_editor() || null === $post ) {
			return;
		}

		wp_enqueue_media();
		ScriptData::enqueue( 'classic', $post );
	}

	/**
	 * Saves the claims and options sent by the Classic metabox.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_classic( $post_id, $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Other posts saved during the same request must not receive this form's claims.
		if ( ! isset( $_POST['post_ID'] ) || absint( $_POST['post_ID'] ) !== (int) $post_id ) {
			return;
		}

		if ( ! in_array( $post->post_type, Settings::enabled_post_types(), true ) ) {
			return;
		}

		// The JSON is sanitised field by field by Claims::save().
		$raw_claims = isset( $_POST['verdictly_claims'] ) ? wp_unslash( $_POST['verdictly_claims'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$claims     = is_string( $raw_claims ) ? json_decode( $raw_claims, true ) : null;

		if ( is_array( $claims ) ) {
			Claims::save( (int) $post_id, $claims );
		}

		if ( isset( $_POST['verdictly_post_options'] ) && is_array( $_POST['verdictly_post_options'] ) ) {
			$options = Claims::sanitize_post_options( map_deep( wp_unslash( $_POST['verdictly_post_options'] ), 'sanitize_text_field' ) );

			update_post_meta( (int) $post_id, Claims::OPTIONS_META_KEY, $options );
		}
	}

	/**
	 * Returns the post being edited, when its type can have fact checks.
	 */
	private static function current_post(): ?WP_Post {
		$post = get_post();

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, Settings::enabled_post_types(), true ) ) {
			return null;
		}

		return $post;
	}
}
