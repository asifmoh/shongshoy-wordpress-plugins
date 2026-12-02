<?php
/** Authenticated, bounded translation transport; no routing/relationship changes. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Polylang_Cloud_Translator {

	const OPTION = 'shongshoy_polylang_cloud_connection';
	const USAGE = 'shongshoy_polylang_cloud_usage';
	const TEST = 'shongshoy_polylang_cloud_test';
	const MODEL = '@cf/meta/m2m100-1.2b';
	const VERSION = '1.0.0';
	const MAX_CHARS = 300;

	public static function init() {
		if ( ! is_admin() ) { return; }
		add_action( 'wp_ajax_' . self::TEST, array( __CLASS__, 'test' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function valid_url( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 ) { return false; }
		$p = wp_parse_url( $url );
		return is_array( $p ) && 'https' === ( $p['scheme'] ?? '' ) && ! empty( $p['host'] )
			&& ! filter_var( $p['host'], FILTER_VALIDATE_IP ) && false !== strpos( $p['host'], '.' )
			&& ! preg_match( '/\.(?:local|localhost)$/i', $p['host'] )
			&& '/translate' === ( $p['path'] ?? '' ) && ( ! isset( $p['port'] ) || 443 === $p['port'] )
			&& ! isset( $p['user'] ) && ! isset( $p['pass'] ) && ! isset( $p['query'] ) && ! isset( $p['fragment'] );
	}

	private static function secret() {
		if ( defined( 'SHONGSHOY_PLL_TRANSLATION_SECRET' ) ) { return is_string( SHONGSHOY_PLL_TRANSLATION_SECRET ) && preg_match( '/^[A-Za-z0-9_+\/=.-]{32,256}$/D', SHONGSHOY_PLL_TRANSLATION_SECRET ) ? SHONGSHOY_PLL_TRANSLATION_SECRET : ''; }
		$saved = get_option( self::OPTION, array() ); $saved = is_array( $saved ) ? $saved : array(); $value = $saved['secret'] ?? '';
		if ( ! is_string( $value ) || strlen( $value ) > 480 || ! function_exists( 'openssl_decrypt' ) ) { return ''; }
		$p = explode( ':', $value );
		if ( count( $p ) !== 4 || 'v1' !== $p[0] ) { return ''; }
		$iv = base64_decode( $p[1], true ); $tag = base64_decode( $p[2], true ); $cipher = base64_decode( $p[3], true );
		if ( false === $iv || 12 !== strlen( $iv ) || false === $tag || 16 !== strlen( $tag ) || false === $cipher ) { return ''; }
		$plain = openssl_decrypt( $cipher, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag );
		return is_string( $plain ) && preg_match( '/^[A-Za-z0-9_+\/=.-]{32,256}$/D', $plain ) ? $plain : '';
	}

	private static function connection() {
		$saved = get_option( self::OPTION, array() );
		$url = is_array( $saved ) && is_string( $saved['url'] ?? null ) ? $saved['url'] : '';
		return array( $url, self::secret() );
	}

	public static function status() {
		list( $url, $secret ) = self::connection();
		return array( 'url' => $url, 'configured' => self::valid_url( $url ) && strlen( $secret ) >= 32,
			'revision' => hash_hmac( 'sha256', $url . '|' . $secret, wp_salt( 'nonce' ) ),
			'constant' => defined( 'SHONGSHOY_PLL_TRANSLATION_SECRET' ), 'model' => self::MODEL );
	}

	public static function save_connection( $input ) {
		if ( ! is_array( $input ) ) { return new WP_Error( 'input', __( 'Invalid translation connection settings.', 'polylang' ) ); }
		foreach ( array( 'url', 'secret', 'clear' ) as $field ) { if ( isset( $input[ $field ] ) && ! is_string( $input[ $field ] ) && ! is_int( $input[ $field ] ) ) { return new WP_Error( 'input', __( 'Invalid translation connection settings.', 'polylang' ) ); } }
		$old = get_option( self::OPTION, array() ); $old = is_array( $old ) ? $old : array();
		$url = isset( $input['url'] ) && is_string( $input['url'] ) ? trim( $input['url'] ) : ( $old['url'] ?? '' );
		if ( $url && ! self::valid_url( $url ) ) { return new WP_Error( 'url', __( 'Use a public HTTPS Worker URL ending exactly in /translate, without query parameters.', 'polylang' ) ); }
		$secret = isset( $input['secret'] ) && is_string( $input['secret'] ) ? trim( $input['secret'] ) : '';
		$old_host = wp_parse_url( is_string( $old['url'] ?? null ) ? $old['url'] : '', PHP_URL_HOST );
		if ( $old_host && $url && $old_host !== wp_parse_url( $url, PHP_URL_HOST ) && ! empty( $old['secret'] ) && ! $secret && empty( $input['clear'] )
			&& ! defined( 'SHONGSHOY_PLL_TRANSLATION_SECRET' ) ) {
			return new WP_Error( 'secret', __( 'Enter a secret for the new Worker host or clear the old one.', 'polylang' ) );
		}
		if ( $secret && ! defined( 'SHONGSHOY_PLL_TRANSLATION_SECRET' ) ) {
			if ( ! preg_match( '/^[A-Za-z0-9_+\/=.-]{32,256}$/D', $secret ) ) { return new WP_Error( 'secret', __( 'Use a random secret of 32 to 256 ASCII letters, digits or token characters.', 'polylang' ) ); }
			if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) { return new WP_Error( 'encryption', __( 'Secret encryption is unavailable. Configure SHONGSHOY_PLL_TRANSLATION_SECRET in wp-config.php.', 'polylang' ) ); }
			try { $iv = random_bytes( 12 ); } catch ( Exception $e ) { return new WP_Error( 'encryption', __( 'Secure secret encryption is unavailable. Retry later.', 'polylang' ) ); }
			$tag = '';
			$cipher = openssl_encrypt( $secret, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false === $cipher ) { return new WP_Error( 'encryption', __( 'The secret could not be encrypted.', 'polylang' ) ); }
			$old['secret'] = 'v1:' . base64_encode( $iv ) . ':' . base64_encode( $tag ) . ':' . base64_encode( $cipher );
		}
		if ( ! empty( $input['clear'] ) ) { unset( $old['secret'] ); }
		$old['url'] = $url;
		if ( ! update_option( self::OPTION, $old, false ) && get_option( self::OPTION ) !== $old ) { return new WP_Error( 'storage', __( 'The translation connection could not be saved. Retry later.', 'polylang' ) ); }
		return true;
	}

	public static function language( $code ) { return strtolower( explode( '-', str_replace( '_', '-', (string) $code ) )[0] ); }

	private static function reserve( $characters ) {
		global $wpdb;
		$name = 'sspll_budget_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 30 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $name ) ) ) { return new WP_Error( 'busy', __( 'Translation is busy. Resume shortly.', 'polylang' ) ); }
		try {
			wp_cache_delete( self::USAGE, 'options' ); $usage = get_option( self::USAGE, array() );
			$day = gmdate( 'Ymd' );
			if ( ! is_array( $usage ) || ( $usage['day'] ?? '' ) !== $day ) { $usage = array( 'day' => $day, 'characters' => 0, 'requests' => 0 ); }
			$usage['characters'] = max( 0, (int) ( $usage['characters'] ?? 0 ) ); $usage['requests'] = max( 0, (int) ( $usage['requests'] ?? 0 ) );
			$settings = Shongshoy_Polylang_Translation_Settings::get();
			if ( $usage['characters'] + $characters > $settings['cloud_daily_characters'] ) { return new WP_Error( 'budget', __( 'The site daily translation character budget is exhausted. Resume after the UTC daily reset or ask the administrator.', 'polylang' ) ); }
			$rate = get_user_meta( get_current_user_id(), '_shongshoy_pll_cloud_rate', true ); $minute = (int) floor( time() / 60 );
			$count = is_array( $rate ) && ( $rate['minute'] ?? 0 ) === $minute ? (int) $rate['count'] : 0;
			if ( $count >= 120 ) { return new WP_Error( 'rate', __( 'Translation request rate reached. Wait one minute and resume.', 'polylang' ) ); }
			if ( false === update_user_meta( get_current_user_id(), '_shongshoy_pll_cloud_rate', array( 'minute' => $minute, 'count' => $count + 1 ) ) ) { return new WP_Error( 'storage', __( 'Translation rate accounting could not be saved. Retry later.', 'polylang' ) ); }
			$usage['characters'] += $characters; ++$usage['requests'];
			if ( ! update_option( self::USAGE, $usage, false ) ) { return new WP_Error( 'storage', __( 'Translation budget accounting could not be saved. Retry later.', 'polylang' ) ); }
			return true;
		} finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); }
	}

	public static function call( $text = null, $source = 'bn', $target = 'en' ) {
		list( $url, $secret ) = self::connection();
		if ( ! self::valid_url( $url ) || strlen( $secret ) < 32 ) { return new WP_Error( 'configuration', __( 'Cloudflare translation is not configured. Ask the administrator to save the Worker URL and secret.', 'polylang' ) ); }
		$health = null === $text;
		if ( ! $health ) {
			$length = is_string( $text ) ? preg_match_all( '/./us', $text ) : false;
			if ( false === $length || ! $length || $length > self::MAX_CHARS || strlen( $text ) > 2400 ) { return new WP_Error( 'chunk', __( 'The translation part is invalid or too large. Reload the source and use smaller parts.', 'polylang' ) ); }
			$reserved = self::reserve( $length ); if ( is_wp_error( $reserved ) ) { return $reserved; }
		}
		$args = array(
			'timeout'             => $health ? 5 : 23,
			'redirection'         => 0,
			'limit_response_size' => 16001,
			'headers'             => array( 'Authorization' => 'Bearer ' . $secret, 'Accept' => 'application/json', 'Content-Type' => 'application/json' ),
		);
		$response = $health
			? wp_safe_remote_get( substr( $url, 0, -10 ) . '/health', $args )
			: wp_safe_remote_post( $url, array_merge( $args, array( 'body' => wp_json_encode( array( 'text' => $text, 'source_lang' => self::language( $source ), 'target_lang' => self::language( $target ) ) ) ) ) );
		if ( is_wp_error( $response ) ) { return new WP_Error( 'connection', __( 'The translation service did not respond. Completed parts remain available to resume in this editor tab.', 'polylang' ) ); }
		$code = wp_remote_retrieve_response_code( $response ); $type = wp_remote_retrieve_header( $response, 'content-type' );
		$body = wp_remote_retrieve_body( $response );
		$data = is_string( $type ) && preg_match( '~^application/json(?:\s*;|$)~i', $type )
			&& is_string( $body ) && strlen( $body ) <= 16000 ? json_decode( $body, true, 12 ) : null;

		if ( 200 !== $code || ! is_array( $data ) || true !== ( $data['success'] ?? false ) ) {
			$message = 429 === $code ? __( 'Cloudflare is busy or its quota is reached. Wait and resume; the original post is unchanged.', 'polylang' ) : __( 'Cloudflare translation failed or returned an invalid response. Check the connection test. The original post is unchanged.', 'polylang' );
			return new WP_Error( 'worker', $message );
		}
		if ( self::VERSION !== ( $data['worker_version'] ?? '' ) || self::MODEL !== ( $data['model'] ?? '' ) ) { return new WP_Error( 'version', __( 'Deploy the matching Shongshoy translation Worker, not the chat Worker.', 'polylang' ) ); }
		if ( $health ) {
			if ( ! is_array( $data['languages'] ?? null ) || count( $data['languages'] ) > 150 || count( array_filter( $data['languages'], static function ( $lang ) { return is_string( $lang ) && preg_match( '/^[a-z]{2,3}$/D', $lang ); } ) ) !== count( $data['languages'] ) || 300 !== ( $data['max_characters'] ?? 0 ) ) {
				return new WP_Error( 'protocol', __( 'The Worker returned an invalid language-capability response. Deploy the provided translation Worker.', 'polylang' ) );
			}

			return $data;
		}
		$output = $data['translated_text'] ?? null;
		if ( ! is_string( $output ) || ! trim( $output ) || strlen( $output ) > 12000 || ! preg_match( '//u', $output ) || preg_match( '~</?[a-z][^>]*>~i', $output ) ) { return new WP_Error( 'output', __( 'The translation output was empty or unsafe. Resume or review the source part.', 'polylang' ) ); }

		return $output;
	}

	public static function test() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::TEST, 'nonce', false ) ) { wp_send_json_error( array( 'message' => __( 'Not authorized.', 'polylang' ) ), 403 ); }
		$translate = isset( $_POST['operation'] ) && 'translate' === $_POST['operation'];
		$result = $translate ? self::call( 'আমি একটি বই পড়ছি।', 'bn', 'en' ) : self::call();
		if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
		wp_send_json_success( array( 'message' => $translate ? $result : __( 'Worker connection verified. No translation inference was used.', 'polylang' ) ) );
	}

	public static function enqueue( $hook ) {
		if ( 'tools_page_' . Shongshoy_Polylang_Translation_Settings::PAGE_SLUG !== $hook ) { return; }
		wp_enqueue_style( 'sspll-translation-settings', plugin_dir_url( POLYLANG_FILE ) . 'assets/translation-settings.css', array(), SHONGSHOY_POLYLANG_CORE_VERSION );
		wp_enqueue_script( 'sspll-cloud-settings', plugin_dir_url( POLYLANG_FILE ) . 'assets/cloud-translation-settings.js', array(), SHONGSHOY_POLYLANG_CORE_VERSION, true );
		wp_localize_script( 'sspll-cloud-settings', 'SSPLLCloudSettings', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::TEST ), 'error' => __( 'The test did not complete. Save settings and retry.', 'polylang' ) ) );
	}
}

Shongshoy_Polylang_Cloud_Translator::init();
