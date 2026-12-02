# Three-way comparison

The supplied .17 archive was compared against checksum-verified Polylang 3.8.7. Its added PHP and asset directories separate the Shongshoy admin, bridge, identity, switcher and translation-assistance layers. Five executable upstream files had local changes: `polylang.php`, `src/install/activate.php`, `src/modules/module-build.php`, `src/settings/settings-module.php`, and `uninstall.php`. The release ports those behavioral changes onto official 3.9.2. The domain validation source changes separately to close the removed public bootstrap bypass.

The 3.9.2 package retains the actual 3.8.8, 3.8.10, 3.8.11 and 3.9.2 defensive code. The fork uses the official 3.9.2 core, Composer autoloading, dependencies and GPL notices. Compare the shipped PHP to the full WordPress.org archive using the provenance in [UPSTREAM.md](UPSTREAM.md).

The build inventory retains Blocks, REST, Site Health, core sitemap decoration, synchronization, and WPML. The upstream integration inventory includes caching, featured content and Jetpack, duplicate post, importer, media, SEO glue and legacy integrations. Their dependency checks and dormant files remain intact. Existing translation data can still depend on language-aware import, string translation, editor and widget behavior, so removal requires representative route and data coverage.
