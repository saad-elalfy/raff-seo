<?php
/**
 * Uninstall cleanup: remove the plugin options, metadata keys and capabilities.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wc_pseo_settings' );
delete_option( 'wc_pseo_version' );
delete_option( 'wc_pseo_flush_rewrites' );
delete_option( 'wc_pseo_maintenance' );
delete_option( 'wc_pseo_404_log' );
delete_option( 'wc_pseo_integrations' );
delete_option( 'wc_pseo_caps_version' );
delete_post_meta_by_key( '_wc_pseo_title' );
delete_post_meta_by_key( '_wc_pseo_description' );
delete_post_meta_by_key( '_wc_pseo_canonical' );
delete_post_meta_by_key( '_wc_pseo_noindex' );
delete_post_meta_by_key( '_wc_pseo_nofollow' );
delete_post_meta_by_key( '_wc_pseo_focus_keyword' );

$wc_pseo_roles = wp_roles();

foreach ( $wc_pseo_roles->role_objects as $wc_pseo_role ) {
	foreach ( array( 'wc_pseo_manage_settings', 'wc_pseo_edit_product_seo', 'wc_pseo_manage_maintenance', 'wc_pseo_manage_integrations' ) as $wc_pseo_cap ) {
		$wc_pseo_role->remove_cap( $wc_pseo_cap );
	}
}
