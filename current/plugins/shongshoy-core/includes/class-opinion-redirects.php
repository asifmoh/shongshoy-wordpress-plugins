<?php
/** Transfers the legacy Opinion map to the Insights redirect inventory. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Core_Opinion_Redirects {
	const RETIRED = 'shongshoy_core_opinion_redirects_retired';
	private const JOURNAL = 'shongshoy_core_opinion_handoff_v1';

	private static function map() {
		$map = get_option( Shongshoy_Core::OPINION_MIGRATION_MAP, array() );
		return is_array( $map ) ? $map : array();
	}

	public static function available() {
		return class_exists( 'SSI_Redirects' ) && class_exists( 'SSI_Settings' )
			&& is_callable( array( 'SSI_Redirects', 'persist' ) ) && is_callable( array( 'SSI_Redirects', 'verify_target' ) );
	}

	public static function handoff_ready() {
		return self::available() && SSI_Settings::get( 'redirects_enabled' )
			&& ! SSI_Redirects::rank_math_redirects_active();
	}

	private static function path( $url ) {
		if ( ! is_string( $url ) || ! $url || strpbrk( $url, '?#' ) ) {
			return '';
		}
		$path = untrailingslashit( '/' . ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		return $path === $home || '' === $path ? '' : $path;
	}

	private static function url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$expected = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! self::path( $url )
			|| 0 !== strcasecmp( $expected['host'], $parts['host'] ) || ( $expected['port'] ?? 0 ) !== ( $parts['port'] ?? 0 )
			|| ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return esc_url_raw( $url );
	}

	public static function convert( $post ) {
		global $wpdb;
		$error = new WP_Error( 'ss_core_opinion_mapping', 'The old post URL could not be handed to Insights or safely preserved.' );
		$lock = 'ss_core_op_' . md5( $wpdb->options );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return $error;
		}
		try {
			$post = get_post( $post->ID );
			if ( ! $post || 'post' !== $post->post_type ) {
				return $error;
			}
			$old = get_permalink( $post );
			$source = self::path( $old );
			$public = 'publish' === $post->post_status;
			$map = self::map();
			if ( $public && ( ! $source || ! self::url( $old ) || isset( $map[ $source ] ) ) ) {
				return $error;
			}
			if ( $public && self::available() ) {
				$normalized = SSI_Redirects::normalize_source( $source );
				if ( is_wp_error( $normalized ) || SSI_Redirects::find_exact( $normalized, false ) || SSI_Redirects::find_rule( $normalized ) || $wpdb->last_error ) {
					return $error;
				}
			}
			if ( $public ) {
				update_post_meta( $post->ID, Shongshoy_Core::OPINION_OLD_URL, wp_slash( $old ) );
				if ( get_post_meta( $post->ID, Shongshoy_Core::OPINION_OLD_URL, true ) !== $old ) {
					return $error;
				}
			}
			$result = wp_update_post( array( 'ID' => $post->ID, 'post_type' => 'opinion' ), true );
			if ( is_wp_error( $result ) || ! $public ) {
				return $result;
			}
			$target = self::url( get_permalink( $post->ID ) );
			$registered = false;
			if ( $target && $source !== self::path( $target ) && self::handoff_ready() ) {
				$result = SSI_Redirects::persist( $source, $target, 301, array( 'source' => 'core-opinion' ) );
				$registered = true === $result;
				if ( ! $registered && SSI_Redirects::find_rule( SSI_Redirects::normalize_source( $source ) ) ) {
					wp_update_post( array( 'ID' => $post->ID, 'post_type' => 'post' ) );
					return $error;
				}
			}
			if ( ! $registered ) {
				if ( ! $target || $source === self::path( $target ) || isset( $map[ self::path( $target ) ] ) ) {
					wp_update_post( array( 'ID' => $post->ID, 'post_type' => 'post' ) );
					return $error;
				}
				// Re-enable the retained handler before recording a new pending mapping.
				delete_option( self::RETIRED );
				$map[ $source ] = $target;
				if ( get_option( self::RETIRED ) || ! update_option( Shongshoy_Core::OPINION_MIGRATION_MAP, $map, false ) ) {
					wp_update_post( array( 'ID' => $post->ID, 'post_type' => 'post' ) );
					return $error;
				}
			}
			return $post->ID;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function redirect_legacy() {
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$request = wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' );
		$source = self::path( explode( '?', $request, 2 )[0] );
		if ( ! $source ) {
			return;
		}
		$map = self::map();
		$target = self::url( $map[ $source ] ?? '' );
		$target_path = self::path( $target );
		if ( $target && $source !== $target_path && ! isset( $map[ $target_path ] ) && wp_safe_redirect( $target, 301, 'Shongshoy Core Opinion legacy' ) ) {
			exit;
		}
	}

	private static function mappings() {
		$map = self::map();
		uksort( $map, 'strcmp' );
		return $map;
	}

	private static function compare( $source, $legacy, $map, $verify, $apply, $accept_conflicts ) {
		$target = self::url( $legacy );
		// Old versions sometimes accidentally recorded the home path. It was never executable.
		if ( ! self::path( $source ) ) {
			return 'invalid_legacy_source';
		}
		$path = SSI_Redirects::normalize_source( $source );
		if ( ! $target || is_wp_error( $path ) || $path === SSI_Redirects::normalize_source( $target ) || isset( $map[ self::path( $target ) ] ) ) {
			return 'unsafe';
		}
		$existing = SSI_Redirects::find_exact( $path, false ) ?: SSI_Redirects::find_rule( $path );
		if ( $existing && isset( $existing['enabled'] ) && ! $existing['enabled'] ) {
			return 'disabled_rule';
		}
		$equivalent = $existing && 301 === (int) $existing['status_code']
			&& 'drop' === ( $existing['query_mode'] ?? 'drop' ) && $target === ( $existing['target_url'] ?? '' );
		if ( $existing && ! $equivalent && ! $accept_conflicts ) {
			return 'conflict';
		}
		$destination = $existing ? ( $existing['target_url'] ?? '' ) : $target;
		$trace = SSI_Redirects::trace( $destination, $path );
		if ( 'destination' !== $trace['state'] || $trace['hops'] || ! self::url( $trace['final'] ) ) {
			return 'chain_or_unverifiable';
		}
		if ( ! $verify ) {
			return $existing ? 'existing' : 'missing';
		}
		$canonical = SSI_Redirects::verify_target( $trace['final'] );
		if ( is_wp_error( $canonical ) || $canonical !== $trace['final'] ) {
			return 'not_canonical';
		}
		if ( $existing ) {
			return 'verified';
		}
		return $apply && true === SSI_Redirects::persist( $path, $canonical, 301, array( 'source' => 'core-opinion-handoff' ) ) ? 'verified' : 'missing';
	}

	public static function handoff_url( $page = null ) {
		$url = admin_url( 'admin.php?page=shongshoy-core&ss_core_opinion_handoff=1' );
		if ( null !== $page ) {
			$url = add_query_arg( 'ss_core_opinion_report', $page, $url );
		}
		return $url . '#ss-core-opinion-handoff';
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Administrator access is required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ss_core_opinion_handoff' );
		$action = is_string( $_POST['operation'] ?? null ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$sequence = 'reconcile' === $action && '1' === ( $_POST['ss_core_sequence'] ?? '' );
		$map = self::mappings();
		if ( 'export' === $action ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="shongshoy-opinion-redirects.csv"' );
			$output = fopen( 'php://output', 'w' );
			fputcsv( $output, array( 'source_path', 'destination_url', 'status_code', 'enabled', 'match_type', 'query_mode' ), ',', '"', '' );
			foreach ( $map as $source => $target ) {
				$path = self::path( $source );
				if ( $path && self::url( $target ) && $path !== self::path( $target ) && ! isset( $map[ self::path( $target ) ] ) ) {
					fputcsv( $output, array( $path, $target, 301, 1, 'exact', 'drop' ), ',', '"', '' );
				}
			}
			fclose( $output );
			exit;
		}
		if ( 'restore' === $action ) {
			delete_option( self::RETIRED );
		} elseif ( self::handoff_ready() && in_array( $action, array( 'preview', 'reconcile', 'retry', 'retire' ), true ) ) {
			global $wpdb;
			$lock = 'ss_core_op_' . md5( $wpdb->options );
			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
				if ( $sequence ) {
					wp_send_json_error( array( 'message' => 'An Opinion operation is already in progress.' ), 409 );
				}
				wp_die( 'An Opinion operation is already in progress.' );
			}
			try {
				$map = self::mappings();
				$journal = self::process( $action, $map, '1' === ( $_POST['accept_conflicts'] ?? '' ) );
			} finally {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
			if ( $sequence ) {
				wp_send_json_success( array(
					'next' => $journal['cursor'] < count( $map ) ? 'reconcile' : '',
					'message' => sprintf( 'Opinion redirects reviewed: %d of %d. Unresolved: %d.', $journal['cursor'], count( $map ), $journal['failures'] ),
				) );
			}
		} elseif ( $sequence ) {
			wp_send_json_error( array( 'message' => 'Insights redirects must be enabled and the Rank Math redirect module must be inactive.' ), 409 );
		}
		wp_safe_redirect( self::handoff_url() );
		exit;
	}

	private static function process( $action, $map, $accept ) {
		$hash = hash( 'sha256', serialize( $map ) );
		$journal = get_option( self::JOURNAL, array() );
		$preview = 'preview' === $action;
		if ( ! $preview && ( $journal['hash'] ?? '' ) !== $hash ) {
			$journal = array( 'hash' => $hash, 'accept' => $accept, 'cursor' => 0, 'failures' => 0, 'latest' => array(), 'issues' => array() );
		}
		if ( 'retire' === $action ) {
			if ( $journal['cursor'] !== count( $map ) || $journal['failures'] ) {
				return;
			}
			foreach ( $map as $source => $target ) {
				if ( ! in_array( self::compare( $source, $target, $map, false, false, $accept ), array( 'existing', 'invalid_legacy_source' ), true ) ) {
					return;
				}
			}
			update_option( self::RETIRED, 1, false );
			return;
		}
		$retry = 'retry' === $action;
		$journal['issues'] = $journal['issues'] ?? array();
		$batch = $retry ? array_intersect_key( $map, $journal['issues'] ) : $map;
		$offset = $preview || $retry ? 0 : $journal['cursor'];
		$journal['latest'] = array();
		$start = microtime( true );
		foreach ( array_slice( $batch, $offset, $preview ? 50 : 8, true ) as $source => $target ) {
			$status = self::compare( $source, $target, $map, ! $preview, ! $preview, $accept );
			$journal['latest'][ $source ] = $status;
			if ( ! $preview ) {
				if ( ! $retry ) {
					$journal['cursor']++;
				}
				if ( isset( $journal['issues'][ $source ] ) ) {
					unset( $journal['issues'][ $source ] );
					$journal['failures']--;
				}
				if ( ! in_array( $status, array( 'verified', 'invalid_legacy_source' ), true ) ) {
					$journal['issues'][ $source ] = $status;
					$journal['failures']++;
				}
			}
			if ( microtime( true ) - $start > 8 ) {
				break;
			}
		}
		if ( ! $preview ) {
			$journal['accept'] = $accept;
		}
		update_option( self::JOURNAL, $journal, false );
		return $journal;
	}

	private static function render_issues( $journal ) {
		$issues = $journal['issues'] ?? array();
		$missing = max( 0, (int) ( $journal['failures'] ?? 0 ) - count( $issues ) );
		echo '<h3>Unresolved redirects</h3>';
		if ( $missing ) {
			echo '<p>' . esc_html( sprintf( '%d earlier failures were counted without source details.', $missing ) ) . '</p>';
		}
		if ( $issues ) {
			$size = 25;
			$offset = min( max( 0, (int) ( $_GET['ss_core_opinion_report'] ?? 0 ) ), intdiv( count( $issues ) - 1, $size ) );
			echo '<ul>';
			foreach ( array_slice( $issues, $offset * $size, $size, true ) as $source => $status ) {
				echo '<li>' . esc_html( $source . ' — ' . str_replace( '_', ' ', $status ) ) . '</li>';
			}
			echo '</ul>';
			foreach ( array( $offset - 1 => 'Previous Opinion issues', $offset + 1 => 'Next Opinion issues' ) as $page => $label ) {
				if ( $page >= 0 && $page * $size < count( $issues ) ) {
					printf( '<a class="button" href="%s">%s</a> ', esc_url( self::handoff_url( $page ) ), esc_html( $label ) );
				}
			}
		} elseif ( ! $missing ) {
			echo '<p>No recorded handoff failures.</p>';
		}
	}

	public static function render() {
		$journal = get_option( self::JOURNAL, array() );
		$retired = get_option( self::RETIRED, false );
		$count = count( self::map() );
		?>
		<h2>Opinion redirect handoff</h2>
		<p><?php echo esc_html( sprintf( '%d legacy mappings. Verified run processed %d, with %d unresolved. Fallback: %s.', $count, $journal['cursor'] ?? 0, $journal['failures'] ?? 0, $retired ? 'retired' : 'available' ) ); ?></p>
		<?php if ( ! self::handoff_ready() ) : ?>
			<p>Insights needs to be the active redirect provider before verification. The CSV can be imported with Insights.</p>
		<?php endif; ?>
		<?php if ( ! empty( $journal['latest'] ) ) : ?>
			<ul><?php foreach ( $journal['latest'] as $source => $status ) : ?><li><?php echo esc_html( $source . ' — ' . str_replace( '_', ' ', $status ) ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ss-core-opinion-form>
			<input type="hidden" name="action" value="ss_core_opinion_handoff">
			<?php wp_nonce_field( 'ss_core_opinion_handoff' ); ?>
			<p><label><input type="checkbox" data-ss-core-opinion-single> Run one batch at a time</label></p>
			<p role="status" data-ss-core-opinion-status></p>
			<p><label><input type="checkbox" name="accept_conflicts" value="1" <?php checked( ! empty( $journal['accept'] ) ); ?>> Confirm existing Insights destinations should take precedence when verified</label></p>
			<p><button class="button" name="operation" value="export">Export CSV</button>
				<button class="button" name="operation" value="preview" <?php disabled( ! self::handoff_ready() ); ?>>Preview comparison</button>
				<button class="button" name="operation" value="reconcile" data-ss-core-sequence <?php disabled( ! self::handoff_ready() ); ?>>Verify and transfer Opinion redirects</button>
				<?php if ( ! empty( $journal['issues'] ) ) : ?><button class="button" name="operation" value="retry" <?php disabled( ! self::handoff_ready() ); ?>>Retry unresolved Opinion redirects</button><?php endif; ?>
				<button class="button" name="operation" value="retire" <?php disabled( ! self::handoff_ready() || $retired || ( $journal['cursor'] ?? -1 ) !== $count || ! empty( $journal['failures'] ) ); ?>>Confirm fallback retirement</button>
				<?php if ( $retired ) : ?><button class="button" name="operation" value="restore">Restore legacy fallback</button><?php endif; ?></p>
		</form>
		<?php
		self::render_issues( $journal );
	}
}
