<?php
// Requires a disposable WordPress install and a local database named shai_cloud_qa.
$bootstrap = getenv( 'SHAI_TEST_BOOTSTRAP' );
if ( ! $bootstrap || ! is_file( $bootstrap ) ) { throw new RuntimeException( 'Set SHAI_TEST_BOOTSTRAP to the QA wp-load.php.' ); }
define( 'WP_INSTALLING', true );
define( 'DOING_AJAX', true );
define( 'SAVEQUERIES', true );
$_SERVER['HTTP_HOST'] = 'staging.example.com';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
require $bootstrap;
if ( DB_NAME !== 'shai_cloud_qa' || strpos( DB_HOST, '/private/tmp/shai-cloud-qa/' ) === false || ! WP_HTTP_BLOCK_EXTERNAL ) {
    throw new RuntimeException( 'Refusing to run outside the disposable local QA database.' );
}
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter( 'pre_wp_mail', '__return_true' );
if ( ! is_blog_installed() ) { wp_install( 'Cloud QA', 'qa_admin', 'qa@example.test', false ); }
wp_set_current_user( get_user_by( 'login', 'qa_admin' )->ID );
$activated = activate_plugin( 'shongshoy-ai/shongshoy-ai.php' );
if ( is_wp_error( $activated ) ) { throw new RuntimeException( $activated->get_error_message() ); }
require_once WP_PLUGIN_DIR . '/shongshoy-ai/shongshoy-ai.php';
SHAI_Quality::types();
SHAI_Dashboard::migrate();
$loggedIn = wp_generate_auth_cookie( get_current_user_id(), time() + 3600, 'logged_in' );
$_COOKIE[ LOGGED_IN_COOKIE ] = $loggedIn;
$results = array();
$assert = static function ( $condition, $name ) use ( &$results ) {
    if ( ! $condition ) { throw new RuntimeException( $name ); }
    $results[] = $name;
};
$worker = 'https://worker.example.test';
$secret = str_repeat( 'k', 48 );
$index = array();
$calls = array();
$fault = false;
$fallback_test = false;
$pending = array();
$fixture = static function ( $data, $status = 200 ) {
    return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => json_encode( $data, JSON_UNESCAPED_UNICODE ), 'response' => array( 'code' => $status ) );
};
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( $worker, $assert, $secret, &$index, &$calls, &$fault, &$fallback_test, &$pending, $fixture ) {
    if ( strpos( $url, $worker . '/' ) !== 0 ) { return new WP_Error( 'outside_fixture', 'Unexpected outbound call from the test.' ); }
    $path = wp_parse_url( $url, PHP_URL_PATH );
    $data = json_decode( $args['body'] ?? '[]', true );
    $calls[] = $path;
    if ( strpos( $path, '/v1/' ) === 0 ) {
        if ( 'Bearer ' . $secret !== ( $args['headers']['Authorization'] ?? '' ) ) { return $fixture( array( 'code' => 'unauthorized' ), 401 ); }
    }
    if ( '/v1/ingest' === $path ) {
        $index[ $data['id'] ] = $data;
        return $fixture( array( 'accepted' => true ), 202 );
    }
    if ( '/v1/search' === $path ) {
        if ( $fault ) { return $fixture( array( 'code' => 'cloud_unavailable' ), 503 ); }
        $rows = array();
        foreach ( $index as $row ) {
            if ( $row['article'] && stripos( $row['documents'][0], $data['query'] ) !== false ) {
                $rows[] = array( 'post_id' => $row['id'], 'hash' => $row['hash'], 'ordinal' => 0, 'score' => 0.95,
                    'text' => $row['documents'][0], 'heading' => 'QA heading', 'modified' => $row['article']['modified'],
                    'language' => $row['article']['language'], 'type' => $row['article']['type'] );
            }
        }
        return $fixture( array( 'matches' => $rows ) );
    }
    if ( '/v1/status' === $path ) {
        $articles = array_filter( $index, static function ( $row ) { return $row['article']; } );
        $docs = array_sum( array_map( static function ( $row ) { return count( $row['documents'] ); }, $articles ) );
        return $fixture( array( 'version' => '1.0.0', 'configured' => true, 'manifest_version' => crc32( wp_json_encode( $index ) ),
            'manifest' => array( array( 'status' => 'ready', 'articles' => count( $articles ), 'documents' => $docs, 'latest' => time() ) ),
            'index' => array_fill_keys( array( 'queued', 'running', 'error', 'skipped', 'outdated' ), 0 ) + array( 'completed' => $docs ) ) );
    }
    if ( '/v1/coverage' === $path ) {
        $docs = array_sum( array_map( static function ( $row ) { return count( $row['documents'] ); }, $index ) );
        return $fixture( array( 'version' => crc32( wp_json_encode( $index ) ), 'page' => 1, 'total' => $docs, 'verified' => $docs, 'next_page' => 0 ) );
    }
    if ( '/v1/prepare' === $path ) {
        $pending = $data;
        return $fixture( array( 'id' => $data['id'], 'expires' => time() + 25, 'signature' => str_repeat( 'a', 64 ), 'sealed' => 'fixture.sealed' ), 201 );
    }
    if ( '/chat' === $path ) {
        $model = $data['options']['model'] ?? SHAI_Config::MODEL;
        if ( $fallback_test && $model === SHAI_Config::MODEL ) { return $fixture( array( 'success' => false, 'code' => 'capacity' ), 429 ); }
        return $fixture( array( 'success' => true, 'answer' => 'The QA fixture supports this sentence. [S1]', 'rag_version' => 1,
            'diagnostic' => array( 'worker_version' => '0.6.0', 'model' => $model, 'input_tokens' => 10, 'output_tokens' => 8 ) ) );
    }
    return new WP_Error( 'unknown_fixture', 'Unexpected request.' );
}, 10, 3 );

$before_install = SHAI_Index::status();
$assert( Shongshoy_AI::VERSION === '1.0.0' && $before_install['articles'] === 0, 'Activation created no index rows' );
$assert( ! get_option( SHAI_Cloud::SCAN ), 'Cloud scan was not started by activation' );
foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $fixture_id ) {
    wp_delete_post( $fixture_id, true );
}
$create = static function ( $title, $body, $extra = array() ) {
    $id = wp_insert_post( $extra + array( 'post_type' => 'post', 'post_title' => $title, 'post_content' => $body, 'post_status' => 'publish' ), true );
    if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
    return $id;
};
$bn = $create( 'বঙ্গীয় ইতিহাস', '<h2>QA heading</h2><p>বঙ্গীয় ইতিহাস ও প্রাচীন ভাষা। العربية</p><script>fixture-script-text</script><style>fixture-style-text</style>' );
$en = $create( 'Astronomy chronicle', '<h2>QA heading</h2><p>Astronomy chronicle traces stable orbits and observational records.</p>' );
$large = $create( 'Long synthetic article', '<h2>Long section</h2>' . str_repeat( '<p>Long bounded corpus paragraphs and বাংলা পরীক্ষার বাংলা বাক্য।</p>', 4000 ) );
$private = $create( 'Private secret', '<p>Private text never exported.</p>', array( 'post_status' => 'private' ) );
$protected = $create( 'Protected secret', '<p>Password protected text.</p>', array( 'post_password' => 'fixture' ) );
$draft = $create( 'Draft secret', '<p>Draft text never exported.</p>', array( 'post_status' => 'draft' ) );
update_option( 'shongshoy_ai_worker_url', $worker . '/chat', false );
update_option( 'shongshoy_ai_api_secret', $secret, false );
update_option( 'shai_cloud_sync_secret', $secret, false );
update_option( SHAI_Cloud::OPTION, array( 'url' => $worker, 'batch' => 5, 'monthly_inference' => 1 ), false );
$assert( SHAI_Cloud::setup() === true, 'Cloud manifest schema created' );

SHAI_Index::start( 'changed' );
for ( $i = 0; $i < 20 && SHAI_Index::work_due(); ++$i ) { SHAI_Index::tick(); }
$baseline = SHAI_Migration::storage();
$assert( ! is_wp_error( $baseline ) && $baseline['allocated_bytes'] > 0, 'Legacy allocation measured in MariaDB' );
$assert( SHAI_Cloud::start_scan() === true, 'Explicit cursor scan started' );
SHAI_Cloud::tick();
$assert( SHAI_Cloud::start_scan() && ( get_option( SHAI_Cloud::SCAN )['cursor'] ?? 0 ) > 0, 'A repeated start resumes the existing checkpoint' );
for ( $i = 0; $i < 10; ++$i ) { SHAI_Cloud::tick(); }
$assert( get_option( SHAI_Cloud::SCAN )['phase'] === 'done', 'Cursor scan and reconciliation completed' );
$assert( count( array_intersect( array( $bn, $en, $large ), array_keys( $index ) ) ) === 3, 'Public Bengali, English, and large article exported' );
$assert( ! isset( $index[$private], $index[$protected], $index[$draft] ) && count( array_intersect( array( $private, $protected, $draft ), array_keys( $index ) ) ) === 0, 'Private, draft, and password-protected posts excluded' );
$assert( strpos( implode( '', $index[$bn]['documents'] ), 'fixture-script-text' ) === false && strpos( implode( '', $index[$bn]['documents'] ), 'fixture-style-text' ) === false, 'Executable and style text excluded' );
$assert( count( $index[$large]['documents'] ) > 1 && max( array_map( 'strlen', $index[$large]['documents'] ) ) < 48000, 'Large source split into bounded documents' );
$assert( SHAI_Cloud::record( $bn )['dirty'] === '0', 'Accepted revision cleared only the sync outbox' );
$reflection = new ReflectionMethod( SHAI_Migration::class, 'run' );
if ( PHP_VERSION_ID < 80100 ) { $reflection->setAccessible( true ); }
$admin_action = static function ( $command, $fields = array() ) use ( $reflection ) {
    $_POST = wp_slash( $fields );
    return $reflection->invoke( null, $command );
};
$assert( is_wp_error( $admin_action( 'cleanup', array( 'backup' => '1', 'confirmation' => 'CLEAN LEGACY INDEX' ) ) ), 'Legacy cleanup refused before active-mode verification' );
$assert( $admin_action( 'compare', array( 'question' => 'বঙ্গীয় ইতিহাস', 'expected' => (string) $bn ) ) === true, 'Bengali legacy versus controlled search comparison recorded' );
$assert( $admin_action( 'compare', array( 'question' => 'Astronomy chronicle', 'expected' => (string) $en ) ) === true, 'English legacy versus controlled search comparison recorded' );
$assert( $admin_action( 'audit' ) === true, 'Exact indexed document keys audited before switch' );
$assert( $admin_action( 'activate', array( 'reviewed' => '1' ) ) === true && SHAI_Cloud::active(), 'Cloudflare activated through coverage and benchmark gates' );
$assert( ! wp_next_scheduled( SHAI_Index::TICK ) && SHAI_Index::tick() === false, 'Legacy cron disabled on cutover' );
$assert( $admin_action( 'verify', array( 'reviewed' => '1' ) ) === true, 'Active-mode verification recorded' );

$session = wp_get_session_token();
$nonce = wp_create_nonce( 'shongshoy_ai_chat' );
$_POST = array( 'conversation' => str_repeat( 'c', 32 ), 'edge_dispatch' => '1' );
$lease = SHAI_Runtime::enter( wp_get_current_user(), $_POST['conversation'] );
$assert( is_string( $lease ) && is_string( $session ), 'WordPress session and request lease active' );
$respond = new ReflectionMethod( SHAI_Service::class, 'respond' );
if ( PHP_VERSION_ID < 80100 ) { $respond->setAccessible( true ); }
$db_before = count( $wpdb->queries );
$answer = $respond->invoke( null, 'Astronomy chronicle', 'en', 'short', $lease );
$assert( isset( $answer['dispatch'] ) && $answer['dispatch']['id'] === $pending['id'], 'Cloud chat prepares a browser dispatch' );
$assert( ! isset( $answer['dispatch']['payload'] ) && $pending['payload']['question'] === 'Astronomy chronicle', 'Only a sealed ticket goes to the browser' );
class SHAI_Cloud_Test_Exit extends Exception {}
add_filter( 'wp_die_ajax_handler', static function () { return static function () { throw new SHAI_Cloud_Test_Exit(); }; } );
$finish = static function ( $fields ) {
    $_POST = wp_slash( $fields );
    $_REQUEST = $_POST;
    ob_start();
    try { SHAI_Service::finish_edge(); }
    catch ( SHAI_Cloud_Test_Exit $error ) { return json_decode( ob_get_clean(), true ); }
    ob_end_clean();
    throw new RuntimeException( 'AJAX handler did not terminate.' );
};
$wire = json_encode( array( 'success' => true, 'answer' => 'A supported claim. [S1]', 'rag_version' => 1,
    'diagnostic' => array( 'worker_version' => '0.6.0', 'model' => SHAI_Config::MODEL, 'input_tokens' => 18, 'output_tokens' => 7 ) ), JSON_UNESCAPED_UNICODE );
$id = $pending['id'];
$payload = array( 'id' => $id, 'status' => '200', 'result' => $wire, 'proof' => hash_hmac( 'sha256', "result\n$id\n200\n$wire", $secret ),
    'nonce' => $nonce, 'conversation' => str_repeat( 'c', 32 ), 'language' => 'en' );
$wrong = $payload;
$wrong['conversation'] = str_repeat( 'd', 32 );
$assert( empty( $finish( $wrong )['success'] ), 'Another chat cannot use a signed Worker receipt' );
$wrong = $payload;
$wrong['proof'] = str_repeat( 'f', 64 );
$assert( empty( $finish( $wrong )['success'] ), 'Tampered WordPress finalize proof refused' );
$completed = $finish( $payload );
$assert( ! empty( $completed['success'] ) && ( $completed['data']['sources'][0]['post_id'] ?? 0 ) === $en, 'Signed answer finalized with current WordPress citation' );
$assert( empty( $finish( $payload )['success'] ), 'WordPress receipt replay refused' );
$measured_queries = array_column( array_slice( $wpdb->queries, $db_before ), 0 );
$legacy_queries = array_filter( $measured_queries, static function ( $sql ) use ( $wpdb ) { return preg_match( '/\b' . preg_quote( $wpdb->prefix, '/' ) . 'shai_(?:terms|articles|chunks|queue|stage|stage_terms|builds)\b/', $sql ); } );
$assert( count( $legacy_queries ) === 0, 'Zero legacy index SQL queries during the controlled Cloudflare chat' );
$exhausted = SHAI_Runtime::reserve( wp_get_current_user() );
$assert( is_wp_error( $exhausted ) && $exhausted->get_error_code() === 'monthly_limit', 'Configured monthly inference budget refused a second reservation' );

wp_update_post( array( 'ID' => $bn, 'post_status' => 'draft' ) );
SHAI_Cloud::tick();
$assert( isset( $index[$bn] ) && $index[$bn]['article'] === null, 'Unpublish emitted a tombstone' );
$fault = true;
$outage = SHAI_Search::find( 'Astronomy chronicle' );
$assert( is_wp_error( $outage ) && $outage->get_error_code() === 'cloud_unavailable' && get_transient( 'shai_cloud_search_breaker' ), 'Outage returns bounded error and opens a short circuit breaker' );
$fault = false;
delete_transient( 'shai_cloud_search_breaker' );

$assert( $admin_action( 'audit' ) === true, 'Document audit refreshed after a content change' );
$assert( is_wp_error( $admin_action( 'cleanup', array( 'confirmation' => 'CLEAN LEGACY INDEX' ) ) ), 'Cleanup refused without verified backup attestation' );
$dependent = $wpdb->prefix . 'shai_qa_dependency';
$chunks_table = SHAI_Index::table( 'chunks' );
$wpdb->query( "CREATE VIEW `$dependent` AS SELECT id FROM `$chunks_table`" );
$blocked = $admin_action( 'cleanup', array( 'backup' => '1', 'confirmation' => 'CLEAN LEGACY INDEX' ) );
$assert( is_wp_error( $blocked ) && $blocked->get_error_code() === 'table_dependency', 'Cleanup blocks a database view dependency' );
$wpdb->query( "DROP VIEW `$dependent`" );
$assert( $admin_action( 'cleanup', array( 'backup' => '1', 'confirmation' => 'CLEAN LEGACY INDEX' ) ) === true, 'Authorized cleanup completed in isolated MariaDB' );
$after = SHAI_Migration::storage();
$names = array_column( $after['tables'], 'name' );
$assert( ! in_array( $wpdb->prefix . 'shai_chunks', $names, true ) && ! in_array( $wpdb->prefix . 'shai_terms', $names, true ), 'Chunks and terms tables removed' );
$assert( in_array( $wpdb->prefix . 'shai_feedback', $names, true ) && in_array( $wpdb->prefix . 'shai_review_log', $names, true ) && in_array( $wpdb->prefix . 'shai_daily', $names, true ), 'Feedback, consented reviews, and usage tables preserved' );
$assert( SHAI_Index::setup() === true && ! SHAI_Index::ready() && is_wp_error( $admin_action( 'rollback' ) ), 'Legacy index cannot be recreated or restored without restoring the snapshot' );
$assert( is_array( SHAI_Search::find( 'Astronomy chronicle' ) ), 'Cloud search still works with legacy tables removed' );
$assert( is_wp_error( SHAI_Config::save( array( 'fallback_model' => 'openai/gpt-6.1-sol' ) ) ), 'Paid fallback cannot be saved without explicit permission' );
$fallback_id = '@cf/zai-org/glm-4.7-flash';
$assert( SHAI_Config::save( array( 'fallback_model' => $fallback_id ) ) === true, 'Eligible fallback selected explicitly' );
$options = SHAI_Cloud::settings();
$options['monthly_inference'] = 5;
update_option( SHAI_Cloud::OPTION, $options, false );
$fallback_test = true;
$try_before = count( $calls );
$fallback_result = SHAI_Service::infer( array( 'question' => 'Fallback model fixture', 'language' => 'en' ) );
$assert( ! is_wp_error( $fallback_result ) && $fallback_result['diagnostic']['model'] === $fallback_id &&
    array_slice( $calls, $try_before ) === array( '/chat', '/chat' ), 'One approved fallback used after a provider capacity error' );

echo wp_json_encode( array( 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'db' => $wpdb->db_version(),
    'before_table_allocation' => $baseline['allocated_bytes'], 'after_table_allocation' => $after['allocated_bytes'],
    'after_option_payload_bytes' => $after['option_payload_bytes'], 'chat_queries' => count( $measured_queries ),
    'legacy_chat_queries' => count( $legacy_queries ), 'checks' => $results ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) . PHP_EOL;
