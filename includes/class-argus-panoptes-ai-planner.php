<?php
/**
 * AI planning services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build provider and model recommendations for Panoptes AI.
 */
final class Argus_Panoptes_AI_Planner {

	/**
	 * Build the current AI plan.
	 *
	 * @param array<string, mixed> $profile                  Site profile.
	 * @param int                  $estimated_tokens_scanned Estimated scan tokens.
	 * @param int                  $estimated_tokens_full    Estimated full-site tokens.
	 * @param int                  $site_score               Aggregate site score.
	 * @return array<string, mixed>
	 */
	public function build_plan( $profile, $estimated_tokens_scanned, $estimated_tokens_full, $site_score ) {
		$options           = Argus_Panoptes_Settings::get_options();
		$scan_mode         = Argus_Panoptes_Settings::get_scan_mode( $options );
		$scan_mode_choices = Argus_Panoptes_Settings::get_scan_mode_choices();
		$providers         = Argus_Panoptes_AI_Registry::get_providers();
		$provider_mode     = Argus_Panoptes_Settings::get_ai_provider_mode( $options );
		$preferred         = Argus_Panoptes_Settings::get_selected_ai_provider( $options );
		$manual_model      = Argus_Panoptes_Settings::get_selected_model_for_provider( $preferred, $options );
		$analysis_scale    = $this->get_ai_load_label( $estimated_tokens_full );
		$recommended_mode  = $this->get_recommended_scan_mode( $profile, $estimated_tokens_full, $site_score );
		$readiness         = $this->build_provider_readiness( $providers, $options );
		$task_inputs       = array(
			'site_audit'      => max( 0, $estimated_tokens_full ),
			'meta_generation' => max( 12000, $estimated_tokens_scanned ),
			'product_rewrite' => max( 18000, (int) round( $estimated_tokens_scanned * 0.35 ) ),
		);
		$task_plans        = array(
			'site_audit'      => $this->recommend_for_task( 'site_audit', $task_inputs['site_audit'], $site_score, $provider_mode, $preferred, $options, $readiness ),
			'meta_generation' => $this->recommend_for_task( 'meta_generation', $task_inputs['meta_generation'], $site_score, $provider_mode, $preferred, $options, $readiness ),
			'product_rewrite' => $this->recommend_for_task( 'product_rewrite', $task_inputs['product_rewrite'], $site_score, $provider_mode, $preferred, $options, $readiness ),
		);
		$primary_plan      = $task_plans['site_audit'];
		$provider_label    = Argus_Panoptes_AI_Registry::get_provider_label( $preferred );
		$strategy_message  = $this->build_strategy_message( $provider_mode, $provider_label, $primary_plan, $estimated_tokens_full );
		$usage_breakdown   = $this->build_usage_breakdown( $task_inputs, $task_plans, $scan_mode );

		if ( 'simple' === $scan_mode ) {
			return array(
				'provider_mode'              => $provider_mode,
				'provider_mode_label'        => isset( $scan_mode_choices['simple']['label'] ) ? $scan_mode_choices['simple']['label'] : __( 'Simple Scan', 'argus-seo' ),
				'current_mode_label'         => isset( $scan_mode_choices['simple']['label'] ) ? $scan_mode_choices['simple']['label'] : __( 'Simple Scan', 'argus-seo' ),
				'preferred_provider'         => '',
				'preferred_provider_label'   => '',
				'preferred_model'            => '',
				'analysis_scale_label'       => __( 'No AI calls', 'argus-seo' ),
				'estimated_tokens_scanned'   => 0,
				'estimated_tokens_full'      => 0,
				'strategy_message'           => __( 'Simple Scan is active. Panoptes is using deterministic SEO checks only and is not sending content to any AI provider in this mode.', 'argus-seo' ),
				'current_mode_summary'       => __( 'Fast checks only', 'argus-seo' ),
				'recommended_mode'           => $recommended_mode,
				'recommended_mode_label'     => $this->get_scan_mode_label( $recommended_mode, $scan_mode_choices ),
				'recommended_mode_reason'    => $this->get_recommended_scan_mode_reason( $recommended_mode, $profile, $estimated_tokens_full, $site_score ),
				'usage_label'                => __( 'No AI usage in this mode', 'argus-seo' ),
				'usage_hint'                 => __( 'Panoptes is only using built-in SEO rules in this scan.', 'argus-seo' ),
				'load_bar_percent'           => 0,
				'load_bar_label'             => __( 'No AI load', 'argus-seo' ),
				'profile_type'               => isset( $profile['type'] ) ? $profile['type'] : 'presentation',
				'site_score'                 => $site_score,
				'usage_breakdown'            => $usage_breakdown,
				'recommended_provider'       => '',
				'recommended_provider_label' => __( 'No AI in this mode', 'argus-seo' ),
				'recommended_model'          => '',
				'recommended_model_label'    => __( 'No AI in this mode', 'argus-seo' ),
				'recommended_reason'         => __( 'Panoptes skips AI planning entirely in Simple Scan so the review stays lightweight and deterministic.', 'argus-seo' ),
				'task_plans'                 => array(),
				'provider_readiness'         => $readiness,
			);
		}

		return array(
			'provider_mode'              => $provider_mode,
			'provider_mode_label'        => 'manual' === $provider_mode ? __( 'Manual provider choice', 'argus-seo' ) : __( 'Panoptes recommendation mode', 'argus-seo' ),
			'current_mode_label'         => $this->get_scan_mode_label( $scan_mode, $scan_mode_choices ),
			'preferred_provider'         => $preferred,
			'preferred_provider_label'   => $provider_label,
			'preferred_model'            => $manual_model,
			'analysis_scale_label'       => $analysis_scale,
			'estimated_tokens_scanned'   => $estimated_tokens_scanned,
			'estimated_tokens_full'      => $estimated_tokens_full,
			'strategy_message'           => $strategy_message,
			'current_mode_summary'       => $this->get_current_mode_summary( $scan_mode ),
			'recommended_mode'           => $recommended_mode,
			'recommended_mode_label'     => $this->get_scan_mode_label( $recommended_mode, $scan_mode_choices ),
			'recommended_mode_reason'    => $this->get_recommended_scan_mode_reason( $recommended_mode, $profile, $estimated_tokens_full, $site_score ),
			'usage_label'                => $this->get_usage_label( $estimated_tokens_scanned, $estimated_tokens_full ),
			'usage_hint'                 => __( 'This is an estimate of AI load only. Provider quotas are not exposed inside WordPress yet.', 'argus-seo' ),
			'load_bar_percent'           => $this->get_ai_load_percent( $estimated_tokens_full ),
			'load_bar_label'             => $analysis_scale,
			'profile_type'               => isset( $profile['type'] ) ? $profile['type'] : 'presentation',
			'site_score'                 => $site_score,
			'usage_breakdown'            => $usage_breakdown,
			'recommended_provider'       => $primary_plan['provider'],
			'recommended_provider_label' => $primary_plan['provider_label'],
			'recommended_model'          => $primary_plan['model'],
			'recommended_model_label'    => $primary_plan['model_label'],
			'recommended_reason'         => $primary_plan['reason'],
			'task_plans'                 => $task_plans,
			'provider_readiness'         => $readiness,
		);
	}

	/**
	 * Build one executable task plan for immediate AI work.
	 *
	 * @param string               $task_type        Task type.
	 * @param array<string, mixed> $profile          Site profile.
	 * @param int                  $estimated_input  Estimated input tokens.
	 * @param int                  $site_score       Current score context.
	 * @return array<string, mixed>
	 */
	public function build_execution_plan( $task_type, $profile, $estimated_input, $site_score ) {
		$options       = Argus_Panoptes_Settings::get_options();
		$providers     = Argus_Panoptes_AI_Registry::get_providers();
		$provider_mode = Argus_Panoptes_Settings::get_ai_provider_mode( $options );
		$preferred     = Argus_Panoptes_Settings::get_selected_ai_provider( $options );
		$readiness     = $this->build_provider_readiness( $providers, $options );

		return $this->recommend_for_task( $task_type, $estimated_input, $site_score, $provider_mode, $preferred, $options, $readiness );
	}

	/**
	 * Recommend one provider/model combination for a task.
	 *
	 * @param string               $task_type       Task type.
	 * @param int                  $estimated_input Estimated input tokens.
	 * @param int                  $site_score      Aggregate score.
	 * @param string               $provider_mode   Provider selection mode.
	 * @param string               $preferred       Preferred provider.
	 * @param array<string, mixed> $options         Saved options.
	 * @param array<string, mixed> $readiness       Provider readiness snapshot.
	 * @return array<string, mixed>
	 */
	private function recommend_for_task( $task_type, $estimated_input, $site_score, $provider_mode, $preferred, $options, $readiness ) {
		$providers          = Argus_Panoptes_AI_Registry::get_providers();
		$models_by_provider = Argus_Panoptes_AI_Registry::get_models();
		$input_with_buffer  = (int) ceil( $estimated_input * 1.15 );
		$task_preference    = Argus_Panoptes_Settings::get_ai_task_preference( $options );
		$has_ready_provider = $this->has_ready_provider( $readiness );

		if ( 'manual' === $provider_mode ) {
			$model_key     = Argus_Panoptes_Settings::get_selected_model_for_provider( $preferred, $options );
			$model         = Argus_Panoptes_AI_Registry::get_model( $preferred, $model_key );
			$is_available  = Argus_Panoptes_AI_Registry::is_model_available( $preferred, $model_key );
			$output_budget = $this->get_output_budget( $task_type, ! empty( $model['model_id'] ) ? (string) $model['model_id'] : '' );
			$is_viable     = $is_available && ! empty( $model ) ? $this->model_supports_workload( $model, $input_with_buffer, $output_budget ) : false;
			$ready_label   = ! empty( $readiness[ $preferred ]['readiness_label'] ) ? $readiness[ $preferred ]['readiness_label'] : __( 'Unavailable', 'argus-seo' );

			return array(
				'task_type'       => $task_type,
				'provider'        => $preferred,
				'provider_label'  => Argus_Panoptes_AI_Registry::get_provider_label( $preferred ),
				'model'           => ! empty( $model['model_id'] ) ? $model['model_id'] : $model_key,
				'model_label'     => ! empty( $model['label'] ) ? $model['label'] : $model_key,
				'estimated_cost'  => ! empty( $model ) ? $this->estimate_cost( $model, $input_with_buffer, $output_budget ) : 0,
				'viable'          => $is_viable,
				'ready'           => $is_available && ! empty( $readiness[ $preferred ]['ready'] ),
				'readiness_label' => $is_available ? $ready_label : __( 'Model unavailable', 'argus-seo' ),
				'reason'          => __( 'Planning estimate only, not measured usage. ', 'argus-seo' ) . ( ! $is_available
					? __( 'The saved model is retired or unknown. Select an available model explicitly; Argus will not substitute another model.', 'argus-seo' )
					: ( 'deprecated' === ( $model['status'] ?? '' )
						? __( 'The explicitly selected model is deprecated. Provider access, routing and prices may change. This estimate does not prove account availability.', 'argus-seo' )
						: ( $is_viable
							? __( 'This estimate uses your selected provider and model. Execution still requires explicit consent and current availability.', 'argus-seo' )
							: __( 'The selected model does not fit this estimated workload. No alternate model will be selected automatically.', 'argus-seo' ) ) ) ),
			);
		}

		$candidates = array();

		foreach ( $models_by_provider as $provider_key => $provider_models ) {
			if ( $has_ready_provider && empty( $readiness[ $provider_key ]['ready'] ) ) {
				continue;
			}

			foreach ( $provider_models as $model ) {
				if ( ! Argus_Panoptes_AI_Registry::is_model_available( $provider_key, $model['model_id'] ) || 'deprecated' === ( $model['status'] ?? '' ) ) {
					continue;
				}
				$output_budget = $this->get_output_budget( $task_type, (string) $model['model_id'] );

				if ( ! $this->model_supports_workload( $model, $input_with_buffer, $output_budget ) ) {
					continue;
				}

				$plan_score = $this->score_candidate( $task_type, $model, $input_with_buffer, $site_score, $task_preference );

				if ( ! empty( $readiness[ $provider_key ]['ready'] ) ) {
					$plan_score += 8;
				}

				$candidates[] = array(
					'provider'       => $provider_key,
					'provider_label' => Argus_Panoptes_AI_Registry::get_provider_label( $provider_key ),
					'model'          => $model['model_id'],
					'model_label'    => $model['label'],
					'estimated_cost' => $this->estimate_cost( $model, $input_with_buffer, $output_budget ),
					'plan_score'     => $plan_score,
					'ready'          => ! empty( $readiness[ $provider_key ]['ready'] ),
					'reason'         => __( 'Informational recommendation only; not measured usage or authorization to execute. ', 'argus-seo' ) . $this->build_candidate_reason( $task_type, $provider_key, $model, $input_with_buffer, $site_score ),
				);
			}
		}

		usort(
			$candidates,
			static function ( $left, $right ) {
				if ( $left['plan_score'] === $right['plan_score'] ) {
					return $left['estimated_cost'] <=> $right['estimated_cost'];
				}

				return $right['plan_score'] <=> $left['plan_score'];
			}
		);

		return ! empty( $candidates[0] ) ? $candidates[0] : array(
			'task_type'      => $task_type,
			'provider'       => '',
			'provider_label' => __( 'No provider fits', 'argus-seo' ),
			'model'          => '',
			'model_label'    => __( 'No model fits', 'argus-seo' ),
			'estimated_cost' => 0,
			'plan_score'     => 0,
			'ready'          => false,
			'reason'         => __( 'The estimated workload is too large for a single pass. Panoptes should split the analysis into smaller batches.', 'argus-seo' ),
		);
	}

	/**
	 * Build provider readiness from saved settings.
	 *
	 * @param array<string, mixed> $providers Provider definitions.
	 * @param array<string, mixed> $options   Saved settings.
	 * @return array<string, mixed>
	 */
	private function build_provider_readiness( $providers, $options ) {
		$statuses  = isset( $options['ai_connection_statuses'] ) && is_array( $options['ai_connection_statuses'] ) ? $options['ai_connection_statuses'] : array();
		$readiness = array();

		foreach ( $providers as $provider_key => $provider ) {
			$model_key    = Argus_Panoptes_Settings::get_selected_model_for_provider( $provider_key, $options );
			$status_data  = isset( $statuses[ $provider_key ] ) && is_array( $statuses[ $provider_key ] ) ? $statuses[ $provider_key ] : array();
			$ready        = $this->is_provider_ready( $provider_key, $provider, $options );
			$message      = $this->get_provider_status_message( $provider_key, $provider, $ready, $status_data );
			$status       = $this->get_provider_status_key( $provider_key, $provider, $ready, $status_data );
			$tested_at    = isset( $status_data['tested_at'] ) ? (int) $status_data['tested_at'] : 0;
			$tested_model = isset( $status_data['model'] ) ? $status_data['model'] : $model_key;

			if ( 'inactive' === $status ) {
				$tested_at    = 0;
				$tested_model = '';
			}

			$readiness[ $provider_key ] = array(
				'ready'            => $ready,
				'model'            => $model_key,
				'status'           => $status,
				'message'          => $message,
				'tested_at'        => $tested_at,
				'tested_model'     => $tested_model,
				'requires_api_key' => ! empty( $provider['requires_api_key'] ),
				'readiness_label'  => $ready
					? ( ! empty( $provider['requires_api_key'] ) ? __( 'Configured', 'argus-seo' ) : __( 'Built in', 'argus-seo' ) )
					: ( ! empty( $provider['requires_api_key'] ) ? __( 'API key missing', 'argus-seo' ) : __( 'Not available in this build', 'argus-seo' ) ),
			);
			$model                      = Argus_Panoptes_AI_Registry::get_model( $provider_key, $model_key );
			if ( ! Argus_Panoptes_AI_Registry::is_model_available( $provider_key, $model_key ) ) {
				$readiness[ $provider_key ]['ready']           = false;
				$readiness[ $provider_key ]['status']          = 'model_unavailable';
				$readiness[ $provider_key ]['readiness_label'] = __( 'Model unavailable', 'argus-seo' );
				$readiness[ $provider_key ]['message']         = __( 'The selected model is retired or unknown. Choose another model explicitly; saved credentials have not changed.', 'argus-seo' );
			} elseif ( 'deprecated' === ( $model['status'] ?? '' ) ) {
				$readiness[ $provider_key ]['message'] = __( 'Selected model is deprecated; access, routing and pricing may change. A saved key does not prove current provider access.', 'argus-seo' );
			}
		}

		return $readiness;
	}

	/**
	 * Return the display status key for a provider card.
	 *
	 * @param string               $provider_key Provider slug.
	 * @param array<string, mixed> $provider     Provider definition.
	 * @param bool                 $ready        Readiness flag.
	 * @param array<string, mixed> $status_data  Persisted status payload.
	 * @return string
	 */
	private function get_provider_status_key( $provider_key, $provider, $ready, $status_data ) {
		if ( isset( $status_data['status'] ) ) {
			return (string) $status_data['status'];
		}

		if ( ! empty( $provider['requires_api_key'] ) && ! $ready ) {
			return 'untested';
		}

		return $ready ? 'untested' : 'error';
	}

	/**
	 * Score a candidate model for a given task.
	 *
	 * @param string               $task_type       Task type.
	 * @param array<string, mixed> $model           Model metadata.
	 * @param int                  $input_with_buffer Estimated input tokens.
	 * @param int                  $site_score      Aggregate site score.
	 * @param string               $task_preference Planning preference.
	 * @return int
	 */
	private function score_candidate( $task_type, $model, $input_with_buffer, $site_score, $task_preference ) {
		$cost             = $this->estimate_cost( $model, $input_with_buffer, $this->get_output_budget( $task_type, (string) $model['model_id'] ) );
		$context_headroom = max( 0, (int) floor( ( (int) $model['input_limit'] - $input_with_buffer ) / 50000 ) );
		$quality          = (int) $model['quality_score'] * 6;
		$economy          = (int) $model['cost_score'] * 5;
		$score            = $quality + $economy + min( 12, $context_headroom );

		if ( 'site_audit' === $task_type ) {
			$score += (int) round( $context_headroom * 1.5 );

			if ( $input_with_buffer > 280000 && $model['input_limit'] >= 400000 ) {
				$score += 18;
			}
		}

		if ( 'meta_generation' === $task_type && 'economy' === $model['task_bias'] ) {
			$score += 16;
		}

		if ( 'product_rewrite' === $task_type && 'premium' === $model['task_bias'] ) {
			$score += 18;
		}

		if ( $site_score < 70 && (int) $model['quality_score'] >= 8 ) {
			$score += 10;
		}

		if ( 'economy' === $task_preference ) {
			$score += (int) $model['cost_score'] * 2;
		} elseif ( 'premium' === $task_preference ) {
			$score += (int) $model['quality_score'] * 2;
		}

		$score -= (int) round( $cost * 2 );

		return $score;
	}

	/**
	 * Explain why a candidate was recommended.
	 *
	 * @param string               $task_type         Task type.
	 * @param string               $provider          Provider slug.
	 * @param array<string, mixed> $model             Model metadata.
	 * @param int                  $input_with_buffer Estimated buffered input.
	 * @param int                  $site_score        Aggregate score.
	 * @return string
	 */
	private function build_candidate_reason( $task_type, $provider, $model, $input_with_buffer, $site_score ) {
		if ( 'site_audit' === $task_type && 'gemini' === $provider ) {
			return __( 'Panoptes recommends this model because the site audit benefits from long-context headroom and efficient large-batch processing.', 'argus-seo' );
		}

		if ( 'product_rewrite' === $task_type && 'claude' === $provider ) {
			return __( 'Panoptes recommends this model because product rewrite tasks benefit from stronger editorial reasoning and rich copy refinement.', 'argus-seo' );
		}

		if ( 'meta_generation' === $task_type && 'chatgpt' === $provider && 'gpt-5-mini' === $model['model_id'] ) {
			return __( 'Panoptes recommends this model because it balances structured outputs, speed, and low token cost for repeated metadata generation.', 'argus-seo' );
		}

		if ( $site_score < 70 && (int) $model['quality_score'] >= 8 ) {
			return __( 'Panoptes leans toward a stronger reasoning model here because the current site score suggests the content needs deeper review.', 'argus-seo' );
		}

		if ( $input_with_buffer > 250000 ) {
			return __( 'Panoptes recommends this model because the estimated workload is large enough that context headroom matters more than raw output speed.', 'argus-seo' );
		}

		return __( 'Panoptes recommends this model because it fits the current workload while keeping cost and latency under control.', 'argus-seo' );
	}

	/**
	 * Build the planner headline message.
	 *
	 * @param string               $provider_mode         Provider mode.
	 * @param string               $provider_label        Preferred provider label.
	 * @param array<string, mixed> $primary_plan          Primary plan.
	 * @param int                  $estimated_tokens_full Estimated full-site tokens.
	 * @return string
	 */
	private function build_strategy_message( $provider_mode, $provider_label, $primary_plan, $estimated_tokens_full ) {
		if ( 'manual' === $provider_mode ) {
			return sprintf(
				/* translators: 1: provider label, 2: model label. */
				__( 'Manual mode is active. Panoptes will prefer %1$s using %2$s, and chunk the workload when the projected token load gets too close to the model limits.', 'argus-seo' ),
				$provider_label,
				$primary_plan['model_label']
			);
		}

		if ( $estimated_tokens_full >= 400000 ) {
			return sprintf(
				/* translators: 1: provider label, 2: model label. */
				__( 'Panoptes recommends %1$s with %2$s because the site is large enough that long-context batching matters more than a single premium pass.', 'argus-seo' ),
				$primary_plan['provider_label'],
				$primary_plan['model_label']
			);
		}

		return sprintf(
			/* translators: 1: provider label, 2: model label. */
			__( 'Panoptes recommends %1$s with %2$s for the current site size, score profile, and estimated token demand.', 'argus-seo' ),
			$primary_plan['provider_label'],
			$primary_plan['model_label']
		);
	}

	/**
	 * Return whether a provider is ready for execution.
	 *
	 * @param string               $provider_key Provider slug.
	 * @param array<string, mixed> $provider     Provider definition.
	 * @param array<string, mixed> $options      Saved settings.
	 * @return bool
	 */
	private function is_provider_ready( $provider_key, $provider, $options ) {
		if ( Argus_Panoptes_AI_Registry::provider_requires_api_key( $provider_key ) ) {
			return Argus_Panoptes_Settings::has_provider_api_key( $provider_key, $options );
		}

		return true;
	}

	/**
	 * Return the default status message for a provider.
	 *
	 * @param string               $provider_key Provider slug.
	 * @param array<string, mixed> $provider     Provider definition.
	 * @param bool                 $ready        Readiness flag.
	 * @param array<string, mixed> $status_data  Persisted status payload.
	 * @return string
	 */
	private function get_provider_status_message( $provider_key, $provider, $ready, $status_data ) {
		if ( isset( $status_data['message'] ) ) {
			return $status_data['message'];
		}

		if ( Argus_Panoptes_AI_Registry::provider_requires_api_key( $provider_key ) ) {
			return $ready ? __( 'API key saved. Connection not tested yet.', 'argus-seo' ) : __( 'API key not configured yet.', 'argus-seo' );
		}

		return $ready ? __( 'Provider ready.', 'argus-seo' ) : __( 'Provider not ready yet.', 'argus-seo' );
	}

	/**
	 * Estimate the cost for one request.
	 *
	 * @param array<string, mixed> $model         Model metadata.
	 * @param int                  $input_tokens  Input tokens.
	 * @param int                  $output_tokens Output tokens.
	 * @return float
	 */
	private function estimate_cost( $model, $input_tokens, $output_tokens ) {
		$input_cost  = ( (float) $model['input_price'] / 1000000 ) * $input_tokens;
		$output_cost = ( (float) $model['output_price'] / 1000000 ) * $output_tokens;

		return round( $input_cost + $output_cost, 4 );
	}

	/**
	 * Return the expected output budget for one task.
	 *
	 * @param string $task_type Task type.
	 * @param string $model_id  Model identifier.
	 * @return int
	 */
	private function get_output_budget( $task_type, $model_id = '' ) {
		$budgets = array(
			'site_audit'      => Argus_Panoptes_AI_Registry::get_review_output_limit( $model_id ),
			'meta_generation' => 1800,
			'product_rewrite' => 2600,
		);

		return isset( $budgets[ $task_type ] ) ? $budgets[ $task_type ] : 2000;
	}

	/**
	 * Determine if a model can support the expected workload.
	 *
	 * @param array<string, mixed> $model         Model metadata.
	 * @param int                  $input_tokens  Estimated input tokens.
	 * @param int                  $output_tokens Estimated output tokens.
	 * @return bool
	 */
	private function model_supports_workload( $model, $input_tokens, $output_tokens ) {
		return $input_tokens + $output_tokens <= (int) $model['input_limit'] && $output_tokens <= (int) $model['output_limit'];
	}

	/**
	 * Check whether at least one provider is configured and ready.
	 *
	 * @param array<string, mixed> $readiness Provider readiness.
	 * @return bool
	 */
	private function has_ready_provider( $readiness ) {
		foreach ( $readiness as $provider_status ) {
			if ( ! empty( $provider_status['ready'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return a readable AI workload label.
	 *
	 * @param int $estimated_tokens_full Estimated tokens.
	 * @return string
	 */
	private function get_ai_load_label( $estimated_tokens_full ) {
		if ( $estimated_tokens_full >= 400000 ) {
			return __( 'Large context workload', 'argus-seo' );
		}

		if ( $estimated_tokens_full >= 120000 ) {
			return __( 'Mid-size workload', 'argus-seo' );
		}

		return __( 'Light workload', 'argus-seo' );
	}

	/**
	 * Return a concise summary for the selected scan mode.
	 *
	 * @param string $scan_mode Simplified scan mode.
	 * @return string
	 */
	private function get_current_mode_summary( $scan_mode ) {
		if ( 'full' === $scan_mode ) {
			return __( 'Deep AI review', 'argus-seo' );
		}

		if ( 'smart' === $scan_mode ) {
			return __( 'Balanced AI assistance', 'argus-seo' );
		}

		return __( 'Fast checks only', 'argus-seo' );
	}

	/**
	 * Recommend the most suitable scan mode for the current site.
	 *
	 * @param array<string, mixed> $profile                Site profile.
	 * @param int                  $estimated_tokens_full  Estimated full-site tokens.
	 * @param int                  $site_score             Aggregate site score.
	 * @return string
	 */
	private function get_recommended_scan_mode( $profile, $estimated_tokens_full, $site_score ) {
		$profile_type = isset( $profile['type'] ) ? (string) $profile['type'] : 'presentation';

		if ( $site_score <= 45 && $estimated_tokens_full <= 120000 ) {
			return 'full';
		}

		if ( 'ecommerce' === $profile_type || 'product-showcase' === $profile_type || $site_score < 70 || $estimated_tokens_full > 40000 ) {
			return 'smart';
		}

		return 'simple';
	}

	/**
	 * Return a readable scan mode label.
	 *
	 * @param string               $scan_mode         Simplified scan mode.
	 * @param array<string, mixed> $scan_mode_choices Available mode choices.
	 * @return string
	 */
	private function get_scan_mode_label( $scan_mode, $scan_mode_choices ) {
		return isset( $scan_mode_choices[ $scan_mode ]['label'] ) ? (string) $scan_mode_choices[ $scan_mode ]['label'] : __( 'Smart Scan', 'argus-seo' );
	}

	/**
	 * Explain why a scan mode is recommended.
	 *
	 * @param string               $scan_mode              Simplified scan mode.
	 * @param array<string, mixed> $profile                Site profile.
	 * @param int                  $estimated_tokens_full  Estimated full-site tokens.
	 * @param int                  $site_score             Aggregate site score.
	 * @return string
	 */
	private function get_recommended_scan_mode_reason( $scan_mode, $profile, $estimated_tokens_full, $site_score ) {
		$profile_type = isset( $profile['type'] ) ? (string) $profile['type'] : 'presentation';

		if ( 'full' === $scan_mode ) {
			return __( 'This site would benefit from a deeper review because the current score is low enough that stronger AI review can surface better fixes.', 'argus-seo' );
		}

		if ( 'smart' === $scan_mode ) {
			if ( 'ecommerce' === $profile_type || 'product-showcase' === $profile_type ) {
				return __( 'This site has product content, so Smart Scan is the best balance between coverage, speed, and useful recommendations.', 'argus-seo' );
			}

			if ( $estimated_tokens_full > 40000 || $site_score < 70 ) {
				return __( 'This site is large or needs more guidance, so Smart Scan is the safest default without going into a heavy AI pass.', 'argus-seo' );
			}
		}

		return __( 'This site can start with a fast rules-only pass because the expected workload is light and a basic audit is enough for now.', 'argus-seo' );
	}

	/**
	 * Return a user-facing AI usage label.
	 *
	 * @param int $estimated_tokens_scanned Estimated scan tokens.
	 * @param int $estimated_tokens_full    Estimated full-site tokens.
	 * @return string
	 */
	private function get_usage_label( $estimated_tokens_scanned, $estimated_tokens_full ) {
		if ( $estimated_tokens_scanned <= 0 && $estimated_tokens_full <= 0 ) {
			return __( 'No AI usage in this mode', 'argus-seo' );
		}

		if ( $estimated_tokens_full >= 120000 ) {
			return __( 'Higher AI load expected', 'argus-seo' );
		}

		if ( $estimated_tokens_full >= 40000 ) {
			return __( 'Balanced AI load expected', 'argus-seo' );
		}

		return __( 'Light AI load expected', 'argus-seo' );
	}

	/**
	 * Build a user-facing AI usage breakdown by task.
	 *
	 * @param array<string, int>   $task_inputs Estimated token inputs by task.
	 * @param array<string, mixed> $task_plans  Recommended task plans.
	 * @param string               $scan_mode   Selected scan mode.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_usage_breakdown( $task_inputs, $task_plans, $scan_mode ) {
		$breakdown = array();

		foreach ( $task_inputs as $task_type => $estimated_tokens ) {
			$task_label   = $this->get_task_label( $task_type );
			$task_plan    = isset( $task_plans[ $task_type ] ) ? $task_plans[ $task_type ] : array();
			$provider     = ! empty( $task_plan['provider_label'] ) ? (string) $task_plan['provider_label'] : __( 'No AI provider', 'argus-seo' );
			$model        = ! empty( $task_plan['model_label'] ) ? (string) $task_plan['model_label'] : __( 'No AI model', 'argus-seo' );
			$tokens_label = 'simple' === $scan_mode
				? __( 'No AI estimate for this task in Simple Scan', 'argus-seo' )
				: ( $estimated_tokens > 0 ? sprintf(
					/* translators: %s: formatted token estimate. */
					__( 'About %s estimated tokens', 'argus-seo' ),
					number_format_i18n( (int) $estimated_tokens )
				) : __( 'No AI estimate for this task', 'argus-seo' ) );
			$load_label    = 'simple' === $scan_mode ? __( 'No AI in this mode', 'argus-seo' ) : $this->get_usage_label( $estimated_tokens, $estimated_tokens );
			$summary       = $this->get_task_usage_summary( $task_type, $scan_mode, $estimated_tokens );
			$provider_line = 'simple' === $scan_mode
				? __( 'Panoptes keeps this task deterministic in Simple Scan.', 'argus-seo' )
				: sprintf(
					/* translators: 1: provider label, 2: model label. */
					__( 'If AI is needed here, Panoptes would use %1$s with %2$s.', 'argus-seo' ),
					$provider,
					$model
				);

			$breakdown[] = array(
				'key'           => $task_type,
				'label'         => $task_label,
				'load_label'    => $load_label,
				'tokens_label'  => $tokens_label,
				'summary'       => $summary,
				'provider_line' => $provider_line,
				'load_percent'  => 'simple' === $scan_mode ? 0 : $this->get_ai_load_percent( $estimated_tokens ),
			);
		}

		return $breakdown;
	}

	/**
	 * Return a readable task label.
	 *
	 * @param string $task_type Task key.
	 * @return string
	 */
	private function get_task_label( $task_type ) {
		if ( 'meta_generation' === $task_type ) {
			return __( 'Meta suggestions', 'argus-seo' );
		}

		if ( 'product_rewrite' === $task_type ) {
			return __( 'Product copy review', 'argus-seo' );
		}

		return __( 'Site audit', 'argus-seo' );
	}

	/**
	 * Return a short explanation of where the AI estimate is used.
	 *
	 * @param string $task_type        Task key.
	 * @param string $scan_mode        Selected scan mode.
	 * @param int    $estimated_tokens Estimated tokens for the task.
	 * @return string
	 */
	private function get_task_usage_summary( $task_type, $scan_mode, $estimated_tokens ) {
		if ( 'simple' === $scan_mode || $estimated_tokens <= 0 ) {
			if ( 'meta_generation' === $task_type ) {
				return __( 'No AI is used for title or description drafting in Simple Scan.', 'argus-seo' );
			}

			if ( 'product_rewrite' === $task_type ) {
				return __( 'No AI is used for deeper product copy review in Simple Scan.', 'argus-seo' );
			}

			return __( 'No AI is used for the main content audit in Simple Scan.', 'argus-seo' );
		}

		if ( 'meta_generation' === $task_type ) {
			return __( 'Used when Panoptes drafts or improves SEO titles and meta descriptions.', 'argus-seo' );
		}

		if ( 'product_rewrite' === $task_type ) {
			return __( 'Used for deeper product copy and merchandising review when product content needs extra guidance.', 'argus-seo' );
		}

		return __( 'Used when Panoptes reviews the main page, post, and product content in an AI-assisted scan.', 'argus-seo' );
	}

	/**
	 * Convert the estimated full-site AI load into a progress value.
	 *
	 * @param int $estimated_tokens_full Estimated full-site tokens.
	 * @return int
	 */
	private function get_ai_load_percent( $estimated_tokens_full ) {
		if ( $estimated_tokens_full <= 0 ) {
			return 0;
		}

		return (int) min( 100, max( 6, round( ( $estimated_tokens_full / 400000 ) * 100 ) ) );
	}
}
