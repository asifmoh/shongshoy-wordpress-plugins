<?php
/** Independent, responsive header artwork. The site logo and application icons stay separate. */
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
		'title'    => __( 'Header banner', 'shongshoy-premium' ),
		'priority' => 31,
	) );
	$checks = array(
		'enabled'   => __( 'Show the header banner', 'shongshoy-premium' ),
		'home_only' => __( 'Show only on homepages', 'shongshoy-premium' ),
	);
	foreach ( $checks as $key => $label ) {
		$id = 'sj_banner_' . $key;
		$manager->add_setting( $id, array( 'default' => 'enabled' === $key, 'sanitize_callback' => 'wp_validate_boolean' ) );
		$manager->add_control( $id, array( 'section' => $section, 'type' => 'checkbox', 'label' => $label ) );
	}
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

function shongshoy_has_header_banner() {
	if ( ! get_theme_mod( 'sj_banner_enabled', true ) || is_embed() || is_feed() ) {
		return false;
	}
	return ! get_theme_mod( 'sj_banner_home_only', false ) || ( ! is_paged() && ( is_front_page() || is_home() ) );
}

/** Only one resource is selected by the browser. The logo link already names the site. */
function shongshoy_header_banner() {
	$urls = shongshoy_header_banner_defaults();
	foreach ( $urls as $key => $default ) {
		$url = shongshoy_banner_url( get_theme_mod( 'sj_banner_' . $key, $default ) );
		$urls[ $key ] = $url ?: $default;
	}
	?>
	<div class="sj-banner" aria-hidden="true">
		<picture>
			<source media="(max-width: 700px)" width="1200" height="376" srcset="<?php echo esc_url( $urls['mobile'] ); ?>">
			<source media="(max-width: 1020px)" width="1920" height="640" srcset="<?php echo esc_url( $urls['tablet'] ); ?>">
			<img src="<?php echo esc_url( $urls['desktop'] ); ?>" width="1920" height="480" alt="" loading="eager" decoding="async" fetchpriority="high" class="skip-lazy" data-no-lazy="1">
		</picture>
	</div>
	<?php
}

// Language Core's introductory home template has wp_body_open but no theme masthead.
add_action( 'wp_body_open', static function () {
	if ( wp_style_is( 'slc-intro', 'enqueued' ) && shongshoy_has_header_banner() ) {
		shongshoy_header_banner();
	}
}, 15 );
