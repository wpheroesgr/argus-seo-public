<?php
/**
 * Bounded, explicitly selected background AI batch controls.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) {
	return;
}
$job_pages = get_posts(
	array(
		'post_type'      => array_intersect( array( 'page', 'post', 'product' ), Argus_Panoptes_Settings::get_supported_analysis_post_types() ),
		'post_status'    => 'publish',
		'has_password'   => false,
		// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Explicitly bounded batch selector; no unbounded inventory query.
		'posts_per_page' => 200,
		'orderby'        => 'modified',
		'order'          => 'DESC',
	)
);
$job_woo = new Argus_Panoptes_WooCommerce_Support();
?>
<section class="argus-seo-card argus-ai-jobs" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( Argus_Panoptes_AI_Jobs::ACTION ) ); ?>" data-active="<?php echo esc_attr( (string) get_option( Argus_Panoptes_AI_Jobs::ACTIVE, '' ) ); ?>">
	<h2><?php esc_html_e( 'Background AI review', 'argus-seo' ); ?></h2>
	<p><?php esc_html_e( 'Review selected saved public pages, one per background step. This separate AI report does not change content, metadata or technical scan scores. Validated unchanged results reuse the cache. WordPress cron depends on site traffic; you may also process the next page manually.', 'argus-seo' ); ?></p>
	<details><summary><?php esc_html_e( 'Select pages (up to 200 most recently modified entries)', 'argus-seo' ); ?></summary>
		<div class="argus-ai-job-pages">
			<?php foreach ( $job_pages as $job_page ) : ?>
				<?php
				if ( ! current_user_can( 'edit_post', $job_page->ID ) || $job_woo->is_core_store_page( $job_page->ID, $job_page->post_type ) ) {
					continue; }
				?>
				<label><input type="checkbox" class="argus-ai-job-page" value="<?php echo esc_attr( (string) $job_page->ID ); ?>" /> <?php echo esc_html( $job_page->post_title . ' (' . $job_page->post_type . ')' ); ?></label><br />
			<?php endforeach; ?>
		</div>
	</details>
	<p><label><?php esc_html_e( 'Total outbound attempt limit for this batch', 'argus-seo' ); ?> <input type="number" class="argus-ai-job-budget small-text" value="5" min="1" max="100" /></label></p>
	<p><?php esc_html_e( 'The saved AI item limit may lower this ceiling. Failures, interruptions and retries consume it; resume never resets it. This is a request limit, not a monetary or account-wide spending cap.', 'argus-seo' ); ?></p>
	<p><label><input type="checkbox" class="argus-ai-job-retry" /> <?php esc_html_e( 'Allow one retry per page for HTTP 429, server errors or transport failures, after at least 60 seconds. Retries consume the same total limit and may incur another provider charge.', 'argus-seo' ); ?></label></p>
	<button type="button" class="button" data-job-step="preview"><?php esc_html_e( 'Preview background batch', 'argus-seo' ); ?></button>
	<p class="argus-ai-job-preview" role="status" aria-live="polite"></p>
	<p><label><input type="checkbox" class="argus-ai-job-consent" /> <?php esc_html_e( 'I authorize this batch to send eligible public snippets, metadata, URLs and product type/category names to my saved provider/model, including the selected retries. Consent expires after 24 hours. Resume requires fresh consent; changed source pages are skipped and revoked visibility stops the batch.', 'argus-seo' ); ?></label></p>
	<p>
		<button type="button" class="button button-primary" data-job-step="create" disabled><?php esc_html_e( 'Start background review', 'argus-seo' ); ?></button>
		<button type="button" class="button" data-job-step="pause" disabled><?php esc_html_e( 'Pause batch', 'argus-seo' ); ?></button>
		<button type="button" class="button" data-job-step="resume" disabled><?php esc_html_e( 'Resume batch', 'argus-seo' ); ?></button>
		<button type="button" class="button" data-job-step="cancel" disabled><?php esc_html_e( 'Cancel batch', 'argus-seo' ); ?></button>
		<button type="button" class="button" data-job-step="tick" disabled><?php esc_html_e( 'Process next page now', 'argus-seo' ); ?></button>
	</p>
	<p><?php esc_html_e( 'Pause/cancel prevents new requests and rejects an in-flight result; an HTTP request already sent cannot be recalled or refunded.', 'argus-seo' ); ?></p>
	<p><label><?php esc_html_e( 'Recent batch reports', 'argus-seo' ); ?> <select class="argus-ai-job-report"><option value=""><?php esc_html_e( 'Choose a report', 'argus-seo' ); ?></option>
	<?php
	foreach ( Argus_Panoptes_AI_Jobs::recent_ids() as $job_id ) :
		?>
		<option value="<?php echo esc_attr( $job_id ); ?>"><?php echo esc_html( substr( $job_id, 0, 8 ) ); ?></option><?php endforeach; ?></select></label></p>
	<p class="argus-ai-job-status" role="status" aria-live="polite"></p>
	<div class="argus-ai-job-results"></div>
	<template>
		<span data-copy="consent"><?php esc_html_e( 'Confirm consent for this batch before starting or resuming.', 'argus-seo' ); ?></span>
		<span data-copy="error"><?php esc_html_e( 'The batch request failed. Refresh its status before trying again.', 'argus-seo' ); ?></span>
		<span data-copy="pages"><?php esc_html_e( 'Pages', 'argus-seo' ); ?></span>
		<span data-copy="attempts"><?php esc_html_e( 'Attempts', 'argus-seo' ); ?></span>
		<span data-copy="retries"><?php esc_html_e( 'Extra attempts per page', 'argus-seo' ); ?></span>
		<span data-copy="editor"><?php esc_html_e( 'Review in page editor', 'argus-seo' ); ?></span>
		<span data-copy="progress"><?php esc_html_e( 'Progress', 'argus-seo' ); ?></span>
	</template>
</section>
