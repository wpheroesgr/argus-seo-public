<?php
/**
 * SEO plugin integration services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-argus-panoptes-aioseo-adapter.php';
require_once __DIR__ . '/class-argus-panoptes-unsupported-seo-detector.php';
require_once __DIR__ . '/class-argus-panoptes-seo-mode.php';
require_once __DIR__ . '/class-argus-panoptes-native-seo.php';

/**
 * Route Panoptes metadata to supported SEO plugins or to native fallback meta.
 */
final class Argus_Panoptes_SEO_Integrations {

	/**
	 * Request-local partial persistence outcome, without private error details.
	 *
	 * @var string
	 */
	private $metadata_error = '';

	/** Return the last partial metadata persistence outcome. */
	public function get_last_metadata_error() {
		return $this->metadata_error;
	}


	/**
	 * Deferred Yoast post updates that should be flushed at shutdown.
	 *
	 * @var array<int, array<string, string|int>>
	 */
	private $deferred_yoast_updates = array();

	/**
	 * Maximum posts to sync from supported SEO plugins per admin request.
	 */
	private const MIGRATION_BATCH_LIMIT = 20;

	/**
	 * AJAX action for manual metadata import.
	 */
	private const IMPORT_ACTION = 'argus_panoptes_import_seo_metadata';

	/**
	 * Hard safety limit for stored SEO titles.
	 */
	private const MAX_TITLE_LENGTH = 300;

	/**
	 * Hard safety limit for stored meta descriptions.
	 */
	private const MAX_DESCRIPTION_LENGTH = 500;

	/**
	 * Highest post ID already handled by the current import run.
	 *
	 * @var int
	 */
	private $import_cursor = 0;

	/**
	 * Whether an import read or write in this request could not be verified.
	 *
	 * @var bool
	 */
	private $import_failed = false;

	/**
	 * Yoast, SEOPress and Rank Math variables. Valid in both PCRE and MySQL REGEXP.
	 */
	private const TEMPLATE_PATTERN = '%%[a-z][a-z0-9_-]*%%|%[a-z][a-z_]*([(][^)]*[)])?%';

	/**
	 * Native fallback meta key for the SEO title.
	 */
	private const META_TITLE_KEY = '_argus_panoptes_meta_title';

	/**
	 * Native fallback meta key for the SEO description.
	 */
	private const META_DESCRIPTION_KEY = '_argus_panoptes_meta_description';

	/**
	 * Register frontend hooks for the native metadata fallback.
	 */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render_compatibility_notice' ) );
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_filter( 'document_title_separator', array( $this, 'filter_title_separator' ), 20 );
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 1 );
		// Metadata import is explicit via the capability- and nonce-protected wizard.
		// Browsing wp-admin must not migrate or seed SEO provider metadata.
		add_action( 'wp_ajax_' . self::IMPORT_ACTION, array( $this, 'handle_import_request' ) );
		add_action( 'shutdown', array( $this, 'flush_deferred_yoast_updates' ), 999 );
	}

	/**
	 * Whether metadata operations have a supported storage adapter.
	 *
	 * @return bool
	 */
	public function supports_metadata_operations() {
		if ( class_exists( 'Argus_Panoptes_Settings', false ) && ! $this->get_detected_integrations() && ! Argus_Panoptes_SEO_Mode::is_native( $this ) ) {
			return false;
		}
		return count( $this->get_detected_integrations() ) <= 1
			&& ( ! class_exists( 'Argus_Panoptes_Unsupported_SEO_Detector', false ) || ! Argus_Panoptes_Unsupported_SEO_Detector::get_active() )
			&& ( ! $this->is_aioseo_active() || Argus_Panoptes_AIOSEO_Adapter::is_available() );
	}

	/** Whether individual taxonomy writes are verified for the active provider. */
	public function supports_term_metadata_operations() {
		return $this->supports_metadata_operations() && ! $this->is_aioseo_active();
	}

	/**
	 * Explain the AIOSEO safety gate without changing provider data.
	 */
	public function render_compatibility_notice() {
		if ( current_user_can( 'manage_options' ) && ! $this->get_detected_integrations() && ! $this->supports_metadata_operations() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Argus SEO is in assistant-only mode because of your output setting or an external SEO ownership override. No supported SEO provider has been detected. Native output, metadata editing, suggestion application and imports are disabled; existing metadata is unchanged.', 'argus-seo' ) . '</p></div>';
			return;
		}
		if ( current_user_can( 'manage_options' ) && count( $this->get_detected_integrations() ) > 1 ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Argus SEO: multiple SEO plugins are active. They may emit conflicting metadata. Argus disables metadata writes and imports; keep only one SEO provider active before editing metadata. No provider has been automatically deactivated.', 'argus-seo' ) . '</p></div>';
		}
		if ( current_user_can( 'manage_options' ) && ! $this->supports_metadata_operations() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Argus SEO: an unsupported SEO provider, unverified AIOSEO version/edition, or multiple SEO providers are active. Argus metadata editing, suggestion application and imports are disabled; edit metadata in the SEO provider. Argus will not output competing native metadata.', 'argus-seo' ) . '</p></div>';
		}
		if ( current_user_can( 'manage_options' ) && $this->is_aioseo_active() && $this->supports_metadata_operations() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Argus supports AIOSEO Lite 5.0.5.1 post metadata. Saved smart tags are shown as raw templates; AIOSEO renders the frontend preview. Individual taxonomy edits/imports remain unavailable: Lite does not support them and Pro has not been verified. Canonical, schema, robots and social settings remain owned by AIOSEO.', 'argus-seo' ) . '</p></div>';
		}
	}

	/**
	 * Return the SEO integration currently active on the site.
	 *
	 * @return array<string, mixed>
	 */
	public function get_active_integration() {
		if ( ! $this->supports_metadata_operations() ) {
			return array(
				'key'         => 'unsupported_seo',
				'label'       => __( 'SEO provider compatibility gate', 'argus-seo' ),
				'unsupported' => true,
			);
		}
		$integrations = $this->get_detected_integrations();

		if ( ! empty( $integrations[0] ) ) {
			return $integrations[0];
		}

		return array();
	}

	/**
	 * Mirror Argus metadata values into the current request payload so supported SEO plugins
	 * do not overwrite them later in the same save cycle.
	 *
	 * @param string $integration_key Target integration key.
	 * @param string $title           SEO title.
	 * @param string $description     Meta description.
	 */
	public function prime_post_request_for_integration( $integration_key, $title, $description ) {
		if ( ! $this->supports_metadata_operations() ) {
			return;
		}
		$integration = $this->get_integration_by_key( $integration_key );

		if ( empty( $integration ) || ! empty( $integration['is_native'] ) ) {
			return;
		}

		if ( ! empty( $integration['title_meta_key'] ) ) {
			$_POST[ $integration['title_meta_key'] ] = $title; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
		}

		if ( ! empty( $integration['description_meta_key'] ) ) {
			$_POST[ $integration['description_meta_key'] ] = $description; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
		}

		if ( 'yoast' === $integration_key ) {
			$_POST['yoast_wpseo_title']    = $title; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
			$_POST['yoast_wpseo_metadesc'] = $description; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
			$_POST['wpseo_title']          = $title; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
			$_POST['wpseo_metadesc']       = $description; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Value is mirrored during an already verified save request.
		}
	}

	/**
	 * Return all supported SEO integrations detected on the site.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_detected_integrations() {
		$detected_integrations = array();

		foreach ( $this->get_integrations() as $integration ) {
			if ( empty( $integration['detector'] ) ) {
				continue;
			}

			$detector = $integration['detector'];

			if ( is_callable( array( $this, $detector ) ) && call_user_func( array( $this, $detector ) ) ) {
				$detected_integrations[] = $integration;
			}
		}

		return array_merge( $detected_integrations, Argus_Panoptes_Unsupported_SEO_Detector::get_active() );
	}

	/**
	 * Return the effective metadata context for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public function get_meta_context( $post_id ) {
		if ( ! $this->supports_metadata_operations() ) {
			return array(
				'integration_key'   => 'unsupported_seo',
				'integration_label' => __( 'SEO provider compatibility gate', 'argus-seo' ),
				'is_native'         => false,
				'unsupported'       => true,
				'title'             => '',
				'description'       => '',
			);
		}
		$integration = $this->get_active_integration();
		$stored_meta = Argus_Panoptes_Data_Store::get_content_meta( $post_id );

		if ( empty( $integration ) ) {
			$integration = $this->get_native_integration();
		}

		if ( ! empty( $integration['is_native'] ) ) {
			return array(
				'integration_key'   => $integration['key'],
				'integration_label' => $integration['label'],
				'is_native'         => true,
				'title'             => $stored_meta['seo_title'],
				'description'       => $stored_meta['meta_description'],
			);
		}

		if ( 'aioseo' === $integration['key'] ) {
			$raw = Argus_Panoptes_AIOSEO_Adapter::read( $post_id );
			return array(
				'integration_key'   => 'aioseo',
				'integration_label' => 'All in One SEO',
				'is_native'         => false,
				'unsupported'       => false === $raw,
				'title'             => $raw['seo_title'] ?? '',
				'description'       => $raw['meta_description'] ?? '',
			);
		}

		$integration_title       = trim( (string) get_post_meta( $post_id, $integration['title_meta_key'], true ) );
		$integration_description = trim( (string) get_post_meta( $post_id, $integration['description_meta_key'], true ) );
		// Metadata reads and audits never import or write to an SEO provider.
		// Empty provider fields stay empty; native history is not evidence of provider output.

		return array(
			'integration_key'   => $integration['key'],
			'integration_label' => $integration['label'],
			'is_native'         => false,
			'title'             => $integration_title,
			'description'       => $integration_description,
		);
	}

	/**
	 * Return the effective metadata context for a taxonomy term.
	 *
	 * Product taxonomy term support currently uses the native Argus storage layer.
	 *
	 * @param WP_Term|int $term     Term object or ID.
	 * @param string      $taxonomy Optional taxonomy slug fallback.
	 * @return array<string, mixed>
	 */
	public function get_term_meta_context( $term, $taxonomy = '' ) {
		if ( ! $this->supports_term_metadata_operations() ) {
			return array(
				'integration_key'   => 'unsupported_seo',
				'integration_label' => __( 'Taxonomy metadata compatibility gate', 'argus-seo' ),
				'is_native'         => false,
				'unsupported'       => true,
				'title'             => '',
				'description'       => '',
			);
		}
		$term_id           = $term instanceof WP_Term ? (int) $term->term_id : (int) $term;
		$resolved_taxonomy = $term instanceof WP_Term ? $term->taxonomy : sanitize_key( $taxonomy );
		$taxonomy_context  = $this->get_taxonomy_context( $resolved_taxonomy );
		$stored_meta       = Argus_Panoptes_Data_Store::get_term_meta( $term_id );
		$integration       = $this->get_active_integration();

		if ( empty( $integration ) || ! $this->integration_supports_terms( $integration, $resolved_taxonomy ) ) {

			return array(
				'integration_key'   => 'argus_native_term',
				'integration_label' => __( 'Argus SEO Native Archive Meta', 'argus-seo' ),
				'is_native'         => true,
				'taxonomy'          => $resolved_taxonomy,
				'taxonomy_label'    => $taxonomy_context['singular_label'],
				'title'             => isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '',
				'description'       => isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '',
			);
		}

		if ( $term_id <= 0 || '' === $resolved_taxonomy ) {
			return array(
				'integration_key'   => $integration['key'],
				'integration_label' => $integration['label'],
				'is_native'         => false,
				'taxonomy'          => $resolved_taxonomy,
				'taxonomy_label'    => $taxonomy_context['singular_label'],
				'title'             => isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '',
				'description'       => isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '',
			);
		}

		$integration_meta        = $this->get_source_meta_for_term( $term_id, $resolved_taxonomy, $integration );
		$integration_title       = isset( $integration_meta['seo_title'] ) ? trim( (string) $integration_meta['seo_title'] ) : '';
		$integration_description = isset( $integration_meta['meta_description'] ) ? trim( (string) $integration_meta['meta_description'] ) : '';
		// Metadata reads and audits never import or write to an SEO provider.
		// Empty provider fields stay empty; native history is not evidence of provider output.

		return array(
			'integration_key'   => $integration['key'],
			'integration_label' => $integration['label'],
			'is_native'         => false,
			'taxonomy'          => $resolved_taxonomy,
			'taxonomy_label'    => $taxonomy_context['singular_label'],
			'title'             => $integration_title,
			'description'       => $integration_description,
		);
	}

	/**
	 * Return data used by the metadata import wizard on the settings page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_import_wizard_data() {
		$source_choices = array();
		if ( ! $this->supports_metadata_operations() ) {
			return array();
		}
		$detected_sources     = $this->get_detected_integrations();
		$detected_source_keys = array();
		$recommended_source   = '';

		foreach ( $detected_sources as $detected_source ) {
			if ( empty( $detected_source['key'] ) ) {
				continue;
			}

			$detected_source_keys[] = (string) $detected_source['key'];
		}

		foreach ( $this->get_integrations() as $integration ) {
			if ( 'aioseo' === $integration['key'] && ! Argus_Panoptes_AIOSEO_Adapter::is_available() ) {
				continue;
			}
			if ( empty( $integration['key'] ) ) {
				continue;
			}

			$source_key                    = (string) $integration['key'];
			$source_choices[ $source_key ] = array(
				'label'       => isset( $integration['label'] ) ? (string) $integration['label'] : $source_key,
				'is_detected' => in_array( $source_key, $detected_source_keys, true ),
			);

			if ( '' === $recommended_source && ! empty( $source_choices[ $source_key ]['is_detected'] ) ) {
				$recommended_source = $source_key;
			}
		}

		if ( '' === $recommended_source ) {
			$recommended_source = key( $source_choices );
			$recommended_source = is_string( $recommended_source ) ? $recommended_source : '';
		}

		return array(
			'action'             => self::IMPORT_ACTION,
			'nonce'              => wp_create_nonce( self::IMPORT_ACTION ),
			'source_choices'     => $source_choices,
			'recommended_source' => $recommended_source,
			'detected_sources'   => array_values(
				array_map(
					static function ( $integration ) {
						return isset( $integration['label'] ) ? (string) $integration['label'] : '';
					},
					$detected_sources
				)
			),
			'batch_size'         => self::MIGRATION_BATCH_LIMIT,
		);
	}

	/**
	 * Handle one manual metadata import batch request.
	 */
	public function handle_import_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to import SEO metadata.', 'argus-seo' ),
				),
				403
			);
		}

		check_ajax_referer( self::IMPORT_ACTION, 'nonce' );

		if ( ! $this->supports_metadata_operations() ) {
			wp_send_json_error( array( 'message' => __( 'Metadata imports are disabled while an unsupported or conflicting SEO provider is active.', 'argus-seo' ) ), 409 );
			return;
		}

		$source_key  = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$batch_size  = isset( $_POST['batch_size'] ) ? absint( wp_unslash( $_POST['batch_size'] ) ) : self::MIGRATION_BATCH_LIMIT;
		$batch_size  = min( 50, max( 5, $batch_size ) );
		$integration = $this->get_integration_by_key( $source_key );

		if ( empty( $integration ) || ( 'aioseo' === $source_key && ! Argus_Panoptes_AIOSEO_Adapter::is_available() ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a valid SEO plugin source before starting the import.', 'argus-seo' ),
				),
				400
			);
		}

		// Posts up to the cursor were already handled in this run, including values that cannot be imported.
		$cursor               = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : 0;
		$this->import_cursor  = $cursor;
		$total_before         = $this->get_import_candidate_count( $integration ) + $this->get_import_term_candidate_count( $integration );
		$imported_posts_now   = $this->migrate_integration_batch( $integration, $batch_size );
		$remaining_batch_room = max( 0, $batch_size - $imported_posts_now );
		$imported_terms_now   = $remaining_batch_room > 0 ? $this->migrate_integration_term_batch( $integration, $remaining_batch_room ) : 0;
		$imported_now         = $imported_posts_now + $imported_terms_now;
		$remaining            = $this->get_import_candidate_count( $integration ) + $this->get_import_term_candidate_count( $integration );
		if ( 'aioseo' === $source_key && Argus_Panoptes_AIOSEO_Adapter::has_import_error() ) {
			wp_send_json_error( array( 'message' => __( 'AIOSEO metadata import could not be verified. No completion is recorded; retry after checking the database.', 'argus-seo' ) ), 500 );
		}
		if ( $this->import_failed ) {
			wp_send_json_error( array( 'message' => __( 'The metadata import could not be verified after saving. No completion is recorded; retry after checking the database.', 'argus-seo' ) ), 500 );
		}
		$total_found = max( $total_before, $imported_now + $remaining );
		$processed   = $imported_now;
		$percent     = $total_found > 0 ? (int) round( ( ( $total_found - $remaining ) / $total_found ) * 100 ) : 100;
		$is_complete = $remaining <= 0;

		if ( $is_complete ) {
			Argus_Panoptes_Logger::info(
				'activity',
				'manual_seo_meta_import_completed',
				__( 'Panoptes completed a manual SEO metadata import.', 'argus-seo' ),
				array(
					'source'       => isset( $integration['key'] ) ? (string) $integration['key'] : '',
					'source_label' => isset( $integration['label'] ) ? (string) $integration['label'] : '',
					'total_found'  => $total_found,
					'imported_now' => $imported_now,
					'remaining'    => $remaining,
				)
			);
		}

			wp_send_json_success(
				array(
					'source'       => isset( $integration['key'] ) ? (string) $integration['key'] : '',
					'source_label' => isset( $integration['label'] ) ? (string) $integration['label'] : '',
					'total_found'  => $total_found,
					'processed'    => $processed,
					'remaining'    => $remaining,
					'cursor'       => $this->import_cursor,
					'imported_now' => $imported_now,
					'percent'      => min( 100, max( 0, $percent ) ),
					'is_complete'  => $is_complete,
					'message'      => $this->get_import_progress_message( $integration, $total_found, $processed, $remaining, $imported_now, $is_complete ),
				)
			);
	}

	/**
	 * Persist metadata for a post using the active target.
	 *
	 * @param int    $post_id            Post ID.
	 * @param string $title              SEO title.
	 * @param string $description        Meta description.
	 * @param string $target_integration Optional explicit integration key.
	 * @return bool Whether the metadata was stored.
	 */
	public function update_meta( $post_id, $title, $description, $target_integration = '' ) {
		if ( ! $this->supports_metadata_operations() ) {
			return false;
		}
		$integration = ! empty( $target_integration ) ? $this->get_integration_by_key( $target_integration ) : $this->get_active_integration();
		$title       = $this->sanitize_meta_value( $title, self::MAX_TITLE_LENGTH );
		$description = $this->sanitize_meta_value( $description, self::MAX_DESCRIPTION_LENGTH );

		if ( ! empty( $integration['key'] ) && 'aioseo' === $integration['key'] ) {
			$actual = Argus_Panoptes_AIOSEO_Adapter::write( $post_id, $title, $description );
			if ( false === $actual ) {
				return false;
			}
			Argus_Panoptes_Data_Store::save_content_meta( $post_id, $actual['seo_title'], $actual['meta_description'] );
			// Provider save may already have succeeded; do not publish full success on a failed mirror.
			global $wpdb;
			$write_failed = ! empty( $wpdb->last_error );
			$mirror       = Argus_Panoptes_Data_Store::get_content_meta( $post_id );
			if ( $write_failed || ! empty( $wpdb->last_error ) || $mirror !== $actual ) {
				$this->metadata_error = 'partial_sync';
				return false;
			}
			return true;
		}

		if ( false === Argus_Panoptes_Data_Store::save_content_meta( $post_id, $title, $description ) ) {
			$this->metadata_error = 'save_failed';
			return false;
		}

		if ( empty( $integration ) ) {
			return true;
		}

		$title_saved       = $this->persist_meta_value( $post_id, $integration['title_meta_key'], $title );
		$description_saved = $this->persist_meta_value( $post_id, $integration['description_meta_key'], $description );

		if ( ! $title_saved || ! $description_saved ) {
			$this->metadata_error = 'save_failed';
			return false;
		}

		if ( 'yoast' === $integration['key'] ) {
			$this->sync_yoast_post_indexable( $post_id, $title, $description );
			$this->queue_yoast_post_sync( $post_id, $title, $description );
		}

		return true;
	}

	/**
	 * Persist metadata for a taxonomy term using the native term store.
	 *
	 * @param int    $term_id      Term ID.
	 * @param string $title        SEO title.
	 * @param string $description  Meta description.
	 * @return bool False when the Argus value could not be stored.
	 */
	public function update_term_meta( $term_id, $title, $description ) {
		if ( ! $this->supports_term_metadata_operations() ) {
			return false;
		}
		$title       = $this->sanitize_meta_value( $title, self::MAX_TITLE_LENGTH );
		$description = $this->sanitize_meta_value( $description, self::MAX_DESCRIPTION_LENGTH );
		$integration = $this->get_active_integration();
		$term        = get_term( (int) $term_id );
		$taxonomy    = $term instanceof WP_Term ? $term->taxonomy : '';

		if ( false === Argus_Panoptes_Data_Store::save_term_meta( $term_id, $title, $description ) ) {
			return false;
		}

		if ( empty( $integration ) || ! $term instanceof WP_Term || ! $this->integration_supports_terms( $integration, $taxonomy ) ) {
			return true;
		}

		$this->persist_term_values( (int) $term_id, $taxonomy, $integration, $title, $description );

		return true;
	}

	/**
	 * Return one taxonomy context payload for admin labels.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return array<string, string>
	 */
	public function get_taxonomy_context( $taxonomy ) {
		$taxonomy        = sanitize_key( $taxonomy );
		$taxonomy_object = $taxonomy ? get_taxonomy( $taxonomy ) : null;
		$singular_label  = $taxonomy_object && ! empty( $taxonomy_object->labels->singular_name ) ? (string) $taxonomy_object->labels->singular_name : __( 'Archive term', 'argus-seo' );
		$plural_label    = $taxonomy_object && ! empty( $taxonomy_object->labels->name ) ? (string) $taxonomy_object->labels->name : $singular_label;

		return array(
			'taxonomy'       => $taxonomy,
			'singular_label' => $singular_label,
			'plural_label'   => $plural_label,
		);
	}

	/**
	 * Return the editor post types supported by Panoptes metadata tools.
	 *
	 * @return string[]
	 */
	public function get_supported_post_types() {
		$post_types = Argus_Panoptes_Settings::get_supported_analysis_post_types();

		/**
		 * Filter the post types that should expose the Panoptes metadata panel.
		 *
		 * @param string[] $post_types Supported editor post types.
		 */
		$post_types = apply_filters( 'argus_panoptes_meta_box_post_types', $post_types );

		return array_values( array_intersect( (array) apply_filters( 'argus_seo_meta_box_post_types', $post_types ), Argus_Panoptes_Settings::get_supported_analysis_post_types() ) );
	}

	/**
	 * Return taxonomy slugs supported by native Argus SEO term tools.
	 *
	 * @return string[]
	 */
	public function get_supported_taxonomies() {
		if ( $this->is_native_mode() ) {
			return array_values( array_filter( get_taxonomies( array(), 'names' ), 'is_taxonomy_viewable' ) );
		}
		$taxonomies = array_values(
			array_filter(
				$this->get_taxonomy_hook_candidates(),
				'taxonomy_exists'
			)
		);

		/**
		 * Filter the taxonomy terms that should expose Panoptes taxonomy SEO tools.
		 *
		 * @param string[] $taxonomies Supported taxonomy slugs.
		 */
		$taxonomies = array_values( array_diff( $taxonomies, array( 'category', 'post_tag' ) ) );
		$taxonomies = apply_filters( 'argus_panoptes_meta_taxonomies', $taxonomies );

		return array_values( apply_filters( 'argus_seo_meta_taxonomies', $taxonomies ) );
	}

	/**
	 * Return taxonomy hook candidates even before the taxonomy is registered.
	 *
	 * @return string[]
	 */
	public function get_taxonomy_hook_candidates() {
		$taxonomies = array_unique(
			array_merge(
				array( 'product_cat', 'category', 'post_tag' ),
				$this->get_brand_taxonomy_candidates()
			)
		);

		/**
		 * Filter taxonomy candidates that should expose Panoptes taxonomy SEO tools.
		 *
		 * @param string[] $taxonomies Supported taxonomy hook candidates.
		 */
		$taxonomies = apply_filters( 'argus_panoptes_meta_taxonomy_candidates', $taxonomies );

		return array_values( apply_filters( 'argus_seo_meta_taxonomy_candidates', $taxonomies ) );
	}

	/**
	 * Return whether one taxonomy is currently supported by Panoptes.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public function is_supported_taxonomy( $taxonomy ) {
		return in_array( sanitize_key( $taxonomy ), $this->get_supported_taxonomies(), true );
	}

	/**
	 * Override the document title when Panoptes native metadata is active.
	 *
	 * @param string $title Current document title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		if ( ! Argus_Panoptes_Native_SEO::is_public_context() ) {
			return $title; }
		$custom = '';
		$term   = $this->get_current_supported_term_archive();
		if ( $term ) {
			$context = $this->get_term_meta_context( $term );
			$custom  = $context['title'] ?? '';
		} elseif ( Argus_Panoptes_Native_SEO::get_shop_page_id() > 0 || is_singular() || ( is_home() && ! is_front_page() ) ) {
			$context = $this->get_meta_context( $this->get_current_page_id() );
			$custom  = $context['title'] ?? '';

			// A Shop used as the homepage falls back to the homepage setting.
			if ( '' === trim( (string) $custom ) && is_front_page() && Argus_Panoptes_Native_SEO::get_shop_page_id() > 0 ) {
				$custom = (string) Argus_Panoptes_Settings::get_option( 'native_home_title' );
			}
		} elseif ( is_front_page() ) {
			$options = Argus_Panoptes_Settings::get_options();
			$custom  = $options['native_home_title'] ?? '';
		}
		$page = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ), (int) get_query_var( 'cpage' ) );
		if ( '' === trim( (string) $custom ) || self::contains_template( $custom ) ) {
			// Per-entry overrides stay highest priority; templates apply only without one.
			$templated = $this->get_templated_title( $page );
			return '' !== $templated ? $templated : $title; }
		if ( $page > 1 ) {
			/* translators: %d: page number. */
			$custom .= ' – ' . sprintf( __( 'Page %d', 'argus-seo' ), $page );
		}
		return $custom;
	}

	/**
	 * Render the saved title template for the current public context, or '' without one.
	 *
	 * Templates are rendered at output time only and are never stored as field values.
	 *
	 * @param int $page Current page number.
	 * @return string
	 */
	private function get_templated_title( $page ) {
		if ( ! class_exists( 'Argus_Panoptes_Site_Settings', false ) ) {
			return '';
		}
		$target = '';
		$name   = '';
		if ( $this->get_current_supported_term_archive() || is_category() || is_tag() || is_tax() ) {
			$target = '_taxonomy';
			$name   = single_term_title( '', false );
		} elseif ( is_post_type_archive() ) {
			$target = '_post_type_archive';
			$name   = post_type_archive_title( '', false );
		} elseif ( Argus_Panoptes_Native_SEO::get_shop_page_id() > 0 || is_singular() || ( is_home() && ! is_front_page() ) ) {
			$post   = get_post( $this->get_current_page_id() );
			$target = $post instanceof WP_Post ? $post->post_type : '';
			$name   = $post instanceof WP_Post ? get_the_title( $post ) : '';
		} elseif ( is_front_page() ) {
			$target = '_home';
			$name   = (string) get_bloginfo( 'name' );
		}
		$template = '' !== $target ? Argus_Panoptes_Site_Settings::get_title_template( $target ) : '';
		// A static front page uses the homepage pattern when one is saved.
		if ( is_front_page() && '_home' !== $target && '' !== Argus_Panoptes_Site_Settings::get_title_template( '_home' ) ) {
			$template = Argus_Panoptes_Site_Settings::get_title_template( '_home' );
		}
		if ( '' === $template ) {
			return '';
		}
		$name = html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return Argus_Panoptes_Site_Settings::render_title_template( $template, $name, $page );
	}

	/**
	 * Render the description template for the current term or post type archive, or ''.
	 *
	 * Per-term descriptions take priority; this runs only when none is saved.
	 *
	 * @return string
	 */
	public function get_archive_description_fallback() {
		if ( ! class_exists( 'Argus_Panoptes_Site_Settings', false ) || ! Argus_Panoptes_Native_SEO::is_public_context() ) {
			return '';
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$target = '_taxonomy';
			$name   = single_term_title( '', false );
			$text   = term_description();
		} elseif ( is_post_type_archive() ) {
			$target = '_post_type_archive';
			$name   = post_type_archive_title( '', false );
			$object = get_post_type_object( Argus_Panoptes_Native_SEO::get_archive_post_type() );
			$text   = $object && isset( $object->description ) ? (string) $object->description : '';
		} else {
			return '';
		}
		$template = Argus_Panoptes_Site_Settings::get_description_template( $target );
		if ( '' === $template ) {
			return '';
		}
		$name = html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// A template built around {description} would only print a stub like "Title:" without one.
		if ( false !== strpos( $template, '{description}' ) && '' === trim( $text ) ) {
			return '';
		}
		$output = Argus_Panoptes_Site_Settings::render_title_template( $template, $name, 1, $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $output, 0, self::MAX_DESCRIPTION_LENGTH ) : substr( $output, 0, self::MAX_DESCRIPTION_LENGTH );
	}

	/**
	 * Use the configured separator for WordPress default titles in standalone mode.
	 *
	 * @param string $separator Core separator.
	 * @return string
	 */
	public function filter_title_separator( $separator ) {
		if ( ! class_exists( 'Argus_Panoptes_Site_Settings', false ) || ! Argus_Panoptes_Native_SEO::is_public_context() ) {
			return $separator;
		}
		return esc_html( Argus_Panoptes_Site_Settings::get_separator() );
	}

	/**
	 * Return the post that owns the metadata of the current Shop, singular or posts page.
	 *
	 * @return int
	 */
	private function get_current_page_id() {
		$shop_page_id = Argus_Panoptes_Native_SEO::get_shop_page_id();

		if ( $shop_page_id > 0 ) {
			return $shop_page_id;
		}

		return is_singular() ? (int) get_queried_object_id() : (int) get_option( 'page_for_posts' );
	}

	/**
	 * Output a native meta description when no third-party SEO plugin is active.
	 */
	public function output_meta_description() {
		if ( ! Argus_Panoptes_Native_SEO::is_public_context() ) {
			return; }
		$description = '';
		$term        = $this->get_current_supported_term_archive();
		if ( $term ) {
			$context     = $this->get_term_meta_context( $term );
			$description = $context['description'] ?? '';
		} elseif ( Argus_Panoptes_Native_SEO::get_shop_page_id() > 0 || is_singular() || ( is_home() && ! is_front_page() ) ) {
			$context     = $this->get_meta_context( $this->get_current_page_id() );
			$description = $context['description'] ?? '';

			// A Shop used as the homepage falls back to the homepage setting.
			if ( '' === trim( (string) $description ) && is_front_page() && Argus_Panoptes_Native_SEO::get_shop_page_id() > 0 ) {
				$description = (string) Argus_Panoptes_Settings::get_option( 'native_home_description' );
			}
		} elseif ( is_front_page() ) {
			$options     = Argus_Panoptes_Settings::get_options();
			$description = $options['native_home_description'] ?? '';
		}
		if ( '' === trim( (string) $description ) || self::contains_template( $description ) ) {
			$description = $this->get_archive_description_fallback();
		}
		if ( '' !== trim( (string) $description ) && ! self::contains_template( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
	}

	/**
	 * Persist or delete one metadata value.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @param string $value    Meta value.
	 * @return bool Whether the stored value is the requested one.
	 */
	private function persist_meta_value( $post_id, $meta_key, $value ) {
		$max_length = self::MAX_TITLE_LENGTH;

		if ( false !== strpos( $meta_key, 'desc' ) ) {
			$max_length = self::MAX_DESCRIPTION_LENGTH;
		}

		$value = $this->sanitize_meta_value(
			$value,
			$max_length
		);

		// Never rewrite a provider field whose value did not change.
		if ( $value === $this->sanitize_meta_value( get_post_meta( $post_id, $meta_key, true ), $max_length ) ) {
			return true;
		}

		if ( '' === $value ) {
			return false !== delete_post_meta( $post_id, $meta_key );
		}

		return false !== update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
	}

	/**
	 * Refresh Yoast indexable values after Argus pushes new post metadata.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $title        SEO title.
	 * @param string $description  Meta description.
	 */
	private function sync_yoast_post_indexable( $post_id, $title, $description ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'yoast_indexable';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compatibility sync for Yoast indexables.
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

		if ( $table_name !== $table_exists ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$update_data   = array(
			'title'       => $title,
			'description' => $description,
		);
		$update_format = array( '%s', '%s' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name uses the current WordPress prefix and values remain prepared below.
		$indexable_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE object_id = %d AND object_type = %s",
				(int) $post_id,
				'post'
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( empty( $indexable_ids ) ) {
			return;
		}

		foreach ( $indexable_ids as $indexable_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compatibility sync for Yoast indexables.
			$wpdb->update(
				$table_name,
				$update_data,
				array( 'id' => (int) $indexable_id ),
				$update_format,
				array( '%d' )
			);
		}
	}

	/**
	 * Queue one Yoast post sync for the end of the request.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $title        SEO title.
	 * @param string $description  Meta description.
	 */
	private function queue_yoast_post_sync( $post_id, $title, $description ) {
		$this->deferred_yoast_updates[ (int) $post_id ] = array(
			'post_id'     => (int) $post_id,
			'title'       => $title,
			'description' => $description,
		);
	}

	/**
	 * Flush deferred Yoast post syncs at the end of the request.
	 */
	public function flush_deferred_yoast_updates() {
		if ( empty( $this->deferred_yoast_updates ) ) {
			return;
		}

		foreach ( $this->deferred_yoast_updates as $update ) {
			$post_id     = isset( $update['post_id'] ) ? (int) $update['post_id'] : 0;
			$title       = isset( $update['title'] ) ? (string) $update['title'] : '';
			$description = isset( $update['description'] ) ? (string) $update['description'] : '';

			if ( $post_id <= 0 ) {
				continue;
			}

			$this->persist_meta_value( $post_id, '_yoast_wpseo_title', $title );
			$this->persist_meta_value( $post_id, '_yoast_wpseo_metadesc', $description );
			$this->sync_yoast_post_indexable( $post_id, $title, $description );
		}

		$this->deferred_yoast_updates = array();
	}

	/**
	 * Sanitize metadata text without corrupting template variables.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_meta_text( $value ) {
		// sanitize_text_field() strips "%xx" pairs, which would corrupt "%%category%%".
		$value = str_replace( '%', "\u{E000}", (string) $value );
		$value = str_replace( "\u{E000}", '%', sanitize_text_field( $value ) );

		return $value;
	}

	/**
	 * Return whether a value holds provider variables that Argus cannot resolve.
	 *
	 * @param string $value Metadata value.
	 * @return bool
	 */
	public static function contains_template( $value ) {
		return 1 === preg_match( '/' . self::TEMPLATE_PATTERN . '/i', (string) $value )
			|| 1 === preg_match( '/#(?:post|page|site|separator|tax|taxonomy|author|current|archive|category|product)_[a-z_]+/', (string) $value );
	}

	/**
	 * Blank template values so an import never copies unresolved variables.
	 *
	 * @param array<string, string> $source_meta Provider metadata.
	 * @return array<string, string>
	 */
	private function without_templates( $source_meta ) {
		foreach ( array( 'seo_title', 'meta_description' ) as $field ) {
			if ( self::contains_template( $source_meta[ $field ] ) ) {
				$source_meta[ $field ] = '';
			}

			// A value that sanitizes to nothing is not importable.
			$source_meta[ $field ] = $this->sanitize_meta_value( $source_meta[ $field ], 'seo_title' === $field ? self::MAX_TITLE_LENGTH : self::MAX_DESCRIPTION_LENGTH );
		}

		return $source_meta;
	}

	/**
	 * Normalize stored SEO metadata before it reaches the database.
	 *
	 * @param string $value      Raw metadata value.
	 * @param int    $max_length Maximum stored length.
	 * @return string
	 */
	private function sanitize_meta_value( $value, $max_length ) {
		$value = self::sanitize_meta_text( $value );
		$value = preg_replace( '/\s+/u', ' ', trim( $value ) );
		$value = is_string( $value ) ? $value : '';

		if ( '' === $value ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max_length );
		}

		return substr( $value, 0, $max_length );
	}

	/**
	 * Return whether Panoptes native metadata is the active target.
	 *
	 * @return bool
	 */
	private function is_native_mode() {
		return Argus_Panoptes_SEO_Mode::is_native( $this );
	}

	/**
	 * Return the current queried term when it belongs to a supported taxonomy.
	 *
	 * @return WP_Term|null
	 */
	private function get_current_supported_term_archive() {
		if ( ! is_tax() && ! is_category() && ! is_tag() ) {
			return null;
		}

		$term = get_queried_object();

		if ( ! $term instanceof WP_Term || ! $this->is_supported_taxonomy( $term->taxonomy ) ) {
			return null;
		}

		return $term;
	}

	/**
	 * Return common product brand taxonomies used by WooCommerce ecosystems.
	 *
	 * @return string[]
	 */
	private function get_brand_taxonomy_candidates() {
		return array(
			'product_brand',
			'pwb-brand',
			'yith_product_brand',
			'berocket_brand',
			'pa_brand',
			'pa_brands',
		);
	}

	/**
	 * Sync source metadata into the Panoptes-owned store when values are present.
	 *
	 * @param int                   $post_id            Post ID.
	 * @param string                $source_title       Source SEO title.
	 * @param string                $source_description Source meta description.
	 * @param array<string, string> $stored_meta        Current stored metadata.
	 * @return array<string, string>
	 */
	private function sync_native_store_from_source( $post_id, $source_title, $source_description, $stored_meta ) {
		$stored_meta        = is_array( $stored_meta ) ? $stored_meta : Argus_Panoptes_Data_Store::get_content_meta( $post_id );
		$source_title       = $this->sanitize_meta_value( $source_title, self::MAX_TITLE_LENGTH );
		$source_description = $this->sanitize_meta_value( $source_description, self::MAX_DESCRIPTION_LENGTH );

		$merged_meta = array(
			'seo_title'        => '' !== $source_title ? $source_title : ( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ),
			'meta_description' => '' !== $source_description ? $source_description : ( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ),
		);

		if (
			( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ) === $merged_meta['seo_title'] &&
			( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ) === $merged_meta['meta_description']
		) {
			return $stored_meta;
		}

		Argus_Panoptes_Data_Store::save_content_meta(
			$post_id,
			$merged_meta['seo_title'],
			$merged_meta['meta_description']
		);

		return $merged_meta;
	}

	/**
	 * Sync source term metadata into the Panoptes-owned term store when values are present.
	 *
	 * @param int                   $term_id             Term ID.
	 * @param string                $source_title        Source SEO title.
	 * @param string                $source_description  Source meta description.
	 * @param array<string, string> $stored_meta         Current stored term metadata.
	 * @return array<string, string>
	 */
	private function sync_native_term_store_from_source( $term_id, $source_title, $source_description, $stored_meta ) {
		$term_id            = (int) $term_id;
		$stored_meta        = is_array( $stored_meta ) ? $stored_meta : Argus_Panoptes_Data_Store::get_term_meta( $term_id );
		$source_title       = $this->sanitize_meta_value( $source_title, self::MAX_TITLE_LENGTH );
		$source_description = $this->sanitize_meta_value( $source_description, self::MAX_DESCRIPTION_LENGTH );
		$merged_meta        = array(
			'seo_title'        => '' !== $source_title ? $source_title : ( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ),
			'meta_description' => '' !== $source_description ? $source_description : ( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ),
		);

		if (
			( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ) === $merged_meta['seo_title'] &&
			( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ) === $merged_meta['meta_description']
		) {
			return $stored_meta;
		}

		Argus_Panoptes_Data_Store::save_term_meta(
			$term_id,
			$merged_meta['seo_title'],
			$merged_meta['meta_description']
		);

		return $merged_meta;
	}

	/**
	 * Read one term's metadata from a supported SEO source definition.
	 *
	 * @param int                  $term_id      Term ID.
	 * @param string               $taxonomy     Taxonomy slug.
	 * @param array<string, mixed> $integration  Integration definition.
	 * @return array<string, string>
	 */
	private function get_source_meta_for_term( $term_id, $taxonomy, $integration ) {
		$term_id  = (int) $term_id;
		$taxonomy = sanitize_key( $taxonomy );

		if ( $term_id <= 0 || '' === $taxonomy || ! $this->integration_supports_terms( $integration, $taxonomy ) ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		if ( ! empty( $integration['term_storage'] ) && 'yoast_option' === $integration['term_storage'] ) {
			return $this->get_yoast_term_meta_values( $term_id, $taxonomy, $integration );
		}

		if ( ! empty( $integration['term_storage'] ) && 'tsf_array' === $integration['term_storage'] ) {
			$meta = get_term_meta( $term_id, 'autodescription-term-settings', true );
			return array(
				'seo_title'        => is_array( $meta ) && isset( $meta['doctitle'] ) ? (string) $meta['doctitle'] : '',
				'meta_description' => is_array( $meta ) && isset( $meta['description'] ) ? (string) $meta['description'] : '',
			);
		}

		$title_key       = ! empty( $integration['term_title_meta_key'] ) ? (string) $integration['term_title_meta_key'] : '';
		$description_key = ! empty( $integration['term_description_meta_key'] ) ? (string) $integration['term_description_meta_key'] : '';

		return array(
			'seo_title'        => '' !== $title_key ? trim( (string) get_term_meta( $term_id, $title_key, true ) ) : '',
			'meta_description' => '' !== $description_key ? trim( (string) get_term_meta( $term_id, $description_key, true ) ) : '',
		);
	}

	/**
	 * Persist term metadata into the active integration storage.
	 *
	 * @param int                  $term_id      Term ID.
	 * @param string               $taxonomy     Taxonomy slug.
	 * @param array<string, mixed> $integration  Integration definition.
	 * @param string               $title        SEO title.
	 * @param string               $description  Meta description.
	 */
	private function persist_term_values( $term_id, $taxonomy, $integration, $title, $description ) {
		$term_id     = (int) $term_id;
		$taxonomy    = sanitize_key( $taxonomy );
		$title       = $this->sanitize_meta_value( $title, self::MAX_TITLE_LENGTH );
		$description = $this->sanitize_meta_value( $description, self::MAX_DESCRIPTION_LENGTH );

		if ( $term_id <= 0 || '' === $taxonomy || ! $this->integration_supports_terms( $integration, $taxonomy ) ) {
			return;
		}

		if ( ! empty( $integration['term_storage'] ) && 'yoast_option' === $integration['term_storage'] ) {
			$this->persist_yoast_term_values( $term_id, $taxonomy, $integration, $title, $description );
			return;
		}

		if ( ! empty( $integration['term_storage'] ) && 'tsf_array' === $integration['term_storage'] ) {
			$meta                = get_term_meta( $term_id, 'autodescription-term-settings', true );
			$meta                = is_array( $meta ) ? $meta : array();
			$meta['doctitle']    = $title;
			$meta['description'] = $description;
			$term_api            = '\\The_SEO_Framework\\Data\\Plugin\\Term';
			if ( is_callable( array( $term_api, 'save_meta' ) ) ) {
				$term_api::save_meta( $term_id, $meta );
			} else {
				update_term_meta( $term_id, 'autodescription-term-settings', wp_slash( $meta ) );
			}
			return;
		}

		if ( ! empty( $integration['term_title_meta_key'] ) ) {
			$this->persist_term_meta_value( $term_id, (string) $integration['term_title_meta_key'], $title );
		}

		if ( ! empty( $integration['term_description_meta_key'] ) ) {
			$this->persist_term_meta_value( $term_id, (string) $integration['term_description_meta_key'], $description );
		}
	}

	/**
	 * Persist or delete one term metadata value.
	 *
	 * @param int    $term_id   Term ID.
	 * @param string $meta_key  Term meta key.
	 * @param string $value     Term meta value.
	 */
	private function persist_term_meta_value( $term_id, $meta_key, $value ) {
		$max_length = false !== strpos( $meta_key, 'desc' ) ? self::MAX_DESCRIPTION_LENGTH : self::MAX_TITLE_LENGTH;
		$value      = $this->sanitize_meta_value( $value, $max_length );

		// Never rewrite a provider field whose value did not change.
		if ( $value === $this->sanitize_meta_value( get_term_meta( $term_id, $meta_key, true ), $max_length ) ) {
			return;
		}

		if ( '' === $value ) {
			delete_term_meta( $term_id, $meta_key );
			return;
		}

		update_term_meta( $term_id, $meta_key, wp_slash( $value ) );
	}

	/**
	 * Return whether one integration can manage taxonomy term metadata for a taxonomy.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @param string               $taxonomy    Taxonomy slug.
	 * @return bool
	 */
	private function integration_supports_terms( $integration, $taxonomy ) {
		if ( 'aioseo' === $integration['key'] ) {
			return false;
		}
		$taxonomy = sanitize_key( $taxonomy );

		if ( '' === $taxonomy || ! $this->is_supported_taxonomy( $taxonomy ) ) {
			return false;
		}

		if ( ! empty( $integration['term_supported_taxonomies'] ) && is_array( $integration['term_supported_taxonomies'] ) ) {
			$supported_taxonomies = array_map( 'sanitize_key', $integration['term_supported_taxonomies'] );

			if ( ! in_array( $taxonomy, $supported_taxonomies, true ) ) {
				return false;
			}
		}

		if ( ! empty( $integration['term_storage'] ) && in_array( $integration['term_storage'], array( 'yoast_option', 'tsf_array' ), true ) ) {
			return true;
		}

		return ! empty( $integration['term_title_meta_key'] ) || ! empty( $integration['term_description_meta_key'] );
	}

	/**
	 * Read one term's Yoast metadata from the shared taxonomy option.
	 *
	 * @param int                  $term_id      Term ID.
	 * @param string               $taxonomy     Taxonomy slug.
	 * @param array<string, mixed> $integration  Integration definition.
	 * @return array<string, string>
	 */
	private function get_yoast_term_meta_values( $term_id, $taxonomy, $integration ) {
		$all_meta         = get_option( 'wpseo_taxonomy_meta', array() );
		$title_option_key = ! empty( $integration['term_title_option_key'] ) ? (string) $integration['term_title_option_key'] : 'wpseo_title';
		$desc_option_key  = ! empty( $integration['term_description_option_key'] ) ? (string) $integration['term_description_option_key'] : 'wpseo_desc';

		if ( ! is_array( $all_meta ) || empty( $all_meta[ $taxonomy ] ) || ! is_array( $all_meta[ $taxonomy ] ) ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		$term_meta = isset( $all_meta[ $taxonomy ][ $term_id ] ) && is_array( $all_meta[ $taxonomy ][ $term_id ] ) ? $all_meta[ $taxonomy ][ $term_id ] : array();

		return array(
			'seo_title'        => isset( $term_meta[ $title_option_key ] ) ? trim( (string) $term_meta[ $title_option_key ] ) : '',
			'meta_description' => isset( $term_meta[ $desc_option_key ] ) ? trim( (string) $term_meta[ $desc_option_key ] ) : '',
		);
	}

	/**
	 * Persist one term's Yoast metadata into the shared taxonomy option.
	 *
	 * @param int                  $term_id      Term ID.
	 * @param string               $taxonomy     Taxonomy slug.
	 * @param array<string, mixed> $integration  Integration definition.
	 * @param string               $title        SEO title.
	 * @param string               $description  Meta description.
	 */
	private function persist_yoast_term_values( $term_id, $taxonomy, $integration, $title, $description ) {
		$all_meta         = get_option( 'wpseo_taxonomy_meta', array() );
		$title_option_key = ! empty( $integration['term_title_option_key'] ) ? (string) $integration['term_title_option_key'] : 'wpseo_title';
		$desc_option_key  = ! empty( $integration['term_description_option_key'] ) ? (string) $integration['term_description_option_key'] : 'wpseo_desc';

		if ( ! is_array( $all_meta ) ) {
			$all_meta = array();
		}

		if ( empty( $all_meta[ $taxonomy ] ) || ! is_array( $all_meta[ $taxonomy ] ) ) {
			$all_meta[ $taxonomy ] = array();
		}

		$term_meta = isset( $all_meta[ $taxonomy ][ $term_id ] ) && is_array( $all_meta[ $taxonomy ][ $term_id ] ) ? $all_meta[ $taxonomy ][ $term_id ] : array();

		if ( '' === $title ) {
			unset( $term_meta[ $title_option_key ] );
		} else {
			$term_meta[ $title_option_key ] = $title;
		}

		if ( '' === $description ) {
			unset( $term_meta[ $desc_option_key ] );
		} else {
			$term_meta[ $desc_option_key ] = $description;
		}

		if ( empty( $term_meta ) ) {
			unset( $all_meta[ $taxonomy ][ $term_id ] );
		} else {
			$all_meta[ $taxonomy ][ $term_id ] = $term_meta;
		}

		if ( empty( $all_meta[ $taxonomy ] ) ) {
			unset( $all_meta[ $taxonomy ] );
		}

		update_option( 'wpseo_taxonomy_meta', $all_meta, false );

		// Updating the option alone leaves modern Yoast archive indexables stale.
		$watcher_class = 'Yoast\\WP\\SEO\\Integrations\\Watchers\\Indexable_Term_Watcher';
		if ( function_exists( 'YoastSEO' ) && class_exists( $watcher_class ) ) {
			$yoast = YoastSEO();
			if ( isset( $yoast->classes ) && is_callable( array( $yoast->classes, 'get' ) ) ) {
				try {
					$watcher = $yoast->classes->get( $watcher_class );
				} catch ( Throwable $error ) {
					// A version without this service must not break the verified metadata save.
					return;
				}
				if ( is_callable( array( $watcher, 'build_indexable' ) ) ) {
					$watcher->build_indexable( $term_id );
				}
			}
		}
	}

	/**
	 * Read one post's metadata from a supported SEO source definition.
	 *
	 * @param int                  $post_id      Post ID.
	 * @param array<string, mixed> $integration  Integration definition.
	 * @return array<string, string>
	 */
	private function get_source_meta_for_post( $post_id, $integration ) {
		if ( 'aioseo' === $integration['key'] ) {
			$raw = Argus_Panoptes_AIOSEO_Adapter::read( $post_id );
			return false !== $raw ? $raw : array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}
		return array(
			'seo_title'        => trim( (string) get_post_meta( $post_id, (string) $integration['title_meta_key'], true ) ),
			'meta_description' => trim( (string) get_post_meta( $post_id, (string) $integration['description_meta_key'], true ) ),
		);
	}

	/**
	 * Migrate one small batch of source metadata into the Panoptes store.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @param int                  $limit       Maximum posts to migrate.
	 * @return int
	 */
	private function migrate_integration_batch( $integration, $limit ) {
		global $wpdb;

		$limit = (int) $limit;

		if ( $limit <= 0 ) {
			return 0;
		}

		$post_types = $this->get_supported_post_types();

		if ( empty( $post_types ) ) {
			return 0;
		}

		if ( 'aioseo' === $integration['key'] ) {
			$count = 0;
			foreach ( Argus_Panoptes_AIOSEO_Adapter::import_candidates( $post_types, $limit, $this->import_cursor ) as $id ) {
				$stored = Argus_Panoptes_Data_Store::get_content_meta( $id );
				if ( ! empty( $wpdb->last_error ) ) {
					Argus_Panoptes_AIOSEO_Adapter::mark_import_error();
					break;
				}
				$raw = Argus_Panoptes_AIOSEO_Adapter::read( $id );
				if ( false === $raw ) {
					Argus_Panoptes_AIOSEO_Adapter::mark_import_error();
					break;
				}
				$merged = $this->sync_native_store_from_source( $id, '' === $stored['seo_title'] ? $raw['seo_title'] : '', '' === $stored['meta_description'] ? $raw['meta_description'] : '', $stored );
				if ( $merged !== $stored ) {
					$write_failed = ! empty( $wpdb->last_error );
					if ( $write_failed || Argus_Panoptes_Data_Store::get_content_meta( $id ) !== $merged ) {
						Argus_Panoptes_AIOSEO_Adapter::mark_import_error();
						break;
					}
					++$count;
				}
				$this->import_cursor = max( $this->import_cursor, (int) $id );
			}
			return $count;
		}
		$content_meta_table = Argus_Panoptes_Data_Store::get_content_meta_table_name();
		$post_type_sql      = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$query              = "
			SELECT p.ID
			FROM {$wpdb->posts} AS p
			LEFT JOIN {$content_meta_table} AS cm ON cm.post_id = p.ID
			WHERE p.post_type IN ({$post_type_sql})
				AND p.ID > %d
				AND p.post_status NOT IN ('auto-draft', 'trash')
				AND (
					EXISTS (
						SELECT 1
						FROM {$wpdb->postmeta} AS pm_title
						WHERE pm_title.post_id = p.ID
							AND pm_title.meta_key = %s
							AND pm_title.meta_value <> ''
							AND pm_title.meta_value NOT REGEXP %s
					)
					OR EXISTS (
						SELECT 1
						FROM {$wpdb->postmeta} AS pm_desc
						WHERE pm_desc.post_id = p.ID
							AND pm_desc.meta_key = %s
							AND pm_desc.meta_value <> ''
							AND pm_desc.meta_value NOT REGEXP %s
					)
				)
				AND (
					cm.post_id IS NULL
					OR (
						cm.seo_title = ''
						AND EXISTS (
							SELECT 1
							FROM {$wpdb->postmeta} AS pm_title_missing
							WHERE pm_title_missing.post_id = p.ID
								AND pm_title_missing.meta_key = %s
								AND pm_title_missing.meta_value <> ''
								AND pm_title_missing.meta_value NOT REGEXP %s
						)
					)
					OR (
						cm.meta_description = ''
						AND EXISTS (
							SELECT 1
							FROM {$wpdb->postmeta} AS pm_desc_missing
							WHERE pm_desc_missing.post_id = p.ID
								AND pm_desc_missing.meta_key = %s
								AND pm_desc_missing.meta_value <> ''
								AND pm_desc_missing.meta_value NOT REGEXP %s
						)
					)
				)
			ORDER BY p.ID ASC
			LIMIT %d
		";
		$params             = array_merge(
			$post_types,
			array(
				$this->import_cursor,
				(string) $integration['title_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['description_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['title_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['description_meta_key'],
				self::TEMPLATE_PATTERN,
				$limit,
			)
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared immediately before execution.
		$candidate_ids  = $wpdb->get_col( $wpdb->prepare( $query, $params ) );
		$migrated_total = 0;

		if ( ! empty( $wpdb->last_error ) ) {
			$this->import_failed = true;
			return 0;
		}

		foreach ( $candidate_ids as $candidate_id ) {
			$post_id     = (int) $candidate_id;
			$stored_meta = Argus_Panoptes_Data_Store::get_content_meta( $post_id );

			// An unreadable row must not be mistaken for an empty one and replaced.
			if ( ! empty( $wpdb->last_error ) ) {
				$this->import_failed = true;
				break;
			}

			$source_meta = $this->without_templates( $this->get_source_meta_for_post( $post_id, $integration ) );
			$merged_meta = $this->sync_native_store_from_source(
				$post_id,
				( '' === strval( $stored_meta['seo_title'] ?? '' ) ) ? $source_meta['seo_title'] : '',
				( '' === strval( $stored_meta['meta_description'] ?? '' ) ) ? $source_meta['meta_description'] : '',
				$stored_meta
			);

			if (
				( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ) !== $merged_meta['seo_title'] ||
				( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ) !== $merged_meta['meta_description']
			) {
				if ( Argus_Panoptes_Data_Store::get_content_meta( $post_id ) !== $merged_meta ) {
					$this->import_failed = true;
					break;
				}

				++$migrated_total;
			}

			$this->import_cursor = max( $this->import_cursor, $post_id );
		}

		return $migrated_total;
	}

	/**
	 * Migrate one small batch of term metadata into the Panoptes term store.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @param int                  $limit       Maximum terms to migrate.
	 * @return int
	 */
	private function migrate_integration_term_batch( $integration, $limit ) {
		global $wpdb;

		$limit          = (int) $limit;
		$migrated_total = 0;

		if ( $limit <= 0 ) {
			return 0;
		}

		foreach ( $this->get_supported_term_candidates() as $term ) {
			if ( $migrated_total >= $limit || ! $term instanceof WP_Term ) {
				break;
			}

			if ( ! $this->integration_supports_terms( $integration, $term->taxonomy ) ) {
				continue;
			}

			$stored_meta = Argus_Panoptes_Data_Store::get_term_meta( $term->term_id );

			// An unreadable row must not be mistaken for an empty one.
			if ( ! empty( $wpdb->last_error ) ) {
				$this->import_failed = true;
				break;
			}

			$source_meta = $this->without_templates( $this->get_source_meta_for_term( $term->term_id, $term->taxonomy, $integration ) );

			if (
				'' === $source_meta['seo_title'] &&
				'' === $source_meta['meta_description']
			) {
				continue;
			}

			if (
				'' !== ( isset( $stored_meta['seo_title'] ) ? trim( (string) $stored_meta['seo_title'] ) : '' ) &&
				'' !== ( isset( $stored_meta['meta_description'] ) ? trim( (string) $stored_meta['meta_description'] ) : '' )
			) {
				continue;
			}

			$merged_meta = $this->sync_native_term_store_from_source(
				$term->term_id,
				( '' === strval( $stored_meta['seo_title'] ?? '' ) ) ? $source_meta['seo_title'] : '',
				( '' === strval( $stored_meta['meta_description'] ?? '' ) ) ? $source_meta['meta_description'] : '',
				$stored_meta
			);

			if (
				( isset( $stored_meta['seo_title'] ) ? (string) $stored_meta['seo_title'] : '' ) !== $merged_meta['seo_title'] ||
				( isset( $stored_meta['meta_description'] ) ? (string) $stored_meta['meta_description'] : '' ) !== $merged_meta['meta_description']
			) {
				if ( Argus_Panoptes_Data_Store::get_term_meta( $term->term_id ) !== $merged_meta ) {
					$this->import_failed = true;
					break;
				}

				++$migrated_total;
			}
		}

		return $migrated_total;
	}

	/**
	 * Count how many posts still have importable metadata for one source.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @return int
	 */
	private function get_import_candidate_count( $integration ) {
		global $wpdb;

		$post_types = $this->get_supported_post_types();

		if ( empty( $post_types ) ) {
			return 0;
		}

		if ( 'aioseo' === $integration['key'] ) {
			return Argus_Panoptes_AIOSEO_Adapter::import_candidates( $post_types, 0, $this->import_cursor );
		}
		$content_meta_table = Argus_Panoptes_Data_Store::get_content_meta_table_name();
		$post_type_sql      = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$query              = "
			SELECT COUNT(1)
			FROM {$wpdb->posts} AS p
			LEFT JOIN {$content_meta_table} AS cm ON cm.post_id = p.ID
			WHERE p.post_type IN ({$post_type_sql})
				AND p.ID > %d
				AND p.post_status NOT IN ('auto-draft', 'trash')
				AND (
					EXISTS (
						SELECT 1
						FROM {$wpdb->postmeta} AS pm_title
						WHERE pm_title.post_id = p.ID
							AND pm_title.meta_key = %s
							AND pm_title.meta_value <> ''
							AND pm_title.meta_value NOT REGEXP %s
					)
					OR EXISTS (
						SELECT 1
						FROM {$wpdb->postmeta} AS pm_desc
						WHERE pm_desc.post_id = p.ID
							AND pm_desc.meta_key = %s
							AND pm_desc.meta_value <> ''
							AND pm_desc.meta_value NOT REGEXP %s
					)
				)
				AND (
					cm.post_id IS NULL
					OR (
						cm.seo_title = ''
						AND EXISTS (
							SELECT 1
							FROM {$wpdb->postmeta} AS pm_title_missing
							WHERE pm_title_missing.post_id = p.ID
								AND pm_title_missing.meta_key = %s
								AND pm_title_missing.meta_value <> ''
								AND pm_title_missing.meta_value NOT REGEXP %s
						)
					)
					OR (
						cm.meta_description = ''
						AND EXISTS (
							SELECT 1
							FROM {$wpdb->postmeta} AS pm_desc_missing
							WHERE pm_desc_missing.post_id = p.ID
								AND pm_desc_missing.meta_key = %s
								AND pm_desc_missing.meta_value <> ''
								AND pm_desc_missing.meta_value NOT REGEXP %s
						)
					)
				)
		";
		$params             = array_merge(
			$post_types,
			array(
				$this->import_cursor,
				(string) $integration['title_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['description_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['title_meta_key'],
				self::TEMPLATE_PATTERN,
				(string) $integration['description_meta_key'],
				self::TEMPLATE_PATTERN,
			)
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query is prepared immediately before execution.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $query, $params ) );

		// A failed count reads as zero, which would report a finished import.
		if ( ! empty( $wpdb->last_error ) ) {
			$this->import_failed = true;
		}

		return $total;
	}

	/**
	 * Count how many taxonomy terms still have importable metadata for one source.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @return int
	 */
	private function get_import_term_candidate_count( $integration ) {
		global $wpdb;

		$total = 0;

		foreach ( $this->get_supported_term_candidates() as $term ) {
			if ( ! $term instanceof WP_Term || ! $this->integration_supports_terms( $integration, $term->taxonomy ) ) {
				continue;
			}

			$stored_meta = Argus_Panoptes_Data_Store::get_term_meta( $term->term_id );

			// An unreadable row must not be mistaken for an empty one.
			if ( ! empty( $wpdb->last_error ) ) {
				$this->import_failed = true;
				break;
			}

			$source_meta = $this->without_templates( $this->get_source_meta_for_term( $term->term_id, $term->taxonomy, $integration ) );

			if (
				( '' === ( isset( $stored_meta['seo_title'] ) ? trim( (string) $stored_meta['seo_title'] ) : '' ) && '' !== $source_meta['seo_title'] ) ||
				( '' === ( isset( $stored_meta['meta_description'] ) ? trim( (string) $stored_meta['meta_description'] ) : '' ) && '' !== $source_meta['meta_description'] )
			) {
				++$total;
			}
		}

		return $total;
	}

	/**
	 * Return supported term candidates in a stable order for batch sync operations.
	 *
	 * @return WP_Term[]
	 */
	private function get_supported_term_candidates() {
		$terms = array();

		foreach ( $this->get_supported_taxonomies() as $taxonomy ) {
			$taxonomy_terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'term_id',
					'order'      => 'ASC',
				)
			);

			if ( is_wp_error( $taxonomy_terms ) || empty( $taxonomy_terms ) ) {
				continue;
			}

			foreach ( $taxonomy_terms as $taxonomy_term ) {
				if ( $taxonomy_term instanceof WP_Term ) {
					$terms[] = $taxonomy_term;
				}
			}
		}

		return $terms;
	}

	/**
	 * Return one integration definition by key.
	 *
	 * @param string $integration_key Integration key.
	 * @return array<string, mixed>
	 */
	private function get_integration_by_key( $integration_key ) {
		$integration_key = sanitize_key( $integration_key );

		foreach ( $this->get_integrations() as $integration ) {
			if ( isset( $integration['key'] ) && $integration_key === $integration['key'] ) {
				return $integration;
			}
		}

		return array();
	}

	/**
	 * Build a short progress message for the manual import wizard.
	 *
	 * @param array<string, mixed> $integration Integration definition.
	 * @param int                  $total_found Total detected importable posts.
	 * @param int                  $processed   Imported or synchronized posts so far.
	 * @param int                  $remaining   Posts still waiting to import.
	 * @param int                  $imported_now Posts imported in this batch.
	 * @param bool                 $is_complete Whether the import is complete.
	 * @return string
	 */
	private function get_import_progress_message( $integration, $total_found, $processed, $remaining, $imported_now, $is_complete ) {
		if ( $total_found <= 0 ) {
			return sprintf(
				/* translators: %s: source label. */
				__( 'Panoptes did not find any metadata to import from %s.', 'argus-seo' ),
				isset( $integration['label'] ) ? (string) $integration['label'] : __( 'the selected source', 'argus-seo' )
			);
		}

		if ( $is_complete ) {
			return sprintf(
				/* translators: 1: processed posts, 2: source label. */
				__( 'Import complete. Panoptes synchronized %1$d entries from %2$s.', 'argus-seo' ),
				$processed,
				isset( $integration['label'] ) ? (string) $integration['label'] : __( 'the selected source', 'argus-seo' )
			);
		}

		return sprintf(
			/* translators: 1: processed posts, 2: total posts, 3: current batch size, 4: remaining posts. */
			__( 'Imported %1$d of %2$d entries so far. This batch synced %3$d entries, with %4$d still remaining.', 'argus-seo' ),
			$processed,
			$total_found,
			$imported_now,
			$remaining
		);
	}

	/**
	 * Return the filterable integration definitions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_integrations() {
		$integrations = array(
			array(
				'key'                  => 'aioseo',
				'label'                => 'All in One SEO',
				'detector'             => 'is_aioseo_active',
				'title_meta_key'       => '',
				'description_meta_key' => '',
			),
			array(
				'key'                         => 'yoast',
				'label'                       => __( 'Yoast SEO', 'argus-seo' ),
				'title_meta_key'              => '_yoast_wpseo_title',
				'description_meta_key'        => '_yoast_wpseo_metadesc',
				'term_storage'                => 'yoast_option',
				'term_title_option_key'       => 'wpseo_title',
				'term_description_option_key' => 'wpseo_desc',
				'detector'                    => 'is_yoast_active',
			),
			array(
				'key'                       => 'rank_math',
				'label'                     => __( 'Rank Math SEO', 'argus-seo' ),
				'title_meta_key'            => 'rank_math_title',
				'description_meta_key'      => 'rank_math_description',
				'term_title_meta_key'       => 'rank_math_title',
				'term_description_meta_key' => 'rank_math_description',
				'detector'                  => 'is_rank_math_active',
			),

			array(
				'key'                       => 'seopress',
				'label'                     => __( 'SEOPress', 'argus-seo' ),
				'title_meta_key'            => '_seopress_titles_title',
				'description_meta_key'      => '_seopress_titles_desc',
				'term_title_meta_key'       => '_seopress_titles_title',
				'term_description_meta_key' => '_seopress_titles_desc',
				'detector'                  => 'is_seopress_active',
			),
			array(
				'key'                  => 'the_seo_framework',
				'label'                => __( 'The SEO Framework', 'argus-seo' ),
				'title_meta_key'       => '_genesis_title',
				'description_meta_key' => '_genesis_description',
				'term_storage'         => 'tsf_array',
				'detector'             => 'is_the_seo_framework_active',
			),
		);

		/**
		 * Filter supported SEO plugin integrations.
		 *
		 * @param array<int, array<string, mixed>> $integrations Integration definitions in priority order.
		 */
		$integrations = apply_filters( 'argus_panoptes_seo_integrations', $integrations );

		return apply_filters( 'argus_seo_seo_integrations', $integrations );
	}

	/**
	 * Return the native fallback integration definition.
	 *
	 * @return array<string, mixed>
	 */
	private function get_native_integration() {
		return array(
			'key'                  => 'argus_native',
			'label'                => __( 'Argus SEO Native Meta', 'argus-seo' ),
			'title_meta_key'       => self::META_TITLE_KEY,
			'description_meta_key' => self::META_DESCRIPTION_KEY,
			'is_native'            => true,
		);
	}

	/**
	 * Detect Yoast SEO.
	 *
	 * @return bool
	 */
	private function is_yoast_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Meta' );
	}

	/**
	 * Detect Rank Math.
	 *
	 * @return bool
	 */
	private function is_rank_math_active() {
		return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) || class_exists( 'RankMath\\Helper' );
	}

	/**
	 * Detect All in One SEO.
	 *
	 * @return bool
	 */
	private function is_aioseo_active() {
		return defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) || class_exists( 'AIOSEO\\Plugin\\Common\\Main' );
	}

	/**
	 * Detect SEOPress.
	 *
	 * @return bool
	 */
	private function is_seopress_active() {
		return defined( 'SEOPRESS_VERSION' ) || function_exists( 'seopress_get_service' );
	}

	/**
	 * Detect The SEO Framework.
	 *
	 * @return bool
	 */
	private function is_the_seo_framework_active() {
		return function_exists( 'tsf' ) || class_exists( 'The_SEO_Framework\\Load' );
	}
}
