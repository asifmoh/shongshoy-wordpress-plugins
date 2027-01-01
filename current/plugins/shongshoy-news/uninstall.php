<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Preserve newsroom posts, taxonomies and editorial metadata by design.
delete_option( 'ssn_newsroom_options' );
delete_option( 'ssn_newsroom_version' );
