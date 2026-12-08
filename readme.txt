=== GeoScale – Programmatic SEO Engine ===
Contributors: romosamatya
Requires at least: 5.8
Tested up to: 7.1
Stable tag: 1.2.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate thousands of geo-targeted landing pages from a CSV upload — without creating physical posts in your WordPress database.

== Description ==

GeoScale is a programmatic SEO engine designed for WordPress. Instead of creating thousands of physical posts (which slows down your database), GeoScale uses virtual routing to intercept URLs and render dynamic content on the fly.

Simply upload a CSV with your location data, configure a master template, and GeoScale will instantly generate virtual landing pages with dynamic metadata, structured schema, and XML sitemap indexing.

Key capabilities include:

* **Zero Database Bloat**: Virtual URL routing serves dynamic pages directly without inserting rows into `wp_posts`.
* **Full On-Page SEO**: Dynamic document `<title>`, `<meta name="description">`, self-referencing canonical URLs, OpenGraph & Twitter Cards, plus automatic compatibility filters for Yoast SEO, Rank Math, and All in One SEO.
* **Native XML Sitemaps**: Automatically registers `/wp-sitemap-geoscale-1.xml` with WordPress Core Sitemaps so search engines discover every active route.
* **Dynamic Schema.org JSON-LD**: Outputs `LocalBusiness`, `Service`, or `WebPage` structured data populated from your CSV fields.
* **Gutenberg & Shortcode Support**: Use `[geoscale field="city_name" format="ucwords"]` or `{city_name}` placeholders directly inside Gutenberg blocks and headings.
* **Internal Linking Mesh & Nearby Locations**: Build automated cross-linking hubs with `[geoscale_links]` and proximity-sorted nearby city grids with `[geoscale_nearby]` (using Haversine distance when `lat`/`lng` are supplied or same-state fallback).
* **Breadcrumbs & BreadcrumbList Schema**: Render accessible breadcrumbs with `[geoscale_breadcrumbs]` alongside automatic `BreadcrumbList` JSON-LD structured data.
* **Configurable URL Base**: Customize your route prefix (such as `/locations/`, `/services/`, `/areas/`, or `/city/`) directly from the Settings & SEO tab.

== Source Code ==

The full source code for this plugin, including all build tools and scripts, is publicly available at:
https://github.com/romosamatya/geoscale-seo-engine

The React-based admin UI is built using @wordpress/scripts. To regenerate the compiled assets, run `npm install` then `npm run build` from the plugin root.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/geoscale-programmatic-seo-engine` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Click on the "GeoScale" menu item in the WordPress admin sidebar.

== Frequently Asked Questions ==

= Does this create physical pages in WordPress? =
No. GeoScale intercepts URLs dynamically, rendering the page on the fly without writing thousands of posts to the `wp_posts` table.

= Are generated pages included in my XML sitemap? =
Yes. When enabled in Settings & SEO, GeoScale hooks into WordPress core sitemaps and exposes active routes at `/wp-sitemap-geoscale-1.xml`.

= Does it work with Yoast SEO, Rank Math, or Gutenberg blocks? =
Yes. GeoScale filters titles, meta descriptions, canonical URLs, and OpenGraph tags for Yoast SEO, Rank Math, and All in One SEO, and supports `{field_name}` placeholders inside Gutenberg blocks.

= How can I internally link my programmatic location pages together? =
Use `[geoscale_links]`, `[geoscale_nearby]`, and `[geoscale_breadcrumbs]` in your master template. If your CSV includes `lat` and `lng` columns, `[geoscale_nearby]` automatically calculates exact geographic proximity; otherwise it matches neighboring pages by state or region.

== Changelog ==

= 1.2.0 =
* Added Internal Linking & Nearby Locations engine (`[geoscale_links]` and `[geoscale_nearby]`) with deterministic SEO-stable crawl ordering and responsive grid, list, and pill layouts.
* Added Haversine geographic proximity matching with automatic same-state/region fallback when coordinates are absent.
* Added semantic `[geoscale_breadcrumbs]` navigation shortcode and automatic `BreadcrumbList` JSON-LD structured data.
* Added Breadcrumb Schema toggles and Parent Hub label/URL controls in the Settings & SEO dashboard tab.
* Added versioned collection object-caching and automatic cache invalidation after CSV imports, campaign actions, or prefix changes.

= 1.1.0 =
* Added full on-page SEO engine: dynamic titles, meta descriptions, canonical URLs, OpenGraph & Twitter Cards.
* Added compatibility filters for Yoast SEO, Rank Math SEO, and All in One SEO.
* Added native WordPress XML Sitemaps provider (`wp-sitemap-geoscale-1.xml`).
* Added dynamic Schema.org JSON-LD output (`LocalBusiness`, `Service`, `WebPage`).
* Added configurable URL base prefix and new Settings & SEO dashboard tab.
* Added Gutenberg block `{field_name}` placeholder interpolation and `[geoscale]` `format` attribute (`number`, `upper`, `lower`, `ucwords`).
* Added clickable live route links in Campaign Details and campaign object-cache purging on bulk actions.

= 1.0.0 =
* Initial release of GeoScale engine.
