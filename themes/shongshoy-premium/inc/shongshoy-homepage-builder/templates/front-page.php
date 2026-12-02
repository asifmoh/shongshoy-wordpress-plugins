<?php
/**
 * Plugin-owned front page template.
 */

defined( 'ABSPATH' ) || exit;

get_header();
SSHP_Renderer::render_home();
get_footer();
