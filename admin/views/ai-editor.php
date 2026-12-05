<?php
/**
 * Saved-page AI actions; no automatic request or metadata write.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="argus-ai-editor" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( Argus_Panoptes_AI_Editor::ACTION ) ); ?>" data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
	<p><?php esc_html_e( 'AI reviews the saved public page only. Save your changes first. Preview the evidence before consenting to one request with your saved provider and model. No content is changed automatically.', 'argus-seo' ); ?></p>
	<p>
		<button type="button" class="button" data-ai-task="review"><?php esc_html_e( 'Review page', 'argus-seo' ); ?></button>
		<button type="button" class="button" data-ai-task="metadata"><?php esc_html_e( 'Suggest SEO title / description', 'argus-seo' ); ?></button>
	</p>
	<p class="argus-ai-status" role="status" aria-live="polite"></p>
	<div class="argus-ai-preview" hidden>
		<p class="argus-ai-provider"></p>
		<details open><summary><?php esc_html_e( 'Evidence to be sent', 'argus-seo' ); ?></summary><pre class="argus-ai-evidence"></pre></details>
		<p><label><input type="checkbox" class="argus-ai-consent" /> <?php esc_html_e( 'I authorize this AI request with my saved provider/model and personal key. Cached results may be reused; otherwise at most one outbound attempt is made. Provider charges may apply.', 'argus-seo' ); ?></label></p>
		<button type="button" class="button button-primary argus-ai-run"><?php esc_html_e( 'Run AI', 'argus-seo' ); ?></button>
	</div>
	<div class="argus-ai-result"></div>
	<template class="argus-ai-copy">
		<span data-copy="dirty"><?php esc_html_e( 'Save your changes and reload the editor before using AI or applying a review.', 'argus-seo' ); ?></span>
		<span data-copy="busy"><?php esc_html_e( 'Working…', 'argus-seo' ); ?></span>
		<span data-copy="error"><?php esc_html_e( 'The request failed. Request a fresh preview before retrying.', 'argus-seo' ); ?></span>
		<span data-copy="consent"><?php esc_html_e( 'Confirm consent before running AI.', 'argus-seo' ); ?></span>
		<span data-copy="ready"><?php esc_html_e( 'Review the evidence, then confirm consent to run AI.', 'argus-seo' ); ?></span>
		<span data-copy="before"><?php esc_html_e( 'Current saved value', 'argus-seo' ); ?></span>
		<span data-copy="after"><?php esc_html_e( 'Proposed value', 'argus-seo' ); ?></span>
		<span data-copy="title"><?php esc_html_e( 'SEO title', 'argus-seo' ); ?></span>
		<span data-copy="description"><?php esc_html_e( 'Meta description', 'argus-seo' ); ?></span>
		<span data-copy="apply"><?php esc_html_e( 'Apply this field', 'argus-seo' ); ?></span>
		<span data-copy="saved"><?php esc_html_e( 'Field saved. Reload the editor before further editing.', 'argus-seo' ); ?></span>
		<span data-copy="usage"><?php esc_html_e( 'Outbound attempts', 'argus-seo' ); ?></span>
		<span data-copy="cached"><?php esc_html_e( 'Validated cached result', 'argus-seo' ); ?></span>
		<span data-copy="reload"><?php esc_html_e( 'Reload editor', 'argus-seo' ); ?></span>
		<span data-copy="aioseo"><?php esc_html_e( 'AIOSEO editor application is unavailable here. Review these proposals and use the separate Suggestions workflow.', 'argus-seo' ); ?></span>
	</template>
</div>
