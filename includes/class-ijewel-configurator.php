<?php
/**
 * The product type "iJewel configurator": a product a shopper builds in an iJewel configurator and buys at the price
 * iJewel gives for the build. WooCommerce's own mechanism for a product that is bought differently (as Composite
 * Products and Bundles do): in product lists its button says "Customize" and opens the product page, and a plain
 * add-to-cart link cannot put it in the cart without a build (Ijewel_Cart refuses that).
 *
 * Made by Add to store on Products › iJewel 3D, kept in step by Update. Its data, as product meta:
 *   _ijewel_configurator  the configurator's share link (https://ijewel3d.com/<workspace>/files/<id>/view)
 *   _ijewel_revision      the publish it was made or updated from
 *   _ijewel_axes          its choices (JSON), as the theme-style look draws them with the page
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The product type and its data.
 */
class Ijewel_Configurator {

	const TYPE     = 'ijewel_configurator';
	const LINK     = '_ijewel_configurator';
	const REVISION = '_ijewel_revision';
	const AXES     = '_ijewel_axes';

	/**
	 * Hooks.
	 */
	public static function register() {
		require_once IJEWEL_3D_DIR . 'includes/class-wc-product-ijewel-configurator.php';
		add_filter( 'product_type_selector', array( __CLASS__, 'selector' ) );
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'product_class' ), 10, 2 );
		add_filter( 'woocommerce_data_stores', array( __CLASS__, 'data_store' ) );
	}

	/**
	 * The type in the product screen's type list.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function selector( $types ) {
		$types[ self::TYPE ] = __( 'iJewel configurator', 'ijewel3d' );
		return $types;
	}

	/**
	 * The class of the type.
	 *
	 * @param string $classname The class WooCommerce picked.
	 * @param string $type      The product type.
	 * @return string
	 */
	public static function product_class( $classname, $type ) {
		return self::TYPE === $type ? 'WC_Product_Ijewel_Configurator' : $classname;
	}

	/**
	 * The type is stored as a simple product is.
	 *
	 * @param array $stores Data stores.
	 * @return array
	 */
	public static function data_store( $stores ) {
		$stores[ 'product-' . self::TYPE ] = 'WC_Product_Data_Store_CPT';
		return $stores;
	}

	/**
	 * Whether a product is a configurator product.
	 *
	 * @param WC_Product|null $product Product.
	 * @return bool
	 */
	public static function is( $product ) {
		return $product instanceof WC_Product && self::TYPE === $product->get_type();
	}

	/**
	 * The configurator of a product: {workspace, id, link}, or null.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null
	 */
	public static function of( $product ) {
		$link   = $product instanceof WC_Product ? (string) $product->get_meta( self::LINK ) : '';
		$design = Ijewel_Account::design_of( $link );
		return $design ? $design + array( 'link' => $link ) : null;
	}

	/**
	 * The choices of a product, as saved by Add to store or Update.
	 *
	 * @param WC_Product $product Product.
	 * @return array|null {revision, name, axes}
	 */
	public static function axes( $product ) {
		$axes = json_decode( (string) $product->get_meta( self::AXES ), true );
		return is_array( $axes ) && isset( $axes['axes'] ) && is_array( $axes['axes'] ) ? $axes : null;
	}

	/**
	 * Writes a configurator's link, revision and choices to a product.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $link    The configurator's share link.
	 * @param array      $v2      Its published form.
	 */
	public static function write( $product, $link, $v2 ) {
		$product->update_meta_data( self::LINK, $link );
		$product->update_meta_data( self::REVISION, (string) (int) ( $v2['revision'] ?? 0 ) );
		$product->update_meta_data( self::AXES, wp_json_encode( Ijewel_Account::builder_axes( $v2 ) ) );
	}

	/**
	 * The store's configurator products (any status but the bin), by configurator id.
	 *
	 * @return array<string, WC_Product[]>
	 */
	public static function products() {
		$products = wc_get_products(
			array(
				'type'   => self::TYPE,
				'status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'limit'  => -1,
			)
		);
		$out      = array();
		foreach ( $products as $product ) {
			$design = self::of( $product );
			if ( $design ) {
				$out[ $design['id'] ][] = $product;
			}
		}
		return $out;
	}
}
