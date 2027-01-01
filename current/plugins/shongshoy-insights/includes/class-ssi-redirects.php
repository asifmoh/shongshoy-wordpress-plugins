<?php
/**
 * Optional exact-path redirect manager.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Redirects {
	private static $writing = false;
	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), -100 );
		add_action( 'admin_post_ssi_save_redirect', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_ssi_create_404_redirect', array( __CLASS__, 'create_from_404' ) );
		add_action( 'admin_post_ssi_delete_redirect', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_ssi_toggle_redirect', array( __CLASS__, 'toggle' ) );
	}

	public static function maybe_redirect() {
		$method = $_SERVER['REQUEST_METHOD'] ?? '';
		$uri = $_SERVER['REQUEST_URI'] ?? '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || ! SSI_Settings::get( 'redirects_enabled' ) ) {
			return;
		}
		$path = SSI_Redirect_Path::request_path( $uri );
		if ( ! $path || '/' === $path || headers_sent() ) {
			return;
		}
		$rule = self::find_rule( $path );
		if ( ! $rule ) {
			return;
		}
		$status = SSI_Utils::allowed_status_code( $rule['status_code'] );
		if ( self::terminal_status( $status ) ) {
			nocache_headers();
			status_header( $status );
			SSI_Redirect_Hits::record( $rule['id'] );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			if ( 'HEAD' !== $method ) {
				echo esc_html( get_status_header_desc( $status ) );
			}
			exit;
		}

		$target = self::validate_target( $rule['target_url'] );
		if ( is_wp_error( $target ) || ( self::is_same_site_target( $target ) && self::target_path( $target ) === $path ) ) {
			return;
		}
		$query = explode( '?', $uri, 2 )[1] ?? '';
		if ( 'preserve' === ( $rule['query_mode'] ?? '' ) && $query && self::is_same_site_target( $target )
			&& ! strpbrk( $target, '?#' ) && ! preg_match( '/[\x00-\x20\x7f]|%(?:0[ad]|00)/i', $query ) ) {
			$target .= '?' . $query;
		}
		if ( in_array( $status, array( 302, 307 ), true ) ) {
			nocache_headers();
		}
		if ( wp_redirect( $target, $status, 'Shongshoy Insights' ) ) {
			SSI_Redirect_Hits::record( $rule['id'] );
			exit;
		}
	}

	public static function terminal_status( $status ) {
		return in_array( (int) $status, array( 410, 451 ), true );
	}

	public static function rank_math_redirects_active() {
		return class_exists( 'RankMath\Helper' ) && RankMath\Helper::is_module_active( 'redirections' );
	}

	/** One indexed exact lookup, including the legacy hash for existing rows. */
	public static function find_exact( $path, $enabled_only = true ) {
		global $wpdb;
		$table = SSI_DB::table( 'redirects' );
		$primary = SSI_Utils::hash( $path );
		$legacy = SSI_Utils::hash( SSI_Utils::normalize_path( $path ) );
		$where = $enabled_only ? ' AND enabled=1' : '';
		$columns = $enabled_only ? 'id,source_path,target_url,status_code,query_mode,path_version' : '*';
		if ( SSI_DB_VERSION !== SSI_DB::version() ) {
			return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE source_hash=%s{$where}", $legacy ), ARRAY_A );
		}
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT {$columns} FROM {$table} WHERE (source_hash=%s OR (source_hash=%s AND path_version=1)){$where} ORDER BY path_version DESC LIMIT 1",
				$primary, $legacy
			),
			ARRAY_A
		);
	}

	public static function find_rule( $path ) {
		global $wpdb;
		$exact = self::find_exact( $path );
		if ( $exact || SSI_DB_VERSION !== SSI_DB::version() || $wpdb->last_error || ! get_option( 'ssi_redirect_patterns_configured', '0' ) ) {
			return $exact;
		}
		$bucket = SSI_Utils::hash( SSI_Redirect_Path::scope( $path ) );
		$table = SSI_DB::table( 'redirects' );
		$rules = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE match_scope=%s AND enabled=1 ORDER BY (match_type='prefix') DESC,CHAR_LENGTH(source_path) DESC,id ASC LIMIT 24", $bucket ),
			ARRAY_A
		);
		foreach ( (array) $rules as $rule ) {
			if ( SSI_Redirect_Path::matches( $rule, $path ) ) {
				return $rule;
			}
		}
		return null;
	}

	public static function save() {
		self::guard();
		check_admin_referer( 'ssi_save_redirect' );
		$source = wp_unslash( $_POST['source_path'] ?? '' );
		$target = wp_unslash( $_POST['target_url'] ?? '' );
		$status = $_POST['status_code'] ?? '301';
		$id = is_scalar( $_POST['redirect_id'] ?? null ) ? absint( $_POST['redirect_id'] ) : 0;
		$mode = $_POST['match_type'] ?? 'exact';
		$query = 'preserve' === ( $_POST['query_mode'] ?? '' ) ? 'preserve' : 'drop';
		$result = ! in_array( $status, array( '301', '302', '307', '308', '410', '451' ), true )
			? new WP_Error( 'ssi_redirect_status', __( 'Choose a supported status.', 'shongshoy-insights' ) )
			: ( $id ? SSI_Redirect_Transfer::with_backup( array( $id ), static fn() => self::edit_rule( $id, $target, $status, $query ) ) : self::persist( $source, $target, $status, array( 'match_type' => $mode, 'query_mode' => $query ) ) );
		if ( is_wp_error( $result ) ) {
			set_transient( 'ssi_redirect_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
			self::redirect_back( 'redirect_invalid', $id );
		}
		self::redirect_back( 'redirect_saved' );
	}

	public static function edit_rule( $id, $target, $status, $query = 'drop' ) {
		return self::with_write_lock( static function () use ( $id, $target, $status, $query ) {
			global $wpdb;
			$table = SSI_DB::table( 'redirects' );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id=%d", $id ), ARRAY_A );
			if ( ! $row ) {
				return new WP_Error( 'ssi_redirect_missing', __( 'Redirect not found.', 'shongshoy-insights' ) );
			}
			$target = self::terminal_status( $status ) ? '' : self::validate_target( $target );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			if ( $target && self::would_loop( $row['source_path'], $target, array(), $row['match_type'] ) ) {
				return self::loop_error();
			}
			$result = $wpdb->update( $table, array( 'target_url' => $target, 'status_code' => SSI_Utils::allowed_status_code( $status ), 'query_mode' => 'preserve' === $query ? 'preserve' : 'drop', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			if ( false === $result ) {
				return self::write_error();
			}
			return true;
		} );
	}

	public static function with_write_lock( callable $callback ) {
		if ( self::$writing ) {
			return $callback();
		}
		return SSI_DB::with_lock( 'redirects', static function () use ( $callback ) {
			self::$writing = true;
			try {
				$result = $callback();
				if ( ! is_wp_error( $result ) && false !== $result ) {
					SSI_Cloudflare_Redirects::mark_dirty();
				}
				return $result;
			} finally {
				self::$writing = false;
			}
		} );
	}

	public static function create_from_404() {
		self::guard();
		$source = self::normalize_source( wp_unslash( $_POST['source_path'] ?? '' ) );
		if ( is_wp_error( $source ) ) {
			self::health_redirect( 'redirect_invalid' );
		}
		check_admin_referer( 'ssi_create_404_redirect_' . SSI_Utils::hash( $source ) );
		if ( ! self::observed_404( $source ) ) { self::health_redirect( 'redirect_invalid' ); }
		$target = self::suggested_target( $source );
		if ( '' === $target ) {
			self::health_redirect( 'redirect_invalid' );
		}
		$verified = self::verify_target( $target );
		if ( is_wp_error( $verified ) ) {
			self::health_redirect( 'redirect_target_unavailable' );
		}
		$result = self::persist( self::encode_source_path( $source ), $verified, 301 );
		self::health_redirect( is_wp_error( $result ) ? 'redirect_invalid' : 'redirect_suggested_saved' );
	}

	public static function delete() {
		self::guard();
		$id = absint( $_POST['redirect_id'] ?? 0 );
		check_admin_referer( 'ssi_delete_redirect_' . $id );
		$result = SSI_Redirect_Transfer::with_backup( array( $id ), static function () use ( $id ) {
			global $wpdb;
			if ( ! $id || false === $wpdb->delete( SSI_DB::table( 'redirects' ), array( 'id' => $id ), array( '%d' ) ) ) {
				return self::write_error();
			}
			return true;
		} );
		self::redirect_back( is_wp_error( $result ) ? 'redirect_invalid' : 'redirect_deleted' );
	}

	public static function toggle() {
		self::guard();
		$id = absint( $_POST['redirect_id'] ?? 0 );
		check_admin_referer( 'ssi_toggle_redirect_' . $id );
		$result = SSI_Redirect_Transfer::with_backup( array( $id ), static fn() => self::set_enabled( $id, '1' === ( $_POST['enabled'] ?? '' ) ) );
		self::redirect_back( is_wp_error( $result ) ? 'redirect_invalid' : 'redirect_toggled' );
	}

	public static function set_enabled( $id, $enabled ) {
		return self::with_write_lock( static function () use ( $id, $enabled ) {
			global $wpdb;
			$table = SSI_DB::table( 'redirects' );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id=%d", absint( $id ) ), ARRAY_A );
			if ( ! $row ) {
				return new WP_Error( 'ssi_redirect_missing', __( 'Redirect not found.', 'shongshoy-insights' ) );
			}
			$target = self::terminal_status( $row['status_code'] ) ? '' : self::validate_target( $row['target_url'] );
			if ( $enabled && ( is_wp_error( $target ) || ( $target && self::would_loop( $row['source_path'], $target, array(), $row['match_type'] ) ) ) ) {
				return is_wp_error( $target ) ? $target : self::loop_error();
			}
			$result = $wpdb->update( $table, array( 'enabled' => (int) (bool) $enabled, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => absint( $id ) ) );
			if ( false === $result ) {
				return self::write_error();
			}
			return true;
		} );
	}

	public static function encode_source_path( $path ) {
		return SSI_Redirect_Path::url_path( $path );
	}

	public static function normalize_source( $source ) {
		$error = new WP_Error( 'ssi_redirect_source', __( 'Enter a non-root path or a URL on this site without a query or fragment.', 'shongshoy-insights' ) );
		if ( ! is_string( $source ) ) {
			return $error;
		}
		$source = trim( $source );
		if ( strlen( $source ) > 4096 || strpbrk( $source, '?#' ) || str_starts_with( $source, '//' ) ) {
			return $error;
		}
		if ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $source ) && ! self::is_same_site_target( $source ) ) {
			return $error;
		}
		$path = SSI_Redirect_Path::normalize( SSI_Redirect_Path::extract_path( $source ) );
		if ( ! $path || '/' === $path || strlen( $path ) > 2048 || ! preg_match( '//u', $path )
			|| strpbrk( $path, '?#' )
			|| str_contains( $path, '[redacted-' ) || SSI_Utils::is_bot_probe_path( $path ) ) {
			return $error;
		}
		return $path;
	}

	public static function suggested_target( $source_path ) {
		$prefix      = '/wp-content/uploads/';
		if ( ! str_starts_with( $source_path, $prefix ) ) {
			return '';
		}
		$relative = ltrim( substr( $source_path, strlen( $prefix ) ), '/' );
		$base     = untrailingslashit( (string) SSI_Settings::get( 'media_redirect_base_url', '' ) );
		$segments = explode( '/', $relative );
		if ( '' === $relative || '' === $base || in_array( '.', $segments, true ) || in_array( '..', $segments, true ) ) {
			return '';
		}
		$target = esc_url_raw( $base . '/' . self::encode_source_path( $relative ), array( 'https' ) );
		return is_wp_error( self::validate_target( $target ) ) ? '' : $target;
	}

	public static function target_is_allowed( $target ) {
		return ! is_wp_error( self::validate_target( $target ) );
	}

	public static function validate_target( $target ) {
		$error = new WP_Error( 'ssi_redirect_target', __( 'Redirect destinations must use this site or the configured trusted HTTPS media origin.', 'shongshoy-insights' ) );
		if ( ! is_string( $target ) ) {
			return $error;
		}
		$target = trim( $target );
		$decoded = rawurldecode( $target );
		if ( strlen( $target ) > 4096 || str_starts_with( $target, '//' ) || str_contains( $decoded, chr( 92 ) ) || preg_match( '/[\x00-\x1f\x7f]/', $decoded ) ) {
			return $error;
		}
		$site = wp_parse_url( home_url( '/' ) );
		if ( str_starts_with( $target, '/' ) ) {
			$target = $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' ) . $target;
		}
		if ( ! preg_match( '~^https?://~i', $target ) ) {
			return $error;
		}
		$target = esc_url_raw( $target, array( 'http', 'https' ) );
		$parts = wp_parse_url( $target );
		if ( empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', rawurldecode( SSI_Redirect_Path::extract_path( $target ) ) ) ) {
			return $error;
		}
		if ( self::is_same_site_target( $target ) ) {
			return set_url_scheme( $target, $site['scheme'] );
		}
		return 'https' === strtolower( $parts['scheme'] ?? '' ) && ! isset( $parts['port'] ) && strtolower( $parts['host'] ) === self::trusted_media_host()
			? $target : $error;
	}

	public static function would_loop( $source, $target, array $pending = array(), $mode = 'exact' ) {
		return 'unsafe' === self::trace( $target, $source, $pending, $mode )['state'];
	}

	/** Follow saved local rules for diagnostics and write-time cycle checks only. */
	public static function trace( $target, $source = '', array $pending = array(), $mode = 'exact' ) {
		global $wpdb;
		$seen = array();
		$hops = array();
		for ( $i = 0; $i < 10; ++$i ) {
			if ( ! $target || ! self::is_same_site_target( $target ) ) {
				return array( 'state' => 'destination', 'hops' => $hops, 'final' => $target );
			}
			$path = self::target_path( $target );
			if ( ! $path || isset( $seen[ $path ] ) || ( 'exact' === $mode ? ( $source === $path || ( $source && SSI_Utils::normalize_path( $source ) === SSI_Utils::normalize_path( $path ) ) )
				: SSI_Redirect_Path::matches( array( 'match_type' => $mode, 'source_path' => $source ), $path ) ) ) {
				break;
			}
			$seen[ $path ] = true;
			if ( array_key_exists( $path, $pending ) ) {
				$rule = array( 'target_url' => $pending[ $path ], 'status_code' => 301 );
			} else {
				$rule = self::find_rule( $path );
				if ( $wpdb->last_error ) {
					break;
				}
			}
			if ( ! $rule ) {
				return array( 'state' => 'destination', 'hops' => $hops, 'final' => $target );
			}
			$hops[] = array( 'url' => $target, 'status' => (int) $rule['status_code'] );
			if ( self::terminal_status( $rule['status_code'] ) ) {
				return array( 'state' => 'terminal', 'hops' => $hops, 'final' => $target );
			}
			$target = self::validate_target( $rule['target_url'] );
			if ( is_wp_error( $target ) ) {
				break;
			}
		}
		return array( 'state' => 'unsafe', 'hops' => $hops, 'final' => '' );
	}

	public static function persist( $source, $target, $status_code = 301, array $metadata = array(), $overwrite = false, $invalidate = true ) {
		unset( $invalidate );
		$mode = $metadata['match_type'] ?? 'exact';
		if ( ! in_array( $mode, array( 'exact', 'prefix', 'regex' ), true ) ) {
			return new WP_Error( 'ssi_redirect_type', __( 'Choose an exact, prefix, or bounded regex rule.', 'shongshoy-insights' ) );
		}
		$scope = 'regex' === $mode ? SSI_Redirect_Path::regex_scope( $source ) : '';
		$source = 'regex' === $mode
			? ( $scope ? $source : new WP_Error( 'ssi_redirect_pattern', __( 'Use an anchored pattern beginning with a literal path segment, such as ^/archive/[0-9]+$.', 'shongshoy-insights' ) ) )
			: self::normalize_source( $source );
		$status = SSI_Utils::allowed_status_code( $status_code );
		$target = self::terminal_status( $status ) ? '' : self::validate_target( $target );
		if ( is_wp_error( $source ) || is_wp_error( $target ) ) {
			return is_wp_error( $source ) ? $source : $target;
		}

		return self::with_write_lock( static function () use ( $source, $target, $status, $metadata, $overwrite, $mode, $scope ) {
			global $wpdb;
			$table = SSI_DB::table( 'redirects' );
			$hash = SSI_Utils::hash( 'exact' === $mode ? $source : $mode . ':' . $source );
			$existing = 'exact' === $mode ? self::find_exact( $source, false )
				: $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE source_hash=%s", $hash ), ARRAY_A );
			if ( $wpdb->last_error ) {
				return new WP_Error( 'ssi_redirect_read', __( 'Existing redirect rules could not be read.', 'shongshoy-insights' ) );
			}
			$enabled = (int) (bool) ( $metadata['enabled'] ?? true );
			$query = 'preserve' === ( $metadata['query_mode'] ?? '' ) ? 'preserve' : 'drop';
			if ( $existing ) {
				if ( $existing['target_url'] === $target && (int) $existing['status_code'] === $status
					&& (int) $existing['enabled'] === $enabled && ( $existing['query_mode'] ?? 'drop' ) === $query ) {
					return true;
				}
				if ( ! $overwrite ) {
					return new WP_Error( 'ssi_redirect_conflict', __( 'This source already has a different rule. Use Edit to change it.', 'shongshoy-insights' ) );
				}
				// Changes to a saved rule are explicit and preserve its history.
				return self::edit_rule( (int) $existing['id'], $target, $status, $query );
			}
			$bucket = 'exact' === $mode ? null : SSI_Utils::hash( $scope ?: SSI_Redirect_Path::scope( $source ) );
			if ( $bucket ) {
				if ( ! get_option( 'ssi_redirect_patterns_configured', '0' ) && ! update_option( 'ssi_redirect_patterns_configured', '1', false ) ) {
					return self::write_error();
				}
				$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE match_scope=%s", $bucket ) );
				if ( $wpdb->last_error || (int) $count >= 24 ) {
					return new WP_Error( 'ssi_pattern_limit', __( 'This path segment has reached its pattern-rule limit.', 'shongshoy-insights' ) );
				}
			}
			if ( $target && self::would_loop( $source, $target, array(), $mode ) ) {
				return self::loop_error();
			}
			$now = current_time( 'mysql' );
			$written = $wpdb->insert( $table, array(
				'source_hash' => $hash,
				'source_path' => $source,
				'target_url' => $target,
				'status_code' => $status,
				'enabled' => $enabled,
				'match_type' => $mode,
				'match_scope' => $bucket,
				'query_mode' => $query,
				'path_version' => 2,
				'import_source' => substr( sanitize_key( $metadata['import_source'] ?? 'manual' ) ?: 'manual', 0, 40 ),
				'external_id' => wp_html_excerpt( sanitize_text_field( $metadata['external_id'] ?? '' ), 191 ),
				'review_state' => 'review' === ( $metadata['review_state'] ?? '' ) ? 'review' : 'approved',
				'notes' => wp_html_excerpt( sanitize_textarea_field( $metadata['notes'] ?? '' ), 500 ),
				'created_at' => $now,
				'updated_at' => $now,
			) );
			return false === $written ? self::write_error() : true;
		} );
	}

	private static function loop_error() {
		return new WP_Error( 'ssi_redirect_loop', __( 'This rule would create a redirect loop or an excessively long chain.', 'shongshoy-insights' ) );
	}

	private static function write_error() {
		return new WP_Error( 'ssi_redirect_write', __( 'The redirect could not be saved.', 'shongshoy-insights' ) );
	}

	private static function guard() {
		if ( ! current_user_can( 'ssi_manage_insights' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage redirects.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'This action requires POST.', 'shongshoy-insights' ), '', array( 'response' => 405 ) );
		}
	}

	public static function observed_404( $source ) {
		global $wpdb;
		$table = SSI_DB::table( 'not_found' );
		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$table} WHERE event_date>=%s AND path_hash=%s AND request_kind<>'probe' LIMIT 1",
			SSI_Utils::days_ago( 30 ), SSI_Utils::hash( SSI_Utils::normalize_path( $source ) )
		) );
	}

	public static function verify_target( $target, $deadline = 0 ) {
		$target = self::validate_target( $target );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$result = SSI_Link_Checker::inspect_url( $target, min( $deadline ?: INF, microtime( true ) + 10 ), true );
		$code = (int) ( $result['code'] ?? 0 );
		return 200 === $code && ! empty( $result['final_url'] )
			? self::validate_target( $result['final_url'] )
			: new WP_Error( 'ssi_redirect_target_unavailable', sprintf( __( 'A safe destination with HTTP 200 could not be verified. Last status was %d.', 'shongshoy-insights' ), $code ) );
	}

	private static function trusted_media_host() {
		return strtolower( (string) wp_parse_url( SSI_Settings::get( 'media_redirect_base_url', '' ), PHP_URL_HOST ) );
	}

	private static function is_same_site_target( $url ) {
		$site = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		return ! empty( $site['host'] ) && ! empty( $parts['host'] )
			&& in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
			&& strtolower( $site['host'] ) === strtolower( $parts['host'] )
			&& ( $site['port'] ?? 0 ) === ( $parts['port'] ?? 0 );
	}

	private static function target_path( $url ) {
		return SSI_Redirect_Path::normalize( SSI_Redirect_Path::extract_path( $url ) );
	}

	private static function redirect_back( $notice, $id = 0 ) {
		$args = array( 'page' => 'shongshoy-insights-redirects', 'ssi_notice' => sanitize_key( $notice ) );
		if ( $id ) {
			$args['edit_redirect'] = $id;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function health_redirect( $notice ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'shongshoy-insights-health', 'ssi_notice' => sanitize_key( $notice ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
