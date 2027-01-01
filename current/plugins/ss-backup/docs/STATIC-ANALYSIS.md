# Static analysis decisions

WordPress.org Plugin Check 2.2.0 was run against the actual installed SS-Vault-1.1.2 ZIP, without check/directory exclusions or an ignore-codes command flag. Development tests/screenshots are omitted from the install ZIP.

The runtime has **0 reported errors and 75 warnings** after explicit, line-specific reviewed exceptions. This is a static-check result, not a WordPress.org directory approval or proof that no vulnerability exists.

## Reviewed exceptions retained in source

- Direct filesystem calls implement local atomic renames, private modes, file locks, chunk offsets and binary streams. FTP/SSH WP_Filesystem transports do not supply those recovery invariants. The plugin therefore requires direct access to a shared local private filesystem; it fails rather than falling back to a public directory.
- SQL identifiers are quoted by `Support::identifier`; ordinary values use `$wpdb->prepare`, validated numeric cursors or binary hex literals. SQL schema export/import necessarily uses dynamic identifiers and server-generated DDL. Import accepts only site-prefix table names, restricts DDL to plain InnoDB, and computes all staging/rollback names itself. No request field is passed as an executable query. `Support::query` rejects actual SQL failures, including failures that would otherwise produce apparently empty backups. There is no blanket suppression of input, capability or output checks.
- Domain exceptions are not rendered as HTML. REST serializes errors as JSON; the dashboard escapes text, HTML handlers use `esc_html`, and WP-CLI handles terminal messages. ZIP download bytes intentionally remain unescaped under `application/zip` after authorization, nonce and SHA-256 checks.
- The upload nonce is checked before entering its filesystem-lock closure. PHP temporary upload metadata is validated with upload status, `is_uploaded_file`, a byte bound and strict archive-name/offset checks.
- OAuth callbacks use an expiring, one-use state bound to the administrator, login session and current client configuration, with PKCE. A WordPress action nonce is not substituted for the OAuth state protocol.
- `DOCUMENT_ROOT` is server metadata canonicalized with `realpath` to reject public storage. `var_export` is used to generate quoted literals in the owned recovery guard, never to log secrets.

## Remaining warnings

| Finding | Count | Decision |
| --- | ---: | --- |
| Direct database queries | 36 | Backup/restore needs fresh schema/data and explicit transactions. |
| Uncached database queries | 35 | Caching these reads can hide source changes, failures or recovery checkpoints. |
| Schema inspection/change | 1 | SHOW CREATE TABLE schema inspection is deliberate and checked. |
| `WPQueryParams.PostNotIn_exclude` | 2 | These refer to the filesystem exclusion preference named `exclude`; neither is a WP_Query exclusion. |

| Production emergency logging | 1 | A fixed diagnostic is logged only when both private journal and independent diagnostic persistence fail; no credentials/data are logged. |

These warnings remain visible. See `plugin-check-report.json` for the normalized final report. Review changes to these call sites manually; do not reuse exemptions for arbitrary new operations.

The large-value module uses only bounded SUBSTRING reads of discovered columns, hex chunk INSERTs into owned staging tables, ordered database-side aggregation and numeric length checks. Session aggregation/SQL-mode/timezone settings are restored. The Health module inspects discovered site-prefix tables and numeric length aggregates with fixed server time limits; failed queries are visible as unverified, not passed. It stores only its own non-autoloaded report and removes its own private write probe. These call sites were reviewed individually; no input/output/capability or security check is disabled globally.


## V2 native, transaction and streaming decisions

New streaming modules explicitly annotate direct local filesystem operations. WordPress filesystem transports cannot provide a growing native-process descriptor, seekable recovery stream, private mode changes, close-on-exec flock or checked atomic checkpoints. Exceptions are limited to those operations; source jobs and paths are validated and private, never arbitrary archive/request destinations.

The two proc_open call sites are deliberate optional native-adapter exceptions to Generic.PHP.ForbiddenFunctions: a trusted binary version probe and a fixed structured dump argv. There is no shell command assembly, request-supplied command, archive SQL execution or password argument. The binary is discovered/configured by the server; its version is validated. Private client options and spools are cleaned. This annotation is a review rationale, not proof of WordPress.org approval; native subprocess use requires explicit directory/security review.

The PHP unkeyed adapter deliberately uses schema-quoted MYSQLI_USE_RESULT/fetch/free after a server-side row-size bound because wpdb buffers complete results. SnapshotConnection and RecoveryConnection prohibit automatic reconnect within a transaction; RecoveryDatabase restores the control connection in finally and invalidates failed writer connections. Live state/schema/checkpoint queries must not be cached.

The install ZIP excludes all destructive QA fixtures/tools/screenshots. Plugin Check is rerun against a clean installation of that artifact, with no check/directory exclusions; the contributor source archive is not the install artifact. Browser/HMAC, actual credential-file quoting, native parser boundaries, SQL connection loss and packet-boundary recovery have separate functional tests. Static annotations do not substitute for those tests.

## 2.1.0 final check

Clean install ZIP extraction: 0 errors, 65 warnings. The two Capacity warnings are uncached SHOW TABLE STATUS metadata reads for live space estimation. The additional archived active_plugins unserialize warning is reviewed: allowed_classes=false prevents object instantiation and only string elements survive; no archived object is used. Control-file fopen/fwrite/fsync/close, emergency-reserve unlink and bounded rmdir require local descriptor semantics and have call-specific rationale. Domain exceptions are REST-encoded/HTML-escaped at their sinks. These exceptions do not disable nonce/capability/path or output checks globally.

## 2.1.1 diagnostic/replay patch

Installed ZIP runtime: 0 errors, 66 reviewed warnings. The additional set_error_handler warning is deliberate: one fopen warning is captured to classify OS failure without exposing raw private paths; the previous handler is restored in finally. This is not persistent/global suppression. SnapshotWriter uses the existing scoped local-stream exception for exclusive creation, mode protection and an owned failed-directory probe. ZIP diagnostic exceptions are JSON-encoded/HTML-escaped at output. Directory replay uses ZIP metadata rather than suppressing add failures.

## 2.2.0 concurrency/capture patch

Clean ZIP extraction: 0 errors, 66 reviewed warnings. New WorkerLease calls GET_LOCK/IS_USED_LOCK/CONNECTION_ID/RELEASE_LOCK through a dedicated wpdb session using fixed SQL/prepared internal hashed names. These are session state queries and must not be cached; generic static checks do not replace this manual review. The connection refuses reconnects. Storage verifies ownership before checkpoints; snapshot capture checks ownership/cancellation during work and before publication. Generation path components are fixed database or capture- plus a validated 32-hex token. Segment readback hashes raw captured lines and counts logical rows before renaming; no SQL from an archive is executed.


## 3.0 shared capture and independent transfers

SharedDatabase constructs read-only queries exclusively from discovered schema identifiers, integer byte/row positions and type-aware primary-key literals. Binary cursors are base64 encoded before JSON persistence. Source lengths/SHA-256 are computed in the bounded read transaction. Raw arbitrary SQL and archived expressions are never evaluated. SnapshotWriter generates gzip with a local zlib filter and checks raw line digests, row counts, gzip CRC32 and expanded byte count after close. Filenames are internally generated, exclusive and checked; replay removes only unpublished members of the current table under the owned private generation. Recovery opens gzip through a local seekable stream and retains the existing literal-record validator.

Transfer journals reference a validated backup ID; no cloud callback/session/credential is exposed by publicJob. Local deletion fences active backup_id references. Google HTTP 409 is reconciled using its durable preallocated ID plus provider MD5 and expected size. Error reasons accept only a short alphanumeric provider code; raw response messages/session URLs are not displayed. No backup-plugin SDK or copied third-party runtime is loaded. The release candidate still needs actual shared-host and live-provider acceptance.


Final 3.0 candidate clean extraction: 0 errors, 66 warnings. The own database connections explicitly unregister their own wpdb placeholder query callback on close; the main WordPress database callback is preserved. Archive metadata is bounded during creation, duplicate sealing metadata is released before readback, and legacy metadata too large for current PHP headroom fails with a clear exception before decoding. These changes have functional all-component and connection-lifetime regression coverage.
