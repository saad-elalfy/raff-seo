<?php
/**
 * Opt-in redirects, 404 monitoring and image metadata for WooCommerce.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

class WC_PSEO_Maintenance {
	const OPTION = 'wc_pseo_maintenance';
	const LOG_OPTION = 'wc_pseo_404_log';
	const PAGE = 'wc-pseo-maintenance';

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wc_pseo_maintenance', array( __CLASS__, 'save' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 9 );
		add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'image_attributes' ), 20, 2 );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'SEO Maintenance', 'woocommerce-product-seo' ), __( 'SEO Maintenance', 'woocommerce-product-seo' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	private static function settings() {
		return (array) get_option( self::OPTION, array() );
	}

	private static function path( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 512 || ! preg_match( '~^/(?!/)[^?#\x00-\x20\x7f]*$~D', $value ) || false !== strpos( $value, chr( 92 ) ) ) {
			return '';
		}

		$decoded = rawurldecode( $value );
		if ( preg_match( '~[?#\x00-\x20\x7f]|(?:^|/)\.{1,2}(?:/|$)~', $decoded ) || false !== strpos( $decoded, chr( 92 ) ) || false !== strpos( $decoded, '//' ) ) {
			return '';
		}

		return $value;
	}

	private static function eligible( $path ) {
		$decoded = rawurldecode( $path );
		return '' !== $path && ! preg_match( '~(?:^|/)(?:wp-admin|wp-json|wp-content|wp-includes|checkout|cart|my-account)(?:/|$)|(?:^|/)\.|\.php(?:/|$)~i', $decoded );
	}

	public static function handle_request() {
		$settings = self::settings();
		if ( empty( $settings['redirects_enabled'] ) && empty( $settings['log_enabled'] ) ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request() || is_feed() || is_preview() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = self::path( explode( '?', $uri, 2 )[0] );
		if ( ! self::eligible( $path ) || false !== strpos( $uri, '?' ) ) {
			return;
		}

		$rule = $settings['redirects'][ $path ] ?? array();
		if ( ! empty( $settings['redirects_enabled'] ) && ! empty( $rule['enabled'] ) && self::eligible( self::path( $rule['target'] ) ) && wp_safe_redirect( $rule['target'], (int) $rule['status'], 'Raff SEO' ) ) {
			exit;
		}

		if ( 'GET' === $method && is_404() && ! empty( $settings['log_enabled'] ) && ! preg_match( '~\.(?:css|js|map|ico|png|webp|jpe?g|svg|woff2?)$~i', $path ) ) {
			$log = self::recent_log();
			$row = $log[ $path ] ?? array( 'hits' => 0 );
			unset( $log[ $path ] );
			$log[ $path ] = array( 'hits' => (int) $row['hits'] + 1, 'seen' => time() );
			update_option( self::LOG_OPTION, array_slice( $log, -250, null, true ), false );
		}
	}

	private static function recent_log() {
		$cutoff = time() - 30 * DAY_IN_SECONDS;
		return array_filter( (array) get_option( self::LOG_OPTION, array() ), static function ( $row ) use ( $cutoff ) {
			return $row['seen'] >= $cutoff;
		} );
	}

	public static function image_attributes( $attributes, $attachment ) {
		if ( ! is_singular( 'product' ) || post_password_required( get_queried_object_id() ) ) {
			return $attributes;
		}

		$settings = self::settings();
		$tokens   = array( '{product}' => get_the_title( get_queried_object_id() ), '{image}' => $attachment->post_title );
		if ( ! empty( $settings['alt_template'] ) && '' === ( $attributes['alt'] ?? '' ) && ! metadata_exists( 'post', $attachment->ID, '_wp_attachment_image_alt' ) && empty( $attributes['role'] ) ) {
			$attributes['alt'] = wp_strip_all_tags( strtr( $settings['alt_template'], $tokens ) );
		}
		if ( ! empty( $settings['title_template'] ) && ! array_key_exists( 'title', $attributes ) ) {
			$attributes['title'] = wp_strip_all_tags( strtr( $settings['title_template'], $tokens ) );
		}
		return $attributes;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage these settings.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PAGE );
		$input = wp_unslash( $_POST );
		$data  = self::settings();
		$rules = $data['redirects'] ?? array();
		$error = false;

		switch ( $input['operation'] ?? '' ) {
			case 'settings':
				foreach ( array( 'redirects_enabled', 'log_enabled' ) as $key ) {
					$data[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
				}
				foreach ( array( 'alt_template', 'title_template' ) as $key ) {
					$data[ $key ] = sanitize_text_field( $input[ $key ] ?? '' );
				}
				break;
			case 'rule':
				$source = self::path( $input['source'] ?? '' );
				$target = self::path( $input['target'] ?? '' );
				$next   = $target;
				$seen   = array( $source => true );
				while ( ! isset( $seen[ $next ] ) && isset( $rules[ $next ] ) ) {
					$seen[ $next ] = true;
					$next = $rules[ $next ]['target'];
				}
				if ( ! self::eligible( $source ) || ! self::eligible( $target ) || isset( $seen[ $next ] ) || ( ! isset( $rules[ $source ] ) && count( $rules ) >= 250 ) ) {
					$error = true;
					break;
				}
				$rules[ $source ] = array( 'target' => $target, 'status' => '302' === ( $input['status'] ?? '' ) ? 302 : 301, 'enabled' => ! empty( $input['enabled'] ) );
				break;
			case 'delete':
				unset( $rules[ self::path( $input['source'] ?? '' ) ] );
				break;
			case 'delete_log':
				$log = self::recent_log();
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

	private static function form( $operation ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wc_pseo_maintenance">';
		echo '<input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		wp_nonce_field( self::PAGE );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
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
		echo '<p>' . esc_html__( 'Image templates apply on product pages. Use {product} or {image}. Leave blank to disable.', 'woocommerce-product-seo' ) . '</p>';
		submit_button();
		echo '</form><h2>' . esc_html__( 'Redirects', 'woocommerce-product-seo' ) . '</h2>';
		echo '<p>' . esc_html__( 'Use exact site paths including any trailing slash. Requests containing a query string are skipped.', 'woocommerce-product-seo' ) . '</p>';
		$rules = $data['redirects'] ?? array();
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
		echo '<p>' . esc_html__( 'Last 30 days, up to 250 paths, newest activity first.', 'woocommerce-product-seo' ) . '</p>';
		$search = sanitize_text_field( wp_unslash( $_GET['path_search'] ?? '' ) );
		$sort   = sanitize_key( wp_unslash( $_GET['sort'] ?? '' ) );
		$log    = array_reverse( self::recent_log(), true );
		if ( 'hits' === $sort ) {
			uasort( $log, static function ( $left, $right ) {
				return $right['hits'] <=> $left['hits'];
			} );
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
