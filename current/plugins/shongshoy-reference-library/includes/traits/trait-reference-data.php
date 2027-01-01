<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Reference_Data {

	private function get_hadith_json( $path ) {
		return $this->get_remote_json( $this->get_hadith_base_url() . '/' . ltrim( $path, '/' ), 'hadith_' . $path );
	}


	private function get_fatwa_books() {
		return array(
			'taymiyya' => array(
				'slug'           => 'taymiyya',
				'title_bn'       => 'মাজমু-আল ফাতাওয়া লি-ইবনু তাইমিয়্যাহ',
				'short_title_bn' => 'ইবনে তাইমিয়্যার ফতোয়া',
				'title_en'       => 'Majmu al-Fatawa',
				'title_ar'       => 'مجموع الفتاوى لابن تيمية',
				'description_bn' => 'ইবনে তাইমিয়্যার ফতোয়া সংকলন: আরবি মূল ও বাংলা অনুবাদ।',
				'folder'         => 'fatwa/taymiyya',
			),
			'ibn-baz'  => array(
				'slug'                => 'ibn-baz',
				'title_bn'            => 'মাজমু-আল ফাতাওয়া লি-ইবনু বায',
				'short_title_bn'      => 'ইবনু বাযের ফতোয়া',
				'title_en'            => 'Majmu Fatawa Ibn Baz',
				'title_ar'            => 'مجموع الفتاوى لابن باز',
				'description_bn'      => 'শাইখ আব্দুল আযীয ইবনু বাযের ফতোয়া সংকলন: আরবি মূল ও বাংলা অনুবাদ।',
				'source_type'         => 'page_json',
				'page_base_url'       => 'https://cdn.shongshoy.com/fatwa/ibn-baz/pages/',
				'volume_manifest_url' => 'https://cdn.shongshoy.com/fatwa/ibn-baz/ibn_baz_fatawa_volume_manifest.json',
				'page_map_url'        => 'https://cdn.shongshoy.com/fatwa/ibn-baz/ibn_baz_fatawa_page_map.json',
				'summary_url'         => 'https://cdn.shongshoy.com/fatwa/ibn-baz/ibn_baz_fatawa_validation_summary.json',
				'page_file_pattern'   => 'ibn_baz_fatawa_{source}.json',
				'page_padding'        => 5,
			),
		);
	}


	private function get_fatwa_book( $slug ) {
		$books = $this->get_fatwa_books();
		$slug  = sanitize_key( $slug );
		return isset( $books[ $slug ] ) ? $books[ $slug ] : array();
	}


	private function get_fatwa_book_volumes( $slug ) {
		$slug = sanitize_key( $slug );

		if ( $this->is_fatwa_page_json_book( $slug ) ) {
			return $this->get_fatwa_page_json_volumes( $slug );
		}

		if ( 'taymiyya' !== $slug ) {
			return array();
		}

		$volume_parts = array(
			1  => array( 1, 380, array( array( 1, 1, 185 ), array( 2, 186, 380 ) ) ),
			2  => array( 1, 495, array( array( 1, 1, 243 ), array( 2, 244, 495 ) ) ),
			3  => array( 1, 430, array( array( 1, 1, 211 ), array( 2, 212, 430 ) ) ),
			4  => array( 1, 542, array( array( 1, 1, 263 ), array( 2, 264, 542 ) ) ),
			5  => array( 5, 582, array( array( 1, 5, 299 ), array( 2, 300, 582 ) ) ),
			6  => array( 5, 601, array( array( 1, 5, 209 ), array( 2, 210, 406 ), array( 3, 407, 601 ) ) ),
			7  => array( 5, 686, array( array( 1, 5, 229 ), array( 2, 230, 449 ), array( 3, 450, 686 ) ) ),
			8  => array( 7, 554, array( array( 1, 7, 270 ), array( 2, 271, 554 ) ) ),
			9  => array( 5, 319, array( array( 1, 5, 162 ), array( 2, 163, 319 ) ) ),
			10 => array( 5, 769, array( array( 1, 5, 245 ), array( 2, 246, 507 ), array( 3, 508, 769 ) ) ),
			11 => array( 5, 702, array( array( 1, 5, 236 ), array( 2, 237, 461 ), array( 3, 462, 702 ) ) ),
			12 => array( 5, 600, array( array( 1, 5, 299 ), array( 2, 300, 600 ) ) ),
			13 => array( 5, 424, array( array( 1, 5, 208 ), array( 2, 209, 424 ) ) ),
			14 => array( 1, 498, array( array( 1, 1, 242 ), array( 2, 243, 498 ) ) ),
			15 => array( 5, 452, array( array( 1, 5, 239 ), array( 2, 240, 452 ) ) ),
			16 => array( 5, 603, array( array( 1, 5, 304 ), array( 2, 305, 603 ) ) ),
			17 => array( 5, 536, array( array( 1, 5, 267 ), array( 2, 268, 536 ) ) ),
			18 => array( 5, 385, array() ),
			19 => array( 5, 311, array() ),
			20 => array( 5, 585, array() ),
			21 => array( 5, 636, array() ),
			22 => array( 5, 626, array() ),
			23 => array( 5, 414, array() ),
			24 => array( 5, 383, array() ),
			25 => array( 5, 332, array() ),
			26 => array( 5, 312, array() ),
			27 => array( 5, 511, array() ),
			28 => array( 5, 668, array() ),
			29 => array( 5, 557, array() ),
			30 => array( 5, 416, array() ),
			31 => array( 5, 386, array() ),
			32 => array( 5, 362, array() ),
			33 => array( 5, 247, array() ),
			34 => array( 5, 244, array() ),
			35 => array( 5, 431, array() ),
		);

		$volumes = array();
		foreach ( $volume_parts as $volume => $meta ) {
			$parts = array();
			$details = $this->get_fatwa_volume_details( $volume );
			foreach ( $meta[2] as $part ) {
				$parts[] = array(
					'part'               => $part[0],
					'first_printed_page' => $part[1],
					'last_printed_page'  => $part[2],
				);
			}

			$volumes[ $volume ] = array(
				'volume'             => $volume,
				'short_title_bn'     => $this->value( $details, 'short_title_bn', '' ),
				'title_bn'           => $this->value( $details, 'title_bn', '' ),
				'topic_bn'           => $this->value( $details, 'title_bn', '' ),
				'topic_range_bn'     => $this->value( $details, 'topic_range_bn', '' ),
				'first_printed_page' => $meta[0],
				'last_printed_page'  => $meta[1],
				'folder'             => 'fatwa/taymiyya/vol-' . $volume,
				'ar_pattern'         => 'majmu_al_fatawa_ar_vol_{volume}_part_{part}.jsonl',
				'bn_pattern'         => 'majmu_al_fatawa_bn_vol_{volume}_part_{part}.jsonl',
				'summary_file'        => 'majmu_al_fatawa_vol_{volume}_validation_summary.json',
				'parts'              => $parts,
			);
		}

		return $volumes;
	}


	private function get_fatwa_volume_topic( $volume ) {
		return $this->value( $this->get_fatwa_volume_details( $volume ), 'title_bn', '' );
	}


	private function get_fatwa_volume_details( $volume ) {
		$details = array(
			1  => array( 'short_title_bn' => 'তাওহীদুল উলূহিয়্যাহ', 'title_bn' => 'তাওহীদুল উলূহিয়্যাহ: ইবাদত, অনুসরণ ও শিরক-বিরোধিতা', 'topic_range_bn' => '' ),
			2  => array( 'short_title_bn' => 'তাওহীদুর রুবূবিয়্যাহ', 'title_bn' => 'তাওহীদুর রুবূবিয়্যাহ: ঈমান, রিসালাত ও ভ্রান্ত দর্শনের খণ্ডন', 'topic_range_bn' => '' ),
			3  => array( 'short_title_bn' => 'সালাফের আকীদা', 'title_bn' => 'সালাফের আকীদা: তাওহীদ, সিফাত ও শরীয়তের মূলনীতি', 'topic_range_bn' => '' ),
			4  => array( 'short_title_bn' => 'আকীদার বিস্তারিত আলোচনা', 'title_bn' => 'আকীদার বিস্তারিত আলোচনা: সালাফের মাযহাব ও সিফাত-বিষয়ক জবাব', 'topic_range_bn' => '' ),
			5  => array( 'short_title_bn' => 'আসমা ওয়া সিফাত', 'title_bn' => 'আসমা ওয়া সিফাত: আল্লাহর নাম-গুণ ও সিফাতের আয়াতসমূহ', 'topic_range_bn' => '' ),
			6  => array( 'short_title_bn' => 'আসমা ওয়া সিফাত দ্বিতীয় অংশ', 'title_bn' => 'আসমা ওয়া সিফাত দ্বিতীয় অংশ: নৈকট্য, কুরবানী ও ইলাহী গুণাবলী', 'topic_range_bn' => '' ),
			7  => array( 'short_title_bn' => 'কিতাবুল ঈমান', 'title_bn' => 'কিতাবুল ঈমান: ঈমান, ইসলাম ও দ্বীনের বাস্তবতা', 'topic_range_bn' => '' ),
			8  => array( 'short_title_bn' => 'কিতাবুল কদর', 'title_bn' => 'কিতাবুল কদর: তাকদীর, আল্লাহর কুদরত ও বান্দার কর্ম', 'topic_range_bn' => '' ),
			9  => array( 'short_title_bn' => 'মানতিক ও যুক্তিবিদ্যা', 'title_bn' => 'মানতিক ও যুক্তিবিদ্যা: গ্রিক লজিকের সমালোচনা ও শরয়ী জ্ঞানপদ্ধতি', 'topic_range_bn' => '' ),
			10 => array( 'short_title_bn' => 'ইলমুস সুলূক', 'title_bn' => 'ইলমুস সুলূক: হৃদয়ের আমল, মাকামাত ও আধ্যাত্মিক অবস্থা', 'topic_range_bn' => '' ),
			11 => array( 'short_title_bn' => 'তাসাওউফ', 'title_bn' => 'তাসাওউফ: সুফি, ফুকারা, যুহদ ও আধ্যাত্মিক পথের শরয়ী মূল্যায়ন', 'topic_range_bn' => '' ),
			12 => array( 'short_title_bn' => 'কুরআন আল্লাহর কালাম', 'title_bn' => 'কুরআন আল্লাহর কালাম: কালামুল্লাহ, কুরআন ও আকীদাগত বিতর্ক', 'topic_range_bn' => '' ),
			13 => array( 'short_title_bn' => 'মুকাদ্দিমাতুত তাফসীর', 'title_bn' => 'মুকাদ্দিমাতুত তাফসীর: তাফসীরের মূলনীতি ও কুরআন বোঝার পদ্ধতি', 'topic_range_bn' => '' ),
			14 => array( 'short_title_bn' => 'তাফসীর প্রথম অংশ', 'title_bn' => 'তাফসীর প্রথম অংশ: সূরা আল-ফাতিহা থেকে সূরা আল-আ‘রাফ', 'topic_range_bn' => '' ),
			15 => array( 'short_title_bn' => 'তাফসীর দ্বিতীয় অংশ', 'title_bn' => 'তাফসীর দ্বিতীয় অংশ: সূরা আল-আ‘রাফ থেকে সূরা আল-আহযাব', 'topic_range_bn' => '' ),
			16 => array( 'short_title_bn' => 'তাফসীর তৃতীয় অংশ', 'title_bn' => 'তাফসীর তৃতীয় অংশ: সূরা আয-যুমার থেকে সূরা আল-ইখলাস', 'topic_range_bn' => '' ),
			17 => array( 'short_title_bn' => 'তাফসীর চতুর্থ অংশ', 'title_bn' => 'তাফসীর চতুর্থ অংশ: সূরা আল-ইখলাস, ফালাক ও নাস', 'topic_range_bn' => '' ),
			18 => array( 'short_title_bn' => 'কিতাবুল হাদীস', 'title_bn' => 'হাদীস ও সুন্নাহ বিষয়ক মাসআলা', 'topic_range_bn' => 'হাদীসশাস্ত্র, সুন্নাহ, বর্ণনা, আছার এবং হাদীস সম্পর্কিত প্রশ্নোত্তর' ),
			19 => array( 'short_title_bn' => 'উসূলে ফিকহ: ইত্তিবা', 'title_bn' => 'কিতাব, সুন্নাহ ও ইজমা অনুসরণের মূলনীতি', 'topic_range_bn' => 'কিতাব, সুন্নাহ, ইজমা, ইত্তিবা, হুজ্জাহ এবং স্বপ্ন-ইসরাঈলিয়াত-গল্প নির্ভরতার সমালোচনা' ),
			20 => array( 'short_title_bn' => 'উসূলে ফিকহ: তামাঝুব', 'title_bn' => 'মাযহাব অনুসরণ ও ফিকহী মতপার্থক্যের মূলনীতি', 'topic_range_bn' => 'মাযহাব অনুসরণ, দলীলের প্রতি প্রত্যাবর্তন, আলেমদের মতভেদ এবং ইজতিহাদ-তাকলীদ সম্পর্কিত আলোচনা' ),
			21 => array( 'short_title_bn' => 'ফিকহ: পবিত্রতা', 'title_bn' => 'পবিত্রতা, পানি ও সালাতের প্রস্তুতি', 'topic_range_bn' => 'কিতাবুল ফিকহের সূচনা, ত্বহারাহ, পানির বিধান এবং সালাতের পূর্বশর্তসমূহ' ),
			22 => array( 'short_title_bn' => 'ফিকহ: সালাত', 'title_bn' => 'সালাতের বিধান ও প্রশ্নোত্তর', 'topic_range_bn' => 'সালাতের ফরযিয়াত, সময়, পদ্ধতি, সালাতের প্রভাব এবং সালাত সম্পর্কিত বিভিন্ন মাসআলা' ),
			23 => array( 'short_title_bn' => 'ফিকহ: সাহু সিজদা', 'title_bn' => 'সাহু সিজদা থেকে ওযরপ্রাপ্তদের সালাত', 'topic_range_bn' => 'সাহু সিজদা, সন্দেহের মাসআলা, সালামের আগে-পরে সিজদা এবং ওযরপ্রাপ্তদের সালাত' ),
			24 => array( 'short_title_bn' => 'ফিকহ: অক্ষমদের সালাত ও যাকাত', 'title_bn' => 'অক্ষমদের সালাত থেকে যাকাত', 'topic_range_bn' => 'অক্ষমতা অবস্থায় সালাত, বসে বা ইশারায় সালাত, সালাতের ছাড় এবং যাকাত অধ্যায়ের সূচনা' ),
			25 => array( 'short_title_bn' => 'ফিকহ: যাকাত ও সাওম', 'title_bn' => 'যাকাত ও রোযার বিধান', 'topic_range_bn' => 'যাকাতের মূলনীতি, সম্পদ সম্পর্কিত বিধান, সাওম ও রমযান সংক্রান্ত মাসআলা' ),
			26 => array( 'short_title_bn' => 'ফিকহ: হাজ্জ', 'title_bn' => 'হাজ্জ ও উমরাহ বিষয়ক মাসআলা', 'topic_range_bn' => 'উমরাহর হুকুম, হাজ্জের বিধান, মানাসিক এবং সফর-ইবাদত সম্পর্কিত আলোচনা' ),
			27 => array( 'short_title_bn' => 'ফিকহ: যিয়ারত', 'title_bn' => 'যিয়ারত, মসজিদ সফর ও সংশ্লিষ্ট বিধান', 'topic_range_bn' => 'বাইতুল মাকদিস, তিন মসজিদে সফর, যিয়ারত, মাজার ও ইবাদতের উদ্দেশ্যে সফর সম্পর্কিত আলোচনা' ),
			28 => array( 'short_title_bn' => 'ফিকহ: জিহাদ', 'title_bn' => 'জিহাদ, সীমান্ত পাহারা ও যুদ্ধনীতি', 'topic_range_bn' => 'জিহাদ, রিবাত, মুসলিম সীমান্ত, যুদ্ধ, প্রতিরক্ষা এবং জিহাদ সম্পর্কিত ফিকহী মাসআলা' ),
			29 => array( 'short_title_bn' => 'ফিকহ: ক্রয়-বিক্রয়', 'title_bn' => 'লেনদেন, চুক্তি ও ক্রয়-বিক্রয়ের মূলনীতি', 'topic_range_bn' => 'আর্থিক লেনদেন, চুক্তির সিগাহ, ক্রয়-বিক্রয়, শর্ত, মালিকানা ও মুআমালাত' ),
			30 => array( 'short_title_bn' => 'সুলহ থেকে ওয়াকফ', 'title_bn' => 'মীমাংসা, সম্পত্তি অধিকার ও ওয়াকফ', 'topic_range_bn' => 'কিতাবুস সুলহ, বাড়ি-রাস্তা-দরজা সম্পর্কিত অধিকার, সম্পত্তি ব্যবহার এবং ওয়াকফ অধ্যায়ের পূর্বভাগ' ),
			31 => array( 'short_title_bn' => 'ওয়াকফ থেকে নিকাহ', 'title_bn' => 'ওয়াকফ, মসজিদ, ইজারা ও বিবাহ অধ্যায়ের সূচনা', 'topic_range_bn' => 'ওয়াকফ, মসজিদ নির্মাণ, দীর্ঘমেয়াদী ইজারা, সম্পত্তি বিক্রয় এবং নিকাহ অধ্যায়ের দিকে অগ্রসর আলোচনা' ),
			32 => array( 'short_title_bn' => 'কিতাবুন নিকাহ', 'title_bn' => 'বিবাহ, প্রেমাসক্তি ও দাম্পত্য বিধান', 'topic_range_bn' => 'নিকাহ, কামনা নিয়ন্ত্রণ, প্রেমাসক্তির চিকিৎসা, দাম্পত্য জীবন এবং বিবাহ সম্পর্কিত মাসআলা' ),
			33 => array( 'short_title_bn' => 'তালাক', 'title_bn' => 'সুন্নাহসম্মত ও বিদআতী তালাক', 'topic_range_bn' => 'তালাকে সুন্নাহ, তালাকে বিদআত, বৈধ-অবৈধ তালাক, তালাক কার্যকর হওয়া এবং পারিবারিক বিচ্ছেদ বিধান' ),
			34 => array( 'short_title_bn' => 'যিহার থেকে বিদ্রোহী যুদ্ধ', 'title_bn' => 'যিহার, কাফফারা ও আহলুল বাগয়ির বিধান', 'topic_range_bn' => 'যিহার, দাম্পত্য শপথ, কাফফারা, পারিবারিক বিধান এবং বিদ্রোহীদের বিরুদ্ধে যুদ্ধ অধ্যায়ের সূচনা' ),
			35 => array( 'short_title_bn' => 'আহলুল বাগয়ি থেকে ইকরার', 'title_bn' => 'বিদ্রোহী, শাসন, আনুগত্য ও স্বীকৃতি', 'topic_range_bn' => 'খিলাফত, রাজত্ব, শাসকের আনুগত্য, আহলুল বাগয়ির বিরুদ্ধে যুদ্ধ, বিচার ও ইকরার অধ্যায়ের সমাপ্তি' ),
		);

		$volume = absint( $volume );
		return isset( $details[ $volume ] ) ? $details[ $volume ] : array();
	}


	private function get_fatwa_volume_meta( $slug, $volume ) {
		$volumes = $this->get_fatwa_book_volumes( $slug );
		$volume  = absint( $volume );
		return isset( $volumes[ $volume ] ) ? $volumes[ $volume ] : array();
	}


	private function is_fatwa_page_available( $slug, $volume, $page ) {
		$meta = $this->get_fatwa_volume_meta( $slug, $volume );
		$page = absint( $page );
		return ! empty( $meta ) && $page >= $meta['first_printed_page'] && $page <= $meta['last_printed_page'];
	}


	private function get_fatwa_rows( $slug, $volume, $page, $language ) {
		$slug     = sanitize_key( $slug );
		$volume   = absint( $volume );
		$page     = absint( $page );
		$language = 'ar' === $language ? 'ar' : 'bn';
		$meta     = $this->get_fatwa_volume_meta( $slug, $volume );

		if ( empty( $meta ) || ! $this->is_fatwa_page_available( $slug, $volume, $page ) ) {
			return array();
		}

		if ( $this->is_fatwa_page_json_book( $slug ) ) {
			return $this->get_fatwa_page_json_rows( $slug, $meta, $page, $language );
		}

		$part = $this->get_fatwa_part_number_for_page( $slug, $volume, $page );
		if ( ! $part ) {
			return array();
		}

		$file     = $this->get_fatwa_part_file( $slug, $volume, $language, $part );
		if ( 'taymiyya' === $slug ) {
			$dataset = 'fatwa/taymiyya/vol-' . $volume . '/' . $language;
			$rows = $this->indexed_records( $dataset, 'printed_page', $page, $page, rtrim( $meta['folder'], '/' ) . '/' . $file );
			if ( false !== $rows ) {
				usort( $rows, static function( $a, $b ) { return $a['sequence'] <=> $b['sequence']; } );
				return $rows;
			}
		}
		$cache_key = 'ss_islam_fatwa_' . md5( $slug . '_' . $volume . '_' . $page . '_' . $language );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$response = $this->get_remote_text( $this->get_islam_base_url() . '/' . trim( $meta['folder'], '/' ) . '/' . $file, 'fatwa_' . $slug . '_' . $volume . '_' . $language . '_' . $part );
		if ( is_wp_error( $response ) ) {
			return array();
		}

		$rows = array();
		foreach ( $this->iterate_jsonl_lines( $response ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$row = json_decode( $line, true );
			if ( ! is_array( $row ) || JSON_ERROR_NONE !== json_last_error() ) {
				continue;
			}

			if ( $volume === absint( $this->value( $row, 'volume', 0 ) ) && $page === absint( $this->value( $row, 'printed_page', 0 ) ) ) {
				$rows[] = $row;
			}
		}
		unset( $response );

		usort(
			$rows,
			function ( $left, $right ) {
				return absint( $this->value( $left, 'sequence', 0 ) ) <=> absint( $this->value( $right, 'sequence', 0 ) );
			}
		);

		$this->set_cached_value( $cache_key, $rows, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $rows;
	}


	private function is_fatwa_page_json_book( $slug ) {
		$book = $this->get_fatwa_book( $slug );
		return 'page_json' === $this->value( $book, 'source_type', '' );
	}


	private function get_fatwa_page_json_manifest( $slug ) {
		$book = $this->get_fatwa_book( $slug );
		$url  = $this->value( $book, 'volume_manifest_url', '' );
		if ( '' === $url ) {
			return array();
		}

		$data = $this->get_remote_json_absolute( $url, 'fatwa_page_manifest_' . sanitize_key( $slug ) );
		return is_array( $data ) ? $data : array();
	}


	private function get_fatwa_page_json_volumes( $slug ) {
		$slug     = sanitize_key( $slug );
		$manifest = $this->get_fatwa_page_json_manifest( $slug );
		$rows     = $this->value( $manifest, 'volumes', array() );

		if ( empty( $rows ) && $this->is_list_array( $manifest ) ) {
			$rows = $manifest;
		}

		$volumes = array();
		foreach ( (array) $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$volume = absint( $this->first_value( array( $row ), array( 'volume', 'volume_number', 'vol', 'number' ), is_numeric( $index ) ? $index + 1 : 0 ) );
			$source_start = absint( $this->first_value( array( $row ), array( 'source_page_id_start', 'source_file_number_start', 'source_start', 'start_file_number', 'first_page', 'start_page', 'start' ), 0 ) );
			$source_end   = absint( $this->first_value( array( $row ), array( 'source_page_id_end', 'source_file_number_end', 'source_end', 'end_file_number', 'last_page', 'end_page', 'end' ), 0 ) );
			$printed_start = absint( $this->first_value( array( $row ), array( 'printed_page_start', 'printed_start', 'display_page_start' ), 1 ) );
			$printed_end   = absint( $this->first_value( array( $row ), array( 'printed_page_end', 'printed_end', 'display_page_end' ), 0 ) );

			if ( ! $volume || ! $source_start || ! $source_end ) {
				continue;
			}

			if ( ! $printed_end ) {
				$printed_end = $printed_start + max( 0, $source_end - $source_start );
			}

			if ( $printed_start > $printed_end ) {
				continue;
			}

			$book = $this->get_fatwa_book( $slug );
			$pattern = sanitize_text_field( $this->value( $row, 'source_file_pattern', $this->value( $book, 'page_file_pattern', 'ibn_baz_fatawa_NNNNN.json' ) ) );
			$volumes[ $volume ] = array(
				'volume'             => $volume,
				'short_title_bn'     => sanitize_text_field( $this->first_value( array( $row ), array( 'short_title_bn', 'short_title', 'label_bn' ), 'খণ্ড ' . $this->bn_number( $volume ) ) ),
				'title_bn'           => sanitize_text_field( $this->first_value( array( $row ), array( 'title_bn', 'title' ), '' ) ),
				'topic_bn'           => '',
				'topic_range_bn'     => '',
				'first_printed_page' => $printed_start,
				'last_printed_page'  => $printed_end,
				'source_page_start'  => $source_start,
				'source_page_end'    => $source_end,
				'page_file_pattern'  => $pattern,
				'page_base_url'      => $this->value( $book, 'page_base_url', '' ),
				'page_padding'       => absint( $this->value( $book, 'page_padding', 5 ) ),
				'source_type'        => 'page_json',
			);
		}

		ksort( $volumes, SORT_NUMERIC );
		return $volumes;
	}


	private function get_fatwa_page_json_rows( $slug, $meta, $printed_page, $language ) {
		$sources = $this->get_fatwa_page_json_sources_for_printed_page( $slug, $meta, $printed_page );
		$rows    = array();
		$index   = 0;

		foreach ( $sources as $source ) {
			$page_data = $this->get_fatwa_page_json_record( $slug, $meta, $source, $printed_page );
			if ( empty( $page_data ) ) {
				continue;
			}

			$content = 'ar' === $language ? $this->value( $page_data, 'arabic', '' ) : $this->value( $page_data, 'bangla', '' );
			if ( '' === trim( (string) $content ) ) {
				continue;
			}

			$rows[] = array(
				'volume'       => absint( $this->value( $meta, 'volume', 0 ) ),
				'printed_page' => absint( $printed_page ),
				'sequence'     => ( absint( $printed_page ) * 100 ) + $index,
				'title_bn'     => $this->value( $page_data, 'title_bn', '' ),
				'title_ar'     => $this->value( $page_data, 'title_ar', '' ),
				'content_html' => $content,
				'content_text' => wp_strip_all_tags( $content ),
				'footnotes'    => array(),
			);
			$index++;
		}

		return $rows;
	}


	private function get_fatwa_page_json_record( $slug, $meta, $source, $printed_page ) {
		$slug         = sanitize_key( $slug );
		$printed_page = absint( $printed_page );
		$source_file  = sanitize_file_name( $this->value( $source, 'source_file', '' ) );
		$source_page  = absint( $this->value( $source, 'source_page_id', 0 ) );
		if ( '' === $source_file && $source_page ) {
			$source_file = $this->get_fatwa_page_json_file_name( $meta, $source_page );
		}
		if ( '' === $source_file ) {
			return array();
		}

		$cache_key = 'ss_islam_fatwa_page_json_' . md5( $slug . '_' . $source_file );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$url  = trailingslashit( $this->value( $meta, 'page_base_url', '' ) ) . $source_file;
		$data = $this->get_remote_json_absolute( $url, 'fatwa_page_json_' . $slug . '_' . $source_file );
		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			return array();
		}

		$page = $this->normalize_fatwa_page_json( $data, $source_page, $printed_page );
		$this->set_cached_value( $cache_key, $page, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $page;
	}


	private function get_fatwa_page_json_sources_for_printed_page( $slug, $meta, $printed_page ) {
		$printed_page = absint( $printed_page );
		$volume       = absint( $this->value( $meta, 'volume', 0 ) );
		$key          = $volume . ':' . $printed_page;
		$lookup = array();
		$indexed_rows = false;
		if ( 'ibn-baz' === $slug ) {
			$manifest = $this->indexed_manifest( 'maps/ibn-baz', 'volume-page-map' );
			$indexed_rows = $this->indexed_descriptor( $manifest['volumes'][ 'vol-' . $volume ] ?? null );
		}
		if ( is_array( $indexed_rows ) ) {
			foreach ( $indexed_rows as $row ) {
				if ( $printed_page === (int) ( $row['printed_page'] ?? 0 ) ) {
					$lookup[ $key ][] = array(
						'source_page_id' => absint( $row['source_page_id'] ),
						'source_file' => sanitize_file_name( $row['source_file'] ),
					);
				}
			}
		} else {
			$lookup = $this->get_fatwa_page_json_lookup( $slug );
		}

		if ( ! empty( $lookup[ $key ] ) ) {
			return $lookup[ $key ];
		}

		$source_page = $this->get_fatwa_source_page_for_printed_page( $meta, $printed_page );
		return $source_page ? array(
			array(
				'source_page_id' => $source_page,
				'source_file'    => $this->get_fatwa_page_json_file_name( $meta, $source_page ),
			),
		) : array();
	}


	private function get_fatwa_page_json_lookup( $slug ) {
		$slug      = sanitize_key( $slug );
		$cache_key = 'ss_islam_fatwa_page_lookup_' . md5( $slug );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$book = $this->get_fatwa_book( $slug );
		$url  = $this->value( $book, 'page_map_url', '' );
		if ( '' === $url ) {
			return array();
		}

		$map  = $this->get_remote_json_absolute( $url, 'fatwa_page_map_' . $slug );
		$rows = is_array( $map ) ? $this->value( $map, 'pages', array() ) : array();
		if ( empty( $rows ) && $this->is_list_array( $map ) ) {
			$rows = $map;
		}

		$lookup = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$volume = absint( $this->value( $row, 'volume', 0 ) );
			$page   = absint( $this->value( $row, 'printed_page', 0 ) );
			$file   = sanitize_file_name( $this->value( $row, 'source_file', '' ) );
			if ( ! $volume || ! $page || '' === $file ) {
				continue;
			}
			$key = $volume . ':' . $page;
			if ( ! isset( $lookup[ $key ] ) ) {
				$lookup[ $key ] = array();
			}
			$lookup[ $key ][] = array(
				'source_page_id' => absint( $this->value( $row, 'source_page_id', 0 ) ),
				'source_file'    => $file,
			);
		}
		unset( $map, $rows );

		$this->set_cached_value( $cache_key, $lookup, HOUR_IN_SECONDS * $this->get_cache_hours() );
		return $lookup;
	}


	private function get_fatwa_source_page_for_printed_page( $meta, $printed_page ) {
		$printed_page  = absint( $printed_page );
		$printed_start = absint( $this->value( $meta, 'first_printed_page', 0 ) );
		$source_start  = absint( $this->value( $meta, 'source_page_start', 0 ) );
		if ( ! $printed_page || ! $printed_start || ! $source_start ) {
			return 0;
		}
		return $source_start + max( 0, $printed_page - $printed_start );
	}


	private function get_fatwa_page_json_file_name( $meta, $source_page ) {
		$source_page = absint( $source_page );
		$padding     = max( 1, absint( $this->value( $meta, 'page_padding', 5 ) ) );
		$pattern     = (string) $this->value( $meta, 'page_file_pattern', 'ibn_baz_fatawa_NNNNN.json' );
		$padded      = sprintf( '%0' . $padding . 'd', $source_page );

		if ( false !== strpos( $pattern, '{source}' ) ) {
			return str_replace( '{source}', $padded, $pattern );
		}

		if ( false !== strpos( $pattern, 'NNNNN' ) ) {
			return str_replace( 'NNNNN', $padded, $pattern );
		}

		return 'ibn_baz_fatawa_' . $padded . '.json';
	}


	private function normalize_fatwa_page_json( $data, $source_page, $printed_page ) {
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$data = $data['data'];
		}

		$arabic = $this->first_value( array( $data ), array( 'arabic_html', 'arabic_text', 'arabic', 'ar', 'text_ar', 'content_ar' ), '' );
		$bangla = $this->first_value( array( $data ), array( 'bengali_html', 'bangla_html', 'bengali_text', 'bangla_text', 'bangla', 'bengali', 'bn', 'text_bn', 'content_bn' ), '' );

		return array(
			'source_page'  => absint( $source_page ),
			'printed_page' => absint( $this->first_value( array( $data ), array( 'printed_page', 'display_page' ), $printed_page ) ) ?: absint( $printed_page ),
			'title_bn'     => sanitize_text_field( $this->first_value( array( $data ), array( 'title_bn', 'book_title_bn', 'heading_bn' ), '' ) ),
			'title_ar'     => sanitize_text_field( $this->first_value( array( $data ), array( 'title_ar', 'book_title_ar', 'heading_ar' ), '' ) ),
			'arabic'       => $this->strip_fatwa_embedded_bengali( $this->normalize_reference_value( $arabic, true ) ),
			'bangla'       => $this->dedupe_fatwa_repeated_text( $this->normalize_reference_value( $bangla, true ) ),
		);
	}


	private function strip_fatwa_embedded_bengali( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace( '/<hr\\b[^>]*>.*$/isu', '', $text );
		$text = preg_replace( '/<div\b[^>]*class=["\'][^"\']*(?:translation|bengali|bangla)[^"\']*["\'][^>]*>.*$/isu', '', $text );
		$text = preg_replace( '/<p\b[^>]*>\s*[\x{0980}-\x{09FF}].*$/isu', '', $text );
		if ( false === strpos( $text, '<' ) && preg_match( '/[\x{0980}-\x{09FF}]/u', $text, $match, PREG_OFFSET_CAPTURE ) ) {
			$text = substr( $text, 0, $match[0][1] );
		}
		return trim( $text );
	}


	private function dedupe_fatwa_repeated_text( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text || ! function_exists( 'mb_strlen' ) || ! function_exists( 'mb_substr' ) ) {
			return $text;
		}

		$plain = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		$length = mb_strlen( $plain, 'UTF-8' );
		if ( $length < 120 || 0 !== $length % 2 ) {
			return $text;
		}

		$half   = (int) ( $length / 2 );
		$first  = trim( mb_substr( $plain, 0, $half, 'UTF-8' ) );
		$second = trim( mb_substr( $plain, $half, null, 'UTF-8' ) );
		return ( $first && $first === $second ) ? $first : $text;
	}


	private function get_fatwa_part_number_for_page( $slug, $volume, $page ) {
		$page = absint( $page );

		foreach ( $this->get_fatwa_volume_parts( $slug, $volume ) as $part ) {
			if ( $page >= $part['first_printed_page'] && $page <= $part['last_printed_page'] ) {
				return absint( $part['part'] );
			}
		}

		return 0;
	}


	private function get_fatwa_volume_parts( $slug, $volume ) {
		$meta  = $this->get_fatwa_volume_meta( $slug, $volume );
		$parts = (array) $this->value( $meta, 'parts', array() );
		if ( ! empty( $parts ) ) {
			return $parts;
		}

		$summary = $this->get_fatwa_volume_summary( $slug, $volume );
		$parts   = array();
		foreach ( (array) $this->value( $summary, 'parts', array() ) as $part ) {
			$part_number = absint( $this->value( $part, 'part', 0 ) );
			$first_page  = absint( $this->value( $part, 'first_printed_page', 0 ) );
			$last_page   = absint( $this->value( $part, 'last_printed_page', 0 ) );
			if ( $part_number && $first_page && $last_page ) {
				$parts[] = array(
					'part'               => $part_number,
					'first_printed_page' => $first_page,
					'last_printed_page'  => $last_page,
				);
			}
		}

		if ( ! empty( $parts ) ) {
			return $parts;
		}

		return array(
			array(
				'part'               => 1,
				'first_printed_page' => absint( $this->value( $meta, 'first_printed_page', 1 ) ),
				'last_printed_page'  => absint( $this->value( $meta, 'last_printed_page', 1 ) ),
			),
		);
	}


	private function get_fatwa_volume_summary( $slug, $volume ) {
		$meta = $this->get_fatwa_volume_meta( $slug, $volume );
		if ( empty( $meta ) ) {
			return array();
		}

		$summary_file = $this->value( $meta, 'summary_file', '' );
		if ( '' === $summary_file ) {
			return array();
		}

		$summary_file = str_replace( '{volume}', sprintf( '%02d', absint( $volume ) ), $summary_file );
		$path         = trim( $this->value( $meta, 'folder', '' ), '/' ) . '/' . $summary_file;
		$response     = $this->get_remote_json( $this->get_islam_base_url() . '/' . $path, 'fatwa_summary_' . sanitize_key( $slug ) . '_' . absint( $volume ) );

		return is_wp_error( $response ) || ! is_array( $response ) ? array() : $response;
	}


	private function get_fatwa_part_file( $slug, $volume, $language, $part ) {
		$meta     = $this->get_fatwa_volume_meta( $slug, $volume );
		$language = 'ar' === $language ? 'ar' : 'bn';
		$pattern  = 'ar' === $language ? $this->value( $meta, 'ar_pattern', '' ) : $this->value( $meta, 'bn_pattern', '' );

		return str_replace(
			array( '{volume}', '{part}' ),
			array( sprintf( '%02d', absint( $volume ) ), sprintf( '%03d', absint( $part ) ) ),
			$pattern
		);
	}


	private function get_fatwa_route_base() {
		return '/islam/' . $this->get_module_route( 'fatwa' ) . '/';
	}


	private function get_fatwa_book_url( $slug ) {
		return $this->get_root_home_url( $this->get_fatwa_route_base() . sanitize_key( $slug ) . '/' );
	}


	private function get_fatwa_volume_url( $slug, $volume ) {
		return $this->get_root_home_url( $this->get_fatwa_route_base() . sanitize_key( $slug ) . '/vol-' . absint( $volume ) . '/' );
	}


	private function get_fatwa_page_url( $slug, $volume, $page ) {
		return $this->get_root_home_url( $this->get_fatwa_route_base() . sanitize_key( $slug ) . '/vol-' . absint( $volume ) . '/page-' . absint( $page ) . '/' );
	}


	private function get_fatwa_range_url( $slug, $volume, $start, $end ) {
		return $this->get_root_home_url( $this->get_fatwa_route_base() . sanitize_key( $slug ) . '/vol-' . absint( $volume ) . '/' . absint( $start ) . '-' . absint( $end ) . '/' );
	}


	private function get_fatwa_range_url_for_page( $slug, $volume, $page ) {
		$meta  = $this->get_fatwa_volume_meta( $slug, $volume );
		$range = $this->get_printed_page_range_for_page( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ), $page );
		return empty( $range ) ? $this->get_fatwa_page_url( $slug, $volume, $page ) : $this->get_fatwa_range_url( $slug, $volume, $range['start'], $range['end'] );
	}


	private function get_fathul_bari_row( $volume, $sequence, $language ) {
		$volume   = absint( $volume );
		$sequence = absint( $sequence );
		$language = 'ar' === $language ? 'ar' : 'bn';
		$meta     = $this->get_fathul_bari_volume_meta( $volume );
		if ( empty( $meta ) || $sequence < $meta['first_sequence'] || $sequence > $meta['last_sequence'] ) {
			return null;
		}

		$part = $this->get_fathul_bari_part_number_for_sequence( $volume, $sequence );
		if ( ! $part ) {
			return null;
		}

		$file     = $this->get_fathul_bari_part_file( $volume, $language, $part );
		$folder = $this->get_fathul_bari_volume_folder( $volume );
		if ( 'fathul-bari/vol-' . $volume === $folder ) {
			$rows = $this->indexed_records( $folder . '/' . $language, 'sequence', $sequence, $sequence, $folder . '/' . $file );
			if ( false !== $rows ) {
				return $rows[0] ?? null;
			}
		}
		$cache_key = 'ss_islam_fathul_' . md5( $volume . '_' . $sequence . '_' . $language );
		$cached    = $this->get_cached_value( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$response = $this->get_remote_text( $this->get_islam_base_url() . '/' . $this->get_fathul_bari_volume_folder( $volume ) . '/' . $file, 'fathul_bari_' . $volume . '_' . $language . '_' . $part );
		if ( is_wp_error( $response ) ) {
			return null;
		}

		foreach ( $this->iterate_jsonl_lines( $response ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$row = json_decode( $line, true );
			if ( ! is_array( $row ) || JSON_ERROR_NONE !== json_last_error() ) {
				continue;
			}

			if ( $sequence === absint( $this->value( $row, 'sequence', 0 ) ) && $volume === absint( $this->value( $row, 'volume', 0 ) ) ) {
				$this->set_cached_value( $cache_key, $row, HOUR_IN_SECONDS * $this->get_cache_hours() );
				return $row;
			}
		}
		unset( $response );

		$this->set_cached_value( $cache_key, null, 15 * MINUTE_IN_SECONDS );
		return null;
	}


	private function get_fathul_bari_part_number_for_sequence( $volume, $sequence ) {
		$meta     = $this->get_fathul_bari_volume_meta( $volume );
		$sequence = absint( $sequence );
		if ( empty( $meta['parts'] ) || ! is_array( $meta['parts'] ) ) {
			return 0;
		}

		foreach ( $meta['parts'] as $part ) {
			if ( $sequence >= $part['first_sequence'] && $sequence <= $part['last_sequence'] ) {
				return absint( $part['part'] );
			}
		}

		return 0;
	}


	private function get_fathul_bari_part_file( $volume, $language, $part ) {
		$language = 'ar' === $language ? 'ar' : 'bn';
		$volume   = absint( $volume );
		$part     = absint( $part );
		$meta     = $this->get_fathul_bari_volume_meta( $volume );
		$pattern  = 'ar' === $language ? $this->value( $meta, 'ar_pattern', '' ) : $this->value( $meta, 'bn_pattern', '' );

		if ( ! $pattern ) {
			$pattern = 1 === $volume ? 'fathul_bari_' . $language . '_part_{part}.jsonl' : 'fathul_bari_' . $language . '_vol_{volume}_part_{part}.jsonl';
		}

		return str_replace(
			array( '{volume}', '{part}' ),
			array( sprintf( '%02d', $volume ), sprintf( '%03d', $part ) ),
			$pattern
		);
	}


	private function get_fathul_bari_volume_folder( $volume ) {
		$meta   = $this->get_fathul_bari_volume_meta( $volume );
		$folder = $this->value( $meta, 'folder', '' );
		if ( $folder ) {
			return trim( $folder, '/' );
		}

		$folder = preg_replace( '#/vol-[0-9]+$#', '', $this->get_module_folder( 'fathul_bari' ) );
		return trim( $folder . '/vol-' . absint( $volume ), '/' );
	}


	private function get_fathul_bari_volume_meta( $volume ) {
		$volumes = $this->get_fathul_bari_volumes();
		$volume  = absint( $volume );
		return isset( $volumes[ $volume ] ) ? $volumes[ $volume ] : array();
	}


	private function is_fathul_bari_sequence_available( $volume, $sequence ) {
		$meta     = $this->get_fathul_bari_volume_meta( $volume );
		$sequence = absint( $sequence );
		return ! empty( $meta ) && $sequence >= $meta['first_sequence'] && $sequence <= $meta['last_sequence'];
	}


	private function get_fathul_bari_volumes() {
		$volumes = $this->parse_fathul_bari_volumes_text( $this->get_fathul_bari_volumes_text() );
		if ( empty( $volumes ) ) {
			$volumes = $this->parse_fathul_bari_volumes_text( $this->default_fathul_bari_volumes_text() );
		}

		return $this->apply_fathul_bari_volume_titles( $volumes );
	}


	private function apply_fathul_bari_volume_titles( $volumes ) {
		$titles = $this->get_fathul_bari_volume_titles();
		foreach ( (array) $volumes as $volume => $meta ) {
			if ( empty( $titles[ $volume ] ) ) {
				continue;
			}

			foreach ( $titles[ $volume ] as $key => $value ) {
				if ( empty( $volumes[ $volume ][ $key ] ) ) {
					$volumes[ $volume ][ $key ] = $value;
				}
			}
		}

		return $volumes;
	}


	private function get_fathul_bari_volume_titles() {
		return array(
			1  => array(
				'short_title_bn' => 'ভূমিকা, ঈমান, ইলম ও তাহারাত',
				'title_bn'       => 'ভূমিকা ও প্রাথমিক অধ্যায়: ওহীর সূচনা, ঈমান, ইলম, অজু, গোসল ও হায়য',
				'topic_range_bn' => 'মুকাদ্দিমা/ভূমিকা থেকে ওহী, ঈমান, ইলম এবং পবিত্রতার প্রথম অধ্যায়সমূহ',
			),
			2  => array(
				'short_title_bn' => 'সালাত, আযান ও জামাআত',
				'title_bn'       => 'সালাতের বিধান: ওয়াক্ত, আযান, জামাআত, সিজদা, কসর ও নফল সালাত',
				'topic_range_bn' => 'নামাযের সময়, আযান, মসজিদ, ইমামতি, সিজদা, সফরের সালাত ও বসে সালাত আদায়',
			),
			3  => array(
				'short_title_bn' => 'তাহাজ্জুদ, জানাযা, যাকাত ও হজ্জ',
				'title_bn'       => 'ইবাদতের বিস্তৃত অধ্যায়: তাহাজ্জুদ, জানাযা, যাকাত, হজ্জ, উমরা ও সফর',
				'topic_range_bn' => 'রাতের সালাত থেকে জানাযা, যাকাত, হজ্জ-উমরা এবং সফরসংক্রান্ত অধ্যায়',
			),
			4  => array(
				'short_title_bn' => 'হজ্জের পর্ব, রোজা ও লেনদেন',
				'title_bn'       => 'হজ্জ, রোজা ও মু\'আমালাত: ইহসার, সিয়াম, তারাবীহ, ইতিকাফ, ক্রয়-বিক্রয় ও ঋণ',
				'topic_range_bn' => 'হজ্জের অবশিষ্ট বিধান, রমজান-রোজা-ইতিকাফ এবং বেচাকেনা, হাওয়ালা, কাফালাহ ও ওকালত',
			),
			5  => array(
				'short_title_bn' => 'সম্পত্তি, অধিকার ও চুক্তি',
				'title_bn'       => 'মু\'আমালাত ও সম্পত্তির বিধান: কৃষি, ঋণ, জুলুম, বন্ধক, দাসমুক্তি, হিবা, সুলহ, শর্ত ও ওসিয়ত',
				'topic_range_bn' => 'চাষাবাদ, পানিসেচ, ঋণ, জবরদখল, অংশীদারিত্ব, বন্ধক, দাসমুক্তি, দান, মীমাংসা, শর্ত ও অসিয়ত',
			),
			6  => array(
				'short_title_bn' => 'জিহাদ, খুমুস ও পূর্ববর্তী জাতি',
				'title_bn'       => 'জিহাদ ও সীরাতের ভূমিকা: যুদ্ধাভিযান, খুমুস, জিযিয়া, সন্ধি, নবীগণের কাহিনি ও কুরাইশ',
				'topic_range_bn' => 'জিহাদ, যুদ্ধনীতি, গনীমত-খুমুস, জিযিয়া ও সন্ধিচুক্তি থেকে নবী-রাসূল ও কুরাইশ-সংক্রান্ত অধ্যায়',
			),
			7  => array(
				'short_title_bn' => 'সাহাবীদের ফযীলত ও মাগাযী',
				'title_bn'       => 'সাহাবীগণের মর্যাদা ও নববী সীরাত: মিরাজ, হিজরত, বদর, উহুদ, খায়বর ও মক্কা বিজয়',
				'topic_range_bn' => 'সাহাবী ও আনসারদের ফযীলত, নবুওয়াত-ইসরা-মিরাজ, প্রাথমিক ইসলাম গ্রহণ এবং প্রধান যুদ্ধাভিযান',
			),
			8  => array(
				'short_title_bn' => 'মাগাযীর শেষাংশ ও তাফসীর',
				'title_bn'       => 'মাগাযীর সমাপ্তি ও তাফসীরের সূচনা: মক্কা বিজয়-পরবর্তী অভিযান থেকে কুরআনের আয়াতসমূহের ব্যাখ্যা',
				'topic_range_bn' => 'মাগাযীর শেষ অংশ, হিজর ও বিভিন্ন অভিযান, তারপর কিতাবুত তাফসীরের সূচনা ও বিভিন্ন সূরার আয়াত ব্যাখ্যা',
			),
			9  => array(
				'short_title_bn' => 'কুরআনের ফযীলত, বিবাহ ও তালাক',
				'title_bn'       => 'কুরআনের ফযীলত ও পারিবারিক বিধান: তিলাওয়াত, বিবাহ, তালাক, খাদ্য, আকীকা ও জবেহ',
				'topic_range_bn' => 'কুরআন তিলাওয়াতের আদব ও ফযীলত, বিবাহ-দাম্পত্য, তালাক, খাদ্য, আকীকা, শিকার ও জবেহ',
			),
			10 => array(
				'short_title_bn' => 'কুরবানী, চিকিৎসা, পোশাক ও আদব',
				'title_bn'       => 'দৈনন্দিন জীবন ও আদব: কুরবানী, পানীয়, অসুস্থতা, চিকিৎসা, পোশাক, অলংকার, চুল-সৌন্দর্য ও শিষ্টাচার',
				'topic_range_bn' => 'কুরবানী, পানীয়, রোগ-চিকিৎসা, পোশাক-পরিচ্ছদ, আংটি, চুল, শারীরিক সৌন্দর্যচর্চা, কবিতা, নামকরণ ও আদব',
			),
			11 => array(
				'short_title_bn' => 'অনুমতি, দোয়া, রিকাক ও শপথ',
				'title_bn'       => 'আদব, দোয়া ও আত্মশুদ্ধি: অনুমতি গ্রহণ, সালাম, দোয়া, রিকাক, কদর, শপথ, মানত ও কাফফারা',
				'topic_range_bn' => 'ইস্তিযান, সালাম, দৈনন্দিন আদব, দোয়া-যিকর, হৃদয় নরমকারী বিষয়, তাকদীর, কসম, মানত ও কাফফারা',
			),
			12 => array(
				'short_title_bn' => 'ফারায়েয, হুদুদ, দিয়াত ও স্বপ্ন',
				'title_bn'       => 'বিচারিক ও দণ্ডবিধি অধ্যায়: উত্তরাধিকার, হুদুদ, রক্তপণ, মুরতাদ, জবরদস্তি, হিলাহ ও স্বপ্নব্যাখ্যা',
				'topic_range_bn' => 'ফারায়েয, দণ্ডবিধি, দিয়াত, মুরতাদ ও অবাধ্যদের বিধান, বাধ্যকরণ, কৌশলগত ফিকহ এবং স্বপ্নের ব্যাখ্যা',
			),
			13 => array(
				'short_title_bn' => 'ফিতনা, আহকাম ও তাওহীদ',
				'title_bn'       => 'শেষ অধ্যায়সমূহ: ফিতনা, বিচার-প্রশাসন, খবর, ই\'তিসাম, তাওহীদ এবং উপসংহার',
				'topic_range_bn' => 'ফিতনা, বিচারব্যবস্থা, প্রশাসনিক দায়িত্ব, সংবাদ গ্রহণ, কুরআন-সুন্নাহ আঁকড়ে ধরা, তাওহীদ ও ফাতহুল বারীর সমাপ্তি',
			),
		);
	}


	private function get_fathul_bari_volumes_text() {
		return (string) get_option( self::OPTION_FATHUL_BARI_VOLUMES, $this->default_fathul_bari_volumes_text() );
	}


	private function default_fathul_bari_volumes_text() {
		return implode(
			"\n",
			array(
				'1|fathul-bari/vol-1|fathul_bari_ar_part_{part}.jsonl|fathul_bari_bn_part_{part}.jsonl|1|593|3|595|1:1-93,2:94-190,3:191-290,4:291-392,5:393-494,6:495-593',
				'2|fathul-bari/vol-2|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|594|1181|3|590|1:594-710,2:711-826,3:827-942,4:943-1060,5:1061-1181',
				'3|fathul-bari/vol-3|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|1182|1804|3|625|1:1182-1284,2:1285-1387,3:1388-1491,4:1492-1595,5:1596-1698,6:1699-1804',
				'4|fathul-bari/vol-4|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|1805|2296|3|494|1:1805-1923,2:1924-2041,3:2042-2168,4:2169-2296',
				'5|fathul-bari/vol-5|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|2297|2708|3|414|1:2297-2401,2:2402-2504,3:2505-2608,4:2609-2708',
				'6|fathul-bari/vol-6|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|2709|3342|3|636|1:2709-2838,2:2839-2963,3:2964-3092,4:3093-3215,5:3216-3342',
				'7|fathul-bari/vol-7|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|3343|3861|3|521|1:3343-3443,2:3444-3548,3:3549-3651,4:3652-3755,5:3756-3861',
				'8|fathul-bari/vol-8|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|3862|4603|3|744|1:3862-3983,2:3984-4108,3:4109-4232,4:4233-4354,5:4355-4477,6:4478-4603',
				'9|fathul-bari/vol-9|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|4604|5275|3|674|1:4604-4715,2:4716-4826,3:4827-4936,4:4937-5045,5:5046-5159,6:5160-5275',
				'10|fathul-bari/vol-10|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|5276|5886|3|613|1:5276-5396,2:5397-5516,3:5517-5638,4:5639-5761,5:5762-5886',
				'11|fathul-bari/vol-11|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|5887|6501|3|617|1:5887-5990,2:5991-6094,3:6095-6193,4:6194-6295,5:6296-6397,6:6398-6501',
				'12|fathul-bari/vol-12|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|6502|6945|3|446|1:6502-6611,2:6612-6720,3:6721-6830,4:6831-6945',
				'13|fathul-bari/vol-13|fathul_bari_ar_vol_{volume}_part_{part}.jsonl|fathul_bari_bn_vol_{volume}_part_{part}.jsonl|6946|7508|3|565|1:6946-7054,2:7055-7166,3:7167-7278,4:7279-7389,5:7390-7508',
			)
		);
	}


	private function parse_fathul_bari_volumes_text( $text ) {
		$volumes = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}

			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 9 ) {
				continue;
			}

			$volume = absint( $parts[0] );
			if ( ! $volume ) {
				continue;
			}

			$volumes[ $volume ] = array(
				'volume'             => $volume,
				'folder'             => trim( sanitize_text_field( $parts[1] ), " \t\n\r\0\x0B/" ),
				'ar_pattern'         => $this->normalize_fathul_bari_file_pattern( $parts[2] ),
				'bn_pattern'         => $this->normalize_fathul_bari_file_pattern( $parts[3] ),
					'first_sequence'     => absint( $parts[4] ),
					'last_sequence'      => absint( $parts[5] ),
					'first_printed_page' => absint( $parts[6] ),
					'last_printed_page'  => absint( $parts[7] ),
					'parts'              => $this->parse_fathul_bari_parts( $parts[8] ),
					'topic_bn'           => isset( $parts[9] ) ? sanitize_text_field( $parts[9] ) : '',
				);
		}

		ksort( $volumes, SORT_NUMERIC );
		return $volumes;
	}


	private function parse_fathul_bari_parts( $value ) {
		$parts = array();
		foreach ( explode( ',', (string) $value ) as $chunk ) {
			if ( ! preg_match( '/^([0-9]+):([0-9]+)-([0-9]+)$/', trim( $chunk ), $match ) ) {
				continue;
			}

			$parts[] = array(
				'part'           => absint( $match[1] ),
				'first_sequence' => absint( $match[2] ),
				'last_sequence'  => absint( $match[3] ),
			);
		}

		return $parts;
	}


	private function normalize_fathul_bari_file_pattern( $pattern ) {
		$pattern = sanitize_text_field( (string) $pattern );
		$pattern = str_replace( array( '*part*', '*part_', '_part*' ), '_part_', $pattern );
		$pattern = preg_replace( '/\*+/', '_', $pattern );
		$pattern = preg_replace( '/_+/', '_', $pattern );

		return trim( $pattern, " \t\n\r\0\x0B/" );
	}


	private function get_generic_index_data( $module ) {
		return $this->get_islam_json( $this->get_module_folder( $module ) . '/' . $this->get_module_index_file( $module ) );
	}


	private function get_generic_single_data( $module, $slug, $item = array() ) {
		$data_path = $this->value( $item, 'data_path', '' );
		if ( ! $data_path ) {
			$data_path = $this->value( $item, 'file', '' );
		}
		if ( ! $data_path ) {
			$data_path = $this->get_module_folder( $module ) . '/' . sanitize_title( $slug ) . '.json';
		}

		return $this->get_islam_json( $data_path );
	}


	private function normalize_generic_items( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		foreach ( array( 'items', 'entries', 'books', 'chapters', 'data' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				return $data[ $key ];
			}
		}

		return $this->is_list_array( $data ) ? $data : array();
	}


	private function find_generic_item( $module, $slug ) {
		$data = $this->get_generic_index_data( $module );
		if ( is_wp_error( $data ) ) {
			return array();
		}

		foreach ( $this->normalize_generic_items( $data ) as $item ) {
			if ( $this->generic_item_slug( $item ) === $slug ) {
				return $item;
			}
		}

		return array();
	}


	private function generic_item_url( $module, $item ) {
		$url = (string) $this->value( $item, 'url', '' );
		if ( $url && 0 === strpos( $url, '/islam/' ) ) {
			return $this->get_root_home_url( trailingslashit( $url ) );
		}

		return $this->get_root_home_url( $this->get_generic_route_base( $module ) . $this->generic_item_slug( $item ) . '/' );
	}


	private function generic_item_slug( $item ) {
		foreach ( array( 'slug', 'id', 'key' ) as $key ) {
			$value = $this->value( $item, $key, '' );
			if ( '' !== (string) $value ) {
				return sanitize_title( $value );
			}
		}

		return sanitize_title( $this->generic_item_title( $item ) );
	}


	private function generic_item_title( $item ) {
		foreach ( array( 'title_bn', 'name_bn', 'title', 'name', 'heading' ) as $key ) {
			$value = $this->value( $item, $key, '' );
			if ( '' !== trim( (string) $value ) ) {
				return (string) $value;
			}
		}

		return 'ইসলাম';
	}


	private function generic_item_description( $item ) {
		foreach ( array( 'description_bn', 'excerpt_bn', 'summary_bn', 'description', 'excerpt', 'summary' ) as $key ) {
			$value = $this->value( $item, $key, '' );
			if ( '' !== trim( (string) $value ) ) {
				return wp_strip_all_tags( (string) $value );
			}
		}

		return '';
	}


	private function generic_item_content( $item ) {
		foreach ( array( 'content_bn', 'text_bn', 'body_bn', 'html', 'content', 'text', 'body' ) as $key ) {
			$value = $this->value( $item, $key, '' );
			if ( '' !== trim( (string) $value ) ) {
				return (string) $value;
			}
		}

		return '';
	}

}
