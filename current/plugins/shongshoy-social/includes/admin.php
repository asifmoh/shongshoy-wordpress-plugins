<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Admin {
	public static function sections(): array {
		return array(
			'dashboard' => 'Dashboard',
			'create'    => 'Create Post',
			'studio'    => 'AI Content Studio',
			'calendar'  => 'Content Calendar',
			'scheduled' => 'Scheduled Posts',
			'facebook'  => 'Facebook Pages',
			'youtube'   => 'YouTube Channels',
			'comments'  => 'Comments & Replies',
			'library'   => 'Content Library',
			'analytics' => 'Analytics',
			'logs'      => 'Activity Logs',
			'settings'  => 'Settings',
		); }
	public static function menu(): void {
		add_menu_page( 'Shongshoy Social', 'Shongshoy Social', 'manage_shss_social', 'shongshoy-social', array( self::class, 'render' ), 'dashicons-share', 27 );
		foreach ( self::sections() as $slug => $label ) {
			add_submenu_page( 'shongshoy-social', $label, $label, 'manage_shss_social', 'dashboard' === $slug ? 'shongshoy-social' : 'shongshoy-social-' . $slug, array( self::class, 'render' ) ); }
	}
	public static function assets(): void {
		// Read-only screen selection; mutations have separate capability and nonce checks.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		if ( 'shongshoy-social' !== $page && ! str_starts_with( $page, 'shongshoy-social-' ) ) {
			return; }
		wp_enqueue_style( 'shss-admin', SHSS_URL . 'assets/admin.css', array( 'dashicons' ), SHSS_VERSION );
		wp_enqueue_script( 'shss-admin', SHSS_URL . 'assets/admin.js', array(), SHSS_VERSION, true );
		wp_enqueue_media();
		$view = 'shongshoy-social' === $page ? 'dashboard' : substr( $page, strlen( 'shongshoy-social-' ) );
		wp_localize_script(
			'shss-admin',
			'shssAdmin',
			array(
				'root'            => esc_url_raw( rest_url( 'shss/v1/' ) ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'view'            => array_key_exists( $view, self::sections() ) ? $view : 'dashboard',
				'canPublish'      => Support::can_publish(),
				'canConfigure'    => current_user_can( 'manage_options' ),
				'base'            => admin_url( 'admin.php?page=shongshoy-social' ),
				'connectFacebook' => add_query_arg( '_wpnonce', wp_create_nonce( 'shss_connect_facebook' ), admin_url( 'admin-post.php?action=shss_oauth_start&provider=facebook' ) ),
				'connectGoogle'   => add_query_arg( '_wpnonce', wp_create_nonce( 'shss_connect_google' ), admin_url( 'admin-post.php?action=shss_oauth_start&provider=google' ) ),
			)
		);
	}
	public static function render(): void {
		if ( ! Support::can_manage() ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) ); }
		echo '<div class="wrap shss-app"><header class="shss-header"><div><h1>Shongshoy Social</h1><span class="shss-version">' . esc_html( SHSS_VERSION ) . '</span></div><div id="shss-mode"></div></header>';
		$notice = get_transient( 'shss_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'shss_notice_' . get_current_user_id() );
			echo '<div class="notice ' . ( $notice['ok'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>'; }
		echo '<div id="shss-notice" role="status" aria-live="polite"></div><div id="shss-root" aria-busy="true"><span class="spinner is-active"></span></div><noscript>JavaScript is required for the social draft editor.</noscript></div>';
	}
}
