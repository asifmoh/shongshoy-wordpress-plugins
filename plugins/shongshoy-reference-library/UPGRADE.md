# Shongshoy Reference Library

For 1.0.0 → 1.0.1, upload the 1.0.1 ZIP and use WordPress’s replace-current-plugin option. The installed folder, settings and R2 data paths are unchanged.

## Replacing the original Shongshoy Virtual Library

1. Finish uploading `virtual-library/v1/`. On the configured R2 domain, confirm that `virtual-library/v1/catalog.json` and sample datasets are reachable.
2. Upload this ZIP through WordPress, or extract it under `wp-content/plugins`. It installs alongside the original plugin.
3. Deactivate **Shongshoy Virtual Library** and activate **Shongshoy Reference Library**. The two versions share routing and settings. The new plugin refuses activation while `islam/islam.php` is active.
4. Check an existing Quran ayah, a Hadith collection and detail page, Taymiyya and Ibn Baz printed pages, Fathul Bari, a book chapter and the search page. Test at least one of the preserved old URLs while logged out.
5. Once the new plugin passes site checks, the inactive old plugin folder can be deleted in WordPress. Keep a ZIP copy for rollback. To roll back, deactivate the new plugin and reactivate the original. Existing settings remain shared.
6. Retain the legacy R2 assets required by page-level sources and any assets required for rollback. In particular, keep the full-page Qurtubi/Manthur sources, Ibn Baz page objects, standard individual Hadith files, book metadata and unsplit small tafsir sources.

**Indexed data folder** in the library settings defaults to `virtual-library/v1`. Change it only after publishing a complete replacement catalog. Use `off` to select legacy data paths for troubleshooting. The new version does not import content into WordPress or create database tables.

The full-text keyword index is not part of this package. The existing Google search and direct reference lookup remain available.
