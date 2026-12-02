<?php
/**
 * Module: Shongshoy native dark mode.
 *
 * Lightweight replacement for the public-facing WP Dark Mode behavior used by
 * this site: system/default/time modes, persistent visitor choice, local switch
 * and theme-controlled colors.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'customize_register', 'ss_native_dark_customize_register', 35 );
add_action( 'wp_head', 'ss_native_dark_boot_script', 1 );
add_action( 'wp_enqueue_scripts', 'ss_native_dark_assets', 135 );
add_action( 'wp_enqueue_scripts', 'ss_native_dark_dequeue_plugin_assets', 220 );
add_action( 'wp_footer', 'ss_native_dark_switch', 35 );
add_filter( 'body_class', 'ss_native_dark_body_class' );

function ss_native_dark_bool( $key, $default = false ) {
	return (bool) get_theme_mod( $key, $default );
}

function ss_native_dark_select( $value, $allowed, $fallback ) {
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

function ss_native_dark_sanitize_mode( $value ) {
	return ss_native_dark_select( $value, array( 'light', 'dark', 'system', 'time' ), 'system' );
}

function ss_native_dark_sanitize_position( $value ) {
	return ss_native_dark_select( $value, array( 'bottom_right', 'bottom_left', 'top_right', 'top_left' ), 'bottom_right' );
}

function ss_native_dark_sanitize_preset( $value ) {
	return ss_native_dark_select( $value, array( 'shongshoy', 'soft', 'midnight', 'sepia' ), 'shongshoy' );
}

function ss_native_dark_sanitize_time( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	return preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
}

function ss_native_dark_customize_register( $wp_customize ) {
	$wp_customize->add_section(
		'ss_native_dark_mode',
		array(
			'title'       => __( 'Native Dark Mode', 'shongshoy' ),
			'description' => __( 'Built-in dark mode controls so the separate WP Dark Mode plugin can be removed after testing.', 'shongshoy' ),
			'panel'       => 'shongshoy_premium_panel',
			'priority'    => 90,
		)
	);

	$add_checkbox = function ( $id, $label, $default, $description = '' ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'shongshoy_premium_sanitize_checkbox',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'checkbox',
				'label'       => $label,
				'description' => $description,
				'section'     => 'ss_native_dark_mode',
			)
		);
	};

	$add_number = function ( $id, $label, $default, $min, $max, $description = '' ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'absint',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			$id,
			array(
				'type'        => 'number',
				'label'       => $label,
				'description' => $description,
				'section'     => 'ss_native_dark_mode',
				'input_attrs' => array(
					'min'  => $min,
					'max'  => $max,
					'step' => 1,
				),
			)
		);
	};

	$add_color = function ( $id, $label, $default ) use ( $wp_customize ) {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default,
				'sanitize_callback' => 'sanitize_hex_color',
				'transport'         => 'refresh',
			)
		);
		$wp_customize->add_control(
			new WP_Customize_Color_Control(
				$wp_customize,
				$id,
				array(
					'label'   => $label,
					'section' => 'ss_native_dark_mode',
				)
			)
		);
	};

	$add_checkbox( 'ss_native_dark_enabled', __( 'Enable theme dark mode', 'shongshoy' ), true );

	$wp_customize->add_setting(
		'ss_native_dark_default_mode',
		array(
			'default'           => 'system',
			'sanitize_callback' => 'ss_native_dark_sanitize_mode',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'ss_native_dark_default_mode',
		array(
			'type'    => 'select',
			'label'   => __( 'Default mode', 'shongshoy' ),
			'section' => 'ss_native_dark_mode',
			'choices' => array(
				'light'  => __( 'Light', 'shongshoy' ),
				'dark'   => __( 'Dark', 'shongshoy' ),
				'system' => __( 'Follow device', 'shongshoy' ),
				'time'   => __( 'By time', 'shongshoy' ),
			),
		)
	);

	$wp_customize->add_setting(
		'ss_native_dark_preset',
		array(
			'default'           => 'shongshoy',
			'sanitize_callback' => 'ss_native_dark_sanitize_preset',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'ss_native_dark_preset',
		array(
			'type'    => 'select',
			'label'   => __( 'Color preset', 'shongshoy' ),
			'section' => 'ss_native_dark_mode',
			'choices' => array(
				'shongshoy' => __( 'Shongshoy charcoal', 'shongshoy' ),
				'soft'      => __( 'Soft reading', 'shongshoy' ),
				'midnight'  => __( 'Midnight blue', 'shongshoy' ),
				'sepia'     => __( 'Warm sepia dark', 'shongshoy' ),
			),
		)
	);

	$wp_customize->add_setting(
		'ss_native_dark_start',
		array(
			'default'           => '18:00',
			'sanitize_callback' => 'ss_native_dark_sanitize_time',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'ss_native_dark_start',
		array(
			'type'        => 'text',
			'label'       => __( 'Dark mode start time', 'shongshoy' ),
			'description' => __( 'Use 24-hour format, for example 18:00.', 'shongshoy' ),
			'section'     => 'ss_native_dark_mode',
		)
	);

	$wp_customize->add_setting(
		'ss_native_dark_end',
		array(
			'default'           => '06:00',
			'sanitize_callback' => 'ss_native_dark_sanitize_time',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'ss_native_dark_end',
		array(
			'type'        => 'text',
			'label'       => __( 'Dark mode end time', 'shongshoy' ),
			'description' => __( 'Use 24-hour format, for example 06:00.', 'shongshoy' ),
			'section'     => 'ss_native_dark_mode',
		)
	);

	$add_checkbox( 'ss_native_dark_remember', __( 'Remember visitor choice', 'shongshoy' ), true );
	$add_checkbox( 'ss_native_dark_switch_enabled', __( 'Show floating switch', 'shongshoy' ), true );
	$add_checkbox( 'ss_native_dark_switch_label', __( 'Show switch text label', 'shongshoy' ), false );
	$add_checkbox( 'ss_native_dark_keyboard_shortcut', __( 'Enable Shift + D shortcut', 'shongshoy' ), true );
	$add_checkbox( 'ss_native_dark_replace_plugin', __( 'Disable WP Dark Mode plugin assets on public pages', 'shongshoy' ), true, __( 'Keep this on when using the theme dark mode to avoid duplicate CSS, JavaScript and floating switches.', 'shongshoy' ) );

	$wp_customize->add_setting(
		'ss_native_dark_switch_position',
		array(
			'default'           => 'bottom_right',
			'sanitize_callback' => 'ss_native_dark_sanitize_position',
			'transport'         => 'refresh',
		)
	);
	$wp_customize->add_control(
		'ss_native_dark_switch_position',
		array(
			'type'    => 'select',
			'label'   => __( 'Switch position', 'shongshoy' ),
			'section' => 'ss_native_dark_mode',
			'choices' => array(
				'bottom_right' => __( 'Bottom right', 'shongshoy' ),
				'bottom_left'  => __( 'Bottom left', 'shongshoy' ),
				'top_right'    => __( 'Top right', 'shongshoy' ),
				'top_left'     => __( 'Top left', 'shongshoy' ),
			),
		)
	);

	$add_number( 'ss_native_dark_switch_size', __( 'Switch size (px)', 'shongshoy' ), 46, 34, 72 );
	$add_number( 'ss_native_dark_image_brightness', __( 'Image brightness in dark mode (%)', 'shongshoy' ), 92, 50, 120 );

	$add_color( 'ss_native_dark_bg', __( 'Dark background', 'shongshoy' ), '#0f172a' );
	$add_color( 'ss_native_dark_surface', __( 'Dark card surface', 'shongshoy' ), '#182230' );
	$add_color( 'ss_native_dark_text', __( 'Dark text', 'shongshoy' ), '#e5edf6' );
	$add_color( 'ss_native_dark_muted', __( 'Dark muted text', 'shongshoy' ), '#a8b3c2' );
	$add_color( 'ss_native_dark_link', __( 'Dark link color', 'shongshoy' ), '#7dd3fc' );
	$add_color( 'ss_native_dark_accent', __( 'Dark accent color', 'shongshoy' ), '#38bdf8' );
	$add_color( 'ss_native_dark_border', __( 'Dark border color', 'shongshoy' ), '#334155' );
}

function ss_native_dark_palette() {
	$preset   = get_theme_mod( 'ss_native_dark_preset', 'shongshoy' );
	$palettes = array(
		'shongshoy' => array( '#0f172a', '#182230', '#e5edf6', '#a8b3c2', '#7dd3fc', '#38bdf8', '#334155' ),
		'soft'      => array( '#111827', '#1f2937', '#f3f4f6', '#cbd5e1', '#93c5fd', '#60a5fa', '#374151' ),
		'midnight'  => array( '#08111f', '#101d31', '#e0f2fe', '#a7b6ca', '#67e8f9', '#22d3ee', '#243b57' ),
		'sepia'     => array( '#18130f', '#241c16', '#f4eadb', '#cbbba7', '#fbbf24', '#f59e0b', '#4b3a2f' ),
	);
	$base = isset( $palettes[ $preset ] ) ? $palettes[ $preset ] : $palettes['shongshoy'];

	return array(
		'bg'      => get_theme_mod( 'ss_native_dark_bg', $base[0] ) ?: $base[0],
		'surface' => get_theme_mod( 'ss_native_dark_surface', $base[1] ) ?: $base[1],
		'text'    => get_theme_mod( 'ss_native_dark_text', $base[2] ) ?: $base[2],
		'muted'   => get_theme_mod( 'ss_native_dark_muted', $base[3] ) ?: $base[3],
		'link'    => get_theme_mod( 'ss_native_dark_link', $base[4] ) ?: $base[4],
		'accent'  => get_theme_mod( 'ss_native_dark_accent', $base[5] ) ?: $base[5],
		'border'  => get_theme_mod( 'ss_native_dark_border', $base[6] ) ?: $base[6],
	);
}

function ss_native_dark_body_class( $classes ) {
	if ( ss_native_dark_bool( 'ss_native_dark_enabled', true ) ) {
		$classes[] = 'ss-native-dark-enabled';
	}

	return $classes;
}

function ss_native_dark_boot_script() {
	if ( ! ss_native_dark_bool( 'ss_native_dark_enabled', true ) || is_admin() ) {
		return;
	}

	$config = array(
		'defaultMode' => get_theme_mod( 'ss_native_dark_default_mode', 'system' ),
		'remember'    => ss_native_dark_bool( 'ss_native_dark_remember', true ),
		'start'       => get_theme_mod( 'ss_native_dark_start', '18:00' ),
		'end'         => get_theme_mod( 'ss_native_dark_end', '06:00' ),
	);
	?>
<script id="shongshoy-native-dark-boot">
(function(){
	try {
		var config = <?php echo wp_json_encode( $config ); ?>;
		var root = document.documentElement;
		var key = 'shongshoy-color-scheme';
		function minutes(value){
			var parts = String(value || '').split(':');
			return (parseInt(parts[0] || '0', 10) * 60) + parseInt(parts[1] || '0', 10);
		}
		function timeActive(start, end){
			var now = new Date();
			var current = now.getHours() * 60 + now.getMinutes();
			start = minutes(start);
			end = minutes(end);
			return start <= end ? current >= start && current < end : current >= start || current < end;
		}
		function wantsDark(mode){
			if (mode === 'dark') return true;
			if (mode === 'system') return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
			if (mode === 'time') return timeActive(config.start, config.end);
			return false;
		}
		var saved = '';
		if (config.remember) {
			try {
				saved = window.localStorage ? localStorage.getItem(key) || '' : '';
			} catch(storageError) {}
		}
		var dark = wantsDark(saved || config.defaultMode || 'system');
		root.classList.toggle('ss-dark-mode', dark);
		root.classList.add('ss-native-dark-ready');
		if (dark) {
			root.setAttribute('data-ss-theme', 'dark');
			root.setAttribute('data-wp-dark-mode-active', 'true');
		} else {
			root.setAttribute('data-ss-theme', 'light');
			root.removeAttribute('data-wp-dark-mode-active');
		}
	} catch(e) {}
})();
</script>
	<?php
}

function ss_native_dark_assets() {
	if ( ! ss_native_dark_bool( 'ss_native_dark_enabled', true ) || is_admin() ) {
		return;
	}

	$palette    = ss_native_dark_palette();
	$brightness = max( 50, min( 120, absint( get_theme_mod( 'ss_native_dark_image_brightness', 92 ) ) ) );
	$size       = max( 34, min( 72, absint( get_theme_mod( 'ss_native_dark_switch_size', 46 ) ) ) );

	$css = sprintf(
		'
html.ss-dark-mode,
html[data-wp-dark-mode-active] {
	color-scheme: dark;
	--ss-text: %3$s;
	--ss-muted: %4$s;
	--ss-border: %7$s;
	--ss-surface: %2$s;
	--ss-surface-soft: %1$s;
	--ss-accent: %6$s;
	--ss-accent-dark: %5$s;
	--ss-dark-image-brightness: %8$d%%;
}
html.ss-dark-mode body,
html.ss-dark-mode #page {
	color: %3$s !important;
	background: %1$s !important;
}
html.ss-dark-mode .site,
html.ss-dark-mode .hfeed,
html.ss-dark-mode .cm-container,
html.ss-dark-mode .cm-row,
html.ss-dark-mode .cm-content,
html.ss-dark-mode #cm-content,
html.ss-dark-mode .cm-primary,
html.ss-dark-mode .cm-main,
html.ss-dark-mode .cm-main-content,
html.ss-dark-mode .cm-site-content,
html.ss-dark-mode .site-content,
html.ss-dark-mode .content-area,
html.ss-dark-mode .inner-wrap {
	background-color: %1$s !important;
}
html.ss-dark-mode .cm-header,
html.ss-dark-mode .site-header,
html.ss-dark-mode #masthead,
html.ss-dark-mode .cm-header-builder,
html.ss-dark-mode .cm-header-builder .cm-header-top-row,
html.ss-dark-mode .cm-header-builder .cm-header-main-row,
html.ss-dark-mode .cm-header-builder .cm-main-header,
html.ss-dark-mode .cm-header-builder .cm-main-row,
html.ss-dark-mode .cm-header-builder .cm-top-row,
html.ss-dark-mode .cm-header-builder .cm-bottom-row,
html.ss-dark-mode .cm-site-branding {
	color: %3$s !important;
	background-color: %1$s !important;
	border-color: %7$s !important;
}
html.ss-dark-mode .cm-header-builder .cm-header-bottom-row,
html.ss-dark-mode .cm-header-builder.cm-contained .cm-header-bottom-row .cm-bottom-row,
html.ss-dark-mode .cm-header-builder.cm-full-width .cm-header-bottom-row,
html.ss-dark-mode #cm-primary-nav,
html.ss-dark-mode .cm-primary-nav {
	background-color: #20242a !important;
	border-color: %7$s !important;
}
html.ss-dark-mode .cm-header-builder .cm-site-title,
html.ss-dark-mode .cm-header-builder .cm-site-description,
html.ss-dark-mode .cm-header-builder a,
html.ss-dark-mode .cm-primary-nav a {
	color: %3$s !important;
}
html.ss-dark-mode a { color: %5$s; }
html.ss-dark-mode a:hover { color: %6$s; }
html.ss-dark-mode .cm-content,
html.ss-dark-mode .cm-post-content,
html.ss-dark-mode .entry-content,
html.ss-dark-mode .sshp-page {
	color: %3$s !important;
}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(blockquote, .wp-block-quote, .wp-block-pullquote),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(blockquote, .wp-block-quote, .wp-block-pullquote) {
		color: %3$s !important;
		background: %2$s !important;
		border-color: %7$s !important;
		box-shadow: none !important;
		opacity: 1 !important;
	}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(blockquote, .wp-block-quote, .wp-block-pullquote) :where(p, span, strong, em, i, cite, small, li, a),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(blockquote, .wp-block-quote, .wp-block-pullquote) :where(p, span, strong, em, i, cite, small, li, a) {
		color: inherit !important;
		opacity: 1 !important;
	}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(mark),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(mark) {
		color: #111827 !important;
		background: #facc15 !important;
		border-radius: 0.2em;
		padding: 0 0.16em;
	}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(mark[style*="rgba(0, 0, 0, 0)"], mark[style*="transparent"]),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(mark[style*="rgba(0, 0, 0, 0)"], mark[style*="transparent"]) {
		color: #fca5a5 !important;
		background: transparent !important;
		padding: 0;
	}
	html.ss-dark-mode .cm-post,
	html.ss-dark-mode .post,
	html.ss-dark-mode .page,
html.ss-dark-mode .widget,
html.ss-dark-mode .cm-secondary .widget,
html.ss-dark-mode #secondary .widget,
html.ss-dark-mode #cm-tertiary .widget,
html.ss-dark-mode .sshp-section,
html.ss-dark-mode .sshp-card,
html.ss-dark-mode .sshp-topic,
html.ss-dark-mode .sshp-directory-item {
	color: %3$s !important;
	background: %2$s !important;
	border-color: %7$s !important;
}
html.ss-dark-mode input,
html.ss-dark-mode textarea,
html.ss-dark-mode select {
	color: %3$s !important;
	background: %1$s !important;
	border-color: %7$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(figure.wp-block-table, .wp-block-table),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(figure.wp-block-table, .wp-block-table) {
	color: %3$s !important;
	background: transparent !important;
	border-color: %7$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table, .wp-block-table table),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table, .wp-block-table table) {
	color: %3$s !important;
	background: %2$s !important;
	border-color: %7$s !important;
	border-collapse: collapse !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table thead, table tfoot, .wp-block-table thead, .wp-block-table tfoot),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table thead, table tfoot, .wp-block-table thead, .wp-block-table tfoot) {
	color: %3$s !important;
	background: %1$s !important;
	background-color: %1$s !important;
	border-color: %7$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table th, table td, .wp-block-table th, .wp-block-table td),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table th, table td, .wp-block-table th, .wp-block-table td) {
	color: %3$s !important;
	background-color: transparent !important;
	border-color: %7$s !important;
	opacity: 1 !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table th *, table td *, .wp-block-table th *, .wp-block-table td *),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table th *, table td *, .wp-block-table th *, .wp-block-table td *) {
	color: inherit !important;
	opacity: 1 !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr, .wp-block-table tbody tr),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr, .wp-block-table tbody tr) {
	background: %2$s !important;
	background-color: %2$s !important;
	border-color: %7$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr:nth-child(odd), .wp-block-table.is-style-stripes tbody tr:nth-child(odd), .wp-block-table.is-style-stripes tbody tr:nth-child(2n+1)),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr:nth-child(odd), .wp-block-table.is-style-stripes tbody tr:nth-child(odd), .wp-block-table.is-style-stripes tbody tr:nth-child(2n+1)) {
	background: %1$s !important;
	background-color: %1$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr:nth-child(even), .wp-block-table.is-style-stripes tbody tr:nth-child(even), .wp-block-table.is-style-stripes tbody tr:nth-child(2n)),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(table tbody tr:nth-child(even), .wp-block-table.is-style-stripes tbody tr:nth-child(even), .wp-block-table.is-style-stripes tbody tr:nth-child(2n)) {
	background: %2$s !important;
	background-color: %2$s !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(.wp-block-table figcaption, table caption),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(.wp-block-table figcaption, table caption) {
	color: %4$s !important;
}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, pre, .wp-block-code, .wp-block-preformatted),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, pre, .wp-block-code, .wp-block-preformatted) {
		color: %3$s !important;
		background: %2$s !important;
		border-color: %7$s !important;
	}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget) :where(p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget) :where(p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label) {
		color: %3$s !important;
	}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(div, section, article, aside, blockquote, p, li, td, th)[style*="background"]:has(:where(div, p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, a)),
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label)[style*="background"],
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(div, section, article, aside, blockquote, p, li, td, th)[style*="background"]:has(:where(div, p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, a)),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where(p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label)[style*="background"] {
	color: %3$s !important;
	background-color: %2$s !important;
	border-color: %7$s !important;
	opacity: 1 !important;
}
html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content) :where([class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]):not([class*="dot"]):not([class*="icon"]):not([class*="line"]),
html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content) :where([class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]):not([class*="dot"]):not([class*="icon"]):not([class*="line"]) {
	color: %3$s !important;
	border-color: %7$s !important;
}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, .wp-block-table, [style*="background"], [bgcolor], [class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]) :where([style*="background"], [bgcolor]),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, .wp-block-table, [style*="background"], [bgcolor], [class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]) :where([style*="background"], [bgcolor]) {
		background-color: %2$s !important;
		border-color: %7$s !important;
	}
	html.ss-dark-mode :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, .wp-block-table, [style*="background"], [bgcolor], [class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]) :where([style*="color"], [color], p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label),
	html[data-wp-dark-mode-active] :where(.entry-content, .cm-entry-summary, .cm-post-content, .widget_custom_html, .textwidget, .custom-html-widget) :where(.wp-block-html, .custom-html, .ss-custom-html, .html-widget, .custom-html-widget, .wp-block-table, [style*="background"], [bgcolor], [class^="inf-"], [class*=" inf-"], [class^="kca-"], [class*=" kca-"], [class^="oppy-"], [class*=" oppy-"], [class^="underdet-"], [class*=" underdet-"]) :where([style*="color"], [color], p, span, strong, em, small, li, dt, dd, h1, h2, h3, h4, h5, h6, label) {
		color: %3$s !important;
		opacity: 1 !important;
	}
html.ss-dark-mode .ss-all-posts-list__item {
	color: %3$s !important;
	background: %2$s !important;
	border-color: %7$s !important;
	box-shadow: none !important;
}
html.ss-dark-mode .ss-all-posts-list__meta,
html.ss-dark-mode .ss-all-posts-list__excerpt {
	color: %4$s !important;
}
html.ss-dark-mode .entry-meta,
html.ss-dark-mode .cm-entry-summary,
html.ss-dark-mode .sshp-meta,
html.ss-dark-mode .widget li {
	color: %4$s !important;
}
html.ss-dark-mode .entry-content img,
html.ss-dark-mode .cm-post-content img,
html.ss-dark-mode .sshp-card img,
html.ss-dark-mode .sshp-slide img,
html.ss-dark-mode .widget img {
	filter: brightness(var(--ss-dark-image-brightness));
}
.ss-dark-toggle {
	--ss-dark-toggle-size: %9$dpx;
	position: fixed;
	z-index: 99999;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	width: var(--ss-dark-toggle-size);
	min-width: var(--ss-dark-toggle-size);
	height: var(--ss-dark-toggle-size);
	padding: 0;
	color: #ffffff;
	background: #20242a;
	border: 1px solid rgba(255,255,255,0.22);
	border-radius: 999px;
	box-shadow: 0 10px 24px rgba(15,23,42,0.28);
	cursor: pointer;
}
.ss-dark-toggle:hover,
.ss-dark-toggle:focus-visible {
	background: %6$s;
	outline: 2px solid rgba(56,189,248,0.35);
	outline-offset: 3px;
}
.ss-dark-toggle svg { width: 20px; height: 20px; pointer-events: none; }
.ss-dark-toggle .ss-dark-toggle-label { display: none; font-size: 13px; font-weight: 700; white-space: nowrap; }
.ss-dark-toggle.has-label { width: auto; padding-inline: 14px; }
.ss-dark-toggle.has-label .ss-dark-toggle-label { display: inline; }
.ss-dark-toggle.is-bottom_right { right: 20px; bottom: 78px; }
.ss-dark-toggle.is-bottom_left { left: 20px; bottom: 20px; }
.ss-dark-toggle.is-top_right { right: 20px; top: 20px; }
.ss-dark-toggle.is-top_left { left: 20px; top: 20px; }
html.ss-dark-mode .ss-dark-toggle { background: %6$s; color: #001018; }
@media (max-width: 768px) {
	.ss-dark-toggle { --ss-dark-toggle-size: %10$dpx; bottom: 16px; }
	.ss-dark-toggle.is-bottom_right { right: 14px; bottom: 74px; }
	.ss-dark-toggle.is-bottom_left { left: 14px; }
}
',
		esc_html( $palette['bg'] ),
		esc_html( $palette['surface'] ),
		esc_html( $palette['text'] ),
		esc_html( $palette['muted'] ),
		esc_html( $palette['link'] ),
		esc_html( $palette['accent'] ),
		esc_html( $palette['border'] ),
		$brightness,
		$size,
		max( 34, min( 54, $size ) )
	);

	$handle = 'colormag_style';
	if ( ! wp_style_is( $handle, 'enqueued' ) ) {
		$handle = 'ss-native-dark-mode';
		wp_register_style( $handle, false, array(), wp_get_theme()->get( 'Version' ) );
		wp_enqueue_style( $handle );
	}
	wp_add_inline_style( $handle, $css );
}

/**
 * Load the final dark-mode reading layer after the legacy ColorMag and native
 * inline styles. Keeping it in its own asset makes the rules auditable and
 * prevents the main stylesheet from becoming another monolith.
 */
function ss_native_dark_design_system_assets() {
	if ( ! ss_native_dark_bool( 'ss_native_dark_enabled', true ) || is_admin() ) {
		return;
	}

	$path = get_template_directory() . '/assets/css/shongshoy-dark-mode.css';
	wp_enqueue_style(
		'shongshoy-dark-mode-system',
		get_template_directory_uri() . '/assets/css/shongshoy-dark-mode.css',
		array( 'colormag_style' ),
		file_exists( $path ) ? (string) filemtime( $path ) : wp_get_theme()->get( 'Version' )
	);
}
add_action( 'wp_enqueue_scripts', 'ss_native_dark_design_system_assets', 200 );

function ss_native_dark_dequeue_plugin_assets() {
	if ( is_admin() || ! ss_native_dark_bool( 'ss_native_dark_enabled', true ) || ! ss_native_dark_bool( 'ss_native_dark_replace_plugin', true ) ) {
		return;
	}

	$style_handles = array(
		'wp-dark-mode',
		'wp-dark-mode-css',
		'wp-dark-mode-inline-css',
		'wp-dark-mode-frontend',
		'wp-dark-mode-frontend-css',
	);
	$script_handles = array(
		'wp-dark-mode',
		'wp-dark-mode-js',
		'wp-dark-mode-app',
		'wp-dark-mode-automatic',
		'wp-dark-mode-automatic-js',
		'wp-dark-mode-frontend',
		'wp-dark-mode-frontend-js',
	);

	foreach ( $style_handles as $handle ) {
		wp_dequeue_style( $handle );
		wp_deregister_style( $handle );
	}
	foreach ( $script_handles as $handle ) {
		wp_dequeue_script( $handle );
		wp_deregister_script( $handle );
	}
}

function ss_native_dark_switch() {
	if ( is_admin() || ! ss_native_dark_bool( 'ss_native_dark_enabled', true ) || ! ss_native_dark_bool( 'ss_native_dark_switch_enabled', true ) ) {
		return;
	}

	$position  = ss_native_dark_sanitize_position( get_theme_mod( 'ss_native_dark_switch_position', 'bottom_right' ) );
	$has_label = ss_native_dark_bool( 'ss_native_dark_switch_label', false );
	$config    = array(
		'remember' => ss_native_dark_bool( 'ss_native_dark_remember', true ),
		'shortcut' => ss_native_dark_bool( 'ss_native_dark_keyboard_shortcut', true ),
	);
	?>
	<button class="ss-dark-toggle is-<?php echo esc_attr( $position ); ?><?php echo $has_label ? ' has-label' : ''; ?>" type="button" data-ss-dark-toggle aria-pressed="false" aria-label="<?php esc_attr_e( 'Toggle dark mode', 'shongshoy' ); ?>">
		<span class="ss-dark-toggle-icon" aria-hidden="true">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
				<path d="M12 3a6 6 0 0 0 9 7.3A9 9 0 1 1 12 3Z"></path>
			</svg>
		</span>
		<span class="ss-dark-toggle-label"><?php esc_html_e( 'Dark', 'shongshoy' ); ?></span>
	</button>
	<script>
	(function(){
		var config = <?php echo wp_json_encode( $config ); ?>;
		var root = document.documentElement;
		var key = 'shongshoy-color-scheme';
		var button = document.querySelector('[data-ss-dark-toggle]');
		function apply(dark, persist){
			root.classList.toggle('ss-dark-mode', dark);
			root.setAttribute('data-ss-theme', dark ? 'dark' : 'light');
			if (document.body) document.body.classList.toggle('wp-dark-mode-active', dark);
			if (dark) root.setAttribute('data-wp-dark-mode-active', 'true');
			else root.removeAttribute('data-wp-dark-mode-active');
			if (button) button.setAttribute('aria-pressed', dark ? 'true' : 'false');
			if (persist && config.remember) {
				try {
					if (window.localStorage) localStorage.setItem(key, dark ? 'dark' : 'light');
				} catch(storageError) {}
			}
		}
		if (button) {
			apply(root.classList.contains('ss-dark-mode'), false);
			button.addEventListener('click', function(){
				apply(!root.classList.contains('ss-dark-mode'), true);
			});
		}
		if (config.shortcut) {
			document.addEventListener('keydown', function(event){
				if (event.shiftKey && String(event.key || '').toLowerCase() === 'd') {
					apply(!root.classList.contains('ss-dark-mode'), true);
				}
			});
		}
	})();
	</script>
	<?php
}
