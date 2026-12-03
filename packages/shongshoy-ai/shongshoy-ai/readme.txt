=== Shongshoy AI ===
Contributors: shongshoy
Tags: ai, chatbot, wordpress, cloudflare, subscribers
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

AI chatbot with administrator-controlled role/user access, optional guest access, Cloudflare AI Search migration for public knowledge, temporary conversation continuity and diagnostics.

== Cloudflare migration in 1.0.0 ==
Existing sites retain legacy retrieval until an administrator completes Cloudflare Migration and activates the new mode. In the release package, DEPLOYMENT.md describes the private R2 bucket, AI Search, D1, Queues, required secrets and Wrangler configuration. Use the dashboard to compare Bengali and English retrieval, verify coverage, activate Cloudflare mode, and measure database allocation.

Cloudflare mode sends published articles in bounded Markdown documents to R2. WordPress still validates each source against current publication status and its lightweight sync manifest. The normal browser chat path uses an encrypted, origin-bound, single-use Worker ticket and a signed result. WordPress continues to enforce session access, quotas, source verification and consent. Responses are rendered after final validation. The event stream carries progress and the signed completed result. The explicit proxy option, one citation retry, or an administrator-selected fallback uses the compatibility path.

Clean Legacy Local Index removes rebuildable tables including shai_chunks and shai_terms only after active-mode verification and explicit backup confirmation. Feedback, settings, reviews and usage records are preserved. Keep the tested backup for rollback. Deleting the WordPress plugin now preserves local data by default.

== Legacy setup reference (0.6.3) ==
1. Back up the current plugin and database. Plugin 0.6.3 uses the existing 0.6.0 Chat Worker unchanged. If already running Worker 0.6.0, do not redeploy or change its variables. Test the plugin on staging before production.
2. Upload shongshoy-ai-0.6.3.zip and replace the old plugin without uninstalling it. Clear cached plugin assets if needed. There is no new migration from 0.6.2 and no need to rebuild the index. No model or credentials are changed.
3. Open WordPress Dashboard > Shongshoy AI. New runtime and staging tables are created additively. Existing index rows, credentials, appearance and language settings remain intact. No index rebuild is triggered by the upgrade.
4. Use Overview > Test AI Connection for an authorized, quota-counted inference test. Run Diagnostics checks connectivity and version separately without inference.
5. Review Access Control and Usage & Limits. Defaults allow Administrators and Subscribers; custom role/user choices take effect on every request.
6. Use Knowledgebase > Resume, Search & RAG > Search Test and Chat Interface for the existing index and appearance. An explicit REBUILD confirmation is required for a full rescan.
7. For older large streamed sources, use Index changed articles (or Reindex article for an affected ID). Only changed extraction fingerprints are replaced. Do not rebuild the entire index. Search & RAG > Article Section Audit shows every indexed heading path with paginated chunk counts.
8. Review Feedback Review, Verified Answers, Quality Analytics, AI Evaluation and Learning & Quality Settings. The new feedback table and private administrative post types are additive; the existing twelve index/runtime tables are retained.
9. Existing timeouts are preserved. If currently set to 20 seconds, Overview > Use 30-second timeout explicitly raises the saved inference limit. Worker/request budgets and independent hosting timeouts still apply. This may reduce early timeouts but cannot guarantee model availability or valid citations.
10. AI Model & Prompts offers seven curated text models, three answer styles and dated rate estimates. Existing model selection is preserved. GPT-6.1 Sol and GPT-5.6 Luna require the AI_GATEWAY_ID Worker variable and AI Gateway Unified Billing credits or a default stored OpenAI key, plus the paid-access switch. Workers Paid alone does not include GPT usage. GPT reasoning (Low/Medium/High) and its total output-token budget are separate from native model sampling controls. DeepSeek V4.1 Flash also requires paid access. There is no automatic paid fallback; other Gateway catalogue models are not automatically supported.
11. Review-text storage requires a separate optional permission plus the checkbox on the individual submission. The separate permission dialog works independently of the cookie plugin version. The optional Pressidium 1.9.2 preferences-panel link is only an enhancement; no fifth cookie category is fabricated. Analytics consent or Accept All never grants review consent. Withdrawal and storage use the same account lock, and in-flight requests cannot record under a later re-grant.
12. Prepared Replies provides editable Bengali/English answers for exact normalized question variants, without inference or article citations. Review Records separately captures opted-in turns only when both review permission and the unchecked per-turn checkbox are granted. Download or delete a fixed three-day UTC batch with administrator authorization. Export never deletes records automatically; retention still follows Privacy & Retention, not a three-day expiration. Keep downloaded copies private and manage them separately.
13. Prepared Replies supports opt-in word-order/polite-wrapper matching and limited HTML, with a saved-reply matching tester. Existing replies stay exact. Flexible matching is lexical, not arbitrary paraphrase understanding. Guest Mode is off by default; Access Control can enable it with per-network daily/rate limits and a separate site-wide guest inference pool. All inference counts toward the global limit. Guest sessions use a signed HttpOnly SameSite cookie and session-bound CSRF tokens. Guest review-text recording and feedback are disabled. Rate keys use a daily keyed hash of the server address, or a client header only when the immediate peer matches bundled official Cloudflare proxy CIDRs. Other proxies need server-side trusted IP restoration. Shared networks may still share quotas. No raw IP is exposed in diagnostics. This is not a complete bot-protection service.
14. Article Suggestions includes the supplied public Shongshoy keyword-to-article map. Matching rules only seed a bounded retrieval lane and a separately labelled suggestion list. Article status, password, permitted type, index freshness, canonical permalink and existing language relationships are checked locally. Keywords, JSON labels and curated links never count as evidence or fabricate citations. No full index rebuild, remote crawling or AI inference is needed to test suggestions. Rules with unavailable, stale or unpublished targets do not appear.
15. The total guest and global daily request ceilings can be set up to 1,000,000. Existing saved quotas and per-network/user limits remain unchanged. These are request ceilings, not Neuron or monetary budgets; actual provider usage may incur charges.

== Legacy indexing reference ==
Published, public, non-password-protected posts and public custom post types are indexed locally. The shai_index_post_types filter can narrow coverage; exclude types restricted by third-party membership rules. Saved article HTML is read without executing shortcodes or dynamic blocks. The index does not change articles or translation mappings.

Optional WP-CLI commands:

wp shongshoy-ai index start --changed
wp shongshoy-ai index run --batches=30
wp shongshoy-ai index status

Large sources use a streamed, resumable staging extractor. Live article chunks are replaced only after a successful complete build. Heading, body and Unicode text are preserved; nested markup and footnote-target expansion may differ from the small-article DOM extractor, while the footnote body text is retained.

The language of the question is detected independently of the interface language. Relevant same-language sources are preferred; other languages remain available. Verse references are normalized against local metadata for all 114 Quran chapters. Local synonym groups improve spelling and script variants without a paid vector database. This remains lexical retrieval, not a general translation or semantic-search system.

Intent-aware ranking favors relevant evidence-bearing passages for count, list, date, reason, comparison and quotation questions. For count questions without a local numerical/list cue in the actual budgeted excerpts, the service returns a short retrieval-limitation message without an AI call or inference reservation. Genuine topic matches may still appear as Related Articles. This is conservative lexical abstention, not proof that an answer does not exist. Unrecognized wording, pronouns, cross-script names or different units can cause false negatives; Search Test and the section audit remain available for inspection. A detected count cue does not verify truth, a complete total, entity identity or scope. Current-question intent is kept separate from historical retrieval context.

Stale indexed content can be included in the administrator search test when configured, but never promoted to current AI evidence. Membership-restricted content implemented by third-party plugins must be excluded using post-type controls or the shai_index_post_allowed filter.

== Security ==
- The browser first uses same-origin WordPress AJAX. Cloudflare mode can dispatch generation from the browser using a short-lived ticket; WordPress validates the signed result.
- The server checks the WordPress session, configured role/user access rules and a WordPress nonce retrieved over an uncached AJAX call.
- The WordPress server forwards the question and bounded public excerpts to Cloudflare with API_SECRET in an Authorization header. The secret is not exposed in public JS or HTML.
- Assistant Markdown is parsed by bundled Marked (18.2.0, MIT) and sanitized by bundled DOMPurify (3.4.17, Apache-2.0 or MPL-2.0). Raw HTML and images are not rendered. User messages are always literal text.
- Unsafe links are stripped. External links open with noopener and noreferrer. Citation links are generated by WordPress from the matched articles, not supplied by the model.
- A bounded recent transcript is temporarily stored server-side in expiring WordPress transients bound to the login session and chat tab. sessionStorage holds only an opaque conversation ID and expiry/identity metadata. Default inactivity expiration is 30 minutes; New Chat clears the current record.
- Relevant previous turns are sent to Cloudflare only as untrusted context, never as independent evidence. Source links are rechecked against current public articles. Related-article follow-ups need no inference.
- Quotas use InnoDB transactions and a short MySQL/MariaDB advisory lock. Daily counts, per-user counts, minute limits and simultaneous-request leases are checked atomically. Existing transient counters are imported conservatively, and a transient mirror supports rollback.
- An optional single retry is disabled by default. Each retry reserves another quota unit; only missing citations or incomplete output are eligible, and a 40-second total request budget limits attempts. Capacity/auth/configuration errors are not blindly retried.
- If Workers AI is on a paid plan, configure cost controls at Cloudflare too. A WordPress request count limit is not a guaranteed spending cap.
- Questions and selected public excerpts are transmitted to Cloudflare for inference. Update the website privacy policy accordingly.

== Quality Improvement ==
Feedback is authenticated and rate-limited. Each answer has a signed, expiring permission bound to the login session. One retained vote per user/answer prevents duplicate counts. Without explicit review consent, only a pseudonymous account identifier, vote, category and source IDs are retained. With consent, the selected question, answer, source excerpts and optional note can be retained for the displayed bounded period, not the full conversation. GDPR export/erase hooks and account-deletion cleanup are included. Cleanup uses hourly WordPress Cron in bounded batches, so configure a reliable system cron if traffic is low. This is not anonymous data or an automatic compliance certification.

The separate review permission is account/session-bound and lasts at most 24 hours; changed retention policy requires a fresh grant. It does not grant consent to AI inference itself. Withdrawal blocks new review writes and scrubs that account's review payloads and notes, including tracked pending contexts; legacy cleanup is bounded and may finish via Cron. Generic votes remain. Separately curated Verified Answers, revisions and administrator datasets are not automatically erased by this withdrawal. Ordinary temporary chat continuity follows its own New Chat/expiry controls. Review receipts are browser assertions, not proof of a human's legal consent. Cross-tab notifications contain no question/answer text.

Feedback never trains the model or approves a correction. Administrators can create private correction drafts, inspect original indexed passages, add equivalent questions and reference notes, and approve current public evidence. Approval, source freshness and the reviewed correction hash are checked before use. Imported knowledge remains draft and requires local evidence rebinding and explicit approval. Native WordPress revisions and a bounded approval audit are retained. Administrator-authored knowledge and evaluation datasets are curated records, not subject to automatic feedback expiry; remove them explicitly when no longer needed.

Approved entries provide bounded retrieval hints to their original public evidence. A small relevance bonus applies only when that evidence independently matches the question. The corrected prose is NOT sent as fabricated original evidence or blindly substituted for a generated answer. Matching remains lexical with aliases, not general semantic equivalence or model fine-tuning. The lookup is capped at 500 approved entries, three matching entries and eight evidence chunks per entry.

Evaluation defaults to retrieval only, without inference. Administrators can explicitly request a quota-counted AI test. Expected article coverage, source IDs and scores are recorded; factual accuracy, completeness and follow-up accuracy require a human review and remain unreviewed by default. At most twenty recent evaluation runs are retained for thirty days. Exports include administrator-authored test questions, public source excerpts and generated test answers, but not credentials or visitor feedback. Review before sharing.

Byte limits and recent-turn limits both apply to temporary conversation history. Only complete turns are restored; older turns are dropped when the byte budget is exhausted. Distinct sections from one article keep separate citations. The daily quota is a count of inference reservations, including failed attempts and controlled retries, not successful answers alone. Diagnostics show the pre-upgrade reservation/log gap separately without retroactively changing quota counts.

== Troubleshooting ==
- Chat says AI not configured: save the same API_SECRET as the Worker in Settings > Shongshoy AI.
- Logged-in users blocked: review Access Control, individual overrides/expiry and Usage & Limits. Role defaults permit Administrators and Subscribers.
- If answer generation fails, Related Articles lists public search matches, not verified evidence for an AI answer. If there were no matches, no links are invented.
- Check Shongshoy AI > Diagnostics & Health for safe error codes, duration, termination reason and token usage when the provider reports them. Request/excerpt/response text and credentials are excluded.
- In Cloudflare, exclude /wp-admin/admin-ajax.php from any custom Cache Everything rules. Do not cache authenticated AJAX responses.
- If the theme lacks wp_footer(), the chat widget cannot render.
- Cloudflare Worker route must be /chat; root path returns 404 intentionally.

== Changelog ==
= 1.0.0 =
* Added private R2 export, asynchronous Queue ingestion, a D1 synchronization manifest and managed hybrid Cloudflare AI Search.
* Added resumable migration, bilingual comparison, coverage verification, Cloudflare cutover, emergency controls, rollback and explicitly authorized legacy-index cleanup.
* Added browser-to-Worker generation with encrypted single-use dispatch, signed-result verification by the WordPress session, monthly inference controls and lazy runtime asset loading.
* Continued support for the existing Worker in legacy mode. Source-aware output, existing saved model settings and editorial workflows remain available.
* Added table allocation and Cloudflare status reports. The local cleanup keeps editorial and usage records.

= 0.6.3 =
* Added per-question One sentence, Short and Research modes in the chat composer. Research uses the configured reasoning and output budget; shorter modes use smaller token ceilings. The existing 0.6.0 Worker and its settings are unchanged.
* Added an editable bilingual site profile in Prepared Replies. Site identity questions use the local reply, without article search or AI inference.
* Explicit requests to answer the previous question again reuse the same chat's active topic, without treating the complaint itself as a search or feeding the previous answer back to the model.
* Related articles on failed answers now require a close passage match. Existing approved evidence, topic suggestions, and valid citations remain separate.
* No database migration or index rebuild. Saved credentials, quotas, manual replies and prompts are preserved.

= 0.6.2 =
* Added 689 bundled public keyword/article rules (5,130 normalized entries), current-public-article validation, bilingual translation preference, a separately labelled deduplicated suggestion list and an administrator-only no-inference question tester.
* Added bounded candidate retrieval hints without overriding passage relevance, citation IDs or existing index data. Suggestions are not sent as unverified source evidence.
* Serialized review-record consent rechecks and inserts with withdrawal; request-start receipt tickets reject late writes after revocation, erasure or re-grant. Lock failure skips recording without breaking chat.
* Verified column types, nullability, ordered indexes, uniqueness, auto-increment and required InnoDB engines before recording successful schema migrations. Old article/chunk/term rows and indexing progress remain intact; failed migration can be retried.
* Decoupled the explicit review-purpose dialog from Pressidium version detection. Optional 1.9.2 cookie-panel link remains gated; accepting cookies never grants review permission.
* Added verified-Cloudflare-peer client IP handling, IPv4/IPv6 normalization, untrusted-header rejection and IP-free proxy diagnostics.
* Raised configurable total guest/global request ceilings to 1,000,000 without raising existing settings automatically. Chat Worker 0.6.0 remains unchanged.

= 0.6.1 =
* Added per-entry opt-in word-order and polite-wrapper matching after global exact matching. Legacy entries stay exact; ambiguous or unmatched questions continue to normal AI routing. This is bounded lexical matching, not general semantic intent detection.
* Added an administrator-only saved-reply matching tester, without inference, permanent test questions or API quota use.
* Added limited HTML prepared replies with server KSES filtering and client DOMPurify filtering. Safe HTTP(S), root-relative and fragment links are supported. User messages stay literal; generated AI HTML remains disabled.
* Preserved manual answers and editorial prompts. Fixed silent byte truncation of saved Bengali replies, stale-tab overwrites and incomplete-form data loss; expanded capacity to 100 total entries without losing legacy custom rows.
* Marked review JSON exports incomplete if corrupt records are skipped. No consent, indexing, account access, model or retention policy change. Existing Chat Worker 0.6.0 is unchanged.
* Added opt-in anonymous guest chat, signed cookie/session isolation, guest-bound CSRF checks, per-network request and daily inference limits and a separate total guest inference cap. No anonymous review archive or feedback tokens; existing signed-in role/deny rules remain enforced.

= 0.6.0 =
* Added opt-in GPT-6.1 Sol and GPT-5.6 Luna through Cloudflare AI Gateway Responses, with paid permission, reasoning selection and bounded total-token budgets. No model default or credentials reset.
* Added editable bilingual prepared replies for common questions, without irrelevant article citations or paid inference.
* Added same-site URL-scoped article review, bounded short-link resolution, explicit inability/size limits and Bengali language handling independent of URLs.
* Added viewport fullscreen with Escape/restore, keyboard focus containment and unchanged conversation/input.
* Added separately consented question/answer records, private streaming JSON export and explicit deletion in three-day UTC batches; consent withdrawal and WordPress privacy tools erase records.
* Kept index schema, content, indexing progress, access restrictions, grouped citations and Markdown sanitization. R2 is not used. Requires matching Worker 0.6.0.

= 0.5.1 =
* Route directly addressed timeout questions and wrong-answer complaints separately from article retrieval, without AI inference or inference quota. Report only this session's recorded failure details, never another account's global diagnostics.
* Resolve explicit Bengali/English topic corrections into a positive query; retain a bounded subject, remove rejected scope, and require the clarified subject in evidence excerpts. Ask for the intended scope of an ambiguous child-abuse question rather than assuming sexual abuse.
* Add query/scoring-only Bengali inflection compatibility and physical-punishment aliases. Keep legacy index tokens, schema, chunk IDs, content and indexing progress unchanged; no reindex or migration is initiated.
* Reject weak multi-concept passage matches and retain a bounded original-term candidate lane alongside heading ranking.
* Separate topic/correction context epochs, preserve successful same-topic turns across an inference failure, and stop forwarding pre-patch assistant framing while keeping old transcripts visible.
* Strengthen Worker claim/source and correction instructions. Citation membership still does not prove factual entailment; there is no automatic semantic truth guarantee.
* Test the supplied five-question conversation in success and injected-timeout branches, plus English counterparts and negative routing examples. Preserve existing model choices, credentials, role restrictions, consent, Markdown and grouped sources. Requires Worker 0.5.1.

= 0.5.0 =
* Add curated Gemma 4, GLM-4.7 Flash, DeepSeek V4.1 Flash, Llama 3.3 and Qwen 3.8 selection with explicit paid permission, dated rate estimates, actual-model diagnostics and no automatic paid fallback. Requires Worker 0.5.0.
* Add concise/balanced/detailed answer styles and direct, evidence-led instructions without mandatory moral commentary, blanket source hedging or unrelated expansions. Preserve intellectual criticism and security safeguards.
* Add intent-aware evidence ranking/excerpts and conservative count-question abstention without inference when the retrieved text lacks the requested cue. Keep current-question intent independent of previous questions.
* Add a separately authorized review purpose linked from tested Pressidium 1.9.2 preferences, individual-report opt-in, session-bound receipts, cross-tab withdrawal and account-specific payload cleanup. Never infer review consent from analytics acceptance.
* Remove duplicate review-text copies from server-side answer tokens and restore signed report context safely after reopening a conversation. Increase the bilingual system-prompt budget reserve.
* Preserve existing credentials, index tables/progress, access rules, Polylang routing, sanitized Markdown, grouped article sources and bounded full-answer restoration. No full reindex is triggered.

= 0.4.1 =
* Group source display by post identity or normalized permalink, preserving all citation IDs, unique section headings and individual retrieved passages. Apply the same grouping to Related Articles without changing retrieval.
* Separate bounded complete transcript restoration (96,000 serialized UTF-8 bytes) from model context. Forward only complete question/answer pairs within the configured context and Worker limits; never silently clip qualifications or leave orphan messages.
* Reconcile restored history and source freshness on reopen; use server-authoritative expiry, including open tabs and back/forward navigation. Keep long displayed answers intact and explain any model-context omission.
* Update Bengali default subtitle, welcome and processing/review notice. Keep custom branding and separate review consent; migrate only exact old defaults.
* Add an administrator-only evidence picker with section previews and snapshot-bound selection. Stale choices remain visible and cannot be approved silently.
* Hide the redundant Settings submenu while retaining its legacy redirect. Remove entity-only follow-up triggers that could inherit an unrelated old topic.
* Preserve settings, credentials, index data, schema and the unchanged 0.4.0 Worker protocol.

= 0.4.0 =
* Add bilingual answer feedback, explicit review consent, administrator moderation, retention and privacy export/erasure.
* Add private Verified Answers and Evaluation Dataset editors, evidence freshness checks, approval audit, draft-only knowledge import/export and conservative approved-evidence retrieval hints.
* Add quality analytics and retrieval-only or explicitly quota-counted AI evaluation with separate human factual review.
* Reject mixed valid/invalid citations and over-byte-limit output instead of displaying a silently truncated or partly unsupported answer. Require the matching 0.4.0 Worker.
* Preserve section-level citations and complete recent turns across refresh; keep genuine related matches when quota or answer generation fails.
* Apply rate/conversation guards before retrieval, expose reservation accounting and make response finalization idempotent.
* Repair large-article metadata freshness and exclusion cleanup; add article-balanced candidate seeds and preserve deeply nested leaf headings.
* Correct admin search closure scope, connection-specific health, queue progress/fairness, empty correction editor and access-filter handling.
* Retain existing settings, credentials, roles, index schema and index progress. No automatic full rebuild or production deployment.

= 0.3.1 =
* Match complete synonym concepts against the original question; prevent partial-token and cascading expansion.
* Rank section headings and passage content; remove source-diversity overrides and the ten-chunk article shortlist.
* Preserve incomplete UTF-8 bytes in large-source checkpoints. Changed-article indexing incrementally repairs old streamed articles without a full rebuild.
* Add paginated article section audits and exact indexed-chunk details to Search Test.

= 0.3.0 =
* Added a dedicated nine-section admin dashboard, real operational metrics, connectivity and quota-counted model testing.
* Added role and individual access rules, expiry, suspension, per-role/user quotas, atomic daily/rate/concurrency enforcement and sanitized diagnostic exports.
* Classified incomplete outputs separately from upstream HTTP 502, added safe Worker logging and one optional quota-counted retry.
* Added exact-source linked citations, honest related-search fallback, general verse normalization and maintainable synonym expansion.
* Added resumable large-article staging, pause/resume, article reindexing, retries, batch history and faster bounded scans.
* Added bounded multi-turn context, same-tab refresh, tab/account isolation, New Chat, dark/light presentation and additional appearance/privacy settings.
* Preserved existing settings, language routing, article indexes, authentication secrets and locally bundled sanitized Markdown rendering.

= 0.2.1 =
* Added bilingual chat names, subtitles and welcome messages, Media Library logos and configurable header and accent colors.
* Normalizes citation markers and validates them against retrieved articles. Preserves search matches in a separate Related Articles section if a cited answer is unavailable.
* Added bilingual handling of malformed JSON, HTML error pages, gateway failures and timeouts, and safe admin diagnostics.
* Added private, temporary related-article follow-ups with no additional inference.
* Updated Worker instructions for rigorous criticism of religion and all worldviews while preserving safeguards and evidence requirements.
* Kept existing connection settings, roles, limits, index progress and database schema.

= 0.2.0 =
* Added safe Markdown rendering for assistant replies, including tables, quotations and code. Both libraries are served locally.
* Added incremental public knowledgebase indexing, index testing, and article citations for RAG answers.
* Detects Bengali or English questions independently of Polylang routing. Prioritizes relevant same-language articles and can cite cross-language sources at their own URLs.
* Added a left/right launcher setting. Existing connection settings, login rules and limits are retained. Insights integration is deferred.

= 0.1.1 =
Refreshed the public chat and admin settings interface. Added responsive sizing, visible keyboard focus, and clearer sign-in, loading, and error states. Access rules, limits, settings, and Cloudflare request handling are unchanged. If an older appearance persists after updating, clear the cached page and asset copies.
