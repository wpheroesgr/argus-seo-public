<?php
/**
 * Scan history view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$scans             = isset( $history_data['scans'] ) ? $history_data['scans'] : array();
$selected_scan     = isset( $history_data['selected_scan'] ) ? $history_data['selected_scan'] : array();
$selected_scan_id  = isset( $history_data['selected_scan_id'] ) ? (int) $history_data['selected_scan_id'] : 0;
$findings          = isset( $history_data['findings'] ) ? $history_data['findings'] : array();
$finding_groups    = isset( $history_data['finding_groups'] ) ? $history_data['finding_groups'] : array();
$scan_runner       = isset( $history_data['scan_runner'] ) ? $history_data['scan_runner'] : array();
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
<div class="wrap argus-seo-dashboard argus-seo-history-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Memory', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Panoptes Scan History', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php esc_html_e( 'Review stored site snapshots, compare score and issue totals over time, and inspect the saved findings from each Panoptes run.', 'argus-seo' ); ?>
		</p>
	</div>

		<div
			class="argus-seo-card argus-seo-card-profile argus-seo-history-runner"
			data-argus-scan="<?php echo esc_attr( wp_json_encode( $scan_runner ) ); ?>"
		>
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Scan Now', 'argus-seo' ); ?></h2>
				<button type="button" class="button button-primary argus-seo-history-scan-start">
					<?php esc_html_e( 'Scan now', 'argus-seo' ); ?>
				</button>
			</div>
			<p class="argus-seo-card-copy"><?php esc_html_e( 'Run a fresh Panoptes scan from the history screen and capture a new snapshot without leaving this page.', 'argus-seo' ); ?></p>
			<p><label><input type="checkbox" class="argus-seo-scan-ai-consent" /> <?php esc_html_e( 'Use configured AI for this scan: send eligible public content snippets, metadata, URLs, and product type and category names to the provider saved in Settings. Auto does not authorize AI. Provider charges may apply. Leave unchecked for a local-only scan.', 'argus-seo' ); ?></label> <a href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-settings' ) ); ?>"><?php esc_html_e( 'Review AI data and provider terms', 'argus-seo' ); ?></a></p>
			<div class="argus-seo-import-progress argus-seo-history-progress" hidden>
				<div class="argus-seo-import-progress-bar">
					<span class="argus-seo-import-progress-fill argus-seo-history-progress-fill" style="width:0%"></span>
				</div>
				<div class="argus-seo-import-progress-meta">
					<strong class="argus-seo-import-progress-percent argus-seo-history-progress-percent">0%</strong>
					<span class="argus-seo-import-progress-status argus-seo-history-progress-status"><?php esc_html_e( 'Ready to run a fresh Panoptes scan snapshot.', 'argus-seo' ); ?></span>
				</div>
			</div>
		</div>

	<?php do_action( 'argus_panoptes_history_jobs' ); ?>

	<?php if ( empty( $scans ) ) : ?>
		<p><?php esc_html_e( 'No saved scans yet. Run your first scan above.', 'argus-seo' ); ?></p>
	<?php else : ?>
		<div class="argus-seo-stats">
			<div class="argus-seo-stat-card argus-seo-stat-card-score">
				<p class="argus-seo-stat-label"><?php esc_html_e( 'Selected Scan Score', 'argus-seo' ); ?></p>
				<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $selected_scan['site_score'] ) ? (int) $selected_scan['site_score'] : 0 ) ); ?></p>
			</div>
			<div class="argus-seo-stat-card">
				<p class="argus-seo-stat-label"><?php esc_html_e( 'Issues', 'argus-seo' ); ?></p>
				<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $selected_scan['issue_total'] ) ? (int) $selected_scan['issue_total'] : 0 ) ); ?></p>
			</div>
			<div class="argus-seo-stat-card">
				<p class="argus-seo-stat-label"><?php esc_html_e( 'Scanned Items', 'argus-seo' ); ?></p>
				<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $selected_scan['scanned_total'] ) ? (int) $selected_scan['scanned_total'] : 0 ) ); ?></p>
			</div>
			<div class="argus-seo-stat-card">
				<p class="argus-seo-stat-label"><?php esc_html_e( 'Estimated AI Load', 'argus-seo' ); ?></p>
				<p class="argus-seo-stat-value"><?php echo esc_html( $get_ai_load_label( isset( $selected_scan['estimated_tokens_scanned'] ) ? (int) $selected_scan['estimated_tokens_scanned'] : 0 ) ); ?></p>
			</div>
		</div>

		<div class="argus-seo-card argus-seo-card-profile">
			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Recent Scans', 'argus-seo' ); ?></h2>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-suggestions' ) ); ?>">
					<?php esc_html_e( 'Open Suggestions Center', 'argus-seo' ); ?>
				</a>
			</div>
			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Scan', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Site Profile', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Coverage', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Issues', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'AI Used', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Action', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $scans as $scan ) : ?>
							<?php $is_selected = isset( $scan['id'] ) && (int) $scan['id'] === $selected_scan_id; ?>
							<tr class="<?php echo $is_selected ? 'argus-seo-row-selected' : ''; ?>">
								<td>
									<strong>
										<?php
										echo esc_html(
											sprintf(
												/* translators: %d: scan ID. */
												__( 'Scan #%d', 'argus-seo' ),
												(int) $scan['id']
											)
										);
										?>
									</strong>
									<p class="argus-seo-meta-subtle"><?php echo esc_html( get_date_from_gmt( $scan['created_at'], 'Y-m-d H:i' ) ); ?></p>
								</td>
								<td>
									<div class="argus-seo-pill-row">
										<span class="argus-seo-profile-badge argus-seo-profile-badge-<?php echo esc_attr( isset( $scan['profile_type'] ) ? $scan['profile_type'] : 'presentation' ); ?>">
											<?php echo esc_html( isset( $scan['profile_label'] ) ? $scan['profile_label'] : __( 'Unknown', 'argus-seo' ) ); ?>
										</span>
										<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( ( isset( $scan['site_score'] ) && (int) $scan['site_score'] >= 80 ) ? 'strong' : ( ( isset( $scan['site_score'] ) && (int) $scan['site_score'] >= 60 ) ? 'fair' : 'risk' ) ); ?>">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %d: site score. */
													__( 'Score %d', 'argus-seo' ),
													isset( $scan['site_score'] ) ? (int) $scan['site_score'] : 0
												)
											);
											?>
										</span>
									</div>
								</td>
								<td>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: scanned total, 2: published total. */
											__( '%1$d scanned / %2$d published', 'argus-seo' ),
											isset( $scan['scanned_total'] ) ? (int) $scan['scanned_total'] : 0,
											isset( $scan['published_total'] ) ? (int) $scan['published_total'] : 0
										)
									);
									?>
								</td>
								<td>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: critical count, 2: warning count, 3: notice count. */
											__( '%1$d critical, %2$d warning, %3$d notice', 'argus-seo' ),
											isset( $scan['critical_total'] ) ? (int) $scan['critical_total'] : 0,
											isset( $scan['warning_total'] ) ? (int) $scan['warning_total'] : 0,
											isset( $scan['notice_total'] ) ? (int) $scan['notice_total'] : 0
										)
									);
									?>
								</td>
								<td>
									<?php if ( ! empty( $scan['ai_provider'] ) || ! empty( $scan['ai_model'] ) ) : ?>
										<?php echo esc_html( trim( $scan['ai_provider'] . ' ' . $scan['ai_model'] ) ); ?>
									<?php else : ?>
										<?php esc_html_e( 'No AI in this snapshot', 'argus-seo' ); ?>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $is_selected ) : ?>
										<span class="argus-seo-history-selected" aria-current="true">
											<?php esc_html_e( 'Selected', 'argus-seo' ); ?>
										</span>
									<?php else : ?>
										<a class="button-link argus-seo-history-link" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history&scan_id=' . (int) $scan['id'] ) ); ?>">
											<?php esc_html_e( 'View findings', 'argus-seo' ); ?>
										</a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="argus-seo-card argus-seo-issues">
			<div class="argus-seo-card-heading">
				<h2>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: scan ID. */
							__( 'Stored Findings for Scan #%d', 'argus-seo' ),
							$selected_scan_id
						)
					);
					?>
				</h2>
			</div>
			<p class="argus-seo-card-copy">
				<?php esc_html_e( 'These are the saved findings captured during the selected Panoptes snapshot. Use them as your stable audit trail even if the live content changes later.', 'argus-seo' ); ?>
			</p>
			<?php if ( count( $findings ) < (int) ( $selected_scan['issue_total'] ?? 0 ) ) : ?>
				<p class="argus-seo-card-copy">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: stored findings count, 2: scan summary count. */
							__( 'This snapshot contains %1$d of the %2$d findings counted in its summary. Older releases stored only a subset. Run a new scan to capture all current findings; missing historical details cannot be recovered.', 'argus-seo' ),
							count( $findings ),
							(int) ( $selected_scan['issue_total'] ?? 0 )
						)
					);
					?>
				</p>
			<?php endif; ?>

			<?php if ( empty( $finding_groups ) ) : ?>
				<p class="argus-seo-card-copy"><?php esc_html_e( 'No findings were stored for this scan.', 'argus-seo' ); ?></p>
			<?php else : ?>
				<div class="argus-seo-issue-list">
					<?php foreach ( $finding_groups as $group ) : ?>
						<article class="argus-seo-issue argus-seo-issue-<?php echo esc_attr( isset( $group['severity'] ) ? $group['severity'] : 'notice' ); ?>">
							<div class="argus-seo-issue-topline">
								<span class="argus-seo-issue-badge argus-seo-issue-badge-<?php echo esc_attr( isset( $group['severity'] ) ? $group['severity'] : 'notice' ); ?>">
									<?php echo esc_html( isset( $group['severity_label'] ) ? $group['severity_label'] : __( 'Notice', 'argus-seo' ) ); ?>
								</span>
								<span class="argus-seo-issue-type"><?php echo esc_html( isset( $group['content_label'] ) ? $group['content_label'] : '' ); ?></span>
								<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( isset( $group['item_score_tone'] ) ? $group['item_score_tone'] : 'fair' ); ?>">
									<?php echo esc_html( isset( $group['item_score_label'] ) ? $group['item_score_label'] : '' ); ?>
								</span>
								<span class="argus-seo-inline-score argus-seo-score-tone-<?php echo esc_attr( ! empty( $group['findings'] ) && count( $group['findings'] ) >= 4 ? 'risk' : 'fair' ); ?>">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: findings count. */
											_n( '%d finding', '%d findings', count( $group['findings'] ), 'argus-seo' ),
											count( $group['findings'] )
										)
									);
									?>
								</span>
							</div>

							<h3><?php echo esc_html( isset( $group['content_title'] ) ? $group['content_title'] : __( '(no title)', 'argus-seo' ) ); ?></h3>
							<div class="argus-seo-history-finding-list">
								<?php foreach ( $group['findings'] as $issue ) : ?>
									<div class="argus-seo-history-finding-item">
										<p class="argus-seo-issue-rule"><?php echo esc_html( isset( $issue['rule_label'] ) ? $issue['rule_label'] : '' ); ?></p>
										<p class="argus-seo-issue-message"><?php echo esc_html( isset( $issue['message'] ) ? $issue['message'] : '' ); ?></p>
										<p class="argus-seo-issue-deduction">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %d: score deduction. */
													__( 'Score impact: -%d', 'argus-seo' ),
													isset( $issue['deduction'] ) ? (int) $issue['deduction'] : 0
												)
											);
											?>
										</p>
									</div>
								<?php endforeach; ?>
							</div>

							<?php if ( ! empty( $group['edit_link'] ) ) : ?>
								<p class="argus-seo-issue-action">
									<a href="<?php echo esc_url( $group['edit_link'] ); ?>"><?php esc_html_e( 'Open content', 'argus-seo' ); ?></a>
								</p>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( ! empty( $selected_scan['ai_reviews'] ) && is_array( $selected_scan['ai_reviews'] ) ) : ?>
			<div class="argus-seo-card">
				<h2><?php esc_html_e( 'AI editorial reviews', 'argus-seo' ); ?></h2>
				<p><?php esc_html_e( 'These judgments are separate from the local checks and do not change the site score. Evidence quotes were checked against the submitted text; editorial claims still need human review.', 'argus-seo' ); ?></p>
				<?php foreach ( $selected_scan['ai_reviews'] as $entry ) : ?>
					<?php $review = $entry['review'] ?? array(); ?>
					<article class="argus-seo-card argus-seo-ai-review">
						<h3><?php echo esc_html( $entry['content_title'] ?? '' ); ?></h3>
						<p>
							<?php
							$assessment_labels = array(
								'reviewed'              => __( 'Editorial review', 'argus-seo' ),
								'no_change_needed'      => __( 'No change recommended', 'argus-seo' ),
								'insufficient_evidence' => __( 'Insufficient evidence', 'argus-seo' ),
							);
							echo esc_html( $assessment_labels[ $review['assessment'] ?? '' ] ?? '' );
							echo ' · ' . esc_html( $review['provider'] ?? '' ) . ' / ' . esc_html( $review['model'] ?? '' );
							?>
						</p>
						<p><strong><?php esc_html_e( 'AI editorial score:', 'argus-seo' ); ?></strong> <?php echo esc_html( isset( $review['score'] ) ? (int) $review['score'] . '/100' : __( 'Not assessed', 'argus-seo' ) ); ?></p>
						<p><?php echo esc_html( $review['summary'] ?? '' ); ?></p>
						<?php foreach ( $review['issues'] ?? array() as $ai_issue ) : ?>
							<h4><?php echo esc_html( $ai_issue['rule_label'] ?? '' ); ?></h4>
							<p><?php echo esc_html( $ai_issue['message'] ?? '' ); ?></p>
							<p><strong><?php esc_html_e( 'Suggested action:', 'argus-seo' ); ?></strong> <?php echo esc_html( $ai_issue['action'] ?? '' ); ?></p>
							<p><strong><?php esc_html_e( 'Priority:', 'argus-seo' ); ?></strong> <?php echo esc_html( $ai_issue['priority'] ?? '' ); ?></p>
							<blockquote><?php echo esc_html( $ai_issue['evidence']['quote'] ?? '' ); ?></blockquote>
							<p><?php esc_html_e( 'Evidence source:', 'argus-seo' ); ?> <?php echo esc_html( $ai_issue['evidence']['source'] ?? '' ); ?></p>
						<?php endforeach; ?>
						<?php
						foreach ( array(
							'title'       => __( 'Suggested SEO title', 'argus-seo' ),
							'description' => __( 'Suggested meta description', 'argus-seo' ),
						) as $field => $field_label ) :
							?>
							<?php if ( ! empty( $review['suggestions'][ $field ] ) ) : ?>
								<h4><?php echo esc_html( $field_label ); ?></h4>
								<p><?php echo esc_html( $review['suggestions'][ $field ] ); ?></p>
								<p><?php echo esc_html( $review['rationale'][ $field ]['reason'] ?? '' ); ?></p>
								<blockquote><?php echo esc_html( $review['rationale'][ $field ]['evidence']['quote'] ?? '' ); ?></blockquote>
							<?php endif; ?>
						<?php endforeach; ?>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
