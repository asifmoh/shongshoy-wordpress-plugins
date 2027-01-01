<?php
/** Public article metadata. No options, background jobs or per-language copies. */
defined( 'ABSPATH' ) || exit;

function ss_ed_lang() {
    $lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
    $lang = strtolower( substr( $lang ?: get_locale(), 0, 2 ) );
    return in_array( $lang, array( 'bn', 'hi', 'ar', 'en', 'de' ), true ) ? $lang : 'en';
}

function ss_ed_text( $key ) {
    static $labels = array(
        'bn' => array( 'প্রকাশিত', 'সংশোধিত', 'প্রবন্ধ', 'মতামত', 'জ্ঞানকোষ', 'সম্পাদকীয় নীতি', 'গবেষণাপদ্ধতি', 'ভুল জানান', 'সংশোধনের ইতিহাস', 'তথ্যসূত্র', 'লেখক', 'টীকা' ),
        'en' => array( 'Published', 'Updated', 'Article', 'Opinion', 'Knowledge base', 'Editorial policy', 'Research methods', 'Report an error', 'Revision history', 'References', 'Author', 'Notes' ),
        'hi' => array( 'प्रकाशित', 'संशोधित', 'लेख', 'विचार', 'ज्ञानकोश', 'संपादकीय नीति', 'शोध पद्धति', 'त्रुटि बताएँ', 'संशोधन का इतिहास', 'संदर्भ', 'लेखक', 'टिप्पणियाँ' ),
        'de' => array( 'Veröffentlicht am', 'Aktualisiert am', 'Artikel', 'Meinung', 'Wissensdatenbank', 'Redaktionelle Leitlinien', 'Recherchemethoden', 'Fehler melden', 'Änderungsverlauf', 'Quellen', 'Autor', 'Anmerkungen' ),
        'ar' => array( 'تاريخ النشر', 'آخر تعديل', 'مقال', 'رأي', 'الموسوعة', 'السياسة التحريرية', 'منهج البحث', 'الإبلاغ عن خطأ', 'سجل التعديلات', 'المراجع', 'الكاتب', 'الهوامش' ),
    );
    $keys = array( 'posted', 'updated', 'post', 'opinion', 'knowledgebase', 'policy', 'method', 'correction', 'history', 'refs', 'author', 'notes' );
    $index = array_search( $key, $keys, true );
    return false === $index ? '' : $labels[ ss_ed_lang() ][ $index ];
}

// Preserve a public article's editorial timestamp on taxonomy-only or metadata-only saves.
// Leave native post_modified intact for REST clients, revisions, sync and caches.
function ss_ed_dates( $post ) {
    $p = get_post( $post );
    if ( ! $p ) return array();
    $published = get_post_timestamp( $p, 'date' );
    if ( ! $published ) return array();
    $modified = get_post_timestamp( $p, 'modified' );
    $saved = (int) get_post_meta( $p->ID, '_ss_ed_last_content', true );
    if ( $saved >= $published && $saved <= $modified ) $modified = $saved;
    if ( $modified < $published || $modified > time() ) $modified = $published;
    return array( 'posted' => $published, 'updated' => $modified );
}

add_action( 'post_updated', static function( $id, $new, $old ) {
    if ( ! in_array( $old->post_type, array( 'post', 'knowledgebase', 'opinion' ), true )
        || 'publish' !== $old->post_status || 'publish' !== $new->post_status
        || $old->post_type !== $new->post_type || wp_is_post_revision( $id ) ) return;
    if ( $new->post_title !== $old->post_title || $new->post_content !== $old->post_content
        || $new->post_excerpt !== $old->post_excerpt || $new->post_date !== $old->post_date ) {
        if ( metadata_exists( 'post', $id, '_ss_ed_last_content' ) ) delete_post_meta( $id, '_ss_ed_last_content' );
        return;
    }
    if ( $new->post_modified_gmt === $old->post_modified_gmt || metadata_exists( 'post', $id, '_ss_ed_last_content' ) ) return;
    $last = ss_ed_dates( $old );
    if ( $last ) add_post_meta( $id, '_ss_ed_last_content', $last['updated'], true );
}, 10, 3 );

function ss_ed_time( $post ) {
    $dates = ss_ed_dates( $post );
    $out = array();
    $formats = array( 'de' => 'd.m.Y', 'ar' => 'j/n/Y' );
    $format = $formats[ ss_ed_lang() ] ?? get_option( 'date_format' );
    foreach ( $dates as $kind => $stamp ) {
        // The byline has minute precision. Suppress duplicate publication-minute labels.
        if ( 'updated' === $kind && intdiv( $stamp, 60 ) === intdiv( $dates['posted'], 60 ) ) continue;
        $same_day = intdiv( $dates['posted'], 60 ) !== intdiv( $dates['updated'], 60 ) && wp_date( 'Ymd', $dates['posted'] ) === wp_date( 'Ymd', $dates['updated'] );
        $out[] = '<span class="ss-ed-date">' . esc_html( ss_ed_text( $kind ) ) . ' <time dir="auto" datetime="' .
            esc_attr( wp_date( DATE_ATOM, $stamp ) ) . '">' . esc_html( wp_date( $format . ( $same_day ? ' H:i' : '' ), $stamp ) ) . '</time></span>';
    }
    return implode( ' ', $out );
}

function ss_ed_footer( $post ) {
    $p = get_post( $post );
    if ( ! $p || ! in_array( $p->post_type, array( 'post', 'knowledgebase', 'opinion' ), true )
        || 'publish' !== $p->post_status || post_password_required( $p ) || is_feed() ) return;
    $base = ss_ed_policy_link( ss_ed_lang() );
    $url = apply_filters( 'ss_ed_policy_url', $base, ss_ed_lang() );
    $log = get_post_meta( $p->ID, '_ss_ed_public_log', true );
    echo '<footer class="ss-ed-links" lang="' . esc_attr( ss_ed_lang() ) . '" dir="auto">';
    foreach ( array( 'policy' => $url, 'method' => $url . '#method', 'correction' => add_query_arg( 'article', $p->ID, $url ) . '#correction' ) as $label => $href ) {
        echo '<a href="' . esc_url( $href ) . '">' . esc_html( ss_ed_text( $label ) ) . '</a>';
    }
    if ( is_string( $log ) && '' !== trim( $log ) ) {
        echo '<details><summary>' . esc_html( ss_ed_text( 'history' ) ) . '</summary><p dir="auto">' . nl2br( esc_html( $log ) ) . '</p></details>';
    }
    echo '</footer>';
}

// Only explicitly written public summaries are displayed. Never expose revision bodies.
add_action( 'add_meta_boxes', static function() {
    add_meta_box( 'ss-ed-history', 'Public revision history', static function( $p ) {
        wp_nonce_field( 'ss_ed_history_' . $p->ID, 'ss_ed_nonce' );
        echo '<p><label for="ss-ed-notes">Optional. One dated public correction per line, newest first. Leave blank for no history.</label></p>';
        echo '<textarea class="widefat" rows="3" maxlength="4000" id="ss-ed-notes" name="ss_ed_notes">' . esc_textarea( (string) get_post_meta( $p->ID, '_ss_ed_public_log', true ) ) . '</textarea>';
    }, array( 'post', 'opinion', 'knowledgebase' ), 'normal', 'low' );
} );
add_action( 'save_post', static function( $id ) {
    if ( empty( $_POST['ss_ed_nonce'] ) || ! is_string( $_POST['ss_ed_nonce'] ) || ! isset( $_POST['ss_ed_notes'] )
        || ! is_string( $_POST['ss_ed_notes'] ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id )
        || ! in_array( get_post_type( $id ), array( 'post', 'opinion', 'knowledgebase' ), true )
        || ! current_user_can( 'edit_post', $id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ss_ed_nonce'] ) ), 'ss_ed_history_' . $id ) ) return;
    $text = sanitize_textarea_field( wp_unslash( $_POST['ss_ed_notes'] ) );
    if ( strlen( $text ) > 16000 || get_post_meta( $id, '_ss_ed_public_log', true ) === $text ) return;
    if ( '' === $text ) delete_post_meta( $id, '_ss_ed_public_log' );
    else update_post_meta( $id, '_ss_ed_public_log', wp_slash( $text ) );
} );

/** The Bengali edition uses the site's base path. */
function ss_ed_policy_link( $code ) {
    $prefix = in_array( $code, array( 'en', 'hi', 'ar', 'de' ), true ) ? $code . '/' : '';
    return home_url( '/' . $prefix . 'editorial-policy/' );
}

// Bootstrap only for exact path matches, without storing rewrite rules.
add_action( 'init', static function() {
    if ( is_admin() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) return;
    $path = explode( '?', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[0];
    if ( false === strpos( $path, 'editorial-policy' ) && false === strpos( $path, '/includes/policy/' ) ) return;
    require_once __DIR__ . '/policy/router.php';
    \Shongshoy\Policy\route( $path );
}, 0 );
