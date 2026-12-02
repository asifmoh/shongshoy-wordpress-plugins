# Shongshoy patches

- Keep the installed basename and legacy constants. Publish separate fork and upstream versions, plus the verified security-review date.
- Keep upstream routing, language taxonomies, and translation relationships. Remove the public bootstrap bypass. Mapped-host checks use bounded WordPress-safe requests.
- Disable the four prior opt-out upstream modules in the build manifest: wizard, machine-translation preview, shared-slug preview, and translated-slug preview. Remove the activation wizard hook and hide license/Pro settings and the default feature-upgrade message. Keep the classes and generated autoload entries available for integrations.
- Keep the double lock for uninstall. Ordinary uninstall leaves language and translation records alone.
- Expose the Shongshoy bridge for identity, switcher data, language and translated object IDs. Validate and authorize relationship writes. Existing WordPress and Polylang API names remain available.
- Read the raw site identity from WordPress’s option cache in normal installations. Scope fallback values by site and resolve object language through the bridge.
- Supply localized defaults to the enabled Jetpack modules. Load the Rank Math adapter only while Rank Math is present. Third-party sitemap/SEO modules retain their own lifecycle.
- Load translation tools in admin requests. Authorize the source and verify freshness immediately before linking. Draft writes use a bounded, database-owned advisory lock, with no persistent lock options.
- Validate legacy data as bounded primitive values, preserve safe shared fields, keep localized alt text and About text on their source, and retain an administrator-controlled encrypted Cloudflare connection.
- Remove per-request Cloudflare diagnostic option writes, retain the site budget and per-user attempt rate, and add an explicit non-autoloaded admin upstream version check and paginated relationship inspection.
