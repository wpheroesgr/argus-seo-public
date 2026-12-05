<?php
/**
 * Static, public content evidence shared by local and AI reviews.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/class-argus-panoptes-restricted-content.php';

/** Extract inert text; never render blocks, execute shortcodes or fetch pages. */
final class Argus_Panoptes_Content_Evidence {
	/**
	 * Normalize plain text and whitespace.
	 *
	 * @param string $value Input text.
	 * @return string
	 */
	public static function text( $value ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * Limit a plain-text excerpt at a word boundary.
	 *
	 * @param string $value Plain text.
	 * @param int    $limit Character budget.
	 * @return string
	 */
	public static function excerpt( $value, $limit ) {
		$value = self::text( $value );
		if ( self::length( $value ) <= $limit ) {
			return $value;
		}
		$slice = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
		return trim( (string) preg_replace( '/\s+\S*$/u', '', $slice ) );
	}

	/**
	 * Count Unicode characters.
	 *
	 * @param string $value Text.
	 * @return int
	 */
	public static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
	}

	/**
	 * Decode builder HTML, then remove restricted sections again before extracting text.
	 *
	 * @param string $content Stored content.
	 * @return array{ text: string, headings: array, partial: bool }
	 */
	public static function extract( $content ) {
		$none = array(
			'text'     => '',
			'headings' => array(),
			'partial'  => true,
		);
		if ( strlen( (string) $content ) > 1048576 || ! preg_match( '//u', (string) $content ) ) {
			return $none;
		}
		$content = Argus_Panoptes_Restricted_Content::remove( $content, true );
		$partial = false;
		for ( $depth = 0; $depth < 4; ++$depth ) {
			$content = preg_replace( '/\[vc_raw_js\b[^\]]*\].*?\[\/vc_raw_js\]/is', ' ', $content );
			$content = preg_replace_callback(
				'/\[vc_raw_html\b[^\]]*\](.*?)\[\/vc_raw_html\]/is',
				static function ( $raw_match ) use ( &$partial ) {
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Documented WPBakery storage, decoded as inert text only.
					$decoded = base64_decode( trim( $raw_match[1] ), true );
					if ( false === $decoded ) {
						$partial = true;
						return ' ';
					}
					return rawurldecode( $decoded );
				},
				$content
			);
			$content = Argus_Panoptes_Restricted_Content::remove( $content, true );
			if ( ! preg_match( '/\[vc_raw_html\b/i', $content ) ) {
				break;
			}
		}
		if ( null === $content || ! preg_match( '//u', $content ) || preg_match( '/\[vc_raw_(?:html|js)\b/i', $content ) ) {
			return $none;
		}
		// Forms, scripts, comments and configuration are not editorial evidence.
		$content = preg_replace( '#<(script|style|template|form|textarea|select|button|noscript)\b[^>]*>.*?</\1>#is', ' ', $content );
		// Without a rendering context, hidden or malformed containers cannot be safe evidence.
		if ( preg_match( '#<(?:script|style|template|form|textarea|select|button|noscript)\b#i', $content )
			|| preg_match( '/<[^>]+(?:\s(?:hidden|aria-hidden\s*=\s*[\'"]?true)(?:\s|[>\'"])|display\s*:\s*none|visibility\s*:\s*hidden)/i', $content ) ) {
			return $none;
		}
		$dynamic = preg_replace( '/\[\/?(?:vc_row|vc_row_inner|vc_column|vc_column_inner|vc_column_text)(?=[\s\]\/])[^\]]*\]/i', '', $content );
		$partial = $partial || (bool) preg_match( '/\[(?!\[)[a-zA-Z_][\w-]*(?=[\s\]\/])/', $dynamic );
		if ( function_exists( 'parse_blocks' ) && class_exists( 'WP_Block_Type_Registry' ) ) {
			$blocks = parse_blocks( $content );
			while ( $blocks ) {
				$block = array_pop( $blocks );
				$type  = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] ?? '' );
				if ( $type && $type->is_dynamic() ) {
					$partial = true;
				}
				$blocks = array_merge( $blocks, $block['innerBlocks'] ?? array() );
			}
		}
		$content  = preg_replace( '/<!--.*?-->/s', ' ', $content );
		$content  = preg_replace( '/\[[^\]]+\]/', ' ', $content );
		$headings = array();
		preg_match_all( '#<h[1-6]\b[^>]*>(.*?)</h[1-6]>#is', $content, $raw_matches );
		foreach ( array_slice( $raw_matches[1] ?? array(), 0, 12 ) as $heading ) {
			$heading = self::excerpt( $heading, 160 );
			if ( '' !== $heading ) {
				$headings[] = $heading;
			}
		}
		$content = preg_replace( '#</?(?:p|div|li|h[1-6]|br|section|tr)\b[^>]*>#i', ' ', $content );
		return array(
			'text'     => self::text( $content ),
			'headings' => $headings,
			'partial'  => $partial,
		);
	}

	/**
	 * Bound the evidence sent for a public post and expose extraction limits explicitly.
	 *
	 * @param WP_Post $post Public entry.
	 * @return array<string, mixed>
	 */
	public static function for_post( $post ) {
		$data     = self::extract( $post->post_content );
		$text     = self::excerpt( $data['text'], 3500 );
		$greek    = preg_match_all( '/\p{Greek}/u', $text );
		$latin    = preg_match_all( '/[a-z]/iu', $text );
		$language = $greek > 10 && $greek > $latin ? 'el' : ( $latin > 10 && $latin > $greek ? 'en' : 'undetermined' );
		$kind     = 'product' === $post->post_type ? 'product' : ( 'post' === $post->post_type ? 'article' : 'page' );
		$name     = strtolower( (string) $post->post_title . ' ' . (string) ( $post->post_name ?? '' ) );
		if ( 'page' === $kind ) {
			foreach ( array(
				'policy'    => '/privacy|cookie|policy|απορρήτου|πολιτική/ui',
				'about'     => '/about|σχετικά/ui',
				'portfolio' => '/portfolio|\bwork\b|έργα/ui',
				'contact'   => '/contact|επικοινωνία/ui',
				'service'   => '/service|υπηρεσί/ui',
			) as $candidate => $pattern ) {
				if ( preg_match( $pattern, $name ) ) {
					$kind = $candidate;
					break;
				}
			}
		}
		return array(
			'content_excerpt' => $text,
			'headings'        => $data['headings'],
			'coverage'        => $data['partial'] || $text !== $data['text'] || get_post_meta( $post->ID, '_elementor_data', true ) ? 'partial' : 'static_only',
			'language'        => $language,
			'page_kind'       => $kind,
		);
	}
	/**
	 * Resolve native metadata without executing frontend hooks.
	 *
	 * @param WP_Post $post Public entry.
	 * @param array   $meta Saved metadata context.
	 * @return array
	 */
	public static function resolve_meta( $post, $meta ) {
		if ( empty( $meta['is_native'] ) || ! empty( $meta['unsupported'] ) ) {
			return $meta;
		}

		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		// Like native frontend output, only a Shop used as the static front page uses these settings.
		$is_shop_front = $is_front && class_exists( 'WooCommerce' ) && (int) get_option( 'woocommerce_shop_page_id' ) === (int) $post->ID;
		if ( $is_shop_front && '' === trim( (string) ( $meta['description'] ?? '' ) ) ) {
			$meta['description'] = (string) Argus_Panoptes_Settings::get_option( 'native_home_description' );
		}
		$title = trim( (string) ( $meta['title'] ?? '' ) );
		if ( $is_shop_front && '' === $title ) {
			$title = trim( (string) Argus_Panoptes_Settings::get_option( 'native_home_title' ) );
		}
		if ( '' === $title || Argus_Panoptes_SEO_Integrations::contains_template( $title ) ) {
			$template = class_exists( 'Argus_Panoptes_Site_Settings', false ) ? Argus_Panoptes_Site_Settings::get_title_template( $post->post_type ) : '';
			$title    = '' !== $template ? Argus_Panoptes_Site_Settings::render_title_template( $template, $post->post_title ) : '';
			if ( '' === $title ) {
				// WordPress supplies a document title without a dedicated Argus override.
				$separator = class_exists( 'Argus_Panoptes_Site_Settings', false ) ? Argus_Panoptes_Site_Settings::get_separator() : '-';
				$parts     = $is_front ? array( get_bloginfo( 'name' ), get_bloginfo( 'description' ) ) : array( $post->post_title, get_bloginfo( 'name' ) );
				$title     = implode( ' ' . $separator . ' ', array_filter( $parts ) );
			}
		}
		$meta['title'] = self::text( $title );
		return $meta;
	}
}
