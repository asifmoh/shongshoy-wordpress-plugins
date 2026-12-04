<?php
/**
 * Plugin coordinator.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Plugin {
	private static $instance;
	private $booted = false;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;
		$admin_screen = is_admin() && ! wp_doing_ajax();
		$worker = wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
		$version = SSI_DB::version();
		$schema = true;
		if ( SSI_DB_VERSION !== $version && ( $worker || ( $admin_screen && current_user_can( 'manage_options' ) ) ) ) {
			$schema = SSI_DB::maybe_upgrade();
			$version = SSI_DB::version();
		}
		if ( is_wp_error( $schema ) ) {
			add_action( 'admin_notices', static function () use ( $schema ) {
				if ( current_user_can( 'manage_options' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $schema->get_error_message() ) . '</p></div>';
				}
			} );
		}
		if ( ! in_array( $version, array( '4', '5', SSI_DB_VERSION ), true ) ) {
			return;
		}

		// Exact rules remain available while an additive schema upgrade is pending.
		if ( is_admin() || SSI_Settings::get( 'redirects_enabled' ) ) {
			SSI_Redirects::boot();
		}
		SSI_Error_Monitor::boot();
		if ( ! is_admin() && ! $worker && SSI_Settings::get( 'ga4_collection_enabled' ) ) {
			add_action( 'wp_enqueue_scripts', array( 'SSI_GA4', 'enqueue' ) );
		}
		if ( SSI_DB_VERSION !== $version ) {
			return;
		}
		if ( $admin_screen || $worker ) {
			SSI_Link_Scan::boot();
			SSI_Scheduler::boot();
			SSI_Cloudflare_Redirects::boot_worker();
			SSI_Maintenance::boot();
			SSI_Error_Transfer::boot();
		}
		if ( $admin_screen ) {
			SSI_Cloudflare_Redirects::boot();
			SSI_CF_GSC_Review::boot();
			SSI_CF_Analytics::boot();
			SSI_Redirect_Importer::boot();
			SSI_Redirect_Transfer::boot();
			SSI_Link_Editor::boot();
			SSI_Admin::boot();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			SSI_CLI::register();
		}
	}

	public static function activate() {
		if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
			deactivate_plugins( plugin_basename( SSI_FILE ) );
			wp_die( esc_html__( 'Shongshoy Insights requires PHP 8.0 or newer.', 'shongshoy-insights' ) );
		}
		if ( false === get_option( SSI_Settings::OPTION, false ) ) {
			add_option( SSI_Settings::OPTION, SSI_Settings::defaults(), '', false );
		}
		$installed = SSI_DB::maybe_upgrade();
		if ( is_wp_error( $installed ) ) {
			deactivate_plugins( plugin_basename( SSI_FILE ) );
			wp_die( esc_html( $installed->get_error_message() ) );
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( 'ssi_view_insights' );
			$role->add_cap( 'ssi_manage_insights' );
		}
		SSI_Scheduler::retire_legacy_events();
		SSI_Scheduler::reschedule();
	}

	public static function deactivate() {
		SSI_Scheduler::stop_schedule();
		SSI_Link_Scan::stop();
		SSI_Maintenance::stop();
		SSI_Error_Transfer::stop();
		SSI_Cloudflare_Redirects::stop_worker();
		delete_option( 'ssi_daily_sync_lock' );
	}
}
