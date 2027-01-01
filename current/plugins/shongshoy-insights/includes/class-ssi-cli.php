<?php
/**
 * Commands for a reliable once-daily server cron.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_CLI {
	public static function register() {
		WP_CLI::add_command( 'shongshoy-insights sync', array( __CLASS__, 'sync' ) );
		WP_CLI::add_command( 'shongshoy-insights status', array( __CLASS__, 'status' ) );
		WP_CLI::add_command( 'shongshoy-insights work', array( __CLASS__, 'work' ) );
	}

	public static function work() {
		$queue = SSI_Scheduler::queue();
		if ( ! $queue || ! in_array( $queue['status'], array( 'queued', 'running' ), true ) || (int) ( $queue['next_at'] ?? 0 ) > time() ) {
			WP_CLI::log( 'No daily task is due.' );
			return;
		}
		$result = SSI_Scheduler::work( $queue['id'], $queue['index'] );
		if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
		WP_CLI::success( 'One daily task processed. No new daily cycle was created.' );
	}

	public static function sync() {
		WP_CLI::log( 'Starting the Shongshoy Insights daily cycle...' );
		$result = SSI_Scheduler::run();
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		$status = get_option( 'ssi_last_maintenance', array() )['status'] ?? 'unknown';
		if ( 'completed' === $status ) { WP_CLI::success( 'Daily cycle completed.' ); }
		else { WP_CLI::warning( 'Daily cycle status: ' . $status . '. Inspect module results with shongshoy-insights status.' ); }
	}

	public static function status() {
		$status = get_option( 'ssi_last_maintenance', array() );
		if ( empty( $status ) ) {
			WP_CLI::warning( 'No maintenance has completed yet.' );
			return;
		}
		WP_CLI::line( wp_json_encode( $status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
