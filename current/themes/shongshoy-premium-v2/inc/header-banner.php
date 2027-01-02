<?php
/** Full-width masthead and localized controls. */
defined( 'ABSPATH' ) || exit;

function shongshoy_header_banner_defaults() {
	$base = 'https://assets.shongshoy.com/2027/01/Shongshoy-';
	return array(
		'desktop' => $base . '1920x480.webp',
		'tablet'  => $base . '1920x640.webp',
		'mobile'  => $base . '1200x376.webp',
	);
}

function shongshoy_banner_url( $url ) {
	if ( ! is_string( $url ) || ! preg_match( '~^https://[^/]+/~i', trim( $url ) ) ) {
		return '';
	}
	return esc_url_raw( trim( $url ), array( 'https' ) );
}

add_action( 'customize_register', static function ( $manager ) {
	$section = 'sj_header_banner';
	$manager->add_section( $section, array(
		'title'       => __( 'Header banner', 'shongshoy-premium' ),
		'description' => __( 'Display a full-width banner in all editions. Disable it to return to the Site Identity logo.', 'shongshoy-premium' ),
		'priority'    => 31,
	) );
	$manager->add_setting( 'sj_responsive_wordmark', array( 'default' => true, 'sanitize_callback' => 'wp_validate_boolean' ) );
	$manager->add_control( 'sj_responsive_wordmark', array(
		'section' => $section, 'type' => 'checkbox', 'label' => __( 'Use full-width header banner', 'shongshoy-premium' ),
	) );
	$labels = array(
		'desktop' => __( 'Desktop image URL (1920 × 480)', 'shongshoy-premium' ),
		'tablet'  => __( 'Tablet image URL (1920 × 640)', 'shongshoy-premium' ),
		'mobile'  => __( 'Mobile image URL (1200 × 376)', 'shongshoy-premium' ),
	);
	foreach ( shongshoy_header_banner_defaults() as $key => $url ) {
		$id = 'sj_banner_' . $key;
		$manager->add_setting( $id, array( 'default' => $url, 'sanitize_callback' => 'shongshoy_banner_url' ) );
		$manager->add_control( $id, array(
			'section' => $section, 'type' => 'url', 'label' => $labels[ $key ],
			'description' => __( 'Use an HTTPS image. Clear to restore the default artwork.', 'shongshoy-premium' ),
		) );
	}
} );

// The same masthead is used by normal templates and Language Core's introductory homes.
function shongshoy_mast_labels() {
	$lang = shongshoy_premium_polylang_language();
	$labels = array(
		'bn' => array( 'সংশয়', 'সংশয়ে খুঁজুন', 'ভাষা নির্বাচন', 'মেনু', 'পড়ার তালিকা', 'মূল মেনু', 'ডার্ক মোড' ),
		'en' => array( 'Shongshoy', 'Search Shongshoy', 'Choose language', 'Menu', 'Reading list', 'Main navigation', 'Dark mode' ),
		'hi' => array( 'संशय', 'संशय में खोजें', 'भाषा चुनें', 'मेन्यू', 'पठन सूची', 'मुख्य मेन्यू', 'डार्क मोड' ),
		'ar' => array( 'شونشوي', 'ابحث في شونشوي', 'اختر اللغة', 'القائمة', 'قائمة القراءة', 'القائمة الرئيسية', 'الوضع الداكن' ),
		'de' => array( 'Shongshoy', 'Shongshoy durchsuchen', 'Sprache wählen', 'Menü', 'Leseliste', 'Hauptnavigation', 'Dunkelmodus' ),
	);
	return array_combine( array( 'brand', 'search', 'language', 'menu', 'saved', 'nav', 'dark' ), $labels[ $lang ] ?? $labels['en'] );
}

function shongshoy_mast_enabled() {
	return get_theme_mod( 'sj_responsive_wordmark', true ) && ! is_embed() && ! is_feed();
}

function shongshoy_mast_brand() {
	printf( '<a class="sj-mast-brand" href="%s" rel="home">%s</a>', esc_url( shongshoy_pwa_home_url() ), esc_html( shongshoy_mast_labels()['brand'] ) );
}

// The masthead already links to the current edition's homepage. Keep menus
// reusable in other locations, and never drop a parent with a submenu.
add_filter( 'wp_nav_menu_objects', static function ( $items, $args ) {
	if ( 'primary' !== $args->theme_location || ! shongshoy_mast_enabled() ) {
		return $items;
	}
	$home = untrailingslashit( shongshoy_pwa_home_url() );
	return array_filter( $items, static function ( $item ) use ( $home ) {
		return ! empty( $item->menu_item_parent )
			|| in_array( 'menu-item-has-children', (array) $item->classes, true )
			|| untrailingslashit( $item->url ) !== $home;
	} );
}, 30, 2 );

// Language Core can return an already-rendered menu before WordPress builds
// menu objects. Only remove its simple leading home link, leaving the KB intact.
add_filter( 'pre_wp_nav_menu', static function ( $html, $args ) {
	if ( ! is_string( $html ) || 'primary' !== $args->theme_location || ! shongshoy_mast_enabled() ) {
		return $html;
	}
	$home = preg_quote( esc_url( shongshoy_pwa_home_url() ), '~' );
	return preg_replace( '~^(\s*<ul\b[^>]*>\s*)<li class="menu-item"><a href="' . $home . '">[^<]*</a></li>(?=\s*<li\b)~', '$1', $html, 1 ) ?? $html;
}, 100, 2 );

function shongshoy_mast_search() {
	$search = shongshoy_mast_labels()['search'];
	?>
	<details class="sj-find">
		<summary class="sj-button" aria-label="<?php echo esc_attr( $search ); ?>"><?php shongshoy_icon( 'search' ); ?><span><?php echo esc_html( $search ); ?></span><kbd>/</kbd></summary>
		<div class="sj-find-box"><?php get_search_form(); ?></div>
	</details>
	<?php
}

function shongshoy_mast_art() {
	$labels = shongshoy_mast_labels();
	$urls = shongshoy_header_banner_defaults();
	foreach ( $urls as $key => $default ) {
		$urls[ $key ] = shongshoy_banner_url( get_theme_mod( 'sj_banner_' . $key, $default ) ) ?: $default;
	}
	// Use the original sky for the extended area only with the bundled artwork.
	// Keep arbitrary custom images intact with a plain navy surround.
	$art = '';
	foreach ( shongshoy_header_banner_defaults() as $size => $default ) {
		if ( $urls[ $size ] === $default ) $art .= "--sj-sky-$size:url('$default');";
	}
	?>
	<div class="sj-panorama" style="<?php echo esc_attr( $art ); ?>">
		<a class="sj-panorama-home" href="<?php echo esc_url( shongshoy_pwa_home_url() ); ?>" rel="home">
			<picture class="sj-mast-picture">
				<source media="(max-width: 700px)" width="1200" height="376" srcset="<?php echo esc_url( $urls['mobile'] ); ?>">
				<source media="(max-width: 1020px)" width="1920" height="640" srcset="<?php echo esc_url( $urls['tablet'] ); ?>">
				<img class="skip-lazy" src="<?php echo esc_url( $urls['desktop'] ); ?>" width="1920" height="480" alt="<?php echo esc_attr( $labels['brand'] ); ?>" loading="eager" fetchpriority="high" decoding="async" data-no-lazy="1">
			</picture>
		</a>
		<div class="sj-panorama-controls">
			<?php shongshoy_mast_search(); ?>
			<span class="sj-ai-slot" data-title="<?php echo esc_attr( $labels['brand'] . ' AI' ); ?>"></span>
			<?php shongshoy_language_tool( true ); ?>
		</div>
	</div>
	<?php
}

// The introductory templates call wp_body_open but do not load header.php.
// Leave their article sections, SEO and limited set of available tools intact.
add_action( 'wp_body_open', static function () {
	if ( ! wp_style_is( 'slc-intro', 'enqueued' ) && ! wp_style_is( 'slc-intro', 'done' ) ) return;
	if ( ! shongshoy_mast_enabled() ) return;
	shongshoy_mast_art();
	printf( '<nav class="sj-intro-bar" aria-label="%s"><div class="sj-wrap">', esc_attr( shongshoy_mast_labels()['nav'] ) );
	shongshoy_mast_brand();
	wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'menu_class' => 'sj-intro-links', 'depth' => 1, 'fallback_cb' => false ) );
	echo '</div></nav>';
} );
