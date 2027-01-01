<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Http {
	public static ?float $deadline = null;
	public static function request( string $method, string $url, array $headers = array(), $body = null, bool $raw = false ) {
		$remaining = null === self::$deadline ? 20 : min( 20, (int) floor( self::$deadline - microtime( true ) ) );
		if ( $remaining < 2 ) {
			return Support::error(
				'budget',
				'Request time budget reached; the task will resume.',
				503,
				array(
					'retryable' => true,
					'ambiguous' => false,
				)
			); }
		$host        = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$allowed     = array( 'graph.facebook.com', 'oauth2.googleapis.com', 'www.googleapis.com', 'youtube.googleapis.com', 'api.openai.com', 'api.anthropic.com' );
		$ollama      = Settings::get( 'ollama_url' );
		$ollama_host = strtolower( (string) wp_parse_url( $ollama, PHP_URL_HOST ) );
		$is_ollama   = $ollama_host && $host === $ollama_host && str_starts_with( $url, $ollama . '/' );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || wp_parse_url( $url, PHP_URL_USER ) || wp_parse_url( $url, PHP_URL_FRAGMENT ) || ( ! in_array( $host, $allowed, true ) && ! $is_ollama ) ) {
			return Support::error( 'http_host', 'An unapproved API destination was rejected.' ); }
		$args = array(
			'method'              => $method,
			'headers'             => array_merge( array( 'Accept' => 'application/json' ), $headers ),
			'timeout'             => $remaining,
			'redirection'         => 0,
			'limit_response_size' => 4194304,
			'sslverify'           => true,
		);
		if ( null !== $body ) {
			$args['body'] = $body; }
		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return Support::error(
				'transport',
				'The API request did not return a confirmed response.',
				502,
				array(
					'ambiguous' => 'GET' !== $method,
					'retryable' => 'GET' === $method,
				)
			); }
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $raw && in_array( $status, array( 200, 201, 204, 308 ), true ) ) {
			return $response; }
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status < 200 || $status >= 300 || isset( $json['error'] ) ) {
			$remote_code = $json['error']['code'] ?? $json['error']['status'] ?? $json['error'] ?? 'http';
			$remote_code = is_scalar( $remote_code ) ? Support::text( $remote_code, 80 ) : 'api';
			$reasons     = $json['error']['errors'] ?? array();
			$reason      = is_array( $reasons ) ? Support::text( $reasons[0]['reason'] ?? '', 80 ) : '';
			$auth        = 401 === $status || in_array( (string) $remote_code, array( '190', '102' ), true );
			$retryable   = ! $auth && ( in_array( $status, array( 408, 429, 500, 502, 503, 504 ), true ) || ! empty( $json['error']['is_transient'] ) || in_array( (int) $remote_code, array( 4, 17, 32, 613 ), true ) || in_array( $reason, array( 'rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded' ), true ) );
			$after       = wp_remote_retrieve_header( $response, 'retry-after' );
			$delay       = is_numeric( $after ) ? (int) $after : max( 0, (int) strtotime( (string) $after ) - time() );
			return Support::error(
				$auth ? 'authentication' : 'api',
				$auth ? 'Authorization expired or was revoked. Reconnect this account.' : 'API rejected the request (HTTP ' . $status . ', code ' . $remote_code . ( $reason ? ', ' . $reason : '' ) . ').',
				$auth ? 401 : 502,
				array(
					'http'        => $status,
					'code'        => $remote_code,
					'reason'      => $reason,
					'retryable'   => $retryable,
					'retry_after' => min( DAY_IN_SECONDS, max( 'quotaExceeded' === $reason ? 3600 : 0, $delay ) ),
					'ambiguous'   => 'GET' !== $method && ( $status >= 500 || 408 === $status ),
				)
			);
		}
		if ( 204 === $status ) {
			return array(); }
		return is_array( $json ) ? $json : Support::error( 'json', 'The API returned an invalid JSON document.', 502, array( 'ambiguous' => 'GET' !== $method ) );
	}
	public static function json( string $method, string $url, array $headers = array(), ?array $body = null ) {
		return self::request( $method, $url, array_merge( $headers, array( 'Content-Type' => 'application/json' ) ), null === $body ? null : Support::json( $body ) ); }
}
