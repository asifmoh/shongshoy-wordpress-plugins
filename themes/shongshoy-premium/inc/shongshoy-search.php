<?php
/**
 * Language-aware Google Programmable Search integration.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sanitize a Google Programmable Search Engine ID.
 *
 * Modern IDs are hexadecimal, while older IDs may also contain a colon,
 * underscore or hyphen.
 */
function shongshoy_premium_sanitize_google_cse_id( $value ) {
	$value = trim( sanitize_text_field( (string) $value ) );

	return preg_match( '/\A[A-Za-z0-9:_-]{5,128}\z/', $value ) ? $value : '';
}

/**
 * Return the configured Programmable Search Engine ID for a language.
 */
function shongshoy_premium_google_cse_id( $lang = '' ) {
	$lang = $lang ? sanitize_key( $lang ) : shongshoy_premium_polylang_language();

	$defaults = apply_filters(
		'shongshoy_premium_google_cse_ids',
		array(
			'bn' => '855cb588ef003492a',
			'en' => '275d0926c84964460',
		)
	);

	if ( ! is_array( $defaults ) ) {
		$defaults = array();
	}

	if ( $lang ) {
		$configured = get_theme_mod( 'shongshoy_premium_google_cse_id_' . $lang, '' );
		$configured = shongshoy_premium_sanitize_google_cse_id( $configured );
		if ( $configured ) {
			return $configured;
		}
	}

	$candidates = array_filter(
		array(
			$lang,
			shongshoy_premium_polylang_default_language(),
			'bn',
		)
	);

	foreach ( array_unique( $candidates ) as $candidate ) {
		if ( ! isset( $defaults[ $candidate ] ) ) {
			continue;
		}

		$id = shongshoy_premium_sanitize_google_cse_id( $defaults[ $candidate ] );
		if ( $id ) {
			return $id;
		}
	}

	return '';
}

/**
 * Load Google Programmable Search only on the public search-results page.
 */
function shongshoy_premium_enqueue_google_cse() {
	if ( is_admin() || ! is_search() ) {
		return;
	}

	$cse_id = shongshoy_premium_google_cse_id();
	if ( ! $cse_id ) {
		return;
	}

	$handle = 'shongshoy-google-cse';
	$src    = add_query_arg( 'cx', $cse_id, 'https://cse.google.com/cse.js' );

	wp_enqueue_script( $handle, $src, array(), null, false );
	wp_script_add_data( $handle, 'strategy', 'async' );
}
add_action( 'wp_enqueue_scripts', 'shongshoy_premium_enqueue_google_cse', 20 );

