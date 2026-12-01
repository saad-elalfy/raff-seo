<?php
/**
 * Product breadcrumbs.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders a product breadcrumb trail from WooCommerce's breadcrumb data.
 *
 * The trail is markup only; WooCommerce remains the source of the
 * BreadcrumbList JSON-LD, so no second structured-data entity is printed.
 */
class WC_PSEO_Breadcrumbs {

	/**
	 * Guard against a second trail in the same request.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_shortcode( 'wc_pseo_breadcrumbs', array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the matching dynamic block.
	 *
	 * @return void
	 */
	public static function register_block() {
		// Registered even while the module is off, so existing block content
		// stays valid in the editor; render() returns nothing until enabled.
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			WC_PSEO_PATH . 'blocks/breadcrumbs',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Build the breadcrumb trail for the current product.
	 *
	 * @return string Empty outside a single product or when already rendered.
	 */
	public static function render() {
		if ( ! WC_PSEO_Replacer::is_enabled( 'breadcrumbs_enabled' ) || self::$rendered ) {
			return '';
		}

		if ( ! function_exists( 'is_singular' ) || ! is_singular( WC_PSEO_Replacer::POST_TYPE ) ) {
			return '';
		}

		if ( ! class_exists( 'WC_Breadcrumb' ) ) {
			return '';
		}

		$home_label = trim( WC_PSEO_Replacer::get_setting( 'breadcrumbs_home_label' ) );

		if ( '' === $home_label ) {
			$home_label = __( 'Home', 'woocommerce-product-seo' );
		}

		$breadcrumbs = new WC_Breadcrumb();

		if ( '' !== $home_label ) {
			$breadcrumbs->add_crumb( $home_label, home_url( '/' ) );
		}

		$crumbs = $breadcrumbs->generate();

		if ( empty( $crumbs ) || ! is_array( $crumbs ) ) {
			return '';
		}

		self::$rendered = true;

		$separator = WC_PSEO_Replacer::get_setting( 'breadcrumbs_separator', '/' );
		$last      = count( $crumbs ) - 1;
		$html      = '<nav class="wc-pseo-breadcrumbs woocommerce-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'woocommerce-product-seo' ) . '">';

		foreach ( $crumbs as $index => $crumb ) {
			$name = isset( $crumb[0] ) ? (string) $crumb[0] : '';
			$link = isset( $crumb[1] ) ? (string) $crumb[1] : '';

			if ( 0 === $index ) {
				$html .= '<span class="wc-pseo-breadcrumb-item">';
			} else {
				$html .= '<span class="wc-pseo-breadcrumb-separator">' . esc_html( $separator ) . '</span>';
				$html .= '<span class="wc-pseo-breadcrumb-item">';
			}

			if ( $index !== $last && '' !== $link ) {
				$html .= '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>';
			} else {
				$html .= esc_html( $name );
			}

			$html .= '</span>';
		}

		$html .= '</nav>';

		return $html;
	}
}
