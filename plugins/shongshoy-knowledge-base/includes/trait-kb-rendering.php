<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbRendering {
	public function render() {
		$this->prepare_route();
		if ( ! $this->route ) {
			return;
		}

		$settings = $this->settings();
		$style = sprintf(
			'--ss-kb-max-width:%dpx;--ss-kb-sidebar-width:%dpx;--ss-kb-gap:%dpx;--ss-kb-outer-padding:%dpx;--ss-kb-hero-padding:%dpx;--ss-kb-article-title-size:%dpx;--ss-kb-content-font-size:%dpx;--ss-kb-content-line-height:%s;--ss-kb-card-title-size:%dpx;--ss-kb-sidebar-title-size:%dpx;--ss-kb-sidebar-item-size:%dpx;--ss-kb-search-font-size:%dpx;--ss-kb-featured-ratio:%s;--ss-kb-featured-fit:%s;--ss-kb-featured-max-height:%dpx;--ss-kb-footnote-indent:%dpx;',
			(int) $settings['layout_max_width'],
			(int) $settings['sidebar_width'],
			(int) $settings['layout_gap'],
			(int) $settings['outer_padding'],
			(int) $settings['hero_padding'],
			(int) $settings['article_title_size'],
			(int) $settings['content_font_size'],
			(string) (float) $settings['content_line_height'],
			(int) $settings['card_title_size'],
			(int) $settings['sidebar_title_size'],
			(int) $settings['sidebar_item_size'],
			(int) $settings['search_font_size'],
			$this->featured_ratio_css( $settings['featured_image_ratio'] ),
			$this->featured_fit_css( $settings['featured_image_fit'] ),
			(int) $settings['featured_image_max_height'],
			(int) $settings['footnote_indent']
		);
		echo '<main class="ss-kb-wrap" id="primary" style="' . esc_attr( $style ) . '">';
		echo '<div class="ss-kb-shell">';
		echo '<section class="ss-kb-main">';

		if ( 'not_found' === $this->route['type'] ) {
			$not_found = $this->not_found_copy( $this->current_lang() );
			echo '<article class="ss-kb-card ss-kb-not-found"><h1>' . esc_html( $not_found['title'] ) . '</h1><p>' . esc_html( $not_found['message'] ) . '</p></article>';
		} elseif ( 'index' === $this->route['type'] ) {
			$this->render_index();
		} elseif ( 'section' === $this->route['type'] ) {
			$this->render_section( $this->route['term'] );
		} elseif ( 'article' === $this->route['type'] ) {
			$this->render_article( $this->route['post'] );
		} elseif ( 'search' === $this->route['type'] ) {
			$this->render_search_results( $this->route['search'] );
		}

		echo '</section>';
		if ( ! empty( $this->settings()['show_sidebar'] ) && 'not_found' !== $this->route['type'] ) {
			echo '<aside class="ss-kb-sidebar">';
			$this->render_sidebar();
			echo '</aside>';
		}
		echo '</div>';
		echo '</main>';
	}

	/** Keep one native TOC toggle script on KB templates. */
	public function prepare_native_toc_runtime() {
		$this->prepare_route();
		if ( empty( $this->route ) || 'article' !== ( $this->route['type'] ?? '' ) ) {
			return;
		}

		if ( function_exists( 'ss_native_toc_footer_script' ) ) {
			remove_action( 'wp_footer', 'ss_native_toc_footer_script', 42 );
		}
		if ( class_exists( 'Shongshoy_Core' ) ) {
			$core = Shongshoy_Core::instance();
			if ( is_object( $core ) && method_exists( $core, 'toc_script' ) ) {
				remove_action( 'wp_footer', array( $core, 'toc_script' ), 42 );
			}
		}
		add_action( 'wp_footer', array( $this, 'native_toc_footer_script' ), 42 );
	}

	public function native_toc_footer_script() {
		if ( is_admin() || empty( $this->settings()['show_toc'] ) ) {
			return;
		}
		$config = array(
			'smooth' => function_exists( 'ss_native_toc_bool' ) ? ss_native_toc_bool( 'ss_native_toc_smooth_scroll', true ) : true,
			'offset' => function_exists( 'ss_native_toc_bool' ) ? max( 0, min( 240, absint( get_theme_mod( 'ss_native_toc_scroll_offset', 82 ) ) ) ) : 82,
			'show'   => function_exists( '__' ) ? __( 'Show', 'shongshoy' ) : 'Show',
			'hide'   => function_exists( '__' ) ? __( 'Hide', 'shongshoy' ) : 'Hide',
		);
		?>
		<script>
		(function(){
			var config = <?php echo wp_json_encode( $config ); ?>;
			document.addEventListener('click', function(event){
				var toggle = event.target.closest ? event.target.closest('[data-ss-toc] .ss-toc-toggle') : null;
				if (toggle) {
					var box = toggle.closest('[data-ss-toc]');
					var collapsed = !box.classList.contains('is-collapsed');
					box.classList.toggle('is-collapsed', collapsed);
					toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
					toggle.textContent = collapsed ? config.show : config.hide;
					return;
				}
				if (!config.smooth) return;
				var link = event.target.closest ? event.target.closest('[data-ss-toc] a[href^="#"]') : null;
				if (!link) return;
				var id = decodeURIComponent(link.getAttribute('href').slice(1));
				var target = document.getElementById(id);
				if (!target) return;
				event.preventDefault();
				var top = target.getBoundingClientRect().top + window.pageYOffset - config.offset;
				window.history.pushState(null, '', '#' + encodeURIComponent(id));
				window.scrollTo({ top: top, behavior: 'smooth' });
			});
		})();
		</script>
		<?php
	}

	private function not_found_copy( $lang = '' ) {
		$lang = $this->requested_language( $lang, true );
		if ( 'en' === $lang ) {
			return array(
				'title'   => 'Page not found',
				'message' => 'This knowledge base page could not be found.',
			);
		}
		if ( 'hi' === $lang ) {
			return array(
				'title'   => 'पृष्ठ नहीं मिला',
				'message' => 'यह ज्ञानकोश पृष्ठ नहीं मिला।',
			);
		}
		return array(
			'title'   => 'পাতা পাওয়া যায়নি',
			'message' => 'এই জ্ঞানকোষ পাতাটি পাওয়া যায়নি।',
		);
	}

	public function render_index( $full = true ) {
		$settings = $this->settings();
		echo '<article class="ss-kb-card">';
		if ( $full ) {
			if ( ! empty( $settings['show_search'] ) ) {
				$this->render_search_box();
			}
			$this->render_breadcrumbs();
		}
		echo '<header class="ss-kb-hero">';
		echo '<p class="ss-kb-kicker">' . esc_html( $this->localized_label( 'archive_kicker', $this->current_lang() ) ) . '</p>';
		echo '<h1>' . esc_html( $this->localized_label( 'archive_title', $this->current_lang() ) ) . '</h1>';
		$archive_intro = $this->localized_label( 'archive_intro', $this->current_lang() );
		if ( '' !== trim( (string) $archive_intro ) ) {
			echo '<p>' . esc_html( $archive_intro ) . '</p>';
		}
		echo '</header>';
		if ( ! $full && ! empty( $settings['show_search'] ) ) {
			$this->render_search_box();
		}
		echo '<div class="ss-kb-section-grid">';
		foreach ( $this->top_terms( $this->current_lang() ) as $term ) {
			$this->render_term_card( $term );
		}
		echo '</div>';
		echo '</article>';
	}

	private function render_section( WP_Term $term ) {
		$lang = $this->current_lang();
		echo '<article class="ss-kb-card">';
		if ( ! empty( $this->settings()['show_search'] ) ) {
			$this->render_search_box();
		}
		$this->render_breadcrumbs( $term );
		echo '<header class="ss-kb-hero">';
		echo '<p class="ss-kb-kicker">' . esc_html( $this->localized_label( 'section_kicker', $lang ) ) . '</p>';
		echo '<h1>' . esc_html( $term->name ) . '</h1>';
		if ( $term->description ) {
			echo '<p>' . esc_html( wp_strip_all_tags( $term->description ) ) . '</p>';
		}
		echo '</header>';
		$intro = get_term_meta( $term->term_id, '_ss_kb_intro', true );
		if ( is_string( $intro ) && '' !== trim( $intro ) ) {
			echo '<div class="ss-kb-category-intro">' . wp_kses_post( wpautop( $intro ) ) . '</div>';
		}
		$children = $this->child_terms( $term->term_id, $lang );
		if ( $children ) {
			echo '<h2 class="ss-kb-block-title">' . esc_html( $this->localized_label( 'subsections_label', $lang ) ) . '</h2><div class="ss-kb-section-grid">';
			foreach ( $children as $child ) {
				$this->render_term_card( $child );
			}
			echo '</div>';
		}
		$pagination = $this->route['pagination'];
		$posts = $this->public_articles_from_ids( $pagination['ids'], $lang );
		if ( $posts ) {
			echo '<h2 class="ss-kb-block-title">' . esc_html( $this->localized_label( 'articles_label', $lang ) ) . '</h2><div class="ss-kb-article-list">';
			foreach ( $posts as $post ) {
				$this->render_article_teaser( $post );
			}
			echo '</div>';
		}
		if ( $pagination['pages'] > 1 ) {
			$base = $this->term_url( $term, $lang );
			echo '<nav class="ss-kb-section-pagination" aria-label="' . esc_attr__( 'Knowledge Base pages', 'shongshoy-kb' ) . '">';
			foreach ( array( $pagination['page'] - 1 => __( 'Previous page', 'shongshoy-kb' ), $pagination['page'] + 1 => __( 'Next page', 'shongshoy-kb' ) ) as $number => $label ) {
				if ( $number > 0 && $number <= $pagination['pages'] ) {
					echo '<a href="' . esc_url( $this->section_page_url( $base, $number ) ) . '">' . esc_html( $label ) . '</a> ';
				}
			}
			echo '</nav>';
		}
		echo '</article>';
	}

	private function render_article( WP_Post $post ) {
		if ( post_password_required( $post ) ) {
			echo '<article class="ss-kb-card ss-kb-article">';
			$this->render_breadcrumbs( null, $post );
			echo '<header class="ss-kb-hero ss-kb-article-hero"><h1>' . esc_html( get_the_title( $post ) ) . '</h1></header>';
			echo '<div class="ss-kb-content entry-content">' . get_the_password_form( $post ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</article>';
			return;
		}
		$previous_global_post = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->set_article_query_context( $post );
		setup_postdata( $post );
		$settings = $this->settings();
		echo '<article class="ss-kb-card ss-kb-article">';
		if ( ! empty( $settings['show_search'] ) ) {
			$this->render_search_box();
		}
		$this->render_breadcrumbs( null, $post );
		$featured_image = $this->featured_image_html( $post );
		if ( '' !== $featured_image ) {
			$featured_class = 'natural' === $settings['featured_image_mode'] ? 'ss-kb-featured is-natural' : 'ss-kb-featured is-ratio';
			echo '<figure class="' . esc_attr( $featured_class ) . '">' . $featured_image . '</figure>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<header class="ss-kb-hero ss-kb-article-hero">';
		echo '<p class="ss-kb-kicker">' . esc_html( $this->localized_label( 'article_kicker', $this->current_lang() ) ) . '</p>';
		echo '<h1>' . esc_html( get_the_title( $post ) ) . '</h1>';
		$meta = array();
		if ( ! empty( $settings['show_updated_date'] ) ) {
			$meta[] = $this->localized_label( 'published_label', $this->current_lang() ) . ' ' . get_the_date( '', $post );
		}
		if ( ! empty( $settings['show_author'] ) ) {
			$author = $this->localized_author_name( $post );
			if ( $author ) {
				$meta[] = $this->localized_label( 'author_label', $this->current_lang() ) . ' ' . $author;
			}
		}
		if ( ! empty( $settings['show_reading_time'] ) ) {
			$meta[] = $this->reading_time_label( $post );
		}
		if ( $meta ) {
			echo '<p class="ss-kb-meta">';
			foreach ( $meta as $meta_item ) {
				echo '<span class="ss-kb-meta-item">' . esc_html( $meta_item ) . '</span>';
			}
			echo '</p>';
		}
		$this->render_share_buttons( $post, 'hero' );
		echo '</header>';
		$content = $this->strip_legacy_toc_markup( (string) $post->post_content );
		$content = apply_filters( 'the_content', $content );
		$content = $this->ensure_native_toc( $content, $settings );
		$content = $this->add_heading_ids( $content );
		$has_about_section = false !== strpos( $content, 'shongshoy-about-article' ) || false !== strpos( $content, 'ss-kb-about-section' );
		$has_preferred_sources = false !== strpos( $content, 'shongshoy-preferred-sources' );
		echo '<div class="ss-kb-content entry-content">';
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
		if ( ! $has_preferred_sources ) {
			$this->render_preferred_sources_section( $post );
		}
		if ( ! $has_about_section && ! empty( $this->settings()['show_about_article'] ) ) {
			$this->render_about_article_section( $post );
		}
		if ( ! empty( $this->settings()['show_adjacent'] ) ) {
			$this->render_adjacent_articles( $post );
		}
		if ( ! empty( $this->settings()['show_related'] ) ) {
			$this->render_related_articles( $post );
		}
		if ( ! empty( $this->settings()['show_comments'] ) ) {
			global $withcomments;
			$withcomments = true;
			comments_template();
		}
		echo '</article>';
		wp_reset_postdata();
		if ( $previous_global_post instanceof WP_Post ) {
			$GLOBALS['post'] = $previous_global_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $previous_global_post );
		} else {
			unset( $GLOBALS['post'] );
		}
	}

	/**
	 * Resolve the public author name in the article language.
	 *
	 * The theme helper remains authoritative when available. The metadata
	 * fallback keeps the Knowledge Base independent from any specific theme.
	 */
	private function localized_author_name( WP_Post $post ) {
		$user_id = absint( $post->post_author );
		if ( ! $user_id ) {
			return '';
		}

		$lang = strtolower( str_replace( '_', '-', (string) $this->current_lang() ) );
		$lang = sanitize_key( strtok( $lang, '-' ) ?: 'en' );

		if ( function_exists( 'ss_theme_author_name' ) ) {
			$name = ss_theme_author_name( $user_id, $lang );
			if ( is_string( $name ) && '' !== trim( $name ) ) {
				return $this->filter_localized_author_name( trim( $name ), $user_id, $lang, $post );
			}
		}

		$keys = array(
			'ss_display_name_' . $lang,
			'_ss_author_name_' . $lang,
		);
		foreach ( $keys as $key ) {
			$name = get_user_meta( $user_id, $key, true );
			if ( is_string( $name ) && '' !== trim( $name ) ) {
				return $this->filter_localized_author_name( trim( $name ), $user_id, $lang, $post );
			}
		}

		$name = (string) get_the_author_meta( 'display_name', $user_id );
		return $this->filter_localized_author_name( trim( $name ), $user_id, $lang, $post );
	}

	private function filter_localized_author_name( $name, $user_id, $lang, WP_Post $post ) {
		$filtered = apply_filters( 'shongshoy_kb_author_name', $name, $user_id, $lang, $post );
		return is_scalar( $filtered ) ? trim( (string) $filtered ) : $name;
	}

	/**
	 * Use the same native TOC implementation as normal posts.
	 *
	 * The KB renderer runs outside the normal single-post template, so some
	 * theme/core TOC callbacks can see an incomplete query context. The first
	 * filter pass remains authoritative; this only invokes the native callback
	 * when no native TOC was produced, preventing duplicate boxes.
	 */
	private function ensure_native_toc( $content, $settings ) {
		if ( empty( $settings['show_toc'] ) || ! is_string( $content ) || false !== strpos( $content, 'data-ss-toc' ) ) {
			return $content;
		}

		if ( function_exists( 'ss_native_toc_filter_content' ) ) {
			$native = ss_native_toc_filter_content( $content );
			if ( is_string( $native ) ) {
				$content = $native;
			}
		}

		if ( false === strpos( $content, 'data-ss-toc' ) && class_exists( 'Shongshoy_Core' ) ) {
			$core = Shongshoy_Core::instance();
			if ( is_object( $core ) && method_exists( $core, 'filter_toc' ) ) {
				$native = $core->filter_toc( $content );
				if ( is_string( $native ) ) {
					$content = $native;
				}
			}
		}

		return $content;
	}

	private function strip_legacy_toc_markup( $content ) {
		return preg_replace(
			'/<nav\b[^>]*class=(["\'])[^"\']*ss-kb-toc[^"\']*\1[^>]*>.*?<\/nav>/is',
			'',
			$content
		);
	}

	private function render_share_buttons( WP_Post $post, $context = 'article' ) {
		if ( empty( $this->settings()['show_share_buttons'] ) || ! shortcode_exists( 'ss_share_print' ) ) {
			return;
		}

		$output = do_shortcode( '[ss_share_print]' );
		if ( '' === trim( wp_strip_all_tags( $output ) ) && false === strpos( $output, 'ss-spp' ) ) {
			return;
		}

		echo '<div class="ss-kb-share ss-kb-share-' . esc_attr( $context ) . '">' . $output . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	private function reading_time_label( WP_Post $post ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
		$words = preg_split( '/\s+/u', trim( $text ) );
		$count = is_array( $words ) ? count( array_filter( $words ) ) : 0;
		$minutes = max( 1, (int) ceil( $count / 220 ) );
		return number_format_i18n( $minutes ) . ' ' . $this->localized_label( 'reading_label', $this->current_lang() );
	}

	private function featured_ratio_css( $ratio ) {
		$ratios = array(
			'1024x550' => '1024 / 550',
			'1024x600' => '1024 / 600',
			'16x9' => '16 / 9',
			'3x2'  => '3 / 2',
			'4x3'  => '4 / 3',
			'1x1'  => '1 / 1',
			'21x9' => '21 / 9',
		);
		return $ratios[ $ratio ] ?? $ratios['16x9'];
	}

	private function featured_fit_css( $fit ) {
		return in_array( $fit, array( 'cover', 'contain' ), true ) ? $fit : 'cover';
	}

	private function featured_image_html( WP_Post $post ) {
		if ( has_post_thumbnail( $post ) ) {
			return get_the_post_thumbnail( $post, 'large', array( 'class' => 'ss-kb-featured-image' ) );
		}
		$url = get_post_meta( $post->ID, '_ss_external_featured_image_url', true );
		$url = is_string( $url ) ? esc_url( trim( $url ) ) : '';
		if ( '' === $url ) {
			return '';
		}
		$alt = get_post_meta( $post->ID, '_ss_external_featured_image_alt', true );
		$alt = is_string( $alt ) && '' !== trim( $alt ) ? $alt : get_the_title( $post );
		return '<img class="ss-kb-featured-image" src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" loading="eager">';
	}

	private function render_about_article_section( WP_Post $post ) {
		if ( function_exists( 'shongshoy_core_render_about_article_section' ) ) {
			$html = shongshoy_core_render_about_article_section( $post->ID );
			if ( '' !== trim( (string) $html ) ) {
				echo '<div class="ss-kb-about-section">' . wp_kses_post( $html ) . '</div>';
			}
			return;
		}

		$mode = function_exists( 'shongshoy_core_get_shared_post_meta' )
			? shongshoy_core_get_shared_post_meta( $post->ID, '_ss_about_article_mode', 'default' )
			: get_post_meta( $post->ID, '_ss_about_article_mode', true );
		$custom = function_exists( 'shongshoy_core_get_shared_post_meta' )
			? shongshoy_core_get_shared_post_meta( $post->ID, '_ss_about_article_custom', '' )
			: get_post_meta( $post->ID, '_ss_about_article_custom', true );
		$mode = $mode ? $mode : 'default';

		if ( 'hide' === $mode ) {
			return;
		}
		if ( 'custom' === $mode && '' !== trim( (string) $custom ) ) {
			echo '<div class="ss-kb-about-section">' . wp_kses_post( $custom ) . '</div>';
			return;
		}
		$html = function_exists( 'ss_get_default_about_article_section' ) ? ss_get_default_about_article_section() : '<section class="shongshoy-about-article"><h2>' . esc_html( $this->localized_label( 'about_label', $this->current_lang() ) ) . '</h2><p>' . esc_html( $this->localized_label( 'about_default', $this->current_lang() ) ) . '</p></section>';
		if ( '' !== trim( (string) $html ) ) {
			echo '<div class="ss-kb-about-section">' . wp_kses_post( $html ) . '</div>';
		}
	}

	private function render_preferred_sources_section( WP_Post $post ) {
		if ( function_exists( 'shongshoy_core_render_preferred_sources' ) ) {
			$html = shongshoy_core_render_preferred_sources( $post->ID, 'Preferred Sources' );
			if ( '' !== trim( (string) $html ) ) {
				echo '<div class="ss-kb-preferred-sources">' . wp_kses_post( $html ) . '</div>';
			}
			return;
		}

		$sources = function_exists( 'shongshoy_core_get_preferred_sources' ) ? shongshoy_core_get_preferred_sources( $post->ID ) : get_post_meta( $post->ID, '_ss_preferred_sources', true );
		if ( empty( $sources ) || ! is_array( $sources ) ) {
			return;
		}
		echo '<div class="ss-kb-preferred-sources"><section class="shongshoy-preferred-sources"><h2>' . esc_html__( 'Preferred Sources', 'shongshoy-kb' ) . '</h2><ul>';
		foreach ( $sources as $source ) {
			if ( empty( $source['url'] ) ) {
				continue;
			}
			$label = ! empty( $source['label'] ) ? $source['label'] : wp_parse_url( $source['url'], PHP_URL_HOST );
			echo '<li><a href="' . esc_url( $source['url'] ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $label ) . '</a>';
			if ( ! empty( $source['note'] ) ) {
				echo ' <span>' . esc_html( $source['note'] ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul></section></div>';
	}

	private function set_article_query_context( WP_Post $post ) {
		global $wp_query;
		if ( ! $wp_query instanceof WP_Query ) {
			return;
		}
		$wp_query->post = $post;
		$wp_query->posts = array( $post );
		$wp_query->post_count = 1;
		$wp_query->queried_object = $post;
		$wp_query->queried_object_id = (int) $post->ID;
		$wp_query->is_404 = false;
		$wp_query->is_home = false;
		$wp_query->is_front_page = false;
		$wp_query->is_archive = false;
		$wp_query->is_tax = false;
		$wp_query->is_page = false;
		$wp_query->is_single = true;
		$wp_query->is_singular = true;
	}

	private function render_search_results( $term ) {
		$lang = $this->current_lang();
		echo '<article class="ss-kb-card">';
		$this->render_breadcrumbs();
		echo '<header class="ss-kb-hero"><p class="ss-kb-kicker">' . esc_html( $this->localized_label( 'search_label', $lang ) ) . '</p><h1>' . esc_html( $this->localized_label( 'search_label', $lang ) ) . ': ' . esc_html( $term ) . '</h1></header>';
		$this->render_search_box( $term );
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'has_password'   => false,
				's'              => $term,
				'posts_per_page' => 30,
				'lang'           => $lang,
			)
		);
		$posts = $this->posts_for_language( $query->posts, $lang );
		echo '<div class="ss-kb-article-list">';
		if ( $posts ) {
			foreach ( $posts as $post ) {
				$this->render_article_teaser( $post );
			}
		} else {
			echo '<p>' . esc_html( $this->localized_label( 'no_results_label', $lang ) ) . '</p>';
		}
		echo '</div></article>';
		wp_reset_postdata();
	}

	public function render_search_box( $value = '' ) {
		$settings = $this->settings();
		echo '<form class="ss-kb-search" method="get" action="' . esc_url( $this->base_url( $this->current_lang() ) ) . '" role="search">';
		echo '<label class="screen-reader-text" for="ss-kb-search-input">' . esc_html( $this->localized_label( 'search_placeholder', $this->current_lang() ) ) . '</label>';
		echo '<div class="ss-kb-search-field">';
		echo '<input id="ss-kb-search-input" name="sskb_s" type="search" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $this->localized_label( 'search_placeholder', $this->current_lang() ) ) . '" autocomplete="off" aria-autocomplete="list" aria-expanded="false" data-ss-kb-lang="' . esc_attr( $this->current_lang() ) . '">';
		echo '<div class="ss-kb-suggestions" hidden></div>';
		echo '</div>';
		echo '<button type="submit">' . esc_html( $this->localized_label( 'search_button_label', $this->current_lang() ) ) . '</button>';
		echo '</form>';
	}

	private function render_sidebar() {
		if ( is_active_sidebar( 'basepress-sidebar' ) ) {
			ob_start();
			dynamic_sidebar( 'basepress-sidebar' );
			$output = trim( ob_get_clean() );
			if ( '' !== $output ) {
				echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				return;
			}
		}
		if ( is_active_sidebar( 'ss-kb-sidebar' ) ) {
			ob_start();
			dynamic_sidebar( 'ss-kb-sidebar' );
			$output = trim( ob_get_clean() );
			if ( '' !== $output ) {
				echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				return;
			}
		}
		echo '<section class="widget ss-kb-nav-widget"><h2 class="widget-title">' . esc_html( $this->localized_label( 'archive_title', $this->current_lang() ) ) . '</h2>';
		$current_term_id = $this->current_route_term_id();
		$current_post_id = ! empty( $this->route['post'] ) && $this->route['post'] instanceof WP_Post ? (int) $this->route['post']->ID : 0;
		$this->render_tree( $current_term_id, $current_post_id );
		echo '</section>';
	}

	public function render_tree( $current_term_id = 0, $current_post_id = 0, $lang = '' ) {
		$lang  = $this->requested_language( $lang ? $lang : $this->current_lang() );
		$terms = $this->top_terms( $lang );
		if ( empty( $terms ) ) {
			return;
		}
		echo '<nav class="ss-kb-tree" aria-label="' . esc_attr( $this->localized_label( 'archive_title', $lang ) ) . '">';
		echo '<ul>';
		foreach ( $terms as $term ) {
			$this->render_tree_term( $term, $current_term_id, $current_post_id, $lang );
		}
		echo '</ul></nav>';
	}

	private function render_tree_term( WP_Term $term, $current_term_id, $current_post_id, $lang = '' ) {
		$settings = $this->settings();
		$children = $this->child_terms( $term->term_id, $lang );
		$posts = ! empty( $settings['show_sidebar_posts'] ) ? $this->public_term_posts( $term->term_id, (int) $settings['sidebar_post_count'], $lang ) : array();
		$is_current = (int) $term->term_id === (int) $current_term_id;
		$is_ancestor = $this->term_contains_current( $term, $current_term_id );
		$is_open = empty( $settings['sidebar_collapsible'] ) || empty( $settings['expand_current_branch'] ) || $is_current || $is_ancestor;
		$has_toggle = ! empty( $settings['sidebar_collapsible'] ) && ( $children || $posts );
		$classes = array_filter(
			array(
				$is_current ? 'is-current' : '',
				$is_open ? 'is-open' : '',
				( $children || $posts ) ? 'has-children' : '',
				$has_toggle ? 'has-toggle' : '',
			)
		);
		echo '<li class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		echo '<div class="ss-kb-tree-row ' . esc_attr( $has_toggle ? 'has-toggle' : 'no-toggle' ) . '">';
		if ( $has_toggle ) {
			echo '<button class="ss-kb-tree-toggle" type="button" aria-expanded="' . esc_attr( $is_open ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $term->name . ' ' . $this->localized_label( 'open_close_label', $lang ) ) . '">›</button>';
		}
		echo '<a href="' . esc_url( $this->term_url( $term, $lang ) ) . '"><span>' . esc_html( $term->name ) . '</span></a>';
		echo '</div>';
		if ( $posts ) {
			echo '<ol class="ss-kb-tree-posts">';
			foreach ( $posts as $post ) {
				$post_classes = ( (int) $post->ID === (int) $current_post_id ) ? ' class="is-current-post"' : '';
				echo '<li' . $post_classes . '><a href="' . esc_url( $this->article_url( $post, $lang ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</ol>';
		}
		if ( $children ) {
			echo '<ul>';
			foreach ( $children as $child ) {
				$this->render_tree_term( $child, $current_term_id, $current_post_id, $lang );
			}
			echo '</ul>';
		}
		echo '</li>';
	}

	private function render_term_card( WP_Term $term ) {
		$count = (int) $term->count;
		$show_icon = ! empty( $this->settings()['show_icons'] );
		$settings = $this->settings();
		$lang  = $this->current_lang();
		$posts = ! empty( $settings['show_card_posts'] ) ? $this->preview_posts_for_term( $term->term_id, (int) $settings['card_post_count'], $lang ) : array();
		echo '<article class="ss-kb-section-card ' . esc_attr( $show_icon ? 'has-icon' : 'no-icon' ) . '">';
		if ( $show_icon ) {
			echo '<span class="ss-kb-card-icon" aria-hidden="true">' . esc_html( $this->category_icon( $term ) ) . '</span>';
		}
		echo '<div class="ss-kb-card-body">';
		echo '<h2><a href="' . esc_url( $this->term_url( $term, $lang ) ) . '">' . esc_html( $term->name ) . '</a></h2>';
		if ( $term->description ) {
			echo '<p class="ss-kb-section-summary">' . esc_html( wp_trim_words( wp_strip_all_tags( $term->description ), 22 ) ) . '</p>';
		}
		if ( $posts ) {
			echo '<ol class="ss-kb-card-posts">';
			foreach ( $posts as $post ) {
				echo '<li><a href="' . esc_url( $this->article_url( $post, $lang ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></li>';
			}
			echo '</ol>';
		}
		if ( ! empty( $this->settings()['show_section_count'] ) ) {
			echo '<em>' . esc_html( number_format_i18n( $count ) . ' ' . $this->localized_label( 'count_label', $lang ) ) . '</em>';
		}
		echo '</div>';
		echo '</article>';
	}

	private function render_article_teaser( WP_Post $post ) {
		echo '<article class="ss-kb-teaser">';
		echo '<h3><a href="' . esc_url( $this->article_url( $post, $this->current_lang() ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
		$excerpt = $this->excerpt_for_post( $post );
		if ( $excerpt ) {
			echo '<p>' . esc_html( $excerpt ) . '</p>';
		}
		echo '</article>';
	}

	private function render_breadcrumbs( $term = null, $post = null ) {
		if ( empty( $this->settings()['show_breadcrumbs'] ) ) {
			return;
		}
		echo '<nav class="ss-kb-breadcrumbs" aria-label="Breadcrumb">';
		$home_url = function_exists( 'pll_home_url' ) && $this->current_lang() ? pll_home_url( $this->current_lang() ) : home_url( '/' );
		echo '<a href="' . esc_url( $home_url ) . '">' . esc_html( $this->localized_label( 'home_label', $this->current_lang() ) ) . '</a>';
		echo '<span>/</span><a href="' . esc_url( $this->base_url( $this->current_lang() ) ) . '">' . esc_html( $this->localized_label( 'breadcrumb_home_label', $this->current_lang() ) ) . '</a>';
		$target_term = $term;
		if ( $post ) {
			$terms = $this->post_terms_path( $post, $this->current_lang() );
			if ( $terms ) {
				foreach ( $terms as $item ) {
					echo '<span>/</span><a href="' . esc_url( $this->term_url( $item, $this->current_lang() ) ) . '">' . esc_html( $item->name ) . '</a>';
				}
			}
			echo '<span>/</span><span>' . esc_html( get_the_title( $post ) ) . '</span>';
			echo '</nav>';
			return;
		}
		if ( $target_term ) {
			foreach ( $this->term_path( $target_term, $this->current_lang() ) as $item ) {
				echo '<span>/</span><a href="' . esc_url( $this->term_url( $item, $this->current_lang() ) ) . '">' . esc_html( $item->name ) . '</a>';
			}
		}
		echo '</nav>';
	}

	private function render_adjacent_articles( WP_Post $post ) {
		$lang  = $this->current_lang();
		$terms = get_the_terms( $post->ID, self::TAXONOMY );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return;
		}
		$ids = $this->public_term_ids( $terms[0]->term_id, $lang );
		$index = array_search( (int) $post->ID, array_map( 'intval', $ids ), true );
		if ( false === $index ) {
			return;
		}
		$prev = isset( $ids[ $index - 1 ] ) ? $this->post_for_language( (int) $ids[ $index - 1 ], $lang ) : null;
		$next = isset( $ids[ $index + 1 ] ) ? $this->post_for_language( (int) $ids[ $index + 1 ], $lang ) : null;
		if ( ! $prev && ! $next ) {
			return;
		}
		echo '<nav class="ss-kb-adjacent">';
		if ( $prev ) {
			echo '<a href="' . esc_url( $this->article_url( $prev, $this->current_lang() ) ) . '"><span>' . esc_html( $this->localized_label( 'previous_label', $lang ) ) . '</span><strong>' . esc_html( get_the_title( $prev ) ) . '</strong></a>';
		}
		if ( $next ) {
			echo '<a href="' . esc_url( $this->article_url( $next, $this->current_lang() ) ) . '"><span>' . esc_html( $this->localized_label( 'next_label', $lang ) ) . '</span><strong>' . esc_html( get_the_title( $next ) ) . '</strong></a>';
		}
		echo '</nav>';
	}

	private function render_related_articles( WP_Post $post ) {
		$lang  = $this->current_lang();
		$terms = wp_get_post_terms( $post->ID, self::TAXONOMY );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'post__not_in'   => array( $post->ID ),
				'posts_per_page' => 5,
				'lang'           => $lang,
				'tax_query'      => array(
					array(
						'taxonomy'         => self::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $terms[0]->term_id,
						'include_children' => false,
					),
				),
			)
		);
		$posts = $this->posts_for_language( $query->posts, $lang );
		if ( empty( $posts ) ) {
			return;
		}
		echo '<section class="ss-kb-related"><h2>' . esc_html( $this->localized_label( 'related_label', $lang ) ) . '</h2><div class="ss-kb-article-list">';
		foreach ( $posts as $item ) {
			$this->render_article_teaser( $item );
		}
		echo '</div></section>';
		wp_reset_postdata();
	}

	public function render_related_widget() {
		$this->prepare_route();
		$lang = $this->current_lang();
		if ( empty( $this->route['post'] ) || ! $this->route['post'] instanceof WP_Post ) {
			$this->render_tree();
			return;
		}
		$terms = wp_get_post_terms( $this->route['post']->ID, self::TAXONOMY );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			$this->render_tree();
			return;
		}
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'post__not_in'   => array( $this->route['post']->ID ),
				'posts_per_page' => 8,
				'lang'           => $lang,
				'tax_query'      => array(
					array(
						'taxonomy'         => self::TAXONOMY,
						'field'            => 'term_id',
						'terms'            => $terms[0]->term_id,
						'include_children' => false,
					),
				),
			)
		);
		$posts = $this->posts_for_language( $query->posts, $lang );
		if ( empty( $posts ) ) {
			$this->render_tree();
			return;
		}
		echo '<nav class="ss-kb-tree ss-kb-related-widget"><ul>';
		foreach ( $posts as $item ) {
			echo '<li><a href="' . esc_url( $this->article_url( $item, $lang ) ) . '">' . esc_html( get_the_title( $item ) ) . '</a></li>';
		}
		echo '</ul></nav>';
		wp_reset_postdata();
	}

	private function toc_from_content( $content ) {
		if ( ! preg_match_all( '/<h([2-4])([^>]*)>(.*?)<\/h\\1>/is', $content, $matches, PREG_SET_ORDER ) ) {
			return '';
		}
		$out = '<nav class="ss-kb-toc"><div class="ss-kb-toc-title">' . esc_html( $this->localized_label( 'toc_label', $this->current_lang() ) ) . '</div><ol>';
		$i = 1;
		foreach ( $matches as $match ) {
			$text = trim( wp_strip_all_tags( $match[3] ) );
			if ( '' === $text ) {
				continue;
			}
			$id = '';
			if ( preg_match( '/\sid=(["\'])(.*?)\1/i', $match[2], $id_match ) ) {
				$id = $id_match[2];
			}
			if ( '' === $id ) {
				$id = sanitize_title( $text );
			}
			$out .= '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $text ) . '</a></li>';
			$i++;
			if ( $i > 40 ) {
				break;
			}
		}
		$out .= '</ol></nav>';
		return $out;
	}

	private function add_heading_ids( $content ) {
		$used = array();
		return preg_replace_callback(
			'/<h([2-4])([^>]*)>(.*?)<\/h\\1>/is',
			static function ( $match ) use ( &$used ) {
				if ( preg_match( '/\\sid=(["\'])(.*?)\\1/i', $match[2], $id_match ) ) {
					$used[ $id_match[2] ] = true;
					return $match[0];
				}
				$text = trim( wp_strip_all_tags( $match[3] ) );
				if ( '' === $text ) {
					return $match[0];
				}
				$base = sanitize_title( $text );
				$id = $base;
				$index = 2;
				while ( isset( $used[ $id ] ) ) {
					$id = $base . '-' . $index;
					$index++;
				}
				$used[ $id ] = true;
				return '<h' . $match[1] . $match[2] . ' id="' . esc_attr( $id ) . '">' . $match[3] . '</h' . $match[1] . '>';
			},
			$content
		);
	}

}
