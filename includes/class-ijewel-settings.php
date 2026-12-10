<?php
/**
 * The store's iJewel settings: a section of WooCommerce › Settings › Products ("iJewel 3D"), as WooCommerce's guidelines
 * place a few settings of an extension. The same settings and defaults as the iJewel Shopify app's Store settings, and
 * two of WooCommerce's own: when the 3D opens full screen, and which iJewel workspace the account is in.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Ijewel_Settings {

	const SECTION = 'ijewel_3d';

	/**
	 * Key => default. Checkboxes store "yes" or "no", as WooCommerce's own.
	 *
	 * @var array<string, string>
	 */
	const DEFAULTS = array(
		'buttons'        => 'yes',
		'material_panel' => 'no',
		'preload'        => 'yes',
		'first'          => 'no',
		'tryon_button'   => 'no',
		'caption'        => '',
		'look'           => 'theme',
		'height'         => '',
		'height_phone'   => '',
		'breakpoint'     => '768',
		'workspace'      => 'drive',
	);

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'woocommerce_get_sections_products', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_products', array( __CLASS__, 'fields' ), 10, 2 );
	}

	/**
	 * The option name of a setting.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function name( $key ) {
		return 'ijewel_3d_' . $key;
	}

	/**
	 * A setting's value, or its default.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function get( $key ) {
		$value = get_option( self::name( $key ), self::DEFAULTS[ $key ] );
		return is_scalar( $value ) ? (string) $value : self::DEFAULTS[ $key ];
	}

	/**
	 * A checkbox setting.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * A height setting as a CSS length ("600px", "70vh"; a plain number is in px), or '' when empty or not a length.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function length( $key ) {
		$value = strtolower( str_replace( ' ', '', self::get( $key ) ) );
		if ( preg_match( '/^\d{1,4}(\.\d{1,2})?$/', $value ) ) {
			$value .= 'px';
		}
		return preg_match( '/^\d{1,4}(\.\d{1,2})?(px|vh|svh|dvh|lvh|em|rem)$/', $value ) && (float) $value > 0 ? $value : '';
	}

	/**
	 * The address of the settings section.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=wc-settings&tab=products&section=' . self::SECTION );
	}

	/**
	 * Adds the section to the Products tab.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function section( $sections ) {
		$sections[ self::SECTION ] = __( 'iJewel 3D', 'ijewel3d' );
		return $sections;
	}

	/**
	 * The fields of the section.
	 *
	 * @param array  $settings The tab's settings.
	 * @param string $section  The section shown.
	 * @return array
	 */
	public static function fields( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		return array(
			array(
				'type' => 'title',
				'id'   => 'ijewel_3d_view',
				'name' => __( 'The 3D view', 'ijewel3d' ),
				'desc' => sprintf(
					/* translators: %s: link to Products › iJewel 3D */
					__( 'For every product with a design from iJewel. Your iJewel account and its configurators are on %s.', 'ijewel3d' ),
					'<a href="' . esc_url( Ijewel_Admin::page_url() ) . '">' . esc_html__( 'Products › iJewel 3D', 'ijewel3d' ) . '</a>'
				),
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::name( 'buttons' ),
				'name'    => __( 'Buttons', 'ijewel3d' ),
				'desc'    => __( "Show the 3D view's buttons: quality, reset view, rotate, zoom, full screen", 'ijewel3d' ),
				'default' => self::DEFAULTS['buttons'],
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::name( 'material_panel' ),
				'name'    => __( 'Material panel', 'ijewel3d' ),
				'desc'    => __( "Show the 3D's own material choices beside the product's options. A choice in either changes the other.", 'ijewel3d' ),
				'default' => self::DEFAULTS['material_panel'],
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::name( 'preload' ),
				'name'    => __( 'Load in the background', 'ijewel3d' ),
				'desc'    => __( 'Recommended. Once the page has loaded, the 3D loads hidden behind the photo, so a click shows it at once. Not on phones, nor when the browser asks to save data. Off: the 3D loads on the click.', 'ijewel3d' ),
				'default' => self::DEFAULTS['preload'],
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::name( 'first' ),
				'name'    => __( 'Show the 3D first', 'ijewel3d' ),
				'desc'    => __( "The page opens with the photo, for search engines and a fast page. Once the page has loaded, the 3D loads behind the photo and takes its place when it is ready; the shopper's \"Photo\" button goes back. On desktop: on phones the photo stays, with the 3D button. Off: the 3D shows when the shopper clicks 3D.", 'ijewel3d' ),
				'default' => self::DEFAULTS['first'],
			),
			array(
				'type'    => 'checkbox',
				'id'      => self::name( 'tryon_button' ),
				'name'    => __( 'Try-On button', 'ijewel3d' ),
				'desc'    => __( 'Show "Try it on your hand" on 3D products: a large button over the 3D of a design with Try-On, as on ring configurators. The small Try-On button in the side bar stays.', 'ijewel3d' ),
				'default' => self::DEFAULTS['tryon_button'],
			),
			array(
				'type'        => 'text',
				'id'          => self::name( 'caption' ),
				'name'        => __( 'Caption in the 3D view', 'ijewel3d' ),
				'placeholder' => __( 'For example: Shown in 18k yellow gold', 'ijewel3d' ),
				'default'     => '',
			),
			array(
				'type'    => 'number',
				'id'      => self::name( 'breakpoint' ),
				'name'    => __( 'Full screen below', 'ijewel3d' ),
				'desc'    => __( 'px. On a narrower screen the 3D opens full screen.', 'ijewel3d' ),
				'default' => self::DEFAULTS['breakpoint'],
				'css'     => 'width: 90px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ijewel_3d_view',
			),
			array(
				'type' => 'title',
				'id'   => 'ijewel_3d_configurators',
				'name' => __( 'Configurators', 'ijewel3d' ),
			),
			array(
				'type'    => 'select',
				'id'      => self::name( 'look' ),
				'name'    => __( 'Look on your store', 'ijewel3d' ),
				'options' => array(
					'theme'        => __( "Your theme's style: the choices in your theme's look, beside your Add to cart", 'ijewel3d' ),
					'configurator' => __( 'iJewel configurator: as you made it in iJewel', 'ijewel3d' ),
				),
				'default' => self::DEFAULTS['look'],
			),
			array(
				'type'        => 'text',
				'id'          => self::name( 'height' ),
				'name'        => __( '3D height', 'ijewel3d' ),
				'desc'        => __( 'For example 600px or 70vh. Empty: automatic (in your theme\'s style, a square as wide as the photo column).', 'ijewel3d' ),
				'placeholder' => __( 'Automatic', 'ijewel3d' ),
				'default'     => self::DEFAULTS['height'],
				'css'         => 'width: 120px;',
			),
			array(
				'type'        => 'text',
				'id'          => self::name( 'height_phone' ),
				'name'        => __( '3D height on phones', 'ijewel3d' ),
				'desc'        => __( 'On screens narrower than 768px. For example 480px or 70vh. Empty: automatic (taller than wide, 4:5).', 'ijewel3d' ),
				'placeholder' => __( 'Automatic', 'ijewel3d' ),
				'default'     => self::DEFAULTS['height_phone'],
				'css'         => 'width: 120px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ijewel_3d_configurators',
			),
			array(
				'type' => 'title',
				'id'   => 'ijewel_3d_advanced',
				'name' => __( 'Advanced', 'ijewel3d' ),
			),
			array(
				'type'    => 'text',
				'id'      => self::name( 'workspace' ),
				'name'    => __( 'iJewel workspace', 'ijewel3d' ),
				'desc'    => __( 'drive for iJewel Drive, or your company\'s own iJewel workspace. Change it only before you sign in.', 'ijewel3d' ),
				'default' => self::DEFAULTS['workspace'],
				'css'     => 'width: 160px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ijewel_3d_advanced',
			),
		);
	}
}
