<?php
/** Operator-directed exports, bulk changes, and guarded rollback. */
defined( 'ABSPATH' ) || exit;

final class SSI_Redirect_Transfer {
	private const CSV_FIELDS = array( 'source_path', 'destination_url', 'status_code', 'enabled', 'match_type', 'query_mode' );

	public static function boot() {
		add_action( 'admin_post_ssi_redirect_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_ssi_redirect_bulk', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_post_ssi_redirect_rollback', array( __CLASS__, 'rollback' ) );
		add_action( 'admin_post_ssi_redirect_trace', array( __CLASS__, 'trace' ) );
	}

	public static function export_url( $format ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'ssi_redirect_export', 'format' => $format ), admin_url( 'admin-post.php' ) ), 'ssi_redirect_export' );
	}

	public static function export() {
		self::guard( 'ssi_redirect_export', 'GET' );
		$kind = $_GET['format'] ?? '';
		if ( ! in_array( $kind, array( 'json', 'csv', 'cloudflare' ), true ) ) {
			wp_die( esc_html__( 'Choose a supported export format.', 'shongshoy-insights' ) );
		}
		global $wpdb;
		$table = SSI_DB::table( 'redirects' );
		$cursor = 0;
		$first = true;
		$end = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		$extension = 'json' === $kind ? 'json' : 'csv';
		nocache_headers();
		header( 'Content-Type: ' . ( 'json' === $kind ? 'application/json' : 'text/csv' ) . '; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="insights-redirects-' . $kind . '-' . wp_date( 'Y-m-d' ) . '.' . $extension . '"' );
		$output = fopen( 'php://output', 'w' );
		if ( 'json' === $kind ) {
			fwrite( $output, '{"version":"' . SSI_VERSION . '","redirects":[' );
		} elseif ( 'csv' === $kind ) {
			fputcsv( $output, self::CSV_FIELDS, ',', '"', '' );
		}
		while ( $cursor < $end ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id>%d AND id<=%d ORDER BY id LIMIT 200", $cursor, $end ), ARRAY_A );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$cursor = (int) $row['id'];
				$row['destination_url'] = $row['target_url'];
				unset( $row['target_url'], $row['source_hash'], $row['match_scope'] );
				if ( 'json' === $kind ) {
					fwrite( $output, ( $first ? '' : ',' ) . wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
					$first = false;
				} elseif ( 'csv' === $kind ) {
					fputcsv( $output, array_map( static fn( $key ) => $row[ $key ], self::CSV_FIELDS ), ',', '"', '' );
				} elseif ( $row['enabled'] && 'approved' === $row['review_state'] && 'regex' !== $row['match_type'] && ! SSI_Redirects::terminal_status( $row['status_code'] ) ) {
					$source = rtrim( home_url(), '/' );
					// Source paths are stored relative to the origin, including any WordPress subdirectory.
					$home_path = wp_parse_url( $source, PHP_URL_PATH );
					$origin = $home_path ? substr( $source, 0, -strlen( $home_path ) ) : $source;
					fputcsv( $output, array(
						$origin . SSI_Redirect_Path::url_path( $row['source_path'] ), $row['destination_url'], $row['status_code'],
						'preserve' === $row['query_mode'] ? 'TRUE' : 'FALSE', 'FALSE',
						'prefix' === $row['match_type'] ? 'TRUE' : 'FALSE', 'FALSE',
					), ',', '"', '' );
				}
			}
		}
		if ( 'json' === $kind ) {
			fwrite( $output, "]}\n" );
		}
		fclose( $output );
		exit;
	}

	public static function bulk() {
		self::guard( 'ssi_redirect_bulk' );
		$submitted = $_POST['rules'] ?? array();
		if ( ! is_array( $submitted ) || count( $submitted ) > 100 || array_filter( $submitted, 'is_scalar' ) !== $submitted ) {
			self::finish( new WP_Error( 'ssi_redirect_selection', __( 'Select up to 100 redirect rows.', 'shongshoy-insights' ) ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $submitted ) ) ) );
		$action = $_POST['operation'] ?? '';
		if ( ! $ids || ! in_array( $action, array( 'enable', 'disable', 'edit', 'delete' ), true ) || '1' !== ( $_POST['confirm'] ?? '' ) ) {
			self::finish( new WP_Error( 'ssi_redirect_confirm', __( 'Select rules, choose an operation, and confirm the change.', 'shongshoy-insights' ) ) );
		}
		$target = wp_unslash( $_POST['bulk_target'] ?? '' );
		$status = $_POST['bulk_status'] ?? '';
		if ( 'edit' === $action && ! in_array( $status, array( '301', '302', '307', '308', '410', '451' ), true ) ) {
			self::finish( new WP_Error( 'ssi_redirect_status', __( 'Choose a supported bulk redirect status.', 'shongshoy-insights' ) ) );
		}
		$result = self::with_backup( $ids, static function ( $rows ) use ( $action, $target, $status ) {
			global $wpdb;
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				if ( 'delete' === $action ) {
					$result = false !== $wpdb->delete( SSI_DB::table( 'redirects' ), array( 'id' => $id ), array( '%d' ) );
				} elseif ( 'edit' === $action ) {
					$result = SSI_Redirects::edit_rule( $id, $target, $status, $row['query_mode'] );
				} else {
					$result = SSI_Redirects::set_enabled( $id, 'enable' === $action );
				}
				if ( true !== $result ) {
					return is_wp_error( $result ) ? $result : new WP_Error( 'ssi_redirect_write', __( 'A rule could not be changed.', 'shongshoy-insights' ) );
				}
			}
			return true;
		} );
		self::finish( $result );
	}

	public static function with_backup( array $ids, callable $change ) {
		return SSI_Redirects::with_write_lock( static function () use ( $ids, $change ) {
			global $wpdb;
			$check = SSI_DB::require_transactions( array( 'redirects', 'jobs' ) );
			if ( is_wp_error( $check ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
				return is_wp_error( $check ) ? $check : new WP_Error( 'ssi_db_write', 'Could not start the redirect backup transaction.' );
			}
			$committed = false;
			try {
				$before = self::rows( $ids );
				if ( count( $before ) !== count( $ids ) ) {
					return new WP_Error( 'ssi_redirect_stale', __( 'The selected rules changed. Reload the list and retry.', 'shongshoy-insights' ) );
				}
				$result = $change( $before );
				if ( true !== $result ) {
					return $result;
				}
				$after = self::rows( $ids );
				if ( $wpdb->last_error ) {
					return new WP_Error( 'ssi_redirect_backup', 'The redirect change could not be verified.' );
				}
				$proof = array();
				foreach ( $after as $id => $row ) {
					$proof[ $id ] = self::fingerprint( $row );
				}
				$now = current_time( 'mysql' );
				$record = wp_json_encode( array( 'before' => $before, 'after' => $proof ) );
				if ( ! $record || false === $wpdb->insert( SSI_DB::table( 'jobs' ), array(
					'job_key' => 'redirect_backup', 'status' => 'completed', 'started_at' => $now,
					'finished_at' => $now, 'summary_json' => $record,
				) ) || false === $wpdb->query( 'COMMIT' ) ) {
					return new WP_Error( 'ssi_redirect_backup', 'The redirect backup could not be recorded.' );
				}
				$committed = true;
				return true;
			} finally {
				if ( ! $committed ) {
					$wpdb->query( 'ROLLBACK' );
				}
			}
		} );
	}

	public static function latest_backup_id() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT id FROM ' . SSI_DB::table( 'jobs' ) . " WHERE job_key='redirect_backup' AND status='completed' ORDER BY id DESC LIMIT 1" );
	}

	public static function rollback() {
		$id = is_string( $_POST['backup_id'] ?? null ) ? absint( $_POST['backup_id'] ) : 0;
		self::guard( 'ssi_redirect_rollback_' . $id );
		if ( '1' !== ( $_POST['confirm'] ?? '' ) ) {
			self::finish( new WP_Error( 'ssi_redirect_rollback', 'Confirm the redirect rollback.' ) );
		}
		self::finish( self::restore( $id ) );
	}

	public static function restore( $id ) {
		return SSI_Redirects::with_write_lock( static function () use ( $id ) {
			global $wpdb;
			$jobs = SSI_DB::table( 'jobs' );
			$table = SSI_DB::table( 'redirects' );
			$backup = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT summary_json FROM {$jobs} WHERE id=%d AND job_key='redirect_backup' AND status='completed'", $id ) ), true, 12 );
			if ( ! $backup || ! is_array( $backup['before'] ?? null ) || ! is_array( $backup['after'] ?? null ) || count( $backup['before'] ) > 100 ) {
				return new WP_Error( 'ssi_backup_missing', 'The completed redirect backup was not found.' );
			}
			$check = SSI_DB::require_transactions( array( 'jobs', 'redirects' ) );
			if ( is_wp_error( $check ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
				return is_wp_error( $check ) ? $check : new WP_Error( 'ssi_restore_failed', 'Could not start the rollback.' );
			}
			$committed = false;
			try {
				$current = self::rows( array_keys( $backup['before'] ) );
				foreach ( $backup['before'] as $rule_id => $row ) {
					$proof = isset( $current[ $rule_id ] ) ? self::fingerprint( $current[ $rule_id ] ) : null;
					if ( $proof !== ( $backup['after'][ $rule_id ] ?? null ) ) {
						return new WP_Error( 'ssi_restore_conflict', 'A rule changed after the backup. The rollback was stopped.' );
					}
					if ( isset( $current[ $rule_id ] ) ) {
						$update = array_diff_key( $row, array( 'id' => 0, 'hits' => 0, 'last_hit' => 0, 'observed_day' => 0 ) );
						$saved = $wpdb->update( $table, $update, array( 'id' => $rule_id ) );
					} else {
						$saved = $wpdb->insert( $table, $row );
					}
					if ( false === $saved ) {
						return new WP_Error( 'ssi_restore_write', 'A restored rule conflicts with the current inventory.' );
					}
				}
				foreach ( $backup['before'] as $row ) {
					if ( $row['enabled'] && ! SSI_Redirects::terminal_status( $row['status_code'] )
						&& SSI_Redirects::would_loop( $row['source_path'], $row['target_url'], array(), $row['match_type'] ) ) {
						return new WP_Error( 'ssi_restore_loop', 'The rollback would reintroduce a redirect loop.' );
					}
				}
				if ( 1 !== $wpdb->update( $jobs, array( 'status' => 'rolled_back' ), array( 'id' => $id ) ) || false === $wpdb->query( 'COMMIT' ) ) {
					return new WP_Error( 'ssi_restore_write', 'The rollback could not be recorded.' );
				}
				$committed = true;
				return true;
			} finally {
				if ( ! $committed ) {
					$wpdb->query( 'ROLLBACK' );
				}
			}
		} );
	}

	public static function trace() {
		self::guard( 'ssi_redirect_trace' );
		$input = wp_unslash( $_POST['source_path'] ?? '' );
		$path = SSI_Redirects::normalize_source( $input );
		$rule = is_wp_error( $path ) ? null : SSI_Redirects::find_rule( $path );
		if ( ! $rule ) {
			self::finish( new WP_Error( 'ssi_trace_rule', 'No enabled Insights rule matches that source.' ) );
		}
		$result = SSI_Redirects::terminal_status( $rule['status_code'] )
			? array( 'state' => 'terminal', 'hops' => array(), 'final' => '' )
			: SSI_Redirects::trace( $rule['target_url'], $path );
		$result['status'] = (int) $rule['status_code'];
		$result['rule_id'] = (int) $rule['id'];
		$result['source'] = $path;
		if ( 'destination' === $result['state'] && ! empty( $_POST['verify'] ) ) {
			$result['verification'] = SSI_Link_Checker::inspect_url( $result['final'], microtime( true ) + 10 );
		}
		set_transient( 'ssi_redirect_trace_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		self::finish( true );
	}

	private static function rows( array $ids ) {
		global $wpdb;
		$table = SSI_DB::table( 'redirects' );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id IN ({$marks}) ORDER BY id", array_values( $ids ) ), ARRAY_A );
		return array_column( (array) $rows, null, 'id' );
	}

	private static function fingerprint( array $row ) {
		unset( $row['hits'], $row['last_hit'], $row['observed_day'] );
		return SSI_Utils::hash( wp_json_encode( $row ) );
	}

	private static function guard( $nonce, $method = 'POST' ) {
		if ( $method !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ( ! current_user_can( 'ssi_manage_insights' ) && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Redirect management permission and the correct request method are required.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function finish( $result ) {
		if ( is_wp_error( $result ) ) {
			set_transient( 'ssi_redirect_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-redirects&ssi_notice=' . ( is_wp_error( $result ) ? 'redirect_invalid' : 'redirect_saved' ) ) );
		exit;
	}
}
