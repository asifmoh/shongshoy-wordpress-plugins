<?php
/**
 * Read-only Search Console Coverage Drilldown CSV review.
 * No remote requests and no automatic redirect creation.
 */
defined( 'ABSPATH' ) || exit;

final class SSI_CF_GSC_Review {
	const MAX_ROWS = 1000;
	const MAX_BYTES = 2097152;

	public static function boot() {
		add_action( 'admin_post_ssi_cf_gsc_review', array( __CLASS__, 'download' ) );
	}

	public static function form() {
		echo '<h2>Google Search Console 404 review</h2><p>Extract Table.csv from the Search Console Not found (404) export. Upload to obtain a review-only CSV with existing redirects, exact published-slug candidates and media candidates. No redirects will be created.</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ssi_cf_gsc_review' );
		echo '<input type="hidden" name="action" value="ssi_cf_gsc_review"><input type="file" name="report" accept=".csv,text/csv" required> ';
		submit_button( 'Download candidate review CSV', 'secondary', 'submit', false );
		echo '</form>';
	}

	public static function parse( $stream ) {
		$header = fgetcsv( $stream, 0, ',', '"', '' );
		if ( ! is_array( $header ) ) {
			return new WP_Error( 'ssi_gsc_csv', 'Empty CSV.' );
		}
		$header = array_map( static fn( $v ) => strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $v ) ) ), $header );
		$url_col = array_search( 'url', $header, true );
		$date_col = array_search( 'last crawled', $header, true );
		if ( false === $url_col ) {
			return new WP_Error( 'ssi_gsc_csv', 'Expected the URL header from Search Console Table.csv.' );
		}
		$rows = array();
		$seen = array();
		$count = 0;
		while ( false !== ( $line = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
			$url = trim( (string) ( $line[ $url_col ] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			if ( ++$count > self::MAX_ROWS ) {
				return new WP_Error( 'ssi_gsc_limit', 'Maximum 1,000 non-empty URL rows. Split larger exports.' );
			}
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$date = false === $date_col ? '' : trim( (string) ( $line[ $date_col ] ?? '' ) );
			$rows[] = array( 'url' => $url, 'last_crawled' => preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) ? $date : '' );
		}
		return $rows;
	}

	private static function family( $path ) {
		$en = str_starts_with( $path, '/en/' );
		$path = $en ? substr( $path, 3 ) : $path;
		return ( $en ? 'en:' : 'default:' ) . ( str_starts_with( $path, '/kb/' ) ? 'kb' : 'other' );
	}

	private static function safe_path( $url ) {
		if ( strlen( $url ) > 4096 || ! preg_match( '~^https?://~i', $url ) ) {
			return '';
		}
		// Avoid parsing Unicode path bytes when verifying host.
		$authority = preg_replace( '~^(https?://[^/?#]+).*$~is', '$1', $url );
		$parts = wp_parse_url( $authority );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] )
			|| ! in_array( strtolower( $parts['host'] ?? '' ), array( 'www.shongshoy.com', 'shongshoy.com' ), true ) || strpbrk( $url, '?#' ) ) {
			return '';
		}
		$path = SSI_Redirect_Path::normalize( SSI_Redirect_Path::extract_path( $url ) );
		if ( ! $path || '/' === $path || strpbrk( $path, '?#' ) || SSI_Utils::is_bot_probe_path( $path )
			|| preg_match( '~^/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|\.well-known)(?:/|$)~i', $path ) ) {
			return '';
		}
		return $path;
	}

	private static function candidates( array $rows ) {
		global $wpdb;
		$inventory = $wpdb->get_results( 'SELECT source_path,target_url,status_code,path_version,review_state FROM ' . SSI_DB::table( 'redirects' ) . " WHERE enabled=1 AND match_type='exact' ORDER BY id LIMIT 2001", ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $inventory ) || count( $inventory ) > 2000 ) {
			return new WP_Error( 'ssi_gsc_inventory', 'Cannot safely read the bounded redirect inventory.' );
		}
		$known = array();
		foreach ( $inventory as $item ) {
			$key = SSI_Redirect_Path::normalize( $item['source_path'] );
			if ( $key ) {
				$known[ $key ][] = $item;
			}
		}
		$slugs = array();
		foreach ( $rows as &$row ) {
			$row['path'] = self::safe_path( $row['url'] );
			$row['candidate'] = '';
			$row['reason'] = 'No confirmed mapping; retain 404 pending review';
			if ( ! $row['path'] ) {
				$row['reason'] = 'Invalid, foreign, protected or query-specific source; not a Bulk Redirect';
				// Recognize only exact post-ID query URLs on our own root. These
				// remain review-only because Bulk Redirect cannot match queries.
				$parts = wp_parse_url( $row['url'] );
				if ( is_array( $parts ) && in_array( strtolower( $parts['host'] ?? '' ), array( 'shongshoy.com', 'www.shongshoy.com' ), true )
					&& in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) && ! isset( $parts['user'], $parts['pass'] )
					&& ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['port'] ) && ! isset( $parts['fragment'] )
					&& '/' === ( $parts['path'] ?? '/' ) && preg_match( '/^(?:p|page_id)=([1-9][0-9]{0,9})$/D', $parts['query'] ?? '', $m ) ) {
					$row['query_post_id'] = (int) $m[1];
					$row['reason'] = 'Post-ID query URL; needs exact query matching, not Bulk Redirect';
				}
				continue;
			}
			if ( isset( $known[ $row['path'] ] ) ) {
				$m = $known[ $row['path'] ];
				if ( 1 === count( $m ) && 'approved' === $m[0]['review_state'] && ! SSI_Redirects::terminal_status( $m[0]['status_code'] ) ) {
					$t = SSI_Redirects::validate_target( $m[0]['target_url'] );
					if ( ! is_wp_error( $t ) ) {
						$row['candidate'] = $t;
						$row['reason'] = 'Existing enabled approved rule; check live response';
						continue;
					}
				}
				$row['reason'] = 'Existing local rule is terminal, unapproved or ambiguous';
				continue;
			}
			$media = SSI_Redirects::suggested_target( $row['path'] );
			if ( $media ) {
				$row['candidate'] = $media;
				$row['reason'] = 'Media origin candidate; verify file and HTTP 200';
				continue;
			}
			if ( str_ends_with( $row['path'], '/feed' ) || preg_match( '~/page/\d+$~', $row['path'] ) ) {
				$row['reason'] = 'Feed or pagination; do not map automatically';
				continue;
			}
			$slug = sanitize_title_for_query( basename( $row['path'] ) );
			if ( $slug ) {
				$row['slug'] = $slug;
				$slugs[ $slug ] = $slug;
			}
		}
		unset( $row );

		// Published public posts only. Bounded batched exact slug lookup, no
		// full-table substring search, no content analysis and no HTTP probes.
		$types = array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) );
		$matches = $old_matches = $incomplete = array();
		$deadline = microtime( true ) + 15;
		foreach ( array_chunk( array_values( $slugs ), 100 ) as $chunk ) {
			if ( ! $types || microtime( true ) > $deadline ) {
				break;
			}
			$q = new WP_Query( array(
				'post_type' => $types, 'post_status' => 'publish', 'post_name__in' => $chunk,
				'posts_per_page' => 201, 'no_found_rows' => true, 'ignore_sticky_posts' => true,
				'update_post_meta_cache' => false, 'update_post_term_cache' => false,
				'suppress_filters' => true, 'lang' => '',
			) );
			if ( count( $q->posts ) >= 201 ) {
				$incomplete += array_fill_keys( $chunk, true );
				continue;
			}
			foreach ( $q->posts as $post ) {
				$matches[ $post->post_name ][] = $post;
			}
		}
		// WordPress stores historical post slugs in _wp_old_slug. Query
		// only unresolved slugs in bounded batches; never trust a draft/private result.
		$unmatched = array_values( array_diff_key( $slugs, $matches, $incomplete ) );
		foreach ( array_chunk( $unmatched, 50 ) as $chunk ) {
			if ( ! $types || microtime( true ) > $deadline ) { break; }
			$q = new WP_Query( array(
				'post_type' => $types, 'post_status' => 'publish',
				'posts_per_page' => 101, 'no_found_rows' => true,
				'ignore_sticky_posts' => true, 'suppress_filters' => true, 'lang' => '',
				'meta_query' => array( array( 'key' => '_wp_old_slug', 'value' => $chunk, 'compare' => 'IN' ) ),
				'update_post_term_cache' => false,
			) );
			if ( count( $q->posts ) >= 101 ) { continue; }
			foreach ( $q->posts as $post ) {
				if ( ! empty( $post->post_password ) ) { continue; }
				foreach ( get_post_meta( $post->ID, '_wp_old_slug', false ) as $slug ) {
					if ( in_array( $slug, $chunk, true ) ) {
						$old_matches[ $slug ][ $post->ID ] = $post;
					}
				}
			}
		}
		$permalinks = array();
		$lookups = 0;
		foreach ( $rows as &$row ) {
			if ( microtime( true ) > $deadline ) {
				$row['reason'] .= '; review budget exhausted';
				continue;
			}
			if ( isset( $row['query_post_id'] ) ) {
				if ( ++$lookups > 250 ) { continue; }
				$post = get_post( $row['query_post_id'] );
				if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, $types, true ) || ! empty( $post->post_password ) ) { continue; }
				$target = get_permalink( $post );
				if ( is_string( $target ) && ! is_wp_error( SSI_Redirects::validate_target( $target ) ) && self::safe_path( $target ) ) {
					$row['candidate'] = $target;
					$row['reason'] = 'Published post ID match; verify HTTP 200 and use exact query-specific rule only';
				}
				continue;
			}
			if ( ! isset( $row['slug'] ) ) { continue; }
			if ( isset( $incomplete[ $row['slug'] ] ) ) {
				$row['reason'] = 'Current slug search exceeded its result limit; review manually';
				continue;
			}
			$list = $matches[ $row['slug'] ] ?? array();
			$historical = ! $list;
			$list = $list ?: array_values( $old_matches[ $row['slug'] ] ?? array() );
			if ( 1 !== count( $list ) || ! empty( $list[0]->post_password ) ) { continue; }
			$post = $list[0];
			if ( ! array_key_exists( $post->ID, $permalinks ) ) {
				if ( ++$lookups > 250 ) {
					continue;
				}
				$permalinks[ $post->ID ] = get_permalink( $post );
			}
			$target = $permalinks[ $post->ID ];
			if ( ! is_string( $target ) ) {
				continue;
			}
			$path = self::safe_path( $target );
			if ( $path && $path !== $row['path'] && self::family( $path ) === self::family( $row['path'] ) && ! is_wp_error( SSI_Redirects::validate_target( $target ) ) ) {
				$row['candidate'] = $target;
				$row['reason'] = ( $historical ? 'Unique historical WordPress slug' : 'Unique published exact slug' ) . ' in same URL family; verify content and HTTP 200';
			} elseif ( $path === $row['path'] ) {
				$row['reason'] = 'Current permalink already matches; investigate historical or transient 404';
			}
		}
		unset( $row );
		return $rows;
	}

	private static function csv_safe( $value ) {
		$value = (string) $value;
		return preg_match( '/^[\s]*[=+\-@]/u', $value ) || preg_match( '/^[\t\r\n]/', $value ) ? "'" . $value : $value;
	}

	public static function download() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Administrator permission required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ssi_cf_gsc_review' );
		$file = $_FILES['report'] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE )
			|| ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
			|| filesize( $file['tmp_name'] ) > self::MAX_BYTES || SSI_DB_VERSION !== SSI_DB::version() ) {
			wp_die( 'Upload a valid Search Console CSV no larger than 2 MB; current database schema is required.' );
		}
		$f = fopen( $file['tmp_name'], 'rb' );
		if ( ! $f ) {
			wp_die( 'Could not open CSV.' );
		}
		$rows = self::parse( $f );
		fclose( $f );
		$result = is_wp_error( $rows ) ? $rows : self::candidates( $rows );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="ssi-gsc-404-review.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'reported_url', 'last_crawled', 'candidate_destination', 'review_reason' ), ',', '"', '' );
		foreach ( $result as $row ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array( $row['url'], $row['last_crawled'], $row['candidate'], $row['reason'] ) ), ',', '"', '' );
		}
		fclose( $out );
		exit;
	}
}
