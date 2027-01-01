<?php
/**
 * Main Islam reference browser.
 *
 * @package Shongshoy_Reference_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-routing-seo.php';
require_once __DIR__ . '/traits/trait-admin.php';
require_once __DIR__ . '/traits/trait-rendering.php';
require_once __DIR__ . '/traits/trait-hadith-data.php';
require_once __DIR__ . '/traits/trait-reference-data.php';
require_once __DIR__ . '/traits/trait-quran-data.php';
require_once __DIR__ . '/traits/trait-tafsir-data.php';
require_once __DIR__ . '/traits/trait-manthur-data.php';
require_once __DIR__ . '/traits/trait-books.php';
require_once __DIR__ . '/traits/trait-internal-links.php';
require_once __DIR__ . '/traits/trait-support.php';
require_once __DIR__ . '/traits/trait-indexed-data.php';

class Shongshoy_Reference_Library {
	use Shongshoy_Reference_Library_Routing_SEO;
	use Shongshoy_Reference_Library_Admin;
	use Shongshoy_Reference_Library_Rendering;
	use Shongshoy_Reference_Library_Hadith_Data;
	use Shongshoy_Reference_Library_Reference_Data;
	use Shongshoy_Reference_Library_Quran_Data;
	use Shongshoy_Reference_Library_Tafsir_Data;
	use Shongshoy_Reference_Library_Manthur_Data;
	use Shongshoy_Reference_Library_Books;
	use Shongshoy_Reference_Library_Internal_Links;
	use Shongshoy_Reference_Library_Support;
	use Shongshoy_Reference_Library_Indexed_Data;
	const OPTION_ISLAM_BASE_URL    = 'shongshoy_islam_base_url';
	const OPTION_HADITH_BASE_URL   = 'shongshoy_islam_hadith_base_url';
	const OPTION_QURAN_API_URL     = 'shongshoy_islam_quran_api_url';
	const OPTION_MODULES           = 'shongshoy_islam_modules';
	const OPTION_QURAN_SOURCES     = 'shongshoy_islam_quran_sources';
	const OPTION_TAFSIR_SOURCES    = 'shongshoy_islam_tafsir_sources';
	const OPTION_FATHUL_BARI_VOLUMES = 'shongshoy_islam_fathul_bari_volumes';
	const OPTION_SEO_TITLE_SUFFIX  = 'shongshoy_islam_seo_title_suffix';
	const OPTION_SEO_TITLE_TEMPLATE = 'shongshoy_islam_seo_title_template';
	const OPTION_SEO_SEPARATOR     = 'shongshoy_islam_seo_separator';
	const OPTION_SEO_DESCRIPTION_TEMPLATE = 'shongshoy_islam_seo_description_template';
	const OPTION_SEO_DEFAULT_IMAGE = 'shongshoy_islam_seo_default_image';
	const OPTION_ENABLE_SEO_HEAD   = 'shongshoy_islam_enable_seo_head';
	const OPTION_REFERENCE_SEARCH_ENABLED = 'shongshoy_islam_reference_search_enabled';
	const OPTION_REFERENCE_SEARCH_CX = 'shongshoy_islam_reference_search_cx';
	const OPTION_REFERENCE_SEARCH_PLACEHOLDER = 'shongshoy_islam_reference_search_placeholder';
	const OPTION_REFERENCE_SEARCH_TITLE = 'shongshoy_islam_reference_search_title';
	const OPTION_REFERENCE_SEARCH_GLOBAL = 'shongshoy_islam_reference_search_global';
	const OPTION_LIBRARY_SIDEBAR_ENABLED = 'shongshoy_islam_library_sidebar_enabled';
	const OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND = 'shongshoy_islam_library_sidebar_auto_expand';
	const OPTION_CACHE_HOURS       = 'shongshoy_islam_cache_hours';
	const OPTION_CACHE_MAX_MB      = 'shongshoy_islam_cache_max_mb';
	const OPTION_CACHE_SWEEP_STATE = 'shongshoy_islam_cache_sweep_state';
	const OPTION_CACHE_CLEAR_STATE = 'shongshoy_islam_cache_clear_state';
	const OPTION_CACHE_LOCK        = 'shongshoy_islam_cache_cleanup_lock';
	const OPTION_CACHE_SCHEDULE_LOCK = 'shongshoy_islam_cache_schedule_lock';
	const OPTION_CACHE_HEALTH      = 'shongshoy_islam_cache_health';
	const CACHE_CLEANUP_HOOK       = 'shongshoy_islam_cleanup_file_cache';
	const CACHE_CONTINUE_HOOK      = 'shongshoy_islam_continue_file_cache_cleanup';
	const CACHE_CRON_SCHEDULE      = 'shongshoy_islam_five_minutes';
	const OPTION_CHAPTER_LIMIT     = 'shongshoy_islam_chapter_limit';
	const OPTION_REFERENCE_GROUP_SIZE = 'shongshoy_islam_reference_group_size';
	const OPTION_TAFSIR_GROUP_SIZE    = 'shongshoy_islam_tafsir_group_size';
	const OPTION_QURTUBI_PAGE_PREFIX  = 'shongshoy_islam_qurtubi_page_prefix';
	const OPTION_QURTUBI_SUMMARY_URL  = 'shongshoy_islam_qurtubi_summary_url';
	const OPTION_QURTUBI_VOLUME_MANIFEST_URL = 'shongshoy_islam_qurtubi_volume_manifest_url';
	const OPTION_QURTUBI_AYAH_MAP_URL = 'shongshoy_islam_qurtubi_ayah_map_url';
	const OPTION_QURTUBI_TOTAL_PAGES  = 'shongshoy_islam_qurtubi_total_pages';
	const OPTION_MANTHUR_PAGE_PREFIX  = 'shongshoy_islam_manthur_page_prefix';
	const OPTION_MANTHUR_SUMMARY_URL  = 'shongshoy_islam_manthur_summary_url';
	const OPTION_MANTHUR_VOLUME_MANIFEST_URL = 'shongshoy_islam_manthur_volume_manifest_url';
	const OPTION_MANTHUR_AYAH_MAP_URL = 'shongshoy_islam_manthur_ayah_map_url';
	const OPTION_MANTHUR_TOTAL_PAGES  = 'shongshoy_islam_manthur_total_pages';
	const OPTION_BOOKS_ENABLED        = 'shongshoy_islam_books_enabled';
	const OPTION_BOOKS_BASE_SLUG      = 'shongshoy_islam_books_base_slug';
	const OPTION_BOOKS_TITLE          = 'shongshoy_islam_books_title';
	const OPTION_BOOKS_DESCRIPTION    = 'shongshoy_islam_books_description';
	const OPTION_BOOKS_CATALOG        = 'shongshoy_islam_books_catalog';
	const OPTION_BOOKS_SITEMAP        = 'shongshoy_islam_books_sitemap';
	const OPTION_BOOKS_SEARCH_ENGINE_ID = 'shongshoy_islam_books_search_engine_id';
	const OPTION_INTERNAL_LINKS_ENABLED = 'shongshoy_islam_internal_links_enabled';
	const OPTION_INTERNAL_LINKS_MAX = 'shongshoy_islam_internal_links_max';
	const OPTION_INTERNAL_LINKS_RELATED_ENABLED = 'shongshoy_islam_internal_links_related_enabled';
	const OPTION_INTERNAL_LINKS_RELATED_TITLE = 'shongshoy_islam_internal_links_related_title';
	const OPTION_INTERNAL_LINKS_RULES = 'shongshoy_islam_internal_links_rules';
	const OPTION_INTERNAL_LINKS_RULES_URL = 'shongshoy_islam_internal_links_rules_url';
	const OPTION_INCLUDE_SINGLE_HADITH_SITEMAP = 'shongshoy_islam_include_single_hadith_sitemap';
	const OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP = 'shongshoy_islam_include_single_reference_sitemap';
	const OPTION_VERSION           = 'shongshoy_reference_library_version';
	const OPTION_DATA_PREFIX       = 'shongshoy_reference_library_data_prefix';
	const DEFAULT_ISLAM_BASE_URL   = 'https://cdn.shongshoy.com';
	const DEFAULT_HADITH_BASE_URL  = '';
	const DEFAULT_QURAN_API_URL    = 'https://api.quran.com/api/v4';
	const DEFAULT_SEO_TITLE_SUFFIX = 'সংশয়';
	const DEFAULT_SEO_TITLE_TEMPLATE = '%title% %page% %sep% %sitename%';
	const DEFAULT_SEO_SEPARATOR = '|';
	const DEFAULT_SEO_DESCRIPTION_TEMPLATE = '%description%';
	const DEFAULT_REFERENCE_SEARCH_CX = 'b586ae34ef6994859';
	const DEFAULT_REFERENCE_SEARCH_PLACEHOLDER = 'কোরআন, হাদিস, তাফসীর, ফতোয়া বা বই খুঁজুন';
	const DEFAULT_REFERENCE_SEARCH_TITLE = 'রেফারেন্স লাইব্রেরি সার্চ';
	const DEFAULT_BOOKS_SEARCH_ENGINE_ID = '33d62e140f6464601';
	const DEFAULT_CACHE_HOURS      = 12;
	const DEFAULT_CACHE_MAX_MB     = 256;
	const MAX_CACHE_FILES          = 10000;
	const DEFAULT_CHAPTER_LIMIT    = 80;
	const DEFAULT_REFERENCE_GROUP_SIZE = 5;
	const DEFAULT_TAFSIR_GROUP_SIZE    = 5;
	const DEFAULT_QURTUBI_PAGE_PREFIX  = 'https://cdn.shongshoy.com/tafsir/qurtubi/qurtubi_tafsir_';
	const DEFAULT_QURTUBI_SUMMARY_URL  = 'https://cdn.shongshoy.com/tafsir/qurtubi/qurtubi_tafsir_summary.json';
	const DEFAULT_QURTUBI_VOLUME_MANIFEST_URL = 'https://cdn.shongshoy.com/tafsir/qurtubi/qurtubi_volume_manifest.json';
	const DEFAULT_QURTUBI_AYAH_MAP_URL = 'https://cdn.shongshoy.com/tafsir/qurtubi/qurtubi_ayah_page_map.json';
	const DEFAULT_QURTUBI_TOTAL_PAGES  = 7474;
	const DEFAULT_MANTHUR_PAGE_PREFIX  = 'https://cdn.shongshoy.com/tafsir/manthur/pages/';
	const DEFAULT_MANTHUR_SUMMARY_URL  = 'https://cdn.shongshoy.com/tafsir/manthur/ad_durr_al_manthur_validation_summary.json';
	const DEFAULT_MANTHUR_VOLUME_MANIFEST_URL = 'https://cdn.shongshoy.com/tafsir/manthur/ad_durr_al_manthur_volume_manifest.json';
	const DEFAULT_MANTHUR_AYAH_MAP_URL = 'https://cdn.shongshoy.com/tafsir/manthur/ad_durr_al_manthur_ayah_page_map.json';
	const DEFAULT_MANTHUR_TOTAL_PAGES  = 1;
	const DEFAULT_BOOKS_BASE_SLUG      = 'books';
	const DEFAULT_BOOKS_TITLE          = 'বই';
	const DEFAULT_BOOKS_DESCRIPTION    = 'সংশয়ের ভার্চুয়াল বইঘরে লেখকভিত্তিক মুক্ত ও রেফারেন্সধর্মী বই সাজানো থাকবে। প্রতিটি বই পরিচিতি, অধ্যায় ও পাঠ্যসহ পাঠকের জন্য পরিষ্কারভাবে উপস্থাপিত হবে।';

	private static $instance = null;
	private $current_data    = null;
	private $current_error   = null;

	private $translation_sources = array(
		array(
			'slug'     => 'en-sahih-international',
			'name_bn'  => 'Sahih International',
			'name_en'  => 'Sahih International',
			'file'     => 'quran/en-sahih-international-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-muhsin-khan',
			'name_bn'  => 'Muhsin Khan',
			'name_en'  => 'Muhsin Khan',
			'file'     => 'quran/en-muhsin-khan-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-taqi-usmani',
			'name_bn'  => 'Taqi Usmani',
			'name_en'  => 'Taqi Usmani',
			'file'     => 'quran/en-taqi-usmani-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-al-maududi',
			'name_bn'  => 'Abul Ala Maududi',
			'name_en'  => 'Abul Ala Maududi',
			'file'     => 'quran/en-al-maududi-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-pickthall',
			'name_bn'  => 'Pickthall',
			'name_en'  => 'Pickthall',
			'file'     => 'quran/quran-en-pickthall-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-yusuf-ali',
			'name_bn'  => 'Yusuf Ali',
			'name_en'  => 'Yusuf Ali',
			'file'     => 'quran/quran-en-yusufali-simple.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'en-bwb',
			'name_bn'  => 'BWB English',
			'name_en'  => 'BWB English',
			'file'     => 'quran/english-bwb-translation.json',
			'language' => 'en',
		),
		array(
			'slug'     => 'bn-taisirul-quran',
			'name_bn'  => 'তাইসিরুল কুরআন',
			'name_en'  => 'Taisirul Quran',
			'file'     => 'quran/bn-taisirul-quran-simple.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-rawai-al-bayan',
			'name_bn'  => 'রাওয়াই আল-বায়ান',
			'name_en'  => 'Rawai Al-bayan',
			'file'     => 'quran/bn-rawai-al-bayan-simple.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-sheikh-mujibur-rahman',
			'name_bn'  => 'শাইখ মুজিবুর রহমান',
			'name_en'  => 'Sheikh Mujibur Rahman',
			'file'     => 'quran/bn-sheikh-mujibur-rahman-simple.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-abu-bakr-zakaria',
			'name_bn'  => 'ড. আবু বকর মুহাম্মাদ যাকারিয়া',
			'name_en'  => 'Dr. Abu Bakr Muhammad Zakaria',
			'file'     => 'quran/dr-abu-bakr-muhammad-zakaria-simple.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-fathul-majid',
			'name_bn'  => 'ফাতহুল মাজীদ',
			'name_en'  => 'Fathul Majid',
			'file'     => 'quran/fathul-majid-bn-simple.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-mokhtasar',
			'name_bn'  => 'মুখতাসার',
			'name_en'  => 'Bengali Mokhtasar',
			'file'     => 'quran/bengali-mokhtasar.json',
			'language' => 'bn',
		),
	);

	private $tafsir_sources = array(
		array(
			'slug'     => 'bn-tafsir-ibn-kathir',
			'name_bn'  => 'তাফসীর ইবনে কাসীর',
			'name_en'  => 'Tafsir Ibn Kathir',
			'file'     => 'tafsir/kathir/{surah}.json',
			'language' => 'bn',
		),
		array(
			'slug'     => 'bn-tafsir-abu-bakr-zakaria',
			'name_bn'  => 'তাফসীর আবু বকর যাকারিয়া',
			'name_en'  => 'Tafsir Abu Bakr Zakaria',
			'file'     => 'tafsir/zakaria/{surah}.json',
			'language' => 'bn',
		),
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public static function activate() {
		$instance = self::instance();
		$instance->maybe_migrate_options( false );
		$instance->ensure_file_cache_cleanup();
		$instance->add_rewrite_rules();
		flush_rewrite_rules( false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'shongshoy_islam_cleanup_legacy_transients' );
		wp_clear_scheduled_hook( self::CACHE_CLEANUP_HOOK );
		wp_clear_scheduled_hook( self::CACHE_CONTINUE_HOOK );
		flush_rewrite_rules( false );
	}

	private function __construct() {
		add_filter( 'cron_schedules', array( $this, 'cache_cron_schedules' ) );
		add_action( 'init', array( $this, 'maybe_migrate_options' ), 1, 0 );
		add_action( 'init', array( $this, 'ensure_file_cache_cleanup' ), 2 );
		add_action( 'cron_unschedule_event_error', array( $this, 'record_cache_cron_error' ), 10, 2 );
		add_action( 'cron_reschedule_event_error', array( $this, 'record_cache_cron_error' ), 10, 2 );
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_polylang_prefixed_virtual_urls' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_legacy_urls' ), 1 );
		add_filter( 'pll_preferred_language', array( $this, 'polylang_preferred_language' ), 5, 2 );
		add_filter( 'pll_get_current_language', array( $this, 'polylang_get_current_language' ), 999 );
		add_filter( 'pll_translation_url', array( $this, 'polylang_translation_url' ), 999, 2 );
		add_filter( 'pll_the_languages_args', array( $this, 'polylang_switcher_args' ), 999 );
		add_filter( 'pll_rel_hreflang_attributes', array( $this, 'polylang_hreflang_attributes' ), 999 );
		add_filter( 'pll_home_url_black_list', array( $this, 'polylang_home_url_black_list' ) );
		add_filter( 'pll_modify_rewrite_rule', array( $this, 'polylang_modify_rewrite_rule' ), 10, 4 );
		add_filter( 'pll_check_canonical_url', array( $this, 'polylang_check_canonical_url' ), 10, 2 );
		add_filter( 'rank_math/sitemap/index', array( $this, 'rank_math_sitemap_index' ), 11 );
		add_filter( 'rank_math/frontend/disable', array( $this, 'disable_rank_math_frontend' ), 9999 );
		add_filter( 'rank_math/frontend/title', array( $this, 'rank_math_frontend_title' ), 9999 );
		add_filter( 'rank_math/frontend/description', array( $this, 'rank_math_frontend_description' ), 9999 );
		add_filter( 'rank_math/frontend/canonical', array( $this, 'rank_math_frontend_canonical' ), 9999 );
		add_filter( 'rank_math/frontend/robots', array( $this, 'rank_math_frontend_robots' ), 9999 );
		add_action( 'parse_query', array( $this, 'mark_virtual_query' ) );
		add_filter( 'posts_pre_query', array( $this, 'virtual_posts_pre_query' ), 999, 2 );
		add_filter( 'template_include', array( $this, 'template_include' ) );
		add_filter( 'pre_handle_404', array( $this, 'pre_handle_404' ), 10, 2 );
		add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect' ), 10, 2 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'document_title_parts', array( $this, 'document_title_parts' ), 9999 );
		add_filter( 'pre_get_document_title', array( $this, 'pre_get_document_title' ), 9999 );
		add_filter( 'wp_title', array( $this, 'wp_title' ), 9999, 3 );
		add_action( 'wp_head', array( $this, 'render_document_title_tag' ), 0 );
		add_action( 'wp_head', array( $this, 'disable_rank_math_head_for_virtual_pages' ), 1 );
		add_action( 'wp_head', array( $this, 'render_seo_head' ), 4 );
		add_filter( 'wp_robots', array( $this, 'virtual_robots' ), 30 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp', array( $this, 'suppress_article_extras' ), 1 );
			add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_extra_assets' ), 222 );
			add_action( 'admin_menu', array( $this, 'admin_menu' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'admin_post_shongshoy_islam_save_settings', array( $this, 'handle_save_settings' ) );
			add_action( 'admin_post_shongshoy_islam_clear_cache', array( $this, 'handle_clear_cache' ) );
			add_action( 'shongshoy_islam_cleanup_legacy_transients', array( $this, 'cleanup_legacy_remote_cache_event' ) );
			add_action( self::CACHE_CLEANUP_HOOK, array( $this, 'cleanup_file_cache_event' ) );
			add_action( self::CACHE_CONTINUE_HOOK, array( $this, 'cleanup_file_cache_event' ) );
			add_action( 'updated_option', array( $this, 'maybe_flush_rewrites' ), 10, 3 );
			add_action( 'added_option', array( $this, 'maybe_flush_rewrites_on_add' ), 10, 2 );
		}

}
