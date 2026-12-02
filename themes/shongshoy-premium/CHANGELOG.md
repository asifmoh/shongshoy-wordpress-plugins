# Shongshoy Premium

## 1.6.13

- Added verified Jetpack 16.4 filters for localized homepage URLs and Shongshoy Core external featured images.
- Made theme breadcrumbs presentation-only and delegated `/llms.txt` output to the configured site provider. SEO migration and redirect state are owned by the companion plugins.
- Serialized homepage image queue updates and background builds. Added bounded retries, owner-checked locks, unique staging files, atomic publication, and limits on downloads, raster processing and disk use.
- Reused WordPress query caching for homepage candidates and skipped pagination counts for fixed-size homepage lists and news tickers.
- Used WordPress defer strategies for frontend scripts and explicit dependencies for the slider, ticker, and menu plugins.
- Added private, no-store responses to authentication pages and hardened request typing and cache administration.

## 1.6.12

- Added a bounded local optimization cache for external featured images rendered on the homepage.
- Generates responsive WebP variants in the uploads directory through a one-image background queue, never during the visible page response.
- Replaces external homepage image `src` and `srcset` only after verified local files exist, retaining the original URL as a failure-safe fallback.
- Added safe-URL checks, MIME validation, download and pixel limits, atomic variant writes, retry throttling and a single-worker lock.
- Added weekly expiry, orphan cleanup, a 64-source/128 MB ceiling and automatic stale-while-revalidate refreshes.
- Replaced the manual Cloudflare filename convention controls with automatic local widths of 320, 480, 640 and 960 pixels by default.
- Added an Appearance admin screen for cache status, background refresh and protected cache clearing.

## 1.6.11

- Added separate Bengali and English Google Programmable Search engines, selected from the active Polylang language with locale and URL fallbacks.
- Added per-language Search Engine ID controls under the existing Language Homepages Customizer section.
- Preserved the existing Bengali search engine and configured English search to use `275d0926c84964460` by default.
- Moved Google CSE loading out of the search template into a validated, asynchronous, search-page-only enqueue.
- Made the search field's accessible label follow the active frontend language.

## 1.6.10

- Synchronized the canonical `style.min-rtl.css` asset used by WordPress with the current RTL stylesheet and restored newer archive, slider and responsive rules on Bengali pages.
- Made Polylang's active language authoritative, with a subdirectory-aware URL fallback for early requests.
- Stopped registering invented Bengali, English and Hindi widget areas when Polylang has no configured languages.
- Hardened legacy author social fields against attribute injection, accepted safe full profile URLs or handles, and added accessible external-link markup.
- Replaced per-request editor Google Fonts calls with bundled local Open Sans assets.
- Replaced timestamp-based admin CSS cache busting with deterministic asset versions.
- Counted anonymous human article views once per twelve hours, excluded bots, previews and logged-in users, and made increments atomic.
- Made the optional PWA markup conditional on real `manifest.json` and `sw.js` files so missing files no longer generate public 404 and console errors.
- Removed the conflicting legacy dark-mode compatibility module from the runtime.
- Removed duplicate theme-side external-image social metadata; Shongshoy Core remains the single persistent owner of that SEO integration.
- Removed unused Customizer upgrade/upsell PHP type registrations while preserving legacy layout identifiers and saved settings required by the site.
- Added a release contract test covering version metadata, RTL delivery, local editor fonts, language resolution and security-sensitive author output.

## 1.6.9

- Corrected the main and RTL stylesheet version metadata so cache invalidation stays consistent after updates.
- Loaded the unminified stylesheet when `SCRIPT_DEBUG` is enabled, while retaining the minified asset for normal production requests.
- Fixed the Elementor widgets asset URL path.
- Made the built-in Service Worker registration and `llms.txt` endpoint work on subdirectory installations and non-`www` domains.
- Preserved the existing layout, ColorMag compatibility hooks, homepage builder, archive views, and multilingual integrations.

## 1.6.8

- Added a dedicated public author archive layout with avatar, language-aware name, biography, profile details, topic interests, article counts and responsive article cards.
- Modernized the logged-in account profile shortcode with the same profile presentation, useful stats, profile actions and empty-field handling.
- Added English display name plus Bengali and English author bio fields to the WordPress user profile screen.
- Added optional compatibility reads for Shongshoy Core author metadata without making the theme depend on the plugin.
- Added profile-save nonce verification and kept all existing author metadata keys intact.
- Added responsive and dark-mode-aware author/profile styling with no major change to the existing site visual system.
- Strengthened Customizer cleanup for remaining ThemeGrill/upgrade promotional controls and links.
- Preserved legacy ColorMag hooks, handles and class names that are required by the current theme runtime; they are compatibility internals, not frontend branding.

## 1.6.7

- Fixed the duplicate-post guard so later homepage sections query for fresh posts instead of receiving a cached list already consumed by the slider or earlier sections.
- Prevented duplicate-filter state from reusing an incompatible transient candidate list within the same homepage render.
- Preserved the intended behavior: a section remains empty only when its category has no unique posts left after the configured earlier sections.

## 1.6.6

- Fixed multilingual homepage category resolution for translated terms whose slugs use a language suffix such as `-en` or `_en`.
- Homepage sections now resolve a submitted base category slug to its active Polylang translation before querying posts.
- Preserved explicit English category slugs while adding a safe fallback for translated Bengali/base slugs.

## 1.6.5

- Fixed language-specific homepage settings that contained only slider values and caused all sections below the slider to disappear.
- Added safe fallback inheritance from the default-language homepage layout when a language has no saved sections.
- Preserved language-specific slider, sidebar, density, accent and section settings when a custom layout is saved.
- Clarified the Homepage Builder language controls so English sections can be configured independently.

## 1.6.4

- Removed Knowledge Base schema output and Knowledge Base Customizer controls from the theme.
- Removed legacy Knowledge Base ordering, metadata injection and archive branching from the theme.
- Removed BasePress/Knowledge Base sources from the homepage builder; the builder now operates on WordPress content only.
- Removed theme-side Knowledge Base search filtering and plugin-asset dequeueing.
- Kept Knowledge Base ownership with the separate Knowledge Base plugin.
- Preserved the independent theme archive, homepage, footer, language-copy and layout systems.

## 1.6.3

- Added per-language frontend UI copy controls for Bengali, English and Hindi.
- Added JSON overrides for archive, search, opinion, footer, directory and empty-state labels.
- Added language-aware Knowledge Base schema defaults and optional per-language schema overrides.
- Removed remaining public-facing hard-coded Bengali labels from archive, search, opinion, footer and legacy post-list output.
- Preserved existing Polylang sidebar, footer, font, homepage and global schema settings.
- Kept Virtual Library behavior unchanged.

## 1.6.2

- Added a Shongshoy Premium archive layout for normal WordPress category and tag pages.
- Added language-aware archive labels for Bengali, English and Hindi pages.
- Preserved the existing Knowledge Base archive branch and legacy archive compatibility behavior.
- Added responsive, dark-mode-aware archive cards with featured images, excerpts, metadata and pagination.
- Replaced visible ColorMag template and editor-palette labels with Shongshoy Premium labels.
- Kept legacy ColorMag hooks, handles and class names required by the theme runtime for compatibility.
