<?php
/** Resolves the language of the current request or an explicit WordPress object. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Site_Identity_Context {
	public static function object_language( $object ) {
		if ( $object instanceof WP_Post ) {
			$object_id = wp_is_post_revision( $object ) ?: $object->ID;
			return Shongshoy_Polylang_Bridge::get_post_language( $object_id );
		}
		return $object instanceof WP_Term ? Shongshoy_Polylang_Bridge::get_term_language( $object->term_id ) : '';
	}

	public static function language( $object = null ) {
		if ( null === $object ) {
			if ( ! is_admin() && ! wp_doing_ajax() && did_action( 'parse_query' ) ) {
				$object = get_queried_object();
			} elseif ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
				$object = $GLOBALS['post'];
			}
		}

		$language = self::object_language( $object ) ?: Shongshoy_Polylang_Bridge::get_current_language();
		$language = apply_filters( 'shongshoy/site_identity/language', $language, $object );
		return is_string( $language ) ? sanitize_key( $language ) : '';
	}
}
