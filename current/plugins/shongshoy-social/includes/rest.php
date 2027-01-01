<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public static function register(): void {
		$routes = array(
			'/dashboard'                  => array( 'GET', 'dashboard' ),
			'/settings'                   => array( 'GET,POST', 'settings' ),
			'/settings/export'            => array( 'GET', 'export' ),
			'/settings/import'            => array( 'POST', 'import' ),
			'/items'                      => array( 'GET,POST', 'items' ),
			'/items/(?P<id>\d+)'          => array( 'GET,POST', 'item' ),
			'/items/(?P<id>\d+)/(?P<command>approve|duplicate|dry-run)' => array( 'POST', 'item_action' ),
			'/articles'                   => array( 'GET', 'articles' ),
			'/ai/generate'                => array( 'POST', 'generate' ),
			'/ai/test'                    => array( 'POST', 'test_ai' ),
			'/accounts'                   => array( 'GET', 'accounts' ),
			'/accounts/discover-facebook' => array( 'POST', 'discover' ),
			'/accounts/(?P<id>\d+)/(?P<command>test|sync|disconnect|comments|video)' => array( 'POST', 'account_action' ),
			'/jobs'                       => array( 'GET', 'jobs' ),
			'/jobs/(?P<id>\d+)/(?P<command>cancel|retry|reconcile)' => array( 'POST', 'job_action' ),
			'/comments'                   => array( 'GET', 'comments' ),
			'/comments/(?P<id>\d+)'       => array( 'POST', 'comment_save' ),
			'/comments/(?P<id>\d+)/(?P<command>generate|approve|replies|moderate)' => array( 'POST', 'comment_action' ),
			'/rules'                      => array( 'GET,POST', 'rules' ),
			'/rules/(?P<id>\d+)'          => array( 'POST,DELETE', 'rule' ),
			'/calendar'                   => array( 'GET', 'calendar' ),
			'/analytics'                  => array( 'GET', 'analytics' ),
			'/logs'                       => array( 'GET', 'logs' ),
			'/queue/run'                  => array( 'POST', 'run' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				'shss/v1',
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( self::class, $route[1] ),
					'permission_callback' => array( Support::class, 'can_manage' ),
				)
			); }
	}
	private static function input( \WP_REST_Request $request ): array {
		$input = $request->get_json_params();
		return is_array( $input ) ? $input : array(); }
	public static function dashboard(): array {
		global $wpdb;
		$counts = array();
		foreach ( array( 'items', 'jobs', 'comments' ) as $table ) {
			$counts[ $table ] = $wpdb->get_results( 'SELECT state,COUNT(*) AS total FROM ' . Database::table( $table ) . ' GROUP BY state', ARRAY_A ); }
		$timezone = new \DateTimeZone( Settings::get( 'timezone' ) );
		$today    = ( new \DateTimeImmutable( 'now', $timezone ) )->setTime( 0, 0 )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		return array(
			'counts'           => $counts,
			'accounts'         => Repository::accounts(),
			'settings'         => array_intersect_key( Settings::all(), array_flip( array( 'live_enabled', 'dry_run', 'paused', 'timezone', 'ai_provider' ) ) ),
			'today_published'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Database::table( 'jobs' ) . " WHERE state='published' AND updated_at>=%s", $today ) ),
			'upcoming'         => $wpdb->get_results( 'SELECT id,item_id,account_id,state,due_at FROM ' . Database::table( 'jobs' ) . " WHERE state IN ('scheduled','remote_scheduled') ORDER BY due_at ASC LIMIT 10", ARRAY_A ),
			'next_cron'        => wp_next_scheduled( Scheduler::HOOK ) ? wp_next_scheduled( Scheduler::HOOK ) : null,
			'action_scheduler' => function_exists( 'as_schedule_recurring_action' ),
			'encryption'       => Secrets::available(),
			'schema'           => (int) get_option( 'shss_schema' ),
			'version'          => SHSS_VERSION,
		);
	}
	public static function settings( \WP_REST_Request $request ) {
		return 'GET' === $request->get_method() ? ( current_user_can( 'manage_options' ) ? Settings::public_values() : Support::error( 'permission', 'Administrator access required.', 403 ) ) : Settings::save( self::input( $request ) ); }
	public static function export() {
		return current_user_can( 'manage_options' ) ? Settings::export() : Support::error( 'permission', 'Administrator access required.', 403 ); }
	public static function import( \WP_REST_Request $request ) {
		$input = self::input( $request );
		if ( 'shongshoy-social' !== ( $input['plugin'] ?? '' ) || ! is_array( $input['settings'] ?? null ) ) {
			return Support::error( 'import', 'Select a Shongshoy Social settings export.' ); }
		$settings                  = array_intersect_key( $input['settings'], Settings::defaults() );
		$settings['live_enabled']  = false;
		$settings['dry_run']       = true;
		$settings['paused']        = true;
		$settings['ai_authorized'] = false;
		return Settings::save( $settings );
	}
	public static function items( \WP_REST_Request $request ) {
		return 'GET' === $request->get_method() ? Repository::list_items( $request->get_params() ) : Repository::save_item( self::input( $request ) ); }
	public static function item( \WP_REST_Request $request ) {
		return 'GET' === $request->get_method() ? ( Repository::item( (int) $request['id'] ) ?? Support::error( 'item', 'Social draft not found.', 404 ) ) : Repository::save_item( self::input( $request ), (int) $request['id'] ); }
	public static function item_action( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$input = self::input( $request );
		if ( 'duplicate' === $request['command'] ) {
			return Repository::duplicate( $id ); }
		if ( 'dry-run' === $request['command'] ) {
			return Scheduler::dry_run( $id ); }
		$now = true === ( $input['now'] ?? false );
		$due = $now ? Support::now() : Support::local_time( Support::text( $input['due'] ?? '' ), Settings::get( 'timezone' ) );
		if ( is_wp_error( $due ) ) {
			return $due; }
		$result = Scheduler::approve( $id, absint( $input['version'] ?? 0 ), $due, $now );
		if ( ! is_wp_error( $result ) && $now ) {
			Scheduler::tick();
			return Repository::item( $id ); }
		return $result;
	}
	public static function articles( \WP_REST_Request $request ): array {
		return AI::articles( Support::text( $request['q'] ?? '', 200 ), Support::text( $request['language'] ?? '', 12 ) ); }
	public static function generate( \WP_REST_Request $request ) {
		return AI::generate( self::input( $request ) ); }
	public static function test_ai() {
		return AI::test(); }
	public static function accounts(): array {
		return Repository::accounts(); }
	public static function discover() {
		return Facebook::discover(); }
	public static function account_action( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$input = self::input( $request );
		if ( 'disconnect' === $request['command'] ) {
			return self::disconnect_account( $id ); }
		$previous_deadline = Http::$deadline;
		try {
			return Support::lock(
				'account:' . $id,
				static function () use ( $id, $input, $request ) {
					$account = Repository::account( $id, true );
					if ( is_wp_error( $account ) ) {
						return $account; }
					Http::$deadline = microtime( true ) + 23;
					if ( 'test' === $request['command'] ) {
						return 'facebook' === $account['provider'] ? Facebook::test( $account ) : YouTube::test( $account ); }
					if ( 'connected' !== $account['state'] && 'test' !== $request['command'] ) {
						return Support::error( 'account', 'Reconnect the destination first.' ); }
					if ( 'sync' === $request['command'] ) {
						return 'facebook' === $account['provider'] ? Facebook::sync( $account, Support::text( $input['cursor'] ?? '', 2000 ) ) : YouTube::sync( $account, Support::text( $input['cursor'] ?? '', 2000 ) ); }
					if ( 'comments' === $request['command'] ) {
						return Comments::sync( $account, $input ); }
					if ( ! Support::can_publish() || ! Settings::get( 'live_enabled' ) || Settings::get( 'dry_run' ) || 'youtube' !== $account['provider'] ) {
						return Support::error( 'permission', 'Live publishing authorization is required for video changes.', 403 ); }
					return YouTube::update_video( $account, Support::text( $input['video_id'] ?? '', 40 ), $input );
				}
			);
		} finally {
			Http::$deadline = $previous_deadline; }
	}
	private static function disconnect_account( int $id ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Support::error( 'permission', 'Administrator access required.', 403 ); }
		return Support::lock(
			'queue',
			static function () use ( $id ) {
				return Support::lock(
					'account:' . $id,
					static function () use ( $id ) {
						global $wpdb;
						$account = Repository::account( $id );
						if ( is_wp_error( $account ) ) {
							return $account; }
						$jobs  = Database::table( 'jobs' );
						$items = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT item_id FROM $jobs WHERE account_id=%d AND item_id>0 AND state IN ('scheduled','failed','remote_scheduled')", $id ) );
						$wpdb->query( 'START TRANSACTION' );
						$cleared   = $wpdb->update(
							Database::table( 'accounts' ),
							array(
								'credentials' => '',
								'state'       => 'disconnected',
								'updated_at'  => Support::now(),
							),
							array( 'id' => $id )
						);
						$cancelled = $wpdb->query( $wpdb->prepare( "UPDATE $jobs SET state='cancelled',updated_at=%s WHERE account_id=%d AND state IN ('scheduled','failed') AND checkpoint='' AND remote_id=''", Support::now(), $id ) );
						$review    = $wpdb->query( $wpdb->prepare( "UPDATE $jobs SET state='review',error=%s,updated_at=%s WHERE account_id=%d AND state IN ('scheduled','failed','remote_scheduled') AND (checkpoint!='' OR remote_id!='')", 'Account disconnected. The remote upload or schedule may still exist; review it on the platform.', Support::now(), $id ) );
						if ( false === $cleared || false === $cancelled || false === $review ) {
							$wpdb->query( 'ROLLBACK' );
							return Support::error( 'storage', 'Disconnect could not be stored; no local state was changed.' ); }
						$wpdb->query( 'COMMIT' );
						foreach ( $items as $item_id ) {
							Scheduler::refresh_item( (int) $item_id ); }
						Logger::write( 'info', 'disconnected', 'Local credentials removed. Existing remote uploads/schedules require platform-side review.', array( 'account_id' => $id ) );
						return array( 'disconnected' => true );
					}
				);
			}
		);
	}
	public static function jobs( \WP_REST_Request $request ): array {
		global $wpdb;
		$page  = max( 1, min( 10000, absint( $request['page'] ?? 1 ) ) );
		$where = '1=1';
		if ( $request['state'] ) {
			$where .= $wpdb->prepare( ' AND state=%s', Support::text( $request['state'], 24 ) ); }
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,item_id,account_id,comment_id,kind,state,attempts,due_at,remote_id,remote_url,error,updated_at,(checkpoint!='') AS upload_started FROM " . Database::table( 'jobs' ) . " WHERE $where ORDER BY due_at DESC,id DESC LIMIT 50 OFFSET %d", ( $page - 1 ) * 50 ), ARRAY_A );
		return array(
			'items' => $rows,
			'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'jobs' ) . " WHERE $where" ),
			'page'  => $page,
		);
	}
	public static function job_action( \WP_REST_Request $request ) {
		if ( ! Support::can_publish() ) {
			return Support::error( 'permission', 'Publishing permission is required.', 403 ); }
		return Support::lock(
			'queue',
			static function () use ( $request ) {
				global $wpdb;
				$id  = (int) $request['id'];
				$job = Repository::row( 'jobs', $id );
				if ( ! $job ) {
					return Support::error( 'job', 'Job not found.', 404 ); }
				$input = self::input( $request );
				if ( 'cancel' === $request['command'] ) {
					if ( ! in_array( $job['state'], array( 'scheduled', 'failed' ), true ) || $job['checkpoint'] || $job['remote_id'] ) {
						return Support::error( 'job_started', 'This job has started. Remote publications and remote YouTube schedules cannot be undone by cancelling a local queue entry.' ); }
					$values = array(
						'state'      => 'cancelled',
						'updated_at' => Support::now(),
					);
				} elseif ( 'retry' === $request['command'] ) {
					$payload = Support::decode( $job['payload'] );
					$account = Repository::account( (int) $job['account_id'] );
					$recheck = ! is_wp_error( $account ) && 'youtube' === $account['provider'] && ! empty( $job['remote_id'] ) && ! empty( $payload['video']['publish_at'] ) && 'publish' === $job['kind'];
					if ( 'failed' !== $job['state'] || ( ! empty( $job['remote_id'] ) && ! $recheck ) ) {
						return Support::error( 'job_review', 'Only failed local work or a known scheduled YouTube visibility check can be retried.' ); }
					$values = array(
						'state'      => $recheck ? 'remote_scheduled' : 'scheduled',
						'attempts'   => 0,
						'due_at'     => Support::now(),
						'updated_at' => Support::now(),
					);
				} else {
					if ( 'review' !== $job['state'] ) {
						return Support::error( 'job_review', 'Only an uncertain job can be reconciled.' ); }
					$remote = Support::text( $input['remote_id'] ?? '', 191 );
					if ( ! $remote ) {
						if ( true !== ( $input['confirmed_not_published'] ?? false ) ) {
							return Support::error( 'confirmation', 'Confirm on the remote platform that nothing was published before retrying.' ); }
						$values = array(
							'state'      => 'scheduled',
							'attempts'   => 0,
							'due_at'     => Support::now(),
							'updated_at' => Support::now(),
							'error'      => '',
						);
					} else {
						$account = Repository::account( (int) $job['account_id'], true );
						if ( is_wp_error( $account ) ) {
										return $account; }
						if ( 'reply' === $job['kind'] ) {
							return Support::error( 'reply_review', 'Reconcile reply uncertainty manually on the platform; this release will not attach an unverified reply ID.' ); }
						if ( 'facebook' === $account['provider'] ) {
							$proof = Facebook::request( $account, $remote, array( 'fields' => 'id,from,permalink_url' ) );
							if ( is_wp_error( $proof ) || ( $proof['from']['id'] ?? '' ) !== $account['remote_id'] ) {
								return Support::error( 'proof', 'Remote post ownership could not be verified.' ); }
							$url = $proof['permalink_url'] ?? 'https://www.facebook.com/' . rawurlencode( $remote );
						} else {
							$proof = YouTube::request(
								$account,
								'GET',
								'videos',
								array(
									'part' => 'snippet,status',
									'id'   => $remote,
								)
							);
							if ( is_wp_error( $proof ) || ( $proof['items'][0]['snippet']['channelId'] ?? '' ) !== $account['remote_id'] ) {
								return Support::error( 'proof', 'Remote video ownership could not be verified.' ); }
							$url = 'https://www.youtube.com/watch?v=' . rawurlencode( $remote );
						}
						$values = array(
							'state'      => 'published',
							'remote_id'  => $remote,
							'remote_url' => $url,
							'error'      => '',
							'updated_at' => Support::now(),
						);
						if ( 'youtube' === $account['provider'] && ! empty( Support::decode( $job['payload'] )['video']['publish_at'] ) && 'public' !== ( $proof['items'][0]['status']['privacyStatus'] ?? '' ) ) {
							$values['state']  = 'remote_scheduled';
							$values['due_at'] = gmdate( 'Y-m-d H:i:s', max( time() + 300, (int) strtotime( Support::decode( $job['payload'] )['video']['publish_at'] . ' UTC' ) ) );
						}
					}
				}
				if ( false === $wpdb->update( Database::table( 'jobs' ), $values, array( 'id' => $id ) ) ) {
					return Support::error( 'storage', 'Job state could not be updated.' ); }
				Scheduler::refresh_item( (int) $job['item_id'] );
				Logger::write( 'info', 'job_' . $request['command'], 'An administrator changed a queue job.', array( 'job_id' => $id ) );
				return array( 'ok' => true );
			}
		);
	}
	public static function comments( \WP_REST_Request $request ): array {
		global $wpdb;
		$page  = max( 1, min( 10000, absint( $request['page'] ?? 1 ) ) );
		$where = '1=1';
		if ( $request['account_id'] ) {
			$where .= $wpdb->prepare( ' AND account_id=%d', absint( $request['account_id'] ) ); }
		if ( $request['state'] ) {
			$where .= $wpdb->prepare( ' AND state=%s', Support::text( $request['state'], 24 ) ); }
		return array(
			'items' => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'comments' ) . " WHERE $where ORDER BY id DESC LIMIT 25 OFFSET %d", ( $page - 1 ) * 25 ), ARRAY_A ),
			'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'comments' ) . " WHERE $where" ),
			'page'  => $page,
		);
	}
	public static function comment_save( \WP_REST_Request $request ) {
		return Comments::save_draft( (int) $request['id'], self::input( $request ) ); }
	public static function comment_action( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$input = self::input( $request );
		if ( 'generate' === $request['command'] ) {
			return Comments::draft( $id ); }
		if ( 'approve' === $request['command'] ) {
			$result = Comments::approve( $id );
			if ( ! is_wp_error( $result ) ) {
				Scheduler::tick();
			} return $result; }
		$comment = Repository::row( 'comments', $id );
		if ( ! $comment ) {
			return Support::error( 'comment', 'Comment not found.', 404 ); }
		$account = Repository::account( (int) $comment['account_id'], true );
		if ( is_wp_error( $account ) ) {
			return $account; }
		return 'replies' === $request['command'] ? Comments::replies( $account, $comment, Support::text( $input['cursor'] ?? '', 2000 ) ) : Comments::moderate( $account, $comment, Support::text( $input['action'] ?? '', 30 ) );
	}
	public static function rules( \WP_REST_Request $request ) {
		global $wpdb;
		return 'GET' === $request->get_method() ? $wpdb->get_results( 'SELECT * FROM ' . Database::table( 'rules' ) . ' ORDER BY next_at ASC LIMIT 200', ARRAY_A ) : Scheduler::save_rule( self::input( $request ) ); }
	public static function rule( \WP_REST_Request $request ) {
		if ( ! Support::can_publish() ) {
			return Support::error( 'permission', 'Publishing permission required.', 403 );
		} if ( 'DELETE' === $request->get_method() ) {
			global $wpdb;
			$wpdb->delete( Database::table( 'rules' ), array( 'id' => (int) $request['id'] ) );
			return array( 'deleted' => true );
		} return Scheduler::save_rule( self::input( $request ), (int) $request['id'] ); }
	public static function calendar( \WP_REST_Request $request ) {
		global $wpdb;
		$month = Support::text( $request['month'] ?? gmdate( 'Y-m' ), 7 );
		if ( ! preg_match( '/^\d{4}-(?:0[1-9]|1[0-2])$/', $month ) ) {
			return Support::error( 'month', 'Invalid calendar month.' ); }
		$zone  = new \DateTimeZone( Settings::get( 'timezone' ) );
		$start = new \DateTimeImmutable( $month . '-01 00:00:00', $zone );
		$end   = $start->modify( '+1 month' );
		return array(
			'month'    => $month,
			'timezone' => $zone->getName(),
			'items'    => $wpdb->get_results( $wpdb->prepare( 'SELECT j.id,j.item_id,j.account_id,j.state,j.due_at,i.title,i.language FROM ' . Database::table( 'jobs' ) . ' j LEFT JOIN ' . Database::table( 'items' ) . ' i ON i.id=j.item_id WHERE j.due_at >= %s AND j.due_at < %s ORDER BY j.due_at ASC LIMIT 2000', $start->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ), $end->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) ), ARRAY_A ),
		);
	}
	public static function analytics(): array {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		return array(
			'usage'                   => $wpdb->get_results( $wpdb->prepare( 'SELECT provider,model,bucket,SUM(units) AS units,SUM(input_tokens) AS input_tokens,SUM(output_tokens) AS output_tokens,SUM(estimated_cost) AS estimated_cost,DATE(created_at) AS day FROM ' . Database::table( 'usage' ) . ' WHERE created_at>=%s GROUP BY provider,model,bucket,DATE(created_at) ORDER BY day DESC LIMIT 1000', $since ), ARRAY_A ),
			'publications'            => $wpdb->get_results( $wpdb->prepare( 'SELECT state,COUNT(*) AS total,DATE(updated_at) AS day FROM ' . Database::table( 'jobs' ) . ' WHERE updated_at >= %s GROUP BY state,DATE(updated_at) ORDER BY day DESC', $since ), ARRAY_A ),
			'accounts'                => Repository::accounts(),
			'quota_is_local_estimate' => true,
		);
	}
	public static function logs( \WP_REST_Request $request ): array {
		global $wpdb;
		$page  = max( 1, min( 10000, absint( $request['page'] ?? 1 ) ) );
		$where = '1=1';
		if ( in_array( $request['level'] ?? '', array( 'info', 'warning', 'error' ), true ) ) {
			$where .= $wpdb->prepare( ' AND level=%s', $request['level'] ); }
		return array(
			'items' => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'logs' ) . " WHERE $where ORDER BY id DESC LIMIT 50 OFFSET %d", ( $page - 1 ) * 50 ), ARRAY_A ),
			'total' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'logs' ) . " WHERE $where" ),
			'page'  => $page,
		);
	}
	public static function run() {
		if ( ! Support::can_publish() ) {
			return Support::error( 'permission', 'Publishing permission required.', 403 );
		} Scheduler::tick();
		return array( 'message' => 'One bounded queue cycle was requested.' ); }
}
