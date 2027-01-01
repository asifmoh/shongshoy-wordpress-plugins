<?php

defined( 'ABSPATH' ) || exit;

final class SSHP_Plugin {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', array( $this, 'load_textdomain' ) );
        add_action( 'widgets_init', array( $this, 'register_widget_areas' ) );
        add_filter( 'template_include', array( $this, 'template_include' ), 9999 );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ), 99 );
        add_filter( 'body_class', array( $this, 'body_classes' ) );

        if ( is_admin() ) {
            SSHP_Settings::instance();
        }
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'shongshoy-homepage-builder', false, dirname( plugin_basename( SSHP_FILE ) ) . '/languages' );
    }

    public function register_widget_areas() {
        for ( $i = 1; $i <= 4; $i++ ) {
            register_sidebar(
                array(
                    'name'          => sprintf( __( 'Homepage Custom Area %d', 'shongshoy-homepage-builder' ), $i ),
                    'id'            => 'sshp-custom-area-' . $i,
                    'description'   => __( 'Use this area inside a Homepage Builder Widget Area section.', 'shongshoy-homepage-builder' ),
                    'before_widget' => '<div id="%1$s" class="widget %2$s sshp-embedded-widget">',
                    'after_widget'  => '</div>',
                    'before_title'  => '<h3 class="widget-title">',
                    'after_title'   => '</h3>',
                )
            );
        }
    }

    /** Keep the existing slug keys so 2.0.x layouts work without a migration. */
    public static function taxonomy( $value ) {
        return 'post_tag' === $value ? 'post_tag' : 'category';
    }

    public static function defaults() {
        return array(
            'enabled'               => 1,
            'preset'                => 'hybrid',
            'sidebar'               => 'show',
            'density'               => 'comfortable',
            'accent_color'          => '#1f5f8b',
            'dedupe'                => 1,
            'top_enabled'           => 1,
            'slider_taxonomy'       => 'category',
            'slider_category'       => 'sticky',
            'slider_count'          => 4,
            'beside_taxonomy'       => 'category',
            'beside_category'       => 'sticky-notes',
            'beside_count'          => 4,
            'slider_autoplay'       => 6000,
            'top_show_meta'         => 1,
            'sections'              => self::default_sections(),
        );
    }

    public static function default_sections() {
        return array(
            array(
                'enabled'        => 1,
                'type'           => 'category_directory',
                'title'          => 'বিষয় অনুসারে পড়ুন',
                'width'          => 'full',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => '',
                'count'          => 12,
                'excerpt_words'  => 18,
                'image_mode'     => 'none',
                'columns'        => 4,
                'show_more_text' => '',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => 'islam,science,religion,history,feminism,philosophy',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
            array(
                'enabled'        => 1,
                'type'           => 'category_digest',
                'title'          => 'সম্পাদকের নির্বাচন',
                'width'          => 'full',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => 'editorial',
                'count'          => 6,
                'excerpt_words'  => 28,
                'image_mode'     => 'lead',
                'columns'        => 2,
                'show_more_text' => 'আরও পড়ুন',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => '',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
            array(
                'enabled'        => 1,
                'type'           => 'article_list',
                'title'          => 'বিজ্ঞান বিষয়ক প্রবন্ধ',
                'width'          => 'half',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => 'science',
                'count'          => 6,
                'excerpt_words'  => 20,
                'image_mode'     => 'none',
                'columns'        => 1,
                'show_more_text' => 'সব লেখা',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => '',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
            array(
                'enabled'        => 1,
                'type'           => 'article_list',
                'title'          => 'ধর্ম ও রাজনীতি',
                'width'          => 'half',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => 'religion',
                'count'          => 6,
                'excerpt_words'  => 20,
                'image_mode'     => 'none',
                'columns'        => 1,
                'show_more_text' => 'সব লেখা',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => '',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
            array(
                'enabled'        => 1,
                'type'           => 'article_list',
                'title'          => 'নারীবাদ ও মানবাধিকার',
                'width'          => 'half',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => 'feminism',
                'count'          => 6,
                'excerpt_words'  => 20,
                'image_mode'     => 'none',
                'columns'        => 1,
                'show_more_text' => 'সব লেখা',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => '',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
            array(
                'enabled'        => 1,
                'type'           => 'article_list',
                'title'          => 'ইতিহাস ও দর্শন',
                'width'          => 'half',
                'style'          => 'inherit',
                'source'         => 'post',
                'term_slug'      => 'history',
                'count'          => 6,
                'excerpt_words'  => 20,
                'image_mode'     => 'none',
                'columns'        => 1,
                'show_more_text' => 'সব লেখা',
                'show_more_url'  => '',
                'items'          => '',
                'post_ids'       => '',
                'term_slugs'     => '',
                'block_id'       => 0,
                'widget_area'    => 'sshp-custom-area-1',
            ),
        );
    }

    public static function current_language() {
        if ( function_exists( 'shongshoy_premium_polylang_language' ) ) {
            return sanitize_key( (string) shongshoy_premium_polylang_language() );
        }

        return '';
    }

    private static function normalize_settings( $saved ) {
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }
        $settings = wp_parse_args( $saved, self::defaults() );
        if ( ! array_key_exists( 'sections', $saved ) || ! is_array( $saved['sections'] ) ) {
            $settings['sections'] = self::default_sections();
        } else {
            $settings['sections'] = $saved['sections'];
        }

        // Disable legacy unsupported sections so plugin-owned content stays separate.
        $settings['sections'] = array_values( array_filter( $settings['sections'], 'is_array' ) );
        foreach ( $settings['sections'] as &$section ) {
            $section['taxonomy'] = self::taxonomy( $section['taxonomy'] ?? '' );
            if ( is_array( $section ) && ! empty( $section['source'] ) && 'post' !== $section['source'] ) {
                $section['enabled'] = 0;
                $section['source']  = 'post';
            }
        }
        unset( $section );

        return $settings;
    }

    /**
     * Return the settings used as the layout fallback for a language.
     *
     * The legacy option remains the source of truth for installations that
     * predate language-specific homepage settings. When the default language
     * has its own saved layout, prefer that layout so custom sections are not
     * silently replaced by the built-in defaults.
     */
    private static function fallback_settings( $language ) {
        $fallback = get_option( SSHP_OPTION, array() );
        $default_language = '';

        if ( function_exists( 'shongshoy_premium_polylang_default_language' ) ) {
            $default_language = sanitize_key( (string) shongshoy_premium_polylang_default_language() );
        }

        $language_settings = get_option( SSHP_LANGUAGE_OPTION, array() );
        if (
            $default_language &&
            $default_language !== $language &&
            is_array( $language_settings ) &&
            isset( $language_settings[ $default_language ] ) &&
            is_array( $language_settings[ $default_language ] )
        ) {
            $fallback = $language_settings[ $default_language ];
        }

        return self::normalize_settings( $fallback );
    }

    /**
     * Merge a language's partial configuration with the default layout.
     *
     * A language entry created only for the top slider must not make all
     * lower homepage sections disappear. An explicitly populated sections
     * array remains authoritative for that language; an absent or empty array
     * inherits the default language sections.
     */
    private static function merge_language_settings( $saved, $language, $fallback ) {
        $saved = is_array( $saved ) ? $saved : array();
        $merged = array_merge( $fallback, $saved );
        // A pre-2.1 language may have its own slug and inherit a newer layout.
        foreach ( array( 'slider', 'beside' ) as $slot ) {
            if ( array_key_exists( $slot . '_category', $saved ) && ! isset( $saved[ $slot . '_taxonomy' ] ) ) {
                $merged[ $slot . '_taxonomy' ] = 'category';
            }
        }

        if ( ! array_key_exists( 'sections', $saved ) || ! is_array( $saved['sections'] ) || empty( $saved['sections'] ) ) {
            $merged['sections'] = $fallback['sections'];
        }

        unset( $language );
        return self::normalize_settings( $merged );
    }

    public static function get_settings( $language = '' ) {
        $legacy = get_option( SSHP_OPTION, array() );
        $language = sanitize_key( (string) $language );
        if ( '' === $language ) {
            $language = self::current_language();
        }

        if ( $language ) {
            $language_settings = get_option( SSHP_LANGUAGE_OPTION, array() );
            if ( is_array( $language_settings ) && isset( $language_settings[ $language ] ) && is_array( $language_settings[ $language ] ) ) {
                return self::merge_language_settings(
                    $language_settings[ $language ],
                    $language,
                    self::fallback_settings( $language )
                );
            }
        }

        return self::normalize_settings( $legacy );
    }

    public static function get_cache_generation() {
        return max( 1, absint( get_option( SSHP_CACHE_GENERATION_OPTION, 1 ) ) );
    }

    public static function bump_cache_generation() {
        $generation = self::get_cache_generation() + 1;
        update_option( SSHP_CACHE_GENERATION_OPTION, $generation, false );
        return $generation;
    }

    public static function activate() {
        if ( false === get_option( SSHP_OPTION, false ) ) {
            add_option( SSHP_OPTION, self::defaults() );
        }
        if ( false === get_option( SSHP_CACHE_GENERATION_OPTION, false ) ) {
            add_option( SSHP_CACHE_GENERATION_OPTION, 1, '', 'no' );
        }
        if ( false === get_option( SSHP_LANGUAGE_OPTION, false ) ) {
            add_option( SSHP_LANGUAGE_OPTION, array(), '', 'no' );
        }
    }

    public static function deactivate() {
        self::bump_cache_generation();
    }

    public function invalidate_cache() {
        self::bump_cache_generation();
    }

    public function invalidate_on_save_post( $post_id, $post, $update ) {
        unset( $update );
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post ) {
            return;
        }
        if ( in_array( $post->post_type, array( 'post', 'wp_block' ), true ) ) {
            self::bump_cache_generation();
        }
    }

    public function invalidate_on_set_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
        unset( $terms, $tt_ids, $taxonomy, $append, $old_tt_ids );
        $post_type = get_post_type( $object_id );
        if ( 'post' === $post_type ) {
            self::bump_cache_generation();
        }
    }

    public function template_include( $template ) {
        if ( is_admin() || wp_doing_ajax() ) {
            return $template;
        }

        if ( ! is_front_page() || is_paged() || shongshoy_pwa_request() || empty( self::get_settings()['enabled'] ) ) {
            return $template;
        }

        $plugin_template = SSHP_DIR . 'templates/front-page.php';
        return file_exists( $plugin_template ) ? $plugin_template : $template;
    }

    public function enqueue_frontend_assets() {
        if ( ! is_front_page() || is_paged() || shongshoy_pwa_request() ) {
            return;
        }
        $settings = self::get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        wp_enqueue_style( 'sshp-frontend', SSHP_URL . 'assets/frontend.css', array(), SSHP_VERSION );
        if ( ! empty( $settings['top_enabled'] ) || get_theme_mod( 'sj_compact_home', true ) ) wp_enqueue_script( 'sshp-frontend', SSHP_URL . 'assets/frontend.js', array(), SSHP_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

        $accent = sanitize_hex_color( $settings['accent_color'] ?? '' );
        if ( ! $accent ) {
            $accent = '#1f5f8b';
        }
        wp_add_inline_style( 'sshp-frontend', ':root{--sshp-accent:' . esc_html( $accent ) . ';}' );
    }

    public function body_classes( $classes ) {
        if ( ! is_front_page() || is_paged() || shongshoy_pwa_request() ) return $classes;
        $settings = self::get_settings();
        if ( ! empty( $settings['enabled'] ) ) {
            $classes[] = 'sshp-active';
            $classes[] = 'sshp-preset-' . sanitize_html_class( $settings['preset'] ?? 'hybrid' );
            $classes[] = 'sshp-density-' . sanitize_html_class( $settings['density'] ?? 'comfortable' );
            if ( 'hide' === ( $settings['sidebar'] ?? 'show' ) ) {
                $classes[] = 'sshp-no-sidebar';
            }
        }
        return $classes;
    }
}
