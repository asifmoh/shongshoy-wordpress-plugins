<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class YouTube {
	const API = 'https://www.googleapis.com/youtube/v3/';
	public static function token( array $account ) {
		// Reuse a token refreshed earlier in this request and reject a disconnected stale snapshot.
		$current = Repository::account( (int) $account['id'], true );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( 'connected' !== $current['state'] ) {
			return Support::error( 'authentication', 'Reconnect the YouTube channel.', 401 ); }
		$credentials = $current['credentials'];
		if ( ! empty( $credentials['access_token'] ) && ( $credentials['expires_at'] ?? 0 ) > time() + 90 ) {
			return $credentials['access_token']; }
		$secret = OAuth::secret( 'google' );
		if ( is_wp_error( $secret ) ) {
			return $secret; }
		if ( ! $secret || ! Settings::get( 'google_client_id' ) || empty( $credentials['refresh_token'] ) ) {
			return Support::error( 'authentication', 'Reconnect the YouTube channel with offline access.', 401 ); }
		$result = Http::request(
			'POST',
			'https://oauth2.googleapis.com/token',
			array(),
			array(
				'grant_type'    => 'refresh_token',
				'client_id'     => Settings::get( 'google_client_id' ),
				'client_secret' => $secret,
				'refresh_token' => $credentials['refresh_token'],
			)
		);
		if ( is_wp_error( $result ) ) {
			$data = (array) $result->get_error_data();
			if ( 'shss_authentication' === $result->get_error_code() || in_array( $data['code'] ?? '', array( 'invalid_grant', 'invalid_client', 'unauthorized_client' ), true ) ) {
				Repository::account_health( (int) $account['id'], 'reconnect' );
				return Support::error( 'authentication', 'Google authorization is no longer valid. Reconnect the channel.', 401 );
			}
			$data['ambiguous'] = false;
			$data['retryable'] = ! empty( $data['retryable'] ) || 'shss_transport' === $result->get_error_code();
			$result->add_data( $data );
			return $result;
		}
		if ( empty( $result['access_token'] ) ) {
			return Support::error( 'token_response', 'Google did not return a usable access token.', 502, array( 'retryable' => true ) ); }
		$credentials['access_token'] = $result['access_token'];
		$credentials['expires_at']   = time() + (int) ( $result['expires_in'] ?? 3600 );
		if ( isset( $result['scope'] ) ) {
			$credentials['scopes'] = explode( ' ', $result['scope'] ); }
		$box = Secrets::seal( $credentials, 'account:youtube:' . $account['remote_id'] );
		if ( is_wp_error( $box ) ) {
			return $box; }
		global $wpdb;
		if ( false === $wpdb->update(
			Database::table( 'accounts' ),
			array(
				'credentials' => $box,
				'updated_at'  => Support::now(),
			),
			array( 'id' => $account['id'] )
		) ) {
			return Support::error( 'storage', 'Refreshed credentials could not be persisted.' ); }
		return $credentials['access_token'];
	}
	public static function request( array $account, string $method, string $path, array $query = array(), ?array $body = null, int $units = 1 ) {
		if ( ! preg_match( '#^[A-Za-z]+(?:/[A-Za-z]+)?$#', $path ) ) {
			return Support::error( 'path', 'Invalid YouTube API resource.' ); }
		$token = self::token( $account );
		if ( is_wp_error( $token ) ) {
			return $token; }
		$result = Http::json( $method, add_query_arg( $query, self::API . $path ), array( 'Authorization' => 'Bearer ' . $token ), $body );
		Repository::usage( 'youtube', '', $units );
		if ( is_wp_error( $result ) && 'shss_authentication' === $result->get_error_code() ) {
			Repository::account_health( (int) $account['id'], 'reconnect' ); }
		return $result;
	}
	public static function test( array $account ) {
		$result = self::request(
			$account,
			'GET',
			'channels',
			array(
				'part' => 'snippet,statistics,contentDetails',
				'mine' => 'true',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result; }
		$channel = $result['items'][0] ?? null;
		if ( ! $channel || $channel['id'] !== $account['remote_id'] ) {
			return Support::error( 'channel_identity', 'The active grant does not belong to the saved YouTube channel. Reconnect the intended Brand Account.' ); }
		$meta                         = $account['metadata'];
		$meta['statistics']           = $channel['statistics'] ?? array();
		$meta['uploads_playlist']     = $channel['contentDetails']['relatedPlaylists']['uploads'] ?? '';
		$meta['identity_verified_at'] = time();
		global $wpdb;
		$wpdb->update(
			Database::table( 'accounts' ),
			array(
				'metadata'   => Support::json( $meta ),
				'state'      => 'connected',
				'checked_at' => Support::now(),
			),
			array( 'id' => $account['id'] )
		);
		return array(
			'message'    => 'Authorized YouTube channel identity confirmed.',
			'channel'    => $channel['id'],
			'statistics' => $meta['statistics'],
		);
	}
	public static function file( int $id ) {
		$file    = get_attached_file( $id );
		$path    = $file ? realpath( $file ) : false;
		$uploads = wp_upload_dir();
		$root    = realpath( $uploads['basedir'] );
		if ( ! $path || ! $root || ! str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) || ! is_readable( $path ) || 'attachment' !== get_post_type( $id ) ) {
			return Support::error( 'video_file', 'Select a readable local video attachment inside WordPress uploads.' ); }
		$mime = get_post_mime_type( $id );
		if ( ! is_string( $mime ) || ! str_starts_with( $mime, 'video/' ) || filesize( $path ) < 1 ) {
			return Support::error( 'video_file', 'A nonempty video file is required. Empty videos cannot simulate Community Posts.' ); }
		return array(
			'path' => $path,
			'size' => filesize( $path ),
			'mime' => $mime,
		);
	}
	public static function validate_upload( array $account, array $payload ) {
		if ( ! Settings::get( 'youtube_upload' ) || ! array_intersect( array( 'https://www.googleapis.com/auth/youtube.upload', 'https://www.googleapis.com/auth/youtube.force-ssl' ), $account['metadata']['scopes'] ?? array() ) ) {
			return Support::error( 'scope', 'Enable YouTube uploads and reconnect with the upload permission.' ); }
		if ( ! trim( $payload['title'] ?? '' ) || mb_strlen( $payload['title'] ?? '' ) > 100 || mb_strlen( $payload['body'] ?? '' ) > 5000 ) {
			return Support::error( 'video_metadata', 'YouTube title must be 1–100 characters and description at most 5,000 characters.' ); }
		if ( preg_match( '/[<>]/', $payload['title'] . $payload['body'] ) ) {
			return Support::error( 'video_metadata', 'YouTube title/description cannot contain angle brackets.' ); }
		$file = self::file( (int) ( $payload['media_id'] ?? 0 ) );
		if ( is_wp_error( $file ) ) {
			return $file; }
		return true;
	}
	private static function checkpoint( array $job, array $value ) {
		$box = Secrets::seal( $value, 'job:' . $job['id'] );
		if ( is_wp_error( $box ) ) {
			return $box; }
		global $wpdb;
		return false === $wpdb->update(
			Database::table( 'jobs' ),
			array(
				'checkpoint' => $box,
				'updated_at' => Support::now(),
			),
			array( 'id' => $job['id'] )
		) ? Support::error( 'checkpoint', 'Upload checkpoint could not be persisted.', 500, array( 'ambiguous' => true ) ) : true;
	}
	public static function valid_session( string $url ): bool {
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && 'www.googleapis.com' === wp_parse_url( $url, PHP_URL_HOST ) && '/upload/youtube/v3/videos' === wp_parse_url( $url, PHP_URL_PATH ) && ! wp_parse_url( $url, PHP_URL_USER ) && ! wp_parse_url( $url, PHP_URL_FRAGMENT );
	}
	public static function upload_step( array $account, array $payload, array $job ) {
		$valid = self::validate_upload( $account, $payload );
		if ( is_wp_error( $valid ) ) {
			return $valid; }
		$file  = self::file( (int) $payload['media_id'] );
		$token = self::token( $account );
		if ( is_wp_error( $token ) ) {
			return $token; }
		$checkpoint = $job['checkpoint'] ? Secrets::open( $job['checkpoint'], 'job:' . $job['id'] ) : array();
		if ( is_wp_error( $checkpoint ) ) {
			return $checkpoint; }
		if ( ! empty( $checkpoint['video_id'] ) ) {
			return self::upload_result( $checkpoint['video_id'], $payload ); }
		$headers = array( 'Authorization' => 'Bearer ' . $token );
		if ( empty( $checkpoint['session'] ) ) {
			$identity = self::test( $account );
			if ( is_wp_error( $identity ) ) {
				return $identity; }
			$status = array(
				'privacyStatus'           => $payload['video']['privacy'],
				'selfDeclaredMadeForKids' => (bool) $payload['video']['made_for_kids'],
				'containsSyntheticMedia'  => (bool) $payload['video']['synthetic_media'],
			);
			if ( ! empty( $payload['video']['publish_at'] ) ) {
				if ( $payload['video']['publish_at'] <= Support::now() ) {
					return Support::error( 'publish_time', 'The requested YouTube publication time has passed. Reschedule the draft.' );
				} $status['privacyStatus'] = 'private';
				$status['publishAt']       = gmdate( 'c', strtotime( $payload['video']['publish_at'] . ' UTC' ) ); }
			$metadata = array(
				'snippet' => array(
					'title'       => $payload['title'],
					'description' => $payload['body'],
					'tags'        => $payload['video']['tags'],
					'categoryId'  => (string) $payload['video']['category_id'],
				),
				'status'  => $status,
			);
			$response = Http::request(
				'POST',
				'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status',
				$headers + array(
					'Content-Type'            => 'application/json; charset=UTF-8',
					'X-Upload-Content-Length' => (string) $file['size'],
					'X-Upload-Content-Type'   => $file['mime'],
				),
				Support::json( $metadata ),
				true
			);
			Repository::usage( 'youtube', '', 1, 0, 0, 'video_uploads' );
			if ( is_wp_error( $response ) ) {
				return $response; }
			$session = wp_remote_retrieve_header( $response, 'location' );
			if ( ! is_string( $session ) || ! self::valid_session( $session ) ) {
				return Support::error( 'upload_session', 'Google returned an invalid upload-session destination.' ); }
			$checkpoint = array(
				'session' => $session,
				'size'    => $file['size'],
				'mtime'   => filemtime( $file['path'] ),
				'offset'  => 0,
			);
			$saved      = self::checkpoint( $job, $checkpoint );
			if ( is_wp_error( $saved ) ) {
				return $saved; }
			return array( 'continue' => true );
		}
		if ( ! self::valid_session( $checkpoint['session'] ) || $checkpoint['size'] !== $file['size'] || filemtime( $file['path'] ) !== $checkpoint['mtime'] ) {
			return Support::error( 'video_changed', 'The source file or upload session changed. Review and create a new draft.' ); }
		// Query the acknowledged offset before every chunk; a lost response never causes a second upload.
		$probe = Http::request(
			'PUT',
			$checkpoint['session'],
			$headers + array(
				'Content-Length' => '0',
				'Content-Range'  => 'bytes */' . $file['size'],
			),
			'',
			true
		);
		if ( is_wp_error( $probe ) ) {
			$data              = (array) $probe->get_error_data();
			$data['ambiguous'] = false;
			$data['retryable'] = ! empty( $data['retryable'] ) || 'shss_transport' === $probe->get_error_code();
			$probe->add_data( $data );
			return $probe; }
		$code = (int) wp_remote_retrieve_response_code( $probe );
		if ( in_array( $code, array( 200, 201 ), true ) ) {
			return self::complete_upload( $job, $checkpoint, $probe, $payload ); }
		$range  = wp_remote_retrieve_header( $probe, 'range' );
		$offset = 0;
		if ( $range && ! preg_match( '/^bytes=0-(\d+)$/', $range, $match ) ) {
			return Support::error( 'upload_range', 'Google returned an invalid acknowledged byte range.' ); }
		if ( $range ) {
			$offset = (int) $match[1] + 1; }
		if ( $offset < 0 || $offset >= $file['size'] ) {
			return Support::error( 'upload_range', 'Upload completion requires remote verification.', 409, array( 'ambiguous' => true ) ); }
		$length = min( 2097152, $file['size'] - $offset );
		$handle = fopen( $file['path'], 'rb' );
		if ( ! $handle || 0 !== fseek( $handle, $offset ) ) {
			if ( is_resource( $handle ) ) {
				fclose( $handle );
			} return Support::error( 'video_read', 'The local video chunk could not be read.' ); }
		$bytes = fread( $handle, $length );
		fclose( $handle );
		if ( false === $bytes || strlen( $bytes ) !== $length ) {
			return Support::error( 'video_read', 'The local video chunk was incomplete.' ); }
		$response = Http::request(
			'PUT',
			$checkpoint['session'],
			$headers + array(
				'Content-Type'   => $file['mime'],
				'Content-Length' => (string) $length,
				'Content-Range'  => 'bytes ' . $offset . '-' . ( $offset + $length - 1 ) . '/' . $file['size'],
			),
			$bytes,
			true
		);
		if ( is_wp_error( $response ) ) {
			$data              = (array) $response->get_error_data();
			$data['ambiguous'] = false;
			$data['retryable'] = ! empty( $data['retryable'] ) || 'shss_transport' === $response->get_error_code();
			$response->add_data( $data );
			return $response; }
		if ( in_array( (int) wp_remote_retrieve_response_code( $response ), array( 200, 201 ), true ) ) {
			return self::complete_upload( $job, $checkpoint, $response, $payload ); }
		$checkpoint['offset'] = $offset;
		$saved                = self::checkpoint( $job, $checkpoint );
		return is_wp_error( $saved ) ? $saved : array( 'continue' => true );
	}
	private static function complete_upload( array $job, array $checkpoint, array $response, array $payload ) {
		$json = Support::decode( wp_remote_retrieve_body( $response ) );
		if ( empty( $json['id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{6,32}$/', $json['id'] ) ) {
			return Support::error( 'video_proof', 'Upload completion did not return a video ID. Confirm remotely before retrying.', 502, array( 'ambiguous' => true ) ); }
		$checkpoint['video_id'] = $json['id'];
		$saved                  = self::checkpoint( $job, $checkpoint );
		return is_wp_error( $saved ) ? $saved : self::upload_result( $json['id'], $payload );
	}
	private static function upload_result( string $id, array $payload ): array {
		return array(
			'id'         => $id,
			'url'        => 'https://www.youtube.com/watch?v=' . rawurlencode( $id ),
			'publish_at' => $payload['video']['publish_at'] ?? '',
		); }
	public static function verify_scheduled( array $account, array $job ) {
		$result = self::request(
			$account,
			'GET',
			'videos',
			array(
				'part' => 'snippet,status,processingDetails',
				'id'   => $job['remote_id'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result; }
		$video = $result['items'][0] ?? null;
		if ( ! $video || $video['snippet']['channelId'] !== $account['remote_id'] ) {
			return Support::error( 'video', 'Scheduled video could not be verified.' ); }
		if ( 'public' !== ( $video['status']['privacyStatus'] ?? '' ) ) {
			return Support::error(
				'video_pending',
				'YouTube has not confirmed public visibility. Check processing, policy restrictions and publication time in YouTube Studio.',
				409,
				array(
					'retryable'   => true,
					'retry_after' => 300,
				)
			); }
		return array(
			'id'  => $job['remote_id'],
			'url' => $job['remote_url'],
		);
	}
	public static function sync( array $account, string $page_token = '' ) {
		$playlist = $account['metadata']['uploads_playlist'] ?? '';
		if ( ! $playlist ) {
			$tested = self::test( $account );
			if ( is_wp_error( $tested ) ) {
				return $tested;
			} $fresh  = Repository::account( (int) $account['id'], true );
			$playlist = $fresh['metadata']['uploads_playlist']; }
		$query = array(
			'part'       => 'snippet,contentDetails',
			'playlistId' => $playlist,
			'maxResults' => 25,
		);
		if ( $page_token ) {
			$query['pageToken'] = $page_token; }
		$list = self::request( $account, 'GET', 'playlistItems', $query );
		if ( is_wp_error( $list ) ) {
			return $list; }
		if ( ! isset( $list['items'] ) || ! is_array( $list['items'] ) ) {
			return Support::error( 'response', 'YouTube returned an invalid video-list response; previous data was retained.' ); }
		$ids    = array_filter( array_map( static fn( $v ) => $v['contentDetails']['videoId'] ?? '', $list['items'] ?? array() ) );
		$videos = $ids ? self::request(
			$account,
			'GET',
			'videos',
			array(
				'part' => 'snippet,status,statistics',
				'id'   => implode( ',', $ids ),
			)
		) : array( 'items' => array() );
		if ( is_wp_error( $videos ) ) {
			return $videos; }
		$meta                = $account['metadata'];
		$meta['videos']      = $videos['items'];
		$meta['videos_next'] = $list['nextPageToken'] ?? '';
		$meta['synced_at']   = Support::now();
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
			'items' => $meta['videos'],
			'next'  => $meta['videos_next'],
		);
	}
	public static function update_video( array $account, string $id, array $input ) {
		if ( ! Settings::get( 'youtube_manage' ) || ! in_array( 'https://www.googleapis.com/auth/youtube.force-ssl', $account['metadata']['scopes'] ?? array(), true ) ) {
			return Support::error( 'scope', 'Enable YouTube video management and reconnect with the required permission.' ); }
		$current = self::request(
			$account,
			'GET',
			'videos',
			array(
				'id'   => $id,
				'part' => 'snippet,status',
			)
		);
		if ( is_wp_error( $current ) ) {
			return $current; }
		$video = $current['items'][0] ?? null;
		if ( ! $video || $video['snippet']['channelId'] !== $account['remote_id'] ) {
			return Support::error( 'ownership', 'This video does not belong to the connected channel.', 403 ); }
		$snippet = array_intersect_key( $video['snippet'], array_flip( array( 'title', 'description', 'tags', 'categoryId', 'defaultLanguage', 'defaultAudioLanguage' ) ) );
		$status  = array_intersect_key( $video['status'], array_flip( array( 'privacyStatus', 'license', 'embeddable', 'publicStatsViewable', 'selfDeclaredMadeForKids', 'containsSyntheticMedia', 'publishAt' ) ) );
		if ( isset( $input['title'] ) ) {
			$snippet['title'] = Support::text( $input['title'], 100 ); }
		if ( isset( $input['description'] ) ) {
			$snippet['description'] = Support::body( $input['description'], 5000 ); }
		if ( isset( $input['tags'] ) && is_array( $input['tags'] ) ) {
			$snippet['tags'] = array_slice( array_map( static fn( $t ) => Support::text( $t, 100 ), $input['tags'] ), 0, 50 ); }
		if ( isset( $input['privacy'] ) && in_array( $input['privacy'], array( 'public', 'private', 'unlisted' ), true ) ) {
			$status['privacyStatus'] = $input['privacy'];
			if ( 'private' !== $input['privacy'] ) {
				unset( $status['publishAt'] ); }
		}
		if ( ! empty( $input['publish_at'] ) ) {
			$when = Support::local_time( Support::text( $input['publish_at'] ), Settings::get( 'timezone' ) );
			if ( is_wp_error( $when ) || $when <= Support::now() ) {
				return Support::error( 'time', 'Choose a valid future publication time.' );
			} $status['privacyStatus'] = 'private';
			$status['publishAt']       = gmdate( 'c', strtotime( $when . ' UTC' ) ); }
		if ( isset( $input['publish_at'] ) && '' === $input['publish_at'] ) {
			unset( $status['publishAt'] ); }
		return self::request(
			$account,
			'PUT',
			'videos',
			array( 'part' => 'snippet,status' ),
			array(
				'id'      => $id,
				'snippet' => $snippet,
				'status'  => $status,
			),
			50
		);
	}
}
