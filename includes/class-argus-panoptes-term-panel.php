<?php
/**
 * Product taxonomy SEO term panel services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render and persist Argus SEO metadata fields for supported product taxonomies.
 */
final class Argus_Panoptes_Term_Panel {

	/**
	 * Nonce action for taxonomy SEO fields.
	 */
	private const NONCE_ACTION = 'argus_panoptes_save_term_panel';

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
	 * Taxonomies already bound by this panel instance.
	 *
	 * @var array<string, bool>
	 */
	private $bound_taxonomies = array();

	/**
	 * Whether this request already saved the submitted new term.
	 *
	 * @var bool
	 */
	private $created_term_saved = false;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_Site_Analyzer    $site_analyzer    Site analyzer.
	 * @param Argus_Panoptes_SEO_Integrations $seo_integrations SEO integrations.
	 */
	public function __construct( $site_analyzer, $seo_integrations ) {
		$this->site_analyzer    = $site_analyzer;
		$this->seo_integrations = $seo_integrations;
	}

	/**
	 * Register taxonomy form hooks.
	 */
	public function register() {
		foreach ( $this->seo_integrations->get_taxonomy_hook_candidates() as $taxonomy ) {
			$this->bind_taxonomy( $taxonomy );
		}
		add_action( 'init', array( $this, 'register_current_taxonomies' ), 100 );
	}

	/** Bind late public native taxonomies without expanding provider adapter scope. */
	public function register_current_taxonomies() {
		if ( ! Argus_Panoptes_SEO_Mode::is_native( $this->seo_integrations ) ) {
			return;
		}
		foreach ( $this->seo_integrations->get_supported_taxonomies() as $taxonomy ) {
			if ( is_taxonomy_viewable( $taxonomy ) ) {
				$this->bind_taxonomy( $taxonomy );
			}
		}
	}

	/**
	 * Bind one taxonomy once. Rendering/saving still rechecks current ownership.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 */
	private function bind_taxonomy( $taxonomy ) {
		$taxonomy = sanitize_key( $taxonomy );
		if ( '' === $taxonomy || isset( $this->bound_taxonomies[ $taxonomy ] ) ) {
			return;
		}
		$this->bound_taxonomies[ $taxonomy ] = true;
		add_action( "{$taxonomy}_add_form_fields", array( $this, 'render_add_fields' ) );
		add_action( "{$taxonomy}_edit_form_fields", array( $this, 'render_edit_fields' ), 10, 2 );
		add_action( "created_{$taxonomy}", array( $this, 'save_term_fields' ), 10, 2 );
		add_action( "edited_{$taxonomy}", array( $this, 'save_term_fields' ), 10, 2 );
	}

	/**
	 * Render fields on the add taxonomy term screen.
	 *
	 * @param string $taxonomy Current taxonomy slug.
	 */
	public function render_add_fields( $taxonomy = '' ) {
		if ( ! $this->seo_integrations->supports_term_metadata_operations() ) {
			return;
		}
		$taxonomy = sanitize_key( $taxonomy );

		if ( ! $this->seo_integrations->is_supported_taxonomy( $taxonomy ) ) {
			return;
		}

		$taxonomy_context         = $this->seo_integrations->get_taxonomy_context( $taxonomy );
		$nonce_action             = self::get_nonce_action( $taxonomy, 0 );
		$term                     = null;
		$is_edit_screen           = false;
		$meta_context             = $this->seo_integrations->get_term_meta_context( 0, $taxonomy );
		$recommendations          = array();
		$title_review             = $this->site_analyzer->describe_meta_field_value( 'title', '' );
		$description_review       = $this->site_analyzer->describe_meta_field_value( 'description', '' );
		$can_apply_title          = false;
		$can_apply_description    = false;
		$active_integration       = $this->seo_integrations->get_active_integration();
		$has_external_seo         = ! empty( $active_integration );
		$active_integration_label = $has_external_seo && ! empty( $active_integration['label'] ) ? (string) $active_integration['label'] : '';

		require ARGUS_PANOPTES_PATH . 'admin/views/term-seo-fields.php';
	}

	/**
	 * Render fields on the edit taxonomy term screen.
	 *
	 * @param WP_Term $term     Current term object.
	 * @param string  $taxonomy Current taxonomy slug.
	 */
	public function render_edit_fields( $term, $taxonomy ) {
		if ( ! $this->seo_integrations->supports_term_metadata_operations() ) {
			return;
		}
		$taxonomy = sanitize_key( $taxonomy );

		if ( ! $term instanceof WP_Term || ! $this->seo_integrations->is_supported_taxonomy( $taxonomy ) ) {
			return;
		}

		$taxonomy_context         = $this->seo_integrations->get_taxonomy_context( $taxonomy );
		$nonce_action             = self::get_nonce_action( $taxonomy, (int) $term->term_id );
		$is_edit_screen           = true;
		$meta_context             = $this->seo_integrations->get_term_meta_context( $term, $taxonomy );
		$recommendations          = $this->site_analyzer->get_meta_recommendations_for_term( $term );
		$title_review             = $this->site_analyzer->describe_meta_field_value( 'title', isset( $meta_context['title'] ) ? $meta_context['title'] : '' );
		$description_review       = $this->site_analyzer->describe_meta_field_value( 'description', isset( $meta_context['description'] ) ? $meta_context['description'] : '' );
		$can_apply_title          = ! empty( $recommendations['title']['text'] ) && trim( (string) $recommendations['title']['text'] ) !== trim( (string) $meta_context['title'] );
		$can_apply_description    = ! empty( $recommendations['description']['text'] ) && trim( (string) $recommendations['description']['text'] ) !== trim( (string) $meta_context['description'] );
		$active_integration       = $this->seo_integrations->get_active_integration();
		$has_external_seo         = ! empty( $active_integration );
		$active_integration_label = $has_external_seo && ! empty( $active_integration['label'] ) ? (string) $active_integration['label'] : '';

		require ARGUS_PANOPTES_PATH . 'admin/views/term-seo-fields.php';
	}

	/**
	 * Save term metadata fields.
	 *
	 * @param int $term_id          Term ID.
	 * @param int $tt_id            Term taxonomy ID.
	 */
	public function save_term_fields( $term_id, $tt_id ) {
		if ( ! $this->seo_integrations->supports_term_metadata_operations() ) {
			return;
		}
		unset( $tt_id );

		$term = get_term( (int) $term_id );

		if ( ! $term instanceof WP_Term || ! $this->seo_integrations->is_supported_taxonomy( $term->taxonomy ) ) {
			return;
		}

		$is_new = doing_action( 'created_' . $term->taxonomy );

		// Terms created by other plugins while the submitted term is being inserted are not this form's term.
		if ( $is_new && ( $this->created_term_saved || doing_action( 'create_term' ) || doing_action( 'create_' . $term->taxonomy ) || doing_action( 'created_term' ) ) ) {
			return;
		}

		// The nonce belongs to one term, so a nested save of another term cannot reuse this form.
		$nonce_action = $is_new ? self::get_nonce_action( $term->taxonomy, 0 ) : self::get_nonce_action( $term->taxonomy, (int) $term_id );

		if ( ! isset( $_POST['argus_panoptes_term_panel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['argus_panoptes_term_panel_nonce'] ) ), $nonce_action ) ) {
			return;
		}

		if ( ! $this->current_user_can_manage_taxonomy_terms( $term->taxonomy ) ) {
			return;
		}

		if ( $is_new ) {
			$this->created_term_saved = true;
		}

		$current     = $this->seo_integrations->get_term_meta_context( $term, $term->taxonomy );
		$title       = $this->get_changed_field( 'argus_panoptes_term_seo_title' );
		$description = $this->get_changed_field( 'argus_panoptes_term_seo_description' );

		// Untouched fields keep the stored value, which the SEO plugin may have just updated.
		if ( null === $title && null === $description ) {
			return;
		}

		$title       = null === $title ? (string) $current['title'] : $title;
		$description = null === $description ? (string) $current['description'] : $description;

		if ( false === $this->seo_integrations->update_term_meta( $term_id, $title, $description ) ) {
			Argus_Panoptes_Logger::warning(
				'activity',
				'taxonomy_meta_save_failed',
				__( 'Panoptes could not save SEO metadata for a taxonomy term.', 'argus-seo' ),
				array( 'term_id' => (int) $term_id )
			);
			return;
		}

		Argus_Panoptes_Logger::info(
			'activity',
			'taxonomy_meta_saved',
			__( 'Panoptes saved SEO metadata for a supported taxonomy term.', 'argus-seo' ),
			array(
				'term_id'            => (int) $term_id,
				'taxonomy'           => $term->taxonomy,
				'title_length'       => function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title ),
				'description_length' => function_exists( 'mb_strlen' ) ? mb_strlen( $description ) : strlen( $description ),
			)
		);
	}

	/**
	 * Return the nonce action for one term, or for the add form of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $term_id  Term ID, or 0 for the add form.
	 * @return string
	 */
	private static function get_nonce_action( $taxonomy, $term_id ) {
		return self::NONCE_ACTION . ':' . ( $term_id > 0 ? 'term:' . $term_id : 'add:' . sanitize_key( $taxonomy ) );
	}

	/**
	 * Return a submitted field only when it differs from the value the form was rendered with.
	 *
	 * @param string $field Field name.
	 * @return string|null
	 */
	private function get_changed_field( $field ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_term_fields() verifies the nonce; sanitize_meta_text() wraps sanitize_text_field().
		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) {
			return null;
		}

		$value    = Argus_Panoptes_SEO_Integrations::sanitize_meta_text( wp_unslash( $_POST[ $field ] ) );
		$original = isset( $_POST[ $field . '_original' ] ) && is_string( $_POST[ $field . '_original' ] ) ? Argus_Panoptes_SEO_Integrations::sanitize_meta_text( wp_unslash( $_POST[ $field . '_original' ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return $value === $original ? null : $value;
	}

	/**
	 * Return whether the current user can manage taxonomy terms.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	private function current_user_can_manage_taxonomy_terms( $taxonomy ) {
		$taxonomy = get_taxonomy( $taxonomy );

		if ( $taxonomy && ! empty( $taxonomy->cap->manage_terms ) ) {
			return current_user_can( $taxonomy->cap->manage_terms );
		}

		return current_user_can( 'manage_categories' );
	}
}
