<?php
/** Responsive artwork for the existing header logo position. */
defined( 'ABSPATH' ) || exit;

function shongshoy_header_banner_defaults() {
	$base = 'https://assets.shongshoy.com/2027/01/Shongshoy-';
	return array(
		'desktop' => $base . '1920x480.webp',
		'tablet'  => $base . '1920x640.webp',
		'mobile'  => $base . '1200x376.webp',
	);
}

function shongshoy_banner_url( $url ) {
	if ( ! is_string( $url ) || ! preg_match( '~^https://[^/]+/~i', trim( $url ) ) ) {
		return '';
	}
	return esc_url_raw( trim( $url ), array( 'https' ) );
}

add_action( 'customize_register', static function ( $manager ) {
	$section = 'sj_header_banner';
	$manager->add_section( $section, array(
		'title'       => __( 'Header logo images', 'shongshoy-premium' ),
		'description' => __( 'These images replace the original Shongshoy wordmark inside its existing link. A different logo selected in Site Identity takes precedence.', 'shongshoy-premium' ),
		'priority'    => 31,
	) );
	$manager->add_setting( 'sj_responsive_wordmark', array( 'default' => true, 'sanitize_callback' => 'wp_validate_boolean' ) );
	$manager->add_control( 'sj_responsive_wordmark', array(
		'section' => $section, 'type' => 'checkbox', 'label' => __( 'Use responsive images in the logo position', 'shongshoy-premium' ),
	) );
	$labels = array(
		'desktop' => __( 'Desktop image URL (1920 × 480)', 'shongshoy-premium' ),
		'tablet'  => __( 'Tablet image URL (1920 × 640)', 'shongshoy-premium' ),
		'mobile'  => __( 'Mobile image URL (1200 × 376)', 'shongshoy-premium' ),
	);
	foreach ( shongshoy_header_banner_defaults() as $key => $url ) {
		$id = 'sj_banner_' . $key;
		$manager->add_setting( $id, array( 'default' => $url, 'sanitize_callback' => 'shongshoy_banner_url' ) );
		$manager->add_control( $id, array(
			'section' => $section, 'type' => 'url', 'label' => $labels[ $key ],
			'description' => __( 'Use an HTTPS image. Clear to restore the default artwork.', 'shongshoy-premium' ),
		) );
	}
} );

// Run after Language Core and the theme have resolved the actual logo and language link.
// Limit replacement to the legacy wordmarks, including their resized media derivatives.
add_filter( 'get_custom_logo', static function ( $html ) {
	if ( ! $html || ! get_theme_mod( 'sj_responsive_wordmark', true ) || is_feed() || is_embed() ) {
		return $html;
	}
	$tag = new WP_HTML_Tag_Processor( $html );
	if ( ! $tag->next_tag( 'IMG' ) || ! $tag->has_class( 'custom-logo' ) ) {
		return $html;
	}
	$src = (string) $tag->get_attribute( 'src' );
	$path = (string) wp_parse_url( $src, PHP_URL_PATH );
	if ( ! preg_match( '~/2026/09/shongshoy-header-(bn|en)-1200x375-1(?:-[0-9]+x[0-9]+)?\.webp$~iD', $path ) ) {
		return $html;
	}
	$urls = shongshoy_header_banner_defaults();
	foreach ( $urls as $key => $default ) {
		$url = shongshoy_banner_url( get_theme_mod( 'sj_banner_' . $key, $default ) );
		$urls[ $key ] = $url ?: $default;
	}
	$alt = get_bloginfo( 'name' ) ?: (string) $tag->get_attribute( 'alt' );
	$picture = sprintf(
		'<picture class="sj-wordmark"><source media="(max-width: 700px)" width="1200" height="376" srcset="%s"><source media="(max-width: 1020px)" width="1920" height="640" srcset="%s"><img class="custom-logo skip-lazy" src="%s" width="1920" height="480" alt="%s" decoding="async" loading="eager" data-no-lazy="1"></picture>',
		esc_url( $urls['mobile'] ), esc_url( $urls['tablet'] ), esc_url( $urls['desktop'] ), esc_attr( $alt )
	);
	// Retain the localized home link, aria-current and Customizer attributes.
	return preg_replace_callback( '/<img\b[^>]*>/i', static fn() => $picture, $html, 1 ) ?? $html;
}, 110 );
