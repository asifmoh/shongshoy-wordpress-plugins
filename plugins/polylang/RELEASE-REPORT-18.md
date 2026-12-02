# Shongshoy Language Core 3.9.2-shongshoy.18

## Security and source

The release uses Polylang 3.9.2, the stable version published on WordPress.org at the time of review. All 544 files matched the official 3.9.2 SHA-256 manifest. All 537 files of the official 3.8.7 comparison archive matched its manifest. Eight key hardening files in the release were byte-identical to official 3.9.2. The verified source includes the private/draft metadata access, block XSS, restricted deserialization, post-type authorization, and sticky propagation fixes. [Upstream changelog](https://wordpress.org/plugins/polylang/#developers) · [Patch inventory](SECURITY.md)

Shongshoy’s changes close the public initialization bypass, bound domain and Worker requests, check translation authorizations at the object level, constrain custom deserialization to primitive values, and scope short draft-write locks to the database connection. The administrator status screen reports the actual upstream version and checks WordPress.org on request. The package retains GPL and dependency notices.

The WordPress connector confirmed that production currently runs .17 and Jetpack 16.4. The live REST index exposes the Core Abilities namespace introduced in WordPress 6.9, which is consistent with meeting the WordPress 6.8 minimum. The available production interfaces did not expose the exact PHP version or a Site Health report. Confirm PHP 7.4 or newer in Site Health before replacement. [Production REST index](https://www.shongshoy.com/wp-json/) · [WordPress 6.9 developer note](https://make.wordpress.org/core/2025/11/10/abilities-api-in-wordpress-6-9/)

## Architecture and compatibility

The established bridge now supplies site identity and switcher destinations as data and retains its language, relationship, translated-ID, home URL and translatability methods. The site identity adapter uses WordPress’s option cache and the bridge’s language context. Existing logo IDs, retina IDs and widths remain available through the normal theme integration. Jetpack receives localized defaults through its own filters. The Rank Math adapter is conditional and is independent of the Jetpack path. The browser and Cloudflare workflows stay admin-only.

Upstream routing, translation storage, language queries, hreflang, menus, REST, widgets, translated strings, block integration, WPML and general plugin compatibility are retained. The activation wizard and Pro previews remain disabled. Their classes stay available for compatibility. See [UPSTREAM.md](UPSTREAM.md) and [DIFF-REPORT.md](DIFF-REPORT.md).

## Local verification

- WordPress 7.1.2, PHP 8.5.10 and MariaDB 12.0.2. The fixture used the supplied .17 ZIP, Premium 1.6.13, Core 1.5.0, Insights 1.3.0, Knowledge Base 2.0.0, Virtual Library 1.14.14, Jetpack 16.4 and Rank Math 1.0.280.
- A clean representative snapshot preserved the four language and relationship taxonomies, translation links, existing post IDs and content digests, Shongshoy options, and database table inventory after WordPress recorded the 3.9.2 upgrade.
- The Bengali and English homepages, paired posts and pages, categories, tags, search, feeds, REST, Knowledge Base index, and Virtual Library root returned the same status before and after the upgrade. Reciprocal hreflang, canonical URLs and manually authored Jetpack titles passed on paired posts. The English REST index returned its explicit locale identity. Rank Math-on and Rank Math-off requests retained the English permalink and hreflang. The Insights fixture redirect retained its 301 destination. Rollback restored the original .17 package and its matching database snapshot.
- Role checks covered Contributor, Author, Editor, Administrator, and anonymous access. Tests confirmed nonce enforcement, the published-translation guard, linked drafts, legacy primitive decoding, secret encryption, and M2M100 protocol handling using a local HTTP stub.
- Ten warm, matching English article requests per build measured a median of 79 SQL queries in .17 and 76 in .18. Direct identity queries fell from two to zero per request. Frontend external requests stayed at zero. Median localhost time in the final matched run was 36.1 ms in .17 and 32.2 ms in .18. Treat the timing as a fixture result.

## Remaining checks and roadmap

The Knowledge Base 2.0.0 root printed two descriptions with Jetpack enabled and advertised its own sitemap. Virtual Library 1.14.14 printed two descriptions and two robots directives on its root. Both overlaps were observed on .17 and .18. The two companion plugins retain their output ownership and require separate provider coordination. Standard WordPress sitemap output was disabled by Jetpack in the fixture.

The fixture was synthetic. It did not cover a full production database, actual Cloudflare edge cache behavior, a live Worker, the browser’s native Translator API, all menu and widget configurations, all standalone Knowledge Base/Virtual Library routes, or all licensed integrations. The production plugin list still showed Core 1.4.5 at the time of the read-only compatibility check. No production settings, plugin files or activation states changed.

For further independence, move companion call sites onto the existing bridge first. Then validate WordPress-native storage adapters against multilingual snapshots and remove dormant upstream code only where equivalent behavior and rollback have been demonstrated.
