# Shongshoy AI 1.0.0 release verification

Recorded on 29 November 2026. Verification used Node 26.13.1, PHP 8.5.10, WordPress 7.1.2, an isolated MariaDB 12.0.2 database, local Wrangler 4.160.1 and Chromium. No production services or credentials were used.

| Area | Result |
| --- | --- |
| Build | PHP lint passed for 32 plugin and test PHP files. Node syntax checks passed for plugin, Worker and test JavaScript. TypeScript validated the two new Worker modules against Wrangler-generated runtime and binding declarations. The preserved inference module passed its JavaScript checks and matches the prior Worker 0.6.0 source byte-for-byte. |
| Cloudflare configuration | Wrangler dry-run bundled the Worker with D1, private R2, Queue, AI Search and AI bindings. All three D1 migrations applied in local workerd. |
| Worker | 6 new integration tests with SQLite, a controlled bucket and controlled providers. Passed signature, CORS, tamper rejection, expiry, replay, signed receipt streaming, duplicate ingestion, reordered delivery, retry exhaustion/recovery, stale-result removal, exact revision coverage, deletion, bounded Unicode requests and concurrent quota exhaustion. |
| Existing behavior | 44 existing JavaScript checks passed for source presentation, Worker validation, model adapters and legacy contracts. Five existing PHP harnesses ran 342 assertions for evidence, model configuration, language and intent routing, prepared replies and answer modes. The PHP harnesses were supplied the new class and default WordPress option stub where needed. |
| Real 0.6.3 upgrade | 11 checks across two PHP processes. The original 0.6.3 plugin first created a searchable Bengali article and feedback. The 1.0.0 plugin retained its fingerprint, feedback, model preferences and quota, and legacy search found the same article immediately after upgrade. Cloudflare mode and the full synchronization scan still required explicit configuration. |
| WordPress / MariaDB | 41 checks in the controlled end-to-end harness. Tested public article selection, blocked private and draft export, password exclusion, multi-document Unicode split, interrupted migration resume, Bengali/English comparisons, exact coverage gating, authorized cutover, signed chat completion, monthly budget rejection, unpublishing, controlled outages, fallback approvals, backup confirmation, dependency blocking, cleanup and post-cleanup retrieval. |
| Browser | Passed the WordPress-rendered widget at 390 and 1440 CSS pixels with controlled WordPress and Worker HTTP responses. Confirmed no AI AJAX or Worker request before opening, lazy renderer loading, complete signed receipt handling, Markdown and source links, and Escape to close. |
| Security | Worker and WordPress both gate a direct request. The one-use ledger has only the ID and expiry, and browser tickets seal inference payloads with authenticated encryption. Verified nonce, session isolation, wrong-chat rejection, bad receipt and duplicate receipt handling. Cloudflare-mode search fails closed during a simulated outage and rejects results from superseded article revisions. |

## Database and performance measurements

| Local fixture allocation | Before cleanup | After cleanup |
| --- | ---: | ---: |
| MariaDB Shongshoy AI table data and index allocation | 475,136 bytes (464 KiB) | 278,528 bytes (272 KiB) |
| Post-cleanup measured AI option payload |  | 6,867 bytes |
| Legacy inverted-index SQL statements during the controlled direct-chat and rejection/replay checks |  | 0 |

The SQL trace includes 345 total statements over the full preparation, accepted completion and deliberate invalid or replayed completions exercised by the harness. Authentication, WordPress option handling and usage accounting still use SQL. This is an integration trace, so it does not represent real page latency, CPU or a per-request production query count. The table allocation in the test database is below the 20 MiB target for this small corpus. Production size and reclaimed filesystem space need actual production measurements after a verified migration. See [recorded WordPress checks](tests/wordpress-results.json).

## Boundaries of verification

- The new architecture was exercised against controlled search and generation bindings. Live Cloudflare credentials, the production article corpus, Greenhost query/CPU/RAM traces, managed Bengali retrieval quality, and the production site's database are outside the results. Confirm them on the existing account and staging site before cutover. The app supplies a real comparison and document audit for that process.
- Exact managed hybrid ranking, normalization across Bengali spelling variants, mixed-language and Arabic recall, provider latency, and the site-level billing envelope remain staging acceptance tests. The isolated tests verify Unicode preservation, routing, scope and response handling. They do not score a live embedding model.
- The browser uses server-sent events for generation progress and the signed completed result. The widget renders answer text after WordPress validates it against current articles. Provider token-by-token display is outside this release.
- The compatibility path is used when configured to proxy inference, when the existing citation retry is enabled, or when an approved fallback model is configured. Allow for origin waiting time in these settings.
- The controlled browser used the existing widget markup and assets. The deployed combination of the Premium theme, Knowledge Base, Insights, Polylang, Rank Math and Greenhost needs a staging smoke test. PHP 7.4 compatibility was maintained in syntax and APIs used; the available execution runtime for this test was PHP 8.5.10.
- Account-level pricing examples and documented platform limits are in [Architecture and costs](ARCHITECTURE-AND-COST.md). Publishing the Worker, changing billing entitlements, activating Cloudflare mode and deleting a production table are distinct operator actions.

## Reproduce locally

From the extracted release folder, use `node --test tests/cloud-worker.test.mjs`. For the WordPress tests, the supplied harness guards against accidental use outside the disposable `shai_cloud_qa` MariaDB instance. Set `SHAI_TEST_BOOTSTRAP` to a local WP installation configured for that disposable database and socket under `/private/tmp/shai-cloud-qa/`. Give each run a fresh table prefix, then run `php tests/wordpress-cloud.php`. The version upgrade check also accepts `SHAI_BASELINE_DIR` and runs `tests/wordpress-upgrade.php baseline` and `tests/wordpress-upgrade.php upgrade` as separate processes on the same prefix. Browser QA uses `SHAI_BROWSER_HTML` pointing to WordPress-rendered widget markup and `CHROME_PATH` when Chromium is installed outside the Playwright bundle. The server and database are fixtures that should never point at a live environment.
