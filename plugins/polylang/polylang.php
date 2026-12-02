<?php
/**
 * Polylang
 *
 * @package           Polylang
 * @author            WP SYNTEX
 * @license           GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Shongshoy Language Core
 * Plugin URI:        https://www.shongshoy.com/
 * Description:       Shongshoy multilingual routing, translation relationships, site identity, and optional translation assistance.
 * Version:           3.9.2-shongshoy.18
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            WP SYNTEX, Shongshoy
 * Author URI:        https://www.shongshoy.com/
 * Text Domain:       polylang
 * Update URI:        https://www.shongshoy.com/local-plugins/shongshoy-polylang-core/
 * License:           GPL v3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.txt
 *
 * Copyright 2011-2019 Frédéric Demarle
 * Copyright 2019-2026 WP SYNTEX
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'POLYLANG_VERSION' ) ) {
	// The user is attempting to activate a second plugin instance, typically Polylang and Polylang Pro.
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	if ( is_plugin_active( plugin_basename( __FILE__ ) ) ) {
		deactivate_plugins( plugin_basename( __FILE__ ) ); // Deactivate this plugin.

		add_action(
			'load-plugins.php',
			static function () {
				unset( $_GET['activate'] ); // Prevent WP to display its 'Plugin activated.' message.
				$updated_notice_args = array(
					'type'        => 'error',
					'dismissible' => true,
				);
				wp_admin_notice( __( 'Polylang hasn\'t been activated: Polylang and Polylang Pro cannot be activated at the same time.', 'polylang' ), $updated_notice_args );
			}
		);
	}
	return;
}

// Go on loading the plugin.
define( 'POLYLANG_VERSION', '3.9.2' );
define( 'SHONGSHOY_LANGUAGE_CORE_VERSION', '3.9.2-shongshoy.18' );
define( 'SHONGSHOY_LANGUAGE_CORE_UPSTREAM_VERSION', POLYLANG_VERSION );
define( 'SHONGSHOY_LANGUAGE_CORE_SECURITY_REVIEW', '2026-12-02' );
define( 'SHONGSHOY_POLYLANG_CORE', true );
define( 'SHONGSHOY_POLYLANG_CORE_VERSION', SHONGSHOY_LANGUAGE_CORE_VERSION );
define( 'SHONGSHOY_POLYLANG_CORE_BASE_VERSION', SHONGSHOY_LANGUAGE_CORE_UPSTREAM_VERSION );
define( 'SHONGSHOY_POLYLANG_CORE_BASE_COMMIT', 'wordpress.org/polylang/3.9.2' );
define( 'PLL_MIN_WP_VERSION', '6.8' );
define( 'PLL_MIN_PHP_VERSION', '7.4' );

define( 'POLYLANG_FILE', __FILE__ );
define( 'POLYLANG_DIR', __DIR__ );

// The filename of the plugin in use, whether it is Polylang or Polylang Pro.
if ( ! defined( 'POLYLANG_ROOT_FILE' ) ) {
	define( 'POLYLANG_ROOT_FILE', __FILE__ );
}

// The root directory of the plugin in use, whether it is Polylang or Polylang Pro.
if ( ! defined( 'POLYLANG_ROOT_DIR' ) ) {
	define( 'POLYLANG_ROOT_DIR', __DIR__ );
}

if ( ! defined( 'POLYLANG_BASENAME' ) ) {
	define( 'POLYLANG_BASENAME', plugin_basename( __FILE__ ) ); // Plugin name as known by WP.
	require __DIR__ . '/vendor/autoload.php';
}

define( 'POLYLANG', ucwords( str_replace( '-', ' ', dirname( POLYLANG_BASENAME ) ) ) );

require POLYLANG_DIR . '/src/constant-functions.php';
if ( ! PLL_Usable::can_activate() ) {
	// WP version or php version is too old.
	return;
}

define( 'POLYLANG_ACTIVE', true );

if ( PLL_Deactivate::is_deactivation() ) {
	// Stopping here if we are going to deactivate the plugin (avoids breaking rewrite rules).
	PLL_Deactivate::add_hooks();
	return;
}

require_once POLYLANG_DIR . '/shongshoy-primitive-data.php';
require_once POLYLANG_DIR . '/shongshoy-local-core.php';
require_once POLYLANG_DIR . '/shongshoy-polylang-bridge.php';
require_once POLYLANG_DIR . '/shongshoy-polylang-site-identity.php';
require_once POLYLANG_DIR . '/shongshoy-polylang-language-switcher.php';
require_once POLYLANG_DIR . '/shongshoy-jetpack-identity.php';

add_action( 'plugins_loaded', static function () {
	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false ) ) {
		require_once POLYLANG_DIR . '/shongshoy-rank-math-identity.php';
	}
}, 11 );

if ( is_admin() ) {
	require_once POLYLANG_DIR . '/shongshoy-polylang-translation-settings.php';
	require_once POLYLANG_DIR . '/shongshoy-polylang-cloud-translator.php';
	require_once POLYLANG_DIR . '/shongshoy-polylang-browser-translator.php';
}

PLL_Activate::add_hooks();
new Polylang();
