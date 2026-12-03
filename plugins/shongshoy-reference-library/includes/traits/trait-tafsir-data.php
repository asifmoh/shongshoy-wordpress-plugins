<?php
/**
 * Page-based Tafsir sources. Remote files are fetched one page at a time and
 * cached, so a large corpus never becomes a WordPress database import.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Tafsir_Data {

	/**
	 * The two per-ayah tafsir feeds are also exposed as browsable, first-class
	 * tafsir books. Their data remains remote and is cached through the existing
	 * Islam JSON transport; nothing is imported into the WordPress database.
	 */
	private function get_dedicated_tafsir_source( $public_slug = '' ) {
		$public_slug = sanitize_key( $public_slug );
		$map = array(
			'ibn-kathir'       => 'bn-tafsir-ibn-kathir',
			'abu-bakr-zakaria' => 'bn-tafsir-abu-bakr-zakaria',
		);

		$source_slug = isset( $map[ $public_slug ] ) ? $map[ $public_slug ] : $public_slug;
		foreach ( $this->get_ayah_tafsir_sources() as $source ) {
			if ( $source_slug !== sanitize_key( $this->value( $source, 'slug', '' ) ) ) {
				continue;
			}

			$source['public_slug'] = $public_slug && isset( $map[ $public_slug ] ) ? $public_slug : ( 'bn-tafsir-ibn-kathir' === $source_slug ? 'ibn-kathir' : 'abu-bakr-zakaria' );
			$source['description'] = 'কোরআনের আয়াতভিত্তিক বাংলা তাফসীর সূরা অনুযায়ী পড়ুন।';
			return $source;
		}

		return array();
	}

	private function get_dedicated_tafsir_sources() {
		$sources = array();
		foreach ( array( 'ibn-kathir', 'abu-bakr-zakaria' ) as $slug ) {
			$source = $this->get_dedicated_tafsir_source( $slug );
			if ( ! empty( $source ) ) {
				$sources[] = $source;
			}
		}
		return $sources;
	}

	private function get_dedicated_tafsir_book_url( $slug ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . sanitize_key( $slug ) . '/' );
	}

	private function get_dedicated_tafsir_surah_url( $slug, $surah ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . sanitize_key( $slug ) . '/' . absint( $surah ) . '/' );
	}

	/**
	 * Ibn Kathir and Zakaria use a bare verse key to point to a shared commentary.
	 */
	private function resolve_tafsir_reference( $source, $key, $surah_map = null ) {
		$surah = (int) explode( ':', $key )[0];
		$allow_alias = in_array( $source['slug'], array( 'bn-tafsir-ibn-kathir', 'bn-tafsir-abu-bakr-zakaria' ), true );
		$seen = array();
		while ( count( $seen ) < 8 && ! isset( $seen[ $key ] ) ) {
			$seen[ $key ] = true;
			$map = $surah_map;
			if ( null === $map ) {
				$file = $this->resolve_source_file( $source['file'], $key );
				$map = $this->indexed_ayah_reference( $file, $key );
				if ( false === $map ) {
					$map = $this->get_islam_json( $file );
				}
			}
			$text = $this->extract_reference_text( $map, $key, true );
			if ( '' === $text ) {
				return array();
			}
			if ( ! $allow_alias || ! preg_match( '/^([1-9][0-9]{0,2}):([1-9][0-9]{0,2})$/D', $text, $match ) ) {
				return array( 'key' => $key, 'text' => $text );
			}
			if ( (int) $match[1] !== $surah || ! $this->is_valid_quran_ayah( $surah, (int) $match[2] ) ) {
				return array();
			}
			$key = $text;
		}
		return array();
	}

	private function get_dedicated_tafsir_surah_rows( $source, $surah ) {
		$surah = absint( $surah );
		$count = $this->get_quran_chapter_verse_count( $surah );
		if ( ! $surah || ! $count || empty( $source['file'] ) ) {
			return array();
		}

		$map = $this->get_islam_json( $this->resolve_source_file( $source['file'], $surah . ':1' ) );
		if ( is_wp_error( $map ) || ! is_array( $map ) ) {
			return array();
		}

		$rows = array();
		for ( $ayah = 1; $ayah <= $count; $ayah++ ) {
			$key  = $surah . ':' . $ayah;
			$reference = $this->resolve_tafsir_reference( $source, $key, $map );
			if ( ! $reference ) {
				continue;
			}
			$shared = $reference['key'] !== $key;
			$rows[] = array(
				'ayah' => $ayah,
				'text' => $shared ? '' : $reference['text'],
				'shared_ayah' => $shared ? (int) explode( ':', $reference['key'] )[1] : 0,
			);
		}
		return $rows;
	}

	private function get_qurtubi_config() {
		$page_prefix = get_option( self::OPTION_QURTUBI_PAGE_PREFIX, self::DEFAULT_QURTUBI_PAGE_PREFIX );
		$summary_url = get_option( self::OPTION_QURTUBI_SUMMARY_URL, self::DEFAULT_QURTUBI_SUMMARY_URL );
		$volume_manifest_url = get_option( self::OPTION_QURTUBI_VOLUME_MANIFEST_URL, self::DEFAULT_QURTUBI_VOLUME_MANIFEST_URL );
		$ayah_map_url = get_option( self::OPTION_QURTUBI_AYAH_MAP_URL, self::DEFAULT_QURTUBI_AYAH_MAP_URL );
		$total_pages = absint( get_option( self::OPTION_QURTUBI_TOTAL_PAGES, self::DEFAULT_QURTUBI_TOTAL_PAGES ) );

		return array(
			'slug'                => 'qurtubi',
			'title_bn'            => 'তাফসীর আল-কুরতুবী',
			'title_en'            => 'Tafsir al-Qurtubi',
			'description'         => 'তাফসীর আল-কুরতুবীর আরবি মূল ও বাংলা অনুবাদ খণ্ড ও পৃষ্ঠা ধরে পড়ুন।',
			'base_url'            => $page_prefix ? $page_prefix : self::DEFAULT_QURTUBI_PAGE_PREFIX,
			'extension'           => '.json',
			'padding'             => 4,
			'first_page'          => 1,
			'last_page'           => $total_pages ? $total_pages : self::DEFAULT_QURTUBI_TOTAL_PAGES,
			'summary_url'         => $summary_url ? $summary_url : self::DEFAULT_QURTUBI_SUMMARY_URL,
			'volume_manifest_url' => $volume_manifest_url ? $volume_manifest_url : self::DEFAULT_QURTUBI_VOLUME_MANIFEST_URL,
			'ayah_map_url'        => $ayah_map_url ? $ayah_map_url : self::DEFAULT_QURTUBI_AYAH_MAP_URL,
		);
	}

	private function get_tafsir_page_range() {
		$start = absint( get_query_var( 'shongshoy_islam_range_start' ) );
		$end   = absint( get_query_var( 'shongshoy_islam_range_end' ) );
		$config = $this->get_qurtubi_config();
		$count    = $end - $start + 1;
		$is_final = $end === absint( $config['last_page'] );
		$volume = $this->get_qurtubi_volume();
		$volume_meta = $volume ? $this->get_qurtubi_volume_meta( $volume ) : array();
		$min_page = $volume_meta ? absint( $this->value( $volume_meta, 'printed_page_start', $volume_meta['first_page'] ) ) : absint( $config['first_page'] );
		$max_page = $volume_meta ? absint( $this->value( $volume_meta, 'printed_page_end', $volume_meta['last_page'] ) ) : absint( $config['last_page'] );
		$is_final = $end === $max_page;
		if ( ! $start || ! $end || $start > $end || $start < $min_page || $end > $max_page || ( 5 !== $count && ! ( $is_final && $count <= 5 ) ) ) {
			return array();
		}
		return array( 'start' => $start, 'end' => $end, 'volume' => $volume ? $volume : $this->get_qurtubi_volume_for_page( $start ) );
	}

	private function get_qurtubi_range_url( $start, $end ) {
		$volume = $this->get_qurtubi_volume_for_page( $start );
		return $volume ? $this->get_qurtubi_volume_range_url( $volume, $start, $end ) : $this->get_qurtubi_flat_range_url( $start, $end );
	}

	private function get_qurtubi_flat_range_url( $start, $end ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'qurtubi/' . absint( $start ) . '-' . absint( $end ) . '/' );
	}

	private function get_qurtubi_volume_range_url( $volume, $start, $end ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'qurtubi/vol-' . absint( $volume ) . '/' . absint( $start ) . '-' . absint( $end ) . '/' );
	}

	private function get_qurtubi_volume_url( $volume ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'qurtubi/vol-' . absint( $volume ) . '/' );
	}

	private function get_qurtubi_book_url() {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'qurtubi/' );
	}

	private function get_qurtubi_volume() {
		return absint( get_query_var( 'shongshoy_islam_qurtubi_volume' ) );
	}

	private function get_qurtubi_volume_manifest() {
		$config = $this->get_qurtubi_config();
		$data   = array();
		if ( ! empty( $config['volume_manifest_url'] ) ) {
			$remote = $this->get_remote_json_absolute( $config['volume_manifest_url'], 'qurtubi_volume_manifest' );
			if ( is_array( $remote ) ) {
				$data = $remote;
			}
		}
		if ( empty( $data ) ) {
			$path = SHONGSHOY_REFERENCE_LIBRARY_DIR . 'data/qurtubi-volume-manifest.json';
			if ( is_readable( $path ) ) {
				$local = json_decode( (string) file_get_contents( $path ), true );
				if ( is_array( $local ) ) {
					$data = $local;
				}
			}
		}
		return is_array( $data ) ? $data : array();
	}

	private function get_qurtubi_volumes() {
		$manifest = $this->get_qurtubi_volume_manifest();
		$volumes  = array();
		foreach ( (array) $this->value( $manifest, 'volumes', array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$volume = absint( $this->first_value( array( $row ), array( 'volume', 'vol', 'number', 'volume_number' ), 0 ) );
			$source_first = absint( $this->first_value( array( $row ), array( 'first_page', 'start_page', 'page_start', 'source_file_number_start', 'source_start', 'file_start', 'start', 'from' ), 0 ) );
			$source_last  = absint( $this->first_value( array( $row ), array( 'last_page', 'end_page', 'page_end', 'source_file_number_end', 'source_end', 'file_end', 'end', 'to' ), 0 ) );
			$printed_first = absint( $this->first_value( array( $row ), array( 'printed_page_start', 'printed_start', 'display_page_start' ), $source_first ) );
			$printed_last  = absint( $this->first_value( array( $row ), array( 'printed_page_end', 'printed_end', 'display_page_end' ), $source_last ) );
			if ( ! $volume || ! $source_first || ! $source_last || $source_first > $source_last ) {
				continue;
			}
			if ( ! $printed_first || ! $printed_last || $printed_first > $printed_last ) {
				$printed_first = $source_first;
				$printed_last  = $source_last;
			}
			$volumes[ $volume ] = array(
				'volume'         => $volume,
				'short_title_bn' => sanitize_text_field( $this->first_value( array( $row ), array( 'short_title_bn', 'short_title', 'label_bn' ), 'খণ্ড ' . $this->bn_number( $volume ) ) ),
				'title_bn'       => sanitize_text_field( $this->first_value( array( $row ), array( 'title_bn', 'title' ), 'তাফসীর আল-কুরতুবী: খণ্ড ' . $this->bn_number( $volume ) ) ),
				'topic_range_bn' => $this->get_qurtubi_volume_topic_summary( $row ),
				'first_page'     => $source_first,
				'last_page'      => $source_last,
				'printed_page_start' => $printed_first,
				'printed_page_end'   => $printed_last,
			);
		}
		ksort( $volumes, SORT_NUMERIC );
		return array_values( $volumes );
	}

	private function get_qurtubi_volume_topic_summary( $row ) {
		$summary = sanitize_text_field( $this->first_value( array( $row ), array( 'topic_range_bn', 'description_bn', 'description' ), '' ) );
		if ( $summary ) {
			return $summary;
		}
		$topics = $this->value( $row, 'topics', array() );
		if ( ! is_array( $topics ) || empty( $topics ) ) {
			return sanitize_text_field( $this->first_value( array( $row ), array( 'opening_topic' ), '' ) );
		}
		$topics = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_slice( $topics, 0, 8 ) ) ) ) );
		return $topics ? 'বিষয়সমূহ: ' . implode( ', ', $topics ) : '';
	}

	private function get_qurtubi_volume_meta( $volume ) {
		foreach ( $this->get_qurtubi_volumes() as $meta ) {
			if ( absint( $meta['volume'] ) === absint( $volume ) ) {
				return $meta;
			}
		}
		return array();
	}

	private function get_qurtubi_volume_for_page( $page ) {
		$page = absint( $page );
		foreach ( $this->get_qurtubi_volumes() as $meta ) {
			$first = absint( $this->value( $meta, 'printed_page_start', $meta['first_page'] ) );
			$last  = absint( $this->value( $meta, 'printed_page_end', $meta['last_page'] ) );
			if ( $page >= $first && $page <= $last ) {
				return absint( $meta['volume'] );
			}
		}
		return 0;
	}

	private function get_qurtubi_ranges() {
		$config = $this->get_qurtubi_config();
		$config['last_page'] = $this->get_qurtubi_last_page();
		$size   = 5;
		$ranges = array();
		for ( $start = $config['first_page']; $start <= $config['last_page']; $start += $size ) {
			$ranges[] = array( 'start' => $start, 'end' => min( $config['last_page'], $start + $size - 1 ) );
		}
		return $ranges;
	}

	private function get_qurtubi_volume_ranges( $volume ) {
		$meta = $this->get_qurtubi_volume_meta( $volume );
		if ( empty( $meta ) ) {
			return array();
		}
		$size   = 5;
		$ranges = array();
		$first = absint( $this->value( $meta, 'printed_page_start', $meta['first_page'] ) );
		$last  = absint( $this->value( $meta, 'printed_page_end', $meta['last_page'] ) );
		for ( $start = $first; $start <= $last; $start += $size ) {
			$ranges[] = array(
				'start'  => $start,
				'end'    => min( $last, $start + $size - 1 ),
				'volume' => absint( $meta['volume'] ),
			);
		}
		return $ranges;
	}

	private function get_qurtubi_last_page() {
		$config  = $this->get_qurtubi_config();
		$summary = $this->get_remote_json_absolute( $config['summary_url'], 'qurtubi_summary' );
		$last    = is_array( $summary ) ? absint( $this->first_value( array( $summary, $this->value( $summary, 'overall', array() ) ), array( 'total_pages', 'pages', 'last_page', 'page_count', 'completed_files' ), $config['last_page'] ) ) : 0;
		return $last >= $config['first_page'] ? $last : $config['last_page'];
	}

	private function get_qurtubi_page( $page ) {
		$config = $this->get_qurtubi_config();
		$page   = absint( $page );
		if ( $page < $config['first_page'] || $page > $config['last_page'] ) {
			return array();
		}
		$source_page = $this->get_qurtubi_source_page_for_display_page( $page );
		$key    = 'qurtubi_page_' . $source_page;
		$url    = $config['base_url'] . sprintf( '%0' . absint( $config['padding'] ) . 'd', $source_page ) . $config['extension'];
		$data   = $this->get_remote_json_absolute( $url, $key );
		return is_wp_error( $data ) ? array() : $this->normalize_qurtubi_page( $data, $page );
	}

	private function get_qurtubi_source_page( $source_page, $display_page = 0 ) {
		$config = $this->get_qurtubi_config();
		$source_page = absint( $source_page );
		if ( $source_page < $config['first_page'] || $source_page > $config['last_page'] ) {
			return array();
		}
		$key  = 'qurtubi_page_' . $source_page;
		$url  = $config['base_url'] . sprintf( '%0' . absint( $config['padding'] ) . 'd', $source_page ) . $config['extension'];
		$data = $this->get_remote_json_absolute( $url, $key );
		return is_wp_error( $data ) ? array() : $this->normalize_qurtubi_page( $data, $display_page ? $display_page : $source_page );
	}

	private function get_qurtubi_source_page_for_display_page( $page ) {
		$page = absint( $page );
		$volume = $this->get_qurtubi_volume();
		$meta = $volume ? $this->get_qurtubi_volume_meta( $volume ) : array();
		if ( empty( $meta ) ) {
			$volume = $this->get_qurtubi_volume_for_page( $page );
			$meta = $volume ? $this->get_qurtubi_volume_meta( $volume ) : array();
		}
		if ( empty( $meta ) ) {
			return $page;
		}
		$printed_first = absint( $this->value( $meta, 'printed_page_start', $meta['first_page'] ) );
		$source_first  = absint( $meta['first_page'] );
		return $source_first + max( 0, $page - $printed_first );
	}

	private function get_qurtubi_ayah_map() {
		$config = $this->get_qurtubi_config();
		if ( empty( $config['ayah_map_url'] ) ) {
			return array();
		}
		$map = $this->get_remote_json_absolute( $config['ayah_map_url'], 'qurtubi_ayah_page_map' );
		return is_array( $map ) ? $map : array();
	}

	private function get_qurtubi_ayah_entry( $key ) {
		$split = $this->indexed_tafsir_map( 'qurtubi', $this->get_qurtubi_config()['ayah_map_url'], self::DEFAULT_QURTUBI_AYAH_MAP_URL, $key );
		if ( is_array( $split ) ) {
			return $split[ $key ] ?? array();
		}

		$map = $this->get_qurtubi_ayah_map();
		$ayah_map = $this->value( $map, 'ayah_map', array() );
		if ( ! is_array( $ayah_map ) || empty( $ayah_map[ $key ] ) || ! is_array( $ayah_map[ $key ] ) ) {
			return array();
		}
		return $ayah_map[ $key ];
	}

	private function get_qurtubi_tafsir_item_for_ayah( $key ) {
		$entry = $this->get_qurtubi_ayah_entry( $key );
		if ( empty( $entry ) ) {
			return array();
		}

		$links = array();
		foreach ( array_slice( $entry['locations'] ?? array(), 0, 5 ) as $location ) {
			$page = absint( $location['source_file_number'] ?? 0 );
			if ( $page ) {
				$links[] = $this->get_qurtubi_range_url_for_source_page( $page );
			}
		}

		return array(
			'slug' => 'bn-tafsir-qurtubi',
			'name_bn' => 'তাফসীর আল-কুরতুবী',
			'name_en' => 'Tafsir al-Qurtubi',
			'language' => 'bn',
			'text' => '',
			'links' => array_values( array_unique( array_filter( $links ) ) ),
		);
	}

	private function get_qurtubi_range_url_for_source_page( $source_page ) {
		$source_page = absint( $source_page );
		foreach ( $this->get_qurtubi_volumes() as $meta ) {
			$first = absint( $meta['first_page'] );
			$last  = absint( $meta['last_page'] );
			if ( $source_page < $first || $source_page > $last ) {
				continue;
			}
			$printed_first = absint( $this->value( $meta, 'printed_page_start', $first ) );
			$display_page = $printed_first + ( $source_page - $first );
			$range_start = $display_page - ( ( $display_page - $printed_first ) % 5 );
			$range_end = min( absint( $this->value( $meta, 'printed_page_end', $last ) ), $range_start + 4 );
			return $this->get_qurtubi_volume_range_url( $meta['volume'], $range_start, $range_end ) . '#qurtubi-page-' . $display_page;
		}
		$range_start = $source_page - ( ( $source_page - 1 ) % 5 );
		return $this->get_qurtubi_flat_range_url( $range_start, min( $this->get_qurtubi_last_page(), $range_start + 4 ) ) . '#qurtubi-page-' . $source_page;
	}

	private function get_remote_json_absolute( $url, $cache_key ) {
		return $this->get_remote_json( $url, 'absolute_' . $cache_key );
	}

	private function normalize_qurtubi_page( $data, $page ) {
		$source = is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : $data;
		if ( is_array( $source ) && isset( $source[0] ) && is_array( $source[0] ) ) {
			$rows = $source;
		} else {
			$rows = array( $source );
		}
		$ar = array(); $bn = array(); $seen_ar = array(); $seen_bn = array(); $title = '';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$title = $title ?: (string) $this->first_value( array( $row ), array( 'title_bn', 'title', 'heading', 'chapter_title' ), '' );
			$ar_text = $this->first_value( array( $row ), array( 'arabic', 'arabic_text', 'ar', 'text_ar', 'content_ar', 'content_arabic' ), '' );
			$bn_text = $this->first_value( array( $row ), array( 'bangla', 'bangla_text', 'bengali_text', 'bengali', 'bn', 'text_bn', 'content_bn', 'content_bangla', 'translation' ), '' );
			$ar_text = $this->strip_qurtubi_embedded_bengali( $ar_text );
			$bn_text = $this->strip_qurtubi_embedded_header( $bn_text );
			if ( '' === $ar_text && '' === $bn_text ) {
				$content = $this->first_value( array( $row ), array( 'content_html', 'content', 'text', 'body' ), '' );
				$bn_text = $content;
			}
			$ar_key = md5( wp_strip_all_tags( trim( (string) $ar_text ) ) );
			$bn_key = md5( wp_strip_all_tags( trim( (string) $bn_text ) ) );
			if ( $ar_text && empty( $seen_ar[ $ar_key ] ) ) { $ar[] = $ar_text; $seen_ar[ $ar_key ] = true; }
			if ( $bn_text && empty( $seen_bn[ $bn_key ] ) ) { $bn[] = $bn_text; $seen_bn[ $bn_key ] = true; }
		}
		return array( 'page' => $page, 'source_page' => absint( $this->first_value( array( $source ), array( 'page_id' ), $page ) ), 'title' => $title, 'arabic' => implode( "\n\n", $ar ), 'bangla' => implode( "\n\n", $bn ) );
	}

	private function strip_qurtubi_embedded_bengali( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace( '/<hr\b[^>]*>.*$/isu', '', $text );
		$text = preg_replace( '/<div\b[^>]*class=["\'][^"\']*translation[^"\']*["\'][^>]*>.*$/isu', '', $text );
		$plain = wp_strip_all_tags( $text );
		if ( preg_match( '/[\x{0980}-\x{09FF}]/u', $plain, $match, PREG_OFFSET_CAPTURE ) ) {
			$offset = $match[0][1];
			$text = substr( $text, 0, $offset );
		}
		return trim( $text );
	}

	private function strip_qurtubi_embedded_header( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace( '/^\s*<center\b[^>]*>.*?<\/center>\s*(?:<br\s*\/?>)?/isu', '', $text );
		$text = preg_replace( '/^\s*তাফসীর\s+আল\s+ক্বুরতুবী\s+/u', '', $text );
		$text = preg_replace( '/^\s*খন্ডঃ\s*\d+\s*\|\s*পৃষ্ঠা(?:ঃ|:)?\s*\d+\s*/u', '', $text );
		return trim( $text );
	}

	private function get_qurtubi_sitemap_urls() {
		$urls = array( $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) ), $this->get_qurtubi_book_url() );
		$volumes = $this->get_qurtubi_volumes();
		if ( ! empty( $volumes ) ) {
			foreach ( $volumes as $volume ) {
				$urls[] = $this->get_qurtubi_volume_url( $volume['volume'] );
				foreach ( $this->get_qurtubi_volume_ranges( $volume['volume'] ) as $range ) {
					$urls[] = $this->get_qurtubi_volume_range_url( $volume['volume'], $range['start'], $range['end'] );
				}
			}
			return $urls;
		}
		foreach ( $this->get_qurtubi_ranges() as $range ) {
			$urls[] = $this->get_qurtubi_flat_range_url( $range['start'], $range['end'] );
		}
		return $urls;
	}
}
