<?php
/**
 * Site-level SEO settings: titles, organization, breadcrumbs, verification, robots.txt and Google tag.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Defaults, strict validation and read helpers for the site-level settings. */
final class Argus_Panoptes_Site_Settings {
	/** Maximum stored robots.txt length. */
	public const ROBOTS_MAX_LENGTH = 5000;

	/** Maximum number of organization profile URLs. */
	public const SAME_AS_LIMIT = 10;

	/**
	 * Default values merged into the plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'title_separator'        => '-',
			'title_templates'        => array(),
			'org_enabled'            => false,
			'org_name'               => '',
			'org_logo_id'            => 0,
			'org_same_as'            => array(),
			'breadcrumbs_enabled'    => false,
			'verify_google'          => '',
			'verify_bing'            => '',
			'robots_enabled'         => false,
			'robots_rules'           => '',
			'gtm_id'                 => '',
			'ga4_id'                 => '',
			'gtag_exclude_admins'    => true,
			'gtag_mode'              => 'output',
			'gtag_consent_confirmed' => false,
			'gtag_consent_mode'      => true,
			'not_found_log_enabled'  => true,
			'author_archives'        => 'auto',
			'taxonomy_indexation'    => array(),
			'description_templates'  => array(),
		);
	}

	/**
	 * Separator choices. Keys are stored, values are output.
	 *
	 * @return array<string, string>
	 */
	public static function get_separator_choices() {
		return array(
			'-'      => '-',
			'ndash'  => '–',
			'mdash'  => '—',
			'pipe'   => '|',
			'middot' => '·',
			'bull'   => '•',
			'raquo'  => '»',
		);
	}

	/**
	 * Return the separator character.
	 *
	 * @return string
	 */
	public static function get_separator() {
		$choices = self::get_separator_choices();
		$key     = (string) Argus_Panoptes_Settings::get_option( 'title_separator' );
		return $choices[ $key ] ?? '-';
	}

	/**
	 * Content keys that accept a title template: viewable post types, term archives and the latest-posts home.
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function get_title_template_targets() {
		$targets = array();
		foreach ( Argus_Panoptes_Settings::get_supported_analysis_post_types() as $post_type ) {
			$object                = get_post_type_object( $post_type );
			$targets[ $post_type ] = $object && isset( $object->labels->singular_name ) ? (string) $object->labels->singular_name : $post_type;
		}
		$targets['_taxonomy']          = __( 'Category, tag and other term archives', 'argus-seo' );
		$targets['_post_type_archive'] = __( 'Post type archives (for example /portfolio/)', 'argus-seo' );
		$targets['_home']              = __( 'Homepage', 'argus-seo' );
		return $targets;
	}

	/**
	 * Archive keys that accept a meta description template.
	 *
	 * @return array<string, string> Key => label.
	 */
	public static function get_description_template_targets() {
		return array(
			'_taxonomy'          => __( 'Category, tag and other term archives', 'argus-seo' ),
			'_post_type_archive' => __( 'Post type archives', 'argus-seo' ),
		);
	}

	/**
	 * Return the saved description template for one target, or an empty string.
	 *
	 * @param string $target Target key.
	 * @return string
	 */
	public static function get_description_template( $target ) {
		$templates = Argus_Panoptes_Settings::get_option( 'description_templates' );
		return is_array( $templates ) && isset( $templates[ $target ] ) ? (string) $templates[ $target ] : '';
	}

	/**
	 * Viewable taxonomies that can be noindexed, keyed by name.
	 *
	 * @return array<string, string> Name => label.
	 */
	public static function get_indexation_taxonomies() {
		$choices = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $object ) {
			if ( is_taxonomy_viewable( $name ) && 'post_format' !== $name ) {
				$choices[ $name ] = isset( $object->labels->name ) ? (string) $object->labels->name : $name;
			}
		}
		return $choices;
	}

	/**
	 * Return the saved template for one target, or an empty string.
	 *
	 * @param string $target Target key.
	 * @return string
	 */
	public static function get_title_template( $target ) {
		$templates = Argus_Panoptes_Settings::get_option( 'title_templates' );
		return is_array( $templates ) && isset( $templates[ $target ] ) ? (string) $templates[ $target ] : '';
	}

	/**
	 * Render a template with plain-text variables. Unknown variables are removed.
	 *
	 * @param string $template    Saved template.
	 * @param string $title       Entry or archive title.
	 * @param int    $page        Current page number.
	 * @param string $description Archive description for {description}.
	 * @return string
	 */
	public static function render_title_template( $template, $title, $page = 1, $description = '' ) {
		$separator = self::get_separator();
		/* translators: %d: page number. */
		$page_text = $page > 1 ? sprintf( __( 'Page %d', 'argus-seo' ), $page ) : '';
		$values    = array(
			'{title}'       => (string) $title,
			'{site}'        => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
			'{tagline}'     => wp_strip_all_tags( (string) get_bloginfo( 'description' ) ),
			'{sep}'         => $separator,
			'{page}'        => $page_text,
			'{description}' => trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $description ) ) ),
		);
		$output    = strtr( (string) $template, $values );
		$output    = (string) preg_replace( '/\{[a-z_]+\}/', '', $output );
		// Collapse separators left dangling by empty variables, e.g. "Title - " or "- - Site".
		$quoted = preg_quote( $separator, '/' );
		$output = (string) preg_replace( '/(\s*' . $quoted . '\s*){2,}/u', ' ' . $separator . ' ', $output );
		$output = (string) preg_replace( '/^\s*' . $quoted . '\s*|\s*' . $quoted . '\s*$/u', '', $output );
		return trim( (string) preg_replace( '/\s+/u', ' ', $output ) );
	}

	/**
	 * Validate a verification token: the content value, or the full pasted meta tag.
	 *
	 * @param mixed $value Raw value.
	 * @return string|false Clean token, '' for empty, false when invalid.
	 */
	public static function sanitize_verification( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/content\s*=\s*["\']([^"\']*)["\']/i', $value, $match ) ) {
			$value = trim( $match[1] );
		}
		return preg_match( '/^[A-Za-z0-9_\-=.+\/]{4,128}$/D', $value ) ? $value : false;
	}

	/**
	 * Validate a GTM container ID.
	 *
	 * @param mixed $value Raw value.
	 * @return string|false
	 */
	public static function sanitize_gtm_id( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = strtoupper( trim( $value ) );
		if ( '' === $value ) {
			return '';
		}
		return preg_match( '/^GTM-[A-Z0-9]{4,12}$/D', $value ) ? $value : false;
	}

	/**
	 * Validate a GA4 Measurement ID.
	 *
	 * @param mixed $value Raw value.
	 * @return string|false
	 */
	public static function sanitize_ga4_id( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = strtoupper( trim( $value ) );
		if ( '' === $value ) {
			return '';
		}
		return preg_match( '/^G-[A-Z0-9]{4,15}$/D', $value ) ? $value : false;
	}

	/**
	 * Keep only recognised robots.txt lines.
	 *
	 * @param mixed $value    Raw textarea value.
	 * @param int   $rejected Number of dropped lines.
	 * @return string
	 */
	public static function sanitize_robots( $value, &$rejected = 0 ) {
		$rejected = 0;
		if ( ! is_string( $value ) ) {
			return '';
		}
		$lines = preg_split( '/\r\n|\r|\n/', $value );
		$clean = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]/', '', (string) $line ) );
			if ( '' === $line ) {
				$clean[] = '';
				continue;
			}
			if ( 0 === strpos( $line, '#' ) || preg_match( '/^(user-agent|disallow|allow|crawl-delay|sitemap|clean-param|host)\s*:\s*[^\s<>"]*$/iD', $line ) ) {
				$clean[] = $line;
				continue;
			}
			++$rejected;
		}
		$text = trim( (string) preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $clean ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::ROBOTS_MAX_LENGTH ) : substr( $text, 0, self::ROBOTS_MAX_LENGTH );
	}

	/**
	 * Keep valid absolute http(s) profile URLs, one per line.
	 *
	 * @param mixed $value Raw textarea value.
	 * @return string[]
	 */
	public static function sanitize_same_as( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}
		$urls = array();
		foreach ( (array) preg_split( '/\s+/', $value ) as $candidate ) {
			$candidate = trim( (string) $candidate );
			if ( '' === $candidate || ! preg_match( '#^https?://#i', $candidate ) ) {
				continue;
			}
			$url = esc_url_raw( $candidate, array( 'http', 'https' ) );
			if ( '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) ) {
				$urls[] = $url;
			}
		}
		return array_slice( array_values( array_unique( $urls ) ), 0, self::SAME_AS_LIMIT );
	}

	/**
	 * Check an image against link preview recommendations (1200×630, at least 600×315, about 1.91:1, under 5 MB, JPEG/PNG/GIF).
	 *
	 * @param int    $width  Width in pixels.
	 * @param int    $height Height in pixels.
	 * @param int    $bytes  File size, 0 when unknown.
	 * @param string $mime   Mime type.
	 * @return string[] Warnings; empty when the image is fine.
	 */
	public static function social_image_warnings( $width, $height, $bytes, $mime ) {
		$warnings = array();
		if ( $width < 600 || $height < 315 ) {
			$warnings[] = __( 'Smaller than 600×315: many networks show a small preview or none.', 'argus-seo' );
		}
		if ( $height > 0 && abs( ( $width / $height ) - 1.91 ) > 0.2 ) {
			$warnings[] = __( 'Not close to 1.91:1, so networks will crop it.', 'argus-seo' );
		}
		if ( $bytes > 5 * MB_IN_BYTES ) {
			$warnings[] = __( 'Larger than 5 MB; some networks skip it.', 'argus-seo' );
		}
		if ( in_array( $mime, array( 'image/webp', 'image/avif' ), true ) ) {
			$warnings[] = __( 'WebP or AVIF is not used for sharing; upload a JPEG or PNG version.', 'argus-seo' );
		}
		return $warnings;
	}

	/**
	 * Apply a submitted site settings section to the options array.
	 *
	 * @param array<string, mixed> $input   Submitted values, already unslashed by the save handler.
	 * @param array<string, mixed> $options Mutable options.
	 * @return string[] Keys of rejected fields, for the admin notice.
	 */
	public static function apply_input( $input, &$options ) {
		$errors = array();
		if ( ! isset( $input['site_settings_present'] ) || '1' !== $input['site_settings_present'] ) {
			return $errors;
		}

		$separator = isset( $input['title_separator'] ) && is_string( $input['title_separator'] ) ? $input['title_separator'] : '';
		if ( isset( self::get_separator_choices()[ $separator ] ) ) {
			$options['title_separator'] = $separator;
		}

		$templates = array();
		$targets   = self::get_title_template_targets();
		if ( isset( $input['title_templates'] ) && is_array( $input['title_templates'] ) ) {
			foreach ( $input['title_templates'] as $target => $template ) {
				$target = is_string( $target ) && isset( $targets[ $target ] ) ? $target : '';
				if ( '' === $target || ! is_string( $template ) ) {
					continue;
				}
				$template = sanitize_text_field( $template );
				$template = function_exists( 'mb_substr' ) ? mb_substr( $template, 0, 200 ) : substr( $template, 0, 200 );
				if ( '' !== $template ) {
					$templates[ $target ] = $template;
				}
			}
		}
		$options['title_templates'] = $templates;

		$description_templates = array();
		$description_targets   = self::get_description_template_targets();
		if ( isset( $input['description_templates'] ) && is_array( $input['description_templates'] ) ) {
			foreach ( $input['description_templates'] as $target => $template ) {
				if ( ! is_string( $target ) || ! isset( $description_targets[ $target ] ) || ! is_string( $template ) ) {
					continue;
				}
				$template = sanitize_text_field( $template );
				$template = function_exists( 'mb_substr' ) ? mb_substr( $template, 0, 300 ) : substr( $template, 0, 300 );
				if ( '' !== $template ) {
					$description_templates[ $target ] = $template;
				}
			}
		}
		$options['description_templates'] = $description_templates;

		if ( isset( $input['author_archives'] ) && in_array( $input['author_archives'], array( 'auto', 'noindex', 'index' ), true ) ) {
			$options['author_archives'] = $input['author_archives'];
		}
		$indexation = array();
		if ( isset( $input['taxonomy_indexation'] ) && is_array( $input['taxonomy_indexation'] ) ) {
			$allowed = self::get_indexation_taxonomies();
			foreach ( $input['taxonomy_indexation'] as $taxonomy => $mode ) {
				// Only noindex is stored; indexing is the default.
				if ( is_string( $taxonomy ) && isset( $allowed[ $taxonomy ] ) && 'noindex' === $mode ) {
					$indexation[ $taxonomy ] = 'noindex';
				}
			}
		}
		$options['taxonomy_indexation'] = $indexation;

		$options['org_enabled']            = isset( $input['org_enabled'] ) && '1' === $input['org_enabled'];
		$options['breadcrumbs_enabled']    = isset( $input['breadcrumbs_enabled'] ) && '1' === $input['breadcrumbs_enabled'];
		$options['robots_enabled']         = isset( $input['robots_enabled'] ) && '1' === $input['robots_enabled'];
		$options['gtag_exclude_admins']    = isset( $input['gtag_exclude_admins'] ) && '1' === $input['gtag_exclude_admins'];
		$options['gtag_consent_confirmed'] = isset( $input['gtag_consent_confirmed'] ) && '1' === $input['gtag_consent_confirmed'];
		$options['gtag_consent_mode']      = isset( $input['gtag_consent_mode'] ) && '1' === $input['gtag_consent_mode'];
		if ( isset( $input['gtag_mode'] ) && in_array( $input['gtag_mode'], array( 'output', 'store' ), true ) ) {
			$options['gtag_mode'] = $input['gtag_mode'];
		}
		$options['not_found_log_enabled'] = isset( $input['not_found_log_enabled'] ) && '1' === $input['not_found_log_enabled'];

		if ( isset( $input['org_name'] ) && is_string( $input['org_name'] ) ) {
			$name                = sanitize_text_field( $input['org_name'] );
			$options['org_name'] = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 200 ) : substr( $name, 0, 200 );
		}
		if ( isset( $input['org_same_as'] ) ) {
			$options['org_same_as'] = self::sanitize_same_as( $input['org_same_as'] );
		}
		if ( isset( $input['org_logo_id'] ) && is_string( $input['org_logo_id'] ) && preg_match( '/^[0-9]+$/D', $input['org_logo_id'] ) ) {
			$logo_id = absint( $input['org_logo_id'] );
			if ( 0 === $logo_id || ( wp_attachment_is_image( $logo_id ) && current_user_can( 'edit_post', $logo_id ) ) ) {
				$options['org_logo_id'] = $logo_id;
			}
		}

		foreach ( array(
			'verify_google' => array( __CLASS__, 'sanitize_verification' ),
			'verify_bing'   => array( __CLASS__, 'sanitize_verification' ),
			'gtm_id'        => array( __CLASS__, 'sanitize_gtm_id' ),
			'ga4_id'        => array( __CLASS__, 'sanitize_ga4_id' ),
		) as $key => $callback ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$value = call_user_func( $callback, $input[ $key ] );
			if ( false === $value ) {
				// Invalid input keeps the previous value instead of silently clearing it.
				$errors[] = $key;
				continue;
			}
			$options[ $key ] = $value;
		}

		if ( isset( $input['robots_rules'] ) ) {
			$rejected                = 0;
			$options['robots_rules'] = self::sanitize_robots( $input['robots_rules'], $rejected );
			if ( $rejected > 0 ) {
				$errors[] = 'robots_rules';
			}
		}

		return $errors;
	}
}
