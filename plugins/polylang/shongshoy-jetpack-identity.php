<?php
/** Supplies localized defaults to the provider that already renders the tags. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Language_Jetpack_Identity {
	public static function init() {
		if ( ! defined( 'JETPACK__VERSION' ) || version_compare( JETPACK__VERSION, '16.4', '<' ) ) {
			return;
		}
		add_filter( 'jetpack_seo_meta_tags', array( __CLASS__, 'homepage_description' ), 15 );
		add_filter( 'jetpack_open_graph_tags', array( __CLASS__, 'social_identity' ), 15 );
		add_filter( 'jetpack_canonical_url', array( __CLASS__, 'homepage_url' ), 15 );
	}

	public static function homepage_url( $url ) {
		if ( ! is_string( $url ) || ! $url || ! is_front_page() || is_paged() ) {
			return $url;
		}
		$language = Shongshoy_Polylang_Bridge::get_current_language();
		$home = $language ? Shongshoy_Polylang_Bridge::get_home_url( $language ) : '';
		$default = Shongshoy_Polylang_Bridge::get_default_language();
		$base = $default ? Shongshoy_Polylang_Bridge::get_home_url( $default ) : '';
		// Respect explicit canonicals and existing query parameters.
		return $home && $base && untrailingslashit( $url ) === untrailingslashit( $base ) ? $home : $url;
	}

	private static function homepage_identity_description( $description ) {
		if ( ! is_string( $description ) || ! is_front_page() || is_paged() || ! class_exists( 'Jetpack_SEO_Utils', false )
			|| Jetpack_SEO_Utils::get_front_page_meta_description() ) {
			return $description;
		}
		if ( is_singular() && class_exists( 'Jetpack_SEO_Posts', false ) && Jetpack_SEO_Posts::get_post_custom_description( get_queried_object() ) ) {
			return $description;
		}
		$language = Shongshoy_Polylang_Bridge::get_current_language();
		$identity = Shongshoy_Polylang_Bridge::site_identity( $language );
		if ( $language && $identity['description'] && ( '' === $description || trim( $description ) === trim( get_bloginfo( 'description' ) ) ) ) {
			return $identity['description'];
		}
		return $description;
	}

	public static function homepage_description( $tags ) {
		if ( is_array( $tags ) && isset( $tags['description'] ) ) {
			$tags['description'] = self::homepage_identity_description( $tags['description'] );
		}
		return $tags;
	}

	public static function social_identity( $tags ) {
		if ( ! is_array( $tags ) ) {
			return $tags;
		}
		if ( ! empty( $tags['og:url'] ) ) {
			$tags['og:url'] = self::homepage_url( $tags['og:url'] );
		}
		if ( isset( $tags['og:description'] ) ) {
			$tags['og:description'] = self::homepage_identity_description( $tags['og:description'] );
		}
		// Jetpack obtains its site name from get_bloginfo(), already localized by the identity adapter.
		return $tags;
	}
}

add_action( 'plugins_loaded', array( 'Shongshoy_Language_Jetpack_Identity', 'init' ), 12 );
