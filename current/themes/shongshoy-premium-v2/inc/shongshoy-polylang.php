<?php
/**
 * Polylang compatibility helpers for the Shongshoy homepage.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the site's configured default language.
 */
function shongshoy_premium_polylang_default_language() {
	if ( function_exists( 'pll_default_language' ) ) {
		return sanitize_key( (string) pll_default_language( 'slug' ) );
	}

	return '';
}

/**
 * Return a language explicitly present in the frontend URL.
 *
 * Polylang remains authoritative. This URL parser is only a defensive fallback
 * for very early requests where the Polylang API is not available yet.
 */
function shongshoy_premium_polylang_url_language() {
	$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	if ( ! is_string( $path ) || '' === $path ) {
		return '';
	}

	$path       = trim( $path, '/' );
	$home_path  = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home_path  = is_string( $home_path ) ? trim( $home_path, '/' ) : '';
	if ( '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
		$path = ltrim( substr( $path, strlen( $home_path ) ), '/' );
	}
	$parts      = '' === $path ? array() : explode( '/', $path );
	$first_part = ! empty( $parts[0] ) ? sanitize_key( (string) $parts[0] ) : '';
	$languages  = shongshoy_premium_polylang_languages();

	return $first_part && isset( $languages[ $first_part ] ) ? $first_part : '';
}

/**
 * Return the active language.
 */
function shongshoy_premium_polylang_language() {
	if ( function_exists( 'pll_current_language' ) ) {
		$current = sanitize_key( (string) pll_current_language( 'slug' ) );
		if ( '' !== $current ) {
			return $current;
		}
	}

	$url_language = shongshoy_premium_polylang_url_language();
	if ( '' !== $url_language ) {
		return $url_language;
	}

	return shongshoy_premium_polylang_default_language();
}

/**
 * Return configured Polylang languages, with the site's known languages as fallback.
 */
function shongshoy_premium_polylang_languages() {
	$languages = array();

	if ( function_exists( 'pll_languages_list' ) ) {
		$items = pll_languages_list( array( 'fields' => 'slug' ) );
		if ( is_array( $items ) ) {
			foreach ( $items as $slug ) {
				if ( ! is_string( $slug ) || '' === $slug ) {
					continue;
				}

				$lang = sanitize_key( $slug );
				$name = function_exists( 'pll_get_language' ) ? pll_get_language( $lang, 'name' ) : '';
				$languages[ $lang ] = $name ? $name : strtoupper( $lang );
			}
		}
	}

	if ( empty( $languages ) ) {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$slug   = sanitize_key( strtolower( strtok( (string) $locale, '_-' ) ) );
		$slug   = $slug ? $slug : 'en';
		$languages[ $slug ] = strtoupper( $slug );
	}

	return $languages;
}

/**
 * Build the theme_mod key used for a language-specific content setting.
 */
function shongshoy_premium_polylang_theme_mod_key( $key, $lang ) {
	return sanitize_key( $key . '_' . $lang );
}

/**
 * Content settings that may legitimately differ by language.
 */
function shongshoy_premium_polylang_content_theme_mods() {
	return apply_filters(
		'shongshoy_premium_polylang_content_theme_mods',
		array(
			'shongshoy_footer_html_1',
			'shongshoy_footer_copyright',
			'shongshoy_premium_polylang_body_font_family',
			'shongshoy_premium_polylang_body_font_size',
			'shongshoy_premium_polylang_heading_font_family',
			'shongshoy_premium_polylang_heading_font_size',
		)
	);
}

/**
 * Return a language-specific theme_mod value when one exists.
 */
function shongshoy_premium_polylang_theme_mod_value( $key, $fallback = '' ) {
	$lang = shongshoy_premium_polylang_language();
	// Use the site's language for font controls when no language plugin is active.
	if ( '' === $lang && str_starts_with( $key, 'shongshoy_premium_polylang_' ) ) {
		$lang = sanitize_key( strtok( (string) get_locale(), '_-' ) );
	}
	if ( '' === $lang ) {
		return $fallback;
	}

	$value = get_theme_mod( shongshoy_premium_polylang_theme_mod_key( $key, $lang ), null );
	if ( null !== $value && '' !== $value ) {
		return $value;
	}

	return $fallback;
}

/**
 * Apply language-specific values to selected theme_mod reads.
 */
function shongshoy_premium_register_polylang_theme_mod_filters() {
	foreach ( shongshoy_premium_polylang_content_theme_mods() as $key ) {
		add_filter(
			'theme_mod_' . $key,
			static function ( $value ) use ( $key ) {
				return shongshoy_premium_polylang_theme_mod_value( $key, $value );
			},
			20
		);
	}
}
add_action( 'after_setup_theme', 'shongshoy_premium_register_polylang_theme_mod_filters', 20 );

/**
 * Return language-specific variants for widgetized areas.
 */
function shongshoy_premium_polylang_sidebar_bases() {
	return array(
		'shongshoy_right_sidebar'                        => __( 'Right Sidebar', 'shongshoy-premium' ),
		'shongshoy_left_sidebar'                         => __( 'Left Sidebar', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_one_upper'             => __( 'Footer Sidebar One (Upper)', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_two_upper'             => __( 'Footer Sidebar Two (Upper)', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_three_upper'           => __( 'Footer Sidebar Three (Upper)', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_one'                   => __( 'Footer Sidebar One', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_two'                   => __( 'Footer Sidebar Two', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_three'                 => __( 'Footer Sidebar Three', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_four'                  => __( 'Footer Sidebar Four', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_full_width'            => __( 'Footer Sidebar Full Width', 'shongshoy-premium' ),
		'shongshoy_advertisement_above_the_footer_sidebar' => __( 'Advertisement Above The Footer', 'shongshoy-premium' ),
		'sshp-custom-area-1'                            => __( 'Homepage Custom Area 1', 'shongshoy-premium' ),
		'sshp-custom-area-2'                            => __( 'Homepage Custom Area 2', 'shongshoy-premium' ),
		'sshp-custom-area-3'                            => __( 'Homepage Custom Area 3', 'shongshoy-premium' ),
		'sshp-custom-area-4'                            => __( 'Homepage Custom Area 4', 'shongshoy-premium' ),
	);
}

/**
 * Get the active language-specific sidebar ID when it has widgets.
 */
function shongshoy_premium_polylang_sidebar_id( $base_sidebar ) {
	$lang = shongshoy_premium_polylang_language();
	if ( '' === $lang ) {
		return $base_sidebar;
	}

	$sidebars = shongshoy_premium_polylang_sidebar_bases();
	if ( ! isset( $sidebars[ $base_sidebar ] ) ) {
		return $base_sidebar;
	}

	$language_sidebar = $base_sidebar . '_' . $lang;
	return is_active_sidebar( $language_sidebar ) ? $language_sidebar : $base_sidebar;
}

/**
 * Register language-specific widget areas so sidebar/footer content can differ per language.
 */
function shongshoy_premium_register_polylang_sidebars() {
	$languages = shongshoy_premium_polylang_languages();
	$sidebars  = shongshoy_premium_polylang_sidebar_bases();

	foreach ( $languages as $lang => $language_name ) {
		foreach ( $sidebars as $base_id => $base_name ) {
			register_sidebar(
				array(
					'name'          => sprintf( '%1$s - %2$s', $base_name, $language_name ),
					'id'            => $base_id . '_' . sanitize_key( $lang ),
					'description'   => sprintf( __( 'Language-specific widgets for %1$s (%2$s). Falls back to the default area when empty.', 'shongshoy-premium' ), $base_name, $language_name ),
					'before_widget' => '<aside id="%1$s" class="widget %2$s">',
					'after_widget'  => '</aside>',
					'before_title'  => '<' . apply_filters( 'shongshoy_widget_title_markup', 'h3' ) . ' class="sj-heading"><span>',
					'after_title'   => '</span></' . apply_filters( 'shongshoy_widget_title_markup', 'h3' ) . '>',
				)
			);
		}
	}
}
add_action( 'widgets_init', 'shongshoy_premium_register_polylang_sidebars', 20 );

/**
 * Sanitize language-specific HTML entered in the Customizer.
 */
function shongshoy_premium_sanitize_polylang_html( $value ) {
	return wp_kses_post( $value );
}

/**
 * Return the language-aware site home URL without changing admin/customizer URLs.
 */
function shongshoy_premium_polylang_home_url( $lang = '' ) {
	if ( function_exists( 'pll_home_url' ) ) {
		$url = $lang ? pll_home_url( $lang ) : pll_home_url();
		if ( $url ) {
			return $url;
		}
	}

	return $lang ? home_url( '/' . sanitize_key( $lang ) . '/' ) : home_url( '/' );
}

/**
 * Register and translate a theme-owned string through Polylang when available.
 */
function shongshoy_premium_polylang_string( $name, $source, $context = 'Shongshoy Premium Homepage' ) {
	if ( function_exists( 'pll_register_string' ) ) {
		pll_register_string( $name, $source, $context );
	}

	return function_exists( 'pll__' ) ? pll__( $source ) : $source;
}

/**
 * Built-in frontend copy for the theme's language-aware templates.
 * Custom values can be supplied through the per-language UI Copy JSON field.
 */
function shongshoy_premium_polylang_ui_defaults() {
	return array(
		'taxonomy_category_kicker' => array( 'bn' => 'বিষয়ভিত্তিক সংগ্রহ', 'en' => 'Category archive', 'hi' => 'श्रेणी संग्रह' ),
		'taxonomy_tag_kicker'      => array( 'bn' => 'ট্যাগভিত্তিক সংগ্রহ', 'en' => 'Tag archive', 'hi' => 'टैग संग्रह' ),
		'taxonomy_category_intro'  => array( 'bn' => 'এই বিষয়ের অধীনে প্রকাশিত লেখাগুলো একসাথে দেখুন।', 'en' => 'Articles grouped under this topic.', 'hi' => 'इस विषय के अंतर्गत प्रकाशित लेख।' ),
		'taxonomy_tag_intro'       => array( 'bn' => 'এই ট্যাগের অধীনে প্রকাশিত লেখাগুলো একসাথে দেখুন।', 'en' => 'Articles grouped under this tag.', 'hi' => 'इस टैग के अंतर्गत प्रकाशित लेख।' ),
		'read_more'                => array( 'bn' => 'পড়ুন', 'en' => 'Read more', 'hi' => 'पढ़ें' ),
		'no_articles'              => array( 'bn' => 'এখনও এখানে কোনো লেখা প্রকাশিত হয়নি।', 'en' => 'No articles have been published here yet.', 'hi' => 'यहाँ अभी कोई लेख प्रकाशित नहीं हुआ है।' ),
		'search_title'             => array( 'bn' => 'অনুসন্ধানের ফলাফল', 'en' => 'Search results', 'hi' => 'खोज परिणाम' ),
		'search_placeholder'       => array( 'bn' => 'নতুন করে অনুসন্ধান করুন...', 'en' => 'Search again...', 'hi' => 'फिर से खोजें...' ),
		'search_button'            => array( 'bn' => 'অনুসন্ধান', 'en' => 'Search', 'hi' => 'खोजें' ),
		'opinion_kicker'           => array( 'bn' => 'সংশয়ের মতামত', 'en' => 'Shongshoy Opinions', 'hi' => 'शोंगशोय की राय' ),
		'opinion_intro'            => array( 'bn' => 'লেখকের নিজস্ব মতামত, বিশ্লেষণ ও অবস্থানের পৃথক সংগ্রহ।', 'en' => 'A collection of the author’s opinions, analysis and positions.', 'hi' => 'लेखक की राय, विश्लेषण और दृष्टिकोण का अलग संग्रह।' ),
		'opinion_read_more'        => array( 'bn' => 'পড়ুন', 'en' => 'Read', 'hi' => 'पढ़ें' ),
		'opinion_empty'            => array( 'bn' => 'এখনও কোনো মতামত প্রকাশিত হয়নি।', 'en' => 'No opinions have been published yet.', 'hi' => 'अभी तक कोई राय प्रकाशित नहीं हुई है।' ),
		'opinion_previous'         => array( 'bn' => 'আগের', 'en' => 'Previous', 'hi' => 'पिछला' ),
		'opinion_next'             => array( 'bn' => 'পরের', 'en' => 'Next', 'hi' => 'अगला' ),
		'copyright_prefix'         => array( 'bn' => 'কপিরাইট', 'en' => 'Copyright', 'hi' => 'कॉपीराइट' ),
		'copyright_suffix'         => array( 'bn' => 'সর্বসত্ত্ব মানুষের জন্য সংরক্ষিত.', 'en' => 'All rights reserved.', 'hi' => 'सर्वाधिकार सुरक्षित।', 'de' => 'Alle Rechte vorbehalten.', 'ar' => 'جميع الحقوق محفوظة.' ),
		'directory_count'          => array( 'bn' => 'লেখা', 'en' => 'articles', 'hi' => 'लेख', 'de' => 'Artikel', 'ar' => 'مقال' ),
		'author_label'            => array( 'bn' => 'লেখক:', 'en' => 'Author:', 'hi' => 'लेखक:' ),
		'published_label'         => array( 'bn' => 'প্রকাশিত:', 'en' => 'Published:', 'hi' => 'प्रकाशित:' ),
		'no_posts'                => array( 'bn' => 'কোনও পোস্ট পাওয়া যায়নি।', 'en' => 'No posts found.', 'hi' => 'कोई पोस्ट नहीं मिली।' ),
		'author_kicker'           => array( 'bn' => 'লেখকের প্রোফাইল', 'en' => 'Author profile', 'hi' => 'लेखक प्रोफ़ाइल' ),
		'author_intro'            => array( 'bn' => 'এই লেখকের প্রকাশিত লেখা, পরিচিতি ও বিষয়ভিত্তিক আগ্রহ।', 'en' => 'Published work, biography and areas of interest.', 'hi' => 'प्रकाशित लेख, परिचय और रुचि के विषय।' ),
		'author_articles'         => array( 'bn' => 'লেখকের লেখা', 'en' => 'Articles by this author', 'hi' => 'इस लेखक के लेख' ),
		'author_empty'            => array( 'bn' => 'এই লেখকের কোনো প্রকাশিত লেখা পাওয়া যায়নি।', 'en' => 'No published articles were found for this author.', 'hi' => 'इस लेखक के कोई प्रकाशित लेख नहीं मिले।' ),
		'author_country'          => array( 'bn' => 'দেশ', 'en' => 'Country', 'hi' => 'देश' ),
		'author_profession'       => array( 'bn' => 'পরিচয়', 'en' => 'Profession / identity', 'hi' => 'परिचय' ),
		'author_topics'           => array( 'bn' => 'আগ্রহের বিষয়', 'en' => 'Areas of interest', 'hi' => 'रुचि के विषय' ),
		'author_website'          => array( 'bn' => 'ওয়েবসাইট', 'en' => 'Website', 'hi' => 'वेबसाइट' ),
		'profile_about'           => array( 'bn' => 'আমার পরিচিতি', 'en' => 'About me', 'hi' => 'मेरे बारे में' ),
		'profile_active'          => array( 'bn' => 'সংশয় প্রোফাইল', 'en' => 'Shongshoy profile', 'hi' => 'शोंगशोय प्रोफ़ाइल' ),
		'profile_active_note'     => array( 'bn' => 'আপনার প্রোফাইল সক্রিয় আছে।', 'en' => 'Your profile is active.', 'hi' => 'आपकी प्रोफ़ाइल सक्रिय है।' ),
		'profile_articles'        => array( 'bn' => 'লেখা', 'en' => 'Articles', 'hi' => 'लेख' ),
		'profile_opinions'        => array( 'bn' => 'মতামত', 'en' => 'Opinions', 'hi' => 'राय' ),
		'profile_edit'            => array( 'bn' => 'প্রোফাইল সম্পাদনা', 'en' => 'Edit profile', 'hi' => 'प्रोफ़ाइल संपादित करें' ),
		'profile_logout'          => array( 'bn' => 'লগআউট', 'en' => 'Log out', 'hi' => 'लॉग आउट' ),
	);
}

/** Return only an explicitly configured JSON override, without a built-in fallback. */
function shongshoy_premium_polylang_ui_custom_text( $key ) {
	$lang   = shongshoy_premium_polylang_language();
	$custom = $lang ? get_theme_mod( 'shongshoy_premium_ui_copy_json_' . $lang, '' ) : '';
	if ( ! is_string( $custom ) || '' === trim( $custom ) ) {
		return '';
	}

	$decoded = json_decode( $custom, true );
	if ( ! is_array( $decoded ) || ! isset( $decoded[ $key ] ) || ! is_scalar( $decoded[ $key ] ) ) {
		return '';
	}

	$value = trim( (string) $decoded[ $key ] );
	return '' === $value ? '' : $value;
}

/** Return a custom or safe built-in label for the active frontend language. */
function shongshoy_premium_polylang_ui_text( $key, $fallback = '' ) {
	$lang     = shongshoy_premium_polylang_language();
	$defaults = shongshoy_premium_polylang_ui_defaults();
	$custom   = shongshoy_premium_polylang_ui_custom_text( $key );
	if ( '' !== $custom ) {
		return $custom;
	}

	return $defaults[ $key ][ $lang ] ?? $fallback;
}

function shongshoy_premium_sanitize_polylang_ui_copy_json( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	$decoded = json_decode( wp_unslash( $value ), true );
	if ( ! is_array( $decoded ) ) {
		return '';
	}
	$clean = array();
	foreach ( $decoded as $key => $item ) {
		if ( is_scalar( $item ) && preg_match( '/^[a-z0-9_]+$/', (string) $key ) ) {
			$clean[ sanitize_key( $key ) ] = sanitize_textarea_field( (string) $item );
		}
	}
	return wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/**
 * Add the current language to a homepage query explicitly.
 */
function shongshoy_premium_polylang_query_args( $args ) {
	$lang = shongshoy_premium_polylang_language();
	if ( $lang ) {
		$args['lang'] = $lang;
	}

	return $args;
}

/**
 * Resolve a term slug to the active language's term ID.
 */
function shongshoy_premium_polylang_term_id( $slug, $taxonomy = 'category' ) {
	$slug = sanitize_title( $slug );
	if ( ! $slug ) {
		return 0;
	}

	$candidates = array( $slug );
	$lang       = shongshoy_premium_polylang_language();
	if ( $lang ) {
		$base_slug = preg_replace( '/(?:[_-])' . preg_quote( sanitize_key( $lang ), '/' ) . '$/i', '', $slug );
		if ( $base_slug && $base_slug !== $slug ) {
			$candidates[] = $base_slug;
		}
	}

	foreach ( array_unique( $candidates ) as $candidate ) {
		$term = get_term_by( 'slug', $candidate, $taxonomy );
		if ( ! $term instanceof WP_Term ) {
			continue;
		}

		$term_id = (int) $term->term_id;
		if ( $lang && function_exists( 'pll_get_term' ) ) {
			$translated_id = (int) pll_get_term( $term_id, $lang );
			if ( $translated_id > 0 ) {
				$term_id = $translated_id;
			}
		}

		return $term_id;
	}

	return 0;
}

/**
 * Return the selected font families exposed in the language Customizer controls.
 */
function shongshoy_premium_polylang_font_choices() {
	return array(
		''               => __( 'Theme default', 'shongshoy-premium' ),
		'Open Sans'      => 'Open Sans',
		'Shongshoy Bangla' => 'Shongshoy Bangla',
		'Tiro Bangla'      => 'Tiro Bangla',
		'ShobujNolua'    => 'ShobujNolua',
		'Georgia'        => 'Georgia',
		'system-ui'      => 'System UI',
	);
}

/**
 * Sanitize a selected font family against the small allowlist above.
 */
function shongshoy_premium_sanitize_polylang_font_family( $value ) {
	$value = (string) $value;
	$choices = shongshoy_premium_polylang_font_choices();
	return array_key_exists( $value, $choices ) ? $value : '';
}

/**
 * Sanitize a language-specific font size in pixels. Blank means theme default.
 */
function shongshoy_premium_sanitize_polylang_font_size( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	return (string) max( 12, min( 36, absint( $value ) ) );
}

/**
 * Resolve a language-specific homepage widget area when it is populated.
 */
function shongshoy_premium_polylang_homepage_widget_area_id( $area ) {
	return shongshoy_premium_polylang_sidebar_id( $area );
}

/**
 * Resolve a Bengali category slug to its Polylang translation for the active language.
 */
function shongshoy_premium_polylang_category_id( $slug ) {
	$term = get_category_by_slug( $slug );
	if ( ! $term instanceof WP_Term ) {
		return 0;
	}

	$term_id = (int) $term->term_id;
	$lang    = shongshoy_premium_polylang_language();
	if ( $lang && function_exists( 'pll_get_term' ) ) {
		$translated_id = (int) pll_get_term( $term_id, $lang );
		if ( $translated_id > 0 ) {
			$term_id = $translated_id;
		}
	}

	return $term_id;
}

/**
 * Register homepage labels in Languages > Translations.
 */
function shongshoy_premium_register_polylang_strings() {
	if ( ! function_exists( 'pll_register_string' ) ) {
		return;
	}

	$strings = array(
		'homepage_editorial_title' => 'সম্পাদকের নির্বাচন',
		'homepage_science_title'   => 'বিজ্ঞান বিষয়ক প্রবন্ধ',
		'homepage_feminism_title'  => 'নারীবাদ বিষয়ক প্রবন্ধ',
		'homepage_history_title'   => 'ইতিহাস ও দর্শন',
		'homepage_religion_title'  => 'ধর্ম ও রাজনীতি',
	);

	foreach ( $strings as $name => $source ) {
		pll_register_string( $name, $source, 'Shongshoy Premium Homepage' );
	}
}
add_action( 'init', 'shongshoy_premium_register_polylang_strings', 20 );

/**
 * Simple read-only Customizer control for Polylang helper links.
 */
if ( class_exists( 'WP_Customize_Control' ) && ! class_exists( 'Shongshoy_Premium_Polylang_Info_Control' ) ) {
	class Shongshoy_Premium_Polylang_Info_Control extends WP_Customize_Control {
		/**
		 * Control type.
		 *
		 * @var string
		 */
		public $type = 'shongshoy-polylang-info';

		/**
		 * Render the control content.
		 */
		public function render_content() {
			if ( $this->label ) {
				echo '<span class="customize-control-title">' . esc_html( $this->label ) . '</span>';
			}

			if ( $this->description ) {
				echo '<div class="description">' . wp_kses_post( $this->description ) . '</div>';
			}
		}
	}
}

/**
 * Add a visible Customizer section for language homepage controls.
 *
 * The section is registered even when Polylang is temporarily inactive or
 * still finishing its bootstrap, so the Customizer never silently loses it.
 */
function shongshoy_premium_add_polylang_customizer_section( $wp_customize ) {
	if ( ! class_exists( 'WP_Customize_Control' ) ) {
		return;
	}

	$languages = shongshoy_premium_polylang_languages();

	$home_url = admin_url( 'options-reading.php' );
	$links    = '<p>' . esc_html__( 'Use the buttons below to open each language homepage in the Customizer. Homepage posts and categories must have Polylang translations to appear in that language.', 'shongshoy-premium' ) . '</p>';

	if ( empty( $languages ) ) {
		$links .= '<p><strong>' . esc_html__( 'Polylang languages were not detected yet.', 'shongshoy-premium' ) . '</strong> ' . esc_html__( 'Make sure Polylang is active and at least two languages are configured.', 'shongshoy-premium' ) . '</p>';
	} else {
		foreach ( $languages as $lang => $name ) {
			$url  = add_query_arg(
				'url',
				shongshoy_premium_polylang_home_url( $lang ),
				admin_url( 'customize.php' )
			);
			$links .= '<p><a class="button button-secondary" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( sprintf( __( 'Customize %s homepage', 'shongshoy-premium' ), $name ? $name : strtoupper( $lang ) ) ) . '</a></p>';
		}
	}

	$links .= '<p><a class="button button-secondary" href="' . esc_url( $home_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'WordPress homepage settings', 'shongshoy-premium' ) . '</a></p>';

	if ( function_exists( 'pll_current_language' ) ) {
		$links .= '<p><a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=mlang_settings' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Polylang settings', 'shongshoy-premium' ) . '</a> <a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=mlang_strings' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'String translations', 'shongshoy-premium' ) . '</a></p>';
	}

	$wp_customize->add_section(
		'shongshoy_premium_polylang',
		array(
			'title'       => __( 'Language Homepages', 'shongshoy-premium' ),
			'panel'       => 'shongshoy_premium_panel',
			'priority'    => 2,
		)
	);

	$wp_customize->add_setting(
		'shongshoy_premium_polylang_info',
		array(
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
			'transport'         => 'refresh',
		)
	);

	$wp_customize->add_control(
		new Shongshoy_Premium_Polylang_Info_Control(
			$wp_customize,
			'shongshoy_premium_polylang_info',
			array(
				'label'       => __( 'Language homepage shortcuts', 'shongshoy-premium' ),
				'description' => $links,
				'section'     => 'shongshoy_premium_polylang',
				'priority'    => 10,
			)
		)
	);

	$fields   = array(
		'shongshoy_footer_html_1'   => array(
			'label'       => __( 'Footer HTML', 'shongshoy-premium' ),
			'description' => __( 'Optional language-specific footer HTML. Leave empty to use the default footer HTML.', 'shongshoy-premium' ),
			'type'        => 'textarea',
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_html',
		),
		'shongshoy_footer_copyright' => array(
			'label'       => __( 'Footer copyright', 'shongshoy-premium' ),
			'description' => __( 'Optional language-specific footer copyright. Shortcodes and basic HTML are allowed.', 'shongshoy-premium' ),
			'type'        => 'textarea',
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_html',
		),
			'shongshoy_premium_ui_copy_json' => array(
				'label'       => __( 'Frontend UI copy (JSON)', 'shongshoy-premium' ),
				'description' => __( 'Optional JSON overrides for visible theme labels. Example: {"read_more":"Read more","search_button":"Search"}. Leave empty to use built-in language defaults.', 'shongshoy-premium' ),
				'type'        => 'textarea',
				'sanitize'    => 'shongshoy_premium_sanitize_polylang_ui_copy_json',
			),
		'shongshoy_premium_polylang_body_font_family' => array(
			'label'       => __( 'Body font family', 'shongshoy-premium' ),
			'description' => __( 'Choose a body font or leave the theme default. Bengali uses Shongshoy Bangla.', 'shongshoy-premium' ),
			'type'        => 'select',
			'choices'     => shongshoy_premium_polylang_font_choices(),
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_font_family',
		),
		'shongshoy_premium_polylang_body_font_size' => array(
			'label'       => __( 'Body font size (px)', 'shongshoy-premium' ),
			'description' => __( 'Optional body text size from 12 to 36 pixels. Leave empty to keep the theme default.', 'shongshoy-premium' ),
			'type'        => 'number',
			'input_attrs' => array( 'min' => 12, 'max' => 36, 'step' => 1 ),
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_font_size',
		),
		'shongshoy_premium_polylang_heading_font_family' => array(
			'label'       => __( 'Heading font family', 'shongshoy-premium' ),
			'description' => __( 'Choose a heading font or leave the theme default. Bengali uses Shongshoy Bangla.', 'shongshoy-premium' ),
			'type'        => 'select',
			'choices'     => shongshoy_premium_polylang_font_choices(),
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_font_family',
		),
		'shongshoy_premium_polylang_heading_font_size' => array(
			'label'       => __( 'Heading font size (px)', 'shongshoy-premium' ),
			'description' => __( 'Optional heading text size from 12 to 36 pixels. Leave empty to keep the theme default.', 'shongshoy-premium' ),
			'type'        => 'number',
			'input_attrs' => array( 'min' => 12, 'max' => 36, 'step' => 1 ),
			'sanitize'    => 'shongshoy_premium_sanitize_polylang_font_size',
		),
	);
	$priority = 30;

	foreach ( $languages as $lang => $name ) {
		$wp_customize->add_setting(
			'shongshoy_premium_polylang_heading_' . sanitize_key( $lang ),
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'refresh',
			)
		);

		$wp_customize->add_control(
			new Shongshoy_Premium_Polylang_Info_Control(
				$wp_customize,
				'shongshoy_premium_polylang_heading_' . sanitize_key( $lang ),
				array(
					'label'       => sprintf( __( '%s content', 'shongshoy-premium' ), $name ),
					'description' => sprintf( __( 'These settings apply to the %s version of the site.', 'shongshoy-premium' ), $name ),
					'section'     => 'shongshoy_premium_polylang',
					'priority'    => $priority++,
				)
			)
		);

		foreach ( $fields as $base_key => $field ) {
			$key = shongshoy_premium_polylang_theme_mod_key( $base_key, $lang );

			$wp_customize->add_setting(
				$key,
				array(
					'default'           => '',
					'sanitize_callback' => $field['sanitize'],
					'transport'         => 'refresh',
				)
			);

			$wp_customize->add_control(
				$key,
				array(
					'type'        => $field['type'],
					'label'       => $field['label'] . ' - ' . $name,
					'description' => $field['description'],
					'choices'     => $field['choices'] ?? array(),
					'input_attrs' => $field['input_attrs'] ?? array(),
					'section'     => 'shongshoy_premium_polylang',
					'priority'    => $priority++,
				)
			);
		}
	}
}
add_action( 'customize_register', 'shongshoy_premium_add_polylang_customizer_section', 35 );
