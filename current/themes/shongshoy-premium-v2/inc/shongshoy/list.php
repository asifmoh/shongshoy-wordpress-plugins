<?php defined( "ABSPATH" ) || exit;
if ( ! function_exists( 'asif_all_posts_list_shortcode' ) ) {
    function asif_all_posts_bool_attr( $value, $default = true ) {
        if ( '' === $value || null === $value ) {
            return (bool) $default;
        }
        return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on', 'show' ), true );
    }

    function asif_all_posts_reading_time( $post_id ) {
        $minutes = max( 1, shongshoy_minutes( $post_id ) );
        return shongshoy_local_number( $minutes ) . shongshoy_pwa_label( ' মিনিট পাঠ', ' min read' );
    }

    function asif_all_posts_list_shortcode( $atts ) {
        $atts = shortcode_atts(
            array(
                'numberposts'  => -1,
                'posts_per_page' => '',
                'orderby'      => 'date',
                'order'        => 'DESC',
                'author'       => 'true',
                'date'         => 'true',
                'reading_time' => 'true',
                'excerpt'      => 'true',
                'excerpt_words' => 28,
                'category'     => '',
            ),
            $atts,
            'all_posts_list'
        );
        $numberposts = '' !== $atts['posts_per_page'] ? $atts['posts_per_page'] : $atts['numberposts'];
        $order       = strtoupper( sanitize_key( $atts['order'] ) );
        $order       = in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';
        $args        = array(
            'posts_per_page'      => (int) $numberposts,
            'orderby'             => sanitize_key( $atts['orderby'] ),
            'order'               => $order,
            'post_status'         => 'publish',
            'has_password'        => false,
            'post_type'           => 'post',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'suppress_filters'    => false,
        );
        if ( '' !== $atts['category'] ) {
            $args['category_name'] = sanitize_title( $atts['category'] );
        }
        $posts = array_filter( get_posts( $args ), static function ( $post ) {
            return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password;
        } );
		if ( ! $posts ) {
			$empty_message = function_exists( 'shongshoy_premium_polylang_ui_text' )
				? shongshoy_premium_polylang_ui_text( 'no_posts', 'কোনও পোস্ট পাওয়া যায়নি।' )
				: 'কোনও পোস্ট পাওয়া যায়নি।';
			return '<p>' . esc_html( $empty_message ) . '</p>';
		}
        $show_author       = asif_all_posts_bool_attr( $atts['author'], true );
        $show_date         = asif_all_posts_bool_attr( $atts['date'], true );
        $show_reading_time = asif_all_posts_bool_attr( $atts['reading_time'], true );
        $show_excerpt      = asif_all_posts_bool_attr( $atts['excerpt'], true );
        $excerpt_words     = max( 0, min( 80, absint( $atts['excerpt_words'] ) ) );

        if ( $show_author ) update_post_author_caches( $posts );
        $output = '<ul class="all-posts-list ss-all-posts-list">';
        foreach ( $posts as $post ) {
            $meta = array();
            if ( $show_author ) {
                $meta[] = '<span class="ss-all-posts-list__author">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</span>';
            }
            if ( $show_date ) {
                $meta[] = '<time class="ss-all-posts-list__date" datetime="' . esc_attr( get_the_date( DATE_W3C, $post ) ) . '">' . esc_html( shongshoy_local_number( get_the_date( '', $post ) ) ) . '</time>';
            }
            if ( $show_reading_time ) {
                $meta[] = '<span class="ss-all-posts-list__reading-time">' . esc_html( asif_all_posts_reading_time( $post->ID ) ) . '</span>';
            }

            $output .= '<li class="ss-all-posts-list__item">';
            $output .= '<h2 class="ss-all-posts-list__title"><a href="' . esc_url( get_permalink( $post->ID ) ) . '">' . esc_html( get_the_title( $post->ID ) ) . '</a></h2>';
            if ( $meta ) {
                $output .= '<div class="ss-all-posts-list__meta">' . implode( '<span aria-hidden="true">•</span>', $meta ) . '</div>';
            }
            if ( $show_excerpt && $excerpt_words > 0 ) {
                $excerpt = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
                $output .= '<p class="ss-all-posts-list__excerpt">' . esc_html( wp_trim_words( $excerpt, $excerpt_words ) ) . '</p>';
            }
            $output .= '</li>';
        }
        return $output . '</ul>';
    }
    add_shortcode( 'all_posts_list', 'asif_all_posts_list_shortcode' );
}
