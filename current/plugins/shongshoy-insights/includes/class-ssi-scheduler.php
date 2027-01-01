<?php
/**
 * One daily bounded maintenance cycle.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Scheduler {
	private const HOOK = 'ssi_daily_maintenance';
	private const LOCK = 'ssi_daily_sync_lock';
	private const WORKER = 'ssi_maintenance_task';
	private const QUEUE = 'ssi_maintenance_queue_v1';

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( self::WORKER, array( __CLASS__, 'work' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'ensure_schedule' ), 50 );
		if ( wp_doing_cron() ) {
			add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 50 );
		}
	}

	public static function ensure_schedule() {
		self::schedule_worker( self::queue() );
		if ( ! SSI_Settings::get( 'maintenance_enabled' ) ) {
			if ( wp_next_scheduled( self::HOOK ) ) { wp_clear_scheduled_hook( self::HOOK ); }
			return;
		}
		if ( wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		wp_schedule_single_event( self::next_run_timestamp(), self::HOOK );
	}

	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		self::ensure_schedule();
	}

	public static function run() {
		$result = self::locked( static function () {
			$queue = self::queue();
			if ( ! $queue || ! in_array( $queue['status'], array( 'queued', 'running' ), true ) ) {
				$started = microtime( true );
				$job = SSI_DB::start_job( 'daily_cycle' );
				if ( ! $job ) { return new WP_Error( 'ssi_database_write', 'The daily cycle could not be recorded.' ); }
				$queue = array( 'id' => wp_generate_uuid4(), 'job_id' => $job, 'started' => $started, 'status' => 'queued', 'index' => 0, 'attempts' => 0, 'next_at' => time() + 10, 'results' => array(), 'error' => '' );
				self::save_queue( $queue );
			}
			return self::schedule_worker( $queue );
		} );
		self::ensure_schedule();
		if ( is_wp_error( $result ) ) { return $result; }
		// CLI can drain the same durable queue; web requests only enqueue bounded work.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$deadline = microtime( true ) + 240;
			while ( microtime( true ) < $deadline - 65 ) {
				$queue = self::queue();
				if ( ! $queue || ! in_array( $queue['status'], array( 'queued', 'running' ), true ) ) { break; }
				$result = self::work( $queue['id'], $queue['index'] );
				if ( is_wp_error( $result ) ) { return $result; }
			}
		}
		$queue = self::queue();
		return array( 'state' => $queue['status'], 'results' => $queue['results'] );
	}

	public static function queue() {
		$queue = get_option( self::QUEUE, array() );
		return is_array( $queue ) && isset( $queue['id'], $queue['status'], $queue['index'], $queue['results'], $queue['started'], $queue['job_id'] ) && is_string( $queue['id'] ) && is_string( $queue['status'] ) && is_numeric( $queue['index'] ) && (int) $queue['index'] >= 0 && (int) $queue['index'] <= self::task_count() && is_numeric( $queue['started'] ) && is_numeric( $queue['job_id'] ) && is_array( $queue['results'] ) ? $queue : array();
	}

	private static function tasks() {
		return array( 'cleanup', 'content_audit', 'link_health', 'redirect_hits' );
	}

	public static function task_count() { return count( self::tasks() ); }

	public static function next_worker_scheduled() {
		$queue = self::queue();
		return $queue && in_array( $queue['status'], array( 'queued', 'running' ), true ) ? wp_next_scheduled( self::WORKER, array( $queue['id'], (int) $queue['index'] ) ) : false;
	}

	private static function save_queue( array $queue ) {
		$queue['updated_at'] = current_time( 'mysql' );
		if ( ! update_option( self::QUEUE, $queue, false ) && get_option( self::QUEUE ) !== $queue ) {
			throw new RuntimeException( 'The daily queue checkpoint could not be saved.' );
		}
		update_option( 'ssi_last_maintenance', array( 'status' => $queue['status'], 'finished_at' => $queue['updated_at'], 'summary' => $queue['results'], 'error' => $queue['error'], 'duration_ms' => (int) round( ( microtime( true ) - $queue['started'] ) * 1000 ) ), false );
	}

	private static function schedule_worker( array $queue ) {
		if ( ! $queue || ! in_array( $queue['status'], array( 'queued', 'running' ), true ) ) { return true; }
		$args = array( $queue['id'], (int) $queue['index'] );
		if ( wp_next_scheduled( self::WORKER, $args ) ) { return true; }
		// Different task arguments avoid WP-Cron's ten-minute duplicate-event rejection.
		$result = wp_schedule_single_event( max( time() + 10, (int) ( $queue['next_at'] ?? 0 ) ), self::WORKER, $args, true );
		return false === $result ? new WP_Error( 'ssi_schedule_failed', 'The daily task could not be scheduled. Check WordPress cron storage.' ) : $result;
	}

	public static function work( $id, $index ) {
		$result = self::locked( static function () use ( $id, $index ) {
			$queue = self::queue();
			if ( ! $queue || $id !== $queue['id'] || (int) $index !== (int) $queue['index'] || ! in_array( $queue['status'], array( 'queued', 'running' ), true ) ) { return true; }
			$tasks = self::tasks();
			$name = $tasks[ (int) $index ] ?? '';
			if ( ! $name ) { throw new RuntimeException( 'Invalid daily task checkpoint.' ); }
			if ( ! empty( $queue['active_job'] ) && false === SSI_DB::finish_job( $queue['active_job'], $queue['task_started'] ?? $queue['started'], array(), 'The worker was interrupted before saving its result. Resuming its durable checkpoint.', 'failed' ) ) {
				throw new RuntimeException( 'The interrupted task log could not be recovered.' );
			}
			wp_clear_scheduled_hook( self::WORKER, array( $id, (int) $index ) );
			$queue['status'] = 'running';
			$queue['attempts'] = (int) ( $queue['attempts'] ?? 0 ) + 1;
			$queue['next_at'] = time() + 31 * MINUTE_IN_SECONDS;
			self::save_queue( $queue );
			self::schedule_worker( $queue );
			$started = microtime( true );
			$job = SSI_DB::start_job( 'task_' . $name );
			$queue['active_job'] = $job;
			$queue['task_started'] = $started;
			self::save_queue( $queue );
			try {
				if ( ! $job ) { throw new RuntimeException( 'The daily task could not be recorded.' ); }
				if ( $queue['attempts'] > 2 ) { throw new RuntimeException( 'This task was interrupted twice. Its maintenance checkpoint is preserved for the next daily cycle.' ); }
				$deadline = $started + ( defined( 'WP_CLI' ) && WP_CLI ? 60 : 23 );
				$callbacks = array(
					'cleanup' => array( 'SSI_DB', 'cleanup' ),
					'content_audit' => array( 'SSI_Audit', 'run' ),
					'link_health' => array( 'SSI_Link_Checker', 'run' ),
					'redirect_hits' => array( 'SSI_Redirect_Hits', 'flush' ),
				);
				$value = call_user_func( $callbacks[ $name ], in_array( $name, array( 'cleanup', 'redirect_hits' ), true ) ? $started + 3 : $deadline );
				if ( is_wp_error( $value ) ) { $value = array( 'state' => 'ssi_budget' === $value->get_error_code() ? 'deferred' : 'error', 'message' => $value->get_error_message() ); }
			} catch ( Throwable $error ) {
				$value = array( 'state' => 'error', 'message' => sanitize_text_field( $error->getMessage() ) );
			}
			$task_error = ( 'error' === ( $value['state'] ?? '' ) ) ? sanitize_text_field( $value['message'] ?? 'Task failed.' ) : '';
			if ( $job && false === SSI_DB::finish_job( $job, $started, array( $name => $value ), $task_error, self::result_status( array( $value ), $task_error ) ) ) {
				$value = array( 'state' => 'error', 'message' => 'The task result could not be recorded.' );
			}
			$queue['results'][ $name ] = $value;
			$queue['index']++;
			$queue['attempts'] = 0;
			$queue['active_job'] = 0;
			unset( $queue['task_started'] );
			$queue['status'] = 'queued';
			$queue['next_at'] = time() + 120;
			$errors = array();
			foreach ( $queue['results'] as $task => $data ) { if ( 'error' === ( $data['state'] ?? '' ) ) { $errors[] = $task . ': ' . ( $data['message'] ?? 'Failed' ); } }
			$queue['error'] = implode( ' | ', $errors );
			if ( $queue['index'] >= count( $tasks ) ) {
				$queue['status'] = self::result_status( $queue['results'], '' );
				if ( false === SSI_DB::finish_job( $queue['job_id'], $queue['started'], $queue['results'], $queue['error'], $queue['status'] ) ) { throw new RuntimeException( 'The daily cycle result could not be recorded.' ); }
			}
			self::save_queue( $queue );
			wp_clear_scheduled_hook( self::WORKER, array( $id, (int) $index ) );
			return self::schedule_worker( $queue );
		} );
		if ( is_wp_error( $result ) ) {
			$queue = self::queue();
			self::schedule_worker( $queue );
		}
		return $result;
	}

	public static function retire_legacy_events() {
		foreach ( array( 'ssi_daily_sync', 'ssi_daily_task', 'ssi_connector_retry', 'ssi_connector_retry_worker' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	public static function stop_schedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_unschedule_hook( self::WORKER );
	}


	public static function locked( callable $callback ) {
		$token = wp_generate_uuid4();
		if ( ! self::acquire_lock( $token ) ) {
			return new WP_Error( 'ssi_sync_locked', __( 'A synchronization is already running. Retry after it finishes.', 'shongshoy-insights' ) );
		}
		try {
			return $callback();
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'ssi_sync_failed', sanitize_text_field( $throwable->getMessage() ) );
		} finally {
			self::release_lock( $token );
		}
	}

	public static function next_scheduled() {
		return wp_next_scheduled( self::HOOK );
	}

	private static function next_run_timestamp( $now = null ) {
		$hour = absint( SSI_Settings::get( 'sync_hour', 3 ) );
		$now  = $now instanceof DateTimeImmutable ? $now->setTimezone( wp_timezone() ) : new DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( $hour, 0, 0 );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	private static function acquire_lock( $token ) {
		$new_lock = array( 'token' => $token, 'time' => time() );
		if ( add_option( self::LOCK, $new_lock, '', 'no' ) ) {
			return true;
		}

		$current = get_option( self::LOCK, array() );
		if ( ! is_array( $current ) || empty( $current['time'] ) || (int) $current['time'] > time() - 30 * MINUTE_IN_SECONDS ) {
			return false;
		}

		global $wpdb;
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s",
				maybe_serialize( $new_lock ),
				self::LOCK,
				maybe_serialize( $current )
			)
		);
		if ( 1 === $changed ) {
			wp_cache_delete( self::LOCK, 'options' );
			return true;
		}
		return false;
	}

	private static function release_lock( $token ) {
		global $wpdb;
		$current = get_option( self::LOCK, array() );
		if ( ! is_array( $current ) || empty( $current['token'] ) || ! hash_equals( $token, (string) $current['token'] ) ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",
				self::LOCK,
				maybe_serialize( $current )
			)
		);
		wp_cache_delete( self::LOCK, 'options' );
	}

	private static function result_status( array $summary, $error ) {
		if ( '' !== $error ) {
			return 'failed';
		}
		$states = array();
		self::collect_states( $summary, $states );
		if ( in_array( 'error', $states, true ) || in_array( 'partial', $states, true ) ) {
			return 'partial';
		}
		if ( in_array( 'deferred', $states, true ) ) {
			$substantive = array_values( array_diff( $states, array( 'not_configured' ) ) );
			return $substantive && count( array_unique( $substantive ) ) === 1 && 'deferred' === reset( $substantive ) ? 'deferred' : 'partial';
		}
		return 'completed';
	}

	private static function collect_states( array $node, array &$states ) {
		if ( isset( $node['state'] ) && is_string( $node['state'] ) ) {
			$states[] = sanitize_key( $node['state'] );
		}
		foreach ( $node as $key => $value ) {
			if ( 'state' !== $key && is_array( $value ) ) {
				self::collect_states( $value, $states );
			}
		}
	}
}
