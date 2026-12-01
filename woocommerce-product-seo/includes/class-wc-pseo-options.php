<?php
/**
 * Settings screen for the product SEO templates.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the plugin settings.
 */
class WC_PSEO_Options {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE = 'wc-product-seo';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'update_option_' . WC_PSEO_Replacer::OPTION, array( __CLASS__, 'on_settings_updated' ), 10, 2 );
	}

	/**
	 * Toggle keys stored as `1` or `0`.
	 *
	 * @return string[]
	 */
	private static function boolean_keys() {
		return array(
			'sitemap_enabled',
			'sitemap_products',
			'sitemap_product_categories',
			'sitemap_pages',
			'sitemap_posts',
			'canonical_enabled',
			'robots_enabled',
			'robots_default_outofstock',
			'robots_default_hidden',
			'robots_default_protected',
			'breadcrumbs_enabled',
		);
	}

	/**
	 * Refresh rewrite rules when the sitemap module is switched on or off.
	 *
	 * @param mixed $old_value Previous settings array.
	 * @param mixed $value     New settings array.
	 * @return void
	 */
	public static function on_settings_updated( $old_value, $value ) {
		$old = is_array( $old_value ) ? ( $old_value['sitemap_enabled'] ?? '0' ) : '0';
		$new = is_array( $value ) ? ( $value['sitemap_enabled'] ?? '0' ) : '0';

		if ( $old !== $new ) {
			// The settings screen runs after `init`, so the new rule must be
			// flushed on the next request, once it has been registered.
			update_option( WC_PSEO_Replacer::FLUSH_OPTION, '1' );
		}
	}

	/**
	 * Add the settings page under Settings.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'WooCommerce Product SEO', 'woocommerce-product-seo' ),
			__( 'WooCommerce Product SEO', 'woocommerce-product-seo' ),
			WC_PSEO_Capabilities::MANAGE_SETTINGS,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register the option and its sanitizer.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			'wc_pseo_settings_group',
			WC_PSEO_Replacer::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => WC_PSEO_Replacer::defaults(),
			)
		);
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * Empty values are allowed on purpose: an empty description template is
	 * what enables the 156-character fallback to the full product description.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string, string>
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = WC_PSEO_Replacer::defaults();
		$booleans = self::boolean_keys();
		$clean    = array();

		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, $booleans, true ) ) {
				$clean[ $key ] = isset( $input[ $key ] ) && '1' === (string) $input[ $key ] ? '1' : '0';
				continue;
			}

			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] )
				? sanitize_text_field( wp_unslash( (string) $input[ $key ] ) )
				: $default;

			$clean[ $key ] = $value;
		}

		// The separators are short, single-line tokens.
		$clean['title_separator']        = trim( mb_substr( $clean['title_separator'], 0, 10 ) );
		$clean['breadcrumbs_separator']  = trim( mb_substr( $clean['breadcrumbs_separator'], 0, 10 ) );
		$clean['breadcrumbs_home_label'] = trim( mb_substr( $clean['breadcrumbs_home_label'], 0, 60 ) );

		return $clean;
	}

	/**
	 * Render one checkbox row in the settings table.
	 *
	 * @param array<string, string> $settings Current settings.
	 * @param string                $key      Setting key.
	 * @param string                $label    Field label.
	 * @param string                $help     Description text.
	 * @return void
	 */
	private static function checkbox_row( $settings, $key, $label, $help ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label for="wc_pseo_<?php echo esc_attr( $key ); ?>">
					<input type="checkbox" id="wc_pseo_<?php echo esc_attr( $key ); ?>"
						name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]"
						value="1" <?php checked( '1', $settings[ $key ] ); ?> />
					<?php echo esc_html( $help ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! WC_PSEO_Capabilities::can_manage_settings() ) {
			return;
		}

		$settings = WC_PSEO_Replacer::get_settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WooCommerce Product SEO', 'woocommerce-product-seo' ); ?></h1>
			<p><?php esc_html_e( 'These templates apply to individual product pages only. A custom SEO title or meta description saved on a product always wins over its template.', 'woocommerce-product-seo' ); ?></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'wc_pseo_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="wc_pseo_title_separator"><?php esc_html_e( 'Title separator', 'woocommerce-product-seo' ); ?></label>
						</th>
						<td>
							<input type="text" class="regular-text" id="wc_pseo_title_separator"
								name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[title_separator]"
								value="<?php echo esc_attr( $settings['title_separator'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used by the %sep% variable.', 'woocommerce-product-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wc_pseo_title_template"><?php esc_html_e( 'Product title template', 'woocommerce-product-seo' ); ?></label>
						</th>
						<td>
							<input type="text" class="large-text" id="wc_pseo_title_template"
								name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[product_title_template]"
								value="<?php echo esc_attr( $settings['product_title_template'] ); ?>" />
							<p class="description">
								<?php esc_html_e( 'Variables: %title%, %sep%, %sitename%, %page%. Leave empty to use the WordPress document title.', 'woocommerce-product-seo' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wc_pseo_description_template"><?php esc_html_e( 'Product description template', 'woocommerce-product-seo' ); ?></label>
						</th>
						<td>
							<input type="text" class="large-text" id="wc_pseo_description_template"
								name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[product_description_template]"
								value="<?php echo esc_attr( $settings['product_description_template'] ); ?>" />
							<p class="description">
								<?php esc_html_e( 'Variables: %excerpt% (short description, otherwise the product description), %title%, %sep%, %sitename%, %page%. The result is trimmed at a word boundary within 160 characters. Leave empty to fall back to the full product description within 156 characters.', 'woocommerce-product-seo' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'XML sitemaps', 'woocommerce-product-seo' ); ?></h2>
				<p><?php esc_html_e( 'Off by default. When enabled, a sitemap index is served at /sitemap_index.xml with one sitemap per selected content type. Hidden, password-protected and noindex products are excluded.', 'woocommerce-product-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					self::checkbox_row( $settings, 'sitemap_enabled', __( 'Enable XML sitemaps', 'woocommerce-product-seo' ), __( 'Serve /sitemap_index.xml and the per-type sitemaps.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'sitemap_products', __( 'Products', 'woocommerce-product-seo' ), __( 'Include the product sitemap.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'sitemap_product_categories', __( 'Product categories', 'woocommerce-product-seo' ), __( 'Include the product category sitemap.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'sitemap_pages', __( 'Pages', 'woocommerce-product-seo' ), __( 'Include the page sitemap.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'sitemap_posts', __( 'Posts', 'woocommerce-product-seo' ), __( 'Include the post sitemap.', 'woocommerce-product-seo' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Canonical URLs', 'woocommerce-product-seo' ); ?></h2>
				<p><?php esc_html_e( 'Off by default. WordPress already prints one canonical tag for each product. Enable this to add the canonical override field to the product editor; the product permalink stays the default.', 'woocommerce-product-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( $settings, 'canonical_enabled', __( 'Product canonical override', 'woocommerce-product-seo' ), __( 'Allow a per-product canonical URL override.', 'woocommerce-product-seo' ) ); ?>
				</table>

				<h2><?php esc_html_e( 'Robots directives', 'woocommerce-product-seo' ); ?></h2>
				<p><?php esc_html_e( 'Off by default. Directives are merged into WordPress\'s existing robots tag and printed once.', 'woocommerce-product-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					self::checkbox_row( $settings, 'robots_enabled', __( 'Enable product robots controls', 'woocommerce-product-seo' ), __( 'Add noindex and nofollow fields to the product editor.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'robots_default_outofstock', __( 'Noindex out-of-stock products', 'woocommerce-product-seo' ), __( 'Apply noindex by default when a product is out of stock.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'robots_default_hidden', __( 'Noindex hidden products', 'woocommerce-product-seo' ), __( 'Apply noindex by default when catalog visibility is hidden.', 'woocommerce-product-seo' ) );
					self::checkbox_row( $settings, 'robots_default_protected', __( 'Noindex password-protected products', 'woocommerce-product-seo' ), __( 'Apply noindex by default when the product is password-protected.', 'woocommerce-product-seo' ) );
					?>
				</table>

				<h2><?php esc_html_e( 'Breadcrumbs', 'woocommerce-product-seo' ); ?></h2>
				<p><?php esc_html_e( 'Off by default. Enable the module, then place the breadcrumb block or the [wc_pseo_breadcrumbs] shortcode where the trail should appear. The trail reuses WooCommerce breadcrumb data and is only rendered on single product pages.', 'woocommerce-product-seo' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::checkbox_row( $settings, 'breadcrumbs_enabled', __( 'Enable product breadcrumbs', 'woocommerce-product-seo' ), __( 'Enable the breadcrumb shortcode and block.', 'woocommerce-product-seo' ) ); ?>
					<tr>
						<th scope="row">
							<label for="wc_pseo_breadcrumbs_separator"><?php esc_html_e( 'Separator', 'woocommerce-product-seo' ); ?></label>
						</th>
						<td>
							<input type="text" class="small-text" id="wc_pseo_breadcrumbs_separator"
								name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[breadcrumbs_separator]"
								value="<?php echo esc_attr( $settings['breadcrumbs_separator'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wc_pseo_breadcrumbs_home_label"><?php esc_html_e( 'Home label', 'woocommerce-product-seo' ); ?></label>
						</th>
						<td>
							<input type="text" class="regular-text" id="wc_pseo_breadcrumbs_home_label"
								name="<?php echo esc_attr( WC_PSEO_Replacer::OPTION ); ?>[breadcrumbs_home_label]"
								value="<?php echo esc_attr( $settings['breadcrumbs_home_label'] ); ?>" />
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
