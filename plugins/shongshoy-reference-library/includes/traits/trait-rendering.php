<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Rendering {

	private function render_search_page() {
		$query       = $this->get_search_query();
		$direct_url  = $query ? $this->resolve_search_direct_url( $query ) : '';
		$google_url  = $query ? $this->get_google_site_search_url( $query ) : '';
		?>
		<article class="ss-islam-shell ss-islam-search-page">
			<?php $this->render_breadcrumbs( array( 'সার্চ' ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Search', 'islam' ); ?></p>
			<h1><?php esc_html_e( 'ইসলামিক গ্রন্থাবলী সার্চ', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'ইসলাম রেফারেন্স ও বইঘরের পাতাগুলো একই জায়গা থেকে খুঁজুন।', 'islam' ); ?></p>
				<?php $this->render_reference_search_panel( $query, false ); ?>
			</header>
			<?php if ( $query ) : ?>
				<section class="ss-islam-panel ss-islam-search-results">
					<h2><?php esc_html_e( 'সার্চ ফলাফল', 'islam' ); ?></h2>
					<?php if ( $direct_url ) : ?>
						<a class="ss-islam-search-result" href="<?php echo esc_url( $direct_url ); ?>">
							<strong><?php esc_html_e( 'সরাসরি মিল পাওয়া গেছে', 'islam' ); ?></strong>
							<span><?php echo esc_html( $query ); ?></span>
						</a>
					<?php endif; ?>
					<?php if ( $this->get_reference_search_cx() ) : ?>
						<div class="ss-google-cse-results">
							<div class="gcse-searchresults-only" data-queryParameterName="q"></div>
							<noscript>
								<a class="ss-islam-search-result" href="<?php echo esc_url( $google_url ); ?>" rel="nofollow noopener" target="_blank">
									<strong><?php esc_html_e( 'Google Programmable Search খুলুন', 'islam' ); ?></strong>
									<span><?php echo esc_html( $query ); ?></span>
								</a>
							</noscript>
						</div>
					<?php else : ?>
						<a class="ss-islam-search-result" href="<?php echo esc_url( $google_url ); ?>" rel="nofollow noopener" target="_blank">
							<strong><?php esc_html_e( 'Google দিয়ে সংশয়ের রেফারেন্স লাইব্রেরিতে খুঁজুন', 'islam' ); ?></strong>
							<span><?php echo esc_html( $query ); ?></span>
						</a>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		</article>
		<?php
	}


	private function render_search_form( $query = '' ) {
		$input_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'ss-islam-search-input-' ) : 'ss-islam-search-input';
		?>
		<form class="ss-islam-search-form" action="<?php echo esc_url( $this->get_root_home_url( '/islam/search/' ) ); ?>" method="get" role="search">
			<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>"><?php esc_html_e( 'Reference search', 'islam' ); ?></label>
			<input id="<?php echo esc_attr( $input_id ); ?>" name="q" type="search" value="<?php echo esc_attr( $query ); ?>" placeholder="<?php echo esc_attr( $this->get_reference_search_placeholder() ); ?>">
			<button type="submit"><?php esc_html_e( 'সার্চ', 'islam' ); ?></button>
		</form>
		<?php
	}


	private function render_reference_search_panel( $query = '', $show_copy = true, $variant = 'default' ) {
		if ( ! $this->reference_search_enabled() ) {
			return;
		}
		$class = 'ss-reference-search ss-spp-no-print';
		if ( 'compact' === $variant ) {
			$class .= ' ss-reference-search-compact';
		}
		if ( ! $show_copy ) {
			$class .= ' ss-reference-search-no-copy';
		}
		?>
		<section class="<?php echo esc_attr( $class ); ?>" aria-label="<?php esc_attr_e( 'Reference search', 'islam' ); ?>">
			<?php if ( $show_copy ) : ?>
				<div class="ss-reference-search-copy">
					<strong><?php echo esc_html( $this->get_reference_search_title() ); ?></strong>
					<span><?php esc_html_e( 'ইসলাম ও বইঘরের রেফারেন্স পাতাগুলোতে খুঁজুন।', 'islam' ); ?></span>
				</div>
			<?php endif; ?>
			<?php $this->render_search_form( $query ); ?>
		</section>
		<?php
	}


	private function reference_search_enabled() {
		return (bool) absint( get_option( self::OPTION_REFERENCE_SEARCH_ENABLED, 1 ) );
	}


	private function reference_search_global_enabled() {
		return $this->reference_search_enabled() && (bool) absint( get_option( self::OPTION_REFERENCE_SEARCH_GLOBAL, 1 ) );
	}


	private function library_sidebar_enabled() {
		return (bool) absint( get_option( self::OPTION_LIBRARY_SIDEBAR_ENABLED, 1 ) );
	}


	private function library_sidebar_auto_expand() {
		return (bool) absint( get_option( self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND, 1 ) );
	}


	private function should_render_global_reference_search() {
		return $this->reference_search_global_enabled() && 'search' !== $this->get_view();
	}


	private function render_library_sidebar() {
		if ( ! $this->library_sidebar_enabled() ) {
			return;
		}

		$tree = $this->get_library_sidebar_tree();
		if ( empty( $tree ) ) {
			return;
		}
		?>
		<aside class="ss-library-sidebar ss-spp-no-print" aria-label="<?php esc_attr_e( 'লাইব্রেরি ন্যাভিগেশন', 'islam' ); ?>">
			<div class="ss-library-sidebar-card">
				<div class="ss-library-sidebar-head">
					<strong><?php esc_html_e( 'লাইব্রেরি', 'islam' ); ?></strong>
					<span><?php esc_html_e( 'দ্রুত ন্যাভিগেশন', 'islam' ); ?></span>
				</div>
				<nav class="ss-library-tree" aria-label="<?php esc_attr_e( 'Virtual library tree', 'islam' ); ?>">
					<ul>
						<?php foreach ( $tree as $node ) : ?>
							<?php $this->render_library_tree_node( $node, 0 ); ?>
						<?php endforeach; ?>
					</ul>
				</nav>
			</div>
		</aside>
		<?php
	}


	private function render_library_tree_node( $node, $depth = 0 ) {
		$children = ! empty( $node['children'] ) && is_array( $node['children'] ) ? $node['children'] : array();
		$active   = ! empty( $node['active'] );
		$open     = ! empty( $node['open'] ) || ( 0 === $depth && $this->library_sidebar_auto_expand() );
		$class    = trim( 'ss-library-tree-item' . ( $active ? ' is-active' : '' ) . ( $children ? ' has-children' : '' ) );
		?>
		<li class="<?php echo esc_attr( $class ); ?>">
			<?php if ( $children ) : ?>
				<details <?php echo $open ? 'open' : ''; ?>>
					<summary>
						<span class="ss-library-tree-chevron" aria-hidden="true">›</span>
						<?php $this->render_library_tree_link( $node ); ?>
					</summary>
					<ul>
						<?php foreach ( $children as $child ) : ?>
							<?php $this->render_library_tree_node( $child, $depth + 1 ); ?>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php else : ?>
				<div class="ss-library-tree-leaf">
					<span class="ss-library-tree-dot" aria-hidden="true"></span>
					<?php $this->render_library_tree_link( $node ); ?>
				</div>
			<?php endif; ?>
		</li>
		<?php
	}


	private function render_library_tree_link( $node ) {
		$label = $this->value( $node, 'label', '' );
		$url   = $this->normalize_virtual_url( $this->value( $node, 'url', '' ) );
		if ( $url ) {
			echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		} else {
			echo '<span>' . esc_html( $label ) . '</span>';
		}
	}


	private function get_library_sidebar_tree() {
		if ( $this->is_books_sidebar_context() ) {
			return array( $this->get_books_sidebar_node() );
		}

		return array( $this->get_islam_sidebar_node() );
	}


	private function is_books_sidebar_context() {
		return 0 === strpos( $this->get_view(), 'books_' );
	}


	private function get_islam_sidebar_node() {
		$view     = $this->get_view();
		$children = array();
		foreach ( $this->get_modules() as $key => $module ) {
			if ( empty( $module['enabled'] ) || 'books' === $key ) {
				continue;
			}
			$children[] = $this->get_islam_module_sidebar_node( $key, $module );
		}

		return array(
			'label'    => 'ইসলাম',
			'url'      => $this->get_root_home_url( '/islam/' ),
			'active'   => 'index' === $view,
			'open'     => 0 === strpos( $view, 'books_' ) ? false : true,
			'children' => $children,
		);
	}


	private function get_islam_module_sidebar_node( $key, $module ) {
		$view     = $this->get_view();
		$label    = $this->value( $module, 'title_bn', $this->module_label( $key ) );
		$node     = array(
			'label'    => $label,
			'url'      => $this->module_url( $key ),
			'active'   => $this->is_sidebar_module_active( $key ),
			'open'     => $this->is_sidebar_module_active( $key ),
			'children' => array(),
		);

		if ( 'quran' === $key && $this->is_sidebar_module_active( 'quran' ) ) {
			$active_surah = $this->get_surah_number();
			foreach ( $this->get_quran_chapters() as $chapter ) {
				$surah = absint( $this->value( $chapter, 'id', $this->value( $chapter, 'chapter_number', 0 ) ) );
				if ( ! $surah ) {
					continue;
				}
				$node['children'][] = array(
					'label'  => $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) ),
					'url'    => $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' ),
					'active' => $active_surah === $surah,
				);
			}
		} elseif ( 'hadith' === $key && $this->is_sidebar_module_active( 'hadith' ) ) {
			$collections = $this->get_hadith_collections();
			$collections = is_wp_error( $collections ) ? array() : $this->sort_hadith_collections( (array) $collections );
			foreach ( $collections as $collection ) {
				$slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
				if ( ! $slug ) {
					continue;
				}
				$node['children'][] = array(
					'label'  => $this->get_hadith_sidebar_label( $slug, $collection ),
					'url'    => $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' ),
					'active' => $this->get_collection_slug() === $slug,
				);
			}
		} elseif ( 'fathul_bari' === $key && $this->is_sidebar_module_active( 'fathul_bari' ) ) {
			$current_volume = $this->get_fathul_bari_volume();
			foreach ( $this->get_fathul_bari_volumes() as $volume => $meta ) {
				$node['children'][] = array(
					'label'  => 'খণ্ড ' . $this->bn_number( $volume ),
					'url'    => $this->get_fathul_bari_volume_url( $volume ),
					'active' => $current_volume === absint( $volume ),
				);
			}
		} elseif ( 'fatwa' === $key && $this->is_sidebar_module_active( 'fatwa' ) ) {
			$current_book   = $this->get_fatwa_book_slug();
			$current_volume = $this->get_fatwa_volume();
			foreach ( $this->get_fatwa_books() as $slug => $book ) {
				$book_node = array(
					'label'    => $this->value( $book, 'title_bn', $slug ),
					'url'      => $this->get_fatwa_book_url( $slug ),
					'active'   => $current_book === $slug,
					'open'     => $current_book === $slug,
					'children' => array(),
				);
				foreach ( $this->get_fatwa_book_volumes( $slug ) as $volume => $meta ) {
					$book_node['children'][] = array(
						'label'  => 'খণ্ড ' . $this->bn_number( $volume ),
						'url'    => $this->get_fatwa_volume_url( $slug, $volume ),
						'active' => $current_book === $slug && $current_volume === absint( $volume ),
						'meta'   => $this->value( $meta, 'short_title_bn', '' ),
					);
				}
				$node['children'][] = $book_node;
			}
		} elseif ( 'tafsir' === $key && $this->is_sidebar_module_active( 'tafsir' ) ) {
			$node['children'] = $this->get_tafsir_sidebar_children();
		}

		return $node;
	}


	private function get_hadith_sidebar_label( $slug, $collection ) {
		$label = $this->first_value(
			array( $collection ),
			array( 'title_bn', 'name_bn', 'collection_name_bn', 'book_title_bn', 'display_title_bn' ),
			''
		);
		if ( $label ) {
			return $label;
		}

		$config_label = $this->get_jsonl_hadith_title_bn( $slug );
		if ( $config_label && $config_label !== $slug ) {
			return $config_label;
		}

		$labels = array(
			'bukhari'              => 'সহীহ বুখারী',
			'muslim'               => 'সহীহ মুসলিম',
			'musnad-ahmad'         => 'মুসনাদে আহমাদ',
			'abudaud'              => 'সুনান আবু দাউদ',
			'at-tirmizi'           => 'জামে তিরমিজী',
			'al-nasai'             => 'সুনান আন-নাসাঈ',
			'ibne-mazah'           => 'সুনান ইবনে মাজাহ',
			'ibn-hibban'           => 'সহীহ ইবনু হিব্বান',
			'razzak'               => 'মুসান্নাফ আব্দুর রাযযাক',
			'mishkat'              => 'মিশকাতুল মাসাবীহ',
			'ad-darimi'            => 'সুনান আদ-দারিমী',
			'bayhaqi'              => 'মা‘রিফাতুস সুনান ওয়াল-আসার',
			'abi-shaybah'          => 'মুসনাদ ইবনু আবী শায়বাহ',
			'hammam'               => 'সহীফাতু হাম্মাম',
			'shuab-al-iman-bayhaqi' => 'শুয়াবুল ঈমান',
		);

		return isset( $labels[ $slug ] ) ? $labels[ $slug ] : $slug;
	}


	private function get_tafsir_sidebar_children() {
		$view     = $this->get_view();
		$children = array();
		foreach ( $this->get_dedicated_tafsir_sources() as $source ) {
			$slug = sanitize_key( $this->value( $source, 'public_slug', '' ) );
			$active = ( 'source_tafsir_book' === $view || 'source_tafsir_surah' === $view ) && $slug === sanitize_key( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
			$children[] = array(
				'label'    => $this->value( $source, 'name_bn', $slug ),
				'url'      => $this->get_dedicated_tafsir_book_url( $slug ),
				'active'   => $active,
				'open'     => $active,
				'children' => array(),
			);
		}
		$qurtubi  = array(
			'label'    => 'তাফসীর কুরতুবি',
			'url'      => $this->get_qurtubi_book_url(),
			'active'   => in_array( $view, array( 'qurtubi_book', 'qurtubi_volume', 'qurtubi_range' ), true ),
			'open'     => in_array( $view, array( 'qurtubi_book', 'qurtubi_volume', 'qurtubi_range' ), true ),
			'children' => array(),
		);
		$current_qurtubi_volume = $this->get_qurtubi_volume();
		foreach ( $this->get_qurtubi_volumes() as $row ) {
			$volume = absint( $this->value( $row, 'volume', 0 ) );
			if ( ! $volume ) {
				continue;
			}
			$qurtubi['children'][] = array(
				'label'  => 'খণ্ড ' . $this->bn_number( $volume ),
				'url'    => $this->get_qurtubi_volume_url( $volume ),
				'active' => $current_qurtubi_volume === $volume,
				'meta'   => $this->get_qurtubi_volume_topic_summary( $row ),
			);
		}
		$children[] = $qurtubi;

		$manthur = array(
			'label'    => 'আদ-দুররুল মানসূর',
			'url'      => $this->get_manthur_book_url(),
			'active'   => in_array( $view, array( 'manthur_book', 'manthur_volume', 'manthur_range' ), true ),
			'open'     => in_array( $view, array( 'manthur_book', 'manthur_volume', 'manthur_range' ), true ),
			'children' => array(),
		);
		$current_manthur_volume = $this->get_manthur_volume();
		foreach ( $this->get_manthur_volumes() as $row ) {
			$volume = absint( $this->value( $row, 'volume', 0 ) );
			if ( ! $volume ) {
				continue;
			}
			$manthur['children'][] = array(
				'label'  => 'খণ্ড ' . $this->bn_number( $volume ),
				'url'    => $this->get_manthur_volume_url( $volume ),
				'active' => $current_manthur_volume === $volume,
				'meta'   => $this->get_manthur_volume_topic_summary( $row ),
			);
		}
		$children[] = $manthur;

		return $children;
	}


	private function get_books_sidebar_node() {
		$view     = $this->get_view();
		$children = array();
		if ( $this->books_enabled() ) {
			foreach ( $this->get_books_catalog() as $author ) {
				$author_slug  = sanitize_title( $this->value( $author, 'slug', '' ) );
				$author_node  = array(
					'label'    => $this->value( $author, 'name', $author_slug ),
					'url'      => $this->get_books_author_url( $author_slug ),
					'active'   => $this->get_book_author_slug() === $author_slug,
					'open'     => $this->get_book_author_slug() === $author_slug,
					'children' => array(),
				);
				foreach ( (array) $this->value( $author, 'books', array() ) as $book ) {
					$book_slug = sanitize_title( $this->value( $book, 'slug', '' ) );
					if ( ! $book_slug ) {
						continue;
					}
					$book_node = array(
						'label'    => $this->value( $book, 'title', $book_slug ),
						'url'      => $this->get_book_url( $author_slug, $book_slug ),
						'active'   => $this->get_book_author_slug() === $author_slug && $this->get_book_slug() === $book_slug,
						'open'     => $this->get_book_author_slug() === $author_slug && $this->get_book_slug() === $book_slug,
						'children' => array(),
					);
					if ( $book_node['active'] ) {
						$manifest = $this->get_book_manifest( $book );
						if ( ! is_wp_error( $manifest ) ) {
							foreach ( $this->get_book_chapter_index( $book, $manifest ) as $index => $chapter ) {
								$chapter_meta = $this->value( $chapter, 'chapter', array() );
								$chapter_slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', 'chapter-' . ( $index + 1 ) ) ) );
								$book_node['children'][] = array(
									'label'  => $this->chapter_title( $chapter, $index + 1 ),
									'url'    => $this->get_book_chapter_url( $author_slug, $book_slug, $chapter_slug ),
									'active' => $this->get_book_chapter_slug() === $chapter_slug,
								);
							}
						}
					}
					$author_node['children'][] = $book_node;
				}
				$children[] = $author_node;
			}
		}

		return array(
			'label'    => $this->get_books_title(),
			'url'      => $this->get_books_url(),
			'active'   => 'books_index' === $view,
			'open'     => 0 === strpos( $view, 'books_' ),
			'children' => $children,
		);
	}


	private function is_sidebar_module_active( $module ) {
		$view = $this->get_view();
		$map  = array(
			'quran'        => array( 'quran_index', 'quran_surah', 'quran_ayah' ),
			'hadith'       => array( 'hadith_index', 'hadith_collection', 'hadith_chapter', 'hadith_single' ),
			'fathul_bari'  => array( 'fathul_bari_index', 'fathul_bari_volume', 'fathul_bari_range', 'fathul_bari_page' ),
			'fatwa'        => array( 'fatwa_index', 'fatwa_book', 'fatwa_volume', 'fatwa_range', 'fatwa_page' ),
			'tafsir'       => array( 'tafsir_index', 'source_tafsir_book', 'source_tafsir_surah', 'qurtubi_book', 'qurtubi_volume', 'qurtubi_range', 'manthur_book', 'manthur_volume', 'manthur_range' ),
			'seerat'       => array( 'generic_index', 'generic_single' ),
			'bible'        => array( 'generic_index', 'generic_single' ),
		);

		if ( isset( $map[ $module ] ) && in_array( $view, $map[ $module ], true ) ) {
			if ( in_array( $module, array( 'seerat', 'bible' ), true ) ) {
				return $module === sanitize_key( get_query_var( 'shongshoy_islam_module' ) );
			}
			return true;
		}

		return false;
	}


	private function get_reference_search_cx() {
		$cx = trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_CX, self::DEFAULT_REFERENCE_SEARCH_CX ) );
		return $cx ? $cx : self::DEFAULT_REFERENCE_SEARCH_CX;
	}


	private function get_reference_search_title() {
		$title = trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_TITLE, self::DEFAULT_REFERENCE_SEARCH_TITLE ) );
		return $title ? $title : self::DEFAULT_REFERENCE_SEARCH_TITLE;
	}


	private function get_reference_search_placeholder() {
		$placeholder = trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER, self::DEFAULT_REFERENCE_SEARCH_PLACEHOLDER ) );
		return $placeholder ? $placeholder : self::DEFAULT_REFERENCE_SEARCH_PLACEHOLDER;
	}


	private function get_search_query() {
		$query = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$query = trim( preg_replace( '/\s+/u', ' ', $query ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $query, 0, 120 ) : substr( $query, 0, 120 );
	}


	private function resolve_search_direct_url( $query ) {
		$query = trim( (string) $query );
		$query = function_exists( 'mb_strtolower' ) ? mb_strtolower( $query ) : strtolower( $query );
		$query = $this->normalize_search_digits( $query );

		if ( preg_match( '/(?:fathul bari|fath al bari|ফাতহুল বারী|ফাতহুল বারি|ফাতহুল)\s*([0-9]{1,2})\s*[:\/\-]\s*([0-9]{1,6})/u', $query, $match ) ) {
			$volume   = absint( $match[1] );
			$sequence = $this->get_fathul_bari_sequence_from_page_or_sequence( $volume, absint( $match[2] ) );
			if ( $sequence ) {
				$printed_page = $this->get_fathul_bari_printed_page_for_sequence( $volume, $sequence );
				return $this->get_fathul_bari_range_url_for_printed_page( $volume, $printed_page ) . '#page-' . absint( $printed_page );
			}
		}

		if ( preg_match( '/(?:^|\s)(?:fathul bari|fath al bari|ফাতহুল বারী|ফাতহুল বারি|ফাতহুল)(?:\s|$)/u', $query ) ) {
			return $this->get_root_home_url( $this->get_fathul_bari_route_base() );
		}

		$aliases = array(
			'bukhari'       => 'bukhari',
			'সহিহ বুখারি'  => 'bukhari',
			'সহিহ বুখারী'  => 'bukhari',
			'বুখারি'       => 'bukhari',
			'বুখারী'       => 'bukhari',
			'muslim'        => 'muslim',
			'সহিহ মুসলিম'  => 'muslim',
			'মুসলিম'       => 'muslim',
			'abudaud'       => 'abudaud',
			'abu daud'      => 'abudaud',
			'আবু দাউদ'     => 'abudaud',
			'tirmizi'       => 'at-tirmizi',
			'tirmidhi'      => 'at-tirmizi',
			'তিরমিজি'      => 'at-tirmizi',
			'তিরমিজী'      => 'at-tirmizi',
			'nasai'         => 'al-nasai',
			'nasa i'        => 'al-nasai',
			'নাসাই'        => 'al-nasai',
			'নাসাঈ'        => 'al-nasai',
			'ibne mazah'    => 'ibne-mazah',
			'ibn majah'     => 'ibne-mazah',
			'ইবনে মাজাহ'   => 'ibne-mazah',
		);

		foreach ( $aliases as $alias => $slug ) {
			if ( preg_match( '/(?:^|\s)' . preg_quote( $alias, '/' ) . '\s*[:#\-]?\s*([0-9]{1,6})(?:\s|$)/u', $query, $match ) ) {
				return $this->get_root_home_url( $this->get_hadith_route_base() . $slug . '/' . absint( $match[1] ) . '/' );
			}
		}

		if ( preg_match( '/^\s*(?:quran|koran|surah|sura|কোরআন|কুরআন|সূরা|সুরা)?\s*([0-9]{1,3})\s*[:\/\-]\s*([0-9]{1,3})\s*$/u', $query, $match ) ) {
			$surah = absint( $match[1] );
			$ayah  = absint( $match[2] );
			if ( $this->is_valid_quran_ayah( $surah, $ayah ) ) {
				return $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . $ayah . '/' );
			}
		}

		return '';
	}


	private function get_google_site_search_url( $query ) {
		$host = wp_parse_url( $this->get_root_home_url( '/' ), PHP_URL_HOST );
		return 'https://www.google.com/search?q=' . rawurlencode( '(site:' . $host . '/islam/ OR site:' . $host . '/' . $this->get_books_base_slug() . '/) ' . $query );
	}


	private function normalize_search_digits( $value ) {
		return strtr(
			(string) $value,
			array(
				'০' => '0',
				'۱' => '1',
				'১' => '1',
				'۲' => '2',
				'২' => '2',
				'۳' => '3',
				'৩' => '3',
				'۴' => '4',
				'৪' => '4',
				'۵' => '5',
				'৫' => '5',
				'۶' => '6',
				'৬' => '6',
				'۷' => '7',
				'৭' => '7',
				'۸' => '8',
				'৮' => '8',
				'۹' => '9',
				'৯' => '9',
				'٠' => '0',
				'١' => '1',
				'٢' => '2',
				'٣' => '3',
				'٤' => '4',
				'٥' => '5',
				'٦' => '6',
				'٧' => '7',
				'٨' => '8',
				'٩' => '9',
			)
		);
	}


	private function render_quran_index() {
		$chapters = $this->get_quran_chapters();
		?>
		<article class="ss-islam-shell ss-quran">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'কোরআন', 'url' => $this->get_quran_route_base() ) ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker">Quran</p>
				<h1><?php esc_html_e( 'কোরআন', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'সূরা অনুযায়ী আরবি, বাংলা অনুবাদ ও তাফসীর পড়ুন।', 'islam' ); ?></p>
			</header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'quran' ) ); ?>
			<?php $this->render_quran_tree( $chapters ); ?>
		</article>
		<?php
	}


	private function render_quran_surah() {
		$surah   = $this->get_surah_number();
		$chapter = $this->get_quran_chapter( $surah );
		$verses  = $this->get_quran_api_json( 'verses/by_chapter/' . $surah . '?language=en&words=false&per_page=300&fields=text_uthmani,page_number,juz_number&translations=20' );
		$verses  = is_array( $verses ) && ! empty( $verses['verses'] ) ? $verses['verses'] : array();
		?>
		<article class="ss-islam-shell ss-quran">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'কোরআন', 'url' => $this->get_quran_route_base() ),
					array( 'label' => $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) ), 'url' => $this->get_quran_route_base() . $surah . '/' ),
				)
			);
			?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $chapter, 'name_simple', 'Quran' ) ); ?></p>
				<h1><?php echo esc_html( $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) ) ); ?></h1>
				<p dir="rtl" class="ss-quran-surah-ar"><?php echo esc_html( $this->value( $chapter, 'name_arabic', '' ) ); ?></p>
			</header>
			<?php $this->render_quran_tree( array( $chapter ), $surah ); ?>
			<div class="ss-quran-ayah-list">
				<?php foreach ( $verses as $verse ) : ?>
					<?php
					$verse_key   = (string) $this->value( $verse, 'verse_key', $surah . ':0' );
					$ayah_number = (int) substr( $verse_key, strpos( $verse_key, ':' ) + 1 );
					?>
					<a class="ss-quran-ayah-card" href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . $ayah_number . '/' ) ); ?>">
						<span class="ss-islam-number"><?php echo esc_html( number_format_i18n( $ayah_number ) ); ?></span>
						<span class="ss-quran-card-body">
							<strong dir="rtl"><?php echo esc_html( $this->value( $verse, 'text_uthmani', '' ) ); ?></strong>
							<small><?php echo esc_html( $this->get_preview_translation_text( $verse_key ) ); ?></small>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_quran_ayah() {
		$surah        = $this->get_surah_number();
		$ayah         = $this->get_ayah_number();
		$key          = $surah . ':' . $ayah;
		$chapter      = $this->get_quran_chapter( $surah );
		$verse_result = $this->get_quran_api_json( 'verses/by_key/' . rawurlencode( $key ) . '?language=en&words=false&fields=text_uthmani,page_number,juz_number&translations=20' );
		$verse        = $this->value( $verse_result, 'verse', array() );
		$translations = $this->get_translation_items( $key );
		$english_items = $this->filter_translation_items_by_language( $translations, 'en' );
		$bangla_items  = $this->filter_translation_items_by_language( $translations, 'bn' );
		$tafsirs      = $this->get_tafsir_items( $key );
		$english      = '';
		if ( empty( $english_items ) && ! empty( $verse['translations'][0]['text'] ) ) {
			$english = wp_strip_all_tags( $verse['translations'][0]['text'] );
		}
		$ayah_title         = 'কোরআন ' . $key . ' - ' . $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) );
		$arabic_text        = $this->value( $verse, 'text_uthmani', '' );
		$english_copy_lines = array();
		$bangla_copy_lines  = array();
		$tafsir_copy_lines  = array();
		$copy_items         = array();

		foreach ( $english_items as $translation ) {
			$label = $translation['name_en'] ? $translation['name_en'] : $translation['name_bn'];
			$text  = $this->copy_join( array( $ayah_title, $label, $translation['text'], 'লিংক: ' . $this->current_virtual_url() ) );
			$english_copy_lines[] = $label . "\n" . $translation['text'];
			$copy_items[] = array( 'key' => 'translation_' . sanitize_key( $this->value( $translation, 'slug', $label ) ), 'label' => $label, 'text' => $text );
		}
		if ( $english ) {
			$english_copy_lines[] = 'Sahih International' . "\n" . $english;
			$copy_items[] = array( 'key' => 'translation_sahih_international', 'label' => 'Sahih International', 'text' => $this->copy_join( array( $ayah_title, 'Sahih International', $english, 'লিংক: ' . $this->current_virtual_url() ) ) );
		}
		foreach ( $bangla_items as $translation ) {
			$label = $translation['name_bn'];
			$text  = $this->copy_join( array( $ayah_title, $label, $translation['text'], 'লিংক: ' . $this->current_virtual_url() ) );
			$bangla_copy_lines[] = $label . "\n" . $translation['text'];
			$copy_items[] = array( 'key' => 'translation_' . sanitize_key( $this->value( $translation, 'slug', $label ) ), 'label' => $label, 'text' => $text );
		}
		foreach ( $tafsirs as $tafsir ) {
			if ( empty( $tafsir['text'] ) ) {
				continue;
			}
			$label = $tafsir['name_bn'];
			$text  = $this->copy_join( array( $ayah_title, $label, $tafsir['text'], 'লিংক: ' . $this->current_virtual_url() ) );
			$tafsir_copy_lines[] = $label . "\n" . $this->copy_clean_text( $tafsir['text'] );
			$copy_items[] = array( 'key' => 'tafsir_' . sanitize_key( $this->value( $tafsir, 'slug', $label ) ), 'label' => $label, 'text' => $text );
			$copy_items[] = array( 'key' => 'bangla_' . sanitize_key( $this->value( $tafsir, 'slug', $label ) ), 'label' => $label . ' + বাংলা', 'text' => $this->copy_join( array( $ayah_title, 'বাংলা অনুবাদ', implode( "\n\n", $bangla_copy_lines ), 'তাফসীর: ' . $label, $tafsir['text'], 'লিংক: ' . $this->current_virtual_url() ) ) );
		}
		$primary_copy_items = array(
			array( 'key' => 'full', 'label' => 'পুরো আয়াত', 'text' => $this->copy_join( array( $ayah_title, 'মূল আরবি', $arabic_text, 'English Translations', implode( "\n\n", $english_copy_lines ), 'বাংলা অনুবাদ', implode( "\n\n", $bangla_copy_lines ), 'তাফসীর', implode( "\n\n", $tafsir_copy_lines ), 'লিংক: ' . $this->current_virtual_url() ) ) ),
			array( 'key' => 'arabic', 'label' => 'শুধু আরবি', 'text' => $this->copy_join( array( $ayah_title, 'মূল আরবি', $arabic_text, 'লিংক: ' . $this->current_virtual_url() ) ) ),
		);
		if ( ! empty( $english_copy_lines ) ) {
			$primary_copy_items[] = array( 'key' => 'english', 'label' => 'সব ইংরেজি', 'text' => $this->copy_join( array( $ayah_title, 'English Translations', implode( "\n\n", $english_copy_lines ), 'URL: ' . $this->current_virtual_url() ) ) );
		}
		if ( ! empty( $bangla_copy_lines ) ) {
			$primary_copy_items[] = array( 'key' => 'bangla', 'label' => 'সব বাংলা', 'text' => $this->copy_join( array( $ayah_title, 'বাংলা অনুবাদ', implode( "\n\n", $bangla_copy_lines ), 'লিংক: ' . $this->current_virtual_url() ) ) );
		}
		if ( ! empty( $tafsir_copy_lines ) ) {
			$primary_copy_items[] = array( 'key' => 'tafsir_all', 'label' => 'সব তাফসীর', 'text' => $this->copy_join( array( $ayah_title, 'তাফসীর', implode( "\n\n", $tafsir_copy_lines ), 'লিংক: ' . $this->current_virtual_url() ) ) );
		}
		$copy_items = array_merge( $primary_copy_items, $copy_items );
		?>
		<article class="ss-islam-shell ss-quran ss-quran-single" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'কোরআন', 'url' => $this->get_quran_route_base() ),
					array( 'label' => $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) ), 'url' => $this->get_quran_route_base() . $surah . '/' ),
					array( 'label' => 'আয়াত ' . number_format_i18n( $ayah ), 'url' => $this->get_quran_route_base() . $surah . '/' . $ayah . '/' ),
				)
			);
			?>
			<header class="ss-islam-single-head">
				<div>
					<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $chapter, 'name_simple', '' ) ); ?></p>
					<h1><?php echo esc_html( $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', '' ) ) ); ?>: <?php echo esc_html( number_format_i18n( $ayah ) ); ?></h1>
				</div>
				<span class="ss-islam-id"><?php echo esc_html( $key ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $ayah_title, $copy_items ); ?>
			<?php if ( ! empty( $tafsirs ) ) : ?>
				<a class="ss-ref-tafsir-jump" href="#ss-ayah-tafsir"><?php esc_html_e( 'তাফসীর পড়ুন', 'islam' ); ?></a>
			<?php endif; ?>

			<?php $this->render_quran_tree( array( $chapter ), $surah, $ayah ); ?>

			<section class="ss-islam-panel ss-quran-arabic" dir="rtl" lang="ar">
				<h2><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h2>
				<p><?php echo esc_html( $this->value( $verse, 'text_uthmani', '' ) ); ?></p>
			</section>

			<?php if ( $english || ! empty( $english_items ) ) : ?>
				<section class="ss-islam-panel">
					<h2><?php esc_html_e( 'English Translations', 'islam' ); ?></h2>
					<div class="ss-translation-stack">
						<?php foreach ( $english_items as $translation ) : ?>
							<div class="ss-translation-item">
								<div class="ss-translation-head"><strong><?php echo esc_html( $translation['name_en'] ? $translation['name_en'] : $translation['name_bn'] ); ?></strong><?php $this->render_inline_copy_button( 'translation_' . sanitize_key( $this->value( $translation, 'slug', $translation['name_bn'] ) ) ); ?></div>
								<p><?php echo esc_html( $translation['text'] ); ?></p>
							</div>
						<?php endforeach; ?>
						<?php if ( $english ) : ?>
							<div class="ss-translation-item">
								<div class="ss-translation-head"><strong><?php esc_html_e( 'Sahih International', 'islam' ); ?></strong><?php $this->render_inline_copy_button( 'translation_sahih_international' ); ?></div>
								<p><?php echo esc_html( $english ); ?></p>
							</div>
						<?php endif; ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $bangla_items ) ) : ?>
			<section class="ss-islam-panel">
				<h2><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h2>
				<div class="ss-translation-stack">
					<?php foreach ( $bangla_items as $translation ) : ?>
						<div class="ss-translation-item">
							<div class="ss-translation-head"><strong><?php echo esc_html( $translation['name_bn'] ); ?></strong><?php $this->render_inline_copy_button( 'translation_' . sanitize_key( $this->value( $translation, 'slug', $translation['name_bn'] ) ) ); ?></div>
							<p><?php echo esc_html( $translation['text'] ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>

			<?php if ( ! empty( $tafsirs ) ) : ?>
				<section class="ss-islam-panel ss-tafsir-panel" id="ss-ayah-tafsir">
					<h2><?php esc_html_e( 'তাফসীর', 'islam' ); ?></h2>
					<?php foreach ( $tafsirs as $index => $tafsir ) : ?>
							<?php if ( ! empty( $tafsir['text'] ) ) : ?>
								<details class="ss-ref-tafsir" <?php echo 0 === $index ? 'open' : ''; ?>>
									<summary><?php echo esc_html( $tafsir['name_bn'] ); ?></summary>
									<div class="ss-ref-tafsir-body" lang="bn">
										<?php $this->render_inline_copy_button( 'tafsir_' . sanitize_key( $tafsir['slug'] ) ); ?>
										<div class="ss-tafsir-text"><?php $this->render_tafsir_paragraphs( $tafsir['text'] ); ?></div>
									</div>
								</details>
							<?php elseif ( ! empty( $tafsir['links'] ) ) : ?>
								<div class="ss-ref-tafsir ss-ref-tafsir-link">
									<strong><?php echo esc_html( $tafsir['name_bn'] ); ?></strong>
									<div>
										<?php foreach ( $tafsir['links'] as $page => $link ) : ?>
											<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( 0 === $page ? __( 'পূর্ণ পৃষ্ঠা', 'islam' ) : sprintf( __( 'পূর্ণ পৃষ্ঠা %s', 'islam' ), number_format_i18n( $page + 1 ) ) ); ?></a>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endif; ?>
						<?php endforeach; ?>
				</section>
			<?php endif; ?>

			<nav class="ss-islam-next-prev" aria-label="<?php esc_attr_e( 'Quran navigation', 'islam' ); ?>">
				<?php if ( $ayah > 1 ) : ?>
					<a href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . ( $ayah - 1 ) . '/' ) ); ?>"><?php esc_html_e( 'আগের আয়াত', 'islam' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' ) ); ?>"><?php esc_html_e( 'সূরায় ফিরুন', 'islam' ); ?></a>
				<?php if ( $this->is_valid_quran_ayah( $surah, $ayah + 1 ) ) : ?>
					<a href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . ( $ayah + 1 ) . '/' ) ); ?>"><?php esc_html_e( 'পরের আয়াত', 'islam' ); ?></a>
				<?php endif; ?>
			</nav>
		</article>
		<?php
	}


	private function render_quran_tree( $chapters, $active_surah = 0, $active_ayah = 0 ) {
		?>
		<div class="ss-quran-tree" aria-label="<?php esc_attr_e( 'Quran surah and ayah tree', 'islam' ); ?>">
			<?php foreach ( (array) $chapters as $chapter ) : ?>
				<?php
				$chapter_id   = (int) $this->value( $chapter, 'id', 0 );
				$verses_count = (int) $this->value( $chapter, 'verses_count', 0 );
				if ( ! $chapter_id || ! $verses_count ) {
					continue;
				}
				$is_open = ! $active_surah || (int) $active_surah === $chapter_id;
				?>
				<details class="ss-quran-tree-surah"<?php echo $is_open ? ' open' : ''; ?>>
					<summary>
						<span class="ss-islam-number"><?php echo esc_html( number_format_i18n( $chapter_id ) ); ?></span>
						<span>
							<strong><?php echo esc_html( $this->surah_name_bn( $chapter_id, $this->value( $chapter, 'name_simple', '' ) ) ); ?></strong>
							<small><?php echo esc_html( $this->value( $chapter, 'name_simple', '' ) ); ?> · <?php echo esc_html( number_format_i18n( $verses_count ) ); ?> আয়াত</small>
						</span>
						<em dir="rtl"><?php echo esc_html( $this->value( $chapter, 'name_arabic', '' ) ); ?></em>
					</summary>
					<div class="ss-quran-ayah-tree">
						<?php for ( $ayah = 1; $ayah <= $verses_count; $ayah++ ) : ?>
							<a class="<?php echo ( (int) $active_surah === $chapter_id && (int) $active_ayah === $ayah ) ? 'is-active' : ''; ?>" href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $chapter_id . '/' . $ayah . '/' ) ); ?>"><?php echo esc_html( number_format_i18n( $ayah ) ); ?></a>
						<?php endfor; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>
		<?php
	}


	private function render_generic_index() {
		$module = $this->get_requested_module();
		$config = $this->get_module( $module );
		$data   = $this->get_generic_index_data( $module );
		$items  = is_wp_error( $data ) ? array() : $this->normalize_generic_items( $data );
		?>
		<article class="ss-islam-shell">
			<?php $this->render_breadcrumbs( array( $this->value( $config, 'title_bn', $this->module_label( $module ) ) ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( strtoupper( $module ) ); ?></p>
				<h1><?php echo esc_html( $this->value( $config, 'title_bn', $this->module_label( $module ) ) ); ?></h1>
				<p><?php echo esc_html( $this->value( $config, 'description_bn', $this->module_description( $module ) ) ); ?></p>
			</header>
			<?php if ( empty( $items ) ) : ?>
				<section class="ss-islam-panel">
					<h2><?php esc_html_e( 'ডেটা প্রস্তুত নয়', 'islam' ); ?></h2>
					<p><?php esc_html_e( 'এই সেকশনের তথ্য এখনো প্রকাশের জন্য প্রস্তুত হয়নি। পরে আবার দেখুন।', 'islam' ); ?></p>
				</section>
			<?php else : ?>
				<div class="ss-islam-grid">
					<?php foreach ( $items as $item ) : ?>
						<a class="ss-islam-card" href="<?php echo esc_url( $this->generic_item_url( $module, $item ) ); ?>">
							<strong><?php echo esc_html( $this->generic_item_title( $item ) ); ?></strong>
							<span><?php echo esc_html( $this->generic_item_description( $item ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</article>
		<?php
	}


	private function render_tafsir_index() {
		$config = $this->get_module( 'tafsir' );
		$qurtubi = $this->get_qurtubi_config();
		$manthur = $this->get_manthur_config();
		?>
		<article class="ss-islam-shell ss-tafsir">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Tafsir</p><h1><?php echo esc_html( $this->value( $config, 'title_bn', 'তাফসীর' ) ); ?></h1><p><?php echo esc_html( $this->value( $config, 'description_bn', 'কোরআনের আয়াতের ব্যাখ্যাগ্রন্থসমূহ।' ) ); ?></p></header>
				<div class="ss-islam-grid">
				<?php foreach ( $this->get_dedicated_tafsir_sources() as $source ) : ?><a class="ss-islam-card" href="<?php echo esc_url( $this->get_dedicated_tafsir_book_url( $source['public_slug'] ) ); ?>"><strong><?php echo esc_html( $this->value( $source, 'name_bn', 'তাফসীর' ) ); ?></strong><span><?php echo esc_html( $this->value( $source, 'description', 'কোরআনের আয়াতভিত্তিক বাংলা তাফসীর সূরা অনুযায়ী পড়ুন।' ) ); ?></span></a><?php endforeach; ?>
					<a class="ss-islam-card" href="<?php echo esc_url( $this->get_qurtubi_book_url() ); ?>"><strong><?php echo esc_html( $qurtubi['title_bn'] ); ?></strong><span><?php echo esc_html( $qurtubi['description'] ); ?></span></a>
				<a class="ss-islam-card" href="<?php echo esc_url( $this->get_manthur_book_url() ); ?>"><strong><?php echo esc_html( $manthur['title_bn'] ); ?></strong><span><?php echo esc_html( $manthur['description'] ); ?></span></a>
			</div>
		</article>
		<?php
	}


	private function render_qurtubi_book() {
		$config = $this->get_qurtubi_config();
		$volumes = $this->get_qurtubi_volumes();
		?>
		<article class="ss-islam-shell ss-tafsir ss-qurtubi">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_qurtubi_book_url() ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Tafsir al-Qurtubi</p><h1><?php echo esc_html( $config['title_bn'] ); ?></h1><p><?php echo esc_html( $config['description'] ); ?> মোট পৃষ্ঠা: <?php echo esc_html( $this->bn_number( $this->get_qurtubi_last_page() ) ); ?>।</p></header>
			<section class="ss-islam-panel ss-qurtubi-about">
				<h2>তাফসীর আল-কুরতুবী সম্পর্কে</h2>
				<p>তাফসীর আল-কুরতুবী বা <em>আল-জামি' লি-আহকামিল কুরআন</em> কোরআনের ব্যাখ্যাগ্রন্থগুলোর মধ্যে বহুল পঠিত একটি ক্লাসিক রচনা। এর লেখক আন্দালুসীয় আলেম আবু আবদুল্লাহ মুহাম্মদ ইবন আহমদ আল-আনসারী আল-কুরতুবী (মৃত্যু ৬৭১ হিজরি/১২৭৩ খ্রিস্টাব্দ)।</p>
				<p>গ্রন্থটিতে আয়াতের ভাষাগত ব্যাখ্যা, ফিকহি আলোচনা, বিভিন্ন মত, কিরাআত ও পূর্ববর্তী ব্যাখ্যাকারদের বক্তব্য একত্রে পাওয়া যায়। এই সংস্করণে মূল আরবি ও বাংলা তাফসীর খণ্ড ও পৃষ্ঠা ধরে সাজানো হয়েছে, যাতে পাঠক ধারাবাহিকভাবে পড়তে পারেন।</p>
			</section>
			<?php if ( ! empty( $volumes ) ) : ?>
				<section class="ss-islam-grid ss-qurtubi-volume-grid">
					<?php foreach ( $volumes as $volume ) : ?>
						<a class="ss-islam-card" href="<?php echo esc_url( $this->get_qurtubi_volume_url( $volume['volume'] ) ); ?>">
							<strong><?php echo esc_html( $this->value( $volume, 'short_title_bn', 'খণ্ড ' . $this->bn_number( $volume['volume'] ) ) ); ?></strong>
							<span><?php echo esc_html( $this->value( $volume, 'title_bn', 'তাফসীর আল-কুরতুবী' ) ); ?></span>
							<?php if ( ! empty( $volume['topic_range_bn'] ) ) : ?><span><?php echo esc_html( $volume['topic_range_bn'] ); ?></span><?php endif; ?>
							<small><?php echo esc_html( 'পৃষ্ঠা ' . $this->bn_number( $this->value( $volume, 'printed_page_start', $volume['first_page'] ) ) . '-' . $this->bn_number( $this->value( $volume, 'printed_page_end', $volume['last_page'] ) ) ); ?></small>
						</a>
					<?php endforeach; ?>
				</section>
			<?php else : ?>
				<details class="ss-islam-collapsible ss-reference-list"><summary><span><strong><?php esc_html_e( 'পৃষ্ঠা রেঞ্জ', 'islam' ); ?></strong><small><?php esc_html_e( 'একটি পাতায় একাধিক কুরতুবি পৃষ্ঠা পড়ুন।', 'islam' ); ?></small></span><em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em></summary><div class="ss-tafsir-page-grid">
					<?php foreach ( $this->get_qurtubi_ranges() as $range ) : ?><a href="<?php echo esc_url( $this->get_qurtubi_flat_range_url( $range['start'], $range['end'] ) ); ?>"><?php echo esc_html( $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) ); ?></a><?php endforeach; ?>
				</div></details>
			<?php endif; ?>
		</article>
		<?php
	}

	private function render_qurtubi_volume() {
		$config = $this->get_qurtubi_config();
		$volume = $this->get_qurtubi_volume();
		$meta = $this->get_qurtubi_volume_meta( $volume );
		if ( empty( $meta ) ) { $this->render_not_found( new WP_Error( 'qurtubi_volume_unavailable', 'কুরতুবির এই খণ্ড পাওয়া যায়নি।' ) ); return; }
		$title = $this->value( $meta, 'title_bn', $config['title_bn'] . ': খণ্ড ' . $this->bn_number( $volume ) );
		?>
		<article class="ss-islam-shell ss-tafsir ss-qurtubi-volume">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_qurtubi_book_url() ), array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_qurtubi_volume_url( $volume ) ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Tafsir al-Qurtubi</p><h1><?php echo esc_html( $title ); ?></h1><p><?php echo esc_html( $this->value( $meta, 'topic_range_bn', 'এই খণ্ডের নির্বাচিত পৃষ্ঠাগুলো ধারাবাহিকভাবে পড়ুন।' ) ); ?></p></header>
			<details class="ss-islam-collapsible ss-reference-list" open><summary><span><strong><?php esc_html_e( 'পৃষ্ঠা রেঞ্জ', 'islam' ); ?></strong><small><?php echo esc_html( 'পৃষ্ঠা ' . $this->bn_number( $this->value( $meta, 'printed_page_start', $meta['first_page'] ) ) . '-' . $this->bn_number( $this->value( $meta, 'printed_page_end', $meta['last_page'] ) ) ); ?></small></span><em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em></summary><div class="ss-tafsir-page-grid">
				<?php foreach ( $this->get_qurtubi_volume_ranges( $volume ) as $range ) : ?><a href="<?php echo esc_url( $this->get_qurtubi_volume_range_url( $volume, $range['start'], $range['end'] ) ); ?>"><?php echo esc_html( $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) ); ?></a><?php endforeach; ?>
			</div></details>
		</article>
		<?php
	}


	private function render_qurtubi_range() {
		$config = $this->get_qurtubi_config();
		$range  = $this->get_tafsir_page_range();
		if ( empty( $range ) ) { $this->render_not_found( new WP_Error( 'qurtubi_range_unavailable', 'কুরতুবির এই পৃষ্ঠা-রেঞ্জ পাওয়া যায়নি।' ) ); return; }
		$volume = absint( $this->value( $range, 'volume', 0 ) );
		$volume_meta = $volume ? $this->get_qurtubi_volume_meta( $volume ) : array();
		$pages = array();
		for ( $page = $range['start']; $page <= $range['end']; $page++ ) { $item = $this->get_qurtubi_page( $page ); if ( ! empty( $item['arabic'] ) || ! empty( $item['bangla'] ) ) { $pages[] = $item; } }
		if ( empty( $pages ) ) { $this->render_not_found( new WP_Error( 'qurtubi_data_unavailable', 'কুরতুবির এই অংশটি এখন প্রদর্শন করা যাচ্ছে না।' ) ); return; }
		$title = $config['title_bn'] . ( $volume ? ': খণ্ড ' . $this->bn_number( $volume ) : '' ) . ' পৃষ্ঠা ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] );
		?>
		<article class="ss-islam-shell ss-tafsir ss-qurtubi-range" itemscope itemtype="https://schema.org/Article">
			<?php $crumbs = array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_qurtubi_book_url() ) ); if ( $volume ) { $crumbs[] = array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_qurtubi_volume_url( $volume ) ); } $crumbs[] = $title; $this->render_breadcrumbs( $crumbs ); ?>
			<header class="ss-islam-single-head"><div><p class="ss-islam-kicker">Tafsir al-Qurtubi</p><h1><?php echo esc_html( $title ); ?></h1><p><?php echo esc_html( $this->value( $volume_meta, 'topic_range_bn', 'আরবি মূল ও বাংলা তাফসীর একসাথে পড়ুন।' ) ); ?></p></div><span class="ss-islam-id"><?php echo esc_html( $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) ); ?></span></header>
			<nav class="ss-tafsir-page-toc" aria-label="<?php esc_attr_e( 'Tafsir pages', 'islam' ); ?>"><strong><?php esc_html_e( 'এই পাতার পৃষ্ঠা', 'islam' ); ?></strong><?php foreach ( $pages as $page ) : ?><a href="#qurtubi-page-<?php echo esc_attr( $page['page'] ); ?>"><?php echo esc_html( $this->bn_number( $page['page'] ) ); ?></a><?php endforeach; ?></nav>
			<?php foreach ( $pages as $page ) : ?><section class="ss-reference-page ss-qurtubi-page" id="qurtubi-page-<?php echo esc_attr( $page['page'] ); ?>"><header class="ss-reference-page-head"><h2><a href="#qurtubi-page-<?php echo esc_attr( $page['page'] ); ?>"><?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $page['page'] ) ); ?></a></h2></header><?php if ( $page['arabic'] ) : ?><section class="ss-islam-panel ss-qurtubi-arabic" dir="rtl" lang="ar"><h3><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h3><?php $this->render_rich_paragraphs( $page['arabic'] ); ?></section><?php endif; ?><?php if ( $page['bangla'] ) : ?><section class="ss-islam-panel ss-qurtubi-bangla"><h3><?php esc_html_e( 'বাংলা তাফসীর', 'islam' ); ?></h3><?php $this->render_rich_paragraphs( $page['bangla'] ); ?></section><?php endif; ?></section><?php endforeach; ?>
			<nav class="ss-islam-next-prev"><a href="<?php echo esc_url( $this->get_qurtubi_book_url() ); ?>"><?php esc_html_e( 'বইয়ের সূচিতে ফিরুন', 'islam' ); ?></a></nav>
		</article>
		<?php
	}

	private function render_manthur_book() {
		$config = $this->get_manthur_config();
		$volumes = $this->get_manthur_volumes();
		?>
		<article class="ss-islam-shell ss-tafsir ss-manthur">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_manthur_book_url() ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Ad-Durr al-Manthur</p><h1><?php echo esc_html( $config['title_bn'] ); ?></h1><p><?php echo esc_html( $config['description'] ); ?></p></header>
			<section class="ss-islam-panel ss-manthur-about"><h2>তাফসীর আদ-দুররুল মানসূর সম্পর্কে</h2><p>আদ-দুররুল মানসূর বা <em>আদ্-দুররুল মানসূর ফিত্-তাফসীর বিল-মা’সূর</em> ইমাম জালালুদ্দীন আবদুর রহমান আস-সুয়ূতীর সংকলিত একটি প্রসিদ্ধ তাফসীর। এতে কোরআনের আয়াতের ব্যাখ্যায় হাদীস, সাহাবী ও তাবেঈদের বর্ণনা এবং প্রাচীন তাফসীর-উৎস একত্র করা হয়েছে।</p><p>এই সংস্করণে আটটি খণ্ডের আরবি মূল ও বাংলা অনুবাদ পৃষ্ঠা ধরে সাজানো হয়েছে। কোরআনের আয়াতের পাতায় সংশ্লিষ্ট তাফসীর অংশও যুক্ত থাকে, যাতে পাঠক আয়াত, অনুবাদ ও ব্যাখ্যা একই জায়গায় মিলিয়ে পড়তে পারেন।</p></section>
			<?php if ( $volumes ) : ?><section class="ss-islam-grid ss-manthur-volume-grid"><?php foreach ( $volumes as $volume ) : ?><a class="ss-islam-card" href="<?php echo esc_url( $this->get_manthur_volume_url( $volume['volume'] ) ); ?>"><strong><?php echo esc_html( $volume['short_title_bn'] ); ?></strong><span><?php echo esc_html( $volume['title_bn'] ); ?></span><?php if ( $volume['topic_range_bn'] ) : ?><span><?php echo esc_html( $volume['topic_range_bn'] ); ?></span><?php endif; ?><small><?php echo esc_html( 'পৃষ্ঠা ' . $this->bn_number( $this->value( $volume, 'printed_page_start', $volume['first_page'] ) ) . '-' . $this->bn_number( $this->value( $volume, 'printed_page_end', $volume['last_page'] ) ) ); ?></small></a><?php endforeach; ?></section><?php endif; ?>
		</article>
		<?php
	}

	private function render_manthur_volume() {
		$config = $this->get_manthur_config(); $volume = $this->get_manthur_volume(); $meta = $this->get_manthur_volume_meta( $volume );
		if ( empty( $meta ) ) { $this->render_not_found( new WP_Error( 'manthur_volume_unavailable', 'আদ-দুররুল মানসূরের এই খণ্ড পাওয়া যায়নি।' ) ); return; }
		?>
		<article class="ss-islam-shell ss-tafsir ss-manthur-volume">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_manthur_book_url() ), array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_manthur_volume_url( $volume ) ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Ad-Durr al-Manthur</p><h1><?php echo esc_html( $meta['title_bn'] ); ?></h1><p><?php echo esc_html( $meta['topic_range_bn'] ?: 'এই খণ্ডের নির্বাচিত পৃষ্ঠাগুলো ধারাবাহিকভাবে পড়ুন।' ); ?></p></header>
			<details class="ss-islam-collapsible ss-reference-list" open><summary><span><strong>পৃষ্ঠা রেঞ্জ</strong><small><?php echo esc_html( 'পৃষ্ঠা ' . $this->bn_number( $this->value( $meta, 'printed_page_start', $meta['first_page'] ) ) . '-' . $this->bn_number( $this->value( $meta, 'printed_page_end', $meta['last_page'] ) ) ); ?></small></span><em><span class="ss-collapsible-show">শো</span><span class="ss-collapsible-hide">হাইড</span></em></summary><div class="ss-tafsir-page-grid"><?php foreach ( $this->get_manthur_ranges( $volume ) as $range ) : ?><a href="<?php echo esc_url( $this->get_manthur_range_url( $volume, $range['start'], $range['end'] ) ); ?>"><?php echo esc_html( $this->bn_number( $this->get_manthur_printed_page_for_source( $range['start'] ) ) . '-' . $this->bn_number( $this->get_manthur_printed_page_for_source( $range['end'] ) ) ); ?></a><?php endforeach; ?></div></details>
		</article>
		<?php
	}

	private function render_manthur_range() {
		$config = $this->get_manthur_config(); $range = $this->get_manthur_page_range();
		if ( empty( $range ) ) { $this->render_not_found( new WP_Error( 'manthur_range_unavailable', 'আদ-দুররুল মানসূরের এই পৃষ্ঠা-রেঞ্জ পাওয়া যায়নি।' ) ); return; }
		$volume = absint( $range['volume'] ); $meta = $volume ? $this->get_manthur_volume_meta( $volume ) : array(); $pages = array();
		for ( $page = $range['start']; $page <= $range['end']; $page++ ) { $item = $this->get_manthur_page( $page ); if ( ! empty( $item['arabic'] ) || ! empty( $item['bangla'] ) ) { $pages[] = $item; } }
		if ( empty( $pages ) ) { $this->render_not_found( new WP_Error( 'manthur_data_unavailable', 'আদ-দুররুল মানসূরের এই অংশটি এখন প্রদর্শন করা যাচ্ছে না।' ) ); return; }
		$display_start = absint( $this->value( $pages[0], 'printed_page', $this->get_manthur_printed_page_for_source( $range['start'] ) ) );
		$display_end = absint( $this->value( $pages[ count( $pages ) - 1 ], 'printed_page', $this->get_manthur_printed_page_for_source( $range['end'] ) ) );
		$title = $config['title_bn'] . ( $volume ? ': খণ্ড ' . $this->bn_number( $volume ) . ' ' : ' ' ) . 'পৃষ্ঠা ' . $this->bn_number( $display_start ) . '-' . $this->bn_number( $display_end );
		$crumbs = array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $config['title_bn'], 'url' => $this->get_manthur_book_url() ) );
		if ( $volume ) { $crumbs[] = array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_manthur_volume_url( $volume ) ); }
		$crumbs[] = $title;
		?>
		<article class="ss-islam-shell ss-tafsir ss-manthur-range" itemscope itemtype="https://schema.org/Article">
			<?php $this->render_breadcrumbs( $crumbs ); ?><header class="ss-islam-single-head"><div><p class="ss-islam-kicker">Ad-Durr al-Manthur</p><h1><?php echo esc_html( $title ); ?></h1><p><?php echo esc_html( $this->value( $meta, 'topic_range_bn', 'আরবি মূল ও বাংলা তাফসীর একসাথে পড়ুন।' ) ); ?></p></div><span class="ss-islam-id"><?php echo esc_html( $this->bn_number( $display_start ) . '-' . $this->bn_number( $display_end ) ); ?></span></header>
			<nav class="ss-tafsir-page-toc" aria-label="Tafsir pages"><strong>এই পাতার পৃষ্ঠা</strong><?php foreach ( $pages as $page ) : ?><a href="#manthur-page-<?php echo esc_attr( $page['page'] ); ?>"><?php echo esc_html( $this->bn_number( $this->value( $page, 'printed_page', $page['page'] ) ) ); ?></a><?php endforeach; ?></nav>
			<?php foreach ( $pages as $page ) : ?><section class="ss-reference-page ss-manthur-page" id="manthur-page-<?php echo esc_attr( $page['page'] ); ?>"><header class="ss-reference-page-head"><h2><a href="#manthur-page-<?php echo esc_attr( $page['page'] ); ?>">পৃষ্ঠা <?php echo esc_html( $this->bn_number( $this->value( $page, 'printed_page', $page['page'] ) ) ); ?></a></h2></header><?php if ( $page['arabic'] ) : ?><section class="ss-islam-panel ss-manthur-arabic" dir="rtl" lang="ar"><h3>মূল আরবি</h3><?php $this->render_rich_paragraphs( $page['arabic'] ); ?></section><?php endif; ?><?php if ( $page['bangla'] ) : ?><section class="ss-islam-panel ss-manthur-bangla"><h3>বাংলা তাফসীর</h3><?php $this->render_rich_paragraphs( $page['bangla'] ); ?></section><?php endif; ?></section><?php endforeach; ?>
			<nav class="ss-islam-next-prev"><a href="<?php echo esc_url( $this->get_manthur_book_url() ); ?>">বইয়ের সূচিতে ফিরুন</a></nav>
		</article>
		<?php
	}


	private function render_generic_single() {
		$module = $this->get_requested_module();
		$config = $this->get_module( $module );
		$slug   = $this->get_generic_slug();
		$data   = $this->get_current_data();

		if ( is_wp_error( $data ) ) {
			$this->render_not_found( $data );
			return;
		}

		$title       = $this->generic_item_title( $data );
		$description = $this->generic_item_description( $data );
		$content     = $this->generic_item_content( $data );
		$sections    = $this->value( $data, 'sections', array() );
		?>
		<article class="ss-islam-shell ss-islam-generic-single" itemscope itemtype="https://schema.org/CreativeWork">
			<?php $this->render_breadcrumbs( array( $this->value( $config, 'title_bn', $this->module_label( $module ) ), $title ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $config, 'title_bn', $this->module_label( $module ) ) ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
				<?php if ( $description ) : ?>
					<p><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</header>
			<?php if ( $content ) : ?>
				<section class="ss-islam-panel ss-islam-rich-content">
					<?php $this->render_rich_paragraphs( $content ); ?>
				</section>
			<?php endif; ?>
			<?php if ( is_array( $sections ) ) : ?>
				<?php foreach ( $sections as $section ) : ?>
					<section class="ss-islam-panel ss-islam-rich-content">
						<?php if ( $this->generic_item_title( $section ) ) : ?>
							<h2><?php echo esc_html( $this->generic_item_title( $section ) ); ?></h2>
						<?php endif; ?>
						<?php $this->render_rich_paragraphs( $this->generic_item_content( $section ) ); ?>
					</section>
				<?php endforeach; ?>
			<?php endif; ?>
		</article>
		<?php
	}


	private function render_source_tafsir_book() {
		$slug = sanitize_key( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
		$source = $this->get_dedicated_tafsir_source( $slug );
		if ( empty( $source ) ) { $this->render_not_found( new WP_Error( 'tafsir_source_not_found', 'এই তাফসীরটি পাওয়া যায়নি।' ) ); return; }
		?><article class="ss-islam-shell ss-tafsir ss-source-tafsir-book">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), $this->value( $source, 'name_bn', 'তাফসীর' ) ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Tafsir</p><h1><?php echo esc_html( $this->value( $source, 'name_bn', 'তাফসীর' ) ); ?></h1><p><?php echo esc_html( $this->value( $source, 'description', 'কোরআনের আয়াতভিত্তিক বাংলা তাফসীর সূরা অনুযায়ী পড়ুন।' ) ); ?></p></header>
			<section class="ss-islam-panel">
				<h2 id="ss-tafsir-surahs"><?php esc_html_e( 'সূরাসমূহ', 'islam' ); ?></h2>
				<nav aria-labelledby="ss-tafsir-surahs">
					<ol class="ss-tafsir-surah-grid" role="list">
						<?php for ( $surah = 1; $surah <= 114; $surah++ ) : ?>
							<li>
								<a href="<?php echo esc_url( $this->get_dedicated_tafsir_surah_url( $slug, $surah ) ); ?>">
									<span class="ss-tafsir-surah-number"><?php echo esc_html( $this->bn_number( $surah ) ); ?></span>
									<span><?php echo esc_html( $this->surah_name_bn( $surah, 'সূরা ' . $surah ) ); ?></span>
								</a>
							</li>
						<?php endfor; ?>
					</ol>
				</nav>
			</section>
		</article><?php
	}

	private function render_source_tafsir_surah() {
		$slug = sanitize_key( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
		$surah = absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) );
		$source = $this->get_dedicated_tafsir_source( $slug );
		$chapter = $this->get_quran_chapter( $surah );
		$rows = empty( $source ) ? array() : $this->get_dedicated_tafsir_surah_rows( $source, $surah );
		if ( empty( $source ) || ! $surah || empty( $rows ) ) { $this->render_not_found( new WP_Error( 'tafsir_surah_not_found', 'এই সূরার তাফসীর এখন পাওয়া যাচ্ছে না।' ) ); return; }
		$title = $this->value( $source, 'name_bn', 'তাফসীর' ) . ': ' . $this->surah_name_bn( $surah, $this->value( $chapter, 'name_simple', 'সূরা ' . $surah ) );
		?><article class="ss-islam-shell ss-tafsir ss-source-tafsir-surah" itemscope itemtype="https://schema.org/Article">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'তাফসীর', 'url' => $this->get_generic_route_base( 'tafsir' ) ), array( 'label' => $this->value( $source, 'name_bn', 'তাফসীর' ), 'url' => $this->get_dedicated_tafsir_book_url( $slug ) ), $title ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Tafsir</p><h1><?php echo esc_html( $title ); ?></h1><p>এই সূরার আয়াতভিত্তিক বাংলা তাফসীর পড়ুন।</p></header>
			<nav class="ss-tafsir-page-toc" aria-label="আয়াতের সূচি"><strong>এই পাতার আয়াত</strong><?php foreach ( $rows as $row ) : ?><a href="#<?php echo esc_attr( 'tafsir-ayah-' . $row['ayah'] ); ?>"><?php echo esc_html( $this->bn_number( $row['ayah'] ) ); ?></a><?php endforeach; ?></nav>
			<?php foreach ( $rows as $row ) : ?>
				<section class="ss-islam-panel ss-dedicated-tafsir-entry" id="<?php echo esc_attr( 'tafsir-ayah-' . $row['ayah'] ); ?>">
					<h2><a href="<?php echo esc_url( $this->get_root_home_url( $this->get_quran_route_base() . $surah . '/' . $row['ayah'] . '/' ) ); ?>"><?php echo esc_html( 'আয়াত ' . $this->bn_number( $row['ayah'] ) ); ?></a></h2>
					<?php if ( $row['shared_ayah'] ) : ?>
						<a href="<?php echo esc_url( '#tafsir-ayah-' . $row['shared_ayah'] ); ?>"><?php echo esc_html( sprintf( __( 'আয়াত %s-এর সঙ্গে এই আয়াতের ব্যাখ্যা পড়ুন', 'islam' ), $this->bn_number( $row['shared_ayah'] ) ) ); ?></a>
					<?php else : ?>
						<div class="ss-tafsir-text" lang="bn"><?php $this->render_tafsir_paragraphs( $row['text'] ); ?></div>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			<nav class="ss-islam-next-prev"><a href="<?php echo esc_url( $this->get_dedicated_tafsir_book_url( $slug ) ); ?>">তাফসীরের সূচিতে ফিরুন</a></nav>
		</article><?php
	}

	private function render_fathul_bari_index() {
			$volumes = $this->get_fathul_bari_volumes();
			?>
		<article class="ss-islam-shell ss-fathul-bari">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'ফাতহুল বারী', 'url' => $this->get_fathul_bari_route_base() ) ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker">Fathul Bari</p>
				<h1><?php esc_html_e( 'ফাতহুল বারী', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'সহীহ বুখারীর ব্যাখ্যা: আরবি মূল ও বাংলা অনুবাদ।', 'islam' ); ?></p>
			</header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'fathul_bari' ) ); ?>
			<div class="ss-islam-grid">
					<?php foreach ( $volumes as $volume => $meta ) : ?>
						<a class="ss-islam-card" href="<?php echo esc_url( $this->get_fathul_bari_volume_url( $volume ) ); ?>">
							<strong><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></strong>
								<?php if ( ! empty( $meta['short_title_bn'] ) ) : ?>
									<em class="ss-volume-topic"><?php echo esc_html( $meta['short_title_bn'] ); ?></em>
								<?php endif; ?>
								<?php if ( ! empty( $meta['topic_range_bn'] ) ) : ?>
									<span><?php echo esc_html( $meta['topic_range_bn'] ); ?></span>
								<?php endif; ?>
								<span><?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $meta['first_printed_page'] ) ); ?>-<?php echo esc_html( $this->bn_number( $meta['last_printed_page'] ) ); ?></span>
							</a>
					<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_fathul_bari_volume() {
		$volume = $this->get_fathul_bari_volume();
		$meta   = $this->get_fathul_bari_volume_meta( $volume );
		if ( empty( $meta ) ) {
			$this->render_not_found( new WP_Error( 'fathul_bari_volume_unavailable', 'ফাতহুল বারীর এই খণ্ড এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}

		?>
		<article class="ss-islam-shell ss-fathul-bari">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফাতহুল বারী', 'url' => $this->get_fathul_bari_route_base() ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fathul_bari_volume_url( $volume ) ),
				)
			);
			?>
				<header class="ss-islam-hero">
					<p class="ss-islam-kicker">Fathul Bari</p>
					<h1><?php echo esc_html( 'ফাতহুল বারী: খণ্ড ' . $this->bn_number( $volume ) ); ?></h1>
					<?php if ( ! empty( $meta['title_bn'] ) ) : ?>
						<p><?php echo esc_html( $meta['title_bn'] ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'পৃষ্ঠা তালিকা থেকে আরবি ও বাংলা একসাথে পড়ুন।', 'islam' ); ?></p>
					<?php endif; ?>
				</header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'fathul_bari_volume', $volume ) ); ?>
			<details class="ss-islam-collapsible ss-reference-list">
				<summary>
					<span><strong><?php esc_html_e( 'পৃষ্ঠা রেঞ্জ তালিকা', 'islam' ); ?></strong><small><?php esc_html_e( 'প্রয়োজন হলে খুলে নির্দিষ্ট পৃষ্ঠা রেঞ্জে যান।', 'islam' ); ?></small></span>
					<em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em>
				</summary>
				<div class="ss-fathul-page-grid">
					<?php foreach ( $this->get_printed_page_ranges( $meta['first_printed_page'], $meta['last_printed_page'] ) as $range ) : ?>
						<a href="<?php echo esc_url( $this->get_fathul_bari_range_url( $volume, $range['start'], $range['end'] ) ); ?>">
							<span><?php echo esc_html( $this->bn_number( $range['start'] ) ); ?>-<?php echo esc_html( $this->bn_number( $range['end'] ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</details>
		</article>
		<?php
	}


	private function render_fathul_bari_range() {
		$volume = $this->get_fathul_bari_volume();
		$meta   = $this->get_fathul_bari_volume_meta( $volume );
		$range  = $this->get_requested_printed_page_range( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ) );

		if ( empty( $meta ) || empty( $range ) ) {
			$this->render_not_found( new WP_Error( 'fathul_bari_range_unavailable', 'ফাতহুল বারীর এই পৃষ্ঠা-রেঞ্জ এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}

		$pages = array();
		for ( $printed_page = $range['start']; $printed_page <= $range['end']; $printed_page++ ) {
			$sequence = $this->get_fathul_bari_sequence_from_page_or_sequence( $volume, $printed_page );
			if ( ! $sequence ) {
				continue;
			}

			$arabic = $this->get_fathul_bari_row( $volume, $sequence, 'ar' );
			$bangla = $this->get_fathul_bari_row( $volume, $sequence, 'bn' );
			if ( is_array( $arabic ) || is_array( $bangla ) ) {
				$pages[] = array(
					'printed_page' => $printed_page,
					'sequence'     => $sequence,
					'arabic'       => $arabic,
					'bangla'       => $bangla,
				);
			}
		}

		if ( empty( $pages ) ) {
			$this->render_not_found( new WP_Error( 'fathul_bari_range_missing', 'ফাতহুল বারীর এই পৃষ্ঠাগুলো পাওয়া যায়নি।' ) );
			return;
		}

		$range_title = 'ফাতহুল বারী: খণ্ড ' . $this->bn_number( $volume ) . ' পৃষ্ঠা ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] );
		$bangla_text = array();
		$copy_items  = array();

		foreach ( $pages as $page ) {
			$page_label = 'পৃষ্ঠা ' . $this->bn_number( $page['printed_page'] );
			$page_bn    = is_array( $page['bangla'] ) ? $this->reference_row_content( $page['bangla'], true ) : '';
			$bangla_text[] = $this->copy_join( array( $page_label, $page_bn ) );
			$copy_items[]  = array(
				'key'   => 'page_' . absint( $page['printed_page'] ),
				'label' => $page_label,
				'text'  => $this->copy_join( array( $range_title, $page_label, 'বাংলা অনুবাদ', $page_bn, 'লিংক: ' . $this->current_virtual_url() . '#page-' . absint( $page['printed_page'] ) ) ),
			);
		}

		$copy_items = array_merge(
			array(
				array( 'key' => 'bangla', 'label' => 'শুধু বাংলা', 'text' => $this->copy_join( array( $range_title, 'বাংলা অনুবাদ', implode( "\n\n", $bangla_text ), 'লিংক: ' . $this->current_virtual_url() ) ) ),
			),
			$copy_items
		);
		?>
		<article class="ss-islam-shell ss-fathul-bari ss-fathul-bari-range" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফাতহুল বারী', 'url' => $this->get_fathul_bari_route_base() ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fathul_bari_volume_url( $volume ) ),
					'পৃষ্ঠা ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ),
				)
			);
			?>
			<header class="ss-islam-single-head">
				<div>
					<p class="ss-islam-kicker">Fathul Bari · <?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?><?php echo ! empty( $meta['short_title_bn'] ) ? ' · ' . esc_html( $meta['short_title_bn'] ) : ''; ?></p>
					<h1><?php esc_html_e( 'ফাতহুল বারী', 'islam' ); ?>: <?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $range['start'] ) ); ?>-<?php echo esc_html( $this->bn_number( $range['end'] ) ); ?></h1>
				</div>
				<span class="ss-islam-id"><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $range_title, $copy_items ); ?>
			<?php foreach ( $pages as $page ) : ?>
				<section class="ss-reference-page" id="page-<?php echo esc_attr( absint( $page['printed_page'] ) ); ?>">
					<header class="ss-reference-page-head">
						<h2><?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $page['printed_page'] ) ); ?></h2>
						<?php $this->render_inline_copy_button( 'page_' . absint( $page['printed_page'] ) ); ?>
					</header>
					<?php if ( is_array( $page['arabic'] ) ) : ?>
						<section class="ss-islam-panel ss-fathul-arabic" dir="rtl" lang="ar">
							<h3><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h3>
							<?php $this->render_rich_paragraphs( $this->reference_row_content( $page['arabic'], true ) ); ?>
						</section>
					<?php endif; ?>
					<?php if ( is_array( $page['bangla'] ) ) : ?>
						<section class="ss-islam-panel ss-fathul-bangla">
							<h3><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h3>
							<?php $this->render_rich_paragraphs( $this->reference_row_content( $page['bangla'], true ) ); ?>
						</section>
						<?php $this->render_fathul_footnotes( $this->value( $page['bangla'], 'footnotes', array() ) ); ?>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			<?php $this->render_range_navigation( wp_parse_url( $this->get_fathul_bari_volume_url( $volume ), PHP_URL_PATH ), $meta['first_printed_page'], $meta['last_printed_page'], $range ); ?>
		</article>
		<?php
	}


	private function render_fathul_bari_page() {
		$volume   = $this->get_fathul_bari_volume();
		$requested_page = $this->get_fathul_bari_requested_page();
		$sequence = $this->get_fathul_bari_sequence_from_page_or_sequence( $volume, $requested_page );
		$meta     = $this->get_fathul_bari_volume_meta( $volume );

		if ( empty( $meta ) || ! $sequence ) {
			$this->render_not_found( new WP_Error( 'fathul_bari_page_unavailable', 'ফাতহুল বারীর এই পৃষ্ঠাটি এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}

		$arabic = $this->get_fathul_bari_row( $volume, $sequence, 'ar' );
		$bangla = $this->get_fathul_bari_row( $volume, $sequence, 'bn' );
		if ( ! is_array( $arabic ) && ! is_array( $bangla ) ) {
			$this->render_not_found( new WP_Error( 'fathul_bari_page_missing', 'ফাতহুল বারীর এই পৃষ্ঠা পাওয়া যায়নি।' ) );
			return;
		}

		$printed_page = (int) $this->value( is_array( $bangla ) ? $bangla : $arabic, 'printed_page', $this->get_fathul_bari_printed_page_for_sequence( $volume, $sequence ) );
		$page_title   = 'ফাতহুল বারী: খণ্ড ' . $this->bn_number( $volume ) . ' পৃষ্ঠা ' . $this->bn_number( $printed_page );
		$bangla_text  = is_array( $bangla ) ? $this->reference_row_content( $bangla, true ) : '';
		$copy_items   = array(
			array( 'key' => 'bangla', 'label' => 'শুধু বাংলা', 'text' => $this->copy_join( array( $page_title, 'বাংলা অনুবাদ', $bangla_text, 'লিংক: ' . $this->current_virtual_url() ) ) ),
		);
		?>
		<article class="ss-islam-shell ss-fathul-bari ss-fathul-bari-single" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফাতহুল বারী', 'url' => $this->get_fathul_bari_route_base() ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fathul_bari_volume_url( $volume ) ),
					'পৃষ্ঠা ' . $this->bn_number( $printed_page ),
				)
			);
			?>
			<header class="ss-islam-single-head">
					<div>
						<p class="ss-islam-kicker">Fathul Bari · <?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?><?php echo ! empty( $meta['short_title_bn'] ) ? ' · ' . esc_html( $meta['short_title_bn'] ) : ''; ?></p>
						<h1><?php esc_html_e( 'ফাতহুল বারী', 'islam' ); ?>: <?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $printed_page ) ); ?></h1>
					</div>
				<span class="ss-islam-id"><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $page_title, $copy_items ); ?>

			<?php if ( is_array( $arabic ) ) : ?>
					<section class="ss-islam-panel ss-fathul-arabic" dir="rtl" lang="ar">
						<h2><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h2>
						<?php $this->render_rich_paragraphs( $this->reference_row_content( $arabic, true ) ); ?>
					</section>
				<?php endif; ?>

			<?php if ( is_array( $bangla ) ) : ?>
					<section class="ss-islam-panel ss-fathul-bangla">
						<h2><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h2>
						<?php $this->render_rich_paragraphs( $this->reference_row_content( $bangla, true ) ); ?>
					</section>
					<?php $this->render_fathul_footnotes( $this->value( $bangla, 'footnotes', array() ) ); ?>
			<?php endif; ?>

			<nav class="ss-islam-next-prev" aria-label="<?php esc_attr_e( 'Fathul Bari navigation', 'islam' ); ?>">
				<?php if ( $sequence > $meta['first_sequence'] ) : ?>
					<a href="<?php echo esc_url( $this->get_fathul_bari_page_url_from_sequence( $volume, $sequence - 1 ) ); ?>"><?php esc_html_e( 'আগের পৃষ্ঠা', 'islam' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $this->get_fathul_bari_volume_url( $volume ) ); ?>"><?php esc_html_e( 'খণ্ডে ফিরুন', 'islam' ); ?></a>
				<?php if ( $sequence < $meta['last_sequence'] ) : ?>
					<a href="<?php echo esc_url( $this->get_fathul_bari_page_url_from_sequence( $volume, $sequence + 1 ) ); ?>"><?php esc_html_e( 'পরের পৃষ্ঠা', 'islam' ); ?></a>
				<?php endif; ?>
			</nav>
		</article>
		<?php
	}


	private function render_fatwa_index() {
		$books = $this->get_fatwa_books();
		?>
		<article class="ss-islam-shell ss-fatwa">
			<?php $this->render_breadcrumbs( array( array( 'label' => 'ফতোয়া', 'url' => $this->get_fatwa_route_base() ) ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker">Fatwa</p>
				<h1><?php esc_html_e( 'ফতোয়া', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'গুরুত্বপূর্ণ ফতোয়া সংকলনগুলো খণ্ড ও পৃষ্ঠা অনুযায়ী পড়ুন।', 'islam' ); ?></p>
			</header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'fatwa' ) ); ?>
			<div class="ss-islam-grid">
				<?php foreach ( $books as $slug => $book ) : ?>
					<a class="ss-islam-card" href="<?php echo esc_url( $this->get_fatwa_book_url( $slug ) ); ?>">
						<strong><?php echo esc_html( $this->value( $book, 'title_bn', 'ফতোয়া' ) ); ?></strong>
						<span><?php echo esc_html( $this->value( $book, 'description_bn', '' ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_fatwa_book() {
		$slug    = $this->get_fatwa_book_slug();
		$book    = $this->get_fatwa_book( $slug );
		$volumes = $this->get_fatwa_book_volumes( $slug );

		if ( empty( $book ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_book_unavailable', 'এই ফতোয়া গ্রন্থটি এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}
		?>
		<article class="ss-islam-shell ss-fatwa">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফতোয়া', 'url' => $this->get_fatwa_route_base() ),
					array( 'label' => $this->value( $book, 'short_title_bn', $this->value( $book, 'title_bn', 'গ্রন্থ' ) ), 'url' => $this->get_fatwa_route_base() . $slug . '/' ),
				)
			);
			?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $book, 'title_en', 'Fatwa' ) ); ?></p>
				<h1><?php echo esc_html( $this->value( $book, 'title_bn', 'ফতোয়া' ) ); ?></h1>
				<p><?php echo esc_html( $this->value( $book, 'description_bn', '' ) ); ?></p>
			</header>
			<?php $this->render_intro_panel( $this->get_fatwa_book_intro( $slug ) ); ?>
			<div class="ss-islam-grid">
					<?php foreach ( $volumes as $volume => $meta ) : ?>
							<a class="ss-islam-card" href="<?php echo esc_url( $this->get_fatwa_volume_url( $slug, $volume ) ); ?>">
								<strong><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?><?php echo ! empty( $meta['short_title_bn'] ) ? esc_html( ': ' . $meta['short_title_bn'] ) : ''; ?></strong>
								<?php if ( ! empty( $meta['title_bn'] ) ) : ?>
									<em class="ss-volume-topic"><?php echo esc_html( $meta['title_bn'] ); ?></em>
								<?php endif; ?>
								<?php if ( ! empty( $meta['topic_range_bn'] ) ) : ?>
									<span><?php echo esc_html( $meta['topic_range_bn'] ); ?></span>
								<?php endif; ?>
								<span><?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $meta['first_printed_page'] ) ); ?>-<?php echo esc_html( $this->bn_number( $meta['last_printed_page'] ) ); ?></span>
							</a>
					<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_fatwa_volume() {
		$slug   = $this->get_fatwa_book_slug();
		$book   = $this->get_fatwa_book( $slug );
		$volume = $this->get_fatwa_volume();
		$meta   = $this->get_fatwa_volume_meta( $slug, $volume );

		if ( empty( $book ) || empty( $meta ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_volume_unavailable', 'এই ফতোয়া খণ্ডটি এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}
		?>
		<article class="ss-islam-shell ss-fatwa">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফতোয়া', 'url' => $this->get_fatwa_route_base() ),
					array( 'label' => $this->value( $book, 'short_title_bn', $this->value( $book, 'title_bn', 'গ্রন্থ' ) ), 'url' => $this->get_fatwa_route_base() . $slug . '/' ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fatwa_volume_url( $slug, $volume ) ),
				)
			);
			?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $book, 'title_en', 'Fatwa' ) ); ?></p>
						<h1><?php echo esc_html( $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $volume ) ); ?><?php echo ! empty( $meta['short_title_bn'] ) ? esc_html( ' - ' . $meta['short_title_bn'] ) : ''; ?></h1>
							<p>
								<?php if ( ! empty( $meta['title_bn'] ) ) : ?>
									<?php echo esc_html( $meta['title_bn'] ); ?> ·
								<?php endif; ?>
								<?php if ( ! empty( $meta['topic_range_bn'] ) ) : ?>
									<?php echo esc_html( $meta['topic_range_bn'] ); ?> ·
								<?php endif; ?>
								<?php esc_html_e( 'পৃষ্ঠা তালিকা থেকে আরবি মূল ও বাংলা অনুবাদ একসাথে পড়ুন।', 'islam' ); ?>
						</p>
					</header>
				<?php $this->render_intro_panel( $this->get_fatwa_volume_intro( $slug, $volume ) ); ?>
				<details class="ss-islam-collapsible ss-reference-list">
					<summary>
						<span><strong><?php esc_html_e( 'পৃষ্ঠা রেঞ্জ তালিকা', 'islam' ); ?></strong><small><?php esc_html_e( 'প্রয়োজন হলে খুলে নির্দিষ্ট পৃষ্ঠা রেঞ্জে যান।', 'islam' ); ?></small></span>
						<em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em>
					</summary>
					<div class="ss-fathul-page-grid ss-fatwa-page-grid">
					<?php foreach ( $this->get_printed_page_ranges( $meta['first_printed_page'], $meta['last_printed_page'] ) as $range ) : ?>
						<a href="<?php echo esc_url( $this->get_fatwa_range_url( $slug, $volume, $range['start'], $range['end'] ) ); ?>">
							<span><?php echo esc_html( $this->bn_number( $range['start'] ) ); ?>-<?php echo esc_html( $this->bn_number( $range['end'] ) ); ?></span>
						</a>
					<?php endforeach; ?>
					</div>
				</details>
		</article>
		<?php
	}


	private function render_fatwa_range() {
		$slug   = $this->get_fatwa_book_slug();
		$book   = $this->get_fatwa_book( $slug );
		$volume = $this->get_fatwa_volume();
		$meta   = $this->get_fatwa_volume_meta( $slug, $volume );
		$range  = $this->get_requested_printed_page_range( $this->value( $meta, 'first_printed_page', 0 ), $this->value( $meta, 'last_printed_page', 0 ) );

		if ( empty( $book ) || empty( $meta ) || empty( $range ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_range_unavailable', 'এই ফতোয়া পৃষ্ঠা-রেঞ্জ এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}

		$pages = array();
		for ( $page_number = $range['start']; $page_number <= $range['end']; $page_number++ ) {
			$arabic = $this->get_fatwa_rows( $slug, $volume, $page_number, 'ar' );
			$bangla = $this->get_fatwa_rows( $slug, $volume, $page_number, 'bn' );
			if ( ! empty( $arabic ) || ! empty( $bangla ) ) {
				$pages[] = array(
					'printed_page' => $page_number,
					'arabic'       => $arabic,
					'bangla'       => $bangla,
				);
			}
		}

		if ( empty( $pages ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_range_missing', 'এই ফতোয়া পৃষ্ঠাগুলো পাওয়া যায়নি।' ) );
			return;
		}

		$range_title = $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $volume ) . ' পৃষ্ঠা ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] );
		$bangla_text = array();
		$copy_items  = array();

		foreach ( $pages as $page ) {
			$page_label = 'পৃষ্ঠা ' . $this->bn_number( $page['printed_page'] );
			$page_bn    = array();
			foreach ( $page['bangla'] as $row ) {
				$page_bn[] = $this->reference_row_content( $row, true );
			}
			$bangla_text[] = $this->copy_join( array( $page_label, implode( "\n\n", $page_bn ) ) );
			$copy_items[]  = array(
				'key'   => 'page_' . absint( $page['printed_page'] ),
				'label' => $page_label,
				'text'  => $this->copy_join( array( $range_title, $page_label, 'বাংলা অনুবাদ', implode( "\n\n", $page_bn ), 'লিংক: ' . $this->current_virtual_url() . '#page-' . absint( $page['printed_page'] ) ) ),
			);
		}

		$copy_items = array_merge(
			array(
				array( 'key' => 'bangla', 'label' => 'শুধু বাংলা', 'text' => $this->copy_join( array( $range_title, 'বাংলা অনুবাদ', implode( "\n\n", $bangla_text ), 'লিংক: ' . $this->current_virtual_url() ) ) ),
			),
			$copy_items
		);
		?>
		<article class="ss-islam-shell ss-fatwa ss-fatwa-range" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফতোয়া', 'url' => $this->get_fatwa_route_base() ),
					array( 'label' => $this->value( $book, 'short_title_bn', $this->value( $book, 'title_bn', 'গ্রন্থ' ) ), 'url' => $this->get_fatwa_route_base() . $slug . '/' ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fatwa_volume_url( $slug, $volume ) ),
					'পৃষ্ঠা ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ),
				)
			);
			?>
			<header class="ss-islam-single-head">
				<div>
					<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $book, 'title_en', 'Fatwa' ) ); ?><?php echo ! empty( $meta['short_title_bn'] ) ? ' · ' . esc_html( $meta['short_title_bn'] ) : ''; ?></p>
					<h1><?php echo esc_html( $this->value( $book, 'short_title_bn', 'ফতোয়া' ) ); ?>: <?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $range['start'] ) ); ?>-<?php echo esc_html( $this->bn_number( $range['end'] ) ); ?></h1>
					<p><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></p>
				</div>
				<span class="ss-islam-id"><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $range_title, $copy_items ); ?>
			<?php foreach ( $pages as $page ) : ?>
				<section class="ss-reference-page" id="page-<?php echo esc_attr( absint( $page['printed_page'] ) ); ?>">
					<header class="ss-reference-page-head">
						<h2><?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $page['printed_page'] ) ); ?></h2>
						<?php $this->render_inline_copy_button( 'page_' . absint( $page['printed_page'] ) ); ?>
					</header>
					<?php if ( ! empty( $page['arabic'] ) ) : ?>
						<section class="ss-islam-panel ss-fathul-arabic ss-fatwa-arabic" dir="rtl" lang="ar">
							<h3><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h3>
							<?php foreach ( $page['arabic'] as $row ) : ?>
								<div class="ss-fatwa-record"><?php $this->render_rich_paragraphs( $this->reference_row_content( $row ) ); ?></div>
							<?php endforeach; ?>
						</section>
					<?php endif; ?>
					<?php if ( ! empty( $page['bangla'] ) ) : ?>
						<section class="ss-islam-panel ss-fathul-bangla ss-fatwa-bangla">
							<h3><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h3>
							<?php foreach ( $page['bangla'] as $row ) : ?>
								<div class="ss-fatwa-record">
									<?php $this->render_rich_paragraphs( $this->reference_row_content( $row, true ) ); ?>
									<?php $this->render_compact_footnotes( $this->value( $row, 'footnotes', array() ) ); ?>
								</div>
							<?php endforeach; ?>
						</section>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
			<?php $this->render_range_navigation( wp_parse_url( $this->get_fatwa_volume_url( $slug, $volume ), PHP_URL_PATH ), $meta['first_printed_page'], $meta['last_printed_page'], $range ); ?>
		</article>
		<?php
	}


	private function render_fatwa_page() {
		$slug   = $this->get_fatwa_book_slug();
		$book   = $this->get_fatwa_book( $slug );
		$volume = $this->get_fatwa_volume();
		$page   = $this->get_fatwa_page();
		$meta   = $this->get_fatwa_volume_meta( $slug, $volume );

		if ( empty( $book ) || empty( $meta ) || ! $this->is_fatwa_page_available( $slug, $volume, $page ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_page_unavailable', 'এই ফতোয়া পৃষ্ঠাটি এখনো প্রকাশ করা হয়নি।' ) );
			return;
		}

		$arabic = $this->get_fatwa_rows( $slug, $volume, $page, 'ar' );
		$bangla = $this->get_fatwa_rows( $slug, $volume, $page, 'bn' );
		if ( empty( $arabic ) && empty( $bangla ) ) {
			$this->render_not_found( new WP_Error( 'fatwa_page_missing', 'এই ফতোয়া পৃষ্ঠা পাওয়া যায়নি।' ) );
			return;
		}
		$page_title  = $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $volume ) . ' পৃষ্ঠা ' . $this->bn_number( $page );
		$bangla_text = array();
		foreach ( $bangla as $row ) {
			$bangla_text[] = $this->reference_row_content( $row, true );
		}
		$copy_items = array(
			array( 'key' => 'bangla', 'label' => 'শুধু বাংলা', 'text' => $this->copy_join( array( $page_title, 'বাংলা অনুবাদ', implode( "\n\n", $bangla_text ), 'লিংক: ' . $this->current_virtual_url() ) ) ),
		);
		?>
		<article class="ss-islam-shell ss-fatwa ss-fatwa-single" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'ফতোয়া', 'url' => $this->get_fatwa_route_base() ),
					array( 'label' => $this->value( $book, 'short_title_bn', $this->value( $book, 'title_bn', 'গ্রন্থ' ) ), 'url' => $this->get_fatwa_route_base() . $slug . '/' ),
					array( 'label' => 'খণ্ড ' . $this->bn_number( $volume ), 'url' => $this->get_fatwa_volume_url( $slug, $volume ) ),
					'পৃষ্ঠা ' . $this->bn_number( $page ),
				)
			);
			?>
			<header class="ss-islam-single-head">
				<div>
					<p class="ss-islam-kicker"><?php echo esc_html( $this->value( $book, 'title_en', 'Fatwa' ) ); ?></p>
					<h1><?php echo esc_html( $this->value( $book, 'short_title_bn', 'ফতোয়া' ) ); ?>: <?php esc_html_e( 'পৃষ্ঠা', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $page ) ); ?></h1>
					<p><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></p>
				</div>
				<span class="ss-islam-id"><?php echo esc_html( 'খণ্ড ' . $this->bn_number( $volume ) ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $page_title, $copy_items ); ?>

			<?php if ( ! empty( $arabic ) ) : ?>
				<section class="ss-islam-panel ss-fathul-arabic ss-fatwa-arabic" dir="rtl" lang="ar">
					<h2><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h2>
						<?php foreach ( $arabic as $row ) : ?>
							<div class="ss-fatwa-record">
								<?php $this->render_rich_paragraphs( $this->reference_row_content( $row ) ); ?>
							</div>
						<?php endforeach; ?>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $bangla ) ) : ?>
				<section class="ss-islam-panel ss-fathul-bangla ss-fatwa-bangla">
					<h2><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h2>
						<?php foreach ( $bangla as $row ) : ?>
							<div class="ss-fatwa-record">
								<?php $this->render_rich_paragraphs( $this->reference_row_content( $row, true ) ); ?>
								<?php $this->render_compact_footnotes( $this->value( $row, 'footnotes', array() ) ); ?>
							</div>
						<?php endforeach; ?>
				</section>
			<?php endif; ?>

			<nav class="ss-islam-next-prev" aria-label="<?php esc_attr_e( 'Fatwa navigation', 'islam' ); ?>">
				<?php if ( $page > $meta['first_printed_page'] ) : ?>
					<a href="<?php echo esc_url( $this->get_fatwa_page_url( $slug, $volume, $page - 1 ) ); ?>"><?php esc_html_e( 'আগের পৃষ্ঠা', 'islam' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( $this->get_fatwa_volume_url( $slug, $volume ) ); ?>"><?php esc_html_e( 'খণ্ডে ফিরুন', 'islam' ); ?></a>
				<?php if ( $page < $meta['last_printed_page'] ) : ?>
					<a href="<?php echo esc_url( $this->get_fatwa_page_url( $slug, $volume, $page + 1 ) ); ?>"><?php esc_html_e( 'পরের পৃষ্ঠা', 'islam' ); ?></a>
				<?php endif; ?>
			</nav>
		</article>
		<?php
	}


	private function render_hadith() {
		$view = $this->get_view();
		if ( 'hadith_single' === $view ) {
			$this->render_hadith_single();
		} elseif ( 'hadith_chapter' === $view ) {
			$this->render_hadith_chapter();
		} elseif ( 'hadith_collection' === $view ) {
			$this->render_hadith_collection();
		} else {
			$this->render_hadith_index();
		}
	}


	private function render_hadith_index() {
		$collections = $this->get_current_data();
		$collections = is_wp_error( $collections ) ? array() : $this->sort_hadith_collections( (array) $collections );
		?>
		<article class="ss-islam-shell">
			<?php $this->render_breadcrumbs( array( 'হাদিস' ) ); ?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker">Hadith</p><h1><?php esc_html_e( 'হাদিস', 'islam' ); ?></h1><p><?php esc_html_e( 'গ্রন্থ, অধ্যায় এবং হাদিস নম্বর অনুযায়ী পড়ুন।', 'islam' ); ?></p></header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'hadith' ) ); ?>
				<div class="ss-islam-grid">
					<?php foreach ( $collections as $collection ) : ?>
						<?php
						$collection_slug = sanitize_key( $this->value( $collection, 'slug', '' ) );
						$collection_path = $this->hadith_url( $this->value( $collection, 'url', '' ) );
						$collection_path = $this->normalize_virtual_url( $collection_path, $collection_slug ? $this->get_hadith_route_base() . $collection_slug . '/' : '' );
						if ( '' === $collection_path ) {
							continue;
						}
						?>
						<a class="ss-islam-card" href="<?php echo esc_url( $this->get_root_home_url( $collection_path ) ); ?>">
						<strong><?php echo esc_html( $this->hadith_collection_display_name( $this->value( $collection, 'name_bn', '' ) ) ); ?></strong>
						<span><?php echo esc_html( number_format_i18n( (int) $this->value( $collection, 'hadith_count', 0 ) ) ); ?> হাদিস · <?php echo esc_html( number_format_i18n( (int) $this->value( $collection, 'chapter_count', 0 ) ) ); ?> অধ্যায়</span>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_hadith_collection() {
		$data     = $this->get_current_data();
		$chapters = isset( $data['chapters'] ) && is_array( $data['chapters'] ) ? $data['chapters'] : array();
		$collection_name = $this->hadith_collection_display_name( $this->value( $data, 'name_bn', 'গ্রন্থ' ) );
		?>
		<article class="ss-islam-shell">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'হাদিস', 'url' => $this->get_hadith_route_base() ),
					array( 'label' => $collection_name, 'url' => $this->get_hadith_route_base() . $this->get_collection_slug() . '/' ),
				)
			);
			?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker"><?php echo esc_html( $this->value( $data, 'name_en', '' ) ); ?></p><h1><?php echo esc_html( $collection_name ); ?></h1></header>
			<?php $this->render_intro_panel( $this->get_hadith_collection_intro( $this->get_collection_slug(), $data ) ); ?>
			<?php if ( count( $chapters ) > 100 ) : ?>
				<details class="ss-islam-collapsible ss-reference-list ss-hadith-chapter-list">
					<summary>
						<span><strong><?php esc_html_e( 'পরিচ্ছেদসমূহ', 'islam' ); ?></strong><small><?php esc_html_e( 'তালিকাটি খুলে নির্দিষ্ট হাদিস-রেঞ্জে যান।', 'islam' ); ?></small></span>
						<em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em>
					</summary>
			<?php endif; ?>
					<div class="ss-islam-list">
						<?php foreach ( $chapters as $chapter ) : ?>
							<a class="ss-islam-row" href="<?php echo esc_url( $this->get_hadith_chapter_url( $this->get_collection_slug(), $this->value( $chapter, 'chapter_number', 0 ), $this->value( $chapter, 'hadith_range', '' ) ) ); ?>">
								<span class="ss-islam-number"><?php echo esc_html( number_format_i18n( (int) $this->value( $chapter, 'chapter_number', 0 ) ) ); ?></span>
								<span><strong><?php echo esc_html( $this->value( $chapter, 'title_bn', '' ) ); ?></strong><small><?php echo esc_html( $this->value( $chapter, 'hadith_range', '' ) ); ?></small></span>
							</a>
						<?php endforeach; ?>
					</div>
			<?php if ( count( $chapters ) > 100 ) : ?>
				</details>
			<?php endif; ?>
		</article>
		<?php
	}


	private function render_hadith_chapter() {
		$data  = $this->get_current_data();
		$items = isset( $data['hadith'] ) && is_array( $data['hadith'] ) ? $data['hadith'] : array();
		$range = $this->get_current_hadith_chapter_range();
		if ( ! empty( $range ) ) {
			$items = array_values(
				array_filter(
					$items,
					function ( $item ) use ( $range ) {
						$number = absint( $this->value( $item, 'hadith_number', 0 ) );
						return $number >= $range['start'] && $number <= $range['end'];
					}
				)
			);
		} else {
			$items = array_slice( $items, 0, $this->get_chapter_limit() );
		}
		$items = array_map(
			function ( $item ) {
				return $this->get_hadith_item_full_data( $item );
			},
			$items
		);
		$collection_name = $this->hadith_collection_display_name( $this->value( $data, 'collection_name_bn', '' ) );
		$chapter_title   = $this->value( $data, 'title_bn', '' );
		$range_label     = ! empty( $range ) ? $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) : '';
		$copy_items      = array();
		foreach ( $items as $item ) {
			$hadith_number = (int) $this->value( $item, 'hadith_number', 0 );
			$bangla_text   = $this->value( $item, 'text_bn', $this->value( $item, 'excerpt_bn', '' ) );
			if ( ! $hadith_number || ! $bangla_text ) {
				continue;
			}
			$grade_label  = $this->hadith_grade_label( $this->value( $item, 'grade_bn', '' ) );
			$copy_items[] = array(
				'key'   => 'hadith_bn_' . $hadith_number,
				'label' => 'হাদিস ' . $this->bn_number( $hadith_number ),
				'text'  => $this->copy_join(
					array(
						$collection_name . ': হাদিস ' . $this->bn_number( $hadith_number ),
						$chapter_title ? 'অধ্যায়: ' . $chapter_title : '',
						'বাংলা অনুবাদ',
						$bangla_text,
						$grade_label ? 'হাদিসের মানঃ ' . $grade_label : '',
						$this->value( $item, 'narrator_bn', '' ) ? 'বর্ণনাকারীঃ ' . $this->value( $item, 'narrator_bn', '' ) : '',
						'লিংক: ' . $this->current_virtual_url() . '#' . $hadith_number,
					)
				),
			);
		}
		?>
		<article class="ss-islam-shell ss-hadith-chapter">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'হাদিস', 'url' => $this->get_hadith_route_base() ),
					array( 'label' => $collection_name, 'url' => $this->get_hadith_route_base() . $this->get_collection_slug() . '/' ),
					$chapter_title,
				)
			);
			?>
			<header class="ss-islam-hero"><p class="ss-islam-kicker"><?php echo esc_html( $collection_name ); ?></p><h1><?php echo esc_html( $chapter_title ); ?><?php echo $range_label ? esc_html( ': হাদিস ' . $range_label ) : ''; ?></h1><p><?php esc_html_e( 'এই অধ্যায়ের হাদিসগুলো একই পাতায় পড়ুন। নির্দিষ্ট হাদিসে যেতে তার নম্বর বা anchor ব্যবহার করুন।', 'islam' ); ?></p></header>
			<?php $this->render_copy_payload( $copy_items ); ?>
			<?php $this->render_hadith_chapter_toc( $items ); ?>
			<div class="ss-hadith-chapter-stack">
				<?php foreach ( $items as $item ) : ?>
					<?php
					$hadith_number = (int) $this->value( $item, 'hadith_number', 0 );
					$grade_label   = $this->hadith_grade_label( $this->value( $item, 'grade_bn', '' ) );
					$arabic_text   = $this->value( $item, 'text_ar', '' );
					$bangla_text   = $this->value( $item, 'text_bn', $this->value( $item, 'excerpt_bn', '' ) );
					?>
					<section class="ss-hadith-chapter-item" id="<?php echo esc_attr( $hadith_number ); ?>">
						<header>
							<a class="ss-hadith-number-link" href="#<?php echo esc_attr( $hadith_number ); ?>"><?php esc_html_e( 'হাদিস', 'islam' ); ?> <?php echo esc_html( $this->bn_number( $hadith_number ) ); ?></a>
							<?php if ( $grade_label ) : ?><span class="ss-hadith-grade-mini"><?php echo esc_html( $grade_label ); ?></span><?php endif; ?>
						</header>
						<?php if ( $arabic_text ) : ?>
							<div class="ss-hadith-chapter-ar" dir="rtl" lang="ar">
								<h3><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h3>
								<?php $this->render_plain_paragraphs( $arabic_text ); ?>
							</div>
						<?php endif; ?>
						<?php if ( $bangla_text ) : ?>
							<div class="ss-hadith-chapter-bn">
								<div class="ss-translation-head">
									<h3><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h3>
									<?php $this->render_inline_copy_button( 'hadith_bn_' . $hadith_number, __( 'বাংলা কপি', 'islam' ) ); ?>
								</div>
								<?php $this->render_plain_paragraphs( $bangla_text ); ?>
							</div>
						<?php endif; ?>
						<?php if ( $this->value( $item, 'narrator_bn', '' ) ) : ?>
							<p class="ss-hadith-narrator"><?php esc_html_e( 'বর্ণনাকারীঃ', 'islam' ); ?> <?php echo esc_html( $this->value( $item, 'narrator_bn', '' ) ); ?></p>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function render_hadith_chapter_toc( $items ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			return;
		}
		?>
		<details class="ss-islam-collapsible ss-hadith-toc" aria-label="<?php esc_attr_e( 'Hadith table of contents', 'islam' ); ?>">
			<summary>
				<span><strong><?php esc_html_e( 'এই পাতার হাদিসসমূহ', 'islam' ); ?></strong><small><?php esc_html_e( 'নির্দিষ্ট হাদিসে যেতে তালিকাটি খুলুন।', 'islam' ); ?></small></span>
				<em><span class="ss-collapsible-show"><?php esc_html_e( 'শো', 'islam' ); ?></span><span class="ss-collapsible-hide"><?php esc_html_e( 'হাইড', 'islam' ); ?></span></em>
			</summary>
			<div class="ss-hadith-toc-grid">
				<?php foreach ( $items as $item ) : ?>
					<?php $number = absint( $this->value( $item, 'hadith_number', 0 ) ); ?>
					<?php if ( $number ) : ?>
						<a href="#<?php echo esc_attr( $number ); ?>"><?php echo esc_html( $this->bn_number( $number ) ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</details>
		<?php
	}


	private function render_hadith_single() {
		$data            = $this->get_current_data();
		$number          = (int) $this->value( $data, 'hadith_number', 0 );
		$collection_name = $this->hadith_collection_display_name( $this->value( $data, 'collection_name_bn', 'হাদিস' ) );
		$chapter_number  = $this->value( $data, 'chapter_number', '' );
		$chapter_title   = $this->value( $data, 'chapter_title_bn', '' );
		$chapter_label   = $this->is_valid_hadith_chapter_number( $chapter_number ) ? number_format_i18n( absint( $chapter_number ) ) : '';
		if ( $chapter_title ) {
			$chapter_label .= $chapter_label ? '। ' . $chapter_title : $chapter_title;
		}
		$grade_raw   = $this->value( $data, 'grade_bn', '' );
		$grade_label = $this->hadith_grade_label( $grade_raw );
		$grade_color = sanitize_hex_color( $this->value( $data, 'grade_color', '' ) );
		$grade_color = $grade_color ? $grade_color : '#207daf';
		$hadith_title = $collection_name . ': হাদিস ' . number_format_i18n( $number );
		$copy_items   = array(
			array( 'key' => 'bangla', 'label' => 'শুধু বাংলা', 'text' => $this->copy_join( array( $hadith_title, 'বাংলা অনুবাদ', $this->value( $data, 'text_bn', '' ), $grade_label ? 'হাদিসের মানঃ ' . $grade_label : '', $this->value( $data, 'narrator_bn', '' ) ? 'বর্ণনাকারীঃ ' . $this->value( $data, 'narrator_bn', '' ) : '', 'লিংক: ' . $this->current_virtual_url() ) ) ),
		);
		?>
		<article class="ss-islam-shell ss-hadith-single" itemscope itemtype="https://schema.org/CreativeWork">
			<?php
			$this->render_breadcrumbs(
				array(
					array( 'label' => 'হাদিস', 'url' => $this->get_hadith_route_base() ),
					array( 'label' => $collection_name, 'url' => $this->get_hadith_route_base() . $this->get_collection_slug() . '/' ),
					'হাদিস ' . number_format_i18n( $number ),
				)
			);
			?>
			<header class="ss-islam-single-head">
				<div><p class="ss-islam-kicker"><?php echo esc_html( $this->value( $data, 'collection_name_en', '' ) ); ?></p><h1><?php echo esc_html( $collection_name ); ?></h1><p><?php esc_html_e( 'আন্তর্জাতিক হাদিস নম্বর', 'islam' ); ?> <?php echo esc_html( number_format_i18n( $number ) ); ?></p></div>
				<span class="ss-islam-id"><?php esc_html_e( 'হাদিস', 'islam' ); ?> <?php echo esc_html( number_format_i18n( $number ) ); ?></span>
			</header>
			<?php $this->render_share_copy_tools( $hadith_title, $copy_items ); ?>
			<div class="ss-hadith-meta">
				<div><span><?php esc_html_e( 'গ্রন্থ', 'islam' ); ?></span><strong><?php echo esc_html( $collection_name ); ?></strong></div>
				<?php if ( $chapter_label ) : ?><div><span><?php esc_html_e( 'অধ্যায়', 'islam' ); ?></span><strong><?php echo esc_html( $chapter_label ); ?></strong></div><?php endif; ?>
				<div><span><?php esc_html_e( 'আন্তর্জাতিক নম্বর', 'islam' ); ?></span><strong><?php echo esc_html( number_format_i18n( $number ) ); ?></strong></div>
			</div>
			<?php if ( $this->value( $data, 'text_ar', '' ) ) : ?><section class="ss-islam-panel ss-hadith-arabic" dir="rtl" lang="ar"><h2><?php esc_html_e( 'মূল আরবি', 'islam' ); ?></h2><?php $this->render_plain_paragraphs( $this->value( $data, 'text_ar', '' ) ); ?></section><?php endif; ?>
			<?php if ( $this->value( $data, 'text_bn', '' ) ) : ?><section class="ss-islam-panel ss-hadith-translation"><h2><?php esc_html_e( 'বাংলা অনুবাদ', 'islam' ); ?></h2><?php $this->render_plain_paragraphs( $this->value( $data, 'text_bn', '' ) ); ?></section><?php endif; ?>
			<?php if ( $grade_label || $this->value( $data, 'narrator_bn', '' ) ) : ?>
				<section class="ss-hadith-details" style="--ss-hadith-grade-color: <?php echo esc_attr( $grade_color ); ?>;">
					<?php if ( $grade_label ) : ?><p><strong><?php esc_html_e( 'হাদিসের মানঃ', 'islam' ); ?></strong> <span class="ss-hadith-grade"><?php echo esc_html( $grade_label ); ?></span></p><?php endif; ?>
					<?php if ( $this->value( $data, 'narrator_bn', '' ) ) : ?><p><strong><?php esc_html_e( 'বর্ণনাকারীঃ', 'islam' ); ?></strong> <?php echo esc_html( $this->value( $data, 'narrator_bn', '' ) ); ?></p><?php endif; ?>
				</section>
			<?php endif; ?>
		</article>
		<?php
	}


	private function get_current_data() {
		if ( null !== $this->current_data || null !== $this->current_error ) {
			return $this->current_data;
		}

		$view = $this->get_view();
		if ( 'quran_ayah' === $view && ! $this->is_valid_quran_ayah( $this->get_surah_number(), $this->get_ayah_number() ) ) {
			$this->current_data = new WP_Error( 'quran_ayah_not_found', __( 'এই সূরায় অনুরোধ করা আয়াতটি নেই।', 'islam' ) );
		} elseif ( 'hadith_index' === $view ) {
			$this->current_data = $this->get_hadith_collections();
		} elseif ( 'hadith_collection' === $view ) {
			$this->current_data = $this->get_hadith_collection_meta( $this->get_collection_slug() );
		} elseif ( 'hadith_chapter' === $view ) {
			$chapter_number = $this->get_chapter_number();
			if ( null === $chapter_number ) {
				$this->current_data = new WP_Error( 'hadith_chapter_not_found', 'এই হাদিস অধ্যায় পাওয়া যায়নি।' );
			} else {
				$this->current_data = $this->get_hadith_chapter_data( $this->get_collection_slug(), $chapter_number );
			}
		} elseif ( 'hadith_single' === $view ) {
			$this->current_data = $this->get_hadith_single_data( $this->get_collection_slug(), $this->get_hadith_number() );
		} elseif ( 'fathul_bari_volume' === $view && empty( $this->get_fathul_bari_volume_meta( $this->get_fathul_bari_volume() ) ) ) {
			$this->current_data = new WP_Error( 'fathul_bari_volume_unavailable', 'ফাতহুল বারীর এই খণ্ড এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fathul_bari_range' === $view && empty( $this->get_requested_printed_page_range_for_current_fathul_bari() ) ) {
			$this->current_data = new WP_Error( 'fathul_bari_range_unavailable', 'ফাতহুল বারীর এই পৃষ্ঠা-রেঞ্জ এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fathul_bari_page' === $view && ! $this->is_fathul_bari_sequence_available( $this->get_fathul_bari_volume(), $this->get_fathul_bari_requested_sequence() ) ) {
			$this->current_data = new WP_Error( 'fathul_bari_page_unavailable', 'ফাতহুল বারীর এই পৃষ্ঠাটি এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fatwa_book' === $view && empty( $this->get_fatwa_book( $this->get_fatwa_book_slug() ) ) ) {
			$this->current_data = new WP_Error( 'fatwa_book_unavailable', 'এই ফতোয়া গ্রন্থটি এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fatwa_volume' === $view && empty( $this->get_fatwa_volume_meta( $this->get_fatwa_book_slug(), $this->get_fatwa_volume() ) ) ) {
			$this->current_data = new WP_Error( 'fatwa_volume_unavailable', 'এই ফতোয়া খণ্ডটি এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fatwa_range' === $view && empty( $this->get_requested_printed_page_range_for_current_fatwa() ) ) {
			$this->current_data = new WP_Error( 'fatwa_range_unavailable', 'এই ফতোয়া পৃষ্ঠা-রেঞ্জ এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'fatwa_page' === $view && ! $this->is_fatwa_page_available( $this->get_fatwa_book_slug(), $this->get_fatwa_volume(), $this->get_fatwa_page() ) ) {
			$this->current_data = new WP_Error( 'fatwa_page_unavailable', 'এই ফতোয়া পৃষ্ঠাটি এখনো প্রকাশ করা হয়নি।' );
		} elseif ( 'qurtubi_range' === $view && empty( $this->get_tafsir_page_range() ) ) {
			$this->current_data = new WP_Error( 'qurtubi_range_unavailable', 'কুরতুবির এই পৃষ্ঠা-রেঞ্জ পাওয়া যায়নি।' );
		} elseif ( 'manthur_volume' === $view && empty( $this->get_manthur_volume_meta( $this->get_manthur_volume() ) ) ) {
			$this->current_data = new WP_Error( 'manthur_volume_unavailable', 'আদ-দুররুল মানসূরের এই খণ্ড পাওয়া যায়নি।' );
		} elseif ( 'manthur_range' === $view && empty( $this->get_manthur_page_range() ) ) {
			$this->current_data = new WP_Error( 'manthur_range_unavailable', 'আদ-দুররুল মানসূরের এই পৃষ্ঠা-রেঞ্জ পাওয়া যায়নি।' );
		} elseif ( 0 === strpos( $view, 'books_' ) ) {
			$this->current_data = $this->get_books_current_payload();
			} elseif ( 'source_tafsir_book' === $view && empty( $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) ) ) ) {
				$this->current_data = new WP_Error( 'tafsir_source_not_found', 'এই তাফসীরটি পাওয়া যায়নি।' );
			} elseif ( 'source_tafsir_surah' === $view && ( empty( $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) ) ) || ! absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) ) ) ) {
				$this->current_data = new WP_Error( 'tafsir_surah_not_found', 'এই সূরার তাফসীর পাওয়া যায়নি।' );
			} elseif ( in_array( $view, array( 'tafsir_index', 'source_tafsir_book', 'source_tafsir_surah', 'qurtubi_book', 'qurtubi_volume', 'manthur_book', 'manthur_volume' ), true ) ) {
			$this->current_data = array( 'ok' => true );
		} elseif ( 'generic_single' === $view ) {
			$module             = $this->get_requested_module();
			$slug               = $this->get_generic_slug();
			$this->current_data = $this->get_generic_single_data( $module, $slug, $this->find_generic_item( $module, $slug ) );
		} else {
			$this->current_data = array( 'ok' => true );
		}

		if ( is_wp_error( $this->current_data ) ) {
			$this->current_error = $this->current_data;
			$this->current_data  = null;
		}

		return $this->current_data;
	}


	private function get_current_error() {
		$this->get_current_data();
		return $this->current_error;
	}


	private function get_page_title() {
		$view = $this->get_view();
		if ( 'search' === $view ) {
			return 'ইসলাম সার্চ';
		}
		if ( 'books_index' === $view ) {
			return $this->get_books_title();
		}
		if ( 'books_author' === $view ) {
			$author = $this->find_book_author( $this->get_book_author_slug() );
			return is_array( $author ) ? $this->value( $author, 'name', $this->get_books_title() ) : $this->get_books_title();
		}
		if ( 'books_book' === $view || 'books_chapter' === $view ) {
			$data = $this->get_current_data();
			if ( is_array( $data ) && ! empty( $data['book'] ) ) {
				if ( 'books_chapter' === $view && ! empty( $data['chapter'] ) ) {
					return $this->chapter_title( $data['chapter'], 1 ) . ' - ' . $this->book_title( $data['book'], $this->value( $data, 'manifest', array() ) );
				}
				return $this->book_title( $data['book'], $this->value( $data, 'manifest', array() ) );
			}
			return $this->get_books_title();
		}
		if ( 'quran_ayah' === $view ) {
			return 'কোরআন ' . $this->get_surah_number() . ':' . $this->get_ayah_number();
		}
		if ( 'quran_surah' === $view ) {
			$chapter = $this->get_quran_chapter( $this->get_surah_number() );
			return $this->surah_name_bn( $this->get_surah_number(), $this->value( $chapter, 'name_simple', 'কোরআন' ) );
		}
		if ( 'quran_index' === $view ) {
			return 'কোরআন';
		}
		if ( 'fathul_bari_index' === $view ) {
			return 'ফাতহুল বারী বাংলা - সহীহ বুখারীর ব্যাখ্যা';
		}
			if ( 'fathul_bari_volume' === $view ) {
				$meta  = $this->get_fathul_bari_volume_meta( $this->get_fathul_bari_volume() );
				$title = $this->value( $meta, 'short_title_bn', '' );
				return 'ফাতহুল বারী বাংলা: খণ্ড ' . $this->bn_number( $this->get_fathul_bari_volume() ) . ( $title ? ' - ' . $title : '' );
			}
		if ( 'fathul_bari_range' === $view ) {
			$range = $this->get_requested_printed_page_range_for_current_fathul_bari();
			return 'ফাতহুল বারী বাংলা: খণ্ড ' . $this->bn_number( $this->get_fathul_bari_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) );
		}
		if ( 'fathul_bari_page' === $view ) {
			$sequence     = $this->get_fathul_bari_requested_sequence();
			$row          = $this->get_fathul_bari_row( $this->get_fathul_bari_volume(), $sequence, 'bn' );
			$row          = is_array( $row ) ? $row : $this->get_fathul_bari_row( $this->get_fathul_bari_volume(), $sequence, 'ar' );
			$printed_page = is_array( $row ) ? absint( $this->value( $row, 'printed_page', 0 ) ) : $this->get_fathul_bari_printed_page_for_sequence( $this->get_fathul_bari_volume(), $sequence );
			return 'ফাতহুল বারী বাংলা: খণ্ড ' . $this->bn_number( $this->get_fathul_bari_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $printed_page );
		}
		if ( 'fatwa_index' === $view ) {
			return 'ফতোয়া';
		}
		if ( 'fatwa_book' === $view ) {
			$book = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
			return is_array( $book ) ? $this->value( $book, 'title_bn', 'ফতোয়া' ) : 'ফতোয়া';
		}
			if ( 'fatwa_volume' === $view ) {
				$book  = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
				$meta  = $this->get_fatwa_volume_meta( $this->get_fatwa_book_slug(), $this->get_fatwa_volume() );
				$title = $this->value( $meta, 'title_bn', '' );
				return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ( $title ? ' - ' . $title : '' );
			}
		if ( 'fatwa_range' === $view ) {
			$book  = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
			$range = $this->get_requested_printed_page_range_for_current_fatwa();
			return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) );
		}
		if ( 'fatwa_page' === $view ) {
			$book = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
			return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ': খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $this->get_fatwa_page() );
		}
		if ( 'tafsir_index' === $view ) {
			return 'তাফসীর: কোরআনের ব্যাখ্যাগ্রন্থ ও অনুবাদ';
		}
		if ( 'source_tafsir_book' === $view ) {
			$source = $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
			return $this->value( $source, 'name_bn', 'তাফসীর' );
		}
		if ( 'source_tafsir_surah' === $view ) {
			$source = $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
			$chapter = $this->get_quran_chapter( absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) ) );
			return $this->value( $source, 'name_bn', 'তাফসীর' ) . ': ' . $this->surah_name_bn( absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) ), $this->value( $chapter, 'name_simple', 'সূরা' ) );
		}
		if ( 'qurtubi_book' === $view ) {
			return 'তাফসীর আল-কুরতুবী: আরবি মূল ও বাংলা ব্যাখ্যা';
		}
		if ( 'qurtubi_volume' === $view ) {
			$meta = $this->get_qurtubi_volume_meta( $this->get_qurtubi_volume() );
			return 'তাফসীর আল-কুরতুবী: খণ্ড ' . $this->bn_number( $this->get_qurtubi_volume() ) . ( empty( $meta['short_title_bn'] ) ? '' : ' - ' . $meta['short_title_bn'] );
		}
		if ( 'qurtubi_range' === $view ) {
			$range = $this->get_tafsir_page_range();
			$volume = absint( $this->value( $range, 'volume', 0 ) );
			return 'তাফসীর আল-কুরতুবী: ' . ( $volume ? 'খণ্ড ' . $this->bn_number( $volume ) . ' ' : '' ) . 'পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) );
		}
		if ( 'manthur_book' === $view ) {
			return 'তাফসীর আদ-দুররুল মানসূর: আরবি মূল ও বাংলা অনুবাদ';
		}
		if ( 'manthur_volume' === $view ) {
			$meta = $this->get_manthur_volume_meta( $this->get_manthur_volume() );
			return 'তাফসীর আদ-দুররুল মানসূর: খণ্ড ' . $this->bn_number( $this->get_manthur_volume() ) . ( empty( $meta['short_title_bn'] ) ? '' : ' - ' . $meta['short_title_bn'] );
		}
		if ( 'manthur_range' === $view ) {
			$range = $this->get_manthur_page_range();
			$volume = absint( $this->value( $range, 'volume', 0 ) );
			$start = $this->get_manthur_printed_page_for_source( $this->value( $range, 'start', 0 ) );
			$end = $this->get_manthur_printed_page_for_source( $this->value( $range, 'end', 0 ) );
			return 'তাফসীর আদ-দুররুল মানসূর: ' . ( $volume ? 'খণ্ড ' . $this->bn_number( $volume ) . ' ' : '' ) . 'পৃষ্ঠা ' . $this->bn_number( $start ) . '-' . $this->bn_number( $end );
		}
		if ( 'generic_index' === $view ) {
			$module = $this->get_requested_module();
			return $this->value( $this->get_module( $module ), 'title_bn', $this->module_label( $module ) );
		}
		if ( 'generic_single' === $view ) {
			$data = $this->get_current_data();
			return is_array( $data ) ? $this->generic_item_title( $data ) : $this->module_label( $this->get_requested_module() );
		}
		if ( 'hadith_chapter' === $view ) {
			$data  = $this->get_current_data();
			$range = $this->get_current_hadith_chapter_range();
			$title = is_array( $data ) ? $this->value( $data, 'title_bn', 'হাদিস অধ্যায়' ) : 'হাদিস অধ্যায়';
			return $title . ( empty( $range ) ? '' : ': হাদিস ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) );
		}
		if ( 0 === strpos( $view, 'hadith_' ) ) {
			$data = $this->get_current_data();
			return is_array( $data ) ? $this->hadith_collection_display_name( $this->value( $data, 'collection_name_bn', $this->value( $data, 'name_bn', 'হাদিস' ) ) ) : 'হাদিস';
		}
		return 'ইসলাম';
	}


	private function get_meta_description() {
		$description = $this->get_raw_meta_description();
		$template    = $this->get_seo_description_template();
		$output      = $this->apply_seo_template( $template, $this->get_page_title(), $description );

		return $this->limit_meta_description( $output ? $output : $description );
	}


	private function get_raw_meta_description() {
		if ( 'search' === $this->get_view() ) {
			return 'কোরআন, হাদিস, তাফসীর ও সীরাত সার্চ করুন।';
		}
		if ( 'books_index' === $this->get_view() ) {
			return $this->trim_words( $this->get_books_description(), 30 );
		}
		if ( 'books_author' === $this->get_view() ) {
			$author = $this->find_book_author( $this->get_book_author_slug() );
			return is_array( $author ) ? $this->trim_words( $this->value( $author, 'description', '' ), 30 ) : $this->trim_words( $this->get_books_description(), 30 );
		}
		if ( 'books_book' === $this->get_view() || 'books_chapter' === $this->get_view() ) {
			$data = $this->get_current_data();
			if ( is_array( $data ) && ! empty( $data['book'] ) ) {
				if ( 'books_chapter' === $this->get_view() && ! empty( $data['chapter'] ) ) {
					return $this->trim_words( $this->chapter_title( $data['chapter'], 1 ) . '। ' . $this->copy_clean_text( $this->value( $data['chapter'], 'content_html', '' ) ), 30 );
				}
				return $this->trim_words( $this->book_description( $data['book'], $this->value( $data, 'manifest', array() ) ), 30 );
			}
		}
		if ( 'index' === $this->get_view() ) {
			return $this->trim_words( $this->get_reference_intro( 'islam' ), 30 );
		}
		if ( 'quran_ayah' === $this->get_view() ) {
			return $this->trim_words( $this->get_preview_translation_text( $this->get_surah_number() . ':' . $this->get_ayah_number() ), 28 );
		}
		if ( 'fathul_bari_page' === $this->get_view() ) {
			$sequence = $this->get_fathul_bari_requested_sequence();
			$row      = $this->get_fathul_bari_row( $this->get_fathul_bari_volume(), $sequence, 'bn' );
			$row      = is_array( $row ) ? $row : $this->get_fathul_bari_row( $this->get_fathul_bari_volume(), $sequence, 'ar' );
			if ( is_array( $row ) ) {
				return 'ফাতহুল বারী বাংলা অনুবাদ ও আরবি মূল: ' . $this->trim_words( $this->value( $row, 'content_text', '' ), 26 );
			}
			return 'ফাতহুল বারী বাংলা অনুবাদসহ পড়ুন। সহীহ বুখারীর ব্যাখ্যা, আরবি মূল ও বাংলা অনুবাদ।';
		}
		if ( 'fathul_bari_range' === $this->get_view() ) {
			$range = $this->get_requested_printed_page_range_for_current_fathul_bari();
			return 'ফাতহুল বারী বাংলা অনুবাদ ও আরবি মূল: খণ্ড ' . $this->bn_number( $this->get_fathul_bari_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) ) . ' একসাথে পড়ুন।';
		}
			if ( 'fathul_bari_volume' === $this->get_view() ) {
				$meta = $this->get_fathul_bari_volume_meta( $this->get_fathul_bari_volume() );
				if ( ! empty( $meta['topic_range_bn'] ) ) {
					return 'ফাতহুল বারী বাংলা খণ্ড ' . $this->bn_number( $this->get_fathul_bari_volume() ) . ': ' . $this->trim_words( $meta['topic_range_bn'], 26 );
				}
			}
			if ( 'fathul_bari_index' === $this->get_view() ) {
				return 'ফাতহুল বারী বাংলা অনুবাদসহ পড়ুন। ইবনে হাজার আসকালানীর সহীহ বুখারীর ব্যাখ্যা, আরবি মূল ও বাংলা অনুবাদ।';
			}
		if ( 'fatwa_index' === $this->get_view() ) {
			return $this->trim_words( $this->get_reference_intro( 'fatwa' ), 30 );
		}
			if ( 'fatwa_volume' === $this->get_view() ) {
				$book = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
				$meta = $this->get_fatwa_volume_meta( $this->get_fatwa_book_slug(), $this->get_fatwa_volume() );
				if ( ! empty( $meta['title_bn'] ) ) {
					return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ' খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ': ' . $this->trim_words( $meta['title_bn'] . '। ' . $this->value( $meta, 'topic_range_bn', '' ), 30 );
				}
				return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ' খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ': আরবি মূল ও বাংলা অনুবাদ পৃষ্ঠা অনুযায়ী পড়ুন।';
			}
			if ( 'fatwa_book' === $this->get_view() ) {
				return $this->trim_words( $this->get_fatwa_book_intro( $this->get_fatwa_book_slug() ), 30 );
			}
		if ( 'fatwa_page' === $this->get_view() ) {
			$book = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
			$rows = $this->get_fatwa_rows( $this->get_fatwa_book_slug(), $this->get_fatwa_volume(), $this->get_fatwa_page(), 'bn' );
			if ( ! empty( $rows[0] ) ) {
				return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ' বাংলা অনুবাদ ও আরবি মূল: ' . $this->trim_words( $this->value( $rows[0], 'content_text', '' ), 26 );
			}
			return $this->trim_words( $this->get_fatwa_book_intro( $this->get_fatwa_book_slug() ), 30 );
		}
		if ( 'fatwa_range' === $this->get_view() ) {
			$book  = $this->get_fatwa_book( $this->get_fatwa_book_slug() );
			$range = $this->get_requested_printed_page_range_for_current_fatwa();
			return $this->value( $book, 'short_title_bn', 'ফতোয়া' ) . ' বাংলা অনুবাদ ও আরবি মূল: খণ্ড ' . $this->bn_number( $this->get_fatwa_volume() ) . ' পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) ) . ' একসাথে পড়ুন।';
		}
		if ( 'source_tafsir_book' === $this->get_view() ) {
			$source = $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
			return $this->trim_words( $this->value( $source, 'description', 'কোরআনের আয়াতভিত্তিক বাংলা তাফসীর সূরা অনুযায়ী পড়ুন।' ), 30 );
		}
		if ( 'source_tafsir_surah' === $this->get_view() ) {
			return 'কোরআনের সূরা ' . $this->bn_number( absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) ) ) . ' এর আয়াতভিত্তিক বাংলা তাফসীর।';
		}
		if ( 'tafsir_index' === $this->get_view() ) {
			return 'কোরআনের আয়াতভিত্তিক তাফসীর এবং তাফসীর আল-কুরতুবীর আরবি মূল ও বাংলা ব্যাখ্যা পড়ুন।';
		}
		if ( 'qurtubi_book' === $this->get_view() ) {
			return 'তাফসীর আল-কুরতুবী: কোরআনের ব্যাখ্যার গুরুত্বপূর্ণ গ্রন্থ। ৭,৪৭৪টি পৃষ্ঠা থেকে নির্বাচিত range একসাথে পড়ুন।';
		}
		if ( 'qurtubi_volume' === $this->get_view() ) {
			$meta = $this->get_qurtubi_volume_meta( $this->get_qurtubi_volume() );
			return $this->trim_words( 'তাফসীর আল-কুরতুবী খণ্ড ' . $this->bn_number( $this->get_qurtubi_volume() ) . ': ' . $this->value( $meta, 'title_bn', '' ) . '। ' . $this->value( $meta, 'topic_range_bn', 'আরবি মূল ও বাংলা তাফসীর পৃষ্ঠা রেঞ্জে পড়ুন।' ), 30 );
		}
		if ( 'qurtubi_range' === $this->get_view() ) {
			$range = $this->get_tafsir_page_range();
			$volume = absint( $this->value( $range, 'volume', 0 ) );
			return 'তাফসীর আল-কুরতুবীর আরবি মূল ও বাংলা ব্যাখ্যা: ' . ( $volume ? 'খণ্ড ' . $this->bn_number( $volume ) . ' ' : '' ) . 'পৃষ্ঠা ' . $this->bn_number( $this->value( $range, 'start', 0 ) ) . '-' . $this->bn_number( $this->value( $range, 'end', 0 ) ) . '।';
		}
		if ( 'manthur_book' === $this->get_view() ) {
			return 'তাফসীর আদ-দুররুল মানসূর: ইমাম সুয়ূতীর সংকলিত হাদীসভিত্তিক তাফসীরের আরবি মূল ও বাংলা অনুবাদ।';
		}
		if ( 'manthur_volume' === $this->get_view() ) {
			$meta = $this->get_manthur_volume_meta( $this->get_manthur_volume() );
			return $this->trim_words( 'তাফসীর আদ-দুররুল মানসূর খণ্ড ' . $this->bn_number( $this->get_manthur_volume() ) . ': ' . $this->value( $meta, 'title_bn', '' ) . '। ' . $this->value( $meta, 'topic_range_bn', 'আরবি মূল ও বাংলা অনুবাদ পৃষ্ঠা রেঞ্জে পড়ুন।' ), 30 );
		}
		if ( 'manthur_range' === $this->get_view() ) {
			$range = $this->get_manthur_page_range();
			$volume = absint( $this->value( $range, 'volume', 0 ) );
			$start = $this->get_manthur_printed_page_for_source( $this->value( $range, 'start', 0 ) );
			$end = $this->get_manthur_printed_page_for_source( $this->value( $range, 'end', 0 ) );
			return 'তাফসীর আদ-দুররুল মানসূরের আরবি মূল ও বাংলা অনুবাদ: ' . ( $volume ? 'খণ্ড ' . $this->bn_number( $volume ) . ' ' : '' ) . 'পৃষ্ঠা ' . $this->bn_number( $start ) . '-' . $this->bn_number( $end ) . '।';
		}
		if ( 'quran_index' === $this->get_view() ) {
			return $this->trim_words( $this->get_reference_intro( 'quran' ), 30 );
		}
		if ( 'hadith_index' === $this->get_view() ) {
			return $this->trim_words( $this->get_reference_intro( 'hadith' ), 30 );
		}
		if ( 'hadith_collection' === $this->get_view() ) {
			return $this->trim_words( $this->get_hadith_collection_intro( $this->get_collection_slug(), $this->get_current_data() ), 30 );
		}
		if ( 'hadith_chapter' === $this->get_view() ) {
			$data  = $this->get_current_data();
			$range = $this->get_current_hadith_chapter_range();
			$title = is_array( $data ) ? $this->value( $data, 'title_bn', 'হাদিস অধ্যায়' ) : 'হাদিস অধ্যায়';
			return $this->trim_words( $title . ( empty( $range ) ? '' : '। হাদিস ' . $this->bn_number( $range['start'] ) . '-' . $this->bn_number( $range['end'] ) ) . ' একই পাতায় আরবি, বাংলা অনুবাদ, হাদিসের মান ও বর্ণনাকারীসহ পড়ুন।', 30 );
		}
		if ( 'generic_single' === $this->get_view() ) {
			$data        = $this->get_current_data();
			$description = is_array( $data ) ? $this->generic_item_description( $data ) : '';
			return $this->trim_words( $description ? $description : $this->generic_item_content( $data ), 30 );
		}
		return $this->get_page_title() . ' - সংশয় ইসলাম রেফারেন্স লাইব্রেরি।';
	}


	private function get_canonical_url() {
		$view = $this->get_view();
		if ( 'search' === $view ) {
			return $this->get_root_home_url( '/islam/search/' );
		}
		if ( 'books_index' === $view ) {
			return $this->get_books_url();
		}
		if ( 'books_author' === $view ) {
			return $this->get_books_author_url( $this->get_book_author_slug() );
		}
		if ( 'books_book' === $view ) {
			return $this->get_book_url( $this->get_book_author_slug(), $this->get_book_slug() );
		}
		if ( 'books_chapter' === $view ) {
			return $this->get_book_chapter_url( $this->get_book_author_slug(), $this->get_book_slug(), $this->get_book_chapter_slug() );
		}
		if ( 'quran_ayah' === $view ) {
			return $this->get_root_home_url( $this->get_quran_route_base() . $this->get_surah_number() . '/' . $this->get_ayah_number() . '/' );
		}
		if ( 'quran_surah' === $view ) {
			return $this->get_root_home_url( $this->get_quran_route_base() . $this->get_surah_number() . '/' );
		}
		if ( 'quran_index' === $view ) {
			return $this->get_root_home_url( $this->get_quran_route_base() );
		}
		if ( 'hadith_index' === $view ) {
			return $this->get_root_home_url( $this->get_hadith_route_base() );
		}
		if ( 'hadith_collection' === $view ) {
			return $this->get_root_home_url( $this->get_hadith_route_base() . $this->get_collection_slug() . '/' );
		}
		if ( 'hadith_chapter' === $view ) {
			return $this->get_hadith_chapter_url( $this->get_collection_slug(), $this->get_chapter_number(), $this->get_current_hadith_chapter_range() );
		}
		if ( 'hadith_single' === $view ) {
			$data           = $this->get_current_data();
			$chapter_number = is_array( $data ) ? $this->value( $data, 'chapter_number', '' ) : '';
			if ( $this->is_valid_hadith_chapter_number( $chapter_number ) ) {
				$chapter = $this->get_hadith_chapter_data( $this->get_collection_slug(), absint( $chapter_number ) );
				return $this->get_hadith_chapter_url( $this->get_collection_slug(), $chapter_number, $this->get_hadith_chapter_range_from_data( $chapter ) );
			}

			return $this->get_root_home_url( $this->get_hadith_route_base() . $this->get_collection_slug() . '/' . $this->get_hadith_number() . '/' );
		}
		if ( 'fathul_bari_index' === $view ) {
			return $this->get_root_home_url( $this->get_fathul_bari_route_base() );
		}
		if ( 'fathul_bari_volume' === $view ) {
			return $this->get_fathul_bari_volume_url( $this->get_fathul_bari_volume() );
		}
		if ( 'fathul_bari_range' === $view ) {
			$range = $this->get_requested_printed_page_range_for_current_fathul_bari();
			return $this->get_fathul_bari_range_url( $this->get_fathul_bari_volume(), $this->value( $range, 'start', 0 ), $this->value( $range, 'end', 0 ) );
		}
		if ( 'fathul_bari_page' === $view ) {
			return $this->get_fathul_bari_range_url_from_sequence( $this->get_fathul_bari_volume(), $this->get_fathul_bari_requested_sequence() );
		}
		if ( 'fatwa_index' === $view ) {
			return $this->get_root_home_url( $this->get_fatwa_route_base() );
		}
		if ( 'fatwa_book' === $view ) {
			return $this->get_fatwa_book_url( $this->get_fatwa_book_slug() );
		}
		if ( 'fatwa_volume' === $view ) {
			return $this->get_fatwa_volume_url( $this->get_fatwa_book_slug(), $this->get_fatwa_volume() );
		}
		if ( 'fatwa_range' === $view ) {
			$range = $this->get_requested_printed_page_range_for_current_fatwa();
			return $this->get_fatwa_range_url( $this->get_fatwa_book_slug(), $this->get_fatwa_volume(), $this->value( $range, 'start', 0 ), $this->value( $range, 'end', 0 ) );
		}
		if ( 'fatwa_page' === $view ) {
			return $this->get_fatwa_range_url_for_page( $this->get_fatwa_book_slug(), $this->get_fatwa_volume(), $this->get_fatwa_page() );
		}
		if ( 'source_tafsir_book' === $view ) {
			return $this->get_dedicated_tafsir_book_url( get_query_var( 'shongshoy_islam_tafsir_slug' ) );
		}
		if ( 'source_tafsir_surah' === $view ) {
			return $this->get_dedicated_tafsir_surah_url( get_query_var( 'shongshoy_islam_tafsir_slug' ), absint( get_query_var( 'shongshoy_islam_tafsir_surah' ) ) );
		}
		if ( 'tafsir_index' === $view ) {
			return $this->get_root_home_url( $this->get_generic_route_base( 'tafsir' ) );
		}
		if ( 'qurtubi_book' === $view ) {
			return $this->get_qurtubi_book_url();
		}
		if ( 'qurtubi_volume' === $view ) {
			return $this->get_qurtubi_volume_url( $this->get_qurtubi_volume() );
		}
		if ( 'qurtubi_range' === $view ) {
			$range = $this->get_tafsir_page_range();
			return $this->get_qurtubi_range_url( $this->value( $range, 'start', 0 ), $this->value( $range, 'end', 0 ) );
		}
		if ( 'manthur_book' === $view ) {
			return $this->get_manthur_book_url();
		}
		if ( 'manthur_volume' === $view ) {
			return $this->get_manthur_volume_url( $this->get_manthur_volume() );
		}
		if ( 'manthur_range' === $view ) {
			$range = $this->get_manthur_page_range();
			return $this->get_manthur_range_url( $this->value( $range, 'volume', 0 ), $this->value( $range, 'start', 0 ), $this->value( $range, 'end', 0 ) );
		}
		if ( 'generic_index' === $view ) {
			return $this->get_root_home_url( $this->get_generic_route_base( $this->get_requested_module() ) );
		}
		if ( 'generic_single' === $view ) {
			return $this->get_root_home_url( $this->get_generic_route_base( $this->get_requested_module() ) . $this->get_generic_slug() . '/' );
		}
		return $this->get_root_home_url( '/islam/' );
	}


	private function get_schema() {
		$schema = array(
			'@context'    => 'https://schema.org',
			'@type'       => $this->is_single_reference_view() ? 'Article' : 'CollectionPage',
			'name'        => $this->get_page_title(),
			'description' => $this->get_meta_description(),
			'url'         => $this->get_canonical_url(),
			'inLanguage'  => 'bn-BD',
			'isPartOf'    => array(
				'@type' => 'WebSite',
				'name'  => $this->get_seo_title_suffix(),
				'url'   => $this->get_root_home_url( '/' ),
			),
			'breadcrumb'  => $this->get_breadcrumb_schema(),
		);

		$image = $this->get_virtual_page_image();
		if ( $image ) {
			$schema['image'] = $image;
		}

		if ( $this->is_single_reference_view() ) {
			$schema['headline'] = $this->get_page_title();
			$schema['mainEntityOfPage'] = $this->get_canonical_url();
		}

		if ( in_array( $this->get_view(), array( 'fathul_bari_index', 'fathul_bari_volume', 'fathul_bari_range', 'fathul_bari_page' ), true ) ) {
			$schema['about'] = array(
				'@type'            => 'Book',
				'name'             => 'ফাতহুল বারী',
				'alternateName'    => array( 'Fathul Bari', 'فتح الباري', 'ফাতহুল বারী বাংলা' ),
				'inLanguage'       => array( 'bn-BD', 'ar' ),
				'isBasedOn'        => 'Sahih al-Bukhari',
			);
		}

		if ( in_array( $this->get_view(), array( 'fatwa_index', 'fatwa_book', 'fatwa_volume', 'fatwa_range', 'fatwa_page' ), true ) ) {
			$schema['about'] = array(
				'@type'         => 'Book',
				'name'          => 'মাজমু আল-ফাতাওয়া',
				'alternateName' => array( 'Majmu al-Fatawa', 'مجموع الفتاوى', 'মাজমু-আল ফাতাওয়া লি-ইবনু তাইমিয়্যাহ' ),
				'author'        => array(
					'@type' => 'Person',
					'name'  => 'ইবনে তাইমিয়্যা',
				),
				'inLanguage'    => array( 'bn-BD', 'ar' ),
			);
		}

		if ( in_array( $this->get_view(), array( 'tafsir_index', 'source_tafsir_book', 'source_tafsir_surah', 'qurtubi_book', 'qurtubi_volume', 'qurtubi_range', 'manthur_book', 'manthur_volume', 'manthur_range' ), true ) ) {
			$is_source = in_array( $this->get_view(), array( 'source_tafsir_book', 'source_tafsir_surah' ), true );
			$is_manthur = in_array( $this->get_view(), array( 'manthur_book', 'manthur_volume', 'manthur_range' ), true );
			$source = $is_source ? $this->get_dedicated_tafsir_source( get_query_var( 'shongshoy_islam_tafsir_slug' ) ) : array();
			$schema['about'] = array(
				'@type'         => 'Book',
				'name'          => $is_source ? $this->value( $source, 'name_bn', 'তাফসীর' ) : ( $is_manthur ? 'তাফসীর আদ-দুররুল মানসূর' : 'তাফসীর আল-কুরতুবী' ),
				'alternateName' => $is_source ? array( $this->value( $source, 'name_en', 'Tafsir' ) ) : ( $is_manthur ? array( 'Ad-Durr al-Manthur', 'الدر المنثور في التفسير بالمأثور' ) : array( 'Tafsir al-Qurtubi', 'الجامع لأحكام القرآن' ) ),
				'inLanguage'    => array( 'bn-BD', 'ar' ),
				'author'        => array( '@type' => 'Person', 'name' => $is_source ? $this->value( $source, 'name_bn', 'তাফসীরকার' ) : ( $is_manthur ? 'ইমাম জালালুদ্দীন আস-সুয়ূতী' : 'ইমাম আল-কুরতুবী' ) ),
			);
		}

		if ( in_array( $this->get_view(), array( 'books_index', 'books_author', 'books_book', 'books_chapter' ), true ) ) {
			$data   = $this->get_current_data();
			$author = is_array( $data ) && ! empty( $data['author'] ) ? $data['author'] : $this->value( $this->value( $data, 'book', array() ), 'author', array() );
			$schema['@type'] = in_array( $this->get_view(), array( 'books_book', 'books_chapter' ), true ) ? 'Article' : 'CollectionPage';
			if ( is_array( $author ) && ! empty( $author['name'] ) ) {
				$schema['author'] = array(
					'@type' => 'Person',
					'name'  => $author['name'],
				);
			}
			if ( is_array( $data ) && ! empty( $data['book'] ) ) {
				$schema['about'] = array(
					'@type'  => 'Book',
					'name'   => $this->book_title( $data['book'], $this->value( $data, 'manifest', array() ) ),
					'author' => $schema['author'] ?? null,
				);
			}
		}

		return $schema;
	}


	private function get_breadcrumb_schema() {
		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => 'ইসলাম',
					'item'     => $this->get_root_home_url( '/islam/' ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => $this->get_page_title(),
					'item'     => $this->get_canonical_url(),
				),
			),
		);
	}


	private function render_not_found( $error ) {
		status_header( 404 );
		?>
		<article class="ss-islam-shell">
			<header class="ss-islam-hero">
				<h1><?php esc_html_e( 'পাতাটি পাওয়া যায়নি', 'islam' ); ?></h1>
				<p><?php echo esc_html( $error->get_error_message() ); ?></p>
				<?php if ( 'quran_ayah_not_found' === $error->get_error_code() ) : ?>
					<?php $surah = $this->get_surah_number(); ?>
					<?php $path = $this->get_quran_route_base() . ( $this->get_quran_chapter_verse_count( $surah ) ? $surah . '/' : '' ); ?>
					<a href="<?php echo esc_url( $this->get_root_home_url( $path ) ); ?>"><?php esc_html_e( 'আয়াত তালিকায় ফিরুন', 'islam' ); ?></a>
				<?php endif; ?>
			</header>
		</article>
		<?php
	}


	private function render_intro_panel( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return;
		}
		?>
		<section class="ss-islam-intro">
			<?php $this->render_rich_paragraphs( $text ); ?>
		</section>
		<?php
	}


	private function get_reference_intro( $context, $volume = 0 ) {
		$volume = absint( $volume );

		if ( 'islam' === $context ) {
			return 'সংশয়ের ইসলাম রেফারেন্স লাইব্রেরিতে কোরআন, একাধিক অনুবাদ, আয়াতভিত্তিক তাফসীর, হাদিসগ্রন্থ এবং ফাতহুল বারীর মতো গুরুত্বপূর্ণ উৎসগুলো এক জায়গায় সাজানো হয়েছে। উদ্দেশ্য হলো পাঠক যেন দ্রুত নির্দিষ্ট আয়াত, হাদিস বা রেফারেন্স খুঁজে পেতে পারেন এবং একই পাতায় প্রাসঙ্গিক মূল পাঠ, অনুবাদ ও ব্যাখ্যা তুলনা করতে পারেন।';
		}

		if ( 'quran' === $context ) {
			return 'কোরআন ইসলাম ধর্মের প্রধান ধর্মগ্রন্থ। এখানে সূরা ও আয়াত অনুসারে আরবি মূল পাঠের সঙ্গে একাধিক বাংলা ও ইংরেজি অনুবাদ একসাথে পড়া যায়। পাঠকের সুবিধার জন্য আয়াতভিত্তিক তাফসীরও যুক্ত করা হয়েছে, যাতে কোনো আয়াতের অর্থ, প্রেক্ষাপট ও ব্যাখ্যা একই পাতায় বোঝা সহজ হয়।';
		}

		if ( 'hadith' === $context ) {
			return 'হাদিস হলো নবী মুহাম্মদের বক্তব্য, কর্ম, অনুমোদন ও জীবনাচারের বর্ণনা। কোরআনের পরে ইসলামী আইন, আকিদা, ইবাদত ও নৈতিকতার আলোচনায় হাদিসগ্রন্থগুলো গুরুত্বপূর্ণ উৎস হিসেবে ব্যবহৃত হয়। এখানে গ্রন্থ, অধ্যায় ও হাদিস নম্বর অনুযায়ী দ্রুত পড়ার ব্যবস্থা রাখা হয়েছে।';
		}

		if ( 'fatwa' === $context ) {
			return 'ফতোয়া হলো নির্দিষ্ট ধর্মীয়, আইনগত বা নৈতিক প্রশ্নের ওপর আলেমদের প্রদত্ত ব্যাখ্যামূলক মতামত। এই সেকশনে গুরুত্বপূর্ণ ফতোয়া সংকলনগুলো খণ্ড ও পৃষ্ঠা অনুযায়ী সাজানো হয়েছে, যাতে গবেষণা, উদ্ধৃতি যাচাই এবং তুলনামূলক পাঠ সহজ হয়।';
		}

		if ( 'fathul_bari' === $context ) {
			return 'ফাতহুল বারী ইমাম ইবনে হাজার আল-আসকালানীর লেখা সহীহ বুখারীর সবচেয়ে প্রসিদ্ধ ও প্রভাবশালী ব্যাখ্যাগ্রন্থগুলোর একটি। হাদিসের ভাষাগত ব্যাখ্যা, বর্ণনাসূত্র, ফিকহী আলোচনা ও ঐতিহাসিক প্রেক্ষাপট বোঝার জন্য এই গ্রন্থটি বহু শতাব্দী ধরে গবেষক ও পাঠকদের কাছে গুরুত্বপূর্ণ রেফারেন্স হিসেবে বিবেচিত।';
		}

		if ( 'fathul_bari_volume' === $context ) {
			$meta = $this->get_fathul_bari_volume_meta( $volume );
			if ( ! empty( $meta['topic_range_bn'] ) ) {
				return 'এই খণ্ডে ' . $meta['topic_range_bn'] . ' আলোচনা করা হয়েছে। পৃষ্ঠাগুলো ছাপা পৃষ্ঠা অনুযায়ী সাজানো, এবং প্রতিটি পৃষ্ঠায় আরবি মূল ও বাংলা অনুবাদ পাশাপাশি পড়া যাবে; ফলে সহীহ বুখারীর ব্যাখ্যা অনুসন্ধান, উদ্ধৃতি যাচাই এবং ধারাবাহিক পাঠ সহজ হবে।';
			}

			return 'এই খণ্ডে ফাতহুল বারীর নির্বাচিত পৃষ্ঠাগুলো ছাপা পৃষ্ঠা অনুযায়ী সাজানো হয়েছে। প্রতিটি পৃষ্ঠায় আরবি মূল ও বাংলা অনুবাদ পাশাপাশি পড়া যাবে, ফলে সহীহ বুখারীর ব্যাখ্যা অনুসন্ধান, উদ্ধৃতি যাচাই এবং ধারাবাহিক পাঠ সহজ হবে।';
		}

		return '';
	}


	private function get_fatwa_book_intro( $slug ) {
		$slug = sanitize_key( $slug );

		if ( 'taymiyya' === $slug ) {
			return 'মাজমু আল-ফাতাওয়া শাইখুল ইসলাম ইবনে তাইমিয়্যার বিভিন্ন ফতোয়া, রিসালাহ, আকিদা, তাফসীর, ফিকহ, রাজনীতি, সমাজনীতি ও ধর্মতাত্ত্বিক আলোচনার বিস্তৃত সংকলন। ইবনে তাইমিয়্যা ইসলামী চিন্তার ইতিহাসে অত্যন্ত প্রভাবশালী একজন আলেম; তাঁর মতামত পরবর্তী যুগের বহু আলেম, আন্দোলন ও গবেষণায় আলোচিত হয়েছে। এই সংস্করণে আরবি মূল পাঠ ও বাংলা অনুবাদ পৃষ্ঠা অনুযায়ী সাজানো হয়েছে, যাতে পাঠক একই সঙ্গে মূল ভাষা ও অনুবাদ মিলিয়ে পড়তে পারেন।';
		}

		if ( 'ibn-baz' === $slug ) {
			return 'মাজমু-আল ফাতাওয়া লি-ইবনু বায শাইখ আব্দুল আযীয ইবনু বাযের ফতোয়া, প্রবন্ধ ও বিভিন্ন প্রশ্নোত্তরের বিস্তৃত সংকলন। ইবনু বায আধুনিক সৌদি ধর্মীয় প্রতিষ্ঠানের অন্যতম প্রভাবশালী আলেম হিসেবে পরিচিত। এই সংস্করণে খণ্ড ও পৃষ্ঠা অনুযায়ী আরবি মূল পাঠের সঙ্গে বাংলা অনুবাদ সাজানো হয়েছে, যাতে পাঠক উদ্ধৃতি, প্রসঙ্গ ও অনুবাদ মিলিয়ে পড়তে পারেন।';
		}

		return 'এই ফতোয়া সংকলনে আরবি মূল ও বাংলা অনুবাদ পৃষ্ঠা অনুযায়ী সাজানো হয়েছে। পাঠক খণ্ড ও পৃষ্ঠা ধরে পড়তে পারবেন এবং প্রয়োজনীয় উদ্ধৃতি দ্রুত যাচাই করতে পারবেন।';
	}


	private function get_fatwa_volume_intro( $slug, $volume ) {
		$meta  = $this->get_fatwa_volume_meta( $slug, $volume );
		$title = $this->value( $meta, 'title_bn', '' );
		$range = $this->value( $meta, 'topic_range_bn', '' );
		if ( $title && $range ) {
			return 'এই খণ্ডের মূল বিষয়: ' . $title . '। এখানে ' . $range . ' আলোচনা করা হয়েছে। পৃষ্ঠাগুলো ছাপা পৃষ্ঠা অনুযায়ী সাজানো, এবং প্রতিটি পৃষ্ঠায় আরবি মূল ও বাংলা অনুবাদ একসাথে পড়া যাবে।';
		}
		if ( $title ) {
			return 'এই খণ্ডের মূল বিষয়: ' . $title . '। পৃষ্ঠাগুলো ছাপা পৃষ্ঠা অনুযায়ী সাজানো হয়েছে, এবং প্রতিটি পৃষ্ঠায় আরবি মূল ও বাংলা অনুবাদ একসাথে পড়া যাবে।';
		}

		return 'এই খণ্ডে আরবি মূল ও বাংলা অনুবাদ পৃষ্ঠা অনুযায়ী সাজানো হয়েছে। পাঠক ধারাবাহিকভাবে পড়তে পারবেন এবং প্রয়োজনীয় উদ্ধৃতি দ্রুত যাচাই করতে পারবেন।';
	}


	private function get_hadith_collection_intro( $slug, $data = array() ) {
		$slug = sanitize_key( $slug );

		$intros = array(
			'bukhari'    => 'সহীহ বুখারী ইমাম মুহাম্মাদ ইবনে ইসমাঈল আল-বুখারী (১৯৪-২৫৬ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকে রচিত এই গ্রন্থে বর্ণনাকারী-শৃঙ্খল, অধ্যায় বিন্যাস ও ফিকহী ইঙ্গিত অত্যন্ত যত্নের সঙ্গে সাজানো হয়েছে। সুন্নি ঐতিহ্যে এটি সবচেয়ে নির্ভরযোগ্য হাদিসগ্রন্থগুলোর অন্যতম; আকিদা, ইবাদত, আইন, নৈতিকতা ও নবী মুহাম্মদের জীবনাচার বোঝার জন্য বুখারী শরীফ প্রধান রেফারেন্স।',
			'muslim'     => 'সহীহ মুসলিম ইমাম মুসলিম ইবনুল হাজ্জাজ আন-নাইসাবূরী (২০৬-২৬১ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকের এই গ্রন্থে একই বিষয়ের বিভিন্ন সনদ ও বর্ণনা একত্রে উপস্থাপন করার বিশেষ পদ্ধতি দেখা যায়। সহীহ বুখারীর পাশাপাশি এটি ইসলামী হাদিসশাস্ত্রের অন্যতম প্রধান গ্রন্থ; তুলনামূলক পাঠ, সনদ যাচাই ও বিষয়ভিত্তিক গবেষণায় এটি অত্যন্ত গুরুত্বপূর্ণ।',
			'musnad-ahmad' => 'মুসনাদে আহমাদ ইমাম আহমাদ ইবনু হাম্বল (১৬৪-২৪১ হি.) সংকলিত সুবৃহৎ হাদিসভাণ্ডার। তৃতীয় হিজরি শতকে রচিত এই মুসনাদ সাহাবীভিত্তিক বিন্যাসের জন্য বিশেষভাবে পরিচিত, ফলে একই সাহাবী থেকে বর্ণিত বিভিন্ন হাদিস এক ধারায় পড়া যায়। আকিদা, ইবাদত, আখলাক, ইতিহাস ও সামাজিক বিষয়ের বিস্তৃত বর্ণনার কারণে এটি হাদিস গবেষণায় বড় উৎস।',
			'abudaud'    => 'সুনান আবু দাউদ ইমাম আবু দাউদ সুলায়মান ইবনুল আশআস আস-সিজিস্তানী (২০২-২৭৫ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকে রচিত এই সুনান বিশেষভাবে ফিকহী বিধান ও আমলযোগ্য হাদিসের ওপর গুরুত্ব দেয়। ইবাদত, লেনদেন, বিচার, পারিবারিক আইন ও সামাজিক আচরণ নিয়ে ইসলামী আইনশাস্ত্রে এটি বহুল ব্যবহৃত রেফারেন্স।',
			'at-tirmizi' => 'জামে তিরমিজী ইমাম আবু ঈসা মুহাম্মাদ আত-তিরমিজী (২০৯-২৭৯ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকের এই গ্রন্থে হাদিসের সঙ্গে বর্ণনার মান, ফিকহী মতভেদ এবং আলেমদের মতামত উল্লেখ থাকায় এটি শুধু বর্ণনাসংকলন নয়, বরং ব্যাখ্যামূলক রেফারেন্সও। একই বিষয়ে বিভিন্ন মত ও দলীল বুঝতে জামে তিরমিজী গুরুত্বপূর্ণ।',
			'al-nasai'   => 'সুনান নাসাঈ ইমাম আহমাদ ইবনে শুয়াইব আন-নাসাঈ (২১৫-৩০৩ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয়-চতুর্থ হিজরি শতকের সন্ধিক্ষণে রচিত এই গ্রন্থ হাদিস বাছাইয়ের কঠোরতা, সনদ-সচেতনতা এবং ফিকহী বিন্যাসের জন্য আলোচিত। ইসলামী আইন, ইবাদত ও সুন্নাহ গবেষণায় এটি গুরুত্বপূর্ণ উৎস।',
			'ibne-mazah' => 'সুনান ইবনে মাজাহ ইমাম মুহাম্মাদ ইবনে ইয়াজিদ ইবনে মাজাহ আল-কাযভীনী (২০৯-২৭৩ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকে রচিত এই গ্রন্থে ইবাদত, আচার, নৈতিকতা, পারিবারিক ও সামাজিক বিষয়ের বহু বর্ণনা সংকলিত হয়েছে। ছয়টি প্রসিদ্ধ হাদিসগ্রন্থের ধারায় এটি আলোচিত, এবং বহু ফিকহী আলোচনার সহায়ক সূত্র হিসেবে ব্যবহৃত হয়।',
			'ibn-hibban' => 'সহীহ ইবনু হিব্বান ইমাম মুহাম্মাদ ইবনু হিব্বান আল-বুস্তী (প্রায় ২৭০-৩৫৪ হি.) সংকলিত গুরুত্বপূর্ণ সহীহ হাদিসগ্রন্থ। চতুর্থ হিজরি শতকের এই সংকলনে হাদিসগুলো নিজস্ব বিষয়বিন্যাস ও সূক্ষ্ম অধ্যায়-ধারণার মাধ্যমে সাজানো হয়েছে। সহীহ বর্ণনা, রাবী মূল্যায়ন ও প্রাথমিক হাদিস-সমালোচনার ইতিহাস বোঝার জন্য ইবনু হিব্বান বিশেষভাবে গুরুত্বপূর্ণ।',
			'razzak' => 'মুসান্নাফ আব্দুর রাযযাক ইমাম আব্দুর রাযযাক ইবনু হাম্মাম আস-সানআনী (১২৬-২১১ হি.) সংকলিত প্রাচীন হাদিস ও আছারভিত্তিক গ্রন্থ। দ্বিতীয়-তৃতীয় হিজরি শতকের সন্ধিক্ষণে রচিত এই সংকলনে নববী হাদিসের পাশাপাশি সাহাবী ও তাবেঈদের বক্তব্য, ফিকহী মত এবং প্রাথমিক ইসলামী আইনচর্চার বহু উপাদান সংরক্ষিত হয়েছে। ইসলামের প্রাচীনতম দলিল-ভিত্তিক চিন্তা ও ফিকহের বিকাশ বুঝতে এটি বড় উৎস।',
			'mishkat' => 'মিশকাতুল মাসাবীহ খতীব আত-তিবরিযী (মৃত্যু ৭৪১ হি.) সংকলিত একটি জনপ্রিয় নির্বাচিত হাদিসগ্রন্থ, যা মূলত বাগাবীর মাসাবীহুস সুন্নাহকে পরিমার্জন ও বিস্তৃত করে সাজানো। অষ্টম হিজরি শতকে প্রস্তুত এই গ্রন্থে আকিদা, ইবাদত, নৈতিকতা, সামাজিক জীবন ও আখিরাতসংক্রান্ত বর্ণনা বিষয়ভিত্তিকভাবে পাওয়া যায়। পাঠ্যপুস্তক, দরস ও সাধারণ পাঠে এটি দক্ষিণ এশিয়াসহ বহু অঞ্চলে বহুল ব্যবহৃত।',
			'ad-darimi' => 'সুনান আদ-দারিমী ইমাম আবু মুহাম্মাদ আবদুল্লাহ ইবনু আবদুর রহমান আদ-দারিমী (১৮১-২৫৫ হি.) সংকলিত হাদিসগ্রন্থ। তৃতীয় হিজরি শতকের এই গ্রন্থে ইলম, ঈমান, ইবাদত, ফিকহ ও আখলাকসংক্রান্ত বর্ণনা সুনানধর্মী বিন্যাসে সাজানো হয়েছে। প্রাচীন সংকলন হিসেবে হাদিস অধ্যয়ন ও ফিকহী আলোচনায় এটি মূল্যবান রেফারেন্স।',
			'bayhaqi'    => 'মা‘রিফাতুস সুনানি ওয়াল-আসার ইমাম আবু বকর আহমাদ ইবনে হুসাইন আল-বায়হাকী (৩৮৪-৪৫৮ হি.) সংকলিত গুরুত্বপূর্ণ হাদিস ও ফিকহভিত্তিক গ্রন্থ। পঞ্চম হিজরি শতকে রচিত এই সংকলনে সুন্নাহ, আছার ও ফিকহী দলীলের সংযোগ বিশেষভাবে দেখা যায়। গবেষণা, উদ্ধৃতি যাচাই এবং ফিকহী প্রমাণ অনুসন্ধানে এটি সহায়ক।',
			'abi-shaybah' => 'মুসনাদ ইবনু আবী শায়বাহ ইমাম আবু বকর ইবনু আবী শায়বাহ (১৫৯-২৩৫ হি.)-এর নামে পরিচিত প্রাচীন হাদিস ও আছারভিত্তিক সংকলনধারার অংশ। তৃতীয় হিজরি শতকের এই ধরনের গ্রন্থে বর্ণনা, সাহাবী-তাবেঈ মত এবং প্রাথমিক ফিকহী প্রাসঙ্গিকতা একসাথে পাওয়া যায়। ইসলামী জ্ঞানভাণ্ডারের প্রাথমিক স্তর অনুসন্ধানের জন্য এটি মূল্যবান।',
			'hammam' => 'সহীফাতু হাম্মাম ইবনু মুনাব্বীহ প্রাথমিক হাদিস সংরক্ষণ ইতিহাসে বিশেষভাবে আলোচিত একটি লিখিত সহীফা। হাম্মাম ইবনু মুনাব্বীহ (প্রথম হিজরি শতক) আবু হুরায়রা রাদিয়াল্লাহু আনহু থেকে বর্ণিত ধারার সঙ্গে যুক্ত, তাই এই সংকলন হাদিসের প্রাচীন লিখিত রূপ নিয়ে আলোচনায় গুরুত্বপূর্ণ। নববী বর্ণনা সংরক্ষণের ইতিহাস বুঝতে এটি বিশেষ মূল্যবান।',
			'shuab-al-iman-bayhaqi' => 'শুয়াবুল ঈমান লিল-বায়হাকী ইমাম আবু বকর আল-বায়হাকী (৩৮৪-৪৫৮ হি.) সংকলিত ঈমানের শাখা-প্রশাখা বিষয়ক বিশাল হাদিসগ্রন্থ। পঞ্চম হিজরি শতকের এই সংকলনে ঈমান, আমল, আখলাক, আত্মশুদ্ধি ও সামাজিক আচরণের নানা দিক বিষয়ভিত্তিকভাবে আলোচিত হয়েছে। নৈতিকতা, আধ্যাত্মিকতা ও সামাজিক আচরণসংক্রান্ত বর্ণনা অনুসন্ধানে এটি গুরুত্বপূর্ণ।',
		);

		if ( isset( $intros[ $slug ] ) ) {
			return $intros[ $slug ];
		}

		$name = is_array( $data ) ? $this->value( $data, 'name_bn', 'এই হাদিসগ্রন্থ' ) : 'এই হাদিসগ্রন্থ';
		return $name . ' ইসলামী হাদিসসাহিত্যের একটি গুরুত্বপূর্ণ গ্রন্থ। এখানে অধ্যায় ও হাদিস নম্বর অনুসারে পাঠের ব্যবস্থা রাখা হয়েছে, যাতে নির্দিষ্ট বর্ণনা দ্রুত খুঁজে পড়া যায়।';
	}


	private function render_breadcrumbs( $parts ) {
		?>
		<nav class="ss-islam-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'islam' ); ?>">
			<a href="<?php echo esc_url( $this->get_root_home_url( '/islam/' ) ); ?>"><?php esc_html_e( 'ইসলাম', 'islam' ); ?></a>
			<?php foreach ( $parts as $part ) : ?>
				<?php
				$label = is_array( $part ) ? $this->value( $part, 'label', '' ) : $part;
				$url   = is_array( $part ) ? $this->normalize_virtual_url( $this->value( $part, 'url', '' ) ) : '';
				?>
				<?php if ( $url ) : ?>
					<a href="<?php echo esc_url( preg_match( '#^https?://#i', (string) $url ) ? $url : $this->get_root_home_url( $url ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php else : ?>
					<span><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php
	}


	private function render_share_copy_tools( $title, $copy_items ) {
		$url        = $this->current_virtual_url();
		$title      = wp_strip_all_tags( (string) $title );
		$copy_items = is_array( $copy_items ) ? array_filter( $copy_items, function( $item ) {
			return is_array( $item ) && ! empty( $item['key'] ) && ! empty( $item['label'] ) && '' !== trim( (string) $this->value( $item, 'text', '' ) );
		} ) : array();

		$payload = array();
		foreach ( $copy_items as $item ) {
			$payload[ sanitize_key( $item['key'] ) ] = $this->copy_clean_text( $item['text'] );
		}

		$use_native_share = 0 === strpos( $this->get_view(), 'books_' ) && shortcode_exists( 'ss_share_print' );
		if ( $use_native_share ) {
			$native_share = do_shortcode( '[ss_share_print]' );
			if ( '' !== trim( wp_strip_all_tags( $native_share ) ) || false !== strpos( $native_share, 'ss-spp' ) ) {
				?>
				<section class="ss-islam-tools ss-islam-tools-native ss-spp-no-print" aria-label="<?php esc_attr_e( 'Share and print tools', 'islam' ); ?>">
					<?php echo $native_share; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</section>
				<?php
				return;
			}
		}

		$share_links = array(
			'facebook' => array( 'label' => __( 'Share on Facebook', 'islam' ), 'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ) ),
			'twitter'  => array( 'label' => __( 'Share on X', 'islam' ), 'url' => 'https://twitter.com/intent/tweet?text=' . rawurlencode( $title ) . '&url=' . rawurlencode( $url ) ),
			'whatsapp' => array( 'label' => __( 'Share on WhatsApp', 'islam' ), 'url' => 'https://api.whatsapp.com/send?text=' . rawurlencode( $title . ' ' . $url ) ),
			'linkedin' => array( 'label' => __( 'Share on LinkedIn', 'islam' ), 'url' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $url ) ),
			'telegram' => array( 'label' => __( 'Share on Telegram', 'islam' ), 'url' => 'https://t.me/share/url?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title ) ),
			'reddit'   => array( 'label' => __( 'Share on Reddit', 'islam' ), 'url' => 'https://www.reddit.com/submit?url=' . rawurlencode( $url ) . '&title=' . rawurlencode( $title ) ),
		);
		?>
		<section class="ss-islam-tools ss-spp-no-print" aria-label="<?php esc_attr_e( 'Share and print tools', 'islam' ); ?>">
			<div class="ss-spp ss-spp-circle ss-islam-spp" role="group" aria-label="<?php esc_attr_e( 'Share and print tools', 'islam' ); ?>">
				<div class="ss-spp-buttons">
				<?php foreach ( $share_links as $platform => $link ) : ?>
					<a class="ss-spp-btn ss-spp-<?php echo esc_attr( $platform ); ?>" href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $link['label'] ); ?>">
						<?php echo $this->share_svg( $platform ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				<?php endforeach; ?>
					<button type="button" class="ss-spp-btn ss-spp-copy" data-ss-islam-action="copy-link" data-url="<?php echo esc_url( $url ); ?>" aria-label="<?php esc_attr_e( 'Copy link', 'islam' ); ?>">
						<?php echo $this->share_svg( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
					<button type="button" class="ss-spp-btn ss-spp-print" data-ss-islam-action="print" aria-label="<?php esc_attr_e( 'Print', 'islam' ); ?>">
						<?php echo $this->share_svg( 'print' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				</div>
			</div>
			<?php if ( ! empty( $copy_items ) ) : ?>
				<div class="ss-islam-copy-tools" aria-label="<?php esc_attr_e( 'Copy text options', 'islam' ); ?>">
					<span><?php esc_html_e( 'টেক্সট কপি', 'islam' ); ?></span>
					<?php foreach ( $copy_items as $item ) : ?>
						<button type="button" class="ss-islam-copy-btn" data-ss-islam-action="copy-text" data-copy-key="<?php echo esc_attr( sanitize_key( $item['key'] ) ); ?>"><?php echo esc_html( $item['label'] ); ?></button>
					<?php endforeach; ?>
				</div>
				<script type="application/json" class="ss-islam-copy-payload"><?php echo wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
			<?php endif; ?>
		</section>
		<?php
	}


	private function render_copy_payload( $copy_items ) {
		$copy_items = is_array( $copy_items ) ? array_filter( $copy_items, function( $item ) {
			return is_array( $item ) && ! empty( $item['key'] ) && '' !== trim( (string) $this->value( $item, 'text', '' ) );
		} ) : array();

		if ( empty( $copy_items ) ) {
			return;
		}

		$payload = array();
		foreach ( $copy_items as $item ) {
			$payload[ sanitize_key( $item['key'] ) ] = $this->copy_clean_text( $item['text'] );
		}
		?>
		<script type="application/json" class="ss-islam-copy-payload"><?php echo wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
		<?php
	}


	private function share_svg( $icon ) {
		$icon = sanitize_key( $icon );
		$svg  = array(
			'facebook' => '<path d="M14 8.3h2V5h-2.4c-3 0-4.6 1.8-4.6 4.8v2H6v3.4h3V24h3.7v-8.8h3l.5-3.4h-3.5V10c0-1 .3-1.7 1.3-1.7z"/>',
			'twitter'  => '<path d="M17.8 5h3.1l-6.8 7.8 8 10.2h-6.3l-4.9-6.3L5.3 23H2.1l7.3-8.3L1.8 5h6.5l4.4 5.7L17.8 5zm-1.1 16.2h1.7L7.4 6.7H5.6l11.1 14.5z"/>',
			'whatsapp' => '<path d="M12 2a9.9 9.9 0 0 0-8.5 15L2.4 22l5.2-1.1A10 10 0 1 0 12 2zm0 18.1c-1.5 0-2.9-.4-4.2-1.1l-.3-.2-3.1.7.7-3-.2-.3a8.1 8.1 0 1 1 7.1 3.9zm4.4-6.1c-.2-.1-1.4-.7-1.6-.8-.2-.1-.4-.1-.6.1-.2.3-.7.8-.8 1-.2.2-.3.2-.6.1-.2-.1-1-.4-1.9-1.2-.7-.6-1.2-1.4-1.4-1.6-.1-.3 0-.4.1-.5l.4-.5c.1-.2.2-.3.3-.5.1-.2.1-.4 0-.5 0-.1-.6-1.4-.8-1.9-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.3.3-1 1-1 2.4s1 2.7 1.1 2.9c.1.2 2 3.1 4.9 4.3.7.3 1.2.5 1.6.6.7.2 1.3.2 1.8.1.6-.1 1.4-.6 1.6-1.1.2-.6.2-1 .1-1.1-.1-.2-.3-.2-.5-.3z"/>',
			'linkedin' => '<path d="M4.6 7.6a2.1 2.1 0 1 1 0-4.2 2.1 2.1 0 0 1 0 4.2zM2.8 21h3.7V9H2.8v12zM9 9h3.5v1.7h.1c.5-.9 1.7-2 3.6-2 3.8 0 4.5 2.5 4.5 5.7V21H17v-5.8c0-1.4 0-3.1-1.9-3.1s-2.2 1.5-2.2 3V21H9V9z"/>',
			'telegram' => '<path d="M21.8 4.3 18.5 20c-.2 1.1-.9 1.4-1.9.9l-5.1-3.8-2.5 2.4c-.3.3-.5.5-1 .5l.4-5.2 9.4-8.5c.4-.4-.1-.6-.6-.3L5.6 13.3.6 11.7c-1.1-.3-1.1-1.1.2-1.6L20.3 2.6c.9-.3 1.7.2 1.5 1.7z"/>',
			'reddit'   => '<path d="M22 12a2.4 2.4 0 0 0-4.1-1.7 10.8 10.8 0 0 0-5.1-1.5l.9-4.2 2.9.6a2.1 2.1 0 1 0 .3-1.5l-3.7-.8a.8.8 0 0 0-.9.6L11.2 8.8a11 11 0 0 0-5.1 1.5A2.4 2.4 0 1 0 3.5 14c0 3 3.8 5.4 8.5 5.4s8.5-2.4 8.5-5.4c0-.1 0-.2-.1-.4A2.4 2.4 0 0 0 22 12zm-14.6 1.1a1.4 1.4 0 1 1 2.8 0 1.4 1.4 0 0 1-2.8 0zm7.9 3.5c-.9.9-2.3 1-3.3 1s-2.4-.1-3.3-1a.7.7 0 0 1 1-1c.4.4 1.1.6 2.3.6s1.9-.2 2.3-.6a.7.7 0 1 1 1 1zm-.1-2.1a1.4 1.4 0 1 1 0-2.8 1.4 1.4 0 0 1 0 2.8z"/>',
			'copy'     => '<path d="M8 7V5a3 3 0 0 1 3-3h7a3 3 0 0 1 3 3v9a3 3 0 0 1-3 3h-2v2a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3v-9a3 3 0 0 1 3-3h2zm3 0h5a3 3 0 0 1 3 3v4a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-7a1 1 0 0 0-1 1v2zM6 9a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H6z"/>',
			'print'    => '<path d="M7 3h10v5H7V3zm12 6a3 3 0 0 1 3 3v5h-4v4H6v-4H2v-5a3 3 0 0 1 3-3h14zM8 19h8v-5H8v5zm11-5a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/>',
		);
		$path = isset( $svg[ $icon ] ) ? $svg[ $icon ] : $svg['copy'];
		return '<svg class="ss-spp-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}


	private function render_inline_copy_button( $key, $label = '' ) {
		$label = $label ? $label : __( 'কপি', 'islam' );
		?>
		<button type="button" class="ss-islam-inline-copy ss-spp-no-print" data-ss-islam-action="copy-text" data-copy-key="<?php echo esc_attr( sanitize_key( $key ) ); ?>"><?php echo esc_html( $label ); ?></button>
		<?php
	}


	private function current_virtual_url() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		if ( $this->is_invalid_virtual_url( $request_uri ) ) {
			return $this->get_root_home_url( '/islam/' );
		}

		return $this->get_root_home_url( $request_uri );
	}


	private function copy_clean_text( $text ) {
		$text = (string) $text;
		$text = preg_replace( '/<\s*br\s*\/?>/i', "\n", $text );
		$text = preg_replace( '/<\/(p|div|section|article|h[1-6]|li|tr)>/i', "\n", $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}


	private function copy_join( $lines ) {
		$clean = array();
		foreach ( (array) $lines as $line ) {
			$line = $this->copy_clean_text( $line );
			if ( '' !== $line ) {
				$clean[] = $line;
			}
		}

		return implode( "\n\n", $clean );
	}


	private function render_plain_paragraphs( $text ) {
		$this->render_reference_paragraphs( $text, false );
	}


	private function render_tafsir_paragraphs( $text ) {
		// The source sometimes joins an opening verse-range heading to its body.
		$text = preg_replace( '~^(<p>\s*<(?:b|strong)>[^<]{1,120}আয়াতের তাফসীর</(?:b|strong)>)(?=\S)~u', '$1</p><p>', $text );
		$this->render_rich_paragraphs( $text );
	}


	private function render_rich_paragraphs( $text ) {
		$text = $this->apply_internal_links_to_html( $text, 'islam' );
		$this->render_reference_paragraphs( $text, true );
	}


	private function reference_row_content( $row, $strip_embedded_footnotes = false ) {
		$html = $this->value( $row, 'content_html', '' );
		if ( '' !== trim( (string) $html ) ) {
			$content = (string) $html;
		} else {
			$content = (string) $this->value( $row, 'content_text', '' );
		}

		if ( $strip_embedded_footnotes ) {
			$content = $this->strip_embedded_footnote_definitions( $content, $this->value( $row, 'footnotes', array() ) );
		}

		return $content;
	}


	private function strip_embedded_footnote_definitions( $content, $footnotes = array() ) {
		$content = (string) $content;
		if ( '' === trim( $content ) || empty( $footnotes ) || ! is_array( $footnotes ) ) {
			return $content;
		}

		$content = preg_replace( '/\s*<hr\b[^>]*>.*$/isu', '', $content );
		$markers = $this->footnote_marker_variants( $footnotes );
		if ( empty( $markers ) ) {
			return trim( $content );
		}

		$changed = true;
		while ( $changed ) {
			$changed = false;
			$content = preg_replace_callback(
				'/\s*<p\b[^>]*>.*?<\/p>\s*$/isu',
				function ( $matches ) use ( $markers, &$changed ) {
					$plain = trim( wp_strip_all_tags( $matches[0] ) );
					$plain = preg_replace( '/\s+/u', ' ', $plain );
					if ( $this->is_embedded_footnote_definition( $plain, $markers ) ) {
						$changed = true;
						return '';
					}

					return $matches[0];
				},
				$content,
				1
			);
		}

		$lines = preg_split( '/\n/u', $content );
		while ( ! empty( $lines ) ) {
			$last = trim( (string) end( $lines ) );
			if ( '' === $last ) {
				array_pop( $lines );
				continue;
			}

			if ( ! $this->is_embedded_footnote_definition( wp_strip_all_tags( $last ), $markers ) ) {
				break;
			}

			array_pop( $lines );
		}

		return trim( implode( "\n", $lines ) );
	}


	private function render_reference_paragraphs( $text, $allow_html = false ) {
		$text       = $this->normalize_reference_line_breaks( $text, $allow_html );
		$paragraphs = preg_split( '/\n{2,}/u', trim( (string) $text ) );

		foreach ( (array) $paragraphs as $paragraph ) {
			$paragraph = trim( $paragraph );
			if ( '' === $paragraph ) {
				continue;
			}

			foreach ( $this->split_long_reference_paragraph( $paragraph ) as $paragraph_part ) {
				$this->render_reference_paragraph_part( $paragraph_part, $allow_html );
			}
		}
	}


	private function render_reference_paragraph_part( $paragraph, $allow_html = false ) {
			$paragraph = trim( (string) $paragraph );
			if ( '' === $paragraph ) {
				return;
			}

			$lines              = preg_split( '/\n/u', $paragraph );
			$body               = array();
			$seen_body          = false;
			$non_empty_line_cnt = 0;

			foreach ( (array) $lines as $candidate_line ) {
				if ( '' !== trim( $candidate_line ) ) {
					$non_empty_line_cnt++;
				}
			}

			foreach ( (array) $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}

				if ( $this->is_reference_block_heading_line( $line, $seen_body, $non_empty_line_cnt > 1 ) ) {
					$this->render_reference_body_lines( $body, $allow_html );
					$body = array();
					echo '<p class="ss-reference-lead">' . $this->format_reference_line( $line, $allow_html ) . '</p>';
					continue;
				}

				$seen_body = true;
				$body[]    = $line;
			}

			$this->render_reference_body_lines( $body, $allow_html );
	}


	private function render_reference_body_lines( $lines, $allow_html = false ) {
		if ( empty( $lines ) ) {
			return;
		}

		echo '<p>' . $this->format_reference_line( implode( "\n", $lines ), $allow_html ) . '</p>';
	}


	private function format_reference_line( $text, $allow_html = false ) {
		if ( $allow_html ) {
			return nl2br( $this->apply_reference_inline_formatting( wp_kses_post( (string) $text ) ), false );
		}

		return nl2br( $this->apply_reference_inline_formatting( esc_html( (string) $text ) ), false );
	}


	private function apply_reference_inline_formatting( $html ) {
		$html = preg_replace( '/\{([^{}\n]{4,700})\}/u', '<q class="ss-reference-quote">$1</q>', (string) $html );
		$html = preg_replace( '/\((সূরা\s+[^()]{2,120})\)/u', '<cite class="ss-reference-cite">($1)</cite>', (string) $html );
		$html = preg_replace( '/^(পরিচ্ছেদ|কিতাব|অধ্যায়|অধ্যায়)\s*[:：]\s*/u', '<strong class="ss-reference-inline-heading">$1:</strong> ', (string) $html );
		$html = preg_replace( '/^(فصل|باب|كتاب)\s*[:：]\s*/u', '<strong class="ss-reference-inline-heading">$1:</strong> ', (string) $html );
		return $html;
	}


	private function normalize_reference_line_breaks( $text, $allow_html = false ) {
		$text = (string) $text;
		if ( $allow_html ) {
			$text = preg_replace( '/<\/(p|div|li|h[1-6]|blockquote)>/i', "\n\n", $text );
			$text = preg_replace( '/<(p|div|ul|ol|li|h[1-6]|blockquote)[^>]*>/i', '', $text );
		}
		$text = preg_replace( '/<br\s*\/?>/i', "\n", $text );
		$text = preg_replace( "/\r\n|\r/u", "\n", $text );
		$text = preg_replace( "/[ \t]+\n/u", "\n", $text );
		return trim( $text );
	}


	private function split_long_reference_paragraph( $paragraph ) {
		$paragraph = trim( (string) $paragraph );
		$length    = function_exists( 'mb_strlen' ) ? mb_strlen( wp_strip_all_tags( $paragraph ), 'UTF-8' ) : strlen( wp_strip_all_tags( $paragraph ) );

		if ( false !== strpos( $paragraph, "\n" ) || $length < 780 ) {
			return array( $paragraph );
		}

		$sentences = preg_split( '/(?<=[।.!؟?])\s+/u', $paragraph );
		if ( empty( $sentences ) || count( $sentences ) < 2 ) {
			return array( $paragraph );
		}

		$chunks  = array();
		$current = '';
		foreach ( $sentences as $sentence ) {
			$sentence = trim( $sentence );
			if ( '' === $sentence ) {
				continue;
			}

			$current_length = function_exists( 'mb_strlen' ) ? mb_strlen( wp_strip_all_tags( $current ), 'UTF-8' ) : strlen( wp_strip_all_tags( $current ) );
			if ( $current && $current_length > 520 ) {
				$chunks[] = $current;
				$current  = $sentence;
				continue;
			}

			$current = $current ? $current . ' ' . $sentence : $sentence;
		}

		if ( $current ) {
			$chunks[] = $current;
		}

		return ! empty( $chunks ) ? $chunks : array( $paragraph );
	}


	private function is_reference_block_heading_line( $line, $seen_body = false, $has_multiple_lines = false ) {
		$plain  = trim( wp_strip_all_tags( (string) $line ) );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $plain, 'UTF-8' ) : strlen( $plain );

		if ( '' === $plain ) {
			return false;
		}

		if ( preg_match( '/^(প্রথম|দ্বিতীয়|দ্বিতীয়|তৃতীয়|তৃতীয়|চতুর্থ|পঞ্চম|ষষ্ঠ|সপ্তম|অষ্টম|নবম|দশম|একাদশ|দ্বাদশ|ত্রয়োদশ|ত্রয়োদশ|চতুর্দশ|পঞ্চদশ|ষোড়শ|ষোড়শ|সপ্তদশ)\s+খণ্ড\b|^খণ্ড\s+\p{N}+\b|^(الْجُزْءُ|الجزء)\b/u', $plain ) ) {
			return true;
		}

		if ( $length > 110 ) {
			return false;
		}

		return (bool) preg_match( '/^(কিতাব|অধ্যায়|অধ্যায়|পরিচ্ছেদ)\b|^(كِتَابُ|كتاب|باب|فصل)\b/u', $plain );
	}


	private function is_reference_heading_line( $line, $seen_body = false, $has_multiple_lines = false ) {
		$plain  = trim( wp_strip_all_tags( (string) $line ) );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $plain, 'UTF-8' ) : strlen( $plain );

		if ( '' === $plain ) {
			return false;
		}

		return (bool) preg_match( '/^(প্রথম|দ্বিতীয়|দ্বিতীয়|তৃতীয়|তৃতীয়|চতুর্থ|পঞ্চম|ষষ্ঠ|সপ্তম|অষ্টম|নবম|দশম|একাদশ|দ্বাদশ|ত্রয়োদশ|ত্রয়োদশ|চতুর্দশ|পঞ্চদশ|ষোড়শ|ষোড়শ|সপ্তদশ)\s+খণ্ড\b|^খণ্ড\s+\p{N}+\b|^(কিতাব|অধ্যায়|অধ্যায়|পরিচ্ছেদ)\b|^(الْجُزْءُ|الجزء|كِتَابُ|كتاب|باب|فصل)\b/u', $plain );

		return (bool) preg_match( '/^(প্রথম|দ্বিতীয়|দ্বিতীয়|তৃতীয়|তৃতীয়|চতুর্থ|পঞ্চম|ষষ্ঠ|সপ্তম|অষ্টম|নবম|দশম|একাদশ|দ্বাদশ|ত্রয়োদশ|ত্রয়োদশ)\s+খণ্ড\b|^খণ্ড\s+[০-৯0-9]+\b|^(الْجُزْءُ|الجزء|كِتَابُ|كتاب|باب|فصل)\b/u', $plain );
	}


	private function render_fathul_footnotes( $footnotes ) {
		if ( empty( $footnotes ) || ! is_array( $footnotes ) ) {
			return;
		}
		?>
		<section class="ss-islam-panel ss-fathul-footnotes">
			<h2><?php esc_html_e( 'টীকা', 'islam' ); ?></h2>
			<ol>
				<?php foreach ( $footnotes as $footnote ) : ?>
					<li><strong><?php echo esc_html( $this->value( $footnote, 'marker', '' ) ); ?></strong> <?php echo esc_html( $this->value( $footnote, 'text', '' ) ); ?></li>
				<?php endforeach; ?>
			</ol>
		</section>
			<?php
		}


	private function render_compact_footnotes( $footnotes ) {
		if ( empty( $footnotes ) || ! is_array( $footnotes ) ) {
			return;
		}
		?>
		<div class="ss-reference-footnotes">
			<strong><?php esc_html_e( 'টীকা', 'islam' ); ?></strong>
			<ol>
				<?php foreach ( $footnotes as $footnote ) : ?>
					<li><span><?php echo esc_html( $this->value( $footnote, 'marker', '' ) ); ?></span> <?php echo esc_html( $this->value( $footnote, 'text', '' ) ); ?></li>
				<?php endforeach; ?>
			</ol>
		</div>
		<?php
	}


	private function render_range_navigation( $base_path, $first_page, $last_page, $range ) {
		$first_page = absint( $first_page );
		$last_page  = absint( $last_page );
		$range      = is_array( $range ) ? $range : array();
		$start      = absint( $this->value( $range, 'start', 0 ) );
		$end        = absint( $this->value( $range, 'end', 0 ) );
		if ( ! $first_page || ! $last_page || ! $start || ! $end ) {
			return;
		}

		$previous = $start > $first_page ? $this->get_printed_page_range_for_page( $first_page, $last_page, $start - 1 ) : array();
		$next     = $end < $last_page ? $this->get_printed_page_range_for_page( $first_page, $last_page, $end + 1 ) : array();
		?>
		<nav class="ss-islam-next-prev" aria-label="<?php esc_attr_e( 'Reference navigation', 'islam' ); ?>">
			<?php if ( ! empty( $previous ) ) : ?>
				<a href="<?php echo esc_url( $this->get_root_home_url( trailingslashit( $base_path ) . $previous['start'] . '-' . $previous['end'] . '/' ) ); ?>"><?php esc_html_e( 'আগের পৃষ্ঠা-রেঞ্জ', 'islam' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( $this->get_root_home_url( trailingslashit( $base_path ) ) ); ?>"><?php esc_html_e( 'খণ্ডে ফিরুন', 'islam' ); ?></a>
			<?php if ( ! empty( $next ) ) : ?>
				<a href="<?php echo esc_url( $this->get_root_home_url( trailingslashit( $base_path ) . $next['start'] . '-' . $next['end'] . '/' ) ); ?>"><?php esc_html_e( 'পরের পৃষ্ঠা-রেঞ্জ', 'islam' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}


	private function footnote_marker_variants( $footnotes ) {
		$markers = array();
		foreach ( (array) $footnotes as $footnote ) {
			$marker = trim( (string) $this->value( $footnote, 'marker', '' ) );
			if ( '' !== $marker ) {
				$markers[] = $marker;
			}

			$number = $this->localized_number_to_int( $marker );
			if ( $number > 0 ) {
				$markers[] = (string) $number;
				$markers[] = $this->bn_number( $number );
			}
		}

		return array_values( array_unique( array_filter( $markers ) ) );
	}


	private function is_embedded_footnote_definition( $plain, $markers ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return false;
		}

		foreach ( (array) $markers as $marker ) {
			$marker = preg_quote( (string) $marker, '/' );
			if ( preg_match( '/^\(?\s*' . $marker . '\s*\)?\s+/u', $plain ) ) {
				return true;
			}
		}

		return false;
	}

}
