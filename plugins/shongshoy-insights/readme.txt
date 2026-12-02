=== Shongshoy Insights ===
Contributors: shongshoy
Tags: redirects, broken links, site health, technical SEO, maintenance
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

WordPress-origin redirect management, HTTP error monitoring, link repair and read-only technical SEO diagnostics.

== Description ==

Insights manages custom redirects and checks technical health. Jetpack provides SEO output and analytics. Shongshoy Core owns SEO metadata and settings migration. Shongshoy Polylang Core determines translation URLs and hreflang relationships.

Redirect Manager supports exact, prefix and scoped regex rules with fixed destinations or terminal responses. Exact rules take priority. HTTP statuses include 301, 302, 307, 308, 410 and 451. The plugin accepts Insights JSON and CSV, a restricted set of Apache rules, and the exact redirect sources from a Rank Math JSON export. Review results before applying changes. A Cloudflare CSV export is available for eligible rules.

HTTP Error Monitor groups WordPress-origin responses. Link checks deduplicate targets and resume incrementally. The rendered SEO audit checks published URLs from anonymous HTTP responses and stores findings and fingerprints. The audit never needs access to a traffic analytics account.

== Installation and upgrade ==

1. Back up the WordPress database and existing plugin package.
2. Upload the ZIP through Plugins and choose to replace the previous version.
3. Visit the WordPress dashboard with an administrator account to complete the additive database upgrade. WordPress cron also handles it. Existing exact redirects continue to run while the schema upgrade is pending.
4. Check Redirect Manager and the maintenance queue. Review any older rules that were already marked for review.

The schema upgrade preserves redirects, saved settings and encrypted credential values. Retired analytics data stays available for administrator-approved backup and cleanup. Deactivation and uninstall preserve stored data. Plugin version rollback from schema 6 requires the corresponding 1.2.0 database backup.

== Operation ==

Set the daily maintenance time in Settings. WordPress cron runs bounded jobs. A server with WP-CLI can use wp shongshoy-insights sync, wp shongshoy-insights work and wp shongshoy-insights status.

Origin hit aggregation is off by default. It requires a persistent object cache that supports atomic counters. Cache evictions can reduce totals, and redirects served by an edge cache cannot be counted at WordPress.

The Database Maintenance screen inventories Insights-owned tables. For a retired batch, preview it, download the backup, then approve cleanup. A bounded worker removes approved rows. Redirects, link mappings needed by the plugin, active issues, and integration credentials are protected.

== Changelog ==

= 1.3.0 =
* Removes traffic collectors, analytics connectors, consent reporting, keyword editing, and analytics assets.
* Preserves the existing redirect inventory through an additive schema upgrade.
* Adds scoped prefix and regex rules, terminal responses, origin-only hit aggregation, redirect transfers and rollback.
* Adds rendered diagnostics, bounded origin error logging and reviewed storage cleanup.
