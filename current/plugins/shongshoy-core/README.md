# Shongshoy Core

Theme-independent core functionality for Shongshoy.com.

## 1.7.1

- Localize the German contents panel, source heading and editorial links. Include the German translation of the virtual policy and its correction form.
- Use numeric local dates on Arabic and German bylines when the site uses English month names. Preserve all stored dates and machine-readable timestamps.

## 1.7.0

- Serve four virtual editorial policy pages in the active theme. Bengali uses /editorial-policy/ and English, Hindi and Arabic use the en, hi and ar prefixes. The Arabic policy works independently of full site activation.
- The previous language HTML files are retired. Replace the plugin directory during deployment so WordPress can handle those exact paths as permanent redirects. Clear any edge cache for the former files.
- Keep the article ID on correction links. Preserve in-page navigation and keep query strings out of canonical and alternate URLs. The correction form prepares a local mail draft.
- No new posts, options, tables, rewrite flush, R2 bucket or external requests.

## 1.6.1

Post-migration release. Removes the one-time administrative cleanup and export screens. Avoid repeated labels for edits within the publication minute. Machine-readable modification times retain second precision.

## 1.6.0

Retires both legacy panels. Install Knowledge Base 2.0.5 first. After a recovery backup, use Tools → Editorial data to review and clean their stored settings and metadata. No front-end migration.

## 1.5.8

- Start with a collapsible and collapsed table of contents. Core settings remain editable after the one-time migration.
- Restore two missing attachment URLs from their original files on the media host.

## 1.5.7

Supplies an existing external featured image to Jetpack when the X card has no image or uses the site's default icon or logo. It also replaces the automatic Jetpack YouTube poster on Open Graph when a published article has an external featured image. Existing native featured images and other social preview images keep their precedence. This integration changes the tags Jetpack already emits and adds no image attachments or SEO metadata.

## 1.5.6

The completed Rank Math-to-Jetpack migration has no dashboard, import handler, or scheduled runner in this release. Original metadata, backups, and recorded migration progress stay in the database. Jetpack continues to read the migrated values, and Core continues to supply compatible canonicals, robots directives, and external featured images.

The Opinion handoff remains available under **Shongshoy Core → Opinion Section → Open Opinion redirect handoff**. It uses its existing checkpoints and writes through Shongshoy Insights.

## 1.5.2

In 1.5.2–1.5.5, **Shongshoy Core → SEO Migration and Compatibility** hosted the one-time transfer. The settings JSON supplied global settings. Individual SEO titles and descriptions came from the original Rank Math post metadata in the WordPress database.

- A confirmed migration continues through its batches and verification while the admin page stays open. Reopen the screen to resume a stopped run. Select the Opinion follow-up if Insights is ready. Retirement of the legacy redirect fallback remains a separate confirmation.
- **Migrate missing post SEO fields** adds a pass to an earlier completed migration. Existing nonempty Jetpack fields, earlier checkpoints, and rollback backups are preserved. Blank Jetpack title and description overrides can be filled from Rank Math. Core writes to Jetpack’s SEO fields and leaves all Rank Math records intact.
- Supported per-post variables resolve to text using the post and its site identity at migration time. Post title, site name, tagline, separator, publication and modification dates, author, permalink, focus keyword, and public excerpts are supported. Standard global post/page title templates use Jetpack’s native dynamic tokens. Unsupported or contextual settings appear in the unresolved report.
- Per-post noindex uses Jetpack’s field. WordPress’s existing robots tag carries supported additional restrictions. WordPress’s singular canonical filter preserves valid custom absolute URLs on standard singular pages where WordPress provides the canonical tag. Pagination, feed, preview, and independently managed canonical output remain under their existing owners.
- Focus keywords stay in the original editorial metadata. Core does not print a meta keyword tag. The settings import ignores the redirect list. The separate Opinion handoff sends only the existing Core Opinion map through Insights.

## 1.5.1

Restores external featured images on single posts and other templates that use WordPress’s current-post thumbnail check. Existing image URLs and metadata carry forward automatically.

## 1.5.0

The migration keeps backups for rollback and preserves later edits when it finds a conflict. Discovery reads posts and taxonomy metadata from the database after Rank Math is inactive as long as its metadata is still present.

- Jetpack 16.4 or newer is required for migration. Jetpack SEO Tools supplies titles, descriptions, robots and supported schema. Jetpack Sharing or Social enables its Open Graph output.
- Existing Jetpack values are preserved by default. Per-network share text, custom schema, advanced robots settings and direct term SEO fields remain in the legacy store for review.
- For social images, Jetpack Social retains any configured attachment or generated image. In its base image selection, a native featured image takes precedence over Core’s external image. Core lends external images to Jetpack when that slot is empty. Jetpack chooses fallbacks when there is no eligible post image. The approved assets.shongshoy.com site fallback uses a Jetpack filter.
- Core’s sitemap adapter passes selected post types and excluded post IDs to Jetpack. Excluding an ID does not change robots directives. Jetpack’s generator publishes changes on its next native rebuild. Ownership of robots.txt and llms.txt remains with Jetpack and WordPress, subject to physical files and edge configuration.
- Opinion redirects are transferred through Shongshoy Insights 1.3.0. Export the legacy map if the Insights interface is unavailable. Preview, verify canonical destinations, resolve conflicts, then explicitly retire the Core fallback. The original map stays available.
- Polylang controls language URLs and hreflang. Existing translations may share a featured image but keep image captions, alt text and About This Article text local. Contextual internal links read cached or local rules on the frontend and refresh remote rules in scheduled requests.

See [CHANGELOG.md](CHANGELOG.md) for the release changes.

## 1.4.5

- Keeps external featured-image metadata, Rank Math social images, TOC, About This Article, Preferred Sources and bilingual author data in Core so the Premium theme can remain independent.
- Preserves readable Bengali and other Unicode heading IDs in the native TOC and resolves both raw and encoded URL fragments during smooth scrolling.
- Moves TOC interaction code from an inline footer block to a versioned JavaScript asset while retaining the old callback as a compatibility no-op.
- Prevents partial settings submissions from resetting text, URL, HTML or JSON values owned by the same stored settings object.
- Applies explicit safe bounds to TOC heading count, scroll offset and contextual-link limits.
- Rejects malformed external featured-image URLs before shared translation metadata can be updated.
- Preserves all existing options, metadata keys, shortcodes, Polylang sharing behavior and public helper APIs.

## 1.4.4

- Adds an opt-in MathJax 4 renderer for mathematical, LaTeX and scientific notation without adding a separate WordPress plugin or a bundled vendor directory.
- Loads MathJax only on an allowed singular post type when it finds `\\(...\\)`, `\\[...\\]`, `$$...$$`, or `[shongshoy_math]...[/shongshoy_math]`; ordinary articles do not receive the MathJax request.
- Deliberately leaves single-dollar delimiters disabled, skips code-like HTML, and provides `shongshoy-no-mathjax` for literal notation.
- Adds optional `\\ce{...}` and `\\pu{...}` chemistry support through MathJax mhchem.
- Supports the official MathJax jsDelivr URL or an HTTPS copy hosted on `shongshoy.com`; arbitrary script hosts are rejected on save.
- Adds responsive, left-to-right mathematical output with horizontal overflow protection for mobile and matching dark-mode styles.
- Keeps the feature fully independent of the theme, Knowledge Base and Polylang. Existing Core settings continue to merge safely on every save.

## 1.4.3

- Adds Polylang-aware TOC labels: Bengali and English titles plus Show/Hide labels can be edited separately in Core settings.
- Adds bilingual author name and bio fields to user profiles, with localized author-name output for standard WordPress bylines.
- Adds bilingual author fields to Opinion posts while preserving the 1.4.2 metadata keys as Bengali fallbacks.
- Adds public `shongshoy_core_get_author_profile()` and `shongshoy_core_get_localized_author_name()` helpers for theme and plugin integrations.
- Makes Core settings saves merge with the stored option instead of rebuilding it from defaults, preventing unrelated settings from being erased.
- Keeps old settings, metadata, shortcodes, Polylang synchronization and frontend compatibility behavior intact.

## 1.4.2

- Prevents an empty Polylang translation metabox save from deleting shared External Featured Image, About This Article or Preferred Sources metadata.
- Adds explicit clear/reset controls for shared metadata across linked translations.
- Preserves inherited values while allowing intentional updates to continue syncing across the translation group.
- Keeps all existing metadata keys, settings, frontend output, shortcodes and compatibility behavior.

## 1.4.1

- Keeps Core admin metaboxes available even when the theme still owns legacy frontend output.
- Synchronizes shared Polylang translation metadata for native featured images, external featured images, About This Article and Preferred Sources.
- Lets translated posts inherit legacy external featured-image URLs from older Shongshoy theme metadata keys.
- Preserves frontend compatibility gates so duplicate theme/Core output is still avoided.

## 1.4.0

- Added public shared metadata helpers for Polylang-linked posts.
- Added reusable About This Article and Preferred Sources render helpers for Knowledge Base and other integrations.
- Keeps existing save behavior intact while allowing translated posts to inherit values from the linked source post at render time.
- Preserves all 1.3.9 settings, metadata keys, shortcodes, and output markup.

## 1.3.9

- Updated on top of the 1.3.8 package.
- Keeps Preferred Sources synchronized across every Polylang translation of a post.
- Keeps About This Article mode and custom HTML synchronized across every Polylang translation of a post.
- Preserves the bulk source input formats and all existing Core functionality.

## 1.3.8

- Added a Preferred Sources library in Core settings and a per-post Preferred Sources editor box.
- Supports source name, URL and note metadata for Posts, Pages, Knowledge Base articles and Opinions.
- Added the `[shongshoy_preferred_sources]` shortcode and the `shongshoy_core_get_preferred_sources()` helper for integrations.
- Keeps source URLs restricted to valid HTTP(S) destinations and sanitizes all stored metadata.
- Includes the 1.3.7 fixes for multiline footnotes, encoded SEO descriptions, envelope-format link rules and duplicate target URLs.

## 1.3.7

- Cleans encoded HTML entities from SEO descriptions and schema fallback text.
- Supports multiline `((...))` footnotes.
- Accepts `{ "rules": [...] }` internal-link JSON and prevents duplicate target URLs.

## 1.3.6

- Prevented the site root/homepage from being stored as an Opinion legacy redirect source.
- Automatically removes root/home entries left by older Opinion migrations during the one-time version upgrade.
- Preserved all legitimate article-level Opinion redirects.

## 1.3.5

- Added an optional Cloudflare R2/CDN JSON source for contextual internal-link rules.
- Uses a 12-hour transient cache for a valid remote rules file and a short failure cache to avoid repeated requests when a source is unavailable.
- Keeps dashboard JSON as a safe fallback; remote rules are not imported as posts or permanent rule data.
- Limits remote JSON to 1 MB, accepts either a direct array or a `{ "rules": [...] }` envelope, and validates that targets are first-party URLs.
- Added mbstring-safe keyword sorting and safer regex escaping for Bengali variants.

## 1.3.4

- Added render-time contextual internal-link injection for posts, Knowledge Base articles and virtual/reference content.
- Added JSON rules with keyword variants, per-rule enable flags, optional post IDs and a configurable 5–10 link page limit.
- Skips the current article, duplicate target URLs, existing anchors, headings, blockquotes and code-like elements.
- Does not rewrite post content or create a database table; rules are cached in the existing Core settings option and work well with Cloudflare page caching.

## 1.3.3

- Opinion author biographies now support safe HTML, including links, emphasis, paragraphs and line breaks.
- Unsafe HTML is filtered through WordPress KSES before storage and output.

## 1.3.2

- Added per-Opinion author name and short biography fields in the Opinion Section metabox.
- Added a theme-neutral author profile block before Opinion article content, with WordPress author name/bio fallback.
- Kept the feature scoped to singular Opinion posts and compatible with the existing disclaimer/About flow.

## 1.3.1

- Opinion posts are excluded from the main home, category, tag, and search queries.
- Added a per-Opinion “গুরুত্বপূর্ণ মতামত” flag for curated sidebar/shortcode lists.
- Existing `/opinion/` archive and legacy URL behavior remains unchanged.

## 1.3.0

- Added the Opinion custom post type at `/opinion/`.
- Added a Posts bulk action to move multiple articles into Opinion without changing their IDs, authors, dates, featured images, comments, revisions, custom fields, or SEO metadata.
- Stored legacy URLs and added 301 redirects to the new Opinion URLs.
- Added a separate Opinion About This Article disclaimer with per-post override/hide support.
- Added one-time rewrite refresh on activation/update; settings saves do not flush rewrite rules.

## 1.2.0

- Completed compatibility gates for SEO, video, auth, security and performance modules.
- Added the `shongshoy_core_legacy_feature_active` capability filter so legacy wrappers do not silently suspend Core features.
- Security and performance policies now obey their own group toggles.
- Disabled the unsafe generic public `Cache-Control` override; use Cloudflare/server cache rules instead.
- Rank Math schema image replacement now applies only to explicit Core external featured images.
- VideoObject schema is emitted only for recognised video providers.
- Added filter-based Core image variant APIs while preserving the existing Premium theme bridge.
- Preserved option names, shortcodes, metadata keys, hooks and external APIs.

## Included Features

- External featured image metadata and Rank Math social/schema integration.
- Native `((...))` footnotes.
- Native `[toc]` and `[no_toc]` handling with auto insertion.
- About This Article metadata and display rules.
- SEO locale, schema, social image, robots, and SearchAction helpers.
- Basic VideoObject schema for embedded videos.
- Login and registration shortcodes.
- Security and performance policy toggles.
- Compatibility mode to avoid duplicate output while Shongshoy Premium still carries old theme modules.

## Important

Keep **Theme compatibility auto-suspend** enabled while the current Shongshoy Premium theme still contains old `inc/shongshoy` modules. After the theme cleanup removes those modules, Shongshoy Core will automatically take over the persistent features.
