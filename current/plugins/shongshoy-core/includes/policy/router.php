<?php
/** Exact public endpoints for the editorial policy. */
namespace Shongshoy\Policy;
defined( 'ABSPATH' ) || exit;

function picker_label( $row, $label ) {
    $country = strtoupper( $row['flag'] );
    $flag = '<span aria-hidden="true">&#' . ( 127397 + ord( $country[0] ) ) . ';&#' . ( 127397 + ord( $country[1] ) ) . ';</span> ';
    return $flag . '<bdi>' . esc_html( $label ) . '</bdi>';
}

function route( $path ) {
    $base = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
    $old = trailingslashit( (string) wp_parse_url( SHONGSHOY_CORE_URL, PHP_URL_PATH ) ) . 'includes/policy/';
    $legacy = preg_match( '~^' . preg_quote( $old, '~' ) . '(bn|en|hi|ar|de)\.html$~D', $path, $match );
    if ( ! $legacy && ! preg_match( '~^' . preg_quote( $base, '~' ) . '(?:(bn|en|hi|ar|de)/)?editorial-policy/?$~D', $path, $match ) ) return;
    $code = ! empty( $match[1] ) ? $match[1] : 'bn';
    $canonical = ss_ed_policy_link( $code );
    if ( $legacy || $path !== wp_parse_url( $canonical, PHP_URL_PATH ) ) {
        $id = $_GET['article'] ?? '';
        $url = is_string( $id ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $id )
            ? add_query_arg( 'article', $id, $canonical ) : $canonical;
        // A Location with no fragment lets the browser inherit #method or #correction.
        if ( wp_safe_redirect( $url, 301, 'Shongshoy Core' ) ) exit;
        return;
    }
    $copy = require __DIR__ . '/text.php';
    $text = $copy[ $code ];
    $direction = 'ar' === $code ? 'rtl' : 'ltr';
    $title = $text['title'] . ' – ' . $text['name'];

    // The route owns the main query only. Leave menu, widget and other queries alone.
    add_filter( 'request', static function() {
        return array( 'ss_editorial_policy' => 1, 'no_found_rows' => true, 'post__in' => array( 0 ), 'ignore_sticky_posts' => true );
    }, PHP_INT_MAX );
    add_action( 'pre_get_posts', static function( $query ) {
        if ( $query->is_main_query() && $query->get( 'ss_editorial_policy' ) ) {
            $query->is_home = false;
            $query->is_404 = false;
            $query->is_archive = false;
            $query->is_page = false;
            $query->is_singular = false;
        }
    }, 1 );
    add_filter( 'posts_pre_query', static function( $posts, $query ) {
        return $query->is_main_query() && $query->get( 'ss_editorial_policy' ) ? array() : $posts;
    }, 10, 2 );
    add_filter( 'pre_handle_404', static function( $handled, $query ) {
        if ( ! $query->get( 'ss_editorial_policy' ) ) return $handled;
        status_header( 200 );
        return true;
    }, 10, 2 );
    add_filter( 'redirect_canonical', '__return_false', PHP_INT_MAX );
    add_filter( 'template_include', static function() { return __DIR__ . '/view.php'; }, 9999 );
    add_filter( 'body_class', static function( $classes ) {
        $classes[] = 'ss-policy-view';
        return $classes;
    } );
    add_filter( 'language_attributes', static function( $attrs ) use ( $code, $direction ) {
        $attrs = preg_replace( '/\s*\b(?:xml:lang|lang|dir)="[^"]*"/i', '', $attrs );
        return trim( $attrs . ' lang="' . $code . '" dir="' . $direction . '"' );
    }, 999 );
    add_filter( 'slc_destination', static function( $url, $lang ) use ( $copy ) {
        return isset( $copy[ $lang ] ) ? ss_ed_policy_link( $lang ) : $url;
    }, 999, 2 );
    // This picker can include an Arabic policy before the other Arabic pages are public.
    add_filter( 'pre_do_shortcode_tag', static function( $html, $tag, $attrs ) use ( $code, $copy, $text ) {
        if ( 'shongshoy_language_switcher' !== $tag ) return $html;
        $label = 'flag_name' === ( $attrs['format'] ?? '' ) ? $text['native'] : strtoupper( $code );
        $picker = '<details class="slc-picker ss-policy-picker"><summary aria-label="' . esc_attr( $text['languages'] . ' · ' . $text['native'] ) . '">' . picker_label( $text, $label ) . '</summary><div class="slc-options">';
        foreach ( $copy as $lang => $other ) {
            if ( $lang === $code ) continue;
            $picker .= '<a lang="' . $lang . '" hreflang="' . $lang . '" data-slc-choice="' . $lang . '" href="' . esc_url( ss_ed_policy_link( $lang ) ) . '">' . picker_label( $other, $other['native'] ) . '</a>';
        }
        return $picker . '</div></details>';
    }, 10, 3 );
    add_action( 'wp_enqueue_scripts', static function() {
        $root = SHONGSHOY_CORE_URL . 'includes/policy/';
        wp_enqueue_style( 'ss-editorial-policy', $root . 'policy.css', array(), SHONGSHOY_CORE_VERSION );
        wp_enqueue_script( 'ss-editorial-policy', $root . 'correction.js', array(), SHONGSHOY_CORE_VERSION, true );
    }, 120 );
    add_filter( 'pre_get_document_title', static function() use ( $title ) { return $title; }, PHP_INT_MAX );
    add_action( 'template_redirect', static function() {
        // Only this virtual page owns its metadata. Leave normal Jetpack output alone.
        foreach ( array( 'rel_canonical', 'jetpack_canonical_urls_output_tag', 'jetpack_og_tags' ) as $callback ) {
            $priority = has_action( 'wp_head', $callback );
            if ( false !== $priority ) remove_action( 'wp_head', $callback, $priority );
        }
        remove_action( 'wp_head', array( 'Automattic\Jetpack\SEO\Schema_Builder', 'emit' ), 5 );
        remove_action( 'wp_head', array( 'Shongshoy\Languages\Reader', 'alternates' ), 3 );
        add_filter( 'jetpack_seo_meta_tags', '__return_empty_array', PHP_INT_MAX );
    }, 100 );
    add_action( 'wp_head', static function() use ( $code, $text, $copy, $canonical, $title ) {
        echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
        foreach ( array_keys( $copy ) as $lang ) {
            echo '<link rel="alternate" hreflang="' . esc_attr( $lang ) . '" href="' . esc_url( ss_ed_policy_link( $lang ) ) . '">' . "\n";
        }
        echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( ss_ed_policy_link( 'bn' ) ) . '">' . "\n";
        $meta = array(
            'description' => $text['description'], 'og:site_name' => $text['name'], 'og:title' => $title, 'og:type' => 'website',
            'og:url' => $canonical, 'og:description' => $text['description'], 'og:locale' => $text['locale'],
            'twitter:card' => 'summary', 'twitter:title' => $title, 'twitter:description' => $text['description'],
        );
        foreach ( $meta as $key => $value ) {
            echo '<meta ' . ( 0 === strpos( $key, 'og:' ) ? 'property' : 'name' ) . '="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n";
        }
        $schema = array(
            '@context' => 'https://schema.org', '@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical,
            'name' => $text['title'], 'description' => $text['description'], 'inLanguage' => $code,
            'isPartOf' => array( '@type' => 'WebSite', 'name' => $text['name'], 'url' => home_url( '/' ) ),
            'hasPart' => array(),
        );
        foreach ( array( 'method' => 'method', 'evidence' => 'evidence', 'correction' => 'report' ) as $anchor => $key ) {
            $schema['hasPart'][] = array( '@type' => 'WebPageElement', 'name' => $text[ $key ], 'url' => $canonical . '#' . $anchor );
        }
        echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n";
    }, 4 );
    add_filter( 'ss_ed_policy_context', static function() use ( $text, $direction, $code ) {
        return array( $text, $direction, $code );
    } );
}
