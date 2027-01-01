<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Cloud {
    const OPTION = 'shai_cloud_settings';
    const SCAN = 'shai_cloud_scan';
    const TICK = 'shai_cloud_sync_tick';
    const SUMMARY = 'shai_cloud_summary';
    const MAX_ATTEMPTS = 5;
    private static $references = array();

    public static function hybrid_enabled() {
        return self::active() && empty( self::settings()['separate_chat'] ) && ! empty( self::settings()['hybrid_chat'] ) && function_exists( 'openssl_decrypt' );
    }

    public static function register_evidence_route() {
        register_rest_route( 'shongshoy-ai/v1', '/authorize-evidence', array(
            'methods' => 'POST', 'permission_callback' => array( __CLASS__, 'evidence_permission' ),
            'callback' => array( __CLASS__, 'authorize_evidence' ),
        ) );
    }

    public static function evidence_permission( WP_REST_Request $request ) {
        $stamp = $request->get_header( 'x-shai-time' );
        $proof = $request->get_header( 'x-shai-evidence' );
        $body = $request->get_body();
        $secret = self::secret();
        return self::hybrid_enabled() && ! self::processing_paused() && $secret && strlen( $body ) <= 7000 &&
            is_string( $stamp ) && preg_match( '/^[0-9]{10}$/D', $stamp ) && abs( time() - (int) $stamp ) <= 20 &&
            is_string( $proof ) && preg_match( '/^[a-f0-9]{64}$/D', $proof ) &&
            hash_equals( hash_hmac( 'sha256', "evidence\n$stamp\n$body", $secret ), $proof );
    }

    public static function authorize_evidence( WP_REST_Request $request ) {
        $json = $request->get_json_params();
        $rows = $json['sources'] ?? null;
        if ( ! is_array( $rows ) || count( $rows ) > 20 ) {
            return new WP_Error( 'invalid_evidence', 'Invalid source request.', array( 'status' => 400 ) );
        }
        $approved = array();
        foreach ( $rows as $item ) {
            $id = $item['post_id'] ?? null;
            $hash = $item['hash'] ?? null;
            $modified = $item['modified'] ?? null;
            if ( ! is_int( $id ) || $id < 1 || ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) || ! is_string( $modified ) ) { continue; }
            if ( self::public_reference( $id, array( 'fingerprint' => $hash, 'modified' => $modified ) ) ) {
                $approved[] = array( 'post_id' => $id, 'hash' => $hash );
            }
        }
        return new WP_REST_Response( array( 'sources' => $approved ), 200, array( 'Cache-Control' => 'private, no-store' ) );
    }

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
        add_action( 'rest_api_init', array( __CLASS__, 'register_evidence_route' ) );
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
            update_option( self::SCAN, array( 'phase' => 'posts', 'metadata_scan' => $restart, 'cursor' => 0, 'ceiling' => $ceiling, 'started' => time() ), false );
        }
        return true;
    }

    public static function with_lock( $work ) {
        global $wpdb;
        $key = 'shai_cloud_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 35 );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) {
            return new WP_Error( 'sync_busy', 'A synchronization batch is running. Try again shortly.' );
        }
        try {
            // A request can have cached the previous mode before acquiring the lock.
            foreach ( array( self::OPTION, self::SCAN, self::SUMMARY, SHAI_Migration::JOB, SHAI_Migration::AUDIT ) as $key ) {
                wp_cache_delete( $key, 'options' );
            }
            return $work();
        }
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
            // An interrupted 1.1.1 reconciliation should not replay every
            // successful upload just because its synced timestamp is older.
            if ( 'reconcile' === $phase && empty( $state['metadata_scan'] ) ) {
                $known = self::record( $id );
                $source = SHAI_Cloud_Export::source( $id, false );
                if ( is_wp_error( $source ) ) { break; }
                if ( $known && ( $known['dirty'] || ( $source && $known['sent_modified'] === $source->post_modified_gmt &&
                    SHAI_Index::eligible( has_filter( 'shai_index_post_allowed' ) ? get_post( $id ) : new WP_Post( $source ), $types ) ) ) ) {
                    $state['cursor'] = (int) $id;
                    continue;
                }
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

    public static function article_metadata( $post ) {
        $url = SHAI_Index::permalink( $post );
        if ( ! $url ) { return new WP_Error( 'canonical_url', 'Could not determine a public canonical URL.' ); }
        $title = SHAI_Text::cut( self::normalize( trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ), 900 );
        $taxonomies = array_values( array_filter( get_object_taxonomies( $post->post_type ), static function ( $name ) {
            $tax = get_taxonomy( $name );
            return $tax && $tax->public && 'post_format' !== $name;
        } ) );
        $categories = $taxonomies ? wp_get_object_terms( $post->ID, $taxonomies, array( 'fields' => 'names' ) ) : array();
        if ( is_wp_error( $categories ) ) { return new WP_Error( 'article_terms', 'Article terms could not be read.' ); }
        sort( $categories, SORT_STRING );
        $language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post->ID, 'slug' ) : '';
        $author = SHAI_Text::cut( wp_strip_all_tags( get_the_author_meta( 'display_name', $post->post_author ) ), 500 );
        return array( 'url' => $url, 'title' => $title ?: sprintf( 'Article %d', $post->ID ),
            'modified' => $post->post_modified_gmt, 'type' => $post->post_type, 'language' => $language ?: SHAI_Search::language( $title ),
            'categories' => array_map( static function ( $item ) { return SHAI_Text::cut( self::normalize( $item ), 240 ); }, array_slice( $categories, 0, 40 ) ), 'author' => $author );
    }

    public static function package( $id, $revision, $types = null, $preserve_original = false ) {
        $post = get_post( $id );
        $documents = array();
        $article = null;
        if ( SHAI_Index::eligible( $post, $types ) ) {
            $article = self::article_metadata( $post );
            if ( is_wp_error( $article ) ) { return $article; }
            $chunks = SHAI_Text::chunks( $post->post_content );
            $shortcode_only = ! $preserve_original && preg_match( '~^\s*\[[a-z][a-z0-9_-]*(?:[\s/][^\]]*)?\]\s*$~iD', wp_strip_all_tags( $post->post_content ) );
            if ( ! $chunks || $shortcode_only ) {
                $chunks = self::recover_content( $post );
                if ( is_wp_error( $chunks ) ) { return $chunks; }
            }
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
            else {
                // A public article can legitimately have no searchable text.
                $article = null;
                $excluded = preg_match( '~<(?:img|audio|video|picture|iframe)\b~i', $post->post_content ) ? 'media_only' : 'empty_article';
            }
        }
        $data = array( 'article' => $article, 'documents' => $documents );
        $serialized = SHAI_Search::json( $data );
        if ( ! is_string( $serialized ) || strlen( $serialized ) > 4800000 || count( $documents ) > 96 ) {
            return new WP_Error( 'export_payload_budget', 'The normalized article exceeds the single-request export budget.' );
        }
        return $data + array( 'id' => (int) $id, 'revision' => (int) $revision, 'hash' => hash( 'sha256', $serialized ) )
            + ( isset( $excluded ) ? array( 'excluded' => $excluded ) : array() );
    }

    public static function request( $endpoint, $data = array(), $timeout = 5 ) {
        $settings = self::settings();
        $secret = self::secret();
        if ( ! in_array( $endpoint, array( 'ingest', 'search', 'status', 'reindex', 'failed', 'prepare', 'prepare-hybrid', 'article', 'reference', 'coverage', 'uploads/init', 'uploads/part', 'uploads/finalize', 'uploads/status', 'uploads/cancel' ), true ) || empty( $settings['url'] ) || ! $secret ) {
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

    public static function tick( $only_job = false ) {
        if ( ! self::configured() ) { return false; }
        return self::with_lock( static function () use ( $only_job ) {
            if ( SHAI_Migration::running() ) {
                return SHAI_Migration::advance( static function () { return self::batch( true ); } );
            }
            if ( $only_job ) { return true; }
            $result = self::batch( false );
            if ( true === $result ) { SHAI_Migration::monitor(); }
            return $result;
        } );
    }

    private static function batch( $automatic ) {
        global $wpdb;
        $settings = self::settings();
        if ( ! empty( $settings['paused'] ) || self::emergency() ) { return false; }
        if ( ! $automatic && get_option( 'shai_cloud_rescan' ) && ! is_wp_error( self::start_scan( true ) ) ) {
            delete_option( 'shai_cloud_rescan' );
        }
        $table = self::table();
        if ( ! get_option( 'shai_cloud_export_retry_v1' ) ) {
            $reset = $wpdb->query( $wpdb->prepare( "UPDATE $table SET attempts=0,ready_at=0 WHERE dirty=1 AND attempts>=%d AND error IN ('article_limit','empty_content')", self::MAX_ATTEMPTS ) );
            if ( false !== $reset ) { add_option( 'shai_cloud_export_retry_v1', 1, '', false ); }
        }
        $limit = max( 1, min( 8, (int) ( $settings['batch'] ?? 3 ) ) );
        $start = microtime( true );
        if ( ! $automatic ) { self::scan(); }
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE dirty=1 AND ready_at<=%d AND attempts<%d ORDER BY ready_at,post_id LIMIT %d", time(), self::MAX_ATTEMPTS, $limit ), ARRAY_A );
        if ( $wpdb->last_error ) { return new WP_Error( 'sync_read', 'Could not read the local synchronization outbox.' ); }
        if ( ! $automatic && ! $rows && microtime( true ) - $start < 2.0 ) { SHAI_Migration::audit_step(); }
        $types = SHAI_Index::types();
        foreach ( $rows as $row ) {
            $id = (int) $row['post_id'];
            $where = array( 'post_id' => $id, 'revision' => $row['revision'] );
            try { $result = self::process_row( $row, $types ); }
            catch ( SHAI_Text_Limit $error ) { $result = new WP_Error( $error->getMessage(), 'Article exceeded a bounded extraction limit.' ); }
            catch ( Throwable $error ) { $result = new WP_Error( 'article_extract', 'Article extraction failed.' ); }
            if ( ! is_wp_error( $result ) && ! empty( $result['progress'] ) ) {
                $wpdb->update( $table, array( 'attempts' => 0, 'ready_at' => time() + 10, 'error' => '' ), $where );
            } elseif ( ! is_wp_error( $result ) && ! empty( $result['accepted'] ) ) {
                $changed = $wpdb->update( $table, array( 'dirty' => 0, 'sent_hash' => $result['hash'],
                    'sent_modified' => $result['article']['modified'] ?? '', 'published' => (int) (bool) $result['article'],
                    'synced' => time(), 'error' => $result['excluded'] ?? '' ), $where );
                if ( $changed ) { SHAI_Cloud_Export::discard( $id, $row['revision'] ); }
            } else {
                $code = is_wp_error( $result ) ? $result->get_error_code() : 'stale_revision';
                if ( 'source_changed' === $code ) {
                    if ( self::enqueue( $id ) ) { SHAI_Cloud_Export::discard( $id, $row['revision'], true ); }
                } else {
                    $attempts = (int) $row['attempts'] + 1;
                    $wpdb->update( $table, array( 'attempts' => $attempts, 'ready_at' => time() + min( 3600, 30 * ( 2 ** $attempts ) ), 'error' => $code ), $where );
                }
            }
            if ( microtime( true ) - $start >= 4.0 ) { break; }
        }
        return true;
    }

    private static function process_row( $row, $types ) {
        $id = (int) $row['post_id'];
        $revision = (int) $row['revision'];
        $state = SHAI_Cloud_Export::checkpoint( $id );
        if ( $state && $revision !== (int) $state['revision'] ) {
            SHAI_Cloud_Export::discard( $id, $state['revision'], true );
            $state = null;
        }
        $source = SHAI_Cloud_Export::source( $id, ! $state );
        if ( is_wp_error( $source ) ) { return $source; }
        $post = $source ? ( has_filter( 'shai_index_post_allowed' ) ? get_post( $id ) : new WP_Post( $source ) ) : null;
        $eligible = SHAI_Index::eligible( $post, $types );
        if ( ! $eligible && $state ) {
            return new WP_Error( 'source_changed', 'Article visibility changed during export.' );
        }
        // Keep the 1.1.0 packaging path for unchanged content and ordinary posts.
        $preserve = $eligible && $row['published'] && $source->post_modified_gmt === $row['sent_modified'];
        if ( $eligible && ( $state || ( ! $preserve && (int) $source->bytes > SHAI_Cloud_Export::SMALL_ARTICLE ) ) ) {
            return SHAI_Cloud_Export::advance( $source, $revision, $state );
        }
        try {
            $payload = $eligible ? self::package( $id, $revision, $types, $preserve )
                : array( 'id' => $id, 'revision' => $revision, 'article' => null, 'documents' => array(),
                    'hash' => hash( 'sha256', self::export_tombstone() ) );
        } catch ( SHAI_Text_Limit $error ) {
            return SHAI_Cloud_Export::advance( $source, $revision, null );
        }
        if ( is_wp_error( $payload ) ) {
            if ( 'export_payload_budget' === $payload->get_error_code() && $eligible ) {
                return SHAI_Cloud_Export::advance( $source, $revision, null );
            }
            return $payload;
        }
        if ( $preserve && (int) $source->bytes > SHAI_Cloud_Export::SMALL_ARTICLE && $payload['article'] &&
            ! hash_equals( $row['sent_hash'], $payload['hash'] ) ) {
            return SHAI_Cloud_Export::advance( $source, $revision, null );
        }
        $result = self::request( 'ingest', $payload, 5 );
        return is_wp_error( $result ) ? $result : $result + $payload;
    }

    private static function export_tombstone() {
        return SHAI_Search::json( array( 'article' => null, 'documents' => array() ) );
    }

    private static function recover_content( $post ) {
        $raw = $post->post_content;
        $dynamic = preg_match( '~<!--\s*wp:(?:block|shortcode|embed|[a-z0-9-]+/)|\[(?:[a-z][a-z0-9_-]*)[\s\]/]~i', $raw );
        if ( ! $dynamic && preg_match( '~<(?:img|audio|video|picture|iframe)\b~i', $raw ) ) {
            preg_match_all( '~<img\b[^>]*?\balt\s*=\s*(?:"([^"]{1,1000})"|\x27([^\x27]{1,1000})\x27)~i', $raw, $matches, PREG_SET_ORDER );
            $labels = array();
            foreach ( array_slice( $matches, 0, 40 ) as $match ) {
                $label = html_entity_decode( $match[1] ?: ( $match[2] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                if ( '' !== trim( $label ) ) { $labels[] = '<p>' . htmlspecialchars( $label, ENT_QUOTES, 'UTF-8' ) . '</p>'; }
            }
            return SHAI_Text::chunks( implode( '', array_unique( $labels ) ) );
        }
        $builder = get_post_meta( $post->ID, '_elementor_edit_mode', true ) || get_post_meta( $post->ID, '_wpb_vc_js_status', true )
            || get_post_meta( $post->ID, '_et_pb_use_builder', true );
        if ( ! $dynamic && ! $builder ) {
            $visible = trim( html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            return '' === $visible || ! preg_match( '/[\p{L}\p{N}]/u', $visible ) ? array() : new WP_Error( 'stored_extract', 'Stored content could not be extracted.' );
        }
        $type = get_post_type_object( $post->post_type );
        if ( ! $type || empty( $type->show_in_rest ) ) {
            return new WP_Error( 'unsupported_dynamic', 'Dynamic content has no public REST representation.' );
        }
        $namespace = $type->rest_namespace ?: 'wp/v2';
        $base = $type->rest_base ?: $type->name;
        $route = add_query_arg( '_fields', 'id,status,content', rest_url( "$namespace/$base/" . $post->ID ) );
        $url = wp_parse_url( $route );
        $home = wp_parse_url( home_url() );
        if ( ( $url['scheme'] ?? '' ) !== 'https' || ( $url['host'] ?? '' ) !== ( $home['host'] ?? '' ) ||
            ( $url['port'] ?? 443 ) !== ( $home['port'] ?? 443 ) || isset( $url['user'] ) || isset( $url['pass'] ) ) {
            return new WP_Error( 'public_route', 'The anonymous REST URL is outside the configured HTTPS site.' );
        }
        $response = wp_safe_remote_get( $route, array( 'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 262144 ) );
        $status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $status ) {
            $code = in_array( $status, array( 401, 403, 404 ), true ) ? 'public_content_unavailable' : 'public_render_request';
            return new WP_Error( $code, 'The article was unavailable through the anonymous public REST route.' );
        }
        $public = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ( $public['id'] ?? null ) !== (int) $post->ID || 'publish' !== ( $public['status'] ?? '' ) ||
            false !== ( $public['content']['protected'] ?? null ) || ! is_string( $public['content']['rendered'] ?? null ) ) {
            return new WP_Error( 'public_render_response', 'The response did not contain bounded public article content.' );
        }
        $chunks = SHAI_Text::chunks( $public['content']['rendered'] );
        return $chunks ?: new WP_Error( 'dynamic_no_text', 'The public representation contains no indexable text.' );
    }

    public static function reset_references() {
        foreach ( array_keys( self::$references ) as $id ) { wp_cache_delete( $id, 'posts' ); }
        self::$references = array();
    }

    public static function public_reference( $id, $record = array(), $types = null ) {
        if ( ! array_key_exists( $id, self::$references ) ) {
            $row = self::record( $id );
            $source = $row && ! $row['dirty'] && $row['published'] ? SHAI_Cloud_Export::source( $id, false ) : null;
            $post = is_object( $source ) && ! is_wp_error( $source )
                ? ( has_filter( 'shai_index_post_allowed' ) ? get_post( $id ) : new WP_Post( $source ) ) : null;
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

    public static function search_payload( $question, $limit, $language, $policy = array() ) {
        $settings = self::settings();
        $payload = array( 'query' => SHAI_Text::cut( self::normalize( $question ), 8000 ), 'limit' => min( 20, 2 * $limit ),
            'threshold' => (float) ( $settings['threshold'] ?? 0.4 ), 'rerank' => ! empty( $settings['rerank'] ) );
        $filter_language = $policy['language_filter'] ?? ( ! empty( $settings['language_filter'] ) ? $language : '' );
        if ( in_array( $filter_language, array( 'bn', 'en' ), true ) ) { $payload['language'] = $filter_language; }
        if ( ! empty( $policy['post_type'] ) && in_array( $policy['post_type'], SHAI_Index::types(), true ) ) { $payload['type'] = $policy['post_type']; }
        $payload['retrieval_v2'] = true;
        if ( ! empty( $policy['no_cache'] ) ) { $payload['no_cache'] = true; }
        if ( empty( $policy['probe'] ) && class_exists( 'SHAI_Article_Hints' ) ) {
            $hints = SHAI_Article_Hints::records( $question, $language );
            $ids = array_merge( array_slice( $policy['prior_ids'] ?? array(), 0, 2 ), array_keys( $hints ) );
            $payload['hint_ids'] = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 4 );
        }
        return $payload;
    }

    public static function editorial_rows( $question, $language, $policy = array() ) {
        $rows = array();
        $required = SHAI_Relevance::concepts( $policy['required'] ?? '' );
        $preferred = $policy['language_filter'] ?? ( ! empty( self::settings()['language_filter'] ) ? $language : '' );
        foreach ( array_slice( SHAI_Quality::hints( $question ), 0, 8, true ) as $row ) {
            $post = get_post( (int) $row['post_id'] );
            $record = self::public_reference( (int) $row['post_id'], $row );
            if ( ! $record || ( ! empty( $policy['post_type'] ) && $post->post_type !== $policy['post_type'] ) ) { continue; }
            $post_language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post->ID, 'slug' ) : '';
            $post_language = $post_language ?: SHAI_Search::language( $record['title'] );
            if ( $preferred && $preferred !== $post_language ) { continue; }
            $passage = SHAI_Relevance::passage( $row['body'], $question, 3400 );
            if ( $required && count( SHAI_Relevance::field_hits( $passage, $required ) ) < count( $required ) ) { continue; }
            $rows[] = $record + array( 'id' => (int) $row['chunk_id'], 'body' => $passage, 'heading' => $row['heading'], 'language' => $post_language, 'ordinal' => $row['ordinal'] );
            if ( count( $rows ) >= 2 ) { break; }
        }
        return $rows;
    }

    public static function find( $question, $limit = null, $language = null, $policy = array(), $probe = false ) {
        // A curated answer must never make an offline search engine look healthy.
        $editorial = $probe ? array() : self::editorial_rows( $question, $language, $policy );
        if ( ! $probe && get_transient( 'shai_cloud_search_breaker' ) ) { return $editorial ?: new WP_Error( 'cloud_unavailable', 'Cloudflare retrieval is temporarily paused.' ); }
        $limit = max( 1, min( 8, (int) ( $limit ?? SHAI_Search::limits()['chunks'] ) ) );
        if ( $probe ) $policy['probe'] = true;
        $payload = self::search_payload( $question, $limit, $language, $policy );
        if ( $probe ) { $payload['probe'] = true; unset( $payload['hint_ids'] ); }
        $result = self::request( 'search', $payload, $probe ? 12 : 7 );
        if ( is_wp_error( $result ) ) {
            if ( 'cloud_unavailable' === $result->get_error_code() ) { set_transient( 'shai_cloud_search_breaker', 1, 20 ); }
            return $editorial ?: $result;
        }
        $rows = array_slice( $editorial, 0, $limit );
        if ( count( $rows ) >= $limit ) { return $rows; }
        $seen = array();
        foreach ( $rows as $row ) { $seen[ hash( 'sha256', $row['post_id'] . ':' . $row['body'] ) ] = true; }
        foreach ( array_slice( (array) ( $result['matches'] ?? array() ), 0, 20 ) as $match ) {
            if ( ! isset( $match['post_id'], $match['hash'], $match['modified'], $match['text'] ) || ! is_string( $match['text'] ) || '' === trim( $match['text'] ) || ! is_string( $match['hash'] ) || ! is_string( $match['modified'] ) ) { continue; }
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
            "SELECT COUNT(*) AS records,COALESCE(SUM(published=1 AND dirty=0),0) AS submitted,COALESCE(SUM(dirty=1 AND attempts<%d),0) AS pending,COALESCE(SUM(dirty=1 AND attempts>=%d),0) AS failed,COALESCE(SUM(dirty=0 AND error IN ('empty_article','media_only')),0) AS excluded,MAX(synced) AS last_submit FROM $table",
            self::MAX_ATTEMPTS, self::MAX_ATTEMPTS
        ), ARRAY_A );
    }
}
