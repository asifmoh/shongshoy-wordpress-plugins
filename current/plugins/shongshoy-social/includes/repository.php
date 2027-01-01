<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Repository {
	public static function row( string $table, int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( $table ) . ' WHERE id=%d', $id ), ARRAY_A );
		return is_array( $row ) ? $row : null; }
	public static function account( int $id, bool $credentials = false ) {
		$row = self::row( 'accounts', $id );
		if ( ! $row ) {
			return Support::error( 'account', 'Connected account not found.', 404 ); }
		$box = $row['credentials'];
		unset( $row['credentials'] );
		$row['metadata'] = Support::decode( $row['metadata'] );
		if ( $credentials ) {
			$row['credentials'] = Secrets::open( $box, 'account:' . $row['provider'] . ':' . $row['remote_id'] );
			if ( is_wp_error( $row['credentials'] ) ) {
				return $row['credentials']; }
		}
		return $row;
	}
	public static function accounts( string $provider = '' ): array {
		global $wpdb;
		$where = $provider ? $wpdb->prepare( ' WHERE provider=%s', $provider ) : '';
		$rows  = $wpdb->get_results( 'SELECT id,provider,remote_id,name,avatar,metadata,state,checked_at,created_at,updated_at FROM ' . Database::table( 'accounts' ) . $where . ' ORDER BY name ASC LIMIT 1000', ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['metadata'] = Support::decode( $row['metadata'] ); }
		return $rows;
	}
	public static function save_account( string $provider, string $remote_id, string $name, array $credentials, array $metadata = array(), string $avatar = '' ) {
		global $wpdb;
		if ( ! in_array( $provider, array( 'facebook', 'youtube' ), true ) || ! preg_match( '/^[A-Za-z0-9_-]{1,191}$/', $remote_id ) ) {
			return Support::error( 'identity', 'Invalid platform account identity.' ); }
		$box = Secrets::seal( $credentials, 'account:' . $provider . ':' . $remote_id );
		if ( is_wp_error( $box ) ) {
			return $box; }
		$id     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'accounts' ) . ' WHERE provider=%s AND remote_id=%s', $provider, $remote_id ) );
		$values = array(
			'provider'    => $provider,
			'remote_id'   => $remote_id,
			'name'        => Support::text( $name, 255 ),
			'avatar'      => Support::url( $avatar ),
			'credentials' => $box,
			'metadata'    => Support::json( $metadata ),
			'state'       => 'connected',
			'checked_at'  => Support::now(),
			'updated_at'  => Support::now(),
		);
		if ( $id ) {
			$result = $wpdb->update( Database::table( 'accounts' ), $values, array( 'id' => $id ) ); } else {
			$values['created_at'] = Support::now();
			$result               = $wpdb->insert( Database::table( 'accounts' ), $values );
			$id                   = (int) $wpdb->insert_id; }
			return false === $result ? Support::error( 'storage', 'Account could not be saved.', 500 ) : self::account( $id );
	}
	public static function account_health( int $id, string $state ): void {
		global $wpdb;
		$wpdb->update(
			Database::table( 'accounts' ),
			array(
				'state'      => $state,
				'checked_at' => Support::now(),
				'updated_at' => Support::now(),
			),
			array( 'id' => $id )
		); }
	public static function item( int $id ): ?array {
		$row = self::row( 'items', $id );
		if ( ! $row ) {
			return null; }
		$row['metadata'] = Support::decode( $row['metadata'] );
		global $wpdb;
		$row['jobs'] = $wpdb->get_results( $wpdb->prepare( "SELECT id,account_id,state,due_at,remote_id,remote_url,error,attempts,(checkpoint!='') AS upload_started FROM " . Database::table( 'jobs' ) . ' WHERE item_id=%d ORDER BY id ASC', $id ), ARRAY_A );
		return $row;
	}
	public static function item_hash( array $item ): string {
		return hash( 'sha256', Support::json( array_intersect_key( $item, array_flip( array( 'title', 'body', 'kind', 'language', 'topic', 'source_id', 'source_url', 'media_id', 'metadata', 'version' ) ) ) ) );
	}
	public static function save_item( array $input, int $id = 0 ) {
		return Support::lock(
			'queue',
			static function () use ( $input, $id ) {
				global $wpdb;
				$old = $id ? self::item( $id ) : null;
				if ( $id && ! $old ) {
					return Support::error( 'item', 'Social content not found.', 404 ); }
				if ( $old ) {
					if ( (int) ( $input['version'] ?? 0 ) !== (int) $old['version'] ) {
						return Support::error( 'stale', 'This item changed in another tab. Reload before editing.', 409 ); }
					if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'jobs' ) . " WHERE item_id=%d AND (state IN ('publishing','published','review','remote_scheduled') OR checkpoint!='' OR remote_id!='') LIMIT 1", $id ) ) ) {
						return Support::error( 'immutable', 'Publication has started. Duplicate this item to create a new version.', 409 ); }
				}
				$kind     = $input['kind'] ?? 'standalone';
				$language = $input['language'] ?? 'bn';
				if ( ! in_array( $kind, array( 'article', 'standalone', 'short', 'long', 'video', 'community' ), true ) || ! in_array( $language, array( 'bn', 'en', 'bilingual' ), true ) ) {
					return Support::error( 'content_type', 'Invalid content type or language.' ); }
				$title = Support::text( $input['title'] ?? '', 255 );
				$body  = Support::body( $input['body'] ?? '' );
				if ( is_string( $input['body'] ?? null ) && mb_strlen( $input['body'] ) > 60000 ) {
					return Support::error( 'body_length', 'Post text exceeds the 60,000-character safety limit. It was not silently truncated.' ); }
				if ( ! $title ) {
					return Support::error( 'title', 'An internal title is required.' ); }
				$source_id  = absint( $input['source_id'] ?? 0 );
				$source_url = '';
				if ( $source_id ) {
					$source = AI::article( $source_id );
					if ( is_wp_error( $source ) ) {
								return $source;
					} $source_url = $source['url']; }
				$meta       = is_array( $input['metadata'] ?? null ) ? $input['metadata'] : array();
				$clean_meta = array(
					'destinations' => array(),
					'overrides'    => array(),
					'video'        => array(),
					'ai'           => array(),
				);
				foreach ( array_slice( is_array( $meta['destinations'] ?? null ) ? $meta['destinations'] : array(), 0, 100 ) as $account_id ) {
					$account = self::account( absint( $account_id ) );
					if ( is_wp_error( $account ) || 'connected' !== $account['state'] ) {
						return Support::error( 'destination', 'One or more destinations are disconnected.' ); }
					if ( ( 'video' === $kind && 'youtube' !== $account['provider'] ) || ( ! in_array( $kind, array( 'video', 'community' ), true ) && 'facebook' !== $account['provider'] ) ) {
						return Support::error( 'platform', 'Text/article/image posts target Facebook; video items target YouTube. Community drafts are manual only.' ); }
					$clean_meta['destinations'][] = (int) $account['id'];
					if ( isset( $meta['overrides'][ $account['id'] ] ) ) {
						if ( is_string( $meta['overrides'][ $account['id'] ] ) && mb_strlen( $meta['overrides'][ $account['id'] ] ) > 60000 ) {
							return Support::error( 'body_length', 'A Page override exceeds 60,000 characters. It was not truncated.' ); }
						$clean_meta['overrides'][ $account['id'] ] = Support::body( $meta['overrides'][ $account['id'] ] ); }
				}
				$clean_meta['destinations'] = array_values( array_unique( $clean_meta['destinations'] ) );
				$clean_meta['include_link'] = ! empty( $meta['include_link'] );
				$video                      = is_array( $meta['video'] ?? null ) ? $meta['video'] : array();
				$clean_meta['video']        = array(
					'privacy'         => in_array( $video['privacy'] ?? '', array( 'private', 'public', 'unlisted' ), true ) ? $video['privacy'] : 'private',
					'category_id'     => absint( $video['category_id'] ?? 27 ),
					'tags'            => array_slice( array_filter( array_map( static fn( $v ) => Support::text( $v, 100 ), is_array( $video['tags'] ?? null ) ? $video['tags'] : array() ) ), 0, 50 ),
					'made_for_kids'   => ! empty( $video['made_for_kids'] ),
					'synthetic_media' => ! empty( $video['synthetic_media'] ),
					'publish_at'      => '',
				);
				if ( ! empty( $video['publish_at'] ) ) {
					$time = Support::local_time( Support::text( $video['publish_at'] ), Settings::get( 'timezone' ) );
					if ( is_wp_error( $time ) ) {
								return $time;
					} if ( $time <= Support::now() ) {
							return Support::error( 'publish_time', 'YouTube publication time must be in the future.' );
					} $clean_meta['video']['publish_at'] = $time;
					$clean_meta['video']['privacy']      = 'private'; }
				// Provider/model provenance is set by generation, not trusted from arbitrary submitted JSON.
				$clean_meta['ai'] = $old && (int) $old['source_id'] === $source_id ? ( $old['metadata']['ai'] ?? array() ) : array();
				$media_id         = absint( $input['media_id'] ?? 0 );
				if ( $media_id && ( ! current_user_can( 'edit_post', $media_id ) || 'attachment' !== get_post_type( $media_id ) ) ) {
					return Support::error( 'media', 'Select an accessible Media Library attachment.' ); }
				$values = array(
					'title'         => $title,
					'body'          => $body,
					'language'      => $language,
					'topic'         => Support::text( $input['topic'] ?? '', 255 ),
					'kind'          => $kind,
					'source_id'     => $source_id,
					'source_url'    => $source_url,
					'media_id'      => $media_id,
					'metadata'      => Support::json( $clean_meta ),
					'state'         => 'awaiting_approval' === ( $input['state'] ?? '' ) ? 'awaiting_approval' : 'draft',
					'version'       => $old ? (int) $old['version'] + 1 : 1,
					'approved_by'   => 0,
					'approved_hash' => '',
					'updated_at'    => Support::now(),
				);
				if ( $old ) {
					$wpdb->query( 'START TRANSACTION' );
					$cancelled = $wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'jobs' ) . " SET state='cancelled',updated_at=%s WHERE item_id=%d AND state IN ('scheduled','failed')", Support::now(), $id ) );
					if ( false === $cancelled ) {
						$wpdb->query( 'ROLLBACK' );
						return Support::error( 'storage', 'Pending jobs could not be invalidated; the old draft was retained.' ); }
					$ok = $wpdb->update(
						Database::table( 'items' ),
						$values,
						array(
							'id'      => $id,
							'version' => $old['version'],
						)
					);
					$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' );
				} else {
					$uuid     = is_string( $input['uuid'] ?? null ) && wp_is_uuid( $input['uuid'] ) ? $input['uuid'] : wp_generate_uuid4();
					$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'items' ) . ' WHERE uuid=%s', $uuid ) );
					if ( $existing ) {
								return self::item( $existing ); }
					$values += array(
						'uuid'       => $uuid,
						'author_id'  => get_current_user_id(),
						'created_at' => Support::now(),
					);
					$ok      = $wpdb->insert( Database::table( 'items' ), $values );
					$id      = (int) $wpdb->insert_id;
				}
				return ! $ok ? Support::error( 'storage', 'Social draft could not be saved.', 500 ) : self::item( $id );
			}
		);
	}
	public static function list_items( array $args = array() ): array {
		global $wpdb;
		$where = '1=1';
		$page  = max( 1, min( 10000, absint( $args['page'] ?? 1 ) ) );
		if ( ! empty( $args['state'] ) ) {
			$where .= $wpdb->prepare( ' AND state=%s', Support::text( $args['state'], 24 ) ); }
		if ( ! empty( $args['q'] ) ) {
			$q      = '%' . $wpdb->esc_like( Support::text( $args['q'], 200 ) ) . '%';
			$where .= $wpdb->prepare( ' AND (title LIKE %s OR body LIKE %s)', $q, $q ); }
		if ( ! empty( $args['kind'] ) ) {
			$where .= $wpdb->prepare( ' AND kind=%s', Support::text( $args['kind'], 24 ) ); }
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,uuid,title,language,topic,kind,state,version,created_at,updated_at FROM ' . Database::table( 'items' ) . " WHERE $where ORDER BY updated_at DESC,id DESC LIMIT 25 OFFSET %d", ( $page - 1 ) * 25 ), ARRAY_A );
		return array(
			'items' => $rows,
			'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'items' ) . " WHERE $where" ),
			'page'  => $page,
		);
	}
	public static function duplicate( int $id ) {
		$item = self::item( $id );
		if ( ! $item ) {
			return Support::error( 'item', 'Item not found.', 404 ); }
		unset( $item['id'], $item['uuid'], $item['version'] );
		$item['metadata']['video']['publish_at'] = '';
		if ( 'video' === $item['kind'] ) {
			$item['metadata']['video']['privacy'] = 'private'; }
		$item['title'] .= ' (copy)';
		$item['state']  = 'draft';
		return self::save_item( $item );
	}
	public static function usage( string $provider, string $model = '', int $units = 0, int $input = 0, int $output = 0, string $bucket = 'general' ): void {
		global $wpdb;
		$price = ( $input * (float) Settings::get( 'input_price' ) + $output * (float) Settings::get( 'output_price' ) ) / 1000000;
		$wpdb->insert(
			Database::table( 'usage' ),
			array(
				'provider'       => $provider,
				'model'          => Support::text( $model, 191 ),
				'bucket'         => $bucket,
				'units'          => max( 0, $units ),
				'input_tokens'   => max( 0, $input ),
				'output_tokens'  => max( 0, $output ),
				'estimated_cost' => ( Settings::get( 'input_price' ) || Settings::get( 'output_price' ) ) && in_array( $provider, array( 'openai', 'anthropic', 'ollama' ), true ) ? $price : null,
				'created_at'     => Support::now(),
			)
		);
	}
}
