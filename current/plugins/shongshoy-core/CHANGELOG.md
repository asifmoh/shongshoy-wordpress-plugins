# Changelog

## 1.5.8

- Start with a collapsible and collapsed table of contents. Core settings remain editable after the one-time migration.
- Restore two missing attachment URLs from their original files on the media host.

## 1.5.7

- Uses the external featured image in Jetpack X cards when Jetpack fell back to the site's icon or logo.
- Uses the external featured image in Open Graph when Jetpack selected its automatic YouTube poster. Preserves native featured images and other social preview choices.

## 1.5.6

- Removes the one-time SEO migration admin page, request handler, and scheduled runner, along with the Rank Math detection badge.
- Preserves migrated SEO values and the original metadata, saved checkpoints and backups.
- Gives the existing Opinion redirect handoff its own entry under Opinion Section.

## 1.5.5

- Queues confirmed SEO migration and verification as a WordPress scheduled job. The existing journal remains the source of progress and rollback data.
- Supports starting, resuming, or pausing the background job from the migration screen. Opinion handoff remains a separate action when the SEO job runs in the background.

## 1.5.4

- Spaces automatic requests apart and retries interrupted preview batches from the saved cursor with a bounded delay.

## 1.5.3

- Sends migration requests without multipart encoding when there is no file upload.
- Adds a one-batch browser fallback and reports HTTP or PHP failures without resetting checkpoints.
- Skips global settings discovery for post-only and taxonomy-only previews.

## 1.5.2

- Resolves supported Rank Math variables into Jetpack settings and preserves existing editorial overrides.
- Connects migrated singular canonicals and supplemental robots restrictions to existing WordPress output.
- Continues preview, migration, verification, and the optional Insights handoff in bounded, resumable batches.
- Adds a combined unresolved report and an additive repair pass for earlier SEO migrations.

## 1.5.1

- Restored external featured images in templates that call `has_post_thumbnail()` without a post argument. The external image continues to use its stored URL while WordPress reports the real attachment ID, or zero when no attachment exists.

## 1.5.0

- Added an administrator-only Rank Math to Jetpack migration with scoped previews, conflict detection, resumable batches, write-ahead backups, verification, and rollback.
- Removed Core-generated social tags and duplicate provider schema. Added external-image and sitemap policy integrations through Jetpack hooks.
- Kept legacy SEO data, external image and content API compatibility, and provider-specific ownership during transition.
- Added a verified Opinion redirect handoff to Insights and retained a temporary compatibility fallback.
- Removed editor-open translation writes, localized image text and About This Article settings, and kept translation routing with Polylang.
- Moved remote contextual-link fetches to bounded scheduled refreshes with stale and local fallback.
- Stopped rewrite flushes on routine version upgrades and limited XML-RPC access to Jetpack-initialized requests when Core’s restriction is enabled.
- Escaped the restored emoji text and guarded malformed authentication and external image inputs.
