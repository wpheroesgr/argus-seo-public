<?php
/**
 * Logs screen services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepare local site-admin logs for the Argus SEO admin UI.
 */
final class Argus_Panoptes_Logs {

	/**
	 * Maximum local logs shown in the UI.
	 */
	private const LOG_LIMIT = 80;

	/**
	 * Return data required by the logs screen.
	 *
	 * @return array<string, mixed>
	 */
	public function get_view_data() {
		$filters = $this->get_filters_from_request();
		$logs    = Argus_Panoptes_Data_Store::get_logs(
			array(
				'channel' => $filters['channel'],
				'level'   => $filters['level'],
				'limit'   => self::LOG_LIMIT,
			)
		);

		return array(
			'filters'         => $filters,
			'logs'            => $this->prepare_logs( $logs ),
			'counts'          => Argus_Panoptes_Data_Store::get_log_level_counts( $filters['channel'] ),
			'channel_choices' => $this->get_channel_choices(),
			'level_choices'   => $this->get_level_choices(),
		);
	}

	/**
	 * Return filter values from the current request.
	 *
	 * @return array<string, string>
	 */
	private function get_filters_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$channel = isset( $_GET['log_channel'] ) ? sanitize_key( wp_unslash( $_GET['log_channel'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$level = isset( $_GET['log_level'] ) ? sanitize_key( wp_unslash( $_GET['log_level'] ) ) : '';

		if ( ! array_key_exists( $channel, $this->get_channel_choices() ) ) {
			$channel = '';
		}

		if ( ! array_key_exists( $level, $this->get_level_choices() ) ) {
			$level = '';
		}

		return array(
			'channel' => $channel,
			'level'   => $level,
		);
	}

	/**
	 * Add UI labels to stored logs.
	 *
	 * @param array<int, array<string, mixed>> $logs Raw log rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_logs( $logs ) {
		$prepared = array();
		$channels = $this->get_channel_choices();
		$levels   = $this->get_level_choices();

		foreach ( $logs as $log ) {
			$post_id = isset( $log['post_id'] ) ? (int) $log['post_id'] : 0;
			$post    = $post_id > 0 ? get_post( $post_id ) : null;

			$log['channel_label'] = isset( $channels[ $log['channel'] ] ) ? $channels[ $log['channel'] ] : ucfirst( (string) $log['channel'] );
			$log['level_label']   = isset( $levels[ $log['level'] ] ) ? $levels[ $log['level'] ] : ucfirst( (string) $log['level'] );
			$log['post_title']    = $post instanceof WP_Post ? get_the_title( $post ) : '';
			$log['post_type']     = $post instanceof WP_Post ? (string) $post->post_type : '';
			$log['edit_link']     = $post instanceof WP_Post ? get_edit_post_link( $post_id, '' ) : '';

			$prepared[] = $log;
		}

		return $prepared;
	}

	/**
	 * Return selectable log channels.
	 *
	 * @return array<string, string>
	 */
	private function get_channel_choices() {
		return array(
			''            => __( 'All channels', 'argus-seo' ),
			'activity'    => __( 'Activity', 'argus-seo' ),
			'ai'          => __( 'AI', 'argus-seo' ),
			'integration' => __( 'Integrations', 'argus-seo' ),
			'system'      => __( 'System', 'argus-seo' ),
		);
	}

	/**
	 * Return selectable log levels.
	 *
	 * @return array<string, string>
	 */
	private function get_level_choices() {
		return array(
			''        => __( 'All levels', 'argus-seo' ),
			'info'    => __( 'Info', 'argus-seo' ),
			'warning' => __( 'Warning', 'argus-seo' ),
			'error'   => __( 'Error', 'argus-seo' ),
		);
	}
}
