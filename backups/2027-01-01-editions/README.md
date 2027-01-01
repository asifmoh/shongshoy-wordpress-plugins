# Shongshoy Language Core 4.2.1 · 1 January 2027

[Installable plugin](shongshoy-language-core-4.2.1.zip) · [SHA-256](SHA256SUMS) · [Source](../../current/plugins/shongshoy-language-core/)

The [Arabic](https://www.shongshoy.com/ar/) and [German](https://www.shongshoy.com/de/) editions use virtual homepages. Each edition has 11 categories and 21 tags linked to the Bengali originals. No page or post is required. The homepages show category descriptions inline and leave empty archives out of the navigation.

## Restore on the existing site

Verify the ZIP against SHA256SUMS. Replace the Language Core plugin and retain the existing WordPress database. This package contains code and a curated translation catalogue. The live settings, term IDs, relationships and other database records are stored in WordPress.

When restoring a backup from before launch, open Languages and set each edition to Preparing with **Introductory homepage only** selected. Retain the native language names and use these settings.

| Setting | Arabic | German |
| --- | --- | --- |
| Code | ar | de |
| Locale | ar | de_DE |
| Direction | Right to left | Left to right |
| Site name | شونشوي | Shongshoy |
| Tagline | حركة من أجل حرية الفكر | Eine Bewegung für freies Denken |
| Homepage description | النسخة العربية من شونشوي، حركة من أجل حرية الفكر. نطرح أسئلة عن العلم والدين والمجتمع ونفحص المعتقدات في ضوء المنطق والأدلة. | Shongshoy auf Deutsch. Wir hinterfragen religiöse und gesellschaftliche Überzeugungen mit den Mitteln der Wissenschaft, der Philosophie und der Logik. |

In Languages → Edition subjects, review each source match and create missing translations. The importer skips existing links and stops on conflicting slugs. Verify 32 of 32 for each edition before setting availability to Live. Check both public URLs and the language selector.

## Publishing and rollback

Clear **Introductory homepage only** for an edition when its regular theme homepage and content are ready. To withdraw an empty edition, set availability to Off. Its terms and relationships are retained. For a full code rollback, first turn both editions off and then restore Language Core 4.1.0 from the [previous full backup](../2027-01-01-policy/).
