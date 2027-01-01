<?php
defined( 'ABSPATH' ) || exit;
function shongshoy_core_recover_upload( $url ) {
	if ( ! is_string( $url ) || ! $url ) return $url;
	if ( preg_match( '~^https?://(?:i[0-2]\.wp\.com/)?www\.shongshoy\.com/wp-content/uploads/2018/02/(philosophy-|Sofa-min)\.jpg(?:\?|$)~', $url, $parts ) ) {
		return 'https://assets.shongshoy.com/2018/02/' . $parts[1] . '.jpg';
	}
	return $url;
}
add_filter( 'wp_get_attachment_url', 'shongshoy_core_recover_upload', 20 );
add_filter( 'post_thumbnail_html', static function ( $html ) {
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) || is_admin() || ! preg_match( '~2018/02/(?:philosophy-|Sofa-min)\.jpg~', (string) $html ) ) return $html;
	$p = new WP_HTML_Tag_Processor( $html );
	if ( $p->next_tag( 'img' ) ) {
		$source = $p->get_attribute( 'src' );
		if ( $source && shongshoy_core_recover_upload( $source ) !== $source ) {
			$p->set_attribute( 'src', shongshoy_core_recover_upload( $source ) );
			$p->remove_attribute( 'srcset' );
			$p->remove_attribute( 'sizes' );
		}
	}
	return $p->get_updated_html();
}, 25 );

