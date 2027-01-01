<?php
/** Optional origin-only rule totals. No per-request SQL writes or visitor identifiers. */
defined( 'ABSPATH' ) || exit;

final class SSI_Redirect_Hits {
	private const GROUP = 'ssi_redirect_origin_hits';
	private const STATE = 'ssi_redirect_hit_flush';

	public static function record( $id ) {
		if ( ! wp_using_ext_object_cache() || ! SSI_Settings::get( 'redirect_observe_hits' ) ) {
			return;
		}
		$key = gmdate( 'Y-m-d' ) . ':' . (int) $id;
		try {
			if ( ! wp_cache_add( $key, 1, self::GROUP, 4 * DAY_IN_SECONDS ) ) {
				wp_cache_incr( $key, 1, self::GROUP );
			}
		} catch ( Throwable $error ) {
			// A counter outage must leave the redirect response valid.
			return;
		}
	}

	public static function flush( $deadline ) {
		global $wpdb;
		if ( ! wp_using_ext_object_cache() || ! SSI_Settings::get( 'redirect_observe_hits' ) ) {
			return array( 'state' => 'complete', 'written' => 0 );
		}
		$table = SSI_DB::table( 'redirects' );
		$yesterday = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$state = get_option( self::STATE, array() );
		$day = $state['day'] ?? $yesterday;
		if ( ! is_string( $day ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $day ) || $day < gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) ) {
			$day = $yesterday;
			$state = array();
		}
		if ( ! empty( $state['complete'] ) ) {
			if ( $day === $yesterday ) {
				return array( 'state' => 'complete', 'written' => 0 );
			}
			$day = gmdate( 'Y-m-d', strtotime( $day . ' UTC' ) + DAY_IN_SECONDS );
			$state = array();
		}
		$cursor = (int) ( $state['cursor'] ?? 0 );
		$written = 0;
		$complete = false;
		$end = (int) ( $state['end'] ?? $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ) );
		$batches = 0;
		while ( microtime( true ) < $deadline && ++$batches <= 100 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE id>%d AND id<=%d ORDER BY id LIMIT 200", $cursor, $end ) );
			if ( $wpdb->last_error ) {
				return array( 'state' => 'error', 'written' => $written );
			}
			if ( ! $ids ) {
				$complete = true;
				break;
			}
			$keys = array_map( static fn( $id ) => $day . ':' . $id, $ids );
			$counts = wp_cache_get_multiple( $keys, self::GROUP );
			foreach ( $ids as $index => $id ) {
				if ( microtime( true ) >= $deadline ) {
					break 2;
				}
				$count = absint( $counts[ $keys[ $index ] ] ?? 0 );
				if ( $count ) {
					$changed = $wpdb->query( $wpdb->prepare(
						"UPDATE {$table} SET hits=hits+%d,observed_day=%s WHERE id=%d AND (observed_day IS NULL OR observed_day<%s)",
						$count, $day, $id, $day
					) );
					if ( false === $changed ) {
						return array( 'state' => 'error', 'written' => $written );
					}
					$written += $changed;
				}
				$cursor = (int) $id;
			}
		}
		update_option( self::STATE, array( 'day' => $day, 'cursor' => $cursor, 'end' => $end, 'complete' => $complete ), false );
		return array( 'state' => $complete ? 'complete' : 'partial', 'written' => $written );
	}
}
