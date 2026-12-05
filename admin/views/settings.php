<?php
/**
 * Settings screen view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$options                  = isset( $settings_data['options'] ) ? $settings_data['options'] : array();
$post_type_choices        = isset( $settings_data['post_type_choices'] ) ? $settings_data['post_type_choices'] : array();
$supported_taxonomies     = isset( $settings_data['supported_taxonomies'] ) ? (array) $settings_data['supported_taxonomies'] : array();
$provider_choices         = isset( $settings_data['provider_choices'] ) ? $settings_data['provider_choices'] : array();
$provider_model_choices   = isset( $settings_data['provider_model_choices'] ) ? $settings_data['provider_model_choices'] : array();
$scan_mode_choices        = isset( $settings_data['scan_mode_choices'] ) ? $settings_data['scan_mode_choices'] : array();
$provider_route_choices   = isset( $settings_data['provider_route_choices'] ) ? $settings_data['provider_route_choices'] : array();
$effective_post_types     = isset( $settings_data['effective_post_types'] ) ? (array) $settings_data['effective_post_types'] : array();
$selected_scan_mode       = isset( $settings_data['selected_scan_mode'] ) ? $settings_data['selected_scan_mode'] : 'smart';
$selected_scan_mode_data  = isset( $settings_data['selected_scan_mode_data'] ) ? $settings_data['selected_scan_mode_data'] : array();
$selected_provider_route  = isset( $settings_data['selected_provider_route'] ) ? $settings_data['selected_provider_route'] : 'auto';
$provider_route_label     = isset( $settings_data['provider_route_label'] ) ? $settings_data['provider_route_label'] : __( 'Provider selection required', 'argus-seo' );
$selected_manual_provider = 'auto' === $selected_provider_route ? ( isset( $options['ai_provider'] ) ? (string) $options['ai_provider'] : 'chatgpt' ) : $selected_provider_route;
$ai_plan                  = isset( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();
$provider_readiness       = isset( $ai_plan['provider_readiness'] ) ? $ai_plan['provider_readiness'] : array();
$advanced_providers_open  = ! empty( $test_notice ) || 'auto' !== $selected_provider_route;
$summary_route_label      = 'simple' === $selected_scan_mode ? __( 'Disabled in Simple Scan', 'argus-seo' ) : $provider_route_label;
$content_type_labels      = array();
$force_products_enabled   = ! empty( $site_profile['post_types'] ) && in_array( 'product', (array) $site_profile['post_types'], true );
$import_wizard            = isset( $import_wizard ) && is_array( $import_wizard ) ? $import_wizard : array();
$import_source_choices    = isset( $import_wizard['source_choices'] ) && is_array( $import_wizard['source_choices'] ) ? $import_wizard['source_choices'] : array();
$detected_sources         = isset( $import_wizard['detected_sources'] ) && is_array( $import_wizard['detected_sources'] ) ? $import_wizard['detected_sources'] : array();
$recommended_source       = isset( $import_wizard['recommended_source'] ) ? (string) $import_wizard['recommended_source'] : '';
$import_batch_size        = isset( $import_wizard['batch_size'] ) ? (int) $import_wizard['batch_size'] : 20;
$scan_schedule_choices    = isset( $settings_data['scan_schedule_choices'] ) ? $settings_data['scan_schedule_choices'] : array();
$schedule_data            = isset( $schedule_data ) && is_array( $schedule_data ) ? $schedule_data : array();
$selected_scan_schedule   = isset( $options['scan_schedule'] ) && isset( $scan_schedule_choices[ (string) $options['scan_schedule'] ] ) ? (string) $options['scan_schedule'] : 'disabled';
$log_retention_days       = isset( $options['log_retention_days'] ) ? (int) $options['log_retention_days'] : 15;
$import_wizard_payload    = array(
	'action'    => isset( $import_wizard['action'] ) ? (string) $import_wizard['action'] : '',
	'nonce'     => isset( $import_wizard['nonce'] ) ? (string) $import_wizard['nonce'] : '',
	'batchSize' => $import_batch_size,
	'strings'   => array(
		'working'  => __( 'Panoptes is importing metadata…', 'argus-seo' ),
		'starting' => __( 'Preparing the import wizard…', 'argus-seo' ),
		'done'     => __( 'Import completed.', 'argus-seo' ),
		'error'    => __( 'The import could not finish. Please try again.', 'argus-seo' ),
	),
);

foreach ( $effective_post_types as $post_type_key ) {
	if ( isset( $post_type_choices[ $post_type_key ] ) ) {
		$content_type_labels[] = $post_type_choices[ $post_type_key ];
	}
}
?>
<div class="wrap argus-seo-dashboard argus-seo-settings-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<div class="argus-seo-settings-hero-copy">
			<p class="argus-seo-eyebrow"><?php esc_html_e( 'Configuration', 'argus-seo' ); ?></p>
			<h1><?php esc_html_e( 'Argus SEO Settings', 'argus-seo' ); ?></h1>
			<p class="argus-seo-intro">
				<?php esc_html_e( 'Choose SEO ownership, then configure local audits and optional extra analysis using your own AI provider key.', 'argus-seo' ); ?>
			</p>
		</div>
		<div class="argus-seo-settings-hero-meta">
			<div class="argus-seo-settings-mini-stat">
				<span><?php esc_html_e( 'Detected profile', 'argus-seo' ); ?></span>
				<strong><?php echo esc_html( isset( $site_profile['label'] ) ? $site_profile['label'] : __( 'Unknown', 'argus-seo' ) ); ?></strong>
			</div>
			<div class="argus-seo-settings-mini-stat">
				<span><?php esc_html_e( 'AI route', 'argus-seo' ); ?></span>
				<strong><?php echo esc_html( $summary_route_label ); ?></strong>
			</div>
			<div class="argus-seo-settings-mini-stat">
				<span><?php esc_html_e( 'Scan schedule', 'argus-seo' ); ?></span>
				<strong><?php echo esc_html( isset( $schedule_data['frequency_label'] ) ? $schedule_data['frequency_label'] : __( 'Daily', 'argus-seo' ) ); ?></strong>
			</div>
		</div>
	</div>

	<?php if ( ! empty( $settings_notice ) ) : ?>
		<div class="notice argus-seo-admin-notice notice-<?php echo ! empty( $settings_notice['success'] ) ? 'success' : 'error'; ?> is-dismissible" role="status">
			<p><?php echo esc_html( $settings_notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $test_notice ) ) : ?>
		<?php
		$test_notice_class = 'error';

		if ( ! empty( $test_notice['success'] ) ) {
			$test_notice_class = 'success';
		} elseif ( ! empty( $test_notice['status'] ) && 'inactive' === $test_notice['status'] ) {
			$test_notice_class = 'warning';
		}
		?>
		<div class="notice argus-seo-admin-notice notice-<?php echo esc_attr( $test_notice_class ); ?> is-dismissible" role="status">
			<p>
				<strong><?php echo esc_html( isset( $provider_choices[ $test_notice['provider'] ] ) ? $provider_choices[ $test_notice['provider'] ] : __( 'Panoptes AI', 'argus-seo' ) ); ?>:</strong>
				<?php echo esc_html( $test_notice['message'] ); ?>
			</p>
		</div>
	<?php endif; ?>

	<?php
	$argus_states   = array();
	$argus_patterns = array_filter( (array) ( $options['title_templates'] ?? array() ) );
	$argus_noindex  = array_keys( array_filter( (array) ( $options['taxonomy_indexation'] ?? array() ) ) );
	$argus_identity = array_filter(
		array(
			! empty( $options['org_enabled'] ) && '' !== trim( (string) ( $options['org_name'] ?? '' ) ) ? __( 'Organization', 'argus-seo' ) : '',
			! empty( $options['breadcrumbs_enabled'] ) ? __( 'breadcrumbs', 'argus-seo' ) : '',
		)
	);
	$argus_engines  = array_filter(
		array(
			'' !== (string) ( $options['verify_google'] ?? '' ) ? 'Google' : '',
			'' !== (string) ( $options['verify_bing'] ?? '' ) ? 'Bing' : '',
			! empty( $options['robots_enabled'] ) ? 'robots.txt' : '',
		)
	);
	$argus_gtm      = (string) ( $options['gtm_id'] ?? '' );
	$argus_ga4      = (string) ( $options['ga4_id'] ?? '' );

	$argus_states['native'] = Argus_Panoptes_SEO_Mode::is_native() ? __( 'Standalone', 'argus-seo' ) : __( 'Assistant', 'argus-seo' );
	/* translators: %d: number of title patterns. */
	$argus_states['titles']   = $argus_patterns ? sprintf( _n( '%d pattern', '%d patterns', count( $argus_patterns ), 'argus-seo' ), count( $argus_patterns ) ) : __( 'WordPress default', 'argus-seo' );
	$argus_states['archives'] = Argus_Panoptes_Archive_Indexation::author_archives_noindexed() ? __( 'Authors hidden', 'argus-seo' ) : __( 'Authors indexed', 'argus-seo' );
	if ( $argus_noindex ) {
		/* translators: %d: number of noindexed taxonomies. */
		$argus_states['archives'] .= ', ' . sprintf( _n( '%d taxonomy hidden', '%d taxonomies hidden', count( $argus_noindex ), 'argus-seo' ), count( $argus_noindex ) );
	}
	$argus_states['identity'] = $argus_identity ? ucfirst( implode( ', ', $argus_identity ) ) : __( 'Off', 'argus-seo' );
	$argus_states['engines']  = $argus_engines ? implode( ', ', $argus_engines ) : __( 'Not set', 'argus-seo' );
	$argus_states['gtag']     = '' !== $argus_gtm ? $argus_gtm : ( '' !== $argus_ga4 ? $argus_ga4 : __( 'Off', 'argus-seo' ) );
	if ( '' !== $argus_gtm || '' !== $argus_ga4 ) {
		if ( 'store' === ( $options['gtag_mode'] ?? 'output' ) ) {
			$argus_states['gtag'] .= ', ' . __( 'stored only', 'argus-seo' );
		} elseif ( 'missing' === Argus_Panoptes_Site_Tags::get_consent_state()['state'] ) {
			$argus_states['gtag'] .= ', ' . __( 'needs consent', 'argus-seo' );
		}
	}
	/* translators: %d: number of content types. */
	$argus_states['scope']    = empty( $options['analysis_post_types'] ) ? __( 'All content', 'argus-seo' ) : sprintf( _n( '%d type', '%d types', count( $content_type_labels ), 'argus-seo' ), count( $content_type_labels ) );
	$argus_states['schedule'] = isset( $schedule_data['frequency_label'] ) ? (string) $schedule_data['frequency_label'] : '';
	$argus_states['mode']     = isset( $selected_scan_mode_data['label'] ) ? (string) $selected_scan_mode_data['label'] : '';
	$argus_states['provider'] = (string) $summary_route_label;
	/* translators: %d: number of days. */
	$argus_states['logs'] = sprintf( _n( '%d day', '%d days', $log_retention_days, 'argus-seo' ), $log_retention_days );
	?>
	<div class="argus-seo-settings-layout argus-settings-workspace">
	<nav class="stoa-settings-nav argus-settings-index" aria-label="<?php esc_attr_e( 'Settings sections', 'argus-seo' ); ?>">
		<p class="argus-settings-index__group" id="argus-index-output"><?php esc_html_e( 'Search output', 'argus-seo' ); ?></p>
		<ul aria-labelledby="argus-index-output">
			<li><a href="#argus-native"><span class="argus-settings-index__label"><?php esc_html_e( 'SEO ownership', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['native'] ); ?></span></a></li>
			<li><a href="#argus-titles"><span class="argus-settings-index__label"><?php esc_html_e( 'Titles', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['titles'] ); ?></span></a></li>
			<li><a href="#argus-archives"><span class="argus-settings-index__label"><?php esc_html_e( 'Archives', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['archives'] ); ?></span></a></li>
			<li><a href="#argus-identity"><span class="argus-settings-index__label"><?php esc_html_e( 'Organization', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['identity'] ); ?></span></a></li>
			<li><a href="#argus-search-engines"><span class="argus-settings-index__label"><?php esc_html_e( 'Search engines', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['engines'] ); ?></span></a></li>
			<li><a href="#argus-google-tag"><span class="argus-settings-index__label"><?php esc_html_e( 'Google tag', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['gtag'] ); ?></span></a></li>
		</ul>
		<p class="argus-settings-index__group" id="argus-index-scans"><?php esc_html_e( 'Scans', 'argus-seo' ); ?></p>
		<ul aria-labelledby="argus-index-scans">
			<li><a href="#argus-scope"><span class="argus-settings-index__label"><?php esc_html_e( 'Scan scope', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['scope'] ); ?></span></a></li>
			<li><a href="#argus-schedule"><span class="argus-settings-index__label"><?php esc_html_e( 'Scheduled scans', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['schedule'] ); ?></span></a></li>
			<li><a href="#argus-mode"><span class="argus-settings-index__label"><?php esc_html_e( 'Scan mode', 'argus-seo' ); ?></span><span class="argus-settings-index__state argus-seo-selected-mode-label"><?php echo esc_html( $argus_states['mode'] ); ?></span></a></li>
			<li><a href="#argus-provider"><span class="argus-settings-index__label"><?php esc_html_e( 'AI provider', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['provider'] ); ?></span></a></li>
		</ul>
		<p class="argus-settings-index__group" id="argus-index-data"><?php esc_html_e( 'Data', 'argus-seo' ); ?></p>
		<ul aria-labelledby="argus-index-data">
			<li><a href="#argus-import"><span class="argus-settings-index__label"><?php esc_html_e( 'Metadata import', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php esc_html_e( 'From another SEO plugin', 'argus-seo' ); ?></span></a></li>
			<li><a href="#argus-logs"><span class="argus-settings-index__label"><?php esc_html_e( 'Local logs', 'argus-seo' ); ?></span><span class="argus-settings-index__state"><?php echo esc_html( $argus_states['logs'] ); ?></span></a></li>
		</ul>
	</nav>
		<section class="argus-seo-card argus-seo-card-settings">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="argus-seo-settings-form">
				<?php wp_nonce_field( $settings_data['save_action'] ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( $settings_data['save_action'] ); ?>" />
				<?php
				/*
				 * Pressing Enter submits with the first submit button in the form. Some browsers ignore the
				 * form attribute of the provider test buttons below, so the first one must always be Save.
				 */
				?>
				<button type="submit" name="submit" class="argus-settings-default-submit" tabindex="-1" aria-hidden="true"><?php esc_html_e( 'Save settings', 'argus-seo' ); ?></button>

				<div class="argus-seo-settings-panels">
				<?php require ARGUS_PANOPTES_PATH . 'admin/views/native-settings.php'; ?>
				<?php require ARGUS_PANOPTES_PATH . 'admin/views/site-settings.php'; ?>
				<section id="argus-scope" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'Scan Scope', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Start here: choose the main content types Panoptes should review on this site.', 'argus-seo' ); ?></p>
					</div>

					<div class="argus-seo-checkbox-grid">
						<?php foreach ( $post_type_choices as $post_type_key => $label ) : ?>
							<label class="argus-seo-checkbox-card">
								<input
									type="checkbox"
									name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[analysis_post_types][]"
									value="<?php echo esc_attr( $post_type_key ); ?>"
									<?php checked( in_array( $post_type_key, $effective_post_types, true ) ); ?>
								/>
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>

					<p class="description">
						<?php esc_html_e( 'If nothing or everything is selected, Panoptes scans all supported public content types, including ones added later.', 'argus-seo' ); ?>
					</p>
					<?php if ( $force_products_enabled ) : ?>
						<p class="description">
							<?php esc_html_e( 'Because this site is using a product-aware profile, Product stays active automatically in the scan scope.', 'argus-seo' ); ?>
						</p>
					<?php endif; ?>
					<?php if ( ! empty( $supported_taxonomies ) ) : ?>
						<div class="argus-seo-supported-scope">
							<span class="argus-seo-supported-scope-label"><?php esc_html_e( 'Archive SEO also available for', 'argus-seo' ); ?></span>
							<div class="argus-seo-pill-row">
								<?php foreach ( $supported_taxonomies as $taxonomy_label ) : ?>
									<span class="argus-seo-pill"><?php echo esc_html( $taxonomy_label ); ?></span>
								<?php endforeach; ?>
							</div>
						</div>
						<p class="description">
							<?php esc_html_e( 'Categories and brands use their own archive SEO screens, so they appear separately from post, page, and product content scans.', 'argus-seo' ); ?>
						</p>
					<?php endif; ?>

				</section>

				<section id="argus-schedule" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'Scheduled Scans', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Choose how often Panoptes should run in the background so the dashboard stays ready without waiting for a manual scan.', 'argus-seo' ); ?></p>
					</div>

					<div class="argus-seo-field-grid">
						<label class="argus-seo-inline-field">
							<span><?php esc_html_e( 'Scan frequency', 'argus-seo' ); ?></span>
							<select name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[scan_schedule]">
								<?php foreach ( $scan_schedule_choices as $scan_schedule_key => $scan_schedule_label ) : ?>
									<option value="<?php echo esc_attr( $scan_schedule_key ); ?>" <?php selected( $selected_scan_schedule, $scan_schedule_key ); ?>>
										<?php echo esc_html( $scan_schedule_label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
					</div>

					<p><label><input type="checkbox" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[scheduled_ai_enabled]" value="1" <?php checked( ! empty( $options['scheduled_ai_enabled'] ) ); ?> /> <?php esc_html_e( 'Allow external AI during scheduled scans. This separately authorizes recurring transmission of eligible public content to configured providers; charges may apply. Default off. Disabling the schedule stops all background scans.', 'argus-seo' ); ?></label></p>

					<div class="argus-seo-summary-list argus-seo-schedule-summary">
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Current schedule', 'argus-seo' ); ?></span>
							<strong><?php echo esc_html( isset( $schedule_data['frequency_label'] ) ? $schedule_data['frequency_label'] : __( 'Daily', 'argus-seo' ) ); ?></strong>
						</div>
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Next scan', 'argus-seo' ); ?></span>
							<strong><?php echo esc_html( isset( $schedule_data['next_run_label'] ) ? $schedule_data['next_run_label'] : __( 'Will be scheduled shortly', 'argus-seo' ) ); ?></strong>
						</div>
					</div>

					<p class="description">
						<?php esc_html_e( 'Background scans use WordPress cron. External AI additionally requires the separate scheduled-AI checkbox and an AI-capable scan mode.', 'argus-seo' ); ?>
					</p>
				</section>

				<section id="argus-mode" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel argus-seo-form-panel-mode">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'Scan Mode', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Next: choose how deep the review should be, from fast rules-only checks to a heavier AI-assisted pass.', 'argus-seo' ); ?></p>
					</div>

					<div class="argus-seo-mode-slider" role="radiogroup" aria-label="<?php esc_attr_e( 'Scan mode', 'argus-seo' ); ?>">
						<?php foreach ( $scan_mode_choices as $scan_mode_key => $scan_mode ) : ?>
							<label class="argus-seo-mode-slider-option">
								<input
									type="radio"
									name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[scan_mode]"
									value="<?php echo esc_attr( $scan_mode_key ); ?>"
									<?php checked( $selected_scan_mode, $scan_mode_key ); ?>
								/>
								<span
									class="argus-seo-mode-slider-card"
									data-label="<?php echo esc_attr( isset( $scan_mode['label'] ) ? $scan_mode['label'] : '' ); ?>"
									data-description="<?php echo esc_attr( isset( $scan_mode['description'] ) ? $scan_mode['description'] : '' ); ?>"
									data-detail="<?php echo esc_attr( isset( $scan_mode['detail'] ) ? $scan_mode['detail'] : '' ); ?>"
									data-speed="<?php echo esc_attr( isset( $scan_mode['speed'] ) ? $scan_mode['speed'] : '' ); ?>"
									data-ai-usage="<?php echo esc_attr( isset( $scan_mode['ai_usage'] ) ? $scan_mode['ai_usage'] : '' ); ?>"
									data-best-for="<?php echo esc_attr( isset( $scan_mode['best_for'] ) ? $scan_mode['best_for'] : '' ); ?>"
								>
									<span class="argus-seo-mode-slider-step"><?php echo esc_html( $scan_mode['eyebrow'] ); ?></span>
									<span class="argus-seo-mode-slider-title"><?php echo esc_html( $scan_mode['label'] ); ?></span>
									<span class="argus-seo-mode-slider-copy"><?php echo esc_html( $scan_mode['description'] ); ?></span>
									<span class="argus-seo-mode-slider-meta">
										<span><strong><?php esc_html_e( 'Speed', 'argus-seo' ); ?>:</strong> <?php echo esc_html( isset( $scan_mode['speed'] ) ? $scan_mode['speed'] : '' ); ?></span>
										<span><strong><?php esc_html_e( 'AI usage', 'argus-seo' ); ?>:</strong> <?php echo esc_html( isset( $scan_mode['ai_usage'] ) ? $scan_mode['ai_usage'] : '' ); ?></span>
										<span><strong><?php esc_html_e( 'Best for', 'argus-seo' ); ?>:</strong> <?php echo esc_html( isset( $scan_mode['best_for'] ) ? $scan_mode['best_for'] : '' ); ?></span>
									</span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="argus-seo-mode-slider-detail">
						<?php echo esc_html( isset( $selected_scan_mode_data['detail'] ) ? $selected_scan_mode_data['detail'] : '' ); ?>
					</p>
				</section>

				<section id="argus-provider" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel argus-seo-form-panel-provider">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'AI Provider', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Extra analysis requires one provider and model that you explicitly select, your personal API key, and separate consent.', 'argus-seo' ); ?></p>
					</div>

					<div class="argus-seo-provider-route-selector" data-current-route="<?php echo esc_attr( $selected_provider_route ); ?>">
						<input type="hidden" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[ai_provider_route]" value="<?php echo esc_attr( $selected_provider_route ); ?>" class="argus-seo-provider-route-value" />

						<div class="argus-seo-provider-route-cards" role="radiogroup" aria-label="<?php esc_attr_e( 'AI provider route', 'argus-seo' ); ?>">
							<label class="argus-seo-provider-route-card">
								<input type="radio" name="argus_panoptes_provider_route_mode" value="auto" <?php checked( 'auto', $selected_provider_route ); ?> />
								<span class="argus-seo-provider-route-card-body">
									<span class="argus-seo-provider-route-title"><?php esc_html_e( 'Provider selection required', 'argus-seo' ); ?></span>
									<span class="argus-seo-provider-route-copy"><?php esc_html_e( 'No external analysis runs until you explicitly select a provider and model.', 'argus-seo' ); ?></span>
									<span class="argus-seo-provider-route-meta"><strong><?php esc_html_e( 'Best for', 'argus-seo' ); ?>:</strong> <?php esc_html_e( 'Local audits without model calls', 'argus-seo' ); ?></span>
								</span>
							</label>

							<label class="argus-seo-provider-route-card">
								<input type="radio" name="argus_panoptes_provider_route_mode" value="manual" <?php checked( 'auto' !== $selected_provider_route ); ?> />
								<span class="argus-seo-provider-route-card-body">
									<span class="argus-seo-provider-route-title"><?php esc_html_e( 'One Provider', 'argus-seo' ); ?></span>
									<span class="argus-seo-provider-route-copy"><?php esc_html_e( 'Keep Panoptes on one provider path that you choose.', 'argus-seo' ); ?></span>
									<span class="argus-seo-provider-route-meta"><strong><?php esc_html_e( 'Best for', 'argus-seo' ); ?>:</strong> <?php esc_html_e( 'Teams with a preferred provider or strict provider policy', 'argus-seo' ); ?></span>
								</span>
							</label>
						</div>

						<div class="argus-seo-provider-route-manual" <?php echo 'auto' === $selected_provider_route ? 'hidden' : ''; ?>>
							<label class="argus-seo-inline-field">
								<span><?php esc_html_e( 'Chosen provider', 'argus-seo' ); ?></span>
								<select class="argus-seo-provider-route-manual-select">
									<?php foreach ( $provider_choices as $provider_route_key => $provider_route_choice_label ) : ?>
										<option value="<?php echo esc_attr( $provider_route_key ); ?>" <?php selected( $selected_manual_provider, $provider_route_key ); ?>>
											<?php echo esc_html( $provider_route_choice_label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</label>
						</div>
					</div>

					<p class="description">
						<?php esc_html_e( 'Smart Scan and Full AI Review use only your explicitly selected provider and model. They never switch to another provider automatically. Simple Scan stays local.', 'argus-seo' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'Choose One Provider, select the provider and model in Advanced Provider Connections, add your own key, and save. Existing automatic routing stays disabled for external analysis until you make that selection.', 'argus-seo' ); ?>
					</p>

					<div class="notice notice-info inline">
						<p><strong><?php esc_html_e( 'Before enabling external AI', 'argus-seo' ); ?></strong></p>
						<p><?php esc_html_e( 'Dashboard and settings previews stay local and do not save scan snapshots. Smart Scan or Full AI Review can contact configured providers only when you opt into AI for a manual scan, or separately enable scheduled AI. Local scheduled scans do not authorize AI. A saved automatic route does not authorize provider selection. Saving a key alone does not test it. Simple Scan always stays local.', 'argus-seo' ); ?></p>
						<p><?php esc_html_e( 'Requests can include public post/page/product titles, excerpts, up to 3,500 characters of content, URL, ID, type, modification time, metadata, scores and findings. Product data is limited to type and category names; SKU, prices and stock fields are not sent. Public content you authored may still contain such information. A connection test sends the saved credential, selected model and a synthetic OK prompt, not site content. Provider charges may apply to both.', 'argus-seo' ); ?></p>
						<p><?php esc_html_e( 'Do not publish private data in content intended for AI. Public visibility is not a sensitive-data detector. Review your provider agreement and privacy terms before using AI; this plugin does not accept terms for you.', 'argus-seo' ); ?></p>
						<p><a href="https://openai.com/policies/services-agreement/">OpenAI terms</a> · <a href="https://openai.com/policies/privacy-policy/">OpenAI privacy</a> · <a href="https://ai.google.dev/gemini-api/terms">Gemini terms</a> · <a href="https://policies.google.com/privacy">Google privacy</a> · <a href="https://www.anthropic.com/legal/commercial-terms">Anthropic terms</a> · <a href="https://www.anthropic.com/legal/privacy">Anthropic privacy</a></p>
					</div>

					<details class="argus-seo-advanced-panel" <?php echo $advanced_providers_open ? 'open' : ''; ?>>
						<summary><?php esc_html_e( 'Advanced Provider Connections', 'argus-seo' ); ?></summary>
						<div class="argus-seo-advanced-panel-body">
							<p class="argus-seo-advanced-copy">
								<?php esc_html_e( 'Only open this if you want to connect or test your own provider accounts. If you add or change an API key, save settings first and then run the connection test.', 'argus-seo' ); ?>
							</p>

							<div class="argus-seo-provider-grid">
								<?php foreach ( $provider_model_choices as $provider_key => $provider_data ) : ?>
									<?php $provider_status = isset( $provider_readiness[ $provider_key ] ) ? $provider_readiness[ $provider_key ] : array(); ?>
									<div class="argus-seo-provider-card">
										<div class="argus-seo-provider-brand">
											<span class="argus-seo-provider-brand-text"><?php echo esc_html( $provider_data['short_label'] ); ?></span>
										</div>

										<div class="argus-seo-card-heading">
											<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $provider_status['status'] ) ? $provider_status['status'] : 'untested' ); ?>">
												<?php
												echo esc_html(
													! empty( $provider_status['readiness_label'] )
														? $provider_status['readiness_label']
														: __( 'Untested', 'argus-seo' )
												);
												?>
											</span>
										</div>

										<p class="argus-seo-card-copy"><?php echo esc_html( isset( $provider_status['message'] ) ? $provider_status['message'] : __( 'Provider not configured yet.', 'argus-seo' ) ); ?></p>

										<?php if ( ! empty( $provider_data['description'] ) ) : ?>
											<p class="argus-seo-provider-meta"><?php echo esc_html( $provider_data['description'] ); ?></p>
										<?php endif; ?>

										<div class="argus-seo-field-grid">
											<?php if ( ! empty( $provider_data['requires_api_key'] ) ) : ?>
												<label class="argus-seo-inline-field">
													<span><?php esc_html_e( 'API key', 'argus-seo' ); ?></span>
													<input
														type="password"
														autocomplete="new-password"
														name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[<?php echo esc_attr( $provider_data['key_option'] ); ?>]"
														value=""
														placeholder="<?php echo esc_attr( $provider_data['has_api_key'] ? __( 'Saved. Leave blank to keep it.', 'argus-seo' ) : __( 'Paste API key', 'argus-seo' ) ); ?>"
													/>
												</label>
											<?php endif; ?>

											<label class="argus-seo-inline-field">
												<span><?php esc_html_e( 'Default model', 'argus-seo' ); ?></span>
												<select name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[<?php echo esc_attr( $provider_data['model_option'] ); ?>]">
													<?php foreach ( $provider_data['models'] as $model_key => $model_label ) : ?>
														<option value="<?php echo esc_attr( $model_key ); ?>" <?php selected( $provider_data['selected_model'], $model_key ); ?>>
															<?php echo esc_html( $model_label ); ?>
														</option>
													<?php endforeach; ?>
												</select>
											</label>
										</div>

										<?php if ( ! empty( $provider_data['requires_api_key'] ) ) : ?>
											<label class="argus-seo-check-inline">
												<input
													type="checkbox"
													name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[clear_<?php echo esc_attr( $provider_data['key_option'] ); ?>]"
													value="1"
												/>
												<span><?php esc_html_e( 'Clear saved API key', 'argus-seo' ); ?></span>
											</label>
										<?php endif; ?>

										<?php if ( ! empty( $provider_data['can_test'] ) || ! empty( $provider_data['endpoint_label'] ) ) : ?>
											<div class="argus-seo-provider-actions">
											<?php if ( ! empty( $provider_data['endpoint_label'] ) ) : ?>
												<p class="argus-seo-provider-endpoint"><?php echo esc_html( $provider_data['endpoint_label'] ); ?></p>
											<?php endif; ?>

											<?php if ( ! empty( $provider_data['can_test'] ) ) : ?>
												<button type="submit" class="button button-secondary" form="<?php echo esc_attr( 'argus-seo-test-' . $provider_key ); ?>">
													<?php
													printf(
														/* translators: %s: provider short label. */
														esc_html__( 'Test %s', 'argus-seo' ),
														esc_html( $provider_data['short_label'] )
													);
													?>
												</button>
											<?php endif; ?>
											</div>
										<?php endif; ?>

										<?php if ( ! empty( $provider_data['can_test'] ) && ! empty( $provider_status['tested_at'] ) ) : ?>
											<p class="argus-seo-provider-meta">
												<?php
												echo esc_html(
													sprintf(
														/* translators: 1: tested model, 2: human time. */
														__( 'Last test used %1$s on %2$s.', 'argus-seo' ),
														$provider_status['tested_model'],
														wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $provider_status['tested_at'] )
													)
												);
												?>
											</p>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</details>
				</section>

				<section id="argus-import" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel argus-seo-form-panel-import">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'Metadata Import', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Use this only if you are moving from another SEO plugin and want Argus to keep the metadata before you deactivate the old one.', 'argus-seo' ); ?></p>
					</div>

					<?php if ( empty( $import_source_choices ) ) : ?>
						<p class="description"><?php esc_html_e( 'Metadata import is unavailable under the current ownership or provider compatibility policy. Existing metadata is unchanged. Review SEO Ownership and the active provider before importing.', 'argus-seo' ); ?></p>
					<?php else : ?>
					<div
						class="argus-seo-import-wizard"
						data-argus-import="<?php echo esc_attr( wp_json_encode( $import_wizard_payload ) ); ?>"
					>
						<div class="argus-seo-import-steps">
							<div class="argus-seo-import-step is-active">
								<span class="argus-seo-import-step-index">1</span>
								<div>
									<strong><?php esc_html_e( 'Choose source', 'argus-seo' ); ?></strong>
									<p><?php esc_html_e( 'Pick the SEO plugin whose content and archive metadata you want to copy into Argus.', 'argus-seo' ); ?></p>
								</div>
							</div>
							<div class="argus-seo-import-step">
								<span class="argus-seo-import-step-index">2</span>
								<div>
									<strong><?php esc_html_e( 'Run import', 'argus-seo' ); ?></strong>
									<p><?php esc_html_e( 'Panoptes moves metadata in small batches so the site stays responsive.', 'argus-seo' ); ?></p>
								</div>
							</div>
							<div class="argus-seo-import-step">
								<span class="argus-seo-import-step-index">3</span>
								<div>
									<strong><?php esc_html_e( 'Review result', 'argus-seo' ); ?></strong>
									<p><?php esc_html_e( 'When the import finishes, Argus can keep the metadata even if the old plugin is turned off.', 'argus-seo' ); ?></p>
								</div>
							</div>
						</div>

						<div class="argus-seo-import-card">
							<div class="argus-seo-field-grid">
								<label class="argus-seo-inline-field">
									<span><?php esc_html_e( 'Source plugin', 'argus-seo' ); ?></span>
									<select class="argus-seo-import-source">
										<?php foreach ( $import_source_choices as $source_key => $source_data ) : ?>
											<option value="<?php echo esc_attr( $source_key ); ?>" <?php selected( $recommended_source, $source_key ); ?>>
												<?php echo esc_html( isset( $source_data['label'] ) ? $source_data['label'] : $source_key ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							</div>

							<?php if ( ! empty( $detected_sources ) ) : ?>
								<div class="argus-seo-import-detected">
									<span><?php esc_html_e( 'Detected now', 'argus-seo' ); ?></span>
									<div class="argus-seo-import-badges">
										<?php foreach ( $detected_sources as $detected_source_label ) : ?>
											<span class="argus-seo-pill"><?php echo esc_html( $detected_source_label ); ?></span>
										<?php endforeach; ?>
									</div>
								</div>
							<?php else : ?>
								<p class="description">
									<?php esc_html_e( 'No supported SEO plugin is active right now. You can still import from known plugin meta keys if the old plugin was used before.', 'argus-seo' ); ?>
								</p>
							<?php endif; ?>

							<div class="argus-seo-import-actions">
								<button type="button" class="button button-secondary argus-seo-import-start">
									<?php esc_html_e( 'Start Import', 'argus-seo' ); ?>
								</button>
								<button type="button" class="button button-secondary argus-seo-import-reset" disabled>
									<?php esc_html_e( 'Reset', 'argus-seo' ); ?>
								</button>
							</div>

							<div class="argus-seo-import-progress" hidden>
								<div class="argus-seo-import-progress-bar" aria-hidden="true">
									<span class="argus-seo-import-progress-fill" style="width:0%"></span>
								</div>
								<div class="argus-seo-import-progress-meta">
									<strong class="argus-seo-import-progress-percent">0%</strong>
									<span class="argus-seo-import-progress-status" role="status" aria-live="polite"><?php esc_html_e( 'Waiting to start.', 'argus-seo' ); ?></span>
								</div>
							</div>

							<div class="argus-seo-import-summary" hidden>
								<div class="argus-seo-import-summary-grid">
									<div class="argus-seo-import-stat">
										<span><?php esc_html_e( 'Found', 'argus-seo' ); ?></span>
										<strong class="argus-seo-import-total">0</strong>
									</div>
									<div class="argus-seo-import-stat">
										<span><?php esc_html_e( 'Processed', 'argus-seo' ); ?></span>
										<strong class="argus-seo-import-processed">0</strong>
									</div>
									<div class="argus-seo-import-stat">
										<span><?php esc_html_e( 'Remaining', 'argus-seo' ); ?></span>
										<strong class="argus-seo-import-remaining">0</strong>
									</div>
								</div>
								<p class="argus-seo-import-message"><?php esc_html_e( 'Choose a source and start the import.', 'argus-seo' ); ?></p>
							</div>
						</div>
					</div>
					<?php endif; ?>
				</section>

				<section id="argus-logs" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
					<div class="argus-seo-section-heading">
						<h2><?php esc_html_e( 'Local Logs', 'argus-seo' ); ?></h2>
						<p><?php esc_html_e( 'Optional housekeeping: keep local admin logs only for a short window so Panoptes stays lightweight on the site database.', 'argus-seo' ); ?></p>
					</div>

					<div class="argus-seo-field-grid">
						<label class="argus-seo-inline-field">
							<span><?php esc_html_e( 'Keep logs for', 'argus-seo' ); ?></span>
							<input
								type="number"
								min="3"
								max="90"
								step="1"
								name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[log_retention_days]"
								value="<?php echo esc_attr( $log_retention_days ); ?>"
							/>
						</label>
						<label class="argus-seo-inline-field">
							<span><?php esc_html_e( 'When the plugin is deleted', 'argus-seo' ); ?></span>
							<span>
								<input type="hidden" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[delete_data_present]" value="1" />
								<input type="checkbox" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $options['delete_data_on_uninstall'] ) ); ?> />
								<?php esc_html_e( 'Also delete all Argus data: SEO titles and descriptions, native controls, settings, API keys, scans, suggestions and logs. Leave unchecked to keep them for a reinstall.', 'argus-seo' ); ?>
							</span>
						</label>
					</div>

					<p class="description">
						<?php esc_html_e( 'Recommended default: 15 days. Lower retention keeps the database leaner on busy sites.', 'argus-seo' ); ?>
					</p>
				</section>
				</div>

				<div class="argus-seo-settings-actions argus-settings-savebar">
					<p class="argus-settings-savebar__note" data-dirty-text="<?php esc_attr_e( 'You have unsaved changes.', 'argus-seo' ); ?>" aria-live="polite"><?php esc_html_e( 'Connection tests and metadata import run on their own and do not save other changes.', 'argus-seo' ); ?></p>
					<?php submit_button( __( 'Save settings', 'argus-seo' ), 'primary', 'submit', false ); ?>
				</div>
			</form>
		</section>

		<aside class="argus-seo-settings-sidebar">
			<section class="argus-seo-card">
				<div class="argus-seo-section-heading">
					<h2><?php esc_html_e( 'At A Glance', 'argus-seo' ); ?></h2>
					<p><?php esc_html_e( 'The current configuration, without the noise.', 'argus-seo' ); ?></p>
				</div>

				<div class="argus-seo-summary-list">
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Profile', 'argus-seo' ); ?></span>
						<strong><?php echo esc_html( isset( $site_profile['label'] ) ? $site_profile['label'] : __( 'Unknown', 'argus-seo' ) ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Scan mode', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-label"><?php echo esc_html( isset( $selected_scan_mode_data['label'] ) ? $selected_scan_mode_data['label'] : '' ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Speed', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-speed"><?php echo esc_html( isset( $selected_scan_mode_data['speed'] ) ? $selected_scan_mode_data['speed'] : '' ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'AI usage', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-ai"><?php echo esc_html( isset( $selected_scan_mode_data['ai_usage'] ) ? $selected_scan_mode_data['ai_usage'] : '' ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Scheduled scans', 'argus-seo' ); ?></span>
						<strong><?php echo esc_html( isset( $schedule_data['frequency_label'] ) ? $schedule_data['frequency_label'] : __( 'Daily', 'argus-seo' ) ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Local log retention', 'argus-seo' ); ?></span>
						<strong>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: days count. */
									_n( '%d day', '%d days', $log_retention_days, 'argus-seo' ),
									$log_retention_days
								)
							);
							?>
						</strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Next scheduled run', 'argus-seo' ); ?></span>
						<strong><?php echo esc_html( isset( $schedule_data['next_run_label'] ) ? $schedule_data['next_run_label'] : __( 'Will be scheduled shortly', 'argus-seo' ) ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'AI route', 'argus-seo' ); ?></span>
						<strong><?php echo esc_html( $summary_route_label ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Content types', 'argus-seo' ); ?></span>
						<strong><?php echo esc_html( implode( ', ', $content_type_labels ) ); ?></strong>
					</div>
					<?php if ( ! empty( $supported_taxonomies ) ) : ?>
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Archive terms', 'argus-seo' ); ?></span>
							<strong><?php echo esc_html( implode( ', ', $supported_taxonomies ) ); ?></strong>
						</div>
					<?php endif; ?>
				</div>
			</section>

			<section class="argus-seo-card">
				<div class="argus-seo-section-heading">
					<h2><?php esc_html_e( 'What Panoptes Will Do', 'argus-seo' ); ?></h2>
					<p><?php esc_html_e( 'A short explanation of the current scan setup.', 'argus-seo' ); ?></p>
				</div>

				<div class="argus-seo-ai-estimate">
					<p><strong class="argus-seo-selected-mode-label"><?php echo esc_html( isset( $selected_scan_mode_data['label'] ) ? $selected_scan_mode_data['label'] : '' ); ?></strong></p>
					<p class="argus-seo-selected-mode-description"><?php echo esc_html( isset( $selected_scan_mode_data['description'] ) ? $selected_scan_mode_data['description'] : '' ); ?></p>
					<p class="argus-seo-selected-mode-detail"><?php echo esc_html( isset( $selected_scan_mode_data['detail'] ) ? $selected_scan_mode_data['detail'] : '' ); ?></p>
				</div>

				<div class="argus-seo-summary-list">
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Speed', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-speed"><?php echo esc_html( isset( $selected_scan_mode_data['speed'] ) ? $selected_scan_mode_data['speed'] : '' ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'AI usage', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-ai"><?php echo esc_html( isset( $selected_scan_mode_data['ai_usage'] ) ? $selected_scan_mode_data['ai_usage'] : '' ); ?></strong>
					</div>
					<div class="argus-seo-summary-item">
						<span><?php esc_html_e( 'Best for', 'argus-seo' ); ?></span>
						<strong class="argus-seo-selected-mode-best-for"><?php echo esc_html( isset( $selected_scan_mode_data['best_for'] ) ? $selected_scan_mode_data['best_for'] : '' ); ?></strong>
					</div>
					<?php if ( 'simple' !== $selected_scan_mode ) : ?>
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Current recommendation', 'argus-seo' ); ?></span>
							<strong>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: provider label, 2: model label. */
										__( '%1$s · %2$s', 'argus-seo' ),
										isset( $ai_plan['recommended_provider_label'] ) ? $ai_plan['recommended_provider_label'] : __( 'No provider', 'argus-seo' ),
										isset( $ai_plan['recommended_model_label'] ) ? $ai_plan['recommended_model_label'] : __( 'No model', 'argus-seo' )
									)
								);
								?>
							</strong>
						</div>
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Estimated AI load', 'argus-seo' ); ?></span>
							<strong><?php echo esc_html( isset( $ai_plan['analysis_scale_label'] ) ? $ai_plan['analysis_scale_label'] : __( 'No AI load', 'argus-seo' ) ); ?></strong>
						</div>
						<div class="argus-seo-summary-item">
							<span><?php esc_html_e( 'Workload', 'argus-seo' ); ?></span>
							<strong><?php echo esc_html( isset( $ai_plan['analysis_scale_label'] ) ? $ai_plan['analysis_scale_label'] : '' ); ?></strong>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $ai_plan['usage_breakdown'] ) && is_array( $ai_plan['usage_breakdown'] ) ) : ?>
					<div class="argus-seo-ai-breakdown argus-seo-ai-breakdown-compact">
						<div class="argus-seo-section-heading">
							<h3><?php esc_html_e( 'Estimated AI usage by task', 'argus-seo' ); ?></h3>
							<p><?php esc_html_e( 'This is Panoptes planning inside WordPress, not exact provider billing usage.', 'argus-seo' ); ?></p>
						</div>
						<div class="argus-seo-ai-breakdown-list">
							<?php foreach ( $ai_plan['usage_breakdown'] as $usage_row ) : ?>
								<article class="argus-seo-ai-breakdown-item">
									<div class="argus-seo-ai-breakdown-header">
										<strong><?php echo esc_html( $usage_row['label'] ); ?></strong>
										<span class="argus-seo-pill"><?php echo esc_html( $usage_row['load_label'] ); ?></span>
									</div>
									<p class="argus-seo-ai-meta"><?php echo esc_html( $usage_row['tokens_label'] ); ?></p>
									<div class="argus-seo-ai-load-bar" aria-hidden="true">
										<span style="width: <?php echo esc_attr( (int) $usage_row['load_percent'] ); ?>%;"></span>
									</div>
									<p class="argus-seo-ai-meta"><?php echo esc_html( $usage_row['summary'] ); ?></p>
								</article>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>
			</section>
		</aside>
	</div>

	<?php foreach ( $provider_model_choices as $provider_key => $provider_data ) : ?>
		<form id="<?php echo esc_attr( 'argus-seo-test-' . $provider_key ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="argus-seo-hidden-form">
			<?php wp_nonce_field( 'argus_panoptes_test_ai_connection' ); ?>
			<input type="hidden" name="action" value="argus_panoptes_test_ai_connection" />
			<input type="hidden" name="provider" value="<?php echo esc_attr( $provider_key ); ?>" />
		</form>
	<?php endforeach; ?>
</div>
