# Shongshoy Language Core

Release 3.9.2-shongshoy.18. The existing `polylang/polylang.php` basename and Polylang public functions are preserved. Minimum WordPress 6.8 and PHP 7.4.

## Shongshoy API

Use `Shongshoy_Polylang_Bridge` for new Shongshoy integrations after `pll_pre_init`.

| Need | Bridge methods |
|---|---|
| Current, default and configured language | `get_current_language()`, `get_default_language()`, `list_languages()`, `language_details()` |
| Object language | `get_post_language($id)`, `get_term_language($id)` |
| Translated objects and relationships | `get_translated_post_id($id, $lang)`, `get_translated_term_id($id, $lang)`, `get_post_translations($id)`, `get_term_translations($id)` |
| URLs and navigation | `get_home_url($lang)`, `switcher_data($args)` |
| Identity including title, tagline, description and logo settings | `site_identity($lang, $object)` |
| Translatability | `is_translated_post_type($type)`, `is_translated_taxonomy($taxonomy)` |

The bridge’s mutation methods require an authorized current user and retain the members of existing translation groups. Existing `pll_*` APIs retain their upstream behavior. Themes may render the supplied switcher data and identity. The existing shortcode, widget and logo-size compatibility layer remain available.

Browser assistance runs on eligible editors’ devices and prepares a preview. The optional Cloudflare M2M100 relay is administrator configured. Both create linked drafts only. Jetpack owns SEO output and sitemap generation when enabled. Language Core supplies language and identity context without creating its own SEO metadata or sitemap.

[Upgrade and rollback](MIGRATION.md) · [Security](SECURITY.md) · [Release report](RELEASE-REPORT-18.md)
