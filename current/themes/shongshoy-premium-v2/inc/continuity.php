<?php
/** Carry presentation preferences into the separate theme without altering the source theme. */
defined( 'ABSPATH' ) || exit;

function shongshoy_previous_settings() {
	$source = get_option( 'theme_mods_shongshoy-premium', array() );
	if ( ! is_array( $source ) ) return array();
	$carry = array();
	foreach ( $source as $name => $value ) {
		if ( in_array( $name, array( 'custom_logo', 'nav_menu_locations', 'header_textcolor' ), true ) || preg_match( '/^(?:ss_auth_|ss_pwa_|shongshoy_premium_(?:external_logo_|home_|image_|logo_width_|nav_|polylang_|sidebar_|site_width|slider_|ui_copy_))/', $name ) ) {
			$carry[ $name ] = $value;
		}
		if ( preg_match( '/^[a-z0-9]+_(footer_(?:html_1|copyright)(?:_[a-z]{2,3})?)$/D', $name, $match ) && is_string( $value ) && ! str_contains( $value, '[' ) ) {
			$carry['shongshoy_' . $match[1]] = wp_kses_post( $value );
		}
	}
	unset( $carry['ss_pwa_preview'] );
	return $carry;
}

add_filter( 'default_option_theme_mods_shongshoy-premium-v2', static function ( $default, $key, $passed ) {
	if ( $passed && ! is_customize_preview() ) return $default;
	return shongshoy_previous_settings() ?: $default;
}, 10, 3 );

add_action( 'after_switch_theme', static function ( $previous, $theme ) {
	if ( ! $theme instanceof WP_Theme || $theme->get_stylesheet() !== 'shongshoy-premium' ) return;
	$settings = (array) get_option( 'theme_mods_shongshoy-premium-v2', array() );
	if ( ! empty( $settings['sj_start_version'] ) ) return;
	$settings += shongshoy_previous_settings();
	$settings['sj_start_version'] = SHONGSHOY_EDITION_VERSION;
	update_option( 'theme_mods_shongshoy-premium-v2', $settings );
}, 12, 2 );

/**
 * Rename entire sidebar slots before the WP fuzzy matcher can mix left, right
 * and footer positions across languages. Never duplicate a widget assignment.
 */
function shongshoy_normalize_slots( $slots ) {
	if ( ! is_array( $slots ) ) return $slots;
	$inactive = (array) ( $slots['wp_inactive_widgets'] ?? array() );
	$found = false;
	foreach ( $slots as $key => $ids ) {
		if ( ! is_array( $ids ) || str_starts_with( $key, 'shongshoy_' ) ) continue;
		if ( ! preg_match( '/^[a-z0-9]+_((?:right_sidebar|left_sidebar|footer_sidebar_(?:one|two|three|four|full_width)(?:_upper)?|advertisement_above_the_footer_sidebar)(?:_[a-z]{2,3})?)$/D', $key, $match ) ) continue;
		$target = 'shongshoy_' . $match[1];
		$found = true;
		if ( ! isset( $slots[ $target ] ) ) {
			$slots[ $target ] = array_values( array_unique( $ids ) );
		} else {
			$inactive = array_merge( $inactive, array_diff( $ids, $slots[ $target ] ) );
		}
		unset( $slots[ $key ] );
	}
	if ( ! $found ) return $slots;
	// Header widgets had no displayed slot on the old site. Retain them for reuse.
	if ( isset( $slots['header-sidebar-2'] ) ) {
		$slots['shongshoy_header_extra'] = $slots['header-sidebar-2'];
		unset( $slots['header-sidebar-2'] );
	}
	$slots['wp_inactive_widgets'] = array_values( array_unique( $inactive ) );
	return $slots;
}

add_action( 'widgets_init', static function () {
	register_sidebar( array(
		'name' => __( 'Optional header area', 'shongshoy-premium' ), 'id' => 'shongshoy_header_extra',
		'before_widget' => '<section id="%1$s" class="widget %2$s">', 'after_widget' => '</section>',
		'before_title' => '<h2>', 'after_title' => '</h2>',
	) );
}, 15 );

add_action( 'wp_loaded', static function () {
	global $wp_customize;
	if ( ! is_customize_preview() || ! $wp_customize || $wp_customize->is_theme_active() ) return;
	// Preserve the original backup that the Customizer passes to switch_theme().
	$previous = get_option( 'sidebars_widgets', array() );
	if ( ! is_array( $previous ) ) return;
	unset( $previous['array_version'] );
	$mapped = shongshoy_normalize_slots( $previous );
	if ( $mapped === $previous ) return;
	add_filter( 'option_sidebars_widgets', static function ( $current ) use ( $mapped ) {
		return $mapped + array( 'array_version' => 3 );
	}, 2 );
	add_action( 'wp_loaded', static function () use ( $previous, $wp_customize ) {
		if ( ! $wp_customize->doing_ajax() ) {
			$wp_customize->set_post_value( 'old_sidebars_widgets_data', $previous );
		}
	}, 11 );
}, 4 );

add_action( 'after_switch_theme', static function () {
	global $sidebars_widgets;
	$old = get_option( 'sidebars_widgets', array() );
	$mapped = shongshoy_normalize_slots( $old );
	if ( $mapped === $old ) return;
	unset( $mapped['array_version'] );
	$sidebars_widgets = $mapped;
	// Customizer switches skip the normal core mapping action.
	if ( ! has_action( 'after_switch_theme', '_wp_sidebars_changed' ) ) {
		wp_set_sidebars_widgets( $mapped );
	}
}, 5 );

add_filter( 'sidebars_widgets', static function ( $slots ) {
	if ( ! is_array( $slots ) ) return $slots;
	$slots = shongshoy_normalize_slots( $slots );
	foreach ( $slots as $slot => $ids ) {
		if ( is_array( $ids ) && str_starts_with( $slot, 'shongshoy_' ) ) {
			$slots[ $slot ] = array_values( array_unique( $ids ) );
		}
	}
	return $slots;
}, 20 );
