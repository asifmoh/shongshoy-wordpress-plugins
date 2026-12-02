<?php
/**
 * Plugin Name: Shongshoy Knowledge Base
 * Plugin URI: https://www.shongshoy.com/
 * Description: Lightweight standalone knowledge base for Shongshoy. Reuses existing BasePress knowledgebase posts and categories with clean /kb URLs.
 * Version: 2.0.2
 * Author: Shongshoy
 * Text Domain: shongshoy-kb
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package ShongshoyKB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHONGSHOY_KB_VERSION', '2.0.2' );
define( 'SHONGSHOY_KB_FILE', __FILE__ );
define( 'SHONGSHOY_KB_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHONGSHOY_KB_URL', plugin_dir_url( __FILE__ ) );

$shongshoy_kb_traits = array( 'routing', 'rendering', 'data', 'seo', 'admin', 'order', 'order-admin', 'schema', 'categories', 'cache' );
$shongshoy_kb_required = array( 'includes/class-shongshoy-kb.php', 'includes/class-shongshoy-kb-widgets.php', 'templates/kb-page.php' );
foreach ( $shongshoy_kb_traits as $shongshoy_kb_trait ) {
	$shongshoy_kb_required[] = 'includes/trait-kb-' . $shongshoy_kb_trait . '.php';
}
foreach ( $shongshoy_kb_required as $shongshoy_kb_dependency ) {
	if ( ! is_readable( SHONGSHOY_KB_DIR . $shongshoy_kb_dependency ) ) {
		add_action( 'admin_notices', static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Shongshoy Knowledge Base could not start because its upload is incomplete. Upload the complete plugin folder.', 'shongshoy-kb' ) . '</p></div>';
			}
		} );
		return;
	}
}

// Keep the existing Knowledge Base post type and taxonomy visible to Polylang.
// These filters are registered before Polylang builds its settings lists.
add_filter(
	'pll_get_post_types',
	static function ( $post_types, $is_settings = true ) {
		$post_types[ Shongshoy_KB::POST_TYPE ] = Shongshoy_KB::POST_TYPE;
		return $post_types;
	},
	20,
	2
);
add_filter(
	'pll_get_taxonomies',
	static function ( $taxonomies, $is_settings = true ) {
		$taxonomies[ Shongshoy_KB::TAXONOMY ] = Shongshoy_KB::TAXONOMY;
		return $taxonomies;
	},
	20,
	2
);

foreach ( $shongshoy_kb_traits as $trait ) {
	require_once SHONGSHOY_KB_DIR . 'includes/trait-kb-' . $trait . '.php';
}
require_once SHONGSHOY_KB_DIR . 'includes/class-shongshoy-kb.php';
require_once SHONGSHOY_KB_DIR . 'includes/class-shongshoy-kb-widgets.php';

register_activation_hook( __FILE__, array( 'Shongshoy_KB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Shongshoy_KB', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'shongshoy-kb', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		Shongshoy_KB::instance();
	}
);
