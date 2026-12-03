<?php
/** Optional browser-side GA4 collection. */
defined( 'ABSPATH' ) || exit;

final class SSI_GA4 {
	public static function enqueue() {
		if ( is_user_logged_in() || is_feed() || is_preview() || is_embed() || is_404() ) {
			return;
		}
		$id = SSI_Settings::measurement_id( SSI_Settings::get( 'ga4_measurement_id', '' ) );
		if ( ! is_string( $id ) || '' === $id ) {
			return;
		}
		wp_enqueue_script( 'ssi-ga4', SSI_URL . 'assets/ga4.js', array(), SSI_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'ssi-ga4', 'window.ssiGA4MeasurementId = ' . wp_json_encode( $id, JSON_HEX_TAG ) . ';', 'before' );
	}
}
