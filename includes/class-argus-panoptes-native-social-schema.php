<?php
/**
 * Native-only social metadata and conservative structured data.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Render native metadata without taking ownership from another SEO provider. */
final class Argus_Panoptes_Native_Social_Schema {
	/**
	 * Read-only metadata integration service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $integrations;
	/**
	 * Register the native output callback.
	 *
	 * @param Argus_Panoptes_SEO_Integrations $integrations Metadata service.
	 */
	public function __construct( $integrations ) {
		$this->integrations = $integrations;
		add_action( 'wp_head', array( $this, 'output' ), 20 );
	}

	/** Pure output: never stores metadata or performs provider requests. */
	public function output() {
		if ( ! class_exists( 'Argus_Panoptes_SEO_Mode' ) || ! class_exists( 'Argus_Panoptes_Native_SEO' )
			|| ! Argus_Panoptes_SEO_Mode::is_native( $this->integrations ) || is_admin() || is_feed() || is_preview() || is_search() || is_404()
			|| is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return; }
		$social = (bool) Argus_Panoptes_Settings::get_option( 'native_social_enabled' );
		$schema = (bool) Argus_Panoptes_Settings::get_option( 'native_schema_enabled' );
		if ( ! $social && ! $schema ) {
			return; }
		$context = $this->context();
		if ( ! $context ) {
			return; }
		if ( $social ) {
			$this->social( $context ); }
		if ( $schema ) {
			$this->schema( $context );
			$this->output_custom_schema( $context['post'] );
		}
	}

	/**
	 * Emit the saved JSON as a separate script for the resolved public entry.
	 *
	 * @param WP_Post|null $post Entry supplying the schema for this request.
	 */
	private function output_custom_schema( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$json = Argus_Panoptes_Native_Controls::sanitize_custom_json_ld( get_post_meta( $post->ID, Argus_Panoptes_Native_Controls::CUSTOM_JSON_LD_META, true ) );
		if ( false === $json || '' === $json ) {
			return;
		}

		// In valid JSON a literal "<" only appears inside a string. Escape it without changing numbers or JSON escapes.
		$json = str_replace( '<', '\\u003C', $json );
		echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated JSON with every literal "<" escaped for the script context.
	}

	/**
	 * Check public, unprotected content eligibility.
	 *
	 * @param mixed $post Candidate post.
	 * @return bool
	 */
	private function public_post( $post ) {
		return $post instanceof WP_Post && 'publish' === $post->post_status && '' === (string) $post->post_password
			&& is_post_publicly_viewable( $post );
	}

	/** Only explicit public contexts; no excerpt extraction from protected content. */
	private function context() {
		$post    = null;
		$meta    = array();
		$article = false;
		$shop    = Argus_Panoptes_Native_SEO::get_shop_page_id();
		if ( $shop > 0 ) {
			$post = get_post( $shop );
			if ( ! $this->public_post( $post ) ) {
				return array(); }
			$meta = $this->integrations->get_meta_context( $post->ID );
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( ! $this->public_post( $post ) ) {
				return array(); }
			$meta    = $this->integrations->get_meta_context( $post->ID );
			$article = 'post' === $post->post_type;
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) {
				return array(); }
			$meta = $this->integrations->get_term_meta_context( $term );
		} elseif ( is_home() ) {
			if ( 'posts' === get_option( 'show_on_front' ) ) {
				$meta['description'] = Argus_Panoptes_Settings::get_option( 'native_home_description' );
			} else {
				$post = get_post( (int) get_option( 'page_for_posts' ) );
				if ( ! $this->public_post( $post ) ) {
					return array(); }
				$meta = $this->integrations->get_meta_context( $post->ID );
			}
		} elseif ( is_post_type_archive() && Argus_Panoptes_Native_SEO::is_public_context() ) {
			$meta = array();
		} else {
			return array(); }
		if ( ! empty( $meta['unsupported'] ) ) {
			return array(); }
		$url = Argus_Panoptes_Native_SEO::get_canonical_url();
		if ( ! $this->web_url( $url ) ) {
			return array(); }
		$title       = $this->plain( wp_get_document_title() );
		$description = isset( $meta['description'] ) && ! Argus_Panoptes_SEO_Integrations::contains_template( $meta['description'] ) ? $this->plain( $meta['description'] ) : '';
		if ( '' === trim( $description ) && method_exists( $this->integrations, 'get_archive_description_fallback' ) ) {
			$description = $this->plain( $this->integrations->get_archive_description_fallback() );
		}
		return array(
			'url'         => $url,
			'title'       => $title,
			'description' => $description,
			'post'        => $post,
			'article'     => $article,
			'image'       => $this->image( $post ),
		);
	}

	/**
	 * Return text without markup or HTML entities; every output escapes it for its own context.
	 *
	 * @param string $value HTML text.
	 * @return string
	 */
	private function plain( $value ) {
		return html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Validate an absolute HTTP or HTTPS URL.
	 *
	 * @param mixed $url Candidate URL.
	 * @return bool
	 */
	private function web_url( $url ) {
		return is_string( $url ) && '' !== $url && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true )
			&& (bool) wp_parse_url( $url, PHP_URL_HOST );
	}

	/**
	 * Use actual raster attachment dimensions, never invent social image facts.
	 *
	 * @param WP_Post|null $post Current public post.
	 * @return array
	 */
	private function image( $post ) {
		$ids = array();
		if ( $post instanceof WP_Post ) {
			$ids[] = (int) get_post_thumbnail_id( $post->ID ); }
		$ids[] = (int) Argus_Panoptes_Settings::get_option( 'native_social_image_id' );
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$attachment = get_post( $id );
			if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || '' !== (string) $attachment->post_password
				|| ! in_array( $attachment->post_status, array( 'inherit', 'publish' ), true )
				|| ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) ) {
				continue; }
			if ( $attachment->post_parent && ! $this->public_post( get_post( $attachment->post_parent ) ) ) {
				continue; }
			$src = $this->social_image_src( $id );
			if ( ! $src ) {
				continue; }
			$alt = trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
			return array(
				'url'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => $alt,
			);
		}
		return array();
	}

	/**
	 * Pick the image file to share: the smallest generated size of at least 1200×630, else the original.
	 *
	 * WebP and AVIF files are skipped because some link preview crawlers reject them.
	 *
	 * @param int $id Attachment ID.
	 * @return array|false Array of URL, width and height, or false.
	 */
	private function social_image_src( $id ) {
		$sizes = array();
		$meta  = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $name => $size ) {
				$width  = (int) ( $size['width'] ?? 0 );
				$height = (int) ( $size['height'] ?? 0 );
				if ( $width >= 1200 && $height >= 630 ) {
					$sizes[ $name ] = $width * $height;
				}
			}
			asort( $sizes );
		}
		foreach ( array_merge( array_keys( $sizes ), array( 'full' ) ) as $size ) {
			$src = wp_get_attachment_image_src( $id, $size );
			if ( ! is_array( $src ) || ! $this->local_image_url( $src[0] ) || empty( $src[1] ) || empty( $src[2] ) ) {
				continue; }
			$extension = strtolower( pathinfo( (string) wp_parse_url( $src[0], PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( in_array( $extension, array( 'webp', 'avif' ), true ) ) {
				continue; }
			return $src;
		}
		return false;
	}

	/**
	 * Only the site's own origin; no credentials or fragments in image URLs.
	 *
	 * @param string $url Candidate image URL.
	 * @return bool
	 */
	private function local_image_url( $url ) {
		if ( ! $this->web_url( $url ) ) {
			return false; }
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return false; }
		$port      = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		$home_port = isset( $home['port'] ) ? (int) $home['port'] : ( 'https' === strtolower( $home['scheme'] ) ? 443 : 80 );
		return strtolower( $parts['scheme'] ) === strtolower( $home['scheme'] )
			&& strtolower( $parts['host'] ) === strtolower( $home['host'] ) && $port === $home_port;
	}

	/**
	 * Output an escaped social metadata element.
	 *
	 * @param string $attribute Attribute type.
	 * @param string $name Metadata name.
	 * @param mixed  $value Metadata value.
	 * @return void
	 */
	private function tag( $attribute, $name, $value ) {
		if ( ! in_array( $attribute, array( 'property', 'name' ), true ) ) {
			return;
		}
		if ( '' !== (string) $value ) {
			echo '<meta ' . esc_attr( $attribute ) . '="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . '" />' . "\n"; }
	}

	/**
	 * Output social metadata for a verified context.
	 *
	 * @param array $c Verified context.
	 * @return void
	 */
	private function social( $c ) {
		$this->tag( 'property', 'og:type', $c['article'] ? 'article' : 'website' );
		$this->tag( 'property', 'og:url', $c['url'] );
		$this->tag( 'property', 'og:title', $c['title'] );
		$this->tag( 'property', 'og:description', $c['description'] );
		$this->tag( 'property', 'og:site_name', $this->plain( get_bloginfo( 'name' ) ) );
		$this->tag( 'name', 'twitter:card', $c['image'] ? 'summary_large_image' : 'summary' );
		$this->tag( 'name', 'twitter:title', $c['title'] );
		$this->tag( 'name', 'twitter:description', $c['description'] );
		if ( $c['image'] ) {
			$this->tag( 'property', 'og:image', $c['image']['url'] );
			$this->tag( 'property', 'og:image:width', $c['image']['width'] );
			$this->tag( 'property', 'og:image:height', $c['image']['height'] );
			$this->tag( 'property', 'og:image:alt', $c['image']['alt'] ?? '' );
			$this->tag( 'name', 'twitter:image', $c['image']['url'] );
			$this->tag( 'name', 'twitter:image:alt', $c['image']['alt'] ?? '' );
		}
	}

	/**
	 * Output factual structured data for a verified context.
	 *
	 * @param array $c Verified context.
	 * @return void
	 */
	private function schema( $c ) {
		$home = home_url( '/' );
		if ( ! $this->web_url( $home ) ) {
			return; }
		$website = array(
			'@type' => 'WebSite',
			'@id'   => $home . '#argus-website',
			'url'   => $home,
			'name'  => $this->plain( get_bloginfo( 'name' ) ),
		);
		$page    = array(
			'@type'    => 'WebPage',
			'@id'      => $c['url'] . '#argus-webpage',
			'url'      => $c['url'],
			'name'     => $c['title'],
			'isPartOf' => array( '@id' => $website['@id'] ),
		);
		if ( '' !== $c['description'] ) {
			$page['description'] = $c['description']; }
		$organization = $this->organization( $home );
		if ( $organization ) {
			$website['publisher'] = array( '@id' => $organization['@id'] );
		}
		$graph = array( $website, $page );
		if ( $organization ) {
			$graph[] = $organization;
		}
		if ( Argus_Panoptes_Settings::get_option( 'breadcrumbs_enabled' ) && class_exists( 'Argus_Panoptes_Breadcrumbs' ) ) {
			$breadcrumbs = Argus_Panoptes_Breadcrumbs::get_schema();
			if ( $breadcrumbs ) {
				$breadcrumbs['@id'] = $c['url'] . '#argus-breadcrumb';
				$page['breadcrumb'] = array( '@id' => $breadcrumbs['@id'] );
				$graph[1]           = $page;
				$graph[]            = $breadcrumbs;
			}
		}
		// Never emit Product, Offer, rating or review nodes. WooCommerce remains their owner.
		if ( $c['article'] ) {
			$article = array(
				'@type'            => 'Article',
				'@id'              => $c['url'] . '#argus-article',
				'headline'         => $c['title'],
				'mainEntityOfPage' => array( '@id' => $page['@id'] ),
			);
			if ( $c['image'] ) {
				$article['image'] = $c['image']['url']; }
			if ( $organization ) {
				$article['publisher'] = array( '@id' => $organization['@id'] ); }
			$graph[] = $article;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
		if ( false !== $json ) {
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON hex flags prevent script breakout.
	}

	/**
	 * Opt-in Organization node built only from values the admin entered.
	 *
	 * @param string $home Home URL.
	 * @return array<string, mixed>
	 */
	private function organization( $home ) {
		$name = trim( (string) Argus_Panoptes_Settings::get_option( 'org_name' ) );
		if ( ! Argus_Panoptes_Settings::get_option( 'org_enabled' ) || '' === $name ) {
			return array(); }
		$node    = array(
			'@type' => 'Organization',
			'@id'   => $home . '#argus-organization',
			'name'  => $this->plain( $name ),
			'url'   => $home,
		);
		$logo_id = (int) Argus_Panoptes_Settings::get_option( 'org_logo_id' );
		if ( $logo_id > 0 ) {
			$attachment = get_post( $logo_id );
			$src        = wp_get_attachment_image_src( $logo_id, 'full' );
			if ( $attachment instanceof WP_Post && 'attachment' === $attachment->post_type && '' === (string) $attachment->post_password
				&& is_array( $src ) && $this->local_image_url( $src[0] ) && ! empty( $src[1] ) && ! empty( $src[2] ) ) {
				$node['logo'] = array(
					'@type'  => 'ImageObject',
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}
		$same_as = array();
		foreach ( (array) Argus_Panoptes_Settings::get_option( 'org_same_as' ) as $url ) {
			if ( $this->web_url( $url ) ) {
				$same_as[] = (string) $url; }
		}
		if ( $same_as ) {
			$node['sameAs'] = array_values( array_unique( $same_as ) ); }
		return $node;
	}
}
