# SS Vault 1.1.2 validation — 2026-11-17

This focused patch separates expected worker-lock contention from genuine storage/locking failures. Overlapping cron/browser requests no longer persist a false emergency. The exact legacy busy notice clears on administrator dashboard refresh. Real errors remain visible; authenticated administrators can dismiss a notice without cancelling or altering a job. No lock file or active-state record is deleted to bypass contention.

Disposable environment: WordPress 7.1.4, PHP 8.5.10, MariaDB 12.0.2, local POSIX filesystem; Chrome/Playwright. No production site or real cloud account was accessed.

- **14 lock/notice assertions pass**: a held flock produces WorkerBusy; cron overlap creates no persistent error and does not replace an existing real diagnostic; dashboard removes exact legacy emergency/schedule busy notices while the real lock stays held; schedule notice dismissal preserves the independent emergency; an unlocked lock file permits work; lock-path failure is diagnosed/persisted as an actual error; genuine errors remain; anonymous dismissal is denied; authorized dismissal works without cancelling the active job.
- **12 edge-safety assertions pass**, including lock/config isolation, stale/recent workers, directory inventory/retry, drop-in preflight, protected temporary bytes and consent fingerprints.
- **4 Chrome checks pass**: stale banner removal, retained real diagnostic/control, successful dismissal refresh and no JavaScript errors.
- PHP/JavaScript syntax and release ZIP CRC/source-byte checks pass. Official Plugin Check: **0 errors, 75 reviewed warnings**; final installed ZIP checked without check/directory exclusions. See [normalized findings](plugin-check-report.json) and [decisions](STATIC-ANALYSIS.md).

The database export/restore protocol is unchanged by this patch. Its individual 64 MiB values, 256 MiB database, cloud mocks, health, restore and rollback evidence is the [1.1.1 baseline](VALIDATION-1.1.1.md); those broad suites were not rerun for this notice-only patch. Live account/host/version limitations remain those in the baseline.

A stale banner is not proof of a running process. Conversely, dismissing a message does not stop an actual PHP worker. If a fresh operation still reports contention, let the owning request end or have the host inspect/stop the specific worker after checking recovery state. Deleting worker.lock can allow parallel operations against different file inodes and must not be used as a reset.
