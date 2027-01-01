# 2.0.2 — Redirect destination verification

- Keep section links across same-origin redirects. Honor replacement and empty fragments, and stop carrying fragments at any origin change.

# 2.0.1 — Cloudflare incremental synchronization (development)

- Replace full list PUT with queued POST/DELETE batches, per-batch readback, bounded read retries, preflight destination verification and fail-closed unknown writes.
- Retain ten bounded pre-write snapshots, support empty-list rollback, require origin fallback for changes.
- Raise bounded inventory limit to 8,000 entries with 4 MB job budget. No frontend API calls.
- Add optional cached aggregate Cloudflare HTTP analytics and guarded expired-lease recovery.
- Persist paginated worker readback, normalize percent-escape case, add explicit paused-job abandonment and guarded partial rollback.
- Add opt-in hourly reconciliation, explicit destructive-change opt-in, read-only rule activation/readiness checks, local dirty tracking, bounded backup storage, historical slug and query post-ID candidates.

# 2.0.0 — Cloudflare Edition (draft)

- Add an administrator-only, opt-in Cloudflare Bulk Redirect manager with preview, bounded exact-rule conversion, protected API constants, explicit replacement, asynchronous operation tracking, readback and backup/rollback.
- Keep unsupported rules and existing local engine unchanged; no automatic edge activation or frontend API calls.
- Add read-only GSC Coverage Drilldown CSV candidate review, full diff export and deterministic compile/parser smoke tests.
- Add setup and cutover instructions in docs/cloudflare-setup.txt. Live API and staging validation remain required.

# Shongshoy Insights Changelog

## 1.3.1 - 2026-12-03

- Adds optional GA4 tracking with the previous Measurement ID, Pressidium analytics consent, and duplicate-tag checks. Reports stay in Google Analytics.
- Exports the full retained HTTP error inventory as JSON. Imports reviewed corrections as exact 301 redirects after source and destination checks, keeping HTTP observations intact.
- Adds one-click Insights cache and retention cleanup. Protects redirects, rollback records, active import previews, and unrelated storage.
- Prioritizes due rechecks ahead of new targets, verifies failed HEAD requests with a bounded GET, and adds scan status and a background run action. Excludes password-protected content from link scanning and results.

## 1.3.0 - 2026-12-02

- Removes Insights traffic and search analytics, consent reporting, provider sync jobs, the keyword editor, and tracking scripts. Retains saved credentials and retired data for administrator review.
- Preserves legacy redirect hashes and records. Adds scoped prefix and regex matches, 410 and 451 responses, Bengali path normalization, chain diagnostics, reviewed imports, exports and rule rollback.
- Disables new redirect hit writes by default. Optional origin counts use a persistent cache and an idempotent daily database flush.
- Adds bounded WordPress-origin HTTP error groups, anonymous rendered SEO diagnostics, incremental media and link discovery, and confirmed link repair backed by revisions.
- Adds an Insights-only storage inventory with downloadable cleanup backups and bounded administrator-approved deletion.

## 1.2.0 - 2026-11-28

- Reduces public request work by loading admin and connector code only where it runs. Schedule repair runs from wp-admin or cron. Redirect lookups use the existing unique path hash and skip anonymous hit writes according to the recording rate in Connections. The default 10% sample produces estimated totals.
- Adds bulk paste, row-by-row preview, a shared destination mode and multi-select from Site Health. Explicit edit preserves a rule's ID, enablement, provenance and counters. Database advisory locks serialize rule writes and loop checks. Existing exact JSON and Apache imports remain available.
- Adds an example referrer to grouped 404s, excludes recognized probe paths by default, caches Search Console path visibility on Site Health, and improves link and connector status labels.
- Adds a bounded, grouped HTTP Errors report for WordPress 410 and selected 5xx responses, with an opt-in setting for common client errors. Schema 5 adds one table during activation, authenticated WordPress administration or the cron worker. Existing rows and settings carry forward.

## 1.1.0 Stable - 2026-11-04

- Scoped stability release from the verified 1.0.5 baseline. Replaced the supplied development folder's escaped HTTP method syntax, recursive request wrapper, unfinished auto-repair and unbounded/unredacted logger; the original folder remains untouched.
- Keep schema 4 and all ten existing tables. Reuse jobs for redacted system events, deduplicate repeated messages for five minutes, target 1,000 event rows with bounded deletion and retain the existing 30-day/500-row cleanup. No new DB log table or frontend index introspection/repair.
- Add scheduled connector retry with shared synchronization lock, durable per-connector cooldown, exponential jitter, Retry-After (numeric or HTTP date, capped at 30 days), stale-event/configuration checks and three-failure pause. No sleep or recursive HTTP calls. Authentication/configuration failures are not automatically retried; daily/manual sync remains available after cooldown.
- Add a manager-only paginated/filterable System Events report and read-only, nonced POST database-structure check with a per-user cooldown. Show connector retry state in System status. No global error handler, AJAX rewrite or DDL on ordinary page loads.
- Clean up link-scan checkpoints, wake-ups and manual exceptions when their articles become unpublished, deleted or non-viewable. Preserve previously indexed relations for the existing bounded cleanup process.
- Preserve Rank Math keyword ownership/history, redirect IDs/hits/review flags, provider checkpoints/credentials, consent-gated tracking and the daily queue. Content Map inventory/query/suggestion caps and KB URL association limitations remain explicitly deferred.
- Validate provider-failure handling, secrecy, bounded logs, event recovery, malformed state, orphan scans, existing regressions, native Chrome controls and in-place ZIP upgrade. Only the documented local runtime was executed; no claim of PHP 8.0-8.5 or full live-stack certification.

## 1.0.5 Stable - 2026-11-01

- Built directly from Stable 1.0.4. Retains schema 4, credentials, reporting checkpoints, queue, redirects/hits and existing keyword metadata; no reimport or reset on upgrade.
- Verify the ten-change keyword history before saving a deliberate edit. Keyword, history and active Rank Math primary now commit together in an InnoDB postmeta transaction; failed history/keyword writes roll back rather than report success.
- Inactive Rank Math metadata no longer restricts independent keyword clears or receives Insights writes. Active Rank Math secondary keywords and the 1.0.4 full-editor ownership fix remain protected.
- Apply shared keyword validation when choosing suggestions so commas/overlength candidates are not offered as one-click actions that cannot save.
- Keep the operational score unknown until recent audit/link coverage and configured Google import coverage exist. Missing, stale, interrupted or manually skipped scans cannot create an unsupported healthy score; saved metrics remain visible.
- Replace all-at-once scheduled link discovery with WordPress HTML bookmark checkpoints, bounded write/prune transactions and local continuation workers. Preserve prior relations until parsing completes; changed content restarts its checkpoint. Explicit resource/markup exceptions advance the inventory instead of blocking later posts.
- Add System status scan progress, paused-write Retry and URL-inventory-free scan diagnostics. Pause after three write failures; retain the latest 20 manual exceptions. Automatic scan bounds are 8 MiB content and 5,000 unique links plus a memory-headroom check.
- Add a signed administrator-only Browser tracking check in Connections. It inspects consent/configuration/common tag collisions without loading Google's tag or sending an Insights page view. It is a dry run, not proof of GA4 receipt or anonymous cached-page behavior.
- Make native Dashboard statistics respond to widget width instead of relying only on viewport width; protect text within each metric cell.
- Validate with active/inactive official Rank Math, injected storage failures, multi-step HTML scanning, native AJAX/REST saves, consent states, responsive Chrome and an actual Stable ZIP replacement. Local PHP 8.5.10 is tested; PHP 8.4 and the complete production stack are not jointly tested.

## 1.0.4 Stable - 2026-10-25

- Built directly from Stable 1.0.3. No schema/data/settings migration, connector reset or redirect reimport.
- Reproduced and fixed stale Insights full-editor payloads overwriting Rank Math focus keywords. With Rank Math active the duplicate input is read-only and its save hook refuses even pre-upgrade form payloads. Independent editor saves now require an original value and reject stale changes; unchanged forms do not write.
- Treat an active Rank Math empty/deleted keyword as authoritative; an explicit empty independent value also stays empty. Article filters and duplicate audits use the same ownership, including primary-only SQL values.
- Mirror Rank Math keyword metadata changes/deletions only toward the Insights copy; never write back on ordinary post saves. Refresh cached keyword/overlap rows without discarding the interlink map. A failed mirror produces an editor notice without undoing Rank Math's saved value.
- Preserve intentional Quick Edit/suggestion primary edits and secondary keyword order. Recheck Quick Edit staleness immediately before writing and match its target post ID.
- Add native Dashboard local summary refresh, existing bounded Update now action, queue progress/next-worker time, imported Search Console date coverage and direct broken-link/keyword/top-redirect actions. Refresh is POST-only/nonced/capability checked and throttled; view-only roles do not receive manager actions.
- Correct unresolved reader 404/active redirect counts with redirect execution globally disabled. Cache failed summaries briefly to prevent repeated dashboard reads hammering a failing database; recovery controls remain visible.
- Repair each missing administrator Insights capability independently. Keep existing GA4 consent/collection, provider imports, redirects, URL routing and content unchanged.
- Regression testing includes official Rank Math 1.0.280, native AJAX Quick Edit, actual Rank Math and WordPress REST save/clear sequences, stable-upgrade snapshots, failure injection, durable queue and responsive Chrome layouts. Live PHP 8.4 and the entire production stack are not jointly tested.

## 1.0.3 Stable - 2026-10-12

- Built directly from Stable 1.0.2, not an alpha branch. The plugin folder, database schema 4, settings, reporting/tracking connectors and daily queue remain unchanged.
- Made stored suspected-probe 404s visible rather than silently excluding them even in All. Added path search, request-type filters and 7/28/90-day/all-retained periods; sorting, tabs and pagination retain filters.
- Moved 404 collection to final response status at WordPress shutdown. GET/HEAD REST and normal responses are included; later 200/302 responses and POST requests are not miscounted.
- Retained public WordPress numeric object IDs and redacted REST routes to prevent unrelated query-form 404s collapsing into the homepage. Private query values remain omitted; historical merged records are not fabricated or deleted.
- Prevented root, query, redacted and suspected-probe rows from offering unsafe exact-path redirects or misleading homepage Google visibility. A global redirect switch set to off no longer hides paths as already redirected.
- Tightened probe classification to bounded route segments so ordinary descriptive article slugs do not match sensitive-file substrings.
- Removed the obsolete Verified Rank Math migration panel/button and its repeated bundle read. Existing 379 imported rules, hits, IDs and editorial-review flags remain untouched; generic bulk import, preview and export remain available.
- Added the native Insights Keyword list column and Quick Edit to public content types, including post/page/knowledgebase/opinion. Per-post permissions/nonces, stale-edit checks, malformed-input rejection and fail-closed disabled fields prevent accidental changes.
- Preserved Rank Math secondary keywords and WordPress metadata backslashes. Clearing a primary that would silently promote a secondary is rejected. Full-editor keyword errors are displayed to the administrator.
- Verified the 379-rule Stable upgrade byte-for-byte, all ten table hashes and actual connector state/settings/keyword metadata. Passed 177 integration assertions plus unit, failure-injection and responsive browser tests; details and environmental limits are in docs/test-report.md.

## 1.0.2 Stable - 2026-10-05

- Replaced the shared short web cycle with a durable serial queue: twelve independently budgeted tasks, spaced two minutes apart, started once daily at the existing site-local hour.
- Isolated PageSpeed from Google/Cloudflare imports. Its web request has up to 22 seconds; CLI has up to 55 seconds. Provider latency remains outside the plugin's control.
- Added a recent finalized-day Search Console import with a separate checkpoint, preserving existing historical pagination and preventing overlapping active imports from resetting shared rows.
- Added independent 56-day GA4 site-wide totals backfill without resetting page-level imports. Totals, coverage and the backfill checkpoint commit together.
- Memoized URL-to-post mapping within each import request and used site-calendar dates across DST transitions.
- Added queue progress and per-task jobs. Errors reach the cycle log; recovered interrupted jobs are closed and interrupted tasks have bounded retries.
- Repair missing worker events and retain queue/import checkpoints through deactivation. Added an optional CLI worker command.
- Fixed duplicate Overview rendering caused by two distinct callbacks on the same admin hook.
- Removed misleading summed local snapshots and page-level sessions from metric coverage. Added the PageSpeed measurement date and honest queued/elapsed labels.
- Preserved connection tests on unrelated settings changes; changed provider credentials/identifiers invalidate only that provider's test.
- Added operational checkpoints, date coverage, queue progress and sanitized provider messages to safe diagnostics. Failed reads cannot fabricate zero coverage.
- Kept the plugin directory, schema 4, credentials, editorial data and explicit redirect migration unchanged. No automatic import restart or consent bypass.

## 1.0.1 Stable - 2026-10-04

### Review corrections

- Fixed the actual Google loader's own-runtime collision that could prevent the first GA4 configuration. Existing and late foreign-tag checks remain in place.
- Preserved descriptive long English slugs while retaining opaque-token and sensitive-route privacy filtering. Added explicit reimport guidance instead of deleting old collapsed rows.
- Made audit/engine writes and stale-warning resolution failures visible before checkpoint advancement. Failed map reads preserve the prior map.
- Made Dashboard/admin/article read failures explicit, prevented typed-array failures, and stopped failed exports from inventing empty results.
- Made changed-property restarts transactional across reporting rows, identities and checkpoint options, including option-cache rollback.
- Rejected incomplete nonempty GA4 pages and invalid PageSpeed scores/audits/runtime results, including connection tests.
- Fixed fragment-bearing recheck queues, relative-URL query/path handling and the shared link-edit/discovery time budget.
- Rolled back link relation/target changes if related warning updates fail, and surfaced failed cleanup/local-view inventory reads.
- Corrected site-local calendar windows and combined post URL aliases before traffic-decay comparison.
- Detected proposed-rule cycles during redirect preview and rejected nested malformed import metadata.
- Tightened consent origin validation and refused successful receipts after failed writes.
- Added expired resolved-alert retention, dashboard cache invalidation/versioning, and honest partial/deferred CLI status.

### Validation and compatibility

- Passed 19 PHP test programs, JavaScript unit tests, 66 baseline WordPress integration assertions and 31 additional failure-injection review assertions.
- Exercised Google's actual public loader while blocking all analytics collection beacons. The production account's Realtime ingestion remains a live-site check.
- Passed populated admin tables at four viewport widths, two native Dashboard widths, sorting/filtering and CSV/JSON export workflows.
- Kept schema 4, plugin folder, credentials, rules, metadata and daily scheduling. No automatic historical deletion, third-party SDK or migration-bundle import.
- Local environment: WordPress 7.1.2, PHP 8.5.10, MariaDB 12.0.2. Live PHP 8.4 and the complete production plugin/theme/cache stack were not jointly tested.

## 1.0.0 Stable - 2026-10-04

### Reporting and portability

- Added Article Performance for the complete published inventory, including zero-metric articles, with 7/28/90-day, post-type, title, missing-keyword, no-imported-impressions and low-CTR filters.
- Added full-inventory sorting, 50-row pagination and formula-safe current-page CSV export.
- Added redirect JSON export and credential-free system diagnostics.
- Added an independent editor focus-keyword field; changing the primary keyword preserves existing Rank Math secondary keywords.
- Added complete 404 and cached interlink pagination. All mapped articles are now retained up to the explicit 2,500-article analysis cap, rather than silently truncating the map at 1,200 rows.

### Correctness and bounded work

- Dashboard sessions now come from a separate unsegmented daily GA4 report, not a sum of page sessions. Google trends compare adjacent complete 28-day windows ending at the latest imported date, suppressing misleading comparisons when any day's coverage is missing.
- Normalized page collisions are additive within a transaction; re-import resets its window and is idempotent.
- Added per-row deadlines, shape validation, checkpoint-write verification and engine checks for safe resumable imports. Key rotation invalidates the old token cache.
- Added hashed property/zone ownership and explicit restart behavior to prevent mixing different properties' reporting data.
- Cloudflare now discovers plan retention/window limits, verifies every expected date and metric, and transactionally saves the complete window and checkpoint.
- Full module priority rotates, not just connector priority. Manual sync, restart and settings changes use the same coordinator lock.
- Retention deletes are bounded and deadline-aware; orphan links/targets and stale article warnings are cleaned, and partial work remains visible.

### Editorial and redirect safety

- Import previews never mutate rules. Exact Apache parsing rejects regex metacharacters, conditional rules and unsupported flags. Re-import keeps existing notes, origin, disabled state and hit history.
- Enabling a disabled rule rechecks the active redirect graph. Query/fragment-specific sources are rejected rather than broadened.
- Link repair preserves each anchor fragment, respects another editor's lock, detects changed content and limits scan time. Incomplete report refresh is disclosed after a successful post save.
- Keyword writes validate character count, reject stale cached actions, maintain overlap counts and clear suggestions that now compete with an applied keyword.
- Malformed credential/settings structures return controlled errors rather than array conversion warnings. Short-lived Google token caches are encrypted and malformed encrypted payloads fail closed.

### Release validation

- Tested an alpha.10 in-place upgrade in isolated WordPress 7.1.2, PHP 8.5.10 and MariaDB 12.0.2.
- Added real-database/revision integration tests and actual WordPress admin Chrome tests across desktop, tablet and mobile sizes.
- Fixed table specificity/min-content collapse, mobile overflow, import checkbox sizing and accessible export controls.
- Existing optional, consent-gated GA4 collection remains off by default. Pressidium records and settings are not modified. Instant Indexing remains deferred.
- Database schema stays at version 4. No table rebuild, credential deletion or automatic migration-bundle import is performed by this update.

## 0.1.0-alpha.10

### Independent GA4 collection

- Added a disabled-by-default visitor tracking module, separate from service-account reporting and the numeric GA4 property ID.
- Added strict Measurement ID validation before saving or emitting the loader; only the public ID enters frontend configuration.
- Uses Pressidium's authoritative consent API, including saved consent and expiry/revision validation, with bounded delayed-initialization checks.
- Loads the Google tag asynchronously only after Analytics consent; denial and withdrawal disable this destination. Logged-in users are excluded.
- Checks common active, blocked and deferred Google tags/GTM and queued configuration to avoid configuring a second provider.
- Adds secret-free browser diagnostics and configuration status, disables Google signals/advertising personalization, and strips initial URL query/fragment fields.
- Keeps consent records, cookie-domain settings, Search Console access, encrypted credentials, analytics import, redirects and link editing unchanged.
- Adds PHP behavior tests and JavaScript consent, collision, load-failure and double-page-view regression tests.

## 0.1.0-alpha.9

### Update resilience

- Added a complete dependency preflight before loading any plugin classes.
- An interrupted or incomplete WordPress overwrite now leaves the site running and records the missing files instead of causing a site-wide fatal error.
- Added an administrator-facing recovery notice that identifies the exact files requiring a complete re-upload.

## 0.1.0-alpha.8

### Redirect usage

- Made Source, Destination, Hits and Last used sortable with allowlisted server-side ordering.
- Changed the default Rules order to highest hit count first while preserving all active filters and pagination.

### Keyword intelligence

- Added an Insights-owned focus-keyword field with fallback to existing Rank Math metadata.
- Added a cached Keyword Map covering missing keywords, same-language overlaps, Google impressions/clicks and incoming/outgoing internal-link counts.
- Added distinct keyword suggestions only when Search Console already shows that article for the query.
- Added a protected one-click Replace/Use action that validates the cached suggestion, requires both Insights and post-edit permissions, keeps ten history entries and mirrors Rank Math metadata when present.

### Internal-link intelligence

- Added a bounded daily Interlink Map using shared Search Console intent between same-language articles.
- Existing indexed internal links are excluded, broad queries matching more than eight articles are ignored, and only the strongest 300 suggestions are cached.
- Suggestions remain editorial: the dashboard opens the source article but never inserts anchors automatically.

## 0.1.0-alpha.7

### WordPress Dashboard intelligence

- Added a native WordPress Dashboard widget with a cached operational score, Search Console clicks, GA4 views and sessions, broken links, redirect chains, unresolved 404s, active redirects, PageSpeed and prioritized maintenance links.
- Kept normal Dashboard loads free of external API calls; daily sync refreshes the aggregate and a cold cache performs only bounded indexed database summaries.
- Added clear last-updated, sync and Search Console coverage context with direct links into the full Insights reports.

### Editorial link repair

- Added an inline **Fix link** workflow to Link Checks with nonce, Insights capability and source-post edit permission checks.
- Uses WordPress's HTML Tag Processor to change only matching anchor `href` attributes while preserving Gutenberg comments, blocks, shortcodes and surrounding markup.
- Creates the normal WordPress revision, resolves the removed relation, refreshes discovered links and queues the replacement URL for a new check.
- Suggests a checked final redirect destination and resolves legacy same-site `/archives/{ID}` URLs to the current published permalink when possible.
- Added Issues, Broken, Restricted, Redirected, Healthy and All filters, sortable columns, 50/100/200 row controls and complete pagination instead of a fixed first-100 list.
- Improved Search Console empty states and manual-sync notices so they show import progress, covered date windows and imported row counts instead of implying that a verified connection is missing.

## 0.1.0-alpha.6

### Dashboard tables

- Added allowlisted server-side sorting to the 404 table for path, hits and last-seen time.
- Added sortable domain and highest-impact reference tables, including Articles, Status, HTTP and Last checked.
- Replaced the narrow two-column Reference Health layout with full-width responsive panels so long URLs no longer force headings into one-character columns.
- Added responsive table sizing, explicit 404 column proportions, accessible sort links and visible direction indicators.
- Aggregated duplicate Search Console paths before matching 404 visibility, preventing later rows from replacing earlier clicks or impressions.

## 0.1.0-alpha.5

### Redirect migration and operations

- Added the audited 379-rule Rank Math migration bundle with a fixed SHA-256 integrity check. Three confirmed self-loops remain excluded, six internal chains point directly to their final destinations, and five semantic cases stay visibly marked for editorial review.
- Added bounded JSON and exact Apache `RewriteRule` import with nonce/capability checks, a 2 MB limit, safe-host validation, loop rejection, duplicate detection and conflict-preserving behavior.
- Added redirect pagination, search, state/origin/review filters and per-rule enable, disable and delete actions.
- Added database schema version 4 for import provenance and editorial review metadata.

### 404 workflow

- Replaced the clipped two-column Site Health layout with full-width panels and bounded internal table scrolling.
- Added Unresolved, Redirected and All views. Saved rules remain classified even while global execution is off.
- Added Search Console visibility beside locally recorded 404 paths. This is an evidence cross-check, not a claim that Google exposes a complete 404 API.

### Analytics reliability

- Added isolated GA4 and Search Console manual sync controls plus a non-destructive GA4 checkpoint reset.
- Rotated connector priority between daily cycles so a large Search Console backfill cannot permanently starve GA4.
- Expanded the GA4 connection test to report seven-day views and sessions, and clearly diagnose a connected property returning zero data.
- Added per-source row/date/metric coverage to System Status and ignored GA4 `(not set)` paths.

## 0.1.0-alpha.4

### Connection diagnostics

- Added explicit, non-importing connection tests for Google authentication, Search Console property access, GA4 property access, Cloudflare zone access and PageSpeed.
- Added provider-level configuration, last-tested time and secret-free error details to Connections and System Status.
- Added structural validation for newly submitted Google service-account JSON and invalidated stale test results whenever settings change.

### 404 and media redirects

- Added deterministic R2 suggestions for `/wp-content/uploads/...` 404 paths using a configurable trusted media origin.
- Added a nonce- and capability-protected one-click action that verifies the remote media object before creating an exact 301 rule.
- Extended redirect safety to one configured HTTPS media host while keeping arbitrary external destinations, credentials, nonstandard ports and loops blocked.
- Corrected loop detection so the same path on the trusted media host can be a valid destination.
- Kept saved redirect suggestions visible as unresolved while redirect execution remains globally disabled.

## 0.1.0-alpha.3

### Data reliability

- Prevented GA4 path and Search Console URL normalization collisions from overwriting earlier rows. GA4 now requests provider-aggregated `pagePath`; Search Console collisions are summed before storage, with weighted average position for query rows.
- Made additive Google import windows retry-safe by resetting a new window once and committing each result page with its pagination checkpoint in one database transaction.
- Required Cloudflare to return the configured zone and every expected day before advancing its checkpoint.
- Added `complete`, `partial`, `deferred` and `error` states to local view snapshots, content audits and link scans; the master job status now reflects unfinished local work.

### Link and reference health

- Resolved `broken_link` and `redirect_chain` insights when the corresponding link is removed from a post.
- Enforced the shared execution deadline before every post discovery pass and every outbound link request. The cursor advances only through completed posts.
- Initialized new post-to-link relations from an already checked shared target instead of incorrectly showing them as pending.

### Scheduling

- Replaced the fixed 24-hour recurring event with a self-rescheduling single event calculated in the WordPress site timezone, preserving the configured local hour across DST changes.

### Privacy and security

- Renamed consent reporting to **Approximate consent events** and documented that anonymous browser events do not prove unique users, legal consent or banner compliance.

### Migration and diagnostics

- Added database schema version 3.
- The migration now fails safely when the link-target migration query fails and verifies critical columns and indexes before recording the new schema version.
- Added regression coverage for additive imports, weighted Search Console positions, module-level job status and Europe/Berlin DST transitions.

This remains a staging alpha. Live WordPress activation, real API credentials and production-theme/cache compatibility have not been validated in this local environment.
