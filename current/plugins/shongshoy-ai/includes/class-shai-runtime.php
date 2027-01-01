<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Runtime {
    private static $requests = array();
    public static function table( $name ) {
        global $wpdb;
        if ( ! in_array( $name, array( 'counters', 'leases', 'events', 'daily', 'builds', 'stage', 'stage_terms', 'index_errors' ), true ) ) {
            throw new InvalidArgumentException( 'Invalid runtime table.' );
        }
        return $wpdb->prefix . 'shai_' . $name;
    }

    public static function ready() { return 3 === (int) get_option( 'shai_runtime_schema' ); }

    public static function setup() {
        if ( ! wp_next_scheduled( 'shai_runtime_cleanup' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'shai_runtime_cleanup' ); }
        if ( self::ready() ) { return true; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $definitions = array(
            'counters' => "bucket varchar(191) NOT NULL, used bigint unsigned NOT NULL, expires bigint unsigned NOT NULL, PRIMARY KEY  (bucket), KEY expires (expires)",
            'leases' => "token char(32) NOT NULL, owner char(64) NOT NULL, expires bigint unsigned NOT NULL, PRIMARY KEY  (token), KEY expires (expires)",
            'events' => "id char(24) NOT NULL, stamp bigint unsigned NOT NULL, stage varchar(32) NOT NULL, worker_stage varchar(32) NOT NULL DEFAULT '', code varchar(48) NOT NULL, provider_code int unsigned NULL, status smallint unsigned NOT NULL, duration int unsigned NOT NULL, finish varchar(24) NOT NULL, input_tokens bigint unsigned NULL, output_tokens bigint unsigned NULL, PRIMARY KEY  (id), KEY stamp (stamp)",
            'daily' => "day char(8) NOT NULL, questions int unsigned NOT NULL DEFAULT 0, requests int unsigned NOT NULL DEFAULT 0, success int unsigned NOT NULL DEFAULT 0, failed int unsigned NOT NULL DEFAULT 0, related int unsigned NOT NULL DEFAULT 0, duration bigint unsigned NOT NULL DEFAULT 0, PRIMARY KEY  (day)",
            'builds' => "post_id bigint unsigned NOT NULL, state longtext NOT NULL, updated bigint unsigned NOT NULL, PRIMARY KEY  (post_id)",
            'stage' => "post_id bigint unsigned NOT NULL, ordinal int unsigned NOT NULL, heading text NOT NULL, body mediumtext NOT NULL, PRIMARY KEY  (post_id,ordinal)",
            'stage_terms' => "post_id bigint unsigned NOT NULL, ordinal int unsigned NOT NULL, term_hash binary(16) NOT NULL, weight tinyint unsigned NOT NULL, PRIMARY KEY  (post_id,ordinal,term_hash)",
            'index_errors' => "post_id bigint unsigned NOT NULL, message varchar(500) NOT NULL, stamp bigint unsigned NOT NULL, PRIMARY KEY  (post_id)",
        );
        foreach ( $definitions as $name => $columns ) {
            if ( ! SHAI_Cloud::legacy_allowed() && in_array( $name, array( 'builds', 'stage', 'stage_terms', 'index_errors' ), true ) ) { continue; }
            $table = self::table( $name );
            dbDelta( "CREATE TABLE $table (\n" . str_replace( ', ', ",\n", $columns ) . "\n) ENGINE=InnoDB $charset;" );
            if ( ! SHAI_Schema::verify($name,$table) ) {
                return new WP_Error( 'schema', 'New runtime tables could not be created. Existing index tables were not changed.' );
            }
        }
        update_option( 'shai_runtime_schema', 3, false );
        return true;
    }

    public static function lock( $callback ) {
        global $wpdb;
        $key = 'shai_runtime_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 30 );
        $previous = $wpdb->suppress_errors( true );
        $locked = false;
        try {
            $locked = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $key ) );
            if ( ! $locked ) { return new WP_Error( 'busy', 'Usage accounting is busy. Try again shortly.' ); }
            return $callback();
        } finally {
            if ( $locked ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
            $wpdb->suppress_errors( $previous );
        }
    }

    public static function query( $sql ) {
        global $wpdb;
        if ( false === $wpdb->query( $sql ) ) { throw new RuntimeException( 'Runtime database write failed.' ); }
    }

    public static function owner( $id ) { return hash_hmac( 'sha256', (string) $id, wp_salt( 'auth' ) ); }

    public static function enter( $user, $conversation = '', $meter = true ) {
        if ( ! self::ready() ) { return new WP_Error( 'configuration', 'Usage accounting is not initialized.' ); }
        return self::lock( static function () use ( $user, $conversation, $meter ) {
            global $wpdb;
            $now = time(); $leases = self::table( 'leases' ); $counts = self::table( 'counters' );
            $owner = self::owner( SHAI_Guest::principal($user->ID) );
            $session = hash_hmac( 'sha256', $owner . '|' . SHAI_Guest::session() . '|' . $conversation, wp_salt( 'nonce' ) );
            try {
                self::query( $wpdb->prepare( "DELETE FROM $leases WHERE expires<=%d", $now ) );
                $active = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total,SUM(owner=%s) AS session_count FROM $leases WHERE token LIKE 'r%%'", $session ), ARRAY_A );
                if ( $wpdb->last_error ) { throw new RuntimeException( 'Request accounting unavailable.' ); }
                if ( $active['session_count'] || (int) $active['total'] >= SHAI_Config::get( 'simultaneous' ) ) { return new WP_Error( 'busy', 'Another request is active.' ); }
                $bucket = 'r:' . $owner . ':' . (int) floor( $now / 60 );
                $used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT used FROM $counts WHERE bucket=%s", $bucket ) );
                if ( $wpdb->last_error ) { throw new RuntimeException( 'Request accounting unavailable.' ); }
                $limit=$user->ID?SHAI_Config::get('minute_limit'):min(SHAI_Config::get('minute_limit'),SHAI_Config::get('guest_minute'));
                if ( $meter && $used >= $limit ) { return new WP_Error( 'rate', 'Request limit reached.' ); }
                $token = 'r' . substr( bin2hex( random_bytes( 16 ) ), 0, 31 );
                self::query( 'START TRANSACTION' );
                if ( $meter ) { self::query( $wpdb->prepare( "INSERT INTO $counts (bucket,used,expires) VALUES (%s,%d,%d) ON DUPLICATE KEY UPDATE used=VALUES(used),expires=VALUES(expires)", $bucket, $used + 1, $now + 120 ) ); }
                self::query( $wpdb->prepare( "INSERT INTO $leases (token,owner,expires) VALUES (%s,%s,%d)", $token, $session, $now + 90 ) );
                self::query( 'COMMIT' );
                self::$requests[ $token ] = true;
                return $token;
            } catch ( Throwable $error ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'configuration', 'Request accounting unavailable.' ); }
        } );
    }

    public static function accounting() {
        global $wpdb;
        $day = wp_date( 'Ymd' ); $table = self::table( 'counters' );
        $read = static function ( $key ) use ( $wpdb, $table, $day ) { return (int) $wpdb->get_var( $wpdb->prepare( "SELECT used FROM $table WHERE bucket=%s", 'a:' . $day . ':' . $key ) ); };
        $baseline = get_option( 'shai_accounting_baseline', array() );
        $legacy = ( $baseline['day'] ?? '' ) === $day ? (int) $baseline['reserved'] : 0;
        $reserved = $read( 'reserved' ); $recorded = $read( 'recorded' );
        return array( 'quota_reserved' => self::usage(), 'legacy_reserved' => $legacy, 'legacy_recorded' => ( $baseline['day'] ?? '' ) === $day ? (int) $baseline['recorded'] : 0, 'new_reserved' => $reserved, 'new_recorded' => $recorded, 'new_not_recorded' => max( 0, $reserved - $recorded ), 'unclassified_legacy_gap' => ( $baseline['day'] ?? '' ) === $day ? max( 0, $legacy - (int) $baseline['recorded'] ) : 0, 'untracked_delta' => max( 0, self::usage() - $legacy - $reserved ) );
    }

    public static function accounting_baseline() {
        if ( get_option( 'shai_accounting_baseline', false ) !== false ) { return; }
        global $wpdb;
        $recorded = self::ready() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT requests FROM ' . self::table( 'daily' ) . ' WHERE day=%s', wp_date( 'Ymd' ) ) ) : 0;
        add_option( 'shai_accounting_baseline', array( 'day' => wp_date( 'Ymd' ), 'reserved' => self::usage(), 'recorded' => $recorded ), '', false );
    }

    public static function usage( $id = 0 ) {
        global $wpdb;
        $day = wp_date( 'Ymd' );
        $bucket = $id ? 'u:' . self::owner( $id ) . ':' . $day : 'g:' . $day;
        $value = self::ready() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT used FROM ' . self::table( 'counters' ) . ' WHERE bucket=%s', $bucket ) ) : 0;
        return max( $value, (int) get_transient( $id ? 'shai_u_' . $id . '_' . $day : 'shai_g_' . $day ) );
    }

    public static function reserve( $user, $reuse = '' ) {
        if ( ! self::ready() ) { return new WP_Error( 'configuration', 'Open the Shongshoy AI dashboard to complete the additive migration.' ); }
        return self::lock( static function () use ( $user, $reuse ) {
            global $wpdb;
            $now = time();
            $principal=SHAI_Guest::principal($user->ID);$owner = self::owner($principal);
            $leases = self::table( 'leases' );
            $counts = self::table( 'counters' );
            $day = wp_date( 'Ymd' );
            self::accounting_baseline();
            $global = self::usage();
            $personal = self::usage($principal);
            $guest_bucket='guestpool:'.$day;$guest_used=0;
            if(!$user->ID){$guest_used=(int)$wpdb->get_var($wpdb->prepare("SELECT used FROM $counts WHERE bucket=%s",$guest_bucket));if($guest_used>=SHAI_Config::get('guest_site_daily'))return new WP_Error('site_limit','Guest daily pool reached.');}
            if ( $global >= (int) get_option( 'shongshoy_ai_global_limit', 50 ) ) { return new WP_Error( 'site_limit', 'Site daily limit reached.' ); }
            if ( $personal >= SHAI_Access::limit( $user ) ) { return new WP_Error( 'personal_limit', 'Daily user limit reached.' ); }
            $monthly_limit = SHAI_Cloud::active() ? (int) ( SHAI_Cloud::settings()['monthly_inference'] ?? 1000 ) : 0;
            $month_bucket = 'cf-month:' . wp_date( 'Ym' );
            $monthly = $monthly_limit ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT used FROM $counts WHERE bucket=%s", $month_bucket ) ) : 0;
            if ( $wpdb->last_error ) { return new WP_Error( 'configuration', 'Usage accounting is unavailable.' ); }
            if ( $monthly_limit && $monthly >= $monthly_limit ) { return new WP_Error( 'monthly_limit', 'The monthly site inference limit was reached.' ); }
            $minute = 'm:' . $owner . ':' . (int) floor( $now / 60 );
            $rpm = (int) $wpdb->get_var( $wpdb->prepare( "SELECT used FROM $counts WHERE bucket=%s", $minute ) );
            if ( ! self::$requests && $rpm >= SHAI_Config::get( 'minute_limit' ) ) { return new WP_Error( 'rate', 'Minute limit reached.' ); }
            self::query( $wpdb->prepare( "DELETE FROM $leases WHERE expires<=%d", $now ) );
            if ( $reuse ) {
                if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT token FROM $leases WHERE token=%s AND owner=%s", $reuse, $owner ) ) ) { return new WP_Error( 'busy', 'Request lease expired.' ); }
                $token = $reuse;
            } else {
                if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $leases WHERE token NOT LIKE 'r%'" ) >= SHAI_Config::get( 'simultaneous' ) ) { return new WP_Error( 'busy', 'AI is processing other requests.' ); }
                $token = bin2hex( random_bytes( 16 ) );
            }
            if ( $wpdb->last_error ) { return new WP_Error( 'configuration', 'Usage accounting is unavailable.' ); }
            $expiry = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->getTimestamp() + 86400 * ( (int) SHAI_Config::get( 'counter_days' ) - 1 );
            self::query( 'START TRANSACTION' );
            try {
                $buckets=array('g:'.$day=>$global+1,'u:'.$owner.':'.$day=>$personal+1,$minute=>$rpm+1);if(!$user->ID)$buckets[$guest_bucket]=$guest_used+1;
                foreach ( $buckets as $bucket => $used ) {
                    self::query( $wpdb->prepare( "INSERT INTO $counts (bucket,used,expires) VALUES (%s,%d,%d) ON DUPLICATE KEY UPDATE used=VALUES(used),expires=VALUES(expires)", $bucket, $used, $bucket === $minute ? $now + 120 : $expiry ) );
                }
                if ( $monthly_limit ) {
                    $month_expires = ( new DateTimeImmutable( 'first day of next month midnight', wp_timezone() ) )->getTimestamp() + DAY_IN_SECONDS;
                    self::query( $wpdb->prepare( "INSERT INTO $counts (bucket,used,expires) VALUES (%s,%d,%d) ON DUPLICATE KEY UPDATE used=VALUES(used),expires=VALUES(expires)", $month_bucket, $monthly + 1, $month_expires ) );
                }
                if ( ! $reuse ) { self::query( $wpdb->prepare( "INSERT INTO $leases (token,owner,expires) VALUES (%s,%s,%d)", $token, $owner, $now + 55 ) ); }
                self::query( $wpdb->prepare( "INSERT INTO $counts (bucket,used,expires) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE used=used+1", 'a:' . $day . ':reserved', $expiry ) );
                self::query( 'COMMIT' );
            } catch ( Throwable $error ) {
                $wpdb->query( 'ROLLBACK' );
                return new WP_Error( 'configuration', 'Usage accounting is unavailable.' );
            }
            return $token;
        } );
    }

    public static function release( $token ) {
        global $wpdb;
        $wpdb->delete( self::table( 'leases' ), array( 'token' => $token ), array( '%s' ) );
        unset( self::$requests[ $token ] );
    }

    public static function record( $stage, $code, $status = 0, $duration = 0, $meta = array(), $outcome = 'failed' ) {
        if ( ! self::ready() ) { return ''; }
        global $wpdb;
        $id = is_string( $meta['reference'] ?? null ) && preg_match( '/^[a-f0-9]{24}$/D', $meta['reference'] ) ? $meta['reference'] : bin2hex( random_bytes( 12 ) );
        $safe = static function ( $value, $max ) { return substr( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $value ), 0, $max ); };
        $event = array(
            'id' => $id, 'stamp' => time(), 'stage' => $safe( $stage, 32 ), 'code' => $safe( $code, 48 ),
            'status' => max( 0, (int) $status ), 'duration' => max( 0, (int) $duration ), 'finish' => $safe( $meta['finish'] ?? '', 24 ),
            'worker_stage' => $safe( $meta['stage'] ?? '', 32 ), 'provider_code' => isset( $meta['provider_code'] ) && is_numeric( $meta['provider_code'] ) ? max( 0, (int) $meta['provider_code'] ) : null,
            'input_tokens' => isset( $meta['input_tokens'] ) && is_numeric( $meta['input_tokens'] ) ? max( 0, (int) $meta['input_tokens'] ) : null,
            'output_tokens' => isset( $meta['output_tokens'] ) && is_numeric( $meta['output_tokens'] ) ? max( 0, (int) $meta['output_tokens'] ) : null,
        );
        $wpdb->insert( self::table( 'events' ), $event );
        $extra = array_intersect_key( $meta, array_flip( array( 'valid_citations', 'invalid_citations', 'output_bytes', 'timeout_ms', 'response_byte_limit', 'output_token_limit' ) ) );
        $extra = array_map( 'intval', $extra );
        if ( SHAI_Models::get( $meta['model'] ?? '' ) || isset( SHAI_Providers::catalog()[ $meta['model'] ?? '' ] ) ) { $extra['model'] = $meta['model']; }
        $snapshot = array_merge( $event, $extra, array( 'config' => SHAI_Service::connection_fingerprint() ) );
        if ( in_array( $outcome, array( 'success', 'failed', 'related' ), true ) ) { update_option( 'shai_last_' . ( 'success' === $outcome ? 'success' : 'failure' ), $snapshot, false ); }
        elseif ( 'pending' === $outcome ) { set_transient( 'shai_meta_' . $id, $extra, 300 ); }
        if ( 'inference' === $stage ) {
            $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table( 'counters' ) . ' (bucket,used,expires) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE used=used+1', 'a:' . wp_date( 'Ymd' ) . ':recorded', time() + 7 * DAY_IN_SECONDS ) );
        }
        if ( SHAI_Config::get( 'statistics' ) && 'inference' === $stage ) {
            $table = self::table( 'daily' );
            $wpdb->query( $wpdb->prepare( "INSERT INTO $table (day,requests,success,failed,related,duration) VALUES (%s,1,%d,%d,%d,%d) ON DUPLICATE KEY UPDATE requests=requests+1,success=success+VALUES(success),failed=failed+VALUES(failed),related=related+VALUES(related),duration=duration+VALUES(duration)",
                wp_date( 'Ymd' ), 'success' === $outcome ? 1 : 0, in_array( $outcome, array( 'failed', 'related' ), true ) ? 1 : 0, 'related' === $outcome ? 1 : 0, $event['duration'] ) );
        }
        return $id;
    }

    public static function finalize( $id, $accepted, $failure = 'citation_rejected' ) {
        global $wpdb;
        if ( ! preg_match( '/^[a-f0-9]{24}$/D', $id ) ) { return; }
        $table = self::table( 'events' );
        $event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id=%s", $id ), ARRAY_A );
        if ( ! $event ) { return; }
        $claimed = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::table( 'counters' ) . ' (bucket,used,expires) VALUES (%s,1,%d)', 'f:' . $id, time() + 30 * DAY_IN_SECONDS ) );
        if ( 1 !== $claimed ) { return; }
        if ( ! $accepted ) {
            $event['code'] = in_array( $failure, array( 'citation_rejected', 'incomplete_output', 'unsupported_claim', 'insufficient_evidence', 'needs_clarification' ), true ) ? $failure : 'citation_rejected'; $event['worker_stage'] = 'citations';
            $wpdb->update( $table, array( 'code' => $event['code'], 'worker_stage' => 'citations' ), array( 'id' => $id ) );
        }
        $extra = get_transient( 'shai_meta_' . $id ); delete_transient( 'shai_meta_' . $id );
        update_option( 'shai_last_' . ( $accepted ? 'success' : 'failure' ), array_merge( $event, is_array( $extra ) ? $extra : array(), array( 'config' => SHAI_Service::connection_fingerprint() ) ), false );
        if ( SHAI_Config::get( 'statistics' ) ) {
            $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table( 'daily' ) . ' SET success=success+%d,failed=failed+%d,related=related+%d WHERE day=%s', $accepted ? 1 : 0, $accepted ? 0 : 1, $accepted ? 0 : 1, wp_date( 'Ymd', $event['stamp'] ) ) );
        }
    }

    public static function cleanup( $force = false ) {
        if ( ! self::ready() || ( ! $force && get_transient( 'shai_housekeeping' ) ) ) { return; }
        global $wpdb;
        foreach ( array( 'counters' => array( 'expires', time() ), 'leases' => array( 'expires', time() ), 'events' => array( 'stamp', time() - 86400 * (int) SHAI_Config::get( 'log_days' ) ) ) as $name => $rule ) {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . " WHERE {$rule[0]}<%d LIMIT 2000", $rule[1] ) );
        }
        $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( 'daily' ) . ' WHERE day<%s', wp_date( 'Ymd', time() - 30 * DAY_IN_SECONDS ) ) );
        set_transient( 'shai_housekeeping', 1, HOUR_IN_SECONDS );
        // Database copies can remain after a persistent object cache is enabled.
        // Recheck the expiry in the delete statement and keep live cache entries.
        $timeout_prefix = '_transient_timeout_';
        $names = $wpdb->get_col( $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED)<%d ORDER BY option_name LIMIT 500",
            $wpdb->esc_like( $timeout_prefix . 'shai_' ) . '%', time()
        ) );
        foreach ( (array) $names as $name ) {
            $value = '_transient_' . substr( $name, strlen( $timeout_prefix ) );
            $removed = $wpdb->query( $wpdb->prepare(
                "DELETE timeout, cached FROM {$wpdb->options} timeout LEFT JOIN {$wpdb->options} cached ON cached.option_name=%s
                 WHERE timeout.option_name=%s AND CAST(timeout.option_value AS UNSIGNED)<%d", $value, $name, time()
            ) );
            if ( $removed ) { wp_cache_delete( $name, 'options' ); wp_cache_delete( $value, 'options' ); }
        }
        foreach ( array( 'shai_last_success', 'shai_last_failure' ) as $option ) {
            $last = get_option( $option, array() );
            if ( $last && ( $last['stamp'] ?? 0 ) < time() - DAY_IN_SECONDS * (int) SHAI_Config::get( 'log_days' ) ) { delete_option( $option ); }
        }
    }

    public static function question() {
        if ( ! self::ready() || ! SHAI_Config::get( 'statistics' ) ) { return; }
        global $wpdb;
        $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::table( 'daily' ) . ' (day,questions) VALUES (%s,1) ON DUPLICATE KEY UPDATE questions=questions+1', wp_date( 'Ymd' ) ) );
    }
}
