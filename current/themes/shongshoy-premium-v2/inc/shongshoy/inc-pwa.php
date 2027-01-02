<?php
/**
 * Theme-owned installable web app and integration points.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function shongshoy_premium_pwa_enabled() {
	return (bool) apply_filters( 'shongshoy_premium_pwa_enabled', get_theme_mod( 'ss_pwa_enabled', true ) );
}

function shongshoy_pwa_base_url() {
	return trailingslashit( set_url_scheme( get_option( 'home' ) ) );
}

function shongshoy_pwa_url( $endpoint ) {
	$base = 'profile' === $endpoint ? shongshoy_pwa_home_url() : shongshoy_pwa_base_url();
	return add_query_arg( 'shongshoy_pwa', $endpoint, $base );
}

function shongshoy_pwa_asset( $file ) {
	return get_template_directory_uri() . '/assets/pwa/' . $file;
}

function shongshoy_pwa_request() {
	$value = $_GET['shongshoy_pwa'] ?? '';
	if ( ! is_string( $value ) || '' === $value ) {
		return '';
	}
	$request_path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
	$home = 'profile' === $value ? shongshoy_pwa_home_url() : shongshoy_pwa_base_url();
	$base_path = wp_parse_url( $home, PHP_URL_PATH );
	return $request_path === $base_path ? sanitize_key( wp_unslash( $value ) ) : '';
}

function shongshoy_pwa_home_url() {
	return function_exists( 'shongshoy_premium_polylang_home_url' )
		? shongshoy_premium_polylang_home_url()
		: home_url( '/' );
}

function shongshoy_pwa_kb_url() {
	$url = get_post_type_archive_link( 'knowledgebase' );
	return apply_filters( 'shongshoy_pwa_knowledge_url', $url ?: home_url( '/kb/' ) );
}

function shongshoy_pwa_browser_config() {
	$base = shongshoy_pwa_base_url();
	$scope = wp_parse_url( $base, PHP_URL_PATH ) ?: '/';

	return array(
		'base'    => $base,
		'scope'   => $scope,
		'worker'  => shongshoy_pwa_url( 'worker' ),
		'offline' => shongshoy_pwa_url( 'offline' ),
		'version' => wp_get_theme( get_template() )->get( 'Version' ),
	);
}

function shongshoy_pwa_manifest() {
	$config = shongshoy_pwa_browser_config();
	$name   = shongshoy_pwa_name();

	return array(
		'id'               => $config['scope'],
		'name'             => $name,
		'short_name'       => $name,
		'description'      => wp_strip_all_tags( get_bloginfo( 'description' ) ),
		'lang'             => get_bloginfo( 'language' ),
		'start_url'        => $config['base'],
		'scope'            => $config['base'],
		'display'          => 'standalone',
		'background_color' => shongshoy_pwa_color( 'ss_pwa_background', '#f8f6f0' ),
		'theme_color'      => shongshoy_pwa_color( 'ss_pwa_accent', '#245642' ),
		'icons'            => shongshoy_pwa_manifest_icons(),
		'shortcuts'        => array(
			array( 'name' => shongshoy_pwa_label( 'মূল', 'Home' ), 'url' => $config['base'] ),
			array( 'name' => shongshoy_pwa_label( 'জ্ঞানকোষ', 'Knowledge' ), 'url' => shongshoy_pwa_kb_url() ),
		),
	);
}

function shongshoy_pwa_serve() {
	$endpoint = shongshoy_pwa_request();
	if ( ! in_array( $endpoint, array( 'manifest', 'worker', 'offline' ), true )
		|| ( ! shongshoy_premium_pwa_enabled() && 'worker' !== $endpoint ) ) {
		return;
	}

	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
		status_header( 405 );
		header( 'Allow: GET, HEAD' );
		exit;
	}

	status_header( 200 );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: no-cache' );

	if ( 'manifest' === $endpoint ) {
		header( 'Content-Type: application/manifest+json; charset=UTF-8' );
		if ( 'HEAD' !== $method ) {
			echo wp_json_encode( shongshoy_pwa_manifest(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
	} elseif ( 'worker' === $endpoint ) {
		$config = shongshoy_pwa_browser_config();
		$config['assets'] = array(
			get_parent_theme_file_uri( 'style.css?ver=' . $config['version'] ),
			get_parent_theme_file_uri( 'assets/type.css?ver=' . $config['version'] ),
			get_parent_theme_file_uri( 'assets/edition.js?ver=' . $config['version'] ),
			shongshoy_pwa_asset( 'app.css?ver=' . $config['version'] ),
			shongshoy_pwa_asset( 'app.js?ver=' . $config['version'] ),
			shongshoy_pwa_icon_url( 192 ),
			shongshoy_pwa_asset( 'offline.js' ),
		);
		// The initial app visit may precede worker control. Keep the primary reading
		// face available with the shell, then cache other faces only as they are read.
		if ( shongshoy_use_local_bangla() ) {
			$config['assets'][] = shongshoy_bangla_regular_uri();
		}
		if ( defined( 'SSHP_URL' ) && defined( 'SSHP_VERSION' ) && class_exists( 'SSHP_Plugin' ) && ! empty( SSHP_Plugin::get_settings()['enabled'] ) ) {
			$config['assets'][] = SSHP_URL . 'assets/frontend.css?ver=' . SSHP_VERSION;
			$config['assets'][] = SSHP_URL . 'assets/frontend.js?ver=' . SSHP_VERSION;
		}
		$config['imageHosts'] = array_values( array_unique( array_filter( apply_filters(
			'shongshoy_pwa_image_hosts',
			array( wp_parse_url( $config['base'], PHP_URL_HOST ), 'assets.shongshoy.com' )
		) ) ) );
		header( 'Content-Type: text/javascript; charset=UTF-8' );
		header( 'Service-Worker-Allowed: ' . $config['scope'] );
		if ( 'HEAD' !== $method ) {
			if ( ! shongshoy_premium_pwa_enabled() ) {
				echo "self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));\n";
				echo "const ownPrefix = 'shongshoy-theme-pwa:' + encodeURIComponent(new URL(self.registration.scope).pathname) + ':';\n";
				echo "self.addEventListener('activate', event => event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith(ownPrefix)).map(k => caches.delete(k)))).finally(() => self.registration.unregister())));\n";
				exit;
			}
			echo 'const SHONGSHOY_PWA = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES ) . ";\n";
			readfile( get_template_directory() . '/assets/pwa/worker.js' );
		}
	} else {
		header( 'Content-Type: text/html; charset=UTF-8' );
		if ( 'HEAD' !== $method ) {
			require get_template_directory() . '/template-parts/pwa/offline.php';
		}
	}
	exit;
}
add_action( 'parse_request', 'shongshoy_pwa_serve', 0 );

function shongshoy_pwa_public_response() {
	if ( ( shongshoy_premium_pwa_enabled() && is_user_logged_in() ) || ss_auth_should_enqueue_assets() ) {
		// App navigation on these pages reflects the current signed-in session.
		nocache_headers();
		return;
	}
	if ( ! shongshoy_premium_pwa_enabled() || shongshoy_pwa_request() || is_preview()
		|| ( ! is_front_page() && ! is_singular( array( 'post', 'knowledgebase', 'opinion', 'news' ) ) && ! is_post_type_archive( 'knowledgebase' ) && ! is_category() && ! is_tax( 'knowledgebase_cat' ) ) ) {
		return;
	}
	foreach ( array_keys( $_COOKIE ) as $name ) {
		if ( preg_match( '/^(wordpress_logged_in_|wp-postpass_|comment_author_)/', $name ) ) {
			return;
		}
	}
	if ( is_customize_preview() || is_feed() || is_embed() || ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) || ! apply_filters( 'shongshoy_allow_offline', true ) ) {
		return;
	}
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || '' !== $post->post_password || 'publish' !== $post->post_status
			|| ( function_exists( 'ss_auth_should_enqueue_assets' ) && ss_auth_should_enqueue_assets() ) ) {
			return;
		}
	}
	$title = is_front_page() ? get_bloginfo( 'name' ) : wp_get_document_title();
	header( 'X-Shongshoy-PWA-Title: ' . rawurlencode( wp_html_excerpt( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 120, '…' ) ) );
	header( 'X-Shongshoy-PWA-Public: 1' );
}
add_action( 'template_redirect', 'shongshoy_pwa_public_response', 90 );

function shongshoy_pwa_profile_headers() {
	if ( shongshoy_premium_pwa_enabled() && 'profile' === shongshoy_pwa_request() ) {
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		remove_action( 'template_redirect', 'redirect_canonical' );
	}
}
add_action( 'template_redirect', 'shongshoy_pwa_profile_headers', 0 );

function shongshoy_pwa_profile_template( $template ) {
	return shongshoy_premium_pwa_enabled() && 'profile' === shongshoy_pwa_request()
		? get_template_directory() . '/template-parts/pwa/profile.php'
		: $template;
}
// The theme's homepage builder also selects a template for requests at the site root.
add_filter( 'template_include', 'shongshoy_pwa_profile_template', PHP_INT_MAX );

function shongshoy_pwa_profile_title( $title ) {
	if ( shongshoy_premium_pwa_enabled() && 'profile' === shongshoy_pwa_request() ) {
		return shongshoy_pwa_account_label() . ' | ' . shongshoy_pwa_name();
	}
	return $title;
}
add_filter( 'pre_get_document_title', 'shongshoy_pwa_profile_title' );

function shongshoy_pwa_head() {
	if ( ! shongshoy_premium_pwa_enabled() ) {
		return;
	}
	?>
	<link rel="manifest" href="<?php echo esc_url( shongshoy_pwa_url( 'manifest' ) ); ?>">
	<link rel="apple-touch-icon" href="<?php echo esc_url( shongshoy_pwa_icon_url( 180 ) ); ?>">
	<meta name="apple-mobile-web-app-capable" content="yes">
	<meta name="theme-color" media="(prefers-color-scheme: light)" content="<?php echo esc_attr( shongshoy_pwa_color( 'ss_pwa_accent', '#245642' ) ); ?>">
	<meta name="theme-color" media="(prefers-color-scheme: dark)" content="#181d1b">
	<script>
	if (<?php echo shongshoy_pwa_preview() ? 'true' : 'false'; ?> || navigator.standalone || matchMedia('(display-mode: standalone), (display-mode: window-controls-overlay), (display-mode: minimal-ui)').matches) {
		document.documentElement.classList.add('ss-pwa-mode');
		var pwaViewport = document.querySelector('meta[name=viewport]');
		if (pwaViewport && !pwaViewport.content.includes('viewport-fit')) pwaViewport.content += ', viewport-fit=cover';
	}
	</script>
	<?php
}
add_action( 'wp_head', 'shongshoy_pwa_head', 1 );

function shongshoy_pwa_enqueue() {
	if ( ! shongshoy_premium_pwa_enabled() ) {
		return;
	}
	$config = shongshoy_pwa_browser_config();
	if ( shortcode_exists( 'shongshoy_language_switcher' ) && wp_style_is( 'shongshoy-polylang-language-switcher', 'registered' ) ) {
		wp_enqueue_style( 'shongshoy-polylang-language-switcher' );
	}
	wp_enqueue_style( 'shongshoy-pwa', shongshoy_pwa_asset( 'app.css' ), array(), $config['version'] );
	wp_add_inline_style( 'shongshoy-pwa', sprintf(
		'.ss-pwa-mode:not(.ss-dark-mode){--ss-pwa-accent:%s;--ss-pwa-ground:%s}',
		shongshoy_pwa_color( 'ss_pwa_accent', '#245642' ),
		shongshoy_pwa_color( 'ss_pwa_background', '#f8f6f0' )
	) );
	wp_enqueue_script( 'shongshoy-pwa', shongshoy_pwa_asset( 'app.js' ), array(), $config['version'], array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_add_inline_script( 'shongshoy-pwa', 'window.shongshoyPwa = ' . wp_json_encode( array(
		'worker' => $config['worker'],
		'scope'  => $config['scope'],
		'preview' => shongshoy_pwa_preview(),
		'customizer' => is_customize_preview(),
	) ) . ';', 'before' );
	if ( 'profile' === shongshoy_pwa_request() && function_exists( 'ss_auth_css' ) && ! wp_style_is( 'shongshoy-auth-layout', 'enqueued' ) ) {
		wp_add_inline_style( 'shongshoy-pwa', ss_auth_css() );
	}
}
add_action( 'wp_enqueue_scripts', 'shongshoy_pwa_enqueue', 240 );

function shongshoy_pwa_render_chrome() {
	if ( shongshoy_premium_pwa_enabled() ) {
		get_template_part( 'template-parts/pwa/chrome' );
	}
}
add_action( 'shongshoy_before_header', 'shongshoy_pwa_render_chrome', 9 );

function shongshoy_pwa_render_home() {
	if ( shongshoy_premium_pwa_enabled() && is_front_page() && ! is_paged() && ! shongshoy_pwa_request() ) {
		get_template_part( 'template-parts/pwa/home' );
	}
}
add_action( 'shongshoy_before_content', 'shongshoy_pwa_render_home', 15 );


function shongshoy_pwa_label( $bengali, $english ) {
	$language = function_exists( 'shongshoy_premium_polylang_language' )
		? shongshoy_premium_polylang_language()
		: '';
	if ( 'de' === $language || 'ar' === $language ) {
		return shongshoy_edition_label( $english, $language );
	}
	return str_starts_with( strtolower( $language ?: get_bloginfo( 'language' ) ), 'bn' ) ? $bengali : $english;
}

/** Labels shared by homepage cards, installed-app controls and reading tools. */
function shongshoy_edition_label( $english, $language ) {
	static $labels = array(
		'Home' => array( 'Startseite', 'الرئيسية' ),
		'Knowledge' => array( 'Wissen', 'الموسوعة' ),
		'Shongshoy' => array( 'Shongshoy', 'شونشوي' ),
		'Shongshoy AI' => array( 'Shongshoy AI', 'شونشوي AI' ),
		'Profile' => array( 'Profil', 'حسابي' ),
		'Log in' => array( 'Anmelden', 'الدخول' ),
		'Copyright' => array( 'Copyright', 'حقوق النشر' ),
		'Menu' => array( 'Menü', 'القائمة' ),
		'Language' => array( 'Sprache', 'اللغة' ),
		'Search' => array( 'Suchen', 'بحث' ),
		'Dark mode' => array( 'Dunkelmodus', 'الوضع الداكن' ),
		'Sections' => array( 'Themen', 'الموضوعات' ),
		'Close' => array( 'Schließen', 'إغلاق' ),
		'Site navigation' => array( 'Website-Navigation', 'تصفّح الموقع' ),
		'App navigation' => array( 'App-Navigation', 'تصفّح التطبيق' ),
		'App footer' => array( 'Fußzeile der App', 'تذييل التطبيق' ),
		'Site information and policies' => array( 'Informationen und Richtlinien', 'معلومات الموقع وسياساته' ),
		'Privacy policy' => array( 'Datenschutz', 'سياسة الخصوصية' ),
		'Terms of use' => array( 'Nutzungsbedingungen', 'شروط الاستخدام' ),
		'Cookie policy' => array( 'Cookie-Richtlinie', 'سياسة ملفات تعريف الارتباط' ),
		'Install app' => array( 'App installieren', 'تثبيت التطبيق' ),
		'Install Shongshoy' => array( 'Shongshoy installieren', 'تثبيت شونشوي' ),
		'In Safari on Mac, choose File, then Add to Dock.' => array( 'Wählen Sie in Safari auf dem Mac im Menü „Ablage“ den Eintrag „Zum Dock hinzufügen“.', 'في سفاري على ماك، اختر «ملف» ثم «إضافة إلى شريط الأيقونات».' ),
		'In Safari, choose Share, then Add to Home Screen. Turn on Open as Web App and tap Add.' => array( 'Tippen Sie in Safari auf „Teilen“ und „Zum Home-Bildschirm“. Aktivieren Sie „Als Web-App öffnen“ und tippen Sie auf „Hinzufügen“.', 'في سفاري، اختر «مشاركة» ثم «إضافة إلى الشاشة الرئيسية». فعّل «فتح كتطبيق ويب» ثم اضغط على «إضافة».' ),
		'Look for Install app or Add to Home Screen in the Chrome or Edge menu.' => array( 'Wählen Sie im Menü von Chrome oder Edge „App installieren“ oder „Zum Startbildschirm hinzufügen“.', 'ابحث في قائمة كروم أو إيدج عن «تثبيت التطبيق» أو «إضافة إلى الشاشة الرئيسية».' ),
		'Connect to the internet to use the chat.' => array( 'Für den Chat benötigen Sie eine Internetverbindung.', 'اتصل بالإنترنت لاستخدام المحادثة.' ),
		'Shongshoy AI is unavailable on this page.' => array( 'Shongshoy AI ist auf dieser Seite nicht verfügbar.', 'خدمة شونشوي للذكاء الاصطناعي غير متاحة في هذه الصفحة.' ),
		'Featured articles' => array( 'Ausgewählte Artikel', 'مقالات مختارة' ),
		'Editor’s pick' => array( 'Auswahl der Redaktion', 'اختيار المحررين' ),
		'Latest articles' => array( 'Neueste Artikel', 'أحدث المقالات' ),
		'Load more articles' => array( 'Weitere Artikel laden', 'تحميل المزيد من المقالات' ),
		'Published articles will appear here.' => array( 'Hier erscheinen die veröffentlichten Artikel.', 'تظهر المقالات المنشورة هنا.' ),
		'Previous slide' => array( 'Vorheriger Beitrag', 'المقال السابق' ),
		'Next slide' => array( 'Nächster Beitrag', 'المقال التالي' ),
		'Pause slideshow' => array( 'Diashow anhalten', 'إيقاف العرض مؤقتًا' ),
		'Previous' => array( 'Zurück', 'السابق' ),
		'Next' => array( 'Weiter', 'التالي' ),
		'Show less' => array( 'Weniger anzeigen', 'عرض أقل' ),
		'About the author' => array( 'Über den Autor', 'عن الكاتب' ),
		'All articles by this author' => array( 'Alle Artikel dieses Autors', 'جميع مقالات الكاتب' ),
		' min read' => array( ' Min. Lesezeit', ' دقائق للقراءة' ),
		'Reading options' => array( 'Leseoptionen', 'خيارات القراءة' ),
		'Bookmark' => array( 'Lesezeichen setzen', 'إضافة إلى قائمة القراءة' ),
		'Contents' => array( 'Inhaltsverzeichnis', 'جدول المحتويات' ),
		'Larger text' => array( 'Schrift vergrößern', 'تكبير الخط' ),
		'Smaller text' => array( 'Schrift verkleinern', 'تصغير الخط' ),
		'Remove from list' => array( 'Aus der Liste entfernen', 'إزالة من القائمة' ),
		'Bookmark an article to find it here.' => array( 'Setzen Sie ein Lesezeichen für einen Artikel, um ihn hier wiederzufinden.', 'أضف المقال إلى قائمة القراءة لتجده هنا.' ),
		'The last 50 links are kept in this browser. Check the app menu for offline availability.' => array( 'Dieser Browser speichert die letzten 50 Links. Im App-Menü sehen Sie, welche Artikel offline verfügbar sind.', 'يحتفظ هذا المتصفح بآخر 50 رابطًا. افتح قائمة التطبيق لمعرفة المقالات المتاحة دون اتصال.' ),
		'Offline' => array( 'Offline', 'دون اتصال' ),
		'Available offline' => array( 'Offline verfügbar', 'متاح دون اتصال' ),
		'Read offline' => array( 'Offline lesen', 'القراءة دون اتصال' ),
		'Clear saved articles and images' => array( 'Gespeicherte Artikel und Bilder löschen', 'حذف المقالات والصور المحفوظة' ),
		'No articles saved yet.' => array( 'Noch keine Artikel gespeichert.', 'لم تُحفَظ أي مقالات بعد.' ),
		'Offline storage unavailable.' => array( 'Der Offline-Speicher ist nicht verfügbar.', 'التخزين دون اتصال غير متاح.' ),
		'Back to home' => array( 'Zur Startseite', 'العودة إلى الرئيسية' ),
		'Some pages you previously opened may be available on this device.' => array( 'Einige zuvor geöffnete Seiten sind möglicherweise auf diesem Gerät verfügbar.', 'قد تتوفر على هذا الجهاز بعض الصفحات التي سبق لك فتحها.' ),
		'You are offline' => array( 'Sie sind offline', 'أنت غير متصل بالإنترنت' ),
		'Skip to content' => array( 'Zum Inhalt', 'انتقل إلى المحتوى' ),
		'Back to top' => array( 'Nach oben', 'العودة إلى الأعلى' ),
		'Offline | Shongshoy' => array( 'Offline | Shongshoy', 'دون اتصال | شونشوي' ),
	);
	return $labels[ $english ][ 'ar' === $language ? 1 : 0 ] ?? $english;
}

function shongshoy_edition_ui( $key, $fallback ) {
	$language = shongshoy_premium_polylang_language();
	return in_array( $language, array( 'de', 'ar' ), true ) ? shongshoy_edition_label( $key, $language ) : $fallback;
}

function shongshoy_pwa_account_label() {
	return is_user_logged_in() ? shongshoy_pwa_label( 'প্রোফাইল', 'Profile' ) : shongshoy_pwa_label( 'লগইন', 'Log in' );
}

function shongshoy_pwa_icon( $name ) {
	$paths = array(
		'home'    => 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z',
		'kb'      => 'M12 5c-3-2-6-2-9-1v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-3-1-6-1-9 1v15',
		'ai'      => 'M12 3l2.2 6.8L21 12l-6.8 2.2L12 21l-2.2-6.8L3 12l6.8-2.2L12 3z',
		'profile' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zm-6.2-2.5a6.8 6.8 0 0 1 12.4 0M12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
		'login'   => 'M12 5h6a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-6M3 12h12m-5-5 5 5-5 5',
		'menu'    => 'M4 6h16M8 12h12M4 18h16',
		'close'   => 'm6 6 12 12M18 6 6 18',
		'search'  => 'M15 15l5 5M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0z',
		'arrow'   => 'M7 17 17 7M7 7h10v10',
		'chevron' => 'm9 6 6 6-6 6',
	);
	printf(
		'<svg class="ss-pwa-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%s"></path></svg>',
		esc_attr( $paths[ $name ] )
	);
}

/**
 * Keep the site's policy pages reachable when the website footer uses widgets.
 */
function shongshoy_pwa_policy_links() {
	static $links;
	if ( isset( $links ) ) {
		return $links;
	}

	$links = array();
	$policies = array(
		'privacy' => array( shongshoy_pwa_label( 'গোপনীয়তা নীতি', 'Privacy policy' ), array( 'গোপনীয়তা-নীতি', 'privacy-policy' ) ),
		'cookies' => array( shongshoy_pwa_label( 'কুকি নীতিমালা', 'Cookie policy' ), array( 'কুকি-প্রযুক্তি-নীতিমালা', 'cookie-policy' ) ),
		'terms'   => array( shongshoy_pwa_label( 'ব্যবহারের শর্তাবলী', 'Terms of use' ), array( 'শর্তাবলী', 'terms-of-use', 'terms-and-conditions' ) ),
	);
	foreach ( $policies as $key => list( $label, $slugs ) ) {
		$url = 'privacy' === $key ? get_privacy_policy_url() : '';
		foreach ( $slugs as $slug ) {
			if ( $url ) {
				break;
			}
			$page = get_page_by_path( $slug );
			if ( ! $page || 'publish' !== $page->post_status ) {
				continue;
			}
			$translation = function_exists( 'pll_get_post' ) ? pll_get_post( $page->ID ) : 0;
			$url = get_permalink( $translation && 'publish' === get_post_status( $translation ) ? $translation : $page->ID );
		}
		if ( $url ) {
			$links[ $key ] = array( 'label' => $label, 'url' => $url );
		}
	}

	return $links;
}

function shongshoy_pwa_render_footer() {
	if ( shongshoy_premium_pwa_enabled() ) {
		get_template_part( 'template-parts/pwa/footer' );
	}
}
add_action( 'shongshoy_after_footer', 'shongshoy_pwa_render_footer', 19 );

function shongshoy_pwa_install_button() {
	if ( ! shongshoy_premium_pwa_enabled() || ! get_theme_mod( 'ss_pwa_install_link', true ) ) {
		return;
	}
	$label = shongshoy_pwa_label( 'অ্যাপ ইনস্টল করুন', 'Install app' );
	?>
	<div class="ss-pwa-install" hidden>
		<button class="sj-button sj-install" type="button" data-ss-pwa-install aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
			<?php shongshoy_icon( 'install' ); ?><span><?php echo esc_html( shongshoy_pwa_label( 'অ্যাপ ইনস্টল', 'Install app' ) ); ?></span>
		</button>
	</div>
	<?php
}
add_action( 'shongshoy_tools', 'shongshoy_pwa_install_button' );

function shongshoy_pwa_name() {
	return trim( get_theme_mod( 'ss_pwa_name', '' ) ) ?: shongshoy_pwa_label( 'সংশয়', 'Shongshoy' );
}

function shongshoy_pwa_color( $setting, $fallback ) {
	return sanitize_hex_color( get_theme_mod( $setting, $fallback ) ) ?: $fallback;
}

function shongshoy_pwa_icon_url( $size ) {
	$custom = get_theme_mod( 'ss_pwa_use_site_icon', false ) ? get_site_icon_url( $size ) : '';
	return $custom ?: shongshoy_pwa_asset( "icon-{$size}.png" );
}

function shongshoy_pwa_manifest_icons() {
	$icons = array();
	$site_icon = get_theme_mod( 'ss_pwa_use_site_icon', false ) ? (int) get_option( 'site_icon' ) : 0;
	$custom = false;
	foreach ( array( 192, 512 ) as $size ) {
		$source = $site_icon ? wp_get_attachment_image_src( $site_icon, 512 === $size ? 'full' : array( $size, $size ) ) : false;
		if ( $source && $source[1] === $source[2] && $source[1] >= $size ) {
			$icons[] = array( 'src' => shongshoy_pwa_icon_url( $size ), 'sizes' => $source[1] . 'x' . $source[2], 'purpose' => 'any' );
			$custom = true;
		} else {
			$icons[] = array( 'src' => shongshoy_pwa_asset( "icon-{$size}.png" ), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => 'any' );
		}
	}
	if ( ! $custom ) {
		$icons[] = array( 'src' => shongshoy_pwa_asset( 'icon-maskable-512.png' ), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' );
	}
	return array_values( array_unique( $icons, SORT_REGULAR ) );
}

function shongshoy_pwa_preview() {
	return is_customize_preview() && get_theme_mod( 'ss_pwa_preview', false );
}

require_once __DIR__ . '/inc-pwa-customizer.php';
