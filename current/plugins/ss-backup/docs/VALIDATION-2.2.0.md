# SS Vault 2.2.0 validation — 2026-11-18

This is isolated local acceptance, not a completed backup on the user's production host. The supplied production log proves PHP could not see the snapshot directory while opening wp_posts segment 13. FTP later shows files; the user confirms idle files while failed. Shared hosting is confirmed; NFS, multi-node routing, a specific cleanup actor, or a hosting fault is **not** proven. The user confirms a **5 GB hosting disk/storage quota**, with 1.48 GB used at their observation; PHP's reported 272 GB is volume space, not a measured account allowance.

## Implementation

- A dedicated non-reconnecting database session takes a GET_LOCK mutex keyed by database name/site prefix, before flock. Ownership is checked during capture and before journal checkpoints. Lock replacement on the filesystem alone cannot enter a second worker sharing this database backend. The host must support session GET_LOCK/IS_USED_LOCK/RELEASE_LOCK with session affinity and one additional connection. Independent multi-primary backends do not share a mutex automatically.
- Each attempt writes a random capture-<token> directory. The fixed database directory is published only after source capture closes, schema checks pass, every exported segment's row count/digest is read back, cancellation is checked and lease ownership is verified. It is renamed within the same private job directory. No second source-database pass is performed. Missing/corrupted segments cannot become an invented empty table or completed backup.
- Failed-directory Health probes understand the active capture generation. Host filesystem free space is quota-unverified/warning, not a green account-capacity claim. Metadata space estimates are conservative approximations; they do not reserve or measure a user quota.

## New fault acceptance

**12 lease/generation assertions**, actual WordPress/MariaDB and a real second PHP process: replace worker.lock while held and prove its new inode can be independently flocked; the database mutex still blocks the second worker. Kill only the test lease connection and prove checkpoint cannot reconnect/overwrite. Delete a legacy fixed database directory during a live capture and verify the unique generation survives. Publish/restore every row and rollback exactly. Delete the actual live generation mid-export and prove no partial database is published; Resume creates a fresh generation. Separately delete and corrupt captured files before publication and prove readback rejects both. Health reports account quota unknown.

## Final large database measurements

Disposable WordPress 7.1.4, PHP 8.5.10, MariaDB 11.4.8, macOS arm64/local POSIX filesystem; native MariaDB client 12.0.2. Capture/restore workers use 48 MiB PHP memory; native child RAM is separate.

| Adapter | Capture plus segment readback | Complete verified local DB backup | Restore | Concurrent post edits |
| --- | ---: | ---: | ---: | ---: |
| PHP | 10.77 s | 17.32 s | 18.33 s | 270 |
| Native | 10.92 s | 17.24 s | 18.55 s | 267 |

Warm local results for **1,500,000 representative rows**, excluding media/cloud; not a production-speed promise or same-host Updraft comparison. Every binary/composite uint64 key/value matches its streaming SHA-256; two tables and a real edited post agree on one source transaction epoch. Restored Unicode/control/latin1/generated/unkeyed data match; rollback returns pre-restore data and edits.

Native cancellation, PHP SIGKILL/restart and a nonzero native exit pass with the new lease/generation/readback. The online connection-loss fixture specifically excludes the mutex session so it still kills the actual snapshot connection; 25 contracts pass.

Real individual 3/8/32/64 MiB values, serialized/runtime options, composite/no-key schemas: PHP/native backup, exact restore, injected failure/resume and rollback pass. PHP export peak 42,467,328 bytes; native export peak 39,845,888 bytes; restore 39,845,888 bytes. Captured row-count/digest readback is included. Browser closure, signed authorization boundaries, blocked loopback/manual fallback, maintenance write guard, incompressible 64 MiB media authenticated download SHA-256, and Bengali/English fallback tests pass. Test web server is stopped after acceptance.

## Regression and artifacts

Lease/generation 12; release recovery 16; worker attempts 5; integration 114; database-stream 9; mocked cloud 40; recovery failures 24; lost recovery connection 6; upgrade safety 15; edge safety 12; review regressions 6; worker notice 14; Health 17; archive replay 12; cutover-after-rename journal failure 5; both OAuth start handlers pass. Payload tests run at 48 MiB; cloud mock harness buffers remote objects and uses normal test memory, not a live transfer/memory benchmark.

Install/source CRC, required-module presence, runtime source equality and syntax are verified by the release build. Official Plugin Check on a clean ZIP extraction reports **0 errors / 66 reviewed warnings**, without check/directory exclusions; this is not WordPress.org approval. See plugin-check-report.json. The candidate ZIP itself was installed and passed all-six-component backup, exact post/upload restore and exact rollback. An actual PHP memory fatal (expected nonzero exit) persists the failed job/emergency diagnostic, releases its database lease when the process ends, and resumes successfully. Tests/tools/screenshots are excluded from the install ZIP. Historical 2.0.0/2.1.0/2.1.1 reports remain separate.

## Remaining production limits

This is a concurrency/capture-integrity improvement, not proof of what removed or hid the production directory. A hosting cleaner, quota enforcement or nonpersistent/private-path visibility can still remove a unique generation; the plugin must then stop safely. Actual production backup/restore and real Google/Microsoft account authorization/transfer/restore remain untested. No real Linux/NFS/multi-host/shared-database-proxy matrix or PHP 8.1/MySQL 8 runtime matrix is claimed. The host must provide persistent private storage, atomic rename, compatible locking and adequate account quota. Long native jobs still need appropriate host process supervision; PHP cannot bypass hard FPM deadlines or supervise a child after its own SIGKILL. Native SQL and converted segments can coexist during capture.

The 11 GB estimate reported on production is conservative metadata-based staging allowance; it is not measured output size or a requirement to buy precisely that amount. The user's 3.52 GB remaining account space must be checked against actual staging/ZIP use independently. Raising limits, deleting data or blaming hosting is not established as the fix by these logs. Multisite, foreign-key/trigger/view schemas and cross-prefix restore remain unsupported. Backup permits ordinary supported InnoDB post edits; schema/plugin changes are excluded. Restore requires a maintenance window and quiescent external DB/CLI writers.
