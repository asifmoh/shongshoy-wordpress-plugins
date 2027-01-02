=== Shongshoy Language Core ===
Tags: multilingual, language switcher, editorial workflow, typography, rtl
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 4.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage language editions, connect translations and keep readers in the language they choose.

== Description ==

Each translation is a normal WordPress post, page or term. Writers can connect existing work or open an empty linked draft, then paste a translation prepared separately. There is no automatic translation service, tracking pixel, remote font request or scheduled translation job in this plugin.

* Keep the primary language at the site root. Other editions use a directory such as /de/ or /ar/.
* Use Off, Preparing and Live states. Keep an edition in Preparing while writing its first drafts.
* Pick typefaces for body and headings, size text for desktop and mobile, preview the result, and select reading direction per language.
* Set titles, descriptions, logo attachment IDs, logo widths and navigation menus for each edition.
* Track missing, unpublished, published and trashed translations. See which source articles were edited after their published translations.
* Check saved internal links from the editor. Find a matching post or term by title or ID.
* Offer a context-aware language menu with optional homepage fallback. A house symbol identifies a fallback.
* Add language alternates for available pages and use localized homepage metadata with compatible SEO filters.

== Installation ==

1. Use a single site with pretty permalinks, PHP 8.1 or later and MySQL or MariaDB supporting InnoDB transactions and named locks. Activate individually for each site. Network-wide activation is disabled.
2. On a new installation, set the primary site language in WordPress before activation. Content without an explicit assignment inherits it. The standalone build assumes a fresh language index.
3. Upload the ZIP under Plugins, activate it, and open Languages.
4. Choose a language, set Preparing, review the locale and adjust any typography or menu overrides. Add custom editions with a unique two- or three-letter lowercase code and optional regional suffix. Check for URL collisions with pages, archives and custom routes.
5. On a saved article, use Language & translations to open a linked draft in a new tab. Replace the provisional title, enter the translated text and confirm its slug, categories and featured media. Existing translations can be paired by search or ID. For categories and tags, use the term edit screen.
6. Make the language Live when ready, then publish the drafts. Check the homepage, an article, its links and search. Clear any full-page and edge caches after language or relationship changes.

== Frequently Asked Questions ==

= How do I display the switcher? =

Add [shongshoy_language_switcher layout="dropdown" format="flag_code"] to a shortcode block, widget or template. Supported layouts are dropdown and inline. Formats include code, name, flag_code and flag_name. Use align="left" for a dropdown at the left edge. The menu appears when there is another destination.

= How does automatic menu selection work? =

In secondary languages, an unassigned classic primary menu can use one non-empty matching menu such as English Menu or Menu EN. If several menus match, the theme keeps its normal menu. Select a menu manually to override discovery. Explicitly choosing Theme default turns discovery off. Other menu locations keep their configured assignments.

= How do I review translations? =

In Languages, select a count for the corresponding list of public, password-free originals. Source updated later compares modification dates for published translations and may include minor formatting changes. Review trashed translations before creating replacements. Check saved links looks at the saved article only and lists up to 25 paths to review without requesting those pages or editing the article. An unmatched path can still work through a custom route.

= How are internal links handled? =

On supported frontend content, navigation and widgets, the plugin looks up published translations in batches. The saved HTML is unchanged. Canonical local paths, common post ID URLs, fragments and selected tracking parameters are supported. Foreign URLs, action or signed links, download links, explicit hreflang, unavailable translations, drafts and password-protected targets are left alone. Add data-slc-keep to an anchor to opt out. URLs generated after page load by another script, arbitrary custom redirects and custom virtual pages require their own integration. Each filtered fragment is limited to 500 unique candidate links.

= What is stored in the browser? =

The optional preference stores only the language code under slc.language: followed by the site path in localStorage. A timestamp in sessionStorage limits repeated redirects. A direct return to the bare primary homepage can use that choice. Explicit article URLs, searches, fragments, internal referrals and history navigation take priority. Storage failures leave the menu usable. Disable memory in Languages to stop reading and writing these values. No reader preferences go to the server.

= What is stored in WordPress? =

One prefixed slc_links table holds object IDs, language codes and group membership. The index has unique keys for each object and each language within a group. Small site settings live in slc_config and slc_ready. Links use a request-local lookup cache. No visitor logs, new post-body copies or translation queues are needed. Dashboard counts cover explicit assignments, including drafts. Deactivation and deletion retain the index and settings for recovery.

= Can I use another script or a local font? =

Choose a system stack or enter one local font family, without quotes or URLs. The font must already be installed on the reader's device or loaded by the theme. A locale only selects existing language files. Install the corresponding WordPress language pack if you want translated system strings. Use a theme with RTL support for right-to-left layouts.

= How do I connect a theme or extension? =

Read the included developer notes for hooks and the namespaced API. The REST collections for supported posts and terms accept a lang filter, for example /wp-json/wp/v2/posts?lang=en. Other plugins can implement their own URL rules.

== Translation transfer ==

Open Languages → Import / Export. Export a selection of public Bengali originals with no English link. Import the completed JSON, inspect the preview, and select the drafts to create. Read TRANSFER.md before importing files. English can be Preparing or Live. This tool never publishes or overwrites translations.

== Changelog ==

= 4.2.5 =
* Keep the German and Arabic homepage descriptions and sharing cards when moving from the introductory layout to the theme. Link the app's Knowledge tab to the edition's own knowledge base.

= 4.2.4 =
* Distinguish the German Evolutionstheorie topic from the English Evolution category. Provide local Home and Knowledge Base links when an introductory edition inherits the Bengali menu.

= 4.2.3 =
* The Edition subjects screen has a separate preview for Arabic and German knowledge base topics. It links approved translations and enables each index after verification.
* Introductory homepages link to their knowledge bases. The language switcher retains the index or the corresponding translated topic.

= 4.2.2 =
* Display up to three recent public posts in the language of each introductory home. Link published translations of individual posts from the language menu and hreflang tags.
* Keep the original placeholder on editions without public posts.

= 4.2.1 =
* Keep the Bengali chat launcher and English reading-list dialog off introductory homes. Use the existing language-neutral brand artwork for social previews.

= 4.2.0 =
* Site edition: optional Arabic and German landing homes using the existing language settings, with RTL support and a localized subject index.
* Stage and verify linked category and tag translations without creating posts or pages. Clear the introductory home setting when regular publishing begins.

= 4.1.0 =
* Add selected export and batch draft import with source fingerprints, preview, ZIP and TXT support, progress, duplicate checks, history and guarded undo.
* Keep the existing language index, taxonomy mappings, reader, menu and routing behaviour.

= 4.0.1 =
* Resolve language-specific primary menus, respect manual overrides and flag missing or ambiguous matches.
* Introduce translation progress, linked editorial filters and an on-demand internal link check.
* Preserve the language of direct post and page IDs. Limit alternate links to known translations.
* Avoid duplicate draft actions and redundant lookups. Keep the existing translation index on upgrade.

= 4.0.0 =
* Independent directory routing, indexed translation groups, linked drafts, language-specific typography, browser preferences, localized links and administration tools.
