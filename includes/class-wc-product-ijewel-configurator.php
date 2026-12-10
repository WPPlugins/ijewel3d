<?php
/**
 * The product class of the type "iJewel configurator" (Ijewel_Configurator).
 *
 * A simple product in how it is stored, priced and shipped; bought only with a build made in its configurator: no
 * AJAX add from lists, and the lists' button opens the product page ("Customize"), as WooCommerce's variable products
 * do with "Select options". Its price is the price of the configurator's default build (a "from" price), or the
 * merchant's when the configurator has no price list.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * An iJewel configurator product.
 */
class WC_Product_Ijewel_Configurator extends WC_Product_Simple {

	/**
	 * Supported features: none of the simple product's AJAX add to cart.
	 *
	 * @var array
	 */
	protected $supports = array();

	/**
	 * The type.
	 *
	 * @return string
	 */
	public function get_type() {
		return Ijewel_Configurator::TYPE;
	}

	/**
	 * Lists open the product page.
	 *
	 * @return string
	 */
	public function add_to_cart_url() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as its product types run it.
		return apply_filters( 'woocommerce_product_add_to_cart_url', $this->get_permalink(), $this );
	}

	/**
	 * The lists' button.
	 *
	 * @return string
	 */
	public function add_to_cart_text() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as its product types run it.
		return apply_filters( 'woocommerce_product_add_to_cart_text', $this->is_purchasable() ? __( 'Customize', 'ijewel3d' ) : __( 'Read more', 'ijewel3d' ), $this );
	}

	/**
	 * The lists' button for screen readers.
	 *
	 * @return string
	 */
	public function add_to_cart_description() {
		/* translators: %s: product name */
		return apply_filters( 'woocommerce_product_add_to_cart_description', sprintf( __( 'Customize &ldquo;%s&rdquo;', 'ijewel3d' ), $this->get_name() ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
	}
}
