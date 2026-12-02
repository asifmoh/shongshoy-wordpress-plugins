<?php
/** Integrated Shongshoy Homepage Builder. */
defined( 'ABSPATH' ) || exit;

// If the old plugin is still active during transition, let it own the classes.
if ( class_exists( 'SSHP_Plugin', false ) ) {
    return;
}

if ( ! defined( 'SSHP_VERSION' ) ) define( 'SSHP_VERSION', defined( 'COLORMAG_THEME_VERSION' ) ? COLORMAG_THEME_VERSION : '1.6.13' );
if ( ! defined( 'SSHP_FILE' ) ) define( 'SSHP_FILE', __FILE__ );
if ( ! defined( 'SSHP_DIR' ) ) define( 'SSHP_DIR', trailingslashit( get_template_directory() ) . 'inc/shongshoy-homepage-builder/' );
if ( ! defined( 'SSHP_URL' ) ) define( 'SSHP_URL', trailingslashit( get_template_directory_uri() ) . 'inc/shongshoy-homepage-builder/' );
if ( ! defined( 'SSHP_OPTION' ) ) define( 'SSHP_OPTION', 'sshp_settings' );
if ( ! defined( 'SSHP_LANGUAGE_OPTION' ) ) define( 'SSHP_LANGUAGE_OPTION', 'sshp_language_settings' );
if ( ! defined( 'SSHP_CACHE_GENERATION_OPTION' ) ) define( 'SSHP_CACHE_GENERATION_OPTION', 'sshp_cache_generation' );

require_once SSHP_DIR . 'includes/class-sshp-plugin.php';
require_once SSHP_DIR . 'includes/class-sshp-settings.php';
require_once SSHP_DIR . 'includes/class-sshp-renderer.php';

if ( false === get_option( SSHP_OPTION, false ) ) {
    add_option( SSHP_OPTION, SSHP_Plugin::defaults() );
}
if ( false === get_option( SSHP_CACHE_GENERATION_OPTION, false ) ) {
    add_option( SSHP_CACHE_GENERATION_OPTION, 1, '', false );
}
if ( false === get_option( SSHP_LANGUAGE_OPTION, false ) ) {
    add_option( SSHP_LANGUAGE_OPTION, array(), '', false );
}

SSHP_Plugin::instance();
