<?php
/**
 * AI provider connection tests.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate saved provider credentials with lightweight test requests.
 */
final class Argus_Panoptes_AI_Connections {

	/**
	 * User-scoped transient prefix for connection test notices.
	 */
	private const NOTICE_TRANSIENT_PREFIX = 'argus_panoptes_ai_test_notice_';

	/**
	 * Notice lifetime in seconds.
	 */
	private const NOTICE_TTL = 300;

	/**
	 * Register connection hooks.
	 */
	public function register() {
		add_action( 'admin_post_argus_panoptes_test_ai_connection', array( $this, 'handle_test_request' ) );
	}

	/**
	 * Handle a provider test request.
	 */
	public function handle_test_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to test Panoptes AI connections.', 'argus-seo' ) );
		}

		check_admin_referer( 'argus_panoptes_test_ai_connection' );

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$result   = $this->test_provider( $provider );

		Argus_Panoptes_Settings::update_connection_status( $provider, $result );
		$this->log_test_result( $provider, $result );
		$this->store_notice( $provider, $result );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'argus-seo-settings',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Return the last connection notice for the current user.
	 *
	 * @return array<string, mixed>
	 */
	public function get_notice() {
		$transient_key = $this->get_notice_transient_key();
		$notice        = get_transient( $transient_key );

		if ( ! is_array( $notice ) ) {
			return array();
		}

		delete_transient( $transient_key );

		return $notice;
	}

	/**
	 * Test one provider using the saved API key and selected model.
	 *
	 * @param string $provider Provider slug.
	 * @return array<string, mixed>
	 */
	private function test_provider( $provider ) {
		$options       = Argus_Panoptes_Settings::get_options();
		$provider_data = Argus_Panoptes_AI_Registry::get_provider( $provider );

		if ( empty( $provider_data ) ) {
			return $this->build_result( $provider, '', false, __( 'Unknown AI provider.', 'argus-seo' ) );
		}

		$model_key = Argus_Panoptes_Settings::get_selected_model_for_provider( $provider, $options );
		if ( ! Argus_Panoptes_AI_Registry::is_model_available( $provider, $model_key ) ) {
			return $this->build_result( $provider, $model_key, false, __( 'The selected model is retired or unknown. Choose and save a supported model before testing. No request was sent.', 'argus-seo' ) );
		}
		$model   = Argus_Panoptes_AI_Registry::get_model( $provider, $model_key );
		$api_key = Argus_Panoptes_Settings::get_provider_api_key( $provider, $options );

		if ( Argus_Panoptes_AI_Registry::provider_requires_api_key( $provider ) && '' === $api_key ) {
			return $this->build_result( $provider, $model_key, false, __( 'No API key is saved for this provider yet.', 'argus-seo' ) );
		}

		switch ( $provider ) {
			case 'chatgpt':
				return $this->test_openai( $api_key, $model );
			case 'gemini':
				return $this->test_gemini( $api_key, $model );
			case 'claude':
				return $this->test_claude( $api_key, $model );
			default:
				return $this->build_result( $provider, $model_key, false, __( 'Unsupported AI provider.', 'argus-seo' ) );
		}
	}

	/**
	 * Test OpenAI using a minimal Responses API call.
	 *
	 * @param string               $api_key API key.
	 * @param array<string, mixed> $model   Model metadata.
	 * @return array<string, mixed>
	 */
	private function test_openai( $api_key, $model ) {
		$response = wp_remote_post(
			'https://api.openai.com/v1/responses',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'             => $model['model_id'],
						'input'             => 'Respond with OK.',
						'max_output_tokens' => 16,
					)
				),
			)
		);

		return $this->normalize_response( 'chatgpt', $model['model_id'], $response );
	}

	/**
	 * Test Gemini using a minimal generateContent call.
	 *
	 * @param string               $api_key API key.
	 * @param array<string, mixed> $model   Model metadata.
	 * @return array<string, mixed>
	 */
	private function test_gemini( $api_key, $model ) {
		$response = wp_remote_post(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model['model_id'] ) . ':generateContent',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'contents'         => array(
							array(
								'parts' => array(
									array(
										'text' => 'Respond with OK.',
									),
								),
							),
						),
						'generationConfig' => array(
							'maxOutputTokens' => 16,
						),
					)
				),
			)
		);

		return $this->normalize_response( 'gemini', $model['model_id'], $response );
	}

	/**
	 * Test Claude using a minimal Messages API call.
	 *
	 * @param string               $api_key API key.
	 * @param array<string, mixed> $model   Model metadata.
	 * @return array<string, mixed>
	 */
	private function test_claude( $api_key, $model ) {
		$response = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'timeout' => 20,
				'headers' => array(
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
					'Content-Type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => $model['model_id'],
						'max_tokens' => 16,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => 'Respond with OK.',
							),
						),
					)
				),
			)
		);

		return $this->normalize_response( 'claude', $model['model_id'], $response );
	}

	/**
	 * Convert a remote response into a persisted status payload.
	 *
	 * @param string                        $provider Provider slug.
	 * @param string                        $model    Model identifier.
	 * @param array<string, mixed>|WP_Error $response HTTP response.
	 * @return array<string, mixed>
	 */
	private function normalize_response( $provider, $model, $response ) {
		// Never persist provider or transport text: it may echo credentials or payloads.
		if ( is_wp_error( $response ) ) {
			return $this->build_result( $provider, $model, false, __( 'Connection failed. Check network access and provider availability, then retry.', 'argus-seo' ) );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$data        = json_decode( wp_remote_retrieve_body( $response ), true );
		$valid_body  = is_array( $data ) && ! isset( $data['error'] ) && (
			( 'chatgpt' === $provider && ! empty( $data['output'] ) && is_array( $data['output'] ) ) ||
			( 'gemini' === $provider && ! empty( $data['candidates'] ) && is_array( $data['candidates'] ) ) ||
			( 'claude' === $provider && ! empty( $data['content'] ) && is_array( $data['content'] ) )
		);
		if ( $status_code >= 200 && $status_code < 300 && $valid_body ) {
			return $this->build_result( $provider, $model, true, __( 'Connection test passed successfully.', 'argus-seo' ) );
		}
		if ( 401 === $status_code || 403 === $status_code ) {
			$message = __( 'Provider authentication or access was denied. Check the saved key and model permissions.', 'argus-seo' );
		} elseif ( 429 === $status_code ) {
			$message = __( 'Provider rate or quota limit reached. Check usage and billing before retrying.', 'argus-seo' );
		} elseif ( $status_code >= 500 ) {
			$message = __( 'The provider is temporarily unavailable. Retry later.', 'argus-seo' );
		} else {
			$message = __( 'The provider returned an invalid or unexpected response. Check the selected model and provider configuration.', 'argus-seo' );
		}
		return $this->build_result( $provider, $model, false, $message );
	}

	/**
	 * Build a normalized status result.
	 *
	 * @param string $provider Provider slug.
	 * @param string $model    Model identifier.
	 * @param bool   $success  Whether the test passed.
	 * @param string $message  Status message.
	 * @return array<string, mixed>
	 */
	private function build_result( $provider, $model, $success, $message ) {
		return array(
			'provider'  => $provider,
			'model'     => $model,
			'status'    => $success ? 'success' : 'error',
			'success'   => $success,
			'message'   => $message,
			'tested_at' => time(),
		);
	}

	/**
	 * Persist a local admin log for one provider test.
	 *
	 * @param string               $provider Provider slug.
	 * @param array<string, mixed> $result   Test result.
	 */
	private function log_test_result( $provider, $result ) {
		$provider_label = Argus_Panoptes_AI_Registry::get_provider_label( $provider );
		$message        = ! empty( $result['success'] )
			? sprintf(
				/* translators: %s: provider label. */
				__( 'Panoptes AI connection test passed for %s.', 'argus-seo' ),
				$provider_label
			)
			: sprintf(
				/* translators: %s: provider label. */
				__( 'Panoptes AI connection test failed for %s.', 'argus-seo' ),
				$provider_label
			);

		$context = array(
			'provider' => $provider,
			'model'    => isset( $result['model'] ) ? (string) $result['model'] : '',
			'status'   => isset( $result['status'] ) ? (string) $result['status'] : '',
			'message'  => isset( $result['message'] ) ? (string) $result['message'] : '',
		);

		if ( ! empty( $result['success'] ) ) {
			Argus_Panoptes_Logger::info( 'ai', 'connection_test_passed', $message, $context );
			return;
		}

		if ( isset( $result['status'] ) && 'inactive' === $result['status'] ) {
			Argus_Panoptes_Logger::warning( 'ai', 'connection_test_unavailable', $message, $context );
			return;
		}

		Argus_Panoptes_Logger::error( 'ai', 'connection_test_failed', $message, $context );
	}

	/**
	 * Persist one user-scoped admin notice after a test request.
	 *
	 * @param string               $provider Provider slug.
	 * @param array<string, mixed> $result   Test result.
	 */
	private function store_notice( $provider, $result ) {
		set_transient(
			$this->get_notice_transient_key(),
			array(
				'provider' => sanitize_key( $provider ),
				'status'   => sanitize_key( isset( $result['status'] ) ? (string) $result['status'] : '' ),
				'success'  => ! empty( $result['success'] ),
				'message'  => sanitize_text_field( isset( $result['message'] ) ? (string) $result['message'] : '' ),
			),
			self::NOTICE_TTL
		);
	}

	/**
	 * Return the current user-scoped notice transient key.
	 *
	 * @return string
	 */
	private function get_notice_transient_key() {
		return self::NOTICE_TRANSIENT_PREFIX . get_current_user_id();
	}
}
