<?php
/**
 * The product screen's "iJewel 3D" tab (Product data), where WooCommerce merchants edit a product's own things:
 *
 * - a simple or variable product: Choose a design (the signed-in account's folders and designs), the 3D preview,
 *   the match table (each attribute value → a material of the design, read from the design's file, guessed by name
 *   and from what the store matched before), Remove 3D; saved with the product's Update;
 * - an iJewel configurator product: its configurator, Open in iJewel, and where to update it.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The product tab.
 */
class Ijewel_Product_Tab {

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_ijewel_3d_items', array( __CLASS__, 'ajax_items' ) );
	}

	/**
	 * The tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['ijewel_3d'] = array(
			'label'    => __( 'iJewel 3D', 'ijewel3d' ),
			'target'   => 'ijewel_3d_data',
			'class'    => array( 'show_if_simple', 'show_if_variable', 'show_if_' . Ijewel_Configurator::TYPE ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * The panel.
	 */
	public static function panel() {
		global $product_object;
		$product = $product_object instanceof WC_Product ? $product_object : null;
		echo '<div id="ijewel_3d_data" class="panel woocommerce_options_panel hidden ijewel-tab">';
		$original = Ijewel_I18n::original_product( $product );
		if ( $original ) {
			// A translation: its 3D fields are copied from the original (wpml-config.xml), so they are set there.
			echo '<p class="ijewel-tab__note">' . sprintf(
				/* translators: %s: link to the original product */
				esc_html__( 'This product is a translation. Its 3D comes from the original product, %s: choose the design and match the values there.', 'ijewel3d' ),
				'<a href="' . esc_url( (string) get_edit_post_link( $original->get_id() ) ) . '">' . esc_html( $original->get_name() ) . '</a>'
			) . '</p>';
		} elseif ( Ijewel_Configurator::is( $product ) ) {
			self::configurator_panel( $product );
		} else {
			self::design_panel( $product );
		}
		echo '</div>';
	}

	/**
	 * The saved values, in the fields the product's Update sends.
	 *
	 * @param WC_Product|null $product Product.
	 */
	private static function fields( $product ) {
		echo '<input type="hidden" name="ijewel_design" value="' . esc_attr( $product ? Ijewel_Design::link( $product ) : '' ) . '" data-ijewel-field="design">';
		echo '<input type="hidden" name="ijewel_matches" value="' . esc_attr( $product ? Ijewel_Design::matches( $product ) : '' ) . '" data-ijewel-field="matches">';
		echo '<input type="hidden" name="ijewel_tab" value="1">';
	}

	/**
	 * The design part of the panel. The script (admin.js) draws the picker, the preview and the match table.
	 *
	 * @param WC_Product|null $product Product.
	 */
	private static function design_panel( $product ) {
		self::fields( $product );
		$data = array(
			'options' => $product ? Ijewel_Design::options( $product ) : array(),
			'learned' => (object) Ijewel_Design::learned(),
			'link'    => $product ? Ijewel_Design::link( $product ) : '',
		);
		echo '<div class="ijewel-design" data-ijewel-design="' . esc_attr( wp_json_encode( $data ) ) . '">';
		echo '<div class="ijewel-design__head"><div class="ijewel-design__name" data-ijewel-name></div>';
		echo '<button type="button" class="button button-primary" data-ijewel-choose>' . esc_html__( 'Choose a design', 'ijewel3d' ) . '</button> ';
		echo '<button type="button" class="button-link button-link-delete" data-ijewel-remove hidden>' . esc_html__( 'Remove 3D', 'ijewel3d' ) . '</button></div>';
		echo '<div class="ijewel-design__body"><iframe class="ijewel-design__preview" data-ijewel-preview title="' . esc_attr__( '3D preview', 'ijewel3d' ) . '" allow="fullscreen; xr-spatial-tracking" hidden></iframe>';
		echo '<div class="ijewel-design__match" data-ijewel-match></div></div>';
		echo '<p class="ijewel-tab__note description" data-ijewel-note></p>';
		echo '</div>';
		echo '<dialog class="ijewel-picker" data-ijewel-picker><div class="ijewel-picker__bar"><strong>' . esc_html__( 'Choose a design', 'ijewel3d' ) . '</strong><button type="button" class="button-link" data-ijewel-close aria-label="' . esc_attr__( 'Close', 'ijewel3d' ) . '">&times;</button></div>';
		echo '<div class="ijewel-picker__crumbs" data-ijewel-crumbs></div><div class="ijewel-picker__items" data-ijewel-items></div></dialog>';
	}

	/**
	 * The panel of a configurator product.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function configurator_panel( $product ) {
		$design = Ijewel_Configurator::of( $product );
		$axes   = Ijewel_Configurator::axes( $product );
		echo '<p class="ijewel-tab__note">';
		if ( $design ) {
			echo sprintf(
				/* translators: %s: configurator name */
				esc_html__( 'Shoppers build this product in the iJewel configurator %s, and iJewel prices each build.', 'ijewel3d' ),
				'<strong>' . esc_html( $axes && '' !== $axes['name'] ? $axes['name'] : $design['id'] ) . '</strong>'
			) . ' <a href="' . esc_url( Ijewel_Drive::app_url( 'configurators/' . rawurlencode( $design['id'] ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in iJewel', 'ijewel3d' ) . '</a>';
		} else {
			esc_html_e( 'This product has no configurator yet.', 'ijewel3d' );
		}
		echo '</p><p class="ijewel-tab__note description">' . sprintf(
			/* translators: %s: link to Products › iJewel 3D */
			esc_html__( 'Configurator products are made and updated from your iJewel configurators on %s. The price above is the default build\'s; the cart shows the price of the ring the shopper built.', 'ijewel3d' ),
			'<a href="' . esc_url( Ijewel_Admin::page_url() ) . '">' . esc_html__( 'Products › iJewel 3D', 'ijewel3d' ) . '</a>'
		) . '</p>';
	}

	/**
	 * Saves the design and its matches with the product.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checked the product screen's nonce.
		if ( ! isset( $_POST['ijewel_tab'] ) || Ijewel_Configurator::is( $product ) ) {
			return;
		}
		$link    = isset( $_POST['ijewel_design'] ) ? sanitize_text_field( wp_unslash( $_POST['ijewel_design'] ) ) : '';
		$matches = isset( $_POST['ijewel_matches'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ijewel_matches'] ) ) : '';
		// phpcs:enable
		Ijewel_Design::save( $product, $link, $matches );
	}

	/**
	 * The admin pages' folder rows (listed from the Drive in the browser, with the shop manager's own iJewel sign-in) as
	 * the pages show them (Ijewel_Account::items): the picker, Match and the configurators read them so.
	 */
	public static function ajax_items() {
		if ( ! current_user_can( 'edit_products' ) || ! check_ajax_referer( 'ijewel_3d_admin', false, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'ijewel3d' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON: Ijewel_Account::posted_rows() sanitizes each field it keeps.
		$rows = isset( $_POST['rows'] ) ? Ijewel_Account::posted_rows( wp_unslash( $_POST['rows'] ) ) : array();
		$base = isset( $_POST['base'] ) ? sanitize_text_field( wp_unslash( $_POST['base'] ) ) : '/';
		// Also where the Drive serves files: admin.js asks for it when it reads a product's design.
		$files = Ijewel_Account::files_base();
		wp_send_json_success(
			array(
				'items' => Ijewel_Account::items( $rows, $base, $files ),
				'files' => $files,
			)
		);
	}
}
