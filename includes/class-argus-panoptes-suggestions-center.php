<?php
/**
 * Suggestions center services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the Panoptes suggestions center workflow.
 */
final class Argus_Panoptes_Suggestions_Center {

	/**
	 * Admin post action name.
	 */
	private const ACTION = 'argus_panoptes_handle_suggestions';

	/**
	 * Content items shown per page.
	 */
	private const ITEMS_PER_PAGE = 50;

	/**
	 * Suggestions page slug.
	 */
	private const PAGE_SLUG = 'argus-seo-suggestions';

	/**
	 * SEO integration instance.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo_integrations;

	/**
	 * Cache compatibility instance.
	 *
	 * @var Argus_Panoptes_Cache_Compatibility
	 */
	private $cache_compatibility;

	/**
	 * WooCommerce-aware support instance.
	 *
	 * @var Argus_Panoptes_WooCommerce_Support
	 */
	private $woocommerce_support;

	/**
	 * Set dependencies.
	 *
	 * @param Argus_Panoptes_SEO_Integrations    $seo_integrations    SEO integration service.
	 * @param Argus_Panoptes_Cache_Compatibility $cache_compatibility Cache compatibility service.
	 */
	public function __construct( $seo_integrations, $cache_compatibility ) {
		$this->seo_integrations    = $seo_integrations;
		$this->cache_compatibility = $cache_compatibility;
		$this->woocommerce_support = new Argus_Panoptes_WooCommerce_Support();
	}

	/**
	 * Register action handlers.
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Return the data needed by the suggestions center screen.
	 *
	 * @return array<string, mixed>
	 */
	public function get_view_data() {
		$filters      = $this->get_filters_from_request();
		$statuses     = $this->get_query_statuses_for_filter( $filters['status'] );
		$excluded_ids = $this->woocommerce_support->get_core_store_page_ids();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page_number  = isset( $_GET['suggestion_page'] ) ? max( 1, absint( wp_unslash( $_GET['suggestion_page'] ) ) ) : 1;
		$page         = Argus_Panoptes_Data_Store::get_suggestion_post_ids(
			array(
				'status'           => $statuses,
				'post_type'        => $filters['post_type'],
				'exclude_post_ids' => $excluded_ids,
				'limit'            => self::ITEMS_PER_PAGE,
				'page'             => $page_number,
			)
		);
		$entries      = empty( $page['post_ids'] ) ? array() : Argus_Panoptes_Data_Store::get_suggestion_entries(
			array(
				'status'           => $statuses,
				'post_type'        => $filters['post_type'],
				'exclude_post_ids' => $excluded_ids,
				'post_ids'         => $page['post_ids'],
				'limit'            => count( $page['post_ids'] ) * 10,
			)
		);
		$entries      = $this->filter_entries_for_display( $entries );
		$counts       = $this->get_ui_status_counts( $filters['post_type'] );
		$suggestions  = $this->group_entries_by_post( $entries );
		$integration  = $this->seo_integrations->get_active_integration();
		$target_label = ! empty( $integration['label'] ) ? $integration['label'] : __( 'Argus SEO Native Meta', 'argus-seo' );

		return array(
			'filters'           => $filters,
			'counts'            => $counts,
			'suggestions'       => $suggestions,
			'post_type_choices' => $this->get_post_type_choices(),
			'active_target'     => $target_label,
			'pagination'        => array(
				'current' => $page['page'],
				'total'   => (int) ceil( $page['total'] / self::ITEMS_PER_PAGE ),
			),
			'bulk_actions'      => array(
				'apply'   => __( 'Apply selected', 'argus-seo' ),
				'dismiss' => __( 'Dismiss selected', 'argus-seo' ),
			),
		);
	}

	/**
	 * Return the current admin notice for the suggestions page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notice = isset( $_GET['argus_panoptes_suggestions_notice'] ) ? sanitize_key( wp_unslash( $_GET['argus_panoptes_suggestions_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count = isset( $_GET['argus_panoptes_suggestions_count'] ) ? absint( wp_unslash( $_GET['argus_panoptes_suggestions_count'] ) ) : 0;

		if ( '' === $notice ) {
			return array();
		}

		$messages = array(
			'applied'      => __( 'Panoptes applied the selected suggestions to the active SEO target.', 'argus-seo' ),
			'dismissed'    => __( 'Panoptes dismissed the selected suggestions.', 'argus-seo' ),
			'no_selection' => __( 'Select at least one content item before running a bulk action.', 'argus-seo' ),
			'partial_sync' => __( 'At least one item was saved by the SEO provider but could not be synchronized to the Argus mirror. Affected suggestions were not marked applied; other items may have completed. Reload and retry affected items. Provider metadata has not been rolled back.', 'argus-seo' ),
			'save_failed'  => __( 'At least one item could not be saved and was not marked applied. Other items may have completed. Reload, review the stored values and retry.', 'argus-seo' ),
			'no_matches'   => __( 'Panoptes could not find actionable suggestions for the selected items.', 'argus-seo' ),
		);

		$message = isset( $messages[ $notice ] ) ? $messages[ $notice ] : '';

		if ( '' === $message ) {
			return array();
		}

		if ( $count > 0 && in_array( $notice, array( 'applied', 'dismissed' ), true ) ) {
			/* translators: %d: number of content items updated. */
			$message = sprintf( __( '%1$s Updated items: %2$d.', 'argus-seo' ), $message, $count );
		}

		return array(
			'success' => ! in_array( $notice, array( 'no_selection', 'no_matches', 'partial_sync', 'save_failed' ), true ),
			'message' => $message,
		);
	}

	/**
	 * Handle row and bulk suggestion actions.
	 */
	public function handle_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Panoptes suggestions.', 'argus-seo' ) );
		}

		check_admin_referer( self::ACTION );

		$filters  = $this->get_filters_from_request();
		$action   = isset( $_REQUEST['argus_panoptes_suggestions_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['argus_panoptes_suggestions_action'] ) ) : '';
		$post_ids = $this->get_post_ids_from_request();

		if ( empty( $post_ids ) ) {
			$this->redirect_with_notice( 'no_selection', 0, $filters );
		}

		switch ( $action ) {
			case 'approve':
			case 'apply':
				$count = $this->apply_post_ids( $post_ids );
				$this->log_bulk_action( 'applied', $count, $post_ids, $filters );
				$error  = $this->seo_integrations->get_last_metadata_error();
				$notice = in_array( $error, array( 'partial_sync', 'save_failed' ), true ) ? $error : ( $count > 0 ? 'applied' : 'no_matches' );
				$this->redirect_with_notice( $notice, $count, $filters );
				break;

			case 'dismiss':
				$count = $this->update_post_ids_status( $post_ids, 'dismissed' );
				$this->log_bulk_action( 'dismissed', $count, $post_ids, $filters );
				$this->redirect_with_notice( $count > 0 ? 'dismissed' : 'no_matches', $count, $filters );
				break;
		}

		$this->redirect_with_notice( 'no_matches', 0, $filters );
	}

	/**
	 * Return the admin-post endpoint URL.
	 *
	 * @return string
	 */
	public function get_action_url() {
		return admin_url( 'admin-post.php' );
	}

	/**
	 * Return the suggestions action nonce name.
	 *
	 * @return string
	 */
	public function get_action_nonce() {
		return self::ACTION;
	}

	/**
	 * Group stored suggestion rows by post.
	 *
	 * @param array<int, array<string, mixed>> $entries Suggestion rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function group_entries_by_post( $entries ) {
		$groups = array();

		foreach ( $entries as $entry ) {
			$post_id = isset( $entry['post_id'] ) ? (int) $entry['post_id'] : 0;
			$post    = get_post( $post_id );

			if ( ! $post instanceof WP_Post || $this->should_skip_post( $post ) ) {
				continue;
			}

			if ( ! isset( $groups[ $post_id ] ) ) {
				$meta_context       = $this->seo_integrations->get_meta_context( $post_id );
				$groups[ $post_id ] = array(
					'post_id'             => $post_id,
					'post_type'           => $post->post_type,
					'post_type_label'     => $this->get_post_type_label( $post->post_type ),
					'title'               => get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'argus-seo' ),
					'edit_link'           => get_edit_post_link( $post_id, '' ),
					'view_link'           => 'publish' === $post->post_status ? get_permalink( $post_id ) : '',
					'integration_label'   => isset( $meta_context['integration_label'] ) ? (string) $meta_context['integration_label'] : __( 'Argus SEO Native Meta', 'argus-seo' ),
					'current_title'       => isset( $meta_context['title'] ) ? (string) $meta_context['title'] : '',
					'current_description' => isset( $meta_context['description'] ) ? (string) $meta_context['description'] : '',
					'suggestions'         => array(),
					'latest_scan_id'      => 0,
					'updated_at'          => isset( $entry['updated_at'] ) ? (string) $entry['updated_at'] : '',
				);
			}

			$groups[ $post_id ]['suggestions'][ $entry['suggestion_type'] ] = array(
				'text'       => isset( $entry['suggested_value'] ) ? (string) $entry['suggested_value'] : '',
				'length'     => isset( $entry['value_length'] ) ? (int) $entry['value_length'] : 0,
				'status'     => isset( $entry['status'] ) ? (string) $entry['status'] : 'pending',
				'source'     => isset( $entry['source'] ) ? (string) $entry['source'] : 'panoptes',
				'provider'   => isset( $entry['provider'] ) ? (string) $entry['provider'] : '',
				'model'      => isset( $entry['model'] ) ? (string) $entry['model'] : '',
				'scan_id'    => isset( $entry['scan_id'] ) ? (int) $entry['scan_id'] : 0,
				'updated_at' => isset( $entry['updated_at'] ) ? (string) $entry['updated_at'] : '',
			);

			if ( ! empty( $entry['scan_id'] ) ) {
				$groups[ $post_id ]['latest_scan_id'] = (int) $entry['scan_id'];
			}

			if ( ! empty( $entry['updated_at'] ) && $entry['updated_at'] > $groups[ $post_id ]['updated_at'] ) {
				$groups[ $post_id ]['updated_at'] = (string) $entry['updated_at'];
			}
		}

		foreach ( $groups as $post_id => $group ) {
			$status                             = $this->get_group_status( $group['suggestions'] );
			$groups[ $post_id ]['status']       = $status;
			$groups[ $post_id ]['status_label'] = ucfirst( $status );
			$groups[ $post_id ]['status_tone']  = $status;
		}

		return array_values( $groups );
	}

	/**
	 * Remove entries that belong to WooCommerce system pages or missing posts.
	 *
	 * @param array<int, array<string, mixed>> $entries Raw suggestion entries.
	 * @return array<int, array<string, mixed>>
	 */
	private function filter_entries_for_display( $entries ) {
		return array_values(
			array_filter(
				$entries,
				function ( $entry ) {
					$post_id = isset( $entry['post_id'] ) ? (int) $entry['post_id'] : 0;
					$post    = get_post( $post_id );

					return $post instanceof WP_Post && ! $this->should_skip_post( $post );
				}
			)
		);
	}

	/**
	 * Return whether a post should be hidden from the Suggestions Center.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private function should_skip_post( $post ) {
		return 'page' === $post->post_type && $this->woocommerce_support->is_core_store_page( (int) $post->ID, $post->post_type );
	}

	/**
	 * Return the current status filter set.
	 *
	 * @return array<string, string>
	 */
	private function get_filters_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_REQUEST['suggestion_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['suggestion_status'] ) ) : 'pending';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_type      = isset( $_REQUEST['suggestion_post_type'] ) ? sanitize_key( wp_unslash( $_REQUEST['suggestion_post_type'] ) ) : '';
		$valid_statuses = array_merge( array( 'all' ), array( 'pending', 'applied', 'dismissed' ) );
		$post_types     = $this->seo_integrations->get_supported_post_types();

		if ( 'approved' === $status ) {
			$status = 'pending';
		}

		if ( ! in_array( $status, $valid_statuses, true ) ) {
			$status = 'pending';
		}

		if ( '' !== $post_type && ! in_array( $post_type, $post_types, true ) ) {
			$post_type = '';
		}

		return array(
			'status'    => $status,
			'post_type' => $post_type,
		);
	}

	/**
	 * Return selected post IDs from the current request.
	 *
	 * @return int[]
	 */
	private function get_post_ids_from_request() {
		$post_ids = array();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce is verified in handle_request() before this helper is used.
		if ( isset( $_REQUEST['argus_panoptes_post_ids'] ) ) {
			$post_ids = array_map( 'absint', (array) wp_unslash( $_REQUEST['argus_panoptes_post_ids'] ) );
		}

		if ( isset( $_REQUEST['post_id'] ) ) {
			$post_ids[] = absint( wp_unslash( $_REQUEST['post_id'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
		$post_ids = array_values( array_filter( $post_ids, array( $this, 'is_allowed_post_id' ) ) );

		return $post_ids;
	}

	/**
	 * Update pending suggestions for a set of posts; applied ones keep their status.
	 *
	 * @param int[]  $post_ids Post IDs.
	 * @param string $status   New status.
	 * @return int
	 */
	private function update_post_ids_status( $post_ids, $status ) {
		$count = 0;

		foreach ( $post_ids as $post_id ) {
			if ( Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, $status, array(), array( 'pending', 'approved' ) ) > 0 ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Apply actionable suggestions for a set of posts.
	 *
	 * @param int[] $post_ids Post IDs.
	 * @return int
	 */
	private function apply_post_ids( $post_ids ) {
		$count = 0;

		foreach ( $post_ids as $post_id ) {
			if ( $this->apply_suggestions_for_post( $post_id ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Apply actionable suggestions for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function apply_suggestions_for_post( $post_id ) {
		if ( ! $this->seo_integrations->supports_metadata_operations() ) {
			return false;
		}
		if ( ! $this->is_allowed_post_id( $post_id ) ) {
			return false;
		}

		$suggestions = Argus_Panoptes_Data_Store::get_suggestions_for_post( $post_id );

		if ( empty( $suggestions ) ) {
			return false;
		}

		$meta_context = $this->seo_integrations->get_meta_context( $post_id );
		if ( ! empty( $meta_context['unsupported'] ) ) {
			return false;
		}
		$title       = ! empty( $suggestions['title']['text'] ) ? (string) $suggestions['title']['text'] : ( isset( $meta_context['title'] ) ? (string) $meta_context['title'] : '' );
		$description = ! empty( $suggestions['description']['text'] ) ? (string) $suggestions['description']['text'] : ( isset( $meta_context['description'] ) ? (string) $meta_context['description'] : '' );
		$types       = array();

		if ( ! empty( $suggestions['title']['text'] ) ) {
			$types[] = 'title';
		}

		if ( ! empty( $suggestions['description']['text'] ) ) {
			$types[] = 'description';
		}

		if ( empty( $types ) ) {
			return false;
		}

		if ( false === $this->seo_integrations->update_meta( $post_id, $title, $description ) ) {
			return false;
		}
		$this->cache_compatibility->purge_post( $post_id );
		Argus_Panoptes_Data_Store::update_suggestion_statuses_for_post( $post_id, 'applied', $types );

		return true;
	}

	/**
	 * Return whether the current user may manage suggestions for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_allowed_post_id( $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );

		if ( $post_id <= 0 || ! $post instanceof WP_Post ) {
			return false;
		}

		if ( ! in_array( $post->post_type, $this->seo_integrations->get_supported_post_types(), true ) ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Redirect back to the suggestions page with a notice.
	 *
	 * @param string                $notice  Notice code.
	 * @param int                   $count   Updated row count.
	 * @param array<string, string> $filters Current filters.
	 */
	private function redirect_with_notice( $notice, $count, $filters ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                              => self::PAGE_SLUG,
					'suggestion_status'                 => isset( $filters['status'] ) ? $filters['status'] : 'pending',
					'suggestion_post_type'              => isset( $filters['post_type'] ) ? $filters['post_type'] : '',
					'argus_panoptes_suggestions_notice' => $notice,
					'argus_panoptes_suggestions_count'  => (int) $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Return the dominant group status for a suggestion row.
	 *
	 * @param array<string, array<string, mixed>> $suggestions Suggestions keyed by type.
	 * @return string
	 */
	private function get_group_status( $suggestions ) {
		$priority = array( 'pending', 'applied', 'dismissed' );

		foreach ( $priority as $status ) {
			foreach ( $suggestions as $suggestion ) {
				if ( isset( $suggestion['status'] ) && $status === $this->normalize_status_for_ui( $suggestion['status'] ) ) {
					return $status;
				}
			}
		}

		return 'pending';
	}

	/**
	 * Return selectable post types for the filter UI.
	 *
	 * @return array<string, string>
	 */
	private function get_post_type_choices() {
		$choices = array();

		foreach ( $this->seo_integrations->get_supported_post_types() as $post_type ) {
			$choices[ $post_type ] = $this->get_post_type_label( $post_type );
		}

		return $choices;
	}

	/**
	 * Return a readable label for one post type.
	 *
	 * @param string $post_type Post type slug.
	 * @return string
	 */
	private function get_post_type_label( $post_type ) {
		$object = get_post_type_object( $post_type );

		return $object && ! empty( $object->labels->singular_name ) ? $object->labels->singular_name : ucfirst( $post_type );
	}

	/**
	 * Write one summary log for a bulk suggestions action.
	 *
	 * @param string                $action   Normalized action.
	 * @param int                   $count    Updated items count.
	 * @param int[]                 $post_ids Selected post IDs.
	 * @param array<string, string> $filters  Active filters.
	 */
	private function log_bulk_action( $action, $count, $post_ids, $filters ) {
		if ( $count <= 0 ) {
			return;
		}

		$messages = array(
			'dismissed' => __( 'Panoptes dismissed suggestion items from the Suggestions Center.', 'argus-seo' ),
			'applied'   => __( 'Panoptes applied suggestion items from the Suggestions Center.', 'argus-seo' ),
		);

		$context = array(
			'action'        => $action,
			'updated_items' => $count,
			'post_ids'      => array_slice( array_values( array_map( 'intval', $post_ids ) ), 0, 20 ),
			'filters'       => $filters,
			'active_target' => $this->get_active_target_label(),
		);

		Argus_Panoptes_Logger::info(
			'activity',
			'suggestions_' . $action,
			isset( $messages[ $action ] ) ? $messages[ $action ] : __( 'Panoptes updated suggestion items.', 'argus-seo' ),
			$context
		);
	}

	/**
	 * Return the active SEO storage target label.
	 *
	 * @return string
	 */
	private function get_active_target_label() {
		$integration = $this->seo_integrations->get_active_integration();

		return ! empty( $integration['label'] ) ? (string) $integration['label'] : __( 'Argus SEO Native Meta', 'argus-seo' );
	}

	/**
	 * Return status values to query for the active filter.
	 *
	 * @param string $status Filter status.
	 * @return string[]|string
	 */
	private function get_query_statuses_for_filter( $status ) {
		if ( 'pending' === $status ) {
			return array( 'pending', 'approved' );
		}

		return $status;
	}

	/**
	 * Return suggestion counts shaped for the simplified UI.
	 *
	 * @param string $post_type Optional post type filter.
	 * @return array<string, int>
	 */
	private function get_ui_status_counts( $post_type = '' ) {
		$counts             = Argus_Panoptes_Data_Store::get_suggestion_status_counts( $post_type, $this->woocommerce_support->get_core_store_page_ids() );
		$counts['pending'] += $counts['approved'];
		$counts['approved'] = 0;
		$counts['all']      = $counts['pending'] + $counts['applied'] + $counts['dismissed'];

		return $counts;
	}

	/**
	 * Normalize one legacy suggestion status for the current UI.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	private function normalize_status_for_ui( $status ) {
		return 'approved' === $status ? 'pending' : $status;
	}
}
