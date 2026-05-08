<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a single item object for ecommerce.items[] arrays.
 *
 * Per ТЗ each item carries: item_id (SKU/ID), item_name, price, item_brand, item_category,
 * index, quantity, id (duplicate of item_id for remarketing), google_business_vertical: 'retail'.
 * Optional: item_list_id/name (for select_item/view_item/add_to_cart), gtin (for purchase).
 */
class ItemBuilder {

	/**
	 * @param \WC_Product $product
	 * @param array       $context {
	 *   @type int    $index           Position in list (1-based per ТЗ).
	 *   @type int    $quantity        Default 1.
	 *   @type string $item_list_id    Optional, e.g. category slug or 'home', 'search'.
	 *   @type string $item_list_name  Optional, human-readable list name.
	 *   @type bool   $include_gtin    Whether to include gtin (true for purchase only).
	 * }
	 * @return array
	 */
	public static function build( \WC_Product $product, array $context = array() ): array {
		$sku   = (string) $product->get_sku();
		$id    = $product->get_id();
		$item_id = '' !== $sku ? $sku : (string) $id;

		$item = array(
			'item_id'   => $item_id,
			'item_name' => (string) $product->get_name(),
			'price'     => Helper::price_float( $product->get_price() ),
		);

		$brand = Helper::get_brand( $product );
		if ( '' !== $brand ) {
			$item['item_brand'] = $brand;
		}

		$category = Helper::get_primary_category( $product );
		if ( '' !== $category ) {
			$item['item_category'] = $category;
		}

		// Optional: item_list_id / item_list_name
		if ( ! empty( $context['item_list_id'] ) ) {
			$item['item_list_id'] = (string) $context['item_list_id'];
		}
		if ( ! empty( $context['item_list_name'] ) ) {
			$item['item_list_name'] = (string) $context['item_list_name'];
		}

		// index — only when explicitly provided (lists, cart row index)
		if ( isset( $context['index'] ) ) {
			$item['index'] = (int) $context['index'];
		}

		$item['quantity'] = isset( $context['quantity'] ) ? max( 1, (int) $context['quantity'] ) : 1;

		// gtin (purchase only)
		if ( ! empty( $context['include_gtin'] ) ) {
			$gtin = Helper::get_gtin( $product );
			if ( '' !== $gtin ) {
				$item['gtin'] = $gtin;
			}
		}

		// Duplicate id + google_business_vertical for Google Ads dynamic remarketing per ТЗ.
		$item['id']                       = $item_id;
		$item['google_business_vertical'] = 'retail';

		return apply_filters( 'sdm_ga4_item', $item, $product, $context );
	}

	/**
	 * Convenience: total value across an items[] array (sum of price * quantity).
	 */
	public static function items_total( array $items ): float {
		$total = 0.0;
		foreach ( $items as $i ) {
			$price = isset( $i['price'] ) ? (float) $i['price'] : 0.0;
			$qty   = isset( $i['quantity'] ) ? (int) $i['quantity'] : 1;
			$total += $price * $qty;
		}
		return round( $total, wc_get_price_decimals() );
	}
}
