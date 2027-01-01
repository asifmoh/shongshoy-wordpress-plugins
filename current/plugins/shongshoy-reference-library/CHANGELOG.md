# Shongshoy Reference Library

## 1.0.1

- Fixes Bengali tafsir reading width and replaces cramped surah pills with responsive links.
- Resolves shared ayah commentary, including Ibn Kathir 2:285–286.
- Omit next-ayah links at the end of each surah and return HTTP 404 for invalid ayah numbers.

## 1.0.0

- New installed basename `shongshoy-reference-library/shongshoy-reference-library.php`.
- Keeps legacy option names, permalink rules and public page routes.
- Adds checksum-verified reads from the versioned R2 catalog with legacy-source fallback.
- Improves mobile reading, navigation and commentary presentation.
- Keeps the earlier reference-number and Google search while the standalone full-text search index is pending.

## Prior Shongshoy Virtual Library releases

# Shongshoy Virtual Library

## 1.14.14 - 2026-10-17

- Make schedule setup idempotent: preserve a healthy recurring event and update a legacy one-shot at its existing timestamp, avoiding the clear/clear/reschedule sequence during patch upgrades.
- Coordinate plugin scheduling mutations with a short-lived option lock. Request WP_Error results, record core cron reschedule/unschedule failures for this plugin only, and back off failed schedule writes for five minutes. Keep the five-minute recurring safety job as the fallback when continuation scheduling fails.
- Increase continuation spacing to one minute. Keep purge batches at 500 files and normal sweeps at 1,000 files, with a four-second processing target checked per entry rather than only after a whole shard. Use sorted filename checkpoints inside the current directory; scan legacy flat entries too. Slow individual filesystem calls are not preemptible.
- Stream only the serialized expiration prefix, with a gzip read filter for compressed cache, instead of reading and deserializing large reference values in the janitor.
- Keep incomplete/failed purge state for later safety runs, preserve recent temporary writes, validate persisted eviction paths, reject symlink cache roots/shards and compare file identity before deletion.
- Show actual cleanup scheduling, overdue, partial, pending and error states, last batch time/status and last completed cleanup time. Failed queue writes no longer show the success notice.
- Do not replay historical source/module migrations or purge useful cache when upgrading from 1.14.13. Retain queued purge requests, stored sources, custom labels and settings. Older shard-only scan checkpoints restart once with the new directory/filename cursor.
- Pass the existing remote size ceiling plus one sentinel byte to the WordPress streaming HTTP transport, so oversize rejection also bounds the download itself.
- Preserve all public routes, Bengali library language selection, translated article behavior, templates, JavaScript and CSS from 1.14.13.

The reported `could_not_set` error means WordPress could not save its cron option. This release reduces plugin schedule churn and makes failures recoverable/visible; persistent database, object-cache or hosting write failures still require server-side investigation. No unrelated cron entries, uploads, books, posts or settings are deleted.

## 1.14.13 - 2026-10-07

- Select the configured `bn` Polylang language for Bengali-only library routes, including prefixed URLs awaiting their existing canonical redirect. Leave normal frontend, admin, REST and AJAX language selection unchanged.
- Short-circuit the virtual main query without pretending it is a real singular post. This prevents the newest article from contaminating the page's language, shortlink, feeds, REST discovery, body classes and translation links.
- Return only the library's own Bengali canonical URL as its translation URL. Hide missing translations in the switcher and suppress fictitious alternate-language metadata.
- Normalize request paths against the WordPress home path for subdirectory installations.
- Fix double-escaped custom Books base matching, including hyphenated and URL-encoded slugs.
- Load WordPress' temporary-file helper before streamed downloads on public requests. Previously a cold-cache visit could fatally call an undefined `wp_tempnam()` function.
- Keep source options, stored content, canonical library paths and all cache cleanup, limits, compression and lock safeguards from 1.14.12.

## 1.14.12 - 2026-09-21

### Cache lifecycle and reliability

- Replaced the chained one-shot file-cache janitor with a self-healing five-minute recurring schedule plus bounded continuation jobs.
- Changed manual cache clearing to a queued 500-file batch process, eliminating the unbounded `admin-post.php` deletion that could exceed PHP's execution-time limit.
- Added an atomic cleanup lock and ten-minute stale-lock recovery for overlapping WP-Cron requests.
- New cache files are distributed across 256 deterministic hash shards instead of accumulating in one very large directory.
- Large serialized cache payloads are compressed when zlib is available; old uncompressed cache payloads remain readable during transition.
- Upgrading from 1.14.11 queues the obsolete flat cache for safe background removal without deleting settings or source configuration.
- Cache sweeps now use stable shard cursors, avoiding skipped entries caused by offset cursors while files were being deleted.
- Size enforcement evicts toward an 85 percent target and automatically continues when one bounded pass cannot bring the cache below its configured cap.
- Added a 10,000-file safety ceiling alongside the configured MB limit so large numbers of small entries cannot grow without bound or exhaust filesystem inodes.
- Deep Hadith, Fatwa, Fathul Bari and Tafsir sidebar children are now built only for the active branch, eliminating hidden remote-manifest work and oversized collapsed markup on unrelated library pages.

### Administration and tests

- The dashboard now reports whether a purge is pending, confirms that automatic cleanup is active, and labels large cache statistics as sampled rather than exact.
- Added an explicit warning when `DISABLE_WP_CRON` is enabled, because a real server cron must then call `wp-cron.php` for background cleanup to progress.
- Added regression coverage for recurring schedule repair, compressed/sharded storage, expiration, temporary files, concurrent and stale locks, legacy flat-cache removal, bounded purge and size-cap eviction.

## 1.14.11 - 2026-09-16

### Critical fixes

- Added a scheduled, batched file-cache janitor for `wp-content/cache/shongshoy-virtual-library/`.
- Expired cache entries and stale atomic-write `.tmp-*` files are now removed even when the entry is never requested again.
- Added a bounded local cache size setting, defaulting to 256 MB. Least-recently-used entries are evicted in a controlled sweep when the limit is exceeded.
- Manual cache clearing now removes both normal cache files and stale temporary files while preserving `index.php` and `.htaccess` protection files.

### Administration and compatibility

- Added cache size and approximate file-count information to the Virtual Library Overview screen.
- Added a safe 1.14.10 migration for the new cache limit option. Existing routes, remote sources, library content, options and database data are preserved.
- Cleanup runs in small batches and uses a single pending event, avoiding a large request or duplicate cron queue.

### Tests

- Added a standalone cache regression test covering read/write, expiry, stale temporary files, manual clearing and protection-file preservation.
