<?php
/** Path normalization and bounded matching for administrator-authored rules. */
defined( 'ABSPATH' ) || exit;

final class SSI_Redirect_Path {
	/** Decode UTF-8 and unreserved bytes once. Encoded separators stay encoded. */
	public static function normalize( $path ) {
		if ( ! is_string( $path ) || '' === $path || strlen( $path ) > 4096
			|| str_contains( $path, chr( 92 ) ) || preg_match( '/[\x00-\x1f\x7f]|%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $path ) ) {
			return '';
		}
		$path = preg_replace_callback( '/%[0-9a-fA-F]{2}|%/', static function ( $match ) {
			if ( '%' === $match[0] ) {
				return '%25';
			}
			$byte = chr( hexdec( substr( $match[0], 1 ) ) );
			return ord( $byte ) >= 128 || preg_match( '/[a-zA-Z0-9._~-]/D', $byte ) ? $byte : strtoupper( $match[0] );
		}, $path );
		$path = '/' . ltrim( $path, '/' );
		if ( strlen( $path ) > 2048 || ! preg_match( '//u', $path ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', $path ) ) {
			return '';
		}
		return rtrim( $path, '/' ) ?: '/';
	}

	/** Extract raw path bytes, including UTF-8 bytes PHP's URL parser can replace. */
	public static function extract_path( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = preg_replace( '~^https?://[^/?#]*~i', '', $value );
		return substr( $value, 0, strcspn( $value, '?#' ) ) ?: '/';
	}

	public static function request_path( $uri ) {
		if ( ! is_string( $uri ) || ! str_starts_with( $uri, '/' ) || str_starts_with( $uri, '//' ) || str_contains( $uri, '#' ) ) {
			return '';
		}
		return self::normalize( explode( '?', $uri, 2 )[0] );
	}

	public static function scope( $path ) {
		return explode( '/', ltrim( $path, '/' ), 2 )[0];
	}

	public static function regex_scope( $pattern ) {
		if ( ! is_string( $pattern ) || strlen( $pattern ) > 220 || preg_match( '/[\x00-\x1f\x7f~|]/', $pattern ) || str_contains( $pattern, '(?' ) || str_contains( $pattern, '(*' )
			|| ! preg_match( '~^\^/([\p{L}\p{M}\p{N}_-]{1,60})/[^\r\n]+\$$~uD', $pattern, $parts ) ) {
			return '';
		}
		$expression = self::expression( $pattern );
		return false === @preg_match( $expression, '' ) ? '' : $parts[1];
	}

	private static function expression( $pattern ) {
		return '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=64)' . $pattern . '~uD';
	}

	public static function matches( array $rule, $path ) {
		if ( 'prefix' === $rule['match_type'] ) {
			return $path === $rule['source_path'] || str_starts_with( $path, $rule['source_path'] . '/' );
		}
		if ( 'regex' !== $rule['match_type'] || strlen( $path ) > 1024 ) {
			return false;
		}
		return 1 === @preg_match( self::expression( $rule['source_path'] ), $path );
	}

	/** Encode a normalized path without altering its already encoded reserved bytes. */
	public static function url_path( $path ) {
		return preg_replace_callback( '~%[0-9A-F]{2}|[^A-Za-z0-9/._\~-]~', static function ( $match ) {
			return str_starts_with( $match[0], '%' ) ? $match[0] : rawurlencode( $match[0] );
		}, $path );
	}
}
