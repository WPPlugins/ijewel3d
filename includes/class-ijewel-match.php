<?php
/**
 * Match 3D designs: a bulk action of Products › All Products. The selected products open on Products › iJewel 3D with
 * a design guessed for each one that has none (by SKU, slug, then name, as the iJewel Shopify app's Match), the
 * jeweller changes what is wrong and saves.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * Match 3D designs.
 */
class Ijewel_Match {

	const ACTION = 'ijewel_3d_match';
	const MAX    = 50;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'action' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handle' ), 10, 3 );
		add_action( 'admin_post_ijewel_3d_match_save', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_ijewel_3d_match_table', array( __CLASS__, 'ajax_table' ) );
	}

	/**
	 * The bulk action.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function action( $actions ) {
		if ( current_user_can( 'edit_products' ) ) {
			$actions[ self::ACTION ] = __( 'Match 3D designs', 'ijewel3d' );
		}
		return $actions;
	}

	/**
	 * The bulk action opens the review on the plugin's page.
	 *
	 * @param string $redirect Where WordPress goes back to.
	 * @param string $action   The action.
	 * @param int[]  $ids      Selected products.
	 * @return string
	 */
	public static function handle( $redirect, $action, $ids ) {
		if ( self::ACTION !== $action ) {
			return $redirect;
		}
		return Ijewel_Admin::page_url( array( 'match' => implode( ',', array_slice( array_map( 'absint', $ids ), 0, self::MAX ) ) ) );
	}

	/**
	 * Lower-case letters and digits of a name, without a file extension: "RING-001 Oval.glb" and "ring001oval" match.
	 *
	 * @param string $text Name.
	 * @return string
	 */
	public static function key( $text ) {
		$text = preg_replace( '/\.(glb|gltf|vjson|zip|fbx|obj|3dm|stl|usdz)$/i', '', strtolower( (string) $text ) );
		return preg_replace( '/[^a-z0-9]/', '', $text );
	}

	/**
	 * The best design for a product, or null: exact first (SKU, then slug, then name), then a design name that contains
	 * a SKU (at least 4 characters), or one the product name contains (at least 6 characters and a third of the name).
	 *
	 * @param array $product {skus, slug, title}.
	 * @param array $designs [{name, …}].
	 * @return array|null {design, by, exact}
	 */
	public static function suggest( $product, $designs ) {
		$named = array();
		foreach ( $designs as $design ) {
			$key = self::key( $design['name'] );
			if ( '' !== $key ) {
				$named[] = array( $design, $key );
			}
		}
		$skus  = array_values( array_filter( array_map( array( __CLASS__, 'key' ), $product['skus'] ) ) );
		$slug  = self::key( $product['slug'] );
		$title = self::key( $product['title'] );
		foreach ( array( 'sku' => $skus, 'slug' => array( $slug ), 'title' => array( $title ) ) as $by => $keys ) {
			foreach ( $named as $entry ) {
				if ( in_array( $entry[1], $keys, true ) ) {
					return array( 'design' => $entry[0], 'by' => $by, 'exact' => true );
				}
			}
		}
		foreach ( $named as $entry ) {
			foreach ( $skus as $sku ) {
				if ( strlen( $sku ) >= 4 && false !== strpos( $entry[1], $sku ) ) {
					return array( 'design' => $entry[0], 'by' => 'sku', 'exact' => false );
				}
			}
		}
		$best = null;
		foreach ( $named as $entry ) {
			if ( strlen( $entry[1] ) >= 6 && strlen( $entry[1] ) * 3 >= strlen( $title ) && false !== strpos( $title, $entry[1] ) && ( ! $best || strlen( $entry[1] ) > strlen( $best[1] ) ) ) {
				$best = $entry;
			}
		}
		return $best ? array( 'design' => $best[0], 'by' => 'title', 'exact' => false ) : null;
	}

	/**
	 * A product's SKUs (its own and its variations').
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	private static function skus( $product ) {
		$skus = array( $product->get_sku() );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( array_slice( $product->get_children(), 0, 20 ) as $child ) {
				$variation = wc_get_product( $child );
				$skus[]    = $variation ? $variation->get_sku() : '';
			}
		}
		return array_values( array_unique( array_filter( $skus ) ) );
	}

	/**
	 * The review.
	 *
	 * @param string $ids Comma-separated product ids.
	 */
	public static function render( $ids ) {
		$ids = array_slice( array_filter( array_map( 'absint', explode( ',', $ids ) ) ), 0, self::MAX );
		// The account's models are listed from the Drive in the browser (the shop manager's own sign-in, admin.js); the
		// table comes from ajax_table with them.
		echo '<div class="wrap ijewel-admin"><h1>' . esc_html__( 'Match 3D designs', 'ijewel3d' ) . '</h1><div data-ijewel-match="' . esc_attr( implode( ',', $ids ) ) . '"><p class="description">…</p></div></div>';
	}

	/**
	 * The Match table, for admin.js: the products and the account's models, as it listed them.
	 */
	public static function ajax_table() {
		if ( ! current_user_can( 'edit_products' ) || ! check_ajax_referer( 'ijewel_3d_admin', false, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'ijewel3d' ) ), 403 );
		}
		$ids     = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON: every decoded value goes through sanitize_text_field (map_deep).
		$given   = isset( $_POST['designs'] ) ? map_deep( json_decode( wp_unslash( $_POST['designs'] ), true ), 'sanitize_text_field' ) : array();
		$designs = array();
		foreach ( is_array( $given ) ? $given : array() as $d ) {
			if ( is_array( $d ) && isset( $d['id'], $d['name'] ) && preg_match( '/^[A-Za-z0-9_-]{6,64}$/D', (string) $d['id'] ) ) {
				$designs[] = array(
					'id'     => (string) $d['id'],
					'name'   => (string) $d['name'],
					'public' => ! empty( $d['public'] ),
				);
			}
		}
		ob_start();
		self::table( array_slice( array_filter( array_map( 'absint', explode( ',', $ids ) ) ), 0, self::MAX ), $designs );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * The Match table.
	 *
	 * @param int[] $ids     Product ids.
	 * @param array $designs The account's models: {id, name, public}.
	 */
	private static function table( $ids, $designs ) {
		$products = array_filter( array_map( 'wc_get_product', $ids ) );
		$public = array_values(
			array_filter(
				$designs,
				static function ( $d ) {
					return $d['public'];
				}
			)
		);
		echo '<p class="description">' . esc_html__( 'A design is guessed for each product without 3D, by its SKU, slug and name. Change what is wrong, then Save. Only designs shared as "Anyone with the link" can be chosen: shoppers cannot open the others.', 'ijewel3d' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ijewel_3d_match_save' );
		echo '<input type="hidden" name="action" value="ijewel_3d_match_save"><table class="widefat striped ijewel-match"><thead><tr><th></th><th>' . esc_html__( 'Product', 'ijewel3d' ) . '</th><th>' . esc_html__( 'Design', 'ijewel3d' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $products as $product ) {
			$image = $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), array( 48, 48 ) ) : '';
			echo '<tr data-ijewel-match-row="' . esc_attr( $product->get_id() ) . '"><td class="ijewel-pic">' . $image . '</td><td><strong>' . esc_html( $product->get_name() ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image.
			if ( Ijewel_Configurator::is( $product ) ) {
				echo '<br><span class="description">' . esc_html__( 'Configurator', 'ijewel3d' ) . '</span></td><td colspan="2"><span class="description">' . esc_html__( 'Its 3D is its configurator.', 'ijewel3d' ) . '</span></td></tr>';
				continue;
			}
			$link    = Ijewel_Design::link( $product );
			$current = $link ? Ijewel_Account::design_of( $link ) : null;
			$guess   = $link ? null : self::suggest(
				array(
					'skus'  => self::skus( $product ),
					'slug'  => $product->get_slug(),
					'title' => $product->get_name(),
				),
				$public
			);
			$pick    = $guess ? $guess['design']['id'] : ( $current ? $current['id'] : '' );
			echo '<br><span class="description">' . ( $link ? esc_html__( 'Has 3D now', 'ijewel3d' ) : esc_html__( 'No 3D yet', 'ijewel3d' ) ) . '</span></td>';
			echo '<td><select name="design[' . esc_attr( $product->get_id() ) . ']"><option value="">' . ( $link ? esc_html__( 'Keep its 3D', 'ijewel3d' ) : esc_html__( 'No design', 'ijewel3d' ) ) . '</option>';
			foreach ( $designs as $design ) {
				echo '<option value="' . esc_attr( $design['id'] ) . '"' . selected( $pick, $design['id'], false ) . disabled( ! $design['public'], true, false ) . '>' . esc_html( $design['name'] ) . ( $design['public'] ? '' : ' ' . esc_html__( '(not shared: share it in iJewel first)', 'ijewel3d' ) ) . '</option>';
			}
			echo '</select></td><td>';
			if ( $link ) {
				echo '<span class="ijewel-badge ijewel-badge--ok">' . esc_html__( 'Has 3D', 'ijewel3d' ) . '</span>';
			} elseif ( $guess ) {
				$by = array(
					'sku'   => __( 'SKU', 'ijewel3d' ),
					'slug'  => __( 'slug', 'ijewel3d' ),
					'title' => __( 'name', 'ijewel3d' ),
				);
				echo '<span class="ijewel-badge' . ( $guess['exact'] ? ' ijewel-badge--ok' : ' ijewel-badge--attention' ) . '">' . esc_html(
					sprintf(
						/* translators: %s: SKU, slug or name */
						$guess['exact'] ? __( 'By %s', 'ijewel3d' ) : __( 'Likely, by %s', 'ijewel3d' ),
						$by[ $guess['by'] ]
					)
				) . '</span>';
			} else {
				echo '<span class="ijewel-badge">' . esc_html__( 'Not matched', 'ijewel3d' ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save', 'ijewel3d' ) . '</button> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Back to products', 'ijewel3d' ) . '</a></p></form>';
	}

	/**
	 * Saves the chosen designs. A new design drops the old one's matches (they named its materials).
	 */
	public static function save() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You cannot edit products.', 'ijewel3d' ), 403 );
		}
		check_admin_referer( 'ijewel_3d_match_save' );
		$chosen = isset( $_POST['design'] ) && is_array( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked below.
		$saved  = 0;
		foreach ( $chosen as $id => $design ) {
			$product = wc_get_product( absint( $id ) );
			$design  = sanitize_text_field( (string) $design );
			if ( ! $product || Ijewel_Configurator::is( $product ) || ! preg_match( '/^[A-Za-z0-9_-]{6,64}$/D', $design ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
				continue;
			}
			$current = Ijewel_Account::design_of( Ijewel_Design::link( $product ) );
			if ( $current && $current['id'] === $design ) {
				continue;
			}
			Ijewel_Design::save( $product, Ijewel_Account::link( $design ), '' );
			$product->save();
			++$saved;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'          => 'product',
					Ijewel_Products_List::FILTER => 'yes',
					'ijewel_matched'     => $saved,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}
}
