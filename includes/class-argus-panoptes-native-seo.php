<?php
/**
 * Core-backed native canonical, robots and sitemap policy.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Core-backed native canonical, robots and sitemap policy. */
final class Argus_Panoptes_Native_SEO {
	/** Register once from the plugin bootstrap. No rewrite or data mutations. */
	public function register() {
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical' ), 20, 2 );
		add_action( 'wp_head', array( $this, 'output_archive_canonical' ), 2 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_sitemap_post_types' ), 20 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_post_sitemap' ), 20, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'filter_term_sitemap' ), 20, 2 );
	}
	/**
	 * Exclude known layout/media records without narrowing legitimate public CPTs.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function is_eligible_post_type( $post_type ) {
		return ! in_array( $post_type, array( 'attachment', 'salient_g_sections', 'wpb_gutenberg_param' ), true ) && is_post_type_viewable( $post_type );
	}

	/**
	 * Remove internal sitemap subtypes in native mode only.
	 *
	 * @param array $post_types Core sitemap subtype map.
	 * @return array
	 */
	public function filter_sitemap_post_types( $post_types ) {
		if ( ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return $post_types;
		}
		foreach ( array_keys( $post_types ) as $post_type ) {
			if ( ! self::is_eligible_post_type( $post_type ) ) {
				unset( $post_types[ $post_type ] );
			}
		}
		return $post_types;
	}

	/**
	 * Return the page whose metadata controls the WooCommerce Shop, which renders as a product archive.
	 *
	 * @return int Page ID, or 0 outside the Shop.
	 */
	public static function get_shop_page_id() {
		if ( ! function_exists( 'is_shop' ) || ! function_exists( 'wc_get_page_id' ) || ! is_shop() || is_singular() ) {
			return 0;
		}
		return max( 0, (int) wc_get_page_id( 'shop' ) );
	}

	/** Public contexts only; no previews, passwords, private types or private taxonomies. */
	public static function is_public_context() {
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! Argus_Panoptes_SEO_Mode::is_native() || is_admin() || is_feed() || is_preview() || is_search() || is_404() || is_embed() ) {
			return false; }
		if ( self::get_shop_page_id() > 0 ) {
			$post = get_post( self::get_shop_page_id() );
			return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password && self::is_eligible_post_type( $post->post_type );
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password && self::is_eligible_post_type( $post->post_type );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			return $term instanceof WP_Term && is_taxonomy_viewable( $term->taxonomy );
		}
		if ( is_home() && ! is_front_page() ) {
			$post = get_post( (int) get_option( 'page_for_posts' ) );
			return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password && self::is_eligible_post_type( $post->post_type );
		}
		if ( is_post_type_archive() ) {
			$post_type = self::get_archive_post_type();
			return '' !== $post_type && self::is_eligible_post_type( $post_type ) && (bool) get_post_type_archive_link( $post_type );
		}
		return is_home() || is_front_page();
	}

	/**
	 * Post type of the current post type archive, or ''.
	 *
	 * @return string
	 */
	public static function get_archive_post_type() {
		if ( ! is_post_type_archive() ) {
			return '';
		}
		$post_type = get_query_var( 'post_type' );
		$post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;
		return is_string( $post_type ) ? $post_type : '';
	}
	/**
	 * Validate only same-origin HTTP(S), without credentials, fragments or ambiguous URLs.
	 *
	 * @param string $url Candidate URL.
	 */
	public static function validate_canonical( $url ) {
		if ( ! is_string( $url ) || '' === $url || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return ''; }
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return ''; }
		$port      = $parts['port'] ?? ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		$home_port = $home['port'] ?? ( 'https' === strtolower( $home['scheme'] ) ? 443 : 80 );
		if ( strtolower( $parts['scheme'] ) !== strtolower( $home['scheme'] ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || $port !== $home_port ) {
			return ''; }
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}
	/**
	 * Read one protected field. Absent is distinct from an explicit enabled flag.
	 *
	 * @param string $suffix Protected field suffix.
	 */
	public static function get_context_meta( $suffix ) {
		$key = '_argus_panoptes_native_' . $suffix;
		if ( self::get_shop_page_id() > 0 ) {
			return get_post_meta( self::get_shop_page_id(), $key, true );
		}
		if ( is_home() && ! is_front_page() ) {
			return get_post_meta( (int) get_option( 'page_for_posts' ), $key, true );
		}
		if ( is_singular() ) {
			return get_post_meta( get_queried_object_id(), $key, true ); }
		if ( is_category() || is_tag() || is_tax() ) {
			return get_term_meta( get_queried_object_id(), $key, true ); }
		return '';
	}
	/** Canonical for eligible request contexts, empty in assistant/private/unsupported contexts. */
	public static function get_canonical_url() {
		if ( ! self::is_public_context() ) {
			return ''; }
		$custom = self::validate_canonical( self::get_context_meta( 'canonical' ) );
		if ( '' !== $custom ) {
			return $custom; }
		if ( is_singular() ) {
			return (string) wp_get_canonical_url( get_queried_object_id() ); }
		// A noindexed archive is not advertised as a canonical target.
		if ( class_exists( 'Argus_Panoptes_Archive_Indexation', false ) && Argus_Panoptes_Archive_Indexation::is_noindexed_term_archive() ) {
			return ''; }
		if ( self::get_shop_page_id() > 0 ) {
			$url = get_permalink( self::get_shop_page_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$url = get_term_link( get_queried_object() );
			if ( is_wp_error( $url ) ) {
				return ''; }
		} elseif ( is_home() && ! is_front_page() ) {
			$url = get_permalink( (int) get_option( 'page_for_posts' ) );
		} elseif ( is_post_type_archive() ) {
			$url = get_post_type_archive_link( self::get_archive_post_type() );
		} else {
			$url = home_url( '/' ); }
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			// get_pagenum_link() keeps the visitor's query string, which must not reach the canonical.
			$url = get_option( 'permalink_structure' )
				? strtok( get_pagenum_link( $paged, false ), '?' )
				: add_query_arg( 'paged', $paged, $url );
		}
		return self::validate_canonical( $url );
	}
	/**
	 * Preserve core pagination unless an explicit valid override exists for this public post.
	 *
	 * @param string  $url Core URL.
	 * @param WP_Post $post Current post.
	 */
	public function filter_canonical( $url, $post ) {
		if ( ! self::is_public_context() || ! is_singular() || ! $post instanceof WP_Post || (int) get_queried_object_id() !== (int) $post->ID ) {
			return $url; }
		$custom = self::validate_canonical( self::get_context_meta( 'canonical' ) );
		return '' !== $custom ? $custom : $url;
	}
	/** Core already prints singular canonical; only print the owned non-singular contexts. */
	public function output_archive_canonical() {
		if ( is_singular() ) {
			return; }
		$url = self::get_canonical_url();
		if ( '' !== $url ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n"; }
	}
	/**
	 * Preserve existing restrictions and let core emit the only robots tag.
	 *
	 * @param array $robots Existing directives.
	 */
	public function filter_robots( $robots ) {
		// Restrictions also apply to password-protected content, which has no other native output.
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_admin() || ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return $robots; }
		if ( '1' === self::get_context_meta( 'noindex' ) || ! get_option( 'blog_public' ) ) {
			$robots['noindex'] = true;
			unset( $robots['index'] ); }
		if ( '1' === self::get_context_meta( 'nofollow' ) ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] ); }
		return $robots;
	}
	/**
	 * Query-time exclusions shared by core URL pages and its count queries.
	 *
	 * @param array $existing Existing predicates.
	 */
	private function sitemap_meta_query( $existing ) {
		$query = array( 'relation' => 'AND' );
		if ( ! empty( $existing ) ) {
			$query[] = $existing; }
		foreach ( array( 'noindex', 'sitemap_exclude' ) as $suffix ) {
			$query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_argus_panoptes_native_' . $suffix,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_argus_panoptes_native_' . $suffix,
					'value'   => '1',
					'compare' => '!=',
				),
			);
		}
		// Conservative: custom canonical targets are not advertised as source URLs.
		$query[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_argus_panoptes_native_canonical',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_argus_panoptes_native_canonical',
				'value'   => '',
				'compare' => '=',
			),
		);
		return $query;
	}
	/**
	 * Filter core post type sitemap queries and matching counts.
	 *
	 * @param array  $args Query arguments.
	 * @param string $post_type Public post type.
	 * @return array
	 */
	public function filter_post_sitemap( $args, $post_type ) {
		if ( ! Argus_Panoptes_SEO_Mode::is_native() || ! is_post_type_viewable( $post_type ) ) {
			return $args; }
		$args['has_password'] = false;
		$args['meta_query']   = $this->sitemap_meta_query( $args['meta_query'] ?? array() );
		return $args;
	}
	/**
	 * Filter core taxonomy sitemap queries and matching counts.
	 *
	 * @param array  $args Query arguments.
	 * @param string $taxonomy Public taxonomy.
	 * @return array
	 */
	public function filter_term_sitemap( $args, $taxonomy ) {
		if ( ! Argus_Panoptes_SEO_Mode::is_native() || ! is_taxonomy_viewable( $taxonomy ) ) {
			return $args; }
		$args['meta_query'] = $this->sitemap_meta_query( $args['meta_query'] ?? array() );
		return $args;
	}
}
