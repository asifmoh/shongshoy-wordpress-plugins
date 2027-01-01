<?php
/**
 * Books module for Shongshoy Reference Library.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Books {

	private function get_books_base_slug() {
		return $this->sanitize_slug_value( get_option( self::OPTION_BOOKS_BASE_SLUG, self::DEFAULT_BOOKS_BASE_SLUG ), self::DEFAULT_BOOKS_BASE_SLUG );
	}

	private function get_books_route_base() {
		return '/' . $this->get_books_base_slug() . '/';
	}

	private function get_books_url() {
		return $this->get_root_home_url( $this->get_books_route_base() );
	}

	private function get_book_author_slug() {
		return sanitize_title( (string) get_query_var( 'shongshoy_book_author' ) );
	}

	private function get_book_slug() {
		return sanitize_title( (string) get_query_var( 'shongshoy_book_slug' ) );
	}

	private function get_book_chapter_slug() {
		return sanitize_title( (string) get_query_var( 'shongshoy_book_chapter' ) );
	}

	private function books_enabled() {
		return (bool) absint( get_option( self::OPTION_BOOKS_ENABLED, 1 ) );
	}

	private function get_books_title() {
		$title = trim( (string) get_option( self::OPTION_BOOKS_TITLE, self::DEFAULT_BOOKS_TITLE ) );
		return '' === $title ? self::DEFAULT_BOOKS_TITLE : $title;
	}

	private function get_books_description() {
		$text = trim( (string) get_option( self::OPTION_BOOKS_DESCRIPTION, self::DEFAULT_BOOKS_DESCRIPTION ) );
		return '' === $text ? self::DEFAULT_BOOKS_DESCRIPTION : $text;
	}


	private function render_books_search() {
		$search_engine_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) get_option( self::OPTION_BOOKS_SEARCH_ENGINE_ID, self::DEFAULT_BOOKS_SEARCH_ENGINE_ID ) );
		if ( '' === $search_engine_id ) {
			return;
		}
		?>
		<section class="ss-reference-search ss-books-search ss-spp-no-print" aria-label="<?php esc_attr_e( 'বই সার্চ', 'islam' ); ?>">
			<div class="ss-reference-search-copy">
				<strong><?php esc_html_e( 'বইঘর সার্চ', 'islam' ); ?></strong>
				<span><?php esc_html_e( 'সংশয়ের ভার্চুয়াল বই ও অধ্যায় খুঁজুন।', 'islam' ); ?></span>
			</div>
			<form class="ss-islam-search-form" action="<?php echo esc_url( $this->get_root_home_url( $this->get_books_route_base() . 'search/' ) ); ?>" method="get" role="search">
				<label class="screen-reader-text" for="ss-books-search-input"><?php esc_html_e( 'বই সার্চ', 'islam' ); ?></label>
				<input id="ss-books-search-input" name="q" type="search" value="<?php echo esc_attr( $this->get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'বই, লেখক বা অধ্যায়ের নাম লিখুন', 'islam' ); ?>">
				<button type="submit"><?php esc_html_e( 'সার্চ', 'islam' ); ?></button>
			</form>
		</section>
		<?php
	}


	private function render_books_search_page() {
		$query = $this->get_search_query();
		?>
		<article class="ss-islam-shell ss-books-search-page">
			<?php $this->render_books_breadcrumbs( array( 'বই সার্চ' ) ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Search', 'islam' ); ?></p>
				<h1><?php esc_html_e( 'গুরুত্বপূর্ণ বইপত্র সার্চ', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'সংশয়ের ভার্চুয়াল বইঘরের বই, লেখক ও অধ্যায় খুঁজুন।', 'islam' ); ?></p>
				<?php $this->render_books_search(); ?>
			</header>
			<?php if ( $query ) : ?>
				<section class="ss-islam-panel ss-islam-search-results ss-books-search-results">
					<h2><?php esc_html_e( 'সার্চ ফলাফল', 'islam' ); ?></h2>
					<div class="ss-google-cse-results">
						<div class="gcse-searchresults-only" data-queryParameterName="q"></div>
					</div>
				</section>
			<?php endif; ?>
		</article>
		<?php
	}

	private function default_books_catalog_json() {
		$catalog = array(
			array(
				'slug'        => 'ali-dashti',
				'name'        => 'আলি দস্তি',
				'description' => 'আলি দস্তি ইরানের সাহিত্যিক, চিন্তাবিদ ও গবেষক হিসেবে পরিচিত। ধর্ম, ইতিহাস ও রাজনীতি বিষয়ে তাঁর সমালোচনামূলক লেখালেখি পাঠকদের কাছে আলোচিত।',
				'bio_html'    => '<p>আলি দস্তির লেখায় ইতিহাস, ধর্মীয় দাবি ও সামাজিক বাস্তবতার সমালোচনামূলক পাঠ পাওয়া যায়। সংশয়ের বইঘরে তাঁর বইগুলো লেখকভিত্তিকভাবে সাজানো থাকবে।</p>',
				'image'       => '',
				'books'       => array(
					array(
						'slug'           => 'nabi-muhammader-23-bochor',
						'title'          => 'নবি মুহাম্মদের ২৩ বছর',
						'description'    => 'আলি দস্তির আলোচিত বইয়ের বাংলা সংস্করণ। পাঠকের সুবিধার জন্য বইটি অধ্যায়ভিত্তিকভাবে সাজানো হয়েছে।',
						'intro_html'     => '<p>এই বইটি নবী মুহাম্মদের জীবন, সময়কাল ও ইসলামের প্রাথমিক ইতিহাস নিয়ে সমালোচনামূলক আলোচনার জন্য পরিচিত।</p>',
						'manifest_url'   => 'https://cdn.shongshoy.com/books/ali-dashti/nabi-muhammader-23-bochor/book.json',
						'chapters_url'   => 'https://cdn.shongshoy.com/books/ali-dashti/nabi-muhammader-23-bochor/chapters.json',
						'featured_image' => '',
						'language'       => 'bn-BD',
					),
				),
			),
		);

		return wp_json_encode( $catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}

	public function sanitize_books_catalog( $value ) {
		$value   = is_string( $value ) ? trim( $value ) : '';
		$decoded = json_decode( $value, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return $this->default_books_catalog_json();
		}

		return wp_json_encode( $this->normalize_books_catalog( $decoded ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}

	private function normalize_books_catalog( $catalog ) {
		$normalized = array();

		foreach ( (array) $catalog as $author ) {
			if ( ! is_array( $author ) ) {
				continue;
			}

			$slug = sanitize_title( $this->value( $author, 'slug', '' ) );
			$name = sanitize_text_field( $this->value( $author, 'name', '' ) );
			if ( '' === $slug || '' === $name ) {
				continue;
			}

			$books = array();
			foreach ( (array) $this->value( $author, 'books', array() ) as $book ) {
				if ( ! is_array( $book ) ) {
					continue;
				}

				$book_slug = sanitize_title( $this->value( $book, 'slug', '' ) );
				$title     = sanitize_text_field( $this->value( $book, 'title', '' ) );
				$manifest  = esc_url_raw( $this->value( $book, 'manifest_url', '' ) );
				if ( '' === $book_slug || '' === $manifest ) {
					continue;
				}

				$books[] = array(
					'slug'           => $book_slug,
					'title'          => $title ? $title : $book_slug,
					'description'    => sanitize_textarea_field( $this->value( $book, 'description', '' ) ),
					'intro_html'     => wp_kses_post( $this->value( $book, 'intro_html', '' ) ),
					'manifest_url'   => $manifest,
					'chapters_url'   => esc_url_raw( $this->value( $book, 'chapters_url', '' ) ),
					'featured_image' => esc_url_raw( $this->value( $book, 'featured_image', '' ) ),
					'language'       => sanitize_text_field( $this->value( $book, 'language', 'bn-BD' ) ),
				);
			}

			$normalized[] = array(
				'slug'        => $slug,
				'name'        => $name,
				'description' => sanitize_textarea_field( $this->value( $author, 'description', '' ) ),
				'bio_html'    => wp_kses_post( $this->value( $author, 'bio_html', '' ) ),
				'image'       => esc_url_raw( $this->value( $author, 'image', '' ) ),
				'books'       => $books,
			);
		}

		return $normalized;
	}

	private function get_books_catalog() {
		$raw = get_option( self::OPTION_BOOKS_CATALOG, '' );
		if ( '' === trim( (string) $raw ) ) {
			$raw = $this->default_books_catalog_json();
		}

		$decoded = json_decode( (string) $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$decoded = json_decode( $this->default_books_catalog_json(), true );
		}

		return $this->normalize_books_catalog( $decoded );
	}

	private function find_book_author( $slug ) {
		foreach ( $this->get_books_catalog() as $author ) {
			if ( $slug === $author['slug'] ) {
				return $author;
			}
		}

		return null;
	}

	private function find_book_entry( $author_slug, $book_slug ) {
		$author = $this->find_book_author( $author_slug );
		if ( ! is_array( $author ) ) {
			return null;
		}

		foreach ( (array) $author['books'] as $book ) {
			if ( $book_slug === $book['slug'] ) {
				$book['author'] = $author;
				return $book;
			}
		}

		return null;
	}

	private function get_book_manifest( $book ) {
		$url = $this->value( $book, 'manifest_url', '' );
		if ( ! $url ) {
			return new WP_Error( 'book_manifest_missing', 'বইয়ের manifest URL পাওয়া যায়নি।' );
		}

		return $this->get_remote_json( $url, 'books_manifest_' . $url );
	}

	private function get_book_bundle_url( $book, $manifest ) {
		$url = $this->value( $book, 'chapters_url', '' );
		if ( ! $url && is_array( $manifest ) ) {
			$content = $this->value( $manifest, 'content', array() );
			$url     = $this->value( $manifest, 'bundle_url', $this->value( $manifest, 'chapters_url', $this->value( $content, 'bundle_url', '' ) ) );
		}

		return $url;
	}

	private function get_book_chapters_bundle( $book, $manifest = array() ) {
		$url = $this->get_book_bundle_url( $book, $manifest );

		if ( ! $url ) {
			return new WP_Error( 'book_chapters_missing', 'বইয়ের chapters URL পাওয়া যায়নি।' );
		}

		return $this->get_remote_json( $url, 'books_chapters_' . $url );
	}

	private function get_book_chapters( $book, $manifest = array() ) {
		$bundle = $this->get_book_chapters_bundle( $book, $manifest );
		if ( is_wp_error( $bundle ) ) {
			return $bundle;
		}

		if ( isset( $bundle['chapters'] ) && is_array( $bundle['chapters'] ) ) {
			return $bundle['chapters'];
		}

		return is_array( $bundle ) ? $bundle : array();
	}

	private function get_book_chapter_index( $book, $manifest = array() ) {
		if ( is_array( $manifest ) && isset( $manifest['chapters'] ) && is_array( $manifest['chapters'] ) ) {
			return $manifest['chapters'];
		}

		$chapters = $this->get_book_chapters( $book, $manifest );
		return is_wp_error( $chapters ) ? array() : $chapters;
	}

	private function get_book_chapter( $book, $slug, $manifest = array() ) {
		$url = $this->get_book_bundle_url( $book, $manifest );
		$base = $this->get_islam_base_url() . '/';
		if ( 0 === strpos( $url, $base ) ) {
			$key = substr( $url, strlen( $base ) );
			if ( preg_match( '#^(books/[a-z0-9-]+/[a-z0-9-]+)/chapters\.json$#D', $key, $matches ) ) {
				$index = $this->indexed_manifest( $matches[1], 'book-chapters' );
				if ( array( $key ) === ( $index['source_keys'] ?? null ) ) {
					$chapter = $this->indexed_descriptor( $index['chapters'][ $slug ] ?? null );
					if ( is_array( $chapter ) ) {
						return $chapter;
					}
				}
			}
		}

		$chapters = $this->get_book_chapters( $book, $manifest );
		if ( is_wp_error( $chapters ) ) {
			return $chapters;
		}

		foreach ( (array) $chapters as $chapter ) {
			if ( ! is_array( $chapter ) ) {
				continue;
			}
			$chapter_meta = $this->value( $chapter, 'chapter', array() );
			$chapter_slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', '' ) ) );
			if ( $slug === $chapter_slug ) {
				return $chapter;
			}
		}

		return new WP_Error( 'book_chapter_missing', 'এই অধ্যায়টি পাওয়া যায়নি।' );
	}

	private function get_books_current_payload() {
		$view = $this->get_view();

		if ( 'books_index' === $view ) {
			return array( 'authors' => $this->get_books_catalog() );
		}

		if ( 'books_author' === $view ) {
			$author = $this->find_book_author( $this->get_book_author_slug() );
			return $author ? array( 'author' => $author ) : new WP_Error( 'book_author_missing', 'এই লেখক পাওয়া যায়নি।' );
		}

		if ( in_array( $view, array( 'books_book', 'books_chapter' ), true ) ) {
			$book = $this->find_book_entry( $this->get_book_author_slug(), $this->get_book_slug() );
			if ( ! $book ) {
				return new WP_Error( 'book_missing', 'এই বইটি পাওয়া যায়নি।' );
			}

			$manifest = $this->get_book_manifest( $book );
			if ( is_wp_error( $manifest ) ) {
				return $manifest;
			}

			if ( 'books_chapter' === $view ) {
				$chapter = $this->get_book_chapter( $book, $this->get_book_chapter_slug(), $manifest );
				if ( is_wp_error( $chapter ) ) {
					return $chapter;
				}

				return array( 'book' => $book, 'manifest' => $manifest, 'chapter' => $chapter );
			}

			return array( 'book' => $book, 'manifest' => $manifest );
		}

		return array();
	}

	private function render_books_index() {
		$catalog = $this->get_books_catalog();
		?>
		<article class="ss-islam-shell ss-books-shell">
			<?php $this->render_books_breadcrumbs( array() ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Virtual Books', 'islam' ); ?></p>
				<h1><?php echo esc_html( $this->get_books_title() ); ?></h1>
				<p><?php echo esc_html( $this->get_books_description() ); ?></p>
			</header>
			<div class="ss-islam-grid ss-books-author-grid">
				<?php foreach ( $catalog as $author ) : ?>
					<a class="ss-islam-card ss-books-author-card" href="<?php echo esc_url( $this->get_books_author_url( $author['slug'] ) ); ?>">
						<strong><?php echo esc_html( $author['name'] ); ?></strong>
						<span><?php echo esc_html( $this->trim_words( $author['description'], 28 ) ); ?></span>
						<em><?php echo esc_html( $this->bn_number( count( (array) $author['books'] ) ) ); ?> <?php esc_html_e( 'টি বই', 'islam' ); ?></em>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}

	private function render_books_author() {
		$author = $this->find_book_author( $this->get_book_author_slug() );
		if ( ! $author ) {
			$this->render_not_found( new WP_Error( 'book_author_missing', 'এই লেখক পাওয়া যায়নি।' ) );
			return;
		}
		?>
		<article class="ss-islam-shell ss-books-shell">
			<?php $this->render_books_breadcrumbs( array( $author['name'] ) ); ?>
			<header class="ss-islam-hero ss-books-author-head">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Author', 'islam' ); ?></p>
				<h1><?php echo esc_html( $author['name'] ); ?></h1>
				<p><?php echo esc_html( $author['description'] ); ?></p>
			</header>
			<?php if ( ! empty( $author['bio_html'] ) ) : ?>
				<section class="ss-islam-intro"><?php echo wp_kses_post( $author['bio_html'] ); ?></section>
			<?php endif; ?>
			<div class="ss-islam-grid ss-books-book-grid">
				<?php foreach ( (array) $author['books'] as $book ) : ?>
					<a class="ss-islam-card ss-books-book-card" href="<?php echo esc_url( $this->get_book_url( $author['slug'], $book['slug'] ) ); ?>">
						<strong><?php echo esc_html( $book['title'] ); ?></strong>
						<span><?php echo esc_html( $this->trim_words( $book['description'], 30 ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}

	private function render_books_book() {
		$payload = $this->get_books_current_payload();
		if ( is_wp_error( $payload ) ) {
			$this->render_not_found( $payload );
			return;
		}

		$book     = $payload['book'];
		$author   = $book['author'];
		$manifest = is_array( $payload['manifest'] ) ? $payload['manifest'] : array();
		$title    = $this->book_title( $book, $manifest );
		$image    = $this->book_featured_image( $book, $manifest );
		$chapters = $this->get_book_chapter_index( $book, $manifest );
		?>
		<article class="ss-islam-shell ss-books-shell">
			<?php $this->render_books_breadcrumbs( array( array( 'label' => $author['name'], 'url' => $this->get_books_author_url( $author['slug'] ) ), $title ) ); ?>
			<?php $this->render_book_cover( $image, $title ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Book', 'islam' ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $author['name'] ); ?></p>
			</header>
			<?php $this->render_share_copy_tools( $title, array() ); ?>
			<section class="ss-islam-intro">
				<?php echo wp_kses_post( $this->book_intro_html( $book, $manifest ) ); ?>
			</section>
			<?php $this->render_books_toc( $this->value( $manifest, 'toc', array() ) ); ?>
			<?php if ( $chapters ) : ?>
				<section class="ss-books-chapters">
					<h2><?php esc_html_e( 'অধ্যায়সমূহ', 'islam' ); ?></h2>
					<div class="ss-books-chapter-list">
						<?php foreach ( $chapters as $index => $chapter ) : ?>
							<?php $chapter_meta = $this->value( $chapter, 'chapter', array() ); $chapter_slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', 'chapter-' . ( $index + 1 ) ) ) ); ?>
							<a class="ss-books-chapter-card" href="<?php echo esc_url( $this->get_book_chapter_url( $author['slug'], $book['slug'], $chapter_slug ) ); ?>">
								<span><?php echo esc_html( $this->bn_number( $index + 1 ) ); ?></span>
								<strong><?php echo esc_html( $this->chapter_title( $chapter, $index + 1 ) ); ?></strong>
							</a>
						<?php endforeach; ?>
					</div>
				</section>
			<?php else : ?>
				<section class="ss-islam-panel ss-books-content entry-content">
					<?php echo $this->book_content_html( $this->value( $manifest, 'content_html', '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</section>
				<?php $this->render_books_reading_navigation( $author, $book, $manifest, array() ); ?>
				<?php $this->render_books_suggestions( $author['slug'], $book['slug'] ); ?>
			<?php endif; ?>
		</article>
		<?php
	}

	private function render_books_chapter() {
		$payload = $this->get_books_current_payload();
		if ( is_wp_error( $payload ) ) {
			$this->render_not_found( $payload );
			return;
		}

		$book     = $payload['book'];
		$author   = $book['author'];
		$manifest = is_array( $payload['manifest'] ) ? $payload['manifest'] : array();
		$chapter  = is_array( $payload['chapter'] ) ? $payload['chapter'] : array();
		$title    = $this->chapter_title( $chapter, $this->get_book_chapter_position( $book, $manifest, $chapter ) );
		$content_data = $this->value( $chapter, 'content', array() );
		$seo_data     = $this->value( $chapter, 'seo', array() );
		$content      = $this->value( $chapter, 'content_html', $this->value( $chapter, 'html', $this->value( $content_data, 'html', $this->value( $chapter, 'content', '' ) ) ) );
		$image        = $this->value( $chapter, 'featured_image', $this->value( $seo_data, 'og_image', $this->book_featured_image( $book, $manifest ) ) );
		?>
		<article class="ss-islam-shell ss-books-shell">
			<?php $this->render_books_breadcrumbs( array( array( 'label' => $author['name'], 'url' => $this->get_books_author_url( $author['slug'] ) ), array( 'label' => $this->book_title( $book, $manifest ), 'url' => $this->get_book_url( $author['slug'], $book['slug'] ) ), $title ) ); ?>
			<?php $this->render_book_cover( $image, $title ); ?>
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php echo esc_html( $this->book_title( $book, $manifest ) ); ?></p>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $author['name'] ); ?></p>
			</header>
			<?php $this->render_share_copy_tools( $title, array() ); ?>
			<?php $this->render_books_toc( $this->value( $chapter, 'toc', array() ) ); ?>
			<section class="ss-islam-panel ss-books-content entry-content">
				<?php echo $this->book_content_html( $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</section>
			<?php $this->render_books_reading_navigation( $author, $book, $manifest, $chapter ); ?>
			<?php $this->render_books_suggestions( $author['slug'], $book['slug'] ); ?>
		</article>
		<?php
	}

	/**
	 * Book source files may contain inline colour and background declarations.
	 * Retain their semantic HTML while leaving visual treatment to the active theme.
	 */
	private function book_content_html( $content ) {
		$content = wp_kses_post( (string) $content );
		$content = preg_replace( '/\sstyle\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content );
		$content = preg_replace( '/\s(?:bgcolor|background|color)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content );

		return is_string( $content ) ? $this->apply_internal_links_to_html( $content, 'books' ) : '';
	}

	private function get_book_chapter_position( $book, $manifest, $current_chapter ) {
		$current_meta = $this->value( $current_chapter, 'chapter', array() );
		$current_slug = sanitize_title( $this->value( $current_chapter, 'slug', $this->value( $current_meta, 'slug', '' ) ) );
		foreach ( array_values( (array) $this->get_book_chapter_index( $book, $manifest ) ) as $index => $chapter ) {
			$chapter_meta = $this->value( $chapter, 'chapter', array() );
			$chapter_slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', '' ) ) );
			if ( $current_slug && $current_slug === $chapter_slug ) {
				return $index + 1;
			}
		}

		return 1;
	}

	/**
	 * Keeps a reader moving through a book first, then to the next available book.
	 */
	private function render_books_reading_navigation( $author, $book, $manifest, $current_chapter ) {
		$chapters     = array_values( (array) $this->get_book_chapter_index( $book, $manifest ) );
		$current_slug = sanitize_title( $this->value( $current_chapter, 'slug', $this->value( $this->value( $current_chapter, 'chapter', array() ), 'slug', '' ) ) );
		$current_key  = null;

		foreach ( (array) $chapters as $index => $chapter ) {
			$chapter_meta = $this->value( $chapter, 'chapter', array() );
			$chapter_slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', '' ) ) );
			if ( $chapter_slug === $current_slug ) {
				$current_key = $index;
				break;
			}
		}

		$next_chapter = null;
		if ( null !== $current_key && isset( $chapters[ $current_key + 1 ] ) && is_array( $chapters[ $current_key + 1 ] ) ) {
			$next_chapter = $chapters[ $current_key + 1 ];
		}

		$next_book = null;
		if ( ! $next_chapter ) {
			$next_book = $this->get_next_book_entry( $author['slug'], $book['slug'] );
		}

		if ( ! $next_chapter && ! $next_book ) {
			return;
		}
		?>
		<nav class="ss-books-reading-nav" aria-label="<?php esc_attr_e( 'পড়ার ধারাবাহিকতা', 'islam' ); ?>">
			<?php if ( $next_chapter ) : ?>
				<?php $next_meta = $this->value( $next_chapter, 'chapter', array() ); $next_slug = sanitize_title( $this->value( $next_chapter, 'slug', $this->value( $next_meta, 'slug', '' ) ) ); ?>
				<a href="<?php echo esc_url( $this->get_book_chapter_url( $author['slug'], $book['slug'], $next_slug ) ); ?>">
					<span><?php esc_html_e( 'পরের অধ্যায়', 'islam' ); ?></span>
					<strong><?php echo esc_html( $this->chapter_title( $next_chapter, (int) $current_key + 2 ) ); ?></strong>
				</a>
			<?php else : ?>
				<?php if ( $next_book ) : ?>
					<a href="<?php echo esc_url( $this->get_book_url( $next_book['author']['slug'], $next_book['slug'] ) ); ?>">
						<span><?php esc_html_e( 'পরের বই', 'islam' ); ?></span>
						<strong><?php echo esc_html( $next_book['title'] ); ?></strong>
					</a>
				<?php endif; ?>
			<?php endif; ?>
		</nav>
		<?php
	}

	private function get_next_book_entry( $author_slug, $book_slug ) {
		$books = array();
		foreach ( $this->get_books_catalog() as $author ) {
			foreach ( (array) $author['books'] as $book ) {
				$book['author'] = $author;
				$books[]        = $book;
			}
		}

		foreach ( $books as $index => $candidate ) {
			if ( $candidate['author']['slug'] === $author_slug && $candidate['slug'] === $book_slug ) {
				return isset( $books[ $index + 1 ] ) ? $books[ $index + 1 ] : null;
			}
		}

		return null;
	}

	private function render_books_suggestions( $current_author_slug, $current_book_slug ) {
		$suggestions = array();
		foreach ( $this->get_books_catalog() as $author ) {
			foreach ( (array) $author['books'] as $book ) {
				if ( $author['slug'] === $current_author_slug && $book['slug'] === $current_book_slug ) {
					continue;
				}
				$book['author'] = $author;
				$suggestions[]  = $book;
				if ( 3 === count( $suggestions ) ) {
					break 2;
				}
			}
		}

		if ( empty( $suggestions ) ) {
			return;
		}
		?>
		<section class="ss-books-suggestions" aria-label="<?php esc_attr_e( 'আরও বই', 'islam' ); ?>">
			<h2><?php esc_html_e( 'আরও বই', 'islam' ); ?></h2>
			<div class="ss-islam-grid ss-books-book-grid">
				<?php foreach ( $suggestions as $suggestion ) : ?>
					<a class="ss-islam-card ss-books-book-card" href="<?php echo esc_url( $this->get_book_url( $suggestion['author']['slug'], $suggestion['slug'] ) ); ?>">
						<strong><?php echo esc_html( $suggestion['title'] ); ?></strong>
						<span><?php echo esc_html( $suggestion['author']['name'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	private function render_books_toc( $toc ) {
		if ( empty( $toc ) || ! is_array( $toc ) ) {
			return;
		}
		?>
		<section class="ss-books-toc ss-spp-no-print">
			<div class="ss-books-toc-head">
				<h2><?php esc_html_e( 'সূচিপত্র', 'islam' ); ?></h2>
				<button type="button" data-ss-islam-action="toggle-list"><?php esc_html_e( 'Hide', 'islam' ); ?></button>
			</div>
			<ol>
				<?php foreach ( $toc as $item ) : ?>
					<?php
					$label  = is_array( $item ) ? $this->value( $item, 'title', $this->value( $item, 'label', '' ) ) : (string) $item;
					$target = is_array( $item ) ? $this->value( $item, 'id', $this->value( $item, 'anchor', '' ) ) : '';
					?>
					<?php if ( '' !== trim( (string) $label ) ) : ?>
						<li>
							<?php if ( $target ) : ?>
								<a href="#<?php echo esc_attr( sanitize_title( $target ) ); ?>"><?php echo esc_html( $label ); ?></a>
							<?php else : ?>
								<span><?php echo esc_html( $label ); ?></span>
							<?php endif; ?>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
	}

	private function render_book_cover( $image, $alt ) {
		if ( ! $image ) {
			return;
		}
		?>
		<figure class="ss-books-cover">
			<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="eager">
		</figure>
		<?php
	}

	private function render_books_breadcrumbs( $parts ) {
		$crumbs = array(
			array(
				'label' => $this->get_books_title(),
				'url'   => $this->get_books_url(),
			),
		);
		foreach ( (array) $parts as $part ) {
			$crumbs[] = $part;
		}
		$this->render_breadcrumbs_from_root( $crumbs, $this->get_books_title(), $this->get_books_url() );
	}

	private function render_breadcrumbs_from_root( $parts, $root_label, $root_url ) {
		?>
		<nav class="ss-islam-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'islam' ); ?>">
			<a href="<?php echo esc_url( $root_url ); ?>"><?php echo esc_html( $root_label ); ?></a>
			<?php foreach ( $parts as $part ) : ?>
				<?php
				$label = is_array( $part ) ? $this->value( $part, 'label', '' ) : $part;
				$url   = is_array( $part ) ? $this->normalize_virtual_url( $this->value( $part, 'url', '' ) ) : '';
				if ( $label === $root_label && $url === $root_url ) {
					continue;
				}
				?>
				<?php if ( $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php else : ?>
					<span><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	private function get_books_author_url( $author_slug ) {
		return $this->get_root_home_url( $this->get_books_route_base() . sanitize_title( $author_slug ) . '/' );
	}

	private function get_book_url( $author_slug, $book_slug ) {
		return $this->get_root_home_url( $this->get_books_route_base() . sanitize_title( $author_slug ) . '/' . sanitize_title( $book_slug ) . '/' );
	}

	private function get_book_chapter_url( $author_slug, $book_slug, $chapter_slug ) {
		return $this->get_root_home_url( $this->get_books_route_base() . sanitize_title( $author_slug ) . '/' . sanitize_title( $book_slug ) . '/' . sanitize_title( $chapter_slug ) . '/' );
	}

	private function book_title( $book, $manifest = array() ) {
		$book_meta = $this->value( $manifest, 'book', array() );
		return sanitize_text_field( $this->value( $manifest, 'title', $this->value( $manifest, 'title_bn', $this->value( $book_meta, 'title', $this->value( $book, 'title', 'বই' ) ) ) ) );
	}

	private function book_description( $book, $manifest = array() ) {
		$book_meta = $this->value( $manifest, 'book', array() );
		$seo_meta  = $this->value( $manifest, 'seo', array() );
		return trim( (string) $this->value( $manifest, 'description', $this->value( $manifest, 'excerpt', $this->value( $book_meta, 'description', $this->value( $seo_meta, 'meta_description', $this->value( $book, 'description', '' ) ) ) ) ) );
	}

	private function book_intro_html( $book, $manifest = array() ) {
		$book_meta = $this->value( $manifest, 'book', array() );
		$html      = $this->value( $manifest, 'intro_html', $this->value( $book_meta, 'intro_html', $this->value( $book, 'intro_html', '' ) ) );
		if ( '' !== trim( (string) $html ) ) {
			return wp_kses_post( $html );
		}

		$description = $this->book_description( $book, $manifest );
		return '' === $description ? '' : '<p>' . esc_html( $description ) . '</p>';
	}

	private function book_featured_image( $book, $manifest = array() ) {
		$media = $this->value( $manifest, 'media', array() );
		$seo   = $this->value( $manifest, 'seo', array() );
		return esc_url_raw( $this->value( $manifest, 'featured_image', $this->value( $manifest, 'image', $this->value( $media, 'featured_image', $this->value( $seo, 'og_image', $this->value( $book, 'featured_image', '' ) ) ) ) ) );
	}

	private function chapter_title( $chapter, $fallback_number ) {
		$chapter_meta = $this->value( $chapter, 'chapter', array() );
		return sanitize_text_field( $this->value( $chapter, 'title', $this->value( $chapter, 'title_bn', $this->value( $chapter_meta, 'title', 'অধ্যায় ' . $this->bn_number( $fallback_number ) ) ) ) );
	}

	private function get_books_sitemap_urls() {
		if ( ! $this->books_enabled() || ! absint( get_option( self::OPTION_BOOKS_SITEMAP, 1 ) ) ) {
			return array();
		}

		$urls = array( $this->get_books_url() );
		foreach ( $this->get_books_catalog() as $author ) {
			$urls[] = $this->get_books_author_url( $author['slug'] );
			foreach ( (array) $author['books'] as $book ) {
				$urls[]    = $this->get_book_url( $author['slug'], $book['slug'] );
				$manifest = $this->get_book_manifest( $book );
				if ( is_wp_error( $manifest ) ) {
					continue;
				}
				$chapters = $this->get_book_chapter_index( $book, $manifest );
				foreach ( (array) $chapters as $index => $chapter ) {
					$chapter_meta = $this->value( $chapter, 'chapter', array() );
					$slug = sanitize_title( $this->value( $chapter, 'slug', $this->value( $chapter_meta, 'slug', 'chapter-' . ( $index + 1 ) ) ) );
					$urls[] = $this->get_book_chapter_url( $author['slug'], $book['slug'], $slug );
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}
}
