<?php
/**
 * Logs view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filters         = isset( $logs_data['filters'] ) ? $logs_data['filters'] : array();
$logs            = isset( $logs_data['logs'] ) ? $logs_data['logs'] : array();
$counts          = isset( $logs_data['counts'] ) ? $logs_data['counts'] : array();
$channel_choices = isset( $logs_data['channel_choices'] ) ? $logs_data['channel_choices'] : array();
$level_choices   = isset( $logs_data['level_choices'] ) ? $logs_data['level_choices'] : array();
?>
<div class="wrap argus-seo-dashboard argus-seo-logs-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Memory', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Panoptes Logs', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php esc_html_e( 'Review only the local logs a site admin needs: scans, AI checks, metadata changes, suggestions, and integration activity.', 'argus-seo' ); ?>
		</p>
	</div>

	<div class="argus-seo-stats">
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Total Logs', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['all'] ) ? (int) $counts['all'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Errors', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['error'] ) ? (int) $counts['error'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Warnings', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['warning'] ) ? (int) $counts['warning'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Info', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['info'] ) ? (int) $counts['info'] : 0 ) ); ?></p>
		</div>
	</div>

	<div class="argus-seo-card argus-seo-card-settings argus-seo-logs-toolbar-card">
		<div class="argus-seo-card-heading">
			<div>
				<h2><?php esc_html_e( 'Logs Filters', 'argus-seo' ); ?></h2>
				<p class="argus-seo-card-copy"><?php esc_html_e( 'Use these controls as the header for the local logs list below.', 'argus-seo' ); ?></p>
			</div>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="argus-seo-logs-filters">
			<input type="hidden" name="page" value="argus-seo-logs" />

			<label class="argus-seo-inline-field" for="argus-panoptes-log-channel">
				<span><?php esc_html_e( 'Channel', 'argus-seo' ); ?></span>
				<select id="argus-panoptes-log-channel" name="log_channel">
					<?php foreach ( $channel_choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( isset( $filters['channel'] ) ? $filters['channel'] : '', $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="argus-seo-inline-field" for="argus-panoptes-log-level">
				<span><?php esc_html_e( 'Level', 'argus-seo' ); ?></span>
				<select id="argus-panoptes-log-level" name="log_level">
					<?php foreach ( $level_choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( isset( $filters['level'] ) ? $filters['level'] : '', $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<div class="argus-seo-filter-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter logs', 'argus-seo' ); ?></button>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-logs' ) ); ?>"><?php esc_html_e( 'Reset', 'argus-seo' ); ?></a>
			</div>
		</form>
	</div>

	<div class="argus-seo-card argus-seo-issues">
		<div class="argus-seo-card-heading">
			<h2><?php esc_html_e( 'Recent Local Logs', 'argus-seo' ); ?></h2>
			<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history' ) ); ?>">
				<?php esc_html_e( 'Open Scan History', 'argus-seo' ); ?>
			</a>
		</div>

		<?php if ( empty( $logs ) ) : ?>
			<p class="argus-seo-card-copy"><?php esc_html_e( 'Panoptes has not written local admin logs for the current filter set yet.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Time', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Level', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Channel', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Event', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Details', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $logs as $log ) : ?>
							<?php
							$context_json = ! empty( $log['context'] ) ? wp_json_encode( $log['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : '';
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( get_date_from_gmt( isset( $log['created_at'] ) ? $log['created_at'] : '', 'Y-m-d H:i' ) ); ?></strong>
								</td>
								<td>
									<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $log['level'] ) ? $log['level'] : 'info' ); ?>">
										<?php echo esc_html( isset( $log['level_label'] ) ? $log['level_label'] : __( 'Info', 'argus-seo' ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( isset( $log['channel_label'] ) ? $log['channel_label'] : '' ); ?></td>
								<td>
									<strong><?php echo esc_html( isset( $log['message'] ) ? $log['message'] : '' ); ?></strong>
									<?php if ( ! empty( $log['event_key'] ) ) : ?>
										<p class="argus-seo-meta-subtle"><?php echo esc_html( $log['event_key'] ); ?></p>
									<?php endif; ?>
								</td>
								<td>
									<div class="argus-seo-log-meta">
										<?php if ( ! empty( $log['post_title'] ) ) : ?>
											<p>
												<strong><?php esc_html_e( 'Content:', 'argus-seo' ); ?></strong>
												<?php if ( ! empty( $log['edit_link'] ) ) : ?>
													<a href="<?php echo esc_url( $log['edit_link'] ); ?>"><?php echo esc_html( $log['post_title'] ); ?></a>
												<?php else : ?>
													<?php echo esc_html( $log['post_title'] ); ?>
												<?php endif; ?>
											</p>
										<?php endif; ?>

										<?php if ( ! empty( $log['scan_id'] ) ) : ?>
											<p>
												<strong><?php esc_html_e( 'Scan:', 'argus-seo' ); ?></strong>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history&scan_id=' . (int) $log['scan_id'] ) ); ?>">
													<?php
													echo esc_html(
														sprintf(
															/* translators: %d: scan ID. */
															__( 'Scan #%d', 'argus-seo' ),
															(int) $log['scan_id']
														)
													);
													?>
												</a>
											</p>
										<?php endif; ?>

										<?php if ( ! empty( $log['provider'] ) || ! empty( $log['model'] ) ) : ?>
											<p>
												<strong><?php esc_html_e( 'AI:', 'argus-seo' ); ?></strong>
												<?php echo esc_html( trim( ( isset( $log['provider'] ) ? $log['provider'] : '' ) . ' ' . ( isset( $log['model'] ) ? $log['model'] : '' ) ) ); ?>
											</p>
										<?php endif; ?>
									</div>

									<?php if ( ! empty( $context_json ) ) : ?>
										<details class="argus-seo-log-details">
											<summary><?php esc_html_e( 'View details', 'argus-seo' ); ?></summary>
											<pre><?php echo esc_html( $context_json ); ?></pre>
										</details>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</div>
</div>
