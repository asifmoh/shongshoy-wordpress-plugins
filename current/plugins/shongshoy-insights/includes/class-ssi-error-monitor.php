<?php
/** Observe only errors WordPress actually sends. */
defined( 'ABSPATH' ) || exit;

final class SSI_Error_Monitor {
	public static function boot() {
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && SSI_DB_VERSION === SSI_DB::version() ) {
			add_action( 'shutdown', array( __CLASS__, 'observe' ), 999 );
		}
	}

	public static function observe() {
		$status = http_response_code();
		$client = in_array( $status, array( 400, 401, 403, 405, 429 ), true );
		if ( 404 !== $status && 410 !== $status && 451 !== $status && ! $client && ( ! is_int( $status ) || $status < 500 || $status > 599 ) ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( 404 !== $status && ! SSI_Settings::get( $client ? 'log_http_client_errors' : 'log_http_errors' ) ) {
			return;
		}
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		if ( ! is_string( $uri ) || strlen( $uri ) > 4096 || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$path = SSI_Utils::not_found_request_path();
		if ( strlen( $path ) > 2048 || ! preg_match( '//u', $path ) ) {
			return;
		}
		$probe = SSI_Utils::is_bot_probe_path( $path );
		if ( $probe ) {
			if ( 404 === $status && SSI_Settings::get( 'log_probe_404s' ) && 1 === wp_rand( 1, 100 ) ) {
				SSI_DB::record_error( 404, '/[sampled-probes]', '', 'probe' );
			}
			return;
		}
		$kind = str_starts_with( $path, '/wp-content/uploads/' ) ? 'media' : 'reader';
		$referrer = 404 === $status ? SSI_Utils::safe_referrer() : '';
		SSI_DB::record_error( $status, $path, $referrer, $referrer && 'reader' === $kind ? 'internal' : $kind );
	}
}
