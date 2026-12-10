<?php
/**
 * Plugin Name:          iJewel3D
 * Description:          Your iJewel designs in 3D on your WooCommerce products, following the variation the shopper picks, and your iJewel configurators sold at the price iJewel gives for each build.
 * Version:              1.0.3
 * Author:               iJewel3D
 * Author URI:           https://ijewel3d.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ijewel3d
 * Domain Path:          /languages
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 10.0
 * WC tested up to:      11.2
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

define( 'IJEWEL_3D_VERSION', '1.0.3' );
define( 'IJEWEL_3D_FILE', __FILE__ );
define( 'IJEWEL_3D_DIR', plugin_dir_path( __FILE__ ) );

// HPOS (custom order tables) and the Cart and Checkout blocks: the plugin uses WooCommerce's order and cart APIs only.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		foreach ( array( 'i18n', 'settings', 'drive', 'account', 'admin', 'design', 'configurator', 'product-tab', 'products-list', 'match', 'storefront', 'cart' ) as $part ) {
			require_once IJEWEL_3D_DIR . 'includes/class-ijewel-' . $part . '.php';
		}
		Ijewel_Settings::register();
		Ijewel_I18n::register();
		Ijewel_Admin::register();
		Ijewel_Configurator::register();
		Ijewel_Product_Tab::register();
		Ijewel_Products_List::register();
		Ijewel_Match::register();
		Ijewel_Storefront::register();
		Ijewel_Cart::register();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		if ( class_exists( 'Ijewel_Admin' ) ) {
			array_unshift( $links, '<a href="' . esc_url( Ijewel_Admin::page_url() ) . '">' . esc_html__( 'iJewel 3D', 'ijewel3d' ) . '</a>' );
		}
		return $links;
	}
);
