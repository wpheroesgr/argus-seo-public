<?php
/**
 * Shared frontend ownership decision.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Shared frontend ownership decision. */
final class Argus_Panoptes_SEO_Mode {
	/**
	 * Evaluate dynamically without persistent transitions.
	 *
	 * @param Argus_Panoptes_SEO_Integrations|null $integrations Detection service.
	 * @return bool
	 */
	public static function is_native( $integrations = null ) {
		if ( ! did_action( 'plugins_loaded' ) || ! class_exists( 'Argus_Panoptes_Settings', false ) ) {
			return false; }
		$options = Argus_Panoptes_Settings::get_options();
		if ( 'auto' !== ( $options['native_output_mode'] ?? 'auto' ) ) {
			return false; }
		if ( null === $integrations ) {
			if ( ! class_exists( 'Argus_Panoptes_SEO_Integrations', false ) ) {
				return false; }
			$integrations = new Argus_Panoptes_SEO_Integrations();
		}
		if ( ! $integrations instanceof Argus_Panoptes_SEO_Integrations || $integrations->get_detected_integrations() ) {
			return false; }
		// Veto only: third parties cannot override detection to force native output.
		return ! apply_filters( 'argus_panoptes_external_seo_owner', false );
	}
}
