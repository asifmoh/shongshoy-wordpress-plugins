# Local regression fixture

Run \`LANG318_RUN_TESTS=1 php tests/wordpress-regression.php /path/to/wordpress/wp-load.php\` on a disposable WordPress site with \`WP_ENVIRONMENT_TYPE\` set to \`local\`. Install the plugin as \`polylang/polylang.php\` first. The test suite creates and deletes local draft records and stubs the outbound Worker request.

The fixture uses Bengali (bn, default) and English (en), with paired public posts and category terms plus one saved Bengali draft belonging to each of Contributor, Author, Editor and Administrator, and a private administrator post. Store their IDs in the \`lang318_fixture\` option under \`post\` and \`terms\` (maps keyed by language), \`users\` and \`drafts\` (maps keyed by role), and \`private\`. User ID 1 is the fixture administrator. Configure English site identity as “Shongshoy English” and Bengali as “সংশয়”.
