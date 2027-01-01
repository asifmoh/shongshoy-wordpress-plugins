=== Shongshoy Reference Library ===
Contributors: shongshoy
Tags: quran, hadith, tafsir, scripture, books, bangla
Requires at least: 6.0
Tested up to: 7.1.2
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later

Shongshoy Reference Library renders virtual Quran, Hadith, Fathul Bari, Fatwa, Tafsir and future scripture/book pages without importing thousands of posts into WordPress.

= 1.14.14 =
* Keeps healthy cleanup schedules intact and repairs legacy schedules in a single cron write, without clearing and recreating the queue.
* Serializes plugin scheduling changes, reports WordPress scheduling/unscheduling errors and backs off failed scheduling attempts for five minutes.
* Enforces per-file batch checks even inside dense shards, with filename-based checkpoints and a four-second work target. Individual filesystem calls cannot be interrupted.
* Reads expiration metadata as a short stream, including legacy compressed entries, instead of deserializing entire books during cleanup.
* Sweeps both flat and sharded cache files. Keeps failed purges pending, preserves active temporary writes and avoids following symlink directories or deleting concurrently replaced files.
* Shows pending, partial, overdue and failed cleanup states plus last-batch and last-completed times in Overview.
* Preserves custom sources, module labels, settings, existing cache and working schedules when upgrading from 1.14.13. No automatic full purge for this patch.
* Limits remote streamed downloads before they can grow past the existing JSON/text size ceiling.
* Retains all 1.14.13 Bengali routing, language-switcher and canonical URL fixes.

Scheduling requires working WordPress database writes and WP-Cron or a hosting cron. This update does not repair a hosting database/storage outage or another plugin's missing /tmp ZIP files.

= 1.14.13 =
* Pins Bengali-only virtual routes to the configured bn language, regardless of visitor cookies, browser preference, query language or the newest article's language.
* Short-circuits the main post lookup on virtual pages so an unrelated post cannot supply its identity, metadata or translation links.
* Removes nonexistent library translations from the language switcher and prevents unrelated post hreflang URLs.
* Handles language-neutral and language-prefixed library paths on subdirectory installations.
* Fixes a cold-cache frontend fatal error by loading the WordPress temporary-file helper before streamed remote downloads.
* Preserves ordinary posts, translated pages, menus, sources, library routes and all 1.14.12 cache safeguards.

= 1.14.12 =
* Replaces the fragile chained one-shot cache janitor with a self-healing five-minute recurring cleanup and short continuation jobs for large backlogs.
* Makes Clear Cache asynchronous and bounded, preventing admin-post requests from timing out while deleting large cache directories.
* Splits new cache entries across hash-sharded directories, reducing filesystem pressure from tens of thousands of files in one directory.
* Adds a 10,000-entry safety ceiling in addition to the configured MB limit, preventing tiny cache objects from exhausting filesystem inodes.
* Compresses large cache payloads when PHP zlib is available while retaining backward-compatible reads for uncompressed entries.
* Adds an atomic cleanup lock with stale-lock recovery so overlapping cron requests cannot process the same cache simultaneously.
* Builds deep sidebar navigation only for the active library branch, avoiding hidden manifest requests and oversized HTML on unrelated pages.
* Queues the old flat cache for safe removal during upgrade and preserves all library settings, routes, sources and content.
* Improves cache status reporting and adds regression tests for recurring recovery, locks, expiry, migration, bounded purge, compression and size eviction.
* Warns administrators when WP-Cron is disabled because a real server cron is then required for background cleanup.

= 1.14.11 =
* Adds a scheduled, batched file-cache janitor for the generated `wp-content/cache/shongshoy-virtual-library/` files.
* Removes expired JSON cache entries and stale atomic-write temporary files even when they are not requested again.
* Adds a configurable local cache cap (default 256 MB) and controlled least-recently-used eviction when the cap is exceeded.
* Keeps cache protection files, routes, remote sources, library content, settings and database data intact.
* Adds cache size information to the Overview screen and preserves the manual cache clear action.

= 1.14.10 =
* Keeps virtual Islam and Books routes in the default Bangla Polylang context so Bangla menus and footers render on language-neutral library pages.
* Prevents Polylang from adding language prefixes to Virtual Library generated links, canonical URLs and sitemap URLs.

= 1.14.6 =
* Moves large virtual-library remote JSON/JSONL cache out of `wp_options` transients and into a protected file cache under `wp-content/cache/shongshoy-virtual-library/`.
* Schedules safe batched cleanup for legacy `_transient_ss_islam_*` and `_transient_timeout_ss_islam_*` rows so old database cache does not keep inflating backups.
* Updates the manual Clear Cache action to clear both the new file cache and legacy database transient cache without running one huge delete query.
* Preserves all existing routes, URL structure, rendering, remote data limits and cache TTL behavior.

= 1.14.5 =
* Rejects malformed remote virtual URLs containing null or undefined path segments before they become navigation or share links, with a safe section fallback.
* Parses large JSONL responses line-by-line and releases temporary response/map arrays promptly to reduce peak PHP memory without changing response-size limits.
* Preserves all existing routes, data sources, rendering behavior and section functionality.

= 1.14.4 =
* Increased the bounded streamed JSON response limit to 32 MB for legitimate large maps and manifests.
* Increased the bounded streamed JSONL/text response limit to 16 MB for larger Hadith and reference parts.
* Kept safe HTTP validation, redirect protection, transient caching, routes and all existing rendering behavior unchanged.

= 1.14.3 =
* Hardened all server-side remote JSON/text fetching with WordPress safe HTTP requests, bounded streamed responses and existing transient failure caching.
* Added HTTPS-only, known-host validation for configurable CDN/API/manifest sources and preserved public HTTPS validation for SEO image URLs.
* Added HTTP status, body-type, size and JSON validity checks without changing existing routes, cache keys, rendering or data sources.

= 1.14.2 =
* Added a Cloudflare R2/CDN URL source for contextual internal-link rules. Remote JSON is cached through the existing Virtual Library cache, and dashboard JSON remains a fallback if the remote source is unavailable.
* Supports `variants` alongside `keywords`, so Bengali spelling and inflection variants can be managed in the same remote rules file.
* Prevents self-links, nested anchor output and duplicate target links within a virtual page.
* Keeps titles, subtitles, TOC, headings, quotations and code blocks outside automatic link injection.

= 1.14.1 =
* Fixed internal-link rules being discarded when the site uses `shongshoy.com` but rules use `www.shongshoy.com`, or vice versa.
* Treats the www and non-www hostnames as the same first-party domain during rule sanitization.

= 1.14.0 =
* Added dashboard-controlled internal linking for both Islam and Books virtual pages.
* Added Bengali keyword-variant rules with same-URL deduplication and a configurable 2–4 link page limit.
* Added an optional related-reading section at the end of virtual pages.
* Added an admin rule table and admin-only `?ss_link_debug=1` audit panel showing exactly which links were inserted.
* Prevented automatic links inside existing links, headings, blockquotes and code blocks; external target URLs are rejected by sanitization.
* Kept all rules in a single lightweight WordPress option with per-request memory caching; no remote corpus or post rows are imported.

= 1.13.0 =
* Added separate, first-class Tafsir pages for Ibn Kathir and Abu Bakr Zakaria.
* Added clean routes: `/islam/tafsir/ibn-kathir/`, `/islam/tafsir/ibn-kathir/{surah}/`, `/islam/tafsir/abu-bakr-zakaria/` and the matching surah routes.
* Kept both tafsir sources connected to Quran ayah pages while also making them independently browsable.
* Added separate tafsir navigation nodes, canonical URLs, Book schema and sitemap entries.
* Kept tafsir JSON remote and transient-cached; no corpus is imported into the WordPress database.

= 1.12.1 =
* Removed the duplicate Reference Search panel from the Books search-results page.
* Books search results now show only the Book Search panel and Book CSE results.

= 1.11.0 =
* Replaced the fixed-width Google widget on Books pages with a native Shongshoy-styled search form that opens the configured Books CSE results page.
* Prevented Google widget CSS and script output from changing the Books page layout.

= 1.12.0 =
* Added a dedicated `/books/search/` results page using the Book Search Engine only.
* Added separate Book Search results rendering while preserving the existing Islamic Reference Search page.
* Changed the Islamic search heading to `ইসলামিক গ্রন্থাবলী সার্চ`.
* Added the Book Search heading `গুরুত্বপূর্ণ বইপত্র সার্চ`.
* Restyled the Books Google CSE to match the existing Shongshoy reference-search design.
* Removed Google CSE's narrow fixed-width appearance inside the Books search panel.
* Added full-width input, matching button, dark-mode colours and responsive mobile layout.
* Kept the existing Islam/reference search and route-specific CSE loading unchanged.
* Reviewed the plugin structure and retained the existing modular traits architecture without adding unnecessary heavyweight classes.

= 1.10.1 =
* Added a separate Google Programmable Search Engine for the Books virtual library.
* Loads the Book Search Engine only on `/books/`, author, book and chapter routes.
* Keeps the existing Islam/reference search unchanged and prevents Books and Islam search bars from being mixed.
* Added an admin setting for the Books Search Engine ID, defaulting to `33d62e140f6464601`.
* Added a compact, theme-compatible search wrapper above every Books virtual page.

= 1.10.0 =
* Added Ibn Baz fatwa as a page-based 30-volume collection under the Fatwa section.
* Added manifest-driven volume/page mapping for page-JSON fatwa sources without exposing source/storage links on public pages.
* Improved generic Fatwa SEO descriptions so non-Taymiyya fatwa collections get the correct book label.

= 1.9.2 =
* Removed sidebar meta/description text from all navigation tree branches.

= 1.9.1 =
* Kept Islam and Books navigation trees separate so /islam/ pages no longer show the Books branch.
* Replaced Hadith sidebar slug fallbacks with Bengali collection names.
* Simplified Fathul Bari sidebar volume rows to show only volume numbers.

= 1.9.0 =
* Added a unified Virtual Library layout with a right-side navigation tree for Islam and Books pages.
* Added a compact reference search bar above every virtual page, controlled from the Search dashboard.
* Added dashboard controls for global search, sidebar tree visibility and current-branch auto expansion.
* Kept Google Programmable Search results on /islam/search/ only, so regular reference pages do not load the Google CSE script.
* Added responsive and dark-mode styling for the new search and navigation system.

= 1.8.2 =
* Added dashboard-controlled Google Programmable Search for the shared Islam and Books reference library.
* Added a polished reference search panel above /islam/ and /books/ pages, using the same CX and reader-facing placeholder.
* Added inline Google CSE result rendering on /islam/search/ while retaining direct Quran/Hadith/Fathul Bari shortcuts.
* Kept the Google script scoped to the virtual search results page instead of loading it across all virtual pages.

= 1.8.1 =
* Book chapters now follow the active theme's reading styles and remove source-level inline colour and background overrides.
* Removed book-text copy controls while retaining share, link-copy and print actions.
* Added reading continuity: next chapter, next book and suggested books where catalogue data is available.
* Improved book prose spacing, heading separation and justified Bengali reading layout.

= 1.8.0 =
* Added a dashboard-managed /books/ virtual library section.
* Added author pages, book landing pages, chapter pages, share/copy tools, TOC support and book sitemap output.
* Added a JSON catalog editor so new authors and books can be added without another plugin update.
* Kept book source URLs server-side only; public pages show reader-facing book and author information.

= 1.7.5 =
* Prevented duplicate Bangla output in Ad-Durr al-Manthur pages.
* Preferred clean Manthur text fields before HTML fallbacks, matching the Qurtubi cleanup behavior.

= 1.7.6 =
* Removed Bengali content incorrectly appended to Arabic Manthur source fields.
* Removed embedded Manthur page headers from the Bengali panel.
* Kept Quran ayah Tafsir output and standalone Manthur pages consistent with the Qurtubi cleanup behavior.

= 1.7.4 =
* Fixed Ad-Durr al-Manthur volume parsing for source-file based manifest fields.
* Added support for Manthur arabic_html and bengali_html page fields.
* Kept Manthur URLs file-range reliable while showing printed page numbers to readers and SEO metadata.

= 1.7.3 =
* Removed internal storage/source wording from public Tafsir and Manthur copy.
* Reworded Manthur and Qurtubi public descriptions to reader-focused, SEO-safe text.
* Softened public unavailable-content messages so they do not expose implementation details.

= 1.7.2 =
* Fixed Manthur range pages incorrectly failing when the remote summary or manifest could not be parsed.
* Added broader manifest field and associative volume-key support.
* Added a safe page-file fallback so valid R2 ranges such as 1-5 remain accessible while metadata is unavailable.

= 1.7.1 =
* Added Ad-Durr al-Manthur as a page-based Tafsir section under /islam/tafsir/manthur/.
* Added five-page public ranges, eight-volume manifest navigation, Arabic/Bangla rendering, SEO/canonical metadata and sitemap URLs.
* Added R2 controls for the Manthur page prefix, validation summary, volume manifest, ayah map and page-count fallback.
* Added Manthur ayah-map integration below the existing Quran tafsir sources, after Qurtubi.

== Changelog ==

= 1.0.3 =
* Encode numeric preview limits as strings for the native WordPress robots serializer.


= 1.0.2 =
* Merge virtual robots rules through WordPress, protect description tokens during sanitization, and drop the unused retired panel selector. Preserve existing reference data, links and virtual-page routing.


= 1.0.1 =
* Fixes Bengali tafsir reading width and replaces cramped surah pills with responsive links.
* Resolves shared ayah commentary, including Ibn Kathir 2:285–286.
* Omit next-ayah links at the end of each surah and return HTTP 404 for invalid ayah numbers.

= 1.0.0 =
* New plugin name and folder. Existing permalink rules and library settings are retained.
* Reads versioned R2 Quran, Tafsir, Hadith, Fatwa, Fathul Bari and book data.
* Shows exact commentary where the source has ayah records and full-page links for page references.
* Improves mobile layout, navigation and reading controls.

= 1.7.0 =
* Renamed the plugin display name to Shongshoy Virtual Library while preserving existing /islam/ URLs, option names and stored settings.
* Rebuilt the admin area into separate dashboard sections for Overview, Quran, Hadith, Tafsir, References, SEO/Sitemap and Advanced future modules.
* Added section-level controls for public titles, descriptions, route slugs, R2 folders and index files.
* Made settings saves section-aware, so saving one dashboard no longer risks clearing unrelated settings.
* Kept Qurtubi volume manifest, ayah map, Bangla cleanup and canonical range behavior from the previous release.

= 1.6.4 =
* Added support for the Qurtubi source field `bengali_text`, so Arabic and Bangla content render together.

= 1.6.3 =
* Made /islam/tafsir/ and all Qurtubi routes independent of legacy module settings, preventing WordPress 404s after upgrade.
* Standardized Qurtubi public pages to five source pages per URL, including /islam/tafsir/qurtubi/1-5/.
* Added an introductory, reader-focused overview of Tafsir al-Qurtubi to the book page.

= 1.6.2 =
* Fixed Qurtubi range validation so both /1-5/ and /1-10/ style URLs resolve correctly.

= 1.6.1 =
* Added a dedicated Tafsir section under /islam/tafsir/ with Tafsir al-Qurtubi book and clean bundled page-range URLs such as /islam/tafsir/qurtubi/1-10/.
* Added dashboard controls for Qurtubi page bundle size, page URL prefix, summary URL and total-page fallback.
* Added Qurtubi range rendering with Arabic, Bangla, page anchors, canonical URLs, meta descriptions, schema and sitemap entries.
* Kept Ibn Kathir and Abu Bakr Zakaria Tafsir in the existing Quran ayah pages.

= 1.6.0 =
* Refactored the monolithic 6,400+ line class into focused routing/SEO, admin, rendering, Quran, Hadith, reference-data and support components.
* Preserved the existing public class, hooks, rewrite rules, option names, virtual URLs, R2 fetch flow, sitemap output and rendering behavior.
* Added a small bootstrap class that loads components explicitly, making future maintenance safer without changing the plugin's runtime contract.
* Kept all component methods private/protected where they were private/protected, so the refactor does not expose new public API accidentally.

= 1.5.3 =
* Fixed Hadith chapter range parsing for Bangla ranges that use en dash, em dash or Unicode minus signs, such as ৪৯৪ – ৬২৫.
* Added a Hadith-file fallback so clean range URLs can still resolve their chapter number if collection metadata is incomplete or formatted unexpectedly.

= 1.5.2 =
* Fixed clean Hadith range URLs when the requested range is inside a chapter but does not exactly match the chapter metadata.
* Prevented unmatched Hadith ranges from falling back to chapters/0.json while keeping valid chapter 0 introduction links working.
* Reused one requested-range parser for Hadith routing, titles and rendering consistency.

= 1.5.1 =
* Added production SEO controls for virtual pages: title template, separator, description template, default OG/Twitter image and dashboard previews.
* Matched the default title pattern to Rank Math style: %title% %page% %sep% %sitename%.
* Added plugin-rendered virtual page title tags to prevent browser tabs from falling back to URL paths.
* Improved virtual page robots, Open Graph, Twitter and JSON-LD schema output, including BreadcrumbList and optional image signals.

= 1.5.0 =
* Added clean canonical URLs for Hadith, Fathul Bari and Fatwa range pages.
* Redirected legacy /volume/.../pages/... and /chapter/.../hadith/... URLs to the new canonical structure.
* Hardened virtual page SEO output so Rank Math does not leak unrelated post title, canonical or OG metadata.
* Kept the no-sidebar production layout from the 1.4.92 base.

= 1.4.9 =
* Added Sahih Ibn Hibban, Musannaf Abdur Razzaq and Mishkatul Masabih as JSONL Hadith collections.
* Expanded Hadith collection intros with author, period and reference value for readers and SEO.
* Reordered Hadith collection cards by reference importance, moving Musnad Ahmad higher.

= 1.4.8 =
* Added Musnad Ahmad, Musnad Ibn Abi Shaybah, Sunan Ad-Darimi, Sahifatu Hammam ibn Munabbih, and Shuabul Iman Bayhaqi.
* Generalized JSONL hadith collections so future R2 hadith books can share the same chapter/range reader.
* Kept new large hadith books at chapter/range URL level with Arabic and Bangla on the same page.

= 1.4.7 =
* Fixed chapter 0/intro links for hadith collections such as Sunan Ibn Majah.
* Included chapter 0 entries in hadith sitemaps and canonical chapter URLs when a collection uses them.
* Hardened hadith chapter URL generation so valid zero-numbered sections no longer fall back to the collection homepage.

= 1.4.6 =
* Added Bayhaqi's Maarifatus Sunan wal Athar under the Hadith section.
* Built Bayhaqi chapter/range pages from the uploaded R2 validation summary and JSONL part files.
* Kept Bayhaqi canonical URLs at chapter range level, with Arabic and Bangla text on the same page.

= 1.4.5 =
* Collapsed large Hadith and printed-page range lists by default behind Show/Hide panels.
* Added inline Bangla-copy buttons to Hadith range items.
* Simplified Hadith, Fathul Bari and Fatwa copy payloads so text-copy focuses on Bangla content.

= 1.4.4 =
* Hydrated Hadith range pages from the underlying single-Hadith JSON files.
* Restored original Arabic text, full Bangla translation, grade and narrator details inside chapter range pages.
* Added clear section labels for original Arabic and Bangla translation on each Hadith card.

= 1.4.3 =
* Added Hadith chapter range pages such as /islam/hadith/al-nasai/1-324/.
* Rendered all Hadith in the selected range on one page with compact TOC links and #number anchors.
* Redirected old single Hadith URLs to the matching chapter range anchor when possible.

= 1.4.2 =
* Kept Hadith on stable chapter and single-Hadith URLs instead of experimental grouped Hadith range links.
* Limited page-count reduction to Fathul Bari and Fatwa grouped printed-page URLs.
* Fixed generated Hadith chapter links so they point to registered chapter URLs.

= 1.4.1 =
* Made grouped printed-page range URLs tolerant of valid published ranges, so existing /pages/start-end/ links do not fail when grouping settings differ.

= 1.4.0 =
* Added SEO-friendly grouped printed-page URLs for Fathul Bari and Fatwa.
* Reduced sitemap size by listing Fathul Bari/Fatwa range URLs instead of thousands of tiny single printed-page URLs by default.
* Kept old single printed-page URLs working while canonicalizing them to their primary range pages.
* Added admin controls for printed pages per public URL and optional single-page sitemap inclusion.
* Cached successful JSONL text responses to reduce repeated R2 requests.
* Prevented public error messages from exposing remote R2/CDN source URLs.

= 1.3.1 =
* Added curated short titles, full titles and topic ranges for Ibn Taymiyya Fatwa volumes 18-35.
* Improved Fatwa volume cards, headers, intros and SEO descriptions with specific volume topics.

= 1.3.0 =
* Expanded Ibn Taymiyya Fatwa support from 17 volumes to 35 volumes using the R2 manifest ranges.
* Added dynamic Fatwa validation-summary part detection for newly uploaded volumes.
* Kept sitemap and volume pages lightweight by using local printed-page ranges and fetching part maps only when needed.

= 1.2.9 =
* Refined Islam virtual page share tools to visually match SS Share & Print Pro icon buttons.
* Replaced colored text share buttons with compact circular SVG icon buttons.
* Kept advanced copy choices as a separate restrained text-copy row.

= 1.2.8 =
* Added native share, print, copy-link and rich copy-text tools for Islam virtual pages.
* Added Quran ayah copy options for full ayah, Arabic, English translations, Bangla translations, tafsir and individual translations.
* Added Hadith copy options with international number, grade and narrator details.
* Added full, Arabic-only and Bangla-only copy options for Fathul Bari and Fatwa pages.

= 1.2.7 =
* Restored Hadith grade output on single Hadith pages and chapter cards.
* Refined Hadith single page layout with original Arabic, Bangla translation, grade and narrator details.
* Removed publisher names from Hadith collection display names while keeping international Hadith numbers.

= 1.2.6 =
* Added curated volume titles and topic ranges for Fathul Bari.
* Replaced Ibn Taymiyya Fatwa generic topic labels with curated volume titles.
* Improved volume cards, headers and SEO descriptions with clearer volume context.

= 1.2.5 =
* Removed duplicated embedded footnote definitions from Fathul Bari and Ibn Taymiyya Fatwa page bodies while keeping the dedicated notes section.
* Prevented long "পরিচ্ছেদ:" lines from becoming oversized block headings.
* Added volume topic labels to Ibn Taymiyya Fatwa volume cards.

= 1.2.4 =
* Expanded Ibn Taymiyya Fatwa section to 17 volumes.
* Improved reference typography for Quranic quotes, heading detection and source-provided emphasis.

= 1.2.3 =
* Improved reference text rendering across Quran tafsir, Hadith, Fathul Bari, Fatwa, Tafsir and Seerat pages.
* Preserved single line breaks in long Arabic and Bangla texts.
* Added clearer section labels for original Arabic and Bangla translation.
* Highlighted short heading lines such as volume names and kitab titles.

== Admin Controls ==
Settings > Islam includes:

* Global R2 base URL
* Optional Hadith R2 base URL
* Quran.com API URL
* Enable/disable modules
* Per-module route slug
* Per-module R2 folder
* Per-module index JSON file
* Quran translation source list
* Ayah tafsir source list with {surah} and {ayah} placeholders
* Fathul Bari volume list with per-volume folder, filename pattern, sequence ranges and printed page ranges
* SEO title suffix
* Canonical/meta/Open Graph/JSON-LD output toggle
* Remote JSON cache hours
* Printed pages per grouped Fathul Bari/Fatwa URL
* Optional single Hadith and single printed-page sitemap inclusion
* Cache clear button

== Search ==
/islam/search/ provides a lightweight search page. Number-based queries jump directly to Quran or Hadith pages, for example:

* 2:255
* বুখারি ১
* মুসলিম ৫

Keyword searches use Google site search for /islam/ so WordPress does not need to scan large JSON files on every request. Search result pages are marked noindex,follow.

== Sitemaps ==
/islam-sitemap.xml lists the Islam virtual library pages for search engines. Rank Math sitemap index also receives this sitemap through the rank_math/sitemap/index filter.

The sitemap system includes:

* /islam-sitemap.xml for the library root, module indexes, Quran Surah pages, Hadith collection pages, Hadith chapter range pages, Fathul Bari grouped page ranges, Fatwa grouped page ranges, and generic Tafsir/Seerat index items.
* /islam-quran-sitemap.xml for every Quran ayah page.
* /islam-hadith-bukhari-sitemap.xml, /islam-hadith-muslim-sitemap.xml, and similar collection-level Hadith sitemaps.
* Fathul Bari and Fatwa grouped page ranges under /vol-{volume}/{start}-{end}/. Old /volume/... URLs continue to resolve and redirect but are not included in the sitemap by default.

== Routes ==
/islam/
/islam/search/
/islam/quran/
/islam/quran/2/
/islam/quran/2/255/
/islam/hadith/
/islam/hadith/al-nasai/1-324/
/islam/hadith/al-nasai/1-324/#1
/islam/hadith/bukhari/1/
/islam/fathul-bari/
/islam/fathul-bari/vol-1/
/islam/fathul-bari/vol-1/3-7/
/islam/fathul-bari/vol-2/
/islam/fatwa/
/islam/fatwa/taymiyya/
/islam/fatwa/taymiyya/vol-1/
/islam/fatwa/taymiyya/vol-1/1-5/
/islam/tafsir/
/islam/seerat/

Legacy /hadith/ routes are not registered in this version. Use RankMath redirects for old paths.

Fathul Bari and Fatwa primary routes now use grouped printed page ranges. Older single printed-page URLs still resolve when possible, but canonical URLs and sitemaps point to grouped range URLs.

== Quran Display ==
The Quran module renders a Surah > Ayah tree. Clicking an ayah opens a single ayah page with Arabic first, then English translations, then Bangla translations, then Tafsir Ibn Kathir and Abu Bakr Zakaria tafsir. Word-by-word JSON keys such as 1:1:1 are combined into ayah-level text.

== R2 Fathul Bari paths ==
Upload volume JSONL files under:

https://cdn.shongshoy.com/fathul-bari/vol-1/fathul_bari_ar_part_001.jsonl
https://cdn.shongshoy.com/fathul-bari/vol-1/fathul_bari_bn_part_001.jsonl
https://cdn.shongshoy.com/fathul-bari/vol-2/fathul_bari_ar_vol_02_part_001.jsonl
https://cdn.shongshoy.com/fathul-bari/vol-2/fathul_bari_bn_vol_02_part_001.jsonl

Continue through all configured parts. Settings > Islam > Fathul Bari Volumes controls published volumes. Add a new line there when a future volume is uploaded.

Default Fathul Bari volume configuration includes volumes 1 through 13. Volume index pages display Bangla page numbers from the printed page range, while the plugin maps those pages internally to the JSONL sequence numbers.

For volume 13, upload files under:

https://cdn.shongshoy.com/fathul-bari/vol-13/fathul_bari_ar_vol_13_part_001.jsonl
https://cdn.shongshoy.com/fathul-bari/vol-13/fathul_bari_bn_vol_13_part_001.jsonl

== R2 Fatwa paths ==
Majmu al-Fatawa pages are available under:

https://cdn.shongshoy.com/fatwa/taymiyya/majmu_al_fatawa_manifest.json
https://cdn.shongshoy.com/fatwa/taymiyya/majmu_al_fatawa_frontmatter_ar.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/majmu_al_fatawa_frontmatter_bn.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-1/majmu_al_fatawa_ar_vol_01_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-1/majmu_al_fatawa_bn_vol_01_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-2/majmu_al_fatawa_ar_vol_02_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-2/majmu_al_fatawa_bn_vol_02_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-3/majmu_al_fatawa_ar_vol_03_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-3/majmu_al_fatawa_bn_vol_03_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-17/majmu_al_fatawa_ar_vol_17_part_001.jsonl
https://cdn.shongshoy.com/fatwa/taymiyya/vol-17/majmu_al_fatawa_bn_vol_17_part_001.jsonl

The plugin currently publishes Taymiyya volumes 1 through 35 and reads the split JSONL part files by printed page number. If a printed page has multiple records, all matching records are shown on the same virtual page or grouped printed-page range.

== R2 Quran paths ==
Upload unzipped JSON files, not zip files:

https://cdn.shongshoy.com/quran/bn-taisirul-quran-simple.json
https://cdn.shongshoy.com/quran/bn-rawai-al-bayan-simple.json
https://cdn.shongshoy.com/quran/bn-sheikh-mujibur-rahman-simple.json
https://cdn.shongshoy.com/quran/dr-abu-bakr-muhammad-zakaria-simple.json
https://cdn.shongshoy.com/quran/fathul-majid-bn-simple.json
https://cdn.shongshoy.com/quran/bengali-mokhtasar.json

== R2 Tafsir paths ==
For faster ayah pages, upload split per-surah tafsir JSON files:

https://cdn.shongshoy.com/tafsir/kathir/1.json
https://cdn.shongshoy.com/tafsir/zakaria/1.json

Default Ayah Tafsir Sources:

bn-tafsir-ibn-kathir|তাফসীর ইবনে কাসীর|Tafsir Ibn Kathir|tafsir/kathir/{surah}.json|bn
bn-tafsir-abu-bakr-zakaria|তাফসীর আবু বকর যাকারিয়া|Tafsir Abu Bakr Zakaria|tafsir/zakaria/{surah}.json|bn

== Generic Module JSON ==
For Tafsir or Seerat, upload an index JSON like:

{
  "items": [
    {
      "slug": "example-book",
      "title_bn": "Example Book",
      "description_bn": "Short summary",
      "data_path": "seerat/example-book.json"
    }
  ]
}

The single JSON may include title_bn, description_bn, content_bn, text_bn, html, or sections.
== 1.14.2 ==
* Added a Cloudflare R2/CDN URL field for contextual internal-link rules. Remote JSON is cached with the plugin's existing cache period and dashboard JSON remains a safe fallback if R2 is unavailable.
* Added `variants` support alongside `keywords`, matching the Shongshoy Core rule format.
* Prevented self-links, nested anchor output and duplicate target links within the same virtual page.
* Preserved title, subtitle, TOC, headings, quotes and code blocks as no-link zones.
