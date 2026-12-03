<?php
/** Maintenance settings. Existing integration credentials are preserved in storage. */
defined( 'ABSPATH' ) || exit;

final class SSI_Settings {
	public const OPTION = 'ssi_settings';

	public static function defaults() {
		return array(
			'maintenance_enabled' => 1,
			'ga4_collection_enabled' => 0,
			'ga4_measurement_id' => '',
			'sync_hour' => 3,
			'event_retention_days' => 30,
			'resolved_retention_days' => 30,
			'job_retention_days' => 14,
			'audit_posts_per_run' => 8,
			'link_posts_per_run' => 25,
			'links_per_run' => 20,
			'redirects_enabled' => 0,
			'redirect_observe_hits' => 0,
			'log_probe_404s' => 0,
			'log_http_errors' => 1,
			'log_http_client_errors' => 0,
			'media_redirect_base_url' => 'https://assets.shongshoy.com',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$settings = self::defaults();
		foreach ( $settings as $key => $default ) {
			if ( isset( $saved[ $key ] ) && is_scalar( $saved[ $key ] ) ) {
				$settings[ $key ] = $saved[ $key ];
			}
		}
		if ( ! isset( $saved['maintenance_enabled'] ) && isset( $saved['daily_sync_enabled'] ) && is_scalar( $saved['daily_sync_enabled'] ) ) {
			$settings['maintenance_enabled'] = (int) (bool) $saved['daily_sync_enabled'];
		}
		return $settings;
	}

	public static function get( $key, $fallback = null ) {
		$saved = get_option( self::OPTION, array() );
		if ( isset( $saved[ $key ] ) && is_scalar( $saved[ $key ] ) ) {
			return $saved[ $key ];
		}
		if ( 'maintenance_enabled' === $key && isset( $saved['daily_sync_enabled'] ) ) {
			return (int) (bool) $saved['daily_sync_enabled'];
		}
		return self::defaults()[ $key ] ?? $fallback;
	}

	public static function update( array $input ) {
		$saved = get_option( self::OPTION, array() );
		$updated = is_array( $saved ) ? $saved : array();
		foreach ( array( 'maintenance_enabled', 'redirects_enabled', 'log_http_errors', 'log_http_client_errors', 'log_probe_404s', 'redirect_observe_hits' ) as $flag ) {
			$updated[ $flag ] = '1' === ( $input[ $flag ] ?? '' ) ? 1 : 0;
		}
		$bounds = array(
			'sync_hour' => array( 0, 23 ),
			'event_retention_days' => array( 7, 365 ),
			'resolved_retention_days' => array( 7, 90 ),
			'job_retention_days' => array( 7, 90 ),
			'audit_posts_per_run' => array( 1, 15 ),
			'link_posts_per_run' => array( 1, 50 ),
			'links_per_run' => array( 1, 30 ),
		);
		foreach ( $bounds as $name => $range ) {
			$updated[ $name ] = SSI_Utils::bounded_int( $input[ $name ] ?? null, $range[0], $range[1], self::defaults()[ $name ] );
		}
		$origin = $input['media_redirect_base_url'] ?? self::get( 'media_redirect_base_url' );
		if ( ! is_string( $origin ) ) {
			return new WP_Error( 'ssi_invalid_media_origin', __( 'Enter a trusted HTTPS media hostname.', 'shongshoy-insights' ) );
		}
		$origin = rtrim( trim( $origin ), '/' );
		if ( '' !== $origin && ! preg_match( '~^https://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$~iD', $origin ) ) {
			return new WP_Error( 'ssi_invalid_media_origin', __( 'Enter an HTTPS origin without a port, path, or query.', 'shongshoy-insights' ) );
		}
		$updated['media_redirect_base_url'] = strtolower( $origin );
		$measurement_id = self::measurement_id( $input['ga4_measurement_id'] ?? self::get( 'ga4_measurement_id' ) );
		$ga4_enabled = '1' === ( $input['ga4_collection_enabled'] ?? '' );
		if ( is_wp_error( $measurement_id ) || ( $ga4_enabled && '' === $measurement_id ) ) {
			return new WP_Error( 'ssi_ga4_id', __( 'Enter a GA4 Measurement ID beginning with G- to enable tracking.', 'shongshoy-insights' ) );
		}
		$updated['ga4_measurement_id'] = $measurement_id;
		$updated['ga4_collection_enabled'] = (int) $ga4_enabled;

		if ( $updated === $saved || update_option( self::OPTION, $updated, false ) ) {
			return true;
		}
		return new WP_Error( 'ssi_setting_write', __( 'The maintenance settings could not be saved.', 'shongshoy-insights' ) );
	}
	public static function measurement_id( $value ) {
		$id = is_string( $value ) ? strtoupper( trim( $value ) ) : null;
		return '' === $id || ( is_string( $id ) && preg_match( '/^G-[A-Z0-9]{5,20}$/D', $id ) )
			? $id
			: new WP_Error( 'ssi_ga4_id', 'Enter a GA4 Measurement ID beginning with G-.' );
	}

}
