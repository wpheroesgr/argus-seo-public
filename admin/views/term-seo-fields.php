<?php
/**
 * Product taxonomy term SEO fields view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! empty( $is_edit_screen ) ) :
	?>
	<tr class="form-field argus-seo-term-row">
		<th scope="row">
			<label for="argus-panoptes-term-seo-title"><?php esc_html_e( 'Argus SEO', 'argus-seo' ); ?></label>
		</th>
		<td>
			<div class="argus-seo-term-panel">
				<?php wp_nonce_field( $nonce_action, 'argus_panoptes_term_panel_nonce' ); ?>
				<input type="hidden" name="argus_panoptes_term_seo_title_original" value="<?php echo esc_attr( isset( $meta_context['title'] ) ? $meta_context['title'] : '' ); ?>" />
				<input type="hidden" name="argus_panoptes_term_seo_description_original" value="<?php echo esc_attr( isset( $meta_context['description'] ) ? $meta_context['description'] : '' ); ?>" />

				<div class="argus-seo-term-panel-header">
					<p class="argus-seo-term-panel-eyebrow"><?php esc_html_e( 'Panoptes Archive SEO', 'argus-seo' ); ?></p>
					<h3 class="argus-seo-term-panel-title">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: taxonomy singular label. */
								__( '%s SEO Panel', 'argus-seo' ),
								isset( $taxonomy_context['singular_label'] ) ? $taxonomy_context['singular_label'] : __( 'Archive', 'argus-seo' )
							)
						);
						?>
					</h3>
				</div>

				<p class="argus-seo-term-copy">
					<strong><?php esc_html_e( 'Panoptes says:', 'argus-seo' ); ?></strong>
					<?php esc_html_e( 'Use this panel to improve the SEO title and meta description for this archive term.', 'argus-seo' ); ?>
				</p>

				<p class="argus-seo-term-copy">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: taxonomy singular label, 2: current metadata storage label. */
							__( '%1$s SEO target: %2$s', 'argus-seo' ),
							isset( $taxonomy_context['singular_label'] ) ? $taxonomy_context['singular_label'] : __( 'Archive', 'argus-seo' ),
							isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'Argus SEO Native Archive Meta', 'argus-seo' )
						)
					);
					?>
				</p>

				<?php if ( ! empty( $has_external_seo ) ) : ?>
					<p class="argus-seo-term-note">
						<?php if ( empty( $meta_context['is_native'] ) ) : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: active SEO target label. */
									__( 'Google will use the frontend SEO output rendered by %s. Panoptes reads and writes the archive metadata inside that active target.', 'argus-seo' ),
									isset( $meta_context['integration_label'] ) ? (string) $meta_context['integration_label'] : $active_integration_label
								)
							);
							?>
						<?php else : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: detected SEO plugin label, 2: taxonomy singular label. */
									__( 'A frontend SEO plugin is active (%1$s), but this archive currently falls back to Argus native %2$s metadata.', 'argus-seo' ),
									$active_integration_label,
									isset( $taxonomy_context['singular_label'] ) ? $taxonomy_context['singular_label'] : __( 'archive', 'argus-seo' )
								)
							);
							?>
						<?php endif; ?>
					</p>
				<?php endif; ?>

				<div class="argus-seo-term-grid">
					<div class="argus-seo-term-card">
						<label class="argus-seo-term-label" for="argus-panoptes-term-seo-title"><?php esc_html_e( 'SEO Title', 'argus-seo' ); ?></label>
						<input
							id="argus-panoptes-term-seo-title"
							name="argus_panoptes_term_seo_title"
							type="text"
							class="regular-text argus-seo-term-input"
							value="<?php echo esc_attr( isset( $meta_context['title'] ) ? $meta_context['title'] : '' ); ?>"
						/>
						<p class="argus-seo-term-meta">
							<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $title_review['tone'] ) ? $title_review['tone'] : 'untested' ); ?>">
								<?php echo esc_html( isset( $title_review['label'] ) ? $title_review['label'] : __( 'Untested', 'argus-seo' ) ); ?>
							</span>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: current title length. */
									__( 'Current length: %d characters', 'argus-seo' ),
									isset( $title_review['length'] ) ? (int) $title_review['length'] : 0
								)
							);
							?>
						</p>
						<div class="argus-seo-term-suggestion">
							<p class="argus-seo-term-suggestion-title"><?php esc_html_e( 'Argus suggestion', 'argus-seo' ); ?></p>
							<p class="argus-seo-term-suggestion-copy"><?php echo esc_html( isset( $recommendations['title']['text'] ) ? $recommendations['title']['text'] : '' ); ?></p>
							<?php if ( ! empty( $can_apply_title ) ) : ?>
								<button
									type="button"
									class="button button-secondary argus-seo-term-apply-button"
									data-target="argus-panoptes-term-seo-title"
									data-value="<?php echo esc_attr( isset( $recommendations['title']['text'] ) ? $recommendations['title']['text'] : '' ); ?>"
								>
									<?php esc_html_e( 'Use title suggestion', 'argus-seo' ); ?>
								</button>
							<?php else : ?>
								<p class="argus-seo-term-action-note"><?php echo esc_html( empty( $recommendations['title']['text'] ) ? __( 'No suggestion is available for this archive term.', 'argus-seo' ) : __( 'This title suggestion already matches the saved SEO title for this archive term.', 'argus-seo' ) ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="argus-seo-term-card">
						<label class="argus-seo-term-label" for="argus-panoptes-term-seo-description"><?php esc_html_e( 'Meta Description', 'argus-seo' ); ?></label>
						<textarea
							id="argus-panoptes-term-seo-description"
							name="argus_panoptes_term_seo_description"
							rows="4"
							class="large-text argus-seo-term-textarea"
						><?php echo esc_textarea( isset( $meta_context['description'] ) ? $meta_context['description'] : '' ); ?></textarea>
						<p class="argus-seo-term-meta">
							<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $description_review['tone'] ) ? $description_review['tone'] : 'untested' ); ?>">
								<?php echo esc_html( isset( $description_review['label'] ) ? $description_review['label'] : __( 'Untested', 'argus-seo' ) ); ?>
							</span>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: current description length. */
									__( 'Current length: %d characters', 'argus-seo' ),
									isset( $description_review['length'] ) ? (int) $description_review['length'] : 0
								)
							);
							?>
						</p>
						<div class="argus-seo-term-suggestion">
							<p class="argus-seo-term-suggestion-title"><?php esc_html_e( 'Argus suggestion', 'argus-seo' ); ?></p>
							<p class="argus-seo-term-suggestion-copy"><?php echo esc_html( isset( $recommendations['description']['text'] ) ? $recommendations['description']['text'] : '' ); ?></p>
							<?php if ( ! empty( $can_apply_description ) ) : ?>
								<button
									type="button"
									class="button button-secondary argus-seo-term-apply-button"
									data-target="argus-panoptes-term-seo-description"
									data-value="<?php echo esc_attr( isset( $recommendations['description']['text'] ) ? $recommendations['description']['text'] : '' ); ?>"
								>
									<?php esc_html_e( 'Use description suggestion', 'argus-seo' ); ?>
								</button>
							<?php else : ?>
								<p class="argus-seo-term-action-note"><?php echo esc_html( empty( $recommendations['description']['text'] ) ? __( 'No suggestion is available for this archive term.', 'argus-seo' ) : __( 'This description suggestion already matches the saved meta description for this archive term.', 'argus-seo' ) ); ?></p>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
		</td>
	</tr>
	<?php
else :
	?>
	<div class="form-field argus-seo-term-field argus-seo-term-field-panel">
		<div class="argus-seo-term-panel argus-seo-term-panel-compact">
			<?php wp_nonce_field( $nonce_action, 'argus_panoptes_term_panel_nonce' ); ?>

			<div class="argus-seo-term-panel-header">
				<p class="argus-seo-term-panel-eyebrow"><?php esc_html_e( 'Panoptes Archive SEO', 'argus-seo' ); ?></p>
				<h3 class="argus-seo-term-panel-title">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: taxonomy singular label. */
							__( '%s SEO Panel', 'argus-seo' ),
							isset( $taxonomy_context['singular_label'] ) ? $taxonomy_context['singular_label'] : __( 'Archive', 'argus-seo' )
						)
					);
					?>
				</h3>
			</div>

			<p class="argus-seo-term-copy">
				<strong><?php esc_html_e( 'Panoptes says:', 'argus-seo' ); ?></strong>
				<?php esc_html_e( 'Set the archive SEO title and meta description now, then Panoptes can generate better suggestions after the first save.', 'argus-seo' ); ?>
			</p>

			<div class="argus-seo-term-grid argus-seo-term-grid-add">
				<div class="argus-seo-term-card">
					<label class="argus-seo-term-label" for="argus-panoptes-term-seo-title"><?php esc_html_e( 'Argus SEO Title', 'argus-seo' ); ?></label>
					<input id="argus-panoptes-term-seo-title" name="argus_panoptes_term_seo_title" type="text" class="argus-seo-term-input" value="" />
					<p class="argus-seo-term-action-note"><?php esc_html_e( 'Optional custom SEO title for this archive term.', 'argus-seo' ); ?></p>
				</div>

				<div class="argus-seo-term-card">
					<label class="argus-seo-term-label" for="argus-panoptes-term-seo-description"><?php esc_html_e( 'Argus Meta Description', 'argus-seo' ); ?></label>
					<textarea id="argus-panoptes-term-seo-description" name="argus_panoptes_term_seo_description" rows="4" class="argus-seo-term-textarea"></textarea>
					<p class="argus-seo-term-action-note"><?php esc_html_e( 'Optional custom meta description for this archive term. Save once and Panoptes will also generate suggestions for it.', 'argus-seo' ); ?></p>
				</div>
			</div>
		</div>
	</div>
	<?php
endif;
