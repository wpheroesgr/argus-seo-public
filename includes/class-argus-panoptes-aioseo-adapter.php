<?php
/**
 * Narrow AIOSEO post metadata adapter.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Keep AIOSEO the only frontend SEO renderer. */
final class Argus_Panoptes_AIOSEO_Adapter {
	/**
	 * Request-local import failure; never stores database error text.
	 *
	 * @var bool
	 */
	private static $import_error = false;

	/** Mark a failed import read without retaining error text. */
	public static function mark_import_error() {
		self::$import_error = true;
	}

	/** Return whether any import query in this request failed. */
	public static function has_import_error() {
		return self::$import_error;
	}

	/** Return whether the inspected provider contract is available. */
	public static function is_available() {
		return defined( 'AIOSEO_VERSION' ) && '5.0.5.1' === AIOSEO_VERSION
			&& function_exists( 'aioseo' )
			&& isset( aioseo()->pro ) && false === aioseo()->pro
			&& is_callable( array( 'AIOSEO\Plugin\Common\Models\Post', 'savePost' ) )
			&& isset( aioseo()->access ) && is_callable( array( aioseo()->access, 'hasCapability' ) );
	}

	/**
	 * Read raw fields without invoking provider lazy migrations.
	 *
	 * @param int $post_id Post ID.
	 * @return array|false Raw metadata or failure.
	 */
	public static function read( $post_id ) {
		global $wpdb;
		if ( ! self::is_available() || $post_id <= 0 ) {
			return false;
		}
		$table = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed provider table; ID is prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, description FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			return false;
		}
		return array(
			'seo_title'        => isset( $row['title'] ) ? (string) $row['title'] : '',
			'meta_description' => isset( $row['description'] ) ? (string) $row['description'] : '',
		);
	}

	/**
	 * Explicit patch through AIOSEO's own sanitizer, model and cache hooks.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $title Raw title/template.
	 * @param string $description Raw description/template.
	 * @return array|false Persisted raw values or failure.
	 */
	public static function write( $post_id, $title, $description ) {
		if ( ! self::is_available() || ! current_user_can( 'edit_post', $post_id )
			|| ! aioseo()->access->hasCapability( 'aioseo_page_general_settings' ) ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, Argus_Panoptes_Settings::get_supported_analysis_post_types(), true ) ) {
			return false;
		}
		$before = self::read( $post_id );
		if ( false === $before ) {
			return false;
		}
		$mirrors = array();
		foreach ( array( '_aioseo_title', '_aioseo_description' ) as $key ) {
			$mirrors[ $key ] = array(
				'exists' => metadata_exists( 'post', $post_id, $key ),
				'value'  => get_post_meta( $post_id, $key, true ),
			);
		}
		$expected_title       = trim( $title );
		$expected_description = trim( $description );
		try {
			// AIOSEO normalizes a raw field equal to its global template to NULL.
			$expected_title       = trim( $title );
			$expected_description = trim( $description );
			if ( trim( aioseo()->meta->title->getPostTypeTitle( $post->post_type ) ) === $expected_title ) {
				$expected_title = '';
			}
			if ( trim( aioseo()->meta->description->getPostTypeDescription( $post->post_type ) ) === $expected_description ) {
				$expected_description = '';
			}
			$result = \AIOSEO\Plugin\Common\Models\Post::savePost(
				$post_id,
				array(
					'title'       => $title,
					'description' => $description,
				)
			);
			if ( null !== $result && true !== $result ) {
				self::restore_failed_mirrors( $post_id, $before, $mirrors, $expected_title, $expected_description );
				return false;
			}
			$actual = self::read( $post_id );
			if ( false === $actual ) {
				return false;
			}

			return $actual['seo_title'] === $expected_title && $actual['meta_description'] === $expected_description ? $actual : false;
		} catch ( \Throwable $error ) {
			self::restore_failed_mirrors( $post_id, $before, $mirrors, $expected_title, $expected_description );
			// Provider exception text may contain private data; do not persist or expose it.
			return false;
		}
	}

	/**
	 * Undo only our failed localization mirror changes, never newer primary data.
	 *
	 * @param int    $post_id Post ID.
	 * @param array  $before Primary fields before the attempt.
	 * @param array  $mirrors Previous localization mirrors.
	 * @param string $title Requested title.
	 * @param string $description Requested description.
	 */
	private static function restore_failed_mirrors( $post_id, $before, $mirrors, $title, $description ) {
		if ( self::read( $post_id ) !== $before ) {
			return;
		}
		foreach ( array(
			'_aioseo_title'       => trim( $title ),
			'_aioseo_description' => trim( $description ),
		) as $key => $attempted ) {
			$current = get_post_meta( $post_id, $key, true );
			// Do not overwrite another writer or a provider filter's different value.
			if ( $current !== $attempted || $current === $mirrors[ $key ]['value'] ) {
				continue;
			}
			if ( $mirrors[ $key ]['exists'] ) {
				update_post_meta( $post_id, $key, wp_slash( $mirrors[ $key ]['value'] ), $current );
			} else {
				delete_post_meta( $post_id, $key, wp_slash( $current ) );
			}
		}
	}

	/**
	 * Find raw provider fields missing from the Argus mirror.
	 *
	 * @param string[] $post_types Supported types.
	 * @param int      $limit Batch limit; zero counts only.
	 * @param int      $after Only posts with a higher ID.
	 * @return array|int Post IDs or count.
	 */
	public static function import_candidates( $post_types, $limit = 0, $after = 0 ) {
		global $wpdb;
		if ( ! self::is_available() || empty( $post_types ) ) {
			return $limit > 0 ? array() : 0;
		}
		$table  = $wpdb->prefix . 'aioseo_posts';
		$native = Argus_Panoptes_Data_Store::get_content_meta_table_name();
		$types  = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );
		$select = $limit > 0 ? 'p.ID' : 'COUNT(*)';
		$query  = "SELECT {$select} FROM {$wpdb->posts} p INNER JOIN {$table} a ON a.post_id = p.ID
			LEFT JOIN {$native} cm ON cm.post_id = p.ID
			WHERE p.post_type IN ({$types}) AND p.post_status NOT IN ('auto-draft','trash')
			AND p.ID > %d
			AND ((COALESCE(cm.seo_title,'') = '' AND COALESCE(a.title,'') <> '')
			OR (COALESCE(cm.meta_description,'') = '' AND COALESCE(a.description,'') <> ''))";
		$params = array_merge( $post_types, array( (int) $after ) );
		if ( $limit > 0 ) {
			$query   .= ' ORDER BY p.ID ASC LIMIT %d';
			$params[] = min( 50, $limit );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifiers fixed above; type values and limit prepared.
		$sql = $wpdb->prepare( $query, $params );
		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above.
			$ids                = (array) $wpdb->get_col( $sql );
			self::$import_error = self::$import_error || ! empty( $wpdb->last_error );
			return $ids;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above.
		$count              = (int) $wpdb->get_var( $sql );
		self::$import_error = self::$import_error || ! empty( $wpdb->last_error );
		return $count;
	}
}
