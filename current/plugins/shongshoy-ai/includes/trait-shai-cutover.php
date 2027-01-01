<?php
defined( 'ABSPATH' ) || exit;

/**
 * An opt-in, resumable transition. The existing sync lock serializes cron,
 * the admin progress pump, manual controls, and the final storage handoff.
 */
trait SHAI_Cutover {
    const JOB = 'shai_cloud_transition';

    public static function running() {
        return 'running' === ( get_option( self::JOB, array() )['state'] ?? '' );
    }

    private static function issue( $code, $message ) {
        return new WP_Error( $code, $message );
    }

    private static function quota_only( $index ) {
        $errors = (int) ( $index['error'] ?? 0 );
        $counts = $index['file_embed_errors'] ?? array();
        if ( $errors < 1 || $errors > 10 || ! is_array( $counts ) ) { return false; }
        $quota = 0;
        foreach ( $counts as $cause => $count ) {
            if ( ! is_numeric( $count ) || (int) $count < 0 ||
                ! preg_match( '/^(?:page_limit_reached:\s*)?Free AI Search ingestion token quota exceeded\.?$/iD', trim( $cause ) ) ) { return false; }
            $quota += (int) $count;
        }
        // Never classify skipped, stale, unidentified or large gaps as a small quota incident.
        return $quota === $errors && (int) ( $index['completed'] ?? 0 ) >= 199 * $errors;
    }

    private static function validate_snapshot( $summary, $allow_quota ) {
        $remote = $summary['remote'] ?? array();
        $local = $summary['local'] ?? array();
        $index = $remote['index'] ?? array();
        if ( ! in_array( $remote['version'] ?? '', array( '1.1.1', '1.1.2', '2.0.0' ), true ) || true !== ( $remote['configured'] ?? false ) ||
            ! isset( $remote['manifest_version'] ) || ! is_int( $remote['manifest_version'] ) || $remote['manifest_version'] < 0 ) {
            return self::issue( 'worker_config', 'Worker 1.1.1, 1.1.2 বা 2.0.0, R2, D1 ও AI Search-এর সংযোগ যাচাই করা যায়নি।' );
        }
        if ( ! is_array( $remote['manifest'] ?? null ) || ! is_array( $remote['uploads'] ?? array() ) || ! is_array( $index ) ) {
            return self::issue( 'invalid_status', 'Worker-এর অবস্থা অসম্পূর্ণ।' );
        }
        $ready = array();
        foreach ( $remote['manifest'] as $row ) {
            if ( 'ready' === ( $row['status'] ?? '' ) && ! $ready ) { $ready = $row; }
            elseif ( 'deleted' !== ( $row['status'] ?? '' ) && ! empty( $row['articles'] ) ) {
                return self::issue( 'remote_pending', 'Cloudflare-এ কিছু আর্টিকেল এখনও প্রস্তুত নয়।' );
            }
        }
        foreach ( $remote['uploads'] ?? array() as $row ) {
            if ( ! empty( $row['articles'] ) ) { return self::issue( 'remote_pending', 'Worker-এর আপলোড বাকি আছে।' ); }
        }
        if ( 'done' !== ( get_option( SHAI_Cloud::SCAN, array() )['phase'] ?? '' ) ||
            ! isset( $local['pending'], $local['failed'] ) || ! empty( $local['pending'] ) || ! empty( $local['failed'] ) ) {
            return self::issue( 'local_pending', 'WordPress-এর পরিবর্তনগুলো যাচাই করা বাকি।' );
        }
        $total = (int) ( $ready['documents'] ?? 0 );
        $articles = (int) ( $ready['articles'] ?? 0 );
        if ( $articles < 1 || $total < $articles || $articles !== (int) ( $local['submitted'] ?? 0 ) ) {
            return self::issue( 'manifest_mismatch', 'D1 ও WordPress-এর প্রস্তুত আর্টিকেলের সংখ্যা মিলছে না।' );
        }
        foreach ( array( 'queued', 'running', 'error', 'skipped', 'outdated', 'completed' ) as $key ) {
            if ( ! isset( $index[ $key ] ) || ! is_int( $index[ $key ] ) || $index[ $key ] < 0 ) {
                return self::issue( 'index_status', 'AI Search রিপোর্ট অসম্পূর্ণ।' );
            }
        }
        if ( $index['queued'] || $index['running'] || $index['outdated'] ) {
            return self::issue( 'index_pending', 'AI Search সিঙ্ক শেষ হওয়ার অপেক্ষা চলছে।' );
        }
        if ( $index['skipped'] || ! $index['completed'] || $index['completed'] + $index['error'] !== $total ) {
            return self::issue( 'document_gap', 'D1 ও AI Search-এর ডকুমেন্ট সংখ্যা মেলেনি।' );
        }
        if ( $index['error'] && ! ( $allow_quota && self::quota_only( $index ) ) ) {
            return self::issue( 'index_errors', 'AI Search-এর ত্রুটির কারণে সম্পূর্ণ কভারেজ নিশ্চিত করা যায়নি।' );
        }
        return true;
    }

    public static function monitor() {
        if ( ! SHAI_Cloud::active() || self::running() || get_transient( 'shai_cloud_monitor_delay' ) ) { return; }
        $summary = get_option( SHAI_Cloud::SUMMARY, array() );
        if ( (int) ( $summary['checked'] ?? 0 ) > time() - 12 * HOUR_IN_SECONDS ) { return; }
        set_transient( 'shai_cloud_monitor_delay', 1, HOUR_IN_SECONDS );
        self::refresh( false );
    }

    private static function signature() {
        $settings = SHAI_Cloud::settings();
        unset( $settings['separate_chat'], $settings['active'], $settings['quota_gap'], $settings['verified'], $settings['cleanup_started'], $settings['cleaned'] );
        return hash( 'sha256', wp_json_encode( $settings ) . get_option( 'shongshoy_ai_worker_url', '' ) . SHAI_Cloud::secret() . get_option( 'shongshoy_ai_api_secret', '' ) . SHAI_Config::get( 'model' ) );
    }

    private static function begin_job() {
        if ( ! SHAI_Cloud::configured() || ! get_option( 'shongshoy_ai_api_secret', '' ) ) {
            return self::issue( 'configuration', 'আগের Worker origin, SYNC_SECRET ও AI সংযোগের সেটিংস পরীক্ষা করুন।' );
        }
        if ( SHAI_Cloud::processing_paused() || ! empty( SHAI_Cloud::settings()['paused'] ) ) {
            return self::issue( 'paused', 'আগে AI ও synchronization চালু করুন।' );
        }
        $local = SHAI_Cloud::local_status();
        if ( empty( $local['submitted'] ) ) { return self::issue( 'missing_manifest', 'সিঙ্কের রেকর্ড পাওয়া যায়নি। ব্যাকআপ থেকে shai_cloud_sync ফিরিয়ে আনুন।' ); }
        $schedule = SHAI_Cloud::setup();
        $job = array(
            'state' => 'running', 'stage' => 'connect', 'started' => time(), 'owner' => get_current_user_id(),
            // Leave any prior taxonomy/permalink refresh queued for regular cron.
            'rescan_pending' => (bool) get_option( 'shai_cloud_rescan' ),
            'separate_chat' => 'saved' === self::posted( 'generation_worker' ),
            'signature' => self::signature(), 'cursor' => 0, 'checked' => 0, 'changed' => 0,
            'cleanup' => empty( SHAI_Cloud::settings()['cleaned'] ) && 'verified_backup' === self::posted( 'automatic_cleanup' ),
            'message' => 'সংযোগ পরীক্ষা শুরু হচ্ছে।', 'cron' => ! is_wp_error( $schedule ),
        );
        return update_option( self::JOB, $job, false ) ? true : self::issue( 'job_write', 'প্রক্রিয়া শুরু করা যায়নি।' );
    }

    private static function stop_job() {
        $job = get_option( self::JOB, array() );
        if ( ! self::running() ) { return true; }
        $job['state'] = 'stopped';
        $job['cleanup'] = false;
        $job['message'] = 'স্বয়ংক্রিয় কাজ থামানো হয়েছে।';
        update_option( self::JOB, $job, false );
        $audit = get_option( self::AUDIT, array() );
        if ( 'running' === ( $audit['state'] ?? '' ) ) {
            $audit['state'] = 'stopped';
            update_option( self::AUDIT, $audit, false );
        }
        return true;
    }

    // Only read metadata. Include previous submissions that became private or were deleted.
    private static function reconcile( &$job ) {
        global $wpdb;
        $types = SHAI_Index::types();
        if ( ! $types ) { return self::issue( 'no_types', 'কোনো প্রকাশযোগ্য post type পাওয়া যায়নি।' ); }
        $sync = SHAI_Cloud::table();
        $cursor = (int) $job['cursor'];
        $marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT ids.pid,s.dirty,s.published,s.sent_modified,s.error,p.post_modified_gmt,p.post_type,p.post_status,p.post_password
             FROM (SELECT ID AS pid FROM {$wpdb->posts} WHERE ID>%d AND post_status='publish' AND post_password='' AND post_type IN ($marks)
                   UNION SELECT post_id AS pid FROM $sync WHERE post_id>%d AND published=1
                   ORDER BY pid LIMIT 100) ids
             LEFT JOIN $sync s ON s.post_id=ids.pid LEFT JOIN {$wpdb->posts} p ON p.ID=ids.pid ORDER BY ids.pid",
            array_merge( array( $cursor ), $types, array( $cursor ) )
        ), ARRAY_A );
        if ( $wpdb->last_error || ! is_array( $rows ) ) { return self::issue( 'scan_failed', 'WordPress রেকর্ড পড়া যায়নি।' ); }
        $start = microtime( true );
        foreach ( $rows as $row ) {
            $id = (int) $row['pid'];
            $eligible = 'publish' === $row['post_status'] && '' === $row['post_password'] && in_array( $row['post_type'], $types, true );
            if ( $eligible && has_filter( 'shai_index_post_allowed' ) ) { $eligible = SHAI_Index::eligible( get_post( $id ), $types ); }
            $excluded = in_array( $row['error'], array( 'empty_article', 'media_only' ), true ) && ! $row['published'];
            $changed = $eligible ? ( ! $excluded && ( ! $row['published'] || $row['post_modified_gmt'] !== $row['sent_modified'] ) ) : $row['published'];
            if ( $changed && ! $row['dirty'] ) {
                if ( ! SHAI_Cloud::enqueue( $id ) ) { return self::issue( 'queue_write', 'পরিবর্তনটি সিঙ্ক তালিকায় রাখা যায়নি।' ); }
                ++$job['changed'];
            }
            $job['cursor'] = $id;
            ++$job['checked'];
            if ( microtime( true ) - $start > 2 ) { return true; }
        }
        if ( count( $rows ) < 100 ) {
            $scan = (array) get_option( SHAI_Cloud::SCAN, array() );
            $scan['phase'] = 'done';
            $scan['cursor'] = $job['cursor'];
            $scan['ceiling'] = $job['cursor'];
            $scan['reconciled'] = time();
            update_option( SHAI_Cloud::SCAN, $scan, false );
            $job['stage'] = 'sync';
        }
        return true;
    }

    // Derive test queries from public, synchronized titles. Never save the excerpts.
    private static function samples() {
        global $wpdb;
        $rows = $wpdb->get_results( 'SELECT s.post_id,p.post_title FROM ' . SHAI_Cloud::table() .
            " s INNER JOIN {$wpdb->posts} p ON p.ID=s.post_id WHERE s.published=1 AND s.dirty=0 AND p.post_status='publish'
             AND p.post_password='' AND p.post_modified_gmt=s.sent_modified ORDER BY s.post_id LIMIT 2000", ARRAY_A );
        $ids = array();
        foreach ( $rows as $row ) {
            $title = trim( wp_strip_all_tags( $row['post_title'] ) );
            if ( strlen( $title ) < 12 || ! preg_match( '/[\p{Bengali}a-z]/iu', $title ) ) { continue; }
            $lang = SHAI_Search::language( $title );
            if ( count( $ids[ $lang ] ?? array() ) < 3 && SHAI_Cloud::public_reference( (int) $row['post_id'] ) ) {
                $ids[ $lang ][] = (int) $row['post_id'];
            }
            if ( count( $ids['bn'] ?? array() ) === 3 && count( $ids['en'] ?? array() ) === 3 ) { break; }
        }
        return $ids;
    }

    private static function probe( &$job, $lang ) {
        $id = (int) array_shift( $job['samples'][ $lang ] );
        $post = SHAI_Cloud::public_reference( $id );
        if ( ! $post ) { return self::issue( 'sample_changed', 'পরীক্ষার পোস্ট বদলেছে। আবার যাচাই করুন।' ); }
        $matches = SHAI_Cloud::find( SHAI_Text::cut( $post['title'], 360 ), 8, $lang, array(), true );
        if ( is_wp_error( $matches ) ) { return $matches; }
        if ( ! $matches ) {
            if ( ! empty( $job['samples'][ $lang ] ) ) { return true; }
            return self::issue( 'search_empty_' . $lang, 'AI Search থেকে বর্তমান প্রকাশিত উৎস পাওয়া যায়নি। Match threshold ও language filter পরীক্ষা করুন।' );
        }
        $ids = array_map( 'intval', array_column( $matches, 'post_id' ) );
        if ( ! in_array( $id, $ids, true ) && ! empty( $job['samples'][ $lang ] ) ) { return true; }
        $job['hits'][ $lang ] = in_array( $id, $ids, true ) ? $id : $ids[0];
        unset( $job['samples'][ $lang ] );
        return true;
    }

    private static function activate_existing( &$job ) {
        $result = SHAI_Index::exclusive( static function () use ( $job ) {
            $settings = SHAI_Cloud::settings();
            $settings['active'] = $settings['active'] ?? time();
            $settings['quota_gap'] = $job['gap'];
            $settings['separate_chat'] = ! empty( $job['separate_chat'] );
            self::store( $settings );
            if ( ! SHAI_Cloud::active() ) { return self::issue( 'mode_write', 'Cloudflare Mode সংরক্ষণ করা যায়নি।' ); }
            wp_clear_scheduled_hook( SHAI_Index::TICK );
            delete_transient( 'shai_cloud_search_breaker' );
            return true;
        } );
        if ( is_wp_error( $result ) ) { return $result; }
        $job['stage'] = 'live';
        return true;
    }

    private static function ready_for_job( $summary, &$job ) {
        if ( is_wp_error( $summary ) ) { return $summary; }
        $ok = self::validate_snapshot( $summary, true );
        if ( is_wp_error( $ok ) ) { return $ok; }
        $remote = $summary['remote'];
        $stamp = array( $remote['manifest_version'], $remote['index']['completed'], $remote['index']['error'], $remote['index']['last_activity'] ?? '' );
        if ( isset( $job['stamp'] ) && $job['stamp'] !== $stamp ) {
            return self::issue( 'changed', 'যাচাইয়ের সময় ইন্ডেক্স বদলেছে।' );
        }
        $job['stamp'] = $stamp;
        $job['gap'] = $remote['index']['error'];
        return true;
    }

    private static function finish_job( &$job ) {
        $job['state'] = 'done';
        $job['cleanup'] = false;
        $job['message'] = 'Cloudflare Mode চালু আছে। ' . ( ! empty( SHAI_Cloud::settings()['cleaned'] ) ?
            'পুরোনো লোকাল ইন্ডেক্স সরানো হয়েছে।' : 'পুরোনো লোকাল ইন্ডেক্স রাখা হয়েছে।' );
        return true;
    }

    private static function work( &$job, $batch ) {
        switch ( $job['stage'] ) {
            case 'connect':
                $summary = self::refresh( false );
                if ( is_wp_error( $summary ) ) { return $summary; }
                $remote = $summary['remote'];
                if ( empty( $remote['configured'] ) || ! in_array( $remote['version'] ?? '', array( '1.1.1', '1.1.2', '2.0.0' ), true ) ) {
                    return self::issue( 'worker_config', 'Worker-এর ভার্শন, R2 ও AI Search bindings পরীক্ষা করুন।' );
                }
                $health = SHAI_Service::health( true, ! empty( $job['separate_chat'] ) );
                if ( empty( $health['ok'] ) ) {
                    return self::issue( $health['code'], 'Cloudflare Worker-এর /health পরীক্ষা ব্যর্থ। API_SECRET ও নির্বাচিত AI মডেল পরীক্ষা করুন।' );
                }
                $job['stage'] = 'reconcile';
                return true;
            case 'reconcile':
                return self::reconcile( $job );
            case 'sync':
                $local = SHAI_Cloud::local_status();
                if ( ! empty( $local['failed'] ) ) {
                    return self::issue( 'local_failed', 'WordPress-এর ব্যর্থ আপলোডগুলো Advanced settings থেকে পরীক্ষা করুন।' );
                }
                if ( ! empty( $local['pending'] ) ) {
                    $job['message'] = sprintf( 'শুধু পরিবর্তিত পোস্ট সিঙ্ক হচ্ছে। বাকি %d।', $local['pending'] );
                    $job['next'] = time() + 3;
                    return $batch();
                }
                $summary = self::refresh( false );
                $ok = self::ready_for_job( $summary, $job );
                if ( is_wp_error( $ok ) ) { return $ok; }
                $job['samples'] = self::samples();
                if ( ! $job['samples'] ) { return self::issue( 'no_sample', 'যাচাইয়ের জন্য প্রকাশিত পোস্ট পাওয়া যায়নি।' ); }
                $job['stage'] = 'search';
                return true;
            case 'search':
                foreach ( array_keys( $job['samples'] ) as $lang ) { return self::probe( $job, $lang ); }
                if ( empty( $job['hits'] ) ) { return self::issue( 'search_failed', 'সার্চ যাচাই হয়নি।' ); }
                $id = (int) reset( $job['hits'] );
                $post = SHAI_Cloud::public_reference( $id );
                if ( ! $post ) { return self::issue( 'sample_changed', 'পোস্ট বদলেছে।' ); }
                $article = SHAI_Cloud::request( 'article', array( 'id' => $id, 'hash' => $post['fingerprint'], 'query' => $post['title'], 'overview' => true, 'budget' => 16000 ), 10 );
                if ( is_wp_error( $article ) ) { return $article; }
                if ( empty( $article['chunks'][0]['text'] ) ) { return self::issue( 'r2_empty', 'R2 থেকে ডকুমেন্টের লেখা পড়া যায়নি।' ); }
                $job['stage'] = 'activate';
                return true;
            case 'activate':
                $summary = self::refresh( false );
                $ok = self::ready_for_job( $summary, $job );
                return is_wp_error( $ok ) ? $ok : self::activate_existing( $job );
            case 'live':
                if ( ! SHAI_Cloud::active() ) { return self::issue( 'inactive', 'Cloudflare Mode চালু হয়নি।' ); }
                $health = SHAI_Service::health();
                if ( ! $health['ok'] ) { return self::issue( $health['code'], 'সক্রিয় Worker-এর সংযোগ যাচাই করা যায়নি।' ); }
                if ( ! $job['cleanup'] ) { return self::finish_job( $job ); }
                $job['stage'] = 'audit';
                update_option( self::AUDIT, array(
                    'state' => 'running', 'page' => 1, 'expected' => $job['stamp'][1], 'verified' => 0,
                    'version' => $job['stamp'][0], 'index_activity' => $job['stamp'][3], 'errors' => $job['gap'],
                ), false );
                return true;
            case 'audit':
                $start = microtime( true );
                for ( $i = 0; $i < 4; ++$i ) {
                    $result = self::audit_step();
                    if ( is_wp_error( $result ) ) { return $result; }
                    $audit = get_option( self::AUDIT, array() );
                    if ( 'complete' === ( $audit['state'] ?? '' ) ) { $job['stage'] = 'confirm'; break; }
                    if ( 'running' !== ( $audit['state'] ?? '' ) ) { return self::issue( 'audit_failed', 'ডকুমেন্ট যাচাই অসম্পূর্ণ।' ); }
                    if ( microtime( true ) - $start > 3 ) { break; }
                }
                return true;
            case 'confirm':
                $id = (int) reset( $job['hits'] );
                $post = SHAI_Cloud::public_reference( $id );
                if ( ! SHAI_Cloud::active() || ! $post || ! $job['cleanup'] ) { return self::issue( 'inactive', 'ক্লিনআপের শর্ত পূরণ হয়নি।' ); }
                $result = SHAI_Cloud::find( $post['title'], 6, SHAI_Search::language( $post['title'] ), array(), true );
                if ( is_wp_error( $result ) ) { return $result; }
                if ( ! $result ) { return self::issue( 'active_search', 'সক্রিয় সার্চ যাচাই করা যায়নি।' ); }
                $job['stage'] = 'cleanup';
                return true;
            case 'cleanup':
                if ( get_option( 'shai_cloud_rescan' ) && empty( $job['rescan_pending'] ) ) {
                    return self::issue( 'rescan', 'যাচাইয়ের সময় পোস্টের মেটাডেটা বদলেছে। লোকাল ইন্ডেক্স রাখা হয়েছে।' );
                }
                if ( ! $job['cleanup'] || ! SHAI_Cloud::active() ) { return self::issue( 'inactive', 'ক্লিনআপের অনুমতি নেই।' ); }
                $summary = self::refresh();
                $ok = self::ready_for_job( $summary, $job );
                if ( is_wp_error( $ok ) ) { return $ok; }
                if ( ! self::coverage( $summary, true ) || ! self::authorized_job( $job ) ) {
                    return self::issue( 'coverage', 'পুরোনো ইন্ডেক্স সরানোর আগে যাচাই সম্পন্ন হয়নি।' );
                }
                $result = self::cleanup();
                return is_wp_error( $result ) ? $result : self::finish_job( $job );
        }
        return self::issue( 'job_state', 'প্রক্রিয়ার ধাপ শনাক্ত করা যায়নি।' );
    }

    private static function authorized_job( $job ) {
        return ! empty( $job['owner'] ) && user_can( (int) $job['owner'], 'manage_options' ) &&
            (int) $job['started'] > time() - 6 * HOUR_IN_SECONDS && $job['signature'] === self::signature() &&
            ! SHAI_Cloud::processing_paused() && empty( SHAI_Cloud::settings()['paused'] );
    }

    public static function advance( $batch ) {
        $job = get_option( self::JOB, array() );
        if ( 'running' !== ( $job['state'] ?? '' ) || ( $job['next'] ?? 0 ) > time() ) { return true; }
        unset( $job['next'], $job['code'] );
        $job['message'] = '';
        try {
            $result = self::authorized_job( $job ) ? self::work( $job, $batch ) : self::issue( 'job_expired', 'সময়, অনুমতি, সংযোগ অথবা সেটিংস বদলেছে। আবার শুরু করুন।' );
        } catch ( Throwable $exception ) {
            $result = self::issue( 'job_exception', 'প্রক্রিয়া থেমেছে। সার্ভারের PHP লগ পরীক্ষা করুন।' );
        }
        if ( is_wp_error( $result ) ) {
            $code = $job['code'] = $result->get_error_code();
            $job['message'] = $result->get_error_message();
            if ( 'blocked' !== $job['state'] && 'partial_cleanup' === $code ) {
                $job['message'] = 'ডেটাবেইজে ত্রুটি হওয়ায় লোকাল ইন্ডেক্সের কিছু টেবিল রয়ে যেতে পারে। Cloudflare চালু রাখুন। ব্যাকআপ ও ডেটাবেইজের অনুমতি পরীক্ষা করুন।';
            }
            if ( 'unauthorized' === $code ) { $job['message'] = 'Worker-এর SYNC_SECRET ও WordPress-এর Dedicated sync secret মিলছে না।'; }
            if ( 'search_limit' === $code ) { $job['message'] = 'Worker-এর সার্চ অনুরোধের কোটা শেষ। কোটা ফিরলে আবার চেষ্টা করুন।'; }
            $job['retries'] = 1 + (int) ( $job['retries'] ?? 0 );
            $waiting = in_array( $code, array( 'remote_pending', 'index_pending', 'document_gap', 'manifest_mismatch' ), true ) && 'sync' === $job['stage'];
            $retryable = in_array( $code, array( 'cloud_unavailable', 'shai_busy', 'upstream_timeout', 'capacity' ), true );
            if ( $waiting && $job['retries'] <= 20 ) {
                $job['next'] = time() + min( 300, 15 * $job['retries'] );
            } elseif ( $retryable && $job['retries'] <= 3 ) {
                $job['next'] = time() + 5 * $job['retries'];
            } else {
                $job['state'] = 'blocked';
                $job['cleanup'] = false;
            }
        } else {
            unset( $job['retries'] );
        }
        update_option( self::JOB, $job, false );
        return $result;
    }

    private static function view() {
        $job = get_option( self::JOB, array() );
        $text = array(
            'connect' => 'Worker ও AI মডেলের সংযোগ পরীক্ষা হচ্ছে।',
            'reconcile' => sprintf( 'WordPress-এর সঙ্গে মিলিয়ে দেখা হয়েছে %dটি রেকর্ড।', $job['checked'] ?? 0 ),
            'sync' => 'সিঙ্ক ও ইন্ডেক্সের অবস্থা যাচাই হচ্ছে।',
            'search' => 'প্রকাশিত পোস্ট দিয়ে AI Search ও R2 পরীক্ষা হচ্ছে।',
            'activate' => 'Cloudflare Mode চালু হচ্ছে।',
            'live' => 'সক্রিয় Worker যাচাই হচ্ছে।',
            'audit' => 'ডকুমেন্টের বর্তমান সংস্করণ যাচাই হচ্ছে।',
            'confirm' => 'সক্রিয় সার্চের শেষ পরীক্ষা চলছে।',
            'cleanup' => 'পুরোনো লোকাল ইন্ডেক্স পরীক্ষা ও পরিষ্কার হচ্ছে।',
        );
        $stage = $job['stage'] ?? '';
        $message = ! empty( $job['message'] ) ? $job['message'] : ( $text[ $stage ] ?? '' );
        if ( 'audit' === $stage ) {
            $audit = get_option( self::AUDIT, array() );
            $message .= sprintf( ' %d / %d', $audit['verified'] ?? 0, $audit['expected'] ?? 0 );
        }
        return array( 'running' => self::running(), 'active' => SHAI_Cloud::active(), 'stage' => $stage,
            'state' => $job['state'] ?? '', 'message' => $message, 'code' => $job['code'] ?? '',
            'delay' => max( 0, (int) ( $job['next'] ?? 0 ) - time() ) );
    }

    public static function progress() {
        if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( null, 403 ); }
        check_ajax_referer( 'shai_cloud_progress', 'nonce' );
        if ( self::running() ) { SHAI_Cloud::tick( true ); }
        wp_send_json_success( self::view() );
    }

    private static function panel() {
        $view = self::view();
        $summary = get_option( SHAI_Cloud::SUMMARY, array() );
        $remote = $summary['remote'] ?? array();
        $index = $remote['index'] ?? array();
        $ready = array_column( $remote['manifest'] ?? array(), null, 'status' );
        $total = (int) ( $ready['ready']['documents'] ?? 0 );
        $completed = (int) ( $index['completed'] ?? 0 );
        $settings = SHAI_Cloud::settings();
        $active = SHAI_Cloud::active();
        $clean = ! empty( $settings['cleaned'] );
        $base = plugins_url( 'assets/', dirname( __DIR__ ) . '/shongshoy-ai.php' );
        wp_enqueue_style( 'shai-cutover', $base . 'cutover.css', array(), Shongshoy_AI::VERSION );
        echo '<section class="shai-transition"><div class="shai-mode"><strong>' . ( $active ? 'Cloudflare Mode · ON' : 'Cloudflare Mode · OFF' ) . '</strong>';
        echo '<span>' . ( $clean ? 'লোকাল ইন্ডেক্স সরানো হয়েছে' : ( $active ? 'লোকাল ইন্ডেক্স বন্ধ' : 'লোকাল ইন্ডেক্স চালু' ) ) . '</span></div>';
        if ( $active && ! empty( $settings['separate_chat'] ) ) {
            echo '<p>Cloudflare AI Search · আলাদা চ্যাট Worker চালু</p>';
        }
        if ( $total ) {
            printf( '<h2>%s / %s <small>AI Search · %s%%</small></h2><progress max="%d" value="%d"></progress>',
                esc_html( number_format_i18n( $completed ) ), esc_html( number_format_i18n( $total ) ), esc_html( number_format( $completed * 100 / $total, 2 ) ), $total, $completed );
            printf( '<p>Worker %s · D1 %d আর্টিকেল · WordPress %d · AI Search ত্রুটি %d</p>', esc_html( $remote['version'] ?? '' ),
                (int) $ready['ready']['articles'], (int) ( $summary['local']['submitted'] ?? 0 ), (int) ( $index['error'] ?? 0 ) );
        }
        $retrieval = $remote['retrieval'] ?? null;
        if ( is_array( $retrieval ) && isset( $retrieval['daily_limit'], $retrieval['monthly_limit'] ) ) {
            $usage = array_column( (array) ( $remote['usage'] ?? array() ), 'used', 'bucket' );
            $ttl = max( 0, (int) ( $retrieval['cache_ttl'] ?? 0 ) );
            printf( '<p>Worker সার্চ · আজ %d / %d · এই মাসে %d / %d (UTC) · R2 বিকল্প অনুসন্ধান %s · ক্যাশ %s</p>',
                (int) ( $usage[ gmdate( 'Y-m-d' ) ] ?? 0 ), (int) $retrieval['daily_limit'],
                (int) ( $usage[ gmdate( 'Y-m' ) ] ?? 0 ), (int) $retrieval['monthly_limit'],
                ! empty( $retrieval['r2_fallback'] ) ? 'চালু' : 'বন্ধ', $ttl ? esc_html( $ttl . ' সেকেন্ড' ) : 'বন্ধ' );
            echo '<p>এই হিসাব Worker-এর সার্চ অনুরোধের। AI Search-এ নতুন লেখা যুক্ত করার কোটা ও মডেলের ব্যবহার আলাদা।</p>';
        }
        if ( isset( $remote['code'] ) ) {
            echo '<p class="shai-alert">Worker · ' . esc_html( $remote['code'] ) . '</p>';
        }
        if ( ! empty( $summary['checked'] ) ) {
            $bytes = $summary['storage']['allocated_bytes'] ?? null;
            echo '<p>' . esc_html( wp_date( 'Y-m-d H:i T', (int) $summary['checked'] ) ) .
                ( is_numeric( $bytes ) ? ' · WordPress AI tables · ' . esc_html( size_format( $bytes, 2 ) ) : '' ) . '</p>';
        }
        if ( self::quota_only( $index ) ) {
            echo '<p class="shai-alert">Cloudflare-এর ফ্রি ingestion token কোটা শেষ। বাদ পড়া ডকুমেন্ট সাধারণ সার্চে পাওয়া নাও যেতে পারে। কোটা ফিরলে Cloudflare-এর পরবর্তী সিঙ্কের পর আবার অবস্থা দেখুন।</p>';
        }
        foreach ( array_slice( (array) ( $index['file_embed_errors'] ?? array() ), 0, 5, true ) as $cause => $count ) {
            echo '<p><code>' . esc_html( SHAI_Text::cut( $cause, 180 ) ) . '</code> × ' . (int) $count . '</p>';
        }
        if ( 'blocked' === $view['state'] && $active && ! $clean && empty( $settings['cleanup_started'] ) ) {
            echo '<p>Cloudflare Mode চালু আছে। পুরোনো লোকাল ইন্ডেক্স মুছে ফেলা হয়নি।</p>';
        }
        if ( $view['message'] ) {
            echo '<p id="shai-cloud-progress" role="status" class="' . ( 'blocked' === $view['state'] ? 'shai-alert' : '' ) . '">' .
                esc_html( $view['message'] . ' ' . $view['code'] ) . '</p>';
        }
        self::form();
        if ( $view['running'] ) {
            wp_enqueue_script( 'shai-cutover', $base . 'cutover.js', array(), Shongshoy_AI::VERSION, true );
            wp_localize_script( 'shai-cutover', 'shaiProgress', array( 'nonce' => wp_create_nonce( 'shai_cloud_progress' ) ) );
            echo '<p>দ্রুত শেষ করতে পেজটি খোলা রাখুন। পেজ বন্ধ করলে সচল WP-Cron কাজ চালাবে।</p>';
            if ( empty( get_option( self::JOB, array() )['cron'] ) ) {
                echo '<p class="shai-alert">WP-Cron শিডিউল হয়নি। কাজ শেষ হওয়া পর্যন্ত এই পেজ খোলা রাখুন।</p>';
            }
            self::button( 'stop_auto', 'স্বয়ংক্রিয় কাজ থামান' );
        } else {
            echo '<p>বর্তমান ইন্ডেক্স যাচাই করে শুধু পরিবর্তিত পোস্ট সিঙ্ক হবে। শুধু কোটা শেষ হলে সর্বোচ্চ ১০টি ডকুমেন্ট ও ০.৫% পর্যন্ত ঘাটতি নিয়ে সীমিত সার্চ চালু হতে পারে।</p>';
            echo '<p><label><input type="checkbox" name="generation_worker" value="saved" ' .
                checked( ! empty( $settings['separate_chat'] ), true, false ) . '> উত্তর তৈরির জন্য আগের চ্যাট Worker ব্যবহার করুন</label><br><code>' .
                esc_html( wp_parse_url( get_option( 'shongshoy_ai_worker_url', '' ), PHP_URL_HOST ) ) . '</code></p>';
            if ( ! $clean ) {
                global $wpdb;
                $reclaim = 0;
                $legacy = array_map( static function ( $suffix ) use ( $wpdb ) {
                    return $wpdb->prefix . 'shai_' . $suffix;
                }, self::INDEX_TABLES );
                foreach ( (array) ( $summary['storage']['tables'] ?? array() ) as $table ) {
                    if ( in_array( $table['name'] ?? '', $legacy, true ) ) {
                        $reclaim += (int) $table['data_bytes'] + (int) $table['index_bytes'];
                    }
                }
                if ( $reclaim ) { echo '<p><strong>পুরোনো লোকাল ইন্ডেক্সের বরাদ্দ · ' . esc_html( size_format( $reclaim, 2 ) ) . '</strong></p>'; }
                echo '<p><label><input type="checkbox"  name="automatic_cleanup" value="verified_backup"> আমার পরীক্ষিত ব্যাকআপ আছে। উপরের সীমার মধ্যে ঘাটতি থাকলেও যাচাই শেষে পুরোনো লোকাল ইন্ডেক্স স্থায়ীভাবে মুছতে চাই।</label></p>';
                echo '<p>টিক না দিলে লোকাল কপি থাকবে। মুছে ফেললে পুরোনো মোডে ফিরতে ব্যাকআপ লাগবে। পোস্ট, সেটিংস, ফিডব্যাক ও সিঙ্কের রেকর্ড থাকবে।</p>';
            }
            echo '<button class="button button-primary button-hero" name="command" value="auto">' .
                ( $active ? 'Cloudflare আবার যাচাই করুন' : 'Cloudflare চালু করুন' ) . '</button> ';
            self::button( 'refresh', 'অবস্থা হালনাগাদ করুন' );
        }
        echo '</form></section>';
    }
}
