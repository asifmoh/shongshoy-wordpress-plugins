<?php
/**
 * Shongshoy Premium presentation/bootstrap layer.
 * Persistent site features now live in the Shongshoy Core plugin.
 */
defined( 'ABSPATH' ) || exit;

if ( ! defined( 'SS_CHILD_DIR' ) ) define( 'SS_CHILD_DIR', get_template_directory() );
if ( ! defined( 'SS_CHILD_URI' ) ) define( 'SS_CHILD_URI', get_template_directory_uri() );
if ( ! defined( 'SS_CHILD_INC' ) ) define( 'SS_CHILD_INC', get_template_directory() . '/inc/shongshoy' );

function ss_premium_require_if_exists( $path ) {
    if ( $path && is_readable( $path ) ) {
        require_once $path;
        return true;
    }
    return false;
}

$ss_premium_modules = array(
	'inc-native-dark-mode.php',
	'inc-author-profile.php',
	'inc-auth-pages.php',
	'inc-comments-modern.php',
	'inc-home-image-cache.php',
	'inc-seo-compatibility.php',
    'homepage-builder-bootstrap.php',
);
foreach ( $ss_premium_modules as $ss_premium_module ) {
    ss_premium_require_if_exists( SS_CHILD_INC . '/' . $ss_premium_module );
}
unset( $ss_premium_module, $ss_premium_modules );

add_action( 'wp_enqueue_scripts', function() {
    $base = get_template_directory_uri() . '/assets/css/';
    $path = get_template_directory() . '/assets/css/ss-theme-overrides.css';
    if ( is_readable( $path ) ) {
        wp_enqueue_style( 'shongshoy-theme-overrides', $base . 'ss-theme-overrides.css', array( 'colormag_style' ), filemtime( $path ) );
    }

    if ( function_exists( 'ss_auth_should_enqueue_assets' ) && ss_auth_should_enqueue_assets() ) {
        $auth_path = get_template_directory() . '/assets/css/ss-auth.css';
        if ( is_readable( $auth_path ) ) {
            wp_enqueue_style( 'shongshoy-auth-layout', $base . 'ss-auth.css', array( 'shongshoy-theme-overrides' ), filemtime( $auth_path ) );
        }
    }

    if ( is_post_type_archive( 'opinion' ) || is_singular( 'opinion' ) ) {
        $opinion_path = get_template_directory() . '/assets/css/ss-opinion.css';
        if ( is_readable( $opinion_path ) ) {
            wp_enqueue_style( 'shongshoy-opinion', $base . 'ss-opinion.css', array( 'shongshoy-theme-overrides' ), filemtime( $opinion_path ) );
        }
    }

    if ( is_category() || is_tag() ) {
        $archive_path = get_template_directory() . '/assets/css/ss-archive.css';
        if ( is_readable( $archive_path ) ) {
            wp_enqueue_style( 'shongshoy-archive', $base . 'ss-archive.css', array( 'shongshoy-theme-overrides' ), filemtime( $archive_path ) );
        }
    }

    if ( is_author() ) {
        $author_path = get_template_directory() . '/assets/css/ss-author.css';
        if ( is_readable( $author_path ) ) {
            wp_enqueue_style( 'shongshoy-author', $base . 'ss-author.css', array( 'shongshoy-theme-overrides' ), filemtime( $author_path ) );
        }
    }
}, 121 );

// Hide post meta on the homepage, matching the existing child-theme behavior.
add_action( 'wp', function() {
    if ( is_front_page() || is_home() ) {
        add_filter( 'colormag_show_author', '__return_false' );
        add_filter( 'colormag_show_date', '__return_false' );
        add_filter( 'colormag_show_category', '__return_false' );
    }
} );

/**
 * Count one anonymous human view per article within a twelve-hour window.
 * The legacy template-side counter wrote on every request, including bots,
 * administrators and refreshes, and could lose increments under concurrency.
 */
function shongshoy_premium_track_post_view() {
	if ( ! is_singular() || is_preview() || is_user_logged_in() || is_admin() || ss_auth_should_enqueue_assets() || wp_doing_ajax() || wp_is_json_request() ) {
		return;
	}
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
		return;
	}

	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
	if ( '' === $user_agent || preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram/i', $user_agent ) ) {
		return;
	}

	$post_id = get_queried_object_id();
	if ( ! $post_id || post_password_required( $post_id ) ) {
		return;
	}

	$cookie_name = 'ss_viewed_' . absint( $post_id );
	if ( isset( $_COOKIE[ $cookie_name ] ) ) {
		return;
	}

	colormag_post_view_setup( $post_id );
	setcookie(
		$cookie_name,
		'1',
		array(
			'expires'  => time() + ( 12 * HOUR_IN_SECONDS ),
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}
add_action( 'template_redirect', 'shongshoy_premium_track_post_view', 20 );

// Keep the homepage SEO H1 used by the current site.
add_action( 'colormag_action_header', function() {
    if ( is_front_page() && ! is_paged() ) {
        echo '<h1 class="screen-reader-text">' . esc_html( get_bloginfo( 'name' ) . ' - ' . get_bloginfo( 'description' ) ) . '</h1>';
    }
}, 1 );

remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );
/* Keep asset version query strings so theme updates bust browser caches properly. */

/* Font Awesome v6 is enqueued by the ColorMag/Customind loader. */

add_action( 'wp_enqueue_scripts', function() {
    if ( is_admin() ) {
        return;
    }

    $path = get_template_directory() . '/assets/js/shongshoy-theme-fixes.js';
    if ( is_readable( $path ) ) {
        wp_enqueue_script(
            'shongshoy-theme-fixes',
            get_template_directory_uri() . '/assets/js/shongshoy-theme-fixes.js',
            array(),
            filemtime( $path ),
            array( 'in_footer' => true, 'strategy' => 'defer' )
        );
    }
}, 220 );

add_filter( 'colormag_header_title_tag', function() { return 'h2'; } );

/**
 * Enable the optional PWA integration only when both public files exist.
 */
function shongshoy_premium_pwa_enabled() {
	$available = is_readable( ABSPATH . 'manifest.json' ) && is_readable( ABSPATH . 'sw.js' );
	return (bool) apply_filters( 'shongshoy_premium_pwa_enabled', $available );
}

add_action( 'wp_head', function() {
	if ( ! shongshoy_premium_pwa_enabled() ) {
		return;
	}
	echo '<link rel="manifest" href="' . esc_url( home_url( '/manifest.json' ) ) . '">' . "\n";
	echo '<meta name="theme-color" content="#D5E0EB">' . "\n";
} );
add_action( 'wp_footer', function() {
	if ( ! shongshoy_premium_pwa_enabled() ) {
		return;
	}
	$service_worker_url = home_url( '/sw.js' );
    ?>
    <script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function() {
            navigator.serviceWorker.register(<?php echo wp_json_encode( esc_url_raw( $service_worker_url ) ); ?>).catch(function(error) {
                if (window.console) console.error('Service Worker Registration Failed:', error);
            });
        });
    }
    </script>
    <?php
} );

// Admin styling preserved.
add_action( 'admin_enqueue_scripts', function() {
    $path = get_template_directory() . '/admin-style.css';
    if ( is_readable( $path ) ) {
        wp_enqueue_style( 'ss-admin-custom-style', get_template_directory_uri() . '/admin-style.css', array(), filemtime( $path ) );
    }
} );

// Legacy child-theme utilities retained without duplicating the footer hook.
add_action( 'widgets_init', function() {
    if ( class_exists( 'WP_Widget_Meta' ) ) unregister_widget( 'WP_Widget_Meta' );
}, 20 );
add_filter( 'sidebars_widgets', function( $sidebars ) {
    if ( ! is_array( $sidebars ) ) return $sidebars;
    foreach ( $sidebars as $sidebar_id => $widgets ) {
        if ( ! is_array( $widgets ) ) continue;
        $sidebars[$sidebar_id] = array_values( array_filter( $widgets, function( $widget ) {
            return 0 !== strpos( $widget, 'meta-' );
        } ) );
    }
    return $sidebars;
} );

if ( ! function_exists( 'asif_all_posts_list_shortcode' ) ) {
    function asif_all_posts_bool_attr( $value, $default = true ) {
        if ( '' === $value || null === $value ) {
            return (bool) $default;
        }
        return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on', 'show' ), true );
    }

    function asif_all_posts_reading_time( $post_id ) {
        $content = get_post_field( 'post_content', $post_id );
        $content = wp_strip_all_tags( strip_shortcodes( (string) $content ) );
        $words   = str_word_count( $content );
        if ( function_exists( 'mb_strlen' ) ) {
            $words = max( $words, (int) ceil( mb_strlen( preg_replace( '/\s+/u', '', $content ), 'UTF-8' ) / 6 ) );
        }
        $minutes = max( 1, (int) ceil( $words / 200 ) );
        return sprintf( _n( '%s min read', '%s min read', $minutes, 'shongshoy' ), number_format_i18n( $minutes ) );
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
            'post_type'           => 'post',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
            'suppress_filters'    => false,
        );
        if ( '' !== $atts['category'] ) {
            $args['category_name'] = sanitize_title( $atts['category'] );
        }
        $posts = get_posts( $args );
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

        $output = '<ul class="all-posts-list ss-all-posts-list">';
        foreach ( $posts as $post ) {
            $meta = array();
            if ( $show_author ) {
                $meta[] = '<span class="ss-all-posts-list__author">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . '</span>';
            }
            if ( $show_date ) {
                $meta[] = '<time class="ss-all-posts-list__date" datetime="' . esc_attr( get_the_date( DATE_W3C, $post ) ) . '">' . esc_html( get_the_date( '', $post ) ) . '</time>';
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
                $excerpt = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), $excerpt_words );
                $output .= '<p class="ss-all-posts-list__excerpt">' . esc_html( wp_trim_words( $excerpt, $excerpt_words ) ) . '</p>';
            }
            $output .= '</li>';
        }
        return $output . '</ul>';
    }
    add_shortcode( 'all_posts_list', 'asif_all_posts_list_shortcode' );
}
