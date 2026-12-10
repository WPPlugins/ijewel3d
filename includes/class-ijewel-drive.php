<?php
/**
 * The store and iJewel (IJ-1282, issues/open/store-integrations-plan.md): where the account's Drive is, the pages of its
 * web app, and the price of a configurator's build.
 *
 * - The account: the shop manager signs in to iJewel in the admin pages (assets/signin.js: the Drive's own password
 *   login, kept by that page) and the pages list the account's files from the Drive. The store's server keeps no
 *   iJewel sign-in and no secret.
 * - The price: the jeweller's price server (the configurator's published `priceUrl`, read from the Drive's public file
 *   resolve) prices a build. The store's server asks it as iJewel's own page (`Origin: https://ijewel3d.com`): the
 *   origin rule of the price server is a gate for web pages, not a secret.
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Drive client of the plugin.
 */
class Ijewel_Drive {

	/** The shared Drive's workspace and instance. */
	const SHARED_WORKSPACE = 'drive';
	const SHARED_INSTANCE  = 'drive-weur-1';

	/** Seconds for one request to the Drive or the price server. */
	const TIMEOUT = 15;

	/** The origin the store's server asks the price server with: iJewel's own (it answers ijewel3d.com and its subdomains). */
	const PRICE_ORIGIN = 'https://ijewel3d.com';

	// ---- Where the Drive is --------------------------------------------------------------------------

	/**
	 * The iJewel workspace of the store's account: "drive" (the shared Drive) or an enterprise one.
	 *
	 * @return string
	 */
	public static function workspace() {
		$workspace = strtolower( trim( Ijewel_Settings::get( 'workspace' ) ) );
		return preg_match( '/^[a-z0-9][a-z0-9-]{0,40}$/D', $workspace ) ? $workspace : self::SHARED_WORKSPACE;
	}

	/**
	 * The Drive instance of the store's account: drive-weur-1 (the shared Drive) or the enterprise workspace's own.
	 *
	 * @return string
	 */
	public static function instance() {
		$workspace = self::workspace();
		return self::SHARED_WORKSPACE === $workspace ? self::SHARED_INSTANCE : $workspace;
	}

	/**
	 * The Drive's API, with a trailing slash. The filter `ijewel_3d_drive_api` can point it elsewhere (a test Drive).
	 *
	 * @return string
	 */
	public static function api() {
		$instance = self::instance();
		$api      = apply_filters( 'ijewel_3d_drive_api', 'https://' . $instance . '.app.ijewel3d.com/', array( 'instance' => $instance, 'workspace' => self::workspace() ) );
		return rtrim( (string) $api, '/' ) . '/';
	}

	/**
	 * A page of the Drive's web app: https://ijewel3d.com/<workspace>/<path>.
	 *
	 * @param string $path Path after the workspace, no leading slash.
	 * @return string
	 */
	public static function app_url( $path ) {
		return 'https://ijewel3d.com/' . self::workspace() . '/' . ltrim( $path, '/' );
	}

	/**
	 * The arguments of a request to the Drive or the price server.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function args( $args ) {
		$args['timeout']     = self::TIMEOUT;
		$args['redirection'] = 0;
		return apply_filters( 'ijewel_3d_drive_request_args', $args );
	}

	// ---- The price ---------------------------------------------------------------------------------------

	/**
	 * Minor units to a decimal string: 143000 with 2 → "1430.00".
	 *
	 * @param int $amount      Minor units.
	 * @param int $minor_units Decimals.
	 * @return string
	 */
	private static function decimal( $amount, $minor_units ) {
		$units = max( 0, min( 4, (int) $minor_units ) );
		return number_format( (int) round( $amount ) / ( 10 ** $units ), $units, '.', '' );
	}

	/**
	 * The price of a build from the jeweller's price server. `price` null: the configurator has no price for it (no price
	 * server, or a SKU without prices), and the product sells at its own price.
	 *
	 * @param string $design   The configurator's file id.
	 * @param string $state    The build's state string.
	 * @param string $currency The store's currency.
	 * @return array|WP_Error {price: decimal string|null, sku: string|null}
	 */
	public static function price( $design, $state, $currency ) {
		$form      = Ijewel_Account::published( (string) $design );
		$price_url = is_array( $form ) && isset( $form['v2']['priceUrl'] ) && is_string( $form['v2']['priceUrl'] ) ? $form['v2']['priceUrl'] : '';
		if ( ! $form ) {
			return new WP_Error( 'not_found', Ijewel_Cart::message( 'not_found' ) );
		}
		if ( '' === $price_url || 0 !== strpos( $price_url, 'https://' ) ) {
			return array(
				'price' => null,
				'sku'   => null,
			);
		}
		// The URL is the jeweller's (from the Drive's record): the safe request refuses private and local addresses.
		$response = wp_safe_remote_get(
			add_query_arg( 's', rawurlencode( (string) $state ), $price_url ),
			self::args( array( 'headers' => array( 'Origin' => self::PRICE_ORIGIN, 'Accept' => 'application/json' ) ) )
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'unavailable', Ijewel_Cart::message( 'unavailable' ), array( 'reason' => $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$body   = is_array( $body ) ? $body : array();
		$sku    = isset( $body['sku'] ) && is_string( $body['sku'] ) && '' !== $body['sku'] ? $body['sku'] : null;
		if ( 200 === $status && ! empty( $body['onRequest'] ) ) {
			// Priced on request by the jeweller: not sold online; the store asks the shopper to contact it.
			return new WP_Error( 'on_request', Ijewel_Cart::message( 'on_request' ) );
		}
		if ( ( 200 === $status && ! isset( $body['total'] ) && $sku ) || ( 422 === $status && 'E_NO_PRICE' === ( $body['error'] ?? '' ) ) ) {
			return array(
				'price' => null,
				'sku'   => $sku,
			);
		}
		if ( 400 === $status || 404 === $status || 422 === $status ) {
			return new WP_Error( 'state', Ijewel_Cart::message( 'state' ), array( 'status' => $status ) );
		}
		if ( 200 !== $status || ! is_numeric( $body['total'] ?? null ) || ! is_string( $body['currency'] ?? null ) ) {
			return new WP_Error( 'unavailable', Ijewel_Cart::message( 'unavailable' ), array( 'status' => $status ) );
		}
		if ( strtoupper( $body['currency'] ) !== strtoupper( (string) $currency ) ) {
			return new WP_Error( 'currency', Ijewel_Cart::message( 'currency' ) );
		}
		return array(
			'price' => self::decimal( $body['total'], (int) ( $body['minorUnits'] ?? 0 ) ),
			'sku'   => $sku,
		);
	}
}
