<?php
/**
 * Plugin Name: WooCommerce GA4 Ecommerce dataLayer
 * Description: Pushes 8 WooCommerce ecommerce events to window.dataLayer in the structure expected by GA4 (via GTM): view_item_list, select_item, add_to_cart, remove_from_cart, view_item, view_cart, begin_checkout, purchase. Each items[] entry includes a duplicate id and google_business_vertical:retail for Google Ads dynamic remarketing; purchase additionally exposes customer_email and gtin for Google Merchant Center.
 * Version: 1.0.0
 * Author: Letsmake
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * WC requires at least: 8.0
 * Text Domain: sdm-ga4
 */

defined( 'ABSPATH' ) || exit;

define( 'SDM_GA4_VERSION', '1.0.0' );
define( 'SDM_GA4_FILE', __FILE__ );
define( 'SDM_GA4_DIR', plugin_dir_path( __FILE__ ) );
define( 'SDM_GA4_URL', plugin_dir_url( __FILE__ ) );

require_once SDM_GA4_DIR . 'includes/class-helper.php';
require_once SDM_GA4_DIR . 'includes/class-item-builder.php';
require_once SDM_GA4_DIR . 'includes/class-list-context.php';
require_once SDM_GA4_DIR . 'includes/class-server-events.php';
require_once SDM_GA4_DIR . 'includes/class-client-events.php';
require_once SDM_GA4_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	\SDM\GA4\Plugin::instance()->boot();
}, 20 );
