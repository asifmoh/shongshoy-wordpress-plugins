<?php
/**
 * Small encrypted-secret store without an external SDK.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Crypto {
	private const PREFIX = 'ssi:v1:';

	public static function available() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
	}

	public static function encrypt( $plaintext ) {
		if ( ! is_string( $plaintext ) ) { return new WP_Error( 'ssi_crypto_invalid', __( 'The API credential must be plain text.', 'shongshoy-insights' ) ); }
		if ( '' === $plaintext ) {
			return '';
		}
		if ( ! self::available() ) {
			return new WP_Error( 'ssi_crypto_unavailable', __( 'OpenSSL is required to store API credentials securely.', 'shongshoy-insights' ) );
		}

		$iv         = random_bytes( 12 );
		$tag        = '';
		$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		if ( false === $ciphertext ) {
			return new WP_Error( 'ssi_crypto_failed', __( 'The API credential could not be encrypted.', 'shongshoy-insights' ) );
		}

		$payload = wp_json_encode(
			array(
				'i' => base64_encode( $iv ),
				't' => base64_encode( $tag ),
				'c' => base64_encode( $ciphertext ),
			)
		);
		return self::PREFIX . base64_encode( $payload );
	}

	public static function decrypt( $stored ) {
		if ( ! is_string( $stored ) ) { return ''; }
		if ( '' === $stored ) {
			return '';
		}
		if ( ! str_starts_with( $stored, self::PREFIX ) || ! self::available() ) {
			return '';
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		if ( false === $raw ) { return ''; }
		$payload = json_decode( $raw, true );
		if ( ! is_array( $payload ) || ! is_string( $payload['i'] ?? null ) || ! is_string( $payload['t'] ?? null ) || ! is_string( $payload['c'] ?? null ) || empty( $payload['i'] ) || empty( $payload['t'] ) || empty( $payload['c'] ) ) {
			return '';
		}

		$iv         = base64_decode( $payload['i'], true );
		$tag        = base64_decode( $payload['t'], true );
		$ciphertext = base64_decode( $payload['c'], true );
		if ( false === $iv || false === $tag || false === $ciphertext || 12 !== strlen( $iv ) || 16 !== strlen( $tag ) ) {
			return '';
		}

		$plaintext = openssl_decrypt( $ciphertext, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $plaintext ? '' : $plaintext;
	}

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|shongshoy-insights', true );
	}
}
