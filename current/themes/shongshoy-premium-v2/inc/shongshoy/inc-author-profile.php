<?php
/**
 * Shared author profile data for public author archives and account views.
 *
 * This layer is theme-owned. The optional Shongshoy Core author fields are
 * read when available, but the theme remains usable without that plugin.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ss_theme_author_language' ) ) {
	function ss_theme_author_language( $language = '' ) {
		$language = sanitize_key( (string) $language );
		if ( '' === $language && function_exists( 'shongshoy_premium_polylang_language' ) ) {
			$language = shongshoy_premium_polylang_language();
		}

		if ( false !== strpos( $language, '_' ) || false !== strpos( $language, '-' ) ) {
			$language = preg_split( '/[_-]/', $language )[0];
		}

		return $language ? $language : 'en';
	}
}

if ( ! function_exists( 'ss_theme_author_user' ) ) {
	function ss_theme_author_user( $user_id = 0 ) {
		$user_id = absint( $user_id );
		if ( $user_id > 0 ) {
			$user = get_user_by( 'id', $user_id );
		} else {
			$user = get_queried_object();
			if ( ! $user instanceof WP_User ) {
				$user = wp_get_current_user();
			}
		}

		return $user instanceof WP_User ? $user : null;
	}
}

if ( ! function_exists( 'ss_theme_author_meta_first' ) ) {
	function ss_theme_author_meta_first( $user_id, $keys ) {
		foreach ( (array) $keys as $key ) {
			$value = get_user_meta( $user_id, $key, true );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}

		return '';
	}
}

if ( ! function_exists( 'ss_theme_author_name' ) ) {
	function ss_theme_author_name( $user_id = 0, $language = '' ) {
		$user = ss_theme_author_user( $user_id );
		if ( ! $user ) {
			return '';
		}

		$language = ss_theme_author_language( $language );
		if ( 'bn' === $language ) {
			$name = ss_theme_author_meta_first( $user->ID, array( 'ss_display_name_bn', '_ss_author_name_bn' ) );
		} elseif ( 'hi' === $language ) {
			$name = ss_theme_author_meta_first( $user->ID, array( 'ss_display_name_hi', '_ss_author_name_hi' ) );
		} else {
			$name = ss_theme_author_meta_first( $user->ID, array( 'ss_display_name_en', '_ss_author_name_en' ) );
		}

		return $name ? $name : $user->display_name;
	}
}

if ( ! function_exists( 'ss_theme_author_bio' ) ) {
	function ss_theme_author_bio( $user_id = 0, $language = '' ) {
		$user = ss_theme_author_user( $user_id );
		if ( ! $user ) {
			return '';
		}

		$language = ss_theme_author_language( $language );
		$keys     = 'bn' === $language
			? array( 'ss_author_bio_bn', '_ss_author_bio_bn' )
			: array( 'ss_author_bio_en', '_ss_author_bio_en' );
		$bio      = ss_theme_author_meta_first( $user->ID, $keys );

		if ( '' === $bio ) {
			$bio = ss_theme_author_meta_first( $user->ID, array( 'ss_short_bio' ) );
		}
		if ( '' === $bio ) {
			$bio = (string) $user->description;
		}

		return trim( $bio );
	}
}

if ( ! function_exists( 'ss_theme_author_topics' ) ) {
	function ss_theme_author_topics( $user_id = 0 ) {
		$user = ss_theme_author_user( $user_id );
		if ( ! $user ) {
			return array();
		}

		$topics  = get_user_meta( $user->ID, 'ss_topics', true );
		$choices = function_exists( 'ss_auth_topic_choices' ) ? ss_auth_topic_choices() : array();
		$labels  = array();

		foreach ( (array) $topics as $topic ) {
			$topic = sanitize_key( $topic );
			if ( '' !== $topic ) {
				$labels[] = isset( $choices[ $topic ] ) ? $choices[ $topic ] : ucwords( str_replace( '-', ' ', $topic ) );
			}
		}

		return array_values( array_unique( $labels ) );
	}
}

if ( ! function_exists( 'ss_theme_author_profile' ) ) {
	function ss_theme_author_profile( $user_id = 0, $language = '' ) {
		$user = ss_theme_author_user( $user_id );
		if ( ! $user ) {
			return array();
		}

		$opinion_count = post_type_exists( 'opinion' ) ? count_user_posts( $user->ID, 'opinion', true ) : 0;

		return array(
			'user'       => $user,
			'id'         => (int) $user->ID,
			'name'       => ss_theme_author_name( $user->ID, $language ),
			'bio'        => ss_theme_author_bio( $user->ID, $language ),
			'country'    => ss_theme_author_meta_first( $user->ID, array( 'ss_country' ) ),
			'profession' => ss_theme_author_meta_first( $user->ID, array( 'ss_profession' ) ),
			'topics'     => ss_theme_author_topics( $user->ID ),
			'website'    => esc_url( $user->user_url ),
			'articles'   => (int) count_user_posts( $user->ID, 'post', true ),
			'opinions'   => (int) $opinion_count,
		);
	}
}

if ( ! function_exists( 'ss_theme_author_ui' ) ) {
	function ss_theme_author_ui( $key, $fallback = '' ) {
		return function_exists( 'shongshoy_premium_polylang_ui_text' )
			? shongshoy_premium_polylang_ui_text( $key, $fallback )
			: $fallback;
	}
}
