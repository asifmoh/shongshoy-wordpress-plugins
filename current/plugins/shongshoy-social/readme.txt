=== Shongshoy Social ===
Contributors: shongshoy
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Tags: social, facebook, youtube, scheduling, editorial

Approval-first social publishing and AI drafts through official APIs.

== Description ==
Separate social content library, human-reviewed publishing queue, multi-Page Facebook destinations, authorized YouTube video uploads, Community drafts, comments and editable AI drafts. See README.md for configuration, external services, privacy, limitations and validation status.

New installations start in manual/dry-run mode. Real account authorization and platform review are required; locally tested API mocks do not establish live platform approval. No automatic AI publishing or auto-replies.

== Installation ==
Upload the ZIP, activate, read README.md and configure Shongshoy Social > Settings. Test on staging with a small private/limited-audience publication first.

== Changelog ==
= 1.0.1 =
Repair OAuth link encoding; make disconnect and reply approval atomic; retain safe upload/remote scheduling state; defer transient token failures; fix recurrence starvation/checkpoints and saved editor/account refresh behavior. Existing content, credentials and schema are preserved. See docs/REVIEW-1.0.1.md.

= 1.0.0 =
Initial approval-first release with encrypted credentials, draft library, official API adapters, resumable video queue, human-reviewed replies and local validation tools.
