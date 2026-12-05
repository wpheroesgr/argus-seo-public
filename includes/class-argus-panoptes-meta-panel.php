<?php
/**
 * Editor metadata panel services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render and persist the Panoptes metadata panel on supported edit screens.
 */
final class Argus_Panoptes_Meta_Panel {

	/**
	 * Nonce action for the metadata panel.
	 */
	private const NONCE_ACTION = 'argus_panoptes_save_meta_panel';

	/**
	 * AJAX action that applies one suggestion from the block editor.
	 */
	private const APPLY_ACTION = 'argus_panoptes_apply_suggestion';

	/**
	 * Site analyzer instance.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * SEO integration instance.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Cache compatibility instance.
	 *
	 * @var Argus_Panoptes_Cache_Compatibility
	 */
	private $cache_compatibility;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_Site_Analyzer       $site_analyzer       Site analyzer.
	 * @param Argus_Panoptes_SEO_Integrations    $seo_integrations    SEO integrations.
	 * @param Argus_Panoptes_Cache_Compatibility $cache_compatibility Cache compatibility.
	 */
	public function __construct( $site_analyzer, $seo_integrations, $cache_compatibility ) {
		$this->site_analyzer       = $site_analyzer;
		$this->seo_integrations    = $seo_integrations;
		$this->cache_compatibility = $cache_compatibility;
	}

	/**
	 * Register metadata panel hooks.
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 999, 2 );
		add_action( 'wp_ajax_' . self::APPLY_ACTION, array( $this, 'handle_apply_request' ) );
	}

	/**
	 * Return data for the block editor script.
	 *
	 * @return array<string, string>
	 */
	public static function get_script_data() {
		return array(
			'action'  => self::APPLY_ACTION,
			'nonce'   => wp_create_nonce( self::APPLY_ACTION ),
			'filled'  => __( 'Suggestion added. Update the post to save it.', 'argus-seo' ),
			'applied' => __( 'Suggestion saved to the SEO plugin. Reload the editor before updating the post, so an older value is not saved over it.', 'argus-seo' ),
			'error'   => __( 'The suggestion could not be applied.', 'argus-seo' ),
		);
	}

	/**
	 * Apply one suggestion to the active SEO plugin from the block editor.
	 */
	public function handle_apply_request() {
		check_ajax_referer( self::APPLY_ACTION, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$field   = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$post    = $post_id > 0 ? get_post( $post_id ) : null;

		if (
			! $post instanceof WP_Post
			|| ! in_array( $field, array( 'title', 'description' ), true )
			|| ! in_array( $post->post_type, $this->seo_integrations->get_supported_post_types(), true )
			|| ! current_user_can( 'edit_post', $post_id )
		) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to apply this suggestion.', 'argus-seo' ) ), 403 );
		}

		$meta_context = $this->seo_integrations->get_meta_context( $post_id );

		// AIOSEO applies only through Suggestions, and native values save with the post.
		if ( ! $this->seo_integrations->supports_metadata_operations() || ! empty( $meta_context['unsupported'] ) || ! empty( $meta_context['is_native'] ) || 'aioseo' === $meta_context['integration_key'] ) {
			wp_send_json_error( array( 'message' => __( 'The active SEO plugin does not support this action.', 'argus-seo' ) ), 409 );
		}

		$recommendations = $this->site_analyzer->get_meta_recommendations_for_post( $post_id );
		$value           = isset( $recommendations[ $field ]['text'] ) ? (string) $recommendations[ $field ]['text'] : '';

		if ( '' === $value ) {
			wp_send_json_error( array( 'message' => __( 'There is no suggestion to apply.', 'argus-seo' ) ), 404 );
		}

		$title       = 'title' === $field ? $value : (string) $meta_context['title'];
		$description = 'description' === $field ? $value : (string) $meta_context['description'];

		if ( false === $this->seo_integrations->update_meta( $post_id, $title, $description ) ) {
			wp_send_json_error( array( 'message' => __( 'The suggestion could not be applied.', 'argus-seo' ) ), 500 );
		}

		$this->cache_compatibility->purge_post( $post_id );
		Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, 'applied', array( $field ) );

		Argus_Panoptes_Logger::info(
			'activity',
			'meta_panel_saved',
			__( 'Panoptes saved SEO metadata from the editor panel.', 'argus-seo' ),
			array(
				'post_id'     => $post_id,
				'field'       => $field,
				'integration' => (string) $meta_context['integration_label'],
			)
		);

		wp_send_json_success(
			array(
				'value'       => $value,
				'integration' => (string) $meta_context['integration_key'],
			)
		);
	}

	/**
	 * Register the metadata panel on supported post types.
	 */
	public function register_meta_boxes() {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return;
		}
		foreach ( $this->seo_integrations->get_supported_post_types() as $post_type ) {
			add_meta_box(
				'argus-panoptes-meta-panel',
				__( 'Panoptes Assistant', 'argus-seo' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Render the metadata panel.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_meta_box( $post ) {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return;
		}
		$meta_context              = $this->seo_integrations->get_meta_context( $post->ID );
		$recommendations           = $this->site_analyzer->get_meta_recommendations_for_post( $post->ID );
		$title_review              = $this->site_analyzer->describe_provider_meta_field( 'title', $meta_context );
		$description_review        = $this->site_analyzer->describe_provider_meta_field( 'description', $meta_context );
		$is_assistant_mode         = empty( $meta_context['is_native'] );
		$detected_integrations     = $this->seo_integrations->get_detected_integrations();
		$has_multiple_integrations = count( $detected_integrations ) > 1;
		$can_apply_title           = ! empty( $recommendations['title']['text'] ) && trim( (string) $recommendations['title']['text'] ) !== trim( (string) $meta_context['title'] );
		$can_apply_description     = ! empty( $recommendations['description']['text'] ) && trim( (string) $recommendations['description']['text'] ) !== trim( (string) $meta_context['description'] );

		$matches_title       = ! $can_apply_title;
		$matches_description = ! $can_apply_description;
		$cannot_apply_note   = __( 'This suggestion cannot be applied while the SEO provider is unsupported.', 'argus-seo' );

		if ( empty( $meta_context['unsupported'] ) ) {
			$cannot_apply_note = __( 'Apply this suggestion from the Argus SEO Suggestions screen. It is listed there after a scan.', 'argus-seo' );
		}

		if ( 'aioseo' === $meta_context['integration_key'] || ! empty( $meta_context['unsupported'] ) ) {
			$can_apply_title       = false;
			$can_apply_description = false;
		}

		// Suggestions are built only for public content; see get_meta_recommendations_for_post().
		$missing_suggestion_note = 'publish' !== $post->post_status || '' !== (string) $post->post_password
			? __( 'Suggestions appear after the entry is published without a password.', 'argus-seo' )
			: __( 'No suggestion is available for this entry.', 'argus-seo' );

		wp_nonce_field( self::NONCE_ACTION . ':' . $post->ID, 'argus_panoptes_meta_panel_nonce' );

		require ARGUS_PANOPTES_PATH . 'admin/views/meta-box.php';
	}

	/**
	 * Save panel metadata.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( ! in_array( $post->post_type, $this->seo_integrations->get_supported_post_types(), true ) ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// The nonce belongs to one post, so a nested save of another post cannot reuse this form.
		if ( ! isset( $_POST['argus_panoptes_meta_panel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['argus_panoptes_meta_panel_nonce'] ) ), self::NONCE_ACTION . ':' . $post_id ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// AIOSEO editor payloads can overwrite a separate patch later in the same save.
		// Apply through the dedicated Suggestions request, never the editor save cycle.
		$active = $this->seo_integrations->get_active_integration();
		if ( ! empty( $active['key'] ) && 'aioseo' === $active['key'] ) {
			return;
		}
		$current_meta       = $this->seo_integrations->get_meta_context( $post_id );
		$target_integration = isset( $_POST['argus_panoptes_meta_target'] ) ? sanitize_key( wp_unslash( $_POST['argus_panoptes_meta_target'] ) ) : '';
		$current_target     = isset( $current_meta['integration_key'] ) ? sanitize_key( $current_meta['integration_key'] ) : '';

		// The form was rendered for another SEO target; its fields do not describe the current one.
		if ( $target_integration !== $current_target ) {
			return;
		}

		$recommendations    = $this->site_analyzer->get_meta_recommendations_for_post( $post_id );
		$is_native_target   = ! empty( $current_meta['is_native'] );
		$seo_title          = isset( $current_meta['title'] ) ? (string) $current_meta['title'] : '';
		$seo_description    = isset( $current_meta['description'] ) ? (string) $current_meta['description'] : '';
		$apply_action       = isset( $_POST['argus_panoptes_apply_action'] ) ? sanitize_key( wp_unslash( $_POST['argus_panoptes_apply_action'] ) ) : '';
		$legacy_apply_title = ! empty( $_POST['argus_panoptes_apply_suggested_title'] );
		$legacy_apply_desc  = ! empty( $_POST['argus_panoptes_apply_suggested_description'] );
		$apply_title        = in_array( $apply_action, array( 'title', 'both' ), true ) || $legacy_apply_title;
		$apply_description  = in_array( $apply_action, array( 'description', 'both' ), true ) || $legacy_apply_desc;

		if ( $is_native_target ) {
			$seo_title       = isset( $_POST['argus_panoptes_seo_title'] ) ? Argus_Panoptes_SEO_Integrations::sanitize_meta_text( wp_unslash( $_POST['argus_panoptes_seo_title'] ) ) : $seo_title; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_meta_text() wraps sanitize_text_field().
			$seo_description = isset( $_POST['argus_panoptes_seo_description'] ) ? Argus_Panoptes_SEO_Integrations::sanitize_meta_text( wp_unslash( $_POST['argus_panoptes_seo_description'] ) ) : $seo_description; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_meta_text() wraps sanitize_text_field().
		}

		// The block editor fills the native inputs instead of submitting an apply button.
		if ( $is_native_target ) {
			$apply_title       = $apply_title || ( $seo_title !== (string) $current_meta['title'] && isset( $recommendations['title']['text'] ) && $seo_title === (string) $recommendations['title']['text'] );
			$apply_description = $apply_description || ( $seo_description !== (string) $current_meta['description'] && isset( $recommendations['description']['text'] ) && $seo_description === (string) $recommendations['description']['text'] );
		}

		if ( $apply_title && ! empty( $recommendations['title']['text'] ) ) {
			$seo_title = $recommendations['title']['text'];
		}

		if ( $apply_description && ! empty( $recommendations['description']['text'] ) ) {
			$seo_description = $recommendations['description']['text'];
		}

		$current_title       = isset( $current_meta['title'] ) ? (string) $current_meta['title'] : '';
		$current_description = isset( $current_meta['description'] ) ? (string) $current_meta['description'] : '';
		$has_changes         = $seo_title !== $current_title || $seo_description !== $current_description || $apply_title || $apply_description;

		if ( ! $has_changes ) {
			return;
		}

		if ( ! empty( $target_integration ) && ( $apply_title || $apply_description ) ) {
			$this->seo_integrations->prime_post_request_for_integration( $target_integration, $seo_title, $seo_description );
		}

		if ( false === $this->seo_integrations->update_meta( $post_id, $seo_title, $seo_description, $target_integration ) ) {
			Argus_Panoptes_Logger::warning(
				'activity',
				'meta_panel_save_failed',
				__( 'Panoptes could not save SEO metadata from the editor panel.', 'argus-seo' ),
				array( 'post_id' => $post_id )
			);
			return;
		}
		$purged_layers = $this->cache_compatibility->purge_post( $post_id );

		if ( $apply_title && ! empty( $recommendations['title']['text'] ) ) {
			Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, 'applied', array( 'title' ) );
		}

		if ( $apply_description && ! empty( $recommendations['description']['text'] ) ) {
			Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, 'applied', array( 'description' ) );
		}

		Argus_Panoptes_Logger::info(
			'activity',
			'meta_panel_saved',
			__( 'Panoptes saved SEO metadata from the editor panel.', 'argus-seo' ),
			array(
				'post_id'                       => $post_id,
				'post_type'                     => $post->post_type,
				'integration'                   => isset( $current_meta['integration_label'] ) ? (string) $current_meta['integration_label'] : '',
				'title_length'                  => function_exists( 'mb_strlen' ) ? mb_strlen( $seo_title ) : strlen( $seo_title ),
				'description_length'            => function_exists( 'mb_strlen' ) ? mb_strlen( $seo_description ) : strlen( $seo_description ),
				'applied_suggested_title'       => $apply_title,
				'applied_suggested_description' => $apply_description,
				'cache_layers'                  => $purged_layers,
			)
		);
	}
}
