<?php
/**
 * Plugin Name: Shongshoy Social
 * Description: Approval-first social publishing, AI drafts and community management through official APIs.
 * Version: 1.0.1
 * Author: Shongshoy.com
 * Plugin URI: https://www.shongshoy.com/
 * License: GPL-3.0-or-later
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Text Domain: shongshoy-social
 */
defined( 'ABSPATH' ) || exit;
define( 'SHSS_VERSION', '1.0.1' );
define( 'SHSS_FILE', __FILE__ );
define( 'SHSS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHSS_URL', plugin_dir_url( __FILE__ ) );
$shss_modules = array( 'support', 'database', 'settings', 'repository', 'http', 'oauth', 'facebook', 'youtube', 'ai', 'comments', 'scheduler', 'rest', 'admin', 'plugin' );
foreach ( $shss_modules as $shss_module ) {
	if ( ! is_readable( SHSS_DIR . 'includes/' . $shss_module . '.php' ) ) {
		add_action(
			'admin_notices',
			static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Shongshoy Social upload is incomplete. Re-upload the complete plugin folder.', 'shongshoy-social' ) . '</p></div>'; }
			}
		);
		return;
	}
}
foreach ( $shss_modules as $shss_module ) {
	require_once SHSS_DIR . 'includes/' . $shss_module . '.php'; }
register_activation_hook( __FILE__, array( '\Shongshoy\Social\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Shongshoy\Social\Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( '\Shongshoy\Social\Plugin', 'boot' ), 30 );
