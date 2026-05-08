<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

/**
 * Determines the current "list" context for view_item_list / select_item / add_to_cart.
 *
 * Per ТЗ: list_id + list_name should track where products are presented (category, home, search,
 * related, cross-sell, up-sell). Persisted across page transitions in client-side sessionStorage —
 * this class only resolves *server-side* what the current list is.
 */
class ListContext {

	/**
	 * Resolve current list for the page being rendered.
	 * Returns null on pages that have no list (e.g., single product without related).
	 *
	 * @return array{id:string,name:string}|null
	 */
	public static function current(): ?array {
		// Product category archive
		if ( is_product_category() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				return array( 'id' => urldecode( (string) $term->slug ), 'name' => (string) $term->name );
			}
		}
		// Product tag archive
		if ( is_product_tag() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				return array( 'id' => 'tag_' . urldecode( (string) $term->slug ), 'name' => (string) $term->name );
			}
		}
		// Search results
		if ( is_search() ) {
			$q = get_search_query();
			return array( 'id' => 'search', 'name' => sprintf( 'Пошук: %s', $q ) );
		}
		// Shop main
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return array( 'id' => 'shop', 'name' => 'Магазин' );
		}
		// Front page (homepage product list)
		if ( is_front_page() || is_home() ) {
			return array( 'id' => 'home', 'name' => 'Головна' );
		}
		return null;
	}

	/**
	 * Resolve list for a specific block on a single product page (related/upsell/cross-sell).
	 */
	public static function for_block( string $block_type, ?\WC_Product $context_product = null ): array {
		switch ( $block_type ) {
			case 'related':
				$name = $context_product ? sprintf( 'Схожі товари: %s', $context_product->get_name() ) : 'Схожі товари';
				return array( 'id' => 'related', 'name' => $name );
			case 'upsell':
				return array( 'id' => 'upsell', 'name' => 'Ви також можете розглянути' );
			case 'cross_sell':
				return array( 'id' => 'cross_sell', 'name' => 'Супутні товари' );
			default:
				return array( 'id' => $block_type, 'name' => $block_type );
		}
	}
}
