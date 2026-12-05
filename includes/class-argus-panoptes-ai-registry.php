<?php
/**
 * AI provider and model registry.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry for Panoptes AI providers and model metadata.
 */
final class Argus_Panoptes_AI_Registry {

	/**
	 * Return all supported providers.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_providers() {
		return array(
			'chatgpt' => array(
				'label'             => __( 'ChatGPT / OpenAI', 'argus-seo' ),
				'short_label'       => __( 'OpenAI', 'argus-seo' ),
				'key_option'        => 'openai_api_key',
				'model_option'      => 'ai_model_chatgpt',
				'default_model'     => 'gpt-5-mini',
				'endpoint_label'    => 'https://api.openai.com/v1/responses',
				'test_action_label' => __( 'Test OpenAI connection', 'argus-seo' ),
				'planner_bias'      => 'balanced',
				'recommended_tasks' => array( 'site_audit', 'meta_generation', 'product_rewrite' ),
				'requires_api_key'  => true,
				'managed_service'   => false,
				'available_in'      => array( 'free', 'paid' ),
				'description'       => __( 'Bring your own OpenAI API key and let Panoptes use your preferred OpenAI model.', 'argus-seo' ),
			),
			'gemini'  => array(
				'label'             => __( 'Gemini / Google', 'argus-seo' ),
				'short_label'       => __( 'Gemini', 'argus-seo' ),
				'key_option'        => 'gemini_api_key',
				'model_option'      => 'ai_model_gemini',
				'default_model'     => 'gemini-2.5-flash-lite',
				'endpoint_label'    => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent',
				'test_action_label' => __( 'Test Gemini connection', 'argus-seo' ),
				'planner_bias'      => 'long_context',
				'recommended_tasks' => array( 'site_audit', 'bulk_analysis', 'catalog_analysis' ),
				'requires_api_key'  => true,
				'managed_service'   => false,
				'available_in'      => array( 'free', 'paid' ),
				'description'       => __( 'Bring your own Google AI key when you want Gemini context window headroom.', 'argus-seo' ),
			),
			'claude'  => array(
				'label'             => __( 'Claude / Anthropic', 'argus-seo' ),
				'short_label'       => __( 'Claude', 'argus-seo' ),
				'key_option'        => 'claude_api_key',
				'model_option'      => 'ai_model_claude',
				'default_model'     => 'claude-sonnet-4-6',
				'endpoint_label'    => 'https://api.anthropic.com/v1/messages',
				'test_action_label' => __( 'Test Claude connection', 'argus-seo' ),
				'planner_bias'      => 'editorial',
				'recommended_tasks' => array( 'premium_rewrite', 'content_review', 'product_rewrite' ),
				'requires_api_key'  => true,
				'managed_service'   => false,
				'available_in'      => array( 'free', 'paid' ),
				'description'       => __( 'Bring your own Anthropic key when you want Claude-style editorial refinement.', 'argus-seo' ),
			),
		);
	}

	/**
	 * Return all supported models grouped by provider.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function get_models() {
		$models = array(
			'chatgpt' => array(
				'gpt-4.1'      => array(
					'label'         => 'GPT-4.1',
					'model_id'      => 'gpt-4.1',
					'input_limit'   => 1000000,
					'output_limit'  => 32768,
					'input_price'   => 2.00,
					'output_price'  => 8.00,
					'quality_score' => 8,
					'cost_score'    => 7,
					'task_bias'     => 'balanced',
				),
				'gpt-4.1-mini' => array(
					'label'         => 'GPT-4.1 mini',
					'model_id'      => 'gpt-4.1-mini',
					'input_limit'   => 1000000,
					'output_limit'  => 32768,
					'input_price'   => 0.40,
					'output_price'  => 1.60,
					'quality_score' => 7,
					'cost_score'    => 9,
					'task_bias'     => 'economy',
				),
				'gpt-5.2'      => array(
					'label'         => 'GPT-5.2',
					'model_id'      => 'gpt-5.2',
					'input_limit'   => 400000,
					'output_limit'  => 128000,
					'input_price'   => 1.75,
					'output_price'  => 14.00,
					'quality_score' => 9,
					'cost_score'    => 6,
					'task_bias'     => 'premium',
				),
				'gpt-5-mini'   => array(
					'label'         => 'GPT-5 mini',
					'model_id'      => 'gpt-5-mini',
					'input_limit'   => 400000,
					'output_limit'  => 128000,
					'input_price'   => 0.25,
					'output_price'  => 2.00,
					'quality_score' => 7,
					'cost_score'    => 10,
					'task_bias'     => 'economy',
				),
				'gpt-5-nano'   => array(
					'label'         => 'GPT-5 nano',
					'model_id'      => 'gpt-5-nano',
					'input_limit'   => 400000,
					'output_limit'  => 64000,
					'input_price'   => 0.08,
					'output_price'  => 0.40,
					'quality_score' => 5,
					'cost_score'    => 10,
					'task_bias'     => 'economy',
				),
			),
			'gemini'  => array(
				'gemini-2.0-flash'      => array(
					'label'         => 'Gemini 2.0 Flash',
					'model_id'      => 'gemini-2.0-flash',
					'input_limit'   => 1048576,
					'output_limit'  => 8192,
					'input_price'   => 0.20,
					'output_price'  => 0.80,
					'quality_score' => 7,
					'cost_score'    => 9,
					'task_bias'     => 'economy',
				),
				'gemini-2.0-flash-lite' => array(
					'label'         => 'Gemini 2.0 Flash-Lite',
					'model_id'      => 'gemini-2.0-flash-lite',
					'input_limit'   => 1048576,
					'output_limit'  => 8192,
					'input_price'   => 0.08,
					'output_price'  => 0.30,
					'quality_score' => 5,
					'cost_score'    => 10,
					'task_bias'     => 'economy',
				),
				'gemini-2.5-pro'        => array(
					'label'         => 'Gemini 2.5 Pro',
					'model_id'      => 'gemini-2.5-pro',
					'input_limit'   => 1048576,
					'output_limit'  => 65536,
					'input_price'   => 1.25,
					'output_price'  => 10.00,
					'quality_score' => 9,
					'cost_score'    => 5,
					'task_bias'     => 'premium',
				),
				'gemini-2.5-flash'      => array(
					'label'         => 'Gemini 2.5 Flash',
					'model_id'      => 'gemini-2.5-flash',
					'input_limit'   => 1048576,
					'output_limit'  => 65536,
					'input_price'   => 0.30,
					'output_price'  => 2.50,
					'quality_score' => 8,
					'cost_score'    => 9,
					'task_bias'     => 'balanced',
				),
				'gemini-2.5-flash-lite' => array(
					'label'         => 'Gemini 2.5 Flash-Lite',
					'model_id'      => 'gemini-2.5-flash-lite',
					'input_limit'   => 1048576,
					'output_limit'  => 65536,
					'input_price'   => 0.10,
					'output_price'  => 0.40,
					'quality_score' => 6,
					'cost_score'    => 10,
					'task_bias'     => 'economy',
				),
			),
			'claude'  => array(
				'claude-3-7-sonnet-20250219' => array(
					'label'         => 'Claude Sonnet 3.7',
					'model_id'      => 'claude-3-7-sonnet-20250219',
					'input_limit'   => 200000,
					'output_limit'  => 64000,
					'input_price'   => 3.00,
					'output_price'  => 15.00,
					'quality_score' => 8,
					'cost_score'    => 5,
					'task_bias'     => 'balanced',
				),
				'claude-3-5-sonnet-20241022' => array(
					'label'         => 'Claude Sonnet 3.5',
					'model_id'      => 'claude-3-5-sonnet-20241022',
					'input_limit'   => 200000,
					'output_limit'  => 8192,
					'input_price'   => 3.00,
					'output_price'  => 15.00,
					'quality_score' => 8,
					'cost_score'    => 5,
					'task_bias'     => 'balanced',
				),
				'claude-sonnet-4-20250514'   => array(
					'label'         => 'Claude Sonnet 4',
					'model_id'      => 'claude-sonnet-4-20250514',
					'input_limit'   => 200000,
					'output_limit'  => 64000,
					'input_price'   => 3.00,
					'output_price'  => 15.00,
					'quality_score' => 9,
					'cost_score'    => 5,
					'task_bias'     => 'premium',
				),
				'claude-3-5-haiku-20241022'  => array(
					'label'         => 'Claude Haiku 3.5',
					'model_id'      => 'claude-3-5-haiku-20241022',
					'input_limit'   => 200000,
					'output_limit'  => 8192,
					'input_price'   => 0.80,
					'output_price'  => 4.00,
					'quality_score' => 6,
					'cost_score'    => 7,
					'task_bias'     => 'economy',
				),
				'claude-opus-4-20250514'     => array(
					'label'         => 'Claude Opus 4',
					'model_id'      => 'claude-opus-4-20250514',
					'input_limit'   => 200000,
					'output_limit'  => 32000,
					'input_price'   => 15.00,
					'output_price'  => 75.00,
					'quality_score' => 10,
					'cost_score'    => 2,
					'task_bias'     => 'premium',
				),
			),
		);
		// Lifecycle snapshot verified against provider documentation on 2026-11-17.
		// Keep legacy IDs so an existing explicit choice is never silently replaced.
		foreach ( $models['claude'] as &$model ) {
			$model['status'] = 'retired';
		}
		unset( $model );
		$models['claude']['claude-sonnet-4-6'] = array(
			'label'         => 'Claude Sonnet 4.6',
			'model_id'      => 'claude-sonnet-4-6',
			'input_limit'   => 1000000,
			'output_limit'  => 128000,
			'input_price'   => 3.00,
			'output_price'  => 15.00,
			'quality_score' => 9,
			'cost_score'    => 5,
			'task_bias'     => 'premium',
		);
		foreach ( array( 'gemini-2.0-flash', 'gemini-2.0-flash-lite' ) as $model_id ) {
			$models['gemini'][ $model_id ]['status'] = 'retired';
		}
		foreach ( array( 'gemini-2.5-pro', 'gemini-2.5-flash' ) as $model_id ) {
			$models['gemini'][ $model_id ]['status'] = 'deprecated';
		}
		return $models;
	}

	/**
	 * Local lifecycle gate, not proof of account entitlement or API availability.
	 *
	 * @param string $provider Provider slug.
	 * @param string $model_id Explicit saved model ID.
	 * @return bool
	 */
	public static function is_model_available( $provider, $model_id ) {
		$model = '' !== $model_id ? self::get_model( $provider, $model_id ) : array();
		return ! empty( $model ) && 'retired' !== ( $model['status'] ?? '' );
	}

	/**
	 * Return the output token limit of one content review.
	 *
	 * Reasoning models count reasoning tokens toward the limit, so a low one can leave no answer.
	 *
	 * @param string $model_id Model identifier.
	 * @return int
	 */
	public static function get_review_output_limit( $model_id ) {
		$is_openai_reasoning = 1 === preg_match( '/^(?:gpt-5|o[1-9])/', $model_id ) && false === strpos( $model_id, '-chat' );
		$is_gemini_thinking  = 1 === preg_match( '/^gemini-(?:2\.5-(?:pro|flash)$|[3-9])/', $model_id );

		return $is_openai_reasoning || $is_gemini_thinking ? 4096 : 2400;
	}

	/**
	 * Return model choices for one provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $selected Existing saved selection to preserve.
	 * @return array<string, string>
	 */
	public static function get_model_choices( $provider, $selected = '' ) {
		$choices = array();
		$models  = self::get_models();

		if ( ! isset( $models[ $provider ] ) ) {
			return $choices;
		}

		foreach ( $models[ $provider ] as $model_key => $model ) {
			$choices[ $model_key ] = $model['label'];
			if ( ! empty( $model['status'] ) ) {
				$choices[ $model_key ] .= 'retired' === $model['status']
					? __( ' (retired; choose another model)', 'argus-seo' )
					: __( ' (deprecated; provider access/routing may change)', 'argus-seo' );
			}
		}

		if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
			$choices[ $selected ] = $selected . __( ' (unknown; choose a supported model)', 'argus-seo' );
		}

		return $choices;
	}

	/**
	 * Return a provider definition.
	 *
	 * @param string $provider Provider slug.
	 * @return array<string, mixed>
	 */
	public static function get_provider( $provider ) {
		$providers = self::get_providers();

		return isset( $providers[ $provider ] ) ? $providers[ $provider ] : array();
	}

	/**
	 * Return one provider label.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_provider_label( $provider ) {
		$provider_data = self::get_provider( $provider );

		return isset( $provider_data['label'] ) ? (string) $provider_data['label'] : $provider;
	}

	/**
	 * Return a provider key option name.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_provider_key_option( $provider ) {
		$provider_data = self::get_provider( $provider );

		return isset( $provider_data['key_option'] ) ? (string) $provider_data['key_option'] : '';
	}

	/**
	 * Return a provider model option name.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_provider_model_option( $provider ) {
		$provider_data = self::get_provider( $provider );

		return isset( $provider_data['model_option'] ) ? (string) $provider_data['model_option'] : '';
	}

	/**
	 * Return whether one provider requires a user API key.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function provider_requires_api_key( $provider ) {
		$provider_data = self::get_provider( $provider );

		return ! empty( $provider_data['requires_api_key'] );
	}

	/**
	 * Return whether one provider is managed by Argus.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function is_managed_service( $provider ) {
		$provider_data = self::get_provider( $provider );

		return ! empty( $provider_data['managed_service'] );
	}

	/**
	 * Return one model definition.
	 *
	 * @param string $provider Provider slug.
	 * @param string $model_id Model identifier.
	 * @return array<string, mixed>
	 */
	public static function get_model( $provider, $model_id ) {
		$models = self::get_models();

		if ( isset( $models[ $provider ][ $model_id ] ) ) {
			return $models[ $provider ][ $model_id ];
		}

		if ( '' !== $model_id ) {
			return array();
		}

		$default_model = self::get_default_model( $provider );

		return isset( $models[ $provider ][ $default_model ] ) ? $models[ $provider ][ $default_model ] : array();
	}

	/**
	 * Return the default model for a provider.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_default_model( $provider ) {
		$provider_data = self::get_provider( $provider );

		return isset( $provider_data['default_model'] ) ? $provider_data['default_model'] : '';
	}
}
