<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Migration {
    use SHAI_Cutover;

    const SLUG = 'shongshoy-ai-cloud';
    const REPORT = 'shai_cloud_migration_report';
    const AUDIT = 'shai_cloud_coverage_audit';
    const INDEX_TABLES = array( 'terms', 'chunks', 'articles', 'queue', 'stage_terms', 'stage', 'builds', 'index_errors' );

    public static function init() {
        add_action( 'wp_ajax_shai_cloud_progress', array( __CLASS__, 'progress' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
        add_action( 'admin_post_shai_cloud_migration', array( __CLASS__, 'action' ) );
    }

    public static function menu() {
        add_submenu_page( 'shongshoy-ai-overview', 'Cloudflare Migration Manager', 'Cloudflare Migration', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
    }

    private static function store( $settings ) {
        update_option( SHAI_Cloud::OPTION, $settings, false );
    }

    public static function storage() {
        global $wpdb;
        $names = array_merge( self::INDEX_TABLES, array( 'cloud_sync', 'counters', 'leases', 'events', 'daily', 'feedback', 'review_log' ) );
        $names = array_map( static function ( $name ) use ( $wpdb ) { return $wpdb->prefix . 'shai_' . $name; }, $names );
        $pattern = implode( ',', array_fill( 0, count( $names ), '%s' ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT TABLE_NAME AS name,TABLE_ROWS AS estimated_rows,COALESCE(DATA_LENGTH,0) AS data_bytes,COALESCE(INDEX_LENGTH,0) AS index_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($pattern) ORDER BY TABLE_NAME",
            $names
        ), ARRAY_A );
        if ( $wpdb->last_error ) { return new WP_Error( 'storage', 'The database did not return table allocation measurements.' ); }
        $options = $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(OCTET_LENGTH(option_name)+OCTET_LENGTH(option_value)),0) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( 'shai_' ) . '%', $wpdb->esc_like( 'shongshoy_ai_' ) . '%',
            $wpdb->esc_like( '_transient_shai_' ) . '%', $wpdb->esc_like( '_transient_timeout_shai_' ) . '%'
        ) );
        return array( 'tables' => $rows, 'allocated_bytes' => array_sum( array_column( $rows, 'data_bytes' ) ) + array_sum( array_column( $rows, 'index_bytes' ) ),
            'option_payload_bytes' => $wpdb->last_error ? null : (int) $options, 'measured' => time() );
    }

    private static function refresh( $require_storage = true ) {
        $start = microtime( true );
        $remote = SHAI_Cloud::request( 'status' );
        $latency = (int) round( 1000 * ( microtime( true ) - $start ) );
        $storage = self::storage();
        $summary = array( 'checked' => time(), 'local' => SHAI_Cloud::local_status(),
            'remote' => is_wp_error( $remote ) ? array( 'code' => $remote->get_error_code() ) : $remote,
            'storage' => is_wp_error( $storage ) ? array( 'code' => $storage->get_error_code() ) : $storage,
            'worker_status_ms' => $latency, 'local_failures' => SHAI_Cloud::local_failures() );
        update_option( SHAI_Cloud::SUMMARY, $summary, false );
        if ( ! is_wp_error( $storage ) && empty( SHAI_Cloud::settings()['cleanup_started'] ) && ! get_option( 'shai_cloud_storage_baseline' ) ) {
            add_option( 'shai_cloud_storage_baseline', $storage, '', false );
        }
        if ( is_wp_error( $remote ) ) { return $remote; }
        return $require_storage && is_wp_error( $storage ) ? $storage : $summary;
    }

    private static function counts_match( $summary ) {
        return true === self::validate_snapshot( $summary, false );
    }

    private static function coverage( $summary, $quota = false ) {
        if ( true !== self::validate_snapshot( $summary, $quota ) ) { return false; }
        $remote = $summary['remote'];
        $audit = get_option( self::AUDIT, array() );
        return ( $audit['state'] ?? '' ) === 'complete'
            && (int) ( $audit['errors'] ?? 0 ) === (int) $remote['index']['error']
            && isset( $remote['manifest_version'] ) && (int) $remote['manifest_version'] === (int) $audit['version']
            && (int) $remote['index']['completed'] === (int) $audit['verified']
            && ( $remote['index']['last_activity'] ?? '' ) === $audit['index_activity']
            && (int) $audit['finished'] >= time() - DAY_IN_SECONDS;
    }

    public static function audit_step() {
        $audit = get_option( self::AUDIT, array() );
        if ( ( $audit['state'] ?? '' ) !== 'running' ) { return true; }
        $result = SHAI_Cloud::request( 'coverage', array( 'page' => $audit['page'], 'version' => $audit['version'] ), 9 );
        if ( is_wp_error( $result ) && $result->get_error_code() === 'cloud_unavailable' &&
            (int) ( $audit['retries'] ?? 0 ) < 3 ) {
            $audit['retries'] = 1 + (int) ( $audit['retries'] ?? 0 );
            update_option( self::AUDIT, $audit, false );
            return $result;
        }
        $left = (int) $audit['expected'] - (int) $audit['verified'];
        if ( is_wp_error( $result ) || $left < 1 || (int) ( $result['verified'] ?? 0 ) !== min( 50, $left )
            || (int) ( $result['next_page'] ?? -1 ) !== ( $left > 50 ? (int) $audit['page'] + 1 : 0 )
            || (int) ( $result['total'] ?? 0 ) !== (int) $audit['expected'] ||
            (int) ( $result['page'] ?? 0 ) !== (int) $audit['page'] || (int) ( $result['version'] ?? -1 ) !== (int) $audit['version'] ||
            (int) ( $result['verified'] ?? 0 ) < 1 || (int) $result['verified'] > 50 ) {
            $audit['state'] = 'failed';
            $audit['error'] = is_wp_error( $result ) ? $result->get_error_code() : 'coverage_mismatch';
            update_option( self::AUDIT, $audit, false );
            return new WP_Error( $audit['error'], 'Index document coverage changed or could not be verified. Refresh the index and start the audit again.' );
        }
        $audit['retries'] = 0;
        $audit['verified'] += (int) $result['verified'];
        $audit['page'] = (int) ( $result['next_page'] ?? 0 );
        if ( ! $audit['page'] ) {
            $audit['state'] = $audit['verified'] === $audit['expected'] ? 'complete' : 'failed';
            $audit['finished'] = time();
        }
        update_option( self::AUDIT, $audit, false );
        return true;
    }

    private static function start_audit() {
        if ( ( get_option( self::AUDIT, array() )['state'] ?? '' ) === 'running' ) { return self::audit_step(); }
        $summary = self::refresh();
        if ( is_wp_error( $summary ) || ! self::counts_match( $summary ) || ! isset( $summary['remote']['manifest_version'] ) ) {
            return new WP_Error( 'coverage', 'Wait for the local outbox, Cloudflare Queue and AI Search to finish before auditing documents.' );
        }
        $remote = $summary['remote'];
        update_option( self::AUDIT, array(
            'state' => 'running', 'page' => 1, 'expected' => (int) $remote['index']['completed'], 'verified' => 0,
            'version' => (int) $remote['manifest_version'], 'index_activity' => $remote['index']['last_activity'] ?? '',
        ), false );
        return self::audit_step();
    }

    private static function comparison( $query, $expected ) {
        if ( ! SHAI_Cloud::legacy_allowed() ) { return new WP_Error( 'compare', 'Compare both indexes before activating Cloudflare mode.' ); }
        if ( ! $query || ! $expected ) { return new WP_Error( 'compare', 'Enter a public benchmark question and the expected WordPress article ID.' ); }
        $language = SHAI_Search::language( $query );
        $results = array( 'language' => $language, 'expected' => $expected, 'checked' => time() );
        foreach ( array( 'legacy', 'cloud' ) as $mode ) {
            $start = microtime( true );
            $rows = 'cloud' === $mode ? SHAI_Cloud::find( $query, 8, $language ) : SHAI_Search::find( $query, 8, $language );
            if ( is_wp_error( $rows ) ) { return $rows; }
            $ids = array_values( array_unique( array_map( 'intval', array_column( $rows, 'post_id' ) ) ) );
            $rank = array_search( $expected, $ids, true );
            $results[ $mode ] = array( 'articles' => $ids, 'rank' => false === $rank ? null : $rank + 1,
                'ms' => (int) round( 1000 * ( microtime( true ) - $start ) ) );
        }
        $results['configuration'] = self::fingerprint();
        $report = (array) get_option( self::REPORT, array() );
        $report['benchmarks'][ hash( 'sha256', $query . '|' . $expected ) ] = $results;
        $report['benchmarks'] = array_slice( $report['benchmarks'], -40, null, true );
        update_option( self::REPORT, $report, false );
        return true;
    }

    private static function fingerprint() {
        $settings = SHAI_Cloud::settings();
        return hash( 'sha256', SHAI_Search::json( array_intersect_key( $settings, array_flip( array( 'url', 'language_filter', 'rerank', 'threshold' ) ) ) ) );
    }

    private static function benchmarks_pass() {
        $fingerprint = self::fingerprint();
        $languages = array();
        foreach ( ( get_option( self::REPORT, array() )['benchmarks'] ?? array() ) as $row ) {
            if ( ( $row['configuration'] ?? '' ) !== $fingerprint || ( $row['checked'] ?? 0 ) < time() - 30 * DAY_IN_SECONDS ) { continue; }
            if ( ! empty( $row['cloud']['rank'] ) && ( empty( $row['legacy']['rank'] ) || $row['cloud']['rank'] <= $row['legacy']['rank'] ) ) {
                $languages[ $row['language'] ] = true;
            }
        }
        return isset( $languages['bn'], $languages['en'] );
    }

    private static function cleanup() {
        global $wpdb;
        // No curated data is dropped. The dependency check is repeated on every cleanup request.
        $tables = array_map( static function ( $suffix ) use ( $wpdb ) { return $wpdb->prefix . 'shai_' . $suffix; }, self::INDEX_TABLES );
        $marks = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
        if ( ! SHAI_Cloud::active() || ! SHAI_Cloud::configured() ) {
            return self::issue( 'cleanup_state', 'Cloudflare must be connected and active.' );
        }
        $external = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN ($marks) AND (TABLE_SCHEMA<>DATABASE() OR TABLE_NAME NOT IN ($marks))",
            array_merge( $tables, $tables )
        ) );
        if ( $wpdb->last_error || ! is_numeric( $external ) || (int) $external > 0 ) { return new WP_Error( 'table_dependency', 'Legacy table foreign-key dependencies must be inspected before cleanup.' ); }
        $conditions = implode( ' OR ', array_fill( 0, count( $tables ), 'definition_text LIKE %s' ) );
        $like = array_map( static function ( $table ) use ( $wpdb ) { return '%' . $wpdb->esc_like( $table ) . '%'; }, $tables );
        $references = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM (
                SELECT VIEW_DEFINITION AS definition_text FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()
                UNION ALL SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
                UNION ALL SELECT ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()
                UNION ALL SELECT EVENT_DEFINITION FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()
            ) dependent WHERE $conditions", $like
        ) );
        if ( $wpdb->last_error || ! is_numeric( $references ) || (int) $references > 0 ) { return new WP_Error( 'table_dependency', 'Inspect views, triggers, routines and events that refer to legacy index data before cleanup.' ); }
        return SHAI_Index::exclusive( static function () use ( $wpdb, $tables ) {
            $settings = SHAI_Cloud::settings();
            $local = SHAI_Cloud::local_status();
            if ( empty( $local['submitted'] ) || ! empty( $local['pending'] ) || ! empty( $local['failed'] ) ||
                SHAI_Cloud::processing_paused() || ! empty( $settings['paused'] ) ) {
                return self::issue( 'sync_changed', 'Synchronization changed before cleanup. No table was removed.' );
            }
            $settings['cleanup_started'] = time();
            self::store( $settings );
            $saved = SHAI_Cloud::settings();
            if ( empty( $saved['active'] ) || empty( $saved['cleanup_started'] ) ) {
                return new WP_Error( 'cleanup_state', 'Could not persist the cleanup lock.' );
            }
            foreach ( $tables as $table ) {
                if ( false === $wpdb->query( "DROP TABLE IF EXISTS `$table`" ) ) {
                    return new WP_Error( 'partial_cleanup', 'Cleanup stopped after a database error. Keep Cloudflare mode active and retry after inspecting the backup.' );
                }
            }
            foreach ( array( 'shai_index_schema', SHAI_Index::JOB, 'shai_index_rescan', 'shai_force_posts', 'shai_last_batch', 'shai_batch_history' ) as $option ) {
                delete_option( $option );
            }
            $settings['cleaned'] = time();
            self::store( $settings );
            $summary = get_option( SHAI_Cloud::SUMMARY, array() );
            $storage = self::storage();
            if ( ! is_wp_error( $storage ) ) {
                $summary['storage'] = $storage;
                update_option( SHAI_Cloud::SUMMARY, $summary, false );
            }
            return ! empty( SHAI_Cloud::settings()['cleaned'] ) ? true : new WP_Error( 'cleanup_state', 'Verify cleanup status.' );
        } );
    }

    private static function posted( $name ) {
        return is_string( $_POST[ $name ] ?? null ) ? trim( wp_unslash( $_POST[ $name ] ) ) : '';
    }

    private static function run( $command ) {
        $settings = SHAI_Cloud::settings();
        if ( 'stop_auto' === $command ) { return self::stop_job(); }
        if ( self::running() && ! in_array( $command, array( 'refresh', 'export', 'pause_ai', 'emergency' ), true ) ) {
            return new WP_Error( 'in_progress', 'Automatic verification is running. Stop it before changing settings.' );
        }
        if ( 'auto' === $command ) { return self::begin_job(); }
        if ( 'configure' === $command ) {
            $url = rtrim( self::posted( 'worker_url' ), '/' );
            $parts = wp_parse_url( $url );
            $secret = self::posted( 'sync_secret' );
            if ( ! is_array( $parts ) || strtolower( $parts['scheme'] ?? '' ) !== 'https' || empty( $parts['host'] ) || ! empty( $parts['path'] ) ||
                isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ||
                ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) || ! wp_http_validate_url( $url ) ) {
                return new WP_Error( 'url', 'Enter a public HTTPS Worker origin without a path.' );
            }
            if ( $secret !== '' && ! preg_match( '/^[\x21-\x7e]{32,256}$/D', $secret ) ) {
                return new WP_Error( 'secret', 'Use a 32–256-character sync secret.' );
            }
            if ( ! empty( $settings['active'] ) && $url !== $settings['url'] ) {
                return new WP_Error( 'active', 'The active Worker origin is pinned. Use the recovery guide for a backend replacement.' );
            }
            if ( ! empty( $settings['url'] ) && $settings['url'] !== $url && (int) ( SHAI_Cloud::local_status()['records'] ?? 0 ) ) {
                return new WP_Error( 'manifest', 'This site already has a sync manifest. Use the recovery guide before changing its Worker origin.' );
            }
            if ( $secret !== '' && ! defined( 'SHAI_CLOUD_SYNC_SECRET' ) ) { update_option( 'shai_cloud_sync_secret', $secret, false ); }
            if ( SHAI_Cloud::secret() === '' ) { return new WP_Error( 'secret', 'Configure the dedicated SYNC_SECRET before saving.' ); }
            $settings['url'] = $url;
            $settings['batch'] = max( 1, min( 8, (int) self::posted( 'batch' ) ) );
            $settings['threshold'] = max( 0, min( 1, (float) self::posted( 'threshold' ) ) );
            $settings['language_filter'] = isset( $_POST['language_filter'] );
            $settings['rerank'] = isset( $_POST['rerank'] );
            $settings['proxy_inference'] = isset( $_POST['proxy_inference'] );
            $settings['hybrid_chat'] = isset( $_POST['hybrid_chat'] );
            $settings['library_reference'] = isset( $_POST['library_reference'] );
            $settings['monthly_inference'] = max( 0, min( 1000000, (int) self::posted( 'monthly_inference' ) ) );
            self::store( $settings );
            delete_transient( 'shai_cloud_search_breaker' );
            return SHAI_Cloud::setup();
        }
        if ( ! SHAI_Cloud::configured() ) { return new WP_Error( 'cloud_config', 'Save the Cloudflare configuration first.' ); }
        switch ( $command ) {
            case 'refresh':
                return self::refresh();
            case 'audit':
                return self::start_audit();
            case 'compare':
                return self::comparison( SHAI_Text::cut( sanitize_textarea_field( self::posted( 'question' ) ), 4000 ), absint( self::posted( 'expected' ) ) );
            case 'start':
                unset( $settings['paused'] );
                self::store( $settings );
                return SHAI_Cloud::start_scan();
            case 'cancel':
                $scan = (array) get_option( SHAI_Cloud::SCAN, array() );
                $scan['phase'] = 'cancelled';
                update_option( SHAI_Cloud::SCAN, $scan, false );
                $settings['paused'] = true;
                self::store( $settings );
                return true;
            case 'batch':
                return SHAI_Cloud::tick();
            case 'pause_sync':
            case 'resume_sync':
                $settings['paused'] = 'pause_sync' === $command;
                self::store( $settings );
                return true;
            case 'pause_ai':
            case 'resume_ai':
                update_option( 'shai_cloud_pause_ai', 'pause_ai' === $command ? 1 : 0, false );
                return true;
            case 'emergency':
            case 'recover':
                update_option( 'shai_cloud_emergency', 'emergency' === $command ? 1 : 0, false );
                return true;
            case 'clear_cache':
                delete_transient( 'shai_cloud_search_breaker' );
                delete_option( SHAI_Cloud::SUMMARY );
                return true;
            case 'retry':
                $failed = SHAI_Cloud::request( 'failed' );
                if ( is_wp_error( $failed ) ) { return $failed; }
                global $wpdb;
                foreach ( array_slice( $failed['ids'] ?? array(), 0, 100 ) as $id ) { SHAI_Cloud::enqueue( (int) $id ); }
                $table = SHAI_Cloud::table();
                $changed = $wpdb->query( $wpdb->prepare( "UPDATE $table SET attempts=0,ready_at=0 WHERE dirty=1 AND attempts>=%d LIMIT 100", SHAI_Cloud::MAX_ATTEMPTS ) );
                return false === $changed ? new WP_Error( 'sync_retry', 'Could not reset failed local synchronization jobs.' ) : true;
            case 'reindex':
                return SHAI_Cloud::request( 'reindex' );
            case 'activate':
                if ( ! isset( $_POST['reviewed'] ) || ! self::benchmarks_pass() ) { return new WP_Error( 'validation', 'Complete the Bengali and English comparisons and attest that staging validation passed.' ); }
                $summary = self::refresh();
                if ( is_wp_error( $summary ) || ! self::coverage( $summary ) ) { return new WP_Error( 'coverage', 'Synchronization and AI Search must report complete, matching coverage before cutover.' ); }
                return SHAI_Index::exclusive( static function () use ( $settings ) {
                    $settings['active'] = time();
                    self::store( $settings );
                    wp_clear_scheduled_hook( SHAI_Index::TICK );
                    return true;
                } );
            case 'verify':
                if ( empty( $settings['active'] ) || ! isset( $_POST['reviewed'] ) ) { return new WP_Error( 'validation', 'Verify the active chat and check the staging verification box.' ); }
                $summary = self::refresh();
                if ( is_wp_error( $summary ) || ! self::coverage( $summary ) ) { return new WP_Error( 'coverage', 'Coverage must be complete before recording active-mode verification.' ); }
                $settings['verified'] = time();
                self::store( $settings );
                return true;
            case 'rollback':
                if ( ! empty( $settings['cleanup_started'] ) ) { return new WP_Error( 'restore_required', 'Restore and validate the database snapshot before switching to a legacy release.' ); }
                delete_option( self::JOB );
                unset( $settings['active'], $settings['verified'], $settings['quota_gap'] );
                self::store( $settings );
                // Freeze legacy writes until an administrator explicitly runs a changed-articles pass.
                SHAI_Config::save( array( 'paused' => 1 ) );
                return SHAI_Index::setup();
            case 'cleanup':
                if ( empty( $settings['active'] ) || empty( $settings['verified'] ) || ! isset( $_POST['backup'] ) || self::posted( 'confirmation' ) !== 'CLEAN LEGACY INDEX' ) {
                    return new WP_Error( 'cleanup_confirmation', 'Verify Cloudflare mode, confirm the tested backup and type CLEAN LEGACY INDEX.' );
                }
                $summary = self::refresh();
                if ( is_wp_error( $summary ) || ! self::coverage( $summary ) ) { return new WP_Error( 'coverage', 'Current Cloudflare coverage must pass before cleanup.' ); }
                return self::cleanup();
            case 'export':
                nocache_headers();
                header( 'Content-Type: application/json; charset=UTF-8' );
                header( 'Content-Disposition: attachment; filename="shongshoy-ai-migration.json"' );
                echo SHAI_Search::json( array( 'version' => Shongshoy_AI::VERSION, 'summary' => get_option( SHAI_Cloud::SUMMARY, array() ),
                    'before' => get_option( 'shai_cloud_storage_baseline', array() ), 'scan' => get_option( SHAI_Cloud::SCAN, array() ),
                    'validation' => get_option( self::REPORT, array() ), 'automatic' => self::view(), 'document_audit' => get_option( self::AUDIT, array() ) ) );
                exit;
            default:
                return new WP_Error( 'command', 'Unknown migration action.' );
        }
    }

    public static function action() {
        if ( ! current_user_can( 'manage_options' ) || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) { wp_die( 'Insufficient permissions.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'shai_cloud_migration' );
        $command = sanitize_key( self::posted( 'command' ) );
        $without_lock = in_array( $command, array( 'batch', 'compare', 'pause_ai', 'emergency', 'export' ), true );
        $result = $without_lock ? self::run( $command ) : SHAI_Cloud::with_lock( static function () use ( $command ) { return self::run( $command ); } );
        if ( is_wp_error( $result ) || 'auto' !== $command ) {
            set_transient( 'shai_cloud_admin_' . get_current_user_id(), is_wp_error( $result ) ? $result->get_error_message() : 'Action completed.', 60 );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
        exit;
    }

    private static function form() {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="shai_cloud_migration">';
        wp_nonce_field( 'shai_cloud_migration' );
    }

    private static function button( $command, $label ) {
        printf( '<button class="button" name="command" value="%s">%s</button> ', esc_attr( $command ), esc_html( $label ) );
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $settings = SHAI_Cloud::settings();
        $scan = get_option( SHAI_Cloud::SCAN, array() );
        $summary = get_option( SHAI_Cloud::SUMMARY, array() );
        $report = get_option( self::REPORT, array() );
        $audit = get_option( self::AUDIT, array() );
        $notice_key = 'shai_cloud_admin_' . get_current_user_id();
        $notice = get_transient( $notice_key );
        if ( $notice ) { delete_transient( $notice_key ); }
        echo '<div class="wrap shai-settings"><h1>Cloudflare Migration Manager</h1>';
        if ( $notice ) { echo '<div class="notice notice-info"><p>' . esc_html( $notice ) . '</p></div>'; }
        printf( '<p><strong>Retrieval:</strong> %s &middot; <strong>AI processing:</strong> %s &middot; <strong>Synchronization:</strong> %s</p>',
            SHAI_Cloud::active() ? 'Cloudflare' : 'Legacy', SHAI_Cloud::processing_paused() ? 'Paused' : 'Available',
            ( ! empty( $settings['paused'] ) || SHAI_Cloud::emergency() ) ? 'Paused' : 'Available' );
        self::panel();
        echo '<details class="shai-advanced"><summary>Advanced settings &amp; manual tools</summary><h2>1. Cloudflare Configuration</h2>';
        self::form();
        printf( '<p><label>Worker origin <input type="url" name="worker_url" class="regular-text" value="%s" required></label></p>', esc_attr( $settings['url'] ?? '' ) );
        echo '<p><label>Dedicated sync secret <input type="password" name="sync_secret" autocomplete="new-password"></label> Leave blank to keep the saved value.</p>';
        printf( '<p><label>Articles per batch <input type="number" min="1" max="8" name="batch" value="%d"></label> <label>Match threshold <input type="number" min="0" max="1" step="0.01" name="threshold" value="%s"></label></p>',
            (int) ( $settings['batch'] ?? 3 ), esc_attr( $settings['threshold'] ?? 0.4 ) );
        echo '<p><label><input type="checkbox" name="language_filter" ' . checked( ! empty( $settings['language_filter'] ), true, false ) . '> Filter to question language</label> ';
        echo '<label><input type="checkbox" name="rerank" ' . checked( ! empty( $settings['rerank'] ), true, false ) . '> Enable model reranking</label></p>';
        printf( '<p><label>Monthly inference ceiling <input type="number" min="0" max="1000000" name="monthly_inference" value="%d"></label> Use 0 to keep daily limits only.</p>', (int) ( $settings['monthly_inference'] ?? 1000 ) );
        echo '<p><label><input type="checkbox" name="proxy_inference" ' . checked( ! empty( $settings['proxy_inference'] ), true, false ) . '> Route generation through WordPress for restrictive browser policies</label></p>';
        echo '<p><label><input type="checkbox" name="hybrid_chat" ' . checked( ! empty( $settings['hybrid_chat'] ), true, false ) . '> Combine search and generation in the Worker (requires Worker 1.1 and the evidence REST endpoint)</label></p>';
        echo '<p><label><input type="checkbox" name="library_reference" ' . checked( ! empty( $settings['library_reference'] ), true, false ) . '> Answer exact Quran references from the Reference Library R2 binding</label></p>';
        self::button( 'configure', 'Save Cloudflare configuration' );
        echo '</form><h2>2. Database and Storage Usage</h2>';
        self::form();
        self::button( 'refresh', 'Check connectivity and refresh measurements' );
        self::button( 'clear_cache', 'Clear temporary cache' );
        self::button( 'export', 'Export migration report' );
        echo '</form>';
        if ( $summary ) {
            printf( '<p>Checked %s &middot; Worker status request %d ms</p>', esc_html( wp_date( 'Y-m-d H:i:s T', $summary['checked'] ) ), (int) $summary['worker_status_ms'] );
            $storage = $summary['storage'] ?? array();
            if ( isset( $storage['allocated_bytes'] ) ) {
                $before = get_option( 'shai_cloud_storage_baseline', array() );
                $download = (int) $storage['allocated_bytes'] + (int) ( $storage['option_payload_bytes'] ?? 0 );
                printf( '<p>Measured AI table allocation: %s. AI option payloads: %s. Combined measured scope: %s. Initial table allocation: %s.</p>',
                    esc_html( size_format( $storage['allocated_bytes'], 2 ) ), esc_html( size_format( $storage['option_payload_bytes'] ?? 0, 2 ) ),
                    esc_html( size_format( $download, 2 ) ), esc_html( size_format( $before['allocated_bytes'] ?? 0, 2 ) ) );
                echo '<details><summary>Per-table allocation</summary><ul>';
                foreach ( $storage['tables'] as $table ) {
                    printf( '<li>%s &middot; %s</li>', esc_html( $table['name'] ), esc_html( size_format( (int) $table['data_bytes'] + (int) $table['index_bytes'], 2 ) ) );
                }
                echo '</ul></details>';
            }
        }
        echo '<h2>3. Content Synchronization and Search Index</h2>';
        printf( '<p>Scan %s &middot; Cursor %d / %d</p>', esc_html( $scan['phase'] ?? 'not started' ), (int) ( $scan['cursor'] ?? 0 ), (int) ( $scan['ceiling'] ?? 0 ) );
        if ( $summary ) {
            $local = $summary['local'];
            $remote = $summary['remote'];
            $manifest = array_column( $remote['manifest'] ?? array(), null, 'status' );
            $uploads = array_column( $remote['uploads'] ?? array(), null, 'status' );
            $ready = (int) ( $manifest['ready']['articles'] ?? 0 );
            $documents = (int) ( $manifest['ready']['documents'] ?? 0 );
            $indexed = (int) ( $remote['index']['completed'] ?? 0 );
            printf( '<p>Local manifest: %d submitted public articles, %d pending, %d failed. Cloudflare: %d synchronized articles, %d documents, %d indexed, %d queued, %d failed. Coverage gate: %s.</p>',
                (int) ( $local['submitted'] ?? 0 ), (int) ( $local['pending'] ?? 0 ), (int) ( $local['failed'] ?? 0 ), $ready, $documents, $indexed,
                (int) ( $manifest['queued']['articles'] ?? 0 ), (int) ( $manifest['failed']['articles'] ?? 0 ) + (int) ( $remote['index']['error'] ?? 0 ),
                self::coverage( $summary ) ? 'Passed' : ( self::coverage( $summary, true ) ? 'Limited · ingestion quota' : 'Pending' ) );
            printf( '<p>%d article exports uploading, %d publishing, %d failed at the Worker. %d public items intentionally excluded because they have no indexable text.</p>',
                (int) ( $uploads['uploading']['articles'] ?? 0 ), (int) ( $uploads['queued']['articles'] ?? 0 ),
                (int) ( $uploads['failed']['articles'] ?? 0 ), (int) ( $local['excluded'] ?? 0 ) );
            foreach ( (array) ( $remote['usage'] ?? array() ) as $usage ) {
                printf( '<p>Confirmed retrieval reservations for %s: %d</p>', esc_html( $usage['bucket'] ?? '' ), (int) ( $usage['used'] ?? 0 ) );
            }
            $cloud_storage = $remote['index']['engine']['r2'] ?? array();
            if ( isset( $cloud_storage['payloadSizeBytes'], $cloud_storage['metadataSizeBytes'] ) ) {
                printf( '<p>AI Search engine storage: %s of document data and %s of metadata.</p>',
                    esc_html( size_format( (int) $cloud_storage['payloadSizeBytes'], 2 ) ),
                    esc_html( size_format( (int) $cloud_storage['metadataSizeBytes'], 2 ) ) );
            }
            if ( isset( $remote['binding']['embedding'] ) ) { echo '<p>Embedding model: ' . esc_html( $remote['binding']['embedding'] ) . '</p>'; }
            foreach ( (array) ( $summary['local_failures'] ?? array() ) as $failure ) {
                printf( '<p>Article #%d &middot; <code>%s</code> &middot; %d attempts</p>', (int) $failure['post_id'], esc_html( $failure['error'] ), (int) $failure['attempts'] );
            }
            if ( isset( $remote['code'] ) ) { echo '<p>Worker status: <code>' . esc_html( $remote['code'] ) . '</code></p>'; }
            if ( ! empty( $manifest['ready']['latest'] ) ) { echo '<p>Last successful synchronization ' . esc_html( wp_date( 'Y-m-d H:i:s T', (int) $manifest['ready']['latest'] ) ) . '</p>'; }
        }
        if ( $audit ) {
            printf( '<p>Document audit <strong>%s</strong> &middot; %d / %d current revision keys%s</p>',
                esc_html( $audit['state'] ), (int) $audit['verified'], (int) $audit['expected'],
                empty( $audit['error'] ) ? '' : ' &middot; ' . esc_html( $audit['error'] ) );
        }
        self::form();
        foreach ( array( 'start' => 'Start or resume article scan', 'batch' => 'Run one batch', 'pause_sync' => 'Pause synchronization',
            'resume_sync' => 'Resume synchronization', 'cancel' => 'Cancel current scan', 'retry' => 'Retry failed articles', 'reindex' => 'Refresh Cloudflare index', 'audit' => 'Verify indexed documents' ) as $command => $label ) {
            self::button( $command, $label );
        }
        echo '</form><h2>4. Compare Retrieval</h2><p>Use public Bengali and English test questions and the expected article IDs. Test spelling variations, mixed-language questions, Arabic quotations and source freshness on staging.</p>';
        self::form();
        echo '<p><label>Public query <input name="question" class="regular-text" required></label> <label>Expected article ID <input type="number" name="expected" min="1" required></label></p>';
        self::button( 'compare', 'Compare searches without text generation' );
        echo '</form>';
        foreach ( array_slice( $report['benchmarks'] ?? array(), -15 ) as $row ) {
            printf( '<p>%s &middot; Article %d &middot; Legacy rank %s (%d ms) &middot; Cloudflare rank %s (%d ms)</p>',
                esc_html( $row['language'] ), (int) $row['expected'], esc_html( $row['legacy']['rank'] ?? 'absent' ),
                (int) $row['legacy']['ms'], esc_html( $row['cloud']['rank'] ?? 'absent' ), (int) $row['cloud']['ms'] );
        }
        echo '<h2>5. Activate, Verify and Recover</h2>';
        self::form();
        echo '<p><label><input type="checkbox" name="reviewed" value="1"> I verified the relevant staging checks and reviewed article coverage.</label></p>';
        self::button( 'activate', 'Activate Cloudflare mode' );
        self::button( 'verify', 'Record active-mode verification' );
        self::button( 'rollback', 'Roll back to retained legacy index' );
        echo '</form>';
        self::form();
        self::button( 'pause_ai', 'Pause AI processing' );
        self::button( 'resume_ai', 'Resume AI processing' );
        self::button( 'emergency', 'Emergency disable' );
        self::button( 'recover', 'Recover from emergency disable' );
        echo '</form><h2>6. Clean Legacy Local Index</h2><p>Cleanup removes rebuildable index data and requires a tested database backup.</p>';
        self::form();
        echo '<p><label><input type="checkbox" name="backup" value="1"> I verified an off-host backup and tested its restoration.</label></p><p><label>Type CLEAN LEGACY INDEX <input name="confirmation" class="regular-text" autocomplete="off"></label></p>';
        self::button( 'cleanup', 'Clean legacy local index' );
        echo '</form></details></div>';
    }
}
