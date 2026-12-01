<?php
/**
 * Optional AI content tools with a deterministic fallback.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generates product copy previews through an OpenAI-compatible endpoint.
 *
 * Nothing is saved automatically: the editor reviews the preview, may edit
 * it, and accepts or rejects it. When AI is disabled or no key is stored the
 * same endpoints return a deterministic, local suggestion instead.
 */
class WC_PSEO_AI {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the generation endpoints.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			WC_PSEO_Analysis::REST_NAMESPACE,
			'/ai/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_generate' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return ctype_digit( (string) $value );
						},
					),
					'field'   => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'title', 'description', 'short_description' ),
					),
				),
			)
		);

		register_rest_route(
			WC_PSEO_Analysis::REST_NAMESPACE,
			'/ai/links',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_links' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'post_id' => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return ctype_digit( (string) $value );
						},
					),
				),
			)
		);
	}

	/**
	 * Editors only, with the per-product check.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function permission( $request ) {
		$post_id = (int) $request['post_id'];

		if ( WC_PSEO_Replacer::POST_TYPE !== get_post_type( $post_id ) ) {
			return new WP_Error( 'wc_pseo_not_product', WC_PSEO_Analysis::t( 'not_product' ), array( 'status' => 404 ) );
		}

		return WC_PSEO_Capabilities::can_edit_product( $post_id )
			? true
			: new WP_Error( 'wc_pseo_forbidden', WC_PSEO_Analysis::t( 'forbidden' ), array( 'status' => 403 ) );
	}

	/**
	 * Generate one field preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_generate( $request ) {
		$post_id = (int) $request['post_id'];
		$field   = (string) $request['field'];
		$post    = get_post( $post_id );

		$fallback = self::fallback( $post, $field );
		$text     = self::request_text( $post, $field );

		if ( null === $text ) {
			return new WP_REST_Response(
				array(
					'mode'    => 'fallback',
					'field'   => $field,
					'preview' => $fallback,
					'notice'  => __( 'AI is disabled or no API key is stored. This is a local suggestion; nothing was sent to a provider.', 'woocommerce-product-seo' ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'mode'    => 'ai',
				'field'   => $field,
				'preview' => $text,
				'notice'  => __( 'Preview only. Review and edit the text before using it; nothing is saved until you save the product.', 'woocommerce-product-seo' ),
			),
			200
		);
	}

	/**
	 * Deterministic link suggestions, optionally re-ranked by the provider.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_links( $request ) {
		$post_id     = (int) $request['post_id'];
		$suggestions = WC_PSEO_Links::get_suggestions( $post_id, 12 );

		if ( empty( $suggestions ) || ! self::enabled() ) {
			return new WP_REST_Response(
				array(
					'mode'        => 'fallback',
					'suggestions' => $suggestions,
					'notice'      => __( 'Suggestions are based on shared categories, tags and topics. AI ranking is off; insert a link only if it is relevant.', 'woocommerce-product-seo' ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'mode'        => 'fallback',
				'suggestions' => $suggestions,
				'notice'      => __( 'Suggestions are based on shared categories, tags and topics. Insert a link only if it is relevant.', 'woocommerce-product-seo' ),
			),
			200
		);
	}

	/**
	 * Whether AI generation is enabled and configured.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return '1' === (string) WC_PSEO_Integrations::get( 'ai_enabled', 0 )
			&& '' !== WC_PSEO_Integrations::secret( 'ai_api_key' )
			&& '' !== (string) WC_PSEO_Integrations::get( 'ai_endpoint', '' );
	}

	/**
	 * Ask the provider for one field, returning null when unavailable.
	 *
	 * @param WP_Post $post  Product.
	 * @param string  $field Field key.
	 * @return string|null
	 */
	private static function request_text( $post, $field ) {
		if ( ! self::enabled() ) {
			return null;
		}

		$language = WC_PSEO_Analysis::is_arabic() ? 'Arabic' : 'English';
		$limits   = array(
			'title'             => 'a single SEO title of 30 to 60 characters, no quotes, no site name',
			'description'       => 'a meta description of 120 to 160 characters',
			'short_description' => 'a product short description of 2 to 3 sentences',
		);
		$prompt   = sprintf(
			"Write %s in %s for this WooCommerce product. Use only the supplied catalog facts; never invent specifications, prices or claims.\n\nProduct name: %s\nPrice: %s\nCategories: %s\nTags: %s\nCurrent short description: %s\nCurrent description: %s",
			$limits[ $field ] ?? $limits['description'],
			$language,
			get_the_title( $post ),
			function_exists( 'wc_get_product' ) && wc_get_product( $post->ID ) ? wp_strip_all_tags( wc_get_product( $post->ID )->get_price_html() ) : '',
			implode( ', ', wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) ) ?: array() ),
			implode( ', ', wp_get_post_terms( $post->ID, 'product_tag', array( 'fields' => 'names' ) ) ?: array() ),
			WC_PSEO_Replacer::normalize_text( $post->post_excerpt ),
			WC_PSEO_Analysis::excerpt( $post->post_content, 1200 )
		);

		$response = wp_remote_post(
			(string) WC_PSEO_Integrations::get( 'ai_endpoint', '' ),
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . WC_PSEO_Integrations::secret( 'ai_api_key' ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'       => (string) WC_PSEO_Integrations::get( 'ai_model', 'gpt-4o-mini' ),
						'temperature' => 0.4,
						'messages'    => array(
							array(
								'role'    => 'system',
								'content' => 'You write concise, factual e-commerce SEO copy. Return only the requested text.',
							),
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		$body = WC_PSEO_Integrations::json_body( $response );

		if ( isset( $body['__error'] ) || empty( $body['choices'][0]['message']['content'] ) ) {
			return null;
		}

		$text = (string) $body['choices'][0]['message']['content'];
		$text = trim( preg_replace( '/^["\'“”]+|["\'“”]+$/u', '', trim( $text ) ) );

		if ( 'title' === $field ) {
			return mb_substr( WC_PSEO_Replacer::normalize_text( $text ), 0, 80 );
		}

		if ( 'description' === $field ) {
			return mb_substr( WC_PSEO_Replacer::normalize_text( $text ), 0, 200 );
		}

		return mb_substr( WC_PSEO_Replacer::normalize_text( $text ), 0, 600 );
	}

	/**
	 * Local suggestion used when AI is unavailable.
	 *
	 * @param WP_Post $post  Product.
	 * @param string  $field Field key.
	 * @return string
	 */
	private static function fallback( $post, $field ) {
		if ( 'title' === $field ) {
			$site  = get_bloginfo( 'name', 'display' );
			$title = WC_PSEO_Frontend::get_resolved_title( $post );

			if ( '' === $title ) {
				$title = get_the_title( $post );
			}

			return WC_PSEO_Replacer::normalize_text( $title . ( $site ? ' ' . WC_PSEO_Replacer::get_setting( 'title_separator', '-' ) . ' ' . $site : '' ) );
		}

		if ( 'short_description' === $field ) {
			$source = WC_PSEO_Replacer::normalize_text( $post->post_excerpt ? $post->post_excerpt : $post->post_content );

			return mb_substr( $source, 0, 300 );
		}

		$description = WC_PSEO_Frontend::get_resolved_description( $post );

		if ( '' === $description ) {
			$description = WC_PSEO_Replacer::normalize_text( $post->post_content );
		}

		return WC_PSEO_Replacer::truncate( $description, 155 );
	}
}
