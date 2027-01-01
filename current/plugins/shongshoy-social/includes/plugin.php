<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			wp_die( 'Activate Shongshoy Social separately on each site. Network-wide activation is not supported in this release.' ); }
		$result = Database::install();
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) ); }
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( 'manage_shss_social' );
			$role->add_cap( 'publish_shss_social' ); }
		add_option( 'shss_settings', Settings::defaults(), '', false );
		global $wpdb;
		if ( ! get_option( 'shss_seeded' ) ) {
			foreach ( array(
				'bn' => '09:00',
				'en' => '21:00',
			) as $language => $time ) {
				$config = array(
					'frequency'    => 'daily',
					'time'         => $time,
					'weekdays'     => range( 1, 7 ),
					'language'     => $language,
					'destinations' => array(),
					'topics'       => array( 'What is an argument?', 'Burden of proof', 'Validity and soundness', 'Confirmation bias', 'Humanism and secular ethics' ),
					'mode'         => 'alternating',
					'auto_approve' => false,
					'owner_id'     => get_current_user_id(),
					'timezone'     => 'Europe/Berlin',
				);
				$next   = Scheduler::next_occurrence( $config );
				$wpdb->insert(
					Database::table( 'rules' ),
					array(
						'name'       => strtoupper( $language ) . ' daily draft',
						'config'     => Support::json( $config ),
						'enabled'    => 0,
						'next_at'    => is_wp_error( $next ) ? null : $next,
						'updated_at' => Support::now(),
					)
				);
			}
			update_option( 'shss_seeded', 1, false );
		}
		Logger::write( 'info', 'activated', 'Shongshoy Social activated; new installations use dry-run and manual approval.' );
	}
	public static function deactivate(): void {
		Scheduler::stop();
		wp_unschedule_hook( 'shss_generate_rule' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'shss_generate_rule', null, 'shongshoy-social' ); } }
	public static function boot(): void {
		load_plugin_textdomain( 'shongshoy-social', false, dirname( plugin_basename( SHSS_FILE ) ) . '/languages' );
		if ( ! Database::ready() ) {
			add_action(
				'admin_init',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						Database::install();
					} }
			);
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-warning"><p>Shongshoy Social database setup is required. Reload this page after setup completes.</p></div>';
					} }
			);
			return;
		}
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( Admin::class, 'assets' ) );
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );
		OAuth::boot();
		Scheduler::boot();
		add_action( 'shss_generate_rule', array( AI::class, 'generate_rule' ), 10, 3 );
		add_action( 'init', array( self::class, 'maybe_cleanup' ), 100 );
	}
	public static function maybe_cleanup(): void {
		if ( (int) get_option( 'shss_cleanup_at', 0 ) > time() - DAY_IN_SECONDS ) {
			return; }
		Support::lock(
			'cleanup',
			static function () {
				global $wpdb;
				$before = gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( 'retention_days' ) * DAY_IN_SECONDS );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Database::table( 'logs' ) . ' WHERE created_at<%s LIMIT 500', $before ) );
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Database::table( 'usage' ) . ' WHERE created_at<%s LIMIT 500', $before ) );
				// Retain idempotency/reply proof but remove old third-party conversation text.
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'comments' ) . " SET body='',draft='',author_name='',context='{}' WHERE updated_at<%s AND state='replied' AND body!='' LIMIT 200", $before ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED)<%d LIMIT 200", $wpdb->esc_like( 'shss_rule_' ) . '%', time() - 30 * DAY_IN_SECONDS ) );
				update_option( 'shss_cleanup_at', time(), false );
			}
		);
	}
}
