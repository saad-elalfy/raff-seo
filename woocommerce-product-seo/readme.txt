=== WooCommerce Product SEO ===
Contributors: independent
Tags: woocommerce, seo, meta description, product
Requires at least: 6.7
Tested up to: 6.8
Requires PHP: 7.4
WC requires at least: 9.0
WC tested up to: 9.9
Stable tag: 1.3.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO title, meta description, structured data, Open Graph, sitemaps, canonicals, robots directives and breadcrumbs for WooCommerce product pages.

== Description ==

This standalone plugin adds an SEO title and a meta description to the
WooCommerce product editor and controls the title, description, Product
structured data and Open Graph tags of single product pages.

* SEO title priority: custom title, product title template, WordPress document title.
* Description priority: custom description, product short description, product
  description template (160 characters), full product description (156 characters).
* Variables: %title%, %sep%, %sitename%, %page% in titles; %excerpt% in descriptions.
* Custom values are stored in independent post meta keys (`_wc_pseo_title`,
  `_wc_pseo_description`) and are never truncated.
* An empty meta description is not printed at all.
* Clearing a field deletes only that field's meta row and restores its fallback.
* Product structured data extends WooCommerce's existing single Product entity
  with an existing brand value when one is stored, omits a post-ID SKU fallback,
  and hides the description on password-protected products. GTIN and ratings are
  added by WooCommerce only when valid catalog values exist.
* Open Graph tags (`og:title`, `og:description`, `og:image`, `og:url`,
  `og:type`) are printed on single product pages only. Empty values are omitted,
  and generated descriptions never expose protected product content.
* Optional XML sitemaps: a sitemap index at `/sitemap_index.xml` with product,
  product-category, page and post sitemaps, a per-type toggle and automatic
  exclusion of hidden, password-protected and noindex products. Off by default.
* Optional canonical override: one canonical tag per product through
  WordPress's own tag; variations point at the parent product. Off by default.
* Optional robots controls: per-product noindex/nofollow fields plus defaults
  for out-of-stock, hidden and password-protected products, merged into
  WordPress's single robots tag. Off by default.
* Optional product breadcrumbs: a block and the `[wc_pseo_breadcrumbs]`
  shortcode, built from WooCommerce breadcrumb data with configurable separator
  and home label. Off by default.

Product archives, categories, cart and checkout pages are not modified. The
new site-wide modules are opt-in, so upgrading from 1.0.0 or 1.1.0 preserves
existing behavior and saved data.

== Installation ==

1. Upload the `woocommerce-product-seo` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Edit a product to set its SEO title and meta description.
4. Configure the product templates under Settings > WooCommerce Product SEO.

== Frequently Asked Questions ==

= Does this replace Rank Math or Yoast? =

No. It is an independent implementation and uses its own metadata keys. Do not
run it alongside another plugin that also outputs a product title or meta
description unless you intend one of them to win.

= What happens when both the custom value and the template are empty? =

The WordPress document title is used unchanged, and the meta description falls
back to the product short description, then the full product description.

== Credits ==

Developed by ElFounder. Available on Yallashare.com.

== Changelog ==

= 1.2.0 =
* Add opt-in XML sitemaps with a sitemap index, per-content-type toggles and
  exclusion of hidden, password-protected and noindex products.
* Add opt-in canonical override field with support for variable products
  canonicalizing to the parent.
* Add opt-in per-product robots directives and out-of-stock, hidden and
  password-protected defaults through `wp_robots`.
* Add opt-in product breadcrumbs via block and shortcode.
* Add repeat-safe upgrades from 1.0.0 and 1.1.0 that preserve saved settings
  and keep every new module disabled until enabled explicitly.

= 1.1.0 =
* Add Product structured data: extend WooCommerce's authoritative Product
  entity with an existing brand value; omit the post-ID SKU fallback; hide
  protected descriptions. GTIN and aggregate ratings stay conditional on valid
  WooCommerce catalog data.
* Add product Open Graph tags: og:title, og:description, og:image, og:url and
  og:type, scoped to single product pages and omitted when empty.
* Title and meta description behavior, metadata keys and settings are unchanged.

= 1.0.0 =
* Initial release: product SEO title and meta description.
