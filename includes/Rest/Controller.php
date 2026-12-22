<?php
/**
 * REST API routes.
 *
 * @package Verdictly
 */

namespace Verdictly\Rest;

use Verdictly\Claims\ClaimFields;
use Verdictly\Claims\Claims;
use Verdictly\Compat\FullFact;
use Verdictly\Frontend\Renderer;
use Verdictly\Rating\Scales;
use Verdictly\Schema\JsonLd;
use Verdictly\Settings\Settings;
use Verdictly\Tools\Transfer;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under `verdictly/v1` used by the settings screen and the editors.
 */
final class Controller {

	/**
	 * Route namespace.
	 */
	public const NAMESPACE = 'verdictly/v1';

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'settings' => array( 'type' => 'object' ),
						'scales'   => array( 'type' => 'array' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_preview' ),
				'args'                => array(
					'post_id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'claims'  => array(
						'type'    => 'array',
						'default' => array(),
					),
					'options' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'format' => array(
						'type'    => 'string',
						'enum'    => array( 'json', 'csv' ),
						'default' => 'json',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'format'  => array(
						'type'     => 'string',
						'enum'     => array( 'json', 'csv' ),
						'required' => true,
					),
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
	}

	/**
	 * Whether the user can change the plugin settings.
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the user can preview boxes, and edit the post when one is given.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function can_preview( WP_REST_Request $request ): bool {
		$post_id = (int) $request->get_param( 'post_id' );

		return $post_id > 0 ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
	}

	/**
	 * Returns the settings, the scales and what the plugin detected on the site.
	 */
	public function get_settings(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'settings' => Settings::get(),
				'scales'   => Scales::all(),
				'status'   => self::status(),
			)
		);
	}

	/**
	 * Saves the settings and the scales.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$settings = $request->get_param( 'settings' );
		$scales   = $request->get_param( 'scales' );

		if ( is_array( $settings ) ) {
			Settings::update( $settings );
		}

		if ( is_array( $scales ) ) {
			Scales::update( $scales );
		}

		return $this->get_settings();
	}

	/**
	 * Renders boxes and builds structured data for claims that may not be saved yet.
	 *
	 * Without claims, the post's saved claims are used, including Full Fact
	 * claims, as on the site.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		$post    = $post instanceof WP_Post ? $post : null;
		$claims  = ClaimFields::sanitize_list( $request->get_param( 'claims' ) );
		$options = $request->get_param( 'options' );

		if ( array() === $claims && null !== $post ) {
			$claims = Claims::for_post( $post->ID );
		}

		Renderer::reset_ids();

		return new WP_REST_Response(
			array(
				'html'   => Renderer::render( $post, $claims, is_array( $options ) ? $options : array() ),
				'schema' => null !== $post ? JsonLd::nodes_for_claims( $post, $claims ) : array(),
			)
		);
	}

	/**
	 * Returns an export file's name and contents.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function export( WP_REST_Request $request ): WP_REST_Response {
		$format = 'csv' === $request->get_param( 'format' ) ? 'csv' : 'json';
		$name   = 'verdictly-' . gmdate( 'Y-m-d' ) . '.' . $format;

		return new WP_REST_Response(
			array(
				'filename' => $name,
				'mime'     => 'csv' === $format ? 'text/csv' : 'application/json',
				'content'  => 'csv' === $format
					? Transfer::export_csv()
					: (string) wp_json_encode( Transfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			)
		);
	}

	/**
	 * Imports a file, or reports what importing it would change.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function import( WP_REST_Request $request ): WP_REST_Response {
		$summary = Transfer::import(
			(string) $request->get_param( 'format' ),
			(string) $request->get_param( 'content' ),
			(bool) $request->get_param( 'dry_run' )
		);

		return new WP_REST_Response( $summary, '' === $summary['error'] ? 200 : 400 );
	}

	/**
	 * Returns which related plugins are active and how many posts use Full Fact data.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		$full_fact_posts = new WP_Query(
			array(
				'post_type'      => Settings::enabled_post_types(),
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs only on the settings screen.
				'meta_query'     => array(
					array(
						'key'     => FullFact::META_KEY,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => Claims::META_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return array(
			'yoast'           => defined( 'WPSEO_VERSION' ),
			'rank_math'       => class_exists( 'RankMath' ),
			'aioseo'          => function_exists( 'aioseo' ),
			'full_fact'       => FullFact::is_active(),
			'full_fact_posts' => (int) $full_fact_posts->found_posts,
		);
	}
}
