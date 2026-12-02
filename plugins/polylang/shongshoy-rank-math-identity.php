<?php
/** Optional Rank Math adapter. Never writes post meta or global SEO settings. */
defined( 'ABSPATH' ) || exit;
final class Shongshoy_Rank_Math_Identity {
	public static function init() {
		add_filter( 'rank_math/frontend/description', array( 'Shongshoy_Polylang_Site_Identity', 'filter_rank_math_description' ), 999 );
		add_filter( 'rank_math/json_ld', array( 'Shongshoy_Polylang_Site_Identity', 'filter_json_ld' ), 999 );
		add_filter( 'rank_math/replacements', array( __CLASS__, 'replacements' ), 999, 2 );
		add_filter( 'rank_math/replacements/non_cacheable', array( __CLASS__, 'non_cacheable' ) );
		add_filter( 'rank_math/vars/replacements', array( __CLASS__, 'preview_variables' ), 999 );
		add_filter( 'rank_math/opengraph/facebook/og_site_name', array( __CLASS__, 'site_name' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'editor_assets' ), 100 );
	}
	private static function identity( $object = null ) {
		return Shongshoy_Polylang_Bridge::site_identity( '', $object );
	}
	public static function replacements( $values, $object = null ) {
		if ( ! is_array( $values ) ) { return $values; }
		$identity = self::identity( $object );
		$fields = array( '%sitename%' => 'title', '%sitedesc%' => 'tagline' );
		foreach ( $values as $key => $value ) {
			$normalized = is_string( $key ) ? strtolower( $key ) : '';
			if ( isset( $fields[ $normalized ] ) ) { $values[ $key ] = wp_strip_all_tags( $identity[ $fields[ $normalized ] ], true ); }
		}
		return $values;
	}
	public static function non_cacheable( $values ) {
		return is_array( $values ) ? array_values( array_unique( array_merge( $values, array( 'sitename', 'sitedesc' ) ) ) ) : $values;
	}
	public static function preview_variables( $values ) {
		if ( ! is_array( $values ) ) { return $values; }
		$identity = self::identity();
		foreach ( array( 'sitename' => 'title', 'sitedesc' => 'tagline' ) as $key => $field ) {
			if ( isset( $values[ $key ] ) && is_array( $values[ $key ] ) ) { $values[ $key ]['example'] = wp_strip_all_tags( $identity[ $field ], true ); }
		}
		return $values;
	}
	public static function site_name( $name ) {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return $name; }
		return self::identity()['title'];
	}
	public static function editor_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! wp_script_is( 'rank-math-editor', 'enqueued' ) ) { return; }
		$post = get_post();
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
		$stored = get_option( Shongshoy_Polylang_Site_Identity::OPTION_NAME, array() );
		$identities = array();
		foreach ( is_array( $stored ) ? array_keys( $stored ) : array() as $lang ) {
			if ( ! is_string( $lang ) ) { continue; }
			$item = Shongshoy_Polylang_Site_Identity::for_language( $lang );
			$identities[ $lang ] = array( 'title' => wp_strip_all_tags( $item['title'], true ), 'tagline' => wp_strip_all_tags( $item['tagline'], true ) );
		}
		$handle = 'shongshoy-rank-math-identity';
		wp_enqueue_script( $handle, plugin_dir_url( POLYLANG_FILE ) . 'assets/rank-math-identity.js', array( 'rank-math-editor', 'wp-data', 'wp-dom-ready' ), SHONGSHOY_POLYLANG_CORE_VERSION, true );
		wp_add_inline_script( $handle, 'window.ShongshoyRankMathIdentity = ' . wp_json_encode( array( 'language' => Shongshoy_Site_Identity_Context::language( $post ), 'identities' => $identities ) ) . ';', 'before' );
	}
}
Shongshoy_Rank_Math_Identity::init();
