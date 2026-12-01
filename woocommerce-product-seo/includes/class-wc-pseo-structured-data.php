<?php
/**
 * Product structured data.
 *
 * WooCommerce already emits the authoritative Product entity for a single
 * product. This module extends that entity instead of printing a second one.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Extends WooCommerce's Product JSON-LD with catalog-only additions.
 */
class WC_PSEO_Structured_Data {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		if ( ! class_exists( 'WC_Structured_Data' ) ) {
			return;
		}

		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'extend_product' ), 20, 2 );
	}

	/**
	 * Extend WooCommerce's Product entity.
	 *
	 * @param array      $markup  Product markup prepared by WooCommerce.
	 * @param WC_Product $product Product object.
	 * @return array
	 */
	public static function extend_product( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof WC_Product ) {
			return $markup;
		}

		// WooCommerce falls back to the post ID; only a real SKU belongs in
		// schema, so drop the fallback when no SKU is stored.
		if ( array_key_exists( 'sku', $markup ) && '' === trim( (string) $product->get_sku() ) ) {
			unset( $markup['sku'] );
		}

		// Password-protected product content must not be exposed as a
		// structured-data description.
		if ( '' !== (string) get_post_field( 'post_password', $product->get_id() ) ) {
			unset( $markup['description'] );
		}

		if ( empty( $markup['brand'] ) ) {
			$brand = self::get_brand( $product );

			if ( '' !== $brand ) {
				$markup['brand'] = array(
					'@type' => 'Brand',
					'name'  => $brand,
				);
			}
		}

		return $markup;
	}

	/**
	 * Read an existing brand value from catalog data. No brand field is
	 * created or guessed; an empty result means the brand is omitted.
	 *
	 * Sources, in order: the WooCommerce Brands taxonomy, a `pa_brand`
	 * attribute, a "brand" custom attribute, then an existing `_brand` meta.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private static function get_brand( $product ) {
		$product_id = $product->get_id();

		foreach ( array( 'product_brand', 'pa_brand' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$terms = get_the_terms( $product_id, $taxonomy );

			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				$name = WC_PSEO_Replacer::normalize_text( $term->name );

				if ( '' !== $name ) {
					return $name;
				}
			}
		}

		foreach ( $product->get_attributes() as $attribute ) {
			$name = strtolower( (string) $attribute->get_name() );

			if ( ! in_array( $name, array( 'brand', 'pa_brand' ), true ) ) {
				continue;
			}

			if ( $attribute->is_taxonomy() && taxonomy_exists( $name ) ) {
				$terms = wc_get_product_terms( $product_id, $name, array( 'fields' => 'names' ) );

				if ( is_wp_error( $terms ) ) {
					continue;
				}

				foreach ( $terms as $term_name ) {
					$value = WC_PSEO_Replacer::normalize_text( $term_name );

					if ( '' !== $value ) {
						return $value;
					}
				}

				continue;
			}

			foreach ( (array) $attribute->get_options() as $option ) {
				$value = WC_PSEO_Replacer::normalize_text( is_scalar( $option ) ? (string) $option : '' );

				if ( '' !== $value ) {
					return $value;
				}
			}
		}

		$meta = get_post_meta( $product_id, '_brand', true );

		return is_scalar( $meta ) ? WC_PSEO_Replacer::normalize_text( (string) $meta ) : '';
	}
}
