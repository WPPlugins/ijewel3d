<?php
/**
 * The plugin is deleted: the plugin's settings go (iJewel keeps nothing about the store, so there is nothing to tell
 * it). The designs, matches and configurator links on products stay: they are the merchant's product data, and a
 * reinstall picks them up again.
 *
 * @package Ijewel3D
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'IJEWEL_3D_DIR', plugin_dir_path( __FILE__ ) );
require_once IJEWEL_3D_DIR . 'includes/class-ijewel-settings.php';
require_once IJEWEL_3D_DIR . 'includes/class-ijewel-account.php';

$ijewel_3d_sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
foreach ( $ijewel_3d_sites as $ijewel_3d_site ) {
	if ( $ijewel_3d_site ) {
		switch_to_blog( $ijewel_3d_site );
	}
	foreach ( array_keys( Ijewel_Settings::DEFAULTS ) as $ijewel_3d_key ) {
		delete_option( Ijewel_Settings::name( $ijewel_3d_key ) );
	}
	delete_option( Ijewel_Account::FILES );
	delete_option( 'ijewel_3d_strings' );
	delete_option( 'ijewel_3d_strings_wpml' );
	delete_metadata( 'user', 0, 'ijewel_3d_connect_notice_dismissed', '', true );
	if ( $ijewel_3d_site ) {
		restore_current_blog();
	}
}
