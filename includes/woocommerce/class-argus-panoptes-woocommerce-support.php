<?php
/**
 * WooCommerce-aware support services.
 *
 * @package Argus_Panoptes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep WooCommerce and product-catalog logic isolated from the generic site analyzer.
 */
final class Argus_Panoptes_WooCommerce_Support {

	/**
	 * WooCommerce core page option keys keyed by readable labels.
	 *
	 * @var array<string, string>
	 */
	private const CORE_PAGE_OPTIONS = array(
		'shop'       => 'woocommerce_shop_page_id',
		'cart'       => 'woocommerce_cart_page_id',
		'checkout'   => 'woocommerce_checkout_page_id',
		'my_account' => 'woocommerce_myaccount_page_id',
	);

	/**
	 * Return the site profile when product or WooCommerce signals are detected.
	 *
	 * @param int $product_count Published product count.
	 * @return array<string, mixed>
	 */
	public function detect_site_profile( $product_count ) {
		$has_product_cpt = post_type_exists( 'product' );
		$is_woocommerce  = class_exists( 'WooCommerce' ) || function_exists( 'WC' );

		if ( $is_woocommerce || ( $has_product_cpt && taxonomy_exists( 'product_cat' ) ) ) {
			return array(
				'type'        => 'ecommerce',
				'label'       => __( 'E-commerce site', 'argus-seo' ),
				'description' => __( 'WooCommerce or a store-ready product catalog is active. Panoptes analyzes pages, articles, and products.', 'argus-seo' ),
				'reason'      => __( 'A product catalog with store signals was detected, so product-level checks are enabled.', 'argus-seo' ),
				'post_types'  => array( 'page', 'post', 'product' ),
			);
		}

		if ( $has_product_cpt && $product_count > 0 ) {
			return array(
				'type'        => 'product-showcase',
				'label'       => __( 'Product presentation site', 'argus-seo' ),
				'description' => __( 'Product presentation content was detected without a full e-commerce stack. Panoptes analyzes pages, articles, and product entries.', 'argus-seo' ),
				'reason'      => __( 'Published product entries were found, so product pages are included in the audit.', 'argus-seo' ),
				'post_types'  => array( 'page', 'post', 'product' ),
			);
		}

		return array();
	}

	/**
	 * Return normalized product issue definitions for a product post.
	 *
	 * @param int    $post_id      Product post ID.
	 * @param string $profile_type Site profile type.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_product_issues( $post_id, $profile_type ) {
		$issues           = array();
		$price            = trim( (string) get_post_meta( $post_id, '_price', true ) );
		$regular_price    = trim( (string) get_post_meta( $post_id, '_regular_price', true ) );
		$sale_price       = trim( (string) get_post_meta( $post_id, '_sale_price', true ) );
		$sku              = trim( (string) get_post_meta( $post_id, '_sku', true ) );
		$stock_status     = trim( (string) get_post_meta( $post_id, '_stock_status', true ) );
		$gallery_ids      = trim( (string) get_post_meta( $post_id, '_product_image_gallery', true ) );
		$product_type     = $this->get_product_type( $post_id );
		$product_attrs    = get_post_meta( $post_id, '_product_attributes', true );
		$has_attributes   = is_array( $product_attrs ) && ! empty( $product_attrs );
		$category_ids     = taxonomy_exists( 'product_cat' ) ? wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) ) : array();
		$has_categories   = is_array( $category_ids ) && ! empty( $category_ids );
		$deduction_factor = 'ecommerce' === $profile_type ? 1 : 0.75;

		if ( '' === $price ) {
			$issues[] = $this->build_issue_definition(
				'critical',
				(int) round( 30 * $deduction_factor ),
				__( 'Missing active price', 'argus-seo' ),
				__( 'This product is published without an active price, which weakens product SEO and can block buying intent.', 'argus-seo' )
			);
		}

		if ( '' === $sku ) {
			$issues[] = $this->build_issue_definition(
				'notice',
				5,
				__( 'Missing SKU', 'argus-seo' ),
				__( 'A SKU is not required for ranking, but it improves catalog hygiene, feed mapping, and operational consistency.', 'argus-seo' )
			);
		}

		if ( taxonomy_exists( 'product_cat' ) && ! $has_categories ) {
			$issues[] = $this->build_issue_definition(
				'warning',
				12,
				__( 'Missing product category', 'argus-seo' ),
				__( 'This product is not assigned to any product category, which weakens navigation, merchandising, and category-level SEO coverage.', 'argus-seo' )
			);
		}

		if ( ! $has_attributes ) {
			$issues[] = $this->build_issue_definition(
				'notice',
				6,
				__( 'Missing product attributes', 'argus-seo' ),
				__( 'Structured attributes help users compare products and can improve category filters and shopping data quality.', 'argus-seo' )
			);
		}

		if ( '' === $gallery_ids ) {
			$issues[] = $this->build_issue_definition(
				'notice',
				5,
				__( 'No gallery images', 'argus-seo' ),
				__( 'The product has no gallery images beyond the featured image, which limits rich product detail and merchandising depth.', 'argus-seo' )
			);
		}

		if ( '' === $stock_status ) {
			$issues[] = $this->build_issue_definition(
				'warning',
				10,
				__( 'Missing stock status', 'argus-seo' ),
				__( 'This product does not expose a stock status, which weakens product data completeness for store and feed integrations.', 'argus-seo' )
			);
		} elseif ( 'outofstock' === $stock_status && 'ecommerce' === $profile_type ) {
			$issues[] = $this->build_issue_definition(
				'notice',
				3,
				__( 'Product is out of stock', 'argus-seo' ),
				__( 'Out-of-stock products can still rank, but they often need substitute links, restock messaging, or related-product handling.', 'argus-seo' )
			);
		}

		if ( 'variable' === $product_type && ! $has_attributes ) {
			$issues[] = $this->build_issue_definition(
				'warning',
				14,
				__( 'Variable product without attributes', 'argus-seo' ),
				__( 'A variable product should expose usable variation attributes so the product page can explain options clearly.', 'argus-seo' )
			);
		}

		if ( '' !== $sale_price && '' === $regular_price ) {
			$issues[] = $this->build_issue_definition(
				'warning',
				8,
				__( 'Sale price without regular price', 'argus-seo' ),
				__( 'This product has a sale price but no regular price, which can lead to inconsistent pricing presentation.', 'argus-seo' )
			);
		}

		return $issues;
	}

	/**
	 * Return structured product data for AI prompts when applicable.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type slug.
	 * @return array<string, mixed>
	 */
	public function get_product_ai_context( $post_id, $post_type ) {
		if ( 'product' !== $post_type ) {
			return array();
		}

		$categories = taxonomy_exists( 'product_cat' ) ? wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) ) : array();

		return array(
			'price'         => trim( (string) get_post_meta( $post_id, '_price', true ) ),
			'regular_price' => trim( (string) get_post_meta( $post_id, '_regular_price', true ) ),
			'sale_price'    => trim( (string) get_post_meta( $post_id, '_sale_price', true ) ),
			'sku'           => trim( (string) get_post_meta( $post_id, '_sku', true ) ),
			'stock_status'  => trim( (string) get_post_meta( $post_id, '_stock_status', true ) ),
			'product_type'  => $this->get_product_type( $post_id ),
			'categories'    => is_array( $categories ) && ! is_wp_error( $categories ) ? array_values( array_map( 'strval', $categories ) ) : array(),
		);
	}

	/**
	 * Return the first available taxonomy term name for a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return string
	 */
	public function get_primary_term_name( $post_id, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}

		$terms = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		return $this->normalize_whitespace( (string) reset( $terms ) );
	}

	/**
	 * Return a plain-text product price label when available.
	 *
	 * @param int $post_id Product post ID.
	 * @return string
	 */
	public function get_product_price_label( $post_id ) {
		$price = trim( (string) get_post_meta( $post_id, '_price', true ) );

		if ( '' === $price ) {
			return '';
		}

		if ( function_exists( 'wc_price' ) ) {
			return $this->normalize_whitespace( wp_strip_all_tags( wc_price( (float) $price ) ) );
		}

		return $price;
	}

	/**
	 * Return whether a post is one of the template-driven WooCommerce core pages.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type slug.
	 * @return bool
	 */
	public function is_core_store_page( $post_id, $post_type ) {
		if ( 'page' !== $post_type || $post_id <= 0 ) {
			return false;
		}

		foreach ( $this->get_core_store_page_ids() as $core_page_id ) {
			if ( $core_page_id === (int) $post_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return the configured WooCommerce core page IDs.
	 *
	 * @return int[]
	 */
	public function get_core_store_page_ids() {
		$page_ids = array();

		foreach ( self::CORE_PAGE_OPTIONS as $option_name ) {
			$page_id = (int) get_option( $option_name );

			if ( $page_id > 0 ) {
				$page_ids[] = $page_id;
			}
		}

		return array_values( array_unique( $page_ids ) );
	}

	/**
	 * Return the current product type.
	 *
	 * @param int $post_id Product post ID.
	 * @return string
	 */
	public function get_product_type( $post_id ) {
		if ( ! taxonomy_exists( 'product_type' ) ) {
			return 'simple';
		}

		$terms = wp_get_post_terms( $post_id, 'product_type', array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return 'simple';
		}

		return (string) reset( $terms );
	}

	/**
	 * Build a normalized issue definition.
	 *
	 * @param string $severity  Severity level.
	 * @param int    $deduction Score deduction.
	 * @param string $rule      Issue label.
	 * @param string $message   Issue message.
	 * @return array<string, mixed>
	 */
	private function build_issue_definition( $severity, $deduction, $rule, $message ) {
		return array(
			'severity'  => $severity,
			'deduction' => $deduction,
			'rule'      => $rule,
			'message'   => $message,
		);
	}

	/**
	 * Normalize whitespace inside a string.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function normalize_whitespace( $value ) {
		$value = wp_strip_all_tags( (string) $value );
		$value = preg_replace( '/\s+/u', ' ', $value );

		return trim( (string) $value );
	}
}
