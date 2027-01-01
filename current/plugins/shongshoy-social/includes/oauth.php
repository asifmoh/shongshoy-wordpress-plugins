<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class OAuth {
	public static function boot(): void {
		add_action( 'admin_post_shss_oauth_start', array( self::class, 'start' ) );
		add_action( 'admin_post_shss_oauth_callback', array( self::class, 'callback' ) ); }
	public static function callback_url( string $provider ): string {
		return add_query_arg(
			array(
				'action'   => 'shss_oauth_callback',
				'provider' => $provider,
			),
			admin_url( 'admin-post.php' )
		); }
	public static function secret( string $provider ) {
		$stored = Secrets::get( $provider );
		return is_wp_error( $stored ) ? $stored : (string) ( $stored['secret'] ?? '' ); }
	public static function scopes( string $provider ): array {
		if ( 'facebook' === $provider ) {
			$scopes = array( 'pages_show_list', 'pages_read_engagement', 'pages_manage_posts' );
			if ( Settings::get( 'facebook_comments' ) ) {
				$scopes[] = 'pages_read_user_content';
				$scopes[] = 'pages_manage_engagement'; }
			if ( Settings::get( 'facebook_insights' ) ) {
				$scopes[] = 'read_insights'; }
			return $scopes;
		}
		$scopes = array( 'https://www.googleapis.com/auth/youtube.readonly' );
		if ( Settings::get( 'youtube_upload' ) ) {
			$scopes[] = 'https://www.googleapis.com/auth/youtube.upload'; }
		if ( Settings::get( 'youtube_manage' ) || Settings::get( 'youtube_comments' ) ) {
			$scopes[] = 'https://www.googleapis.com/auth/youtube.force-ssl'; }
		return $scopes;
	}
	private static function fingerprint( string $provider ): string {
		$secret = self::secret( $provider );
		return hash( 'sha256', Support::json( array( Settings::get( 'facebook' === $provider ? 'facebook_app_id' : 'google_client_id' ), is_wp_error( $secret ) ? '' : $secret, self::callback_url( $provider ) ) ) ); }
	public static function create_state( string $provider ) {
		if ( ! in_array( $provider, array( 'facebook', 'google' ), true ) || ! Support::can_manage() ) {
			return Support::error( 'permission', 'Authorization not allowed.', 403 ); }
		$state  = bin2hex( random_bytes( 32 ) );
		$record = array(
			'hash'        => hash( 'sha256', $state ),
			'expires'     => time() + 600,
			'user'        => get_current_user_id(),
			'session'     => hash( 'sha256', wp_get_session_token() ),
			'fingerprint' => self::fingerprint( $provider ),
			'scopes'      => self::scopes( $provider ),
		);
		$key    = 'shss_oauth_' . $provider . '_' . get_current_user_id();
		if ( ! update_option( $key, $record, false ) && get_option( $key ) !== $record ) {
			return Support::error( 'oauth_storage', 'Authorization state could not be persisted. No authorization flow was started.' ); }
		return $state;
	}
	public static function consume_state( string $provider, string $state ) {
		global $wpdb;
		if ( ! in_array( $provider, array( 'facebook', 'google' ), true ) || ! Support::can_manage() || ! preg_match( '/^[a-f0-9]{64}$/', $state ) ) {
			return Support::error( 'oauth_state', 'Invalid OAuth state.', 403 ); }
		$key    = 'shss_oauth_' . $provider . '_' . get_current_user_id();
		$record = get_option( $key );
		if ( ! is_array( $record ) || ( $record['expires'] ?? 0 ) < time() || ! hash_equals( (string) ( $record['hash'] ?? '' ), hash( 'sha256', $state ) ) || ! hash_equals( (string) $record['session'], hash( 'sha256', wp_get_session_token() ) ) || ! hash_equals( (string) $record['fingerprint'], self::fingerprint( $provider ) ) ) {
			return Support::error( 'oauth_state', 'Authorization expired, changed, or belongs to another login. Start a new connection.', 403 ); }
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $key, maybe_serialize( $record ) ) );
		wp_cache_delete( $key, 'options' );
		return 1 === $deleted ? $record : Support::error( 'oauth_replay', 'This authorization state was already used.', 403 );
	}
	public static function start(): void {
		if ( ! Support::can_manage() ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) ); }
		$provider = Support::text( sanitize_text_field( wp_unslash( $_GET['provider'] ?? '' ) ), 20 );
		check_admin_referer( 'shss_connect_' . $provider );
		if ( ! in_array( $provider, array( 'facebook', 'google' ), true ) || 'https' !== wp_parse_url( self::callback_url( $provider ), PHP_URL_SCHEME ) ) {
			self::finish( Support::error( 'https', 'OAuth requires an HTTPS WordPress admin URL.' ), $provider ); }
		$secret = self::secret( $provider );
		$client = Settings::get( 'facebook' === $provider ? 'facebook_app_id' : 'google_client_id' );
		if ( is_wp_error( $secret ) || ! $secret || ! $client ) {
			self::finish( Support::error( 'config', 'Save the app/client ID and encrypted secret in Settings first.' ), $provider ); }
		$state = self::create_state( $provider );
		if ( is_wp_error( $state ) ) {
			self::finish( $state, $provider ); }
		$params = array(
			'client_id'     => $client,
			'redirect_uri'  => self::callback_url( $provider ),
			'response_type' => 'code',
			'state'         => $state,
			'scope'         => implode( 'facebook' === $provider ? ',' : ' ', self::scopes( $provider ) ),
		);
		if ( 'facebook' === $provider ) {
			$url = 'https://www.facebook.com/' . Settings::get( 'graph_version' ) . '/dialog/oauth';
			if ( Settings::get( 'facebook_config_id' ) ) {
				$params['config_id'] = Settings::get( 'facebook_config_id' ); }
		} else {
			$url     = 'https://accounts.google.com/o/oauth2/v2/auth';
			$params += array(
				'access_type'            => 'offline',
				'prompt'                 => 'consent select_account',
				'include_granted_scopes' => 'true',
			); }
		$redirect_host = wp_parse_url( $url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $redirect_host ) {
				$hosts[] = $redirect_host;
				return $hosts;
			}
		);
		wp_safe_redirect( add_query_arg( $params, $url ) );
		exit;
	}
	public static function callback(): void {
		// OAuth callbacks use one-use, session-bound state instead of a WordPress form nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! Support::can_manage() ) {
			wp_die( 'Permission denied. Sign in with the same administrator account and reconnect.', '', array( 'response' => 403 ) ); }
		if ( 'https' !== wp_parse_url( self::callback_url( 'google' ), PHP_URL_SCHEME ) ) {
			wp_die( 'HTTPS OAuth callback required.', '', array( 'response' => 403 ) ); }
		$provider = Support::text( sanitize_text_field( wp_unslash( $_GET['provider'] ?? '' ) ), 20 );
		$state    = self::consume_state( $provider, Support::text( sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ), 128 ) );
		if ( is_wp_error( $state ) ) {
			self::finish( $state, $provider ); }
		if ( ! empty( $_GET['error'] ) ) {
			self::finish( Support::error( 'oauth_denied', 'The authorization request was declined.' ), $provider ); }
		$code = Support::text( sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) ), 4096 );
		if ( ! $code ) {
			self::finish( Support::error( 'oauth_code', 'Authorization did not return a code.' ), $provider ); }
		Http::$deadline = microtime( true ) + 23;
		$result         = self::exchange( $provider, $code, $state['scopes'] );
		self::finish( $result, $provider );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
	public static function exchange( string $provider, string $code, array $scopes ) {
		$secret = self::secret( $provider );
		if ( is_wp_error( $secret ) ) {
			return $secret; }
		if ( 'facebook' === $provider ) {
			$base   = 'https://graph.facebook.com/' . Settings::get( 'graph_version' ) . '/oauth/access_token';
			$result = Http::request(
				'GET',
				add_query_arg(
					array(
						'client_id'     => Settings::get( 'facebook_app_id' ),
						'client_secret' => $secret,
						'redirect_uri'  => self::callback_url( $provider ),
						'code'          => $code,
					),
					$base
				)
			);
			if ( is_wp_error( $result ) || empty( $result['access_token'] ) ) {
				return is_wp_error( $result ) ? $result : Support::error( 'token', 'Meta did not return an access token.' ); }
			$long = Http::request(
				'GET',
				add_query_arg(
					array(
						'grant_type'        => 'fb_exchange_token',
						'client_id'         => Settings::get( 'facebook_app_id' ),
						'client_secret'     => $secret,
						'fb_exchange_token' => $result['access_token'],
					),
					$base
				)
			);
			if ( is_wp_error( $long ) || empty( $long['access_token'] ) ) {
				return is_wp_error( $long ) ? $long : Support::error( 'token', 'Meta long-lived token exchange failed.' ); }
			$permissions = Facebook::user_request( 'me/permissions', $long['access_token'] );
			if ( is_wp_error( $permissions ) ) {
				return $permissions; }
			$granted = array_column( array_filter( $permissions['data'] ?? array(), static fn( $p ) => 'granted' === ( $p['status'] ?? '' ) ), 'permission' );
			if ( array_diff( array( 'pages_show_list', 'pages_manage_posts', 'pages_read_engagement' ), $granted ) ) {
				return Support::error( 'scope', 'Required Facebook Page permissions were not granted. Review the app permissions and reconnect.' ); }
			$stored = Secrets::set(
				'facebook_discovery',
				array(
					'access_token' => $long['access_token'],
					'scopes'       => $granted,
					'created'      => time(),
					'expires'      => time() + (int) ( $long['expires_in'] ?? 3600 ),
					'after'        => '',
				)
			);
			return is_wp_error( $stored ) ? $stored : Facebook::discover();
		}
		if ( 'google' !== $provider ) {
			return Support::error( 'provider', 'Unsupported OAuth provider.' ); }
		$token = Http::request(
			'POST',
			'https://oauth2.googleapis.com/token',
			array(),
			array(
				'client_id'     => Settings::get( 'google_client_id' ),
				'client_secret' => $secret,
				'code'          => $code,
				'redirect_uri'  => self::callback_url( 'google' ),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $token ) || empty( $token['access_token'] ) ) {
			return is_wp_error( $token ) ? $token : Support::error( 'token', 'Google did not return an access token.' ); }
		$granted = isset( $token['scope'] ) ? explode( ' ', $token['scope'] ) : array();
		if ( ! $granted ) {
			return Support::error( 'scope', 'Google did not return granted scopes. Reconnect with explicit consent.' ); }
		$result = Http::json( 'GET', 'https://www.googleapis.com/youtube/v3/channels?part=snippet,statistics,contentDetails&mine=true', array( 'Authorization' => 'Bearer ' . $token['access_token'] ) );
		Repository::usage( 'youtube', '', 1 );
		if ( is_wp_error( $result ) || empty( $result['items'] ) ) {
			return is_wp_error( $result ) ? $result : Support::error( 'channel', 'No YouTube channel was authorized. Select the intended channel or Brand Account during Google consent.' ); }
		if ( count( $result['items'] ) !== 1 ) {
			return Support::error( 'channel', 'This grant did not resolve to exactly one channel. Authorize each channel separately.' ); }
		$channel                     = $result['items'][0];
		$token['expires_at']         = time() + (int) ( $token['expires_in'] ?? 3600 );
		$token['client_fingerprint'] = self::fingerprint( 'google' );
		$token['scopes']             = $granted;
		global $wpdb;
		$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'accounts' ) . " WHERE provider='youtube' AND remote_id=%s", $channel['id'] ) );
		if ( empty( $token['refresh_token'] ) && $existing ) {
			$old = Repository::account( $existing, true );
			if ( ! is_wp_error( $old ) && ( $old['credentials']['client_fingerprint'] ?? '' ) === $token['client_fingerprint'] ) {
				$token['refresh_token'] = $old['credentials']['refresh_token'] ?? ''; }
		}
		if ( empty( $token['refresh_token'] ) ) {
			return Support::error( 'refresh', 'Google did not issue an offline refresh token. Revoke this app grant and reconnect with consent.' ); }
		return Repository::save_account(
			'youtube',
			$channel['id'],
			$channel['snippet']['title'],
			$token,
			array(
				'scopes'           => $granted,
				'statistics'       => $channel['statistics'] ?? array(),
				'uploads_playlist' => $channel['contentDetails']['relatedPlaylists']['uploads'] ?? '',
			),
			$channel['snippet']['thumbnails']['default']['url'] ?? ''
		);
	}
	private static function finish( $result, string $provider ): void {
		Support::notice( is_wp_error( $result ) ? $result->get_error_message() : 'Authorized accounts were saved. Test the connection before publishing.', ! is_wp_error( $result ) );
		Logger::write( is_wp_error( $result ) ? 'warning' : 'info', 'oauth_result', is_wp_error( $result ) ? 'Account authorization did not complete.' : 'Account authorization completed.', array( 'provider' => $provider ) );
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-social-' . ( 'google' === $provider ? 'youtube' : 'facebook' ) ) );
		exit;
	}
}
