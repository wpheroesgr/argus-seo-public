<?php
/**
 * Bulk SEO metadata editor screen.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$argus_base_url    = admin_url( 'admin.php?page=argus-seo-bulk' );
$argus_total_pages = max( 1, (int) ceil( $data['total'] / Argus_Panoptes_Bulk_Editor::PER_PAGE ) );
$argus_return_url  = add_query_arg(
	array(
		'post_type' => $post_type,
		'filter'    => $filter,
		'paged'     => $paged,
		's'         => $search,
	),
	$argus_base_url
);
?>
<div class="wrap argus-seo-dashboard argus-seo-bulk-page">
	<div class="argus-seo-hero">
		<img class="argus-seo-character" src="<?php echo esc_url( ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png' ); ?>" width="160" height="160" alt="" aria-hidden="true" />
		<p class="argus-seo-eyebrow"><?php esc_html_e( 'Panoptes Workbench', 'argus-seo' ); ?></p>
		<h1><?php esc_html_e( 'Bulk SEO Editor', 'argus-seo' ); ?></h1>
		<p class="argus-seo-intro">
			<?php
			/* translators: %s: metadata storage label. */
			echo esc_html( sprintf( __( 'Edit SEO titles and meta descriptions for many entries at once. Values are saved to %s. Only changed rows are saved; empty fields fall back to WordPress or your title template.', 'argus-seo' ), $label ) );
			?>
		</p>
	</div>

	<?php if ( null !== $saved ) : ?>
		<div class="notice notice-<?php echo esc_attr( $failed ? 'warning' : 'success' ); ?> is-dismissible" role="status"><p>
			<?php
			/* translators: 1: saved rows, 2: failed rows. */
			echo esc_html( sprintf( __( 'Saved %1$d entries. %2$d could not be saved.', 'argus-seo' ), $saved, $failed ) );
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( ! $writable ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'Metadata editing is unavailable under the current SEO ownership or provider compatibility policy. Values are shown read-only.', 'argus-seo' ); ?></p></div>
	<?php endif; ?>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="argus-bulk-filters">
		<input type="hidden" name="page" value="argus-seo-bulk" />
		<label for="argus-bulk-type"><?php esc_html_e( 'Content type', 'argus-seo' ); ?></label>
		<select id="argus-bulk-type" name="post_type">
			<?php foreach ( $post_types as $argus_type ) : ?>
				<?php $argus_object = get_post_type_object( $argus_type ); ?>
				<option value="<?php echo esc_attr( $argus_type ); ?>" <?php selected( $post_type, $argus_type ); ?>><?php echo esc_html( $argus_object ? $argus_object->labels->name : $argus_type ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="argus-bulk-filter"><?php esc_html_e( 'Show', 'argus-seo' ); ?></label>
		<select id="argus-bulk-filter" name="filter">
			<?php foreach ( $filters as $argus_key => $argus_label ) : ?>
				<option value="<?php echo esc_attr( $argus_key ); ?>" <?php selected( $filter, $argus_key ); ?>><?php echo esc_html( $argus_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="argus-bulk-search" class="screen-reader-text"><?php esc_html_e( 'Search', 'argus-seo' ); ?></label>
		<input type="search" id="argus-bulk-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search entries', 'argus-seo' ); ?>" />
		<?php submit_button( __( 'Filter', 'argus-seo' ), 'secondary', '', false ); ?>
	</form>

	<p>
		<?php
		/* translators: 1: number of matching entries, 2: current page, 3: total pages. */
		echo esc_html( sprintf( __( '%1$d entries · page %2$d of %3$d', 'argus-seo' ), $data['total'], $paged, $argus_total_pages ) );
		if ( $data['capped'] ) {
			/* translators: %d: scan limit. */
			echo ' ' . esc_html( sprintf( __( '(filters check the %d most recently modified entries)', 'argus-seo' ), Argus_Panoptes_Bulk_Editor::FILTER_SCAN_LIMIT ) );
		}
		?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( $action ); ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
		<input type="hidden" name="argus_return" value="<?php echo esc_attr( $argus_return_url ); ?>" />
		<table class="widefat striped argus-bulk-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Entry', 'argus-seo' ); ?></th>
				<th scope="col"><?php esc_html_e( 'SEO title', 'argus-seo' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Meta description', 'argus-seo' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $data['rows'] ) : ?>
				<tr><td colspan="3"><?php esc_html_e( 'No entries match this view.', 'argus-seo' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $data['rows'] as $argus_row ) : ?>
				<?php
				$argus_id       = (int) $argus_row['id'];
				$argus_disabled = ! $writable || ! $argus_row['can_edit'] || $argus_row['unsupported'];
				$argus_name     = 'argus_bulk[' . $argus_id . ']';
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( '' !== $argus_row['name'] ? $argus_row['name'] : __( '(no title)', 'argus-seo' ) ); ?></strong>
						<?php if ( 'publish' !== $argus_row['status'] ) : ?>
							<span class="argus-bulk-status">— <?php echo esc_html( $argus_row['status'] ); ?></span>
						<?php endif; ?>
						<div class="row-actions">
							<?php if ( $argus_row['edit'] ) : ?>
								<a href="<?php echo esc_url( $argus_row['edit'] ); ?>"><?php esc_html_e( 'Edit', 'argus-seo' ); ?></a> |
							<?php endif; ?>
							<a href="<?php echo esc_url( $argus_row['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'argus-seo' ); ?></a>
						</div>
						<?php if ( ! $argus_disabled ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $argus_name ); ?>[orig_title]" value="<?php echo esc_attr( $argus_row['title'] ); ?>" />
							<input type="hidden" name="<?php echo esc_attr( $argus_name ); ?>[orig_description]" value="<?php echo esc_attr( $argus_row['description'] ); ?>" />
						<?php endif; ?>
					</td>
					<td>
						<label class="screen-reader-text" for="argus-bulk-title-<?php echo esc_attr( (string) $argus_id ); ?>"><?php esc_html_e( 'SEO title', 'argus-seo' ); ?></label>
						<input type="text" class="widefat argus-bulk-field" data-limit="<?php echo esc_attr( (string) Argus_Panoptes_Bulk_Editor::TITLE_LONG ); ?>" id="argus-bulk-title-<?php echo esc_attr( (string) $argus_id ); ?>" name="<?php echo esc_attr( $argus_name ); ?>[title]" value="<?php echo esc_attr( $argus_row['title'] ); ?>" maxlength="300" <?php disabled( $argus_disabled ); ?> />
						<span class="argus-bulk-counter description" aria-live="polite"></span>
					</td>
					<td>
						<label class="screen-reader-text" for="argus-bulk-desc-<?php echo esc_attr( (string) $argus_id ); ?>"><?php esc_html_e( 'Meta description', 'argus-seo' ); ?></label>
						<textarea class="widefat argus-bulk-field" rows="2" data-limit="<?php echo esc_attr( (string) Argus_Panoptes_Bulk_Editor::DESCRIPTION_LONG ); ?>" id="argus-bulk-desc-<?php echo esc_attr( (string) $argus_id ); ?>" name="<?php echo esc_attr( $argus_name ); ?>[description]" maxlength="500" <?php disabled( $argus_disabled ); ?>><?php echo esc_textarea( $argus_row['description'] ); ?></textarea>
						<span class="argus-bulk-counter description" aria-live="polite"></span>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="submit">
			<?php submit_button( __( 'Save changes', 'argus-seo' ), 'primary', 'submit', false, $writable && $data['rows'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
		</p>
	</form>

	<?php if ( $argus_total_pages > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', $argus_return_url ),
						'format'  => '',
						'current' => $paged,
						'total'   => $argus_total_pages,
					)
				)
			);
			?>
		</div></div>
	<?php endif; ?>
</div>
