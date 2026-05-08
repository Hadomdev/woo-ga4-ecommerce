<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

class ServerEvents {

	/** @var array<int,\WC_Product> Products collected during current shop loop. */
	private array $loop_buffer = array();

	/** @var bool Whether the WC main shop loop is currently being captured. */
	private bool $loop_capturing = false;

	public function register(): void {
		// view_item_list — capture main shop loop, emit after.
		add_action( 'woocommerce_before_shop_loop', array( $this, 'loop_start' ), 5 );
		add_action( 'woocommerce_shop_loop', array( $this, 'loop_collect' ), 99 );
		add_action( 'woocommerce_after_shop_loop', array( $this, 'loop_emit' ), 99 );

		// view_item — single product page.
		add_action( 'woocommerce_after_single_product', array( $this, 'emit_view_item' ), 99 );

		// view_cart — cart page.
		add_action( 'woocommerce_after_cart', array( $this, 'emit_view_cart' ), 99 );
		// Mini-cart fragment refresh: also push view_cart when WC re-renders cart fragments.
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'cart_fragment_view_cart' ), 99 );

		// begin_checkout — checkout page (one-shot per cart hash).
		add_action( 'woocommerce_before_checkout_form', array( $this, 'emit_begin_checkout' ), 5 );

		// purchase — thank you page (one-shot per order).
		add_action( 'woocommerce_thankyou', array( $this, 'emit_purchase' ), 99 );
	}

	// =========================================================================
	// view_item_list
	// =========================================================================

	public function loop_start(): void {
		$this->loop_buffer    = array();
		$this->loop_capturing = true;
	}

	public function loop_collect(): void {
		if ( ! $this->loop_capturing ) {
			return;
		}
		global $product;
		if ( $product instanceof \WC_Product ) {
			$this->loop_buffer[] = $product;
		}
	}

	public function loop_emit(): void {
		if ( ! $this->loop_capturing ) {
			return;
		}
		$this->loop_capturing = false;
		if ( empty( $this->loop_buffer ) ) {
			return;
		}

		$list  = ListContext::current();
		$items = array();
		foreach ( $this->loop_buffer as $i => $product ) {
			$items[] = ItemBuilder::build( $product, array(
				'index'    => $i + 1,
				'quantity' => 1,
			) );
		}

		$payload = array(
			'event'     => 'view_item_list',
			'ecommerce' => array(
				'items' => $items,
			),
		);
		if ( $list ) {
			$payload['ecommerce']['item_list_id']   = $list['id'];
			$payload['ecommerce']['item_list_name'] = $list['name'];
		}

		Helper::emit_push( $payload );

		// Also expose list context to JS for select_item / add_to_cart enrichment.
		if ( $list ) {
			echo '<script>window.sdmGa4List=' . wp_json_encode( $list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ';</script>' . "\n";
		}

		$this->loop_buffer = array();
	}

	// =========================================================================
	// view_item
	// =========================================================================

	public function emit_view_item(): void {
		if ( ! is_product() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			$product = wc_get_product( get_the_ID() );
		}
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$item = ItemBuilder::build( $product, array(
			'quantity' => 1,
		) );

		$payload = array(
			'event'     => 'view_item',
			'ecommerce' => array(
				'currency' => get_woocommerce_currency(),
				'value'    => Helper::price_float( $product->get_price() ),
				'items'    => array( $item ),
			),
		);

		Helper::emit_push( $payload );
	}

	// =========================================================================
	// view_cart
	// =========================================================================

	public function emit_view_cart(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$cart = WC()->cart;
		if ( $cart->is_empty() ) {
			return;
		}

		$items = array();
		$i     = 0;
		foreach ( $cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$items[] = ItemBuilder::build( $product, array(
				'quantity' => (int) ( $cart_item['quantity'] ?? 1 ),
				'index'    => ++$i,
			) );
		}
		if ( empty( $items ) ) {
			return;
		}

		$payload = array(
			'event'     => 'view_cart',
			'ecommerce' => array(
				'currency' => get_woocommerce_currency(),
				'value'    => (float) $cart->get_total( 'edit' ),
				'items'    => $items,
			),
		);
		Helper::emit_push( $payload );
	}

	/**
	 * Mini-cart / cart fragments: emit a fresh view_cart when fragments refresh.
	 * Returns the (unmodified) fragments array; we just side-effect emit.
	 *
	 * Note: Woo fragment AJAX response is JSON, so we cannot inject <script>. Instead, expose
	 * a fragment containing serialized payload that JS picks up and pushes to dataLayer.
	 */
	public function cart_fragment_view_cart( array $fragments ): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			$fragments['div.sdm-ga4-fragment'] = '<div class="sdm-ga4-fragment" data-event="" data-payload=""></div>';
			return $fragments;
		}

		$items = array();
		$i     = 0;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$items[] = ItemBuilder::build( $product, array(
				'quantity' => (int) ( $cart_item['quantity'] ?? 1 ),
				'index'    => ++$i,
			) );
		}
		$payload = array(
			'event'     => 'view_cart',
			'ecommerce' => array(
				'currency' => get_woocommerce_currency(),
				'value'    => (float) WC()->cart->get_total( 'edit' ),
				'items'    => $items,
			),
		);
		$fragments['div.sdm-ga4-fragment'] = '<div class="sdm-ga4-fragment" data-event="view_cart" data-payload="' . esc_attr( wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '"></div>';
		return $fragments;
	}

	// =========================================================================
	// begin_checkout (one-shot per cart hash)
	// =========================================================================

	public function emit_begin_checkout(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$session   = WC()->session;
		$cart_hash = WC()->cart->get_cart_hash();
		$last_hash = $session ? (string) $session->get( 'sdm_ga4_begin_checkout_hash' ) : '';
		if ( $last_hash === $cart_hash ) {
			return;
		}

		$items = array();
		$i     = 0;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$items[] = ItemBuilder::build( $product, array(
				'quantity' => (int) ( $cart_item['quantity'] ?? 1 ),
				'index'    => ++$i,
			) );
		}
		if ( empty( $items ) ) {
			return;
		}

		$payload = array(
			'event'     => 'begin_checkout',
			'ecommerce' => array(
				'currency' => get_woocommerce_currency(),
				'value'    => (float) WC()->cart->get_total( 'edit' ),
				'items'    => $items,
			),
		);
		Helper::emit_push( $payload );

		if ( $session ) {
			$session->set( 'sdm_ga4_begin_checkout_hash', $cart_hash );
		}
	}

	// =========================================================================
	// purchase (one-shot per order)
	// =========================================================================

	public function emit_purchase( int $order_id ): void {
		if ( ! $order_id ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// One-shot: bail if already pushed.
		if ( '1' === (string) $order->get_meta( '_sdm_ga4_purchase_pushed', true ) ) {
			return;
		}

		$items = array();
		$i     = 0;
		foreach ( $order->get_items() as $line ) {
			if ( ! $line instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$product = $line->get_product();
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$items[] = ItemBuilder::build( $product, array(
				'quantity'     => (int) $line->get_quantity(),
				'index'        => ++$i,
				'include_gtin' => true,
			) );
		}
		if ( empty( $items ) ) {
			return;
		}

		$payload = array(
			'event'     => 'purchase',
			'ecommerce' => array(
				'transaction_id' => (string) $order->get_order_number(),
				'value'          => (float) $order->get_total(),
				'tax'            => (float) $order->get_total_tax(),
				'shipping'       => (float) $order->get_shipping_total(),
				'currency'       => $order->get_currency(),
				'customer_email' => $order->get_billing_email(),
				'items'          => $items,
			),
		);
		Helper::emit_push( $payload );

		$order->update_meta_data( '_sdm_ga4_purchase_pushed', '1' );
		$order->save();
	}
}
