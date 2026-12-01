<?php
/**
 * Capabilities and role mapping.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Declares the four independent capabilities used by the plugin.
 *
 * Installation grants them to the roles that could already perform the same
 * action in v1.2.0, so an upgrade never removes access.
 */
class WC_PSEO_Capabilities {

	/**
	 * Plugin settings (templates and technical SEO toggles).
	 *
	 * @var string
	 */
	const MANAGE_SETTINGS = 'wc_pseo_manage_settings';

	/**
	 * Per-product SEO fields, analysis and link insertion.
	 *
	 * @var string
	 */
	const EDIT_PRODUCT = 'wc_pseo_edit_product_seo';

	/**
	 * Redirects, 404 log and image templates.
	 *
	 * @var string
	 */
	const MANAGE_MAINTENANCE = 'wc_pseo_manage_maintenance';

	/**
	 * Google and AI connections.
	 *
	 * @var string
	 */
	const MANAGE_INTEGRATIONS = 'wc_pseo_manage_integrations';

	/**
	 * Option recording which capability map has been installed.
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'wc_pseo_caps_version';

	/**
	 * Current capability map version.
	 *
	 * @var string
	 */
	const VERSION = '1';

	/**
	 * All capabilities.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array(
			self::MANAGE_SETTINGS,
			self::EDIT_PRODUCT,
			self::MANAGE_MAINTENANCE,
			self::MANAGE_INTEGRATIONS,
		);
	}

	/**
	 * Register hooks. Runs before the modules check their capabilities.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ), 6 );
	}

	/**
	 * Install the capability map once per version.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::VERSION === (string) get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Grant capabilities to the roles that held equivalent access in v1.2.0.
	 *
	 * v1.2.0 used `manage_options` for every admin screen and `edit_post` for
	 * product fields. Mapping by capability (not by role name) preserves that
	 * access for administrators, shop managers and any custom role.
	 *
	 * @return void
	 */
	public static function install() {
		$admin_caps = array( self::MANAGE_SETTINGS, self::MANAGE_MAINTENANCE, self::MANAGE_INTEGRATIONS );
		$roles      = wp_roles();

		foreach ( $roles->role_objects as $role ) {
			foreach ( $admin_caps as $cap ) {
				if ( $role->has_cap( 'manage_options' ) && ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}

			// Anyone who could edit products could save the SEO fields.
			if ( ( $role->has_cap( 'edit_products' ) || $role->has_cap( 'edit_posts' ) ) && ! $role->has_cap( self::EDIT_PRODUCT ) ) {
				$role->add_cap( self::EDIT_PRODUCT );
			}
		}

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * Whether the current user may change plugin settings.
	 *
	 * @return bool
	 */
	public static function can_manage_settings() {
		return current_user_can( self::MANAGE_SETTINGS ) || current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may use the maintenance screens.
	 *
	 * @return bool
	 */
	public static function can_manage_maintenance() {
		return current_user_can( self::MANAGE_MAINTENANCE ) || current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may connect Google or AI services.
	 *
	 * @return bool
	 */
	public static function can_manage_integrations() {
		return current_user_can( self::MANAGE_INTEGRATIONS ) || current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may edit the SEO fields of one product.
	 *
	 * The per-post check is kept so a role-wide capability cannot bypass
	 * WordPress's own edit restrictions (for example another author's draft).
	 *
	 * @param int $post_id Product ID.
	 * @return bool
	 */
	public static function can_edit_product( $post_id ) {
		if ( ! current_user_can( self::EDIT_PRODUCT ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return current_user_can( 'edit_post', (int) $post_id );
	}
}
