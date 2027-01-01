=== SS Vault — Easy Backup & Restore ===
Tags: backup, restore, google drive, onedrive, database
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 3.0.0-rc.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent component backups, verified ZIP archives, safe staged recovery, and optional Google Drive / Microsoft OneDrive storage.

== Description ==

SS Vault protects a single WordPress installation without requiring any other plugin, SDK, hosted service, or prior plugin records.

* Independently select database, uploads, plugins, themes, must-use plugins and other wp-content files.
* Private storage outside the web document root. No public backup URLs or anonymous download endpoints.
* Standard ZIP parts with per-file SHA-256 manifests and a complete multi-part sequence.
* Optional AES-256 ZIP passwords. Credentials are separately encrypted with AES-256-GCM.
* Google Drive and Microsoft OneDrive: your own OAuth application, encrypted offline credentials, resumable chunks, offset reconciliation and bounded retries.
* Restore a cloud-only backup: fetch missing parts, verify their original SHA-256 checksums and stage the data before replacing anything.
* Restore selected components with file rollback copies, staged InnoDB tables and an atomic database-table rename.
* Administrator-only downloads, chunked ZIP import, exclusions, schedules, local retention, notifications and WP-CLI.
* An independent restore recovery guard temporarily suppresses other plugin/theme loading while site files are being replaced.
* No telemetry, advertising, hidden remote services, external runtime libraries or third-party plugin migrations.

== Installation ==

1. Install the complete candidate plugin ZIP using Plugins > Add Plugin > Upload Plugin.
2. Open the top-level SS Vault menu.
3. Confirm that the private storage directory is outside your document root and writable. If auto-selection is unavailable, set a private absolute path in Settings or define SS_BACKUP_STORAGE_DIR in wp-config.php.
4. Create a database-only backup, download it and verify the ZIP. Then test a restore and rollback on staging before relying on production recovery.
5. Optionally configure cloud storage and a schedule.

This is a fresh installation. No settings or archives from other backup plugins are imported automatically. Remove an older plugin only after exporting any backups that you still need.

== Candidate validation status ==

3.0.0-rc.1 is an unreleased test candidate. Actual shared-hosting backup/restore, live Google/OneDrive accounts and independent security review remain release gates. Local disposable-site tests do not certify your host or universal compatibility.

== Capture modes ==

Shared hosting (default): short read-only transactions, typed primary-key cursors and immutable gzip-compressed recovery segments. Completed batches survive worker interruption; a killed uncommitted batch is replayed. Primary-key scans stop at the initial upper key. No native client, raw whole-database spool, whole-database source verification pass or long-lived transaction is required. Large rows span requests; each request verifies source value lengths and SHA-256 in its read snapshot before appending bounded frames. A changed large row stops publication. Unkeyed tables use offset scans and can omit/repeat rows under concurrent writes.

Shared mode is a rolling logical export, NOT a point-in-time snapshot across all tables. Normal post edits may continue. For strict cross-table consistency, use Online mode with a persistent worker, or a host database snapshot. Do not perform schema/plugin upgrades during either capture. Restore requires a maintenance window and paused external writers.

Compressed database files use a documented non-executable NDJSON stream inside standard gzip members; they are not SQL dumps. SS Vault validates the schema and restores literal values into staging tables. ZIP archives remain portable and include the gzip members and schema manifest. Previous uncompressed database formats remain readable.

Local archive verification completes the backup before cloud transfer starts. A separate upload journal references those immutable local files. Failed/Cancelled upload never cleans the source ZIPs; downloads and local restore remain available. Retry cloud from the library. An active transfer must be cancelled before starting another operation. Remote receipts sync to the source catalogue. Pending/failed transfer sets are protected from automatic local retention; explicit deletion remains a separate user action.

== Requirements and supported scope ==

Single-site WordPress 6.7+, 64-bit PHP 8.1+, ZipArchive, zlib and OpenSSL, with a local POSIX-style filesystem supporting flock and atomic rename. The database must support session GET_LOCK/IS_USED_LOCK/RELEASE_LOCK and one additional persistent connection per active worker. Database restore requires MySQL 8.0+ or MariaDB 10.6+ with supported InnoDB tables. Multisite, database triggers, views, foreign-key DDL, external tablespaces and cross-prefix/site migration are not supported for automatic database recovery. Unsupported schemas are rejected before live tables are swapped.

This release backs up the selected WordPress database tables and wp-content components. It does not include WordPress core, wp-config.php, server configuration, external object storage or files outside the selected roots. Keep database access credentials and fresh WordPress core available separately. File restore merges archive files; files absent from an archive are not removed, and this is not a malware-cleaning feature.

Optional Online mode uses one online InnoDB snapshot through a native dump client or retained PHP read connection. Normal post edits can continue. Avoid DDL/plugin upgrades during capture. Source data is read once; archive integrity verification remains mandatory. A lost transaction restarts the database phase instead of appending inconsistent data. The host must permit persistent execution: PHP-FPM/proxy/process hard limits cannot be overridden by this plugin. The database account needs direct TRIGGER visibility. Routines/events/grants remain outside scope.

Native clients must be compatible mysqldump 8.0+ or mariadb-dump 10.6+ and proc_open must be allowed; otherwise the PHP adapter is used. Settings > Online mode engine offers Auto, Native or PHP; choosing PHP then Resume repairs an unavailable native adapter without editing code. Optional constants SS_BACKUP_DATABASE_ENGINE (auto/native/php) and SS_BACKUP_DUMP_BINARY (absolute executable path) control selection. Native SQL is temporarily spooled privately, then parsed as literal data into bounded recovery segments; archive SQL is never executed. Credentials use a private options file. Cancellation lets a current native read finish safely; acknowledgement is prompt but final cleanup can take longer. A surviving native child after PHP termination cannot publish a backup.

PHP batches are byte bounded; composite/string/binary keys use indexed seek pagination in primary-index order. Individual large values use 64 KiB chunks. Small unkeyed tables stream; large unkeyed rows have a slower compatibility path, so native capture is preferable. A native child/server may allocate a complete row even though PHP stays bounded. Private disk needs include the temporary native SQL, segments and ZIPs. Restore stages chunks in InnoDB and requires max_allowed_packet suitable for the largest whole value.

Signed background workers continue without the dashboard. Health Check probes the worker endpoint, but does not certify long process lifetime. Cron is a watchdog and WP-CLI remains available. Shared-mode HTTP workers target the configured ZIP size, capped at 128 MiB; Online mode targets 16 MiB parts; an individual larger file gets its own part. File/ZIP reads, verification and downloads stream with bounded PHP memory; database segments target 4 MiB. A host hard process/request limit still applies. Files are captured separately and need stability while copied; this is not a global database-plus-files point-in-time snapshot.

Restore verifies the complete set before cutover, uses bounded multi-row imports with transactional checkpoints, and retains rollback copies. The recovery guard blocks ordinary WordPress writes during restore while permitting SS Vault control. Pause external database/CLI writers during this maintenance window. Current SS Vault runtime options, cron and authentication keys are preserved inside the database without full PHP allocations.

Automatic restore rejects early-load wp-content drop-ins such as object-cache.php, db.php and advanced-cache.php before site changes. Deselect Other files and recover host-specific drop-ins separately. MU entrypoints are quarantined and activated through a guarded plan. Rollback files are SHA-256 checked before replacement; corrupted copies stop recovery instead of reporting success.

== Cloud setup and external services ==

No cloud requests are made unless you authorize a provider and select it as a backup destination, or restore an existing cloud copy.

Google Drive: create an OAuth Web application in your own Google Cloud project, enable Google Drive API, configure the consent screen and copy the callback URI shown in SS Vault > Cloud storage into Authorized redirect URIs. Save the client ID/secret and authorize. The scope is https://www.googleapis.com/auth/drive.file. The optional parent folder ID must be accessible to the authorized app; root is the default. OAuth testing/publishing policies and account consent are controlled by Google. Google receives ZIP contents and archive metadata when you upload.

Microsoft OneDrive: register an application in Microsoft Entra, choose the account types you intend to support, create a client secret and add the displayed callback as a Web redirect URI. SS-Backup requests delegated Files.ReadWrite and offline_access. Set tenant to common, consumers, organizations or your tenant ID. Personal and work/school OneDrive are supported subject to account/organization policy. Microsoft receives ZIP contents and archive metadata when you upload.

Both providers use a private SS-Backup folder. Files are not shared publicly by the plugin. A provider completion response confirms file ID and size; Google MD5 is compared to the local archive, while Microsoft SHA-256 is compared when returned. Some OneDrive accounts expose only size confirmation; these copies cannot qualify for automatic deletion of the local ZIP. Downloaded archives are always verified against the original local SHA-256 before restore. If an OAuth redirect error occurs, copy the exact displayed callback (including provider query) into the same application/client that you saved in SS Vault; publishing status does not fix a different callback URI.

Provider terms/privacy:
* Google Drive: https://policies.google.com/terms and https://policies.google.com/privacy
* Microsoft OneDrive: https://www.microsoft.com/servicesagreement and https://privacy.microsoft.com/privacystatement

== Security and recovery ==

Archives contain sensitive site data and may contain executable PHP files. Restore only archives from a trusted source. Checksums detect accidental corruption; they do not establish the authenticity of an archive supplied by somebody else.

Optional ZIP AES encryption protects file contents, not filenames. Keep the password in a separate password manager. There is no password recovery or hosted key escrow. Generic system ZIP extractors may not support ZIP AES; use a compatible extractor.

Cloud credentials and stored archive passwords use WordPress authentication salts by default. To keep keys stable across salt rotation, set a long random SS_BACKUP_ENCRYPTION_KEY outside public access before the first connection. Back up this key separately. Changing/loss of the key requires reconnection and re-entering archive passwords; a downloaded encrypted ZIP always needs its original password.

Restore keeps a private journal and pre-restore copies. Use Recovery > Roll back to reinstate pre-restore data. Do not discard the journal until the restored site has been checked. Existing database login sessions can change after restoring users/options; know the administrator credentials stored in your backup.

If interrupted, keep the original ZIPs and the recovery journal. The temporary MU recovery guard remains active while a partially applied restore is unresolved. Resume or roll back from SS-Backup, or use WP-CLI. See docs/RECOVERY.md for manual recovery details. Do not remove the recovery marker just to make a failed restore appear successful.

== Scheduling and retention ==

Hourly, twice-daily, daily and weekly schedules use WordPress cron. Traffic caching and low traffic can delay execution. For unattended production work, configure your host to execute wp-cron or WP-CLI regularly with overlap prevention. A queued backup never implies that the server cron is actually running.

Local retention counts completed backup sets and keeps the configured newest sets. After cloud upload confirmation, older local ZIPs with checksum-confirmed cloud copies can be removed while the cloud IDs/checksums/password envelope remain in the private catalogue. Remote deletion is explicit in your provider account; this version does not silently delete remote archives. Recovery snapshots, failed jobs and incomplete imports require explicit review/removal.

== WP-CLI ==

wp ss-backup create --components=database,uploads,plugins,themes
wp ss-backup create --components=database --no-run
wp ss-backup run --max-seconds=3600
wp ss-backup status
wp ss-backup resume --id=JOB_ID
wp ss-backup restore --id=BACKUP_ID --components=database,uploads --yes
wp ss-backup rollback --id=RESTORE_JOB_ID

== Frequently Asked Questions ==

= Can I back up only the database or only uploads? =
Yes. The component selection applies independently to manual and scheduled jobs. Restore also supports a subset of the components present in a verified backup.

= Can I download one ZIP? =
Small backups normally produce one self-contained ZIP. Larger sets use numbered ordinary ZIP parts. Download all parts and keep them together. Each part contains its own manifest; the restore rejects incomplete sets, including missing parts numbered 10 or above.

= Will uninstall delete my backups? =
No. Uninstall preserves private archives, catalogue and recovery journals. Set SS_BACKUP_DELETE_SETTINGS to boolean true to remove configuration/credentials on uninstall; backup files are never recursively deleted by uninstall. Export backups and encryption keys before removing the installation.

= Does this depend on another plugin? =
No. It uses WordPress, PHP standard extensions and the two providers' official HTTPS APIs. Developer test tools are not included in the installable plugin.

== Upgrade notes ==

Before upgrading, complete or roll back any recovery started by an older version. Older undo journals have no original checksum; SS Vault will not guess one or mark an unverifiable rollback successful. Keep private storage, encryption keys and all ZIP parts. The plugin folder, option namespace and WP-CLI command remain ss-backup; install this ZIP as a replacement, not a second concurrent backup worker.

New archives use SS-Backup/3 for chunked large-value records. This release reads formats 1, 2 and 3; older plugin versions cannot restore format 3. Site-specific migration remains outside the supported scope.

The dashboard uses English by default, Bengali when the current WordPress administrator's language is Bengali, and English for other languages. The six-step Setup guide covers private storage, component selection, first backup/download, provider applications, scheduling and safe recovery. The top-level menu contains all working tabs and contextual help.

== Health Check ==

Open SS Vault > Health Check before backing up. Quick check inspects PHP/extensions, current memory headroom, private storage/atomic writes, space, database packet setting, cron configuration, saved provider configuration and unresolved work. Each finding includes a suggested action and relevant settings link. Nothing in site content, database settings or provider accounts is repaired/deleted automatically.

The optional database scan checks one table per request: supported schema, trigger visibility and largest row/value sizes using numeric aggregates only. Size queries have a two-second server limit; a failed/timed-out table is shown as unverified. Reloading or leaving the screen retains the cursor; use Continue to resume. The report has a timestamp and persists across page loads. It is advisory, not proof of future cron execution, live cloud access, all hosting limits or successful recovery. Database scanning can add server load; run it at a quiet time. Fix the reported causes and rerun, then test a staging restore.

== Changelog ==

= 3.0.0-rc.1 (unreleased) =
* Add resumable compressed shared-hosting capture and cross-request large-row frames with source fingerprint checks.
* Complete local verification independently of cloud; isolate retry/cancel into upload journals.
* Preserve verified parts on cancellation and reconcile Google preallocated-ID HTTP 409 by checksum.
* Show compressed source/recorded ZIP sizes and actual local part presence separately; retain optional Online mode and legacy recovery.
* Actual shared-hosting and live-cloud acceptance remain pending.


= 2.2.0 =
* Complement flock with a dedicated non-reconnecting session GET_LOCK mutex per database/site prefix; verify ownership before checkpoints and during capture.
* Capture each database attempt in a unique generation directory and publish it only after capture/schema checks finish; legacy database-directory cleanup cannot delete a live new generation.
* Report host filesystem free space as quota-unverified rather than an account-space pass.


= 2.1.1 =
* Report the actual segment-open failure category, directory visibility, writability and free bytes instead of a generic disk/permission guess.
* Freeze the writer directory, create segments exclusively and retry transient path/handle failures without recreating missing database directories or truncating existing segments.
* Resume recognizes directories already present in a partially committed ZIP; ZIP failures expose entry and libzip/system status.
* Incomplete module uploads show an admin repair notice rather than fataling the public site.
* Health Check can probe create/write/sync/rename/delete in a failed database job directory; this diagnoses current PHP access, not the cause of a prior transient error.


= 2.1.0 =
* Estimate database staging and post-inventory ZIP space; guard ZIP rewrite and large-value writes.
* Preallocate cancellation/control reserve; clean cancelled jobs across phases and free verified database staging before cloud transfer.
* Auto can restart a fresh PHP snapshot after native client/connection failure; explicit Native remains explicit. Redacted diagnostics preserve category/exit/numeric error.
* Bound native failure draining; guard low disk space. Host process supervision and account quotas remain hosting responsibilities.
* Stream large media ZIP verification/downloads without the former 16/32 MiB rejection.
* Preserve completed status when nonessential cleanup fails; improve cleanup diagnostics.
* Harden archived active_plugins decoding and remote database capacity reporting; correct the OAuth return dashboard.


= 2.0.0 =
* Replace two-pass/OFFSET database backups with online native/PHP transaction snapshots; normal post edits can continue.
* Add composite/binary/text keyset paging, raw-byte preservation and browser-independent signed background execution.
* Add private native output spooling, safe cancellation boundaries, lost-connection failure and bounded restart attempts.
* Speed up staged restore with bounded multi-row INSERTs and durable transaction checkpoints.
* Preserve huge current runtime values and authentication keys using database-side copy; strengthen restore write protection.
* Keep legacy formats 1/2/3 and optional Google/Microsoft storage. Cloudflare remains a future optional adapter, not a requirement.


= 1.1.2 =
* Treat overlapping requests as temporary lock contention, never a persistent emergency.
* Clear the exact legacy busy notice on dashboard refresh; preserve all real errors, locks and job state.
* Distinguish unavailable lock storage from a busy worker and allow administrators to dismiss a notice without stopping jobs.

= 1.1.1 =
* Fix the reported per-row memory-budget failure: 64 KiB streaming for individual large TEXT/BLOB/serialized values, with low-memory restore and transactional chunk recovery.
* Preserve old failed job IDs on resume while restarting their database export in the new format; read older completed archive formats.
* Add resumable Health Check with quick environment checks, optional bounded database scan and repair guidance.
* Avoid allocating the legacy maximum NDJSON line buffer for every small record.


= 1.1.0 =
* SS Vault branding, dedicated admin section, glossy responsive dashboard and English/Bengali locale selection.
* Resumable byte-bounded database export, mandatory verification pass, segmented archives and UTC timestamp round trips.
* Correct OAuth query encoding, stable consent fingerprints, serialized settings and provider recovery/failover.
* Verified rollback copies, protected atomic replacement, guarded MU activation and early-load drop-in preflight.
* Durable directory inventory, stale/fatal-worker recovery, independent diagnostics and disk-space checks.
* Preserve current cron/runtime configuration during database restore; retain local copies after size-only cloud confirmation.

= 1.0.0 =
* Initial standalone release: selective components, private verified ZIP parts, optional AES encryption, two cloud providers, resumable workers, staged restore, rollback, import/export, scheduling and WP-CLI.

