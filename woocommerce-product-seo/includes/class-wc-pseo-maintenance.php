<?php
/**
 * Opt-in redirects, 404 monitoring and image metadata for WooCommerce.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exact-path redirects, a bounded 404 log and front-end image ALT/title
 * templates. Every module is off until an administrator enables it.
 */
class WC_PSEO_Maintenance {
	const OPTION     = 'wc_pseo_maintenance';
	const LOG_OPTION = 'wc_pseo_404_log';
	const PAGE       = 'wc-pseo-maintenance';

	/**
	 * Hard ceilings for the configurable storage limits.
	 *
	 * @var int
	 */
	const MAX_RULES    = 250;
	const MAX_LOG_ROWS = 1000;
	const MAX_LOG_DAYS = 365;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wc_pseo_maintenance', array( __CLASS__, 'save' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 9 );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'image_attributes' ), 20, 2 );
	}

	/**
	 * Add the screen under WooCommerce.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'SEO Maintenance', 'woocommerce-product-seo' ),
			__( 'SEO Maintenance', 'woocommerce-product-seo' ),
			WC_PSEO_Capabilities::MANAGE_MAINTENANCE,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Stored settings with safe defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$defaults = array(
			'redirects_enabled' => 0,
			'log_enabled'       => 0,
			'alt_template'      => '',
			'title_template'    => '',
			'log_limit'         => 250,
			'log_days'          => 30,
			'redirects'         => array(),
		);

		$stored = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), $defaults );
	}

	/**
	 * Validate a site path used as a redirect source or target.
	 *
	 * Query strings are intentionally not part of a rule key; a request's own
	 * query string is carried over to the destination instead.
	 *
	 * @param mixed $value Raw path.
	 * @return string Valid path, or an empty string.
	 */
	public static function path( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 512 || ! preg_match( '~^/(?!/)[^?#\x00-\x20\x7f]*$~D', $value ) || false !== strpos( $value, chr( 92 ) ) ) {
			return '';
		}

		$decoded = rawurldecode( $value );
		if ( preg_match( '~[?#\x00-\x20\x7f]|(?:^|/)\.{1,2}(?:/|$)~', $decoded ) || false !== strpos( $decoded, chr( 92 ) ) || false !== strpos( $decoded, '//' ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Whether a path may be redirected or logged.
	 *
	 * WordPress internals, plugin assets and non-HTML files are excluded.
	 *
	 * @param string $path Site path.
	 * @return bool
	 */
	public static function eligible( $path ) {
		$decoded = rawurldecode( $path );

		return '' !== $path && ! preg_match( '~(?:^|/)(?:wp-admin|wp-json|wp-content|wp-includes|wp-login\.php|xmlrpc\.php)(?:/|$)|(?:^|/)\.|\.php(?:/|$)~i', $decoded );
	}

	/**
	 * Paths of the store's cart, checkout and account pages.
	 *
	 * Resolved from WooCommerce's page IDs, so a store using custom slugs
	 * (for example `/basket/`) is protected exactly like the defaults.
	 *
	 * @return string[]
	 */
	private static function store_paths() {
		$paths = array();

		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			if ( ! function_exists( 'wc_get_page_permalink' ) ) {
				continue;
			}

			$url  = wc_get_page_permalink( $page );
			$path = is_string( $url ) ? wp_parse_url( $url, PHP_URL_PATH ) : '';

			if ( is_string( $path ) && '' !== $path ) {
				$paths[ untrailingslashit( $path ) ] = true;
			}
		}

		return $paths;
	}

	/**
	 * Whether the current request is a WooCommerce store page or endpoint.
	 *
	 * @return bool
	 */
	private static function is_store_request() {
		if (
			( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() )
		) {
			return true;
		}

		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			return true;
		}

		$object_id = get_queried_object_id();

		if ( $object_id && function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$page_id = wc_get_page_id( $page );

				if ( $page_id > 0 && (int) $page_id === (int) $object_id ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Apply a redirect or record a 404 for the current front-end request.
	 *
	 * @return void
	 */
	public static function handle_request() {
		$settings = self::settings();
		if ( empty( $settings['redirects_enabled'] ) && empty( $settings['log_enabled'] ) ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request() || is_feed() || is_preview() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( self::is_store_request() ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$bits = explode( '?', $uri, 2 );
		$path = self::path( $bits[0] );

		if ( ! self::eligible( $path ) ) {
			return;
		}

		$store_paths = self::store_paths();
		if ( isset( $store_paths[ untrailingslashit( $path ) ] ) ) {
			return;
		}

		$rules = isset( $settings['redirects'] ) && is_array( $settings['redirects'] ) ? $settings['redirects'] : array();
		$rule  = isset( $rules[ $path ] ) && is_array( $rules[ $path ] ) ? $rules[ $path ] : array();

		if ( ! empty( $settings['redirects_enabled'] ) && ! empty( $rule['enabled'] ) ) {
			$target = self::path( isset( $rule['target'] ) ? $rule['target'] : '' );

			if ( '' !== $target ) {
				// Carry the visitor's query string over unless the
				// destination already defines one.
				$query = isset( $bits[1] ) ? $bits[1] : '';

				if ( '' !== $query ) {
					$target .= '?' . $query;
				}

				wp_safe_redirect( $target, 302 === (int) $rule['status'] ? 302 : 301, 'Raff SEO' );
				exit;
			}
		}

		if ( 'GET' === $method && is_404() && ! empty( $settings['log_enabled'] ) && ! preg_match( '~\.(?:css|js|map|ico|png|webp|jpe?g|svg|gif|woff2?|ttf|eot|pdf)$~i', $path ) ) {
			self::record_404( $path, $settings );
		}
	}

	/**
	 * Increment one path's hit count, trimming the log to its limits.
	 *
	 * Only the normalized path, a hit counter and the last-seen timestamp are
	 * stored. The query string, IP address, referrer and user agent are never
	 * written.
	 *
	 * @param string $path     Normalized path.
	 * @param array  $settings Maintenance settings.
	 * @return void
	 */
	private static function record_404( $path, $settings ) {
		$log   = self::recent_log( $settings );
		$limit = self::log_limit( $settings );
		$row   = isset( $log[ $path ] ) ? $log[ $path ] : array( 'hits' => 0 );

		unset( $log[ $path ] );
		$log[ $path ] = array(
			'hits' => (int) $row['hits'] + 1,
			'seen' => time(),
		);

		if ( count( $log ) > $limit ) {
			$log = array_slice( $log, -$limit, null, true );
		}

		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Log rows inside the retention window.
	 *
	 * @param array|null $settings Optional settings to avoid a second read.
	 * @return array<string, array{hits:int, seen:int}>
	 */
	private static function recent_log( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::settings();
		$cutoff   = time() - self::log_days( $settings ) * DAY_IN_SECONDS;
		$log      = array();

		foreach ( (array) get_option( self::LOG_OPTION, array() ) as $path => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['seen'] ) || (int) $row['seen'] < $cutoff ) {
				continue;
			}

			$log[ (string) $path ] = array(
				'hits' => isset( $row['hits'] ) ? (int) $row['hits'] : 0,
				'seen' => (int) $row['seen'],
			);
		}

		return $log;
	}

	/**
	 * Effective log row limit.
	 *
	 * @param array $settings Maintenance settings.
	 * @return int
	 */
	private static function log_limit( $settings ) {
		return max( 1, min( self::MAX_LOG_ROWS, (int) ( $settings['log_limit'] ?? 250 ) ) );
	}

	/**
	 * Effective retention period in days.
	 *
	 * @param array $settings Maintenance settings.
	 * @return int
	 */
	private static function log_days( $settings ) {
		return max( 1, min( self::MAX_LOG_DAYS, (int) ( $settings['log_days'] ?? 30 ) ) );
	}

	/**
	 * Add ALT/title text to product images that have none.
	 *
	 * Existing metadata is never modified: the filter only affects the HTML
	 * attribute for this request. An attachment with any stored ALT row,
	 * including an intentionally empty one, is left alone, as is an image
	 * marked decorative with `role="presentation"`.
	 *
	 * @param array   $attributes Image attributes.
	 * @param WP_Post $attachment Attachment object.
	 * @return array
	 */
	public static function image_attributes( $attributes, $attachment ) {
		if ( ! is_singular( WC_PSEO_Replacer::POST_TYPE ) || post_password_required( get_queried_object_id() ) || ! $attachment instanceof WP_Post ) {
			return $attributes;
		}

		$settings = self::settings();
		$tokens   = array(
			'{product}' => get_the_title( get_queried_object_id() ),
			'{image}'   => $attachment->post_title,
		);

		if ( ! empty( $settings['alt_template'] ) && ! metadata_exists( 'post', $attachment->ID, '_wp_attachment_image_alt' ) && empty( $attributes['role'] ) ) {
			$attributes['alt'] = wp_strip_all_tags( strtr( $settings['alt_template'], $tokens ) );
		}

		if ( ! empty( $settings['title_template'] ) && ! array_key_exists( 'title', $attributes ) && empty( $attributes['role'] ) ) {
			$attributes['title'] = wp_strip_all_tags( strtr( $settings['title_template'], $tokens ) );
		}

		return $attributes;
	}

	/**
	 * Handle the maintenance form.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! WC_PSEO_Capabilities::can_manage_maintenance() ) {
			wp_die( esc_html__( 'You cannot manage these settings.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::PAGE );
		$input = wp_unslash( $_POST );
		$data  = self::settings();
		$rules = isset( $data['redirects'] ) && is_array( $data['redirects'] ) ? $data['redirects'] : array();
		$error = false;

		switch ( $input['operation'] ?? '' ) {
			case 'settings':
				foreach ( array( 'redirects_enabled', 'log_enabled' ) as $key ) {
					$data[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
				}
				foreach ( array( 'alt_template', 'title_template' ) as $key ) {
					$data[ $key ] = sanitize_text_field( $input[ $key ] ?? '' );
				}
				$data['log_limit'] = max( 1, min( self::MAX_LOG_ROWS, (int) ( $input['log_limit'] ?? 250 ) ) );
				$data['log_days']  = max( 1, min( self::MAX_LOG_DAYS, (int) ( $input['log_days'] ?? 30 ) ) );
				break;
			case 'rule':
				$source = self::path( $input['source'] ?? '' );
				$target = self::path( $input['target'] ?? '' );
				$next   = $target;
				$seen   = array( $source => true );
				while ( ! isset( $seen[ $next ] ) && isset( $rules[ $next ] ) ) {
					$seen[ $next ] = true;
					$next          = $rules[ $next ]['target'];
				}
				if ( ! self::eligible( $source ) || ! self::eligible( $target ) || isset( $seen[ $next ] ) || ( ! isset( $rules[ $source ] ) && count( $rules ) >= self::MAX_RULES ) ) {
					$error = true;
					break;
				}
				$rules[ $source ] = array(
					'target'  => $target,
					'status'  => '302' === ( $input['status'] ?? '' ) ? 302 : 301,
					'enabled' => ! empty( $input['enabled'] ),
				);
				break;
			case 'delete':
				unset( $rules[ self::path( $input['source'] ?? '' ) ] );
				break;
			case 'delete_log':
				$log = self::recent_log( $data );
				unset( $log[ self::path( $input['source'] ?? '' ) ] );
				update_option( self::LOG_OPTION, $log, false );
				break;
			case 'clear':
				delete_option( self::LOG_OPTION );
				break;
		}

		$data['redirects'] = $rules;
		update_option( self::OPTION, $data, false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'result' => $error ? 'invalid' : 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Open a form with a nonce and the requested operation.
	 *
	 * @param string $operation Operation key.
	 * @return void
	 */
	private static function form( $operation ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wc_pseo_maintenance">';
		echo '<input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		wp_nonce_field( self::PAGE );
	}

	/**
	 * Render the maintenance screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! WC_PSEO_Capabilities::can_manage_maintenance() ) {
			return;
		}

		$data = self::settings();
		echo '<div class="wrap"><h1>Raff SEO — ' . esc_html__( 'Maintenance', 'woocommerce-product-seo' ) . '</h1>';
		if ( isset( $_GET['result'] ) && 'invalid' === $_GET['result'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Redirect rejected. Check the paths, redirect loop, or 250-rule limit.', 'woocommerce-product-seo' ) . '</p></div>';
		}
		self::form( 'settings' );
		foreach ( array( 'redirects_enabled' => __( 'Enable redirects', 'woocommerce-product-seo' ), 'log_enabled' => __( 'Enable 404 logging', 'woocommerce-product-seo' ) ) as $key => $label ) {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $data[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		foreach ( array( 'alt_template' => __( 'Missing image ALT template', 'woocommerce-product-seo' ), 'title_template' => __( 'Missing image title template', 'woocommerce-product-seo' ) ) as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . ' <input class="regular-text" name="' . esc_attr( $key ) . '" value="' . esc_attr( $data[ $key ] ?? '' ) . '"></label></p>';
		}
		echo '<p>' . esc_html__( 'Image templates apply on product pages. Use {product} or {image}. Leave blank to disable. Existing attachment metadata and decorative images are never changed.', 'woocommerce-product-seo' ) . '</p>';
		echo '<p><label>' . esc_html__( 'Keep at most', 'woocommerce-product-seo' ) . ' <input type="number" min="1" max="1000" name="log_limit" value="' . esc_attr( (int) $data['log_limit'] ) . '" class="small-text"> ' . esc_html__( '404 paths', 'woocommerce-product-seo' ) . '</label> ';
		echo '<label>' . esc_html__( 'for', 'woocommerce-product-seo' ) . ' <input type="number" min="1" max="365" name="log_days" value="' . esc_attr( (int) $data['log_days'] ) . '" class="small-text"> ' . esc_html__( 'days', 'woocommerce-product-seo' ) . '</label></p>';
		submit_button();
		echo '</form><h2>' . esc_html__( 'Redirects', 'woocommerce-product-seo' ) . '</h2>';
		echo '<p>' . esc_html__( 'Use exact site paths including the trailing slash you want to match. A visitor\'s query string is preserved and appended to the destination unless the destination already has one. Cart, checkout and account pages are never redirected.', 'woocommerce-product-seo' ) . '</p>';
		$rules = isset( $data['redirects'] ) && is_array( $data['redirects'] ) ? $data['redirects'] : array();
		foreach ( $rules as $source => $rule ) {
			self::render_rule( $source, $rule );
			self::form( 'delete' );
			echo '<input type="hidden" name="source" value="' . esc_attr( $source ) . '">';
			submit_button( __( 'Delete redirect', 'woocommerce-product-seo' ) . ' ' . $source, 'delete small', 'submit', false );
			echo '</form><hr>';
		}
		$prefill = isset( $_GET['source'] ) ? self::path( wp_unslash( $_GET['source'] ) ) : '';
		self::render_rule( $prefill, array() );

		echo '<h2>' . esc_html__( 'Recent 404s', 'woocommerce-product-seo' ) . '</h2>';
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of days, 2: number of paths. */
					__( 'Last %1$d days, up to %2$d paths, newest activity first. Only the path, hit count and last-seen time are stored — never query strings, IP addresses, referrers or user agents.', 'woocommerce-product-seo' ),
					self::log_days( $data ),
					self::log_limit( $data )
				)
			)
		);
		$search = isset( $_GET['path_search'] ) ? sanitize_text_field( wp_unslash( $_GET['path_search'] ) ) : '';
		$sort   = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';
		$log    = array_reverse( self::recent_log( $data ), true );
		if ( 'hits' === $sort ) {
			uasort(
				$log,
				static function ( $left, $right ) {
					return $right['hits'] <=> $left['hits'];
				}
			);
		}
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<label>Path <input name="path_search" value="' . esc_attr( $search ) . '"></label> ';
		echo '<label>Sort <select name="sort"><option value="recent">Recent</option><option value="hits" ' . selected( $sort, 'hits', false ) . '>Hits</option></select></label> ';
		submit_button( __( 'Filter', 'woocommerce-product-seo' ), 'secondary', 'submit', false );
		echo '</form><table class="widefat striped"><thead><tr><th scope="col">Path</th><th scope="col">Hits</th><th scope="col">Last seen</th><th scope="col">Redirect</th></tr></thead><tbody>';
		foreach ( $log as $path => $row ) {
			if ( '' !== $search && false === stripos( $path, $search ) ) {
				continue;
			}
			$link = add_query_arg( array( 'page' => self::PAGE, 'source' => rawurlencode( $path ) ), admin_url( 'admin.php' ) );
			echo '<tr><td><code>' . esc_html( $path ) . '</code></td><td>' . esc_html( $row['hits'] ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', $row['seen'] ) ) . '</td><td><a href="' . esc_url( $link ) . '">' . esc_html__( 'Create redirect', 'woocommerce-product-seo' ) . '</a>';
			self::form( 'delete_log' );
			echo '<input type="hidden" name="source" value="' . esc_attr( $path ) . '">';
			submit_button( __( 'Delete entry', 'woocommerce-product-seo' ), 'secondary small', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';
		self::form( 'clear' );
		submit_button( __( 'Clear 404 log', 'woocommerce-product-seo' ), 'secondary' );
		echo '</form></div>';
	}

	/**
	 * Render one redirect row.
	 *
	 * @param string $source Source path.
	 * @param array  $rule   Stored rule.
	 * @return void
	 */
	private static function render_rule( $source, $rule ) {
		self::form( 'rule' );
		echo '<p><label>Source <input name="source" required placeholder="/old-product/" value="' . esc_attr( $source ) . '" ' . ( $rule ? 'readonly' : '' ) . '></label> ';
		echo '<label>Destination <input name="target" required placeholder="/new-product/" value="' . esc_attr( $rule['target'] ?? '' ) . '"></label> ';
		echo '<label>Status <select name="status"><option value="301" ' . selected( $rule['status'] ?? 301, 301, false ) . '>301</option><option value="302" ' . selected( $rule['status'] ?? 301, 302, false ) . '>302</option></select></label> ';
		echo '<label><input type="checkbox" name="enabled" value="1" ' . checked( ! $rule || ! empty( $rule['enabled'] ), true, false ) . '> Enabled</label> ';
		submit_button( __( 'Save redirect', 'woocommerce-product-seo' ), 'secondary small', 'submit', false );
		echo '</p></form>';
	}
}
