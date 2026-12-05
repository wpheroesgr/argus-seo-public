<?php
/**
 * Plugin Name: Argus SEO
 * Plugin URI:  https://wpheroes.gr/plugins/argus-seo/
 * Description: Smart SEO analysis, metadata workflows, and optional AI-assisted suggestions for WordPress.
 * Version:     1.6.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author:      WP Heroes
 * Author URI:  https://wpheroes.gr
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:  https://wpheroes.gr/plugins/argus-seo/
 * Text Domain: argus-seo
 * Domain Path: /languages
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARGUS_PANOPTES_VERSION', '1.6.0' );
define( 'ARGUS_PANOPTES_PATH', plugin_dir_path( __FILE__ ) );
define( 'ARGUS_PANOPTES_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/stoa/class-workspace.php';
\WPHeroes\Stoa\Admin\Workspace::register( 'argus', ARGUS_PANOPTES_URL );

if ( ! class_exists( '\\WPHeroes\\Stoa\\Admin\\Registry' ) ) {
	require_once ARGUS_PANOPTES_PATH . 'includes/stoa/class-registry.php';
}

$argus_panoptes_files = array(
	'data'         => array(
		'includes/class-argus-panoptes-data-store.php',
	),
	'integrations' => array(
		'includes/class-argus-panoptes-cache-compatibility.php',
		'includes/class-argus-panoptes-native-social-schema.php',
		'includes/class-argus-panoptes-native-controls.php',
		'includes/class-argus-panoptes-breadcrumbs.php',
		'includes/class-argus-panoptes-site-tags.php',
		'includes/class-argus-panoptes-archive-indexation.php',
		'includes/class-argus-panoptes-redirects.php',
		'includes/class-argus-panoptes-seo-integrations.php',
	),
	'ai'           => array(
		'includes/class-argus-panoptes-ai-registry.php',
		'includes/class-argus-panoptes-ai-planner.php',
		'includes/class-argus-panoptes-ai-connections.php',
		'includes/class-argus-panoptes-ai-content-analyst.php',
	),
	'woocommerce'  => array(
		'includes/woocommerce/class-argus-panoptes-woocommerce-support.php',
	),
	'admin'        => array(
		'includes/class-argus-panoptes-dashboard-widget.php',
		'includes/class-argus-panoptes-meta-panel.php',
		'includes/class-argus-panoptes-ai-editor.php',
		'includes/class-argus-panoptes-ai-jobs.php',
		'includes/class-argus-panoptes-term-panel.php',
		'includes/class-argus-panoptes-suggestions-center.php',
		'includes/class-argus-panoptes-scan-history.php',
		'includes/class-argus-panoptes-logs.php',
		'includes/class-argus-panoptes-debug.php',
		'includes/class-argus-panoptes-bulk-editor.php',
	),
	'core'         => array(
		'includes/class-argus-panoptes-logger.php',
		'includes/class-argus-panoptes-plugin-metadata.php',
		'includes/class-argus-panoptes-scheduler.php',
		'includes/class-argus-panoptes-site-settings.php',
		'includes/class-argus-panoptes-settings.php',
		'includes/class-argus-panoptes-site-analyzer.php',
		'includes/class-argus-panoptes.php',
	),
);

foreach ( $argus_panoptes_files as $argus_panoptes_group_files ) {
	foreach ( $argus_panoptes_group_files as $argus_panoptes_file ) {
		require_once ARGUS_PANOPTES_PATH . $argus_panoptes_file;
	}
}

register_activation_hook( __FILE__, array( 'Argus_Panoptes_Data_Store', 'install' ) );
register_deactivation_hook( __FILE__, array( 'Argus_Panoptes_Scheduler', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'Argus_Panoptes_AI_Jobs', 'deactivate' ) );

Argus_Panoptes_Data_Store::maybe_install();
Argus_Panoptes_Data_Store::register_cleanup();

/**
 * Return the shared Panoptes core instance.
 *
 * @return Argus_Panoptes
 */
function argus_panoptes() {
	return Argus_Panoptes::instance();
}

$argus_panoptes = argus_panoptes();
if ( ! function_exists( 'argus_seo_breadcrumbs' ) ) {
	/**
	 * Theme helper: print the Argus breadcrumb trail.
	 *
	 * @return void
	 */
	function argus_seo_breadcrumbs() {
		echo Argus_Panoptes_Breadcrumbs::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
	}
}


if ( class_exists( '\\WPHeroes\\Stoa\\Admin\\Registry' ) && method_exists( '\\WPHeroes\\Stoa\\Admin\\Registry', 'supports' ) && \WPHeroes\Stoa\Admin\Registry::supports( 1 ) ) {
	\WPHeroes\Stoa\Admin\Registry::boot( ARGUS_PANOPTES_URL . 'assets/css/stoa-admin.css' );
	\WPHeroes\Stoa\Admin\Registry::register(
		array(
			'api_version'     => 1,
			'id'              => 'argus',
			'label'           => 'Argus SEO',
			'menu_title'      => 'Argus',
			'description'     => __( 'SEO scans, analysis scope, automation, and optional AI connections.', 'argus-seo' ),
			'capability'      => 'manage_options',
			'page_slug'       => 'argus-seo',
			'settings_url'    => admin_url( 'admin.php?page=argus-seo-settings' ),
			'render_callback' => array( $argus_panoptes, 'render_dashboard' ),
			'order'           => 20,
			'legacy_parent'   => 'argus-seo',
			'legacy_slug'     => 'argus-seo',
		)
	);
}
