<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Index {
    const SCHEMA = 2;
    const FORMAT = 1;
    const JOB = 'shai_index_job';
    const TICK = 'shai_index_tick';
    const MAX_TRIES = 3;

    public static function table( $name ) {
        global $wpdb;
        if ( ! in_array( $name, array( 'articles', 'chunks', 'terms', 'queue' ), true ) ) {
            throw new InvalidArgumentException( 'Unknown knowledgebase table.' );
        }
        return $wpdb->prefix . 'shai_' . $name;
    }

    public static function ready() {
        return SHAI_Cloud::legacy_allowed() && self::SCHEMA === (int) get_option( 'shai_index_schema', 0 );
    }

    public static function init() {
        add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
        add_action( self::TICK, array( __CLASS__, 'tick' ) );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'post_changed' ), 100, 4 );
        add_action( 'deleted_post', array( __CLASS__, 'post_changed' ), 10, 2 );
        add_action( 'set_object_terms', array( __CLASS__, 'terms_changed' ), 100, 4 );
        add_action( 'edited_term', array( __CLASS__, 'term_edited' ), 10, 3 );
        add_action( 'delete_term', array( __CLASS__, 'term_edited' ), 10, 3 );
        add_action( 'update_option_permalink_structure', array( __CLASS__, 'rescan' ) );
        add_action( 'update_option_home', array( __CLASS__, 'rescan' ) );
    }

    public static function schedules( $schedules ) {
        $schedules['shai_minute'] = array( 'interval' => 60, 'display' => 'Shongshoy AI indexing' );
        return $schedules;
    }

    public static function exclusive( $work ) { return self::locked( $work ); }

    public static function setup() {
        if ( ! SHAI_Cloud::legacy_allowed() ) { return true; }
        $result = self::locked( static function () {
            if ( ! SHAI_Cloud::legacy_allowed() ) { return true; }
            global $wpdb;
            if ( ! self::ready() ) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                $charset = $wpdb->get_charset_collate();
                $articles = self::table( 'articles' );
                $chunks = self::table( 'chunks' );
                $terms = self::table( 'terms' );
                $queue = self::table( 'queue' );
                dbDelta( array(
                    "CREATE TABLE $articles (
post_id bigint unsigned NOT NULL,
title text NOT NULL,
permalink text NOT NULL,
language varchar(24) NOT NULL,
post_type varchar(20) NOT NULL,
categories text NOT NULL,
modified varchar(19) NOT NULL,
fingerprint char(64) NOT NULL,
indexed_at bigint unsigned NOT NULL,
PRIMARY KEY  (post_id)
) ENGINE=InnoDB $charset;",
                    "CREATE TABLE $chunks (
id bigint unsigned NOT NULL AUTO_INCREMENT,
post_id bigint unsigned NOT NULL,
ordinal int unsigned NOT NULL,
heading text NOT NULL,
body mediumtext NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY post_ordinal (post_id,ordinal)
) ENGINE=InnoDB $charset;",
                    "CREATE TABLE $terms (
term_hash binary(16) NOT NULL,
chunk_id bigint unsigned NOT NULL,
weight tinyint unsigned NOT NULL,
PRIMARY KEY  (term_hash,chunk_id),
KEY term_rank (term_hash,weight,chunk_id),
KEY chunk_id (chunk_id)
) ENGINE=InnoDB $charset;",
                    "CREATE TABLE $queue (
post_id bigint unsigned NOT NULL,
revision bigint unsigned NOT NULL,
ready_at bigint unsigned NOT NULL,
attempts tinyint unsigned NOT NULL,
PRIMARY KEY  (post_id),
KEY due (ready_at,post_id)
) ENGINE=InnoDB $charset;",
                ) );
                foreach ( array( 'articles', 'chunks', 'terms', 'queue' ) as $name ) {
                    if ( ! SHAI_Schema::verify($name,self::table($name)) ) {
                        return new WP_Error( 'shai_schema', 'Knowledgebase tables could not be created. Check the WordPress database permissions.' );
                    }
                }
                update_option( 'shai_index_schema', self::SCHEMA, false );
            }
            if ( ! wp_next_scheduled( self::TICK ) && ! wp_schedule_event( time() + 30, 'shai_minute', self::TICK ) ) {
                return new WP_Error( 'shai_cron', 'WordPress could not schedule indexing. Check WP-Cron or use WP-CLI.' );
            }
            return true;
        } );
        return $result;
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::TICK );
        wp_clear_scheduled_hook( SHAI_Cloud::TICK );
        wp_clear_scheduled_hook( 'shai_runtime_cleanup' );
    }

    public static function types() {
        $types = array();
        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
            if ( is_post_type_viewable( $type ) && 'attachment' !== $type->name ) {
                $types[] = $type->name;
            }
        }
        $types = array_values( array_diff( $types, (array) ( SHAI_Config::all()['excluded_types'] ?? array() ) ) );
        $selected = (array) apply_filters( 'shai_index_post_types', $types );
        return array_values( array_intersect( $types, $selected ) );
    }

    public static function eligible( $post, $types = null ) {
        return $post instanceof WP_Post && 'publish' === $post->post_status
            && '' === $post->post_password && in_array( $post->post_type, $types ?? self::types(), true )
            && (bool) apply_filters( 'shai_index_post_allowed', true, $post );
    }

    public static function permalink( $post ) {
        $language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post->ID, 'slug' ) : '';
        // The KB permalink filter can follow the request language rather than the cited article.
        if ( $language && 'knowledgebase' === $post->post_type && is_callable( array( 'Shongshoy_KB', 'instance' ) ) ) {
            $kb = Shongshoy_KB::instance();
            $url = is_callable( array( $kb, 'article_url' ) ) ? $kb->article_url( $post, $language ) : get_permalink( $post );
        } else {
            $url = get_permalink( $post );
        }
        $parts = $url ? wp_parse_url( $url ) : false;
        $home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $host = strtolower( $parts['host'] ?? '' );
        if ( ! $home || ! $host || preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $home )
            || ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true )
            || isset( $parts['user'] ) || isset( $parts['pass'] ) || strlen( $url ) > 2048 ) {
            return '';
        }
        return esc_url_raw( $url, array( 'https', 'http' ) );
    }

    public static function post_changed( $id, $post, $update = false, $before = null ) {
        if ( self::eligible( $post ) || self::eligible( $before ) ) {
            self::enqueue( $id );
        }
    }

    public static function terms_changed( $id, $terms, $tt_ids, $taxonomy ) {
        $type = get_taxonomy( $taxonomy );
        if ( ( 'language' === $taxonomy || ( $type && $type->public ) ) && self::eligible( get_post( $id ) ) ) {
            self::enqueue( $id );
        }
    }

    public static function term_edited( $id, $tt_id, $taxonomy ) {
        $type = get_taxonomy( $taxonomy );
        if ( 'language' === $taxonomy || ( $type && $type->public ) ) {
            self::rescan();
        }
    }

    public static function rescan() {
        if ( self::ready() ) {
            update_option( 'shai_index_rescan', 1, false );
        }
    }

    public static function enqueue( $id ) {
        global $wpdb;
        if ( self::ready() ) {
            $queue = self::table( 'queue' );
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO $queue (post_id,revision,ready_at,attempts) VALUES (%d,1,0,0)
                 ON DUPLICATE KEY UPDATE revision=revision+1,ready_at=0,attempts=0",
                $id
            ) );
        }
    }

    private static function locked( $callback ) {
        global $wpdb;
        $key = 'shai_' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix ), 0, 40 );
        $previous = $wpdb->suppress_errors( true );
        $acquired = false;
        try {
            $acquired = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) );
            if ( ! $acquired ) {
                return new WP_Error( 'shai_busy', 'Indexing is busy or the database lock is unavailable. Try again shortly.' );
            }
            return $callback();
        } finally {
            if ( $acquired ) {
                $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
            }
            $wpdb->suppress_errors( $previous );
        }
    }

    private static function query( $sql ) {
        global $wpdb;
        if ( false === $wpdb->query( $sql ) ) {
            throw new RuntimeException( 'Knowledgebase database write failed.' );
        }
    }

    private static function check_read() {
        global $wpdb;
        if ( '' !== $wpdb->last_error ) {
            throw new RuntimeException( 'Knowledgebase database read failed.' );
        }
    }

    private static function bulk( $table, $columns, $format, $rows, $size ) {
        global $wpdb;
        foreach ( array_chunk( $rows, $size ) as $group ) {
            $placeholders = implode( ',', array_fill( 0, count( $group ), $format ) );
            self::query( $wpdb->prepare( "INSERT INTO $table ($columns) VALUES $placeholders", array_merge( ...$group ) ) );
        }
    }

    public static function remove( $id ) {
        global $wpdb;
        $terms = self::table( 'terms' );
        $chunks = self::table( 'chunks' );
        $articles = self::table( 'articles' );
        self::query( $wpdb->prepare( "DELETE t FROM $terms t INNER JOIN $chunks c ON c.id=t.chunk_id WHERE c.post_id=%d", $id ) );
        self::query( $wpdb->prepare( "DELETE FROM $chunks WHERE post_id=%d", $id ) );
        self::query( $wpdb->prepare( "DELETE FROM $articles WHERE post_id=%d", $id ) );
    }

    public static function weights( $title, $heading, $body, $categories ) {
        $weights = array();
        foreach ( array( array( $body, 1 ), array( $categories, 3 ), array( $heading, 7 ), array( $title, 11 ) ) as $field ) {
            foreach ( array_count_values( SHAI_Text::tokens( $field[0] ) ) as $word => $frequency ) {
                $weights[ $word ] = ( $weights[ $word ] ?? 0 ) + $field[1] + min( 3, $frequency - 1 );
            }
        }
        arsort( $weights, SORT_NUMERIC );
        return array_slice( $weights, 0, 320, true );
    }

    public static function term_hash( $word ) {
        return substr( hash( 'sha256', (string) $word ), 0, 32 );
    }

    private static function index_post( $id, $force, $types ) {
        global $wpdb;
        $meta = $wpdb->get_row( $wpdb->prepare( "SELECT post_status,post_password,post_type FROM {$wpdb->posts} WHERE ID=%d", $id ) );
        if ( ! $meta || 'publish' !== $meta->post_status || '' !== $meta->post_password || ! in_array( $meta->post_type, $types, true ) ) {
            self::transaction( static function () use ( $id ) { self::remove( $id ); if ( SHAI_Runtime::ready() ) { SHAI_Large::discard( $id ); } } );
            return 'removed';
        }
        $bytes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT OCTET_LENGTH(post_content) FROM {$wpdb->posts} WHERE ID=%d", $id ) );
        if ( $bytes > 262144 ) { return SHAI_Large::advance( $id, $force, $types ); }
        if ( SHAI_Runtime::ready() ) { SHAI_Large::discard( $id ); }
        clean_post_cache( $id );
        $post = get_post( $id );
        $url = self::eligible( $post, $types ) ? self::permalink( $post ) : '';
        if ( ! $url ) {
            self::transaction( static function () use ( $id ) { self::remove( $id ); } );
            return 'removed';
        }
        $title = SHAI_Text::cut( trim( html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 900 );
        if ( '' === $title ) {
            $title = sprintf( 'Article %d', $id );
        }
        $language = function_exists( 'pll_get_post_language' ) ? sanitize_key( (string) pll_get_post_language( $id, 'slug' ) ) : '';
        if ( ! $language ) {
            $language = preg_match( '/[\x{0980}-\x{09FF}]/u', $title . ' ' . SHAI_Text::cut( $post->post_content, 1800 ) ) ? 'bn' : 'en';
        }
        $taxonomy = array_values( array_filter( get_object_taxonomies( $post->post_type, 'objects' ), static function ( $term ) {
            return $term->public && $term->hierarchical;
        } ) );
        $names = $taxonomy ? wp_get_object_terms( $id, wp_list_pluck( $taxonomy, 'name' ), array( 'fields' => 'names' ) ) : array();
        if ( is_wp_error( $names ) ) {
            throw new RuntimeException( 'Article categories could not be read.' );
        }
        sort( $names, SORT_STRING );
        $categories = SHAI_Text::cut( implode( ' | ', array_unique( $names ) ), 4000 );
        $fingerprint = hash( 'sha256', wp_json_encode( array( self::FORMAT, $title, $url, $language, $post->post_type, $categories, $post->post_modified_gmt, hash( 'sha256', $post->post_content ) ) ) );
        $articles = self::table( 'articles' );
        if ( ! $force ) {
            $old = $wpdb->get_var( $wpdb->prepare( "SELECT fingerprint FROM $articles WHERE post_id=%d", $id ) );
            self::check_read();
            if ( $old === $fingerprint ) {
                return 'unchanged';
            }
        }
        $pieces = SHAI_Text::chunks( $post->post_content );
        $chunks = self::table( 'chunks' );
        $terms = self::table( 'terms' );
        self::transaction( static function () use ( $wpdb, $id, $title, $url, $language, $post, $categories, $fingerprint, $articles, $chunks, $terms, $pieces ) {
            self::remove( $id );
            self::bulk( $articles, 'post_id,title,permalink,language,post_type,categories,modified,fingerprint,indexed_at', '(%d,%s,%s,%s,%s,%s,%s,%s,%d)', array(
                array( $id, $title, $url, substr( $language, 0, 24 ), $post->post_type, $categories, $post->post_modified_gmt, $fingerprint, time() ),
            ), 1 );
            $rows = array();
            foreach ( $pieces as $i => $piece ) {
                $rows[] = array( $id, $i, $piece['heading'], $piece['text'] );
            }
            self::bulk( $chunks, 'post_id,ordinal,heading,body', '(%d,%d,%s,%s)', $rows, 12 );
            $ids = $wpdb->get_results( $wpdb->prepare( "SELECT id,ordinal FROM $chunks WHERE post_id=%d", $id ), ARRAY_A );
            self::check_read();
            $rows = array();
            foreach ( $ids as $chunk ) {
                $piece = $pieces[ (int) $chunk['ordinal'] ];
                foreach ( self::weights( $title, $piece['heading'], $piece['text'], $categories ) as $word => $weight ) {
                    $rows[] = array( self::term_hash( $word ), (int) $chunk['id'], $weight );
                }
                if ( count( $rows ) >= 600 ) {
                    self::bulk( $terms, 'term_hash,chunk_id,weight', '(UNHEX(%s),%d,%d)', $rows, 300 );
                    $rows = array();
                }
            }
            self::bulk( $terms, 'term_hash,chunk_id,weight', '(UNHEX(%s),%d,%d)', $rows, 300 );
        } );
        return 'indexed';
    }

    private static function transaction( $callback ) {
        global $wpdb;
        self::query( 'START TRANSACTION' );
        try {
            $callback();
            self::query( 'COMMIT' );
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            throw $error;
        }
    }

    private static function job() {
        return wp_parse_args( (array) get_option( self::JOB, array() ), array(
            'phase' => 'idle', 'mode' => 'changed', 'cursor' => 0, 'ceiling' => 0,
            'scanned' => 0, 'updated' => 0, 'errors' => 0, 'error' => '', 'last' => 0, 'current' => 0,
            'processed_total' => 0,
        ) );
    }

    private static function new_job( $mode ) {
        global $wpdb;
        return array(
            'phase' => 'scan', 'mode' => $mode, 'cursor' => 0, 'ceiling' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
            'scanned' => 0, 'updated' => 0, 'errors' => 0, 'error' => '', 'last' => self::job()['last'], 'started' => time(),
        );
    }

    public static function start( $mode = 'resume' ) {
        if ( ! self::ready() ) {
            return new WP_Error( 'shai_schema', 'Open the settings page to initialize the index.' );
        }
        return self::locked( static function () use ( $mode ) {
            if ( ! SHAI_Cloud::legacy_allowed() ) { return new WP_Error( 'cloud_mode', 'Manage indexing in Cloudflare Migration.' ); }
            $job = self::job();
            if ( 'resume' === $mode && 'idle' !== $job['phase'] ) {
                return true;
            }
            update_option( self::JOB, self::new_job( 'rebuild' === $mode ? 'rebuild' : 'changed' ), false );
            return true;
        } );
    }

    private static function process( $id, $force, $types, &$job, $queued = null ) {
        global $wpdb;
        $queue = self::table( 'queue' );
        $job['processed_total'] = (int) ( $job['processed_total'] ?? 0 ) + 1;
        if ( null === $queued ) {
            $queued = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $queue WHERE post_id=%d", $id ), ARRAY_A );
            self::check_read();
        }
        try {
            $forced = (array) get_option( 'shai_force_posts', array() );
            $result = self::index_post( $id, $force || ! empty( $forced[ $id ] ), $types );
            if ( 'building' === $result ) {
                if ( ! $queued ) { self::enqueue( $id ); }
                else { self::query( $wpdb->prepare( "UPDATE $queue SET ready_at=%d WHERE post_id=%d AND revision=%d", time() + 1, $id, $queued['revision'] ) ); }
                $job['current'] = $id;
                return;
            }
            if ( $queued ) {
                self::query( $wpdb->prepare( "DELETE FROM $queue WHERE post_id=%d AND revision=%d", $id, $queued['revision'] ) );
            }
            if ( isset( $forced[ $id ] ) ) { unset( $forced[ $id ] ); update_option( 'shai_force_posts', $forced, false ); }
            if ( SHAI_Runtime::ready() ) { $wpdb->delete( SHAI_Runtime::table( 'index_errors' ), array( 'post_id' => $id ), array( '%d' ) ); }
            if ( 'unchanged' !== $result ) {
                ++$job['updated'];
                $job['last'] = time();
            }
            $job['current'] = 0;
            if ( 0 === strpos( $job['error'], 'Article #' . $id . ':' ) ) { $job['error'] = ''; }
        } catch ( Throwable $error ) {
            ++$job['errors'];
            $detail = $error instanceof RuntimeException ? $error->getMessage() : 'Unexpected indexing error.';
            $job['error'] = sprintf( 'Article #%d: %s', $id, $detail );
            if ( SHAI_Runtime::ready() ) { $wpdb->replace( SHAI_Runtime::table( 'index_errors' ), array( 'post_id' => $id, 'message' => substr( $detail, 0, 500 ), 'stamp' => time() ) ); }
            if ( ! $queued ) {
                self::query( $wpdb->prepare( "INSERT IGNORE INTO $queue (post_id,revision,ready_at,attempts) VALUES (%d,1,%d,1)", $id, time() + 120 ) );
            } else {
                $tries = min( self::MAX_TRIES, (int) $queued['attempts'] + 1 );
                self::query( $wpdb->prepare( "UPDATE $queue SET attempts=%d,ready_at=%d WHERE post_id=%d AND revision=%d", $tries, time() + 60 * ( 2 ** $tries ), $id, $queued['revision'] ) );
            }
        }
    }

    public static function tick() {
        if ( ! self::ready() || SHAI_Config::get( 'paused' ) ) {
            return false;
        }
        return self::locked( static function () {
            if ( ! SHAI_Cloud::legacy_allowed() ) { return false; }
            global $wpdb;
            $job = self::job();
            $queue = self::table( 'queue' );
            $articles = self::table( 'articles' );
            $types = self::types();
            $until = microtime( true ) + 7;
            $before = $job['scanned'];
            $processed_before = (int) ( $job['processed_total'] ?? 0 );
            $began = microtime( true );
            try {
                if ( 'idle' === $job['phase'] && get_option( 'shai_index_rescan' ) ) {
                    $job = self::new_job( 'changed' );
                    $before = 0; $processed_before = 0;
                    update_option( self::JOB, $job, false );
                    delete_option( 'shai_index_rescan' );
                }
                $due = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $queue WHERE ready_at<=%d AND attempts<%d ORDER BY ready_at,post_id LIMIT 8", time(), self::MAX_TRIES ), ARRAY_A );
                self::check_read();
                foreach ( $due as $item ) {
                    self::process( (int) $item['post_id'], false, $types, $job, $item );
                    update_option( self::JOB, $job, false );
                    if ( microtime( true ) >= $until ) {
                        return true;
                    }
                }
                if ( 'scan' === $job['phase'] ) {
                    $ids = array();
                    if ( $types ) {
                        $in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
                        $ids = $wpdb->get_col( $wpdb->prepare(
                            "SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND ID<=%d AND post_status='publish' AND post_password='' AND post_type IN ($in) ORDER BY ID LIMIT 24",
                            array_merge( array( $job['cursor'], $job['ceiling'] ), $types )
                        ) );
                        self::check_read();
                    }
                    foreach ( $ids as $id ) {
                        self::process( (int) $id, 'rebuild' === $job['mode'], $types, $job );
                        $job['cursor'] = (int) $id;
                        ++$job['scanned'];
                        update_option( self::JOB, $job, false );
                        if ( microtime( true ) >= $until ) {
                            return true;
                        }
                    }
                    if ( ! $ids ) {
                        $job['phase'] = 'sweep';
                        $job['cursor'] = 0;
                    }
                } elseif ( 'sweep' === $job['phase'] ) {
                    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM $articles WHERE post_id>%d ORDER BY post_id LIMIT 24", $job['cursor'] ) );
                    self::check_read();
                    foreach ( $ids as $id ) {
                        if ( ! self::eligible( get_post( (int) $id ), $types ) ) {
                            self::process( (int) $id, false, $types, $job );
                        }
                        $job['cursor'] = (int) $id;
                        if ( microtime( true ) >= $until ) {
                            break;
                        }
                    }
                    if ( ! $ids ) {
                        $job['phase'] = 'idle';
                    }
                }
                update_option( self::JOB, $job, false );
                update_option( 'shai_last_batch', array( 'time' => time(), 'scanned' => $job['scanned'], 'cursor' => $job['cursor'] ), false );
                if ( SHAI_Runtime::ready() ) { SHAI_Runtime::cleanup(); }
                return true;
            } catch ( Throwable $error ) {
                ++$job['errors'];
                $job['error'] = 'Index batch stopped before completion. Its checkpoint was retained.';
                update_option( self::JOB, $job, false );
                return new WP_Error( 'shai_batch', $job['error'] );
            } finally {
                $history = (array) get_option( 'shai_batch_history', array() );
                $history[] = array( 'time' => time(), 'scanned' => $job['scanned'], 'scan_items' => $job['scanned'] - $before, 'processed' => (int) ( $job['processed_total'] ?? 0 ) - $processed_before, 'duration_ms' => (int) ( ( microtime( true ) - $began ) * 1000 ) );
                update_option( 'shai_batch_history', array_slice( $history, -30 ), false );
                update_option( 'shai_last_batch', end( $history ), false );
            }
        } );
    }

    public static function status() {
        if ( ! SHAI_Cloud::legacy_allowed() ) {
            $snapshot = (array) get_option( SHAI_Cloud::SUMMARY, array() );
            $local = (array) ( $snapshot['local'] ?? array() );
            $indexed = (int) ( $snapshot['remote']['index']['completed'] ?? 0 );
            $ready = array_column( $snapshot['remote']['manifest'] ?? array(), null, 'status' );
            $total = (int) ( $ready['ready']['documents'] ?? 0 );
            return array_replace( self::job(), array( 'phase' => 'cloudflare', 'ready' => true, 'types' => self::types(), 'building' => array(),
                'failure_details' => array(), 'discovered' => (int) ( $local['submitted'] ?? 0 ), 'articles' => (int) ( $local['submitted'] ?? 0 ),
                'chunks' => $indexed, 'percent' => $total ? round( 100 * $indexed / $total, 2 ) : 0, 'pending' => (int) ( $local['pending'] ?? 0 ), 'failed' => (int) ( $local['failed'] ?? 0 ), 'paused' => true ) );
        }
        global $wpdb;
        $job = self::job();
        $job['ready'] = self::ready();
        $job['types'] = self::types();
        $job['discovered'] = 0;
        if ( $job['types'] ) {
            $in = implode( ',', array_fill( 0, count( $job['types'] ), '%s' ) );
            $job['discovered'] = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN ($in)",
                $job['types']
            ) );
        }
        $job['articles'] = $job['chunks'] = $job['pending'] = $job['failed'] = 0;
        if ( $job['ready'] ) {
            $job['articles'] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table( 'articles' ) );
            $job['chunks'] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table( 'chunks' ) );
            $queue = self::table( 'queue' );
            $job['pending'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $queue WHERE attempts<%d", self::MAX_TRIES ) );
            $job['failed'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $queue WHERE attempts>=%d", self::MAX_TRIES ) );
            $job['pending_due'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $queue WHERE attempts<%d AND ready_at<=%d", self::MAX_TRIES, time() ) );
            $job['pending_delayed'] = $job['pending'] - $job['pending_due'];
            $job['next_retry'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(ready_at) FROM $queue WHERE attempts<%d AND ready_at>%d", self::MAX_TRIES, time() ) );
        }
        $job['last_label'] = $job['last'] ? wp_date( 'Y-m-d H:i:s T', (int) $job['last'] ) : '';
        $job['stored_articles'] = $job['articles'];
        $fresh = $job['articles'];
        if ( $job['ready'] && $job['types'] ) {
            $articles = self::table( 'articles' ); $queue = self::table( 'queue' );
            $in = implode( ',', array_fill( 0, count( $job['types'] ), '%s' ) );
            $job['articles'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $articles a JOIN {$wpdb->posts} p ON p.ID=a.post_id WHERE p.post_status='publish' AND p.post_password='' AND p.post_type IN ($in)", $job['types'] ) );
            $fresh = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $articles a JOIN {$wpdb->posts} p ON p.ID=a.post_id LEFT JOIN $queue q ON q.post_id=a.post_id WHERE p.post_status='publish' AND p.post_password='' AND p.post_type IN ($in) AND p.post_modified_gmt=a.modified AND q.post_id IS NULL", $job['types'] ) );
        } elseif ( ! $job['types'] ) { $job['articles'] = $fresh = 0; }
        $job['paused'] = (bool) SHAI_Config::get( 'paused' );
        $job['percent'] = $job['discovered'] ? min( 100, round( 100 * $fresh / $job['discovered'], 1 ) ) : 100;
        $job['last_batch'] = get_option( 'shai_last_batch', array() );
        $job['building'] = SHAI_Runtime::ready() ? $wpdb->get_results( 'SELECT post_id,state,updated FROM ' . SHAI_Runtime::table( 'builds' ) . ' ORDER BY updated LIMIT 20', ARRAY_A ) : array();
        foreach ( $job['building'] as &$build ) {
            $state = SHAI_Large::decode_state( $build['state'] );
            $build['bytes_read'] = (int) ( $state['offset'] ?? 0 ); $build['chunks_staged'] = (int) ( $state['ordinal'] ?? 0 );
            $build['source_bytes'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT OCTET_LENGTH(post_content) FROM {$wpdb->posts} WHERE ID=%d", $build['post_id'] ) );
            unset( $build['state'] );
        }
        unset( $build );
        $job['failure_details'] = SHAI_Runtime::ready() ? $wpdb->get_results( 'SELECT post_id,message,stamp FROM ' . SHAI_Runtime::table( 'index_errors' ) . ' ORDER BY stamp DESC LIMIT 20', ARRAY_A ) : array();
        return $job;
    }

    public static function work_due() {
        if ( ! SHAI_Cloud::legacy_allowed() ) { return false; }
        global $wpdb;
        if ( 'idle' !== self::job()['phase'] || get_option( 'shai_index_rescan' ) ) {
            return true;
        }
        $queue = self::table( 'queue' );
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $queue WHERE ready_at<=%d AND attempts<%d LIMIT 1", time(), self::MAX_TRIES ) );
    }
}
