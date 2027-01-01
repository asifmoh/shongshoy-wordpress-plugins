# SS Vault 2.0.0 validation — 2026-11-17

This is local acceptance of the online database engine and recovery changes. No production site or real Google/Microsoft/Cloudflare account was accessed. These results are not a universal-hosting, fixed-speed or WordPress.org approval claim.

## Environment and representative database

WordPress 7.1.4, 64-bit PHP 8.5.10, macOS/arm64 local POSIX filesystem; final recovery/cancellation acceptance on isolated MariaDB **11.4.8**. Earlier prototype backup/restore also ran on MariaDB 12.0.2. The global native client is MariaDB 12.0.2. An independent, SHA-256-verified historical Homebrew LTS bottle was relocated only within /private/tmp for additional QA; installed database software was not replaced. This is a tested-version statement, not a recommendation that 11.4.8 is the latest release.

The fixture has **1,500,000 rows**, BINARY(16) + unsigned BIGINT composite PRIMARY KEY and secondary indexes matching the reported table shape. IDs exceed PHP_INT_MAX. A separate process repeatedly performs real wp_update_post calls and coordinated changes to two InnoDB tables in one transaction. Binary/control/Unicode/latin1 values, NULL/empty, text/binary keys, reversed index/physical column order, generated columns and unkeyed duplicates are included.

Each recovered million-row dataset is read in primary order and checked with streaming SHA-256 over every key/value, not just row counts. Reference digest: `bc9edecefe784eb57302c7d9908465168cd4354d3f3127ef2b3afd10cadc7a6d`. The restored correlated tables and post title must agree on the same captured epoch. Rollback must restore the exact pre-restore digest/edits.

## Final measured local runs

| Adapter | Database capture | Complete verified local DB backup | Restore | Post edits during capture |
| --- | ---: | ---: | ---: | ---: |
| native | 9.17 s | 16.17 s | 19.72 s | 233 |
| php | 10.14 s | 17.95 s | 20.27 s | 240 |

The database-only complete time includes native/PHP conversion, packaging, verification and fixture worker overhead; it excludes uploads/plugins/cloud transfer. These are warm local runs, with no same-host Updraft comparison. They do not predict production duration. Backup/restore workers ran with a **48 MiB PHP memory limit**. The online engine deliberately lifts PHP's soft execution timer; this does not test or bypass a host's hard FPM/proxy/cgroup limits.

## Large values and failure recovery

- Real 3/8/32/64 MiB individual binary values, multibyte TEXT, an 8 MiB serialized option, composite/no-PK cases, zero keys, timestamps and NULL/empty: backup, exact SHA-256 restore, injected chunk-SQL failure/resume and rollback pass. Final large-value runs peak at **38 MiB export / 38 MiB restore** for native, and **40.5 MiB export / 38 MiB restore** for PHP. Native child/server RAM is separate and is not bounded by PHP's memory_limit.
- An 8 MiB current runtime option and a database-backed authentication key survive restore using database-side copy; they are not replaced by archived values or fully materialized in PHP.
- **6 recovery connection assertions:** KILL CONNECTION between staged INSERT and checkpoint causes failure/rollback; zero speculative rows remain, live data is unchanged, Resume restores every row, and rollback returns the pre-restore contents. The recovery connection never silently retries in autocommit mode.
- **3 small-packet checks:** a test-only single-table fixture with a 100 KiB normal-format value restores under an actual **192 KiB max_allowed_packet** by internal streaming, then rolls back exactly. Unrelated larger values are not deleted to force this test to pass. The original server setting is restored. Whole values still need a sufficient server limit.
- **25 online contracts:** one-byte through 64 KiB parser boundaries, escapes/control/hex/uint64/NULL, generated DEFAULT projection, non-data/unknown/truncated SQL rejection, signed-dispatch tampering/expiry and a killed PHP snapshot connection. SQL from an archive is never executed.
- **5 restart-budget checks:** repeated killed workers stop rather than retry forever, manual Resume resets the attempt budget, repaired dashboard engine selection takes effect, invalid engine names fail.
- Native cancellation acknowledges independently of the held worker lock; SIGKILL of PHP followed by restart yields exactly 1.5 million rows; a native client exiting nonzero cannot publish a completed backup. Temporary credentials are removed. The special-character credential-file test covers quotes, comment characters, backslashes and CR/LF/TAB without password argv.

Actual early fault testing crashed local macOS MariaDB 12.0.2 and 11.4.8 when a native result stream was abruptly severed. The implementation changed to unique private native output files and graceful read completion. Revised cancellation, hard-kill restart and nonzero-exit tests pass on the LTS fixture; the server remains available. Cancel acknowledgement does not imply instantaneous termination of the current read-only query. An orphaned native child can only finish its private output, never publish it.

## Browser, old archives and regression coverage

A real Chrome session starts the database backup and the entire browser is closed; the signed background worker completes with no manual ticks. Health Check exercises the real signed loopback endpoint. Anonymous state access and unsigned dispatch are denied. The Auto/PHP preference is saved in the dashboard. A temporary QA-only loopback block proves the administrator manual fallback. Restore maintenance returns HTTP 503 for frontend/core REST/admin write requests while authenticated SS Vault state/recovery remains available; rollback clears the marker. **7 browser checks pass**, with no JavaScript errors.

Actual archives are created using the retained **1.0.0 / 1.1.0 / 1.1.2 release ZIPs**, then restored and rolled back using 2.0.0. All **SS-Backup/1, /2, /3** readers pass; headers were not merely relabeled.

The complete current regression group passes: integration (114 assertions), database-stream, mocked cloud contracts, recovery failures, updated online-write safety, edge safety, generated/default regression, both OAuth start handlers, worker notice handling and Health Check. Plain old second-source-pass expectations were replaced with a stronger online snapshot value check. Mock cloud/OAuth checks do not establish live account authorization or real remote restore.

A separate WordPress with no prior SS Vault settings/journal and this as the **only installed plugin** activates the candidate install ZIP. Health, all six components, different-prefix database restore and rollback pass. Uninstall/reinstall preserves settings, the private catalogue and exact ZIP bytes. A real PHP memory fatal marks the job failed, persists independent diagnostics and resumes successfully. Historical fresh-fixture settings/archives were held privately before reset; no production records were touched.

The install/source ZIPs have one ss-backup/ root, deterministic timestamps, CRC verification and source-byte checks. The install omits tests/tools/screenshots; the source archive includes guarded contributor fixtures. Final checksums accompany both artifacts. Functional evidence is summarized in qa-results.txt; plugin-check-report.json records reviewed static findings.

## Static checks and practical limits

PHP/JavaScript syntax is checked. Official Plugin Check against the absolute **clean installed directory**, without check/directory exclusions, reports **0 errors / 62 reviewed warnings**. Direct database/no-cache warnings and narrowly documented native/local-stream exceptions are explained in STATIC-ANALYSIS.md. Tests/tools are contributor material and excluded from the install ZIP. Static exceptions are review rationale, not WordPress.org approval.

This first V2 release does not implement incremental file deduplication or a Cloudflare Worker/R2 connector. Cloudflare is optional future integration; it is not contacted or required. Local mode and existing Google/Microsoft adapters remain independent.

Still required before broad public compatibility claims: real Linux/shared-host/PHP 8.1+ / MySQL 8 / MariaDB 10.6+ matrix, actual FPM lifetime/load testing, independent security review, live cloud account upload/download/restore, and same-host comparative performance measurement. Supported plain InnoDB snapshots permit normal post edits; concurrent schema/plugin updates are excluded. Files have a separate capture window and must remain stable while copied. Restore has a maintenance window and external database/CLI writers must be quiesced. Multisite, unsupported schema objects, cross-prefix migration and multi-node locking remain outside scope.
