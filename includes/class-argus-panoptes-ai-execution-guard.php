<?php
/**
 * Owned, site-scoped lease and per-scan outbound attempt budget.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A lease is an execution permit, never a daily/account spending guarantee. */
final class Argus_Panoptes_AI_Execution_Guard {
	private const OPTION = 'argus_panoptes_ai_scan_lease';
	private const TTL    = 300;
	/**
	 * Request-local execution state.
	 *
	 * @var string
	 */
	private $table;
	/**
	 * Request-local execution state.
	 *
	 * @var string
	 */
	private $value;
	/**
	 * Request-local execution state.
	 *
	 * @var string
	 */
	private $owner;
	/**
	 * Request-local execution state.
	 *
	 * @var string
	 */
	private $origin;
	/**
	 * Request-local execution state.
	 *
	 * @var int
	 */
	private $limit;
	/**
	 * Request-local execution state.
	 *
	 * @var int
	 */
	private $attempts = 0;
	/**
	 * Request-local execution state.
	 *
	 * @var string
	 */
	private $error = '';
	/**
	 * Queue job ID and unguessable worker token, empty for ordinary scans.
	 *
	 * @var array
	 */
	private $job = array();

	/** Prevent unowned permits. */
	private function __construct() {}

	/**
	 * Acquire only for an explicitly authorized scan.
	 *
	 * @param bool   $consent Explicit authorization.
	 * @param string $origin Manual or scheduled.
	 * @param int    $limit Maximum HTTP attempts in this scan.
	 * @param array  $job Queue authorization, empty for ordinary scans.
	 * @return self|WP_Error
	 */
	public static function acquire( $consent, $origin, $limit, $job = array() ) {
		global $wpdb;
		$guard         = new self();
		$guard->table  = $wpdb->options;
		$guard->origin = $origin;
		$guard->job    = $job;
		$guard->limit  = max( 1, min( 100, (int) $limit ) );
		if ( true !== $consent || ! $guard->consent_is_current() ) {
			return new WP_Error( 'argus_ai_consent', __( 'AI scan skipped: current authorization is unavailable.', 'argus-seo' ) );
		}
		$now = (int) $wpdb->get_var( 'SELECT UNIX_TIMESTAMP()' );
		if ( $now <= 0 || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'argus_ai_storage', __( 'AI scan skipped: lease storage could not be verified.', 'argus-seo' ) );
		}
		$guard->owner = wp_generate_uuid4();
		$guard->value = $guard->owner . '|' . ( $now + self::TTL );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress-owned site options table; all values prepared.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$guard->table} (option_name,option_value,autoload) VALUES (%s,%s,%s)", self::OPTION, $guard->value, 'no' ) );
		if ( false === $inserted ) {
			return new WP_Error( 'argus_ai_storage', __( 'AI scan skipped: lease storage could not be verified.', 'argus-seo' ) );
		}
		if ( 1 !== $inserted ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed site table and prepared option name.
			$old   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$guard->table} WHERE option_name=%s", self::OPTION ) );
			$parts = is_string( $old ) ? explode( '|', $old ) : array();
			if ( ! empty( $wpdb->last_error ) || 2 !== count( $parts ) || ! ctype_digit( $parts[1] ) || (int) $parts[1] > $now ) {
				return new WP_Error( 'argus_ai_busy', __( 'AI scan skipped: another scan owns the site lease, or its state could not be verified.', 'argus-seo' ) );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Compare-and-replace prevents stealing a renewed lease.
			if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$guard->table} SET option_value=%s WHERE option_name=%s AND option_value=%s AND CAST(SUBSTRING_INDEX(option_value, '|', -1) AS UNSIGNED) <= UNIX_TIMESTAMP()", $guard->value, self::OPTION, $old ) ) ) {
				return new WP_Error( 'argus_ai_busy', __( 'AI scan skipped: another scan acquired the site lease.', 'argus-seo' ) );
			}
		}
		return $guard;
	}

	/** Return current consent, deliberately bypassing request-memoized settings. */
	public function consent_is_current() {
		global $wpdb;
		if ( $wpdb->options !== $this->table ) {
			return false;
		}
		Argus_Panoptes_Data_Store::refresh_settings();
		$options = Argus_Panoptes_Settings::get_options();
		if ( ! empty( $wpdb->last_error ) || ! isset( $options['ai_analysis_mode'] ) || ! in_array( $options['ai_analysis_mode'], array( 'hybrid', 'ai' ), true ) ) {
			return false;
		}
		$this->limit = min( $this->limit, max( 0, (int) ( $options['ai_analysis_item_limit'] ?? 0 ) ) );
		if ( 'background' === $this->origin ) {
			return class_exists( 'Argus_Panoptes_AI_Jobs' ) && Argus_Panoptes_AI_Jobs::permit( $this->job, false );
		}
		if ( 'scheduled' === $this->origin ) {
			return in_array( $options['scheduled_ai_enabled'] ?? false, array( true, 1, '1' ), true ) && 'disabled' !== Argus_Panoptes_Scheduler::get_selected_frequency( $options );
		}
		return 'manual' === $this->origin && current_user_can( 'manage_options' );
	}

	/** Verify ownership and refresh before any new outbound work. */
	public function refresh() {
		global $wpdb;
		if ( ! $this->consent_is_current() ) {
			$this->error = 'argus_ai_consent';
			return false;
		}
		$now   = (int) $wpdb->get_var( 'SELECT UNIX_TIMESTAMP()' );
		$parts = explode( '|', $this->value );
		if ( $now <= 0 || ! empty( $wpdb->last_error ) || 2 !== count( $parts ) || (int) $parts[1] <= $now ) {
			$this->error = 'argus_ai_lease_lost';
			return false;
		}
		$new = $this->owner . ':' . wp_generate_uuid4() . '|' . ( $now + self::TTL );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic owner/value match; table captured from WordPress.
		if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET option_value=%s WHERE option_name=%s AND option_value=%s AND CAST(SUBSTRING_INDEX(option_value, '|', -1) AS UNSIGNED) > UNIX_TIMESTAMP()", $new, self::OPTION, $this->value ) ) ) {
			$this->error = 'argus_ai_lease_lost';
			return false;
		}
		$this->value = $new;
		return true;
	}

	/** Count attempts immediately before HTTP; failures are not refunded. */
	public function reserve_attempt() {
		if ( ! $this->refresh() ) {
			return false;
		}
		if ( $this->attempts >= $this->limit ) {
			$this->error = 'argus_ai_limit';
			return false;
		}
		if ( 'background' === $this->origin && ! Argus_Panoptes_AI_Jobs::permit( $this->job, true ) ) {
			$this->error = 'argus_ai_limit';
			return false;
		}
		++$this->attempts;
		return true;
	}

	/** Release only the exact lease owned by this instance. */
	public function release() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Compare-and-delete cannot release a replacement owner's lease.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table} WHERE option_name=%s AND option_value=%s", self::OPTION, $this->value ) );
	}

	/** Return fixed outcome category, never provider errors or secrets. */
	public function get_error() {
		return $this->error;
	}

	/** Return actual attempted requests in this scan. */
	public function get_attempts() {
		return $this->attempts;
	}
}
