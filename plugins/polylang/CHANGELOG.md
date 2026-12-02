# Changelog

## 3.9.2-shongshoy.18

- Rebased on checksum-verified Polylang 3.9.2 with the upstream deserialization, editor permission, metadata exposure and block XSS fixes.
- Renamed the plugin to Shongshoy Language Core and retained its installed basename, translation storage and public API.
- Added bridge methods for identity and switcher data, and conditioned Rank Math integration on provider availability.
- Added local identity defaults to Jetpack SEO, social, canonical and REST presentation.
- Closed the public language bootstrap bypass and hardened domain checks, translation permissions, legacy parsing and draft creation locks.
- Reduced direct identity queries and Cloudflare diagnostic writes. Added bounded administrator-driven upstream status and relationship diagnostics.
