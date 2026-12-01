<?php
/**
 * Integration settings, Google OAuth and the read-only reports screen.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores connection settings, handles the OAuth handshake and renders the
 * Search Console, GA4 and AI panels.
 */
class WC_PSEO_Integrations {

	/**
	 * Single option holding every integration setting.
	 *
	 * @var string
	 */
	const OPTION = 'wc_pseo_integrations';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE = 'wc-pseo-integrations';

	/**
	 * OAuth state transient prefix.
	 *
	 * @var string
	 */
	const STATE_PREFIX = 'wc_pseo_oauth_state_';

	/**
	 * Google OAuth endpoints.
	 *
	 * @var string
	 */
	const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	/**
	 * Read-only scopes for Search Console and GA4.
	 *
	 * @var string
	 */
	const SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

	/**
	 * Settings that hold secrets and are encrypted at rest.
	 *
	 * @var string[]
	 */
	const SECRET_KEYS = array( 'google_client_secret', 'google_refresh_token', 'google_access_token', 'ai_api_key' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wc_pseo_integrations', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_wc_pseo_google_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_wc_pseo_google_callback', array( __CLASS__, 'callback' ) );
		add_action( 'admin_post_nopriv_wc_pseo_google_callback', array( __CLASS__, 'callback' ) );
		add_action( 'admin_post_wc_pseo_google_disconnect', array( __CLASS__, 'disconnect' ) );
	}

	/**
	 * Add the integrations screen under WooCommerce.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'SEO Integrations', 'woocommerce-product-seo' ),
			__( 'SEO Integrations', 'woocommerce-product-seo' ),
			WC_PSEO_Capabilities::MANAGE_INTEGRATIONS,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'google_client_id'    => '',
			'google_client_secret' => '',
			'google_refresh_token' => '',
			'google_access_token'  => '',
			'google_token_expires' => 0,
			'gsc_site'             => '',
			'ga4_property'         => '',
			'ga4_measurement_id'   => '',
			'ga4_tracking_enabled' => 0,
			'ai_enabled'           => 0,
			'ai_endpoint'          => 'https://api.openai.com/v1/chat/completions',
			'ai_model'             => 'gpt-4o-mini',
			'ai_api_key'           => '',
		);
	}

	/**
	 * All stored settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * One plain setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = '' ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * One decrypted secret.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function secret( $key ) {
		return WC_PSEO_Crypto::decrypt( (string) self::get( $key, '' ) );
	}

	/**
	 * Whether a secret is stored, without revealing it.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function has_secret( $key ) {
		return '' !== self::secret( $key );
	}

	/**
	 * Update one or more settings, encrypting secret keys.
	 *
	 * @param array $values Key => value.
	 * @return void
	 */
	public static function update( $values ) {
		$all = self::all();

		foreach ( $values as $key => $value ) {
			if ( in_array( $key, self::SECRET_KEYS, true ) ) {
				$all[ $key ] = WC_PSEO_Crypto::encrypt( (string) $value );
				continue;
			}

			$all[ $key ] = $value;
		}

		update_option( self::OPTION, $all, false );
	}

	/**
	 * Whether a Google account is connected.
	 *
	 * @return bool
	 */
	public static function google_connected() {
		return self::has_secret( 'google_refresh_token' );
	}

	/**
	 * The redirect URI that must be registered in the Google Cloud console.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=wc_pseo_google_callback' );
	}

	/**
	 * Save the integration form.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! WC_PSEO_Capabilities::can_manage_integrations() ) {
			wp_die( esc_html__( 'You cannot manage integrations.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::PAGE );
		$input  = wp_unslash( $_POST );
		$values = array(
			'google_client_id'     => sanitize_text_field( $input['google_client_id'] ?? '' ),
			'gsc_site'             => sanitize_text_field( $input['gsc_site'] ?? '' ),
			'ga4_property'         => sanitize_text_field( $input['ga4_property'] ?? '' ),
			'ga4_measurement_id'   => strtoupper( sanitize_text_field( $input['ga4_measurement_id'] ?? '' ) ),
			'ga4_tracking_enabled' => empty( $input['ga4_tracking_enabled'] ) ? 0 : 1,
			'ai_enabled'           => empty( $input['ai_enabled'] ) ? 0 : 1,
			'ai_endpoint'          => esc_url_raw( $input['ai_endpoint'] ?? '' ),
			'ai_model'             => sanitize_text_field( $input['ai_model'] ?? '' ),
		);

		// Blank secret fields keep the stored value.
		foreach ( array( 'google_client_secret', 'ai_api_key' ) as $secret ) {
			if ( isset( $input[ $secret ] ) && '' !== trim( (string) $input[ $secret ] ) ) {
				$values[ $secret ] = sanitize_text_field( $input[ $secret ] );
			}
		}

		if ( '' === $values['ai_endpoint'] ) {
			$values['ai_endpoint'] = self::defaults()['ai_endpoint'];
		}

		if ( ! preg_match( '~^G-[A-Z0-9]{4,20}$~', $values['ga4_measurement_id'] ) && '' !== $values['ga4_measurement_id'] ) {
			$values['ga4_measurement_id'] = '';
		}

		self::update( $values );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'result' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Start the Google OAuth handshake.
	 *
	 * @return void
	 */
	public static function connect() {
		if ( ! WC_PSEO_Capabilities::can_manage_integrations() ) {
			wp_die( esc_html__( 'You cannot manage integrations.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'wc_pseo_google_connect' );

		$client_id = (string) self::get( 'google_client_id' );
		$secret    = self::secret( 'google_client_secret' );

		if ( '' === $client_id || '' === $secret ) {
			wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'result' => 'missing_client' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$state = wp_generate_password( 32, false, false );
		set_transient( self::STATE_PREFIX . $state, get_current_user_id(), 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'client_id'     => rawurlencode( $client_id ),
				'redirect_uri'  => rawurlencode( self::redirect_uri() ),
				'response_type' => 'code',
				'scope'         => rawurlencode( self::SCOPES ),
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => rawurlencode( $state ),
			),
			self::AUTH_URL
		);

		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External Google endpoint.
		exit;
	}

	/**
	 * Complete the Google OAuth handshake.
	 *
	 * @return void
	 */
	public static function callback() {
		if ( ! WC_PSEO_Capabilities::can_manage_integrations() ) {
			wp_die( esc_html__( 'You cannot manage integrations.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}

		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$user  = $state ? get_transient( self::STATE_PREFIX . $state ) : false;
		delete_transient( self::STATE_PREFIX . $state );

		if ( ! $state || false === $user || (int) $user !== get_current_user_id() ) {
			self::redirect_result( 'bad_state' );
		}

		if ( isset( $_GET['error'] ) ) {
			self::redirect_result( 'denied' );
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';

		if ( '' === $code ) {
			self::redirect_result( 'no_code' );
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'code'          => $code,
					'client_id'     => (string) self::get( 'google_client_id' ),
					'client_secret' => self::secret( 'google_client_secret' ),
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);

		$body = self::json_body( $response );

		if ( empty( $body['refresh_token'] ) || empty( $body['access_token'] ) ) {
			self::redirect_result( 'token_error' );
		}

		self::update(
			array(
				'google_refresh_token' => (string) $body['refresh_token'],
				'google_access_token'  => (string) $body['access_token'],
				'google_token_expires' => time() + max( 60, (int) ( $body['expires_in'] ?? 3600 ) ) - 60,
			)
		);

		delete_transient( 'wc_pseo_gsc_properties' );
		self::redirect_result( 'connected' );
	}

	/**
	 * Forget the stored Google tokens.
	 *
	 * @return void
	 */
	public static function disconnect() {
		if ( ! WC_PSEO_Capabilities::can_manage_integrations() ) {
			wp_die( esc_html__( 'You cannot manage integrations.', 'woocommerce-product-seo' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'wc_pseo_google_disconnect' );

		self::update(
			array(
				'google_refresh_token' => '',
				'google_access_token'  => '',
				'google_token_expires' => 0,
			)
		);

		delete_transient( 'wc_pseo_gsc_properties' );
		delete_transient( 'wc_pseo_ga4_properties' );

		self::redirect_result( 'disconnected' );
	}

	/**
	 * Redirect back to the screen with a result code.
	 *
	 * @param string $result Result code.
	 * @return void
	 */
	private static function redirect_result( $result ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'result' => $result ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Decode a JSON response body.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @return array
	 */
	public static function json_body( $response ) {
		if ( is_wp_error( $response ) ) {
			return array( '__error' => $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			$body = array();
		}

		if ( $code >= 400 ) {
			$body['__error'] = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : sprintf( 'HTTP %d', $code );
		}

		return $body;
	}

	/**
	 * A valid access token, refreshed when needed.
	 *
	 * @return string Empty on failure.
	 */
	public static function access_token() {
		$token   = self::secret( 'google_access_token' );
		$expires = (int) self::get( 'google_token_expires', 0 );

		if ( '' !== $token && $expires > time() ) {
			return $token;
		}

		$refresh = self::secret( 'google_refresh_token' );

		if ( '' === $refresh ) {
			return '';
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'client_id'     => (string) self::get( 'google_client_id' ),
					'client_secret' => self::secret( 'google_client_secret' ),
					'refresh_token' => $refresh,
					'grant_type'    => 'refresh_token',
				),
			)
		);

		$body = self::json_body( $response );

		if ( empty( $body['access_token'] ) ) {
			return '';
		}

		self::update(
			array(
				'google_access_token'  => (string) $body['access_token'],
				'google_token_expires' => time() + max( 60, (int) ( $body['expires_in'] ?? 3600 ) ) - 60,
			)
		);

		return (string) $body['access_token'];
	}

	/**
	 * Send an authenticated JSON request to a Google API.
	 *
	 * @param string $method HTTP method.
	 * @param string $url    URL.
	 * @param array  $body   JSON body.
	 * @return array
	 */
	public static function google_request( $method, $url, $body = array() ) {
		$token = self::access_token();

		if ( '' === $token ) {
			return array( '__error' => __( 'The Google connection has expired. Reconnect the account.', 'woocommerce-product-seo' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);

		if ( ! empty( $body ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		return self::json_body( wp_remote_request( $url, $args ) );
	}

	/**
	 * Render the integrations screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! WC_PSEO_Capabilities::can_manage_integrations() ) {
			return;
		}

		$data   = self::all();
		$result = isset( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		$errors = array(
			'bad_state'      => __( 'The Google sign-in request expired. Try connecting again.', 'woocommerce-product-seo' ),
			'denied'         => __( 'Google sign-in was cancelled.', 'woocommerce-product-seo' ),
			'no_code'        => __( 'Google did not return an authorization code.', 'woocommerce-product-seo' ),
			'token_error'    => __( 'Google rejected the token exchange. Check the client ID, client secret and redirect URI.', 'woocommerce-product-seo' ),
			'missing_client' => __( 'Enter the Google client ID and client secret before connecting.', 'woocommerce-product-seo' ),
		);

		echo '<div class="wrap"><h1>Raff SEO — ' . esc_html__( 'Integrations', 'woocommerce-product-seo' ) . '</h1>';

		if ( 'saved' === $result ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'woocommerce-product-seo' ) . '</p></div>';
		} elseif ( 'connected' === $result ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Google account connected.', 'woocommerce-product-seo' ) . '</p></div>';
		} elseif ( 'disconnected' === $result ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Google account disconnected and stored tokens removed.', 'woocommerce-product-seo' ) . '</p></div>';
		} elseif ( isset( $errors[ $result ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $errors[ $result ] ) . '</p></div>';
		}

		if ( ! WC_PSEO_Crypto::available() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'This server has no OpenSSL extension, so integration secrets cannot be encrypted at rest. Add the extension before connecting an account.', 'woocommerce-product-seo' ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Reports are read-only. The plugin requests the smallest Google scopes needed (Search Console read-only and Analytics read-only). Credentials and tokens are stored encrypted and are never written to logs or the release ZIP.', 'woocommerce-product-seo' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wc_pseo_integrations">';
		wp_nonce_field( self::PAGE );

		echo '<h2>' . esc_html__( 'Google connection', 'woocommerce-product-seo' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="wc_pseo_google_client_id">' . esc_html__( 'Client ID', 'woocommerce-product-seo' ) . '</label></th><td><input class="regular-text" id="wc_pseo_google_client_id" name="google_client_id" value="' . esc_attr( $data['google_client_id'] ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="wc_pseo_google_client_secret">' . esc_html__( 'Client secret', 'woocommerce-product-seo' ) . '</label></th><td><input class="regular-text" type="password" id="wc_pseo_google_client_secret" name="google_client_secret" value="" autocomplete="new-password" placeholder="' . esc_attr( self::has_secret( 'google_client_secret' ) ? __( 'Stored — leave blank to keep', 'woocommerce-product-seo' ) : '' ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Authorized redirect URI', 'woocommerce-product-seo' ) . '</th><td><code>' . esc_html( self::redirect_uri() ) . '</code><p class="description">' . esc_html__( 'Add this exact URI to the OAuth client in Google Cloud. Enable the Search Console API and the Google Analytics Data API.', 'woocommerce-product-seo' ) . '</p></td></tr>';
		echo '</table>';

		echo '<h2>' . esc_html__( 'Search Console', 'woocommerce-product-seo' ) . '</h2>';
		echo '<p><label for="wc_pseo_gsc_site">' . esc_html__( 'Property', 'woocommerce-product-seo' ) . '</label> <input class="regular-text" id="wc_pseo_gsc_site" name="gsc_site" value="' . esc_attr( $data['gsc_site'] ) . '" placeholder="https://example.com/"></p>';

		echo '<h2>' . esc_html__( 'Google Analytics 4', 'woocommerce-product-seo' ) . '</h2>';
		echo '<p><label for="wc_pseo_ga4_property">' . esc_html__( 'Property ID', 'woocommerce-product-seo' ) . '</label> <input class="regular-text" id="wc_pseo_ga4_property" name="ga4_property" value="' . esc_attr( $data['ga4_property'] ) . '" placeholder="123456789"></p>';
		echo '<p><label for="wc_pseo_ga4_measurement_id">' . esc_html__( 'Measurement ID', 'woocommerce-product-seo' ) . '</label> <input class="regular-text" id="wc_pseo_ga4_measurement_id" name="ga4_measurement_id" value="' . esc_attr( $data['ga4_measurement_id'] ) . '" placeholder="G-XXXXXXXXXX"></p>';
		echo '<p><label><input type="checkbox" name="ga4_tracking_enabled" value="1" ' . checked( ! empty( $data['ga4_tracking_enabled'] ), true, false ) . '> ' . esc_html__( 'Install the GA4 tracking tag (separate feature, disabled by default)', 'woocommerce-product-seo' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Tracking is only printed when no existing gtag/analytics tag is detected and the site consent mechanism grants analytics consent. A site without a consent API can opt in with the wc_pseo_ga4_consent_granted filter.', 'woocommerce-product-seo' ) . '</p>';

		echo '<h2>' . esc_html__( 'AI tools', 'woocommerce-product-seo' ) . '</h2>';
		echo '<p><label><input type="checkbox" name="ai_enabled" value="1" ' . checked( ! empty( $data['ai_enabled'] ), true, false ) . '> ' . esc_html__( 'Enable AI content tools', 'woocommerce-product-seo' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'OpenAI-compatible endpoint', 'woocommerce-product-seo' ) . '<br><input class="large-text" name="ai_endpoint" value="' . esc_attr( $data['ai_endpoint'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Model', 'woocommerce-product-seo' ) . ' <input class="regular-text" name="ai_model" value="' . esc_attr( $data['ai_model'] ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'API key', 'woocommerce-product-seo' ) . ' <input class="regular-text" type="password" name="ai_api_key" value="" autocomplete="new-password" placeholder="' . esc_attr( self::has_secret( 'ai_api_key' ) ? __( 'Stored — leave blank to keep', 'woocommerce-product-seo' ) : '' ) . '"></label></p>';
		echo '<p class="description">' . esc_html__( 'Optional. Product text is sent to the configured provider only when an editor requests a generation. Without a key, the deterministic SEO analysis and internal link suggestions keep working.', 'woocommerce-product-seo' ) . '</p>';

		submit_button( __( 'Save integration settings', 'woocommerce-product-seo' ) );
		echo '</form>';

		echo '<hr>';
		if ( self::google_connected() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="wc_pseo_google_disconnect">';
			wp_nonce_field( 'wc_pseo_google_disconnect' );
			submit_button( __( 'Disconnect Google', 'woocommerce-product-seo' ), 'delete', 'submit', false );
			echo '</form>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="wc_pseo_google_connect">';
			wp_nonce_field( 'wc_pseo_google_connect' );
			submit_button( __( 'Connect Google account', 'woocommerce-product-seo' ), 'primary', 'submit', false );
			echo '</form>';
		}

		self::render_gsc_report();
		self::render_ga4_report();
		echo '</div>';
	}

	/**
	 * Render the Search Console report with date filters.
	 *
	 * @return void
	 */
	private static function render_gsc_report() {
		echo '<h2>' . esc_html__( 'Search Console report', 'woocommerce-product-seo' ) . '</h2>';

		if ( ! self::google_connected() ) {
			echo '<p>' . esc_html__( 'Connect a Google account to load clicks, impressions, CTR and average position.', 'woocommerce-product-seo' ) . '</p>';
			return;
		}

		$site = (string) self::get( 'gsc_site' );

		if ( '' === $site ) {
			$sites = WC_PSEO_Search_Console::properties();

			if ( isset( $sites['__error'] ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $sites['__error'] ) . '</p></div>';
				return;
			}

			echo '<p>' . esc_html__( 'Select a Search Console property in the form above, save, and the report will appear here.', 'woocommerce-product-seo' ) . '</p>';

			if ( ! empty( $sites ) ) {
				echo '<ul>';
				foreach ( $sites as $property ) {
					echo '<li><code>' . esc_html( $property['siteUrl'] ) . '</code> — ' . esc_html( $property['permissionLevel'] ) . '</li>';
				}
				echo '</ul>';
			}

			return;
		}

		list( $start, $end ) = self::date_range( 'gsc' );
		$report             = WC_PSEO_Search_Console::report( $site, $start, $end );

		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<label>' . esc_html__( 'From', 'woocommerce-product-seo' ) . ' <input type="date" name="gsc_start" value="' . esc_attr( $start ) . '"></label> ';
		echo '<label>' . esc_html__( 'To', 'woocommerce-product-seo' ) . ' <input type="date" name="gsc_end" value="' . esc_attr( $end ) . '"></label> ';
		submit_button( __( 'Update report', 'woocommerce-product-seo' ), 'secondary', 'submit', false );
		echo '</form>';

		if ( isset( $report['__error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $report['__error'] ) . '</p></div>';
			return;
		}

		$totals = $report['totals'];
		echo '<table class="widefat striped"><thead><tr><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Average position</th></tr></thead><tbody><tr>';
		echo '<td>' . esc_html( number_format_i18n( $totals['clicks'] ) ) . '</td>';
		echo '<td>' . esc_html( number_format_i18n( $totals['impressions'] ) ) . '</td>';
		echo '<td>' . esc_html( number_format( $totals['ctr'] * 100, 2 ) . '%' ) . '</td>';
		echo '<td>' . esc_html( number_format( $totals['position'], 1 ) ) . '</td>';
		echo '</tr></tbody></table>';

		if ( ! empty( $report['rows'] ) ) {
			echo '<h3>' . esc_html__( 'Top queries', 'woocommerce-product-seo' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th>Query</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Position</th></tr></thead><tbody>';
			foreach ( $report['rows'] as $row ) {
				echo '<tr><td>' . esc_html( $row['keys'][0] ?? '' ) . '</td><td>' . esc_html( number_format_i18n( $row['clicks'] ) ) . '</td><td>' . esc_html( number_format_i18n( $row['impressions'] ) ) . '</td><td>' . esc_html( number_format( $row['ctr'] * 100, 2 ) . '%' ) . '</td><td>' . esc_html( number_format( $row['position'], 1 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<p class="description">' . esc_html( sprintf( __( 'Read-only report for %1$s, %2$s to %3$s. Cached for one hour.', 'woocommerce-product-seo' ), $site, $start, $end ) ) . '</p>';
	}

	/**
	 * Render the GA4 report with date filters.
	 *
	 * @return void
	 */
	private static function render_ga4_report() {
		echo '<h2>' . esc_html__( 'Analytics report', 'woocommerce-product-seo' ) . '</h2>';

		if ( ! self::google_connected() ) {
			echo '<p>' . esc_html__( 'Connect a Google account to load sessions, users and key events.', 'woocommerce-product-seo' ) . '</p>';
			return;
		}

		$property = (string) self::get( 'ga4_property' );

		if ( '' === $property ) {
			$properties = WC_PSEO_Analytics::properties();

			if ( isset( $properties['__error'] ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $properties['__error'] ) . '</p></div>';
				return;
			}

			echo '<p>' . esc_html__( 'Select a GA4 property ID in the form above, save, and the report will appear here.', 'woocommerce-product-seo' ) . '</p>';

			if ( ! empty( $properties ) ) {
				echo '<ul>';
				foreach ( $properties as $item ) {
					echo '<li><code>' . esc_html( $item['property'] ) . '</code> — ' . esc_html( $item['displayName'] ) . '</li>';
				}
				echo '</ul>';
			}

			return;
		}

		list( $start, $end ) = self::date_range( 'ga4' );
		$report             = WC_PSEO_Analytics::report( $property, $start, $end );

		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<label>' . esc_html__( 'From', 'woocommerce-product-seo' ) . ' <input type="date" name="ga4_start" value="' . esc_attr( $start ) . '"></label> ';
		echo '<label>' . esc_html__( 'To', 'woocommerce-product-seo' ) . ' <input type="date" name="ga4_end" value="' . esc_attr( $end ) . '"></label> ';
		submit_button( __( 'Update report', 'woocommerce-product-seo' ), 'secondary', 'submit', false );
		echo '</form>';

		if ( isset( $report['__error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $report['__error'] ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>Sessions</th><th>Users</th><th>Key events</th></tr></thead><tbody><tr>';
		echo '<td>' . esc_html( number_format_i18n( $report['sessions'] ) ) . '</td>';
		echo '<td>' . esc_html( number_format_i18n( $report['users'] ) ) . '</td>';
		echo '<td>' . esc_html( number_format_i18n( $report['key_events'] ) ) . '</td>';
		echo '</tr></tbody></table>';
		echo '<p class="description">' . esc_html( sprintf( __( 'Read-only report for property %1$s, %2$s to %3$s. Cached for one hour.', 'woocommerce-product-seo' ), $property, $start, $end ) ) . '</p>';
	}

	/**
	 * Read and validate a date range from the query string.
	 *
	 * @param string $prefix Parameter prefix, `gsc` or `ga4`.
	 * @return string[] Start and end dates (Y-m-d).
	 */
	private static function date_range( $prefix ) {
		$end   = isset( $_GET[ $prefix . '_end' ] ) ? sanitize_text_field( wp_unslash( $_GET[ $prefix . '_end' ] ) ) : '';
		$start = isset( $_GET[ $prefix . '_start' ] ) ? sanitize_text_field( wp_unslash( $_GET[ $prefix . '_start' ] ) ) : '';

		foreach ( array( 'start', 'end' ) as $name ) {
			$value = 'start' === $name ? $start : $end;

			if ( ! preg_match( '~^\d{4}-\d{2}-\d{2}$~', (string) $value ) || ! strtotime( (string) $value ) ) {
				if ( 'start' === $name ) {
					$start = '';
				} else {
					$end = '';
				}
			}
		}

		$end   = '' !== $end ? $end : gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$start = '' !== $start ? $start : gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS );

		if ( strtotime( $start ) > strtotime( $end ) ) {
			$swap  = $start;
			$start = $end;
			$end   = $swap;
		}

		return array( $start, $end );
	}
}
