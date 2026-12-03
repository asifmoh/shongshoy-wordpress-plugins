<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Cloud {
    const OPTION = 'shai_cloud_settings';
    const SCAN = 'shai_cloud_scan';
    const TICK = 'shai_cloud_sync_tick';
    const SUMMARY = 'shai_cloud_summary';
    const MAX_ATTEMPTS = 5;
    private static $references = array();

    public static function settings() {
        return (array) get_option( self::OPTION, array() );
    }

    public static function active() {
        return ! empty( self::settings()['active'] );
    }

    public static function processing_paused() {
        return self::emergency() || (bool) get_option( 'shai_cloud_pause_ai', false );
    }

    public static function emergency() { return (bool) get_option( 'shai_cloud_emergency', false ); }

    public static function legacy_allowed() {
        $settings = self::settings();
        return empty( $settings['active'] ) && empty( $settings['cleanup_started'] );
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'shai_cloud_sync';
    }

    public static function init() {
        add_action( self::TICK, array( __CLASS__, 'tick' ) );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'post_changed' ), 110, 4 );
        add_action( 'deleted_post', array( __CLASS__, 'post_changed' ), 20, 2 );
        add_action( 'set_object_terms', array( __CLASS__, 'term_changed' ), 110, 4 );
        add_action( 'edited_term', array( __CLASS__, 'taxonomy_changed' ), 20, 3 );
        add_action( 'delete_term', array( __CLASS__, 'taxonomy_changed' ), 20, 3 );
        add_action( 'update_option_permalink_structure', array( __CLASS__, 'request_rescan' ) );
        add_action( 'update_option_home', array( __CLASS__, 'request_rescan' ) );
    }

    public static function configured() {
        return (bool) get_option( 'shai_cloud_schema', false ) && ! empty( self::settings()['url'] ) && self::secret() !== '';
    }

    public static function secret() {
        $secret = defined( 'SHAI_CLOUD_SYNC_SECRET' ) ? SHAI_CLOUD_SYNC_SECRET : get_option( 'shai_cloud_sync_secret', '' );
        return is_string( $secret ) && preg_match( '/^[\x21-\x7e]{32,256}$/D', $secret ) ? $secret : '';
    }

    public static function setup() {
        global $wpdb;
        if ( ! get_option( 'shai_cloud_schema' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $table = self::table();
            $charset = $wpdb->get_charset_collate();
            dbDelta( "CREATE TABLE $table (
post_id bigint unsigned NOT NULL,
revision bigint unsigned NOT NULL,
dirty tinyint unsigned NOT NULL DEFAULT 1,
attempts tinyint unsigned NOT NULL DEFAULT 0,
ready_at bigint unsigned NOT NULL DEFAULT 0,
sent_hash char(64) NOT NULL DEFAULT '',
sent_modified varchar(19) NOT NULL DEFAULT '',
published tinyint unsigned NOT NULL DEFAULT 0,
synced bigint unsigned NOT NULL DEFAULT 0,
error varchar(48) NOT NULL DEFAULT '',
PRIMARY KEY  (post_id),
KEY due (dirty,ready_at,post_id)
) ENGINE=InnoDB $charset;" );
            $valid = $wpdb->get_col( "SHOW COLUMNS FROM $table" );
            if ( count( array_intersect( array( 'post_id', 'revision', 'dirty', 'attempts', 'ready_at', 'sent_hash', 'sent_modified', 'published', 'synced', 'error' ), $valid ) ) !== 10 ) {
                return new WP_Error( 'sync_schema', 'Could not create the Cloudflare sync manifest.' );
            }
            update_option( 'shai_cloud_schema', 1, false );
        }
        if ( ! wp_next_scheduled( self::TICK ) ) {
            $scheduled = wp_schedule_event( time() + 30, 'shai_minute', self::TICK, array(), true );
            if ( is_wp_error( $scheduled ) ) { return $scheduled; }
        }
        return true;
    }

    public static function post_changed( $id, $post, $update = false, $before = null ) {
        if ( self::configured() && ( SHAI_Index::eligible( $post ) || SHAI_Index::eligible( $before ) ||
            ( $post instanceof WP_Post && in_array( $post->post_type, SHAI_Index::types(), true ) && self::record( $id ) ) ) ) {
            self::enqueue( $id );
        }
    }

    public static function term_changed( $id, $terms, $ids, $taxonomy ) {
        $tax = get_taxonomy( $taxonomy );
        if ( self::configured() && ( 'language' === $taxonomy || ( $tax && $tax->public ) ) && SHAI_Index::eligible( get_post( $id ) ) ) {
            self::enqueue( $id );
        }
    }

    public static function taxonomy_changed( $id, $tt_id, $taxonomy ) {
        $tax = get_taxonomy( $taxonomy );
        if ( 'language' === $taxonomy || ( $tax && $tax->public ) ) { self::request_rescan(); }
    }

    public static function request_rescan() {
        if ( self::configured() ) {
            update_option( 'shai_cloud_rescan', 1, false );
        }
    }

    public static function enqueue( $id, $scan = false ) {
        global $wpdb;
        $revision = (int) floor( microtime( true ) * 1000000 );
        $table = self::table();
        $insert = $scan ? 'INSERT IGNORE' : 'INSERT';
        $update = $scan ? '' : " ON DUPLICATE KEY UPDATE revision=GREATEST(revision+1,VALUES(revision)),dirty=1,attempts=0,ready_at=0,error=''";
        return false !== $wpdb->query( $wpdb->prepare( "$insert INTO $table (post_id,revision) VALUES (%d,%d)$update", $id, $revision ) );
    }

    public static function record( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE post_id=%d', (int) $id ), ARRAY_A );
    }

    public static function start_scan( $restart = false ) {
        $state = (array) get_option( self::SCAN, array() );
        if ( $restart || empty( $state['phase'] ) || in_array( $state['phase'], array( 'done', 'cancelled' ), true ) ) {
            global $wpdb;
            $ceiling = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
            if ( $wpdb->last_error ) { return new WP_Error( 'scan', 'Could not start the initial scan.' ); }
            update_option( self::SCAN, array( 'phase' => 'posts', 'cursor' => 0, 'ceiling' => $ceiling, 'started' => time() ), false );
        }
        return true;
    }

    public static function with_lock( $work ) {
        global $wpdb;
        $key = 'shai_cloud_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 35 );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) {
            return new WP_Error( 'sync_busy', 'A synchronization batch is running. Try again shortly.' );
        }
        try { return $work(); }
        finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
    }

    private static function scan() {
        global $wpdb;
        $state = (array) get_option( self::SCAN, array() );
        $phase = $state['phase'] ?? '';
        if ( ! in_array( $phase, array( 'posts', 'reconcile' ), true ) ) { return; }
        $types = SHAI_Index::types();
        $args = array( $state['cursor'], $state['ceiling'] );
        if ( 'posts' === $phase ) {
            $markers = implode( ',', array_fill( 0, count( $types ), '%s' ) );
            $ids = $types ? $wpdb->get_col( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND ID<=%d AND post_status='publish' AND post_password='' AND post_type IN ($markers) ORDER BY ID LIMIT 30",
                array_merge( $args, $types )
            ) ) : array();
        } else {
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM ' . self::table() . ' WHERE post_id>%d AND post_id<=%d AND published=1 AND synced<%d ORDER BY post_id LIMIT 30', array_merge( $args, array( $state['started'] ) ) ) );
        }
        if ( $wpdb->last_error ) { return; }
        foreach ( $ids as $id ) {
            if ( 'posts' === $phase && ! SHAI_Index::eligible( get_post( $id ), $types ) ) {
                $state['cursor'] = (int) $id;
                continue;
            }
            if ( ! self::enqueue( (int) $id, 'posts' === $phase ) ) { break; }
            $state['cursor'] = (int) $id;
        }
        if ( ! $ids ) {
            if ( 'posts' === $phase ) {
                $state['phase'] = 'reconcile';
                $state['cursor'] = 0;
                // Include previously exported records that are no longer present in wp_posts.
                $state['ceiling'] = max( $state['ceiling'], (int) $wpdb->get_var( 'SELECT MAX(post_id) FROM ' . self::table() ) );
            } else {
                $state['phase'] = 'done';
            }
        }
        update_option( self::SCAN, $state, false );
    }

    private static function normalize( $text ) {
        return class_exists( 'Normalizer' ) ? ( Normalizer::normalize( $text, Normalizer::FORM_C ) ?: $text ) : $text;
    }

    public static function package( $id, $revision, $types = null ) {
        $post = get_post( $id );
        $documents = array();
        $article = null;
        if ( SHAI_Index::eligible( $post, $types ) ) {
            $url = SHAI_Index::permalink( $post );
            if ( ! $url ) { return new WP_Error( 'canonical_url', 'Could not determine a public canonical URL.' ); }
            $title = SHAI_Text::cut( self::normalize( trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ), 900 );
            $taxonomies = array_values( array_filter( get_object_taxonomies( $post->post_type ), static function ( $name ) {
                $tax = get_taxonomy( $name );
                return $tax && $tax->public && 'post_format' !== $name;
            } ) );
            $categories = $taxonomies ? wp_get_object_terms( $id, $taxonomies, array( 'fields' => 'names' ) ) : array();
            if ( is_wp_error( $categories ) ) { return new WP_Error( 'article_terms', 'Article terms could not be read.' ); }
            sort( $categories, SORT_STRING );
            $language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'slug' ) : '';
            $author = SHAI_Text::cut( wp_strip_all_tags( get_the_author_meta( 'display_name', $post->post_author ) ), 500 );
            $article = array( 'url' => $url, 'title' => $title ?: sprintf( 'Article %d', $id ),
                'modified' => $post->post_modified_gmt, 'type' => $post->post_type, 'language' => $language ?: SHAI_Search::language( $title ),
                'categories' => array_map( static function ( $item ) { return SHAI_Text::cut( self::normalize( $item ), 240 ); }, array_slice( $categories, 0, 40 ) ), 'author' => $author );
            $chunks = SHAI_Text::chunks( $post->post_content );
            $header = '# ' . str_replace( array( "\r", "\n" ), ' ', $article['title'] ) . "\n\n";
            $part = $header;
            $last_heading = '';
            foreach ( $chunks as $chunk ) {
                $heading = SHAI_Text::cut( str_replace( array( "\r", "\n" ), ' ', self::normalize( $chunk['heading'] ) ), 500 );
                $text = self::normalize( $chunk['text'] );
                if ( strlen( $part ) + strlen( $heading ) + strlen( $text ) + 10 > 44000 ) {
                    $documents[] = $part;
                    $part = $header;
                    $last_heading = '';
                }
                if ( $heading !== '' && $heading !== $last_heading ) { $part .= '## ' . $heading . "\n\n"; }
                $part .= $text . "\n\n";
                $last_heading = $heading;
            }
            if ( $chunks ) { $documents[] = $part; }
            else { return new WP_Error( 'empty_content', 'The article contains no indexable text.' ); }
        }
        $data = array( 'article' => $article, 'documents' => $documents );
        $serialized = SHAI_Search::json( $data );
        if ( ! is_string( $serialized ) || strlen( $serialized ) > 4800000 || count( $documents ) > 96 ) {
            return new WP_Error( 'article_limit', 'The normalized article exceeds the export budget.' );
        }
        return $data + array( 'id' => (int) $id, 'revision' => (int) $revision, 'hash' => hash( 'sha256', $serialized ) );
    }

    public static function request( $endpoint, $data = array(), $timeout = 5 ) {
        $settings = self::settings();
        $secret = self::secret();
        if ( ! in_array( $endpoint, array( 'ingest', 'search', 'status', 'reindex', 'failed', 'prepare', 'article', 'coverage' ), true ) || empty( $settings['url'] ) || ! $secret ) {
            return new WP_Error( 'cloud_config', 'Cloudflare synchronization is not configured.' );
        }
        $response = wp_safe_remote_post( $settings['url'] . '/v1/' . $endpoint, array(
            'headers' => array( 'Authorization' => 'Bearer ' . $secret, 'Content-Type' => 'application/json' ),
            'redirection' => 0, 'timeout' => $timeout, 'limit_response_size' => 180000,
            'body' => SHAI_Search::json( $data ),
        ) );
        if ( is_wp_error( $response ) ) { return new WP_Error( 'cloud_unavailable', 'The Cloudflare Worker could not be reached.' ); }
        $status = wp_remote_retrieve_response_code( $response );
        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $status < 200 || $status >= 300 || ! is_array( $decoded ) ) {
            $code = (string) ( $decoded['code'] ?? '' );
            return new WP_Error( preg_match( '/^[a-z_]{1,40}$/D', $code ) ? $code : 'cloud_unavailable', 'The Cloudflare Worker could not complete the request.', array( 'status' => $status ) );
        }
        return $decoded;
    }

    public static function tick() {
        if ( ! self::configured() ) { return false; }
        return self::with_lock( static function () {
            global $wpdb;
            $settings = self::settings();
            if ( ! empty( $settings['paused'] ) || self::emergency() ) { return false; }
            if ( get_option( 'shai_cloud_rescan' ) && ! is_wp_error( self::start_scan( true ) ) ) {
                delete_option( 'shai_cloud_rescan' );
            }
            $table = self::table();
            $limit = max( 1, min( 8, (int) ( $settings['batch'] ?? 3 ) ) );
            $start = microtime( true );
            self::scan();
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE dirty=1 AND ready_at<=%d AND attempts<%d ORDER BY ready_at,post_id LIMIT %d", time(), self::MAX_ATTEMPTS, $limit ), ARRAY_A );
            if ( $wpdb->last_error ) { return new WP_Error( 'sync_read', 'Could not read the local synchronization outbox.' ); }
            if ( ! $rows && microtime( true ) - $start < 2.0 ) { SHAI_Migration::audit_step(); }
            $types = SHAI_Index::types();
            foreach ( $rows as $row ) {
                $id = (int) $row['post_id'];
                try { $payload = self::package( $id, $row['revision'], $types ); }
                catch ( Throwable $error ) { $payload = new WP_Error( 'article_limit', 'Article normalization exceeded its safety budget.' ); }
                if ( is_wp_error( $payload ) ) { $result = $payload; }
                else { $result = self::request( 'ingest', $payload, 5 ); }
                $where = array( 'post_id' => $id, 'revision' => $row['revision'] );
                if ( ! is_wp_error( $result ) && ! empty( $result['accepted'] ) ) {
                    $wpdb->update( $table, array( 'dirty' => 0, 'sent_hash' => $payload['hash'],
                        'sent_modified' => $payload['article']['modified'] ?? '', 'published' => (int) (bool) $payload['article'],
                        'synced' => time(), 'error' => '' ), $where );
                } else {
                    $attempts = (int) $row['attempts'] + 1;
                    $code = is_wp_error( $result ) ? $result->get_error_code() : 'stale_revision';
                    $wpdb->update( $table, array( 'attempts' => $attempts, 'ready_at' => time() + min( 3600, 30 * ( 2 ** $attempts ) ), 'error' => $code ), $where );
                }
                if ( microtime( true ) - $start >= 4.0 ) { break; }
            }
            return true;
        } );
    }

    public static function reset_references() {
        foreach ( array_keys( self::$references ) as $id ) { wp_cache_delete( $id, 'posts' ); }
        self::$references = array();
    }

    public static function public_reference( $id, $record = array(), $types = null ) {
        if ( ! array_key_exists( $id, self::$references ) ) {
            $row = self::record( $id );
            $post = get_post( $id );
            $url = SHAI_Index::eligible( $post, $types ) ? SHAI_Index::permalink( $post ) : '';
            self::$references[ $id ] = $row && ! $row['dirty'] && $row['published'] && $url && $post->post_modified_gmt === $row['sent_modified']
                ? array( 'post_id' => (int) $id, 'modified' => $row['sent_modified'], 'fingerprint' => $row['sent_hash'], 'url' => $url,
                    'title' => SHAI_Text::cut( trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 900 ) ?: sprintf( 'Article %d', $id ) ) : null;
        }
        $current = self::$references[ $id ];
        if ( ! $current || ( isset( $record['modified'] ) && $record['modified'] !== $current['modified'] ) ||
            ( isset( $record['fingerprint'] ) && $record['fingerprint'] !== $current['fingerprint'] ) ) {
            return null;
        }
        return $current;
    }

    public static function find( $question, $limit = null, $language = null, $policy = array() ) {
        if ( get_transient( 'shai_cloud_search_breaker' ) ) { return new WP_Error( 'cloud_unavailable', 'Cloudflare retrieval is temporarily paused.' ); }
        $settings = self::settings();
        $limit = max( 1, min( 8, (int) ( $limit ?? SHAI_Search::limits()['chunks'] ) ) );
        $payload = array( 'query' => SHAI_Text::cut( self::normalize( $question ), 8000 ), 'limit' => min( 20, 2 * $limit ),
            'threshold' => (float) ( $settings['threshold'] ?? 0.4 ), 'rerank' => ! empty( $settings['rerank'] ) );
        $filter_language = $policy['language_filter'] ?? ( ! empty( $settings['language_filter'] ) ? $language : '' );
        if ( in_array( $filter_language, array( 'bn', 'en' ), true ) ) { $payload['language'] = $filter_language; }
        if ( ! empty( $policy['post_type'] ) && in_array( $policy['post_type'], SHAI_Index::types(), true ) ) { $payload['type'] = $policy['post_type']; }
        $result = self::request( 'search', $payload );
        if ( is_wp_error( $result ) ) {
            if ( 'cloud_unavailable' === $result->get_error_code() ) { set_transient( 'shai_cloud_search_breaker', 1, 20 ); }
            return $result;
        }
        $rows = array();
        $seen = array();
        foreach ( array_slice( (array) ( $result['matches'] ?? array() ), 0, 20 ) as $match ) {
            if ( ! isset( $match['post_id'], $match['hash'], $match['modified'], $match['text'] ) || ! is_string( $match['text'] ) ) { continue; }
            $record = self::public_reference( (int) $match['post_id'], array( 'modified' => $match['modified'], 'fingerprint' => $match['hash'] ) );
            if ( ! $record ) { continue; }
            $body = SHAI_Text::cut( $match['text'], 6000 );
            $dedupe = hash( 'sha256', $record['post_id'] . ':' . $body );
            if ( isset( $seen[ $dedupe ] ) ) { continue; }
            $seen[ $dedupe ] = true;
            $rows[] = $record + array( 'id' => 0, 'ordinal' => (int) ( $match['ordinal'] ?? 0 ), 'body' => $body,
                'heading' => sanitize_text_field( $match['heading'] ?? '' ), 'language' => sanitize_key( $match['language'] ?? '' ),
                'post_type' => sanitize_key( $match['type'] ?? '' ), 'score' => (float) ( $match['score'] ?? 0 ),
                'components' => array(), 'reasons' => array( 'Cloudflare hybrid search' ) );
            if ( count( $rows ) >= $limit ) { break; }
        }
        return $rows;
    }

    public static function local_failures() {
        global $wpdb;
        if ( ! get_option( 'shai_cloud_schema' ) ) { return array(); }
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT post_id,error,attempts FROM ' . self::table() . ' WHERE dirty=1 AND attempts>=%d ORDER BY post_id LIMIT 30', self::MAX_ATTEMPTS ), ARRAY_A );
    }

    public static function local_status() {
        global $wpdb;
        if ( ! get_option( 'shai_cloud_schema' ) ) { return array(); }
        $table = self::table();
        return (array) $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS records,COALESCE(SUM(published=1 AND dirty=0),0) AS submitted,COALESCE(SUM(dirty=1 AND attempts<%d),0) AS pending,COALESCE(SUM(dirty=1 AND attempts>=%d),0) AS failed,MAX(synced) AS last_submit FROM $table",
            self::MAX_ATTEMPTS, self::MAX_ATTEMPTS
        ), ARRAY_A );
    }
}
