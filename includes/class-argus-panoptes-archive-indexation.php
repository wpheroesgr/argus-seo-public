<?php
/**
 * Indexation rules for author and taxonomy archives (robots meta and core sitemap).
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Native-mode archive indexation: noindex plus matching core sitemap exclusion. */
final class Argus_Panoptes_Archive_Indexation {
	/**
	 * Request memo for the single-author check.
	 *
	 * @var bool|null
	 */
	private static $single_author = null;

	/** Transient caching the single-author answer. Renamed in 1.2.1 so upgrades recount with the new rule. */
	private const AUTHOR_CACHE = 'argus_panoptes_single_post_author';

	/** Register hooks. Every callback is inert outside standalone mode. */
	public function register() {
		add_action( 'transition_post_status', array( __CLASS__, 'flush_author_cache' ) );
		add_action( 'deleted_user', array( __CLASS__, 'flush_author_cache' ) );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 21 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'filter_sitemap_provider' ), 20, 2 );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'filter_sitemap_taxonomies' ), 20 );
	}

	/**
	 * Author archive choices.
	 *
	 * @return array<string, string>
	 */
	public static function get_author_choices() {
		return array(
			'auto'    => __( 'Automatic: noindex when only one author has published posts', 'argus-seo' ),
			'noindex' => __( 'Always noindex author archives', 'argus-seo' ),
			'index'   => __( 'Allow indexing of author archives', 'argus-seo' ),
		);
	}

	/**
	 * Whether at most one user has published content. Memoized per request.
	 *
	 * @return bool
	 */
	public static function is_single_author_site() {
		if ( null === self::$single_author ) {
			$cached = get_transient( self::AUTHOR_CACHE );
			if ( false !== $cached ) {
				self::$single_author = 'yes' === $cached;
				return self::$single_author;
			}
			// Author archives list only these types, so authors of pages or other content do not count.
			$authors             = get_users(
				array(
					'has_published_posts' => self::get_author_archive_post_types(),
					'fields'              => 'ID',
					'number'              => 2,
					'count_total'         => false,
				)
			);
			self::$single_author = count( (array) $authors ) <= 1;
			set_transient( self::AUTHOR_CACHE, self::$single_author ? 'yes' : 'no', DAY_IN_SECONDS );
		}
		return self::$single_author;
	}

	/**
	 * Post types shown on author archives. WordPress lists only posts there by default.
	 *
	 * @return string[]
	 */
	public static function get_author_archive_post_types() {
		/**
		 * Filter the post types whose authors count for the automatic author archive rule.
		 *
		 * Add a custom post type here when the theme includes it in author archives.
		 *
		 * @param string[] $post_types Post type names. Default array( 'post' ).
		 */
		$types = array_values( array_filter( (array) apply_filters( 'argus_seo_author_archive_post_types', array( 'post' ) ), 'is_string' ) );
		return $types ? $types : array( 'post' );
	}

	/** Recount authors after publishing changes or user deletion. */
	public static function flush_author_cache() {
		self::$single_author = null;
		delete_transient( self::AUTHOR_CACHE );
	}

	/**
	 * Whether author archives are noindexed and kept out of the sitemap.
	 *
	 * @return bool
	 */
	public static function author_archives_noindexed() {
		$mode = (string) Argus_Panoptes_Settings::get_option( 'author_archives' );
		if ( 'index' === $mode ) {
			return false;
		}
		if ( 'noindex' === $mode ) {
			return true;
		}
		return self::is_single_author_site();
	}

	/**
	 * Whether a taxonomy's archives are noindexed by setting.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function taxonomy_noindexed( $taxonomy ) {
		$map = Argus_Panoptes_Settings::get_option( 'taxonomy_indexation' );
		return is_array( $map ) && isset( $map[ $taxonomy ] ) && 'noindex' === $map[ $taxonomy ];
	}

	/**
	 * Whether the current request is a term archive noindexed by setting.
	 *
	 * @return bool
	 */
	public static function is_noindexed_term_archive() {
		if ( ! is_category() && ! is_tag() && ! is_tax() ) {
			return false;
		}
		$term = get_queried_object();
		return $term instanceof WP_Term && self::taxonomy_noindexed( $term->taxonomy );
	}

	/**
	 * Add noindex to author and configured term archives. Existing restrictions are kept.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function filter_robots( $robots ) {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_admin() || ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return $robots;
		}
		if ( ( is_author() && self::author_archives_noindexed() ) || self::is_noindexed_term_archive() ) {
			$robots['noindex'] = true;
			unset( $robots['index'], $robots['max-image-preview'] );
			// Links on the archive still lead to indexable content, unless a stricter rule already applies.
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	/**
	 * Remove the users provider from the core sitemap when author archives are noindexed.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider instance.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function filter_sitemap_provider( $provider, $name ) {
		if ( 'users' === $name && Argus_Panoptes_SEO_Mode::is_native() && self::author_archives_noindexed() ) {
			return false;
		}
		return $provider;
	}

	/**
	 * Remove noindexed taxonomies from the core sitemap.
	 *
	 * @param array<string, WP_Taxonomy> $taxonomies Sitemap taxonomies.
	 * @return array<string, WP_Taxonomy>
	 */
	public function filter_sitemap_taxonomies( $taxonomies ) {
		if ( ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return $taxonomies;
		}
		foreach ( array_keys( (array) $taxonomies ) as $taxonomy ) {
			if ( self::taxonomy_noindexed( $taxonomy ) ) {
				unset( $taxonomies[ $taxonomy ] );
			}
		}
		return $taxonomies;
	}
}
