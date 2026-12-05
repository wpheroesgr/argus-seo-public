<?php
/**
 * Suggestions center view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filters           = isset( $suggestions_data['filters'] ) ? $suggestions_data['filters'] : array();
$counts            = isset( $suggestions_data['counts'] ) ? $suggestions_data['counts'] : array();
$suggestions       = isset( $suggestions_data['suggestions'] ) ? $suggestions_data['suggestions'] : array();
$post_type_choices = isset( $suggestions_data['post_type_choices'] ) ? $suggestions_data['post_type_choices'] : array();
$bulk_actions      = isset( $suggestions_data['bulk_actions'] ) ? $suggestions_data['bulk_actions'] : array();
$active_target     = isset( $suggestions_data['active_target'] ) ? $suggestions_data['active_target'] : __( 'Argus SEO Native Meta', 'argus-seo' );
?>
<div class="wrap argus-seo-dashboard argus-seo-suggestions-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Workflow', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Panoptes Suggestions Center', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php esc_html_e( 'Review stored title and description recommendations, then apply or dismiss them for posts, pages, and products.', 'argus-seo' ); ?>
		</p>
		<p class="argus-seo-note">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: active SEO target label. */
					__( 'Panoptes will write applied suggestions to: %s', 'argus-seo' ),
					$active_target
				)
			);
			?>
		</p>
	</div>

	<?php if ( ! empty( $suggestions_notice['message'] ) ) : ?>
		<div class="notice argus-seo-admin-notice <?php echo ! empty( $suggestions_notice['success'] ) ? 'notice-success' : 'notice-warning'; ?> is-dismissible">
			<p><?php echo esc_html( $suggestions_notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<div class="argus-seo-stats">
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Pending', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['pending'] ) ? (int) $counts['pending'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'All Suggestions', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['all'] ) ? (int) $counts['all'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Applied', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['applied'] ) ? (int) $counts['applied'] : 0 ) ); ?></p>
		</div>
		<div class="argus-seo-stat-card">
			<p class="argus-seo-stat-label"><?php esc_html_e( 'Dismissed', 'argus-seo' ); ?></p>
			<p class="argus-seo-stat-value"><?php echo esc_html( number_format_i18n( isset( $counts['dismissed'] ) ? (int) $counts['dismissed'] : 0 ) ); ?></p>
		</div>
	</div>

	<div class="argus-seo-card argus-seo-card-profile argus-seo-suggestions-filters-card">
		<div class="argus-seo-card-heading">
			<div>
				<h2><?php esc_html_e( 'Suggestions Filters', 'argus-seo' ); ?></h2>
				<p class="argus-seo-card-copy"><?php esc_html_e( 'Use these controls as the header for the suggestion queue below.', 'argus-seo' ); ?></p>
			</div>
			<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history' ) ); ?>">
				<?php esc_html_e( 'Open Scan History', 'argus-seo' ); ?>
			</a>
		</div>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="argus-seo-filter-bar">
			<input type="hidden" name="page" value="argus-seo-suggestions" />
			<label class="argus-seo-inline-field" for="argus-panoptes-filter-status">
				<span><?php esc_html_e( 'Status', 'argus-seo' ); ?></span>
				<select id="argus-panoptes-filter-status" name="suggestion_status">
					<?php
					foreach ( array(
						'all'       => __( 'All statuses', 'argus-seo' ),
						'pending'   => __( 'Pending', 'argus-seo' ),
						'applied'   => __( 'Applied', 'argus-seo' ),
						'dismissed' => __( 'Dismissed', 'argus-seo' ),
					) as $status_key => $status_label ) :
						?>
						<option value="<?php echo esc_attr( $status_key ); ?>" <?php selected( isset( $filters['status'] ) ? $filters['status'] : 'pending', $status_key ); ?>>
							<?php echo esc_html( $status_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="argus-seo-inline-field" for="argus-panoptes-filter-type">
				<span><?php esc_html_e( 'Content Type', 'argus-seo' ); ?></span>
				<select id="argus-panoptes-filter-type" name="suggestion_post_type">
					<option value=""><?php esc_html_e( 'All content types', 'argus-seo' ); ?></option>
					<?php foreach ( $post_type_choices as $post_type_key => $post_type_label ) : ?>
						<option value="<?php echo esc_attr( $post_type_key ); ?>" <?php selected( isset( $filters['post_type'] ) ? $filters['post_type'] : '', $post_type_key ); ?>>
							<?php echo esc_html( $post_type_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</label>

			<div class="argus-seo-filter-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply filters', 'argus-seo' ); ?></button>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-suggestions' ) ); ?>">
					<?php esc_html_e( 'Reset', 'argus-seo' ); ?>
				</a>
			</div>
		</form>
	</div>

	<?php if ( empty( $suggestions ) ) : ?>
		<div class="argus-seo-card argus-seo-issues">
			<p class="argus-seo-card-copy"><?php esc_html_e( 'Panoptes does not have stored suggestions for the current filter set yet. Run a scan from Scan History or broaden the filters.', 'argus-seo' ); ?></p>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( $suggestions_center->get_action_url() ); ?>" class="argus-seo-card argus-seo-issues argus-seo-suggestions-queue-card">
			<?php wp_nonce_field( $suggestions_center->get_action_nonce() ); ?>
			<input type="hidden" name="action" value="argus_panoptes_handle_suggestions" />
			<input type="hidden" name="suggestion_status" value="<?php echo esc_attr( isset( $filters['status'] ) ? $filters['status'] : 'pending' ); ?>" />
			<input type="hidden" name="suggestion_post_type" value="<?php echo esc_attr( isset( $filters['post_type'] ) ? $filters['post_type'] : '' ); ?>" />

			<div class="argus-seo-card-heading">
				<h2><?php esc_html_e( 'Action Queue', 'argus-seo' ); ?></h2>
				<div class="argus-seo-bulk-toolbar">
					<select name="argus_panoptes_suggestions_action">
						<option value=""><?php esc_html_e( 'Bulk action', 'argus-seo' ); ?></option>
						<?php foreach ( $bulk_actions as $bulk_action_key => $bulk_action_label ) : ?>
							<option value="<?php echo esc_attr( $bulk_action_key ); ?>"><?php echo esc_html( $bulk_action_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Run', 'argus-seo' ); ?></button>
				</div>
			</div>

			<div class="argus-seo-table-wrap">
				<table class="argus-seo-table argus-seo-suggestions-table">
					<thead>
						<tr>
							<th scope="col" class="check-column">
								<input type="checkbox" onclick="document.querySelectorAll('.argus-panoptes-suggestion-check').forEach(function(input){input.checked=this.checked;}.bind(this));" />
							</th>
							<th scope="col"><?php esc_html_e( 'Content', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Current Meta', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Panoptes Suggestions', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'argus-seo' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'argus-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $suggestions as $row ) : ?>
							<tr class="argus-seo-suggestion-row">
								<td class="check-column">
									<input class="argus-panoptes-suggestion-check" type="checkbox" name="argus_panoptes_post_ids[]" value="<?php echo esc_attr( $row['post_id'] ); ?>" />
								</td>
								<td>
									<div class="argus-seo-suggestion-stack">
										<strong><?php echo esc_html( $row['title'] ); ?></strong>
										<div class="argus-seo-pill-row">
											<span class="argus-seo-pill"><?php echo esc_html( $row['post_type_label'] ); ?></span>
											<span class="argus-seo-pill"><?php echo esc_html( $row['integration_label'] ); ?></span>
										</div>
										<div class="row-actions argus-seo-native-row-actions">
											<?php if ( ! empty( $row['edit_link'] ) ) : ?>
												<span class="edit">
													<a href="<?php echo esc_url( $row['edit_link'] ); ?>"><?php esc_html_e( 'Edit content', 'argus-seo' ); ?></a>
													<?php if ( ! empty( $row['view_link'] ) || ! empty( $row['latest_scan_id'] ) ) : ?>
														|
													<?php endif; ?>
												</span>
											<?php endif; ?>
											<?php if ( ! empty( $row['view_link'] ) ) : ?>
												<span class="view">
													<a href="<?php echo esc_url( $row['view_link'] ); ?>" target="_blank" rel="noreferrer noopener"><?php esc_html_e( 'View page', 'argus-seo' ); ?></a>
													<?php if ( ! empty( $row['latest_scan_id'] ) ) : ?>
														|
													<?php endif; ?>
												</span>
											<?php endif; ?>
											<?php if ( ! empty( $row['latest_scan_id'] ) ) : ?>
												<span class="scan">
													<a href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-history&scan_id=' . (int) $row['latest_scan_id'] ) ); ?>"><?php esc_html_e( 'View scan', 'argus-seo' ); ?></a>
												</span>
											<?php endif; ?>
										</div>
									</div>
								</td>
								<td>
									<div class="argus-seo-meta-pair">
										<p><strong><?php esc_html_e( 'Title', 'argus-seo' ); ?>:</strong> <?php echo esc_html( ! empty( $row['current_title'] ) ? $row['current_title'] : __( 'Not set yet', 'argus-seo' ) ); ?></p>
										<p><strong><?php esc_html_e( 'Description', 'argus-seo' ); ?>:</strong> <?php echo esc_html( ! empty( $row['current_description'] ) ? $row['current_description'] : __( 'Not set yet', 'argus-seo' ) ); ?></p>
									</div>
								</td>
								<td>
									<div class="argus-seo-meta-pair">
										<p>
											<strong><?php esc_html_e( 'Title', 'argus-seo' ); ?>:</strong>
											<?php echo esc_html( isset( $row['suggestions']['title']['text'] ) ? $row['suggestions']['title']['text'] : __( 'No suggestion stored', 'argus-seo' ) ); ?>
										</p>
										<p class="argus-seo-meta-subtle">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %d: title length. */
													__( 'Length: %d', 'argus-seo' ),
													isset( $row['suggestions']['title']['length'] ) ? (int) $row['suggestions']['title']['length'] : 0
												)
											);
											?>
										</p>
										<p>
											<strong><?php esc_html_e( 'Description', 'argus-seo' ); ?>:</strong>
											<?php echo esc_html( isset( $row['suggestions']['description']['text'] ) ? $row['suggestions']['description']['text'] : __( 'No suggestion stored', 'argus-seo' ) ); ?>
										</p>
										<p class="argus-seo-meta-subtle">
											<?php
											echo esc_html(
												sprintf(
													/* translators: %d: description length. */
													__( 'Length: %d', 'argus-seo' ),
													isset( $row['suggestions']['description']['length'] ) ? (int) $row['suggestions']['description']['length'] : 0
												)
											);
											?>
										</p>
										<p class="argus-seo-meta-subtle">
											<?php
											$provider = '';

											if ( ! empty( $row['suggestions']['title']['provider'] ) ) {
												$provider = $row['suggestions']['title']['provider'];
											} elseif ( ! empty( $row['suggestions']['description']['provider'] ) ) {
												$provider = $row['suggestions']['description']['provider'];
											}

											$model = '';

											if ( ! empty( $row['suggestions']['title']['model'] ) ) {
												$model = $row['suggestions']['title']['model'];
											} elseif ( ! empty( $row['suggestions']['description']['model'] ) ) {
												$model = $row['suggestions']['description']['model'];
											}

											if ( '' !== $provider || '' !== $model ) {
												echo esc_html(
													sprintf(
														/* translators: 1: provider, 2: model. */
														__( 'Planner target: %1$s %2$s', 'argus-seo' ),
														$provider,
														$model
													)
												);
											} else {
												esc_html_e( 'Planner target: Panoptes local heuristics', 'argus-seo' );
											}
											?>
										</p>
									</div>
								</td>
								<td>
									<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $row['status_tone'] ) ? $row['status_tone'] : 'pending' ); ?>">
										<?php echo esc_html( isset( $row['status_label'] ) ? $row['status_label'] : __( 'Pending', 'argus-seo' ) ); ?>
									</span>
								</td>
								<td>
									<div class="argus-seo-row-actions">
										<?php
										foreach ( array(
											'apply'   => __( 'Apply', 'argus-seo' ),
											'dismiss' => __( 'Dismiss', 'argus-seo' ),
										) as $action_key => $action_label ) :
											$action_url = wp_nonce_url(
												add_query_arg(
													array(
														'action'                           => 'argus_panoptes_handle_suggestions',
														'argus_panoptes_suggestions_action' => $action_key,
														'post_id'                          => (int) $row['post_id'],
														'suggestion_status'                => isset( $filters['status'] ) ? $filters['status'] : 'pending',
														'suggestion_post_type'             => isset( $filters['post_type'] ) ? $filters['post_type'] : '',
													),
													$suggestions_center->get_action_url()
												),
												$suggestions_center->get_action_nonce()
											);
											?>
											<a class="button argus-seo-action-button argus-seo-action-button-<?php echo esc_attr( $action_key ); ?>" href="<?php echo esc_url( $action_url ); ?>">
												<?php echo esc_html( $action_label ); ?>
											</a>
										<?php endforeach; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( ! empty( $suggestions_data['pagination']['total'] ) && $suggestions_data['pagination']['total'] > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg(
									array(
										'page'            => 'argus-seo-suggestions',
										'suggestion_status' => isset( $filters['status'] ) ? $filters['status'] : 'pending',
										'suggestion_post_type' => isset( $filters['post_type'] ) ? $filters['post_type'] : '',
										'suggestion_page' => '%#%',
									),
									admin_url( 'admin.php' )
								),
								'format'  => '',
								'current' => $suggestions_data['pagination']['current'],
								'total'   => $suggestions_data['pagination']['total'],
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</form>
	<?php endif; ?>
</div>
