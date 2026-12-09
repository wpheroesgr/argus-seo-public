<?php
/**
 * Explicit native SEO controls. Dormant values survive assistant transitions.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Native-only editor controls; never writes another provider's metadata. */
final class Argus_Panoptes_Native_Controls {
	private const NONCE  = 'argus_panoptes_native_controls';
	private const PREFIX = '_argus_panoptes_native_';

	/** Post meta key shared with the native schema renderer. */
	public const CUSTOM_JSON_LD_META = self::PREFIX . 'custom_json_ld';

	/** Register editor hooks after public taxonomies are available. */
	public function register() {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_boxes' ) );
		add_action( 'save_post', array( $this, 'save_post' ), 1000, 2 );
		add_action( 'init', array( $this, 'register_terms' ), 100 );
	}

	/** Show a fixed validation notice without echoing submitted URLs. */
	public function render_notice() {
		$key    = 'argus_native_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( 'partial_save' === $notice ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Some Argus native SEO controls could not be verified after saving. Reload this editor and review the stored values before retrying. Other changes may have been saved.', 'argus-seo' ) . '</p></div>';
		} elseif ( 'invalid_fields' === $notice ) {
			delete_transient( $key );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Argus native SEO controls were not saved because a field was invalid. Use a same-site canonical URL without fragments or credentials. Previous native control values were preserved.', 'argus-seo' ) . '</p></div>';
		}
	}

	/** Add a separate box without changing existing suggestion forms. */
	public function add_boxes() {
		if ( ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return;
		}
		$seo = new Argus_Panoptes_SEO_Integrations();
		foreach ( $seo->get_supported_post_types() as $type ) {
			add_meta_box( 'argus-native-controls', __( 'Argus native SEO', 'argus-seo' ), array( $this, 'render_post' ), $type, 'normal', 'default' );
		}
	}

	/** Register supported taxonomy edit controls, not bulk or quick-edit fields. */
	public function register_terms() {
		$seo = new Argus_Panoptes_SEO_Integrations();
		foreach ( $seo->get_supported_taxonomies() as $taxonomy ) {
			add_action( $taxonomy . '_edit_form_fields', array( $this, 'render_term' ) );
			add_action( 'edited_' . $taxonomy, array( $this, 'save_term' ) );
		}
	}

	/**
	 * Render post controls.
	 *
	 * @param WP_Post $post Current editor object.
	 */
	public function render_post( $post ) {
		if ( $post instanceof WP_Post && current_user_can( 'edit_post', $post->ID ) && Argus_Panoptes_SEO_Mode::is_native() ) {
			$this->render_fields( $post->ID, false );
		}
	}

	/**
	 * Render taxonomy controls.
	 *
	 * @param WP_Term $term Current taxonomy editor object.
	 */
	public function render_term( $term ) {
		if ( ! $term instanceof WP_Term || ! current_user_can( 'edit_term', $term->term_id ) || ! Argus_Panoptes_SEO_Mode::is_native() ) {
			return;
		}
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Argus native SEO', 'argus-seo' ) . '</th><td>';
		$this->render_fields( $term->term_id, true );
		echo '</td></tr>';
	}

	/**
	 * Render only owned fields; all values are escaped at their output context.
	 *
	 * @param int  $id Object ID.
	 * @param bool $term Whether this is a taxonomy term.
	 */
	private function render_fields( $id, $term ) {
		$get = $term ? 'get_term_meta' : 'get_post_meta';
		wp_nonce_field( self::NONCE . ':' . ( $term ? 'term:' : 'post:' ) . $id, 'argus_native_nonce' );
		echo '<input type="hidden" name="argus_native_present" value="1" />';
		echo '<p>' . esc_html__( 'These controls belong to Argus only while no other SEO owner is active. They remain saved but inactive in assistant mode.', 'argus-seo' ) . '</p>';
		echo '<p><label for="argus-native-canonical"><strong>' . esc_html__( 'Canonical URL', 'argus-seo' ) . '</strong></label><br />';
		echo '<input type="url" class="widefat" id="argus-native-canonical" name="argus_native[canonical]" value="' . esc_attr( $get( $id, self::PREFIX . 'canonical', true ) ) . '" aria-describedby="argus-native-canonical-help" /></p>';
		echo '<p class="description" id="argus-native-canonical-help">' . esc_html__( 'Leave blank to use WordPress canonical URLs and pagination. Overrides must be absolute URLs on this site, without fragments or credentials. External-domain canonicals are not supported by this release. Any custom canonical removes this source item from the core sitemap, including a self-canonical override; clear the override to restore default inclusion.', 'argus-seo' ) . '</p>';
		$labels = array(
			'noindex'         => __( 'Ask search engines not to index this item', 'argus-seo' ),
			'nofollow'        => __( 'Ask search engines not to follow links on this item', 'argus-seo' ),
			'sitemap_exclude' => __( 'Exclude this item from the XML sitemap', 'argus-seo' ),
		);
		foreach ( $labels as $key => $label ) {
			echo '<p><label><input type="checkbox" name="argus_native[' . esc_attr( $key ) . ']" value="1" ' . checked( '1', (string) $get( $id, self::PREFIX . $key, true ), false ) . ' /> ' . esc_html( $label ) . '</label></p>';
		}
		echo '<p class="description">' . esc_html__( 'Noindex also removes this item from the sitemap. Sitemap exclusion alone does not prevent indexing. Existing WordPress privacy and noindex rules are never weakened.', 'argus-seo' ) . '</p>';
		if ( ! $term ) {
			$this->render_custom_json_ld( $id );
		}
	}

	/**
	 * Render the post-only field and any validation error from its last save.
	 *
	 * @param int $id Post ID.
	 */
	private function render_custom_json_ld( $id ) {
		$notice_key    = $this->custom_json_ld_notice_key( $id );
		$invalid       = (bool) get_transient( $notice_key );
		$error_message = __( 'Enter valid JSON with an object or array at the top level, or leave this field empty.', 'argus-seo' );
		if ( $invalid ) {
			delete_transient( $notice_key );
		}

		echo '<p><label for="argus-native-custom-json-ld"><strong>' . esc_html__( 'Custom structured data (JSON-LD)', 'argus-seo' ) . '</strong></label></p>';
		echo '<textarea class="widefat code" id="argus-native-custom-json-ld" name="argus_native[custom_json_ld]" rows="8" spellcheck="false" aria-describedby="argus-native-custom-json-ld-help argus-native-custom-json-ld-error" aria-invalid="' . esc_attr( $invalid ? 'true' : 'false' ) . '">' . esc_textarea( get_post_meta( $id, self::CUSTOM_JSON_LD_META, true ) ) . '</textarea>';
		echo '<p class="description" id="argus-native-custom-json-ld-help">' . esc_html__( 'Paste the JSON only, without script tags. It is added to the schema for this entry when native schema output is enabled. Clear the field to remove it.', 'argus-seo' ) . '</p>';
		echo '<p id="argus-native-custom-json-ld-error" class="notice notice-error inline" aria-live="polite" data-message="' . esc_attr( $error_message ) . '"' . ( $invalid ? '' : ' hidden' ) . '>' . esc_html( $invalid ? $error_message : '' ) . '</p>';
	}

	/**
	 * Build a validation notice key scoped to the current editor and post.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function custom_json_ld_notice_key( $id ) {
		return 'argus_native_notice_json_ld_' . get_current_user_id() . '_' . $id;
	}

	/**
	 * Validate JSON-LD input without changing the saved JSON document.
	 *
	 * @param mixed $value Unslashed JSON source.
	 * @return string|false JSON object or array, empty reset, or invalid input.
	 */
	public static function sanitize_custom_json_ld( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}

		$value = trim( $value, " \t\r\n" );
		if ( '' === $value ) {
			return '';
		}
		if ( '{' !== $value[0] && '[' !== $value[0] ) {
			return false;
		}

		json_decode( $value );
		return JSON_ERROR_NONE === json_last_error() ? $value : false;
	}

	/**
	 * Validate without modifying the existing value on malformed input.
	 *
	 * @param mixed $value Submitted canonical URL.
	 * @return string|false Valid URL, empty reset, or invalid.
	 */
	public static function sanitize_canonical( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $value ) ) {
			return false;
		}
		$url  = wp_parse_url( $value );
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $url ) || ! is_array( $home ) || empty( $url['host'] ) || empty( $home['host'] )
			|| ! in_array( $url['scheme'] ?? '', array( 'http', 'https' ), true )
			|| ( $url['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' )
			|| strtolower( $url['host'] ) !== strtolower( $home['host'] )
			|| isset( $url['user'] ) || isset( $url['pass'] ) || isset( $url['fragment'] )
			|| (int) ( $url['port'] ?? ( 'https' === $url['scheme'] ? 443 : 80 ) ) !== (int) ( $home['port'] ?? ( 'https' === $home['scheme'] ? 443 : 80 ) ) ) {
			return false;
		}
		$clean = esc_url_raw( $value, array( 'http', 'https' ) );
		return '' !== $clean ? $clean : false;
	}

	/**
	 * Validate form scope independently of the existing title/description form.
	 *
	 * @param int  $id Object ID.
	 * @param bool $term Term form flag.
	 * @return bool
	 */
	private function authorized( $id, $term ) {
		return Argus_Panoptes_SEO_Mode::is_native()
			&& isset( $_POST['argus_native_present'], $_POST['argus_native_nonce'], $_POST['argus_native'] )
			&& '1' === $_POST['argus_native_present'] && is_array( $_POST['argus_native'] )
			&& is_string( $_POST['argus_native_nonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['argus_native_nonce'] ) ), self::NONCE . ':' . ( $term ? 'term:' : 'post:' ) . $id )
			&& current_user_can( $term ? 'edit_term' : 'edit_post', $id );
	}

	/**
	 * Save explicit post controls.
	 *
	 * @param int     $id Post ID.
	 * @param WP_Post $post Current post.
	 */
	public function save_post( $id, $post ) {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! $this->authorized( $id, false ) ) {
			return;
		}
		$seo = new Argus_Panoptes_SEO_Integrations();
		if ( in_array( $post->post_type, $seo->get_supported_post_types(), true ) ) {
			$this->persist( $id, false );
		}
	}

	/**
	 * Save explicit taxonomy controls.
	 *
	 * @param int $id Term ID.
	 */
	public function save_term( $id ) {
		$term = get_term( $id );
		$seo  = new Argus_Panoptes_SEO_Integrations();
		if ( $term instanceof WP_Term && $seo->is_supported_taxonomy( $term->taxonomy ) && $this->authorized( $id, true ) ) {
			$this->persist( $id, true );
		}
	}

	/**
	 * Persist owned fields after nonce/capability/mode validation.
	 *
	 * @param int  $id Object ID.
	 * @param bool $term Term form flag.
	 */
	private function persist( $id, $term ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorized() verifies the object-specific nonce and capability before this private method.
		$data    = wp_unslash( $_POST['argus_native'] );
		$json_ld = ! $term && isset( $data['custom_json_ld'] ) ? self::sanitize_custom_json_ld( $data['custom_json_ld'] ) : null;
		$invalid = isset( $data['canonical'] ) && false === self::sanitize_canonical( $data['canonical'] );
		foreach ( array( 'noindex', 'nofollow', 'sitemap_exclude' ) as $key ) {
			$invalid = $invalid || ( isset( $data[ $key ] ) && ! in_array( $data[ $key ], array( '0', '1' ), true ) );
		}
		if ( $invalid || false === $json_ld ) {
			if ( $invalid ) {
				set_transient( 'argus_native_notice_' . get_current_user_id(), 'invalid_fields', 60 );
			}
			if ( false === $json_ld ) {
				set_transient( $this->custom_json_ld_notice_key( $id ), true, 60 );
			}
			return;
		}
		global $wpdb;
		$failed   = false;
		$expected = array();
		$update   = $term ? 'update_term_meta' : 'update_post_meta';
		$delete   = $term ? 'delete_term_meta' : 'delete_post_meta';
		if ( isset( $data['canonical'] ) ) {
			$value                 = self::sanitize_canonical( $data['canonical'] );
			$expected['canonical'] = $value;
			if ( false !== $value ) {
				if ( '' === $value ) {
					$delete( $id, self::PREFIX . 'canonical' );
					$failed = $failed || ! empty( $wpdb->last_error );
				} else {
					$update( $id, self::PREFIX . 'canonical', $value );
					$failed = $failed || ! empty( $wpdb->last_error );
				}
			}
		}
		foreach ( array( 'noindex', 'nofollow', 'sitemap_exclude' ) as $key ) {
			$expected[ $key ] = isset( $data[ $key ] ) && '1' === $data[ $key ] ? '1' : '';
			if ( isset( $data[ $key ] ) && '1' === $data[ $key ] ) {
				$update( $id, self::PREFIX . $key, '1' );
				$failed = $failed || ! empty( $wpdb->last_error );
			} elseif ( ! isset( $data[ $key ] ) || '0' === $data[ $key ] ) {
				$delete( $id, self::PREFIX . $key );
				$failed = $failed || ! empty( $wpdb->last_error );
			}
		}
		if ( null !== $json_ld ) {
			$expected['custom_json_ld'] = $json_ld;
			if ( '' === $json_ld ) {
				delete_post_meta( $id, self::CUSTOM_JSON_LD_META );
			} else {
				update_post_meta( $id, self::CUSTOM_JSON_LD_META, wp_slash( $json_ld ) );
			}
			$failed = $failed || ! empty( $wpdb->last_error );
			delete_transient( $this->custom_json_ld_notice_key( $id ) );
		}
		wp_cache_delete( $id, $term ? 'term_meta' : 'post_meta' );
		$get = $term ? 'get_term_meta' : 'get_post_meta';
		foreach ( $expected as $key => $value ) {
			$actual = $get( $id, self::PREFIX . $key, true );
			$failed = $failed || ! empty( $wpdb->last_error ) || $actual !== $value;
		}
		if ( $failed ) {
			set_transient( 'argus_native_notice_' . get_current_user_id(), 'partial_save', 60 );
		}
		if ( $term ) {
			clean_term_cache( $id );
			/** Allow external page caches to invalidate the affected term archive. */
			do_action( 'argus_panoptes_after_native_term_update', $id );
		} else {
			( new Argus_Panoptes_Cache_Compatibility() )->purge_post( $id );
		}
	}
}
