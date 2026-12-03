# Shongshoy AI 1.0.0 deployment and migration

Start with a test copy of the website and a dedicated test corpus. The installable ZIP has the WordPress plugin. The `worker` directory is deployed separately through Wrangler. An existing installation opens in legacy retrieval mode. Uploading the ZIP alone leaves its article index and existing requests in place.

## Prepare Cloudflare

1. In the existing Cloudflare account, check the Workers developer plan, R2 status, AI Search entitlement and available AI models. Confirm budgets before enabling any extra service. Use separate staging resource names even when staging shares the account. Keep the current production chat Worker deployed throughout migration.
2. Create or designate one **private, dedicated R2 bucket**. Leave public bucket access, its public development URL and public bucket custom domains disabled. Use Standard storage for frequent syncing. Add the supplied rule `worker/r2-lifecycle.json` to expire only `inbox/` after seven days. On a dedicated new bucket, `npx wrangler r2 bucket lifecycle set BUCKET --file r2-lifecycle.json` applies the file. Merge the rule with any existing lifecycle rules before setting the list. Keep the `articles/` prefix free of manually uploaded files.
3. In AI Search, create one private R2-backed instance in the `default` namespace. Connect that bucket with a service API token scoped to its source and disable any public Search endpoint. Apply the settings below **before the first import**. With the dashboard use Path Filters. For the Instances API the matching keys are `source_params.include_items` and `source_params.exclude_items`.

   | Setting | Value |
   | --- | --- |
   | Source | The same R2 bucket as the Worker's `ARTICLES` binding |
   | Include paths | `articles/**` |
   | Exclude paths | `inbox/**` |
   | Retrieval methods | Vector and keyword, with RRF fusion |
   | Embedding | `@cf/baai/bge-m3` as the initial multilingual candidate |
   | Chunk size and overlap | Start at 320 and 48 tokens. Keep them below the chosen model's input budget |
   | Keyword tokenizer | Start with `trigram` for Bengali spelling variants and mixed-script text, then compare against `porter` in staging |
   | Custom metadata | `language`, `content_type`, and `post_id`, all of type text |
   | Timed sync | Start at 30 minutes. A scheduled scan covers both revisions and deletions |
   | Reranker, rewrite, response cache, summaries and OCR | Off initially. Enable the optional reranker only after measuring quality and usage |

   Test whether BGE-M3 finds the expected Bengali passages, including short names and spelling variants. AI Search also supports multilingual Qwen3 Embedding 0.6B with a larger input window. Changing the embedding or metadata schema can trigger a reindex. [AI Search models](https://developers.cloudflare.com/ai-search/configuration/models/supported-models/) · [R2 data source](https://developers.cloudflare.com/ai-search/configuration/data-source/r2/) · [Path filtering](https://developers.cloudflare.com/ai-search/configuration/indexing/path-filtering/) · [Sync intervals](https://developers.cloudflare.com/ai-search/configuration/indexing/syncing/).
4. Create one D1 database and one Queue with a single consumer. Use the existing storage only if it is already dedicated to this site and this environment. No separate Vectorize, KV, crawler, or additional provider account is required.
5. In `worker/wrangler.jsonc`, set the Worker name, D1 UUID, Queue name, R2 name, matching `R2_BUCKET_NAME`, and AI Search instance name. Set `WORDPRESS_ORIGIN` to the exact public WordPress origin, with the correct hostname and no trailing path. Set `SOURCE_HOSTS` to the comma-separated canonical source hosts used by your posts. The sample configuration uses staging placeholders.

   After provisioning is authorized:

   ```sh
   cd worker
   npx wrangler@4.160.1 deploy --dry-run --outdir .wrangler/dry-run
   npx wrangler@4.160.1 d1 migrations apply YOUR_D1_DATABASE_NAME --remote
   npx wrangler@4.160.1 secret put SYNC_SECRET
   npx wrangler@4.160.1 secret put API_SECRET
   npx wrangler@4.160.1 deploy
   ```

   Create a different random `SYNC_SECRET` for each site and environment. Put the same value in WordPress Cloudflare Migration or set `SHAI_CLOUD_SYNC_SECRET` in that site's `wp-config.php`. Set the new Worker's `API_SECRET` to the value saved in WordPress **AI Model & Connection**. If using GPT, explicitly authorize the selected paid model in WordPress and configure the existing AI Gateway ID and billing/key on the new Worker. The plugin keeps the existing model and prompt options. Fallback is optional and off by default. An administrator can explicitly choose a permitted fallback for specified provider errors. Each attempt counts against the quotas. The proxy path is used when fallback or citation retry is enabled. Use a deployment credential restricted to the Worker and its resources. The runtime uses bindings to create AI Search jobs, so a Cloudflare management API token is unnecessary in WordPress.
6. For direct chat under a Content Security Policy, allow the configured Worker origin in `connect-src`. Allow the plugin's same-site scripts to load on first chat use. Keep WordPress `admin-ajax.php` outside Cloudflare HTML cache rules. Exclude Worker API routes from any custom cache rules. If the browser cannot reach the Worker from the page, the migration screen has an explicit WordPress-proxy setting.
7. Confirm the website's privacy notice covers inference by Cloudflare and any explicitly chosen provider. The Worker disables cache for retrieval queries and private replies, and dispatch persistence stores only a random replay identifier and its expiry. Disable gateway payload logging and cache. The staging bucket stores public content only and is still private at the transport and ACL level.

## Migrate and validate in WordPress

1. Back up the original plugin ZIP and database. Restore the backup to an isolated target and verify articles, KB routes, feedback, reviews, schema, settings and source IDs. Where possible, save a separately restorable backup of the eight rebuildable tables listed below. Do not uninstall the active plugin during upgrade.
2. Install `shongshoy-ai-1.0.0.zip` as a replacement. Open **Shongshoy AI → Cloudflare Migration**. Save the Worker origin without `/chat` and the sync secret. Choose a small batch, starting at three on shared hosting. Click **Check connectivity and refresh measurements**. Keep the database allocation in the exported report. This screen makes cloud requests only for explicit actions or a background synchronization run.
3. Review **Knowledgebase** public post types and the `shai_index_post_allowed` filter before enabling export. Include the Knowledge Base's `knowledgebase` type when intended. For any third-party membership plugin that restricts a nominally public post, implement the eligibility filter for Cron, AJAX, and admin contexts consistently. The exporter never renders blocks, executes shortcodes, or crawls a page.
4. Click **Start or resume article scan**. WordPress stores a cursor and enqueues small batches of public source IDs. Run one batch for a quick check. Use the site's existing reliable WordPress Cron or hosting scheduler to continue. **Pause synchronization** pauses WordPress submissions. Existing Cloudflare queue deliveries and scheduled AI Search jobs can finish. To stop those too, pause the Queue consumer and AI Search in the Cloudflare dashboard. **Cancel current scan** preserves already-submitted content and pauses additional submissions.
5. Watch both local and Cloudflare queues. Review failed article IDs and statuses. Correct the source or binding issue and click **Retry failed articles**. The WordPress exporter bounds processing per article to the pre-existing 2 MiB normalized-source reader budget and reports an error for articles it cannot safely extract. A valid large source is split into files no larger than 48 kB. For anything beyond the source limit, divide the source into eligible published parts or keep the legacy mode until that content is accounted for.
6. Once R2 synchronization finishes, use **Refresh Cloudflare index** to trigger a managed incremental sync, or allow the scheduled sync. A full managed reindex when required by a tokenizer or model change is an AI Search configuration operation. Do that on the private instance and wait for completion before changing cutover settings.
7. Refresh both counts. The cutover gate compares the local submitted-public count to the D1 ready-article count and the D1 document count to the AI Search completed count. It also requires a completed local scan, valid bindings, and zero queued, running, stale, skipped or failed results. Click **Verify indexed documents** to match current object keys and hashes against AI Search results in groups of up to 50. The background sync tick advances the audit when its queue is idle. If the corpus or index changes, refresh and start the audit again. Spot-check the expected public post IDs and R2 revision keys, especially changed and unpublished posts.
8. Use **Compare searches without text generation**. Use a public question and an expected WordPress post ID each time. Save the baseline for several Bengali, English, mixed-language, spelling-variant and Arabic quotation questions. Evaluate top-1 and recall@8, relevant section accuracy, outdated results, and answer sources separately. The minimum software gate requires a passing Bengali case and a passing English case at the saved settings. The evaluation dataset should be larger before production.
9. Check logged-out behavior, allowed and denied roles, optional guests, access expiry, citations, article-scope reviews, settings, saved replies, feedback and both review consent controls using staging. Confirm short, single-sentence, and research modes. Then use **Activate Cloudflare mode** with the verification checkbox. This clears legacy Cron and disables legacy index queries during chat.
10. Test chat again in active mode. Change a public article, verify that stale evidence disappears immediately and the new version returns after indexing. Unpublish a fixture and confirm it disappears. Simulate an outage. Check a Cloudflare request trace and local SQL statement instrumentation. Use **Record active-mode verification** only after those checks pass.

## Clean the large local tables

In active Cloudflare mode, select **Clean Legacy Local Index** only after the site works with the new search backend and your database restore test succeeded. Enter `CLEAN LEGACY INDEX` and confirm the backup checkbox. Use a maintenance window. The plugin checks migration coverage again, inspects visible foreign keys, views, triggers, routines and events, and fails closed if a dependency is found. Audit any external reporting or scripts that may read these tables separately. The legacy indexing lock blocks a concurrent legacy batch. If cleanup fails midway, check the error, keep Cloudflare active, and use the recovery procedure.

| Legacy table (replace `wp_` with your actual prefix) | Purpose |
| --- | --- |
| `wp_shai_chunks` | Locally split article passages. Removed by cleanup |
| `wp_shai_terms` | Local inverted search terms. Removed by cleanup |
| `wp_shai_articles`, `wp_shai_queue` | Local index metadata and legacy work queue |
| `wp_shai_stage`, `wp_shai_stage_terms`, `wp_shai_builds`, `wp_shai_index_errors` | Legacy in-progress builds, staged passages, staged terms and rebuildable indexing failure records |

Canonical articles remain in WordPress. The plugin preserves its settings, feedback, consented review records, usage and quota records, and administrator-authored answers. Approved evidence tied to an older extraction remains valid only if its stored timestamp, heading and excerpt still match the current public source. Curated evidence from the old large-article extractor may require reselection where boundaries differ.

Refresh **Database and Storage Usage** and export the migration report. Compare before and after data/index allocation separately from the original table row estimates. The reported values describe the WordPress database. Disk recovered at hosting level depends on whether these tables have their own InnoDB files and the hosting provider's allocation policy. The dashboard cannot infer host filesystem savings from InnoDB allocation alone.

## Roll back or recover

- **Before cleanup:** Pause AI, then use **Roll back to retained legacy index** in the manager. WordPress resumes legacy retrieval and keeps workers paused while you check how stale the legacy index is. In Knowledgebase, explicitly index changed articles if needed. Reopen chat after verifying fresh results. Reconnect the old Worker and previous plugin ZIP if the installed version itself must be rolled back.
- **After cleanup:** Leave Cloudflare active or use **Emergency disable**. Restore the verified database backup to a separate database first. Reconstruct the eight legacy tables under the site's actual prefix and validate schema and data before any live restore. A table-only restore avoids overwriting feedback and usage written after cutover. Restore the matching `shai_index_schema` and legacy configuration from the backup when switching to a verified legacy release. Do not reset migration flags to force local indexing against an incomplete restore.
- **Worker rollback:** Use the Cloudflare Worker deployment history to return to a verified version that supports the currently installed WordPress protocol and migrations. A previous legacy Worker serves `/chat` and `/health` only. Keep it as a separate rollback target. Recover current articles using the original WordPress content. To replace a lost dedicated backend, point the existing Worker URL at repaired bindings and start a fresh cursor scan from the manager. Preserve the old resources until the replacement passes coverage and staging checks.
- **Access and secret rotation:** Pause processing, rotate the secret on Worker and WordPress, refresh connectivity, then resume. Tickets expire within 25 seconds. A rotation invalidates any earlier tickets or receipts. **Emergency disable** stops WordPress from granting or completing new chat operations, including prepared replies. For an immediate Worker-side stop on already-issued requests, disable the route or rotate the Worker sync secret.
- **Plugin deletion:** The WordPress uninstall handler preserves data by default. Explicit setting `SHAI_PURGE_ON_UNINSTALL` to boolean true opts into destructive local deletion on uninstall. This release does not use uninstall for database space recovery.
