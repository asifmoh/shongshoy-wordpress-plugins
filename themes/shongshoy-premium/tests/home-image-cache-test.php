<?php
/**
 * Lightweight behavior checks for responsive homepage variant selection.
 */

define( 'ABSPATH', __DIR__ . '/' );

$theme_mods = array(
	'shongshoy_premium_image_variant_widths' => '960, 320, 480, 640, 320, 9999',
);

function add_filter() {}
function add_action() {}
function get_theme_mod( $key, $default = false ) {
	global $theme_mods;
	return array_key_exists( $key, $theme_mods ) ? $theme_mods[ $key ] : $default;
}
function apply_filters( $hook, $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function esc_url( $value ) { return (string) $value; }
function esc_url_raw( $value ) { return (string) $value; }
function shongshoy_premium_sanitize_width_list( $value ) {
	$widths = array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[^0-9]+/', (string) $value ) ) ) ) );
	$widths = array_values( array_filter( $widths, static function ( $width ) { return $width >= 120 && $width <= 2400; } ) );
	sort( $widths, SORT_NUMERIC );
	return $widths ? implode( ',', $widths ) : '320,480,640,960';
}

require dirname( __DIR__ ) . '/inc/shongshoy/inc-home-image-cache.php';

$assert = static function ( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "Failed: {$message}\n" );
		exit( 1 );
	}
};

$assert( array( 320, 480, 640, 960 ) === Shongshoy_Premium_Home_Image_Cache::variant_widths(), 'widths are bounded, unique and sorted' );

$variants = array(
	320 => array( 'width' => 320, 'url' => 'https://example.test/320.webp' ),
	480 => array( 'width' => 480, 'url' => 'https://example.test/480.webp' ),
	640 => array( 'width' => 640, 'url' => 'https://example.test/640.webp' ),
	960 => array( 'width' => 960, 'url' => 'https://example.test/960.webp' ),
);

$primary_method = new ReflectionMethod( Shongshoy_Premium_Home_Image_Cache::class, 'select_primary_variant' );
$primary = $primary_method->invoke( null, $variants, 500 );
$assert( 640 === $primary['width'], 'primary image is the smallest variant that covers the slot' );

$srcset_method = new ReflectionMethod( Shongshoy_Premium_Home_Image_Cache::class, 'build_srcset' );
$srcset = $srcset_method->invoke( null, $variants, 180 );
$assert( false !== strpos( $srcset, '320.webp 320w' ), 'small srcset includes 320px' );
$assert( false !== strpos( $srcset, '480.webp 480w' ), 'small srcset includes a high-density candidate' );
$assert( false === strpos( $srcset, '960.webp' ), 'small srcset excludes oversized candidates' );

echo "Homepage image cache behavior checks passed.\n";
