<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Hadith_Data {

	private function get_hadith_collections() {
		$collections = $this->get_hadith_json( $this->get_module_index_file( 'hadith' ) );
		if ( is_wp_error( $collections ) || ! is_array( $collections ) ) {
			$collections = array();
		}

		foreach ( array_keys( $this->get_jsonl_hadith_collections_config() ) as $slug ) {
			$collections[] = $this->get_jsonl_hadith_collection_card( $slug );
		}

		$seen = array();
		$out  = array();
		foreach ( $collections as $collection ) {
			$slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
			if ( ! $slug || isset( $seen[ $slug ] ) ) {
				continue;
			}

			$seen[ $slug ] = true;
			$out[]         = $collection;
		}

		foreach ( $out as $index => $collection ) {
			$slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
			if ( $this->is_jsonl_hadith_collection( $slug ) ) {
				$out[ $index ] = $this->get_jsonl_hadith_collection_card( $slug );
			}
		}

		return $out;
	}


	private function get_hadith_collection_meta( $slug ) {
		$slug = sanitize_key( $slug );
		if ( $this->is_jsonl_hadith_collection( $slug ) ) {
			return $this->get_jsonl_hadith_collection_meta( $slug );
		}

		return $this->get_hadith_json( $slug . '/meta.json' );
	}


	private function get_hadith_chapter_data( $slug, $chapter_number ) {
		$slug           = sanitize_key( $slug );
		$chapter_number = absint( $chapter_number );
		if ( $this->is_jsonl_hadith_collection( $slug ) ) {
			return $this->get_jsonl_hadith_chapter_data( $slug, $chapter_number );
		}

		return $this->get_hadith_json( $slug . '/chapters/' . $chapter_number . '.json' );
	}


	private function get_hadith_single_data( $slug, $number ) {
		$slug   = sanitize_key( $slug );
		$number = absint( $number );
		if ( $this->is_jsonl_hadith_collection( $slug ) ) {
			return $this->get_jsonl_hadith_single_data( $slug, $number );
		}

		return $this->get_hadith_json( $slug . '/hadith/' . $number . '.json' );
	}


	private function get_jsonl_hadith_collections_config() {
		return array(
			'bayhaqi' => array(
				'folder'             => 'bayhaqi',
				'summary_file'       => 'maarifatus_sunan_wal_athar_bayhaqi_validation_summary.json',
				'part_file_pattern'  => 'maarifatus_sunan_wal_athar_bayhaqi_part_{part}.jsonl',
				'title_bn'           => 'মা‘রিফাতুস সুনানি ওয়াল-আসার লিল বায়হাকী',
				'title_en'           => 'Maarifatus Sunan wal Athar al-Bayhaqi',
				'title_ar'           => 'معرفة السنن والآثار للبيهقي',
				'fallback_count'     => 20880,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 2505 ),
					array( 'part' => 2, 'first_hadith_number' => 2506, 'last_hadith_number' => 4968 ),
					array( 'part' => 3, 'first_hadith_number' => 4969, 'last_hadith_number' => 7304 ),
					array( 'part' => 4, 'first_hadith_number' => 7305, 'last_hadith_number' => 9607 ),
					array( 'part' => 5, 'first_hadith_number' => 9608, 'last_hadith_number' => 11902 ),
					array( 'part' => 6, 'first_hadith_number' => 11903, 'last_hadith_number' => 14179 ),
					array( 'part' => 7, 'first_hadith_number' => 14180, 'last_hadith_number' => 16367 ),
					array( 'part' => 8, 'first_hadith_number' => 16368, 'last_hadith_number' => 18552 ),
					array( 'part' => 9, 'first_hadith_number' => 18553, 'last_hadith_number' => 20880 ),
				),
			),
			'musnad-ahmad' => array(
				'folder'             => 'musnad-ahmad',
				'summary_file'       => 'musnad_ahmad_ibn_hanbal_validation_summary.json',
				'part_file_pattern'  => 'musnad_ahmad_ibn_hanbal_part_{part}.jsonl',
				'title_bn'           => 'মুসনাদে আহমাদ ইবনু হাম্বাল',
				'title_en'           => 'Musnad Ahmad ibn Hanbal',
				'title_ar'           => 'مسند أحمد بن حنبل',
				'fallback_count'     => 27647,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 1077 ),
					array( 'part' => 2, 'first_hadith_number' => 1078, 'last_hadith_number' => 2291 ),
					array( 'part' => 3, 'first_hadith_number' => 2292, 'last_hadith_number' => 3558 ),
					array( 'part' => 4, 'first_hadith_number' => 3559, 'last_hadith_number' => 4831 ),
					array( 'part' => 5, 'first_hadith_number' => 4832, 'last_hadith_number' => 6348 ),
					array( 'part' => 6, 'first_hadith_number' => 6349, 'last_hadith_number' => 7645 ),
					array( 'part' => 7, 'first_hadith_number' => 7646, 'last_hadith_number' => 9069 ),
					array( 'part' => 8, 'first_hadith_number' => 9070, 'last_hadith_number' => 10614 ),
					array( 'part' => 9, 'first_hadith_number' => 10615, 'last_hadith_number' => 11878 ),
					array( 'part' => 10, 'first_hadith_number' => 11879, 'last_hadith_number' => 13204 ),
					array( 'part' => 11, 'first_hadith_number' => 13205, 'last_hadith_number' => 14542 ),
					array( 'part' => 12, 'first_hadith_number' => 14543, 'last_hadith_number' => 15797 ),
					array( 'part' => 13, 'first_hadith_number' => 15798, 'last_hadith_number' => 16895 ),
					array( 'part' => 14, 'first_hadith_number' => 16896, 'last_hadith_number' => 18030 ),
					array( 'part' => 15, 'first_hadith_number' => 18031, 'last_hadith_number' => 19203 ),
					array( 'part' => 16, 'first_hadith_number' => 19204, 'last_hadith_number' => 20448 ),
					array( 'part' => 17, 'first_hadith_number' => 20449, 'last_hadith_number' => 21615 ),
					array( 'part' => 18, 'first_hadith_number' => 21616, 'last_hadith_number' => 22765 ),
					array( 'part' => 19, 'first_hadith_number' => 22766, 'last_hadith_number' => 23858 ),
					array( 'part' => 20, 'first_hadith_number' => 23859, 'last_hadith_number' => 25114 ),
					array( 'part' => 21, 'first_hadith_number' => 25115, 'last_hadith_number' => 26472 ),
					array( 'part' => 22, 'first_hadith_number' => 26473, 'last_hadith_number' => 27647 ),
				),
			),
			'ibn-hibban' => array(
				'folder'              => 'ibn-hibban',
				'summary_file'        => 'sahih_ibn_hibban_validation_summary.json',
				'part_file_pattern'   => 'sahih_ibn_hibban_part_{part}.jsonl',
				'title_bn'            => 'সহীহ ইবনু হিব্বান',
				'title_en'            => 'Sahih Ibn Hibban',
				'title_ar'            => 'صحيح ابن حبان',
				'fallback_count'      => 7491,
				'fallback_page_size'  => 20,
				'fallback_part_count' => 10,
			),
			'razzak' => array(
				'folder'              => 'razzak',
				'summary_file'        => 'musannaf_abdur_razzaq_validation_summary.json',
				'part_file_pattern'   => 'musannaf_abdur_razzaq_part_{part}.jsonl',
				'title_bn'            => 'মুসান্নাফ আব্দুর রাযযাক',
				'title_en'            => 'Musannaf Abdur Razzaq',
				'title_ar'            => 'مصنف عبد الرزاق',
				'fallback_count'      => 21033,
				'fallback_page_size'  => 20,
				'fallback_part_count' => 12,
			),
			'mishkat' => array(
				'folder'              => 'mishkat',
				'summary_file'        => 'mishkatul_masabih_validation_summary.json',
				'part_file_pattern'   => 'mishkatul_masabih_part_{part}.jsonl',
				'title_bn'            => 'মিশকাতুল মাসাবীহ',
				'title_en'            => 'Mishkatul Masabih',
				'title_ar'            => 'مشكاة المصابيح',
				'fallback_count'      => 6294,
				'fallback_page_size'  => 20,
				'fallback_part_count' => 6,
			),
			'abi-shaybah' => array(
				'folder'             => 'abi-shaybah',
				'summary_file'       => 'musnad_ibn_abi_shaybah_validation_summary.json',
				'part_file_pattern'  => 'musnad_ibn_abi_shaybah_part_{part}.jsonl',
				'title_bn'           => 'মুসনাদ ইবনু আবী শায়বাহ',
				'title_en'           => 'Musnad Ibn Abi Shaybah',
				'title_ar'           => 'مسند ابن أبي شيبة',
				'fallback_count'     => 1001,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 1001 ),
				),
			),
			'ad-darimi' => array(
				'folder'             => 'ad-darimi',
				'summary_file'       => 'sunan_ad_darimi_validation_summary.json',
				'part_file_pattern'  => 'sunan_ad_darimi_part_{part}.jsonl',
				'title_bn'           => 'সুনান আদ-দারিমী',
				'title_en'           => 'Sunan Ad-Darimi',
				'title_ar'           => 'سنن الدارمي',
				'fallback_count'     => 3542,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 1168 ),
					array( 'part' => 2, 'first_hadith_number' => 1169, 'last_hadith_number' => 2295 ),
					array( 'part' => 3, 'first_hadith_number' => 2296, 'last_hadith_number' => 3542 ),
				),
			),
			'hammam' => array(
				'folder'             => 'hammam',
				'summary_file'       => 'sahifatu_hammam_ibn_munabbih_validation_summary.json',
				'part_file_pattern'  => 'sahifatu_hammam_ibn_munabbih_part_{part}.jsonl',
				'title_bn'           => 'সহীফাতু হাম্মাম ইবনু মুনাব্বীহ',
				'title_en'           => 'Sahifatu Hammam ibn Munabbih',
				'title_ar'           => 'صحيفة همام بن منبه',
				'fallback_count'     => 138,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 138 ),
				),
			),
			'shuab-al-iman-bayhaqi' => array(
				'folder'             => 'shuab-al-Iman-bayhaqi',
				'summary_file'       => 'shuabul_iman_bayhaqi_validation_summary.json',
				'part_file_pattern'  => 'shuabul_iman_bayhaqi_part_{part}.jsonl',
				'title_bn'           => 'শুয়াবুল ঈমান লিল-বায়হাকী',
				'title_en'           => 'Shuabul Iman al-Bayhaqi',
				'title_ar'           => 'شعب الإيمان للبيهقي',
				'fallback_count'     => 10756,
				'fallback_page_size' => 20,
				'fallback_parts'     => array(
					array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 598 ),
					array( 'part' => 2, 'first_hadith_number' => 599, 'last_hadith_number' => 1476 ),
					array( 'part' => 3, 'first_hadith_number' => 1477, 'last_hadith_number' => 2428 ),
					array( 'part' => 4, 'first_hadith_number' => 2429, 'last_hadith_number' => 3392 ),
					array( 'part' => 5, 'first_hadith_number' => 3393, 'last_hadith_number' => 4285 ),
					array( 'part' => 6, 'first_hadith_number' => 4286, 'last_hadith_number' => 5359 ),
					array( 'part' => 7, 'first_hadith_number' => 5360, 'last_hadith_number' => 6470 ),
					array( 'part' => 8, 'first_hadith_number' => 6471, 'last_hadith_number' => 7439 ),
					array( 'part' => 9, 'first_hadith_number' => 7440, 'last_hadith_number' => 8587 ),
					array( 'part' => 10, 'first_hadith_number' => 8588, 'last_hadith_number' => 9682 ),
					array( 'part' => 11, 'first_hadith_number' => 9683, 'last_hadith_number' => 10756 ),
				),
			),
		);
	}


	private function get_jsonl_hadith_collection_config( $slug ) {
		$slug   = sanitize_key( $slug );
		$config = $this->get_jsonl_hadith_collections_config();
		return isset( $config[ $slug ] ) ? $config[ $slug ] : array();
	}


	private function is_jsonl_hadith_collection( $slug ) {
		return ! empty( $this->get_jsonl_hadith_collection_config( $slug ) );
	}


	private function get_jsonl_hadith_collection_card( $slug ) {
		$config  = $this->get_jsonl_hadith_collection_config( $slug );
		$summary = $this->get_jsonl_hadith_summary( $slug );
		$overall = is_array( $summary ) ? (array) $this->value( $summary, 'overall', array() ) : array();
		$ranges  = is_array( $summary ) && ! empty( $summary['page_ranges'] ) && is_array( $summary['page_ranges'] ) ? $summary['page_ranges'] : array();

		return array(
			'slug'          => sanitize_key( $slug ),
			'name_bn'       => $this->get_jsonl_hadith_title_bn( $slug ),
			'name_en'       => $this->value( $config, 'title_en', $slug ),
			'url'           => '/hadith/' . sanitize_key( $slug ) . '/',
			'hadith_count'  => absint( $this->value( $overall, 'records', $this->value( $config, 'fallback_count', 0 ) ) ),
			'chapter_count' => ! empty( $ranges ) ? count( $ranges ) : (int) ceil( max( 1, absint( $this->value( $config, 'fallback_count', 0 ) ) ) / max( 1, absint( $this->value( $config, 'fallback_page_size', 20 ) ) ) ),
		);
	}


	private function get_jsonl_hadith_collection_meta( $slug ) {
		$config  = $this->get_jsonl_hadith_collection_config( $slug );
		$summary = $this->get_jsonl_hadith_summary( $slug );
		$ranges  = is_array( $summary ) && ! empty( $summary['page_ranges'] ) && is_array( $summary['page_ranges'] ) ? $summary['page_ranges'] : $this->get_jsonl_hadith_fallback_ranges( $slug );
		$chapters = array();

		foreach ( $ranges as $index => $range ) {
			$start = absint( $this->value( $range, 'start', 0 ) );
			$end   = absint( $this->value( $range, 'end', 0 ) );
			if ( ! $start || ! $end ) {
				continue;
			}

			$chapter_number = $index + 1;
			$chapters[] = array(
				'chapter_number'     => $chapter_number,
				'title_bn'           => 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number ),
				'title_en'           => 'Section ' . $chapter_number,
				'hadith_range'       => $start . '-' . $end,
				'hadith_range_start' => $start,
				'hadith_range_end'   => $end,
			);
		}

		$overall = is_array( $summary ) ? (array) $this->value( $summary, 'overall', array() ) : array();

		return array(
			'slug'          => sanitize_key( $slug ),
			'name_bn'       => $this->get_jsonl_hadith_title_bn( $slug ),
			'name_en'       => $this->value( $config, 'title_en', $slug ),
			'title_bn'      => $this->get_jsonl_hadith_title_bn( $slug ),
			'title_ar'      => is_array( $summary ) ? $this->value( $summary, 'title_ar', $this->value( $config, 'title_ar', '' ) ) : $this->value( $config, 'title_ar', '' ),
			'hadith_count'  => absint( $this->value( $overall, 'records', $this->value( $config, 'fallback_count', 0 ) ) ),
			'chapter_count' => count( $chapters ),
			'chapters'      => $chapters,
		);
	}


	private function get_jsonl_hadith_chapter_data( $slug, $chapter_number ) {
		$slug           = sanitize_key( $slug );
		$chapter_number = absint( $chapter_number );
		$meta           = $this->get_jsonl_hadith_collection_meta( $slug );
		$chapters       = isset( $meta['chapters'] ) && is_array( $meta['chapters'] ) ? $meta['chapters'] : array();
		$chapter        = isset( $chapters[ $chapter_number - 1 ] ) ? $chapters[ $chapter_number - 1 ] : array();
		$range          = $this->get_jsonl_hadith_chapter_range( $slug, $chapter_number, $chapter );

		if ( empty( $range ) ) {
			return new WP_Error( 'jsonl_hadith_chapter_not_found', 'এই হাদিসগ্রন্থের পরিচ্ছেদ পাওয়া যায়নি।' );
		}

		return array(
			'collection_name_bn' => $this->get_jsonl_hadith_title_bn( $slug ),
			'collection_name_en' => $this->value( $this->get_jsonl_hadith_collection_config( $slug ), 'title_en', $slug ),
			'title_bn'           => $this->value( $chapter, 'title_bn', 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number ) ),
			'chapter_number'     => $chapter_number,
			'hadith_range'       => $range['start'] . '-' . $range['end'],
			'hadith'             => $this->get_jsonl_hadith_records_for_range( $slug, $range['start'], $range['end'] ),
		);
	}


	private function get_jsonl_hadith_single_data( $slug, $number ) {
		$slug   = sanitize_key( $slug );
		$number = absint( $number );
		if ( ! $number ) {
			return new WP_Error( 'jsonl_hadith_not_found', 'এই হাদিস পাওয়া যায়নি।' );
		}

		$config         = $this->get_jsonl_hadith_collection_config( $slug );
		$count          = absint( $this->value( $config, 'fallback_count', 0 ) );
		$page_size      = max( 1, absint( $this->value( $config, 'fallback_page_size', 20 ) ) );
		$chapter_number = (int) ceil( $number / $page_size );
		$range          = array(
			'start' => ( ( $chapter_number - 1 ) * $page_size ) + 1,
			'end'   => $count ? min( $count, $chapter_number * $page_size ) : $chapter_number * $page_size,
		);
		$items = $this->get_jsonl_hadith_records_for_range( $slug, $number, $number );
		if ( empty( $items[0] ) ) {
			return new WP_Error( 'jsonl_hadith_not_found', 'এই হাদিস পাওয়া যায়নি।' );
		}

		$items[0]['chapter_number']   = $chapter_number;
		$items[0]['chapter_title_bn'] = 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number );
		$items[0]['hadith_range']     = $range['start'] . '-' . $range['end'];

		return $items[0];
	}


	private function get_jsonl_hadith_chapter_range( $slug, $chapter_number, $chapter = array() ) {
		$range = $this->parse_numeric_range( $this->value( $chapter, 'hadith_range', '' ) );
		if ( ! empty( $range ) ) {
			return $range;
		}

		$chapter_number = absint( $chapter_number );
		if ( ! $chapter_number ) {
			return array();
		}

		$config    = $this->get_jsonl_hadith_collection_config( $slug );
		$page_size = max( 1, absint( $this->value( $config, 'fallback_page_size', 20 ) ) );
		$count     = absint( $this->value( $config, 'fallback_count', 0 ) );
		$start     = ( ( $chapter_number - 1 ) * $page_size ) + 1;
		$end       = $count ? min( $count, $chapter_number * $page_size ) : $chapter_number * $page_size;

		return $start <= $end ? array( 'start' => $start, 'end' => $end ) : array();
	}


	private function get_jsonl_hadith_records_for_range( $slug, $start, $end ) {
		$slug  = sanitize_key( $slug );
		$start = absint( $start );
		$end   = absint( $end );
		if ( ! $slug || ! $start || ! $end || $start > $end ) {
			return array();
		}

		if ( $this->get_hadith_base_url() === $this->get_islam_base_url() . '/hadith' ) {
			$folder = $this->get_jsonl_hadith_collection_config( $slug )['folder'] ?? $slug;
			$indexed = $this->indexed_records( 'hadith/' . $folder, 'hadith_number', $start, $end );
			if ( false !== $indexed ) {
				return array_map( function( $row ) use ( $slug ) { return $this->normalize_jsonl_hadith_record( $slug, $row ); }, $indexed );
			}
		}

		$cache_key = 'ss_islam_jsonl_hadith_range_' . md5( $slug . '_' . $start . '_' . $end );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$records = array();
		$config  = $this->get_jsonl_hadith_collection_config( $slug );
		foreach ( $this->get_jsonl_hadith_parts_for_range( $slug, $start, $end ) as $part ) {
			$text = $this->get_remote_text( $this->get_hadith_base_url() . '/' . trim( $this->value( $config, 'folder', $slug ), '/' ) . '/' . $this->get_jsonl_hadith_part_filename( $slug, $part['part'] ), 'jsonl_hadith_' . $slug . '_part_' . $part['part'] );
			if ( is_wp_error( $text ) || '' === $text ) {
				continue;
			}

			foreach ( $this->iterate_jsonl_lines( $text ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}

				$row = json_decode( $line, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $row ) ) {
					continue;
				}

				$number = absint( $this->first_value( array( $row ), array( 'hadith_number', 'number', 'id', 'sequence', 'global_hadith_number' ) ) );
				if ( $number < $start || $number > $end ) {
					continue;
				}

				$records[] = $this->normalize_jsonl_hadith_record( $slug, $row );
			}
			unset( $text );
		}

		usort(
			$records,
			function( $left, $right ) {
				return absint( $this->value( $left, 'hadith_number', 0 ) ) <=> absint( $this->value( $right, 'hadith_number', 0 ) );
			}
		);

		$this->set_cached_value( $cache_key, $records, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $records;
	}


	private function normalize_jsonl_hadith_record( $slug, $row ) {
		$config    = $this->get_jsonl_hadith_collection_config( $slug );
		$number    = absint( $this->first_value( array( $row ), array( 'hadith_number', 'number', 'id', 'sequence', 'global_hadith_number' ) ) );
		$start     = absint( $this->value( $row, 'source_range_start', 0 ) );
		$end       = absint( $this->value( $row, 'source_range_end', 0 ) );
		$page_size = max( 1, absint( $this->value( $config, 'fallback_page_size', 20 ) ) );
		$arabic    = $this->first_value( array( $row ), array( 'all_arabic_text', 'arabic_text', 'text_ar', 'arabic', 'ar', 'matn_ar' ) );
		$bangla    = $this->first_value( array( $row ), array( 'bengali_text', 'bangla_text', 'text_bn', 'bn', 'translation_bn', 'translation' ) );
		if ( '' === $arabic ) {
			$arabic = wp_strip_all_tags( $this->value( $row, 'arabic_html', '' ) );
		}
		if ( '' === $bangla ) {
			$bangla = wp_strip_all_tags( $this->value( $row, 'bengali_html', '' ) );
		}

		return array(
			'hadith_number'      => $number,
			'collection_name_bn' => $this->get_jsonl_hadith_title_bn( $slug ),
			'collection_name_en' => $this->value( $config, 'title_en', $slug ),
			'chapter_number'     => $start ? (int) ceil( $start / $page_size ) : (int) ceil( $number / $page_size ),
			'chapter_title_bn'   => $start ? 'পরিচ্ছেদ ' . $this->bn_number( (int) ceil( $start / $page_size ) ) : '',
			'hadith_range'       => $start && $end ? $start . '-' . $end : '',
			'text_ar'            => $this->clean_jsonl_hadith_text( $arabic, $number ),
			'text_bn'            => $this->clean_jsonl_hadith_text( $bangla, 0 ),
			'excerpt_bn'         => $this->clean_jsonl_hadith_text( $bangla, 0 ),
			'grade_bn'           => $this->first_value( array( $row ), array( 'grade_bn', 'grade', 'hukm_bn', 'status_bn' ) ),
			'narrator_bn'        => $this->first_value( array( $row ), array( 'narrator_bn', 'rawi_bn', 'narrator', 'rawi' ) ),
			'source_url'         => $this->value( $row, 'source_url', '' ),
			'content_available'  => (bool) $this->value( $row, 'content_available', true ),
		);
	}


	private function clean_jsonl_hadith_text( $text, $number = 0 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		$text = preg_replace( '/\R{3,}/u', "\n\n", $text );
		if ( $number ) {
			$text = preg_replace( '/^\s*' . preg_quote( (string) $number, '/' ) . '\s*[-–—]\s*/u', '', $text );
		}

		return trim( $text );
	}


	private function get_jsonl_hadith_parts_for_range( $slug, $start, $end ) {
		$summary = $this->get_jsonl_hadith_summary( $slug );
		$parts   = is_array( $summary ) && ! empty( $summary['parts'] ) && is_array( $summary['parts'] ) ? $summary['parts'] : array();
		if ( empty( $parts ) ) {
			$parts = $this->get_jsonl_hadith_fallback_parts( $slug );
		}

		$matched = array();
		foreach ( $parts as $part ) {
			$first = absint( $this->value( $part, 'first_hadith_number', 0 ) );
			$last  = absint( $this->value( $part, 'last_hadith_number', 0 ) );
			if ( $first && $last && $start <= $last && $end >= $first ) {
				$matched[] = array(
					'part'  => absint( $this->value( $part, 'part', 0 ) ),
					'first' => $first,
					'last'  => $last,
				);
			}
		}

		return array_filter( $matched, function( $part ) { return ! empty( $part['part'] ); } );
	}


	private function get_jsonl_hadith_part_filename( $slug, $part ) {
		$config  = $this->get_jsonl_hadith_collection_config( $slug );
		$pattern = $this->value( $config, 'part_file_pattern', '' );
		return str_replace( '{part}', sprintf( '%03d', absint( $part ) ), $pattern );
	}


	private function get_jsonl_hadith_summary( $slug ) {
		$config = $this->get_jsonl_hadith_collection_config( $slug );
		if ( empty( $config ) ) {
			return new WP_Error( 'jsonl_hadith_config_missing', 'এই হাদিসগ্রন্থের কনফিগ পাওয়া যায়নি।' );
		}

		return $this->get_hadith_json( trim( $this->value( $config, 'folder', $slug ), '/' ) . '/' . $this->value( $config, 'summary_file', '' ) );
	}


	private function get_jsonl_hadith_title_bn( $slug ) {
		$config = $this->get_jsonl_hadith_collection_config( $slug );
		return $this->value( $config, 'title_bn', $slug );
	}


	private function get_jsonl_hadith_fallback_ranges( $slug ) {
		$config    = $this->get_jsonl_hadith_collection_config( $slug );
		$count     = absint( $this->value( $config, 'fallback_count', 0 ) );
		$page_size = max( 1, absint( $this->value( $config, 'fallback_page_size', 20 ) ) );
		$ranges    = array();

		for ( $start = 1; $start <= $count; $start += $page_size ) {
			$ranges[] = array(
				'start'   => $start,
				'end'     => min( $count, $start + $page_size - 1 ),
				'records' => min( $page_size, ( $count + 1 ) - $start ),
			);
		}

		return $ranges;
	}


	private function get_jsonl_hadith_fallback_parts( $slug ) {
		$config = $this->get_jsonl_hadith_collection_config( $slug );
		$parts  = $this->value( $config, 'fallback_parts', array() );
		if ( is_array( $parts ) && ! empty( $parts ) ) {
			return $parts;
		}

		$count      = absint( $this->value( $config, 'fallback_count', 0 ) );
		$part_count = absint( $this->value( $config, 'fallback_part_count', 0 ) );
		if ( ! $count || ! $part_count ) {
			return array();
		}

		$generated = array();
		$part_size = (int) ceil( $count / $part_count );
		for ( $part = 1; $part <= $part_count; $part++ ) {
			$first = ( ( $part - 1 ) * $part_size ) + 1;
			$last  = min( $count, $part * $part_size );
			if ( $first > $last ) {
				continue;
			}
			$generated[] = array(
				'part'                => $part,
				'first_hadith_number' => $first,
				'last_hadith_number'  => $last,
			);
		}

		return $generated;
	}


	private function is_bayhaqi_collection( $slug ) {
		return 'bayhaqi' === sanitize_key( $slug );
	}


	private function get_bayhaqi_collection_card() {
		$summary = $this->get_bayhaqi_summary();
		$overall = is_array( $summary ) ? (array) $this->value( $summary, 'overall', array() ) : array();
		$ranges  = is_array( $summary ) && ! empty( $summary['page_ranges'] ) && is_array( $summary['page_ranges'] ) ? $summary['page_ranges'] : array();

		return array(
			'slug'          => 'bayhaqi',
			'name_bn'       => $this->get_bayhaqi_title_bn(),
			'name_en'       => 'Maarifatus Sunan wal Athar al-Bayhaqi',
			'url'           => '/hadith/bayhaqi/',
			'hadith_count'  => absint( $this->value( $overall, 'records', 20880 ) ),
			'chapter_count' => ! empty( $ranges ) ? count( $ranges ) : 1044,
		);
	}


	private function get_bayhaqi_collection_meta() {
		$summary = $this->get_bayhaqi_summary();
		$ranges  = is_array( $summary ) && ! empty( $summary['page_ranges'] ) && is_array( $summary['page_ranges'] ) ? $summary['page_ranges'] : $this->get_bayhaqi_fallback_ranges();
		$chapters = array();

		foreach ( $ranges as $index => $range ) {
			$start = absint( $this->value( $range, 'start', 0 ) );
			$end   = absint( $this->value( $range, 'end', 0 ) );
			if ( ! $start || ! $end ) {
				continue;
			}

			$chapter_number = $index + 1;
			$chapters[] = array(
				'chapter_number'     => $chapter_number,
				'title_bn'           => 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number ),
				'title_en'           => 'Section ' . $chapter_number,
				'hadith_range'       => $start . '-' . $end,
				'hadith_range_start' => $start,
				'hadith_range_end'   => $end,
			);
		}

		$overall = is_array( $summary ) ? (array) $this->value( $summary, 'overall', array() ) : array();

		return array(
			'slug'          => 'bayhaqi',
			'name_bn'       => $this->get_bayhaqi_title_bn(),
			'name_en'       => 'Maarifatus Sunan wal Athar al-Bayhaqi',
			'title_bn'      => $this->get_bayhaqi_title_bn(),
			'title_ar'      => is_array( $summary ) ? $this->value( $summary, 'title_ar', 'معرفة السنن والآثار للبيهقي' ) : 'معرفة السنن والآثار للبيهقي',
			'hadith_count'  => absint( $this->value( $overall, 'records', 20880 ) ),
			'chapter_count' => count( $chapters ),
			'chapters'      => $chapters,
		);
	}


	private function get_bayhaqi_chapter_data( $chapter_number ) {
		$chapter_number = absint( $chapter_number );
		$meta           = $this->get_bayhaqi_collection_meta();
		$chapters       = isset( $meta['chapters'] ) && is_array( $meta['chapters'] ) ? $meta['chapters'] : array();
		$chapter        = isset( $chapters[ $chapter_number - 1 ] ) ? $chapters[ $chapter_number - 1 ] : array();
		$range          = $this->get_bayhaqi_chapter_range( $chapter_number, $chapter );

		if ( empty( $range ) ) {
			return new WP_Error( 'bayhaqi_chapter_not_found', 'বায়হাকীর এই পরিচ্ছেদ পাওয়া যায়নি।' );
		}

		$items = $this->get_bayhaqi_records_for_range( $range['start'], $range['end'] );

		return array(
			'collection_name_bn' => $this->get_bayhaqi_title_bn(),
			'collection_name_en' => 'Maarifatus Sunan wal Athar al-Bayhaqi',
			'title_bn'           => $this->value( $chapter, 'title_bn', 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number ) ),
			'chapter_number'     => $chapter_number,
			'hadith_range'       => $range['start'] . '-' . $range['end'],
			'hadith'             => $items,
		);
	}


	private function get_bayhaqi_single_data( $number ) {
		$number = absint( $number );
		if ( ! $number ) {
			return new WP_Error( 'bayhaqi_hadith_not_found', 'বায়হাকীর এই হাদিস পাওয়া যায়নি।' );
		}

		$chapter_number = (int) ceil( $number / 20 );
		$range          = array(
			'start' => ( ( $chapter_number - 1 ) * 20 ) + 1,
			'end'   => min( 20880, $chapter_number * 20 ),
		);
		$items = $this->get_bayhaqi_records_for_range( $number, $number );
		if ( empty( $items[0] ) ) {
			return new WP_Error( 'bayhaqi_hadith_not_found', 'বায়হাকীর এই হাদিস পাওয়া যায়নি।' );
		}

		$items[0]['chapter_number']   = $chapter_number;
		$items[0]['chapter_title_bn'] = 'পরিচ্ছেদ ' . $this->bn_number( $chapter_number );
		$items[0]['hadith_range']     = $range['start'] . '-' . $range['end'];

		return $items[0];
	}


	private function get_bayhaqi_chapter_range( $chapter_number, $chapter = array() ) {
		$range = $this->parse_numeric_range( $this->value( $chapter, 'hadith_range', '' ) );
		if ( ! empty( $range ) ) {
			return $range;
		}

		$chapter_number = absint( $chapter_number );
		if ( ! $chapter_number ) {
			return array();
		}

		$start = ( ( $chapter_number - 1 ) * 20 ) + 1;
		$end   = min( 20880, $chapter_number * 20 );

		return $start <= $end ? array( 'start' => $start, 'end' => $end ) : array();
	}


	private function get_bayhaqi_records_for_range( $start, $end ) {
		$start = absint( $start );
		$end   = absint( $end );
		if ( ! $start || ! $end || $start > $end ) {
			return array();
		}

		if ( $this->get_hadith_base_url() === $this->get_islam_base_url() . '/hadith' ) {
			$folder = 'bayhaqi';
			$indexed = $this->indexed_records( 'hadith/' . $folder, 'hadith_number', $start, $end );
			if ( false !== $indexed ) {
				return array_map( array( $this, 'normalize_bayhaqi_hadith_record' ), $indexed );
			}
		}

		$cache_key = 'ss_islam_bayhaqi_range_' . md5( $start . '_' . $end );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$records = array();
		foreach ( $this->get_bayhaqi_parts_for_range( $start, $end ) as $part ) {
			$text = $this->get_remote_text( $this->get_hadith_base_url() . '/bayhaqi/' . $this->get_bayhaqi_part_filename( $part['part'] ), 'bayhaqi_part_' . $part['part'] );
			if ( is_wp_error( $text ) || '' === $text ) {
				continue;
			}

			foreach ( $this->iterate_jsonl_lines( $text ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}

				$row = json_decode( $line, true );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $row ) ) {
					continue;
				}

				$number = absint( $this->value( $row, 'hadith_number', $this->value( $row, 'sequence', 0 ) ) );
				if ( $number < $start || $number > $end ) {
					continue;
				}

				$records[] = $this->normalize_bayhaqi_hadith_record( $row );
			}
			unset( $text );
		}

		usort(
			$records,
			function( $left, $right ) {
				return absint( $this->value( $left, 'hadith_number', 0 ) ) <=> absint( $this->value( $right, 'hadith_number', 0 ) );
			}
		);

		$this->set_cached_value( $cache_key, $records, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $records;
	}


	private function normalize_bayhaqi_hadith_record( $row ) {
		$number = absint( $this->value( $row, 'hadith_number', $this->value( $row, 'sequence', 0 ) ) );
		$start  = absint( $this->value( $row, 'source_range_start', 0 ) );
		$end    = absint( $this->value( $row, 'source_range_end', 0 ) );

		return array(
			'hadith_number'      => $number,
			'collection_name_bn' => $this->get_bayhaqi_title_bn(),
			'collection_name_en' => 'Maarifatus Sunan wal Athar al-Bayhaqi',
			'chapter_number'     => $start ? (int) ceil( $start / 20 ) : (int) ceil( $number / 20 ),
			'chapter_title_bn'   => $start ? 'পরিচ্ছেদ ' . $this->bn_number( (int) ceil( $start / 20 ) ) : '',
			'hadith_range'       => $start && $end ? $start . '-' . $end : '',
			'text_ar'            => $this->clean_bayhaqi_hadith_text( $this->value( $row, 'arabic_text', wp_strip_all_tags( $this->value( $row, 'arabic_html', '' ) ) ), $number ),
			'text_bn'            => $this->clean_bayhaqi_hadith_text( $this->value( $row, 'bengali_text', wp_strip_all_tags( $this->value( $row, 'bengali_html', '' ) ) ), 0 ),
			'excerpt_bn'         => $this->clean_bayhaqi_hadith_text( $this->value( $row, 'bengali_text', '' ), 0 ),
			'grade_bn'           => '',
			'narrator_bn'        => '',
			'source_url'         => $this->value( $row, 'source_url', '' ),
			'content_available'  => (bool) $this->value( $row, 'content_available', true ),
		);
	}


	private function clean_bayhaqi_hadith_text( $text, $number = 0 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		$text = preg_replace( '/\R{3,}/u', "\n\n", $text );
		if ( $number ) {
			$text = preg_replace( '/^\s*' . preg_quote( (string) $number, '/' ) . '\s*[-–—]\s*/u', '', $text );
		}

		return trim( $text );
	}


	private function get_bayhaqi_parts_for_range( $start, $end ) {
		$summary = $this->get_bayhaqi_summary();
		$parts   = is_array( $summary ) && ! empty( $summary['parts'] ) && is_array( $summary['parts'] ) ? $summary['parts'] : array();
		if ( empty( $parts ) ) {
			$parts = $this->get_bayhaqi_fallback_parts();
		}

		$matched = array();
		foreach ( $parts as $part ) {
			$first = absint( $this->value( $part, 'first_hadith_number', 0 ) );
			$last  = absint( $this->value( $part, 'last_hadith_number', 0 ) );
			if ( $first && $last && $start <= $last && $end >= $first ) {
				$matched[] = array(
					'part'  => absint( $this->value( $part, 'part', 0 ) ),
					'first' => $first,
					'last'  => $last,
				);
			}
		}

		return array_filter( $matched, function( $part ) { return ! empty( $part['part'] ); } );
	}


	private function get_bayhaqi_part_filename( $part ) {
		return 'maarifatus_sunan_wal_athar_bayhaqi_part_' . sprintf( '%03d', absint( $part ) ) . '.jsonl';
	}


	private function get_bayhaqi_summary() {
		return $this->get_hadith_json( 'bayhaqi/maarifatus_sunan_wal_athar_bayhaqi_validation_summary.json' );
	}


	private function get_bayhaqi_title_bn() {
		return 'মা‘রিফাতুস সুনানি ওয়াল-আসার লিল বায়হাকী';
	}


	private function get_bayhaqi_fallback_ranges() {
		$ranges = array();
		for ( $start = 1; $start <= 20880; $start += 20 ) {
			$ranges[] = array(
				'start'   => $start,
				'end'     => min( 20880, $start + 19 ),
				'records' => min( 20, 20881 - $start ),
			);
		}

		return $ranges;
	}


	private function get_bayhaqi_fallback_parts() {
		return array(
			array( 'part' => 1, 'first_hadith_number' => 1, 'last_hadith_number' => 2505 ),
			array( 'part' => 2, 'first_hadith_number' => 2506, 'last_hadith_number' => 4968 ),
			array( 'part' => 3, 'first_hadith_number' => 4969, 'last_hadith_number' => 7304 ),
			array( 'part' => 4, 'first_hadith_number' => 7305, 'last_hadith_number' => 9607 ),
			array( 'part' => 5, 'first_hadith_number' => 9608, 'last_hadith_number' => 11902 ),
			array( 'part' => 6, 'first_hadith_number' => 11903, 'last_hadith_number' => 14179 ),
			array( 'part' => 7, 'first_hadith_number' => 14180, 'last_hadith_number' => 16367 ),
			array( 'part' => 8, 'first_hadith_number' => 16368, 'last_hadith_number' => 18552 ),
			array( 'part' => 9, 'first_hadith_number' => 18553, 'last_hadith_number' => 20880 ),
		);
	}

}
