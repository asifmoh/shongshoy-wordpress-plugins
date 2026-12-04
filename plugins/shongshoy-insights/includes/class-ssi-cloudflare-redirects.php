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
	const MAX_ITEMS = 2000;
	const MAX_BYTES = 4000000;
	const PAGE = 'shongshoy-insights-cloudflare';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_ssi_cf_redirects', array( __CLASS__, 'handle' ) );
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
	private static function request( $c, $method, $path, $body = null ) {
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
		$response = wp_safe_remote_request( 'https://api.cloudflare.com/client/v4/accounts/' . $c['account'] . '/rules/lists' . $path, $args );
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
			'source_url' => (string) $r['source_url'],
			'target_url' => (string) $r['target_url'],
			'status_code' => (int) ( $r['status_code'] ?? 301 ),
			'preserve_query_string' => (bool) ( $r['preserve_query_string'] ?? false ),
			'include_subdomains' => (bool) ( $r['include_subdomains'] ?? false ),
			'subpath_matching' => (bool) ( $r['subpath_matching'] ?? false ),
			'preserve_path_suffix' => ! empty( $r['subpath_matching'] ) && (bool) ( $r['preserve_path_suffix'] ?? true ),
		), 'comment' => (string) $comment );
	}
	private static function remote( $c ) {
		$m = self::checked_list( $c );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$items = array();
		$cursor = '';
		for ( $page = 0; $page < 5; ++$page ) {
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
				$key = $v['source_url'];
				$host = wp_parse_url( 'https://' . preg_replace( '~^https?://~i', '', $key ), PHP_URL_HOST );
				if ( ! in_array( strtolower( (string) $host ), array( 'shongshoy.com', 'www.shongshoy.com' ), true ) || isset( $items[ $key ] ) ) {
					return self::fail( 'Foreign or duplicate source in dedicated list. Review it in Cloudflare.' );
				}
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
						return self::fail( 'More than 2,000 edge entries; no write performed.' );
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
		$rows = $wpdb->get_results( 'SELECT id,source_path,target_url,status_code,query_mode,match_type,path_version,review_state FROM ' . SSI_DB::table( 'redirects' ) . ' WHERE enabled=1 ORDER BY id LIMIT 2001', ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 2000 ) {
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
		$r = self::remote( $c );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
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
		return in_array( $s['status'] ?? '', array( 'submitting', 'pending', 'unknown' ), true );
	}
	private static function submit( $c, $before, $desired, $kind ) {
		// Record a recoverable snapshot before the mutation; never retry uncertain PUTs.
		if ( self::digest( $before ) === self::digest( $desired ) ) {
			return 'No changes needed. Remote inventory matches.';
		}
		if ( ! $desired ) {
			return self::fail( 'Empty replacement refused. Remove or disable the list manually in Cloudflare if intended.' );
		}
		$backup = array( 'identity' => self::identity( $c ), 'items' => $before, 'after' => self::digest( $desired ), 'created' => time() );
		if ( strlen( wp_json_encode( $backup ) ) > self::MAX_BYTES || strlen( wp_json_encode( array_values( $desired ) ) ) > self::MAX_BYTES ) {
			return self::fail( 'Snapshot exceeds safe storage or API size.' );
		}
		if ( ! self::save_option( self::BACKUP, $backup ) ) {
			return self::fail( 'Could not save the pre-write backup.' );
		}
		$s = array( 'identity' => self::identity( $c ), 'status' => 'submitting', 'expected' => self::digest( $desired ), 'kind' => $kind, 'started' => time() );
		if ( ! self::save_option( self::STATE, $s ) ) {
			return self::fail( 'Could not save the operation state.' );
		}
		$r = self::request( $c, 'PUT', '/' . $c['list'] . '/items', array_values( $desired ) );
		$id = is_wp_error( $r ) ? '' : ( $r['result']['operation_id'] ?? '' );
		$s['status'] = is_string( $id ) && preg_match( '/^[a-f0-9]{32}$/iD', $id ) ? 'pending' : 'unknown';
		$s['operation'] = 'pending' === $s['status'] ? $id : '';
		if ( ! self::save_option( self::STATE, $s ) || 'unknown' === $s['status'] ) {
			return self::fail( 'Write outcome uncertain. Use Check operation and inspect Cloudflare; never resend blindly.' );
		}
		return 'Cloudflare accepted the asynchronous operation. Click Check operation before switching off local redirects.';
	}
	private static function check( $c ) {
		$s = self::state();
		if ( ( $s['identity'] ?? '' ) !== self::identity( $c ) || ! self::busy( $s ) ) {
			return self::fail( 'No pending operation for this list.' );
		}
		if ( ! empty( $s['operation'] ) ) {
			$r = self::request( $c, 'GET', '/bulk_operations/' . $s['operation'] );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$status = $r['result']['status'] ?? '';
			if ( 'failed' === $status ) {
				$s['status'] = 'failed';
				self::save_option( self::STATE, $s );
				return self::fail( 'Cloudflare reports failure. Preview again after reviewing the remote list.' );
			}
			if ( 'completed' !== $status ) {
				return 'Cloudflare operation is not completed. Check again manually.';
			}
		}
		$r = self::remote( $c );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( ! hash_equals( $s['expected'], self::digest( $r ) ) ) {
			return self::fail( 'Remote inventory does not yet match the submitted snapshot. Do not disable local redirects or repeat the write.' );
		}
		$s['status'] = 'verified';
		$s['verified_at'] = time();
		if ( ! self::save_option( self::STATE, $s ) ) {
			return self::fail( 'Readback matched but verification state could not be saved.' );
		}
		return 'Remote inventory verified. Test actual HTTP redirects and review skipped rules before any cutover.';
	}
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Administrator permission required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ssi_cf_redirects' );
		$action = is_string( $_POST['operation'] ?? null ) ? $_POST['operation'] : '';
		$c = self::config();
		if ( ! is_wp_error( $c ) && 'backup' === $action ) {
			$b = get_option( self::BACKUP, array() );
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
		$result = is_wp_error( $c ) ? $c : SSI_DB::with_lock( 'cf_redirects', static function () use ( $c, $action ) {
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
					return self::submit( $c, $p['remote'], $p['items'], 'sync' );
				} );
			}
			if ( 'rollback' === $action ) {
				$b = get_option( self::BACKUP, array() );
				$r = self::remote( $c );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
				if ( ( $b['identity'] ?? '' ) !== self::identity( $c ) || ! is_array( $b['items'] ?? null ) || ! hash_equals( $b['after'], self::digest( $r ) ) ) {
					return self::fail( 'Rollback refused: remote inventory changed or backup is unavailable.' );
				}
				return self::submit( $c, $r, $b['items'], 'rollback' );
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
			echo '<label><input type="checkbox" name="confirm" value="1" required> I reviewed the dedicated list and confirm this replacement.</label> ';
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
		echo '<p>Manual, preview-first synchronization of approved exact redirects. No API requests are made on ordinary visitor traffic.</p>';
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
			if ( ! self::busy( $s ) && $p['count'] ) {
				self::button( 'apply', 'Apply preview to dedicated list', true );
			}
		}
		if ( self::busy( $s ) ) {
			self::button( 'check', 'Check operation / verify readback' );
		}
		self::button( 'backup', 'Download last pre-write JSON backup' );
		if ( ! self::busy( $s ) ) {
			self::button( 'rollback', 'Restore previous non-empty snapshot', true );
		}
		echo '<p>Activation of the Bulk Redirect Rule, edge HTTP testing and emergency disable remain explicit Cloudflare dashboard actions. See <code>docs/cloudflare-setup.txt</code>.</p></div>';
	}
}
