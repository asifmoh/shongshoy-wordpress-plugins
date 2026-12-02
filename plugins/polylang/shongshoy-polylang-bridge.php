<?php
/**
 * Stable bridge for Shongshoy plugins that need Polylang operations.
 *
 * This file intentionally contains no provider, queue, or translation-memory
 * logic. It is a small compatibility layer over public Polylang APIs.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;

final class Shongshoy_Polylang_Bridge {
	/**
	 * Returns identity including translated text and presentation data for a language.
	 */
	public static function site_identity( $language = '', $object = null ) {
		$language = is_string( $language ) ? sanitize_key( $language ) : '';
		$language = $language ?: Shongshoy_Site_Identity_Context::language( $object );
		return Shongshoy_Polylang_Site_Identity::for_language( $language );
	}

	/**
	 * Returns public switcher destinations as data. Existing themes render them.
	 * By default, missing translations are omitted on singular and term views.
	 */
	public static function switcher_data( array $args = array() ) {
		if ( ! function_exists( 'pll_the_languages' ) ) {
			return array();
		}
		$args = array_merge( array(
			'hide_if_empty'          => 0,
			'hide_current'           => 0,
			'hide_if_no_translation' => 1,
			'show_flags'             => 0,
			'show_names'             => 1,
		), $args, array( 'raw' => 1, 'echo' => 0 ) );
		$languages = pll_the_languages( $args );
		return is_array( $languages ) ? $languages : array();
	}

	/**
	 * Gets the language assigned to a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   Language field.
	 * @return string
	 */
	public static function get_post_language( $post_id, $field = 'slug' ) {
		return function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( absint( $post_id ), $field ) : '';
	}

	/**
	 * Gets the translated post ID in a target language.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Target language slug.
	 * @return int
	 */
	public static function get_translated_post_id( $post_id, $lang ) {
		return function_exists( 'pll_get_post' ) ? (int) pll_get_post( absint( $post_id ), sanitize_key( $lang ) ) : 0;
	}

	/**
	 * Gets every post in a translation relationship.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_post_translations( $post_id ) {
		if ( ! function_exists( 'pll_get_post_translations' ) ) {
			return array();
		}

		$translations = pll_get_post_translations( absint( $post_id ) );
		return self::clean_relationship( is_array( $translations ) ? $translations : array() );
	}

	/**
	 * Assigns a language to a post through Polylang's public API.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language slug.
	 * @return bool
	 */
	public static function set_post_language( $post_id, $lang ) {
		if ( ! function_exists( 'pll_set_post_language' ) ) {
			return false;
		}

		$post_id = absint( $post_id );
		$lang    = sanitize_key( $lang );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! self::language_exists( $lang ) ) {
			return false;
		}

		pll_set_post_language( $post_id, $lang );
		return $lang === self::get_post_language( $post_id );
	}

	/**
	 * Links translated posts by language slug.
	 *
	 * @param array $translations Array of lang => post ID.
	 * @return bool
	 */
	public static function save_post_translations( array $translations ) {
		if ( ! function_exists( 'pll_save_post_translations' ) ) {
			return false;
		}

		$clean = self::clean_relationship( $translations );

		if ( count( $clean ) !== count( $translations ) || count( $clean ) < 2 ) {
			return false;
		}
		if ( is_wp_error( self::validate_post_translation_relationship( $clean ) ) ) {
			return false;
		}

		foreach ( $clean as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) || array_diff_assoc( self::get_post_translations( $id ), $clean ) ) {
				return false;
			}
		}
		pll_save_post_translations( $clean );
		$anchor = (int) reset( $clean );
		$saved  = self::get_post_translations( $anchor );

		foreach ( $clean as $lang => $post_id ) {
			if ( empty( $saved[ $lang ] ) || $post_id !== (int) $saved[ $lang ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Gets the translated term ID in a target language.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $lang    Target language slug.
	 * @return int
	 */
	public static function get_translated_term_id( $term_id, $lang ) {
		return function_exists( 'pll_get_term' ) ? (int) pll_get_term( absint( $term_id ), sanitize_key( $lang ) ) : 0;
	}

	/**
	 * Gets every term in a translation relationship.
	 *
	 * @param int $term_id Term ID.
	 * @return array
	 */
	public static function get_term_translations( $term_id ) {
		if ( ! function_exists( 'pll_get_term_translations' ) ) {
			return array();
		}

		$translations = pll_get_term_translations( absint( $term_id ) );
		return self::clean_relationship( is_array( $translations ) ? $translations : array() );
	}

	/**
	 * Assigns a language to a term through Polylang's public API.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $lang    Language slug.
	 * @return bool
	 */
	public static function set_term_language( $term_id, $lang ) {
		if ( ! function_exists( 'pll_set_term_language' ) ) {
			return false;
		}

		$term_id = absint( $term_id );
		$lang    = sanitize_key( $lang );
		if ( ! $term_id || ! current_user_can( 'edit_term', $term_id ) || ! self::language_exists( $lang ) ) {
			return false;
		}

		pll_set_term_language( $term_id, $lang );
		return $lang === self::get_term_language( $term_id );
	}

	/**
	 * Links translated terms by language slug.
	 *
	 * @param array $translations Array of lang => term ID.
	 * @return bool
	 */
	public static function save_term_translations( array $translations ) {
		if ( ! function_exists( 'pll_save_term_translations' ) ) {
			return false;
		}

		$clean = self::clean_relationship( $translations );

		if ( count( $clean ) !== count( $translations ) || count( $clean ) < 2 ) {
			return false;
		}
		if ( is_wp_error( self::validate_term_translation_relationship( $clean ) ) ) {
			return false;
		}

		foreach ( $clean as $id ) {
			if ( ! current_user_can( 'edit_term', $id ) || array_diff_assoc( self::get_term_translations( $id ), $clean ) ) {
				return false;
			}
		}
		pll_save_term_translations( $clean );
		$anchor = (int) reset( $clean );
		$saved  = self::get_term_translations( $anchor );

		foreach ( $clean as $lang => $term_id ) {
			if ( empty( $saved[ $lang ] ) || $term_id !== (int) $saved[ $lang ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Gets the language assigned to a term.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $field Language field.
	 * @return string
	 */
	public static function get_term_language( $term_id, $field = 'slug' ) {
		return function_exists( 'pll_get_term_language' ) ? (string) pll_get_term_language( absint( $term_id ), $field ) : '';
	}

	/**
	 * Lists configured languages.
	 *
	 * @param string $field Language field.
	 * @return array
	 */
	public static function list_languages( $field = 'slug' ) {
		if ( ! function_exists( 'pll_languages_list' ) || ! did_action( 'pll_pre_init' ) ) {
			return array();
		}

		$languages = pll_languages_list( array( 'fields' => $field ) );
		return is_array( $languages ) ? $languages : array();
	}

	/**
	 * Lists configured languages with the fields needed by Shongshoy tools.
	 *
	 * @return array
	 */
	public static function language_details() {
		if ( ! function_exists( 'pll_languages_list' ) || ! did_action( 'pll_pre_init' ) ) {
			return array();
		}

		$objects = pll_languages_list( array( 'fields' => '' ) );
		$details = array();
		foreach ( is_array( $objects ) ? $objects : array() as $language ) {
			if ( ! is_object( $language ) || empty( $language->slug ) ) {
				continue;
			}

			$slug = sanitize_key( $language->slug );
			$details[ $slug ] = array(
				'slug'   => $slug,
				'name'   => isset( $language->name ) ? sanitize_text_field( $language->name ) : $slug,
				'locale' => isset( $language->locale ) ? sanitize_text_field( $language->locale ) : $slug,
				'w3c'    => isset( $language->w3c ) ? sanitize_text_field( $language->w3c ) : str_replace( '_', '-', $slug ),
			);
		}

		return $details;
	}

	/**
	 * Returns whether a configured language exists.
	 *
	 * @param string $lang Language slug.
	 * @return bool
	 */
	public static function language_exists( $lang ) {
		$lang = sanitize_key( $lang );
		return '' !== $lang && array_key_exists( $lang, self::language_details() );
	}

	/**
	 * Returns whether Polylang manages a post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function is_translated_post_type( $post_type ) {
		return function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( sanitize_key( $post_type ) );
	}

	/**
	 * Returns whether Polylang manages a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	public static function is_translated_taxonomy( $taxonomy ) {
		return function_exists( 'pll_is_translated_taxonomy' ) && pll_is_translated_taxonomy( sanitize_key( $taxonomy ) );
	}

	/**
	 * Gets the current language.
	 *
	 * @param string $field Language field.
	 * @return string
	 */
	public static function get_current_language( $field = 'slug' ) {
		return function_exists( 'pll_current_language' ) ? (string) pll_current_language( $field ) : '';
	}

	/**
	 * Gets a language-specific home URL.
	 *
	 * @param string $lang Language slug.
	 * @return string
	 */
	public static function get_home_url( $lang = '' ) {
		return function_exists( 'pll_home_url' ) ? (string) pll_home_url( sanitize_key( $lang ) ) : home_url( '/' );
	}

	/**
	 * Gets the default language.
	 *
	 * @param string $field Language field.
	 * @return string
	 */
	public static function get_default_language( $field = 'slug' ) {
		return function_exists( 'pll_default_language' ) ? (string) pll_default_language( $field ) : '';
	}

	/**
	 * Performs a read-only sanity check for a post translation set.
	 *
	 * @param array $translations Array of lang => post ID.
	 * @return true|WP_Error
	 */
	public static function validate_post_translation_relationship( array $translations ) {
		if ( ! $translations || count( $translations ) !== count( self::clean_relationship( $translations ) ) ) {
			return new WP_Error( 'invalid_translation_relationship', __( 'The translation relationship contains invalid language or object identifiers.', 'polylang' ) );
		}
		$seen_posts = array();
		$post_type  = '';

		foreach ( $translations as $lang => $post_id ) {
			$lang    = sanitize_key( $lang );
			$post_id = absint( $post_id );

			if ( ! $lang || ! $post_id || ! get_post( $post_id ) ) {
				return new WP_Error( 'invalid_translation_post', __( 'A translation relationship references a missing or invalid post.', 'polylang' ) );
			}

			if ( isset( $seen_posts[ $post_id ] ) ) {
				return new WP_Error( 'duplicate_translation_post', __( 'A translation relationship contains the same post more than once.', 'polylang' ) );
			}

			$seen_posts[ $post_id ] = true;

			$actual_language = self::get_post_language( $post_id );
			if ( $actual_language !== $lang ) {
				return new WP_Error( 'translation_language_mismatch', __( 'A translation relationship language does not match the post language.', 'polylang' ) );
			}

			$current_post_type = get_post_type( $post_id );
			if ( '' === $post_type ) {
				$post_type = (string) $current_post_type;
			} elseif ( $post_type !== $current_post_type ) {
				return new WP_Error( 'translation_post_type_mismatch', __( 'A translation relationship contains different post types.', 'polylang' ) );
			}
		}

		return true;
	}

	/**
	 * Performs a read-only sanity check for a term translation set.
	 *
	 * @param array $translations Array of lang => term ID.
	 * @return true|WP_Error
	 */
	public static function validate_term_translation_relationship( array $translations ) {
		if ( ! $translations || count( $translations ) !== count( self::clean_relationship( $translations ) ) ) {
			return new WP_Error( 'invalid_translation_relationship', __( 'The translation relationship contains invalid language or object identifiers.', 'polylang' ) );
		}
		$seen_terms = array();
		$taxonomy   = '';

		foreach ( $translations as $lang => $term_id ) {
			$lang    = sanitize_key( $lang );
			$term_id = absint( $term_id );
			$term    = $term_id ? get_term( $term_id ) : null;

			if ( ! $lang || ! $term_id || ! $term || is_wp_error( $term ) ) {
				return new WP_Error( 'invalid_translation_term', __( 'A translation relationship references a missing or invalid term.', 'polylang' ) );
			}
			if ( isset( $seen_terms[ $term_id ] ) ) {
				return new WP_Error( 'duplicate_translation_term', __( 'A translation relationship contains the same term more than once.', 'polylang' ) );
			}

			$seen_terms[ $term_id ] = true;
			if ( self::get_term_language( $term_id ) !== $lang ) {
				return new WP_Error( 'term_language_mismatch', __( 'A translation relationship language does not match the term language.', 'polylang' ) );
			}

			if ( '' === $taxonomy ) {
				$taxonomy = (string) $term->taxonomy;
			} elseif ( $taxonomy !== $term->taxonomy ) {
				return new WP_Error( 'translation_taxonomy_mismatch', __( 'A translation relationship contains different taxonomies.', 'polylang' ) );
			}
		}

		return true;
	}

	/**
	 * Normalizes a relationship without mutating it.
	 *
	 * @param array $translations Raw relationship.
	 * @return array
	 */
	private static function clean_relationship( array $translations ) {
		$clean = array();
		foreach ( $translations as $lang => $post_id ) {
			if ( ! is_string( $lang ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $lang )
				|| ( ! is_int( $post_id ) && ( ! is_string( $post_id ) || ! ctype_digit( $post_id ) ) ) || (int) $post_id < 1 ) {
				continue;
			}
			$clean[ $lang ] = (int) $post_id;
		}

		return $clean;
	}
}
