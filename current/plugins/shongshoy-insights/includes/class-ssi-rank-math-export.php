<?php
/** Decode Rank Math's redirect source arrays without PHP object deserialization. */
defined( 'ABSPATH' ) || exit;

final class SSI_Rank_Math_Export {
	public static function sources( $serialized ) {
		if ( is_array( $serialized ) ) {
			$decoded = $serialized;
		} elseif ( is_string( $serialized ) && strlen( $serialized ) <= 32768 ) {
			$offset = 0;
			$decoded = self::value( $serialized, $offset, 0 );
			if ( $offset !== strlen( $serialized ) ) {
				return null;
			}
		} else {
			return null;
		}
		if ( ! is_array( $decoded ) || count( $decoded ) > 100 ) {
			return null;
		}
		foreach ( $decoded as $source ) {
			if ( ! is_array( $source ) || ! is_string( $source['pattern'] ?? null ) || ! is_string( $source['comparison'] ?? null ) ) {
				return null;
			}
		}
		return $decoded;
	}

	private static function value( $text, &$offset, $depth ) {
		if ( $depth > 4 || ! preg_match( '/\G([ais]):([0-9]{1,6})([;:])/', $text, $match, 0, $offset ) ) {
			return null;
		}
		$offset += strlen( $match[0] );
		$length = (int) $match[2];
		if ( 'i' === $match[1] && ';' === $match[3] ) {
			return $length;
		}
		if ( ':' !== $match[3] ) {
			return null;
		}
		if ( 's' === $match[1] && $length <= 4096 && '"' === ( $text[ $offset ] ?? '' )
			&& '";' === substr( $text, $offset + $length + 1, 2 ) ) {
			$value = substr( $text, $offset + 1, $length );
			$offset += $length + 3;
			return $value;
		}
		if ( 'a' !== $match[1] || $length > 100 || '{' !== ( $text[ $offset++ ] ?? '' ) ) {
			return null;
		}
		$values = array();
		for ( $i = 0; $i < $length; ++$i ) {
			$key = self::value( $text, $offset, $depth + 1 );
			$value = self::value( $text, $offset, $depth + 1 );
			if ( null === $value || ( ! is_string( $key ) && ! is_int( $key ) ) || array_key_exists( $key, $values ) ) {
				return null;
			}
			$values[ $key ] = $value;
		}
		return '}' === ( $text[ $offset++ ] ?? '' ) ? $values : null;
	}

	public static function parse( array $rows ) {
		$rules = array();
		$skipped = 0;
		$errors = array();
		foreach ( array_values( $rows ) as $index => $row ) {
			$sources = is_array( $row ) ? self::sources( $row['sources'] ?? null ) : null;
			if ( ! $sources ) {
				++$skipped;
				$errors[] = sprintf( 'Rank Math row %d has an invalid source array.', $index + 1 );
				continue;
			}
			foreach ( $sources as $source ) {
				if ( 'exact' !== $source['comparison'] || ! empty( $source['ignore'] ) ) {
					++$skipped;
					$errors[] = sprintf( 'Rank Math row %d needs individual review for its matching mode.', $index + 1 );
					continue;
				}
				$rules[] = array(
					'source_path' => $source['pattern'],
					'destination_url' => $row['url_to'] ?? '',
					'status_code' => $row['header_code'] ?? 301,
					'enabled' => 'active' === ( $row['status'] ?? '' ),
					'external_id' => is_scalar( $row['id'] ?? null ) ? (string) $row['id'] : '',
					'source_line' => $index + 1,
					'import_source' => 'rank_math',
				);
			}
		}
		return array( 'rules' => $rules, 'skipped' => $skipped, 'errors' => array_slice( $errors, 0, 40 ) );
	}
}
