=== Shongshoy Knowledge Base ===
Contributors: shongshoy
Tags: knowledge base, shongshoy
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.9
License: GPLv3 or later

Lightweight standalone knowledge base for Shongshoy. Reuses the existing BasePress post type and taxonomy while serving clean /kb URLs.

== Description ==

Shongshoy Knowledge Base keeps existing `knowledgebase` posts and `knowledgebase_cat` categories intact, but replaces the heavy BasePress frontend with a clean, fast, theme-friendly renderer.

== Ordering ==

Open Knowledge Base > Article Order, then choose the language and category. Drag published articles by their handles, or use the move buttons or arrow keys on a focused handle. The screen previews the new serials immediately and saves after each move. A reordered category uses its saved article serials, including when the site default is date order. Each article has one serial across all of its categories.

Open Knowledge Base > Category Order to reorder siblings within a language and parent. The page opens on the categories used by the public archive. Moving an item changes its display order. Editing the item's category or parent is available on the existing edit screen.

== Changelog ==

= 2.0.9 =
* Decode search paths before text sanitization. Arabic, Bengali, Hindi, umlauts and spaces now survive a full search submission.

= 2.0.8 =
* Arabic and German archive, search, topic and article labels and schema defaults.
* Search and suggestions include topics in these editions. Empty topic pages offer the translated sections and remain out of search indexes until populated.

= 2.0.7 =
* Serve the advertised RSS2 feeds for published articles and categories in their own language. Article feeds include only approved comments. Category feeds contain recent public article summaries.

= 2.0.6 =
* Avoid duplicate article URLs in Jetpack when the public multilingual KB sitemap is enabled. Keep native eligibility on fallback.


= 2.0.5 =
* Keep a single TOC click handler, defer to a rendered Jetpack Article graph and show the shared editorial dates. Remove legacy panel output and settings.


= 2.0.4 =
* Run explicit redirect rules before the Knowledge Base canonical fallback.

= 2.0.3 =
* Include all languages in category sitemap queries. Omit empty leaf categories and rotate XML cache keys on upgrades.

= 2.0.2 =
* Uses WordPress password forms on protected Knowledge Base articles and excludes unpublished translations from public listings and alternate URLs.
* Caches public category trees, ordered article IDs and the XML sitemap. Sitemap article timestamps use WordPress modification times.
* Adds a public, cookie-free search suggestion route with no-store responses. The legacy AJAX action remains compatible with cached pages.
* Adds category pagination using the existing category URLs and the kbpage query parameter.

= 2.0.1 =
* Lets Jetpack emit the SEO description and social tags on Knowledge Base routes, using the existing localized archive and category settings.
* Restores WordPress singular canonical handling for Knowledge Base articles so Core's migrated canonical overrides apply. Supplies the Knowledge Base route to Jetpack for archives.
* Preserves the Knowledge Base XML sitemap and respects Jetpack post exclusions when that integration is available.

= 2.0.0 =
* Adds mouse, touch and keyboard ordering with immediate serial previews and automatic saving for published articles and categories.
* Uses the existing kb_serial and BasePress position values. Saving validates the complete group, checks edit permissions, and rolls back a failed bulk write.
* Protects existing serials from stale admin forms, keeps translation order edits independent, and includes unnumbered posts when sorting by serial in the regular article list.
* Improves order controls and narrow-screen article text alignment.
* Prevents later upgrades from reapplying the historical featured-image display migration.


= 1.4.9 =
* Adds language- and parent-scoped Category Order controls with accessible move buttons, stale-form detection and existing BasePress position compatibility.
* Adds per-category display order, SEO title, meta description, social image and sanitized rich-text introduction fields.
* Preserves Rank Math metadata when KB SEO override fields are empty; localized KB metadata is not copied between translations.
* Prepares article and category query context before SEO integrations initialize.
* Adds canonical CollectionPage and breadcrumb markup for KB category/index pages, integrating with Rank Math's schema graph when available.
* Fixes fallback social locale, internal-search noindex and unsafe JSON-LD script serialization; skips schema for missing pages and internal search results.
* Adds language-specific archive SEO descriptions and avoids a Bengali default description on the English KB index.
* Fixes canonical self-redirects when WordPress supplies decoded Bengali paths but stored term URLs are percent-encoded.
* Coordinates fallback social metadata with Shongshoy Core, avoids duplicate native canonical tags, and stops safely if required files are missing from an incomplete upload.
* Keeps existing article URLs, category hierarchy, translation relationships, settings and stored content unchanged on upgrade.

= 1.4.8 =
* Shows language-specific author names on Knowledge Base articles using the established Shongshoy author profile fields, with a standalone fallback when the theme helper is unavailable.
* Adds a filter for integrations that need to customize the resolved public author name.
* Improves article metadata wrapping, keyboard focus visibility, search controls, long-link handling and compact mobile breadcrumbs.
* Extends the Knowledge Base dark-mode palette to the current WordPress dark-mode body class and respects reduced-motion preferences.

= 1.4.7 =
* Uses each translated Knowledge Base article's own slug in its public URL instead of forcing the default-language post slug.
* Uses translated category slugs throughout article paths, category links, breadcrumbs, language switching and the KB sitemap.
* Keeps existing source-language slug URLs working and redirects them permanently to the correct language-specific canonical URL.
* Resolves WordPress old post slugs before issuing the canonical redirect, preserving links after future slug edits.
* Keeps Rank Math canonical and Open Graph URLs synchronized with the corrected language-specific KB URL.

= 1.4.6 =
* Restores numeric sorting for the Total Views column on the Knowledge Base admin list.
* Keeps zero-view articles in view-sorted results by using a left join instead of a required metadata query.
* Restores a hierarchical Knowledge Base category filter above the article list.
* Preserves existing language and third-party taxonomy filters when a Knowledge Base category is selected.
* Provides a standalone Total Views column fallback when the active theme does not supply one.

= 1.4.5 =
* Moves the former theme-owned Knowledge Base schema into the Knowledge Base plugin with language-specific editable settings.
* Restores `kb_serial` editing, admin column support and menu-title ordering inside the plugin.
* Preserves external featured images on KB articles when the Core image filter is unavailable.
* Keeps About This Article and Preferred Sources rendering available through plugin fallbacks without duplicating Core output.
* Fixes section rendering to resolve the active language before localized labels are used.
* Keeps KB routing, archive rendering and CSS ownership inside the plugin so the independent theme does not need KB code.
* Preserves existing settings and legacy theme schema values during migration.

= 1.4.4 =
* Moves Knowledge Base interface labels into the existing per-language Archive Copy system.
* Adds editable language-specific labels for Home, section headings, search, article metadata, counts, navigation, related articles and the table of contents.
* Removes English-route leakage of Bengali hard-coded labels from rendered KB pages, search results and suggestion messages.
* Preserves all existing settings and fills only newly introduced labels with safe language defaults.

= 1.4.3 =
* Removes the decorative category icon from the sidebar tree, leaving one functional expand/collapse icon where needed.
* Removes unused sidebar spacer width for leaf categories.
* Moves category card icons above the card title so the card content no longer reserves a wide empty left column.
* Keeps the existing category links, language filtering, settings and stored category icon configuration intact.

= 1.4.2 =
* Uses Shongshoy Core shared metadata helpers for About This Article, allowing translated KB articles to inherit the linked source article settings.
* Renders Preferred Sources from Shongshoy Core when available, while avoiding duplicate output when the article content already contains the section.
* Adds a small KB-scoped Preferred Sources style fallback for custom KB routes.

= 1.4.1 =
* Fixed the Knowledge Base article TOC toggle to match the shared Shongshoy TOC button design when Core styles are not loaded on custom KB routes.

= 1.4.0 =
* Keeps `/kb/` on the Polylang default language instead of treating it as language-neutral.
* Separates route fallback from archive/sidebar rendering so default-language KB pages no longer show categories from every language.
* Uses strict language filtering for archive cards, sidebar trees, previews and sitemap terms while preserving source-slug route resolution for translated URLs.
* Localizes the KB not-found message and built-in sidebar title for translated routes.

= 1.3.9 =
* Makes source/default KB post and category slug lookups language-neutral under Polylang before resolving the requested translation.
* Fixes `/en/kb/{source-category-slug}/` routes returning the not-found screen when Polylang filters taxonomy queries to the current language.
* Resolves hidden root categories without the current-language filter, preserving multilingual KB archive and sidebar trees during staged translation.

= 1.3.8 =
* Fixes translated `/en/kb/{source-category-slug}/` section routes returning the KB not-found screen when Polylang has not yet created or linked the translated category.
* Keeps source/default category slugs stable in translated category canonical URLs instead of collapsing to the KB index.
* Preserves linked translated terms when available, while safely falling back to source category routes during staged multilingual migration.

= 1.3.7 =
* Preserves default/source slugs for translated KB article URLs, preventing public `-en` or `-hi` route drift.
* Strengthens Polylang language switching for virtual KB article and category pages.
* Makes archive copy language settings persist reliably across newly configured route prefixes and Polylang languages.
* Uses one shared language-prefix parser for rewrite rules, sitemap URLs, frontend links and admin settings.

= 1.3.6 =
* Adds per-language archive title, intro, breadcrumb label and search placeholder settings.
* Removes the completed BasePress migration instructions from the KB settings screen.
* Keeps Bengali as the default `/kb/` route while filtering content by the real Polylang language.
* Restores KB article and category language switch URLs so translated posts/terms open directly instead of falling back to the home page.
* Resolves translated category URLs through the default category slug, preserving paths such as `/en/kb/other-prophets/`.
* Limits custom KB permalink filters in the admin area so Polylang translation controls are not disturbed.

= 1.3.5 =
* Registers the existing Knowledge Base post type and taxonomy with Polylang without changing their names or stored data.
* Adds language-aware translated term and article links, including `/en/kb/` and `/hi/kb/` routes.
* Keeps category trees, cards, breadcrumbs, related articles and sitemap URLs in the active language.
* Preserves the Bengali `/kb/` URLs and falls back safely when Polylang is unavailable.

= 1.3.4 =
* Ensures exactly one native-compatible TOC toggle script on KB article routes.
* Removes legacy KB TOC markup before the native TOC pipeline runs.
* Keeps the Core/theme native TOC settings and markup authoritative.

= 1.3.3 =
* Uses the same native Shongshoy Core/theme TOC markup, toggle, styling and behavior as normal posts.
* Adds a guarded native TOC fallback for the custom KB renderer, preventing duplicate TOC boxes.

= 1.3.2 =
* Corrected production rebuild after the 1.3.0 modular-trait parse error.
* Verifies the admin trait closing structure and unique trait loading before packaging.

= 1.3.1 =
* Fixes the missing closing brace in the modular admin trait that caused a PHP parse error during plugin activation.

= 1.3.0 =
* Uses the same native Shongshoy/Core TOC pipeline as normal articles; KB CSS now removes theme list bullets and aligns Show/Hide correctly.
* Places the featured image before the article heading, publication metadata and share controls.
* Adds natural-image rules for full intrinsic-height featured images without ratio-based blank space or cropping.
* Adds scoped footnote indentation, safer live-search entity decoding and keyword highlighting.
* Caches settings per request and flushes rewrite rules only for routing changes, activation or version migration.
* Splits the former monolithic class into routing, rendering, data, SEO and admin traits without changing public hooks or URLs.

= 1.2.2 =
* Fixes `/kb-sitemap.xml` returning 404 when WordPress rewrite rules or cache miss the custom sitemap query var.
* Adds a raw request-path fallback for the KB XML sitemap endpoint.
* Refreshes rewrite rules once after plugin version upgrades, even when the plugin is replaced over an active install.

= 1.2.1 =
* Changes the default featured image fit to contain so KB images are not cropped.
* Adds 1024:550 and 1024:600 featured-image ratio presets for Shongshoy article artwork.
* Strengthens featured image width rules against theme thumbnail overrides.
* Restores justified paragraph and list text inside KB article content.

= 1.2.0 =
* Adds a modern sectioned dashboard with layout, typography, featured-image and integration controls.
* Adds configurable article font size, line height, hero padding, title sizes, sidebar text sizes and search font size.
* Adds controlled featured-image ratio mode with max-height and cover/contain controls to prevent large blank image space.
* Restores SS Share & Print Pro compatibility on virtual KB article pages through the plugin shortcode and assets.
* Adds article author and reading-time meta controls.
* Adds configurable footnote/reference indentation for KB article content.
* Improves share/print context for virtual KB URLs.

= 1.1.3 =
* Removes the plugin-generated upper TOC so the theme/native TOC remains as the single TOC.
* Changes article meta from modified date to published date.
* Reduces featured-image to content/TOC spacing.
* Adds breathing room around the comments form and comments area.
* Lets the KB shell use the available theme container width with minimal side padding.

= 1.1.2 =
* Fixes the 1.1.1 layout breakout that pushed the KB box to the left edge of the viewport.
* Keeps the KB wrapper centered inside the theme container while preserving compact spacing.
* Forces comment context before loading the comments template on virtual KB article pages.

= 1.1.1 =
* Removes the duplicate in-page edit button and keeps the admin-bar edit action.
* Moves the KB search box above breadcrumbs on KB pages.
* Strengthens article query context so comments templates load on virtual KB article URLs.
* Widens and compacts the KB layout, reduces content/sidebar gap, and improves 1024px featured-image presentation.
* Tightens featured-image to TOC spacing.

= 1.1.0 =
* Adds live Ajax search suggestions while keeping a normal search-result fallback.
* Restores article edit access for logged-in editors through the page and admin bar.
* Restores theme-compatible About This Article and comments sections for KB articles.
* Adds BasePress-like category cards with post previews.
* Adds an expandable sidebar category tree with article links under each category.
* Adds dashboard controls for layout width, sidebar width, spacing, preview counts, and category icons.
* Tightens featured-image/TOC spacing and widens the default KB layout.

= 1.0.10 =
* Claims `/kb/` requests during the main query parsing stage so WordPress cannot render the normal homepage/front-page template.
* Rebuilds KB query vars from the raw request path as a final fallback before template loading.
* Clears home/front-page query flags for virtual KB routes.

= 1.0.9 =
* Hides the old BasePress wrapper/root category slug `shongshoy-knowledgebase` from new `/kb/` URLs.
* Shows children of the wrapper/root category as the main KB sections.
* Resolves `/kb/shongshoy-knowledgebase/...` but redirects canonically to clean `/kb/...` URLs.
* Adds a dashboard setting for hidden root category slugs.
* Forces `/kb/` requests to use the KB archive template even if WordPress has a normal page with that slug.

= 1.0.8 =
* Disables WordPress canonical redirects for KB URLs so /kb links are not sent back to old BasePress permalinks.
* Supports the nested legacy BasePress prefix `/shongshoy-knowledge-base/shongshoy-knowledgebase/`.
* Gives Shongshoy KB URL filters the final priority over old BasePress permalink filters.

= 1.0.7 =
* Resets WordPress singular/page query flags for virtual KB routes to avoid null post warnings from themes.
* Keeps the custom KB template in control even when WordPress initially guesses a page/post route.

= 1.0.6 =
* Adds a request-path fallback so /kb and legacy knowledge base URLs still resolve when WordPress rewrite rules miss.
* Improves Bengali and percent-encoded slug matching for existing knowledge base articles.

= 1.0.5 =
* Fixes activation fatal caused by generic `SS_KB_*` constants colliding with another plugin.
* Renames internal plugin path/version constants to unique `SHONGSHOY_KB_*` constants.

= 1.0.4 =
* Makes activation safer by deferring rewrite flushing until normal WordPress init.
* Avoids registering content types or rewrite rules directly inside the activation hook.

= 1.0.3 =
* Removes all custom widget class declarations to avoid activation-time class loading conflicts.
* Keeps only sidebar registration and the built-in fallback navigation tree.
* Keeps 1.0.1/1.0.2 URL, SEO, sitemap and Bengali slug safety fixes.

= 1.0.2 =
* Fixes activation fatal risk by removing BasePress widget class-name fallbacks.
* Defers the optional Shongshoy KB widget class until WordPress widget classes are available.
* Adds safer sidebar fallback output when old BasePress widgets are still assigned but unavailable.

= 1.0.1 =
* Adds a lightweight /kb-sitemap.xml endpoint and robots.txt sitemap reference.
* Improves Bengali and percent-encoded slug resolving for legacy URL redirects.
* Adds stronger fallback SEO meta tags and Rank Math image support.
* Fixes duplicate article TOC anchors when headings repeat.
* Improves BasePress related widget fallback and mobile search spacing.

= 1.0.0 =
* Initial production build.
* Adds /kb, /en/kb and /hi/kb routes.
* Reuses current BasePress data structure.
* Adds canonical redirects from /shongshoy-knowledge-base/.
* Adds dashboard settings, shortcodes, sidebar compatibility, article TOC and basic RankMath SEO filters.
