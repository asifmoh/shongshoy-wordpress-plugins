=== Shongshoy Insights ===
Contributors: shongshoy
Tags: redirects, broken links, site health, technical SEO, maintenance
Requires at least: 6.5
Requires PHP: 8.0
Stable tag: 2.0.2
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

WordPress-origin redirect management, HTTP error monitoring, link repair and read-only technical SEO diagnostics.

== Description ==

Insights manages custom redirects and checks technical health. Jetpack provides SEO output and its own statistics. Insights can optionally load the existing GA4 web tag after consent. Shongshoy Core owns SEO metadata and settings migration. Shongshoy Polylang Core determines translation URLs and hreflang relationships.

Redirect Manager supports exact, prefix and scoped regex rules with fixed destinations or terminal responses. Exact rules take priority. HTTP statuses include 301, 302, 307, 308, 410 and 451. The plugin accepts Insights JSON and CSV, a restricted set of Apache rules, and the exact redirect sources from a Rank Math JSON export. Review results before applying changes. A Cloudflare CSV export is available for eligible rules.

HTTP Error Monitor groups WordPress-origin responses and exports all retained observations as JSON. Fill in redirect_to on 404 rows to propose redirects. Preview and approve the upload, then WordPress cron verifies sources and destinations in batches. The upload supports files up to 16 MB, subject to server and memory limits, with up to 500 corrected rows per upload. Link checks deduplicate targets and resume incrementally. The rendered SEO audit checks published URLs from anonymous HTTP responses and stores findings and fingerprints. The audit never needs access to a traffic analytics account.

== Installation and upgrade ==

1. Back up the WordPress database and existing plugin package.
2. Upload the ZIP through Plugins and choose to replace the previous version.
3. Visit the WordPress dashboard with an administrator account to complete the additive database upgrade. WordPress cron also handles it. Existing exact redirects continue to run while the schema upgrade is pending.
4. Check Redirect Manager and the maintenance queue. Review any older rules that were already marked for review.

The schema upgrade preserves redirects, saved settings and encrypted credential values. Retired analytics data stays available for administrator-approved backup and cleanup. Deactivation and uninstall preserve stored data. Plugin version rollback from schema 6 requires the corresponding 1.2.0 database backup.

== Operation ==

Set the daily maintenance time in Settings. WordPress cron runs bounded jobs, including HTTP corrections, one-click cleanup and requested link scans. A server with WP-CLI can run due events using wp cron event run --due-now. The wp shongshoy-insights sync, work and status commands manage the daily Insights queue.

In Settings, enter or reuse the GA4 Measurement ID and enable the GA4 option. Insights loads the tag after Pressidium analytics consent, skips logged-in visitors and honors browser Global Privacy Control. The option starts disabled, including when a legacy ID was saved. Clear the public page cache after changing tag settings. View reporting in Google Analytics.

Origin hit aggregation is off by default. It requires a persistent object cache that supports atomic counters. Cache evictions can reduce totals, and redirects served by an edge cache cannot be counted at WordPress.

The Database Maintenance screen inventories Insights-owned tables. Clear Insights caches and expired data removes cached sitemap diagnostics, expired transients, and stale records under the configured retention policies. For a retired batch, preview it, download the backup, then approve cleanup. A bounded worker removes approved rows. Redirects, link mappings needed by the plugin, active issues, and integration credentials are protected.

== Changelog ==

= 1.3.1 =
* Adds optional, consent-gated GA4 page-view tracking using the previously saved Measurement ID.
* Exports all retained HTTP errors as JSON and accepts reviewed, verified 404 corrections as new redirects.
* Adds one-click Insights cache and retention cleanup, including expired database transients on sites with an external object cache.
* Prioritizes due link rechecks, verifies HEAD-only failures with GET, displays scan state, and excludes password-protected content.

= 1.3.0 =
* Removes traffic collectors, analytics connectors, consent reporting, keyword editing, and analytics assets.
* Preserves the existing redirect inventory through an additive schema upgrade.
* Adds scoped prefix and regex rules, terminal responses, origin-only hit aggregation, redirect transfers and rollback.
* Adds rendered diagnostics, bounded origin error logging and reviewed storage cleanup.


== Cloudflare Redirects 2.0.0 ==
Opt-in manual preview, dedicated list synchronization, asynchronous status/readback and guarded backup/rollback. See docs/cloudflare-setup.txt. Existing local engine remains unchanged.

Read-only Search Console Table.csv review (up to 1,000 URLs), with existing mapping, media and unique published-slug candidates. No automatic creation. Download full Cloudflare preview/diff before applying.

2.0.1: incremental approved sync queue, bounded asynchronous batches, destination checks, versioned snapshots, empty rollback, read retries and conflict detection. Local fallback must stay on during mutations.

Optional hourly auto-reconciliation (explicit wp-config flags), remote-rule activation/readiness checks, historical slug and post-ID 404 candidates. Backups have an aggregate 8 MB budget.

Optional zone analytics summary using a separate Zone Analytics Read token, with 15-minute refresh limit. Stale lease recovery and external edge check script are included.
