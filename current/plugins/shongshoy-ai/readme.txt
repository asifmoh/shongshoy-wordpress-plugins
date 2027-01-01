=== Shongshoy AI ===
Contributors: shongshoy
Tags: ai, chatbot, wordpress, cloudflare, subscribers
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later

AI chatbot with administrator-controlled role/user access, optional guest access, Cloudflare AI Search migration for public knowledge, temporary conversation continuity and diagnostics.

== Upgrade from 1.1.3 ==
Back up the active plugin, site database and Worker settings. Upgrade the existing chat and search Worker deployments with the matching 2.0.0 distribution. A combined deployment needs only the cloud bundle. Preserve bindings, routes, resource identities, origin restrictions and secrets. Replace this plugin in place. No rebuild, cutover, D1 migration or local table deletion is part of this update.

Open Shongshoy AI > AI Model & Connection, choose Auto, save, run Check Worker connectivity and reload. The chat protocol remains 0.6.0. Older Workers retain basic modes until the capability check succeeds. Use AI Evaluation for local conversation tests. Read the Bengali setup guide packaged with the Worker for full instructions, limits and rollback.

== External services and privacy ==
Cloudflare is the default inference service. The search Worker can use its existing D1 manifest and public article fragments in R2 when indexed results are unavailable. Optional brief caching of public search results is off by default. Published sources are rechecked before display. Indexing and usage quotas still apply.

Optional OpenRouter and Groq adapters are disabled by default. Enable them only on the chat Worker and in administrator settings. Only allowlisted models are supported. Each question needs separate user permission. External inference receives the current question and selected public passages. No previous chat messages, private administrator prompts or user identifiers are supplied as metadata. Filtering may miss identifying text. Do not send sensitive information. Review the external providers' policies and your own privacy notice before offering this feature. Groq operators must verify their own free plan. Free endpoint availability and capacity may change. Site limits do not guarantee a spending cap.

The web chat keeps a bounded session-bound conversation in the current page. Closing and reopening the panel can resume the conversation. A reload or New Chat clears page memory. Legacy clients may use expiring WordPress transients. Pending signed dispatches, aggregate usage and optional review data have separate lifetimes. Feedback and review permissions are independent of permission for external inference.

Bundled Marked and DOMPurify render and sanitize Markdown. See assets/vendor and assets/LICENSE-ICONS.txt for the bundled licenses. The plugin and Worker code are distributed under GPLv2 or later.

== Changelog ==
= 2.0.0 =
* Added context-sensitive Bengali and English dialogue, corrections, bounded history, adaptive answers and targeted clarification.
* Added explicit per-question external model selection, connectivity detection and opt-in access for eligible members.
* Fixed unsupported claims failing during event finalization. Added narrow checks for quantities, reversed positions and near-identical negated statements. These checks cannot establish general factual accuracy.
* Added local conversation diagnostics, style and context feedback, and Worker v2 retrieval support.

= 1.1.3 =
* Optional separate chat Worker for sites with independent retrieval and generation credentials. Select the existing chat Worker in Cloudflare Migration before activation. WordPress checks its health and proxies generation there. Search and article retrieval remain on the configured index Worker.

= 1.1.2 =
* Reuse an existing Worker 1.1.1 deployment and continue interrupted reconciliation without replaying unchanged articles.
* Add resumable automated migration, Bengali progress reporting, ingestion-quota diagnostics and opt-in audited cleanup.
* Show Cloudflare document counts and support partial direct-link R2 evidence after a scoped article search miss.

= 1.1.1 =
* Sends large public articles to Cloudflare in resumable parts and verifies them before updating the active revision.
* Retries only completed-attempt legacy export failures on the first enabled sync tick. Ordinary article fingerprints and existing sync progress are retained.
* Reports public content with no indexable text separately and supports bounded anonymous REST recovery for supported dynamic sources.

= 1.1.0 =
* Adds optional Worker-side retrieval and generation, with signed live WordPress source authorization and encrypted browser receipts.
* Prioritizes checked editorial evidence in Cloudflare search. Serves exact approved answers without a model call and checks that digits and direct quotations occur in the cited passages.
* Keeps new browser conversation context in the open tab and removes duplicate quota-transient writes while retaining current-day counters across the upgrade.
* Handles longer articles with targeted sections or a bounded overview labelled partial.
* Supports single-verse Quran and Bengali Ibn Kathir excerpts from an optional existing Reference Library R2 binding.
* Cleans up expired AI database transients in batches, including when a persistent object cache is active.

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
