<?php
/**
 * Read-only GA4 reporting and optional tracking installation.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the GA4 Admin and Data APIs and prints an opt-in gtag snippet.
 *
 * @see https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport
 */
class WC_PSEO_Analytics {

	/**
	 * Cache lifetime for reports and property lists.
	 *
	 * @var int
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'wp_head', array( __CLASS__, 'render_tag' ), 20 );
	}

	/**
	 * List GA4 properties visible to the connected account.
	 *
	 * @return array
	 */
	public static function properties() {
		$cached = get_transient( 'wc_pseo_ga4_properties' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$body = WC_PSEO_Integrations::google_request( 'GET', 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200' );

		if ( isset( $body['__error'] ) ) {
			return $body;
		}

		$properties = array();

		foreach ( (array) ( $body['accountSummaries'] ?? array() ) as $account ) {
			foreach ( (array) ( $account['propertySummaries'] ?? array() ) as $property ) {
				if ( empty( $property['property'] ) ) {
					continue;
				}

				$properties[] = array(
					'property'    => str_replace( 'properties/', '', (string) $property['property'] ),
					'displayName' => (string) ( $property['displayName'] ?? '' ),
					'account'     => (string) ( $account['displayName'] ?? '' ),
				);
			}
		}

		set_transient( 'wc_pseo_ga4_properties', $properties, self::CACHE_TTL );

		return $properties;
	}

	/**
	 * Sessions, users and key events for a property and date range.
	 *
	 * @param string $property Property ID.
	 * @param string $start    Start date (Y-m-d).
	 * @param string $end      End date (Y-m-d).
	 * @return array
	 */
	public static function report( $property, $start, $end ) {
		$property = preg_replace( '~[^0-9]~', '', (string) $property );

		if ( '' === $property ) {
			return array( '__error' => __( 'Enter a numeric GA4 property ID.', 'woocommerce-product-seo' ) );
		}

		$key    = 'wc_pseo_ga4_' . md5( $property . '|' . $start . '|' . $end );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url  = 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $property ) . ':runReport';
		$body = WC_PSEO_Integrations::google_request(
			'POST',
			$url,
			array(
				'dateRanges' => array(
					array(
						'startDate' => $start,
						'endDate'   => $end,
					),
				),
				'metrics'    => array(
					array( 'name' => 'sessions' ),
					array( 'name' => 'totalUsers' ),
					array( 'name' => 'keyEvents' ),
				),
			)
		);

		if ( isset( $body['__error'] ) ) {
			return $body;
		}

		$values = array( 0, 0, 0 );

		if ( ! empty( $body['rows'][0]['metricValues'] ) ) {
			foreach ( (array) $body['rows'][0]['metricValues'] as $index => $metric ) {
				$values[ $index ] = (int) ( $metric['value'] ?? 0 );
			}
		}

		$report = array(
			'sessions'   => $values[0],
			'users'      => $values[1],
			'key_events' => $values[2],
		);

		set_transient( $key, $report, self::CACHE_TTL );

		return $report;
	}

	/**
	 * Whether analytics consent has been granted.
	 *
	 * Uses the WP Consent API when the site has it. A site without a consent
	 * API can override the default with `wc_pseo_ga4_consent_granted`.
	 *
	 * @return bool
	 */
	public static function consent_granted() {
		if ( function_exists( 'wp_has_consent' ) ) {
			return (bool) wp_has_consent( 'statistics' );
		}

		return (bool) apply_filters( 'wc_pseo_ga4_consent_granted', true );
	}

	/**
	 * Whether another plugin already prints a GA4/gtag tag.
	 *
	 * @return bool
	 */
	public static function duplicate_tag_present() {
		$present = wp_script_is( 'google-gtag', 'registered' )
			|| wp_script_is( 'google-gtag', 'enqueued' )
			|| wp_script_is( 'google-analytics', 'registered' )
			|| wp_script_is( 'google-analytics', 'enqueued' );

		if ( ! $present && isset( $GLOBALS['wp_scripts'] ) && $GLOBALS['wp_scripts'] instanceof WP_Scripts ) {
			foreach ( (array) $GLOBALS['wp_scripts']->registered as $script ) {
				$src = isset( $script->src ) ? (string) $script->src : '';

				if ( false !== strpos( $src, 'googletagmanager.com/gtag/js' ) || false !== strpos( $src, 'google-analytics.com/analytics.js' ) ) {
					$present = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'wc_pseo_ga4_tag_already_present', $present );
	}

	/**
	 * Print the opt-in GA4 tag.
	 *
	 * @return void
	 */
	public static function render_tag() {
		$enabled = '1' === (string) WC_PSEO_Integrations::get( 'ga4_tracking_enabled', 0 );
		$id      = (string) WC_PSEO_Integrations::get( 'ga4_measurement_id', '' );

		if ( ! $enabled || ! preg_match( '~^G-[A-Z0-9]{4,20}$~', $id ) ) {
			return;
		}

		if ( ! self::consent_granted() || self::duplicate_tag_present() || is_admin() ) {
			return;
		}

		?>
		<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo esc_attr( $id ); ?>"></script>
		<script>
			window.dataLayer = window.dataLayer || [];
			function gtag(){dataLayer.push(arguments);}
			gtag('js', new Date());
			gtag('config', <?php echo wp_json_encode( $id ); ?>);
		</script>
		<?php
	}
}
