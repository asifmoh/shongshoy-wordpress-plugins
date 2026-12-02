<?php

declare( strict_types=1 );

$root   = dirname( __DIR__ );
$source = file_get_contents( $root . '/shongshoy-core.php' );
$compat = file_get_contents( $root . '/includes/class-seo-compatibility.php' );
$script = file_get_contents( $root . '/assets/js/core-toc.js' );

if ( false === $source || false === $script || false === $compat ) {
	fwrite( STDERR, "Unable to read Core 1.5.7 sources.\n" );
	exit( 1 );
}

$checks = array(
	'plugin version is 1.5.7' => strpos( $source, 'Version: 1.5.7' ) !== false,
	'constant version is 1.5.7' => strpos( $source, "SHONGSHOY_CORE_VERSION', '1.5.7'" ) !== false,
	'legacy external-image keys remain supported' => strpos( $source, "'ss_external_featured_image'" ) !== false,
	'Rank Math Open Graph image compatibility stays available' => strpos( $compat, "rank_math/opengraph/facebook/image" ) !== false,
	'Rank Math Twitter image compatibility stays available' => strpos( $compat, "rank_math/opengraph/twitter/image" ) !== false,
	'Unicode TOC identifiers have a dedicated normalizer' => strpos( $source, 'function toc_normalize_id' ) !== false,
	'Bengali TOC IDs are not generated with sanitize_title' => strpos( $source, 'sanitize_title( $text )' ) === false,
	'old footer script hook is removed' => strpos( $source, "add_action( 'wp_footer', array( \$this, 'toc_script' )" ) === false,
	'versioned TOC JavaScript is enqueued' => strpos( $source, "assets/js/core-toc.js" ) !== false,
	'raw Unicode fragments are resolved first' => strpos( $script, 'getElementById(fragment)' ) !== false,
	'encoded legacy fragments retain a fallback' => strpos( $script, 'getElementById(decodeURIComponent(fragment))' ) !== false,
	'history preserves the actual fragment' => strpos( $script, "pushState(null, '', link.getAttribute('href'))" ) !== false,
	'partial text settings preserve stored values' => strpos( $source, "\$_POST[ \$key ] ?? \$new[ \$key ]" ) !== false,
	'TOC minimum has an explicit bound' => strpos( $source, "min( 20, absint( \$_POST['toc_min_headings']" ) !== false,
	'TOC offset has an explicit bound' => strpos( $source, "min( 240, absint( \$_POST['toc_scroll_offset']" ) !== false,
	'internal-link limit has an explicit bound' => strpos( $source, "min( 20, absint( \$_POST['internal_links_max']" ) !== false,
	'external image input is validated before save' => strpos( $source, "! \$this->is_public_url( \$url )" ) !== false,
	'About This Article remains Core-owned' => strpos( $source, "const ABOUT_MODE" ) !== false,
	'Preferred Sources remains Core-owned' => strpos( $source, "const PREFERRED_SOURCES_META" ) !== false,
	'bilingual author metadata remains Core-owned' => strpos( $source, "const AUTHOR_NAME_EN" ) !== false,
);

$failed = array_keys( array_filter( $checks, static function ( $passed ) {
	return ! $passed;
} ) );

if ( $failed ) {
	fwrite( STDERR, "FAILED:\n- " . implode( "\n- ", $failed ) . "\n" );
	exit( 1 );
}

echo 'PASS: ' . count( $checks ) . " Core 1.5.7 contract checks\n";
