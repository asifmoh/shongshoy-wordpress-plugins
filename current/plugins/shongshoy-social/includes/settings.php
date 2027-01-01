<?php
namespace Shongshoy\Social;

defined( 'ABSPATH' ) || exit;

final class Settings {
	public static function defaults(): array {
		return array(
			'live_enabled'        => false,
			'paused'              => false,
			'dry_run'             => true,
			'timezone'            => 'Europe/Berlin',
			'facebook_app_id'     => '',
			'facebook_config_id'  => '',
			'graph_version'       => 'v26.0',
			'facebook_comments'   => false,
			'facebook_insights'   => false,
			'google_client_id'    => '',
			'youtube_upload'      => false,
			'youtube_manage'      => false,
			'youtube_comments'    => false,
			'ai_provider'         => 'manual',
			'ai_model'            => '',
			'ai_authorized'       => false,
			'ollama_url'          => '',
			'max_output_tokens'   => 2500,
			'input_price'         => 0,
			'output_price'        => 0,
			'retention_days'      => 30,
			'daily_reply_limit'   => 10,
			'user_cooldown_hours' => 168,
			'auto_replies'        => false,
			'auto_categories'     => array( 'acknowledgement' ),
			'editorial_policy'    => 'Write clearly and rigorously. Prioritize evidence, logical validity, intellectual honesty, and scientific accuracy. Identify unsupported claims and fallacies explicitly. Avoid fabricated evidence, false equivalence, straw-man arguments, unnecessary rhetorical neutrality, and repetitive AI-generated language. Distinguish established facts, interpretations, and uncertainty. Critique ideas and claims rather than targeting people because of protected characteristics.',
		);
	}
	public static function all(): array {
		$raw = get_option( 'shss_settings', array() );
		return array_merge( self::defaults(), is_array( $raw ) ? $raw : array() ); }
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null; }
	public static function public_values(): array {
		$out = self::all();
		foreach ( array( 'facebook', 'google', 'openai', 'anthropic', 'ollama' ) as $provider ) {
			$key                                 = Secrets::get( $provider );
			$out[ $provider . '_secret_stored' ] = ! is_wp_error( $key ) && ! empty( $key ); }
		$out['encryption_available'] = Secrets::available();
		$out['facebook_callback']    = OAuth::callback_url( 'facebook' );
		$out['google_callback']      = OAuth::callback_url( 'google' );
		return $out;
	}
	public static function save( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Support::error( 'permission', 'Administrator access required.', 403 ); }
		$out = self::all();
		foreach ( array( 'live_enabled', 'paused', 'dry_run', 'facebook_comments', 'facebook_insights', 'youtube_upload', 'youtube_manage', 'youtube_comments', 'ai_authorized' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$out[ $key ] = true === $input[ $key ]; }
		}
		$out['auto_replies'] = false;
		foreach ( array( 'facebook_app_id', 'facebook_config_id', 'google_client_id', 'ai_model' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = Support::text( $input[ $key ], 255 ); }
		}
		if ( isset( $input['graph_version'] ) ) {
			if ( ! is_string( $input['graph_version'] ) || ! preg_match( '/^v[2-9][0-9]\.0$/', $input['graph_version'] ) ) {
				return Support::error( 'version', 'A versioned Graph API value such as v26.0 is required.' ); }
			$out['graph_version'] = $input['graph_version'];
		}
		if ( isset( $input['timezone'] ) ) {
			try {
				new \DateTimeZone( (string) $input['timezone'] );
				$out['timezone'] = (string) $input['timezone'];
			} catch ( \Throwable $e ) {
				return Support::error( 'timezone', 'Invalid timezone.' ); }
		}
		if ( isset( $input['ai_provider'] ) ) {
			if ( ! in_array( $input['ai_provider'], array( 'manual', 'openai', 'anthropic', 'ollama' ), true ) ) {
				return Support::error( 'provider', 'Unknown AI provider.' );
			} $out['ai_provider'] = $input['ai_provider']; }
		if ( isset( $input['ollama_url'] ) ) {
			$url = Support::url( $input['ollama_url'] );
			if ( $url && ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! wp_http_validate_url( $url ) || wp_parse_url( $url, PHP_URL_QUERY ) || wp_parse_url( $url, PHP_URL_USER ) ) ) {
				return Support::error( 'ollama_url', 'Use a publicly reachable HTTPS Ollama reverse proxy without URL credentials or query parameters.' ); }
			$out['ollama_url'] = untrailingslashit( $url );
		}
		foreach ( array(
			'max_output_tokens'   => array( 128, 16000 ),
			'retention_days'      => array( 7, 365 ),
			'daily_reply_limit'   => array( 0, 100 ),
			'user_cooldown_hours' => array( 24, 720 ),
		) as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = min( $range[1], max( $range[0], (int) $input[ $key ] ) ); }
		}
		foreach ( array( 'input_price', 'output_price' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = min( 10000, max( 0, (float) $input[ $key ] ) ); }
		}
		if ( isset( $input['editorial_policy'] ) ) {
			$out['editorial_policy'] = Support::body( $input['editorial_policy'], 12000 ); }
		if ( isset( $input['auto_categories'] ) && is_array( $input['auto_categories'] ) ) {
			$out['auto_categories'] = array_values( array_intersect( array( 'acknowledgement', 'faq' ), $input['auto_categories'] ) ); }
		foreach ( array( 'facebook', 'google', 'openai', 'anthropic', 'ollama' ) as $provider ) {
			if ( ! empty( $input[ 'clear_' . $provider ] ) ) {
				$result = Secrets::set( $provider, array() ); } elseif ( isset( $input[ $provider . '_secret' ] ) && is_string( $input[ $provider . '_secret' ] ) && '' !== trim( $input[ $provider . '_secret' ] ) ) {
				$result = Secrets::set( $provider, array( 'secret' => trim( $input[ $provider . '_secret' ] ) ) ); } else {
					continue; }
				if ( is_wp_error( $result ) ) {
					return $result; }
		}
		update_option( 'shss_settings', $out, false );
		Logger::write( 'info', 'settings_saved', 'Social settings updated by an administrator.' );
		return self::public_values();
	}
	public static function export(): array {
		return array(
			'plugin'           => 'shongshoy-social',
			'version'          => SHSS_VERSION,
			'settings'         => self::all(),
			'contains_secrets' => false,
		); }
}
