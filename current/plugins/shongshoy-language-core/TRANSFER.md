# Translation transfer, version 1

Use **Languages → Import / Export**. The exporter reads published, password-free Bengali posts with no English link. Choose one supported type at a time. Tick individual rows, choose the newest matches or select all filtered rows. You receive a UTF-8 JSON object containing one or more posts.

## One file, many translations

The envelope below illustrates a completed record. The example fingerprint is a placeholder. Retain the real one from the export. Repeat the object inside posts once per article.

```json
{
  "format": "shongshoy.translation",
  "version": 1,
  "source_language": "bn",
  "target_language": "en",
  "posts": [
    {
      "source_id": "58609",
      "source_slug": "original-source-slug",
      "source_sha256": "0000000000000000000000000000000000000000000000000000000000000000",
      "post_type": "knowledgebase",
      "translation": {
        "post_title": "An English title",
        "post_content": "<!-- wp:paragraph -->\n<p>Example.</p>\n<!-- /wp:paragraph -->",
        "post_excerpt": "",
        "post_slug": ""
      }
    }
  ]
}
```

- The export also contains a source object with post_title, post_content and post_excerpt, plus optional provenance fields. Only translate into the translation object. The source object may be omitted on return. Do not copy the translation object into source. Blank templates cannot create drafts.
- The SHA-256 input is the UTF-8 sequence of decimal ID, post type, source slug, title, raw post content and excerpt, joined by single NUL bytes with line endings normalised to LF. This detects drift. It does not authenticate a file. Import only trusted files.
- Supply a plain English title, raw Gutenberg body, and an English excerpt if and only if the original has one. Preserve block delimiters and attributes, HTML, URLs, media, scripts, styles, shortcodes and reference boundaries. Reader-facing alt, title and aria-label attributes may be translated. A blank post_slug generates a Latin slug from the title. Conflicts can change the suffix during import.
- The schema in translation.schema.json describes both the empty template and the completed file. The server applies additional source, permissions, markup and duplicate checks per record. Conflicting IDs in a file selection are excluded in the browser. The server rechecks the live translation group on every write.
- Legacy single records and arrays with source_id, source_slug, target_language, post_title, post_content and post_excerpt are accepted. With no source hash the preview warns you to verify the match. Do not upload a raw WordPress database dump.
- The browser reads selected files locally and submits small batches to the site's authenticated WordPress AJAX handler. ZIP support uses the browser's native DecompressionStream with raw DEFLATE, or stored entries. Use extracted files in older browsers. Nested ZIPs, encrypted archives and ZIP64 are unsupported. For the older code archive use the EN directory and its Titles-and-excerpts.tsv. One TXT file is one post.

## Optional UTF-8 TXT header

```text
Source-ID: 58609
Title: An English title
Excerpt: Optional single-line excerpt
Slug: optional-slug
---
<!-- wp:paragraph -->
<p>Example.</p>
<!-- /wp:paragraph -->
```

The Excerpt and Slug lines are optional. Without a header, supply the matching TSV or enter the fields when prompted.

## Operations

The admin must have manage_options, unfiltered_html for import, and the relevant post and taxonomy capabilities. Batch requests require a current nonce. Recheck the file after a session expires. The server determines the original author, featured image, translated parent and enabled taxonomy mappings. Missing term links generate warnings. The ordinary post category may fall back to the mapped English default. Create missing English term translations separately. URL substitution at display time remains governed by the existing Languages preference.

Use the preview to select records, then explicitly create English drafts. A failure in one row does not overwrite existing posts or roll back successful rows. Pause between requests. To resume after leaving the page, preview the same file again. Completed links will be skipped. Use the report button to download the results of the current selection. History lists the 50 most recent batches with retained posts, using protected post metadata _slc_import_batch and _slc_import_stamp. No database migration or external translation service is required.

Undo disconnects unchanged drafts that still belong to the selected import and moves them to Trash. A changed receipt, a different relationship, a disabled Trash or a changed post prevents undo. Restore from Trash and relink manually if needed. No undo can reverse work done independently by third-party plugins. Back up the database and test with one post on staging first.
