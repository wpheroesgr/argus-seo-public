<?php
/**
 * Scheduled scan services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule and run background Panoptes scans with WP-Cron.
 */
final class Argus_Panoptes_Scheduler {

	/**
	 * Cron hook name for scheduled scans.
	 */
	private const CRON_HOOK = 'argus_panoptes_run_scheduled_scan';

	/**
	 * Delay the first scheduled scan slightly after configuration.
	 */
	private const FIRST_RUN_DELAY = 300;

	/**
	 * Site analyzer service.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_Site_Analyzer|null $site_analyzer Site analyzer service.
	 */
	public function __construct( $site_analyzer = null ) {
		$this->site_analyzer = $site_analyzer instanceof Argus_Panoptes_Site_Analyzer ? $site_analyzer : new Argus_Panoptes_Site_Analyzer();
	}

	/**
	 * Register scheduler hooks.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
		add_action( 'init', array( __CLASS__, 'sync_settings_schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled_scan' ) );
	}

	/**
	 * Register additional cron intervals.
	 *
	 * @param array<string, array<string, mixed>> $schedules Registered schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_cron_schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'argus-seo' ),
			);
		}

		return $schedules;
	}

	/**
	 * Return available scan schedule choices.
	 *
	 * @return array<string, string>
	 */
	public static function get_frequency_choices() {
		return array(
			'disabled'   => __( 'Disabled (manual scans only)', 'argus-seo' ),
			'twicedaily' => __( 'Twice daily', 'argus-seo' ),
			'daily'      => __( 'Daily', 'argus-seo' ),
			'weekly'     => __( 'Weekly', 'argus-seo' ),
		);
	}

	/**
	 * Return the selected scheduled scan frequency.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return string
	 */
	public static function get_selected_frequency( $options = null ) {
		$options   = is_array( $options ) ? $options : Argus_Panoptes_Settings::get_options();
		$choices   = self::get_frequency_choices();
		$frequency = isset( $options['scan_schedule'] ) ? (string) $options['scan_schedule'] : 'disabled';

		return isset( $choices[ $frequency ] ) ? $frequency : 'disabled';
	}

	/**
	 * Sync WP-Cron with the current scheduled scan preference.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 */
	public static function sync_settings_schedule( $options = null ) {
		$frequency = self::get_selected_frequency( $options );
		if ( 'disabled' === $frequency ) {
			self::clear_scheduled_scan();
			return;
		}

		$event = wp_get_scheduled_event( self::CRON_HOOK );

		if ( $event instanceof stdClass && isset( $event->schedule ) && $event->schedule === $frequency ) {
			return;
		}

		self::clear_scheduled_scan();
		wp_schedule_event( time() + self::FIRST_RUN_DELAY, $frequency, self::CRON_HOOK );
	}

	/**
	 * Return a human summary for the current scan schedule.
	 *
	 * @param array<string, mixed>|null $options Optional settings payload.
	 * @return array<string, mixed>
	 */
	public static function get_schedule_summary( $options = null ) {
		$frequency      = self::get_selected_frequency( $options );
		$choices        = self::get_frequency_choices();
		$next_timestamp = wp_next_scheduled( self::CRON_HOOK );
		$next_label     = __( 'Will be scheduled shortly', 'argus-seo' );

		if ( 'disabled' === $frequency ) {
			$next_timestamp = 0;
			$next_label     = __( 'Manual scans only', 'argus-seo' );
		}

		if ( $next_timestamp > 0 ) {
			$next_label = sprintf(
				/* translators: 1: absolute datetime, 2: relative diff. */
				__( '%1$s (%2$s)', 'argus-seo' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_timestamp ),
				sprintf(
					/* translators: %s: relative time diff. */
					__( 'in %s', 'argus-seo' ),
					human_time_diff( time(), $next_timestamp )
				)
			);
		}

		return array(
			'frequency'       => $frequency,
			'frequency_label' => isset( $choices[ $frequency ] ) ? $choices[ $frequency ] : __( 'Daily', 'argus-seo' ),
			'next_run'        => $next_timestamp > 0 ? (int) $next_timestamp : 0,
			'next_run_label'  => $next_label,
			'is_scheduled'    => 'disabled' !== $frequency && $next_timestamp > 0,
		);
	}

	/**
	 * Run one scheduled scan in the background.
	 */
	public function run_scheduled_scan() {
		if ( 'disabled' === self::get_selected_frequency() ) {
			return;
		}

		try {
			$options        = Argus_Panoptes_Settings::get_options();
			$dashboard_data = $this->site_analyzer->run_scan( ! empty( $options['scheduled_ai_enabled'] ), 'scheduled' );

			if ( is_wp_error( $dashboard_data ) ) {
				Argus_Panoptes_Logger::info( 'activity', 'scheduled_scan_skipped', $dashboard_data->get_error_message() );
				return;
			}

			Argus_Panoptes_Logger::info(
				'activity',
				'scheduled_scan_completed',
				! empty( $dashboard_data['ai_execution']['failed'] ) || ! empty( $dashboard_data['ai_execution']['skipped'] )
					? __( 'Scheduled local scan completed; some AI reviews failed or were skipped. No automatic retry was made.', 'argus-seo' )
					: __( 'Panoptes completed a scheduled background scan.', 'argus-seo' ),
				array(
					'ai_execution'  => isset( $dashboard_data['ai_execution'] ) ? $dashboard_data['ai_execution'] : array(),
					'site_score'    => isset( $dashboard_data['summary']['site_score'] ) ? (int) $dashboard_data['summary']['site_score'] : 0,
					'issue_total'   => isset( $dashboard_data['summary']['issue_total'] ) ? (int) $dashboard_data['summary']['issue_total'] : 0,
					'scanned_total' => isset( $dashboard_data['summary']['scanned_total'] ) ? (int) $dashboard_data['summary']['scanned_total'] : 0,
					'frequency'     => self::get_selected_frequency(),
				)
			);
		} catch ( Throwable $throwable ) {
			Argus_Panoptes_Logger::error(
				'system',
				'scheduled_scan_failed',
				__( 'Panoptes scheduled scan failed.', 'argus-seo' ),
				array(
					'frequency' => self::get_selected_frequency(),
					'error'     => $throwable->getMessage(),
				)
			);
		}
	}

	/**
	 * Clear any scheduled Panoptes scan events.
	 */
	public static function clear_scheduled_scan() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Clear scheduled scans on plugin deactivation.
	 */
	public static function deactivate() {
		self::clear_scheduled_scan();
	}
}
