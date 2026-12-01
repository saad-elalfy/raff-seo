<?php
/**
 * Robots directives for single product pages.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merges product directives into WordPress's single robots meta tag.
 */
class WC_PSEO_Robots {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ) );
	}

	/**
	 * Add noindex and nofollow for the current product.
	 *
	 * @param array $robots Robots directives collected by WordPress.
	 * @return array
	 */
	public static function filter_robots( $robots ) {
		if ( ! is_array( $robots ) || ! WC_PSEO_Replacer::is_enabled( 'robots_enabled' ) ) {
			return $robots;
		}

		$post = WC_PSEO_Frontend::get_product_post();

		if ( ! $post ) {
			return $robots;
		}

		$noindex  = '1' === (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_NOINDEX, true );
		$nofollow = '1' === (string) get_post_meta( $post->ID, WC_PSEO_Replacer::META_NOFOLLOW, true );

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;

		if ( WC_PSEO_Replacer::is_protected( $post ) && WC_PSEO_Replacer::is_enabled( 'robots_default_protected' ) ) {
			$noindex = true;
		}

		if ( $product instanceof WC_Product ) {
			if ( 'hidden' === $product->get_catalog_visibility() && WC_PSEO_Replacer::is_enabled( 'robots_default_hidden' ) ) {
				$noindex = true;
			}

			if ( ! $product->is_in_stock() && WC_PSEO_Replacer::is_enabled( 'robots_default_outofstock' ) ) {
				$noindex = true;
			}
		}

		// Array keys make the directive idempotent even when WordPress or
		// another plugin already added it, so it is printed only once.
		if ( $noindex ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
		}

		if ( $nofollow ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] );
		}

		return $robots;
	}
}
