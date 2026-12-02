<?php
/**
 * Lightweight behavior checks for the language-aware CSE integration.
 */

define( 'ABSPATH', __DIR__ . '/' );

$test_language = 'bn';
$theme_mods    = array();
$enqueued      = array();
$script_data   = array();

function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}

function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function apply_filters( $hook, $value ) {
	return $value;
}

function shongshoy_premium_polylang_language() {
	global $test_language;
	return $test_language;
}

function shongshoy_premium_polylang_default_language() {
	return 'bn';
}

function get_theme_mod( $key, $fallback = '' ) {
	global $theme_mods;
	return array_key_exists( $key, $theme_mods ) ? $theme_mods[ $key ] : $fallback;
}

function add_action() {}
function is_admin() { return false; }
function is_search() { return true; }

function add_query_arg( $key, $value, $url ) {
	return $url . '?' . rawurlencode( $key ) . '=' . rawurlencode( $value );
}

function wp_enqueue_script( $handle, $src, $dependencies, $version, $in_footer ) {
	global $enqueued;
	$enqueued[ $handle ] = compact( 'src', 'dependencies', 'version', 'in_footer' );
}

function wp_script_add_data( $handle, $key, $value ) {
	global $script_data;
	$script_data[ $handle ][ $key ] = $value;
}

require dirname( __DIR__ ) . '/inc/shongshoy-search.php';

$assert = static function ( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "Failed: {$message}\n" );
		exit( 1 );
	}
};

$assert( '855cb588ef003492a' === shongshoy_premium_google_cse_id(), 'Bengali default ID' );

$test_language = 'en';
$assert( '275d0926c84964460' === shongshoy_premium_google_cse_id(), 'English default ID' );

$theme_mods['shongshoy_premium_google_cse_id_en'] = '<invalid id>';
$assert( '275d0926c84964460' === shongshoy_premium_google_cse_id(), 'invalid override falls back safely' );

$theme_mods['shongshoy_premium_google_cse_id_en'] = '0123456789:custom-id';
$assert( '0123456789:custom-id' === shongshoy_premium_google_cse_id(), 'valid legacy ID override' );

$theme_mods['shongshoy_premium_google_cse_id_en'] = '';
shongshoy_premium_enqueue_google_cse();
$assert( isset( $enqueued['shongshoy-google-cse'] ), 'CSE script enqueued' );
$assert( false !== strpos( $enqueued['shongshoy-google-cse']['src'], '275d0926c84964460' ), 'English ID present in script URL' );
$assert( 'async' === $script_data['shongshoy-google-cse']['strategy'], 'async strategy applied' );

echo "Language-aware CSE behavior checks passed.\n";
