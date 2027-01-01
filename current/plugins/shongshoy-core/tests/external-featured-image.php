<?php
/** Run against a local WordPress fixture with an external-only featured image. */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( 3 !== $argc ) {
	echo "Usage: php external-featured-image.php /path/to/wp-load.php POST_ID\n";
	exit;
}

require $argv[1];

$post = get_post( (int) $argv[2] );
if ( ! $post || ! function_exists( 'shongshoy_core_get_external_featured_image_url' ) ) {
	fwrite( STDERR, "Load Shongshoy Core and supply an external-image fixture post.\n" );
	exit( 2 );
}

$url = shongshoy_core_get_external_featured_image_url( $post->ID );
if ( ! $url || get_post_meta( $post->ID, '_thumbnail_id', true ) ) {
	fwrite( STDERR, "The fixture must have an external featured image and no native attachment.\n" );
	exit( 2 );
}

$GLOBALS['post'] = $post;
$checks = array(
	'Explicit post ID has a thumbnail' => has_post_thumbnail( $post->ID ),
	'Explicit post object has a thumbnail' => has_post_thumbnail( $post ),
	'Implicit current post has a thumbnail' => has_post_thumbnail(),
	'External image retains a real attachment ID of zero' => 0 === get_post_thumbnail_id( $post ),
	'Standard thumbnail HTML contains the external URL' => false !== strpos( get_the_post_thumbnail(), esc_url( $url ) ),
);
unset( $GLOBALS['post'] );
$checks['Missing current post has no thumbnail'] = ! has_post_thumbnail();

foreach ( $checks as $name => $passed ) {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $name . PHP_EOL;
}
exit( in_array( false, $checks, true ) ? 1 : 0 );
