# Shongshoy WordPress Plugins and Theme

## German and Arabic homepages · 2 January 2027

[Shongshoy Premium 2.4.4](backups/2027-01-02-edition-homepages/shongshoy-premium-v2-2.4.4.zip) · [Shongshoy Language Core 4.2.5](backups/2027-01-02-edition-homepages/shongshoy-language-core-4.2.5.zip) · [SHA-256 checksums](backups/2027-01-02-edition-homepages/SHA256SUMS)

German and Arabic now use the same Homepage Builder as the other editions. Language Core keeps the localized sharing cards and app knowledge base links. The theme localizes dates, counts and reading controls. Homepage layouts, menus and widgets remain in WordPress. The introductory layout can be restored in Languages for each edition.

## Primary navigation · 2 January 2027

[Shongshoy Premium 2.4.3](backups/2027-01-02-primary-navigation/shongshoy-premium-v2-2.4.3.zip) · [SHA-256 checksum](backups/2027-01-02-primary-navigation/SHA256SUMS)

The brand takes readers home in each language. The primary menu omits the duplicate Home entry in both saved and generated menus. Footer links, the standalone Home tab and the saved menu definitions remain unchanged.

## Full-width header · 2 January 2027

[Shongshoy Premium 2.4.2](backups/2027-01-02-full-width-header/shongshoy-premium-v2-2.4.2.zip) · [SHA-256 checksum](backups/2027-01-02-full-width-header/SHA256SUMS)

A compact full-width masthead at the previous logo row height serves all five editions, including the Arabic and German introductory pages. Search and language controls overlay the artwork. The standalone app keeps its compact sticky toolbar and all original icons. The classic logo row is available under Appearance → Customize → Header banner.

## Header logo correction · 2 January 2027

[Shongshoy Premium 2.3.9](backups/2027-01-02-header-logo/shongshoy-premium-v2-2.3.9.zip) · [SHA-256 checksum](backups/2027-01-02-header-logo/SHA256SUMS)

Replaces the original wordmark in its existing header link with the responsive R2 images. Removes the extra 2.3.8 banner row. The site favicon, PWA icons, language home links and text-only editions retain their previous behavior. To restore the original image, turn off the setting in Appearance → Customize → Header logo images.

## Responsive header banner · 2 January 2027

[Shongshoy Premium 2.3.8](backups/2027-01-02-header/shongshoy-premium-v2-2.3.8.zip) · [SHA-256 checksum](backups/2027-01-02-header/SHA256SUMS)

Appearance → Customize → Header banner controls visibility and three responsive image URLs. The logo, favicon and PWA icon files are unchanged. The package references Cloudflare R2 artwork from assets.shongshoy.com.

## Arabic and German knowledge bases · 2 January 2027

[Release packages and restore instructions](backups/2027-01-02-knowledge-base/) · [SHA-256 checksums](backups/2027-01-02-knowledge-base/SHA256SUMS)

Knowledge Base 2.0.9 and Language Core 4.2.4 add the Arabic and German knowledge bases, with 41 linked topics in each language, localized search and introductory homepage links.

## First Arabic and German posts · 1 January 2027

[Language Core 4.2.2](backups/2027-01-01-first-posts/shongshoy-language-core-4.2.2.zip) · [SHA-256 checksum](backups/2027-01-01-first-posts/SHA256SUMS)

Install over 4.2.1 to show the three latest public posts per language on the introductory homes and link available article translations in the language menu and hreflang tags. No new database tables or settings are required. Reinstall 4.2.1 to restore the previous landing pages.

[Shongshoy Core 1.7.1](backups/2027-01-01-first-posts/shongshoy-core-1.7.1.zip) localizes German article controls, references, editorial information and the virtual policy page. It formats Arabic and German byline dates without changing stored timestamps. Install over 1.7.0. Both ZIPs use the checksum file above.

## Arabic and German editions · 1 January 2027

[Language Core 4.2.1, setup and rollback](backups/2027-01-01-editions/) · [SHA-256 checksum](backups/2027-01-01-editions/SHA256SUMS)

Install this version over Language Core 4.1.0 from the full snapshot below. Both introductory homepages use the existing theme artwork. The plugin includes the localized category and tag catalogue.

## January 2027 link maintenance

[Knowledge Base 2.0.7 and the Insights redirect import](backups/2027-01-01-redirects/) · [SHA-256 checksums](backups/2027-01-01-redirects/SHA256SUMS)

Knowledge Base 2.0.7 supersedes 2.0.6 in the full snapshot below. It restores native RSS2 on canonical article and category URLs. The dated CSV contains only public URL mappings added in this update.

## Full backup · 1 January 2027

[Installable ZIPs and verification notes](backups/2027-01-01-policy/) · [SHA-256 checksums](backups/2027-01-01-policy/SHA256SUMS) · [Plugin source](current/plugins/) · [Premium v2 source](current/themes/shongshoy-premium-v2/)

The snapshot covers 14 custom plugins and the active theme. Updated releases include Core 1.7.0, Knowledge Base 2.0.6, Reference Library 1.0.3, SEO Bridge 1.0.5 and Premium v2 2.3.7. The database and uploads are backed up separately.

## Historical packages and releases

The entries below describe earlier snapshots. Use the dated backup above for the current site.

| Plugin | Version | Installed entry point |
| --- | --- | --- |
| Shongshoy Core | `1.5.7` | [`shongshoy-core/shongshoy-core.php`](plugins/shongshoy-core/shongshoy-core.php) |
| Shongshoy Knowledge Base | `2.0.2` | [`shongshoy-knowledge-base/shongshoy-knowledge-base.php`](plugins/shongshoy-knowledge-base/shongshoy-knowledge-base.php) |
| Shongshoy Insights | `1.3.1` | [`shongshoy-insights/shongshoy-insights.php`](plugins/shongshoy-insights/shongshoy-insights.php) |
| Shongshoy Language Core | `3.9.2-shongshoy.18` | [`polylang/polylang.php`](plugins/polylang/polylang.php) |
| Shongshoy Reference Library | `1.0.1` | [`shongshoy-reference-library/shongshoy-reference-library.php`](plugins/shongshoy-reference-library/shongshoy-reference-library.php) |
| SS Share & Print Pro | `2.2.1` | [`ss-share-print-pro/ss-share-print-pro.php`](plugins/ss-share-print-pro/ss-share-print-pro.php) |
| Shongshoy AI | `1.0.0` | [`shongshoy-ai/shongshoy-ai.php`](packages/shongshoy-ai/shongshoy-ai/shongshoy-ai.php) |

The [plugin release](https://github.com/asifmoh/shongshoy-wordpress-plugins/releases/tag/plugins-2026-12-03) contains the six installable ZIPs and SHA-256 checksums. Each ZIP preserves the plugin’s installed directory and entry point.

Shongshoy Reference Library succeeds the previous Virtual Library. See the [replacement instructions](plugins/shongshoy-reference-library/UPGRADE.md) and the [previous release](https://github.com/asifmoh/shongshoy-wordpress-plugins/releases/tag/initial-plugins) for rollback ZIPs. Its indexed data stays in Cloudflare R2.

Each plugin retains its upstream notices and the license information distributed with its source.

## Shongshoy AI

[Installable ZIP, Cloudflare Worker bundle and SHA-256 checksums](https://github.com/asifmoh/shongshoy-wordpress-plugins/releases/tag/shongshoy-ai-1.0.0) · [Deployment guide](packages/shongshoy-ai/DEPLOYMENT.md)

## Theme

[Shongshoy Premium 1.6.13 source](themes/shongshoy-premium) · [Installable ZIP and SHA-256 checksum](https://github.com/asifmoh/shongshoy-wordpress-plugins/releases/tag/premium-1.6.13)
