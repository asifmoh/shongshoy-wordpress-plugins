<?php
/**
 * Optional, read-only Cloudflare zone HTTP analytics. No frontend or cron
 * requests, no visitor IDs, no URL or IP data persisted.
 */
defined( 'ABSPATH' ) || exit;

final class SSI_CF_Analytics {
	const CACHE = 'ssi_cf_http_analytics';
	const NOTICE = 'ssi_cf_analytics_notice_';
	public static function boot() {
		add_action( 'admin_post_ssi_cf_analytics_refresh', array( __CLASS__, 'refresh' ) );
	}
	private static function config() {
		$zone = defined( 'SSI_CF_ZONE_ID' ) ? SSI_CF_ZONE_ID : '';
		$token = defined( 'SSI_CF_ANALYTICS_TOKEN' ) ? SSI_CF_ANALYTICS_TOKEN : '';
		if ( ! is_string( $zone ) || ! preg_match( '/^[a-f0-9]{32}$/iD', $zone )
			|| ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9_.-]{20,250}$/D', $token ) ) {
			return new WP_Error( 'ssi_cf_analytics_config', 'Optional analytics: configure SSI_CF_ZONE_ID and SSI_CF_ANALYTICS_TOKEN with Zone Analytics Read permission.' );
		}
		return array( 'zone' => $zone, 'token' => $token );
	}
	private static function query( $c, $query, $start, $end ) {
		$response = wp_safe_remote_post( 'https://api.cloudflare.com/client/v4/graphql', array(
			'timeout' => 6, 'redirection' => 0, 'sslverify' => true, 'reject_unsafe_urls' => true, 'limit_response_size' => 262144,
			'headers' => array( 'Authorization' => 'Bearer ' . $c['token'], 'Content-Type' => 'application/json' ),
			'body' => wp_json_encode( array( 'query' => $query, 'variables' => array( 'zoneTag' => $c['zone'], 'start' => $start, 'end' => $end ) ) ),
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'ssi_cf_analytics_http', 'Analytics request failed. Check the read-only token and connectivity.' );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true, 16 );
		$zones = $data['data']['viewer']['zones'] ?? null;
		if ( ! is_array( $data ) || ! empty( $data['errors'] ) || ! is_array( $zones ) || 1 !== count( $zones ) || ! is_array( $zones[0] ) ) {
			return new WP_Error( 'ssi_cf_analytics_response', 'Analytics query unavailable. Check zone permissions and dataset availability.' );
		}
		return $zones[0];
	}
	private static function aggregate( $rows, $field ) {
		if ( ! is_array( $rows ) ) { return null; }
		$result = array();
		foreach ( $rows as $row ) {
			$v = $row['dimensions'][ $field ] ?? null;
			$n = $row['count'] ?? null;
			if ( ! is_scalar( $v ) || ! is_numeric( $n ) || $n < 0 ) { return null; }
			$key = (string) $v;
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,32}$/D', $key ) ) { continue; }
			$result[ $key ] = ( $result[ $key ] ?? 0 ) + (int) $n;
		}
		ksort( $result, SORT_NATURAL );
		return $result;
	}
	private static function collect( $c ) {
		$end = gmdate( 'Y-m-d\TH:i:s\Z', time() - 300 );
		$start = gmdate( 'Y-m-d\TH:i:s\Z', time() - 300 - DAY_IN_SECONDS );
		$query = <<<'GRAPHQL'
query InsightsHTTP($zoneTag: string, $start: Time, $end: Time) {
 viewer { zones(filter: {zoneTag: $zoneTag}) {
  edge: httpRequestsAdaptiveGroups(limit: 600, orderBy: [count_DESC], filter: {datetime_geq: $start, datetime_lt: $end, requestSource: "eyeball", clientRequestHTTPHost_in: ["shongshoy.com", "www.shongshoy.com"]}) {count dimensions {edgeResponseStatus}}
  cache: httpRequestsAdaptiveGroups(limit: 50, orderBy: [count_DESC], filter: {datetime_geq: $start, datetime_lt: $end, requestSource: "eyeball", clientRequestHTTPHost_in: ["shongshoy.com", "www.shongshoy.com"]}) {count dimensions {cacheStatus}}
 } }
}
GRAPHQL;
		$r = self::query( $c, $query, $start, $end );
		if ( is_wp_error( $r ) ) { return $r; }
		$edge = self::aggregate( $r['edge'] ?? null, 'edgeResponseStatus' );
		$cache = self::aggregate( $r['cache'] ?? null, 'cacheStatus' );
		if ( null === $edge || null === $cache ) {
			return new WP_Error( 'ssi_cf_analytics_fields', 'Analytics response did not contain expected aggregates.' );
		}
		// Optional origin dimension is isolated so unavailable fields do not
		// discard the supported edge and cache summary.
		$query = <<<'GRAPHQL'
query InsightsOrigin($zoneTag: string, $start: Time, $end: Time) {
 viewer { zones(filter: {zoneTag: $zoneTag}) {
  origin: httpRequestsAdaptiveGroups(limit: 600, orderBy: [count_DESC], filter: {datetime_geq: $start, datetime_lt: $end, requestSource: "eyeball", clientRequestHTTPHost_in: ["shongshoy.com", "www.shongshoy.com"]}) {count dimensions {originResponseStatus}}
 } }
}
GRAPHQL;
		$o = self::query( $c, $query, $start, $end );
		$origin = is_wp_error( $o ) ? null : self::aggregate( $o['origin'] ?? null, 'originResponseStatus' );
		return array( 'zone' => $c['zone'], 'start' => $start, 'end' => $end, 'fetched' => time(), 'edge' => $edge, 'cache' => $cache, 'origin' => $origin );
	}
	public static function refresh() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Administrator permission required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ssi_cf_analytics_refresh' );
		$c = self::config();
		$r = is_wp_error( $c ) ? $c : SSI_DB::with_lock( 'cf_analytics_rate', static function () {
			$last = (int) get_option( 'ssi_cf_analytics_last_attempt', 0 );
			if ( $last > time() - 900 ) {
				return new WP_Error( 'ssi_cf_analytics_rate', 'Analytics refresh is limited to once every 15 minutes.' );
			}
			return update_option( 'ssi_cf_analytics_last_attempt', time(), false ) ? true : new WP_Error( 'ssi_cf_analytics_rate', 'Could not save refresh rate limit.' );
		} );
		if ( ! is_wp_error( $r ) ) {
			$r = self::collect( $c );
			if ( ! is_wp_error( $r ) && ! set_transient( self::CACHE, $r, DAY_IN_SECONDS ) ) {
				$r = new WP_Error( 'ssi_cf_analytics_cache', 'Could not save the bounded aggregate cache.' );
			}
		}
		set_transient( self::NOTICE . get_current_user_id(), is_wp_error( $r ) ? $r->get_error_message() : 'Cloudflare aggregate analytics refreshed.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=' . SSI_Cloudflare_Redirects::PAGE ) );
		exit;
	}
	private static function table( $title, $rows ) {
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( null === $rows ) { echo '<p>Unavailable for this token/dataset.</p>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>Group</th><th>Estimated requests</th></tr></thead><tbody>';
		foreach ( $rows as $key => $count ) {
			echo '<tr><td>' . esc_html( (string) $key ) . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	public static function render() {
		echo '<h2>Cloudflare HTTP analytics (optional)</h2>';
		$c = self::config();
		if ( is_wp_error( $c ) ) {
			echo '<p>' . esc_html( $c->get_error_message() ) . '</p>';
			return;
		}
		$n = get_transient( self::NOTICE . get_current_user_id() );
		delete_transient( self::NOTICE . get_current_user_id() );
		if ( is_string( $n ) ) { echo '<p>' . esc_html( $n ) . '</p>'; }
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ssi_cf_analytics_refresh' );
		echo '<input type="hidden" name="action" value="ssi_cf_analytics_refresh">';
		submit_button( 'Refresh 24-hour Cloudflare analytics', 'secondary', 'submit', false );
		echo '</form><p>Sampled aggregate HTTP requests, not unique visitors or per-rule hit counts. Refresh is rate-limited; no visitor-level logs are stored.</p>';
		$r = get_transient( self::CACHE );
		if ( ! is_array( $r ) || ( $r['zone'] ?? '' ) !== $c['zone'] ) { return; }
		echo '<p>UTC window: ' . esc_html( $r['start'] . ' – ' . $r['end'] ) . '</p>';
		self::table( 'Edge response status (includes 404 and 3xx from all causes)', $r['edge'] );
		self::table( 'Cache status', $r['cache'] );
		self::table( 'Origin response status (0 does not identify a cache miss)', $r['origin'] );
	}
}
