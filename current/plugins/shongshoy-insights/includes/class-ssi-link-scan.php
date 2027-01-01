<?php
/** Resumable local discovery; existing relations are pruned only after parsing completes. */
defined( 'ABSPATH' ) || exit;

final class SSI_Link_Scan {
	private const OPTION = 'ssi_link_scan_stage_v1';
	private const HOOK = 'ssi_link_scan_continue';
	private const REVIEW_HOOK = 'ssi_link_review_batch';
	private const REVIEW = 'ssi_link_review';
	private const REVIEW_LIMIT = 40;
	private const MAX_BYTES = 8388608;
	private const MAX_URLS = 5000;

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'worker' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'ensure_schedule' ), 55 );
		add_action( 'admin_init', array( __CLASS__, 'schedule_review' ) );
		add_action( self::REVIEW_HOOK, array( __CLASS__, 'review_batch' ), 10, 2 );
		if ( wp_doing_cron() ) {
			add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 55 );
		}
		add_action( 'admin_post_ssi_retry_link_scan', array( __CLASS__, 'retry' ) );
	}

	public static function stage() {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) && isset( $value['post_id'], $value['generation'], $value['step'], $value['phase'], $value['fingerprint'], $value['urls'] ) && is_array( $value['urls'] ) ? $value : array();
	}

	public static function diagnostics() {
		$s = self::stage();
		return array( 'post_id' => absint( $s['post_id'] ?? 0 ), 'phase' => sanitize_key( $s['phase'] ?? 'idle' ), 'urls' => count( $s['urls'] ?? array() ), 'written' => absint( $s['written'] ?? 0 ), 'failures' => absint( $s['failures'] ?? 0 ), 'updated_at' => $s['updated_at'] ?? '', 'issues' => array_values( (array) get_option( 'ssi_link_scan_issues', array() ) ) );
	}

	public static function ensure_schedule() {
		$s = get_option( 'ssi_link_scan_wakeup', array() );
		if ( ! is_array( $s ) || empty( $s['generation'] ) || ! isset( $s['step'] ) || 'complete' === ( $s['phase'] ?? '' ) || ( $s['failures'] ?? 0 ) >= 3 ) { return; }
		$args = array( $s['generation'], (int) $s['step'] );
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) { wp_schedule_single_event( time() + 60, self::HOOK, $args ); }
	}

	public static function stop() {
		wp_unschedule_hook( self::HOOK );
		wp_unschedule_hook( self::REVIEW_HOOK );
	}

	public static function discard_unpublished() {
		$issues = (array) get_option( 'ssi_link_scan_issues', array() );
		$changed = false;
		$eligible = static function ( $id ) { $post = get_post( $id ); return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password && 'attachment' !== $post->post_type && is_post_type_viewable( $post->post_type ); };
		foreach ( $issues as $id => $issue ) { if ( ! $eligible( $id ) ) { unset( $issues[$id] ); $changed = true; } }
		if ( $changed && ! update_option( 'ssi_link_scan_issues', $issues, false ) && get_option( 'ssi_link_scan_issues' ) !== $issues ) { return false; }
		$s = self::stage();
		if ( $s && ! $eligible( $s['post_id'] ) ) { self::clear(); $changed = true; if ( self::stage() ) { return false; } }
		return true;
	}

	public static function worker( $generation, $step ) {
		SSI_Scheduler::locked( static function () use ( $generation, $step ) {
			if ( ! self::discard_unpublished() ) { return; }
			$s = self::stage();
			if ( ! $s ) { delete_option( 'ssi_link_scan_wakeup' ); return; }
			if ( $s['generation'] !== $generation || (int) $s['step'] !== (int) $step ) { return; }
			SSI_Link_Checker::discover_batch( microtime( true ) + 8 );
		} );
		self::ensure_schedule();
	}

	public static function retry() {
		if ( ! current_user_can( 'ssi_manage_insights' ) && ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', '', array( 'response' => 403 ) ); }
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'POST required.', '', array( 'response' => 405 ) ); }
		check_admin_referer( 'ssi_retry_link_scan' );
		$result = SSI_Scheduler::locked( static function () {
			$review = self::review();
			if ( 'queued' === ( $review['status'] ?? '' ) ) {
				return self::schedule_review();
			}
			$s = self::stage();
			if ( $s && ! empty( $s['failures'] ) ) {
				$s['failures'] = 0;
				self::save( $s );
			}
			$resume = 'paused' === ( $review['status'] ?? '' );
			$review = array( 'id' => wp_generate_uuid4(), 'index' => 0, 'status' => 'queued',
				'inventory_done' => $resume && $review['inventory_done'], 'posts' => $resume ? $review['posts'] : 0,
				'checked' => $resume ? $review['checked'] : 0, 'next' => time() + 10 );
			if ( ! update_option( self::REVIEW, $review, false ) ) {
				return new WP_Error( 'ssi_link_review_save', 'The link scan could not be saved.' );
			}
			return self::schedule_review();
		} );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-links' ) );
		exit;
	}

	public static function review() {
		$review = get_option( self::REVIEW, array() );
		return is_array( $review ) ? $review : array();
	}

	public static function schedule_review() {
		$review = self::review();
		if ( 'queued' !== ( $review['status'] ?? '' ) ) {
			return true;
		}
		$args = array( $review['id'], $review['index'] );
		if ( wp_next_scheduled( self::REVIEW_HOOK, $args ) ) {
			return true;
		}
		return wp_schedule_single_event( max( time() + 10, $review['next'] ), self::REVIEW_HOOK, $args, true );
	}

	public static function review_batch( $id, $index ) {
		SSI_Scheduler::locked( static function () use ( $id, $index ) {
			$review = self::review();
			if ( 'queued' !== ( $review['status'] ?? '' ) || $id !== $review['id'] || (int) $index !== $review['index'] ) {
				return;
			}
			$args = array( $id, (int) $index );
			wp_clear_scheduled_hook( self::REVIEW_HOOK, $args );
			wp_schedule_single_event( time() + 12 * MINUTE_IN_SECONDS, self::REVIEW_HOOK, $args );
			$result = SSI_Link_Checker::run( microtime( true ) + 22, ! $review['inventory_done'] );
			$review['inventory_done'] = 'complete' === $result['discovery_state'];
			$review['posts'] += $result['posts_scanned'];
			$review['checked'] += $result['links_checked'];
			$review['index']++;
			$review['next'] = time() + 45;
			if ( 'error' === $result['state'] ) {
				$review['status'] = 'failed';
			} elseif ( 'complete' === $result['state'] ) {
				$confirmation = SSI_Link_Checker::next_confirmation();
				if ( ! $confirmation || $confirmation > time() + 10 * MINUTE_IN_SECONDS ) {
					$review['status'] = 'complete';
				} else {
					$review['next'] = max( $review['next'], $confirmation );
				}
			}
			if ( 'queued' === $review['status'] && $review['index'] >= self::REVIEW_LIMIT ) {
				$review['status'] = 'paused';
			}
			if ( update_option( self::REVIEW, $review, false ) ) {
				wp_clear_scheduled_hook( self::REVIEW_HOOK, $args );
			}
		} );
		self::schedule_review();
	}

	private static function save( array $s ) {
		$s['updated_at'] = current_time( 'mysql' );
		if ( ! update_option( self::OPTION, $s, false ) && get_option( self::OPTION ) !== $s ) { throw new RuntimeException( 'Link scan checkpoint could not be saved.' ); }
		$wake = array_intersect_key( $s, array_flip( array( 'generation', 'step', 'phase', 'failures' ) ) );
		if ( ! update_option( 'ssi_link_scan_wakeup', $wake, false ) && get_option( 'ssi_link_scan_wakeup' ) !== $wake ) { throw new RuntimeException( 'Link scan wake-up could not be saved.' ); }
	}

	private static function clear() { delete_option( self::OPTION ); delete_option( 'ssi_link_scan_wakeup' ); wp_unschedule_hook( self::HOOK ); }

	public static function issue( $post_id, $reason ) {
		$issues = get_option( 'ssi_link_scan_issues', array() );
		$issues = is_array( $issues ) ? $issues : array();
		$issues[$post_id] = array( 'post_id' => absint( $post_id ), 'reason' => $reason, 'checked_at' => current_time( 'mysql' ) );
		update_option( 'ssi_link_scan_issues', array_slice( $issues, -20, null, true ), false );
	}

	public static function process( WP_Post $post, $deadline ) {
		global $wpdb;
		if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return array( 'state' => 'skipped', 'links' => 0 );
		}
		$s = self::stage();
		$base = get_permalink( $post );
		$fingerprint = hash( 'sha256', $post->post_content . '|' . $base . '|a-img' );
		$state_table = SSI_DB::table( 'audit_state' );
		if ( ! $s && $fingerprint === $wpdb->get_var( $wpdb->prepare( "SELECT link_hash FROM {$state_table} WHERE post_id=%d", $post->ID ) ) ) {
			return array( 'state' => 'complete', 'links' => 0 );
		}
		if ( ! $s || (int) $s['post_id'] !== (int) $post->ID || $s['fingerprint'] !== $fingerprint ) {
			$s = array( 'post_id' => $post->ID, 'fingerprint' => $fingerprint, 'generation' => wp_generate_uuid4(), 'step' => 0, 'phase' => 'parse', 'marker' => null, 'urls' => array(), 'written' => 0, 'failures' => 0 );
		}
		$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$memory_needed = 16 * 1024 * 1024 + 4 * strlen( $post->post_content );
		if ( strlen( $post->post_content ) > self::MAX_BYTES || ! class_exists( 'SSI_Link_Parser' ) || ( $memory_limit > 0 && $memory_limit - memory_get_usage( true ) < $memory_needed ) ) {
			self::issue( $post->ID, 'Automatic scan unavailable: content exceeds the 8 MiB/safe-memory budget or the WordPress HTML parser is unavailable. Review this post manually.' );
			self::clear();
			return array( 'state' => 'skipped', 'links' => 0 );
		}
		if ( ( $s['failures'] ?? 0 ) >= 3 ) { return new WP_Error( 'ssi_scan_paused', 'Link scan paused after repeated write failures. Retry it in Broken Links.' ); }
		try {
			if ( 'parse' === $s['phase'] ) {
				$parser = new SSI_Link_Parser( $post->post_content );
				if ( $s['marker'] && ! $parser->resume( $s['marker'], strlen( $post->post_content ) ) ) { throw new RuntimeException( 'The HTML resume bookmark is invalid.' ); }
				$tokens = 0;
				$cap = max( 1, min( 5000, (int) apply_filters( 'ssi_link_scan_tokens_per_step', 1000 ) ) );
				$done = false;
				while ( microtime( true ) < $deadline - 2 && $tokens < $cap ) {
					if ( ! $parser->next_tag() ) {
						if ( $parser->paused_at_incomplete_token() ) {
							self::issue( $post->ID, 'Incomplete HTML token: repair the source markup before rescanning. Existing relations were retained.' );
							self::clear(); return array( 'state' => 'skipped', 'links' => 0 );
						}
						$done = true; break;
					}
					if ( in_array( $parser->get_tag(), array( 'A', 'IMG' ), true ) ) {
						$attribute = 'A' === $parser->get_tag() ? 'href' : 'src';
						$url = SSI_Link_Checker::normalize_link_url( $parser->get_attribute( $attribute ), $base );
						if ( $url ) { $s['urls'][SSI_Utils::hash( $url )] = $url; }
					}
					$s['marker'] = $parser->checkpoint();
					++$tokens;
					if ( count( $s['urls'] ) > self::MAX_URLS ) {
						self::issue( $post->ID, 'More than 5,000 distinct links. Automatic scan was skipped; existing relations were retained.' );
						self::clear(); return array( 'state' => 'skipped', 'links' => 0 );
					}
				}
				if ( $done ) { $s['phase'] = 'write'; }
				$s['step']++;
				self::save( $s );
				if ( ! $done ) { self::ensure_schedule(); return array( 'state' => 'partial', 'links' => count( $s['urls'] ) ); }
			}
			$engine = SSI_DB::require_transactions( array( 'links', 'targets', 'insights' ), true );
			if ( is_wp_error( $engine ) ) { throw new RuntimeException( $engine->get_error_message() ); }
			$batches = 0;
			$batch_cap = max( 1, min( 10, (int) apply_filters( 'ssi_link_scan_write_batches_per_step', 3 ) ) );
			while ( microtime( true ) < $deadline - 3 && $batches < $batch_cap ) {
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) { throw new RuntimeException( 'Link scan could not start a safe batch.' ); }
				$committed = false;
				try {
					if ( 'write' === $s['phase'] ) {
						$batch = array_slice( array_values( $s['urls'] ), $s['written'], 20 );
						$result = SSI_Link_Checker::write_scan_batch( $post->ID, $batch, $deadline );
						if ( is_wp_error( $result ) || false === $result ) { throw new RuntimeException( 'Link relation batch could not be saved.' ); }
						$s['written'] += count( $batch );
						if ( $s['written'] >= count( $s['urls'] ) ) { $s['phase'] = 'prune'; }
					} else {
						$result = SSI_Link_Checker::prune_scan_batch( $post->ID, array_keys( $s['urls'] ), $deadline );
						if ( is_wp_error( $result ) || false === $result ) { throw new RuntimeException( 'Old link relations could not be retired.' ); }
						if ( $result < 100 ) { $s['phase'] = 'complete'; }
					}
					$s['step']++;
					self::save( $s );
					if ( false === $wpdb->query( 'COMMIT' ) ) { throw new RuntimeException( 'Link batch commit failed.' ); }
					$committed = true;
					++$batches;
				} finally {
					if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); wp_cache_delete( self::OPTION, 'options' ); wp_cache_delete( 'ssi_link_scan_wakeup', 'options' ); wp_cache_delete( 'notoptions', 'options' ); }
				}
				if ( 'complete' === $s['phase'] ) {
					if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$state_table} (post_id,fingerprint,link_hash) VALUES (%d,'',%s) ON DUPLICATE KEY UPDATE link_hash=VALUES(link_hash)", $post->ID, $fingerprint ) ) ) { throw new RuntimeException( 'Link fingerprint could not be saved.' ); }
					$issues = (array) get_option( 'ssi_link_scan_issues', array() ); unset( $issues[$post->ID] ); update_option( 'ssi_link_scan_issues', $issues, false );
					if ( ! update_option( 'ssi_link_scan_cursor', $post->ID, false ) && (int) get_option( 'ssi_link_scan_cursor' ) !== $post->ID ) { throw new RuntimeException( 'Link scan inventory cursor could not be saved.' ); }
					self::clear();
					return array( 'state' => 'complete', 'links' => count( $s['urls'] ) );
				}
			}
			self::ensure_schedule();
			return array( 'state' => 'partial', 'links' => count( $s['urls'] ) );
		} catch ( Throwable $error ) {
			$stored = self::stage();
			if ( ! $stored ) { $stored = $s; }
			$stored['failures'] = (int) ( $stored['failures'] ?? 0 ) + 1;
			try { self::save( $stored ); } catch ( Throwable $ignored ) { /* The durable prior checkpoint remains authoritative. */ }
			return new WP_Error( 'ssi_scan_write', 'Link scan batch failed; the saved checkpoint was retained. Retry in System status.' );
		}
	}
}
