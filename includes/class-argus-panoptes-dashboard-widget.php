<?php
/**
 * WordPress dashboard widget services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render a lightweight Panoptes snapshot on the main WordPress dashboard.
 */
final class Argus_Panoptes_Dashboard_Widget {

	/**
	 * Dashboard widget ID.
	 */
	private const WIDGET_ID = 'argus_panoptes_dashboard_widget';

	/**
	 * SEO integrations service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Site analyzer service.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_SEO_Integrations $seo_integrations SEO integrations service.
	 * @param Argus_Panoptes_Site_Analyzer    $site_analyzer    Site analyzer service.
	 */
	public function __construct( $seo_integrations, $site_analyzer ) {
		$this->seo_integrations = $seo_integrations instanceof Argus_Panoptes_SEO_Integrations ? $seo_integrations : new Argus_Panoptes_SEO_Integrations();
		$this->site_analyzer    = $site_analyzer instanceof Argus_Panoptes_Site_Analyzer ? $site_analyzer : new Argus_Panoptes_Site_Analyzer( $this->seo_integrations );
	}

	/**
	 * Register widget hooks.
	 */
	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	/**
	 * Register the WordPress dashboard widget for site admins.
	 */
	public function register_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'Argus SEO Snapshot', 'argus-seo' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Render widget content.
	 */
	public function render_widget() {
		$widget_data = $this->get_widget_data();

		if ( empty( $widget_data['latest_scan'] ) ) {
			$this->render_empty_state( $widget_data );
			return;
		}

		$latest_scan       = $widget_data['latest_scan'];
		$score_tone        = $this->get_score_tone( isset( $latest_scan['site_score'] ) ? (int) $latest_scan['site_score'] : 0 );
		$search_visibility = ! empty( $widget_data['search_visibility_blocked'] )
			? __( 'Search engines discouraged', 'argus-seo' )
			: __( 'Search engines allowed', 'argus-seo' );
		?>
		<div class="argus-seo-wp-widget">
			<div class="argus-seo-wp-widget-grid">
				<div class="argus-seo-wp-widget-stat">
					<span class="argus-seo-wp-widget-label"><?php esc_html_e( 'Profile', 'argus-seo' ); ?></span>
					<strong><?php echo esc_html( isset( $widget_data['profile_label'] ) ? $widget_data['profile_label'] : __( 'Unknown', 'argus-seo' ) ); ?></strong>
				</div>
				<div class="argus-seo-wp-widget-stat">
					<span class="argus-seo-wp-widget-label"><?php esc_html_e( 'Panoptes Score', 'argus-seo' ); ?></span>
					<strong class="argus-seo-wp-widget-score argus-seo-wp-widget-score-<?php echo esc_attr( $score_tone ); ?>">
						<?php echo esc_html( number_format_i18n( isset( $latest_scan['site_score'] ) ? (int) $latest_scan['site_score'] : 0 ) ); ?>/100
					</strong>
				</div>
				<div class="argus-seo-wp-widget-stat">
					<span class="argus-seo-wp-widget-label"><?php esc_html_e( 'Issues', 'argus-seo' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( isset( $latest_scan['issue_total'] ) ? (int) $latest_scan['issue_total'] : 0 ) ); ?></strong>
				</div>
				<div class="argus-seo-wp-widget-stat">
					<span class="argus-seo-wp-widget-label"><?php esc_html_e( 'Pending Suggestions', 'argus-seo' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( isset( $widget_data['pending_suggestions'] ) ? (int) $widget_data['pending_suggestions'] : 0 ) ); ?></strong>
				</div>
			</div>

			<ul class="argus-seo-wp-widget-meta">
				<li>
					<strong><?php esc_html_e( 'SEO target:', 'argus-seo' ); ?></strong>
					<?php echo esc_html( isset( $widget_data['integration_label'] ) ? $widget_data['integration_label'] : __( 'Argus SEO Native Meta', 'argus-seo' ) ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Visibility:', 'argus-seo' ); ?></strong>
					<?php echo esc_html( $search_visibility ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Last scan:', 'argus-seo' ); ?></strong>
					<?php echo esc_html( $this->get_scan_time_label( isset( $latest_scan['created_at'] ) ? (string) $latest_scan['created_at'] : '' ) ); ?>
				</li>
			</ul>

			<p class="argus-seo-wp-widget-actions">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo' ) ); ?>">
					<?php esc_html_e( 'Open Argus Dashboard', 'argus-seo' ); ?>
				</a>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-suggestions' ) ); ?>">
					<?php esc_html_e( 'Open Suggestions', 'argus-seo' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render a first-run widget state.
	 *
	 * @param array<string, mixed> $widget_data Prepared widget data.
	 */
	private function render_empty_state( $widget_data ) {
		?>
		<div class="argus-seo-wp-widget">
			<p class="argus-seo-wp-widget-empty">
				<?php esc_html_e( 'Panoptes has not stored a scan snapshot yet. Run a scan from Scan History to generate the first audit.', 'argus-seo' ); ?>
			</p>
			<ul class="argus-seo-wp-widget-meta">
				<li>
					<strong><?php esc_html_e( 'Detected profile:', 'argus-seo' ); ?></strong>
					<?php echo esc_html( isset( $widget_data['profile_label'] ) ? $widget_data['profile_label'] : __( 'Unknown', 'argus-seo' ) ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'SEO target:', 'argus-seo' ); ?></strong>
					<?php echo esc_html( isset( $widget_data['integration_label'] ) ? $widget_data['integration_label'] : __( 'Argus SEO Native Meta', 'argus-seo' ) ); ?>
				</li>
			</ul>
			<p class="argus-seo-wp-widget-actions">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history' ) ); ?>">
					<?php esc_html_e( 'Run First Scan', 'argus-seo' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Prepare lightweight dashboard widget data.
	 *
	 * @return array<string, mixed>
	 */
	private function get_widget_data() {
		$recent_scans        = Argus_Panoptes_Data_Store::get_recent_scans( 1 );
		$latest_scan         = ! empty( $recent_scans[0] ) ? $recent_scans[0] : array();
		$suggestion_counts   = Argus_Panoptes_Data_Store::get_suggestion_status_counts( '', ( new Argus_Panoptes_WooCommerce_Support() )->get_core_store_page_ids() );
		$pending_count       = isset( $suggestion_counts['pending'] ) ? (int) $suggestion_counts['pending'] : 0;
		$approved_count      = isset( $suggestion_counts['approved'] ) ? (int) $suggestion_counts['approved'] : 0;
		$pending_suggestions = $pending_count + $approved_count;
		$profile             = ! empty( $latest_scan['profile_label'] ) ? array( 'label' => $latest_scan['profile_label'] ) : $this->site_analyzer->get_detected_profile();
		$active_integration  = $this->seo_integrations->get_active_integration();
		$integration_label   = ! empty( $active_integration['label'] ) ? (string) $active_integration['label'] : __( 'Argus SEO Native Meta', 'argus-seo' );
		$search_visibility   = (int) get_option( 'blog_public', 1 ) <= 0;

		return array(
			'latest_scan'               => $latest_scan,
			'profile_label'             => isset( $profile['label'] ) ? (string) $profile['label'] : __( 'Unknown', 'argus-seo' ),
			'integration_label'         => $integration_label,
			'pending_suggestions'       => $pending_suggestions,
			'search_visibility_blocked' => $search_visibility,
		);
	}

	/**
	 * Return a human widget label for the last stored scan timestamp.
	 *
	 * @param string $created_at GMT datetime.
	 * @return string
	 */
	private function get_scan_time_label( $created_at ) {
		$created_at = trim( (string) $created_at );

		if ( '' === $created_at ) {
			return __( 'Not available', 'argus-seo' );
		}

		$timestamp = strtotime( $created_at . ' UTC' );

		if ( ! $timestamp ) {
			return __( 'Not available', 'argus-seo' );
		}

		return sprintf(
			/* translators: 1: absolute datetime, 2: relative time diff. */
			__( '%1$s (%2$s ago)', 'argus-seo' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ),
			human_time_diff( $timestamp, current_datetime()->getTimestamp() )
		);
	}

	/**
	 * Return a basic score tone for widget badges.
	 *
	 * @param int $score Score value.
	 * @return string
	 */
	private function get_score_tone( $score ) {
		if ( $score >= 90 ) {
			return 'excellent';
		}

		if ( $score >= 75 ) {
			return 'strong';
		}

		if ( $score >= 60 ) {
			return 'fair';
		}

		return 'risk';
	}
}
