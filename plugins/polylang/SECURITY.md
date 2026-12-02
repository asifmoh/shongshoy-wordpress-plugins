# Security

Last verified upstream review: December 2, 2026. The packaged upstream base is the genuine 3.9.2 distribution. Replacement protections use WordPress’s Update URI and updater controls. External vulnerability reports and WordPress.org plugin information remain available.

| Issue | Upstream changes verified in the base |
|---|---|
| Contributor access to draft metadata | The 3.8.8 change in `src/translated-post.php` retains object-level access checks when handling private source data. |
| Stored XSS in a language switcher block attribute | The 3.8.10 navigation-block patch and the 3.9 switcher implementation validate block attributes and escape rendered text. |
| Untrusted deserialization / PHP object injection | The 3.8.11 release moved untrusted language, translation and importer records to the restricted `pll_maybe_unserialize()` path. Those paths remain in 3.9.2. |
| Missing authorization and private metadata exposure | The 3.9.2 translation-request guard checks allowed target language, read permission on the source post, and the expected source post type. |
| Author sticky status inheritance | The 3.9.2 sync change requires author capabilities or the administrator’s explicit sticky synchronization setting. |

[Official security release history](https://wordpress.org/plugins/polylang/#developers) · [Patchstack advisories](https://patchstack.com/database/wordpress/plugin/polylang/vulnerabilities) · [WPScan advisories](https://wpscan.com/plugin/polylang/)

Custom modules gate AJAX on session, nonce, method, and relevant objects/capabilities. Legacy serialized custom data is constrained to bounded primitive values. No custom unauthenticated translation endpoint is registered. The former public query switch cannot suspend routing. The provider relay restricts scheme, credentials, port, path, redirects, request and response sizes, and requires privileged Worker configuration.

Report suspected issues privately to the Shongshoy site maintainers. Avoid including private articles, Worker secrets, or credential-bearing logs in reports.
