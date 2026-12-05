<?php
/**
 * Plugin settings management.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-argus-panoptes-site-settings.php';

/**
 * Manage plugin options and settings screen data.
 */
final class Argus_Panoptes_Settings {

	/**
	 * Settings form field name.
	 */
	private const OPTION_KEY = 'argus_panoptes_settings';

	/**
	 * Save action slug.
	 */
	private const SAVE_ACTION = 'argus_panoptes_save_settings';

	/**
	 * SEO integration service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_SEO_Integrations|null $seo_integrations SEO integration service.
	 */
	public function __construct( $seo_integrations = null ) {
		$this->seo_integrations = $seo_integrations instanceof Argus_Panoptes_SEO_Integrations ? $seo_integrations : new Argus_Panoptes_SEO_Integrations();
	}

	/**
	 * Register plugin admin hooks.
	 */
	public function register() {
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save_request' ) );
	}

	/**
	 * Sanitize saved settings.
	 *
	 * @param mixed $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public function sanitize_options( $input ) {
		$defaults             = self::get_defaults();
		$existing_options     = self::get_options();
		$options              = wp_parse_args( $existing_options, $defaults );
		$input                = is_array( $input ) ? $input : array();
		$available_post_types = array_keys( $this->get_post_type_choices() );
		$selected_post_types  = array();
		$allowed_modes        = array( 'recommended', 'manual' );
		$allowed_providers    = array_keys( self::get_provider_choices() );
		$allowed_ai_modes     = array( 'heuristic', 'hybrid', 'ai' );
		$allowed_scan_modes   = array_keys( self::get_scan_mode_choices() );
		$allowed_routes       = array_keys( self::get_ai_provider_route_choices() );
		$allowed_schedules    = array_keys( Argus_Panoptes_Scheduler::get_frequency_choices() );
		$provider_models      = Argus_Panoptes_AI_Registry::get_models();
		$key_fields           = array(
			'openai_api_key',
			'gemini_api_key',
			'claude_api_key',
		);

		if ( isset( $input['analysis_post_types'] ) && is_array( $input['analysis_post_types'] ) ) {
			$selected_post_types = array_map( 'sanitize_key', $input['analysis_post_types'] );
			$selected_post_types = array_values( array_intersect( $selected_post_types, $available_post_types ) );

			// Everything selected is stored as "no restriction", so new content types stay included.
			if ( count( array_unique( $selected_post_types ) ) === count( $available_post_types ) ) {
				$selected_post_types = array();
			}
		}

		// Omitted native section preserves dormant settings during older form submissions.
		if ( isset( $input['native_settings_present'] ) && '1' === $input['native_settings_present'] ) {
			if ( isset( $input['native_output_mode'] ) && in_array( $input['native_output_mode'], array( 'auto', 'assistant' ), true ) ) {
				$options['native_output_mode'] = $input['native_output_mode'];
			}
			foreach ( array( 'native_schema_enabled', 'native_social_enabled' ) as $native_key ) {
				$options[ $native_key ] = isset( $input[ $native_key ] ) && '1' === $input[ $native_key ];
			}
			foreach ( array(
				'native_home_title'       => 300,
				'native_home_description' => 500,
			) as $native_key => $limit ) {
				if ( isset( $input[ $native_key ] ) && is_string( $input[ $native_key ] ) ) {
					$text                   = Argus_Panoptes_SEO_Integrations::sanitize_meta_text( $input[ $native_key ] );
					$options[ $native_key ] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit ) : substr( $text, 0, $limit );
				}
			}
			if ( isset( $input['native_social_image_id'] ) && ( is_int( $input['native_social_image_id'] ) || ( is_string( $input['native_social_image_id'] ) && preg_match( '/^[0-9]+$/D', $input['native_social_image_id'] ) ) ) && (int) $input['native_social_image_id'] >= 0 ) {
				$image_id = absint( $input['native_social_image_id'] );
				if ( 0 === $image_id || ( wp_attachment_is_image( $image_id ) && current_user_can( 'edit_post', $image_id ) ) ) {
					$options['native_social_image_id'] = $image_id;
				}
			}
		}

		$site_errors = Argus_Panoptes_Site_Settings::apply_input( $input, $options );
		if ( $site_errors && function_exists( 'get_current_user_id' ) ) {
			set_transient( 'argus_site_settings_errors_' . get_current_user_id(), $site_errors, 120 );
		}

		$options['analysis_post_types']  = $selected_post_types;
		$options['scheduled_ai_enabled'] = isset( $input['scheduled_ai_enabled'] ) && '1' === (string) $input['scheduled_ai_enabled'];

		// Only the form that shows this checkbox may change it.
		if ( isset( $input['delete_data_present'] ) && '1' === $input['delete_data_present'] ) {
			$options['delete_data_on_uninstall'] = isset( $input['delete_data_on_uninstall'] ) && '1' === (string) $input['delete_data_on_uninstall'];
		}

		if ( isset( $input['analysis_sample_limit'] ) ) {
			$options['analysis_sample_limit'] = min( 100, max( 5, absint( $input['analysis_sample_limit'] ) ) );
		}

		if ( isset( $input['scan_schedule'] ) ) {
			$scan_schedule = sanitize_key( $input['scan_schedule'] );

			if ( in_array( $scan_schedule, $allowed_schedules, true ) ) {
				$options['scan_schedule'] = $scan_schedule;
			}
		}

		if ( isset( $input['log_retention_days'] ) ) {
			$options['log_retention_days'] = min( 90, max( 3, absint( $input['log_retention_days'] ) ) );
		}

		if ( isset( $input['scan_mode'] ) ) {
			$scan_mode = sanitize_key( $input['scan_mode'] );

			if ( in_array( $scan_mode, $allowed_scan_modes, true ) ) {
				$options['scan_mode'] = $scan_mode;
				self::apply_scan_mode_preset( $options, $scan_mode );
			}
		}

		if ( isset( $input['ai_analysis_mode'] ) ) {
			$analysis_mode = sanitize_key( $input['ai_analysis_mode'] );

			if ( in_array( $analysis_mode, $allowed_ai_modes, true ) ) {
				$options['ai_analysis_mode'] = $analysis_mode;
			}
		}

		if ( isset( $input['ai_analysis_item_limit'] ) ) {
			$options['ai_analysis_item_limit'] = min( 25, max( 1, absint( $input['ai_analysis_item_limit'] ) ) );
		}

		if ( isset( $input['ai_provider_mode'] ) ) {
			$provider_mode = sanitize_key( $input['ai_provider_mode'] );

			if ( in_array( $provider_mode, $allowed_modes, true ) ) {
				$options['ai_provider_mode'] = $provider_mode;
			}
		}

		if ( isset( $input['ai_provider'] ) ) {
			$provider = sanitize_key( $input['ai_provider'] );

			if ( in_array( $provider, $allowed_providers, true ) ) {
				$options['ai_provider'] = $provider;
			}
		}

		if ( isset( $input['ai_provider_route'] ) ) {
			$provider_route = sanitize_key( $input['ai_provider_route'] );

			if ( in_array( $provider_route, $allowed_routes, true ) ) {
				$options['ai_provider_route'] = $provider_route;
				self::apply_provider_route_choice( $options, $provider_route, $allowed_providers );
			}
		}

		foreach ( $key_fields as $key_field ) {
			$clear_flag = 'clear_' . $key_field;

			if ( ! empty( $input[ $clear_flag ] ) ) {
				$options[ $key_field ] = '';
				continue;
			}

			if ( isset( $input[ $key_field ] ) ) {
				$submitted_key = trim( sanitize_text_field( wp_unslash( $input[ $key_field ] ) ) );

				if ( '' !== $submitted_key ) {
					$options[ $key_field ] = $submitted_key;
				}
			}
		}

		foreach ( $provider_models as $provider_key => $models ) {
			$model_option = 'ai_model_' . $provider_key;

			if ( isset( $input[ $model_option ] ) ) {
				$model_key = sanitize_text_field( wp_unslash( $input[ $model_option ] ) );

				if ( isset( $models[ $model_key ] ) ) {
					$options[ $model_option ] = $model_key;
				}
			}
		}

		// A connection test describes the key and model it used, so a change discards its result.
		foreach ( array_keys( $provider_models ) as $provider_key ) {
			foreach ( array( Argus_Panoptes_AI_Registry::get_provider_key_option( $provider_key ), 'ai_model_' . $provider_key ) as $option_name ) {
				if ( (string) ( $existing_options[ $option_name ] ?? '' ) !== (string) ( $options[ $option_name ] ?? '' ) && is_array( $options['ai_connection_statuses'] ) ) {
					unset( $options['ai_connection_statuses'][ $provider_key ] );
				}
			}
		}

		if ( isset( $input['ai_task_preference'] ) ) {
			$preference = sanitize_key( $input['ai_task_preference'] );

			if ( in_array( $preference, array( 'economy', 'balanced', 'premium' ), true ) ) {
				$options['ai_task_preference'] = $preference;
			}
		}

		$options['scan_mode']         = self::get_scan_mode( $options );
		$options['ai_provider_route'] = self::get_ai_provider_route( $options );

		return $options;
	}

	/**
	 * Return the simplified scan mode choice.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_scan_mode( $options = null ) {
		$options       = is_array( $options ) ? $options : self::get_options();
		$allowed_modes = array_keys( self::get_scan_mode_choices() );

		if ( isset( $options['scan_mode'] ) && in_array( $options['scan_mode'], $allowed_modes, true ) ) {
			return (string) $options['scan_mode'];
		}

		$analysis_mode = isset( $options['ai_analysis_mode'] ) ? (string) $options['ai_analysis_mode'] : 'hybrid';

		if ( 'heuristic' === $analysis_mode ) {
			return 'simple';
		}

		if ( 'ai' === $analysis_mode ) {
			return 'full';
		}

		return 'smart';
	}

	/**
	 * Return simplified scan mode choices.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_scan_mode_choices() {
		return array(
			'simple' => array(
				'label'       => __( 'Simple Scan', 'argus-seo' ),
				'description' => __( 'Fast rules-based SEO checks with no AI judgment.', 'argus-seo' ),
				'detail'      => __( 'Best for first installs, quick reviews, and safe live-site testing.', 'argus-seo' ),
				'eyebrow'     => __( 'Lightest mode', 'argus-seo' ),
				'speed'       => __( 'Fast', 'argus-seo' ),
				'ai_usage'    => __( 'None', 'argus-seo' ),
				'best_for'    => __( 'First scans, safe live-site checks, quick audits', 'argus-seo' ),
			),
			'smart'  => array(
				'label'       => __( 'Smart Scan', 'argus-seo' ),
				'description' => __( 'Panoptes audits with rules first, then uses AI only where it adds value.', 'argus-seo' ),
				'detail'      => __( 'Best default for most sites because it balances clarity, speed, and useful recommendations.', 'argus-seo' ),
				'eyebrow'     => __( 'Recommended', 'argus-seo' ),
				'speed'       => __( 'Balanced', 'argus-seo' ),
				'ai_usage'    => __( 'Selective', 'argus-seo' ),
				'best_for'    => __( 'Everyday SEO work, most sites, useful recommendations', 'argus-seo' ),
			),
			'full'   => array(
				'label'       => __( 'Full AI Review', 'argus-seo' ),
				'description' => __( 'Panoptes leans much more heavily on AI and reviews more entries per scan.', 'argus-seo' ),
				'detail'      => __( 'Best when you want deeper AI judgment, richer rewrite suggestions, and a heavier review pass.', 'argus-seo' ),
				'eyebrow'     => __( 'Deepest mode', 'argus-seo' ),
				'speed'       => __( 'Deep', 'argus-seo' ),
				'ai_usage'    => __( 'Heavy', 'argus-seo' ),
				'best_for'    => __( 'In-depth reviews, stronger suggestions, bigger content decisions', 'argus-seo' ),
			),
		);
	}

	/**
	 * Return the simplified AI provider route.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_ai_provider_route( $options = null ) {
		$options        = is_array( $options ) ? $options : self::get_options();
		$route_choices  = self::get_ai_provider_route_choices();
		$selected_route = isset( $options['ai_provider_route'] ) ? (string) $options['ai_provider_route'] : '';

		if ( isset( $route_choices[ $selected_route ] ) ) {
			return $selected_route;
		}

		if ( 'manual' === self::get_ai_provider_mode( $options ) ) {
			$provider = self::get_selected_ai_provider( $options );

			if ( isset( $route_choices[ $provider ] ) ) {
				return $provider;
			}
		}

		return 'auto';
	}

	/**
	 * Return simplified AI provider route choices.
	 *
	 * @return array<string, string>
	 */
	public static function get_ai_provider_route_choices() {
		$choices = array(
			'auto' => __( 'No provider selected (external analysis off)', 'argus-seo' ),
		);

		foreach ( self::get_provider_choices() as $provider_key => $provider_label ) {
			$choices[ $provider_key ] = $provider_label;
		}

		return $choices;
	}

	/**
	 * Return a readable label for the current provider route.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_ai_provider_route_label( $options = null ) {
		$route = self::get_ai_provider_route( $options );

		if ( 'auto' === $route ) {
			return __( 'Provider selection required', 'argus-seo' );
		}

		$choices = self::get_provider_choices();

		return isset( $choices[ $route ] ) ? $choices[ $route ] : __( 'Provider selection required', 'argus-seo' );
	}

	/**
	 * Return the selected AI provider slug.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_selected_ai_provider( $options = null ) {
		$options = is_array( $options ) ? $options : self::get_options();

		return isset( $options['ai_provider'] ) ? (string) $options['ai_provider'] : 'chatgpt';
	}

	/**
	 * Return the selected provider mode.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_ai_provider_mode( $options = null ) {
		$options = is_array( $options ) ? $options : self::get_options();

		return isset( $options['ai_provider_mode'] ) ? (string) $options['ai_provider_mode'] : 'recommended';
	}

	/**
	 * Return the selected task preference.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_ai_task_preference( $options = null ) {
		$options = is_array( $options ) ? $options : self::get_options();

		return isset( $options['ai_task_preference'] ) ? (string) $options['ai_task_preference'] : 'balanced';
	}

	/**
	 * Return the selected model key for a provider.
	 *
	 * @param string                    $provider Provider slug.
	 * @param array<string, mixed>|null $options  Optional settings payload.
	 * @return string
	 */
	public static function get_selected_model_for_provider( $provider, $options = null ) {
		$options      = is_array( $options ) ? $options : self::get_options();
		$model_option = Argus_Panoptes_AI_Registry::get_provider_model_option( $provider );

		if ( $model_option && isset( $options[ $model_option ] ) ) {
			return (string) $options[ $model_option ];
		}

		return Argus_Panoptes_AI_Registry::get_default_model( $provider );
	}

	/**
	 * Return the saved API key for a provider.
	 *
	 * @param string                    $provider Provider slug.
	 * @param array<string, mixed>|null $options  Optional settings payload.
	 * @return string
	 */
	public static function get_provider_api_key( $provider, $options = null ) {
		$options    = is_array( $options ) ? $options : self::get_options();
		$key_option = Argus_Panoptes_AI_Registry::get_provider_key_option( $provider );

		if ( '' === $key_option || ! isset( $options[ $key_option ] ) ) {
			return '';
		}

		return trim( (string) $options[ $key_option ] );
	}

	/**
	 * Return whether a provider currently has a saved API key.
	 *
	 * @param string                    $provider Provider slug.
	 * @param array<string, mixed>|null $options  Optional settings payload.
	 * @return bool
	 */
	public static function has_provider_api_key( $provider, $options = null ) {
		return '' !== self::get_provider_api_key( $provider, $options );
	}

	/**
	 * Return data required by the settings page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_view_data() {
		$options                 = self::get_options();
		$post_type_choices       = $this->get_post_type_choices();
		$selected_post_types     = isset( $options['analysis_post_types'] ) ? (array) $options['analysis_post_types'] : array();
		$effective_post_types    = ! empty( $selected_post_types ) ? $selected_post_types : array_keys( $post_type_choices );
		$selected_scan_mode      = self::get_scan_mode( $options );
		$selected_provider_route = self::get_ai_provider_route( $options );
		$providers               = Argus_Panoptes_AI_Registry::get_providers();
		$provider_model_choices  = array();
		$supported_taxonomies    = array();

		foreach ( $providers as $provider_key => $provider ) {
			$key_option       = Argus_Panoptes_AI_Registry::get_provider_key_option( $provider_key );
			$model_option     = Argus_Panoptes_AI_Registry::get_provider_model_option( $provider_key );
			$requires_api_key = Argus_Panoptes_AI_Registry::provider_requires_api_key( $provider_key );
			$can_test         = true;
			$endpoint_label   = isset( $provider['endpoint_label'] ) ? $provider['endpoint_label'] : '';

			$provider_model_choices[ $provider_key ] = array(
				'label'             => Argus_Panoptes_AI_Registry::get_provider_label( $provider_key ),
				'short_label'       => $provider['short_label'],
				'models'            => Argus_Panoptes_AI_Registry::get_model_choices( $provider_key, self::get_selected_model_for_provider( $provider_key, $options ) ),
				'selected_model'    => self::get_selected_model_for_provider( $provider_key, $options ),
				'has_api_key'       => $requires_api_key && self::has_provider_api_key( $provider_key, $options ),
				'requires_api_key'  => $requires_api_key,
				'managed_service'   => Argus_Panoptes_AI_Registry::is_managed_service( $provider_key ),
				'description'       => isset( $provider['description'] ) ? $provider['description'] : '',
				'endpoint_label'    => $endpoint_label,
				'can_test'          => $can_test,
				'availability_text' => $this->get_provider_availability_text( $provider ),
				'key_option'        => $key_option,
				'model_option'      => $model_option,
			);
		}

		foreach ( $this->seo_integrations->get_supported_taxonomies() as $taxonomy ) {
			$taxonomy_context = $this->seo_integrations->get_taxonomy_context( $taxonomy );

			$supported_taxonomies[ $taxonomy ] = isset( $taxonomy_context['singular_label'] ) ? (string) $taxonomy_context['singular_label'] : ucfirst( str_replace( '_', ' ', $taxonomy ) );
		}

		return array(
			'option_key'              => self::OPTION_KEY,
			'save_action'             => self::SAVE_ACTION,
			'options'                 => $options,
			'post_type_choices'       => $post_type_choices,
			'scan_schedule_choices'   => Argus_Panoptes_Scheduler::get_frequency_choices(),
			'provider_choices'        => self::get_provider_choices(),
			'provider_model_choices'  => $provider_model_choices,
			'supported_taxonomies'    => $supported_taxonomies,
			'effective_post_types'    => $effective_post_types,
			'scan_mode_choices'       => self::get_scan_mode_choices(),
			'selected_scan_mode'      => $selected_scan_mode,
			'selected_scan_mode_data' => isset( self::get_scan_mode_choices()[ $selected_scan_mode ] ) ? self::get_scan_mode_choices()[ $selected_scan_mode ] : array(),
			'provider_route_choices'  => self::get_ai_provider_route_choices(),
			'selected_provider_route' => $selected_provider_route,
			'provider_route_label'    => self::get_ai_provider_route_label( $options ),
			'analysis_mode_choices'   => array(
				'heuristic' => __( 'Use deterministic checks only', 'argus-seo' ),
				'hybrid'    => __( 'Blend Panoptes rules with AI judgment', 'argus-seo' ),
				'ai'        => __( 'Lean more heavily on AI judgment', 'argus-seo' ),
			),
			'provider_mode_choices'   => array(
				'recommended' => __( 'Panoptes recommends the best provider later', 'argus-seo' ),
				'manual'      => __( 'I will choose the provider manually', 'argus-seo' ),
			),
			'task_preference_choices' => array(
				'economy'  => __( 'Keep token cost low', 'argus-seo' ),
				'balanced' => __( 'Balance quality and cost', 'argus-seo' ),
				'premium'  => __( 'Prefer stronger models', 'argus-seo' ),
			),
		);
	}

	/**
	 * Return the selected local log retention in days.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return int
	 */
	public static function get_log_retention_days( $options = null ) {
		$options = is_array( $options ) ? $options : self::get_options();
		$days    = isset( $options['log_retention_days'] ) ? absint( $options['log_retention_days'] ) : 15;

		return min( 90, max( 3, $days ) );
	}

	/**
	 * Return stored options merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_options() {
		$options = Argus_Panoptes_Data_Store::get_settings();
		$options = is_array( $options ) ? $options : array();

		return wp_parse_args( $options, self::get_defaults() );
	}

	/**
	 * Ensure profile-required post types stay active in the scan scope.
	 *
	 * @param string[]             $post_types Current post types.
	 * @param array<string, mixed> $profile    Detected site profile.
	 * @return string[]
	 */
	public static function enforce_required_post_types( $post_types, $profile = array() ) {
		$post_types = array_values( array_filter( array_map( 'sanitize_key', (array) $post_types ), 'post_type_exists' ) );
		$required   = array();

		if ( ! empty( $profile['post_types'] ) && in_array( 'product', (array) $profile['post_types'], true ) && post_type_exists( 'product' ) ) {
			$required[] = 'product';
		}

		foreach ( $required as $required_post_type ) {
			if ( ! in_array( $required_post_type, $post_types, true ) ) {
				$post_types[] = $required_post_type;
			}
		}

		return array_values( array_intersect( array_unique( $post_types ), self::get_supported_analysis_post_types() ) );
	}

	/**
	 * Return a single option value.
	 *
	 * @param string $key Option key.
	 * @return mixed
	 */
	public static function get_option( $key ) {
		$options = self::get_options();

		return isset( $options[ $key ] ) ? $options[ $key ] : null;
	}

	/**
	 * Return provider choice labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_provider_choices() {
		$choices   = array();
		$providers = Argus_Panoptes_AI_Registry::get_providers();

		foreach ( $providers as $provider_key => $provider ) {
			$choices[ $provider_key ] = Argus_Panoptes_AI_Registry::get_provider_label( $provider_key );
		}

		return $choices;
	}

	/**
	 * Return default option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return Argus_Panoptes_Site_Settings::get_defaults() + array(
			'native_output_mode'       => 'auto',
			'native_schema_enabled'    => true,
			'native_social_enabled'    => true,
			'native_social_image_id'   => 0,
			'native_home_title'        => '',
			'native_home_description'  => '',
			'analysis_post_types'      => array(),
			'analysis_sample_limit'    => 25,
			'scan_schedule'            => 'disabled',
			'scheduled_ai_enabled'     => false,
			'log_retention_days'       => 15,
			'delete_data_on_uninstall' => false,
			'scan_mode'                => 'smart',
			'ai_analysis_mode'         => 'hybrid',
			'ai_analysis_item_limit'   => 5,
			'ai_provider_route'        => 'auto',
			'ai_provider_mode'         => 'recommended',
			'ai_provider'              => 'chatgpt',
			'ai_task_preference'       => 'balanced',
			'ai_model_chatgpt'         => 'gpt-5-mini',
			'ai_model_gemini'          => 'gemini-2.5-flash-lite',
			'ai_model_claude'          => 'claude-sonnet-4-6',
			'openai_api_key'           => '',
			'gemini_api_key'           => '',
			'claude_api_key'           => '',
			'panoptes_install_id'      => '',
			'ai_connection_statuses'   => array(),
		);
	}

	/**
	 * Persist one connection test result.
	 *
	 * @param string               $provider Provider slug.
	 * @param array<string, mixed> $status   Status payload.
	 */
	public static function update_connection_status( $provider, $status ) {
		$options = self::get_options();

		if ( ! isset( $options['ai_connection_statuses'] ) || ! is_array( $options['ai_connection_statuses'] ) ) {
			$options['ai_connection_statuses'] = array();
		}

		$options['ai_connection_statuses'][ $provider ] = array(
			'status'    => isset( $status['status'] ) ? $status['status'] : 'error',
			'message'   => isset( $status['message'] ) ? $status['message'] : '',
			'tested_at' => isset( $status['tested_at'] ) ? (int) $status['tested_at'] : time(),
			'model'     => isset( $status['model'] ) ? $status['model'] : '',
		);

		Argus_Panoptes_Data_Store::save_settings( $options );
	}

	/**
	 * Save settings via the plugin's custom table store.
	 */
	public function handle_save_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to save Argus SEO settings.', 'argus-seo' ) );
		}

		check_admin_referer( self::SAVE_ACTION );

		$previous_options = self::get_options();
		$input            = isset( $_POST[ self::OPTION_KEY ] ) ? wp_unslash( $_POST[ self::OPTION_KEY ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The next line applies the field-specific sanitizer; recursive text sanitization would corrupt structured settings.
		$options          = $this->sanitize_options( $input );

		if ( ! Argus_Panoptes_Data_Store::save_settings( $options ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'                          => 'argus-seo-settings',
						'argus_panoptes_settings_saved' => 'error',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$cache = new Argus_Panoptes_Cache_Compatibility();
		$cache->purge_native_settings( $previous_options, $options );

		Argus_Panoptes_Scheduler::sync_settings_schedule( $options );
		Argus_Panoptes_Data_Store::run_maintenance();
		Argus_Panoptes_Logger::info(
			'activity',
			'settings_saved',
			__( 'Panoptes settings were updated.', 'argus-seo' ),
			$this->get_settings_log_context( $previous_options, $options )
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                          => 'argus-seo-settings',
					'argus_panoptes_settings_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Return the current settings notice from the request.
	 *
	 * @return array<string, mixed>
	 */
	public function get_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['argus_panoptes_settings_saved'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'error' === sanitize_key( wp_unslash( $_GET['argus_panoptes_settings_saved'] ) ) ) {
			return array(
				'success' => false,
				'message' => __( 'Panoptes settings could not be fully saved because of a database error. Review the values below and try again.', 'argus-seo' ),
			);
		}

		$invalid = get_transient( 'argus_site_settings_errors_' . get_current_user_id() );
		if ( is_array( $invalid ) && $invalid ) {
			delete_transient( 'argus_site_settings_errors_' . get_current_user_id() );
			$labels = array(
				'verify_google' => __( 'Google verification code', 'argus-seo' ),
				'verify_bing'   => __( 'Bing verification code', 'argus-seo' ),
				'gtm_id'        => __( 'GTM container ID', 'argus-seo' ),
				'ga4_id'        => __( 'GA4 Measurement ID', 'argus-seo' ),
				'robots_rules'  => __( 'robots.txt rules (unrecognised lines were removed)', 'argus-seo' ),
			);
			$names  = array();
			foreach ( $invalid as $key ) {
				if ( isset( $labels[ $key ] ) ) {
					$names[] = $labels[ $key ];
				}
			}
			return array(
				'success' => false,
				/* translators: %s: comma-separated field names. */
				'message' => sprintf( __( 'Settings were saved, but these values were invalid and were not accepted: %s.', 'argus-seo' ), implode( ', ', $names ) ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'Panoptes settings were saved successfully.', 'argus-seo' ),
		);
	}

	/**
	 * Return safe log context for a settings update.
	 *
	 * @param array<string, mixed> $previous_options Previous settings.
	 * @param array<string, mixed> $options          Saved settings.
	 * @return array<string, mixed>
	 */
	private function get_settings_log_context( $previous_options, $options ) {
		$changed_keys = array();
		$safe_keys    = array(
			'analysis_post_types',
			'scan_schedule',
			'scheduled_ai_enabled',
			'log_retention_days',
			'scan_mode',
			'ai_analysis_mode',
			'ai_analysis_item_limit',
			'ai_provider_route',
			'ai_provider_mode',
			'ai_provider',
			'ai_task_preference',
		);

		foreach ( $safe_keys as $key ) {
			$previous_value = isset( $previous_options[ $key ] ) ? $previous_options[ $key ] : null;
			$current_value  = isset( $options[ $key ] ) ? $options[ $key ] : null;

			if ( wp_json_encode( $previous_value ) !== wp_json_encode( $current_value ) ) {
				$changed_keys[] = $key;
			}
		}

		return array(
			'changed_keys'           => $changed_keys,
			'analysis_post_types'    => isset( $options['analysis_post_types'] ) ? (array) $options['analysis_post_types'] : array(),
			'scan_schedule'          => isset( $options['scan_schedule'] ) ? (string) $options['scan_schedule'] : 'disabled',
			'log_retention_days'     => self::get_log_retention_days( $options ),
			'scan_mode'              => self::get_scan_mode( $options ),
			'ai_analysis_mode'       => isset( $options['ai_analysis_mode'] ) ? (string) $options['ai_analysis_mode'] : '',
			'ai_analysis_item_limit' => isset( $options['ai_analysis_item_limit'] ) ? (int) $options['ai_analysis_item_limit'] : 0,
			'ai_provider_route'      => self::get_ai_provider_route( $options ),
			'ai_provider_mode'       => isset( $options['ai_provider_mode'] ) ? (string) $options['ai_provider_mode'] : '',
			'ai_provider'            => isset( $options['ai_provider'] ) ? (string) $options['ai_provider'] : '',
			'ai_task_preference'     => isset( $options['ai_task_preference'] ) ? (string) $options['ai_task_preference'] : '',
		);
	}

	/**
	 * Return content types available for analysis settings.
	 *
	 * @return array<string, string>
	 */
	private function get_post_type_choices() {
		$choices = array();
		foreach ( self::get_supported_analysis_post_types() as $post_type ) {
			$choices[ $post_type ] = $this->get_post_type_label( $post_type );
		}
		return $choices;
	}

	/** Discover public, queryable content only; never attachments or internal records. */
	public static function get_supported_analysis_post_types() {
		$types = get_post_types(
			array(
				'public'             => true,
				'publicly_queryable' => true,
			),
			'names'
		);
		// WordPress pages are publicly viewable despite publicly_queryable=false.
		if ( post_type_exists( 'page' ) ) {
			$types[] = 'page';
		}
		// Salient sections and WPBakery parameters are reusable layout records, not pages.
		// Their registrations can advertise public visibility in logged-in requests.
		$internal_types = array( 'attachment', 'salient_g_sections', 'wpb_gutenberg_param' );
		return array_values( array_diff( array_unique( $types ), $internal_types ) );
	}

	/**
	 * Return a readable label for a post type.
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
	 * Return a readable availability label for one provider.
	 *
	 * @param array<string, mixed> $provider Provider definition.
	 * @return string
	 */
	private function get_provider_availability_text( $provider ) {
		if ( ! empty( $provider['available_in'] ) && in_array( 'free', (array) $provider['available_in'], true ) && in_array( 'paid', (array) $provider['available_in'], true ) ) {
			return __( 'Available in free and paid editions.', 'argus-seo' );
		}

		if ( ! empty( $provider['available_in'] ) && in_array( 'paid', (array) $provider['available_in'], true ) ) {
			return __( 'Available in paid editions.', 'argus-seo' );
		}

		return __( 'Availability depends on this site build.', 'argus-seo' );
	}

	/**
	 * Apply one simplified scan mode preset to the underlying AI settings.
	 *
	 * @param array<string, mixed> $options   Settings payload.
	 * @param string               $scan_mode Simplified scan mode.
	 */
	private static function apply_scan_mode_preset( &$options, $scan_mode ) {
		switch ( $scan_mode ) {
			case 'simple':
				$options['ai_analysis_mode']       = 'heuristic';
				$options['ai_analysis_item_limit'] = 1;
				$options['ai_task_preference']     = 'economy';
				break;

			case 'full':
				$options['ai_analysis_mode']       = 'ai';
				$options['ai_analysis_item_limit'] = 12;
				$options['ai_task_preference']     = 'premium';
				break;

			case 'smart':
			default:
				$options['ai_analysis_mode']       = 'hybrid';
				$options['ai_analysis_item_limit'] = 5;
				$options['ai_task_preference']     = 'balanced';
				break;
		}
	}

	/**
	 * Apply one simplified provider route choice.
	 *
	 * @param array<string, mixed> $options           Settings payload.
	 * @param string               $provider_route    Route choice.
	 * @param array<int, string>   $allowed_providers Allowed providers.
	 */
	private static function apply_provider_route_choice( &$options, $provider_route, $allowed_providers ) {
		if ( 'auto' === $provider_route ) {
			$options['ai_provider_route'] = 'auto';
			$options['ai_provider_mode']  = 'recommended';
			$options['ai_provider']       = 'chatgpt';
			return;
		}

		if ( in_array( $provider_route, $allowed_providers, true ) ) {
			$options['ai_provider_route'] = $provider_route;
			$options['ai_provider_mode']  = 'manual';
			$options['ai_provider']       = $provider_route;
		}
	}
}
