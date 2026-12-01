<?php
/**
 * Read-only product SEO analysis.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scores a product's resolved SEO title, description and on-page content.
 *
 * The analyzer only reads data. It never edits the product, the media
 * library or plugin settings; every result is returned with the exact text
 * that was inspected and an explanation in English or Arabic.
 */
class WC_PSEO_Analysis {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'wc-pseo/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the analysis endpoint.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/analysis/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_analyze' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args'                => array(
					'id'            => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return ctype_digit( (string) $value );
						},
					),
					'focus_keyword' => array(
						'required' => false,
						'type'     => 'string',
					),
					'title'         => array(
						'required' => false,
						'type'     => 'string',
					),
					'description'   => array(
						'required' => false,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Capability check shared by the analysis endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function rest_permission( $request ) {
		$post_id = (int) $request['id'];

		if ( WC_PSEO_Replacer::POST_TYPE !== get_post_type( $post_id ) ) {
			return new WP_Error( 'wc_pseo_not_product', self::t( 'not_product' ), array( 'status' => 404 ) );
		}

		return WC_PSEO_Capabilities::can_edit_product( $post_id )
			? true
			: new WP_Error( 'wc_pseo_forbidden', self::t( 'forbidden' ), array( 'status' => 403 ) );
	}

	/**
	 * Return the analysis for one product.
	 *
	 * Unsaved editor values may be passed so the panel can refresh before the
	 * product is saved; nothing is persisted here.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_analyze( $request ) {
		$post_id = (int) $request['id'];
		$title   = $request->get_param( 'title' );
		$desc    = $request->get_param( 'description' );
		$keyword = $request->get_param( 'focus_keyword' );

		$result = self::analyze(
			$post_id,
			null === $keyword ? null : sanitize_text_field( (string) $keyword ),
			null === $title ? null : sanitize_text_field( (string) $title ),
			null === $desc ? null : sanitize_textarea_field( (string) $desc )
		);

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Stored focus keyword for a product.
	 *
	 * @param int $post_id Product ID.
	 * @return string
	 */
	public static function get_focus_keyword( $post_id ) {
		return (string) get_post_meta( $post_id, WC_PSEO_Replacer::META_FOCUS_KEYWORD, true );
	}

	/**
	 * Build the full analysis.
	 *
	 * @param int         $post_id   Product ID.
	 * @param string|null $keyword   Focus keyword override.
	 * @param string|null $title     SEO title override.
	 * @param string|null $desc      Description override.
	 * @return array
	 */
	public static function analyze( $post_id, $keyword = null, $title = null, $desc = null ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || WC_PSEO_Replacer::POST_TYPE !== $post->post_type ) {
			return array(
				'score'  => 0,
				'checks' => array(),
				'text'   => array(),
			);
		}

		$keyword = null === $keyword ? self::get_focus_keyword( $post_id ) : $keyword;
		$title   = null === $title ? WC_PSEO_Frontend::get_resolved_title( $post ) : $title;
		$desc    = null === $desc ? WC_PSEO_Frontend::get_resolved_description( $post ) : $desc;

		$short   = WC_PSEO_Replacer::normalize_text( $post->post_excerpt );
		$content = WC_PSEO_Replacer::normalize_text( $post->post_content );
		$copy    = trim( $short . ' ' . $content );
		$words   = self::word_count( $copy );

		$headings   = self::headings( $post->post_content );
		$images     = self::image_coverage( $post );
		$links      = self::link_counts( $post->post_content );
		$keyword_ok = '' !== trim( $keyword );

		$checks = array();

		$checks[] = self::check(
			'title',
			$title,
			self::title_check( $title, $keyword, $keyword_ok )
		);

		$checks[] = self::check(
			'description',
			$desc,
			self::description_check( $desc, $keyword, $keyword_ok )
		);

		$checks[] = self::check(
			'keyword',
			$keyword,
			$keyword_ok
				? array( 'good', self::t( 'keyword_present' ), array() )
				: array( 'warning', self::t( 'keyword_missing' ), array() )
		);

		$checks[] = self::check(
			'content',
			self::excerpt( $copy, 200 ),
			$words >= 300
				? array( 'good', sprintf( self::t( 'content_good' ), $words ), array() )
				: array( 'warning', sprintf( self::t( 'content_short' ), $words ), array() )
		);

		$checks[] = self::check(
			'headings',
			$headings,
			self::headings_check( $headings )
		);

		$checks[] = self::check(
			'images',
			$images,
			self::images_check( $images )
		);

		$checks[] = self::check(
			'links',
			$links,
			self::links_check( $links )
		);

		$score = 0;
		foreach ( $checks as $check ) {
			if ( 'good' === $check['status'] ) {
				$score += (int) $check['weight'];
			} elseif ( 'warning' === $check['status'] ) {
				$score += (int) round( $check['weight'] / 2 );
			}
		}

		return array(
			'score'  => (int) min( 100, $score ),
			'checks' => $checks,
			'text'   => array(
				'title'         => $title,
				'description'   => $desc,
				'focus_keyword' => $keyword,
				'content_words' => $words,
				'content_sample' => self::excerpt( $copy, 300 ),
			),
		);
	}

	/**
	 * Wrap a result in the shape used by the panel and the REST response.
	 *
	 * @param string $id     Check ID.
	 * @param mixed  $sample Text or data that was analyzed.
	 * @param array  $result Status, message and details.
	 * @return array
	 */
	private static function check( $id, $sample, $result ) {
		$weights = array(
			'title'       => 20,
			'description' => 20,
			'keyword'     => 15,
			'content'     => 20,
			'headings'    => 10,
			'images'      => 10,
			'links'       => 5,
		);

		return array(
			'id'      => $id,
			'label'   => self::t( 'label_' . $id ),
			'status'  => $result[0],
			'message' => $result[1],
			'weight'  => $weights[ $id ] ?? 0,
			'details' => $result[2],
			'sample'  => $sample,
		);
	}

	/**
	 * SEO title checks.
	 *
	 * @param string $title      Resolved title.
	 * @param string $keyword    Focus keyword.
	 * @param bool   $keyword_ok Whether a keyword is set.
	 * @return array
	 */
	private static function title_check( $title, $keyword, $keyword_ok ) {
		$length = mb_strlen( trim( $title ) );

		if ( 0 === $length ) {
			return array( 'bad', self::t( 'title_empty' ), array( 'length' => 0 ) );
		}

		$details = array( 'length' => $length );

		if ( $length < 30 ) {
			return array( 'warning', sprintf( self::t( 'title_short' ), $length ), $details );
		}

		if ( $length > 60 ) {
			return array( 'warning', sprintf( self::t( 'title_long' ), $length ), $details );
		}

		if ( $keyword_ok && false === self::contains( $title, $keyword ) ) {
			return array( 'warning', self::t( 'title_no_keyword' ), $details );
		}

		return array( 'good', sprintf( self::t( 'title_good' ), $length ), $details );
	}

	/**
	 * Meta description checks.
	 *
	 * @param string $desc       Resolved description.
	 * @param string $keyword    Focus keyword.
	 * @param bool   $keyword_ok Whether a keyword is set.
	 * @return array
	 */
	private static function description_check( $desc, $keyword, $keyword_ok ) {
		$length = mb_strlen( trim( $desc ) );

		if ( 0 === $length ) {
			return array( 'bad', self::t( 'description_empty' ), array( 'length' => 0 ) );
		}

		$details = array( 'length' => $length );

		if ( $length < 120 ) {
			return array( 'warning', sprintf( self::t( 'description_short' ), $length ), $details );
		}

		if ( $length > 160 ) {
			return array( 'warning', sprintf( self::t( 'description_long' ), $length ), $details );
		}

		if ( $keyword_ok && false === self::contains( $desc, $keyword ) ) {
			return array( 'warning', self::t( 'description_no_keyword' ), $details );
		}

		return array( 'good', sprintf( self::t( 'description_good' ), $length ), $details );
	}

	/**
	 * Heading checks.
	 *
	 * @param array $headings Heading counts.
	 * @return array
	 */
	private static function headings_check( $headings ) {
		$total = array_sum( $headings );

		if ( 0 === $total ) {
			return array( 'warning', self::t( 'headings_none' ), $headings );
		}

		if ( $headings['h2'] + $headings['h3'] < 1 ) {
			return array( 'warning', self::t( 'headings_no_section' ), $headings );
		}

		return array( 'good', sprintf( self::t( 'headings_good' ), $headings['h2'] + $headings['h3'] ), $headings );
	}

	/**
	 * Image ALT checks.
	 *
	 * @param array $images Coverage data.
	 * @return array
	 */
	private static function images_check( $images ) {
		if ( 0 === $images['total'] ) {
			return array( 'warning', self::t( 'images_none' ), $images );
		}

		if ( $images['missing'] > 0 ) {
			return array( 'warning', sprintf( self::t( 'images_missing' ), $images['missing'], $images['total'] ), $images );
		}

		return array( 'good', sprintf( self::t( 'images_good' ), $images['total'] ), $images );
	}

	/**
	 * Internal link checks.
	 *
	 * @param array $links Link counts.
	 * @return array
	 */
	private static function links_check( $links ) {
		if ( $links['internal'] > 0 ) {
			return array( 'good', sprintf( self::t( 'links_good' ), $links['internal'] ), $links );
		}

		return array( 'warning', self::t( 'links_none' ), $links );
	}

	/**
	 * Count H1–H6 elements in the product description.
	 *
	 * @param string $html Product description.
	 * @return array<string, int>
	 */
	public static function headings( $html ) {
		$counts = array(
			'h1' => 0,
			'h2' => 0,
			'h3' => 0,
			'h4' => 0,
			'h5' => 0,
			'h6' => 0,
		);

		if ( preg_match_all( '~<h([1-6])\b~i', (string) $html, $matches ) ) {
			foreach ( $matches[1] as $level ) {
				$counts[ 'h' . (int) $level ]++;
			}
		}

		return $counts;
	}

	/**
	 * ALT coverage for the featured image, gallery and inline content images.
	 *
	 * @param WP_Post $post Product.
	 * @return array{total:int, missing:int, decorative:int, items:array}
	 */
	public static function image_coverage( $post ) {
		$result = array(
			'total'      => 0,
			'missing'    => 0,
			'decorative' => 0,
			'items'      => array(),
		);

		$ids = array();

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );

			if ( $product ) {
				if ( $product->get_image_id() ) {
					$ids[] = (int) $product->get_image_id();
				}

				foreach ( (array) $product->get_gallery_image_ids() as $gallery_id ) {
					$ids[] = (int) $gallery_id;
				}
			}
		}

		foreach ( array_unique( $ids ) as $id ) {
			if ( $id < 1 ) {
				continue;
			}

			$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			$title = get_the_title( $id );
			$ok    = '' !== $alt || metadata_exists( 'post', $id, '_wp_attachment_image_alt' );

			$result['total']++;
			if ( '' === $alt && ! $ok ) {
				$result['missing']++;
			}

			$result['items'][] = array(
				'id'    => $id,
				'name'  => $title,
				'alt'   => $alt,
				'ok'    => $ok,
				'kind'  => 'attachment',
			);
		}

		if ( preg_match_all( '~<img\b[^>]*>~i', (string) $post->post_content, $matches ) ) {
			foreach ( $matches[0] as $tag ) {
				$alt       = preg_match( '~\balt\s*=\s*(["\'])(.*?)\1~is', $tag, $alt_match ) ? trim( $alt_match[2] ) : null;
				$decorative = null !== $alt && '' === $alt && preg_match( '~\brole\s*=\s*(["\'])presentation\1~i', $tag );

				$result['total']++;
				if ( $decorative ) {
					$result['decorative']++;
				} elseif ( null === $alt || '' === $alt ) {
					$result['missing']++;
				}

				$result['items'][] = array(
					'id'     => 0,
					'name'   => '',
					'alt'    => null === $alt ? null : $alt,
					'ok'     => null !== $alt && ( '' !== $alt || $decorative ),
					'kind'   => 'inline',
					'decorative' => $decorative,
				);
			}
		}

		return $result;
	}

	/**
	 * Count internal and external links in the description.
	 *
	 * @param string $html Product description.
	 * @return array{internal:int, external:int}
	 */
	public static function link_counts( $html ) {
		$result = array(
			'internal' => 0,
			'external' => 0,
		);

		if ( ! preg_match_all( '~<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1~is', (string) $html, $matches ) ) {
			return $result;
		}

		$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

		foreach ( $matches[2] as $href ) {
			$href = trim( html_entity_decode( $href ) );

			if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) || 0 === stripos( $href, 'javascript:' ) ) {
				continue;
			}

			$host = wp_parse_url( $href, PHP_URL_HOST );

			if ( empty( $host ) || ( is_string( $home ) && strtolower( (string) $host ) === strtolower( $home ) ) ) {
				$result['internal']++;
			} else {
				$result['external']++;
			}
		}

		return $result;
	}

	/**
	 * Word count that also handles Arabic text.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function word_count( $text ) {
		if ( ! preg_match_all( "~[\\p{L}\\p{N}']+~u", (string) $text, $matches ) ) {
			return 0;
		}

		return count( $matches[0] );
	}

	/**
	 * Case- and diacritic-insensitive keyword search.
	 *
	 * @param string $haystack Text.
	 * @param string $needle   Focus keyword.
	 * @return bool
	 */
	public static function contains( $haystack, $needle ) {
		$needle = self::normalize( $needle );

		return '' !== $needle && false !== mb_strpos( self::normalize( $haystack ), $needle );
	}

	/**
	 * Normalize text for keyword comparison, including Arabic forms.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = mb_strtolower( wp_strip_all_tags( (string) $text ), 'UTF-8' );

		// Arabic diacritics, tatweel, and the common alef/ya/ta-marbuta
		// spelling variants.
		$text = preg_replace( '/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $text );
		$text = str_replace( array( 'أ', 'إ', 'آ', 'ٱ', 'ى', 'ة' ), array( 'ا', 'ا', 'ا', 'ا', 'ي', 'ه' ), $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	/**
	 * Short plain-text excerpt.
	 *
	 * @param string $text   Text.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	public static function excerpt( $text, $length ) {
		$text = WC_PSEO_Replacer::normalize_text( $text );

		return mb_strlen( $text ) > $length ? mb_substr( $text, 0, $length ) . '…' : $text;
	}

	/**
	 * Whether the current locale is Arabic.
	 *
	 * @return bool
	 */
	public static function is_arabic() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

		return 0 === strpos( strtolower( (string) $locale ), 'ar' );
	}

	/**
	 * Translate a panel or check message.
	 *
	 * The plugin ships no compiled translation files, so the Arabic strings
	 * needed by the analysis panel live here. The English strings remain
	 * translatable with the plugin text domain.
	 *
	 * @param string $key Message key.
	 * @return string
	 */
	public static function t( $key ) {
		$english = array(
			'not_product'            => __( 'This post is not a product.', 'woocommerce-product-seo' ),
			'forbidden'              => __( 'You cannot edit this product.', 'woocommerce-product-seo' ),
			'label_title'            => __( 'SEO title', 'woocommerce-product-seo' ),
			'label_description'      => __( 'Meta description', 'woocommerce-product-seo' ),
			'label_keyword'          => __( 'Focus keyword', 'woocommerce-product-seo' ),
			'label_content'          => __( 'Product copy', 'woocommerce-product-seo' ),
			'label_headings'         => __( 'Headings', 'woocommerce-product-seo' ),
			'label_images'           => __( 'Image ALT text', 'woocommerce-product-seo' ),
			'label_links'            => __( 'Internal links', 'woocommerce-product-seo' ),
			'title_empty'            => __( 'No SEO title was resolved. Set a custom title or a product title template.', 'woocommerce-product-seo' ),
			'title_short'            => __( 'The title is %d characters. Aim for 30–60.', 'woocommerce-product-seo' ),
			'title_long'             => __( 'The title is %d characters. Search engines may truncate it after about 60.', 'woocommerce-product-seo' ),
			'title_no_keyword'       => __( 'The focus keyword does not appear in the title.', 'woocommerce-product-seo' ),
			'title_good'             => __( 'The title is %d characters and contains the focus keyword.', 'woocommerce-product-seo' ),
			'description_empty'      => __( 'No meta description was resolved. Add one or a short description.', 'woocommerce-product-seo' ),
			'description_short'      => __( 'The description is %d characters. Aim for 120–160.', 'woocommerce-product-seo' ),
			'description_long'       => __( 'The description is %d characters. Search engines usually show about 160.', 'woocommerce-product-seo' ),
			'description_no_keyword' => __( 'The focus keyword does not appear in the meta description.', 'woocommerce-product-seo' ),
			'description_good'       => __( 'The description is %d characters and contains the focus keyword.', 'woocommerce-product-seo' ),
			'keyword_present'        => __( 'A focus keyword is set and was used for the checks below.', 'woocommerce-product-seo' ),
			'keyword_missing'        => __( 'No focus keyword is set. Add one to check title and description relevance.', 'woocommerce-product-seo' ),
			'content_good'           => __( 'The analyzed product copy has %d words.', 'woocommerce-product-seo' ),
			'content_short'          => __( 'The analyzed product copy has %d words. Consider at least 300.', 'woocommerce-product-seo' ),
			'content_analyzed'       => __( 'Text analyzed', 'woocommerce-product-seo' ),
			'headings_none'          => __( 'No headings were found in the product description. Add descriptive H2/H3 sections.', 'woocommerce-product-seo' ),
			'headings_no_section'    => __( 'Only a top-level heading was found. Use H2 or H3 to structure the description.', 'woocommerce-product-seo' ),
			'headings_good'          => __( '%d section heading(s) were found.', 'woocommerce-product-seo' ),
			'images_none'            => __( 'The product has no featured, gallery or inline images to check.', 'woocommerce-product-seo' ),
			'images_missing'         => __( '%1$d of %2$d images have no ALT text.', 'woocommerce-product-seo' ),
			'images_good'            => __( 'All %d checked images have ALT text (an intentional empty ALT counts).', 'woocommerce-product-seo' ),
			'links_none'             => __( 'No internal links were found in the product description.', 'woocommerce-product-seo' ),
			'links_good'             => __( '%d internal link(s) were found in the description.', 'woocommerce-product-seo' ),
			'score'                  => __( 'SEO score', 'woocommerce-product-seo' ),
			'refresh'                => __( 'Re-run analysis', 'woocommerce-product-seo' ),
			'no_rewrite'             => __( 'Analysis is read-only. It never changes product content, images or settings.', 'woocommerce-product-seo' ),
		);

		if ( self::is_arabic() ) {
			$arabic = array(
				'not_product'            => 'هذا المقال ليس منتجًا.',
				'forbidden'              => 'لا يمكنك تعديل هذا المنتج.',
				'label_title'            => 'عنوان SEO',
				'label_description'      => 'الوصف الوصفي',
				'label_keyword'          => 'الكلمة المفتاحية',
				'label_content'          => 'نص المنتج',
				'label_headings'         => 'العناوين',
				'label_images'           => 'النص البديل للصور',
				'label_links'            => 'الروابط الداخلية',
				'title_empty'            => 'لا يوجد عنوان SEO. أضف عنوانًا مخصصًا أو قالبًا لعنوان المنتج.',
				'title_short'            => 'طول العنوان %d حرفًا. استهدف 30–60.',
				'title_long'             => 'طول العنوان %d حرفًا. قد تختصره محركات البحث بعد 60 حرفًا تقريبًا.',
				'title_no_keyword'       => 'الكلمة المفتاحية لا تظهر في العنوان.',
				'title_good'             => 'طول العنوان %d حرفًا ويتضمن الكلمة المفتاحية.',
				'description_empty'      => 'لا يوجد وصف وصفي. أضف وصفًا أو وصفًا قصيرًا.',
				'description_short'      => 'طول الوصف %d حرفًا. استهدف 120–160.',
				'description_long'       => 'طول الوصف %d حرفًا. تعرض محركات البحث نحو 160 حرفًا.',
				'description_no_keyword' => 'الكلمة المفتاحية لا تظهر في الوصف الوصفي.',
				'description_good'       => 'طول الوصف %d حرفًا ويتضمن الكلمة المفتاحية.',
				'keyword_present'        => 'تم تعيين كلمة مفتاحية واستُخدمت في الفحوص أدناه.',
				'keyword_missing'        => 'لم يتم تعيين كلمة مفتاحية. أضفها لفحص صلة العنوان والوصف.',
				'content_good'           => 'نص المنتج الذي تم تحليله يحتوي على %d كلمة.',
				'content_short'          => 'نص المنتج الذي تم تحليله يحتوي على %d كلمة. يُفضّل 300 كلمة على الأقل.',
				'content_analyzed'       => 'النص الذي تم تحليله',
				'headings_none'          => 'لا توجد عناوين في وصف المنتج. أضف أقسامًا بعناوين H2/H3.',
				'headings_no_section'    => 'وُجد عنوان رئيسي فقط. استخدم H2 أو H3 لتنظيم الوصف.',
				'headings_good'          => 'تم العثور على %d عنوان قسم.',
				'images_none'            => 'لا توجد صور رئيسية أو معرض أو مضمنة لفحصها.',
				'images_missing'         => '%1$d من %2$d صورة بدون نص بديل.',
				'images_good'            => 'جميع الصور المفحوصة (%d) لديها نص بديل (النص الفارغ المقصود يُحتسب).',
				'links_none'             => 'لا توجد روابط داخلية في وصف المنتج.',
				'links_good'             => 'تم العثور على %d رابط داخلي في الوصف.',
				'score'                  => 'نتيجة SEO',
				'refresh'                => 'إعادة التحليل',
				'no_rewrite'             => 'التحليل للقراءة فقط. لا يغيّر محتوى المنتج أو الصور أو الإعدادات.',
			);

			if ( isset( $arabic[ $key ] ) ) {
				return $arabic[ $key ];
			}
		}

		return $english[ $key ] ?? $key;
	}
}
