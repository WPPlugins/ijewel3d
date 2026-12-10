<?php
/**
 * Products › All Products: a "3D" column and a "3D" filter, where WooCommerce plugins show which products they touch
 * (the iJewel Shopify app's "Products with 3D" list).
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The products list.
 */
class Ijewel_Products_List {

	/** The filter's query argument. */
	const FILTER = 'ijewel_3d';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		add_filter( 'woocommerce_product_filters', array( __CLASS__, 'filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ) );
	}

	/**
	 * The column, after the name.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['ijewel_3d'] = __( '3D', 'ijewel3d' );
			}
		}
		return isset( $out['ijewel_3d'] ) ? $out : $out + array( 'ijewel_3d' => __( '3D', 'ijewel3d' ) );
	}

	/**
	 * A product's cell: Configurator, Follows its options, 3D, or nothing.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Product id.
	 */
	public static function cell( $column, $post_id ) {
		if ( 'ijewel_3d' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( Ijewel_Configurator::is( $product ) ) {
			echo '<span class="ijewel-badge ijewel-badge--ok">' . esc_html__( 'Configurator', 'ijewel3d' ) . '</span>';
		} elseif ( $product && '' !== Ijewel_Design::link( $product ) ) {
			echo '<span class="ijewel-badge ijewel-badge--ok">' . ( '' !== Ijewel_Design::matches( $product ) ? esc_html__( '3D, follows options', 'ijewel3d' ) : esc_html__( '3D', 'ijewel3d' ) ) . '</span>';
		} else {
			echo '<span class="ijewel-none" aria-hidden="true">–</span>';
		}
	}

	/**
	 * The filter, beside WooCommerce's own.
	 *
	 * @param string $output The filters' HTML.
	 * @return string
	 */
	public static function filter( $output ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$current = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		$output .= '<select name="' . esc_attr( self::FILTER ) . '"><option value="">' . esc_html__( 'Filter by 3D', 'ijewel3d' ) . '</option>';
		foreach ( array(
			'yes' => __( 'With 3D', 'ijewel3d' ),
			'no'  => __( 'Without 3D', 'ijewel3d' ),
		) as $value => $label ) {
			$output .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $output . '</select>';
	}

	/**
	 * Applies the filter.
	 *
	 * @param WP_Query $query The list's query.
	 */
	public static function query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$want = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		if ( 'yes' === $want || 'no' === $want ) {
			$query->set( 'meta_query', array( self::meta_query( 'yes' === $want ) ) );
		}
	}

	/**
	 * The meta query of products with (or without) 3D: a design or a configurator.
	 *
	 * @param bool $with With 3D.
	 * @return array
	 */
	private static function meta_query( $with ) {
		return $with
			? array(
				'relation' => 'OR',
				array(
					'key'     => Ijewel_Design::LINK,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => Ijewel_Configurator::LINK,
					'compare' => 'EXISTS',
				),
			)
			: array(
				'relation' => 'AND',
				array(
					'key'     => Ijewel_Design::LINK,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => Ijewel_Configurator::LINK,
					'compare' => 'NOT EXISTS',
				),
			);
	}

	/**
	 * The products with 3D, most recently changed first.
	 *
	 * @param int $limit How many.
	 * @return WC_Product[]
	 */
	public static function with_3d( $limit ) {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => $limit,
				'orderby'        => 'modified',
				'fields'         => 'ids',
				'meta_query'     => array( self::meta_query( true ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin page.
			)
		);
		return array_filter( array_map( 'wc_get_product', $ids ) );
	}

	/**
	 * How many products have 3D.
	 *
	 * @return int
	 */
	public static function count_with_3d() {
		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( self::meta_query( true ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin page.
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * The products list filtered to products with 3D.
	 *
	 * @return string
	 */
	public static function url_with_3d() {
		return add_query_arg( array( 'post_type' => 'product', self::FILTER => 'yes' ), admin_url( 'edit.php' ) );
	}
}
