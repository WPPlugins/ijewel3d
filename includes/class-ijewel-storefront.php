<?php
/**
 * The product page.
 *
 * - A product with a design: the page config (JSON) and the 3D scripts (core.js, viewer.js), on that product's page
 *   only, deferred; nothing loads from iJewel until the shopper clicks "3D" (or, on desktop, once the page is idle
 *   with "Load in the background").
 * - A configurator product: the configurator in the gallery's place (WooCommerce's gallery template, and the Product
 *   Gallery block), and, in the theme's style, its choices above the product's Add to cart (builder.js); as the iJewel
 *   configurator, its own choices, price and Add to cart (configurator.js), the theme's giving way.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The product page.
 */
class Ijewel_Storefront {

	/**
	 * The page config, built in wp_enqueue_scripts and printed in wp_footer.
	 *
	 * @var array|null
	 */
	private static $config = null;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_config' ), 5 );
		// Late: themes put their own gallery template in place on the same filter (Uncode at 10), and on a configurator
		// product only the 3D stage can run the choices.
		add_filter( 'wc_get_template', array( __CLASS__, 'gallery_template' ), 999, 2 );
		add_filter( 'render_block_woocommerce/product-gallery', array( __CLASS__, 'gallery_block' ), 10, 2 );
		add_action( 'woocommerce_' . Ijewel_Configurator::TYPE . '_add_to_cart', array( __CLASS__, 'add_to_cart' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'state_field' ) );
		add_action( 'wc_ajax_ijewel_3d_price', array( __CLASS__, 'ajax_price' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 999, 2 );
	}

	/**
	 * The price of the page's configurator product, wherever the theme prints it (the summary, the Price block, a page
	 * builder's price module as Uncode's): marked, so builder.js shows the build's price there.
	 *
	 * @param string     $html    The price, as HTML.
	 * @param WC_Product $product The product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( '' === $html || ! $product instanceof WC_Product || ! Ijewel_Configurator::is( $product ) ) {
			return $html;
		}
		$page = self::product();
		if ( ! $page || $page->get_id() !== $product->get_id() ) {
			return $html;
		}
		return '<span class="ijv-price" data-ijewel-product="' . esc_attr( (string) $product->get_id() ) . '">' . $html . '</span>';
	}

	/**
	 * The product of the page, when it is a product page.
	 *
	 * @return WC_Product|null
	 */
	private static function product() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return null;
		}
		$product = wc_get_product( get_queried_object_id() );
		return $product instanceof WC_Product ? $product : null;
	}

	/**
	 * The look of configurator products.
	 *
	 * @return string theme or configurator
	 */
	private static function look() {
		return 'configurator' === Ijewel_Settings::get( 'look' ) ? 'configurator' : 'theme';
	}

	/**
	 * The words of the 3D's large Try-On button in the shopper's language, by the embed page's parameter.
	 *
	 * @return array<string, string>
	 */
	public static function tryon_labels() {
		return array(
			'tryOnLabel'         => __( 'Try it on your hand', 'ijewel3d' ),
			'tryOnStartingLabel' => __( 'Starting…', 'ijewel3d' ),
			'tryOnStopLabel'     => __( 'Stop try-on', 'ijewel3d' ),
		);
	}

	/**
	 * Builds the page config and enqueues what it needs.
	 */
	public static function enqueue() {
		$product = self::product();
		if ( ! $product ) {
			return;
		}
		$settings = array(
			'buttons'       => Ijewel_Settings::on( 'buttons' ),
			'materialPanel' => Ijewel_Settings::on( 'material_panel' ),
			'preload'       => Ijewel_Settings::on( 'preload' ),
			'first'         => Ijewel_Settings::on( 'first' ),
			'caption'       => Ijewel_Settings::get( 'caption' ),
			'breakpoint'    => (int) Ijewel_Settings::get( 'breakpoint' ),
			'tryOnButton'   => Ijewel_Settings::on( 'tryon_button' ),
			'tryOnLabels'   => self::tryon_labels(),
		);
		$url      = plugins_url( 'assets/', IJEWEL_3D_FILE );
		$version  = IJEWEL_3D_VERSION;
		$footer   = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);
		if ( Ijewel_Configurator::is( $product ) ) {
			$design = Ijewel_Configurator::of( $product );
			if ( ! $design ) {
				return;
			}
			self::$config = array(
				'product'       => $product->get_id(),
				'configurator'  => true,
				'look'          => self::look(),
				'link'          => $design['link'],
				'settings'      => $settings,
				'priceUrl'      => WC_AJAX::get_endpoint( 'ijewel_3d_price' ),
				'addUrl'        => rest_url( 'wc/store/v1/cart/add-item' ),
				'storeApiNonce' => wp_create_nonce( 'wc_store_api' ),
				'cartUrl'       => wc_get_cart_url(),
				'names'         => (object) self::names( $product ),
			);
			wp_enqueue_style( 'ijewel3d', $url . 'viewer.css', array(), $version );
			$css = self::stage_css();
			if ( '' !== $css ) {
				wp_add_inline_style( 'ijewel3d', $css );
			}
			wp_register_script( 'ijewel3d-core', $url . 'core.js', array(), $version, $footer );
			wp_enqueue_script( 'ijewel3d-configurator', $url . ( 'theme' === self::look() ? 'builder.js' : 'configurator.js' ), array( 'ijewel3d-core' ), $version, $footer );
			return;
		}
		$link = Ijewel_Design::link( $product );
		if ( '' === $link ) {
			return;
		}
		self::$config = array(
			'product'    => $product->get_id(),
			'link'       => $link,
			'mapping'    => Ijewel_Design::matches( $product ),
			'attributes' => $product->is_type( 'variable' ) ? (object) self::attribute_names( $product ) : new stdClass(),
			'settings'   => $settings,
		);
		wp_enqueue_style( 'ijewel3d', $url . 'viewer.css', array(), $version );
		wp_register_script( 'ijewel3d-core', $url . 'core.js', array(), $version, $footer );
		wp_enqueue_script( 'ijewel3d-viewer', $url . 'viewer.js', array( 'ijewel3d-core' ), $version, $footer );
	}

	/**
	 * The height of a configurator product's 3D (settings "3D height" and "3D height on phones"), as CSS. Empty settings:
	 * no CSS, viewer.css's own (in the theme's style a square, 4:5 on phones; most of the screen as the iJewel
	 * configurator). Phones are screens narrower than 768px, as in viewer.css.
	 *
	 * @return string
	 */
	private static function stage_css() {
		$rule   = '.ijewel-configurator-page .ijv-config-stage{aspect-ratio:auto;max-height:none;height:%s}';
		$css    = '';
		$height = Ijewel_Settings::length( 'height' );
		if ( '' !== $height ) {
			$css .= '@media (min-width:768px){' . sprintf( $rule, $height ) . '}';
		}
		$height = Ijewel_Settings::length( 'height_phone' );
		if ( '' !== $height ) {
			$css .= '@media (max-width:767.98px){' . sprintf( $rule, $height ) . '}';
		}
		return $css;
	}

	/**
	 * Per attribute field, the name of each value as the matches write it. WooCommerce's fields carry a global
	 * attribute's slug ("yellow-gold"); the matches name the value as the shopper reads it ("Yellow Gold"). On a
	 * translation the matches are the original's, so each value is named in the original's words: a global
	 * attribute's term through its translation, a product's own attribute by its place in the original's list.
	 *
	 * @param WC_Product $product A variable product.
	 * @return array
	 */
	private static function attribute_names( $product ) {
		$out      = array();
		$original = Ijewel_I18n::original_product( $product );
		$theirs   = $original ? array_values( $original->get_attributes() ) : array();
		foreach ( array_values( $product->get_attributes() ) as $i => $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute ) {
				continue;
			}
			$names = array();
			if ( $attribute->is_taxonomy() ) {
				foreach ( $attribute->get_terms() ? $attribute->get_terms() : array() as $term ) {
					$names[ $term->slug ] = Ijewel_I18n::term_name( $term );
				}
			} elseif ( isset( $theirs[ $i ] ) && $theirs[ $i ] instanceof WC_Product_Attribute && ! $theirs[ $i ]->is_taxonomy() ) {
				$mine  = array_values( $attribute->get_options() );
				$words = array_values( $theirs[ $i ]->get_options() );
				if ( count( $mine ) === count( $words ) ) {
					$names = array_combine( array_map( 'strval', $mine ), array_map( 'strval', $words ) );
				}
			}
			if ( $names ) {
				$out[ 'attribute_' . sanitize_title( $attribute->get_name() ) ] = (object) $names;
			}
		}
		return $out;
	}

	/**
	 * The configurator's words in the shopper's language, where the configurator has a translation: per step key,
	 * {label, options: {option key: label}}. The theme-style look draws the steps the embed gives (in the
	 * configurator's own language) with these names. Read from the published form the cart prices with (kept ten
	 * minutes), so the page and the cart line name a build the same way.
	 *
	 * @param WC_Product $product A configurator product.
	 * @return array
	 */
	private static function names( $product ) {
		$design = Ijewel_Configurator::of( $product );
		$v2     = $design ? Ijewel_Cart::form( $design['id'] ) : null;
		$out    = array();
		foreach ( $v2 && ! empty( $v2['manifest']['axes'] ) ? $v2['manifest']['axes'] : array() as $axis ) {
			if ( ! is_array( $axis ) || empty( $axis['key'] ) ) {
				continue;
			}
			$options = array();
			foreach ( isset( $axis['options'] ) && is_array( $axis['options'] ) ? $axis['options'] : array() as $option ) {
				$word = is_array( $option ) && ! empty( $option['key'] ) ? Ijewel_I18n::label( $option, (string) $axis['key'] ) : '';
				// Only a name of its own (a translation, the shop's): an option without a label keeps the 3D's.
				if ( '' !== $word && (string) ( $option['label'] ?? '' ) !== $word && (string) $option['key'] !== $word ) {
					$options[ $option['key'] ] = $word;
				}
			}
			$label = Ijewel_I18n::label( $axis );
			if ( $options || $label !== (string) ( $axis['label'] ?? '' ) ) {
				$out[ $axis['key'] ] = array(
					'label'   => $label,
					'options' => (object) $options,
				);
			}
		}
		return $out;
	}

	/**
	 * Prints the config with the shopper's words.
	 */
	public static function print_config() {
		if ( null === self::$config ) {
			return;
		}
		$labels = array(
			'open'        => __( 'View in 3D', 'ijewel3d' ),
			'short'       => __( '3D', 'ijewel3d' ),
			'photo'       => __( 'Photo', 'ijewel3d' ),
			'close'       => __( 'Close 3D view', 'ijewel3d' ),
			'frame'       => __( 'Interactive 3D view of the product', 'ijewel3d' ),
			'choose'      => __( 'Choose', 'ijewel3d' ),
			/* translators: %s: the name of a configurator step, such as Metal */
			'choose-first' => __( 'Please choose %s first.', 'ijewel3d' ),
			'unpriced'    => Ijewel_Cart::message( 'unpriced' ),
			'retry'       => __( 'Try again', 'ijewel3d' ),
			'unavailable' => Ijewel_Cart::message( 'product' ),
			'on-request'  => Ijewel_Cart::message( 'on_request' ),
			'blocked'     => __( 'Not available with the other choices', 'ijewel3d' ),
			'moved'       => __( 'Also changed, so it can be made:', 'ijewel3d' ),
			'adding'      => __( 'Adding to your cart…', 'ijewel3d' ),
			'failed'      => __( 'This item could not be added to the cart. Please try again.', 'ijewel3d' ),
		);
		echo '<script type="application/json" id="ijewel3d-config"';
		foreach ( $labels as $key => $text ) {
			echo ' data-label-' . esc_attr( $key ) . '="' . esc_attr( $text ) . '"';
		}
		echo '>' . wp_json_encode( self::$config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
	}

	/**
	 * A class on the page of a configurator product, for the look's styles.
	 *
	 * @param array $classes Classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$product = self::product();
		if ( Ijewel_Configurator::is( $product ) ) {
			$classes[] = 'ijewel-configurator-page';
			$classes[] = 'ijewel-look-' . self::look();
		}
		return $classes;
	}

	// ---- The configurator in the gallery's place ----------------------------------------------------------

	/**
	 * The stage of a configurator product: the Drive's embed page, at once (the configurator is the product's picture).
	 *
	 * @param WC_Product $product A configurator product.
	 * @return string
	 */
	private static function stage( $product ) {
		$design = Ijewel_Configurator::of( $product );
		if ( ! $design ) {
			return '';
		}
		$off   = 'isShare=false&isTitle=false' . ( Ijewel_Settings::on( 'buttons' ) ? '' : '&isQuality=false&isResetView=false&isRotateCamera=false&isFitObject=false&isFullScreen=false&isPlayCameraViews=false&isPlayAnimations=false' );
		// In the theme's style the choices are the theme's: no panel in the 3D. As the iJewel configurator: its own.
		$panel = 'theme' === self::look() ? '&isConfigurator=false' : '';
		$src   = 'https://ijewel3d.com/' . $design['workspace'] . '/files/embedded?id=' . rawurlencode( $design['id'] ) . '&isAutoplay=true&isRemoveLoadingCover=true&' . $off . $panel . '&' . http_build_query( self::tryon_labels(), '', '&', PHP_QUERY_RFC3986 );
		// camera: the 3D's Try On. allowfullscreen as well as allow's fullscreen: older Safari reads only the attribute.
		return '<div class="woocommerce-product-gallery ijv-config-gallery"><div class="ijv-config-stage"><iframe src="' . esc_url( $src ) . '" title="' . esc_attr( $product->get_name() ) . '" allow="autoplay; fullscreen; xr-spatial-tracking; web-share; camera" allowfullscreen></iframe></div></div>';
	}

	/**
	 * WooCommerce's gallery template (classic themes and the Product Image Gallery block) of a configurator product.
	 *
	 * @param string $template The template file.
	 * @param string $name     Its name.
	 * @return string
	 */
	public static function gallery_template( $template, $name ) {
		if ( 'single-product/product-image.php' !== $name ) {
			return $template;
		}
		global $product;
		return Ijewel_Configurator::is( $product ) ? IJEWEL_3D_DIR . 'templates/configurator-gallery.php' : $template;
	}

	/**
	 * The Product Gallery block of a configurator product.
	 *
	 * @param string $html  The block's HTML.
	 * @param array  $block The block.
	 * @return string
	 */
	public static function gallery_block( $html, $block ) {
		$product = self::product();
		return Ijewel_Configurator::is( $product ) ? self::stage( $product ) : $html;
	}

	/**
	 * The stage, for the template.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function print_stage( $product ) {
		echo self::stage( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_url and esc_attr.
	}

	// ---- The add to cart of a configurator product ---------------------------------------------------------

	/**
	 * The add to cart area: in the theme's style, the choices (printed with the page from the saved choices, so they
	 * show at once) and the product's own Add to cart; as the iJewel configurator, only a line for its messages.
	 */
	public static function add_to_cart() {
		global $product;
		if ( ! Ijewel_Configurator::is( $product ) ) {
			return;
		}
		if ( 'configurator' === self::look() ) {
			echo '<p class="ijv-whole__status" aria-live="polite"></p>';
			return;
		}
		$axes  = Ijewel_Configurator::axes( $product );
		$names = self::names( $product );
		$step  = static function ( $axis ) use ( $names ) {
			return isset( $names[ $axis['key'] ]['label'] ) ? $names[ $axis['key'] ]['label'] : Ijewel_I18n::label( $axis );
		};
		$word  = static function ( $axis, $option ) use ( $names ) {
			$options = isset( $names[ $axis['key'] ]['options'] ) ? (array) $names[ $axis['key'] ]['options'] : array();
			return isset( $options[ $option['key'] ] ) ? $options[ $option['key'] ] : Ijewel_I18n::label( $option, $axis['key'] );
		};
		echo '<div class="ijv-builder-box">';
		foreach ( $axes ? $axes['axes'] : array() as $axis ) {
			$visual  = false;
			$current = '';
			foreach ( $axis['options'] as $option ) {
				$visual = $visual || '' !== $option['icon'] || '' !== $option['swatch'];
				if ( $option['key'] === $axis['selected'] ) {
					$current = $word( $axis, $option );
				}
			}
			if ( ! empty( $axis['required'] ) && '' === $axis['selected'] ) {
				$current = __( 'Choose', 'ijewel3d' );
			}
			echo '<fieldset class="ijv-axis" data-axis="' . esc_attr( $axis['key'] ) . '"><legend class="ijv-axis__label">' . esc_html( $step( $axis ) ) . ': <span>' . esc_html( $current ) . '</span></legend><div class="ijv-axis__options">';
			foreach ( $axis['options'] as $option ) {
				$on = $option['key'] === $axis['selected'];
				echo '<button type="button" class="ijv-tile' . ( $visual ? '' : ' ijv-tile--text' ) . ( $on ? ' is-on' : '' ) . '" data-axis="' . esc_attr( $axis['key'] ) . '" data-option="' . esc_attr( $option['key'] ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '" title="' . esc_attr( $word( $axis, $option ) ) . '">';
				if ( $visual ) {
					echo '' !== $option['icon'] ? '<img class="ijv-tile__icon" src="' . esc_url( $option['icon'] ) . '" alt="" width="40" height="40" loading="lazy">' : '<i class="ijv-tile__swatch"' . ( '' !== $option['swatch'] ? ' style="background:' . esc_attr( $option['swatch'] ) . '"' : '' ) . '></i>';
				}
				echo '<span>' . esc_html( $word( $axis, $option ) ) . '</span></button>';
			}
			echo '</div></fieldset>';
		}
		echo '<div class="ijv-builder__status"><p class="ijv-builder__price">…</p><p class="ijv-builder__note"></p></div></div>';
		woocommerce_simple_add_to_cart();
	}

	/**
	 * The build's field in the product's form (builder.js fills it once the build has its price).
	 */
	public static function state_field() {
		global $product;
		if ( Ijewel_Configurator::is( $product ) ) {
			echo '<input type="hidden" name="ijewel_state" value="">';
		}
	}

	/**
	 * wc-ajax=ijewel_3d_price {product, state}: the build's price as the cart will set it, for the page to show.
	 * No nonce: a read of a price, as WooCommerce's own variation lookups.
	 */
	public static function ajax_price() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- a read (see above).
		$product = wc_get_product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 );
		$state   = isset( $_POST['state'] ) && is_string( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
		// phpcs:enable
		if ( ! Ijewel_Configurator::is( $product ) || 'publish' !== $product->get_status() && ! current_user_can( 'edit_post', $product->get_id() ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'code'    => 'product',
					'message' => Ijewel_Cart::message( 'product' ),
				),
				400
			);
		}
		$line = Ijewel_Cart::line( $product, $state );
		if ( is_wp_error( $line ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'code'    => $line->get_error_code(),
					'message' => $line->get_error_message(),
				)
			);
		}
		wp_send_json(
			array(
				'ok'   => true,
				'html' => wc_price( wc_get_price_to_display( $product, array( 'price' => (float) $line['price'] ) ) ),
				'sku'  => $line['sku'],
			)
		);
	}
}
