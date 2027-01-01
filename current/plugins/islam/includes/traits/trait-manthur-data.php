<?php
/**
 * Ad-Durr al-Manthur page data and Quran ayah mapping.
 *
 * Pages stay in R2 and are fetched one at a time; WordPress stores only the
 * short-lived object-cache entries created by the existing remote JSON helper.
 *
 * @package Shongshoy_Islam
 */

trait Shongshoy_Islam_Manthur_Data {

	private function get_manthur_config() {
		return array(
			'slug' => 'manthur',
			'title_bn' => 'তাফসীর আদ-দুররুল মানসূর',
			'title_en' => 'Ad-Durr al-Manthur',
			'description' => 'ইমাম জালালুদ্দীন আস-সুয়ূতীর সংকলিত হাদীসভিত্তিক তাফসীর; আরবি মূল ও বাংলা অনুবাদ খণ্ড ও পৃষ্ঠা ধরে পড়ুন।',
			'base_url' => get_option( self::OPTION_MANTHUR_PAGE_PREFIX, self::DEFAULT_MANTHUR_PAGE_PREFIX ) ?: self::DEFAULT_MANTHUR_PAGE_PREFIX,
			'extension' => '.json',
			'padding' => 4,
			'first_page' => 1,
			'last_page' => max( 1, absint( get_option( self::OPTION_MANTHUR_TOTAL_PAGES, self::DEFAULT_MANTHUR_TOTAL_PAGES ) ) ),
			'summary_url' => get_option( self::OPTION_MANTHUR_SUMMARY_URL, self::DEFAULT_MANTHUR_SUMMARY_URL ) ?: self::DEFAULT_MANTHUR_SUMMARY_URL,
			'volume_manifest_url' => get_option( self::OPTION_MANTHUR_VOLUME_MANIFEST_URL, self::DEFAULT_MANTHUR_VOLUME_MANIFEST_URL ) ?: self::DEFAULT_MANTHUR_VOLUME_MANIFEST_URL,
			'ayah_map_url' => get_option( self::OPTION_MANTHUR_AYAH_MAP_URL, self::DEFAULT_MANTHUR_AYAH_MAP_URL ) ?: self::DEFAULT_MANTHUR_AYAH_MAP_URL,
		);
	}

	private function get_manthur_book_url() {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'manthur/' );
	}

	private function get_manthur_volume_url( $volume ) {
		return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) . 'manthur/vol-' . absint( $volume ) . '/' );
	}

	private function get_manthur_range_url( $volume, $start, $end ) {
		$path = $this->get_generic_route_base( 'tafsir' ) . 'manthur/';
		if ( $volume ) {
			$path .= 'vol-' . absint( $volume ) . '/';
		}
		return $this->get_root_home_url( $path . absint( $start ) . '-' . absint( $end ) . '/' );
	}

	private function get_manthur_volume() {
		return absint( get_query_var( 'shongshoy_islam_manthur_volume' ) );
	}

	private function get_manthur_manifest() {
		$config = $this->get_manthur_config();
		$data = $this->get_remote_json_absolute( $config['volume_manifest_url'], 'manthur_volume_manifest' );
		return is_array( $data ) ? $data : array();
	}

	private function get_manthur_last_page() {
		$config = $this->get_manthur_config();
		$summary = $this->get_remote_json_absolute( $config['summary_url'], 'manthur_summary' );
		$last = is_array( $summary ) ? absint( $this->first_value( array( $summary, $this->value( $summary, 'overall', array() ), $this->value( $summary, 'statistics', array() ) ), array( 'total_pages', 'page_count', 'completed_pages', 'pages', 'last_page', 'total_files', 'completed_files' ), 0 ) ) : 0;
		foreach ( $this->get_manthur_volumes() as $volume ) { $last = max( $last, absint( $volume['last_page'] ) ); }
		return $last > 0 ? $last : $config['last_page'];
	}

	private function get_manthur_volumes() {
		$manifest = $this->get_manthur_manifest();
		$rows = $this->value( $manifest, 'volumes', array() );
		if ( empty( $rows ) ) {
			$rows = $this->value( $manifest, 'volume_manifest', array() );
		}
		if ( empty( $rows ) ) {
			$rows = $this->value( $manifest, 'volume_ranges', $this->value( $manifest, 'ranges', array() ) );
		}
		if ( empty( $rows ) ) {
			foreach ( array( 'volume_ranges', 'page_ranges', 'ranges_by_volume', 'volume_page_ranges', 'volume_titles' ) as $key ) {
				if ( ! empty( $manifest[ $key ] ) && is_array( $manifest[ $key ] ) ) {
					$rows = $manifest[ $key ];
					break;
				}
			}
		}
		if ( empty( $rows ) && $this->is_list_array( $manifest ) ) {
			$rows = $manifest;
		}
		if ( empty( $rows ) ) {
			$rows = $this->find_manthur_volume_rows( $manifest );
		}
		$volumes = array();
		foreach ( (array) $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key_volume = is_string( $index ) && preg_match( '/(?:vol(?:ume)?[_ -]?)?(\d+)/i', $index, $key_match ) ? absint( $key_match[1] ) : 0;
			$volume = absint( $this->first_value( array( $row ), array( 'volume', 'volume_number', 'volume_id', 'vol', 'number' ), $key_volume ?: ( is_numeric( $index ) ? $index + 1 : 0 ) ) );
			$first = absint( $this->first_value( array( $row ), array( 'source_file_number_start', 'first_page', 'start_page', 'page_start', 'global_page_start', 'source_page_start', 'source_start', 'start_file_number', 'first_file', 'from', 'start' ), 0 ) );
			$last = absint( $this->first_value( array( $row ), array( 'source_file_number_end', 'last_page', 'end_page', 'page_end', 'global_page_end', 'source_page_end', 'source_end', 'end_file_number', 'last_file', 'to', 'end' ), 0 ) );
			$printed_first = absint( $this->first_value( array( $row ), array( 'printed_page_start', 'printed_start', 'display_page_start' ), $first ) );
			$printed_last = absint( $this->first_value( array( $row ), array( 'printed_page_end', 'printed_end', 'display_page_end' ), $last ) );
			if ( $last && $last < $first && $first > 0 ) { $last = $first + $last - 1; }
			if ( ! $volume || ! $first || ! $last || $first > $last ) {
				continue;
			}
			if ( ! $printed_first || ! $printed_last || $printed_first > $printed_last ) {
				$printed_first = $first;
				$printed_last = $last;
			}
			$volumes[] = array(
				'volume' => $volume,
				'first_page' => $first,
				'last_page' => $last,
				'printed_page_start' => $printed_first,
				'printed_page_end' => $printed_last,
				'title_bn' => sanitize_text_field( $this->value( $row, 'title_bn', 'তাফসীর আদ-দুররুল মানসূর: খণ্ড ' . $this->bn_number( $volume ) ) ),
				'short_title_bn' => sanitize_text_field( $this->value( $row, 'short_title_bn', 'খণ্ড ' . $this->bn_number( $volume ) ) ),
				'topic_range_bn' => $this->get_manthur_volume_topic_summary( $row ),
			);
		}
		usort( $volumes, function ( $a, $b ) { return $a['volume'] <=> $b['volume']; } );
		return $volumes;
	}

	private function get_manthur_volume_topic_summary( $row ) {
		$summary = sanitize_text_field( $this->first_value( array( $row ), array( 'topic_range_bn', 'description_bn', 'description', 'opening_topic' ), '' ) );
		$topics = $this->value( $row, 'topics', array() );
		if ( is_array( $topics ) && ! empty( $topics ) ) {
			$topics = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_slice( $topics, 0, 6 ) ) ) ) );
			if ( $topics ) {
				return 'আলোচিত অংশ: ' . implode( ', ', $topics );
			}
		}
		return $summary;
	}

	private function find_manthur_volume_rows( $value ) {
		$found = array();
		if ( ! is_array( $value ) ) { return $found; }
		if ( $this->first_value( array( $value ), array( 'volume', 'volume_number', 'volume_id', 'vol' ), '' ) !== '' && $this->first_value( array( $value ), array( 'source_file_number_start', 'start_page', 'first_page', 'page_start', 'start_file_number', 'start' ), '' ) !== '' ) {
			return array( $value );
		}
		foreach ( $value as $child ) { $found = array_merge( $found, $this->find_manthur_volume_rows( $child ) ); }
		return $found;
	}

	private function get_manthur_volume_meta( $volume ) {
		foreach ( $this->get_manthur_volumes() as $meta ) {
			if ( absint( $meta['volume'] ) === absint( $volume ) ) {
				return $meta;
			}
		}
		return array();
	}

	private function get_manthur_volume_for_page( $page ) {
		foreach ( $this->get_manthur_volumes() as $meta ) {
			if ( $page >= $meta['first_page'] && $page <= $meta['last_page'] ) {
				return $meta['volume'];
			}
		}
		return 0;
	}

	private function get_manthur_printed_page_for_source( $source_page ) {
		$source_page = absint( $source_page );
		foreach ( $this->get_manthur_volumes() as $meta ) {
			$first = absint( $meta['first_page'] );
			$last  = absint( $meta['last_page'] );
			if ( $source_page >= $first && $source_page <= $last ) {
				$printed_first = absint( $this->value( $meta, 'printed_page_start', $first ) );
				return $printed_first + max( 0, $source_page - $first );
			}
		}
		return $source_page;
	}

	private function get_manthur_ranges( $volume = 0 ) {
		$config = $this->get_manthur_config();
		$config['last_page'] = $this->get_manthur_last_page();
		$meta = $volume ? $this->get_manthur_volume_meta( $volume ) : array();
		$first = $meta ? $meta['first_page'] : $config['first_page'];
		$last = $meta ? $meta['last_page'] : $config['last_page'];
		$ranges = array();
		for ( $start = $first; $start <= $last; $start += 5 ) {
			$ranges[] = array( 'start' => $start, 'end' => min( $last, $start + 4 ), 'volume' => $meta ? $meta['volume'] : $this->get_manthur_volume_for_page( $start ) );
		}
		return $ranges;
	}

	private function get_manthur_page_range() {
		$start = absint( get_query_var( 'shongshoy_islam_range_start' ) );
		$end = absint( get_query_var( 'shongshoy_islam_range_end' ) );
		$volume = $this->get_manthur_volume();
		$config = $this->get_manthur_config();
		$config['last_page'] = $this->get_manthur_last_page();
		$meta = $volume ? $this->get_manthur_volume_meta( $volume ) : array();
		$first = $meta ? $meta['first_page'] : $config['first_page'];
		$last = $meta ? $meta['last_page'] : $config['last_page'];
		$count = $end - $start + 1;
		$metadata_unknown = ( $last <= 1 && empty( $meta ) );
		if ( ! $start || ! $end || $start > $end || $count > 5 || $start < $first || ( ! $metadata_unknown && $end > $last ) || ( 5 !== $count && ( ! $metadata_unknown && $end !== $last ) ) ) {
			return array();
		}
		return array( 'start' => $start, 'end' => $end, 'volume' => $volume ?: $this->get_manthur_volume_for_page( $start ) );
	}

	private function get_manthur_page( $page ) {
		$config = $this->get_manthur_config();
		$config['last_page'] = $this->get_manthur_last_page();
		$page = absint( $page );
		if ( $page < $config['first_page'] || ( $page > $config['last_page'] && $config['last_page'] > 1 ) ) {
			return array();
		}
		$url = trailingslashit( $config['base_url'] ) . 'ad_durr_al_manthur_' . sprintf( '%0' . absint( $config['padding'] ) . 'd', $page ) . $config['extension'];
		$data = $this->get_remote_json_absolute( $url, 'manthur_page_' . $page );
		return is_wp_error( $data ) ? array() : $this->normalize_manthur_page( $data, $page );
	}

	private function normalize_manthur_page( $data, $page ) {
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$data = $data['data'];
		}
		// Some exported pages append the Bengali translation to arabic_text. Prefer
		// the HTML field when available, then remove any embedded Bengali tail.
		$ar = $this->first_value( array( $data ), array( 'arabic_html', 'arabic_text', 'arabic', 'ar', 'text_ar', 'content_ar' ), '' );
		$bn = $this->first_value( array( $data ), array( 'bengali_text', 'bangla_text', 'bangla', 'bengali', 'bn', 'text_bn', 'content_bn', 'bengali_html', 'bangla_html' ), '' );
		$title = $this->first_value( array( $data ), array( 'title', 'title_bn', 'heading' ), '' );
		$printed_page = absint( $this->first_value( array( $data ), array( 'printed_page', 'display_page' ), 0 ) );
		if ( ! $printed_page ) {
			$printed_page = $this->extract_manthur_printed_page( $this->value( $data, 'part_page_label', '' ), $page );
		}
		if ( ! $ar && ! $bn && is_string( $data ) ) {
			$bn = $data;
		}
		$ar = $this->strip_manthur_embedded_bengali( $ar );
		$bn = $this->strip_manthur_embedded_header( $bn );
		return array( 'page' => absint( $page ), 'source_page' => absint( $page ), 'printed_page' => $printed_page ? $printed_page : absint( $page ), 'title' => sanitize_text_field( $title ), 'arabic' => $this->dedupe_manthur_repeated_text( $this->normalize_reference_value( $ar, true ) ), 'bangla' => $this->dedupe_manthur_repeated_text( $this->normalize_reference_value( $bn, true ) ) );
	}

	private function strip_manthur_embedded_bengali( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace( '/<hr\\b[^>]*>.*$/isu', '', $text );
		$text = preg_replace( '/<div\b[^>]*class=["\'][^"\']*(?:translation|bengali|bangla)[^"\']*["\'][^>]*>.*$/isu', '', $text );
		$text = preg_replace( '/<p\b[^>]*>\s*[\x{0980}-\x{09FF}].*$/isu', '', $text );
		$plain = wp_strip_all_tags( $text );
		if ( false === strpos( $text, '<' ) && preg_match( '/[\x{0980}-\x{09FF}]/u', $plain, $match, PREG_OFFSET_CAPTURE ) ) {
			$text = substr( $text, 0, $match[0][1] );
		}
		return trim( $text );
	}

	private function strip_manthur_embedded_header( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace( '/^\\s*<center\\b[^>]*>.*?<\\/center>\\s*(?:<br\\s*\\/?>)?/isu', '', $text );
		$text = preg_replace( '/^\\s*আদ\\s+দুররুল\\s+মানসূর\\s*/u', '', $text );
		$text = preg_replace( '/^\\s*খন্ডঃ?\\s*\\d+\\s*\\|\\s*পৃষ্ঠা(?:ঃ|:)?\\s*\\d+\\s*/u', '', $text );
		return trim( $text );
	}

	private function dedupe_manthur_repeated_text( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		$plain = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		if ( ! function_exists( 'mb_strlen' ) || ! function_exists( 'mb_substr' ) ) {
			return $text;
		}
		$length = mb_strlen( $plain, 'UTF-8' );
		if ( $length < 120 || 0 !== $length % 2 ) {
			return $text;
		}
		$half = (int) ( $length / 2 );
		$first = trim( mb_substr( $plain, 0, $half, 'UTF-8' ) );
		$second = trim( mb_substr( $plain, $half, null, 'UTF-8' ) );
		if ( $first && $first === $second ) {
			return $first;
		}
		return $text;
	}

	private function extract_manthur_printed_page( $label, $fallback = 0 ) {
		$label = (string) $label;
		if ( preg_match( '/(?:Page|পৃষ্ঠা|পৃষ্ঠাঃ)\s*([0-9০-৯]+)/iu', $label, $match ) ) {
			return $this->localized_number_to_int( $match[1] );
		}
		return absint( $fallback );
	}

	private function get_manthur_ayah_map() {
		$config = $this->get_manthur_config();
		$data = $this->get_remote_json_absolute( $config['ayah_map_url'], 'manthur_ayah_page_map' );
		return is_array( $data ) ? $data : array();
	}

	private function get_manthur_ayah_entry( $key ) {
		$map = $this->get_manthur_ayah_map();
		foreach ( array( 'ayah_map', 'ayah_page_map', 'map', 'items', 'data' ) as $container ) {
			if ( ! empty( $map[ $container ] ) && is_array( $map[ $container ] ) ) {
				$map = $map[ $container ];
				break;
			}
		}
		return isset( $map[ $key ] ) ? $map[ $key ] : array();
	}

	private function get_manthur_tafsir_item_for_ayah( $key ) {
		$entry = $this->get_manthur_ayah_entry( $key );
		if ( ! is_array( $entry ) || empty( $entry ) ) {
			return array();
		}
		$pages = array();
		$ranges = $this->value( $entry, 'contiguous_file_ranges', array() );
		if ( empty( $ranges ) ) { $ranges = $this->value( $entry, 'file_ranges', array() ); }
		if ( empty( $ranges ) && is_array( $this->value( $entry, 'page_range', array() ) ) ) { $ranges = array( $this->value( $entry, 'page_range', array() ) ); }
		foreach ( (array) $ranges as $range ) {
			$start = absint( $this->first_value( array( $range ), array( 'start_file_number', 'start_page', 'first_page', 'start' ), 0 ) );
			$end = absint( $this->first_value( array( $range ), array( 'end_file_number', 'end_page', 'last_page', 'end' ), $start ) );
			for ( $page = $start; $page && $page <= $end && count( $pages ) < 3; $page++ ) { $pages[] = $page; }
		}
		if ( empty( $pages ) ) {
			foreach ( (array) $this->value( $entry, 'pages', array() ) as $page ) { if ( is_numeric( $page ) ) { $pages[] = absint( $page ); } }
		}
		if ( empty( $pages ) ) {
			foreach ( array( 'page_numbers', 'source_pages', 'file_numbers' ) as $field ) {
				foreach ( (array) $this->value( $entry, $field, array() ) as $page ) { if ( is_numeric( $page ) ) { $pages[] = absint( $page ); } }
				if ( $pages ) { break; }
			}
		}
		if ( empty( $pages ) ) {
			$start = absint( $this->first_value( array( $entry ), array( 'start_page', 'page_start', 'start_file_number' ), 0 ) );
			$end = absint( $this->first_value( array( $entry ), array( 'end_page', 'page_end', 'end_file_number' ), $start ) );
			for ( $page = $start; $page && $page <= $end && count( $pages ) < 3; $page++ ) { $pages[] = $page; }
		}
		$bangla = array(); $arabic = array(); $links = array();
		foreach ( array_unique( array_filter( $pages ) ) as $page ) {
			$item = $this->get_manthur_page( $page );
			if ( empty( $item ) ) { continue; }
			if ( ! empty( $item['bangla'] ) ) { $bangla[] = $item['bangla']; }
			if ( ! empty( $item['arabic'] ) ) { $arabic[] = $item['arabic']; }
			$volume = $this->get_manthur_volume_for_page( $page );
			$range_start = $page - ( ( $page - 1 ) % 5 );
			$range_end = $range_start + 4;
			$volume_meta = $volume ? $this->get_manthur_volume_meta( $volume ) : array();
			if ( $volume_meta ) { $range_end = min( $range_end, $volume_meta['last_page'] ); }
			$links[] = $this->get_manthur_range_url( $volume, $range_start, $range_end ) . '#manthur-page-' . $page;
		}
		$text = trim( implode( "\n\n", array_filter( $bangla ) ) );
		if ( ! $text ) { $text = trim( implode( "\n\n", array_filter( $arabic ) ) ); }
		return $text ? array( 'slug' => 'bn-tafsir-manthur', 'name_bn' => 'তাফসীর আদ-দুররুল মানসূর', 'name_en' => 'Ad-Durr al-Manthur', 'language' => 'bn', 'text' => $text, 'links' => array_values( array_unique( $links ) ) ) : array();
	}

	private function get_manthur_sitemap_urls() {
		$urls = array( $this->get_manthur_book_url() );
		foreach ( $this->get_manthur_volumes() as $meta ) {
			$urls[] = $this->get_manthur_volume_url( $meta['volume'] );
			foreach ( $this->get_manthur_ranges( $meta['volume'] ) as $range ) { $urls[] = $this->get_manthur_range_url( $meta['volume'], $range['start'], $range['end'] ); }
		}
		return $urls;
	}
}
