<?php
/**
 * Safe bulk import for exact redirects.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Redirect_Importer {
	private const REPORT_OPTION = 'ssi_redirect_import_report';
	private const MAX_FILE_SIZE = 2097152;
	private const MAX_PASTED_RULES = 100;

	public static function boot() {
		add_action( 'admin_post_ssi_import_redirect_file', array( __CLASS__, 'import_uploaded' ) );
		add_action( 'admin_post_ssi_import_redirect_text', array( __CLASS__, 'import_text' ) );
	}

	public static function latest_report() {
		$report = get_transient( 'ssi_redirect_report_' . get_current_user_id() ) ?: get_option( self::REPORT_OPTION, array() );
		return is_array( $report ) ? $report : array();
	}

	public static function import_uploaded() {
		self::guard();
		check_admin_referer( 'ssi_import_redirect_file' );
		$file = $_FILES['redirect_file'] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			self::store_report( self::error_report( __( 'The redirect file could not be uploaded.', 'shongshoy-insights' ) ), 'Uploaded file' );
			self::redirect_back( 'redirect_import_error' );
		}
		$size = absint( $file['size'] ?? 0 );
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		$name = sanitize_file_name( $file['name'] ?? '' );
		if ( 0 === $size || $size > self::MAX_FILE_SIZE || ! is_uploaded_file( $tmp ) ) {
			self::store_report( self::error_report( __( 'The redirect file must be a valid upload no larger than 2 MB.', 'shongshoy-insights' ) ), $name );
			self::redirect_back( 'redirect_import_error' );
		}
		$contents = file_get_contents( $tmp, false, null, 0, self::MAX_FILE_SIZE + 1 );
		$type = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$type = in_array( $type, array( 'json', 'csv' ), true ) ? $type : 'htaccess';
		$parsed   = false === $contents ? new WP_Error( 'ssi_import_read', __( 'The uploaded file could not be read.', 'shongshoy-insights' ) ) : self::parse_contents( $contents, $type );
		if ( is_wp_error( $parsed ) ) {
			self::store_report( self::error_report( $parsed->get_error_message() ), $name );
			self::redirect_back( 'redirect_import_error' );
		}
		$preview = ! empty( $_POST['preview_only'] );
		$source = $parsed['source'] ?? 'bulk_upload';
		$approval = 'ssi_import_approval_' . get_current_user_id();
		$proof = hash( 'sha256', $contents );
		if ( ! $preview && $proof !== get_transient( $approval ) ) {
			self::store_report( self::error_report( __( 'Preview this exact file before confirming the import.', 'shongshoy-insights' ) ), $name );
			self::redirect_back( 'redirect_import_error' );
		}
		$report = self::import_rules( $parsed['rules'], $source, $preview );
		if ( $preview ) {
			set_transient( $approval, $proof, 15 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( $approval );
		}
		$report['parser_skipped'] = absint( $parsed['skipped'] ?? 0 );
		$report['parser_errors']  = array_slice( (array) ( $parsed['errors'] ?? array() ), 0, 20 );
		self::store_report( $report, $name );
		self::redirect_back( self::report_notice( $report ) );
	}

	public static function import_text() {
		self::guard();
		check_admin_referer( 'ssi_import_redirect_text' );
		$destination = wp_unslash( $_POST['shared_target'] ?? '' );
		$status = wp_unslash( $_POST['shared_status'] ?? '301' );
		$text = wp_unslash( $_POST['redirect_text'] ?? '' );
		$selected = wp_unslash( $_POST['source_paths'] ?? array() );
		$preview = 'apply' !== ( $_POST['intent'] ?? 'preview' );

		if ( is_array( $selected ) && $selected ) {
			$valid = count( $selected ) <= self::MAX_PASTED_RULES && array_filter( $selected, 'is_string' ) === $selected;
			foreach ( $valid ? $selected : array() as $path ) {
				$normalized = SSI_Redirects::normalize_source( $path );
				if ( is_wp_error( $normalized ) || ! SSI_Redirects::observed_404( $normalized ) ) {
					$valid = false;
					break;
				}
			}
			$preview = false;
			$verified = $valid && '1' === ( $_POST['confirmed_404'] ?? '' ) ? SSI_Redirects::verify_target( $destination ) : null;
			if ( ! is_string( $verified ) ) {
				self::store_report( self::error_report( 'Select observed 404s and confirm a verifiable destination.' ), '404 repair' );
				self::redirect_back( 'redirect_import_error' );
			}
			$destination = $verified;
			$status = '301';
			$text = implode( "\n", $selected );
		}

		$parsed = self::parse_text( $text, $destination, $status );
		$report = is_wp_error( $parsed ) ? self::error_report( $parsed->get_error_message() ) : self::import_rules( $parsed['rules'], 'bulk_paste', $preview );
		if ( ! is_wp_error( $parsed ) ) {
			$report['parser_errors'] = $parsed['errors'];
			$report['parser_skipped'] = $parsed['skipped'];
		}
		$report['input'] = array(
			'text' => is_string( $text ) && strlen( $text ) <= 32768 ? $text : '',
			'target' => is_string( $destination ) && strlen( $destination ) <= 4096 ? $destination : '',
			'status' => SSI_Utils::allowed_status_code( $status ),
		);
		self::store_report( $report, __( 'Bulk redirect list', 'shongshoy-insights' ) );
		self::redirect_back( is_wp_error( $parsed ) ? 'redirect_import_error' : self::report_notice( $report ) );
	}

	public static function parse_text( $text, $destination, $status ) {
		if ( ! is_string( $text ) || ! is_string( $destination ) || ! is_scalar( $status ) || strlen( $text ) > 32768 || ! in_array( (string) $status, array( '301', '302', '307', '308', '410', '451' ), true ) ) {
			return new WP_Error( 'ssi_import_text', __( 'Enter up to 100 redirects and keep the pasted text under 32 KB.', 'shongshoy-insights' ) );
		}
		$lines = preg_split( '/\r\n|\n|\r/', $text );
		$destination = trim( $destination );
		$shared_target = '' !== $destination || SSI_Redirects::terminal_status( $status );
		if ( $shared_target && ! SSI_Redirects::terminal_status( $status ) && is_wp_error( SSI_Redirects::validate_target( $destination ) ) ) {
			return new WP_Error( 'ssi_import_target', __( 'Enter a valid shared destination on this site or its trusted media origin.', 'shongshoy-insights' ) );
		}
		$rules = array();
		$errors = array();
		$count = 0;
		foreach ( $lines as $index => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( ++$count > self::MAX_PASTED_RULES ) {
				return new WP_Error( 'ssi_import_rows', __( 'A pasted batch can contain up to 100 redirects.', 'shongshoy-insights' ) );
			}
			$fields = $shared_target ? array( $line, $destination ) : str_getcsv( $line, str_contains( $line, "\t" ) ? "\t" : ',', '"', '' );
			$code = trim( $fields[2] ?? (string) $status );
			if ( count( $fields ) < 2 || count( $fields ) > 3 || ! in_array( $code, array( '301', '302', '307', '308', '410', '451' ), true ) ) {
				$errors[] = sprintf( __( 'Line %d needs a source, destination and a supported HTTP status.', 'shongshoy-insights' ), $index + 1 );
				continue;
			}
			$rules[] = array( 'source_path' => trim( $fields[0] ), 'destination_url' => trim( $fields[1] ), 'status_code' => (int) $code, 'source_line' => $index + 1 );
		}
		if ( ! $count ) {
			return new WP_Error( 'ssi_import_empty', __( 'Paste at least one rule or select a 404 path.', 'shongshoy-insights' ) );
		}
		return array( 'rules' => $rules, 'skipped' => count( $errors ), 'errors' => array_slice( $errors, 0, 20 ) );
	}

	private static function report_notice( array $report ) {
		if ( ! empty( $report['preview'] ) ) {
			return 'redirect_import_preview';
		}
		return empty( $report['errors'] ) && empty( $report['parser_errors'] ) ? 'redirect_imported' : 'redirect_import_partial';
	}

	public static function parse_contents( $contents, $type ) {
		if ( strlen( (string) $contents ) > self::MAX_FILE_SIZE ) {
			return new WP_Error( 'ssi_import_size', __( 'The redirect file is larger than 2 MB.', 'shongshoy-insights' ) );
		}
		if ( 'json' === $type ) {
			$data = json_decode( (string) $contents, true, 16 );
			if ( is_array( $data['redirections'] ?? null ) && count( $data['redirections'] ) <= 2000 ) {
				return SSI_Rank_Math_Export::parse( $data['redirections'] ) + array( 'source' => 'rank_math' );
			}
			$is_list = is_array( $data ) && ( array() === $data || array_keys( $data ) === range( 0, count( $data ) - 1 ) );
			$rules = is_array( $data['redirects'] ?? null ) ? $data['redirects'] : ( $is_list ? $data : null );
			return is_array( $rules ) && count( $rules ) <= 2000
				? array( 'rules' => $rules, 'skipped' => 0, 'errors' => array() )
				: new WP_Error( 'ssi_import_json', __( 'JSON imports must contain a redirects array.', 'shongshoy-insights' ) );
		}

		if ( 'csv' === $type ) {
			return self::parse_csv( $contents );
		}

		$rules = array();
		$errors = array();
		$skipped = 0;
		$conditional = false;
		foreach ( preg_split( '/\r\n|\n|\r/', (string) $contents ) as $index => $line ) {
			$line = trim( $line );
			if ( preg_match( '/^RewriteCond\s/i', $line ) ) { $conditional = true; continue; }
			if ( '' === $line || str_starts_with( $line, '#' ) || ! str_starts_with( strtolower( $line ), 'rewriterule ' ) ) {
				continue;
			}
			$has_conditions = $conditional;
			$conditional = false;
			if ( ! preg_match( '/^RewriteRule\s+(\S+)\s+(\S+)\s+\[([^\]]+)\]\s*$/i', $line, $match ) ) {
				$skipped++;
				$errors[] = sprintf( 'Line %d: unsupported RewriteRule syntax.', $index + 1 );
				continue;
			}
			$source = self::exact_apache_source( $match[1] );
			$unsupported_flags = preg_replace( '/(?:^|,)(?:R=(?:301|302|307|308)|L|END)(?=,|$)/i', '', str_replace( ' ', '', $match[3] ) );
			$unsupported_flags = trim( $unsupported_flags, ',' );
			preg_match( '/(?:^|,)R=(301|302|307|308)(?:,|$)/i', $match[3], $status );
			if ( $has_conditions || '' !== $unsupported_flags || '' === $source || empty( $status[1] ) || str_contains( $match[2], '$' ) ) {
				$skipped++;
				$errors[] = sprintf( 'Line %d: only exact 301, 302, 307 or 308 rules are supported.', $index + 1 );
				continue;
			}
			$rules[] = array(
				'source_path'     => $source,
				'destination_url' => $match[2],
				'status_code'     => (int) $status[1],
				'enabled'         => true,
				'source_line'     => $index + 1,
				'review_flags'    => array(),
			);
		}
		return array( 'rules' => $rules, 'skipped' => $skipped, 'errors' => $errors );
	}

	private static function parse_csv( $contents ) {
		$stream = fopen( 'php://temp/maxmemory:1048576', 'w+b' );
		fwrite( $stream, (string) $contents );
		rewind( $stream );
		$columns = fgetcsv( $stream, 0, ',', '"', '' );
		$expected = array( 'source_path', 'destination_url', 'status_code', 'enabled', 'match_type', 'query_mode' );
		if ( $columns ) {
			$columns[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $columns[0] );
		}
		$rules = array();
		try {
			if ( $columns !== $expected ) {
				return new WP_Error( 'ssi_import_csv_header', __( 'Use the Insights CSV headers from Redirect Manager.', 'shongshoy-insights' ) );
			}
			while ( false !== ( $cells = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
				if ( array( null ) === $cells ) {
					continue;
				}
				if ( count( $cells ) !== count( $expected ) || count( $rules ) >= 2000 ) {
					return new WP_Error( 'ssi_import_csv_row', __( 'CSV rows must match the six headers, with up to 2,000 rows per file.', 'shongshoy-insights' ) );
				}
				$rules[] = array_combine( $expected, $cells );
			}
			return array( 'rules' => $rules, 'skipped' => 0, 'errors' => array() );
		} finally {
			fclose( $stream );
		}
	}

	public static function import_rules( array $rules, $source, $preview_only = false ) {
		$run = static fn() => self::process_rules( $rules, $source, $preview_only );
		$result = $preview_only ? $run() : SSI_Redirects::with_write_lock( $run );
		return is_wp_error( $result ) ? self::error_report( $result->get_error_message() ) : $result;
	}

	private static function process_rules( array $rules, $source, $preview_only ) {
		global $wpdb;
		$report = array( 'received' => count( $rules ), 'duplicates' => 0, 'imported' => 0, 'unchanged' => 0, 'conflicts' => 0, 'rejected' => 0, 'review' => 0, 'preview' => (bool) $preview_only, 'eligible' => 0, 'errors' => array() );
		if ( count( $rules ) > 2000 ) {
			return self::error_report( __( 'The import is limited to 2,000 source rules.', 'shongshoy-insights' ) );
		}
		$seen = array();
		$pending = array();
		$deadline = microtime( true ) + 15;
		foreach ( array_values( $rules ) as $index => $rule ) {
			if ( microtime( true ) >= $deadline ) {
				$report['errors'][] = 'Import time budget reached. Split the remaining rows into smaller batches.';
				break;
			}
			$line = is_scalar( $rule['source_line'] ?? null ) ? absint( $rule['source_line'] ) ?: $index + 1 : $index + 1;
			$path = $rule['source_path'] ?? null;
			$mode = $rule['match_type'] ?? 'exact';
			$query = $rule['query_mode'] ?? 'drop';
			$status = $rule['status_code'] ?? 301;
			$enabled = $rule['enabled'] ?? true;
			$flags = $rule['review_flags'] ?? array();
			$review = ! empty( $flags ) || 'review' === ( $rule['review_state'] ?? '' );
			if ( ! is_string( $path ) || ! in_array( $mode, array( 'exact', 'prefix', 'regex' ), true )
				|| ! in_array( $query, array( 'drop', 'preserve' ), true )
				|| ! is_scalar( $status ) || ! in_array( (string) $status, array( '301', '302', '307', '308', '410', '451' ), true )
				|| ! in_array( $enabled, array( true, false, 1, 0, '1', '0' ), true )
				|| ! is_string( $rule['notes'] ?? '' ) || ! is_array( $flags ) || array_filter( $flags, 'is_string' ) !== $flags ) {
				self::reject( $report, $line, 'Invalid source, status, or rule fields.' );
				continue;
			}
			$status = (int) $status;
			$target = SSI_Redirects::terminal_status( $status ) ? '' : SSI_Redirects::validate_target( $rule['destination_url'] ?? $rule['target_url'] ?? '' );
			if ( 'regex' === $mode ) {
				$normalized = SSI_Redirect_Path::regex_scope( $path ) ? $path : new WP_Error( 'ssi_pattern', 'Unsupported regex scope.' );
			} else {
				$normalized = SSI_Redirects::normalize_source( $path );
			}
			if ( is_wp_error( $normalized ) || is_wp_error( $target ) ) {
				self::reject( $report, $line, is_wp_error( $normalized ) ? $normalized->get_error_message() : $target->get_error_message() );
				continue;
			}
			$hash = SSI_Utils::hash( 'exact' === $mode ? $normalized : $mode . ':' . $normalized );
			$desired = array( $target, $status, (bool) $enabled, $query );
			if ( isset( $seen[ $hash ] ) ) {
				++$report[ $seen[ $hash ] === $desired ? 'duplicates' : 'conflicts' ];
				continue;
			}
			$seen[ $hash ] = $desired;
			$existing = 'exact' === $mode ? SSI_Redirects::find_exact( $normalized, false )
				: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SSI_DB::table( 'redirects' ) . ' WHERE source_hash=%s', $hash ), ARRAY_A );
			if ( $wpdb->last_error ) {
				self::reject( $report, $line, 'The saved rules could not be read.' );
				break;
			}
			if ( $existing ) {
				$original = array( $existing['target_url'], (int) $existing['status_code'], (bool) $existing['enabled'], $existing['query_mode'] ?? 'drop' );
				if ( $desired === $original ) {
					++$report['unchanged'];
				} else {
					++$report['conflicts'];
					$report['errors'][] = sprintf( 'Line %d: existing %s differs from proposed %s.', $line, $original[0], $target );
				}
				continue;
			}
			if ( $target && SSI_Redirects::would_loop( $normalized, $target, $pending, $mode ) ) {
				self::reject( $report, $line, 'The rule would create a loop or an excessive redirect chain.' );
				continue;
			}
			if ( 'exact' === $mode && $enabled ) {
				$pending[ $normalized ] = $target;
			}
			++$report['eligible'];
			$report['review'] += $review ? 1 : 0;
			if ( $preview_only ) {
				if ( count( $report['preview_rows'] ?? array() ) < 100 ) {
					$report['preview_rows'][] = array( $line, $normalized, $target, $status );
				}
				continue;
			}
			$result = SSI_Redirects::persist( $path, $target, $status, array(
				'import_source' => is_string( $rule['import_source'] ?? null ) ? $rule['import_source'] : $source,
				'external_id' => is_scalar( $rule['external_id'] ?? null ) ? (string) $rule['external_id'] : 'line:' . $line,
				'review_state' => $review ? 'review' : 'approved',
				'notes' => $rule['notes'] ?? implode( ', ', $flags ),
				'enabled' => (bool) $enabled,
				'match_type' => $mode,
				'query_mode' => $query,
			) );
			if ( is_wp_error( $result ) ) {
				self::reject( $report, $line, $result->get_error_message() );
			} else {
				++$report['imported'];
			}
		}
		$report['errors'] = array_slice( $report['errors'], 0, 40 );
		return $report;
	}

	private static function reject( array &$report, $line, $reason ) {
		++$report['rejected'];
		$report['errors'][] = sprintf( 'Line %d: %s', $line, $reason );
	}

	private static function exact_apache_source( $pattern ) {
		if ( ! str_starts_with( $pattern, '^' ) || ! str_ends_with( $pattern, '$' ) ) {
			return '';
		}
		$source = substr( $pattern, 1, -1 );
		if ( str_ends_with( $source, '/?' ) ) {
			$source = substr( $source, 0, -2 );
		}
		if ( preg_match( '/(?<!\\\\)[\[\](){}+*?|.^$]/u', $source ) ) {
			return '';
		}
		$source = preg_replace( '/\\\\([\\\\.^$|?*+()\[\]{}\/-])/', '$1', $source );
		return str_contains( $source, '\\' ) ? '' : '/' . ltrim( $source, '/' );
	}

	private static function error_report( $message ) {
		return array( 'received' => 0, 'imported' => 0, 'unchanged' => 0, 'conflicts' => 0, 'rejected' => 0, 'review' => 0, 'errors' => array( sanitize_text_field( $message ) ) );
	}

	private static function store_report( array $report, $source ) {
		$report['source'] = sanitize_text_field( $source );
		$report['finished_at'] = current_time( 'mysql' );
		set_transient( 'ssi_redirect_report_' . get_current_user_id(), $report, 15 * MINUTE_IN_SECONDS );
		unset( $report['input'], $report['preview_rows'] );
		update_option( self::REPORT_OPTION, $report, false );
	}

	private static function guard() {
		if ( ! current_user_can( 'ssi_manage_insights' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import redirects.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'This action requires POST.', 'shongshoy-insights' ), '', array( 'response' => 405 ) );
		}
	}

	private static function redirect_back( $notice ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'shongshoy-insights-redirects', 'ssi_notice' => sanitize_key( $notice ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
