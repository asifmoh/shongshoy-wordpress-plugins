<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Admin {

	public function admin_menu() {
		add_menu_page(
			__( 'Shongshoy Reference Library', 'islam' ),
			__( 'Virtual Library', 'islam' ),
			'manage_options',
			'shongshoy-islam',
			array( $this, 'render_settings_page' ),
			'dashicons-book-alt',
			58
		);

		add_submenu_page( 'shongshoy-islam', __( 'Overview', 'islam' ), __( 'Overview', 'islam' ), 'manage_options', 'shongshoy-islam', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Quran', 'islam' ), __( 'Quran', 'islam' ), 'manage_options', 'shongshoy-islam-quran', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Hadith', 'islam' ), __( 'Hadith', 'islam' ), 'manage_options', 'shongshoy-islam-hadith', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Tafsir', 'islam' ), __( 'Tafsir', 'islam' ), 'manage_options', 'shongshoy-islam-tafsir', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'References', 'islam' ), __( 'References', 'islam' ), 'manage_options', 'shongshoy-islam-references', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Books', 'islam' ), __( 'Books', 'islam' ), 'manage_options', 'shongshoy-islam-books', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Internal Links', 'islam' ), __( 'Internal Links', 'islam' ), 'manage_options', 'shongshoy-islam-internal-links', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Search', 'islam' ), __( 'Search', 'islam' ), 'manage_options', 'shongshoy-islam-search', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'SEO & Sitemap', 'islam' ), __( 'SEO & Sitemap', 'islam' ), 'manage_options', 'shongshoy-islam-seo', array( $this, 'render_settings_page' ) );
		add_submenu_page( 'shongshoy-islam', __( 'Advanced', 'islam' ), __( 'Advanced', 'islam' ), 'manage_options', 'shongshoy-islam-advanced', array( $this, 'render_settings_page' ) );
	}


	public function register_settings() {
		$settings = array(
			self::OPTION_ISLAM_BASE_URL  => array( $this, 'sanitize_base_url' ),
			self::OPTION_DATA_PREFIX => array( $this, 'sanitize_data_prefix' ),
			self::OPTION_HADITH_BASE_URL => array( $this, 'sanitize_base_url' ),
			self::OPTION_QURAN_API_URL   => array( $this, 'sanitize_base_url' ),
			self::OPTION_QURTUBI_PAGE_PREFIX => array( $this, 'sanitize_remote_url' ),
			self::OPTION_QURTUBI_SUMMARY_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_QURTUBI_VOLUME_MANIFEST_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_QURTUBI_AYAH_MAP_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_MANTHUR_PAGE_PREFIX => array( $this, 'sanitize_remote_url' ),
			self::OPTION_MANTHUR_SUMMARY_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_MANTHUR_VOLUME_MANIFEST_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_MANTHUR_AYAH_MAP_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_BOOKS_BASE_SLUG => array( $this, 'sanitize_plain_text' ),
			self::OPTION_BOOKS_TITLE => array( $this, 'sanitize_plain_text' ),
			self::OPTION_BOOKS_DESCRIPTION => array( $this, 'sanitize_plain_text' ),
			self::OPTION_BOOKS_SEARCH_ENGINE_ID => array( $this, 'sanitize_search_engine_id' ),
			self::OPTION_BOOKS_CATALOG => array( $this, 'sanitize_books_catalog' ),
			self::OPTION_INTERNAL_LINKS_RULES => array( $this, 'sanitize_internal_link_rules_json' ),
			self::OPTION_INTERNAL_LINKS_RULES_URL => array( $this, 'sanitize_remote_url' ),
			self::OPTION_INTERNAL_LINKS_RELATED_TITLE => array( $this, 'sanitize_plain_text' ),
			self::OPTION_QURAN_SOURCES   => array( $this, 'sanitize_sources_text' ),
			self::OPTION_TAFSIR_SOURCES  => array( $this, 'sanitize_sources_text' ),
			self::OPTION_FATHUL_BARI_VOLUMES => array( $this, 'sanitize_fathul_bari_volumes_text' ),
			self::OPTION_SEO_TITLE_SUFFIX => array( $this, 'sanitize_plain_text' ),
			self::OPTION_SEO_TITLE_TEMPLATE => array( $this, 'sanitize_seo_template' ),
			self::OPTION_SEO_SEPARATOR => array( $this, 'sanitize_plain_text' ),
			self::OPTION_SEO_DESCRIPTION_TEMPLATE => array( $this, 'sanitize_seo_description_template' ),
			self::OPTION_SEO_DEFAULT_IMAGE => array( $this, 'sanitize_optional_url' ),
			self::OPTION_REFERENCE_SEARCH_CX => array( $this, 'sanitize_cse_id' ),
			self::OPTION_REFERENCE_SEARCH_PLACEHOLDER => array( $this, 'sanitize_plain_text' ),
			self::OPTION_REFERENCE_SEARCH_TITLE => array( $this, 'sanitize_plain_text' ),
		);

		foreach ( $settings as $option => $callback ) {
			register_setting(
				'shongshoy_islam_settings',
				$option,
				array(
					'type'              => 'string',
					'sanitize_callback' => $callback,
				)
			);
		}

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_CACHE_HOURS,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_cache_hours' ),
				'default'           => self::DEFAULT_CACHE_HOURS,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_CACHE_MAX_MB,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_cache_max_mb' ),
				'default'           => self::DEFAULT_CACHE_MAX_MB,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_CHAPTER_LIMIT,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_chapter_limit' ),
				'default'           => self::DEFAULT_CHAPTER_LIMIT,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_REFERENCE_GROUP_SIZE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_reference_group_size' ),
				'default'           => self::DEFAULT_REFERENCE_GROUP_SIZE,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_TAFSIR_GROUP_SIZE,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_tafsir_group_size' ),
				'default'           => self::DEFAULT_TAFSIR_GROUP_SIZE,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_QURTUBI_TOTAL_PAGES,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_qurtubi_total_pages' ),
				'default'           => self::DEFAULT_QURTUBI_TOTAL_PAGES,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_MANTHUR_TOTAL_PAGES,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_qurtubi_total_pages' ),
				'default'           => self::DEFAULT_MANTHUR_TOTAL_PAGES,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_INCLUDE_SINGLE_HADITH_SITEMAP,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 0,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 0,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_ENABLE_SEO_HEAD,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_REFERENCE_SEARCH_ENABLED,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		foreach ( array( self::OPTION_REFERENCE_SEARCH_GLOBAL, self::OPTION_LIBRARY_SIDEBAR_ENABLED, self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND ) as $option ) {
			register_setting(
				'shongshoy_islam_settings',
				$option,
				array(
					'type'              => 'integer',
					'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
					'default'           => 1,
				)
			);
		}

		foreach ( array( self::OPTION_INTERNAL_LINKS_ENABLED, self::OPTION_INTERNAL_LINKS_RELATED_ENABLED ) as $option ) {
			register_setting( 'shongshoy_islam_settings', $option, array( 'type' => 'integer', 'sanitize_callback' => array( $this, 'sanitize_checkbox' ), 'default' => 1 ) );
		}
		register_setting( 'shongshoy_islam_settings', self::OPTION_INTERNAL_LINKS_MAX, array( 'type' => 'integer', 'sanitize_callback' => array( $this, 'sanitize_internal_link_max' ), 'default' => 3 ) );

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_BOOKS_ENABLED,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_BOOKS_SITEMAP,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => 1,
			)
		);

		register_setting(
			'shongshoy_islam_settings',
			self::OPTION_MODULES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_modules' ),
				'default'           => $this->get_default_modules(),
			)
		);
	}


	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$section      = $this->get_admin_section();
		$cache_status = isset( $_GET['ss_islam_cache'] ) ? sanitize_key( wp_unslash( $_GET['ss_islam_cache'] ) ) : '';
		$save_status  = isset( $_GET['ss_islam_saved'] ) ? sanitize_key( wp_unslash( $_GET['ss_islam_saved'] ) ) : '';
		?>
		<div class="wrap ss-virtual-admin">
			<style>
				.ss-virtual-admin .ss-admin-hero{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:18px 20px;margin:16px 0 18px;max-width:1180px}
				.ss-virtual-admin .ss-admin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;max-width:1180px}
				.ss-virtual-admin .ss-admin-card{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px;text-decoration:none;color:#1d2327}
				.ss-virtual-admin .ss-admin-card strong{display:block;font-size:16px;margin-bottom:6px}
				.ss-virtual-admin .ss-admin-card span{color:#646970}
				.ss-virtual-admin .nav-tab-wrapper{margin-bottom:18px}
				.ss-virtual-admin .form-table textarea.code{font-size:12px}
				.ss-virtual-admin .ss-module-editor{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:14px 16px;margin:16px 0}
			</style>
			<h1><?php esc_html_e( 'Shongshoy Reference Library', 'islam' ); ?></h1>
			<?php if ( '1' === $save_status ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Virtual Library settings saved.', 'islam' ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'queued' === $cache_status ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Virtual Library cache cleanup is queued for safe background batches.', 'islam' ); ?></p></div>
			<?php elseif ( 'failed' === $cache_status ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The cache cleanup request could not be saved. Check database writes and the cleanup status below, then retry.', 'islam' ); ?></p></div>
			<?php endif; ?>
			<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'WordPress WP-Cron is disabled. Virtual Library cleanup requires a working server cron that calls wp-cron.php regularly.', 'islam' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Control virtual reference sections, R2 folders, JSON sources, routes, SEO and sitemap output. The public /islam/ URLs remain stable while the plugin can grow into Bible, scripture and book libraries later.', 'islam' ); ?></p>
			<?php $this->render_admin_section_tabs( $section ); ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="shongshoy_islam_save_settings">
				<input type="hidden" name="shongshoy_islam_admin_section" value="<?php echo esc_attr( $section ); ?>">
				<?php wp_nonce_field( 'shongshoy_islam_save_settings' ); ?>
				<?php
				if ( 'overview' === $section ) {
					$this->render_admin_overview_section();
				} elseif ( 'quran' === $section ) {
					$this->render_admin_quran_section();
				} elseif ( 'hadith' === $section ) {
					$this->render_admin_hadith_section();
				} elseif ( 'tafsir' === $section ) {
					$this->render_admin_tafsir_section();
				} elseif ( 'references' === $section ) {
					$this->render_admin_references_section();
				} elseif ( 'books' === $section ) {
					$this->render_admin_books_section();
				} elseif ( 'internal_links' === $section ) {
					$this->render_admin_internal_links_section();
				} elseif ( 'search' === $section ) {
					$this->render_admin_search_section();
				} elseif ( 'seo' === $section ) {
					$this->render_admin_seo_section();
				} else {
					$this->render_admin_advanced_section();
				}
				submit_button();
				?>
			</form>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="margin-top: 18px;">
				<input type="hidden" name="action" value="shongshoy_islam_clear_cache">
				<input type="hidden" name="shongshoy_islam_admin_section" value="<?php echo esc_attr( $section ); ?>">
				<?php wp_nonce_field( 'shongshoy_islam_clear_cache' ); ?>
				<?php submit_button( __( 'Clear Virtual Library Cache', 'islam' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}


	private function get_admin_sections() {
		return array(
			'overview'   => __( 'Overview', 'islam' ),
			'quran'      => __( 'Quran', 'islam' ),
			'hadith'     => __( 'Hadith', 'islam' ),
			'tafsir'     => __( 'Tafsir', 'islam' ),
			'references' => __( 'References', 'islam' ),
			'books'      => __( 'Books', 'islam' ),
			'internal_links' => __( 'Internal Links', 'islam' ),
			'search'     => __( 'Search', 'islam' ),
			'seo'        => __( 'SEO & Sitemap', 'islam' ),
			'advanced'   => __( 'Advanced', 'islam' ),
		);
	}


	private function get_admin_section() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'shongshoy-islam';
		$map  = array(
			'shongshoy-islam-quran'      => 'quran',
			'shongshoy-islam-hadith'     => 'hadith',
			'shongshoy-islam-tafsir'     => 'tafsir',
			'shongshoy-islam-references' => 'references',
			'shongshoy-islam-books'      => 'books',
			'shongshoy-islam-internal-links' => 'internal_links',
			'shongshoy-islam-search'     => 'search',
			'shongshoy-islam-seo'        => 'seo',
			'shongshoy-islam-advanced'   => 'advanced',
		);
		if ( isset( $map[ $page ] ) ) {
			return $map[ $page ];
		}

		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'overview';
		return isset( $this->get_admin_sections()[ $section ] ) ? $section : 'overview';
	}


	private function admin_section_url( $section ) {
		$slugs = array(
			'overview'   => 'shongshoy-islam',
			'quran'      => 'shongshoy-islam-quran',
			'hadith'     => 'shongshoy-islam-hadith',
			'tafsir'     => 'shongshoy-islam-tafsir',
			'references' => 'shongshoy-islam-references',
			'books'      => 'shongshoy-islam-books',
			'internal_links' => 'shongshoy-islam-internal-links',
			'search'     => 'shongshoy-islam-search',
			'seo'        => 'shongshoy-islam-seo',
			'advanced'   => 'shongshoy-islam-advanced',
		);
		$page = isset( $slugs[ $section ] ) ? $slugs[ $section ] : 'shongshoy-islam';
		return admin_url( 'admin.php?page=' . $page );
	}


	private function render_admin_section_tabs( $active ) {
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $this->get_admin_sections() as $section => $label ) {
			printf(
				'<a class="nav-tab %1$s" href="%2$s">%3$s</a>',
				$active === $section ? 'nav-tab-active' : '',
				esc_url( $this->admin_section_url( $section ) ),
				esc_html( $label )
			);
		}
		echo '</nav>';
	}


	private function render_admin_overview_section() {
		$modules       = $this->get_modules();
		$cache_stats   = $this->get_file_cache_stats();
		$health        = $this->get_cache_cleanup_health();
		?>
		<div class="ss-admin-hero">
			<h2><?php esc_html_e( 'Production overview', 'islam' ); ?></h2>
			<p><?php esc_html_e( 'This plugin still serves the existing /islam/ public library, but the dashboard is now organized for future virtual sections such as Bible, other scripture and long-form books.', 'islam' ); ?></p>
		</div>
		<div class="ss-admin-grid">
			<?php foreach ( $modules as $key => $module ) : ?>
				<a class="ss-admin-card" href="<?php echo esc_url( $this->admin_section_url( in_array( $key, array( 'quran', 'hadith', 'tafsir' ), true ) ? $key : ( in_array( $key, array( 'fathul_bari', 'fatwa' ), true ) ? 'references' : 'advanced' ) ) ); ?>">
					<strong><?php echo esc_html( $this->value( $module, 'title_bn', $this->module_label( $key ) ) ); ?></strong>
					<span><?php echo esc_html( $this->value( $module, 'description_bn', '' ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<h2><?php esc_html_e( 'Global remote data', 'islam' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php $this->render_url_row( self::OPTION_ISLAM_BASE_URL, __( 'Default R2 base URL', 'islam' ), $this->get_islam_base_url(), __( 'Example: https://cdn.shongshoy.com. Module folders are added after this base URL.', 'islam' ) ); ?>
				<tr>
					<th scope="row"><label for="ss-library-data-prefix"><?php esc_html_e( 'Indexed data folder', 'islam' ); ?></label></th>
					<td>
						<input class="regular-text" id="ss-library-data-prefix" name="<?php echo esc_attr( self::OPTION_DATA_PREFIX ); ?>" value="<?php echo esc_attr( $this->indexed_prefix() ); ?>" aria-describedby="ss-library-data-prefix-help">
						<p class="description" id="ss-library-data-prefix-help"><?php esc_html_e( 'Use a published folder such as virtual-library/v1. Enter off to use the original data paths.', 'islam' ); ?></p>
					</td>
				</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_CACHE_HOURS ); ?>"><?php esc_html_e( 'Remote JSON cache hours', 'islam' ); ?></label></th>
				<td><input id="<?php echo esc_attr( self::OPTION_CACHE_HOURS ); ?>" name="<?php echo esc_attr( self::OPTION_CACHE_HOURS ); ?>" type="number" min="1" max="168" value="<?php echo esc_attr( $this->get_cache_hours() ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_CACHE_MAX_MB ); ?>"><?php esc_html_e( 'Maximum local cache size (MB)', 'islam' ); ?></label></th>
				<td>
					<input id="<?php echo esc_attr( self::OPTION_CACHE_MAX_MB ); ?>" name="<?php echo esc_attr( self::OPTION_CACHE_MAX_MB ); ?>" type="number" min="32" max="2048" step="1" value="<?php echo esc_attr( $this->get_cache_max_mb() ); ?>">
					<p class="description"><?php esc_html_e( 'Expired files are removed automatically in small batches. Least recently used entries are removed when the size limit or the 10,000-file safety limit is reached. Existing posts, library data and settings are never deleted.', 'islam' ); ?></p>
					<p class="description"><strong><?php esc_html_e( 'Current cache:', 'islam' ); ?></strong> <?php echo $cache_stats['sampled'] ? esc_html__( 'at least', 'islam' ) . ' ' : ''; ?><?php echo esc_html( number_format_i18n( $cache_stats['files'] ) ); ?> <?php esc_html_e( 'files', 'islam' ); ?>, <?php echo esc_html( size_format( $cache_stats['bytes'] ) ); ?><?php echo $cache_stats['sampled'] ? ' (' . esc_html__( 'sampled safely', 'islam' ) . ')' : ''; ?></p>
					<p class="description"><strong><?php esc_html_e( 'Cleanup status:', 'islam' ); ?></strong> <?php echo esc_html( $health['message'] ); ?></p>
					<?php if ( ! empty( $health['last_run'] ) ) : ?>
						<p class="description"><?php echo esc_html( sprintf( __( 'Last batch: %1$s (%2$s).', 'islam' ), wp_date( 'Y-m-d H:i:s', $health['last_run'] ), $health['status'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $health['last_complete'] ) ) : ?>
						<p class="description"><?php echo esc_html( sprintf( __( 'Last completed cleanup: %s.', 'islam' ), wp_date( 'Y-m-d H:i:s', $health['last_complete'] ) ) ); ?></p>
					<?php endif; ?>
					<?php if ( ! empty( $health['error'] ) ) : ?>
						<p class="description" style="color:#b32d2e"><?php echo esc_html( $health['error'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}


	private function render_admin_quran_section() {
		?>
		<h2><?php esc_html_e( 'Quran controls', 'islam' ); ?></h2>
		<?php $this->render_module_editor( 'quran' ); ?>
		<table class="form-table" role="presentation">
			<?php $this->render_url_row( self::OPTION_QURAN_API_URL, __( 'Quran.com API URL', 'islam' ), $this->get_quran_api_url(), __( 'Used for Arabic Quran text and surah/ayah metadata.', 'islam' ) ); ?>
		</table>
		<h3><?php esc_html_e( 'Quran translation sources', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'One source per line: slug|Bangla name|English name|relative-json-file|language', 'islam' ); ?></p>
		<textarea class="large-text code" rows="12" name="<?php echo esc_attr( self::OPTION_QURAN_SOURCES ); ?>"><?php echo esc_textarea( $this->get_quran_sources_text() ); ?></textarea>
		<?php
	}


	private function render_admin_hadith_section() {
		?>
		<h2><?php esc_html_e( 'Hadith controls', 'islam' ); ?></h2>
		<?php $this->render_module_editor( 'hadith' ); ?>
		<table class="form-table" role="presentation">
			<?php $this->render_url_row( self::OPTION_HADITH_BASE_URL, __( 'Hadith R2 base URL', 'islam' ), get_option( self::OPTION_HADITH_BASE_URL, self::DEFAULT_HADITH_BASE_URL ), __( 'Optional. Leave empty to use the global R2 base URL plus the Hadith folder.', 'islam' ) ); ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_CHAPTER_LIMIT ); ?>"><?php esc_html_e( 'Hadith cards per chapter page', 'islam' ); ?></label></th>
				<td><input id="<?php echo esc_attr( self::OPTION_CHAPTER_LIMIT ); ?>" name="<?php echo esc_attr( self::OPTION_CHAPTER_LIMIT ); ?>" type="number" min="20" max="500" value="<?php echo esc_attr( $this->get_chapter_limit() ); ?>"></td>
			</tr>
		</table>
		<?php
	}


	private function render_admin_tafsir_section() {
		?>
		<h2><?php esc_html_e( 'Tafsir controls', 'islam' ); ?></h2>
		<?php $this->render_module_editor( 'tafsir' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_TAFSIR_GROUP_SIZE ); ?>"><?php esc_html_e( 'Qurtubi pages per public URL', 'islam' ); ?></label></th>
				<td><input id="<?php echo esc_attr( self::OPTION_TAFSIR_GROUP_SIZE ); ?>" type="hidden" name="<?php echo esc_attr( self::OPTION_TAFSIR_GROUP_SIZE ); ?>" value="5"><strong>5</strong><p class="description"><?php esc_html_e( 'Fixed at five source pages per URL for predictable URLs such as /islam/tafsir/qurtubi/vol-18/221-225/.', 'islam' ); ?></p></td>
			</tr>
			<?php $this->render_url_row( self::OPTION_QURTUBI_PAGE_PREFIX, __( 'Qurtubi page URL prefix', 'islam' ), get_option( self::OPTION_QURTUBI_PAGE_PREFIX, self::DEFAULT_QURTUBI_PAGE_PREFIX ), __( 'The page number and .json extension are appended automatically.', 'islam' ) ); ?>
			<?php $this->render_url_row( self::OPTION_QURTUBI_SUMMARY_URL, __( 'Qurtubi summary URL', 'islam' ), get_option( self::OPTION_QURTUBI_SUMMARY_URL, self::DEFAULT_QURTUBI_SUMMARY_URL ), '' ); ?>
			<?php $this->render_url_row( self::OPTION_QURTUBI_VOLUME_MANIFEST_URL, __( 'Qurtubi volume manifest URL', 'islam' ), get_option( self::OPTION_QURTUBI_VOLUME_MANIFEST_URL, self::DEFAULT_QURTUBI_VOLUME_MANIFEST_URL ), __( 'Controls Qurtubi volume/page ranges.', 'islam' ) ); ?>
			<?php $this->render_url_row( self::OPTION_QURTUBI_AYAH_MAP_URL, __( 'Qurtubi ayah map URL', 'islam' ), get_option( self::OPTION_QURTUBI_AYAH_MAP_URL, self::DEFAULT_QURTUBI_AYAH_MAP_URL ), __( 'Maps Quran ayah keys to Qurtubi page JSON files.', 'islam' ) ); ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_QURTUBI_TOTAL_PAGES ); ?>"><?php esc_html_e( 'Qurtubi total pages fallback', 'islam' ); ?></label></th>
				<td><input id="<?php echo esc_attr( self::OPTION_QURTUBI_TOTAL_PAGES ); ?>" name="<?php echo esc_attr( self::OPTION_QURTUBI_TOTAL_PAGES ); ?>" type="number" min="1" max="100000" value="<?php echo esc_attr( absint( get_option( self::OPTION_QURTUBI_TOTAL_PAGES, self::DEFAULT_QURTUBI_TOTAL_PAGES ) ) ); ?>"></td>
			</tr>
			<tr><th colspan="2"><h3><?php esc_html_e( 'Ad-Durr al-Manthur controls', 'islam' ); ?></h3><p class="description"><?php esc_html_e( 'Eight-volume page-based tafsir. Public URLs group five R2 pages together; Quran ayah pages use the ayah map automatically.', 'islam' ); ?></p></th></tr>
			<?php $this->render_url_row( self::OPTION_MANTHUR_PAGE_PREFIX, __( 'Manthur page URL prefix', 'islam' ), get_option( self::OPTION_MANTHUR_PAGE_PREFIX, self::DEFAULT_MANTHUR_PAGE_PREFIX ), __( 'The plugin appends ad_durr_al_manthur_0001.json style filenames.', 'islam' ) ); ?>
			<?php $this->render_url_row( self::OPTION_MANTHUR_SUMMARY_URL, __( 'Manthur summary URL', 'islam' ), get_option( self::OPTION_MANTHUR_SUMMARY_URL, self::DEFAULT_MANTHUR_SUMMARY_URL ), '' ); ?>
			<?php $this->render_url_row( self::OPTION_MANTHUR_VOLUME_MANIFEST_URL, __( 'Manthur volume manifest URL', 'islam' ), get_option( self::OPTION_MANTHUR_VOLUME_MANIFEST_URL, self::DEFAULT_MANTHUR_VOLUME_MANIFEST_URL ), __( 'Controls eight volume cards and page ranges.', 'islam' ) ); ?>
			<?php $this->render_url_row( self::OPTION_MANTHUR_AYAH_MAP_URL, __( 'Manthur ayah map URL', 'islam' ), get_option( self::OPTION_MANTHUR_AYAH_MAP_URL, self::DEFAULT_MANTHUR_AYAH_MAP_URL ), __( 'Maps Quran ayah keys to relevant Manthur pages.', 'islam' ) ); ?>
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_MANTHUR_TOTAL_PAGES ); ?>"><?php esc_html_e( 'Manthur total pages fallback', 'islam' ); ?></label></th><td><input id="<?php echo esc_attr( self::OPTION_MANTHUR_TOTAL_PAGES ); ?>" name="<?php echo esc_attr( self::OPTION_MANTHUR_TOTAL_PAGES ); ?>" type="number" min="1" max="100000" value="<?php echo esc_attr( absint( get_option( self::OPTION_MANTHUR_TOTAL_PAGES, self::DEFAULT_MANTHUR_TOTAL_PAGES ) ) ); ?>"><p class="description"><?php esc_html_e( 'Used only if the summary file does not expose a page count. Leave at 1 until the summary is read successfully.', 'islam' ); ?></p></td></tr>
		</table>
		<h3><?php esc_html_e( 'Ayah tafsir sources', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'One source per line: slug|Bangla name|English name|relative-json-file|language. Use {surah} for per-surah files.', 'islam' ); ?></p>
		<textarea class="large-text code" rows="7" name="<?php echo esc_attr( self::OPTION_TAFSIR_SOURCES ); ?>"><?php echo esc_textarea( $this->get_tafsir_sources_text() ); ?></textarea>
		<?php
	}


	private function render_admin_references_section() {
		?>
		<h2><?php esc_html_e( 'Reference book controls', 'islam' ); ?></h2>
		<?php $this->render_module_editor( 'fathul_bari' ); ?>
		<?php $this->render_module_editor( 'fatwa' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_REFERENCE_GROUP_SIZE ); ?>"><?php esc_html_e( 'Printed pages per public URL', 'islam' ); ?></label></th>
				<td><input id="<?php echo esc_attr( self::OPTION_REFERENCE_GROUP_SIZE ); ?>" name="<?php echo esc_attr( self::OPTION_REFERENCE_GROUP_SIZE ); ?>" type="number" min="1" max="20" value="<?php echo esc_attr( $this->get_reference_group_size() ); ?>"><p class="description"><?php esc_html_e( 'Used for Fathul Bari and Fatwa range URLs. Recommended: 5.', 'islam' ); ?></p></td>
			</tr>
		</table>
		<h3><?php esc_html_e( 'Fathul Bari volumes', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'One volume per line: volume|folder|arabic filename pattern|bangla filename pattern|first sequence|last sequence|first printed page|last printed page|parts.', 'islam' ); ?></p>
		<textarea class="large-text code" rows="16" name="<?php echo esc_attr( self::OPTION_FATHUL_BARI_VOLUMES ); ?>"><?php echo esc_textarea( $this->get_fathul_bari_volumes_text() ); ?></textarea>
		<?php
	}


	private function render_admin_books_section() {
		?>
		<h2><?php esc_html_e( 'Books library controls', 'islam' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Add authors and books from this JSON catalog. Public pages are generated automatically without another plugin update.', 'islam' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Books section', 'islam' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_BOOKS_ENABLED ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_BOOKS_ENABLED ); ?>" value="1" <?php checked( $this->books_enabled() ); ?>> <?php esc_html_e( 'Enable public /books/ virtual library.', 'islam' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_BOOKS_BASE_SLUG ); ?>"><?php esc_html_e( 'Books base slug', 'islam' ); ?></label></th>
				<td>
					<input class="regular-text code" id="<?php echo esc_attr( self::OPTION_BOOKS_BASE_SLUG ); ?>" name="<?php echo esc_attr( self::OPTION_BOOKS_BASE_SLUG ); ?>" type="text" value="<?php echo esc_attr( $this->get_books_base_slug() ); ?>">
					<p class="description"><?php echo esc_html( $this->get_root_home_url( '/' . $this->get_books_base_slug() . '/' ) ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_BOOKS_TITLE ); ?>"><?php esc_html_e( 'Archive title', 'islam' ); ?></label></th>
				<td><input class="regular-text" id="<?php echo esc_attr( self::OPTION_BOOKS_TITLE ); ?>" name="<?php echo esc_attr( self::OPTION_BOOKS_TITLE ); ?>" type="text" value="<?php echo esc_attr( $this->get_books_title() ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_BOOKS_DESCRIPTION ); ?>"><?php esc_html_e( 'Archive description', 'islam' ); ?></label></th>
				<td><textarea class="large-text" id="<?php echo esc_attr( self::OPTION_BOOKS_DESCRIPTION ); ?>" name="<?php echo esc_attr( self::OPTION_BOOKS_DESCRIPTION ); ?>" rows="3"><?php echo esc_textarea( $this->get_books_description() ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_BOOKS_SEARCH_ENGINE_ID ); ?>"><?php esc_html_e( 'Books Google Search Engine ID', 'islam' ); ?></label></th>
				<td>
					<input class="regular-text code" id="<?php echo esc_attr( self::OPTION_BOOKS_SEARCH_ENGINE_ID ); ?>" name="<?php echo esc_attr( self::OPTION_BOOKS_SEARCH_ENGINE_ID ); ?>" type="text" value="<?php echo esc_attr( get_option( self::OPTION_BOOKS_SEARCH_ENGINE_ID, self::DEFAULT_BOOKS_SEARCH_ENGINE_ID ) ); ?>">
					<p class="description"><?php esc_html_e( 'Used only on /books/ and its author, book and chapter pages. Configure the CSE itself to include only book URLs.', 'islam' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Books sitemap', 'islam' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_BOOKS_SITEMAP ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_BOOKS_SITEMAP ); ?>" value="1" <?php checked( absint( get_option( self::OPTION_BOOKS_SITEMAP, 1 ) ) ); ?>> <?php esc_html_e( 'Enable /books-sitemap.xml.', 'islam' ); ?></label>
				</td>
			</tr>
		</table>
		<h3><?php esc_html_e( 'Authors and books catalog JSON', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Each author can contain multiple books. Required book fields: slug, title, manifest_url. Optional: chapters_url, featured_image, intro_html.', 'islam' ); ?></p>
		<textarea class="large-text code" rows="24" name="<?php echo esc_attr( self::OPTION_BOOKS_CATALOG ); ?>"><?php echo esc_textarea( get_option( self::OPTION_BOOKS_CATALOG, $this->default_books_catalog_json() ) ); ?></textarea>
		<p class="description"><?php esc_html_e( 'URLs are only used server-side. They are not printed on public pages.', 'islam' ); ?></p>
		<?php
	}

	private function render_admin_internal_links_section() {
		$rules = $this->get_internal_link_rules();
		?>
		<div class="ss-admin-hero ss-internal-links-hero"><h2><?php esc_html_e( 'Internal linking control center', 'islam' ); ?></h2><p><?php esc_html_e( 'Add keyword variants and one internal URL per rule. The same URL is inserted at most once per virtual page, with a small global limit. Rules work on both Islam and Books pages without importing remote content into the database.', 'islam' ); ?></p></div>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Automatic internal links', 'islam' ); ?></th><td><input type="hidden" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_ENABLED ); ?>" value="0"><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_ENABLED ); ?>" value="1" <?php checked( $this->internal_links_enabled() ); ?>> <?php esc_html_e( 'Enable keyword links in virtual Islam and Books content.', 'islam' ); ?></label></td></tr>
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_MAX ); ?>"><?php esc_html_e( 'Maximum contextual links', 'islam' ); ?></label></th><td><input class="small-text" id="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_MAX ); ?>" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_MAX ); ?>" type="number" min="2" max="4" value="<?php echo esc_attr( $this->internal_links_max() ); ?>"><p class="description"><?php esc_html_e( 'Total automatic links per virtual page: 2–4. Each rule can appear only once.', 'islam' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Related articles section', 'islam' ); ?></th><td><input type="hidden" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_RELATED_ENABLED ); ?>" value="0"><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_RELATED_ENABLED ); ?>" value="1" <?php checked( $this->internal_links_related_enabled() ); ?>> <?php esc_html_e( 'Show matched links at the end of virtual pages.', 'islam' ); ?></label><br><input class="regular-text" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_RELATED_TITLE ); ?>" type="text" value="<?php echo esc_attr( $this->internal_links_related_title() ); ?>"></td></tr>
		</table>
		<h3><?php esc_html_e( 'Cloudflare R2 rules source', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Optional. Upload the rules JSON to R2 and paste its public CDN URL here. When set, the cached R2 file is used first. If it cannot be read, the dashboard JSON below remains the fallback. The remote file is never copied into post content or permanently imported as rules.', 'islam' ); ?></p>
		<input class="large-text code" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_RULES_URL ); ?>" type="url" value="<?php echo esc_attr( get_option( self::OPTION_INTERNAL_LINKS_RULES_URL, '' ) ); ?>" placeholder="https://cdn.shongshoy.com/config/virtual-library-internal-links.json">
		<h3><?php esc_html_e( 'Link rules JSON', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Use section all, islam or books. Add Bengali variants through keywords and/or variants. Set related false to keep a rule contextual-only.', 'islam' ); ?><br><code>[{"id":"quran","enabled":true,"label":"কোরআন ও তাফসীর","url":"/islam/quran/","section":"all","related":true,"keywords":["কোরআন","কুরআন"],"variants":["কোরআনের"]}]</code></p>
		<textarea class="large-text code ss-internal-links-json" rows="18" name="<?php echo esc_attr( self::OPTION_INTERNAL_LINKS_RULES ); ?>"><?php echo esc_textarea( get_option( self::OPTION_INTERNAL_LINKS_RULES, '[]' ) ); ?></textarea>
		<?php if ( get_option( self::OPTION_INTERNAL_LINKS_RULES_URL, '' ) ) : ?><p class="description"><strong><?php esc_html_e( 'Active remote source:', 'islam' ); ?></strong> <code><?php echo esc_html( get_option( self::OPTION_INTERNAL_LINKS_RULES_URL, '' ) ); ?></code></p><?php endif; ?>
		<h3><?php esc_html_e( 'Current rules', 'islam' ); ?></h3>
		<table class="widefat striped ss-internal-links-table"><thead><tr><th><?php esc_html_e( 'Rule', 'islam' ); ?></th><th><?php esc_html_e( 'Section', 'islam' ); ?></th><th><?php esc_html_e( 'Keywords', 'islam' ); ?></th><th><?php esc_html_e( 'URL', 'islam' ); ?></th></tr></thead><tbody>
		<?php if ( empty( $rules ) ) : ?><tr><td colspan="4"><?php esc_html_e( 'No active rules yet. Save the R2 URL and clear cache after uploading the JSON.', 'islam' ); ?></td></tr><?php else : foreach ( $rules as $rule ) : ?><tr><td><?php echo esc_html( $rule['label'] ); ?></td><td><?php echo esc_html( $rule['section'] ); ?></td><td><?php echo esc_html( implode( ', ', array_merge( $rule['keywords'], $rule['variants'] ?? array() ) ) ); ?></td><td><code><?php echo esc_html( $rule['url'] ); ?></code></td></tr><?php endforeach; endif; ?>
		</tbody></table>
		<p class="description ss-internal-links-debug-note"><?php esc_html_e( 'Admin audit: open any virtual page with ?ss_link_debug=1 to see exactly which keyword links were inserted. This panel is never shown to visitors.', 'islam' ); ?></p>
		<?php
	}


	private function render_admin_search_section() {
		?>
		<h2><?php esc_html_e( 'Reference search controls', 'islam' ); ?></h2>
		<p class="description"><?php esc_html_e( 'The same Google Programmable Search is shown on Islam and Books pages. Search results render on the virtual /islam/search/ page.', 'islam' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Google Programmable Search', 'islam' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_ENABLED ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_ENABLED ); ?>" value="1" <?php checked( $this->reference_search_enabled() ); ?>> <?php esc_html_e( 'Show reference search on /islam/ and /books/.', 'islam' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'All virtual pages', 'islam' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_GLOBAL ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_GLOBAL ); ?>" value="1" <?php checked( $this->reference_search_global_enabled() ); ?>> <?php esc_html_e( 'Show the compact search bar above every Virtual Library page.', 'islam' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Library sidebar tree', 'islam' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_LIBRARY_SIDEBAR_ENABLED ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_LIBRARY_SIDEBAR_ENABLED ); ?>" value="1" <?php checked( $this->library_sidebar_enabled() ); ?>> <?php esc_html_e( 'Show a right-side navigation tree on virtual library pages.', 'islam' ); ?></label>
					<br>
					<input type="hidden" name="<?php echo esc_attr( self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND ); ?>" value="0">
					<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND ); ?>" value="1" <?php checked( $this->library_sidebar_auto_expand() ); ?>> <?php esc_html_e( 'Auto-expand the current branch.', 'islam' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_CX ); ?>"><?php esc_html_e( 'Search Engine ID / CX', 'islam' ); ?></label></th>
				<td>
					<input class="regular-text code" id="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_CX ); ?>" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_CX ); ?>" type="text" value="<?php echo esc_attr( $this->get_reference_search_cx() ); ?>">
					<p class="description"><?php esc_html_e( 'Example: b586ae34ef6994859. Use the ID only, not the full script tag.', 'islam' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_TITLE ); ?>"><?php esc_html_e( 'Search heading', 'islam' ); ?></label></th>
				<td><input class="regular-text" id="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_TITLE ); ?>" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_TITLE ); ?>" type="text" value="<?php echo esc_attr( $this->get_reference_search_title() ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER ); ?>"><?php esc_html_e( 'Search placeholder', 'islam' ); ?></label></th>
				<td><input class="large-text" id="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER ); ?>" name="<?php echo esc_attr( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER ); ?>" type="text" value="<?php echo esc_attr( $this->get_reference_search_placeholder() ); ?>"></td>
			</tr>
		</table>
		<div class="ss-admin-hero">
			<h3><?php esc_html_e( 'Recommended CSE scope', 'islam' ); ?></h3>
			<p><strong><?php esc_html_e( 'Sites to search:', 'islam' ); ?></strong> <code>www.shongshoy.com/islam/*</code>, <code>www.shongshoy.com/books/*</code></p>
			<p><strong><?php esc_html_e( 'Sites to exclude:', 'islam' ); ?></strong> <code>www.shongshoy.com/kb/*</code>, <code>www.shongshoy.com/shongshoy-knowledge-base/*</code>, <code>www.shongshoy.com/en/*</code>, <code>www.shongshoy.com/hi/*</code></p>
		</div>
		<?php
	}


	private function render_admin_seo_section() {
		?>
		<h2><?php esc_html_e( 'SEO and sitemap controls', 'islam' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_SEO_TITLE_SUFFIX ); ?>"><?php esc_html_e( 'Site name', 'islam' ); ?></label></th><td><input class="regular-text" id="<?php echo esc_attr( self::OPTION_SEO_TITLE_SUFFIX ); ?>" name="<?php echo esc_attr( self::OPTION_SEO_TITLE_SUFFIX ); ?>" type="text" value="<?php echo esc_attr( $this->get_seo_title_suffix() ); ?>"></td></tr>
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_SEO_SEPARATOR ); ?>"><?php esc_html_e( 'Title separator', 'islam' ); ?></label></th><td><input class="small-text" id="<?php echo esc_attr( self::OPTION_SEO_SEPARATOR ); ?>" name="<?php echo esc_attr( self::OPTION_SEO_SEPARATOR ); ?>" type="text" value="<?php echo esc_attr( $this->get_seo_separator() ); ?>"></td></tr>
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_SEO_TITLE_TEMPLATE ); ?>"><?php esc_html_e( 'SEO title template', 'islam' ); ?></label></th><td><input class="large-text code" id="<?php echo esc_attr( self::OPTION_SEO_TITLE_TEMPLATE ); ?>" name="<?php echo esc_attr( self::OPTION_SEO_TITLE_TEMPLATE ); ?>" type="text" value="<?php echo esc_attr( $this->get_seo_title_template() ); ?>"><p class="description"><?php esc_html_e( 'Placeholders: %title%, %page%, %sep%, %sitename%.', 'islam' ); ?></p></td></tr>
			<tr><th scope="row"><label for="<?php echo esc_attr( self::OPTION_SEO_DESCRIPTION_TEMPLATE ); ?>"><?php esc_html_e( 'Meta description template', 'islam' ); ?></label></th><td><input class="large-text code" id="<?php echo esc_attr( self::OPTION_SEO_DESCRIPTION_TEMPLATE ); ?>" name="<?php echo esc_attr( self::OPTION_SEO_DESCRIPTION_TEMPLATE ); ?>" type="text" value="<?php echo esc_attr( $this->get_seo_description_template() ); ?>"></td></tr>
			<?php $this->render_url_row( self::OPTION_SEO_DEFAULT_IMAGE, __( 'Default OG/Twitter image URL', 'islam' ), $this->get_seo_default_image(), __( 'Used when a virtual page has no page-specific image.', 'islam' ) ); ?>
			<tr><th scope="row"><?php esc_html_e( 'SEO head output', 'islam' ); ?></th><td><input type="hidden" name="<?php echo esc_attr( self::OPTION_ENABLE_SEO_HEAD ); ?>" value="0"><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_ENABLE_SEO_HEAD ); ?>" value="1" <?php checked( $this->get_enable_seo_head() ); ?>> <?php esc_html_e( 'Output canonical, meta description, Open Graph and JSON-LD schema on virtual pages.', 'islam' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Slim sitemap mode', 'islam' ); ?></th><td><input type="hidden" name="<?php echo esc_attr( self::OPTION_INCLUDE_SINGLE_HADITH_SITEMAP ); ?>" value="0"><input type="hidden" name="<?php echo esc_attr( self::OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP ); ?>" value="0"><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_INCLUDE_SINGLE_HADITH_SITEMAP ); ?>" value="1" <?php checked( $this->get_include_single_hadith_sitemap() ); ?>> <?php esc_html_e( 'Also include individual Hadith URLs in collection sitemaps.', 'islam' ); ?></label><br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP ); ?>" value="1" <?php checked( $this->get_include_single_reference_sitemap() ); ?>> <?php esc_html_e( 'Also include individual Fathul Bari/Fatwa page URLs in the main sitemap.', 'islam' ); ?></label></td></tr>
		</table>
		<?php $this->render_seo_preview_panel(); ?>
		<?php
	}


	private function render_admin_advanced_section() {
		?>
		<h2><?php esc_html_e( 'Future modules and routes', 'islam' ); ?></h2>
		<p class="description"><?php esc_html_e( 'These controls keep the plugin ready for future virtual libraries. Existing /islam/ routes should only be changed with redirects prepared.', 'islam' ); ?></p>
		<?php
		foreach ( array_keys( $this->get_modules() ) as $module_key ) {
			$this->render_module_editor( $module_key );
		}
	}


	private function render_module_editor( $module_key ) {
		$module = $this->get_module( $module_key );
		?>
		<div class="ss-module-editor">
			<h3><?php echo esc_html( $this->module_label( $module_key ) ); ?></h3>
			<input type="hidden" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][enabled]" value="0">
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Enabled', 'islam' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][enabled]" value="1" <?php checked( ! empty( $module['enabled'] ) ); ?>> <?php esc_html_e( 'Show this section on the public library.', 'islam' ); ?></label></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Public title', 'islam' ); ?></th><td><input class="regular-text" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][title_bn]" type="text" value="<?php echo esc_attr( $this->value( $module, 'title_bn', '' ) ); ?>"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Public description / meta source', 'islam' ); ?></th><td><textarea class="large-text" rows="2" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][description_bn]"><?php echo esc_textarea( $this->value( $module, 'description_bn', '' ) ); ?></textarea></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Route slug', 'islam' ); ?></th><td><input class="regular-text code" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][route]" type="text" value="<?php echo esc_attr( $this->value( $module, 'route', $module_key ) ); ?>"><p class="description">/islam/<?php echo esc_html( $this->value( $module, 'route', $module_key ) ); ?>/</p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'R2 folder', 'islam' ); ?></th><td><input class="regular-text code" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][folder]" type="text" value="<?php echo esc_attr( $this->value( $module, 'folder', $module_key ) ); ?>"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Index file', 'islam' ); ?></th><td><input class="regular-text code" name="<?php echo esc_attr( self::OPTION_MODULES ); ?>[<?php echo esc_attr( $module_key ); ?>][index_file]" type="text" value="<?php echo esc_attr( $this->value( $module, 'index_file', 'index.json' ) ); ?>"></td></tr>
			</table>
		</div>
		<?php
	}


	private function render_url_row( $option, $label, $value, $description = '' ) {
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input class="regular-text code" id="<?php echo esc_attr( $option ); ?>" name="<?php echo esc_attr( $option ); ?>" type="url" value="<?php echo esc_attr( $value ); ?>">
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}


	public function render_view() {
		$error = $this->get_current_error();
		if ( $error ) {
			$this->render_not_found( $error );
			return;
		}

		?>
		<div class="ss-library-frame">
			<?php
			if ( $this->is_books_request() ) {
				if ( 'books_search' !== $this->get_view() ) {
					$this->render_books_search();
				}
			} elseif ( $this->should_render_global_reference_search() ) {
				$this->render_reference_search_panel( '', true, 'compact' );
			}
			?>
			<div class="ss-library-layout<?php echo $this->library_sidebar_enabled() ? '' : ' ss-library-layout-no-sidebar'; ?>">
				<main class="ss-library-main">
					<?php $this->render_current_view_content(); ?>
				</main>
				<?php $this->render_library_sidebar(); ?>
			</div>
		</div>
		<?php
	}


	private function render_current_view_content() {
		ob_start();
		$view = $this->get_view();
		if ( 'index' === $view ) {
			$this->render_islam_index();
		} elseif ( 'search' === $view ) {
			$this->render_search_page();
		} elseif ( 'quran_index' === $view ) {
			$this->render_quran_index();
		} elseif ( 'quran_surah' === $view ) {
			$this->render_quran_surah();
		} elseif ( 'quran_ayah' === $view ) {
			$this->render_quran_ayah();
		} elseif ( 'fathul_bari_index' === $view ) {
			$this->render_fathul_bari_index();
		} elseif ( 'fathul_bari_volume' === $view ) {
			$this->render_fathul_bari_volume();
		} elseif ( 'fathul_bari_range' === $view ) {
			$this->render_fathul_bari_range();
		} elseif ( 'fathul_bari_page' === $view ) {
			$this->render_fathul_bari_page();
		} elseif ( 'fatwa_index' === $view ) {
			$this->render_fatwa_index();
		} elseif ( 'fatwa_book' === $view ) {
			$this->render_fatwa_book();
		} elseif ( 'fatwa_volume' === $view ) {
			$this->render_fatwa_volume();
		} elseif ( 'fatwa_range' === $view ) {
			$this->render_fatwa_range();
		} elseif ( 'fatwa_page' === $view ) {
			$this->render_fatwa_page();
		} elseif ( 'tafsir_index' === $view ) {
			$this->render_tafsir_index();
		} elseif ( 'source_tafsir_book' === $view ) {
			$this->render_source_tafsir_book();
		} elseif ( 'source_tafsir_surah' === $view ) {
			$this->render_source_tafsir_surah();
		} elseif ( 'qurtubi_book' === $view ) {
			$this->render_qurtubi_book();
		} elseif ( 'qurtubi_volume' === $view ) {
			$this->render_qurtubi_volume();
		} elseif ( 'qurtubi_range' === $view ) {
			$this->render_qurtubi_range();
		} elseif ( 'manthur_book' === $view ) {
			$this->render_manthur_book();
		} elseif ( 'manthur_volume' === $view ) {
			$this->render_manthur_volume();
		} elseif ( 'manthur_range' === $view ) {
			$this->render_manthur_range();
		} elseif ( 'books_index' === $view ) {
			$this->render_books_index();
		} elseif ( 'books_search' === $view ) {
			$this->render_books_search_page();
		} elseif ( 'books_author' === $view ) {
			$this->render_books_author();
		} elseif ( 'books_book' === $view ) {
			$this->render_books_book();
		} elseif ( 'books_chapter' === $view ) {
			$this->render_books_chapter();
		} elseif ( 'generic_index' === $view ) {
			$this->render_generic_index();
		} elseif ( 'generic_single' === $view ) {
			$this->render_generic_single();
		} else {
			$this->render_hadith();
		}
		$markup = ob_get_clean();
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! in_array( $view, array( 'index', 'search', 'quran_index', 'books_index', 'books_author', 'generic_index' ), true ) ) {
			$this->render_internal_related_links( wp_strip_all_tags( $markup ), $this->internal_link_section_for_view() );
			$this->render_internal_links_debug_panel();
		}
	}


	private function render_seo_preview_panel() {
		$rows = $this->get_seo_preview_rows();
		?>
		<h3><?php esc_html_e( 'Google Search Preview Structure', 'islam' ); ?></h3>
		<p class="description"><?php esc_html_e( 'These previews show what Islam virtual pages will output for title, meta description, canonical, robots and JSON-LD schema.', 'islam' ); ?></p>
		<table class="widefat striped" role="presentation">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Page type', 'islam' ); ?></th>
					<th><?php esc_html_e( 'SEO title', 'islam' ); ?></th>
					<th><?php esc_html_e( 'Meta description', 'islam' ); ?></th>
					<th><?php esc_html_e( 'Canonical', 'islam' ); ?></th>
					<th><?php esc_html_e( 'Robots / Schema', 'islam' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $row['label'] ); ?></strong></td>
						<td><?php echo esc_html( $row['title'] ); ?></td>
						<td><?php echo esc_html( $row['description'] ); ?></td>
						<td><code><?php echo esc_html( $row['canonical'] ); ?></code></td>
						<td><?php echo esc_html( $row['robots'] . ' / ' . $row['schema'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php esc_html_e( 'Sitemaps:', 'islam' ); ?>
			<a href="<?php echo esc_url( $this->get_root_home_url( '/islam-sitemap.xml' ) ); ?>" target="_blank" rel="noopener">islam-sitemap.xml</a>,
			<a href="<?php echo esc_url( $this->get_root_home_url( '/islam-quran-sitemap.xml' ) ); ?>" target="_blank" rel="noopener">islam-quran-sitemap.xml</a>
		</p>
		<?php
	}


	private function get_seo_preview_rows() {
		return array(
			$this->build_seo_preview_row( 'Islam index', 'ইসলাম রেফারেন্স লাইব্রেরি', $this->get_reference_intro( 'islam' ), $this->get_root_home_url( '/islam/' ), 'index, follow', 'CollectionPage' ),
			$this->build_seo_preview_row( 'Quran ayah', 'কোরআন ২:২৫৫', 'কোরআন ২:২৫৫ আয়াতের আরবি মূল, ইংরেজি ও বাংলা অনুবাদ এবং আয়াতভিত্তিক তাফসীর একসাথে পড়ুন।', $this->get_root_home_url( $this->get_quran_route_base() . '2/255/' ), 'index, follow', 'Article' ),
			$this->build_seo_preview_row( 'Hadith range', 'সহীহ বুখারী: হাদিস ১-৭', 'সহীহ বুখারীর নির্বাচিত হাদিসগুলো একই পাতায় আরবি মূল, বাংলা অনুবাদ, হাদিসের মান ও বর্ণনাকারীসহ পড়ুন।', $this->get_root_home_url( $this->get_hadith_route_base() . 'bukhari/1-7/' ), 'index, follow', 'Article' ),
			$this->build_seo_preview_row( 'Fathul Bari volume', 'ফাতহুল বারী বাংলা: খণ্ড ১', 'ফাতহুল বারী বাংলা খণ্ড ১: সহীহ বুখারীর ব্যাখ্যা, আরবি মূল ও বাংলা অনুবাদসহ পড়ুন।', $this->get_root_home_url( $this->get_fathul_bari_route_base() . 'vol-1/' ), 'index, follow', 'CollectionPage' ),
			$this->build_seo_preview_row( 'Fatwa range', 'ইবনে তাইমিয়্যার ফতোয়া: খণ্ড ৫ পৃষ্ঠা ২৮০-২৮৪', 'মাজমু আল-ফাতাওয়া বাংলা অনুবাদ ও আরবি মূল: খণ্ড ৫ পৃষ্ঠা ২৮০-২৮৪ একসাথে পড়ুন।', $this->get_root_home_url( $this->get_fatwa_route_base() . 'taymiyya/vol-5/280-284/' ), 'index, follow', 'Article' ),
		);
	}


	private function build_seo_preview_row( $label, $title, $description, $canonical, $robots, $schema ) {
		return array(
			'label'       => $label,
			'title'       => $this->apply_seo_template( $this->get_seo_title_template(), $title, $description, $canonical ),
			'description' => $this->limit_meta_description( $this->apply_seo_template( $this->get_seo_description_template(), $title, $description, $canonical ) ),
			'canonical'   => $canonical,
			'robots'      => $robots,
			'schema'      => $schema,
		);
	}


	private function render_islam_index() {
		$items = array();
		foreach ( $this->get_modules() as $key => $module ) {
			if ( empty( $module['enabled'] ) ) {
				continue;
			}

			$items[] = array(
				'title' => $this->value( $module, 'title_bn', $this->module_label( $key ) ),
				'text'  => $this->value( $module, 'description_bn', $this->module_description( $key ) ),
				'url'   => $this->module_url( $key ),
			);
		}
		?>
		<article class="ss-islam-shell">
			<header class="ss-islam-hero">
				<p class="ss-islam-kicker"><?php esc_html_e( 'Reference Library', 'islam' ); ?></p>
				<h1><?php esc_html_e( 'ইসলাম', 'islam' ); ?></h1>
				<p><?php esc_html_e( 'কোরআন, হাদিস, তাফসীর ও সীরাত এক জায়গায়।', 'islam' ); ?></p>
			</header>
			<?php $this->render_intro_panel( $this->get_reference_intro( 'islam' ) ); ?>
			<div class="ss-islam-grid">
				<?php foreach ( $items as $item ) : ?>
					<a class="ss-islam-card" href="<?php echo esc_url( $item['url'] ); ?>">
						<strong><?php echo esc_html( $item['title'] ); ?></strong>
						<span><?php echo esc_html( $item['text'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</article>
		<?php
	}


	private function migrate_options() {
		if ( false === get_option( self::OPTION_CACHE_MAX_MB, false ) ) {
			update_option( self::OPTION_CACHE_MAX_MB, self::DEFAULT_CACHE_MAX_MB );
		}
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_ENABLED, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_ENABLED, 0 ); }
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_MAX, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_MAX, 3 ); }
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_RELATED_ENABLED, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_RELATED_ENABLED, 1 ); }
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_RELATED_TITLE, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_RELATED_TITLE, 'সংশয়ের প্রাসঙ্গিক লেখা' ); }
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_RULES, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_RULES, '[]' ); }
		if ( false === get_option( self::OPTION_INTERNAL_LINKS_RULES_URL, false ) ) { update_option( self::OPTION_INTERNAL_LINKS_RULES_URL, '' ); }
		$this->migrate_tafsir_module();
		$this->migrate_books_options();
		$this->migrate_reference_search_options();
		$this->migrate_sources_option( self::OPTION_QURAN_SOURCES, $this->default_quran_sources_text() );
		$this->migrate_sources_option( self::OPTION_TAFSIR_SOURCES, $this->default_tafsir_sources_text() );
		$this->migrate_fathul_bari_volumes_option();
		$this->remove_sources_from_option( self::OPTION_TAFSIR_SOURCES, array( 'bn-fathul-majid' ) );
		$this->replace_sources_in_option( self::OPTION_TAFSIR_SOURCES, $this->default_tafsir_sources_text(), array( 'bn-tafsir-ibn-kathir', 'bn-tafsir-abu-bakr-zakaria' ) );
	}


	private function migrate_books_options() {
		if ( '' === trim( (string) get_option( self::OPTION_BOOKS_CATALOG, '' ) ) ) {
			update_option( self::OPTION_BOOKS_CATALOG, $this->default_books_catalog_json() );
		}
		if ( '' === trim( (string) get_option( self::OPTION_BOOKS_BASE_SLUG, '' ) ) ) {
			update_option( self::OPTION_BOOKS_BASE_SLUG, self::DEFAULT_BOOKS_BASE_SLUG );
		}
		if ( '' === trim( (string) get_option( self::OPTION_BOOKS_TITLE, '' ) ) ) {
			update_option( self::OPTION_BOOKS_TITLE, self::DEFAULT_BOOKS_TITLE );
		}
		if ( '' === trim( (string) get_option( self::OPTION_BOOKS_DESCRIPTION, '' ) ) ) {
			update_option( self::OPTION_BOOKS_DESCRIPTION, self::DEFAULT_BOOKS_DESCRIPTION );
		}
		if ( '' === trim( (string) get_option( self::OPTION_BOOKS_SEARCH_ENGINE_ID, '' ) ) ) {
			update_option( self::OPTION_BOOKS_SEARCH_ENGINE_ID, self::DEFAULT_BOOKS_SEARCH_ENGINE_ID );
		}
		if ( false === get_option( self::OPTION_BOOKS_ENABLED, false ) ) {
			update_option( self::OPTION_BOOKS_ENABLED, 1 );
		}
		if ( false === get_option( self::OPTION_BOOKS_SITEMAP, false ) ) {
			update_option( self::OPTION_BOOKS_SITEMAP, 1 );
		}
	}


	private function migrate_reference_search_options() {
		if ( false === get_option( self::OPTION_REFERENCE_SEARCH_ENABLED, false ) ) {
			update_option( self::OPTION_REFERENCE_SEARCH_ENABLED, 1 );
		}
		if ( false === get_option( self::OPTION_REFERENCE_SEARCH_GLOBAL, false ) ) {
			update_option( self::OPTION_REFERENCE_SEARCH_GLOBAL, 1 );
		}
		if ( false === get_option( self::OPTION_LIBRARY_SIDEBAR_ENABLED, false ) ) {
			update_option( self::OPTION_LIBRARY_SIDEBAR_ENABLED, 1 );
		}
		if ( false === get_option( self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND, false ) ) {
			update_option( self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND, 1 );
		}
		if ( '' === trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_CX, '' ) ) ) {
			update_option( self::OPTION_REFERENCE_SEARCH_CX, self::DEFAULT_REFERENCE_SEARCH_CX );
		}
		if ( '' === trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_TITLE, '' ) ) ) {
			update_option( self::OPTION_REFERENCE_SEARCH_TITLE, self::DEFAULT_REFERENCE_SEARCH_TITLE );
		}
		if ( '' === trim( (string) get_option( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER, '' ) ) ) {
			update_option( self::OPTION_REFERENCE_SEARCH_PLACEHOLDER, self::DEFAULT_REFERENCE_SEARCH_PLACEHOLDER );
		}
	}


	private function migrate_tafsir_module() {
		$current  = get_option( self::OPTION_MODULES, array() );
		$current  = is_array( $current ) ? $current : array();
		$defaults = $this->get_default_modules();

		$current['tafsir'] = $defaults['tafsir'];
		update_option( self::OPTION_MODULES, $this->sanitize_modules( $current ) );
	}


	private function migrate_fathul_bari_volumes_option() {
		$current = get_option( self::OPTION_FATHUL_BARI_VOLUMES, '' );
		if ( '' === trim( (string) $current ) ) {
			update_option( self::OPTION_FATHUL_BARI_VOLUMES, $this->default_fathul_bari_volumes_text() );
			return;
		}

		$current_volumes = $this->parse_fathul_bari_volumes_text( $current );
		$default_lines   = preg_split( '/\r\n|\r|\n/', $this->default_fathul_bari_volumes_text() );
		$lines           = preg_split( '/\r\n|\r|\n/', (string) $current );

		foreach ( $default_lines as $line ) {
			$parts  = array_map( 'trim', explode( '|', $line ) );
			$volume = ! empty( $parts[0] ) ? absint( $parts[0] ) : 0;
			if ( $volume && empty( $current_volumes[ $volume ] ) ) {
				$lines[] = $line;
			}
		}

		update_option( self::OPTION_FATHUL_BARI_VOLUMES, $this->sanitize_fathul_bari_volumes_text( implode( "\n", $lines ) ) );
	}


	private function migrate_sources_option( $option, $default_text ) {
		$current = get_option( $option, '' );
		if ( '' === trim( (string) $current ) ) {
			update_option( $option, $default_text );
			return;
		}

		$current_lines = preg_split( '/\r\n|\r|\n/', (string) $current );
		$known_slugs   = array();
		foreach ( $current_lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( ! empty( $parts[0] ) ) {
				$known_slugs[ sanitize_key( $parts[0] ) ] = true;
			}
		}

		$lines = $current_lines;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $default_text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$slug  = ! empty( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
			if ( $slug && empty( $known_slugs[ $slug ] ) ) {
				$lines[] = $line;
			}
		}

		update_option( $option, $this->sanitize_sources_text( implode( "\n", $lines ) ) );
	}


	private function remove_sources_from_option( $option, $remove_slugs ) {
		$remove_slugs = array_fill_keys( array_map( 'sanitize_key', (array) $remove_slugs ), true );
		$current      = get_option( $option, '' );
		$lines        = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $current ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$slug  = ! empty( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
			if ( $slug && empty( $remove_slugs[ $slug ] ) ) {
				$lines[] = $line;
			}
		}

		update_option( $option, $this->sanitize_sources_text( implode( "\n", $lines ) ) );
	}


	private function replace_sources_in_option( $option, $default_text, $replace_slugs ) {
		$replace_slugs = array_fill_keys( array_map( 'sanitize_key', (array) $replace_slugs ), true );
		$defaults      = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $default_text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$slug  = ! empty( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
			if ( $slug && isset( $replace_slugs[ $slug ] ) ) {
				$defaults[ $slug ] = $line;
			}
		}

		if ( empty( $defaults ) ) {
			return;
		}

		$current = get_option( $option, '' );
		$lines   = array();
		$seen    = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $current ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$slug  = ! empty( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
			if ( $slug && isset( $defaults[ $slug ] ) ) {
				$lines[]      = $defaults[ $slug ];
				$seen[ $slug ] = true;
				continue;
			}

			if ( '' !== trim( $line ) ) {
				$lines[] = $line;
			}
		}

		foreach ( $defaults as $slug => $line ) {
			if ( empty( $seen[ $slug ] ) ) {
				$lines[] = $line;
			}
		}

		update_option( $option, $this->sanitize_sources_text( implode( "\n", $lines ) ) );
	}


	public function sanitize_base_url( $value ) {
		$value = $this->sanitize_remote_url( $value );
		return $value ? untrailingslashit( $value ) : '';
	}


	/**
	 * Sanitize a URL used as a server-side data source.
	 *
	 * WordPress performs the network-level private/loopback validation. The
	 * allowlist keeps data-source settings limited to the known CDN/API hosts.
	 */
	public function sanitize_remote_url( $value ) {
		$value = esc_url_raw( trim( (string) $value ) );
		if ( '' === $value || 'https' !== strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) ) ) {
			return '';
		}

		if ( function_exists( 'wp_http_validate_url' ) && false === wp_http_validate_url( $value ) ) {
			return '';
		}

		$host = strtolower( (string) wp_parse_url( $value, PHP_URL_HOST ) );
		$allowed_hosts = array( 'cdn.shongshoy.com', 'cms.shongshoy.com', 'shongshoy.com', 'www.shongshoy.com', 'api.quran.com' );
		if ( ! in_array( $host, $allowed_hosts, true ) ) {
			return '';
		}

		return $value;
	}


	public function sanitize_cache_hours( $value ) {
		return min( 168, max( 1, absint( $value ) ) );
	}


	public function sanitize_cache_max_mb( $value ) {
		return min( 2048, max( 32, absint( $value ) ) );
	}


	public function sanitize_chapter_limit( $value ) {
		return min( 500, max( 20, absint( $value ) ) );
	}


	public function sanitize_reference_group_size( $value ) {
		return min( 20, max( 1, absint( $value ) ) );
	}


	public function sanitize_tafsir_group_size( $value ) {
		return 5;
	}


	public function sanitize_qurtubi_total_pages( $value ) {
		return min( 100000, max( 1, absint( $value ) ) );
	}


	public function sanitize_checkbox( $value ) {
		return empty( $value ) ? 0 : 1;
	}

	public function sanitize_internal_link_max( $value ) {
		return min( 4, max( 2, absint( $value ) ) );
	}

	public function sanitize_internal_link_rules_json( $value ) {
		$rules = is_array( $value ) ? $value : json_decode( (string) $value, true );
		$clean = array();
		$home_host = strtolower( (string) wp_parse_url( $this->get_root_home_url(), PHP_URL_HOST ) );
		$home_host = preg_replace( '/^www\./i', '', $home_host );
		foreach ( (array) $rules as $index => $rule ) {
			if ( ! is_array( $rule ) ) { continue; }
			$url = esc_url_raw( trim( (string) $this->value( $rule, 'url', '' ) ) );
			if ( '' === $url ) { continue; }
			$url_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$url_host = preg_replace( '/^www\./i', '', $url_host );
			if ( $url_host && $url_host !== $home_host ) { continue; }
			$keywords = $this->value( $rule, 'keywords', array() );
			$variants = $this->value( $rule, 'variants', array() );
			if ( is_string( $keywords ) ) { $keywords = preg_split( '/[,\r\n]+/u', $keywords ); }
			if ( is_string( $variants ) ) { $variants = preg_split( '/[,\r\n]+/u', $variants ); }
			$keywords = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', (array) $keywords ) ) ) ) );
			$variants = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', (array) $variants ) ) ) ) );
			if ( empty( $keywords ) && empty( $variants ) ) { continue; }
			$clean[] = array(
				'id' => sanitize_key( $this->value( $rule, 'id', 'rule-' . ( $index + 1 ) ) ),
				'enabled' => empty( $rule['enabled'] ) ? 0 : 1,
				'label' => sanitize_text_field( $this->value( $rule, 'label', $url ) ),
				'url' => $url,
				'section' => in_array( $this->value( $rule, 'section', 'all' ), array( 'all', 'islam', 'books' ), true ) ? $this->value( $rule, 'section', 'all' ) : 'all',
				'related' => ! isset( $rule['related'] ) || ! empty( $rule['related'] ) ? 1 : 0,
				'keywords' => $keywords,
				'variants' => $variants,
			);
		}
		return wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}


	public function sanitize_plain_text( $value ) {
		return sanitize_text_field( (string) $value );
	}


	public function sanitize_search_engine_id( $value ) {
		return preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $value );
	}


	public function sanitize_cse_id( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );

		if ( preg_match( '/[?&]cx=([A-Za-z0-9_-]+)/', $value, $match ) ) {
			$value = $match[1];
		}

		$value = preg_replace( '/[^A-Za-z0-9_-]/', '', $value );

		return $value ? $value : self::DEFAULT_REFERENCE_SEARCH_CX;
	}


	// sanitize_text_field treats the beginning of %description% as a percent-encoded byte.
	private function clean_template_tokens( $value ) {
		$value = trim( (string) $value );
		if ( 'scription%' === $value ) $value = '%description%';
		$protected = str_replace( '%description%', '{ss_description_token}', $value );
		return str_replace( '{ss_description_token}', '%description%', sanitize_text_field( $protected ) );
	}

	public function sanitize_seo_template( $value ) {
		$value = $this->clean_template_tokens( $value );
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
		return '' === $value ? self::DEFAULT_SEO_TITLE_TEMPLATE : $value;
	}


	public function sanitize_seo_description_template( $value ) {
		$value = $this->clean_template_tokens( $value );
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
		return '' === $value ? self::DEFAULT_SEO_DESCRIPTION_TEMPLATE : $value;
	}


	public function sanitize_optional_url( $value ) {
		$value = esc_url_raw( trim( (string) $value ) );
		if ( '' === $value || 'https' !== strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) ) ) {
			return '';
		}
		if ( function_exists( 'wp_http_validate_url' ) && false === wp_http_validate_url( $value ) ) {
			return '';
		}
		return $value;
	}


	public function sanitize_sources_text( $value ) {
		$clean = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $value ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 4 ) {
				continue;
			}

			$parts[0] = sanitize_key( $parts[0] );
			$parts[1] = sanitize_text_field( $parts[1] );
			$parts[2] = sanitize_text_field( $parts[2] );
			$parts[3] = trim( sanitize_text_field( $parts[3] ), " \t\n\r\0\x0B/" );
			$parts[4] = isset( $parts[4] ) ? sanitize_key( $parts[4] ) : 'bn';

			$clean[] = implode( '|', array_slice( $parts, 0, 5 ) );
		}

		return implode( "\n", $clean );
	}


	public function sanitize_fathul_bari_volumes_text( $value ) {
		$clean = array();
		foreach ( $this->parse_fathul_bari_volumes_text( $value ) as $meta ) {
			$parts = array();
			foreach ( (array) $this->value( $meta, 'parts', array() ) as $part ) {
				$parts[] = absint( $part['part'] ) . ':' . absint( $part['first_sequence'] ) . '-' . absint( $part['last_sequence'] );
			}

			if ( empty( $parts ) ) {
				continue;
			}

			$clean[] = implode(
				'|',
				array(
					absint( $meta['volume'] ),
					trim( sanitize_text_field( $meta['folder'] ), " \t\n\r\0\x0B/" ),
					$this->normalize_fathul_bari_file_pattern( $meta['ar_pattern'] ),
					$this->normalize_fathul_bari_file_pattern( $meta['bn_pattern'] ),
					absint( $meta['first_sequence'] ),
					absint( $meta['last_sequence'] ),
					absint( $meta['first_printed_page'] ),
					absint( $meta['last_printed_page'] ),
					implode( ',', $parts ),
				)
			);
		}

		return implode( "\n", $clean );
	}


		public function sanitize_modules( $value ) {
			$defaults = $this->get_default_modules();
			$value    = is_array( $value ) ? $value : array();
			$modules  = array();
			$routes   = array();

		foreach ( $defaults as $key => $default ) {
			$input = isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : array();
			$route = $this->sanitize_slug_value( $this->value( $input, 'route', $default['route'] ), $default['route'] );
			if ( isset( $routes[ $route ] ) ) {
				$route = $this->sanitize_slug_value( $default['route'], $key );
			}
			if ( isset( $routes[ $route ] ) ) {
				$route = $this->sanitize_slug_value( $key, $key );
			}
			$routes[ $route ] = true;

			$modules[ $key ] = array(
				'enabled'        => isset( $value[ $key ] ) ? ( empty( $input['enabled'] ) ? 0 : 1 ) : ( empty( $default['enabled'] ) ? 0 : 1 ),
				'title_bn'       => sanitize_text_field( $this->value( $input, 'title_bn', $default['title_bn'] ) ),
				'description_bn' => sanitize_text_field( $this->value( $input, 'description_bn', $default['description_bn'] ) ),
				'route'          => $route,
				'folder'         => trim( sanitize_text_field( $this->value( $input, 'folder', $default['folder'] ) ), " \t\n\r\0\x0B/" ),
				'index_file'     => trim( sanitize_text_field( $this->value( $input, 'index_file', $default['index_file'] ) ), " \t\n\r\0\x0B/" ),
			);

			if ( '' === $modules[ $key ]['folder'] ) {
				$modules[ $key ]['folder'] = $default['folder'];
			}
			if ( '' === $modules[ $key ]['index_file'] ) {
				$modules[ $key ]['index_file'] = $default['index_file'];
			}
		}

			return $modules;
		}


		public function handle_save_settings() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to save these settings.', 'islam' ) );
			}

			check_admin_referer( 'shongshoy_islam_save_settings' );

			$posted  = wp_unslash( $_POST );
			$section = isset( $posted['shongshoy_islam_admin_section'] ) ? sanitize_key( $posted['shongshoy_islam_admin_section'] ) : 'overview';

			$this->update_posted_option( $posted, self::OPTION_DATA_PREFIX, 'sanitize_data_prefix' );
			$this->update_posted_option( $posted, self::OPTION_ISLAM_BASE_URL, 'sanitize_base_url' );
			$this->update_posted_option( $posted, self::OPTION_HADITH_BASE_URL, 'sanitize_base_url' );
			$this->update_posted_option( $posted, self::OPTION_QURAN_API_URL, 'sanitize_base_url' );
			$this->update_posted_option( $posted, self::OPTION_QURTUBI_PAGE_PREFIX, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_QURTUBI_SUMMARY_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_QURTUBI_VOLUME_MANIFEST_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_QURTUBI_AYAH_MAP_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_QURTUBI_TOTAL_PAGES, 'sanitize_qurtubi_total_pages' );
			$this->update_posted_option( $posted, self::OPTION_MANTHUR_PAGE_PREFIX, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_MANTHUR_SUMMARY_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_MANTHUR_VOLUME_MANIFEST_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_MANTHUR_AYAH_MAP_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_MANTHUR_TOTAL_PAGES, 'sanitize_qurtubi_total_pages' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_BASE_SLUG, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_TITLE, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_DESCRIPTION, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_SEARCH_ENGINE_ID, 'sanitize_search_engine_id' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_CATALOG, 'sanitize_books_catalog' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_RULES, 'sanitize_internal_link_rules_json' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_RULES_URL, 'sanitize_remote_url' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_ENABLED, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_MAX, 'sanitize_internal_link_max' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_RELATED_ENABLED, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_INTERNAL_LINKS_RELATED_TITLE, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_ENABLED, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_BOOKS_SITEMAP, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_CACHE_HOURS, 'sanitize_cache_hours' );
			$this->update_posted_option( $posted, self::OPTION_CACHE_MAX_MB, 'sanitize_cache_max_mb' );
			$this->update_posted_option( $posted, self::OPTION_CHAPTER_LIMIT, 'sanitize_chapter_limit' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_GROUP_SIZE, 'sanitize_reference_group_size' );
			$this->update_posted_option( $posted, self::OPTION_TAFSIR_GROUP_SIZE, 'sanitize_tafsir_group_size' );
			$this->update_posted_option( $posted, self::OPTION_QURAN_SOURCES, 'sanitize_sources_text' );
			$this->update_posted_option( $posted, self::OPTION_TAFSIR_SOURCES, 'sanitize_sources_text' );
			$this->update_posted_option( $posted, self::OPTION_FATHUL_BARI_VOLUMES, 'sanitize_fathul_bari_volumes_text' );
			$this->update_posted_option( $posted, self::OPTION_SEO_TITLE_SUFFIX, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_SEO_SEPARATOR, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_SEO_TITLE_TEMPLATE, 'sanitize_seo_template' );
			$this->update_posted_option( $posted, self::OPTION_SEO_DESCRIPTION_TEMPLATE, 'sanitize_seo_description_template' );
			$this->update_posted_option( $posted, self::OPTION_SEO_DEFAULT_IMAGE, 'sanitize_optional_url' );
			$this->update_posted_option( $posted, self::OPTION_ENABLE_SEO_HEAD, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_SEARCH_ENABLED, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_SEARCH_GLOBAL, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_LIBRARY_SIDEBAR_ENABLED, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_LIBRARY_SIDEBAR_AUTO_EXPAND, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_SEARCH_CX, 'sanitize_cse_id' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_SEARCH_TITLE, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_REFERENCE_SEARCH_PLACEHOLDER, 'sanitize_plain_text' );
			$this->update_posted_option( $posted, self::OPTION_INCLUDE_SINGLE_HADITH_SITEMAP, 'sanitize_checkbox' );
			$this->update_posted_option( $posted, self::OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP, 'sanitize_checkbox' );

			if ( isset( $posted[ self::OPTION_MODULES ] ) && is_array( $posted[ self::OPTION_MODULES ] ) ) {
				$current_modules = get_option( self::OPTION_MODULES, array() );
				$current_modules = is_array( $current_modules ) ? $current_modules : array();
				foreach ( $posted[ self::OPTION_MODULES ] as $module_key => $module_input ) {
					$module_key = sanitize_key( $module_key );
					if ( ! is_array( $module_input ) ) {
						continue;
					}
					$current_modules[ $module_key ] = $module_input;
				}
				update_option( self::OPTION_MODULES, $this->sanitize_modules( $current_modules ) );
			}

			$queued = $this->clear_remote_cache();
			$this->add_rewrite_rules();
			flush_rewrite_rules( false );

			$redirect = add_query_arg( 'ss_islam_saved', '1', $this->admin_section_url( $section ) );
			if ( ! $queued ) {
				$redirect = add_query_arg( 'ss_islam_cache', 'failed', $redirect );
			}
			wp_safe_redirect( $redirect );
			exit;
		}


		private function update_posted_option( $posted, $option, $sanitize_method ) {
			if ( ! array_key_exists( $option, $posted ) || ! method_exists( $this, $sanitize_method ) ) {
				return;
			}

			update_option( $option, $this->{$sanitize_method}( $posted[ $option ] ) );
		}


		public function handle_clear_cache() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to clear this cache.', 'islam' ) );
			}

			check_admin_referer( 'shongshoy_islam_clear_cache' );
			$queued = $this->clear_remote_cache();

			$posted   = wp_unslash( $_POST );
			$section  = isset( $posted['shongshoy_islam_admin_section'] ) ? sanitize_key( $posted['shongshoy_islam_admin_section'] ) : 'overview';
			$redirect = add_query_arg( 'ss_islam_cache', $queued ? 'queued' : 'failed', $this->admin_section_url( $section ) );
			wp_safe_redirect( $redirect );
			exit;
		}


	public function maybe_flush_rewrites( $option, $old_value, $value ) {
		if ( self::OPTION_MODULES === $option ) {
			flush_rewrite_rules( false );
		}
	}


	public function maybe_flush_rewrites_on_add( $option, $value ) {
		if ( self::OPTION_MODULES === $option ) {
			flush_rewrite_rules( false );
		}
	}


	public function maybe_migrate_options( $flush = true ) {
		$current = (string) get_option( self::OPTION_VERSION, '' );
		$previous = '' !== $current ? $current : (string) get_option( 'shongshoy_islam_version', '' );
		if ( $current === SHONGSHOY_REFERENCE_LIBRARY_VERSION ) {
			return;
		}

		// Patch releases must not reapply historical source/module defaults.
		if ( '' === $current && ( '' === $previous || version_compare( $previous, '1.14.13', '<' ) ) ) {
			$this->migrate_options();
			$this->schedule_legacy_cache_cleanup();
		}
		update_option( self::OPTION_VERSION, SHONGSHOY_REFERENCE_LIBRARY_VERSION );
		$this->reset_file_cache_cleanup_schedule();
		if ( '' === $current && '' !== $previous && version_compare( $previous, '1.14.12', '<' ) ) {
			$this->queue_file_cache_clear();
		}
		if ( $flush ) {
			$this->add_rewrite_rules();
			flush_rewrite_rules( false );
		}
	}


	private function clear_remote_cache() {
		$queued = $this->queue_file_cache_clear();

		$deleted = $this->delete_legacy_database_cache_batch( 5000 );
		if ( $deleted >= 5000 ) {
			$this->schedule_legacy_cache_cleanup();
		}
		return $queued;
	}

}
