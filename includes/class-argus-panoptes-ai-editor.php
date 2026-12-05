<?php
/**
 * Explicit saved-page AI review and guarded per-field application.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep editor review tickets separate from the bulk suggestion queue. */
final class Argus_Panoptes_AI_Editor {
	const ACTION = 'argus_panoptes_ai_editor';

	/** Register the authenticated endpoint and saved-page panel. */
	public function register() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_panel' ) );
	}

	/** Register only on the explicitly supported AI content types. */
	public function register_panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( array_intersect( array( 'page', 'post', 'product' ), Argus_Panoptes_Settings::get_supported_analysis_post_types() ) as $type ) {
			add_meta_box( 'argus-ai-editor', __( 'Argus AI — saved page', 'argus-seo' ), array( $this, 'render_panel' ), $type, 'normal' );
		}
	}

	/**
	 * Render controls without running AI or modifying content.
	 *
	 * @param WP_Post $post Editor post.
	 */
	public function render_panel( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		require ARGUS_PANOPTES_PATH . 'admin/views/ai-editor.php';
	}

	/** Validate nonce before routing; service methods recheck capabilities/state. */
	public function handle_request() {
		check_ajax_referer( self::ACTION, 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$step    = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$ticket  = isset( $_POST['ticket'] ) ? sanitize_key( wp_unslash( $_POST['ticket'] ) ) : '';
		$task    = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$field   = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		if ( 'preview' === $step ) {
			$result = $this->preview( $post_id, $task );
		} elseif ( 'run' === $step ) {
			$result = $this->run( $post_id, $ticket, isset( $_POST['consent'] ) && '1' === $_POST['consent'] );
		} elseif ( 'apply' === $step ) {
			$result = $this->apply( $post_id, $ticket, $field );
		} else {
			$result = new WP_Error( 'invalid_step', __( 'Unknown AI action.', 'argus-seo' ) );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				409
			);
		}
		wp_send_json_success( $result );
	}

	/**
	 * Read fresh saved public content and its compatible SEO context.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error
	 */
	private function state( $post_id ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'forbidden', __( 'An administrator with permission to edit this page is required.', 'argus-seo' ) );
		}
		clean_post_cache( $post_id );
		Argus_Panoptes_Data_Store::refresh_settings();
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password || ! in_array( $post->post_type, array_intersect( array( 'page', 'post', 'product' ), Argus_Panoptes_Settings::get_supported_analysis_post_types() ), true ) ) {
			return new WP_Error( 'ineligible', __( 'Save and publish an unprotected supported page before requesting AI.', 'argus-seo' ) );
		}
		$meta = ( new Argus_Panoptes_SEO_Integrations() )->get_meta_context( $post_id );
		if ( ! empty( $meta['unsupported'] ) ) {
			return new WP_Error( 'unsupported', __( 'The current SEO target does not support this operation.', 'argus-seo' ) );
		}
		$post_meta = get_post_meta( $post_id );
		// Heartbeat refreshes the edit lock independently of saved content. The AI cache is derived output.
		unset( $post_meta['_edit_lock'], $post_meta['_argus_panoptes_ai_review_cache'] );
		$signature = hash( 'sha256', wp_json_encode( array( $post, $meta, $post_meta, Argus_Panoptes_Settings::get_options() ) ) );
		return array(
			'post'      => $post,
			'meta'      => $meta,
			'signature' => $signature,
		);
	}

	/**
	 * Store an expiring ticket scoped to the current user and post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data Ticket data, never credentials or the raw source payload.
	 * @return string
	 */
	private function ticket( $post_id, $data ) {
		$id = str_replace( '-', '', wp_generate_uuid4() );
		set_transient( $this->key( $post_id, $id ), $data, 15 * MINUTE_IN_SECONDS );
		return $id;
	}

	/**
	 * Return a user-bound transient key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $id Random ticket ID.
	 * @return string
	 */
	private function key( $post_id, $id ) {
		return 'argus_ai_editor_' . get_current_user_id() . '_' . (int) $post_id . '_' . $id;
	}

	/**
	 * Build the exact evidence preview without HTTP or an execution permit.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $task Review or metadata.
	 * @return array|WP_Error
	 */
	public function preview( $post_id, $task ) {
		if ( ! in_array( $task, array( 'review', 'metadata' ), true ) ) {
			return new WP_Error( 'invalid_task', __( 'Choose a page review or metadata suggestions.', 'argus-seo' ) );
		}
		$state = $this->state( $post_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$analyst = new Argus_Panoptes_AI_Content_Analyst();
		$payload = $analyst->preview_post( $state['post'], $task );
		if ( ! $payload || ! $analyst->is_enabled() ) {
			return new WP_Error( 'configuration_required', __( 'Enable AI and explicitly save a provider, model and personal key in Argus Settings first.', 'argus-seo' ) );
		}
		$options  = Argus_Panoptes_Settings::get_options();
		$provider = $options['ai_provider_route'];
		return array(
			'ticket'   => $this->ticket(
				$post_id,
				array(
					'signature' => $state['signature'],
					'task'      => $task,
					'source'    => hash( 'sha256', wp_json_encode( $payload ) ),
					'stage'     => 'preview',
				)
			),
			'payload'  => $payload,
			'provider' => $provider,
			'model'    => $options[ 'ai_model_' . $provider ] ?? '',
		);
	}

	/**
	 * Verify the saved snapshot before using an expiring ticket.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $ticket Ticket ID.
	 * @param string $stage Expected stage.
	 * @return array|WP_Error
	 */
	private function checked_ticket( $post_id, $ticket, $stage ) {
		$state = $this->state( $post_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$data = get_transient( $this->key( $post_id, $ticket ) );
		if ( ! is_array( $data ) || ( $data['stage'] ?? '' ) !== $stage || ! hash_equals( $data['signature'], $state['signature'] ) ) {
			return new WP_Error( 'stale_review', __( 'This review expired or the saved page, metadata or settings changed. Reload the editor and request a new review.', 'argus-seo' ) );
		}
		return array(
			'state' => $state,
			'data'  => $data,
		);
	}

	/**
	 * Execute at most one outbound attempt with explicit consent and the site lease.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $ticket Preview ticket ID.
	 * @param bool   $consent Explicit request consent.
	 * @return array|WP_Error
	 */
	public function run( $post_id, $ticket, $consent ) {
		$checked = $this->checked_ticket( $post_id, $ticket, 'preview' );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$guard = Argus_Panoptes_AI_Execution_Guard::acquire( true === $consent, 'manual', 1 );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$checked = $this->checked_ticket( $post_id, $ticket, 'preview' );
		if ( is_wp_error( $checked ) ) {
			$guard->release();
			return $checked;
		}
		delete_transient( $this->key( $post_id, $ticket ) );
		$analyst = new Argus_Panoptes_AI_Content_Analyst();
		try {
			$result = $analyst->analyze_post(
				$checked['state']['post'],
				array(
					'type'  => 'editor',
					'label' => 'Saved page',
				),
				array(
					'editor_task'           => $checked['data']['task'],
					'expected_payload_hash' => $checked['data']['source'] ?? '',
				),
				$guard
			);
		} finally {
			$guard->release();
		}
		if ( ! $result ) {
			return new WP_Error( 'review_failed', __( 'No valid AI review was returned. No metadata was applied. Check the saved provider/model/key and try a fresh preview.', 'argus-seo' ) );
		}
		// Reject saved source/configuration drift even after the analyst returns.
		$state = $this->state( $post_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( ! hash_equals( $checked['state']['signature'], $state['signature'] ) ) {
			return new WP_Error( 'input_changed', __( 'Saved inputs changed during this review. Request a fresh preview.', 'argus-seo' ) );
		}
		return array(
			'ticket' => $this->ticket(
				$post_id,
				array(
					'stage'     => 'result',
					'signature' => $state['signature'],
					'result'    => $result,
				)
			),
			'review' => $result,
			'before' => $state['meta'],
			'usage'  => array(
				'attempts' => $guard->get_attempts(),
				'cached'   => 'cache_hit' === $analyst->get_last_error(),
				'provider' => $result['provider'],
				'model'    => $result['model'],
			),
		);
	}

	/**
	 * Apply only one server-stored field after checking current saved state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $ticket Result ticket ID.
	 * @param string $field Title or description.
	 * @return array|WP_Error
	 */
	public function apply( $post_id, $ticket, $field ) {
		$guard = Argus_Panoptes_AI_Execution_Guard::acquire( true, 'manual', 1 );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		try {
			return $this->apply_owned( $post_id, $ticket, $field );
		} finally {
			$guard->release();
		}
	}

	/**
	 * Apply while owning the site lease, serializing other Argus AI editor requests.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $ticket Result ticket ID.
	 * @param string $field Title or description.
	 * @return array|WP_Error
	 */
	private function apply_owned( $post_id, $ticket, $field ) {
		if ( ! in_array( $field, array( 'title', 'description' ), true ) ) {
			return new WP_Error( 'invalid_field', __( 'Choose one metadata field.', 'argus-seo' ) );
		}
		$checked = $this->checked_ticket( $post_id, $ticket, 'result' );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$meta   = $checked['state']['meta'];
		$result = $checked['data']['result'];
		$value  = $result['suggestions'][ $field ] ?? '';
		if ( '' === $value ) {
			return new WP_Error( 'no_edit', __( 'There is no proposed edit for this field.', 'argus-seo' ) );
		}
		// AIOSEO requires its separate save/reload workflow to avoid stale editor payloads.
		if ( 'aioseo' === $meta['integration_key'] ) {
			return new WP_Error( 'unsupported_editor_apply', __( 'Use the separate Suggestions workflow for AIOSEO and reload its editor after applying.', 'argus-seo' ) );
		}
		delete_transient( $this->key( $post_id, $ticket ) );
		$meta[ $field ] = $value;
		$seo            = new Argus_Panoptes_SEO_Integrations();
		if ( ! $seo->update_meta( $post_id, $meta['title'], $meta['description'] ) ) {
			return new WP_Error( 'save_failed', __( 'Metadata could not be fully saved. Reload and verify the current values before retrying.', 'argus-seo' ) );
		}
		( new Argus_Panoptes_Cache_Compatibility() )->purge_post( $post_id );
		$result['suggestions'][ $field ] = '';
		$state                           = $this->state( $post_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		return array(
			'value'  => $value,
			'ticket' => $this->ticket(
				$post_id,
				array(
					'stage'     => 'result',
					'signature' => $state['signature'],
					'result'    => $result,
				)
			),
		);
	}
}
