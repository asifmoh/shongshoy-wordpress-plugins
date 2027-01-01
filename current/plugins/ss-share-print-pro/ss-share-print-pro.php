<?php
/**
 * Plugin Name: SS Share & Print Pro
 * Description: Production-ready social share, shortlink, copy-link, and clean print view for WordPress articles.
 * Version: 2.2.1
 * Author: Shongshoy
 * License: GPL-2.0-or-later
 * Text Domain: ss-share-print-pro
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SS_SPP_VERSION', '2.2.1' );
define( 'SS_SPP_SLUG', 'ss-share-print-pro' );
define( 'SS_SPP_OPTION_KEY', 'ss_spp_options' );
define( 'SS_SPP_PATH', plugin_dir_path( __FILE__ ) );
define( 'SS_SPP_URL', plugin_dir_url( __FILE__ ) );
define( 'SS_SPP_BASENAME', plugin_basename( __FILE__ ) );

require_once SS_SPP_PATH . 'includes/Admin.php';
require_once SS_SPP_PATH . 'includes/Frontend.php';

/**
 * Central default options. Kept in the main file so activation, admin, and frontend share one source of truth.
 *
 * @return array<string,mixed>
 */
function ss_spp_default_options() {
	return array(
		'enabled_platforms' => array( 'facebook', 'twitter', 'whatsapp', 'linkedin', 'telegram', 'reddit', 'copylink', 'print' ),
		'position'          => 'after',
		'button_shape'      => 'pill',
		'button_style'      => 'brand',
		'button_labels'     => 'icon-only',
		'mobile_behavior'   => 'wrap',
		'icon_size'         => 20,
		'open_new_tab'      => 1,
		'prepend_text'      => '',
		'enabled_post_types'=> array( 'post' ),
		'shortlink_method'  => 'path',
		'shortlink_prefix'  => 's',
		'language_link_mode'=> 'current',
		'tracking_enabled'  => 0,
		'print_show_toc'    => 1,
		'toc_heading'       => 'Table of Contents',
		'linkify_media'     => 1,
		'print_logo_url'    => '',
		'additional_css'    => '',
		'copyright_html'    => '',
	);
}

/**
 * Merge saved options with defaults without destroying existing user settings.
 *
 * @return array<string,mixed>
 */
function ss_spp_get_options() {
	$saved = get_option( SS_SPP_OPTION_KEY, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$options = wp_parse_args( $saved, ss_spp_default_options() );

	// Normalize list values defensively.
	foreach ( array( 'enabled_platforms', 'enabled_post_types' ) as $key ) {
		if ( ! isset( $options[ $key ] ) || ! is_array( $options[ $key ] ) ) {
			$options[ $key ] = ss_spp_default_options()[ $key ];
		}
	}

	return $options;
}

register_activation_hook( __FILE__, function() {
	$options = ss_spp_get_options();
	update_option( SS_SPP_OPTION_KEY, $options, false );

	SS_SPP_Frontend::add_shortlink_rewrite_rule( $options['shortlink_prefix'] );
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function() {
	flush_rewrite_rules();
} );

add_action( 'plugins_loaded', function() {
	load_plugin_textdomain( 'ss-share-print-pro', false, dirname( SS_SPP_BASENAME ) . '/languages' );

	// Lightweight migration: preserve user settings but fill any new keys after upgrades/reinstalls.
	$options = ss_spp_get_options();
	update_option( SS_SPP_OPTION_KEY, $options, false );

	new SS_SPP_Admin();
	new SS_SPP_Frontend();
} );
