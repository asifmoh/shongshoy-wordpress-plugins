<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbSchema {
	private $collection_schema_integrated = false;

	private function is_collection_route() {
		return ! empty( $this->route ) && in_array( $this->route['type'], array( 'index', 'section' ), true );
	}

	private function collection_schema_graph() {
		$url = $this->route['canonical'];
		$home_url = function_exists( 'pll_home_url' ) && $this->current_lang() ? pll_home_url( $this->current_lang() ) : home_url( '/' );
		$items = array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => $this->localized_label( 'home_label', $this->current_lang() ), 'item' => $home_url ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => $this->localized_label( 'archive_title', $this->current_lang() ), 'item' => $this->base_url( $this->current_lang() ) ),
		);
		if ( ! empty( $this->route['term'] ) ) {
			foreach ( $this->term_path( $this->route['term'], $this->current_lang() ) as $term ) {
				$items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => $term->name, 'item' => $this->term_url( $term, $this->current_lang() ) );
			}
		}
		$page = array(
			'@type' => 'CollectionPage', '@id' => $url . '#webpage', 'url' => $url,
			'name' => $this->route['title'], 'description' => $this->route_seo_description(),
			'inLanguage' => str_replace( '_', '-', $this->route_locale() ),
			'breadcrumb' => array( '@id' => $url . '#breadcrumb' ),
		);
		$image = $this->route_image();
		if ( $image ) { $page['image'] = $image; }
		return array( 'WebPage' => $page, 'BreadcrumbList' => array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items ) );
	}

	public function rank_math_collection_schema( $data ) {
		if ( ! is_array( $data ) || ! $this->is_collection_route() || empty( $this->settings()['schema_enabled'] ) ) { return $data; }
		$graph = $this->collection_schema_graph();
		foreach ( array( 'WebPage', 'BreadcrumbList' ) as $key ) {
			$data[ $key ] = array_merge( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array(), $graph[ $key ] );
		}
		$this->collection_schema_integrated = true;
		return $data;
	}

	private function schema_copy_defaults() {
		$defaults = array(
			'bn' => array(
				'name'                   => 'সংশয় জ্ঞানকোষ - Skeptic Rationalist Encyclopedia',
				'description'            => 'বিজ্ঞানমনস্কতা, সংশয়বাদ, যুক্তিবাদ ও প্রমাণনির্ভর গবেষণার আলোকে ধর্ম, দর্শন, ইতিহাস, বিজ্ঞান ও সমাজসম্পর্কিত ধারণা, দাবি ও বিতর্কের সমালোচনামূলক বিশ্লেষণ।',
				'genre'                  => 'গবেষণা, সমালোচনামূলক বিশ্লেষণ, যুক্তিবাদ ও বিজ্ঞানমনস্কতা',
				'audience'               => 'গবেষক, শিক্ষার্থী, মুক্তচিন্তক ও সাধারণ পাঠক',
				'learning_resource_type' => 'গবেষণা ও সমালোচনামূলক বিশ্লেষণ',
				'educational_level'      => 'মধ্যম থেকে উচ্চতর',
			),
			'en' => array(
				'name'                   => 'Shongshoy Knowledge Base - Skeptic Rationalist Encyclopedia',
				'description'            => 'Research-based articles and critical analysis of ideas, claims and debates in religion, philosophy, history, science and society through rational, evidence-based inquiry.',
				'genre'                  => 'Research, critical analysis, rationalism and scientific skepticism',
				'audience'               => 'Researchers, students, critical thinkers and general readers',
				'learning_resource_type' => 'Research and critical analysis',
				'educational_level'      => 'Intermediate to advanced',
			),
			'ar' => array(
				'name' => 'موسوعة شونشوي',
				'description' => 'قراءات نقدية موثّقة في الدين والفلسفة والتاريخ والعلوم والمجتمع.',
				'genre' => 'البحث والنقد والتفكير العلمي',
				'audience' => 'الباحثون والطلاب والقراء المهتمون بالتفكير النقدي',
				'learning_resource_type' => 'بحث وتحليل نقدي',
				'educational_level' => 'متوسط إلى متقدم',
			),
			'de' => array(
				'name' => 'Wissensdatenbank von Shongshoy',
				'description' => 'Quellen und kritische Analysen zu Religion, Philosophie, Geschichte, Wissenschaft und Gesellschaft.',
				'genre' => 'Forschung, Quellenkritik und wissenschaftliche Skepsis',
				'audience' => 'Forschende, Studierende und interessierte Leserinnen und Leser',
				'learning_resource_type' => 'Recherche und kritische Analyse',
				'educational_level' => 'Mittelstufe bis Fortgeschrittene',
			),
			'hi' => array(
				'name'                   => 'शोंगशोय ज्ञानकोश - Skeptic Rationalist Encyclopedia',
				'description'            => 'तर्क और प्रमाण-आधारित शोध के माध्यम से धर्म, दर्शन, इतिहास, विज्ञान और समाज से जुड़े विचारों, दावों और बहसों का आलोचनात्मक विश्लेषण।',
				'genre'                  => 'शोध, आलोचनात्मक विश्लेषण, तर्कवाद और वैज्ञानिक संशयवाद',
				'audience'               => 'शोधकर्ता, विद्यार्थी, आलोचनात्मक विचारक और सामान्य पाठक',
				'learning_resource_type' => 'शोध और आलोचनात्मक विश्लेषण',
				'educational_level'      => 'मध्यम से उन्नत',
			),
		);

		foreach ( array_keys( $defaults ) as $lang ) {
			$legacy_json = get_theme_mod( 'shongshoy_premium_ui_copy_json_' . $lang, '' );
			$legacy_json = is_string( $legacy_json ) ? json_decode( $legacy_json, true ) : array();
			if ( is_array( $legacy_json ) ) {
				foreach ( array_keys( $defaults[ $lang ] ) as $key ) {
					if ( ! empty( $legacy_json[ 'schema_' . $key ] ) && is_scalar( $legacy_json[ 'schema_' . $key ] ) ) {
						$defaults[ $lang ][ $key ] = sanitize_textarea_field( (string) $legacy_json[ 'schema_' . $key ] );
					}
				}
			}
		}

		$legacy_enabled = get_theme_mod( 'shongshoy_premium_kb_schema_enabled', null );
		return array( 'enabled' => null === $legacy_enabled ? 1 : (int) (bool) $legacy_enabled, 'copy' => $defaults );
	}

	private function schema_language_keys( array $settings = array() ) {
		$keys = array( 'bn', 'en', 'hi', 'ar', 'de' );
		if ( ! empty( $settings['languages'] ) ) {
			$keys = array_merge( $keys, array_map( 'sanitize_key', explode( ',', (string) $settings['languages'] ) ) );
		}
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) ) { $keys = array_merge( $keys, $available ); }
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $keys ) ) ) );
	}

	private function schema_copy( $lang = '' ) {
		$settings = $this->settings();
		$defaults = $this->schema_copy_defaults();
		$copy     = isset( $settings['schema_copy'] ) && is_array( $settings['schema_copy'] ) ? $settings['schema_copy'] : array();
		$lang     = $lang ? sanitize_key( $lang ) : $this->current_lang();
		$lang     = $lang ?: 'bn';
		$value    = isset( $copy[ $lang ] ) && is_array( $copy[ $lang ] ) ? $copy[ $lang ] : array();
		$fallback = $copy['default'] ?? array();
		$base     = $defaults['copy'][ $lang ] ?? $defaults['copy']['bn'];
		foreach ( array_keys( $base ) as $key ) {
			if ( ! isset( $value[ $key ] ) || '' === trim( (string) $value[ $key ] ) ) {
				$value[ $key ] = $fallback[ $key ] ?? $base[ $key ];
			}
		}
		return $value;
	}

	private $article_graph_id = 0;
    public function notice_article_graph( $authors, $post ) {
        if ( doing_action( 'wp_head' ) && $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
            $this->article_graph_id = (int) $post->ID;
        }
        return $authors;
    }
    public function output_schema() {
        if ( $this->article_graph_id && (int) ( $this->route['post']->ID ?? 0 ) === $this->article_graph_id ) return;
		if ( is_admin() || empty( $this->settings()['schema_enabled'] ) || empty( $this->route ) || in_array( $this->route['type'], array( 'search', 'not_found' ), true ) ) {
			return;
		}
		if ( $this->is_collection_route() ) {
			if ( ! $this->collection_schema_integrated ) {
				echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array_values( $this->collection_schema_graph() ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
			}
			return;
		}
		if ( ! empty( $this->route['post'] ) && post_password_required( $this->route['post'] ) ) {
			return;
		}
		$lang  = $this->current_lang();
		$copy  = $this->schema_copy( $lang );
		$title = ! empty( $this->route['title'] ) ? $this->route['title'] : $copy['name'];
		$description = ! empty( $this->route['description'] ) ? wp_trim_words( wp_strip_all_tags( $this->route['description'] ), 45, '' ) : $copy['description'];
		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'WebPage',
			'@id'         => $this->route['canonical'] . '#kb-resource',
			'url'         => $this->route['canonical'],
			'name'        => $title,
			'description' => $description,
			'genre'       => $copy['genre'],
			'audience'    => array( '@type' => 'Audience', 'audienceType' => $copy['audience'] ),
			'mainEntity'  => array(
				'@type'               => 'CreativeWork',
				'learningResourceType' => $copy['learning_resource_type'],
				'interactivityType'   => 'active',
				'educationalLevel'    => $copy['educational_level'],
			),
			'publisher'   => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
		);
		if ( $lang ) { $schema['inLanguage'] = sanitize_text_field( $lang ); }
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
	}
}
