<?php
/**
 * The gallery of an iJewel configurator product: the configurator itself (Ijewel_Storefront). WooCommerce loads this in
 * place of single-product/product-image.php, in classic themes and in the Product Image Gallery block.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

global $product;
Ijewel_Storefront::print_stage( $product );
