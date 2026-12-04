<?php
/**
 * Administrator-only Cloudflare Bulk Redirect list manager.
 * No frontend API calls, automatic writes, or changes to the existing local engine.
 */
defined( 'ABSPATH' ) || exit;

final class SSI_Cloudflare_Redirects {
	const LIST_NAME = 'ssi_shongshoy_redirects';
	const MARKER = 'Managed by Shongshoy Insights';
	const STATE = 'ssi_cf_redirect_operation';
	const BACKUP = 'ssi_cf_redirect_backup';
	const MAX_ITEMS = 8000;
	const HISTORY = 'ssi_cf_redirect_history';
	const WORK = 'ssi_cf_redirect_work';
	const LEASE = 'ssi_cf_redirect_lease';
	const BATCH = 100;
	const DIRTY = 'ssi_cf_redirect_dirty';
	const RECONCILE = 'ssi_cf_redirect_reconcile';
	const SCAN = 'ssi_cf_redirect_scan';
	const MAX_HISTORY_BYTES = 8000000;
	const MAX_BYTES = 4000000;
	const PAGE = 'shongshoy-insights-cloudflare';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_ssi_cf_redirects', array( __CLASS__, 'handle' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_worker' ) );
	}
	public static function menu() {
		add_submenu_page( 'shongshoy-insights', 'Cloudflare Redirects', 'Cloudflare Redirects', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}
	private static function fail( $message ) {
		return new WP_Error( 'ssi_cf_redirects', $message );
	}
	private static function config() {
		$c = array(
			'account' => defined( 'SSI_CF_ACCOUNT_ID' ) ? SSI_CF_ACCOUNT_ID : '',
			'list' => defined( 'SSI_CF_REDIRECT_LIST_ID' ) ? SSI_CF_REDIRECT_LIST_ID : '',
			'token' => defined( 'SSI_CF_API_TOKEN' ) ? SSI_CF_API_TOKEN : '',
		);
		if ( ! is_string( $c['account'] ) || ! preg_match( '/^[a-f0-9]{32}$/iD', $c['account'] )
			|| ! is_string( $c['list'] ) || ! preg_match( '/^[a-f0-9]{32}$/iD', $c['list'] )
			|| ! is_string( $c['token'] ) || ! preg_match( '/^[A-Za-z0-9_.-]{20,250}$/D', $c['token'] ) ) {
			return self::fail( 'Configure the three SSI_CF constants in wp-config.php. See docs/cloudflare-setup.txt.' );
		}
		return $c;
	}
	private static function identity( $c ) {
		return strtolower( $c['account'] . ':' . $c['list'] );
	}
	private static function request( $c, $method, $path, $body = null, $ruleset = false ) {
		$args = array(
			'method' => $method, 'timeout' => 6, 'redirection' => 0,
			'sslverify' => true, 'reject_unsafe_urls' => true,
			'limit_response_size' => self::MAX_BYTES,
			'headers' => array( 'Authorization' => 'Bearer ' . $c['token'], 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
			if ( false === $args['body'] || strlen( $args['body'] ) > self::MAX_BYTES ) {
				return self::fail( 'API payload exceeds the safe size limit.' );
			}
		}
		$response = wp_safe_remote_request( 'https://api.cloudflare.com/client/v4/accounts/' . $c['account'] . ( $ruleset ? '/rulesets' : '/rules/lists' ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			return self::fail( 'Cloudflare transport error. Check connectivity; do not blindly retry a write.' );
		}
		$status = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true, 32 );
		if ( $status < 200 || $status >= 300 || ! is_array( $data ) || true !== ( $data['success'] ?? false ) || ! array_key_exists( 'result', $data ) ) {
			// Never log the request, response body, headers, or credentials.
			return self::fail( 'Cloudflare request failed (HTTP ' . (int) $status . '). Check token, list, quota and Cloudflare dashboard.' );
		}
		return $data;
	}
	private static function checked_list( $c ) {
		$r = self::request( $c, 'GET', '/' . $c['list'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$m = $r['result'];
		if ( ! is_array( $m ) || ( $m['id'] ?? '' ) !== $c['list'] || 'redirect' !== ( $m['kind'] ?? '' )
			|| self::LIST_NAME !== ( $m['name'] ?? '' ) || self::MARKER !== ( $m['description'] ?? '' ) ) {
			return self::fail( 'Refusing to use a list without the exact dedicated name, description and redirect type.' );
		}
		if ( ! isset( $m['num_items'] ) || (int) $m['num_items'] > self::MAX_ITEMS ) {
			return self::fail( 'List is too large for this release. No changes were made.' );
		}
		return $m;
	}
	/** Canonical API payload for comparison; preserve comments in backups. */
	private static function item( array $r, $comment = '' ) {
		return array( 'redirect' => array(
			'source_url' => self::percent_case( (string) $r['source_url'] ),
			'target_url' => self::percent_case( (string) $r['target_url'] ),
			'status_code' => (int) ( $r['status_code'] ?? 301 ),
			'preserve_query_string' => (bool) ( $r['preserve_query_string'] ?? false ),
			'include_subdomains' => (bool) ( $r['include_subdomains'] ?? false ),
			'subpath_matching' => (bool) ( $r['subpath_matching'] ?? false ),
			'preserve_path_suffix' => ! empty( $r['subpath_matching'] ) && (bool) ( $r['preserve_path_suffix'] ?? true ),
		), 'comment' => (string) $comment );
	}
	/** Read at most one API page per background step; persisted cursor, bounded
	 * inventory and final metadata comparison detect interrupted/changed scans.
	 */
	private static function scan_remote( $c, array $job, $purpose, &$ids = null ) {
		$key = $job['job_id'] . ':' . $purpose . ':' . ( 'verify' === $purpose ? $job['batch_expected'] : $job['current'] );
		$scan = get_option( self::SCAN, array() );
		if ( ! is_array( $scan ) || ( $scan['key'] ?? '' ) !== $key ) {
			$m = self::checked_list( $c );
			if ( is_wp_error( $m ) ) { return $m; }
			$scan = array( 'key' => $key, 'count' => (int) $m['num_items'], 'modified' => $m['modified_on'] ?? '',
				'cursor' => '', 'pages' => 0, 'items' => array(), 'ids' => array(), 'stage' => 'pages' );
			return self::save_option( self::SCAN, $scan ) ? null : self::fail( 'Could not save scan cursor.' );
		}
		if ( 'final' === $scan['stage'] ) {
			$m = self::checked_list( $c );
			if ( is_wp_error( $m ) ) { return $m; }
			if ( (int) $m['num_items'] !== $scan['count'] || ( $m['modified_on'] ?? '' ) !== $scan['modified'] || count( $scan['items'] ) !== $scan['count'] ) {
				delete_option( self::SCAN );
				return self::fail( 'Remote list changed during paginated readback.' );
			}
			$items = $scan['items'];
			$ids = $scan['ids'];
			ksort( $items, SORT_STRING );
			delete_option( self::SCAN );
			return $items;
		}
		$cursor = $scan['cursor'];
		$r = self::request( $c, 'GET', '/' . $c['list'] . '/items?per_page=500' . ( $cursor ? '&cursor=' . rawurlencode( $cursor ) : '' ) );
		if ( is_wp_error( $r ) ) { return $r; }
		if ( ! is_array( $r['result'] ) ) { return self::fail( 'Unexpected list response.' ); }
		foreach ( $r['result'] as $entry ) {
			$v = $entry['redirect'] ?? null;
			if ( ! is_array( $v ) || ! is_string( $v['source_url'] ?? null ) || ! is_string( $v['target_url'] ?? null )
				|| ! is_string( $entry['id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/iD', $entry['id'] ) ) {
				delete_option( self::SCAN );
				return self::fail( 'Invalid remote redirect item.' );
			}
			$source = self::percent_case( $v['source_url'] );
			$host = wp_parse_url( 'https://' . preg_replace( '~^https?://~i', '', $source ), PHP_URL_HOST );
			if ( ! in_array( strtolower( (string) $host ), array( 'shongshoy.com', 'www.shongshoy.com' ), true ) || isset( $scan['items'][ $source ] ) ) {
				delete_option( self::SCAN );
				return self::fail( 'Foreign or duplicate source in dedicated list.' );
			}
			$scan['items'][ $source ] = self::item( $v, $entry['comment'] ?? '' );
			$scan['ids'][ $source ] = $entry['id'];
		}
		$next = $r['result_info']['cursors']['after'] ?? '';
		++$scan['pages'];
		if ( ( $next && $next === $cursor ) || $scan['pages'] > 17 || count( $scan['items'] ) > self::MAX_ITEMS ) {
			delete_option( self::SCAN );
			return self::fail( 'Remote scan exceeded cursor or inventory limits.' );
		}
		$scan['cursor'] = $next;
		$scan['stage'] = $next ? 'pages' : 'final';
		if ( strlen( wp_json_encode( $scan ) ) > self::MAX_BYTES ) {
			delete_option( self::SCAN );
			return self::fail( 'Remote scan exceeds the 4 MB storage budget.' );
		}
		return self::save_option( self::SCAN, $scan ) ? null : self::fail( 'Could not save remote scan page.' );
	}
	private static function remote( $c, &$ids = null ) {
		$m = self::checked_list( $c );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$items = array();
		$ids = array();
		$cursor = '';
		$deadline = microtime( true ) + 18;
		for ( $page = 0; $page < 17; ++$page ) {
			if ( microtime( true ) > $deadline ) { return self::fail( 'Remote preview exceeded the time budget. Try again when the API responds faster.' ); }
			$r = self::request( $c, 'GET', '/' . $c['list'] . '/items?per_page=500' . ( $cursor ? '&cursor=' . rawurlencode( $cursor ) : '' ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( ! is_array( $r['result'] ) ) {
				return self::fail( 'Unexpected list response.' );
			}
			foreach ( $r['result'] as $entry ) {
				$v = $entry['redirect'] ?? null;
				if ( ! is_array( $v ) || ! is_string( $v['source_url'] ?? null ) || ! is_string( $v['target_url'] ?? null ) ) {
					return self::fail( 'Unexpected remote item; refusing to replace the list.' );
				}
				$key = self::percent_case( $v['source_url'] );
				$host = wp_parse_url( 'https://' . preg_replace( '~^https?://~i', '', $key ), PHP_URL_HOST );
				if ( ! in_array( strtolower( (string) $host ), array( 'shongshoy.com', 'www.shongshoy.com' ), true ) || isset( $items[ $key ] ) ) {
					return self::fail( 'Foreign or duplicate source in dedicated list. Review it in Cloudflare.' );
				}
				if ( ! is_string( $entry['id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/iD', $entry['id'] ) ) {
					return self::fail( 'Missing remote item ID.' );
				}
				$ids[ $key ] = $entry['id'];
				$items[ $key ] = self::item( $v, $entry['comment'] ?? '' );
			}
			$next = $r['result_info']['cursors']['after'] ?? '';
			if ( ! $next ) {
				// Fail closed if pagination was incomplete or the list changed during reading.
				if ( count( $items ) !== (int) $m['num_items'] || count( $items ) > self::MAX_ITEMS ) {
					return self::fail( 'Remote list changed or pagination was incomplete. Retry preview.' );
				}
				ksort( $items, SORT_STRING );
				return $items;
			}
			if ( $next === $cursor || count( $items ) > self::MAX_ITEMS ) {
				break;
			}
			$cursor = $next;
		}
		return self::fail( 'Remote list exceeded the bounded pagination limit.' );
	}
	/** Convert approved exact rules only; keep non-equivalent rules on the origin. */
	public static function compile( array $rows ) {
		$items = $skipped = $sources = $patterns = array();
		foreach ( $rows as $r ) {
			if ( 'exact' === ( $r['match_type'] ?? '' ) ) {
				$p = SSI_Redirect_Path::normalize( $r['source_path'] );
				if ( $p ) {
					$sources[ $p ] = true;
				}
			} else {
				$patterns[] = $r;
			}
		}
		foreach ( $rows as $r ) {
			$reason = '';
			$p = SSI_Redirect_Path::normalize( $r['source_path'] );
			$t = $r['target_url'];
			$validated = SSI_Redirects::validate_target( $t );
			if ( ! is_wp_error( $validated ) ) {
				$t = $validated;
			}
			$status = (int) $r['status_code'];
			$host = strtolower( (string) wp_parse_url( $t, PHP_URL_HOST ) );
			$preserve = 'preserve' === ( $r['query_mode'] ?? '' );
			$same = in_array( $host, array( 'shongshoy.com', 'www.shongshoy.com' ), true );
			$target_path = $same ? SSI_Redirect_Path::normalize( SSI_Redirect_Path::extract_path( $t ) ) : '';
			if ( 'approved' !== ( $r['review_state'] ?? '' ) || 'exact' !== ( $r['match_type'] ?? '' ) || ! in_array( $status, array( 301, 302, 307, 308 ), true ) ) {
				$reason = 'Not an approved exact HTTP redirect';
			} elseif ( ! $p || '/' === $p || (int) ( $r['path_version'] ?? 0 ) !== 2 || ! preg_match( '~^https?://~i', $t ) || ! $host || is_wp_error( $validated ) ) {
				$reason = 'Legacy path or invalid target';
			} elseif ( preg_match( '~^/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|\.well-known)(?:/|$)~i', $p ) ) {
				$reason = 'Protected operational path';
			} elseif ( $preserve && ( ! $same || strpbrk( $t, '?#' ) ) ) {
				$reason = 'Query preservation differs from local behavior';
			} elseif ( $same && ( ! $target_path || isset( $sources[ $target_path ] ) ) ) {
				$reason = 'Potential chain or loop; resolve locally first';
			} elseif ( preg_match( '/%(?:25|2f|3f|23)/i', $p ) || str_contains( $p, '//' ) ) {
				$reason = 'Ambiguous encoded path or normalization';
			}
			if ( ! $reason && $same ) {
				foreach ( $patterns as $pattern ) {
					if ( SSI_Redirect_Path::matches( $pattern, $target_path ) ) {
						$reason = 'Destination matches a local pattern';
						break;
					}
				}
			}
			if ( $reason ) {
				$skipped[] = array( 'id' => (int) $r['id'], 'source' => $r['source_path'], 'reason' => $reason );
				continue;
			}
			$path = SSI_Redirect_Path::url_path( $p );
			foreach ( array( 'shongshoy.com', 'www.shongshoy.com' ) as $domain ) {
				foreach ( array( $path, $path . '/' ) as $variant ) {
					$key = $domain . $variant; // No scheme: matches HTTP and HTTPS.
					$entry = self::item( array( 'source_url' => $key, 'target_url' => $t, 'status_code' => $status, 'preserve_query_string' => $preserve ), 'SSI #' . (int) $r['id'] );
					if ( isset( $items[ $key ] ) && $items[ $key ] !== $entry ) {
						return self::fail( 'Conflicting normalized source: ' . $key );
					}
					$items[ $key ] = $entry;
					if ( count( $items ) > self::MAX_ITEMS ) {
						return self::fail( 'More than 8,000 edge entries; no write performed.' );
					}
				}
			}
		}
		ksort( $items, SORT_STRING );
		return array( 'items' => $items, 'skipped' => $skipped, 'local_count' => count( $rows ) );
	}
	private static function local() {
		global $wpdb;
		if ( ! in_array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), array( 'shongshoy.com', 'www.shongshoy.com' ), true ) || SSI_DB_VERSION !== SSI_DB::version() ) {
			return self::fail( 'This integration requires the Shongshoy site and current database schema.' );
		}
		$rows = $wpdb->get_results( 'SELECT id,source_path,target_url,status_code,query_mode,match_type,path_version,review_state FROM ' . SSI_DB::table( 'redirects' ) . ' WHERE enabled=1 ORDER BY id LIMIT 8001', ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 8000 ) {
			return self::fail( 'Cannot read the complete bounded local inventory.' );
		}
		return self::compile( $rows );
	}
	private static function digest( array $items ) {
		ksort( $items, SORT_STRING );
		return hash( 'sha256', wp_json_encode( $items, JSON_UNESCAPED_SLASHES ) );
	}
	private static function plan( $c ) {
		$l = self::local();
		if ( is_wp_error( $l ) ) {
			return $l;
		}
		$r = self::remote( $c, $ids );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$l['remote_ids'] = $ids;
		$diff = array( 'add' => 0, 'change' => 0, 'remove' => 0 );
		foreach ( $l['items'] as $k => $v ) {
			if ( ! isset( $r[ $k ] ) ) {
				++$diff['add'];
			} elseif ( $r[ $k ] !== $v ) {
				++$diff['change'];
			}
		}
		$diff['remove'] = count( array_diff_key( $r, $l['items'] ) );
		$l['remote'] = $r;
		$l['diff'] = $diff;
		$l['proof'] = hash( 'sha256', self::identity( $c ) . self::digest( $r ) . self::digest( $l['items'] ) . wp_json_encode( $l['skipped'] ) );
		return $l;
	}
	private static function save_option( $key, $value ) {
		return get_option( $key, null ) === $value || update_option( $key, $value, false );
	}
	private static function state() {
		$s = get_option( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}
	private static function busy( $s ) {
		return in_array( $s['status'] ?? '', array( 'queued', 'validating', 'submitting', 'pending', 'unknown', 'verifying', 'retry', 'conflict' ), true );
	}

	/** Exclusive durable lease; no DB transaction/advisory lock spans worker I/O. */
	private static function leased( callable $fn ) {
		$token = wp_generate_uuid4();
		$acquired = SSI_DB::with_lock( 'cf_lease', static function () use ( $token ) {
			return add_option( self::LEASE, array( 'token' => $token, 'time' => time() ), '', false );
		} );
		if ( true !== $acquired ) {
			return self::fail( 'Another Cloudflare operation is running, or an interrupted lease requires recovery.' );
		}
		try {
			return $fn();
		} finally {
			$l = get_option( self::LEASE, array() );
			if ( ( $l['token'] ?? '' ) === $token ) {
				delete_option( self::LEASE );
			}
		}
	}
	public static function boot_worker() {
		add_action( self::WORK, array( __CLASS__, 'work' ) );
		add_action( self::RECONCILE, array( __CLASS__, 'reconcile' ) );
	}
	public static function stop_worker() {
		wp_clear_scheduled_hook( self::WORK );
		wp_clear_scheduled_hook( self::RECONCILE );
	}
	public static function ensure_worker() {
		if ( defined( 'SSI_CF_AUTO_SYNC' ) && true === SSI_CF_AUTO_SYNC && ! is_wp_error( self::config() ) ) {
			if ( ! wp_next_scheduled( self::RECONCILE ) ) {
				wp_schedule_event( time() + 60, 'hourly', self::RECONCILE );
			}
		} elseif ( wp_next_scheduled( self::RECONCILE ) ) {
			wp_clear_scheduled_hook( self::RECONCILE );
		}
		$s = self::state();
		$lease = get_option( self::LEASE, array() );
		if ( ! empty( $lease['time'] ) && (int) $lease['time'] < time() - 1800 ) { return; }
		if ( in_array( $s['status'] ?? '', array( 'queued', 'validating', 'pending', 'verifying', 'retry' ), true ) && ! wp_next_scheduled( self::WORK ) ) {
			wp_schedule_single_event( max( time() + 10, (int) ( $s['next_at'] ?? 0 ) ), self::WORK );
		}
	}
	private static function save_state( array $s ) {
		if ( ! self::save_option( self::STATE, $s ) ) {
			return self::fail( 'Could not persist job state. Inspect the remote operation before resuming.' );
		}
		self::ensure_worker();
		return true;
	}
	private static function retry( array $s, $message ) {
		$s['attempts'] = (int) ( $s['attempts'] ?? 0 ) + 1;
		$s['message'] = $message;
		if ( $s['attempts'] >= 6 ) {
			$s['status'] = 'conflict';
		} else {
			$s['resume'] = 'retry' === $s['status'] ? $s['resume'] : $s['status'];
			$s['status'] = 'retry';
			$s['next_at'] = time() + min( 900, 30 * ( 2 ** ( $s['attempts'] - 1 ) ) );
		}
		return self::save_state( $s );
	}
	private static function conflict( array $s, $message ) {
		$s['status'] = 'conflict';
		$s['message'] = $message;
		return self::save_state( $s );
	}
	public static function delta( array $remote, array $desired, array $ids ) {
		$remove = $add = array();
		foreach ( $remote as $key => $entry ) {
			if ( ! isset( $desired[ $key ] ) || $desired[ $key ] !== $entry ) {
				if ( ! isset( $ids[ $key ] ) ) {
					return self::fail( 'Remote ID missing from change plan.' );
				}
				$remove[ $key ] = array( 'id' => $ids[ $key ] );
			}
		}
		foreach ( $desired as $key => $entry ) {
			if ( ! isset( $remote[ $key ] ) || $remote[ $key ] !== $entry ) {
				$add[ $key ] = $entry;
			}
		}
		return array( 'remove' => $remove, 'add' => $add );
	}
	private static function backup() {
		$b = get_option( self::BACKUP, array() );
		return is_string( $b ) && preg_match( '/^ssi_cf_snapshot_[a-f0-9]{32}$/D', $b ) ? get_option( $b, array() ) : $b;
	}
	private static function snapshot( $c, array $before, array $desired ) {
		$backup = array( 'identity' => self::identity( $c ), 'items' => $before, 'after' => self::digest( $desired ), 'created' => time() );
		if ( strlen( wp_json_encode( $backup ) ) > self::MAX_BYTES ) {
			return self::fail( 'Snapshot exceeds safe storage budget.' );
		}
		$index = get_option( self::HISTORY, array() );
		$index = is_array( $index ) ? $index : array();
		$key = 'ssi_cf_snapshot_' . str_replace( '-', '', wp_generate_uuid4() );
		if ( ! add_option( $key, $backup, '', false ) ) {
			return self::fail( 'Could not store versioned snapshot.' );
		}
		$next = array( $key );
		$bytes = strlen( wp_json_encode( $backup ) );
		foreach ( array_slice( $index, 0, 9 ) as $old ) {
			if ( ! is_string( $old ) || ! preg_match( '/^ssi_cf_snapshot_[a-f0-9]{32}$/D', $old ) ) {
				continue;
			}
			$v = get_option( $old, array() );
			$bytes += strlen( wp_json_encode( $v ) );
			if ( $bytes > self::MAX_HISTORY_BYTES ) {
				break;
			}
			$next[] = $old;
		}
		if ( ! self::save_option( self::HISTORY, $next ) || ! self::save_option( self::BACKUP, $key ) ) {
			return self::fail( 'Could not index pre-write backup.' );
		}
		foreach ( array_diff( $index, $next ) as $old ) {
			if ( is_string( $old ) && preg_match( '/^ssi_cf_snapshot_[a-f0-9]{32}$/D', $old ) ) {
				delete_option( $old );
			}
		}
		return $key;
	}
	private static function submit( $c, $before, $desired, $kind, $ids ) {
		if ( self::digest( $before ) === self::digest( $desired ) ) {
			return 'No changes needed. Remote inventory matches.';
		}
		if ( ! SSI_Settings::get( 'redirects_enabled' ) ) {
			return self::fail( 'Enable the local redirect fallback before a Cloudflare list mutation.' );
		}
		$d = self::delta( $before, $desired, $ids );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$targets = array();
		foreach ( $d['add'] as $entry ) {
			$targets[ $entry['redirect']['target_url'] ] = true;
		}
		$s = array(
			'identity' => self::identity( $c ), 'job_id' => wp_generate_uuid4(), 'status' => 'queued',
			'kind' => $kind, 'started' => time(), 'next_at' => time() + 10,
			'expected' => self::digest( $desired ), 'current' => self::digest( $before ),
			'remove' => $d['remove'], 'add' => $d['add'],
			'validate' => array_keys( $targets ), 'operation' => '', 'attempts' => 0,
			'batch' => array(), 'message' => 'Waiting for background validation.',
		);
		if ( strlen( wp_json_encode( $s ) ) > self::MAX_BYTES ) {
			return self::fail( 'Job exceeds the safe 4 MB storage budget. No remote write performed.' );
		}
		$backup = self::snapshot( $c, $before, $desired );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}
		$s['backup_key'] = $backup;
		$ok = self::save_state( $s );
		return is_wp_error( $ok ) ? $ok : 'Change plan queued. Background worker validates destinations, submits batches and verifies readback.';
	}
	public static function work() {
		$c = self::config();
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$result = self::leased( static function () use ( $c ) {
			return self::step( $c );
		} );
		self::ensure_worker();
		return $result;
	}
	private static function step( $c ) {
		$s = self::state();
		if ( ( $s['identity'] ?? '' ) !== self::identity( $c ) || ! self::busy( $s ) ) {
			return self::fail( 'No active job for this list.' );
		}
		if ( empty( $s['job_id'] ) ) { return self::fail( 'Legacy unfinished job: use recovery instructions before proceeding.' ); }
		if ( 'unknown' === $s['status'] || 'submitting' === $s['status'] || 'conflict' === $s['status'] ) {
			return self::fail( 'Job paused. Review the remote list and recovery instructions; no blind retry.' );
		}
		if ( time() < (int) ( $s['next_at'] ?? 0 ) ) {
			return 'Waiting for the next scheduled attempt.';
		}
		if ( 'retry' === $s['status'] ) {
			$s['status'] = $s['resume'];
		}
		if ( 'pending' === $s['status'] ) {
			$r = self::request( $c, 'GET', '/bulk_operations/' . $s['operation'] );
			if ( is_wp_error( $r ) ) {
				return self::retry( $s, 'Could not read Cloudflare operation status.' );
			}
			$status = $r['result']['status'] ?? '';
			if ( 'failed' === $status ) {
				return self::conflict( $s, 'Cloudflare operation failed. Review the actual list before resuming.' );
			}
			if ( 'completed' !== $status ) {
				if ( time() - (int) ( $s['batch_started'] ?? time() ) > 1800 ) {
					return self::conflict( $s, 'Cloudflare operation is still pending after 30 minutes.' );
				}
				$s['next_at'] = time() + 30;
				return self::save_state( $s );
			}
			$s['status'] = 'verifying';
			$s['attempts'] = 0;
			$s['next_at'] = time() + 10;
			return self::save_state( $s );
		}
		if ( 'verifying' === $s['status'] ) {
			$r = self::scan_remote( $c, $s, 'verify' );
			if ( null === $r ) { $s['next_at'] = time() + 10; return self::save_state( $s ); }
			if ( is_wp_error( $r ) ) {
				return self::retry( $s, 'Could not read back the completed batch.' );
			}
			if ( ! hash_equals( $s['batch_expected'], self::digest( $r ) ) ) {
				return self::retry( $s, 'Remote batch readback differs from expected inventory.' );
			}
			$kind = $s['batch_kind'];
			foreach ( $s['batch'] as $key ) {
				unset( $s[ $kind ][ $key ] );
			}
			$s['current'] = $s['batch_expected'];
			$s['batch'] = array();
			$s['operation'] = '';
			$s['status'] = 'queued';
			$s['attempts'] = 0;
			$s['next_at'] = time() + 10;
			$s['message'] = 'Batch readback verified.';
			return self::save_state( $s );
		}
		if ( ! SSI_Settings::get( 'redirects_enabled' ) ) {
			return self::conflict( $s, 'Local fallback is disabled; refusing further writes.' );
		}
		if ( ! empty( $s['validate'] ) ) {
			$t = $s['validate'][0];
			$v = SSI_Redirects::verify_target( $t, microtime( true ) + 9 );
			if ( is_wp_error( $v ) ) {
				return self::retry( $s, 'Destination could not be verified as HTTP 200: ' . $t );
			}
			if ( self::percent_case( $v ) !== self::percent_case( $t ) ) {
				return self::conflict( $s, 'Destination redirects to another URL. Correct the local mapping and create a fresh plan.' );
			}
			array_shift( $s['validate'] );
			$s['status'] = 'validating';
			$s['attempts'] = 0;
			$s['next_at'] = time() + 10;
			return self::save_state( $s );
		}
		$r = self::scan_remote( $c, $s, 'before', $ids );
		if ( null === $r ) { $s['next_at'] = time() + 10; return self::save_state( $s ); }
		if ( is_wp_error( $r ) ) {
			return self::retry( $s, 'Could not read the current remote inventory.' );
		}
		if ( 'sync' === $s['kind'] && empty( $s['validate'] ) ) {
			$l = self::local();
			if ( is_wp_error( $l ) || ! hash_equals( $s['expected'], self::digest( $l['items'] ) ) ) {
				return self::conflict( $s, 'Local rules changed since approval; reconcile before further writes.' );
			}
		}
		if ( ! hash_equals( $s['current'], self::digest( $r ) ) ) {
			return self::conflict( $s, 'Remote drift detected before mutation. No further writes.' );
		}
		if ( ! $s['remove'] && ! $s['add'] ) {
			if ( ! hash_equals( $s['expected'], self::digest( $r ) ) ) {
				return self::conflict( $s, 'Final inventory differs from approved plan.' );
			}
			$l = self::local();
			$matches = ! is_wp_error( $l ) && hash_equals( $s['expected'], self::digest( $l['items'] ) );
			self::save_option( self::DIRTY, $matches ? '0' : '1' );
			$s = array( 'identity' => $s['identity'], 'status' => 'verified', 'expected' => $s['expected'], 'kind' => $s['kind'], 'verified_at' => time(), 'backup_key' => $s['backup_key'], 'message' => $matches ? 'Remote inventory verified. Live edge tests still required.' : 'Remote verified, but local changes require a fresh preview.' );
			return self::save_state( $s );
		}
		// Avoid exceeding account/list capacity: delete changed/removed items first.
		$kind = $s['remove'] ? 'remove' : 'add';
		$batch = array_slice( $s[ $kind ], 0, self::BATCH, true );
		$next = $r;
		if ( 'remove' === $kind ) {
			foreach ( $batch as $key => $entry ) {
				if ( ! isset( $ids[ $key ] ) || $ids[ $key ] !== $entry['id'] ) {
					return self::conflict( $s, 'Remote item identity changed. No deletion performed.' );
				}
				unset( $next[ $key ] );
			}
		} else {
			foreach ( $batch as $key => $entry ) {
				if ( isset( $next[ $key ] ) ) {
					return self::conflict( $s, 'Source already exists before addition.' );
				}
				$next[ $key ] = $entry;
			}
		}
		$s['batch_kind'] = $kind;
		$s['batch'] = array_keys( $batch );
		$s['batch_expected'] = self::digest( $next );
		$s['status'] = 'submitting';
		$s['batch_started'] = time();
		$s['next_at'] = 0;
		if ( ! self::save_option( self::STATE, $s ) ) {
			return self::fail( 'Could not persist batch intent.' );
		}
		$body = 'remove' === $kind ? array( 'items' => array_values( $batch ) ) : array_values( $batch );
		$response = self::request( $c, 'remove' === $kind ? 'DELETE' : 'POST', '/' . $c['list'] . '/items', $body );
		$id = is_wp_error( $response ) ? '' : ( $response['result']['operation_id'] ?? '' );
		$s['status'] = is_string( $id ) && preg_match( '/^[a-f0-9]{32}$/iD', $id ) ? 'pending' : 'unknown';
		$s['operation'] = 'pending' === $s['status'] ? $id : '';
		$s['next_at'] = time() + 15;
		$s['message'] = 'pending' === $s['status'] ? 'Batch accepted; waiting for operation status.' : 'Write outcome uncertain. Review Cloudflare; do not retry blindly.';
		return self::save_state( $s );
	}
	private static function percent_case( $url ) {
		return preg_replace_callback( '/%[0-9a-f]{2}/i', static fn( $m ) => strtoupper( $m[0] ), $url );
	}
	public static function mark_dirty() {
		if ( defined( 'SSI_CF_ACCOUNT_ID' ) && defined( 'SSI_CF_REDIRECT_LIST_ID' ) ) {
			self::save_option( self::DIRTY, '1' );
		}
	}
	/** Opt-in reconciliation of local edits; never overwrite remote drift. */
	public static function reconcile() {
		if ( ! defined( 'SSI_CF_AUTO_SYNC' ) || true !== SSI_CF_AUTO_SYNC ) {
			return;
		}
		$c = self::config();
		if ( is_wp_error( $c ) ) {
			return;
		}
		return self::leased( static function () use ( $c ) {
			$s = self::state();
			if ( 'verified' !== ( $s['status'] ?? '' ) || 'sync' !== ( $s['kind'] ?? '' )
				|| ( $s['identity'] ?? '' ) !== self::identity( $c ) || ! SSI_Settings::get( 'redirects_enabled' ) ) {
				return;
			}
			$l = self::local();
			if ( is_wp_error( $l ) ) {
				return $l;
			}
			if ( hash_equals( $s['expected'], self::digest( $l['items'] ) ) ) {
				self::save_option( self::DIRTY, '0' );
				return;
			}
			self::save_option( self::DIRTY, '1' );
			$r = self::remote( $c, $ids );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( ! hash_equals( $s['expected'], self::digest( $r ) ) ) {
				return self::conflict( $s, 'Automatic sync paused: the remote list was edited outside Insights.' );
			}
			// Destructive changes must be explicitly opted in separately.
			$d = self::delta( $r, $l['items'], $ids );
			if ( is_wp_error( $d ) ) {
				return $d;
			}
			if ( $d['remove'] && ( ! defined( 'SSI_CF_AUTO_DELETE' ) || true !== SSI_CF_AUTO_DELETE ) ) {
				return self::fail( 'Changes/removals await a manual preview and approval.' );
			}
			return self::submit( $c, $r, $l['items'], 'sync', $ids );
		} );
	}
	private static function check_activation( $c ) {
		$r = self::request( $c, 'GET', '/phases/http_request_redirect/entrypoint', null, true );
		if ( is_wp_error( $r ) ) {
			return self::fail( 'Cannot read account redirect ruleset. Add Mass URL Redirects Read permission or check manually in Cloudflare.' );
		}
		$rules = $r['result']['rules'] ?? array();
		$matching = array();
		$expression = '(http.host in {"shongshoy.com" "www.shongshoy.com"} and http.request.method in {"GET" "HEAD"} and http.request.full_uri in 
		$s = self::state();
		if ( ( $s['identity'] ?? '' ) !== self::identity( $c ) || ! self::busy( $s ) ) {
			return self::fail( 'No pending operation for this list.' );
		}
		if ( in_array( $s['status'], array( 'unknown', 'submitting' ), true ) ) {
			$r = self::remote( $c );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( ! isset( $s['batch_expected'] ) || ! hash_equals( $s['batch_expected'], self::digest( $r ) ) ) {
				return self::fail( 'Unknown write not proven successful. Inspect Cloudflare and follow recovery instructions.' );
			}
			$s['status'] = 'verifying';
			$s['next_at'] = time() + 10;
			$s['attempts'] = 0;
			$ok = self::save_state( $s );
			return is_wp_error( $ok ) ? $ok : 'Unknown batch matches readback. Verification queued.';
		}
		if ( 'conflict' === $s['status'] ) {
			return self::fail( 'Conflict requires operator review; see recovery instructions.' );
		}
		$r = self::step( $c );
		return is_wp_error( $r ) ? $r : 'Job step checked; refresh the dashboard for progress.';
	}
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Administrator permission required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ssi_cf_redirects' );
		$action = is_string( $_POST['operation'] ?? null ) ? $_POST['operation'] : '';
		$c = self::config();
		if ( 'recover_lease' === $action ) {
			$result = SSI_DB::with_lock( 'cf_lease', static function () {
				$l = get_option( self::LEASE, array() );
				if ( '1' !== ( $_POST['confirm'] ?? '' ) || empty( $l['time'] ) || (int) $l['time'] >= time() - 1800 ) {
					return self::fail( 'Lease is not expired, or recovery was not confirmed.' );
				}
				if ( ! delete_option( self::LEASE ) ) { return self::fail( 'Could not clear expired lease.' ); }
				return 'Expired lease cleared. Inspect job state; do not replay uncertain writes.';
			} );
			self::ensure_worker();
			set_transient( 'ssi_cf_notice_' . get_current_user_id(), array( 'error' => is_wp_error( $result ), 'message' => is_wp_error( $result ) ? $result->get_error_message() : $result ), MINUTE_IN_SECONDS );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}
		if ( ! is_wp_error( $c ) && 'backup' === $action ) {
			$b = self::backup();
			if ( ( $b['identity'] ?? '' ) !== self::identity( $c ) || ! is_array( $b['items'] ?? null ) ) {
				wp_die( 'No backup for the configured list.' );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="ssi-cloudflare-backup.json"' );
			echo wp_json_encode( array_values( $b['items'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			exit;
		}
		if ( ! is_wp_error( $c ) && 'download_preview' === $action ) {
			$old = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
			$p = self::plan( $c );
			if ( is_wp_error( $p ) || ! is_array( $old ) || ! hash_equals( $old['proof'], $p['proof'] ) ) {
				wp_die( 'Preview expired or inventory changed. Generate a new preview.' );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="ssi-cloudflare-preview.json"' );
			echo wp_json_encode( array(
				'add' => array_values( array_diff_key( $p['items'], $p['remote'] ) ),
				'remove' => array_values( array_diff_key( $p['remote'], $p['items'] ) ),
				'change' => array_values( array_filter( $p['items'], static fn( $v, $k ) => isset( $p['remote'][ $k ] ) && $p['remote'][ $k ] !== $v, ARRAY_FILTER_USE_BOTH ) ),
				'desired' => array_values( $p['items'] ),
				'skipped' => $p['skipped'],
			), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			exit;
		}
		$result = is_wp_error( $c ) ? $c : self::leased( static function () use ( $c, $action ) {
			$s = self::state();
			if ( 'activation' === $action ) { return self::check_activation( $c ); }
			if ( 'readiness' === $action ) { return self::readiness( $c ); }
			if ( 'abandon' === $action ) { return self::abandon( $c, $s ); }
			if ( 'check' === $action ) {
				return self::check( $c );
			}
			if ( 'preview' === $action ) {
				$p = self::plan( $c );
				if ( is_wp_error( $p ) ) {
					return $p;
				}
				$preview = array( 'proof' => $p['proof'], 'identity' => self::identity( $c ), 'diff' => $p['diff'], 'skipped' => $p['skipped'], 'local_count' => $p['local_count'], 'count' => count( $p['items'] ), 'sample' => array_slice( array_values( $p['items'] ), 0, 30 ) );
				if ( ! set_transient( 'ssi_cf_preview_' . get_current_user_id(), $preview, 10 * MINUTE_IN_SECONDS ) ) {
					return self::fail( 'Could not store preview.' );
				}
				return 'Preview ready. Review the counts and skipped rules before applying.';
			}
			if ( self::busy( $s ) ) {
				return self::fail( 'A previous operation is unresolved. Check operation first.' );
			}
			if ( '1' !== ( $_POST['confirm'] ?? '' ) ) {
				return self::fail( 'Explicit confirmation required.' );
			}
			if ( 'apply' === $action ) {
				$old = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
				$p = self::plan( $c );
				if ( is_wp_error( $p ) ) {
					return $p;
				}
				if ( ! is_array( $old ) || ! hash_equals( $old['proof'], $p['proof'] ) ) {
					return self::fail( 'Preview expired or inventory changed. Generate a new preview.' );
				}
				delete_transient( 'ssi_cf_preview_' . get_current_user_id() );
				return SSI_Redirects::with_write_lock( static function () use ( $c, $p ) {
					$now = self::local();
					if ( is_wp_error( $now ) || self::digest( $now['items'] ) !== self::digest( $p['items'] ) || $now['skipped'] !== $p['skipped'] ) {
						return self::fail( 'Local inventory changed. Generate a new preview.' );
					}
					return self::submit( $c, $p['remote'], $p['items'], 'sync', $p['remote_ids'] );
				} );
			}
			if ( 'rollback' === $action ) {
				$b = self::backup();
				$r = self::remote( $c, $ids );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				$actual = self::digest( $r );
				$partial = 'abandoned' === ( $s['status'] ?? '' ) && ! empty( $s['backup_key'] ) && $s['backup_key'] === get_option( self::BACKUP )
					&& in_array( $actual, array( $s['current'] ?? '', $s['batch_expected'] ?? '' ), true );
				if ( ( $b['identity'] ?? '' ) !== self::identity( $c ) || ! is_array( $b['items'] ?? null ) || ( ! hash_equals( $b['after'], $actual ) && ! $partial ) ) {
					return self::fail( 'Rollback refused: remote inventory changed or backup is unavailable.' );
				}
				return self::submit( $c, $r, $b['items'], 'rollback', $ids );
			}
			return self::fail( 'Unknown operation.' );
		} );
		set_transient( 'ssi_cf_notice_' . get_current_user_id(), array( 'error' => is_wp_error( $result ), 'message' => is_wp_error( $result ) ? $result->get_error_message() : $result ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}
	private static function button( $action, $label, $confirm = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0">';
		wp_nonce_field( 'ssi_cf_redirects' );
		echo '<input type="hidden" name="action" value="ssi_cf_redirects"><input type="hidden" name="operation" value="' . esc_attr( $action ) . '">';
		if ( $confirm ) {
			echo '<label><input type="checkbox" name="confirm" value="1" required> I reviewed the dedicated list and confirm these changes.</label> ';
		}
		submit_button( $label, $confirm ? 'primary' : 'secondary', 'submit', false );
		echo '</form>';
	}
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c = self::config();
		$s = self::state();
		$n = get_transient( 'ssi_cf_notice_' . get_current_user_id() );
		delete_transient( 'ssi_cf_notice_' . get_current_user_id() );
		echo '<div class="wrap"><h1>Shongshoy Insights — Cloudflare Redirects</h1>';
		echo '<p>Preview-first, incremental background synchronization of approved exact redirects. No API requests are made on ordinary visitor traffic.</p>';
		SSI_CF_GSC_Review::form();
		SSI_CF_Analytics::render();
		if ( is_array( $n ) ) {
			echo '<div class="notice notice-' . ( $n['error'] ? 'error' : 'success' ) . '"><p>' . esc_html( $n['message'] ) . '</p></div>';
		}
		if ( is_wp_error( $c ) ) {
			echo '<p>' . esc_html( $c->get_error_message() ) . '</p></div>';
			return;
		}
		echo '<p>Dedicated list: <code>' . esc_html( self::LIST_NAME ) . '</code>. Last operation: <strong>' . esc_html( $s['status'] ?? 'none' ) . '</strong>. Local engine: <strong>' . ( SSI_Settings::get( 'redirects_enabled' ) ? 'ON' : 'OFF' ) . '</strong>.</p>';
		echo '<p>Keep the origin engine enabled until live edge tests pass. Unsupported rules remain local. Changes in the normal Redirects screen require a fresh preview and sync.</p>';
		echo '<p>Local/edge state: ' . ( SSI_Settings::get( 'redirects_enabled' ) ? 'Origin fallback enabled (Hybrid when edge rule is active)' : 'Origin execution disabled (edge activation must be verified)' ) . '. Automatic sync: ' . ( defined( 'SSI_CF_AUTO_SYNC' ) && true === SSI_CF_AUTO_SYNC ? 'ON (hourly)' : 'OFF' ) . '. Local changes: ' . ( get_option( self::DIRTY, '0' ) === '1' ? 'pending review' : 'no tracked edits' ) . '.</p>';
		self::button( 'activation', 'Check Cloudflare rule activation' );
		self::button( 'readiness', 'Check Cloudflare-only readiness' );
		$lease = get_option( self::LEASE, array() );
		if ( ! empty( $lease['time'] ) && (int) $lease['time'] < time() - 1800 ) {
			echo '<p>Expired worker lease. Confirm no worker or Cloudflare operation is still running before recovery.</p>';
			self::button( 'recover_lease', 'Clear expired local worker lease', true );
		}
		if ( ! empty( $s['message'] ) ) {
			echo '<p>' . esc_html( $s['message'] ) . '</p>';
		}
		if ( self::busy( $s ) ) {
			echo '<p>Remaining destination checks: ' . count( $s['validate'] ?? array() ) . '; additions: ' . count( $s['add'] ?? array() ) . '; removals: ' . count( $s['remove'] ?? array() ) . '.</p>';
		}
		self::button( 'preview', 'Preview and check connection' );
		$p = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
		if ( is_array( $p ) && ( $p['identity'] ?? '' ) === self::identity( $c ) ) {
			echo '<h2>Preview (expires in 10 minutes)</h2><p>Enabled local rules: ' . (int) $p['local_count'] . '; edge entries: ' . (int) $p['count'] . '; add: ' . (int) $p['diff']['add'] . '; change: ' . (int) $p['diff']['change'] . '; remove: ' . (int) $p['diff']['remove'] . '.</p>';
			echo '<h3>Rules retained at origin (' . count( $p['skipped'] ) . ')</h3><ul>';
			foreach ( $p['skipped'] as $row ) {
				echo '<li>#' . (int) $row['id'] . ' ' . esc_html( $row['source'] . ' — ' . $row['reason'] ) . '</li>';
			}
			echo '</ul><h3>First 30 proposed entries</h3><table class="widefat striped"><thead><tr><th>Source</th><th>Target</th><th>Status</th></tr></thead><tbody>';
			foreach ( $p['sample'] as $entry ) {
				$r = $entry['redirect'];
				echo '<tr><td>' . esc_html( $r['source_url'] ) . '</td><td>' . esc_html( $r['target_url'] ) . '</td><td>' . (int) $r['status_code'] . '</td></tr>';
			}
			echo '</tbody></table>';
			self::button( 'download_preview', 'Download full preview / diff JSON' );
			if ( ! self::busy( $s ) && ( $p['count'] || $p['diff']['remove'] ) ) {
				self::button( 'apply', 'Queue approved changes', true );
			}
		}
		if ( self::busy( $s ) ) {
			self::button( 'check', 'Check operation / verify readback' );
			if ( in_array( $s['status'] ?? '', array( 'unknown', 'submitting', 'conflict' ), true ) ) {
				echo '<p>Only abandon after confirming in Cloudflare that no operation is still running.</p>';
				self::button( 'abandon', 'Abandon paused local job (no remote write)', true );
			}
		}
		self::button( 'backup', 'Download last pre-write JSON backup' );
		if ( ! self::busy( $s ) ) {
			self::button( 'rollback', 'Restore previous snapshot (including empty)', true );
		}
		echo '<p>Activation of the Bulk Redirect Rule, edge HTTP testing and emergency disable remain explicit Cloudflare dashboard actions. See <code>docs/cloudflare-setup.txt</code>.</p></div>';
	}
}
 . self::LIST_NAME . ')';
		foreach ( $rules as $rule ) {
			$from = $rule['action_parameters']['from_list'] ?? array();
			if ( self::LIST_NAME !== ( $from['name'] ?? '' ) || 'redirect' !== ( $rule['action'] ?? '' ) || true !== ( $rule['enabled'] ?? true ) ) {
				continue;
			}
			$matching[] = $rule;
		}
		if ( 1 !== count( $matching ) ) {
			return self::fail( 'Expected exactly one enabled Bulk Redirect Rule for the dedicated list.' );
		}
		$rule = $matching[0];
		$clean = static fn( $v ) => preg_replace( '/[\s()]+/', '', $v );
		if ( 'http.request.full_uri' !== ( $rule['action_parameters']['from_list']['key'] ?? '' ) || $clean( $expression ) !== $clean( $rule['expression'] ?? '' ) ) {
			return self::fail( 'Managed rule expression or key differs from the documented safe configuration.' );
		}
		return 'An enabled matching Bulk Redirect Rule was found. Other rules may still take precedence; test actual edge responses.';
	}
	private static function readiness( $c ) {
		$s = self::state();
		if ( self::busy( $s ) ) {
			return self::fail( 'A job is unresolved; cutover is not ready.' );
		}
		$p = self::plan( $c );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( ! $p['items'] ) {
			return self::fail( 'No eligible edge entries.' );
		}
		if ( array_sum( $p['diff'] ) || $p['skipped'] ) {
			return self::fail( 'Cloudflare-only is not ready: inventory differs or local-only rules remain. Keep Hybrid fallback on.' );
		}
		$active = self::check_activation( $c );
		if ( is_wp_error( $active ) ) {
			return $active;
		}
		return 'Inventory and configured activation match. Before manually disabling local execution, verify all relevant HTTP variants and final destinations. No settings have changed.';
	}
	private static function abandon( $c, array $s ) {
		if ( ! self::busy( $s ) || ( $s['identity'] ?? '' ) !== self::identity( $c ) || '1' !== ( $_POST['confirm'] ?? '' ) ) {
			return self::fail( 'Confirm the paused job recovery first.' );
		}
		if ( ! empty( $s['operation'] ) ) {
			$r = self::request( $c, 'GET', '/bulk_operations/' . $s['operation'] );
			if ( is_wp_error( $r ) || ! in_array( $r['result']['status'] ?? '', array( 'completed', 'failed' ), true ) ) {
				return self::fail( 'A Cloudflare operation may still be running. Do not discard the job.' );
			}
		}
		$s['status'] = 'abandoned';
		$s['message'] = 'Local job abandoned by administrator. Remote items were not changed. Review preview or restore a matching snapshot.';
		unset( $s['validate'], $s['add'], $s['remove'] );
		delete_option( self::SCAN );
		self::save_option( self::DIRTY, '1' );
		return self::save_state( $s );
	}
	private static function check( $c ) {
		$s = self::state();
		if ( ( $s['identity'] ?? '' ) !== self::identity( $c ) || ! self::busy( $s ) ) {
			return self::fail( 'No pending operation for this list.' );
		}
		if ( in_array( $s['status'], array( 'unknown', 'submitting' ), true ) ) {
			$r = self::remote( $c );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( ! isset( $s['batch_expected'] ) || ! hash_equals( $s['batch_expected'], self::digest( $r ) ) ) {
				return self::fail( 'Unknown write not proven successful. Inspect Cloudflare and follow recovery instructions.' );
			}
			$s['status'] = 'verifying';
			$s['next_at'] = time() + 10;
			$s['attempts'] = 0;
			$ok = self::save_state( $s );
			return is_wp_error( $ok ) ? $ok : 'Unknown batch matches readback. Verification queued.';
		}
		if ( 'conflict' === $s['status'] ) {
			return self::fail( 'Conflict requires operator review; see recovery instructions.' );
		}
		$r = self::step( $c );
		return is_wp_error( $r ) ? $r : 'Job step checked; refresh the dashboard for progress.';
	}
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Administrator permission required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ssi_cf_redirects' );
		$action = is_string( $_POST['operation'] ?? null ) ? $_POST['operation'] : '';
		$c = self::config();
		if ( ! is_wp_error( $c ) && 'backup' === $action ) {
			$b = self::backup();
			if ( ( $b['identity'] ?? '' ) !== self::identity( $c ) || ! is_array( $b['items'] ?? null ) ) {
				wp_die( 'No backup for the configured list.' );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="ssi-cloudflare-backup.json"' );
			echo wp_json_encode( array_values( $b['items'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			exit;
		}
		if ( ! is_wp_error( $c ) && 'download_preview' === $action ) {
			$old = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
			$p = self::plan( $c );
			if ( is_wp_error( $p ) || ! is_array( $old ) || ! hash_equals( $old['proof'], $p['proof'] ) ) {
				wp_die( 'Preview expired or inventory changed. Generate a new preview.' );
			}
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="ssi-cloudflare-preview.json"' );
			echo wp_json_encode( array(
				'add' => array_values( array_diff_key( $p['items'], $p['remote'] ) ),
				'remove' => array_values( array_diff_key( $p['remote'], $p['items'] ) ),
				'change' => array_values( array_filter( $p['items'], static fn( $v, $k ) => isset( $p['remote'][ $k ] ) && $p['remote'][ $k ] !== $v, ARRAY_FILTER_USE_BOTH ) ),
				'desired' => array_values( $p['items'] ),
				'skipped' => $p['skipped'],
			), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			exit;
		}
		$result = is_wp_error( $c ) ? $c : self::leased( static function () use ( $c, $action ) {
			$s = self::state();
			if ( 'check' === $action ) {
				return self::check( $c );
			}
			if ( 'preview' === $action ) {
				$p = self::plan( $c );
				if ( is_wp_error( $p ) ) {
					return $p;
				}
				$preview = array( 'proof' => $p['proof'], 'identity' => self::identity( $c ), 'diff' => $p['diff'], 'skipped' => $p['skipped'], 'local_count' => $p['local_count'], 'count' => count( $p['items'] ), 'sample' => array_slice( array_values( $p['items'] ), 0, 30 ) );
				if ( ! set_transient( 'ssi_cf_preview_' . get_current_user_id(), $preview, 10 * MINUTE_IN_SECONDS ) ) {
					return self::fail( 'Could not store preview.' );
				}
				return 'Preview ready. Review the counts and skipped rules before applying.';
			}
			if ( self::busy( $s ) ) {
				return self::fail( 'A previous operation is unresolved. Check operation first.' );
			}
			if ( '1' !== ( $_POST['confirm'] ?? '' ) ) {
				return self::fail( 'Explicit confirmation required.' );
			}
			if ( 'apply' === $action ) {
				$old = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
				$p = self::plan( $c );
				if ( is_wp_error( $p ) ) {
					return $p;
				}
				if ( ! is_array( $old ) || ! hash_equals( $old['proof'], $p['proof'] ) ) {
					return self::fail( 'Preview expired or inventory changed. Generate a new preview.' );
				}
				delete_transient( 'ssi_cf_preview_' . get_current_user_id() );
				return SSI_Redirects::with_write_lock( static function () use ( $c, $p ) {
					$now = self::local();
					if ( is_wp_error( $now ) || self::digest( $now['items'] ) !== self::digest( $p['items'] ) || $now['skipped'] !== $p['skipped'] ) {
						return self::fail( 'Local inventory changed. Generate a new preview.' );
					}
					return self::submit( $c, $p['remote'], $p['items'], 'sync', $p['remote_ids'] );
				} );
			}
			if ( 'rollback' === $action ) {
				$b = self::backup();
				$r = self::remote( $c, $ids );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				if ( ( $b['identity'] ?? '' ) !== self::identity( $c ) || ! is_array( $b['items'] ?? null ) || ! hash_equals( $b['after'], self::digest( $r ) ) ) {
					return self::fail( 'Rollback refused: remote inventory changed or backup is unavailable.' );
				}
				return self::submit( $c, $r, $b['items'], 'rollback', $ids );
			}
			return self::fail( 'Unknown operation.' );
		} );
		set_transient( 'ssi_cf_notice_' . get_current_user_id(), array( 'error' => is_wp_error( $result ), 'message' => is_wp_error( $result ) ? $result->get_error_message() : $result ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}
	private static function button( $action, $label, $confirm = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:12px 0">';
		wp_nonce_field( 'ssi_cf_redirects' );
		echo '<input type="hidden" name="action" value="ssi_cf_redirects"><input type="hidden" name="operation" value="' . esc_attr( $action ) . '">';
		if ( $confirm ) {
			echo '<label><input type="checkbox" name="confirm" value="1" required> I reviewed the dedicated list and confirm these changes.</label> ';
		}
		submit_button( $label, $confirm ? 'primary' : 'secondary', 'submit', false );
		echo '</form>';
	}
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c = self::config();
		$s = self::state();
		$n = get_transient( 'ssi_cf_notice_' . get_current_user_id() );
		delete_transient( 'ssi_cf_notice_' . get_current_user_id() );
		echo '<div class="wrap"><h1>Shongshoy Insights — Cloudflare Redirects</h1>';
		echo '<p>Preview-first, incremental background synchronization of approved exact redirects. No API requests are made on ordinary visitor traffic.</p>';
		SSI_CF_GSC_Review::form();
		if ( is_array( $n ) ) {
			echo '<div class="notice notice-' . ( $n['error'] ? 'error' : 'success' ) . '"><p>' . esc_html( $n['message'] ) . '</p></div>';
		}
		if ( is_wp_error( $c ) ) {
			echo '<p>' . esc_html( $c->get_error_message() ) . '</p></div>';
			return;
		}
		echo '<p>Dedicated list: <code>' . esc_html( self::LIST_NAME ) . '</code>. Last operation: <strong>' . esc_html( $s['status'] ?? 'none' ) . '</strong>. Local engine: <strong>' . ( SSI_Settings::get( 'redirects_enabled' ) ? 'ON' : 'OFF' ) . '</strong>.</p>';
		echo '<p>Keep the origin engine enabled until live edge tests pass. Unsupported rules remain local. Changes in the normal Redirects screen require a fresh preview and sync.</p>';
		if ( ! empty( $s['message'] ) ) {
			echo '<p>' . esc_html( $s['message'] ) . '</p>';
		}
		if ( self::busy( $s ) ) {
			echo '<p>Remaining destination checks: ' . count( $s['validate'] ?? array() ) . '; additions: ' . count( $s['add'] ?? array() ) . '; removals: ' . count( $s['remove'] ?? array() ) . '.</p>';
		}
		self::button( 'preview', 'Preview and check connection' );
		$p = get_transient( 'ssi_cf_preview_' . get_current_user_id() );
		if ( is_array( $p ) && ( $p['identity'] ?? '' ) === self::identity( $c ) ) {
			echo '<h2>Preview (expires in 10 minutes)</h2><p>Enabled local rules: ' . (int) $p['local_count'] . '; edge entries: ' . (int) $p['count'] . '; add: ' . (int) $p['diff']['add'] . '; change: ' . (int) $p['diff']['change'] . '; remove: ' . (int) $p['diff']['remove'] . '.</p>';
			echo '<h3>Rules retained at origin (' . count( $p['skipped'] ) . ')</h3><ul>';
			foreach ( $p['skipped'] as $row ) {
				echo '<li>#' . (int) $row['id'] . ' ' . esc_html( $row['source'] . ' — ' . $row['reason'] ) . '</li>';
			}
			echo '</ul><h3>First 30 proposed entries</h3><table class="widefat striped"><thead><tr><th>Source</th><th>Target</th><th>Status</th></tr></thead><tbody>';
			foreach ( $p['sample'] as $entry ) {
				$r = $entry['redirect'];
				echo '<tr><td>' . esc_html( $r['source_url'] ) . '</td><td>' . esc_html( $r['target_url'] ) . '</td><td>' . (int) $r['status_code'] . '</td></tr>';
			}
			echo '</tbody></table>';
			self::button( 'download_preview', 'Download full preview / diff JSON' );
			if ( ! self::busy( $s ) && ( $p['count'] || $p['diff']['remove'] ) ) {
				self::button( 'apply', 'Queue approved changes', true );
			}
		}
		if ( self::busy( $s ) ) {
			self::button( 'check', 'Check operation / verify readback' );
		}
		self::button( 'backup', 'Download last pre-write JSON backup' );
		if ( ! self::busy( $s ) ) {
			self::button( 'rollback', 'Restore previous snapshot (including empty)', true );
		}
		echo '<p>Activation of the Bulk Redirect Rule, edge HTTP testing and emergency disable remain explicit Cloudflare dashboard actions. See <code>docs/cloudflare-setup.txt</code>.</p></div>';
	}
}
