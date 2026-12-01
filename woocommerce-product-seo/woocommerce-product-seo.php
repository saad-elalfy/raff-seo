<?php
/**
 * Plugin Name:       WooCommerce Product SEO
 * Plugin URI:        https://yallashare.com/
 * Description:       SEO title, meta description, structured data, Open Graph, sitemaps, canonicals, robots directives, breadcrumbs, redirects, 404 monitoring, SEO analysis, internal links, Search Console and GA4 reports for WooCommerce product pages.
 * Version:           1.3.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * WC requires at least: 9.0
 * Author:            ElFounder
 * Author URI:        https://elfounder.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woocommerce-product-seo
 * Domain Path:       /languages
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

define( 'WC_PSEO_VERSION', '1.3.0' );
define( 'WC_PSEO_FILE', __FILE__ );
define( 'WC_PSEO_PATH', plugin_dir_path( __FILE__ ) );

require_once WC_PSEO_PATH . 'includes/class-wc-pseo-replacer.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-options.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-metabox.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-frontend.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-structured-data.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-open-graph.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-canonical.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-robots.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-sitemap.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-breadcrumbs.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-upgrade.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-capabilities.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-crypto.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-maintenance.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-analysis.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-links.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-integrations.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-search-console.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-analytics.php';
require_once WC_PSEO_PATH . 'includes/class-wc-pseo-ai.php';

// The upgrade must read the stored settings before the modules do.
WC_PSEO_Upgrade::hooks();
WC_PSEO_Capabilities::hooks();

register_activation_hook( __FILE__, array( 'WC_PSEO_Upgrade', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WC_PSEO_Upgrade', 'deactivate' ) );

/**
 * Start the plugin once all active plugins are loaded, so WooCommerce has
 * registered the `product` post type before the metabox is added.
 *
 * @return void
 */
function wc_pseo_init() {
	WC_PSEO_Options::hooks();

	if ( is_admin() ) {
		WC_PSEO_Metabox::hooks();
	}

	WC_PSEO_Frontend::hooks();
	WC_PSEO_Structured_Data::hooks();
	WC_PSEO_Open_Graph::hooks();
	WC_PSEO_Canonical::hooks();
	WC_PSEO_Robots::hooks();
	WC_PSEO_Sitemap::hooks();
	WC_PSEO_Breadcrumbs::hooks();
	WC_PSEO_Maintenance::hooks();
	WC_PSEO_Analysis::hooks();
	WC_PSEO_Links::hooks();
	WC_PSEO_Integrations::hooks();
	WC_PSEO_Analytics::hooks();
	WC_PSEO_AI::hooks();
}
add_action( 'plugins_loaded', 'wc_pseo_init' );
