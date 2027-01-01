<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbData {
	private $category_icons = null;
	private $article_urls = array();
	private $term_urls = array();
	private $primed_tree = array();
	public function base_url( $lang = '' ) {
		$slug = trim( sanitize_title( $this->settings()['base_slug'] ), '/' );
		$lang   = $this->requested_language( $lang, false );
		$prefix = $this->language_url_prefix( $lang );
		return home_url( user_trailingslashit( $prefix . $slug ) );
	}

	public function article_url( $post, $lang = '' ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return $this->base_url( $lang );
		}
		$lang = $this->requested_language( $lang, false );
		$key = $post->ID . ':' . $lang;
		if ( isset( $this->article_urls[ $key ] ) ) {
			return $this->article_urls[ $key ];
		}
		$post = $this->post_for_language( $post, $lang );
		if ( ! $post ) {
			return $this->base_url( $lang );
		}
		$terms = $this->post_terms_path( $post, $lang );
		$post_slug = $this->post_route_slug( $post );
		$path = implode( '/', $this->term_route_slugs( $terms ) );
		$path = $path ? $path . '/' . $post_slug : $post_slug;
		return $this->article_urls[ $key ] = $this->base_url( $lang ) . trailingslashit( $path );
	}

	public function term_url( $term, $lang = '' ) {
		$term = get_term( $term, self::TAXONOMY );
		if ( ! $term || is_wp_error( $term ) ) {
			return $this->base_url( $lang );
		}
		$lang = $this->requested_language( $lang, false );
		$requested_term = $this->term_for_language( $term, $lang );
		if ( $requested_term instanceof WP_Term ) {
			$term = $requested_term;
		}
		$key = $term->term_id . ':' . $lang;
		if ( isset( $this->term_urls[ $key ] ) ) {
			return $this->term_urls[ $key ];
		}
		$path = implode( '/', $this->term_route_slugs( $this->term_path( $term, $lang ) ) );
		return $this->term_urls[ $key ] = $this->base_url( $lang ) . trailingslashit( $path );
	}

	private function term_route_slugs( array $terms ) {
		$slugs = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term ) {
				$slugs[] = $this->term_route_slug( $term );
			}
		}
		return array_values( array_filter( $slugs ) );
	}

	private function term_route_slug( WP_Term $term ) {
		return (string) $term->slug;
	}

	private function post_route_slug( WP_Post $post ) {
		return (string) $post->post_name;
	}

	private function term_path( WP_Term $term, $lang = '' ) {
		$lang = $this->requested_language( $lang, false );
		$requested_term = $this->term_for_language( $term, $lang );
		if ( $requested_term instanceof WP_Term ) {
			$term = $requested_term;
		}
		$ancestors = array_reverse( get_ancestors( $term->term_id, self::TAXONOMY, 'taxonomy' ) );
		$path = array();
		foreach ( $ancestors as $ancestor_id ) {
			$item = get_term( $ancestor_id, self::TAXONOMY );
			if ( $item instanceof WP_Term ) {
				$translated_item = $this->term_for_language( $item, $lang );
				$path[] = $translated_item instanceof WP_Term ? $translated_item : $item;
			}
		}
		$path[] = $term;
		return $this->strip_root_terms_from_path( array_filter( $path ) );
	}

	private function post_terms_path( WP_Post $post, $lang = '' ) {
		$lang  = $this->requested_language( $lang, false );
		$post  = $this->post_for_language( $post, $lang );
		$terms = $post ? get_the_terms( $post->ID, self::TAXONOMY ) : array();
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return array();
		}
		$terms = $this->terms_for_language( $terms, $lang );
		if ( empty( $terms ) ) {
			return array();
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				return count( get_ancestors( $b->term_id, self::TAXONOMY, 'taxonomy' ) ) <=> count( get_ancestors( $a->term_id, self::TAXONOMY, 'taxonomy' ) );
			}
		);
		return $this->term_path( $terms[0], $lang );
	}

	private function strip_root_terms_from_path( array $path ) {
		return array_values(
			array_filter(
				$path,
				function ( $term ) {
					return ! $this->is_root_container_term( $term );
				}
			)
		);
	}

	private function root_container_term( $lang = '' ) {
		foreach ( $this->root_container_slugs() as $slug ) {
			$terms = get_terms(
				array(
					'taxonomy'   => self::TAXONOMY,
					'slug'       => $slug,
					'hide_empty' => false,
					'number'     => 1,
					'lang'       => '',
				)
			);
			$term  = is_wp_error( $terms ) || empty( $terms ) ? null : reset( $terms );
			if ( ! $term instanceof WP_Term ) {
				$term = $this->raw_term_by_slug( $slug );
			}
			if ( $term instanceof WP_Term ) {
				$translated = $this->term_for_language( $term, $this->requested_language( $lang, false ) );
				return $translated instanceof WP_Term ? $translated : $term;
			}
		}
		return null;
	}

	private function raw_term_by_slug( $slug ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		global $wpdb;
		$term_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
				self::TAXONOMY,
				$slug
			)
		);
		$term = $term_id ? get_term( $term_id, self::TAXONOMY ) : null;
		return $term instanceof WP_Term ? $term : null;
	}

	private function is_root_container_term( $term ) {
		$term = get_term( $term, self::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return false;
		}
		if ( in_array( $term->slug, $this->root_container_slugs(), true ) ) {
			return true;
		}
		if ( function_exists( 'pll_get_term_translations' ) ) {
			$translations = pll_get_term_translations( $term->term_id );
			if ( is_array( $translations ) ) {
				foreach ( $translations as $translation_id ) {
					$translation = get_term( $translation_id, self::TAXONOMY );
					if ( $translation instanceof WP_Term && in_array( $translation->slug, $this->root_container_slugs(), true ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	private function root_container_slugs() {
		$settings = $this->settings();
		$items = array_filter( array_map( 'trim', explode( ',', (string) ( $settings['hidden_root_slugs'] ?? '' ) ) ) );
		$slugs = array();
		foreach ( $items as $item ) {
			$slug = sanitize_title( $item );
			if ( $slug ) {
				$slugs[] = $slug;
			}
		}
		return array_values( array_unique( array_merge( $slugs, array( 'shongshoy-knowledgebase' ) ) ) );
	}

	private function top_terms( $lang = '' ) {
		$lang = $this->requested_language( $lang, false );
		$root = $this->root_container_term( $lang );
		if ( $root instanceof WP_Term ) {
			$children = $this->child_terms( $root->term_id, $lang );
			if ( $children ) {
				return $children;
			}
		}

		return array_values( array_filter( $this->child_terms( 0, $lang ), function ( $term ) {
			return ! $this->is_root_container_term( $term );
		} ) );
	}

	private function child_terms( $parent, $lang = '' ) {
		$lang = $this->requested_language( $lang );
		$branches = $this->cached_kb_data( 'tree', array( $lang ), function () use ( $lang ) {
			$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'lang' => $lang ) );
			if ( is_wp_error( $terms ) ) {
				return array();
			}
			$branches = array();
			foreach ( $this->sort_terms( $this->terms_for_language( $terms, $lang ) ) as $term ) {
				$branches[ (int) $term->parent ][] = (int) $term->term_id;
			}
			return $branches;
		} );
		$ids = $branches[ (int) $parent ] ?? array();
		if ( ! $ids ) {
			return array();
		}
		if ( ! isset( $this->primed_tree[ $lang ] ) ) {
			foreach ( array_chunk( array_merge( ...array_values( $branches ) ), 500 ) as $group ) {
				_prime_term_caches( $group );
			}
			$this->primed_tree[ $lang ] = true;
		}
		return array_values( array_filter( array_map( static function ( $id ) {
			$term = get_term( $id, self::TAXONOMY );
			return $term instanceof WP_Term ? $term : null;
		}, $ids ) ) );
	}

	private function sort_terms( array $terms ) {
		if ( ! $terms ) {
			return array();
		}
		update_meta_cache( 'term', wp_list_pluck( $terms, 'term_id' ) );
		$positions = array();
		foreach ( $terms as $term ) {
			$position = get_term_meta( $term->term_id, 'basepress_position', true );
			$positions[ $term->term_id ] = '' === $position ? PHP_INT_MAX : (int) $position;
		}
		usort(
			$terms,
			static function ( $a, $b ) use ( $positions ) {
				$a_pos = $positions[ $a->term_id ];
				$b_pos = $positions[ $b->term_id ];
				if ( $a_pos === $b_pos ) {
					return strnatcasecmp( $a->name, $b->name ) ?: ( $a->term_id <=> $b->term_id );
				}
				return $a_pos <=> $b_pos;
			}
		);
		return $terms;
	}

	private function posts_for_term( $term_id, $limit = null, $include_children = false, $lang = '', $query_limit = -1, $strict_scope = false ) {
		$settings = $this->settings();
		$lang     = $this->requested_language( $lang, false );
		$limit = null === $limit ? (int) $settings['section_post_limit'] : (int) $limit;
		$manual = 'menu_title' === $settings['posts_order'] || '1' === (string) get_term_meta( $term_id, self::MANUAL_ORDER_META, true );
		$orderby = array( 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' );
		if ( ! $manual && 'date_desc' === $settings['posts_order'] ) {
			$orderby = array( 'menu_order' => 'ASC', 'date' => 'DESC', 'ID' => 'ASC' );
		} elseif ( ! $manual && 'date_asc' === $settings['posts_order'] ) {
			$orderby = array( 'menu_order' => 'ASC', 'date' => 'ASC', 'ID' => 'ASC' );
		}
		$args = array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $manual ? $query_limit : $limit,
				'orderby'        => $orderby,
				'tax_query'      => array(
					array(
						'taxonomy'         => self::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => (int) $term_id,
						'include_children' => (bool) $include_children,
					),
				),
			);
		if ( $lang ) {
			$args['lang'] = $lang;
		}
		$posts = get_posts( $args );
		if ( $strict_scope ) {
			$posts = array_values( array_filter( $posts, static function ( $post ) use ( $lang, $term_id ) {
				return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status
					&& has_term( (int) $term_id, self::TAXONOMY, $post )
					&& ( ! $lang || ! function_exists( 'pll_get_post_language' ) || $lang === pll_get_post_language( $post->ID, 'slug' ) );
			} ) );
		} else {
			$posts = $this->posts_for_language( $posts, $lang );
		}
		if ( $manual ) {
			$posts = $this->sort_kb_posts( $posts );
			if ( $limit > -1 ) {
				$posts = array_slice( $posts, 0, $limit );
			}
		}
		return $posts;
	}

	private function public_term_ids( $term_id, $lang, $limit = -1, $include_children = false ) {
		$settings = $this->settings();
		$manual = 'menu_title' === $settings['posts_order'] || '1' === (string) get_term_meta( $term_id, self::MANUAL_ORDER_META, true );
		$query_limit = $manual ? -1 : $limit;
		return $this->cached_kb_data( 'articles', array( (int) $term_id, $lang, $query_limit, $include_children ), function () use ( $term_id, $lang, $query_limit, $include_children, $manual, $settings ) {
			$date_order = 'date_asc' === $settings['posts_order'] ? 'ASC' : 'DESC';
			$ids = get_posts( array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => $query_limit,
				'fields'           => 'ids',
				'orderby'          => $manual ? 'none' : array( 'menu_order' => 'ASC', 'date' => $date_order, 'ID' => 'ASC' ),
				'lang'             => $lang,
				'suppress_filters' => false,
				'tax_query'        => array( array(
					'taxonomy' => self::TAXONOMY, 'field' => 'term_id', 'terms' => (int) $term_id, 'include_children' => $include_children,
				) ),
			) );
			return $manual ? $this->sort_public_article_ids( $ids ) : $ids;
		} );
	}

	private function sort_public_article_ids( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		global $wpdb;
		$rows = array();
		$ids = array_map( 'absint', $ids );
		update_meta_cache( 'post', $ids );
		foreach ( array_chunk( $ids, 500 ) as $batch ) {
			// Only the fields used by the legacy comparator are needed here.
			$list = implode( ',', $batch );
			$rows = array_merge( $rows, $wpdb->get_results( "SELECT ID, post_title, menu_order FROM {$wpdb->posts} WHERE ID IN ($list)" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return array_map( 'intval', wp_list_pluck( $this->sort_kb_posts( $rows ), 'ID' ) );
	}

	private function public_articles_from_ids( array $ids, $lang ) {
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, true, true );
		$posts = array_filter( array_map( 'get_post', $ids ), array( $this, 'is_public_article' ) );
		if ( $lang && function_exists( 'pll_get_post_language' ) ) {
			$posts = array_filter( $posts, static function ( $post ) use ( $lang ) {
				return $lang === pll_get_post_language( $post->ID, 'slug' );
			} );
		}
		return array_values( $posts );
	}

	private function public_term_posts( $term_id, $limit, $lang, $include_children = false ) {
		$ids = $this->public_term_ids( $term_id, $lang, $limit, $include_children );
		return $this->public_articles_from_ids( $limit > 0 ? array_slice( $ids, 0, $limit ) : $ids, $lang );
	}

	private function preview_posts_for_term( $term_id, $limit, $lang = '' ) {
		$posts = $this->public_term_posts( $term_id, $limit, $lang );
		if ( empty( $posts ) ) {
			$posts = $this->public_term_posts( $term_id, $limit, $lang, true );
		}
		return $posts;
	}

	private function current_route_term_id() {
		if ( empty( $this->route ) ) {
			return 0;
		}
		if ( ! empty( $this->route['term'] ) && $this->route['term'] instanceof WP_Term ) {
			return (int) $this->route['term']->term_id;
		}
		if ( ! empty( $this->route['post'] ) && $this->route['post'] instanceof WP_Post ) {
			$terms = $this->post_terms_path( $this->route['post'], $this->current_lang() );
			if ( $terms ) {
				$term = end( $terms );
				return $term instanceof WP_Term ? (int) $term->term_id : 0;
			}
		}
		return 0;
	}

	private function term_contains_current( WP_Term $term, $current_term_id ) {
		if ( ! $current_term_id ) {
			return false;
		}
		if ( (int) $term->term_id === (int) $current_term_id ) {
			return true;
		}
		$ancestors = get_ancestors( (int) $current_term_id, self::TAXONOMY, 'taxonomy' );
		return in_array( (int) $term->term_id, array_map( 'intval', $ancestors ), true );
	}

	private function category_icon( WP_Term $term ) {
		$icons = $this->category_icon_map();
		if ( isset( $icons[ $term->slug ] ) && '' !== $icons[ $term->slug ] ) {
			return $icons[ $term->slug ];
		}
		if ( isset( $icons[ (string) $term->term_id ] ) && '' !== $icons[ (string) $term->term_id ] ) {
			return $icons[ (string) $term->term_id ];
		}
		if ( isset( $icons[ $term->name ] ) && '' !== $icons[ $term->name ] ) {
			return $icons[ $term->name ];
		}
		return '›';
	}

	private function category_icon_map() {
		if ( null !== $this->category_icons ) {
			return $this->category_icons;
		}
		$raw = (string) ( $this->settings()['category_icons'] ?? '' );
		$map = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $key, $value ) = array_map( 'trim', explode( '=', $line, 2 ) );
			if ( '' !== $key && '' !== $value ) {
				$map[ $key ] = wp_strip_all_tags( $value );
			}
		}
		return $this->category_icons = $map;
	}

	private function excerpt_for_post( WP_Post $post ) {
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}
		if ( has_excerpt( $post ) ) {
			$text = wp_strip_all_tags( $post->post_excerpt );
		} else {
			$text = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		}
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ?: 'UTF-8' );
		return wp_trim_words( $text, 28 );
	}

	private function localized_label( $key, $lang = '' ) {
		$settings = $this->settings();
		$lang     = $this->requested_language( $lang, true );
		$value    = $settings[ $key ] ?? '';
		if ( ! empty( $settings['archive_copy'] ) && is_array( $settings['archive_copy'] ) ) {
			if ( $lang && isset( $settings['archive_copy'][ $lang ][ $key ] ) && '' !== trim( (string) $settings['archive_copy'][ $lang ][ $key ] ) ) {
				$value = $settings['archive_copy'][ $lang ][ $key ];
			} elseif ( isset( $settings['archive_copy']['default'][ $key ] ) && '' !== trim( (string) $settings['archive_copy']['default'][ $key ] ) ) {
				$value = $settings['archive_copy']['default'][ $key ];
			}
		}
		return apply_filters( 'ss_kb_localized_label', $value, $key, $lang );
	}

	private function language_url_prefix( $lang = '' ) {
		$lang = $this->requested_language( $lang, false );
		if ( ! $lang || $lang === $this->default_language() ) {
			return '';
		}
		return in_array( $lang, $this->languages(), true ) ? trailingslashit( $lang ) : '';
	}

	private function default_language() {
		if ( function_exists( 'pll_default_language' ) ) {
			$lang = sanitize_key( (string) pll_default_language( 'slug' ) );
			if ( $lang ) {
				return $lang;
			}
		}
		return '';
	}

	private function available_languages() {
		$languages = $this->configured_language_prefixes();
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) && ! empty( $available ) ) {
				$languages = array_map( 'sanitize_key', $available );
			}
		}
		$default = $this->default_language();
		if ( $default ) {
			$languages[] = $default;
		}
		return array_values( array_unique( array_filter( $languages ) ) );
	}

	private function configured_language_prefixes( $languages = null ) {
		if ( null === $languages ) {
			$settings  = null !== $this->settings_cache ? $this->settings_cache : wp_parse_args( get_option( self::OPTION, array() ), $this->defaults() );
			$languages = $settings['languages'] ?? '';
		}
		$items = is_array( $languages ) ? $languages : explode( ',', (string) $languages );
		$out   = array();
		foreach ( $items as $item ) {
			$item = sanitize_key( trim( (string) $item ) );
			if ( preg_match( '/^[a-z]{2}(?:-[a-z]{2})?$/', $item ) ) {
				$out[] = $item;
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	private function archive_copy_language_keys( array $settings = array() ) {
		$languages = array( 'default' );
		$defaults  = $this->defaults();
		$settings  = $settings ? $settings : ( null !== $this->settings_cache ? $this->settings_cache : wp_parse_args( get_option( self::OPTION, array() ), $defaults ) );
		if ( isset( $defaults['archive_copy'] ) && is_array( $defaults['archive_copy'] ) ) {
			$languages = array_merge( $languages, array_keys( $defaults['archive_copy'] ) );
		}
		if ( ! empty( $settings['archive_copy'] ) && is_array( $settings['archive_copy'] ) ) {
			$languages = array_merge( $languages, array_keys( $settings['archive_copy'] ) );
		}
		$languages = array_merge( $languages, $this->configured_language_prefixes( $settings['languages'] ?? '' ) );
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) ) {
				$languages = array_merge( $languages, array_map( 'sanitize_key', $available ) );
			}
		}
		$default = $this->default_language();
		if ( $default ) {
			$languages[] = $default;
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $languages ) ) ) );
	}

	private function current_lang() {
		if ( is_array( $this->route ) && array_key_exists( 'lang', $this->route ) ) {
			$route_lang = $this->requested_language( $this->route['lang'], false );
			if ( $route_lang ) {
				return $route_lang;
			}
		}
		$lang = sanitize_key( get_query_var( 'ss_kb_lang' ) );
		$lang = $lang ? $this->requested_language( $lang, false ) : '';
		return $lang ? $lang : $this->requested_language( '', true );
	}

	private function requested_language( $lang = '', $use_current = false ) {
		$lang = $this->normalize_language_slug( $lang );
		if ( $use_current && '' === $lang && function_exists( 'pll_current_language' ) ) {
			$lang = $this->normalize_language_slug( pll_current_language( 'slug' ) );
		}
		if ( $use_current && '' === $lang ) {
			$lang = $this->default_language();
		}
		return in_array( $lang, $this->available_languages(), true ) ? $lang : '';
	}

	private function normalize_language_slug( $lang ) {
		if ( is_object( $lang ) && isset( $lang->slug ) ) {
			$lang = $lang->slug;
		}
		if ( is_array( $lang ) ) {
			$lang = $lang['slug'] ?? '';
		}
		return sanitize_key( (string) $lang );
	}

	private function post_for_language( $post, $lang = '' ) {
		$post = get_post( $post );
		$lang = $this->requested_language( $lang );
		if ( ! $this->is_public_article( $post ) ) {
			return null;
		}
		if ( ! $lang || ! function_exists( 'pll_get_post' ) ) {
			return $post;
		}
		$translated_id = absint( pll_get_post( $post->ID, $lang ) );
		$translation = $translated_id ? get_post( $translated_id ) : null;
		return $this->is_public_article( $translation ) ? $translation : null;
	}

	private function is_public_article( $post ) {
		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status;
	}

	private function term_for_language( $term, $lang = '' ) {
		$term = get_term( $term, self::TAXONOMY );
		$lang = $this->requested_language( $lang );
		if ( ! $term || is_wp_error( $term ) || ! $lang || ! function_exists( 'pll_get_term' ) ) {
			return $term instanceof WP_Term ? $term : null;
		}
		$translated_id = absint( pll_get_term( $term->term_id, $lang ) );
		return $translated_id ? get_term( $translated_id, self::TAXONOMY ) : null;
	}

	private function terms_for_language( array $terms, $lang = '', $fallback_untranslated = false ) {
		$lang = $this->requested_language( $lang );
		if ( ! $lang || ! function_exists( 'pll_get_term_language' ) ) {
			return $terms;
		}
		$out = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			if ( $lang === sanitize_key( (string) pll_get_term_language( $term->term_id, 'slug' ) ) ) {
				$out[ $term->term_id ] = $term;
				continue;
			}
			$translated = $this->term_for_language( $term, $lang );
			if ( $translated instanceof WP_Term ) {
				$out[ $translated->term_id ] = $translated;
			} elseif ( $fallback_untranslated ) {
				$out[ $term->term_id ] = $term;
			}
		}
		return array_values( $out );
	}

	private function posts_for_language( array $posts, $lang = '', $fallback_untranslated = false ) {
		$posts = array_filter( $posts, array( $this, 'is_public_article' ) );
		$lang = $this->requested_language( $lang );
		if ( ! $lang || ! function_exists( 'pll_get_post_language' ) ) {
			return $posts;
		}
		$out = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			if ( $lang === sanitize_key( (string) pll_get_post_language( $post->ID, 'slug' ) ) ) {
				$out[ $post->ID ] = $post;
				continue;
			}
			$translated = $this->post_for_language( $post, $lang );
			if ( $translated instanceof WP_Post ) {
				$out[ $translated->ID ] = $translated;
			} elseif ( $fallback_untranslated ) {
				$out[ $post->ID ] = $post;
			}
		}
		return array_values( $out );
	}

	private function normalize_url( $url ) {
		// WordPress may expose decoded UTF-8 paths while term links are percent-encoded.
		$url = preg_replace_callback( '/%([a-f0-9]{2})/i', static function ( $match ) {
			$byte = hexdec( $match[1] );
			return $byte >= 128 ? chr( $byte ) : $match[0];
		}, $url );
		return trailingslashit( preg_replace( '#^https?://#', '', strtolower( $url ) ) );
	}

}
