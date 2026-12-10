<?php
/**
 * A built ring in the cart, at checkout and on the order, the WooCommerce way, with the guarantees of the iJewel Shopify
 * app's checkout functions:
 *
 * - In: the build (its state string) comes with the add, from the product page's form (field ijewel_state, the
 *   theme-style look) or the Store API (`/wc/store/v1/cart/add-item` with `ijewel_state`, the iJewel-configurator look).
 *   The server checks it against the configurator's published form and asks the jeweller's price server (the
 *   configurator's published priceUrl) for its price; the browser sends no price. A configurator product without a
 *   build never gets in: not by a plain ?add-to-cart= link, not by an express-pay button.
 * - The line's price is that answer, set at every total (woocommerce_before_calculate_totals).
 * - Priced again on the cart page (after 5 minutes) and at checkout (after a minute), classic and block checkout: a
 *   changed price stops the checkout once with the new price; a build that cannot be sold any more leaves the cart.
 * - The order line keeps Build and SKU (the shopper sees them, also in emails) and the exact ring in iJewel, a link
 *   on the admin order screen only.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The cart.
 */
class Ijewel_Cart {

	/** Cart item key of the line's data. */
	const ITEM = 'ijewel';

	/** Order line meta: the exact ring in iJewel, and the state (both hidden from shoppers and emails). */
	const OPEN  = '_ijewel_open';
	const STATE = '_ijewel_state';

	const REPRICE_SECONDS          = 300;
	const CHECKOUT_REPRICE_SECONDS = 60;
	/** A price server that does not answer: a line keeps its price this long. */
	const KEEP_STALE_SECONDS = DAY_IN_SECONDS;

	/** Lines checked in this request's add, by product id. @var array */
	private static $ready = array();

	/** Whether this request's add came through the Store API. @var bool */
	private static $store_api = false;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( __CLASS__, 'store_api_data' ), 10, 2 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( __CLASS__, 'store_api_validate' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'form_validate' ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'item_key' ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'item' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'prices' ), 1000 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_meta' ) );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_link' ), 10, 2 );
		// Express-pay buttons add a product without its page's form.
		add_filter( 'wcpay_payment_request_is_product_supported', array( __CLASS__, 'express' ), 10, 2 );
		add_filter( 'wc_stripe_hide_payment_request_on_product_page', array( __CLASS__, 'hide_express' ), 10, 2 );
	}

	/**
	 * What the shopper reads for a refusal (the Shopify app's words where they are the same).
	 *
	 * @param string $code The reason.
	 * @return string
	 */
	public static function message( $code ) {
		switch ( $code ) {
			case 'missing':
				return __( 'Please build your ring in the configurator, then add it to the cart.', 'ijewel3d' );
			case 'revision':
				return __( 'The configurator was updated. Please build your ring again.', 'ijewel3d' );
			case 'state':
				return __( 'This ring could not be read. Please build it again.', 'ijewel3d' );
			case 'on_request':
				return __( 'Price on request. Please contact us to order this design.', 'ijewel3d' );
			case 'currency':
				return __( 'This item is priced in another currency than this shop. Please contact us.', 'ijewel3d' );
			case 'no_price':
			case 'unpriced':
				return __( 'This item cannot be priced right now. Please try again in a moment, or contact us.', 'ijewel3d' );
			case 'unavailable':
				return __( 'The price could not be checked right now. Please try again in a moment.', 'ijewel3d' );
			default:
				return __( 'This item cannot be ordered online right now. Please contact us.', 'ijewel3d' );
		}
	}

	// ---- The build ----------------------------------------------------------------------------------------

	/**
	 * A state checked against the configurator's published form: the labels of its choices, in order.
	 *
	 * @param string $state The state string.
	 * @param array  $v2    The published form.
	 * @return array|WP_Error {state, revision, labels: [{axis, label, option, value}]}
	 */
	public static function parse_state( $state, $v2 ) {
		$state = trim( (string) $state );
		if ( ! preg_match( '/^v2\.r(\d{1,6})\.([A-Za-z0-9._-]{1,1000})$/D', $state, $m ) ) {
			return new WP_Error( 'state', self::message( 'state' ) );
		}
		if ( (int) $m[1] !== (int) ( $v2['revision'] ?? 0 ) ) {
			return new WP_Error( 'revision', self::message( 'revision' ) );
		}
		$segments = explode( '.', $m[2] );
		$visible  = array_values(
			array_filter(
				$v2['manifest']['axes'],
				static function ( $axis ) {
					return is_array( $axis ) && ! empty( $axis['key'] ) && ( ! isset( $axis['kind'] ) || 'hidden' !== $axis['kind'] );
				}
			)
		);
		if ( count( $segments ) !== count( $visible ) ) {
			return new WP_Error( 'state', self::message( 'state' ) );
		}
		$labels = array();
		foreach ( $visible as $i => $axis ) {
			$code = ! empty( $axis['code'] ) ? (string) $axis['code'] : (string) $axis['key'];
			if ( 0 !== strpos( $segments[ $i ], $code . '-' ) ) {
				return new WP_Error( 'state', self::message( 'state' ) );
			}
			$key    = substr( $segments[ $i ], strlen( $code ) + 1 );
			$option = null;
			foreach ( isset( $axis['options'] ) && is_array( $axis['options'] ) ? $axis['options'] : array() as $candidate ) {
				if ( is_array( $candidate ) && isset( $candidate['key'] ) && (string) $candidate['key'] === $key ) {
					$option = $candidate;
					break;
				}
			}
			if ( null === $option ) {
				return new WP_Error( 'state', self::message( 'state' ) );
			}
			$labels[] = array(
				'axis'   => (string) $axis['key'],
				'label'  => Ijewel_I18n::label( $axis ),
				'option' => $key,
				'value'  => Ijewel_I18n::label( $option, (string) $axis['key'] ),
			);
		}
		return array(
			'state'    => $state,
			'revision' => (int) $m[1],
			'labels'   => $labels,
		);
	}

	/**
	 * The build in words, as the cart and the order show it: "Metal: Gold · Stone: Oval".
	 *
	 * @param array $labels The choices.
	 * @return string
	 */
	public static function build_text( $labels ) {
		return implode(
			' · ',
			array_map(
				static function ( $l ) {
					return $l['label'] . ': ' . $l['value'];
				},
				$labels
			)
		);
	}

	/**
	 * A configurator's published form, kept ten minutes.
	 *
	 * @param string $id    The configurator's id.
	 * @param bool   $fresh Ask the Drive now.
	 * @return array|null
	 */
	public static function form( $id, $fresh = false ) {
		$key = 'ijewel_3d_form_' . md5( $id );
		if ( ! $fresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$form = Ijewel_Account::published( $id );
		if ( $form ) {
			set_transient( $key, $form['v2'], 10 * MINUTE_IN_SECONDS );
			Ijewel_I18n::register_names( $form['v2'] );
		}
		return $form ? $form['v2'] : null;
	}

	/**
	 * The trusted cart line of a build: its choices from the published form, its price from the jeweller's price server
	 * (or the product's own price when the configurator has no price list).
	 *
	 * @param WC_Product $product A configurator product.
	 * @param string     $state   The build's state string, from the browser.
	 * @return array|WP_Error
	 */
	public static function line( $product, $state ) {
		$design = Ijewel_Configurator::of( $product );
		if ( ! $design ) {
			return new WP_Error( 'product', self::message( 'product' ) );
		}
		if ( '' === trim( (string) $state ) ) {
			return new WP_Error( 'missing', self::message( 'missing' ) );
		}
		$v2 = self::form( $design['id'] );
		if ( ! $v2 ) {
			return new WP_Error( 'not_found', self::message( 'not_found' ) );
		}
		$check = self::parse_state( $state, $v2 );
		if ( is_wp_error( $check ) && 'revision' === $check->get_error_code() ) {
			// The jeweller may have published since the form was kept: read it again, once.
			$v2    = self::form( $design['id'], true );
			$check = $v2 ? self::parse_state( $state, $v2 ) : $check;
		}
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$build = self::build_text( $check['labels'] );
		$price = Ijewel_Drive::price( $design['id'], $check['state'], get_woocommerce_currency() );
		if ( is_wp_error( $price ) ) {
			return $price;
		}
		$amount = isset( $price['price'] ) && is_string( $price['price'] ) ? $price['price'] : null;
		if ( null === $amount ) {
			// No price list: the build sells at the product's own price.
			$amount = (string) $product->get_regular_price();
			if ( '' === $amount ) {
				return new WP_Error( 'no_price', self::message( 'no_price' ) );
			}
		}
		return array(
			'state'     => $check['state'],
			'build'     => $build,
			'sku'       => isset( $price['sku'] ) && is_string( $price['sku'] ) ? $price['sku'] : '',
			'price'     => $amount,
			'link'      => 'https://ijewel3d.com/' . $design['workspace'] . '/files/' . rawurlencode( $design['id'] ) . '/view?state=' . rawurlencode( $check['state'] ),
			'priced_at' => time(),
		);
	}

	// ---- Into the cart --------------------------------------------------------------------------------------

	/**
	 * The Store API's add: the build goes with the request into the cart item.
	 *
	 * @param array           $data    {id, quantity, variation, cart_item_data}.
	 * @param WP_REST_Request $request The request.
	 * @return array
	 */
	public static function store_api_data( $data, $request ) {
		self::$store_api = true;
		$state           = $request->get_param( 'ijewel_state' );
		if ( is_string( $state ) && '' !== $state ) {
			$data['cart_item_data']                 = isset( $data['cart_item_data'] ) && is_array( $data['cart_item_data'] ) ? $data['cart_item_data'] : array();
			$data['cart_item_data']['ijewel_state'] = $state;
		}
		return $data;
	}

	/**
	 * The Store API's check of an add: a configurator product needs a build that prices.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $data    The add (store_api_data() put the build in its cart_item_data).
	 * @throws Exception The refusal, which the Store API answers with a 400 and the message.
	 */
	public static function store_api_validate( $product, $data ) {
		if ( ! Ijewel_Configurator::is( $product ) ) {
			return;
		}
		$state = is_array( $data ) && isset( $data['cart_item_data']['ijewel_state'] ) && is_string( $data['cart_item_data']['ijewel_state'] ) ? $data['cart_item_data']['ijewel_state'] : '';
		$line  = self::line( $product, $state );
		if ( is_wp_error( $line ) ) {
			$route = '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException';
			if ( class_exists( $route ) ) {
				throw new $route( 'ijewel_' . esc_html( $line->get_error_code() ), esc_html( $line->get_error_message() ), 400 );
			}
			throw new Exception( esc_html( $line->get_error_message() ) );
		}
		self::$ready[ $product->get_id() ] = $line;
	}

	/**
	 * The form's add (and the ?add-to-cart= link): a configurator product needs a build that prices.
	 *
	 * @param bool $passed     Whether the add passes so far.
	 * @param int  $product_id Product.
	 * @return bool
	 */
	public static function form_validate( $passed, $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $passed || ! Ijewel_Configurator::is( $product ) || self::$store_api ) {
			return $passed;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- WooCommerce's own add to cart (no nonce there either).
		$state = isset( $_REQUEST['ijewel_state'] ) && is_string( $_REQUEST['ijewel_state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['ijewel_state'] ) ) : '';
		$line  = self::line( $product, $state );
		if ( is_wp_error( $line ) ) {
			wc_add_notice( $line->get_error_message(), 'error' );
			return false;
		}
		self::$ready[ $product->get_id() ] = $line;
		return true;
	}

	/**
	 * The build is part of the cart item's data, so another build of the same product is another line (WooCommerce
	 * makes the line's key from it). Runs before the Store API's check, which reads the build from here.
	 *
	 * @param array $data       Cart item data.
	 * @param int   $product_id Product.
	 * @return array
	 */
	public static function item_key( $data, $product_id ) {
		if ( ! Ijewel_Configurator::is( wc_get_product( $product_id ) ) ) {
			return $data;
		}
		if ( ! isset( $data['ijewel_state'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- WooCommerce's own add to cart (no nonce there either).
			$data['ijewel_state'] = isset( $_REQUEST['ijewel_state'] ) && is_string( $_REQUEST['ijewel_state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['ijewel_state'] ) ) : '';
		}
		return $data;
	}

	/**
	 * The checked and priced line goes into the new cart item (classic add and Store API alike).
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Its key.
	 * @return array
	 */
	public static function item( $item, $key ) {
		$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
		if ( isset( self::$ready[ $product_id ] ) ) {
			$item[ self::ITEM ] = self::$ready[ $product_id ];
			unset( self::$ready[ $product_id ] );
		}
		return $item;
	}

	// ---- In the cart ----------------------------------------------------------------------------------------

	/**
	 * The line's price is the one its build was priced at (line()). Late, so another plugin's price does not win.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function prices( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item[ self::ITEM ]['price'], $item['data'] ) && $item['data'] instanceof WC_Product ) {
				$item['data']->set_price( (float) $item[ self::ITEM ]['price'] );
			}
		}
	}

	/**
	 * Whether this request is the checkout (the page, or the Store API's checkout route).
	 *
	 * @return bool
	 */
	private static function at_checkout() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return false !== strpos( $uri, 'wc/store' ) && false !== strpos( $uri, '/checkout' );
	}

	/**
	 * The cart page and checkout (classic and block): every configurator line is priced again when its price is old
	 * enough. A configurator product without a build (added by another way) leaves the cart.
	 */
	public static function check() {
		$cart = WC()->cart;
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		$checkout = self::at_checkout();
		$max_age  = $checkout ? self::CHECKOUT_REPRICE_SECONDS : self::REPRICE_SECONDS;
		foreach ( $cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! Ijewel_Configurator::is( $product ) ) {
				continue;
			}
			$line = isset( $item[ self::ITEM ] ) && is_array( $item[ self::ITEM ] ) ? $item[ self::ITEM ] : null;
			if ( null === $line ) {
				$cart->remove_cart_item( $key );
				wc_add_notice( self::removed( $product, self::message( 'missing' ) ), 'error' );
				continue;
			}
			if ( time() - (int) $line['priced_at'] < $max_age ) {
				continue;
			}
			$fresh = self::line( $product, $line['state'] );
			if ( is_wp_error( $fresh ) ) {
				if ( 'unavailable' === $fresh->get_error_code() && time() - (int) $line['priced_at'] < self::KEEP_STALE_SECONDS ) {
					continue;
				}
				$cart->remove_cart_item( $key );
				wc_add_notice( self::removed( $product, $fresh->get_error_message() ), 'error' );
				continue;
			}
			$cart->cart_contents[ $key ][ self::ITEM ] = $fresh;
			$product->set_price( (float) $fresh['price'] );
			if ( (float) $fresh['price'] !== (float) $line['price'] ) {
				// At checkout the shopper sees the new price before paying: the checkout stops once.
				wc_add_notice(
					sprintf(
						/* translators: 1: product name, 2: the new price */
						__( 'The price of %1$s is now %2$s. Please check your order.', 'ijewel3d' ),
						$product->get_name(),
						wc_price( (float) $fresh['price'] )
					),
					$checkout ? 'error' : 'notice'
				);
			}
		}
		$cart->set_session();
	}

	/**
	 * The notice of a line that left the cart.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $reason  Why.
	 * @return string
	 */
	private static function removed( $product, $reason ) {
		/* translators: 1: product name, 2: the reason */
		return sprintf( __( '%1$s was removed from your cart: %2$s', 'ijewel3d' ), $product->get_name(), $reason );
	}

	/**
	 * The build and the SKU in the cart and at checkout (classic and blocks).
	 *
	 * @param array $data Item data rows.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $item ) {
		$line = isset( $item[ self::ITEM ] ) && is_array( $item[ self::ITEM ] ) ? $item[ self::ITEM ] : null;
		if ( null === $line ) {
			return $data;
		}
		if ( '' !== $line['build'] ) {
			$data[] = array(
				'key'   => __( 'Build', 'ijewel3d' ),
				'value' => $line['build'],
			);
		}
		if ( '' !== $line['sku'] ) {
			$data[] = array(
				'key'   => __( 'SKU', 'ijewel3d' ),
				'value' => $line['sku'],
			);
		}
		return $data;
	}

	// ---- The order ------------------------------------------------------------------------------------------

	/**
	 * The order line keeps the build, the SKU, the state and the exact ring in iJewel.
	 *
	 * @param WC_Order_Item_Product $order_item Order line.
	 * @param string                $key        Cart item key.
	 * @param array                 $values     Cart item.
	 */
	public static function order_line( $order_item, $key, $values ) {
		$line = isset( $values[ self::ITEM ] ) && is_array( $values[ self::ITEM ] ) ? $values[ self::ITEM ] : null;
		if ( null === $line ) {
			return;
		}
		if ( '' !== $line['build'] ) {
			$order_item->add_meta_data( __( 'Build', 'ijewel3d' ), $line['build'], true );
		}
		if ( '' !== $line['sku'] ) {
			$order_item->add_meta_data( __( 'SKU', 'ijewel3d' ), $line['sku'], true );
		}
		$order_item->add_meta_data( self::OPEN, $line['link'], true );
		$order_item->add_meta_data( self::STATE, $line['state'], true );
	}

	/**
	 * The link and the state are not listed with the line's meta on the admin order screen (WooCommerce lists "_"
	 * keys there; shoppers and emails never see them).
	 *
	 * @param string[] $keys Hidden keys.
	 * @return string[]
	 */
	public static function hidden_meta( $keys ) {
		$keys[] = self::OPEN;
		$keys[] = self::STATE;
		return $keys;
	}

	/**
	 * "Open in iJewel" under the line on the admin order screen: the workshop opens the ring the shopper built.
	 *
	 * @param int                   $item_id Line id.
	 * @param WC_Order_Item_Product $item    Line.
	 */
	public static function admin_link( $item_id, $item ) {
		if ( ! is_admin() || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$url = (string) $item->get_meta( self::OPEN );
		if ( '' !== $url ) {
			echo '<p class="ijewel-open"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in iJewel', 'ijewel3d' ) . '</a></p>';
		}
	}

	// ---- Express-pay buttons --------------------------------------------------------------------------------

	/**
	 * WooPayments' express buttons are not offered on a configurator product.
	 *
	 * @param bool       $supported Supported.
	 * @param WC_Product $product   Product.
	 * @return bool
	 */
	public static function express( $supported, $product = null ) {
		return Ijewel_Configurator::is( $product ) ? false : $supported;
	}

	/**
	 * The Stripe plugin's express buttons are not offered on a configurator product.
	 *
	 * @param bool $hide Hide.
	 * @param int  $post_id Product id.
	 * @return bool
	 */
	public static function hide_express( $hide, $post_id = 0 ) {
		return Ijewel_Configurator::is( wc_get_product( $post_id ? $post_id : get_the_ID() ) ) ? true : $hide;
	}
}
