<?php
/**
 * Same-site redirect rules and a bounded 404 log.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exact-path 301/302 rules and a capped, privacy-light 404 log (path and counts only). */
final class Argus_Panoptes_Redirects {
	/** Maximum number of redirect rules. */
	public const RULE_LIMIT = 1000;

	/** Maximum number of distinct 404 paths kept. */
	public const LOG_LIMIT = 500;

	/** 404 rows unseen for this many days are pruned. */
	public const LOG_RETENTION_DAYS = 90;

	/** Option that caches the rule count, so requests skip the lookup when there are no rules. */
	private const COUNT_OPTION = 'argus_panoptes_redirect_count';

	/** Nonce/action prefix. */
	private const ACTION = 'argus_panoptes_redirects';

	/** Register runtime and admin hooks. */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_log_404' ), 999 );
		foreach ( array( 'add', 'delete', 'clear_log', 'delete_log' ) as $task ) {
			add_action( 'admin_post_' . self::ACTION . '_' . $task, array( $this, 'handle_' . $task ) );
		}
	}

	/**
	 * Normalize a request or rule path: leading slash, no query or fragment, no trailing slash except root.
	 *
	 * @param mixed $value Raw path or same-site URL.
	 * @return string Normalized path, or '' when invalid.
	 */
	public static function normalize_path( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || preg_match( '/[\x00-\x20\x7f\\\\]/', $value ) ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $value ) ) {
			if ( ! self::is_same_site( $value ) ) {
				return '';
			}
			$value = (string) wp_parse_url( $value, PHP_URL_PATH );
		}
		$value = (string) strtok( $value, '?#' );
		if ( '' === $value || '/' !== $value[0] || 0 === strpos( $value, '//' ) ) {
			return '';
		}
		$value = '/' === $value ? '/' : untrailingslashit( $value );
		return strlen( $value ) <= 191 ? $value : '';
	}

	/**
	 * Whether an absolute URL points to this site's scheme-insensitive host and port.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	private static function is_same_site( $url ) {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$port      = (int) ( $parts['port'] ?? ( 'https' === strtolower( (string) $parts['scheme'] ) ? 443 : 80 ) );
		$home_port = (int) ( $home['port'] ?? ( 'https' === strtolower( (string) $home['scheme'] ) ? 443 : 80 ) );
		$standard  = array( 80, 443 );
		return strtolower( $parts['host'] ) === strtolower( (string) $home['host'] )
			&& ( $port === $home_port || ( in_array( $port, $standard, true ) && in_array( $home_port, $standard, true ) ) );
	}

	/**
	 * Validate a redirect target: a same-site path (with optional query) or a same-site absolute URL.
	 *
	 * @param mixed $value Raw target.
	 * @return string Stored target, or '' when invalid.
	 */
	public static function sanitize_target( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $value ) ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $value ) ) {
			return self::is_same_site( $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
		}
		if ( '/' !== $value[0] || 0 === strpos( $value, '//' ) ) {
			return '';
		}
		$url = esc_url_raw( home_url( $value ), array( 'http', 'https' ) );
		return '' !== $url ? $value : '';
	}

	/**
	 * Path of the current request, normalized.
	 *
	 * @return string
	 */
	private static function current_path() {
		// Validated by normalize_path(); sanitize_text_field() would strip percent-encoded non-ASCII slugs.
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return self::normalize_path( rawurldecode( (string) strtok( $uri, '?' ) ) );
	}

	/**
	 * Frontend GET/HEAD requests only; never admin, REST, AJAX, cron or feeds.
	 *
	 * @return bool
	 */
	private static function is_eligible_request() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		return in_array( $method, array( 'GET', 'HEAD' ), true ) && ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! is_feed() && ! is_robots();
	}

	/** Apply a matching rule before WordPress renders the request. */
	public function maybe_redirect() {
		if ( (int) get_option( self::COUNT_OPTION, 0 ) < 1 || ! self::is_eligible_request() ) {
			return;
		}
		$path = self::current_path();
		if ( '' === $path ) {
			return;
		}
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_redirects_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed single-row lookup on the plugin's own table.
		$rule = $wpdb->get_row( $wpdb->prepare( "SELECT id, target_url, status_code FROM {$table} WHERE source_path = %s LIMIT 1", $path ), ARRAY_A );
		if ( ! is_array( $rule ) ) {
			return;
		}
		$target = (string) $rule['target_url'];
		$target = '/' === substr( $target, 0, 1 ) ? home_url( $target ) : $target;
		$status = in_array( (int) $rule['status_code'], array( 301, 302 ), true ) ? (int) $rule['status_code'] : 301;
		if ( self::normalize_path( $target ) === $path ) {
			return;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Hit counter on the plugin's own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), (int) $rule['id'] ) );
		wp_safe_redirect( $target, $status, 'Argus SEO' );
		exit;
	}

	/** Count a 404 for the current path. Stores no IP, user agent or referrer. */
	public function maybe_log_404() {
		if ( ! is_404() || ! self::is_eligible_request() || ! Argus_Panoptes_Settings::get_option( 'not_found_log_enabled' ) ) {
			return;
		}
		$path = self::current_path();
		if ( '' === $path || preg_match( '#^/(wp-admin|wp-json|wp-login\.php|xmlrpc\.php|wp-cron\.php)#', $path ) ) {
			return;
		}
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_not_found_table_name();
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Upsert counter on the plugin's own table.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (request_path, hits, first_seen, last_seen) VALUES (%s, 1, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)", $path, $now, $now ) );
		if ( 1 === (int) $wpdb->rows_affected ) {
			// A new row was inserted; keep the table within its cap.
			self::prune_log();
		}
	}

	/** Keep the 404 log within its row cap and retention window. */
	public static function prune_log() {
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_not_found_table_name();
		$limit = (int) apply_filters( 'argus_seo_404_log_limit', self::LOG_LIMIT );
		$limit = max( 50, min( 5000, $limit ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded maintenance on the plugin's own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - self::LOG_RETENTION_DAYS * DAY_IN_SECONDS ) ) );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $count > $limit ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} ORDER BY last_seen ASC, hits ASC LIMIT %d", $count - $limit ) );
		}
		// phpcs:enable
	}

	/**
	 * Follow existing rules from the target and report whether they lead back to the source.
	 *
	 * @param string $source Normalized source path.
	 * @param string $target Sanitized target.
	 * @return bool
	 */
	public static function creates_loop( $source, $target ) {
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_redirects_table_name();
		$next  = self::normalize_path( '/' === substr( $target, 0, 1 ) ? (string) strtok( $target, '?#' ) : $target );
		$seen  = array();
		for ( $i = 0; $i < 20 && '' !== $next; $i++ ) {
			if ( $next === $source || isset( $seen[ $next ] ) ) {
				return true;
			}
			$seen[ $next ] = true;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only chain check.
			$following = $wpdb->get_var( $wpdb->prepare( "SELECT target_url FROM {$table} WHERE source_path = %s", $next ) );
			if ( null === $following ) {
				return false;
			}
			$following = (string) $following;
			$next      = self::normalize_path( '/' === substr( $following, 0, 1 ) ? (string) strtok( $following, '?#' ) : $following );
		}
		return '' !== $next;
	}

	/**
	 * Insert or replace one rule after validation.
	 *
	 * @param string $source Raw source.
	 * @param string $target Raw target.
	 * @param int    $status 301 or 302.
	 * @return string Result code: 'added', 'invalid_source', 'invalid_target', 'loop', 'limit' or 'db_error'.
	 */
	public static function add_rule( $source, $target, $status ) {
		$source = self::normalize_path( is_string( $source ) ? rawurldecode( $source ) : '' );
		if ( '' === $source || preg_match( '#^/(wp-admin|wp-json|wp-login\.php)#', $source ) ) {
			return 'invalid_source';
		}
		$target = self::sanitize_target( $target );
		if ( '' === $target ) {
			return 'invalid_target';
		}
		$status = in_array( (int) $status, array( 301, 302 ), true ) ? (int) $status : 301;
		if ( self::creates_loop( $source, $target ) ) {
			return 'loop';
		}
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_redirects_table_name();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin writes to the plugin's own table.
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_path = %s", $source ) );
		if ( null === $exists && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) >= self::RULE_LIMIT ) {
			return 'limit';
		}
		if ( null !== $exists ) {
			$result = $wpdb->update(
				$table,
				array(
					'target_url'  => $target,
					'status_code' => $status,
				),
				array( 'id' => (int) $exists ),
				array( '%s', '%d' ),
				array( '%d' )
			);
		} else {
			$result = $wpdb->insert(
				$table,
				array(
					'source_path' => $source,
					'target_url'  => $target,
					'status_code' => $status,
					'hits'        => 0,
					'created_at'  => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%d', '%d', '%s' )
			);
		}
		if ( false === $result ) {
			return 'db_error';
		}
		// The path now redirects, so it is no longer a 404.
		$wpdb->delete( Argus_Panoptes_Data_Store::get_not_found_table_name(), array( 'request_path' => $source ), array( '%s' ) );
		// phpcs:enable
		self::refresh_count();
		return 'added';
	}

	/** Cache the rule count in an autoloaded option. */
	public static function refresh_count() {
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_redirects_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Count of the plugin's own table.
		update_option( self::COUNT_OPTION, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), true );
	}

	/**
	 * Return rules for the admin table.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_rules() {
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_redirects_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin listing of the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY source_path ASC LIMIT %d", self::RULE_LIMIT ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Return logged 404 paths, most frequent first.
	 *
	 * @param int $limit Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_log( $limit = 200 ) {
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_not_found_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin listing of the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY hits DESC, last_seen DESC LIMIT %d", max( 1, (int) $limit ) ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Verify capability and the task nonce.
	 *
	 * @param string $task Task key.
	 */
	private function authorize( $task ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage redirects.', 'argus-seo' ) );
		}
		check_admin_referer( self::ACTION . '_' . $task );
	}

	/**
	 * Redirect back to the admin screen with a result code.
	 *
	 * @param string $result Result code.
	 */
	private function back( $result ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'argus-seo-redirects',
					'argus_result' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Handle the add/update form. */
	public function handle_add() {
		$this->authorize( 'add' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- authorize() verifies the task nonce and capability.
		// Both values are validated by add_rule(); sanitize_text_field() would strip percent-encoded slugs.
		$source = isset( $_POST['source'] ) && is_string( $_POST['source'] ) ? trim( wp_unslash( $_POST['source'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$target = isset( $_POST['target'] ) && is_string( $_POST['target'] ) ? trim( wp_unslash( $_POST['target'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$status = isset( $_POST['status_code'] ) ? absint( $_POST['status_code'] ) : 301;
		// phpcs:enable
		$this->back( self::add_rule( $source, $target, $status ) );
	}

	/** Delete one rule. */
	public function handle_delete() {
		$this->authorize( 'delete' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- authorize() verifies the task nonce and capability.
		global $wpdb;
		$id = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
		// phpcs:enable
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin delete on the plugin's own table.
		$wpdb->delete( Argus_Panoptes_Data_Store::get_redirects_table_name(), array( 'id' => $id ), array( '%d' ) );
		self::refresh_count();
		$this->back( 'deleted' );
	}

	/** Remove every 404 row. */
	public function handle_clear_log() {
		$this->authorize( 'clear_log' );
		global $wpdb;
		$table = Argus_Panoptes_Data_Store::get_not_found_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin clear of the plugin's own table.
		$wpdb->query( "DELETE FROM {$table}" );
		$this->back( 'log_cleared' );
	}

	/** Remove one 404 row. */
	public function handle_delete_log() {
		$this->authorize( 'delete_log' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- authorize() verifies the task nonce and capability.
		global $wpdb;
		$id = isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0;
		// phpcs:enable
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin delete on the plugin's own table.
		$wpdb->delete( Argus_Panoptes_Data_Store::get_not_found_table_name(), array( 'id' => $id ), array( '%d' ) );
		$this->back( 'log_deleted' );
	}

	/** Render the admin screen. */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage redirects.', 'argus-seo' ) );
		}
		Argus_Panoptes_Data_Store::maybe_install();
		self::refresh_count();
		$action_prefix = self::ACTION;
		$rules         = self::get_rules();
		$log           = self::get_log();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display state.
		$result  = isset( $_GET['argus_result'] ) ? sanitize_key( wp_unslash( $_GET['argus_result'] ) ) : '';
		$prefill = isset( $_GET['source'] ) && is_string( $_GET['source'] ) ? self::normalize_path( rawurldecode( wp_unslash( $_GET['source'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalize_path() validates.
		// phpcs:enable
		$log_enabled = (bool) Argus_Panoptes_Settings::get_option( 'not_found_log_enabled' );
		require ARGUS_PANOPTES_PATH . 'admin/views/redirects.php';
	}
}
