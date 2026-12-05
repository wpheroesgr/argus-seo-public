<?php
/**
 * Editor metadata panel view.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="argus-seo-metabox">
	<p class="argus-seo-metabox-intro">
		<strong><?php esc_html_e( 'Panoptes says:', 'argus-seo' ); ?></strong>
		<?php if ( ! empty( $is_assistant_mode ) ) : ?>
			<?php esc_html_e( 'This panel works as a suggestion assistant. Panoptes can push metadata into the active SEO plugin, but it is not a second frontend SEO output.', 'argus-seo' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Use this panel to manage the SEO title and meta description for the current entry.', 'argus-seo' ); ?>
		<?php endif; ?>
	</p>

	<p class="argus-seo-metabox-target">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: active SEO storage target. */
				__( 'Active SEO target: %s', 'argus-seo' ),
				isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'Argus SEO Native Meta', 'argus-seo' )
			)
		);
		?>
</p>

	<?php if ( 'aioseo' === $meta_context['integration_key'] ) : ?>
		<p><?php esc_html_e( 'AIOSEO values below are raw templates, not the resolved search preview. Blank fields inherit AIOSEO defaults. Apply suggestions in the separate Argus Suggestions screen, then reload this editor to avoid overwriting newer metadata with its existing AIOSEO payload.', 'argus-seo' ); ?></p>
	<?php endif; ?>

	<input type="hidden" name="argus_panoptes_meta_target" value="<?php echo esc_attr( isset( $meta_context['integration_key'] ) ? $meta_context['integration_key'] : 'argus_native' ); ?>" />

	<?php if ( ! empty( $is_assistant_mode ) ) : ?>
		<p class="argus-seo-metabox-note">
			<?php esc_html_e( 'Raw blank or template fields do not prove missing or short frontend metadata. Provider-generated output is not evaluated here; inspect the provider preview and frontend.', 'argus-seo' ); ?>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: active SEO target. */
					__( '%s owns the frontend SEO metadata. Panoptes only suggests or writes values into that target; search engines may rewrite search-result text.', 'argus-seo' ),
					isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'the active SEO plugin', 'argus-seo' )
				)
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $has_multiple_integrations ) ) : ?>
		<p class="argus-seo-metabox-note argus-seo-metabox-note-warning">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: active SEO target. */
					__( 'Multiple SEO plugins are active (%s). Argus writes and imports are disabled. Keep only one SEO provider active; Argus cannot resolve conflicts between their frontend outputs.', 'argus-seo' ),
					isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'the active SEO plugin', 'argus-seo' )
				)
			);
			?>
		</p>
	<?php endif; ?>

	<div class="argus-seo-metabox-grid">
		<section class="argus-seo-metabox-card">
			<label class="argus-seo-metabox-label" for="argus-panoptes-seo-title"><?php esc_html_e( 'SEO Title', 'argus-seo' ); ?></label>
			<?php if ( ! empty( $is_assistant_mode ) ) : ?>
				<div class="argus-seo-metabox-current-value">
					<?php echo esc_html( ! empty( $meta_context['title'] ) ? $meta_context['title'] : __( 'No explicit title override; provider-generated output has not been evaluated.', 'argus-seo' ) ); ?>
				</div>
			<?php else : ?>
				<input
					id="argus-panoptes-seo-title"
					class="widefat"
					type="text"
					name="argus_panoptes_seo_title"
					value="<?php echo esc_attr( isset( $meta_context['title'] ) ? $meta_context['title'] : '' ); ?>"
					placeholder="<?php echo esc_attr( isset( $recommendations['title']['text'] ) ? $recommendations['title']['text'] : '' ); ?>"
				/>
			<?php endif; ?>
			<p class="argus-seo-metabox-meta">
				<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $title_review['tone'] ) ? $title_review['tone'] : 'untested' ); ?>">
					<?php echo esc_html( isset( $title_review['label'] ) ? $title_review['label'] : __( 'Untested', 'argus-seo' ) ); ?>
				</span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: current character count. */
						__( 'Current length: %d characters', 'argus-seo' ),
						isset( $title_review['length'] ) ? (int) $title_review['length'] : 0
					)
				);
				?>
			</p>

			<div class="argus-seo-metabox-suggestion">
				<p class="argus-seo-metabox-suggestion-title"><?php esc_html_e( 'Argus suggestion', 'argus-seo' ); ?></p>
				<p class="argus-seo-metabox-suggestion-copy"><?php echo esc_html( isset( $recommendations['title']['text'] ) ? $recommendations['title']['text'] : '' ); ?></p>
				<p class="argus-seo-metabox-meta">
					<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $recommendations['title']['tone'] ) ? $recommendations['title']['tone'] : 'untested' ); ?>">
						<?php echo esc_html( isset( $recommendations['title']['label'] ) ? $recommendations['title']['label'] : __( 'Untested', 'argus-seo' ) ); ?>
					</span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: suggested character count. */
							__( 'Suggested length: %d characters', 'argus-seo' ),
							isset( $recommendations['title']['length'] ) ? (int) $recommendations['title']['length'] : 0
						)
					);
					?>
				</p>
				<div class="argus-seo-metabox-actions">
					<?php if ( ! empty( $can_apply_title ) ) : ?>
						<button type="submit" class="button button-secondary argus-seo-metabox-action-button" name="argus_panoptes_apply_action" value="title" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-suggestion="<?php echo esc_attr( $recommendations['title']['text'] ); ?>">
							<?php
							echo esc_html(
								! empty( $is_assistant_mode )
									? sprintf(
										/* translators: %s: active SEO integration label. */
										__( 'Push title to %s', 'argus-seo' ),
										isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'the active SEO plugin', 'argus-seo' )
									)
									: __( 'Use title suggestion', 'argus-seo' )
							);
							?>
						</button>
					<?php else : ?>
						<p class="argus-seo-metabox-action-note">
							<?php echo esc_html( empty( $recommendations['title']['text'] ) ? $missing_suggestion_note : ( $matches_title ? __( 'This title suggestion already matches the current SEO title.', 'argus-seo' ) : $cannot_apply_note ) ); ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<section class="argus-seo-metabox-card">
			<label class="argus-seo-metabox-label" for="argus-panoptes-seo-description"><?php esc_html_e( 'Meta Description', 'argus-seo' ); ?></label>
			<?php if ( ! empty( $is_assistant_mode ) ) : ?>
				<div class="argus-seo-metabox-current-value argus-seo-metabox-current-value-textarea">
					<?php echo esc_html( ! empty( $meta_context['description'] ) ? $meta_context['description'] : __( 'No explicit description override; provider-generated output has not been evaluated.', 'argus-seo' ) ); ?>
				</div>
			<?php else : ?>
				<textarea
					id="argus-panoptes-seo-description"
					class="widefat"
					name="argus_panoptes_seo_description"
					rows="4"
					placeholder="<?php echo esc_attr( isset( $recommendations['description']['text'] ) ? $recommendations['description']['text'] : '' ); ?>"
				><?php echo esc_textarea( isset( $meta_context['description'] ) ? $meta_context['description'] : '' ); ?></textarea>
			<?php endif; ?>
			<p class="argus-seo-metabox-meta">
				<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $description_review['tone'] ) ? $description_review['tone'] : 'untested' ); ?>">
					<?php echo esc_html( isset( $description_review['label'] ) ? $description_review['label'] : __( 'Untested', 'argus-seo' ) ); ?>
				</span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: current character count. */
						__( 'Current length: %d characters', 'argus-seo' ),
						isset( $description_review['length'] ) ? (int) $description_review['length'] : 0
					)
				);
				?>
			</p>

			<div class="argus-seo-metabox-suggestion">
				<p class="argus-seo-metabox-suggestion-title"><?php esc_html_e( 'Argus suggestion', 'argus-seo' ); ?></p>
				<p class="argus-seo-metabox-suggestion-copy"><?php echo esc_html( isset( $recommendations['description']['text'] ) ? $recommendations['description']['text'] : '' ); ?></p>
				<p class="argus-seo-metabox-meta">
					<span class="argus-seo-status-badge argus-seo-status-<?php echo esc_attr( isset( $recommendations['description']['tone'] ) ? $recommendations['description']['tone'] : 'untested' ); ?>">
						<?php echo esc_html( isset( $recommendations['description']['label'] ) ? $recommendations['description']['label'] : __( 'Untested', 'argus-seo' ) ); ?>
					</span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: suggested character count. */
							__( 'Suggested length: %d characters', 'argus-seo' ),
							isset( $recommendations['description']['length'] ) ? (int) $recommendations['description']['length'] : 0
						)
					);
					?>
				</p>
				<div class="argus-seo-metabox-actions">
					<?php if ( ! empty( $can_apply_description ) ) : ?>
						<button type="submit" class="button button-secondary argus-seo-metabox-action-button" name="argus_panoptes_apply_action" value="description" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-suggestion="<?php echo esc_attr( $recommendations['description']['text'] ); ?>">
							<?php
							echo esc_html(
								! empty( $is_assistant_mode )
									? sprintf(
										/* translators: %s: active SEO integration label. */
										__( 'Push description to %s', 'argus-seo' ),
										isset( $meta_context['integration_label'] ) ? $meta_context['integration_label'] : __( 'the active SEO plugin', 'argus-seo' )
									)
									: __( 'Use description suggestion', 'argus-seo' )
							);
							?>
						</button>
					<?php else : ?>
						<p class="argus-seo-metabox-action-note">
							<?php echo esc_html( empty( $recommendations['description']['text'] ) ? $missing_suggestion_note : ( $matches_description ? __( 'This description suggestion already matches the current SEO description.', 'argus-seo' ) : $cannot_apply_note ) ); ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</section>
	</div>
</div>
