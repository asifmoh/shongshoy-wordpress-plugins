<?php
/** Local webfonts, per-language Customizer settings and post editor defaults. */
defined( 'ABSPATH' ) || exit;

function shongshoy_bangla_regular_uri() {
	return get_parent_theme_file_uri( 'assets/fonts/shongshoy-bangla/v1.1.0/ShongshoyBangla-Regular.woff2' );
}

function shongshoy_use_local_bangla() {
	$lang = shongshoy_premium_polylang_language() ?: get_bloginfo( 'language' );
	if ( ! str_starts_with( strtolower( $lang ), 'bn' ) ) return false;
	$face = shongshoy_premium_sanitize_polylang_font_family( get_theme_mod( 'shongshoy_premium_polylang_body_font_family', '' ) );
	if ( $face && 'Shongshoy Bangla' !== $face ) return false;
	// Avoid speculative font loads when Language Core takes over the text face.
	if ( class_exists( '\\Shongshoy\\Languages\\Reader' ) && function_exists( 'pll_get_language' ) ) {
		$custom = pll_get_language( $lang, 'font_name' );
		$font = pll_get_language( $lang, 'font' );
		if ( $custom ) return 'Shongshoy Bangla' === $custom;
		if ( $font && 'theme' !== $font ) return false;
	}
	return true;
}

add_filter( 'wp_preload_resources', static function ( $links ) {
	if ( ! shongshoy_use_local_bangla() ) return $links;
	$regular = shongshoy_bangla_regular_uri();
	$faces = array( $regular );
	if ( is_front_page() || is_singular() ) $faces[] = str_replace( '-Regular.', '-SemiBold.', $regular );
	foreach ( $faces as $uri ) {
		if ( ! in_array( $uri, array_column( $links, 'href' ), true ) ) {
			$links[] = array( 'href' => $uri, 'as' => 'font', 'type' => 'font/woff2', 'crossorigin' => 'anonymous' );
		}
	}
	return $links;
} );

/** Only fixed family names from the Customizer allowlist may enter these rules. */
function shongshoy_type_rules( $editor_lang = '' ) {
	$css = '';
	$read = static function ( $name ) use ( $editor_lang ) {
		if ( ! $editor_lang ) return get_theme_mod( $name, '' );
		// Editing an English article in a Bengali dashboard (or vice versa).
		$mods = get_theme_mods();
		$specific = get_theme_mod( shongshoy_premium_polylang_theme_mod_key( $name, $editor_lang ), '' );
		return '' !== $specific ? $specific : ( $mods[ $name ] ?? '' );
	};
	foreach ( array( 'body', 'heading' ) as $type ) {
		$key = 'shongshoy_premium_polylang_' . $type . '_font_';
		$size = shongshoy_premium_sanitize_polylang_font_size( $read( $key . 'size' ) );
		$face = shongshoy_premium_sanitize_polylang_font_family( $read( $key . 'family' ) );
		if ( $size ) {
			$css .= ( 'heading' === $type ? '--sj-h2-size:' : '--sj-body-size:' ) . (int) $size . 'px;';
			if ( 'body' === $type ) $css .= '--sj-article-size:' . (int) $size . 'px;';
		}
		if ( $face ) {
			$stack = match ( $face ) {
				'Shongshoy Bangla' => 'var(--sj-bangla)',
				'system-ui'        => 'system-ui,var(--sj-system)',
				default            => '"' . $face . '",var(--sj-stack)',
			};
			$css .= '--sj-' . $type . '-face:' . $stack . ';';
		}
	}
	return $css;
}

add_action( 'wp_enqueue_scripts', static function () {
	$css = shongshoy_type_rules();
	if ( $css ) wp_add_inline_style( 'shongshoy-edition', 'html:root[lang]{' . $css . '}' );
}, 22 );

add_filter( 'block_editor_settings_all', static function ( $settings, $context ) {
	if ( empty( $context->post->ID ) ) return $settings;
	$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $context->post->ID, 'slug' ) : '';
	$lang = sanitize_key( $lang ?: shongshoy_premium_polylang_language() ?: strtok( get_locale(), '_-' ) );
	if ( ! $lang ) return $settings;
	$css = str_starts_with( $lang, 'bn' )
		? '--sj-stack:var(--sj-bangla);--sj-heading-weight:600;--sj-title-weight:700;--sj-heading-step:2px;--sj-body-size:1.375rem;'
		: '--sj-stack:system-ui,sans-serif;--sj-heading-weight:400;--sj-title-weight:500;--sj-heading-step:0px;--sj-body-size:1.125rem;';
	$css .= '--sj-body-face:var(--sj-stack);--sj-heading-face:var(--sj-stack);' . shongshoy_type_rules( $lang );
	// Scope this to the writing surface. Gutenberg may be iframed or inline.
	$settings['styles'][] = array(
		'css'            => 'body.editor-styles-wrapper,.editor-styles-wrapper.editor-styles-wrapper{' . $css . '}',
		'__unstableType' => 'theme',
		'isGlobalStyles' => false,
	);
	return $settings;
}, 20, 2 );
