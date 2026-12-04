<?php
/**
 * Plugin Name: Shongshoy Insights
 * Plugin URI: https://www.shongshoy.com/
 * Description: Technical maintenance, origin HTTP errors, link health and redirect management.
 * Version: 2.0.1
 * Author: Shongshoy
 * Text Domain: shongshoy-insights
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

define( 'SSI_VERSION', '2.0.1' );
define( 'SSI_DB_VERSION', '6' );
define( 'SSI_FILE', __FILE__ );
define( 'SSI_DIR', plugin_dir_path( __FILE__ ) );
define( 'SSI_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register( static function ( $class ) {
	static $files = array(
		'SSI_CF_Analytics' => 'class-ssi-cf-analytics.php',
		'SSI_CF_GSC_Review' => 'class-ssi-cf-gsc-review.php',
		'SSI_Cloudflare_Redirects' => 'class-ssi-cloudflare-redirects.php',
		'SSI_GA4' => 'class-ssi-ga4.php',
		'SSI_Error_Transfer' => 'class-ssi-error-transfer.php',
		'SSI_Error_Monitor' => 'class-ssi-error-monitor.php',
		'SSI_Maintenance' => 'class-ssi-maintenance.php',
		'SSI_Redirect_Transfer' => 'class-ssi-redirect-transfer.php',
		'SSI_Redirect_Path' => 'class-ssi-redirect-path.php',
		'SSI_Rank_Math_Export' => 'class-ssi-rank-math-export.php',
		'SSI_Utils' => 'class-ssi-utils.php',
		'SSI_Redirect_Hits' => 'class-ssi-redirect-hits.php',
		'SSI_Crypto' => 'class-ssi-crypto.php',
		'SSI_Settings' => 'class-ssi-settings.php',
		'SSI_DB' => 'class-ssi-db.php',
		'SSI_Audit' => 'class-ssi-audit.php',
		'SSI_Link_Parser' => 'class-ssi-link-parser.php',
		'SSI_Link_Scan' => 'class-ssi-link-scan.php',
		'SSI_Link_Checker' => 'class-ssi-link-checker.php',
		'SSI_Link_Editor' => 'class-ssi-link-editor.php',
		'SSI_Redirects' => 'class-ssi-redirects.php',
		'SSI_Redirect_Importer' => 'class-ssi-redirect-importer.php',
		'SSI_Scheduler' => 'class-ssi-scheduler.php',
		'SSI_Admin' => 'class-ssi-admin.php',
		'SSI_CLI' => 'class-ssi-cli.php',
		'SSI_Plugin' => 'class-ssi-plugin.php',
	);
	if ( isset( $files[ $class ] ) ) {
		require_once SSI_DIR . 'includes/' . $files[ $class ];
	}
} );

register_activation_hook( SSI_FILE, array( 'SSI_Plugin', 'activate' ) );
register_deactivation_hook( SSI_FILE, array( 'SSI_Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'shongshoy-insights', false, dirname( plugin_basename( SSI_FILE ) ) . '/languages' );
		SSI_Plugin::instance()->boot();
	},
	20
);
