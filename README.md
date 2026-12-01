# Raff SEO — WooCommerce Product SEO

SEO title, meta description, structured data, Open Graph, sitemaps, canonicals,
robots directives and breadcrumbs for WooCommerce product pages.

Developed by ElFounder. Available on Yallashare.com.

## Requirements

- WordPress 6.7 or newer
- WooCommerce 9.0 or newer
- PHP 7.4 or newer

## Installation

### From the release ZIP

1. Download `woocommerce-product-seo-1.3.0.zip` from the
   [v1.3.0 release](https://github.com/saad-elalfy/raff-seo/releases/tag/v1.3.0).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**.
3. Choose the ZIP, click **Install Now**, then **Activate**.
4. Edit a product to set its SEO title and meta description.
5. Configure the templates under **Settings → WooCommerce Product SEO**.

### From this repository

Copy the `woocommerce-product-seo` folder into `wp-content/plugins/` and
activate **WooCommerce Product SEO** from the Plugins screen.

## Features

- **SEO title and meta description** with `%title%`, `%sep%`, `%sitename%`,
  `%page%` and `%excerpt%` variables; custom values are never truncated.
- **Product structured data** that extends WooCommerce's existing Product
  entity with an existing brand value, omits the post-ID SKU fallback and hides
  descriptions on password-protected products.
- **Open Graph tags** (`og:title`, `og:description`, `og:image`, `og:url`,
  `og:type`) on single product pages only.
- **XML sitemaps** at `/sitemap_index.xml` with product, product-category, page
  and post sitemaps, per-type toggles and exclusion of hidden,
  password-protected and noindex products. Off by default.
- **Canonical URLs** with one tag per product; variable products canonicalize to
  the parent. Off by default.
- **Robots directives** with per-product noindex/nofollow fields and defaults
  for out-of-stock, hidden and password-protected products. Off by default.
- **Product breadcrumbs** via a block and the `[wc_pseo_breadcrumbs]`
  shortcode, configurable separator and home label. Off by default.

Product archives, categories, cart and checkout pages are not modified. New
site-wide modules are opt-in, so upgrading from 1.0.0 or 1.1.0 preserves
existing behavior and saved data.

## License

GPL-2.0-or-later. See <https://www.gnu.org/licenses/gpl-2.0.html>.
