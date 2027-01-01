<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Cloud_Export {
    const BLOCK = 65536;
    const RAW_LIMIT = 16777216;
    const SMALL_ARTICLE = 393216;
    const FORMAT = 1;

    private static function error( $code ) {
        return new WP_Error( $code, 'Cloudflare article export could not complete this stage.' );
    }

    private static function option( $id ) {
        return 'shai_cloud_export_' . (int) $id;
    }

    public static function checkpoint( $id ) {
        return SHAI_Large::decode_state( get_option( self::option( $id ), '' ) );
    }

    public static function discard( $id, $revision, $cancel = false ) {
        $state = self::checkpoint( $id );
        if ( $state && (int) $state['revision'] === (int) $revision ) {
            if ( $cancel ) { SHAI_Cloud::request( 'uploads/cancel', array( 'id' => (int) $id, 'revision' => (int) $revision ) ); }
            delete_option( self::option( $id ) );
        }
    }

    private static function save( $id, $state ) {
        $encoded = SHAI_Large::encode_state( $state );
        if ( ! is_string( $encoded ) || strlen( $encoded ) > 18000 ) {
            return self::error( 'export_checkpoint' );
        }
        $key = self::option( $id );
        return get_option( $key ) === $encoded || update_option( $key, $encoded, false )
            ? array( 'progress' => true ) : self::error( 'export_checkpoint' );
    }

    public static function source( $id, $size = true ) {
        global $wpdb;
        // Project metadata only. In particular, never put the large post into the object cache.
        $length = $size ? ',OCTET_LENGTH(post_content) AS bytes' : '';
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT ID,post_author,post_date,post_date_gmt,post_title,post_status,post_password,post_name,post_modified,post_modified_gmt,post_parent,post_type,menu_order,guid$length FROM {$wpdb->posts} WHERE ID=%d", $id ) );
        if ( $wpdb->last_error ) { return self::error( 'source_read' ); }
        // WP_Post::filter('raw') reloads unmarked objects, including inside get_permalink().
        if ( $row ) { $row->filter = 'raw'; }
        return $row;
    }

    private static function signature( $id ) {
        global $wpdb;
        $digest = $wpdb->get_var( $wpdb->prepare( "SELECT SHA2(post_content,256) FROM {$wpdb->posts} WHERE ID=%d AND post_status='publish' AND post_password=''", $id ) );
        return is_string( $digest ) && strlen( $digest ) === 64 ? $digest : false;
    }

    private static function block( $source, $offset, $length ) {
        global $wpdb;
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT SUBSTRING(CAST(post_content AS BINARY),%d,%d) FROM {$wpdb->posts} WHERE ID=%d AND post_status='publish' AND post_password='' AND post_modified_gmt=%s",
            $offset + 1, $length, $source->ID, $source->post_modified_gmt ) );
        if ( $wpdb->last_error ) { return self::error( 'source_read' ); }
        return is_string( $raw ) && strlen( $raw ) === $length ? $raw : self::error( 'source_changed' );
    }

    public static function advance( $source, $revision, $state ) {
        $id = (int) $source->ID;
        $length = $state ? (int) $state['bytes'] : (int) $source->bytes;
        $ceiling = defined( 'SHAI_CLOUD_MAX_SOURCE_BYTES' ) ? (int) SHAI_CLOUD_MAX_SOURCE_BYTES : self::RAW_LIMIT;
        if ( $length > max( self::SMALL_ARTICLE, min( 67108864, $ceiling ) ) ) { return self::error( 'source_byte_ceiling' ); }
        $wire = array( 'id' => $id, 'revision' => (int) $revision );
        if ( ! $state ) {
            $article = SHAI_Cloud::article_metadata( new WP_Post( $source ) );
            if ( is_wp_error( $article ) ) { return $article; }
            $signature = self::signature( $id );
            if ( ! $signature ) { return self::error( 'source_read' ); }
            $result = SHAI_Cloud::request( 'uploads/init', $wire + array( 'article' => $article ) );
            if ( is_wp_error( $result ) ) { return $result; }
            if ( 'uploading' !== ( $result['status'] ?? '' ) ) { return self::error( 'export_remote_state' ); }
            $state = array(
                'format' => self::FORMAT, 'revision' => (int) $revision, 'bytes' => $length, 'article' => $article,
                'source_hash' => $signature, 'offset' => 0, 'parts' => 0, 'documents' => 0, 'digest' => str_repeat( '0', 64 ),
                'text' => '', 'mode' => 'text', 'tag' => '', 'quote' => '', 'tail' => '', 'skip' => '', 'hidden' => array(),
                'heading_level' => 0, 'heading_text' => '', 'headings' => array(),
            );
            return self::save( $id, $state );
        }
        if ( self::FORMAT !== ( $state['format'] ?? 0 ) || $source->post_modified_gmt !== $state['article']['modified'] ) {
            return self::error( 'source_changed' );
        }
        if ( ! empty( $state['queued'] ) ) {
            $result = SHAI_Cloud::request( 'uploads/status', $wire );
            if ( is_wp_error( $result ) ) { return $result; }
            if ( 'queued' === ( $result['status'] ?? '' ) ) { return array( 'progress' => true ); }
            if ( 'ready' === ( $result['status'] ?? '' ) && ! empty( $result['accepted'] ) && preg_match( '/^[a-f0-9]{64}$/D', $result['hash'] ?? '' ) ) {
                if ( ! hash_equals( $state['source_hash'], self::signature( $id ) ?: '' ) ) { return self::error( 'source_changed' ); }
                return array( 'accepted' => true, 'hash' => $result['hash'], 'article' => $state['article'] );
            }
            return self::error( 'export_remote_state' );
        }
        if ( $state['offset'] === $length ) {
            if ( ! $state['documents'] ) { return self::error( 'large_no_text' ); }
            if ( ! hash_equals( $state['source_hash'], self::signature( $id ) ?: '' ) ) { return self::error( 'source_changed' ); }
            $result = SHAI_Cloud::request( 'uploads/finalize', $wire + array_intersect_key( $state, array_flip( array( 'parts', 'documents', 'digest' ) ) ) );
            if ( is_wp_error( $result ) ) { return $result; }
            if ( ! in_array( $result['status'] ?? '', array( 'queued', 'ready' ), true ) ) { return self::error( 'export_remote_state' ); }
            $state['queued'] = true;
            return self::save( $id, $state );
        }

        $size = min( self::BLOCK, $length - $state['offset'] );
        $raw = self::block( $source, $state['offset'], $size );
        if ( is_wp_error( $raw ) ) { return $raw; }
        do {
            $next = $state;
            $documents = self::extract( $next, substr( $raw, 0, $size ), $state['offset'] + $size === $length );
            if ( is_wp_error( $documents ) ) { return $documents; }
            if ( count( $documents ) <= 4 ) { break; }
            $size = intdiv( $size, 2 );
        } while ( $size > 0 );
        if ( ! $size ) { return self::error( 'export_part_budget' ); }
        $next['offset'] += $size;
        if ( $documents ) {
            $result = SHAI_Cloud::request( 'uploads/part', $wire + array( 'part' => $state['parts'], 'documents' => $documents ) );
            if ( is_wp_error( $result ) ) { return $result; }
            if ( ( $result['parts'] ?? null ) !== $state['parts'] + 1 || ( $result['documents'] ?? null ) !== $state['documents'] + count( $documents )
                || ! preg_match( '/^[a-f0-9]{64}$/D', $result['digest'] ?? '' ) ) {
                return self::error( 'export_part_state' );
            }
            foreach ( array( 'parts', 'documents', 'digest' ) as $key ) { $next[ $key ] = $result[ $key ]; }
        }
        return self::save( $id, $next );
    }

    private static function extract( &$state, $raw, $eof ) {
        $head = '# ' . str_replace( array( "\r", "\n" ), ' ', $state['article']['title'] ) . "\n\n";
        $doc = $head;
        $last_heading = '';
        $documents = array();
        $flush = static function ( &$stream, $all ) use ( $head, &$doc, &$last_heading, &$documents ) {
            while ( '' !== $stream['text'] && ( $all || strlen( $stream['text'] ) >= 3600 ) ) {
                $part = SHAI_Text::cut( $stream['text'], 3300 );
                if ( '' === $part ) {
                    if ( $all ) { throw new RuntimeException( 'Invalid UTF-8 in article source.' ); }
                    return;
                }
                if ( strlen( $stream['text'] ) > strlen( $part ) ) {
                    $boundary = max( (int) strrpos( $part, ' ' ), (int) strrpos( $part, "\n" ) );
                    if ( $boundary > 2200 ) { $part = substr( $part, 0, $boundary + 1 ); }
                    $amp = strrpos( $part, '&' );
                    if ( false !== $amp && strlen( $part ) - $amp < 32 && ! str_contains( substr( $part, $amp ), ';' ) ) {
                        $part = substr( $part, 0, $amp );
                    }
                }
                $stream['text'] = substr( $stream['text'], strlen( $part ) );
                $part = trim( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? '' );
                if ( '' === $part ) { continue; }
                $heading = SHAI_Text::cut( preg_replace( '/[\r\n]+/', ' ', SHAI_Text::heading_path( $stream['headings'] ) ), 500 );
                if ( strlen( $doc ) + strlen( $part ) + strlen( $heading ) + 10 > 44000 ) {
                    $documents[] = $doc;
                    $doc = $head;
                    $last_heading = '';
                }
                if ( '' !== $heading && $heading !== $last_heading ) { $doc .= '## ' . $heading . "\n\n"; }
                $doc .= $part . "\n\n";
                $last_heading = $heading;
            }
        };
        try {
            SHAI_Large::stream( $state, $raw, $flush, true );
            if ( $eof ) {
                if ( 'tag' === $state['mode'] && '<' === $state['tag'] ) { $state['text'] .= '<'; }
                $flush( $state, true );
            }
        } catch ( Throwable $error ) {
            return self::error( 'large_extract' );
        }
        if ( $doc !== $head ) { $documents[] = $doc; }
        return $documents;
    }
}
