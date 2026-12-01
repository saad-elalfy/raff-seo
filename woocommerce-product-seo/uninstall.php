<?php
/**
 * Uninstall cleanup: remove the plugin options and its metadata keys.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wc_pseo_settings' );
delete_option( 'wc_pseo_maintenance' );
delete_option( 'wc_pseo_404_log' );
delete_option( 'wc_pseo_version' );
delete_option( 'wc_pseo_flush_rewrites' );
delete_post_meta_by_key( '_wc_pseo_title' );
delete_post_meta_by_key( '_wc_pseo_description' );
delete_post_meta_by_key( '_wc_pseo_canonical' );
delete_post_meta_by_key( '_wc_pseo_noindex' );
delete_post_meta_by_key( '_wc_pseo_nofollow' );
