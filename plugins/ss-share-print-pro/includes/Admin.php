<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SS_SPP_Admin {
	private $option_key = SS_SPP_OPTION_KEY;
	private $old_prefix = 's';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_filter( 'plugin_action_links_' . SS_SPP_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	public function admin_assets( $hook ) {
		if ( 'toplevel_page_ss-spp' !== $hook ) {
			return;
		}

		wp_register_style( 'ss-spp-admin', false, array(), SS_SPP_VERSION );
		wp_enqueue_style( 'ss-spp-admin' );
		wp_add_inline_style( 'ss-spp-admin', '.ss-spp-admin{max-width:1180px}.ss-spp-admin-hero{display:flex;justify-content:space-between;gap:24px;align-items:flex-start;background:#172033;color:#fff;padding:28px 32px;margin:20px 0 24px;border-radius:10px}.ss-spp-admin-hero h1{color:#fff;margin:0 0 8px;font-size:28px}.ss-spp-admin-hero p{margin:0;color:#cbd5e1;max-width:680px}.ss-spp-admin-badge{background:#d7f9e5;color:#11633a;border-radius:999px;padding:8px 12px;font-weight:600;white-space:nowrap}.ss-spp-admin-grid{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:24px;align-items:start}.ss-spp-admin-main,.ss-spp-admin-card{background:#fff;border:1px solid #dcdcde;border-radius:8px}.ss-spp-admin-main{padding:8px 24px 24px}.ss-spp-admin-card{padding:20px}.ss-spp-admin-card h2{font-size:16px;margin:0 0 16px}.ss-spp-admin-card dl{margin:0}.ss-spp-admin-card dt{color:#646970;font-size:12px;text-transform:uppercase;letter-spacing:.04em;margin-top:14px}.ss-spp-admin-card dd{margin:4px 0 0;font-weight:600}.ss-spp-admin-status{color:#11633a}.ss-spp-admin .form-table th{width:220px}.ss-spp-admin .form-table td{padding-top:18px;padding-bottom:18px}.ss-spp-admin .ss-spp-preview{display:flex;gap:6px;flex-wrap:wrap;padding:12px;background:#f6f7f7;border:1px solid #e2e4e7;border-radius:6px}.ss-spp-admin .ss-spp-preview span{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:999px;background:#1877f2;color:#fff;font-size:12px;font-weight:700}.ss-spp-admin .ss-spp-preview span:nth-child(2){background:#111}.ss-spp-admin .ss-spp-preview span:nth-child(3){background:#25d366}.ss-spp-admin .ss-spp-preview span:nth-child(4){background:#0a66c2}.ss-spp-admin .ss-spp-preview span:nth-child(5){background:#229ed9}.ss-spp-admin .submit{padding-top:24px;border-top:1px solid #e2e4e7}@media(max-width:900px){.ss-spp-admin-grid{grid-template-columns:1fr}.ss-spp-admin-hero{padding:22px;flex-direction:column}.ss-spp-admin-badge{white-space:normal}}' );
	}

	public function plugin_action_links( $links ) {
		$settings_url = admin_url( 'admin.php?page=ss-spp' );
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Settings', 'ss-share-print-pro' )
			)
		);
		return $links;
	}

	public function menu() {
		add_menu_page(
			esc_html__( 'Share & Print', 'ss-share-print-pro' ),
			esc_html__( 'Share & Print', 'ss-share-print-pro' ),
			'manage_options',
			'ss-spp',
			array( $this, 'settings_page' ),
			'dashicons-share',
			82
		);
	}

	public function settings() {
		$current          = ss_spp_get_options();
		$this->old_prefix = isset( $current['shortlink_prefix'] ) ? (string) $current['shortlink_prefix'] : 's';

		register_setting(
			'ss_spp_group',
			$this->option_key,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => ss_spp_default_options(),
			)
		);

		add_settings_section( 'ss_spp_main', esc_html__( 'General', 'ss-share-print-pro' ), '__return_false', 'ss-spp' );
		add_settings_field( 'enabled_platforms', esc_html__( 'Enabled Platforms', 'ss-share-print-pro' ), array( $this, 'field_enabled_platforms' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'enabled_post_types', esc_html__( 'Auto-insert Post Types', 'ss-share-print-pro' ), array( $this, 'field_enabled_post_types' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'position', esc_html__( 'Auto-insert Position', 'ss-share-print-pro' ), array( $this, 'field_position' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'button_shape', esc_html__( 'Button Shape', 'ss-share-print-pro' ), array( $this, 'field_button_shape' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'button_style', esc_html__( 'Button Style', 'ss-share-print-pro' ), array( $this, 'field_button_style' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'button_labels', esc_html__( 'Button Labels', 'ss-share-print-pro' ), array( $this, 'field_button_labels' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'mobile_behavior', esc_html__( 'Mobile Behavior', 'ss-share-print-pro' ), array( $this, 'field_mobile_behavior' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'icon_size', esc_html__( 'Icon Size', 'ss-share-print-pro' ), array( $this, 'field_icon_size' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'open_new_tab', esc_html__( 'Open Links in New Tab', 'ss-share-print-pro' ), array( $this, 'field_open_new_tab' ), 'ss-spp', 'ss_spp_main' );
		add_settings_field( 'prepend_text', esc_html__( 'Prepend Label', 'ss-share-print-pro' ), array( $this, 'field_prepend_text' ), 'ss-spp', 'ss_spp_main' );

		add_settings_section( 'ss_spp_short', esc_html__( 'Shortlink', 'ss-share-print-pro' ), '__return_false', 'ss-spp' );
		add_settings_field( 'shortlink_method', esc_html__( 'Method', 'ss-share-print-pro' ), array( $this, 'field_shortlink_method' ), 'ss-spp', 'ss_spp_short' );
		add_settings_field( 'shortlink_prefix', esc_html__( 'Path Prefix', 'ss-share-print-pro' ), array( $this, 'field_shortlink_prefix' ), 'ss-spp', 'ss_spp_short' );
		add_settings_field( 'language_link_mode', esc_html__( 'Language-aware Links', 'ss-share-print-pro' ), array( $this, 'field_language_link_mode' ), 'ss-spp', 'ss_spp_short' );
		add_settings_field( 'tracking_enabled', esc_html__( 'Share Click Events', 'ss-share-print-pro' ), array( $this, 'field_tracking_enabled' ), 'ss-spp', 'ss_spp_short' );

		add_settings_section( 'ss_spp_print', esc_html__( 'Print View', 'ss-share-print-pro' ), '__return_false', 'ss-spp' );
		add_settings_field( 'print_show_toc', esc_html__( 'Table of Contents', 'ss-share-print-pro' ), array( $this, 'field_print_show_toc' ), 'ss-spp', 'ss_spp_print' );
		add_settings_field( 'toc_heading', esc_html__( 'TOC Heading', 'ss-share-print-pro' ), array( $this, 'field_toc_heading' ), 'ss-spp', 'ss_spp_print' );
		add_settings_field( 'linkify_media', esc_html__( 'Media Handling', 'ss-share-print-pro' ), array( $this, 'field_linkify_media' ), 'ss-spp', 'ss_spp_print' );
		add_settings_field( 'print_logo_url', esc_html__( 'Logo URL', 'ss-share-print-pro' ), array( $this, 'field_print_logo_url' ), 'ss-spp', 'ss_spp_print' );
		add_settings_field( 'additional_css', esc_html__( 'Extra Print CSS', 'ss-share-print-pro' ), array( $this, 'field_additional_css' ), 'ss-spp', 'ss_spp_print' );
		add_settings_field( 'copyright_html', esc_html__( 'Footer HTML', 'ss-share-print-pro' ), array( $this, 'field_copyright_html' ), 'ss-spp', 'ss_spp_print' );

	}

	public function sanitize( $input ) {
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$defaults = ss_spp_default_options();
		$out      = array();

		$allowed_platforms = SS_SPP_Frontend::allowed_platforms();
		$platforms         = isset( $input['enabled_platforms'] ) && is_array( $input['enabled_platforms'] ) ? $input['enabled_platforms'] : array();
		$platforms         = array_map( 'sanitize_key', $platforms );
		$out['enabled_platforms'] = array_values( array_intersect( $allowed_platforms, $platforms ) );

		$public_types = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
		$post_types   = isset( $input['enabled_post_types'] ) && is_array( $input['enabled_post_types'] ) ? $input['enabled_post_types'] : array();
		$post_types   = array_map( 'sanitize_key', $post_types );
		$out['enabled_post_types'] = array_values( array_intersect( $public_types, $post_types ) );
		if ( empty( $out['enabled_post_types'] ) ) {
			$out['enabled_post_types'] = $defaults['enabled_post_types'];
		}

		$out['position'] = isset( $input['position'] ) && in_array( $input['position'], array( 'before', 'after', 'both', 'shortcode-only' ), true )
			? $input['position']
			: $defaults['position'];

		$out['button_shape'] = isset( $input['button_shape'] ) && in_array( $input['button_shape'], array( 'pill', 'square', 'circle' ), true )
			? $input['button_shape']
			: $defaults['button_shape'];
		$out['button_style'] = isset( $input['button_style'] ) && in_array( $input['button_style'], array( 'neutral', 'brand', 'soft' ), true )
			? $input['button_style']
			: $defaults['button_style'];
		$out['button_labels'] = isset( $input['button_labels'] ) && in_array( $input['button_labels'], array( 'icon-only', 'compact', 'label' ), true )
			? $input['button_labels']
			: $defaults['button_labels'];
		$out['mobile_behavior'] = isset( $input['mobile_behavior'] ) && in_array( $input['mobile_behavior'], array( 'wrap', 'scroll', 'sticky' ), true )
			? $input['mobile_behavior']
			: $defaults['mobile_behavior'];

		$out['icon_size']    = max( 12, min( 64, absint( $input['icon_size'] ?? $defaults['icon_size'] ) ) );
		$out['open_new_tab'] = ! empty( $input['open_new_tab'] ) ? 1 : 0;
		$out['prepend_text'] = sanitize_text_field( $input['prepend_text'] ?? '' );

		$out['shortlink_method'] = isset( $input['shortlink_method'] ) && in_array( $input['shortlink_method'], array( 'path', 'core' ), true )
			? $input['shortlink_method']
			: $defaults['shortlink_method'];

		$prefix = sanitize_title( $input['shortlink_prefix'] ?? $defaults['shortlink_prefix'] );
		$prefix = preg_replace( '/[^a-z0-9\-_]/', '', strtolower( $prefix ) );
		$out['shortlink_prefix'] = $prefix ? $prefix : $defaults['shortlink_prefix'];
		$out['language_link_mode'] = isset( $input['language_link_mode'] ) && in_array( $input['language_link_mode'], array( 'current', 'source' ), true )
			? $input['language_link_mode']
			: $defaults['language_link_mode'];
		$out['tracking_enabled'] = ! empty( $input['tracking_enabled'] ) ? 1 : 0;

		$out['print_show_toc'] = ! empty( $input['print_show_toc'] ) ? 1 : 0;
		$out['toc_heading']    = sanitize_text_field( $input['toc_heading'] ?? $defaults['toc_heading'] );
		$out['linkify_media']  = ! empty( $input['linkify_media'] ) ? 1 : 0;
		$out['print_logo_url'] = esc_url_raw( $input['print_logo_url'] ?? '' );

		$out['additional_css'] = $this->sanitize_css( $input['additional_css'] ?? '' );
		$out['copyright_html'] = wp_kses_post( $input['copyright_html'] ?? '' );

		if ( $out['shortlink_prefix'] !== $this->old_prefix ) {
			update_option( 'ss_spp_needs_flush', 1, false );
		}

		return $out;
	}

	private function sanitize_css( $css ) {
		$css = wp_strip_all_tags( (string) $css );
		$css = str_ireplace( array( '</style', '<style', '<?php', '?>' ), '', $css );
		return trim( $css );
	}

	private function opts() {
		return ss_spp_get_options();
	}

	public function settings_page() {
		if ( get_option( 'ss_spp_needs_flush' ) ) {
			$options = ss_spp_get_options();
			SS_SPP_Frontend::add_shortlink_rewrite_rule( $options['shortlink_prefix'] );
			flush_rewrite_rules();
			delete_option( 'ss_spp_needs_flush' );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Shortlink rewrite rules refreshed.', 'ss-share-print-pro' ) . '</p></div>';
		}
		$options  = $this->opts();
		$polylang = function_exists( 'pll_current_language' ) && function_exists( 'pll_get_post' );
		$languages = $polylang && function_exists( 'pll_languages_list' ) ? pll_languages_list( array( 'fields' => 'name' ) ) : array();
		?>
		<div class="wrap ss-spp-admin">
			<div class="ss-spp-admin-hero">
				<div><h1><?php esc_html_e( 'SS Share & Print Pro', 'ss-share-print-pro' ); ?></h1><p><?php esc_html_e( 'A focused control center for social sharing, language-aware links, shortlinks, and clean print output.', 'ss-share-print-pro' ); ?></p></div>
				<span class="ss-spp-admin-badge"><?php echo $polylang ? esc_html__( 'Polylang connected', 'ss-share-print-pro' ) : esc_html__( 'Polylang fallback active', 'ss-share-print-pro' ); ?></span>
			</div>
			<div class="ss-spp-admin-grid">
				<div class="ss-spp-admin-main">
					<form method="post" action="options.php">
						<?php settings_fields( 'ss_spp_group' ); do_settings_sections( 'ss-spp' ); submit_button(); ?>
					</form>
					<p class="ss-spp-help"><code>[ss_share_print]</code> <?php esc_html_e( 'can be used for a manual toolbar or when auto-insert is set to Shortcode only.', 'ss-share-print-pro' ); ?></p>
				</div>
				<aside class="ss-spp-admin-card">
					<h2><?php esc_html_e( 'Live status', 'ss-share-print-pro' ); ?></h2>
					<div class="ss-spp-preview" aria-label="<?php esc_attr_e( 'Share button preview', 'ss-share-print-pro' ); ?>"><span>f</span><span>X</span><span>wa</span><span>in</span><span>tg</span><span>link</span></div>
					<dl>
						<dt><?php esc_html_e( 'Active platforms', 'ss-share-print-pro' ); ?></dt><dd><?php echo esc_html( (string) count( $options['enabled_platforms'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Language link mode', 'ss-share-print-pro' ); ?></dt><dd><?php echo 'current' === $options['language_link_mode'] ? esc_html__( 'Current translation', 'ss-share-print-pro' ) : esc_html__( 'Source language', 'ss-share-print-pro' ); ?></dd>
						<dt><?php esc_html_e( 'Configured languages', 'ss-share-print-pro' ); ?></dt><dd><?php echo $languages ? esc_html( implode( ', ', $languages ) ) : esc_html__( 'Polylang not detected', 'ss-share-print-pro' ); ?></dd>
						<dt><?php esc_html_e( 'Shortlink', 'ss-share-print-pro' ); ?></dt><dd class="ss-spp-admin-status"><?php echo esc_html( '/' . $options['shortlink_prefix'] . '/...' ); ?></dd>
					</dl>
				</aside>
			</div>
		</div>
		<?php
	}

	public function field_enabled_platforms() {
		$opts = $this->opts();
		$cur  = $opts['enabled_platforms'];
		$labels = array(
			'facebook' => 'Facebook',
			'twitter'  => 'X / Twitter',
			'whatsapp' => 'WhatsApp',
			'linkedin' => 'LinkedIn',
			'telegram' => 'Telegram',
			'reddit'   => 'Reddit',
			'copylink' => 'Copy Link',
			'print'    => 'Print',
		);
		foreach ( SS_SPP_Frontend::allowed_platforms() as $platform ) {
			printf(
				'<label style="display:inline-block;margin:0 14px 8px 0;"><input type="checkbox" name="%1$s[enabled_platforms][]" value="%2$s"%3$s> %4$s</label>',
				esc_attr( $this->option_key ),
				esc_attr( $platform ),
				checked( in_array( $platform, $cur, true ), true, false ),
				esc_html( $labels[ $platform ] )
			);
		}
	}

	public function field_enabled_post_types() {
		$opts       = $this->opts();
		$cur        = $opts['enabled_post_types'];
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		foreach ( $post_types as $type => $object ) {
			printf(
				'<label style="display:inline-block;margin:0 14px 8px 0;"><input type="checkbox" name="%1$s[enabled_post_types][]" value="%2$s"%3$s> %4$s</label>',
				esc_attr( $this->option_key ),
				esc_attr( $type ),
				checked( in_array( $type, $cur, true ), true, false ),
				esc_html( $object->labels->singular_name )
			);
		}
		printf( '<p class="description">%s</p>', esc_html__( 'Shortcode output works regardless of this setting.', 'ss-share-print-pro' ) );
	}

	public function field_position() {
		$this->select_field( 'position', array(
			'before'         => __( 'Before content', 'ss-share-print-pro' ),
			'after'          => __( 'After content', 'ss-share-print-pro' ),
			'both'           => __( 'Before and after content', 'ss-share-print-pro' ),
			'shortcode-only' => __( 'Shortcode only', 'ss-share-print-pro' ),
		) );
	}

	public function field_button_shape() {
		$this->select_field( 'button_shape', array(
			'pill'   => __( 'Pill', 'ss-share-print-pro' ),
			'square' => __( 'Square', 'ss-share-print-pro' ),
			'circle' => __( 'Circle', 'ss-share-print-pro' ),
		) );
	}

	public function field_button_style() {
		$this->select_field( 'button_style', array(
			'neutral' => __( 'Neutral', 'ss-share-print-pro' ),
			'brand'   => __( 'Platform colors', 'ss-share-print-pro' ),
			'soft'    => __( 'Soft tinted', 'ss-share-print-pro' ),
		) );
	}

	public function field_button_labels() {
		$this->select_field( 'button_labels', array(
			'icon-only' => __( 'Icons only', 'ss-share-print-pro' ),
			'compact'   => __( 'Icon plus short label', 'ss-share-print-pro' ),
			'label'     => __( 'Icon plus full label', 'ss-share-print-pro' ),
		) );
	}

	public function field_mobile_behavior() {
		$this->select_field( 'mobile_behavior', array(
			'wrap'   => __( 'Wrap to new rows', 'ss-share-print-pro' ),
			'scroll' => __( 'Single-line horizontal scroll', 'ss-share-print-pro' ),
			'sticky' => __( 'Sticky bottom toolbar', 'ss-share-print-pro' ),
		) );
	}

	public function field_icon_size() {
		$opts = $this->opts();
		printf(
			'<input type="number" min="12" max="64" name="%1$s[icon_size]" value="%2$s"> <span class="description">px</span>',
			esc_attr( $this->option_key ),
			esc_attr( (int) $opts['icon_size'] )
		);
	}

	public function field_open_new_tab() {
		$opts = $this->opts();
		printf(
			'<label><input type="checkbox" name="%1$s[open_new_tab]" value="1"%2$s> %3$s</label>',
			esc_attr( $this->option_key ),
			checked( ! empty( $opts['open_new_tab'] ), true, false ),
			esc_html__( 'Open social share links in a new tab.', 'ss-share-print-pro' )
		);
	}

	public function field_prepend_text() {
		$opts = $this->opts();
		printf(
			'<input type="text" class="regular-text" name="%1$s[prepend_text]" value="%2$s" placeholder="%3$s">',
			esc_attr( $this->option_key ),
			esc_attr( $opts['prepend_text'] ),
			esc_attr__( 'Share:', 'ss-share-print-pro' )
		);
	}

	public function field_shortlink_method() {
		$this->select_field( 'shortlink_method', array(
			'path' => __( 'Path-based shortlink, for example /s/abc/', 'ss-share-print-pro' ),
			'core' => __( 'WordPress core shortlink when available', 'ss-share-print-pro' ),
		) );
	}

	public function field_shortlink_prefix() {
		$opts = $this->opts();
		printf(
			'<input type="text" name="%1$s[shortlink_prefix]" value="%2$s" pattern="[A-Za-z0-9_-]+">',
			esc_attr( $this->option_key ),
			esc_attr( $opts['shortlink_prefix'] )
		);
		printf( '<p class="description">%s</p>', esc_html__( 'Use only letters, numbers, hyphen, or underscore. Rewrite rules refresh automatically after saving.', 'ss-share-print-pro' ) );
	}

	public function field_language_link_mode() {
		$this->select_field( 'language_link_mode', array(
			'current' => __( 'Share the current Polylang translation', 'ss-share-print-pro' ),
			'source'  => __( 'Always share the source post', 'ss-share-print-pro' ),
		) );
		printf( '<p class="description">%s</p>', esc_html__( 'Current translation resolves the English/Bangla permalink, title, shortlink, and print URL from the page being viewed.', 'ss-share-print-pro' ) );
	}

	public function field_tracking_enabled() {
		$opts = $this->opts();
		printf( '<label><input type="checkbox" name="%1$s[tracking_enabled]" value="1"%2$s> %3$s</label>', esc_attr( $this->option_key ), checked( ! empty( $opts['tracking_enabled'] ), true, false ), esc_html__( 'Dispatch a ss_spp_share_click browser event for analytics integrations.', 'ss-share-print-pro' ) );
	}

	public function field_print_show_toc() {
		$opts = $this->opts();
		printf(
			'<label><input type="checkbox" name="%1$s[print_show_toc]" value="1"%2$s> %3$s</label>',
			esc_attr( $this->option_key ),
			checked( ! empty( $opts['print_show_toc'] ), true, false ),
			esc_html__( 'Build a table of contents from H2 and H3 headings.', 'ss-share-print-pro' )
		);
	}

	public function field_toc_heading() {
		$opts = $this->opts();
		printf(
			'<input type="text" class="regular-text" name="%1$s[toc_heading]" value="%2$s">',
			esc_attr( $this->option_key ),
			esc_attr( $opts['toc_heading'] )
		);
	}

	public function field_linkify_media() {
		$opts = $this->opts();
		printf(
			'<label><input type="checkbox" name="%1$s[linkify_media]" value="1"%2$s> %3$s</label>',
			esc_attr( $this->option_key ),
			checked( ! empty( $opts['linkify_media'] ), true, false ),
			esc_html__( 'Convert video, audio, and iframe embeds to clickable source links in print view.', 'ss-share-print-pro' )
		);
	}

	public function field_print_logo_url() {
		$opts = $this->opts();
		printf(
			'<input type="url" class="regular-text" name="%1$s[print_logo_url]" value="%2$s" placeholder="https://example.com/logo.png">',
			esc_attr( $this->option_key ),
			esc_attr( $opts['print_logo_url'] )
		);
	}

	public function field_additional_css() {
		$opts = $this->opts();
		printf(
			'<textarea name="%1$s[additional_css]" rows="7" class="large-text code" placeholder=".ssp-print-content h2 { font-size: 22px; }">%2$s</textarea>',
			esc_attr( $this->option_key ),
			esc_textarea( $opts['additional_css'] )
		);
		printf( '<p class="description">%s</p>', esc_html__( 'Applied only inside the standalone print view.', 'ss-share-print-pro' ) );
	}

	public function field_copyright_html() {
		$opts = $this->opts();
		printf(
			'<textarea name="%1$s[copyright_html]" rows="5" class="large-text" placeholder="© Site name. All rights reserved.">%2$s</textarea>',
			esc_attr( $this->option_key ),
			esc_textarea( $opts['copyright_html'] )
		);
		printf( '<p class="description">%s</p>', esc_html__( 'Basic safe HTML is allowed.', 'ss-share-print-pro' ) );
	}

	private function select_field( $key, $choices ) {
		$opts = $this->opts();
		$value = $opts[ $key ] ?? '';
		printf( '<select name="%1$s[%2$s]">', esc_attr( $this->option_key ), esc_attr( $key ) );
		foreach ( $choices as $choice => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $choice ), selected( $value, $choice, false ), esc_html( $label ) );
		}
		echo '</select>';
	}
}
