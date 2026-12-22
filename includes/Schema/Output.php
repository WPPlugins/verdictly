<?php
/**
 * Prints the structured data on single posts.
 *
 * @package Verdictly
 */

namespace Verdictly\Schema;

use Verdictly\Claims\Claims;
use Verdictly\Compat\FullFact;
use Verdictly\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the ClaimReview and MediaReview nodes to the page.
 *
 * - When Yoast SEO prints its schema graph, the nodes join that graph.
 * - When Rank Math or All in One SEO already print a ClaimReview for the page,
 *   the plugin prints nothing, to avoid two conflicting reviews. The verdict
 *   box is still shown.
 * - Otherwise the nodes are printed in their own script tag.
 * - On posts it handles, Full Fact's own output is removed so the review is
 *   not printed twice.
 */
final class Output {

	/**
	 * Whether an SEO plugin's graph already included the nodes.
	 *
	 * @var bool
	 */
	private $merged = false;

	/**
	 * Whether another plugin already prints a ClaimReview for the page.
	 *
	 * @var bool
	 */
	private $conflict = false;

	/**
	 * Nodes for the current request, once worked out.
	 *
	 * @var list<array<string, mixed>>|null
	 */
	private $nodes = null;

	/**
	 * Registers the hooks.
	 */
	public function register(): void {
		add_action( 'wp', array( $this, 'remove_full_fact_output' ) );
		add_filter( 'wpseo_schema_graph', array( $this, 'add_to_yoast_graph' ), 20 );
		add_filter( 'rank_math/json_ld', array( $this, 'detect_conflict' ), 999 );
		add_filter( 'aioseo_schema_output', array( $this, 'detect_conflict' ), 999 );
		add_action( 'wp_head', array( $this, 'print_json_ld' ), 99 );
	}

	/**
	 * Removes Full Fact's JSON-LD on posts this plugin outputs structured data for.
	 */
	public function remove_full_fact_output(): void {
		if ( FullFact::is_active() && array() !== $this->nodes() ) {
			remove_action( 'wp_head', FullFact::OUTPUT_CALLBACK );
		}
	}

	/**
	 * Adds the nodes to Yoast SEO's schema graph.
	 *
	 * @param mixed $graph Yoast's graph pieces.
	 * @return mixed
	 */
	public function add_to_yoast_graph( $graph ) {
		$nodes = $this->nodes();

		if ( ! is_array( $graph ) || array() === $nodes || $this->conflict ) {
			return $graph;
		}

		$this->merged = true;

		return array_merge( $graph, $nodes );
	}

	/**
	 * Notes when another SEO plugin already prints a ClaimReview.
	 *
	 * @param mixed $data The plugin's structured data.
	 * @return mixed The data, unchanged.
	 */
	public function detect_conflict( $data ) {
		if ( self::contains_claim_review( $data ) ) {
			$this->conflict = true;
		}

		return $data;
	}

	/**
	 * Prints the nodes in their own script tag, unless they were handled already.
	 */
	public function print_json_ld(): void {
		$nodes = $this->nodes();

		if ( array() === $nodes || $this->merged || $this->conflict ) {
			return;
		}

		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $nodes,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);

		if ( false === $json ) {
			return;
		}

		echo "<script type=\"application/ld+json\" class=\"verdictly-schema\">{$json}</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with < > & escaped.
	}

	/**
	 * Returns the nodes for the current page, or none when it is not a fact check.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function nodes(): array {
		if ( null === $this->nodes ) {
			$post        = self::current_post();
			$this->nodes = null !== $post ? JsonLd::nodes_for_post( $post ) : array();
		}

		return $this->nodes;
	}

	/**
	 * Returns the single post being viewed, when it should have structured data.
	 */
	private static function current_post(): ?WP_Post {
		if ( ! is_singular() || ! Settings::get()['schema']['enabled'] ) {
			return null;
		}

		$post = get_queried_object();

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, Settings::enabled_post_types(), true ) ) {
			return null;
		}

		if ( post_password_required( $post ) || ! Claims::post_options( $post->ID )['schema'] ) {
			return null;
		}

		return $post;
	}

	/**
	 * Whether structured data contains a ClaimReview node anywhere.
	 *
	 * @param mixed $data Structured data.
	 */
	private static function contains_claim_review( $data ): bool {
		if ( ! is_array( $data ) ) {
			return false;
		}

		$type = $data['@type'] ?? null;

		if ( 'ClaimReview' === $type || ( is_array( $type ) && in_array( 'ClaimReview', $type, true ) ) ) {
			return true;
		}

		foreach ( $data as $value ) {
			if ( is_array( $value ) && self::contains_claim_review( $value ) ) {
				return true;
			}
		}

		return false;
	}
}
