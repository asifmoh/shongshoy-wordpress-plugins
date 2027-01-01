<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Use plugin templates for News archives/search/taxonomies. The single template
 * mirrors ColorMag's native single.php and delegates article markup to the
 * active theme's content-single template.
 */
function ssnr_template_include( $template ) {
    $candidate = '';

    if ( ssnr_is_news_search() ) {
        $candidate = 'search-news.php';
    } elseif ( is_post_type_archive( 'shongshoy_news' ) ) {
        $candidate = 'archive-news.php';
    } elseif ( is_singular( 'shongshoy_news' ) ) {
        $candidate = 'single-news.php';
    } elseif ( is_tax( 'ssn_topic' ) || is_tax( 'ssn_region' ) ) {
        $candidate = 'taxonomy-news.php';
    }

    if ( ! $candidate ) {
        return $template;
    }

    $theme_override = locate_template(
        array(
            'shongshoy-news/' . $candidate,
            $candidate,
        )
    );

    if ( $theme_override ) {
        return $theme_override;
    }

    $plugin_template = SSNR_DIR . 'templates/' . $candidate;
    return file_exists( $plugin_template ) ? $plugin_template : $template;
}
add_filter( 'template_include', 'ssnr_template_include', 99 );

/**
 * Keep every News archive on the main WordPress query so offsets, totals and
 * pagination stay correct.
 */
function ssnr_pre_get_posts( $query ) {
    if ( is_admin() || ! $query->is_main_query() ) {
        return;
    }

    $options = ssnr_get_options();

    if ( $query->is_post_type_archive( 'shongshoy_news' ) ) {
        $query->set( 'post_type', 'shongshoy_news' );
        $query->set( 'posts_per_page', max( 10, 5 + absint( $options['latest_count'] ) ) );
        $query->set( 'orderby', 'date' );
        $query->set( 'order', 'DESC' );
        return;
    }

    if ( $query->is_tax( array( 'ssn_topic', 'ssn_region' ) ) ) {
        $query->set( 'post_type', 'shongshoy_news' );
        $query->set( 'posts_per_page', absint( $options['search_results'] ) );
        return;
    }

    if ( ! $query->is_search() ) {
        return;
    }

    $post_type      = $query->get( 'post_type' );
    $is_news_search = 'shongshoy_news' === $post_type || ( is_array( $post_type ) && in_array( 'shongshoy_news', $post_type, true ) );

    if ( $is_news_search ) {
        $query->set( 'post_type', 'shongshoy_news' );
        $query->set( 'posts_per_page', absint( $options['search_results'] ) );
    }
}
add_action( 'pre_get_posts', 'ssnr_pre_get_posts' );

function ssnr_is_news_archive_request() {
    return is_post_type_archive( 'shongshoy_news' ) || is_tax( array( 'ssn_topic', 'ssn_region' ) ) || ssnr_is_news_search();
}

function ssnr_is_newsroom_request() {
    return ssnr_is_news_archive_request() || is_singular( 'shongshoy_news' );
}

function ssnr_design_css( $options ) {
    $font_map = array(
        'inherit' => 'inherit',
        'system'  => '-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
        'serif'   => 'Georgia, "Times New Roman", serif',
    );

    $font = isset( $font_map[ $options['font_mode'] ] ) ? $font_map[ $options['font_mode'] ] : $font_map['inherit'];

    $css = '.ssn-newsroom{'
        . '--ssn-accent:' . esc_attr( $options['accent'] ) . ';'
        . '--ssn-ink:' . esc_attr( $options['ink'] ) . ';'
        . '--ssn-muted:' . esc_attr( $options['muted'] ) . ';'
        . '--ssn-paper:' . esc_attr( $options['paper'] ) . ';'
        . '--ssn-soft:' . esc_attr( $options['soft'] ) . ';'
        . '--ssn-dark:' . esc_attr( $options['dark'] ) . ';'
        . '--ssn-radius:' . absint( $options['radius'] ) . 'px;'
        . '--ssn-container-width:' . absint( $options['container_width'] ) . 'px;'
        . '--ssn-font-family:' . $font . ';'
        . '}';

    if ( ! empty( $options['custom_css'] ) ) {
        $css .= "\n" . $options['custom_css'];
    }

    return $css;
}

/**
 * Archive pages keep the Newsroom design. Single News posts receive only a
 * tiny compatibility stylesheet for the information box and dedicated
 * sidebar; all article styling comes from the active theme.
 */
function ssnr_enqueue_assets() {
    if ( is_singular( 'shongshoy_news' ) ) {
        $single_css = SSNR_DIR . 'assets/css/single-news.css';
        wp_enqueue_style(
            'shongshoy-news-single',
            SSNR_URL . 'assets/css/single-news.css',
            array(),
            file_exists( $single_css ) ? (string) filemtime( $single_css ) : SSNR_VERSION
        );
        return;
    }

    if ( ! ssnr_is_news_archive_request() ) {
        return;
    }

    $options  = ssnr_get_options();
    $css_file = SSNR_DIR . 'assets/css/newsroom.css';
    $js_file  = SSNR_DIR . 'assets/js/newsroom.js';

    wp_enqueue_style(
        'shongshoy-newsroom',
        SSNR_URL . 'assets/css/newsroom.css',
        array(),
        file_exists( $css_file ) ? (string) filemtime( $css_file ) : SSNR_VERSION
    );
    wp_add_inline_style( 'shongshoy-newsroom', ssnr_design_css( $options ) );

    wp_enqueue_script(
        'shongshoy-newsroom',
        SSNR_URL . 'assets/js/newsroom.js',
        array(),
        file_exists( $js_file ) ? (string) filemtime( $js_file ) : SSNR_VERSION,
        true
    );

    wp_localize_script(
        'shongshoy-newsroom',
        'ssnNewsroomL10n',
        array(
            'copied'     => __( 'কপি হয়েছে', 'shongshoy-newsroom' ),
            'copyFailed' => __( 'লিংক কপি করা যায়নি', 'shongshoy-newsroom' ),
        )
    );
}
add_action( 'wp_enqueue_scripts', 'ssnr_enqueue_assets' );

function ssnr_body_class( $classes ) {
    if ( ssnr_is_news_archive_request() ) {
        $classes[] = 'ssn-newsroom-active';
    } elseif ( is_singular( 'shongshoy_news' ) ) {
        $classes[] = 'ssn-single-news-active';

        // The child theme contains normal-post CSS scoped through .single-post.
        // Adding the compatibility class lets the News CPT inherit that same
        // CSS without reproducing or overriding the article design here.
        $classes[] = 'single-post';
    }
    return array_values( array_unique( $classes ) );
}
add_filter( 'body_class', 'ssnr_body_class' );

/**
 * WordPress does not add the generic `post` class to custom post types. The
 * Shongshoy child theme deliberately scopes several normal-post rules through
 * article.post / .cm-post, so add those compatibility classes to News article
 * markup. No visual rule is defined by this plugin.
 */
function ssnr_news_post_classes( $classes, $css_class, $post_id ) {
    if ( 'shongshoy_news' !== get_post_type( $post_id ) ) {
        return $classes;
    }

    $classes[] = 'post';
    $classes[] = 'cm-post';

    return array_values( array_unique( $classes ) );
}
add_filter( 'post_class', 'ssnr_news_post_classes', 10, 3 );

/**
 * Add News to the child theme's existing External Featured Image system. This
 * supplies the same editor metabox, frontend HTML and Rank Math integration
 * already used by normal posts.
 */
function ssnr_external_featured_image_post_type( $post_types ) {
    $post_types   = is_array( $post_types ) ? $post_types : array();
    $post_types[] = 'shongshoy_news';
    return array_values( array_unique( $post_types ) );
}
add_filter( 'ss_ext_fi_post_types', 'ssnr_external_featured_image_post_type' );

/**
 * Explicitly disable the child theme's About This Article filter on News. The
 * current child-theme implementation already excludes News, but removing it
 * here protects the intended behaviour if that module is broadened later.
 */
function ssnr_disable_about_article_on_news() {
    if ( is_singular( 'shongshoy_news' ) && function_exists( 'shongshoy_add_about_section_to_content' ) ) {
        remove_filter( 'the_content', 'shongshoy_add_about_section_to_content' );
    }
}
add_action( 'wp', 'ssnr_disable_about_article_on_news', 20 );

function ssnr_news_information_html( $post_id ) {
    $source_name = ssnr_get_meta( $post_id, '_ssn_source_name' );
    $source_url  = ssnr_get_meta( $post_id, '_ssn_source_url' );
    $location    = ssnr_get_meta( $post_id, '_ssn_location' );
    $event_date  = ssnr_get_meta( $post_id, '_ssn_event_date' );
    $status      = ssnr_status_label( ssnr_get_meta( $post_id, '_ssn_status' ) );

    $items = array();

    $items[] = array(
        'label' => __( 'প্রকাশিত', 'shongshoy-newsroom' ),
        'value' => '<time datetime="' . esc_attr( get_the_date( DATE_W3C, $post_id ) ) . '">' . esc_html( get_the_date( '', $post_id ) ) . '</time>',
    );

    if ( get_the_modified_time( 'U', $post_id ) > get_the_time( 'U', $post_id ) + HOUR_IN_SECONDS ) {
        $items[] = array(
            'label' => __( 'সর্বশেষ হালনাগাদ', 'shongshoy-newsroom' ),
            'value' => '<time datetime="' . esc_attr( get_the_modified_date( DATE_W3C, $post_id ) ) . '">' . esc_html( get_the_modified_date( '', $post_id ) ) . '</time>',
        );
    }

    if ( $location ) {
        $items[] = array(
            'label' => __( 'ঘটনাস্থল', 'shongshoy-newsroom' ),
            'value' => esc_html( $location ),
        );
    }

    if ( $event_date ) {
        $items[] = array(
            'label' => __( 'ঘটনার তারিখ', 'shongshoy-newsroom' ),
            'value' => esc_html( ssnr_display_date( $post_id ) ),
        );
    }

    if ( $status ) {
        $items[] = array(
            'label' => __( 'যাচাই/মামলার অবস্থা', 'shongshoy-newsroom' ),
            'value' => esc_html( $status ),
        );
    }

    if ( $source_name || $source_url ) {
        $source_label = $source_name ?: ssnr_source_host( $source_url );
        $source_value = $source_url
            ? '<a href="' . esc_url( $source_url ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $source_label ) . '</a>'
            : esc_html( $source_label );

        $items[] = array(
            'label' => __( 'মূল উৎস', 'shongshoy-newsroom' ),
            'value' => $source_value,
        );
    }

    ob_start();
    ?>
    <section class="ssn-news-information" aria-labelledby="ssn-news-information-title">
        <h2 id="ssn-news-information-title" class="ssn-news-information__title"><?php esc_html_e( 'সংবাদ তথ্য', 'shongshoy-newsroom' ); ?></h2>
        <dl class="ssn-news-information__list">
            <?php foreach ( $items as $item ) : ?>
                <div class="ssn-news-information__item">
                    <dt><?php echo esc_html( $item['label'] ); ?></dt>
                    <dd><?php echo wp_kses_post( $item['value'] ); ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Replace About This Article with News Information at the same content-stage
 * used by the child theme's About module.
 */
function ssnr_append_news_information( $content ) {
    if ( is_singular( 'shongshoy_news' ) && in_the_loop() && is_main_query() ) {
        $content .= ssnr_news_information_html( get_the_ID() );
    }
    return $content;
}
add_filter( 'the_content', 'ssnr_append_news_information', 10 );

/**
 * Count a public reader once per article within a twelve-hour browser window.
 * Editors viewing their own work are excluded.
 */
function ssnr_record_news_view() {
    if ( ! is_singular( 'shongshoy_news' ) || is_preview() || is_feed() || wp_doing_ajax() ) {
        return;
    }

    $post_id = get_queried_object_id();
    if ( ! $post_id || ( is_user_logged_in() && current_user_can( 'edit_post', $post_id ) ) ) {
        return;
    }

    $cookie_name = 'ssn_viewed_' . absint( $post_id );
    if ( isset( $_COOKIE[ $cookie_name ] ) ) {
        return;
    }

    $views = absint( get_post_meta( $post_id, '_ssn_view_count', true ) );
    update_post_meta( $post_id, '_ssn_view_count', $views + 1 );

    $cookie_options = array(
        'expires'  => time() + 12 * HOUR_IN_SECONDS,
        'path'     => COOKIEPATH ? COOKIEPATH : '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    );

    if ( defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ) {
        $cookie_options['domain'] = (string) COOKIE_DOMAIN;
    }

    setcookie( $cookie_name, '1', $cookie_options );
}
add_action( 'template_redirect', 'ssnr_record_news_view', 20 );

/**
 * Add NewsArticle schema only when Rank Math is not already generating an
 * article graph, preventing duplicate structured data.
 */
function ssnr_output_news_schema() {
    if ( ! is_singular( 'shongshoy_news' ) || defined( 'RANK_MATH_VERSION' ) ) {
        return;
    }

    $post_id = get_queried_object_id();
    $post    = get_post( $post_id );
    if ( ! $post instanceof WP_Post ) {
        return;
    }

    $image = get_the_post_thumbnail_url( $post_id, 'full' );
    if ( ! $image && function_exists( 'ss_ext_fi_get_url' ) ) {
        $image = ss_ext_fi_get_url( $post_id );
    }

    $schema = array(
        '@context'         => 'https://schema.org',
        '@type'            => 'NewsArticle',
        'headline'         => wp_strip_all_tags( get_the_title( $post_id ) ),
        'datePublished'    => get_the_date( DATE_W3C, $post_id ),
        'dateModified'     => get_the_modified_date( DATE_W3C, $post_id ),
        'mainEntityOfPage' => array(
            '@type' => 'WebPage',
            '@id'   => get_permalink( $post_id ),
        ),
        'author'           => array(
            '@type' => 'Person',
            'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
        ),
        'publisher'        => array(
            '@type' => 'Organization',
            'name'  => get_bloginfo( 'name' ),
            'url'   => home_url( '/' ),
        ),
    );

    if ( $image ) {
        $schema['image'] = array( $image );
    }

    echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
}
add_action( 'wp_head', 'ssnr_output_news_schema', 30 );
