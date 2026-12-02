<?php
/**
 * Plugin Name: Shongshoy Core
 * Plugin URI: https://www.shongshoy.com/
 * Description: Persistent Shongshoy site functionality: external featured images, footnotes, native TOC, about-article metadata, SEO integrations, auth helpers, and site policy controls.
 * Version: 1.5.7
 * Author: Shongshoy
 * Text Domain: shongshoy-core
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package ShongshoyCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHONGSHOY_CORE_VERSION', '1.5.7' );
define( 'SHONGSHOY_CORE_FILE', __FILE__ );
define( 'SHONGSHOY_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHONGSHOY_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once SHONGSHOY_CORE_DIR . 'includes/trait-internal-links.php';
require_once SHONGSHOY_CORE_DIR . 'includes/class-seo-compatibility.php';
require_once SHONGSHOY_CORE_DIR . 'includes/class-opinion-redirects.php';

final class Shongshoy_Core {
	use Shongshoy_Core_Internal_Links;
	const OPTION = 'shongshoy_core_settings';

	const EXT_FI_URL   = '_ss_external_featured_image_url';
	const EXT_FI_ALT   = '_ss_external_featured_image_alt';
	const EXT_FI_TITLE = '_ss_external_featured_image_title';
	const EXT_FI_DESC  = '_ss_external_featured_image_desc';
	const EXT_FI_DUMMY = -710101;
	const LEGACY_EXT_FI_KEYS = array( 'ss_external_featured_image', '_ss_external_featured_image', 'external_featured_image', 'featured_image_url', '_featured_image_url' );

	const ABOUT_MODE   = '_ss_about_article_mode';
	const ABOUT_CUSTOM = '_ss_about_article_custom';
	const OPINION_OLD_URL = '_ss_opinion_old_url';
	const OPINION_FEATURED = '_ss_opinion_featured';
	const OPINION_AUTHOR_NAME = '_ss_opinion_author_name';
	const OPINION_AUTHOR_BIO = '_ss_opinion_author_bio';
	const OPINION_AUTHOR_NAME_BN = '_ss_opinion_author_name_bn';
	const OPINION_AUTHOR_NAME_EN = '_ss_opinion_author_name_en';
	const OPINION_AUTHOR_BIO_BN = '_ss_opinion_author_bio_bn';
	const OPINION_AUTHOR_BIO_EN = '_ss_opinion_author_bio_en';
	const AUTHOR_NAME_BN = '_ss_author_name_bn';
	const AUTHOR_NAME_EN = '_ss_author_name_en';
	const AUTHOR_BIO_BN = '_ss_author_bio_bn';
	const AUTHOR_BIO_EN = '_ss_author_bio_en';
	const OPINION_MIGRATION_MAP = 'shongshoy_core_opinion_redirects';
	const PREFERRED_SOURCES_META = '_ss_preferred_sources';

	private static $instance = null;
	private $settings = null;
	private $settings_loaded = false;
	private $footnotes = array();
	private $toc_active = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		if ( is_admin() ) {
			$this->boot_admin_hooks();
		}
		add_shortcode( 'shongshoy_preferred_sources', array( $this, 'preferred_sources_shortcode' ) );
		add_action( 'init', array( $this, 'boot' ), 20 );
	}

	private function boot_admin_hooks() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_ss_core_opinion_handoff', array( 'Shongshoy_Core_Opinion_Redirects', 'handle' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_filter( 'bulk_actions-edit-post', array( $this, 'register_opinion_bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-post', array( $this, 'handle_opinion_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'opinion_admin_notice' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_opinion_metabox' ) );
		add_action( 'save_post_opinion', array( $this, 'save_opinion_meta' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_preferred_sources_metabox' ) );
		add_action( 'save_post', array( $this, 'save_preferred_sources' ) );
		add_action( 'show_user_profile', array( $this, 'render_author_language_fields' ) );
		add_action( 'edit_user_profile', array( $this, 'render_author_language_fields' ) );
		add_action( 'personal_options_update', array( $this, 'save_author_language_fields' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_author_language_fields' ) );
	}

	public static function activate() {
		if ( ! get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
		self::register_opinion_type();
		self::request_rewrite_refresh();
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'shongshoy-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}

	public static function defaults() {
		return array(
			'compat_mode'                 => 1,
			'external_featured_image'     => 1,
			'footnotes'                   => 1,
			'toc'                         => 1,
			'about_article'               => 1,
			'seo_rankmath'                => 1,
			'video_seo'                   => 1,
			'auth_shortcodes'             => 1,
			'security_policy'             => 1,
			'performance_policy'          => 1,
			'speculation_rules'           => 0,
			'disable_xmlrpc'              => 1,
			'block_author_enum'           => 1,
			'disable_emojis'              => 1,
			'resource_hints'              => 1,
			'remove_global_styles'        => 0,
			'remove_jquery_migrate'       => 0,
			'cache_control_override'      => 0,
			'toc_auto'                    => 1,
			'toc_replace_shortcodes'      => 1,
			'toc_title'                   => 'সূচিপত্র',
			'toc_title_bn'                => 'সূচিপত্র',
			'toc_title_en'                => 'Table of Contents',
			'toc_show_bn'                 => 'দেখান',
			'toc_hide_bn'                 => 'লুকান',
			'toc_show_en'                 => 'Show',
			'toc_hide_en'                 => 'Hide',
			'toc_levels'                  => '2,3,4',
			'toc_min_headings'            => 3,
			'toc_position'                => 'before_first_heading',
			'toc_numbering'               => 'hierarchical',
			'toc_collapsible'             => 1,
			'toc_collapsed'               => 0,
			'toc_smooth_scroll'           => 1,
			'toc_scroll_offset'           => 82,
			'toc_exclude'                 => '',
			'external_image_post_types'   => 'post,page,knowledgebase',
			'about_post_types'            => 'post,knowledgebase,opinion',
			'toc_post_types'              => 'post,page,knowledgebase,bp_article',
			'default_og_image'            => 'https://assets.shongshoy.com/2022/07/shongshoy_1200x630.png',
			'site_locale'                 => 'bn_BD',
			'default_about_html'          => self::default_about_html(),
			'auth_login_slug'             => 'shongshoy-login',
			'auth_register_slug'          => 'shongshoy-registration',
			'opinion_enabled'             => 1,
			'opinion_disclaimer'          => self::default_opinion_disclaimer(),
			'internal_links'              => 0,
			'internal_links_max'          => 5,
			'internal_links_post_types'   => 'post,knowledgebase,bp_article,opinion',
			'internal_links_rules_json'   => "[]",
			'internal_links_rules_url'    => '',
			'preferred_sources_post_types' => 'post,knowledgebase,opinion,page',
			'preferred_sources_json'      => "[]",
			// Math rendering is opt-in. A disabled default keeps existing pages and
			// Content-Security-Policy setups unchanged until an administrator enables it.
			'mathjax_enabled'             => 0,
			'mathjax_chemistry'           => 0,
			'mathjax_post_types'          => 'post,page,knowledgebase,bp_article,opinion',
			'mathjax_script_url'          => 'https://cdn.jsdelivr.net/npm/mathjax@4/tex-chtml.js',
		);
	}

	public static function default_opinion_disclaimer() {
		return '<section class="shongshoy-about-article shongshoy-opinion-disclaimer">\n<h2>About This Article</h2>\n<p>এই লেখাটি লেখকের নিজস্ব মতামত। সংশয় ডট কম এই মতামতের দায় গ্রহণ করে না। সংশয় ডট কম মূল সাইটের প্রবন্ধ, জ্ঞানকোষ এবং রেফারেন্সভিত্তিক লেখাগুলো প্রয়োজন অনুযায়ী সংশোধন, সংযোজন ও পরিমার্জন করতে পারে; কিন্তু মতামত বিভাগে প্রকাশিত লেখার বক্তব্য, বিশ্লেষণ ও অবস্থান লেখকের নিজস্ব বলে গণ্য হবে।</p>\n</section>';
	}

	private function settings() {
		if ( ! $this->settings_loaded ) {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();
			$this->settings = wp_parse_args( $stored, self::defaults() );
			// 1.4.2 had one global TOC title. Preserve it as the Bengali value
			// when language-specific fields have not been saved yet.
			if ( ! array_key_exists( 'toc_title_bn', $stored ) && ! empty( $stored['toc_title'] ) ) {
				$this->settings['toc_title_bn'] = sanitize_text_field( $stored['toc_title'] );
			}
			if ( ! empty( $this->settings['opinion_enabled'] ) && false === strpos( ',' . (string) $this->settings['about_post_types'] . ',', ',opinion,' ) ) {
				$this->settings['about_post_types'] = trim( (string) $this->settings['about_post_types'] . ',opinion', ',' );
				update_option( self::OPTION, $this->settings, false );
			}
			$this->settings_loaded = true;
		}
		return $this->settings;
	}

	private function setting( $key, $fallback = null ) {
		$settings = $this->settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	private function enabled( $key ) {
		return (bool) $this->setting( $key, 0 );
	}

	/**
	 * Return the active language without making Polylang a hard dependency.
	 */
	public function current_language_slug() {
		if ( function_exists( 'pll_current_language' ) ) {
			$language = pll_current_language( 'slug' );
			if ( is_string( $language ) && '' !== $language ) {
				$language = sanitize_key( $language );
				if ( 0 === strpos( $language, 'en' ) ) {
					return 'en';
				}
				if ( 0 === strpos( $language, 'bn' ) ) {
					return 'bn';
				}
				if ( 0 === strpos( $language, 'hi' ) ) {
					return 'hi';
				}
				return $language;
			}
		}

		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : (string) $this->setting( 'site_locale', 'bn_BD' );
		if ( 0 === strpos( strtolower( $locale ), 'en_' ) || 'en' === strtolower( $locale ) ) {
			return 'en';
		}
		if ( 0 === strpos( strtolower( $locale ), 'hi_' ) || 'hi' === strtolower( $locale ) ) {
			return 'hi';
		}
		return 'bn';
	}

	private function localized_setting( $key, $fallback ) {
		$language = $this->current_language_slug();
		$value = $this->setting( $key . '_' . $language, '' );
		if ( '' !== trim( (string) $value ) ) {
			return (string) $value;
		}
		return (string) $this->setting( $key, $fallback );
	}

	private function legacy_theme_handles( $feature ) {
		if ( ! $this->enabled( 'compat_mode' ) ) {
			return false;
		}

		// A theme can declare ownership explicitly while keeping compatibility wrappers.
		$declared = apply_filters( 'shongshoy_core_legacy_feature_active', null, $feature );
		if ( null !== $declared ) {
			return (bool) $declared;
		}

		$map = array(
			'external_featured_image' => array( 'ss_ext_fi_get_url', 'SS_EXT_FI_META_KEY' ),
			'footnotes'               => array( 'ss_fn_convert_double_parentheses_footnotes' ),
			'toc'                     => array( 'ss_native_toc_filter_content' ),
			'about_article'           => array( 'shongshoy_add_about_section_to_content', 'ss_get_default_about_article_section' ),
			'seo_rankmath'            => array( 'ss_resolve_social_image', 'ss_seo_current_locale' ),
			'video_seo'               => array( 'ss_video_schema', 'ss_theme_video_schema' ),
			'auth_shortcodes'         => array( 'ss_auth_login_shortcode', 'ss_auth_register_shortcode', 'ss_auth_handle_forms' ),
			'security_policy'         => array( 'ss_theme_security_policy', 'ss_security_policy_boot' ),
			'performance_policy'      => array( 'ss_theme_performance_policy', 'ss_performance_policy_boot' ),
		);

		foreach ( $map[ $feature ] ?? array() as $symbol ) {
			if ( function_exists( $symbol ) || defined( $symbol ) ) {
				return true;
			}
		}
		return false;
	}

	public static function register_opinion_type() {
		register_post_type(
			'opinion',
			array(
				'labels' => array(
					'name'          => 'মতামত',
					'singular_name' => 'মতামত',
					'add_new'       => 'নতুন মতামত',
					'add_new_item'  => 'নতুন মতামত যোগ করুন',
					'edit_item'     => 'মতামত সম্পাদনা',
					'new_item'      => 'নতুন মতামত',
					'view_item'     => 'মতামত দেখুন',
					'all_items'     => 'সব মতামত',
					'search_items'  => 'মতামত খুঁজুন',
				),
				'public'             => true,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'has_archive'        => 'opinion',
				'rewrite'            => array( 'slug' => 'opinion', 'with_front' => false ),
				'menu_icon'          => 'dashicons-format-status',
				'taxonomies'         => array( 'category', 'post_tag' ),
				'supports'           => array( 'title', 'editor', 'excerpt', 'author', 'thumbnail', 'comments', 'revisions', 'custom-fields' ),
				'capability_type'    => 'post',
				'map_meta_cap'       => true,
			)
		);
	}

	private static function request_rewrite_refresh() {
		// Defer until WordPress has registered all routing rules.
		flush_rewrite_rules( false );
	}

	public function boot() {
		if ( ! is_admin() ) {
			add_filter( 'the_author', array( $this, 'filter_author_name' ), 20 );
		}
		if ( $this->enabled( 'opinion_enabled' ) ) {
			self::register_opinion_type();
			if ( ! is_admin() && ! get_option( Shongshoy_Core_Opinion_Redirects::RETIRED, false ) ) {
				add_action( 'template_redirect', array( $this, 'redirect_legacy_opinion_url' ), 1 );
			}
			add_action( 'pre_get_posts', array( $this, 'exclude_opinion_from_main_queries' ), 20 );
			add_filter( 'the_content', array( $this, 'prepend_opinion_author_profile' ), 8 );
		}
		if ( $this->enabled( 'external_featured_image' ) ) {
			if ( is_admin() ) {
				$this->boot_external_featured_image_admin();
			}
			if ( ! $this->legacy_theme_handles( 'external_featured_image' ) ) {
				$this->boot_external_featured_image_frontend();
			}
		}
		if ( $this->enabled( 'footnotes' ) && ! $this->legacy_theme_handles( 'footnotes' ) ) {
			add_filter( 'the_content', array( $this, 'filter_footnotes' ), 12 );
			add_action( 'wp_enqueue_scripts', array( $this, 'frontend_assets' ), 140 );
		}
		if ( $this->enabled( 'toc' ) && ! $this->legacy_theme_handles( 'toc' ) ) {
			$this->boot_toc();
		}
		if ( $this->enabled( 'about_article' ) ) {
			if ( is_admin() ) {
				$this->boot_about_article_admin();
			}
			if ( ! $this->legacy_theme_handles( 'about_article' ) ) {
				$this->boot_about_article_frontend();
			}
		}
		if ( $this->enabled( 'opinion_enabled' ) && $this->enabled( 'about_article' ) && $this->legacy_theme_handles( 'about_article' ) ) {
			add_filter( 'the_content', array( $this, 'append_opinion_article_for_legacy_theme' ), 21 );
		}
		$this->boot_internal_links();
		Shongshoy_Core_SEO_Compatibility::boot( $this, $this->enabled( 'external_featured_image' ), $this->enabled( 'seo_rankmath' ) );
		if ( $this->enabled( 'auth_shortcodes' ) && ! $this->legacy_theme_handles( 'auth_shortcodes' ) ) {
			$this->boot_auth();
		}
		$this->boot_mathjax();
		if ( ( $this->enabled( 'security_policy' ) && ! $this->legacy_theme_handles( 'security_policy' ) ) || ( $this->enabled( 'performance_policy' ) && ! $this->legacy_theme_handles( 'performance_policy' ) ) ) {
			$this->boot_policy();
		}
		if ( $this->enabled( 'speculation_rules' ) ) {
			add_action( 'wp_head', array( $this, 'print_speculation_rules' ), 99 );
		}
	}

	private function list_setting( $key ) {
		$value = (string) $this->setting( $key, '' );
		$parts = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		$parts = array_map( 'sanitize_key', $parts );
		return array_values( array_unique( array_filter( $parts ) ) );
	}

	/* -----------------------------------------------------------------
	 * Preferred sources.
	 * ----------------------------------------------------------------- */
	private function normalise_preferred_sources( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}
		if ( isset( $data['sources'] ) && is_array( $data['sources'] ) ) {
			$data = $data['sources'];
		}
		$out       = array();
		$used      = array();
		$used_urls = array();
		foreach ( $data as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$url   = esc_url_raw( trim( (string) ( $source['url'] ?? '' ) ) );
			$parts = wp_parse_url( $url );
			$scheme = strtolower( (string) ( is_array( $parts ) ? ( $parts['scheme'] ?? '' ) : '' ) );
			$host   = (string) ( is_array( $parts ) ? ( $parts['host'] ?? '' ) : '' );
			if ( ! $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
				continue;
			}
			$label = sanitize_text_field( $source['label'] ?? '' );
			if ( '' === $label ) {
				$label = $host;
			}
			$id = sanitize_key( $source['id'] ?? '' );
			if ( '' === $id ) {
				$id = 'source-' . substr( md5( strtolower( $url ) ), 0, 12 );
			}
			$url_key = strtolower( untrailingslashit( $url ) );
			if ( isset( $used[ $id ] ) || isset( $used_urls[ $url_key ] ) ) {
				continue;
			}
			$used[ $id ] = true;
			$used_urls[ $url_key ] = true;
			$out[] = array(
				'id'    => $id,
				'label' => $label,
				'url'   => $url,
				'note'  => sanitize_textarea_field( $source['note'] ?? '' ),
			);
		}
		return $out;
	}

	private function preferred_sources_input_data( $raw ) {
		$raw   = trim( (string) $raw );
		$data  = json_decode( $raw, true );
		if ( is_array( $data ) ) {
			return $data;
		}
		$lines = preg_split( '/\R+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		if ( 1 === count( $lines ) && false !== strpos( $lines[0], ',' ) && false === strpos( $lines[0], '|' ) ) {
			$lines = array_map( 'trim', explode( ',', $lines[0] ) );
		}
		$out = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line, 3 ) );
			if ( 1 === count( $parts ) ) {
				$out[] = array( 'url' => $parts[0] );
			} else {
				$out[] = array(
					'label' => $parts[0],
					'url'   => $parts[1] ?? '',
					'note'  => $parts[2] ?? '',
				);
			}
		}
		return $out;
	}

	private function preferred_source_registry() {
		$data = json_decode( (string) $this->setting( 'preferred_sources_json', '[]' ), true );
		return $this->normalise_preferred_sources( $data );
	}

	private function normalise_preferred_sources_json( $raw ) {
		$data = $this->preferred_sources_input_data( $raw );
		return wp_json_encode( $this->normalise_preferred_sources( $data ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}

	private function translation_group_ids( $post_id ) {
		$post_id = absint( $post_id );
		$ids = array( $post_id );
		if ( $post_id && function_exists( 'pll_get_post_translations' ) ) {
			$translations = pll_get_post_translations( absint( $post_id ) );
			if ( is_array( $translations ) ) {
				$ids = array_merge( $ids, array_map( 'absint', array_values( $translations ) ) );
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	public function get_translation_group_ids( $post_id ) {
		return $this->translation_group_ids( $post_id );
	}


	private function shared_translation_meta_keys() {
		return array_merge( array( '_thumbnail_id', self::EXT_FI_URL ), self::LEGACY_EXT_FI_KEYS );
	}

	/**
	 * Shared images resolve through Polylang at read time. Legacy callers may
	 * retain this entry point without writing another post's metadata.
	 */
	public function sync_translation_shared_meta( $post_id ) {
	}


	public function get_preferred_sources( $post_id = 0 ) {
		$post_id = absint( $post_id ?: get_the_ID() );
		if ( ! $post_id ) {
			return array();
		}
		$merged = array();
		foreach ( $this->translation_group_ids( $post_id ) as $translation_id ) {
			$stored = get_post_meta( $translation_id, self::PREFERRED_SOURCES_META, true );
			if ( is_array( $stored ) ) {
				$merged = array_merge( $merged, $stored );
			}
		}
		return $this->normalise_preferred_sources( $merged );
	}

	public function render_preferred_sources( $post_id = 0, $title = 'Preferred Sources' ) {
		$sources = $this->get_preferred_sources( $post_id );
		if ( empty( $sources ) ) {
			return '';
		}
		$out = '<section class="shongshoy-preferred-sources"><h2>' . esc_html( $title ) . '</h2><ul>';
		foreach ( $sources as $source ) {
			$out .= '<li><a href="' . esc_url( $source['url'] ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $source['label'] ) . '</a>';
			if ( '' !== $source['note'] ) {
				$out .= ' <span>' . esc_html( $source['note'] ) . '</span>';
			}
			$out .= '</li>';
		}
		return $out . '</ul></section>';
	}

	public function add_preferred_sources_metabox() {
		foreach ( $this->list_setting( 'preferred_sources_post_types' ) as $screen ) {
			add_meta_box( 'shongshoy-core-preferred-sources', __( 'Preferred Sources', 'shongshoy-core' ), array( $this, 'render_preferred_sources_metabox' ), $screen, 'normal', 'default' );
		}
	}

	public function render_preferred_sources_metabox( $post ) {
		wp_nonce_field( 'shongshoy_core_preferred_sources', 'shongshoy_core_preferred_sources_nonce' );
		$rows     = $this->get_preferred_sources( $post->ID );
		$registry = $this->preferred_source_registry();
		?>
		<style>
			#shongshoy-core-preferred-sources .ss-core-preferred-source-row{margin:0 0 12px;padding:12px;border:1px solid #dcdcde;background:#f6f7f7}
			#shongshoy-core-preferred-sources .ss-core-preferred-source-row p{display:grid;grid-template-columns:140px minmax(0,1fr);gap:10px;align-items:center;margin:7px 0}
			#shongshoy-core-preferred-sources .ss-core-preferred-source-row input{width:100%}
			#shongshoy-core-preferred-sources .ss-core-preferred-source-library{display:flex;flex-wrap:wrap;gap:6px}
			@media(max-width:700px){#shongshoy-core-preferred-sources .ss-core-preferred-source-row p{grid-template-columns:1fr;gap:3px}}
		</style>
		<?php
		if ( empty( $rows ) ) {
			$rows = array( array( 'id' => '', 'label' => '', 'url' => '', 'note' => '' ) );
		}
		?>
		<p><?php esc_html_e( 'Attach authoritative or preferred reference links to this article. These values are stored as post metadata and can be read by translation or reference integrations.', 'shongshoy-core' ); ?></p>
		<?php if ( ! empty( $registry ) ) : ?>
			<p><strong><?php esc_html_e( 'Source library', 'shongshoy-core' ); ?></strong></p>
			<p class="ss-core-preferred-source-library">
				<?php foreach ( $registry as $source ) : ?>
					<button type="button" class="button button-small" data-ss-preferred-source data-label="<?php echo esc_attr( $source['label'] ); ?>" data-url="<?php echo esc_attr( $source['url'] ); ?>" data-note="<?php echo esc_attr( $source['note'] ); ?>"><?php echo esc_html( $source['label'] ); ?></button>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<p><label for="ss-core-preferred-source-bulk"><strong><?php esc_html_e( 'Bulk add sources', 'shongshoy-core' ); ?></strong></label><br>
		<textarea id="ss-core-preferred-source-bulk" data-ss-preferred-source-bulk rows="4" style="width:100%;max-width:900px" placeholder='[{"label":"Sunnah.com","url":"https://sunnah.com/"}]'></textarea></p>
		<p><button type="button" class="button" data-ss-preferred-source-bulk-add><?php esc_html_e( 'Add all sources', 'shongshoy-core' ); ?></button></p>
		<p class="description"><?php esc_html_e( 'Use a JSON array, one URL per line, or one source per line as: Name | URL | Note. A single comma-separated list of URLs is also accepted.', 'shongshoy-core' ); ?></p>
		<div class="ss-core-preferred-sources" data-ss-preferred-sources>
			<?php foreach ( $rows as $index => $row ) : ?>
				<div class="ss-core-preferred-source-row" data-ss-preferred-source-row>
					<input type="hidden" name="shongshoy_core_preferred_sources[<?php echo absint( $index ); ?>][id]" value="<?php echo esc_attr( $row['id'] ?? '' ); ?>">
					<p><label><?php esc_html_e( 'Source name', 'shongshoy-core' ); ?></label><input type="text" name="shongshoy_core_preferred_sources[<?php echo absint( $index ); ?>][label]" value="<?php echo esc_attr( $row['label'] ?? '' ); ?>"></p>
					<p><label><?php esc_html_e( 'URL', 'shongshoy-core' ); ?></label><input type="url" name="shongshoy_core_preferred_sources[<?php echo absint( $index ); ?>][url]" value="<?php echo esc_attr( $row['url'] ?? '' ); ?>" placeholder="https://example.com/reference"></p>
					<p><label><?php esc_html_e( 'Note', 'shongshoy-core' ); ?></label><input type="text" name="shongshoy_core_preferred_sources[<?php echo absint( $index ); ?>][note]" value="<?php echo esc_attr( $row['note'] ?? '' ); ?>"></p>
					<button type="button" class="button-link-delete" data-ss-preferred-source-remove><?php esc_html_e( 'Remove source', 'shongshoy-core' ); ?></button>
				</div>
			<?php endforeach; ?>
		</div>
		<p><button type="button" class="button" data-ss-preferred-source-add><?php esc_html_e( 'Add Preferred Source', 'shongshoy-core' ); ?></button></p>
		<p class="description"><?php esc_html_e( 'Leave the list empty when this article has no preferred source. An empty save on a translated post will preserve inherited sources; use the clear option when you intentionally want to remove them.', 'shongshoy-core' ); ?></p>
		<p><label><input type="checkbox" name="shongshoy_core_preferred_sources_clear" value="1"> <?php esc_html_e( 'Clear shared Preferred Sources for all linked translations', 'shongshoy-core' ); ?></label></p>
		<script>
		(function(){
			var wrap=document.querySelector('[data-ss-preferred-sources]');
			if(!wrap||wrap.dataset.ready==='1'){return;}
			wrap.dataset.ready='1';
			var index=wrap.querySelectorAll('[data-ss-preferred-source-row]').length;
			function addRow(label,url,note){
				var row=document.createElement('div');
				row.className='ss-core-preferred-source-row';
				row.setAttribute('data-ss-preferred-source-row','');
				row.innerHTML='<input type="hidden" name="shongshoy_core_preferred_sources['+index+'][id]" value=""><p><label>Source name</label><input type="text" name="shongshoy_core_preferred_sources['+index+'][label]" value=""></p><p><label>URL</label><input type="url" name="shongshoy_core_preferred_sources['+index+'][url]" value="" placeholder="https://example.com/reference"></p><p><label>Note</label><input type="text" name="shongshoy_core_preferred_sources['+index+'][note]" value=""></p><button type="button" class="button-link-delete" data-ss-preferred-source-remove>Remove source</button>';
				row.querySelector('input[name$="[label]"]').value=label||'';
				row.querySelector('input[name$="[url]"]').value=url||'';
				row.querySelector('input[name$="[note]"]').value=note||'';
				wrap.appendChild(row); index++;
			}
			var add=document.querySelector('[data-ss-preferred-source-add]');
			if(add){add.addEventListener('click',function(){addRow('','','');});}
			var bulk=document.querySelector('[data-ss-preferred-source-bulk]');
			var bulkAdd=document.querySelector('[data-ss-preferred-source-bulk-add]');
			if(bulkAdd&&bulk){bulkAdd.addEventListener('click',function(){
				var raw=bulk.value.trim(),items=[];
				if(!raw){return;}
				try{var parsed=JSON.parse(raw);items=Array.isArray(parsed)?parsed:(parsed&&Array.isArray(parsed.sources)?parsed.sources:[]);}catch(error){
					var lines=raw.split(/\r?\n/).map(function(line){return line.trim();}).filter(Boolean);
					if(lines.length===1&&lines[0].indexOf('|')===-1&&lines[0].indexOf(',')!==-1){lines=lines[0].split(',').map(function(line){return line.trim();}).filter(Boolean);}
					items=lines.map(function(line){var parts=line.split('|').map(function(part){return part.trim();});return parts.length>1?{label:parts[0],url:parts[1],note:parts[2]||''}:{url:parts[0]};});
				}
				items.forEach(function(item){if(item&&item.url){addRow(item.label||'',item.url,item.note||'');}}); bulk.value='';
			});}
			wrap.addEventListener('click',function(event){
				if(event.target.matches('[data-ss-preferred-source-remove]')){
					var row=event.target.closest('[data-ss-preferred-source-row]');
					if(row){row.remove();}
				}
			});
			document.querySelectorAll('[data-ss-preferred-source]').forEach(function(button){
				button.addEventListener('click',function(){addRow(button.dataset.label,button.dataset.url,button.dataset.note);});
			});
		})();
		</script>
		<?php
	}

	public function save_preferred_sources( $post_id ) {
		if ( ! isset( $_POST['shongshoy_core_preferred_sources_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_preferred_sources_nonce'] ) ), 'shongshoy_core_preferred_sources' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['shongshoy_core_preferred_sources'] ) && is_array( $_POST['shongshoy_core_preferred_sources'] ) ? wp_unslash( $_POST['shongshoy_core_preferred_sources'] ) : array();
		$rows = array();
		foreach ( $raw as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$rows[] = array(
				'id'    => sanitize_key( $source['id'] ?? '' ),
				'label' => sanitize_text_field( $source['label'] ?? '' ),
				'url'   => esc_url_raw( $source['url'] ?? '' ),
				'note'  => sanitize_textarea_field( $source['note'] ?? '' ),
			);
		}
		$rows = $this->normalise_preferred_sources( $rows );
		if ( ! empty( $_POST['shongshoy_core_preferred_sources_clear'] ) ) {
			foreach ( $this->translation_group_ids( $post_id ) as $translation_id ) {
				if ( current_user_can( 'edit_post', $translation_id ) ) {
					$this->save_changed_meta( $translation_id, self::PREFERRED_SOURCES_META, array() );
				}
			}
			return;
		}
		if ( $rows && $rows !== $this->get_preferred_sources( $post_id ) ) {
			$this->save_changed_meta( $post_id, self::PREFERRED_SOURCES_META, $rows );
		}
	}

	public function preferred_sources_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'post_id' => 0, 'title' => 'Preferred Sources' ), $atts, 'shongshoy_preferred_sources' );
		return $this->render_preferred_sources( absint( $atts['post_id'] ), (string) $atts['title'] );
	}

	private function is_front_context() {
		return ! is_admin() && ! is_feed() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	public static function default_about_html() {
		return '<section class="shongshoy-about-article">
<h2>About This Article</h2>
<p><strong>Genre:</strong> Semi-Academic Skeptical Analysis</p>
<p><strong>Epistemic Position:</strong> Scientific Skepticism and Secular Humanist Ethics</p>
<p>This article belongs to the skeptical-rationalist analytical tradition of Shongshoy.com.</p>
<p>Its purpose is evidence-based critical examination of religious, philosophical, moral, and historical claims.</p>
</section>';
	}

	/* -----------------------------------------------------------------
	 * External featured image.
	 * ----------------------------------------------------------------- */

	private function boot_external_featured_image_admin() {
		add_action( 'add_meta_boxes', array( $this, 'add_external_image_metabox' ) );
		add_action( 'save_post', array( $this, 'save_external_image' ) );
	}

	private function boot_external_featured_image_frontend() {
		add_filter( 'has_post_thumbnail', array( $this, 'has_external_thumbnail' ), 10, 2 );
		add_filter( 'post_thumbnail_id', array( $this, 'external_thumbnail_id' ), 10, 2 );
		add_filter( 'post_thumbnail_html', array( $this, 'external_thumbnail_html' ), 10, 5 );
	}

	public function add_external_image_metabox() {
		foreach ( $this->list_setting( 'external_image_post_types' ) as $screen ) {
			add_meta_box( 'shongshoy-core-external-image', __( 'External Featured Image', 'shongshoy-core' ), array( $this, 'render_external_image_metabox' ), $screen, 'side', 'low' );
		}
	}

	public function render_external_image_metabox( $post ) {
		wp_nonce_field( 'shongshoy_core_external_image', 'shongshoy_core_external_image_nonce' );
		$url   = $this->external_image_url( $post->ID );
		$alt   = $this->shared_post_meta( $post->ID, self::EXT_FI_ALT, '' );
		$title = $this->shared_post_meta( $post->ID, self::EXT_FI_TITLE, '' );
		$desc  = $this->shared_post_meta( $post->ID, self::EXT_FI_DESC, '' );
		?>
		<p><label><strong><?php esc_html_e( 'Image URL', 'shongshoy-core' ); ?></strong></label>
		<input type="url" name="shongshoy_core_ext_fi_url" value="<?php echo esc_attr( $url ); ?>" style="width:100%;"></p>
		<?php if ( $url ) : ?>
			<img src="<?php echo esc_url( $url ); ?>" alt="" style="max-width:100%;height:auto;border:1px solid #dcdcde;padding:2px;">
		<?php endif; ?>
		<p><label><?php esc_html_e( 'Alt text', 'shongshoy-core' ); ?></label>
		<input type="text" name="shongshoy_core_ext_fi_alt" value="<?php echo esc_attr( $alt ); ?>" style="width:100%;"></p>
		<p><label><?php esc_html_e( 'Title attribute', 'shongshoy-core' ); ?></label>
		<input type="text" name="shongshoy_core_ext_fi_title" value="<?php echo esc_attr( $title ); ?>" style="width:100%;"></p>
		<p><label><?php esc_html_e( 'Description / schema caption', 'shongshoy-core' ); ?></label>
		<textarea name="shongshoy_core_ext_fi_desc" rows="3" style="width:100%;"><?php echo esc_textarea( $desc ); ?></textarea></p>
		<p class="description"><?php esc_html_e( 'Translations may use the same image URL. Alt text, title and description apply only to this article.', 'shongshoy-core' ); ?></p>
		<p><label><input type="checkbox" name="shongshoy_core_ext_fi_clear" value="1"> <?php esc_html_e( 'Clear shared external image for all linked translations', 'shongshoy-core' ); ?></label></p>
		<?php
	}

	public function save_external_image( $post_id ) {
		if ( ! is_string( $_POST['shongshoy_core_ext_fi_url'] ?? null ) || ! is_string( $_POST['shongshoy_core_external_image_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_external_image_nonce'] ) ), 'shongshoy_core_external_image' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw_url = trim( $this->posted_string( 'shongshoy_core_ext_fi_url' ) );
		$url = esc_url_raw( $raw_url );
		if ( '' !== $raw_url && ! $this->is_public_url( $url ) ) {
			return;
		}
		if ( ! empty( $_POST['shongshoy_core_ext_fi_clear'] ) ) {
			foreach ( $this->translation_group_ids( $post_id ) as $translation_id ) {
				if ( ! current_user_can( 'edit_post', $translation_id ) ) {
					continue;
				}
				foreach ( array_merge( array( self::EXT_FI_URL ), self::LEGACY_EXT_FI_KEYS ) as $key ) {
					$this->save_changed_meta( $translation_id, $key, '' );
				}
			}
			return;
		}
		// An inherited URL displayed in the editor is not a new local override.
		if ( $url !== $this->external_image_url( $post_id ) ) {
			$this->save_changed_meta( $post_id, self::EXT_FI_URL, $url );
			if ( '' === $url ) {
				foreach ( self::LEGACY_EXT_FI_KEYS as $key ) {
					$this->save_changed_meta( $post_id, $key, '' );
				}
			}
		}
		$this->save_changed_meta( $post_id, self::EXT_FI_ALT, sanitize_text_field( $this->posted_string( 'shongshoy_core_ext_fi_alt' ) ) );
		$this->save_changed_meta( $post_id, self::EXT_FI_TITLE, sanitize_text_field( $this->posted_string( 'shongshoy_core_ext_fi_title' ) ) );
		$this->save_changed_meta( $post_id, self::EXT_FI_DESC, sanitize_textarea_field( $this->posted_string( 'shongshoy_core_ext_fi_desc' ) ) );
	}

	private function posted_string( $name ) {
		return is_string( $_POST[ $name ] ?? null ) ? wp_unslash( $_POST[ $name ] ) : '';
	}

	private function save_changed_meta( $post_id, $key, $value ) {
		$old = get_post_meta( $post_id, $key, true );
		if ( $old === $value ) {
			return;
		}
		if ( '' === $value || array() === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
	}

	public function external_image_url( $post_id ) {
		$url = $this->shared_post_meta( (int) $post_id, self::EXT_FI_URL, '' );
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( ! $this->is_public_url( $url ) ) {
			foreach ( self::LEGACY_EXT_FI_KEYS as $key ) {
				$url = $this->shared_post_meta( (int) $post_id, $key, '' );
				$url = is_string( $url ) ? trim( $url ) : '';
				if ( $this->is_public_url( $url ) ) {
					break;
				}
			}
		}
		return $this->is_public_url( $url ) ? esc_url_raw( $url ) : '';
	}

	public function external_image_alt( $post_id ) {
		$alt = $this->shared_post_meta( (int) $post_id, self::EXT_FI_ALT, '' );
		$alt = is_string( $alt ) ? trim( $alt ) : '';
		return '' !== $alt ? $alt : get_the_title( $post_id );
	}

	private function external_image_title_attr( $post_id ) {
		$title = $this->shared_post_meta( (int) $post_id, self::EXT_FI_TITLE, '' );
		$title = is_string( $title ) ? trim( $title ) : '';
		return '' !== $title ? $title : get_the_title( $post_id );
	}

	private function external_image_size_dims( $size ) {
		if ( is_array( $size ) && count( $size ) >= 2 ) {
			return array( absint( $size[0] ), absint( $size[1] ) );
		}
		if ( ! is_string( $size ) || '' === $size ) {
			return null;
		}

		if ( in_array( $size, array( 'thumbnail', 'medium', 'medium_large', 'large' ), true ) ) {
			return array( absint( get_option( "{$size}_size_w" ) ), absint( get_option( "{$size}_size_h" ) ) );
		}

		global $_wp_additional_image_sizes;
		if ( isset( $_wp_additional_image_sizes[ $size ] ) ) {
			return array( absint( $_wp_additional_image_sizes[ $size ]['width'] ), absint( $_wp_additional_image_sizes[ $size ]['height'] ) );
		}

		return null;
	}

	private function external_image_home_variants_enabled() {
		$default = false;
		if ( function_exists( 'shongshoy_premium_is_home_surface' ) && shongshoy_premium_is_home_surface() ) {
			$default = (bool) get_theme_mod( 'shongshoy_premium_image_variants_enabled', false );
		}
		return (bool) apply_filters( 'shongshoy_core_external_image_variants_enabled', $default );
	}

	private function external_image_variant_widths() {
		$value = function_exists( 'shongshoy_premium_sanitize_width_list' )
			? shongshoy_premium_sanitize_width_list( get_theme_mod( 'shongshoy_premium_image_variant_widths', '360,480,640,800,960,1200' ) )
			: '360,480,640,800,960,1200';

		$widths = array_filter( array_map( 'absint', explode( ',', $value ) ) );
		$widths = array_values( array_unique( $widths ) );
		sort( $widths, SORT_NUMERIC );

		return (array) apply_filters( 'shongshoy_core_external_image_variant_widths', $widths );
	}

	private function external_image_variant_separator() {
		$separator = apply_filters( 'shongshoy_core_external_image_variant_separator', get_theme_mod( 'shongshoy_premium_image_variant_separator', '-' ) );
		return '_' === $separator ? '_' : '-';
	}

	private function external_image_variant_url( $url, $width ) {
		$width = absint( $width );
		if ( ! $width ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$path  = is_array( $parts ) && ! empty( $parts['path'] ) ? $parts['path'] : '';
		if ( ! $path || ! preg_match( '/\.(webp|avif|jpe?g|png)$/i', $path ) ) {
			return '';
		}

		$variant_path = preg_replace( '/\.([a-z0-9]+)$/i', $this->external_image_variant_separator() . $width . '.$1', $path );
		if ( ! $variant_path || $variant_path === $path ) {
			return '';
		}

		$variant = '';
		if ( ! empty( $parts['scheme'] ) ) {
			$variant .= $parts['scheme'] . '://';
		}
		if ( ! empty( $parts['user'] ) ) {
			$variant .= $parts['user'];
			if ( ! empty( $parts['pass'] ) ) {
				$variant .= ':' . $parts['pass'];
			}
			$variant .= '@';
		}
		if ( ! empty( $parts['host'] ) ) {
			$variant .= $parts['host'];
		}
		if ( ! empty( $parts['port'] ) ) {
			$variant .= ':' . absint( $parts['port'] );
		}
		$variant .= $variant_path;
		if ( ! empty( $parts['query'] ) ) {
			$variant .= '?' . $parts['query'];
		}
		if ( ! empty( $parts['fragment'] ) ) {
			$variant .= '#' . $parts['fragment'];
		}

		return esc_url_raw( $variant );
	}

	private function external_image_variant_srcset( $url, $target_width = 0 ) {
		$widths = $this->external_image_variant_widths();
		if ( ! $widths ) {
			return '';
		}

		$target_width = absint( $target_width );
		$max_width    = $target_width ? max( 360, $target_width * 2 ) : 0;
		$srcset       = array();

		foreach ( $widths as $width ) {
			if ( $max_width && $width > $max_width ) {
				continue;
			}
			$variant = $this->external_image_variant_url( $url, $width );
			if ( $variant ) {
				$srcset[] = esc_url( $variant ) . ' ' . absint( $width ) . 'w';
			}
		}

		if ( ! $srcset ) {
			$width   = reset( $widths );
			$variant = $this->external_image_variant_url( $url, $width );
			if ( $variant ) {
				$srcset[] = esc_url( $variant ) . ' ' . absint( $width ) . 'w';
			}
		}

		return implode( ', ', $srcset );
	}

	public function is_public_url( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( '' === $url ) {
			return false;
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $scheme, array( 'http', 'https' ), true ) && ! empty( $host );
	}

	private function external_supported( $post_id ) {
		$post = get_post( $post_id );
		return $post && in_array( $post->post_type, $this->list_setting( 'external_image_post_types' ), true );
	}

	private function shared_thumbnail_id( $post_id ) {
		$id = $this->shared_post_meta( (int) $post_id, '_thumbnail_id', 0 );
		return (int) $id > 0 ? (int) $id : 0;
	}

	public function has_external_thumbnail( $has, $post ) {
		if ( $has || ! $this->is_front_context() ) {
			return $has;
		}
		// WordPress passes null to this filter when a theme uses the current post.
		$post = get_post( $post );
		return $post && $this->external_supported( $post )
			&& ( $this->shared_thumbnail_id( $post->ID ) || $this->external_image_url( $post->ID ) );
	}

	public function external_thumbnail_id( $id, $post ) {
		if ( (int) $id === self::EXT_FI_DUMMY ) {
			$id = 0;
		}
		if ( $id || ! $this->is_front_context() ) {
			return $id;
		}
		$post_id = $post instanceof WP_Post ? $post->ID : absint( $post );
		return $post_id && $this->external_supported( $post_id ) ? ( $this->shared_thumbnail_id( $post_id ) ?: $id ) : $id;
	}

	public function external_thumbnail_html( $html, $post_id, $thumb_id, $size, $attr ) {
		if ( ! $this->is_front_context() || ( ! empty( $html ) && (int) $thumb_id > 0 ) ) {
			return $html;
		}
		if ( ! $this->external_supported( $post_id ) ) {
			return $html;
		}
		$url = $this->external_image_url( $post_id );
		if ( ! $url ) {
			return $html;
		}

		$dims = $this->external_image_size_dims( $size );
		$attr = is_array( $attr ) ? $attr : array();
		$class = 'wp-post-image ss-ext-fi__img shongshoy-core-ext-fi';
		if ( ! empty( $attr['class'] ) ) {
			$class .= ' ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $attr['class'] ) ) );
		}

		$loading      = isset( $attr['loading'] ) && in_array( $attr['loading'], array( 'eager', 'lazy' ), true ) ? $attr['loading'] : 'lazy';
		$decoding     = isset( $attr['decoding'] ) && in_array( $attr['decoding'], array( 'async', 'sync', 'auto' ), true ) ? $attr['decoding'] : 'async';
		$target_width = ! empty( $attr['data-ss-target-width'] ) ? absint( $attr['data-ss-target-width'] ) : ( $dims ? absint( $dims[0] ) : 0 );
		$image_slot   = ! empty( $attr['data-ss-image-slot'] ) ? sanitize_key( $attr['data-ss-image-slot'] ) : '';
		$srcset       = $this->external_image_home_variants_enabled() ? $this->external_image_variant_srcset( $url, $target_width ) : '';

		$attrs = array(
			'src'      => esc_url( $url ),
			'class'    => esc_attr( $class ),
			'alt'      => esc_attr( $this->external_image_alt( $post_id ) ),
			'title'    => esc_attr( $this->external_image_title_attr( $post_id ) ),
			'loading'  => esc_attr( $loading ),
			'decoding' => esc_attr( $decoding ),
		);

		if ( $dims && ! empty( $dims[0] ) && ! empty( $dims[1] ) ) {
			$attrs['width']  = absint( $dims[0] );
			$attrs['height'] = absint( $dims[1] );
		}
		if ( ! empty( $attr['fetchpriority'] ) ) {
			$attrs['fetchpriority'] = esc_attr( $attr['fetchpriority'] );
		}
		if ( ! empty( $attr['sizes'] ) ) {
			$attrs['sizes'] = esc_attr( $attr['sizes'] );
		}
		if ( $srcset ) {
			$attrs['srcset'] = esc_attr( $srcset );
		}
		if ( $image_slot ) {
			$attrs['data-ss-image-slot'] = esc_attr( $image_slot );
		}
		if ( $target_width ) {
			$attrs['data-ss-target-width'] = esc_attr( $target_width );
		}

		$style = ( $dims && ! empty( $dims[0] ) && ! empty( $dims[1] ) ) ? ' style="aspect-ratio:' . absint( $dims[0] ) . '/' . absint( $dims[1] ) . ';"' : '';
		$out = '<span class="ss-ext-fi shongshoy-core-ext-fi-wrap"' . $style . '><img';
		foreach ( $attrs as $name => $value ) {
			$out .= ' ' . $name . '="' . $value . '"';
		}
		$out .= '></span>';
		return $out;
	}

	public function resolve_social_image( $post_id = 0 ) {
		$post_id = $post_id ?: ( is_singular() ? get_queried_object_id() : 0 );
		$url = '';

		if ( $post_id ) {
			$url = $this->external_image_url( $post_id );
			if ( ! $url && has_post_thumbnail( $post_id ) ) {
				$image = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), 'full' );
				$url = is_array( $image ) && ! empty( $image[0] ) ? $image[0] : '';
			}
			if ( ! $url ) {
				$post = get_post( $post_id );
				if ( $post instanceof WP_Post && preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $match ) ) {
					$url = $match[1];
				}
			}
		}

		if ( ! $url ) {
			$icon_id = get_option( 'site_icon' );
			if ( $icon_id ) {
				$image = wp_get_attachment_image_src( $icon_id, 'full' );
				$url = is_array( $image ) && ! empty( $image[0] ) ? $image[0] : '';
			}
		}

		if ( ! $url ) {
			$url = (string) $this->setting( 'default_og_image', '' );
		}

		return $this->is_public_url( $url ) ? esc_url_raw( $url ) : '';
	}

	public function rankmath_social_image( $image ) {
		if ( $this->is_public_url( $image ) || ! is_singular() || post_password_required() ) {
			return $image;
		}
		return $this->resolve_social_image( get_queried_object_id() ) ?: $image;
	}

	public function twitter_card_type() {
		return 'summary_large_image';
	}

	public function rankmath_external_image_schema( $data, $jsonld ) {
		return $data;
	}

	public function fallback_social_meta() {
		// Preserved for older integrations. SEO providers emit the tags.
	}

	/* -----------------------------------------------------------------
	 * Footnotes.
	 * ----------------------------------------------------------------- */
	public function filter_footnotes( $content ) {
		if ( ! is_singular() || ! is_string( $content ) || false === strpos( $content, '((' ) || false !== strpos( $content, 'ss-fn-footnotes-area' ) ) {
			return $content;
		}

		$this->footnotes = array();
		$seen = array();
		$count = 0;

		$content = preg_replace_callback(
			'/\(\((.+?)\)\)/us',
			function ( $match ) use ( &$seen, &$count ) {
				$count++;
				$note_html = trim( $match[1] );
				$hash = md5( wp_strip_all_tags( $note_html ) );
				$ref_id = 'ss-fn-ref-' . $count;

				if ( isset( $seen[ $hash ] ) ) {
					$index = $seen[ $hash ];
					$this->footnotes[ $index ]['refs'][] = $ref_id;
				} else {
					$index = count( $this->footnotes ) + 1;
					$seen[ $hash ] = $index;
					$this->footnotes[ $index ] = array(
						'id'   => 'ss-fn-note-' . $index,
						'refs' => array( $ref_id ),
						'html' => wp_kses_post( $note_html ),
						'text' => wp_strip_all_tags( $note_html ),
					);
				}

				return '<sup class="ss-fn-footnote-sup"><a id="' . esc_attr( $ref_id ) . '" href="#' . esc_attr( $this->footnotes[ $index ]['id'] ) . '" title="' . esc_attr( $this->footnotes[ $index ]['text'] ) . '">[' . absint( $index ) . ']</a></sup>';
			},
			$content
		);

		if ( empty( $this->footnotes ) ) {
			return $content;
		}

		$heading = 'তথ্যসূত্রঃ';
		if ( 0 === strpos( get_locale(), 'en_' ) ) {
			$heading = 'References';
		} elseif ( 0 === strpos( get_locale(), 'hi_' ) ) {
			$heading = 'संदर्भ:';
		}

		$out = '<hr class="ss-fn-footnote-sep"><section class="ss-fn-footnotes-area" aria-labelledby="ss-fn-footnote-label">';
		$out .= '<h5 id="ss-fn-footnote-label">' . esc_html( $heading ) . '</h5><ol class="ss-fn-footnote-list">';
		foreach ( $this->footnotes as $index => $note ) {
			$out .= '<li id="' . esc_attr( $note['id'] ) . '" class="ss-fn-footnote-item">' . $note['html'] . ' ';
			foreach ( $note['refs'] as $ref_index => $ref ) {
				$label = count( $note['refs'] ) > 1 ? (string) ( $ref_index + 1 ) : '↩︎';
				$out .= '<a class="ss-fn-footnote-backref" href="#' . esc_attr( $ref ) . '" aria-label="' . esc_attr__( 'Back to content', 'shongshoy-core' ) . '">' . esc_html( $label ) . '</a> ';
			}
			$out .= '</li>';
		}
		$out .= '</ol></section>';

		return $content . $out;
	}

	/* -----------------------------------------------------------------
	 * TOC.
	 * ----------------------------------------------------------------- */
	private function boot_toc() {
		$this->toc_active = true;
		if ( $this->enabled( 'toc_replace_shortcodes' ) ) {
			remove_shortcode( 'toc' );
			remove_shortcode( 'no_toc' );
		}
		add_shortcode( 'toc', array( $this, 'toc_shortcode' ) );
		add_shortcode( 'no_toc', array( $this, 'no_toc_shortcode' ) );
		add_filter( 'the_content', array( $this, 'filter_toc' ), 9 );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_assets' ), 140 );
		add_filter( 'rank_math/researches/toc_plugins', array( $this, 'rankmath_toc_support' ) );
	}

	public function toc_shortcode() {
		return '<!--shongshoy-core-toc-->';
	}

	public function no_toc_shortcode() {
		return '';
	}

	public function filter_toc( $content ) {
		if ( is_admin() || is_feed() || ! is_string( $content ) || '' === trim( $content ) ) {
			return $content;
		}

		if ( has_shortcode( $content, 'no_toc' ) ) {
			return preg_replace( '/\[no_toc[^\]]*\]/i', '', $content );
		}

		$has_shortcode = has_shortcode( $content, 'toc' );
		if ( ! $has_shortcode ) {
			if ( ! $this->enabled( 'toc_auto' ) || ! is_singular() ) {
				return $content;
			}
			$post_type = get_post_type();
			if ( ! $post_type || ! in_array( $post_type, $this->list_setting( 'toc_post_types' ), true ) ) {
				return $content;
			}
		}

		$prepared = $this->toc_prepare_content( $content );
		if ( empty( $prepared['items'] ) ) {
			return str_replace( '<!--shongshoy-core-toc-->', '', $prepared['content'] );
		}

		$minimum = max( 1, absint( $this->setting( 'toc_min_headings', 3 ) ) );
		if ( ! $has_shortcode && count( $prepared['items'] ) < $minimum ) {
			return $prepared['content'];
		}

		$toc = $this->toc_render( $prepared['items'] );
		if ( $has_shortcode ) {
			$content = preg_replace_callback(
				'/\[toc[^\]]*\]/i',
				function () use ( $toc ) {
					return $toc;
				},
				$prepared['content'],
				1
			);
			return str_replace( '<!--shongshoy-core-toc-->', $toc, $content );
		}

		$position = $this->select( $this->setting( 'toc_position', 'before_first_heading' ), array( 'before_first_heading', 'after_first_paragraph', 'top', 'shortcode_only' ), 'before_first_heading' );
		if ( 'shortcode_only' === $position ) {
			return $prepared['content'];
		}
		if ( 'top' === $position ) {
			return $toc . $prepared['content'];
		}
		if ( 'after_first_paragraph' === $position ) {
			$inserted = preg_replace_callback(
				'/(<p\b[^>]*>.*?<\/p>)/is',
				function ( $matches ) use ( $toc ) {
					return $matches[1] . $toc;
				},
				$prepared['content'],
				1,
				$count
			);
			return $count ? $inserted : $toc . $prepared['content'];
		}

		$inserted = preg_replace_callback(
			'/(<h[1-6]\b[^>]*>)/i',
			function ( $matches ) use ( $toc ) {
				return $toc . $matches[1];
			},
			$prepared['content'],
			1,
			$count
		);
		return $count ? $inserted : $toc . $prepared['content'];
	}

	/**
	 * Create a readable, Unicode-safe HTML fragment identifier.
	 *
	 * WordPress' sanitize_title() percent-encodes Bengali text. That is valid in
	 * URLs but produces fragile DOM lookups when browsers decode fragments.
	 */
	private function toc_normalize_id( $value, $fallback ) {
		$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
		$value = rawurldecode( $value );
		$value = preg_replace( '/[^\p{L}\p{N}\p{M}_:.~-]+/u', '-', $value );
		$value = preg_replace( '/-+/u', '-', (string) $value );
		$value = trim( (string) $value, '-.' );

		if ( '' === $value ) {
			$value = sanitize_html_class( (string) $fallback, 'section' );
		}

		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, 160, 'UTF-8' );
		} else {
			$value = substr( $value, 0, 160 );
		}

		return $value;
	}

	private function toc_prepare_content( $content ) {
		$levels = $this->toc_levels();
		$exclude = $this->toc_exclusions();
		$used = array();
		$items = array();
		$index = 0;

		$content = preg_replace_callback(
			'/<h([1-6])([^>]*)>(.*?)<\/h\1>/is',
			function ( $matches ) use ( $levels, $exclude, &$used, &$items, &$index ) {
				$level = absint( $matches[1] );
				if ( ! in_array( $level, $levels, true ) ) {
					return $matches[0];
				}
				$attrs = $matches[2];
				$inner = $matches[3];
				$text = trim( wp_strip_all_tags( strip_shortcodes( $inner ) ) );
				if ( '' === $text || $this->toc_heading_excluded( $text, $exclude ) ) {
					return $matches[0];
				}

				$index++;
				$id = '';
				if ( preg_match( '/\sid=(["\'])(.*?)\1/i', $attrs, $id_match ) ) {
					$id = $this->toc_normalize_id( $id_match[2], 'section-' . $index );
				}
				if ( '' === $id ) {
					$id = $this->toc_normalize_id( $text, 'section-' . $index );
				}
				$base = $id;
				$n = 2;
				while ( isset( $used[ $id ] ) ) {
					$id = $base . '-' . $n;
					$n++;
				}
				$used[ $id ] = true;

				if ( preg_match( '/\sid=(["\'])(.*?)\1/i', $attrs ) ) {
					$attrs = preg_replace( '/\sid=(["\'])(.*?)\1/i', ' id="' . esc_attr( $id ) . '"', $attrs, 1 );
				} else {
					$attrs .= ' id="' . esc_attr( $id ) . '"';
				}

				$items[] = array( 'level' => $level, 'id' => $id, 'text' => $text );
				return '<h' . $level . $attrs . '>' . $inner . '</h' . $level . '>';
			},
			$content
		);

		return array( 'content' => $content, 'items' => $items );
	}

	private function toc_render( $items ) {
		$title = $this->localized_setting( 'toc_title', 'সূচিপত্র' );
		$show_label = $this->localized_setting( 'toc_show', 'Show' );
		$hide_label = $this->localized_setting( 'toc_hide', 'Hide' );
		$numbering = $this->select( $this->setting( 'toc_numbering', 'hierarchical' ), array( 'hierarchical', 'decimal', 'none' ), 'hierarchical' );
		$collapsible = $this->enabled( 'toc_collapsible' );
		$collapsed = $collapsible && $this->enabled( 'toc_collapsed' );
		$min_level = min( wp_list_pluck( $items, 'level' ) );
		$counters = array();
		$count = 0;

		$out = '<nav id="toc_container" class="shongshoy-toc shongshoy-core-toc' . ( $collapsible ? ' is-collapsible' : '' ) . ( $collapsed ? ' is-collapsed' : '' ) . '" aria-label="' . esc_attr__( 'Table of contents', 'shongshoy-core' ) . '" data-ss-toc>';
		$out .= '<div class="ss-toc-header"><p class="toc_title ss-toc-title">' . esc_html( $title ) . '</p>';
		if ( $collapsible ) {
			$out .= '<button type="button" class="ss-toc-toggle" aria-expanded="' . ( $collapsed ? 'false' : 'true' ) . '" data-show-label="' . esc_attr( $show_label ) . '" data-hide-label="' . esc_attr( $hide_label ) . '">' . esc_html( $collapsed ? $show_label : $hide_label ) . '</button>';
		}
		$out .= '</div><ul class="toc_list ss-toc-list">';

		foreach ( $items as $item ) {
			$count++;
			$level = absint( $item['level'] );
			$depth = max( 0, $level - $min_level );
			$number_html = '';
			if ( 'none' !== $numbering ) {
				if ( 'decimal' === $numbering ) {
					$number = (string) $count;
				} else {
					$counters[ $level ] = isset( $counters[ $level ] ) ? $counters[ $level ] + 1 : 1;
					foreach ( array_keys( $counters ) as $counter_level ) {
						if ( $counter_level > $level ) {
							unset( $counters[ $counter_level ] );
						}
					}
					$parts = array();
					for ( $i = $min_level; $i <= $level; $i++ ) {
						if ( isset( $counters[ $i ] ) ) {
							$parts[] = $counters[ $i ];
						}
					}
					$number = implode( '.', $parts );
				}
				$number_html = '<span class="toc_number" aria-hidden="true" data-nosnippet>' . esc_html( $number ) . '.</span>';
			}

			$out .= '<li class="toc-level-' . esc_attr( $level ) . '" style="--ss-toc-depth:' . esc_attr( $depth ) . '">';
			$out .= '<a href="#' . esc_attr( $item['id'] ) . '">' . $number_html . '<span class="toc_text">' . esc_html( $item['text'] ) . '</span></a></li>';
		}

		return $out . '</ul></nav>';
	}

	private function toc_levels() {
		$raw = preg_split( '/[^1-6]+/', (string) $this->setting( 'toc_levels', '2,3,4' ), -1, PREG_SPLIT_NO_EMPTY );
		$out = array();
		foreach ( $raw as $level ) {
			$level = absint( $level );
			if ( $level >= 1 && $level <= 6 ) {
				$out[] = $level;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out ?: array( 2, 3, 4 );
	}

	private function toc_exclusions() {
		$lines = preg_split( '/\R+/', (string) $this->setting( 'toc_exclude', '' ) );
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	private function toc_heading_excluded( $text, $patterns ) {
		$text_lc = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		foreach ( $patterns as $pattern ) {
			$pattern_lc = function_exists( 'mb_strtolower' ) ? mb_strtolower( $pattern ) : strtolower( $pattern );
			if ( false !== strpos( $pattern_lc, '*' ) ) {
				$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern_lc, '/' ) ) . '$/u';
				if ( preg_match( $regex, $text_lc ) ) {
					return true;
				}
				continue;
			}
			if ( false !== strpos( $text_lc, $pattern_lc ) ) {
				return true;
			}
		}
		return false;
	}

	public function frontend_assets() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_singular() ) {
			return;
		}
		wp_register_style( 'shongshoy-core', SHONGSHOY_CORE_URL . 'assets/css/core.css', array(), SHONGSHOY_CORE_VERSION );
		wp_enqueue_style( 'shongshoy-core' );

		if ( $this->toc_active ) {
			wp_register_script( 'shongshoy-core-toc', SHONGSHOY_CORE_URL . 'assets/js/core-toc.js', array(), SHONGSHOY_CORE_VERSION, true );
			wp_add_inline_script(
				'shongshoy-core-toc',
				'window.ShongshoyCoreToc=' . wp_json_encode(
					array(
						'smooth' => $this->enabled( 'toc_smooth_scroll' ),
						'offset' => max( 0, min( 240, absint( $this->setting( 'toc_scroll_offset', 82 ) ) ) ),
						'show'   => $this->localized_setting( 'toc_show', 'Show' ),
						'hide'   => $this->localized_setting( 'toc_hide', 'Hide' ),
					)
				) . ';',
				'before'
			);
			wp_enqueue_script( 'shongshoy-core-toc' );
		}
	}

	/**
	 * Backward-compatible callback name retained for integrations that used 1.0.x.
	 */
	public function toc_assets() {
		$this->frontend_assets();
	}

	public function toc_script() {
		// Kept as a no-op for integrations that called the pre-1.5.0 callback.
	}

	public function rankmath_toc_support( $plugins ) {
		$plugins = is_array( $plugins ) ? $plugins : array();
		$plugins['shongshoy-core-toc'] = 'Shongshoy Core Table of Contents';
		return $plugins;
	}

	/* -----------------------------------------------------------------
	 * Mathematical and scientific notation.
	 * ----------------------------------------------------------------- */
	private function boot_mathjax() {
		add_shortcode( 'shongshoy_math', array( $this, 'mathjax_shortcode' ) );

		if ( ! $this->enabled( 'mathjax_enabled' ) ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_mathjax' ), 145 );
		add_filter( 'script_loader_tag', array( $this, 'mathjax_script_loader_tag' ), 10, 3 );
	}

	/**
	 * Keep the shortcode useful even before MathJax is enabled: its tags are
	 * removed, while the original TeX is left visible for an editor to review.
	 */
	public function mathjax_shortcode( $atts, $content = null ) {
		$content = trim( (string) $content );
		if ( '' === $content ) {
			return '';
		}

		if ( ! $this->enabled( 'mathjax_enabled' ) ) {
			return esc_html( $content );
		}

		$atts    = shortcode_atts( array( 'display' => 'block' ), $atts, 'shongshoy_math' );
		$display = 'inline' === strtolower( (string) $atts['display'] ) ? 'inline' : 'block';
		$formula = 'inline' === $display ? '\\(' . $content . '\\)' : '\\[' . $content . '\\]';
		$tag     = 'inline' === $display ? 'span' : 'div';

		return '<' . $tag . ' class="shongshoy-math shongshoy-math--' . esc_attr( $display ) . '" dir="ltr">' . esc_html( $formula ) . '</' . $tag . '>';
	}

	private function mathjax_post_is_supported() {
		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) ) {
			return false;
		}

		return in_array( $post->post_type, $this->list_setting( 'mathjax_post_types' ), true );
	}

	private function mathjax_content_has_notation( $content ) {
		$content = (string) $content;
		return false !== strpos( $content, '[shongshoy_math' )
			|| false !== strpos( $content, '\\(' )
			|| false !== strpos( $content, '\\[' )
			|| false !== strpos( $content, '$$' );
	}

	private function should_enqueue_mathjax() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_singular() || ! $this->mathjax_post_is_supported() ) {
			return false;
		}

		$post   = get_queried_object();
		$should = $this->mathjax_content_has_notation( $post->post_content );

		/**
		 * Lets independent integrations opt a dynamic or virtual article into
		 * MathJax without Core needing to know about that plugin or theme.
		 */
		return (bool) apply_filters( 'shongshoy_core_should_enqueue_mathjax', $should, $post );
	}

	private function mathjax_default_script_url() {
		return (string) self::defaults()['mathjax_script_url'];
	}

	private function mathjax_script_url() {
		return $this->sanitize_mathjax_script_url( $this->setting( 'mathjax_script_url', $this->mathjax_default_script_url() ) );
	}

	private function sanitize_mathjax_script_url( $value ) {
		$url   = esc_url_raw( trim( (string) $value ) );
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( is_array( $parts ) ? ( $parts['host'] ?? '' ) : '' ) );

		$allowed_hosts = array( 'cdn.jsdelivr.net', 'shongshoy.com' );
		$allowed_hosts = apply_filters( 'shongshoy_core_mathjax_allowed_hosts', $allowed_hosts );
		$allowed_hosts = is_array( $allowed_hosts ) ? array_map( 'strtolower', $allowed_hosts ) : array();
		$is_shongshoy  = 'shongshoy.com' === $host || ( strlen( $host ) > strlen( '.shongshoy.com' ) && '.shongshoy.com' === substr( $host, - strlen( '.shongshoy.com' ) ) );

		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || '' === $host || ( ! $is_shongshoy && ! in_array( $host, $allowed_hosts, true ) ) ) {
			return $this->mathjax_default_script_url();
		}

		return $url;
	}

	private function mathjax_config() {
		$config = array(
			'tex'     => array(
				// Dollar delimiters deliberately remain disabled: ordinary currency
				// and prose should never be interpreted as mathematics.
				'inlineMath'  => array( array( '\\(', '\\)' ) ),
				'displayMath' => array( array( '\\[', '\\]' ), array( '$$', '$$' ) ),
				'processEscapes' => true,
			),
			'options' => array(
				'skipHtmlTags'    => array( 'script', 'noscript', 'style', 'textarea', 'pre', 'code', 'option' ),
				'ignoreHtmlClass' => 'shongshoy-no-mathjax',
			),
			'chtml'   => array(
				'displayAlign' => 'center',
			),
		);

		if ( $this->enabled( 'mathjax_chemistry' ) ) {
			$config['loader']          = array( 'load' => array( '[tex]/mhchem' ) );
			$config['tex']['packages'] = array( '[+]' => array( 'mhchem' ) );
		}

		return $config;
	}

	public function enqueue_mathjax() {
		if ( ! $this->should_enqueue_mathjax() || wp_script_is( 'mathjax', 'enqueued' ) || wp_script_is( 'mathjax', 'done' ) ) {
			return;
		}

		$this->frontend_assets();
		$handle = 'shongshoy-core-mathjax';
		wp_register_script( $handle, $this->mathjax_script_url(), array(), null, true );
		wp_add_inline_script( $handle, 'window.MathJax = ' . wp_json_encode( $this->mathjax_config(), JSON_UNESCAPED_SLASHES ) . ';', 'before' );
		wp_enqueue_script( $handle );

		do_action( 'shongshoy_core_mathjax_enqueued', $handle );
	}

	/**
	 * MathJax configuration must appear before its component. defer preserves
	 * that ordering without making the browser wait during page rendering.
	 */
	public function mathjax_script_loader_tag( $tag, $handle, $src ) {
		if ( 'shongshoy-core-mathjax' !== $handle || false !== strpos( $tag, ' defer' ) ) {
			return $tag;
		}

		return str_replace( ' src=', ' defer src=', $tag );
	}

	/* -----------------------------------------------------------------
	 * About this article.
	 * ----------------------------------------------------------------- */

	private function boot_about_article_admin() {
		add_action( 'add_meta_boxes', array( $this, 'add_about_metabox' ) );
		add_action( 'save_post', array( $this, 'save_about' ) );
	}

	private function boot_about_article_frontend() {
		add_filter( 'the_content', array( $this, 'append_about_article' ), 20 );
	}

	public function add_about_metabox() {
		foreach ( $this->list_setting( 'about_post_types' ) as $screen ) {
			add_meta_box( 'shongshoy-core-about-article', __( 'About This Article Settings', 'shongshoy-core' ), array( $this, 'render_about_metabox' ), $screen, 'normal', 'default' );
		}
	}

	public function render_about_metabox( $post ) {
		wp_nonce_field( 'shongshoy_core_about', 'shongshoy_core_about_nonce' );
		$mode   = $this->shared_post_meta( $post->ID, self::ABOUT_MODE, 'default' );
		$custom = $this->shared_post_meta( $post->ID, self::ABOUT_CUSTOM, '' );
		?>
		<p><label><strong><?php esc_html_e( 'Display mode', 'shongshoy-core' ); ?></strong></label><br>
		<select name="shongshoy_core_about_mode" style="width:100%;max-width:420px">
			<option value="default" <?php selected( $mode, 'default' ); ?>><?php esc_html_e( 'Use default About section', 'shongshoy-core' ); ?></option>
			<option value="custom" <?php selected( $mode, 'custom' ); ?>><?php esc_html_e( 'Use custom HTML', 'shongshoy-core' ); ?></option>
			<option value="hide" <?php selected( $mode, 'hide' ); ?>><?php esc_html_e( 'Hide this section', 'shongshoy-core' ); ?></option>
		</select></p>
		<p><label><strong><?php esc_html_e( 'Custom HTML', 'shongshoy-core' ); ?></strong></label><br>
		<textarea name="shongshoy_core_about_custom" rows="10" style="width:100%;font-family:monospace"><?php echo esc_textarea( $custom ); ?></textarea></p>
		<p class="description"><?php esc_html_e( 'These settings apply to this language version of the article.', 'shongshoy-core' ); ?></p>
		<p><label><input type="checkbox" name="shongshoy_core_about_clear" value="1"> <?php esc_html_e( 'Reset About This Article settings for this article', 'shongshoy-core' ); ?></label></p>
		<?php
	}

	public function save_about( $post_id ) {
		if ( ! is_string( $_POST['shongshoy_core_about_mode'] ?? null ) || ! is_string( $_POST['shongshoy_core_about_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_about_nonce'] ) ), 'shongshoy_core_about' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$mode = sanitize_key( $this->posted_string( 'shongshoy_core_about_mode' ) );
		$custom = wp_kses_post( $this->posted_string( 'shongshoy_core_about_custom' ) );
		if ( ! empty( $_POST['shongshoy_core_about_clear'] ) ) {
			$mode = '';
			$custom = '';
		}
		$this->save_changed_meta( $post_id, self::ABOUT_MODE, in_array( $mode, array( 'custom', 'hide' ), true ) ? $mode : '' );
		$this->save_changed_meta( $post_id, self::ABOUT_CUSTOM, $custom );
	}

	public function get_shared_post_meta( $post_id, $key, $fallback = '' ) {
		$post_id = absint( $post_id );
		$ids = in_array( $key, $this->shared_translation_meta_keys(), true ) ? $this->translation_group_ids( $post_id ) : array( $post_id );
		foreach ( $ids as $translation_id ) {
			$value = get_post_meta( $translation_id, $key, true );
			if ( is_array( $value ) ) {
				if ( ! empty( $value ) ) {
					return $value;
				}
				continue;
			}
			if ( '' !== trim( (string) $value ) ) {
				return $value;
			}
		}
		return $fallback;
	}

	private function shared_post_meta( $post_id, $key, $fallback = '' ) {
		return $this->get_shared_post_meta( $post_id, $key, $fallback );
	}

	public function get_about_article_data( $post_id = 0 ) {
		$post_id = absint( $post_id ?: get_the_ID() );
		if ( ! $post_id ) {
			return array(
				'mode' => 'hide',
				'html' => '',
			);
		}
		$mode = $this->shared_post_meta( $post_id, self::ABOUT_MODE, 'default' );
		if ( 'hide' === $mode ) {
			return array(
				'mode' => 'hide',
				'html' => '',
			);
		}
		$custom = $this->shared_post_meta( $post_id, self::ABOUT_CUSTOM, '' );
		if ( 'custom' === $mode && '' !== trim( (string) $custom ) ) {
			return array(
				'mode' => 'custom',
				'html' => wp_kses_post( $custom ),
			);
		}
		$html = 'opinion' === get_post_type( $post_id )
			? $this->setting( 'opinion_disclaimer', self::default_opinion_disclaimer() )
			: $this->setting( 'default_about_html', self::default_about_html() );
		return array(
			'mode' => 'default',
			'html' => wp_kses_post( $html ),
		);
	}

	public function render_about_article_section( $post_id = 0 ) {
		$data = $this->get_about_article_data( $post_id );
		return isset( $data['html'] ) ? (string) $data['html'] : '';
	}

	public function append_about_article( $content ) {
		if ( ! is_singular( $this->list_setting( 'about_post_types' ) ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( apply_filters( 'shongshoy_core_hide_about_article', false, get_the_ID() ) ) {
			return $content;
		}
		$about = $this->render_about_article_section( get_the_ID() );
		if ( '' === trim( $about ) ) {
			return $content;
		}
		return $content . $about;
	}

	public function append_opinion_article_for_legacy_theme( $content ) {
		if ( 'opinion' !== get_post_type() || ! is_singular( 'opinion' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$mode = $this->shared_post_meta( get_the_ID(), self::ABOUT_MODE, 'default' );
		if ( 'hide' === $mode || 'custom' === $mode ) {
			return $content;
		}
		return $content . wp_kses_post( $this->setting( 'opinion_disclaimer', self::default_opinion_disclaimer() ) );
	}

	public function add_opinion_metabox() {
		if ( $this->enabled( 'opinion_enabled' ) ) {
			add_meta_box( 'shongshoy-core-opinion-options', 'Opinion Section', array( $this, 'render_opinion_metabox' ), 'opinion', 'side', 'high' );
		}
	}

	public function render_opinion_metabox( $post ) {
		wp_nonce_field( 'shongshoy_core_opinion_meta', 'shongshoy_core_opinion_meta_nonce' );
		$featured = (bool) get_post_meta( $post->ID, self::OPINION_FEATURED, true );
		$author_name_bn = get_post_meta( $post->ID, self::OPINION_AUTHOR_NAME_BN, true );
		$author_name_en = get_post_meta( $post->ID, self::OPINION_AUTHOR_NAME_EN, true );
		$author_bio_bn = get_post_meta( $post->ID, self::OPINION_AUTHOR_BIO_BN, true );
		$author_bio_en = get_post_meta( $post->ID, self::OPINION_AUTHOR_BIO_EN, true );
		if ( '' === trim( (string) $author_name_bn ) ) {
			$author_name_bn = get_post_meta( $post->ID, self::OPINION_AUTHOR_NAME, true );
		}
		if ( '' === trim( (string) $author_bio_bn ) ) {
			$author_bio_bn = get_post_meta( $post->ID, self::OPINION_AUTHOR_BIO, true );
		}
		?>
		<p><label><input type="checkbox" name="shongshoy_core_opinion_featured" value="1" <?php checked( $featured ); ?>> <strong>গুরুত্বপূর্ণ মতামত</strong></label></p>
		<p class="description">চালু করলে এই লেখাটি নির্বাচিত Opinion sidebar বা shortcode তালিকায় ব্যবহার করা যাবে।</p>
		<hr>
		<p><label for="shongshoy_core_opinion_author_name_bn"><strong>লেখকের নাম (বাংলা)</strong></label><br>
		<input type="text" id="shongshoy_core_opinion_author_name_bn" name="shongshoy_core_opinion_author_name_bn" value="<?php echo esc_attr( $author_name_bn ); ?>" style="width:100%"></p>
		<p><label for="shongshoy_core_opinion_author_bio_bn"><strong>লেখকের পরিচিতি (বাংলা)</strong></label><br>
		<textarea id="shongshoy_core_opinion_author_bio_bn" name="shongshoy_core_opinion_author_bio_bn" rows="3" style="width:100%"><?php echo esc_textarea( $author_bio_bn ); ?></textarea></p>
		<p><label for="shongshoy_core_opinion_author_name_en"><strong>Author name (English)</strong></label><br>
		<input type="text" id="shongshoy_core_opinion_author_name_en" name="shongshoy_core_opinion_author_name_en" value="<?php echo esc_attr( $author_name_en ); ?>" style="width:100%"></p>
		<p><label for="shongshoy_core_opinion_author_bio_en"><strong>Author bio (English)</strong></label><br>
		<textarea id="shongshoy_core_opinion_author_bio_en" name="shongshoy_core_opinion_author_bio_en" rows="3" style="width:100%"><?php echo esc_textarea( $author_bio_en ); ?></textarea></p>
		<p class="description">খালি রাখলে user profile-এর ভাষাভিত্তিক নাম ও bio, তারপর WordPress display name/description ব্যবহার হবে। নিরাপদ HTML ব্যবহার করা যাবে, যেমন &lt;a&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;br&gt; ও &lt;p&gt;।</p>
		<?php
	}

	public function save_opinion_meta( $post_id ) {
		if ( ! isset( $_POST['shongshoy_core_opinion_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_opinion_meta_nonce'] ) ), 'shongshoy_core_opinion_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( empty( $_POST['shongshoy_core_opinion_featured'] ) ) {
			delete_post_meta( $post_id, self::OPINION_FEATURED );
		} else {
			update_post_meta( $post_id, self::OPINION_FEATURED, '1' );
		}
		$author_name_bn = sanitize_text_field( wp_unslash( $_POST['shongshoy_core_opinion_author_name_bn'] ?? '' ) );
		$author_name_en = sanitize_text_field( wp_unslash( $_POST['shongshoy_core_opinion_author_name_en'] ?? '' ) );
		$author_bio_bn = wp_kses_post( wp_unslash( $_POST['shongshoy_core_opinion_author_bio_bn'] ?? '' ) );
		$author_bio_en = wp_kses_post( wp_unslash( $_POST['shongshoy_core_opinion_author_bio_en'] ?? '' ) );
		$this->update_or_delete_post_meta( $post_id, self::OPINION_AUTHOR_NAME_BN, $author_name_bn );
		$this->update_or_delete_post_meta( $post_id, self::OPINION_AUTHOR_NAME_EN, $author_name_en );
		$this->update_or_delete_post_meta( $post_id, self::OPINION_AUTHOR_BIO_BN, $author_bio_bn );
		$this->update_or_delete_post_meta( $post_id, self::OPINION_AUTHOR_BIO_EN, $author_bio_en );
		// Keep 1.4.2 integrations working: the old fields represent Bengali.
		if ( '' === $author_name_bn ) {
			delete_post_meta( $post_id, self::OPINION_AUTHOR_NAME );
		} else {
			update_post_meta( $post_id, self::OPINION_AUTHOR_NAME, $author_name_bn );
		}
		if ( '' === $author_bio_bn ) {
			delete_post_meta( $post_id, self::OPINION_AUTHOR_BIO );
		} else {
			update_post_meta( $post_id, self::OPINION_AUTHOR_BIO, $author_bio_bn );
		}
	}

	private function update_or_delete_post_meta( $post_id, $key, $value ) {
		if ( '' === trim( (string) $value ) ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, $value );
	}

	public function get_localized_author_name( $user_id = 0, $language = '' ) {
		$user_id = absint( $user_id );
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return '';
		}
		$language = $language ? sanitize_key( $language ) : $this->current_language_slug();
		$key = 'en' === $language ? self::AUTHOR_NAME_EN : self::AUTHOR_NAME_BN;
		$name = trim( (string) get_user_meta( $user_id, $key, true ) );
		return '' !== $name ? $name : trim( (string) $user->display_name );
	}

	public function get_author_profile( $post_id = 0, $language = '' ) {
		$post_id = absint( $post_id ?: get_the_ID() );
		$post = $post_id ? get_post( $post_id ) : false;
		if ( ! $post ) {
			return array( 'name' => '', 'bio' => '', 'language' => $this->current_language_slug() );
		}
		$language = $language ? sanitize_key( $language ) : $this->current_language_slug();
		$language = 'en' === $language ? 'en' : 'bn';
		$name_key = 'en' === $language ? self::AUTHOR_NAME_EN : self::AUTHOR_NAME_BN;
		$bio_key = 'en' === $language ? self::AUTHOR_BIO_EN : self::AUTHOR_BIO_BN;
		$name = '';
		$bio = '';

		if ( 'opinion' === $post->post_type ) {
			$post_name_key = 'en' === $language ? self::OPINION_AUTHOR_NAME_EN : self::OPINION_AUTHOR_NAME_BN;
			$post_bio_key = 'en' === $language ? self::OPINION_AUTHOR_BIO_EN : self::OPINION_AUTHOR_BIO_BN;
			$name = trim( (string) get_post_meta( $post_id, $post_name_key, true ) );
			$bio = trim( (string) get_post_meta( $post_id, $post_bio_key, true ) );
			if ( 'bn' === $language && '' === $name ) {
				$name = trim( (string) get_post_meta( $post_id, self::OPINION_AUTHOR_NAME, true ) );
			}
			if ( 'bn' === $language && '' === $bio ) {
				$bio = trim( (string) get_post_meta( $post_id, self::OPINION_AUTHOR_BIO, true ) );
			}
		}

		$user = $post->post_author ? get_userdata( $post->post_author ) : false;
		if ( '' === $name && $user ) {
			$name = trim( (string) get_user_meta( $user->ID, $name_key, true ) );
		}
		if ( '' === $bio && $user ) {
			$bio = trim( (string) get_user_meta( $user->ID, $bio_key, true ) );
		}
		if ( '' === $name && $user ) {
			$name = trim( (string) $user->display_name );
		}
		if ( '' === $bio && $user ) {
			$bio = trim( (string) $user->description );
		}

		return array( 'name' => $name, 'bio' => $bio, 'language' => $language );
	}

	public function filter_author_name( $name ) {
		global $post;
		if ( ! $post || empty( $post->post_author ) ) {
			return $name;
		}
		$localized = $this->get_localized_author_name( $post->post_author );
		return '' !== $localized ? $localized : $name;
	}

	public function render_author_language_fields( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$fields = array(
			'bn_name' => get_user_meta( $user->ID, self::AUTHOR_NAME_BN, true ),
			'en_name' => get_user_meta( $user->ID, self::AUTHOR_NAME_EN, true ),
			'bn_bio'  => get_user_meta( $user->ID, self::AUTHOR_BIO_BN, true ),
			'en_bio'  => get_user_meta( $user->ID, self::AUTHOR_BIO_EN, true ),
		);
		wp_nonce_field( 'shongshoy_core_author_profile', 'shongshoy_core_author_profile_nonce' );
		?>
		<h2>Shongshoy Author Profile</h2>
		<p>বাংলা ও English পাতায় author name এবং bio আলাদাভাবে দেখানোর জন্য এই fields ব্যবহার করা হবে। খালি রাখলে WordPress-এর display name ও description fallback হিসেবে থাকবে।</p>
		<table class="form-table" role="presentation">
			<tr><th><label for="shongshoy_core_author_name_bn">নাম (বাংলা)</label></th><td><input class="regular-text" type="text" id="shongshoy_core_author_name_bn" name="shongshoy_core_author_name_bn" value="<?php echo esc_attr( $fields['bn_name'] ); ?>"></td></tr>
			<tr><th><label for="shongshoy_core_author_bio_bn">পরিচিতি (বাংলা)</label></th><td><textarea class="large-text" rows="4" id="shongshoy_core_author_bio_bn" name="shongshoy_core_author_bio_bn"><?php echo esc_textarea( $fields['bn_bio'] ); ?></textarea></td></tr>
			<tr><th><label for="shongshoy_core_author_name_en">Name (English)</label></th><td><input class="regular-text" type="text" id="shongshoy_core_author_name_en" name="shongshoy_core_author_name_en" value="<?php echo esc_attr( $fields['en_name'] ); ?>"></td></tr>
			<tr><th><label for="shongshoy_core_author_bio_en">Bio (English)</label></th><td><textarea class="large-text" rows="4" id="shongshoy_core_author_bio_en" name="shongshoy_core_author_bio_en"><?php echo esc_textarea( $fields['en_bio'] ); ?></textarea></td></tr>
		</table>
		<?php
	}

	public function save_author_language_fields( $user_id ) {
		if ( ! isset( $_POST['shongshoy_core_author_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_author_profile_nonce'] ) ), 'shongshoy_core_author_profile' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$fields = array(
			self::AUTHOR_NAME_BN => sanitize_text_field( wp_unslash( $_POST['shongshoy_core_author_name_bn'] ?? '' ) ),
			self::AUTHOR_NAME_EN => sanitize_text_field( wp_unslash( $_POST['shongshoy_core_author_name_en'] ?? '' ) ),
			self::AUTHOR_BIO_BN  => wp_kses_post( wp_unslash( $_POST['shongshoy_core_author_bio_bn'] ?? '' ) ),
			self::AUTHOR_BIO_EN  => wp_kses_post( wp_unslash( $_POST['shongshoy_core_author_bio_en'] ?? '' ) ),
		);
		foreach ( $fields as $key => $value ) {
			if ( '' === trim( (string) $value ) ) {
				delete_user_meta( $user_id, $key );
			} else {
				update_user_meta( $user_id, $key, $value );
			}
		}
	}

	public function prepend_opinion_author_profile( $content ) {
		if ( ! is_singular( 'opinion' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post ) {
			return $content;
		}
		$profile = $this->get_author_profile( $post->ID );
		$name = $profile['name'];
		$bio = $profile['bio'];
		if ( '' === $name && '' === $bio ) {
			return $content;
		}
		$initial = $name ?: ( 'en' === $profile['language'] ? 'A' : 'ম' );
		$initial = function_exists( 'mb_substr' ) ? mb_substr( $initial, 0, 1 ) : substr( $initial, 0, 1 );
		$author_label = 'en' === $profile['language'] ? 'Author' : 'লেখক';
		$out = '<section class="ss-opinion-author-card" aria-label="' . esc_attr( 'en' === $profile['language'] ? 'Author profile' : 'লেখক পরিচিতি' ) . '">';
		$out .= '<div class="ss-opinion-author-mark" aria-hidden="true">' . esc_html( $initial ) . '</div>';
		$out .= '<div class="ss-opinion-author-copy"><span class="ss-opinion-author-label">' . esc_html( $author_label ) . '</span>';
		if ( '' !== $name ) {
			$out .= '<h2>' . esc_html( $name ) . '</h2>';
		}
		if ( '' !== $bio ) {
			$out .= '<div class="ss-opinion-author-bio">' . wpautop( wp_kses_post( $bio ) ) . '</div>';
		}
		$out .= '</div></section>';
		return $out . $content;
	}

	public function exclude_opinion_from_main_queries( $query ) {
		if ( is_admin() || ! $query->is_main_query() || $query->is_post_type_archive( 'opinion' ) || $query->is_singular( 'opinion' ) ) {
			return;
		}
		if ( ! ( $query->is_home() || $query->is_front_page() || $query->is_category() || $query->is_tag() || $query->is_search() ) ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( 'opinion' === $post_type ) {
			return;
		}
		if ( 'any' === $post_type ) {
			$query->set( 'post_type', array( 'post', 'page' ) );
		} elseif ( is_array( $post_type ) ) {
			$filtered = array_values( array_diff( $post_type, array( 'opinion' ) ) );
			$query->set( 'post_type', $filtered ?: array( 'post' ) );
		}
	}

	/* -----------------------------------------------------------------
	 * Opinion post type and migration helpers.
	 * ----------------------------------------------------------------- */
	public function register_opinion_bulk_action( $actions ) {
		if ( $this->enabled( 'opinion_enabled' ) ) {
			$actions['ss_move_to_opinion'] = 'মতামত বিভাগে স্থানান্তর করুন';
		}
		return $actions;
	}

	public function handle_opinion_bulk_action( $redirect_to, $action, $post_ids ) {
		if ( 'ss_move_to_opinion' !== $action || ! $this->enabled( 'opinion_enabled' ) ) {
			return $redirect_to;
		}

		$moved = 0;
		$failed = 0;
		foreach ( (array) $post_ids as $post_id ) {
			$post = get_post( absint( $post_id ) );
			if ( ! $post || 'post' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$result = Shongshoy_Core_Opinion_Redirects::convert( $post );
			if ( is_wp_error( $result ) ) {
				$failed++;
			} else {
				$moved++;
			}
		}
		return add_query_arg( array( 'ss_opinion_moved' => $moved, 'ss_opinion_failed' => $failed ), $redirect_to );
	}

	public function opinion_admin_notice() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( ! empty( $_GET['ss_opinion_failed'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Some posts could not be moved safely. Review existing Insight redirects and the old permalinks before retrying.', 'shongshoy-core' ) . '</p></div>';
		}
		$count = absint( $_GET['ss_opinion_moved'] ?? 0 );
		if ( ! $count ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( '%dটি পোস্ট মতামত বিভাগে স্থানান্তরিত হয়েছে।', $count ) ) . '</p></div>';
	}

	public function redirect_legacy_opinion_url() {
		Shongshoy_Core_Opinion_Redirects::redirect_legacy();
	}

	/* -----------------------------------------------------------------
	 * SEO, Rank Math, locale, video schema.
	 * ----------------------------------------------------------------- */

	public function current_locale() {
		$locale = get_locale();
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_locale = pll_current_language( 'locale' );
			if ( is_string( $pll_locale ) && '' !== trim( $pll_locale ) ) {
				$locale = $pll_locale;
			}
		}
		return apply_filters( 'shongshoy_core_current_locale', $locale );
	}

	public function html_lang() {
		return str_replace( '_', '-', $this->current_locale() );
	}

	public function language_attributes( $output, $doctype = 'html' ) {
		return $output;
	}

	public function og_locale() {
		return $this->current_locale();
	}

	public function robots( $robots ) {
		return $robots;
	}

	public function rankmath_search_url( $url ) {
		return $url;
	}

	public function rankmath_schema_foundation( $data, $jsonld ) {
		return $data;
	}



	private function clean_text( $value ) {
		$value = is_string( $value ) ? $value : '';
		$value = wp_strip_all_tags( strip_shortcodes( $value ) );
		$charset = get_bloginfo( 'charset' ) ?: 'UTF-8';
		for ( $pass = 0; $pass < 3; $pass++ ) {
			$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, $charset );
			if ( $decoded === $value ) {
				break;
			}
			$value = $decoded;
		}
		$value = preg_replace( '/[\s\x{00A0}]+/u', ' ', $value );
		return trim( $value );
	}

	public function clean_seo_description( $description ) {
		return $this->clean_text( $description );
	}



	public function video_schema( $data, $jsonld ) {
		return $data;
	}


	/* -----------------------------------------------------------------
	 * Auth helpers.
	 * ----------------------------------------------------------------- */
	private function boot_auth() {
		add_shortcode( 'shongshoy_login_form', array( $this, 'login_shortcode' ) );
		add_shortcode( 'shongshoy_registration_form', array( $this, 'registration_shortcode' ) );
		add_action( 'template_redirect', array( $this, 'handle_auth_forms' ) );
	}

	public function login_shortcode() {
		if ( is_user_logged_in() ) {
			return '<p class="shongshoy-core-auth-message">' . esc_html__( 'You are already logged in.', 'shongshoy-core' ) . '</p>';
		}
		return wp_login_form( array( 'echo' => false, 'redirect' => home_url( '/' ) ) );
	}

	public function registration_shortcode() {
		if ( is_user_logged_in() ) {
			return '<p class="shongshoy-core-auth-message">' . esc_html__( 'You are already logged in.', 'shongshoy-core' ) . '</p>';
		}
		if ( ! get_option( 'users_can_register' ) ) {
			return '<p class="shongshoy-core-auth-message">' . esc_html__( 'Registration is currently closed.', 'shongshoy-core' ) . '</p>';
		}
		ob_start();
		?>
		<form class="shongshoy-core-register" method="post">
			<?php wp_nonce_field( 'shongshoy_core_register', 'shongshoy_core_register_nonce' ); ?>
			<p><label><?php esc_html_e( 'Username', 'shongshoy-core' ); ?><input type="text" name="user_login" required></label></p>
			<p><label><?php esc_html_e( 'Email', 'shongshoy-core' ); ?><input type="email" name="user_email" required></label></p>
			<p class="shongshoy-core-hp"><label>Leave empty<input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></p>
			<p><button type="submit" name="shongshoy_core_register_submit" value="1"><?php esc_html_e( 'Register', 'shongshoy-core' ); ?></button></p>
		</form>
		<?php
		return ob_get_clean();
	}

	public function handle_auth_forms() {
		if ( empty( $_POST['shongshoy_core_register_submit'] ) ) {
			return;
		}
		if ( is_user_logged_in() || ! get_option( 'users_can_register' ) || ! is_string( $_POST['shongshoy_core_register_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_register_nonce'] ) ), 'shongshoy_core_register' ) ) {
			return;
		}
		if ( ! empty( $_POST['website_url'] ) ) {
			wp_die( esc_html__( 'Registration failed.', 'shongshoy-core' ) );
		}
		$username = sanitize_user( $this->posted_string( 'user_login' ) );
		$email = sanitize_email( $this->posted_string( 'user_email' ) );
		$user_id = register_new_user( $username, $email );
		if ( is_wp_error( $user_id ) ) {
			wp_die( esc_html( $user_id->get_error_message() ) );
		}
		wp_safe_redirect( add_query_arg( 'registered', '1', wp_get_referer() ?: home_url( '/' ) ) );
		exit;
	}

	/* -----------------------------------------------------------------
	 * Site policy.
	 * ----------------------------------------------------------------- */
	private function boot_policy() {
		$security  = $this->enabled( 'security_policy' ) && ! $this->legacy_theme_handles( 'security_policy' );
		$performance = $this->enabled( 'performance_policy' ) && ! $this->legacy_theme_handles( 'performance_policy' );

		if ( $performance && $this->enabled( 'disable_emojis' ) ) {
			$this->disable_emojis();
			add_filter( 'emoji_svg_url', '__return_false' );
			add_filter( 'tiny_mce_plugins', array( $this, 'disable_emojis_tinymce' ) );
			add_filter( 'wp_resource_hints', array( $this, 'remove_emoji_resource_hints' ), 10, 2 );
			add_filter( 'the_content', array( $this, 'restore_native_emoji_markup' ), 7 );
			add_filter( 'the_excerpt', array( $this, 'restore_native_emoji_markup' ), 7 );
			add_filter( 'widget_text', array( $this, 'restore_native_emoji_markup' ), 7 );
			add_filter( 'widget_text_content', array( $this, 'restore_native_emoji_markup' ), 7 );
			add_filter( 'comment_text', array( $this, 'restore_native_emoji_markup' ), 7 );
		}
		if ( $performance && $this->enabled( 'resource_hints' ) ) {
			add_action( 'wp_head', array( $this, 'resource_hints' ), 1 );
		}
		if ( $security && $this->enabled( 'disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', array( 'Shongshoy_Core_SEO_Compatibility', 'xmlrpc_enabled' ), 20 );
			add_filter( 'xmlrpc_methods', array( 'Shongshoy_Core_SEO_Compatibility', 'xmlrpc_methods' ), 1100 );
			add_filter( 'wp_headers', array( $this, 'remove_pingback_header' ) );
		}
		if ( $security && $this->enabled( 'block_author_enum' ) ) {
			add_action( 'template_redirect', array( $this, 'block_author_enum' ), 0 );
		}
		if ( $performance && $this->enabled( 'remove_global_styles' ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'remove_global_styles' ), 100 );
		}
		if ( $performance && $this->enabled( 'remove_jquery_migrate' ) ) {
			add_action( 'wp_default_scripts', array( $this, 'remove_jquery_migrate' ) );
		}
	}

	public function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	}

	public function disable_emojis_tinymce( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	public function remove_emoji_resource_hints( $urls, $relation_type ) {
		if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}

		return array_values(
			array_filter(
				$urls,
				function ( $url ) {
					return false === strpos( (string) $url, 's.w.org' );
				}
			)
		);
	}

	public function restore_native_emoji_markup( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, 'emoji' ) ) {
			return $content;
		}

		return preg_replace_callback(
			'/<img\b(?=[^>]*\bemoji\b)(?=[^>]*\balt=(["\'])(.*?)\1)[^>]*>/i',
			function ( $match ) {
				return esc_html( html_entity_decode( $match[2], ENT_QUOTES, get_bloginfo( 'charset' ) ?: 'UTF-8' ) );
			},
			$content
		);
	}

	public function resource_hints() {
		if ( is_admin() ) {
			return;
		}
		echo '<link rel="preconnect" href="https://assets.shongshoy.com" crossorigin>' . "\n";
		echo '<link rel="preconnect" href="https://cdn.shongshoy.com" crossorigin>' . "\n";
		echo '<link rel="dns-prefetch" href="//assets.shongshoy.com">' . "\n";
		echo '<link rel="dns-prefetch" href="//cdn.shongshoy.com">' . "\n";
	}

	public function remove_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	public function block_author_enum() {
		if ( is_author() && is_string( $_GET['author'] ?? null ) && preg_match( '/^\d+$/', (string) wp_unslash( $_GET['author'] ) ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public function remove_global_styles() {
		wp_dequeue_style( 'global-styles' );
	}

	public function remove_jquery_migrate( $scripts ) {
		if ( is_admin() || is_customize_preview() || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$jquery = $scripts->registered['jquery'];
		if ( ! empty( $jquery->deps ) ) {
			$jquery->deps = array_values( array_diff( $jquery->deps, array( 'jquery-migrate' ) ) );
		}
	}

	public function cache_control_override() {
		// Deliberately retained as a no-op for old integrations. Cache policy
		// belongs at Cloudflare/server level, never in a generic page hook.
		return;
	}

	public function print_speculation_rules() {
		if ( is_admin() || function_exists( 'wp_print_speculation_rules' ) || function_exists( 'wp_get_speculation_rules_configuration' ) ) {
			return;
		}
		$rules = array(
			'prefetch' => array(
				array(
					'source' => 'document',
					'where' => array(
						'and' => array(
							array( 'not' => array( 'href_matches' => '*/page/*' ) ),
							array( 'not' => array( 'href_matches' => '*?ss_print=*' ) ),
						),
					),
					'eagerness' => 'moderate',
				),
			),
		);
		echo "\n<script type=\"speculationrules\">" . wp_json_encode( $rules, JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}

	/* -----------------------------------------------------------------
	 * Admin dashboard.
	 * ----------------------------------------------------------------- */
	public function admin_menu() {
		add_menu_page(
			__( 'Shongshoy Core', 'shongshoy-core' ),
			__( 'Shongshoy Core', 'shongshoy-core' ),
			'manage_options',
			'shongshoy-core',
			array( $this, 'render_dashboard' ),
			'dashicons-shield-alt',
			58
		);
	}

	public function admin_assets( $hook ) {
		if ( 'toplevel_page_shongshoy-core' !== $hook ) {
			return;
		}
		if ( current_user_can( 'manage_options' ) && isset( $_GET['ss_core_opinion_handoff'] ) ) {
			wp_enqueue_script( 'shongshoy-core-opinion-handoff', SHONGSHOY_CORE_URL . 'assets/js/opinion-handoff.js', array(), SHONGSHOY_CORE_VERSION, true );
		}
		wp_register_style( 'shongshoy-core-admin', false, array(), SHONGSHOY_CORE_VERSION );
		wp_enqueue_style( 'shongshoy-core-admin' );
		wp_add_inline_style( 'shongshoy-core-admin', '
.ss-core-wrap{max-width:1180px}.ss-core-hero{margin:20px 0;padding:24px;border:1px solid #dbeafe;background:linear-gradient(135deg,#f8fbff,#eef8ff);border-radius:10px}.ss-core-hero h1{margin:0 0 8px;font-size:30px}.ss-core-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.ss-core-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;box-shadow:0 8px 24px rgba(15,23,42,.04)}.ss-core-card h2{margin:0 0 12px;font-size:18px}.ss-core-field{display:grid;grid-template-columns:240px 1fr;gap:12px;align-items:start;margin:12px 0}.ss-core-field label{font-weight:600}.ss-core-field input[type=text],.ss-core-field input[type=url],.ss-core-field input[type=number],.ss-core-field textarea,.ss-core-field select{width:100%;max-width:620px}.ss-core-checks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 18px}.ss-core-status{display:flex;flex-wrap:wrap;gap:8px}.ss-core-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 9px;border-radius:999px;background:#f1f5f9;color:#334155;font-weight:600}.ss-core-badge.ok{background:#dcfce7;color:#166534}.ss-core-badge.warn{background:#fef3c7;color:#92400e}@media(max-width:900px){.ss-core-grid,.ss-core-field{grid-template-columns:1fr}.ss-core-checks{grid-template-columns:1fr}}' );
	}

	public function maybe_save_settings() {
		if ( empty( $_POST['shongshoy_core_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['shongshoy_core_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shongshoy_core_nonce'] ) ), 'shongshoy_core_save' ) ) {
			return;
		}

		$defaults = self::defaults();
		$checkboxes = array(
			'compat_mode','external_featured_image','footnotes','toc','about_article','auth_shortcodes','security_policy','performance_policy','speculation_rules','disable_xmlrpc','block_author_enum','disable_emojis','resource_hints','remove_global_styles','remove_jquery_migrate','cache_control_override','toc_auto','toc_replace_shortcodes','toc_collapsible','toc_collapsed','toc_smooth_scroll',
			'opinion_enabled','internal_links','mathjax_enabled','mathjax_chemistry',
		);
		// Start from the complete stored settings object. This prevents saving
		// the Core screen from erasing future or integration-owned values.
		$new = array_merge( $defaults, $this->settings() );
		foreach ( $checkboxes as $key ) {
			$new[ $key ] = empty( $_POST[ $key ] ) ? 0 : 1;
		}
		$new['toc_min_headings'] = max( 1, min( 20, absint( $_POST['toc_min_headings'] ?? $new['toc_min_headings'] ) ) );
		$new['toc_scroll_offset'] = max( 0, min( 240, absint( $_POST['toc_scroll_offset'] ?? $new['toc_scroll_offset'] ) ) );
		$new['internal_links_max'] = max( 0, min( 20, absint( $_POST['internal_links_max'] ?? $new['internal_links_max'] ) ) );
		foreach ( array( 'toc_title_bn','toc_title_en','toc_show_bn','toc_hide_bn','toc_show_en','toc_hide_en','toc_levels','toc_position','toc_numbering','external_image_post_types','about_post_types','toc_post_types','default_og_image','site_locale','auth_login_slug','auth_register_slug','internal_links_post_types','preferred_sources_post_types','mathjax_post_types' ) as $key ) {
			$new[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ?? $new[ $key ] ) );
		}
		$new['mathjax_script_url'] = $this->sanitize_mathjax_script_url( wp_unslash( $_POST['mathjax_script_url'] ?? $new['mathjax_script_url'] ) );
		$new['internal_links_rules_url'] = $this->normalise_internal_links_rules_url( wp_unslash( $_POST['internal_links_rules_url'] ?? $new['internal_links_rules_url'] ) );
		$new['toc_exclude'] = sanitize_textarea_field( wp_unslash( $_POST['toc_exclude'] ?? $new['toc_exclude'] ) );
		$new['default_about_html'] = wp_kses_post( wp_unslash( $_POST['default_about_html'] ?? $new['default_about_html'] ) );
		$new['opinion_disclaimer'] = wp_kses_post( wp_unslash( $_POST['opinion_disclaimer'] ?? $new['opinion_disclaimer'] ) );
		$new['internal_links_rules_json'] = $this->normalise_internal_links_json( wp_unslash( $_POST['internal_links_rules_json'] ?? $new['internal_links_rules_json'] ) );
		$new['preferred_sources_json'] = $this->normalise_preferred_sources_json( wp_unslash( $_POST['preferred_sources_json'] ?? $new['preferred_sources_json'] ) );

		$previous = $this->settings();
		update_option( self::OPTION, $new, false );
		$this->settings = $new;
		$this->settings_loaded = true;
		if ( $previous['internal_links_rules_url'] !== $new['internal_links_rules_url'] || empty( $previous['internal_links'] ) !== empty( $new['internal_links'] ) ) {
			$this->schedule_internal_link_refresh();
		}
		if ( empty( $previous['opinion_enabled'] ) !== empty( $new['opinion_enabled'] ) ) {
			if ( $new['opinion_enabled'] ) {
				self::register_opinion_type();
			} elseif ( post_type_exists( 'opinion' ) ) {
				unregister_post_type( 'opinion' );
			}
			self::request_rewrite_refresh();
		}
		add_settings_error( 'shongshoy_core', 'saved', __( 'Shongshoy Core settings saved.', 'shongshoy-core' ), 'updated' );
	}

	public function render_dashboard() {
		$settings = $this->settings();
		?>
		<div class="wrap ss-core-wrap">
			<div class="ss-core-hero">
				<h1><?php esc_html_e( 'Shongshoy Core', 'shongshoy-core' ); ?></h1>
				<p><?php esc_html_e( 'Theme-independent Shongshoy functionality, SEO integrations, content tools, and migration-safe APIs.', 'shongshoy-core' ); ?></p>
				<div class="ss-core-status">
					<?php foreach ( $this->diagnostics() as $item ) : ?>
						<span class="ss-core-badge <?php echo esc_attr( $item['status'] ); ?>"><?php echo esc_html( $item['label'] ); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
			<?php settings_errors( 'shongshoy_core' ); ?>
			<form method="post">
				<?php wp_nonce_field( 'shongshoy_core_save', 'shongshoy_core_nonce' ); ?>
				<input type="hidden" name="shongshoy_core_save" value="1">
				<div class="ss-core-grid">
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Core Features', 'shongshoy-core' ); ?></h2>
						<div class="ss-core-checks">
							<?php
							foreach ( array(
								'compat_mode' => 'Theme compatibility auto-suspend',
								'external_featured_image' => 'External Featured Image',
								'footnotes' => '((...)) Footnotes',
								'toc' => 'Native TOC',
								'about_article' => 'About This Article',
								'auth_shortcodes' => 'Auth shortcodes',
								'security_policy' => 'Security policy',
								'performance_policy' => 'Performance policy',
								'speculation_rules' => 'Speculation rules',
							) as $key => $label ) :
								$this->checkbox( $key, $label, $settings );
							endforeach;
							?>
						</div>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Policy Controls', 'shongshoy-core' ); ?></h2>
						<div class="ss-core-checks">
							<?php
							foreach ( array(
								'disable_xmlrpc' => 'Disable authenticated XML-RPC methods',
								'block_author_enum' => 'Block author enumeration',
								'disable_emojis' => 'Disable WordPress emojis',
								'resource_hints' => 'R2/CDN resource hints',
								'remove_global_styles' => 'Remove Gutenberg global styles',
								'remove_jquery_migrate' => 'Remove jQuery Migrate',
							) as $key => $label ) :
								$this->checkbox( $key, $label, $settings );
							endforeach;
							?>
						</div>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Content Features', 'shongshoy-core' ); ?></h2>
						<?php
						$this->text_field( 'external_image_post_types', 'External image post types', $settings );
						$this->text_field( 'about_post_types', 'About section post types', $settings );
						$this->textarea_field( 'default_about_html', 'Default About HTML', $settings, 8 );
						?>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Opinion Section', 'shongshoy-core' ); ?></h2>
						<p><?php esc_html_e( 'Create a separate /opinion/ section and move selected posts from the Posts screen using the bulk action. IDs, authors, dates, featured images, comments, revisions, and post metadata remain attached to the post.', 'shongshoy-core' ); ?></p>
						<p><a href="<?php echo esc_url( Shongshoy_Core_Opinion_Redirects::handoff_url() ); ?>"><?php esc_html_e( 'Open Opinion redirect handoff', 'shongshoy-core' ); ?></a></p>
						<?php $this->checkbox( 'opinion_enabled', 'Enable Opinion post type', $settings ); ?>
						<?php $this->textarea_field( 'opinion_disclaimer', 'Opinion About This Article disclaimer', $settings, 8 ); ?>
						<p class="description"><?php esc_html_e( 'The disclaimer is appended automatically to Opinion posts when their About section mode is Default. You can override or hide it per post from the About This Article box.', 'shongshoy-core' ); ?></p>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'TOC Settings', 'shongshoy-core' ); ?></h2>
						<div class="ss-core-checks">
							<?php
							foreach ( array(
								'toc_auto' => 'Auto insert',
								'toc_replace_shortcodes' => 'Replace [toc] / [no_toc]',
								'toc_collapsible' => 'Collapsible',
								'toc_collapsed' => 'Collapsed by default',
								'toc_smooth_scroll' => 'Smooth scroll',
							) as $key => $label ) :
								$this->checkbox( $key, $label, $settings );
							endforeach;
							?>
						</div>
						<p class="description">TOC labels follow the active Polylang language. The legacy global title is kept as a fallback for older integrations.</p>
						<?php
						$this->text_field( 'toc_title_bn', 'TOC title (বাংলা)', $settings );
						$this->text_field( 'toc_title_en', 'TOC title (English)', $settings );
						$this->text_field( 'toc_show_bn', 'Show label (বাংলা)', $settings );
						$this->text_field( 'toc_hide_bn', 'Hide label (বাংলা)', $settings );
						$this->text_field( 'toc_show_en', 'Show label (English)', $settings );
						$this->text_field( 'toc_hide_en', 'Hide label (English)', $settings );
						$this->text_field( 'toc_levels', 'Heading levels', $settings );
						$this->number_field( 'toc_min_headings', 'Minimum headings', $settings );
						$this->select_field( 'toc_position', 'Auto insert position', $settings, array( 'before_first_heading', 'after_first_paragraph', 'top', 'shortcode_only' ) );
						$this->select_field( 'toc_numbering', 'Numbering', $settings, array( 'hierarchical', 'decimal', 'none' ) );
						$this->number_field( 'toc_scroll_offset', 'Scroll offset', $settings );
						$this->text_field( 'toc_post_types', 'TOC post types', $settings );
						$this->textarea_field( 'toc_exclude', 'Exclude headings', $settings, 4 );
						?>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Mathematical and Scientific Notation', 'shongshoy-core' ); ?></h2>
						<p><?php esc_html_e( 'Optional MathJax rendering for technical articles. It loads only on an eligible singular page that contains supported notation, so ordinary articles receive no extra script.', 'shongshoy-core' ); ?></p>
						<?php $this->checkbox( 'mathjax_enabled', 'Enable MathJax rendering', $settings ); ?>
						<?php $this->checkbox( 'mathjax_chemistry', 'Enable chemistry notation (\\ce and \\pu)', $settings ); ?>
						<?php $this->text_field( 'mathjax_post_types', 'Post types', $settings ); ?>
						<?php $this->mathjax_url_field( 'mathjax_script_url', 'MathJax script URL', $settings ); ?>
						<p class="description"><?php esc_html_e( 'For security, only the official jsDelivr URL or an HTTPS file hosted on shongshoy.com is accepted. Use a first-party hosted copy when your Content-Security-Policy blocks external scripts.', 'shongshoy-core' ); ?></p>
						<details><summary><?php esc_html_e( 'Supported notation', 'shongshoy-core' ); ?></summary><pre style="white-space:pre-wrap;background:#f6f7f7;padding:10px;border:1px solid #dcdcde">Inline: \\(E = mc^2\\)
Display: \\[\\int_0^1 x^2 dx\\] or $$\\frac{a}{b}$$
Shortcode: [shongshoy_math]\\sum_{n=1}^{\\infty} \\frac{1}{n^2}[/shongshoy_math]
Inline shortcode: [shongshoy_math display="inline"]a^2+b^2=c^2[/shongshoy_math]
Chemistry: \\ce{H2O + CO2 -> H2CO3}</pre></details>
						<p class="description"><?php esc_html_e( 'Single-dollar delimiters are intentionally disabled. Add shongshoy-no-mathjax to an HTML wrapper when a supported delimiter must remain literal.', 'shongshoy-core' ); ?></p>
					</div>
					<div class="ss-core-card ss-core-links-card">
						<h2><?php esc_html_e( 'Contextual Internal Links', 'shongshoy-core' ); ?></h2>
						<p><?php esc_html_e( 'Inject up to 5–10 contextual links into virtual/reference content at render time. Original post content is never rewritten and existing Related Articles sections are left untouched.', 'shongshoy-core' ); ?></p>
						<?php $this->checkbox( 'internal_links', 'Enable contextual link injection', $settings ); ?>
						<?php $this->number_field( 'internal_links_max', 'Maximum links per page (5–10)', $settings ); ?>
						<?php $this->text_field( 'internal_links_post_types', 'Post types', $settings ); ?>
						<?php $this->url_field( 'internal_links_rules_url', 'Cloudflare R2 rules URL', $settings ); ?>
						<p class="description"><?php esc_html_e( 'Optional. Paste the public CDN URL of your JSON rules file. The cached R2 file is used first; the dashboard JSON below remains the fallback if it cannot be read. A scheduled refresh updates the cache.', 'shongshoy-core' ); ?></p>
						<?php $this->textarea_field( 'internal_links_rules_json', 'Rules JSON', $settings, 18 ); ?>
						<p class="description"><?php esc_html_e( 'Each rule may contain id, enabled, label, url, post_id, keywords and variants. The longest matching keyword is preferred; links are skipped inside existing links, headings, quotes and code.', 'shongshoy-core' ); ?></p>
						<details><summary><?php esc_html_e( 'Show JSON template', 'shongshoy-core' ); ?></summary><pre style="white-space:pre-wrap;background:#f6f7f7;padding:10px;border:1px solid #dcdcde">[
  {
    "id": "islam-slavery",
    "enabled": 1,
    "label": "ইসলামে অমানবিক দাসপ্রথা",
    "url": "https://www.shongshoy.com/example/",
    "post_id": 0,
    "keywords": ["দাসপ্রথা"],
    "variants": ["দাসপ্রথার", "দাসপ্রথায়", "দাসপ্রথাকে"]
  }
]</pre></details>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Preferred Sources', 'shongshoy-core' ); ?></h2>
						<p><?php esc_html_e( 'Keep a reusable library of authoritative sources. Select them from the Preferred Sources box while editing a post; the metadata is available to translation and reference integrations.', 'shongshoy-core' ); ?></p>
						<?php $this->text_field( 'preferred_sources_post_types', 'Post types with source box', $settings ); ?>
						<?php $this->textarea_field( 'preferred_sources_json', 'Source library JSON', $settings, 10 ); ?>
						<p class="description"><?php esc_html_e( 'Each item uses id, label, url and optional note. Only valid HTTP(S) URLs are saved. Example: [{"id":"sunnah-com","label":"Sunnah.com","url":"https://sunnah.com/","note":"English hadith source"}]', 'shongshoy-core' ); ?></p>
					</div>
					<div class="ss-core-card">
						<h2><?php esc_html_e( 'Auth Helpers', 'shongshoy-core' ); ?></h2>
						<?php
						$this->text_field( 'auth_login_slug', 'Login page slug', $settings );
						$this->text_field( 'auth_register_slug', 'Registration page slug', $settings );
						?>
						<p><code>[shongshoy_login_form]</code> <code>[shongshoy_registration_form]</code></p>
					</div>
				</div>
				<p><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save Shongshoy Core Settings', 'shongshoy-core' ); ?></button></p>
			</form>
			<?php if ( current_user_can( 'manage_options' ) && isset( $_GET['ss_core_opinion_handoff'] ) ) : ?>
				<section id="ss-core-opinion-handoff" class="ss-core-card">
					<?php Shongshoy_Core_Opinion_Redirects::render(); ?>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	private function diagnostics() {
		return array(
			array( 'label' => 'Version ' . SHONGSHOY_CORE_VERSION, 'status' => 'ok' ),
			array( 'label' => $this->legacy_theme_handles( 'toc' ) ? 'Theme TOC active' : 'Core TOC ready', 'status' => $this->legacy_theme_handles( 'toc' ) ? 'warn' : 'ok' ),
			array( 'label' => $this->legacy_theme_handles( 'external_featured_image' ) ? 'Theme external image active' : 'Core external image ready', 'status' => $this->legacy_theme_handles( 'external_featured_image' ) ? 'warn' : 'ok' ),
			array( 'label' => $this->enabled( 'mathjax_enabled' ) ? 'MathJax enabled on demand' : 'MathJax disabled', 'status' => 'ok' ),
		);
	}

	private function checkbox( $key, $label, $settings ) {
		echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" ' . checked( ! empty( $settings[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	private function text_field( $key, $label, $settings ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $key ) . '" type="text" name="' . esc_attr( $key ) . '" value="' . esc_attr( $settings[ $key ] ?? '' ) . '"></div>';
	}

	private function url_field( $key, $label, $settings ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $key ) . '" type="url" name="' . esc_attr( $key ) . '" value="' . esc_attr( $settings[ $key ] ?? '' ) . '" placeholder="https://cdn.shongshoy.com/config/core-internal-links.json"></div>';
	}

	private function mathjax_url_field( $key, $label, $settings ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $key ) . '" type="url" name="' . esc_attr( $key ) . '" value="' . esc_attr( $settings[ $key ] ?? '' ) . '" placeholder="https://cdn.jsdelivr.net/npm/mathjax@4/tex-chtml.js"></div>';
	}

	private function number_field( $key, $label, $settings ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $key ) . '" type="number" name="' . esc_attr( $key ) . '" value="' . esc_attr( $settings[ $key ] ?? 0 ) . '"></div>';
	}

	private function textarea_field( $key, $label, $settings, $rows = 5 ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><textarea id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="' . absint( $rows ) . '">' . esc_textarea( $settings[ $key ] ?? '' ) . '</textarea></div>';
	}

	private function select_field( $key, $label, $settings, $choices ) {
		echo '<div class="ss-core-field"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
		foreach ( $choices as $choice ) {
			echo '<option value="' . esc_attr( $choice ) . '" ' . selected( $settings[ $key ] ?? '', $choice, false ) . '>' . esc_html( $choice ) . '</option>';
		}
		echo '</select></div>';
	}

	private function select( $value, $allowed, $fallback ) {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}

register_activation_hook( __FILE__, array( 'Shongshoy_Core', 'activate' ) );
Shongshoy_Core::instance();

if ( ! function_exists( 'shongshoy_core' ) ) {
	function shongshoy_core() {
		return Shongshoy_Core::instance();
	}
}

if ( ! function_exists( 'shongshoy_core_get_external_featured_image_url' ) ) {
	function shongshoy_core_get_external_featured_image_url( $post_id = 0 ) {
		$post_id = $post_id ?: get_the_ID();
		return $post_id ? shongshoy_core()->external_image_url( $post_id ) : '';
	}
}

if ( ! function_exists( 'shongshoy_core_resolve_social_image' ) ) {
	function shongshoy_core_resolve_social_image( $post_id = 0 ) {
		return shongshoy_core()->resolve_social_image( $post_id );
	}
}

if ( ! function_exists( 'shongshoy_core_get_preferred_sources' ) ) {
	function shongshoy_core_get_preferred_sources( $post_id = 0 ) {
		return shongshoy_core()->get_preferred_sources( $post_id );
	}
}

if ( ! function_exists( 'shongshoy_core_render_preferred_sources' ) ) {
	function shongshoy_core_render_preferred_sources( $post_id = 0, $title = 'Preferred Sources' ) {
		return shongshoy_core()->render_preferred_sources( $post_id, $title );
	}
}

if ( ! function_exists( 'shongshoy_core_get_shared_post_meta' ) ) {
	function shongshoy_core_get_shared_post_meta( $post_id, $key, $fallback = '' ) {
		return shongshoy_core()->get_shared_post_meta( $post_id, $key, $fallback );
	}
}

if ( ! function_exists( 'shongshoy_core_get_author_profile' ) ) {
	function shongshoy_core_get_author_profile( $post_id = 0, $language = '' ) {
		return shongshoy_core()->get_author_profile( $post_id, $language );
	}
}

if ( ! function_exists( 'shongshoy_core_get_localized_author_name' ) ) {
	function shongshoy_core_get_localized_author_name( $user_id = 0, $language = '' ) {
		return shongshoy_core()->get_localized_author_name( $user_id, $language );
	}
}

if ( ! function_exists( 'shongshoy_core_render_about_article_section' ) ) {
	function shongshoy_core_render_about_article_section( $post_id = 0 ) {
		return shongshoy_core()->render_about_article_section( $post_id );
	}
}

if ( ! function_exists( 'shongshoy_core_is_knowledgebase_context' ) ) {
	function shongshoy_core_is_knowledgebase_context() {
		$types = array( 'knowledgebase', 'bp_article' );
		$taxes = array( 'knowledgebase_cat', 'knowledgebase_tag', 'bp_category', 'bp_tag' );
		return is_singular( $types ) || is_post_type_archive( $types ) || is_tax( $taxes ) || ( function_exists( 'get_query_var' ) && get_query_var( 'ss_kb_view' ) );
	}
}
