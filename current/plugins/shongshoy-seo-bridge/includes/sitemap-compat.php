<?php
/** Serve the previously submitted Search Console index using the current Jetpack files. */
namespace Shongshoy\SEOBridge;
defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', static function () {
	if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || ! is_404()
		|| '1' !== (string) get_option( 'blog_public' ) || headers_sent()
		|| '/sitemap_index.xml' !== wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH )
		|| ! defined( 'JP_PAGE_SITEMAP_TYPE' ) || ! defined( 'JP_IMAGE_SITEMAP_TYPE' )
		|| ! class_exists( '\Jetpack_Sitemap_Librarian' ) || ! is_callable( [ '\Jetpack', 'is_module_active' ] )
		|| ! \Jetpack::is_module_active( 'sitemaps' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'WPSEO_VERSION' ) ) return;
	$library = new \Jetpack_Sitemap_Librarian();
	if ( ! is_callable( [ $library, 'query_sitemaps_after_id' ] ) ) return;
	$files = [];
	foreach ( [ JP_PAGE_SITEMAP_TYPE, JP_IMAGE_SITEMAP_TYPE ] as $type ) {
		$rows = $library->query_sitemaps_after_id( $type, 0, 1000 );
		foreach ( (array) $rows as $row ) {
			$file = $row['post_title'] ?? '';
			if ( preg_match( '~^(?:image-)?sitemap-[1-9][0-9]*\.xml$~D', $file ) ) $files[$file] = true;
		}
	}
	if ( ! $files ) return;
	if ( defined( 'SHONGSHOY_KB_VERSION' ) && is_callable( [ 'Shongshoy_KB', 'instance' ] ) ) {
		$kb = \Shongshoy_KB::instance();
		if ( is_callable( [ $kb, 'settings' ] ) && ! empty( $kb->settings()['enable_sitemap'] ) ) {
			$slug = sanitize_title( $kb->settings()['base_slug'] ?? 'kb' );
			if ( $slug ) $files[$slug . '-sitemap.xml'] = true;
		}
	}
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'Cache-Control: public, max-age=900' );
	if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] ) exit;
	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( array_keys( $files ) as $file ) {
		echo '<sitemap><loc>' . esc_xml( home_url( '/' . $file ) ) . '</loc></sitemap>' . "\n";
	}
	echo '</sitemapindex>';
	exit;
}, -20 );
