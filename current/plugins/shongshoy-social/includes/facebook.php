<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Facebook {
	public static function user_request( string $path, string $token, array $query = array(), string $method = 'GET', ?array $body = null ) {
		if ( ! preg_match( '#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#', $path ) ) {
			return Support::error( 'path', 'Invalid Graph API resource.' ); }
		$url = 'https://graph.facebook.com/' . Settings::get( 'graph_version' ) . '/' . $path;
		if ( $query ) {
			$url = add_query_arg( $query, $url ); }
		$secret = OAuth::secret( 'facebook' );
		if ( ! is_wp_error( $secret ) && $secret ) {
			if ( 'GET' === $method ) {
				$url = add_query_arg( 'appsecret_proof', hash_hmac( 'sha256', $token, $secret ), $url );
			} else {
				$body['appsecret_proof'] = hash_hmac( 'sha256', $token, $secret ); }
		}
		return Http::request( $method, $url, array( 'Authorization' => 'Bearer ' . $token ), $body );
	}
	public static function request( array $account, string $path, array $query = array(), string $method = 'GET', ?array $body = null ) {
		$result = self::user_request( $path, (string) ( $account['credentials']['access_token'] ?? '' ), $query, $method, $body );
		if ( is_wp_error( $result ) && 'shss_authentication' === $result->get_error_code() ) {
			Repository::account_health( (int) $account['id'], 'reconnect' ); }
		return $result;
	}
	public static function discover() {
		$grant = Secrets::get( 'facebook_discovery' );
		if ( is_wp_error( $grant ) || empty( $grant['access_token'] ) || ( $grant['expires'] ?? 0 ) < time() ) {
			return Support::error( 'discovery', 'Reconnect Facebook to discover Pages.' ); }
		$query = array(
			'fields' => 'id,name,access_token,tasks,picture{url}',
			'limit'  => 100,
		);
		if ( ! empty( $grant['after'] ) ) {
			$query['after'] = $grant['after']; }
		$result = self::user_request( 'me/accounts', $grant['access_token'], $query );
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
			return Support::error( 'pages', 'Meta returned an invalid Page list.' ); }
		$saved = 0;
		foreach ( $result['data'] as $page ) {
			if ( empty( $page['id'] ) || empty( $page['access_token'] ) || empty( $page['name'] ) ) {
				continue; }
			$account = Repository::save_account(
				'facebook',
				(string) $page['id'],
				$page['name'],
				array( 'access_token' => $page['access_token'] ),
				array(
					'scopes' => $grant['scopes'],
					'tasks'  => $page['tasks'] ?? array(),
				),
				$page['picture']['data']['url'] ?? ''
			);
			if ( is_wp_error( $account ) ) {
				return $account;
			} ++$saved;
		}
		$grant['after'] = ! empty( $result['paging']['next'] ) ? (string) ( $result['paging']['cursors']['after'] ?? '' ) : '';
		$ok             = Secrets::set( 'facebook_discovery', $grant );
		if ( is_wp_error( $ok ) ) {
			return $ok; }
		return array(
			'saved'    => $saved,
			'has_more' => ! empty( $grant['after'] ),
		);
	}
	public static function validate_post( array $account, array $payload ) {
		if ( 'connected' !== $account['state'] || array_diff( array( 'pages_manage_posts', 'pages_read_engagement' ), $account['metadata']['scopes'] ?? array() ) ) {
			return Support::error( 'scope', 'Reconnect the Page with publishing and engagement permissions.' ); }
		if ( ! trim( $payload['body'] ?? '' ) ) {
			return Support::error( 'text', 'Facebook post text is required.' ); }
		if ( ! empty( $payload['media_id'] ) ) {
			if ( ! wp_attachment_is_image( $payload['media_id'] ) ) {
				return Support::error( 'photo', 'Facebook image posts require an image attachment.' ); }
			$url = wp_get_attachment_url( $payload['media_id'] );
			if ( ! $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				return Support::error( 'photo_url', 'The image must have a publicly fetchable HTTPS URL.' ); }
		}
		return true;
	}
	public static function publish( array $account, array $payload ) {
		$valid = self::validate_post( $account, $payload );
		if ( is_wp_error( $valid ) ) {
			return $valid; }
		$photo = ! empty( $payload['media_id'] );
		$body  = $photo ? array(
			'url'       => wp_get_attachment_url( $payload['media_id'] ),
			'caption'   => $payload['body'],
			'published' => 'true',
		) : array( 'message' => $payload['body'] );
		if ( ! empty( $payload['link'] ) ) {
			if ( $photo ) {
				if ( ! in_array( $payload['link'], wp_extract_urls( $body['caption'] ), true ) ) {
					$body['caption'] .= "\n\n" . $payload['link']; }
			} else {
				$body['link'] = $payload['link']; }
		}
		$result = self::request( $account, $account['remote_id'] . ( $photo ? '/photos' : '/feed' ), array(), 'POST', $body );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$id = $result['post_id'] ?? $result['id'] ?? '';
		if ( ! $id || ! is_string( $id ) ) {
			return Support::error( 'publication_proof', 'Meta did not return a publication ID. Confirm remotely before retrying.', 502, array( 'ambiguous' => true ) ); }
		// Do not repeat a successful creation if permalink verification subsequently fails.
		$proof = self::request( $account, $id, array( 'fields' => 'id,permalink_url' ) );
		return array(
			'id'  => $id,
			'url' => ! is_wp_error( $proof ) && ! empty( $proof['permalink_url'] ) ? $proof['permalink_url'] : 'https://www.facebook.com/' . rawurlencode( $id ),
		);
	}
	public static function test( array $account ) {
		$result = self::request( $account, $account['remote_id'], array( 'fields' => 'id,name' ) );
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( (string) ( $result['id'] ?? '' ) !== $account['remote_id'] ) {
			return Support::error( 'identity', 'Page identity did not match the saved connection.' ); }
		Repository::account_health( (int) $account['id'], 'connected' );
		return array(
			'message' => 'Page access confirmed; publication permissions are checked separately at publish time.',
			'id'      => $result['id'],
		);
	}
	public static function sync( array $account, string $after = '' ) {
		$query = array(
			'fields' => 'id,message,created_time,permalink_url,reactions.limit(0).summary(true),comments.limit(0).summary(true)',
			'limit'  => 25,
		);
		if ( $after ) {
			$query['after'] = $after; }
		$result = self::request( $account, $account['remote_id'] . '/posts', $query );
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
			return Support::error( 'response', 'Meta returned an invalid posts response; the previous snapshot was retained.' ); }
		$meta                = $account['metadata'];
		$meta['posts']       = $result['data'] ?? array();
		$meta['posts_after'] = ! empty( $result['paging']['next'] ) ? ( $result['paging']['cursors']['after'] ?? '' ) : '';
		$meta['synced_at']   = Support::now();
		$meta['statistics']  = array(
			'posts_in_latest_batch' => count( $meta['posts'] ),
			'reactions_in_batch'    => array_sum( array_map( static fn( $p ) => (int) ( $p['reactions']['summary']['total_count'] ?? 0 ), $meta['posts'] ) ),
			'comments_in_batch'     => array_sum( array_map( static fn( $p ) => (int) ( $p['comments']['summary']['total_count'] ?? 0 ), $meta['posts'] ) ),
		);
		global $wpdb;
		$wpdb->update(
			Database::table( 'accounts' ),
			array(
				'metadata'   => Support::json( $meta ),
				'checked_at' => Support::now(),
			),
			array( 'id' => $account['id'] )
		);
		return array(
			'items' => $meta['posts'],
			'next'  => $meta['posts_after'],
		);
	}
}
