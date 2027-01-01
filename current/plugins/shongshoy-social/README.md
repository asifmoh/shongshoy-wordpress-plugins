# Shongshoy Social 1.0.1

This maintenance update fixes reviewed OAuth links, account disconnection, transient token refresh, resumable-upload immutability, reply transactions, recurrence checkpoints and saved-draft/editor behavior. See [the 1.0.1 review](docs/REVIEW-1.0.1.md) for findings and verification. Updating preserves existing settings, credentials, social drafts and publication proofs; database schema remains 1.

Approval-first WordPress social publishing through official Meta Graph and YouTube Data APIs. Author: Shongshoy.com. License: GPL-3.0-or-later.

## Install and start safely

1. Back up WordPress files and database. Test on a staging site first.
2. Upload `shongshoy-social-1.0.1.zip` through Plugins > Add Plugin > Upload Plugin and activate. Confirm replacement if version 1.0.0 is installed. The ZIP contains the same `shongshoy-social` folder and plugin basename. It is a separate plugin, not an Insights, Core, KB or theme update.
3. Open Shongshoy Social > Settings. A new installation starts with live publishing OFF, dry-run ON, manual AI mode and both recurring schedules disabled.
4. Complete the provider setup below. Test each account connection, sync a small batch and create a draft for one Page.
5. Use Dry run. This checks the saved payload locally; it does NOT prove that Meta or Google will accept it.
6. After reviewing the draft and account permissions, enable live publishing and turn dry-run off. Select the destination, review per-Page overrides and click Publish Now. This saves your explicit approval and requests one bounded queue cycle. Additional destinations and video chunks finish in background cycles.
7. Confirm the actual remote post ID and View publication link. A queued or uncertain job is not a confirmed publication. Keep a real platform-side test small before enabling recurring draft generation.

All AI-generated posts and replies require human approval. Recurring schedules generate review drafts only. There is no autonomous AI publication or auto-reply mode in this release. An approved scheduled item can publish later without a second click.

## Requirements

- WordPress 6.7+, PHP 8.1+, 64-bit PHP for large video offsets, OpenSSL AES-256-GCM and working WordPress HTTP transport.
- HTTPS WordPress admin and REST API; MySQL/MariaDB supporting InnoDB and `GET_LOCK`. Operations fail closed if the database lock is unavailable.
- Current browser, working WordPress cron or Action Scheduler, and outbound HTTPS to selected providers.
- Local readable Media Library video files for YouTube. R2-only/external video attachments are not downloaded or uploaded automatically.
- Network-wide multisite activation is rejected. Configure each site separately.

Validated locally on WordPress 7.1.2 / PHP 8.5.10 / MariaDB 12.0.2. Other version combinations are requirements, not a tested compatibility matrix. No real Facebook, Google or AI account was used in QA.

## Meta / Facebook Pages setup

1. Create a Meta developer application owned by the appropriate business. Add the supported Facebook Login / Facebook Login for Business and Pages use cases for your app type. Dashboard labels and eligibility vary by Meta account.
2. Configure your HTTPS site domain, privacy-policy URL and user-data deletion instructions in Meta. Copy the App ID and App Secret into the plugin Settings. The secret is encrypted and is never returned to the browser after saving.
3. Copy the exact Facebook OAuth callback shown in Settings into Meta's Valid OAuth Redirect URIs. Do not guess the hostname, www variant or query string. Save configuration before connecting.
4. Leave the versioned Graph API field at the supported baseline `v26.0`, or set a supported version for your reviewed app after staging tests. It is configurable and is not advertised as the latest version. If your app requires a Facebook Login for Business configuration, enter its configuration ID.
5. Base scopes requested: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`. Comment features additionally request `pages_read_user_content`, `pages_manage_engagement`. The optional insights toggle requests `read_insights`; the implemented analytics currently use post engagement summaries, not a full Page Insights historical importer.
6. While developing, authorize with an app-role user who has the necessary Page tasks. Publishing for users outside app roles usually requires the relevant advanced access, App Review and, where Meta requires it, business verification. A permission shown in the plugin is not a substitute for Meta approval.
7. Open Facebook Pages > Connect Facebook Pages. Authorize the intended Pages. The first authorized batch is stored; Discover more Pages continues pagination when necessary. Test each Page and Sync posts.
8. Enable comment permissions before reconnecting when adding comment management. Sync Page posts, then fetch comments from a chosen owned post.

Page tokens can be invalidated by password/security changes, permission removal, business changes or app configuration. Reconnect when prompted. Disconnect removes local credentials and cancels unstarted local jobs; already-started uploads and remote schedules are retained as Review because they may still exist remotely. Revoke the app grant in Meta separately when retiring the integration. The plugin never requests Facebook passwords or browser cookies.

Meta documentation was intermittently inaccessible/HTTP 429 during development. The implementation uses versioned official endpoints and mocked response contracts; App Review and a real authorized Page publication/comment/photo test remain required before production rollout.

## Google / YouTube setup

1. In Google Cloud create/select your project and enable YouTube Data API v3.
2. Configure Google Auth Platform Branding, Audience, Data Access, privacy-policy URL and authorized domain. Add your Google account as a test user while in Testing. Testing grants can have short refresh-token lifetimes; use the appropriate production publishing/verification process for lasting use. Production status alone does not verify requested sensitive scopes.
3. Create an OAuth client of type Web application. Add the exact Google OAuth callback displayed in the plugin to Authorized redirect URIs. Save the Client ID and Client Secret in Settings. This uses a client secret, not a Google service-account JSON.
4. Read-only access requests `youtube.readonly`. Upload adds `youtube.upload`. Video editing or comment management adds `youtube.force-ssl`. Request only features you need, then reconnect after changing scopes.
5. Open YouTube Channels > Connect YouTube channel. Select the correct account/channel or Brand Account during consent. Each grant must resolve to one channel. Repeat authorization for another channel and check the saved channel ID.
6. Test connection and Sync videos. For an upload, create a YouTube video item, select a real local Media Library video, enter title/description/privacy, select the channel and explicitly approve.
7. Uploads use resumable sessions and 2 MiB chunks, one bounded step per worker cycle. Large uploads can take many minutes or hours on low-frequency cron. Keep the source file unchanged and available until completion. Test a small private video first.
8. YouTube's future `publishAt` is submitted with private visibility. A remotely scheduled video remains `remote_scheduled` until a later API check confirms public visibility. Allow sufficient upload/processing time before publication.

Community Posts have no implemented official publishing endpoint: save a Community draft, click Copy text and publish manually in YouTube Studio. This plugin never creates a fake video to simulate a Community Post.

Quota shown is locally recorded calls/estimated units, not the project's authoritative balance. Other applications can consume the same project quota. Check Google Cloud for the actual quota and restrictions. API costs/quotas and app policies can change. Channel statistics are API snapshots, not YouTube Analytics API reports.

## AI providers and editorial workflow

Manual mode needs no AI key. For OpenAI or Claude choose the provider, enter a model ID available to your account, save the corresponding API key and explicitly authorize sending selected content to that provider. Use Test AI connection. AI calls can incur charges.

OpenAI uses `/v1/responses` with `store:false`; Claude uses Messages with the supported `2023-06-01` API version; Ollama uses non-streaming `/api/chat`. Provider retention policies still apply. Model availability, context limits and pricing are controlled by the provider.

Ollama must be reachable from the WordPress server through a public HTTPS reverse proxy with authentication. Do not expose an unauthenticated Ollama daemon or assume your laptop's localhost is accessible. Private/loopback endpoints and URL credentials are rejected. Only a saved, safe HTTPS base URL is allowed.

Article selection supports published public post types, including accessible KB content and Polylang translations. The complete stored article content and a readable text form are sent; content exceeding the 1.2 MB safety boundary is rejected, not silently truncated. Dynamic shortcode output, linked books/PDFs and remote source documents are not fetched or claimed to have been read. The model's context limit can still reject a large article.

The application supplies the real WordPress permalink and rejects model-generated HTTP URLs. It does not guarantee factual accuracy, quotation accuracy or the truth of generated arguments: review every draft and source. Topics, custom instructions, language, tone, audience, hashtags and per-Page overrides are editable. Costs are estimates from provider-reported token counts and the rates you enter, not billing reconciliation.

## Scheduling and operational controls

Disabled defaults: Bengali 09:00 and English 21:00, Europe/Berlin. Daily/weekly/selected-weekday rules can rotate original topics and article drafts. Review every generated draft. Recurring article rotation chooses from the latest 20 matching articles, not a whole-site archival index.

Approve & schedule schedules a reviewed revision. Editing before publication cancels its pending jobs and requires new approval. Started, uncertain or published revisions must be duplicated instead, including resumable uploads waiting between chunks. Duplicated video drafts reset the old publication time and default to private visibility. Pause all background work is a global stop; it does not cancel a publication already accepted by the remote platform.

WP-Cron depends on uncached PHP requests. Cloudflare caching can make it late. For reliable scheduling ask your host to run `wp cron event run --due-now --path=/absolute/wordpress/root` once per minute as the site's Unix user, with an overlap-prevention lock. Use the actual WP-CLI binary/path. Set `DISABLE_WP_CRON` only after confirming that the system job works. If Action Scheduler is installed and initialized, queue ticks use it; recurring AI draft generation and retention still need WordPress cron/requests. No bundled Action Scheduler dependency is installed.

Europe/Berlin schedules follow wall-clock time. Nonexistent spring-forward and ambiguous fall-back times are rejected/skipped instead of silently guessing. Choose another time on those days.

Known transient failures retry at most five times with backoff, jitter and Retry-After. Account-lock contention defers work without spending those remote failure attempts. Token-refresh rate limits/transport errors do not revoke a valid saved connection; rejected/revoked grants still require reconnecting. Ambiguous publishing writes stop in Review. Inspect the remote account before reconciliation: attach a verified owned post ID, or explicitly confirm that nothing was published before retrying. Never blindly retry an uncertain write. A failed check of an already-known scheduled YouTube video can be retried as a visibility check, never as another upload. Remote scheduled YouTube content must be changed in the video manager or YouTube Studio, not by cancelling a local job. Uncertain comment replies require platform-side inspection; this release will not attach an unverified reply ID.

## Comments

Fetch comments from connected owned Page posts / authorized YouTube channels, generate a draft or edit it manually, then Approve & Reply. Context and language detection are best-effort; a comment list is not a webhook or guaranteed real-time inbox. Fetch replies when the initial API batch contains only part of the conversation. The plugin does not pretend it has read replies not fetched.

Daily reply limits and per-person cooldowns apply to human-approved replies too. Zero daily limit disables sending. Duplicate-reply proof is retained. AI confidence is advisory, not verified fact. No automatic replies or endless conversational loops run in this version.

## Security, privacy, backup and removal

Administrator capabilities are added at activation: `manage_shss_social` and `publish_shss_social`. Credential settings additionally require `manage_options`. Only grant social capabilities to trusted staff; reviewers can see stored social content and connected-account metadata.

Credentials and upload session URLs are encrypted with AES-256-GCM and storage-context binding. By default the key derives from WordPress auth salts. Changing those salts can make existing credentials unreadable. Before first connection you can set a strong random `SHSS_ENCRYPTION_KEY` in wp-config.php outside public access, and back it up separately. Do not change the key after connection without reconnecting or a deliberate key migration. Encryption at rest does not protect against a fully compromised WordPress runtime.

Stored data: social drafts, approval snapshots, remote account/post/video IDs, platform profile names/avatars, imported comments/context, hashed commenter identifiers, usage and redacted activity logs. Media is read from existing uploads; no source article, SEO setting, category or theme is changed. Authorized API requests send the selected content to Meta/Google/AI providers. Account avatars may load from platform CDNs in the admin browser. There is no plugin telemetry.

Retention setting bounds activity/usage cleanup and removes old replied-comment text in small batches; pending comment text and publication/idempotency proof remain until explicitly managed or full deletion. This is not a blanket promise to erase every row after the configured number of days. Limit access and include the integration in your site's privacy policy. Provider-side deletion/revocation is separate.

Settings export/import excludes encrypted credentials and live content. Import pauses processing, enables dry-run and disables live publishing and AI authorization. A complete backup needs plugin tables, WordPress data/media and encryption key/salts, not only settings JSON. Disable/deactivate before replacing the folder; use the full package rather than overlaying a partial upload.

Deactivation preserves data and removes scheduled hooks. Uninstall also preserves data by default. To deliberately delete this plugin's local tables/options/capabilities during WordPress uninstall, define `SHSS_DELETE_DATA_ON_UNINSTALL` as boolean `true` first. Back up before doing so; deletion cannot undo remote publications. Network-wide data deletion is not supported.

## Documentation and validation

- [Official API references](docs/API-REFERENCES.md)
- [Architecture, tests and limitations](docs/VALIDATION.md)

This package has been locally exercised with simulated remote responses. Real OAuth redirects, App Review, account permissions, actual media processing and live platform behavior must be verified on a staging installation with your authorized credentials before production use.
