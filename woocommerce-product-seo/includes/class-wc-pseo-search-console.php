<?php
/**
 * Read-only Google Search Console reporting.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the Search Console API used by the integrations screen.
 *
 * @see https://developers.google.com/webmaster-tools/v1/searchanalytics/query
 */
class WC_PSEO_Search_Console {

	/**
	 * Sites list endpoint.
	 *
	 * @var string
	 */
	const SITES_URL = 'https://www.googleapis.com/webmasters/v3/sites';

	/**
	 * Cache lifetime for reports and property lists.
	 *
	 * @var int
	 */
	const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * List the properties the connected account can read.
	 *
	 * @return array
	 */
	public static function properties() {
		$cached = get_transient( 'wc_pseo_gsc_properties' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$body = WC_PSEO_Integrations::google_request( 'GET', self::SITES_URL );

		if ( isset( $body['__error'] ) ) {
			return $body;
		}

		$sites = array();

		foreach ( (array) ( $body['siteEntry'] ?? array() ) as $entry ) {
			if ( empty( $entry['siteUrl'] ) ) {
				continue;
			}

			$sites[] = array(
				'siteUrl'         => (string) $entry['siteUrl'],
				'permissionLevel' => (string) ( $entry['permissionLevel'] ?? '' ),
			);
		}

		set_transient( 'wc_pseo_gsc_properties', $sites, self::CACHE_TTL );

		return $sites;
	}

	/**
	 * Query totals plus the top queries for a property and date range.
	 *
	 * @param string $site  Property URL, exactly as shown in Search Console.
	 * @param string $start Start date (Y-m-d).
	 * @param string $end   End date (Y-m-d).
	 * @return array
	 */
	public static function report( $site, $start, $end ) {
		$key    = 'wc_pseo_gsc_' . md5( $site . '|' . $start . '|' . $end );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url  = sprintf( 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query', rawurlencode( $site ) );
		$body = WC_PSEO_Integrations::google_request(
			'POST',
			$url,
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'query' ),
				'rowLimit'   => 20,
			)
		);

		if ( isset( $body['__error'] ) ) {
			return $body;
		}

		$rows = array();

		foreach ( (array) ( $body['rows'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$rows[] = array(
				'keys'        => array_map( 'strval', (array) ( $row['keys'] ?? array() ) ),
				'clicks'      => (float) ( $row['clicks'] ?? 0 ),
				'impressions' => (float) ( $row['impressions'] ?? 0 ),
				'ctr'         => (float) ( $row['ctr'] ?? 0 ),
				'position'    => (float) ( $row['position'] ?? 0 ),
			);
		}

		$clicks      = array_sum( array_column( $rows, 'clicks' ) );
		$impressions = array_sum( array_column( $rows, 'impressions' ) );
		$position    = 0.0;

		foreach ( $rows as $row ) {
			$position += $row['position'] * $row['impressions'];
		}

		$report = array(
			'totals' => array(
				'clicks'      => $clicks,
				'impressions' => $impressions,
				'ctr'         => $impressions > 0 ? $clicks / $impressions : 0.0,
				'position'    => $impressions > 0 ? $position / $impressions : 0.0,
			),
			'rows'   => $rows,
		);

		set_transient( $key, $report, self::CACHE_TTL );

		return $report;
	}
}
