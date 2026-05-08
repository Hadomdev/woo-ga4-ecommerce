/* global jQuery, sdmGa4Config */
(function ($) {
	'use strict';

	window.dataLayer = window.dataLayer || [];

	var STORAGE_LIST_KEY = 'sdmGa4LastList';
	var currency = (window.sdmGa4Config && window.sdmGa4Config.currency) || 'UAH';

	function pushEvent(payload) {
		try {
			window.dataLayer.push({ ecommerce: null });
			window.dataLayer.push(payload);
		} catch (e) { /* no-op */ }
	}

	function readItem($el) {
		var raw = $el.attr('data-sdm-ga4-item');
		if (!raw) { return null; }
		try {
			return JSON.parse(raw);
		} catch (e) {
			return null;
		}
	}

	function itemsTotal(items) {
		var sum = 0;
		(items || []).forEach(function (it) {
			var p = parseFloat(it.price || 0);
			var q = parseInt(it.quantity || 1, 10);
			if (!isNaN(p) && !isNaN(q)) { sum += p * q; }
		});
		return Math.round(sum * 100) / 100;
	}

	// =========================================================================
	// 1. Persist current list context for cross-page select_item / view_item enrichment.
	// =========================================================================

	if (window.sdmGa4List) {
		try {
			sessionStorage.setItem(STORAGE_LIST_KEY, JSON.stringify(window.sdmGa4List));
		} catch (e) { /* storage may be disabled */ }
	}

	function getStoredList() {
		try {
			var raw = sessionStorage.getItem(STORAGE_LIST_KEY);
			return raw ? JSON.parse(raw) : null;
		} catch (e) { return null; }
	}

	// =========================================================================
	// 2a. Propagate item data from add-to-cart buttons up to product card links.
	//     Woodmart (and many themes) override product link templates so our PHP filter
	//     `woocommerce_loop_product_link` doesn't run. We rely on the add-to-cart button
	//     inside each .product card carrying the same item, then mirror it onto the card's
	//     image+title links + tag them with data-sdm-ga4-role="select_item".
	// =========================================================================

	function propagateItemsToCardLinks(root) {
		var $root = $(root || document);
		$root.find('a.add_to_cart_button[data-sdm-ga4-item]').each(function () {
			var $atc = $(this);
			if ($atc.data('sdm-ga4-propagated')) { return; }
			$atc.data('sdm-ga4-propagated', true);
			var item = $atc.attr('data-sdm-ga4-item');
			if (!item) { return; }
			var $card = $atc.closest('.product, li.product, .product-grid-item, .wd-product');
			if (!$card.length) { return; }
			$card.find('a').each(function () {
				var $a = $(this);
				if ($a.is($atc)) { return; }
				if ($a.hasClass('button') || $a.hasClass('add_to_cart_button') || $a.hasClass('quick-view')) { return; }
				var href = ($a.attr('href') || '').toLowerCase();
				// Only product permalinks (skip category links, anchors, "#")
				if (!href || href.charAt(0) === '#') { return; }
				if (href.indexOf('add-to-cart') !== -1) { return; }
				// Heuristic: product permalinks contain '/shop/' or '/product/' (but skip category archives that contain those too — categories end with '/' and have nested terms)
				// We accept any anchor that's not category — product links typically have product slug as last segment.
				if (!$a.attr('data-sdm-ga4-item')) {
					$a.attr('data-sdm-ga4-item', item);
					$a.attr('data-sdm-ga4-role', 'select_item');
				}
			});
		});
	}

	$(function () { propagateItemsToCardLinks(document); });
	// Also re-run after WC AJAX (search, filter, infinite scroll, fragment refresh)
	$(document.body).on('updated_wc_div wc_fragments_refreshed wc_fragments_loaded', function () {
		propagateItemsToCardLinks(document);
	});

	// =========================================================================
	// 2. select_item — click on a product card link.
	// =========================================================================

	$(document).on('click', '[data-sdm-ga4-role="select_item"]', function () {
		var item = readItem($(this));
		if (!item) { return; }
		// Ensure list_* present (already injected server-side, but enrich if missing).
		if (!item.item_list_id || !item.item_list_name) {
			var stored = getStoredList();
			if (stored) {
				item.item_list_id = item.item_list_id || stored.id;
				item.item_list_name = item.item_list_name || stored.name;
			}
		}
		// select_item per ТЗ does not include id/google_business_vertical (it's NOT in the ТЗ template
		// for select_item — only in view_item_list / view_item / cart events). Strip them.
		var cleanItem = $.extend({}, item);
		delete cleanItem.id;
		delete cleanItem.google_business_vertical;

		pushEvent({
			event: 'select_item',
			ecommerce: {
				items: [cleanItem]
			}
		});
	});

	// =========================================================================
	// 3. add_to_cart — listen on Woo's standard 'added_to_cart' event (loop atc).
	// =========================================================================

	$(document.body).on('added_to_cart', function (event, fragments, cart_hash, $button) {
		if (!$button || !$button.length) { return; }
		var item = readItem($button);
		if (!item) { return; }
		// Quantity from button data (loop) — usually 1.
		var qty = parseInt($button.attr('data-quantity') || '1', 10);
		item.quantity = isNaN(qty) || qty < 1 ? 1 : qty;

		pushEvent({
			event: 'add_to_cart',
			ecommerce: {
				currency: currency,
				value: itemsTotal([item]),
				items: [item]
			}
		});
	});

	// =========================================================================
	// 4. add_to_cart — single product page (form submit).
	//    Hooks BEFORE Woo handles the AJAX/form submit so we capture the action.
	// =========================================================================

	$(document).on('submit', 'form.cart', function () {
		var $marker = $(this).find('.sdm-ga4-single-marker').first();
		if (!$marker.length) { return; }
		var item = readItem($marker);
		if (!item) { return; }
		var qty = parseInt($(this).find('input[name="quantity"]').val() || '1', 10);
		item.quantity = isNaN(qty) || qty < 1 ? 1 : qty;

		pushEvent({
			event: 'add_to_cart',
			ecommerce: {
				currency: currency,
				value: itemsTotal([item]),
				items: [item]
			}
		});
	});

	// =========================================================================
	// 5. remove_from_cart — click on cart-row or mini-cart "remove" link.
	// =========================================================================

	$(document).on('click', '[data-sdm-ga4-role="remove_from_cart"]', function () {
		var item = readItem($(this));
		if (!item) { return; }
		// item_brand/category remain; per ТЗ remove_from_cart item is simpler — strip id + google_business_vertical + list_* + index.
		var cleanItem = $.extend({}, item);
		delete cleanItem.id;
		delete cleanItem.google_business_vertical;
		delete cleanItem.item_list_id;
		delete cleanItem.item_list_name;
		delete cleanItem.index;

		pushEvent({
			event: 'remove_from_cart',
			ecommerce: {
				currency: currency,
				value: itemsTotal([cleanItem]),
				items: [cleanItem]
			}
		});
	});

	// =========================================================================
	// 6. cart fragments refresh — push view_cart when WC re-renders mini-cart.
	// =========================================================================

	$(document.body).on('wc_fragments_refreshed wc_fragments_loaded', function () {
		var $frag = $('div.sdm-ga4-fragment');
		if (!$frag.length) { return; }
		var raw = $frag.attr('data-payload');
		var ev  = $frag.attr('data-event');
		if (!raw || ev !== 'view_cart') { return; }
		try {
			pushEvent(JSON.parse(raw));
		} catch (e) { /* no-op */ }
	});

})(jQuery);
