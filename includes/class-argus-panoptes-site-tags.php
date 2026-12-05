<?php
/**
 * Search engine verification, Google tag and virtual robots.txt output.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Output only what the admin explicitly configured. Nothing is printed without a saved value. */
final class Argus_Panoptes_Site_Tags {
	/** Transient with the Google loaders other plugins printed on the last checked page. */
	public const DETECTED_TAGS = 'argus_panoptes_other_google_tags';

	/**
	 * Tag selected for this request, decided once at the start of wp_head.
	 *
	 * @var array{type: string, id: string}|null
	 */
	private $pending_tag = null;

	/** Register frontend hooks. */
	public function register() {
		add_action( 'wp_head', array( $this, 'output_verification' ), 1 );
		// The Google tag is printed after every other head output, so tags loaded by other plugins can be seen first.
		add_action( 'wp_head', array( $this, 'start_head_capture' ), -10000 );
		add_action( 'wp_head', array( $this, 'finish_head_capture' ), 10000 );
		add_action( 'wp_body_open', array( $this, 'output_google_tag_body' ), 1 );
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 20, 2 );
	}

	/** Verification tags belong on the homepage only. */
	public function output_verification() {
		if ( ! is_front_page() || is_paged() || ! self::is_frontend_page_request() ) {
			return;
		}
		$tags = array(
			'google-site-verification' => (string) Argus_Panoptes_Settings::get_option( 'verify_google' ),
			'msvalidate.01'            => (string) Argus_Panoptes_Settings::get_option( 'verify_bing' ),
		);
		foreach ( $tags as $name => $value ) {
			if ( '' !== $value && false !== Argus_Panoptes_Site_Settings::sanitize_verification( $value ) ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . '" />' . "\n";
			}
		}
	}

	/**
	 * Supported consent plugins that are active, keyed by slug.
	 *
	 * @return array<string, string> Slug => name.
	 */
	public static function get_consent_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$found = array();
		foreach ( $active as $plugin ) {
			if ( 0 === strpos( (string) $plugin, 'faz-cookie-manager/' ) ) {
				$found['faz'] = 'FAZ Cookie Manager';
			}
		}
		// FAZ can also be loaded from another folder name; its own code identifies it.
		if ( class_exists( 'FazCookie\\Includes\\Google_Tag' ) || defined( 'FAZ_VERSION' ) ) {
			$found['faz'] = 'FAZ Cookie Manager';
		}
		/**
		 * Filter the detected consent plugins. Return slug => name pairs.
		 *
		 * @param array $found Detected consent plugins.
		 */
		return (array) apply_filters( 'argus_seo_consent_plugins', $found );
	}

	/**
	 * How consent is handled for the Google tag right now.
	 *
	 * @return array{state: string, plugin: string} State is 'plugin', 'confirmed' or 'missing'.
	 */
	public static function get_consent_state() {
		$plugins = self::get_consent_plugins();
		if ( $plugins ) {
			return array(
				'state'  => 'plugin',
				'plugin' => (string) reset( $plugins ),
			);
		}
		return array(
			'state'  => Argus_Panoptes_Settings::get_option( 'gtag_consent_confirmed' ) ? 'confirmed' : 'missing',
			'plugin' => '',
		);
	}

	/**
	 * Return the configured tag, or an empty type when nothing may load on this request.
	 *
	 * @return array{type: string, id: string}
	 */
	public static function get_active_tag() {
		$none = array(
			'type' => '',
			'id'   => '',
		);
		$gtm  = (string) Argus_Panoptes_Settings::get_option( 'gtm_id' );
		$ga4  = (string) Argus_Panoptes_Settings::get_option( 'ga4_id' );
		$gtm  = false !== Argus_Panoptes_Site_Settings::sanitize_gtm_id( $gtm ) ? $gtm : '';
		$ga4  = false !== Argus_Panoptes_Site_Settings::sanitize_ga4_id( $ga4 ) ? $ga4 : '';
		if ( '' === $gtm && '' === $ga4 ) {
			return $none;
		}
		// Store-only mode keeps the IDs in Argus while another plugin loads the tag.
		if ( 'store' === Argus_Panoptes_Settings::get_option( 'gtag_mode' ) ) {
			return $none;
		}
		if ( ! self::is_frontend_page_request() || is_customize_preview() ) {
			return $none;
		}
		if ( Argus_Panoptes_Settings::get_option( 'gtag_exclude_admins' ) && is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return $none;
		}
		// Without a consent plugin the owner must confirm that consent is handled another way.
		if ( 'missing' === self::get_consent_state()['state'] ) {
			return $none;
		}
		$type = '' !== $gtm ? 'gtm' : 'ga4';
		/**
		 * Consent gate: return false until the visitor allowed analytics cookies.
		 *
		 * @param bool   $allowed Whether the tag may load. Default true.
		 * @param string $type    'gtm' or 'ga4'.
		 */
		if ( ! apply_filters( 'argus_seo_google_tag_allowed', true, $type ) ) {
			return $none;
		}
		// GTM wins when both are set, so a page never counts twice.
		return array(
			'type' => $type,
			'id'   => '' !== $gtm ? $gtm : $ga4,
		);
	}

	/** Decide the tag and buffer the rest of the head so other Google loaders can be seen. */
	public function start_head_capture() {
		$this->pending_tag = self::get_active_tag();
		if ( '' !== $this->pending_tag['type'] ) {
			ob_start();
		}
	}

	/** Print the buffered head, then the Argus tag unless the same ID is already loaded. */
	public function finish_head_capture() {
		$tag = $this->pending_tag;
		if ( ! is_array( $tag ) || '' === $tag['type'] ) {
			return;
		}
		$head = (string) ob_get_clean();
		echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Head markup printed by WordPress and other plugins, passed through unchanged.
		$others = self::find_google_ids( $head );
		if ( is_front_page() ) {
			set_transient( self::DETECTED_TAGS, $others, DAY_IN_SECONDS );
		}
		if ( in_array( $tag['id'], $others, true ) ) {
			// Another plugin (for example a consent manager) already loads this container or property.
			echo '<!-- Argus SEO: ' . esc_html( $tag['id'] ) . " is already loaded by another plugin, so Argus does not load it again. -->\n";
			$this->pending_tag = array(
				'type' => '',
				'id'   => '',
			);
			return;
		}
		$this->print_tag( $tag );
	}

	/**
	 * Google tag IDs that markup loads or configures, gated or not.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	public static function find_google_ids( $html ) {
		$ids = array();
		if ( preg_match_all( '/GTM-[A-Z0-9]{4,12}\b/', $html, $gtm ) ) {
			$ids = array_merge( $ids, $gtm[0] );
		}
		if ( preg_match_all( '/(?:gtag\/js\?id=|[\'"]config[\'"]\s*,\s*[\'"])(G-[A-Z0-9]{4,15})\b/', $html, $ga4 ) ) {
			$ids = array_merge( $ids, $ga4[1] );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Print the official GTM or gtag.js snippet, gated by the consent plugin when one is active.
	 *
	 * @param array{type: string, id: string} $tag Active tag.
	 */
	private function print_tag( $tag ) {
		$consent = self::get_consent_state();
		$id      = wp_json_encode( $tag['id'] );
		echo "<!-- Argus SEO: Google tag -->\n";
		// Consent Mode v2 defaults run before the tag. FAZ sets its own defaults, so Argus stays out of its way.
		if ( 'faz' !== self::consent_plugin_slug() && Argus_Panoptes_Settings::get_option( 'gtag_consent_mode' ) ) {
			echo '<script' . $this->script_attributes( $tag['type'], false, false ) . ">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',wait_for_update:500});</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in script_attributes(); fixed script.
		}
		$attributes = $this->script_attributes( $tag['type'], true, true );
		// Both loaders are inline, so a consent manager can release them like its own blocked scripts.
		$guard = 'if(document.querySelector(\'script[src*="googletagmanager.com/"][src*="\'+i+\'"]\'))return;';
		if ( 'gtm' === $tag['type'] ) {
			echo '<script' . $attributes . '>(function(w,d,s,l,i){' . $guard . "w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . $id . ");</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes are escaped in script_attributes(); the ID is format-validated and JSON encoded.
			return;
		}
		echo '<script' . $attributes . '>(function(w,d,i){' . $guard . "var j=d.createElement('script');j.async=true;j.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(i);d.head.appendChild(j);w.dataLayer=w.dataLayer||[];w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};w.gtag('js',new Date());w.gtag('config',i);})(window,document," . $id . ");</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes are escaped in script_attributes(); the ID is format-validated and JSON encoded.
	}

	/**
	 * Slug of the first active consent plugin, or ''.
	 *
	 * @return string
	 */
	private static function consent_plugin_slug() {
		$plugins = self::get_consent_plugins();
		return $plugins ? (string) key( $plugins ) : '';
	}

	/** Print the GTM noscript fallback, only when no consent manager has to approve it first. */
	public function output_google_tag_body() {
		$tag = is_array( $this->pending_tag ) ? $this->pending_tag : self::get_active_tag();
		if ( 'gtm' !== $tag['type'] || 'plugin' === self::get_consent_state()['state'] ) {
			return;
		}
		echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . rawurlencode( $tag['id'] ) ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	}

	/**
	 * Build escaped script attributes. Consent managers get their blocking attributes automatically.
	 *
	 * @param string $type         'gtm' or 'ga4'.
	 * @param bool   $include_type Whether a type attribute may be added.
	 * @param bool   $gated        Whether the script waits for analytics consent.
	 * @return string
	 */
	private function script_attributes( $type, $include_type = true, $gated = true ) {
		$attributes = array();
		if ( $gated && 'faz' === self::consent_plugin_slug() ) {
			// FAZ Cookie Manager runs text/plain scripts of a category once the visitor accepts it.
			// The data-no-* flags stop caching and optimisation plugins (LiteSpeed, Autoptimize,
			// Cloudflare Rocket Loader) from deferring or rewriting the held script.
			$attributes = array(
				'type'              => 'text/plain',
				'data-faz-category' => 'analytics',
				'data-faz-service'  => 'gtm' === $type ? 'google-tag-manager' : 'google-analytics',
				'data-no-defer'     => '1',
				'data-no-optimize'  => '1',
				'data-no-minify'    => '1',
				'data-noptimize'    => '1',
				'data-ao-skip'      => '1',
				'data-cfasync'      => 'false',
			);
		}
		/**
		 * Filter attributes of the Google tag script elements, e.g. array( 'type' => 'text/plain', 'data-category' => 'analytics' ).
		 *
		 * @param array  $attributes Attribute map, already holding a detected consent plugin's attributes.
		 * @param string $type       'gtm' or 'ga4'.
		 */
		$attributes = $gated ? apply_filters( 'argus_seo_google_tag_script_attributes', $attributes, $type ) : array();
		$output     = '';
		foreach ( (array) $attributes as $name => $value ) {
			$name = strtolower( (string) $name );
			if ( ! preg_match( '/^(type|id|nonce|data-[a-z0-9_-]+)$/', $name ) || ( 'type' === $name && ! $include_type ) || ! is_scalar( $value ) ) {
				continue;
			}
			$output .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}
		return $output;
	}

	/**
	 * Public HTML page requests only: no admin, REST, feeds, previews, embeds or robots.txt.
	 *
	 * @return bool
	 */
	public static function is_frontend_page_request() {
		return ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! wp_doing_ajax() && ! is_feed() && ! is_preview()
			&& ! is_embed() && ! is_robots() && ! is_trackback();
	}

	/**
	 * Replace the virtual robots.txt with the saved rules and keep a sitemap line.
	 *
	 * WordPress only uses this filter when no physical robots.txt file exists. While search
	 * engines are discouraged, the WordPress default output is left unchanged.
	 *
	 * @param string $output Current output.
	 * @param string $is_public Value of the blog_public option.
	 * @return string
	 */
	public function filter_robots_txt( $output, $is_public ) {
		if ( ! Argus_Panoptes_Settings::get_option( 'robots_enabled' ) || '0' === (string) $is_public ) {
			return $output;
		}
		$rules = trim( (string) Argus_Panoptes_Settings::get_option( 'robots_rules' ) );
		if ( '' === $rules ) {
			$rules = trim( (string) $output );
		}
		$sitemap = self::get_core_sitemap_url();
		if ( '' !== $sitemap && false === stripos( $rules, $sitemap ) ) {
			$rules .= "\n\nSitemap: " . $sitemap;
		}
		return $rules . "\n";
	}

	/**
	 * Return the WordPress core sitemap index URL, or '' when core sitemaps are disabled.
	 *
	 * @return string
	 */
	public static function get_core_sitemap_url() {
		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return '';
		}
		$server = wp_sitemaps_get_server();
		if ( ! $server || ! $server->sitemaps_enabled() ) {
			return '';
		}
		$url = get_sitemap_url( 'index' );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Whether a physical robots.txt file shadows the virtual one.
	 *
	 * @return bool
	 */
	public static function has_physical_robots_file() {
		return file_exists( trailingslashit( ABSPATH ) . 'robots.txt' );
	}

	/**
	 * Local detection of other analytics owners, for the Debug and Settings screens.
	 *
	 * @return string[] Human-readable names.
	 */
	public static function detect_other_analytics() {
		$found = array();
		if ( defined( 'GOOGLESITEKIT_VERSION' ) ) {
			$found[] = 'Site Kit by Google';
		}
		if ( defined( 'MONSTERINSIGHTS_VERSION' ) || function_exists( 'MonsterInsights' ) ) {
			$found[] = 'MonsterInsights';
		}
		if ( defined( 'EXACTMETRICS_VERSION' ) ) {
			$found[] = 'ExactMetrics';
		}
		if ( defined( 'GTM4WP_VERSION' ) ) {
			$found[] = 'GTM4WP';
		}
		if ( function_exists( 'ga_google_analytics_init' ) || defined( 'GAP_VERSION' ) ) {
			$found[] = 'GA Google Analytics';
		}
		return $found;
	}

	/**
	 * Count Google tag loaders in the public homepage source with one loopback request.
	 *
	 * @return array{ok: bool, gtm: int, gtag: int}
	 */
	public static function scan_homepage_tags() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 5,
				'redirection' => 2,
				'sslverify'   => false,
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'ok'   => false,
				'gtm'  => 0,
				'gtag' => 0,
			);
		}
		$body = (string) wp_remote_retrieve_body( $response );
		return array(
			'ok'   => true,
			'gtm'  => substr_count( $body, 'googletagmanager.com/gtm.js' ),
			'gtag' => substr_count( $body, 'googletagmanager.com/gtag/js' ),
		);
	}
}
