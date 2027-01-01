# Architecture — 3.0.0-rc.1

## New shared-hosting path

SharedDatabase uses short read-only transactions and typed primary-key seek cursors capped at an initial upper key. Each batch writes immutable gzip segments, verifies their logical digest, CRC32 and expanded size, then atomically publishes the segment inventory with its cursor. Killed/uncommitted batch files are removed on replay; committed chunks are retained. Missing/corrupt committed data fails publication. Schema and captured-file checks are incremental; no source-row second pass is required.

Large rows produce bounded start/chunk/end records directly into compressed batch files. Saved column/byte positions and per-column source SHA-256 allow continuation across requests without raw-row spooling. Every new transaction checks the whole row fingerprint first. Changed source values stop rather than mixing versions. Ordinary rows and different tables may still reflect different times: this mode is explicitly rolling, not globally atomic. Unkeyed OFFSET scans are a documented compatibility limitation.

Archive seals all parts, then Backup commits local success. Transfer owns a separate upload journal with backup_id, durable provider session and receipts. Only the source backup owns ZIPs. Upload failure/cancellation never invokes source cleanup; source status stays complete. Active transfer references fence deletion/retention. Retry reuses transfer identity. Legacy failed cloud jobs pass complete-set local verification before upgrade to local success.

Gzip NDJSON is a non-executable plugin recovery format, not SQL.gz. Existing validated DDL, literal-value staging, transactional restore checkpoints, recovery guard, atomic rename and rollback remain in use. Each gzip member is bounded (target 4 MiB expanded) so seeking does not reread the whole database.

The following sections describe the retained optional Online path and shared recovery modules.


## Scope

The first V2 deliverable replaces the slow web-request database export and improves recovery/background execution. It retains the existing component selection, protected archive/cloud protocols and legacy readers. No other WordPress plugin or hosted service is required. File content deduplication and Cloudflare adapters are future extensions, not implemented features.

## Online database snapshot

`OnlineDatabase` validates supported plain InnoDB schemas and retains one transaction for all selected tables. Normal DML, including post edits, can continue. Avoid concurrent DDL/plugin upgrades; pre/post metadata checks reject observed schema changes, ignoring the normal AUTO_INCREMENT counter change. MyISAM/MEMORY, views, triggers, foreign keys/external DDL remain outside automatic recovery scope.

`NativeDump` detects an executable client/version and uses one structured argv invocation with single-transaction, quick, no table locks, explicit complete INSERT columns, hexadecimal binary values and binary result encoding. Client-specific switches depend on the CLIENT version, not an assumption about the server. Protected client options keep passwords out of command arguments and logs. WordPress TLS configurations select the PHP adapter rather than silently downgrading security. A native client may still allocate a complete large row: PHP's memory limit is not a bound on child/server resources.

The native client writes to a unique private spool file. A bounded parser follows it, accepts literal INSERT values only and never executes dump SQL. It preserves binary, NULL/empty, numeric, escape/control and non-UTF8 column bytes. Recognized generated columns are ignored as input values and reconstructed from validated DDL during restore. A nonzero native exit or truncated/unsupported output fails publication.

An active native database read is allowed to drain on cancellation/error rather than severing its result stream. This was introduced after actual cancellation tests crashed the local macOS MariaDB 12.0.2 and 11.4.8 builds when a native client was terminated mid-result. The revised private-spool cancellation and hard-kill tests pass on the LTS fixture. Cancel is acknowledged immediately; actual cleanup may wait for the current read-only query. PHP shutdown does not deliberately kill that query. A surviving child can only write its unique temporary inode and cannot publish a job. Restart uses another attempt/file. Temporary SQL increases private disk needs and is removed after processing; it is never included in the ZIP.

`SnapshotConnection` is the PHP fallback's dedicated read connection. It sets repeatable read, starts one read-only consistent snapshot, returns raw column bytes and explicitly forbids wpdb's automatic reconnect. Composite keyset paging follows actual PRIMARY index order with type/collation-aware literals, preserving uint64 and binary/text keys. Byte-bounded row batches and 64 KiB large-cell reads share that same snapshot. Small unkeyed tables stream unbuffered after a size probe; rare large unkeyed rows use a stable full-scan offset compatibility path within the retained transaction. The native adapter is preferable for large unkeyed data. Headroom, disk and connection failures stop the operation.

`SnapshotWriter` emits the existing non-executable stream-v1/base64 NDJSON protocol, with roughly 4 MiB segments, chained row hashes and explicit counts. Large rows spill privately and become bounded start/chunk/end records. Runtime options, cron and database-backed authentication keys are excluded. Native/PHP output uses the same safe recovery reader; this implementation deliberately retains that proven format instead of introducing a general SQL importer.

No second full read of changing live source data is required. ZIP/file checksums and complete-set verification remain mandatory. A lost process/connection cannot recover the old MVCC transaction: restart the database phase. Automatic retries are bounded; repeated host termination becomes an actionable failed job. Manual Resume resets that attempt budget.

## Background execution, ownership and cancellation

The existing atomic private journal and an OS flock fence the single-host worker. The lock descriptor is close-on-exec so an orphaned read-only native client cannot keep it held. This is a local filesystem architecture, not distributed multi-host locking. Durable database job tables were not necessary for this first local engine release.

`AsyncWorker` dispatches signed, expiring, job-scoped same-site POST requests after the creating request releases its lock. The anonymous route accepts no unsigned commands and no arbitrary SQL, path or executable. Duplicate dispatch is throttled; flock excludes concurrent publishers. Cron is a watchdog; WP-CLI is an independent runner. An administrator-only manual control runs a bounded worker interval when signed loopbacks are blocked. Normal dashboard polling only reads status. Health Check makes a real signed endpoint probe, while stating that endpoint reachability does not prove long PHP/FPM execution capacity.

A worker advances bounded file/cloud/restore phases for around 20 seconds and dispatches its successor; an online snapshot retains its connection for the capture duration. A host hard timeout can still kill PHP. Private snapshot progress exposes phase/rows/liveness without credentials. Backup cancellation writes an out-of-band marker, avoiding the worker's long lock; the owning worker sees it at a safe boundary. A locked file is never deleted to steal ownership.

## Restore and preservation

All parts and staged contents are verified before cutover. Server-computed recovery names, validated DDL, quoted identifiers and hex row values prevent archive SQL execution. Small rows use byte/packet-bounded multi-row INSERTs and transactional durable record cursors. A normal row whose hex INSERT would exceed the packet budget is internally streamed instead. RecoveryDatabase uses a dedicated connection that refuses silent reconnect for both restore-index and row/checkpoint transactions. A lost connection fails the batch; server rollback and the persisted checkpoint decide its replay. Large values use owned chunk tables and checked database-side reconstruction; max_allowed_packet and database resources must accommodate each whole value. Formats 1/2/3 stay readable.

Current `ss_backup_*`, cron and authentication-key options are removed from the staged options and copied from the current table using INSERT...SELECT. This avoids loading an enormous cron/runtime value into PHP and preserves the key protecting current credentials. A final atomic multi-table rename swaps the supported set, with original tables retained for rollback. Checkpoints handle interruptions and SQL errors; failed SQL must never be treated as an empty successful table.

The owned MU recovery guard suppresses other plugins/themes and blocks ordinary frontend/admin/REST writes while allowing SS Vault's authenticated control routes and signed worker endpoint. Login remains available; WordPress cron is restricted to the recovery worker. CLI/external DB writers remain the operator's responsibility during the restore window. Early-load drop-ins remain rejected before automated changes. MU entrypoints, protected same-directory file replacements and checksummed undo/rollback retain the earlier safeguards.

## Files, cloud and boundaries

Components remain database/uploads/plugins/themes/MU/other. Files have an independently verified capture window and merge restore semantics. Ordinary database edits do not require pausing, but selected filesystem content still needs stability while it is copied. A global filesystem/database point-in-time claim requires host snapshot/versioning support.

Google and Microsoft adapters retain PKCE/state, encrypted credentials, resumable transfer, provider checks and verified cloud retrieval. No real cloud account was used in local QA. Missing parts must match original SHA-256 before restore. Size-only cloud confirmation cannot authorize local deletion.

A future Worker/Workflows/R2 adapter can coordinate jobs and store immutable multipart artifacts. It will remain optional, use scoped signed origin requests, and cannot replace an origin snapshot connection or hosting capabilities. No Worker is deployed and no Cloudflare account is contacted by this release.

## 2.2.0 concurrency and capture publication

Storage::lock acquires both a dedicated non-reconnecting database session mutex and the filesystem flock. The SQL mutex name hashes DB_NAME and the site prefix, so a replaced lock inode or a different filesystem view does not suffice to enter a second worker sharing the same session-affine database backend. Save/capture heartbeat verifies ownership. Lock loss refuses further checkpoints; release never reconnects. This requires GET_LOCK/IS_USED_LOCK/RELEASE_LOCK and one additional persistent connection. Independent multi-primary backends without shared named-lock semantics are not supported by this mechanism.

An online attempt writes only into its own random capture-<token> directory, recorded in its private job. Existing fixed /database cleanup cannot remove that live generation. After the source snapshot closes, schemas() reads back every segment, checks its logical record digest and row count, then the worker verifies lease/cancellation and renames the completed directory to /database. No new source-database pass is performed. Missing/corrupt segments cannot be replaced by invented empty tables. Archive formats remain unchanged. External deletion of the live generation still stops capture safely; it cannot be repaired by inventing missing data.

Health's filesystem free-space result is always quota-unverified rather than a green account-capacity claim. Metadata estimates are conservative approximations; hosting account quota/usage must be obtained separately.
