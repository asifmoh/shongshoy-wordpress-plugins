=== Shongshoy Premium ===
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 2.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Editorial site edition for Shongshoy.

== Updating an existing 2.0.x or 2.1.x installation ==
Keep a backup and your previous theme ZIP. In Appearance > Themes > Add New Theme > Upload Theme, choose shongshoy-premium-v2-2.4.4.zip, then Replace current with uploaded. The folder stays shongshoy-premium-v2. Existing settings and homepage layouts remain in place. Refresh builder tabs, purge site and CDN page caches and reopen the installed app online.

== Bengali typography ==
Bengali pages, articles, Knowledge Base and the post editor use Shongshoy Bangla by default. The five local WOFF2 faces are Regular, Italic, SemiBold, Bold and Bold Italic. The theme preloads the regular face for the default Bengali reading style. No separate font installation is needed. The theme keeps the English defaults and uses system fallbacks for Arabic.

An explicit font choice can override the default. In Appearance > Customize > Shongshoy settings > Language Homepages, select Theme default or Shongshoy Bangla for both Bengali body and heading fonts. If using a font override in Shongshoy Language Core, select the theme default there. Check any additional CSS that forces a different family. Default Bengali article text is 22px on desktop and 20px on mobile with normal browser settings. Reader size controls still apply.

== Homepage sources ==
Select Category or Tag separately for the slider, highlights, digest, text lists and directories. Type at least two characters and choose a suggestion or enter a slug. Leave a single filter blank to show recent posts. The directory takes comma-separated slugs. Latest Articles always shows recent posts. More links on filtered lists and digests can use the appropriate archive. Existing category layouts remain valid. Save each language separately. The app landing page retains its editorial feed.

== Layout ==
Appearance > Homepage Builder controls the slider, highlights and topic sections by language. The default lead terms are sticky and sticky-notes. Add translated terms or select other categories. If nothing matches, the front page shows a post grid. Appearance > Customize > Reading and layout controls the cover, sidebar and link color. Use the site identity settings to supply a logo. For ordinary posts on desktop, the maximum article width, right sidebar width, gap and horizontal padding default to 1264, 320, 16 and 36 pixels. The site width is the outer limit. These controls do not apply to KB pages or the installed app. No additional CSS is required.

== App ==
Use HTTPS and pretty permalinks. The header offers installation when enabled in Customize > Shongshoy PWA. Remove any obsolete hand-written install links in saved widgets or menus. The app drawer includes recent offline articles, a delete control and a dark mode control. For installation, configure a square Site Icon at least 512 pixels wide or keep the site artwork. The knowledge base and chat tabs use the site's existing plugins. Do not install a second app worker on the same scope.

The installed app loads ten older public posts at a time as the reader approaches the bottom of the home feed. A button can also request a batch or retry after a network error. Earlier results stay visible. A new batch needs a connection.

Exclude ?shongshoy_pwa=worker, manifest, feed, offline and profile requests from full-page caching. Preserve the JavaScript and manifest response types, Service-Worker-Allowed and X-Shongshoy-PWA-* headers. Do not cache personalized or signed-in pages at the CDN. Purge old HTML, CSS and JavaScript after deployment. On iOS and Android test the app on HTTPS, switch language, open an article twice online, then reopen it offline. Test login, logout, drawer, AI back navigation, search and the disabled-app setting.

== Data and services ==
The browser stores appearance locally and may cache up to 60 eligible pages plus home, 100 images, 60 static resources and the app shell. Cached pages expire after seven days on access. The drawer lists up to 12 items. A version upgrade retires incompatible page caches. Other users of the same device may see offline reading history. Clear site data before sharing a device. For personalized surfaces return false on shongshoy_allow_offline. Disable the app and allow existing browsers to receive the retirement worker before switching themes. A device which does not revisit may need its site data cleared manually.

Web and app forms submit the s parameter to the site's WordPress search in the current language. The theme references the site's original Tiro Bangla and ShobujNolua font files at https://assets.shongshoy.com/Fonts/. These files are served separately and are not redistributed in the ZIP. It retains account forms and user metadata, registration and login protections and optional server-side homepage image caching. Check registration permissions and privacy notices before deployment.

== Font credits ==
Shongshoy Bangla 1.1.0 is a modified font based on the supplied Kalpurush Plus source, derived from Kalpurush by Md. Tanbin Islam Siyam, Avro Font Project, OmicronLab, with Latin forms from Gentium (SIL). The bundled font files are licensed under SIL OFL 1.0. Keep assets/fonts/shongshoy-bangla/OFL.txt and CREDITS.txt with the fonts.

== Credits ==
Copyright 2026 Asif Mohiuddin / Shongshoy. PHP, JavaScript, CSS, translations and inline UI paths are distributed under GPLv2 or later. This edition uses newly written theme templates and styles and adapts the project's existing Shongshoy homepage, localization, account, author, image cache, SEO and PWA modules. The app installation handler includes changes from the project's 1.7.2 revision. Existing assets/pwa/icon*.png artwork comes from the site's 1.7.1 package. Its independent redistribution rights have not been verified. This is a site build, not the public theme submission. See LICENSE.txt for the license text.

== Reader tools ==
The Reading list keeps at most 50 article titles and links in local browser storage, only on explicit bookmark clicks. These links can be removed in the reading list dialog. Saved links do not guarantee offline storage. Text size is a preference in this browser. The progress bar does not log the reading history. Preview uses the same browser storage as the site. No worker registration or installation is attempted in the Customizer. Do not select Publish while testing. The desktop Install app action appears in the header navigation. On a phone expand the header menu first.

== Changelog ==

= 2.4.4 =
* Localize German and Arabic homepage dates, article counts, reading tools, app controls and footer labels. Keep the existing masthead, icons and other editions.

= 2.4.3 =
* Remove the redundant Home link from the primary navigation when the brand links home. Keep the first content link visible on mobile in every edition.

= 2.4.2 =
The mobile controls leave room for the illustrations and the app menu uses a high-contrast icon. Compact full-width responsive masthead with overlaid search and language controls. Uses the same artwork on introductory language homes and in standalone mode. The toolbar remains compact while scrolling in the app. Existing favicon, app icons and language routes are preserved. Disable the banner under Appearance > Customize > Header banner to restore the classic logo row.

= 2.3.9 =
* Remove the separate banner row and the introductory home banner hook. The existing header logo link now displays one responsive image on editions using the original Bengali or English wordmark.
* Appearance → Customize → Header logo images controls the three URLs and can restore the original logo. Site icon and standalone app navigation are unchanged.

= 2.3.8 =
* Add responsive header artwork with separate desktop, tablet and phone URLs in Appearance → Customize → Header banner.
* Share the artwork across the multilingual homepages, normal theme pages and standalone mode. Retain the existing brand and application icons.

= 2.3.7 =
* Display article type, publication and revision dates, research methods, correction links and optional public updates. Use logical spacing for RTL.

= 2.3.6 =
* Use the active light or dark palette for sidebar text and citations. Increase the touch area for carousel author links.

= 2.3.5 =
* Keep the original GD source valid across image sizes. Validate generated files, ownership of cache locks and staging cleanup.

= 2.3.4 =
* Preload the lead image with the displayed sizes and responsive sources. Use the same render pass for the headline area.

= 2.3.1 =
* Keep TOC state, SEO tags and Knowledge Base URLs under their respective plugins.

= 2.3.0 =
Responsive carousel, stable mobile navigation, dates, search summaries, collapsed contents, image recovery, Jetpack structured data and localized KB sitemap URLs.

= 2.2.0 =
* Set Shongshoy Bangla as the Bengali default and load local webfonts in the site, editor and app. Keep existing language and font choices.
* Preserve bold text inside article links. Adjust line spacing and heading weights in articles and homepage features.
* Exclude password-protected posts from [all_posts_list] and share Unicode-aware reading time between the list and articles.
* Preserve the language of the app profile page and improve mobile spacing and Knowledge Base controls.

= 2.1.0 =
* Load older posts as readers scroll the app home feed, with retry, language filtering and duplicate protection.
* Share title and heading styles, prose links, font size controls, reading progress and bookmarks across articles and Knowledge Base.
* Adjust article link colours separately for light and dark themes. Preserve keyboard focus cues.
* Add per-section tag or category sources, editor suggestions, taxonomy-aware archives and safeguards against incomplete or stale homepage submissions.
* Keep the active directory and previous category fields. Avoid loading the homepage layout on unrelated pages.

= 2.0.4 =
Restore the site's 1.7.1 typography, heading accents, logo and navigation dimensions. Add four desktop post controls, keep the reader size buttons and use native WordPress search throughout. Retain the existing theme directory.

= 2.0.3 =
In the app, the selected story and recent stories now display cover images. Scroll the row of links to browse the current language’s sections. The web view leaves app cover markup inert. On small screens the share buttons use a four-column grid. ZIP members use standard 0644 file permissions.

= 2.0.2 =
Use natural cover proportions for external featured images. Fold the AI launcher into the mobile header or compact menu and into the reading toolbar. Improve the contents toggle, small-screen share layout, mobile language menu, slideshow labels and dark mode on first paint.

= 2.0.1 =
Dedicated install directory shongshoy-premium-v2. Language-aware sidebar mapping, inline language switcher, centered identity, searchable navigation, deferred carousel media, local reading list, font controls, quick return to contents, reading time, author biographies, profile and opinion layouts, Bengali digits and native comment styling.

= 2.0.0 =
New presentation layer, responsive navigation and article layouts, lighter homepage queries, header installation, bounded offline history, cache invalidation and an offline drawer.
