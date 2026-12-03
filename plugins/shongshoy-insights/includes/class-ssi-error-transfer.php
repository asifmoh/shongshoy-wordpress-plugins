<?php
/** Export origin observations and approve exact 404 corrections. */
defined( 'ABSPATH' ) || exit;

final class SSI_Error_Transfer {
	private const FORMAT = 'ssi-http-errors';
	private const JOB = 'ssi_http_error_correction';
	private const HOOK = 'ssi_apply_http_error_corrections';
	private const MAX_BYTES = 16 * 1024 * 1024;
	private const MAX_CORRECTIONS = 500;

	public static function boot() {
		add_action( 'admin_post_ssi_export_http_errors', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_ssi_preview_http_errors', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_ssi_confirm_http_errors', array( __CLASS__, 'confirm' ) );
		add_action( self::HOOK, array( __CLASS__, 'work' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	public static function stop() {
		wp_unschedule_hook( self::HOOK );
	}

	public static function render() {
		if ( ! self::authorized() ) {
			return;
		}
		echo '<details><summary>JSON export and corrections</summary><p>Export all stored HTTP observations. To repair a 404, fill in <code>redirect_to</code> on its row and upload the JSON. Review and approve the proposed redirects. Observations remain as recorded.</p>';
		self::form( 'ssi_export_http_errors' );
		submit_button( 'Export all HTTP errors as JSON', 'secondary', 'submit', false );
		echo '</form>';
		self::form( 'ssi_preview_http_errors', true );
		echo '<p><label>Corrected JSON <input type="file" name="corrections" accept=".json,application/json" required></label> ';
		submit_button( 'Preview corrections', 'secondary', 'submit', false );
		echo '</p></form>';
		$plan = get_transient( self::key() );
		if ( is_array( $plan ) ) {
			echo '<p>' . esc_html( sprintf( '%d proposed redirects. %d rows flagged.', count( $plan['rules'] ), $plan['rejected'] ) ) . '</p>';
			self::messages( $plan['errors'] );
			if ( $plan['rules'] ) {
				echo '<details><summary>Review proposed redirects</summary><ul>';
				foreach ( $plan['rules'] as $rule ) {
					echo '<li>' . esc_html( $rule['source'] . ' → ' . $rule['target'] ) . '</li>';
				}
				echo '</ul></details>';
				self::form( 'ssi_confirm_http_errors', false, $plan['token'] );
				submit_button( 'Verify and apply these redirects', 'primary', 'submit', false );
				echo '</form>';
			}
		}
		$job = self::job();
		if ( $job ) {
			echo '<p>' . esc_html( sprintf( 'Last correction job: %s. %d/%d checked, %d created, %d already in place, %d flagged.', $job['status'], $job['index'], $job['total'], $job['created'], $job['unchanged'], $job['failed'] ) ) . '</p>';
			self::messages( $job['errors'] );
		}
		echo '</details>';
	}

	private static function form( $action, $upload = false, $token = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $upload ? ' enctype="multipart/form-data"' : '' ) . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action . $token );
	}

	private static function messages( array $messages ) {
		if ( ! $messages ) {
			return;
		}
		echo '<ul>';
		foreach ( $messages as $message ) {
			echo '<li>' . esc_html( $message ) . '</li>';
		}
		echo '</ul>';
	}

	private static function authorized() {
		return current_user_can( 'manage_options' ) || current_user_can( 'ssi_manage_insights' );
	}

	private static function guard( $nonce ) {
		if ( ! self::authorized() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage HTTP error corrections.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	public static function export() {
		self::guard( 'ssi_export_http_errors' );
		$stream = fopen( 'php://temp/maxmemory:1048576', 'w+b' );
		if ( ! $stream || ! self::write_export( $stream ) ) {
			wp_die( esc_html__( 'The HTTP error export could not be completed.', 'shongshoy-insights' ), '', array( 'response' => 500 ) );
		}
		rewind( $stream );
		nocache_headers();
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="insights-http-errors-' . wp_date( 'Y-m-d' ) . '.json"' );
		fpassthru( $stream );
		fclose( $stream );
		exit;
	}

	private static function write_export( $stream ) {
		global $wpdb;
		if ( ! self::write( $stream, '{"format":"' . self::FORMAT . '","version":1,"items":[' ) ) {
			return false;
		}
		$first = true;
		$columns = 'id,event_date,request_path AS path,hits,first_seen,last_seen';
		foreach ( array( 'not_found' => "404 AS status_code,request_kind,referrer", 'http_errors' => "status_code,'reader' AS request_kind,'' AS referrer" ) as $name => $extra ) {
			$table = SSI_DB::table( $name );
			$end = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
			if ( $wpdb->last_error ) {
				return false;
			}
			$cursor = 0;
			while ( $cursor < $end ) {
				$rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT {$columns},{$extra} FROM {$table} WHERE id>%d AND id<=%d ORDER BY id LIMIT 250",
					$cursor, $end
				), ARRAY_A );
				if ( $wpdb->last_error || ! is_array( $rows ) ) {
					return false;
				}
				if ( ! $rows ) {
					break;
				}
				foreach ( $rows as $row ) {
					$row['id'] = $cursor = (int) $row['id'];
					$row['status_code'] = (int) $row['status_code'];
					$row['hits'] = (int) $row['hits'];
					$row['redirect_to'] = '';
					$json = wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
					if ( false === $json || ! self::write( $stream, ( $first ? "\n" : ",\n" ) . $json ) ) {
						return false;
					}
					$first = false;
				}
			}
		}
		return self::write( $stream, "\n]}\n" );
	}

	private static function write( $stream, $text ) {
		return strlen( $text ) === fwrite( $stream, $text );
	}

	public static function preview() {
		self::guard( 'ssi_preview_http_errors' );
		$file = $_FILES['corrections'] ?? array();
		$tmp = $file['tmp_name'] ?? '';
		$size = is_string( $tmp ) && is_uploaded_file( $tmp ) ? filesize( $tmp ) : false;
		$memory = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! $size || $size > self::MAX_BYTES
			|| ( $memory > 0 && $memory - memory_get_usage( true ) < $size * 10 + 8 * 1024 * 1024 ) ) {
			delete_transient( self::key() );
			wp_die( esc_html__( 'Upload a JSON file within the 16 MB and available memory limits. For a larger export, keep only the rows you corrected in the items array.', 'shongshoy-insights' ), '', array( 'response' => 400 ) );
		}
		$raw = file_get_contents( $tmp );
		$plan = self::plan( is_string( $raw ) ? json_decode( $raw, true, 12 ) : null );
		unset( $raw );
		$plan['token'] = wp_generate_uuid4();
		if ( ! set_transient( self::key(), $plan, 30 * MINUTE_IN_SECONDS ) ) {
			wp_die( esc_html__( 'The correction preview could not be saved.', 'shongshoy-insights' ), '', array( 'response' => 500 ) );
		}
		self::finish();
	}

	private static function plan( $document ) {
		$plan = array( 'rules' => array(), 'errors' => array(), 'rejected' => 0 );
		if ( ! is_array( $document ) || self::FORMAT !== ( $document['format'] ?? '' ) || 1 !== ( $document['version'] ?? 0 )
			|| ! is_array( $document['items'] ?? null ) ) {
			self::flag( $plan, 'rejected', 'Use the JSON format exported by HTTP Error Monitor.' );
			return $plan;
		}
		$seen = array();
		$selected = 0;
		foreach ( $document['items'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['redirect_to'] ) || '' === $row['redirect_to'] ) {
				continue;
			}
			if ( ++$selected > self::MAX_CORRECTIONS ) {
				$plan['rules'] = array();
				self::flag( $plan, 'rejected', 'Use up to 500 corrected rows per file. Split the corrections into separate uploads.' );
				break;
			}
			$id = $row['id'] ?? 0;
			$path = $row['path'] ?? '';
			if ( 404 !== ( $row['status_code'] ?? 0 ) || ! is_int( $id ) || $id < 1 || ! is_string( $path )
				|| is_wp_error( $source = SSI_Redirects::normalize_source( $path ) )
				|| is_wp_error( $target = SSI_Redirects::validate_target( $row['redirect_to'] ) ) ) {
				self::flag( $plan, 'rejected', 'A correction needs an exported 404 row, a valid source path and an allowed destination.' );
				continue;
			}
			if ( ! self::observed( $id, $path ) ) {
				self::flag( $plan, 'rejected', $path . ': original 404 row is unavailable or ineligible.' );
				continue;
			}
			if ( isset( $seen[ $source ] ) ) {
				if ( $seen[ $source ] !== $target ) {
					unset( $plan['rules'][ $source ] );
					self::flag( $plan, 'rejected', $path . ': conflicting corrections for the same path.' );
				}
				continue;
			}
			$seen[ $source ] = $target;
			$plan['rules'][ $source ] = compact( 'id', 'path', 'source', 'target' );
		}
		$plan['rules'] = array_values( $plan['rules'] );
		return $plan;
	}

	private static function observed( $id, $path ) {
		global $wpdb;
		$table = SSI_DB::table( 'not_found' );
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT request_path FROM {$table} WHERE id=%d AND request_kind<>'probe'", $id ) );
		return ! $wpdb->last_error && $path === $stored;
	}

	private static function key() {
		return 'ssi_http_error_preview_' . get_current_user_id();
	}

	private static function job() {
		$job = get_option( self::JOB, array() );
		return is_array( $job ) ? $job : array();
	}

	public static function confirm() {
		$plan = get_transient( self::key() );
		self::guard( 'ssi_confirm_http_errors' . ( $plan['token'] ?? '' ) );
		$result = SSI_Scheduler::locked( static function () use ( $plan ) {
			if ( empty( $plan['rules'] ) || 'queued' === ( self::job()['status'] ?? '' ) ) {
				return new WP_Error( 'ssi_error_correction_busy', 'The preview expired or a correction job is already queued.' );
			}
			$job = array(
				'id' => $plan['token'], 'status' => 'queued', 'rules' => $plan['rules'],
				'index' => 0, 'total' => count( $plan['rules'] ), 'created' => 0, 'unchanged' => 0,
				'failed' => 0, 'errors' => array(),
			);
			if ( ! update_option( self::JOB, $job, false ) ) {
				return new WP_Error( 'ssi_error_correction_save', 'The correction job could not be saved.' );
			}
			delete_transient( self::key() );
			return self::schedule();
		} );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		self::finish();
	}

	public static function schedule( $delay = 20 ) {
		$job = self::job();
		if ( 'queued' !== ( $job['status'] ?? '' ) ) {
			return true;
		}
		$args = array( $job['id'], $job['index'] );
		if ( wp_next_scheduled( self::HOOK, $args ) ) {
			return true;
		}
		return wp_schedule_single_event( time() + $delay, self::HOOK, $args, true );
	}

	public static function work( $id, $index ) {
		$result = SSI_Scheduler::locked( static function () use ( $id, $index ) {
			$job = self::job();
			if ( 'queued' !== ( $job['status'] ?? '' ) || $id !== $job['id'] || (int) $index !== $job['index'] ) {
				return;
			}
			wp_clear_scheduled_hook( self::HOOK, array( $id, (int) $index ) );
			self::schedule( 12 * MINUTE_IN_SECONDS );
			$deadline = microtime( true ) + 22;
			while ( $job['index'] < min( $job['total'], (int) $index + 5 ) && microtime( true ) < $deadline - 10 ) {
				$rule = $job['rules'][ $job['index'] ];
				$outcome = self::apply( $rule, $deadline );
				if ( is_wp_error( $outcome ) ) {
					self::flag( $job, 'failed', $rule['path'] . ': ' . $outcome->get_error_message() );
				} else {
					++$job[ $outcome ];
				}
				unset( $job['rules'][ $job['index'] ] );
				++$job['index'];
			}
			if ( $job['index'] >= $job['total'] ) {
				$job['status'] = 'complete';
			}
			if ( ! update_option( self::JOB, $job, false ) ) {
				return new WP_Error( 'ssi_error_correction_save', 'The correction checkpoint could not be saved.' );
			}
			wp_clear_scheduled_hook( self::HOOK, array( $id, (int) $index ) );
		} );
		self::schedule( is_wp_error( $result ) ? 12 * MINUTE_IN_SECONDS : 20 );
	}

	private static function apply( array $rule, $deadline ) {
		$site_url = SSI_Redirects::validate_target( SSI_Redirect_Path::url_path( $rule['source'] ) );
		if ( is_wp_error( $site_url ) ) { return $site_url; }
		$existing = SSI_Redirects::find_rule( $rule['source'] );
		if ( ! $existing ) {
			if ( ! self::observed( $rule['id'], $rule['path'] ) ) {
				return new WP_Error( 'ssi_error_observation', 'The original observation is no longer available.' );
			}
			$source = SSI_Link_Checker::inspect_url( $site_url, min( $deadline, microtime( true ) + 6 ) );
			if ( 404 !== ( $source['code'] ?? 0 ) || 0 !== ( $source['hops'] ?? -1 ) ) {
				return new WP_Error( 'ssi_error_source', 'The source no longer returned a direct HTTP 404, or could not be checked.' );
			}
		}
		$target = SSI_Redirects::verify_target( $rule['target'], $deadline );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		return SSI_Redirects::with_write_lock( static function () use ( $rule, $target ) {
			global $wpdb;
			$existing = SSI_Redirects::find_exact( $rule['source'], false ) ?: SSI_Redirects::find_rule( $rule['source'] );
			if ( $wpdb->last_error ) {
				return new WP_Error( 'ssi_error_read', 'The source rules could not be read.' );
			}
			if ( $existing ) {
				if ( $target === $existing['target_url'] && 301 === (int) $existing['status_code'] && ! empty( $existing['enabled'] ?? 1 )
					&& 'drop' === $existing['query_mode'] ) {
					return 'unchanged';
				}
				return new WP_Error( 'ssi_error_conflict', 'A saved redirect already covers this path.' );
			}
			$result = SSI_Redirects::persist( $rule['path'], $target, 301, array( 'import_source' => 'http_error_json', 'query_mode' => 'drop' ) );
			return is_wp_error( $result ) ? $result : 'created';
		} );
	}

	private static function flag( array &$report, $count, $message ) {
		++$report[ $count ];
		if ( count( $report['errors'] ) < 40 ) {
			$report['errors'][] = $message;
		}
	}

	private static function finish() {
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-health' ) );
		exit;
	}
}
