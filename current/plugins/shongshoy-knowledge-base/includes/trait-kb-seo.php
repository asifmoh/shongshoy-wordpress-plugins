<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbSeo {
	private $jetpack_metadata = false;
	private $jetpack_social = false;
	private $jetpack_canonical = false;

	public function prepare_seo_context() {
		if ( is_admin() || get_query_var( 'ss_kb_sitemap' ) || $this->request_matches_sitemap_path() ) { return; }
		$this->prepare_route();
		if ( empty( $this->route ) ) { return; }
		global $wp_query;
		if ( ! $wp_query instanceof WP_Query ) { return; }
		// SEO integrations initialize on wp, before template_redirect and rendering.
		if ( ! empty( $this->route['post'] ) && $this->route['post'] instanceof WP_Post ) {
			$this->set_article_query_context( $this->route['post'] );
			$GLOBALS['post'] = $this->route['post'];
			setup_postdata( $this->route['post'] );
		} elseif ( ! empty( $this->route['term'] ) && $this->route['term'] instanceof WP_Term ) {
			$term = $this->route['term'];
			$wp_query->queried_object = $term;
			$wp_query->queried_object_id = (int) $term->term_id;
			$wp_query->is_tax = true;
			$wp_query->is_archive = true;
			$wp_query->set( 'taxonomy', self::TAXONOMY );
			$wp_query->set( 'term', $term->slug );
		}
	}

	private function category_seo_value( $key ) {
		if ( empty( $this->route['term'] ) || ! $this->route['term'] instanceof WP_Term ) { return ''; }
		$value = get_term_meta( $this->route['term']->term_id, '_ss_kb_' . $key, true );
		return is_string( $value ) ? trim( $value ) : '';
	}

	private function has_rank_math_meta( $key ) {
		$value = '';
		if ( ! empty( $this->route['term'] ) && $this->route['term'] instanceof WP_Term ) {
			$value = get_term_meta( $this->route['term']->term_id, 'rank_math_' . $key, true );
		} elseif ( ! empty( $this->route['post'] ) && $this->route['post'] instanceof WP_Post ) {
			$value = get_post_meta( $this->route['post']->ID, 'rank_math_' . $key, true );
		}
		return is_string( $value ) && '' !== trim( $value );
	}

	private function route_seo_title() {
		return $this->category_seo_value( 'seo_title' ) ?: $this->route['title'] . ' | ' . get_bloginfo( 'name' );
	}

	private function route_seo_description() {
		if ( ! empty( $this->route['post'] ) && post_password_required( $this->route['post'] ) ) {
			return '';
		}
		$custom = $this->category_seo_value( 'seo_description' );
		return $custom ?: wp_trim_words( wp_strip_all_tags( $this->route['description'] ?? '' ), 28, '' );
	}

	private function archive_seo_description( $lang ) {
		$settings = $this->settings();
		$copy = $settings['archive_copy'];
		$custom = $copy[ $lang ]['archive_seo_description'] ?? '';
		if ( is_string( $custom ) && '' !== trim( $custom ) ) { return $custom; }
		if ( ! $lang || $lang === ( $this->default_language() ?: 'bn' ) ) {
			return ! empty( $copy['default']['archive_seo_description'] ) ? $copy['default']['archive_seo_description'] : $settings['meta_description'];
		}
		return $this->localized_label( 'archive_intro', $lang );
	}

	public function document_title_parts( $parts ) {
		if ( $this->route && ! empty( $this->route['title'] ) ) {
			$custom = $this->category_seo_value( 'seo_title' );
			$parts['title'] = $custom ?: $this->route['title'];
			if ( $custom ) { unset( $parts['site'], $parts['tagline'] ); }
		}
		return $parts;
	}

	public function rank_math_title( $title ) {
		if ( $this->route && ! empty( $this->route['title'] ) ) {
			$custom = $this->category_seo_value( 'seo_title' );
			if ( ! $custom && $this->has_rank_math_meta( 'title' ) ) { return $title; }
			return $this->route_seo_title();
		}
		return $title;
	}

	public function rank_math_description( $description ) {
		if ( $this->route && ! empty( $this->route['description'] ) ) {
			if ( ! $this->category_seo_value( 'seo_description' ) && $this->has_rank_math_meta( 'description' ) ) { return $description; }
			return $this->route_seo_description();
		}
		return $description;
	}

	public function rank_math_canonical( $canonical ) {
		if ( $this->route && ! empty( $this->route['canonical'] ) ) {
			return $this->route['canonical'];
		}
		return $canonical;
	}

	public function rank_math_image( $image ) {
		$route_image = $this->route_image();
		return $route_image ? $route_image : $image;
	}

	private function route_locale() {
		$lang = $this->current_lang();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			$locales = pll_languages_list( array( 'fields' => 'locale' ) );
			$index = is_array( $slugs ) ? array_search( $lang, $slugs, true ) : false;
			if ( false !== $index && isset( $locales[ $index ] ) && is_string( $locales[ $index ] ) ) { return str_replace( '-', '_', $locales[ $index ] ); }
		}
		$locales = array( 'bn' => 'bn_BD', 'en' => 'en_US', 'hi' => 'hi_IN', 'ar' => 'ar', 'de' => 'de_DE' );
		return $locales[ $lang ] ?? get_locale();
	}

	public function rank_math_locale( $locale ) {
		return $this->route ? $this->route_locale() : $locale;
	}

	private function noindex_route() {
		if ( ! $this->route ) { return false; }
		if ( in_array( $this->route['type'], array( 'search', 'not_found' ), true ) ) { return true; }
		if ( 'section' !== $this->route['type'] || ! in_array( $this->route['lang'], array( 'ar', 'de' ), true ) ) { return false; }
		return empty( $this->route['pagination']['ids'] ) && ! $this->child_terms( $this->route['term']->term_id, $this->route['lang'] );
	}

	public function kb_robots( $robots ) {
		if ( $this->noindex_route() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
		}
		return $robots;
	}

	public function rank_math_robots( $robots ) {
		if ( $this->noindex_route() ) { $robots['index'] = 'noindex'; }
		return $robots;
	}

	public function jetpack_meta_tags( $meta ) {
		if ( empty( $this->route ) || ! doing_action( 'wp_head' ) || ! is_array( $meta ) ) {
			return $meta;
		}
		$this->jetpack_metadata = true;
		if ( in_array( $this->route['type'], array( 'index', 'section', 'search' ), true ) ) {
			$description = $this->route_seo_description();
			if ( '' !== $description ) {
				$meta['description'] = $description;
			}
		}
		return $meta;
	}

	public function jetpack_social_context( $tags ) {
		if ( empty( $this->route ) || ! doing_action( 'wp_head' ) || ! is_array( $tags ) || ! in_array( $this->route['type'], array( 'index', 'section', 'search' ), true ) ) {
			return $tags;
		}
		$tags['og:type'] = 'website';
		$tags['og:title'] = $this->route_seo_title();
		$tags['og:url'] = $this->route['canonical'];
		$description = $this->route_seo_description();
		if ( '' !== $description ) {
			$tags['og:description'] = $description;
		}
		return $tags;
	}

	public function jetpack_social_tags( $tags ) {
		if ( empty( $this->route ) || 'not_found' === $this->route['type'] || ! doing_action( 'wp_head' ) || ! is_array( $tags ) ) {
			return $tags;
		}
		$this->jetpack_social = true;
		$tags['og:locale'] = 'ar' === $this->route_locale() ? 'ar_AR' : $this->route_locale();
		$category_image = esc_url_raw( $this->category_seo_value( 'social_image' ), array( 'http', 'https' ) );
		if ( $category_image ) {
			$tags['og:image'] = $category_image;
			unset( $tags['og:image:width'], $tags['og:image:height'], $tags['og:image:alt'], $tags['og:image:secure_url'] );
		}
		if ( $category_image && empty( $tags['twitter:card'] ) && ! apply_filters( 'jetpack_disable_twitter_cards', false ) ) {
			$tags['twitter:card'] = 'summary';
		}
		if ( empty( $tags['twitter:card'] ) || ! empty( $tags['twitter:image:src'] ) ) {
			return $tags;
		}
		$twitter_image = $tags['twitter:image'] ?? '';
		if ( $twitter_image && $twitter_image !== get_site_icon_url( 240 ) ) {
			return $tags;
		}
		$image = $category_image ?: $this->route_image();
		if ( $image ) {
			$tags['twitter:image'] = $image;
			unset( $tags['twitter:image:alt'] );
		}
		return $tags;
	}

	public function jetpack_site_image( $custom, $site_image ) {
		if ( empty( $this->route ) || 'index' !== $this->route['type'] || ! empty( $custom['src'] ) || ! empty( $site_image['src'] )
			|| ! class_exists( 'Shongshoy_Core', false ) ) {
			return $custom;
		}
		$core = Shongshoy_Core::instance();
		$image = method_exists( $core, 'resolve_social_image' ) ? $core->resolve_social_image() : '';
		return $image ? array( 'src' => $image, 'width' => 0, 'height' => 0, 'type' => 'external' ) : $custom;
	}

	public function jetpack_archive_canonical( $url ) {
		if ( ! empty( $this->route ) && ! is_singular() && doing_action( 'wp_head' ) && in_array( $this->route['type'], array( 'index', 'section', 'search' ), true ) ) {
			$this->jetpack_canonical = true;
			return ! empty( $url ) && is_paged() ? $url : $this->route['canonical'];
		}
		return $url;
	}

	public function output_fallback_seo() {
		if ( ! $this->route || did_action( 'rank_math/head' ) || 'not_found' === $this->route['type'] ) {
			return;
		}
		$native_canonical = is_singular() && false !== has_action( 'wp_head', 'rel_canonical' );
		if ( ! $native_canonical && ! $this->jetpack_canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $this->route['canonical'] ) . '">' . "\n";
		}
		if ( $this->jetpack_metadata && $this->jetpack_social ) {
			return;
		}
		$description = $this->route_seo_description();
		if ( ! $this->jetpack_metadata && $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
		}
		if ( $this->jetpack_social ) {
			return;
		}
		$title = $this->route_seo_title();
		$image = $this->route_image();
		if ( ! $image && empty( $this->route['post']->post_password ) && class_exists( 'Shongshoy_Core', false ) ) {
			$core = Shongshoy_Core::instance();
			$image = method_exists( $core, 'resolve_social_image' ) ? $core->resolve_social_image() : '';
		}
		echo '<meta property="og:locale" content="' . esc_attr( 'ar' === $this->route_locale() ? 'ar_AR' : $this->route_locale() ) . '">' . "\n";
		echo '<meta property="og:type" content="' . esc_attr( 'article' === $this->route['type'] ? 'article' : 'website' ) . '">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( $this->route['canonical'] ) . '">' . "\n";
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
		if ( $description ) {
			echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n";
			echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '">' . "\n";
		}
		if ( $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
		}
	}

	private function route_image() {
		$category_image = $this->category_seo_value( 'social_image' );
		if ( $category_image ) { return esc_url_raw( $category_image, array( 'http', 'https' ) ); }
		if ( empty( $this->route['post'] ) || ! $this->route['post'] instanceof WP_Post || post_password_required( $this->route['post'] ) ) {
			return '';
		}
		$image = get_the_post_thumbnail_url( $this->route['post'], 'large' );
		if ( ! $image ) {
			$image = get_post_meta( $this->route['post']->ID, '_ss_external_featured_image_url', true );
		}
		return $image ? $image : '';
	}

	/**
	 * The dedicated multilingual sitemap covers KB categories and articles.
	 * Keep Jetpack's existing policy as fallback if the KB map is turned off.
	 * Never mark articles as excluded or noindex. Media and news use separate filters.
	 */
	public function deduplicate_sitemap_types( $types ) {
		if ( ! is_array( $types ) || ! in_array( self::POST_TYPE, $types, true ) ) return $types;
		$settings = $this->settings();
		if ( empty( $settings['enable_sitemap'] ) || ! sanitize_title( $settings['base_slug'] ?? '' )
			|| ! get_option( 'blog_public' ) || ! get_option( 'permalink_structure' )
			|| false === has_filter( 'robots_txt', array( $this, 'robots_txt' ) )
			|| false === has_action( 'template_redirect', array( $this, 'maybe_render_sitemap' ) ) ) return $types;
		return array_values( array_diff( $types, array( self::POST_TYPE ) ) );
	}

	public function robots_txt( $output, $public ) {
		if ( $public && ! empty( $this->settings()['enable_sitemap'] ) ) {
			$slug = trim( sanitize_title( $this->settings()['base_slug'] ), '/' );
			$output .= "\nSitemap: " . esc_url_raw( home_url( '/' . $slug . '-sitemap.xml' ) ) . "\n";
		}
		return $output;
	}

}
