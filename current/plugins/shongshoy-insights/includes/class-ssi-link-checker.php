<?php
/**
 * Incremental, SSRF-aware link discovery and checking.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Link_Checker {
	public static function run( $deadline = 0, $discover = true ) {
		$deadline   = $deadline ?: microtime( true ) + 15;
		$discovered = $discover ? self::discover_batch( min( $deadline - 5, microtime( true ) + 8 ) ) : array( 'state' => 'complete', 'posts' => 0, 'links' => 0 );
		$checked    = self::check_due_links( $deadline );
		$states     = array( $discovered['state'], $checked['state'] );
		$state      = in_array( 'error', $states, true ) ? 'error' : ( in_array( 'partial', $states, true ) ? 'partial' : ( in_array( 'deferred', $states, true ) ? ( 2 === count( array_filter( $states, static fn( $item ) => 'deferred' === $item ) ) ? 'deferred' : 'partial' ) : 'complete' ) );
		return array( 'state' => $state, 'posts_scanned' => $discovered['posts'], 'links_discovered' => $discovered['links'], 'links_checked' => $checked['checked'], 'discovery_state' => $discovered['state'], 'check_state' => $checked['state'] );
	}

	public static function discover_batch( $deadline ) {
		global $wpdb;
		if ( ! SSI_Link_Scan::discard_unpublished() ) { return array( 'state' => 'error', 'posts' => 0, 'links' => 0 ); }
		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );
		$post_types = array_values( array_map( 'sanitize_key', $post_types ) );
		if ( empty( $post_types ) ) {
			return array( 'state' => 'complete', 'posts' => 0, 'links' => 0 );
		}

		$cursor       = absint( get_option( 'ssi_link_scan_cursor', 0 ) );
		$stage = SSI_Link_Scan::stage();
		if ( $stage ) { $cursor = min( $cursor, max( 0, (int) $stage['post_id'] - 1 ) ); }
		$limit        = min( 50, max( 1, absint( SSI_Settings::get( 'link_posts_per_run', 25 ) ) ) );
		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$args         = array_merge( $post_types, array( $cursor, $limit ) );
		$sql          = "SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN ({$placeholders}) AND ID > %d ORDER BY ID ASC LIMIT %d";
		$post_ids     = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
		if ( $wpdb->last_error || ! is_array( $post_ids ) ) { return array( 'state' => 'error', 'posts' => 0, 'links' => 0 ); }
		if ( empty( $post_ids ) ) {
			update_option( 'ssi_link_scan_cursor', 0, false );
			update_option( 'ssi_link_inventory_complete_at', current_time( 'mysql' ), false );
			return array( 'state' => 'complete', 'posts' => 0, 'links' => 0 );
		}

		$link_count = 0;
		$processed  = array();
		foreach ( $post_ids as $post_id ) {
			if ( microtime( true ) > $deadline - 3 ) {
				break;
			}
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				$processed[] = absint( $post_id );
				continue;
			}
			$result = SSI_Link_Scan::process( $post, $deadline );
			if ( is_wp_error( $result ) ) {
				if ( $processed ) { update_option( 'ssi_link_scan_cursor', max( $processed ), false ); }
				return array( 'state' => 'ssi_budget' === $result->get_error_code() ? 'partial' : 'error', 'posts' => count( $processed ), 'links' => $link_count );
			}
			if ( 'partial' === $result['state'] ) { SSI_Link_Scan::ensure_schedule(); break; }
			$link_count += $result['links'];
			$processed[] = absint( $post_id );
		}

		if ( $processed ) {
			update_option( 'ssi_link_scan_cursor', max( $processed ), false );
		}
		$state = count( $processed ) < count( $post_ids ) ? ( $processed ? 'partial' : 'deferred' ) : ( count( $post_ids ) < $limit ? 'complete' : 'partial' );
		if ( 'complete' === $state ) {
			update_option( 'ssi_link_scan_cursor', 0, false );
			update_option( 'ssi_link_inventory_complete_at', current_time( 'mysql' ), false );
		}
		return array( 'state' => $state, 'posts' => count( $processed ), 'links' => $link_count );
	}

	public static function write_scan_batch( $post_id, array $links, $deadline ) {
		return self::write_post_links( $post_id, $links, $deadline, false );
	}

	public static function prune_scan_batch( $post_id, array $hashes, $deadline ) {
		global $wpdb;
		$table = SSI_DB::table( 'links' );
		$where = $wpdb->prepare( 'source_post_id=%d', $post_id );
		if ( $hashes ) { $where .= $wpdb->prepare( ' AND target_hash NOT IN (' . implode( ',', array_fill( 0, count( $hashes ), '%s' ) ) . ')', $hashes ); }
		$ids = $wpdb->get_col( "SELECT id FROM {$table} WHERE {$where} ORDER BY id LIMIT 100" );
		if ( $wpdb->last_error || ! is_array( $ids ) || ! self::resolve_removed_relations( $ids, $deadline ) ) { return false; }
		if ( $ids && false === $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ) ) { return false; }
		return count( $ids );
	}

	public static function normalize_link_url( $href, $base_url ) {
		return self::absolute_url( $href, $base_url );
	}

	public static function refresh_post_links( $post_id, $deadline = 0 ) {
		$deadline = $deadline ?: microtime( true ) + 10;
		$post = get_post( absint( $post_id ) );
		if ( ! $post instanceof WP_Post || '' !== $post->post_password || 'publish' !== $post->post_status ) {
			return false;
		}
		$links = self::extract_links( $post->post_content, get_permalink( $post ), $deadline );
		if ( null === $links ) { return new WP_Error( 'ssi_budget', 'Link discovery reached its time budget.' ); }
		return self::replace_post_links( $post->ID, $links, $deadline );
	}

	public static function queue_url_for_check( $url ) {
		global $wpdb;

		$url  = self::normalize_link_url( $url, home_url( '/' ) );
		$hash = $url ? SSI_Utils::hash( $url ) : '';
		if ( ! $hash ) {
			return false;
		}
		$now = current_time( 'mysql' );
		$engine = SSI_DB::require_transactions( array( 'targets', 'links' ) );
		if ( is_wp_error( $engine ) || false === $wpdb->query( 'START TRANSACTION' ) ) { return false; }
		$committed = false;
		try {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . SSI_DB::table( 'targets' ) . ' WHERE target_hash=%s FOR UPDATE', $hash ) );
			if ( $wpdb->last_error || ! $exists ) { return false; }
			$target_written = $wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . SSI_DB::table( 'targets' ) . " SET status='pending',http_code=0,final_url='',redirect_hops=0,error_message='',consecutive_failures=0,retry_after=NULL,next_check=NULL,updated_at=%s WHERE target_hash=%s",
					$now,
					$hash
				)
			);
			$link_written = $wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . SSI_DB::table( 'links' ) . " SET status='pending',http_code=0,final_url='',redirect_hops=0,error_message='',next_check=NULL,updated_at=%s WHERE target_hash=%s",
					$now,
					$hash
				)
			);
			if ( false === $target_written || false === $link_written ) { return false; }
			$committed = false !== $wpdb->query( 'COMMIT' );
			return $committed;
		} catch ( Throwable $throwable ) {
			return false;
		} finally { if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); } }
	}

	private static function extract_links( $html, $base_url, $deadline = 0 ) {
		$links = array();
		if ( '' === trim( (string) $html ) ) {
			return $links;
		}

		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$processor = new WP_HTML_Tag_Processor( $html );
			while ( $processor->next_tag() ) {
				if ( $deadline && microtime( true ) >= $deadline - 1 ) { return null; }
				if ( ! in_array( $processor->get_tag(), array( 'A', 'IMG' ), true ) ) { continue; }
				$href = $processor->get_attribute( 'A' === $processor->get_tag() ? 'href' : 'src' );
				$url  = self::absolute_url( $href, $base_url );
				if ( $url ) {
					$links[ SSI_Utils::hash( $url ) ] = $url;
				}
			}
			return array_values( $links );
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $links;
		}
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		foreach ( $document->getElementsByTagName( 'a' ) as $anchor ) {
			$url = self::absolute_url( $anchor->getAttribute( 'href' ), $base_url );
			if ( $url ) {
				$links[ SSI_Utils::hash( $url ) ] = $url;
			}
		}
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return array_values( $links );
	}

	private static function replace_post_links( $post_id, array $links, $deadline = 0 ) {
		global $wpdb;
		$engine = SSI_DB::require_transactions( array( 'targets', 'links', 'insights' ) );
		if ( is_wp_error( $engine ) ) { return $engine; }
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return new WP_Error( 'ssi_link_write', 'Link discovery could not start a transaction.' ); }
		try {
			$result = self::write_post_links( $post_id, $links, $deadline );
			if ( is_wp_error( $result ) || false === $result || false === $wpdb->query( 'COMMIT' ) ) {
				$wpdb->query( 'ROLLBACK' );
				return is_wp_error( $result ) ? $result : new WP_Error( 'ssi_link_write', 'Link discovery was rolled back. Its cursor was not advanced.' );
			}
			return true;
		} catch ( Throwable $throwable ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'ssi_link_write', 'Link discovery could not complete safely.' );
		}
	}

	private static function write_post_links( $post_id, array $links, $deadline, $prune = true ) {
		global $wpdb;
		$table   = SSI_DB::table( 'links' );
		$targets = SSI_DB::table( 'targets' );
		$hashes = array();
		$host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$now    = current_time( 'mysql' );

		foreach ( $links as $url ) {
			if ( $deadline && microtime( true ) >= $deadline - 1 ) { return new WP_Error( 'ssi_budget', 'Link discovery reached its time budget.' ); }
			$hash     = SSI_Utils::hash( $url );
			$hashes[] = $hash;
			$target_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			$internal = $host && $host === $target_host ? 1 : 0;
			$target_post_id = $internal ? url_to_postid( $url ) : 0;
			$target_sql = "INSERT INTO {$targets} (target_hash,target_url,target_host,target_post_id,is_internal,status,updated_at)
				VALUES (%s,%s,%s,%d,%d,'pending',%s)
				ON DUPLICATE KEY UPDATE target_url=VALUES(target_url),target_host=VALUES(target_host),target_post_id=VALUES(target_post_id),is_internal=VALUES(is_internal),updated_at=VALUES(updated_at)";
			if ( false === $wpdb->query( $wpdb->prepare( $target_sql, $hash, $url, $target_host, $target_post_id, $internal, $now ) ) ) { return false; }
			$sql = "INSERT INTO {$table} (source_post_id,target_hash,target_url,is_internal,http_code,final_url,redirect_hops,status,error_message,last_checked,next_check,updated_at)
				SELECT %d,%s,%s,%d,http_code,final_url,redirect_hops,status,error_message,last_checked,next_check,%s FROM {$targets} WHERE target_hash=%s
				ON DUPLICATE KEY UPDATE target_url=VALUES(target_url),is_internal=VALUES(is_internal),http_code=VALUES(http_code),final_url=VALUES(final_url),redirect_hops=VALUES(redirect_hops),status=VALUES(status),error_message=VALUES(error_message),last_checked=VALUES(last_checked),next_check=VALUES(next_check),updated_at=VALUES(updated_at)";
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $post_id, $hash, $url, $internal, $now, $hash ) ) ) { return false; }
		}

		if ( ! $prune ) { return true; }
		if ( empty( $hashes ) ) {
			$removed = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_post_id=%d", $post_id ) );
			if ( $wpdb->last_error || ! is_array( $removed ) || ! self::resolve_removed_relations( $removed, $deadline ) ) { return false; }
			return false !== $wpdb->delete( $table, array( 'source_post_id' => $post_id ), array( '%d' ) );
		}

		$marks = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$args  = array_merge( array( $post_id ), $hashes );
		$removed = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_post_id=%d AND target_hash NOT IN ({$marks})", $args ) );
		if ( $wpdb->last_error || ! is_array( $removed ) || ! self::resolve_removed_relations( $removed, $deadline ) ) { return false; }
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE source_post_id=%d AND target_hash NOT IN ({$marks})", $args ) );
	}

	private static function resolve_removed_relations( array $relation_ids, $deadline = 0 ) {
		foreach ( array_map( 'absint', $relation_ids ) as $relation_id ) {
			if ( $deadline && microtime( true ) >= $deadline - 1 ) { return false; }
			if ( ! SSI_DB::resolve_insight( 'broken_link', $relation_id ) || ! SSI_DB::resolve_insight( 'redirect_chain', $relation_id ) ) { return false; }
		}
		return true;
	}

	public static function eligible_targets() {
		global $wpdb;
		$links = SSI_DB::table( 'links' );
		return "EXISTS (SELECT 1 FROM {$links} l INNER JOIN {$wpdb->posts} p ON p.ID=l.source_post_id
			WHERE l.target_hash=t.target_hash AND p.post_status='publish' AND p.post_password='')";
	}

	public static function next_confirmation() {
		global $wpdb;
		$table = SSI_DB::table( 'targets' );
		$next = $wpdb->get_var( "SELECT MIN(t.next_check) FROM {$table} t WHERE t.status='temporary' AND t.consecutive_failures=1 AND " . self::eligible_targets() );
		return $next ? ( new DateTimeImmutable( $next, wp_timezone() ) )->getTimestamp() : 0;
	}

	private static function check_due_links( $deadline ) {
		global $wpdb;
		$table = SSI_DB::table( 'targets' );
		$limit = min( 30, max( 1, absint( SSI_Settings::get( 'links_per_run', 20 ) ) ) );
		$columns = 't.id,t.target_url,t.consecutive_failures';
		$eligible = self::eligible_targets();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT {$columns} FROM {$table} t WHERE t.next_check <= %s AND {$eligible} ORDER BY t.next_check,t.id LIMIT %d",
			current_time( 'mysql' ), $limit
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) ) { return array( 'state' => 'error', 'checked' => 0 ); }
		if ( count( $rows ) < $limit ) {
			$pending = $wpdb->get_results( $wpdb->prepare(
				"SELECT {$columns} FROM {$table} t WHERE t.next_check IS NULL AND {$eligible} ORDER BY t.id LIMIT %d",
				$limit - count( $rows )
			), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $pending ) ) { return array( 'state' => 'error', 'checked' => 0 ); }
			$rows = array_merge( $rows, $pending );
		}
		$checked = 0;

		foreach ( $rows as $row ) {
			if ( microtime( true ) > $deadline - 2 ) {
				break;
			}
			$result = self::trace_url( $row['target_url'], $deadline );
			if ( 'deferred' === ( $result['status'] ?? '' ) ) {
				break;
			}
			$failures = 'broken' === $result['status'] ? (int) $row['consecutive_failures'] + 1 : 0;
			$status = $result['status'];
			if ( 'broken' === $status && $failures < 2 ) {
				$status = 'temporary';
			}
			$days = in_array( $status, array( 'ok', 'redirect' ), true ) ? 14 : ( 'restricted' === $status ? 7 : min( 7, max( 1, $failures ) ) );
			$delay = 1 === $failures ? 10 * MINUTE_IN_SECONDS : DAY_IN_SECONDS * $days;
			$next_check = wp_date( 'Y-m-d H:i:s', ( $result['retry_after'] ?? 0 ) ?: time() + $delay );
			$target_written = $wpdb->update(
				$table,
				array(
					'http_code'    => $result['code'],
					'final_url'     => $result['final_url'],
					'redirect_hops' => $result['hops'],
					'status'        => $status,
					'error_message' => $result['error'],
					'consecutive_failures' => $failures,
					'retry_after'   => ! empty( $result['retry_after'] ) ? wp_date( 'Y-m-d H:i:s', $result['retry_after'] ) : null,
					'last_checked'  => current_time( 'mysql' ),
					'next_check'    => $next_check,
				),
				array( 'id' => absint( $row['id'] ) ),
				array( '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			if ( false === $target_written ) {
				return array( 'state' => 'error', 'checked' => $checked );
			}
			++$checked;
		}
		$state = $checked < count( $rows ) ? ( $checked ? 'partial' : 'deferred' ) : ( count( $rows ) < $limit ? 'complete' : 'partial' );
		return array( 'state' => $state, 'checked' => $checked );
	}

	public static function inspect_url( $url, $deadline = 0, $keep_fragment = false ) {
		return self::trace_url( $url, $deadline ?: microtime( true ) + 10, $keep_fragment );
	}

	private static function trace_url( $url, $deadline = 0, $keep_fragment = false ) {
		$current = esc_url_raw( $url, array( 'http', 'https' ) );
		// Fragments belong to the browser. Keep them out of HTTP requests and loop detection.
		$fragment = '';
		if ( $keep_fragment ) {
			$fragment = strstr( $current, '#' ) ?: '';
			$current  = self::without_fragment( $current );
		}
		$seen    = array();
		$hops    = 0;
		if ( ! $current || ! wp_http_validate_url( $current ) ) {
			return array( 'code' => 0, 'final_url' => '', 'hops' => 0, 'status' => 'broken', 'error' => 'Unsafe or invalid URL.', 'retry_after' => 0 );
		}

		while ( $hops <= 5 ) {
			if ( $deadline && microtime( true ) > $deadline - 1 ) {
				return array( 'status' => 'deferred' );
			}
			$hash = SSI_Utils::hash( $current );
			if ( isset( $seen[ $hash ] ) ) {
				return array( 'code' => 0, 'final_url' => $current, 'hops' => $hops, 'status' => 'broken', 'error' => 'Redirect loop detected.' );
			}
			$seen[ $hash ] = true;
			$response      = wp_safe_remote_head(
				$current,
				array( 'timeout' => self::request_timeout( $deadline ), 'redirection' => 0, 'user-agent' => 'ShongshoyInsights/' . SSI_VERSION . '; ' . home_url( '/' ) )
			);
			if ( is_wp_error( $response ) ) {
				return array( 'code' => 0, 'final_url' => $current, 'hops' => $hops, 'status' => 'temporary', 'error' => $response->get_error_message(), 'retry_after' => 0 );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $code, array( 404, 405, 410, 501 ), true ) ) {
				if ( $deadline && microtime( true ) > $deadline - 1 ) {
					return array( 'status' => 'deferred' );
				}
				$response = wp_safe_remote_get(
					$current,
					array( 'timeout' => self::request_timeout( $deadline ), 'redirection' => 0, 'limit_response_size' => 1024 )
				);
				if ( is_wp_error( $response ) ) {
					return array( 'code' => 0, 'final_url' => $current, 'hops' => $hops, 'status' => 'temporary', 'error' => $response->get_error_message(), 'retry_after' => 0 );
				}
				$code = (int) wp_remote_retrieve_response_code( $response );
			}

			if ( $code >= 300 && $code < 400 ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				$next     = self::absolute_url( $location, $current );
				if ( ! $next || ! wp_http_validate_url( $next ) ) {
					return array( 'code' => $code, 'final_url' => $current, 'hops' => $hops, 'status' => 'broken', 'error' => 'Invalid redirect destination.' );
				}
				if ( $keep_fragment ) {
					if ( ! self::same_origin( $current, $next ) ) {
						$fragment = '';
						$keep_fragment = false;
					} elseif ( str_contains( $location, '#' ) ) {
						// A literal trailing # explicitly clears a previously selected section.
						$fragment = strstr( trim( $location ), '#' );
					}
				}
				$current = $next;
				++$hops;
				continue;
			}

			if ( 429 === $code ) {
				$retry = wp_remote_retrieve_header( $response, 'retry-after' );
				$retry_after = is_numeric( $retry ) ? time() + (int) $retry : strtotime( (string) $retry );
				$retry_after = min( time() + DAY_IN_SECONDS, max( time() + 300, $retry_after ?: time() + HOUR_IN_SECONDS ) );
				return array( 'code' => $code, 'final_url' => $current, 'hops' => $hops, 'status' => 'rate_limited', 'error' => 'Remote server rate limited the check.', 'retry_after' => $retry_after );
			}
			if ( 408 === $code || $code >= 500 ) {
				return array( 'code' => $code, 'final_url' => $current, 'hops' => $hops, 'status' => 'temporary', 'error' => 'Temporary remote server failure.', 'retry_after' => 0 );
			}
			return array( 'code' => $code, 'final_url' => $current . ( 200 === $code ? $fragment : '' ), 'hops' => $hops, 'status' => SSI_Utils::http_state( $code ), 'error' => '', 'retry_after' => 0 );
		}

		return array( 'code' => 0, 'final_url' => $current, 'hops' => $hops, 'status' => 'broken', 'error' => 'More than five redirect hops.' );
	}

	private static function same_origin( $from, $to ) {
		$a = wp_parse_url( $from );
		$b = wp_parse_url( $to );
		if ( empty( $a['scheme'] ) || empty( $b['scheme'] ) || empty( $a['host'] ) || empty( $b['host'] )
			|| 0 !== strcasecmp( $a['scheme'], $b['scheme'] ) || 0 !== strcasecmp( $a['host'], $b['host'] ) ) {
			return false;
		}
		$default_port = 'https' === strtolower( $a['scheme'] ) ? 443 : 80;
		return ( $a['port'] ?? $default_port ) === ( $b['port'] ?? $default_port );
	}

	private static function request_timeout( $deadline ) {
		if ( ! $deadline ) {
			return 4;
		}
		return max( 1, min( 4, (int) floor( $deadline - microtime( true ) - 1 ) ) );
	}

	private static function absolute_url( $href, $base_url ) {
		if ( ! is_string( $href ) ) { return ''; }
		$href = html_entity_decode( trim( (string) $href ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( '' === $href || '#' === $href[0] || preg_match( '#^(mailto|tel|javascript|data):#i', $href ) ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $href ) ) {
			return self::without_fragment( esc_url_raw( $href, array( 'http', 'https' ) ) );
		}
		$base = wp_parse_url( $base_url );
		if ( empty( $base['scheme'] ) || empty( $base['host'] ) ) {
			return '';
		}
		if ( str_starts_with( $href, '//' ) ) {
			return self::without_fragment( esc_url_raw( $base['scheme'] . ':' . $href, array( 'http', 'https' ) ) );
		}
		$port   = isset( $base['port'] ) ? ':' . absint( $base['port'] ) : '';
		$origin = $base['scheme'] . '://' . $base['host'] . $port;
		if ( str_starts_with( $href, '/' ) ) {
			return self::without_fragment( esc_url_raw( $origin . $href, array( 'http', 'https' ) ) );
		}
		$base_path = isset( $base['path'] ) && '' !== $base['path'] ? $base['path'] : '/';
		if ( str_starts_with( $href, '?' ) ) {
			return self::without_fragment( esc_url_raw( $origin . $base_path . $href, array( 'http', 'https' ) ) );
		}
		$directory = str_ends_with( $base_path, '/' ) ? $base_path : trailingslashit( dirname( $base_path ) );
		$relative = wp_parse_url( $href );
		if ( ! is_array( $relative ) || isset( $relative['scheme'] ) ) { return ''; }
		$path      = $directory . ( $relative['path'] ?? '' );
		$trailing_slash = str_ends_with( $path, '/' ) || str_ends_with( $path, '/.' ) || str_ends_with( $path, '/..' );
		$segments  = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $segments );
				continue;
			}
			$segments[] = $segment;
		}
		$path = '/' . implode( '/', $segments );
		if ( $trailing_slash && '/' !== $path ) { $path .= '/'; }
		$query = isset( $relative['query'] ) ? '?' . $relative['query'] : '';
		return esc_url_raw( $origin . $path . $query, array( 'http', 'https' ) );
	}

	private static function without_fragment( $url ) {
		return preg_replace( '/#.*$/', '', (string) $url );
	}
}
