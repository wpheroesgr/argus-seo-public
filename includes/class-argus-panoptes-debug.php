<?php
/**
 * Debug and diagnostics services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build local diagnostics payloads for live testing and support.
 */
final class Argus_Panoptes_Debug {

	/**
	 * Debug export admin action.
	 */
	private const EXPORT_ACTION = 'argus_panoptes_export_debug';

	/**
	 * Maximum recent log rows shown in the debug screen.
	 */
	private const RECENT_LOG_LIMIT = 12;

	/**
	 * Maximum findings shown from the latest scan.
	 */
	private const FINDING_LIMIT = 6;

	/**
	 * Site analyzer service.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * SEO integrations service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Set debug dependencies.
	 *
	 * @param Argus_Panoptes_Site_Analyzer    $site_analyzer    Site analyzer.
	 * @param Argus_Panoptes_SEO_Integrations $seo_integrations SEO integrations service.
	 */
	public function __construct( $site_analyzer, $seo_integrations ) {
		$this->site_analyzer    = $site_analyzer instanceof Argus_Panoptes_Site_Analyzer ? $site_analyzer : new Argus_Panoptes_Site_Analyzer();
		$this->seo_integrations = $seo_integrations instanceof Argus_Panoptes_SEO_Integrations ? $seo_integrations : new Argus_Panoptes_SEO_Integrations();
	}

	/**
	 * Register debug handlers.
	 */
	public function register() {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export_request' ) );
	}

	/**
	 * Return all data required by the debug screen.
	 *
	 * @return array<string, mixed>
	 */
	public function get_view_data() {
		$payload = $this->build_export_payload();

		return array(
			'export_action' => self::EXPORT_ACTION,
			'summary_text'  => $this->build_summary_text( $payload ),
			'payload'       => $payload,
		);
	}

	/**
	 * Download the current debug payload in JSON or plain text form.
	 */
	public function handle_export_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export Panoptes debug data.', 'argus-seo' ) );
		}

		check_admin_referer( self::EXPORT_ACTION );

		$format  = isset( $_POST['export_format'] ) ? sanitize_key( wp_unslash( $_POST['export_format'] ) ) : 'json';
		$payload = $this->build_export_payload();

		if ( ! in_array( $format, array( 'json', 'txt' ), true ) ) {
			$format = 'json';
		}

		$this->log_export_event( $format, $payload );

		$filename = sprintf(
			'argus-seo-debug-%1$s-%2$s.%3$s',
			$this->get_site_host_slug(),
			gmdate( 'Ymd-His' ),
			$format
		);

		nocache_headers();

		if ( 'txt' === $format ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename=' . $filename );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text file download, not HTML.
			echo $this->build_text_export( $payload );
			exit;
		}

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Build the exportable diagnostics payload.
	 *
	 * @return array<string, mixed>
	 */
	private function build_export_payload() {
		$options        = Argus_Panoptes_Settings::get_options();
		$profile        = $this->site_analyzer->get_detected_profile();
		$recent_scans   = Argus_Panoptes_Data_Store::get_recent_scans( 1 );
		$latest_scan    = ! empty( $recent_scans[0] ) ? $recent_scans[0] : array();
		$latest_scan_id = isset( $latest_scan['id'] ) ? (int) $latest_scan['id'] : 0;
		$findings       = $latest_scan_id > 0 ? Argus_Panoptes_Data_Store::get_findings_for_scan( $latest_scan_id, self::FINDING_LIMIT ) : array();
		$active_plugins = $this->get_active_plugins_snapshot();

		return array(
			'generated_at_gmt' => current_time( 'mysql', true ),
			'site'             => $this->get_site_snapshot(),
			'environment'      => $this->get_environment_snapshot(),
			'plugin'           => $this->get_plugin_snapshot( $options ),
			'content'          => $this->get_content_snapshot( $profile, $options ),
			'integrations'     => $this->get_integrations_snapshot( $active_plugins ),
			'ai'               => $this->get_ai_snapshot( $profile, $latest_scan, $options ),
			'storage'          => Argus_Panoptes_Data_Store::get_storage_overview(),
			'suggestions'      => $this->get_ui_suggestion_counts(),
			'latest_scan'      => $latest_scan,
			'top_findings'     => $findings,
			'recent_logs'      => $this->get_recent_logs_snapshot(),
			'active_plugins'   => $this->get_public_plugins_snapshot( $active_plugins ),
		);
	}

	/**
	 * Return site identity data.
	 *
	 * @return array<string, mixed>
	 */
	private function get_site_snapshot() {
		$search_visibility_blocked = (int) get_option( 'blog_public', 1 ) <= 0;

		return array(
			'name'              => get_bloginfo( 'name' ),
			'home_url'          => home_url( '/' ),
			'site_url'          => site_url( '/' ),
			'locale'            => get_locale(),
			'timezone'          => wp_timezone_string(),
			'environment_type'  => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
			'is_multisite'      => is_multisite(),
			'search_visibility' => array(
				'blocked' => $search_visibility_blocked,
				'label'   => $search_visibility_blocked ? __( 'Discourage search engines', 'argus-seo' ) : __( 'Allow search engines', 'argus-seo' ),
			),
		);
	}

	/**
	 * Return server and WordPress environment data.
	 *
	 * @return array<string, mixed>
	 */
	private function get_environment_snapshot() {
		global $wpdb;

		return array(
			'wordpress_version'  => get_bloginfo( 'version' ),
			'php_version'        => PHP_VERSION,
			'db_version'         => method_exists( $wpdb, 'db_version' ) ? $wpdb->db_version() : '',
			'wp_memory_limit'    => defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : '',
			'php_memory_limit'   => (string) ini_get( 'memory_limit' ),
			'max_execution_time' => (int) ini_get( 'max_execution_time' ),
			'wp_debug'           => defined( 'WP_DEBUG' ) ? (bool) WP_DEBUG : false,
			'wp_debug_log'       => defined( 'WP_DEBUG_LOG' ) ? (bool) WP_DEBUG_LOG : false,
			'wp_debug_display'   => defined( 'WP_DEBUG_DISPLAY' ) ? (bool) WP_DEBUG_DISPLAY : false,
			'ext_object_cache'   => function_exists( 'wp_using_ext_object_cache' ) ? wp_using_ext_object_cache() : false,
			'theme'              => $this->get_theme_snapshot(),
			'debug_log'          => $this->get_debug_log_snapshot(),
		);
	}

	/**
	 * Return plugin-specific runtime data.
	 *
	 * @param array<string, mixed> $options Saved options.
	 * @return array<string, mixed>
	 */
	private function get_plugin_snapshot( $options ) {
		$install_id = isset( $options['panoptes_install_id'] ) ? (string) $options['panoptes_install_id'] : '';

		return array(
			'version'             => defined( 'ARGUS_PANOPTES_VERSION' ) ? ARGUS_PANOPTES_VERSION : '',
			'masked_install_id'   => '' !== $install_id ? $this->mask_value( $install_id ) : '',
			'selected_post_types' => isset( $options['analysis_post_types'] ) ? array_values( (array) $options['analysis_post_types'] ) : array(),
			'sample_limit'        => isset( $options['analysis_sample_limit'] ) ? (int) $options['analysis_sample_limit'] : 0,
			'ai_analysis_mode'    => isset( $options['ai_analysis_mode'] ) ? (string) $options['ai_analysis_mode'] : '',
		);
	}

	/**
	 * Return content and scan scope diagnostics.
	 *
	 * @param array<string, mixed> $profile Site profile.
	 * @param array<string, mixed> $options Saved options.
	 * @return array<string, mixed>
	 */
	private function get_content_snapshot( $profile, $options ) {
		$selected_post_types = isset( $options['analysis_post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $options['analysis_post_types'] ) ) ) : array();
		$effective_types     = ! empty( $selected_post_types )
			? $selected_post_types
			: ( isset( $profile['post_types'] ) && is_array( $profile['post_types'] ) ? array_values( $profile['post_types'] ) : $this->seo_integrations->get_supported_post_types() );
		$published_counts    = array();

		foreach ( $effective_types as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}

			$published_counts[ $post_type ] = (int) wp_count_posts( $post_type )->publish;
		}

		return array(
			'detected_profile'     => $profile,
			'effective_post_types' => $effective_types,
			'published_counts'     => $published_counts,
		);
	}

	/**
	 * Return integration and plugin conflict context.
	 *
	 * @param array<int, array<string, mixed>> $active_plugins Active plugin list.
	 * @return array<string, mixed>
	 */
	private function get_integrations_snapshot( $active_plugins ) {
		$seo_integration = $this->seo_integrations->get_active_integration();

		if ( empty( $seo_integration ) ) {
			$seo_integration = array(
				'key'   => 'native',
				'label' => __( 'Argus SEO native metadata', 'argus-seo' ),
			);
		}

		return array(
			'seo_integration'      => array(
				'key'       => isset( $seo_integration['key'] ) ? (string) $seo_integration['key'] : 'native',
				'label'     => isset( $seo_integration['label'] ) ? (string) $seo_integration['label'] : __( 'Argus SEO native metadata', 'argus-seo' ),
				'is_native' => ! empty( $seo_integration['is_native'] ) || 'native' === ( isset( $seo_integration['key'] ) ? $seo_integration['key'] : '' ),
			),
			'woocommerce_active'   => class_exists( 'WooCommerce' ) || function_exists( 'WC' ),
			'cache_plugins'        => $this->get_cache_plugin_snapshot( $active_plugins ),
			'google_tag'           => $this->get_google_tag_snapshot(),
			'supported_post_types' => $this->seo_integrations->get_supported_post_types(),
		);
	}

	/**
	 * Return AI planning and readiness data.
	 *
	 * @param array<string, mixed> $profile     Site profile.
	 * @param array<string, mixed> $latest_scan Latest scan row.
	 * @param array<string, mixed> $options     Saved settings.
	 * @return array<string, mixed>
	 */
	private function get_ai_snapshot( $profile, $latest_scan, $options ) {
		$planner   = new Argus_Panoptes_AI_Planner();
		$plan      = $planner->build_plan(
			$profile,
			isset( $latest_scan['estimated_tokens_scanned'] ) ? (int) $latest_scan['estimated_tokens_scanned'] : 0,
			isset( $latest_scan['estimated_tokens_full'] ) ? (int) $latest_scan['estimated_tokens_full'] : 0,
			isset( $latest_scan['site_score'] ) ? (int) $latest_scan['site_score'] : 0
		);
		$readiness = isset( $plan['provider_readiness'] ) && is_array( $plan['provider_readiness'] ) ? $plan['provider_readiness'] : array();

		foreach ( $readiness as $provider_key => $provider_data ) {
			$readiness[ $provider_key ] = array(
				'label'           => Argus_Panoptes_AI_Registry::get_provider_label( $provider_key ),
				'ready'           => ! empty( $provider_data['ready'] ),
				'status'          => isset( $provider_data['status'] ) ? (string) $provider_data['status'] : '',
				'message'         => isset( $provider_data['message'] ) ? (string) $provider_data['message'] : '',
				'readiness_label' => isset( $provider_data['readiness_label'] ) ? (string) $provider_data['readiness_label'] : '',
				'model'           => isset( $provider_data['model'] ) ? (string) $provider_data['model'] : '',
				'tested_at'       => isset( $provider_data['tested_at'] ) ? (int) $provider_data['tested_at'] : 0,
			);
		}

		return array(
			'analysis_mode'           => isset( $options['ai_analysis_mode'] ) ? (string) $options['ai_analysis_mode'] : '',
			'provider_mode'           => Argus_Panoptes_Settings::get_ai_provider_mode( $options ),
			'selected_provider'       => Argus_Panoptes_Settings::get_selected_ai_provider( $options ),
			'selected_provider_label' => Argus_Panoptes_AI_Registry::get_provider_label( Argus_Panoptes_Settings::get_selected_ai_provider( $options ) ),
			'selected_model'          => Argus_Panoptes_Settings::get_selected_model_for_provider( Argus_Panoptes_Settings::get_selected_ai_provider( $options ), $options ),
			'task_preference'         => Argus_Panoptes_Settings::get_ai_task_preference( $options ),
			'recommended_provider'    => isset( $plan['recommended_provider_label'] ) ? (string) $plan['recommended_provider_label'] : '',
			'recommended_model'       => isset( $plan['recommended_model_label'] ) ? (string) $plan['recommended_model_label'] : '',
			'strategy_message'        => isset( $plan['strategy_message'] ) ? (string) $plan['strategy_message'] : '',
			'provider_readiness'      => $readiness,
		);
	}

	/**
	 * Return a filtered view of the latest warnings and errors.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_recent_logs_snapshot() {
		$logs     = Argus_Panoptes_Data_Store::get_logs(
			array(
				'level' => array( 'warning', 'error' ),
				'limit' => self::RECENT_LOG_LIMIT,
			)
		);
		$filtered = array();

		foreach ( $logs as $log ) {
			$filtered[] = array(
				'created_at' => isset( $log['created_at'] ) ? (string) $log['created_at'] : '',
				'level'      => isset( $log['level'] ) ? (string) $log['level'] : '',
				'channel'    => isset( $log['channel'] ) ? (string) $log['channel'] : '',
				'event_key'  => isset( $log['event_key'] ) ? (string) $log['event_key'] : '',
				'message'    => isset( $log['message'] ) ? (string) $log['message'] : '',
			);
		}

		return $filtered;
	}

	/**
	 * Return active plugin metadata.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_active_plugins_snapshot() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins             = get_plugins();
		$active_plugin_files = array_values( (array) get_option( 'active_plugins', array() ) );

		if ( is_multisite() && is_super_admin() ) {
			$network_active      = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
			$active_plugin_files = array_values( array_unique( array_merge( $active_plugin_files, $network_active ) ) );
		}

		$active_plugins = array();

		foreach ( $active_plugin_files as $plugin_file ) {
			$plugin_data = isset( $plugins[ $plugin_file ] ) ? $plugins[ $plugin_file ] : array();

			$active_plugins[] = array(
				'file'    => (string) $plugin_file,
				'name'    => ! empty( $plugin_data['Name'] ) ? (string) $plugin_data['Name'] : basename( (string) $plugin_file ),
				'version' => ! empty( $plugin_data['Version'] ) ? (string) $plugin_data['Version'] : '',
			);
		}

		usort(
			$active_plugins,
			static function ( $left, $right ) {
				return strcmp( $left['name'], $right['name'] );
			}
		);

		return $active_plugins;
	}

	/**
	 * Strip internal plugin identifiers from the exported plugin snapshot.
	 *
	 * @param array<int, array<string, mixed>> $active_plugins Full active plugin rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_public_plugins_snapshot( $active_plugins ) {
		$public_plugins = array();

		foreach ( $active_plugins as $plugin ) {
			$public_plugins[] = array(
				'name'    => isset( $plugin['name'] ) ? (string) $plugin['name'] : '',
				'version' => isset( $plugin['version'] ) ? (string) $plugin['version'] : '',
			);
		}

		return $public_plugins;
	}

	/**
	 * Return known cache layers from the active plugin list.
	 *
	 * @param array<int, array<string, mixed>> $active_plugins Active plugin list.
	 * @return array<string, mixed>
	 */
	private function get_cache_plugin_snapshot( $active_plugins ) {
		$known_plugins = array(
			'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache',
			'wp-rocket/wp-rocket.php'             => 'WP Rocket',
			'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
			'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
			'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
			'autoptimize/autoptimize.php'         => 'Autoptimize',
			'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
			'sg-cachepress/sg-cachepress.php'     => 'SiteGround Optimizer',
			'breeze/breeze.php'                   => 'Breeze',
			'nitropack/main.php'                  => 'NitroPack',
		);
		$detected      = array();

		foreach ( $active_plugins as $plugin ) {
			$file = isset( $plugin['file'] ) ? (string) $plugin['file'] : '';

			if ( isset( $known_plugins[ $file ] ) ) {
				$detected[] = $known_plugins[ $file ];
			}
		}

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			$detected[] = __( 'External object cache', 'argus-seo' );
		}

		return array_values( array_unique( $detected ) );
	}

	/**
	 * Describe configured tag output without claiming it loaded on a visitor request.
	 *
	 * @return array{state: string, label: string}
	 */
	private function get_google_tag_snapshot() {
		$gtm = Argus_Panoptes_Site_Settings::sanitize_gtm_id( (string) Argus_Panoptes_Settings::get_option( 'gtm_id' ) );
		$ga4 = Argus_Panoptes_Site_Settings::sanitize_ga4_id( (string) Argus_Panoptes_Settings::get_option( 'ga4_id' ) );

		if ( empty( $gtm ) && empty( $ga4 ) ) {
			return array(
				'state' => 'not_configured',
				'label' => __( 'Not configured in Argus', 'argus-seo' ),
			);
		}

		if ( 'store' === Argus_Panoptes_Settings::get_option( 'gtag_mode' ) ) {
			return array(
				'state' => 'store_only',
				'label' => __( 'IDs stored only', 'argus-seo' ),
			);
		}

		if ( 'missing' === Argus_Panoptes_Site_Tags::get_consent_state()['state'] ) {
			return array(
				'state' => 'consent_missing',
				'label' => __( 'Not loaded: consent setup required', 'argus-seo' ),
			);
		}

		return array(
			'state' => 'configured',
			'label' => __( 'Configured in Argus (subject to consent and duplicate detection)', 'argus-seo' ),
		);
	}

	/**
	 * Return the current theme snapshot.
	 *
	 * @return array<string, mixed>
	 */
	private function get_theme_snapshot() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'name'         => $theme->get( 'Name' ),
			'version'      => $theme->get( 'Version' ),
			'stylesheet'   => $theme->get_stylesheet(),
			'template'     => $theme->get_template(),
			'parent_theme' => $parent ? $parent->get( 'Name' ) : '',
		);
	}

	/**
	 * Return wp-content debug log info without exposing filesystem details.
	 *
	 * @return array<string, mixed>
	 */
	private function get_debug_log_snapshot() {
		$debug_log_file = trailingslashit( WP_CONTENT_DIR ) . 'debug.log';
		$exists         = file_exists( $debug_log_file );

		return array(
			'path'         => 'wp-content/debug.log',
			'exists'       => $exists,
			'readable'     => $exists ? is_readable( $debug_log_file ) : false,
			'size_bytes'   => $exists ? (int) filesize( $debug_log_file ) : 0,
			'modified_gmt' => $exists ? gmdate( 'Y-m-d H:i:s', (int) filemtime( $debug_log_file ) ) : '',
		);
	}

	/**
	 * Return a short copyable summary for bug reports.
	 *
	 * @param array<string, mixed> $payload Full diagnostics payload.
	 * @return string
	 */
	private function build_summary_text( $payload ) {
		$lines        = array();
		$site         = isset( $payload['site'] ) ? $payload['site'] : array();
		$environment  = isset( $payload['environment'] ) ? $payload['environment'] : array();
		$plugin       = isset( $payload['plugin'] ) ? $payload['plugin'] : array();
		$content      = isset( $payload['content'] ) ? $payload['content'] : array();
		$integrations = isset( $payload['integrations'] ) ? $payload['integrations'] : array();
		$ai           = isset( $payload['ai'] ) ? $payload['ai'] : array();
		$storage      = isset( $payload['storage'] ) ? $payload['storage'] : array();
		$suggestions  = isset( $payload['suggestions'] ) ? $payload['suggestions'] : array();
		$latest_scan  = isset( $payload['latest_scan'] ) ? $payload['latest_scan'] : array();
		$recent_logs  = isset( $payload['recent_logs'] ) ? (array) $payload['recent_logs'] : array();

		$lines[] = 'Argus SEO Debug Summary';
		$lines[] = 'Generated (GMT): ' . ( isset( $payload['generated_at_gmt'] ) ? $payload['generated_at_gmt'] : '' );
		$lines[] = '';
		$lines[] = 'Site';
		$lines[] = '- Name: ' . ( isset( $site['name'] ) ? $site['name'] : '' );
		$lines[] = '- Home URL: ' . ( isset( $site['home_url'] ) ? $site['home_url'] : '' );
		$lines[] = '- Environment: ' . ( isset( $site['environment_type'] ) ? $site['environment_type'] : '' );
		$lines[] = '- Locale / Timezone: ' . ( isset( $site['locale'] ) ? $site['locale'] : '' ) . ' / ' . ( isset( $site['timezone'] ) ? $site['timezone'] : '' );
		$lines[] = '- Search visibility: ' . ( isset( $site['search_visibility']['label'] ) ? $site['search_visibility']['label'] : '' );
		$lines[] = '';
		$lines[] = 'Runtime';
		$lines[] = '- Argus SEO: ' . ( isset( $plugin['version'] ) ? $plugin['version'] : '' );
		$lines[] = '- WordPress / PHP / DB: ' . ( isset( $environment['wordpress_version'] ) ? $environment['wordpress_version'] : '' ) . ' / ' . ( isset( $environment['php_version'] ) ? $environment['php_version'] : '' ) . ' / ' . ( isset( $environment['db_version'] ) ? $environment['db_version'] : '' );
		$lines[] = '- Theme: ' . ( isset( $environment['theme']['name'] ) ? $environment['theme']['name'] : '' ) . ' ' . ( isset( $environment['theme']['version'] ) ? $environment['theme']['version'] : '' );
		$lines[] = '- WP_DEBUG / LOG: ' . ( ! empty( $environment['wp_debug'] ) ? 'true' : 'false' ) . ' / ' . ( ! empty( $environment['wp_debug_log'] ) ? 'true' : 'false' );
		$lines[] = '';
		$lines[] = 'Panoptes';
		$lines[] = '- Profile: ' . ( isset( $content['detected_profile']['label'] ) ? $content['detected_profile']['label'] : '' );
		$lines[] = '- SEO integration: ' . ( isset( $integrations['seo_integration']['label'] ) ? $integrations['seo_integration']['label'] : '' );
		$lines[] = '- Cache plugins: ' . ( ! empty( $integrations['cache_plugins'] ) ? implode( ', ', (array) $integrations['cache_plugins'] ) : 'None detected' );
		$lines[] = '- Google tag output: ' . ( isset( $integrations['google_tag']['label'] ) ? $integrations['google_tag']['label'] : '' );
		$lines[] = '- AI mode: ' . ( isset( $ai['analysis_mode'] ) ? $ai['analysis_mode'] : '' ) . ' / ' . ( isset( $ai['provider_mode'] ) ? $ai['provider_mode'] : '' );
		$lines[] = '- AI selection: ' . ( isset( $ai['selected_provider_label'] ) ? $ai['selected_provider_label'] : '' ) . ' / ' . ( isset( $ai['selected_model'] ) ? $ai['selected_model'] : '' );
		$lines[] = '- AI recommendation: ' . ( isset( $ai['recommended_provider'] ) ? $ai['recommended_provider'] : '' ) . ' / ' . ( isset( $ai['recommended_model'] ) ? $ai['recommended_model'] : '' );
		$lines[] = '';
		$lines[] = 'Latest Scan';

		if ( empty( $latest_scan ) ) {
			$lines[] = '- No saved scan snapshot yet.';
		} else {
			$lines[] = '- Scan #' . ( isset( $latest_scan['id'] ) ? (int) $latest_scan['id'] : 0 ) . ' at ' . ( isset( $latest_scan['created_at'] ) ? $latest_scan['created_at'] : '' );
			$lines[] = '- Site score / issues / scanned: ' . ( isset( $latest_scan['site_score'] ) ? (int) $latest_scan['site_score'] : 0 ) . ' / ' . ( isset( $latest_scan['issue_total'] ) ? (int) $latest_scan['issue_total'] : 0 ) . ' / ' . ( isset( $latest_scan['scanned_total'] ) ? (int) $latest_scan['scanned_total'] : 0 );
		}

		$lines[] = '';
		$lines[] = 'Suggestions';
		$lines[] = '- Pending / Applied / Dismissed: ' . ( isset( $suggestions['pending'] ) ? (int) $suggestions['pending'] : 0 ) . ' / ' . ( isset( $suggestions['applied'] ) ? (int) $suggestions['applied'] : 0 ) . ' / ' . ( isset( $suggestions['dismissed'] ) ? (int) $suggestions['dismissed'] : 0 );
		$lines[] = '';
		$lines[] = 'Storage';

		foreach ( $storage as $storage_key => $storage_row ) {
			$lines[] = '- ' . $storage_key . ': ' . ( ! empty( $storage_row['exists'] ) ? 'OK' : 'Missing' ) . ' (' . ( isset( $storage_row['row_count'] ) ? (int) $storage_row['row_count'] : 0 ) . ' rows)';
		}

		$lines[] = '';
		$lines[] = 'Recent Warnings / Errors';

		if ( empty( $recent_logs ) ) {
			$lines[] = '- None in the latest local Panoptes logs.';
		} else {
			foreach ( array_slice( $recent_logs, 0, 5 ) as $log ) {
				$lines[] = '- [' . strtoupper( isset( $log['level'] ) ? (string) $log['level'] : 'info' ) . '] ' . ( isset( $log['message'] ) ? $log['message'] : '' );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Return suggestion counts shaped for the simplified admin UI.
	 *
	 * @return array<string, int>
	 */
	private function get_ui_suggestion_counts() {
		$counts             = Argus_Panoptes_Data_Store::get_suggestion_status_counts( '', ( new Argus_Panoptes_WooCommerce_Support() )->get_core_store_page_ids() );
		$counts['pending']  = ( isset( $counts['pending'] ) ? (int) $counts['pending'] : 0 ) + ( isset( $counts['approved'] ) ? (int) $counts['approved'] : 0 );
		$counts['approved'] = 0;

		return $counts;
	}

	/**
	 * Convert the full debug payload into plain text.
	 *
	 * @param array<string, mixed> $payload Diagnostics payload.
	 * @return string
	 */
	private function build_text_export( $payload ) {
		$text  = $this->build_summary_text( $payload );
		$text .= "\n\nFull JSON Snapshot\n";
		$text .= wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return $text;
	}

	/**
	 * Write one local log entry when the admin exports a debug bundle.
	 *
	 * @param string               $format  Requested export format.
	 * @param array<string, mixed> $payload Diagnostics payload.
	 */
	private function log_export_event( $format, $payload ) {
		$latest_scan = isset( $payload['latest_scan'] ) && is_array( $payload['latest_scan'] ) ? $payload['latest_scan'] : array();
		$logs        = isset( $payload['recent_logs'] ) && is_array( $payload['recent_logs'] ) ? $payload['recent_logs'] : array();

		Argus_Panoptes_Logger::info(
			'system',
			'debug_export_generated',
			__( 'Panoptes exported a local debug snapshot for support and live testing.', 'argus-seo' ),
			array(
				'format'                 => $format,
				'latest_scan_id'         => isset( $latest_scan['id'] ) ? (int) $latest_scan['id'] : 0,
				'recent_issue_log_count' => count( $logs ),
			)
		);
	}

	/**
	 * Return the current host in a filename-safe format.
	 *
	 * @return string
	 */
	private function get_site_host_slug() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = is_string( $host ) ? $host : 'site';

		return sanitize_title( $host );
	}

	/**
	 * Mask a stored identifier for safe diagnostics sharing.
	 *
	 * @param string $value Raw identifier.
	 * @return string
	 */
	private function mask_value( $value ) {
		$value  = trim( (string) $value );
		$length = strlen( $value );

		if ( $length <= 8 ) {
			return str_repeat( '*', $length );
		}

		return substr( $value, 0, 4 ) . str_repeat( '*', max( 0, $length - 8 ) ) . substr( $value, -4 );
	}
}
