# Recovery runbook — 2.0.0

## Before relying on a backup

Keep an independent copy of **all** numbered ZIP parts, the archive password, database credentials and any configured encryption key. Test a restore and rollback on staging. The plugin backs up selected database tables and wp-content components; WordPress core, wp-config.php, host configuration, external storage, database routines/events/grants and cross-domain serialized-data migration are outside scope.

Normal post edits can continue during an online InnoDB database snapshot. Avoid schema/plugin updates during capture and keep selected files stable during their separate capture window. A lost snapshot restarts its database phase. The host must permit a retained PHP/native worker; a Worker or browser cannot override PHP-FPM hard limits. TRIGGER visibility permissions are required; unsupported triggers/views/foreign keys/engines fail explicitly.

Finish or roll back recovery jobs from older versions before upgrading. Old undo records without original SHA-256 are intentionally not treated as verified. Never create guessed hashes for potentially changed rollback copies. New format 3 needs SS Vault 1.1.1; formats 1 and 2 remain readable here.

## Normal recovery

1. Open **SS Vault > Backup library**, choose a completed trusted backup and select components. Type the complete backup ID. File restore merges archive files; it does not delete unlisted files or remove malware.
2. Cloud-only parts require their provider account to remain connected. Missing parts download in ranges and must match original SHA-256. A failed first provider can fall back to another configured copy. After correcting provider access, Resume tries the provider again.
3. Preflight checks every part, schema, staging and rollback needs. Automatic restore rejects early-load drop-ins (including object-cache.php, db.php and advanced-cache.php). Deselect Other files and arrange manual host-specific drop-in recovery. Unreadable files, unsupported schema or missing space stop before application where detected.
4. On failure, keep the original ZIPs, private journal and rollback tables. Correct the reported cause, then Resume; use **Roll back** for partially applied changes. Do not declare recovery successful merely by deleting its marker. A corrupted/missing rollback copy is blocked and requires a trustworthy original copy or a manual recovery plan.
5. Check the restored frontend, administrator access and application behavior before Discarding recovery snapshots. Database users/options may change login credentials; know the administrator contained in the backup. Current SS Vault runtime credentials/options and current cron schedules are preserved rather than replaced by archive copies.
6. For a destroyed installation, provision fresh WordPress and this plugin with working database credentials and the **same table prefix**. Import every numbered ZIP part and its password, then restore supported components. This is not automatic server/core reconstruction or cross-site migration.

## If the dashboard is unavailable

The owned MU guard `wp-content/mu-plugins/ss-backup-recovery-guard.php` reads the private `recovery-mode.json` marker. During unresolved recovery it loads SS Vault and suppresses ordinary plugin/theme execution; frontend requests return HTTP 503 while authenticated admin recovery remains available. Other root MU PHP entrypoints are quarantined in private `disabled-mu/`; selected new ones remain private in `pending-mu/` until activation.

A durable `mu-activation.json` plan first installs all final MU entrypoints with an inert guard tied to the marker, then removes the marker and cleans instrumentation back to exact archived/original bytes. A failure keeps the marker. Do not copy private snapshots (which may contain credentials) into web-readable temporary files or remove the marker to bypass unresolved recovery.

```
wp ss-backup status
wp ss-backup resume --id=RESTORE_JOB_ID
wp ss-backup run --max-seconds=3600
wp ss-backup rollback --id=RESTORE_JOB_ID
```

Use the correct WordPress path, PHP binary, permissions and Unix user. Resume can recover a stale running job after 120 seconds without a heartbeat, once no worker holds the lock; recent workers cannot be stolen. Fatal/OOM and journal failures have independent diagnostics shown in the dashboard. CLI reports a nonzero exit if its time budget ends while work remains.

When restored users/options change access, sign in with an administrator from that snapshot. Reload/re-authenticate to renew an expired REST nonce. If WordPress/plugin code is lost, reinstall it first. No public anonymous recovery PHP endpoint is provided.

Do not remove `job.json`, `undo/`, `rollback/`, activation plans, staged tables or owned `ssbu_*` tables while recovery is unresolved. Discard cleans only its owned recovery material. Uninstall retains private backup files and journals; optional settings deletion is separate. Storage changes are blocked by existing backup **or recovery** records so journals cannot silently disappear.

## Hosting and capacity

Private storage must be outside all real web roots. A proxy/hosting configuration may expose a path PHP does not know about; verify it with your host. Symlink ancestors are rejected. All workers need the same local POSIX-style filesystem with `flock` and atomic rename; multi-node/object-store filesystems and Windows are not claimed.

HTTP ZIP parts target at most 16 MiB, individual source files above 16 MiB require CLI, and HTTP verification/download above 32 MiB is rejected with guidance. A single native ZIP close or host process kill cannot be resumed mid-call. Use suitable PHP/proxy limits and CLI/private hosting transfer for larger artifacts. Individual large database values stream in 64 KiB pieces during backup and recovery. A low database max_allowed_packet can still block reconstruction: raise that database-server setting with your host, rather than raising PHP memory blindly. Native database operations and host quotas remain real limits.

Space checks cover private storage, cloud download and target file volumes with a reserve. Database datadir space is estimated when locally visible; remote database volumes/quotas cannot be measured reliably, and the UI exposes that warning. Restore also needs shadow tables, retained originals, staged payloads and undo files simultaneously. Host/user quotas and available space can change after preflight; disk failures can still stop work and must be corrected before resume.

Cron depends on your host and traffic. Configure a real cron or CLI runner for unattended jobs, verify notifications and keep external monitoring. No plugin can override a host quota, power loss or storage failure. Cloud copies confirmed by size alone do not permit automatic local deletion. Remote cloud discovery and automatic remote retention are not included; independently retain keys/catalogue/ZIPs.

## Health Check and the 1.1.0 row-limit failure

Open **SS Vault > Health Check**, run Quick check, then optionally Scan database too. Resolve failures using the per-item guidance; use Settings/Cloud links where appropriate. An interrupted scan resumes with Continue. Size queries are limited and may leave a table unverified, which must be investigated instead of treating it as healthy. Health results are time-stamped observations, not a substitute for staging recovery.

Version 1.1.0 stopped at a per-row budget capped at 2 MiB. Version 1.1.1 streams large cells; it neither skips the offending row nor deletes options/caches to obtain a successful-looking backup. Install the new ZIP as a replacement, open the failed operation and choose Resume safely. Its ID is preserved and its old database export starts fresh in the new format. Normal post edits can continue once V2 starts a fresh online InnoDB snapshot. Avoid schema updates during capture. Do not remove private storage or reset credentials for this upgrade. Complete/roll back older in-flight restore jobs before upgrading.

## Busy notices and genuine locks — 1.1.2

Expected overlap between browser and cron workers does not create an emergency. An old exact busy notice clears on dashboard refresh; Dismiss notice acknowledges other diagnostics without stopping jobs. A lock file's existence does not indicate that its flock is held. Never delete worker.lock or active.json to bypass work or hide an unresolved restore. If no active operation is shown but a new action still cannot acquire the lock, ask the host to inspect the specific PHP process/lock owner and filesystem locking support. A cancelled dashboard job does not forcibly terminate an already executing PHP request.


## V2 engine and cancellation

Auto selects a compatible native client when available, otherwise a retained PHP snapshot. Optional wp-config.php constants: SS_BACKUP_DATABASE_ENGINE is auto/native/php; SS_BACKUP_DUMP_BINARY is an absolute executable path. Native passwords are in a private options file, never in shell arguments. WordPress TLS connections use PHP unless native TLS is deliberately supported. No administrator terminal command is required for normal operation.

Run Health Check to probe the signed worker endpoint and inspect the selected adapter. A passing loopback probe cannot guarantee that the host permits the long snapshot. If repeated termination stops capture, ask the host for a persistent server/CLI runner or suitable FPM limits, then Resume. Do not change WordPress data merely to make a backup pass.

Cancel writes a request independently of the worker lock. Native capture lets an active read-only query finish safely before cleanup; this may take longer than the acknowledgement. A PHP crash can leave a native child finishing its private temporary file; that file cannot publish a recovery point. Restart never appends a new-time snapshot to an old one.

Restore has a maintenance window. Ordinary WordPress writes are blocked while SS Vault control/login stays available; pause direct database clients and unrelated CLI jobs separately. Current cron, SS Vault settings/credentials and database-backed authentication keys are preserved using database-side copy, including large runtime values. Database users/passwords still come from the selected backup, so administrator login may change.
