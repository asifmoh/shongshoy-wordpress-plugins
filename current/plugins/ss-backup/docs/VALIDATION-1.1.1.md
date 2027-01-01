# SS Vault 1.1.1 validation

**2026-11-17.** Disposable local WordPress 7.1.4, PHP 8.5.10, MariaDB 12.0.2, ZipArchive/OpenSSL/mysqli, macOS local filesystem. No production site, real cloud account or original uploaded plugin folder was changed. This supersedes the 1.1.0 report; its released ZIP retains the historical evidence.

## Reported failure and regression

The 1.1.0 payload budget capped an individual row at 2 MiB. The earlier 256 MiB test used 512 KiB rows, so it did not cover this failure. The **actual old ZIP** reproduced the exact `A database row exceeds the safe memory budget` error with larger values. The new version resumed the same failed job ID, restarting its export in format 3.

The final fixture includes individual **3/8/32/64 MiB BLOBs**, multibyte text, NULL/empty, timestamps, zero/composite keys, an indexed no-primary-key table with duplicate rows, and an **8 MiB serialized option**. Every value's SQL SHA-256 and its metadata match after restore; rollback matches the pre-restore state. A SQL fault during chunk insertion was persisted and resumed safely.

Both export and restore used **independent PHP processes configured with 48 MiB memory and a 5-second execution limit**. Final peak: **37,748,736 bytes (36 MiB) export**, **44,040,192 bytes (42 MiB) restore**; 42 export workers, 107 restore workers. This is actual PHP memory evidence, not a claim that the database server needs only 48 MiB. The fixture database had **max_allowed_packet=128M**, sufficient for its largest reconstructed value. The server still needs its own memory, disk and time capacity.

## Current checks

| Suite | Result |
| --- | --- |
| Core integration | **110 assertions pass**; multipart paths, binary/NULL/zero key, hashes, selective restore/rollback, imports/traversal, AES, secrets, SQL and persistence failures. Count includes fixture-dependent archive-entry checks. |
| Cloud protocol contracts | **40 pass**, all provider HTTP intercepted; chunks, offsets, checksum verification, token isolation, retry/failover, cloud-only recovery and retention. |
| Recovery failures | **24 pass**, staged data/checkpoints, write faults, MU guards, lock and schedule persistence. |
| Upgrade safety / edge / review | **14 / 12 / 6 pass**; source changes, corrupted undo, trigger visibility, directory inventory/replay, drop-ins, stale/fatal-worker-related controls, consent/config locks and timestamp/schema behavior. |
| Health diagnostics | **17 pass**; durable quick/deep reports, repair guidance, numeric-only large-value sizing, server limit detection, failed scan stays unverified, trigger rejection, unavailable private storage, worker isolation, stale report IDs, authorization and inaccessible archive password. |
| Stream contract | **9 pass**; binary/zero key, out-of-order/missing/oversized chunks, assembly truncation, no extra committed rows, session setting restoration and bounded line reader. |
| Individual large values | Regression described above: old error reproduced, same ID resumed, 64 MiB cells recovered under low PHP memory, SQL fault/resume and exact rollback. |
| Whole large database | **256 MiB** payload (512 × 512 KiB rows), **59 independent 48 MiB/5-second export workers**, peak **36 MiB**, **88 NDJSON segments**. All 512 restored payload SHA-256 digests match and rollback succeeds. This suite's restore/report phase used the normal CLI memory limit; the separate individual-value suite constrained restore to 48 MiB. |
| Actual OAuth start handlers | **2 pass**, real WordPress nonce/capability/redirect helpers; exact nested callback/state/scope/PKCE for both providers. Redirect intercepted; no account contacted. |
| Injected fatal/OOM | **2 pass** after expected nonzero fatal allocation: persisted failed job/independent diagnostic and successful resume. |
| Older real archive formats | **4 pass**: actual 1.0.0 and 1.1.0 ZIPs create format 1/2 archives; new release restores and rolls back both. |
| Browser baseline / guide / locales | **13 / 4 / 7 pass**, backup/download/import, nonce isolation, interrupted imports, help, top-level menu, English/Bengali/fallback language and mobile. |
| Health browser | **7 pass**, entry before backup, findings/actions, interrupted scan after reload, no credential fields, mobile, Bengali guidance and no JS errors. |
| Guarded recovery browser | **4 pass**, frontend HTTP 503, authenticated recovery REST, marker clearing after commit/rollback. |
| Fresh install/lifecycle | **10 pass** on a separate database/prefix, SS Vault as the only installed plugin: Health Check, six-component backup, restore/rollback and uninstall/reinstall preserving settings/catalogue/ZIP bytes. |
| Syntax / packaging | PHP and dashboard/browser JavaScript lint; deterministic ZIPs, CRC and source-entry byte equality. Main ZIP excludes tests/tools/screenshots; source ZIP includes guarded fixtures. |
| Official Plugin Check | **0 errors, 75 warnings** on installed runtime; individually reviewed exceptions remain in source. See [decisions](STATIC-ANALYSIS.md) and [normalized findings](plugin-check-report.json). No check/directory exclusions for the final install ZIP. |

Chrome/Playwright used desktop 1440 × 1050 and mobile 390 × 844. Plugin Check 2.2.0. [Result transcript](qa-results.txt), [reproduction](../tests/README.md), [review fixes](REVIEW-FIXES.md), and [Health Check screenshot](screenshots/health-check-desktop.png).

## Limits that remain explicit

- Health is an advisory, timestamped observation. It does not repair/delete site data, change server settings, prove future cron/notification delivery or guarantee recovery. Quick checks leave schema compatibility unverified; the optional per-table scan adds database load, uses a two-second query limit and marks failed/timed-out size queries unverified. Query failure reporting was injected; a complete shared-host timeout/quota matrix was not executed.
- **No real Google/Microsoft authorization, token refresh or external transfer was executed.** Saved credentials and mocked protocol/redirect checks are not live account acceptance. Use HTTPS staging and your apps/accounts to test upload, expiration/refresh and verified cloud-only restore before relying on it. The MySQL/PHP/WordPress/host version matrix and live mail/cron delivery remain unexecuted; only the environment above is evidenced.
- Pause writes through both logical export passes and keep files stable. This is not a cross-request atomic database/filesystem snapshot. Triggers/views/foreign keys/unsupported engines fail safely; direct trigger visibility permissions are required. Native host/database snapshots remain appropriate for sites that cannot pause writes.
- Database packet/aggregation limits, real remote quotas, storage exposure, ownership, native SQL/ZIP operation timeouts and host process kills remain real. Health identifies a server packet setting smaller than an observed large value; it cannot raise that setting. Current schema/space/capacity restrictions remain in [Recovery](RECOVERY.md), including early-load drop-ins and large HTTP files. Test real target-host restore/rollback.
- New format 3 requires this version; old formats 1/2 remain readable. Complete or roll back older in-flight restores before upgrading; original checksum-less undo journals are not silently certified. Keep all parts, passwords and encryption keys independently. No public listing/repository/deployment was published.

Protocol/SQL references: [Google OAuth](https://developers.google.com/identity/protocols/oauth2/web-server), [Microsoft auth-code flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow), [MySQL string function limits](https://dev.mysql.com/doc/refman/8.4/en/string-functions.html), [index hints](https://dev.mysql.com/doc/refman/8.0/en/index-hints.html), and [MariaDB statement time limits](https://mariadb.com/docs/server/ha-and-performance/optimization-and-tuning/query-optimizations/aborting-statements). Local tests substantiate the results; references do not replace target-host/account acceptance.
