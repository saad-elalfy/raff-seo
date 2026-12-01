<?php
/**
 * Shared helpers: metadata keys, settings, replacement variables, truncation.
 *
 * @package WooCommerce_Product_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helper collection.
 */
class WC_PSEO_Replacer {

	/**
	 * Plugin-specific post meta key for the SEO title.
	 *
	 * @var string
	 */
	const META_TITLE = '_wc_pseo_title';

	/**
	 * Plugin-specific post meta key for the meta description.
	 *
	 * @var string
	 */
	const META_DESC = '_wc_pseo_description';

	/**
	 * Single option that stores the product templates.
	 *
	 * @var string
	 */
	const OPTION = 'wc_pseo_settings';

	/**
	 * Post type handled by this release.
	 *
	 * @var string
	 */
	const POST_TYPE = 'product';

	/**
	 * Option holding the installed plugin version.
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'wc_pseo_version';

	/**
	 * Flag requesting a rewrite flush on the next init.
	 *
	 * @var string
	 */
	const FLUSH_OPTION = 'wc_pseo_flush_rewrites';

	/**
	 * Plugin-specific post meta key for the canonical override.
	 *
	 * @var string
	 */
	const META_CANONICAL = '_wc_pseo_canonical';

	/**
	 * Plugin-specific post meta key for the noindex directive.
	 *
	 * @var string
	 */
	const META_NOINDEX = '_wc_pseo_noindex';

	/**
	 * Plugin-specific post meta key for the nofollow directive.
	 *
	 * @var string
	 */
	const META_NOFOLLOW = '_wc_pseo_nofollow';

	/**
	 * Plugin-specific post meta key for the focus keyword used by the
	 * read-only analysis panel.
	 *
	 * @var string
	 */
	const META_FOCUS_KEYWORD = '_wc_pseo_focus_keyword';

	/**
	 * Maximum length of a description built from the product description
	 * template. Kept in sync with the observed baseline.
	 *
	 * @var int
	 */
	const TEMPLATE_DESC_LIMIT = 160;

	/**
	 * Maximum length of a description built from the full product description.
	 *
	 * @var int
	 */
	const FULL_DESC_LIMIT = 156;

	/**
	 * Default settings.
	 *
	 * Rank Math's installer writes `%title% %sep% %sitename%` while its
	 * settings screen displays `%title% %page% %sep% %sitename%`. Both render
	 * identically on a single product because `%page%` is empty there; this
	 * plugin uses the installer value.
	 *
	 * @return array<string, string>
	 */
	public static function defaults() {
		return array(
			'title_separator'              => '-',
			'product_title_template'       => '%title% %sep% %sitename%',
			'product_description_template' => '%excerpt%',

			// Technical SEO modules. Every new site-wide behavior is off on
			// upgrade so existing installs opt in explicitly.
			'sitemap_enabled'              => '0',
			'sitemap_products'             => '1',
			'sitemap_product_categories'   => '1',
			'sitemap_pages'                => '1',
			'sitemap_posts'                => '1',
			'canonical_enabled'            => '0',
			'robots_enabled'               => '0',
			'robots_default_outofstock'    => '0',
			'robots_default_hidden'        => '1',
			'robots_default_protected'     => '1',
			'breadcrumbs_enabled'          => '0',
			'breadcrumbs_separator'        => '/',
			'breadcrumbs_home_label'       => 'Home',
		);
	}

	/**
	 * Return all settings merged with defaults.
	 *
	 * @return array<string, string>
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Return a single setting as a string.
	 *
	 * @param string $key     Setting key.
	 * @param string $default Fallback when the key is missing.
	 * @return string
	 */
	public static function get_setting( $key, $default = '' ) {
		$settings = self::get_settings();

		return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] )
			? (string) $settings[ $key ]
			: $default;
	}

	/**
	 * Whether a settings checkbox is enabled.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function is_enabled( $key ) {
		return '1' === self::get_setting( $key, '0' );
	}

	/**
	 * Whether the current request is for a single, non-protected product.
	 *
	 * @param WP_Post $post Product post object.
	 * @return bool
	 */
	public static function is_protected( $post ) {
		return '' !== (string) $post->post_password && post_password_required( $post );
	}

	/**
	 * Replace the supported variables in a value.
	 *
	 * Values are replaced before any HTML stripping so the stored value stays
	 * raw, exactly like the observed baseline.
	 *
	 * @param string  $text Text containing variables.
	 * @param WP_Post $post Product post object.
	 * @return string
	 */
	public static function replace_vars( $text, $post ) {
		$text = (string) $text;

		$replacements = array(
			'%title%'    => get_the_title( $post ),
			'%sep%'      => self::get_setting( 'title_separator', '-' ),
			'%sitename%' => get_bloginfo( 'name', 'display' ),
			'%page%'     => '',
			'%excerpt%'  => self::get_excerpt_source( $post ),
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $text );
	}

	/**
	 * Value used by `%excerpt%`: the product short description when present,
	 * otherwise the product description. Protected products expose neither.
	 *
	 * @param WP_Post $post Product post object.
	 * @return string
	 */
	public static function get_excerpt_source( $post ) {
		if ( self::is_protected( $post ) ) {
			return '';
		}

		$short = (string) $post->post_excerpt;

		if ( '' !== trim( wp_strip_all_tags( $short ) ) ) {
			return $short;
		}

		return (string) $post->post_content;
	}

	/**
	 * Normalize a value for a single-line HTML attribute or title element.
	 *
	 * @param string $text Text to normalize.
	 * @return string
	 */
	public static function normalize_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = stripslashes( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( (string) $text );
	}

	/**
	 * Truncate text to a maximum length at the last word boundary.
	 *
	 * Mirrors the observed baseline: take the first `$length` characters, drop
	 * a partially cut HTML entity, then cut back to the last space. The result
	 * is never longer than `$length` and has no appended ellipsis.
	 *
	 * @param string $text   Text to truncate.
	 * @param int    $length Maximum length in characters.
	 * @return string
	 */
	public static function truncate( $text, $length ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );

		if ( '' === $text || mb_strlen( $text ) <= $length ) {
			return $text;
		}

		$cut = mb_substr( $text, 0, $length );

		// Do not leave half of an HTML entity at the end.
		$cut = preg_replace( '/&[^;\s]{0,6}$/u', '', $cut );

		$space = mb_strrpos( $cut, ' ' );

		if ( false !== $space && $space > 0 ) {
			$cut = mb_substr( $cut, 0, $space );
		}

		return trim( $cut );
	}
}
