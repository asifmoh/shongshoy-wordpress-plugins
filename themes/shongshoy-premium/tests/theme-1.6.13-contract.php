<?php
/**
 * Static release checks that do not require a WordPress installation.
 */

$root = dirname( __DIR__ );
$read = static function ( $path ) use ( $root ) {
	$data = file_get_contents( $root . '/' . $path );
	if ( false === $data ) {
		fwrite( STDERR, "Unable to read {$path}\n" );
		exit( 1 );
	}
	return $data;
};

$search     = $read( 'inc/shongshoy-search.php' );
$template   = $read( 'search.php' );
$polylang   = $read( 'inc/shongshoy-polylang.php' );
$functions  = $read( 'functions.php' );
$bootstrap  = $read( 'inc/shongshoy/bootstrap.php' );
$image_cache = $read( 'inc/shongshoy/inc-home-image-cache.php' );
$seo = $read( 'inc/shongshoy/inc-seo-compatibility.php' );

$checks = array(
	'version metadata'              => false !== strpos( $read( 'style.css' ), 'Version: 1.6.13' ),
	'production CSS metadata'       => false !== strpos( $read( 'style.min.css' ), 'Version: 1.6.13' ),
	'RTL metadata'                  => false !== strpos( $read( 'style-rtl.css' ), 'Version: 1.6.13' ),
	'canonical RTL metadata'        => false !== strpos( $read( 'style.min-rtl.css' ), 'Version: 1.6.13' ),
	'legacy RTL metadata'           => false !== strpos( $read( 'style-rtl.min.css' ), 'Version: 1.6.13' ),
	'canonical RTL archive styles'  => false !== strpos( $read( 'style.min-rtl.css' ), '.ss-kb-archive-header' ),
	'Polylang API is authoritative' => strpos( $polylang, "pll_current_language( 'slug' )" ) < strpos( $polylang, 'shongshoy_premium_polylang_url_language();' ),
	'Bengali CSE default'           => false !== strpos( $search, "'bn' => '855cb588ef003492a'" ),
	'English CSE default'           => false !== strpos( $search, "'en' => '275d0926c84964460'" ),
	'CSE ID is validated'           => false !== strpos( $search, 'shongshoy_premium_sanitize_google_cse_id' ),
	'CSE only loads on search'      => false !== strpos( $search, '! is_search()' ),
	'CSE uses async strategy'       => false !== strpos( $search, "wp_script_add_data( \$handle, 'strategy', 'async' )" ),
	'search helper is loaded'       => false !== strpos( $functions, "'/inc/shongshoy-search.php'" ),
	'template has no hardcoded ID'  => false === strpos( $template, '855cb588ef003492a' ) && false === strpos( $template, '275d0926c84964460' ),
	'Customizer exposes CSE ID'     => false !== strpos( $polylang, "'shongshoy_premium_google_cse_id'" ),
	'author URLs are escaped'       => false !== strpos( $read( 'inc/template-tags.php' ), "esc_url( \$data['url'] )" ),
	'raw author href removed'       => false === strpos( $read( 'inc/template-tags.php' ), 'href="https://twitter.com/<?php the_author_meta' ),
	'editor fonts are local'        => false === strpos( $read( 'inc/core/class-colormag-enqueue-scripts.php' ), 'fonts.googleapis.com/css?family=Open+Sans' ),
	'legacy dark module unloaded'   => false === strpos( $read( 'inc/shongshoy/bootstrap.php' ), "'inc-darkmode.php'" ),
	'PWA availability gate'         => false !== strpos( $read( 'inc/shongshoy/bootstrap.php' ), 'function shongshoy_premium_pwa_enabled()' ),
	'no timestamp cache buster'     => false === strpos( $read( 'inc/meta-boxes/class-colormag-meta-boxes.php' ), 'array(), time()' ),
	'image cache module loaded'      => false !== strpos( $bootstrap, "'inc-home-image-cache.php'" ),
	'image work stays backgrounded' => false !== strpos( $image_cache, 'wp_schedule_single_event' ) && false !== strpos( $image_cache, 'BUILD_HOOK' ),
	'image downloads are bounded'   => false !== strpos( $image_cache, 'CURLOPT_RESOLVE' ) && false !== strpos( $image_cache, 'MAX_SOURCE_BYTES' ) && false !== strpos( $image_cache, 'MAX_PIXELS' ),
	'image output is responsive'    => false !== strpos( $image_cache, 'WP_HTML_Tag_Processor' ) && false !== strpos( $image_cache, "set_attribute( 'srcset'" ),
	'image cache is bounded'        => false !== strpos( $image_cache, 'MAX_ENTRIES' ) && false !== strpos( $image_cache, 'MAX_CACHE_BYTES' ) && false !== strpos( $image_cache, 'cleanup' ),
	'Jetpack featured image hook'   => false !== strpos( $seo, 'jetpack_images_pre_get_images' ) && false !== strpos( $seo, 'shongshoy_core_get_external_featured_image_url' ),
	'Jetpack language canonical'    => false !== strpos( $seo, 'jetpack_canonical_url' ) && false !== strpos( $seo, 'pll_home_url' ),
	'SEO compatibility is read-only' => ! preg_match( '/\b(?:add|update|delete)_(?:option|post_meta|term_meta)\s*\(/', $seo ),
	'no theme llms handler'         => false === strpos( $bootstrap . $seo, 'llms.txt' ),
	'breadcrumb is presentation'   => false === strpos( $read( 'inc/class-breadcrumb-trail.php' ), 'schema.org/BreadcrumbList' ),
);

$failed = array_keys( array_filter( $checks, static function ( $passed ) { return ! $passed; } ) );
if ( $failed ) {
	fwrite( STDERR, 'Failed: ' . implode( ', ', $failed ) . "\n" );
	exit( 1 );
}

echo 'Theme 1.6.13 contract checks passed: ' . count( $checks ) . "\n";
