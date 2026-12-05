<?php
/**
 * Debug view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$payload         = isset( $debug_data['payload'] ) && is_array( $debug_data['payload'] ) ? $debug_data['payload'] : array();
$summary_text    = isset( $debug_data['summary_text'] ) ? (string) $debug_data['summary_text'] : '';
$site            = isset( $payload['site'] ) ? $payload['site'] : array();
$environment     = isset( $payload['environment'] ) ? $payload['environment'] : array();
$plugin_state    = isset( $payload['plugin'] ) ? $payload['plugin'] : array();
$content         = isset( $payload['content'] ) ? $payload['content'] : array();
$integrations    = isset( $payload['integrations'] ) ? $payload['integrations'] : array();
$ai              = isset( $payload['ai'] ) ? $payload['ai'] : array();
$storage         = isset( $payload['storage'] ) ? $payload['storage'] : array();
$suggestions     = isset( $payload['suggestions'] ) ? $payload['suggestions'] : array();
$latest_scan     = isset( $payload['latest_scan'] ) ? $payload['latest_scan'] : array();
$top_findings    = isset( $payload['top_findings'] ) && is_array( $payload['top_findings'] ) ? $payload['top_findings'] : array();
$recent_logs     = isset( $payload['recent_logs'] ) && is_array( $payload['recent_logs'] ) ? $payload['recent_logs'] : array();
$active_plugins  = isset( $payload['active_plugins'] ) && is_array( $payload['active_plugins'] ) ? $payload['active_plugins'] : array();
$theme           = isset( $environment['theme'] ) && is_array( $environment['theme'] ) ? $environment['theme'] : array();
$debug_log       = isset( $environment['debug_log'] ) && is_array( $environment['debug_log'] ) ? $environment['debug_log'] : array();
$provider_status = isset( $ai['provider_readiness'] ) && is_array( $ai['provider_readiness'] ) ? $ai['provider_readiness'] : array();
?>
<div class="wrap argus-seo-dashboard argus-seo-debug-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Support', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Panoptes Debug', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php esc_html_e( 'Use this screen when testing Argus SEO on a live installation. It collects only the local diagnostics a site admin needs: environment state, integrations, Panoptes storage health, and recent warnings or errors.', 'argus-seo' ); ?>
		</p>
		<p class="argus-seo-note">
			<?php esc_html_e( 'The export does not include API keys or full post content. Share the summary or download bundle when reporting a bug or compatibility issue.', 'argus-seo' ); ?>
		</p>
	</div>

	<div class="argus-seo-stats">
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Active Plugins', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( count( $active_plugins ) ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Pending Suggestions', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $suggestions['pending'] ) ? (int) $suggestions['pending'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Cache Layers', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( ! empty( $integrations['cache_plugins'] ) ? count( (array) $integrations['cache_plugins'] ) : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Recent Warnings / Errors', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( count( $recent_logs ) ) ); ?></p>
		</div>
	</div>

	<div class="argus-seo-card argus-seo-card-settings">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Export Debug Bundle', 'argus-seo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="argus-seo-filter-actions">
				<input type="hidden" name="action" value="<?php echo esc_attr( isset( $debug_data['export_action'] ) ? $debug_data['export_action'] : '' ); ?>" />
				<?php wp_nonce_field( isset( $debug_data['export_action'] ) ? $debug_data['export_action'] : '' ); ?>
				<button type="submit" name="export_format" value="json" class="button button-primary"><?php esc_html_e( 'Download JSON', 'argus-seo' ); ?></button>
				<button type="submit" name="export_format" value="txt" class="button button-secondary"><?php esc_html_e( 'Download TXT', 'argus-seo' ); ?></button>
			</form>
		</div>

		<p class="argus-seo-card-copy">
			<?php esc_html_e( 'For quick support messages, copy the summary below. For deeper investigation, send the downloaded JSON or TXT bundle.', 'argus-seo' ); ?>
		</p>

		<textarea readonly="readonly" class="large-text code argus-seo-debug-textarea"><?php echo esc_textarea( $summary_text ); ?></textarea>
	</div>

	<div class="argus-seo-debug-grid">
		<?php
		$argus_tag_scan  = Argus_Panoptes_Site_Tags::scan_homepage_tags();
		$argus_others    = Argus_Panoptes_Site_Tags::detect_other_analytics();
		$argus_gtm       = (string) Argus_Panoptes_Settings::get_option( 'gtm_id' );
		$argus_ga4       = (string) Argus_Panoptes_Settings::get_option( 'ga4_id' );
		$argus_tag_total = $argus_tag_scan['gtm'] + $argus_tag_scan['gtag'];
		?>
		<div class="argus-seo-card">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Google Tag & Search Engines', 'argus-seo' ); ?></h2>
			</div>
			<dl class="argus-seo-kv-list">
				<div><dt><?php esc_html_e( 'GTM container', 'argus-seo' ); ?></dt><dd><?php echo esc_html( '' !== $argus_gtm ? $argus_gtm : __( 'Not set', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'GA4 Measurement ID', 'argus-seo' ); ?></dt><dd><?php echo esc_html( '' !== $argus_ga4 ? $argus_ga4 . ( '' !== $argus_gtm ? ' ' . __( '(inactive: GTM wins)', 'argus-seo' ) : '' ) : __( 'Not set', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Tag output', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $integrations['google_tag']['label'] ) ? $integrations['google_tag']['label'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Consent', 'argus-seo' ); ?></dt><dd>
				<?php
				$argus_consent_state = Argus_Panoptes_Site_Tags::get_consent_state();
				echo esc_html( 'plugin' === $argus_consent_state['state'] ? $argus_consent_state['plugin'] . ' ' . __( '(tag waits for analytics consent)', 'argus-seo' ) : ( 'confirmed' === $argus_consent_state['state'] ? __( 'Handled by the site (confirmed in Settings)', 'argus-seo' ) : __( 'No consent plugin: tag not loaded', 'argus-seo' ) ) );
				?>
				</dd></div>
				<div><dt><?php esc_html_e( 'Other analytics plugins', 'argus-seo' ); ?></dt><dd><?php echo esc_html( $argus_others ? implode( ', ', $argus_others ) : __( 'None detected', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Google loaders on homepage', 'argus-seo' ); ?></dt><dd>
					<?php
					if ( ! $argus_tag_scan['ok'] ) {
						esc_html_e( 'Could not fetch the homepage (loopback request failed).', 'argus-seo' );
					} else {
						/* translators: 1: gtm.js count, 2: gtag.js count. */
						echo esc_html( sprintf( __( 'gtm.js: %1$d, gtag.js: %2$d (logged-out view)', 'argus-seo' ), $argus_tag_scan['gtm'], $argus_tag_scan['gtag'] ) );
						if ( $argus_tag_total > 1 ) {
							echo ' — <strong>' . esc_html__( 'More than one Google tag loader: visits may be counted twice.', 'argus-seo' ) . '</strong>';
						} elseif ( $argus_tag_total > 0 && '' === $argus_gtm && '' === $argus_ga4 ) {
							echo ' — ' . esc_html__( 'Loaded by your theme or another plugin.', 'argus-seo' );
						}
					}
					?>
				</dd></div>
				<div><dt><?php esc_html_e( 'Google verification', 'argus-seo' ); ?></dt><dd><?php echo esc_html( '' !== (string) Argus_Panoptes_Settings::get_option( 'verify_google' ) ? __( 'Set', 'argus-seo' ) : __( 'Not set', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Bing verification', 'argus-seo' ); ?></dt><dd><?php echo esc_html( '' !== (string) Argus_Panoptes_Settings::get_option( 'verify_bing' ) ? __( 'Set', 'argus-seo' ) : __( 'Not set', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'robots.txt', 'argus-seo' ); ?></dt><dd><?php echo esc_html( Argus_Panoptes_Site_Tags::has_physical_robots_file() ? __( 'Physical file (Argus rules inactive)', 'argus-seo' ) : ( Argus_Panoptes_Settings::get_option( 'robots_enabled' ) ? __( 'Virtual, managed by Argus', 'argus-seo' ) : __( 'Virtual, WordPress default', 'argus-seo' ) ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Redirects', 'argus-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) get_option( 'argus_panoptes_redirect_count', 0 ) ) ); ?></dd></div>
			</dl>
		</div>

		<div class="argus-seo-card">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Site & Runtime', 'argus-seo' ); ?></h2>
			</div>
			<dl class="argus-seo-kv-list">
				<div><dt><?php esc_html_e( 'Site', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $site['name'] ) ? $site['name'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Home URL', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $site['home_url'] ) ? $site['home_url'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'WordPress', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $environment['wordpress_version'] ) ? $environment['wordpress_version'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'PHP', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $environment['php_version'] ) ? $environment['php_version'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Database', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $environment['db_version'] ) ? $environment['db_version'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Theme', 'argus-seo' ); ?></dt><dd><?php echo esc_html( trim( ( isset( $theme['name'] ) ? $theme['name'] : '' ) . ' ' . ( isset( $theme['version'] ) ? $theme['version'] : '' ) ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Environment', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $site['environment_type'] ) ? $site['environment_type'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Locale / Timezone', 'argus-seo' ); ?></dt><dd><?php echo esc_html( ( isset( $site['locale'] ) ? $site['locale'] : '' ) . ' / ' . ( isset( $site['timezone'] ) ? $site['timezone'] : '' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'WP_DEBUG', 'argus-seo' ); ?></dt><dd><?php echo esc_html( ! empty( $environment['wp_debug'] ) ? __( 'Enabled', 'argus-seo' ) : __( 'Disabled', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Debug Log', 'argus-seo' ); ?></dt><dd><?php echo esc_html( ! empty( $debug_log['exists'] ) ? __( 'Present', 'argus-seo' ) : __( 'Not found', 'argus-seo' ) ); ?></dd></div>
			</dl>
		</div>

		<div class="argus-seo-card">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Panoptes State', 'argus-seo' ); ?></h2>
			</div>
			<dl class="argus-seo-kv-list">
				<div><dt><?php esc_html_e( 'Plugin Version', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $plugin_state['version'] ) ? $plugin_state['version'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Install ID', 'argus-seo' ); ?></dt><dd><?php echo esc_html( ! empty( $plugin_state['masked_install_id'] ) ? $plugin_state['masked_install_id'] : __( 'Not created yet', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Site Profile', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $content['detected_profile']['label'] ) ? $content['detected_profile']['label'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'SEO Target', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $integrations['seo_integration']['label'] ) ? $integrations['seo_integration']['label'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Scan Scope', 'argus-seo' ); ?></dt><dd><?php echo esc_html( ! empty( $content['effective_post_types'] ) ? implode( ', ', (array) $content['effective_post_types'] ) : __( 'None', 'argus-seo' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Sample Limit', 'argus-seo' ); ?></dt><dd><?php echo esc_html( number_format_i18n( isset( $plugin_state['sample_limit'] ) ? (int) $plugin_state['sample_limit'] : 0 ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'AI Analysis', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $plugin_state['ai_analysis_mode'] ) ? $plugin_state['ai_analysis_mode'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Provider Mode', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $ai['provider_mode'] ) ? $ai['provider_mode'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Selected Provider', 'argus-seo' ); ?></dt><dd><?php echo esc_html( isset( $ai['selected_provider_label'] ) ? $ai['selected_provider_label'] : '' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Recommended Provider', 'argus-seo' ); ?></dt><dd><?php echo esc_html( implode( ' ', array_unique( array_filter( array( (string) ( $ai['recommended_provider'] ?? '' ), (string) ( $ai['recommended_model'] ?? '' ) ) ) ) ) ); ?></dd></div>
			</dl>
		</div>

		<div class="argus-seo-card">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Provider Readiness', 'argus-seo' ); ?></h2>
			</div>
			<?php if ( empty( $provider_status ) ) : ?>
				<p class="argus-seo-card-copy"><?php esc_html_e( 'No AI provider readiness data is available yet.', 'argus-seo' ); ?></p>
			<?php else : ?>
				<div class="argus-seo-debug-stack">
					<?php foreach ( $provider_status as $provider_key => $provider ) : ?>
						<div class="argus-seo-debug-chip">
							<p><strong><?php echo esc_html( isset( $provider['label'] ) ? $provider['label'] : $provider_key ); ?></strong></p>
							<p><?php echo esc_html( isset( $provider['readiness_label'] ) ? $provider['readiness_label'] : '' ); ?></p>
							<?php if ( ! empty( $provider['model'] ) ) : ?>
								<p class="argus-seo-meta-subtle"><?php echo esc_html( $provider['model'] ); ?></p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ( ! empty( $ai['strategy_message'] ) ) : ?>
					<p class="argus-seo-card-copy"><?php echo esc_html( $ai['strategy_message'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="argus-seo-card argus-seo-card-wide">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Storage Health', 'argus-seo' ); ?></h2>
			</div>
			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Store', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Table', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rows', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $storage as $storage_key => $storage_row ) : ?>
							<tr>
								<td><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $storage_key ) ) ); ?></td>
								<td><code><?php echo esc_html( isset( $storage_row['table_name'] ) ? $storage_row['table_name'] : '' ); ?></code></td>
								<td>
									<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( ! empty( $storage_row['exists'] ) ? 'info' : 'error' ); ?>">
										<?php echo esc_html( ! empty( $storage_row['exists'] ) ? __( 'OK', 'argus-seo' ) : __( 'Missing', 'argus-seo' ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( number_format_i18n( isset( $storage_row['row_count'] ) ? (int) $storage_row['row_count'] : 0 ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<div class="argus-seo-card argus-seo-issues">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Latest Scan Snapshot', 'argus-seo' ); ?></h2>
		</div>
		<?php if ( empty( $latest_scan ) ) : ?>
			<p class="argus-seo-card-copy"><?php esc_html_e( 'No saved Panoptes scan exists yet. Run a scan from Scan History to create the first snapshot.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<div class="argus-seo-stats">
				<div class="argus-seo-stat-card">
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Profile', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( isset( $latest_scan['profile_label'] ) ? $latest_scan['profile_label'] : '' ); ?></p>
				</div>
				<div class="argus-seo-stat-card">
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Site Score', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( number_format_i18n( isset( $latest_scan['site_score'] ) ? (int) $latest_scan['site_score'] : 0 ) ); ?></p>
				</div>
				<div class="argus-seo-stat-card">
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Issues', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( number_format_i18n( isset( $latest_scan['issue_total'] ) ? (int) $latest_scan['issue_total'] : 0 ) ); ?></p>
				</div>
				<div class="argus-seo-stat-card">
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Scanned Items', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( number_format_i18n( isset( $latest_scan['scanned_total'] ) ? (int) $latest_scan['scanned_total'] : 0 ) ); ?></p>
				</div>
			</div>

			<?php if ( ! empty( $top_findings ) ) : ?>
				<div class="argus-seo-table-wrap">
					<table class="argus-seo-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Severity', 'argus-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Content', 'argus-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Rule', 'argus-seo' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Message', 'argus-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $top_findings as $finding ) : ?>
								<tr>
									<td><?php echo esc_html( isset( $finding['severity_label'] ) ? $finding['severity_label'] : '' ); ?></td>
									<td><?php echo esc_html( isset( $finding['content_title'] ) ? $finding['content_title'] : '' ); ?></td>
									<td><?php echo esc_html( isset( $finding['rule_label'] ) ? $finding['rule_label'] : '' ); ?></td>
									<td><?php echo esc_html( isset( $finding['message'] ) ? $finding['message'] : '' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<div class="argus-seo-card argus-seo-issues">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Recent Warnings & Errors', 'argus-seo' ); ?></h2>
		</div>
		<?php if ( empty( $recent_logs ) ) : ?>
			<p class="argus-seo-card-copy"><?php esc_html_e( 'Panoptes has not recorded recent warnings or errors in the local site-admin logs.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Time', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Level', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Channel', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recent_logs as $log ) : ?>
							<tr>
								<td><?php echo esc_html( get_date_from_gmt( isset( $log['created_at'] ) ? $log['created_at'] : '', 'Y-m-d H:i' ) ); ?></td>
								<td><?php echo esc_html( strtoupper( isset( $log['level'] ) ? (string) $log['level'] : 'info' ) ); ?></td>
								<td><?php echo esc_html( isset( $log['channel'] ) ? $log['channel'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $log['message'] ) ? $log['message'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>

	<div class="argus-seo-card argus-seo-issues">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Active Plugins', 'argus-seo' ); ?></h2>
		</div>
		<?php if ( empty( $active_plugins ) ) : ?>
			<p class="argus-seo-card-copy"><?php esc_html_e( 'No active plugin snapshot is available.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<ul class="argus-seo-debug-plugin-list">
				<?php foreach ( $active_plugins as $plugin_row ) : ?>
					<li class="argus-seo-debug-plugin-item">
						<span class="argus-seo-debug-plugin-name"><?php echo esc_html( isset( $plugin_row['name'] ) ? $plugin_row['name'] : '' ); ?></span>
						<span class="argus-seo-debug-plugin-version"><?php echo esc_html( isset( $plugin_row['version'] ) ? $plugin_row['version'] : '' ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</div>
