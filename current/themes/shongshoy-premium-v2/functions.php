<?php
/** Shongshoy publishing theme. */
defined( 'ABSPATH' ) || exit;

define( 'SHONGSHOY_EDITION_VERSION', '2.3.9' );
require __DIR__ . '/inc/continuity.php';
require __DIR__ . '/inc/reader.php';
require __DIR__ . '/inc/site.php';
require __DIR__ . '/inc/header-banner.php';
require __DIR__ . '/inc/reading-cards.php';

function shongshoy_setup() {
	global $content_width;
	$content_width = 820;
	load_theme_textdomain( 'shongshoy-premium', get_template_directory() . '/languages' );
	foreach ( array( 'title-tag', 'post-thumbnails', 'automatic-feed-links', 'responsive-embeds', 'align-wide', 'wp-block-styles', 'customize-selective-refresh-widgets', 'editor-styles' ) as $feature ) {
		add_theme_support( $feature );
	}
	add_editor_style( array( 'assets/type.css', 'assets/editor.css' ) );
	add_theme_support( 'custom-logo', array( 'width' => 600, 'height' => 188, 'flex-width' => true, 'flex-height' => true ) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'script', 'style', 'navigation-widgets' ) );
	register_nav_menus( array(
		'primary'        => __( 'Main navigation', 'shongshoy-premium' ),
		'menu-secondary' => __( 'Utility links', 'shongshoy-premium' ),
		'footer'         => __( 'Footer links', 'shongshoy-premium' ),
	) );
}
add_action( 'after_setup_theme', 'shongshoy_setup' );

function shongshoy_areas() {
	return array(
		'shongshoy_right_sidebar' => __( 'Reading sidebar', 'shongshoy-premium' ),
		'shongshoy_left_sidebar' => __( 'Left sidebar', 'shongshoy-premium' ),
		'shongshoy_advertisement_above_the_footer_sidebar' => __( 'Before footer', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_one_upper' => __( 'Upper footer 1', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_two_upper' => __( 'Upper footer 2', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_three_upper' => __( 'Upper footer 3', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_one' => __( 'Footer 1', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_two' => __( 'Footer 2', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_three' => __( 'Footer 3', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_four' => __( 'Footer 4', 'shongshoy-premium' ),
		'shongshoy_footer_sidebar_full_width' => __( 'Footer full width', 'shongshoy-premium' ),
	);
}

add_action( 'widgets_init', static function () {
	foreach ( shongshoy_areas() as $id => $label ) {
		register_sidebar( array(
			'id' => $id, 'name' => $label,
			'before_widget' => '<section id="%1$s" class="widget %2$s">', 'after_widget' => '</section>',
			'before_title' => '<h2 class="sj-heading">', 'after_title' => '</h2>',
		) );
	}
} );

function shongshoy_area( $id ) {
	return apply_filters( 'shongshoy_widget_area', $id );
}

add_action( 'wp_enqueue_scripts', static function () {
	wp_enqueue_style( 'shongshoy-type', get_parent_theme_file_uri( 'assets/type.css' ), array(), SHONGSHOY_EDITION_VERSION );
	wp_enqueue_style( 'shongshoy-edition', get_parent_theme_file_uri( 'style.css' ), array( 'shongshoy-type' ), SHONGSHOY_EDITION_VERSION );
	wp_enqueue_script( 'shongshoy-edition', get_parent_theme_file_uri( 'assets/edition.js' ), array(), SHONGSHOY_EDITION_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
    foreach ( array( 'day' => 'html:root', 'night' => 'html:root.ss-dark-mode' ) as $mode => $selector ) {
        $color = sanitize_hex_color( get_theme_mod( 'sj_article_link_' . $mode, '' ) );
        if ( $color ) {
            wp_add_inline_style( 'shongshoy-edition', $selector . ( 'day' === $mode ? ':not(.ss-dark-mode)' : '' ) . '{--sj-article-link:' . $color . '}' );
        }
    }
	$accent = sanitize_hex_color( get_theme_mod( 'shongshoy_link_color', '' ) );
	if ( $accent ) {
		wp_add_inline_style( 'shongshoy-edition', ':root:not(.ss-dark-mode){--sj-blue:' . $accent . '}' );
	}
} );

add_action( 'customize_register', static function ( $manager ) {
	$manager->add_section( 'shongshoy_layout', array( 'title' => __( 'Reading and layout', 'shongshoy-premium' ) ) );
	$manager->add_setting( 'shongshoy_link_color', array( 'default' => '#155e86', 'sanitize_callback' => 'sanitize_hex_color' ) );
	$manager->add_control( new WP_Customize_Color_Control( $manager, 'shongshoy_link_color', array(
		'label' => __( 'Link color', 'shongshoy-premium' ), 'section' => 'shongshoy_layout',
	) ) );
    foreach ( array(
        'day'   => array( '#0877ac', __( 'Article links', 'shongshoy-premium' ) ),
        'night' => array( '#7ad9f2', __( 'Article links in dark mode', 'shongshoy-premium' ) ),
    ) as $mode => $spec ) {
        $key = 'sj_article_link_' . $mode;
        $manager->add_setting( $key, array( 'default' => $spec[0], 'sanitize_callback' => 'sanitize_hex_color' ) );
        $manager->add_control( new WP_Customize_Color_Control( $manager, $key, array(
            'label' => $spec[1], 'section' => 'shongshoy_layout',
        ) ) );
    }
	foreach ( array(
		'shongshoy_show_cover' => __( 'Show featured images on articles', 'shongshoy-premium' ),
		'shongshoy_show_rail' => __( 'Show the reading sidebar', 'shongshoy-premium' ),
		'shongshoy_show_lead' => __( 'Highlight the first five posts', 'shongshoy-premium' ),
	) as $key => $label ) {
		$manager->add_setting( $key, array( 'default' => true, 'sanitize_callback' => 'wp_validate_boolean' ) );
		$manager->add_control( $key, array( 'section' => 'shongshoy_layout', 'type' => 'checkbox', 'label' => $label ) );
	}
} );

function shongshoy_icon( $name ) {
	$paths = array(
		'bookmark' => 'M6 3H18V21L12 17L6 21Z',
		'home' => 'M2 11L12 3L22 11M5 9V21H10V14H14V21H19V9',
		'sun' => 'M17 12a5 5 0 1 1-10 0a5 5 0 1 1 10 0M12 1V3M12 21V23M1 12H3M21 12H23M4 4L5.5 5.5M18.5 18.5L20 20M4 20L5.5 18.5M18.5 5.5L20 4',
		'next' => 'M5 12H19M13 6L19 12L13 18',
		'prev' => 'M19 12H5M11 6L5 12L11 18',
		'pause' => 'M9 5V19M15 5V19',
		'play' => 'M7 4L20 12L7 20Z',
		'clock' => 'M22 12a10 10 0 1 1-20 0a10 10 0 1 1 20 0M12 6V12L16 14',
		'list' => 'M9 6H21M9 12H21M9 18H21M3 6H4M3 12H4M3 18H4',
		'font' => 'M3 18L9 4L15 18M5 14H13M16 9H22M19 9V18',
		'chevron' => 'M6 9L12 15L18 9',
		'book' => 'M2 5Q7 3 12 7Q17 3 22 5V20Q17 18 12 21Q7 18 2 20ZM12 7V21M5 9L9 10.5M19 9L15 10.5',
		'search' => 'M17 10a7 7 0 1 1-14 0a7 7 0 1 1 14 0ZM15 15L21 21',
		'dark' => 'M20.5 14A9 9 0 0 1 10 3.5A9 9 0 1 0 20.5 14Z',
		'menu' => 'M3 5H21M3 12H21M3 19H15',
		'install' => 'M12 2V15M7 10L12 15L17 10M3 15V21H21V15',
		'close' => 'M5 5L19 19M19 5L5 19',
		'up' => 'M5 12L12 5L19 12M12 5V21',
	);
	if ( isset( $paths[ $name ] ) ) {
		printf( '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="%s"/></svg>', esc_attr( $paths[ $name ] ) );
	}
}

function shongshoy_title() {
	return get_the_title() ?: get_the_date();
}

function shongshoy_byline() {
	?>
	<div class="sj-meta">
		<a rel="author" href="<?php echo esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ); ?>"><?php echo esc_html( apply_filters( 'shongshoy_author_name', get_the_author(), get_the_author_meta( 'ID' ) ) ); ?></a>
        <?php if ( is_singular( array( 'post', 'opinion' ) ) && function_exists( 'ss_ed_time' ) ) : ?>
            <span class="ss-ed-genre"><?php echo esc_html( ss_ed_text( get_post_type() ) ); ?></span>
            <?php echo ss_ed_time( get_post() ); ?>
        <?php else : ?>
		<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( shongshoy_local_number( get_the_date() ) ); ?></time>
        <?php endif; ?>
		<?php if ( is_singular() ) shongshoy_duration(); ?>
	</div>
	<?php
}

function shongshoy_topic() {
	$terms = get_the_category();
	if ( $terms ) {
		printf( '<a class="sj-topic" data-tone="%s" href="%s">%s</a>', esc_attr( shongshoy_tone( $terms[0]->slug ) ), esc_url( get_category_link( $terms[0] ) ), esc_html( $terms[0]->name ) );
	}
}

function shongshoy_nav_fallback() {
	echo '<ul class="sj-menu">';
	wp_list_pages( array( 'title_li' => '', 'depth' => 1, 'number' => 7 ) );
	echo '</ul>';
}
