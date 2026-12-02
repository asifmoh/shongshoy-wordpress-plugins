=== SS Share & Print Pro ===
Contributors: shongshoy
Requires at least: 5.6
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 2.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Production-ready social share, shortlink, copy-link, and clean print view for WordPress articles.

== Features ==

* Facebook, X/Twitter, WhatsApp, LinkedIn, Telegram, Reddit share buttons.
* Copy shortlink button with clipboard fallback.
* Standalone print view with cover page, optional logo, featured image, TOC, and footer HTML.
* Path-based base62 shortlinks, for example /s/abc/.
* Safe admin sanitization and automatic rewrite refresh when the shortlink prefix changes.
* Auto-insert before, after, both, or shortcode-only.
* Selectable public post types.
* Polylang-aware share, copy, print, and shortlink URLs for the current translation.
* Modern brand, soft, and neutral button styles with compact or full labels.
* Mobile wrap, horizontal-scroll, and sticky-toolbar display modes.
* Optional browser share-click event for analytics integrations.
* Dashboard status panel showing Polylang connection, languages, platforms, and shortlink prefix.

== Shortcode ==

[ss_share_print]

== Changelog ==

= 2.2.1 =
* Fix: An English path-based shortlink now redirects to the exact English post encoded in the link instead of resolving through the default site language.
* Change: Removed the server-side Ebook PDF feature and its mPDF/Composer dependency. The standalone print view remains available for browser-native Save as PDF.
* Change: Removed Ebook PDF settings and controls from the dashboard.

= 2.2.0 =
* New: Ebook PDF export via optional mPDF dependency.
* New: Cover page, publisher/site metadata, linked page-numbered TOC, repeated ebook footer, justified article text, image preservation, HTML links, and table-aware page flow.
* New: Configurable mPDF font family with a reliable Bengali fallback.

= 2.1.0 =
* New: Resolve the current Polylang translation before generating share, copy, print, and shortlink URLs.
* New: Language-aware shortlink redirect and translated post title in share payloads.
* New: Dashboard status panel and modern admin styling.
* New: Platform brand styles, label modes, and mobile toolbar behavior settings.
* New: Optional `ss_spp_share_click` browser event and Google Analytics `gtag` bridge.
* Compatibility: Existing 2.0.0 settings and core features remain supported.

= 2.0.0 =
* Production rewrite.
* Fix: Print view no longer recursively includes the share toolbar.
* Fix: Shortlink redirect sanitizes query parameters and uses wp_safe_redirect().
* Fix: Whitelisted platforms, post types, positions, shapes, and shortlink methods.
* Fix: Additional print CSS is stripped of HTML/style tags before output.
* New: Auto-insert post type selector.
* New: Automatic rewrite flush when the shortlink prefix changes.
* New: Text domain loading and plugin action settings link.
