<?php
/**
 * Lightweight regression checks for the 2.2.1 vendor-free release.
 * Run with: php tests/regression-2.2.1.php
 */

$root = dirname( __DIR__ );
$main = $root . '/ss-share-print-pro.php';
$front = $root . '/includes/Frontend.php';

define( 'ABSPATH', __DIR__ . '/' );

function ss_spp_221_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function add_shortcode() {}
function add_filter() {}
function add_action() {}
function get_permalink( $post_id ) {
	return 42 === (int) $post_id ? 'https://example.test/en/english-article/' : '';
}

$main_source  = file_get_contents( $main );
$front_source = file_get_contents( $front );

ss_spp_221_assert( false !== strpos( $main_source, "Version: 2.2.1" ), 'Plugin header version is 2.2.1.' );
ss_spp_221_assert( false === strpos( $main_source, 'vendor/autoload.php' ), 'No Composer vendor autoloader remains.' );
ss_spp_221_assert( false === strpos( $main_source, "includes/Pdf.php" ), 'No PDF renderer is loaded.' );
ss_spp_221_assert( false === strpos( $front_source, "'ebook'" ), 'Ebook is not an active frontend platform.' );
ss_spp_221_assert( false === strpos( $front_source, 'ss_ebook' ), 'No ebook query variable remains.' );
ss_spp_221_assert( false === strpos( $front_source, 'SS_SPP_PDF' ), 'No PDF renderer remains in the frontend.' );
ss_spp_221_assert( false === strpos( $front_source, 'maybe_render_ebook_pdf' ), 'No ebook request handler remains.' );

require_once $front;
$frontend = new SS_SPP_Frontend();
$method   = new ReflectionMethod( $frontend, 'maybe_handle_shortlink' );
$handler  = file( $front );
$body     = implode( '', array_slice( $handler, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );

ss_spp_221_assert( false === strpos( $body, 'resolve_share_post_id' ), 'Shortlink redirect does not remap its encoded translation through the default language.' );
ss_spp_221_assert( false !== strpos( $body, 'get_permalink( $post_id )' ), 'Shortlink redirect targets the exact post encoded in the URL.' );

echo "PASS: SS Share & Print Pro 2.2.1 regression checks\n";
