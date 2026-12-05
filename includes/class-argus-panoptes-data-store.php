<?php
/**
 * Custom database storage for Argus SEO.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persist Panoptes-owned data in dedicated custom tables.
 */
final class Argus_Panoptes_Data_Store {

	/**
	 * Settings table suffix.
	 */
	private const SETTINGS_TABLE_SUFFIX = 'argus_panoptes_settings';

	/**
	 * Content metadata table suffix.
	 */
	private const CONTENT_META_TABLE_SUFFIX = 'argus_panoptes_content_meta';

	/**
	 * Term metadata table suffix.
	 */
	private const TERM_META_TABLE_SUFFIX = 'argus_panoptes_term_meta';

	/**
	 * Scan history table suffix.
	 */
	private const SCANS_TABLE_SUFFIX = 'argus_panoptes_scans';

	/**
	 * Findings table suffix.
	 */
	private const FINDINGS_TABLE_SUFFIX = 'argus_panoptes_findings';

	/**
	 * Suggestions table suffix.
	 */
	private const SUGGESTIONS_TABLE_SUFFIX = 'argus_panoptes_suggestions';

	/**
	 * Logs table suffix.
	 */
	private const LOGS_TABLE_SUFFIX = 'argus_panoptes_logs';

	/**
	 * Redirect rules table suffix.
	 */
	private const REDIRECTS_TABLE_SUFFIX = 'argus_panoptes_redirects';

	/**
	 * Bounded 404 log table suffix.
	 */
	private const NOT_FOUND_TABLE_SUFFIX = 'argus_panoptes_404_log';

	/**
	 * Legacy option key.
	 */
	private const LEGACY_OPTION_KEY = 'argus_panoptes_settings';

	/**
	 * Early legacy option key.
	 */
	private const EARLY_LEGACY_OPTION_KEY = 'argus_seo_settings';

	/**
	 * Legacy post meta key for the SEO title.
	 */
	private const LEGACY_META_TITLE_KEY = '_argus_panoptes_meta_title';

	/**
	 * Legacy post meta key for the meta description.
	 */
	private const LEGACY_META_DESCRIPTION_KEY = '_argus_panoptes_meta_description';

	/**
	 * Guard repeated install checks during a single request.
	 *
	 * @var bool
	 */
	private static $did_check_install = false;

	/**
	 * Default number of days site-admin logs should be retained locally.
	 */
	private const DEFAULT_LOG_RETENTION_DAYS = 15;

	/**
	 * Minimum local log retention window.
	 */
	private const MIN_LOG_RETENTION_DAYS = 3;

	/**
	 * Maximum local log retention window.
	 */
	private const MAX_LOG_RETENTION_DAYS = 90;

	/**
	 * Maximum recent scan snapshots to retain locally.
	 */
	private const SCAN_RETENTION_LIMIT = 12;

	/**
	 * Maximum recent site-admin logs to retain locally.
	 */
	private const LOG_ROW_LIMIT = 250;

	/**
	 * Request-local settings only; never persist API keys in an external cache.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static $settings_cache = array();

	/**
	 * Settings tables whose read failed in this request.
	 *
	 * @var array<string, bool>
	 */
	private static $settings_read_errors = array();

	/**
	 * Installed schema version option, autoloaded so normal requests need no table checks.
	 */
	private const SCHEMA_OPTION_KEY = 'argus_panoptes_schema_version';

	/**
	 * Option that records a finished legacy data migration.
	 */
	private const LEGACY_MIGRATED_OPTION_KEY = 'argus_panoptes_legacy_migrated';

	/**
	 * Current schema version. Raise it whenever a table definition changes.
	 */
	private const SCHEMA_VERSION = '3';

	/**
	 * Create or update the custom tables.
	 */
	public static function install() {
		global $wpdb;

		self::$settings_cache = array();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate    = $wpdb->get_charset_collate();
		$settings_table     = self::get_settings_table_name();
		$content_meta_table = self::get_content_meta_table_name();
		$term_meta_table    = self::get_term_meta_table_name();
		$scans_table        = self::get_scans_table_name();
		$findings_table     = self::get_findings_table_name();
		$suggestions_table  = self::get_suggestions_table_name();
		$logs_table         = self::get_logs_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$settings_sql = "CREATE TABLE {$settings_table} (
			setting_key varchar(191) NOT NULL,
			setting_value longtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (setting_key)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$content_meta_sql = "CREATE TABLE {$content_meta_table} (
			post_id bigint(20) unsigned NOT NULL,
			seo_title text NOT NULL,
			meta_description mediumtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (post_id),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		dbDelta( $settings_sql );
		dbDelta( $content_meta_sql );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$term_meta_sql = "CREATE TABLE {$term_meta_table} (
			term_id bigint(20) unsigned NOT NULL,
			seo_title text NOT NULL,
			meta_description mediumtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (term_id),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		dbDelta( $term_meta_sql );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scans_sql = "CREATE TABLE {$scans_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			snapshot_hash char(32) NOT NULL,
			profile_type varchar(50) NOT NULL,
			profile_label varchar(191) NOT NULL,
			sample_limit int(11) NOT NULL DEFAULT 0,
			published_total int(11) NOT NULL DEFAULT 0,
			scanned_total int(11) NOT NULL DEFAULT 0,
			issue_total int(11) NOT NULL DEFAULT 0,
			critical_total int(11) NOT NULL DEFAULT 0,
			warning_total int(11) NOT NULL DEFAULT 0,
			notice_total int(11) NOT NULL DEFAULT 0,
			site_score int(11) NOT NULL DEFAULT 0,
			estimated_tokens_scanned int(11) NOT NULL DEFAULT 0,
			estimated_tokens_full int(11) NOT NULL DEFAULT 0,
			ai_provider varchar(100) NOT NULL,
			ai_model varchar(150) NOT NULL,
			ai_reviews longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY snapshot_hash (snapshot_hash),
			KEY created_at (created_at)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$findings_sql = "CREATE TABLE {$findings_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scan_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_type varchar(50) NOT NULL,
			severity varchar(20) NOT NULL,
			severity_label varchar(50) NOT NULL,
			deduction int(11) NOT NULL DEFAULT 0,
			rule_label varchar(191) NOT NULL,
			message mediumtext NOT NULL,
			content_label varchar(100) NOT NULL,
			content_title text NOT NULL,
			edit_link text NOT NULL,
			item_score int(11) NOT NULL DEFAULT 0,
			item_score_label varchar(50) NOT NULL,
			item_score_tone varchar(20) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY scan_id (scan_id),
			KEY post_id (post_id),
			KEY severity (severity)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$suggestions_sql = "CREATE TABLE {$suggestions_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL,
			post_type varchar(50) NOT NULL,
			suggestion_type varchar(50) NOT NULL,
			provider varchar(100) NOT NULL,
			model varchar(150) NOT NULL,
			suggested_value mediumtext NOT NULL,
			value_length int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			source varchar(30) NOT NULL DEFAULT 'panoptes',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_type_unique (post_id, suggestion_type),
			KEY scan_id (scan_id),
			KEY status (status)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$logs_sql = "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			channel varchar(30) NOT NULL,
			level varchar(20) NOT NULL,
			event_key varchar(100) NOT NULL,
			message text NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider varchar(100) NOT NULL,
			model varchar(150) NOT NULL,
			context_json longtext NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY channel (channel),
			KEY level (level),
			KEY post_id (post_id),
			KEY scan_id (scan_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		dbDelta( $scans_sql );
		dbDelta( $findings_sql );
		dbDelta( $suggestions_sql );
		dbDelta( $logs_sql );

		$redirects_table = self::get_redirects_table_name();
		$not_found_table = self::get_not_found_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$redirects_sql = "CREATE TABLE {$redirects_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_path varchar(191) NOT NULL,
			target_url text NOT NULL,
			status_code smallint(3) unsigned NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_path (source_path)
		) {$charset_collate};";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$not_found_sql = "CREATE TABLE {$not_found_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_path varchar(191) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY request_path (request_path),
			KEY last_seen (last_seen)
		) {$charset_collate};";

		dbDelta( $redirects_sql );
		dbDelta( $not_found_sql );

		self::$did_check_install = true;

		// A failed schema upgrade must not be marked complete merely because the table exists.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name and fixed column name.
		$has_reviews_column = 'ai_reviews' === $wpdb->get_var( "SHOW COLUMNS FROM {$scans_table} LIKE 'ai_reviews'" );
		if ( self::tables_exist() && $has_reviews_column ) {
			update_option( self::SCHEMA_OPTION_KEY, self::SCHEMA_VERSION, true );
		} else {
			delete_option( self::SCHEMA_OPTION_KEY );
			return;
		}

		self::migrate_legacy_data();
	}

	/**
	 * Return whether every Panoptes table exists.
	 *
	 * @return bool
	 */
	private static function tables_exist() {
		foreach ( self::get_table_names() as $table_name ) {
			if ( ! self::table_exists( $table_name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Return every Panoptes table name keyed by its storage area.
	 *
	 * @return array<string, string>
	 */
	private static function get_table_names() {
		return array(
			'settings'     => self::get_settings_table_name(),
			'content_meta' => self::get_content_meta_table_name(),
			'term_meta'    => self::get_term_meta_table_name(),
			'scans'        => self::get_scans_table_name(),
			'findings'     => self::get_findings_table_name(),
			'suggestions'  => self::get_suggestions_table_name(),
			'logs'         => self::get_logs_table_name(),
			'redirects'    => self::get_redirects_table_name(),
			'not_found'    => self::get_not_found_table_name(),
		);
	}

	/**
	 * Ensure the custom tables exist.
	 */
	public static function maybe_install() {
		if ( self::$did_check_install ) {
			return;
		}

		self::$did_check_install = true;

		if ( self::SCHEMA_VERSION !== (string) get_option( self::SCHEMA_OPTION_KEY, '' ) ) {
			self::install();
			return;
		}

		if ( '1' !== (string) get_option( self::LEGACY_MIGRATED_OPTION_KEY, '' ) ) {
			self::migrate_legacy_data();
		}
	}

	/** Bypass only this site's request memo for authorization rechecks. */
	public static function refresh_settings() {
		unset( self::$settings_cache[ self::get_settings_table_name() ] );
	}

	/**
	 * Return all saved plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		global $wpdb;

		self::maybe_install();

		$settings_table = self::get_settings_table_name();
		if ( array_key_exists( $settings_table, self::$settings_cache ) ) {
			return self::$settings_cache[ $settings_table ];
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT setting_key, setting_value FROM {$settings_table}", ARRAY_A );

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			self::$settings_read_errors[ $settings_table ] = true;
			return array();
		}

		$settings = array();

		foreach ( $rows as $row ) {
			if ( empty( $row['setting_key'] ) ) {
				continue;
			}

			$settings[ $row['setting_key'] ] = maybe_unserialize( $row['setting_value'] );
		}

		self::$settings_cache[ $settings_table ] = $settings;
		return $settings;
	}

	/**
	 * Return whether any settings read failed in this request, so defaults may stand in for saved values.
	 *
	 * @return bool
	 */
	public static function settings_read_failed() {
		return ! empty( self::$settings_read_errors[ self::get_settings_table_name() ] );
	}

	/**
	 * Persist the settings that differ from the stored values.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return bool False when the stored settings could not be read or a write failed.
	 */
	public static function save_settings( $settings ) {
		global $wpdb;

		self::maybe_install();

		$settings         = is_array( $settings ) ? $settings : array();
		$settings_table   = self::get_settings_table_name();
		$stored           = self::get_settings();
		$settings_changed = false;
		$success          = true;
		$now              = current_time( 'mysql', true );

		// Values built on a failed read are defaults; saving them would erase keys and choices.
		if ( self::settings_read_failed() ) {
			return false;
		}

		foreach ( $settings as $setting_key => $setting_value ) {
			if ( array_key_exists( $setting_key, $stored ) && (string) maybe_serialize( $stored[ $setting_key ] ) === (string) maybe_serialize( $setting_value ) ) {
				continue;
			}

			$result           = $wpdb->replace(
				$settings_table,
				array(
					'setting_key'   => sanitize_key( $setting_key ),
					'setting_value' => maybe_serialize( $setting_value ),
					'updated_at'    => $now,
				),
				array( '%s', '%s', '%s' )
			);
			$settings_changed = false !== $result || $settings_changed;
			$success          = false !== $result && $success;
		}

		foreach ( array_keys( $stored ) as $existing_key ) {
			if ( array_key_exists( $existing_key, $settings ) ) {
				continue;
			}

			$result           = $wpdb->delete(
				$settings_table,
				array(
					'setting_key' => $existing_key,
				),
				array( '%s' )
			);
			$settings_changed = false !== $result || $settings_changed;
			$success          = false !== $result && $success;
		}

		if ( $settings_changed ) {
			unset( self::$settings_cache[ $settings_table ] );
		}

		return $success;
	}

	/**
	 * Run local retention and cleanup tasks.
	 */
	public static function run_maintenance() {
		self::maybe_install();
		self::prune_old_logs();
		self::prune_old_scan_history();
		self::prune_orphans();
		if ( class_exists( 'Argus_Panoptes_Redirects', false ) ) {
			Argus_Panoptes_Redirects::prune_log();
		}
	}

	/** Remove stored rows together with the post or term they describe. */
	public static function register_cleanup() {
		add_action( 'deleted_post', array( __CLASS__, 'delete_post_data' ) );
		add_action( 'delete_term', array( __CLASS__, 'delete_term_meta' ) );
	}

	/**
	 * Delete metadata and suggestions for one permanently deleted post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete_post_data( $post_id ) {
		global $wpdb;

		self::delete_content_meta( $post_id );
		$wpdb->delete( self::get_suggestions_table_name(), array( 'post_id' => (int) $post_id ), array( '%d' ) );
	}

	/** Remove rows left by posts and terms deleted before cleanup hooks existed. */
	private static function prune_orphans() {
		global $wpdb;

		foreach ( array( self::get_content_meta_table_name(), self::get_suggestions_table_name() ) as $table_name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE stored FROM {$table_name} AS stored LEFT JOIN {$wpdb->posts} AS p ON p.ID = stored.post_id WHERE p.ID IS NULL" );
		}

		$term_meta_table = self::get_term_meta_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE stored FROM {$term_meta_table} AS stored LEFT JOIN {$wpdb->terms} AS t ON t.term_id = stored.term_id WHERE t.term_id IS NULL" );
	}

	/**
	 * Return stored metadata for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string>
	 */
	public static function get_content_meta( $post_id ) {
		global $wpdb;

		self::maybe_install();

		$content_meta_table = self::get_content_meta_table_name();
		$post_id            = (int) $post_id;

		if ( $post_id <= 0 ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT seo_title, meta_description FROM {$content_meta_table} WHERE post_id = %d", $post_id ), ARRAY_A );

		if ( empty( $row ) ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		return array(
			'seo_title'        => isset( $row['seo_title'] ) ? (string) $row['seo_title'] : '',
			'meta_description' => isset( $row['meta_description'] ) ? (string) $row['meta_description'] : '',
		);
	}

	/**
	 * Persist stored metadata for one post.
	 *
	 * @param int    $post_id          Post ID.
	 * @param string $seo_title        SEO title.
	 * @param string $meta_description Meta description.
	 * @return bool Whether the value was stored.
	 */
	public static function save_content_meta( $post_id, $seo_title, $meta_description ) {
		global $wpdb;

		self::maybe_install();

		$post_id          = (int) $post_id;
		$seo_title        = self::sanitize_stored_meta_value( $seo_title, 300 );
		$meta_description = self::sanitize_stored_meta_value( $meta_description, 500 );

		if ( $post_id <= 0 ) {
			return false;
		}

		if ( '' === $seo_title && '' === $meta_description ) {
			return self::delete_content_meta( $post_id );
		}

		return false !== $wpdb->replace(
			self::get_content_meta_table_name(),
			array(
				'post_id'          => $post_id,
				'seo_title'        => $seo_title,
				'meta_description' => $meta_description,
				'updated_at'       => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete stored metadata for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether the delete query succeeded.
	 */
	public static function delete_content_meta( $post_id ) {
		global $wpdb;

		self::maybe_install();

		return false !== $wpdb->delete(
			self::get_content_meta_table_name(),
			array(
				'post_id' => (int) $post_id,
			),
			array( '%d' )
		);
	}

	/**
	 * Return stored metadata for one term.
	 *
	 * @param int $term_id Term ID.
	 * @return array<string, string>
	 */
	public static function get_term_meta( $term_id ) {
		global $wpdb;

		self::maybe_install();

		$term_meta_table = self::get_term_meta_table_name();
		$term_id         = (int) $term_id;

		if ( $term_id <= 0 ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT seo_title, meta_description FROM {$term_meta_table} WHERE term_id = %d", $term_id ), ARRAY_A );

		if ( empty( $row ) ) {
			return array(
				'seo_title'        => '',
				'meta_description' => '',
			);
		}

		return array(
			'seo_title'        => isset( $row['seo_title'] ) ? (string) $row['seo_title'] : '',
			'meta_description' => isset( $row['meta_description'] ) ? (string) $row['meta_description'] : '',
		);
	}

	/**
	 * Persist stored metadata for one term.
	 *
	 * @param int    $term_id          Term ID.
	 * @param string $seo_title        SEO title.
	 * @param string $meta_description Meta description.
	 * @return bool Whether the value was stored.
	 */
	public static function save_term_meta( $term_id, $seo_title, $meta_description ) {
		global $wpdb;

		self::maybe_install();

		$term_id          = (int) $term_id;
		$seo_title        = self::sanitize_stored_meta_value( $seo_title, 300 );
		$meta_description = self::sanitize_stored_meta_value( $meta_description, 500 );

		if ( $term_id <= 0 ) {
			return false;
		}

		if ( '' === $seo_title && '' === $meta_description ) {
			return self::delete_term_meta( $term_id );
		}

		return false !== $wpdb->replace(
			self::get_term_meta_table_name(),
			array(
				'term_id'          => $term_id,
				'seo_title'        => $seo_title,
				'meta_description' => $meta_description,
				'updated_at'       => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete stored metadata for one term.
	 *
	 * @param int $term_id Term ID.
	 * @return bool Whether the delete query succeeded.
	 */
	public static function delete_term_meta( $term_id ) {
		global $wpdb;

		self::maybe_install();

		return false !== $wpdb->delete(
			self::get_term_meta_table_name(),
			array(
				'term_id' => (int) $term_id,
			),
			array( '%d' )
		);
	}

	/**
	 * Return whether the admin chose to delete all data on uninstall.
	 *
	 * @return bool
	 */
	public static function should_delete_data_on_uninstall() {
		global $wpdb;

		$settings_table = self::get_settings_table_name();

		if ( ! self::table_exists( $settings_table ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( "SELECT setting_value FROM {$settings_table} WHERE setting_key = %s", 'delete_data_on_uninstall' ) );
	}

	/**
	 * Drop all Panoptes custom tables.
	 */
	public static function drop_tables() {
		global $wpdb;

		self::$settings_cache = array();

		foreach ( array( self::get_settings_table_name(), self::get_content_meta_table_name(), self::get_term_meta_table_name(), self::get_findings_table_name(), self::get_suggestions_table_name(), self::get_scans_table_name(), self::get_logs_table_name(), self::get_redirects_table_name(), self::get_not_found_table_name() ) as $table_name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
		}
	}

	/**
	 * Return the redirect rules table name.
	 *
	 * @return string
	 */
	public static function get_redirects_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::REDIRECTS_TABLE_SUFFIX;
	}

	/**
	 * Return the bounded 404 log table name.
	 *
	 * @return string
	 */
	public static function get_not_found_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::NOT_FOUND_TABLE_SUFFIX;
	}

	/**
	 * Return the settings table name.
	 *
	 * @return string
	 */
	public static function get_settings_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::SETTINGS_TABLE_SUFFIX;
	}

	/**
	 * Return the content metadata table name.
	 *
	 * @return string
	 */
	public static function get_content_meta_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::CONTENT_META_TABLE_SUFFIX;
	}

	/**
	 * Return the term metadata table name.
	 *
	 * @return string
	 */
	public static function get_term_meta_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TERM_META_TABLE_SUFFIX;
	}

	/**
	 * Return the scans table name.
	 *
	 * @return string
	 */
	public static function get_scans_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::SCANS_TABLE_SUFFIX;
	}

	/**
	 * Return the findings table name.
	 *
	 * @return string
	 */
	public static function get_findings_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::FINDINGS_TABLE_SUFFIX;
	}

	/**
	 * Return the suggestions table name.
	 *
	 * @return string
	 */
	public static function get_suggestions_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::SUGGESTIONS_TABLE_SUFFIX;
	}

	/**
	 * Return the logs table name.
	 *
	 * @return string
	 */
	public static function get_logs_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::LOGS_TABLE_SUFFIX;
	}

	/**
	 * Return existence and row counts for Panoptes storage tables.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_storage_overview() {
		self::maybe_install();

		// Diagnostics also repair a table removed outside the plugin.
		if ( ! self::tables_exist() ) {
			self::install();
		}

		$tables   = self::get_table_names();
		$overview = array();

		foreach ( $tables as $key => $table_name ) {
			$exists = self::table_exists( $table_name );

			$overview[ $key ] = array(
				'table_name' => $table_name,
				'exists'     => $exists,
				'row_count'  => $exists ? self::get_table_row_count( $table_name ) : 0,
			);
		}

		return $overview;
	}

	/**
	 * Persist one complete scan snapshot.
	 *
	 * @param array<string, mixed> $dashboard_data Current dashboard payload.
	 * @param bool                 $force          Whether to bypass duplicate snapshot detection.
	 * @return int
	 */
	public static function save_scan_snapshot( $dashboard_data, $force = false ) {
		global $wpdb;

		self::maybe_install();

		$summary       = isset( $dashboard_data['summary'] ) && is_array( $dashboard_data['summary'] ) ? $dashboard_data['summary'] : array();
		$profile       = isset( $dashboard_data['profile'] ) && is_array( $dashboard_data['profile'] ) ? $dashboard_data['profile'] : array();
		$ai_plan       = isset( $dashboard_data['ai_plan'] ) && is_array( $dashboard_data['ai_plan'] ) ? $dashboard_data['ai_plan'] : array();
		$created_at    = current_time( 'mysql', true );
		$scans_table   = self::get_scans_table_name();
		$snapshot_hash = self::get_scan_snapshot_hash( $dashboard_data );
		$ai_execution  = isset( $dashboard_data['ai_execution'] ) && is_array( $dashboard_data['ai_execution'] ) ? $dashboard_data['ai_execution'] : array();

		// The plan names a possible model; a scan records one only when AI reviewed content.
		if ( empty( $ai_execution['succeeded'] ) && empty( $ai_execution['cached'] ) ) {
			$ai_plan = array();
		}

		if ( ! $force && self::is_duplicate_recent_scan( $snapshot_hash ) ) {
			return 0;
		}

		$wpdb->insert(
			$scans_table,
			array(
				'snapshot_hash'            => $snapshot_hash,
				'profile_type'             => isset( $profile['type'] ) ? (string) $profile['type'] : '',
				'profile_label'            => isset( $profile['label'] ) ? (string) $profile['label'] : '',
				'sample_limit'             => isset( $summary['sample_limit'] ) ? (int) $summary['sample_limit'] : 0,
				'published_total'          => isset( $summary['published_total'] ) ? (int) $summary['published_total'] : 0,
				'scanned_total'            => isset( $summary['scanned_total'] ) ? (int) $summary['scanned_total'] : 0,
				'issue_total'              => isset( $summary['issue_total'] ) ? (int) $summary['issue_total'] : 0,
				'critical_total'           => isset( $summary['critical_total'] ) ? (int) $summary['critical_total'] : 0,
				'warning_total'            => isset( $summary['warning_total'] ) ? (int) $summary['warning_total'] : 0,
				'notice_total'             => isset( $summary['notice_total'] ) ? (int) $summary['notice_total'] : 0,
				'site_score'               => isset( $summary['site_score'] ) ? (int) $summary['site_score'] : 0,
				'estimated_tokens_scanned' => isset( $summary['estimated_tokens_scanned'] ) ? (int) $summary['estimated_tokens_scanned'] : 0,
				'estimated_tokens_full'    => isset( $summary['estimated_tokens_full'] ) ? (int) $summary['estimated_tokens_full'] : 0,
				'ai_provider'              => isset( $ai_plan['recommended_provider'] ) ? (string) $ai_plan['recommended_provider'] : '',
				'ai_model'                 => isset( $ai_plan['recommended_model'] ) ? (string) $ai_plan['recommended_model'] : '',
				'ai_reviews'               => wp_json_encode( $dashboard_data['ai_reviews'] ?? array() ),
				'created_at'               => $created_at,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		self::prune_old_scan_history();

		return (int) $wpdb->insert_id;
	}

	/**
	 * Persist scan findings.
	 *
	 * @param int               $scan_id Scan ID.
	 * @param array<int, mixed> $issues  Findings list.
	 */
	public static function save_findings( $scan_id, $issues ) {
		global $wpdb;

		self::maybe_install();

		if ( $scan_id <= 0 || empty( $issues ) ) {
			return;
		}

		$findings_table = self::get_findings_table_name();
		$created_at     = current_time( 'mysql', true );

		foreach ( $issues as $issue ) {
			$wpdb->insert(
				$findings_table,
				array(
					'scan_id'          => (int) $scan_id,
					'post_id'          => isset( $issue['post_id'] ) ? (int) $issue['post_id'] : 0,
					'post_type'        => isset( $issue['post_type'] ) ? (string) $issue['post_type'] : '',
					'severity'         => isset( $issue['severity'] ) ? (string) $issue['severity'] : '',
					'severity_label'   => isset( $issue['severity_label'] ) ? (string) $issue['severity_label'] : '',
					'deduction'        => isset( $issue['deduction'] ) ? (int) $issue['deduction'] : 0,
					'rule_label'       => isset( $issue['rule_label'] ) ? (string) $issue['rule_label'] : '',
					'message'          => isset( $issue['message'] ) ? (string) $issue['message'] : '',
					'content_label'    => isset( $issue['content_label'] ) ? (string) $issue['content_label'] : '',
					'content_title'    => isset( $issue['content_title'] ) ? (string) $issue['content_title'] : '',
					'edit_link'        => isset( $issue['edit_link'] ) ? (string) $issue['edit_link'] : '',
					'item_score'       => isset( $issue['item_score'] ) ? (int) $issue['item_score'] : 0,
					'item_score_label' => isset( $issue['item_score_label'] ) ? (string) $issue['item_score_label'] : '',
					'item_score_tone'  => isset( $issue['item_score_tone'] ) ? (string) $issue['item_score_tone'] : '',
					'created_at'       => $created_at,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Persist suggestions for scanned content.
	 *
	 * @param int               $scan_id      Scan ID.
	 * @param array<int, mixed> $suggestions  Suggestions list.
	 */
	public static function save_suggestions( $scan_id, $suggestions ) {
		global $wpdb;

		self::maybe_install();

		if ( empty( $suggestions ) ) {
			return;
		}

		$suggestions_table = self::get_suggestions_table_name();
		$now               = current_time( 'mysql', true );

		foreach ( $suggestions as $suggestion ) {
			$existing_suggestion = self::get_existing_suggestion(
				isset( $suggestion['post_id'] ) ? (int) $suggestion['post_id'] : 0,
				isset( $suggestion['suggestion_type'] ) ? (string) $suggestion['suggestion_type'] : ''
			);
			$existing_value      = isset( $existing_suggestion['suggested_value'] ) ? (string) $existing_suggestion['suggested_value'] : '';
			$existing_status     = isset( $existing_suggestion['status'] ) ? (string) $existing_suggestion['status'] : 'pending';
			$status              = isset( $suggestion['status'] ) ? (string) $suggestion['status'] : 'pending';
			$created_at          = $now;
			$source              = isset( $suggestion['source'] ) ? (string) $suggestion['source'] : 'panoptes';

			// Rule-based text must not replace an AI suggestion while the content is unchanged.
			if ( 'panoptes-ai' !== $source && isset( $existing_suggestion['source'] ) && 'panoptes-ai' === $existing_suggestion['source'] ) {
				$post = get_post( (int) $suggestion['post_id'] );

				if ( $post instanceof WP_Post && (string) $existing_suggestion['updated_at'] >= (string) $post->post_modified_gmt ) {
					continue;
				}
			}

			if ( '' !== $existing_value && $existing_value === (string) $suggestion['suggested_value'] ) {
				$status     = $existing_status;
				$created_at = isset( $existing_suggestion['created_at'] ) ? (string) $existing_suggestion['created_at'] : $now;
			}

			$wpdb->replace(
				$suggestions_table,
				array(
					'scan_id'         => (int) $scan_id,
					'post_id'         => isset( $suggestion['post_id'] ) ? (int) $suggestion['post_id'] : 0,
					'post_type'       => isset( $suggestion['post_type'] ) ? (string) $suggestion['post_type'] : '',
					'suggestion_type' => isset( $suggestion['suggestion_type'] ) ? (string) $suggestion['suggestion_type'] : '',
					'provider'        => isset( $suggestion['provider'] ) ? (string) $suggestion['provider'] : '',
					'model'           => isset( $suggestion['model'] ) ? (string) $suggestion['model'] : '',
					'suggested_value' => isset( $suggestion['suggested_value'] ) ? (string) $suggestion['suggested_value'] : '',
					'value_length'    => isset( $suggestion['value_length'] ) ? (int) $suggestion['value_length'] : 0,
					'status'          => $status,
					'source'          => $source,
					'created_at'      => $created_at,
					'updated_at'      => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Return actionable suggestions for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_suggestions_for_post( $post_id ) {
		global $wpdb;

		self::maybe_install();

		$post_id           = (int) $post_id;
		$suggestions_table = self::get_suggestions_table_name();

		if ( $post_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT suggestion_type, suggested_value, value_length, provider, model, status, source, updated_at FROM {$suggestions_table} WHERE post_id = %d AND status IN ( %s, %s )", $post_id, 'pending', 'approved' ), ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		$suggestions = array();

		foreach ( $rows as $row ) {
			if ( empty( $row['suggestion_type'] ) ) {
				continue;
			}

			$suggestions[ $row['suggestion_type'] ] = array(
				'text'       => isset( $row['suggested_value'] ) ? (string) $row['suggested_value'] : '',
				'length'     => isset( $row['value_length'] ) ? (int) $row['value_length'] : 0,
				'provider'   => isset( $row['provider'] ) ? (string) $row['provider'] : '',
				'model'      => isset( $row['model'] ) ? (string) $row['model'] : '',
				'status'     => isset( $row['status'] ) ? (string) $row['status'] : 'pending',
				'source'     => isset( $row['source'] ) ? (string) $row['source'] : 'panoptes',
				'updated_at' => isset( $row['updated_at'] ) ? (string) $row['updated_at'] : '',
			);
		}

		return $suggestions;
	}

	/**
	 * Return suggestion rows for the admin suggestions center.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_suggestion_entries( $args = array() ) {
		global $wpdb;

		self::maybe_install();

		$args = wp_parse_args(
			$args,
			array(
				'status'           => 'pending',
				'post_type'        => '',
				'limit'            => 80,
				'exclude_post_ids' => array(),
				'post_ids'         => array(),
			)
		);

		$status            = $args['status'];
		$post_type         = sanitize_key( (string) $args['post_type'] );
		$limit             = max( 1, (int) $args['limit'] );
		$suggestions_table = self::get_suggestions_table_name();
		$valid_statuses    = self::get_supported_suggestion_statuses();
		$params            = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = "SELECT post_id, post_type, suggestion_type, provider, model, suggested_value, value_length, status, source, scan_id, created_at, updated_at FROM {$suggestions_table} WHERE" . self::get_suggestion_scope_sql( $args['exclude_post_ids'] );

		if ( is_array( $status ) ) {
			$statuses = array_values(
				array_intersect(
					array_map( 'sanitize_key', $status ),
					$valid_statuses
				)
			);

			if ( empty( $statuses ) ) {
				$statuses = array( 'pending' );
			}

			$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
			$query       .= " AND status IN ({$placeholders})";
			$params       = array_merge( $params, $statuses );
		} else {
			$status = sanitize_key( (string) $status );

			if ( 'all' !== $status ) {
				if ( ! in_array( $status, $valid_statuses, true ) ) {
					$status = 'pending';
				}

				$query   .= ' AND status = %s';
				$params[] = $status;
			}
		}

		if ( '' !== $post_type ) {
			$query   .= ' AND post_type = %s';
			$params[] = $post_type;
		}

		$post_ids = array_filter( array_map( 'absint', (array) $args['post_ids'] ) );

		if ( ! empty( $post_ids ) ) {
			$query .= ' AND post_id IN (' . implode( ',', $post_ids ) . ')';
		}

		$query   .= ' ORDER BY updated_at DESC, post_id DESC, suggestion_type ASC LIMIT %d';
		$params[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $query, $params ), ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( $row ) {
				return array(
					'post_id'         => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
					'post_type'       => isset( $row['post_type'] ) ? (string) $row['post_type'] : '',
					'suggestion_type' => isset( $row['suggestion_type'] ) ? (string) $row['suggestion_type'] : '',
					'provider'        => isset( $row['provider'] ) ? (string) $row['provider'] : '',
					'model'           => isset( $row['model'] ) ? (string) $row['model'] : '',
					'suggested_value' => isset( $row['suggested_value'] ) ? (string) $row['suggested_value'] : '',
					'value_length'    => isset( $row['value_length'] ) ? (int) $row['value_length'] : 0,
					'status'          => isset( $row['status'] ) ? (string) $row['status'] : 'pending',
					'source'          => isset( $row['source'] ) ? (string) $row['source'] : 'panoptes',
					'scan_id'         => isset( $row['scan_id'] ) ? (int) $row['scan_id'] : 0,
					'created_at'      => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
					'updated_at'      => isset( $row['updated_at'] ) ? (string) $row['updated_at'] : '',
				);
			},
			$rows
		);
	}

	/**
	 * Return one page of post IDs that have suggestions in the given statuses.
	 *
	 * @param array<string, mixed> $args Query arguments: statuses, post_type, exclude_post_ids, limit, offset.
	 * @return array<string, mixed>
	 */
	public static function get_suggestion_post_ids( $args ) {
		global $wpdb;

		self::maybe_install();

		$suggestions_table = self::get_suggestions_table_name();
		$where             = self::get_suggestion_scope_sql( isset( $args['exclude_post_ids'] ) ? $args['exclude_post_ids'] : array() );
		$params            = array();
		$statuses          = isset( $args['status'] ) ? $args['status'] : 'all';

		if ( 'all' !== $statuses ) {
			$statuses = array_values( array_intersect( array_map( 'sanitize_key', (array) $statuses ), self::get_supported_suggestion_statuses() ) );
			$statuses = empty( $statuses ) ? array( 'pending' ) : $statuses;
			$where   .= ' AND status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$params   = $statuses;
		}

		if ( ! empty( $args['post_type'] ) ) {
			$where   .= ' AND post_type = %s';
			$params[] = sanitize_key( (string) $args['post_type'] );
		}

		$count_query = "SELECT COUNT(DISTINCT post_id) FROM {$suggestions_table} WHERE{$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( empty( $params ) ? $count_query : $wpdb->prepare( $count_query, $params ) );
		$limit = max( 1, (int) $args['limit'] );
		$page  = min( max( 1, (int) $args['page'] ), max( 1, (int) ceil( $total / $limit ) ) );
		$query = "SELECT post_id FROM {$suggestions_table} WHERE{$where} GROUP BY post_id ORDER BY MAX(updated_at) DESC, post_id DESC LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$post_ids = $wpdb->get_col( $wpdb->prepare( $query, array_merge( $params, array( $limit, ( $page - 1 ) * $limit ) ) ) );

		return array(
			'post_ids' => array_map( 'intval', (array) $post_ids ),
			'total'    => $total,
			'page'     => $page,
		);
	}

	/**
	 * Return the SQL condition shared by suggestion lists and counts: existing, displayable posts only.
	 *
	 * @param int[] $exclude_post_ids Excluded post IDs.
	 * @return string
	 */
	private static function get_suggestion_scope_sql( $exclude_post_ids ) {
		global $wpdb;

		$sql              = " post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash', 'auto-draft'))";
		$exclude_post_ids = array_filter( array_map( 'absint', (array) $exclude_post_ids ) );

		if ( ! empty( $exclude_post_ids ) ) {
			$sql .= ' AND post_id NOT IN (' . implode( ',', $exclude_post_ids ) . ')';
		}

		return $sql;
	}

	/**
	 * Return suggestion counts grouped by status.
	 *
	 * @param string $post_type        Optional post type filter.
	 * @param int[]  $exclude_post_ids Posts that the Suggestions Center never shows.
	 * @return array<string, int>
	 */
	public static function get_suggestion_status_counts( $post_type = '', $exclude_post_ids = array() ) {
		global $wpdb;

		self::maybe_install();

		$post_type         = sanitize_key( (string) $post_type );
		$suggestions_table = self::get_suggestions_table_name();
		$counts            = array_fill_keys( self::get_supported_suggestion_statuses(), 0 );
		$scope             = self::get_suggestion_scope_sql( $exclude_post_ids );

		if ( '' === $post_type ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$suggestions_table} WHERE{$scope} GROUP BY status", ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM {$suggestions_table} WHERE{$scope} AND post_type = %s GROUP BY status", $post_type ), ARRAY_A );
		}

		if ( ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( empty( $row['status'] ) || ! array_key_exists( $row['status'], $counts ) ) {
					continue;
				}

				$counts[ $row['status'] ] = isset( $row['total'] ) ? (int) $row['total'] : 0;
			}
		}

		$counts['all'] = array_sum( $counts );

		return $counts;
	}

	/**
	 * Update suggestion statuses for one post.
	 *
	 * @param int                $post_id           Post ID.
	 * @param string             $status            Target status.
	 * @param array<int, string> $suggestion_types  Suggestion types to update.
	 * @param array<int, string> $from_statuses     Statuses that may change; empty allows every status.
	 * @return int
	 */
	public static function update_suggestion_statuses_for_post( $post_id, $status, $suggestion_types = array(), $from_statuses = array() ) {
		global $wpdb;

		self::maybe_install();

		$post_id        = (int) $post_id;
		$status         = sanitize_key( (string) $status );
		$valid_statuses = self::get_supported_suggestion_statuses();

		if ( $post_id <= 0 || ! in_array( $status, $valid_statuses, true ) ) {
			return 0;
		}

		$suggestion_types = array_values(
			array_intersect(
				array_map( 'sanitize_key', (array) $suggestion_types ),
				self::get_supported_suggestion_types()
			)
		);

		if ( empty( $suggestion_types ) ) {
			$suggestion_types = self::get_supported_suggestion_types();
		}

		$suggestions_table = self::get_suggestions_table_name();
		$placeholders      = implode( ', ', array_fill( 0, count( $suggestion_types ), '%s' ) );
		$params            = array_merge(
			array(
				$status,
				current_time( 'mysql', true ),
				$post_id,
			),
			$suggestion_types
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = "UPDATE {$suggestions_table} SET status = %s, updated_at = %s WHERE post_id = %d AND suggestion_type IN ({$placeholders})";

		$from_statuses = array_values( array_intersect( array_map( 'sanitize_key', (array) $from_statuses ), $valid_statuses ) );

		if ( ! empty( $from_statuses ) ) {
			$query .= ' AND status IN (' . implode( ', ', array_fill( 0, count( $from_statuses ), '%s' ) ) . ')';
			$params = array_merge( $params, $from_statuses );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $wpdb->prepare( $query, $params ) );

		return is_numeric( $result ) ? (int) $result : 0;
	}

	/**
	 * Return recent scan snapshots.
	 *
	 * @param int $limit Maximum rows to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_recent_scans( $limit = 12 ) {
		global $wpdb;

		self::maybe_install();

		$limit       = max( 1, (int) $limit );
		$scans_table = self::get_scans_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, profile_type, profile_label, sample_limit, published_total, scanned_total, issue_total, critical_total, warning_total, notice_total, site_score, estimated_tokens_scanned, estimated_tokens_full, ai_provider, ai_model, created_at FROM {$scans_table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( $row ) {
				return array(
					'id'                       => isset( $row['id'] ) ? (int) $row['id'] : 0,
					'profile_type'             => isset( $row['profile_type'] ) ? (string) $row['profile_type'] : '',
					'profile_label'            => isset( $row['profile_label'] ) ? (string) $row['profile_label'] : '',
					'sample_limit'             => isset( $row['sample_limit'] ) ? (int) $row['sample_limit'] : 0,
					'published_total'          => isset( $row['published_total'] ) ? (int) $row['published_total'] : 0,
					'scanned_total'            => isset( $row['scanned_total'] ) ? (int) $row['scanned_total'] : 0,
					'issue_total'              => isset( $row['issue_total'] ) ? (int) $row['issue_total'] : 0,
					'critical_total'           => isset( $row['critical_total'] ) ? (int) $row['critical_total'] : 0,
					'warning_total'            => isset( $row['warning_total'] ) ? (int) $row['warning_total'] : 0,
					'notice_total'             => isset( $row['notice_total'] ) ? (int) $row['notice_total'] : 0,
					'site_score'               => isset( $row['site_score'] ) ? (int) $row['site_score'] : 0,
					'estimated_tokens_scanned' => isset( $row['estimated_tokens_scanned'] ) ? (int) $row['estimated_tokens_scanned'] : 0,
					'estimated_tokens_full'    => isset( $row['estimated_tokens_full'] ) ? (int) $row['estimated_tokens_full'] : 0,
					'ai_provider'              => isset( $row['ai_provider'] ) ? (string) $row['ai_provider'] : '',
					'ai_model'                 => isset( $row['ai_model'] ) ? (string) $row['ai_model'] : '',
					'created_at'               => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
				);
			},
			$rows
		);
	}

	/**
	 * Return one scan snapshot.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string, mixed>
	 */
	public static function get_scan( $scan_id ) {
		global $wpdb;

		self::maybe_install();

		$scan_id     = (int) $scan_id;
		$scans_table = self::get_scans_table_name();

		if ( $scan_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, profile_type, profile_label, sample_limit, published_total, scanned_total, issue_total, critical_total, warning_total, notice_total, site_score, estimated_tokens_scanned, estimated_tokens_full, ai_provider, ai_model, ai_reviews, created_at FROM {$scans_table} WHERE id = %d LIMIT 1", $scan_id ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return array();
		}

		return array(
			'id'                       => isset( $row['id'] ) ? (int) $row['id'] : 0,
			'profile_type'             => isset( $row['profile_type'] ) ? (string) $row['profile_type'] : '',
			'profile_label'            => isset( $row['profile_label'] ) ? (string) $row['profile_label'] : '',
			'sample_limit'             => isset( $row['sample_limit'] ) ? (int) $row['sample_limit'] : 0,
			'published_total'          => isset( $row['published_total'] ) ? (int) $row['published_total'] : 0,
			'scanned_total'            => isset( $row['scanned_total'] ) ? (int) $row['scanned_total'] : 0,
			'issue_total'              => isset( $row['issue_total'] ) ? (int) $row['issue_total'] : 0,
			'critical_total'           => isset( $row['critical_total'] ) ? (int) $row['critical_total'] : 0,
			'warning_total'            => isset( $row['warning_total'] ) ? (int) $row['warning_total'] : 0,
			'notice_total'             => isset( $row['notice_total'] ) ? (int) $row['notice_total'] : 0,
			'site_score'               => isset( $row['site_score'] ) ? (int) $row['site_score'] : 0,
			'estimated_tokens_scanned' => isset( $row['estimated_tokens_scanned'] ) ? (int) $row['estimated_tokens_scanned'] : 0,
			'estimated_tokens_full'    => isset( $row['estimated_tokens_full'] ) ? (int) $row['estimated_tokens_full'] : 0,
			'ai_provider'              => isset( $row['ai_provider'] ) ? (string) $row['ai_provider'] : '',
			'ai_model'                 => isset( $row['ai_model'] ) ? (string) $row['ai_model'] : '',
			'ai_reviews'               => self::decode_ai_reviews( $row['ai_reviews'] ?? '' ),
			'created_at'               => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
		);
	}

	/**
	 * Decode the bounded per-scan AI review collection; older snapshots have none.
	 *
	 * @param string $json Stored collection.
	 * @return array
	 */
	private static function decode_ai_reviews( $json ) {
		$data = json_decode( (string) $json, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Return saved findings for one scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @param int $limit   Maximum findings to return, or zero for all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_findings_for_scan( $scan_id, $limit = 50 ) {
		global $wpdb;

		self::maybe_install();

		$scan_id        = (int) $scan_id;
		$limit          = max( 0, (int) $limit );
		$findings_table = self::get_findings_table_name();

		if ( $scan_id <= 0 ) {
			return array();
		}

		// A zero limit is used by history to retrieve every stored finding.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare( "SELECT post_id, post_type, severity, severity_label, deduction, rule_label, message, content_label, content_title, edit_link, item_score, item_score_label, item_score_tone, created_at FROM {$findings_table} WHERE scan_id = %d ORDER BY CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 ELSE 3 END ASC, deduction DESC, id DESC", $scan_id );
		if ( $limit > 0 ) {
			$query .= $wpdb->prepare( ' LIMIT %d', $limit );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table is internal; all variable values were prepared above.
		$rows = $wpdb->get_results( $query, ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( $row ) {
				return array(
					'post_id'          => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
					'post_type'        => isset( $row['post_type'] ) ? (string) $row['post_type'] : '',
					'severity'         => isset( $row['severity'] ) ? (string) $row['severity'] : '',
					'severity_label'   => isset( $row['severity_label'] ) ? (string) $row['severity_label'] : '',
					'deduction'        => isset( $row['deduction'] ) ? (int) $row['deduction'] : 0,
					'rule_label'       => isset( $row['rule_label'] ) ? (string) $row['rule_label'] : '',
					'message'          => isset( $row['message'] ) ? (string) $row['message'] : '',
					'content_label'    => isset( $row['content_label'] ) ? (string) $row['content_label'] : '',
					'content_title'    => isset( $row['content_title'] ) ? (string) $row['content_title'] : '',
					'edit_link'        => isset( $row['edit_link'] ) ? (string) $row['edit_link'] : '',
					'item_score'       => isset( $row['item_score'] ) ? (int) $row['item_score'] : 0,
					'item_score_label' => isset( $row['item_score_label'] ) ? (string) $row['item_score_label'] : '',
					'item_score_tone'  => isset( $row['item_score_tone'] ) ? (string) $row['item_score_tone'] : '',
					'created_at'       => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
				);
			},
			$rows
		);
	}

	/**
	 * Persist one site-admin log entry.
	 *
	 * @param array<string, mixed> $entry Log payload.
	 * @return int
	 */
	public static function insert_log( $entry ) {
		global $wpdb;

		self::maybe_install();

		$entry = is_array( $entry ) ? $entry : array();

		$wpdb->insert(
			self::get_logs_table_name(),
			array(
				'channel'      => isset( $entry['channel'] ) ? sanitize_key( (string) $entry['channel'] ) : 'activity',
				'level'        => isset( $entry['level'] ) ? sanitize_key( (string) $entry['level'] ) : 'info',
				'event_key'    => isset( $entry['event_key'] ) ? sanitize_key( (string) $entry['event_key'] ) : 'event',
				'message'      => isset( $entry['message'] ) ? sanitize_textarea_field( (string) $entry['message'] ) : '',
				'post_id'      => isset( $entry['post_id'] ) ? (int) $entry['post_id'] : 0,
				'scan_id'      => isset( $entry['scan_id'] ) ? (int) $entry['scan_id'] : 0,
				'provider'     => isset( $entry['provider'] ) ? sanitize_key( (string) $entry['provider'] ) : '',
				'model'        => isset( $entry['model'] ) ? sanitize_text_field( (string) $entry['model'] ) : '',
				'context_json' => wp_json_encode( isset( $entry['context'] ) && is_array( $entry['context'] ) ? $entry['context'] : array() ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		self::prune_old_logs();

		return (int) $wpdb->insert_id;
	}

	/**
	 * Return recent site-admin logs.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_logs( $args = array() ) {
		global $wpdb;

		self::maybe_install();

		$args = wp_parse_args(
			$args,
			array(
				'channel' => '',
				'level'   => '',
				'post_id' => 0,
				'scan_id' => 0,
				'limit'   => 80,
			)
		);

		$channel    = sanitize_key( (string) $args['channel'] );
		$level      = array_values( array_intersect( array_map( 'sanitize_key', (array) $args['level'] ), self::get_supported_log_levels() ) );
		$post_id    = (int) $args['post_id'];
		$scan_id    = (int) $args['scan_id'];
		$limit      = max( 1, (int) $args['limit'] );
		$logs_table = self::get_logs_table_name();
		$params     = array();
		$channels   = self::get_supported_log_channels();
		$query      = "SELECT id, channel, level, event_key, message, post_id, scan_id, provider, model, context_json, created_at FROM {$logs_table} WHERE 1=1";

		if ( '' !== $channel && in_array( $channel, $channels, true ) ) {
			$query   .= ' AND channel = %s';
			$params[] = $channel;
		}

		if ( ! empty( $level ) ) {
			$query .= ' AND level IN (' . implode( ', ', array_fill( 0, count( $level ), '%s' ) ) . ')';
			$params = array_merge( $params, $level );
		}

		if ( $post_id > 0 ) {
			$query   .= ' AND post_id = %d';
			$params[] = $post_id;
		}

		if ( $scan_id > 0 ) {
			$query   .= ' AND scan_id = %d';
			$params[] = $scan_id;
		}

		$query   .= ' ORDER BY id DESC LIMIT %d';
		$params[] = $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $query, $params ), ARRAY_A );

		if ( empty( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( $row ) {
				$context = array();

				if ( ! empty( $row['context_json'] ) ) {
					$decoded = json_decode( (string) $row['context_json'], true );
					$context = is_array( $decoded ) ? $decoded : array();
				}

				return array(
					'id'         => isset( $row['id'] ) ? (int) $row['id'] : 0,
					'channel'    => isset( $row['channel'] ) ? (string) $row['channel'] : 'activity',
					'level'      => isset( $row['level'] ) ? (string) $row['level'] : 'info',
					'event_key'  => isset( $row['event_key'] ) ? (string) $row['event_key'] : '',
					'message'    => isset( $row['message'] ) ? (string) $row['message'] : '',
					'post_id'    => isset( $row['post_id'] ) ? (int) $row['post_id'] : 0,
					'scan_id'    => isset( $row['scan_id'] ) ? (int) $row['scan_id'] : 0,
					'provider'   => isset( $row['provider'] ) ? (string) $row['provider'] : '',
					'model'      => isset( $row['model'] ) ? (string) $row['model'] : '',
					'context'    => $context,
					'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
				);
			},
			$rows
		);
	}

	/**
	 * Return local log counts grouped by level.
	 *
	 * @param string $channel Optional channel filter.
	 * @return array<string, int>
	 */
	public static function get_log_level_counts( $channel = '' ) {
		global $wpdb;

		self::maybe_install();

		$channel    = sanitize_key( (string) $channel );
		$logs_table = self::get_logs_table_name();
		$counts     = array_fill_keys( self::get_supported_log_levels(), 0 );

		if ( '' !== $channel && in_array( $channel, self::get_supported_log_channels(), true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT level, COUNT(*) AS total FROM {$logs_table} WHERE channel = %s GROUP BY level", $channel ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT level, COUNT(*) AS total FROM {$logs_table} GROUP BY level", ARRAY_A );
		}

		if ( ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				if ( empty( $row['level'] ) || ! array_key_exists( $row['level'], $counts ) ) {
					continue;
				}

				$counts[ $row['level'] ] = isset( $row['total'] ) ? (int) $row['total'] : 0;
			}
		}

		$counts['all'] = array_sum( $counts );

		return $counts;
	}

	/**
	 * Migrate legacy option and postmeta storage.
	 */
	private static function migrate_legacy_data() {
		$settings_done = self::migrate_legacy_settings();
		$content_done  = self::migrate_legacy_content_meta();

		// An unfinished migration keeps its source and is retried on the next request.
		if ( $settings_done && $content_done ) {
			update_option( self::LEGACY_MIGRATED_OPTION_KEY, '1', true );
		}
	}

	/**
	 * Migrate legacy option-based settings into the custom settings table.
	 *
	 * @return bool Whether the legacy source is no longer needed.
	 */
	private static function migrate_legacy_settings() {
		$legacy_settings = get_option( self::LEGACY_OPTION_KEY, array() );

		if ( empty( $legacy_settings ) ) {
			$legacy_settings = get_option( self::EARLY_LEGACY_OPTION_KEY, array() );
		}

		if ( ! empty( $legacy_settings ) && is_array( $legacy_settings ) ) {
			$stored = self::get_settings();

			if ( self::settings_read_failed() ) {
				return false;
			}

			if ( empty( $stored ) && ! self::save_settings( $legacy_settings ) ) {
				return false;
			}
		}

		delete_option( self::LEGACY_OPTION_KEY );
		delete_option( self::EARLY_LEGACY_OPTION_KEY );

		return true;
	}

	/**
	 * Migrate legacy post meta storage into the custom content metadata table.
	 *
	 * @return bool Whether every legacy value was stored or superseded.
	 */
	private static function migrate_legacy_content_meta() {
		global $wpdb;

		$postmeta_table = $wpdb->postmeta;
		$complete       = true;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value
				FROM {$postmeta_table}
				WHERE meta_key IN ( %s, %s )",
				self::LEGACY_META_TITLE_KEY,
				self::LEGACY_META_DESCRIPTION_KEY
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return false;
		}

		if ( ! empty( $rows ) ) {
			$grouped = array();

			foreach ( $rows as $row ) {
				$post_id = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;

				if ( $post_id <= 0 ) {
					continue;
				}

				if ( ! isset( $grouped[ $post_id ] ) ) {
					$grouped[ $post_id ] = array(
						'seo_title'        => '',
						'meta_description' => '',
					);
				}

				if ( self::LEGACY_META_TITLE_KEY === $row['meta_key'] ) {
					$grouped[ $post_id ]['seo_title'] = (string) $row['meta_value'];
				}

				if ( self::LEGACY_META_DESCRIPTION_KEY === $row['meta_key'] ) {
					$grouped[ $post_id ]['meta_description'] = (string) $row['meta_value'];
				}
			}

			foreach ( $grouped as $post_id => $meta_values ) {
				$current_meta = self::get_content_meta( $post_id );

				if ( ! empty( $wpdb->last_error ) ) {
					$complete = false;
					continue;
				}

				// Each field is filled only where the current store is empty.
				$expected = array(
					'seo_title'        => '' !== $current_meta['seo_title'] ? $current_meta['seo_title'] : self::sanitize_stored_meta_value( $meta_values['seo_title'], 300 ),
					'meta_description' => '' !== $current_meta['meta_description'] ? $current_meta['meta_description'] : self::sanitize_stored_meta_value( $meta_values['meta_description'], 500 ),
				);

				if ( $expected !== $current_meta ) {
					self::save_content_meta( $post_id, $expected['seo_title'], $expected['meta_description'] );

					if ( ! empty( $wpdb->last_error ) || self::get_content_meta( $post_id ) !== $expected ) {
						$complete = false;
						continue;
					}
				}

				delete_post_meta( $post_id, self::LEGACY_META_TITLE_KEY );
				delete_post_meta( $post_id, self::LEGACY_META_DESCRIPTION_KEY );
			}
		}

		return $complete;
	}

	/**
	 * Return whether the current snapshot matches a very recent saved scan.
	 *
	 * @param string $snapshot_hash Snapshot hash.
	 * @return bool
	 */
	private static function is_duplicate_recent_scan( $snapshot_hash ) {
		global $wpdb;

		$scans_table = self::get_scans_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$latest_scan = $wpdb->get_row( "SELECT snapshot_hash, created_at FROM {$scans_table} ORDER BY id DESC LIMIT 1", ARRAY_A );

		if ( empty( $latest_scan['snapshot_hash'] ) || $snapshot_hash !== $latest_scan['snapshot_hash'] ) {
			return false;
		}

		$latest_timestamp = ! empty( $latest_scan['created_at'] ) ? strtotime( (string) $latest_scan['created_at'] . ' UTC' ) : 0;

		if ( ! $latest_timestamp ) {
			return false;
		}

		return ( time() - $latest_timestamp ) < 900;
	}

	/**
	 * Build a comparable hash for the current dashboard snapshot.
	 *
	 * @param array<string, mixed> $dashboard_data Dashboard payload.
	 * @return string
	 */
	private static function get_scan_snapshot_hash( $dashboard_data ) {
		$summary = isset( $dashboard_data['summary'] ) && is_array( $dashboard_data['summary'] ) ? $dashboard_data['summary'] : array();
		$profile = isset( $dashboard_data['profile'] ) && is_array( $dashboard_data['profile'] ) ? $dashboard_data['profile'] : array();
		$issues  = isset( $dashboard_data['issues'] ) && is_array( $dashboard_data['issues'] ) ? $dashboard_data['issues'] : array();
		$items   = isset( $dashboard_data['lowest_scoring_items'] ) && is_array( $dashboard_data['lowest_scoring_items'] ) ? $dashboard_data['lowest_scoring_items'] : array();

		return md5(
			wp_json_encode(
				array(
					'profile' => $profile,
					'summary' => $summary,
					'issues'  => $issues,
					'items'   => $items,
				)
			)
		);
	}

	/**
	 * Return an existing suggestion row for one post and type.
	 *
	 * @param int    $post_id          Post ID.
	 * @param string $suggestion_type  Suggestion type.
	 * @return array<string, mixed>
	 */
	private static function get_existing_suggestion( $post_id, $suggestion_type ) {
		global $wpdb;

		if ( $post_id <= 0 || '' === $suggestion_type ) {
			return array();
		}

		$suggestions_table = self::get_suggestions_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT suggested_value, status, source, created_at, updated_at FROM {$suggestions_table} WHERE post_id = %d AND suggestion_type = %s LIMIT 1", $post_id, $suggestion_type ), ARRAY_A );

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Return supported suggestion statuses.
	 *
	 * @return string[]
	 */
	private static function get_supported_suggestion_statuses() {
		return array( 'pending', 'approved', 'applied', 'dismissed' );
	}

	/**
	 * Return supported suggestion types.
	 *
	 * @return string[]
	 */
	private static function get_supported_suggestion_types() {
		return array( 'title', 'description' );
	}

	/**
	 * Return supported site-admin log levels.
	 *
	 * @return string[]
	 */
	private static function get_supported_log_levels() {
		return array( 'info', 'warning', 'error' );
	}

	/**
	 * Return supported site-admin log channels.
	 *
	 * @return string[]
	 */
	private static function get_supported_log_channels() {
		return array( 'activity', 'ai', 'integration', 'system' );
	}

	/**
	 * Remove logs older than the local retention window.
	 */
	private static function prune_old_logs() {
		global $wpdb;

		$logs_table     = self::get_logs_table_name();
		$retention_days = self::get_log_retention_days();
		$cutoff         = gmdate( 'Y-m-d H:i:s', strtotime( '-' . $retention_days . ' days' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$logs_table} WHERE created_at < %s", $cutoff ) );

		$recent_log_ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$logs_table} ORDER BY id DESC LIMIT %d",
				self::LOG_ROW_LIMIT
			)
		);

		if ( empty( $recent_log_ids ) ) {
			return;
		}

		$recent_log_ids = array_map( 'intval', $recent_log_ids );
		$oldest_log_id  = min( $recent_log_ids );

		// Bound deletion to the observed window; concurrent new rows must survive.

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$logs_table} WHERE id < %d", $oldest_log_id ) );
	}

	/**
	 * Remove scan history rows beyond the local retention window and delete their findings.
	 */
	private static function prune_old_scan_history() {
		global $wpdb;

		$scans_table     = self::get_scans_table_name();
		$findings_table  = self::get_findings_table_name();
		$recent_scan_ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$scans_table} ORDER BY id DESC LIMIT %d",
				self::SCAN_RETENTION_LIMIT
			)
		);

		if ( empty( $recent_scan_ids ) ) {
			return;
		}

		$recent_scan_ids = array_map( 'intval', $recent_scan_ids );
		$oldest_scan_id  = min( $recent_scan_ids );

		// Do not delete scans/findings inserted after the retained IDs were read.

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$findings_table} WHERE scan_id < %d", $oldest_scan_id ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$scans_table} WHERE id < %d", $oldest_scan_id ) );
	}

	/**
	 * Return the currently configured local log retention window.
	 *
	 * @return int
	 */
	private static function get_log_retention_days() {
		$settings = self::get_settings();
		$days     = isset( $settings['log_retention_days'] ) ? absint( $settings['log_retention_days'] ) : self::DEFAULT_LOG_RETENTION_DAYS;

		return min( self::MAX_LOG_RETENTION_DAYS, max( self::MIN_LOG_RETENTION_DAYS, $days ) );
	}

	/**
	 * Return whether a table exists.
	 *
	 * @param string $table_name Table name.
	 * @return bool
	 */
	private static function table_exists( $table_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$found_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) );

		return $table_name === $found_table;
	}

	/**
	 * Return the number of rows in one Panoptes table.
	 *
	 * @param string $table_name Table name.
	 * @return int
	 */
	private static function get_table_row_count( $table_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" );

		return is_numeric( $total ) ? (int) $total : 0;
	}

	/**
	 * Normalize one stored metadata string before it reaches the database.
	 *
	 * @param string $value      Raw metadata value.
	 * @param int    $max_length Maximum stored length.
	 * @return string
	 */
	private static function sanitize_stored_meta_value( $value, $max_length ) {
		// sanitize_text_field() strips "%xx" pairs, which would corrupt "%%category%%".
		$value = str_replace( '%', "\u{E000}", (string) $value );
		$value = str_replace( "\u{E000}", '%', sanitize_text_field( $value ) );
		$value = preg_replace( '/\s+/u', ' ', trim( $value ) );
		$value = is_string( $value ) ? $value : '';

		if ( '' === $value ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max_length );
		}

		return substr( $value, 0, $max_length );
	}
}
