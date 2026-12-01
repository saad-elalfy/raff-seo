<?php
/**
 * Internal link suggestions.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Suggests published, indexable products, categories, posts and pages that
 * share topics, categories or tags with the product being edited.
 *
 * Suggestions are deterministic and local; nothing is inserted until the
 * editor explicitly confirms it.
 */
class WC_PSEO_Links {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the suggestion and insertion endpoints.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			WC_PSEO_Analysis::REST_NAMESPACE,
			'/links/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_suggest' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);

		register_rest_route(
			WC_PSEO_Analysis::REST_NAMESPACE,
			'/links/insert',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_insert' ),
				'permission_callback' => array( __CLASS__, 'insert_permission' ),
				'args'                => array(
					'post_id'    => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return ctype_digit( (string) $value );
						},
					),
					'target_id'  => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return ctype_digit( (string) $value );
						},
					),
					'target_type' => array(
						'required' => false,
						'type'     => 'string',
						'enum'     => array( 'product', 'product_cat', 'post', 'page' ),
					),
				),
			)
		);
	}

	/**
	 * Shared read permission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function rest_permission( $request ) {
		$post_id = (int) $request['id'];

		if ( WC_PSEO_Replacer::POST_TYPE !== get_post_type( $post_id ) ) {
			return new WP_Error( 'wc_pseo_not_product', WC_PSEO_Analysis::t( 'not_product' ), array( 'status' => 404 ) );
		}

		return WC_PSEO_Capabilities::can_edit_product( $post_id )
			? true
			: new WP_Error( 'wc_pseo_forbidden', WC_PSEO_Analysis::t( 'forbidden' ), array( 'status' => 403 ) );
	}

	/**
	 * Insertion checks both the product and the target.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function insert_permission( $request ) {
		$post_id = (int) $request['post_id'];

		if ( WC_PSEO_Replacer::POST_TYPE !== get_post_type( $post_id ) ) {
			return new WP_Error( 'wc_pseo_not_product', WC_PSEO_Analysis::t( 'not_product' ), array( 'status' => 404 ) );
		}

		return WC_PSEO_Capabilities::can_edit_product( $post_id )
			? true
			: new WP_Error( 'wc_pseo_forbidden', WC_PSEO_Analysis::t( 'forbidden' ), array( 'status' => 403 ) );
	}

	/**
	 * REST wrapper around get_suggestions().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_suggest( $request ) {
		return new WP_REST_Response(
			array( 'suggestions' => self::get_suggestions( (int) $request['id'] ) ),
			200
		);
	}

	/**
	 * Append a confirmed link to the product description.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_insert( $request ) {
		$post_id     = (int) $request['post_id'];
		$target_id   = (int) $request['target_id'];
		$target_type = (string) ( $request->get_param( 'target_type' ) ?: 'product' );
		$target      = self::target( $target_id, $target_type );

		if ( ! $target ) {
			return new WP_Error( 'wc_pseo_link_target', __( 'The selected link target is not published or indexable.', 'woocommerce-product-seo' ), array( 'status' => 400 ) );
		}

		$post    = get_post( $post_id );
		$content = (string) $post->post_content;

		// Never add the same destination twice.
		if ( false !== strpos( $content, $target['url'] ) ) {
			return new WP_Error( 'wc_pseo_link_duplicate', __( 'This link already exists in the description.', 'woocommerce-product-seo' ), array( 'status' => 409 ) );
		}

		$link = '<a href="' . esc_url( $target['url'] ) . '">' . esc_html( $target['title'] ) . '</a>';
		$paragraph = false !== strpos( $content, '<!-- wp:' )
			? "\n<!-- wp:paragraph -->\n<p>" . $link . "</p>\n<!-- /wp:paragraph -->"
			: "\n<p>" . $link . "</p>";

		$result = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => $content . $paragraph,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'wc_pseo_link_save', $result->get_error_message(), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'inserted' => $link,
				'content'  => get_post( $post_id )->post_content,
			),
			200
		);
	}

	/**
	 * Build suggestions for one product.
	 *
	 * @param int $post_id Product ID.
	 * @param int $limit   Maximum suggestions.
	 * @return array
	 */
	public static function get_suggestions( $post_id, $limit = 8 ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || WC_PSEO_Replacer::POST_TYPE !== $post->post_type ) {
			return array();
		}

		$language = self::current_language();
		$topics   = self::topics( $post );
		$scored   = array();

		// Products sharing categories, tags or title/content topics.
		$products = get_posts(
			array(
				'post_type'              => WC_PSEO_Replacer::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 60,
				'post__not_in'           => array( $post_id ),
				'has_password'           => false,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $products as $candidate_id ) {
			if ( ! self::is_indexable( $candidate_id, 'product' ) || ! self::in_language( $candidate_id, $language ) ) {
				continue;
			}

			$reason = self::compare_topics( $post_id, $candidate_id, array( 'product_cat', 'product_tag' ) );

			if ( ! $reason ) {
				continue;
			}

			$scored[] = array(
				'id'     => (int) $candidate_id,
				'type'   => 'product',
				'title'  => get_the_title( $candidate_id ),
				'url'    => get_permalink( $candidate_id ),
				'reason' => $reason,
				'score'  => $reason['score'],
			);
		}

		// Product categories.
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => 30,
			)
		);

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$terms_of_product = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'ids' ) );

				if ( in_array( (int) $term->term_id, array_map( 'intval', (array) $terms_of_product ), true ) ) {
					continue;
				}

				$matches = self::shared_words( $topics, self::words( $term->name . ' ' . $term->description ) );

				if ( empty( $matches ) ) {
					continue;
				}

				$url = get_term_link( $term );

				if ( is_wp_error( $url ) || ! self::language_term_ok( $term, $language ) ) {
					continue;
				}

				$scored[] = array(
					'id'     => (int) $term->term_id,
					'type'   => 'product_cat',
					'title'  => $term->name,
					'url'    => $url,
					'reason' => array(
						'type'  => 'topic',
						'label' => sprintf( __( 'Shares “%s” with this product category.', 'woocommerce-product-seo' ), implode( __( ', ', 'woocommerce-product-seo' ), array_slice( $matches, 0, 3 ) ) ),
					),
					'score'  => count( $matches ) + 2,
				);
			}
		}

		// Posts and pages.
		foreach ( array( 'post', 'page' ) as $type ) {
			$items = get_posts(
				array(
					'post_type'              => $type,
					'post_status'            => 'publish',
					'posts_per_page'         => 30,
					'has_password'           => false,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $items as $candidate_id ) {
				if ( ! self::is_indexable( $candidate_id, $type ) || ! self::in_language( $candidate_id, $language ) ) {
					continue;
				}

				$reason = self::compare_topics( $post_id, $candidate_id, array( 'product_cat', 'product_tag', 'category', 'post_tag' ) );

				if ( ! $reason ) {
					continue;
				}

				$scored[] = array(
					'id'     => (int) $candidate_id,
					'type'   => $type,
					'title'  => get_the_title( $candidate_id ),
					'url'    => get_permalink( $candidate_id ),
					'reason' => $reason,
					'score'  => $reason['score'] + 1,
				);
			}
		}

		usort(
			$scored,
			static function ( $left, $right ) {
				if ( $left['score'] === $right['score'] ) {
					return strcasecmp( $left['title'], $right['title'] );
				}

				return $right['score'] <=> $left['score'];
			}
		);

		return array_slice( $scored, 0, max( 1, min( 20, (int) $limit ) ) );
	}

	/**
	 * Compare taxonomy terms and title words between two posts.
	 *
	 * @param int   $post_id    Current post.
	 * @param int   $candidate  Candidate post.
	 * @param array $taxonomies Taxonomies to compare.
	 * @return array|false Reason with score.
	 */
	private static function compare_topics( $post_id, $candidate, $taxonomies ) {
		$shared   = array();
		$taxonomy = '';

		foreach ( $taxonomies as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}

			$left  = wp_get_post_terms( $post_id, $tax, array( 'fields' => 'names' ) );
			$right = wp_get_post_terms( $candidate, $tax, array( 'fields' => 'names' ) );

			if ( is_wp_error( $left ) || is_wp_error( $right ) ) {
				continue;
			}

			$common = array_values( array_intersect( array_map( 'mb_strtolower', $left ), array_map( 'mb_strtolower', $right ) ) );

			if ( ! empty( $common ) ) {
				$shared   = array_merge( $shared, $common );
				$taxonomy = $tax;
			}
		}

		if ( ! empty( $shared ) ) {
			return array(
				'type'  => 'term',
				'label' => sprintf( __( 'Shares the term “%1$s” (%2$s).', 'woocommerce-product-seo' ), implode( '”, “', array_slice( array_unique( $shared ), 0, 2 ) ), $taxonomy ),
				'score' => 6 + count( $shared ),
			);
		}

		$current   = self::words( get_the_title( $post_id ) . ' ' . get_post_field( 'post_content', $post_id ) );
		$candidate_words = self::words( get_the_title( $candidate ) . ' ' . get_post_field( 'post_content', $candidate ) );
		$matches   = self::shared_words( $current, $candidate_words );

		if ( count( $matches ) >= 2 ) {
			return array(
				'type'  => 'topic',
				'label' => sprintf( __( 'Discusses the same topics: %s.', 'woocommerce-product-seo' ), implode( ', ', array_slice( $matches, 0, 4 ) ) ),
				'score' => count( $matches ),
			);
		}

		return false;
	}

	/**
	 * Topic words for a post, including its taxonomy names.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, int> Word => weight.
	 */
	private static function topics( $post ) {
		$text = get_the_title( $post ) . ' ' . $post->post_excerpt . ' ' . $post->post_content;

		foreach ( array( 'product_cat', 'product_tag' ) as $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}

			$names = wp_get_post_terms( $post->ID, $tax, array( 'fields' => 'names' ) );

			if ( ! is_wp_error( $names ) ) {
				$text .= ' ' . implode( ' ', $names );
			}
		}

		$topics = array();

		foreach ( self::words( $text ) as $word ) {
			$topics[ $word ] = ( $topics[ $word ] ?? 0 ) + 1;
		}

		return $topics;
	}

	/**
	 * Normalized meaningful words, with Arabic variants handled.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		$text  = WC_PSEO_Analysis::normalize( $text );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$stop  = array( 'the', 'and', 'for', 'with', 'this', 'that', 'from', 'your', 'you', 'our', 'are', 'was', 'have', 'has', 'not', 'all', 'can', 'will', 'من', 'في', 'على', 'عن', 'الى', 'إلى', 'هذا', 'هذه', 'ذلك', 'التي', 'الذي', 'و', 'او', 'أو', 'مع', 'كل', 'لا' );
		$out   = array();

		foreach ( (array) $words as $word ) {
			if ( mb_strlen( $word ) < 3 || in_array( $word, $stop, true ) || ctype_digit( $word ) ) {
				continue;
			}

			$out[ $word ] = true;
		}

		return array_keys( $out );
	}

	/**
	 * Shared words, ordered by the current post's frequency.
	 *
	 * @param array $left  Word => weight.
	 * @param array $right Candidate words.
	 * @return string[]
	 */
	private static function shared_words( $left, $right ) {
		$shared = array_intersect( array_keys( $left ), $right );
		usort(
			$shared,
			static function ( $a, $b ) use ( $left ) {
				return ( $left[ $b ] ?? 0 ) <=> ( $left[ $a ] ?? 0 );
			}
		);

		return $shared;
	}

	/**
	 * Whether a target is published and not marked noindex.
	 *
	 * @param int    $id   Target ID.
	 * @param string $type Target type.
	 * @return bool
	 */
	public static function is_indexable( $id, $type ) {
		$id = (int) $id;

		if ( 'product' === $type ) {
			if ( 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) {
				return false;
			}

			if ( '1' === (string) get_post_meta( $id, WC_PSEO_Replacer::META_NOINDEX, true ) ) {
				return false;
			}

			if ( function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $id );

				if ( ! $product || ! $product->is_visible() ) {
					return false;
				}
			}

			return true;
		}

		if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
			return false;
		}

		return 'publish' === get_post_status( $id )
			&& '' === (string) get_post_field( 'post_password', $id )
			&& '1' !== (string) get_post_meta( $id, WC_PSEO_Replacer::META_NOINDEX, true );
	}

	/**
	 * Resolve a link target into a title and URL.
	 *
	 * @param int    $id   Target ID.
	 * @param string $type Target type.
	 * @return array|false
	 */
	private static function target( $id, $type ) {
		if ( 'product_cat' === $type ) {
			$term = get_term( (int) $id, 'product_cat' );

			if ( ! $term || is_wp_error( $term ) ) {
				return false;
			}

			$url = get_term_link( $term );

			return is_wp_error( $url ) ? false : array( 'title' => $term->name, 'url' => $url );
		}

		if ( ! self::is_indexable( $id, $type ) ) {
			return false;
		}

		$url = get_permalink( $id );

		return $url ? array( 'title' => get_the_title( $id ), 'url' => $url ) : false;
	}

	/**
	 * Current content language from WPML or Polylang, when available.
	 *
	 * @return string Empty when no multilingual plugin is active.
	 */
	public static function current_language() {
		if ( function_exists( 'pll_current_language' ) ) {
			$language = pll_current_language();

			if ( is_string( $language ) && '' !== $language ) {
				return $language;
			}
		}

		$language = apply_filters( 'wpml_current_language', null );

		return is_string( $language ) ? $language : '';
	}

	/**
	 * Whether a post belongs to the requested language.
	 *
	 * @param int    $id       Post ID.
	 * @param string $language Language code; empty means no filtering.
	 * @return bool
	 */
	private static function in_language( $id, $language ) {
		if ( '' === $language ) {
			return true;
		}

		$stored = (string) get_post_meta( $id, '_icl_language_code', true );

		if ( '' !== $stored ) {
			return strtolower( $stored ) === strtolower( $language );
		}

		if ( taxonomy_exists( 'language' ) ) {
			$terms = wp_get_post_terms( $id, 'language', array( 'fields' => 'slugs' ) );

			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				return in_array( strtolower( $language ), array_map( 'strtolower', $terms ), true );
			}
		}

		return true;
	}

	/**
	 * Whether a term belongs to the requested language.
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $language Language code.
	 * @return bool
	 */
	private static function language_term_ok( $term, $language ) {
		if ( '' === $language ) {
			return true;
		}

		$stored = (string) get_term_meta( $term->term_id, '_icl_language_code', true );

		if ( '' !== $stored ) {
			return strtolower( $stored ) === strtolower( $language );
		}

		return true;
	}
}
