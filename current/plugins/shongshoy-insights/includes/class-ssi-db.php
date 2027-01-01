<?php
/**
 * Database schema and bounded write helpers.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_DB {
	private const TABLES = array( 'daily', 'queries', 'searches', 'not_found', 'links', 'targets', 'redirects', 'insights', 'consent', 'jobs', 'http_errors', 'audit_state' );
	public const RETIRED = array( 'daily', 'queries', 'searches', 'consent' );

	public static function table( $name ) {
		global $wpdb;
		if ( ! in_array( $name, self::TABLES, true ) ) {
			return '';
		}
		return $wpdb->prefix . 'ssi_' . $name;
	}

	public static function version() {
		return (string) get_option( 'ssi_db_version', '' );
	}

	public static function with_lock( $purpose, callable $callback ) {
		global $wpdb;
		$name = 'ssi_' . substr( SSI_Utils::hash( DB_NAME . '|' . $wpdb->prefix . '|' . $purpose ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $name ) ) ) {
			return new WP_Error( 'ssi_db_busy', __( 'Another update is in progress or the database lock is unavailable. Retry shortly.', 'shongshoy-insights' ) );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	private static function http_error_schema() {
		global $wpdb;
		return 'CREATE TABLE ' . self::table( 'http_errors' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_date date NOT NULL,
			status_code smallint(5) unsigned NOT NULL,
			path_hash char(64) NOT NULL,
			request_path text NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			first_seen datetime NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY status_path_day (event_date,status_code,path_hash),
			KEY last_seen (last_seen)
		) " . $wpdb->get_charset_collate() . ';';
	}

	private static function verify_http_schema() {
		global $wpdb;
		$table = self::table( 'http_errors' );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
		$indexes = $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 );
		return ! $wpdb->last_error
			&& ! array_diff( array( 'id', 'event_date', 'status_code', 'path_hash', 'request_path', 'hits', 'last_seen' ), (array) $columns )
			&& ! array_diff( array( 'PRIMARY', 'status_path_day', 'last_seen' ), (array) $indexes );
	}

	private static function audit_schema() {
		global $wpdb;
		return 'CREATE TABLE ' . self::table( 'audit_state' ) . " (
			post_id bigint(20) unsigned NOT NULL,
			fingerprint char(64) NOT NULL,
			checked_at datetime NULL,
			link_hash char(64) NULL,
			PRIMARY KEY  (post_id)
		) " . $wpdb->get_charset_collate() . ';';
	}

	private static function add_maintenance_columns() {
		global $wpdb;
		$columns = array(
			'redirects' => array(
				'match_type' => "varchar(8) NOT NULL DEFAULT 'exact'",
				'query_mode' => "varchar(8) NOT NULL DEFAULT 'drop'",
				'match_scope' => 'char(64) NULL',
				'path_version' => 'tinyint(1) unsigned NOT NULL DEFAULT 1',
				'observed_day' => 'date NULL',
			),
			'not_found' => array( 'first_seen' => 'datetime NULL' ),
			'http_errors' => array( 'first_seen' => 'datetime NULL' ),
			'targets' => array(),
			'links' => array(),
		);
		$indexes = array(
			'redirects' => array( 'match_scope', 'match_scope,enabled' ),
			'links' => array( 'target_relation', 'target_hash' ),
			'targets' => array( 'target_next', 'next_check,id' ),
		);
		foreach ( $columns as $name => $allowlist ) {
			$table = self::table( $name );
			$existing = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
			$additions = array();
			foreach ( $allowlist as $column => $type ) {
				if ( ! in_array( $column, (array) $existing, true ) ) {
					$additions[] = "ADD COLUMN `{$column}` {$type}";
				}
			}
			if ( isset( $indexes[ $name ] ) ) {
				list( $index, $fields ) = $indexes[ $name ];
				if ( ! in_array( $index, (array) $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 ), true ) ) {
					$additions[] = "ADD INDEX {$index} ({$fields})";
				}
			}
			if ( $additions && false === $wpdb->query( "ALTER TABLE `{$table}` " . implode( ', ', $additions ) ) ) {
				return new WP_Error( 'ssi_schema_upgrade', __( 'Insights could not add maintenance columns. Existing redirect data was retained.', 'shongshoy-insights' ) );
			}
		}
		return true;
	}

	public static function require_transactions( array $names, $with_options = false, $with_postmeta = false ) {
		global $wpdb;
		static $engines = array();
		$tables = array_map( array( __CLASS__, 'table' ), $names );
		if ( $with_options ) { $tables[] = $wpdb->options; }
		if ( $with_postmeta ) { $tables[] = $wpdb->postmeta; }
		foreach ( $tables as $table ) {
			if ( ! isset( $engines[ $table ] ) ) {
				$engines[ $table ] = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
			}
			if ( 'InnoDB' !== $engines[ $table ] ) {
				return new WP_Error( 'ssi_database_engine', sprintf( 'Safe resumable writes require InnoDB. Ask your host to check the storage engine of %s; no automatic table conversion was attempted.', $table ) );
			}
		}
		return true;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$sql     = array();

		$sql[] = 'CREATE TABLE ' . self::table( 'not_found' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_date date NOT NULL,
			path_hash char(64) NOT NULL,
			request_path text NOT NULL,
			referrer text NULL,
			request_kind varchar(12) NOT NULL DEFAULT 'reader',
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			first_seen datetime NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY path_day (event_date,path_hash),
			KEY event_date (event_date),
			KEY hits (hits)
		) {$charset};";

		$sql[] = 'CREATE TABLE ' . self::table( 'targets' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			target_hash char(64) NOT NULL,
			target_url text NOT NULL,
			target_host varchar(191) NOT NULL DEFAULT '',
			target_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_internal tinyint(1) unsigned NOT NULL DEFAULT 0,
			http_code smallint(5) unsigned NOT NULL DEFAULT 0,
			final_url text NULL,
			redirect_hops smallint(5) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			error_message varchar(500) NULL,
			consecutive_failures smallint(5) unsigned NOT NULL DEFAULT 0,
			retry_after datetime NULL,
			last_checked datetime NULL,
			next_check datetime NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY target_hash (target_hash),
			KEY due (status,next_check),
			KEY target_host (target_host),
			KEY target_post (target_post_id),
			KEY target_next (next_check,id)
		) {$charset};";

		$sql[] = 'CREATE TABLE ' . self::table( 'links' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_post_id bigint(20) unsigned NOT NULL,
			target_hash char(64) NOT NULL,
			target_url text NOT NULL,
			is_internal tinyint(1) unsigned NOT NULL DEFAULT 0,
			http_code smallint(5) unsigned NOT NULL DEFAULT 0,
			final_url text NULL,
			redirect_hops smallint(5) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			error_message varchar(500) NULL,
			last_checked datetime NULL,
			next_check datetime NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_target (source_post_id,target_hash),
			KEY due (status,next_check),
			KEY http_code (http_code),
			KEY target_relation (target_hash)
		) {$charset};";

		$sql[] = 'CREATE TABLE ' . self::table( 'redirects' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_hash char(64) NOT NULL,
			source_path text NOT NULL,
			target_url text NOT NULL,
			status_code smallint(5) unsigned NOT NULL DEFAULT 301,
			match_type varchar(8) NOT NULL DEFAULT 'exact',
			query_mode varchar(8) NOT NULL DEFAULT 'drop',
			match_scope char(64) NULL,
			path_version tinyint(1) unsigned NOT NULL DEFAULT 1,
			observed_day date NULL,
			enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
			import_source varchar(40) NOT NULL DEFAULT 'manual',
			external_id varchar(191) NOT NULL DEFAULT '',
			review_state varchar(16) NOT NULL DEFAULT 'approved',
			notes varchar(500) NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_hash (source_hash),
			KEY match_scope (match_scope,enabled),
			KEY enabled (enabled),
			KEY import_source (import_source),
			KEY review_state (review_state)
		) {$charset};";

		$sql[] = 'CREATE TABLE ' . self::table( 'insights' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			fingerprint char(64) NOT NULL,
			insight_type varchar(64) NOT NULL,
			severity varchar(12) NOT NULL DEFAULT 'info',
			object_type varchar(24) NOT NULL DEFAULT 'site',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL,
			message text NOT NULL,
			evidence_json longtext NULL,
			evidence_hash char(64) NOT NULL DEFAULT '',
			status varchar(16) NOT NULL DEFAULT 'active',
			snoozed_until datetime NULL,
			first_seen datetime NOT NULL,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY fingerprint (fingerprint),
			KEY status_severity (status,severity),
			KEY object_ref (object_type,object_id)
		) {$charset};";

		$sql[] = 'CREATE TABLE ' . self::table( 'jobs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_key varchar(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'running',
			started_at datetime NOT NULL,
			finished_at datetime NULL,
			duration_ms bigint(20) unsigned NOT NULL DEFAULT 0,
			summary_json longtext NULL,
			error_message text NULL,
			PRIMARY KEY  (id),
			KEY job_status (job_key,status),
			KEY started_at (started_at)
		) {$charset};";

		$sql[] = self::http_error_schema();
		$sql[] = self::audit_schema();
		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		$migrated = $wpdb->query(
			'INSERT IGNORE INTO ' . self::table( 'targets' ) . ' (target_hash,target_url,target_host,is_internal,http_code,final_url,redirect_hops,status,error_message,last_checked,next_check,updated_at)
			SELECT target_hash,MAX(target_url),\'\',MAX(is_internal),MAX(http_code),MAX(final_url),MAX(redirect_hops),MAX(status),MAX(error_message),MAX(last_checked),MAX(next_check),MAX(updated_at)
			FROM ' . self::table( 'links' ) . ' GROUP BY target_hash'
		);
		if ( false === $migrated ) {
			$error = new WP_Error( 'ssi_target_migration_failed', 'Insights could not migrate existing link targets.' );
			update_option( 'ssi_schema_error', $error->get_error_message(), false );
			return $error;
		}

		$missing = array();
		foreach ( array_diff( self::TABLES, self::RETIRED ) as $name ) {
			$table = self::table( $name );
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $table !== $found ) {
				$missing[] = $table;
			}
		}
		if ( $missing ) {
			$error = new WP_Error( 'ssi_schema_incomplete', sprintf( 'Insights database migration did not create: %s', implode( ', ', $missing ) ) );
			update_option( 'ssi_schema_error', $error->get_error_message(), false );
			return $error;
		}
		$schema_error = self::verify_schema();
		if ( is_wp_error( $schema_error ) ) {
			update_option( 'ssi_schema_error', $schema_error->get_error_message(), false );
			return $schema_error;
		}

		add_option( 'ssi_redirect_patterns_configured', '0', '', false );
		delete_option( 'ssi_schema_error' );
		update_option( 'ssi_db_version', SSI_DB_VERSION, false );
		return true;
	}

	public static function verify_schema() {
		global $wpdb;
		$requirements = array(
			'not_found' => array( array( 'event_date', 'path_hash', 'request_kind', 'hits' ), array( 'PRIMARY', 'path_day' ) ),
			'targets'   => array( array( 'target_hash', 'target_url', 'status', 'consecutive_failures', 'next_check' ), array( 'PRIMARY', 'target_hash', 'due', 'target_next' ) ),
			'links'     => array( array( 'source_post_id', 'target_hash', 'status', 'last_checked' ), array( 'PRIMARY', 'source_target', 'due', 'target_relation' ) ),
			'redirects' => array( array( 'source_hash', 'source_path', 'target_url', 'enabled', 'import_source', 'review_state', 'match_type', 'match_scope', 'query_mode', 'path_version', 'observed_day' ), array( 'PRIMARY', 'source_hash', 'import_source', 'review_state', 'match_scope' ) ),
			'insights'  => array( array( 'fingerprint', 'evidence_hash', 'status', 'snoozed_until' ), array( 'PRIMARY', 'fingerprint', 'status_severity' ) ),
			'audit_state' => array( array( 'post_id', 'fingerprint', 'checked_at', 'link_hash' ), array( 'PRIMARY' ) ),
			'jobs'      => array( array( 'job_key', 'status', 'summary_json', 'error_message' ), array( 'PRIMARY', 'job_status' ) ),
		);
		$problems = self::verify_http_schema() ? array() : array( self::table( 'http_errors' ) );
		foreach ( $requirements as $name => $required ) {
			$table   = self::table( $name );
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 );
			$indexes = $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 );
			if ( ! is_array( $columns ) || ! is_array( $indexes ) ) {
				$problems[] = $table . ' metadata unavailable';
				continue;
			}
			foreach ( array_diff( $required[0], array_unique( $columns ) ) as $column ) {
				$problems[] = $table . '.' . $column . ' column';
			}
			foreach ( array_diff( $required[1], array_unique( $indexes ) ) as $index ) {
				$problems[] = $table . '.' . $index . ' index';
			}
		}
		return $problems ? new WP_Error( 'ssi_schema_incomplete', 'Insights database schema is incomplete: ' . implode( ', ', $problems ) ) : true;
	}

	public static function maybe_upgrade() {
		if ( SSI_DB_VERSION === self::version() ) {
			return true;
		}
		return self::with_lock( 'schema', static function () {
			// Re-read after acquiring the lock, including with a persistent object cache.
			wp_cache_delete( 'ssi_db_version', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$version = self::version();
			if ( SSI_DB_VERSION === $version ) {
				return true;
			}
			if ( ! in_array( $version, array( '4', '5' ), true ) ) {
				if ( $version && version_compare( $version, SSI_DB_VERSION, '>' ) ) {
					return new WP_Error( 'ssi_schema_newer', __( 'The database belongs to a newer Insights release.', 'shongshoy-insights' ) );
				}
				return self::install();
			}
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( self::http_error_schema() );
			dbDelta( self::audit_schema() );
			$added = self::add_maintenance_columns();
			$layout = is_wp_error( $added ) ? $added : self::verify_schema();
			if ( is_wp_error( $layout ) ) {
				update_option( 'ssi_schema_error', $layout->get_error_message(), false );
				return $layout;
			}
			add_option( 'ssi_redirect_patterns_configured', '0', '', false );
			SSI_Scheduler::retire_legacy_events();
			update_option( 'ssi_db_version', SSI_DB_VERSION, false );
			if ( SSI_DB_VERSION !== self::version() ) {
				return new WP_Error( 'ssi_schema_version', __( 'Insights could not save the database version.', 'shongshoy-insights' ) );
			}
			delete_option( 'ssi_schema_error' );
			return true;
		} );
	}

	public static function record_error( $status, $path, $referrer = '', $kind = 'reader' ) {
		global $wpdb;
		$date = wp_date( 'Y-m-d' );
		$now = current_time( 'mysql' );
		$hash = SSI_Utils::hash( $path );
		$table = self::table( 404 === $status ? 'not_found' : 'http_errors' );
		$limit = 404 === $status ? 1500 : 500;
		// Keep recurring signatures after the daily distinct-path budget is full.
		$where = 404 === $status ? $wpdb->prepare( 'event_date=%s AND path_hash=%s', $date, $hash )
			: $wpdb->prepare( 'event_date=%s AND status_code=%d AND path_hash=%s', $date, $status, $hash );
		$allowed = $wpdb->prepare(
			"WHERE EXISTS (SELECT 1 FROM {$table} WHERE {$where})
			 OR (SELECT COUNT(*) FROM (SELECT id FROM {$table} WHERE event_date=%s LIMIT %d) AS recent) < %d",
			$date, $limit, $limit
		);
		if ( 404 === $status ) {
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (event_date,path_hash,request_path,referrer,request_kind,hits,first_seen,last_seen)
				SELECT %s,%s,%s,%s,%s,1,%s,%s ",
				$date, $hash, $path, $referrer, $kind, $now, $now
			) . " {$allowed} ON DUPLICATE KEY UPDATE hits=hits+1,referrer=COALESCE(NULLIF(VALUES(referrer),''),referrer),last_seen=GREATEST(last_seen,VALUES(last_seen))";
		} else {
			$sql = $wpdb->prepare(
				"INSERT INTO {$table} (event_date,status_code,path_hash,request_path,hits,first_seen,last_seen)
				SELECT %s,%d,%s,%s,1,%s,%s ",
				$date, $status, $hash, $path, $now, $now
			) . " {$allowed} ON DUPLICATE KEY UPDATE hits=hits+1,last_seen=GREATEST(last_seen,VALUES(last_seen))";
		}
		return $wpdb->query( $sql );
	}

	public static function upsert_insight( array $insight ) {
		global $wpdb;
		$type        = sanitize_key( $insight['type'] ?? 'general' );
		$object_type = sanitize_key( $insight['object_type'] ?? 'site' );
		$object_id   = absint( $insight['object_id'] ?? 0 );
		$identity    = $insight['identity'] ?? ( $object_type . ':' . $object_id );
		$fingerprint = SSI_Utils::hash( $type . '|' . $identity );
		$severity    = in_array( $insight['severity'] ?? '', array( 'info', 'low', 'medium', 'high' ), true ) ? $insight['severity'] : 'info';
		$evidence    = wp_json_encode( $insight['evidence'] ?? array() );
		$evidence_hash = SSI_Utils::hash( $evidence );
		$now         = current_time( 'mysql' );
		$table       = self::table( 'insights' );
		$sql         = "INSERT INTO {$table} (fingerprint,insight_type,severity,object_type,object_id,title,message,evidence_json,evidence_hash,status,first_seen,last_seen)
			VALUES (%s,%s,%s,%s,%d,%s,%s,%s,%s,'active',%s,%s)
			ON DUPLICATE KEY UPDATE
				severity=VALUES(severity),title=VALUES(title),message=VALUES(message),
				status=CASE
					WHEN status='ignored' THEN 'ignored'
					WHEN status='dismissed' AND VALUES(severity)='high' AND evidence_hash<>VALUES(evidence_hash) THEN 'active'
					WHEN status='dismissed' THEN 'dismissed'
					WHEN status='snoozed' AND snoozed_until>VALUES(last_seen) THEN 'snoozed'
					ELSE 'active'
				END,
				snoozed_until=CASE WHEN status='snoozed' AND snoozed_until>VALUES(last_seen) THEN snoozed_until ELSE NULL END,
				evidence_json=VALUES(evidence_json),evidence_hash=VALUES(evidence_hash),last_seen=VALUES(last_seen)";
		return $wpdb->query(
			$wpdb->prepare(
				$sql, $fingerprint, $type, $severity, $object_type, $object_id,
				sanitize_text_field( $insight['title'] ?? '' ), sanitize_textarea_field( $insight['message'] ?? '' ),
				$evidence, $evidence_hash, $now, $now
			)
		);
	}

	public static function resolve_insight( $type, $identity ) {
		global $wpdb;
		$fingerprint = SSI_Utils::hash( sanitize_key( $type ) . '|' . $identity );
		return false !== $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table( 'insights' ) . " SET status='resolved',snoozed_until=NULL WHERE fingerprint=%s",
				$fingerprint
			)
		);
	}

	public static function set_insight_decision( $id, $decision ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id || ! in_array( $decision, array( 'dismissed', 'snoozed', 'ignored' ), true ) ) {
			return false;
		}
		if ( 'snoozed' === $decision ) {
			return false !== $wpdb->update(
				self::table( 'insights' ),
				array( 'status' => $decision, 'snoozed_until' => wp_date( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ),
				array( 'id' => $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		}
		return false !== $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table( 'insights' ) . ' SET status=%s,snoozed_until=NULL WHERE id=%d',
				$decision,
				$id
			)
		);
	}

	public static function resolve_stale_insights( array $types, $started_at ) {
		global $wpdb;
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		if ( empty( $types ) ) {
			return true;
		}
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$args         = array_merge( $types, array( $started_at ) );
		$sql          = 'UPDATE ' . self::table( 'insights' ) . " SET status='resolved' WHERE insight_type IN ({$placeholders}) AND last_seen < %s";
		return false !== $wpdb->query( $wpdb->prepare( $sql, $args ) );
	}

	public static function resolve_stale_insights_for_objects( array $types, $started_at, array $object_ids ) {
		global $wpdb;
		$types      = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		$object_ids = array_values( array_filter( array_map( 'absint', $object_ids ) ) );
		if ( empty( $types ) || empty( $object_ids ) ) {
			return true;
		}
		$type_marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$id_marks   = implode( ',', array_fill( 0, count( $object_ids ), '%d' ) );
		$args       = array_merge( $types, $object_ids, array( $started_at ) );
		$sql        = 'UPDATE ' . self::table( 'insights' ) . " SET status='resolved' WHERE insight_type IN ({$type_marks}) AND object_id IN ({$id_marks}) AND last_seen < %s";
		return false !== $wpdb->query( $wpdb->prepare( $sql, $args ) );
	}

	public static function start_job( $job_key ) {
		global $wpdb;
		$inserted = $wpdb->insert(
			self::table( 'jobs' ),
			array( 'job_key' => sanitize_key( $job_key ), 'status' => 'running', 'started_at' => current_time( 'mysql' ) ),
			array( '%s', '%s', '%s' )
		);
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	public static function finish_job( $job_id, $started_microtime, array $summary, $error = '', $status = '' ) {
		global $wpdb;
		$status = in_array( $status, array( 'completed', 'partial', 'deferred', 'failed' ), true ) ? $status : ( '' === $error ? 'completed' : 'failed' );
		return false !== $wpdb->update(
			self::table( 'jobs' ),
			array(
				'status'        => $status,
				'finished_at'   => current_time( 'mysql' ),
				'duration_ms'   => max( 0, (int) round( ( microtime( true ) - $started_microtime ) * 1000 ) ),
				'summary_json'  => wp_json_encode( $summary ),
				'error_message' => sanitize_textarea_field( $error ),
			),
			array( 'id' => absint( $job_id ) ),
			array( '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	public static function cleanup( $deadline = 0 ) {
		global $wpdb;
		$event_days   = absint( SSI_Settings::get( 'event_retention_days', 30 ) );

		$deadline = $deadline ?: microtime( true ) + 2;
		$cutoff = SSI_Utils::days_ago( $event_days );
		$tasks = array(
			'insights' => array( 'last_seen', SSI_Utils::days_ago( SSI_Settings::get( 'resolved_retention_days', 30 ) ), " AND status='resolved'" ),
			'not_found' => array( 'event_date', $cutoff, " AND request_kind<>'probe'" ),
			'http_errors' => array( 'event_date', $cutoff ),
			'jobs' => array( 'started_at', SSI_Utils::days_ago( SSI_Settings::get( 'job_retention_days', 14 ) ), " AND status<>'running' AND job_key NOT IN ('redirect_backup','link_repair_backup')" ),
		);
		$probe_table = self::table( 'not_found' );
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$probe_table} WHERE event_date<%s AND request_kind='probe' LIMIT 100", SSI_Utils::days_ago( 7 ) ) );
		if ( false === $deleted ) {
			return array( 'state' => 'error', 'message' => 'Sampled probe cleanup could not complete.' );
		}
		$rotation = absint( get_option( 'ssi_cleanup_rotation', 0 ) ) % count( $tasks );
		$tasks = array_slice( $tasks, $rotation, null, true ) + array_slice( $tasks, 0, $rotation, true );
		update_option( 'ssi_cleanup_rotation', ( $rotation + 1 ) % count( $tasks ), false );
		$state = 100 === $deleted ? 'partial' : 'complete';
		foreach ( $tasks as $name => $task ) {
			if ( microtime( true ) >= $deadline ) {
				return array( 'state' => 'partial', 'deleted' => $deleted );
			}
			$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table( $name ) . " WHERE {$task[0]} < %s" . ( $task[2] ?? '' ) . ' LIMIT 500', $task[1] ) );
			if ( false === $result ) {
				return array( 'state' => 'error', 'deleted' => $deleted, 'message' => 'Retention cleanup could not complete.' );
			}
			$deleted += $result;
			if ( 500 === $result ) {
				$state = 'partial';
			}
		}
		if ( microtime( true ) >= $deadline ) {
			return array( 'state' => 'partial', 'deleted' => $deleted );
		}
		$links = self::table( 'links' );
		$ids = $wpdb->get_col( "SELECT l.id FROM {$links} l LEFT JOIN {$wpdb->posts} p ON p.ID=l.source_post_id WHERE p.ID IS NULL OR p.post_status<>'publish' OR p.post_password<>'' LIMIT 100" );
		if ( $wpdb->last_error || ! is_array( $ids ) ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
		if ( $ids ) {
			$resolved_ids = array();
			foreach ( $ids as $id ) {
				if ( microtime( true ) >= $deadline ) { $state = 'partial'; break; }
				if ( ! self::resolve_insight( 'broken_link', $id ) || ! self::resolve_insight( 'redirect_chain', $id ) ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
				$resolved_ids[] = $id;
			}
			if ( $resolved_ids ) {
				$marks = implode( ',', array_fill( 0, count( $resolved_ids ), '%d' ) );
				$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$links} WHERE id IN ({$marks})", $resolved_ids ) );
				if ( false === $removed ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
				$deleted += $removed;
			}
			if ( count( $ids ) === 100 ) { $state = 'partial'; }
		}
		if ( microtime( true ) >= $deadline ) { return array( 'state' => 'partial', 'deleted' => $deleted ); }
		$targets = self::table( 'targets' );
		$ids = $wpdb->get_col( "SELECT t.id FROM {$targets} t LEFT JOIN {$links} l ON l.target_hash=t.target_hash WHERE l.id IS NULL LIMIT 100" );
		if ( $wpdb->last_error || ! is_array( $ids ) ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$targets} WHERE id IN ({$marks})", $ids ) );
			if ( false === $removed ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
			$deleted += $removed;
			if ( count( $ids ) === 100 ) { $state = 'partial'; }
		}
		if ( microtime( true ) >= $deadline ) { return array( 'state' => 'partial', 'deleted' => $deleted ); }
		$insights = self::table( 'insights' );
		$ids = $wpdb->get_col( "SELECT i.id FROM {$insights} i LEFT JOIN {$wpdb->posts} p ON p.ID=i.object_id WHERE i.object_type='post' AND i.status='active' AND (p.ID IS NULL OR p.post_status<>'publish') LIMIT 100" );
		if ( $wpdb->last_error || ! is_array( $ids ) ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE {$insights} SET status='resolved' WHERE id IN ({$marks})", $ids ) ) ) { return array( 'state' => 'error', 'deleted' => $deleted ); }
			if ( count( $ids ) === 100 ) { $state = 'partial'; }
		}
		$transients = self::delete_owned_transients( $deadline );
		if ( false === $transients ) { $state = 'error'; }
		elseif ( ! $transients['complete'] ) { $state = 'partial'; }
		return array( 'state' => $state, 'deleted' => $deleted, 'transients' => $transients['deleted'] ?? 0 );
	}

	private static function delete_owned_transients( $deadline ) {
		global $wpdb;
		$now = time();
		$timeouts = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d LIMIT 100",
				$wpdb->esc_like( '_transient_timeout_ssi_' ) . '%',
				$now
			)
		);
		if ( $wpdb->last_error || ! is_array( $timeouts ) ) { return false; }
		$deleted = 0;
		foreach ( $timeouts as $timeout_name ) {
			if ( microtime( true ) >= $deadline ) { return array( 'complete' => false, 'deleted' => $deleted ); }
			$expires = (int) get_option( $timeout_name, 0 );
			if ( $expires >= $now ) { continue; }
			$key = substr( $timeout_name, strlen( '_transient_timeout_' ) );
			// These are expired database copies. A live external cache entry may have a newer value.
			delete_option( '_transient_' . $key );
			if ( $wpdb->last_error ) { return false; }
			$removed = delete_option( $timeout_name );
			if ( $wpdb->last_error ) { return false; }
			$deleted += (int) $removed;
		}
		return array( 'complete' => count( $timeouts ) < 100, 'deleted' => $deleted );
	}

	public static function table_sizes() {
		global $wpdb;
		$tables = array_values( array_map( array( __CLASS__, 'table' ), self::TABLES ) );
		$marks  = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
		$sql    = "SELECT table_name,engine,table_rows,data_length,index_length,(data_length + index_length) AS bytes FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name IN ({$marks})";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $tables ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
