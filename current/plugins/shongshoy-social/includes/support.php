<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Support {
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' ); }
	public static function json( $value ): string {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
	public static function decode( $value ): array {
		$value = is_string( $value ) ? json_decode( $value, true ) : $value;
		return is_array( $value ) ? $value : array(); }
	public static function text( $value, int $limit = 500 ): string {
		return is_scalar( $value ) ? wp_html_excerpt( sanitize_text_field( (string) $value ), $limit, '' ) : ''; }
	public static function body( $value, int $limit = 60000 ): string {
		if ( ! is_string( $value ) ) {
			return ''; }
		// Social plain text can contain percent-encoded Bengali URLs; textarea sanitization removes those octets.
		$value = wp_strip_all_tags( wp_check_invalid_utf8( $value ) );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		return wp_html_excerpt( $value, $limit, '' );
	}
	public static function error( string $code, string $message, int $status = 400, array $extra = array() ): \WP_Error {
		return new \WP_Error( 'shss_' . $code, $message, array_merge( $extra, array( 'status' => $status ) ) ); }
	public static function can_manage(): bool {
		return current_user_can( 'manage_shss_social' ); }
	public static function can_publish(): bool {
		return self::can_manage() && current_user_can( 'publish_shss_social' ); }
	public static function url( $value ): string {
		$value = is_string( $value ) ? esc_url_raw( $value, array( 'https', 'http' ) ) : '';
		return wp_parse_url( $value, PHP_URL_HOST ) ? $value : '';
	}
	public static function local_time( string $value, string $zone = 'Europe/Berlin' ) {
		try {
			$tz   = new \DateTimeZone( $zone );
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, $tz );
			if ( ! $date || $date->format( 'Y-m-d\TH:i' ) !== $value ) {
				return self::error( 'time', 'Invalid or nonexistent local date/time.' ); }
			// Ambiguous DST fall-back times require an explicit offset, never a silent guess.
			$utc = $date->getTimestamp();
			foreach ( array( -3600, 3600 ) as $shift ) {
				if ( ( new \DateTimeImmutable( '@' . ( $utc + $shift ) ) )->setTimezone( $tz )->format( 'Y-m-d\TH:i' ) === $value ) {
					return self::error( 'time_ambiguous', 'This local time occurs twice during daylight-saving change. Choose another time.' ); }
			}
			return gmdate( 'Y-m-d H:i:s', $utc );
		} catch ( \Throwable $e ) {
			return self::error( 'timezone', 'Invalid timezone.' ); }
	}
	public static function lock( string $name, callable $callback ) {
		global $wpdb;
		$key = 'shss_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix . $name ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) {
			return self::error( 'busy', 'Another operation is already running. Try again shortly.', 409 ); }
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
	}
	public static function notice( string $message, bool $success = true ): void {
		set_transient(
			'shss_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'ok'      => $success,
			),
			120
		); }
}

final class Secrets {
	private static function key(): string {
		return hash( 'sha256', defined( 'SHSS_ENCRYPTION_KEY' ) ? (string) SHSS_ENCRYPTION_KEY : wp_salt( 'auth' ), true ); }
	public static function available(): bool {
		return function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ); }
	public static function seal( array $value, string $context ) {
		if ( ! self::available() ) {
			return Support::error( 'encryption', 'OpenSSL AES-256-GCM is required; credentials were not saved.' ); }
		$iv   = random_bytes( 12 );
		$tag  = '';
		$data = openssl_encrypt( Support::json( $value ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $context );
		return false === $data ? Support::error( 'encryption', 'Credential encryption failed.' ) : base64_encode(
			Support::json(
				array(
					'v'    => 1,
					'iv'   => base64_encode( $iv ),
					'tag'  => base64_encode( $tag ),
					'data' => base64_encode( $data ),
				)
			)
		);
	}
	public static function open( string $value, string $context ) {
		$decoded = base64_decode( $value, true );
		$box     = Support::decode( false === $decoded ? '' : $decoded );
		if ( ! self::available() || 1 !== ( $box['v'] ?? 0 ) ) {
			return Support::error( 'decrypt', 'Stored credentials are unavailable. Reconnect the account.', 409 ); }
		$iv   = base64_decode( $box['iv'] ?? '', true );
		$tag  = base64_decode( $box['tag'] ?? '', true );
		$data = base64_decode( $box['data'] ?? '', true );
		if ( ! is_string( $iv ) || 12 !== strlen( $iv ) || ! is_string( $tag ) || 16 !== strlen( $tag ) || ! is_string( $data ) ) {
			return Support::error( 'decrypt', 'Invalid encrypted credential envelope.', 409 ); }
		$plain = openssl_decrypt( $data, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $context );
		$json  = is_string( $plain ) ? json_decode( $plain, true ) : null;
		return is_array( $json ) ? $json : Support::error( 'decrypt', 'Credentials could not be decrypted. Restore the encryption key or reconnect.', 409 );
	}
	public static function get( string $name ) {
		$all = get_option( 'shss_credentials', array() );
		if ( empty( $all[ $name ] ) || ! is_string( $all[ $name ] ) ) {
			return array(); }
		return self::open( $all[ $name ], 'setting:' . $name );
	}
	public static function set( string $name, array $value ) {
		$box = self::seal( $value, 'setting:' . $name );
		if ( is_wp_error( $box ) ) {
			return $box; }
		$all          = get_option( 'shss_credentials', array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $name ] = $box;
		if ( ! update_option( 'shss_credentials', $all, false ) && get_option( 'shss_credentials' ) !== $all ) {
			return Support::error( 'storage', 'Credentials could not be persisted.', 500 ); }
		return true;
	}
	public static function redact( string $message ): string {
		$values = array();
		$walk   = static function ( array $data ) use ( &$values ) {
			foreach ( $data as $key => $value ) {
				if ( is_string( $value ) && strlen( $value ) >= 4 && preg_match( '/token|secret|api_key|session/i', (string) $key ) ) {
					$values[] = $value;
				}
			} };
		$stored = get_option( 'shss_credentials', array() );
		foreach ( is_array( $stored ) ? $stored : array() as $name => $box ) {
			if ( ! is_string( $box ) ) {
				continue;
			} $data = self::open( $box, 'setting:' . $name );
			if ( ! is_wp_error( $data ) ) {
				$walk( $data ); }
		}
		global $wpdb;
		foreach ( $wpdb->get_results( 'SELECT provider,remote_id,credentials FROM ' . Database::table( 'accounts' ) . " WHERE credentials!='' LIMIT 1000", ARRAY_A ) as $row ) {
			$data = self::open( $row['credentials'], 'account:' . $row['provider'] . ':' . $row['remote_id'] );
			if ( ! is_wp_error( $data ) ) {
				$walk( $data ); }
		}
		return $values ? str_replace( array_values( array_unique( $values ) ), '[redacted]', $message ) : $message;
	}
}

final class Logger {
	public static function write( string $level, string $event, string $message, array $context = array() ): void {
		global $wpdb;
		$message = Secrets::redact( $message );
		$message = preg_replace( '/(?:Bearer\s+|(?:access_token|refresh_token|client_secret|api[_-]?key|upload_id|code|state)\s*[=:]\s*)[^\s&]+/i', '[redacted]', $message );
		$message = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $message );
		$safe    = array_intersect_key( $context, array_flip( array( 'item_id', 'job_id', 'account_id', 'comment_id', 'http', 'attempt', 'provider', 'code' ) ) );
		foreach ( $safe as $key => $value ) {
			$safe[ $key ] = Support::text( $value, 100 ); }
		$wpdb->insert(
			Database::table( 'logs' ),
			array(
				'level'      => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info',
				'event'      => sanitize_key( $event ),
				'message'    => Support::text( $message, 800 ),
				'context'    => Support::json( $safe ),
				'created_at' => Support::now(),
			)
		);
	}
}
