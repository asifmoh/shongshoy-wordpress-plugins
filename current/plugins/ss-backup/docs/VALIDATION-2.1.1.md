# SS Vault 2.1.1 targeted validation — 2026-11-18

This release fixes an independently reproduced archive-resume defect and improves filesystem diagnostics. It does **not** claim the production ENOENT actor/root cause has been identified. The server log says No such file or directory for wp_posts segment 19; the later FTP screenshot shows the job database directory exists, and the user confirms files are not still growing while failed. Presence now does not prove visibility at the failing PHP open. A transient path/handle problem, cleanup overlap or other host/process activity remains unproven.

## Confirmed replay defect and fix

Actual libzip: addEmptyDir succeeds once and returns false/File already exists when replayed. A failed tick can close/commit its partial ZIP before the private index/job checkpoint commits. Resume then replays the same directory from the old cursor. The former generic Cannot add selected file to ZIP covered directory failures too.

The builder now accepts an already-present empty directory. ZIP failures include entry type/name and libzip/system status. Commit/seal failures also preserve ZIP status. Existing backup cursors/format readers remain compatible.

## Targeted local tests

Disposable WordPress/PHP 8.5.10/MariaDB 11.4.8, same isolated fixture as 2.1.0:

- **12 archive replay assertions**: inject an index-file rename failure after a real ZIP commit; confirm the directory exists in the partial ZIP and raw duplicate insertion fails; Resume completes and verifies, restores exact file/empty directory and rolls back exactly. Simulated one-time ENOENT with a present directory retries; an existing segment is not truncated; an actually missing directory is classified PATH_NOT_FOUND and not silently recreated. Failed-job Health probes distinguish missing database directory from a working private ZIP filesystem.
- **16 release recovery assertions**: reserve/cancel/cleanup/fallback/completion failures and exact non-CLI incompressible 64 MiB file restore/rollback, under 48 MiB PHP memory.
- Integration **114**, database stream **9**, mocked cloud **40**, cutover **5**, Health Check **17** assertions pass. Cloud protocol mocks buffer complete remote objects and require 128 MiB test memory; an initial 48 MiB harness run exhausted memory in the mock (tests/cloud-contract.php), then passed at 128 MiB. This is not a real-account/cloud memory benchmark.
- A copied intentionally incomplete installation without Capacity.php exits before loading classes, registers an administrator notice and rejects activation, without a public require_once fatal. Complete release ZIPs contain Capacity.php.

Source/ZIP CRC, module presence/content equality and PHP syntax are checked. Official Plugin Check on the installed ZIP runtime: **0 errors / 66 reviewed warnings**, with no directory/check exclusions; this is not WordPress.org approval. Results are in plugin-check-report.json. The candidate ZIP itself was installed and passed all-six-component backup, exact post/upload restore and exact rollback. Historical large database, native cancellation, real disk-image ENOSPC, browser closure/large download and locale evidence belongs to **2.1.0**, preserved in VALIDATION-2.1.0.md; those entire benchmarks were not repeated for this targeted patch.

## Diagnostics and practical limits

SnapshotWriter freezes its database directory, creates segments exclusively, classifies OS warnings and reports current directory/writability/free bytes. Only a present directory with transient ENOENT/stale-handle/interrupted-open gets bounded retries. Missing directories are not recreated mid-snapshot, which could lose previous segments. An existing segment is never overwritten. Health creates/writes/syncs/renames/removes a random owned probe in a failed job directory; another small probe tests actual libzip in private storage. Small probes certify current access only, not capacity, a historic failure or a complete backup.

Production hosting and real Google/Microsoft accounts remain untested. No completed backup is claimed for the user's server. If Resume still fails after this replay fix, the exact entry/libzip status and Health results are needed; indiscriminate database/cache cleanup is not indicated by the supplied evidence.
