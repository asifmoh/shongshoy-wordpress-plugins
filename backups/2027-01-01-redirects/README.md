# Knowledge Base 2.0.7 and public 301 redirects

The ZIP updates the existing `shongshoy-knowledge-base` plugin. It uses WordPress RSS2 templates for approved comments and recent category articles, with no new database tables or per-article settings. The previous package is in [the full backup](../2027-01-01-policy/).

The CSV contains 39 exact redirects for Shongshoy Insights 2.0.2. These rules are already active on the site. To restore lost rules, use Redirect Manager → Bulk import, preview this CSV, check for conflicts and save only missing entries. Section fragments are URL-encoded to preserve the original headings. The file excludes analytics, error logs, private settings and credentials.

Check package integrity from this directory with `shasum -a 256 -c SHA256SUMS`. Test a public article, its comment feed, a category feed, and a missing URL after installation. Keep the existing language mappings and permalinks.
