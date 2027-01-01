<?php

defined( 'ABSPATH' ) || exit;

final class SSHP_Settings {
    private static $instance = null;
    private $blocks;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_ajax_sshp_find_terms', array( $this, 'find_terms' ) );
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
        add_action( 'admin_post_sshp_save_settings', array( $this, 'save_settings' ) );
        add_action( 'admin_post_sshp_reset_settings', array( $this, 'reset_settings' ) );
    }

    public function admin_menu() {
        add_theme_page(
            'Shongshoy Homepage Builder',
            'Homepage Builder',
            'manage_options',
            'shongshoy-homepage-builder',
            array( $this, 'render_page' )
        );
    }

    public function admin_assets( $hook ) {
        if ( 'appearance_page_shongshoy-homepage-builder' !== $hook ) {
            return;
        }
        wp_enqueue_style( 'sshp-admin', SSHP_URL . 'assets/admin.css', array(), SSHP_VERSION );
        wp_enqueue_script( 'sshp-admin', SSHP_URL . 'assets/admin.js', array( 'jquery', 'jquery-ui-sortable' ), SSHP_VERSION, true );
        wp_localize_script( 'sshp-admin', 'sshpSearch', array(
            'nonce' => wp_create_nonce( 'sshp_find_terms' ),
            'lang'  => $this->selected_language(),
        ) );
    }

    public function find_terms() {
        check_ajax_referer( 'sshp_find_terms' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array(), 403 );
        $taxonomy = SSHP_Plugin::taxonomy( $_GET['taxonomy'] ?? '' );
        $q = is_string( $_GET['q'] ?? null ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
        if ( '' === $q || strlen( $q ) > 180 ) wp_send_json_success( array() );
        $terms = get_terms( array(
            'taxonomy' => $taxonomy, 'search' => $q,
            'lang' => $this->selected_language(), 'hide_empty' => false,
            'number' => 12, 'orderby' => 'count', 'order' => 'DESC',
            'update_term_meta_cache' => false, 'cache_results' => false,
        ) );
        if ( is_wp_error( $terms ) ) wp_send_json_error( array(), 400 );
        $items = array();
        foreach ( $terms as $term ) {
            $items[] = array( 'label' => $term->name . ' · ' . (int) $term->count, 'slug' => rawurldecode( $term->slug ) );
        }
        wp_send_json_success( $items );
    }

    private function source_fields( $title, $key, $slug_key, $type, $slug, $section = false ) {
        $type = SSHP_Plugin::taxonomy( $type );
        ?>
        <label class="sshp-field sshp-tax-field">
            <span><?php echo esc_html( $title ); ?></span>
            <select class="sshp-tax" name="<?php echo esc_attr( $key ); ?>">
                <option value="category" <?php selected( $type, 'category' ); ?>>Category · ক্যাটাগরি</option>
                <option value="post_tag" <?php selected( $type, 'post_tag' ); ?>>Tag · ট্যাগ</option>
            </select>
        </label>
        <label class="sshp-field sshp-term-field">
            <span><?php echo $section ? 'Slug' : esc_html( $title . ' slug' ); ?></span>
            <input type="text" class="sshp-slug" autocomplete="off" name="<?php echo esc_attr( $slug_key ); ?>" value="<?php echo esc_attr( rawurldecode( (string) $slug ) ); ?>" placeholder="নাম বা স্লাগ দিয়ে খুঁজুন">
            <small>তালিকা থেকে বাছুন অথবা স্লাগ দিন। খালি রাখলে সব পোস্ট।</small>
        </label>
        <?php

    }

    public function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'shongshoy-homepage-builder' ) );
        }
        check_admin_referer( 'sshp_save_settings' );

        // A truncated request (max_input_vars) must not silently erase the last sections.
        if ( 'yes' !== ( $_POST['sshp_complete'] ?? '' ) || ! is_array( $_POST['sshp'] ?? null ) ) {
            wp_die( 'Incomplete form. The previous homepage is unchanged. Reload the builder and check max_input_vars.' );
        }
        $lang = $this->selected_language();
        if ( $lang !== ( $_POST['sshp_lang'] ?? '' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sshp_layout_token'] ?? '' ) ), $this->layout_key( $lang ) ) ) {
            wp_die( 'This homepage has changed. Reload the builder before saving.' );
        }
        $raw      = isset( $_POST['sshp'] ) && is_array( $_POST['sshp'] ) ? wp_unslash( $_POST['sshp'] ) : array();
        $settings = $this->sanitize_settings( $raw );
        $language = $this->selected_language();
        if ( $language ) {
            $all_settings = get_option( SSHP_LANGUAGE_OPTION, array() );
            if ( ! is_array( $all_settings ) ) {
                $all_settings = array();
            }
            $all_settings[ $language ] = $settings;
            update_option( SSHP_LANGUAGE_OPTION, $all_settings, false );

            if ( $language === $this->default_language() ) {
                update_option( SSHP_OPTION, $settings, false );
            }
        } else {
            update_option( SSHP_OPTION, $settings, false );
        }
        SSHP_Plugin::bump_cache_generation();

        wp_safe_redirect( add_query_arg( array_filter( array( 'page' => 'shongshoy-homepage-builder', 'sshp_lang' => $language, 'updated' => '1' ) ), admin_url( 'themes.php' ) ) );
        exit;
    }

    public function reset_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'shongshoy-homepage-builder' ) );
        }
        check_admin_referer( 'sshp_reset_settings' );
        $language = $this->selected_language();
        if ( $language ) {
            $all_settings = get_option( SSHP_LANGUAGE_OPTION, array() );
            if ( ! is_array( $all_settings ) ) {
                $all_settings = array();
            }
            $all_settings[ $language ] = SSHP_Plugin::defaults();
            update_option( SSHP_LANGUAGE_OPTION, $all_settings, false );
            if ( $language === $this->default_language() ) {
                update_option( SSHP_OPTION, SSHP_Plugin::defaults(), false );
            }
        } else {
            update_option( SSHP_OPTION, SSHP_Plugin::defaults(), false );
        }
        SSHP_Plugin::bump_cache_generation();
        wp_safe_redirect( add_query_arg( array_filter( array( 'page' => 'shongshoy-homepage-builder', 'sshp_lang' => $language, 'reset' => '1' ) ), admin_url( 'themes.php' ) ) );
        exit;
    }

    private function layout_key( $code ) {
        return 'sshp_layout_' . $code . '_' . md5( serialize( SSHP_Plugin::get_settings( $code ) ) );
    }

    private function languages() {
        if ( function_exists( 'shongshoy_premium_polylang_languages' ) ) {
            return shongshoy_premium_polylang_languages();
        }

        return array();
    }

    private function default_language() {
        if ( function_exists( 'shongshoy_premium_polylang_default_language' ) ) {
            return shongshoy_premium_polylang_default_language();
        }

        $languages = $this->languages();
        return $languages ? (string) array_key_first( $languages ) : '';
    }

    private function selected_language() {
        $languages = $this->languages();
        if ( empty( $languages ) ) {
            return '';
        }

        $value = $_POST['sshp_lang'] ?? $_GET['sshp_lang'] ?? '';
        $requested = is_string( $value ) ? sanitize_key( wp_unslash( $value ) ) : '';
        if ( $requested && isset( $languages[ $requested ] ) ) {
            return $requested;
        }

        return $this->default_language();
    }

    private function sanitize_settings( $raw ) {
        $allowed_presets = array( 'hybrid', 'wikipedia', 'magazine', 'minimal' );
        $allowed_sidebar = array( 'show', 'hide' );
        $allowed_density = array( 'comfortable', 'compact' );

        $out = array();
        $out['enabled']         = empty( $raw['enabled'] ) ? 0 : 1;
        $out['preset']          = in_array( $raw['preset'] ?? '', $allowed_presets, true ) ? $raw['preset'] : 'hybrid';
        $out['sidebar']         = in_array( $raw['sidebar'] ?? '', $allowed_sidebar, true ) ? $raw['sidebar'] : 'show';
        $out['density']         = in_array( $raw['density'] ?? '', $allowed_density, true ) ? $raw['density'] : 'comfortable';
        $out['accent_color']    = sanitize_hex_color( $raw['accent_color'] ?? '' ) ?: '#1f5f8b';
        $out['dedupe']          = empty( $raw['dedupe'] ) ? 0 : 1;
        $out['top_enabled']     = empty( $raw['top_enabled'] ) ? 0 : 1;
        $out['slider_taxonomy'] = SSHP_Plugin::taxonomy( $raw['slider_taxonomy'] ?? '' );
        $out['slider_category'] = sanitize_title( $raw['slider_category'] ?? 'sticky' );
        $out['slider_count']    = max( 1, min( 8, absint( $raw['slider_count'] ?? 4 ) ) );
        $out['beside_taxonomy'] = SSHP_Plugin::taxonomy( $raw['beside_taxonomy'] ?? '' );
        $out['beside_category'] = sanitize_title( $raw['beside_category'] ?? 'sticky-notes' );
        $out['beside_count']    = max( 1, min( 8, absint( $raw['beside_count'] ?? 4 ) ) );
        $out['slider_autoplay'] = max( 0, min( 30000, absint( $raw['slider_autoplay'] ?? 6000 ) ) );
        $out['top_show_meta']   = empty( $raw['top_show_meta'] ) ? 0 : 1;
        $out['sections']        = array();

        if ( ! empty( $raw['sections'] ) && is_array( $raw['sections'] ) ) {
            foreach ( $raw['sections'] as $section ) {
                if ( ! is_array( $section ) ) {
                    continue;
                }
                $clean = $this->sanitize_section( $section );
                if ( $clean ) {
                    $out['sections'][] = $clean;
                }
            }
        }
        return $out;
    }

    private function sanitize_section( $section ) {
        $types   = array( 'topic_grid', 'category_digest', 'article_list', 'curated', 'category_directory', 'latest', 'reusable_block', 'widget_area' );
        $widths  = array( 'full', 'half', 'third' );
        $styles  = array( 'inherit', 'plain', 'bordered', 'cards', 'knowledge', 'magazine' );
        $sources = array( 'post' );
        $images  = array( 'none', 'lead', 'all' );
        $areas   = array( 'sshp-custom-area-1', 'sshp-custom-area-2', 'sshp-custom-area-3', 'sshp-custom-area-4' );

        $type  = in_array( $section['type'] ?? '', $types, true ) ? $section['type'] : 'article_list';
        $slugs = wp_parse_slug_list( (string) ( $section['term_slugs'] ?? '' ) );

        return array(
            'enabled'        => empty( $section['enabled'] ) ? 0 : 1,
            'type'           => $type,
            'title'          => sanitize_text_field( $section['title'] ?? '' ),
            'width'          => in_array( $section['width'] ?? '', $widths, true ) ? $section['width'] : 'full',
            'style'          => in_array( $section['style'] ?? '', $styles, true ) ? $section['style'] : 'inherit',
            'source'         => in_array( $section['source'] ?? '', $sources, true ) ? $section['source'] : 'post',
            'taxonomy'       => SSHP_Plugin::taxonomy( $section['taxonomy'] ?? '' ),
            'term_slug'      => sanitize_title( $section['term_slug'] ?? '' ),
            'count'          => max( 1, min( 24, absint( $section['count'] ?? 6 ) ) ),
            'excerpt_words'  => max( 0, min( 80, absint( $section['excerpt_words'] ?? 20 ) ) ),
            'image_mode'     => in_array( $section['image_mode'] ?? '', $images, true ) ? $section['image_mode'] : 'none',
            'columns'        => max( 1, min( 4, absint( $section['columns'] ?? 2 ) ) ),
            'show_more_text' => sanitize_text_field( $section['show_more_text'] ?? '' ),
            'show_more_url'  => esc_url_raw( $section['show_more_url'] ?? '' ),
            'items'          => sanitize_textarea_field( $section['items'] ?? '' ),
            'post_ids'       => preg_replace( '/[^0-9,\s]/', '', (string) ( $section['post_ids'] ?? '' ) ),
            'term_slugs'     => implode( ',', $slugs ),
            'block_id'       => absint( $section['block_id'] ?? 0 ),
            'widget_area'    => in_array( $section['widget_area'] ?? '', $areas, true ) ? $section['widget_area'] : 'sshp-custom-area-1',
        );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $selected_language = $this->selected_language();
        $settings          = SSHP_Plugin::get_settings( $selected_language );
        $languages         = $this->languages();
        ?>
        <div class="wrap sshp-admin-wrap">
            <h1>Shongshoy Homepage Builder</h1>
            <p class="sshp-lead">আপনার সাইটের হোমপেজের section, উপস্থাপনা ও বিষয়বস্তু এখান থেকে নিয়ন্ত্রণ করুন।</p>

            <?php if ( $languages ) : ?>
                <div class="sshp-language-bar">
                    <strong>Editing homepage language:</strong>
                    <?php foreach ( $languages as $lang => $name ) : ?>
                        <?php $url = add_query_arg( array( 'page' => 'shongshoy-homepage-builder', 'sshp_lang' => $lang ), admin_url( 'themes.php' ) ); ?>
                        <a class="button <?php echo $lang === $selected_language ? 'button-primary' : 'button-secondary'; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ? $name : strtoupper( $lang ) ); ?></a>
                    <?php endforeach; ?>
                    <span class="description">Each language keeps its own homepage layout and content settings. If a language has no sections yet, it inherits the default language sections until you save its own layout.</span>
                </div>
            <?php endif; ?>

            <?php if ( isset( $_GET['updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Homepage settings saved.</p></div>
            <?php endif; ?>
            <?php if ( isset( $_GET['reset'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Default homepage settings restored.</p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sshp-builder-form">
                <input type="hidden" name="action" value="sshp_save_settings">
                <input type="hidden" name="sshp_lang" value="<?php echo esc_attr( $selected_language ); ?>">
                <?php wp_nonce_field( 'sshp_save_settings' ); wp_nonce_field( $this->layout_key( $selected_language ), 'sshp_layout_token', false ); ?>

                <div class="sshp-panel">
                    <h2>Global Layout</h2>
                    <div class="sshp-grid sshp-grid-3">
                        <label class="sshp-field sshp-check"><input type="checkbox" name="sshp[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?>> <span><strong>Enable custom homepage</strong><small>নিজস্ব হোমপেজটি দেখানো হবে।</small></span></label>
                        <label class="sshp-field"><span>Visual preset</span><select name="sshp[preset]">
                            <?php foreach ( array( 'hybrid' => 'Hybrid / Shongshoy', 'wikipedia' => 'Wikipedia / Knowledge', 'magazine' => 'Magazine', 'minimal' => 'Minimal / Text-first' ) as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['preset'], $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label class="sshp-field"><span>Sidebar</span><select name="sshp[sidebar]"><option value="show" <?php selected( $settings['sidebar'], 'show' ); ?>>Show site sidebar</option><option value="hide" <?php selected( $settings['sidebar'], 'hide' ); ?>>Full-width homepage</option></select></label>
                        <label class="sshp-field"><span>Density</span><select name="sshp[density]"><option value="comfortable" <?php selected( $settings['density'], 'comfortable' ); ?>>Comfortable</option><option value="compact" <?php selected( $settings['density'], 'compact' ); ?>>Compact / information-dense</option></select></label>
                        <label class="sshp-field"><span>Accent color</span><input type="color" name="sshp[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>"></label>
                        <label class="sshp-field sshp-check"><input type="checkbox" name="sshp[dedupe]" value="1" <?php checked( ! empty( $settings['dedupe'] ) ); ?>> <span><strong>Avoid duplicate posts</strong><small>আগের section-এ দেখানো post পরের section থেকে বাদ দেবে।</small></span></label>
                    </div>
                </div>

                <div class="sshp-panel">
                    <h2>Top: Slider + Beside Slider</h2>
                    <label class="sshp-field sshp-check"><input type="checkbox" name="sshp[top_enabled]" value="1" <?php checked( ! empty( $settings['top_enabled'] ) ); ?>> <span><strong>Show top area</strong><small>বর্তমান Slider Area এবং Area beside slider-এর সমতুল্য section।</small></span></label>
                    <div class="sshp-grid sshp-grid-4 sshp-slot">
                        <?php $this->source_fields( 'Slider', 'sshp[slider_taxonomy]', 'sshp[slider_category]', $settings['slider_taxonomy'], $settings['slider_category'] ); ?>
                        <label class="sshp-field"><span>Slider posts</span><input type="number" min="1" max="8" name="sshp[slider_count]" value="<?php echo esc_attr( $settings['slider_count'] ); ?>"></label>
                        <label class="sshp-field"><span>Autoplay milliseconds</span><input type="number" min="0" max="30000" step="500" name="sshp[slider_autoplay]" value="<?php echo esc_attr( $settings['slider_autoplay'] ); ?>"><small>0 = autoplay off</small></label>
                    </div>
                    <div class="sshp-grid sshp-grid-4 sshp-slot">
                        <?php $this->source_fields( 'Beside', 'sshp[beside_taxonomy]', 'sshp[beside_category]', $settings['beside_taxonomy'], $settings['beside_category'] ); ?>
                        <label class="sshp-field"><span>Beside posts</span><input type="number" min="1" max="8" name="sshp[beside_count]" value="<?php echo esc_attr( $settings['beside_count'] ); ?>"></label>
                        <label class="sshp-field sshp-check"><input type="checkbox" name="sshp[top_show_meta]" value="1" <?php checked( ! empty( $settings['top_show_meta'] ) ); ?>> <span><strong>Show date/author</strong></span></label>
                    </div>
                </div>

                <div class="sshp-panel">
                    <div class="sshp-panel-heading">
                        <div><h2>Homepage Sections</h2><p>Drag করে order বদলান, নতুন section যোগ করুন, width ও rendering style বদলান।</p></div>
                        <div class="sshp-builder-tools"><button type="button" class="button" id="sshp-collapse-all">Collapse all</button><button type="button" class="button" id="sshp-expand-all">Expand all</button><button type="button" class="button button-secondary" id="sshp-add-section">+ Add section</button></div>
                    </div>
                    <div id="sshp-sections">
                        <?php foreach ( $settings['sections'] as $index => $section ) : $this->render_section_card( $section, $index ); endforeach; ?>
                    </div>
                </div>

                <input type="hidden" name="sshp_complete" value="yes">
                <?php submit_button( 'Save Homepage' ); ?>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Reset this language homepage settings to defaults?');">
                <input type="hidden" name="action" value="sshp_reset_settings">
                <input type="hidden" name="sshp_lang" value="<?php echo esc_attr( $selected_language ); ?>">
                <?php wp_nonce_field( 'sshp_reset_settings' ); ?>
                <?php submit_button( 'Reset to defaults', 'secondary', 'submit', false ); ?>
            </form>

            <script type="text/template" id="sshp-section-template"><?php $this->render_section_card( array(), '__INDEX__' ); ?></script>
        </div>
        <?php
    }

    private function render_section_card( $section, $index ) {
        $section = wp_parse_args(
            $section,
            array(
                'enabled' => 1, 'type' => 'article_list', 'title' => 'নতুন সেকশন', 'width' => 'full', 'style' => 'inherit',
                'source' => 'post', 'taxonomy' => 'category', 'term_slug' => '', 'count' => 6, 'excerpt_words' => 20, 'image_mode' => 'none', 'columns' => 2,
                'show_more_text' => '', 'show_more_url' => '', 'items' => '', 'post_ids' => '', 'term_slugs' => '', 'block_id' => 0,
                'widget_area' => 'sshp-custom-area-1',
            )
        );
        $name   = 'sshp[sections][' . $index . ']';
        $blocks = $this->blocks ??= get_posts( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) );
        ?>
        <div class="sshp-section-card" data-section-index="<?php echo esc_attr( $index ); ?>">
            <div class="sshp-section-head">
                <span class="sshp-drag" title="Drag to reorder" aria-label="Drag to reorder">☰</span>
                <strong class="sshp-section-title-preview"><?php echo esc_html( $section['title'] ?: 'Untitled section' ); ?></strong>
                <div class="sshp-section-actions"><button type="button" class="button sshp-move-up">↑</button><button type="button" class="button sshp-move-down">↓</button><button type="button" class="button sshp-duplicate">Duplicate</button><button type="button" class="button sshp-toggle">Collapse</button><button type="button" class="button-link-delete sshp-remove">Remove</button></div>
            </div>
            <div class="sshp-section-body">
                <div class="sshp-grid sshp-grid-4">
                    <label class="sshp-field sshp-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $section['enabled'] ) ); ?>><span><strong>Enabled</strong></span></label>
                    <label class="sshp-field"><span>Section type</span><select class="sshp-type" name="<?php echo esc_attr( $name ); ?>[type]">
                        <?php foreach ( array( 'category_digest' => 'Category / Tag Digest', 'article_list' => 'Text Article List', 'topic_grid' => 'Manual Topic Grid', 'curated' => 'Curated Articles', 'category_directory' => 'Category / Tag Directory', 'latest' => 'Latest Articles', 'reusable_block' => 'Reusable Gutenberg Block', 'widget_area' => 'Widget Area' ) as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $section['type'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
                    </select></label>
                    <label class="sshp-field"><span>Title</span><input class="sshp-title-input" type="text" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $section['title'] ); ?>"></label>
                    <label class="sshp-field"><span>Width</span><select name="<?php echo esc_attr( $name ); ?>[width]"><option value="full" <?php selected( $section['width'], 'full' ); ?>>Full</option><option value="half" <?php selected( $section['width'], 'half' ); ?>>Half</option><option value="third" <?php selected( $section['width'], 'third' ); ?>>One third</option></select></label>
                    <label class="sshp-field"><span>Section style</span><select name="<?php echo esc_attr( $name ); ?>[style]"><option value="inherit" <?php selected( $section['style'], 'inherit' ); ?>>Follow preset</option><option value="plain" <?php selected( $section['style'], 'plain' ); ?>>Plain</option><option value="bordered" <?php selected( $section['style'], 'bordered' ); ?>>Bordered</option><option value="cards" <?php selected( $section['style'], 'cards' ); ?>>Cards</option><option value="knowledge" <?php selected( $section['style'], 'knowledge' ); ?>>Knowledge/Wikipedia</option><option value="magazine" <?php selected( $section['style'], 'magazine' ); ?>>Magazine</option></select></label>
                    <?php $this->source_fields( 'Filter by', $name . '[taxonomy]', $name . '[term_slug]', $section['taxonomy'], $section['term_slug'], true ); ?>
                    <label class="sshp-field sshp-count-field"><span>Number of items</span><input type="number" min="1" max="24" name="<?php echo esc_attr( $name ); ?>[count]" value="<?php echo esc_attr( $section['count'] ); ?>"></label>
                    <label class="sshp-field sshp-excerpt-field"><span>Excerpt words</span><input type="number" min="0" max="80" name="<?php echo esc_attr( $name ); ?>[excerpt_words]" value="<?php echo esc_attr( $section['excerpt_words'] ); ?>"></label>
                    <label class="sshp-field sshp-image-field"><span>Images</span><select name="<?php echo esc_attr( $name ); ?>[image_mode]"><option value="none" <?php selected( $section['image_mode'], 'none' ); ?>>No images</option><option value="lead" <?php selected( $section['image_mode'], 'lead' ); ?>>Lead article only</option><option value="all" <?php selected( $section['image_mode'], 'all' ); ?>>All articles</option></select></label>
                    <label class="sshp-field sshp-columns-field"><span>Columns</span><input type="number" min="1" max="4" name="<?php echo esc_attr( $name ); ?>[columns]" value="<?php echo esc_attr( $section['columns'] ); ?>"></label>
                    <label class="sshp-field sshp-more-field"><span>“More” link text</span><input type="text" name="<?php echo esc_attr( $name ); ?>[show_more_text]" value="<?php echo esc_attr( $section['show_more_text'] ); ?>"></label>
                    <label class="sshp-field sshp-more-field"><span>Custom “More” URL</span><input type="url" name="<?php echo esc_attr( $name ); ?>[show_more_url]" value="<?php echo esc_attr( $section['show_more_url'] ); ?>"><small>Blank হলে category/tag archive auto-detect করার চেষ্টা করবে।</small></label>
                </div>

                <div class="sshp-special sshp-special-topic_grid">
                    <label class="sshp-field"><span>Manual links: one per line</span><textarea name="<?php echo esc_attr( $name ); ?>[items]" rows="6" placeholder="কোরআন|https://example.com/quran/|কোরআনের ইতিহাস ও সমালোচনা&#10;হাদিস|https://example.com/hadith/|হাদিস বিষয়ক প্রবন্ধ"><?php echo esc_textarea( $section['items'] ); ?></textarea><small>Format: <code>Title|URL|Optional description</code></small></label>
                </div>
                <div class="sshp-special sshp-special-curated">
                    <label class="sshp-field"><span>Post IDs</span><input type="text" name="<?php echo esc_attr( $name ); ?>[post_ids]" value="<?php echo esc_attr( $section['post_ids'] ); ?>" placeholder="123, 456, 789"><small>Comma-separated WordPress post IDs. Order is preserved.</small></label>
                </div>
                <div class="sshp-special sshp-special-category_directory">
                    <label class="sshp-field"><span>Category or tag slugs</span><input type="text" name="<?php echo esc_attr( $name ); ?>[term_slugs]" value="<?php echo esc_attr( rawurldecode( $section['term_slugs'] ) ); ?>" placeholder="islam, science, history"><small>Comma-separated. Blank হলে top terms auto-load হবে।</small></label>
                </div>
                <div class="sshp-special sshp-special-reusable_block">
                    <label class="sshp-field"><span>Reusable / Synced Block</span><select name="<?php echo esc_attr( $name ); ?>[block_id]"><option value="0">Select a block</option><?php foreach ( $blocks as $block ) : ?><option value="<?php echo esc_attr( $block->ID ); ?>" <?php selected( absint( $section['block_id'] ), $block->ID ); ?>><?php echo esc_html( $block->post_title ?: ( 'Block #' . $block->ID ) ); ?></option><?php endforeach; ?></select><small>WordPress synced patterns/reusable blocks (<code>wp_block</code>).</small></label>
                </div>
                <div class="sshp-special sshp-special-widget_area">
                    <label class="sshp-field"><span>Widget area</span><select name="<?php echo esc_attr( $name ); ?>[widget_area]"><?php for ( $i = 1; $i <= 4; $i++ ) : $area = 'sshp-custom-area-' . $i; ?><option value="<?php echo esc_attr( $area ); ?>" <?php selected( $section['widget_area'], $area ); ?>>Homepage Custom Area <?php echo esc_html( $i ); ?></option><?php endfor; ?></select><small>Widgets যোগ করুন Appearance → Widgets থেকে।</small></label>
                </div>
            </div>
        </div>
        <?php
    }
}
