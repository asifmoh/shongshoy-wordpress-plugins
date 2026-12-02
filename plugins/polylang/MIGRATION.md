# In-place upgrade and rollback

1. Confirm production WordPress 6.8 or newer and PHP 7.4 or newer in Site Health. Take a database snapshot and retain the currently installed .17 ZIP. The latest Jetpack and companion plugins may have their own higher requirements.
2. On staging, upload the release with WordPress’s replace-existing-plugin workflow. The directory must remain `polylang/`. Preserve the existing activation and complete the normal WordPress administrator bootstrap. The setup wizard is disabled.
3. Compare Bengali and `/en/` homepages, translated posts/pages, archives, Knowledge Base and Virtual Library routes, hreflang, menus, logos, and translated REST data. Check both anonymous and signed-in traffic with your edge cache. Keep the path and permitted language query parameters in cache keys. Purge old cached HTML if serving pre-upgrade output.
4. Verify Jetpack’s SEO Tools, social output, canonical and XML sitemap modules according to site policy. Check the companion route limitations in [RELEASE-REPORT-18.md](RELEASE-REPORT-18.md) before the SEO cutover.
5. Under Tools → Language Core, confirm the installed and upstream versions and use the read-only, paginated relationship diagnostics if necessary. Upstream availability checks are manual.
6. If rollback is needed on staging, restore the previous plugin and the matching database snapshot as a pair. This avoids mixing the old code with a newer version marker or discarding edits accidentally. The prior release is vulnerable and should only be restored for the minimum time required to recover or diagnose.

The upgrade preserves the four language and translation taxonomies, settings, IDs, published content, translation links, language-specific menus and site identity. Cloudflare credentials remain in their existing encrypted option or wp-config setting. The default visitor-language detection setting remains false. Previously saved opt-in settings are respected.

Uninstall data removal requires both `PLL_REMOVE_ALL_DATA` and `SHONGSHOY_ALLOW_POLYLANG_DATA_PURGE` to be explicitly `true`. Neither is needed for replacement or rollback.
