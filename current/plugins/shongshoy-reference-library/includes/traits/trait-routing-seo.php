<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Routing_SEO {

	public function add_rewrite_rules() {
		add_rewrite_rule( '^islam/?$', 'index.php?shongshoy_islam_view=index', 'top' );
		add_rewrite_rule( '^islam-sitemap\.xml$', 'index.php?shongshoy_islam_sitemap=all', 'top' );
		add_rewrite_rule( '^islam-quran-sitemap\.xml$', 'index.php?shongshoy_islam_sitemap=quran', 'top' );
		add_rewrite_rule( '^islam-hadith-([a-z0-9-]+)-sitemap\.xml$', 'index.php?shongshoy_islam_sitemap=hadith_collection&shongshoy_islam_collection=$matches[1]', 'top' );
		add_rewrite_rule( '^islam/search/?$', 'index.php?shongshoy_islam_view=search', 'top' );
		add_rewrite_rule( '^books-sitemap\.xml$', 'index.php?shongshoy_islam_sitemap=books', 'top' );

		if ( $this->books_enabled() ) {
			$books = $this->rewrite_slug( $this->get_books_base_slug() );
			add_rewrite_rule( '^' . $books . '/search/?$', 'index.php?shongshoy_islam_view=books_search', 'top' );
			add_rewrite_rule( '^' . $books . '/?$', 'index.php?shongshoy_islam_view=books_index', 'top' );
			add_rewrite_rule( '^' . $books . '/([^/]+)/?$', 'index.php?shongshoy_islam_view=books_author&shongshoy_book_author=$matches[1]', 'top' );
			add_rewrite_rule( '^' . $books . '/([^/]+)/([^/]+)/?$', 'index.php?shongshoy_islam_view=books_book&shongshoy_book_author=$matches[1]&shongshoy_book_slug=$matches[2]', 'top' );
			add_rewrite_rule( '^' . $books . '/([^/]+)/([^/]+)/([^/]+)/?$', 'index.php?shongshoy_islam_view=books_chapter&shongshoy_book_author=$matches[1]&shongshoy_book_slug=$matches[2]&shongshoy_book_chapter=$matches[3]', 'top' );
		}

		if ( $this->is_module_enabled( 'quran' ) ) {
			$quran = $this->rewrite_slug( $this->get_module_route( 'quran' ) );
			add_rewrite_rule( '^islam/' . $quran . '/?$', 'index.php?shongshoy_islam_view=quran_index&shongshoy_islam_module=quran', 'top' );
			add_rewrite_rule( '^islam/' . $quran . '/([0-9]+)/?$', 'index.php?shongshoy_islam_view=quran_surah&shongshoy_islam_module=quran&shongshoy_islam_surah=$matches[1]', 'top' );
			add_rewrite_rule( '^islam/' . $quran . '/([0-9]+)/([0-9]+)/?$', 'index.php?shongshoy_islam_view=quran_ayah&shongshoy_islam_module=quran&shongshoy_islam_surah=$matches[1]&shongshoy_islam_ayah=$matches[2]', 'top' );
		}

		if ( $this->is_module_enabled( 'hadith' ) ) {
			$hadith = $this->rewrite_slug( $this->get_module_route( 'hadith' ) );
			add_rewrite_rule( '^islam/' . $hadith . '/?$', 'index.php?shongshoy_islam_view=hadith_index&shongshoy_islam_module=hadith', 'top' );
			add_rewrite_rule( '^islam/' . $hadith . '/([^/]+)/?$', 'index.php?shongshoy_islam_view=hadith_collection&shongshoy_islam_module=hadith&shongshoy_islam_collection=$matches[1]', 'top' );
			add_rewrite_rule( '^islam/' . $hadith . '/([^/]+)/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=hadith_chapter&shongshoy_islam_module=hadith&shongshoy_islam_collection=$matches[1]&shongshoy_islam_range_start=$matches[2]&shongshoy_islam_range_end=$matches[3]', 'top' );
			add_rewrite_rule( '^islam/' . $hadith . '/([^/]+)/chapter/([0-9]+)/hadith/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=hadith_chapter&shongshoy_islam_module=hadith&shongshoy_islam_collection=$matches[1]&shongshoy_islam_chapter=$matches[2]&shongshoy_islam_range_start=$matches[3]&shongshoy_islam_range_end=$matches[4]', 'top' );
			add_rewrite_rule( '^islam/' . $hadith . '/([^/]+)/chapter/([0-9]+)/?$', 'index.php?shongshoy_islam_view=hadith_chapter&shongshoy_islam_module=hadith&shongshoy_islam_collection=$matches[1]&shongshoy_islam_chapter=$matches[2]', 'top' );
			add_rewrite_rule( '^islam/' . $hadith . '/([^/]+)/([0-9]+)/?$', 'index.php?shongshoy_islam_view=hadith_single&shongshoy_islam_module=hadith&shongshoy_islam_collection=$matches[1]&shongshoy_islam_number=$matches[2]', 'top' );
		}

		if ( $this->is_module_enabled( 'fathul_bari' ) ) {
			$fathul_bari = $this->rewrite_slug( $this->get_module_route( 'fathul_bari' ) );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/?$', 'index.php?shongshoy_islam_view=fathul_bari_index&shongshoy_islam_module=fathul_bari', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/vol-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_volume&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/vol-([0-9]+)/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_range&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]&shongshoy_islam_range_start=$matches[2]&shongshoy_islam_range_end=$matches[3]', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/vol-([0-9]+)/page-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_page&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]&shongshoy_islam_fathul_sequence=$matches[2]', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/volume/([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_volume&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/volume/([0-9]+)/pages/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_range&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]&shongshoy_islam_range_start=$matches[2]&shongshoy_islam_range_end=$matches[3]', 'top' );
			add_rewrite_rule( '^islam/' . $fathul_bari . '/volume/([0-9]+)/page/([0-9]+)/?$', 'index.php?shongshoy_islam_view=fathul_bari_page&shongshoy_islam_module=fathul_bari&shongshoy_islam_fathul_volume=$matches[1]&shongshoy_islam_fathul_sequence=$matches[2]', 'top' );
		}

		if ( $this->is_module_enabled( 'fatwa' ) ) {
			$fatwa = $this->rewrite_slug( $this->get_module_route( 'fatwa' ) );
			add_rewrite_rule( '^islam/' . $fatwa . '/?$', 'index.php?shongshoy_islam_view=fatwa_index&shongshoy_islam_module=fatwa', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/?$', 'index.php?shongshoy_islam_view=fatwa_book&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/vol-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_volume&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/vol-([0-9]+)/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_range&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]&shongshoy_islam_range_start=$matches[3]&shongshoy_islam_range_end=$matches[4]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/vol-([0-9]+)/page-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_page&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]&shongshoy_islam_fatwa_page=$matches[3]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/volume/([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_volume&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/volume/([0-9]+)/pages/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_range&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]&shongshoy_islam_range_start=$matches[3]&shongshoy_islam_range_end=$matches[4]', 'top' );
			add_rewrite_rule( '^islam/' . $fatwa . '/([^/]+)/volume/([0-9]+)/page/([0-9]+)/?$', 'index.php?shongshoy_islam_view=fatwa_page&shongshoy_islam_module=fatwa&shongshoy_islam_fatwa_book=$matches[1]&shongshoy_islam_fatwa_volume=$matches[2]&shongshoy_islam_fatwa_page=$matches[3]', 'top' );
		}

		foreach ( array( 'seerat' ) as $module ) {
			if ( ! $this->is_module_enabled( $module ) ) {
				continue;
			}

			$route = $this->rewrite_slug( $this->get_module_route( $module ) );
			add_rewrite_rule( '^islam/' . $route . '/?$', 'index.php?shongshoy_islam_view=generic_index&shongshoy_islam_module=' . $module, 'top' );
			add_rewrite_rule( '^islam/' . $route . '/([^/]+)/?$', 'index.php?shongshoy_islam_view=generic_single&shongshoy_islam_module=' . $module . '&shongshoy_islam_generic_slug=$matches[1]', 'top' );
		}

		/*
		 * Tafsir is a first-class route. Do not make its public URLs depend on an
		 * older saved module matrix: installations upgraded from earlier releases
		 * did not have a tafsir row and otherwise received a WordPress 404.
		 */
		$tafsir = 'tafsir';
		add_rewrite_rule( '^islam/' . $tafsir . '/?$', 'index.php?shongshoy_islam_view=tafsir_index&shongshoy_islam_module=tafsir', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/(ibn-kathir|abu-bakr-zakaria)/?$', 'index.php?shongshoy_islam_view=source_tafsir_book&shongshoy_islam_module=tafsir&shongshoy_islam_tafsir_slug=$matches[1]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/(ibn-kathir|abu-bakr-zakaria)/([0-9]+)/?$', 'index.php?shongshoy_islam_view=source_tafsir_surah&shongshoy_islam_module=tafsir&shongshoy_islam_tafsir_slug=$matches[1]&shongshoy_islam_tafsir_surah=$matches[2]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/qurtubi/?$', 'index.php?shongshoy_islam_view=qurtubi_book&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=qurtubi', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/qurtubi/vol-([0-9]+)/?$', 'index.php?shongshoy_islam_view=qurtubi_volume&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=qurtubi&shongshoy_islam_qurtubi_volume=$matches[1]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/qurtubi/vol-([0-9]+)/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=qurtubi_range&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=qurtubi&shongshoy_islam_qurtubi_volume=$matches[1]&shongshoy_islam_range_start=$matches[2]&shongshoy_islam_range_end=$matches[3]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/qurtubi/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=qurtubi_range&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=qurtubi&shongshoy_islam_range_start=$matches[1]&shongshoy_islam_range_end=$matches[2]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/manthur/?$', 'index.php?shongshoy_islam_view=manthur_book&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=manthur', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/manthur/vol-([0-9]+)/?$', 'index.php?shongshoy_islam_view=manthur_volume&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=manthur&shongshoy_islam_manthur_volume=$matches[1]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/manthur/vol-([0-9]+)/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=manthur_range&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=manthur&shongshoy_islam_manthur_volume=$matches[1]&shongshoy_islam_range_start=$matches[2]&shongshoy_islam_range_end=$matches[3]', 'top' );
		add_rewrite_rule( '^islam/' . $tafsir . '/manthur/([0-9]+)-([0-9]+)/?$', 'index.php?shongshoy_islam_view=manthur_range&shongshoy_islam_module=tafsir&shongshoy_islam_generic_slug=manthur&shongshoy_islam_range_start=$matches[1]&shongshoy_islam_range_end=$matches[2]', 'top' );
	}


	public function polylang_preferred_language( $language, $cookie = false ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $language;
		}

		return $this->is_virtual_frontend_path() ? 'bn' : $language;
	}

	public function polylang_get_current_language( $language ) {
		if ( ! $this->is_virtual_frontend_path() || ! function_exists( 'PLL' ) ) {
			return $language;
		}

		$polylang = PLL();
		if ( ! is_object( $polylang ) || ! isset( $polylang->model ) ) {
			return $language;
		}

		$bangla = $polylang->model->get_language( 'bn' );
		return $bangla instanceof PLL_Language ? $bangla : $language;
	}

	public function polylang_translation_url( $url, $slug ) {
		if ( ! $this->is_virtual_frontend_path() || ! $this->is_virtual_request() ) {
			return $url;
		}

		// These routes have Bengali content, not translated WordPress posts.
		return 'bn' === $slug && ! $this->get_current_error() ? $this->get_canonical_url() : '';
	}

	public function polylang_switcher_args( $args ) {
		if ( $this->is_virtual_frontend_path() && $this->is_virtual_request() ) {
			$args['hide_if_no_translation'] = 1;
			$args['force_home']             = 0;
		}
		return $args;
	}

	public function polylang_hreflang_attributes( $attributes ) {
		return $this->is_virtual_frontend_path() ? array() : $attributes;
	}

	private function is_virtual_frontend_path() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		$path = $this->get_request_path();
		return $this->is_virtual_library_path( $path ) || (bool) $this->strip_polylang_prefix_from_virtual_path( $path );
	}

	public function polylang_home_url_black_list( $black_list ) {
		$black_list[] = array( 'file' => SHONGSHOY_REFERENCE_LIBRARY_DIR );
		return $black_list;
	}


	public function polylang_modify_rewrite_rule( $modify, $rule, $filter, $archive ) {
		foreach ( (array) $rule as $pattern => $target ) {
			if ( false !== strpos( (string) $target, 'shongshoy_islam_' ) || false !== strpos( (string) $target, 'shongshoy_book_' ) ) {
				return false;
			}

			$pattern = ltrim( (string) $pattern, '^' );
			if ( preg_match( '#^(islam(?:/|\\?|$)|books(?:/|\\?|$)|islam-|books-)#', $pattern ) ) {
				return false;
			}
		}

		return $modify;
	}


	public function polylang_check_canonical_url( $redirect_url, $language = null ) {
		$path = $this->get_request_path();
		if ( $this->is_virtual_library_path( $path ) || $this->strip_polylang_prefix_from_virtual_path( $path ) ) {
			return false;
		}

		return $redirect_url;
	}


	public function maybe_redirect_polylang_prefixed_virtual_urls() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$path = $this->strip_polylang_prefix_from_virtual_path( $this->get_request_path() );
		if ( ! $path ) {
			return;
		}

		$query         = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		$redirect_path = '/' . $path;
		if ( ! preg_match( '#\\.xml$#', $redirect_path ) ) {
			$redirect_path = trailingslashit( $redirect_path );
		}

		$redirect = $this->get_root_home_url( $redirect_path );
		if ( '' !== $query ) {
			$redirect .= '?' . $query;
		}

		wp_safe_redirect( $redirect, 301 );
		exit;
	}


	public function query_vars( $vars ) {
		return array_merge(
			$vars,
			array(
				'shongshoy_islam_view',
				'shongshoy_islam_module',
				'shongshoy_islam_collection',
				'shongshoy_islam_number',
				'shongshoy_islam_chapter',
				'shongshoy_islam_surah',
				'shongshoy_islam_ayah',
				'shongshoy_islam_generic_slug',
				'shongshoy_islam_sitemap',
				'shongshoy_islam_fathul_volume',
				'shongshoy_islam_fathul_sequence',
				'shongshoy_islam_range_start',
				'shongshoy_islam_range_end',
				'shongshoy_islam_fatwa_book',
				'shongshoy_islam_fatwa_volume',
				'shongshoy_islam_fatwa_page',
				'shongshoy_islam_qurtubi_volume',
					'shongshoy_islam_qurtubi_page',
					'shongshoy_islam_manthur_volume',
					'shongshoy_islam_tafsir_slug',
					'shongshoy_islam_tafsir_surah',
				'shongshoy_book_author',
				'shongshoy_book_slug',
				'shongshoy_book_chapter',
			)
		);
	}


	public function mark_virtual_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() || empty( $query->query_vars['shongshoy_islam_view'] ) ) {
			return;
		}

		$query->is_home     = false;
		$query->is_archive  = false;
		$query->is_search   = false;
		$query->is_page     = false;
		$query->is_single   = false;
		$query->is_singular = false;
		$query->is_404      = false;
		$query->set( 'no_found_rows', true );
	}

	public function virtual_posts_pre_query( $posts, $query ) {
		if ( is_admin() || ! $query->is_main_query() || empty( $query->query_vars['shongshoy_islam_view'] ) ) {
			return $posts;
		}

		// Do not let an unrelated recent post become this virtual page's identity.
		$query->post              = null;
		$query->queried_object    = null;
		$query->queried_object_id = 0;
		$query->found_posts       = 0;
		$query->max_num_pages     = 0;
		return array();
	}


	public function template_include( $template ) {
		if ( ! $this->is_virtual_request() ) {
			return $template;
		}

		if ( 'hadith_single' === $this->get_view() ) {
			$redirect = $this->get_hadith_single_redirect_url();
			if ( $redirect ) {
				wp_safe_redirect( $redirect, 301 );
				exit;
			}
		}

		status_header( $this->get_current_error() ? 404 : 200 );
		return SHONGSHOY_REFERENCE_LIBRARY_DIR . 'templates/virtual-page.php';
	}


	public function maybe_redirect_legacy_urls() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
		if ( '' === $path || 0 !== strpos( $path, 'islam/' ) ) {
			return;
		}

		$path         = rawurldecode( $path );
		$fathul_bari = preg_quote( $this->get_module_route( 'fathul_bari' ), '#' );
		$fatwa       = preg_quote( $this->get_module_route( 'fatwa' ), '#' );
		$hadith      = preg_quote( $this->get_module_route( 'hadith' ), '#' );

		if ( preg_match( '#^islam/' . $fathul_bari . '/volume/?$#', $path ) ) {
			wp_safe_redirect( $this->get_root_home_url( $this->get_fathul_bari_route_base() ), 301 );
			exit;
		}

		if ( preg_match( '#^islam/' . $fatwa . '/([^/]+)/volume/?$#', $path, $matches ) ) {
			wp_safe_redirect( $this->get_fatwa_book_url( $matches[1] ), 301 );
			exit;
		}

		if ( preg_match( '#^islam/' . $hadith . '/([^/]+)/chapter/?$#', $path, $matches ) ) {
			wp_safe_redirect( $this->get_root_home_url( $this->get_hadith_route_base() . sanitize_key( $matches[1] ) . '/' ), 301 );
			exit;
		}

		if ( ! $this->is_virtual_request() || $this->get_current_error() ) {
			return;
		}

		$is_legacy_path = preg_match( '#^islam/' . $fathul_bari . '/volume/[0-9]+(?:/(?:pages/[0-9]+-[0-9]+|page/[0-9]+))?/?$#', $path )
			|| preg_match( '#^islam/' . $fatwa . '/[^/]+/volume/[0-9]+(?:/(?:pages/[0-9]+-[0-9]+|page/[0-9]+))?/?$#', $path )
			|| preg_match( '#^islam/' . $hadith . '/[^/]+/chapter/[0-9]+(?:/hadith/[0-9]+-[0-9]+)?/?$#', $path );

		if ( ! $is_legacy_path ) {
			return;
		}

		$canonical      = $this->get_canonical_url();
		$canonical_path = trim( (string) wp_parse_url( $canonical, PHP_URL_PATH ), '/' );
		if ( $canonical && $canonical_path && $canonical_path !== trim( $path, '/' ) ) {
			wp_safe_redirect( $canonical, 301 );
			exit;
		}
	}


	public function pre_handle_404( $preempt, $query ) {
		if ( $query->is_main_query() && $this->is_virtual_request() ) {
			if ( 'quran_ayah' === $this->get_view() && ! $this->is_valid_quran_ayah( $this->get_surah_number(), $this->get_ayah_number() ) ) {
				$query->set_404();
				status_header( 404 );
				nocache_headers();
				return true;
			}

			$query->is_404 = false;
			return true;
		}

		return $preempt;
	}


	public function disable_canonical_redirect( $redirect_url, $requested_url ) {
		return $this->is_virtual_request() ? false : $redirect_url;
	}


	public function body_class( $classes ) {
		if ( $this->is_virtual_request() ) {
			$classes[] = 'shongshoy-islam-page';
			$classes[] = 'single';
			$classes[] = 'cm-no-sidebar';
			$classes[] = 'ss-islam-no-sidebar';
		}

		return $classes;
	}


	public function enqueue_assets() {
		if ( ! $this->is_virtual_request() ) {
			return;
		}

		wp_enqueue_style( 'shongshoy-islam', SHONGSHOY_REFERENCE_LIBRARY_URL . 'assets/css/islam.css', array(), SHONGSHOY_REFERENCE_LIBRARY_VERSION );
		wp_enqueue_script( 'shongshoy-islam', SHONGSHOY_REFERENCE_LIBRARY_URL . 'assets/js/islam.js', array(), SHONGSHOY_REFERENCE_LIBRARY_VERSION, true );
		if ( $this->reference_search_enabled() && 'search' === $this->get_view() && '' !== $this->get_search_query() && $this->get_reference_search_cx() ) {
			wp_enqueue_script( 'shongshoy-islam-google-cse', 'https://cse.google.com/cse.js?cx=' . rawurlencode( $this->get_reference_search_cx() ), array(), null, true );
			wp_script_add_data( 'shongshoy-islam-google-cse', 'async', true );
		}
		if ( 'books_search' === $this->get_view() && '' !== $this->get_search_query() ) {
			$search_engine_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) get_option( self::OPTION_BOOKS_SEARCH_ENGINE_ID, self::DEFAULT_BOOKS_SEARCH_ENGINE_ID ) );
			if ( '' !== $search_engine_id ) {
				wp_enqueue_script( 'shongshoy-books-google-cse', 'https://cse.google.com/cse.js?cx=' . rawurlencode( $search_engine_id ), array(), null, true );
				wp_script_add_data( 'shongshoy-books-google-cse', 'async', true );
			}
		}
		wp_localize_script(
			'shongshoy-islam',
			'ShongshoyIslam',
			array(
				'copy_success' => __( 'কপি হয়েছে', 'islam' ),
				'copy_failed'  => __( 'কপি করা যায়নি', 'islam' ),
				'link_copied'  => __( 'লিংক কপি হয়েছে', 'islam' ),
			)
		);
	}


	public function suppress_article_extras() {
		if ( ! $this->is_virtual_request() ) {
			return;
		}

		if ( function_exists( 'shongshoy_add_about_section_to_content' ) ) {
			remove_filter( 'the_content', 'shongshoy_add_about_section_to_content' );
		}
		if ( function_exists( 'ss_fn_convert_double_parentheses_footnotes' ) ) {
			remove_filter( 'the_content', 'ss_fn_convert_double_parentheses_footnotes', 12 );
		}
		if ( function_exists( 'ss_native_toc_filter_content' ) ) {
			remove_filter( 'the_content', 'ss_native_toc_filter_content', 9 );
		}
	}



	public function dequeue_extra_assets() {
		if ( ! $this->is_virtual_request() ) {
			return;
		}

		foreach ( array( 'ss-native-toc', 'toc-screen', 'toc-screen-css', 'table-of-contents-plus', 'table-of-contents-plus-css' ) as $handle ) {
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}

		foreach ( array( 'toc-front', 'toc-front-js', 'table-of-contents-plus', 'table-of-contents-plus-js' ) as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
		}
	}


	public function document_title_parts( $parts ) {
		if ( $this->is_virtual_request() ) {
			$parts['title'] = $this->get_page_title();
		}

		return $parts;
	}


	public function pre_get_document_title( $title ) {
		return ( $this->is_virtual_request() && ! $this->get_current_error() ) ? $this->get_document_title() : $title;
	}


	public function wp_title( $title, $sep = '', $seplocation = '' ) {
		return ( $this->is_virtual_request() && ! $this->get_current_error() ) ? $this->get_document_title() : $title;
	}


	public function rank_math_frontend_title( $title ) {
		return ( $this->is_virtual_request() && ! $this->get_current_error() ) ? $this->get_document_title() : $title;
	}


	public function disable_rank_math_frontend( $disable ) {
		return $this->is_virtual_request() ? true : $disable;
	}


	public function rank_math_frontend_description( $description ) {
		return ( $this->is_virtual_request() && ! $this->get_current_error() ) ? $this->get_meta_description() : $description;
	}


	public function rank_math_frontend_canonical( $canonical ) {
		return ( $this->is_virtual_request() && ! $this->get_current_error() ) ? $this->get_canonical_url() : $canonical;
	}


	public function rank_math_frontend_robots( $robots ) {
		if ( ! $this->is_virtual_request() || $this->get_current_error() || 'search' !== $this->get_view() ) {
			return $robots;
		}

		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';

		return $robots;
	}


	public function disable_rank_math_head_for_virtual_pages() {
		if ( $this->is_virtual_request() ) {
			remove_all_actions( 'rank_math/head' );
		}
	}


	public function render_document_title_tag() {
		if ( ! $this->is_virtual_request() || $this->get_current_error() ) {
			return;
		}

		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		echo "\n" . '<title>' . esc_html( $this->get_document_title() ) . '</title>' . "\n";
	}


	public function virtual_robots( $robots ) {
		if ( ! $this->get_enable_seo_head() || ! $this->is_virtual_request() || $this->get_current_error() ) return $robots;
		if ( 'search' === $this->get_view() || ! get_option( 'blog_public' ) ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
			if ( empty( $robots['nofollow'] ) ) $robots['follow'] = true;
		} elseif ( empty( $robots['noindex'] ) ) {
			$robots += array( 'max-snippet' => '-1', 'max-video-preview' => '-1', 'max-image-preview' => 'large' );
		}
		return $robots;
	}

	public function render_seo_head() {
		if ( ! $this->get_enable_seo_head() || ! $this->is_virtual_request() || $this->get_current_error() ) {
			return;
		}

		$image = $this->get_virtual_page_image();
		echo "\n" . '<link rel="canonical" href="' . esc_url( $this->get_canonical_url() ) . '">' . "\n";
		echo '<meta name="description" content="' . esc_attr( $this->get_meta_description() ) . '">' . "\n";
		echo '<meta property="og:type" content="' . esc_attr( $this->is_single_reference_view() ? 'article' : 'website' ) . '">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $this->get_document_title() ) . '">' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $this->get_meta_description() ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( $this->get_canonical_url() ) . '">' . "\n";
		echo '<meta property="og:locale" content="bn_BD">' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( $this->get_seo_title_suffix() ) . '">' . "\n";
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $this->get_document_title() ) . '">' . "\n";
		echo '<meta name="twitter:description" content="' . esc_attr( $this->get_meta_description() ) . '">' . "\n";
		if ( $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $this->get_schema(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
	}


	private function get_virtual_page_image() {
		if ( in_array( $this->get_view(), array( 'books_book', 'books_chapter' ), true ) ) {
			$data = $this->get_current_data();
			if ( is_array( $data ) && ! empty( $data['book'] ) ) {
				$image = $this->book_featured_image( $data['book'], $this->value( $data, 'manifest', array() ) );
				if ( $image ) {
					return $image;
				}
			}
		}

		return $this->get_seo_default_image();
	}


	public function maybe_render_sitemap() {
		$sitemap = sanitize_key( get_query_var( 'shongshoy_islam_sitemap' ) );
		if ( ! $sitemap ) {
			$request_path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
			$request_path = trim( (string) wp_parse_url( $request_path, PHP_URL_PATH ), '/' );
			if ( 'islam-sitemap.xml' === $request_path ) {
				$sitemap = 'all';
			} elseif ( 'islam-quran-sitemap.xml' === $request_path ) {
				$sitemap = 'quran';
			} elseif ( 'books-sitemap.xml' === $request_path ) {
				$sitemap = 'books';
			} elseif ( preg_match( '/^islam-hadith-([a-z0-9-]+)-sitemap\.xml$/', $request_path, $match ) ) {
				$sitemap = 'hadith_collection';
				set_query_var( 'shongshoy_islam_collection', sanitize_key( $match[1] ) );
			} else {
				return;
			}
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach ( $this->get_sitemap_urls_by_type( $sitemap ) as $url ) {
			echo "\t<url><loc>" . $this->xml_escape( $url ) . "</loc></url>\n";
		}

		echo '</urlset>';
		exit;
	}


	public function rank_math_sitemap_index( $xml ) {
		$xml .= "\n\t<sitemap>\n\t\t<loc>" . $this->xml_escape( $this->get_root_home_url( '/islam-sitemap.xml' ) ) . "</loc>\n\t</sitemap>";
		$xml .= "\n\t<sitemap>\n\t\t<loc>" . $this->xml_escape( $this->get_root_home_url( '/islam-quran-sitemap.xml' ) ) . "</loc>\n\t</sitemap>";
		if ( $this->books_enabled() && absint( get_option( self::OPTION_BOOKS_SITEMAP, 1 ) ) ) {
			$xml .= "\n\t<sitemap>\n\t\t<loc>" . $this->xml_escape( $this->get_root_home_url( '/books-sitemap.xml' ) ) . "</loc>\n\t</sitemap>";
		}
		foreach ( $this->get_hadith_collection_sitemap_files() as $sitemap_url ) {
			$xml .= "\n\t<sitemap>\n\t\t<loc>" . $this->xml_escape( $sitemap_url ) . "</loc>\n\t</sitemap>";
		}
		return $xml;
	}


	private function get_sitemap_urls_by_type( $sitemap ) {
		if ( 'quran' === $sitemap ) {
			return $this->get_quran_ayah_sitemap_urls();
		}

		if ( 'hadith_collection' === $sitemap ) {
			return $this->get_hadith_collection_sitemap_urls( $this->get_collection_slug() );
		}

		if ( 'books' === $sitemap ) {
			return $this->get_books_sitemap_urls();
		}

		return $this->get_sitemap_urls();
	}


	private function get_sitemap_urls() {
		$urls = array( $this->get_root_home_url( '/islam/' ) );

		if ( $this->is_module_enabled( 'quran' ) ) {
			$urls = array_merge( $urls, $this->get_quran_sitemap_urls() );
		}

		if ( $this->is_module_enabled( 'hadith' ) ) {
			$urls = array_merge( $urls, $this->get_hadith_sitemap_urls() );
		}

		if ( $this->is_module_enabled( 'fathul_bari' ) ) {
			$urls = array_merge( $urls, $this->get_fathul_bari_sitemap_urls() );
		}

		if ( $this->is_module_enabled( 'fatwa' ) ) {
			$urls = array_merge( $urls, $this->get_fatwa_sitemap_urls() );
		}

		if ( $this->is_module_enabled( 'tafsir' ) ) {
			$urls = array_merge( $urls, $this->get_tafsir_source_sitemap_urls(), $this->get_qurtubi_sitemap_urls(), $this->get_manthur_sitemap_urls() );
		}

		foreach ( array( 'seerat' ) as $module ) {
			if ( $this->is_module_enabled( $module ) ) {
				$urls = array_merge( $urls, $this->get_generic_sitemap_urls( $module ) );
			}
		}

		$urls = array_values( array_unique( array_filter( array_map( 'esc_url_raw', $urls ) ) ) );
		sort( $urls );

		return $urls;
	}


	private function get_tafsir_source_sitemap_urls() {
		$urls = array();
		foreach ( $this->get_dedicated_tafsir_sources() as $source ) {
			$slug = sanitize_key( $this->value( $source, 'public_slug', '' ) );
			if ( ! $slug ) { continue; }
			$urls[] = $this->get_dedicated_tafsir_book_url( $slug );
			for ( $surah = 1; $surah <= 114; $surah++ ) {
				$urls[] = $this->get_dedicated_tafsir_surah_url( $slug, $surah );
			}
		}
		return $urls;
	}


	private function get_quran_sitemap_urls() {
		$urls     = array( $this->get_root_home_url( $this->get_quran_route_base() ) );
		$chapters = $this->get_quran_chapters();

		if ( empty( $chapters ) ) {
			for ( $surah = 1; $surah <= 114; $surah++ ) {
				$urls[] = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' );
			}
			return $urls;
		}

		foreach ( $chapters as $chapter ) {
			$surah = absint( $this->value( $chapter, 'id', 0 ) );
			if ( $surah ) {
				$urls[] = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' );
			}
		}

		return $urls;
	}


	private function get_quran_ayah_sitemap_urls() {
		$urls     = array( $this->get_root_home_url( $this->get_quran_route_base() ) );
		$chapters = $this->get_quran_chapters();

		if ( empty( $chapters ) ) {
			for ( $surah = 1; $surah <= 114; $surah++ ) {
				$verses_count = $this->get_quran_chapter_verse_count( $surah );
				$urls[]       = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' );
				for ( $ayah = 1; $ayah <= $verses_count; $ayah++ ) {
					$urls[] = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . $ayah . '/' );
				}
			}
			return $urls;
		}

		foreach ( $chapters as $chapter ) {
			$surah        = absint( $this->value( $chapter, 'id', 0 ) );
			$verses_count = absint( $this->value( $chapter, 'verses_count', $this->get_quran_chapter_verse_count( $surah ) ) );
			if ( ! $surah || ! $verses_count ) {
				continue;
			}

			$urls[] = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' );
			for ( $ayah = 1; $ayah <= $verses_count; $ayah++ ) {
				$urls[] = $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . $ayah . '/' );
			}
		}

		return $urls;
	}


	private function get_hadith_collection_sitemap_files() {
		$collections = $this->get_hadith_collections();
		if ( is_wp_error( $collections ) || ! is_array( $collections ) ) {
			return array();
		}

		$urls = array();
		foreach ( $this->sort_hadith_collections( $collections ) as $collection ) {
			$slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
			if ( $slug ) {
				$urls[] = $this->get_root_home_url( '/islam-hadith-' . $slug . '-sitemap.xml' );
			}
		}

		return $urls;
	}


	private function get_hadith_collection_sitemap_urls( $slug ) {
		$slug = sanitize_key( $slug );
		if ( ! $slug ) {
			return array();
		}

		$count       = 0;
		$collections = $this->get_hadith_collections();
		if ( is_array( $collections ) ) {
			foreach ( $collections as $collection ) {
				if ( $slug === sanitize_key( $this->value( $collection, 'slug', '' ) ) ) {
					$count = absint( $this->value( $collection, 'hadith_count', 0 ) );
					break;
				}
			}
		}

		$urls   = array( $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' ) );
		$meta   = $this->get_hadith_collection_meta( $slug );
		$ranges = array();
		if ( ! is_wp_error( $meta ) && ! empty( $meta['chapters'] ) && is_array( $meta['chapters'] ) ) {
			foreach ( $meta['chapters'] as $chapter ) {
				$chapter_number = $this->value( $chapter, 'chapter_number', '' );
				if ( $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
					$urls[] = $this->get_hadith_chapter_url( $slug, $chapter_number, $this->value( $chapter, 'hadith_range', '' ) );
				}

				$range = $this->parse_numeric_range( $this->value( $chapter, 'hadith_range', '' ) );
				if ( ! empty( $range ) ) {
					$ranges[] = array( absint( $range['start'] ), absint( $range['end'] ) );
				}
			}
		}

		if ( $this->is_jsonl_hadith_collection( $slug ) || ! $this->get_include_single_hadith_sitemap() ) {
			return array_values( array_unique( $urls ) );
		}

		if ( $count ) {
			for ( $number = 1; $number <= $count; $number++ ) {
				$urls[] = $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' . $number . '/' );
			}
		} elseif ( ! empty( $ranges ) ) {
			foreach ( $ranges as $range ) {
				for ( $number = $range[0]; $number <= $range[1]; $number++ ) {
					$urls[] = $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' . $number . '/' );
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}


	private function get_fathul_bari_sitemap_urls() {
		$urls = array( $this->get_root_home_url( $this->get_fathul_bari_route_base() ) );
		foreach ( $this->get_fathul_bari_volumes() as $volume => $meta ) {
			$urls[] = $this->get_fathul_bari_volume_url( $volume );
			foreach ( $this->get_printed_page_ranges( $meta['first_printed_page'], $meta['last_printed_page'] ) as $range ) {
				$urls[] = $this->get_fathul_bari_range_url( $volume, $range['start'], $range['end'] );
			}
			if ( $this->get_include_single_reference_sitemap() ) {
				for ( $printed_page = $meta['first_printed_page']; $printed_page <= $meta['last_printed_page']; $printed_page++ ) {
					$urls[] = $this->get_fathul_bari_page_url( $volume, $printed_page );
				}
			}
		}

		return $urls;
	}


	private function get_fatwa_sitemap_urls() {
		$urls = array( $this->get_root_home_url( $this->get_fatwa_route_base() ) );

		foreach ( $this->get_fatwa_books() as $slug => $book ) {
			$urls[] = $this->get_fatwa_book_url( $slug );
			foreach ( $this->get_fatwa_book_volumes( $slug ) as $volume => $meta ) {
				$urls[] = $this->get_fatwa_volume_url( $slug, $volume );
				foreach ( $this->get_printed_page_ranges( $meta['first_printed_page'], $meta['last_printed_page'] ) as $range ) {
					$urls[] = $this->get_fatwa_range_url( $slug, $volume, $range['start'], $range['end'] );
				}
				if ( $this->get_include_single_reference_sitemap() ) {
					for ( $page = $meta['first_printed_page']; $page <= $meta['last_printed_page']; $page++ ) {
						$urls[] = $this->get_fatwa_page_url( $slug, $volume, $page );
					}
				}
			}
		}

		return $urls;
	}


	private function get_hadith_sitemap_urls() {
		$urls        = array( $this->get_root_home_url( $this->get_hadith_route_base() ) );
		$collections = $this->get_hadith_collections();

		if ( is_wp_error( $collections ) || ! is_array( $collections ) ) {
			return $urls;
		}

		$collections = $this->sort_hadith_collections( $collections );

		foreach ( $collections as $collection ) {
			$slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
			if ( ! $slug ) {
				continue;
			}

			$urls[] = $this->get_root_home_url( $this->hadith_url( $this->value( $collection, 'url', '/hadith/' . $slug . '/' ) ) );

			$meta = $this->get_hadith_collection_meta( $slug );
			if ( is_wp_error( $meta ) || empty( $meta['chapters'] ) || ! is_array( $meta['chapters'] ) ) {
				continue;
			}

			foreach ( $meta['chapters'] as $chapter ) {
				$chapter_number = $this->value( $chapter, 'chapter_number', '' );
				if ( $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
					$urls[] = $this->get_hadith_chapter_url( $slug, $chapter_number, $this->value( $chapter, 'hadith_range', '' ) );
				}
			}
		}

		return $urls;
	}


	private function get_generic_sitemap_urls( $module ) {
		$urls = array( $this->get_root_home_url( $this->get_generic_route_base( $module ) ) );
		$data = $this->get_generic_index_data( $module );

		if ( is_wp_error( $data ) ) {
			return $urls;
		}

		foreach ( $this->normalize_generic_items( $data ) as $item ) {
			$urls[] = $this->generic_item_url( $module, $item );
		}

		return $urls;
	}


	private function xml_escape( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_COMPAT, get_bloginfo( 'charset' ) ?: 'UTF-8' );
	}


	private function get_view() {
		return sanitize_key( get_query_var( 'shongshoy_islam_view' ) );
	}


	private function get_collection_slug() {
		return preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) get_query_var( 'shongshoy_islam_collection' ) ) );
	}


	private function get_hadith_number() {
		return absint( get_query_var( 'shongshoy_islam_number' ) );
	}


	private function get_chapter_number() {
		$raw_chapter = get_query_var( 'shongshoy_islam_chapter' );
		if ( $this->is_valid_hadith_chapter_number( $raw_chapter ) ) {
			return absint( $raw_chapter );
		}

		if ( 'hadith_chapter' !== $this->get_view() ) {
			return null;
		}

		$range = $this->get_requested_hadith_range_from_query();

		return empty( $range ) ? null : $this->get_hadith_chapter_number_for_range( $this->get_collection_slug(), $range );
	}


	private function get_hadith_chapter_number_for_range( $slug, $range ) {
		$range = $this->parse_numeric_range( $range );
		if ( empty( $range ) ) {
			return null;
		}

		$meta     = $this->get_hadith_collection_meta( $slug );
		$chapters = is_array( $meta ) && isset( $meta['chapters'] ) && is_array( $meta['chapters'] ) ? $meta['chapters'] : array();
		$overlap  = null;
		foreach ( $chapters as $chapter ) {
			$chapter_range = $this->parse_numeric_range( $this->value( $chapter, 'hadith_range', '' ) );
			if ( empty( $chapter_range ) ) {
				continue;
			}

			if ( $range['start'] === $chapter_range['start'] && $range['end'] === $chapter_range['end'] ) {
				return absint( $this->value( $chapter, 'chapter_number', 0 ) );
			}

			if ( $range['start'] >= $chapter_range['start'] && $range['end'] <= $chapter_range['end'] ) {
				return absint( $this->value( $chapter, 'chapter_number', 0 ) );
			}

			if ( null === $overlap && $range['start'] <= $chapter_range['end'] && $range['end'] >= $chapter_range['start'] ) {
				$overlap = absint( $this->value( $chapter, 'chapter_number', 0 ) );
			}
		}

		if ( null !== $overlap ) {
			return $overlap;
		}

		return $this->get_hadith_chapter_number_from_range_records( $slug, $range );
	}


	private function get_hadith_chapter_number_from_range_records( $slug, $range ) {
		if ( $this->is_jsonl_hadith_collection( $slug ) ) {
			return null;
		}

		foreach ( array( 'start', 'end' ) as $edge ) {
			$number = absint( $this->value( $range, $edge, 0 ) );
			if ( ! $number ) {
				continue;
			}

			$hadith = $this->get_hadith_json( sanitize_key( $slug ) . '/hadith/' . $number . '.json' );
			if ( is_wp_error( $hadith ) || ! is_array( $hadith ) ) {
				continue;
			}

			$chapter_number = $this->value( $hadith, 'chapter_number', '' );
			if ( $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
				return absint( $chapter_number );
			}
		}

		return null;
	}


	private function get_surah_number() {
		return absint( get_query_var( 'shongshoy_islam_surah' ) );
	}


	private function get_ayah_number() {
		return absint( get_query_var( 'shongshoy_islam_ayah' ) );
	}


	private function get_root_home_url( $path = '' ) {
		$home = (string) get_option( 'home' );
		if ( '' === $home ) {
			$home = site_url();
		}

		$home = untrailingslashit( $home );
		if ( '' === $path ) {
			return $home;
		}

		return $home . '/' . ltrim( (string) $path, '/' );
	}


	private function get_request_path() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
		$path        = rawurldecode( $path );
		$home_path   = trim( rawurldecode( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ) ), '/' );
		if ( '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
			$path = ltrim( substr( $path, strlen( $home_path ) ), '/' );
		}
		return $path;
	}


	private function is_virtual_library_path( $path ) {
		$path       = trim( (string) $path, '/' );
		$books_base = rawurldecode( $this->get_books_base_slug() );

		if ( '' === $path ) {
			return false;
		}

		return (bool) (
			preg_match( '#^islam(?:/|$)#', $path )
			|| preg_match( '#^' . preg_quote( $books_base, '#' ) . '(?:/|$)#', $path )
			|| preg_match( '#^islam-(?:sitemap|quran-sitemap|hadith-[a-z0-9-]+-sitemap)\\.xml$#', $path )
			|| preg_match( '#^books-sitemap\\.xml$#', $path )
		);
	}


	private function strip_polylang_prefix_from_virtual_path( $path ) {
		$path = trim( (string) $path, '/' );
		if ( '' === $path || false === strpos( $path, '/' ) ) {
			return '';
		}

		list( $prefix, $rest ) = explode( '/', $path, 2 );
		if ( ! in_array( $prefix, $this->get_polylang_language_slugs(), true ) ) {
			return '';
		}

		$rest = trim( $rest, '/' );
		return $this->is_virtual_library_path( $rest ) ? $rest : '';
	}


	private function get_polylang_language_slugs() {
		$slugs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
		}

		$slugs = is_array( $slugs ) ? array_filter( array_map( 'sanitize_key', $slugs ) ) : array();
		if ( empty( $slugs ) ) {
			$slugs = array( 'bn', 'en', 'hi' );
		}

		return array_values( array_unique( $slugs ) );
	}


	private function is_virtual_request() {
		return (bool) get_query_var( 'shongshoy_islam_view' );
	}


	private function is_books_request() {
		return in_array( $this->get_view(), array( 'books_index', 'books_author', 'books_book', 'books_chapter', 'books_search' ), true );
	}


	private function hadith_url( $url ) {
		$url = $this->normalize_virtual_url( $url );
		if ( '' === $url ) {
			return '';
		}

		return preg_replace( '#^/hadith/#', $this->get_hadith_route_base(), $url );
	}


	private function get_hadith_item_full_data( $item ) {
		$item = is_array( $item ) ? $item : array();
		if ( $this->is_jsonl_hadith_collection( $this->get_collection_slug() ) ) {
			return $item;
		}

		$number = absint( $this->value( $item, 'hadith_number', 0 ) );
		if ( ! $number ) {
			return $item;
		}

		$full = $this->get_hadith_json( $this->get_collection_slug() . '/hadith/' . $number . '.json' );
		if ( is_wp_error( $full ) || ! is_array( $full ) ) {
			return $item;
		}

		foreach ( $full as $key => $value ) {
			if ( null === $value || '' === $value || array() === $value ) {
				continue;
			}

			$item[ $key ] = $value;
		}

		return $item;
	}


	private function get_hadith_chapter_url( $slug, $chapter_number, $range = '' ) {
		$slug           = sanitize_key( $slug );
		$chapter_number = is_scalar( $chapter_number ) ? trim( (string) $chapter_number ) : '';
		if ( ! $slug || ! $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
			return $this->get_root_home_url( $this->get_hadith_route_base() );
		}

		$chapter_number = absint( $chapter_number );
		$range = $this->parse_numeric_range( $range );
		if ( empty( $range ) ) {
			$chapter = $this->get_hadith_chapter_data( $slug, $chapter_number );
			if ( is_array( $chapter ) ) {
				$range = $this->get_hadith_chapter_range_from_data( $chapter );
			}
		}
		if ( ! empty( $range ) ) {
			return $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' . $range['start'] . '-' . $range['end'] . '/' );
		}

		return $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/chapter/' . $chapter_number . '/' );
	}


	private function is_valid_hadith_chapter_number( $chapter_number ) {
		if ( ! is_scalar( $chapter_number ) ) {
			return false;
		}

		return (bool) preg_match( '/^[0-9]+$/', trim( (string) $chapter_number ) );
	}


	private function get_current_hadith_chapter_range() {
		$range = $this->get_requested_hadith_range_from_query();
		if ( ! empty( $range ) ) {
			return $range;
		}

		return $this->get_hadith_chapter_range_from_data( $this->get_current_data() );
	}


	private function get_requested_hadith_range_from_query() {
		return $this->parse_numeric_range(
			array(
				'start' => get_query_var( 'shongshoy_islam_range_start' ),
				'end'   => get_query_var( 'shongshoy_islam_range_end' ),
			)
		);
	}


	private function get_hadith_chapter_range_from_data( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		$range = $this->parse_numeric_range( $this->value( $data, 'hadith_range', '' ) );
		if ( ! empty( $range ) ) {
			return $range;
		}

		$items = isset( $data['hadith'] ) && is_array( $data['hadith'] ) ? $data['hadith'] : array();
		$numbers = array();
		foreach ( $items as $item ) {
			$number = absint( $this->value( $item, 'hadith_number', 0 ) );
			if ( $number ) {
				$numbers[] = $number;
			}
		}

		if ( empty( $numbers ) ) {
			return array();
		}

		return array(
			'start' => min( $numbers ),
			'end'   => max( $numbers ),
		);
	}


	private function get_current_hadith_chapter_range_label() {
		$range = $this->get_current_hadith_chapter_range();
		return empty( $range ) ? '' : $range['start'] . '-' . $range['end'];
	}


	private function get_hadith_single_redirect_url() {
		$data = $this->get_current_data();
		if ( ! is_array( $data ) ) {
			return '';
		}

		$number         = absint( $this->value( $data, 'hadith_number', $this->get_hadith_number() ) );
		$chapter_number = $this->value( $data, 'chapter_number', '' );
		if ( ! $number || ! $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
			return '';
		}

		$chapter = $this->get_hadith_chapter_data( $this->get_collection_slug(), absint( $chapter_number ) );
		$url     = $this->get_hadith_chapter_url( $this->get_collection_slug(), $chapter_number, $this->get_hadith_chapter_range_from_data( $chapter ) );
		return $url . '#' . $number;
	}


	private function parse_numeric_range( $range ) {
		if ( is_array( $range ) && isset( $range['start'], $range['end'] ) ) {
			$start = absint( $range['start'] );
			$end   = absint( $range['end'] );
			return $start && $end && $start <= $end ? array( 'start' => $start, 'end' => $end ) : array();
		}

		if ( preg_match( '/([0-9\x{09E6}-\x{09EF}\x{06F0}-\x{06F9}]+)\s*[\-–—−]\s*([0-9\x{09E6}-\x{09EF}\x{06F0}-\x{06F9}]+)/u', (string) $range, $match ) ) {
			$start = $this->localized_number_to_int( $match[1] );
			$end   = $this->localized_number_to_int( $match[2] );
			return $start && $end && $start <= $end ? array( 'start' => $start, 'end' => $end ) : array();
		}

		return array();
	}


	private function sort_hadith_collections( $collections ) {
		$collections = array_values( (array) $collections );
		usort(
			$collections,
			function ( $left, $right ) {
				$left_slug  = sanitize_key( $this->value( $left, 'slug', '' ) );
				$right_slug = sanitize_key( $this->value( $right, 'slug', '' ) );
				$left_order = $this->hadith_collection_order( $left_slug );
				$right_order = $this->hadith_collection_order( $right_slug );

				if ( $left_order === $right_order ) {
					return strnatcasecmp( $this->value( $left, 'name_en', $left_slug ), $this->value( $right, 'name_en', $right_slug ) );
				}

				return $left_order <=> $right_order;
			}
		);

		return $collections;
	}


	private function hadith_collection_order( $slug ) {
		$order = array(
			'bukhari'    => 10,
			'muslim'     => 20,
			'musnad-ahmad' => 25,
			'abudaud'    => 30,
			'at-tirmizi' => 40,
			'al-nasai'   => 50,
			'ibne-mazah' => 60,
			'ibn-hibban' => 70,
			'razzak'     => 80,
			'mishkat'    => 90,
			'ad-darimi'  => 100,
			'bayhaqi'    => 110,
			'abi-shaybah' => 120,
			'hammam' => 130,
			'shuab-al-iman-bayhaqi' => 140,
		);

		return isset( $order[ $slug ] ) ? $order[ $slug ] : 999;
	}


	private function get_hadith_route_base() {
		return '/islam/' . $this->get_module_route( 'hadith' ) . '/';
	}


	private function get_fathul_bari_route_base() {
		return '/islam/' . $this->get_module_route( 'fathul_bari' ) . '/';
	}


	private function get_fathul_bari_volume() {
		return absint( get_query_var( 'shongshoy_islam_fathul_volume' ) );
	}


	private function get_fathul_bari_sequence() {
		return $this->get_fathul_bari_requested_sequence();
	}


	private function get_fathul_bari_requested_page() {
		return absint( get_query_var( 'shongshoy_islam_fathul_sequence' ) );
	}


	private function get_fathul_bari_requested_sequence() {
		return $this->get_fathul_bari_sequence_from_page_or_sequence( $this->get_fathul_bari_volume(), $this->get_fathul_bari_requested_page() );
	}


	private function get_fathul_bari_sequence_from_page_or_sequence( $volume, $value ) {
		$meta  = $this->get_fathul_bari_volume_meta( $volume );
		$value = absint( $value );

		if ( empty( $meta ) || ! $value ) {
			return 0;
		}

		if ( $value >= $meta['first_printed_page'] && $value <= $meta['last_printed_page'] ) {
			return $meta['first_sequence'] + ( $value - $meta['first_printed_page'] );
		}

		if ( $value >= $meta['first_sequence'] && $value <= $meta['last_sequence'] ) {
			return $value;
		}

		return 0;
	}


	private function get_fathul_bari_printed_page_for_sequence( $volume, $sequence ) {
		$meta     = $this->get_fathul_bari_volume_meta( $volume );
		$sequence = absint( $sequence );

		if ( empty( $meta ) || $sequence < $meta['first_sequence'] || $sequence > $meta['last_sequence'] ) {
			return 0;
		}

		return $meta['first_printed_page'] + ( $sequence - $meta['first_sequence'] );
	}


	private function get_fathul_bari_volume_url( $volume ) {
		return $this->get_root_home_url( $this->get_fathul_bari_route_base() . 'vol-' . absint( $volume ) . '/' );
	}


	private function get_fathul_bari_page_url( $volume, $printed_page ) {
		return $this->get_root_home_url( $this->get_fathul_bari_route_base() . 'vol-' . absint( $volume ) . '/page-' . absint( $printed_page ) . '/' );
	}


	private function get_fathul_bari_range_url( $volume, $start, $end ) {
		return $this->get_root_home_url( $this->get_fathul_bari_route_base() . 'vol-' . absint( $volume ) . '/' . absint( $start ) . '-' . absint( $end ) . '/' );
	}


	private function get_fathul_bari_range_url_for_printed_page( $volume, $printed_page ) {
		$meta  = $this->get_fathul_bari_volume_meta( $volume );
		$range = $this->get_printed_page_range_for_page( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ), $printed_page );
		return empty( $range ) ? $this->get_fathul_bari_page_url( $volume, $printed_page ) : $this->get_fathul_bari_range_url( $volume, $range['start'], $range['end'] );
	}


	private function get_fathul_bari_page_url_from_sequence( $volume, $sequence ) {
		$printed_page = $this->get_fathul_bari_printed_page_for_sequence( $volume, $sequence );
		return $this->get_fathul_bari_page_url( $volume, $printed_page ? $printed_page : absint( $sequence ) );
	}


	private function get_fathul_bari_range_url_from_sequence( $volume, $sequence ) {
		$printed_page = $this->get_fathul_bari_printed_page_for_sequence( $volume, $sequence );
		return $this->get_fathul_bari_range_url_for_printed_page( $volume, $printed_page ? $printed_page : absint( $sequence ) );
	}


	private function get_printed_page_ranges( $first_page, $last_page ) {
		$first_page = absint( $first_page );
		$last_page  = absint( $last_page );
		$group_size = $this->get_reference_group_size();
		if ( ! $first_page || ! $last_page || $first_page > $last_page ) {
			return array();
		}

		$ranges = array();
		for ( $start = $first_page; $start <= $last_page; $start += $group_size ) {
			$ranges[] = array(
				'start' => $start,
				'end'   => min( $last_page, $start + $group_size - 1 ),
			);
		}

		return $ranges;
	}


	private function get_printed_page_range_for_page( $first_page, $last_page, $page ) {
		$first_page = absint( $first_page );
		$last_page  = absint( $last_page );
		$page       = absint( $page );
		if ( ! $first_page || ! $last_page || ! $page || $page < $first_page || $page > $last_page ) {
			return array();
		}

		$group_size = $this->get_reference_group_size();
		$start      = $first_page + ( floor( ( $page - $first_page ) / $group_size ) * $group_size );
		return array(
			'start' => $start,
			'end'   => min( $last_page, $start + $group_size - 1 ),
		);
	}


	private function get_requested_printed_page_range( $first_page, $last_page ) {
		$first_page = absint( $first_page );
		$last_page  = absint( $last_page );
		$start = absint( get_query_var( 'shongshoy_islam_range_start' ) );
		$end   = absint( get_query_var( 'shongshoy_islam_range_end' ) );
		if ( ! $start || ! $end || $start > $end ) {
			return array();
		}

		if ( ! $first_page || ! $last_page || $start < $first_page || $end > $last_page || ( $end - $start + 1 ) > 50 ) {
			return array();
		}

		return array(
			'start' => $start,
			'end'   => $end,
		);
	}


	private function get_requested_printed_page_range_for_current_fathul_bari() {
		$meta = $this->get_fathul_bari_volume_meta( $this->get_fathul_bari_volume() );
		return $this->get_requested_printed_page_range( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ) );
	}


	private function get_requested_printed_page_range_for_current_fatwa() {
		$meta = $this->get_fatwa_volume_meta( $this->get_fatwa_book_slug(), $this->get_fatwa_volume() );
		return $this->get_requested_printed_page_range( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ) );
	}


	private function get_fatwa_book_slug() {
		return sanitize_key( get_query_var( 'shongshoy_islam_fatwa_book' ) );
	}


	private function get_fatwa_volume() {
		return absint( get_query_var( 'shongshoy_islam_fatwa_volume' ) );
	}


	private function get_fatwa_page() {
		return absint( get_query_var( 'shongshoy_islam_fatwa_page' ) );
	}


	private function bn_number( $number ) {
		return strtr(
			(string) number_format_i18n( absint( $number ) ),
			array(
				'0' => '০',
				'1' => '১',
				'2' => '২',
				'3' => '৩',
				'4' => '৪',
				'5' => '৫',
				'6' => '৬',
				'7' => '৭',
				'8' => '৮',
				'9' => '৯',
			)
		);
	}


	private function localized_number_to_int( $number ) {
		$number = strtr(
			(string) $number,
			array(
				'০' => '0',
				'১' => '1',
				'২' => '2',
				'৩' => '3',
				'৪' => '4',
				'৫' => '5',
				'৬' => '6',
				'৭' => '7',
				'৮' => '8',
				'৯' => '9',
			)
		);

		return absint( preg_replace( '/[^0-9]/', '', $number ) );
	}


	private function get_generic_slug() {
		return sanitize_title( (string) get_query_var( 'shongshoy_islam_generic_slug' ) );
	}


	private function get_requested_module() {
		$module = sanitize_key( get_query_var( 'shongshoy_islam_module' ) );
		return $module ? $module : 'islam';
	}


	private function get_quran_route_base() {
		return '/islam/' . $this->get_module_route( 'quran' ) . '/';
	}


	private function get_generic_route_base( $module ) {
		return '/islam/' . $this->get_module_route( $module ) . '/';
	}


	private function get_modules() {
		$modules = get_option( self::OPTION_MODULES, array() );
		$modules = $this->sanitize_modules( is_array( $modules ) ? $modules : array() );

		/* The top-level Tafsir library must always remain discoverable at /islam/. */
		if ( isset( $modules['tafsir'] ) ) {
			$modules['tafsir']['enabled'] = 1;
			$modules['tafsir']['route']   = 'tafsir';
		}

		return $modules;
	}


	private function get_module( $key ) {
		$modules = $this->get_modules();
		return isset( $modules[ $key ] ) ? $modules[ $key ] : $this->get_default_module( $key );
	}


	private function get_default_modules() {
		return array(
			'quran'  => array(
				'enabled'        => 1,
				'title_bn'       => 'কোরআন',
				'description_bn' => 'আরবি, বাংলা অনুবাদ, ইংরেজি অনুবাদ ও তাফসীর',
				'route'          => 'quran',
				'folder'         => 'quran',
				'index_file'     => 'index.json',
			),
			'hadith' => array(
				'enabled'        => 1,
				'title_bn'       => 'হাদিস',
				'description_bn' => 'গ্রন্থ, অধ্যায় এবং হাদিস নম্বর অনুযায়ী পড়ুন',
				'route'          => 'hadith',
				'folder'         => 'hadith',
				'index_file'     => 'index/collections.json',
			),
			'fathul_bari' => array(
				'enabled'        => 1,
				'title_bn'       => 'ফাতহুল বারী',
				'description_bn' => 'সহীহ বুখারীর ব্যাখ্যা: আরবি ও বাংলা',
				'route'          => 'fathul-bari',
				'folder'         => 'fathul-bari',
				'index_file'     => 'fathul_bari_by_size_validation_summary.json',
			),
			'fatwa' => array(
				'enabled'        => 1,
				'title_bn'       => 'ফতোয়া',
				'description_bn' => 'ফতোয়া সংকলন: আরবি মূল ও বাংলা অনুবাদ',
				'route'          => 'fatwa',
				'folder'         => 'fatwa',
				'index_file'     => 'index.json',
			),
			'tafsir' => array(
				'enabled'        => 1,
				'title_bn'       => 'তাফসীর',
				'description_bn' => 'তাফসীর গ্রন্থ ও আয়াতভিত্তিক ব্যাখ্যা',
				'route'          => 'tafsir',
				'folder'         => 'tafsir',
				'index_file'     => 'index.json',
			),
			'seerat' => array(
				'enabled'        => 1,
				'title_bn'       => 'সীরাত',
				'description_bn' => 'নবীজির জীবন, ইতিহাস ও প্রাথমিক ইসলাম',
				'route'          => 'seerat',
				'folder'         => 'seerat',
				'index_file'     => 'index.json',
			),
			'bible' => array(
				'enabled'        => 0,
				'title_bn'       => 'বাইবেল',
				'description_bn' => 'বাইবেল অনুবাদ, সংস্করণ ও ব্যাখ্যা',
				'route'          => 'bible',
				'folder'         => 'bible',
				'index_file'     => 'index.json',
			),
			'books' => array(
				'enabled'        => 0,
				'title_bn'       => 'গ্রন্থাগার',
				'description_bn' => 'অন্যান্য ধর্মগ্রন্থ, বই ও রেফারেন্স সংগ্রহ',
				'route'          => 'books',
				'folder'         => 'books',
				'index_file'     => 'index.json',
			),
		);
	}


	private function get_default_module( $key ) {
		$defaults = $this->get_default_modules();
		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : array(
			'enabled'        => 0,
			'title_bn'       => $key,
			'description_bn' => '',
			'route'          => $key,
			'folder'         => $key,
			'index_file'     => 'index.json',
		);
	}


	private function is_module_enabled( $key ) {
		$module = $this->get_module( $key );
		return ! empty( $module['enabled'] );
	}


	private function get_module_route( $key ) {
		return $this->sanitize_slug_value( $this->value( $this->get_module( $key ), 'route', $key ), $key );
	}


	private function get_module_folder( $key ) {
		return trim( sanitize_text_field( $this->value( $this->get_module( $key ), 'folder', $key ) ), " \t\n\r\0\x0B/" );
	}


	private function get_module_index_file( $key ) {
		$file = trim( sanitize_text_field( $this->value( $this->get_module( $key ), 'index_file', 'index.json' ) ), " \t\n\r\0\x0B/" );
		return $file ? $file : 'index.json';
	}


	private function module_url( $key ) {
		return $this->get_root_home_url( '/islam/' . $this->get_module_route( $key ) . '/' );
	}


	private function module_label( $key ) {
		$labels = array(
			'quran'        => 'কোরআন',
			'hadith'       => 'হাদিস',
			'fathul_bari'  => 'ফাতহুল বারী',
			'fatwa'        => 'ফতোয়া',
			'tafsir'       => 'তাফসীর',
			'seerat'       => 'সীরাত',
			'bible'        => 'বাইবেল',
			'books'        => 'গ্রন্থাগার',
		);

		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucfirst( $key );
	}


	private function module_description( $key ) {
		$descriptions = array(
			'quran'        => 'আরবি, বাংলা অনুবাদ, ইংরেজি অনুবাদ ও তাফসীর',
			'hadith'       => 'গ্রন্থ, অধ্যায় এবং হাদিস নম্বর অনুযায়ী পড়ুন',
			'fathul_bari'  => 'সহীহ বুখারীর ব্যাখ্যা: আরবি ও বাংলা',
			'fatwa'        => 'ফতোয়া সংকলন: আরবি মূল ও বাংলা অনুবাদ',
			'tafsir'       => 'তাফসীর গ্রন্থ ও আয়াতভিত্তিক ব্যাখ্যা',
			'seerat'       => 'নবীজির জীবন, ইতিহাস ও প্রাথমিক ইসলাম',
			'bible'        => 'বাইবেল অনুবাদ, সংস্করণ ও ব্যাখ্যা',
			'books'        => 'অন্যান্য ধর্মগ্রন্থ, বই ও রেফারেন্স সংগ্রহ',
		);

		return isset( $descriptions[ $key ] ) ? $descriptions[ $key ] : '';
	}


	private function rewrite_slug( $slug ) {
		return preg_quote( $this->sanitize_slug_value( $slug, 'section' ), '#' );
	}


	private function sanitize_slug_value( $value, $fallback ) {
		$value = sanitize_title( $value );
		return $value ? $value : sanitize_title( $fallback );
	}


	private function get_quran_sources_text() {
		return (string) get_option( self::OPTION_QURAN_SOURCES, $this->default_quran_sources_text() );
	}


	private function get_tafsir_sources_text() {
		return (string) get_option( self::OPTION_TAFSIR_SOURCES, $this->default_tafsir_sources_text() );
	}


	private function default_quran_sources_text() {
		return implode( "\n", array_map( array( $this, 'source_to_line' ), $this->translation_sources ) );
	}


	private function default_tafsir_sources_text() {
		return implode( "\n", array_map( array( $this, 'source_to_line' ), $this->tafsir_sources ) );
	}


	private function source_to_line( $source ) {
		return implode( '|', array( $source['slug'], $source['name_bn'], $source['name_en'], $source['file'], $source['language'] ) );
	}


	private function get_quran_translation_sources() {
		return $this->parse_sources_text( $this->get_quran_sources_text() );
	}


	private function get_ayah_tafsir_sources() {
		return $this->parse_sources_text( $this->get_tafsir_sources_text() );
	}


	private function parse_sources_text( $text ) {
		$sources = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === substr( $line, 0, 1 ) ) {
				continue;
			}

			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 4 ) {
				continue;
			}

			$sources[] = array(
				'slug'     => sanitize_key( $parts[0] ),
				'name_bn'  => sanitize_text_field( $parts[1] ),
				'name_en'  => sanitize_text_field( $parts[2] ),
				'file'     => trim( sanitize_text_field( $parts[3] ), " \t\n\r\0\x0B/" ),
				'language' => isset( $parts[4] ) ? sanitize_key( $parts[4] ) : 'bn',
			);
		}

		return $sources;
	}


	private function is_list_array( $array ) {
		if ( ! is_array( $array ) ) {
			return false;
		}

		$i = 0;
		foreach ( array_keys( $array ) as $key ) {
			if ( $key !== $i++ ) {
				return false;
			}
		}

		return true;
	}


	private function is_single_reference_view() {
		return in_array( $this->get_view(), array( 'quran_ayah', 'hadith_single', 'fathul_bari_range', 'fathul_bari_page', 'fatwa_range', 'fatwa_page', 'generic_single', 'source_tafsir_surah', 'qurtubi_range', 'manthur_range', 'books_book', 'books_chapter' ), true );
	}


	private function get_document_title() {
		return $this->apply_seo_template( $this->get_seo_title_template(), $this->get_page_title(), $this->get_raw_meta_description() );
	}


	private function apply_seo_template( $template, $title, $description = '', $canonical = '' ) {
		$template = trim( (string) $template );
		$title    = trim( wp_strip_all_tags( (string) $title ) );
		$tokens   = array(
			'%title%'       => $title,
			'%page%'        => $this->get_seo_page_fragment(),
			'%sep%'         => $this->get_seo_separator(),
			'%sitename%'    => $this->get_seo_title_suffix(),
			'%description%' => trim( wp_strip_all_tags( (string) $description ) ),
			'%canonical%'   => $canonical ? $canonical : $this->get_canonical_url(),
		);

		$output = strtr( $template, $tokens );
		$output = trim( preg_replace( '/\s+/u', ' ', $output ) );
		$output = preg_replace( '/\s+([|:;,])\s+/u', ' $1 ', $output );
		$output = trim( preg_replace( '/^(?:' . preg_quote( $this->get_seo_separator(), '/' ) . '|\-)+\s*|\s*(?:' . preg_quote( $this->get_seo_separator(), '/' ) . '|\-)+$/u', '', $output ) );

		return $output ? $output : $title;
	}


	private function get_seo_page_fragment() {
		$page = max( absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
		return $page > 1 ? 'পৃষ্ঠা ' . $this->bn_number( $page ) : '';
	}


	private function get_seo_title_suffix() {
		$value = get_option( self::OPTION_SEO_TITLE_SUFFIX, self::DEFAULT_SEO_TITLE_SUFFIX );
		return $value ? sanitize_text_field( $value ) : self::DEFAULT_SEO_TITLE_SUFFIX;
	}


	private function get_seo_title_template() {
		$value = get_option( self::OPTION_SEO_TITLE_TEMPLATE, self::DEFAULT_SEO_TITLE_TEMPLATE );
		$value = $this->clean_template_tokens( $value );
		return $value ? $value : self::DEFAULT_SEO_TITLE_TEMPLATE;
	}


	private function get_seo_separator() {
		$value = get_option( self::OPTION_SEO_SEPARATOR, self::DEFAULT_SEO_SEPARATOR );
		$value = trim( sanitize_text_field( (string) $value ) );
		return $value ? $value : self::DEFAULT_SEO_SEPARATOR;
	}


	private function get_seo_description_template() {
		$value = get_option( self::OPTION_SEO_DESCRIPTION_TEMPLATE, self::DEFAULT_SEO_DESCRIPTION_TEMPLATE );
		$value = $this->clean_template_tokens( $value );
		return $value ? $value : self::DEFAULT_SEO_DESCRIPTION_TEMPLATE;
	}


	private function get_seo_default_image() {
		$value = get_option( self::OPTION_SEO_DEFAULT_IMAGE, '' );
		return $value ? esc_url_raw( $value ) : '';
	}


	private function limit_meta_description( $description ) {
		$description = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $description ) ) );
		if ( '' === $description ) {
			return '';
		}

		$limit = 160;
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $description, 'UTF-8' ) : strlen( $description );
		if ( $len <= $limit ) {
			return $description;
		}

		$short = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, $limit - 1, 'UTF-8' ) : substr( $description, 0, $limit - 1 );
		return rtrim( $short, " \t\n\r\0\x0B।,;:-" ) . '…';
	}


	private function get_enable_seo_head() {
		return (bool) absint( get_option( self::OPTION_ENABLE_SEO_HEAD, 1 ) );
	}

}
