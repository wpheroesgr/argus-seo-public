<?php
/**
 * Cache compatibility services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Purge known caches after Panoptes metadata changes.
 */
final class Argus_Panoptes_Cache_Compatibility {

	/**
	 * Invalidate public HTML after saved native SEO settings change.
	 *
	 * A fallback image affects every page without its own image, so purge the site.
	 * Only call after a successful settings write, never while reading or sanitizing.
	 *
	 * @param array $previous Previously saved settings with defaults.
	 * @param array $current Newly saved settings with defaults.
	 * @return string[] Cache layers asked to invalidate their entries.
	 */
	public function purge_native_settings( $previous, $current ) {
		$changed = array();
		foreach ( array( 'native_output_mode', 'native_social_enabled', 'native_schema_enabled', 'native_social_image_id', 'native_home_title', 'native_home_description' ) as $key ) {
			if ( (string) ( $previous[ $key ] ?? '' ) !== (string) ( $current[ $key ] ?? '' ) ) {
				$changed[] = $key;
			}
		}
		if ( ! $changed ) {
			return array();
		}

		$layers = array();
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$layers[] = 'wp_rocket';
		}
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
			$layers[] = 'litespeed';
		}
		if ( has_action( 'swcfpc_purge_cache' ) ) {
			// Super Page Cache public API: an empty URL list requests a full purge.
			do_action( 'swcfpc_purge_cache', array() );
			$layers[] = 'super_page_cache';
		}

		/**
		 * Integrate other page caches or host proxies after native settings change.
		 *
		 * @param string[] $changed Names of the changed public-output settings; no values or credentials.
		 */
		do_action( 'argus_seo_after_native_settings_cache_purge', $changed );
		return $layers;
	}

	/**
	 * Purge caches for one post after metadata updates.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public function purge_post( $post_id ) {
		$post_id = (int) $post_id;
		$layers  = array();

		if ( $post_id <= 0 ) {
			return $layers;
		}

		clean_post_cache( $post_id );
		$layers[] = 'WordPress';

		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
			$layers[] = 'wp_rocket';
		}

		if ( has_action( 'litespeed_purge_post' ) ) {
			do_action( 'litespeed_purge_post', $post_id );
			$layers[] = 'litespeed';
		}

		/**
		 * Fire after Panoptes requests cache invalidation for a post.
		 *
		 * Use this hook to integrate with cache plugins not handled directly by Argus SEO.
		 *
		 * @param int $post_id Post ID whose metadata was updated.
		 */
		do_action( 'argus_panoptes_after_meta_cache_purge', $post_id );

		/**
		 * Legacy alias for third-party cache integrations.
		 *
		 * @param int $post_id Post ID whose metadata was updated.
		 */
		do_action( 'argus_seo_after_meta_cache_purge', $post_id );

		return $layers;
	}
}
