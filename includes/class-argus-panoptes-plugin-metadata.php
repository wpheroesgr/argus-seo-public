<?php
/**
 * Plugin metadata helpers for the WordPress Plugins screen.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose version and changelog details inside wp-admin Plugins.
 */
final class Argus_Panoptes_Plugin_Metadata {

	/**
	 * Plugin slug.
	 */
	private const PLUGIN_SLUG = 'argus-seo';

	/**
	 * Register metadata hooks.
	 */
	public function register() {
		add_filter( 'plugin_action_links_' . $this->get_plugin_basename(), array( $this, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_row_meta' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_plugins_screen_assets' ) );
	}

	/**
	 * Add a direct settings link without changing the existing settings route.
	 *
	 * @param string[] $actions Existing plugin actions.
	 * @return string[]
	 */
	public function add_plugin_action_links( $actions ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		$settings_link = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=argus-seo-settings' ) ),
			esc_html__( 'Settings', 'argus-seo' )
		);

		return array_merge( array( 'settings' => $settings_link ), $actions );
	}

	/**
	 * Load ThickBox assets only on the Plugins screen.
	 *
	 * @param string $hook_suffix Current admin hook.
	 */
	public function enqueue_plugins_screen_assets( $hook_suffix ) {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		if ( 'plugins.php' === $hook_suffix ) {
			add_thickbox();
			return;
		}

		if ( 'plugin-install.php' !== $hook_suffix ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only plugin details routing parameter.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only plugin details routing parameter.
		$slug = isset( $_GET['plugin'] ) && is_string( $_GET['plugin'] ) ? sanitize_key( wp_unslash( $_GET['plugin'] ) ) : '';

		if ( 'plugin-information' !== $tab || self::PLUGIN_SLUG !== $slug ) {
			return;
		}

		wp_enqueue_style(
			'argus-seo-plugin-details',
			ARGUS_PANOPTES_URL . 'assets/plugin-details/details.css?branding=2.0.0',
			array(),
			ARGUS_PANOPTES_VERSION
		);
	}

	/**
	 * Add the details link to the plugin row; WordPress already shows the version.
	 *
	 * @param string[]             $plugin_meta Existing plugin row meta.
	 * @param string               $plugin_file Plugin basename.
	 * @param array<string, mixed> $plugin_data Plugin data.
	 * @param string               $status      Plugin status.
	 * @return string[]
	 */
	public function add_plugin_row_meta( $plugin_meta, $plugin_file, $plugin_data, $status ) {
		unset( $plugin_data, $status );

		if ( $this->get_plugin_basename() !== $plugin_file ) {
			return $plugin_meta;
		}

		$plugin_meta['argus-seo-details'] = sprintf(
			'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s">%3$s</a>',
			esc_url( $this->get_plugin_details_url( 'description' ) ),
			esc_attr__( 'View Argus SEO details', 'argus-seo' ),
			esc_html__( 'View details', 'argus-seo' )
		);

		return $plugin_meta;
	}

	/**
	 * Return plugin information for the modal used on the Plugins screen.
	 *
	 * @param false|object|array<string, mixed> $result API result.
	 * @param string                            $action API action.
	 * @param object                            $args   API args.
	 * @return false|object|array<string, mixed>
	 */
	public function filter_plugins_api( $result, $action, $args ) {
		if ( ! is_admin() || ! current_user_can( 'install_plugins' ) || 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || self::PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}

		$metadata = $this->get_metadata();

		return (object) array(
			'name'              => isset( $metadata['name'] ) ? (string) $metadata['name'] : 'Argus SEO',
			'slug'              => self::PLUGIN_SLUG,
			'version'           => isset( $metadata['version'] ) ? (string) $metadata['version'] : '',
			'author'            => sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( isset( $metadata['author_uri'] ) ? (string) $metadata['author_uri'] : 'https://wpheroes.gr/' ),
				esc_html( isset( $metadata['author'] ) ? (string) $metadata['author'] : 'Argus SEO' )
			),
			'homepage'          => isset( $metadata['plugin_uri'] ) ? (string) $metadata['plugin_uri'] : 'https://wpheroes.gr/plugins/argus-seo/',
			'short_description' => isset( $metadata['summary'] ) ? (string) $metadata['summary'] : '',
			'requires'          => isset( $metadata['requires'] ) ? (string) $metadata['requires'] : '',
			'tested'            => isset( $metadata['tested'] ) ? (string) $metadata['tested'] : '',
			'requires_php'      => isset( $metadata['requires_php'] ) ? (string) $metadata['requires_php'] : '',
			'last_updated'      => isset( $metadata['last_updated'] ) ? (string) $metadata['last_updated'] : gmdate( 'Y-m-d' ),
			'sections'          => isset( $metadata['sections'] ) && is_array( $metadata['sections'] ) ? $metadata['sections'] : array(),
			'banners'           => array(
				'low'  => ARGUS_PANOPTES_URL . 'assets/plugin-details/banner-772x250.png?ver=2.0.0-branding',
				'high' => ARGUS_PANOPTES_URL . 'assets/plugin-details/banner-1544x500.png?ver=2.0.0-branding',
			),
			'icons'             => array(
				'1x' => ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-128x128.png?ver=2.0.0-branding',
				'2x' => ARGUS_PANOPTES_URL . 'assets/plugin-details/icon-256x256.png?ver=2.0.0-branding',
			),
			'download_link'     => false,
			'external'          => true,
		);
	}

	/**
	 * Return the plugin details modal URL.
	 *
	 * @param string $section Plugin modal section.
	 * @return string
	 */
	private function get_plugin_details_url( $section ) {
		return self_admin_url(
			'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( self::PLUGIN_SLUG ) . '&section=' . rawurlencode( $section ) . '&TB_iframe=true&width=600&height=550'
		);
	}

	/**
	 * Return the plugin basename used by WordPress.
	 *
	 * @return string
	 */
	private function get_plugin_basename() {
		return plugin_basename( ARGUS_PANOPTES_PATH . 'argus-seo.php' );
	}

	/**
	 * Return generated plugin metadata from disk.
	 *
	 * @return array<string, mixed>
	 */
	private function get_metadata() {
		$metadata_path = ARGUS_PANOPTES_PATH . 'metadata/plugin-info.json';

		if ( ! file_exists( $metadata_path ) ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads local generated plugin metadata bundled with the plugin.
		$decoded = json_decode( (string) file_get_contents( $metadata_path ), true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
