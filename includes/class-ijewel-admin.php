<?php
/**
 * Products › iJewel 3D: the store's iJewel account and its configurators (WooCommerce's guidelines put an extension's
 * page under the area it extends; this one makes and follows products).
 *
 * - The account: the shop manager signs in here with their iJewel email and password (assets/signin.js: the Drive's
 *   own sign-in, kept by this browser page; the store's server keeps none). The admin pages list the account's files
 *   from the Drive with it; the sign-in adds this site's address to the account's domains (a dev domain: no slot), so
 *   the jeweller's price server answers the store. One dismissible notice on the Products screens points here.
 * - The configurators of the account (its Configurators folder): Add to store makes one draft product of the type
 *   "iJewel configurator", priced at the default build; Changed in iJewel → Update brings it in step with a later
 *   publish (its choices, price and revision; the title, text and photos are the merchant's).
 *
 * @package Ijewel3D
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's page.
 */
class Ijewel_Admin {

	const PAGE = 'ijewel3d';

	/** User meta: the sign-in notice was dismissed. */
	const DISMISSED = 'ijewel_3d_connect_notice_dismissed';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'connect_notice' ) );
		add_action( 'admin_post_ijewel_3d_add', array( __CLASS__, 'post_add' ) );
		add_action( 'admin_post_ijewel_3d_update', array( __CLASS__, 'post_update' ) );
		add_action( 'wp_ajax_ijewel_3d_configurators', array( __CLASS__, 'ajax_configurators' ) );
		add_action( 'wp_ajax_ijewel_3d_dismiss', array( __CLASS__, 'ajax_dismiss' ) );
	}

	/**
	 * The page's address.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => 'product', 'page' => self::PAGE ), $args ), admin_url( 'edit.php' ) );
	}

	/**
	 * Adds the page under Products.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=product', __( 'iJewel 3D', 'ijewel3d' ), __( 'iJewel 3D', 'ijewel3d' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * The admin script and styles, on this page and the product screens.
	 *
	 * @param string $hook The screen.
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = $screen && in_array( $screen->id, array( 'product_page_' . self::PAGE, 'product', 'edit-product', 'plugins' ), true );
		if ( ! $ours ) {
			return;
		}
		$url = plugins_url( 'assets/', IJEWEL_3D_FILE );
		wp_enqueue_style( 'ijewel3d-admin', $url . 'admin.css', array(), IJEWEL_3D_VERSION );
		wp_register_script( 'ijewel3d-match', $url . 'match.js', array(), IJEWEL_3D_VERSION, true );
		wp_register_script( 'ijewel3d-signin', $url . 'signin.js', array(), IJEWEL_3D_VERSION, true );
		wp_enqueue_script( 'ijewel3d-admin', $url . 'admin.js', array( 'ijewel3d-match', 'ijewel3d-signin' ), IJEWEL_3D_VERSION, true );
		wp_localize_script(
			'ijewel3d-admin',
			'ijewel3dAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'ijewel_3d_admin' ),
				'api'       => Ijewel_Drive::api(),
				'instance'  => Ijewel_Drive::instance(),
				'workspace' => Ijewel_Drive::workspace(),
				'site'      => home_url(),
				'embed'   => 'https://ijewel3d.com/',
				// Where the Drive serves files, when the store already read it: no call to iJewel when the page opens.
				'files'   => 'product' === $screen->id ? (string) get_option( Ijewel_Account::FILES, '' ) : '',
				'page'    => self::page_url(),
				'labels'  => array(
					'signIn'      => __( 'Sign in', 'ijewel3d' ),
					'signOut'     => __( 'Sign out', 'ijewel3d' ),
					'signedIn'    => __( 'Signed in', 'ijewel3d' ),
					'email'       => __( 'Email', 'ijewel3d' ),
					'password'    => __( 'Password', 'ijewel3d' ),
					'signInText'  => __( 'Sign in to the iJewel account that holds your 3D designs and configurators.', 'ijewel3d' ),
					'forgot'      => __( 'Forgot password?', 'ijewel3d' ),
					'make'        => __( 'No account yet? Make one', 'ijewel3d' ),
					'google'      => __( 'Signed up with Google? Set a password with "Forgot password?" first.', 'ijewel3d' ),
					'needSignIn'  => __( 'Sign in to your iJewel account in Products › iJewel 3D to list its designs.', 'ijewel3d' ),
					'openIjewel'  => __( 'Open iJewel', 'ijewel3d' ),
					'forgotUrl'   => Ijewel_Drive::app_url( 'forgot-password' ),
					'signupUrl'   => Ijewel_Drive::app_url( 'signup' ),
					'filesUrl'    => Ijewel_Drive::app_url( 'files' ),
					'reading'     => __( 'Reading the design…', 'ijewel3d' ),
					'notPublic'   => __( 'Shoppers cannot open this design: share it as "Anyone with the link" in iJewel, then choose it again.', 'ijewel3d' ),
					'notShared'   => __( 'Shoppers cannot open this design: share it as "Anyone with the link" in iJewel.', 'ijewel3d' ),
					'noOptions'   => __( 'This product has no attributes for its variations: the 3D shows the design as it is. To follow a metal or a stone, add the attributes and variations, Update, then match them here.', 'ijewel3d' ),
					'noVariations' => __( 'This design has no material variations, so the 3D cannot follow the options. Add them in iJewel, or choose another design.', 'ijewel3d' ),
					'unsafe'      => __( 'The 3D cannot follow a value with & or =. Rename it.', 'ijewel3d' ),
					'notShown'    => __( 'Not shown in 3D', 'ijewel3d' ),
					'option'      => __( 'Attribute', 'ijewel3d' ),
					'value'       => __( 'Value', 'ijewel3d' ),
					'material'    => __( 'Material in the 3D', 'ijewel3d' ),
					'pick'        => __( 'Choose a design from your iJewel account.', 'ijewel3d' ),
					'saved'       => __( 'On your store: shoppers see the 3D on this product.', 'ijewel3d' ),
					'unsaved'     => __( 'Not on your store until you Update the product.', 'ijewel3d' ),
					'drive'       => __( 'Your iJewel Drive', 'ijewel3d' ),
					'folder'      => __( 'Folder', 'ijewel3d' ),
					'open'        => __( 'Open', 'ijewel3d' ),
					'private'     => __( 'Not shared yet', 'ijewel3d' ),
					'empty'       => __( 'No 3D file in this folder.', 'ijewel3d' ),
				),
			)
		);
	}

	// ---- The sign-in notice ----------------------------------------------------------------------------

	/**
	 * One dismissible notice that points to the sign-in, until dismissed: on Plugins (where the merchant is after
	 * activating it) and the Products screens.
	 */
	public static function connect_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-product', 'product' ), true ) || ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), self::DISMISSED, true ) ) {
			return;
		}
		echo '<div class="notice notice-info is-dismissible" data-ijewel-dismiss><p>' . sprintf(
			/* translators: %s: link to Products › iJewel 3D */
			esc_html__( 'iJewel 3D: sign in to your iJewel account to show its designs in 3D on your products and sell its configurators. %s', 'ijewel3d' ),
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Sign in to iJewel', 'ijewel3d' ) . '</a>'
		) . '</p></div>';
	}

	/**
	 * The notice was dismissed.
	 */
	public static function ajax_dismiss() {
		if ( check_ajax_referer( 'ijewel_3d_admin', false, false ) ) {
			update_user_meta( get_current_user_id(), self::DISMISSED, 1 );
		}
		wp_send_json_success();
	}

	// ---- Actions -----------------------------------------------------------------------------------------

	/**
	 * Stops a request without the right or a valid nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot change the iJewel settings of this store.', 'ijewel3d' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the page with a notice.
	 *
	 * @param string $tone    success, error or info.
	 * @param string $message The text.
	 */
	private static function back( $tone, $message ) {
		set_transient( 'ijewel_3d_notice_' . get_current_user_id(), array( $tone, $message ), 60 );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * A configurator by id, from its published form (the Drive's public file resolve: a configurator that is not
	 * published or not shared has none).
	 *
	 * @param string $id Folder id.
	 * @return array|WP_Error
	 */
	private static function configurator( $id ) {
		$form = '' !== $id ? Ijewel_Account::published( $id ) : null;
		if ( ! $form ) {
			return new WP_Error( 'not_ready', __( 'This configurator is not published, or not shared as "Anyone with the link", in iJewel.', 'ijewel3d' ) );
		}
		$thumb = $form['thumb'];
		if ( '' !== $thumb && ! preg_match( '#^https://#', $thumb ) ) {
			$thumb = 0 === strpos( $thumb, 'thumb_' ) ? '' : Ijewel_Account::files_base() . $thumb;
		}
		return Ijewel_Account::with_form(
			array(
				'id'     => $id,
				'name'   => $form['name'],
				'public' => true,
				'thumb'  => $thumb,
				'link'   => Ijewel_Account::link( $id ),
			)
		);
	}

	/**
	 * Add to store: one draft product of the type "iJewel configurator".
	 */
	public static function post_add() {
		self::guard( 'ijewel_3d_add' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce (check_admin_referer) and the capability.
		$id   = isset( $_POST['configurator'] ) ? sanitize_text_field( wp_unslash( $_POST['configurator'] ) ) : '';
		$item = self::configurator( $id );
		$form = is_wp_error( $item ) ? null : Ijewel_Account::published( $id );
		if ( is_wp_error( $item ) ) {
			self::back( 'error', $item->get_error_message() );
		}
		if ( ! $form ) {
			self::back( 'error', __( 'This configurator is not published, or not shared as "Anyone with the link", in iJewel.', 'ijewel3d' ) );
		}
		$product = new WC_Product_Ijewel_Configurator();
		$product->set_name( $item['title'] );
		$product->set_status( 'draft' );
		$product->set_description( '<p>' . esc_html__( 'Build your own ring in 3D: choose the setting, the metal and the stone, and see it from every angle. The price follows your choices.', 'ijewel3d' ) . '</p>' );
		if ( null !== $item['price'] ) {
			$product->set_regular_price( $item['price'] );
		}
		Ijewel_Configurator::write( $product, $item['link'], $form['v2'] );
		$product_id = $product->save();
		if ( '' !== $item['thumb'] ) {
			$image = self::picture( $item['thumb'], $product_id, $item['title'] );
			if ( $image ) {
				$product->set_image_id( $image );
				$product->save();
			}
		}
		self::back(
			'success',
			null === $item['price']
				? sprintf(
					/* translators: %s: product name */
					__( '"%s" is in your products as a draft. Its configurator has no price list in iJewel: set the product\'s price, then publish it.', 'ijewel3d' ),
					$item['title']
				)
				: sprintf(
					/* translators: %s: product name */
					__( '"%s" is in your products as a draft. Publish it to sell it.', 'ijewel3d' ),
					$item['title']
				)
		);
	}

	/**
	 * A picture from iJewel in the media library, for a product; its attachment id or 0.
	 *
	 * @param string $url        The picture.
	 * @param int    $product_id Product.
	 * @param string $title      Alt text.
	 * @return int
	 */
	private static function picture( $url, $product_id, $title ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file = wp_safe_remote_get( $url, Ijewel_Drive::args( array() ) );
		$type = is_wp_error( $file ) ? '' : strtok( (string) wp_remote_retrieve_header( $file, 'content-type' ), ';' );
		$ext  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		if ( is_wp_error( $file ) || 200 !== (int) wp_remote_retrieve_response_code( $file ) || ! isset( $ext[ $type ] ) ) {
			return 0;
		}
		$tmp = wp_tempnam( 'ijewel-cover' );
		file_put_contents( $tmp, wp_remote_retrieve_body( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temporary file for media_handle_sideload.
		$id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $title ) . '.' . $ext[ $type ],
				'tmp_name' => $tmp,
			),
			$product_id,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		return (int) $id;
	}

	/**
	 * Update: a configurator product in step with the configurator's latest publish.
	 */
	public static function post_update() {
		self::guard( 'ijewel_3d_update' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce (check_admin_referer) and the capability.
		$product = wc_get_product( isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0 );
		$design  = $product ? Ijewel_Account::design_of( $product->get_meta( Ijewel_Configurator::LINK ) ) : null;
		if ( ! $design ) {
			self::back( 'error', __( 'This product has no configurator.', 'ijewel3d' ) );
		}
		$item = self::configurator( $design['id'] );
		$form = is_wp_error( $item ) ? null : Ijewel_Account::published( $design['id'] );
		if ( is_wp_error( $item ) || ! $form ) {
			self::back( 'error', is_wp_error( $item ) ? $item->get_error_message() : __( 'This configurator is not published in iJewel.', 'ijewel3d' ) );
		}
		if ( null !== $item['price'] ) {
			$product->set_regular_price( $item['price'] );
		}
		Ijewel_Configurator::write( $product, $item['link'], $form['v2'] );
		$product->save();
		self::back(
			'success',
			sprintf(
				/* translators: %s: product name */
				__( '"%s" is up to date with iJewel.', 'ijewel3d' ),
				$product->get_name()
			)
		);
	}

	// ---- The page ----------------------------------------------------------------------------------------

	/**
	 * Prints the page.
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads: the bulk action's review, ask iJewel again.
		if ( isset( $_GET['match'] ) && current_user_can( 'edit_products' ) ) {
			Ijewel_Match::render( sanitize_text_field( wp_unslash( $_GET['match'] ) ) );
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:enable
		$notice = get_transient( 'ijewel_3d_notice_' . get_current_user_id() );
		delete_transient( 'ijewel_3d_notice_' . get_current_user_id() );
		echo '<div class="wrap ijewel-admin"><h1>' . esc_html__( 'iJewel 3D', 'ijewel3d' ) . '</h1>';
		if ( is_array( $notice ) ) {
			echo '<div class="notice notice-' . esc_attr( $notice[0] ) . ' is-dismissible"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
		// The account: the sign-in form or the account, drawn by admin.js from this browser's own iJewel sign-in.
		echo '<div class="card ijewel-card"><h2>' . esc_html__( 'Your iJewel account', 'ijewel3d' ) . '</h2><div data-ijewel-account-card><p class="description">…</p></div></div>';
		echo '<div class="card ijewel-card ijewel-wide"><h2>' . esc_html__( 'Products with 3D', 'ijewel3d' ) . '</h2>';
		$count = Ijewel_Products_List::count_with_3d();
		if ( $count ) {
			self::render_products( Ijewel_Products_List::with_3d( 20 ) );
			if ( $count > 20 ) {
				echo '<p><a href="' . esc_url( Ijewel_Products_List::url_with_3d() ) . '">' . sprintf(
					/* translators: %s: number of products */
					esc_html__( 'All %s products with 3D', 'ijewel3d' ),
					esc_html( number_format_i18n( $count ) )
				) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'No product has 3D yet.', 'ijewel3d' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Add 3D on a product: its iJewel 3D tab, under Product data. Many at once: in All Products, select them, then Bulk actions › Match 3D designs.', 'ijewel3d' ) . '</p></div>';
		// The configurators: admin.js lists the Configurators folder from the Drive and asks ajax_configurators for the table.
		echo '<div class="card ijewel-card ijewel-wide" data-ijewel-configurators><h2>' . esc_html__( 'Configurators', 'ijewel3d' ) . '</h2><div data-ijewel-configurators-body><p class="description">…</p></div></div>';
		echo '<p><a href="' . esc_url( Ijewel_Settings::url() ) . '">' . esc_html__( 'Settings of the 3D view and the configurators', 'ijewel3d' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * The products with 3D: picture, name, what 3D it has, status, Edit and View on store.
	 *
	 * @param WC_Product[] $products Products.
	 */
	private static function render_products( $products ) {
		echo '<table class="widefat striped ijewel-products"><tbody>';
		foreach ( $products as $product ) {
			$kind  = Ijewel_Configurator::is( $product ) ? __( 'Configurator', 'ijewel3d' )
				: ( '' !== Ijewel_Design::matches( $product ) ? __( '3D, follows options', 'ijewel3d' ) : __( '3D', 'ijewel3d' ) );
			$image = $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), array( 56, 56 ) ) : '';
			$view  = 'publish' === $product->get_status() ? $product->get_permalink() : get_preview_post_link( $product->get_id() );
			echo '<tr><td class="ijewel-pic">' . $image . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image.
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '"><strong>' . esc_html( $product->get_name() ) . '</strong></a></td>';
			echo '<td><span class="ijewel-badge ijewel-badge--ok">' . esc_html( $kind ) . '</span></td>';
			echo '<td><span class="ijewel-badge">' . esc_html( 'publish' === $product->get_status() ? __( 'Published', 'ijewel3d' ) : __( 'Draft', 'ijewel3d' ) ) . '</span></td>';
			echo '<td class="ijewel-actions"><a class="button button-small" href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '">' . esc_html__( 'Edit', 'ijewel3d' ) . '</a> ';
			echo '<a class="button button-small" href="' . esc_url( $view ? $view : $product->get_permalink() ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on store', 'ijewel3d' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The configurators table, for admin.js: the rows of the account's Configurators folder, as it listed them from the
	 * Drive with the shop manager's sign-in, in; the table out.
	 */
	public static function ajax_configurators() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_ajax_referer( 'ijewel_3d_admin', false, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'ijewel3d' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON: Ijewel_Account::posted_rows() sanitizes each field it keeps.
		$rows = isset( $_POST['rows'] ) ? Ijewel_Account::posted_rows( wp_unslash( $_POST['rows'] ) ) : array();
		$base = isset( $_POST['base'] ) ? sanitize_text_field( wp_unslash( $_POST['base'] ) ) : '/';
		ob_start();
		self::render_configurators( Ijewel_Account::configurators( $rows, $base ) );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * The configurators table.
	 *
	 * @param array $list The account's configurators (Ijewel_Account::configurators).
	 */
	private static function render_configurators( $list ) {
		$in_store = Ijewel_Configurator::products();
		if ( empty( $list ) ) {
			echo '<p>' . esc_html__( 'No configurator in your iJewel account yet. Make one in iJewel (Configurators), publish it and share it as "Anyone with the link", then come back.', 'ijewel3d' ) . '</p>';
		} else {
			echo '<table class="widefat striped ijewel-configurators"><tbody>';
			foreach ( $list as $item ) {
				$state = ! empty( $item['band'] ) && ! $item['ready'] ? __( 'Wedding band builders cannot be sold in the store yet: coming in a later version', 'ijewel3d' )
					: ( ! $item['public'] ? __( 'Share it as "Anyone with the link" in iJewel first', 'ijewel3d' )
					: ( ! $item['ready'] ? __( 'Publish it in iJewel first', 'ijewel3d' )
					: ( $item['priced'] ? __( 'Priced from your iJewel price list', 'ijewel3d' ) : __( 'No price list: sold at the product price', 'ijewel3d' ) ) ) );
				echo '<tr data-ijewel-configurator="' . esc_attr( $item['id'] ) . '"><td class="ijewel-pic">' . ( '' !== $item['thumb'] ? '<img src="' . esc_url( $item['thumb'] ) . '" alt="">' : '' ) . '</td>';
				echo '<td><strong>' . esc_html( $item['title'] ) . '</strong><br><span class="description">' . esc_html( $state ) . '</span></td><td class="ijewel-actions">';
				$products = isset( $in_store[ $item['id'] ] ) ? $in_store[ $item['id'] ] : array();
				if ( $item['ready'] && $products ) {
					foreach ( $products as $product ) {
						echo '<a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '">' . esc_html( $product->get_name() ) . '</a>';
						if ( 'publish' !== $product->get_status() ) {
							echo ' <span class="ijewel-badge">' . esc_html__( 'Draft: publish it to sell it', 'ijewel3d' ) . '</span>';
						}
						$view = get_preview_post_link( $product->get_id() );
						echo ' <a class="button button-small" href="' . esc_url( $view ? $view : $product->get_permalink() ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on store', 'ijewel3d' ) . '</a>';
						$changed = (string) $item['revision'] !== (string) $product->get_meta( Ijewel_Configurator::REVISION )
							|| ( null !== $item['price'] && (float) $item['price'] !== (float) $product->get_regular_price() );
						if ( $changed ) {
							echo ' <span class="ijewel-badge ijewel-badge--attention">' . esc_html__( 'Changed in iJewel', 'ijewel3d' ) . '</span> ';
							echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ijewel-inline">';
							wp_nonce_field( 'ijewel_3d_update' );
							echo '<input type="hidden" name="action" value="ijewel_3d_update"><input type="hidden" name="product" value="' . esc_attr( $product->get_id() ) . '"><button class="button button-primary button-small">' . esc_html__( 'Update', 'ijewel3d' ) . '</button></form>';
						}
						echo '<br>';
					}
				} elseif ( $item['ready'] ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ijewel-inline">';
					wp_nonce_field( 'ijewel_3d_add' );
					echo '<input type="hidden" name="action" value="ijewel_3d_add"><input type="hidden" name="configurator" value="' . esc_attr( $item['id'] ) . '"><button class="button button-primary">' . esc_html__( 'Add to store', 'ijewel3d' ) . '</button></form>';
				}
				echo ' <a class="button button-link" href="' . esc_url( Ijewel_Drive::app_url( 'configurators/' . rawurlencode( $item['id'] ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in iJewel', 'ijewel3d' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		// Configurator products whose configurator is not ready in the account: no build can be priced.
		$ready   = wp_list_pluck(
			array_filter(
				$list,
				static function ( $c ) {
					return $c['ready'];
				}
			),
			'id'
		);
		$orphans = array();
		foreach ( $in_store as $id => $products ) {
			if ( ! in_array( (string) $id, $ready, true ) ) {
				foreach ( $products as $product ) {
					$orphans[] = '<a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '">' . esc_html( $product->get_name() ) . '</a>';
				}
			}
		}
		if ( $orphans ) {
			echo '<div class="notice notice-warning inline"><p>' . sprintf(
				/* translators: %s: product links */
				esc_html__( 'Shoppers cannot order %s: the configurator is not published and shared in your iJewel account. Publish and share it in iJewel, or delete the product.', 'ijewel3d' ),
				implode( ', ', $orphans ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			) . '</p></div>';
		}
		echo '</div>';
	}
}
