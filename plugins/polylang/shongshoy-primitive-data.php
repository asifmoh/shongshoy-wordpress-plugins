<?php
/** Reads primitive values from established WordPress serialization. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Language_Primitive_Data {
	public static function decode( $value, $max_bytes = 65536 ) {
		if ( ! is_string( $value ) || strlen( $value ) > $max_bytes ) {
			return null;
		}
		if ( ! is_serialized( $value ) ) {
			return preg_match( '/^[OCRrE]:[0-9]+[:;]/', ltrim( $value ) ) ? null : $value;
		}
		$value = trim( $value );
		$offset = 0;
		$remaining = 1024;
		try {
			$result = self::read_value( $value, $offset, $remaining, 0 );
			return strlen( $value ) === $offset ? $result : null;
		} catch ( UnexpectedValueException $error ) {
			return null;
		}
	}

	private static function read_value( $input, &$offset, &$remaining, $depth ) {
		if ( --$remaining < 0 || $depth > 8 || $offset >= strlen( $input ) ) {
			throw new UnexpectedValueException();
		}
		if ( 'N;' === substr( $input, $offset, 2 ) ) {
			$offset += 2;
			return null;
		}
		if ( preg_match( '/\G([bid]):([^\s;]{1,30});/', $input, $token, 0, $offset ) ) {
			$offset += strlen( $token[0] );
			if ( 'b' === $token[1] && in_array( $token[2], array( '0', '1' ), true ) ) {
				return '1' === $token[2];
			}
			if ( 'i' === $token[1] && false !== filter_var( $token[2], FILTER_VALIDATE_INT ) ) {
				return (int) $token[2];
			}
			if ( 'd' === $token[1] && is_numeric( $token[2] ) && is_finite( (float) $token[2] ) ) {
				return (float) $token[2];
			}
			throw new UnexpectedValueException();
		}
		if ( preg_match( '/\Gs:(\d{1,5}):"/', $input, $token, 0, $offset ) ) {
			$start = $offset + strlen( $token[0] );
			$length = (int) $token[1];
			$offset = $start + $length + 2;
			if ( '";' !== substr( $input, $start + $length, 2 ) ) {
				throw new UnexpectedValueException();
			}
			return substr( $input, $start, $length );
		}
		if ( ! preg_match( '/\Ga:(\d{1,4}):\{/', $input, $token, 0, $offset ) || (int) $token[1] * 2 > $remaining ) {
			throw new UnexpectedValueException();
		}
		$offset += strlen( $token[0] );
		$result = array();
		for ( $index = 0; $index < (int) $token[1]; $index++ ) {
			$key = self::read_value( $input, $offset, $remaining, $depth + 1 );
			if ( ( ! is_string( $key ) && ! is_int( $key ) ) || array_key_exists( $key, $result ) ) {
				throw new UnexpectedValueException();
			}
			$result[ $key ] = self::read_value( $input, $offset, $remaining, $depth + 1 );
		}
		if ( '}' !== ( $input[ $offset ] ?? '' ) ) {
			throw new UnexpectedValueException();
		}
		$offset++;
		return $result;
	}
}
