<?php
/**
 * A product's 3D: the iJewel design it shows and the matches of its attribute values to the design's materials.
 *
 *   _ijewel_design   the design's share link (https://ijewel3d.com/<workspace>/files/<id>/view)
 *   _ijewel_matches  one line per attribute value: "Yellow Gold => Metal=Gold" (several pairs joined with "&"), the
 *                    same lines as the iJewel Shopify app; the 3D shows the material of the value the shopper picks
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * A product's 3D.
 */
class Ijewel_Design {

	const LINK    = '_ijewel_design';
	const MATCHES = '_ijewel_matches';

	/**
	 * The design of a product: its share link, or "".
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function link( $product ) {
		$link = $product instanceof WC_Product ? trim( (string) $product->get_meta( self::LINK ) ) : '';
		return Ijewel_Account::design_of( $link ) ? $link : '';
	}

	/**
	 * The match lines of a product.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function matches( $product ) {
		return $product instanceof WC_Product ? (string) $product->get_meta( self::MATCHES ) : '';
	}

	/**
	 * Cleans match lines: one "value => variation=material[&…]" per line, no tags or control characters, "&" kept.
	 *
	 * @param string $text Lines.
	 * @return string
	 */
	public static function clean_matches( $text ) {
		$lines = array();
		foreach ( preg_split( '/\r\n|\r|\n/', wp_strip_all_tags( (string) $text ) ) as $line ) {
			$line = trim( preg_replace( '/[\x00-\x1F\x7F]/u', '', $line ) );
			if ( '' !== $line && false !== strpos( $line, '=>' ) ) {
				$lines[] = $line;
			}
		}
		return implode( "\n", array_slice( $lines, 0, 500 ) );
	}

	/**
	 * Saves a product's design and matches.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $link    Share link, "" to remove the 3D.
	 * @param string     $matches Match lines.
	 */
	public static function save( $product, $link, $matches ) {
		$link = trim( (string) $link );
		if ( '' === $link || ! Ijewel_Account::design_of( $link ) ) {
			$product->delete_meta_data( self::LINK );
			$product->delete_meta_data( self::MATCHES );
			return;
		}
		$product->update_meta_data( self::LINK, esc_url_raw( $link ) );
		$matches = self::clean_matches( $matches );
		if ( '' === $matches ) {
			$product->delete_meta_data( self::MATCHES );
		} else {
			$product->update_meta_data( self::MATCHES, $matches );
		}
	}

	/**
	 * What the store matched before, per attribute value (lower case): the pairs most products use. The match table
	 * offers them first for a new product (WooCommerce attributes are the store's: "Yellow Gold" is the same value on
	 * every product).
	 *
	 * @return array<string, string> "variation=material[&…]" by lower-case value
	 */
	public static function learned() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an admin screen, one small read.
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 500", self::MATCHES ) );
		$count = array();
		foreach ( $rows as $text ) {
			foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
				$arrow = strpos( $line, '=>' );
				if ( false === $arrow ) {
					continue;
				}
				$value = strtolower( trim( substr( $line, 0, $arrow ) ) );
				$pairs = trim( substr( $line, $arrow + 2 ) );
				if ( '' !== $value && '' !== $pairs ) {
					$count[ $value ][ $pairs ] = ( $count[ $value ][ $pairs ] ?? 0 ) + 1;
				}
			}
		}
		$out = array();
		foreach ( $count as $value => $choices ) {
			arsort( $choices );
			$out[ $value ] = (string) key( $choices );
		}
		return $out;
	}

	/**
	 * The product's attributes that make its variations, with their values as the shopper reads them.
	 *
	 * @param WC_Product $product Product.
	 * @return array [{name, values: string[]}]
	 */
	public static function options( $product ) {
		$out = array();
		if ( ! $product instanceof WC_Product ) {
			return $out;
		}
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ( $product->is_type( 'variable' ) && ! $attribute->get_variation() ) ) {
				continue;
			}
			$values = $attribute->is_taxonomy()
				? array_map(
					static function ( $term ) {
						return wp_specialchars_decode( $term->name, ENT_QUOTES );
					},
					$attribute->get_terms() ? $attribute->get_terms() : array()
				)
				: $attribute->get_options();
			$out[]  = array(
				'name'   => wc_attribute_label( $attribute->get_name(), $product ),
				'values' => array_values( array_map( 'strval', $values ) ),
			);
		}
		return $out;
	}
}
