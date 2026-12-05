<?php
/**
 * Read-only detection of SEO providers without tested metadata adapters.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detection is a safety boundary, not a claim of metadata integration support.
 */
final class Argus_Panoptes_Unsupported_SEO_Detector {

	/**
	 * Return loaded providers without loading classes or calling provider APIs.
	 *
	 * Call after plugins have loaded. Do not cache: plugin load order must not
	 * freeze a premature empty result. No settings or metadata are read/written.
	 *
	 * @return array<int, array{key: string, label: string}>
	 */
	public static function get_active() {
		$providers = array();

		if ( defined( 'SURERANK_VERSION' ) ) {
			$providers[] = array(
				'key'   => 'surerank',
				'label' => 'SureRank',
			);
		}
		if ( defined( 'SLIM_SEO_VER' ) ) {
			$providers[] = array(
				'key'   => 'slim_seo',
				'label' => 'Slim SEO',
			);
		}
		if ( defined( 'SQ_VERSION' ) ) {
			$providers[] = array(
				'key'   => 'squirrly',
				'label' => 'Squirrly SEO',
			);
		}
		if ( class_exists( 'SmartCrawl\\SmartCrawl', false ) || defined( 'SMARTCRAWL_VERSION' ) ) {
			$providers[] = array(
				'key'   => 'smartcrawl',
				'label' => 'SmartCrawl',
			);
		}

		return $providers;
	}
}
