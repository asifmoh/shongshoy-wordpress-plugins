# SS Vault — Easy Backup & Restore 2.0.0

Standalone selective backups and staged recovery for single-site WordPress. No other plugin, hosted broker or Cloudflare account is required. The stable internal folder/namespace remains `ss-backup` / `SSBackup`.

Install **SS-Vault-2.0.0.zip** and open **SS Vault**. English is the default; Bengali follows the administrator's Bengali dashboard language. Choose Auto (recommended) in Settings > Database engine. If a native client fails, choose PHP, save and Resume; a hosting constant takes precedence. Run Health Check, test a database-only backup and verify a staging restore before production use.

The database engine now uses one online InnoDB snapshot: a compatible native dump client is preferred; a retained PHP transaction provides the fallback. Ordinary post edits can continue. Avoid schema/plugin updates during capture. The browser observes a signed background worker and can be closed. If loopbacks are blocked, the authenticated Run manually if stalled control can advance a bounded worker run; fixing background dispatch or using the host runner is preferable. A killed snapshot restarts its database phase; it cannot resume a lost transaction.

Native output is parsed as literal data into bounded recovery segments; SQL from an archive is never executed. The native adapter temporarily spools private SQL outside the web root. Cancellation acknowledges the request promptly and lets an active read-only query finish safely before cleanup. A native child may finish its private output after its PHP parent dies; that output is never accepted as a completed recovery point.

Restore verifies every part, stages supported tables, preserves current runtime/authentication keys within the database, imports bounded batches, and retains rollback copies. Restore has a separate maintenance window; regular WordPress write endpoints are blocked while recovery is active. External database writers must also be stopped for restore. Database and files have separate capture windows; this is not an atomic filesystem-plus-database snapshot.

Read [requirements and upgrade notes](readme.txt), [architecture](docs/ARCHITECTURE.md), [recovery](docs/RECOVERY.md), [actual validation](docs/VALIDATION.md), [static analysis](docs/STATIC-ANALYSIS.md), [contributing](CONTRIBUTING.md) and [security reporting](SECURITY.md).

Finish an older partial restore before upgrading. Completed archive formats 1/2/3 remain readable; new archives retain format 3 for compatibility. Preserve passwords, keys and every ZIP part. Cloudflare Workers/R2 and incremental content reuse remain optional future adapters, not dependencies or features advertised as implemented in this ZIP.
