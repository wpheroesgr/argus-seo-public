<?php
/**
 * Site analysis services for the Argus SEO dashboard.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-argus-panoptes-ai-execution-guard.php';
require_once __DIR__ . '/class-argus-panoptes-content-evidence.php';

/**
 * Analyze the current site's content footprint and SEO signals.
 */
final class Argus_Panoptes_Site_Analyzer {

	/**
	 * Default number of entries to inspect per post type.
	 */
	private const DEFAULT_SAMPLE_LIMIT = 25;

	/**
	 * Maximum issue cards shown on the dashboard.
	 */
	private const DASHBOARD_ISSUE_LIMIT = 12;

	/**
	 * Maximum low-score items shown on the dashboard.
	 */
	private const LOWEST_SCORE_LIMIT = 8;

	/**
	 * SEO integration service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * AI-assisted content analyst.
	 *
	 * @var Argus_Panoptes_AI_Content_Analyst
	 */
	private $ai_content_analyst;

	/**
	 * WooCommerce-aware support service.
	 *
	 * @var Argus_Panoptes_WooCommerce_Support
	 */
	private $woocommerce_support;

	/**
	 * Number of items already sent to AI during the current scan.
	 *
	 * @var int
	 */
	private $ai_analysis_count = 0;

	/**
	 * Request-local execution state.
	 *
	 * @var Argus_Panoptes_AI_Execution_Guard|null Owned scan permit.
	 */
	private $ai_execution_guard;

	/**
	 * Request-local execution state.
	 *
	 * @var array Fixed execution counters; no private response data.
	 */
	private $ai_outcomes = array(
		'succeeded' => 0,
		'cached'    => 0,
		'failed'    => 0,
		'skipped'   => 0,
	);

	/**
	 * Explicit permission, never enabled by page rendering.
	 *
	 * @var bool
	 */
	private $allow_external_ai = false;

	/**
	 * Set analyzer dependencies.
	 *
	 * @param Argus_Panoptes_SEO_Integrations|null $seo_integrations SEO integrations service.
	 */
	public function __construct( $seo_integrations = null ) {
		$this->seo_integrations    = $seo_integrations instanceof Argus_Panoptes_SEO_Integrations ? $seo_integrations : new Argus_Panoptes_SEO_Integrations();
		$this->ai_content_analyst  = new Argus_Panoptes_AI_Content_Analyst();
		$this->woocommerce_support = new Argus_Panoptes_WooCommerce_Support();
	}

	/**
	 * Build the dashboard payload.
	 *
	 * @return array<string, mixed>
	 */
	public function get_dashboard_data() {
		$this->allow_external_ai = false;
		return $this->build_dashboard_data( false );
	}

	/**
	 * Run an explicitly requested scan, restoring permission even after failure.
	 *
	 * @param bool   $allow_ai Whether this run is authorized to use configured AI.
	 * @param string $origin Manual or scheduled scan.
	 * @return array<string, mixed>|WP_Error
	 */
	public function run_scan( $allow_ai = false, $origin = 'manual' ) {
		$this->allow_external_ai = true === $allow_ai && $this->ai_content_analyst->is_enabled();
		if ( $this->allow_external_ai ) {
			$guard = Argus_Panoptes_AI_Execution_Guard::acquire( true, $origin, $this->ai_content_analyst->get_item_limit() );
			if ( is_wp_error( $guard ) ) {
				$this->allow_external_ai = false;
				return $guard;
			}
			$this->ai_execution_guard = $guard;
		}
		try {
			$result = $this->build_dashboard_data( true );
			if ( $this->ai_execution_guard ) {
				$result['ai_execution'] = $this->ai_outcomes + array(
					'attempts' => $this->ai_execution_guard->get_attempts(),
					'outcome'  => $this->ai_execution_guard->get_error(),
				);
			}
			return $result;
		} finally {
			$this->allow_external_ai = false;
			if ( $this->ai_execution_guard ) {
				$this->ai_execution_guard->release();
				$this->ai_execution_guard = null;
			}
		}
	}

	/**
	 * Build a local preview or explicitly persisted scan.
	 *
	 * @param bool $force_snapshot Persist an explicit scan.
	 * @return array<string, mixed>
	 */
	private function build_dashboard_data( $force_snapshot ) {
		$this->ai_analysis_count = 0;
		$this->ai_outcomes       = array(
			'succeeded' => 0,
			'cached'    => 0,
			'failed'    => 0,
			'skipped'   => 0,
		);

		$profile                  = $this->detect_site_profile();
		$post_types               = $this->get_post_types_to_analyze( $profile );
		$issues                   = array();
		$inventory                = array();
		$items                    = array();
		$priority_items           = array();
		$published_total          = 0;
		$scanned_total            = 0;
		$score_total              = 0;
		$estimated_tokens_scanned = 0;
		$estimated_tokens_full    = 0;
		$sample_limit             = $this->get_sample_limit();
		$severity_totals          = array(
			'critical' => 0,
			'warning'  => 0,
			'notice'   => 0,
		);

		foreach ( $post_types as $post_type ) {
			$published_count  = $this->get_published_count( $post_type );
			$post_ids         = $this->get_post_ids_for_scan( $post_type, $sample_limit );
			$type_issues      = array();
			$type_score_total = 0;
			$type_token_total = 0;

			foreach ( $post_ids as $post_id ) {
				$result = $this->inspect_post( (int) $post_id, $post_type, $profile['type'] );

				if ( empty( $result ) ) {
					continue;
				}

				$item = $result['item'];

				foreach ( $result['issues'] as $issue ) {
					++$severity_totals[ $issue['severity'] ];
					$type_issues[] = $issue;
					$issues[]      = $issue;
				}

				$items[]                   = $item;
				$type_score_total         += $item['score'];
				$type_token_total         += $item['estimated_tokens'];
				$score_total              += $item['score'];
				$estimated_tokens_scanned += $item['estimated_tokens'];
			}

			$type_scanned_count  = count( $post_ids );
			$type_average_score  = $type_scanned_count > 0 ? (int) round( $type_score_total / $type_scanned_count ) : 0;
			$type_average_tokens = $type_scanned_count > 0 ? (int) round( $type_token_total / $type_scanned_count ) : 0;
			$type_full_tokens    = $type_average_tokens * $published_count;

			$inventory[] = array(
				'post_type'        => $post_type,
				'label'            => $this->get_post_type_label( $post_type ),
				'focus'            => $this->get_post_type_focus( $post_type, $profile['type'] ),
				'published_count'  => $published_count,
				'scanned_count'    => $type_scanned_count,
				'issue_count'      => count( $type_issues ),
				'average_score'    => $type_average_score,
				'score_label'      => $this->get_score_label( $type_average_score ),
				'score_tone'       => $this->get_score_tone( $type_average_score ),
				'estimated_tokens' => $type_full_tokens,
			);

			$published_total       += $published_count;
			$scanned_total         += $type_scanned_count;
			$estimated_tokens_full += $type_full_tokens;
		}

		usort( $issues, array( $this, 'sort_issues' ) );
		usort( $items, array( $this, 'sort_items' ) );

		$priority_items = array_values(
			array_filter(
				$items,
				array( $this, 'should_include_in_low_score_list' )
			)
		);

		$site_score = $scanned_total > 0 ? (int) round( $score_total / $scanned_total ) : 0;
		$this->inspect_site_settings( $issues, $severity_totals, $site_score );
		$issues = array_values(
			array_filter(
				$issues,
				array( $this, 'should_include_issue_in_outputs' )
			)
		);

		$dashboard_recommendations = $this->build_dashboard_recommendations( $issues );

		$dashboard_data = array(
			'ai_execution'         => $this->ai_execution_guard ? $this->ai_outcomes + array(
				'attempts' => $this->ai_execution_guard->get_attempts(),
				'outcome'  => $this->ai_execution_guard->get_error(),
			) : array(),
			'ai_reviews'           => array_values(
				array_map(
					static function ( $item ) {
						return array(
							'post_id'       => $item['post_id'],
							'content_title' => $item['content_title'],
							'review'        => $item['ai_review'],
						);
					},
					array_filter(
						$items,
						static function ( $item ) {
							return ! empty( $item['ai_review'] ); }
					)
				)
			),
			'profile'              => $profile,
			'summary'              => array(
				'published_total'          => $published_total,
				'scanned_total'            => $scanned_total,
				'issue_total'              => count( $issues ),
				'critical_total'           => $severity_totals['critical'],
				'warning_total'            => $severity_totals['warning'],
				'notice_total'             => $severity_totals['notice'],
				'sample_limit'             => $sample_limit,
				'site_score'               => $site_score,
				'site_score_label'         => $this->get_score_label( $site_score ),
				'site_score_tone'          => $this->get_score_tone( $site_score ),
				'estimated_tokens_scanned' => $estimated_tokens_scanned,
				'estimated_tokens_full'    => $estimated_tokens_full,
			),
			'inventory'            => $inventory,
			'issues'               => array_slice( $dashboard_recommendations, 0, self::DASHBOARD_ISSUE_LIMIT ),
			'lowest_scoring_items' => array_slice( $priority_items, 0, self::LOWEST_SCORE_LIMIT ),
			'ai_plan'              => $this->build_ai_plan( $profile, $estimated_tokens_scanned, $estimated_tokens_full, $site_score ),
		);

		if ( $force_snapshot ) {
			$this->persist_dashboard_snapshot( $dashboard_data, $items, $issues, true );
		}

		return $dashboard_data;
	}

	/**
	 * Return the detected site profile.
	 *
	 * @return array<string, mixed>
	 */
	public function get_detected_profile() {
		return $this->detect_site_profile();
	}

	/**
	 * Return metadata suggestions for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_meta_recommendations_for_post( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return array();
		}

		$recommendations    = $this->build_generated_meta_recommendations( $post );
		$stored_suggestions = Argus_Panoptes_Data_Store::get_suggestions_for_post( $post_id );

		foreach ( array( 'title', 'description' ) as $field_key ) {
			if ( empty( $stored_suggestions[ $field_key ]['text'] ) ) {
				continue;
			}

			// Length, label and tone must describe the stored text, not the generated one it replaces.
			$recommendations[ $field_key ]             = array_merge( $recommendations[ $field_key ], $this->describe_meta_field_value( $field_key, $stored_suggestions[ $field_key ]['text'] ) );
			$recommendations[ $field_key ]['text']     = $stored_suggestions[ $field_key ]['text'];
			$recommendations[ $field_key ]['source']   = isset( $stored_suggestions[ $field_key ]['source'] ) ? $stored_suggestions[ $field_key ]['source'] : 'panoptes';
			$recommendations[ $field_key ]['status']   = isset( $stored_suggestions[ $field_key ]['status'] ) ? $stored_suggestions[ $field_key ]['status'] : 'pending';
			$recommendations[ $field_key ]['provider'] = isset( $stored_suggestions[ $field_key ]['provider'] ) ? $stored_suggestions[ $field_key ]['provider'] : '';
			$recommendations[ $field_key ]['model']    = isset( $stored_suggestions[ $field_key ]['model'] ) ? $stored_suggestions[ $field_key ]['model'] : '';
		}

		return $recommendations;
	}

	/**
	 * Return metadata recommendations for one taxonomy term.
	 *
	 * @param WP_Term|int $term Product category term object or ID.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_meta_recommendations_for_term( $term ) {
		$term = $term instanceof WP_Term ? $term : get_term( (int) $term );

		if ( ! $term instanceof WP_Term ) {
			return array();
		}

		$title       = $this->build_recommended_term_meta_title( $term );
		$description = $this->build_recommended_term_meta_description( $term );

		return array(
			'title'       => $this->describe_meta_field_value( 'title', $title ) + array(
				'text'   => $title,
				'source' => 'panoptes',
				'status' => 'pending',
			),
			'description' => $this->describe_meta_field_value( 'description', $description ) + array(
				'text'   => $description,
				'source' => 'panoptes',
				'status' => 'pending',
			),
		);
	}

	/**
	 * Build fresh metadata recommendations for one post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<string, array<string, mixed>>
	 */
	private function build_generated_meta_recommendations( $post ) {
		$title       = $this->build_recommended_meta_title( $post );
		$description = $this->build_recommended_meta_description( $post );

		return array(
			'title'       => $this->describe_meta_field_value( 'title', $title ) + array(
				'text'   => $title,
				'source' => 'panoptes',
				'status' => 'pending',
			),
			'description' => $this->describe_meta_field_value( 'description', $description ) + array(
				'text'   => $description,
				'source' => 'panoptes',
				'status' => 'pending',
			),
		);
	}

	/**
	 * Describe one metadata value against Panoptes length heuristics.
	 *
	 * @param string $field Field type.
	 * @param string $value Metadata value.
	 * @return array<string, mixed>
	 */
	public function describe_meta_field_value( $field, $value ) {
		$value  = trim( (string) $value );
		$length = $this->string_length( $value );
		$status = $this->get_meta_field_status( $field, $length );

		return array(
			'length' => $length,
			'label'  => $status['label'],
			'tone'   => $status['tone'],
		);
	}

	/**
	 * Whether a provider's raw field cannot establish rendered output quality.
	 *
	 * @param string $field Metadata field.
	 * @param array  $context Raw provider context.
	 * @return bool
	 */
	public static function is_provider_field_unresolved( $field, $context ) {
		if ( ! empty( $context['is_native'] ) || empty( $context['integration_key'] ) ) {
			return false;
		}
		$value = isset( $context[ $field ] ) ? trim( (string) $context[ $field ] ) : '';
		if ( '' === $value ) {
			return true;
		}
		$patterns = array(
			'aioseo'    => '/#[a-z][a-z0-9_]*\b/i',
			'yoast'     => '/%%[^%]+%%/',
			'seopress'  => '/%%[^%]+%%/',
			'rank_math' => '/%[a-z][a-z0-9_]*(?:\([^%]*\))?%/i',
		);
		$key      = $context['integration_key'];
		return isset( $patterns[ $key ] ) && 1 === preg_match( $patterns[ $key ], $value );
	}

	/**
	 * Describe raw provider metadata without claiming a resolved frontend result.
	 *
	 * @param string $field Metadata field.
	 * @param array  $context Raw provider context.
	 * @return array
	 */
	public function describe_provider_meta_field( $field, $context ) {
		$review = $this->describe_meta_field_value( $field, isset( $context[ $field ] ) ? $context[ $field ] : '' );
		if ( self::is_provider_field_unresolved( $field, $context ) ) {
			$review['label'] = __( 'Provider output not evaluated', 'argus-seo' );
			$review['tone']  = 'untested';
		}
		return $review;
	}

	/**
	 * Detect the site's operating profile.
	 *
	 * @return array<string, mixed>
	 */
	private function detect_site_profile() {
		$product_count = $this->get_published_count( 'product' );
		$profile       = $this->woocommerce_support->detect_site_profile( $product_count );

		if ( ! empty( $profile ) ) {
			return $profile;
		}

		return array(
			'type'        => 'presentation',
			'label'       => __( 'Presentation site', 'argus-seo' ),
			'description' => __( 'No product catalog was detected. Panoptes focuses on pages and articles.', 'argus-seo' ),
			'reason'      => __( 'The current site looks like a standard business, service, or editorial site.', 'argus-seo' ),
			'post_types'  => array( 'page', 'post' ),
		);
	}

	/**
	 * Get the post types that should be scanned.
	 *
	 * @param array<string, mixed> $profile Site profile.
	 * @return string[]
	 */
	private function get_post_types_to_analyze( $profile ) {
		$supported_post_types   = Argus_Panoptes_Settings::get_supported_analysis_post_types();
		$recommended_post_types = $supported_post_types;
		$settings_options       = Argus_Panoptes_Settings::get_options();
		$selected_types         = isset( $settings_options['analysis_post_types'] ) ? (array) $settings_options['analysis_post_types'] : array();

		if ( ! empty( $selected_types ) ) {
			$selected_types = array_map( 'sanitize_key', $selected_types );
			$selected_types = array_values( array_intersect( $supported_post_types, $selected_types ) );

			if ( ! empty( $selected_types ) ) {
				$recommended_post_types = $selected_types;
			}
		}

		$recommended_post_types = Argus_Panoptes_Settings::enforce_required_post_types( $recommended_post_types, $profile );

		/**
		 * Filter the content types included in the dashboard scan.
		 *
		 * @param string[]             $recommended_post_types Post types selected for analysis.
		 * @param array<string, mixed> $profile                Detected site profile data.
		 */
		$recommended_post_types = apply_filters( 'argus_panoptes_analyzed_post_types', $recommended_post_types, $profile );
		$recommended_post_types = apply_filters( 'argus_seo_analyzed_post_types', $recommended_post_types, $profile );

		return Argus_Panoptes_Settings::enforce_required_post_types( $recommended_post_types, $profile );
	}

	/**
	 * Return the configured sample size.
	 *
	 * @return int
	 */
	private function get_sample_limit() {
		$settings_options = Argus_Panoptes_Settings::get_options();
		$sample_limit     = isset( $settings_options['analysis_sample_limit'] ) ? (int) $settings_options['analysis_sample_limit'] : self::DEFAULT_SAMPLE_LIMIT;

		/**
		 * Filter the number of entries scanned per post type.
		 *
		 * @param int $sample_limit Maximum number of entries to inspect.
		 */
		$sample_limit = (int) apply_filters( 'argus_panoptes_analysis_sample_limit', $sample_limit );
		$sample_limit = (int) apply_filters( 'argus_seo_analysis_sample_limit', $sample_limit );

		return min( 100, max( 5, $sample_limit ) );
	}

	/**
	 * Count published posts for a post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return int
	 */
	private function get_published_count( $post_type ) {
		if ( ! post_type_exists( $post_type ) ) {
			return 0;
		}

		$post_counts = wp_count_posts( $post_type );

		if ( ! is_object( $post_counts ) || ! isset( $post_counts->publish ) ) {
			return 0;
		}

		$published_count = (int) $post_counts->publish;

		if ( 'page' === $post_type ) {
			$published_count -= count( $this->woocommerce_support->get_core_store_page_ids() );
		}

		return max( 0, $published_count );
	}

	/**
	 * Fetch the post IDs included in the scan.
	 *
	 * @param string $post_type    Post type slug.
	 * @param int    $sample_limit Number of items to inspect.
	 * @return int[]
	 */
	private function get_post_ids_for_scan( $post_type, $sample_limit ) {
		if ( ! post_type_exists( $post_type ) ) {
			return array();
		}

		$query_limit = 'page' === $post_type ? min( 200, max( $sample_limit * 2, $sample_limit + 8 ) ) : $sample_limit;
		$post_ids    = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $query_limit,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'cache_results'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( 'page' !== $post_type ) {
			return array_map( 'intval', $post_ids );
		}

		$post_ids = array_values(
			array_filter(
				array_map( 'intval', $post_ids ),
				function ( $post_id ) use ( $post_type ) {
					return ! $this->woocommerce_support->is_core_store_page( $post_id, $post_type );
				}
			)
		);

		return array_slice( $post_ids, 0, $sample_limit );
	}

	/**
	 * Inspect one post or product for SEO and content signals.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $post_type    Post type slug.
	 * @param string $profile_type Site profile type.
	 * @return array<string, mixed>
	 */
	private function inspect_post( $post_id, $post_type, $profile_type ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return array();
		}

		$issues           = array();
		$score            = 100;
		$title            = trim( $post->post_title );
		$content_words    = $this->get_word_count( $post->post_content );
		$summary_text     = trim( (string) $post->post_excerpt );
		$summary_length   = $this->string_length( $summary_text );
		$content_label    = $this->get_post_type_label( $post_type );
		$edit_link        = get_edit_post_link( $post_id, '' );
		$display_title    = $title ? $title : __( '(no title)', 'argus-seo' );
		$content_minimum  = $this->get_content_minimum( $post_type, $profile_type );
		$is_woo_core_page = $this->woocommerce_support->is_core_store_page( $post_id, $post_type );
		$estimated_tokens = $is_woo_core_page ? 0 : $this->estimate_tokens_for_post( $post, $post_type );
		$context          = array(
			'post_id'        => $post_id,
			'post_type'      => $post_type,
			'content_label'  => $content_label,
			'content_title'  => $display_title,
			'edit_link'      => $edit_link,
			'is_system_page' => $is_woo_core_page,
		);

		// Excerpts are not SEO descriptions. Product short descriptions have a separate purpose.
		if ( ! $is_woo_core_page && 'product' === $post_type && 0 === $summary_length ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'warning',
				12,
				__( 'Missing short description', 'argus-seo' ),
				__( 'This product has no manual short description or excerpt, so Panoptes has less material for meta description suggestions.', 'argus-seo' )
			);
		}

		$this->inspect_seo_meta( $post, $post_type, $context, $issues, $score );

		if ( ! $is_woo_core_page && $content_words < $content_minimum ) {
			$dynamic_content = $this->has_dynamic_content( $post );
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				0,
				$dynamic_content ? __( 'Rendered content needs review', 'argus-seo' ) : __( 'Limited static text', 'argus-seo' ),
				sprintf(
					/* translators: %d: word count in stored static text. */
					$dynamic_content
						?
						/* translators: %d: word count in stored static text. */
						__( 'Only %d words can be assessed from stored static text. This entry contains shortcodes, dynamic blocks or builder data that the local scan does not render. Review the public page before judging content depth; this notice does not lower the score.', 'argus-seo' )
						:
						/* translators: %d: word count in stored static text. */
						__( 'The stored text contains about %d words. Review whether it answers the visitor’s needs. There is no required SEO word count, and this notice does not lower the score.', 'argus-seo' ),
					$content_words
				)
			);
		}

		if ( ! $is_woo_core_page && ! has_post_thumbnail( $post_id ) ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				'page' === $post_type ? 0 : 6,
				'page' === $post_type ? __( 'Optional page-specific image', 'argus-seo' ) : __( 'Missing featured image', 'argus-seo' ),
				'page' === $post_type
					? __( 'This page has no featured image. A fallback social image may already cover sharing previews. Add a page-specific image only if useful; its absence does not lower the score.', 'argus-seo' )
					: __( 'A featured image helps previews, social sharing, and perceived content quality.', 'argus-seo' )
			);
		}

		if ( 'product' === $post_type ) {
			$this->inspect_product( $post_id, $profile_type, $context, $issues, $score );
		}

		$ai_result = array();

		if ( ! $is_woo_core_page ) {
			$ai_result = $this->apply_ai_review( $post, $profile_type, $context, $issues, $score, $estimated_tokens );
		}

		foreach ( $issues as $issue_index => $issue ) {
			$issues[ $issue_index ]['item_score']       = $score;
			$issues[ $issue_index ]['item_score_label'] = $this->get_score_label( $score );
			$issues[ $issue_index ]['item_score_tone']  = $this->get_score_tone( $score );
		}

		return array(
			'item'   => array(
				'post_id'              => $post_id,
				'post_type'            => $post_type,
				'content_label'        => $content_label,
				'content_title'        => $display_title,
				'score'                => $score,
				'score_label'          => $this->get_score_label( $score ),
				'score_tone'           => $this->get_score_tone( $score ),
				'issue_count'          => count( $issues ),
				'estimated_tokens'     => $estimated_tokens,
				'edit_link'            => $edit_link,
				'is_system_page'       => $is_woo_core_page,
				'ai_review'            => $ai_result,
				'meta_recommendations' => ! empty( $ai_result['suggestions'] ) ? $this->build_ai_meta_recommendations( $ai_result['suggestions'], $ai_result ) : array(),
			),
			'issues' => $issues,
		);
	}

	/**
	 * Return whether an item should appear in lowest-score dashboard rankings.
	 *
	 * @param array<string, mixed> $item Dashboard item payload.
	 * @return bool
	 */
	private function should_include_in_low_score_list( $item ) {
		return empty( $item['is_system_page'] );
	}

	/**
	 * Return whether a finding should appear in user-facing outputs.
	 *
	 * @param array<string, mixed> $issue Finding payload.
	 * @return bool
	 */
	private function should_include_issue_in_outputs( $issue ) {
		return empty( $issue['is_system_page'] );
	}

	/**
	 * Read configured metadata and resolve native title fallbacks without rendering a page.
	 *
	 * @param WP_Post $post Public entry being audited.
	 * @return array<string, mixed>
	 */
	private function get_audit_meta_context( $post ) {
		return Argus_Panoptes_Content_Evidence::resolve_meta( $post, $this->seo_integrations->get_meta_context( $post->ID ) );
	}

	/**
	 * Detect incomplete static coverage without executing shortcodes or dynamic blocks.
	 *
	 * @param WP_Post $post Public entry being audited.
	 * @return bool
	 */
	private function has_dynamic_content( $post ) {
		return Argus_Panoptes_Content_Evidence::extract( $post->post_content )['partial'] || (bool) get_post_meta( $post->ID, '_elementor_data', true );
	}

	/**
	 * Inspect product-specific SEO and merchandising signals.
	 *
	 * @param int                  $post_id      Product post ID.
	 * @param string               $profile_type Site profile type.
	 * @param array<string, mixed> $context      Shared issue context.
	 * @param array<int, mixed>    $issues       Mutable issue list.
	 * @param int                  $score        Mutable score value.
	 */
	private function inspect_product( $post_id, $profile_type, $context, &$issues, &$score ) {
		foreach ( $this->woocommerce_support->get_product_issues( $post_id, $profile_type ) as $product_issue ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				$product_issue['severity'],
				(int) $product_issue['deduction'],
				$product_issue['rule'],
				$product_issue['message']
			);
		}
	}

	/**
	 * Inspect dedicated SEO metadata signals for one post.
	 *
	 * @param WP_Post              $post      Post object.
	 * @param string               $post_type Post type slug.
	 * @param array<string, mixed> $context   Shared issue context.
	 * @param array<int, mixed>    $issues    Mutable issue list.
	 * @param int                  $score     Mutable score value.
	 */
	private function inspect_seo_meta( $post, $post_type, $context, &$issues, &$score ) {
		$meta_context = $this->get_audit_meta_context( $post );
		if ( ! empty( $meta_context['unsupported'] ) ) {
			return;
		}

		$seo_title          = trim( (string) $meta_context['title'] );
		$seo_description    = trim( (string) $meta_context['description'] );
		$title_status       = $this->get_meta_field_status( 'title', $this->string_length( $seo_title ) );
		$description_status = $this->get_meta_field_status( 'description', $this->string_length( $seo_description ) );
		if ( self::is_provider_field_unresolved( 'title', $meta_context ) ) {
			$title_status['key'] = 'unresolved';
		}
		if ( self::is_provider_field_unresolved( 'description', $meta_context ) ) {
			$description_status['key'] = 'unresolved';
		}
		$storage_label   = ! empty( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'the active SEO target', 'argus-seo' );
		$content_subject = 'product' === $post_type ? __( 'This product', 'argus-seo' ) : __( 'This entry', 'argus-seo' );

		if ( 'missing' === $title_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				4,
				__( 'No dedicated SEO title', 'argus-seo' ),
				sprintf(
					/* translators: %s: SEO integration label. */
					__( 'No dedicated SEO title is saved in %s yet. Panoptes can suggest one in the editor panel.', 'argus-seo' ),
					$storage_label
				)
			);
		} elseif ( 'short' === $title_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				4,
				__( 'SEO title is very short', 'argus-seo' ),
				__( 'The resolved SEO title is short. Check whether it describes this entry clearly in search results.', 'argus-seo' )
			);
		} elseif ( 'long' === $title_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'warning',
				6,
				__( 'SEO title may be too long', 'argus-seo' ),
				sprintf(
					/* translators: 1: title length, 2: SEO integration label. */
					__( 'The dedicated SEO title is %1$d characters long in %2$s, so it may truncate in search results.', 'argus-seo' ),
					$this->string_length( $seo_title ),
					$storage_label
				)
			);
		}

		if ( 'missing' === $description_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'warning',
				10,
				__( 'Missing meta description', 'argus-seo' ),
				sprintf(
					/* translators: 1: content subject, 2: SEO integration label. */
					__( '%1$s has no dedicated meta description saved in %2$s yet. Panoptes can suggest one directly in the editor panel.', 'argus-seo' ),
					$content_subject,
					$storage_label
				)
			);
		} elseif ( 'short' === $description_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				4,
				__( 'Meta description is very short', 'argus-seo' ),
				sprintf(
					/* translators: 1: content subject, 2: description length. */
					__( '%1$s has a dedicated meta description, but it is only %2$d characters long.', 'argus-seo' ),
					$content_subject,
					$this->string_length( $seo_description )
				)
			);
		} elseif ( 'long' === $description_status['key'] ) {
			$this->add_issue(
				$issues,
				$score,
				$context,
				'notice',
				5,
				__( 'Meta description may be too long', 'argus-seo' ),
				sprintf(
					/* translators: 1: content subject, 2: description length. */
					__( '%1$s has a dedicated meta description that is %2$d characters long, so it may need trimming.', 'argus-seo' ),
					$content_subject,
					$this->string_length( $seo_description )
				)
			);
		}
	}

	/**
	 * Inspect global WordPress settings that can block SEO visibility site-wide.
	 *
	 * @param array<int, mixed> $issues           Mutable issue list.
	 * @param array<string,int> $severity_totals  Mutable severity counters.
	 * @param int               $site_score       Mutable aggregate site score.
	 */
	private function inspect_site_settings( &$issues, &$severity_totals, &$site_score ) {
		if ( ! $this->is_search_visibility_blocked() ) {
			return;
		}

		$severity   = $this->get_search_visibility_issue_severity();
		$deduction  = 'notice' === $severity ? 8 : 18;
		$site_score = max( 0, (int) $site_score - $deduction );

		if ( ! isset( $severity_totals[ $severity ] ) ) {
			$severity_totals[ $severity ] = 0;
		}

		++$severity_totals[ $severity ];

		// A site-wide block comes first, so the display and storage limits never drop it.
		$site_issue = array(
			'post_id'          => 0,
			'post_type'        => 'site_setting',
			'severity'         => $severity,
			'severity_label'   => $this->get_severity_label( $severity ),
			'deduction'        => $deduction,
			'rule_label'       => __( 'Search engines are discouraged', 'argus-seo' ),
			'message'          => $this->get_search_visibility_issue_message(),
			'content_label'    => __( 'WordPress setting', 'argus-seo' ),
			'content_title'    => __( 'Search Engine Visibility', 'argus-seo' ),
			'edit_link'        => admin_url( 'options-reading.php' ),
			'item_score'       => $site_score,
			'item_score_label' => $this->get_score_label( $site_score ),
			'item_score_tone'  => $this->get_score_tone( $site_score ),
		);
		array_unshift( $issues, $site_issue );
	}

	/**
	 * Return whether WordPress is discouraging search engines globally.
	 *
	 * @return bool
	 */
	private function is_search_visibility_blocked() {
		return (int) get_option( 'blog_public', 1 ) <= 0;
	}

	/**
	 * Return the severity for the search visibility issue.
	 *
	 * @return string
	 */
	private function get_search_visibility_issue_severity() {
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';

		if ( in_array( $environment, array( 'local', 'development', 'staging' ), true ) ) {
			return 'notice';
		}

		return 'warning';
	}

	/**
	 * Return human guidance for the search visibility setting.
	 *
	 * @return string
	 */
	private function get_search_visibility_issue_message() {
		return __(
			'WordPress is currently set to discourage search engines from indexing this site under Settings > Reading. If you want this site to appear in search results, uncheck Search Engine Visibility. If this is a private, staging, or pre-launch site, you can leave it enabled for now.',
			'argus-seo'
		);
	}

	/**
	 * Add an issue and deduct points from the item score.
	 *
	 * @param array<int, mixed>    $issues     Mutable issue list.
	 * @param int                  $score      Mutable score value.
	 * @param array<string, mixed> $context    Shared content context.
	 * @param string               $severity   Severity level.
	 * @param int                  $deduction  Score deduction.
	 * @param string               $rule_label Rule label.
	 * @param string               $message    Human-readable explanation.
	 */
	private function add_issue( &$issues, &$score, $context, $severity, $deduction, $rule_label, $message ) {
		$score    = max( 0, $score - $deduction );
		$issues[] = $this->build_issue(
			$severity,
			$deduction,
			$rule_label,
			$message,
			$context['post_id'],
			$context['post_type'],
			$context['content_label'],
			$context['content_title'],
			$context['edit_link'],
			! empty( $context['is_system_page'] )
		);
	}

	/**
	 * Create a normalized issue payload for the dashboard.
	 *
	 * @param string $severity      Severity level.
	 * @param int    $deduction     Score deduction.
	 * @param string $rule_label    Issue label.
	 * @param string $message       Human-readable explanation.
	 * @param int    $post_id       Content post ID.
	 * @param string $post_type     Post type slug.
	 * @param string $content_label Post type label.
	 * @param string $content_title Content title.
	 * @param string $edit_link     Admin edit link.
	 * @param bool   $is_system_page Whether the finding belongs to a template-driven system page.
	 * @return array<string, mixed>
	 */
	private function build_issue( $severity, $deduction, $rule_label, $message, $post_id, $post_type, $content_label, $content_title, $edit_link, $is_system_page = false ) {
		return array(
			'post_id'        => $post_id,
			'post_type'      => $post_type,
			'severity'       => $severity,
			'severity_label' => $this->get_severity_label( $severity ),
			'deduction'      => $deduction,
			'rule_label'     => $rule_label,
			'message'        => $message,
			'content_label'  => $content_label,
			'content_title'  => $content_title,
			'edit_link'      => $edit_link,
			'is_system_page' => (bool) $is_system_page,
		);
	}

	/**
	 * Group raw findings into one dashboard recommendation per content item.
	 *
	 * @param array<int, array<string, mixed>> $issues Raw issue list.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_dashboard_recommendations( $issues ) {
		$grouped = array();
		$order   = array();

		foreach ( $issues as $issue ) {
			$group_key = (string) $issue['post_type'] . ':' . (string) $issue['post_id'] . ':' . (string) $issue['content_title'];

			if ( ! isset( $grouped[ $group_key ] ) ) {
				$grouped[ $group_key ]['post_id']            = isset( $issue['post_id'] ) ? (int) $issue['post_id'] : 0;
				$grouped[ $group_key ]['post_type']          = isset( $issue['post_type'] ) ? $issue['post_type'] : '';
				$grouped[ $group_key ]['severity']           = isset( $issue['severity'] ) ? $issue['severity'] : 'notice';
				$grouped[ $group_key ]['severity_label']     = isset( $issue['severity_label'] ) ? $issue['severity_label'] : $this->get_severity_label( 'notice' );
				$grouped[ $group_key ]['deduction']          = isset( $issue['deduction'] ) ? (int) $issue['deduction'] : 0;
				$grouped[ $group_key ]['rule_label']         = isset( $issue['rule_label'] ) ? $issue['rule_label'] : '';
				$grouped[ $group_key ]['message']            = isset( $issue['message'] ) ? $issue['message'] : '';
				$grouped[ $group_key ]['content_label']      = isset( $issue['content_label'] ) ? $issue['content_label'] : '';
				$grouped[ $group_key ]['content_title']      = isset( $issue['content_title'] ) ? $issue['content_title'] : '';
				$grouped[ $group_key ]['edit_link']          = isset( $issue['edit_link'] ) ? $issue['edit_link'] : '';
				$grouped[ $group_key ]['item_score']         = isset( $issue['item_score'] ) ? (int) $issue['item_score'] : 0;
				$grouped[ $group_key ]['item_score_label']   = isset( $issue['item_score_label'] ) ? $issue['item_score_label'] : '';
				$grouped[ $group_key ]['item_score_tone']    = isset( $issue['item_score_tone'] ) ? $issue['item_score_tone'] : 'fair';
				$grouped[ $group_key ]['is_system_page']     = ! empty( $issue['is_system_page'] );
				$grouped[ $group_key ]['issue_count']        = 0;
				$grouped[ $group_key ]['total_deduction']    = 0;
				$grouped[ $group_key ]['rule_labels']        = array();
				$grouped[ $group_key ]['additional_labels']  = array();
				$grouped[ $group_key ]['primary_rule_label'] = isset( $issue['rule_label'] ) ? $issue['rule_label'] : '';
				$order[]                                     = $group_key;
			}

			++$grouped[ $group_key ]['issue_count'];
			$grouped[ $group_key ]['total_deduction'] += isset( $issue['deduction'] ) ? (int) $issue['deduction'] : 0;

			if ( ! empty( $issue['rule_label'] ) && ! in_array( $issue['rule_label'], $grouped[ $group_key ]['rule_labels'], true ) ) {
				$grouped[ $group_key ]['rule_labels'][] = $issue['rule_label'];
			}
		}

		foreach ( $order as $group_key ) {
			$rule_labels = isset( $grouped[ $group_key ]['rule_labels'] ) ? $grouped[ $group_key ]['rule_labels'] : array();

			if ( count( $rule_labels ) > 1 ) {
				$grouped[ $group_key ]['additional_labels'] = array_slice( $rule_labels, 1, 3 );
			}
		}

		return array_values( $grouped );
	}

	/**
	 * Return the minimum content length by content type.
	 *
	 * @param string $post_type    Post type slug.
	 * @param string $profile_type Site profile type.
	 * @return int
	 */
	private function get_content_minimum( $post_type, $profile_type ) {
		$minimums = array(
			'post'    => 250,
			'page'    => 'presentation' === $profile_type ? 180 : 140,
			'product' => 'ecommerce' === $profile_type ? 120 : 90,
		);

		return isset( $minimums[ $post_type ] ) ? $minimums[ $post_type ] : 120;
	}

	/**
	 * Build a language-neutral SEO title suggestion.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function build_recommended_meta_title( $post ) {
		$title      = $this->normalize_whitespace( $post->post_title );
		$site_name  = $this->normalize_whitespace( get_bloginfo( 'name' ) );
		$parts      = array();
		$post_type  = $post->post_type;
		$term_label = 'product' === $post_type ? $this->woocommerce_support->get_primary_term_name( $post->ID, 'product_cat' ) : '';

		if ( '' !== $title ) {
			$parts[] = $title;
		}

		if ( '' !== $term_label && ! $this->contains_fragment( $title, $term_label ) && $this->string_length( implode( ' | ', $parts ) ) < 42 ) {
			$parts[] = $term_label;
		}

		if ( '' !== $site_name && ! $this->contains_fragment( implode( ' ', $parts ), $site_name ) && $this->string_length( implode( ' | ', $parts ) ) < 50 ) {
			$parts[] = $site_name;
		}

		return $this->trim_to_length( implode( ' | ', array_filter( $parts ) ), 60 );
	}

	/**
	 * Build a language-neutral meta description suggestion.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function build_recommended_meta_description( $post ) {
		$title         = $this->normalize_whitespace( $post->post_title );
		$summary       = $this->get_meta_source_excerpt( $post );
		$description   = $summary;
		$product_price = 'product' === $post->post_type ? $this->woocommerce_support->get_product_price_label( $post->ID ) : '';
		$product_term  = 'product' === $post->post_type ? $this->woocommerce_support->get_primary_term_name( $post->ID, 'product_cat' ) : '';

		if ( '' !== $title && '' !== $summary && ! $this->contains_fragment( $summary, $title ) && $this->string_length( $summary ) < 120 ) {
			$description = $title . ' - ' . $summary;
		}

		if ( 'product' === $post->post_type ) {
			$product_parts = array( $description );

			if ( '' === $description && '' !== $title ) {
				$product_parts[] = $title;
			}

			if ( '' !== $product_term && ! $this->contains_fragment( implode( ' ', $product_parts ), $product_term ) ) {
				$product_parts[] = $product_term;
			}

			if ( '' !== $product_price && ! $this->contains_fragment( implode( ' ', $product_parts ), $product_price ) ) {
				$product_parts[] = $product_price;
			}

			$description = implode( ' | ', array_filter( $product_parts ) );
		}

		if ( '' === $description ) {
			$description = $title;
		}

		return $this->trim_to_length( $description, 155 );
	}

	/**
	 * Build a term SEO title suggestion.
	 *
	 * @param WP_Term $term Taxonomy term.
	 * @return string
	 */
	private function build_recommended_term_meta_title( $term ) {
		$term_name = $this->normalize_whitespace( $term->name );
		$site_name = $this->normalize_whitespace( get_bloginfo( 'name' ) );
		$parts     = array();

		if ( '' !== $term_name ) {
			$parts[] = $term_name;
		}

		if ( '' !== $site_name && ! $this->contains_fragment( implode( ' ', $parts ), $site_name ) && $this->string_length( implode( ' | ', $parts ) ) < 50 ) {
			$parts[] = $site_name;
		}

		return $this->trim_to_length( implode( ' | ', array_filter( $parts ) ), 60 );
	}

	/**
	 * Build a term meta description suggestion.
	 *
	 * @param WP_Term $term Taxonomy term.
	 * @return string
	 */
	private function build_recommended_term_meta_description( $term ) {
		$term_name        = $this->normalize_whitespace( $term->name );
		$site_name        = $this->normalize_whitespace( get_bloginfo( 'name' ) );
		$term_description = $this->normalize_whitespace( wp_strip_all_tags( term_description( $term->term_id ) ) );
		$term_count       = isset( $term->count ) ? (int) $term->count : 0;
		$default_sentence = '';
		$taxonomy         = get_taxonomy( $term->taxonomy );
		$is_product_term  = $taxonomy && in_array( 'product', (array) $taxonomy->object_type, true );

		if ( '' !== $term_name && ! $is_product_term ) {
			$default_sentence = sprintf(
				/* translators: 1: term name, 2: site name. */
				__( 'Explore %1$s on %2$s.', 'argus-seo' ),
				$term_name,
				$site_name ? $site_name : __( 'this site', 'argus-seo' )
			);

			if ( $term_count > 0 ) {
				$default_sentence = sprintf(
					/* translators: 1: term name, 2: entry count, 3: site name. */
					_n(
						'Browse %1$s with %2$d entry on %3$s.',
						'Browse %1$s with %2$d entries on %3$s.',
						$term_count,
						'argus-seo'
					),
					$term_name,
					$term_count,
					$site_name ? $site_name : __( 'this site', 'argus-seo' )
				);
			}
		} elseif ( '' !== $term_name ) {
			$default_sentence = sprintf(
				/* translators: 1: term name, 2: site name. */
				__( 'Explore %1$s products on %2$s.', 'argus-seo' ),
				$term_name,
				$site_name ? $site_name : __( 'this store', 'argus-seo' )
			);
		}

		if ( $is_product_term && $term_count > 0 && '' !== $term_name ) {
			$default_sentence = sprintf(
				/* translators: 1: term name, 2: product count, 3: site name. */
				_n(
					'Browse %1$s with %2$d product on %3$s.',
					'Browse %1$s with %2$d products on %3$s.',
					$term_count,
					'argus-seo'
				),
				$term_name,
				$term_count,
				$site_name ? $site_name : __( 'this store', 'argus-seo' )
			);
		}

		if ( '' === $term_description ) {
			return $this->trim_to_length( $default_sentence, 155 );
		}

		if ( '' !== $term_name && ! $this->contains_fragment( $term_description, $term_name ) && $this->string_length( $term_description ) < 120 ) {
			$term_description = $term_name . ' - ' . $term_description;
		}

		return $this->trim_to_length( $term_description, 155 );
	}

	/**
	 * Return the current heuristic status for a metadata field.
	 *
	 * @param string $field  Field type.
	 * @param int    $length String length.
	 * @return array<string, string>
	 */
	private function get_meta_field_status( $field, $length ) {
		if ( 'title' === $field ) {
			if ( $length <= 0 ) {
				return array(
					'key'   => 'missing',
					'label' => __( 'Missing', 'argus-seo' ),
					'tone'  => 'error',
				);
			}

			if ( $length < 18 ) {
				return array(
					'key'   => 'short',
					'label' => __( 'Short', 'argus-seo' ),
					'tone'  => 'untested',
				);
			}

			if ( $length > 60 ) {
				return array(
					'key'   => 'long',
					'label' => __( 'Long', 'argus-seo' ),
					'tone'  => 'error',
				);
			}

			return array(
				'key'   => 'good',
				'label' => __( 'Good', 'argus-seo' ),
				'tone'  => 'success',
			);
		}

		if ( $length <= 0 ) {
			return array(
				'key'   => 'missing',
				'label' => __( 'Missing', 'argus-seo' ),
				'tone'  => 'error',
			);
		}

		if ( $length < 70 ) {
			return array(
				'key'   => 'short',
				'label' => __( 'Short', 'argus-seo' ),
				'tone'  => 'untested',
			);
		}

		if ( $length > 160 ) {
			return array(
				'key'   => 'long',
				'label' => __( 'Long', 'argus-seo' ),
				'tone'  => 'error',
			);
		}

		return array(
			'key'   => 'good',
			'label' => __( 'Good', 'argus-seo' ),
			'tone'  => 'success',
		);
	}

	/**
	 * Return a readable label for the severity.
	 *
	 * @param string $severity Severity key.
	 * @return string
	 */
	private function get_severity_label( $severity ) {
		$labels = array(
			'critical' => __( 'Critical', 'argus-seo' ),
			'warning'  => __( 'Warning', 'argus-seo' ),
			'notice'   => __( 'Notice', 'argus-seo' ),
		);

		return isset( $labels[ $severity ] ) ? $labels[ $severity ] : ucfirst( $severity );
	}

	/**
	 * Return the post type label.
	 *
	 * @param string $post_type Post type slug.
	 * @return string
	 */
	private function get_post_type_label( $post_type ) {
		$post_type_object = get_post_type_object( $post_type );

		if ( $post_type_object && ! empty( $post_type_object->labels->singular_name ) ) {
			return $post_type_object->labels->singular_name;
		}

		return ucfirst( $post_type );
	}

	/**
	 * Describe what Panoptes is auditing for a post type.
	 *
	 * @param string $post_type    Post type slug.
	 * @param string $profile_type Site profile type.
	 * @return string
	 */
	private function get_post_type_focus( $post_type, $profile_type ) {
		if ( 'product' === $post_type && 'ecommerce' === $profile_type ) {
			return __( 'Catalog visibility, pricing data, imagery, and product detail quality', 'argus-seo' );
		}

		if ( 'product' === $post_type ) {
			return __( 'Product presentation copy, media depth, and detail-page completeness', 'argus-seo' );
		}

		if ( 'page' === $post_type ) {
			return __( 'Landing-page clarity, summaries, metadata quality, and conversion readiness', 'argus-seo' );
		}

		if ( 'post' === $post_type ) {
			return __( 'Editorial depth, summaries, and article optimization signals', 'argus-seo' );
		}

		return __( 'Content quality and SEO readiness', 'argus-seo' );
	}

	/**
	 * Return a readable score label.
	 *
	 * @param int $score Item or aggregate score.
	 * @return string
	 */
	private function get_score_label( $score ) {
		if ( $score >= 90 ) {
			return __( 'Excellent', 'argus-seo' );
		}

		if ( $score >= 75 ) {
			return __( 'Strong', 'argus-seo' );
		}

		if ( $score >= 60 ) {
			return __( 'Fair', 'argus-seo' );
		}

		return __( 'At Risk', 'argus-seo' );
	}

	/**
	 * Return a CSS tone for a score value.
	 *
	 * @param int $score Score value.
	 * @return string
	 */
	private function get_score_tone( $score ) {
		if ( $score >= 90 ) {
			return 'excellent';
		}

		if ( $score >= 75 ) {
			return 'strong';
		}

		if ( $score >= 60 ) {
			return 'fair';
		}

		return 'risk';
	}

	/**
	 * Build current AI planning metadata.
	 *
	 * @param array<string, mixed> $profile                 Detected site profile.
	 * @param int                  $estimated_tokens_scanned Estimated tokens for the current scan.
	 * @param int                  $estimated_tokens_full    Estimated tokens for a broader site pass.
	 * @param int                  $site_score               Aggregate site score.
	 * @return array<string, mixed>
	 */
	private function build_ai_plan( $profile, $estimated_tokens_scanned, $estimated_tokens_full, $site_score ) {
		$planner = new Argus_Panoptes_AI_Planner();

		return $planner->build_plan( $profile, $estimated_tokens_scanned, $estimated_tokens_full, $site_score );
	}

	/**
	 * Apply the optional AI judgment layer for one content item.
	 *
	 * @param WP_Post              $post             Post object.
	 * @param string               $profile_type     Site profile type.
	 * @param array<string, mixed> $context          Shared issue context.
	 * @param array<int, mixed>    $issues           Mutable issue list.
	 * @param int                  $score            Mutable score value.
	 * @param int                  $estimated_tokens Estimated item token load.
	 * @return array<string, mixed>
	 */
	private function apply_ai_review( $post, $profile_type, $context, &$issues, &$score, $estimated_tokens ) {
		if ( ! $this->should_run_ai_review( $post ) ) {
			return array();
		}

		$profile = array(
			'type'  => $profile_type,
			'label' => ucfirst( str_replace( '-', ' ', $profile_type ) ),
		);
		$result  = $this->ai_content_analyst->analyze_post(
			$post,
			$profile,
			array(
				'estimated_tokens' => $estimated_tokens,
				'current_score'    => $score,
				'current_meta'     => $this->seo_integrations->get_meta_context( $post->ID ),
				'heuristic_issues' => $this->summarize_issues_for_ai( $issues ),
				'product_data'     => $this->get_product_ai_context( $post->ID, $post->post_type ),
			),
			$this->ai_execution_guard
		);

		$outcome = method_exists( $this->ai_content_analyst, 'get_last_error' ) ? $this->ai_content_analyst->get_last_error() : '';
		if ( empty( $result ) ) {
			$category = in_array( $outcome, array( 'request_failed', 'invalid_response' ), true ) ? 'failed' : 'skipped';
			++$this->ai_outcomes[ $category ];
			return array();
		}
		++$this->ai_outcomes[ 'cache_hit' === $outcome ? 'cached' : 'succeeded' ];
		++$this->ai_analysis_count;

		// AI judgments are stored separately and never alter local findings or scores.

		return $result;
	}

	/**
	 * Return whether AI review should run for one post in the current request.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private function should_run_ai_review( $post ) {
		if ( ! $this->allow_external_ai || ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'page', 'post', 'product' ), true ) || ! $this->ai_content_analyst->is_enabled() ) {
			return false;
		}

		// The permit counts real dispatch attempts, including failures, not successful results.

		// Exact payload/model/prompt cache validation occurs at the analyst boundary.

		return true;
	}

	/**
	 * Return a compact summary of heuristic issues for the AI prompt.
	 *
	 * @param array<int, mixed> $issues Current issue list.
	 * @return array<int, array<string, mixed>>
	 */
	private function summarize_issues_for_ai( $issues ) {
		$summary = array();

		foreach ( array_slice( $issues, 0, 5 ) as $issue ) {
			$summary[] = array(
				'severity'   => isset( $issue['severity'] ) ? (string) $issue['severity'] : 'notice',
				'rule_label' => isset( $issue['rule_label'] ) ? (string) $issue['rule_label'] : '',
				'message'    => isset( $issue['message'] ) ? (string) $issue['message'] : '',
			);
		}

		return $summary;
	}

	/**
	 * Return structured product data for the AI prompt when applicable.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type slug.
	 * @return array<string, mixed>
	 */
	private function get_product_ai_context( $post_id, $post_type ) {
		return $this->woocommerce_support->get_product_ai_context( $post_id, $post_type );
	}

	/**
	 * Build metadata recommendation payloads from AI suggestions.
	 *
	 * @param array<string, string> $suggestions AI suggestions.
	 * @param array<string, mixed>  $ai_result   Normalized AI result.
	 * @return array<string, array<string, mixed>>
	 */
	private function build_ai_meta_recommendations( $suggestions, $ai_result ) {
		$recommendations = array();

		foreach ( array( 'title', 'description' ) as $field_key ) {
			if ( empty( $suggestions[ $field_key ] ) ) {
				continue;
			}

			$recommendations[ $field_key ] = $this->describe_meta_field_value( $field_key, $suggestions[ $field_key ] ) + array(
				'text'     => (string) $suggestions[ $field_key ],
				'source'   => 'panoptes-ai',
				'status'   => 'pending',
				'provider' => isset( $ai_result['provider'] ) ? (string) $ai_result['provider'] : '',
				'model'    => isset( $ai_result['model'] ) ? (string) $ai_result['model'] : '',
			);
		}

		return $recommendations;
	}

	/**
	 * Persist the current dashboard snapshot for history and workflow use.
	 *
	 * @param array<string, mixed> $dashboard_data Dashboard payload.
	 * @param array<int, mixed>    $items          Scanned items.
	 * @param array<int, mixed>    $issues         Detected issues.
	 * @param bool                 $force_snapshot Whether to bypass duplicate snapshot protection.
	 */
	private function persist_dashboard_snapshot( $dashboard_data, $items, $issues, $force_snapshot = false ) {
		$scan_id = Argus_Panoptes_Data_Store::save_scan_snapshot( $dashboard_data, $force_snapshot );

		if ( $scan_id <= 0 ) {
			return;
		}

		$issues = array_values(
			array_filter(
				$issues,
				array( $this, 'should_include_issue_in_outputs' )
			)
		);

		Argus_Panoptes_Data_Store::save_findings( $scan_id, $issues );
		Argus_Panoptes_Data_Store::save_suggestions( $scan_id, $this->build_suggestion_rows( $items, $dashboard_data ) );
		$this->close_matching_suggestions( $items );
		$this->log_persisted_scan( $scan_id, $dashboard_data );
	}

	/**
	 * Mark open suggestions as applied when the current metadata already has the suggested text.
	 *
	 * @param array<int, mixed> $items Scanned items.
	 */
	private function close_matching_suggestions( $items ) {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return;
		}

		foreach ( $items as $item ) {
			$post_id = isset( $item['post_id'] ) ? (int) $item['post_id'] : 0;
			$matched = array();

			if ( $post_id <= 0 ) {
				continue;
			}

			$stored = Argus_Panoptes_Data_Store::get_suggestions_for_post( $post_id );

			if ( empty( $stored ) ) {
				continue;
			}

			$meta_context = $this->seo_integrations->get_meta_context( $post_id );

			if ( ! empty( $meta_context['unsupported'] ) ) {
				continue;
			}

			foreach ( array( 'title', 'description' ) as $type ) {
				$text    = isset( $stored[ $type ]['text'] ) ? $this->normalize_whitespace( (string) $stored[ $type ]['text'] ) : '';
				$current = isset( $meta_context[ $type ] ) ? $this->normalize_whitespace( (string) $meta_context[ $type ] ) : '';

				if ( '' !== $text && $text === $current ) {
					$matched[] = $type;
				}
			}

			if ( ! empty( $matched ) ) {
				Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, 'applied', $matched, array( 'pending', 'approved' ) );
			}
		}
	}

	/**
	 * Write one site-admin log for a stored scan snapshot.
	 *
	 * @param int                  $scan_id         Stored scan ID.
	 * @param array<string, mixed> $dashboard_data  Dashboard payload.
	 */
	private function log_persisted_scan( $scan_id, $dashboard_data ) {
		$summary = isset( $dashboard_data['summary'] ) && is_array( $dashboard_data['summary'] ) ? $dashboard_data['summary'] : array();
		$profile = isset( $dashboard_data['profile'] ) && is_array( $dashboard_data['profile'] ) ? $dashboard_data['profile'] : array();
		$ai_plan = isset( $dashboard_data['ai_plan'] ) && is_array( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();

		Argus_Panoptes_Logger::info(
			'activity',
			'scan_snapshot_saved',
			__( 'Panoptes stored a new site scan snapshot.', 'argus-seo' ),
			array(
				'scan_id'                  => $scan_id,
				'profile_type'             => isset( $profile['type'] ) ? (string) $profile['type'] : '',
				'profile_label'            => isset( $profile['label'] ) ? (string) $profile['label'] : '',
				'published_total'          => isset( $summary['published_total'] ) ? (int) $summary['published_total'] : 0,
				'scanned_total'            => isset( $summary['scanned_total'] ) ? (int) $summary['scanned_total'] : 0,
				'issue_total'              => isset( $summary['issue_total'] ) ? (int) $summary['issue_total'] : 0,
				'critical_total'           => isset( $summary['critical_total'] ) ? (int) $summary['critical_total'] : 0,
				'warning_total'            => isset( $summary['warning_total'] ) ? (int) $summary['warning_total'] : 0,
				'notice_total'             => isset( $summary['notice_total'] ) ? (int) $summary['notice_total'] : 0,
				'site_score'               => isset( $summary['site_score'] ) ? (int) $summary['site_score'] : 0,
				'recommended_provider'     => isset( $ai_plan['recommended_provider'] ) ? (string) $ai_plan['recommended_provider'] : '',
				'recommended_model'        => isset( $ai_plan['recommended_model'] ) ? (string) $ai_plan['recommended_model'] : '',
				'estimated_tokens_scanned' => isset( $summary['estimated_tokens_scanned'] ) ? (int) $summary['estimated_tokens_scanned'] : 0,
			)
		);
	}

	/**
	 * Build persistent suggestion rows for the scanned items.
	 *
	 * @param array<int, mixed>    $items          Scanned items.
	 * @param array<string, mixed> $dashboard_data Dashboard payload.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_suggestion_rows( $items, $dashboard_data ) {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return array();
		}
		$rows     = array();
		$ai_plan  = isset( $dashboard_data['ai_plan'] ) && is_array( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();
		$provider = isset( $ai_plan['recommended_provider'] ) ? (string) $ai_plan['recommended_provider'] : '';
		$model    = isset( $ai_plan['recommended_model'] ) ? (string) $ai_plan['recommended_model'] : '';

		foreach ( $items as $item ) {
			if ( empty( $item['post_id'] ) || ! empty( $item['is_system_page'] ) ) {
				continue;
			}

			$recommendations = isset( $item['meta_recommendations'] ) && is_array( $item['meta_recommendations'] ) ? $item['meta_recommendations'] : array();
			if ( ! empty( $item['ai_review'] ) && empty( $recommendations ) ) {
				// An explicit AI abstention/no-edit outcome must not create fallback edits.
				continue;
			}

			if ( empty( $recommendations ) ) {
				$post = get_post( (int) $item['post_id'] );

				if ( ! $post instanceof WP_Post ) {
					continue;
				}

				$recommendations = $this->build_generated_meta_recommendations( $post );
			}

			$meta_context = $this->seo_integrations->get_meta_context( (int) $item['post_id'] );

			foreach ( $recommendations as $suggestion_type => $recommendation ) {
				$suggested_value = isset( $recommendation['text'] ) ? $this->normalize_whitespace( (string) $recommendation['text'] ) : '';
				$current_value   = 'title' === $suggestion_type
					? $this->normalize_whitespace( isset( $meta_context['title'] ) ? (string) $meta_context['title'] : '' )
					: $this->normalize_whitespace( isset( $meta_context['description'] ) ? (string) $meta_context['description'] : '' );

				if ( '' === $suggested_value || $suggested_value === $current_value ) {
					continue;
				}

				$rows[] = array(
					'post_id'         => (int) $item['post_id'],
					'post_type'       => isset( $item['post_type'] ) ? (string) $item['post_type'] : '',
					'suggestion_type' => $suggestion_type,
					'provider'        => 'panoptes-ai' === ( $recommendation['source'] ?? '' ) && ! empty( $recommendation['provider'] ) ? (string) $recommendation['provider'] : '',
					'model'           => 'panoptes-ai' === ( $recommendation['source'] ?? '' ) && ! empty( $recommendation['model'] ) ? (string) $recommendation['model'] : '',
					'suggested_value' => (string) $recommendation['text'],
					'value_length'    => isset( $recommendation['length'] ) ? (int) $recommendation['length'] : $this->string_length( $suggested_value ),
					'status'          => isset( $recommendation['status'] ) ? (string) $recommendation['status'] : 'pending',
					'source'          => isset( $recommendation['source'] ) ? (string) $recommendation['source'] : 'panoptes',
				);
			}
		}

		return $rows;
	}

	/**
	 * Compare issues by severity, then score deduction, then title.
	 *
	 * @param array<string, mixed> $left  Left issue.
	 * @param array<string, mixed> $right Right issue.
	 * @return int
	 */
	private function sort_issues( $left, $right ) {
		$weights = array(
			'critical' => 0,
			'warning'  => 1,
			'notice'   => 2,
		);

		$left_weight  = isset( $weights[ $left['severity'] ] ) ? $weights[ $left['severity'] ] : 99;
		$right_weight = isset( $weights[ $right['severity'] ] ) ? $weights[ $right['severity'] ] : 99;

		if ( $left_weight !== $right_weight ) {
			return $left_weight - $right_weight;
		}

		if ( $left['deduction'] !== $right['deduction'] ) {
			return $right['deduction'] - $left['deduction'];
		}

		return strcmp( $left['content_title'], $right['content_title'] );
	}

	/**
	 * Compare items by score and issue count.
	 *
	 * @param array<string, mixed> $left  Left item.
	 * @param array<string, mixed> $right Right item.
	 * @return int
	 */
	private function sort_items( $left, $right ) {
		if ( $left['score'] !== $right['score'] ) {
			return $left['score'] - $right['score'];
		}

		if ( $left['issue_count'] !== $right['issue_count'] ) {
			return $right['issue_count'] - $left['issue_count'];
		}

		return strcmp( $left['content_title'], $right['content_title'] );
	}

	/**
	 * Normalize whitespace inside a string.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function normalize_whitespace( $value ) {
		$value = wp_strip_all_tags( (string) $value );
		$value = preg_replace( '/\s+/u', ' ', $value );

		return trim( (string) $value );
	}

	/**
	 * Build source summary text for a meta description suggestion.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function get_meta_source_excerpt( $post ) {
		$summary = $this->normalize_whitespace( $post->post_excerpt );

		if ( '' !== $summary ) {
			return $this->trim_to_length( $summary, 145 );
		}

		$content = $this->extract_content_text( $post->post_content );

		if ( '' === $content ) {
			return '';
		}

		return $this->trim_to_length( $content, 145 );
	}

	/**
	 * Trim a string to a maximum length while keeping whole words when possible.
	 *
	 * @param string $value String value.
	 * @param int    $limit Character limit.
	 * @return string
	 */
	private function trim_to_length( $value, $limit ) {
		$value = $this->normalize_whitespace( $value );

		if ( '' === $value || $this->string_length( $value ) <= $limit ) {
			return $value;
		}

		$slice_limit = max( 0, $limit - 3 );
		$trimmed     = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $slice_limit ) : substr( $value, 0, $slice_limit );
		$trimmed     = preg_replace( '/\s+\S*$/u', '', (string) $trimmed );

		if ( '' === trim( (string) $trimmed ) ) {
			$trimmed = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $slice_limit ) : substr( $value, 0, $slice_limit );
		}

		return rtrim( (string) $trimmed, " \t\n\r\0\x0B|,-:;" ) . '...';
	}

	/**
	 * Return whether one string already contains another fragment.
	 *
	 * @param string $haystack Source string.
	 * @param string $needle   Fragment to search for.
	 * @return bool
	 */
	private function contains_fragment( $haystack, $needle ) {
		if ( '' === $needle ) {
			return false;
		}

		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle );
		}

		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Measure string length with multibyte support when available.
	 *
	 * @param string $value String to measure.
	 * @return int
	 */
	private function string_length( $value ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return (int) mb_strlen( $value );
		}

		return (int) strlen( $value );
	}

	/**
	 * Count words in the given content.
	 *
	 * @param string $content Raw post content.
	 * @return int
	 */
	/**
	 * Extract static builder text without running shortcodes or blocks.
	 *
	 * @param string $content Stored content.
	 * @return string Static text only.
	 */
	private function extract_content_text( $content ) {
		return Argus_Panoptes_Content_Evidence::extract( $content )['text'];
	}

	/**
	 * Count words in safely extracted static content.
	 *
	 * @param string $content Stored content.
	 * @return int
	 */
	private function get_word_count( $content ) {
		$normalized = $this->extract_content_text( $content );
		$matches    = array();
		preg_match_all( "/[\p{L}\p{N}'-]+/u", $normalized, $matches );
		return isset( $matches[0] ) ? count( $matches[0] ) : 0;
	}

	/**
	 * Estimate tokens required to analyze a post.
	 *
	 * @param WP_Post $post      Post object.
	 * @param string  $post_type Post type slug.
	 * @return int
	 */
	private function estimate_tokens_for_post( $post, $post_type ) {
		$payload = trim(
			implode(
				' ',
				array(
					(string) $post->post_title,
					(string) $post->post_excerpt,
					wp_strip_all_tags( (string) $post->post_content ),
				)
			)
		);
		$chars   = $this->string_length( $payload );
		$tokens  = (int) ceil( $chars / 4 );

		if ( 'product' === $post_type ) {
			$tokens += 90;
		} else {
			$tokens += 60;
		}

		return max( 40, $tokens );
	}
}
