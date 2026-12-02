<?php
/**
 * Presentation compatibility with Jetpack SEO.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

/**
 * An external featured image is a featured-image candidate for Jetpack.
 * Leave already selected/custom images and native media priorities intact.
 */
function shongshoy_premium_jetpack_external_image( $images, $post_id, $args ) {
	if ( $images || ( isset( $args['from_thumbnail'] ) && ! $args['from_thumbnail'] )
		|| ! function_exists( 'shongshoy_core_get_external_featured_image_url' )
		|| (int) get_post_thumbnail_id( $post_id ) > 0 ) {
		return $images;
	}
	$url = esc_url_raw( shongshoy_core_get_external_featured_image_url( $post_id ), array( 'http', 'https' ) );
	if ( ! $url ) {
		return $images;
	}
	return array(
		array(
			'type' => 'image',
			'from' => 'thumbnail',
			'src'  => $url,
			'href' => get_permalink( $post_id ),
		),
	);
}
add_filter( 'jetpack_images_pre_get_images', 'shongshoy_premium_jetpack_external_image', 20, 3 );

/**
 * Resolve the same language-specific homepage URL used by the language switcher.
 */
function shongshoy_premium_home_seo_url( $url ) {
	if ( ! is_front_page() || is_paged() || ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_home_url' ) ) {
		return $url;
	}
	$language = pll_current_language( 'slug' );
	return $language ? ( pll_home_url( $language ) ?: $url ) : $url;
}
add_filter( 'jetpack_canonical_url', 'shongshoy_premium_home_seo_url', 20 );

add_filter( 'jetpack_open_graph_tags', static function ( $tags ) {
	if ( ! empty( $tags['og:url'] ) ) {
		$tags['og:url'] = shongshoy_premium_home_seo_url( $tags['og:url'] );
	}

	if ( ! empty( $tags['twitter:card'] ) && empty( $tags['twitter:image'] ) && empty( $tags['twitter:image:src'] )
		&& is_singular() && ! post_password_required() ) {
		$images = shongshoy_premium_jetpack_external_image( array(), get_queried_object_id(), array() );
		if ( $images ) {
			// Jetpack cannot infer dimensions for an external URL. Keep its chosen card type.
			$tags['twitter:image'] = $images[0]['src'];
		}
	}
	return $tags;
}, 20 );
