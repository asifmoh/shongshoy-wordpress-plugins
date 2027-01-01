<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function ssnr_get_meta( $post_id, $key, $default = '' ) {
    $value = get_post_meta( $post_id, $key, true );
    return '' === $value ? $default : $value;
}

function ssnr_status_options() {
    return array(
        'developing'    => __( 'বিকাশমান ঘটনা', 'shongshoy-newsroom' ),
        'confirmed'     => __( 'নিশ্চিত', 'shongshoy-newsroom' ),
        'investigation' => __( 'তদন্তাধীন', 'shongshoy-newsroom' ),
        'charged'       => __( 'অভিযোগ গঠন', 'shongshoy-newsroom' ),
        'trial'         => __( 'বিচারাধীন', 'shongshoy-newsroom' ),
        'convicted'     => __( 'দণ্ডিত', 'shongshoy-newsroom' ),
        'acquitted'     => __( 'খালাসপ্রাপ্ত', 'shongshoy-newsroom' ),
        'corrected'     => __( 'সংশোধিত', 'shongshoy-newsroom' ),
    );
}

function ssnr_status_label( $status ) {
    $options = ssnr_status_options();
    return isset( $options[ $status ] ) ? $options[ $status ] : '';
}

function ssnr_default_options() {
    return array(
        'title'           => __( 'সংশয় সংবাদ', 'shongshoy-newsroom' ),
        'tagline'         => __( 'ধর্মীয় উগ্রবাদ, সন্ত্রাসবাদ ও ধর্মের নামে সহিংসতার সংবাদ', 'shongshoy-newsroom' ),
        'desk_name'       => __( 'সংশয় সংবাদ ডেস্ক', 'shongshoy-newsroom' ),
        'topic_sections'  => 7,
        'latest_count'    => 9,
        'search_results'  => 12,
        'sidebar_count'   => 6,
        'accent'          => '#207daf',
        'ink'             => '#1f2937',
        'muted'           => '#64748b',
        'paper'           => '#ffffff',
        'soft'            => '#f8fafc',
        'dark'            => '#101214',
        'container_width' => 1400,
        'radius'          => 12,
        'font_mode'       => 'inherit',
        'density'         => 'comfortable',
        'hero_style'      => 'split',
        'show_breaking'   => 1,
        'show_sidebar'    => 1,
        'show_topics'     => 1,
        'custom_css'      => '',
    );
}

function ssnr_get_options() {
    $saved = get_option( 'ssn_newsroom_options', array() );
    return wp_parse_args( is_array( $saved ) ? $saved : array(), ssnr_default_options() );
}

function ssnr_news_archive_url() {
    $url = get_post_type_archive_link( 'shongshoy_news' );
    return $url ? $url : home_url( '/news/' );
}

function ssnr_is_news_search() {
    if ( ! is_search() ) {
        return false;
    }

    $post_type = get_query_var( 'post_type' );
    if ( is_array( $post_type ) ) {
        return in_array( 'shongshoy_news', $post_type, true );
    }

    return 'shongshoy_news' === $post_type;
}

function ssnr_content_grid_class() {
    $options = ssnr_get_options();
    return empty( $options['show_sidebar'] ) ? 'ssn-content-grid ssn-content-grid--full' : 'ssn-content-grid';
}

function ssnr_newsroom_classes( $extra = array() ) {
    $options = ssnr_get_options();
    $classes = array(
        'ssn-newsroom',
        'ssn-density--' . sanitize_html_class( $options['density'] ),
        'ssn-hero-style--' . sanitize_html_class( $options['hero_style'] ),
        'ssn-font--' . sanitize_html_class( $options['font_mode'] ),
    );

    foreach ( (array) $extra as $class ) {
        if ( $class ) {
            $classes[] = sanitize_html_class( $class );
        }
    }

    return implode( ' ', array_unique( $classes ) );
}

function ssnr_source_host( $url ) {
    if ( empty( $url ) ) {
        return '';
    }

    $host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! $host ) {
        return $url;
    }

    return preg_replace( '/^www\./i', '', $host );
}

/**
 * Return featured-image markup while preserving compatibility with thumbnail
 * filters supplied by the active theme or other plugins.
 */
function ssnr_post_image( $post_id, $size = 'large', $class = '', $attributes = array() ) {
    $attributes = wp_parse_args(
        $attributes,
        array(
            'class'   => trim( 'ssn-image ' . $class ),
            'loading' => 'lazy',
        )
    );

    if ( has_post_thumbnail( $post_id ) ) {
        return get_the_post_thumbnail( $post_id, $size, $attributes );
    }

    return '<div class="ssn-image ssn-image--placeholder ' . esc_attr( $class ) . '" aria-hidden="true"><span>' . esc_html__( 'সংশয় সংবাদ', 'shongshoy-newsroom' ) . '</span></div>';
}

function ssnr_display_date( $post_id ) {
    $event_date = ssnr_get_meta( $post_id, '_ssn_event_date' );
    if ( $event_date && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event_date ) ) {
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $event_date, wp_timezone() );
        if ( $date instanceof DateTimeImmutable ) {
            return wp_date( get_option( 'date_format' ), $date->getTimestamp() );
        }
    }

    return get_the_date( '', $post_id );
}

function ssnr_get_primary_topic( $post_id ) {
    $terms = get_the_terms( $post_id, 'ssn_topic' );
    return $terms && ! is_wp_error( $terms ) ? $terms[0] : null;
}

function ssnr_get_card_excerpt( $post_id, $words = 24 ) {
    $excerpt = get_the_excerpt( $post_id );
    if ( '' === trim( (string) $excerpt ) ) {
        $post = get_post( $post_id );
        $excerpt = $post instanceof WP_Post ? wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) : '';
    }
    return wp_trim_words( $excerpt, absint( $words ) );
}

function ssnr_get_breaking_news( $count = 8 ) {
    return new WP_Query(
        array(
            'post_type'              => 'shongshoy_news',
            'post_status'            => 'publish',
            'posts_per_page'         => absint( $count ),
            'ignore_sticky_posts'    => true,
            'meta_key'               => '_ssn_breaking',
            'meta_value'             => '1',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        )
    );
}

function ssnr_get_latest_news( $count = 6, $exclude = array() ) {
    return new WP_Query(
        array(
            'post_type'              => 'shongshoy_news',
            'post_status'            => 'publish',
            'posts_per_page'         => max( 1, absint( $count ) ),
            'post__not_in'           => array_values( array_unique( array_map( 'absint', (array) $exclude ) ) ),
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
        )
    );
}

/**
 * Most-read posts are ranked by the plugin's own durable view counter. If the
 * site has not accumulated enough view data yet, the list is completed with
 * the latest news so the widget is never empty.
 */
function ssnr_get_most_read_news( $count = 6, $exclude = array() ) {
    $count   = max( 1, absint( $count ) );
    $exclude = array_values( array_unique( array_map( 'absint', (array) $exclude ) ) );

    $popular = new WP_Query(
        array(
            'post_type'              => 'shongshoy_news',
            'post_status'            => 'publish',
            'posts_per_page'         => $count,
            'post__not_in'           => $exclude,
            'ignore_sticky_posts'    => true,
            'meta_key'               => '_ssn_view_count',
            'orderby'                => array( 'meta_value_num' => 'DESC', 'date' => 'DESC' ),
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        )
    );

    if ( count( $popular->posts ) >= $count ) {
        return $popular;
    }

    $already = array_merge( $exclude, wp_list_pluck( $popular->posts, 'ID' ) );
    $fill    = ssnr_get_latest_news( $count - count( $popular->posts ), $already );

    $popular->posts      = array_merge( $popular->posts, $fill->posts );
    $popular->post_count = count( $popular->posts );

    return $popular;
}

function ssnr_render_search_form( $suffix = 'main' ) {
    $id = 'ssn-search-' . sanitize_html_class( $suffix );
    ?>
    <form class="ssn-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
        <label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'সংবাদ খুঁজুন', 'shongshoy-newsroom' ); ?></label>
        <input id="<?php echo esc_attr( $id ); ?>" type="search" name="s" placeholder="<?php echo esc_attr__( 'সংবাদ খুঁজুন', 'shongshoy-newsroom' ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>">
        <input type="hidden" name="post_type" value="shongshoy_news">
        <button type="submit"><?php esc_html_e( 'খুঁজুন', 'shongshoy-newsroom' ); ?></button>
    </form>
    <?php
}

function ssnr_render_masthead( $current_term_id = 0 ) {
    $options = ssnr_get_options();
    $terms   = get_terms(
        array(
            'taxonomy'   => 'ssn_topic',
            'hide_empty' => true,
            'number'     => absint( $options['topic_sections'] ),
            'orderby'    => 'count',
            'order'      => 'DESC',
        )
    );
    ?>
    <div class="ssn-masthead-wrap">
        <div class="ssn-masthead">
            <div class="ssn-masthead__identity">
                <a class="ssn-brand" href="<?php echo esc_url( ssnr_news_archive_url() ); ?>"><?php echo esc_html( $options['title'] ); ?></a>
                <?php if ( $options['tagline'] ) : ?>
                    <p class="ssn-tagline"><?php echo esc_html( $options['tagline'] ); ?></p>
                <?php endif; ?>
            </div>
            <?php ssnr_render_search_form( 'masthead' ); ?>
        </div>
        <nav class="ssn-topic-nav" aria-label="<?php echo esc_attr__( 'সংবাদ বিভাগ', 'shongshoy-newsroom' ); ?>">
            <a class="<?php echo 0 === absint( $current_term_id ) && is_post_type_archive( 'shongshoy_news' ) ? 'is-current' : ''; ?>" href="<?php echo esc_url( ssnr_news_archive_url() ); ?>"><?php esc_html_e( 'সর্বশেষ', 'shongshoy-newsroom' ); ?></a>
            <?php if ( ! is_wp_error( $terms ) ) : ?>
                <?php foreach ( $terms as $term ) : ?>
                    <a class="<?php echo absint( $current_term_id ) === absint( $term->term_id ) ? 'is-current' : ''; ?>" href="<?php echo esc_url( get_term_link( $term ) ); ?>"><?php echo esc_html( $term->name ); ?></a>
                <?php endforeach; ?>
            <?php endif; ?>
        </nav>
    </div>
    <?php
}

function ssnr_render_breaking_ticker() {
    $options = ssnr_get_options();
    if ( empty( $options['show_breaking'] ) ) {
        return;
    }

    $breaking = ssnr_get_breaking_news( 8 );
    if ( ! $breaking->have_posts() ) {
        return;
    }
    ?>
    <section class="ssn-breaking" aria-label="<?php echo esc_attr__( 'ব্রেকিং নিউজ', 'shongshoy-newsroom' ); ?>">
        <span class="ssn-breaking__label"><?php esc_html_e( 'BREAKING', 'shongshoy-newsroom' ); ?></span>
        <div class="ssn-breaking__viewport" data-ssn-ticker>
            <div class="ssn-breaking__track">
                <?php while ( $breaking->have_posts() ) : $breaking->the_post(); ?>
                    <a class="ssn-breaking__item" href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                <?php endwhile; ?>
            </div>
        </div>
    </section>
    <?php
    wp_reset_postdata();
}

function ssnr_render_widget_posts( WP_Query $query, $show_views = false ) {
    if ( empty( $query->posts ) ) {
        echo '<p>' . esc_html__( 'কোনো সংবাদ পাওয়া যায়নি।', 'shongshoy-newsroom' ) . '</p>';
        return;
    }
    ?>
    <ul class="ssn-news-sidebar-list">
        <?php foreach ( $query->posts as $post ) : ?>
            <li>
                <a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a>
                <div class="ssn-news-sidebar-meta">
                    <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $post ) ); ?>"><?php echo esc_html( get_the_date( '', $post ) ); ?></time>
                    <?php if ( $show_views ) : ?>
                        <?php $views = absint( get_post_meta( $post->ID, '_ssn_view_count', true ) ); ?>
                        <?php if ( $views > 0 ) : ?>
                            <span aria-hidden="true">·</span>
                            <span><?php echo esc_html( number_format_i18n( $views ) ); ?> <?php esc_html_e( 'পাঠ', 'shongshoy-newsroom' ); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/**
 * Dedicated right sidebar for single News posts. It intentionally contains
 * exactly two widgets and uses ColorMag's native sidebar/widget classes.
 */
function ssnr_render_news_sidebar( $exclude = array(), $force = false ) {
    $options = ssnr_get_options();

    // Single News always uses this sidebar. Archive/search/taxonomy pages may
    // still be controlled from the News settings screen.
    if ( ! $force && empty( $options['show_sidebar'] ) ) {
        return;
    }

    $count   = max( 1, absint( $options['sidebar_count'] ) );
    $latest  = ssnr_get_latest_news( $count, $exclude );
    $popular = ssnr_get_most_read_news( $count, $exclude );
    ?>
    <aside id="secondary" class="cm-secondary ssn-news-sidebar" role="complementary" aria-label="<?php echo esc_attr__( 'সংবাদ সাইডবার', 'shongshoy-newsroom' ); ?>">
        <section class="widget widget_recent_entries ssn-news-sidebar-widget">
            <h3 class="cm-widget-title"><span><?php esc_html_e( 'সর্বশেষ সংবাদ', 'shongshoy-newsroom' ); ?></span></h3>
            <?php ssnr_render_widget_posts( $latest ); ?>
        </section>

        <section class="widget widget_recent_entries ssn-news-sidebar-widget">
            <h3 class="cm-widget-title"><span><?php esc_html_e( 'সর্বাধিক পঠিত সংবাদ', 'shongshoy-newsroom' ); ?></span></h3>
            <?php ssnr_render_widget_posts( $popular, true ); ?>
        </section>
    </aside>
    <?php
}

function ssnr_render_pagination() {
    the_posts_pagination(
        array(
            'mid_size'  => 1,
            'prev_text' => __( '← আগের', 'shongshoy-newsroom' ),
            'next_text' => __( 'পরের →', 'shongshoy-newsroom' ),
        )
    );
}

function ssnr_render_news_card( $post, $variant = 'grid', $heading_level = 3 ) {
    $post = get_post( $post );
    if ( ! $post instanceof WP_Post ) {
        return;
    }

    $post_id = $post->ID;
    $topic   = ssnr_get_primary_topic( $post_id );
    $status  = ssnr_status_label( ssnr_get_meta( $post_id, '_ssn_status' ) );
    $heading     = in_array( absint( $heading_level ), array( 2, 3, 4 ), true ) ? absint( $heading_level ) : 3;
    $heading_tag = 'h' . $heading;
    $image_attributes = array( 'loading' => 'lazy' );

    if ( 'lead' === $variant ) {
        $image_attributes = array(
            'loading'       => 'eager',
            'fetchpriority' => 'high',
        );
    }
    ?>
    <article class="ssn-card ssn-card--<?php echo esc_attr( $variant ); ?>">
        <a class="ssn-card__media" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" aria-label="<?php echo esc_attr( get_the_title( $post_id ) ); ?>">
            <?php echo wp_kses_post( ssnr_post_image( $post_id, 'large', 'ssn-card__image', $image_attributes ) ); ?>
        </a>
        <div class="ssn-card__body">
            <div class="ssn-card__kicker">
                <?php if ( $topic ) : ?><a href="<?php echo esc_url( get_term_link( $topic ) ); ?>"><?php echo esc_html( $topic->name ); ?></a><?php endif; ?>
                <?php if ( $status ) : ?><span><?php echo esc_html( $status ); ?></span><?php endif; ?>
            </div>
            <<?php echo $heading_tag; ?> class="ssn-card__title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></<?php echo $heading_tag; ?>>
            <?php if ( in_array( $variant, array( 'lead', 'list', 'grid' ), true ) ) : ?>
                <p class="ssn-card__excerpt"><?php echo esc_html( ssnr_get_card_excerpt( $post_id, 'lead' === $variant ? 34 : 22 ) ); ?></p>
            <?php endif; ?>
            <div class="ssn-card__meta">
                <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $post_id ) ); ?>"><?php echo esc_html( ssnr_display_date( $post_id ) ); ?></time>
                <?php $location = ssnr_get_meta( $post_id, '_ssn_location' ); ?>
                <?php if ( $location ) : ?><span><?php echo esc_html( $location ); ?></span><?php endif; ?>
            </div>
        </div>
    </article>
    <?php
}

function ssnr_render_topic_directory() {
    $options = ssnr_get_options();
    if ( empty( $options['show_topics'] ) ) {
        return;
    }

    $terms = get_terms(
        array(
            'taxonomy'   => 'ssn_topic',
            'hide_empty' => true,
            'number'     => absint( $options['topic_sections'] ),
            'orderby'    => 'count',
            'order'      => 'DESC',
        )
    );

    if ( is_wp_error( $terms ) || empty( $terms ) ) {
        return;
    }
    ?>
    <section class="ssn-section ssn-topic-directory" aria-labelledby="ssn-topic-directory-title">
        <div class="ssn-section-heading">
            <h2 id="ssn-topic-directory-title"><?php esc_html_e( 'সংবাদ বিভাগ', 'shongshoy-newsroom' ); ?></h2>
        </div>
        <div class="ssn-topic-directory__grid">
            <?php foreach ( $terms as $term ) : ?>
                <a class="ssn-topic-tile" href="<?php echo esc_url( get_term_link( $term ) ); ?>">
                    <strong><?php echo esc_html( $term->name ); ?></strong>
                    <span><?php echo esc_html( sprintf( _n( '%sটি সংবাদ', '%sটি সংবাদ', $term->count, 'shongshoy-newsroom' ), number_format_i18n( $term->count ) ) ); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}
