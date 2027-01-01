# Shongshoy WordPress backup · 1 January 2027

This snapshot contains 14 site-specific plugins and the active Premium v2 theme for www.shongshoy.com. The files are installable WordPress ZIPs with source code. The [source tree](../../current/) in this commit contains the same files. Each ZIP preserves the deployed directory name. Use [SHA256SUMS](SHA256SUMS) to verify the downloads. Inactive plugins are included for recovery and should remain inactive on this installation.

| Package | Site status | Component |
| --- | --- | --- |
| [islam-1.14.14.zip](islam-1.14.14.zip) | Inactive | Plugin |
| [shongshoy-ai-2.0.0.zip](shongshoy-ai-2.0.0.zip) | Active | Plugin |
| [shongshoy-books-1.0.0.zip](shongshoy-books-1.0.0.zip) | Active | Plugin |
| [shongshoy-core-1.7.0.zip](shongshoy-core-1.7.0.zip) | Active | Updated plugin |
| [shongshoy-insights-2.0.2.zip](shongshoy-insights-2.0.2.zip) | Active | Plugin |
| [shongshoy-knowledge-base-2.0.6.zip](shongshoy-knowledge-base-2.0.6.zip) | Active | Updated plugin |
| [shongshoy-language-core-4.1.0.zip](shongshoy-language-core-4.1.0.zip) | Active | Plugin |
| [shongshoy-news-2.1.1.zip](shongshoy-news-2.1.1.zip) | Inactive | Plugin |
| [shongshoy-reference-library-1.0.3.zip](shongshoy-reference-library-1.0.3.zip) | Active | Updated plugin |
| [shongshoy-seo-bridge-1.0.5.zip](shongshoy-seo-bridge-1.0.5.zip) | Active | Updated plugin |
| [shongshoy-social-1.0.1.zip](shongshoy-social-1.0.1.zip) | Inactive | Plugin |
| [shongshoy-taxonomy-permissions-1.0.0.zip](shongshoy-taxonomy-permissions-1.0.0.zip) | Active | Plugin |
| [ss-backup-3.0.0-rc.1.zip](ss-backup-3.0.0-rc.1.zip) | Inactive | Plugin |
| [ss-share-print-pro-2.2.1.zip](ss-share-print-pro-2.2.1.zip) | Inactive | Plugin |
| [shongshoy-premium-v2-2.3.7.zip](shongshoy-premium-v2-2.3.7.zip) | Active | Theme |

## Virtual policy pages

- [বাংলা](https://www.shongshoy.com/editorial-policy/), [English](https://www.shongshoy.com/en/editorial-policy/), [हिन्दी](https://www.shongshoy.com/hi/editorial-policy/) and [العربية](https://www.shongshoy.com/ar/editorial-policy/) use the active theme. Only the Arabic policy is enabled independently of the Arabic site.
- Core 1.7.0 ships the four translations in a guarded PHP data file. This requires no remote storage, database rows or rewrite flush. Replace the old Core directory in full and clear the edge cache so retired HTML files no longer bypass WordPress.
- Exact legacy policy paths use a 301 redirect. The browser retains method and correction fragments. Numeric article IDs carry through a redirect and language switch. All four policy pages have their own canonical URL, title, description, alternates and WebPage schema.
- Checked all four local redirects and the live destinations with article ID 29852. Also tested a Bengali article correction link, language switching, dark mode and narrow-screen rendering. No email was sent.

## Recovery

Start with a staging copy. Keep the site-specific configuration, database and uploads in their separate backups. Restore matching plugin directories and the theme, retain the activation state shown above, then refresh page caches. Third-party plugins, third-party themes, database exports, accounts, API credentials, uploads and external services are outside this source snapshot. Restore the database from an appropriate UpdraftPlus copy if needed. The post-cleanup Core release has no migration screen and does not run cleanup on installation.

## Verification and responsibilities

- Checked the installed sources of all 18 active plugins and the theme for overlapping actions, filters, post types, shortcodes and asset handles. Shared WordPress libraries such as jQuery and ThickBox use the same registered handles. No conflicting literal shortcode or post-type registrations were found. Dynamic paths and every possible configuration were not exhaustively tested.
- Core handles table of contents navigation. Knowledge Base supplies a guarded fallback. Previously, two independent handlers toggled a list twice. Tested open, close and heading links in Bengali and English, plus open and close in Hindi.
- The theme and Knowledge Base share Core editorial dates, policy links, correction contact and optional public revision summaries. Article text and footnotes stay separate from the removed fields. The correction form opens an email draft. The Arabic policy supports RTL, and Arabic was not enabled as a site language.
- Jetpack owns the Article graph. Knowledge Base suppresses its redundant single-page graph when Jetpack builds the Article and retains archive schema. SEO Bridge enriches existing markup and defers localized homepage URLs to Language Core. Reference Library feeds native WordPress robots directives and preserves the description placeholder.
- Before deduplication, 918 article URLs appeared in both Jetpack’s page sitemaps and the KB sitemap. The latter held all 918 and one additional Hindi article, plus 90 archive URLs. Knowledge Base 2.0.6 removes its post type from the next Jetpack page sitemap build when its own public sitemap is enabled. The native policy remains available if that sitemap is disabled. The KB sitemap is advertised via robots.txt and sitemap_index.xml. The Jetpack rebuild was queued at verification time. Check the regenerated page sitemap against kb-sitemap.xml after that job runs.
- The WordPress AI plugin and Shongshoy AI were both active. The former provides WordPress editor features and the latter manages the site’s AI search and answer workflow. Rank Math, the old Virtual Library and SS Vault were inactive.
- Verified that the three retired post metadata keys each had zero rows and both affected settings no longer contained retired fields. The one-time administrative tool was then removed. No retired field values are included.
- Final local checks included PHP syntax checks on 86 files, 45 Core checks, a WordPress fixture with 805 test rows, metadata-only and content-edit date behavior, structured data and sitemap fallbacks, and JavaScript navigation with both KB TOC settings. Inspected public WordPress output in Bengali, English and Hindi.
