# Validation report: 1.0.1

The original 1.0.0 validation below remains a baseline. For this update, all 111 baseline PHP assertions were rerun, plus 29 new failure/regression assertions: **140 PHP assertions passed**. The expanded Chrome run checks actual rendered OAuth link parameters, saved-draft reload, read-only started/publication controls and immediate account refresh, alongside all baseline workflows. See [1.0.1 findings and verification](REVIEW-1.0.1.md). External live-account acceptance gates remain open; local mocks are not live API validation.

## 1.0.0 Baseline

Date: 2026-11-05. All execution was confined to a disposable local WordPress installation. No production site, account grant, article, existing plugin or theme was modified.

## Implemented modules

| Phase | Files | Result |
|---|---|---|
| Foundation | bootstrap, database, support, settings, repository, admin, REST, assets | Seven plugin tables, capabilities, encrypted settings, revisioned social drafts and twelve admin views |
| Facebook | oauth.php, facebook.php, scheduler.php | Official OAuth, long-lived token exchange, paginated Page discovery, per-Page text, photos, proof-based publication, owned-post comments and engagement snapshots |
| AI | ai.php, settings.php, editor/Studio | OpenAI Responses, Claude Messages, Ollama chat, manual mode, complete stored article input, language-aware article selection, review drafts |
| YouTube | oauth.php, youtube.php | Channel-bound grants, refresh tokens, video snapshots, metadata updates, resumable local video upload, private future scheduling, manual Community drafts |
| Community | comments.php, scheduler.php | Imported context, editable AI drafts, explicit reply approval, duplicate proof, daily limits, cooldowns and supported moderation calls |
| Validation | tests/, phpcs.xml.dist, docs/ | Local fixture tests, mocked API contracts, browser flows, syntax and tailored WordPress-Core checks |

## Automated results

- 38 foundation assertions passed: table installation, safe defaults, capabilities, AES-GCM roundtrip/context/tamper, masked settings/export, Bengali text, canonical source URL, revision/UUID safety, unchanged WordPress source, DST, locks, cron lifecycle, deadline and transport controls.
- 46 mocked API assertions passed: provider-bound one-use OAuth state, Meta token exchange/multiple Pages, dry-run zero publication, per-Page approval/idempotency/overrides, 429 Retry-After, uncertain timeout/503 review, authentication reconnect, complete article request, invented-URL/incomplete-output rejection, all three AI adapters, Google grant/refresh, reply approval/proof/cooldown, metadata preservation, encrypted resumable session and final-chunk reconciliation, Community endpoint prohibition, log redaction.
- 27 additional security/lifecycle assertions passed: ten anonymous REST reads blocked, review-vs-publish/admin capabilities separated, invalid timezone/endpoint/language/destination/oversize input rejected, table-name allowlist, HTML sanitization, literal SQL search, expired/session-changed OAuth state, imported settings forced safe, cancelled-not-published status and reactivation data retention.
- Playwright/Chrome: all twelve views rendered without JavaScript page errors. Bengali draft save, override, blocked unsafe publish, dry-run, encrypted secret UI, one-click mocked publication with proof, AI review-only draft, Community copy-only controls, escaped comments, human reply approval, recurrence save, anonymous REST and invalid REST nonce were exercised.
- Desktop 1440 x 1000 and mobile 390 x 844 screenshots were inspected. Editor, dashboard, comments, library, settings and calendar content remained within the plugin frame; wide tables/calendar scroll inside their own containers.
- All production and test PHP files passed PHP 8.5.10 syntax checks; the admin script passed Node syntax validation.
- Four additional package checks passed using the actual ZIP through WordPress Plugin_Upgrader: overwrite installation, correct plugin name/version/basename, reactivation and exact preservation of social rows, encrypted credentials, settings and source articles. ZIP CRC checks passed.

Total PHP assertions: **111**. Remote responses, keys, Page IDs, channel IDs, AI output and publications were simulated. The resumable protocol test used a nonempty binary fixture, not a validated playable video. It proves local protocol/state handling, not YouTube transcoding or live upload acceptance.

## Coding standards

The full WordPress PHPCS 3.4.1 ruleset was run; 1,082 automatically fixable formatting violations were corrected, followed by the additional runtime fixes. The bundled `phpcs.xml.dist` WordPress-Core profile passes. Its explicit exceptions cover module class-file naming, related classes in one file, required binary/base64/streaming operations, declared custom capabilities, one-minute cron and SQL identifier/data-flow false positives. Table identifiers are closed-allowlisted; external values use wpdb parameterization or structured writes. SQL assembly was reviewed and literal SQL-injection tests pass.

This is **not** a claim that the unmodified full WordPress ruleset is clean. Full documentation/docblock conventions, one-class-per-file naming and direct custom-table/cache advisories remain. These are distinct from the passing tailored runtime profile; no blanket WPCS certification is claimed.

## Reproducing local tests

The development source retains `tests/bootstrap.php`, `foundation.php`, `integrations.php` and `security.php`. They deliberately refuse arbitrary databases: use an isolated QA WordPress root named `social-1.0.0-qa/wordpress` with database `shss_100`, an administrator with ID 1 and the installed plugin. Never remove those guards to run against production. The tests truncate only fixture plugin tables and use fake remote values. Production ZIP excludes test fixtures/tool dependencies.

```sh
SHSS_TEST_WP=/absolute/social-1.0.0-qa/wordpress php tests/foundation.php
SHSS_TEST_WP=/absolute/social-1.0.0-qa/wordpress php tests/integrations.php
SHSS_TEST_WP=/absolute/social-1.0.0-qa/wordpress php tests/security.php
phpcs --standard=phpcs.xml.dist .
```

## Remaining external acceptance gates

1. Meta app eligibility/business verification, required permission approval, correct Facebook Login configuration and a real HTTPS OAuth return with the administrator's browser/session.
2. Real authorized Page text/link/photo publish, Page-task enforcement, paging, comment management and permalink verification. Official Meta docs were partly rate-limited during implementation.
3. Google project OAuth consent verification/production settings, correct Brand Account/channel selection, actual quotas and refresh-token lifetime.
4. A small real private playable-video upload, processing, metadata edit, future publication and comment reply on an authorized channel.
5. A real complete AI response for each intended provider/model and the site's longest article. No model's factual output is automatically trusted.
6. Target-host database advisory locks, outbound HTTPS, cron execution and server timeouts. Action Scheduler integration was code-reviewed but not runtime-tested with that external plugin installed.
7. Staging coexistence with the exact production versions of Shongshoy Core, Polylang, KB, Insights, consent, caching and security plugins. This was not a full site-clone compatibility test.

## Deliberate limits

- No autonomous AI publishing/auto-replies, per the user's human-review preference.
- No Community API, social browser automation or unsupported private endpoints.
- No remote video ingestion, transcoding, Facebook video/Reels publishing, Instagram/TikTok or video generation.
- Comments and statistics update through explicit paginated fetches, not live webhooks. FB statistics cover the latest synced batch; YouTube returns channel/video snapshots, not a historical analytics warehouse.
- Local API usage estimates cannot show the actual remaining shared Google/Meta account quota.
- One 2 MiB video chunk/worker cycle is intentionally conservative; high-volume or large-file throughput needs measured host-specific tuning.
- Source articles are read without expanding dynamic shortcodes or downloading linked documents. Article selection uses a bounded recent result set.
- Human reconciliation is required for ambiguous remote writes. Exactly-once remote delivery cannot be guaranteed across every network/platform/database failure.
- No network-wide multisite activation or whole-network uninstall. No tested PHP 8.1-to-8.5 matrix.

Installable and locally validated does not mean that third-party approvals or live platform acceptance have been completed. Keep dry-run enabled until the staged acceptance gates are met.
