<?php
/**
 * Bounded local responsive-image cache for external homepage thumbnails.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

final class Shongshoy_Premium_Home_Image_Cache {
	private const INDEX_OPTION    = 'shongshoy_home_image_cache_index_v1';
	private const QUEUE_OPTION    = 'shongshoy_home_image_cache_queue_v1';
	private const ERRORS_OPTION   = 'shongshoy_home_image_cache_errors_v1';
	private const QUEUE_LOCK      = 'shongshoy_home_image_cache_queue_lock_v1';
	private const WORKER_LOCK     = 'shongshoy_home_image_cache_worker_lock_v1';
	private const BUILD_HOOK      = 'shongshoy_premium_build_home_image_cache';
	private const CLEANUP_HOOK    = 'shongshoy_premium_cleanup_home_image_cache';
	private const CACHE_SUBDIR    = 'shongshoy-home-images';
	private const MAX_SOURCE_BYTES = 8388608;
	private const MAX_PIXELS       = 12000000;
	private const MAX_VARIANT_BYTES = 2097152;
	private const BUILD_RESERVE    = 67108864; // Download, completed variants, and one raster encode.
	private const MAX_ENTRIES      = 64;
	private const MAX_QUEUE        = 64;
	private const MAX_CACHE_BYTES  = 134217728;
	private const FRESH_SECONDS    = 604800;
	private const RETAIN_SECONDS   = 3888000;
	private const FAILURE_SECONDS  = 21600;
	private const MAX_ATTEMPTS     = 2;
	private const BUILD_SECONDS    = 30;

	private static $pending_sources = array();
	private static $shutdown_registered = false;
	private static $locks = array();
	private static $worker_file_lock;
	private static $frontend_variants = array();

	public static function boot() {
		add_filter( 'shongshoy_core_external_image_variants_enabled', array( __CLASS__, 'disable_remote_filename_variants' ), 20 );
		add_filter( 'post_thumbnail_html', array( __CLASS__, 'filter_thumbnail_html' ), 30, 5 );
		add_filter( 'cron_schedules', array( __CLASS__, 'add_weekly_schedule' ) );

		add_action( self::BUILD_HOOK, array( __CLASS__, 'process_queue' ) );
		add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'after_switch_theme', array( __CLASS__, 'ensure_cleanup_schedule' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_cleanup_schedule' ) );
		add_action( 'switch_theme', array( __CLASS__, 'unschedule' ) );

		add_action( 'admin_menu', array( __CLASS__, 'register_admin_page' ) );
		add_action( 'admin_post_shongshoy_refresh_home_image_cache', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_shongshoy_clear_home_image_cache', array( __CLASS__, 'handle_clear' ) );
	}

	public static function enabled() {
		return (bool) apply_filters(
			'shongshoy_premium_home_image_cache_enabled',
			get_theme_mod( 'shongshoy_premium_image_variants_enabled', true )
		);
	}

	public static function add_weekly_schedule( $schedules ) {
		if ( empty( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => 7 * DAY_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'shongshoy-premium' ),
			);
		}
		return $schedules;
	}

	public static function disable_remote_filename_variants( $enabled ) {
		return self::enabled() && self::is_home_surface() ? false : $enabled;
	}

	public static function filter_thumbnail_html( $html, $post_id, $thumb_id, $size, $attr ) {
		unset( $thumb_id, $size, $attr );

		if ( false === strpos( (string) $html, 'shongshoy-core-ext-fi' ) || ! ( self::is_home_surface() || is_search() || is_category() || is_tag() ) || ! self::enabled() ) {
			return $html;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password
			|| is_preview() || is_customize_preview() || ( is_multisite() && ms_is_switched() ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );
		if ( ! $processor->next_tag( 'img' ) ) {
			return $html;
		}

		$source = self::sanitize_source_url( $processor->get_attribute( 'src' ) );
		if ( ! $source ) {
			return $html;
		}

		// Avoid publishing publicly cached copies of signed asset URLs.
		$query = wp_parse_url( $source, PHP_URL_QUERY );
		if ( $query && preg_match( '/(?:^|&)(?:x-amz-[^&=]+|x-goog-[^&=]+|signature|token|key-pair-id)=/i', rawurldecode( $query ) ) ) {
			return $html;
		}

		$index = self::get_array_option( self::INDEX_OPTION );
		$key   = self::source_key( $source );
		$entry = isset( $index[ $key ] ) && is_array( $index[ $key ] ) ? $index[ $key ] : array();
		$variants = self::$frontend_variants[ $key ] ??= self::available_variants( $entry );

		if ( ! $variants ) {
			if ( self::is_home_surface() ) self::queue_source( $source );
			return $html;
		}

		$width_signature = hash( 'sha256', implode( ',', self::variant_widths() ) );
		$is_stale = empty( $entry['refreshed'] ) || ( time() - absint( $entry['refreshed'] ) ) > self::FRESH_SECONDS;
		if ( self::is_home_surface() && ( $is_stale || empty( $entry['width_signature'] ) || ! hash_equals( $width_signature, (string) $entry['width_signature'] ) ) ) {
			self::queue_source( $source );
		}

		$target_width = absint( $processor->get_attribute( 'data-ss-target-width' ) );
		$primary      = self::select_primary_variant( $variants, $target_width );
		if ( ! $primary ) {
			return $html;
		}

		$srcset = self::build_srcset( $variants, $target_width );
		$processor->set_attribute( 'data-sj-original', $source );
		$processor->set_attribute( 'src', $primary['url'] );
		if ( ! empty( $primary['height'] ) && ! empty( $primary['width'] ) ) {
			$processor->set_attribute( 'width', absint( $primary['width'] ) );
			$processor->set_attribute( 'height', absint( $primary['height'] ) );
		}
		if ( $srcset ) {
			$processor->set_attribute( 'srcset', $srcset );
		}
		$processor->set_attribute( 'data-ss-local-cache', '1' );

		return $processor->get_updated_html();
	}

	private static function is_home_surface() {
		if ( function_exists( 'shongshoy_premium_is_home_surface' ) ) {
			return (bool) shongshoy_premium_is_home_surface();
		}
		return is_front_page() || is_home();
	}

	private static function sanitize_source_url( $url ) {
		$url = esc_url_raw( is_string( $url ) ? trim( $url ) : '' );
		if ( ! $url || strlen( $url ) > 2048 ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] )
			|| ( isset( $parts['port'] ) && ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 ) !== $parts['port'] )
			|| ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*$/iD', $parts['host'] )
			|| preg_match( '/^i[0-9]\.wp\.com$/iD', $parts['host'] )
			|| str_starts_with( $parts['path'] ?? '', '/cdn-cgi/image/' ) ) {
			return '';
		}
		return $url;
	}

	private static function source_key( $url ) {
		return hash( 'sha256', (string) $url );
	}

	public static function variant_widths() {
		$value = function_exists( 'shongshoy_premium_sanitize_width_list' )
			? shongshoy_premium_sanitize_width_list( get_theme_mod( 'shongshoy_premium_image_variant_widths', '320,480,640,960' ) )
			: '320,480,640,960';
		$widths = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $value ) ) ) ) );
		$widths = array_values(
			array_filter(
				$widths,
				static function ( $width ) {
					return $width >= 120 && $width <= 2400;
				}
			)
		);
		sort( $widths, SORT_NUMERIC );
		return $widths ?: array( 320, 480, 640, 960 );
	}

	private static function queue_source( $source ) {
		if ( ! function_exists( 'curl_init' ) || ! extension_loaded( 'gd' ) || count( self::$pending_sources ) >= self::MAX_QUEUE ) {
			return;
		}
		self::$pending_sources[ self::source_key( $source ) ] = $source;
		if ( ! self::$shutdown_registered ) {
			self::$shutdown_registered = true;
			add_action( 'shutdown', array( __CLASS__, 'flush_pending_sources' ), 5 );
		}
	}

	public static function flush_pending_sources( $force = false ) {
		if ( ! self::$pending_sources ) {
			return;
		}

		// Avoid taking a database lock on each cache miss already queued or cooling down.
		$pending = self::$pending_sources;
		if ( ! $force ) {
			$pending = array_diff_key( $pending, self::recent_errors( self::get_array_option( self::ERRORS_OPTION ) ) );
			if ( wp_next_scheduled( self::BUILD_HOOK ) ) {
				$pending = array_diff_key( $pending, self::get_array_option( self::QUEUE_OPTION ) );
			}
		}
		if ( ! $pending || ! ( $lock = self::acquire_lock( self::QUEUE_LOCK, 1 ) ) ) {
			return;
		}

		try {
			$queue  = self::read_locked_option( self::QUEUE_OPTION );
			$errors = self::read_locked_option( self::ERRORS_OPTION );
			if ( $force ) {
				self::save_array_option( self::ERRORS_OPTION, array_diff_key( $errors, $pending ) );
			} else {
				$pending = array_diff_key( $pending, self::recent_errors( $errors ) );
			}
			$available = max( 0, self::MAX_QUEUE - count( $queue ) );
			$added = array_slice( array_diff_key( $pending, $queue ), 0, $available, true );
			if ( $added && ! self::save_array_option( self::QUEUE_OPTION, $queue + $added ) ) {
				return;
			}
			if ( $queue || $added ) {
				self::schedule_worker( 10 );
				self::schedule_cleanup();
			}
			self::$pending_sources = array();
		} finally {
			self::release_lock( self::QUEUE_LOCK, $lock );
		}
	}

	/** Call with the queue lock held so producers agree on one pending event. */
	private static function schedule_worker( $delay ) {
		if ( ! wp_next_scheduled( self::BUILD_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::BUILD_HOOK );
		}
	}

	public static function process_queue() {
		if ( ! self::enabled() || ! ( $worker = self::acquire_lock( self::WORKER_LOCK, 0 ) ) ) {
			return;
		}

		try {
			$lock = self::acquire_lock( self::QUEUE_LOCK, 1 );
			if ( ! $lock ) {
				return;
			}
			try {
				$queue = self::read_locked_option( self::QUEUE_OPTION );
				$key = array_key_first( $queue );
				if ( null === $key ) {
					return;
				}

				// Leave the entry in the queue until its result has been stored.
				self::schedule_worker( self::BUILD_SECONDS + 15 );
				$item = $queue[ $key ];
				$source = is_array( $item ) ? ( $item['source'] ?? '' ) : $item;
				$attempts = is_array( $item ) ? absint( $item['attempts'] ?? 0 ) : 0;
				$queue[ $key ] = array( 'source' => $source, 'attempts' => $attempts + 1 );
				if ( ! self::owns_lock( self::QUEUE_LOCK, $lock ) || ! self::save_array_option( self::QUEUE_OPTION, $queue ) ) {
					return;
				}
			} finally {
				self::release_lock( self::QUEUE_LOCK, $lock );
			}

			try {
				if ( $attempts >= self::MAX_ATTEMPTS || self::sanitize_source_url( $source ) !== $source || ! $source || self::source_key( $source ) !== $key ) {
					$result = new WP_Error( 'invalid_job', __( 'The cache job expired or contains an invalid source.', 'shongshoy-premium' ) );
				} else {
					$result = self::generate_variants( $source, $key, $worker );
				}
			} catch ( Throwable $error ) {
				$result = new WP_Error( 'image_processing', __( 'The image editor stopped before processing completed.', 'shongshoy-premium' ) );
			}

			$lock = self::acquire_lock( self::QUEUE_LOCK, 1 );
			if ( ! $lock ) {
				return;
			}
			try {
				if ( ! self::owns_lock( self::WORKER_LOCK, $worker ) ) {
					return;
				}
				$queue = self::read_locked_option( self::QUEUE_OPTION );
				if ( ! is_wp_error( $result ) ) {
					$index = self::read_locked_option( self::INDEX_OPTION );
					$index[ $key ] = $result;
					if ( ! self::save_array_option( self::INDEX_OPTION, $index ) ) {
						return;
					}
					self::clear_error( $key );
					unset( $queue[ $key ] );
				} elseif ( $attempts + 1 >= self::MAX_ATTEMPTS || 'invalid_job' === $result->get_error_code() ) {
					self::record_error( $key, $source, $result->get_error_message() );
					unset( $queue[ $key ] );
				} else {
					// Put a retry behind other images.
					$item = $queue[ $key ];
					unset( $queue[ $key ] );
					$queue[ $key ] = $item;
				}
				if ( self::save_array_option( self::QUEUE_OPTION, $queue ) && ! $queue ) {
					wp_clear_scheduled_hook( self::BUILD_HOOK );
				}
			} finally {
				self::release_lock( self::QUEUE_LOCK, $lock );
			}
		} finally {
			self::release_lock( self::WORKER_LOCK, $worker );
		}
	}

	private static function generate_variants( $source, $key, $worker ) {
		$deadline = microtime( true ) + self::BUILD_SECONDS;
		$storage = self::storage();
		if ( is_wp_error( $storage ) ) {
			return $storage;
		}
		// Count orphaned and legacy files too. Every build reserves its maximum output.
		if ( ! self::prune( $storage, self::MAX_CACHE_BYTES - self::BUILD_RESERVE, $key, $worker ) ) {
			return new WP_Error( 'cache_capacity', __( 'The homepage image cache does not have enough free space.', 'shongshoy-premium' ) );
		}
		$directory = self::source_directory( $storage, $key, true );
		if ( ! $directory || ! is_writable( $directory ) ) {
			return new WP_Error( 'cache_directory', __( 'The homepage image cache directory is not writable.', 'shongshoy-premium' ) );
		}

		$temp_file = $directory . '/' . $worker . '.download';
		$download = self::download_source( $source, $temp_file, $deadline );
		if ( is_wp_error( $download ) ) {
			self::remove_empty_source_dirs( $directory );
			return $download;
		}

		try {
			// GD decodes a single raster frame with predictable pixel memory use.
			$gd_only = static fn() => array( 'WP_Image_Editor_GD' );
			add_filter( 'wp_image_editors', $gd_only, PHP_INT_MAX );
			$current_limit = static fn() => ini_get( 'memory_limit' );
			add_filter( 'image_memory_limit', $current_limit, PHP_INT_MAX );
			try {
				$editor = wp_get_image_editor( $download['file'] );
				// Palette PNGs cannot be encoded directly as WebP by GD.
				$output_mime = 'image/png' !== $download['mime'] && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) )
					? 'image/webp'
					: $download['mime'];
			} finally {
				remove_filter( 'wp_image_editors', $gd_only, PHP_INT_MAX );
				remove_filter( 'image_memory_limit', $current_limit, PHP_INT_MAX );
			}
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			$source_width  = $download['width'];
			$source_height = $download['height'];
			$requested = self::variant_widths();
			// Preserve Customizer presets while limiting conversion work per job.
			$widths = array_slice( $requested, 0, 5 );
			$widths[] = end( $requested );
			$widths = array_unique( array_map( static fn( $width ) => min( $source_width, $width ), $widths ) );
			rsort( $widths, SORT_NUMERIC );

			$extension = self::extension_for_mime( $output_mime );
			$editor->set_quality( 76 );
			$current_width = $source_width;
			$variants = array();
			// Keep public URLs stable for already-cached HTML.
			foreach ( $widths as $width ) {
				if ( microtime( true ) >= $deadline ) {
					break;
				}
				clearstatcache( true, $download['file'] );
				if ( is_link( $download['file'] ) || ! is_file( $download['file'] ) || ! is_readable( $download['file'] ) ) {
					return new WP_Error( 'image_source', __( 'The temporary source image is no longer available.', 'shongshoy-premium' ) );
				}
				if ( $width < $current_width ) {
					$resized = $editor->resize( $width, null, false );
					if ( is_wp_error( $resized ) ) {
						continue;
					}
					$current_width = $editor->get_size()['width'];
				}

				$final = $directory . '/' . $current_width . '.' . $extension;
				$stage = $directory . '/' . $current_width . '.' . $worker . '.building.' . $extension;
				if ( is_link( $stage ) || file_exists( $stage ) || is_link( $final ) || ( file_exists( $final ) && ! is_file( $final ) ) ) {
					return new WP_Error( 'image_write', __( 'The cache could not write an image variant.', 'shongshoy-premium' ) );
				}
				try {
					// GD save() adopts its output path. Save a shallow copy so the next
					// resize reads WebP metadata from the download, not the renamed stage.
					$saved = ( clone $editor )->save( $stage, $output_mime );
					clearstatcache( true, $stage );
					if ( ! is_array( $saved ) || ( $saved['path'] ?? '' ) !== $stage || ( $saved['mime-type'] ?? '' ) !== $output_mime
						|| ( $saved['width'] ?? 0 ) !== $current_width || ( $saved['height'] ?? 0 ) !== $editor->get_size()['height']
						|| is_link( $stage ) || ! is_file( $stage ) || ! is_readable( $stage ) ) {
						return new WP_Error( 'image_write', __( 'The cache could not write an image variant.', 'shongshoy-premium' ) );
					}

					$bytes = filesize( $stage );
					if ( ! $bytes || $bytes > self::MAX_VARIANT_BYTES || microtime( true ) >= $deadline
						|| ! self::owns_lock( self::WORKER_LOCK, $worker ) || is_link( $final ) || ! rename( $stage, $final ) ) {
						return new WP_Error( 'image_publish', __( 'The cache could not publish an image variant within its limits.', 'shongshoy-premium' ) );
					}
				} finally {
					if ( ! is_link( $stage ) && is_file( $stage ) ) {
						unlink( $stage );
					}
				}

				$relative = substr( $final, strlen( trailingslashit( $storage['dir'] ) ) );
				$variants[ $current_width ] = array(
					'width'  => $current_width,
					'height' => $saved['height'],
					'file'   => $relative,
					'bytes'  => $bytes,
				);
			}
			if ( ! $variants ) {
				return new WP_Error( 'variant_generation', __( 'WordPress could not generate an optimized image variant within the cache limits.', 'shongshoy-premium' ) );
			}
			ksort( $variants, SORT_NUMERIC );

			return array(
				'source'          => $source,
				'refreshed'       => time(),
				'source_width'    => $source_width,
				'source_height'   => $source_height,
				'width_signature' => hash( 'sha256', implode( ',', $requested ) ),
				'variants'        => $variants,
			);
		} finally {
			if ( ! is_link( $download['file'] ) && is_file( $download['file'] ) ) {
				unlink( $download['file'] );
			}
			if ( empty( $variants ) ) {
				self::remove_empty_source_dirs( $directory );
			}
		}
	}

	private static function remove_empty_source_dirs( $directory ) {
		foreach ( array( $directory, dirname( $directory ) ) as $path ) {
			if ( is_link( $path ) || ! is_dir( $path ) || ! is_readable( $path )
				|| array( '.', '..' ) !== scandir( $path ) || ! rmdir( $path ) ) {
				break;
			}
		}
	}

	private static function download_source( $source, $temp_file, $deadline ) {
		if ( ! function_exists( 'curl_init' ) || ! extension_loaded( 'gd' ) ) {
			return new WP_Error( 'image_transport', __( 'The image cache requires the PHP cURL and GD extensions.', 'shongshoy-premium' ) );
		}

		$keep = false;
		try {
			$response = self::fetch_public_image( $source, $temp_file, min( $deadline, microtime( true ) + 10 ) );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$dimensions = @getimagesize( $temp_file );
			$allowed = array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' );
			if ( ! $dimensions || ! in_array( $dimensions['mime'], $allowed, true ) ) {
				return new WP_Error( 'image_mime', __( 'The downloaded file is not a supported raster image.', 'shongshoy-premium' ) );
			}
			list( $width, $height ) = $dimensions;
			$pixels = $width * $height;
			$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
			$memory_budget = $memory_limit > 0 ? min( $memory_limit, 192 * 1024 * 1024 ) : 192 * 1024 * 1024;
			if ( ! $width || ! $height || $width > 8000 || $height > 8000 || $pixels > self::MAX_PIXELS
				|| $pixels * 12 + memory_get_usage( true ) + 8 * 1024 * 1024 > $memory_budget ) {
				return new WP_Error( 'image_dimensions', __( 'The image exceeds the cache dimensions or memory budget.', 'shongshoy-premium' ) );
			}

			$keep = true;
			return array( 'file' => $temp_file, 'mime' => $dimensions['mime'], 'width' => $width, 'height' => $height );
		} finally {
			if ( ! $keep ) {
				@unlink( $temp_file );
			}
		}
	}

	/** Pin the connection to the validated public IPv4 address at every redirect. */
	private static function fetch_public_image( $url, $path, $deadline ) {
		$http = new WP_Http();
		$proxy = new WP_HTTP_Proxy();
		for ( $redirects = 0; $redirects <= 2; ++$redirects ) {
			if ( self::sanitize_source_url( $url ) !== $url || $http->block_request( $url )
				|| ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) ) {
				break;
			}
			$host = wp_parse_url( $url, PHP_URL_HOST );
			$ip = gethostbyname( $host );
			if ( ! self::is_public_ip( $ip ) ) {
				break;
			}
			$remaining = (int) ( 1000 * ( $deadline - microtime( true ) ) );
			if ( $remaining < 1 ) {
				break;
			}
			$port = 'https' === strtolower( wp_parse_url( $url, PHP_URL_SCHEME ) ) ? 443 : 80;
			$file = @fopen( $path, 0 === $redirects ? 'xb' : 'wb' );
			if ( ! $file ) {
				break;
			}
			$curl = curl_init( $url );
			if ( ! $curl ) {
				fclose( $file );
				break;
			}
			$bytes = 0;
			$location = '';
			try {
				$options = array(
					CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
					CURLOPT_PROXY => '',
					CURLOPT_RESOLVE => array( "$host:$port:$ip" ),
					CURLOPT_FOLLOWLOCATION => false,
					CURLOPT_TIMEOUT_MS => $remaining,
					CURLOPT_CONNECTTIMEOUT_MS => min( $remaining, 3000 ),
					CURLOPT_SSL_VERIFYPEER => true,
					CURLOPT_SSL_VERIFYHOST => 2,
					CURLOPT_HTTPHEADER => array( 'Accept: image/avif,image/webp,image/jpeg,image/png' ),
					CURLOPT_USERAGENT => 'Shongshoy-Premium-Image-Cache/' . SHONGSHOY_EDITION_VERSION,
					CURLOPT_HEADERFUNCTION => static function ( $handle, $header ) use ( &$location ) {
						if ( 0 === stripos( $header, 'Location:' ) ) {
							$location = trim( substr( $header, 9 ) );
						}
						return strlen( $header );
					},
					CURLOPT_WRITEFUNCTION => static function ( $handle, $chunk ) use ( $file, &$bytes ) {
						$bytes += strlen( $chunk );
						return $bytes <= self::MAX_SOURCE_BYTES ? (int) fwrite( $file, $chunk ) : 0;
					},
					);
				if ( defined( 'CURLOPT_PROTOCOLS_STR' ) ) {
					$options[ CURLOPT_PROTOCOLS_STR ] = 'http,https';
				} else {
					$options[ CURLOPT_PROTOCOLS ] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
				}
				$success = curl_setopt_array( $curl, $options ) && curl_exec( $curl );
				$status  = curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
			} finally {
				unset( $curl );
				fclose( $file );
			}
			if ( ! $success ) {
				break;
			}
			if ( 200 === $status && $bytes > 0 ) {
				return true;
			}
			if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) || ! $location ) {
				break;
			}
			$next = WP_Http::make_absolute_url( $location, $url );
			if ( 443 === $port && 'https' !== strtolower( (string) wp_parse_url( $next, PHP_URL_SCHEME ) ) ) {
				break;
			}
			$url = $next;
		}
		return new WP_Error( 'image_download', __( 'The external image could not be downloaded safely within the cache limits.', 'shongshoy-premium' ) );
	}

	private static function is_public_ip( $ip ) {
		if ( defined( 'FILTER_FLAG_GLOBAL_RANGE' ) ) {
			return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE ) && (int) $ip < 224;
		}
		// PHP 8.1 lacks FILTER_FLAG_GLOBAL_RANGE.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		list( $first, $second, $third ) = array_map( 'intval', explode( '.', $ip ) );
		return ! (
			$first >= 224
			|| ( 100 === $first && $second >= 64 && $second <= 127 )
			|| ( 192 === $first && ( ( 0 === $second && in_array( $third, array( 0, 2 ), true ) ) || ( 88 === $second && 99 === $third ) ) )
			|| ( 198 === $first && ( in_array( $second, array( 18, 19 ), true ) || ( 51 === $second && 100 === $third ) ) )
			|| ( 203 === $first && 0 === $second && 113 === $third )
		);
	}

	private static function extension_for_mime( $mime ) {
		$map = array(
			'image/webp' => 'webp',
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/avif' => 'avif',
		);
		return isset( $map[ $mime ] ) ? $map[ $mime ] : '';
	}

	private static function storage() {
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return new WP_Error( 'uploads_directory', __( 'The WordPress uploads directory is unavailable.', 'shongshoy-premium' ) );
		}

		$dir = trailingslashit( $uploads['basedir'] ) . self::CACHE_SUBDIR;
		$url = trailingslashit( $uploads['baseurl'] ) . self::CACHE_SUBDIR;
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$content_dir = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
			$upload_dir  = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );
			if ( str_starts_with( $upload_dir, $content_dir ) ) {
				$relative = trim( substr( $upload_dir, strlen( $content_dir ) ), '/' );
				$url      = trailingslashit( content_url( $relative ) ) . self::CACHE_SUBDIR;
			}
		}

		return array( 'dir' => $dir, 'url' => $url );
	}

	private static function source_directory( $storage, $key, $create = false ) {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $key ) ) {
			return '';
		}
		$root = $storage['dir'];
		$prefix = $root . '/' . substr( $key, 0, 2 );
		$directory = $prefix . '/' . $key;
		if ( is_link( $root ) || is_link( $prefix ) || is_link( $directory ) ) {
			return '';
		}
		if ( $create && ! wp_mkdir_p( $directory ) ) {
			return '';
		}
		return is_dir( $directory ) ? $directory : '';
	}

	private static function available_variants( $entry ) {
		$variants = $entry['variants'] ?? array();
		if ( ! is_array( $variants ) || ! $variants ) {
			return array();
		}
		$storage = self::storage();
		if ( is_wp_error( $storage ) ) {
			return array();
		}

		$available = array();
		foreach ( $variants as $variant ) {
			$relative = $variant['file'] ?? '';
			if ( ! is_string( $relative ) || ! preg_match( '#^([a-f0-9]{2})/([a-f0-9]{64})/([0-9]+)\.(webp|jpe?g|png|avif)$#D', $relative, $parts )
				|| ! str_starts_with( $parts[2], $parts[1] ) || ! self::source_directory( $storage, $parts[2] ) ) {
				continue;
			}
			$path = trailingslashit( $storage['dir'] ) . $relative;
			if ( ! is_link( $path ) && is_file( $path ) && @filesize( $path ) > 0 ) {
				$variant['url'] = trailingslashit( $storage['url'] ) . $relative;
				$available[ (int) $parts[3] ] = $variant;
			}
		}
		ksort( $available, SORT_NUMERIC );
		return $available;
	}

	private static function select_primary_variant( $variants, $target_width ) {
		if ( ! $variants ) {
			return array();
		}
		$target_width = $target_width ?: 640;
		foreach ( $variants as $width => $variant ) {
			if ( $width >= $target_width ) {
				return $variant;
			}
		}
		return end( $variants );
	}

	private static function build_srcset( $variants, $target_width ) {
		$limit  = $target_width ? max( 480, $target_width * 2 ) : 2400;
		$srcset = array();
		foreach ( $variants as $width => $variant ) {
			if ( $width <= $limit && ! empty( $variant['url'] ) ) {
				$srcset[] = esc_url_raw( $variant['url'] ) . ' ' . absint( $width ) . 'w';
			}
		}
		if ( ! $srcset ) {
			$variant = reset( $variants );
			if ( $variant && ! empty( $variant['url'] ) ) {
				$srcset[] = esc_url_raw( $variant['url'] ) . ' ' . absint( $variant['width'] ) . 'w';
			}
		}
		return implode( ', ', $srcset );
	}

	public static function ensure_cleanup_schedule() {
		if ( ! self::enabled() || ! ( $lock = self::acquire_lock( self::QUEUE_LOCK, 0 ) ) ) {
			return;
		}
		try {
			self::schedule_cleanup();
			if ( self::read_locked_option( self::QUEUE_OPTION ) ) {
				self::schedule_worker( 10 );
			}
		} finally {
			self::release_lock( self::QUEUE_LOCK, $lock );
		}
	}

	private static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::CLEANUP_HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::BUILD_HOOK );
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}

	public static function cleanup() {
		if ( ! ( $worker = self::acquire_lock( self::WORKER_LOCK, 0 ) ) ) {
			return;
		}

		try {
			$storage = self::storage();
			if ( ! is_wp_error( $storage ) ) {
				self::prune( $storage, self::MAX_CACHE_BYTES, '', $worker );
			}
		} finally {
			self::release_lock( self::WORKER_LOCK, $worker );
		}
		self::ensure_cleanup_schedule();
	}

	/** Visit only this cache's fixed, validated directory and filename layout. */
	private static function cache_files( $storage ) {
		$root = $storage['dir'];
		if ( is_link( $root ) || ! is_dir( $root ) ) {
			return array();
		}
		$files = array();
		$visited = 0;
		try {
			$prefixes = new DirectoryIterator( $root );
		} catch ( UnexpectedValueException $error ) {
			return null;
		}
		foreach ( $prefixes as $prefix ) {
			if ( ++$visited > 8192 ) {
				return null;
			}
			if ( $prefix->isLink() || ! $prefix->isDir() || ! preg_match( '/^[a-f0-9]{2}$/D', $prefix->getFilename() ) ) {
				continue;
			}
			if ( ! $prefix->isReadable() ) {
				return null;
			}
			foreach ( new DirectoryIterator( $prefix->getPathname() ) as $source ) {
				if ( ++$visited > 8192 ) {
					return null;
				}
				$key = $source->getFilename();
				$directory = self::source_directory( $storage, $key );
				if ( ! $directory || $directory !== $source->getPathname() ) {
					continue;
				}
				if ( ! $source->isReadable() ) {
					return null;
				}
				foreach ( new DirectoryIterator( $directory ) as $item ) {
					if ( ++$visited > 8192 ) {
						return null;
					}
					$name = $item->getFilename();
					if ( $item->isLink() || ! $item->isFile()
						|| ! preg_match( '/^(?:[a-f0-9]{32}\.download|[0-9]+(?:\.(?:[a-f0-9]{32}\.)?building)?\.(?:webp|jpe?g|png|avif))$/D', $name ) ) {
						continue;
					}
					$relative = substr( $key, 0, 2 ) . '/' . $key . '/' . $name;
					$files[ $relative ] = array( 'key' => $key, 'bytes' => $item->getSize(), 'time' => $item->getMTime() );
				}
			}
		}
		return $files;
	}

	private static function prune( $storage, $budget, $building, $worker ) {
		$files = self::cache_files( $storage );
		if ( null === $files ) {
			return false;
		}

		$index = self::read_locked_option( self::INDEX_OPTION );
		$usage = array_sum( array_column( $files, 'bytes' ) );
		$unpruned = $index;
		$known = array();
		$oldest = time() - self::RETAIN_SECONDS;
		foreach ( $index as $key => $entry ) {
			if ( $key !== $building && ( $entry['refreshed'] ?? 0 ) < $oldest ) {
				unset( $index[ $key ] );
				continue;
			}
			foreach ( $entry['variants'] ?? array() as $variant ) {
				if ( isset( $variant['file'] ) && is_string( $variant['file'] ) ) {
					$known[ $variant['file'] ] = true;
				}
			}
		}

		foreach ( $files as $relative => $file ) {
			if ( ! isset( $known[ $relative ] ) && $file['time'] < ( time() - DAY_IN_SECONDS )
				&& self::remove_cached_file( $storage, $relative ) ) {
				$usage -= $file['bytes'];
				unset( $files[ $relative ] );
			}
		}

		$by_age = $index;
		uasort( $by_age, static fn( $left, $right ) => ( $left['refreshed'] ?? 0 ) <=> ( $right['refreshed'] ?? 0 ) );
		$max_entries = self::MAX_ENTRIES - ( $building && ! isset( $index[ $building ] ) ? 1 : 0 );
		$evicted = array();
		foreach ( array_keys( $by_age ) as $key ) {
			if ( count( $index ) <= $max_entries && $usage <= $budget ) {
				break;
			}
			if ( $key === $building ) {
				continue;
			}
			foreach ( $files as $relative => $file ) {
				if ( $file['key'] === $key ) {
					$usage -= $file['bytes'];
					$evicted[ $relative ] = $file;
				}
			}
			unset( $index[ $key ] );
		}

		if ( ! self::owns_lock( self::WORKER_LOCK, $worker ) || ( $index !== $unpruned && ! self::save_array_option( self::INDEX_OPTION, $index ) ) ) {
			return false;
		}
		foreach ( $evicted as $relative => $file ) {
			if ( ! self::remove_cached_file( $storage, $relative ) ) {
				$usage += $file['bytes'];
			}
		}
		return $usage <= $budget;
	}

	private static function remove_cached_file( $storage, $relative ) {
		$path = $storage['dir'] . '/' . $relative;
		if ( ! @unlink( $path ) ) {
			return false;
		}
		@rmdir( dirname( $path ) );
		@rmdir( dirname( $path, 2 ) );
		return true;
	}

	/** A session lock expires on disconnect. Never steal it from a live session. */
	private static function acquire_lock( $name, $wait ) {
		global $wpdb;
		if ( isset( self::$locks[ $name ] ) ) {
			return '';
		}
		$token = bin2hex( random_bytes( 16 ) );
		$db_lock = 'sshp:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->options . ':' . $name ), 0, 59 );
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT IF(GET_LOCK(%s, %d) = 1, CONNECTION_ID(), NULL)', $db_lock, $wait ) );
		if ( ! $owner ) {
			return '';
		}
		self::$locks[ $name ] = array( 'token' => $token, 'name' => $db_lock, 'connection' => $owner );
		if ( self::WORKER_LOCK === $name && ! self::lock_worker_storage() ) {
			self::release_lock( $name, $token );
			return '';
		}
		return $token;
	}

	private static function lock_worker_storage() {
		$storage = self::storage();
		if ( is_wp_error( $storage ) || is_link( $storage['dir'] ) || ! wp_mkdir_p( $storage['dir'] ) ) {
			return false;
		}
		$path = $storage['dir'] . '/.worker.lock';
		$handle = is_link( $path ) ? false : @fopen( $path, 'c' );
		if ( ! $handle ) {
			return false;
		}
		if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			fclose( $handle );
			return false;
		}
		self::$worker_file_lock = $handle;
		return true;
	}

	private static function owns_lock( $name, $token ) {
		global $wpdb;
		$lock = self::$locks[ $name ] ?? array();
		return ( $lock['token'] ?? '' ) === $token
			&& (string) $lock['connection'] === (string) $wpdb->get_var(
				$wpdb->prepare( 'SELECT IF(IS_USED_LOCK(%s) = CONNECTION_ID(), CONNECTION_ID(), NULL)', $lock['name'] )
			);
	}

	private static function release_lock( $name, $token ) {
		global $wpdb;
		$lock = self::$locks[ $name ] ?? array();
		if ( ( $lock['token'] ?? '' ) !== $token ) {
			return;
		}
		if ( self::WORKER_LOCK === $name && is_resource( self::$worker_file_lock ) ) {
			fclose( self::$worker_file_lock );
			self::$worker_file_lock = null;
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT IF(CONNECTION_ID() = %d, RELEASE_LOCK(%s), NULL)', $lock['connection'], $lock['name'] ) );
		unset( self::$locks[ $name ] );
	}

	private static function get_array_option( $name ) {
		$value = get_option( $name, array() );
		return is_array( $value ) ? $value : array();
	}

	private static function read_locked_option( $name ) {
		global $wpdb;
		$value = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
		return is_array( $value ) ? $value : array();
	}

	private static function save_array_option( $name, $value ) {
		global $wpdb;
		$lock_name = self::INDEX_OPTION === $name ? self::WORKER_LOCK : self::QUEUE_LOCK;
		$lock = self::$locks[ $lock_name ] ?? array();
		if ( ! $lock ) {
			return false;
		}
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
				 SELECT %s, %s, 'no' WHERE CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = CONNECTION_ID()
				 ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = 'no'",
				$name,
				maybe_serialize( $value ),
				$lock['connection'],
				$lock['name']
			)
		);
		if ( false === $result || ( 0 === $result && ! self::owns_lock( $lock_name, $lock['token'] ) ) ) {
			return false;
		}
		if ( $result ) {
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return true;
	}

	private static function recent_errors( $errors ) {
		return array_filter( $errors, static fn( $error ) => ( $error['time'] ?? 0 ) > time() - self::FAILURE_SECONDS );
	}

	private static function record_error( $key, $source, $message ) {
		$errors = self::recent_errors( self::read_locked_option( self::ERRORS_OPTION ) );
		unset( $errors[ $key ] );
		$errors[ $key ] = array(
			'source'  => is_string( $source ) ? (string) strtok( substr( $source, 0, 2048 ), '?' ) : '',
			'message' => sanitize_text_field( $message ),
			'time'    => time(),
		);
		self::save_array_option( self::ERRORS_OPTION, array_slice( $errors, -self::MAX_QUEUE, null, true ) );
	}

	private static function clear_error( $key ) {
		$errors = self::read_locked_option( self::ERRORS_OPTION );
		if ( isset( $errors[ $key ] ) ) {
			unset( $errors[ $key ] );
			self::save_array_option( self::ERRORS_OPTION, $errors );
		}
	}

	public static function register_admin_page() {
		add_theme_page(
			__( 'Homepage Image Cache', 'shongshoy-premium' ),
			__( 'Homepage Image Cache', 'shongshoy-premium' ),
			'manage_options',
			'shongshoy-home-image-cache',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$index  = self::get_array_option( self::INDEX_OPTION );
		$queue  = self::get_array_option( self::QUEUE_OPTION );
		$errors = self::get_array_option( self::ERRORS_OPTION );
		$storage = self::storage();
		$files = is_wp_error( $storage ) ? array() : self::cache_files( $storage );
		$bytes = array_sum( array_column( $files ?? array(), 'bytes' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Homepage Image Cache', 'shongshoy-premium' ); ?></h1>
			<p><?php esc_html_e( 'External homepage thumbnails are downloaded and resized one at a time in the background. Until a verified local copy exists, the original image remains in use.', 'shongshoy-premium' ); ?></p>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
					<tr><th><?php esc_html_e( 'Cached source images', 'shongshoy-premium' ); ?></th><td><?php echo esc_html( number_format_i18n( count( $index ) ) ); ?> / <?php echo esc_html( self::MAX_ENTRIES ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Pending images', 'shongshoy-premium' ); ?></th><td><?php echo esc_html( number_format_i18n( count( $queue ) ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Disk usage', 'shongshoy-premium' ); ?></th><td><?php echo esc_html( size_format( $bytes, 1 ) ); ?> / <?php echo esc_html( size_format( self::MAX_CACHE_BYTES, 0 ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Generated widths', 'shongshoy-premium' ); ?></th><td><?php echo esc_html( implode( ', ', self::variant_widths() ) ); ?> px</td></tr>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-top:1em">
				<input type="hidden" name="action" value="shongshoy_refresh_home_image_cache">
				<?php wp_nonce_field( 'shongshoy_refresh_home_image_cache' ); ?>
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Refresh cached images', 'shongshoy-premium' ); ?></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-top:1em">
				<input type="hidden" name="action" value="shongshoy_clear_home_image_cache">
				<?php wp_nonce_field( 'shongshoy_clear_home_image_cache' ); ?>
				<button class="button" type="submit" onclick="return confirm('<?php echo esc_js( __( 'Delete all generated homepage image variants?', 'shongshoy-premium' ) ); ?>');"><?php esc_html_e( 'Clear generated cache', 'shongshoy-premium' ); ?></button>
			</form>
			<?php if ( $errors ) : ?>
				<h2><?php esc_html_e( 'Recent failures', 'shongshoy-premium' ); ?></h2>
				<table class="widefat striped" style="max-width:1000px"><thead><tr><th><?php esc_html_e( 'Image', 'shongshoy-premium' ); ?></th><th><?php esc_html_e( 'Reason', 'shongshoy-premium' ); ?></th><th><?php esc_html_e( 'Time', 'shongshoy-premium' ); ?></th></tr></thead><tbody>
				<?php foreach ( array_slice( array_reverse( $errors ), 0, 10 ) as $error ) : ?>
					<tr><td><code><?php echo esc_html( $error['source'] ?? '' ); ?></code></td><td><?php echo esc_html( $error['message'] ?? '' ); ?></td><td><?php echo esc_html( ! empty( $error['time'] ) ? wp_date( 'Y-m-d H:i:s', absint( $error['time'] ) ) : '' ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_refresh() {
		self::verify_admin_action( 'shongshoy_refresh_home_image_cache' );
		$index = self::get_array_option( self::INDEX_OPTION );
		foreach ( $index as $entry ) {
			if ( ! empty( $entry['source'] ) ) {
				self::queue_source( $entry['source'] );
			}
		}
		self::flush_pending_sources( true );
		self::redirect_admin( 'refresh-queued' );
	}

	public static function handle_clear() {
		self::verify_admin_action( 'shongshoy_clear_home_image_cache' );
		$worker = self::acquire_lock( self::WORKER_LOCK, 0 );
		if ( ! $worker ) {
			self::redirect_admin( 'busy' );
		}

		$status = 'busy';
		try {
			$lock = self::acquire_lock( self::QUEUE_LOCK, 1 );
			if ( $lock ) {
				try {
					$storage = self::storage();
					$files = is_wp_error( $storage ) ? null : self::cache_files( $storage );
					if ( null !== $files && self::save_array_option( self::INDEX_OPTION, array() )
						&& self::save_array_option( self::QUEUE_OPTION, array() ) && self::save_array_option( self::ERRORS_OPTION, array() ) ) {
						wp_clear_scheduled_hook( self::BUILD_HOOK );
						$status = 'cleared';
						foreach ( $files as $relative => $file ) {
							if ( ! self::remove_cached_file( $storage, $relative ) ) {
								$status = 'partial';
							}
						}
					}
				} finally {
					self::release_lock( self::QUEUE_LOCK, $lock );
				}
			}
		} finally {
			self::release_lock( self::WORKER_LOCK, $worker );
		}
		self::redirect_admin( $status );
	}

	private static function verify_admin_action( $action ) {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this cache.', 'shongshoy-premium' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function redirect_admin( $status ) {
		wp_safe_redirect(
			add_query_arg(
				'cache-status',
				sanitize_key( $status ),
				admin_url( 'themes.php?page=shongshoy-home-image-cache' )
			)
		);
		exit;
	}
}

Shongshoy_Premium_Home_Image_Cache::boot();
