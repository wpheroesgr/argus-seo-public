<?php
/**
 * Admin dashboard view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$profile           = isset( $dashboard_data['profile'] ) ? $dashboard_data['profile'] : array();
$summary           = isset( $dashboard_data['summary'] ) ? $dashboard_data['summary'] : array();
$inventory         = isset( $dashboard_data['inventory'] ) ? $dashboard_data['inventory'] : array();
$issues            = isset( $dashboard_data['issues'] ) ? $dashboard_data['issues'] : array();
$low_items         = isset( $dashboard_data['lowest_scoring_items'] ) ? $dashboard_data['lowest_scoring_items'] : array();
$ai_plan           = isset( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();
$get_ai_load_label = static function ( $estimated_tokens ) {
	$estimated_tokens = (int) $estimated_tokens;

	if ( $estimated_tokens <= 0 ) {
		return __( 'None', 'argus-seo' );
	}

	if ( $estimated_tokens >= 120000 ) {
		return __( 'Higher', 'argus-seo' );
	}

	if ( $estimated_tokens >= 40000 ) {
		return __( 'Balanced', 'argus-seo' );
	}

	return __( 'Light', 'argus-seo' );
};
?>
<div class="wrap argus-seo-dashboard">
	<div class="argus-seo-hero">
		<p><?php esc_html_e( 'Local preview only. Opening this page does not contact AI providers or save a scan snapshot.', 'argus-seo' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history' ) ); ?>"><?php esc_html_e( 'Run and save a scan', 'argus-seo' ); ?></a></p>
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'All-Seeing Analytics', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Argus SEO Dashboard', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php echo esc_html( isset( $profile['description'] ) ? $profile['description'] : __( 'Panoptes analyzes the current site structure and highlights SEO readiness signals.', 'argus-seo' ) ); ?>
		</p>
		<p class="argus-seo-note">
			<?php
			echo esc_html(
				__( 'Panoptes keeps scans lightweight by reviewing only the most recent and most actionable content in each supported content type.', 'argus-seo' )
			);
			?>
		</p>
	</div>

	<div class="argus-seo-stats">
		<section class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Detected Site Type', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( isset( $profile['label'] ) ? $profile['label'] : __( 'Unknown', 'argus-seo' ) ); ?></p>
		</section>

		<section class="argus-seo-stat-card argus-seo-stat-card-score argus-seo-score-tone-<?php echo esc_attr( isset( $summary['site_score_tone'] ) ? $summary['site_score_tone'] : 'fair' ); ?>">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Panoptes Score', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $summary['site_score'] ) ? (int) $summary['site_score'] : 0 ) ); ?>/100</p>
			<p class="argus-seo-stat-breakdown"><?php echo esc_html( isset( $summary['site_score_label'] ) ? $summary['site_score_label'] : '' ); ?></p>
		</section>

		<section class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Published Entries', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $summary['published_total'] ) ? (int) $summary['published_total'] : 0 ) ); ?></p>
		</section>

		<section class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Items Scanned', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $summary['scanned_total'] ) ? (int) $summary['scanned_total'] : 0 ) ); ?></p>
		</section>

		<section class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Panoptes Findings', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $summary['issue_total'] ) ? (int) $summary['issue_total'] : 0 ) ); ?></p>
			<p class="argus-seo-stat-breakdown">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: critical issue count, 2: warning issue count, 3: notice issue count. */
						__( '%1$d critical, %2$d warnings, %3$d notices', 'argus-seo' ),
						isset( $summary['critical_total'] ) ? (int) $summary['critical_total'] : 0,
						isset( $summary['warning_total'] ) ? (int) $summary['warning_total'] : 0,
						isset( $summary['notice_total'] ) ? (int) $summary['notice_total'] : 0
					)
				);
				?>
			</p>
		</section>
	</div>

	<div class="argus-seo-grid">
		<section class="argus-seo-card argus-seo-card-profile">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Panoptes Site Profile', 'argus-seo' ); ?></h2>
				<span class="argus-seo-profile-badge argus-seo-profile-badge-<?php echo esc_attr( isset( $profile['type'] ) ? $profile['type'] : 'unknown' ); ?>">
					<?php echo esc_html( isset( $profile['label'] ) ? $profile['label'] : __( 'Unknown', 'argus-seo' ) ); ?>
				</span>
			</div>

			<p class="argus-seo-card-copy">
				<?php echo esc_html( isset( $profile['reason'] ) ? $profile['reason'] : '' ); ?>
			</p>

			<div class="argus-seo-pill-row">
				<?php foreach ( $inventory as $content_type ) : ?>
					<span class="argus-seo-pill"><?php echo esc_html( $content_type['label'] ); ?></span>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="argus-seo-card argus-seo-card-coverage">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Panoptes Coverage By Content Type', 'argus-seo' ); ?></h2>
			</div>

			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Content Type', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Published', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Scanned', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Panoptes Score', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Panoptes Findings', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Estimated AI Load', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Focus', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $inventory as $content_type ) : ?>
							<tr>
								<td><?php echo esc_html( $content_type['label'] ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $content_type['published_count'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $content_type['scanned_count'] ) ); ?></td>
								<td>
									<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( $content_type['score_tone'] ); ?>">
										<?php echo esc_html( number_format_i18n( (int) $content_type['average_score'] ) ); ?>/100
									</span>
								</td>
								<td><?php echo esc_html( number_format_i18n( (int) $content_type['issue_count'] ) ); ?></td>
								<td><?php echo esc_html( $get_ai_load_label( isset( $content_type['estimated_tokens'] ) ? (int) $content_type['estimated_tokens'] : 0 ) ); ?></td>
								<td><?php echo esc_html( $content_type['focus'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
	</div>

	<div class="argus-seo-grid">
		<section class="argus-seo-card argus-seo-card-ai">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Panoptes AI Snapshot', 'argus-seo' ); ?></h2>
				<span class="argus-seo-pill"><?php echo esc_html( isset( $ai_plan['analysis_scale_label'] ) ? $ai_plan['analysis_scale_label'] : '' ); ?></span>
			</div>

			<div class="argus-seo-ai-grid">
				<div>
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Current Mode', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( isset( $ai_plan['current_mode_label'] ) ? $ai_plan['current_mode_label'] : '' ); ?></p>
					<p class="argus-seo-ai-meta"><?php echo esc_html( isset( $ai_plan['current_mode_summary'] ) ? $ai_plan['current_mode_summary'] : '' ); ?></p>
				</div>
				<div>
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Recommended For This Site', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( isset( $ai_plan['recommended_mode_label'] ) ? $ai_plan['recommended_mode_label'] : '' ); ?></p>
					<p class="argus-seo-ai-meta"><?php echo esc_html( isset( $ai_plan['recommended_mode_reason'] ) ? $ai_plan['recommended_mode_reason'] : '' ); ?></p>
				</div>
				<div>
					<p class="argus-seo-stat-label"><?php esc_html_e( 'AI Provider', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( isset( $ai_plan['recommended_provider_label'] ) ? $ai_plan['recommended_provider_label'] : '' ); ?></p>
					<?php if ( ! empty( $ai_plan['recommended_model_label'] ) && ( ( $ai_plan['recommended_provider_label'] ?? '' ) !== $ai_plan['recommended_model_label'] ) ) : ?>
						<p class="argus-seo-ai-meta"><?php echo esc_html( $ai_plan['recommended_model_label'] ); ?></p>
					<?php endif; ?>
				</div>
				<div>
					<p class="argus-seo-stat-label"><?php esc_html_e( 'Estimated AI Load', 'argus-seo' ); ?></p>
					<p class="argus-seo-ai-value"><?php echo esc_html( isset( $ai_plan['usage_label'] ) ? $ai_plan['usage_label'] : '' ); ?></p>
					<p class="argus-seo-ai-meta"><?php echo esc_html( isset( $ai_plan['usage_hint'] ) ? $ai_plan['usage_hint'] : '' ); ?></p>
				</div>
			</div>

			<div class="argus-seo-ai-load">
				<div class="argus-seo-ai-load-header">
					<span><?php esc_html_e( 'Estimated AI load for a full site pass', 'argus-seo' ); ?></span>
					<strong><?php echo esc_html( isset( $ai_plan['load_bar_label'] ) ? $ai_plan['load_bar_label'] : '' ); ?></strong>
				</div>
				<div class="argus-seo-ai-load-bar" aria-hidden="true">
					<span style="width: <?php echo esc_attr( isset( $ai_plan['load_bar_percent'] ) ? (int) $ai_plan['load_bar_percent'] : 0 ); ?>%;"></span>
				</div>
				<p class="argus-seo-ai-meta">
					<?php
					echo esc_html( isset( $ai_plan['usage_hint'] ) ? $ai_plan['usage_hint'] : '' );
					?>
				</p>
			</div>

			<p class="argus-seo-card-copy">
				<?php echo esc_html( isset( $ai_plan['strategy_message'] ) ? $ai_plan['strategy_message'] : '' ); ?>
			</p>

			<?php if ( ! empty( $ai_plan['usage_breakdown'] ) && is_array( $ai_plan['usage_breakdown'] ) ) : ?>
				<div class="argus-seo-ai-breakdown">
					<div class="argus-seo-card-heading">
						<h3><?php esc_html_e( 'Where AI usage is estimated', 'argus-seo' ); ?></h3>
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
								<p class="argus-seo-card-copy"><?php echo esc_html( $usage_row['summary'] ); ?></p>
								<p class="argus-seo-ai-meta"><?php echo esc_html( $usage_row['provider_line'] ); ?></p>
							</article>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $ai_plan['recommended_reason'] ) ) : ?>
				<p class="argus-seo-card-copy">
					<?php echo esc_html( $ai_plan['recommended_reason'] ); ?>
				</p>
			<?php endif; ?>

			<p class="argus-seo-card-copy">
				<?php esc_html_e( 'This recommendation is for planning only. Argus contacts only the provider you save explicitly in Settings, and only for a scan you allow to use AI.', 'argus-seo' ); ?>
			</p>

			<p class="argus-seo-issue-action">
				<a class="argus-seo-action-button" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-settings' ) ); ?>">
					<?php esc_html_e( 'Open settings', 'argus-seo' ); ?>
				</a>
			</p>
		</section>

		<section class="argus-seo-card argus-seo-card-low-score">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Lowest Panoptes Scores', 'argus-seo' ); ?></h2>
			</div>

			<?php if ( empty( $low_items ) ) : ?>
				<p class="argus-seo-card-copy">
					<?php esc_html_e( 'Panoptes has not scanned enough content yet to rank entries by score.', 'argus-seo' ); ?>
				</p>
			<?php else : ?>
				<div class="argus-seo-low-list">
					<?php foreach ( $low_items as $item ) : ?>
						<article class="argus-seo-low-item">
							<div class="argus-seo-low-header">
								<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( $item['score_tone'] ); ?>">
									<?php echo esc_html( number_format_i18n( (int) $item['score'] ) ); ?>/100
								</span>
								<span class="argus-seo-issue-type"><?php echo esc_html( $item['content_label'] ); ?></span>
							</div>
							<h3><?php echo esc_html( $item['content_title'] ); ?></h3>
							<p class="argus-seo-low-copy">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: score label, 2: issue count, 3: estimated AI load label. */
										__( 'Panoptes rates this %1$s, found %2$d issues, and expects a %3$s AI load for a deeper review.', 'argus-seo' ),
										$item['score_label'],
										(int) $item['issue_count'],
										strtolower( $get_ai_load_label( isset( $item['estimated_tokens'] ) ? (int) $item['estimated_tokens'] : 0 ) )
									)
								);
								?>
							</p>
							<?php if ( ! empty( $item['edit_link'] ) ) : ?>
								<p class="argus-seo-issue-action">
									<a class="argus-seo-action-button" href="<?php echo esc_url( $item['edit_link'] ); ?>">
										<?php esc_html_e( 'Open editor', 'argus-seo' ); ?>
									</a>
								</p>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
	</div>

	<section class="argus-seo-issues">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Panoptes Recommendations', 'argus-seo' ); ?></h2>
		</div>

		<?php if ( empty( $issues ) ) : ?>
			<div class="argus-seo-card">
				<p class="argus-seo-card-copy">
					<?php esc_html_e( 'Panoptes did not detect priority findings in the current scan sample.', 'argus-seo' ); ?>
				</p>
			</div>
		<?php else : ?>
			<div class="argus-seo-issue-list">
				<?php foreach ( $issues as $issue ) : ?>
					<article class="argus-seo-issue argus-seo-issue-<?php echo esc_attr( strtolower( $issue['severity'] ) ); ?>">
						<div class="argus-seo-issue-topline">
							<span class="argus-seo-issue-badge argus-seo-issue-badge-<?php echo esc_attr( strtolower( $issue['severity'] ) ); ?>">
								<?php echo esc_html( $issue['severity_label'] ); ?>
							</span>
							<span class="argus-seo-issue-type"><?php echo esc_html( $issue['content_label'] ); ?></span>
							<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( $issue['item_score_tone'] ); ?>">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: item score. */
										__( 'Score %d', 'argus-seo' ),
										(int) $issue['item_score']
									)
								);
								?>
							</span>
						</div>

						<h3><?php echo esc_html( $issue['content_title'] ); ?></h3>
						<p class="argus-seo-issue-rule"><?php echo esc_html( isset( $issue['primary_rule_label'] ) ? $issue['primary_rule_label'] : $issue['rule_label'] ); ?></p>
						<p class="argus-seo-issue-voice"><?php esc_html_e( 'Panoptes says', 'argus-seo' ); ?></p>
						<p class="argus-seo-issue-message"><?php echo esc_html( $issue['message'] ); ?></p>
						<?php if ( ! empty( $issue['additional_labels'] ) ) : ?>
							<p class="argus-seo-meta-subtle">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: extra rule labels. */
										__( 'Also flagged: %s', 'argus-seo' ),
										implode( ', ', $issue['additional_labels'] )
									)
								);
								?>
							</p>
						<?php endif; ?>
						<p class="argus-seo-issue-deduction">
							<?php
								echo esc_html(
									sprintf(
										/* translators: 1: score deduction, 2: issue count. */
										_n( 'Score impact: -%1$d across %2$d issue', 'Score impact: -%1$d across %2$d issues', (int) ( isset( $issue['issue_count'] ) ? $issue['issue_count'] : 1 ), 'argus-seo' ),
										(int) ( isset( $issue['total_deduction'] ) ? $issue['total_deduction'] : $issue['deduction'] ),
										(int) ( isset( $issue['issue_count'] ) ? $issue['issue_count'] : 1 )
									)
								);
							?>
						</p>

							<?php if ( ! empty( $issue['edit_link'] ) ) : ?>
								<p class="argus-seo-issue-action">
									<a class="argus-seo-action-button" href="<?php echo esc_url( $issue['edit_link'] ); ?>">
										<?php esc_html_e( 'Open editor', 'argus-seo' ); ?>
									</a>
								</p>
							<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>
</div>
