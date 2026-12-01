<?php
/**
 * XML sitemaps for products, product categories, pages and posts.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves /sitemap_index.xml and the per-type sitemaps.
 */
class WC_PSEO_Sitemap {

	/**
	 * Query variable carrying the requested sitemap.
	 *
	 * @var string
	 */
	const QUERY_VAR = 'wc_pseo_sitemap';

	/**
	 * Default number of URLs per sitemap file.
	 *
	 * @var int
	 */
	const PER_PAGE = 1000;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register_rewrites' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
	}

	/**
	 * Flush when a module toggle or upgrade requested it.
	 *
	 * Runs late on `init` so the sitemap rules and every other registered
	 * post type are part of the regenerated rule set.
	 *
	 * @return void
	 */
	public static function maybe_flush() {
		if ( '1' !== (string) get_option( WC_PSEO_Replacer::FLUSH_OPTION, '' ) ) {
			return;
		}

		delete_option( WC_PSEO_Replacer::FLUSH_OPTION );
		flush_rewrite_rules( false );
	}

	/**
	 * Content types and their settings keys.
	 *
	 * @return array<string, string>
	 */
	private static function types() {
		return array(
			'product'          => 'sitemap_products',
			'product-category' => 'sitemap_product_categories',
			'page'             => 'sitemap_pages',
			'post'             => 'sitemap_posts',
		);
	}

	/**
	 * Register the two sitemap rewrite patterns.
	 *
	 * @return void
	 */
	public static function register_rewrites() {
		if ( ! WC_PSEO_Replacer::is_enabled( 'sitemap_enabled' ) ) {
			return;
		}

		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		add_rewrite_rule( '^sitemap-([a-z0-9_-]+)\.xml$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Allow the sitemap query variable.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Output the requested sitemap.
	 *
	 * @return void
	 */
	public static function serve() {
		$request = get_query_var( self::QUERY_VAR );

		if ( ! is_string( $request ) || '' === $request ) {
			return;
		}

		if ( ! WC_PSEO_Replacer::is_enabled( 'sitemap_enabled' ) ) {
			self::not_found();
		}

		$request = strtolower( trim( $request ) );

		if ( 'index' === $request ) {
			self::send( self::build_index() );
		}

		if ( ! preg_match( '/^(product|product-category|page|post)(?:-(\d+))?$/', $request, $matches ) ) {
			self::not_found();
		}

		$type = $matches[1];
		$page = isset( $matches[2] ) ? max( 1, (int) $matches[2] ) : 1;
		$types = self::types();

		if ( ! isset( $types[ $type ] ) || ! WC_PSEO_Replacer::is_enabled( $types[ $type ] ) ) {
			self::not_found();
		}

		self::send( self::build_urlset( $type, $page ) );
	}

	/**
	 * Build the sitemap index.
	 *
	 * @return string
	 */
	private static function build_index() {
		$limit = self::per_page();
		$xml   = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml  .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( self::types() as $type => $setting ) {
			if ( ! WC_PSEO_Replacer::is_enabled( $setting ) ) {
				continue;
			}

			$total = self::count_entries( $type );

			if ( $total < 1 ) {
				continue;
			}

			$chunks = (int) ceil( $total / $limit );

			for ( $page = 1; $page <= $chunks; $page++ ) {
				$suffix = $chunks > 1 ? '-' . $page : '';
				$xml   .= "\t<sitemap>\n";
				$xml   .= "\t\t<loc>" . esc_url( home_url( '/sitemap-' . $type . $suffix . '.xml' ) ) . "</loc>\n";

				$lastmod = self::last_modified( $type );

				if ( '' !== $lastmod ) {
					$xml .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
				}

				$xml .= "\t</sitemap>\n";
			}
		}

		$xml .= '</sitemapindex>' . "\n";

		return $xml;
	}

	/**
	 * Build one URL set.
	 *
	 * @param string $type Content type.
	 * @param int    $page Page number.
	 * @return string
	 */
	private static function build_urlset( $type, $page ) {
		$entries = self::get_entries( $type, $page );
		$xml     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml    .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $entries as $entry ) {
			$xml .= "\t<url>\n";
			$xml .= "\t\t<loc>" . esc_url( $entry['loc'] ) . "</loc>\n";

			if ( ! empty( $entry['lastmod'] ) ) {
				$xml .= "\t\t<lastmod>" . esc_html( $entry['lastmod'] ) . "</lastmod>\n";
			}

			$xml .= "\t</url>\n";
		}

		$xml .= '</urlset>' . "\n";

		return $xml;
	}

	/**
	 * Query arguments shared by the count and the sitemap itself.
	 *
	 * @param string $type     Content type.
	 * @param int    $page     Page number.
	 * @param int    $per_page Entries per page. -1 returns all IDs.
	 * @return array
	 */
	private static function query_args( $type, $page, $per_page ) {
		$args = array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'fields'                 => 'ids',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => -1 !== $per_page,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);

		// Exclude products explicitly marked noindex by the robots module.
		$args['meta_query'] = array(
			'relation' => 'OR',
			array(
				'key'     => WC_PSEO_Replacer::META_NOINDEX,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => WC_PSEO_Replacer::META_NOINDEX,
				'value'   => '1',
				'compare' => '!=',
			),
		);

		if ( 'product' === $type && taxonomy_exists( 'product_visibility' ) ) {
			// Hidden products are excluded from both catalog and search, so
			// they do not belong in the sitemap. Search-only products stay.
			$excluded = array( 'exclude-from-search' );

			// Match the robots default so an out-of-stock product marked
			// noindex is not listed in the sitemap either.
			if ( WC_PSEO_Replacer::is_enabled( 'robots_enabled' ) && WC_PSEO_Replacer::is_enabled( 'robots_default_outofstock' ) ) {
				$excluded[] = 'outofstock';
			}

			$args['tax_query'] = array(
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'slug',
					'terms'    => $excluded,
					'operator' => 'NOT IN',
				),
			);
		}

		return $args;
	}

	/**
	 * Number of entries for one content type.
	 *
	 * @param string $type Content type.
	 * @return int
	 */
	private static function count_entries( $type ) {
		if ( 'product-category' === $type ) {
			$count = wp_count_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
				)
			);

			return is_wp_error( $count ) ? 0 : (int) $count;
		}

		$args                  = self::query_args( $type, 1, 1 );
		$args['no_found_rows'] = false;
		$query                 = new WP_Query( $args );

		return (int) $query->found_posts;
	}

	/**
	 * Fetch one page of sitemap entries.
	 *
	 * @param string $type Content type.
	 * @param int    $page Page number.
	 * @return array<int, array{loc: string, lastmod: string}>
	 */
	private static function get_entries( $type, $page ) {
		$entries = array();

		if ( 'product-category' === $type ) {
			$limit = self::per_page();
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => $limit,
					'offset'     => ( $page - 1 ) * $limit,
					'orderby'    => 'term_id',
					'order'      => 'ASC',
				)
			);

			if ( is_wp_error( $terms ) ) {
				return $entries;
			}

			foreach ( $terms as $term ) {
				$link = get_term_link( $term );

				if ( is_wp_error( $link ) ) {
					continue;
				}

				$entries[] = array(
					'loc'     => $link,
					'lastmod' => '',
				);
			}

			return $entries;
		}

		$query = new WP_Query( self::query_args( $type, $page, self::per_page() ) );

		foreach ( $query->posts as $post_id ) {
			$link = get_permalink( $post_id );

			if ( ! $link ) {
				continue;
			}

			$entries[] = array(
				'loc'     => $link,
				'lastmod' => (string) get_post_modified_time( 'c', true, $post_id ),
			);
		}

		return $entries;
	}

	/**
	 * Newest modification date across a content type.
	 *
	 * @param string $type Content type.
	 * @return string ISO 8601 date or an empty string.
	 */
	private static function last_modified( $type ) {
		if ( 'product-category' === $type ) {
			return '';
		}

		$query = new WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => 'publish',
				'has_password'           => false,
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts ) ) {
			return '';
		}

		return (string) get_post_modified_time( 'c', true, $query->posts[0] );
	}

	/**
	 * Entries per sitemap file.
	 *
	 * @return int
	 */
	private static function per_page() {
		return max( 1, (int) apply_filters( 'wc_pseo_sitemap_entries_per_page', self::PER_PAGE ) );
	}

	/**
	 * Send an XML response and end the request.
	 *
	 * @param string $xml Sitemap document.
	 * @return void
	 */
	private static function send( $xml ) {
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		nocache_headers();

		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML is escaped per node.
		exit;
	}

	/**
	 * Send a 404 for a disabled or unknown sitemap.
	 *
	 * @return void
	 */
	private static function not_found() {
		status_header( 404 );
		nocache_headers();
		exit;
	}
}
