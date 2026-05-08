<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

class Helper {

	/**
	 * Echo a dataLayer.push script tag with given event payload.
	 * Always emits `ecommerce: null` cleanup before push (per GA4 best practice for chained events).
	 *
	 * @param array $payload  Full event payload (must contain 'event' and 'ecommerce').
	 */
	public static function emit_push( array $payload ): void {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return;
		}
		echo '<script>(function(){window.dataLayer=window.dataLayer||[];window.dataLayer.push({ecommerce:null});window.dataLayer.push(' . $json . ');})();</script>' . "\n";
	}

	/**
	 * Get item_brand from a product attribute. Tries Ukrainian "Виробник" first, then English fallbacks.
	 * Returns empty string when not found.
	 */
	public static function get_brand( \WC_Product $product ): string {
		$candidates = array( 'Виробник', 'виробник', 'Бренд', 'бренд', 'Brand', 'brand', 'pa_brand', 'pa_vyrobnyk' );
		foreach ( $candidates as $key ) {
			$value = $product->get_attribute( $key );
			if ( '' !== $value ) {
				// get_attribute() returns "Volkswagen" or "Volkswagen | Audi" — split on first separator.
				$parts = preg_split( '/\s*[|,]\s*/u', $value );
				return is_array( $parts ) && isset( $parts[0] ) ? trim( (string) $parts[0] ) : trim( $value );
			}
		}
		return '';
	}

	/**
	 * Get GTIN. Tries WC native _global_unique_id (WC 9.4+), then ACF field 'gtin', then _gtin meta.
	 * Returns empty string when not found.
	 */
	public static function get_gtin( \WC_Product $product ): string {
		$id = $product->get_id();
		// WC 9.4+ native global unique id
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$gtin = (string) $product->get_global_unique_id();
			if ( '' !== $gtin ) {
				return $gtin;
			}
		}
		$meta = (string) get_post_meta( $id, '_global_unique_id', true );
		if ( '' !== $meta ) {
			return $meta;
		}
		if ( function_exists( 'get_field' ) ) {
			$acf = (string) get_field( 'gtin', $id );
			if ( '' !== $acf ) {
				return $acf;
			}
		}
		$legacy = (string) get_post_meta( $id, '_gtin', true );
		return $legacy;
	}

	/**
	 * Primary product category name. Returns empty string for products without category.
	 */
	public static function get_primary_category( \WC_Product $product ): string {
		$ids = $product->get_category_ids();
		if ( empty( $ids ) ) {
			return '';
		}
		$term = get_term( (int) $ids[0], 'product_cat' );
		return ( $term && ! is_wp_error( $term ) ) ? (string) $term->name : '';
	}

	/**
	 * Cast price to float (Woo prices are stored as string).
	 */
	public static function price_float( $price ): float {
		return (float) wc_format_decimal( $price, wc_get_price_decimals() );
	}
}
