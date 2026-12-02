<?php
/**
 * Shared deterministic helpers.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Utils {
	public static function post_id_for_url( $url ) {
		static $cache = array();
		$url = (string) $url;
		if ( ! array_key_exists( $url, $cache ) ) {
			if ( count( $cache ) >= 5000 ) { $cache = array(); }
			$cache[ $url ] = absint( url_to_postid( $url ) );
		}
		return $cache[ $url ];
	}

	public static function hash( $value ) {
		return hash( 'sha256', (string) $value );
	}

	public static function lower( $value ) {
		$value = (string) $value;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	public static function normalize_path( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '/';
		}

		// parse_url() can replace raw UTF-8 continuation bytes that resemble controls.
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value ) ) {
			$path = preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $value, 1 );
		} elseif ( str_starts_with( $value, '//' ) ) {
			$path = preg_replace( '#^//[^/]*#', '', $value, 1 );
		} else {
			$path = $value;
		}
		$path = substr( $path, 0, strcspn( $path, '?#' ) );
		$path = '/' . ltrim( rawurldecode( $path ), '/' );
		$path = preg_replace( '/[\x00-\x1F\x7F]/', '', $path );
		$path = preg_replace( '#/+#', '/', $path );

		return '/' === $path ? '/' : untrailingslashit( $path );
	}

	public static function raw_request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		return self::normalize_path( $uri );
	}

	public static function analytics_request_path() {
		return self::redact_normalized_path( self::raw_request_path() );
	}

	public static function request_path() {
		return self::analytics_request_path();
	}

	public static function not_found_request_path() {
		$path = self::analytics_request_path();
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$query = wp_parse_url( $uri, PHP_URL_QUERY );
		$args = array();
		if ( is_string( $query ) ) { parse_str( $query, $args ); }
		$identifiers = array();
		if ( isset( $args['rest_route'] ) && is_string( $args['rest_route'] ) && str_starts_with( $args['rest_route'], '/' ) ) {
			$identifiers['rest_route'] = self::redact_path( $args['rest_route'] );
		}
		// Keep only public WordPress object IDs, never arbitrary query values or tokens.
		foreach ( array( 'p', 'page_id', 'attachment_id' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && preg_match( '/\A[0-9]{1,20}\z/', $args[ $key ] ) ) {
				$identifiers[ $key ] = $args[ $key ];
			}
		}
		return $path . ( $identifiers ? '?' . http_build_query( $identifiers, '', '&', PHP_QUERY_RFC3986 ) : '' );
	}

	public static function redact_path( $path ) {
		return self::redact_normalized_path( self::normalize_path( $path ) );
	}

	private static function redact_normalized_path( $path ) {
		$path = preg_replace( '#/(reset-password|password-reset|verify-email|auth-token)/[^/]+#i', '/$1/[redacted-token]', $path );
		$path = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $path );
		return preg_replace_callback( '#/([A-Za-z0-9_\-=]{24,})(?=/|$)#', static function ( $match ) {
			$segment = $match[1];
			if ( preg_match( '/\A[a-z]+(?:-[a-z0-9]+)+\z/', $segment ) ) { return $match[0]; }
			$opaque = preg_match( '/\A[a-f0-9]{32,}\z/i', $segment ) || preg_match( '/[A-Z0-9_=]/', $segment ) || strlen( $segment ) >= 32;
			return $opaque ? '/[redacted-token]' : $match[0];
		}, $path );
	}

	public static function days_ago( $days, $date = null ) {
		$day = null === $date ? new DateTimeImmutable( 'today', wp_timezone() ) : DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( ! $day ) { return ''; }
		return $day->modify( '-' . max( 0, (int) $days ) . ' days' )->format( 'Y-m-d' );
	}

	public static function analytics_url( $url ) {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$port   = wp_parse_url( $url, PHP_URL_PORT );
		if ( ! $scheme || ! $host ) {
			return '';
		}
		return esc_url_raw( $scheme . '://' . $host . ( $port ? ':' . absint( $port ) : '' ) . self::redact_path( $url ) );
	}

	public static function is_bot_probe_path( $path ) {
		$path = self::lower( self::normalize_path( $path ) );
		return 1 === preg_match( '#(?:^|/)(?:\.env(?:\.[^/]*)?|\.git|wp-config\.php(?:\.[^/]*)?|phpmyadmin|cgi-bin|xmlrpc\.php|actuator|server-status)(?:/|$)|(?:^|/)vendor/phpunit(?:/|$)#', $path );
	}

	public static function privacy_safe_query( $value ) {
		$value = sanitize_text_field( (string) $value );
		$value = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $value );
		$value = preg_replace( '/(?<!\d)\+?\d[\d\s().\-]{7,}\d(?!\d)/', '[redacted-number]', $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, 160, 'UTF-8' );
		}
		return substr( $value, 0, 160 );
	}

	public static function safe_referrer() {
		if ( empty( $_SERVER['HTTP_REFERER'] ) ) {
			return '';
		}

		if ( ! is_string( $_SERVER['HTTP_REFERER'] ) || strlen( $_SERVER['HTTP_REFERER'] ) > 2048 ) {
			return '';
		}
		$referrer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ), array( 'http', 'https' ) );
		$host     = wp_parse_url( $referrer, PHP_URL_HOST );
		$path     = wp_parse_url( $referrer, PHP_URL_PATH );
		if ( ! $host ) {
			return '';
		}

		$value = strtolower( (string) $host ) . self::redact_path( $path ?: '/' );
		return preg_match( '//u', $value ) ? $value : '';
	}

	public static function language() {
		if ( function_exists( 'pll_current_language' ) ) {
			$language = pll_current_language( 'slug' );
			if ( is_string( $language ) && '' !== $language ) {
				return sanitize_key( $language );
			}
		}

		$locale = determine_locale();
		return sanitize_key( strtolower( strtok( $locale, '_-' ) ?: 'default' ) );
	}

	public static function post_language( $post_id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$language = pll_get_post_language( $post_id, 'slug' );
			if ( is_string( $language ) && '' !== $language ) {
				return sanitize_key( $language );
			}
		}
		return 'default';
	}

	public static function allowed_status_code( $code ) {
		$code = absint( $code );
		return in_array( $code, array( 301, 302, 307, 308, 410, 451 ), true ) ? $code : 301;
	}

	public static function http_state( $code, $error = '' ) {
		$code = absint( $code );
		if ( '' !== $error ) {
			return 'error';
		}
		if ( $code >= 200 && $code < 300 ) {
			return 'ok';
		}
		if ( $code >= 300 && $code < 400 ) {
			return 'redirect';
		}
		if ( in_array( $code, array( 401, 403, 405, 429 ), true ) ) {
			return 'restricted';
		}
		if ( $code >= 400 ) {
			return 'broken';
		}
		return 'unknown';
	}

	public static function bounded_int( $value, $min, $max, $fallback ) {
		$value = is_numeric( $value ) ? (int) $value : (int) $fallback;
		return max( (int) $min, min( (int) $max, $value ) );
	}
}
