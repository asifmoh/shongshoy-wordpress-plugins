# Historical Report: Shongshoy Polylang Core 3.8.7-shongshoy.15

For the current .16 update, see RELEASE-REPORT-16.md. The results below describe the previous release only.

Date: 2026-10-17. Baseline: the matching .14 source and released ZIP; not an upstream replacement or another plugin's branch.

## Review Findings and Corrections

1. The custom schema adapter cast `@type` directly to string. A JSON-LD list produced the exact Array to string conversion warning reported on .14 line 332. String/list/full-schema-IRI matching now leaves the original type value intact.
2. Structured `name`, `caption` and `description` values could also be cast or overwritten. Those values, contexts and JSON literals are preserved. Page titles only receive the existing site-name suffix correction; article-specific text remains intact.
3. Applying brand names to every Organization node could rename external publishers; simply enabling type-list matching could also rename mixed Person/Organization authors. Localization now requires own-site identification and excludes Person nodes. Own publisher-logo captions follow the active language without modifying image URLs or dimensions.
4. Missing/malformed Site Identity forms could reset or distort settings, and failed option writes still redirected to success. Malformed forms are rejected before writing, omitted/inactive languages and existing extra fields survive, and write failures return an error. Legitimate unchanged saves succeed. Explicit logo removal clears the retired header fallback instead of reviving it.
5. Array-valued translation content could reach PHP string functions and cause a TypeError. Invalid request/content shapes are rejected before draft insertion. Existing nonce, capability, lock, source-signature, Arabic and markup integrity checks remain enforced.
6. Malformed/missing source fingerprints and creation timestamps could emit warnings or claim an unverified source was unchanged. Invalid metadata is handled without casts; the editor shows an unverified-freshness warning when evidence is unavailable.

## Compatibility Boundaries

- Polylang base/API version remains 3.8.7; installed basename remains polylang/polylang.php.
- Runtime diff from .14 is limited to version metadata/constants, the Site Identity adapter and browser-translation request/freshness guards.
- All upstream src/vendor files, switcher, bridge, translation preferences, frontend/admin assets and uninstall guards remain unchanged.
- No new table, background job, external service, rewrite flush, automatic option migration, language reassignment or translation-group rewrite is added.
- Custom Header/background images remain separate from logos. Existing 320/280/240px defaults and saved dimensions remain unchanged.
- Virtual Library and UpdraftPlus were not edited. Hosting temporary-file errors and the Virtual Library cleanup hook remain separate tasks.

## Validation Performed

- Official WordPress 7.1.2, PHP 8.5.10, MariaDB 12.0.2/InnoDB and installed Chrome, in a disposable localhost environment. Public production access was read-only for checking a representative English schema; no production setting or content was changed.
- Installed .14, seeded Bengali/English/German languages, an inactive-language identity, separate logos, glossary, translated posts/pages/Knowledge Base articles and category terms. Replaced files with .15 in place. Six table hashes, owned options, permalinks and post/term translation groups remained identical across the upgrade.
- 33 standalone schema assertions and 20 settings-save assertions, with PHP warnings treated as failures.
- 35 real WordPress integration assertions: routing/group retention, update isolation, valid/invalid authenticated translation requests, invalid nonce/access, malformed input without draft creation, stale-source rejection, unchanged Arabic/HTML gates, correct linked draft creation, unchanged source body, verified/unknown freshness and actual schema hooks.
- Installed compatibility smoke checks passed for public pll_* APIs, Shongshoy modules, basename and update/purge guards.
- Existing package, logo/retina, switcher, translation settings and server-side integrity suites passed. JavaScript translation fixtures, including 49 client regressions, passed unchanged.
- Actual browser switching from Bengali to the matching English post, page and Knowledge Base article passed; an unpublished translation did not become a homepage fallback. Real schema output preserved type lists, article names, structured descriptions, author/external names and language-correct logo captions.
- Native Site Identity form save/reload and injected failed-write handling passed. Missing/malformed forms and invalid nonces were rejected; inactive-language settings survived a real save. Authenticated AJAX source access and malformed draft requests passed without stale locks.
- Desktop/tablet/mobile frontend and Site Identity views at 1440/768/390px passed viewport containment, expected 320/280/240px logo sizes and no browser page errors. Screenshots were inspected. Existing segmented/dropdown visual tests and preview/integrity browser tests also passed.
- Production PHP/JavaScript syntax, ZIP integrity, one-root layout, source equality and SHA-256 are checked before delivery. Tests, QA fixtures, local credentials, databases and screenshots are excluded from the installable package.

## Remaining Limits

- Production PHP 8.4, the complete Shongshoy theme/Knowledge Base/Rank Math/Polylang/cache stack and hosting behavior were not jointly exercised. Local runtime was PHP 8.5.10. The Rank Math hook used representative schema fixtures, not the entire live Rank Math runtime.
- Local reporting/remote requests were blocked. WordPress background update checks consequently logged expected network warnings; WP-CLI has unrelated PHP 8.5 vendor deprecations. No PHP warning/fatal from the updated Polylang code appeared in tested frontend/admin workflows.
- Translation-model output was mocked in browser preview tests. Real model availability/download, translation quality and large documents remain device/environment dependent. Manual editorial review is still required.
- Site schema ownership is intentionally conservative: custom organization types/identifiers that cannot be recognized are preserved rather than renamed. Custom domain mappings or another schema generator may require additional fixtures.
- Schema/name corrections affect fresh output, not previously cached HTML or already indexed Google labels. Existing arbitrary malformed database values are not globally rewritten by a migration.
- This is a targeted review of the custom adapters and regression workflows, not a claim of an exhaustive security audit of every upstream file or a guarantee against environment-specific failures.

Back up files/database and test staging before replacing the live plugin. Retain the polylang/ folder, do not uninstall first, clear cached HTML afterward, and check new log entries and representative translations.
