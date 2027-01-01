<?php
/**
 * Plugin-owned front page template.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', array( 'SSHP_Renderer', 'preload_lead' ), 0 );
get_header();
SSHP_Renderer::render_home();
get_footer();
