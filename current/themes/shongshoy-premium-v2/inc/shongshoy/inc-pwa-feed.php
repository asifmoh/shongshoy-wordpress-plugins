<?php
/** Public posts only. Seek by publication date and ID instead of growing offsets. */
defined( 'ABSPATH' ) || exit;

function shongshoy_app_cursor( WP_Post $post ) {
	return str_replace( array( '-', ':', ' ' ), '', $post->post_date ) . '-' . (int) $post->ID;
}

function shongshoy_app_batch( $cursor, $exclude, $limit ) {
	global $wpdb;
	$query = new WP_Query();
	$args = shongshoy_premium_polylang_query_args( array(
		'post_type'              => 'post',
		'post_status'            => 'publish',
		'has_password'           => false,
		'posts_per_page'         => $limit + 1,
		'ignore_sticky_posts'    => true,
		'post__not_in'           => $exclude ? array( (int) $exclude ) : array(),
		'no_found_rows'          => true,
		'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
		'update_post_meta_cache' => false,
	) );
	$seek = null;
	if ( $cursor ) {
		$seek = static function ( $where, $current ) use ( $wpdb, $query, $cursor ) {
			if ( $query !== $current ) return $where;
			$table = $wpdb->posts;
			return $where . $wpdb->prepare(
				" AND ($table.post_date < %s OR ($table.post_date = %s AND $table.ID < %d))",
				$cursor[0], $cursor[0], $cursor[1]
			);
		};
		add_filter( 'posts_where', $seek, 22, 2 );
	}
	try {
		$rows = $query->query( $args );
	} finally {
		if ( $seek ) remove_filter( 'posts_where', $seek, 22 );
	}
	$more = count( $rows ) > $limit;
	if ( $more ) array_pop( $rows );
	return array( $rows, $more ? shongshoy_app_cursor( end( $rows ) ) : '' );
}

function shongshoy_app_page() {
	if ( 'feed' !== ( $_GET['shongshoy_pwa'] ?? null ) ) return;
	$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
	if ( $path !== wp_parse_url( shongshoy_pwa_home_url(), PHP_URL_PATH ) ) return;
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'X-Content-Type-Options: nosniff' );
	if ( ! shongshoy_premium_pwa_enabled() ) wp_send_json_error( null, 404 );
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		header( 'Allow: GET' );
		wp_send_json_error( null, 405 );
	}
	$cursor = $_GET['before_post'] ?? '';
	$exclude = $_GET['skip_pick'] ?? '0';
	if ( ! is_string( $cursor ) || ! preg_match( '/^([0-9]{14})-([1-9][0-9]{0,17})$/D', $cursor, $matches )
		|| ! is_string( $exclude ) || ! preg_match( '/^[0-9]{1,18}$/D', $exclude ) ) {
		wp_send_json_error( null, 400 );
	}
	$date = DateTimeImmutable::createFromFormat( '!YmdHis', $matches[1], new DateTimeZone( 'UTC' ) );
	if ( ! $date || $date->format( 'YmdHis' ) !== $matches[1] ) wp_send_json_error( null, 400 );
	list( $posts, $next ) = shongshoy_app_batch( array( $date->format( 'Y-m-d H:i:s' ), (int) $matches[2] ), (int) $exclude, 10 );
	if ( $posts ) update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
	$items = array();
	foreach ( $posts as $item ) {
		if ( 'publish' !== $item->post_status || '' !== $item->post_password || 'post' !== $item->post_type ) continue;
		$markup = get_the_post_thumbnail( $item, 'medium', array(
			'loading' => 'lazy', 'decoding' => 'async', 'alt' => '', 'sizes' => '96px',
			'data-ss-image-slot' => 'pwa-small', 'data-ss-target-width' => 200,
		) );
		$image = '';
		if ( $markup ) {
			$tags = new WP_HTML_Tag_Processor( $markup );
			if ( $tags->next_tag( 'img' ) ) $image = esc_url_raw( (string) $tags->get_attribute( 'src' ), array( 'http', 'https' ) );
		}
		$items[] = array(
			'id'    => (int) $item->ID,
			'url'   => esc_url_raw( get_permalink( $item ) ),
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $item ) ?: get_the_date( '', $item ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'date'  => shongshoy_local_number( get_the_date( '', $item ) ),
			'iso'   => get_the_date( DATE_W3C, $item ),
			'image' => $image,
		);
	}
	wp_send_json_success( array( 'items' => $items, 'next' => $next, 'language' => shongshoy_premium_polylang_language() ) );
}
add_action( 'parse_request', 'shongshoy_app_page', 3 );
