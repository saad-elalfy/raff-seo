<?php
/**
 * Versioned upgrade routine.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds new setting keys without touching values a site already saved.
 */
class WC_PSEO_Upgrade {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		// Run before the modules read their settings.
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 5 );
	}

	/**
	 * Upgrade only when the stored version differs from the running version.
	 *
	 * Runs on every request, so a repeated upgrade is a no-op and can never
	 * overwrite settings saved on a previous run.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = get_option( WC_PSEO_Replacer::VERSION_OPTION, '' );

		if ( WC_PSEO_VERSION === $stored ) {
			return;
		}

		self::upgrade();
	}

	/**
	 * First activation: store defaults and refresh rewrite rules.
	 *
	 * @return void
	 */
	public static function activate() {
		self::upgrade();
	}

	/**
	 * Remove the plugin's rewrite rules when it is deactivated.
	 *
	 * @return void
	 */
	public static function deactivate() {
		delete_option( WC_PSEO_Replacer::FLUSH_OPTION );
		flush_rewrite_rules( false );
	}

	/**
	 * Merge defaults into the stored settings.
	 *
	 * Existing keys, including the three v1.0.0 template keys, are preserved.
	 * New modules keep their disabled defaults, so upgrading never silently
	 * turns on indexing, redirect, attachment or tracking behavior.
	 *
	 * @return void
	 */
	private static function upgrade() {
		$stored = get_option( WC_PSEO_Replacer::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		update_option( WC_PSEO_Replacer::OPTION, wp_parse_args( $stored, WC_PSEO_Replacer::defaults() ) );
		update_option( WC_PSEO_Replacer::VERSION_OPTION, WC_PSEO_VERSION );

		self::flush_rewrites();
	}

	/**
	 * Request a rewrite flush on the next `init`.
	 *
	 * The upgrade can run before WooCommerce registers the product post type
	 * and before the sitemap rules are added, and activation runs after
	 * `init`. Flagging the flush lets the next request regenerate a complete
	 * rule set after every post type and taxonomy is available.
	 *
	 * @return void
	 */
	private static function flush_rewrites() {
		update_option( WC_PSEO_Replacer::FLUSH_OPTION, '1' );
	}
}
