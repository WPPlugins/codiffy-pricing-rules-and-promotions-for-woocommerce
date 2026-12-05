<?php
/**
 * Plugin Name:       Codiffy Pricing Rules and Promotions for WooCommerce
 * Plugin URI:        https://codiffy.com/plugins/codiffy-pricing-rules-and-promotions-for-woocommerce/
 * Description:       Dynamic pricing, cart discounts and checkout fees: bulk, tiered, BOGO, groups, role and customer pricing, with promotion tools.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Codiffy
 * Author URI:        https://codiffy.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codiffy-pricing-rules-and-promotions-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

define( 'CODIFFY_DPD_VERSION', '1.0.0' );
define( 'CODIFFY_DPD_FILE', __FILE__ );
define( 'CODIFFY_DPD_DIR', plugin_dir_path( __FILE__ ) );
define( 'CODIFFY_DPD_URL', plugin_dir_url( __FILE__ ) );
define( 'CODIFFY_DPD_DOCS_URL', 'https://codiffy.com/plugins/codiffy-pricing-rules-and-promotions-for-woocommerce/' );

require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-schema.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-context.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-conditions.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-engine.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-totals.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-cart.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-product.php';
require_once CODIFFY_DPD_DIR . 'includes/class-codiffy-dpd-admin.php';

/**
 * Declare compatibility with WooCommerce order storage (HPOS) and the block cart/checkout.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return; // WordPress 6.5+ blocks activation without WooCommerce; this guards older setups.
		}
		Codiffy_DPD::init();
	}
);
