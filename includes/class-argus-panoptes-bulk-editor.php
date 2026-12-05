<?php
/**
 * Bulk editor for SEO titles and meta descriptions.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One screen to review and fill titles and descriptions for many entries. No AI involved. */
final class Argus_Panoptes_Bulk_Editor {
	/** Admin-post action and nonce. */
	private const ACTION = 'argus_panoptes_bulk_save';

	/** Rows per page. */
	public const PER_PAGE = 50;

	/** Upper bound of entries scanned when a value filter is active. */
	public const FILTER_SCAN_LIMIT = 1000;

	/** Title length considered long, in characters. */
	public const TITLE_LONG = 60;

	/** Description length considered long, in characters. */
	public const DESCRIPTION_LONG = 160;

	/**
	 * Metadata service.
	 *
	 * @var Argus_Panoptes_SEO_Integrations
	 */
	private $seo;

	/**
	 * Cache purge helper.
	 *
	 * @var Argus_Panoptes_Cache_Compatibility
	 */
	private $cache;

	/**
	 * Constructor.
	 *
	 * @param Argus_Panoptes_SEO_Integrations    $seo   Metadata service.
	 * @param Argus_Panoptes_Cache_Compatibility $cache Cache helper.
	 */
	public function __construct( $seo, $cache ) {
		$this->seo   = $seo;
		$this->cache = $cache;
	}

	/** Register the save handler. */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
	}

	/**
	 * Character length helper.
	 *
	 * @param string $value Text.
	 * @return int
	 */
	private static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value ) : strlen( (string) $value );
	}

	/**
	 * Whether a row matches the value filter.
	 *
	 * @param string $filter      Filter key.
	 * @param string $title       Stored title.
	 * @param string $description Stored description.
	 * @return bool
	 */
	public static function matches_filter( $filter, $title, $description ) {
		$title       = trim( (string) $title );
		$description = trim( (string) $description );
		switch ( $filter ) {
			case 'missing_title':
				return '' === $title;
			case 'missing_description':
				return '' === $description;
			case 'missing_any':
				return '' === $title || '' === $description;
			case 'too_long':
				return self::length( $title ) > self::TITLE_LONG || self::length( $description ) > self::DESCRIPTION_LONG;
			default:
				return true;
		}
	}

	/**
	 * Collect the rows for the current request.
	 *
	 * @param string $post_type Post type.
	 * @param string $filter    Value filter.
	 * @param int    $paged     Page number.
	 * @param string $search    Search term.
	 * @return array{rows: array, total: int, capped: bool}
	 */
	public function get_rows( $post_type, $filter, $paged, $search ) {
		$args   = array(
			'post_type'              => $post_type,
			'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
			's'                      => $search,
		);
		$capped = false;
		if ( 'all' === $filter ) {
			$args['posts_per_page'] = self::PER_PAGE;
			$args['paged']          = $paged;
			$query                  = new WP_Query( $args );
			$posts                  = $query->posts;
			$total                  = (int) $query->found_posts;
			$rows                   = array();
			foreach ( $posts as $post ) {
				$rows[] = $this->row( $post );
			}
			return array(
				'rows'   => $rows,
				'total'  => $total,
				'capped' => false,
			);
		}
		$args['posts_per_page'] = self::FILTER_SCAN_LIMIT;
		$args['no_found_rows']  = false;
		$query                  = new WP_Query( $args );
		$capped                 = (int) $query->found_posts > self::FILTER_SCAN_LIMIT;
		$matched                = array();
		foreach ( $query->posts as $post ) {
			$row = $this->row( $post );
			if ( self::matches_filter( $filter, $row['title'], $row['description'] ) ) {
				$matched[] = $row;
			}
		}
		return array(
			'rows'   => array_slice( $matched, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE ),
			'total'  => count( $matched ),
			'capped' => $capped,
		);
	}

	/**
	 * Build one row from the active metadata target.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function row( $post ) {
		$context = $this->seo->get_meta_context( $post->ID );
		return array(
			'id'          => (int) $post->ID,
			'name'        => get_the_title( $post ),
			'status'      => $post->post_status,
			'link'        => get_permalink( $post ),
			'edit'        => get_edit_post_link( $post->ID, 'raw' ),
			'can_edit'    => current_user_can( 'edit_post', $post->ID ),
			'title'       => (string) ( $context['title'] ?? '' ),
			'description' => (string) ( $context['description'] ?? '' ),
			'unsupported' => ! empty( $context['unsupported'] ),
		);
	}

	/** Render the screen. */
	public function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'argus-seo' ) );
		}
		$post_types = $this->seo->get_supported_post_types();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$filter    = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$saved     = isset( $_GET['argus_saved'] ) ? absint( $_GET['argus_saved'] ) : null;
		$failed    = isset( $_GET['argus_failed'] ) ? absint( $_GET['argus_failed'] ) : 0;
		// phpcs:enable
		if ( ! in_array( $post_type, $post_types, true ) ) {
			$post_type = in_array( 'page', $post_types, true ) ? 'page' : (string) reset( $post_types );
		}
		$filters = array(
			'all'                 => __( 'All', 'argus-seo' ),
			'missing_any'         => __( 'Missing title or description', 'argus-seo' ),
			'missing_title'       => __( 'Missing title', 'argus-seo' ),
			'missing_description' => __( 'Missing description', 'argus-seo' ),
			'too_long'            => __( 'Too long', 'argus-seo' ),
		);
		if ( ! isset( $filters[ $filter ] ) ) {
			$filter = 'all';
		}
		$writable = $this->seo->supports_metadata_operations();
		$data     = '' !== $post_type ? $this->get_rows( $post_type, $filter, $paged, $search ) : array(
			'rows'   => array(),
			'total'  => 0,
			'capped' => false,
		);
		$target   = $this->seo->get_active_integration();
		$label    = ! empty( $target['label'] ) ? $target['label'] : __( 'Argus native metadata', 'argus-seo' );
		$action   = self::ACTION;
		require ARGUS_PANOPTES_PATH . 'admin/views/bulk-editor.php';
	}

	/** Save changed rows only, with per-item capability checks. */
	public function handle_save() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit SEO metadata.', 'argus-seo' ) );
		}
		check_admin_referer( self::ACTION );
		$items    = isset( $_POST['argus_bulk'] ) && is_array( $_POST['argus_bulk'] ) ? wp_unslash( $_POST['argus_bulk'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by update_meta().
		$saved    = 0;
		$failed   = 0;
		$types    = $this->seo->get_supported_post_types();
		$writable = $this->seo->supports_metadata_operations();
		foreach ( $items as $post_id => $fields ) {
			$post_id = absint( $post_id );
			$post    = get_post( $post_id );
			if ( ! $writable || ! $post instanceof WP_Post || ! is_array( $fields ) || ! in_array( $post->post_type, $types, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$title       = isset( $fields['title'] ) && is_string( $fields['title'] ) ? $fields['title'] : '';
			$description = isset( $fields['description'] ) && is_string( $fields['description'] ) ? $fields['description'] : '';
			$orig_title  = isset( $fields['orig_title'] ) && is_string( $fields['orig_title'] ) ? $fields['orig_title'] : '';
			$orig_desc   = isset( $fields['orig_description'] ) && is_string( $fields['orig_description'] ) ? $fields['orig_description'] : '';
			// Unchanged rows are skipped, so the form never overwrites values edited elsewhere in the meantime.
			if ( $title === $orig_title && $description === $orig_desc ) {
				continue;
			}
			$current = $this->seo->get_meta_context( $post_id );
			if ( $title === $orig_title ) {
				$title = (string) ( $current['title'] ?? '' );
			}
			if ( $description === $orig_desc ) {
				$description = (string) ( $current['description'] ?? '' );
			}
			if ( $this->seo->update_meta( $post_id, $title, $description ) ) {
				++$saved;
				$this->cache->purge_post( $post_id );
			} else {
				++$failed;
			}
		}
		$back = isset( $_POST['argus_return'] ) ? esc_url_raw( wp_unslash( $_POST['argus_return'] ) ) : '';
		$back = '' !== $back ? $back : admin_url( 'admin.php?page=argus-seo-bulk' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'argus_saved'  => $saved,
					'argus_failed' => $failed,
				),
				$back
			)
		);
		exit;
	}
}
