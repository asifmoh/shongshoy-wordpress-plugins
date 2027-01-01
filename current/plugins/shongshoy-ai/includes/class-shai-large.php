<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Large {
    const BLOCK = 65536;
    const FORMAT = 2;

    public static function encode_state( $state ) {
        // A block can end inside a UTF-8 character or HTML entity. JSON must not repair it.
        foreach ( array( 'text', 'tag', 'tail', 'heading_text' ) as $field ) {
            $state[ $field ] = base64_encode( $state[ $field ] );
        }
        $state['encoding'] = 'base64-v2';
        return SHAI_Search::json( $state );
    }

    public static function decode_state( $json ) {
        $state = json_decode( $json ?: '', true );
        if ( ! is_array( $state ) || 'base64-v2' !== ( $state['encoding'] ?? '' ) ) { return null; }
        foreach ( array( 'text', 'tag', 'tail', 'heading_text' ) as $field ) {
            $value = isset( $state[ $field ] ) && is_string( $state[ $field ] ) ? base64_decode( $state[ $field ], true ) : false;
            if ( false === $value ) { return null; }
            $state[ $field ] = $value;
        }
        return $state;
    }

    public static function discard( $id ) {
        global $wpdb;
        foreach ( array( 'builds', 'stage', 'stage_terms' ) as $name ) { $wpdb->delete( SHAI_Runtime::table( $name ), array( 'post_id' => $id ), array( '%d' ) ); }
    }

    public static function advance( $id, $force, $types ) {
        global $wpdb;
        if ( ! SHAI_Runtime::ready() ) { throw new RuntimeException( 'Open the AI dashboard to initialize large-article staging.' ); }
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT ID,post_author,post_date,post_date_gmt,post_title,post_status,post_password,post_name,post_modified,post_modified_gmt,post_parent,post_type,menu_order,guid,MD5(post_content) AS digest,OCTET_LENGTH(post_content) AS bytes FROM {$wpdb->posts} WHERE ID=%d", $id ) );
        if ( ! $row ) { self::discard( $id ); return 'removed'; }
        $post = new WP_Post( $row );
        if ( ! SHAI_Index::eligible( $post, $types ) ) {
            SHAI_Runtime::query( 'START TRANSACTION' );
            try { SHAI_Index::remove( $id ); self::discard( $id ); SHAI_Runtime::query( 'COMMIT' ); }
            catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); throw $error; }
            return 'removed';
        }
        $url = SHAI_Index::permalink( $post );
        if ( ! $url ) { throw new RuntimeException( 'A public canonical permalink is unavailable.' ); }
        $lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'slug' ) : '';
        if ( ! $lang ) {
            $sample = $wpdb->get_var( $wpdb->prepare( "SELECT SUBSTRING(post_content,1,500) FROM {$wpdb->posts} WHERE ID=%d", $id ) );
            $lang = SHAI_Search::language( $post->post_title . ' ' . wp_strip_all_tags( $sample ) );
        }
        $title = SHAI_Text::cut( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 900 );
        if ( '' === trim( $title ) ) { $title = 'Article ' . $id; }
        $taxonomies = array_keys( array_filter( get_object_taxonomies( $post->post_type, 'objects' ), static function ( $taxonomy ) { return $taxonomy->public && $taxonomy->hierarchical; } ) );
        $terms = $taxonomies ? wp_get_object_terms( $id, $taxonomies, array( 'fields' => 'names' ) ) : array();
        if ( is_wp_error( $terms ) ) { throw new RuntimeException( 'Could not read article categories.' ); }
        sort( $terms );
        $categories = SHAI_Text::cut( implode( ' | ', $terms ), 4000 );
        $fingerprint = hash( 'sha256', SHAI_Search::json( array( self::FORMAT, $row->digest, $url, $lang, $title, $categories ) ) );
        $articles = SHAI_Index::table( 'articles' );
        $builds = SHAI_Runtime::table( 'builds' );
        $state = self::decode_state( $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $builds WHERE post_id=%d", $id ) ) );
        $old = $wpdb->get_row( $wpdb->prepare( "SELECT fingerprint,modified,post_type FROM $articles WHERE post_id=%d", $id ), ARRAY_A );
        if ( $wpdb->last_error ) { throw new RuntimeException( 'Could not read the article fingerprint.' ); }
        if ( ! $force && ( ! $state || $state['fingerprint'] !== $fingerprint ) && $fingerprint === ( $old['fingerprint'] ?? '' ) ) {
            $metadata_changed = $old['modified'] !== $post->post_modified_gmt || $old['post_type'] !== $post->post_type;
            if ( $metadata_changed && false === $wpdb->update( $articles, array( 'modified' => $post->post_modified_gmt, 'post_type' => $post->post_type ), array( 'post_id' => $id, 'fingerprint' => $fingerprint ) ) ) { throw new RuntimeException( 'Could not refresh article metadata.' ); }
            self::discard( $id );
            return $metadata_changed ? 'metadata' : 'unchanged';
        }
        if ( ! $state || $state['fingerprint'] !== $fingerprint ) {
            self::discard( $id );
            $state = array( 'fingerprint' => $fingerprint, 'offset' => 0, 'ordinal' => 0, 'text' => '', 'mode' => 'text', 'tag' => '', 'quote' => '', 'tail' => '', 'skip' => '', 'heading_level' => 0, 'heading_text' => '', 'headings' => array(), 'digest' => $row->digest );
        }
        $state += array( 'hidden' => array() );
        // Stage each bounded source block atomically with its checkpoint. Live chunks are untouched.
        SHAI_Runtime::query( 'START TRANSACTION' );
        try {
            for ( $part = 0; $part < 2 && $state['offset'] < $row->bytes; ++$part ) {
                $raw = $wpdb->get_var( $wpdb->prepare( "SELECT SUBSTRING(CAST(post_content AS BINARY),%d,%d) FROM {$wpdb->posts} WHERE ID=%d", $state['offset'] + 1, self::BLOCK, $id ) );
                if ( ! is_string( $raw ) || '' === $raw ) { throw new RuntimeException( 'Could not read the next source block.' ); }
                $state['offset'] += strlen( $raw );
                self::stream( $state, $raw, static function ( &$state, $all ) use ( $id, $title, $categories ) {
                    self::flush( $id, $state, $title, $categories, $all );
                } );
            }
            if ( $state['offset'] >= $row->bytes ) {
                self::flush( $id, $state, $title, $categories, true );
                $current = $wpdb->get_var( $wpdb->prepare( "SELECT MD5(post_content) FROM {$wpdb->posts} WHERE ID=%d AND post_status='publish' AND post_password='' AND post_modified_gmt=%s", $id, $post->post_modified_gmt ) );
                if ( $current !== $state['digest'] ) { throw new RuntimeException( 'Article changed during indexing. Retry will restart only this article.' ); }
                self::promote( $id, $state, $post, $title, $url, $lang, $categories );
                SHAI_Runtime::query( 'COMMIT' );
                return 'indexed';
            }
            $wpdb->replace( $builds, array( 'post_id' => $id, 'state' => self::encode_state( $state ), 'updated' => time() ) );
            if ( $wpdb->last_error ) { throw new RuntimeException( 'Could not save the article checkpoint.' ); }
            SHAI_Runtime::query( 'COMMIT' );
            return 'building';
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' ); throw $error;
        }
    }

    public static function stream( &$s, $raw, callable $flush, $markup = false ) {
        // This streaming extractor reads tags across block boundaries; it never executes HTML.
        // Attribute bodies are discarded once the bounded tag prefix has captured its metadata.
        for ( $i = 0, $length = strlen( $raw ); $i < $length; ++$i ) {
            $char = $raw[ $i ];
            if ( $s['skip'] ) {
                $s['tail'] = substr( $s['tail'] . $char, -40 );
                if ( preg_match( '~</' . preg_quote( $s['skip'], '~' ) . '\s*>$~i', $s['tail'] ) ) { $s['skip'] = ''; $s['tail'] = ''; }
                continue;
            }
            if ( 'comment' === $s['mode'] ) {
                $s['tail'] = substr( $s['tail'] . $char, -3 );
                if ( '-->' === $s['tail'] ) { $s['mode'] = 'text'; $s['tail'] = ''; }
                continue;
            }
            if ( 'tag' === $s['mode'] ) {
                if ( strlen( $s['tag'] ) < 1024 ) { $s['tag'] .= $char; }
                if ( 2 === strlen( $s['tag'] ) && ! preg_match( '/[a-z!\/?]/i', $char ) ) {
                    $s['text'] .= $s['tag']; $s['tag'] = ''; $s['mode'] = 'text'; continue;
                }
                if ( '<!--' === $s['tag'] ) { $s['mode'] = 'comment'; $s['tag'] = ''; continue; }
                if ( $s['quote'] ) { if ( $char === $s['quote'] ) { $s['quote'] = ''; } continue; }
                if ( '"' === $char || "'" === $char ) { $s['quote'] = $char; continue; }
                if ( '>' !== $char ) { continue; }
                $s['mode'] = 'text';
                if ( preg_match( '~^<(/?)\s*([a-z0-9]+)~i', $s['tag'], $match ) ) {
                    $tag = strtolower( $match[2] ); $close = '/' === $match[1];
                    if ( ! $close && in_array( $tag, array( 'script', 'style', 'noscript', 'iframe', 'template' ), true ) ) { $s['skip'] = $tag; }
                    $void = in_array( $tag, array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ), true );
                    if ( $s['hidden'] ) {
                        if ( $close ) {
                            $found = array_search( $tag, array_reverse( $s['hidden'], true ), true );
                            if ( false !== $found ) { $s['hidden'] = array_slice( $s['hidden'], 0, $found ); }
                        } elseif ( ! $void && ! $s['skip'] ) {
                            $s['hidden'][] = $tag;
                        }
                        if ( count( $s['hidden'] ) > 512 ) { throw new RuntimeException( 'Hidden markup nesting exceeds the safe extraction depth.' ); }
                        $s['tag'] = ''; continue;
                    }
                    if ( ! $close && ! $void && ! $s['skip'] && ( in_array( $tag, array( 'form', 'nav' ), true ) || preg_match( '/\shidden(?:\s|=|\/?>)/i', $s['tag'] ) ) ) {
                        $s['hidden'][] = $tag; $s['tag'] = ''; continue;
                    }
                    if ( preg_match( '/^h([1-6])$/', $tag, $heading ) ) {
                        if ( ! $close ) {
                            $flush( $s, true );
                            $s['heading_level'] = (int) $heading[1]; $s['heading_text'] = '';
                        } else {
                            foreach ( array_keys( $s['headings'] ) as $level ) { if ( $level >= $s['heading_level'] ) { unset( $s['headings'][ $level ] ); } }
                            $s['headings'][ $s['heading_level'] ] = SHAI_Text::cut( html_entity_decode( $s['heading_text'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 900 );
                            $s['heading_level'] = 0;
                            $flush( $s, true );
                        }
                    } elseif ( $markup ) {
                        self::markdown_tag( $s, $tag, $close );
                    } elseif ( in_array( $tag, array( 'p', 'li', 'div', 'section', 'blockquote', 'br', 'tr', 'dd', 'dt' ), true ) ) {
                        $s['text'] .= "\n";
                    }
                }
                $s['tag'] = '';
                continue;
            }
            if ( '<' === $char ) { $s['mode'] = 'tag'; $s['tag'] = '<'; continue; }
            if ( $s['hidden'] ) { continue; }
            $s['text'] .= $char;
            if ( $s['heading_level'] && strlen( $s['heading_text'] ) < 900 ) { $s['heading_text'] .= $char; }
            if ( strlen( $s['text'] ) >= 3600 ) { $flush( $s, false ); }
        }
    }

    private static function markdown_tag( &$s, $tag, $close ) {
        if ( 'a' === $tag ) {
            if ( ! $close ) {
                $s['link'] = '';
                if ( preg_match( '~\shref\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i', $s['tag'], $match ) ) {
                    $href = html_entity_decode( $match[1] ?: ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                    if ( strlen( $href ) <= 500 && preg_match( '~^(?:https?://[^\s<>]+|\#[^\s<>]+)$~iD', $href ) ) {
                        $s['link'] = $href;
                    }
                }
            } elseif ( ! empty( $s['link'] ) ) {
                $s['text'] .= ' [' . $s['link'] . ']';
                $s['link'] = '';
            }
        } elseif ( 'blockquote' === $tag ) {
            $s['text'] .= $close ? "\n\n" : "\n\n> ";
        } elseif ( 'li' === $tag ) {
            $s['text'] .= $close ? "\n" : "\n- ";
        } elseif ( $close && in_array( $tag, array( 'th', 'td' ), true ) ) {
            $s['text'] .= ' | ';
        } elseif ( 'br' === $tag || ( $close && 'tr' === $tag ) ) {
            $s['text'] .= "\n";
        } elseif ( $close && in_array( $tag, array( 'p', 'div', 'section', 'figcaption', 'pre', 'dd', 'dt' ), true ) ) {
            $s['text'] .= "\n\n";
        }
    }

    private static function flush( $id, &$s, $title, $categories, $all ) {
        global $wpdb;
        while ( '' !== $s['text'] && ( $all || strlen( $s['text'] ) >= 3600 ) ) {
            $raw = SHAI_Text::cut( $s['text'], min( 3300, strlen( $s['text'] ) ) );
            if ( strlen( $s['text'] ) > strlen( $raw ) ) {
                $space = strrpos( $raw, ' ' );
                if ( false !== $space && $space > 2200 ) { $raw = substr( $raw, 0, $space + 1 ); }
                $amp = strrpos( $raw, '&' );
                if ( false !== $amp && false === strpos( substr( $raw, $amp ), ';' ) && strlen( $raw ) - $amp < 32 ) { $raw = substr( $raw, 0, $amp ); }
            }
            if ( '' === $raw ) { break; }
            $s['text'] = substr( $s['text'], strlen( $raw ) );
            $body = trim( html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            if ( '' === $body ) { continue; }
            if ( ! preg_match( '//u', $body ) ) { throw new RuntimeException( 'The source contains invalid UTF-8 text.' ); }
            $heading = SHAI_Text::heading_path( $s['headings'] );
            $wpdb->insert( SHAI_Runtime::table( 'stage' ), array( 'post_id' => $id, 'ordinal' => $s['ordinal'], 'heading' => $heading, 'body' => $body ) );
            if ( $wpdb->last_error ) { throw new RuntimeException( 'Could not stage article text.' ); }
            $values = $arguments = array();
            foreach ( SHAI_Index::weights( $title, $heading, $body, $categories ) as $word => $weight ) {
                $values[] = '(%d,%d,UNHEX(%s),%d)';
                array_push( $arguments, $id, $s['ordinal'], SHAI_Index::term_hash( $word ), $weight );
            }
            if ( $values ) { SHAI_Runtime::query( $wpdb->prepare( 'INSERT INTO ' . SHAI_Runtime::table( 'stage_terms' ) . ' (post_id,ordinal,term_hash,weight) VALUES ' . implode( ',', $values ), $arguments ) ); }
            ++$s['ordinal'];
        }
    }

    private static function promote( $id, $s, $post, $title, $url, $language, $categories ) {
        global $wpdb;
        $chunks = SHAI_Index::table( 'chunks' ); $terms = SHAI_Index::table( 'terms' ); $articles = SHAI_Index::table( 'articles' );
        $stage = SHAI_Runtime::table( 'stage' ); $staged_terms = SHAI_Runtime::table( 'stage_terms' );
        SHAI_Runtime::query( $wpdb->prepare( "DELETE t FROM $terms t JOIN $chunks c ON c.id=t.chunk_id WHERE c.post_id=%d", $id ) );
        SHAI_Runtime::query( $wpdb->prepare( "DELETE FROM $chunks WHERE post_id=%d", $id ) );
        SHAI_Runtime::query( $wpdb->prepare( "INSERT INTO $chunks (post_id,ordinal,heading,body) SELECT post_id,ordinal,heading,body FROM $stage WHERE post_id=%d ORDER BY ordinal", $id ) );
        SHAI_Runtime::query( $wpdb->prepare( "INSERT INTO $terms (term_hash,chunk_id,weight) SELECT t.term_hash,c.id,t.weight FROM $staged_terms t JOIN $chunks c ON c.post_id=t.post_id AND c.ordinal=t.ordinal WHERE t.post_id=%d", $id ) );
        $wpdb->replace( $articles, array( 'post_id' => $id, 'title' => $title, 'permalink' => $url, 'language' => $language, 'post_type' => $post->post_type, 'categories' => $categories, 'modified' => $post->post_modified_gmt, 'fingerprint' => $s['fingerprint'], 'indexed_at' => time() ) );
        if ( $wpdb->last_error ) { throw new RuntimeException( 'Could not promote the article index.' ); }
        self::discard( $id );
    }
}
