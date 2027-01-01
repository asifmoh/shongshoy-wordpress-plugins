<?php
/** Archive and search presentation. No post, term or plugin options are rewritten. */
defined( 'ABSPATH' ) || exit;

function shongshoy_hidden_category( $term ) {
	return 'category' === $term->taxonomy && 'uncategorized' === $term->slug;
}
add_filter( 'widget_categories_args', static function ( $args ) {
	$term = get_category_by_slug( 'uncategorized' );
	if ( $term ) $args['exclude'] = array_unique( array_merge( wp_parse_id_list( $args['exclude'] ?? array() ), array( $term->term_id ) ) );
	return $args;
} );

function shongshoy_clean_summary( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( '~<(script|style|nav|figure|table|pre)\b[^>]*>.*?</\1>~is', ' ', $text );
	$text = preg_replace( '~</(?:p|li|h[1-6]|div)>|<br\b[^>]*>~i', ' ', $text );
	$text = wp_strip_all_tags( strip_shortcodes( $text ), true );
	$text = preg_replace( '~\(\(.{0,1800}?\)\)|\[/?[a-zA-Z_][^\]]{0,300}\]|\[\s*(?:\d+|…|\.{3})\s*\]|https?://\S+~u', ' ', $text );
	return trim( (string) preg_replace( '/[\s\x{00a0}\x{200b}]+/u', ' ', (string) $text ) );
}

function shongshoy_card_summary( $id ) {
	$post = get_post( $id );
	if ( ! $post || post_password_required( $post ) ) return '';
	$text = shongshoy_clean_summary( $post->post_excerpt );
	if ( '' === $text ) $text = shongshoy_clean_summary( get_post_meta( $id, 'advanced_seo_description', true ) );
	if ( '' === $text ) $text = shongshoy_clean_summary( wp_html_excerpt( $post->post_content, 1600, '' ) );
	return wp_trim_words( $text, 28, '…' );
}

function shongshoy_card_image( $id, $size, $attributes ) {
	$html = get_the_post_thumbnail( $id, $size, $attributes );
	if ( $html || post_password_required( $id ) ) return $html;
	$src = function_exists( 'shongshoy_core_get_external_featured_image_url' ) ? shongshoy_core_get_external_featured_image_url( $id ) : '';
	if ( ! $src ) {
		$tags = new WP_HTML_Tag_Processor( (string) get_post_field( 'post_content', $id, 'raw' ) );
		while ( $tags->next_tag( 'img' ) ) {
			$candidate = (string) $tags->get_attribute( 'src' );
			if ( preg_match( '~^https://(?:www\.|assets\.)?shongshoy\.com/|^https://i[0-2]\.wp\.com/(?:www\.)?shongshoy\.com/~i', $candidate ) ) {
				$src = $candidate;
				break;
			}
		}
	}
	if ( ! $src ) {
		if ( ! is_search() ) return '';
		$src = get_parent_theme_file_uri( 'assets/pwa/icon-192.png' );
		$attributes['class'] = 'sj-brand-cover';
	}
	$tag = new WP_HTML_Tag_Processor( '<img alt="">' );
	$tag->next_tag( 'img' );
	$tag->set_attribute( 'src', esc_url_raw( $src, array( 'https', 'http' ) ) );
	foreach ( array( 'class', 'decoding', 'fetchpriority', 'loading' ) as $key ) {
		if ( isset( $attributes[ $key ] ) ) $tag->set_attribute( $key, $attributes[ $key ] );
	}
	if ( ! isset( $attributes['loading'] ) ) $tag->set_attribute( 'loading', 'lazy' );
	return $tag->get_updated_html();
}

// A responsive logo should not compete with the carousel for the LCP request.
add_filter( 'get_custom_logo', static function ( $html ) {
	if ( ! $html || ! is_front_page() ) return $html;
	$p = new WP_HTML_Tag_Processor( $html );
	if ( ! $p->next_tag( 'img' ) ) return $html;
	$p->remove_attribute( 'fetchpriority' );
	$p->set_attribute( 'loading', 'eager' );
	if ( $p->get_attribute( 'srcset' ) ) $p->set_attribute( 'sizes', '(max-width: 700px) min(320px,47vw), (max-width: 1020px) 42vw, 440px' );
	return $p->get_updated_html();
}, 99 );
