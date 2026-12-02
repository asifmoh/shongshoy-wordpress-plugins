# Shongshoy Insights maintenance architecture

Reservations in schema 6 are additive. Existing redirect rows, hashes, provenance, counters, original timestamps, and state fields remain in the same table. The indexed lookup accepts original exact-path hashes and preserves escaped reserved characters in newly created rules. Prefix and regex candidates are indexed by their first segment and capped at 24 rules per segment. Regexes use a fixed destination, an anchored literal path segment, a 220-byte pattern limit, and PCRE execution limits. A rule preserves the incoming query only when explicitly selected and the same-site destination has no query or fragment.

The request path consists of redirect lookup and shutdown error observation. A matching redirect never fetches a network URL. Optional counts use persistent object-cache increments and export one daily total per rule to the existing counter. The database tracks the last flushed day to prevent double counting on retries. WordPress monitors only responses that reach the plugin.

Approved redirect edits, state changes and bulk deletions save a transaction-backed before snapshot. Rollback checks the current rule fingerprint and chain safety before restoring the original record. Imports create new rules without updating existing matches, and uploaded files must pass preview before explicit application. Cloudflare CSV is for operator-controlled data transfer.

The maintenance queue keeps link discovery, target checking, rendered audit and storage tasks off frontend requests. Link discovery checkpoints changes and retains a hash per post. One target row owns the latest probe result. Rendered SEO diagnostics read anonymous HTML and a bounded sitemap sample. Only findings, URL hashes and check times are stored.

Retired traffic tables are excluded from new installations and automatic analytics writes. Existing installations retain the tables until administrators explicitly review backups and approve cleanup. Mixed daily data keeps diagnostic sources and unknown records. Only Insights-owned options and tables participate in cleanup.
