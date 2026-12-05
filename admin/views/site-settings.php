<?php
/**
 * Site-level settings sections inside the nonce-protected settings form.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$argus_key        = $settings_data['option_key'];
$argus_targets    = Argus_Panoptes_Site_Settings::get_title_template_targets();
$argus_templates  = is_array( $options['title_templates'] ?? null ) ? $options['title_templates'] : array();
$argus_analytics  = Argus_Panoptes_Site_Tags::detect_other_analytics();
$argus_robots_url = home_url( '/robots.txt' );
?>
<input type="hidden" name="<?php echo esc_attr( $argus_key ); ?>[site_settings_present]" value="1" />

<section id="argus-titles" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'Titles', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Patterns build the browser and search title for entries without their own SEO title. A title saved on an entry always wins. Leave a pattern empty to keep the WordPress default. Applies in standalone mode only.', 'argus-seo' ); ?></p>
	</div>
	<p><label for="argus-title-separator"><strong><?php esc_html_e( 'Separator', 'argus-seo' ); ?></strong></label><br />
	<select id="argus-title-separator" name="<?php echo esc_attr( $argus_key ); ?>[title_separator]">
		<?php foreach ( Argus_Panoptes_Site_Settings::get_separator_choices() as $argus_sep_key => $argus_sep ) : ?>
			<option value="<?php echo esc_attr( $argus_sep_key ); ?>" <?php selected( (string) ( $options['title_separator'] ?? '-' ), $argus_sep_key ); ?>><?php echo esc_html( $argus_sep ); ?></option>
		<?php endforeach; ?>
	</select></p>
	<p class="description"><?php esc_html_e( 'Variables: {title} entry or archive name, {site} site title, {tagline} tagline, {sep} separator, {page} "Page 2" on paginated views. Example: {title} {sep} {site}', 'argus-seo' ); ?></p>
	<table class="form-table" role="presentation">
		<?php foreach ( $argus_targets as $argus_target => $argus_label ) : ?>
			<tr>
				<th scope="row"><label for="argus-title-template-<?php echo esc_attr( $argus_target ); ?>"><?php echo esc_html( $argus_label ); ?></label></th>
				<td><input type="text" class="regular-text" id="argus-title-template-<?php echo esc_attr( $argus_target ); ?>" name="<?php echo esc_attr( $argus_key ); ?>[title_templates][<?php echo esc_attr( $argus_target ); ?>]" value="<?php echo esc_attr( $argus_templates[ $argus_target ] ?? '' ); ?>" maxlength="200" placeholder="{title} {sep} {site}" /></td>
			</tr>
		<?php endforeach; ?>
	</table>
</section>

<section id="argus-archives" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'Archives', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Control which archive pages search engines may index. Noindexed archives also leave the WordPress XML sitemap and get no canonical tag. Links on them are still followed.', 'argus-seo' ); ?></p>
	</div>
	<?php if ( ! Argus_Panoptes_SEO_Mode::is_native() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Argus is in assistant mode because another SEO owner is active or output is set to Assistant only. These archive rules and templates are saved but have no effect until Argus is the only SEO owner.', 'argus-seo' ); ?></p></div>
	<?php endif; ?>
	<p><label for="argus-author-archives"><strong><?php esc_html_e( 'Author archives', 'argus-seo' ); ?></strong></label><br />
	<select id="argus-author-archives" name="<?php echo esc_attr( $argus_key ); ?>[author_archives]">
		<?php foreach ( Argus_Panoptes_Archive_Indexation::get_author_choices() as $argus_mode => $argus_mode_label ) : ?>
			<option value="<?php echo esc_attr( $argus_mode ); ?>" <?php selected( (string) ( $options['author_archives'] ?? 'auto' ), $argus_mode ); ?>><?php echo esc_html( $argus_mode_label ); ?></option>
		<?php endforeach; ?>
	</select></p>
	<p class="description">
		<?php
		echo esc_html(
			Argus_Panoptes_Archive_Indexation::author_archives_noindexed()
				? __( 'Current result: author archives are noindexed and the users sitemap is removed.', 'argus-seo' )
				: __( 'Current result: author archives can be indexed and stay in the sitemap.', 'argus-seo' )
		);
		?>
		<?php esc_html_e( 'Automatic counts only users with published posts, because author archives list posts only (pages and portfolio items do not count). It re-checks when content is published. Tip: set a public display name in each user profile so the archive title does not show the login name.', 'argus-seo' ); ?>
	</p>
	<?php $argus_taxonomies = Argus_Panoptes_Site_Settings::get_indexation_taxonomies(); ?>
	<?php if ( $argus_taxonomies ) : ?>
		<fieldset>
			<legend><strong><?php esc_html_e( 'Noindex these term archives', 'argus-seo' ); ?></strong></legend>
			<?php foreach ( $argus_taxonomies as $argus_tax => $argus_tax_label ) : ?>
				<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[taxonomy_indexation][<?php echo esc_attr( $argus_tax ); ?>]" value="noindex" <?php checked( Argus_Panoptes_Archive_Indexation::taxonomy_noindexed( $argus_tax ) ); ?> /> <?php echo esc_html( $argus_tax_label ); ?> <code><?php echo esc_html( $argus_tax ); ?></code></label></p>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Leave unchecked to keep them indexable. Indexable terms can get their own SEO title and description on the term edit screen, or use the templates below.', 'argus-seo' ); ?></p>
		</fieldset>
	<?php endif; ?>
	<table class="form-table" role="presentation">
		<?php foreach ( Argus_Panoptes_Site_Settings::get_description_template_targets() as $argus_target => $argus_label ) : ?>
			<?php $argus_desc_templates = is_array( $options['description_templates'] ?? null ) ? $options['description_templates'] : array(); ?>
			<tr>
				<th scope="row"><label for="argus-desc-template-<?php echo esc_attr( $argus_target ); ?>">
				<?php
				/* translators: %s: archive type. */
				echo esc_html( sprintf( __( 'Description: %s', 'argus-seo' ), $argus_label ) );
				?>
				</label></th>
				<td><input type="text" class="large-text" id="argus-desc-template-<?php echo esc_attr( $argus_target ); ?>" name="<?php echo esc_attr( $argus_key ); ?>[description_templates][<?php echo esc_attr( $argus_target ); ?>]" value="<?php echo esc_attr( $argus_desc_templates[ $argus_target ] ?? '' ); ?>" maxlength="300" placeholder="{description}" /></td>
			</tr>
		<?php endforeach; ?>
	</table>
	<p class="description"><?php esc_html_e( 'Used only when the archive has no SEO description of its own. A template that contains {description} is skipped for archives without a description. Variables: {title}, {description} (term or post type description), {site}, {tagline}, {sep}. Example: {title} projects by {site}. {description}', 'argus-seo' ); ?></p>
</section>

<section id="argus-identity" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'Organization & Breadcrumbs', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Optional structured data, output only in standalone mode with JSON-LD schema enabled. Argus outputs only the values you enter here; nothing is inferred.', 'argus-seo' ); ?></p>
	</div>
	<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[org_enabled]" value="1" <?php checked( ! empty( $options['org_enabled'] ) ); ?> /> <?php esc_html_e( 'Output an Organization node (publisher of the website)', 'argus-seo' ); ?></label></p>
	<p><label for="argus-org-name"><strong><?php esc_html_e( 'Organization name', 'argus-seo' ); ?></strong></label><br />
	<input type="text" class="regular-text" id="argus-org-name" name="<?php echo esc_attr( $argus_key ); ?>[org_name]" value="<?php echo esc_attr( (string) ( $options['org_name'] ?? '' ) ); ?>" maxlength="200" /></p>
	<p class="description"><?php esc_html_e( 'Required: without a name, no Organization node is output.', 'argus-seo' ); ?></p>
	<p><label for="argus-org-logo"><strong><?php esc_html_e( 'Logo', 'argus-seo' ); ?></strong></label><br />
	<input id="argus-org-logo" type="number" min="0" step="1" readonly name="<?php echo esc_attr( $argus_key ); ?>[org_logo_id]" value="<?php echo esc_attr( (string) (int) ( $options['org_logo_id'] ?? 0 ) ); ?>" /></p>
	<p><button type="button" class="button argus-media-choose" data-target="argus-org-logo" data-status="argus-org-logo-status"><?php esc_html_e( 'Choose logo', 'argus-seo' ); ?></button> <button type="button" class="button argus-media-clear" data-target="argus-org-logo" data-status="argus-org-logo-status"><?php esc_html_e( 'Clear logo', 'argus-seo' ); ?></button> <span id="argus-org-logo-status" role="status" aria-live="polite"></span></p>
	<p><label for="argus-org-same-as"><strong><?php esc_html_e( 'Profile URLs (sameAs)', 'argus-seo' ); ?></strong></label><br />
	<textarea class="large-text code" rows="4" id="argus-org-same-as" name="<?php echo esc_attr( $argus_key ); ?>[org_same_as]" aria-describedby="argus-org-same-as-help"><?php echo esc_textarea( implode( "\n", (array) ( $options['org_same_as'] ?? array() ) ) ); ?></textarea></p>
	<p class="description" id="argus-org-same-as-help">
		<?php
		/* translators: %d: maximum number of URLs. */
		echo esc_html( sprintf( __( 'One full URL per line, for example your Facebook, LinkedIn or Instagram page. Up to %d URLs.', 'argus-seo' ), Argus_Panoptes_Site_Settings::SAME_AS_LIMIT ) );
		?>
	</p>
	<hr />
	<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[breadcrumbs_enabled]" value="1" <?php checked( ! empty( $options['breadcrumbs_enabled'] ) ); ?> /> <?php esc_html_e( 'Output BreadcrumbList schema', 'argus-seo' ); ?></label></p>
	<p class="description"><?php esc_html_e( 'Enable this only when visitors see matching breadcrumbs. If your theme has none, add the [argus_breadcrumbs] shortcode or call argus_seo_breadcrumbs() in your template: both print the same trail as the schema (Home, parent pages or category, current item). Nothing is output on the homepage.', 'argus-seo' ); ?></p>
</section>

<section id="argus-search-engines" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'Search Engines', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Verification tags, robots.txt and the 404 log. These work in every ownership mode because they only output values you enter.', 'argus-seo' ); ?></p>
	</div>
	<p><label for="argus-verify-google"><strong><?php esc_html_e( 'Google Search Console verification code', 'argus-seo' ); ?></strong></label><br />
	<input type="text" class="regular-text code" id="argus-verify-google" name="<?php echo esc_attr( $argus_key ); ?>[verify_google]" value="<?php echo esc_attr( (string) ( $options['verify_google'] ?? '' ) ); ?>" maxlength="300" /></p>
	<p><label for="argus-verify-bing"><strong><?php esc_html_e( 'Bing Webmaster Tools verification code', 'argus-seo' ); ?></strong></label><br />
	<input type="text" class="regular-text code" id="argus-verify-bing" name="<?php echo esc_attr( $argus_key ); ?>[verify_bing]" value="<?php echo esc_attr( (string) ( $options['verify_bing'] ?? '' ) ); ?>" maxlength="300" /></p>
	<p class="description"><?php esc_html_e( 'Paste the content value or the whole meta tag. The tag is printed once, on the homepage only. Empty means no output.', 'argus-seo' ); ?></p>
	<hr />
	<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[robots_enabled]" value="1" <?php checked( ! empty( $options['robots_enabled'] ) ); ?> /> <?php esc_html_e( 'Manage the virtual robots.txt', 'argus-seo' ); ?></label></p>
	<p><label for="argus-robots-rules"><strong><?php esc_html_e( 'robots.txt rules', 'argus-seo' ); ?></strong></label><br />
	<textarea class="large-text code" rows="7" id="argus-robots-rules" name="<?php echo esc_attr( $argus_key ); ?>[robots_rules]" placeholder="User-agent: *&#10;Disallow: /wp-admin/&#10;Allow: /wp-admin/admin-ajax.php"><?php echo esc_textarea( (string) ( $options['robots_rules'] ?? '' ) ); ?></textarea></p>
	<p class="description">
		<?php esc_html_e( 'Empty keeps the WordPress default rules. The WordPress XML sitemap line is added automatically. When "Discourage search engines" is on (Settings > Reading), WordPress asks search engines not to index the site with a noindex tag, and Argus leaves robots.txt at the WordPress default. Coming-soon or maintenance plugins (for example SeedProd) may intercept /robots.txt and the sitemap until the site is live.', 'argus-seo' ); ?>
		<a href="<?php echo esc_url( $argus_robots_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View robots.txt', 'argus-seo' ); ?></a>
	</p>
	<?php if ( Argus_Panoptes_Site_Tags::has_physical_robots_file() ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'A physical robots.txt file exists in the WordPress root. Web servers serve that file directly, so these rules have no effect until it is removed.', 'argus-seo' ); ?></p></div>
	<?php endif; ?>
	<?php if ( ! get_option( 'blog_public' ) ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Search engines are currently discouraged in Settings > Reading. WordPress adds noindex to every page and Argus does not change robots.txt until the site is public.', 'argus-seo' ); ?></p></div>
	<?php endif; ?>
	<hr />
	<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[not_found_log_enabled]" value="1" <?php checked( ! empty( $options['not_found_log_enabled'] ) ); ?> /> <?php esc_html_e( 'Keep a 404 log (paths and hit counts only)', 'argus-seo' ); ?></label>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=argus-seo-redirects' ) ); ?>"><?php esc_html_e( 'Open Redirects & 404 log', 'argus-seo' ); ?></a></p>
</section>

<section id="argus-google-tag" tabindex="-1" class="argus-seo-form-section argus-seo-form-panel">
	<div class="argus-seo-section-heading">
		<h2><?php esc_html_e( 'Google Tag', 'argus-seo' ); ?></h2>
		<p><?php esc_html_e( 'Load Google Tag Manager or Google Analytics 4 without another plugin. Nothing is output until an ID is saved. No reports or Google API access are included.', 'argus-seo' ); ?></p>
	</div>
	<p><label for="argus-gtm-id"><strong><?php esc_html_e( 'GTM container ID', 'argus-seo' ); ?></strong></label><br />
	<input type="text" class="regular-text code" id="argus-gtm-id" name="<?php echo esc_attr( $argus_key ); ?>[gtm_id]" value="<?php echo esc_attr( (string) ( $options['gtm_id'] ?? '' ) ); ?>" placeholder="GTM-XXXXXXX" maxlength="20" /></p>
	<p><label for="argus-ga4-id"><strong><?php esc_html_e( 'GA4 Measurement ID', 'argus-seo' ); ?></strong></label><br />
	<input type="text" class="regular-text code" id="argus-ga4-id" name="<?php echo esc_attr( $argus_key ); ?>[ga4_id]" value="<?php echo esc_attr( (string) ( $options['ga4_id'] ?? '' ) ); ?>" placeholder="G-XXXXXXXXXX" maxlength="20" /></p>
	<?php
	$argus_consent  = Argus_Panoptes_Site_Tags::get_consent_state();
	$argus_detected = get_transient( Argus_Panoptes_Site_Tags::DETECTED_TAGS );
	$argus_detected = is_array( $argus_detected ) ? $argus_detected : array();
	$argus_saved    = array_filter( array( (string) ( $options['gtm_id'] ?? '' ), (string) ( $options['ga4_id'] ?? '' ) ) );
	$argus_overlap  = array_values( array_intersect( $argus_saved, $argus_detected ) );
	?>
	<p><label for="argus-gtag-mode"><strong><?php esc_html_e( 'Output', 'argus-seo' ); ?></strong></label><br />
	<select id="argus-gtag-mode" name="<?php echo esc_attr( $argus_key ); ?>[gtag_mode]">
		<option value="output" <?php selected( (string) ( $options['gtag_mode'] ?? 'output' ), 'output' ); ?>><?php esc_html_e( 'Load the tag on the site', 'argus-seo' ); ?></option>
		<option value="store" <?php selected( (string) ( $options['gtag_mode'] ?? 'output' ), 'store' ); ?>><?php esc_html_e( 'Store the IDs only (another plugin loads the tag)', 'argus-seo' ); ?></option>
	</select></p>
	<?php if ( ! empty( $options['gtm_id'] ) && ! empty( $options['ga4_id'] ) ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Both IDs are set. Argus outputs only the GTM container to avoid counting visits twice. Configure GA4 inside your GTM container.', 'argus-seo' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $argus_overlap ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s: Google tag IDs. */
			echo esc_html( sprintf( __( 'Another plugin already loads %s on the homepage, so Argus does not load it again. To manage the IDs here only, choose "Store the IDs only".', 'argus-seo' ), implode( ', ', $argus_overlap ) ) );
			?>
		</p></div>
	<?php elseif ( $argus_detected ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: Google tag IDs. */
			echo esc_html( sprintf( __( 'Also found on the homepage, loaded by another plugin or the theme: %s.', 'argus-seo' ), implode( ', ', $argus_detected ) ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( $argus_analytics ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s: plugin names. */
			echo esc_html( sprintf( __( 'Another analytics plugin is active: %s. Use only one Google tag source to avoid double counting.', 'argus-seo' ), implode( ', ', $argus_analytics ) ) );
			?>
		</p></div>
	<?php endif; ?>
	<fieldset>
		<legend><strong><?php esc_html_e( 'Consent', 'argus-seo' ); ?></strong></legend>
		<?php if ( 'plugin' === $argus_consent['state'] ) : ?>
			<div class="notice notice-success inline"><p>
				<?php
				/* translators: %s: consent plugin name. */
				echo esc_html( sprintf( __( '%s is active. The tag is blocked until the visitor accepts analytics cookies, and nothing loads from Google before that. The no-JavaScript fallback is not printed.', 'argus-seo' ), $argus_consent['plugin'] ) );
				?>
			</p></div>
		<?php else : ?>
			<?php if ( 'missing' === $argus_consent['state'] && $argus_saved && 'store' !== ( $options['gtag_mode'] ?? 'output' ) ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'No supported consent plugin is active, so Argus does not load the tag. Install a consent plugin such as FAZ Cookie Manager, or confirm below that your site handles consent another way.', 'argus-seo' ); ?></p></div>
			<?php endif; ?>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[gtag_consent_confirmed]" value="1" <?php checked( ! empty( $options['gtag_consent_confirmed'] ) ); ?> /> <?php esc_html_e( 'My site asks for consent another way (load the tag without a supported consent plugin)', 'argus-seo' ); ?></label></p>
		<?php endif; ?>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[gtag_consent_mode]" value="1" <?php checked( ! empty( $options['gtag_consent_mode'] ) ); ?> /> <?php esc_html_e( 'Send Google Consent Mode v2 defaults (everything denied) before the tag', 'argus-seo' ); ?></label></p>
		<p class="description"><?php esc_html_e( 'Under GDPR and Greek law (Law 4624/2019, HDPA guidance) analytics cookies need prior consent. FAZ Cookie Manager sets its own Consent Mode defaults, so Argus skips this when FAZ is active. Other consent tools can use the argus_seo_google_tag_allowed and argus_seo_google_tag_script_attributes filters.', 'argus-seo' ); ?></p>
	</fieldset>
	<p><label><input type="checkbox" name="<?php echo esc_attr( $argus_key ); ?>[gtag_exclude_admins]" value="1" <?php checked( ! empty( $options['gtag_exclude_admins'] ) ); ?> /> <?php esc_html_e( 'Do not load for logged-in administrators', 'argus-seo' ); ?></label></p>
	<p class="description"><?php esc_html_e( 'The tag never loads in wp-admin, previews, feeds, embeds or REST requests.', 'argus-seo' ); ?></p>
</section>
