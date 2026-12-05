<?php
/**
 * Breadcrumb trail shared by BreadcrumbList schema and the optional visible helper.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One trail definition, so the schema always matches the visible helper. */
final class Argus_Panoptes_Breadcrumbs {
	/** Register the shortcode. Output stays opt-in through settings. */
	public static function register() {
		add_shortcode( 'argus_breadcrumbs', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Build the trail for the current request. Empty on the homepage and unsupported contexts.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	public static function get_trail() {
		if ( is_front_page() || is_admin() || is_feed() || is_search() || is_404() || is_preview() || is_embed() ) {
			return array();
		}
		$items = array();
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password || ! is_post_publicly_viewable( $post ) ) {
				return array();
			}
			$items   = self::post_parents( $post );
			$items[] = self::item( get_the_title( $post ), (string) get_permalink( $post ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) {
				return array();
			}
			$items   = self::term_ancestors( $term );
			$link    = get_term_link( $term );
			$items[] = self::item( $term->name, is_wp_error( $link ) ? '' : (string) $link );
		} elseif ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			$post_type = is_array( $post_type ) ? reset( $post_type ) : $post_type;
			$link      = get_post_type_archive_link( (string) $post_type );
			$items[]   = self::item( post_type_archive_title( '', false ), $link ? (string) $link : '' );
		} elseif ( is_home() ) {
			$page_id = (int) get_option( 'page_for_posts' );
			if ( $page_id > 0 ) {
				$items[] = self::item( get_the_title( $page_id ), (string) get_permalink( $page_id ) );
			}
		} else {
			return array();
		}
		$items = array_values( array_filter( $items ) );
		if ( ! $items ) {
			return array();
		}
		array_unshift( $items, self::item( __( 'Home', 'argus-seo' ), home_url( '/' ) ) );
		/**
		 * Filter the breadcrumb trail used by both schema and the visible helper.
		 *
		 * @param array $items List of array( 'name' => string, 'url' => string ).
		 */
		$items = (array) apply_filters( 'argus_seo_breadcrumb_trail', $items );
		$clean = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['name'], $item['url'] ) && '' !== trim( (string) $item['name'] ) ) {
				$clean[] = array(
					'name' => (string) $item['name'],
					'url'  => (string) $item['url'],
				);
			}
		}
		return count( $clean ) > 1 ? $clean : array();
	}

	/**
	 * Parents of a post: page ancestors, the primary category for posts, the archive for CPTs.
	 *
	 * @param WP_Post $post Current post.
	 * @return array<int, array{name: string, url: string}>
	 */
	private static function post_parents( $post ) {
		$items = array();
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$ancestor = get_post( $ancestor_id );
				if ( $ancestor instanceof WP_Post && 'publish' === $ancestor->post_status && '' === (string) $ancestor->post_password ) {
					$items[] = self::item( get_the_title( $ancestor ), (string) get_permalink( $ancestor ) );
				}
			}
			return $items;
		}
		if ( 'post' === $post->post_type ) {
			$page_for_posts = (int) get_option( 'page_for_posts' );
			if ( $page_for_posts > 0 && 'page' === get_option( 'show_on_front' ) ) {
				$items[] = self::item( get_the_title( $page_for_posts ), (string) get_permalink( $page_for_posts ) );
			}
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				usort(
					$categories,
					static function ( $a, $b ) {
						return (int) $a->term_id - (int) $b->term_id;
					}
				);
				/** Filter the category that represents a post in breadcrumbs. */
				$primary = apply_filters( 'argus_seo_breadcrumb_primary_category', $categories[0], $post );
				if ( $primary instanceof WP_Term ) {
					$items   = array_merge( $items, self::term_ancestors( $primary ) );
					$link    = get_term_link( $primary );
					$items[] = self::item( $primary->name, is_wp_error( $link ) ? '' : (string) $link );
				}
			}
			return $items;
		}
		$object = get_post_type_object( $post->post_type );
		$link   = get_post_type_archive_link( $post->post_type );
		if ( $object && $link ) {
			$items[] = self::item( (string) $object->labels->name, (string) $link );
		}
		return $items;
	}

	/**
	 * Ancestors of a term, root first.
	 *
	 * @param WP_Term $term Term.
	 * @return array<int, array{name: string, url: string}>
	 */
	private static function term_ancestors( $term ) {
		$items = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$link    = get_term_link( $ancestor );
				$items[] = self::item( $ancestor->name, is_wp_error( $link ) ? '' : (string) $link );
			}
		}
		return $items;
	}

	/**
	 * Build one plain-text item.
	 *
	 * @param string $name Raw label.
	 * @param string $url  Absolute URL.
	 * @return array{name: string, url: string}
	 */
	private static function item( $name, $url ) {
		return array(
			'name' => html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'url'  => (string) $url,
		);
	}

	/**
	 * Build BreadcrumbList JSON-LD data for the current request, or an empty array.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_schema() {
		$trail = self::get_trail();
		if ( ! $trail ) {
			return array();
		}
		$list = array();
		foreach ( $trail as $index => $item ) {
			$entry = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $item['name'],
			);
			// The last item is the current page; Google accepts it without a URL.
			if ( '' !== $item['url'] && $index < count( $trail ) - 1 ) {
				$entry['item'] = $item['url'];
			}
			$list[] = $entry;
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $list,
		);
	}

	/**
	 * Render the visible trail as an accessible nav element.
	 *
	 * @return string
	 */
	public static function render() {
		$trail = self::get_trail();
		if ( ! $trail ) {
			return '';
		}
		$last = count( $trail ) - 1;
		$html = '<nav class="argus-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'argus-seo' ) . '"><ol style="list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.4em">';
		foreach ( $trail as $index => $item ) {
			$html .= '<li>';
			if ( $index > 0 ) {
				$html .= '<span class="argus-breadcrumbs-sep" aria-hidden="true">' . esc_html( (string) apply_filters( 'argus_seo_breadcrumb_separator', '›' ) ) . '</span> ';
			}
			if ( $index === $last || '' === $item['url'] ) {
				$html .= '<span' . ( $index === $last ? ' aria-current="page"' : '' ) . '>' . esc_html( $item['name'] ) . '</span>';
			} else {
				$html .= '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			}
			$html .= '</li>';
		}
		return $html . '</ol></nav>';
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::render();
	}
}
