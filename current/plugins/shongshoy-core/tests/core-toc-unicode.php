<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function is_admin() { return false; }
function plugin_dir_url( $file ) { return 'https://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/'; }
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function register_activation_hook() {}
function get_bloginfo() { return 'UTF-8'; }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function sanitize_html_class( $value, $fallback = '' ) {
	$value = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value );
	return '' === $value ? $fallback : $value;
}

require dirname( __DIR__ ) . '/shongshoy-core.php';

$core = Shongshoy_Core::instance();
$normalize = Closure::bind(
	static function ( $instance, $value, $fallback ) {
		return $instance->toc_normalize_id( $value, $fallback );
	},
	null,
	Shongshoy_Core::class
);

$cases = array(
	array( 'ভূমিকা', 'section-1', 'ভূমিকা' ),
	array( 'ঐতিহাসিক প্রেক্ষাপট ও দার্শনিক পটভূমি', 'section-2', 'ঐতিহাসিক-প্রেক্ষাপট-ও-দার্শনিক-পটভূমি' ),
	array( 'Introduction: Context', 'section-3', 'Introduction:-Context' ),
	array( '<b>Section</b> "One"', 'section-4', 'Section-One' ),
	array( '   ', 'section-5', 'section-5' ),
	array( rawurlencode( 'বাংলা শিরোনাম' ), 'section-6', 'বাংলা-শিরোনাম' ),
);

foreach ( $cases as $case ) {
	$actual = $normalize( $core, $case[0], $case[1] );
	if ( $case[2] !== $actual ) {
		fwrite( STDERR, sprintf( "FAILED: expected %s; received %s\n", $case[2], $actual ) );
		exit( 1 );
	}
}

echo 'PASS: ' . count( $cases ) . " Unicode TOC identifier cases\n";
