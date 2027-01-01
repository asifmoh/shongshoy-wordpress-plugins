<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
wp_clear_scheduled_hook( 'shai_cloud_sync_tick' );
delete_option( 'shai_cloud_transition' );
wp_clear_scheduled_hook( 'shai_index_tick' );
wp_clear_scheduled_hook( 'shai_runtime_cleanup' );
wp_clear_scheduled_hook( 'shai_review_consent_cleanup' );
if ( ! defined( 'SHAI_PURGE_ON_UNINSTALL' ) || true !== SHAI_PURGE_ON_UNINSTALL ) {
    return;
}
foreach ( array( 'shai_cloud_settings', 'shai_cloud_schema', 'shai_cloud_sync_secret', 'shai_cloud_scan', 'shai_cloud_rescan',
    'shai_cloud_summary', 'shai_cloud_coverage_audit', 'shai_cloud_storage_baseline', 'shai_cloud_migration_report', 'shai_cloud_emergency', 'shai_cloud_pause_ai' ) as $option ) {
    delete_option( $option );
}
delete_option( 'shongshoy_ai_worker_url' );
delete_option( 'shongshoy_ai_api_secret' );
delete_option( 'shongshoy_ai_user_limit' );
delete_option( 'shongshoy_ai_global_limit' );
delete_option( 'shongshoy_ai_launcher_position' );
delete_option( 'shai_chat_appearance' );
delete_option( 'shai_copy_version' );
delete_option( 'shai_last_chat_issue' );
delete_option( 'shai_rag_max_chunks' );
delete_option( 'shai_rag_context_bytes' );
delete_option( 'shai_index_schema' );
delete_option( 'shai_index_job' );
delete_option( 'shai_index_rescan' );
wp_clear_scheduled_hook( 'shai_index_tick' );
wp_clear_scheduled_hook( 'shai_runtime_cleanup' );
wp_unschedule_hook( 'shai_review_consent_cleanup' );
foreach ( array( '_shai_review_consent', '_shai_review_pending', '_shai_review_cleanup' ) as $key ) { delete_metadata( 'user', 0, $key, '', true ); }
foreach ( array( 'shai_config_030', 'shai_runtime_schema', 'shai_last_success', 'shai_last_failure', 'shai_worker_health', 'shai_last_batch', 'shai_batch_history', 'shai_force_posts' ) as $key ) { delete_option( $key ); }
delete_metadata( 'user', 0, '_shai_access', '', true );
global $wpdb;
foreach ( array( 'terms', 'chunks', 'articles', 'queue', 'cloud_sync' ) as $table ) {
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shai_{$table}" );
}
foreach ( array( 'counters', 'leases', 'events', 'daily', 'builds', 'stage', 'stage_terms', 'index_errors' ) as $table ) { $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shai_{$table}" ); }
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shai_feedback" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shai_review_log" );
delete_option( 'shai_review_log_schema' );
delete_option( 'shai_prepared_replies' );
foreach(array('shai_article_hints_enabled','shai_quality_verified_062','shai_review_verified_062')as$key)delete_option($key);
foreach ( array( 'shai_quality_schema', 'shai_feedback_key', 'shai_verified_lookup', 'shai_evaluation_runs', 'shai_accounting_baseline' ) as $key ) { delete_option( $key ); }
