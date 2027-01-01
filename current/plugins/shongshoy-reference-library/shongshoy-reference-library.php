<?php
/**
 * Plugin Name: Shongshoy Reference Library
 * Description: Quran, Hadith, Tafsir, Fatwa and books served from indexed reference datasets.
 * Version: 1.0.3
 * Author: Shongshoy
 * Text Domain: islam
 *
 * @package Shongshoy_Reference_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHONGSHOY_REFERENCE_LIBRARY_VERSION', '1.0.3' );
define( 'SHONGSHOY_REFERENCE_LIBRARY_FILE', __FILE__ );
define( 'SHONGSHOY_REFERENCE_LIBRARY_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHONGSHOY_REFERENCE_LIBRARY_URL', plugin_dir_url( __FILE__ ) );

require_once SHONGSHOY_REFERENCE_LIBRARY_DIR . 'includes/class-shongshoy-islam.php';

function shongshoy_reference_library() {
	return Shongshoy_Reference_Library::instance();
}

function shongshoy_reference_library_legacy_active() {
	return in_array( 'islam/islam.php', (array) get_option( 'active_plugins', array() ), true )
		|| ( is_multisite() && isset( get_site_option( 'active_sitewide_plugins', array() )['islam/islam.php'] ) );
}

register_activation_hook(
	__FILE__,
	static function() {
		if ( shongshoy_reference_library_legacy_active() ) {
			wp_die( esc_html__( 'Deactivate Shongshoy Virtual Library before activating Shongshoy Reference Library.', 'islam' ), '', array( 'back_link' => true ) );
		}
		Shongshoy_Reference_Library::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function() {
		if ( ! shongshoy_reference_library_legacy_active() ) {
			Shongshoy_Reference_Library::deactivate();
		}
	}
);
add_action(
	'plugins_loaded',
	static function() {
		if ( ! shongshoy_reference_library_legacy_active() ) {
			shongshoy_reference_library();
			return;
		}
		add_action(
			'admin_notices',
			static function() {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-warning"><p>' . esc_html__( 'Deactivate Shongshoy Virtual Library to enable Shongshoy Reference Library.', 'islam' ) . '</p></div>';
				}
			}
		);
	}
);
