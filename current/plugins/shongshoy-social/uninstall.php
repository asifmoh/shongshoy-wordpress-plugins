<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// Preserve drafts and proofs unless the administrator explicitly opts in via wp-config.php.
if ( ! defined( 'SHSS_DELETE_DATA_ON_UNINSTALL' ) || true !== SHSS_DELETE_DATA_ON_UNINSTALL ) {
	return; }
global $wpdb;
foreach ( array( 'accounts', 'items', 'jobs', 'comments', 'rules', 'logs', 'usage' ) as $shss_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}shss_{$shss_table}" ); }
foreach ( array( 'shss_settings', 'shss_schema', 'shss_credentials', 'shss_seeded', 'shss_cleanup_at' ) as $shss_option ) {
	delete_option( $shss_option ); }
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'shss_oauth_' ) . '%', $wpdb->esc_like( 'shss_rule_' ) . '%' ) );
foreach ( wp_roles()->roles as $shss_role_name => $shss_unused ) {
	$shss_role = get_role( $shss_role_name );
	if ( $shss_role ) {
		$shss_role->remove_cap( 'manage_shss_social' );
		$shss_role->remove_cap( 'publish_shss_social' ); }
}
wp_unschedule_hook( 'shss_queue_tick' );
wp_unschedule_hook( 'shss_generate_rule' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'shss_queue_tick', array(), 'shongshoy-social' );
	as_unschedule_all_actions( 'shss_generate_rule', null, 'shongshoy-social' );
}
