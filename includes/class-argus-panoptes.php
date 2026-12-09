<?php
/**
 * Main plugin class.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstrap the plugin admin experience.
 */
final class Argus_Panoptes {

	/**
	 * Singleton instance.
	 *
	 * @var Argus_Panoptes|null
	 */
	private static $instance = null;

	/**
	 * Site analysis service.
	 *
	 * @var Argus_Panoptes_Site_Analyzer
	 */
	private $site_analyzer;

	/**
	 * Settings service.
	 *
	 * @var Argus_Panoptes_Settings
	 */
	private $settings;

	/**
	 * AI connection service.
	 *
	 * @var Argus_Panoptes_AI_Connections
	 */
	private $ai_connections;

	/**
	 * SEO integration service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Editor metadata panel service.
	 *
	 * @var Argus_Panoptes_Meta_Panel
	 */
	private $meta_panel;

	/**
	 * Product category term panel service.
	 *
	 * @var Argus_Panoptes_Term_Panel
	 */
	private $term_panel;

	/**
	 * Cache compatibility service.
	 *
	 * @var Argus_Panoptes_Cache_Compatibility
	 */
	private $cache_compatibility;

	/**
	 * Suggestions center service.
	 *
	 * @var Argus_Panoptes_Suggestions_Center
	 */
	private $suggestions_center;

	/**
	 * Scan history service.
	 *
	 * @var Argus_Panoptes_Scan_History
	 */
	private $scan_history;

	/**
	 * Logs service.
	 *
	 * @var Argus_Panoptes_Logs
	 */
	private $logs;

	/**
	 * Debug service.
	 *
	 * @var Argus_Panoptes_Debug
	 */
	private $debug;

	/**
	 * WordPress dashboard widget service.
	 *
	 * @var Argus_Panoptes_Dashboard_Widget
	 */
	private $dashboard_widget;

	/**
	 * Plugin metadata service.
	 *
	 * @var Argus_Panoptes_Plugin_Metadata
	 */
	private $plugin_metadata;

	/**
	 * Scheduled scan service.
	 *
	 * @var Argus_Panoptes_Scheduler
	 */
	private $scheduler;

	/**
	 * Redirect manager.
	 *
	 * @var Argus_Panoptes_Redirects
	 */
	private $redirects;

	/**
	 * Bulk metadata editor.
	 *
	 * @var Argus_Panoptes_Bulk_Editor
	 */
	private $bulk_editor;

	/**
	 * Get the shared plugin instance.
	 *
	 * @return Argus_Panoptes
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register WordPress hooks.
	 */
	private function __construct() {
		$this->ai_connections      = new Argus_Panoptes_AI_Connections();
		$this->cache_compatibility = new Argus_Panoptes_Cache_Compatibility();
		$this->seo_integrations    = new Argus_Panoptes_SEO_Integrations();
		$this->settings            = new Argus_Panoptes_Settings( $this->seo_integrations );
		$this->site_analyzer       = new Argus_Panoptes_Site_Analyzer( $this->seo_integrations );
		$this->meta_panel          = new Argus_Panoptes_Meta_Panel( $this->site_analyzer, $this->seo_integrations, $this->cache_compatibility );
		$this->term_panel          = new Argus_Panoptes_Term_Panel( $this->site_analyzer, $this->seo_integrations );
		$this->suggestions_center  = new Argus_Panoptes_Suggestions_Center( $this->seo_integrations, $this->cache_compatibility );
		$this->scan_history        = new Argus_Panoptes_Scan_History( $this->site_analyzer );
		$this->logs                = new Argus_Panoptes_Logs();
		$this->debug               = new Argus_Panoptes_Debug( $this->site_analyzer, $this->seo_integrations );
		$this->dashboard_widget    = new Argus_Panoptes_Dashboard_Widget( $this->seo_integrations, $this->site_analyzer );
		$this->plugin_metadata     = new Argus_Panoptes_Plugin_Metadata();
		$this->scheduler           = new Argus_Panoptes_Scheduler( $this->site_analyzer );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 100 );
		add_action( 'all_admin_notices', array( $this, 'render_stoa_local_navigation' ) );
		add_filter( 'parent_file', array( $this, 'highlight_stoa_parent' ), 999 );
		add_filter( 'submenu_file', array( $this, 'highlight_stoa_submenu' ) );
		add_action( 'admin_init', array( $this->settings, 'register' ) );
		$this->ai_connections->register();
		$this->seo_integrations->register();
		( new Argus_Panoptes_Native_SEO() )->register();
		( new Argus_Panoptes_Native_Controls() )->register();
		new Argus_Panoptes_Native_Social_Schema( $this->seo_integrations );
		( new Argus_Panoptes_Site_Tags() )->register();
		( new Argus_Panoptes_Archive_Indexation() )->register();
		Argus_Panoptes_Breadcrumbs::register();
		$this->redirects = new Argus_Panoptes_Redirects();
		$this->redirects->register();
		$this->bulk_editor = new Argus_Panoptes_Bulk_Editor( $this->seo_integrations, $this->cache_compatibility );
		$this->bulk_editor->register();
		$this->meta_panel->register();
		( new Argus_Panoptes_AI_Editor() )->register();
		( new Argus_Panoptes_AI_Jobs() )->register();
		$this->term_panel->register();
		$this->suggestions_center->register();
		$this->scan_history->register();
		$this->debug->register();
		$this->dashboard_widget->register();
		$this->plugin_metadata->register();
		$this->scheduler->register();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Add the top-level admin menu page.
	 */
	public function register_menu() {
		$stoa_parent = $this->get_stoa_parent();
		if ( '' !== $stoa_parent ) {
			add_submenu_page( '', __( 'Argus SEO Suggestions', 'argus-seo' ), __( 'Suggestions', 'argus-seo' ), 'manage_options', 'argus-seo-suggestions', array( $this, 'render_suggestions_page' ) );
			add_submenu_page( '', __( 'Argus SEO Scan History', 'argus-seo' ), __( 'Scan History', 'argus-seo' ), 'manage_options', 'argus-seo-history', array( $this, 'render_scan_history_page' ) );
			add_submenu_page( '', __( 'Argus SEO Settings', 'argus-seo' ), __( 'Settings', 'argus-seo' ), 'manage_options', 'argus-seo-settings', array( $this, 'render_settings_page' ) );
			add_submenu_page( '', __( 'Argus SEO Logs', 'argus-seo' ), __( 'Logs', 'argus-seo' ), 'manage_options', 'argus-seo-logs', array( $this, 'render_logs_page' ) );
			add_submenu_page( '', __( 'Argus SEO Debug', 'argus-seo' ), __( 'Debug', 'argus-seo' ), 'manage_options', 'argus-seo-debug', array( $this, 'render_debug_page' ) );
			add_submenu_page( '', __( 'Argus SEO Bulk Editor', 'argus-seo' ), __( 'Bulk Editor', 'argus-seo' ), 'manage_options', 'argus-seo-bulk', array( $this->bulk_editor, 'render_page' ) );
			add_submenu_page( '', __( 'Argus SEO Redirects', 'argus-seo' ), __( 'Redirects', 'argus-seo' ), 'manage_options', 'argus-seo-redirects', array( $this->redirects, 'render_page' ) );
			return;
		}

		add_menu_page(
			__( 'Argus SEO', 'argus-seo' ),
			__( 'Argus SEO', 'argus-seo' ),
			'manage_options',
			'argus-seo',
			array( $this, 'render_dashboard' ),
			'dashicons-visibility',
			58
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus Suggestions', 'argus-seo' ),
			__( 'Suggestions', 'argus-seo' ),
			'manage_options',
			'argus-seo-suggestions',
			array( $this, 'render_suggestions_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus Scan History', 'argus-seo' ),
			__( 'Scan History', 'argus-seo' ),
			'manage_options',
			'argus-seo-history',
			array( $this, 'render_scan_history_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus SEO Bulk Editor', 'argus-seo' ),
			__( 'Bulk Editor', 'argus-seo' ),
			'manage_options',
			'argus-seo-bulk',
			array( $this->bulk_editor, 'render_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus SEO Redirects', 'argus-seo' ),
			__( 'Redirects', 'argus-seo' ),
			'manage_options',
			'argus-seo-redirects',
			array( $this->redirects, 'render_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus SEO Settings', 'argus-seo' ),
			__( 'Settings', 'argus-seo' ),
			'manage_options',
			'argus-seo-settings',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus Logs', 'argus-seo' ),
			__( 'Logs', 'argus-seo' ),
			'manage_options',
			'argus-seo-logs',
			array( $this, 'render_logs_page' )
		);

		add_submenu_page(
			'argus-seo',
			__( 'Argus Debug', 'argus-seo' ),
			__( 'Debug', 'argus-seo' ),
			'manage_options',
			'argus-seo-debug',
			array( $this, 'render_debug_page' )
		);
	}

	/**
	 * Render module-local navigation.
	 *
	 * @return void
	 */
	public function render_stoa_local_navigation() {
		if ( '' === $this->get_stoa_parent() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page = $this->get_current_argus_page();
		if ( '' === $page ) {
			return;
		}

		$link    = static function ( $slug ) {
			return admin_url( 'admin.php?page=' . $slug );
		};
		$primary = array(
			'argus-seo'             => __( 'Overview', 'argus-seo' ),
			'argus-seo-suggestions' => __( 'Suggestions', 'argus-seo' ),
			'argus-seo-bulk'        => __( 'Bulk editor', 'argus-seo' ),
			'argus-seo-redirects'   => __( 'Redirects', 'argus-seo' ),
		);
		$tools   = array(
			'argus-seo-history' => __( 'Scan history', 'argus-seo' ),
			'argus-seo-logs'    => __( 'Logs', 'argus-seo' ),
			'argus-seo-debug'   => __( 'Debug', 'argus-seo' ),
		);
		$pending = 0;
		$counts  = Argus_Panoptes_Data_Store::get_suggestion_status_counts();
		if ( is_array( $counts ) && isset( $counts['pending'] ) ) {
			$pending = (int) $counts['pending'];
		}
		$in_tools = isset( $tools[ $page ] );

		echo '<nav class="argus-appbar" aria-label="' . esc_attr__( 'Argus SEO', 'argus-seo' ) . '">';
		echo '<span class="argus-appbar__brand">Argus SEO</span>';
		echo '<ul class="argus-appbar__primary">';
		foreach ( $primary as $slug => $label ) {
			$current = $page === $slug ? ' aria-current="page"' : '';
			echo '<li><a class="argus-appbar__link" href="' . esc_url( $link( $slug ) ) . '"' . $current . '>' . esc_html( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $current is a fixed attribute string.
			if ( 'argus-seo-suggestions' === $slug && $pending > 0 ) {
				/* translators: %d: number of pending suggestions. */
				echo ' <span class="argus-appbar__count" aria-label="' . esc_attr( sprintf( _n( '%d pending suggestion', '%d pending suggestions', $pending, 'argus-seo' ), $pending ) ) . '">' . esc_html( number_format_i18n( $pending ) ) . '</span>';
			}
			echo '</a></li>';
		}
		echo '</ul>';
		echo '<div class="argus-appbar__secondary">';
		echo '<details class="argus-appbar__menu' . ( $in_tools ? ' is-current' : '' ) . '"><summary class="argus-appbar__link">';
		echo esc_html( $in_tools ? sprintf( /* translators: %s: current diagnostics page. */ __( 'Diagnostics: %s', 'argus-seo' ), $tools[ $page ] ) : __( 'Diagnostics', 'argus-seo' ) );
		echo '</summary><ul class="argus-appbar__dropdown">';
		foreach ( $tools as $slug => $label ) {
			$current = $page === $slug ? ' aria-current="page"' : '';
			echo '<li><a href="' . esc_url( $link( $slug ) ) . '"' . $current . '>' . esc_html( $label ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $current is a fixed attribute string.
		}
		echo '</ul></details>';
		$current = 'argus-seo-settings' === $page ? ' aria-current="page"' : '';
		echo '<a class="argus-appbar__link argus-appbar__settings" href="' . esc_url( $link( 'argus-seo-settings' ) ) . '"' . $current . '><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>' . esc_html__( 'Settings', 'argus-seo' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $current is a fixed attribute string.
		echo '</div>';
		echo '</nav>';
	}

	/**
	 * Highlight the suite parent.
	 *
	 * @param string $parent_file Existing parent slug.
	 * @return string
	 */
	public function highlight_stoa_parent( $parent_file ) {
		return '' !== $this->get_stoa_parent() && '' !== $this->get_current_argus_page() ? \WPHeroes\Stoa\Admin\Registry::PARENT_SLUG : $parent_file;
	}

	/**
	 * Highlight the active module.
	 *
	 * @param string $submenu_file Existing submenu slug.
	 * @return string
	 */
	public function highlight_stoa_submenu( $submenu_file ) {
		return '' !== $this->get_stoa_parent() && '' !== $this->get_current_argus_page() ? 'argus-seo' : $submenu_file;
	}

	/**
	 * Return a recognized read-only Argus route.
	 *
	 * @return string
	 */
	private function get_current_argus_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin route used only for navigation state.
		$page  = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$pages = array( 'argus-seo', 'argus-seo-suggestions', 'argus-seo-history', 'argus-seo-bulk', 'argus-seo-redirects', 'argus-seo-settings', 'argus-seo-logs', 'argus-seo-debug' );
		return in_array( $page, $pages, true ) ? $page : '';
	}

	/**
	 * Return the Stoa parent only when this Argus module was accepted by a compatible registry.
	 *
	 * @return string
	 */
	private function get_stoa_parent() {
		if ( ! class_exists( '\\WPHeroes\\Stoa\\Admin\\Registry' ) || ! method_exists( '\\WPHeroes\\Stoa\\Admin\\Registry', 'supports' ) || ! \WPHeroes\Stoa\Admin\Registry::supports( 1 ) ) {
			return '';
		}

		foreach ( \WPHeroes\Stoa\Admin\Registry::get_modules() as $module ) {
			if ( isset( $module['id'] ) && 'argus' === $module['id'] ) {
				return \WPHeroes\Stoa\Admin\Registry::PARENT_SLUG;
			}
		}

		return '';
	}

	/**
	 * Load admin CSS for the dashboard page.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		$allowed_pages = array(
			'index.php',
			'toplevel_page_argus-seo',
			'argus-seo_page_argus-seo-suggestions',
			'argus-seo_page_argus-seo-history',
			'argus-seo_page_argus-seo-logs',
			'argus-seo_page_argus-seo-debug',
			'argus-seo_page_argus-seo-settings',
			'argus-seo_page_argus-seo-bulk',
			'argus-seo_page_argus-seo-redirects',
			'stoa_page_argus-seo',
			'stoa_page_argus-seo-suggestions',
			'stoa_page_argus-seo-history',
			'stoa_page_argus-seo-logs',
			'stoa_page_argus-seo-debug',
			'stoa_page_argus-seo-settings',
			'admin_page_argus-seo-suggestions',
			'admin_page_argus-seo-history',
			'admin_page_argus-seo-logs',
			'admin_page_argus-seo-debug',
			'admin_page_argus-seo-settings',
			'admin_page_argus-seo-bulk',
			'admin_page_argus-seo-redirects',
			'post.php',
			'post-new.php',
			'edit-tags.php',
			'term.php',
		);

		if ( ! in_array( $hook_suffix, $allowed_pages, true ) ) {
			return;
		}

		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = get_current_screen();

			if ( ! $screen || ! in_array( $screen->post_type, $this->seo_integrations->get_supported_post_types(), true ) ) {
				return;
			}

			wp_enqueue_script( 'argus-ai-editor', ARGUS_PANOPTES_URL . 'admin/js/argus-ai-editor.js', array(), ARGUS_PANOPTES_VERSION, true );
			if ( Argus_Panoptes_SEO_Mode::is_native( $this->seo_integrations ) ) {
				wp_enqueue_script( 'argus-native-json-ld', ARGUS_PANOPTES_URL . 'admin/js/argus-native-json-ld.js', array(), ARGUS_PANOPTES_VERSION, true );
			}
			if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
				$meta_panel_js_path = ARGUS_PANOPTES_PATH . 'admin/js/argus-seo-meta-panel.js';
				wp_enqueue_script( 'argus-seo-meta-panel', ARGUS_PANOPTES_URL . 'admin/js/argus-seo-meta-panel.js', array(), file_exists( $meta_panel_js_path ) ? (string) filemtime( $meta_panel_js_path ) : ARGUS_PANOPTES_VERSION, true );
				wp_localize_script( 'argus-seo-meta-panel', 'argusSeoMetaPanel', Argus_Panoptes_Meta_Panel::get_script_data() );
			}
		}

		if ( in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
			$screen = get_current_screen();

			if ( ! $screen || ! in_array( $screen->taxonomy, $this->seo_integrations->get_supported_taxonomies(), true ) ) {
				return;
			}
		}

		$admin_css_path    = ARGUS_PANOPTES_PATH . 'admin/css/argus-seo-admin.css';
		$admin_css_version = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : ARGUS_PANOPTES_VERSION;

		wp_enqueue_style(
			'argus-seo-admin',
			ARGUS_PANOPTES_URL . 'admin/css/argus-seo-admin.css',
			array(),
			$admin_css_version
		);

		if ( ! in_array( $hook_suffix, array( 'index.php', 'post.php', 'post-new.php', 'edit-tags.php', 'term.php' ), true ) ) {
			$appbar_js_path = ARGUS_PANOPTES_PATH . 'admin/js/argus-appbar.js';
			wp_enqueue_script( 'argus-appbar', ARGUS_PANOPTES_URL . 'admin/js/argus-appbar.js', array(), substr( hash_file( 'sha256', $appbar_js_path ), 0, 12 ), true );
		}

		if ( in_array( $hook_suffix, array( 'argus-seo_page_argus-seo-bulk', 'admin_page_argus-seo-bulk' ), true ) ) {
			$bulk_js_path = ARGUS_PANOPTES_PATH . 'admin/js/argus-bulk-editor.js';
			wp_enqueue_script( 'argus-bulk-editor', ARGUS_PANOPTES_URL . 'admin/js/argus-bulk-editor.js', array(), substr( hash_file( 'sha256', $bulk_js_path ), 0, 12 ), true );
			wp_localize_script(
				'argus-bulk-editor',
				'argusBulkEditor',
				array(
					/* translators: 1: current characters, 2: recommended maximum. */
					'counter' => __( '%1$d / %2$d characters', 'argus-seo' ),
				)
			);
		}

		if ( in_array( $hook_suffix, array( 'argus-seo_page_argus-seo-settings', 'stoa_page_argus-seo-settings', 'admin_page_argus-seo-settings' ), true ) ) {
			wp_enqueue_media();
			$native_js_path = ARGUS_PANOPTES_PATH . 'admin/js/argus-native-settings.js';
			wp_enqueue_script( 'argus-native-settings', ARGUS_PANOPTES_URL . 'admin/js/argus-native-settings.js', array( 'media-views' ), substr( hash_file( 'sha256', $native_js_path ), 0, 12 ), true );
			wp_localize_script(
				'argus-native-settings',
				'argusNativeMedia',
				array(
					'title'       => __( 'Choose a fallback social image', 'argus-seo' ),
					'use'         => __( 'Use this image', 'argus-seo' ),
					'selected'    => __( 'Image selected. Save settings to apply.', 'argus-seo' ),
					'cleared'     => __( 'Fallback cleared. Save settings to apply.', 'argus-seo' ),
					'logoTitle'   => __( 'Choose the organization logo', 'argus-seo' ),
					'logoCleared' => __( 'Logo cleared. Save settings to apply.', 'argus-seo' ),
					'missing'     => __( 'No default social image is set. Pages without a featured image are shared without a preview.', 'argus-seo' ),
					'check'       => array(
						/* translators: 1: width, 2: height, 3: file size. */
						'current' => __( 'Current image: %1$d×%2$d, %3$s.', 'argus-seo' ),
						'small'   => __( 'Smaller than 600×315: many networks show a small preview or none.', 'argus-seo' ),
						'ratio'   => __( 'Not close to 1.91:1, so networks will crop it.', 'argus-seo' ),
						'heavy'   => __( 'Larger than 5 MB; some networks skip it.', 'argus-seo' ),
						'format'  => __( 'WebP or AVIF is not used for sharing; upload a JPEG or PNG version.', 'argus-seo' ),
					),
				)
			);
			$settings_js_path    = ARGUS_PANOPTES_PATH . 'admin/js/argus-seo-settings.js';
			$settings_js_version = file_exists( $settings_js_path ) ? (string) filemtime( $settings_js_path ) : ARGUS_PANOPTES_VERSION;

			wp_enqueue_script(
				'argus-seo-settings',
				ARGUS_PANOPTES_URL . 'admin/js/argus-seo-settings.js',
				array(),
				$settings_js_version,
				true
			);
		}

		if ( in_array( $hook_suffix, array( 'argus-seo_page_argus-seo-history', 'stoa_page_argus-seo-history', 'admin_page_argus-seo-history' ), true ) ) {
			wp_enqueue_script( 'argus-ai-jobs', ARGUS_PANOPTES_URL . 'admin/js/argus-ai-jobs.js', array(), ARGUS_PANOPTES_VERSION, true );
			$history_js_path    = ARGUS_PANOPTES_PATH . 'admin/js/argus-seo-history.js';
			$history_js_version = file_exists( $history_js_path ) ? (string) filemtime( $history_js_path ) : ARGUS_PANOPTES_VERSION;

			wp_enqueue_script(
				'argus-seo-history',
				ARGUS_PANOPTES_URL . 'admin/js/argus-seo-history.js',
				array(),
				$history_js_version,
				true
			);
		}

		if ( in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
			$screen = get_current_screen();

			if ( $screen && in_array( $screen->taxonomy, $this->seo_integrations->get_supported_taxonomies(), true ) ) {
				$term_panel_js_path    = ARGUS_PANOPTES_PATH . 'admin/js/argus-seo-term-panel.js';
				$term_panel_js_version = file_exists( $term_panel_js_path ) ? (string) filemtime( $term_panel_js_path ) : ARGUS_PANOPTES_VERSION;

				wp_enqueue_script(
					'argus-seo-term-panel',
					ARGUS_PANOPTES_URL . 'admin/js/argus-seo-term-panel.js',
					array(),
					$term_panel_js_version,
					true
				);
			}
		}
	}

	/**
	 * Render the dashboard screen.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus SEO.', 'argus-seo' ) );
		}

		$dashboard_data = $this->site_analyzer->get_dashboard_data();

		require ARGUS_PANOPTES_PATH . 'admin/views/dashboard.php';
	}

	/**
	 * Render the settings screen.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus SEO settings.', 'argus-seo' ) );
		}

		$settings_data   = $this->settings->get_view_data();
		$site_profile    = $this->site_analyzer->get_detected_profile();
		$dashboard_data  = array( 'ai_plan' => $this->get_cached_ai_plan( isset( $settings_data['options'] ) ? $settings_data['options'] : array() ) );
		$settings_notice = $this->settings->get_notice();
		$test_notice     = $this->ai_connections->get_notice();
		$import_wizard   = $this->seo_integrations->get_import_wizard_data();
		$schedule_data   = Argus_Panoptes_Scheduler::get_schedule_summary( isset( $settings_data['options'] ) ? $settings_data['options'] : array() );

		$settings_data['effective_post_types'] = Argus_Panoptes_Settings::enforce_required_post_types(
			isset( $settings_data['effective_post_types'] ) ? (array) $settings_data['effective_post_types'] : array(),
			$site_profile
		);

		require ARGUS_PANOPTES_PATH . 'admin/views/settings.php';
	}

	/**
	 * Return the AI plan for the settings screen without a full local analysis on every load.
	 *
	 * @param array<string, mixed> $options Current settings; any change discards the cached plan.
	 * @return array<string, mixed>
	 */
	private function get_cached_ai_plan( $options ) {
		$hash   = wp_hash( (string) wp_json_encode( $options ) . ARGUS_PANOPTES_VERSION . get_user_locale() );
		$cached = get_transient( 'argus_panoptes_ai_plan' );

		if ( is_array( $cached ) && isset( $cached['hash'], $cached['plan'] ) && $hash === $cached['hash'] && is_array( $cached['plan'] ) ) {
			return $cached['plan'];
		}

		$dashboard_data = $this->site_analyzer->get_dashboard_data();
		$plan           = isset( $dashboard_data['ai_plan'] ) && is_array( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();

		set_transient(
			'argus_panoptes_ai_plan',
			array(
				'hash' => $hash,
				'plan' => $plan,
			),
			10 * MINUTE_IN_SECONDS
		);

		return $plan;
	}

	/**
	 * Render the suggestions center screen.
	 */
	public function render_suggestions_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus suggestions.', 'argus-seo' ) );
		}

		$suggestions_center = $this->suggestions_center;
		$suggestions_data   = $suggestions_center->get_view_data();
		$suggestions_notice = $suggestions_center->get_notice();

		require ARGUS_PANOPTES_PATH . 'admin/views/suggestions.php';
	}

	/**
	 * Render the scan history screen.
	 */
	public function render_scan_history_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus scan history.', 'argus-seo' ) );
		}

		$history_data = $this->scan_history->get_view_data();

		require ARGUS_PANOPTES_PATH . 'admin/views/history.php';
	}

	/**
	 * Render the logs screen.
	 */
	public function render_logs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus logs.', 'argus-seo' ) );
		}

		$logs_data = $this->logs->get_view_data();

		require ARGUS_PANOPTES_PATH . 'admin/views/logs.php';
	}

	/**
	 * Render the debug screen.
	 */
	public function render_debug_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access Argus debug tools.', 'argus-seo' ) );
		}

		$debug_data = $this->debug->get_view_data();

		require ARGUS_PANOPTES_PATH . 'admin/views/debug.php';
	}
}
