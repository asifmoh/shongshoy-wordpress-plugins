<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Quran_Data {

	private function get_translation_items( $key ) {
		$items = array();
		foreach ( $this->get_quran_translation_sources() as $source ) {
			$file = $this->resolve_source_file( $source['file'], $key );
			$map  = $this->indexed_ayah_reference( $file, $key );
			if ( false === $map ) {
				$map = $this->get_islam_json( $file );
			}
			$text = $this->extract_translation_text( $map, $key );
			if ( $text ) {
				$items[] = array_merge( $source, array( 'text' => $text ) );
			}
		}
		return $items;
	}


	private function get_tafsir_items( $key ) {
		$items = array();
		foreach ( $this->get_ayah_tafsir_sources() as $source ) {
			$reference = $this->resolve_tafsir_reference( $source, $key );
			$text = $reference['text'] ?? '';
			if ( $text ) {
				$items[] = array_merge( $source, array( 'text' => $text ) );
			}
		}
		$qurtubi = $this->get_qurtubi_tafsir_item_for_ayah( $key );
		if ( ! empty( $qurtubi['text'] ) || ! empty( $qurtubi['links'] ) ) {
			$items[] = $qurtubi;
		}
		$manthur = $this->get_manthur_tafsir_item_for_ayah( $key );
		if ( ! empty( $manthur['text'] ) || ! empty( $manthur['links'] ) ) {
			$items[] = $manthur;
		}
		return $items;
	}


	private function get_first_translation_text( $key ) {
		$items = $this->get_translation_items( $key );
		return ! empty( $items[0]['text'] ) ? $items[0]['text'] : '';
	}


	private function get_preview_translation_text( $key ) {
		foreach ( $this->get_quran_translation_sources() as $source ) {
			if ( 'bn' !== $this->value( $source, 'language', '' ) ) {
				continue;
			}

			$file = $this->resolve_source_file( $source['file'], $key );
			$map  = $this->indexed_ayah_reference( $file, $key );
			if ( false === $map ) {
				$map = $this->get_islam_json( $file );
			}
			$text = $this->extract_translation_text( $map, $key );
			if ( $text ) {
				return $text;
			}
		}

		return '';
	}


	private function resolve_source_file( $file, $key ) {
		$parts = explode( ':', (string) $key );
		$surah = ! empty( $parts[0] ) ? absint( $parts[0] ) : 0;
		$ayah  = ! empty( $parts[1] ) ? absint( $parts[1] ) : 0;

		return str_replace(
			array( '{surah}', '{chapter}', '{ayah}', '{verse}' ),
			array( $surah, $surah, $ayah, $ayah ),
			(string) $file
		);
	}


	private function filter_translation_items_by_language( $items, $language ) {
		return array_values(
			array_filter(
				(array) $items,
				function ( $item ) use ( $language ) {
					return $language === $this->value( $item, 'language', '' );
				}
			)
		);
	}


	private function extract_translation_text( $data, $key ) {
		return $this->extract_reference_text( $data, $key, false );
	}


	private function extract_reference_text( $data, $key, $preserve_html = false ) {
		if ( ! is_array( $data ) ) {
			return '';
		}

		if ( array_key_exists( $key, $data ) ) {
			return $this->normalize_reference_value( $data[ $key ], $preserve_html );
		}

		$key_parts = explode( ':', (string) $key );
		$ayah_key  = ! empty( $key_parts[1] ) ? (string) absint( $key_parts[1] ) : '';
		if ( $ayah_key && array_key_exists( $ayah_key, $data ) ) {
			return $this->normalize_reference_value( $data[ $ayah_key ], $preserve_html );
		}

		$word_by_word = $this->extract_word_by_word_text( $data, $key, $preserve_html );
		if ( $word_by_word ) {
			return $word_by_word;
		}

		foreach ( array( 'translations', 'verses', 'items', 'data' ) as $list_key ) {
			if ( empty( $data[ $list_key ] ) || ! is_array( $data[ $list_key ] ) ) {
				continue;
			}

			foreach ( $data[ $list_key ] as $item ) {
				if ( $this->translation_item_key( $item ) === $key ) {
					return $this->normalize_reference_value( $item, $preserve_html );
				}
			}
		}

		return '';
	}


	private function extract_word_by_word_text( $data, $key, $preserve_html = false ) {
		$prefix = $key . ':';
		$words  = array();

		foreach ( $data as $item_key => $value ) {
			if ( ! is_string( $item_key ) || 0 !== strpos( $item_key, $prefix ) ) {
				continue;
			}

			$position = absint( substr( $item_key, strlen( $prefix ) ) );
			if ( ! $position ) {
				continue;
			}

			$word = $this->normalize_reference_value( $value, $preserve_html );
			if ( $word ) {
				$words[ $position ] = $word;
			}
		}

		if ( empty( $words ) ) {
			return '';
		}

		ksort( $words, SORT_NUMERIC );
		return preg_replace( '/\s+/', ' ', trim( implode( ' ', $words ) ) );
	}


	private function translation_item_key( $item ) {
		foreach ( array( 'verse_key', 'key', 'id' ) as $key ) {
			$value = $this->value( $item, $key, '' );
			if ( $value ) {
				return (string) $value;
			}
		}

		$surah = (int) $this->value( $item, 'surah', $this->value( $item, 'chapter', 0 ) );
		$ayah  = (int) $this->value( $item, 'ayah', $this->value( $item, 'verse', 0 ) );
		return $surah && $ayah ? $surah . ':' . $ayah : '';
	}


	private function normalize_reference_value( $value, $preserve_html = false ) {
		if ( is_string( $value ) ) {
			return $preserve_html ? trim( $value ) : trim( wp_strip_all_tags( $value ) );
		}

		if ( ! is_array( $value ) ) {
			return '';
		}

		foreach ( array( 't', 'text', 'translation', 'content', 'body', 'value' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_scalar( $value[ $key ] ) ) {
				return $preserve_html ? trim( (string) $value[ $key ] ) : trim( wp_strip_all_tags( (string) $value[ $key ] ) );
			}
		}

		return '';
	}


	private function get_islam_json( $path ) {
		return $this->get_remote_json( $this->get_islam_base_url() . '/' . ltrim( $path, '/' ), 'islam_' . $path );
	}


	private function get_quran_api_json( $path ) {
		return $this->get_remote_json( $this->get_quran_api_url() . '/' . ltrim( $path, '/' ), 'quran_api_' . $path );
	}


	private function get_remote_json( $url, $cache_key ) {
		$cache_key = 'ss_islam_' . md5( $url . '|' . $cache_key );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$remote = $this->fetch_remote_body( $url, array( 'timeout' => 12, 'redirection' => 2, 'headers' => array( 'Accept' => 'application/json' ) ), 32 * 1024 * 1024 );
		if ( is_wp_error( $remote ) ) {
			$this->set_cached_value( $cache_key, $remote, 15 * MINUTE_IN_SECONDS );
			return $remote;
		}

		if ( 200 !== (int) $remote['code'] ) {
			$error = new WP_Error( 'remote_not_found', sprintf( 'Reference data could not be loaded. HTTP %d.', (int) $remote['code'] ) );
			$this->set_cached_value( $cache_key, $error, 15 * MINUTE_IN_SECONDS );
			return $error;
		}

		$data = json_decode( $remote['body'], true );
		unset( $remote );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$error = new WP_Error( 'invalid_json', 'Reference data could not be parsed.' );
			$this->set_cached_value( $cache_key, $error, 15 * MINUTE_IN_SECONDS );
			return $error;
		}

		$this->set_cached_value( $cache_key, $data, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $data;
	}


	private function get_remote_text( $url, $cache_key ) {
		$cache_key = 'ss_islam_' . md5( $url . '|' . $cache_key );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$remote = $this->fetch_remote_body( $url, array( 'timeout' => 15, 'redirection' => 2, 'headers' => array( 'Accept' => 'application/x-ndjson,text/plain,*/*' ) ), 16 * 1024 * 1024 );
		if ( is_wp_error( $remote ) ) {
			$this->set_cached_value( $cache_key, $remote, 15 * MINUTE_IN_SECONDS );
			return $remote;
		}

		if ( 200 !== (int) $remote['code'] ) {
			$error = new WP_Error( 'remote_text_not_found', sprintf( 'Reference text could not be loaded. HTTP %d.', (int) $remote['code'] ) );
			$this->set_cached_value( $cache_key, $error, 15 * MINUTE_IN_SECONDS );
			return $error;
		}

		$body = $remote['body'];
		unset( $remote );
		$this->set_cached_value( $cache_key, $body, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $body;
	}


	/**
	 * Fetch a bounded remote body through WordPress' safe HTTP API.
	 * Streaming to a temporary file lets us reject oversized responses before
	 * loading them into PHP memory. Safe HTTP also validates redirects. The
	 * caller supplies a resource-appropriate upper bound because some maps and
	 * JSONL parts are legitimately larger than ordinary page payloads.
	 */
	private function fetch_remote_body( $url, $args, $max_bytes ) {
		$url = method_exists( $this, 'sanitize_remote_url' ) ? $this->sanitize_remote_url( $url ) : esc_url_raw( trim( (string) $url ) );
		if ( '' === $url || 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) || ( function_exists( 'wp_http_validate_url' ) && false === wp_http_validate_url( $url ) ) ) {
			return new WP_Error( 'invalid_remote_url', 'Reference data URL is not allowed.' );
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$temporary_file = wp_tempnam( 'shongshoy-virtual-library' );
		if ( ! $temporary_file ) {
			return new WP_Error( 'remote_temp_unavailable', 'Reference data could not be safely downloaded.' );
		}

		$args['stream']   = true;
		$args['filename'] = $temporary_file;
		$args['limit_response_size'] = (int) $max_bytes + 1;
		$response = wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			if ( file_exists( $temporary_file ) ) {
				wp_delete_file( $temporary_file );
			}
			return $response;
		}

		$size = file_exists( $temporary_file ) ? filesize( $temporary_file ) : false;
		if ( false === $size || $size > (int) $max_bytes ) {
			if ( file_exists( $temporary_file ) ) {
				wp_delete_file( $temporary_file );
			}
			return new WP_Error( 'remote_response_too_large', 'Reference data response is too large.' );
		}

		$body = file_get_contents( $temporary_file );
		if ( file_exists( $temporary_file ) ) {
			wp_delete_file( $temporary_file );
		}
		if ( ! is_string( $body ) ) {
			return new WP_Error( 'invalid_remote_body', 'Reference data response is invalid.' );
		}

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => $body,
		);
	}


	private function get_quran_chapters() {
		$data = $this->get_quran_api_json( 'chapters?language=en' );
		return is_array( $data ) && ! empty( $data['chapters'] ) ? $data['chapters'] : array();
	}


	private function get_quran_chapter( $surah ) {
		foreach ( $this->get_quran_chapters() as $chapter ) {
			if ( (int) $this->value( $chapter, 'id', 0 ) === (int) $surah ) {
				return $chapter;
			}
		}
		return array();
	}


	private function is_valid_quran_ayah( $surah, $ayah ) {
		return $ayah >= 1 && $ayah <= $this->get_quran_chapter_verse_count( $surah );
	}


	private function get_quran_chapter_verse_count( $surah ) {
		$counts = array(
			1 => 7, 2 => 286, 3 => 200, 4 => 176, 5 => 120, 6 => 165, 7 => 206, 8 => 75, 9 => 129, 10 => 109,
			11 => 123, 12 => 111, 13 => 43, 14 => 52, 15 => 99, 16 => 128, 17 => 111, 18 => 110, 19 => 98, 20 => 135,
			21 => 112, 22 => 78, 23 => 118, 24 => 64, 25 => 77, 26 => 227, 27 => 93, 28 => 88, 29 => 69, 30 => 60,
			31 => 34, 32 => 30, 33 => 73, 34 => 54, 35 => 45, 36 => 83, 37 => 182, 38 => 88, 39 => 75, 40 => 85,
			41 => 54, 42 => 53, 43 => 89, 44 => 59, 45 => 37, 46 => 35, 47 => 38, 48 => 29, 49 => 18, 50 => 45,
			51 => 60, 52 => 49, 53 => 62, 54 => 55, 55 => 78, 56 => 96, 57 => 29, 58 => 22, 59 => 24, 60 => 13,
			61 => 14, 62 => 11, 63 => 11, 64 => 18, 65 => 12, 66 => 12, 67 => 30, 68 => 52, 69 => 52, 70 => 44,
			71 => 28, 72 => 28, 73 => 20, 74 => 56, 75 => 40, 76 => 31, 77 => 50, 78 => 40, 79 => 46, 80 => 42,
			81 => 29, 82 => 19, 83 => 36, 84 => 25, 85 => 22, 86 => 17, 87 => 19, 88 => 26, 89 => 30, 90 => 20,
			91 => 15, 92 => 21, 93 => 11, 94 => 8, 95 => 8, 96 => 19, 97 => 5, 98 => 8, 99 => 8, 100 => 11,
			101 => 11, 102 => 8, 103 => 3, 104 => 9, 105 => 5, 106 => 4, 107 => 7, 108 => 3, 109 => 6, 110 => 3,
			111 => 5, 112 => 4, 113 => 5, 114 => 6,
		);

		return isset( $counts[ $surah ] ) ? $counts[ $surah ] : 0;
	}

}
