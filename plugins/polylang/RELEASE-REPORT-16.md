# Shongshoy Polylang Core 3.8.7-shongshoy.16

2026-11-12. Incremental update from the released .15 package. Translation Worker: 1.0.0.

## Changes

- Added optional Cloudflare M2M100 translation next to the existing on-device Browser Translator. Browser remains the default; the former implementation was not the Google Translate web API.
- Added server-side encrypted credentials, optional wp-config secret, authenticated WordPress relay, exact Worker protocol checks, fixed model, 300-character request ceiling, configurable smaller parts and local UTC daily attempt budget. Failed attempts count. A per-account concurrency lock and 120-requests/minute limit bound ordinary editor requests.
- Added connection-only and Bengali-to-English sample tests, provider selection in settings and editor, and same-tab completed-part checkpoints. Source, profile, provider, scope and connection changes invalidate stale checkpoints. No automatic paid retries or fallback provider.
- Kept preview-first, mandatory protected-syntax checks and explicit linked draft creation. No automatic publication, source overwrite or replacement of an existing translation.
- Fixed chunk-boundary overshoot, failed-retranslation preview metadata, narrow settings overflow, WordPress button styles overriding hidden controls, and false save/connection success. Malformed settings cannot reset preferences.

## Preservation

- Installed basename: polylang/polylang.php. Upstream data-model/API version: 3.8.7.
- No table/schema migration, index rebuild, rewrite flush, automatic provider switch, language reassignment or translation-group rewrite on upgrade.
- Upstream src/vendor, language switcher, bridge, site identity/schema and uninstall protections are unchanged from .15. Runtime changes are restricted to the translation assistant, its settings/assets and loader metadata.
- Cloudflare never receives the Worker secret in browser configuration. It receives the selected translatable text server-to-server. Protected Arabic, HTML/Gutenberg syntax, code and URLs remain outside the ordinary client translation payload.
- The companion Worker is separate from Shongshoy AI chat. No production deployment was performed.

## Verification

- Standalone PHP/JavaScript suites cover legacy schema, media, settings, language switcher and translation integrity as well as new credentials, URL validation, accounting, malformed input/output, health protocol, resume/cancellation, Unicode and unsafe HTML handling.
- The actual Worker module runs against a controlled local AI binding in tests. Fixed model, bn/en direction, authentication, bounded payloads, 429 classification, no automatic retry and a real 20-second hanging-inference timeout are tested. These are not live Workers AI translation-quality tests.
- Actual local WordPress editor: saved-provider selection, blank secret preservation, health without inference, sample translation, HTML 502 failure, completed-part resume, cancellation, changed-source invalidation, browser provider fallback by explicit selection, integrity mutation block, authenticated nonce/freshness/missing-text guards, explicit English draft and second-creation rejection passed. Browser errors: zero. Settings and editor fit 1440, 390 and 320px views.
- Bengali/English post, page and Knowledge Base URLs retained their reciprocal alternate links, language attributes, owned site names and unchanged author/external schema in real browser requests.
- The released .15 ZIP was installed through WordPress's actual overwrite-package installer before testing the .16 installable ZIP. Upgrade verification compares six content-table hashes, existing options, URLs and translation groups separately from the write-producing editor fixtures.
- Full PHP syntax, ZIP integrity, single-root layout and package/source equality are checked before delivery. Tests, fixtures, local database, credentials, screenshots and Worker source are excluded from the installable WordPress ZIP.

## Limits and Follow-up

- Local runtime: WordPress 7.1.2, PHP 8.5.10, MariaDB 12.0.2 and Chrome. Production PHP 8.4.27 / WordPress 7.1.4, hosting timeouts and the complete live plugin/cache stack were not jointly tested. A staging backup and smoke test remain necessary.
- No live M2M100 inference was run. Availability, actual language-pair quality, model output limits and Cloudflare billing require verification in your account. Health confirms the Worker protocol, not inference quality; run the sample button after deployment.
- M2M100 is a translation model, not a research/citation verifier. Small parts may reduce context. The upstream model has bounded context and Cloudflare does not expose a reliable finish reason here; silent semantic omission cannot be universally detected. Review long passages, names, negations, quotations and citations before publication.
- Resume is in the current tab's memory only. Reloading or closing it loses the checkpoint. Completed whole parts are retained; an interrupted part with multiple protected fragments may resend its already-translated fragments. Cancellation/timeout does not guarantee cancellation of an already accepted provider inference or its charge.
- The local character budget is not a Cloudflare account billing cap. Direct calls made outside WordPress with a leaked secret bypass that accounting; keep it private and use Cloudflare account-level controls. No background queue, persistent translation memory or automatic retranslation of existing articles was added.
- Existing browser translations still depend on browser API/language support. No unofficial Google Translate API was introduced.

Official model and API: https://developers.cloudflare.com/workers-ai/models/m2m100-1.2b/
Official translated_text example: https://developers.cloudflare.com/workers-ai/guides/tutorials/explore-workers-ai-models-using-a-jupyter-notebook/
Upstream model: https://huggingface.co/facebook/m2m100_1.2B
