# Shongshoy Language Core 4.1.0

See TRANSFER.md for the v1 translation contract, additional admin hooks and draft receipts.

All PHP code runs in the Shongshoy\Languages namespace. Use the slc_ready action to register integrations after initialization. The plugin uses native WordPress hooks, the HTML Tag Processor and browser APIs. No build step or runtime dependency manager is required.

## Public reading API

- Store::main() and Routes::current() return the primary and current language codes.
- Store::languages() returns live editions. Store::languages(true) also includes preparing editions.
- Store::prime('p', $ids) loads groups in batches. Use 't' for terms.
- Store::lang('p', $id) includes the primary fallback for unassigned content.
- Store::group('p', $id) returns IDs for editorial use. It can contain unpublished work. Do not expose it directly.
- Routes::destination('p', $id, $code) returns a public link or an empty string. Use 't' for terms.
- Reader::switcher() returns escaped HTML. Routes::home($code) expects a configured live code.

## Editorial API

Store::assign($kind, $id, $code, $siblingId, $detach) checks the authenticated user's permissions for every affected member. It returns true or a WP_Error. Supply a nonce in your own forms. Unlink with sibling ID 0 and detach set to true. A group can have only one member of each language, and its content type must match. Deleting a member only deletes that object's index row.

Use the lang argument with WP_Query for edition filtering. An empty string explicitly requests all languages. If a custom query suppresses filters, set suppress_filters to false to opt into routing. A path prefix selects the language for the main frontend query. Standalone REST collections retain normal WordPress visibility rules.

## Extension hooks

- slc_destination filters the switcher and alternate URL. Arguments are URL and language code. Return an empty string if no equivalent exists.
- slc_virtual_link filters internal links. Arguments are an initial empty URL, a normalized local path without the edition prefix, and the active code. Return a trusted local URL.
- slc_historic_post_id maps a local path to a post ID for legacy permalink patterns. Return zero when no route applies.
- slc_native_route lets a virtual router own its prefixed path. Arguments are a boolean, remaining path and code.
- slc_relationship_saved fires after a successful transaction with kind, object ID and language code. Use this to invalidate external caches.
- slc_config_updated fires after an administrator saves a configuration change.

## Test checklist for a staging site

1. Test the primary root, a prefixed root, singular content, archives, pagination, search, a static front page and a real 404. Confirm no redirect loops.
2. Link two posts, then try linking a second post of the same language. Confirm that the existing pair survives.
3. On a translated page, verify a Bengali URL both in native script and percent encoding. A fragment should survive. Protected, missing, unrelated and external targets must be unchanged.
4. Prepare an RTL edition and create a draft. Confirm no reader link appears until the edition is live and the draft published. Inspect the lang and dir attributes, body and heading fonts, and mobile sizes.
5. Select an edition, close the tab and open the bare homepage. Verify that a direct article URL still wins. Repeat with browser storage disabled.
6. Test the switcher using a keyboard. Enter opens the menu. Escape closes it. Test each menu location, empty search and a saved translation in a separate private window.
7. Save a settings form after a second administrator changes the configuration. The stale save should be rejected.
8. Exercise automatic, manual, empty and ambiguous primary menus on desktop and in the mobile navigation.
9. Check progress against the filtered list with draft, protected, private, missing and trashed translations. Test a saved internal link report using a user who can edit the source.
10. After a 4.0.0 upgrade compare the language counts, existing translation pairs, theme menu settings and direct post ID URLs.
