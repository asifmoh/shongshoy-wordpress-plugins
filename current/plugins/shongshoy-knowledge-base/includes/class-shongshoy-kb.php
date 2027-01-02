<?php
/**
 * Main plugin class.
 *
 * @package ShongshoyKB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shongshoy_KB {
	const POST_TYPE = 'knowledgebase';
	const TAXONOMY  = 'knowledgebase_cat';
	const OPTION    = 'ss_kb_settings';

	private const ARTICLE_ORDER_PAGE = 'ss-kb-article-order';
	private const CATEGORY_ORDER_PAGE = 'ss-kb-category-order';
	private const ARTICLE_ORDER_LIMIT = 2000;
	private const TERM_ORDER_LIMIT = 1000;
	private const MANUAL_ORDER_META = '_ss_kb_manual_posts';

	private static $instance = null;
	private $route = null;
	private $settings_cache = null;

	use ShongshoyKbRouting, ShongshoyKbRendering, ShongshoyKbData, ShongshoyKbSeo, ShongshoyKbAdmin, ShongshoyKbOrder, ShongshoyKbSchema, ShongshoyKbCategories, ShongshoyKbOrderAdmin, ShongshoyKbCache;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function activate() {
		update_option( 'ss_kb_needs_rewrite_flush', 1, false );
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	private function __construct() {
		$this->boot_order_hooks();
		$this->boot_category_hooks();
		$this->boot_order_admin_hooks();
		$this->boot_cache_hooks();
		add_action( 'init', array( $this, 'register_content_types' ), 8 );
		add_action( 'init', array( $this, 'add_rewrite_rules' ), 20 );
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
		add_action( 'init', array( $this, 'register_shortcodes' ) );
		add_action( 'parse_request', array( $this, 'detect_kb_request' ), 1 );
		add_action( 'parse_query', array( $this, 'claim_kb_query' ), 1 );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_filter( 'post_type_link', array( $this, 'post_type_link' ), 9999, 2 );
		add_filter( 'term_link', array( $this, 'term_link' ), 9999, 3 );
		add_filter( 'redirect_canonical', array( $this, 'redirect_canonical' ), 1, 2 );
		add_action( 'wp', array( $this, 'prepare_seo_context' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_search_request' ), 0 );
		add_action( 'template_redirect', array( $this, 'prepare_share_print_context' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_legacy' ), 1 );
		add_action( 'template_redirect', array( $this, 'prepare_route' ), 2 );
		add_action( 'template_redirect', array( $this, 'prepare_native_toc_runtime' ), 3 );
		add_filter( 'template_include', array( $this, 'template_include' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_ss_kb_search_suggestions', array( $this, 'ajax_search_suggestions' ) );
		add_action( 'wp_ajax_nopriv_ss_kb_search_suggestions', array( $this, 'ajax_search_suggestions' ) );
		add_action( 'rest_api_init', array( $this, 'register_search_suggestions' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'admin_notice_basepress_active' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_edit_link' ), 90 );
		add_filter( 'document_title_parts', array( $this, 'document_title_parts' ), 20 );
		add_filter( 'rank_math/frontend/title', array( $this, 'rank_math_title' ), 20 );
		add_filter( 'rank_math/frontend/description', array( $this, 'rank_math_description' ), 20 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'rank_math_canonical' ), 20 );
		add_filter( 'rank_math/opengraph/url', array( $this, 'rank_math_canonical' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/image', array( $this, 'rank_math_image' ), 20 );
		add_filter( 'rank_math/opengraph/twitter/image', array( $this, 'rank_math_image' ), 20 );
		add_filter( 'rank_math/opengraph/facebook/og_locale', array( $this, 'rank_math_locale' ), 20 );
		add_filter( 'rank_math/json_ld', array( $this, 'rank_math_collection_schema' ), 99 );
		add_filter( 'rank_math/frontend/robots', array( $this, 'rank_math_robots' ), 20 );
		add_filter( 'wp_robots', array( $this, 'kb_robots' ), 20 );
		add_filter( 'jetpack_seo_meta_tags', array( $this, 'jetpack_meta_tags' ), 30 );
		add_filter( 'jetpack_open_graph_base_tags', array( $this, 'jetpack_social_context' ), 30 );
		add_filter( 'jetpack_open_graph_tags', array( $this, 'jetpack_social_tags' ), 30 );
		add_filter( 'jetpack_og_default_site_image', array( $this, 'jetpack_site_image' ), 30, 2 );
		add_filter( 'jetpack_canonical_url', array( $this, 'jetpack_archive_canonical' ), 30 );
		add_action( 'wp_head', array( $this, 'output_fallback_seo' ), 99 );
		add_filter( 'jetpack_seo_schema_article_authors', array( $this, 'notice_article_graph' ), 99, 2 );
        add_action( 'wp_head', array( $this, 'output_schema' ), 12 );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 20, 2 );
		add_filter( 'jetpack_sitemap_post_types', array( $this, 'deduplicate_sitemap_types' ), 99 );
		add_filter( 'pll_translation_url', array( $this, 'polylang_translation_url' ), 20, 2 );
		add_filter( 'pll_get_new_term_translation_link', array( $this, 'polylang_new_term_translation_link' ), 20, 5 );
	}

	public function defaults() {
		$basepress = get_option( 'basepress_settings', array() );
		$basepress = is_array( $basepress ) ? $basepress : array();

		return array(
			'base_slug'             => 'kb',
			'legacy_slugs'          => 'shongshoy-knowledge-base',
			'hidden_root_slugs'     => 'shongshoy-knowledgebase,knowledgebase,basepress',
			'enable_legacy_redirect'=> 1,
			'language_routes'       => 1,
			'languages'             => 'en,hi',
			'breadcrumb_home_label' => ! empty( $basepress['breadcrumbs_kb_name'] ) ? $basepress['breadcrumbs_kb_name'] : 'জ্ঞানকোষ',
			'archive_title'         => 'জ্ঞানকোষ',
			'archive_intro'         => 'সংশয়ের জ্ঞানকোষে গুরুত্বপূর্ণ বিষয়ভিত্তিক প্রবন্ধ, প্রশ্নোত্তর ও রেফারেন্সভিত্তিক লেখা এক জায়গায় সাজানো আছে।',
			'search_placeholder'    => ! empty( $basepress['search_field_placeholder'] ) ? $basepress['search_field_placeholder'] : 'জ্ঞানকোষে খুঁজুন',
			'archive_copy'          => array(
				'default' => array(
					'archive_title'         => 'জ্ঞানকোষ',
					'archive_intro'         => 'সংশয়ের জ্ঞানকোষে গুরুত্বপূর্ণ বিষয়ভিত্তিক প্রবন্ধ, প্রশ্নোত্তর ও রেফারেন্সভিত্তিক লেখা এক জায়গায় সাজানো আছে।',
					'breadcrumb_home_label' => ! empty( $basepress['breadcrumbs_kb_name'] ) ? $basepress['breadcrumbs_kb_name'] : 'জ্ঞানকোষ',
					'search_placeholder'    => ! empty( $basepress['search_field_placeholder'] ) ? $basepress['search_field_placeholder'] : 'জ্ঞানকোষে খুঁজুন',
				),
				'bn'      => array(
					'archive_title'         => 'জ্ঞানকোষ',
					'archive_intro'         => 'সংশয়ের জ্ঞানকোষে গুরুত্বপূর্ণ বিষয়ভিত্তিক প্রবন্ধ, প্রশ্নোত্তর ও রেফারেন্সভিত্তিক লেখা এক জায়গায় সাজানো আছে।',
					'breadcrumb_home_label' => ! empty( $basepress['breadcrumbs_kb_name'] ) ? $basepress['breadcrumbs_kb_name'] : 'জ্ঞানকোষ',
					'search_placeholder'    => ! empty( $basepress['search_field_placeholder'] ) ? $basepress['search_field_placeholder'] : 'জ্ঞানকোষে খুঁজুন',
				),
				'en'      => array(
					'archive_title'         => 'Knowledge Base',
					'archive_intro'         => 'Shongshoy Knowledge Base brings together topic-based essays, questions and reference-focused articles in one place.',
					'breadcrumb_home_label' => 'Knowledge Base',
					'search_placeholder'    => 'Search Knowledge Base',
				),
				'ar' => array(
					'archive_title' => 'موسوعة شونشوي',
					'archive_intro' => 'اختر موضوعًا أو ابحث عن سؤال في الدين والفلسفة والعلوم وحقوق الإنسان. يضم كل قسم تعريفًا بالموضوع وروابط إلى مواده المتاحة.',
					'breadcrumb_home_label' => 'الموسوعة',
					'search_placeholder' => 'ابحث في الموضوعات والمقالات',
				),
				'de' => array(
					'archive_title' => 'Wissensdatenbank',
					'archive_intro' => 'Erkunden Sie Fragen zu Religion, Philosophie, Wissenschaft und Menschenrechten. Wählen Sie ein Thema oder suchen Sie nach einem Begriff.',
					'breadcrumb_home_label' => 'Wissensdatenbank',
					'search_placeholder' => 'Themen und Beiträge durchsuchen',
				),
				'hi'      => array(
					'archive_title'         => 'ज्ञानकोश',
					'archive_intro'         => 'शोंगशोय ज्ञानकोश में विषय-आधारित लेख, प्रश्नोत्तर और संदर्भ-आधारित सामग्री एक जगह रखी गई है।',
					'breadcrumb_home_label' => 'ज्ञानकोश',
					'search_placeholder'    => 'ज्ञानकोश में खोजें',
				),
			),
			'posts_order'           => $this->map_basepress_order( $basepress['posts_orderby'] ?? '' ),
			'section_post_limit'    => isset( $basepress['section_post_limit'] ) ? (int) $basepress['section_post_limit'] : 48,
			'layout_max_width'      => 1560,
			'sidebar_width'         => 320,
			'layout_gap'            => 14,
			'outer_padding'         => 10,
			'hero_padding'          => 28,
			'article_title_size'    => 34,
			'content_font_size'     => 20,
			'content_line_height'   => 1.9,
			'card_title_size'       => 20,
			'sidebar_title_size'    => 19,
			'sidebar_item_size'     => 17,
			'search_font_size'      => 18,
			'featured_image_mode'   => 'natural',
			'featured_image_ratio'  => '1024x550',
			'featured_image_fit'    => 'contain',
			'featured_image_max_height' => 540,
			'footnote_indent'       => 34,
			'card_post_count'       => 5,
			'sidebar_post_count'    => 8,
			'show_search'           => isset( $basepress['show_search_submit'] ) ? 1 : 1,
			'show_breadcrumbs'      => 1,
			'show_sidebar'          => ( isset( $basepress['sidebar_position'] ) && 'none' === $basepress['sidebar_position'] ) ? 0 : 1,
			'show_section_count'    => isset( $basepress['show_section_post_count'] ) ? (int) (bool) $basepress['show_section_post_count'] : 1,
			'show_icons'            => isset( $basepress['show_post_icon'] ) ? (int) (bool) $basepress['show_post_icon'] : 1,
			'show_card_posts'       => 1,
			'show_sidebar_posts'    => 1,
			'sidebar_collapsible'   => 1,
			'expand_current_branch' => 1,
			'show_author'           => 1,
			'show_reading_time'     => 1,
			'show_share_buttons'    => 1,
			'show_comments'         => 1,
			'show_toc'              => 1,
			'show_related'          => 1,
			'show_adjacent'         => 1,
			'show_updated_date'     => 1,
			'enable_sitemap'        => 1,
			'category_icons'        => "মানবাধিকার বিষয়ক=⚖\nযুক্তিবাদ সম্পর্কিত=∴\nযুক্তি বনাম কুযুক্তি/ফ্যালাসি=⊗\nদার্শনিক সমস্যাবলি=◇\nমহাবিশ্বের উদ্ভব সম্পর্কিত=✦\nপ্রাণের উদ্ভব সম্পর্কিত=☘\nবিবর্তন তত্ত্ব সম্পর্কিত=⟳\nনাস্তিকতা বিষয়ক=⊘\nধর্মহীন নৈতিক নাস্তিক=◌\nইসলামে দার্শনিক সমস্যাবলি=☾",
			'meta_description'      => 'সংশয়ের জ্ঞানকোষ: ধর্ম, দর্শন, বিজ্ঞান, ইতিহাস ও সমাজ নিয়ে তথ্যভিত্তিক বাংলা প্রবন্ধের সংগ্রহ।',
			'schema_enabled'        => $this->schema_copy_defaults()['enabled'],
			'schema_copy'           => $this->schema_copy_defaults()['copy'],
		);
	}

	private function map_basepress_order( $order ) {
		if ( 'date_desc' === $order ) {
			return 'date_desc';
		}
		if ( 'date_asc' === $order ) {
			return 'date_asc';
		}
		return 'menu_title';
	}

	public function maybe_flush_rewrite_rules() {
		$stored_version = get_option( 'ss_kb_version' );
		if ( get_option( 'ss_kb_needs_rewrite_flush' ) || SHONGSHOY_KB_VERSION !== $stored_version ) {
			delete_option( 'ss_kb_needs_rewrite_flush' );
			update_option( 'ss_kb_version', SHONGSHOY_KB_VERSION, false );
			$saved = get_option( self::OPTION, array() );
			if ( version_compare( (string) $stored_version, '1.4.9', '<' ) && is_array( $saved ) && 'ratio' === ( $saved['featured_image_mode'] ?? '' ) && 'contain' === ( $saved['featured_image_fit'] ?? '' ) ) {
				$saved['featured_image_mode'] = 'natural';
				update_option( self::OPTION, $saved, false );
				$this->settings_cache = null;
			}
			flush_rewrite_rules( false );
		}
	}

	public function settings() {
		if ( null === $this->settings_cache ) {
			$saved = get_option( self::OPTION, array() );
			$this->settings_cache = wp_parse_args( is_array( $saved ) ? $saved : array(), $this->defaults() );
			$this->settings_cache['archive_copy'] = $this->merge_archive_copy_defaults( $this->settings_cache );
		}
		return $this->settings_cache;
	}

	private function merge_archive_copy_defaults( array $settings ) {
		$defaults = $this->defaults();
		$copy     = isset( $settings['archive_copy'] ) && is_array( $settings['archive_copy'] ) ? $settings['archive_copy'] : array();
		$fallback = array(
			'archive_title'         => $settings['archive_title'] ?? $defaults['archive_title'],
			'archive_intro'         => $settings['archive_intro'] ?? $defaults['archive_intro'],
			'breadcrumb_home_label' => $settings['breadcrumb_home_label'] ?? $defaults['breadcrumb_home_label'],
			'search_placeholder'    => $settings['search_placeholder'] ?? $defaults['search_placeholder'],
		);
		foreach ( $this->archive_copy_language_keys( $settings ) as $lang ) {
			$lang = $lang ? sanitize_key( $lang ) : 'default';
			if ( ! isset( $copy[ $lang ] ) || ! is_array( $copy[ $lang ] ) ) {
				$copy[ $lang ] = array();
			}
			foreach ( $fallback as $key => $value ) {
				if ( ! isset( $copy[ $lang ][ $key ] ) || '' === trim( (string) $copy[ $lang ][ $key ] ) ) {
					$copy[ $lang ][ $key ] = $defaults['archive_copy'][ $lang ][ $key ] ?? $defaults['archive_copy']['default'][ $key ] ?? $value;
				}
			}
			foreach ( $this->interface_copy_defaults( $lang ) as $key => $value ) {
				if ( ! isset( $copy[ $lang ][ $key ] ) || '' === trim( (string) $copy[ $lang ][ $key ] ) ) {
					$copy[ $lang ][ $key ] = $value;
				}
			}
		}
		return $copy;
	}

	/**
	 * Built-in UI labels used when an administrator has not entered a custom value.
	 * Existing Archive Copy settings remain the source of truth when populated.
	 */
	private function interface_copy_defaults( $lang ) {
		$labels = array(
			'bn' => array(
				'home_label' => 'মূলপাতা', 'subsections_label' => 'উপবিভাগ', 'articles_label' => 'প্রবন্ধসমূহ',
				'search_label' => 'অনুসন্ধান', 'search_button_label' => 'খুঁজুন', 'no_results_label' => 'কোনো ফলাফল পাওয়া যায়নি।',
				'archive_kicker' => 'জ্ঞানকোষ', 'count_label' => 'লেখা', 'published_label' => 'প্রকাশিত:', 'author_label' => 'লেখক:', 'reading_label' => 'মিনিট পড়া',
				'previous_label' => 'আগের লেখা', 'next_label' => 'পরের লেখা', 'related_label' => 'সম্পর্কিত লেখা',
				'toc_label' => 'সূচিপত্র', 'open_close_label' => 'খুলুন/বন্ধ করুন', 'article_kicker' => 'জ্ঞানকোষ প্রবন্ধ',
				'section_kicker' => 'জ্ঞানকোষ বিভাগ', 'no_suggestions_label' => 'কোনো সাজেশন পাওয়া যায়নি',
			),
			'en' => array(
				'home_label' => 'Home', 'subsections_label' => 'Subsections', 'articles_label' => 'Articles',
				'search_label' => 'Search', 'search_button_label' => 'Search', 'no_results_label' => 'No results found.',
				'archive_kicker' => 'Knowledge Base', 'count_label' => 'articles', 'published_label' => 'Published:', 'author_label' => 'Author:', 'reading_label' => 'min read',
				'previous_label' => 'Previous article', 'next_label' => 'Next article', 'related_label' => 'Related articles',
				'toc_label' => 'Table of Contents', 'open_close_label' => 'Open/close', 'article_kicker' => 'Knowledge Base Article',
				'section_kicker' => 'Knowledge Base Section', 'no_suggestions_label' => 'No suggestions found',
			),
			'ar' => array(
				'home_label' => 'الرئيسية',
				'subsections_label' => 'الأقسام الفرعية',
				'articles_label' => 'المقالات',
				'search_label' => 'البحث',
				'search_button_label' => 'بحث',
				'no_results_label' => 'لم نجد نتائج مطابقة. جرّب عبارة أخرى.',
				'archive_kicker' => 'دليل الموضوعات',
				'count_label' => 'مقال',
				'published_label' => 'تاريخ النشر',
				'author_label' => 'الكاتب',
				'reading_label' => 'دقائق للقراءة',
				'previous_label' => 'المقال السابق',
				'next_label' => 'المقال التالي',
				'related_label' => 'مقالات ذات صلة',
				'toc_label' => 'المحتويات',
				'open_close_label' => 'فتح أو إغلاق',
				'article_kicker' => 'مقال في الموسوعة',
				'section_kicker' => 'قسم من الموسوعة',
				'no_suggestions_label' => 'لا توجد اقتراحات مطابقة',
			),
			'de' => array(
				'home_label' => 'Startseite',
				'subsections_label' => 'Unterthemen',
				'articles_label' => 'Beiträge',
				'search_label' => 'Suche',
				'search_button_label' => 'Suchen',
				'no_results_label' => 'Keine Treffer. Versuchen Sie einen anderen Suchbegriff.',
				'archive_kicker' => 'Themenübersicht',
				'count_label' => 'Beiträge',
				'published_label' => 'Veröffentlicht am',
				'author_label' => 'Von',
				'reading_label' => 'Min. Lesezeit',
				'previous_label' => 'Vorheriger Beitrag',
				'next_label' => 'Nächster Beitrag',
				'related_label' => 'Ähnliche Beiträge',
				'toc_label' => 'Inhaltsverzeichnis',
				'open_close_label' => 'Ein- oder ausklappen',
				'article_kicker' => 'Beitrag der Wissensdatenbank',
				'section_kicker' => 'Thema der Wissensdatenbank',
				'no_suggestions_label' => 'Keine passenden Vorschläge',
			),
			'hi' => array(
				'home_label' => 'मुखपृष्ठ', 'subsections_label' => 'उपविभाग', 'articles_label' => 'लेख',
				'search_label' => 'खोज', 'search_button_label' => 'खोजें', 'no_results_label' => 'कोई परिणाम नहीं मिला।',
				'archive_kicker' => 'ज्ञानकोश', 'count_label' => 'लेख', 'published_label' => 'प्रकाशित:', 'author_label' => 'लेखक:', 'reading_label' => 'मिनट पढ़ने का समय',
				'previous_label' => 'पिछला लेख', 'next_label' => 'अगला लेख', 'related_label' => 'संबंधित लेख',
				'toc_label' => 'विषय-सूची', 'open_close_label' => 'खोलें/बंद करें', 'article_kicker' => 'ज्ञानकोश लेख',
				'section_kicker' => 'ज्ञानकोश विभाग', 'no_suggestions_label' => 'कोई सुझाव नहीं मिला',
			),
		);
		return $labels[ $lang ] ?? $labels['bn'];
	}

}
