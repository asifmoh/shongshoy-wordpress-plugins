<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbRouting {
	public function register_content_types() {
		$settings = $this->settings();
		$slug     = sanitize_title( $settings['base_slug'] );

		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			register_taxonomy(
				self::TAXONOMY,
				self::POST_TYPE,
				array(
					'labels'            => array(
						'name'          => __( 'Knowledge Base Categories', 'shongshoy-kb' ),
						'singular_name' => __( 'Knowledge Base Category', 'shongshoy-kb' ),
						'menu_name'     => __( 'KB Categories', 'shongshoy-kb' ),
					),
					'public'            => true,
					'hierarchical'      => true,
					'show_ui'           => true,
					'show_admin_column' => true,
					'show_in_rest'      => true,
					'query_var'         => true,
					'rewrite'           => false,
				)
			);
		} else {
			register_taxonomy_for_object_type( self::TAXONOMY, self::POST_TYPE );
		}

		if ( ! post_type_exists( self::POST_TYPE ) ) {
			register_post_type(
				self::POST_TYPE,
				array(
					'labels'              => array(
						'name'          => __( 'Knowledge Base', 'shongshoy-kb' ),
						'singular_name' => __( 'Knowledge Base Article', 'shongshoy-kb' ),
						'all_items'     => __( 'All Articles', 'shongshoy-kb' ),
						'add_new_item'  => __( 'Add Knowledge Base Article', 'shongshoy-kb' ),
						'edit_item'     => __( 'Edit Knowledge Base Article', 'shongshoy-kb' ),
						'view_item'     => __( 'View Article', 'shongshoy-kb' ),
					),
					'public'              => true,
					'show_ui'             => true,
					'show_in_menu'        => true,
					'show_in_rest'        => true,
					'menu_position'       => 25,
					'menu_icon'           => 'dashicons-book-alt',
					'supports'            => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'comments', 'page-attributes' ),
					'taxonomies'          => array( self::TAXONOMY ),
					'has_archive'         => false,
					'publicly_queryable'  => true,
					'exclude_from_search' => false,
					'query_var'           => true,
					'rewrite'             => array(
						'slug'       => $slug,
						'with_front' => false,
					),
				)
			);
		}
	}

	public function add_rewrite_rules() {
		$settings = $this->settings();
		$slug     = trim( sanitize_title( $settings['base_slug'] ), '/' );

		add_rewrite_rule( '^' . $slug . '/?$', 'index.php?ss_kb_view=index', 'top' );
		add_rewrite_rule( '^' . $slug . '/search/([^/]+)/?$', 'index.php?ss_kb_view=search&ss_kb_search=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $slug . '/(.+?)/?$', 'index.php?ss_kb_view=resolve&ss_kb_path=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $slug . '-sitemap\.xml$', 'index.php?ss_kb_sitemap=1', 'top' );

		if ( ! empty( $settings['language_routes'] ) ) {
			foreach ( $this->languages() as $lang ) {
				add_rewrite_rule( '^' . $lang . '/' . $slug . '/?$', 'index.php?ss_kb_view=index&ss_kb_lang=' . $lang, 'top' );
				add_rewrite_rule( '^' . $lang . '/' . $slug . '/search/([^/]+)/?$', 'index.php?ss_kb_view=search&ss_kb_lang=' . $lang . '&ss_kb_search=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $lang . '/' . $slug . '/(.+?)/?$', 'index.php?ss_kb_view=resolve&ss_kb_lang=' . $lang . '&ss_kb_path=$matches[1]', 'top' );
			}
		}

		foreach ( $this->legacy_slugs() as $legacy ) {
			add_rewrite_rule( '^' . $legacy . '/?$', 'index.php?ss_kb_view=index&ss_kb_legacy=1', 'top' );
			add_rewrite_rule( '^' . $legacy . '/(.+?)/?$', 'index.php?ss_kb_view=resolve&ss_kb_path=$matches[1]&ss_kb_legacy=1', 'top' );
			foreach ( $this->languages() as $lang ) {
				add_rewrite_rule( '^' . $lang . '/' . $legacy . '/?$', 'index.php?ss_kb_view=index&ss_kb_lang=' . $lang . '&ss_kb_legacy=1', 'top' );
				add_rewrite_rule( '^' . $lang . '/' . $legacy . '/(.+?)/?$', 'index.php?ss_kb_view=resolve&ss_kb_lang=' . $lang . '&ss_kb_path=$matches[1]&ss_kb_legacy=1', 'top' );
			}
		}
	}

	public function query_vars( $vars ) {
		$vars[] = 'ss_kb_view';
		$vars[] = 'ss_kb_path';
		$vars[] = 'ss_kb_lang';
		$vars[] = 'ss_kb_legacy';
		$vars[] = 'ss_kb_search';
		$vars[] = 'ss_kb_sitemap';
		$vars[] = 'kbpage';
		return $vars;
	}

	public function detect_kb_request( $wp ) {
		if ( $this->request_matches_sitemap_path( isset( $wp->request ) ? (string) $wp->request : '' ) ) {
			$wp->query_vars['ss_kb_sitemap'] = 1;
			unset( $wp->query_vars['error'] );
			return;
		}

		if ( ! empty( $wp->query_vars['ss_kb_view'] ) ) {
			return;
		}

		$vars = $this->kb_vars_from_request( isset( $wp->request ) ? (string) $wp->request : '' );
		if ( ! $vars ) {
			return;
		}

		$wp->query_vars = array_merge( $wp->query_vars, $vars );
		$this->clear_conflicting_query_vars( $wp->query_vars );
		unset( $wp->query_vars['error'] );
	}

	public function claim_kb_query( $query ) {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}

		if ( $this->request_matches_sitemap_path() ) {
			$query->query_vars['ss_kb_sitemap'] = 1;
			if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ) {
				$GLOBALS['wp']->query_vars['ss_kb_sitemap'] = 1;
				unset( $GLOBALS['wp']->query_vars['error'] );
			}
			unset( $query->query_vars['error'] );
			return;
		}

		if ( empty( $query->query_vars['ss_kb_view'] ) ) {
			$vars = $this->kb_vars_from_request();
			if ( ! $vars ) {
				return;
			}
			$query->query_vars = array_merge( $query->query_vars, $vars );
			if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ) {
				$GLOBALS['wp']->query_vars = array_merge( $GLOBALS['wp']->query_vars, $vars );
				$this->clear_conflicting_query_vars( $GLOBALS['wp']->query_vars );
				unset( $GLOBALS['wp']->query_vars['error'] );
			}
		}

		$this->clear_conflicting_query_vars( $query->query_vars );
		unset( $query->query_vars['error'] );
		$this->mark_virtual_kb_request( $query );
	}

	private function kb_vars_from_request( $request = '' ) {
		$request = '' !== $request ? trim( (string) $request, '/' ) : $this->current_request_path();
		if ( '' === $request ) {
			return array();
		}

		$parts = array_values( array_filter( explode( '/', $request ), 'strlen' ) );
		if ( empty( $parts ) ) {
			return array();
		}

		$lang = '';
		if ( ! empty( $this->settings()['language_routes'] ) && in_array( sanitize_key( $parts[0] ), $this->languages(), true ) ) {
			$lang = sanitize_key( array_shift( $parts ) );
		}
		if ( empty( $parts ) ) {
			return array();
		}

		$base_slug = trim( sanitize_title( $this->settings()['base_slug'] ), '/' );
		$first = sanitize_title( $parts[0] );
		$legacy_length = $this->matched_legacy_prefix_length( $parts );
		$is_legacy = $legacy_length > 0;
		if ( $first !== $base_slug && ! $is_legacy ) {
			return array();
		}

		if ( $is_legacy ) {
			$parts = array_slice( $parts, $legacy_length );
		} else {
			array_shift( $parts );
		}

		$vars = array( 'ss_kb_view' => 'index' );
		if ( $lang ) {
			$vars['ss_kb_lang'] = $lang;
		}
		if ( $is_legacy ) {
			$vars['ss_kb_legacy'] = 1;
		}
		if ( empty( $parts ) ) {
			return $vars;
		}
		if ( 'search' === sanitize_title( $parts[0] ) ) {
			$vars['ss_kb_view'] = 'search';
			$vars['ss_kb_search'] = $parts[1] ?? '';
			return $vars;
		}
		$vars['ss_kb_view'] = 'resolve';
		$vars['ss_kb_path'] = implode( '/', $parts );
		return $vars;
	}

	private function current_request_path() {
		if ( ! empty( $GLOBALS['wp']->request ) ) {
			return trim( (string) $GLOBALS['wp']->request, '/' );
		}
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
			return trim( (string) $path, '/' );
		}
		return '';
	}

	private function request_matches_kb_path() {
		$request = $this->current_request_path();
		if ( '' === $request ) {
			return false;
		}

		$parts = array_values( array_filter( explode( '/', $request ), 'strlen' ) );
		if ( empty( $parts ) ) {
			return false;
		}
		if ( ! empty( $this->settings()['language_routes'] ) && in_array( sanitize_key( $parts[0] ), $this->languages(), true ) ) {
			array_shift( $parts );
		}
		if ( empty( $parts ) ) {
			return false;
		}

		$base_slug = trim( sanitize_title( $this->settings()['base_slug'] ), '/' );
		return sanitize_title( $parts[0] ) === $base_slug || $this->matched_legacy_prefix_length( $parts ) > 0;
	}

	private function request_matches_sitemap_path( $request = '' ) {
		$request = '' !== $request ? trim( (string) $request, '/' ) : $this->current_request_path();
		if ( '' === $request ) {
			return false;
		}

		$base_slug = trim( sanitize_title( $this->settings()['base_slug'] ), '/' );
		$expected = $base_slug . '-sitemap.xml';
		return strtolower( rawurldecode( $request ) ) === strtolower( $expected );
	}

	private function matched_legacy_prefix_length( array $parts ) {
		$normalized_parts = array_map( 'sanitize_title', $parts );
		foreach ( $this->legacy_prefixes() as $legacy_parts ) {
			$length = count( $legacy_parts );
			if ( 0 === $length || count( $normalized_parts ) < $length ) {
				continue;
			}
			if ( array_slice( $normalized_parts, 0, $length ) === $legacy_parts ) {
				return $length;
			}
		}
		return 0;
	}

	private function clear_conflicting_query_vars( &$query_vars ) {
		foreach ( array( 'name', 'pagename', 'page_id', 'attachment', 'attachment_id' ) as $key ) {
			unset( $query_vars[ $key ] );
		}
	}

	public function register_shortcodes() {
		add_shortcode( 'ss_kb', array( $this, 'shortcode_index' ) );
		add_shortcode( 'basepress', array( $this, 'shortcode_index' ) );
		add_shortcode( 'basepress-search', array( $this, 'shortcode_search' ) );
	}

	public function shortcode_index() {
		ob_start();
		$this->render_index( false );
		return ob_get_clean();
	}

	public function shortcode_search() {
		ob_start();
		$this->render_search_box();
		return ob_get_clean();
	}

	public function languages() {
		$settings = $this->settings();
		$out      = $this->configured_language_prefixes( $settings['languages'] ?? '' );
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) && ! empty( $available ) ) {
				$available = array_map( 'sanitize_key', $available );
				$out       = array_values( array_intersect( $out, $available ) );
			}
		}
		return $out;
	}

	private function legacy_slugs() {
		$settings = $this->settings();
		$items    = array_filter( array_map( 'trim', explode( ',', (string) $settings['legacy_slugs'] ) ) );
		$slugs    = array();
		foreach ( $items as $item ) {
			$parts = array_values( array_filter( array_map( 'sanitize_title', explode( '/', $item ) ) ) );
			if ( $parts ) {
				$slugs[] = implode( '/', $parts );
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	private function legacy_prefixes() {
		$prefixes = array();
		foreach ( $this->legacy_slugs() as $slug ) {
			$parts = array_values( array_filter( explode( '/', $slug ), 'strlen' ) );
			if ( $parts ) {
				$prefixes[] = $parts;
			}
		}
		$basepress_default = array( 'shongshoy-knowledge-base', 'shongshoy-knowledgebase' );
		if ( ! in_array( $basepress_default, $prefixes, true ) ) {
			$prefixes[] = $basepress_default;
		}
		usort(
			$prefixes,
			static function ( $a, $b ) {
				return count( $b ) <=> count( $a );
			}
		);
		return $prefixes;
	}

	public function post_type_link( $link, $post ) {
		if ( ! $this->is_public_article( $post ) ) {
			return $link;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $link;
		}
		$lang = '';
		if ( function_exists( 'pll_get_post_language' ) ) {
			$post_lang = sanitize_key( (string) pll_get_post_language( $post->ID, 'slug' ) );
			$lang      = in_array( $post_lang, $this->available_languages(), true ) ? $post_lang : '';
		}
		return $this->article_url( $post, $lang ?: $this->current_lang() );
	}

	public function term_link( $link, $term, $taxonomy ) {
		if ( self::TAXONOMY !== $taxonomy ) {
			return $link;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $link;
		}
		$lang = '';
		if ( function_exists( 'pll_get_term_language' ) ) {
			$term_lang = sanitize_key( (string) pll_get_term_language( $term->term_id, 'slug' ) );
			$lang      = in_array( $term_lang, $this->available_languages(), true ) ? $term_lang : '';
		}
		return $this->term_url( $term, $lang ?: $this->current_lang() );
	}

	public function polylang_translation_url( $url, $language ) {
		if ( is_admin() ) {
			return $url;
		}
		$lang = $this->requested_language( $language, false );
		if ( ! $lang ) {
			return $url;
		}
		if ( ! $this->route && $this->request_matches_kb_path() ) {
			$this->prepare_route();
		}
		if ( empty( $this->route['type'] ) ) {
			return $url;
		}

		if ( 'index' === $this->route['type'] ) {
			return $this->base_url( $lang );
		}
		if ( 'search' === $this->route['type'] ) {
			$term = isset( $this->route['search'] ) ? (string) $this->route['search'] : '';
			return $this->base_url( $lang ) . 'search/' . rawurlencode( $term ) . '/';
		}
		if ( 'section' === $this->route['type'] && ! empty( $this->route['term'] ) && $this->route['term'] instanceof WP_Term ) {
			$term = $this->term_for_language( $this->route['term'], $lang );
			if ( ! $term instanceof WP_Term ) {
				return '';
			}
			$page = $this->route['pagination']['page'] ?? 1;
			$limit = (int) $this->settings()['section_post_limit'];
			if ( $page > 1 && ( $limit < 1 || count( $this->public_term_ids( $term->term_id, $lang ) ) <= ( $page - 1 ) * $limit ) ) {
				return '';
			}
			return $this->section_page_url( $this->term_url( $term, $lang ), $page );
		}
		if ( 'article' === $this->route['type'] && ! empty( $this->route['post'] ) && $this->route['post'] instanceof WP_Post ) {
			$post = $this->post_for_language( $this->route['post'], $lang );
			return $post instanceof WP_Post && 'publish' === $post->post_status ? $this->article_url( $post, $lang ) : '';
		}
		return $url;
	}

	public function polylang_new_term_translation_link( $link, $language = '', $term_id = 0, $taxonomy = '', $post_type = '' ) {
		if ( self::TAXONOMY !== $taxonomy || '' === (string) $link ) {
			return $link;
		}
		return add_query_arg(
			array(
				'taxonomy'  => self::TAXONOMY,
				'post_type' => self::POST_TYPE,
			),
			$link
		);
	}

	public function redirect_canonical( $redirect_url, $requested_url ) {
		if ( get_query_var( 'ss_kb_view' ) || $this->request_matches_kb_path() ) {
			return false;
		}
		return $redirect_url;
	}

	public function maybe_redirect_legacy() {
		if ( ! get_query_var( 'ss_kb_legacy' ) || ! $this->settings()['enable_legacy_redirect'] ) {
			return;
		}
		$this->prepare_route();
		$target = $this->route ? $this->route['canonical'] : $this->base_url( get_query_var( 'ss_kb_lang' ) );
		wp_safe_redirect( $target, 301, 'Shongshoy KB' );
		exit;
	}

	public function maybe_redirect_search_request() {
		if ( empty( $_GET['sskb_s'] ) || ( ! get_query_var( 'ss_kb_view' ) && ! $this->request_matches_kb_path() ) ) {
			return;
		}
		$term = sanitize_text_field( wp_unslash( $_GET['sskb_s'] ) );
		if ( '' === $term ) {
			return;
		}
		wp_safe_redirect( $this->base_url( $this->requested_language( get_query_var( 'ss_kb_lang' ), true ) ) . 'search/' . rawurlencode( $term ) . '/', 302, 'Shongshoy KB Search' );
		exit;
	}

	public function prepare_share_print_context() {
		if ( ! get_query_var( 'ss_print' ) ) {
			return;
		}
		$this->prepare_route();
		if ( empty( $this->route['post'] ) || ! $this->route['post'] instanceof WP_Post ) {
			return;
		}
		$GLOBALS['post'] = $this->route['post']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->set_article_query_context( $this->route['post'] );
		setup_postdata( $this->route['post'] );
	}

	public function maybe_render_sitemap() {
		if ( ! get_query_var( 'ss_kb_sitemap' ) && ! $this->request_matches_sitemap_path() ) {
			return;
		}
		if ( empty( $this->settings()['enable_sitemap'] ) ) {
			status_header( 404 );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=' . get_option( 'blog_charset' ) );
		echo '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . '"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $this->cached_kb_data( 'sitemap', array( SHONGSHOY_KB_VERSION, home_url( '/' ), get_option( 'permalink_structure' ) ), array( $this, 'sitemap_urls' ) ) as $item ) {
			echo "\t<url>\n";
			echo "\t\t<loc>" . esc_url( $item['loc'] ) . "</loc>\n";
			if ( ! empty( $item['lastmod'] ) ) {
				echo "\t\t<lastmod>" . esc_html( $item['lastmod'] ) . "</lastmod>\n";
			}
			echo "\t</url>\n";
		}
		echo '</urlset>';
		exit;
	}

	private function sitemap_urls() {
		$urls = array();
		$languages = array_merge( array( $this->default_language() ), $this->languages() );
		if ( function_exists( 'pll_languages_list' ) ) {
			$available = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $available ) && ! empty( $available ) ) {
				$languages = array_merge( $languages, array_map( 'sanitize_key', $available ) );
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'lang'       => '',
			)
		);
		$post_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'lang'           => '',
			)
		);
		foreach ( array_values( array_unique( $languages ) ) as $lang ) {
			$urls[] = array(
				'loc'     => $this->base_url( $lang ),
			);

			if ( ! is_wp_error( $terms ) ) {
				$language_terms = array_values(
					array_filter(
						$this->sort_terms( $this->terms_for_language( $terms, $lang ) ),
						function ( $term ) {
							return $term instanceof WP_Term && ! $this->is_root_container_term( $term )
								&& ( $term->count > 0 || get_term_children( $term->term_id, self::TAXONOMY ) );
						}
					)
				);
				foreach ( $language_terms as $term ) {
					$urls[] = array(
						'loc'     => $this->term_url( $term, $lang ),
					);
				}
			}

		}
		$languages = array_values( array_unique( $languages ) );
		foreach ( array_chunk( $post_ids, 250 ) as $ids ) {
			_prime_post_caches( $ids, true, true );
			foreach ( $ids as $post_id ) {
				$post = get_post( $post_id );
				if ( ! $this->is_public_article( $post ) || '' !== $post->post_password
					|| get_post_meta( $post_id, 'jetpack_seo_noindex', true ) || apply_filters( 'jetpack_sitemap_skip_post', false, $post ) ) {
					continue;
				}
				$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id, 'slug' ) : $this->default_language();
				if ( ! in_array( $lang, $languages, true ) ) {
					continue;
				}
				$urls[] = array(
					'loc'     => $this->article_url( $post, $lang ),
					'lastmod' => function_exists( 'ss_ed_dates' ) && ( $dates = ss_ed_dates( $post ) )
                        ? gmdate( 'c', $dates['updated'] ) : get_post_modified_time( 'c', true, $post ),
				);
			}
		}
		return $this->unique_sitemap_urls( $urls );
	}

	public function prepare_route() {
		if ( $this->route ) {
			return;
		}

		if ( ! get_query_var( 'ss_kb_view' ) && $this->request_matches_kb_path() ) {
			$vars = $this->kb_vars_from_request();
			if ( $vars ) {
				foreach ( $vars as $key => $value ) {
					set_query_var( $key, $value );
				}
			}
		}

		if ( ! get_query_var( 'ss_kb_view' ) ) {
			return;
		}

		global $wp_query;
		$this->mark_virtual_kb_request( $wp_query );
		status_header( 200 );

		$view = sanitize_key( get_query_var( 'ss_kb_view' ) );
		$lang = $this->requested_language( get_query_var( 'ss_kb_lang' ), true );

		if ( 'index' === $view ) {
			$this->route = array(
				'type'        => 'index',
				'lang'        => $lang,
				'title'       => $this->localized_label( 'archive_title', $lang ),
				'description' => $this->archive_seo_description( $lang ),
				'canonical'   => $this->base_url( $lang ),
			);
			return;
		}

		if ( 'search' === $view ) {
			// WP keeps path matches percent-encoded. Decode once, before sanitizing,
			// so UTF-8 letters and spaces survive both rewrite and fallback routing.
			$raw_term = get_query_var( 'ss_kb_search' );
			$term = is_string( $raw_term ) ? sanitize_text_field( rawurldecode( $raw_term ) ) : '';
			$this->route = array(
				'type'        => 'search',
				'lang'        => $lang,
				'search'      => $term,
				'title'       => sprintf( '%s: %s', $this->localized_label( 'search_label', $lang ), $term ),
				'description' => sprintf( '%s: %s', $this->localized_label( 'search_label', $lang ), $term ),
				'canonical'   => $this->base_url( $lang ) . 'search/' . rawurlencode( $term ) . '/',
			);
			return;
		}

		$path = trim( (string) get_query_var( 'ss_kb_path' ), '/' );
		// WordPress advertises /feed/ for our virtual taxonomy and single views.
		// Only claim the exact public feed URL, never a query-string alias.
		if ( 'resolve' === $view && preg_match( '~/feed$~D', $path )
			&& in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			$parent = $this->resolve_path( substr( $path, 0, -5 ), $lang );
			$uri = explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[0];
			if ( $parent && empty( $parent['post']->post_password ) && ! get_query_var( 'ss_kb_legacy' )
				&& $this->normalize_url( $uri ) === $this->normalize_url( trailingslashit( wp_parse_url( $parent['canonical'], PHP_URL_PATH ) ) . 'feed/' ) ) {
				$this->route = $parent;
				$wp_query->is_feed = true;
				$wp_query->is_comment_feed = 'article' === $parent['type'];
				$wp_query->set( 'feed', 'rss2' );
				add_action( 'template_redirect', array( $this, 'render_public_feed' ), -50 );
				return;
			}
		}

		$item = $this->resolve_path( $path, $lang );
		if ( $item && 'section' === $item['type'] ) {
			$item = $this->paginate_section( $item );
		}
		if ( $item ) {
			if ( ! empty( $item['post']->post_password ) ) {
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
				nocache_headers();
				header( 'Cache-Control: private, no-store, max-age=0' );
			}
			$this->route = $item;
			$current = home_url( add_query_arg( array(), $GLOBALS['wp']->request ) . '/' );
			$base = explode( '?', $item['canonical'], 2 )[0];
			if ( $this->normalize_url( $current ) !== $this->normalize_url( $base ) ) {
				// The SEO context is prepared on wp, before Insights evaluates its exact rules.
				// Defer only this canonical fallback to the normal redirect phase.
				$redirect = static function () use ( $item ) {
					if ( ! headers_sent() && wp_safe_redirect( $item['canonical'], 301, 'Shongshoy KB Canonical' ) ) exit;
				};
				if ( ! did_action( 'template_redirect' ) ) {
					add_action( 'template_redirect', $redirect, 3 );
				} elseif ( doing_action( 'template_redirect' ) ) {
					$redirect();
				}
			}
			return;
		}

		$not_found = $this->not_found_copy( $lang );
		$this->route = array(
			'type'        => 'not_found',
			'lang'        => $lang,
			'title'       => $not_found['title'],
			'description' => '',
			'canonical'   => $this->base_url( $lang ),
		);
		$wp_query->is_404 = true;
		status_header( 404 );
	}

	/** Populate WordPress's native RSS2 templates only for a resolved KB feed. */
	public function render_public_feed() {
		global $wp_query;
		$comments = 'article' === $this->route['type'];
		$lang = $this->route['lang'];
		$limit = min( 20, max( 1, (int) get_option( 'posts_per_rss', 10 ) ) );
		status_header( 200 );
		header( 'Content-Type: ' . feed_content_type( 'rss2' ) . '; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, follow' );
		if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}

		if ( $comments ) {
			$post = $this->route['post'];
			$this->set_article_query_context( $post );
			$GLOBALS['post'] = $post;
			$wp_query->comments = get_comments( array(
				'post_id' => $post->ID,
				'status' => 'approve',
				'type' => 'comment',
				'number' => $limit,
				'orderby' => 'comment_date_gmt',
				'order' => 'DESC',
				'update_comment_meta_cache' => false,
			) );
			$wp_query->comment_count = count( $wp_query->comments );
			$wp_query->current_comment = -1;
		} else {
			$term = $this->route['term'];
			$posts = get_posts( array(
				'post_type' => self::POST_TYPE,
				'post_status' => 'publish',
				'has_password' => false,
				'posts_per_page' => $limit,
				'lang' => $lang,
				'suppress_filters' => false,
				'tax_query' => array( array(
					'taxonomy' => self::TAXONOMY, 'field' => 'term_id',
					'terms' => (int) $term->term_id, 'include_children' => false,
				) ),
			) );
			$wp_query->posts = array_values( array_filter( $posts, function ( $post ) use ( $lang ) {
				return $this->is_public_article( $post ) && '' === $post->post_password
					&& ( ! $lang || ! function_exists( 'pll_get_post_language' ) || $lang === pll_get_post_language( $post->ID, 'slug' ) );
			} ) );
			$wp_query->post_count = count( $wp_query->posts );
			$wp_query->current_post = -1;
			add_filter( 'pre_option_rss_use_excerpt', '__return_true' );
		}
		do_feed_rss2( $comments );
		exit;
	}

	private function section_page_url( $url, $page ) {
		return $page > 1 ? add_query_arg( 'kbpage', $page, $url ) : $url;
	}

	private function paginate_section( array $item ) {
		$requested = get_query_var( 'kbpage', '1' );
		if ( ! is_scalar( $requested ) || ! preg_match( '/^[1-9][0-9]{0,8}$/D', (string) $requested ) ) {
			return null;
		}
		$page = (int) $requested;
		$limit = (int) $this->settings()['section_post_limit'];
		$ids = $this->public_term_ids( $item['term']->term_id, $item['lang'] );
		$limit = $limit > 0 ? $limit : max( 1, count( $ids ) );
		$pages = max( 1, (int) ceil( count( $ids ) / $limit ) );
		if ( $page > $pages ) {
			return null;
		}
		$item['canonical'] = $this->section_page_url( $item['canonical'], $page );
		$item['pagination'] = array( 'page' => $page, 'pages' => $pages, 'ids' => array_slice( $ids, ( $page - 1 ) * $limit, $limit ) );
		return $item;
	}

	private function mark_virtual_kb_request( WP_Query $wp_query ) {
		$wp_query->is_404 = false;
		$wp_query->is_page = false;
		$wp_query->is_single = false;
		$wp_query->is_singular = false;
		$wp_query->is_home = false;
		$wp_query->is_front_page = false;
		$wp_query->is_posts_page = false;
		$wp_query->is_attachment = false;
		$wp_query->is_archive = false;
		$wp_query->is_post_type_archive = false;
		$wp_query->is_tax = false;
		$wp_query->queried_object = null;
		$wp_query->queried_object_id = 0;
		$wp_query->post = null;
		$wp_query->posts = array();
		$wp_query->post_count = 0;
	}

	private function resolve_path( $path, $lang = '' ) {
		$segments = $this->path_segments( $path );
		if ( empty( $segments ) ) {
			return null;
		}
		if ( count( $segments ) > 1 && $this->segment_matches_any( $segments[0], $this->root_container_slugs() ) ) {
			array_shift( $segments );
		}
		$last = end( $segments );

		$post = $this->post_by_slug_candidates( $last, $lang );
		if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
			return array(
				'type'        => 'article',
				'lang'        => $lang,
				'post'        => $post,
				'title'       => get_the_title( $post ),
				'description' => $this->excerpt_for_post( $post ),
				'canonical'   => $this->article_url( $post, $lang ),
			);
		}

		$term = $this->term_by_slug_candidates( $last, $lang );
		if ( $term instanceof WP_Term ) {
			return array(
				'type'        => 'section',
				'lang'        => $lang,
				'term'        => $term,
				'title'       => $term->name,
				'description' => $term->description ? wp_strip_all_tags( $term->description ) : sprintf( '%s: %s.', $this->localized_label( 'articles_label', $lang ), $term->name ),
				'canonical'   => $this->term_url( $term, $lang ),
			);
		}
		return null;
	}

	private function segment_matches_any( array $candidates, array $slugs ) {
		foreach ( $candidates as $candidate ) {
			if ( in_array( sanitize_title( $candidate ), $slugs, true ) ) {
				return true;
			}
		}
		return false;
	}

	private function path_segments( $path ) {
		$raw_segments = array_filter( array_map( 'trim', explode( '/', (string) $path ) ) );
		$segments = array();
		foreach ( $raw_segments as $segment ) {
			$candidates = $this->slug_candidates( $segment );
			if ( $candidates ) {
				$segments[] = $candidates;
			}
		}
		return $segments;
	}

	private function slug_candidates( $segment ) {
		$candidates = array();
		foreach ( array( $segment, rawurldecode( $segment ), urldecode( $segment ) ) as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			$candidates[] = $item;
			$candidates[] = strtolower( $item );
			$candidates[] = sanitize_title( $item );
			$candidates[] = sanitize_title( wp_unslash( $item ) );
			$candidates[] = rawurlencode( $item );
		}
		return array_values( array_unique( array_filter( $candidates ) ) );
	}

	private function post_by_slug_candidates( array $candidates, $lang = '' ) {
		$raw_candidates = $candidates;
		$candidates = array_values( array_unique( array_filter( array_map( 'sanitize_title', $candidates ) ) ) );
		foreach ( $candidates as $slug ) {
			$posts = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'name'           => $slug,
					'posts_per_page' => 20,
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'lang'           => '',
				)
			);
			foreach ( $posts as $post ) {
				$post = $this->post_for_language( $post, $lang );
				if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
					return $post;
				}
			}
		}

		global $wpdb;
		if ( empty( $candidates ) ) {
			return null;
		}
		$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_name IN ($placeholders) ORDER BY ID DESC LIMIT 20";
		$query = $wpdb->prepare( $sql, array_merge( array( self::POST_TYPE ), $candidates ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $wpdb->get_col( $query ) as $post_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$post = $this->post_for_language( (int) $post_id, $lang );
			if ( $post ) {
				return $post;
			}
		}

		return $this->post_by_old_slug_candidates( $raw_candidates, $lang );
	}

	private function post_by_old_slug_candidates( array $candidates, $lang = '' ) {
		global $wpdb;

		$candidates = array_values( array_unique( array_filter( array_map( 'sanitize_title', $candidates ) ) ) );
		if ( empty( $candidates ) ) {
			return null;
		}

		$placeholders = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		$sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = '_wp_old_slug' AND pm.meta_value IN ($placeholders) ORDER BY p.ID DESC LIMIT 20";
		$query = $wpdb->prepare( $sql, array_merge( array( self::POST_TYPE ), $candidates ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( $wpdb->get_col( $query ) as $post_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$post = $this->post_for_language( (int) $post_id, $lang );
			if ( $post ) {
				return $post;
			}
		}
		return null;
	}

	private function term_by_slug_candidates( array $candidates, $lang = '' ) {
		foreach ( $candidates as $slug ) {
			$terms = get_terms(
				array(
					'taxonomy'   => self::TAXONOMY,
					'slug'       => sanitize_title( $slug ),
					'hide_empty' => false,
					'lang'       => '',
				)
			);
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			if ( empty( $terms ) ) {
				$raw_term = $this->raw_term_by_slug( $slug );
				if ( $raw_term instanceof WP_Term ) {
					$terms = array( $raw_term );
				}
			}
			foreach ( $this->terms_for_language( $terms, $lang ) as $term ) {
				if ( $term instanceof WP_Term ) {
					return $term;
				}
			}
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term && $lang === $this->default_language() && function_exists( 'pll_get_term_language' ) && ! pll_get_term_language( $term->term_id, 'slug' ) ) {
					return $term;
				}
			}
		}
		return null;
	}

	private function unique_sitemap_urls( array $urls ) {
		$seen = array();
		$out  = array();
		foreach ( $urls as $item ) {
			$key = isset( $item['loc'] ) ? untrailingslashit( (string) $item['loc'] ) : '';
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[] = $item;
		}
		return $out;
	}

	public function template_include( $template ) {
		if ( ! get_query_var( 'ss_kb_view' ) && ! $this->request_matches_kb_path() ) {
			return $template;
		}
		$this->prepare_route();
		return SHONGSHOY_KB_DIR . 'templates/kb-page.php';
	}

	public function enqueue_assets() {
		$has_shortcode = false;
		if ( is_singular() ) {
			$post = get_post();
			$has_shortcode = $post && ( has_shortcode( $post->post_content, 'ss_kb' ) || has_shortcode( $post->post_content, 'basepress' ) || has_shortcode( $post->post_content, 'basepress-search' ) );
		}
		if ( get_query_var( 'ss_kb_view' ) || is_singular( self::POST_TYPE ) || is_tax( self::TAXONOMY ) || $has_shortcode ) {
			wp_enqueue_style( 'shongshoy-kb', SHONGSHOY_KB_URL . 'assets/css/kb.css', array(), SHONGSHOY_KB_VERSION );
			wp_enqueue_script( 'shongshoy-kb', SHONGSHOY_KB_URL . 'assets/js/kb.js', array(), SHONGSHOY_KB_VERSION, true );
			if ( ! empty( $this->settings()['show_share_buttons'] ) && defined( 'SS_SPP_URL' ) && defined( 'SS_SPP_VERSION' ) ) {
				wp_enqueue_style( 'ss-spp-frontend', SS_SPP_URL . 'assets/css/frontend.css', array(), SS_SPP_VERSION );
				wp_enqueue_script( 'ss-spp-frontend', SS_SPP_URL . 'assets/js/frontend.js', array(), SS_SPP_VERSION, true );
				wp_localize_script(
					'ss-spp-frontend',
					'SS_SPP',
					array(
						'copy_success' => __( 'Link copied!', 'ss-share-print-pro' ),
						'copy_failed'  => __( 'Could not copy link.', 'ss-share-print-pro' ),
					)
				);
			}
			wp_localize_script(
				'shongshoy-kb',
				'ShongshoyKB',
				array(
					'suggestionUrl' => rest_url( 'shongshoy-kb/v1/suggestions' ),
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'suggestionAction' => 'ss_kb_search_suggestions',
					'emptyText'      => $this->localized_label( 'no_suggestions_label', $this->current_lang() ),
				)
			);
		}
	}

	public function register_search_suggestions() {
		register_rest_route( 'shongshoy-kb/v1', '/suggestions', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'rest_search_suggestions' ),
			'permission_callback' => '__return_true',
		) );
	}

	public function rest_search_suggestions( WP_REST_Request $request ) {
		$response = new WP_REST_Response( $this->search_suggestions( $request->get_param( 'term' ), $request->get_param( 'lang' ) ?? '' ) );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	public function ajax_search_suggestions() {
		$term = $_GET['term'] ?? '';
		$lang = $_GET['lang'] ?? '';
		wp_send_json_success( $this->search_suggestions( is_string( $term ) ? wp_unslash( $term ) : '', is_string( $lang ) ? wp_unslash( $lang ) : '' ) );
	}

	private function matching_kb_topics( $term, $lang ) {
		if ( ! in_array( $lang, array( 'ar', 'de' ), true ) || ! is_string( $term ) || strlen( $term ) > 400 ) { return array(); }
		$fold = static function ( $text ) {
			$text = preg_replace( '/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', wp_strip_all_tags( $text ) );
			$text = str_replace( array( 'أ', 'إ', 'آ' ), 'ا', remove_accents( (string) $text ) );
			return trim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) );
		};
		$needle = $fold( $term );
		if ( '' === $needle ) { return array(); }
		$matches = $more = array();
		foreach ( $this->top_terms( $lang ) as $topic ) {
			if ( false !== strpos( $fold( $topic->name ), $needle ) ) { $matches[] = $topic; }
			elseif ( false !== strpos( $fold( $topic->description ), $needle ) ) { $more[] = $topic; }
		}
		return array_merge( $matches, $more );
	}

	private function search_suggestions( $term, $language ) {
		if ( ! is_string( $term ) || strlen( $term ) > 400 || ! is_string( $language ) || strlen( $language ) > 20 ) {
			return array();
		}
		$term = sanitize_text_field( $term );
		$lang = $this->requested_language( sanitize_key( $language ), false );
		if ( '' !== $language && '' === $lang ) {
			return array();
		}
		$lang = $lang ?: $this->default_language();
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $term ) : strlen( $term );
		if ( $length < 2 || $length > 100 ) {
			return array();
		}
		$query = new WP_Query( array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'has_password'           => false,
			's'                      => $term,
			'posts_per_page'         => 8,
			'lang'                   => $lang,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => true,
		) );
		$items = array();
		foreach ( $this->posts_for_language( $query->posts, $lang ) as $post ) {
			if ( '' !== $post->post_password ) {
				continue;
			}
			$terms = $this->post_terms_path( $post, $lang );
			$last = end( $terms );
			$items[] = array(
				'title'    => get_the_title( $post ),
				'url'      => $this->article_url( $post, $lang ),
				'excerpt'  => $this->excerpt_for_post( $post ),
				'category' => $last instanceof WP_Term ? $last->name : '',
			);
		}
		if ( count( $items ) < 8 ) {
			foreach ( $this->matching_kb_topics( $term, $lang ) as $topic ) {
				$items[] = array( 'title' => $topic->name, 'url' => $this->term_url( $topic, $lang ),
					'excerpt' => wp_strip_all_tags( $topic->description ), 'category' => $this->localized_label( 'section_kicker', $lang ) );
				if ( count( $items ) >= 8 ) { break; }
			}
		}
		return $items;
	}
}
