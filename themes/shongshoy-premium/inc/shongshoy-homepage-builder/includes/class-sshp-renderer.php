<?php

defined( 'ABSPATH' ) || exit;

final class SSHP_Renderer {
    private static $settings = array();
    private static $seen = array();

    public static function render_home() {
        self::$settings = SSHP_Plugin::get_settings();
        self::$seen     = array();

        echo '<div class="sshp-page">';

        if ( ! empty( self::$settings['top_enabled'] ) ) {
            self::render_top_area();
        }

        $sidebar = ( self::$settings['sidebar'] ?? 'show' ) === 'show';
        echo '<div class="cm-row sshp-content-row">';
        echo '<main id="cm-primary" class="cm-primary sshp-primary' . ( $sidebar ? '' : ' sshp-primary-full' ) . '">';
        echo '<div class="sshp-home sshp-sections">';

        foreach ( self::$settings['sections'] as $section ) {
            if ( empty( $section['enabled'] ) ) {
                continue;
            }
            self::render_section( $section );
        }

        echo '</div></main>';

        if ( $sidebar ) {
            get_sidebar();
        }

        echo '</div></div>';
    }

    private static function render_top_area() {
        $slider = self::get_content_posts(
            array(
                'source'    => 'post',
                'term_slug' => self::$settings['slider_category'] ?? 'sticky',
                'count'     => self::$settings['slider_count'] ?? 4,
            )
        );

        if ( self::dedupe_enabled() && $slider ) {
            self::remember_posts( wp_list_pluck( $slider, 'ID' ) );
        }

        $beside = self::get_content_posts(
            array(
                'source'    => 'post',
                'term_slug' => self::$settings['beside_category'] ?? 'sticky-notes',
                'count'     => self::$settings['beside_count'] ?? 4,
            )
        );

        if ( self::dedupe_enabled() && $beside ) {
            self::remember_posts( wp_list_pluck( $beside, 'ID' ) );
        }

        if ( ! $slider && ! $beside ) {
            return;
        }

        $autoplay = absint( self::$settings['slider_autoplay'] ?? 6000 );
        echo '<div class="cm-front-page-top-section sshp-top" data-autoplay="' . esc_attr( $autoplay ) . '">';

        echo '<div class="cm-slider-area sshp-slider-area">';
        if ( $slider ) {
            echo '<section class="widget sshp-slider" aria-roledescription="carousel">';
            echo '<div class="sshp-slides">';
            foreach ( $slider as $i => $post ) {
                $active  = 0 === $i ? ' is-active' : '';
                $loading = 0 === $i ? 'eager' : 'lazy';
                echo '<article class="sshp-slide' . esc_attr( $active ) . '" data-slide="' . esc_attr( $i ) . '" aria-hidden="' . ( 0 === $i ? 'false' : 'true' ) . '">';
                self::render_image_link(
                    $post->ID,
                    'colormag-featured-image',
                    'sshp-slide-image',
                    '800/445',
                    $loading,
                    0 === $i ? 'high' : 'auto',
                    '(max-width: 768px) 100vw, 66vw',
                    'slider',
                    960
                );
                echo '<div class="sshp-slide-overlay">';
                self::render_primary_category( $post->ID );
                echo '<h2 class="sshp-slide-title"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h2>';
                if ( ! empty( self::$settings['top_show_meta'] ) ) {
                    self::render_meta( $post->ID );
                }
                echo '</div></article>';
            }
            echo '</div>';
            if ( count( $slider ) > 1 ) {
                echo '<button class="sshp-slider-nav sshp-prev" type="button" aria-label="Previous slide">‹</button>';
                echo '<button class="sshp-slider-nav sshp-next" type="button" aria-label="Next slide">›</button>';
                echo '<div class="sshp-dots" aria-label="Slider navigation">';
                foreach ( $slider as $i => $unused ) {
                    unset( $unused );
                    echo '<button type="button" class="sshp-dot' . ( 0 === $i ? ' is-active' : '' ) . '" data-slide-to="' . esc_attr( $i ) . '" aria-label="Slide ' . esc_attr( $i + 1 ) . '" aria-current="' . ( 0 === $i ? 'true' : 'false' ) . '"></button>';
                }
                echo '</div>';
            }
            echo '</section>';
        }
        echo '</div>';

        echo '<div class="cm-beside-slider-widget sshp-beside">';
        if ( $beside ) {
            echo '<section class="widget sshp-highlight-grid">';
            foreach ( $beside as $i => $post ) {
                $priority_highlight = 0 === $i && get_theme_mod( 'shongshoy_premium_home_mobile_lcp_highlight', true );
                echo '<article class="sshp-highlight' . ( $priority_highlight ? ' sshp-highlight-priority' : '' ) . '">';
                self::render_image_link(
                    $post->ID,
                    'colormag-highlighted-post',
                    'sshp-highlight-image',
                    '392/272',
                    $priority_highlight ? 'eager' : 'lazy',
                    $priority_highlight ? 'high' : 'auto',
                    $priority_highlight ? '(max-width: 768px) 100vw, 33vw' : '(max-width: 480px) 100vw, (max-width: 768px) 50vw, 33vw',
                    $priority_highlight ? 'highlight-priority' : 'highlight',
                    $priority_highlight ? 640 : 480
                );
                echo '<div class="sshp-highlight-overlay">';
                self::render_primary_category( $post->ID );
                echo '<h3><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
                echo '</div></article>';
            }
            echo '</section>';
        }
        echo '</div></div>';
    }

    private static function render_section( $section ) {
        $type  = $section['type'] ?? 'article_list';
        $width = in_array( $section['width'] ?? '', array( 'full', 'half', 'third' ), true ) ? $section['width'] : 'full';
        $style = sanitize_html_class( $section['style'] ?? 'inherit' );
        $class = 'sshp-section sshp-width-' . $width . ' sshp-type-' . sanitize_html_class( $type ) . ' sshp-style-' . $style;

        ob_start();
        switch ( $type ) {
            case 'topic_grid':
                self::render_topic_grid( $section );
                break;
            case 'category_digest':
                self::render_category_digest( $section );
                break;
            case 'curated':
                self::render_curated( $section );
                break;
            case 'category_directory':
                self::render_category_directory( $section );
                break;
            case 'latest':
                self::render_article_list( $section, true );
                break;
            case 'reusable_block':
                self::render_reusable_block( $section );
                break;
            case 'widget_area':
                self::render_widget_area( $section );
                break;
            case 'article_list':
            default:
                self::render_article_list( $section, false );
                break;
        }
        $content = trim( ob_get_clean() );
        if ( '' === $content ) {
            return;
        }

        echo '<section class="' . esc_attr( $class ) . '">';
        self::render_section_heading( $section );
        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped/generated by renderers and WordPress APIs.
        self::render_more_link( $section );
        echo '</section>';
    }

    private static function render_section_heading( $section ) {
        if ( empty( $section['title'] ) ) {
            return;
        }
        echo '<div class="sshp-section-heading"><h2>' . esc_html( $section['title'] ) . '</h2></div>';
    }

    private static function render_topic_grid( $section ) {
        $items = self::parse_manual_items( $section['items'] ?? '' );
        if ( empty( $items ) ) {
            return;
        }
        $columns = max( 1, min( 4, absint( $section['columns'] ?? 4 ) ) );
        echo '<div class="sshp-topic-grid" style="--sshp-columns:' . esc_attr( $columns ) . '">';
        foreach ( $items as $item ) {
            echo '<a class="sshp-topic" href="' . esc_url( $item['url'] ) . '"><strong>' . esc_html( $item['title'] ) . '</strong>';
            if ( $item['description'] ) {
                echo '<span>' . esc_html( $item['description'] ) . '</span>';
            }
            echo '</a>';
        }
        echo '</div>';
    }

    private static function render_category_digest( $section ) {
        $posts = self::get_content_posts( $section );
        if ( ! $posts ) {
            return;
        }
        if ( self::dedupe_enabled() ) {
            self::remember_posts( wp_list_pluck( $posts, 'ID' ) );
        }

        $lead = array_shift( $posts );
        echo '<div class="sshp-digest">';
        if ( $lead ) {
            echo '<article class="sshp-digest-lead">';
            if ( in_array( $section['image_mode'] ?? 'lead', array( 'lead', 'all' ), true ) ) {
                self::render_image_link( $lead->ID, 'large', 'sshp-digest-image', '16/9', 'lazy', 'auto', '(max-width: 768px) 100vw, 50vw', 'digest-lead', 720 );
            }
            echo '<div class="sshp-digest-copy">';
            self::render_primary_category( $lead->ID );
            echo '<h3><a href="' . esc_url( get_permalink( $lead ) ) . '">' . esc_html( get_the_title( $lead ) ) . '</a></h3>';
            self::render_excerpt( $lead, absint( $section['excerpt_words'] ?? 28 ) );
            echo '</div></article>';
        }
        if ( $posts ) {
            echo '<div class="sshp-digest-list">';
            foreach ( $posts as $post ) {
                echo '<article class="sshp-list-item">';
                if ( 'all' === ( $section['image_mode'] ?? '' ) ) {
                    self::render_image_link( $post->ID, 'thumbnail', 'sshp-small-image', '4/3', 'lazy', 'auto', '92px', 'small', 180 );
                }
                echo '<div><h3><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
                self::render_excerpt( $post, absint( $section['excerpt_words'] ?? 20 ) );
                echo '</div></article>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    private static function render_article_list( $section, $latest = false ) {
        if ( $latest ) {
            $section['term_slug'] = '';
        }
        $posts = self::get_content_posts( $section );
        if ( ! $posts ) {
            return;
        }
        if ( self::dedupe_enabled() ) {
            self::remember_posts( wp_list_pluck( $posts, 'ID' ) );
        }

        $columns = max( 1, min( 4, absint( $section['columns'] ?? 1 ) ) );
        echo '<div class="sshp-article-list" style="--sshp-columns:' . esc_attr( $columns ) . '">';
        foreach ( $posts as $i => $post ) {
            echo '<article class="sshp-list-item">';
            $image_mode = $section['image_mode'] ?? 'none';
            if ( 'all' === $image_mode || ( 'lead' === $image_mode && 0 === $i ) ) {
                self::render_image_link( $post->ID, 'medium', 'sshp-small-image', '4/3', 'lazy', 'auto', '92px', 'small', 180 );
            }
            echo '<div><h3><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
            self::render_excerpt( $post, absint( $section['excerpt_words'] ?? 20 ) );
            echo '</div></article>';
        }
        echo '</div>';
    }

    private static function render_curated( $section ) {
        $ids = array_values( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $section['post_ids'] ?? '' ) ) ) );
        if ( function_exists( 'pll_get_post' ) && function_exists( 'shongshoy_premium_polylang_language' ) ) {
            $language = shongshoy_premium_polylang_language();
            if ( $language ) {
                $translated_ids = array();
                foreach ( $ids as $id ) {
                    $translated_id = (int) pll_get_post( $id, $language );
                    if ( $translated_id > 0 ) {
                        $translated_ids[] = $translated_id;
                    }
                }
                $ids = array_values( array_unique( $translated_ids ) );
            }
        }
        if ( self::dedupe_enabled() && self::$seen ) {
            $ids = array_values( array_diff( $ids, self::$seen ) );
        }
        $ids = array_slice( $ids, 0, 24 );
        if ( ! $ids ) {
            return;
        }

        $query_args = array(
                'post_type'           => 'any',
                'post_status'         => 'publish',
                'post__in'            => $ids,
                'orderby'             => 'post__in',
                'posts_per_page'      => count( $ids ),
                'ignore_sticky_posts' => true,
                'suppress_filters'    => false,
        );
        if ( function_exists( 'shongshoy_premium_polylang_query_args' ) ) {
            $query_args = shongshoy_premium_polylang_query_args( $query_args );
        }
        $posts = get_posts( $query_args );
        if ( ! $posts ) {
            return;
        }
        if ( self::dedupe_enabled() ) {
            self::remember_posts( wp_list_pluck( $posts, 'ID' ) );
        }

        $columns = max( 1, min( 4, absint( $section['columns'] ?? 2 ) ) );
        echo '<div class="sshp-curated" style="--sshp-columns:' . esc_attr( $columns ) . '">';
        foreach ( $posts as $i => $post ) {
            echo '<article class="sshp-curated-item">';
            $mode = $section['image_mode'] ?? 'none';
            if ( 'all' === $mode || ( 'lead' === $mode && 0 === $i ) ) {
                self::render_image_link( $post->ID, 'medium_large', 'sshp-curated-image', '16/9', 'lazy', 'auto', '(max-width: 768px) 100vw, 50vw', 'curated', 640 );
            }
            echo '<div class="sshp-curated-copy"><span class="sshp-number">' . esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ) . '</span><div><h3><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
            self::render_excerpt( $post, absint( $section['excerpt_words'] ?? 20 ) );
            echo '</div></div></article>';
        }
        echo '</div>';
    }

    private static function render_category_directory( $section ) {
        $taxonomy = self::taxonomy_for_source( 'post' );
        if ( ! $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
            return;
        }

        $slugs = wp_parse_slug_list( $section['term_slugs'] ?? '' );
        $args  = array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => true,
            'number'     => max( 1, min( 24, absint( $section['count'] ?? 12 ) ) ),
            'orderby'    => 'count',
            'order'      => 'DESC',
        );
        if ( $slugs ) {
            $term_ids = array();
            if ( function_exists( 'shongshoy_premium_polylang_term_id' ) ) {
                foreach ( $slugs as $slug ) {
                    $term_id = shongshoy_premium_polylang_term_id( $slug, $taxonomy );
                    if ( $term_id ) {
                        $term_ids[] = $term_id;
                    }
                }
            }
            if ( $term_ids ) {
                $args['include'] = array_values( array_unique( array_map( 'absint', $term_ids ) ) );
            } else {
                $args['slug'] = $slugs;
            }
            $args['orderby'] = 'name';
        }
		if ( function_exists( 'shongshoy_premium_polylang_query_args' ) ) {
			$args = shongshoy_premium_polylang_query_args( $args );
		}

        $terms = get_terms( $args );
        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return;
        }
        $columns = max( 1, min( 4, absint( $section['columns'] ?? 3 ) ) );
        echo '<div class="sshp-directory" style="--sshp-columns:' . esc_attr( $columns ) . '">';
        foreach ( $terms as $term ) {
            $link = get_term_link( $term );
            if ( is_wp_error( $link ) ) {
                continue;
            }
			$count_label = function_exists( 'shongshoy_premium_polylang_ui_text' ) ? shongshoy_premium_polylang_ui_text( 'directory_count', 'লেখা' ) : 'লেখা';
			echo '<a class="sshp-directory-item" href="' . esc_url( $link ) . '"><span class="sshp-directory-name">' . esc_html( $term->name ) . '</span><span class="sshp-directory-count">' . esc_html( number_format_i18n( $term->count ) . ' ' . $count_label ) . '</span>';
            if ( ! empty( $term->description ) ) {
                echo '<span class="sshp-directory-desc">' . esc_html( wp_trim_words( wp_strip_all_tags( $term->description ), absint( $section['excerpt_words'] ?? 16 ) ) ) . '</span>';
            }
            echo '</a>';
        }
        echo '</div>';
    }

    private static function render_reusable_block( $section ) {
        $block_id = absint( $section['block_id'] ?? 0 );
        if ( ! $block_id ) {
            return;
        }
        $block = get_post( $block_id );
        if ( ! $block || 'wp_block' !== $block->post_type || 'publish' !== $block->post_status ) {
            return;
        }
        $content = do_blocks( $block->post_content );
        if ( '' !== trim( $content ) ) {
            echo '<div class="sshp-reusable-block">' . $content . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted reusable block content rendered by WordPress block parser.
        }
    }

    private static function render_widget_area( $section ) {
        $base_area = sanitize_key( $section['widget_area'] ?? '' );
        $area      = $base_area;
        if ( function_exists( 'shongshoy_premium_polylang_homepage_widget_area_id' ) ) {
            $area = shongshoy_premium_polylang_homepage_widget_area_id( $base_area );
        }
        if ( ! in_array( $base_area, array( 'sshp-custom-area-1', 'sshp-custom-area-2', 'sshp-custom-area-3', 'sshp-custom-area-4' ), true ) || ! is_active_sidebar( $area ) ) {
            return;
        }
        echo '<div class="sshp-widget-area">';
        dynamic_sidebar( $area );
        echo '</div>';
    }

    private static function get_content_posts( $section ) {
        $source = 'post';

        $count           = max( 1, min( 24, absint( $section['count'] ?? 6 ) ) );
        $candidate_limit = min( 150, max( 40, $count * 5 ) );
        $term_slug       = sanitize_title( $section['term_slug'] ?? '' );
        $language = function_exists( 'shongshoy_premium_polylang_language' )
            ? shongshoy_premium_polylang_language()
            : determine_locale();
        $args = array(
            'post_type'              => $source,
            'post_status'            => 'publish',
            'posts_per_page'         => $candidate_limit,
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => true,
            'fields'                 => 'ids',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'sshp_language'          => $language,
            'cache_results'          => ! is_user_logged_in(),
        );

        if ( $term_slug ) {
            $term_id = function_exists( 'shongshoy_premium_polylang_term_id' ) ? shongshoy_premium_polylang_term_id( $term_slug, 'category' ) : 0;
            if ( $term_id ) {
                $args['cat'] = $term_id;
            } else {
                $args['category_name'] = $term_slug;
            }
        }
        if ( function_exists( 'shongshoy_premium_polylang_query_args' ) ) {
            $args = shongshoy_premium_polylang_query_args( $args );
        }

        // WordPress invalidates these query results when posts or terms change.
        $query = new WP_Query( $args );
        $ids = $query->posts;
        if ( self::dedupe_enabled() && self::$seen ) {
            $ids = array_diff( $ids, self::$seen );
            if ( count( $ids ) < $count && count( $query->posts ) === $candidate_limit ) {
                $args['post__not_in'] = array_values( self::$seen );
                $args['posts_per_page'] = $count;
                $ids = ( new WP_Query( $args ) )->posts;
            }
        }
        $ids = array_slice( $ids, 0, $count );
        if ( ! $ids ) {
            return array();
        }

        $args = array(
                'post_type'           => $source,
                'post_status'         => 'publish',
                'post__in'            => $ids,
                'orderby'             => 'post__in',
                'posts_per_page'      => count( $ids ),
                'ignore_sticky_posts' => true,
                'suppress_filters'    => false,
        );
        if ( function_exists( 'shongshoy_premium_polylang_query_args' ) ) {
            $args = shongshoy_premium_polylang_query_args( $args );
        }
        return get_posts( $args );
    }

    private static function taxonomy_for_source( $source ) {
        if ( 'post' === $source ) {
            return 'category';
        }
        return '';
    }

    private static function render_more_link( $section ) {
        $text = trim( (string) ( $section['show_more_text'] ?? '' ) );
        if ( '' === $text ) {
            return;
        }
        $url = trim( (string) ( $section['show_more_url'] ?? '' ) );
        if ( ! $url && ! empty( $section['term_slug'] ) ) {
            $taxonomy = self::taxonomy_for_source( $section['source'] ?? 'post' );
            if ( $taxonomy ) {
                $term_id = function_exists( 'shongshoy_premium_polylang_term_id' ) ? shongshoy_premium_polylang_term_id( $section['term_slug'], $taxonomy ) : 0;
                $term = $term_id ? get_term( $term_id, $taxonomy ) : get_term_by( 'slug', sanitize_title( $section['term_slug'] ), $taxonomy );
                if ( $term ) {
                    $term_link = get_term_link( $term );
                    if ( ! is_wp_error( $term_link ) ) {
                        $url = $term_link;
                    }
                }
            }
        }
        if ( ! $url ) {
            return;
        }
        echo '<div class="sshp-more"><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . ' <span aria-hidden="true">→</span></a></div>';
    }

    private static function render_image_link( $post_id, $size, $class, $ratio, $loading = 'lazy', $fetchpriority = 'auto', $sizes = '', $image_slot = '', $target_width = 0 ) {
        $attributes = array(
            'class'    => 'wp-post-image sshp-image',
            'loading'  => $loading,
            'decoding' => 'async',
        );
        if ( 'high' === $fetchpriority ) {
            $attributes['fetchpriority'] = 'high';
        }
        if ( $sizes ) {
            $attributes['sizes'] = $sizes;
        }
        if ( $image_slot ) {
            $attributes['data-ss-image-slot'] = sanitize_key( $image_slot );
        }
        if ( $target_width ) {
            $attributes['data-ss-target-width'] = absint( $target_width );
        }

        $html = get_the_post_thumbnail( $post_id, $size, $attributes );
        echo '<a class="' . esc_attr( $class ) . '" style="aspect-ratio:' . esc_attr( $ratio ) . '" href="' . esc_url( get_permalink( $post_id ) ) . '" aria-label="' . esc_attr( get_the_title( $post_id ) ) . '">';
        if ( $html ) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-generated thumbnail HTML, filtered by site external image module.
        } else {
            echo '<span class="sshp-image-placeholder" aria-hidden="true"></span>';
        }
        echo '</a>';
    }

    private static function render_excerpt( $post, $words ) {
        $words = absint( $words );
        $post  = get_post( $post );
        if ( 0 === $words || ! $post ) {
            return;
        }

        if ( has_excerpt( $post ) ) {
            $excerpt = get_the_excerpt( $post );
        } else {
            $excerpt = self::extract_text_first_excerpt( $post->post_content );
        }

        $excerpt = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $excerpt ), true ) ) );
        if ( '' === $excerpt ) {
            return;
        }
        echo '<p class="sshp-excerpt">' . esc_html( wp_trim_words( $excerpt, $words ) ) . '</p>';
    }

    private static function extract_text_first_excerpt( $content ) {
        $content = (string) $content;
        if ( '' === trim( $content ) ) {
            return '';
        }

        if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
            $parts = self::extract_allowed_block_text( parse_blocks( $content ) );
            if ( $parts ) {
                return implode( ' ', $parts );
            }
        }

        if ( function_exists( 'excerpt_remove_blocks' ) ) {
            $content = excerpt_remove_blocks( $content );
        }
        return html_entity_decode( wp_strip_all_tags( strip_shortcodes( $content ), true ), ENT_QUOTES, get_bloginfo( 'charset' ) ?: 'UTF-8' );
    }

    private static function extract_allowed_block_text( $blocks ) {
        $allowed = array( 'core/paragraph', 'core/heading', 'core/list', 'core/quote', 'core/pullquote', 'core/freeform', 'core/preformatted', 'core/list-item' );
        $parts   = array();

        foreach ( $blocks as $block ) {
            $name   = $block['blockName'] ?? '';
            $inners = $block['innerBlocks'] ?? array();

            if ( $inners ) {
                $parts = array_merge( $parts, self::extract_allowed_block_text( $inners ) );
                continue;
            }

            if ( in_array( $name, $allowed, true ) || null === $name ) {
                $text = html_entity_decode( wp_strip_all_tags( $block['innerHTML'] ?? '', true ), ENT_QUOTES, get_bloginfo( 'charset' ) ?: 'UTF-8' );
                $text = trim( preg_replace( '/\s+/u', ' ', $text ) );
                if ( '' !== $text ) {
                    $parts[] = $text;
                }
            }
        }
        return $parts;
    }

    private static function render_primary_category( $post_id = 0 ) {
        $cats = get_the_category( $post_id ?: false );
        if ( empty( $cats ) ) {
            return;
        }
        $cat  = $cats[0];
        $link = get_category_link( $cat );
        echo '<a class="sshp-kicker" href="' . esc_url( $link ) . '">' . esc_html( $cat->name ) . '</a>';
    }

    private static function render_meta( $post_id ) {
        $author_id = absint( get_post_field( 'post_author', $post_id ) );
        echo '<div class="sshp-meta"><time datetime="' . esc_attr( get_the_date( DATE_W3C, $post_id ) ) . '">' . esc_html( get_the_date( '', $post_id ) ) . '</time>';
        if ( $author_id ) {
            echo '<span> · </span><a href="' . esc_url( get_author_posts_url( $author_id ) ) . '">' . esc_html( get_the_author_meta( 'display_name', $author_id ) ) . '</a>';
        }
        echo '</div>';
    }

    private static function parse_manual_items( $text ) {
        $lines = preg_split( '/\r\n|\r|\n/', (string) $text );
        $items = array();
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $parts = array_map( 'trim', explode( '|', $line, 3 ) );
            if ( empty( $parts[0] ) || empty( $parts[1] ) ) {
                continue;
            }
            $items[] = array(
                'title'       => sanitize_text_field( $parts[0] ),
                'url'         => esc_url( $parts[1] ),
                'description' => isset( $parts[2] ) ? sanitize_text_field( $parts[2] ) : '',
            );
        }
        return $items;
    }

    private static function dedupe_enabled() {
        return ! empty( self::$settings['dedupe'] );
    }

    private static function remember_posts( $ids ) {
        self::$seen = array_values( array_unique( array_merge( self::$seen, array_map( 'absint', $ids ) ) ) );
    }
}
