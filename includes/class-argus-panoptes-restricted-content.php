<?php
/**
 * Removal of member-only sections from otherwise public content.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep restricted sections out of metadata suggestions and AI requests.
 */
final class Argus_Panoptes_Restricted_Content {

	/**
	 * Enclosing shortcodes of common membership plugins.
	 */
	private const SHORTCODES = array(
		'restrict',
		'membership',
		'member',
		'members_access',
		'members_logged_in',
		'members_only',
		'wcm_restrict',
		'mepr-show',
		'mepr-active',
		'pms-restrict',
		'um_loggedin',
		'um_show_content',
		's2If',
		'private',
		'protected',
	);

	/**
	 * Container blocks of common membership plugins.
	 */
	private const BLOCKS = array(
		'pmpro/membership',
		'woocommerce-memberships/member-content',
		'premium-content/container',
		'jetpack/premium-content',
	);

	/**
	 * Remove known restricted sections from stored content, without running shortcodes or blocks.
	 *
	 * @param string $content Stored post content.
	 * @param bool   $strict  Reject malformed restricted containers instead of exposing their text.
	 * @return string
	 */
	public static function remove( $content, $strict = false ) {
		$content = (string) $content;

		/**
		 * Filter the enclosing shortcodes whose content is never suggested or sent to AI.
		 *
		 * @param string[] $shortcodes Shortcode tags.
		 */
		$shortcodes = (array) apply_filters( 'argus_panoptes_restricted_shortcodes', self::SHORTCODES );

		/**
		 * Filter the container blocks whose content is never suggested or sent to AI.
		 *
		 * @param string[] $blocks Block names without the "wp:" prefix.
		 */
		$blocks = (array) apply_filters( 'argus_panoptes_restricted_blocks', self::BLOCKS );

		$content = self::remove_enclosed( $content, '/\[(\/?)(%s)(?=[\s\]\/])[^\]]*\]/i', $shortcodes );

		$content = self::remove_enclosed( $content, '/<!--\s+(\/?)wp:(%s)(?=[\s\/]).*?-->/is', $blocks );
		if ( $strict ) {
			foreach ( array_filter( $shortcodes, 'is_string' ) as $tag ) {
				if ( '' !== $tag && preg_match( '/\[' . preg_quote( $tag, '/' ) . '(?=[\s\]\/])/i', $content ) ) {
					return '';
				}
			}
			foreach ( array_filter( $blocks, 'is_string' ) as $block ) {
				if ( '' !== $block && preg_match( '/<!--\s+wp:' . preg_quote( $block, '/' ) . '(?=[\s\/])/i', $content ) ) {
					return '';
				}
			}
		}
		return $content;
	}

	/**
	 * Remove every section between a listed opening tag and its matching closing tag.
	 *
	 * An opening tag without a closing one encloses nothing, so it removes nothing.
	 *
	 * @param string   $content Content.
	 * @param string   $pattern Tag pattern with a %s placeholder for the names.
	 * @param string[] $names   Tag names.
	 * @return string
	 */
	private static function remove_enclosed( $content, $pattern, $names ) {
		$quoted = array();

		foreach ( array_filter( $names, 'is_string' ) as $name ) {
			if ( '' !== $name ) {
				$quoted[] = preg_quote( $name, '/' );
			}
		}

		if ( empty( $quoted ) ) {
			return $content;
		}

		$found = preg_match_all( str_replace( '%s', implode( '|', $quoted ), $pattern ), $content, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		// Content that cannot be parsed may hold restricted text, so none of it is used.
		if ( false === $found ) {
			return '';
		}

		$open   = array();
		$ranges = array();

		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[2][0] );

			if ( '' === $tag[1][0] ) {
				$open[] = array( $name, $tag[0][1] );
				continue;
			}

			for ( $index = count( $open ) - 1; $index >= 0; $index-- ) {
				if ( $open[ $index ][0] === $name ) {
					$ranges[] = array( $open[ $index ][1], $tag[0][1] + strlen( $tag[0][0] ) );
					$open     = array_slice( $open, 0, $index );
					break;
				}
			}
		}

		// In document order an outer range comes before the ranges inside it.
		usort(
			$ranges,
			static function ( $left, $right ) {
				return $left[0] <=> $right[0];
			}
		);

		$result = '';
		$offset = 0;

		foreach ( $ranges as $range ) {
			if ( $range[0] < $offset ) {
				continue;
			}

			$result .= substr( $content, $offset, $range[0] - $offset ) . ' ';
			$offset  = $range[1];
		}

		return $result . substr( $content, $offset );
	}
}
