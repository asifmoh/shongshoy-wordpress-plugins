<?php
/**
 * Plugin Name: Shongshoy Newsroom
 * Plugin URI: https://www.shongshoy.com/
 * Description: Bengali newsroom with native theme single-post rendering, dedicated News sidebar, editorial metadata, isolated search, and archive pages.
 * Version: 2.1.1
 * Author: Shongshoy
 * Text Domain: shongshoy-newsroom
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'SSNR_VERSION' ) ) {
    define( 'SSNR_VERSION', '2.1.1' );
    define( 'SSNR_FILE', __FILE__ );
    define( 'SSNR_DIR', plugin_dir_path( __FILE__ ) );
    define( 'SSNR_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Load translations.
 */
function ssnr_load_textdomain() {
    load_plugin_textdomain( 'shongshoy-newsroom', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'ssnr_load_textdomain', 1 );

$ssnr_required_files = array(
    'includes/post-types.php',
    'includes/helpers.php',
    'includes/meta-boxes.php',
    'includes/settings.php',
    'includes/frontend.php',
);

foreach ( $ssnr_required_files as $ssnr_relative_file ) {
    $ssnr_file = SSNR_DIR . $ssnr_relative_file;

    if ( ! is_readable( $ssnr_file ) ) {
        add_action(
            'admin_notices',
            static function() use ( $ssnr_relative_file ) {
                echo '<div class="notice notice-error"><p>'
                    . esc_html(
                        sprintf(
                            /* translators: %s is a missing plugin file. */
                            __( 'Shongshoy Newsroom চালু করা যায়নি। প্রয়োজনীয় ফাইল পাওয়া যায়নি: %s', 'shongshoy-newsroom' ),
                            $ssnr_relative_file
                        )
                    )
                    . '</p></div>';
            }
        );
        return;
    }

    require_once $ssnr_file;
}

/**
 * Remove hooks from an accidentally installed legacy copy. Version 2.1.0 used
 * the generic ssn_ PHP prefix; loading that copy beside this one could trigger
 * a fatal function-redeclaration error. Version 2.1.1 uses the isolated ssnr_
 * prefix and disables legacy callbacks when both copies are present.
 */
function ssnr_remove_legacy_runtime_hooks() {
    $actions = array(
        array( 'init', 'ssn_load_textdomain', 1 ),
        array( 'init', 'ssn_register_post_type_and_taxonomies', 10 ),
        array( 'init', 'ssn_register_news_meta', 20 ),
        array( 'admin_init', 'ssn_register_settings', 10 ),
        array( 'admin_init', 'ssn_maybe_upgrade_plugin', 10 ),
        array( 'admin_menu', 'ssn_add_settings_pages', 10 ),
        array( 'add_meta_boxes_shongshoy_news', 'ssn_add_news_meta_box', 10 ),
        array( 'save_post_shongshoy_news', 'ssn_save_news_meta', 10 ),
        array( 'manage_shongshoy_news_posts_custom_column', 'ssn_news_admin_column_content', 10 ),
        array( 'pre_get_posts', 'ssn_pre_get_posts', 10 ),
        array( 'wp_enqueue_scripts', 'ssn_enqueue_assets', 10 ),
        array( 'wp', 'ssn_disable_about_article_on_news', 20 ),
        array( 'template_redirect', 'ssn_record_news_view', 20 ),
        array( 'wp_head', 'ssn_output_news_schema', 30 ),
    );

    foreach ( $actions as $hook ) {
        if ( function_exists( $hook[1] ) ) {
            remove_action( $hook[0], $hook[1], $hook[2] );
        }
    }

    $filters = array(
        array( 'template_include', 'ssn_template_include', 99 ),
        array( 'body_class', 'ssn_body_class', 10 ),
        array( 'post_class', 'ssn_news_post_classes', 10 ),
        array( 'ss_ext_fi_post_types', 'ssn_external_featured_image_post_type', 10 ),
        array( 'the_content', 'ssn_append_news_information', 10 ),
        array( 'manage_shongshoy_news_posts_columns', 'ssn_news_admin_columns', 10 ),
    );

    foreach ( $filters as $hook ) {
        if ( function_exists( $hook[1] ) ) {
            remove_filter( $hook[0], $hook[1], $hook[2] );
        }
    }
}
add_action( 'plugins_loaded', 'ssnr_remove_legacy_runtime_hooks', PHP_INT_MAX );

/**
 * Deactivate duplicate installed copies that have the same plugin name but a
 * different plugin path. This repairs the common case where WordPress installs
 * an update beside the old folder instead of replacing it.
 */
function ssnr_deactivate_duplicate_copies() {
    if ( ! is_admin() || ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $current  = plugin_basename( SSNR_FILE );
    $active   = (array) get_option( 'active_plugins', array() );
    $plugins  = get_plugins();
    $changed  = false;

    foreach ( $active as $index => $plugin_file ) {
        if ( $plugin_file === $current || empty( $plugins[ $plugin_file ]['Name'] ) ) {
            continue;
        }

        if ( 'Shongshoy Newsroom' === $plugins[ $plugin_file ]['Name'] ) {
            unset( $active[ $index ] );
            $changed = true;
        }
    }

    if ( $changed ) {
        update_option( 'active_plugins', array_values( $active ) );
    }
}
add_action( 'admin_init', 'ssnr_deactivate_duplicate_copies', 1 );

function ssnr_activate_plugin() {
    ssnr_register_post_type_and_taxonomies();
    ssnr_seed_default_terms();
    update_option( 'ssn_newsroom_version', SSNR_VERSION, false );
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'ssnr_activate_plugin' );

function ssnr_deactivate_plugin() {
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'ssnr_deactivate_plugin' );

/**
 * Replacing an active plugin does not always run the activation hook.
 */
function ssnr_maybe_upgrade_plugin() {
    $installed = (string) get_option( 'ssn_newsroom_version', '' );

    if ( SSNR_VERSION === $installed ) {
        return;
    }

    ssnr_register_post_type_and_taxonomies();
    ssnr_seed_default_terms();
    update_option( 'ssn_newsroom_version', SSNR_VERSION, false );
    flush_rewrite_rules( false );
}
add_action( 'admin_init', 'ssnr_maybe_upgrade_plugin', 20 );
