# Arabic and German knowledge bases

2 January 2027 · www.shongshoy.com

These packages contain plugin code and the translated topic catalog. They do not include the WordPress database, uploads, credentials or article content. No theme changes are required.

## Restore

1. Verify the two packages with `shasum -a 256 -c SHA256SUMS`. Back up the current WordPress database before changing it.
2. Install or replace Shongshoy Knowledge Base with 2.0.9 and then Shongshoy Language Core (Site Edition) with 4.2.4. Keep both active.
3. On the existing site, the language links and enabled editions persist in the database. If restoring a database from before the rollout, first check that Bengali is the main language, Arabic and German are configured, and the original 41 Bengali knowledge base categories exist. The catalog matches originals by slug.
4. In Languages → Edition subjects, review **Knowledge Base categories** for each edition. Resolve any conflicts before selecting **Enable Knowledge Base · AR** and **Enable Knowledge Base · DE**. Each edition should show 41 of 41 linked. The separate article categories and tags section is unrelated.
5. Check the home links, `/ar/kb/` and `/de/kb/`, topic links, language switcher and search. Refresh any affected page caches after a restore.

The indexes are virtual. They use the existing knowledgebase_cat taxonomy and language groups. The enabled state lives in the slc_kb_editions option. Empty Arabic and German topics show links to available editions and stay noindex until they contain articles. No placeholder posts or pages are needed.
