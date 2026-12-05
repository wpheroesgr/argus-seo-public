<?php
/**
 * Scan history services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provide stored scan history and findings for the admin UI.
 */
final class Argus_Panoptes_Scan_History {

	/**
	 * AJAX action for manual history scans.
	 */
	private const SCAN_ACTION = 'argus_panoptes_run_history_scan';

	/**
	 * Maximum recent scans shown in the history screen.
	 */
	private const SCAN_LIMIT = 12;

	/**
	 * Site analyzer instance.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_Site_Analyzer $site_analyzer Site analyzer.
	 */
	public function __construct( $site_analyzer ) {
		$this->site_analyzer = $site_analyzer;
	}

	/**
	 * Register scan history hooks.
	 */
	public function register() {
		add_action( 'wp_ajax_' . self::SCAN_ACTION, array( $this, 'handle_scan_request' ) );
	}

	/**
	 * Return data for the scan history screen.
	 *
	 * @return array<string, mixed>
	 */
	public function get_view_data() {
		$scans            = Argus_Panoptes_Data_Store::get_recent_scans( self::SCAN_LIMIT );
		$selected_scan_id = $this->get_selected_scan_id( $scans );
		$selected_scan    = $selected_scan_id > 0 ? Argus_Panoptes_Data_Store::get_scan( $selected_scan_id ) : array();
		$findings         = $selected_scan_id > 0 ? Argus_Panoptes_Data_Store::get_findings_for_scan( $selected_scan_id, 0 ) : array();

		if ( ! empty( $selected_scan['ai_reviews'] ) ) {
			$selected_scan['ai_reviews'] = array_values(
				array_filter(
					$selected_scan['ai_reviews'],
					static function ( $entry ) {
						$id   = (int) ( $entry['post_id'] ?? 0 );
						$post = $id > 0 ? get_post( $id ) : null;
						return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password
							&& is_post_publicly_viewable( $post ) && current_user_can( 'edit_post', $id );
					}
				)
			);
		}

		return array(
			'scans'            => $scans,
			'selected_scan_id' => $selected_scan_id,
			'selected_scan'    => $selected_scan,
			'findings'         => $findings,
			'finding_groups'   => $this->group_findings_by_content( $findings ),
			'scan_runner'      => $this->get_scan_runner_data(),
		);
	}

	/**
	 * Return manual scan runner data for the admin UI.
	 *
	 * @return array<string, mixed>
	 */
	private function get_scan_runner_data() {
		return array(
			'action'  => self::SCAN_ACTION,
			'nonce'   => wp_create_nonce( self::SCAN_ACTION ),
			'strings' => array(
				'idle'       => __( 'Ready to run a fresh Panoptes scan snapshot.', 'argus-seo' ),
				'starting'   => __( 'Preparing the scan request...', 'argus-seo' ),
				'scanning'   => __( 'Panoptes is scanning your current content profile...', 'argus-seo' ),
				'finalizing' => __( 'Saving the snapshot and refreshing scan history...', 'argus-seo' ),
				'complete'   => __( 'Scan complete. Opening the latest snapshot...', 'argus-seo' ),
				'error'      => __( 'Panoptes could not complete the scan right now.', 'argus-seo' ),
				'button'     => __( 'Scan now', 'argus-seo' ),
				'running'    => __( 'Scanning...', 'argus-seo' ),
			),
		);
	}

	/**
	 * Handle one manual scan request from the history screen.
	 */
	public function handle_scan_request() {
		check_ajax_referer( self::SCAN_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to run a Panoptes scan.', 'argus-seo' ),
				),
				403
			);
		}

		$before_scans = Argus_Panoptes_Data_Store::get_recent_scans( 1 );
		$before_id    = ! empty( $before_scans[0]['id'] ) ? (int) $before_scans[0]['id'] : 0;
		// Exact allowlist: only the literal string 1 grants consent; do not coerce other values.
		$allow_ai  = isset( $_POST['allow_ai'] ) && '1' === wp_unslash( $_POST['allow_ai'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict comparison validates the only permitted value after nonce and capability checks.
		$dashboard = $this->site_analyzer->run_scan( $allow_ai );
		if ( is_wp_error( $dashboard ) ) {
			wp_send_json_error( array( 'message' => $dashboard->get_error_message() ), 409 );
		}
		$after_scans = Argus_Panoptes_Data_Store::get_recent_scans( 1 );
		$after_id    = ! empty( $after_scans[0]['id'] ) ? (int) $after_scans[0]['id'] : 0;
		$created_new = $after_id > 0 && $after_id !== $before_id;
		$summary     = isset( $dashboard['summary'] ) && is_array( $dashboard['summary'] ) ? $dashboard['summary'] : array();

		wp_send_json_success(
			array(
				'ai_execution' => isset( $dashboard['ai_execution'] ) ? $dashboard['ai_execution'] : array(),
				'scan_id'      => $after_id,
				'selected_url' => $after_id > 0 ? admin_url( 'admin.php?page=argus-seo-history&scan_id=' . $after_id ) : admin_url( 'admin.php?page=argus-seo-history' ),
				'created_new'  => $created_new,
				'message'      => ! empty( $dashboard['ai_execution']['failed'] ) || ! empty( $dashboard['ai_execution']['skipped'] )
					? __( 'Local scan completed. Some AI reviews failed or were skipped; inspect the execution counts. No automatic retry was made.', 'argus-seo' )
					: ( $created_new
					? __( 'Panoptes stored a fresh scan snapshot.', 'argus-seo' )
					: __( 'Panoptes completed the scan. The latest snapshot was kept because no major content changes were detected.', 'argus-seo' ) ),
				'summary'      => array(
					'site_score'    => isset( $summary['site_score'] ) ? (int) $summary['site_score'] : 0,
					'issue_total'   => isset( $summary['issue_total'] ) ? (int) $summary['issue_total'] : 0,
					'scanned_total' => isset( $summary['scanned_total'] ) ? (int) $summary['scanned_total'] : 0,
				),
			)
		);
	}

	/**
	 * Group findings by content item for a clearer history view.
	 *
	 * @param array<int, array<string, mixed>> $findings Flat findings list.
	 * @return array<int, array<string, mixed>>
	 */
	private function group_findings_by_content( $findings ) {
		$groups = array();

		foreach ( $findings as $finding ) {
			$post_id       = isset( $finding['post_id'] ) ? (int) $finding['post_id'] : 0;
			$content_type  = isset( $finding['content_label'] ) ? (string) $finding['content_label'] : '';
			$content_title = isset( $finding['content_title'] ) ? (string) $finding['content_title'] : '';
			$group_key     = $post_id > 0 ? 'post_' . $post_id : md5( $content_type . '|' . $content_title );

			if ( ! isset( $groups[ $group_key ] ) ) {
				$groups[ $group_key ] = array(
					'post_id'          => $post_id,
					'post_type'        => isset( $finding['post_type'] ) ? (string) $finding['post_type'] : '',
					'content_label'    => $content_type,
					'content_title'    => $content_title,
					// Scheduled scans store no link: it depends on the user who views it.
					'edit_link'        => $post_id > 0 ? (string) get_edit_post_link( $post_id, '' ) : ( isset( $finding['edit_link'] ) ? (string) $finding['edit_link'] : '' ),
					'item_score'       => isset( $finding['item_score'] ) ? (int) $finding['item_score'] : 0,
					'item_score_label' => isset( $finding['item_score_label'] ) ? (string) $finding['item_score_label'] : '',
					'item_score_tone'  => isset( $finding['item_score_tone'] ) ? (string) $finding['item_score_tone'] : 'fair',
					'severity'         => isset( $finding['severity'] ) ? (string) $finding['severity'] : 'notice',
					'severity_label'   => isset( $finding['severity_label'] ) ? (string) $finding['severity_label'] : __( 'Notice', 'argus-seo' ),
					'findings'         => array(),
				);
			}

			if ( $this->compare_severity( isset( $finding['severity'] ) ? (string) $finding['severity'] : 'notice', $groups[ $group_key ]['severity'] ) > 0 ) {
				$groups[ $group_key ]['severity']       = isset( $finding['severity'] ) ? (string) $finding['severity'] : 'notice';
				$groups[ $group_key ]['severity_label'] = isset( $finding['severity_label'] ) ? (string) $finding['severity_label'] : __( 'Notice', 'argus-seo' );
			}

			$groups[ $group_key ]['findings'][] = $finding;
		}

		return array_values( $groups );
	}

	/**
	 * Compare severity values.
	 *
	 * @param string $left  Left severity.
	 * @param string $right Right severity.
	 * @return int
	 */
	private function compare_severity( $left, $right ) {
		$ranks = array(
			'notice'   => 1,
			'warning'  => 2,
			'critical' => 3,
		);

		return ( isset( $ranks[ $left ] ) ? $ranks[ $left ] : 0 ) - ( isset( $ranks[ $right ] ) ? $ranks[ $right ] : 0 );
	}

	/**
	 * Return the currently selected scan ID.
	 *
	 * @param array<int, array<string, mixed>> $scans Recent scans.
	 * @return int
	 */
	private function get_selected_scan_id( $scans ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested_scan_id = isset( $_GET['scan_id'] ) ? absint( wp_unslash( $_GET['scan_id'] ) ) : 0;

		if ( $requested_scan_id > 0 ) {
			foreach ( $scans as $scan ) {
				if ( isset( $scan['id'] ) && (int) $scan['id'] === $requested_scan_id ) {
					return $requested_scan_id;
				}
			}
		}

		return ! empty( $scans[0]['id'] ) ? (int) $scans[0]['id'] : 0;
	}
}
