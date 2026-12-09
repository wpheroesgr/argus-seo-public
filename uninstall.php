<?php
/**
 * Uninstall handler for Argus SEO.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'includes/class-argus-panoptes-data-store.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-argus-panoptes-ai-jobs.php';

/**
 * Clean up the current site. Stored SEO data goes only when the admin chose it in Settings.
 */
function argus_panoptes_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'argus_panoptes_run_scheduled_scan' );
	Argus_Panoptes_AI_Jobs::deactivate();
	delete_option( 'argus_panoptes_ai_scan_lease' );
	delete_transient( 'argus_panoptes_ai_plan' );
	delete_transient( 'argus_panoptes_single_author' );
	delete_transient( 'argus_panoptes_single_post_author' );

	if ( ! Argus_Panoptes_Data_Store::should_delete_data_on_uninstall() ) {
		return;
	}

	Argus_Panoptes_Data_Store::drop_tables();

	foreach ( array( 'argus_panoptes_settings', 'argus_seo_settings', 'argus_panoptes_schema_version', 'argus_panoptes_legacy_migrated', 'argus_panoptes_redirect_count' ) as $option ) {
		delete_option( $option );
	}

	foreach ( array( '_argus_panoptes_meta_title', '_argus_panoptes_meta_description', '_argus_panoptes_ai_review_cache', '_argus_panoptes_native_custom_json_ld' ) as $meta_key ) {
		delete_metadata( 'post', 0, $meta_key, '', true );
	}

	foreach ( array( 'canonical', 'noindex', 'nofollow', 'sitemap_exclude' ) as $suffix ) {
		delete_metadata( 'post', 0, '_argus_panoptes_native_' . $suffix, '', true );
		delete_metadata( 'term', 0, '_argus_panoptes_native_' . $suffix, '', true );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time removal of per-user notice transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_argus_native_notice_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_argus_native_notice_' ) . '%',
			$wpdb->esc_like( 'argus_panoptes_ai_job_' ) . '%',
			$wpdb->esc_like( '_transient_argus_ai_job_preview_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_argus_ai_job_preview_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	$argus_panoptes_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $argus_panoptes_site_ids as $argus_panoptes_site_id ) {
		switch_to_blog( $argus_panoptes_site_id );
		argus_panoptes_uninstall_site();
		restore_current_blog();
	}
} else {
	argus_panoptes_uninstall_site();
}
