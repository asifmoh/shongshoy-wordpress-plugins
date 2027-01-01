# SS Vault 2.1.0 validation — 2026-11-18

Local acceptance only. Production shongshoy.com and real Google/Microsoft accounts were not accessed. See VALIDATION-2.0.0.md for historical evidence; the measurements below are from this release work.

## Environment

Isolated WordPress 7.1.4, PHP 8.5.10, macOS arm64, MariaDB 11.4.8 at localhost:33308; native MariaDB client 12.0.2. CLI payload/recovery workers use 48 MiB PHP memory; native child RAM is separate. Browser acceptance uses real Chrome with a four-worker local PHP development server. No real Linux/FPM/shared-host/version matrix is claimed.

## Real database and media

| Adapter | 1.5M-row capture | Complete verified database backup | Restore | Post edits during capture |
| --- | ---: | ---: | ---: | ---: |
| PHP | 6.86 s | 12.76 s | 17.44 s | 179 |
| Native | 8.54 s | 14.63 s | 17.65 s | 212 |

Every key/value is verified with a streaming SHA-256. Two changing tables and a real edited post agree on a single transaction epoch. Restore/rollback preserve binary, Unicode, latin1, generated columns, unsigned keys and unkeyed duplicate rows. These warm local database-only times exclude media/cloud and do not predict production speed. Normal content edits remain allowed during supported InnoDB database capture; schema/plugin changes are excluded. Files have their own capture window.

- Individual 3/8/32/64 MiB database values, large serialized/runtime options, composite/no-key rows: both adapters back up and restore, inject recovery failure/resume, then roll back exactly. PHP export peak 42,467,328 bytes, native export peak 39,845,888 bytes; restore 39,845,888 bytes, all below 48 MiB PHP limit.
- An incompressible random 64 MiB media file creates a ZIP larger than 32 MiB in a non-WP-CLI worker; exact SHA-256 restore and rollback pass. Release recovery suite peak 39,845,888 bytes.
- A real browser also starts background backup of random 64 MiB media and downloads the large ZIP through the authenticated endpoint; downloaded bytes match the catalogue SHA-256.
- Actual server packet limit 192 KiB: a 100 KiB normal-format fixture dynamically streams its restore, rolls back and restores the original server setting.

## Failure and storage acceptance

- A separate **128 MiB HFS+ disk image** was filled to real write failure (16,384 free bytes, a 65,536-byte write fails). Actual Support/Storage/Backup methods persist an in-place Cancel byte while another lock handle is held; after releasing the worker, cancellation releases the 1 MiB control reserve, commits the journal, releases the active pointer and allows deletion. Only the bounded image was filled; it was unmounted afterward. No WordPress/database was involved in this isolated filesystem probe.
- 16 release assertions cover low-capacity refusal, allocated control files, lock-overlap cancellation, all-phase staging cleanup, atomic-write failure/reserve release, native Auto fallback to a fresh PHP transaction, redacted error category/code, explicit Native failure, early staging release, completion/notification-hook warnings, and 64 MiB media restore/rollback. Permission/journal failures are injected, not actual hosting quota/inode exhaustion.
- Five cutover assertions inject both atomic journal attempts failing **after real RENAME TABLE**. Resume detects the already-completed swap and does not swap twice; rollback returns the exact pre-restore live data.
- Real native cancellation, SIGKILL/restart, unique spool isolation and nonzero native exit cannot publish a partial snapshot. A deliberately invalid-output/sleeping stub with a trusted 2-second drain setting verifies bounded failure cleanup in about 2.13 seconds; no real database client/server was terminated in that timeout test. Default failure drain is up to 300 seconds, followed by owned-child termination.

## Regression and browser results

All pass: online contracts 25; worker attempts 5; integration 210; database stream 9; mocked cloud 40; recovery failures 24; lost recovery connection 6; upgrade safety 15; edge safety 12; review regressions 6; worker notice 14; Health Check 17. Both actual OAuth start handlers preserve the exact nested callback, session state and PKCE, without real provider authorization.

Real browser acceptance passes signed/anonymous authorization boundaries, full-browser closure during backup, blocked-loopback authenticated manual fallback, restore HTTP write guard and recovery controls, rollback guard removal, and no JavaScript errors. Bengali dashboard and English fallback/provider instructions pass. Cloud protocol mocks verify transfer/download contracts; they do not certify real-account authorization or real cloud restore.

## Release and remaining host requirements

Official Plugin Check on a clean install ZIP extraction reports **0 errors / 65 reviewed warnings** with no directory/check exclusions. This is not WordPress.org approval. See STATIC-ANALYSIS.md and plugin-check-report.json.

PHP/JavaScript syntax, install/source ZIP structure, CRC and runtime-byte comparison are checked in the release build. Tests/tools/screenshots are excluded from the install ZIP. Checksums accompany both artifacts. The candidate install ZIP was actually extracted into the disposable WordPress plugin directory: all six components backed up, post/upload restored exactly, and rollback returned their pre-restore state. Final syntax checks cover 46 PHP files plus dashboard/browser JavaScript. Independent directory/security review and real Linux/FPM/MySQL/PHP-version/provider account acceptance remain required before broad public compatibility claims.

Database estimates use approximate InnoDB metadata; post-inventory ZIP budgeting and live write guards cannot reserve a shared hosting quota or prevent other processes filling the volume. Remote DB capacity is explicitly unknown unless the operator declares SS_BACKUP_DATABASE_LOCAL=true on a truly local database. PHP cannot bypass host hard timeouts or supervise an orphaned native client after its own SIGKILL; a host runner and sufficient private space remain necessary for large native jobs. No universal-hosting or zero-failure guarantee is made.

Native raw SQL and converted segments can still coexist during capture; they are budgeted and guarded, not eliminated. Verified database staging is released before cloud transfer. Cancel cleanup retains a retry warning if parent permissions prevent deletion. Restore maintenance requires external DB/CLI writers to pause. Multisite, foreign-key/trigger/view schemas and cross-prefix migration remain unsupported. Cloudflare and incremental deduplication are not included or required.
