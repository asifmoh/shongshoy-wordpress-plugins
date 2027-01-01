<?php
/** Insights-owned storage review and opt-in cleanup. */
defined( 'ABSPATH' ) || exit;

final class SSI_Maintenance {
	private const HOOK = 'ssi_retired_storage_cleanup';
	private const JOB = 'ssi_retired_storage_job';
	private const CACHE_HOOK = 'ssi_cleanup_owned_cache';
	private const CACHE_JOB = 'ssi_owned_cache_job';
	private const MAX_APPROVAL = 5000;

	private const RETIRED_OPTIONS = array( 'ssi_daily_queue_v1', 'ssi_connector_retries_v1' );

	private static function retired_options() {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( self::RETIRED_OPTIONS ), '%s' ) );
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name IN ({$marks}) ORDER BY option_name", self::RETIRED_OPTIONS
		), ARRAY_A );
	}

	private static function option_proofs( array $rows ) {
		$proofs = array();
		foreach ( $rows as $row ) {
			$proofs[ $row['option_name'] ] = SSI_Utils::hash( $row['option_value'] . '|' . $row['autoload'] );
		}
		return $proofs;
	}

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'work' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_ssi_storage_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_ssi_storage_backup', array( __CLASS__, 'backup' ) );
		add_action( 'admin_post_ssi_storage_cleanup', array( __CLASS__, 'approve' ) );
		add_action( 'admin_post_ssi_cleanup_owned_cache', array( __CLASS__, 'clear_cache' ) );
		add_action( self::CACHE_HOOK, array( __CLASS__, 'cache_batch' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'schedule_cache' ) );
	}

	public static function stop() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_unschedule_hook( self::CACHE_HOOK );
	}

	private static function predicate( $name ) {
		if ( ! in_array( $name, SSI_DB::RETIRED, true ) ) {
			return '';
		}
		if ( 'daily' === $name ) {
			// Preserve stored diagnostics and any source whose purpose is unknown.
			return "source IN ('local_views','local','jetpack','jetpack_stats','ga4','ga4_total','ga4_totals','gsc','gsc_recent','cloudflare')";
		}
		return '1=1';
	}

	private static function plan_key() {
		return 'ssi_storage_preview_' . get_current_user_id();
	}

	public static function preview() {
		self::guard( 'ssi_storage_preview' );
		global $wpdb;
		$name = $_POST['table'] ?? '';
		if ( 'legacy_options' === $name ) {
			$options = self::retired_options();
			set_transient( self::plan_key(), array(
				'name' => $name, 'count' => count( $options ), 'end' => count( $options ), 'proofs' => self::option_proofs( $options ),
				'token' => wp_generate_uuid4(), 'downloaded' => false,
			), 20 * MINUTE_IN_SECONDS );
			self::finish();
		}
		$predicate = self::predicate( $name );
		if ( ! $predicate ) {
			self::finish();
		}
		$table = SSI_DB::table( $name );
		$limit = self::MAX_APPROVAL;
		$summary = $wpdb->get_row(
			"SELECT COUNT(*) AS quantity,MAX(id) AS last_id FROM (SELECT id FROM {$table} WHERE {$predicate} ORDER BY id LIMIT {$limit}) AS preview_batch",
			ARRAY_A
		);
		if ( ! $summary || ! empty( $wpdb->last_error ) ) {
			wp_die( esc_html__( 'The approved table could not be read.', 'shongshoy-insights' ) );
		}
		set_transient( self::plan_key(), array(
			'name' => $name, 'count' => (int) $summary['quantity'], 'end' => (int) $summary['last_id'],
			'token' => wp_generate_uuid4(), 'downloaded' => false,
		), 20 * MINUTE_IN_SECONDS );
		self::finish();
	}

	public static function backup() {
		$plan = get_transient( self::plan_key() );
		self::guard( 'ssi_storage_backup_' . ( $plan['token'] ?? '' ), 'GET' );
		if ( 'legacy_options' === ( $plan['name'] ?? '' ) ) {
			$options = self::retired_options();
			if ( self::option_proofs( $options ) !== $plan['proofs'] ) {
				wp_die( esc_html__( 'The legacy options changed. Preview them again before downloading.', 'shongshoy-insights' ) );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="insights-retired-options.json"' );
			$backup = wp_json_encode( $options );
			if ( $backup ) {
				echo $backup;
				$plan['downloaded'] = true;
				set_transient( self::plan_key(), $plan, 20 * MINUTE_IN_SECONDS );
			}
			exit;
		}
		if ( empty( $plan['end'] ) || ! ( $predicate = self::predicate( $plan['name'] ) ) ) {
			self::finish();
		}
		global $wpdb;
		$table = SSI_DB::table( $plan['name'] );
		$count = 0;
		$cursor = 0;
		nocache_headers();
		header( 'Content-Type: application/x-ndjson; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="insights-' . $plan['name'] . '-' . wp_date( 'Y-m-d' ) . '.ndjson"' );
		echo wp_json_encode( array( 'table' => $plan['name'], 'count' => $plan['count'], 'end_id' => $plan['end'] ) ) . "\n";
		while ( $cursor < $plan['end'] ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id>%d AND id<=%d AND {$predicate} ORDER BY id LIMIT 200", $cursor, $plan['end'] ), ARRAY_A );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$encoded = wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				if ( ! $encoded ) {
					exit;
				}
				echo $encoded . "\n";
				$cursor = (int) $row['id'];
				++$count;
			}
		}
		if ( $count === $plan['count'] && ! $wpdb->last_error ) {
			$plan['downloaded'] = true;
			set_transient( self::plan_key(), $plan, 20 * MINUTE_IN_SECONDS );
		}
		exit;
	}

	public static function approve() {
		$plan = get_transient( self::plan_key() );
		self::guard( 'ssi_storage_cleanup_' . ( $plan['token'] ?? '' ) );
		if ( empty( $plan['downloaded'] ) || '1' !== ( $_POST['confirm'] ?? '' ) || ( 'legacy_options' !== $plan['name'] && ! self::predicate( $plan['name'] ) ) ) {
			wp_die( esc_html__( 'Preview and download the table backup before confirming cleanup.', 'shongshoy-insights' ) );
		}
		$result = SSI_DB::with_lock( 'storage_approval', static function () use ( $plan ) {
			$current = get_option( self::JOB, array() );
			if ( 'queued' === ( $current['status'] ?? '' ) ) {
				return new WP_Error( 'ssi_cleanup_active', 'A cleanup job is already queued.' );
			}
			$plan['status'] = 'queued';
			$plan['deleted'] = 0;
			$plan['failures'] = 0;
			return update_option( self::JOB, $plan, false );
		} );
		if ( true !== $result ) {
			wp_die( esc_html__( 'The cleanup job could not be queued.', 'shongshoy-insights' ) );
		}
		delete_transient( self::plan_key() );
		self::schedule();
		self::finish();
	}

	public static function schedule() {
		$job = get_option( self::JOB, array() );
		if ( 'queued' === ( $job['status'] ?? '' ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}
	}

	public static function work() {
		SSI_Scheduler::locked( static function () {
			global $wpdb;
			$job = get_option( self::JOB, array() );
			if ( 'legacy_options' === ( $job['name'] ?? '' ) && 'queued' === ( $job['status'] ?? '' ) && ! empty( $job['downloaded'] ) ) {
				$current = self::option_proofs( self::retired_options() );
				foreach ( self::RETIRED_OPTIONS as $name ) {
					if ( isset( $current[ $name ], $job['proofs'][ $name ] ) && $current[ $name ] === $job['proofs'][ $name ] && delete_option( $name ) ) {
						++$job['deleted'];
					}
				}
				$job['status'] = 'complete';
				$job['completed_at'] = current_time( 'mysql' );
				update_option( self::JOB, $job, false );
				return;
			}
			$predicate = self::predicate( $job['name'] ?? '' );
			if ( ! $predicate || 'queued' !== ( $job['status'] ?? '' ) || empty( $job['end'] ) || empty( $job['downloaded'] ) ) {
				return;
			}
			$table = SSI_DB::table( $job['name'] );
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id<=%d AND {$predicate} ORDER BY id LIMIT 250", $job['end'] ) );
			if ( false === $deleted ) {
				if ( ++$job['failures'] >= 3 ) {
					$job['status'] = 'failed';
				}
			} else {
				$job['deleted'] += $deleted;
				$job['failures'] = 0;
				if ( $deleted < 250 ) {
					$job['status'] = 'complete';
					$job['completed_at'] = current_time( 'mysql' );
				}
			}
			update_option( self::JOB, $job, false );
		} );
		self::schedule();
	}

	public static function clear_cache() {
		self::guard( 'ssi_cleanup_owned_cache' );
		$result = SSI_Scheduler::locked( static function () {
			$job = self::cache_job();
			if ( 'queued' === ( $job['status'] ?? '' ) ) {
				return self::schedule_cache();
			}
			$job = array( 'id' => wp_generate_uuid4(), 'index' => 0, 'status' => 'queued',
				'deleted' => 0, 'transients' => 0 );
			if ( ! update_option( self::CACHE_JOB, $job, false ) ) {
				return new WP_Error( 'ssi_cache_cleanup_save', 'The cleanup job could not be saved.' );
			}
			return self::schedule_cache();
		} );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		self::finish();
	}

	private static function cache_job() {
		$job = get_option( self::CACHE_JOB, array() );
		return is_array( $job ) ? $job : array();
	}

	public static function schedule_cache( $delay = 20 ) {
		$job = self::cache_job();
		if ( 'queued' !== ( $job['status'] ?? '' ) ) {
			return true;
		}
		$args = array( $job['id'], $job['index'] );
		if ( wp_next_scheduled( self::CACHE_HOOK, $args ) ) {
			return true;
		}
		return wp_schedule_single_event( time() + $delay, self::CACHE_HOOK, $args, true );
	}

	public static function cache_batch( $id, $index ) {
		$result = SSI_Scheduler::locked( static function () use ( $id, $index ) {
			$job = self::cache_job();
			if ( 'queued' !== ( $job['status'] ?? '' ) || $id !== $job['id'] || (int) $index !== $job['index'] ) {
				return;
			}
			$args = array( $id, (int) $index );
			wp_clear_scheduled_hook( self::CACHE_HOOK, $args );
			self::schedule_cache( 12 * MINUTE_IN_SECONDS );
			if ( 0 === $job['index'] ) {
				delete_transient( 'ssi_sitemap_diagnostic' );
				// Clear a stale copy left by a previous non-persistent cache configuration as well.
				if ( wp_using_ext_object_cache() ) {
					delete_option( '_transient_ssi_sitemap_diagnostic' );
					delete_option( '_transient_timeout_ssi_sitemap_diagnostic' );
				}
			}
			$pass = SSI_DB::cleanup( microtime( true ) + 3 );
			$job['deleted'] += $pass['deleted'] ?? 0;
			$job['transients'] += $pass['transients'] ?? 0;
			$job['index']++;
			$job['status'] = 'partial' === $pass['state'] ? ( $job['index'] < 100 ? 'queued' : 'paused' ) : $pass['state'];
			if ( ! update_option( self::CACHE_JOB, $job, false ) ) {
				return new WP_Error( 'ssi_cache_cleanup_save', 'The cleanup checkpoint could not be saved.' );
			}
			wp_clear_scheduled_hook( self::CACHE_HOOK, $args );
		} );
		self::schedule_cache( is_wp_error( $result ) ? 12 * MINUTE_IN_SECONDS : 20 );
	}

	public static function render() {
		echo '<h2>Clear Insights caches and expired data</h2><p>Remove the cached sitemap diagnostics, expired temporary entries, and records past their retention period. WordPress files, redirect rules, rollback backups, active data and other plugins are protected.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_cleanup_owned_cache">';
		wp_nonce_field( 'ssi_cleanup_owned_cache' );
		submit_button( 'Clear Insights caches and expired data', 'secondary', 'submit', false );
		echo '</form>';
		$cache = self::cache_job();
		if ( $cache ) {
			echo '<p>' . esc_html( sprintf( 'Last cache cleanup: %s. %d expired temporary entries and %d database records removed.', $cache['status'], $cache['transients'], $cache['deleted'] ) ) . '</p>';
		}
		$rows = SSI_DB::table_sizes();
		$purposes = array(
			'daily' => 'Legacy traffic metrics and diagnostic snapshots',
			'queries' => 'Legacy keyword and ranking snapshots',
			'searches' => 'Legacy search activity',
			'consent' => 'Legacy consent aggregates',
			'not_found' => 'Origin 404 groups',
			'http_errors' => 'Other origin HTTP error groups',
			'redirects' => 'Permanent redirect rules and their counters',
			'links' => 'Published content to target mappings',
			'targets' => 'Deduplicated link checks',
			'insights' => 'Actionable technical issues',
			'jobs' => 'Maintenance jobs and redirect backups',
			'audit_state' => 'Rendered audit fingerprints',
		);
		echo '<table class="widefat striped"><thead><tr><th>Table</th><th>Purpose</th><th>Estimated rows</th><th>Data</th><th>Indexes</th><th>Storage action</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$name = array_search( $row['table_name'], array_combine( array_keys( $purposes ), array_map( array( 'SSI_DB', 'table' ), array_keys( $purposes ) ) ), true );
			echo '<tr><td>' . esc_html( $row['table_name'] ) . '</td><td>' . esc_html( $purposes[ $name ] ?? '' ) . '</td><td>' . esc_html( number_format_i18n( $row['table_rows'] ) ) . '</td><td>' . esc_html( size_format( $row['data_length'] ) ) . '</td><td>' . esc_html( size_format( $row['index_length'] ) ) . '</td><td>';
			if ( self::predicate( $name ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_storage_preview"><input type="hidden" name="table" value="' . esc_attr( $name ) . '">';
				wp_nonce_field( 'ssi_storage_preview' );
				submit_button( __( 'Preview cleanup', 'shongshoy-insights' ), 'secondary small', 'submit', false );
				echo '</form>';
			} else {
				echo esc_html__( 'Protected or managed by retention', 'shongshoy-insights' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p>' . esc_html( sprintf( __( 'Total Insights footprint %s.', 'shongshoy-insights' ), size_format( array_sum( array_map( 'intval', array_column( $rows, 'bytes' ) ) ) ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_storage_preview"><input type="hidden" name="table" value="legacy_options">';
		wp_nonce_field( 'ssi_storage_preview' );
		submit_button( __( 'Preview retired queue options', 'shongshoy-insights' ), 'secondary small', 'submit', false );
		echo '</form>';
		$plan = get_transient( self::plan_key() );
		if ( ! empty( $plan['count'] ) ) {
			$backup_url = wp_nonce_url( admin_url( 'admin-post.php?action=ssi_storage_backup' ), 'ssi_storage_backup_' . $plan['token'] );
			echo '<h2>' . esc_html__( 'Approved cleanup batch', 'shongshoy-insights' ) . '</h2><p>' . esc_html( $plan['name'] . ' · ' . $plan['count'] . ' eligible rows' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( $backup_url ) . '">' . esc_html__( 'Download batch backup', 'shongshoy-insights' ) . '</a></p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssi_storage_cleanup">';
			wp_nonce_field( 'ssi_storage_cleanup_' . $plan['token'] );
			echo '<label><input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'I saved the backup and approve deleting this batch.', 'shongshoy-insights' ) . '</label>';
			submit_button( __( 'Queue deletion', 'shongshoy-insights' ), 'secondary' );
			echo '</form>';
		}
		$job = get_option( self::JOB, array() );
		if ( $job ) {
			echo '<p>' . esc_html( sprintf( 'Last approved cleanup %s. %d rows deleted. %s', $job['status'], $job['deleted'], $job['completed_at'] ?? '' ) ) . '</p>';
		}
		echo '<p>' . esc_html( sprintf( 'Origin errors %d days. Sampled probes 7 days. Finished jobs %d days. Resolved issues %d days.', SSI_Settings::get( 'event_retention_days' ), SSI_Settings::get( 'job_retention_days' ), SSI_Settings::get( 'resolved_retention_days' ) ) ) . '</p>';
	}

	private static function guard( $nonce, $method = 'POST' ) {
		if ( ! current_user_can( 'manage_options' ) || $method !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Administrator permission is required for storage maintenance.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function finish() {
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-database' ) );
		exit;
	}
}
