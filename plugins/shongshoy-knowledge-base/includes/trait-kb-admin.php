<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbAdmin {
	public function admin_menu() {
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			__( 'Shongshoy KB Settings', 'shongshoy-kb' ),
			__( 'KB Settings', 'shongshoy-kb' ),
			'manage_options',
			'shongshoy-kb-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function admin_bar_edit_link( $wp_admin_bar ) {
		if ( is_admin() || ! is_user_logged_in() ) {
			return;
		}
		$this->prepare_route();
		if ( empty( $this->route['post'] ) || ! $this->route['post'] instanceof WP_Post || ! current_user_can( 'edit_post', $this->route['post']->ID ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'edit',
				'title' => 'Edit Knowledge Base Article',
				'href'  => get_edit_post_link( $this->route['post']->ID ),
			)
		);
	}

	public function register_settings() {
		register_setting( 'ss_kb_settings_group', self::OPTION, array( $this, 'sanitize_settings' ) );
	}

	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$defaults = $this->defaults();
		$previous = $this->settings();
		$out = array();
		$out['base_slug']              = sanitize_title( $input['base_slug'] ?? $defaults['base_slug'] );
		$out['legacy_slugs']           = sanitize_text_field( $input['legacy_slugs'] ?? $defaults['legacy_slugs'] );
		$out['hidden_root_slugs']      = sanitize_text_field( $input['hidden_root_slugs'] ?? $defaults['hidden_root_slugs'] );
		$out['enable_legacy_redirect'] = empty( $input['enable_legacy_redirect'] ) ? 0 : 1;
		$out['language_routes']        = empty( $input['language_routes'] ) ? 0 : 1;
		$out['languages']              = sanitize_text_field( $input['languages'] ?? $defaults['languages'] );
		$out['breadcrumb_home_label']  = sanitize_text_field( $input['breadcrumb_home_label'] ?? $previous['breadcrumb_home_label'] ?? $defaults['breadcrumb_home_label'] );
		$out['archive_title']          = sanitize_text_field( $input['archive_title'] ?? $previous['archive_title'] ?? $defaults['archive_title'] );
		$out['archive_intro']          = sanitize_textarea_field( $input['archive_intro'] ?? $previous['archive_intro'] ?? $defaults['archive_intro'] );
		$out['search_placeholder']     = sanitize_text_field( $input['search_placeholder'] ?? $previous['search_placeholder'] ?? $defaults['search_placeholder'] );
		$out['archive_copy']           = $this->sanitize_archive_copy( $input['archive_copy'] ?? array(), $out, $previous['archive_copy'] ?? $defaults['archive_copy'] );
		$out['posts_order']            = in_array( $input['posts_order'] ?? '', array( 'menu_title', 'date_desc', 'date_asc' ), true ) ? $input['posts_order'] : 'menu_title';
		$out['section_post_limit']     = max( -1, (int) ( $input['section_post_limit'] ?? $defaults['section_post_limit'] ) );
		$out['layout_max_width']       = min( 1800, max( 960, (int) ( $input['layout_max_width'] ?? $defaults['layout_max_width'] ) ) );
		$out['sidebar_width']          = min( 520, max( 260, (int) ( $input['sidebar_width'] ?? $defaults['sidebar_width'] ) ) );
		$out['layout_gap']             = min( 60, max( 8, (int) ( $input['layout_gap'] ?? $defaults['layout_gap'] ) ) );
		$out['outer_padding']          = min( 60, max( 0, (int) ( $input['outer_padding'] ?? $defaults['outer_padding'] ) ) );
		$out['hero_padding']           = min( 72, max( 14, (int) ( $input['hero_padding'] ?? $defaults['hero_padding'] ) ) );
		$out['article_title_size']     = min( 52, max( 24, (int) ( $input['article_title_size'] ?? $defaults['article_title_size'] ) ) );
		$out['content_font_size']      = min( 24, max( 15, (int) ( $input['content_font_size'] ?? $defaults['content_font_size'] ) ) );
		$out['content_line_height']    = min( 2.2, max( 1.45, (float) ( $input['content_line_height'] ?? $defaults['content_line_height'] ) ) );
		$out['card_title_size']        = min( 28, max( 15, (int) ( $input['card_title_size'] ?? $defaults['card_title_size'] ) ) );
		$out['sidebar_title_size']     = min( 28, max( 15, (int) ( $input['sidebar_title_size'] ?? $defaults['sidebar_title_size'] ) ) );
		$out['sidebar_item_size']      = min( 22, max( 13, (int) ( $input['sidebar_item_size'] ?? $defaults['sidebar_item_size'] ) ) );
		$out['search_font_size']       = min( 22, max( 14, (int) ( $input['search_font_size'] ?? $defaults['search_font_size'] ) ) );
		$out['featured_image_mode']    = in_array( $input['featured_image_mode'] ?? '', array( 'ratio', 'natural' ), true ) ? $input['featured_image_mode'] : $defaults['featured_image_mode'];
		$out['featured_image_ratio']   = in_array( $input['featured_image_ratio'] ?? '', array( '1024x550', '1024x600', '16x9', '3x2', '4x3', '1x1', '21x9' ), true ) ? $input['featured_image_ratio'] : $defaults['featured_image_ratio'];
		$out['featured_image_fit']     = in_array( $input['featured_image_fit'] ?? '', array( 'cover', 'contain' ), true ) ? $input['featured_image_fit'] : $defaults['featured_image_fit'];
		$out['featured_image_max_height'] = min( 900, max( 240, (int) ( $input['featured_image_max_height'] ?? $defaults['featured_image_max_height'] ) ) );
		$out['footnote_indent']        = min( 90, max( 0, (int) ( $input['footnote_indent'] ?? $defaults['footnote_indent'] ) ) );
		$out['card_post_count']        = min( 12, max( 0, (int) ( $input['card_post_count'] ?? $defaults['card_post_count'] ) ) );
		$out['sidebar_post_count']     = min( 20, max( 0, (int) ( $input['sidebar_post_count'] ?? $defaults['sidebar_post_count'] ) ) );
		foreach ( array( 'show_search', 'show_breadcrumbs', 'show_sidebar', 'show_section_count', 'show_icons', 'show_card_posts', 'show_sidebar_posts', 'sidebar_collapsible', 'expand_current_branch', 'show_about_article', 'show_author', 'show_reading_time', 'show_share_buttons', 'show_comments', 'show_toc', 'show_related', 'show_adjacent', 'show_updated_date', 'enable_sitemap' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		$out['category_icons'] = sanitize_textarea_field( $input['category_icons'] ?? $defaults['category_icons'] );
		$out['meta_description'] = sanitize_textarea_field( $input['meta_description'] ?? $defaults['meta_description'] );
		$out['schema_enabled'] = empty( $input['schema_enabled'] ) ? 0 : 1;
		$out['schema_copy'] = $this->sanitize_schema_copy( $input['schema_copy'] ?? array(), $previous['schema_copy'] ?? $defaults['schema_copy'] );
		$route_keys = array( 'base_slug', 'legacy_slugs', 'hidden_root_slugs', 'enable_legacy_redirect', 'language_routes', 'languages' );
		foreach ( $route_keys as $route_key ) {
			if ( (string) ( $previous[ $route_key ] ?? '' ) !== (string) ( $out[ $route_key ] ?? '' ) ) {
				update_option( 'ss_kb_needs_rewrite_flush', 1, false );
				break;
			}
		}
		$this->settings_cache = $out;
		return $out;
	}

	private function sanitize_archive_copy( $input, array $legacy, $previous ) {
		$input    = is_array( $input ) ? $input : array();
		$previous = is_array( $previous ) ? $previous : array();
		$keys     = array_merge( array( 'archive_title', 'archive_intro', 'breadcrumb_home_label', 'search_placeholder' ), array_keys( $this->interface_copy_defaults( 'default' ) ) );
		$out      = array();
		foreach ( $this->copy_language_keys( $legacy ) as $lang ) {
			foreach ( $keys as $key ) {
				$fallback = $previous[ $lang ][ $key ] ?? $previous['default'][ $key ] ?? $legacy[ $key ] ?? '';
				$value    = $input[ $lang ][ $key ] ?? $fallback;
				$out[ $lang ][ $key ] = 'archive_intro' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}
			$seo_description = $input[ $lang ]['archive_seo_description'] ?? $previous[ $lang ]['archive_seo_description'] ?? '';
			$out[ $lang ]['archive_seo_description'] = is_string( $seo_description ) ? sanitize_textarea_field( $seo_description ) : '';
		}
		if ( empty( $out['default'] ) ) {
			foreach ( $keys as $key ) {
				$out['default'][ $key ] = 'archive_intro' === $key ? sanitize_textarea_field( $legacy[ $key ] ?? '' ) : sanitize_text_field( $legacy[ $key ] ?? '' );
			}
		}
		return $out;
	}

	private function copy_language_keys( array $settings = array() ) {
		return $this->archive_copy_language_keys( $settings );
	}

	private function sanitize_schema_copy( $input, $previous ) {
		$input    = is_array( $input ) ? $input : array();
		$previous = is_array( $previous ) ? $previous : array();
		$keys     = array( 'name', 'description', 'genre', 'audience', 'learning_resource_type', 'educational_level' );
		$out      = array();
		foreach ( $this->schema_language_keys( $this->settings() ) as $lang ) {
			foreach ( $keys as $key ) {
				$value = $input[ $lang ][ $key ] ?? $previous[ $lang ][ $key ] ?? '';
				$out[ $lang ][ $key ] = sanitize_textarea_field( $value );
			}
		}
		return $out;
	}

	public function render_settings_page() {
		$settings = $this->settings();
		echo '<div class="wrap ss-kb-admin-wrap"><style>
		.ss-kb-admin-wrap{max-width:1180px}.ss-kb-admin-hero{margin:18px 0 20px;padding:22px 26px;border:1px solid #dbe5ee;border-radius:14px;background:linear-gradient(135deg,#eef8fd,#fff);box-shadow:0 12px 32px rgba(15,23,42,.06)}.ss-kb-admin-hero h1{margin:0 0 8px;font-size:30px}.ss-kb-admin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.ss-kb-admin-card{padding:20px 22px;border:1px solid #dbe5ee;border-radius:14px;background:#fff;box-shadow:0 10px 26px rgba(15,23,42,.045)}.ss-kb-admin-card h2{margin:0 0 14px;padding-bottom:10px;border-bottom:1px solid #edf2f7;font-size:19px}.ss-kb-admin-card table.form-table{margin-top:0}.ss-kb-admin-card .form-table th{width:210px;padding:14px 10px 14px 0}.ss-kb-admin-card .form-table td{padding:10px 0}.ss-kb-admin-card input[type=number]{width:120px}.ss-kb-admin-card textarea{min-height:96px}.ss-kb-admin-wide{grid-column:1/-1}.ss-kb-copy-fieldset{display:grid;gap:10px}.ss-kb-copy-label{display:grid;gap:4px}.ss-kb-copy-label span{font-weight:600;color:#475569}.ss-kb-copy-label input,.ss-kb-copy-label textarea{max-width:100%}.ss-kb-admin-actions{position:sticky;bottom:0;margin-top:18px;padding:14px 18px;border:1px solid #dbe5ee;border-radius:14px;background:rgba(255,255,255,.92);backdrop-filter:blur(8px)}@media(max-width:960px){.ss-kb-admin-grid{grid-template-columns:1fr}.ss-kb-admin-card .form-table th{width:auto;display:block;padding-bottom:0}.ss-kb-admin-card .form-table td{display:block}}
		</style>';
		echo '<div class="ss-kb-admin-hero"><h1>Shongshoy Knowledge Base</h1>';
		echo '<p>এই প্লাগিনটি আপনার বর্তমান <code>knowledgebase</code> পোস্ট ও <code>knowledgebase_cat</code> ক্যাটাগরি ব্যবহার করে দ্রুত, হালকা ও কাস্টমাইজযোগ্য <code>/kb/</code> জ্ঞানকোষ তৈরি করে।</p></div>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'ss_kb_settings_group' );
		echo '<div class="ss-kb-admin-grid">';

		echo '<section class="ss-kb-admin-card"><h2>Routes & Language</h2><table class="form-table" role="presentation">';
		$this->field_text( 'base_slug', 'Main slug', $settings['base_slug'], 'যেমন: kb' );
		$this->field_text( 'legacy_slugs', 'Legacy slugs', $settings['legacy_slugs'], 'কমা দিয়ে লিখুন। যেমন: shongshoy-knowledge-base' );
		$this->field_text( 'hidden_root_slugs', 'Hidden root category slugs', $settings['hidden_root_slugs'], 'BasePress wrapper/root category slug. যেমন: shongshoy-knowledgebase' );
		$this->field_checkbox( 'enable_legacy_redirect', 'Legacy URL redirect', $settings['enable_legacy_redirect'] );
		$this->field_checkbox( 'language_routes', 'Language routes', $settings['language_routes'] );
		$this->field_text( 'languages', 'Language prefixes', $settings['languages'], 'যেমন: en,hi। Polylang সক্রিয় থাকলে এখানকার prefix-এর সঙ্গে Polylang-এ সক্রিয় ভাষা মিলতে হবে।' );
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card"><h2>Archive Copy</h2><table class="form-table" role="presentation">';
		$this->field_archive_copy( $settings );
		echo '<tr><th scope="row">Posts order</th><td><select name="' . esc_attr( self::OPTION ) . '[posts_order]">';
		foreach ( array( 'menu_title' => 'Menu order + title', 'date_desc' => 'Newest first', 'date_asc' => 'Oldest first' ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $settings['posts_order'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Categories reordered through Article Order use their saved serials.', 'shongshoy-kb' ) . '</p></td></tr>';
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card ss-kb-admin-wide"><h2>Layout & Design</h2><table class="form-table" role="presentation">';
		$this->field_number( 'layout_max_width', 'Layout max width (px)', $settings['layout_max_width'] );
		$this->field_number( 'sidebar_width', 'Sidebar width (px)', $settings['sidebar_width'] );
		$this->field_number( 'layout_gap', 'Content/sidebar gap (px)', $settings['layout_gap'] );
		$this->field_number( 'outer_padding', 'Outer padding (px)', $settings['outer_padding'] );
		$this->field_number( 'hero_padding', 'Hero/header padding (px)', $settings['hero_padding'] );
		$this->field_number( 'footnote_indent', 'Footnote/reference indent (px)', $settings['footnote_indent'] );
		$this->field_number( 'card_post_count', 'Posts inside category cards', $settings['card_post_count'] );
		$this->field_number( 'sidebar_post_count', 'Posts inside sidebar category', $settings['sidebar_post_count'] );
		$this->field_number( 'section_post_limit', 'Section post limit', $settings['section_post_limit'] );
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card"><h2>Typography</h2><table class="form-table" role="presentation">';
		$this->field_number( 'article_title_size', 'Article title size (px)', $settings['article_title_size'] );
		$this->field_number( 'content_font_size', 'Content font size (px)', $settings['content_font_size'] );
		$this->field_number( 'content_line_height', 'Content line height', $settings['content_line_height'], '0.05' );
		$this->field_number( 'card_title_size', 'Category card title (px)', $settings['card_title_size'] );
		$this->field_number( 'sidebar_title_size', 'Sidebar title size (px)', $settings['sidebar_title_size'] );
		$this->field_number( 'sidebar_item_size', 'Sidebar item size (px)', $settings['sidebar_item_size'] );
		$this->field_number( 'search_font_size', 'Search font size (px)', $settings['search_font_size'] );
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card"><h2>Featured Image</h2><table class="form-table" role="presentation">';
		$this->field_select( 'featured_image_mode', 'Image mode', $settings['featured_image_mode'], array( 'ratio' => 'Controlled ratio', 'natural' => 'Natural image height' ), 'Controlled ratio prevents tall images from creating large blank space.' );
		$this->field_select( 'featured_image_ratio', 'Image ratio', $settings['featured_image_ratio'], array( '1024x550' => '1024:550 - Shongshoy wide', '1024x600' => '1024:600 - Shongshoy tall', '16x9' => '16:9', '3x2' => '3:2', '4x3' => '4:3', '1x1' => '1:1', '21x9' => '21:9 wide' ) );
		$this->field_select( 'featured_image_fit', 'Image fit', $settings['featured_image_fit'], array( 'cover' => 'Cover/crop neatly', 'contain' => 'Contain full image' ) );
		$this->field_number( 'featured_image_max_height', 'Max image height (px)', $settings['featured_image_max_height'] );
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card"><h2>Modules & Integrations</h2><table class="form-table" role="presentation">';
		foreach ( array(
			'show_search'        => 'Show search',
			'show_breadcrumbs'   => 'Show breadcrumbs',
			'show_sidebar'       => 'Show sidebar',
			'show_section_count' => 'Show section count',
			'show_icons'         => 'Show lightweight icons',
			'show_card_posts'    => 'Show post list inside category cards',
			'show_sidebar_posts' => 'Show post list inside sidebar categories',
			'sidebar_collapsible'=> 'Collapsible sidebar category tree',
			'expand_current_branch' => 'Auto expand current category branch',
			'show_about_article' => 'Show About This Article section',
			'show_author'        => 'Show author name',
			'show_reading_time'  => 'Show reading time',
			'show_share_buttons' => 'Show SS Share & Print Pro buttons',
			'show_comments'      => 'Show comments section',
			'show_toc'           => 'Show article TOC',
				'show_related'       => 'Show related articles',
				'show_adjacent'      => 'Show previous/next',
				'show_updated_date'  => 'Show updated date',
				'enable_sitemap'     => 'Enable KB XML sitemap',
			) as $key => $label ) {
				$this->field_checkbox( $key, $label, $settings[ $key ] );
			}
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card ss-kb-admin-wide"><h2>Category Icons & SEO</h2><table class="form-table" role="presentation">';
		$this->field_textarea( 'category_icons', 'Category icons', $settings['category_icons'] );
		echo '<tr><th></th><td><p class="description">প্রতি লাইনে লিখুন: <code>category-slug=আইকন</code>। যেমন <code>logic-and-reasoning=⚖</code> বা <code>123=✦</code>। আইকন না দিলে ডিফল্ট চিহ্ন দেখাবে।</p></td></tr>';
		$this->field_textarea( 'meta_description', 'Default meta description', $settings['meta_description'] );
		echo '</table></section>';

		echo '<section class="ss-kb-admin-card ss-kb-admin-wide"><h2>Knowledge Base Schema</h2><p class="description">This WebPage JSON-LD is owned by the Knowledge Base plugin and is emitted only on KB routes. It does not affect ordinary posts or Opinions.</p><table class="form-table" role="presentation">';
		$this->field_checkbox( 'schema_enabled', 'Enable Knowledge Base schema', $settings['schema_enabled'] );
		$this->field_schema_copy( $settings );
		echo '</table></section>';
		echo '</div>';
		echo '<div class="ss-kb-admin-actions">';
		submit_button();
		echo '</div>';
		echo '</form>';
		echo '</div>';
	}

	private function field_archive_copy( array $settings ) {
		$copy = isset( $settings['archive_copy'] ) && is_array( $settings['archive_copy'] ) ? $settings['archive_copy'] : array();
		$labels = array(
			'default' => 'Default',
			'bn'      => 'বাংলা',
			'en'      => 'English',
			'hi'      => 'हिन्दी',
		);
		$copy_keys = array_merge( array( 'archive_title', 'archive_intro', 'breadcrumb_home_label', 'search_placeholder' ), array_keys( $this->interface_copy_defaults( 'default' ) ) );
		$labels_by_key = array(
			'archive_kicker' => 'Archive kicker', 'home_label' => 'Home label', 'subsections_label' => 'Subsections heading', 'articles_label' => 'Articles heading',
			'search_label' => 'Search heading', 'search_button_label' => 'Search button', 'no_results_label' => 'No-results message',
			'count_label' => 'Article-count label', 'published_label' => 'Published label', 'author_label' => 'Author label',
			'reading_label' => 'Reading-time label', 'previous_label' => 'Previous link', 'next_label' => 'Next link',
			'related_label' => 'Related heading', 'toc_label' => 'Table-of-contents label', 'open_close_label' => 'Tree toggle label',
			'article_kicker' => 'Article kicker', 'section_kicker' => 'Section kicker', 'no_suggestions_label' => 'No-suggestions message',
		);
		foreach ( $this->copy_language_keys() as $lang ) {
			$lang_label = $labels[ $lang ] ?? strtoupper( $lang );
			$values = array(
				'archive_title'         => $copy[ $lang ]['archive_title'] ?? $copy['default']['archive_title'] ?? $settings['archive_title'] ?? '',
				'archive_intro'         => $copy[ $lang ]['archive_intro'] ?? $copy['default']['archive_intro'] ?? $settings['archive_intro'] ?? '',
				'breadcrumb_home_label' => $copy[ $lang ]['breadcrumb_home_label'] ?? $copy['default']['breadcrumb_home_label'] ?? $settings['breadcrumb_home_label'] ?? '',
				'search_placeholder'    => $copy[ $lang ]['search_placeholder'] ?? $copy['default']['search_placeholder'] ?? $settings['search_placeholder'] ?? '',
			);
			foreach ( array_keys( $this->interface_copy_defaults( 'default' ) ) as $key ) {
				$values[ $key ] = $copy[ $lang ][ $key ] ?? $copy['default'][ $key ] ?? $this->interface_copy_defaults( $lang )[ $key ];
			}
			echo '<tr><th scope="row">' . esc_html( $lang_label ) . '</th><td>';
			echo '<fieldset class="ss-kb-copy-fieldset">';
			$this->field_archive_copy_input( $lang, 'archive_title', 'Archive title', $values['archive_title'] );
			$this->field_archive_copy_textarea( $lang, 'archive_intro', 'Archive intro', $values['archive_intro'] );
			$this->field_archive_copy_textarea( $lang, 'archive_seo_description', 'Archive SEO description', $copy[ $lang ]['archive_seo_description'] ?? '' );
			$this->field_archive_copy_input( $lang, 'breadcrumb_home_label', 'Breadcrumb label', $values['breadcrumb_home_label'] );
			$this->field_archive_copy_input( $lang, 'search_placeholder', 'Search placeholder', $values['search_placeholder'] );
			foreach ( array_keys( $this->interface_copy_defaults( 'default' ) ) as $key ) {
				$this->field_archive_copy_input( $lang, $key, $labels_by_key[ $key ] ?? ucwords( str_replace( '_', ' ', $key ) ), $values[ $key ] );
			}
			echo '</fieldset>';
			echo '</td></tr>';
		}
	}

	private function field_archive_copy_input( $lang, $key, $label, $value ) {
		echo '<label class="ss-kb-copy-label"><span>' . esc_html( $label ) . '</span><input class="regular-text" name="' . esc_attr( self::OPTION ) . '[archive_copy][' . esc_attr( $lang ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></label>';
	}

	private function field_archive_copy_textarea( $lang, $key, $label, $value ) {
		echo '<label class="ss-kb-copy-label"><span>' . esc_html( $label ) . '</span><textarea class="large-text" rows="3" name="' . esc_attr( self::OPTION ) . '[archive_copy][' . esc_attr( $lang ) . '][' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea></label>';
	}

	private function field_schema_copy( array $settings ) {
		$copy   = isset( $settings['schema_copy'] ) && is_array( $settings['schema_copy'] ) ? $settings['schema_copy'] : array();
		$labels = array( 'bn' => 'বাংলা', 'en' => 'English', 'hi' => 'हिन्दी' );
		$fields = array(
			'name' => 'Schema name', 'description' => 'Schema description', 'genre' => 'Genre / subject description',
			'audience' => 'Audience', 'learning_resource_type' => 'Learning resource type', 'educational_level' => 'Educational level',
		);
		foreach ( $this->schema_language_keys( $settings ) as $lang ) {
			echo '<tr><th scope="row">' . esc_html( $labels[ $lang ] ?? strtoupper( $lang ) ) . '</th><td><fieldset class="ss-kb-copy-fieldset">';
			foreach ( $fields as $key => $label ) {
				$value = $copy[ $lang ][ $key ] ?? $copy['default'][ $key ] ?? ( $this->schema_copy_defaults()['copy'][ $lang ][ $key ] ?? '' );
				$name  = self::OPTION . '[schema_copy][' . $lang . '][' . $key . ']';
				if ( 'description' === $key ) {
					echo '<label class="ss-kb-copy-label"><span>' . esc_html( $label ) . '</span><textarea class="large-text" rows="3" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea></label>';
				} else {
					echo '<label class="ss-kb-copy-label"><span>' . esc_html( $label ) . '</span><input class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"></label>';
				}
			}
			echo '</fieldset></td></tr>';
		}
	}

	private function field_text( $key, $label, $value, $help = '' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input class="regular-text" id="' . esc_attr( $key ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '">';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private function field_textarea( $key, $label, $value ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><textarea class="large-text" rows="4" id="' . esc_attr( $key ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']">' . esc_textarea( $value ) . '</textarea></td></tr>';
	}

	private function field_number( $key, $label, $value ) {
		$step = func_num_args() > 3 ? func_get_arg( 3 ) : '1';
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" step="' . esc_attr( $step ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></td></tr>';
	}

	private function field_checkbox( $key, $label, $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']" value="1" ' . checked( $value, 1, false ) . '> Enabled</label></td></tr>';
	}

	private function field_select( $key, $label, $value, array $options, $help = '' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><select id="' . esc_attr( $key ) . '" name="' . esc_attr( self::OPTION ) . '[' . esc_attr( $key ) . ']">';
		foreach ( $options as $option_value => $option_label ) {
			echo '<option value="' . esc_attr( $option_value ) . '"' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
		}
		echo '</select>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public function admin_notice_basepress_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( 'basepress/basepress.php' ) ) {
			echo '<div class="notice notice-warning"><p><strong>Shongshoy Knowledge Base:</strong> BasePress এখনো active আছে। একই URL/rewrite নিয়ন্ত্রণের জন্য production-এ যাওয়ার আগে BasePress deactivate করা ভালো।</p></div>';
		}
	}
}
