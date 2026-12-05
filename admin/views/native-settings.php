<?php
/** Native SEO ownership settings inside the existing nonce-protected form.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$native_mode           = Argus_Panoptes_SEO_Mode::is_native();
$native_sitemap_server = wp_sitemaps_get_server();
$native_sitemap_url    = $native_sitemap_server && $native_sitemap_server->sitemaps_enabled() ? get_sitemap_url( 'index' ) : false;
?>
<section id="argus-native" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'SEO Ownership', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Argus manages SEO output when it is the only SEO owner. With a detected SEO plugin, it becomes an assistant and leaves output to that plugin. No metadata is copied or removed when the mode changes.', 'argus-seo' ); ?></p>
	</div>
	<p role="status"><strong><?php esc_html_e( 'Current mode:', 'argus-seo' ); ?></strong> <?php echo esc_html( $native_mode ? __( 'Standalone SEO', 'argus-seo' ) : __( 'Assistant: native output disabled', 'argus-seo' ) ); ?></p>
	<input type="hidden" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_settings_present]" value="1" />
	<p><label for="argus-native-output-mode"><strong><?php esc_html_e( 'Output ownership', 'argus-seo' ); ?></strong></label><br />
	<select id="argus-native-output-mode" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_output_mode]" aria-describedby="argus-native-owner-help">
		<option value="auto" <?php selected( $options['native_output_mode'] ?? 'auto', 'auto' ); ?>><?php esc_html_e( 'Automatic: standalone unless another SEO owner is detected', 'argus-seo' ); ?></option>
		<option value="assistant" <?php selected( $options['native_output_mode'] ?? 'auto', 'assistant' ); ?>><?php esc_html_e( 'Assistant only: never output native SEO', 'argus-seo' ); ?></option>
	</select></p>
	<p id="argus-native-owner-help" class="description"><?php esc_html_e( 'Detection is not universal. If your theme, custom code or an unlisted plugin already outputs SEO tags, select Assistant only. Argus never forcibly takes ownership from a detected provider. Unsupported or multiple providers also block metadata writes.', 'argus-seo' ); ?></p>
	<p><?php esc_html_e( 'Native titles and descriptions are edited on each supported content or taxonomy screen. Canonical and robots directives use WordPress hooks. XML sitemaps reuse WordPress core, respect site privacy and exclude native noindex items. These settings stay dormant in assistant mode.', 'argus-seo' ); ?></p>
	<?php if ( $native_sitemap_url ) : ?>
	<p><a href="<?php echo esc_url( $native_sitemap_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Inspect the WordPress XML sitemap', 'argus-seo' ); ?></a></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'The WordPress core sitemap is unavailable or disabled. An active SEO provider may manage its own sitemap.', 'argus-seo' ); ?></p>
	<?php endif; ?>
	<fieldset>
		<legend><strong><?php esc_html_e( 'Native structured and social metadata', 'argus-seo' ); ?></strong></legend>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_schema_enabled]" value="1" <?php checked( ! empty( $options['native_schema_enabled'] ) ); ?> /> <?php esc_html_e( 'Output factual JSON-LD schema in standalone mode', 'argus-seo' ); ?></label></p>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_social_enabled]" value="1" <?php checked( ! empty( $options['native_social_enabled'] ) ); ?> /> <?php esc_html_e( 'Output Open Graph and Twitter/X cards in standalone mode', 'argus-seo' ); ?></label></p>
		<p class="description"><?php esc_html_e( 'Disable an individual output type if your theme already provides it. WooCommerce keeps ownership of its Product schema. Argus does not invent ratings, prices or offers.', 'argus-seo' ); ?></p>
		<p><label for="argus-native-social-image"><strong><?php esc_html_e( 'Fallback social image', 'argus-seo' ); ?></strong></label><br />
		<input id="argus-native-social-image" type="number" min="0" step="1" readonly name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_social_image_id]" value="<?php echo esc_attr( (int) ( $options['native_social_image_id'] ?? 0 ) ); ?>" aria-describedby="argus-native-image-help" /></p>
		<p><button type="button" class="button" id="argus-native-image-choose"><?php esc_html_e( 'Choose image', 'argus-seo' ); ?></button> <button type="button" class="button" id="argus-native-image-clear"><?php esc_html_e( 'Clear fallback', 'argus-seo' ); ?></button> <span id="argus-native-image-status" role="status" aria-live="polite"></span></p>
		<p class="description" id="argus-native-image-help"><?php esc_html_e( 'Used for link previews when a page has no featured image. Recommended: 1200×630 JPEG or PNG, under 5 MB. A public featured image takes priority; protected attachments are never exposed.', 'argus-seo' ); ?></p>
		<p class="description"><?php esc_html_e( 'Check link previews while logged out too. Saving native SEO changes requests a purge from supported page caches. If visitors still see an old preview, also clear your hosting/reverse-proxy cache and CDN cache. Image rewriting to another origin or WebP/AVIF can make an image ineligible for social output.', 'argus-seo' ); ?></p>
		<?php
		$argus_image_id   = (int) ( $options['native_social_image_id'] ?? 0 );
		$argus_image_meta = $argus_image_id ? wp_get_attachment_metadata( $argus_image_id ) : false;
		$argus_image_text = '';
		$argus_image_warn = array();
		if ( $argus_image_id && is_array( $argus_image_meta ) && ! empty( $argus_image_meta['width'] ) ) {
			$argus_image_file  = get_attached_file( $argus_image_id );
			$argus_image_bytes = $argus_image_file && file_exists( $argus_image_file ) ? (int) filesize( $argus_image_file ) : 0;
			/* translators: 1: width, 2: height, 3: file size. */
			$argus_image_text = sprintf( __( 'Current image: %1$d×%2$d, %3$s.', 'argus-seo' ), (int) $argus_image_meta['width'], (int) $argus_image_meta['height'], size_format( $argus_image_bytes ) );
			$argus_image_warn = Argus_Panoptes_Site_Settings::social_image_warnings( (int) $argus_image_meta['width'], (int) $argus_image_meta['height'], $argus_image_bytes, (string) get_post_mime_type( $argus_image_id ) );
		}
		?>
		<div id="argus-native-image-check" aria-live="polite">
			<?php if ( ! $argus_image_id ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'No default social image is set. Pages without a featured image are shared without a preview.', 'argus-seo' ); ?></p></div>
			<?php else : ?>
				<div class="notice notice-<?php echo esc_attr( $argus_image_warn ? 'warning' : 'success' ); ?> inline"><p><?php echo esc_html( trim( $argus_image_text . ' ' . implode( ' ', $argus_image_warn ) ) ); ?></p></div>
			<?php endif; ?>
		</div>
	</fieldset>
	<fieldset>
		<legend><strong><?php esc_html_e( 'Latest-posts homepage', 'argus-seo' ); ?></strong></legend>
		<p class="description"><?php esc_html_e( 'These fields apply only when the homepage displays latest posts. For a static homepage, edit that page. Empty values retain WordPress defaults; this is not a Google ranking score.', 'argus-seo' ); ?></p>
		<p><label for="argus-native-home-title"><?php esc_html_e( 'Homepage SEO title', 'argus-seo' ); ?></label><br /><input class="large-text" type="text" id="argus-native-home-title" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_home_title]" value="<?php echo esc_attr( $options['native_home_title'] ?? '' ); ?>" maxlength="300" /></p>
		<p><label for="argus-native-home-description"><?php esc_html_e( 'Homepage description', 'argus-seo' ); ?></label><br /><textarea class="large-text" rows="3" id="argus-native-home-description" name="<?php echo esc_attr( $settings_data['option_key'] ); ?>[native_home_description]" maxlength="500"><?php echo esc_textarea( $options['native_home_description'] ?? '' ); ?></textarea></p>
	</fieldset>
	<p class="description"><?php esc_html_e( 'Local SEO and audits work without an API key. Optional model analysis uses your own selected provider/key and explicit consent; provider charges may apply. Model reasoning is not live web research.', 'argus-seo' ); ?></p>
</section>
