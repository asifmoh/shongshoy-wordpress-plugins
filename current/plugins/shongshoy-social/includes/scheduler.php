<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Scheduler {
	const HOOK = 'shss_queue_tick';
	public static function boot(): void {
		add_filter(
			'cron_schedules',
			static function ( $schedules ) {
				$schedules['shss_minute'] = array(
					'interval' => 60,
					'display'  => 'Shongshoy Social every minute',
				);
				return $schedules;
			}
		);
		add_action( self::HOOK, array( self::class, 'tick' ) );
		add_action( 'init', array( self::class, 'ensure' ), 99 );
	}
	public static function ensure(): void {
		if ( ! Database::ready() ) {
			return; }
		if ( function_exists( 'as_schedule_recurring_action' ) && did_action( 'action_scheduler_init' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK, array(), 'shongshoy-social' ) ) {
				as_schedule_recurring_action( time() + 60, 60, self::HOOK, array(), 'shongshoy-social', true ); }
			wp_clear_scheduled_hook( self::HOOK );
		} elseif ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'shss_minute', self::HOOK ); }
	}
	public static function stop(): void {
		wp_clear_scheduled_hook( self::HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), 'shongshoy-social' ); } }
	public static function approve( int $id, int $version, string $due, bool $now = false ) {
		if ( ! Support::can_publish() ) {
			return Support::error( 'permission', 'Publishing permission is required.', 403 ); }
		if ( ! Settings::get( 'live_enabled' ) || Settings::get( 'dry_run' ) ) {
			return Support::error( 'live_disabled', 'Enable live publishing and disable dry-run before approving remote publication.', 409 ); }
		return Support::lock(
			'queue',
			static function () use ( $id, $version, $due, $now ) {
				global $wpdb;
				$item = Repository::item( $id );
				if ( ! $item || (int) $item['version'] !== $version ) {
					return Support::error( 'stale', 'Reload the latest draft before approval.', 409 ); }
				if ( 'community' === $item['kind'] ) {
					return Support::error( 'community_manual', 'YouTube Community drafts must be copied to YouTube Studio manually.' ); }
				if ( ! trim( $item['body'] ) || empty( $item['metadata']['destinations'] ) ) {
					return Support::error( 'content', 'Text and at least one connected destination are required.' ); }
				if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'jobs' ) . " WHERE item_id=%d AND state NOT IN ('cancelled','failed') LIMIT 1", $id ) ) ) {
					return Support::error( 'queued', 'This revision is already queued or has started publication.', 409 ); }
				$due = $now ? Support::now() : $due;
				if ( ! preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $due ) || $due < Support::now() ) {
					return Support::error( 'time', 'Choose a future scheduling time.' ); }
				$jobs = array();
				foreach ( $item['metadata']['destinations'] as $account_id ) {
					$account = Repository::account( (int) $account_id );
					if ( is_wp_error( $account ) || 'connected' !== $account['state'] ) {
						return Support::error( 'account', 'Reconnect every destination before approval.' ); }
					$payload = array(
						'version'       => $version,
						'approved_hash' => Repository::item_hash( $item ),
						'title'         => $item['title'],
						'body'          => $item['metadata']['overrides'][ $account_id ] ?? $item['body'],
						'language'      => $item['language'],
						'source_id'     => (int) $item['source_id'],
						'link'          => $item['metadata']['include_link'] ? $item['source_url'] : '',
						'media_id'      => (int) $item['media_id'],
						'video'         => $item['metadata']['video'],
						'provider'      => $account['provider'],
					);
					$valid   = 'youtube' === $account['provider'] ? YouTube::validate_upload( $account, $payload ) : Facebook::validate_post( $account, $payload );
					if ( is_wp_error( $valid ) ) {
						return $valid; }
					$jobs[] = array(
						'item_id'     => $id,
						'account_id'  => $account_id,
						'comment_id'  => 0,
						'kind'        => 'publish',
						'idempotency' => hash( 'sha256', 'publish:' . $item['uuid'] . ':' . $version . ':' . $account_id ),
						'payload'     => Support::json( $payload ),
						'checkpoint'  => '',
						'state'       => 'scheduled',
						'due_at'      => $due,
						'remote_url'  => '',
						'error'       => '',
						'created_at'  => Support::now(),
						'updated_at'  => Support::now(),
					);
				}
				$wpdb->query( 'START TRANSACTION' );
				foreach ( $jobs as $job ) {
					if ( ! $wpdb->insert( Database::table( 'jobs' ), $job ) ) {
								$wpdb->query( 'ROLLBACK' );
								return Support::error( 'duplicate', 'A publication job already exists or could not be stored. No new jobs were approved.', 409 ); }
				}
				$ok = $wpdb->update(
					Database::table( 'items' ),
					array(
						'state'         => 'scheduled',
						'approved_by'   => get_current_user_id(),
						'approved_hash' => Repository::item_hash( $item ),
						'updated_at'    => Support::now(),
					),
					array(
						'id'      => $id,
						'version' => $version,
					)
				);
				if ( false === $ok ) {
					$wpdb->query( 'ROLLBACK' );
					return Support::error( 'storage', 'Approval could not be stored.', 500 ); }
				$wpdb->query( 'COMMIT' );
				Logger::write( 'info', 'approved', 'An approved revision was added to the publication queue.', array( 'item_id' => $id ) );
				return Repository::item( $id );
			}
		);
	}
	public static function tick() {
		if ( ! Database::ready() || Settings::get( 'paused' ) ) {
			return; }
		$previous_deadline = Http::$deadline;
		try {
			return Support::lock(
				'queue',
				static function () {
					Http::$deadline = microtime( true ) + 23;
					global $wpdb;
					$jobs = Database::table( 'jobs' );
					$wpdb->query( $wpdb->prepare( "UPDATE $jobs SET state='review',error=%s,updated_at=%s WHERE state='publishing' AND locked_at < %s", 'Worker interrupted; confirm the remote result before retrying.', Support::now(), gmdate( 'Y-m-d H:i:s', time() - 600 ) ) );
					self::run_rule();
					if ( ! Settings::get( 'live_enabled' ) || Settings::get( 'dry_run' ) ) {
						return; }
					$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $jobs WHERE state IN ('scheduled','remote_scheduled') AND due_at<=%s ORDER BY due_at ASC,id ASC LIMIT 1", Support::now() ), ARRAY_A );
					if ( ! $job ) {
						return; }
					$account = Repository::account( (int) $job['account_id'], true );
					if ( is_wp_error( $account ) || 'connected' !== ( $account['state'] ?? '' ) ) {
						self::fail( $job, is_wp_error( $account ) ? $account : Support::error( 'account', 'Destination is disconnected.' ) );
						return; }
					$payload = Support::decode( $job['payload'] );
					if ( 'publish' === $job['kind'] ) {
						$item = Repository::item( (int) $job['item_id'] );
						if ( ! $item || ! $item['approved_by'] || ! hash_equals( $item['approved_hash'], $payload['approved_hash'] ?? '' ) || ! hash_equals( Repository::item_hash( $item ), $item['approved_hash'] ) || ! user_can( (int) $item['approved_by'], 'publish_shss_social' ) ) {
							self::fail( $job, Support::error( 'approval', 'Approval changed, or the approver no longer has publishing permission.' ) );
							return; }
					} else {
						$valid = Comments::validate_job( $job, $payload );
						if ( is_wp_error( $valid ) ) {
							self::fail( $job, $valid );
							return; }
					}
					$claimed = $wpdb->query( $wpdb->prepare( "UPDATE $jobs SET state='publishing',locked_at=%s,attempts=attempts+1,updated_at=%s WHERE id=%d AND state=%s", Support::now(), Support::now(), $job['id'], $job['state'] ) );
					if ( 1 !== $claimed ) {
						return; }
					$job['attempts']++;
					try {
						$result = Support::lock(
							'account:' . $account['id'],
							static function () use ( $job, $payload, $account ) {
								$account = Repository::account( (int) $account['id'], true );
								if ( is_wp_error( $account ) ) {
									return $account; }
								if ( 'connected' !== $account['state'] ) {
									return Support::error( 'account', 'Destination is disconnected.' ); }
								if ( 'reply' === $job['kind'] ) {
									return Comments::publish_reply( $job, $account, $payload ); }
								if ( 'remote_scheduled' === $job['state'] ) {
									return YouTube::verify_scheduled( $account, $job ); }
								return 'facebook' === $account['provider'] ? Facebook::publish( $account, $payload ) : YouTube::upload_step( $account, $payload, $job );
							}
						);
					} catch ( \Throwable $e ) {
						$result = Support::error( 'exception', 'Publication was interrupted. Review the remote account before retrying.', 500, array( 'ambiguous' => true ) ); }
					if ( is_wp_error( $result ) ) {
						self::fail( $job, $result ); } elseif ( ! empty( $result['continue'] ) ) {
						$wpdb->update(
							$jobs,
							array(
								'state'      => 'scheduled',
								'attempts'   => 0,
								'due_at'     => gmdate( 'Y-m-d H:i:s', time() + 60 ),
								'updated_at' => Support::now(),
							),
							array( 'id' => $job['id'] )
						);
						} else {
							$state  = ! empty( $result['publish_at'] ) ? 'remote_scheduled' : 'published';
							$values = array(
								'state'      => $state,
								'remote_id'  => Support::text( $result['id'] ?? '', 191 ),
								'remote_url' => Support::url( $result['url'] ?? '' ),
								'error'      => '',
								'updated_at' => Support::now(),
							);
							if ( 'remote_scheduled' === $state ) {
								$values['due_at'] = $result['publish_at']; }
							if ( ! $values['remote_id'] || false === $wpdb->update( $jobs, $values, array( 'id' => $job['id'] ) ) ) {
								self::fail( $job, Support::error( 'proof', 'Remote publication may have succeeded but its proof could not be persisted.', 500, array( 'ambiguous' => true ) ) );
								return;
							}
							if ( 'reply' === $job['kind'] ) {
								Comments::mark_replied( $job, $values['remote_id'] ); }
							Logger::write(
								'info',
								'publication_confirmed',
								'Platform returned a confirmed publication ID.',
								array(
									'job_id'     => $job['id'],
									'account_id' => $account['id'],
								)
							);
						}
						self::refresh_item( (int) $job['item_id'] );
				}
			);
		} finally {
			Http::$deadline = $previous_deadline; }
	}
	public static function fail( array $job, \WP_Error $error ): void {
		global $wpdb;
		$data = (array) $error->get_error_data();
		if ( 'shss_busy' === $error->get_error_code() ) {
			$data['retryable'] = true;
			$job['attempts']   = max( 0, (int) $job['attempts'] - 1 );
			$wpdb->update( Database::table( 'jobs' ), array( 'attempts' => $job['attempts'] ), array( 'id' => $job['id'] ) );
		}
		$ambiguous = ! empty( $data['ambiguous'] );
		$retry     = ! $ambiguous && ! empty( $data['retryable'] ) && (int) $job['attempts'] < 5;
			$state = $ambiguous ? 'review' : ( $retry ? ( ! empty( $job['remote_id'] ) ? 'remote_scheduled' : 'scheduled' ) : 'failed' );
		$delay     = max( min( DAY_IN_SECONDS, (int) ( $data['retry_after'] ?? 0 ) ), min( 3600, 60 * ( 2 ** min( 6, (int) $job['attempts'] ) ) ) + wp_rand( 0, 30 ) );
		$wpdb->update(
			Database::table( 'jobs' ),
			array(
				'state'      => $state,
				'error'      => Support::text( $error->get_error_message(), 800 ),
				'due_at'     => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				'updated_at' => Support::now(),
			),
			array( 'id' => $job['id'] )
		);
		if ( 'shss_authentication' === $error->get_error_code() ) {
			Repository::account_health( (int) $job['account_id'], 'reconnect' ); }
		Logger::write(
			'review' === $state ? 'warning' : 'error',
			'publication_' . $state,
			$error->get_error_message(),
			array(
				'job_id'  => $job['id'],
				'code'    => $error->get_error_code(),
				'attempt' => $job['attempts'],
			)
		);
		if ( ! empty( $job['item_id'] ) ) {
			self::refresh_item( (int) $job['item_id'] ); }
	}
	public static function refresh_item( int $id ): void {
		if ( ! $id ) {
			return;
		} global $wpdb;
		$states = $wpdb->get_col( $wpdb->prepare( 'SELECT state FROM ' . Database::table( 'jobs' ) . " WHERE item_id=%d AND state!='cancelled'", $id ) );
		if ( ! $states ) {
			$wpdb->update(
				Database::table( 'items' ),
				array(
					'state'      => 'cancelled',
					'updated_at' => Support::now(),
				),
				array( 'id' => $id )
			);
			return; }
		$state = 'published';
		foreach ( array( 'scheduled', 'remote_scheduled', 'failed', 'review', 'publishing' ) as $candidate ) {
			if ( in_array( $candidate, $states, true ) ) {
				$state = $candidate; }
		}
		$wpdb->update(
			Database::table( 'items' ),
			array(
				'state'      => $state,
				'updated_at' => Support::now(),
			),
			array( 'id' => $id )
		);
	}
	public static function dry_run( int $id ) {
		$item = Repository::item( $id );
		if ( ! $item ) {
			return Support::error( 'item', 'Item not found.', 404 ); }
		$out = array();
		foreach ( $item['metadata']['destinations'] as $destination ) {
			$account = Repository::account( (int) $destination );
			if ( is_wp_error( $account ) ) {
				return $account; }
			$payload = array(
				'body'     => $item['metadata']['overrides'][ $destination ] ?? $item['body'],
				'title'    => $item['title'],
				'link'     => $item['metadata']['include_link'] ? $item['source_url'] : '',
				'media_id' => (int) $item['media_id'],
				'video'    => $item['metadata']['video'],
			);
			$valid   = 'youtube' === $account['provider'] ? YouTube::validate_upload( $account, $payload ) : Facebook::validate_post( $account, $payload );
			$out[]   = array(
				'account_id' => $destination,
				'platform'   => $account['provider'],
				'valid'      => ! is_wp_error( $valid ),
				'error'      => is_wp_error( $valid ) ? $valid->get_error_message() : '',
				'payload'    => $payload,
			);
		}
		Logger::write( 'info', 'dry_run', 'Local validation completed without any publishing API call.', array( 'item_id' => $id ) );
		return array(
			'dry_run'      => true,
			'destinations' => $out,
		);
	}
	public static function save_rule( array $input, int $id = 0 ) {
		if ( ! Support::can_publish() ) {
			return Support::error( 'permission', 'Publishing permission required.', 403 ); }
		$frequency = $input['frequency'] ?? 'daily';
		$time      = Support::text( $input['time'] ?? '09:00', 5 );
		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'custom' ), true ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return Support::error( 'schedule', 'Invalid recurrence or time.' ); }
		$weekdays = array_values( array_unique( array_map( 'absint', is_array( $input['weekdays'] ?? null ) ? $input['weekdays'] : array( 1, 2, 3, 4, 5, 6, 7 ) ) ) );
		if ( ! $weekdays || array_diff( $weekdays, range( 1, 7 ) ) ) {
			return Support::error( 'weekdays', 'Choose valid weekdays.' ); }
		$destinations = array_values( array_unique( array_map( 'absint', is_array( $input['destinations'] ?? null ) ? $input['destinations'] : array() ) ) );
		foreach ( $destinations as $account_id ) {
			$account = Repository::account( $account_id );
			if ( is_wp_error( $account ) || 'facebook' !== $account['provider'] ) {
				return Support::error( 'destination', 'Recurring social posts require Facebook Page destinations.' ); }
		}
		$topics   = array_values( array_filter( array_map( static fn( $v ) => Support::text( $v, 255 ), is_array( $input['topics'] ?? null ) ? $input['topics'] : array() ) ) );
		$language = in_array( $input['language'] ?? '', array( 'bn', 'en', 'bilingual' ), true ) ? $input['language'] : 'bn';
		$config   = array(
			'frequency'    => $frequency,
			'time'         => $time,
			'weekdays'     => $weekdays,
			'language'     => $language,
			'destinations' => $destinations,
			'topics'       => array_slice( $topics, 0, 100 ),
			'mode'         => in_array( $input['mode'] ?? '', array( 'article', 'standalone', 'alternating' ), true ) ? $input['mode'] : 'alternating',
			'auto_approve' => false,
			'owner_id'     => get_current_user_id(),
			'timezone'     => Settings::get( 'timezone' ),
		);
		$next     = self::next_occurrence( $config );
		if ( is_wp_error( $next ) ) {
			return $next; }
		global $wpdb;
		$name   = Support::text( $input['name'] ?? '', 255 );
		$values = array(
			'name'       => $name ? $name : 'Social schedule',
			'config'     => Support::json( $config ),
			'enabled'    => true === ( $input['enabled'] ?? false ) ? 1 : 0,
			'next_at'    => $next,
			'updated_at' => Support::now(),
		);
		$ok     = $id ? $wpdb->update( Database::table( 'rules' ), $values, array( 'id' => $id ) ) : $wpdb->insert( Database::table( 'rules' ), $values );
		return false === $ok ? Support::error( 'storage', 'Recurrence could not be saved.' ) : Repository::row( 'rules', $id ? $id : (int) $wpdb->insert_id );
	}
	public static function next_occurrence( array $config, ?int $after = null ) {
		try {
			$after = $after ?? time();
			$date  = ( new \DateTimeImmutable( '@' . $after ) )->setTimezone( new \DateTimeZone( $config['timezone'] ) );
			for ( $day = 0; $day < 15; $day++ ) {
				$local = $date->modify( '+' . $day . ' days' );
				if ( 'daily' !== $config['frequency'] && ! in_array( (int) $local->format( 'N' ), $config['weekdays'], true ) ) {
					continue; }
				$next = Support::local_time( $local->format( 'Y-m-d' ) . 'T' . $config['time'], $config['timezone'] );
				if ( ! is_wp_error( $next ) && strtotime( $next . ' UTC' ) > $after ) {
					return $next; }
			}
		} catch ( \Throwable $e ) {
		}
		return Support::error( 'recurrence', 'No valid occurrence found. Review timezone and weekdays.' );
	}
	private static function run_rule() {
		// Rule generation uses the same queue lock; generation never approves itself implicitly.
		global $wpdb;
		$rule = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'rules' ) . ' WHERE enabled=1 AND next_at<=%s ORDER BY next_at ASC LIMIT 1', Support::now() ), ARRAY_A );
		if ( ! $rule ) {
			return; }
		$config = Support::decode( $rule['config'] );
		$next   = self::next_occurrence( $config );
		if ( is_wp_error( $next ) ) {
			$wpdb->update( Database::table( 'rules' ), array( 'enabled' => 0 ), array( 'id' => $rule['id'] ) );
			Logger::write( 'warning', 'recurrence_invalid', 'Draft recurrence was disabled because its next occurrence is invalid.' );
			return;
		}
		$args      = array( (int) $rule['id'], $rule['next_at'], (int) $rule['counter'] );
		$timestamp = wp_next_scheduled( 'shss_generate_rule', $args );
		if ( ! $timestamp ) {
			$timestamp = time() + 1;
			$queued    = wp_schedule_single_event( $timestamp, 'shss_generate_rule', $args, true );
			if ( is_wp_error( $queued ) || ! $queued ) {
				Logger::write( 'warning', 'recurrence_queue', 'A recurring draft could not be queued; its occurrence was retained for retry.' );
				return;
			}
		}
		$stored = $wpdb->update(
			Database::table( 'rules' ),
			array(
				'enabled'    => is_wp_error( $next ) ? 0 : 1,
				'next_at'    => is_wp_error( $next ) ? null : $next,
				'last_at'    => Support::now(),
				'counter'    => (int) $rule['counter'] + 1,
				'updated_at' => Support::now(),
			),
			array( 'id' => $rule['id'] )
		);
		if ( false === $stored ) {
			wp_unschedule_event( $timestamp, 'shss_generate_rule', $args );
			Logger::write( 'warning', 'recurrence_storage', 'The recurring draft checkpoint could not be saved; generation was not started.' );
		}
	}
}
