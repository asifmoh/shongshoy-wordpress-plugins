<?php
/** Reads versioned R2 datasets without loading the complete legacy objects. */

trait Shongshoy_Reference_Library_Indexed_Data {
	private $indexed_objects = array();

	public function sanitize_data_prefix( $value ) {
		$value = is_string( $value ) ? trim( $value, " /\t\r\n" ) : '';
		return 'off' === $value || preg_match( '#^virtual-library/v[1-9][0-9]{0,8}$#D', $value ) ? $value : 'virtual-library/v1';
	}

	private function indexed_prefix() {
		return $this->sanitize_data_prefix( get_option( self::OPTION_DATA_PREFIX, 'virtual-library/v1' ) );
	}

	private function indexed_object( $key, $descriptor = array(), $record_field = '' ) {
		$prefix = $this->indexed_prefix();
		if ( 'off' === $prefix || ! is_string( $key ) || 0 !== strpos( $key, $prefix . '/' )
			|| ! preg_match( '#^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_.%-]+)+\.(?:json|jsonl)$#D', $key )
			|| preg_match( '#(?:^|/)\.{1,2}/|%(?:2f|5c|2e)#i', $key ) ) {
			return false;
		}

		$sha = $descriptor['sha256'] ?? '';
		$bytes = $descriptor['bytes'] ?? 0;
		if ( $descriptor && ( ! is_string( $sha ) || ! preg_match( '/^[a-f0-9]{64}$/D', $sha ) || ! is_int( $bytes ) || $bytes < 1 || $bytes > 1024 * 1024 ) ) {
			return false;
		}

		$url = $this->get_islam_base_url() . '/' . $key;
		$cache_key = 'ss_reference_index_' . md5( $url . '|' . $sha . '|' . $record_field );
		if ( array_key_exists( $cache_key, $this->indexed_objects ) ) {
			return $this->indexed_objects[ $cache_key ];
		}

		$data = $this->get_cached_value( $cache_key );
		if ( false === $data ) {
			$remote = $this->fetch_remote_body(
				$url, array( 'timeout' => 4, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json,application/x-ndjson' ) ),
				$bytes ?: 256 * 1024
			);
			$data = array();
			$valid = ! is_wp_error( $remote ) && 200 === (int) $remote['code'];
			if ( $valid && $sha ) {
				$valid = $bytes === strlen( $remote['body'] ) && hash_equals( $sha, hash( 'sha256', $remote['body'] ) );
			}
			if ( $valid && $record_field ) {
				$data = $this->decode_indexed_records( $remote['body'], $record_field, $descriptor );
				$valid = is_array( $data );
			} elseif ( $valid ) {
				$data = json_decode( $remote['body'], true, 64 );
				$valid = is_array( $data );
			}
			$this->set_cached_value( $cache_key, $valid ? $data : 'unavailable', $valid ? HOUR_IN_SECONDS * $this->get_cache_hours() : 120 );
		} else {
			$valid = is_array( $data );
		}

		if ( count( $this->indexed_objects ) >= 24 ) {
			array_shift( $this->indexed_objects );
		}
		$this->indexed_objects[ $cache_key ] = $valid ? $data : false;
		return $this->indexed_objects[ $cache_key ];
	}

	private function decode_indexed_records( $text, $field, $descriptor ) {
		$records = array();
		$count = 0;
		foreach ( $this->iterate_jsonl_lines( $text ) as $line ) {
			$row = json_decode( $line, true, 64 );
			$number = $row[ $field ] ?? null;
			if ( ! is_int( $number ) || $number < $descriptor['first'] || $number > $descriptor['last'] ) {
				return false;
			}
			$records[ $number ][] = $row;
			$count++;
		}
		return $count === $descriptor['records'] ? $records : false;
	}

	private function indexed_descriptor( $descriptor, $record_field = '' ) {
		return is_array( $descriptor ) && isset( $descriptor['key'], $descriptor['sha256'], $descriptor['bytes'] )
			? $this->indexed_object( $descriptor['key'], $descriptor, $record_field )
			: false;
	}

	private function indexed_manifest( $dataset, $type ) {
		$catalog = $this->indexed_object( $this->indexed_prefix() . '/catalog.json' );
		if ( 1 !== ( $catalog['schema'] ?? null ) ) {
			return false;
		}
		$data = $this->indexed_descriptor( $catalog['datasets'][ $dataset ] ?? null );
		return 1 === ( $data['schema'] ?? null ) && $type === ( $data['type'] ?? null ) ? $data : false;
	}

	private function indexed_ayah_reference( $source_key, $verse ) {
		list( $surah, $ayah ) = array_map( 'intval', explode( ':', $verse ) );
		if ( preg_match( '#^quran/([a-z0-9-]+)\.json$#D', $source_key, $parts ) ) {
			$manifest = $this->indexed_manifest( 'quran/' . $parts[1], 'ayah-map' );
			if ( array( $source_key ) !== ( $manifest['source_keys'] ?? null ) ) {
				return false;
			}
			return $this->indexed_descriptor( $manifest['surahs'][ $surah ] ?? null );
		}
		if ( preg_match( '#^tafsir/(kathir|zakaria)/[0-9]+\.json$#D', $source_key, $parts ) ) {
			$manifest = $this->indexed_manifest( 'tafsir/' . $parts[1] . '/' . $surah, 'json-range' );
			if ( array( $source_key ) !== ( $manifest['source_keys'] ?? null ) ) {
				return false;
			}
			foreach ( $manifest['chunks'] as $chunk ) {
				if ( $ayah >= $chunk['first'] && $ayah <= $chunk['last'] ) {
					return $this->indexed_descriptor( $chunk );
				}
			}
		}
		return false;
	}

	private function indexed_tafsir_map( $dataset, $configured_url, $default_url, $key ) {
		if ( $configured_url !== $default_url ) {
			return false;
		}
		$surah = (int) explode( ':', $key )[0];
		$manifest = $this->indexed_manifest( 'maps/' . $dataset, 'ayah-map' );
		if ( ! $manifest ) {
			return false;
		}
		return isset( $manifest['surahs'][ $surah ] ) ? $this->indexed_descriptor( $manifest['surahs'][ $surah ] ) : array();
	}

	private function indexed_records( $dataset, $field, $start, $end, $legacy_key = '' ) {
		$manifest = $this->indexed_manifest( $dataset, 'jsonl-range' );
		if ( $field !== ( $manifest['index'] ?? '' ) || ( $legacy_key && ! in_array( $legacy_key, $manifest['source_keys'] ?? array(), true ) ) ) {
			return false;
		}

		$matched = 0;
		$rows = array();
		foreach ( $manifest['chunks'] as $chunk ) {
			if ( ! is_int( $chunk['first'] ?? null ) || ! is_int( $chunk['last'] ?? null ) || ! is_int( $chunk['records'] ?? null ) ) {
				return false;
			}
			if ( $start > $chunk['last'] || $end < $chunk['first'] ) {
				continue;
			}
			if ( ++$matched > 24 ) {
				return false;
			}
			$records = $this->indexed_descriptor( $chunk, $field );
			if ( false === $records ) {
				return false;
			}
			foreach ( $records as $number => $group ) {
				if ( $number >= $start && $number <= $end ) {
					foreach ( $group as $row ) {
						$rows[] = $row;
					}
				}
			}
		}
		return $rows;
	}
}
