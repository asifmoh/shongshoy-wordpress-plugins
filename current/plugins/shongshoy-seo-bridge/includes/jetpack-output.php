<?php
namespace Shongshoy\SEOBridge;
defined( 'ABSPATH' ) || exit;
use WP_HTML_Tag_Processor;

function home_seo_url( $url ) {
	if ( ! is_front_page() || is_paged() || ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_home_url' ) ) return $url;
	// Language Core already localizes both Jetpack URLs on the homepage.
	$reader = 'Shongshoy\\Languages\\Reader';
	if ( false !== has_filter( 'jetpack_canonical_url', array( $reader, 'homeCanonical' ) )
		&& false !== has_filter( 'jetpack_open_graph_tags', array( $reader, 'metadata' ) ) ) return $url;
	$language = pll_current_language( 'slug' );
	return $language ? ( pll_home_url( $language ) ?: $url ) : $url;
}
add_filter( 'jetpack_canonical_url', __NAMESPACE__ . '\\home_seo_url', 20 );

function sj_public_image_url( $url ) {
	if ( ! is_string( $url ) || ! $url ) return $url;
	if ( function_exists( 'shongshoy_core_recover_upload' ) ) $url = shongshoy_core_recover_upload( $url );
	return preg_replace( '~^http://(img\.youtube\.com|i28\.servimg\.com)/~i', 'https://$1/', $url );
}
add_filter( 'jetpack_open_graph_tags', static function ( $tags ) {
	if ( ! is_array( $tags ) ) return $tags;
	if ( ! empty( $tags['og:url'] ) ) $tags['og:url'] = home_seo_url( $tags['og:url'] );
	foreach ( array( 'og:image', 'og:image:secure_url', 'twitter:image', 'twitter:image:src' ) as $key ) {
		if ( isset( $tags[ $key ] ) ) $tags[ $key ] = sj_public_image_url( $tags[ $key ] );
	}
	return $tags;
}, 999 );

// Jetpack 16.5 emits a graph using native attachment IDs. Enrich only its own
// Article node, never the entire head or a second SEO provider's output.
function sj_article_graph( $markup, $image ) {
	$prefix = '<script type="application/ld+json">';
	$trimmed = trim( $markup );
	if ( ! str_starts_with( $trimmed, $prefix ) || ! str_ends_with( $trimmed, '</script>' ) ) return $markup;
	$doc = json_decode( substr( $trimmed, strlen( $prefix ), -9 ), true );
	if ( ! is_array( $doc['@graph'] ?? null ) ) return $markup;
	foreach ( $doc['@graph'] as $i => $node ) {
		if ( 'Article' !== ( $node['@type'] ?? '' ) ) continue;
		$old = $node['image'] ?? '';
		$url = $old ? sj_public_image_url( $old ) : $image;
		if ( is_string( $url ) && str_contains( $url, '/2026/09/shongshoy-header-bn-1200x375-1.webp' ) && $image ) $url = $image;
		if ( is_string( $url ) && $url !== $old && preg_match( '~^https?://~i', $url ) ) $doc['@graph'][ $i ]['image'] = $url;
		if ( function_exists( 'ss_ed_dates' ) && ( $dates = ss_ed_dates( get_queried_object_id() ) ) ) {
			$doc['@graph'][ $i ]['datePublished'] = wp_date( DATE_ATOM, $dates['posted'] );
			$doc['@graph'][ $i ]['dateModified']  = wp_date( DATE_ATOM, $dates['updated'] );
		}
		if ( $node === $doc['@graph'][ $i ] ) return $markup;
		$json = wp_json_encode( $doc, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
		if ( $json ) return $prefix . $json . '</script>';
	}
	return $markup;
}
// A title card is a fallback. It must still match both this post and its current title.
// Metadata stores a digest, never an arbitrary path or an executable template.
function sj_share_card_url( $id ) {
	$card = get_post_meta( $id, '_ssb_share_card_1', true );
	if ( ! is_array( $card ) || ! preg_match( '/^[a-f0-9]{16}$/D', $card['key'] ?? '' )
		|| hash( 'sha256', (string) get_post_field( 'post_title', $id, 'raw' ) ) !== ( $card['title'] ?? null ) ) return '';
	$uploads = wp_get_upload_dir();
	$path    = '/shongshoy-social/' . (int) $id . '-' . $card['key'] . '.jpg';
	if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] )
		|| ! is_file( $uploads['basedir'] . $path ) ) return '';
	return esc_url_raw( $uploads['baseurl'] . $path, array( 'https' ) );
}

add_action( 'template_redirect', static function () {
	if ( ! is_singular( array( 'post', 'opinion', 'knowledgebase' ) ) || is_feed() || is_preview()
		|| post_password_required() || 'publish' !== get_post_status( get_queried_object_id() ) ) return;
	$emit = array( 'Automattic\\Jetpack\\SEO\\Schema_Builder', 'emit' );
	$priority = has_action( 'wp_head', $emit );
	if ( false === $priority || ! is_callable( $emit ) ) return;
	$id = get_queried_object_id();
	$image = function_exists( 'shongshoy_core_get_external_featured_image_url' ) ? shongshoy_core_get_external_featured_image_url( $id ) : '';
	$image = esc_url_raw( sj_public_image_url( $image ), array( 'http', 'https' ) );
	if ( ! $image ) {
		$source = get_the_post_thumbnail_url( $id, 'full' );
		if ( $source ) $image = sj_public_image_url( $source );
	}
	if ( ! $image ) {
		$tags = new WP_HTML_Tag_Processor( (string) get_post_field( 'post_content', $id, 'raw' ) );
		while ( $tags->next_tag( 'img' ) ) {
			$candidate = (string) $tags->get_attribute( 'src' );
			if ( preg_match( '~^https://(?:i[0-2]\.wp\.com/)?(?:(?:www|assets)\.)?shongshoy\.com/(?:wp-content/uploads/)?20[0-9]{2}/~i', $candidate ) ) {
				$image = esc_url_raw( sj_public_image_url( $candidate ), array( 'https' ) );
				break;
			}
		}
	}
	if ( ! $image && preg_match( '~https?://(?:(?:www|m)\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([a-zA-Z0-9_-]{11})(?![a-zA-Z0-9_-])~', (string) get_post_field( 'post_content', $id, 'raw' ), $video ) ) {
		$image = 'https://img.youtube.com/vi/' . $video[1] . '/0.jpg';
	}
	$card = false;
	if ( ! $image ) {
		$selected = get_post_meta( $id, '_ssb_article_photo_1', true );
		if ( is_string( $selected ) && preg_match( '~^https://eol\.jsc\.nasa\.gov/DatabaseImages/EO/lowres/[A-Za-z0-9_-]+/[A-Za-z0-9_-]+\.JPG$~iD', $selected )
			&& str_contains( (string) get_post_field( 'post_content', $id, 'raw' ), substr( $selected, 8 ) ) ) {
			$image = $selected;
		} else {
			$image = sj_share_card_url( $id );
			$card  = (bool) $image;
		}
	}
	add_filter( 'jetpack_open_graph_tags', static function ( $tags ) use ( $image, $id, $card ) {
		if ( ! is_array( $tags ) || $id !== get_queried_object_id() || ! doing_action( 'wp_head' ) ) return $tags;
		if ( function_exists( 'ss_ed_dates' ) && ( $dates = ss_ed_dates( $id ) ) ) {
			if ( isset( $tags['article:published_time'] ) ) $tags['article:published_time'] = wp_date( DATE_ATOM, $dates['posted'] );
			if ( isset( $tags['article:modified_time'] ) ) $tags['article:modified_time'] = wp_date( DATE_ATOM, $dates['updated'] );
		}
		if ( ! $image ) return $tags;
		$default = static fn( $url ) => is_string( $url ) && str_contains( $url, '/2026/09/shongshoy-header-bn-1200x375-1.webp' );
		if ( empty( $tags['og:image'] ) || $default( $tags['og:image'] ) ) {
			$tags['og:image'] = $image;
			unset( $tags['og:image:secure_url'], $tags['og:image:width'], $tags['og:image:height'], $tags['og:image:alt'] );
			if ( $card ) {
				$tags['og:image:width']  = '1200';
				$tags['og:image:height'] = '630';
				$tags['og:image:alt']    = wp_strip_all_tags( get_the_title( $id ) );
			}
		}
		foreach ( array( 'twitter:image', 'twitter:image:src' ) as $key ) {
			if ( isset( $tags[$key] ) && $default( $tags[$key] ) ) {
				$tags[$key] = $image;
				unset( $tags['twitter:image:alt'] );
				if ( $card ) $tags['twitter:image:alt'] = wp_strip_all_tags( get_the_title( $id ) );
			}
		}
		return $tags;
	}, 990 );
	if ( ! remove_action( 'wp_head', $emit, $priority ) ) return;
	add_action( 'wp_head', static function () use ( $emit, $image ) {
		ob_start();
		try {
			call_user_func( $emit );
		} finally {
			$markup = ob_get_clean();
		}
		echo sj_article_graph( $markup, $image ); // Jetpack HTML or re-encoded JSON with JSON_HEX_TAG.
	}, $priority );
}, 50 );

 // Match article lastmod to the same editorial date used in the byline and Article graph.
add_filter( 'jetpack_sitemap_url', static function( $tree, $id ) {
	if ( ! isset( $tree['url']['lastmod'] ) || ! function_exists( 'ss_ed_dates' ) || ! is_numeric( $id ) || (int) $id < 1 ) return $tree;
	$post = get_post( (int) $id );
	if ( $post && in_array( $post->post_type, array( 'post', 'knowledgebase', 'opinion' ), true ) && ( $dates = ss_ed_dates( $post ) ) ) {
		$tree['url']['lastmod'] = gmdate( 'c', $dates['updated'] );
	}
	return $tree;
}, 20, 2 );
