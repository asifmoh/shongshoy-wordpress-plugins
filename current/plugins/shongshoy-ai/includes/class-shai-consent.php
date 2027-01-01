<?php
defined( 'ABSPATH' ) || exit;

/**
 * Separate review purpose, independent of cookie categories and vendor versions.
 * Optional Pressidium settings-link enhancement was verified against 1.9.2.
 * Verified against upstream 789fb3d138ad7b1d6203a5cc401dbf05f27d3e2f:
 * includes/Client/Cookie_Consent.php has four fixed categories and no config filter.
 * Only documented showSettings/hideSettings and accepted/changed JS events are used.
 * https://github.com/pressidium/pressidium-cookie-consent/wiki/Control-programmatically
 * Browser assertions cannot establish that a genuine human gave consent. This
 * authenticated receipt is our authorization record, not evidence of human identity.
 */
final class SHAI_Consent {
    const PURPOSE = 'shai_review';
    const POLICY = 'shai-review-v1';
    const META = '_shai_review_consent';
    const PENDING = '_shai_review_pending';
    const CLEANUP = '_shai_review_cleanup';
    const SUPPORTED_PRESSIDIUM = '1.9.2';

    public static function init() {
        add_action( 'wp_ajax_shai_review_consent', array( __CLASS__, 'ajax' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
        add_action( 'shai_review_consent_cleanup', array( __CLASS__, 'cleanup' ), 10, 1 );
    }

    public static function available() {
        // This is our separate, explicit purpose. Cookie-plugin versions cannot grant it.
        return true;
    }

    public static function policy() {
        return self::POLICY . '-' . max( (int) SHAI_Config::get( 'feedback_days' ), (int) SHAI_Config::get( 'pending_days' ) );
    }

    private static function session() { return hash_hmac( 'sha256', wp_get_session_token(), wp_salt( 'nonce' ) ); }

    public static function allowed() {
        if ( ! self::available() || ! SHAI_Access::allowed() || ! SHAI_Config::get( 'feedback' ) || ! wp_get_session_token() ) { return false; }
        $id = get_current_user_id();
        $receipt = get_user_meta( $id, self::META, true );
        return ! get_user_meta( $id, self::CLEANUP, true ) && is_array( $receipt )
            && $id === ( $receipt['user'] ?? 0 ) && self::PURPOSE === ( $receipt['purpose'] ?? '' )
            && self::policy() === ( $receipt['policy'] ?? '' ) && true === ( $receipt['granted'] ?? false )
            && ( $receipt['time'] ?? PHP_INT_MAX ) <= time() && ( $receipt['expires'] ?? 0 ) > time()
            && hash_equals( self::session(), (string) ( $receipt['session'] ?? '' ) );
    }

    public static function bootstrap() {
        return array(
            'nonce' => is_user_logged_in() ? wp_create_nonce( 'shai_review_consent' ) : '',
            'purpose' => self::PURPOSE, 'policy' => self::policy(),
            'allowed' => self::allowed(), 'available' => self::available() && (bool) SHAI_Config::get( 'feedback' ),
            'eligible' => SHAI_Access::allowed(), 'mode' => 'separate-purpose',
            'pressidiumVersion' => defined( 'Pressidium\\WP\\CookieConsent\\VERSION' ) ? (string) constant( 'Pressidium\\WP\\CookieConsent\\VERSION' ) : '',
            'supportedPressidiumVersion' => self::SUPPORTED_PRESSIDIUM,
            'scope' => 'current-account-all-sessions',
            'cleanupPending' => (bool) get_user_meta( get_current_user_id(), self::CLEANUP, true ),
            'retentionDays' => max( (int) SHAI_Config::get( 'feedback_days' ), (int) SHAI_Config::get( 'pending_days' ) ),
            'expires' => self::allowed() ? (int) get_user_meta( get_current_user_id(), self::META, true )['expires'] : 0,
        );
    }

    public static function enqueue() {
        if ( ! is_user_logged_in() ) { return; }
        wp_enqueue_script( 'shai-review-consent', plugins_url( '../assets/review-consent.js', __FILE__ ), array(), Shongshoy_AI::VERSION, true );
        // Cached page markup must never carry a session nonce or a granted receipt.
        wp_localize_script( 'shai-review-consent', 'shaiReviewConsentConfig', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'purpose' => self::PURPOSE, 'mode' => 'separate-purpose' ) );
    }

    /** Serialize grants, revocations and review writes for this account. */
    public static function with_lock( $callback, $id = 0 ) {
        $id = $id ?: get_current_user_id();
        if ( ! $id ) { return new WP_Error( 'access', 'Sign in to manage review permission.' ); }
        global $wpdb;
        $key = 'shai_review_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix . '|' . $id ), 0, 40 );
        $previous = $wpdb->suppress_errors( true );
        $locked = false;
        try {
            $locked = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $key ) );
            if ( ! $locked ) { return new WP_Error( 'busy', 'Review settings are busy. Please retry.' ); }
            // A request may have read metadata before waiting for another request's revocation.
            wp_cache_delete( $id, 'user_meta' );
            return $callback();
        } finally {
            if ( $locked ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); }
            $wpdb->suppress_errors( $previous );
        }
    }

    public static function ajax() {
        nocache_headers();
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( array( 'code' => 'method' ), 405 ); }
        if ( ! is_user_logged_in() || ! check_ajax_referer( 'shai_review_consent', 'nonce', false ) ) { wp_send_json_error( array( 'code' => 'access' ), 403 ); }
        $operation = is_string( $_POST['operation'] ?? null ) ? $_POST['operation'] : '';
        // Withdrawal remains possible after role access is removed or Pressidium stops.
        if ( 'withdraw' !== $operation && ! SHAI_Access::allowed() ) { wp_send_json_error( array( 'code' => 'access' ), 403 ); }
        if ( ! in_array( $operation, array( 'status', 'grant', 'withdraw' ), true ) ) { wp_send_json_error( array( 'code' => 'input' ), 400 ); }
        $result = self::with_lock( static function () use ( $operation ) {
            $id = get_current_user_id();
            if ( 'grant' === $operation ) {
                if ( ! self::available() || ! SHAI_Config::get( 'feedback' ) || ! wp_get_session_token()
                    || self::policy() !== ( $_POST['policy'] ?? '' ) || '1' !== ( $_POST['explicit'] ?? '' )
                    ) { return new WP_Error( 'consent', 'Review permission is unavailable or the policy changed.' ); }
                if ( get_user_meta( $id, self::CLEANUP, true ) ) { return new WP_Error( 'busy', 'Withdrawal cleanup is still pending.' ); }
                $receipt = array( 'user' => $id, 'session' => self::session(), 'purpose' => self::PURPOSE,
                    'policy' => self::policy(), 'time' => time(), 'expires' => time() + DAY_IN_SECONDS,
                    'granted' => true, 'source' => 'separate-purpose-browser-assertion', 'grant_id' => bin2hex(random_bytes(16)),
                    'pressidium' => defined('Pressidium\\WP\\CookieConsent\\VERSION') ? (string)constant('Pressidium\\WP\\CookieConsent\\VERSION') : '' );
                update_user_meta( $id, self::META, $receipt );
                if ( get_user_meta( $id, self::META, true ) !== $receipt ) { return new WP_Error( 'storage', 'Review permission could not be recorded.' ); }
            } elseif ( 'withdraw' === $operation ) {
                delete_user_meta( $id, self::META );
                if ( get_user_meta( $id, self::META, true ) ) { return new WP_Error( 'storage', 'Review permission could not be withdrawn.' ); }
                update_user_meta( $id, self::CLEANUP, array( 'cursor' => '' ) );
                $result = self::purge( $id );
                if ( is_wp_error( $result ) ) { return $result; }
            }
            return self::bootstrap();
        } );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'code' => $result->get_error_code() ), 'busy' === $result->get_error_code() ? 409 : 400 ); }
        wp_send_json_success( $result );
    }

    /** Bounded registry also covers persistent object-cache transients. Caller holds account lock. */
    public static function track( $answer_id, $expires ) {
        $id = get_current_user_id();
        $pending = get_user_meta( $id, self::PENDING, true );
        $pending = is_array( $pending ) ? $pending : array();
        foreach ( $pending as $key => $until ) {
            if ( (int) $until <= time() ) { delete_transient( 'shai_answer_' . $key ); unset( $pending[ $key ] ); }
        }
        while ( count( $pending ) >= 64 ) { $key = key( $pending ); delete_transient( 'shai_answer_' . $key ); unset( $pending[ $key ] ); }
        $pending[ $answer_id ] = $expires;
        update_user_meta( $id, self::PENDING, $pending );
        return get_user_meta( $id, self::PENDING, true ) === $pending;
    }

    private static function schedule( $id ) {
        if ( ! wp_next_scheduled( 'shai_review_consent_cleanup', array( $id ) ) ) { wp_schedule_single_event( time() + 30, 'shai_review_consent_cleanup', array( $id ) ); }
    }

    /** Scrub only this account. Legacy option-backed contexts are scanned in bounded batches. */
    private static function purge( $id ) {
        global $wpdb;
        self::schedule( $id );
        $owner = SHAI_Quality::owner( $id );
        if(class_exists('SHAI_Review_Log')&&!SHAI_Review_Log::purge($id))return new WP_Error('storage','Review record cleanup must be retried.');
        if ( 1 === (int) get_option( 'shai_quality_schema' ) ) {
            $table = SHAI_Quality::table();
            if ( false === $wpdb->query( $wpdb->prepare( "UPDATE $table SET payload=NULL,note='',consent=0 WHERE owner=%s AND (consent=1 OR payload IS NOT NULL OR note<>'')", $owner ) ) ) { return new WP_Error( 'storage', 'Review content cleanup must be retried.' ); }
        }
        $pending = get_user_meta( $id, self::PENDING, true );
        foreach ( is_array( $pending ) ? $pending : array() as $key => $until ) {
            if ( preg_match( '/^[a-f0-9]{24}$/D', $key ) ) { delete_transient( 'shai_answer_' . $key ); }
        }
        delete_user_meta( $id, self::PENDING );
        $job = get_user_meta( $id, self::CLEANUP, true );
        $cursor = is_array( $job ) ? (string) ( $job['cursor'] ?? '' ) : '';
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name>%s ORDER BY option_name LIMIT 200", $wpdb->esc_like( '_transient_shai_answer_' ) . '%', $cursor ) );
        if ( $wpdb->last_error ) { return new WP_Error( 'storage', 'Pending review cleanup must be retried.' ); }
        foreach ( $names as $name ) {
            $key = substr( $name, strlen( '_transient_' ) );
            $value = get_transient( $key );
            if ( is_array( $value ) && $owner === ( $value['owner'] ?? '' ) ) { delete_transient( $key ); }
        }
        if ( count( $names ) < 200 ) { delete_user_meta( $id, self::CLEANUP ); }
        else { update_user_meta( $id, self::CLEANUP, array( 'cursor' => end( $names ) ) ); }
        return true;
    }

    public static function cleanup( $id ) {
        $id = absint( $id );
        if ( ! $id || ! get_user_meta( $id, self::CLEANUP, true ) ) { return; }
        $result = self::with_lock( static function () use ( $id ) { return self::purge( $id ); }, $id );
        if ( is_wp_error( $result ) || get_user_meta( $id, self::CLEANUP, true ) ) { self::schedule( $id ); }
    }

    public static function erase_user($id){
        return self::with_lock(static function()use($id){
            delete_user_meta($id,self::META);
            if(get_user_meta($id,self::META,true))return new WP_Error('storage','Review permission could not be withdrawn.');
            update_user_meta($id,self::CLEANUP,array('cursor'=>''));
            return self::purge($id);
        },$id);
    }
}
