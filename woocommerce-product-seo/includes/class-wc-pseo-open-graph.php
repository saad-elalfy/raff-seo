<?php
/**
 * Open Graph tags for single product pages.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the five product Open Graph tags, and only those tags whose values
 * are available.
 */
class WC_PSEO_Open_Graph {

	/**
	 * Guard against a second call in the same request.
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
		add_action( 'wp_head', array( __CLASS__, 'render' ), 5 );
	}

	/**
	 * Print Open Graph tags for the current single product.
	 *
	 * @return void
	 */
	public static function render() {
		if ( self::$rendered ) {
			return;
		}

		$post = WC_PSEO_Frontend::get_product_post();

		if ( ! $post || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $post->ID );

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		self::$rendered = true;

		$url = get_permalink( $post );

		// The resolved SEO title; when no custom value or template produces
		// one, WordPress's own document title is the resolved value.
		$title = WC_PSEO_Frontend::get_resolved_title( $post );

		if ( '' === $title ) {
			$title = wp_strip_all_tags( (string) wp_get_document_title() );
		}

		$title       = WC_PSEO_Replacer::normalize_text( $title );
		$description = WC_PSEO_Frontend::get_resolved_description( $post );

		$image_id = (int) $product->get_image_id();
		$image    = $image_id ? (string) wp_get_attachment_url( $image_id ) : '';

		self::tag( 'og:title', $title );
		self::tag( 'og:description', $description );
		self::tag( 'og:image', $image, true );
		self::tag( 'og:url', (string) $url, true );
		self::tag( 'og:type', 'product' );
	}

	/**
	 * Print one tag when its value is non-empty.
	 *
	 * @param string $property Open Graph property name.
	 * @param string $value    Property value.
	 * @param bool   $is_url   Whether the value is a URL.
	 * @return void
	 */
	private static function tag( $property, $value, $is_url = false ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return;
		}

		$value = $is_url ? esc_url( $value ) : esc_attr( $value );

		echo '<meta property="' . esc_attr( $property ) . '" content="' . $value . "\" />\n";
	}
}
