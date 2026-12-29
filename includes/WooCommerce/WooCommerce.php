<?php
/**
 * WooCommerce: Product structured data (price, stock, identifiers, brand,
 * ratings and reviews), MPN / brand fields on products, noindex for hidden
 * products and product template variables.
 *
 * @package PolarBear\SeoTool
 */

namespace PolarBear\SeoTool\WooCommerce;

use PolarBear\SeoTool\Core\Settings;
use PolarBear\SeoTool\Meta\Context;
use PolarBear\SeoTool\Meta\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce.
 */
final class WooCommerce {

	/**
	 * Product meta keys of our own fields.
	 */
	const MPN_META   = '_pbseo_mpn';
	const GTIN_META  = '_pbseo_gtin';
	const BRAND_META = '_pbseo_brand';

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( '\WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Registers hooks.
	 *
	 * @param bool $front Whether this plugin prints the page head (not bridge mode).
	 * @return void
	 */
	public function hook( $front ) {
		add_action( 'woocommerce_product_options_sku', array( $this, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_fields' ) );
		add_filter( 'pbseo_variable', array( $this, 'variable' ), 10, 4 );
		add_filter( 'pbseo_sitemap_exclude_posts', array( $this, 'sitemap_exclude' ) );
		if ( ! $front ) {
			return;
		}
		add_filter( 'pbseo_robots', array( $this, 'robots' ), 10, 2 );
		if ( Settings::get( 'woocommerce.product_schema', true ) ) {
			add_filter( 'pbseo_schema_graph', array( $this, 'graph' ), 10, 2 );
			// Our graph already has the product, breadcrumbs and website; skip WooCommerce's copies.
			add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
			add_filter( 'woocommerce_structured_data_breadcrumblist', '__return_empty_array', 99 );
			add_filter( 'woocommerce_structured_data_website', '__return_empty_array', 99 );
		}
	}

	/**
	 * MPN, GTIN and brand fields in the product's Inventory tab.
	 *
	 * @return void
	 */
	public function product_fields() {
		if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
			return;
		}
		wp_nonce_field( 'pbseo_wc_fields', 'pbseo_wc_nonce' );
		woocommerce_wp_text_input(
			array(
				'id'          => 'pbseo_mpn',
				'label'       => __( 'MPN', 'polar-bear-seo-tool' ),
				'desc_tip'    => true,
				'description' => __( 'Manufacturer part number, for product structured data.', 'polar-bear-seo-tool' ),
				'value'       => get_post_meta( get_the_ID(), self::MPN_META, true ),
			)
		);
		if ( ! self::has_native_gtin() ) {
			woocommerce_wp_text_input(
				array(
					'id'          => 'pbseo_gtin',
					'label'       => __( 'GTIN, UPC, EAN or ISBN', 'polar-bear-seo-tool' ),
					'desc_tip'    => true,
					'description' => __( 'Global product number (8, 12, 13 or 14 digits), for product structured data.', 'polar-bear-seo-tool' ),
					'value'       => get_post_meta( get_the_ID(), self::GTIN_META, true ),
				)
			);
		}
		if ( '' === self::brand_taxonomy() ) {
			woocommerce_wp_text_input(
				array(
					'id'          => 'pbseo_brand',
					'label'       => __( 'Brand', 'polar-bear-seo-tool' ),
					'desc_tip'    => true,
					'description' => __( 'Leave empty to use the default brand from the SEO settings.', 'polar-bear-seo-tool' ),
					'value'       => get_post_meta( get_the_ID(), self::BRAND_META, true ),
				)
			);
		}
	}

	/**
	 * Saves the fields.
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public function save_product_fields( $product ) {
		if ( ! isset( $_POST['pbseo_wc_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pbseo_wc_nonce'] ) ), 'pbseo_wc_fields' ) ) {
			return;
		}
		$fields = array(
			'pbseo_mpn'   => self::MPN_META,
			'pbseo_gtin'  => self::GTIN_META,
			'pbseo_brand' => self::BRAND_META,
		);
		foreach ( $fields as $input => $meta ) {
			if ( isset( $_POST[ $input ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $input ] ) );
				if ( self::GTIN_META === $meta ) {
					$value = preg_replace( '/\D/', '', $value );
				}
				$product->update_meta_data( $meta, $value );
			}
		}
	}

	/**
	 * WooCommerce 9.2+ has its own GTIN field.
	 *
	 * @return bool
	 */
	private static function has_native_gtin() {
		return method_exists( '\WC_Product', 'get_global_unique_id' );
	}

	/**
	 * Brand taxonomy in use, or ''.
	 *
	 * @return string
	 */
	public static function brand_taxonomy() {
		$tax = (string) Settings::get( 'woocommerce.brand_taxonomy', '' );
		if ( '' !== $tax ) {
			return taxonomy_exists( $tax ) ? $tax : '';
		}
		foreach ( array( 'product_brand', 'pa_brand' ) as $candidate ) {
			if ( taxonomy_exists( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Product brand name.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function brand( $product ) {
		$id  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$tax = self::brand_taxonomy();
		if ( '' !== $tax ) {
			$terms = get_the_terms( $id, $tax );
			if ( $terms && ! is_wp_error( $terms ) ) {
				return $terms[0]->name;
			}
		}
		$own = (string) get_post_meta( $id, self::BRAND_META, true );
		return '' !== $own ? $own : (string) Settings::get( 'woocommerce.default_brand', '' );
	}

	/**
	 * GTIN of a product (digits only).
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function gtin( $product ) {
		$gtin = self::has_native_gtin() ? (string) $product->get_global_unique_id() : '';
		if ( '' === $gtin ) {
			$gtin = (string) get_post_meta( $product->get_id(), self::GTIN_META, true );
		}
		return preg_replace( '/\D/', '', $gtin );
	}

	/**
	 * Adds the Product node on single product pages.
	 *
	 * @param array[] $nodes   Graph nodes.
	 * @param Context $context Context.
	 * @return array[]
	 */
	public function graph( $nodes, $context ) {
		$post = $context->post();
		if ( ! $post || 'product' !== $post->post_type || ! is_singular( 'product' ) || post_password_required( $post ) ) {
			return $nodes;
		}
		foreach ( $nodes as $node ) {
			if ( in_array( 'Product', (array) ( isset( $node['@type'] ) ? $node['@type'] : array() ), true ) ) {
				return $nodes; // The editor already added a Product schema.
			}
		}
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return $nodes;
		}
		$webpage   = '';
		$publisher = '';
		foreach ( $nodes as $i => $node ) {
			$types = (array) ( isset( $node['@type'] ) ? $node['@type'] : array() );
			if ( isset( $node['@id'] ) && '#webpage' === substr( $node['@id'], -8 ) ) {
				$webpage = $node['@id'];
				// A product page is an item page.
				$nodes[ $i ]['@type'] = 'ItemPage';
			}
			if ( in_array( 'Organization', $types, true ) && isset( $node['@id'] ) ) {
				$publisher = $node['@id'];
			}
		}
		$url    = (string) get_permalink( $post );
		$nodes  = array_values(
			array_filter(
				$nodes,
				static function ( $node ) use ( $url ) {
					// The automatic article node (and its author) does not fit a product.
					return ! isset( $node['@id'] ) || $url . '#article' !== $node['@id'];
				}
			)
		);
		$author = array();
		foreach ( $nodes as $node ) {
			if ( isset( $node['author']['@id'] ) ) {
				$author[] = $node['author']['@id'];
			}
		}
		$nodes   = array_values(
			array_filter(
				$nodes,
				static function ( $node ) use ( $author ) {
					return ! ( 'Person' === ( isset( $node['@type'] ) ? $node['@type'] : '' ) && isset( $node['@id'] ) && false !== strpos( $node['@id'], '#/schema/person/' ) && ! in_array( $node['@id'], $author, true ) );
				}
			)
		);
		$nodes[] = self::product_node( $product, $webpage, $publisher );
		return $nodes;
	}

	/**
	 * Product node.
	 *
	 * @param \WC_Product $product   Product.
	 * @param string      $webpage   WebPage node ID.
	 * @param string      $publisher Organization node ID.
	 * @return array
	 */
	public static function product_node( $product, $webpage = '', $publisher = '' ) {
		$url  = (string) get_permalink( $product->get_id() );
		$desc = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
		$node = array(
			'@type' => 'Product',
			'@id'   => $url . '#product',
			'name'  => wp_strip_all_tags( $product->get_name() ),
			'url'   => $url,
		);
		$desc = trim( wp_strip_all_tags( strip_shortcodes( (string) $desc ), true ) );
		if ( '' !== $desc ) {
			$node['description'] = wp_html_excerpt( $desc, 5000 );
		}
		if ( $webpage ) {
			$node['mainEntityOfPage'] = array( '@id' => $webpage );
		}
		if ( $product->get_sku() ) {
			$node['sku'] = $product->get_sku();
		}
		$gtin = self::gtin( $product );
		if ( in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
			$node[ 'gtin' . strlen( $gtin ) ] = $gtin;
		} elseif ( '' !== $gtin ) {
			$node['gtin'] = $gtin;
		}
		$mpn = (string) get_post_meta( $product->get_id(), self::MPN_META, true );
		if ( '' !== $mpn ) {
			$node['mpn'] = $mpn;
		}
		$brand = self::brand( $product );
		if ( '' !== $brand ) {
			$node['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brand,
			);
		}

		$images = array_filter( array_merge( array( $product->get_image_id() ), (array) $product->get_gallery_image_ids() ) );
		$urls   = array();
		foreach ( array_slice( $images, 0, 10 ) as $image_id ) {
			$src = wp_get_attachment_image_url( (int) $image_id, 'full' );
			if ( $src ) {
				$urls[] = $src;
			}
		}
		if ( $urls ) {
			$node['image'] = $urls;
		}

		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$primary          = (int) Repository::field( 'post', $product->get_id(), 'primary_term' );
			$names            = wp_list_pluck( $terms, 'name', 'term_id' );
			$node['category'] = isset( $names[ $primary ] ) ? $names[ $primary ] : reset( $names );
		}

		$offer = self::offer( $product, $url, $publisher );
		if ( $offer ) {
			$node['offers'] = $offer;
		}

		if ( function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled() && $product->get_review_count() > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (float) $product->get_average_rating(),
				'reviewCount' => (int) $product->get_review_count(),
				'bestRating'  => 5,
				'worstRating' => 1,
			);
			$reviews                 = get_comments(
				array(
					'post_id' => $product->get_id(),
					'status'  => 'approve',
					'type'    => 'review',
					'number'  => 5,
					'parent'  => 0,
				)
			);
			foreach ( $reviews as $review ) {
				$rating = (int) get_comment_meta( $review->comment_ID, 'rating', true );
				if ( ! $rating ) {
					continue;
				}
				$node['review'][] = array(
					'@type'         => 'Review',
					'reviewRating'  => array(
						'@type'       => 'Rating',
						'ratingValue' => $rating,
						'bestRating'  => 5,
						'worstRating' => 1,
					),
					'author'        => array(
						'@type' => 'Person',
						'name'  => get_comment_author( $review ),
					),
					'datePublished' => get_comment_date( 'c', $review ),
					'reviewBody'    => wp_strip_all_tags( $review->comment_content ),
				);
			}
		}

		/**
		 * Filters the Product node of a WooCommerce product.
		 *
		 * @param array       $node    Product node.
		 * @param \WC_Product $product Product.
		 */
		return (array) apply_filters( 'pbseo_product_schema', $node, $product );
	}

	/**
	 * Offer or AggregateOffer.
	 *
	 * @param \WC_Product $product   Product.
	 * @param string      $url       Product URL.
	 * @param string      $publisher Organization node ID.
	 * @return array|null
	 */
	private static function offer( $product, $url, $publisher ) {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$stock    = array(
			'instock'     => 'https://schema.org/InStock',
			'outofstock'  => 'https://schema.org/OutOfStock',
			'onbackorder' => 'https://schema.org/BackOrder',
		);
		$status   = (string) $product->get_stock_status();
		$base     = array(
			'url'           => $url,
			'priceCurrency' => $currency,
			'availability'  => isset( $stock[ $status ] ) ? $stock[ $status ] : 'https://schema.org/InStock',
			'itemCondition' => 'https://schema.org/NewCondition',
		);
		if ( $publisher ) {
			$base['seller'] = array( '@id' => $publisher );
		}

		if ( $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_price' ) ) {
			$low  = $product->get_variation_price( 'min', false );
			$high = $product->get_variation_price( 'max', false );
			if ( '' === (string) $low ) {
				return null;
			}
			return array( '@type' => 'AggregateOffer' ) + $base + array(
				'lowPrice'   => number_format( (float) $low, $decimals, '.', '' ),
				'highPrice'  => number_format( (float) $high, $decimals, '.', '' ),
				'offerCount' => count( $product->get_children() ),
			);
		}

		$price = $product->get_price();
		if ( '' === (string) $price ) {
			return null;
		}
		$until = $product->is_on_sale() && $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d' ) : gmdate( 'Y-12-31', time() + YEAR_IN_SECONDS );
		return array( '@type' => 'Offer' ) + $base + array(
			'price'           => number_format( (float) $price, $decimals, '.', '' ),
			'priceValidUntil' => $until,
		);
	}

	/**
	 * Hidden products (catalog visibility "hidden") are noindex.
	 *
	 * @param array   $robots  Directive => true|string.
	 * @param Context $context Context.
	 * @return array
	 */
	public function robots( $robots, $context ) {
		$post = $context->post();
		if ( ! $post || 'product' !== $post->post_type || ! Settings::get( 'woocommerce.noindex_hidden', true ) ) {
			return $robots;
		}
		$product = wc_get_product( $post->ID );
		if ( $product && 'hidden' === $product->get_catalog_visibility() ) {
			$robots['index'] = false;
			unset( $robots['max-snippet'], $robots['max-image-preview'], $robots['max-video-preview'] );
		}
		return $robots;
	}

	/**
	 * Keeps hidden products out of the sitemap.
	 *
	 * @param int[] $ids Excluded IDs.
	 * @return int[]
	 */
	public function sitemap_exclude( $ids ) {
		if ( ! Settings::get( 'woocommerce.noindex_hidden', true ) || ! taxonomy_exists( 'product_visibility' ) ) {
			return $ids;
		}
		$hidden = get_posts(
			array(
				'post_type'     => 'product',
				'post_status'   => 'publish',
				'fields'        => 'ids',
				'numberposts'   => 1000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Bounded list of hidden products, cached with the sitemap.
				'no_found_rows' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Cached with the sitemap.
				'tax_query'     => array(
					array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => array( 'exclude-from-catalog', 'exclude-from-search' ),
						'operator' => 'AND',
					),
				),
			)
		);
		return array_merge( (array) $ids, array_map( 'intval', $hidden ) );
	}

	/**
	 * Product variables: %wc_price%, %wc_sku%, %wc_shortdesc%, %wc_brand%.
	 *
	 * @param string|null $value    Value.
	 * @param string      $name     Variable.
	 * @param string      $argument Argument.
	 * @param Context     $context  Context.
	 * @return string|null
	 */
	public function variable( $value, $name, $argument, $context ) {
		unset( $argument );
		if ( null !== $value || 0 !== strpos( $name, 'wc_' ) ) {
			return $value;
		}
		$post    = $context instanceof Context ? $context->post() : null;
		$product = $post && 'product' === $post->post_type ? wc_get_product( $post->ID ) : null;
		if ( ! $product ) {
			return in_array( $name, array( 'wc_price', 'wc_sku', 'wc_shortdesc', 'wc_brand' ), true ) ? '' : null;
		}
		switch ( $name ) {
			case 'wc_price':
				return trim( html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' ) );
			case 'wc_sku':
				return (string) $product->get_sku();
			case 'wc_shortdesc':
				return trim( wp_strip_all_tags( (string) $product->get_short_description(), true ) );
			case 'wc_brand':
				return self::brand( $product );
		}
		return null;
	}
}
