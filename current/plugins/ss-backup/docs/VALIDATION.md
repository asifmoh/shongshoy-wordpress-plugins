# SS Vault 3.0.0-rc.1 — local validation, 2026-11-18

Status: UNRELEASED CANDIDATE. Actual shared-hosting backup/restore and live Google/OneDrive acceptance are pending. No production site was restored or modified. A candidate ZIP is supplied at the user's request for live-site backup testing. It is not certified by actual shared-hosting or live-provider acceptance. Do not run a destructive live restore as the first test.

## Environment and scope

Disposable local WordPress 7.1.4, PHP 8.5.10, MariaDB 11.4.8, macOS local filesystem. Independent worker processes use 48 MiB PHP memory and max_execution_time=5. That PHP setting is not a proxy/process wall-time kill simulator. A real SIGKILL separately tests worker loss. This is not the user's shared host, NFS, account quota, production data or a cross-version compatibility matrix.

## Shared capture acceptance

* 1,500,000 binary/composite/uint64 keys, indexed secondary columns, generated columns, reversed key order, Unicode/latin1/control bytes, NULL/empty and unkeyed duplicate rows.
* Database capture including actual worker interruption/recovery: 19.477 seconds locally; 457 concurrent real WordPress post edits. Largest observed complete tick wall time: 2.1739 seconds.
* Completed source segments and keyset cursor survive a killed PHP worker. The interrupted uncommitted batch is replayed.
* Full SHA-256 equality after restore; exact pre-restore million-row rollback. Shared mode does not claim transactional cross-table epoch equality. The optional Native Online test separately verifies that stronger property.
* One ZIP, 10,176,140 bytes. These figures describe this fixture, not the user's database. No UpdraftPlus same-host benchmark was run.
* 3/8/32/64 MiB individual values and a large serialized option restore with exact SHA-256. Backup peak 46,137,344 bytes; restore peak 41,943,040 bytes, below 48 MiB. A mid-stream SQL error is resumed with atomic row/cell/checkpoint recovery. Current large runtime/auth options are preserved.

## Failure and protocol acceptance

* 13 shared failure assertions (including unavailable server SHA2): missing generation, corrupt committed member, changed cross-request large row, and real publication rename followed by injected double journal allocation failure. No incomplete database is reported complete; published generation resumes safely.
* 21 transfer assertions: permanent Google 403 leaves source complete; operation slot releases; local restore/rollback works while cloud failed; Cancel and automatic retention preserve source hashes; retry reuses transfer ID; Google preallocated-ID HTTP 409 reconciles expected size/MD5; legacy failed-cloud set becomes local success only after complete-set revalidation.
* 40 mocked Google/OneDrive protocol assertions, including multi-chunk uploads, 429 retry, range downloads, checksum checks, signed-session URL rules, cloud-only recovery and provider failover. Real OAuth handler redirect/state/PKCE encoding passes for both providers. No actual provider authorization or remote account was used.
* A separately mounted 128 MiB HFS+ test image reached real ENOSPC. The preallocated Cancel byte, reserve-backed final journal, active release and explicit deletion work; a recorded local ZIP remains byte-identical after Cancel. The image was unmounted. This does not certify a hosting quota, inode limit or network filesystem.
* Existing suites: integration 219; database stream 9; recovery failures 24; recovery connection 6; upgrade safety 15; edge safety 12; review regressions 6; worker notice 14; health 17; lease/generation 12; release recovery 16; worker attempts 5; Online/parser/auth 25; archive replay 12; cutover recovery 5. Old Online-specific fixtures now explicitly select Online mode; the new default has separate million-row and fault suites.

## Browser and install checks

Actual candidate ZIP extracted into a clean plugin directory. Real Chrome tests pass: anonymous/unsigned access denied; settings save; signed loopback health probe; shared capture continues with the browser completely closed; authenticated manual fallback with loopback blocked; restore maintenance blocks frontend/core REST/admin writes while recovery controls remain available; rollback removes guard; 64 MiB incompressible authenticated ZIP download matches catalogue SHA-256; English default, Bengali dashboard locale, French fallback to English, responsive layout, exact OAuth setup guidance; no JavaScript errors.

Final clean-install six-component smoke passed under 48 MiB with proc_open/exec/shell_exec/system/passthru disabled: database, uploads, plugin, theme, MU and other fixture contents restore exactly; rollback restores the exact pre-restore values. Peak PHP usage was 46,137,344 bytes. This is a local fixture, not actual shared hosting.

This wider test found and fixed two additional memory problems: seal verification retained a duplicate manifest, and closed wpdb sessions left object-bound placeholder callbacks reachable. New ZIP parts bound metadata count/bytes by available memory; seal drops the duplicate before verification. Owned connection close removes only its own query callback. A 120-connection lifetime regression leaves no extra callbacks and only 376 bytes measured growth. Long worker ticks also clear unreachable cycles/path caches and reuse the emergency memory reserve.

After those fixes, connection lifetime, lease/generation, recovery connection, Online/parser/auth, transfer safety, shared failures, archive replay and both OAuth suites pass again. WordPress Plugin Check on clean candidate extraction: **0 errors, 66 warnings**. Warnings remain documented in STATIC-ANALYSIS.md; scoped domain-exception/local-filesystem annotations are manually justified and do not replace an independent audit. PHP and JavaScript syntax checks pass.

## Release gates still open

1. A disposable WordPress installation on the actual shared host, with separate database and no live-site restore target. Test the real PHP execution limits, account quota/inodes, filesystem semantics, database privileges and full backup–restore–rollback.
2. Real authorized Google Drive/OneDrive connect, upload interruption/retry and cloud-only restore. Mock protocols cannot prove provider configuration or live account behavior.
3. Broader PHP 8.1–8.5 / MySQL 8.x / MariaDB 10.6+ compatibility, multisite decision, independent security review and WordPress.org review. Current scope is supported single-site plain InnoDB tables; triggers/views/foreign keys/drop-ins/cross-prefix migration remain restricted as documented.

No claim is made that all hosting environments work, that shared rolling capture is globally atomic, or that this candidate outperforms UpdraftPlus.
