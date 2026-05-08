<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

/**
 * Client-side events: select_item, add_to_cart, remove_from_cart.
 *
 * We attach pre-built item JSON as data-sdm-ga4-item="..." on:
 *   - product loop card link  (for select_item)
 *   - .add_to_cart_button     (loop add-to-cart for select_item context + add_to_cart payload)
 *   - .single_add_to_cart_button (single product page)
 *   - .cart_item .product-remove a, .mini_cart_item .remove (for remove_from_cart)
 *
 * The JS module reads those attrs and pushes dataLayer events without extra AJAX.
 */
class ClientEvents {

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );

		// Loop card: append data-attribute to the product link via filter.
		add_filter( 'woocommerce_loop_product_link', array( $this, 'inject_loop_link_attr' ), 10, 2 );

		// Loop "Add to cart" button (from category/shop archive).
		add_filter( 'woocommerce_loop_add_to_cart_args', array( $this, 'inject_loop_atc_args' ), 10, 2 );

		// Single product: append hidden span with item JSON next to add-to-cart button.
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'inject_single_atc_data' ), 5 );

		// Cart row: prepend item JSON to .product-remove anchor via filter.
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'inject_cart_remove_link' ), 10, 2 );

		// Mini-cart item: same idea.
		add_filter( 'woocommerce_widget_cart_item_remove_link', array( $this, 'inject_minicart_remove_link' ), 10, 2 );
	}

	public function enqueue(): void {
		$file = SDM_GA4_DIR . 'assets/js/sdm-ga4.js';
		$ver  = file_exists( $file ) ? (string) filemtime( $file ) : SDM_GA4_VERSION;
		wp_enqueue_script(
			'sdm-ga4',
			SDM_GA4_URL . 'assets/js/sdm-ga4.js',
			array( 'jquery' ),
			$ver,
			true
		);
		wp_localize_script(
			'sdm-ga4',
			'sdmGa4Config',
			array(
				'currency' => get_woocommerce_currency(),
			)
		);
	}

	// =========================================================================
	// Loop card link — data-sdm-ga4-item="...item JSON..."
	// =========================================================================

	public function inject_loop_link_attr( string $link, $product ): string {
		if ( ! $product instanceof \WC_Product ) {
			return $link;
		}
		$list = ListContext::current();
		$ctx  = array( 'quantity' => 1 );
		if ( $list ) {
			$ctx['item_list_id']   = $list['id'];
			$ctx['item_list_name'] = $list['name'];
		}
		$item = ItemBuilder::build( $product, $ctx );
		$json = wp_json_encode( $item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return $link;
		}
		// Inject right after the opening <a — non-destructive.
		return preg_replace(
			'/^<a\b/',
			'<a data-sdm-ga4-item="' . esc_attr( $json ) . '" data-sdm-ga4-role="select_item"',
			$link,
			1
		) ?: $link;
	}

	// =========================================================================
	// Loop "Add to cart" button — args filter (Woo will print data-* attrs).
	// =========================================================================

	/**
	 * @param array       $args
	 * @param \WC_Product $product
	 */
	public function inject_loop_atc_args( array $args, $product ): array {
		if ( ! $product instanceof \WC_Product ) {
			return $args;
		}
		$list = ListContext::current();
		$ctx  = array( 'quantity' => 1 );
		if ( $list ) {
			$ctx['item_list_id']   = $list['id'];
			$ctx['item_list_name'] = $list['name'];
		}
		$item = ItemBuilder::build( $product, $ctx );
		$json = wp_json_encode( $item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return $args;
		}
		$args['attributes']                            = $args['attributes'] ?? array();
		$args['attributes']['data-sdm-ga4-item']       = $json;
		$args['attributes']['data-sdm-ga4-role']       = 'add_to_cart';
		return $args;
	}

	// =========================================================================
	// Single product page — inject hidden marker before add-to-cart button.
	// =========================================================================

	public function inject_single_atc_data(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$item = ItemBuilder::build( $product, array( 'quantity' => 1 ) );
		$json = wp_json_encode( $item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return;
		}
		echo '<span class="sdm-ga4-single-marker" style="display:none" data-sdm-ga4-item="' . esc_attr( $json ) . '"></span>' . "\n";
	}

	// =========================================================================
	// Cart row remove link — prepend item JSON.
	// =========================================================================

	/**
	 * @param string $link      Original "remove" anchor HTML.
	 * @param string $cart_item_key
	 */
	public function inject_cart_remove_link( string $link, string $cart_item_key ): string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $link;
		}
		$cart_item = WC()->cart->get_cart_item( $cart_item_key );
		if ( empty( $cart_item ) ) {
			return $link;
		}
		$product = $cart_item['data'] ?? null;
		if ( ! $product instanceof \WC_Product ) {
			return $link;
		}
		$item = ItemBuilder::build( $product, array(
			'quantity' => (int) ( $cart_item['quantity'] ?? 1 ),
		) );
		$json = wp_json_encode( $item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			return $link;
		}
		return preg_replace(
			'/^<a\b/',
			'<a data-sdm-ga4-item="' . esc_attr( $json ) . '" data-sdm-ga4-role="remove_from_cart"',
			$link,
			1
		) ?: $link;
	}

	public function inject_minicart_remove_link( string $link, string $cart_item_key ): string {
		return $this->inject_cart_remove_link( $link, $cart_item_key );
	}
}
