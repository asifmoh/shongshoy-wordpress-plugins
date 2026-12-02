<?php
/**
 * Plugin Name: Shongshoy Virtual Library
 * Description: Shongshoy virtual reference library for Quran, Hadith, Tafsir, Fathul Bari, Fatwa and future scripture/book sections.
 * Version: 1.14.14
 * Author: Shongshoy
 * Text Domain: islam
 *
 * @package Shongshoy_Islam
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHONGSHOY_ISLAM_VERSION', '1.14.14' );
define( 'SHONGSHOY_ISLAM_FILE', __FILE__ );
define( 'SHONGSHOY_ISLAM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHONGSHOY_ISLAM_URL', plugin_dir_url( __FILE__ ) );

require_once SHONGSHOY_ISLAM_DIR . 'includes/class-shongshoy-islam.php';

function shongshoy_islam() {
	return Shongshoy_Islam::instance();
}

shongshoy_islam();

register_activation_hook( __FILE__, array( 'Shongshoy_Islam', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Shongshoy_Islam', 'deactivate' ) );
