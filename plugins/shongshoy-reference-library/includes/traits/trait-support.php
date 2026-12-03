<?php
/**
 * Modular Islam plugin component.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Support {

	private function get_islam_base_url() {
		return untrailingslashit( get_option( self::OPTION_ISLAM_BASE_URL, self::DEFAULT_ISLAM_BASE_URL ) );
	}


	private function get_hadith_base_url() {
		$url = get_option( self::OPTION_HADITH_BASE_URL, self::DEFAULT_HADITH_BASE_URL );
		if ( $url ) {
			return untrailingslashit( $url );
		}

		return untrailingslashit( $this->get_islam_base_url() . '/' . $this->get_module_folder( 'hadith' ) );
	}


	private function get_quran_api_url() {
		return untrailingslashit( get_option( self::OPTION_QURAN_API_URL, self::DEFAULT_QURAN_API_URL ) );
	}


	private function get_cache_hours() {
		return min( 168, max( 1, absint( get_option( self::OPTION_CACHE_HOURS, self::DEFAULT_CACHE_HOURS ) ) ) );
	}


	private function get_cache_max_mb() {
		return min( 2048, max( 32, absint( get_option( self::OPTION_CACHE_MAX_MB, self::DEFAULT_CACHE_MAX_MB ) ) ) );
	}


	private function file_cache_dir() {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/shongshoy-virtual-library/';
	}


	private function ensure_file_cache_dir() {
		$dir = $this->file_cache_dir();
		if ( is_link( rtrim( $dir, '/' ) ) ) {
			return '';
		}
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		if ( is_dir( $dir ) ) {
			if ( is_link( $dir . 'index.php' ) || is_link( $dir . '.htaccess' ) ) {
				return '';
			}
			if ( ! file_exists( $dir . 'index.php' ) ) {
				@file_put_contents( $dir . 'index.php', "<?php defined('ABSPATH') || exit;\n", LOCK_EX );
			}
			if ( ! file_exists( $dir . '.htaccess' ) ) {
				@file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n", LOCK_EX );
			}
		}

		return is_dir( $dir ) && is_writable( $dir ) ? $dir : '';
	}


	private function cache_file_path( $cache_key ) {
		$dir = $this->ensure_file_cache_dir();
		if ( '' === $dir ) {
			return '';
		}

		$hash  = md5( (string) $cache_key );
		$shard = $dir . substr( $hash, 0, 2 ) . '/';
		if ( is_link( rtrim( $shard, '/' ) ) ) {
			return '';
		}
		if ( ! is_dir( $shard ) ) {
			wp_mkdir_p( $shard );
		}

		return is_dir( $shard ) && is_writable( $shard ) ? $shard . 'ssvl-' . $hash . '.cache' : '';
	}


	private function decode_cache_payload( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return false;
		}

		$header = "SSVLGZ1\n";
		if ( 0 === strpos( $raw, $header ) ) {
			if ( ! function_exists( 'gzdecode' ) ) {
				return false;
			}
			$raw = @gzdecode( substr( $raw, strlen( $header ) ) );
			if ( ! is_string( $raw ) ) {
				return false;
			}
		}

		return @unserialize( $raw, array( 'allowed_classes' => false ) );
	}


	private function encode_cache_payload( $payload ) {
		$encoded = serialize( $payload );
		if ( strlen( $encoded ) > 1024 && function_exists( 'gzencode' ) ) {
			// Level 3 keeps request-time CPU bounded while still shrinking repetitive
			// JSON, JSONL and Bengali text payloads substantially.
			$compressed = @gzencode( $encoded, 3 );
			if ( is_string( $compressed ) && strlen( $compressed ) < strlen( $encoded ) ) {
				return "SSVLGZ1\n" . $compressed;
			}
		}

		return $encoded;
	}


	private function read_cache_expiration( $file ) {
		$handle = @fopen( $file, 'rb' );
		if ( false === $handle ) {
			return new WP_Error( 'cache_read_failed', 'Cache metadata could not be read.' );
		}
		try {
			$header = fread( $handle, 8 );
			if ( "SSVLGZ1\n" === $header ) {
				if ( false === @stream_filter_append( $handle, 'zlib.inflate', STREAM_FILTER_READ, array( 'window' => 31 ) ) ) {
					return new WP_Error( 'cache_decode_failed', 'Compressed cache metadata could not be read.' );
				}
			} else {
				rewind( $handle );
			}
			// Every plugin-written envelope starts with expires. Never deserialize
			// the book/JSON value just to decide whether its cache entry is stale.
			$prefix = @fread( $handle, 128 );
			if ( false === $prefix ) {
				return new WP_Error( 'cache_read_failed', 'Cache metadata could not be read.' );
			}
			return preg_match( '/^a:[0-9]+:\{s:7:"expires";i:([0-9]+);/', $prefix, $match ) ? (int) $match[1] : 0;
		} finally {
			fclose( $handle );
		}
	}


	private function get_cached_value( $cache_key ) {
		$file = $this->cache_file_path( $cache_key );
		if ( '' === $file || is_link( $file ) || ! is_readable( $file ) ) {
			return false;
		}

		$raw = @file_get_contents( $file );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return false;
		}

		$payload = $this->decode_cache_payload( $raw );
		if ( ! is_array( $payload ) || ! is_numeric( $payload['expires'] ?? null ) || ! array_key_exists( 'value', $payload ) ) {
			@unlink( $file );
			return false;
		}

		if ( time() >= (int) $payload['expires'] ) {
			@unlink( $file );
			return false;
		}

		// Recently used entries should be preferred over cold entries when the
		// bounded file cache needs to evict old data.
		@touch( $file );

		if ( isset( $payload['type'] ) && 'wp_error' === $payload['type'] ) {
			$value = is_array( $payload['value'] ) ? $payload['value'] : array();
			return new WP_Error(
				sanitize_key( $value['code'] ?? 'cached_error' ),
				sanitize_text_field( $value['message'] ?? 'Cached request failed.' ),
				$value['data'] ?? null
			);
		}

		return $payload['value'];
	}


	private function set_cached_value( $cache_key, $value, $ttl ) {
		$file = $this->cache_file_path( $cache_key );
		if ( '' === $file ) {
			return false;
		}

		$payload = array(
			'expires' => time() + max( 60, absint( $ttl ) ),
			'value'   => $value,
		);

		if ( is_wp_error( $value ) ) {
			$payload['type']  = 'wp_error';
			$payload['value'] = array(
				'code'    => $value->get_error_code(),
				'message' => $value->get_error_message(),
				'data'    => $value->get_error_data(),
			);
		}

		$encoded = $this->encode_cache_payload( $payload );
		$tmp     = $file . '.tmp-' . wp_generate_password( 8, false, false );
		$written = @file_put_contents( $tmp, $encoded, LOCK_EX );
		if ( false === $written || $written !== strlen( $encoded ) ) {
			@unlink( $tmp );
			return false;
		}

		if ( ! @rename( $tmp, $file ) ) {
			@unlink( $tmp );
			return false;
		}

		$this->schedule_file_cache_cleanup();

		return true;
	}


	private function get_cache_scan_directories() {
		$root = $this->file_cache_dir();
		$dirs = is_dir( $root ) && ! is_link( rtrim( $root, '/' ) ) ? array( $root ) : array();
		if ( ! $dirs ) {
			return array();
		}
		for ( $index = 0; $index < 256; $index++ ) {
			$shard = $root . sprintf( '%02x', $index ) . '/';
			if ( is_dir( $shard ) && ! is_link( rtrim( $shard, '/' ) ) ) {
				$dirs[] = $shard;
			}
		}

		return $dirs;
	}


	private function is_managed_cache_filename( $name ) {
		return (bool) preg_match( '/^ssvl-[a-f0-9]{32}\.cache(?:\.tmp-[A-Za-z0-9_-]+)?$/', (string) $name );
	}


	private function is_cache_payload_filename( $name ) {
		return (bool) preg_match( '/^ssvl-[a-f0-9]{32}\.cache$/', (string) $name );
	}


	public function cache_cron_schedules( $schedules ) {
		$schedules[ self::CACHE_CRON_SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (Virtual Library)', 'islam' ),
		);
		return $schedules;
	}


	private function reset_file_cache_cleanup_schedule() {
		return $this->ensure_file_cache_cleanup();
	}


	private function schedule_file_cache_cleanup( $delay = 300, $continue = false ) {
		$scheduled = $this->ensure_file_cache_cleanup();
		if ( $continue ) {
			return $this->schedule_cache_event( self::CACHE_CONTINUE_HOOK, max( 60, absint( $delay ) ) );
		}
		return $scheduled;
	}


	public function ensure_file_cache_cleanup() {
		return $this->schedule_cache_event( self::CACHE_CLEANUP_HOOK, 60, self::CACHE_CRON_SCHEDULE );
	}


	private function schedule_cache_event( $hook, $delay, $recurrence = '' ) {
		$event = wp_get_scheduled_event( $hook );
		if ( $event && ( '' === $recurrence || ( $recurrence === $event->schedule && 300 === (int) ( $event->interval ?? 0 ) ) ) ) {
			return true;
		}
		$health = $this->cache_health_data();
		if ( time() < (int) ( $health['cron_errors'][ $hook ]['retry_after'] ?? 0 ) ) {
			return false;
		}
		$lock = $this->acquire_file_cache_cleanup_lock( self::OPTION_CACHE_SCHEDULE_LOCK, MINUTE_IN_SECONDS );
		if ( '' === $lock ) {
			return false;
		}
		try {
			$event = wp_get_scheduled_event( $hook );
			if ( $event && ( '' === $recurrence || ( $recurrence === $event->schedule && 300 === (int) ( $event->interval ?? 0 ) ) ) ) {
				return true;
			}
			// Updating the same timestamp replaces a legacy one-shot in one write.
			$timestamp = $event ? $event->timestamp : time() + $delay;
			$result = '' === $recurrence
				? wp_schedule_single_event( $timestamp, $hook, array(), true )
				: wp_schedule_event( $timestamp, $recurrence, $hook, array(), true );
			if ( is_wp_error( $result ) || ! $result ) {
				$this->record_cache_cron_error( $result, $hook );
				return false;
			}
			$health = $this->cache_health_data();
			unset( $health['cron_errors'][ $hook ] );
			update_option( self::OPTION_CACHE_HEALTH, $health, false );
			return true;
		} finally {
			$this->release_file_cache_cleanup_lock( $lock, self::OPTION_CACHE_SCHEDULE_LOCK );
		}
	}


	private function cache_health_data() {
		$health = get_option( self::OPTION_CACHE_HEALTH, array() );
		$health = is_array( $health ) ? $health : array();
		$health['cron_errors'] = is_array( $health['cron_errors'] ?? null ) ? array_filter( $health['cron_errors'], 'is_array' ) : array();
		foreach ( array( 'last_run', 'last_complete', 'processed', 'deleted', 'failed' ) as $key ) {
			$health[ $key ] = is_numeric( $health[ $key ] ?? null ) ? absint( $health[ $key ] ) : 0;
		}
		$health['status'] = is_string( $health['status'] ?? null ) ? $health['status'] : 'unknown';
		return $health;
	}


	public function record_cache_cron_error( $error, $hook ) {
		if ( ! in_array( $hook, array( self::CACHE_CLEANUP_HOOK, self::CACHE_CONTINUE_HOOK, 'shongshoy_islam_cleanup_legacy_transients' ), true ) ) {
			return;
		}
		$health = $this->cache_health_data();
		$health['cron_errors'][ $hook ] = array(
			'time' => time(),
			'retry_after' => time() + 5 * MINUTE_IN_SECONDS,
			'message' => is_wp_error( $error ) ? substr( sanitize_text_field( $error->get_error_code() . ': ' . $error->get_error_message() ), 0, 500 ) : 'cron_write_failed',
		);
		update_option( self::OPTION_CACHE_HEALTH, $health, false );
	}


	private function save_cache_cleanup_result( $status, $processed, $deleted, $failed = 0 ) {
		$health = $this->cache_health_data();
		$health['last_run']  = time();
		$health['status']    = $status;
		$health['processed'] = $processed;
		$health['deleted']   = $deleted;
		$health['failed']    = $failed;
		if ( 'complete' === $status ) {
			$health['last_complete'] = time();
		}
		foreach ( (array) ( $health['cron_errors'] ?? array() ) as $hook => $error ) {
			$next = wp_next_scheduled( $hook );
			if ( (int) ( $error['time'] ?? 0 ) < time() - 1 && ( ! $next || $next > time() ) ) {
				unset( $health['cron_errors'][ $hook ] );
			}
		}
		update_option( self::OPTION_CACHE_HEALTH, $health, false );
	}


	public function get_cache_cleanup_health() {
		$health = $this->cache_health_data();
		$next   = wp_next_scheduled( self::CACHE_CLEANUP_HOOK );
		$health['error'] = '';
		$health['message'] = __( 'Automatic cleanup scheduled; awaiting a completed run.', 'islam' );
		if ( ! $next ) {
			$health['message'] = __( 'Cleanup is not scheduled. Check WordPress cron and database writes.', 'islam' );
		} elseif ( $next < time() - 5 * MINUTE_IN_SECONDS ) {
			$health['message'] = __( 'Cleanup is overdue. Check that WP-Cron or the hosting cron is running.', 'islam' );
		} elseif ( get_option( self::OPTION_CACHE_CLEAR_STATE, false ) ) {
			$health['message'] = __( 'Cache purge pending; background batches will resume automatically.', 'islam' );
		} elseif ( get_option( self::OPTION_CACHE_SWEEP_STATE, false ) ) {
			$health['message'] = __( 'Automatic cleanup is partial; the saved checkpoint will resume.', 'islam' );
		} elseif ( ! empty( $health['last_complete'] ) ) {
			$health['message'] = __( 'Automatic cleanup scheduled; last completed run recorded below.', 'islam' );
		}
		if ( ! empty( $health['failed'] ) ) {
			$health['error'] = __( 'Some cleanup operations failed. Check cache-folder permissions, storage and database writes.', 'islam' );
		}
		if ( ! empty( $health['cron_errors'] ) && is_array( $health['cron_errors'] ) ) {
			$health['error'] .= ' ' . __( 'WordPress reported a cleanup scheduling error:', 'islam' );
			foreach ( $health['cron_errors'] as $error ) {
				$health['error'] .= ' ' . ( is_string( $error['message'] ?? null ) ? $error['message'] : '' );
			}
		}
		return $health;
	}


	private function queue_file_cache_clear() {
		$state = array( 'queued_at' => time(), 'generation' => wp_generate_password( 16, false, false ) );
		if ( ! update_option( self::OPTION_CACHE_CLEAR_STATE, $state, false ) && $state !== get_option( self::OPTION_CACHE_CLEAR_STATE ) ) {
			return false;
		}
		$this->schedule_file_cache_cleanup( 15, true );
		return true;
	}


	private function acquire_file_cache_cleanup_lock( $option = self::OPTION_CACHE_LOCK, $ttl = 600 ) {
		$now     = time();
		$current = get_option( $option, array() );
		if ( is_array( $current ) && ! empty( $current['created'] ) && (int) $current['created'] > ( $now - $ttl ) ) {
			return '';
		}
		if ( $current ) {
			delete_option( $option );
		}

		$token = wp_generate_password( 24, false, false );
		return add_option( $option, array( 'token' => $token, 'created' => $now ), '', false ) ? $token : '';
	}


	private function release_file_cache_cleanup_lock( $token, $option = self::OPTION_CACHE_LOCK ) {
		$current = get_option( $option, array() );
		if ( is_array( $current ) && isset( $current['token'] ) && hash_equals( (string) $current['token'], (string) $token ) ) {
			delete_option( $option );
		}
	}


	/** Process only generated cache files, resuming by name rather than a deletion-sensitive offset. */
	public function cleanup_file_cache_event() {
		$dir = $this->ensure_file_cache_dir();
		if ( '' === $dir ) {
			$this->save_cache_cleanup_result( 'error', 0, 0, 1 );
			return 0;
		}
		$lock = $this->acquire_file_cache_cleanup_lock();
		if ( '' === $lock ) {
			return 0;
		}

		try {
			$clear = get_option( self::OPTION_CACHE_CLEAR_STATE, false );
			$purge = is_array( $clear ) && ! empty( $clear );
			$key   = $purge ? self::OPTION_CACHE_CLEAR_STATE : self::OPTION_CACHE_SWEEP_STATE;
			$state = $purge ? $clear : get_option( $key, array() );
			$state = is_array( $state ) ? $state : array();
			// Old shard-only cursors restart once to include legacy flat entries.
			if ( 2 !== ( $state['format'] ?? 0 ) ) {
				$state = $purge ? array_intersect_key( $state, array( 'queued_at' => true, 'generation' => true ) ) : array();
			}
			$index   = min( 257, absint( $state['directory'] ?? 0 ) );
			$after   = is_string( $state['after'] ?? null ) ? $state['after'] : '';
			$bytes   = absint( $state['bytes'] ?? 0 );
			$files   = absint( $state['files'] ?? 0 );
			$failed  = absint( $state['failed'] ?? 0 );
			$waiting = absint( $state['waiting'] ?? 0 );
			$oldest  = $this->limit_oldest_cache_entries( $state['oldest'] ?? array() );
			$deadline = microtime( true ) + 4.0;
			$processed = $deleted = 0;
			$limit = $purge ? 500 : 1000;

			for ( ; $index < 257; $index++ ) {
				$prefix = 0 === $index ? '' : sprintf( '%02x', $index - 1 ) . '/';
				$scan_dir = $dir . $prefix;
				if ( is_link( rtrim( $scan_dir, '/' ) ) ) {
					$failed++;
					$after = '';
					continue;
				}
				$names = is_dir( $scan_dir ) ? @scandir( $scan_dir, SCANDIR_SORT_ASCENDING ) : array();
				if ( false === $names ) {
					$failed++;
					$names = array();
				}
				foreach ( $names as $name ) {
					if ( strcmp( $name, $after ) <= 0 ) {
						continue;
					}
					if ( $processed >= $limit || microtime( true ) >= $deadline ) {
						break 2;
					}
					$after = $name;
					if ( ! $this->is_managed_cache_filename( $name ) ) {
						continue;
					}
					$processed++;
					$file = $scan_dir . $name;
					$stat = @lstat( $file );
					if ( false === $stat || ! is_file( $file ) ) {
						continue;
					}
					if ( is_link( $file ) ) {
						$failed++;
						continue;
					}
					$temporary = ! $this->is_cache_payload_filename( $name );
					if ( $temporary && $stat['mtime'] >= time() - HOUR_IN_SECONDS ) {
						$waiting += $purge ? 1 : 0;
						continue;
					}
					$remove = $purge || $temporary;
					if ( ! $remove ) {
						$expires = $this->read_cache_expiration( $file );
						if ( is_wp_error( $expires ) ) {
							$failed++;
							continue;
						}
						$remove = time() >= $expires;
					}
					if ( $remove ) {
						if ( $this->remove_unchanged_cache_file( $file, $stat ) ) {
							$deleted++;
						} else {
							$failed++;
						}
					} else {
						$bytes += $stat['size'];
						$files++;
						$oldest[] = array( 'file' => $prefix . $name, 'mtime' => $stat['mtime'], 'size' => $stat['size'] );
					}
				}
				unset( $names );
				$after = '';
				if ( '' !== $prefix ) {
					@rmdir( $scan_dir );
				}
			}

			// A new manual clear request must not be overwritten by this older batch.
			if ( $clear !== get_option( self::OPTION_CACHE_CLEAR_STATE, false ) ) {
				$this->schedule_file_cache_cleanup( 60, true );
				return $processed;
			}
			if ( $index < 257 ) {
				$state = array_merge( $state, array(
					'format' => 2, 'directory' => $index, 'after' => $after,
					'bytes' => $bytes, 'files' => $files, 'failed' => $failed, 'waiting' => $waiting,
					'oldest' => $this->limit_oldest_cache_entries( $oldest ),
				) );
				$saved = update_option( $key, $state, false ) || $state === get_option( $key );
				$this->save_cache_cleanup_result( $saved ? 'partial' : 'error', $processed, $deleted, $failed + ( $saved ? 0 : 1 ) );
				if ( $saved ) {
					$this->schedule_file_cache_cleanup( 60, true );
				}
				return $purge ? $deleted : $processed;
			}

			if ( $purge ) {
				if ( $failed || $waiting ) {
					$retry = array_intersect_key( $clear, array( 'queued_at' => true, 'generation' => true ) );
					update_option( $key, $retry, false );
				} else {
					delete_option( $key );
				}
				delete_option( self::OPTION_CACHE_SWEEP_STATE );
				$this->save_cache_cleanup_result( $failed ? 'error' : ( $waiting ? 'deferred' : 'complete' ), $processed, $deleted, $failed );
				return $deleted;
			}

			$max_bytes   = $this->get_cache_max_mb() * 1024 * 1024;
			$target      = (int) floor( $max_bytes * 0.85 );
			$file_target = (int) floor( self::MAX_CACHE_FILES * 0.85 );
			$over_limit  = $bytes > $max_bytes || $files > self::MAX_CACHE_FILES;
			$removed     = 0;
			$oldest = $this->limit_oldest_cache_entries( $oldest );
			foreach ( $oldest as $entry ) {
				if ( ! $over_limit || ( $bytes <= $target && $files <= $file_target ) || microtime( true ) >= $deadline || $removed >= 500 ) {
					break;
				}
				$file = $dir . $entry['file'];
				$stat = @lstat( $file );
				if ( false !== $stat && (int) $stat['mtime'] === (int) $entry['mtime'] && (int) $stat['size'] === (int) $entry['size'] && ! is_link( dirname( $file ) ) ) {
					if ( $this->remove_unchanged_cache_file( $file, $stat ) ) {
						$bytes -= absint( $entry['size'] );
						$files--;
						$removed++;
					} else {
						$failed++;
					}
				}
			}

			delete_option( self::OPTION_CACHE_SWEEP_STATE );
			$partial = $bytes > $max_bytes || $files > self::MAX_CACHE_FILES;
			if ( $partial && ! $failed ) {
				$this->schedule_file_cache_cleanup( 60, true );
			}
			$this->save_cache_cleanup_result( $failed ? 'error' : ( $partial ? 'partial' : 'complete' ), $processed, $deleted + $removed, $failed );
			return $processed + $removed;
		} finally {
			$this->release_file_cache_cleanup_lock( $lock );
		}
	}


	private function limit_oldest_cache_entries( $entries ) {
		$entries = array_values( array_filter( is_array( $entries ) ? $entries : array(), static function ( $entry ) {
			return is_array( $entry ) && is_string( $entry['file'] ?? null )
				&& preg_match( '#^(?:[a-f0-9]{2}/)?ssvl-[a-f0-9]{32}\.cache$#D', $entry['file'] )
				&& is_numeric( $entry['mtime'] ?? null ) && is_numeric( $entry['size'] ?? null );
		} ) );
		usort( $entries, static function ( $left, $right ) {
			return (int) $left['mtime'] <=> (int) $right['mtime'];
		} );
		return array_slice( $entries, 0, 5000 );
	}


	private function remove_unchanged_cache_file( $file, $before ) {
		clearstatcache( true, $file );
		$after = @lstat( $file );
		if ( false === $after ) {
			return true;
		}
		if ( is_link( $file ) || $before['ino'] !== $after['ino'] || $before['mtime'] !== $after['mtime'] || $before['size'] !== $after['size'] ) {
			return false;
		}
		return @unlink( $file );
	}


	public function get_file_cache_stats( $limit = 5000 ) {
		$dir = $this->file_cache_dir();
		$limit = max( 100, min( 20000, absint( $limit ) ) );
		$stats = array( 'files' => 0, 'bytes' => 0, 'sampled' => false );
		if ( ! is_dir( $dir ) ) {
			return $stats;
		}
		foreach ( $this->get_cache_scan_directories() as $scan_dir ) {
			$handle = @opendir( $scan_dir );
			if ( false === $handle ) {
				continue;
			}
			while ( false !== ( $name = readdir( $handle ) ) ) {
				if ( ! $this->is_cache_payload_filename( $name ) ) {
					continue;
				}
				if ( $stats['files'] >= $limit ) {
					$stats['sampled'] = true;
					break;
				}
				$file = $scan_dir . $name;
				if ( ! is_link( $file ) && is_file( $file ) ) {
					$stats['files']++;
					$stats['bytes'] += absint( @filesize( $file ) );
				}
			}
			closedir( $handle );
			if ( $stats['sampled'] ) {
				break;
			}
		}
		return $stats;
	}


	private function delete_legacy_database_cache_batch( $limit = 5000 ) {
		global $wpdb;

		$limit = max( 100, min( 10000, absint( $limit ) ) );
		$sql   = "
			DELETE FROM {$wpdb->options}
			WHERE option_name LIKE '\\_transient\\_ss\\_islam\\_%' ESCAPE '\\\\'
			   OR option_name LIKE '\\_transient\\_timeout\\_ss\\_islam\\_%' ESCAPE '\\\\'
			LIMIT {$limit}
		";

		$deleted = $wpdb->query( $sql );
		return false === $deleted ? 0 : absint( $deleted );
	}


	private function schedule_legacy_cache_cleanup() {
		return $this->schedule_cache_event( 'shongshoy_islam_cleanup_legacy_transients', 60 );
	}


	public function cleanup_legacy_remote_cache_event() {
		$deleted = $this->delete_legacy_database_cache_batch( 5000 );
		if ( $deleted > 0 ) {
			$this->schedule_cache_event( 'shongshoy_islam_cleanup_legacy_transients', 60 );
		}
	}


	private function get_chapter_limit() {
		return min( 500, max( 20, absint( get_option( self::OPTION_CHAPTER_LIMIT, self::DEFAULT_CHAPTER_LIMIT ) ) ) );
	}


	private function get_reference_group_size() {
		return min( 20, max( 1, absint( get_option( self::OPTION_REFERENCE_GROUP_SIZE, self::DEFAULT_REFERENCE_GROUP_SIZE ) ) ) );
	}


	private function get_tafsir_group_size() {
		return 5;
	}


	private function get_include_single_hadith_sitemap() {
		return (bool) absint( get_option( self::OPTION_INCLUDE_SINGLE_HADITH_SITEMAP, 0 ) );
	}


	private function get_include_single_reference_sitemap() {
		return (bool) absint( get_option( self::OPTION_INCLUDE_SINGLE_REFERENCE_SITEMAP, 0 ) );
	}


	private function value( $array, $key, $default = '' ) {
		return is_array( $array ) && array_key_exists( $key, $array ) && null !== $array[ $key ] ? $array[ $key ] : $default;
	}


	/**
	 * Reject malformed virtual-library paths before they become links or share URLs.
	 * Older datasets used the literal string "null" for optional URL segments.
	 */
	private function is_invalid_virtual_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return true;
		}

		$url  = trim( (string) $url );
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$path = is_string( $path ) ? $path : $url;

		return '' === $url || '#' === $url || (bool) preg_match( '#(?:^|/)(?:null|undefined)(?:/|$)#i', trim( $path, '/' ) );
	}


	private function normalize_virtual_url( $url, $fallback = '' ) {
		if ( ! is_scalar( $url ) ) {
			$url = '';
		}
		if ( ! is_scalar( $fallback ) ) {
			$fallback = '';
		}

		$url      = trim( (string) $url );
		$fallback = trim( (string) $fallback );

		return $this->is_invalid_virtual_url( $url ) ? $fallback : $url;
	}


	/**
	 * Iterate JSONL without creating a second array containing every line.
	 */
	private function iterate_jsonl_lines( $text ) {
		$text   = (string) $text;
		$length = strlen( $text );
		$offset = 0;

		while ( $offset < $length ) {
			$line_end = strpos( $text, "\n", $offset );
			if ( false === $line_end ) {
				$line_end = $length;
			}

			yield substr( $text, $offset, $line_end - $offset );
			$offset = $line_end + 1;
		}
	}


	private function first_value( $sources, $keys, $default = '' ) {
		foreach ( (array) $sources as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			foreach ( (array) $keys as $key ) {
				if ( array_key_exists( $key, $source ) && null !== $source[ $key ] && '' !== $source[ $key ] ) {
					return is_scalar( $source[ $key ] ) ? (string) $source[ $key ] : $default;
				}
			}
		}

		return $default;
	}


	private function trim_words( $text, $count ) {
		return wp_trim_words( wp_strip_all_tags( (string) $text ), $count, '...' );
	}


	private function hadith_collection_display_name( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '';
		}

		$publishers = array(
			'হাদীস একাডেমী',
			'হাদিস একাডেমী',
			'ইসলামিক ফাউন্ডেশন',
			'বাংলাদেশ ইসলামিক সেন্টার',
			'তাওহীদ পাবলিকেশন',
			'আধুনিক প্রকাশনী',
		);

		foreach ( $publishers as $publisher ) {
			$name = str_replace( array( '(' . $publisher . ')', '（' . $publisher . '）', '[' . $publisher . ']' ), '', $name );
		}

		return trim( preg_replace( '/\s{2,}/', ' ', $name ) );
	}


	private function hadith_grade_label( $grade ) {
		$grade = trim( (string) $grade );
		if ( '' === $grade ) {
			return '';
		}

		$grade = trim( preg_replace( '/\s+হাদিস$/u', '', $grade ) );
		$map   = array(
			'সহিহ'       => 'সহিহ (Sahih)',
			'সহীহ'       => 'সহিহ (Sahih)',
			'হাসান'      => 'হাসান (Hasan)',
			'দুর্বল'     => 'দুর্বল (Daif)',
			'যঈফ'        => 'দুর্বল (Daif)',
			'জাল'        => 'জাল (Fabricated)',
			'নির্ণীত নয়' => 'নির্ণীত নয়',
		);

		foreach ( $map as $needle => $label ) {
			if ( 0 === strpos( $grade, $needle ) ) {
				return $label;
			}
		}

		return $grade;
	}


	private function surah_name_bn( $number, $fallback ) {
		$names = array(
			1 => 'আল-ফাতিহা', 2 => 'আল-বাকারা', 3 => 'আলে ইমরান', 4 => 'আন-নিসা', 5 => 'আল-মায়িদা',
			6 => 'আল-আনআম', 7 => 'আল-আরাফ', 8 => 'আল-আনফাল', 9 => 'আত-তাওবা', 10 => 'ইউনুস',
			11 => 'হুদ', 12 => 'ইউসুফ', 13 => 'আর-রাদ', 14 => 'ইবরাহীম', 15 => 'আল-হিজর',
			16 => 'আন-নাহল', 17 => 'আল-ইসরা', 18 => 'আল-কাহফ', 19 => 'মারইয়াম', 20 => 'ত্বহা',
			21 => 'আল-আম্বিয়া', 22 => 'আল-হাজ্জ', 23 => 'আল-মুমিনুন', 24 => 'আন-নূর', 25 => 'আল-ফুরকান',
			26 => 'আশ-শুআরা', 27 => 'আন-নামল', 28 => 'আল-কাসাস', 29 => 'আল-আনকাবুত', 30 => 'আর-রূম',
			31 => 'লুকমান', 32 => 'আস-সাজদা', 33 => 'আল-আহযাব', 34 => 'সাবা', 35 => 'ফাতির',
			36 => 'ইয়া-সীন', 37 => 'আস-সাফফাত', 38 => 'সাদ', 39 => 'আয-যুমার', 40 => 'গাফির',
			41 => 'ফুসসিলাত', 42 => 'আশ-শূরা', 43 => 'আয-যুখরুফ', 44 => 'আদ-দুখান', 45 => 'আল-জাসিয়া',
			46 => 'আল-আহকাফ', 47 => 'মুহাম্মাদ', 48 => 'আল-ফাতহ', 49 => 'আল-হুজুরাত', 50 => 'কাফ',
			51 => 'আয-যারিয়াত', 52 => 'আত-তূর', 53 => 'আন-নাজম', 54 => 'আল-কামার', 55 => 'আর-রহমান',
			56 => 'আল-ওয়াকিয়া', 57 => 'আল-হাদীদ', 58 => 'আল-মুজাদিলা', 59 => 'আল-হাশর', 60 => 'আল-মুমতাহিনা',
			61 => 'আস-সাফ', 62 => 'আল-জুমুআ', 63 => 'আল-মুনাফিকুন', 64 => 'আত-তাগাবুন', 65 => 'আত-তালাক',
			66 => 'আত-তাহরীম', 67 => 'আল-মুলক', 68 => 'আল-কালাম', 69 => 'আল-হাক্কাহ', 70 => 'আল-মাআরিজ',
			71 => 'নূহ', 72 => 'আল-জিন', 73 => 'আল-মুযযাম্মিল', 74 => 'আল-মুদ্দাসসির', 75 => 'আল-কিয়ামাহ',
			76 => 'আল-ইনসান', 77 => 'আল-মুরসালাত', 78 => 'আন-নাবা', 79 => 'আন-নাযিআত', 80 => 'আবাসা',
			81 => 'আত-তাকভীর', 82 => 'আল-ইনফিতার', 83 => 'আল-মুতাফফিফীন', 84 => 'আল-ইনশিকাক', 85 => 'আল-বুরূজ',
			86 => 'আত-তারিক', 87 => 'আল-আলা', 88 => 'আল-গাশিয়াহ', 89 => 'আল-ফাজর', 90 => 'আল-বালাদ',
			91 => 'আশ-শামস', 92 => 'আল-লাইল', 93 => 'আদ-দুহা', 94 => 'আল-ইনশিরাহ', 95 => 'আত-তীন',
			96 => 'আল-আলাক', 97 => 'আল-কদর', 98 => 'আল-বাইয়্যিনাহ', 99 => 'আয-যিলযাল', 100 => 'আল-আদিয়াত',
			101 => 'আল-কারিআহ', 102 => 'আত-তাকাসুর', 103 => 'আল-আসর', 104 => 'আল-হুমাযাহ', 105 => 'আল-ফীল',
			106 => 'কুরাইশ', 107 => 'আল-মাউন', 108 => 'আল-কাওসার', 109 => 'আল-কাফিরুন', 110 => 'আন-নাসর',
			111 => 'আল-মাসাদ', 112 => 'আল-ইখলাস', 113 => 'আল-ফালাক', 114 => 'আন-নাস',
		);
		return isset( $names[ $number ] ) ? $names[ $number ] : $fallback;
	}
}
