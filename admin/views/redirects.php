<?php
/**
 * Redirects and 404 log screen.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$argus_messages = array(
	'added'          => array( 'success', __( 'Redirect saved.', 'argus-seo' ) ),
	'deleted'        => array( 'success', __( 'Redirect deleted.', 'argus-seo' ) ),
	'log_cleared'    => array( 'success', __( '404 log cleared.', 'argus-seo' ) ),
	'log_deleted'    => array( 'success', __( '404 entry removed.', 'argus-seo' ) ),
	'invalid_source' => array( 'error', __( 'The source must be a path on this site that starts with a slash, for example /old-page/. Admin, REST and login paths cannot be redirected.', 'argus-seo' ) ),
	'invalid_target' => array( 'error', __( 'The target must be a path on this site (starting with a slash) or a full URL on this site. External domains are not allowed.', 'argus-seo' ) ),
	'loop'           => array( 'error', __( 'This redirect was rejected because it would create a redirect loop.', 'argus-seo' ) ),
	'limit'          => array( 'error', __( 'The maximum number of redirects has been reached. Delete unused rules first.', 'argus-seo' ) ),
	'db_error'       => array( 'error', __( 'The redirect could not be saved because of a database error.', 'argus-seo' ) ),
);
?>
<div class="wrap argus-seo-dashboard argus-seo-redirects-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Routes', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Redirects & 404 Log', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php esc_html_e( 'Exact-path 301 and 302 redirects to pages on this site, plus a capped log of missing URLs. The log stores only the path, hit count and dates; no IP addresses, user agents or referrers.', 'argus-seo' ); ?>
		</p>
	</div>

	<?php if ( isset( $argus_messages[ $result ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $argus_messages[ $result ][0] ); ?> is-dismissible" role="status"><p><?php echo esc_html( $argus_messages[ $result ][1] ); ?></p></div>
	<?php endif; ?>

	<section class="argus-seo-card">
		<h2><?php esc_html_e( 'Add or update a redirect', 'argus-seo' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( $action_prefix . '_add' ); ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action_prefix . '_add' ); ?>" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="argus-redirect-source"><?php esc_html_e( 'From path', 'argus-seo' ); ?></label></th>
					<td><input type="text" class="regular-text code" id="argus-redirect-source" name="source" value="<?php echo esc_attr( $prefill ); ?>" placeholder="/old-page/" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="argus-redirect-target"><?php esc_html_e( 'To', 'argus-seo' ); ?></label></th>
					<td><input type="text" class="regular-text code" id="argus-redirect-target" name="target" value="" placeholder="/new-page/" required />
					<p class="description"><?php esc_html_e( 'A path on this site or a full URL on this site. Saving an existing source path replaces its target.', 'argus-seo' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="argus-redirect-status"><?php esc_html_e( 'Type', 'argus-seo' ); ?></label></th>
					<td><select id="argus-redirect-status" name="status_code">
						<option value="301"><?php esc_html_e( '301 Permanent', 'argus-seo' ); ?></option>
						<option value="302"><?php esc_html_e( '302 Temporary', 'argus-seo' ); ?></option>
					</select></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save redirect', 'argus-seo' ), 'primary', 'submit', false ); ?>
		</form>
	</section>

	<section class="argus-seo-card">
		<h2>
		<?php
		/* translators: %d: number of redirect rules. */
		echo esc_html( sprintf( _n( '%d redirect', '%d redirects', count( $rules ), 'argus-seo' ), count( $rules ) ) );
		?>
		</h2>
		<?php if ( ! $rules ) : ?>
			<p><?php esc_html_e( 'No redirects yet.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'From', 'argus-seo' ); ?></th><th><?php esc_html_e( 'To', 'argus-seo' ); ?></th><th><?php esc_html_e( 'Type', 'argus-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'argus-seo' ); ?></th><th><?php esc_html_e( 'Last hit (UTC)', 'argus-seo' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'argus-seo' ); ?></span></th></tr></thead>
				<tbody>
				<?php foreach ( $rules as $rule ) : ?>
					<tr>
						<td><code><?php echo esc_html( $rule['source_path'] ); ?></code></td>
						<td><code><?php echo esc_html( $rule['target_url'] ); ?></code></td>
						<td><?php echo esc_html( (string) (int) $rule['status_code'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) $rule['hits'] ) ); ?></td>
						<td><?php echo esc_html( $rule['last_hit'] ? $rule['last_hit'] : '—' ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( $action_prefix . '_delete' ); ?>
								<input type="hidden" name="action" value="<?php echo esc_attr( $action_prefix . '_delete' ); ?>" />
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) (int) $rule['id'] ); ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'argus-seo' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>

	<section class="argus-seo-card">
		<h2><?php esc_html_e( '404 log', 'argus-seo' ); ?></h2>
		<p class="description">
			<?php
			if ( $log_enabled ) {
				/* translators: 1: maximum rows, 2: retention days. */
				echo esc_html( sprintf( __( 'Keeps at most %1$d paths; paths unseen for %2$d days are removed. Admin, REST, login and feed requests are never logged. Turn logging off in Settings > Search Engines.', 'argus-seo' ), Argus_Panoptes_Redirects::LOG_LIMIT, Argus_Panoptes_Redirects::LOG_RETENTION_DAYS ) );
			} else {
				esc_html_e( '404 logging is turned off in Settings > Search Engines. Existing entries are kept until cleared.', 'argus-seo' );
			}
			?>
		</p>
		<?php if ( ! $log ) : ?>
			<p><?php esc_html_e( 'No 404s recorded.', 'argus-seo' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Path', 'argus-seo' ); ?></th><th><?php esc_html_e( 'Hits', 'argus-seo' ); ?></th><th><?php esc_html_e( 'Last seen (UTC)', 'argus-seo' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'argus-seo' ); ?></span></th></tr></thead>
				<tbody>
				<?php foreach ( $log as $entry ) : ?>
					<tr>
						<td><code><?php echo esc_html( $entry['request_path'] ); ?></code></td>
						<td><?php echo esc_html( number_format_i18n( (int) $entry['hits'] ) ); ?></td>
						<td><?php echo esc_html( $entry['last_seen'] ); ?></td>
						<td>
							<?php
							$argus_create_url = add_query_arg(
								array(
									'page'   => 'argus-seo-redirects',
									'source' => rawurlencode( $entry['request_path'] ),
								),
								admin_url( 'admin.php' )
							) . '#argus-redirect-source';
							?>
							<a class="button button-small" href="<?php echo esc_url( $argus_create_url ); ?>"><?php esc_html_e( 'Create redirect', 'argus-seo' ); ?></a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="argus-inline-form">
								<?php wp_nonce_field( $action_prefix . '_delete_log' ); ?>
								<input type="hidden" name="action" value="<?php echo esc_attr( $action_prefix . '_delete_log' ); ?>" />
								<input type="hidden" name="log_id" value="<?php echo esc_attr( (string) (int) $entry['id'] ); ?>" />
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Dismiss', 'argus-seo' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="argus-seo-clear-log">
				<?php wp_nonce_field( $action_prefix . '_clear_log' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( $action_prefix . '_clear_log' ); ?>" />
				<?php submit_button( __( 'Clear 404 log', 'argus-seo' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</section>
</div>
