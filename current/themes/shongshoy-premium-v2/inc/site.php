<?php
/** Site integrations kept outside the portable presentation layer. */
defined( 'ABSPATH' ) || exit;
add_action( 'customize_register', static function ( $manager ) {
	$manager->add_panel( 'shongshoy_premium_panel', array( 'title' => __( 'Shongshoy settings', 'shongshoy-premium' ) ) );
}, 5 );

require __DIR__ . '/shongshoy-polylang.php';
require __DIR__ . '/layout.php';
foreach ( array( 'inc-author-profile', 'inc-auth-pages', 'inc-home-image-cache', 'homepage-builder-bootstrap', 'list', 'inc-pwa', 'inc-pwa-feed' ) as $shongshoy_module ) {
	require __DIR__ . '/shongshoy/' . $shongshoy_module . '.php';
}
unset( $shongshoy_module );
add_filter( 'shongshoy_widget_area', 'shongshoy_premium_polylang_sidebar_id' );
add_filter( 'shongshoy_author_name', static fn( $name, $id ) => ss_theme_author_name( $id ) ?: $name, 10, 2 );
require __DIR__ . '/typography.php';

function shongshoy_premium_sanitize_width_list( $raw ) {
	return implode( ',', array_slice( array_unique( array_map( 'absint', explode( ',', (string) $raw ) ) ), 0, 6 ) );
}

add_filter( 'get_custom_logo', static function ( $markup ) {
	$external = esc_url( get_theme_mod( 'shongshoy_premium_external_logo_url', '' ), array( 'https', 'http' ) );
	if ( ! $external ) {
		return $markup;
	}
	return sprintf( '<a class="custom-logo-link" rel="home" href="%s"><img class="custom-logo" decoding="async" alt="%s" src="%s"></a>',
		esc_url( shongshoy_premium_polylang_home_url() ), esc_attr( get_bloginfo( 'name' ) ), $external );
} );

add_action( 'customize_register', static function ( $manager ) {
	$manager->add_setting( 'shongshoy_premium_external_logo_url', array( 'sanitize_callback' => 'esc_url_raw' ) );
	$manager->add_control( 'shongshoy_premium_external_logo_url', array( 'section' => 'title_tagline', 'type' => 'url', 'label' => __( 'External logo URL', 'shongshoy-premium' ) ) );
	foreach ( array(
		'site_width' => __( 'Maximum site width (px)', 'shongshoy-premium' ),
		'logo_width_desktop' => __( 'Desktop logo width (px)', 'shongshoy-premium' ),
		'logo_width_tablet' => __( 'Tablet logo width (px)', 'shongshoy-premium' ),
		'slider_title_desktop' => __( 'Desktop slider heading (px)', 'shongshoy-premium' ),
		'slider_title_mobile' => __( 'Mobile slider heading (px)', 'shongshoy-premium' ),
		'logo_width_mobile' => __( 'Mobile logo width (px)', 'shongshoy-premium' ),
		'nav_font_size' => __( 'Menu font size (px)', 'shongshoy-premium' ),
	) as $key => $label ) {
		$id = 'shongshoy_premium_' . $key;
		$manager->add_setting( $id, array( 'sanitize_callback' => 'absint' ) );
		$manager->add_control( $id, array( 'section' => 'shongshoy_layout', 'type' => 'number', 'label' => $label ) );
	}
}, 18 );

add_action( 'wp_enqueue_scripts', static function () {
	$rules = '';
	foreach ( array(
		'site_width' => array( 960, 1800, ':root{--sj-max:%dpx}' ),
		'logo_width_desktop' => array( 48, 700, ':root{--sj-logo:%dpx}' ),
		'logo_width_tablet' => array( 48, 500, ':root{--sj-tablet-logo:%dpx}' ),
		'slider_title_desktop' => array( 18, 52, ':root{--sj-slider:%dpx}' ),
		'slider_title_mobile' => array( 16, 34, ':root{--sj-slide-mobile:%dpx}' ),
		'logo_width_mobile' => array( 40, 350, '@media(max-width:700px){:root{--sj-mobile-logo:%dpx}}' ),
		'nav_font_size' => array( 14, 26, '.sj-menu>li>a{font-size:%dpx}' ),
	) as $key => list( $low, $high, $rule ) ) {
		$size = absint( get_theme_mod( 'shongshoy_premium_' . $key, 0 ) );
		if ( $size ) $rules .= sprintf( $rule, min( $high, max( $low, $size ) ) );
	}
	if ( $rules ) wp_add_inline_style( 'shongshoy-edition', $rules );
}, 23 );

add_filter( 'get_the_archive_description', static function ( $description ) {
	if ( is_author() ) {
		$bio = ss_theme_author_bio( get_queried_object_id() );
		return $bio ? wpautop( wp_kses_post( $bio ) ) : $description;
	}
	return $description;
} );

