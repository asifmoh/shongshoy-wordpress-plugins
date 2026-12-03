# Release verification scope

## 1.3.1 verification

An isolated WordPress 7.1.2 and PHP 8.5.10 installation was seeded under 1.3.0 and upgraded in place with schema 6. The saved Measurement ID and existing redirect persisted. Google Analytics remained disabled until the administrator enabled it. Chrome exercised the nine Insights screens, export and upload, preview and nonce approval, cleanup and link-scan scheduling. Contributor and anonymous requests did not perform admin actions.

Local WordPress worker tests covered Bengali 404 correction, historical record preservation, recovered sources, retries, retained redirects and rollback records, expired transients under a simulated external cache, link priority, HEAD fallback, and exclusion of protected posts. Browser consent and transport responses were simulated without sending analytics data to Google. Production cron, Cloudflare behavior, the saved live Measurement ID and actual GA4 ingestion were outside the test scope.

## 1.3.0 verification

The release report accompanying the 1.3.0 package records the measured local results and integration limitations.

The 1.2.0 upgrade fixture loads exported redirect records and synthetic later records into the original schema, then compares every original field after the 1.3.0 upgrade. Redirect, import, rendering, storage and browser checks use the isolated WordPress instance. Production settings, private input exports and test fixtures are excluded from the package.
