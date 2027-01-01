<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Quality {
    const VERIFIED = 'shai_verified';
    const CASE_TYPE = 'shai_eval_case';
    const STATES = array( 'draft', 'pending_review', 'approved', 'needs_reverification', 'archived' );
    const REASONS = array( 'style' => 'Robotic or repetitive', 'context' => 'Lost the conversation thread', 'incorrect' => 'Factually incorrect', 'sources' => 'Wrong or irrelevant sources', 'citations' => 'Missing evidence or citations', 'question' => 'Misunderstood the question', 'incomplete' => 'Incomplete answer', 'apologetics' => 'Unsupported religious defensiveness', 'other' => 'Other' );

    public static function table() { global $wpdb; return $wpdb->prefix . 'shai_feedback'; }
    public static function owner( $id ) { return hash_hmac( 'sha256', (string) $id, (string) get_option( 'shai_feedback_key' ) ); }
    private static function meta_array( $id, $key ) { $value = get_post_meta( $id, $key, true ); return is_array( $value ) ? $value : array(); }

    public static function init() {
        add_action( 'init', array( __CLASS__, 'types' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
        add_action( 'save_post_' . self::VERIFIED, array( __CLASS__, 'save_post' ), 10, 3 );
        add_action( 'save_post_' . self::CASE_TYPE, array( __CLASS__, 'save_post' ), 10, 3 );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'invalidate' ), 110, 1 );
        add_action( 'deleted_post', array( __CLASS__, 'invalidate' ), 110, 1 );
        add_action( 'set_object_terms', array( __CLASS__, 'invalidate' ), 110, 1 );
        add_action( 'wp_ajax_shai_feedback', array( __CLASS__, 'feedback' ) );
        add_action( 'wp_ajax_nopriv_shai_feedback', array( __CLASS__, 'feedback' ) );
        add_action( 'admin_post_shai_quality_action', array( __CLASS__, 'admin_action' ) );
        add_action( 'shai_runtime_cleanup', array( __CLASS__, 'cleanup' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
        add_action( 'deleted_user', array( __CLASS__, 'delete_user_feedback' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_evidence' ) );
        add_action( 'wp_ajax_shai_evidence', array( __CLASS__, 'evidence_request' ) );
    }

    public static function enqueue_evidence( $hook ) {
        $screen = get_current_screen();
        if ( ! current_user_can( 'manage_options' ) || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || self::VERIFIED !== $screen->post_type ) { return; }
        wp_enqueue_script( 'shai-evidence', plugins_url( '../assets/evidence.js', __FILE__ ), array(), Shongshoy_AI::VERSION, true );
    }

    private static function evidence_token( $id, $row ) {
        $identity = array( (int) $id );
        foreach ( array( 'chunk_id', 'post_id', 'ordinal', 'modified', 'fingerprint' ) as $key ) { $identity[] = (string) ( $row[ $key ] ?? '' ); }
        return hash_hmac( 'sha256', wp_json_encode( $identity ), wp_salt( 'nonce' ) );
    }

    public static function evidence_request() {
        nocache_headers();
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 ); }
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( array( 'message' => 'Method not allowed.' ), 405 ); }
        $id = is_string( $_POST['editor_id'] ?? null ) ? absint( $_POST['editor_id'] ) : 0;
        if ( ! check_ajax_referer( 'shai_evidence_' . $id, 'nonce', false ) || self::VERIFIED !== get_post_type( $id ) ) { wp_send_json_error( array( 'message' => 'Permission or security check failed.' ), 403 ); }
        $query = $_POST['query'] ?? '';
        $page = $_POST['page'] ?? '1'; $article = $_POST['article'] ?? '';
        if ( ! is_string( $query ) || strlen( $query ) > 640 || ! is_string( $page ) || ! preg_match( '/^[1-9][0-9]{0,3}$/D', $page ) || (int) $page > 1000 || ! is_string( $article ) || ! preg_match( '/^[0-9]{0,10}$/D', $article ) ) { wp_send_json_error( array( 'message' => 'Invalid search, article or page.' ), 400 ); }
        if ( SHAI_Cloud::active() ) {
            $rows = SHAI_Cloud_Evidence::picker( (int) $article, trim( sanitize_text_field( wp_unslash( $query ) ) ), (int) $page );
            if ( is_wp_error( $rows ) ) { wp_send_json_error( array( 'message' => $rows->get_error_message() ), 503 ); }
            $out = array();
            foreach ( array_slice( $rows, 0, 8, true ) as $row ) {
                $out[] = array_intersect_key( $row, array_flip( array( 'chunk_id', 'post_id', 'ordinal', 'title', 'heading', 'excerpt', 'url' ) ) )
                    + array( 'token' => self::evidence_token( $id, $row ) );
            }
            wp_send_json_success( array( 'rows' => $out, 'page' => (int) $page, 'more' => count( $rows ) > 8 && (int) $page < 1000 ) );
        }
        if ( ! SHAI_Index::ready() ) { wp_send_json_error( array( 'message' => 'The article index is unavailable.' ), 503 ); }
        global $wpdb;
        $types = SHAI_Index::types();
        if ( ! $types ) { wp_send_json_success( array( 'rows' => array(), 'page' => (int) $page, 'more' => false ) ); }
        $chunks = SHAI_Index::table( 'chunks' ); $articles = SHAI_Index::table( 'articles' ); $queue = SHAI_Index::table( 'queue' );
        $in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $where = ''; $args = $types;
        $query = trim( sanitize_text_field( wp_unslash( $query ) ) );
        if ( '' !== $query ) { $like = '%' . $wpdb->esc_like( $query ) . '%'; $where .= ' AND (a.title LIKE %s OR c.heading LIKE %s)'; $args[] = $like; $args[] = $like; }
        if ( '' !== $article && (int) $article ) { $where .= ' AND c.post_id=%d'; $args[] = (int) $article; }
        $args[] = ( (int) $page - 1 ) * 8;
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT c.id FROM $chunks c JOIN $articles a ON a.post_id=c.post_id JOIN {$wpdb->posts} p ON p.ID=c.post_id LEFT JOIN $queue q ON q.post_id=c.post_id WHERE p.post_status='publish' AND p.post_password='' AND p.post_modified_gmt=a.modified AND q.post_id IS NULL AND p.post_type IN ($in)$where ORDER BY c.post_id DESC,c.ordinal,c.id LIMIT 9 OFFSET %d", $args ) );
        if ( $wpdb->last_error ) { wp_send_json_error( array( 'message' => 'Could not read the article index.' ), 503 ); }
        $rows = self::source_rows( array_slice( $ids, 0, 8 ) ); $out = array();
        foreach ( array_slice( $ids, 0, 8 ) as $chunk_id ) {
            if ( ! isset( $rows[ $chunk_id ] ) ) { continue; }
            $row = $rows[ $chunk_id ];
            $out[] = array( 'chunk_id' => (int) $chunk_id, 'post_id' => (int) $row['post_id'], 'ordinal' => (int) $row['ordinal'], 'title' => $row['title'], 'heading' => $row['heading'], 'excerpt' => $row['excerpt'], 'url' => $row['url'], 'token' => self::evidence_token( $id, $row ) );
        }
        wp_send_json_success( array( 'rows' => $out, 'page' => (int) $page, 'more' => count( $ids ) > 8 && (int) $page < 1000 ) );
    }

    public static function setup() {
        if ( ! get_option( 'shai_feedback_key' ) ) { add_option( 'shai_feedback_key', bin2hex( random_bytes( 32 ) ), '', false ); }
        if ( 1 === (int) get_option( 'shai_quality_schema' ) && get_option('shai_quality_verified_062') ) { return true; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table(); $charset = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $table (
id bigint unsigned NOT NULL AUTO_INCREMENT,
answer_id char(24) NOT NULL,
owner char(64) NOT NULL,
vote varchar(8) NOT NULL,
reason varchar(24) NOT NULL DEFAULT '',
status varchar(16) NOT NULL DEFAULT 'pending',
priority varchar(8) NOT NULL DEFAULT 'normal',
consent tinyint unsigned NOT NULL DEFAULT 0,
note text NOT NULL,
payload longtext NULL,
sources text NOT NULL,
created bigint unsigned NOT NULL,
updated bigint unsigned NOT NULL,
expires bigint unsigned NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY answer_owner (answer_id,owner),
KEY status_updated (status,updated),
KEY expires (expires),
KEY owner (owner)
) ENGINE=InnoDB $charset;" );
        if ( !SHAI_Schema::verify('feedback',$table) ) { delete_option('shai_quality_schema'); return new WP_Error( 'quality_schema', 'Quality table migration could not be verified.' ); }
        update_option( 'shai_quality_schema', 1, false );
        update_option('shai_quality_verified_062',1,false);
        return true;
    }

    public static function types() {
        $capabilities = array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'manage_options' );
        foreach ( array( self::VERIFIED => array( 'Verified Answers', 'Verified Answer' ), self::CASE_TYPE => array( 'Evaluation Dataset', 'Evaluation Case' ) ) as $type => $labels ) {
            register_post_type( $type, array( 'labels' => array( 'name' => $labels[0], 'singular_name' => $labels[1], 'add_new_item' => 'Add ' . $labels[1] ), 'public' => false, 'show_ui' => true, 'show_in_menu' => 'shongshoy-ai-overview', 'show_in_rest' => false, 'exclude_from_search' => true, 'capabilities' => $capabilities, 'map_meta_cap' => false, 'supports' => array( 'title', 'editor', 'revisions' ) ) );
        }
    }

    public static function review_context( $question, $data, $sources ) {
        $context = SHAI_Search::json( array( 'question' => $question, 'answer' => $data['answer'], 'language' => $data['language'], 'sources' => $sources ) );
        return is_string( $context ) && strlen( $context ) <= 40000 ? $context : '';
    }

    public static function attach( $question, $data, $matches, $sources ) {
        if ( !is_user_logged_in() || ! SHAI_Config::get( 'feedback' ) || 'cited' !== $data['sources_state'] ) { return $data; }
        $work = static function () use ( $question, $data, $sources ) {
        $id = bin2hex( random_bytes( 12 ) ); $expires = time() + 60 * (int) SHAI_Config::get( 'session_minutes' );
        $owner = self::owner( get_current_user_id() );
        $signature = hash_hmac( 'sha256', $id . '|' . $expires . '|' . $owner . '|' . wp_get_session_token(), wp_salt( 'nonce' ) );
        $refs = array_map( static function ( $source ) { return array_intersect_key( $source, array_flip( array( 'post_id', 'chunk_id', 'id' ) ) ); }, $sources );
        $pending = array( 'owner' => $owner, 'sources' => $refs, 'retention_days' => max( (int) SHAI_Config::get( 'feedback_days' ), (int) SHAI_Config::get( 'pending_days' ) ) );
        $data['feedback'] = array( 'token' => $id . '.' . $expires . '.' . $signature, 'written' => (bool) SHAI_Config::get( 'feedback_text' ), 'retention_days' => max( (int) SHAI_Config::get( 'feedback_days' ), (int) SHAI_Config::get( 'pending_days' ) ) );
        // Keep the review text in the browser until the separate submission checkbox is used.
        $context = self::review_context( $question, $data, $sources );
        if ( $context && class_exists( 'SHAI_Consent' ) ) {
            $data['feedback']['context'] = $context;
            $pending['context_hash'] = hash_hmac( 'sha256', $context, wp_salt( 'nonce' ) );
            $pending['consent_policy'] = SHAI_Consent::policy();
        }
        if ( class_exists( 'SHAI_Consent' ) && ! SHAI_Consent::track( $id, $expires ) ) { unset( $data['feedback'] ); return $data; }
        if ( ! set_transient( 'shai_answer_' . $id, $pending, max( 60, $expires - time() ) ) ) { unset( $data['feedback'] ); }
        return $data;
        };
        $result = class_exists( 'SHAI_Consent' ) ? SHAI_Consent::with_lock( $work ) : $work();
        return is_wp_error( $result ) ? $data : $result;
    }

    public static function submit( $input ) {
        $work = static function () use ( $input ) {
        if ( ! SHAI_Config::get( 'feedback' ) || 1 !== (int) get_option( 'shai_quality_schema' ) ) { return new WP_Error( 'disabled', 'Feedback is unavailable.' ); }
        $token = is_string( $input['token'] ?? null ) ? $input['token'] : '';
        if ( ! preg_match( '/^([a-f0-9]{24})\.(\d{10})\.([a-f0-9]{64})$/D', $token, $parts ) || (int) $parts[2] <= time() || (int) $parts[2] > time() + HOUR_IN_SECONDS ) { return new WP_Error( 'expired', 'Feedback permission expired. Start a new question.' ); }
        $owner = self::owner( get_current_user_id() );
        $expected = hash_hmac( 'sha256', $parts[1] . '|' . $parts[2] . '|' . $owner . '|' . wp_get_session_token(), wp_salt( 'nonce' ) );
        if ( ! hash_equals( $expected, $parts[3] ) ) { return new WP_Error( 'access', 'Invalid feedback permission.' ); }
        $answer = get_transient( 'shai_answer_' . $parts[1] );
        if ( ! is_array( $answer ) || $answer['owner'] !== $owner ) { return new WP_Error( 'expired', 'Feedback context expired.' ); }
        $vote = is_string( $input['vote'] ?? null ) ? $input['vote'] : '';
        $reason = is_string( $input['reason'] ?? null ) ? $input['reason'] : '';
        if ( ! in_array( $vote, array( 'up', 'down', 'report' ), true ) || ( 'up' !== $vote && ! isset( self::REASONS[ $reason ] ) ) ) { return new WP_Error( 'input', 'Choose a valid feedback reason.' ); }
        $consent = '1' === (string) ( is_scalar( $input['consent'] ?? null ) ? $input['consent'] : '' );
        $note = is_string( $input['note'] ?? null ) ? SHAI_Text::cut( sanitize_textarea_field( $input['note'] ), 1200 ) : '';
        if ( $consent && ( ! class_exists( 'SHAI_Consent' ) || ! SHAI_Consent::allowed() ) ) { return new WP_Error( 'consent', 'Enable the separate central AI review permission first.' ); }
        if ( $note && ( ! $consent || ! SHAI_Config::get( 'feedback_text' ) ) ) { return new WP_Error( 'consent', 'Written feedback needs explicit review permission.' ); }
        $refs = array_map( static function ( $source ) { return array_intersect_key( $source, array_flip( array( 'post_id', 'chunk_id', 'id' ) ) ); }, $answer['sources'] );
        $payload = null;
        if ( $consent ) {
            $context = is_string( $input['context'] ?? null ) ? $input['context'] : '';
            if ( strlen( $context ) > 40000 ) { return new WP_Error( 'input', 'Review context exceeds the storage budget.' ); }
            if ( ! $context || empty( $answer['context_hash'] ) || SHAI_Consent::policy() !== ( $answer['consent_policy'] ?? '' )
                || ! hash_equals( $answer['context_hash'], hash_hmac( 'sha256', $context, wp_salt( 'nonce' ) ) ) ) { return new WP_Error( 'consent', 'Review context is unavailable. Ask a fresh question after enabling review permission.' ); }
            $decoded = json_decode( $context, true );
            if ( ! is_array( $decoded ) || array_diff( array( 'question', 'answer', 'language', 'sources' ), array_keys( $decoded ) ) ) { return new WP_Error( 'input', 'Invalid review context.' ); }
            $payload = SHAI_Search::json( array_intersect_key( $decoded, array_flip( array( 'question', 'answer', 'language', 'sources' ) ) ) );
        }
        global $wpdb;
        $table = self::table(); $now = time();
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT id,expires FROM $table WHERE answer_id=%s AND owner=%s", $parts[1], $owner ), ARRAY_A );
        $id = (int) ( $existing['id'] ?? 0 );
        $row = array( 'answer_id' => $parts[1], 'owner' => $owner, 'vote' => $vote, 'reason' => 'up' === $vote ? '' : $reason, 'consent' => $consent ? 1 : 0, 'note' => $note, 'payload' => $payload, 'sources' => SHAI_Search::json( $refs ), 'status' => 'pending', 'priority' => 'normal', 'updated' => $now );
        $row['expires'] = min( $existing['expires'] ?? PHP_INT_MAX, $now + DAY_IN_SECONDS * max( 1, (int) $answer['retention_days'] ) );
        if ( $id ) { $ok = $wpdb->update( $table, $row, array( 'id' => $id ) ); }
        else { $row['created'] = $now; $ok = $wpdb->insert( $table, $row ); }
        return false === $ok ? new WP_Error( 'storage', 'Feedback could not be saved.' ) : true;
        };
        return class_exists( 'SHAI_Consent' ) ? SHAI_Consent::with_lock( $work ) : $work();
    }

    public static function feedback() {
        if(!is_user_logged_in())SHAI_Service::error('access',403);
        SHAI_Service::guard();
        $lease = SHAI_Runtime::enter( wp_get_current_user(), 'feedback' );
        if ( is_wp_error( $lease ) ) { wp_send_json_error( array( 'code' => $lease->get_error_code() ), 429 ); }
        try { $result = self::submit( wp_unslash( $_POST ) ); }
        finally { SHAI_Runtime::release( $lease ); }
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'code' => $result->get_error_code() ), 400 ); }
        wp_send_json_success( array( 'saved' => true ) );
    }

    public static function source_rows( $ids ) {
        global $wpdb;
        $ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 8 );
        if ( ! $ids ) { return array(); }
        if ( SHAI_Cloud::active() ) { return SHAI_Cloud_Evidence::source_rows( $ids ); }
        $chunks = SHAI_Index::table( 'chunks' ); $articles = SHAI_Index::table( 'articles' ); $queue = SHAI_Index::table( 'queue' );
        $in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id AS chunk_id,c.ordinal,c.post_id,c.heading,c.body,a.modified,a.fingerprint FROM $chunks c JOIN $articles a ON a.post_id=c.post_id JOIN {$wpdb->posts} p ON p.ID=c.post_id LEFT JOIN $queue q ON q.post_id=c.post_id WHERE c.id IN ($in) AND p.post_status='publish' AND p.post_password='' AND p.post_modified_gmt=a.modified AND q.post_id IS NULL", $ids ), ARRAY_A );
        if ( $wpdb->last_error ) { return array(); }
        $out = array();
        foreach ( $rows as $row ) {
            $row['excerpt'] = SHAI_Text::cut( $row['body'], 420 );
            $public = SHAI_Search::public_matches( array( $row ) );
            if ( isset( $public[ $row['post_id'] ] ) ) { $row['url'] = $public[ $row['post_id'] ]['url']; $row['title'] = $public[ $row['post_id'] ]['title']; $out[ (int) $row['chunk_id'] ] = $row; }
        }
        return $out;
    }

    public static function save_entry( $id, $input ) {
        $language = in_array( $input['language'] ?? '', array( 'bn', 'en' ), true ) ? $input['language'] : 'bn';
        $question = SHAI_Text::cut( sanitize_textarea_field( is_string( $input['question'] ?? null ) ? $input['question'] : '' ), 6000 );
        $aliases = is_string( $input['aliases'] ?? null ) ? array_slice( array_values( array_filter( array_map( 'sanitize_text_field', explode( "\n", $input['aliases'] ) ) ) ), 0, 20 ) : array();
        $state = in_array( $input['state'] ?? '', self::STATES, true ) ? $input['state'] : 'draft';
        $ids = preg_split( '/[\s,]+/', is_string( $input['chunks'] ?? null ) ? $input['chunks'] : '', -1, PREG_SPLIT_NO_EMPTY );
        $wanted = array_unique( array_filter( array_map( 'absint', $ids ) ) );
        if ( count( $wanted ) > 8 ) { return new WP_Error( 'evidence', 'Select no more than eight evidence chunks.' ); }
        $rows = self::source_rows( $wanted );
        $saved = array();
        foreach ( self::meta_array( $id, '_shai_evidence' ) as $ref ) { if ( is_array( $ref ) && isset( $ref['chunk_id'] ) ) { $saved[ (int) $ref['chunk_id'] ] = $ref; } }
        if ( SHAI_Cloud::active() ) {
            $rows += SHAI_Cloud_Evidence::revalidate( array_values( array_intersect_key( $saved, array_flip( $wanted ) ) ) );
        }
        $tokens = null;
        if ( array_key_exists( 'evidence_tokens', $input ) ) {
            $tokens = is_string( $input['evidence_tokens'] ) && strlen( $input['evidence_tokens'] ) <= 4096 ? json_decode( $input['evidence_tokens'], true ) : null;
            if ( ! is_array( $tokens ) ) { return new WP_Error( 'evidence', 'Evidence selection could not be verified. Reload the editor.' ); }
        }
        foreach ( $rows as $chunk_id => $row ) {
            // Bind editor choices to the exact snapshot shown, including across reindexing.
            $token = null !== $tokens ? ( $tokens[ $chunk_id ] ?? '' ) : ( isset( $saved[ $chunk_id ] ) ? self::evidence_token( $id, $saved[ $chunk_id ] ) : self::evidence_token( $id, $row ) );
            if ( ! is_string( $token ) || ! hash_equals( self::evidence_token( $id, $row ), $token ) ) { unset( $rows[ $chunk_id ] ); }
        }
        $valid = $question && strlen( wp_strip_all_tags( get_post_field( 'post_content', $id ) ) ) > 10 && $rows && count( $rows ) === count( $wanted );
        if ( 'approved' === $state && ! $valid ) { return new WP_Error( 'evidence', 'Approval requires a question, corrected answer and current public evidence chunks.' ); }
        $refs = array();
        foreach ( $wanted as $chunk_id ) {
            // Stale choices remain visible until an administrator explicitly removes them.
            $row = $rows[ $chunk_id ] ?? $saved[ $chunk_id ] ?? array( 'chunk_id' => $chunk_id, 'heading' => 'Unavailable evidence', 'excerpt' => '' );
            unset( $row['body'] ); $refs[] = $row;
        }
        update_post_meta( $id, '_shai_question', $question ); update_post_meta( $id, '_shai_language', $language );
        update_post_meta( $id, '_shai_aliases', array_map( static function ( $text ) { return SHAI_Text::cut( $text, 1000 ); }, $aliases ) );
        update_post_meta( $id, '_shai_verified_status', $state ); update_post_meta( $id, '_shai_evidence', $refs );
        update_post_meta( $id, '_shai_references', SHAI_Text::cut( sanitize_textarea_field( is_string( $input['references'] ?? null ) ? $input['references'] : '' ), 2000 ) );
        delete_post_meta( $id, '_shai_verified_source' );
        foreach ( array_unique( array_column( $refs, 'post_id' ) ) as $post_id ) { add_post_meta( $id, '_shai_verified_source', (int) $post_id ); }
        $history = self::meta_array( $id, '_shai_review_history' );
        $history[] = array( 'time' => time(), 'administrator' => get_current_user_id(), 'state' => $state, 'answer_hash' => hash( 'sha256', get_post_field( 'post_content', $id ) ), 'chunks' => array_keys( $rows ) );
        update_post_meta( $id, '_shai_review_history', array_slice( $history, -20 ) );
        self::lookup();
        return true;
    }

    public static function live_evidence( $id ) {
        global $wpdb;
        if ( get_post_type( $id ) !== self::VERIFIED || 'approved' !== get_post_meta( $id, '_shai_verified_status', true ) || in_array( get_post_status( $id ), array( 'trash', 'auto-draft' ), true ) ) { return array(); }
        $history = self::meta_array( $id, '_shai_review_history' );
        $review = end( $history );
        if ( ! is_array( $review ) || 'approved' !== ( $review['state'] ?? '' ) || ! hash_equals( (string) ( $review['answer_hash'] ?? '' ), hash( 'sha256', get_post_field( 'post_content', $id ) ) ) ) { return array(); }
        $saved = self::meta_array( $id, '_shai_evidence' ); $ids = array();
        if ( SHAI_Cloud::active() ) {
            $evidence = SHAI_Cloud_Evidence::revalidate( $saved );
            return count( $evidence ) === count( $saved ) ? $evidence : array();
        }
        foreach ( $saved as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['post_id'], $row['ordinal'], $row['fingerprint'] ) ) { return array(); }
            $chunk = $wpdb->get_var( $wpdb->prepare( 'SELECT c.id FROM ' . SHAI_Index::table( 'chunks' ) . ' c JOIN ' . SHAI_Index::table( 'articles' ) . ' a ON a.post_id=c.post_id WHERE c.post_id=%d AND c.ordinal=%d AND a.fingerprint=%s', $row['post_id'], $row['ordinal'], $row['fingerprint'] ) );
            if ( ! $chunk ) { return array(); }
            $ids[] = (int) $chunk;
        }
        $rows = self::source_rows( $ids );
        return count( $rows ) === count( $saved ) ? $rows : array();
    }

    public static function lookup() {
        $entries = get_posts( array( 'post_type' => self::VERIFIED, 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'numberposts' => 500, 'meta_key' => '_shai_verified_status', 'meta_value' => 'approved', 'fields' => 'ids' ) );
        $lookup = array();
        foreach ( $entries as $id ) { $lookup[] = array( 'id' => $id, 'language' => get_post_meta( $id, '_shai_language', true ), 'phrases' => array_merge( array( get_post_meta( $id, '_shai_question', true ) ), (array) get_post_meta( $id, '_shai_aliases', true ) ) ); }
        update_option( 'shai_verified_lookup', $lookup, false );
    }

    public static function exact_answer( $question, $language ) {
        if ( ! SHAI_Config::get( 'verified_retrieval' ) ) { return null; }
        $wanted = SHAI_Text::normalize( $question );
        if ( $wanted === '' ) { return null; }
        $matches = array();
        foreach ( (array) get_option( 'shai_verified_lookup', array() ) as $entry ) {
            if ( $language !== ( $entry['language'] ?? '' ) ) { continue; }
            foreach ( (array) ( $entry['phrases'] ?? array() ) as $phrase ) {
                if ( $wanted === SHAI_Text::normalize( $phrase ) ) { $matches[ (int) $entry['id'] ] = true; break; }
            }
        }
        if ( count( $matches ) !== 1 ) { return null; }
        $id = (int) key( $matches );
        $evidence = self::live_evidence( $id );
        $text = trim( wp_strip_all_tags( get_post_field( 'post_content', $id ) ) );
        if ( ! $evidence || ! $text || strlen( $text ) > (int) SHAI_Config::get( 'response_length' ) ) { return null; }
        return array( 'text' => $text, 'evidence' => $evidence );
    }

    public static function hints( $question ) {
        if ( ! SHAI_Config::get( 'verified_retrieval' ) ) { return array(); }
        $normal = SHAI_Text::normalize( $question ); $tokens = array_unique( SHAI_Text::tokens( $question ) );
        $matches = array();
        foreach ( (array) get_option( 'shai_verified_lookup', array() ) as $entry ) {
            foreach ( $entry['phrases'] as $phrase ) {
                $words = array_unique( SHAI_Text::tokens( $phrase ) );
                $similarity = count( array_intersect( $tokens, $words ) ) / max( 1, count( $tokens ), count( $words ) );
                if ( $normal === SHAI_Text::normalize( $phrase ) || ( count( $words ) >= 2 && $similarity >= 0.85 ) ) { $matches[ $entry['id'] ] = max( $matches[ $entry['id'] ] ?? 0, $similarity ); }
            }
        }
        arsort( $matches ); $rows = array();
        foreach ( array_slice( array_keys( $matches ), 0, 3 ) as $id ) {
            $evidence = self::live_evidence( $id );
            if ( ! $evidence ) { if ( ! SHAI_Cloud::active() && get_post_type( $id ) === self::VERIFIED ) { update_post_meta( $id, '_shai_verified_status', 'needs_reverification' ); } continue; }
            $rows += $evidence;
        }
        return $rows;
    }

    public static function invalidate( $post_id ) {
        if ( ! SHAI_Config::get( 'freshness_checks' ) ) { return; }
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} s JOIN {$wpdb->postmeta} r ON r.post_id=s.post_id SET s.meta_value='needs_reverification' WHERE s.meta_key='_shai_verified_status' AND s.meta_value='approved' AND r.meta_key='_shai_verified_source' AND r.meta_value=%s", (string) $post_id ) );
        if ( $wpdb->rows_affected ) {
            $ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_shai_verified_source' AND meta_value=%s", (string) $post_id ) );
            foreach ( $ids as $id ) { clean_post_cache( $id ); update_post_meta( $id, '_shai_invalidated_at', time() ); update_post_meta( $id, '_shai_invalidated_source', (int) $post_id ); }
        }
    }

    public static function boxes() {
        add_meta_box( 'shai-evidence', 'Question & Evidence', array( __CLASS__, 'box' ), array( self::VERIFIED, self::CASE_TYPE ), 'normal', 'high' );
    }

    private static function evidence_box( $id, $refs ) {
        $current = SHAI_Cloud::active() ? SHAI_Cloud_Evidence::revalidate( $refs ) : self::source_rows( array_column( $refs, 'chunk_id' ) );
        $tokens = array();
        echo '<div id="shai-evidence-picker" style="overflow-wrap:anywhere" data-editor="' . (int) $id . '" data-nonce="' . esc_attr( wp_create_nonce( 'shai_evidence_' . $id ) ) . '"><h3>Selected evidence <span class="shai-evidence-count"></span></h3><ul class="shai-evidence-selected">';
        foreach ( $refs as $ref ) {
            $chunk_id = (int) ( $ref['chunk_id'] ?? 0 );
            $token = self::evidence_token( $id, $ref ); $tokens[ $chunk_id ] = $token;
            $row = $current[ $chunk_id ] ?? null;
            $fresh = $row && hash_equals( self::evidence_token( $id, $row ), $token );
            echo '<li data-chunk="' . $chunk_id . '" data-token="' . esc_attr( $token ) . '"><strong>' . esc_html( $ref['title'] ?? ( $fresh ? $row['title'] : 'Article ' . (int) ( $ref['post_id'] ?? 0 ) ) ) . '</strong><p>' . esc_html( $ref['heading'] ?? '' ) . '</p><p>' . esc_html( $ref['excerpt'] ?? '' ) . '</p><p><code>Chunk ' . $chunk_id . '</code> <strong>' . ( $fresh ? 'Current' : 'Stale / unavailable - not valid for approval' ) . '</strong></p>';
            if ( $fresh ) { echo '<a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener noreferrer">View article</a> '; }
            echo '<button type="button" class="button shai-evidence-remove" aria-label="Remove chunk ' . $chunk_id . '" title="Remove chunk ' . $chunk_id . '" hidden><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button><hr></li>';
        }
        echo '</ul><input type="hidden" name="shai_chunks" value="' . esc_attr( implode( ', ', array_column( $refs, 'chunk_id' ) ) ) . '"><input type="hidden" name="shai_evidence_tokens" value="' . esc_attr( wp_json_encode( (object) $tokens ) ) . '"><noscript><p>Evidence picker unavailable without JavaScript.</p></noscript>';
        echo '<div class="shai-evidence-browser" hidden><h3>Indexed evidence</h3><p><label for="shai-evidence-query">Article title or section heading</label><input id="shai-evidence-query" type="search" class="widefat" maxlength="160"></p><p><label for="shai-evidence-article">Article ID</label> <input id="shai-evidence-article" type="number" min="1" max="9999999999" step="1"> <button type="button" class="button shai-evidence-search"><span class="dashicons dashicons-search" aria-hidden="true"></span> Search</button></p><p class="shai-evidence-status" role="status" aria-live="polite"></p><ul class="shai-evidence-results"></ul><p><button type="button" class="button shai-evidence-prev" aria-label="Previous evidence page" title="Previous evidence page" disabled><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></button> <span class="shai-evidence-page"></span> <button type="button" class="button shai-evidence-next" aria-label="Next evidence page" title="Next evidence page" disabled><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button></p></div></div>';
    }

    public static function box( $post ) {
        wp_nonce_field( 'shai_quality_save', 'shai_quality_nonce' );
        $question = get_post_meta( $post->ID, '_shai_question', true ); $language = get_post_meta( $post->ID, '_shai_language', true );
        echo '<p><label>Question<textarea name="shai_question" rows="3" class="widefat" maxlength="2000">' . esc_textarea( $question ) . '</textarea></label></p><p><label>Language <select name="shai_language"><option value="bn" ' . selected( $language, 'bn', false ) . '>বাংলা</option><option value="en" ' . selected( $language, 'en', false ) . '>English</option></select></label></p>';
        if ( self::VERIFIED === $post->post_type ) {
            $state = get_post_meta( $post->ID, '_shai_verified_status', true ) ?: 'draft';
            echo '<p><label>Review status <select name="shai_state">';
            foreach ( self::STATES as $value ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $state, $value, false ) . '>' . esc_html( ucwords( str_replace( '_', ' ', $value ) ) ) . '</option>'; }
            echo '</select></label></p><p><label>Equivalent questions<textarea class="widefat" name="shai_aliases" rows="4">' . esc_textarea( implode( "\n", (array) get_post_meta( $post->ID, '_shai_aliases', true ) ) ) . '</textarea></label></p>';
            $refs = array_filter( self::meta_array( $post->ID, '_shai_evidence' ), 'is_array' );
            self::evidence_box( $post->ID, $refs );
            echo '<p><label>Quran / Hadith / historical references<textarea class="widefat" name="shai_references" rows="3">' . esc_textarea( get_post_meta( $post->ID, '_shai_references', true ) ) . '</textarea></label></p>';
            $proposals = get_post_meta( $post->ID, '_shai_imported_evidence', true );
            if ( $proposals ) { echo '<details><summary>Imported evidence proposals · not approved</summary><pre class="shai-indexed-passage">' . esc_html( wp_json_encode( $proposals, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>'; }
            echo '<details><summary>Review history</summary><pre>' . esc_html( wp_json_encode( get_post_meta( $post->ID, '_shai_review_history', true ), JSON_PRETTY_PRINT ) ) . '</pre></details>';
        } else {
            echo '<p><label>Expected article IDs<input class="widefat" name="shai_expected" value="' . esc_attr( implode( ', ', (array) get_post_meta( $post->ID, '_shai_expected', true ) ) ) . '"></label></p>';
        }
    }

    public static function save_post( $id, $post, $update ) {
        if ( ! current_user_can( 'manage_options' ) || wp_is_post_revision( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! is_string( $_POST['shai_quality_nonce'] ?? null ) || ! wp_verify_nonce( $_POST['shai_quality_nonce'], 'shai_quality_save' ) ) { return; }
        $input = array();
        foreach ( array( 'question', 'language', 'aliases', 'chunks', 'evidence_tokens', 'references', 'state', 'expected' ) as $key ) { $value = $_POST[ 'shai_' . $key ] ?? ''; $input[ $key ] = is_string( $value ) ? wp_unslash( $value ) : ''; }
        if ( self::VERIFIED === $post->post_type ) {
            $result = self::save_entry( $id, $input );
            if ( is_wp_error( $result ) ) { update_post_meta( $id, '_shai_verified_status', 'needs_reverification' ); set_transient( 'shai_quality_notice_' . get_current_user_id(), $result->get_error_message(), 120 ); }
        } else {
            update_post_meta( $id, '_shai_question', SHAI_Text::cut( sanitize_textarea_field( $input['question'] ), 6000 ) );
            update_post_meta( $id, '_shai_language', 'en' === $input['language'] ? 'en' : 'bn' );
            update_post_meta( $id, '_shai_expected', array_slice( array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $input['expected'] ) ) ) ) ), 0, 20 ) );
        }
    }

    public static function notice() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $key = 'shai_quality_notice_' . get_current_user_id(); $notice = get_transient( $key );
        if ( $notice ) { delete_transient( $key ); echo '<div class="notice notice-warning"><p>' . esc_html( $notice ) . '</p></div>'; }
    }

    private static function form( $command ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="shai_quality_action"><input type="hidden" name="command" value="' . esc_attr( $command ) . '">';
        wp_nonce_field( 'shai_quality_action' );
    }

    public static function render( $page ) {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        if ( 1 !== (int) get_option( 'shai_quality_schema' ) ) { echo '<p>Quality storage has not been initialized. Existing chat settings and index were retained.</p>'; return; }
        if ( 'learning' === $page ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="shai-control-form"><input type="hidden" name="action" value="shai_dashboard_save"><input type="hidden" name="group" value="learning">';
            wp_nonce_field( 'shai_dashboard_save' );
            foreach ( array( 'feedback' => 'Answer feedback', 'feedback_text' => 'Optional written feedback with consent', 'verified_retrieval' => 'Approved evidence retrieval hints', 'quality_analytics' => 'Quality analytics', 'freshness_checks' => 'Proactive source-change invalidation' ) as $key => $label ) {
                echo '<p><label><input type="hidden" name="config[' . esc_attr( $key ) . ']" value="0"><input type="checkbox" name="config[' . esc_attr( $key ) . ']" value="1" ' . checked( SHAI_Config::get( $key ), 1, false ) . '> ' . esc_html( $label ) . '</label></p>';
            }
            foreach ( array( 'verified_weight' => array( 'Maximum evidence relevance bonus', 0, 0.2, 0.01 ), 'feedback_days' => array( 'Reviewed feedback retention days', 1, 90, 1 ), 'pending_days' => array( 'Pending feedback retention days', 1, 180, 1 ) ) as $key => $field ) {
                echo '<p><label>' . esc_html( $field[0] ) . ' <input type="number" name="config[' . esc_attr( $key ) . ']" min="' . (float) $field[1] . '" max="' . (float) $field[2] . '" step="' . (float) $field[3] . '" value="' . esc_attr( SHAI_Config::get( $key ) ) . '"></label></p>';
            }
            submit_button( 'Save changes' ); echo '</form>';
            foreach ( array( 'export' => 'Export approved knowledge', 'lookup' => 'Refresh verified lookup', 'clear_reviewed' => 'Delete resolved feedback' ) as $command => $label ) { self::form( $command ); submit_button( $label, 'secondary' ); echo '</form>'; }
            self::form( 'import' ); echo '<p><label>Knowledge JSON<textarea name="records" rows="5" class="large-text" maxlength="500000" required></textarea></label></p>'; submit_button( 'Import as drafts', 'secondary' ); echo '</form>';
            echo '<p>Feedback without review consent stores only a rating, category and source references. With explicit consent, the selected question, answer, source excerpts and comment may be retained for up to ' . max( (int) SHAI_Config::get( 'feedback_days' ), (int) SHAI_Config::get( 'pending_days' ) ) . ' days. Votes do not approve knowledge. Public evidence is revalidated on every use.</p>';
            return;
        }
        if ( 'quality' === $page ) {
            if ( ! SHAI_Config::get( 'quality_analytics' ) ) { echo '<p>Quality analytics disabled.</p>'; return; }
            global $wpdb;
            $votes = $wpdb->get_results( 'SELECT vote,COUNT(*) AS total FROM ' . self::table() . ' GROUP BY vote', ARRAY_A );
            $failures = $wpdb->get_results( "SELECT code,COUNT(*) AS total FROM " . SHAI_Runtime::table( 'events' ) . " WHERE code NOT IN ('ok','no_match') GROUP BY code ORDER BY total DESC LIMIT 12", ARRAY_A );
            $no_matches = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . SHAI_Runtime::table( 'events' ) . " WHERE code='no_match'" );
            $reasons = $wpdb->get_results( "SELECT reason,COUNT(*) AS total FROM " . self::table() . " WHERE reason<>'' GROUP BY reason ORDER BY total DESC", ARRAY_A );
            $today = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SHAI_Runtime::table( 'daily' ) . ' WHERE day=%s', wp_date( 'Ymd' ) ), ARRAY_A ) ?: array();
            echo '<h2>Operational results · today</h2><dl class="shai-kb-detail">';
            $requests = (int) ( $today['requests'] ?? 0 );
            foreach ( array( 'Questions' => $today['questions'] ?? 0, 'Accepted AI answers' => $today['success'] ?? 0, 'Failed inference attempts' => $today['failed'] ?? 0, 'Average attempt latency' => $requests ? round( $today['duration'] / $requests ) . ' ms' : 'Not measured', 'Failure rate' => $requests ? round( 100 * $today['failed'] / $requests, 1 ) . '%' : 'Not measured' ) as $name => $value ) { echo '<div><dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>'; }
            echo '</dl><h2>Subjective user feedback · retained records</h2>';
            foreach ( $votes as $vote ) { echo '<p>' . esc_html( $vote['vote'] ) . ': ' . (int) $vote['total'] . '</p>'; }
            if ( ! $votes ) { echo '<p>No feedback recorded.</p>'; }
            echo '<h2>Reported categories</h2>';
            foreach ( $reasons as $reason ) { echo '<p>' . esc_html( self::REASONS[ $reason['reason'] ] ?? $reason['reason'] ) . ': ' . (int) $reason['total'] . '</p>'; }
            echo '<h2>Recorded technical failures · diagnostic retention window</h2>';
            foreach ( $failures as $failure ) { echo '<p>' . esc_html( $failure['code'] ) . ': ' . (int) $failure['total'] . '</p>'; }
            echo '<p>Questions without current matching evidence: ' . $no_matches . '</p>';
            echo '<h2>Verified knowledge</h2>';
            foreach ( self::STATES as $state ) {
                $count = new WP_Query( array( 'post_type' => self::VERIFIED, 'post_status' => array( 'publish', 'private', 'draft', 'pending' ), 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_shai_verified_status', 'meta_value' => $state ) );
                echo '<p>' . esc_html( ucwords( str_replace( '_', ' ', $state ) ) ) . ': ' . (int) $count->found_posts . '</p>';
            }
            echo '<p>Factual accuracy: human-reviewed evaluation results only. Citation validity and user approval are not factual proof.</p>';
            $versions = array();
            foreach ( (array) get_option( 'shai_evaluation_runs', array() ) as $run ) {
                $key = $run['plugin']; $versions[ $key ] = $versions[ $key ] ?? array( 'runs' => 0, 'retrieval_pass' => 0, 'reviewed' => 0, 'factual_pass' => 0 );
                ++$versions[ $key ]['runs']; if ( 'pass' === $run['retrieval'] ) { ++$versions[ $key ]['retrieval_pass']; }
                if ( 'unreviewed' !== $run['factual_accuracy'] ) { ++$versions[ $key ]['reviewed']; if ( 'pass' === $run['factual_accuracy'] ) { ++$versions[ $key ]['factual_pass']; } }
            }
            echo '<h2>Observed evaluation runs by version</h2>';
            foreach ( $versions as $version => $metrics ) { echo '<p>' . esc_html( $version ) . ': ' . (int) $metrics['runs'] . ' runs · retrieval pass ' . (int) $metrics['retrieval_pass'] . ' · human factual pass ' . (int) $metrics['factual_pass'] . ' / ' . (int) $metrics['reviewed'] . ' reviewed</p>'; }
            return;
        }
        if ( 'evaluation' === $page ) { self::evaluation_page(); return; }
        self::feedback_page();
    }

    private static function feedback_page() {
        global $wpdb;
        $page = max( 1, min( 100000, absint( is_scalar( $_GET['paged'] ?? null ) ? $_GET['paged'] : 1 ) ) );
        $filter = is_string( $_GET['review_status'] ?? null ) ? $_GET['review_status'] : '';
        $states = array( 'pending', 'in_review', 'resolved', 'rejected', 'reopened' );
        $where = in_array( $filter, $states, true ) ? $wpdb->prepare( ' WHERE status=%s', $filter ) : '';
        echo '<form method="get"><input type="hidden" name="page" value="shongshoy-ai-feedback"><select name="review_status" aria-label="Review filter"><option value="">All statuses</option>';
        foreach ( $states as $state ) { echo '<option value="' . esc_attr( $state ) . '" ' . selected( $filter, $state, false ) . '>' . esc_html( $state ) . '</option>'; }
        echo '</select><button class="button">Filter</button></form>';
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . $where . " ORDER BY FIELD(priority,'high','normal','low'),updated DESC,id DESC LIMIT 20 OFFSET %d", ( $page - 1 ) * 20 ), ARRAY_A );
        echo '<div class="shai-table-scroll"><table class="widefat striped"><thead><tr><th>Report</th><th>Permitted review context</th><th>Review</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            $payload = $row['consent'] ? json_decode( $row['payload'] ?: '{}', true ) : array();
            echo '<tr><td>#' . (int) $row['id'] . '<p>' . esc_html( $row['vote'] . ' · ' . ( self::REASONS[ $row['reason'] ] ?? '' ) ) . '</p><small>' . esc_html( wp_date( 'Y-m-d H:i', $row['updated'] ) ) . '</small></td><td>';
            if ( $payload ) { echo '<details><summary>' . esc_html( SHAI_Text::cut( $payload['question'] ?? '', 200 ) ) . '</summary><p>' . esc_html( $payload['question'] ?? '' ) . '</p><pre class="shai-indexed-passage">' . esc_html( $payload['answer'] ?? '' ) . '</pre><p>' . esc_html( $row['note'] ) . '</p>'; foreach ( $payload['sources'] ?? array() as $source ) { echo '<blockquote>' . esc_html( ( $source['heading'] ?? '' ) . ' — ' . ( $source['excerpt'] ?? '' ) ) . '</blockquote>'; } echo '</details>'; }
            else { echo '<p>Question and answer not retained: no review consent.</p>'; }
            echo '<code>' . esc_html( $row['sources'] ) . '</code></td><td>';
            self::form( 'moderate' ); echo '<input type="hidden" name="feedback_id" value="' . (int) $row['id'] . '"><select name="status" aria-label="Review status">';
            foreach ( array( 'pending', 'in_review', 'resolved', 'rejected', 'reopened' ) as $status ) { echo '<option ' . selected( $row['status'], $status, false ) . '>' . esc_html( $status ) . '</option>'; }
            echo '</select><select name="priority" aria-label="Priority">'; foreach ( array( 'normal', 'high', 'low' ) as $priority ) { echo '<option ' . selected( $row['priority'], $priority, false ) . '>' . esc_html( $priority ) . '</option>'; }
            echo '</select>'; submit_button( 'Apply', 'secondary', 'submit', false ); echo '</form>';
            self::form( 'draft' ); echo '<input type="hidden" name="feedback_id" value="' . (int) $row['id'] . '">'; submit_button( 'Create correction draft', 'secondary', 'submit', false ); echo '</form>';
            self::form( 'delete_feedback' ); echo '<input type="hidden" name="feedback_id" value="' . (int) $row['id'] . '">'; submit_button( 'Delete report', 'delete', 'submit', false ); echo '</form></td></tr>';
        }
        if ( ! $rows ) { echo '<tr><td colspan="3">No retained feedback.</td></tr>'; }
        echo '</tbody></table></div><p>';
        if ( $page > 1 ) { echo '<a href="' . esc_url( add_query_arg( 'paged', $page - 1 ) ) . '">Previous</a> · '; }
        if ( count( $rows ) === 20 ) { echo '<a href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">Next</a>'; }
        echo '</p>';
    }

    public static function evaluate( $id, $generate = false ) {
        if ( get_post_type( $id ) !== self::CASE_TYPE || in_array( get_post_status( $id ), array( 'trash', 'auto-draft' ), true ) ) { return new WP_Error( 'case', 'Choose an evaluation case.' ); }
        $question = get_post_meta( $id, '_shai_question', true );
        if ( ! $question ) { return new WP_Error( 'case', 'The test case needs a question.' ); }
        $start = microtime( true ); $context = SHAI_Search::context( $question );
        if ( is_wp_error( $context ) ) { return $context; }
        $expected = self::meta_array( $id, '_shai_expected' ); $retrieved = array_column( $context['matches'], 'post_id' );
        $hits = array_intersect( $expected, $retrieved );
        $result = array( 'id' => bin2hex( random_bytes( 8 ) ), 'case' => $id, 'time' => time(), 'plugin' => Shongshoy_AI::VERSION, 'mode' => $generate ? 'explicit_ai' : 'retrieval_only', 'question' => $question, 'expected' => $expected, 'retrieved' => $retrieved, 'evidence_hit_rate' => $expected ? count( $hits ) / count( $expected ) : null, 'retrieval' => $expected ? ( count( $hits ) === count( $expected ) ? 'pass' : 'fail' ) : 'not_assessed', 'citations' => 'not_tested', 'factual_accuracy' => 'unreviewed', 'completeness' => 'unreviewed', 'followup_accuracy' => 'unreviewed', 'criteria' => wp_strip_all_tags( get_post_field( 'post_content', $id ) ), 'sources' => $context['items'] );
        if ( $generate ) {
            $response = $context['items'] ? SHAI_Service::infer( array( 'question' => $question, 'language' => get_post_meta( $id, '_shai_language', true ) ?: SHAI_Search::language( $question ), 'context' => $context['items'], 'history' => array() ) ) : new WP_Error( 'no_evidence', 'No retrieved evidence.' );
            if ( is_wp_error( $response ) ) { $result['error'] = $response->get_error_code(); $result['citations'] = 'not_available'; }
            else {
                $checked = strlen( $response['answer'] ) <= SHAI_Config::get( 'response_length' ) ? SHAI_Search::cited( $response['answer'], $context['records'], SHAI_Search::public_matches( $context['matches'] ) ) : array( 'sources' => array(), 'answer' => '' );
                $unsupported = $checked['sources'] && ! SHAI_Search::cited_literals( $checked['answer'], $context['items'] );
                if ( $unsupported ) {
                    $result['error'] = 'unsupported_claim';
                    $checked = array( 'sources' => array(), 'answer' => '' );
                }
                if ( isset( $response['outcome'] ) && in_array( $response['outcome'], array('needs_clarification','insufficient_evidence'), true ) ) $result['error'] = $response['outcome'];
                SHAI_Runtime::finalize( $response['_event'] ?? '', (bool) $checked['sources'], $result['error'] ?? 'citation_rejected' );
                $result['citations'] = $checked['sources'] ? 'pass' : 'fail'; $result['answer'] = $checked['answer'];
                $result['language_estimate'] = $checked['answer'] ? SHAI_Search::language( $checked['answer'] ) : 'not_available';
            }
        }
        $result['duration_ms'] = (int) ( ( microtime( true ) - $start ) * 1000 );
        $runs = (array) get_option( 'shai_evaluation_runs', array() ); $runs[] = $result;
        update_option( 'shai_evaluation_runs', array_slice( $runs, -20 ), false );
        return $result;
    }

    /** Local diagnostic only. No private records, external calls or inference credits. */
    private static function conversation_checks() {
        $checks = array();
        foreach ( array(
            'এর প্রমাণ কী?' => 'followup', 'দ্বিতীয় যুক্তিটা ব্যাখ্যা করো' => 'followup',
            'ওই দাবির বিপক্ষে কোনো গবেষণা আছে?' => 'followup', 'মানববাদ কী?' => 'topic',
            'তোমার উত্তর অপ্রাসঙ্গিক' => 'repair', 'আমি বলতে চেয়েছি মানববাদ' => 'correction',
            'What is the evidence?' => 'followup', 'Explain humanism and its history' => 'topic',
        ) as $question => $expected ) {
            $actual = SHAI_Query::plan( $question, 'বিবর্তন কী?' )['kind'];
            $checks[] = array( $question, $expected, $actual );
        }
        $source = 'সমীক্ষায় ১২০ জনের মধ্যে ২০ জন পক্ষে মত দিয়েছেন।';
        foreach ( array( '২০ জন পক্ষে' => true, '২০ জন বিপক্ষে' => false, '১২০ জন পক্ষে' => false, '২৫ জন পক্ষে' => false ) as $claim => $expected ) {
            $actual = SHAI_Search::cited_literals( $claim . ' [S1]', array( array( 'id' => 'S1', 'text' => $source ) ) );
            $checks[] = array( $claim, $expected ? 'accept' : 'reject', $actual ? 'accept' : 'reject' );
        }
        $passed = count( array_filter( $checks, static function ( $row ) { return $row[1] === $row[2]; } ) );
        echo '<details><summary><strong>Offline conversation checks · ' . (int) $passed . ' / ' . count( $checks ) . '</strong></summary>';
        echo '<p>Previous question — বিবর্তন কী? &nbsp; Sample evidence — ' . esc_html( $source ) . '</p>';
        echo '<p>These checks exercise routing and citation rules without calling an AI model.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Input</th><th>Expected</th><th>Actual</th><th>Result</th></tr></thead><tbody>';
        foreach ( $checks as $row ) {
            echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td><td>' . ( $row[1] === $row[2] ? 'Pass' : 'Fail' ) . '</td></tr>';
        }
        echo '</tbody></table></details>';
    }

    private static function evaluation_page() {
        self::conversation_checks();
        $cases = get_posts( array( 'post_type' => self::CASE_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'numberposts' => 100 ) );
        self::form( 'evaluate' ); echo '<p><label>Test case <select name="case_id">';
        foreach ( $cases as $case ) { echo '<option value="' . (int) $case->ID . '">' . esc_html( $case->post_title ) . '</option>'; }
        echo '</select></label></p><p><label><input type="checkbox" name="generate" value="1"> Run real AI inference and consume quota</label></p>'; submit_button( 'Run evaluation', 'primary' ); echo '</form>';
        if ( ! $cases ) { echo '<p>No evaluation cases. <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::CASE_TYPE ) ) . '">Add case</a></p>'; }
        self::form( 'export_evaluations' ); submit_button( 'Export evaluation reports', 'secondary' ); echo '</form>';
        foreach ( array_reverse( (array) get_option( 'shai_evaluation_runs', array() ) ) as $run ) {
            echo '<details><summary>' . esc_html( $run['plugin'] . ' · ' . $run['mode'] . ' · ' . $run['retrieval'] . ' · ' . $run['question'] ) . '</summary><pre class="shai-indexed-passage">' . esc_html( wp_json_encode( $run, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
            self::form( 'review_evaluation' ); echo '<input type="hidden" name="run_id" value="' . esc_attr( $run['id'] ) . '">';
            foreach ( array( 'factual_accuracy', 'completeness', 'followup_accuracy' ) as $metric ) { echo '<p><label>' . esc_html( ucwords( str_replace( '_', ' ', $metric ) ) ) . ' <select name="' . esc_attr( $metric ) . '">'; foreach ( array( 'unreviewed', 'pass', 'fail' ) as $state ) { echo '<option ' . selected( $run[ $metric ] ?? 'unreviewed', $state, false ) . '>' . esc_html( $state ) . '</option>'; } echo '</select></label></p>'; }
            submit_button( 'Save human review', 'secondary', 'submit', false ); echo '</form></details>';
        }
    }

    public static function export_knowledge() {
        $records = array();
        foreach ( (array) get_option( 'shai_verified_lookup', array() ) as $entry ) {
            $id = $entry['id']; if ( ! self::live_evidence( $id ) ) { continue; }
            $records[] = array( 'question' => get_post_meta( $id, '_shai_question', true ), 'answer' => get_post_field( 'post_content', $id ), 'language' => get_post_meta( $id, '_shai_language', true ), 'aliases' => get_post_meta( $id, '_shai_aliases', true ), 'evidence' => get_post_meta( $id, '_shai_evidence', true ), 'references' => get_post_meta( $id, '_shai_references', true ) );
        }
        return array( 'format' => 1, 'records' => $records );
    }

    public static function import_knowledge( $json ) {
        if ( ! is_string( $json ) || strlen( $json ) > 500000 ) { return new WP_Error( 'import', 'Import exceeds 500 KB.' ); }
        $data = json_decode( $json, true );
        if ( ! is_array( $data ) || 1 !== ( $data['format'] ?? null ) || ! is_array( $data['records'] ?? null ) || count( $data['records'] ) > 100 ) { return new WP_Error( 'import', 'Invalid knowledge export format.' ); }
        foreach ( $data['records'] as $row ) {
            if ( ! is_array( $row ) || ! is_string( $row['question'] ?? null ) || ! is_string( $row['answer'] ?? null ) || ! in_array( $row['language'] ?? '', array( 'bn', 'en' ), true ) || strlen( $row['answer'] ) > 24000 || strlen( $row['question'] ) > 6000 || ! is_array( $row['aliases'] ?? array() ) || count( $row['aliases'] ?? array() ) > 20 || count( array_filter( $row['aliases'] ?? array(), 'is_string' ) ) !== count( $row['aliases'] ?? array() ) ) { return new WP_Error( 'import', 'Invalid knowledge record. Nothing imported.' ); }
        }
        $ids = array();
        foreach ( $data['records'] as $row ) {
            $id = wp_insert_post( wp_slash( array( 'post_type' => self::VERIFIED, 'post_status' => 'draft', 'post_title' => sanitize_text_field( $row['question'] ), 'post_content' => wp_kses_post( $row['answer'] ) ) ), true );
            if ( is_wp_error( $id ) ) { foreach ( $ids as $created ) { wp_delete_post( $created, true ); } return $id; }
            self::save_entry( $id, array( 'question' => $row['question'], 'language' => $row['language'], 'aliases' => implode( "\n", $row['aliases'] ?? array() ), 'state' => 'draft', 'chunks' => '', 'references' => is_string( $row['references'] ?? null ) ? $row['references'] : '' ) );
            $proposals = array();
            foreach ( array_slice( is_array( $row['evidence'] ?? null ) ? $row['evidence'] : array(), 0, 8 ) as $evidence ) {
                if ( ! is_array( $evidence ) ) { continue; }
                $proposals[] = array( 'url' => is_string( $evidence['url'] ?? null ) ? esc_url_raw( SHAI_Text::cut( $evidence['url'], 2048 ), array( 'https', 'http' ) ) : '', 'heading' => is_string( $evidence['heading'] ?? null ) ? SHAI_Text::cut( sanitize_text_field( $evidence['heading'] ), 900 ) : '' );
            }
            update_post_meta( $id, '_shai_imported_evidence', $proposals );
            $ids[] = $id;
        }
        return $ids;
    }

    public static function admin_action() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Insufficient permissions.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'shai_quality_action' );
        $command = is_string( $_POST['command'] ?? null ) ? sanitize_key( $_POST['command'] ) : '';
        global $wpdb; $target = 'learning'; $result = true;
        if ( 'export' === $command || 'export_evaluations' === $command ) {
            nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="shongshoy-ai-' . ( 'export' === $command ? 'knowledge' : 'evaluations' ) . '.json"' );
            echo SHAI_Search::json( 'export' === $command ? self::export_knowledge() : array( 'format' => 1, 'runs' => get_option( 'shai_evaluation_runs', array() ) ) ); exit;
        }
        if ( 'import' === $command ) { $result = self::import_knowledge( is_string( $_POST['records'] ?? null ) ? wp_unslash( $_POST['records'] ) : '' ); }
        elseif ( 'lookup' === $command ) { self::lookup(); }
        elseif ( 'clear_reviewed' === $command ) { $wpdb->query( "DELETE FROM " . self::table() . " WHERE status IN ('resolved','rejected')" ); }
        elseif ( in_array( $command, array( 'moderate', 'draft', 'delete_feedback' ), true ) ) {
            $target = 'feedback'; $id = absint( is_scalar( $_POST['feedback_id'] ?? null ) ? $_POST['feedback_id'] : 0 );
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id=%d', $id ), ARRAY_A );
            if ( ! $row ) { wp_die( 'Report not found.' ); }
            if ( 'delete_feedback' === $command ) { $wpdb->delete( self::table(), array( 'id' => $id ) ); }
            elseif ( 'draft' === $command ) {
                $payload = $row['consent'] ? json_decode( $row['payload'] ?: '{}', true ) : array();
                $new = wp_insert_post( wp_slash( array( 'post_type' => self::VERIFIED, 'post_status' => 'draft', 'post_title' => sanitize_text_field( $payload['question'] ?? 'Correction review #' . $id ), 'post_content' => '' ) ), true );
                if ( is_wp_error( $new ) ) { $result = $new; }
                else { update_post_meta( $new, '_shai_question', $payload['question'] ?? '' ); update_post_meta( $new, '_shai_language', $payload['language'] ?? 'bn' ); update_post_meta( $new, '_shai_verified_status', 'draft' ); wp_safe_redirect( admin_url( 'post.php?post=' . $new . '&action=edit' ) ); exit; }
            } else {
                $status = is_string( $_POST['status'] ?? null ) ? $_POST['status'] : ''; $priority = is_string( $_POST['priority'] ?? null ) ? $_POST['priority'] : '';
                if ( ! in_array( $status, array( 'pending', 'in_review', 'resolved', 'rejected', 'reopened' ), true ) || ! in_array( $priority, array( 'high', 'normal', 'low' ), true ) ) { wp_die( 'Invalid moderation values.' ); }
                $wpdb->update( self::table(), array( 'status' => $status, 'priority' => $priority, 'updated' => time() ), array( 'id' => $id ) );
            }
        } elseif ( 'evaluate' === $command ) { $target = 'evaluation'; $result = self::evaluate( absint( is_scalar( $_POST['case_id'] ?? null ) ? $_POST['case_id'] : 0 ), '1' === ( $_POST['generate'] ?? '' ) ); }
        elseif ( 'review_evaluation' === $command ) {
            $target = 'evaluation'; $runs = (array) get_option( 'shai_evaluation_runs', array() );
            foreach ( $runs as &$run ) { if ( $run['id'] !== ( $_POST['run_id'] ?? '' ) ) { continue; } foreach ( array( 'factual_accuracy', 'completeness', 'followup_accuracy' ) as $metric ) { if ( in_array( $_POST[ $metric ] ?? '', array( 'unreviewed', 'pass', 'fail' ), true ) ) { $run[ $metric ] = $_POST[ $metric ]; } } $run['reviewer'] = get_current_user_id(); $run['reviewed_at'] = time(); } unset( $run );
            update_option( 'shai_evaluation_runs', $runs, false );
        } else { wp_die( 'Unknown quality action.' ); }
        if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) ); }
        wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-ai-' . $target ) ); exit;
    }

    public static function cleanup() {
        if ( 1 !== (int) get_option( 'shai_quality_schema' ) ) { return; }
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM " . self::table() . " WHERE expires<=%d OR (status IN ('pending','in_review','reopened') AND updated<%d) OR (status IN ('resolved','rejected') AND updated<%d) LIMIT 1000", time(), time() - DAY_IN_SECONDS * (int) SHAI_Config::get( 'pending_days' ), time() - DAY_IN_SECONDS * (int) SHAI_Config::get( 'feedback_days' ) ) );
        $runs = array_values( array_filter( (array) get_option( 'shai_evaluation_runs', array() ), static function ( $run ) { return ( $run['time'] ?? 0 ) > time() - 30 * DAY_IN_SECONDS; } ) );
        update_option( 'shai_evaluation_runs', $runs, false );
    }

    public static function erasers( $items ) { $items['shongshoy-ai'] = array( 'eraser_friendly_name' => 'Shongshoy AI feedback', 'callback' => array( __CLASS__, 'erase' ) ); return $items; }
    public static function delete_user_feedback( $id ) { global $wpdb; if ( 1 === (int) get_option( 'shai_quality_schema' ) ) { $wpdb->delete( self::table(), array( 'owner' => self::owner( $id ) ) ); } }
    public static function exporters( $items ) { $items['shongshoy-ai'] = array( 'exporter_friendly_name' => 'Shongshoy AI feedback', 'callback' => array( __CLASS__, 'personal_export' ) ); return $items; }
    public static function erase( $email, $page = 1 ) {
        global $wpdb; $user = get_user_by( 'email', $email ); $removed = false;
        if ( $user && 1 === (int) get_option( 'shai_quality_schema' ) ) { $removed = (bool) $wpdb->delete( self::table(), array( 'owner' => self::owner( $user->ID ) ) ); }
        return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
    }
    public static function personal_export( $email, $page = 1 ) {
        global $wpdb; $data = array(); $user = get_user_by( 'email', $email );
        if ( $user && 1 === (int) get_option( 'shai_quality_schema' ) ) {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,vote,reason,note,payload,created FROM ' . self::table() . ' WHERE owner=%s ORDER BY id LIMIT 100 OFFSET %d', self::owner( $user->ID ), max( 0, (int) $page - 1 ) * 100 ), ARRAY_A );
            foreach ( $rows as $row ) { $fields = array(); foreach ( $row as $name => $value ) { $fields[] = array( 'name' => $name, 'value' => (string) $value ); } $data[] = array( 'group_id' => 'shai-feedback', 'group_label' => 'AI feedback', 'item_id' => 'shai-' . $row['id'], 'data' => $fields ); }
        }
        return array( 'data' => $data, 'done' => count( $data ) < 100 );
    }
}
