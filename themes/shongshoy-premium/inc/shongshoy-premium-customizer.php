<?php
/**
 * Shongshoy Premium design controls.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

add_action( 'customize_register', 'shongshoy_premium_customize_register', 30 );
add_action( 'wp_enqueue_scripts', 'shongshoy_premium_output_customizer_assets', 99 );
add_action( 'wp_enqueue_scripts', 'shongshoy_premium_performance_asset_cleanup', 120 );
add_action( 'wp_footer', 'shongshoy_premium_output_footer_accessibility_fixes', 40 );
add_filter( 'body_class', 'shongshoy_premium_body_classes' );
add_filter( 'get_custom_logo', 'shongshoy_premium_filter_custom_logo' );

function shongshoy_premium_customize_register( $wp_customize ) {
	$wp_customize->add_panel(
		'shongshoy_premium_panel',
		array(
			'title'       => __( 'Shongshoy Premium', 'shongshoy' ),
			'description' => __( 'Site-specific premium layout, header, homepage and mobile controls.', 'shongshoy' ),
			'priority'    => 5,
		)
	);

	$sections = array(
		'shongshoy_premium_layout'   => array(
			'title'       => __( 'Layout Widths', 'shongshoy' ),
			'description' => __( 'Control full site width, content gutters and design presets.', 'shongshoy' ),
		),
		'shongshoy_premium_header'   => array(
			'title'       => __( 'Header & Logo', 'shongshoy' ),
			'description' => __( 'Classic header logo, external logo URL and navigation sizing.', 'shongshoy' ),
		),
		'shongshoy_premium_home'     => array(
			'title'       => __( 'Homepage Slider', 'shongshoy' ),
			'description' => __( 'Control slider spacing, typography, width balance and image overlay.', 'shongshoy' ),
		),
		'shongshoy_premium_sidebar'  => array(
			'title'       => __( 'Right Sidebar', 'shongshoy' ),
			'description' => __( 'Control homepage content/sidebar width, sticky behavior and widget spacing.', 'shongshoy' ),
		),
		'shongshoy_premium_cards'    => array(
			'title'       => __( 'Cards & Sections', 'shongshoy' ),
			'description' => __( 'Adjust homepage section cards, radius, padding and vertical rhythm.', 'shongshoy' ),
		),
		'shongshoy_premium_mobile'   => array(
			'title'       => __( 'Mobile Polish', 'shongshoy' ),
			'description' => __( 'Mobile-specific logo, header, slider and app-style navigation controls.', 'shongshoy' ),
		),
		'shongshoy_premium_performance' => array(
			'title'       => __( 'Performance', 'shongshoy' ),
			'description' => __( 'Reduce homepage assets and build lightweight local copies of external article images.', 'shongshoy' ),
		),
	);

	foreach ( $sections as $id => $args ) {
		$wp_customize->add_section(
			$id,
			array(
				'title'       => $args['title'],
				'description' => $args['description'],
				'panel'       => 'shongshoy_premium_panel',
			)
		);
	}

	$wp_customize->add_setting(
		'shongshoy_premium_design_preset',
		array(
			'default'           => 'default',
			'sanitize_callback' => 'shongshoy_premium_sanitize_preset',
			'transport'         => 'refresh',
		)
	);

	$wp_customize->add_control(
		'shongshoy_premium_design_preset',
		array(
			'type'        => 'select',
			'label'       => __( 'Design preset', 'shongshoy' ),
			'description' => __( 'Quickly applies a stable layout baseline. Individual controls below can override it.', 'shongshoy' ),
			'section'     => 'shongshoy_premium_layout',
			'choices'     => array(
				'default'      => __( 'Theme default', 'shongshoy' ),
				'compact'      => __( 'Compact', 'shongshoy' ),
				'balanced'     => __( 'Balanced', 'shongshoy' ),
				'magazine'     => __( 'Magazine', 'shongshoy' ),
				'mobile_first' => __( 'Mobile First', 'shongshoy' ),
			),
		)
	);

	$add_number = function ( $id, $label, $section, $min, $max, $step = 1, $description = '' ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => '',
				'sanitize_callback' => 'shongshoy_premium_sanitize_number_or_blank',
				'transport'         => 'refresh',
			)
		);

		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'number',
				'label'       => $label,
				'description' => $description ? $description : __( 'Leave blank to use the preset/theme default. Use 0 when you want no space.', 'shongshoy' ),
				'section'     => $section,
				'input_attrs' => array(
					'min'  => $min,
					'max'  => $max,
					'step' => $step,
				),
			)
		);
	};

	$add_checkbox = function ( $id, $label, $section, $description = '', $default = false ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'shongshoy_premium_sanitize_checkbox',
				'transport'         => 'refresh',
			)
		);

		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'checkbox',
				'label'       => $label,
				'description' => $description,
				'section'     => $section,
			)
		);
	};

	$add_number( 'shongshoy_premium_site_width', __( 'Site max width (px)', 'shongshoy' ), 'shongshoy_premium_layout', 0, 1800, 10 );
	$add_number( 'shongshoy_premium_container_gutter', __( 'Container side space (px)', 'shongshoy' ), 'shongshoy_premium_layout', 0, 40, 1 );

	$wp_customize->add_setting(
		'shongshoy_premium_external_logo_url',
		array(
			'default'           => '',
			'sanitize_callback' => 'esc_url_raw',
			'transport'         => 'refresh',
		)
	);

	$wp_customize->add_control(
		'shongshoy_premium_external_logo_url',
		array(
			'type'        => 'url',
			'label'       => __( 'External logo image URL', 'shongshoy' ),
			'description' => __( 'Paste an image URL to use it as the site logo. Leave blank to use the WordPress logo from Site Identity.', 'shongshoy' ),
			'section'     => 'shongshoy_premium_header',
			'input_attrs' => array(
				'placeholder' => 'https://example.com/logo.png',
			),
		)
	);

	$add_number( 'shongshoy_premium_logo_width_desktop', __( 'Logo width - desktop (px)', 'shongshoy' ), 'shongshoy_premium_header', 0, 700, 5 );
	$add_number( 'shongshoy_premium_header_padding_desktop', __( 'Header vertical space - desktop (px)', 'shongshoy' ), 'shongshoy_premium_header', 0, 80, 1 );
	$add_number( 'shongshoy_premium_nav_height', __( 'Menu bar height (px)', 'shongshoy' ), 'shongshoy_premium_header', 0, 80, 1 );
	$add_number( 'shongshoy_premium_nav_font_size', __( 'Menu font size (px)', 'shongshoy' ), 'shongshoy_premium_header', 0, 24, 1 );
	$add_number( 'shongshoy_premium_nav_item_gap', __( 'Menu item side space (px)', 'shongshoy' ), 'shongshoy_premium_header', 0, 32, 1 );

	$add_number( 'shongshoy_premium_home_top_gap', __( 'Menu to slider space (px)', 'shongshoy' ), 'shongshoy_premium_home', 0, 80, 1 );
	$add_number( 'shongshoy_premium_slider_bottom_gap', __( 'Slider to next section space (px)', 'shongshoy' ), 'shongshoy_premium_home', 0, 80, 1 );
	$add_number( 'shongshoy_premium_slider_share', __( 'Slider width share (%)', 'shongshoy' ), 'shongshoy_premium_home', 0, 85, 1, __( 'Controls the large slider width. The beside boxes use the remaining share. Leave blank for preset/theme default.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_beside_share', __( 'Beside boxes width share (%)', 'shongshoy' ), 'shongshoy_premium_home', 0, 50, 1, __( 'Controls the right highlight boxes width. If slider width share is set, that value takes priority.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_top_grid_gap', __( 'Slider and beside boxes gap (px)', 'shongshoy' ), 'shongshoy_premium_home', 0, 40, 1 );
	$add_number( 'shongshoy_premium_slider_overlay', __( 'Slider dark overlay (%)', 'shongshoy' ), 'shongshoy_premium_home', 0, 90, 1, __( 'Higher values make text more readable. 0 removes the overlay.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_slider_brightness', __( 'Slider image brightness (%)', 'shongshoy' ), 'shongshoy_premium_home', 0, 140, 1, __( '100 is normal brightness. Leave blank for preset/theme default.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_slider_title_desktop', __( 'Slider title size - desktop (px)', 'shongshoy' ), 'shongshoy_premium_home', 0, 52, 1 );
	$add_number( 'shongshoy_premium_slider_title_mobile', __( 'Slider title size - mobile (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 34, 1 );
	$add_number( 'shongshoy_premium_slider_text_bottom', __( 'Slider text bottom space (px)', 'shongshoy' ), 'shongshoy_premium_home', 0, 80, 1 );
	$add_number( 'shongshoy_premium_mobile_slider_text_bottom', __( 'Mobile slider text bottom space (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 70, 1 );

	$add_number( 'shongshoy_premium_sidebar_width', __( 'Right sidebar width (%)', 'shongshoy' ), 'shongshoy_premium_sidebar', 0, 45, 1, __( 'Desktop only. Main content uses the remaining width.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_content_sidebar_gap', __( 'Content and sidebar gap (px)', 'shongshoy' ), 'shongshoy_premium_sidebar', 0, 60, 1 );
	$add_number( 'shongshoy_premium_sidebar_widget_padding', __( 'Sidebar widget padding (px)', 'shongshoy' ), 'shongshoy_premium_sidebar', 0, 40, 1 );
	$add_number( 'shongshoy_premium_sidebar_widget_gap', __( 'Sidebar widget gap (px)', 'shongshoy' ), 'shongshoy_premium_sidebar', 0, 50, 1 );
	$add_checkbox( 'shongshoy_premium_sidebar_sticky', __( 'Sticky right sidebar', 'shongshoy' ), 'shongshoy_premium_sidebar', __( 'Keeps the homepage right sidebar visible while scrolling on desktop.', 'shongshoy' ) );
	$add_number( 'shongshoy_premium_sidebar_sticky_top', __( 'Sticky sidebar top offset (px)', 'shongshoy' ), 'shongshoy_premium_sidebar', 0, 160, 1 );

	$add_number( 'shongshoy_premium_card_radius', __( 'Card corner radius (px)', 'shongshoy' ), 'shongshoy_premium_cards', 0, 32, 1 );
	$add_number( 'shongshoy_premium_section_padding_desktop', __( 'Homepage section padding - desktop (px)', 'shongshoy' ), 'shongshoy_premium_cards', 0, 44, 1 );
	$add_number( 'shongshoy_premium_section_gap_desktop', __( 'Homepage section gap - desktop (px)', 'shongshoy' ), 'shongshoy_premium_cards', 0, 60, 1 );

	$wp_customize->add_setting(
		'shongshoy_premium_mobile_nav_style',
		array(
			'default'           => 'classic',
			'sanitize_callback' => 'shongshoy_premium_sanitize_mobile_nav_style',
			'transport'         => 'refresh',
		)
	);

	$wp_customize->add_control(
		'shongshoy_premium_mobile_nav_style',
		array(
			'type'        => 'select',
			'label'       => __( 'Mobile navigation style', 'shongshoy' ),
			'description' => __( 'Try app-like menu styles and choose the one that fits the site best.', 'shongshoy' ),
			'section'     => 'shongshoy_premium_mobile',
			'choices'     => array(
				'classic'       => __( 'Classic dropdown', 'shongshoy' ),
				'compact_sheet' => __( 'Compact top sheet', 'shongshoy' ),
				'bottom_drawer' => __( 'Bottom app drawer', 'shongshoy' ),
				'side_drawer'   => __( 'Side drawer', 'shongshoy' ),
				'fullscreen'    => __( 'Full screen menu', 'shongshoy' ),
			),
		)
	);

	$add_number( 'shongshoy_premium_logo_width_tablet', __( 'Logo width - tablet (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 500, 5 );
	$add_number( 'shongshoy_premium_logo_width_mobile', __( 'Logo width - mobile (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 420, 5 );
	$add_number( 'shongshoy_premium_header_padding_mobile', __( 'Header vertical space - mobile (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 60, 1 );
	$add_number( 'shongshoy_premium_section_padding_mobile', __( 'Homepage section padding - mobile (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 32, 1 );
	$add_number( 'shongshoy_premium_section_gap_mobile', __( 'Homepage section gap - mobile (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 40, 1 );
	$add_number( 'shongshoy_premium_mobile_slider_height', __( 'Mobile slider minimum height (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 520, 10 );
	$add_number( 'shongshoy_premium_mobile_nav_width', __( 'Mobile drawer width (%)', 'shongshoy' ), 'shongshoy_premium_mobile', 70, 100, 1 );
	$add_number( 'shongshoy_premium_mobile_nav_radius', __( 'Mobile drawer corner radius (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 32, 1 );
	$add_number( 'shongshoy_premium_mobile_nav_item_gap', __( 'Mobile menu item gap (px)', 'shongshoy' ), 'shongshoy_premium_mobile', 0, 18, 1 );

	$add_checkbox( 'shongshoy_premium_unload_toc_home', __( 'Unload table of contents assets on homepage', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Keeps TOC CSS/JS on articles, but removes it from the homepage where no table of contents is shown.', 'shongshoy' ), true );
	$add_checkbox( 'shongshoy_premium_unload_dark_mode_home', __( 'Unload WP Dark Mode on homepage', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Keeps the dark mode plugin available on articles, while removing its heavy homepage CSS/JS.', 'shongshoy' ), true );
	$add_checkbox( 'shongshoy_premium_unload_block_styles_home', __( 'Unload default block styles on homepage', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Use only if the homepage design looks unchanged after enabling. This reduces unused CSS.', 'shongshoy' ), true );
	$add_checkbox( 'shongshoy_premium_disable_jquery_migrate', __( 'Disable jQuery Migrate on public pages', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Optional advanced cleanup. Leave off if any old plugin script behaves strangely.', 'shongshoy' ), false );
	$add_checkbox( 'shongshoy_premium_home_mobile_lcp_highlight', __( 'Prioritize first mobile highlight image', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Helps mobile browsers discover the first visible homepage side/highlight image earlier.', 'shongshoy' ), true );
	$add_checkbox( 'shongshoy_premium_image_variants_enabled', __( 'Optimize external homepage images locally', 'shongshoy' ), 'shongshoy_premium_performance', __( 'Builds responsive WebP copies in WordPress uploads using a bounded background queue. The original external image remains the automatic fallback.', 'shongshoy' ), true );

	$wp_customize->add_setting(
		'shongshoy_premium_image_variant_widths',
		array(
			'default'           => '320,480,640,960',
			'sanitize_callback' => 'shongshoy_premium_sanitize_width_list',
			'transport'         => 'refresh',
		)
	);

	$wp_customize->add_control(
		'shongshoy_premium_image_variant_widths',
		array(
			'type'        => 'text',
			'label'       => __( 'Optimized homepage image widths', 'shongshoy' ),
			'description' => __( 'Comma-separated widths generated in the local cache. The default sizes cover small cards, highlights and the main slider.', 'shongshoy' ),
			'section'     => 'shongshoy_premium_performance',
		)
	);
}

function shongshoy_premium_sanitize_number_or_blank( $value ) {
	if ( '' === $value || null === $value ) {
		return '';
	}

	return max( 0, absint( $value ) );
}

function shongshoy_premium_sanitize_checkbox( $value ) {
	return (bool) $value;
}

function shongshoy_premium_sanitize_width_list( $value ) {
	$parts  = preg_split( '/[^0-9]+/', (string) $value );
	$widths = array();

	foreach ( $parts as $part ) {
		$width = absint( $part );
		if ( $width >= 120 && $width <= 2400 ) {
			$widths[] = $width;
		}
	}

	$widths = array_values( array_unique( $widths ) );
	sort( $widths, SORT_NUMERIC );

	return $widths ? implode( ',', $widths ) : '320,480,640,960';
}

function shongshoy_premium_sanitize_preset( $value ) {
	$allowed = array_keys( shongshoy_premium_get_design_presets() );

	return in_array( $value, $allowed, true ) ? $value : 'default';
}

function shongshoy_premium_sanitize_mobile_nav_style( $value ) {
	$allowed = array_keys( shongshoy_premium_get_mobile_nav_styles() );

	return in_array( $value, $allowed, true ) ? $value : 'classic';
}

function shongshoy_premium_get_mobile_nav_styles() {
	return array(
		'classic'       => true,
		'compact_sheet' => true,
		'bottom_drawer' => true,
		'side_drawer'   => true,
		'fullscreen'    => true,
	);
}

function shongshoy_premium_get_design_presets() {
	return array(
		'default'      => array(),
		'compact'      => array(
			'shongshoy_premium_site_width'              => 1060,
			'shongshoy_premium_container_gutter'        => 8,
			'shongshoy_premium_logo_width_desktop'      => 360,
			'shongshoy_premium_header_padding_desktop'  => 10,
			'shongshoy_premium_nav_height'              => 38,
			'shongshoy_premium_nav_font_size'           => 15,
			'shongshoy_premium_nav_item_gap'            => 12,
			'shongshoy_premium_home_top_gap'            => 8,
			'shongshoy_premium_slider_bottom_gap'       => 18,
			'shongshoy_premium_top_grid_gap'            => 14,
			'shongshoy_premium_sidebar_width'           => 30,
			'shongshoy_premium_content_sidebar_gap'     => 20,
			'shongshoy_premium_card_radius'             => 8,
			'shongshoy_premium_section_padding_desktop' => 18,
			'shongshoy_premium_section_gap_desktop'     => 18,
			'shongshoy_premium_logo_width_tablet'       => 300,
			'shongshoy_premium_logo_width_mobile'       => 230,
			'shongshoy_premium_header_padding_mobile'   => 10,
			'shongshoy_premium_section_padding_mobile'  => 12,
			'shongshoy_premium_section_gap_mobile'      => 14,
			'shongshoy_premium_mobile_slider_height'    => 300,
			'shongshoy_premium_mobile_nav_width'        => 94,
			'shongshoy_premium_mobile_nav_radius'       => 18,
			'shongshoy_premium_mobile_nav_item_gap'     => 6,
		),
		'balanced'     => array(
			'shongshoy_premium_site_width'              => 1120,
			'shongshoy_premium_container_gutter'        => 10,
			'shongshoy_premium_logo_width_desktop'      => 420,
			'shongshoy_premium_header_padding_desktop'  => 14,
			'shongshoy_premium_nav_height'              => 42,
			'shongshoy_premium_nav_font_size'           => 16,
			'shongshoy_premium_nav_item_gap'            => 14,
			'shongshoy_premium_home_top_gap'            => 10,
			'shongshoy_premium_slider_bottom_gap'       => 20,
			'shongshoy_premium_top_grid_gap'            => 16,
			'shongshoy_premium_sidebar_width'           => 31,
			'shongshoy_premium_content_sidebar_gap'     => 22,
			'shongshoy_premium_card_radius'             => 8,
			'shongshoy_premium_section_padding_desktop' => 20,
			'shongshoy_premium_section_gap_desktop'     => 22,
			'shongshoy_premium_logo_width_tablet'       => 320,
			'shongshoy_premium_logo_width_mobile'       => 250,
			'shongshoy_premium_header_padding_mobile'   => 12,
			'shongshoy_premium_section_padding_mobile'  => 14,
			'shongshoy_premium_section_gap_mobile'      => 16,
			'shongshoy_premium_mobile_slider_height'    => 320,
			'shongshoy_premium_mobile_nav_width'        => 94,
			'shongshoy_premium_mobile_nav_radius'       => 20,
			'shongshoy_premium_mobile_nav_item_gap'     => 8,
		),
		'magazine'     => array(
			'shongshoy_premium_site_width'              => 1200,
			'shongshoy_premium_container_gutter'        => 12,
			'shongshoy_premium_logo_width_desktop'      => 460,
			'shongshoy_premium_header_padding_desktop'  => 16,
			'shongshoy_premium_nav_height'              => 44,
			'shongshoy_premium_nav_font_size'           => 16,
			'shongshoy_premium_nav_item_gap'            => 16,
			'shongshoy_premium_home_top_gap'            => 12,
			'shongshoy_premium_slider_bottom_gap'       => 22,
			'shongshoy_premium_top_grid_gap'            => 18,
			'shongshoy_premium_sidebar_width'           => 32,
			'shongshoy_premium_content_sidebar_gap'     => 24,
			'shongshoy_premium_card_radius'             => 8,
			'shongshoy_premium_section_padding_desktop' => 22,
			'shongshoy_premium_section_gap_desktop'     => 24,
			'shongshoy_premium_logo_width_tablet'       => 340,
			'shongshoy_premium_logo_width_mobile'       => 260,
			'shongshoy_premium_header_padding_mobile'   => 12,
			'shongshoy_premium_section_padding_mobile'  => 14,
			'shongshoy_premium_section_gap_mobile'      => 18,
			'shongshoy_premium_mobile_slider_height'    => 330,
			'shongshoy_premium_mobile_nav_width'        => 92,
			'shongshoy_premium_mobile_nav_radius'       => 22,
			'shongshoy_premium_mobile_nav_item_gap'     => 8,
		),
		'mobile_first' => array(
			'shongshoy_premium_site_width'              => 1080,
			'shongshoy_premium_container_gutter'        => 6,
			'shongshoy_premium_logo_width_desktop'      => 380,
			'shongshoy_premium_header_padding_desktop'  => 10,
			'shongshoy_premium_nav_height'              => 40,
			'shongshoy_premium_nav_font_size'           => 15,
			'shongshoy_premium_nav_item_gap'            => 12,
			'shongshoy_premium_home_top_gap'            => 6,
			'shongshoy_premium_slider_bottom_gap'       => 18,
			'shongshoy_premium_top_grid_gap'            => 14,
			'shongshoy_premium_sidebar_width'           => 29,
			'shongshoy_premium_content_sidebar_gap'     => 18,
			'shongshoy_premium_card_radius'             => 8,
			'shongshoy_premium_section_padding_desktop' => 18,
			'shongshoy_premium_section_gap_desktop'     => 18,
			'shongshoy_premium_logo_width_tablet'       => 290,
			'shongshoy_premium_logo_width_mobile'       => 220,
			'shongshoy_premium_header_padding_mobile'   => 8,
			'shongshoy_premium_section_padding_mobile'  => 10,
			'shongshoy_premium_section_gap_mobile'      => 12,
			'shongshoy_premium_mobile_slider_height'    => 300,
			'shongshoy_premium_mobile_nav_width'        => 96,
			'shongshoy_premium_mobile_nav_radius'       => 20,
			'shongshoy_premium_mobile_nav_item_gap'     => 6,
		),
	);
}

function shongshoy_premium_get_preset_values() {
	$preset  = shongshoy_premium_sanitize_preset( get_theme_mod( 'shongshoy_premium_design_preset', 'default' ) );
	$presets = shongshoy_premium_get_design_presets();

	return isset( $presets[ $preset ] ) ? $presets[ $preset ] : array();
}

function shongshoy_premium_theme_mod_int( $key, $min, $max, $preset_values = array() ) {
	$value = get_theme_mod( $key, '' );

	if ( '' === $value || null === $value ) {
		if ( ! array_key_exists( $key, $preset_values ) ) {
			return null;
		}

		$value = $preset_values[ $key ];
	}

	$value = absint( $value );

	return max( $min, min( $max, $value ) );
}

function shongshoy_premium_body_classes( $classes ) {
	$style     = shongshoy_premium_sanitize_mobile_nav_style( get_theme_mod( 'shongshoy_premium_mobile_nav_style', 'classic' ) );
	$classes[] = 'sshp-mobile-nav-' . str_replace( '_', '-', $style );
	if ( function_exists( 'shongshoy_premium_polylang_language' ) ) {
		$lang = sanitize_html_class( shongshoy_premium_polylang_language() );
		if ( $lang ) {
			$classes[] = 'ss-lang-' . $lang;
		}
	}

	if ( get_theme_mod( 'shongshoy_premium_sidebar_sticky', false ) ) {
		$classes[] = 'sshp-sidebar-sticky';
	}

	return $classes;
}

function shongshoy_premium_output_customizer_assets() {
	$css = shongshoy_premium_get_customizer_css();

	if ( '' !== $css ) {
		wp_add_inline_style( 'colormag_style', $css );
	}

	wp_add_inline_script( 'colormag-navigation', shongshoy_premium_get_mobile_nav_script(), 'after' );
}

function shongshoy_premium_is_home_surface() {
	return ! is_admin() && ( is_front_page() || is_home() );
}

function shongshoy_premium_dequeue_style_handles( $handles ) {
	foreach ( $handles as $handle ) {
		wp_dequeue_style( $handle );
		wp_deregister_style( $handle );
	}
}

function shongshoy_premium_dequeue_script_handles( $handles ) {
	foreach ( $handles as $handle ) {
		wp_dequeue_script( $handle );
		wp_deregister_script( $handle );
	}
}

function shongshoy_premium_performance_asset_cleanup() {
	if ( is_admin() ) {
		return;
	}

	if ( shongshoy_premium_is_home_surface() && get_theme_mod( 'shongshoy_premium_unload_toc_home', true ) ) {
		shongshoy_premium_dequeue_style_handles( array( 'toc-screen', 'toc-screen-css' ) );
		shongshoy_premium_dequeue_script_handles( array( 'toc-front', 'toc-front-js' ) );
	}

	if ( shongshoy_premium_is_home_surface() && get_theme_mod( 'shongshoy_premium_unload_dark_mode_home', true ) ) {
		shongshoy_premium_dequeue_style_handles( array( 'wp-dark-mode', 'wp-dark-mode-css' ) );
		shongshoy_premium_dequeue_script_handles( array( 'wp-dark-mode', 'wp-dark-mode-js', 'wp-dark-mode-app', 'wp-dark-mode-automatic' ) );
	}

	if ( shongshoy_premium_is_home_surface() && get_theme_mod( 'shongshoy_premium_unload_block_styles_home', true ) ) {
		shongshoy_premium_dequeue_style_handles( array( 'global-styles', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles' ) );
	}

	if ( get_theme_mod( 'shongshoy_premium_disable_jquery_migrate', false ) ) {
		global $wp_scripts;
		if ( $wp_scripts instanceof WP_Scripts && isset( $wp_scripts->registered['jquery'] ) ) {
			$wp_scripts->registered['jquery']->deps = array( 'jquery-core' );
		}
	}
}

function shongshoy_premium_output_footer_accessibility_fixes() {
	if ( is_admin() ) {
		return;
	}
	?>
	<script>
	(function(){
		function labelSubmenus(){
			document.querySelectorAll('.cm-submenu-toggle').forEach(function(toggle){
				var item = toggle.closest('li');
				var link = null;
				if(item){
					for(var i=0;i<item.children.length;i++){
						if(item.children[i].tagName && item.children[i].tagName.toLowerCase()==='a'){
							link = item.children[i];
							break;
						}
					}
				}
				var label = link && link.textContent ? link.textContent.trim() : 'Submenu';
				toggle.setAttribute('aria-label', label + ' submenu');
				toggle.setAttribute('title', label + ' submenu');
			});
		}
		function sizeKnownSidebarImages(){
			document.querySelectorAll('img.ebook-mini-cover:not([width])').forEach(function(img){
				img.setAttribute('width','800');
				img.setAttribute('height','1000');
				if(!img.getAttribute('loading')) img.setAttribute('loading','lazy');
			});
		}
		if(document.readyState === 'loading'){
			document.addEventListener('DOMContentLoaded', function(){ labelSubmenus(); sizeKnownSidebarImages(); });
		}else{
			labelSubmenus();
			sizeKnownSidebarImages();
		}
	})();
	</script>
	<?php
}

function shongshoy_premium_get_customizer_css() {
	$css           = array();
	$preset_values = shongshoy_premium_get_preset_values();

	if ( function_exists( 'shongshoy_premium_polylang_language' ) && function_exists( 'shongshoy_premium_polylang_theme_mod_value' ) ) {
		$lang = sanitize_html_class( shongshoy_premium_polylang_language() );
		if ( $lang ) {
			$selector = 'body.ss-lang-' . $lang;
			$body_font = shongshoy_premium_polylang_theme_mod_value( 'shongshoy_premium_polylang_body_font_family', '' );
			$body_size = shongshoy_premium_polylang_theme_mod_value( 'shongshoy_premium_polylang_body_font_size', '' );
			$heading_font = shongshoy_premium_polylang_theme_mod_value( 'shongshoy_premium_polylang_heading_font_family', '' );
			$heading_size = shongshoy_premium_polylang_theme_mod_value( 'shongshoy_premium_polylang_heading_font_size', '' );

			if ( $body_font && function_exists( 'shongshoy_premium_sanitize_polylang_font_family' ) ) {
				$body_font = shongshoy_premium_sanitize_polylang_font_family( $body_font );
				$css[] = $selector . ', ' . $selector . ' #page, ' . $selector . ' .site, ' . $selector . ' .entry-content, ' . $selector . ' .widget, ' . $selector . ' .cm-primary-nav, ' . $selector . ' .cm-primary-nav a, ' . $selector . ' .site-footer, ' . $selector . ' #colophon, ' . $selector . ' button, ' . $selector . ' input, ' . $selector . ' select, ' . $selector . ' textarea {font-family:"' . esc_attr( $body_font ) . '", sans-serif!important;}';
			}
			if ( $body_size && function_exists( 'shongshoy_premium_sanitize_polylang_font_size' ) ) {
				$body_size = shongshoy_premium_sanitize_polylang_font_size( $body_size );
				if ( $body_size ) {
					$css[] = $selector . ', ' . $selector . ' #page, ' . $selector . ' .site, ' . $selector . ' .entry-content, ' . $selector . ' .widget {font-size:' . absint( $body_size ) . 'px!important;}';
				}
			}
			if ( $heading_font && function_exists( 'shongshoy_premium_sanitize_polylang_font_family' ) ) {
				$heading_font = shongshoy_premium_sanitize_polylang_font_family( $heading_font );
				$css[] = $selector . ' h1, ' . $selector . ' h2, ' . $selector . ' h3, ' . $selector . ' h4, ' . $selector . ' h5, ' . $selector . ' h6, ' . $selector . ' .entry-title, ' . $selector . ' .widget-title {font-family:"' . esc_attr( $heading_font ) . '", sans-serif!important;}';
			}
			if ( $heading_size && function_exists( 'shongshoy_premium_sanitize_polylang_font_size' ) ) {
				$heading_size = shongshoy_premium_sanitize_polylang_font_size( $heading_size );
				if ( $heading_size ) {
					$css[] = $selector . ' h1, ' . $selector . ' h2, ' . $selector . ' h3, ' . $selector . ' h4, ' . $selector . ' h5, ' . $selector . ' h6, ' . $selector . ' .entry-title, ' . $selector . ' .widget-title {font-size:' . absint( $heading_size ) . 'px!important;}';
				}
			}
		}
	}

	$site_width = shongshoy_premium_theme_mod_int( 'shongshoy_premium_site_width', 960, 1800, $preset_values );
	if ( null !== $site_width && $site_width > 0 ) {
		$css[] = '#page{max-width:' . $site_width . 'px!important;}';
		$css[] = '.cm-container{max-width:' . max( 760, $site_width - 40 ) . 'px!important;}';
	}

	$container_gutter = shongshoy_premium_theme_mod_int( 'shongshoy_premium_container_gutter', 0, 40, $preset_values );
	if ( null !== $container_gutter ) {
		$css[] = '.cm-container{padding-left:' . $container_gutter . 'px!important;padding-right:' . $container_gutter . 'px!important;}';
	}

	$logo_desktop = shongshoy_premium_theme_mod_int( 'shongshoy_premium_logo_width_desktop', 0, 700, $preset_values );
	if ( null !== $logo_desktop && $logo_desktop > 0 ) {
		$css[] = '.cm-site-branding img,.custom-logo{max-width:' . $logo_desktop . 'px!important;width:auto!important;height:auto!important;}';
	}

	$header_padding_desktop = shongshoy_premium_theme_mod_int( 'shongshoy_premium_header_padding_desktop', 0, 80, $preset_values );
	if ( null !== $header_padding_desktop ) {
		$css[] = '.cm-header-1 .cm-row,.cm-main-header .cm-row{padding-top:' . $header_padding_desktop . 'px!important;padding-bottom:' . $header_padding_desktop . 'px!important;}';
	}

	$nav_height = shongshoy_premium_theme_mod_int( 'shongshoy_premium_nav_height', 0, 80, $preset_values );
	if ( null !== $nav_height && $nav_height > 0 ) {
		$css[] = '#cm-primary-nav .cm-row,.cm-primary-nav a{min-height:' . $nav_height . 'px!important;}';
		$css[] = '.cm-primary-nav a{line-height:' . $nav_height . 'px!important;}';
	}

	$nav_font_size = shongshoy_premium_theme_mod_int( 'shongshoy_premium_nav_font_size', 0, 24, $preset_values );
	if ( null !== $nav_font_size && $nav_font_size > 0 ) {
		$css[] = '.cm-primary-nav a{font-size:' . $nav_font_size . 'px!important;}';
	}

	$nav_item_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_nav_item_gap', 0, 32, $preset_values );
	if ( null !== $nav_item_gap ) {
		$css[] = '.cm-primary-nav ul > li > a{padding-left:' . $nav_item_gap . 'px!important;padding-right:' . $nav_item_gap . 'px!important;}';
	}

	$home_top_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_home_top_gap', 0, 80, $preset_values );
	if ( null !== $home_top_gap ) {
		$css[] = 'body.home.sshp-active #cm-content.cm-content{padding-top:' . $home_top_gap . 'px!important;}';
	}

	$slider_bottom_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_bottom_gap', 0, 80, $preset_values );
	if ( null !== $slider_bottom_gap ) {
		$css[] = 'body.home.sshp-active .cm-front-page-top-section.sshp-top{margin-bottom:' . $slider_bottom_gap . 'px!important;}';
	}

	$slider_share = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_share', 0, 85, $preset_values );
	$beside_share = shongshoy_premium_theme_mod_int( 'shongshoy_premium_beside_share', 0, 50, $preset_values );
	$hide_beside  = false;
	if ( 0 === $slider_share ) {
		$slider_share = null;
	}
	if ( 0 === $beside_share ) {
		$slider_share = 100;
		$beside_share = 0;
		$hide_beside  = true;
	}
	if ( null !== $slider_share || null !== $beside_share ) {
		if ( null !== $slider_share && $slider_share > 0 ) {
			$beside_share = 100 - $slider_share;
		} elseif ( null !== $beside_share && $beside_share > 0 ) {
			$slider_share = 100 - $beside_share;
		} else {
			$slider_share = 100;
			$beside_share = 0;
		}
		if ( $hide_beside ) {
			$css[] = '@media (min-width:1001px){body.sshp-active .cm-front-page-top-section.sshp-top{grid-template-columns:minmax(0,1fr)!important;}body.sshp-active .sshp-beside{display:none!important;}}';
		} else {
			$css[] = '@media (min-width:1001px){body.sshp-active .cm-front-page-top-section.sshp-top{grid-template-columns:minmax(0,' . $slider_share . 'fr) minmax(220px,' . max( 0, $beside_share ) . 'fr)!important;}}';
		}
	}

	$top_grid_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_top_grid_gap', 0, 40, $preset_values );
	if ( null !== $top_grid_gap ) {
		$css[] = 'body.sshp-active .cm-front-page-top-section.sshp-top{gap:' . $top_grid_gap . 'px!important;}';
	}

	$overlay = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_overlay', 0, 90, $preset_values );
	if ( null !== $overlay ) {
		$alpha = number_format( $overlay / 100, 2, '.', '' );
		$css[] = '.sshp-slide:after{background:linear-gradient(to top,rgba(0,0,0,' . $alpha . '),rgba(0,0,0,0.08) 68%)!important;}';
	}

	$brightness = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_brightness', 0, 140, $preset_values );
	if ( null !== $brightness && $brightness > 0 ) {
		$css[] = '.sshp-slide-image img,.sshp-slide-image .ss-ext-fi__img{filter:brightness(' . $brightness . '%)!important;}';
	}

	$slider_title_desktop = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_title_desktop', 0, 52, $preset_values );
	if ( null !== $slider_title_desktop && $slider_title_desktop > 0 ) {
		$css[] = '.sshp-slide-title{font-size:' . $slider_title_desktop . 'px!important;line-height:1.18!important;}';
	}

	$slider_text_bottom = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_text_bottom', 0, 80, $preset_values );
	if ( null !== $slider_text_bottom ) {
		$css[] = '.sshp-slide-overlay{bottom:' . $slider_text_bottom . 'px!important;}';
	}

	$sidebar_width = shongshoy_premium_theme_mod_int( 'shongshoy_premium_sidebar_width', 0, 45, $preset_values );
	$content_gap   = shongshoy_premium_theme_mod_int( 'shongshoy_premium_content_sidebar_gap', 0, 60, $preset_values );
	if ( null !== $sidebar_width || null !== $content_gap ) {
		$gap   = null !== $content_gap ? $content_gap : 28;
		$css[] = '@media (min-width:62em){body.home.sshp-active #cm-content .cm-row.sshp-content-row{column-gap:' . $gap . 'px!important;row-gap:' . $gap . 'px!important;}body.home.sshp-active #cm-content .cm-row.sshp-content-row .sshp-primary{padding-right:0!important;}}';
	}
	if ( null !== $sidebar_width && $sidebar_width > 0 ) {
		$primary_width = 100 - $sidebar_width;
		$gap           = null !== $content_gap ? $content_gap : 28;
		$half_gap      = number_format( $gap / 2, 2, '.', '' );
		$css[]         = '@media (min-width:62em){body.home.sshp-active #cm-content .cm-row.sshp-content-row .sshp-primary{width:calc(' . $primary_width . '% - ' . $half_gap . 'px)!important;flex:0 0 calc(' . $primary_width . '% - ' . $half_gap . 'px)!important;}body.home.sshp-active #cm-content .cm-row.sshp-content-row .cm-secondary{width:calc(' . $sidebar_width . '% - ' . $half_gap . 'px)!important;flex:0 0 calc(' . $sidebar_width . '% - ' . $half_gap . 'px)!important;}}';
	}

	$sidebar_padding = shongshoy_premium_theme_mod_int( 'shongshoy_premium_sidebar_widget_padding', 0, 40, $preset_values );
	if ( null !== $sidebar_padding ) {
		$css[] = 'body.home #secondary .widget,body.home .cm-secondary .widget,body.home #cm-tertiary .widget{padding:' . $sidebar_padding . 'px!important;}';
	}

	$sidebar_widget_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_sidebar_widget_gap', 0, 50, $preset_values );
	if ( null !== $sidebar_widget_gap ) {
		$css[] = 'body.home #secondary .widget,body.home .cm-secondary .widget,body.home #cm-tertiary .widget{margin-bottom:' . $sidebar_widget_gap . 'px!important;}';
	}

	if ( get_theme_mod( 'shongshoy_premium_sidebar_sticky', false ) ) {
		$sticky_top = shongshoy_premium_theme_mod_int( 'shongshoy_premium_sidebar_sticky_top', 0, 160, $preset_values );
		$sticky_top = null !== $sticky_top ? $sticky_top : 24;
		$css[]      = '@media (min-width:62em){body.home.sshp-active .cm-secondary{position:sticky!important;top:' . $sticky_top . 'px;align-self:flex-start;}}';
	}

	$card_radius = shongshoy_premium_theme_mod_int( 'shongshoy_premium_card_radius', 0, 32, $preset_values );
	if ( null !== $card_radius ) {
		$css[] = '.sshp-page .sshp-section,body.home #secondary .widget,body.home .cm-secondary .widget,body.home #cm-tertiary .widget{border-radius:' . $card_radius . 'px!important;}';
		$css[] = '.sshp-slider,.sshp-highlight{border-radius:' . $card_radius . 'px!important;}';
	}

	$section_padding_desktop = shongshoy_premium_theme_mod_int( 'shongshoy_premium_section_padding_desktop', 0, 44, $preset_values );
	if ( null !== $section_padding_desktop ) {
		$css[] = '@media (min-width:769px){body.home .sshp-page .sshp-section,body.home .sshp-page .sshp-width-half{padding:' . $section_padding_desktop . 'px!important;}}';
	}

	$section_gap_desktop = shongshoy_premium_theme_mod_int( 'shongshoy_premium_section_gap_desktop', 0, 60, $preset_values );
	if ( null !== $section_gap_desktop ) {
		$css[] = '@media (min-width:769px){body.home .sshp-page .sshp-section,body.home .sshp-page .sshp-section-row{margin-bottom:' . $section_gap_desktop . 'px!important;}}';
	}

	$logo_tablet = shongshoy_premium_theme_mod_int( 'shongshoy_premium_logo_width_tablet', 0, 500, $preset_values );
	if ( null !== $logo_tablet && $logo_tablet > 0 ) {
		$css[] = '@media (max-width:1024px){.cm-site-branding img,.custom-logo{max-width:' . $logo_tablet . 'px!important;width:auto!important;height:auto!important;}}';
	}

	$logo_mobile = shongshoy_premium_theme_mod_int( 'shongshoy_premium_logo_width_mobile', 0, 420, $preset_values );
	if ( null !== $logo_mobile && $logo_mobile > 0 ) {
		$css[] = '@media (max-width:768px){.cm-site-branding img,.custom-logo{max-width:' . $logo_mobile . 'px!important;width:auto!important;height:auto!important;}}';
	}

	$header_padding_mobile = shongshoy_premium_theme_mod_int( 'shongshoy_premium_header_padding_mobile', 0, 60, $preset_values );
	if ( null !== $header_padding_mobile ) {
		$css[] = '@media (max-width:768px){.cm-header-1 .cm-row,.cm-main-header .cm-row{padding-top:' . $header_padding_mobile . 'px!important;padding-bottom:' . $header_padding_mobile . 'px!important;}}';
	}

	$section_padding_mobile = shongshoy_premium_theme_mod_int( 'shongshoy_premium_section_padding_mobile', 0, 32, $preset_values );
	if ( null !== $section_padding_mobile ) {
		$css[] = '@media (max-width:768px){body.home .sshp-page .sshp-section,body.home .sshp-page .sshp-width-half{padding:' . $section_padding_mobile . 'px!important;}}';
	}

	$section_gap_mobile = shongshoy_premium_theme_mod_int( 'shongshoy_premium_section_gap_mobile', 0, 40, $preset_values );
	if ( null !== $section_gap_mobile ) {
		$css[] = '@media (max-width:768px){body.home .sshp-page .sshp-section,body.home .sshp-page .sshp-section-row{margin-bottom:' . $section_gap_mobile . 'px!important;}}';
	}

	$mobile_slider_height = shongshoy_premium_theme_mod_int( 'shongshoy_premium_mobile_slider_height', 0, 520, $preset_values );
	if ( null !== $mobile_slider_height && $mobile_slider_height > 0 ) {
		$css[] = '@media (max-width:768px){.sshp-slides{min-height:' . $mobile_slider_height . 'px!important;}.sshp-slide-image{min-height:' . $mobile_slider_height . 'px!important;}}';
	}

	$slider_title_mobile = shongshoy_premium_theme_mod_int( 'shongshoy_premium_slider_title_mobile', 0, 34, $preset_values );
	if ( null !== $slider_title_mobile && $slider_title_mobile > 0 ) {
		$css[] = '@media (max-width:768px){.sshp-slide-title{font-size:' . $slider_title_mobile . 'px!important;line-height:1.2!important;}}';
	}

	$mobile_slider_text_bottom = shongshoy_premium_theme_mod_int( 'shongshoy_premium_mobile_slider_text_bottom', 0, 70, $preset_values );
	if ( null !== $mobile_slider_text_bottom ) {
		$css[] = '@media (max-width:768px){.sshp-slide-overlay{bottom:' . $mobile_slider_text_bottom . 'px!important;}}';
	}

	$css[] = shongshoy_premium_get_mobile_nav_css( $preset_values );

	return "/* Shongshoy Premium Customizer */\n" . implode( "\n", array_filter( $css ) );
}

function shongshoy_premium_get_mobile_nav_css( $preset_values ) {
	$style = shongshoy_premium_sanitize_mobile_nav_style( get_theme_mod( 'shongshoy_premium_mobile_nav_style', 'classic' ) );

	if ( 'classic' === $style ) {
		return '';
	}

	$width    = shongshoy_premium_theme_mod_int( 'shongshoy_premium_mobile_nav_width', 70, 100, $preset_values );
	$radius   = shongshoy_premium_theme_mod_int( 'shongshoy_premium_mobile_nav_radius', 0, 32, $preset_values );
	$item_gap = shongshoy_premium_theme_mod_int( 'shongshoy_premium_mobile_nav_item_gap', 0, 18, $preset_values );
	$width    = null !== $width ? $width : 94;
	$radius   = null !== $radius ? $radius : 20;
	$item_gap = null !== $item_gap ? $item_gap : 8;

	$base = '@media (max-width:768px){'
		. 'body.sshp-mobile-nav-lock{overflow:hidden!important;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-toggle,body[class*="sshp-mobile-nav-"] .cm-mobile-nav-container.cm-toggle-open .cm-menu-toggle{position:relative;z-index:100000;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav:before,body[class*="sshp-mobile-nav-"] .cm-mobile-nav-container.cm-toggle-open:before{content:"";position:fixed;inset:0;background:rgba(8,13,18,.46);backdrop-filter:blur(2px);z-index:99990;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body[class*="sshp-mobile-nav-"] .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{background:#fff;color:#1d252b;box-shadow:0 24px 70px rgba(15,23,42,.22);overflow:auto;-webkit-overflow-scrolling:touch;z-index:99999;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul li,body[class*="sshp-mobile-nav-"] .cm-mobile-menu.cm-mobile-menu--open li{border:0!important;margin:' . $item_gap . 'px 0!important;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul a,body[class*="sshp-mobile-nav-"] .cm-mobile-menu.cm-mobile-menu--open a{color:#1d252b!important;display:flex!important;align-items:center;min-height:42px!important;line-height:1.35!important;padding:10px 14px!important;border-radius:10px;text-decoration:none;}'
		. 'body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul li.current-menu-item>a,body[class*="sshp-mobile-nav-"] #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul a:hover,body[class*="sshp-mobile-nav-"] .cm-mobile-menu.cm-mobile-menu--open li.current-menu-item>a,body[class*="sshp-mobile-nav-"] .cm-mobile-menu.cm-mobile-menu--open a:hover{background:#eef6fa!important;color:#0b6f90!important;}';

	$style_css = '';

	if ( 'compact_sheet' === $style ) {
		$style_css = 'body.sshp-mobile-nav-compact-sheet #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.sshp-mobile-nav-compact-sheet .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{position:fixed!important;left:10px!important;right:10px!important;top:72px!important;max-height:72vh;width:auto!important;border-radius:' . $radius . 'px!important;padding:12px!important;}';
	} elseif ( 'bottom_drawer' === $style ) {
		$style_css = 'body.sshp-mobile-nav-bottom-drawer #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.sshp-mobile-nav-bottom-drawer .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{position:fixed!important;left:calc((100% - ' . $width . '%)/2)!important;right:calc((100% - ' . $width . '%)/2)!important;bottom:10px!important;top:auto!important;width:auto!important;max-height:76vh;border-radius:' . $radius . 'px ' . $radius . 'px 14px 14px!important;padding:18px 12px 12px!important;}body.sshp-mobile-nav-bottom-drawer #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul:before,body.sshp-mobile-nav-bottom-drawer .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open:before{content:"";display:block;width:44px;height:4px;background:#cbd5dc;border-radius:999px;margin:0 auto 10px;}';
	} elseif ( 'side_drawer' === $style ) {
		$style_css = 'body.sshp-mobile-nav-side-drawer #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.sshp-mobile-nav-side-drawer .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{position:fixed!important;top:0!important;right:0!important;left:auto!important;bottom:0!important;width:' . $width . '%!important;max-width:390px;max-height:none;border-radius:' . $radius . 'px 0 0 ' . $radius . 'px!important;padding:22px 14px!important;}body.admin-bar.sshp-mobile-nav-side-drawer #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.admin-bar.sshp-mobile-nav-side-drawer .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{top:46px!important;}';
	} elseif ( 'fullscreen' === $style ) {
		$style_css = 'body.sshp-mobile-nav-fullscreen #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.sshp-mobile-nav-fullscreen .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{position:fixed!important;inset:0!important;width:100%!important;max-height:none;border-radius:0!important;padding:72px 18px 24px!important;}body.admin-bar.sshp-mobile-nav-fullscreen #cm-primary-nav.cm-mobile-nav .cm-menu-primary-container>ul,body.admin-bar.sshp-mobile-nav-fullscreen .cm-mobile-nav-container .cm-mobile-menu.cm-mobile-menu--open{top:46px!important;}';
	}

	return $base . $style_css . '}';
}

function shongshoy_premium_get_mobile_nav_script() {
	return "(function(){var styles=['sshp-mobile-nav-compact-sheet','sshp-mobile-nav-bottom-drawer','sshp-mobile-nav-side-drawer','sshp-mobile-nav-fullscreen'];function active(){return styles.some(function(c){return document.body.classList.contains(c);});}function isOpen(){return document.querySelector('#cm-primary-nav.cm-mobile-nav,.cm-mobile-nav-container.cm-toggle-open');}function closeMenus(){var primary=document.getElementById('cm-primary-nav');if(primary&&primary.className.indexOf('cm-mobile-nav')!==-1){primary.className=primary.className.replace('cm-mobile-nav','cm-primary-nav');var button=primary.querySelector('.cm-menu-toggle');var menu=primary.querySelector('ul');if(button){button.setAttribute('aria-expanded','false');}if(menu){menu.setAttribute('aria-expanded','false');}}document.querySelectorAll('.cm-mobile-nav-container').forEach(function(container){container.classList.remove('cm-toggle-open');var button=container.querySelector('.cm-menu-toggle');var menu=container.querySelector('.cm-mobile-menu');var area=container.querySelector('.cm-mobile-header-row');if(button){button.setAttribute('aria-expanded','false');}if(menu){menu.classList.remove('cm-mobile-menu--open');}if(area){area.classList.remove('cm-mobile-menu--open');}});document.body.classList.remove('sshp-mobile-nav-lock');}document.addEventListener('click',function(event){if(!active()){return;}setTimeout(function(){if(isOpen()){document.body.classList.add('sshp-mobile-nav-lock');}else{document.body.classList.remove('sshp-mobile-nav-lock');}},0);var open=isOpen();if(!open){return;}var inside=event.target.closest('#cm-primary-nav .cm-menu-primary-container>ul,.cm-mobile-menu,.cm-menu-toggle');if(!inside){closeMenus();}});document.addEventListener('keydown',function(event){if(event.key==='Escape'&&active()&&isOpen()){closeMenus();}});})();";
}

function shongshoy_premium_filter_custom_logo( $html ) {
	$logo_url = get_theme_mod( 'shongshoy_premium_external_logo_url', '' );

	if ( '' === $logo_url ) {
		return $html;
	}

	$logo_url = esc_url( $logo_url );

	if ( '' === $logo_url ) {
		return $html;
	}

	$aria_current = is_front_page() && ! is_paged() ? ' aria-current="page"' : '';
	$alt          = get_bloginfo( 'name', 'display' );

	return sprintf(
		'<a href="%1$s" class="custom-logo-link shongshoy-external-logo-link" rel="home"%2$s><img src="%3$s" class="custom-logo shongshoy-external-logo" alt="%4$s" decoding="async" fetchpriority="high" /></a>',
		esc_url( function_exists( 'shongshoy_premium_polylang_home_url' ) ? shongshoy_premium_polylang_home_url() : home_url( '/' ) ),
		$aria_current,
		$logo_url,
		esc_attr( $alt )
	);
}
