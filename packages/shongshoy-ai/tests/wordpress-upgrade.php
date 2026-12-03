<?php
// Run the baseline and upgrade phases in separate PHP processes against the same disposable prefix.
$bootstrap = getenv( 'SHAI_TEST_BOOTSTRAP' );
$phase = $argv[1] ?? '';
if ( ! is_file( (string) $bootstrap ) || ! in_array( $phase, array( 'baseline', 'upgrade' ), true ) ) {
    throw new RuntimeException( 'Set SHAI_TEST_BOOTSTRAP and use baseline or upgrade.' );
}
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = 'staging.example.com';
$_SERVER['HTTPS'] = 'on';
require $bootstrap;
if ( DB_NAME !== 'shai_cloud_qa' || strpos( DB_HOST, '/private/tmp/shai-cloud-qa/' ) === false || ! WP_HTTP_BLOCK_EXTERNAL ) {
    throw new RuntimeException( 'Refusing to run outside disposable local QA.' );
}
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter( 'pre_wp_mail', '__return_true' );
if ( ! is_blog_installed() ) { wp_install( 'Cloud Upgrade QA', 'qa_admin', 'qa@example.test', false ); }
wp_set_current_user( get_user_by( 'login', 'qa_admin' )->ID );
$check = static function ( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    echo 'PASS ' . $label . PHP_EOL;
};
$main = 'shongshoy-ai.php';
if ( $phase === 'baseline' ) {
    $original = getenv( 'SHAI_BASELINE_DIR' );
    if ( ! $original || ! is_file( $original . '/' . $main ) ) { throw new RuntimeException( 'Set SHAI_BASELINE_DIR to the original 0.6.3 plugin.' ); }
    require $original . '/' . $main;
    $check( Shongshoy_AI::VERSION === '0.6.3', 'Original plugin loaded' );
    Shongshoy_AI::activate();
    SHAI_Dashboard::migrate();
    $id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'নিরাপদ আপগ্রেড ইতিহাস',
        'post_content' => '<h2>আপগ্রেড ইতিহাস</h2><p>একই উৎস এবং কথোপকথনের সেটিংস রাখুন।</p>' ), true );
    $check( is_int( $id ) && $id > 0, 'Public source created under 0.6.3' );
    SHAI_Index::start( 'changed' );
    for ( $step = 0; $step < 10 && SHAI_Index::work_due(); ++$step ) { SHAI_Index::tick(); }
    SHAI_Config::save( array( 'answer_style' => 'balanced', 'temperature' => 0.4 ) );
    update_option( Shongshoy_AI::OPT_GLOBAL_LIMIT, 222, false );
    $fingerprint = $wpdb->get_var( $wpdb->prepare( 'SELECT fingerprint FROM ' . SHAI_Index::table( 'articles' ) . ' WHERE post_id=%d', $id ) );
    $check( is_string( $fingerprint ) && strlen( $fingerprint ) === 64, 'Legacy article fingerprint saved' );
    $feedback = SHAI_Quality::table();
    $wpdb->insert( $feedback, array( 'answer_id' => str_repeat( 'a', 24 ), 'owner' => str_repeat( 'b', 64 ), 'vote' => 'up',
        'reason' => '', 'note' => '', 'sources' => '[]', 'created' => time(), 'updated' => time(), 'expires' => time() + 86400 ) );
    $check( (bool) $wpdb->insert_id, '0.6.3 feedback row created' );
    $feedback_id = $wpdb->insert_id;
    $found = SHAI_Search::find( 'কথোপকথনের সেটিংস' );
    $check( ! is_wp_error( $found ) && in_array( $id, array_map( 'intval', array_column( $found, 'post_id' ) ), true ), '0.6.3 Bengali source found' );
    update_option( 'shai_upgrade_test_fixture', array( 'id' => $id, 'fingerprint' => $fingerprint, 'feedback' => $feedback_id ), false );
    exit;
}
require dirname( __DIR__ ) . '/shongshoy-ai/' . $main;
$check( Shongshoy_AI::VERSION === '1.0.0', 'Cloudflare upgrade plugin loaded' );
$fixture = get_option( 'shai_upgrade_test_fixture' );
if ( ! is_array( $fixture ) ) { throw new RuntimeException( 'Run baseline first using the same prefix.' ); }
Shongshoy_AI::activate();
SHAI_Dashboard::migrate();
$check( ! SHAI_Cloud::active() && ! get_option( SHAI_Cloud::SCAN ) && ! get_option( 'shai_cloud_schema' ), 'Upgrade requires explicit Cloudflare configuration and scan' );
$check( SHAI_Config::get( 'answer_style' ) === 'balanced' && SHAI_Config::get( 'temperature' ) === 0.4 &&
    get_option( Shongshoy_AI::OPT_GLOBAL_LIMIT ) == 222, 'Saved model preferences and global quota retained' );
$check( $fixture['fingerprint'] === $wpdb->get_var( $wpdb->prepare( 'SELECT fingerprint FROM ' . SHAI_Index::table( 'articles' ) . ' WHERE post_id=%d', $fixture['id'] ) ), 'Original legacy article fingerprint retained' );
$check( 'up' === $wpdb->get_var( $wpdb->prepare( 'SELECT vote FROM ' . SHAI_Quality::table() . ' WHERE id=%d', $fixture['feedback'] ) ), 'Existing feedback row retained' );
$matches = SHAI_Search::find( 'কথোপকথনের সেটিংস' );
$check( ! is_wp_error( $matches ) && in_array( $fixture['id'], array_map( 'intval', array_column( $matches, 'post_id' ) ), true ), 'Bengali legacy retrieval still works immediately after upgrade' );
