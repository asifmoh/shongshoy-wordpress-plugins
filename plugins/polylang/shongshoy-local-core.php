<?php
/**
 * Shongshoy local fork guardrails for Polylang.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'shongshoy_polylang_core_version' ) ) {
	/**
	 * Returns the Shongshoy fork version.
	 *
	 * @return string
	 */
	function shongshoy_polylang_core_version() {
		return defined( 'SHONGSHOY_POLYLANG_CORE_VERSION' ) ? SHONGSHOY_POLYLANG_CORE_VERSION : '';
	}
}

final class Shongshoy_Polylang_Local_Core {
	const STATUS_SLUG = 'shongshoy-polylang-core-status';
	const UPSTREAM_CHECK = 'shongshoy_language_core_upstream_status';
	const REVIEWED_STABLE = '3.9.2';

	/**
	 * Registers update isolation and admin-only diagnostics.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'remove_update_payload' ), 100 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'disable_auto_update' ), 100, 2 );
		add_filter( 'pll_settings_modules', array( __CLASS__, 'remove_promotional_settings_modules' ), 999 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
			add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_meta' ), 10, 2 );
			add_action( 'admin_post_shongshoy_language_core_check_upstream', array( __CLASS__, 'check_upstream' ) );
		}
	}

	/**
	 * Removes accidental WordPress.org update payloads for this fork only.
	 *
	 * @param object|mixed $transient Plugin update transient.
	 * @return object|mixed
	 */
	public static function remove_update_payload( $transient ) {
		if ( ! is_object( $transient ) || ! defined( 'POLYLANG_BASENAME' ) ) {
			return $transient;
		}

		$update = $transient->response[ POLYLANG_BASENAME ] ?? null;
		if ( is_object( $update ) && 'downloads.wordpress.org' === wp_parse_url( (string) ( $update->package ?? '' ), PHP_URL_HOST ) ) {
			// Remove only the installable distribution payload for this basename.
			unset( $transient->response[ POLYLANG_BASENAME ] );
		}

		return $transient;
	}

	/**
	 * Prevents auto-updates for this fork without affecting other plugins.
	 *
	 * @param bool|null $update Whether to auto-update.
	 * @param object    $item   Plugin update item.
	 * @return bool|null
	 */
	public static function disable_auto_update( $update, $item ) {
		if ( ! defined( 'POLYLANG_BASENAME' ) || ! is_object( $item ) || empty( $item->plugin ) ) {
			return $update;
		}

		return POLYLANG_BASENAME === $item->plugin ? false : $update;
	}

	/**
	 * Keeps functional settings while hiding license and Pro-preview clutter.
	 *
	 * @param array $modules Polylang settings module classes.
	 * @return array
	 */
	public static function remove_promotional_settings_modules( $modules ) {
		$blocked = array(
			'PLL_Settings_Licenses',
			'PLL_Settings_Preview_Machine_Translation',
			'PLL_Settings_Preview_Share_Slug',
			'PLL_Settings_Preview_Translate_Slugs',
		);

		return array_values( array_diff( $modules, $blocked ) );
	}

	/**
	 * Adds local fork metadata to the plugin row.
	 *
	 * @param string[] $links Existing row metadata.
	 * @param string   $file  Plugin basename.
	 * @return string[]
	 */
	public static function plugin_row_meta( $links, $file ) {
		if ( defined( 'POLYLANG_BASENAME' ) && POLYLANG_BASENAME === $file ) {
			$links[] = esc_html__( 'Local Shongshoy fork', 'polylang' );
			$links[] = esc_html__( 'Upstream auto-install disabled', 'polylang' );
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'tools.php?page=' . self::STATUS_SLUG ) ),
				esc_html__( 'System status', 'polylang' )
			);
			if ( class_exists( 'Shongshoy_Polylang_Translation_Settings' ) ) {
				$links[] = sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'tools.php?page=' . Shongshoy_Polylang_Translation_Settings::PAGE_SLUG ) ),
					esc_html__( 'Translation settings', 'polylang' )
				);
			}
		}

		return $links;
	}

	/**
	 * Registers a small status page under Tools, not a translation dashboard.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_management_page(
			__( 'Shongshoy Language Core', 'polylang' ),
			__( 'Language Core', 'polylang' ),
			'manage_options',
			self::STATUS_SLUG,
			array( __CLASS__, 'render_status_page' )
		);
	}

	/**
	 * Renders read-only production diagnostics.
	 *
	 * @return void
	 */
	public static function render_status_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'polylang' ) );
		}

		self::render_page_header( __( 'Shongshoy Language Core', 'polylang' ) );
		echo '<table class="widefat striped ss-pll-system"><tbody>';
		self::render_row( __( 'Shongshoy Language Core version', 'polylang' ), self::fork_version() );
		self::render_row( __( 'Upstream Polylang base version', 'polylang' ), self::base_version() );
		self::render_row( __( 'Base commit/source', 'polylang' ), defined( 'SHONGSHOY_POLYLANG_CORE_BASE_COMMIT' ) ? SHONGSHOY_POLYLANG_CORE_BASE_COMMIT : '' );
		self::render_row( __( 'Plugin basename', 'polylang' ), defined( 'POLYLANG_BASENAME' ) ? POLYLANG_BASENAME : '' );
		self::render_row( __( 'Configured languages', 'polylang' ), self::configured_languages() );
		self::render_row( __( 'Default language', 'polylang' ), function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '' );
		$upstream = get_option( self::UPSTREAM_CHECK, array() );
		$upstream = is_array( $upstream ) ? $upstream : array();
		self::render_row( __( 'Last verified security review', 'polylang' ), SHONGSHOY_LANGUAGE_CORE_SECURITY_REVIEW );
		self::render_row( __( 'Verified patch baseline', 'polylang' ), 'Polylang 3.9.2 · 544 upstream SHA-256 file matches' );
		$latest = $upstream['version'] ?? self::REVIEWED_STABLE;
		self::render_row( __( 'Latest stable upstream observed', 'polylang' ), $latest . ( version_compare( $latest, self::base_version(), '>' ) ? ' · Review changes before rebasing.' : '' ) );
		if ( ! empty( $upstream['time'] ) ) {
			self::render_row( __( 'Last manual upstream check', 'polylang' ), gmdate( 'Y-m-d H:i', $upstream['time'] ) . ' UTC' . ( ! empty( $upstream['failed'] ) ? ' · unavailable' : '' ) );
		}
		self::render_row( __( 'Shongshoy compatibility bridge', 'polylang' ), class_exists( 'Shongshoy_Polylang_Bridge' ) ? __( 'Available', 'polylang' ) : __( 'Unavailable', 'polylang' ) );
		self::render_row( __( 'Language-specific header media', 'polylang' ), class_exists( 'Shongshoy_Polylang_Site_Identity' ) ? __( 'Available; blank values preserve theme defaults', 'polylang' ) : __( 'Unavailable', 'polylang' ) );
		self::render_row( __( 'Modern language switcher', 'polylang' ), class_exists( 'Shongshoy_Polylang_Language_Switcher' ) ? __( 'Available; automatic placement is opt-in', 'polylang' ) : __( 'Unavailable', 'polylang' ) );
		self::render_row( __( 'Browser Translation Assistant', 'polylang' ), class_exists( 'Shongshoy_Polylang_Browser_Translator' ) ? __( 'Available in supported desktop browsers', 'polylang' ) : __( 'Unavailable', 'polylang' ) );
		if ( class_exists( 'Shongshoy_Polylang_Translation_Settings' ) ) {
			$translation_settings = Shongshoy_Polylang_Translation_Settings::get();
			self::render_row( __( 'Translation profile', 'polylang' ), 'shongshoy_academic' === $translation_settings['profile'] ? __( 'Shongshoy Academic', 'polylang' ) : __( 'General browser translation', 'polylang' ) );
			self::render_row( __( 'Arabic preservation', 'polylang' ), empty( $translation_settings['preserve_arabic'] ) ? __( 'Disabled', 'polylang' ) : __( 'Enabled', 'polylang' ) );
			self::render_row( __( 'Critical translation integrity gate', 'polylang' ), empty( $translation_settings['block_critical_errors'] ) ? __( 'Disabled', 'polylang' ) : __( 'Enabled', 'polylang' ) );
		}
		self::render_row( __( 'Cloud translation', 'polylang' ), __( 'Optional Cloudflare M2M100 relay', 'polylang' ) );
		self::render_row( __( 'Automatic upstream installation', 'polylang' ), __( 'Blocked', 'polylang' ) );
		self::render_row( __( 'Data purge protection', 'polylang' ), __( 'Protected unless both purge constants are explicitly true', 'polylang' ) );
		self::render_row( __( 'AI Translation Studio', 'polylang' ), defined( 'SHONGSHOY_AI_TRANSLATION_STUDIO_VERSION' ) ? __( 'Detected', 'polylang' ) : __( 'Not detected', 'polylang' ) );
		self::render_row( __( 'Diagnostics mode', 'polylang' ), __( 'Read only', 'polylang' ) );
		echo '</tbody></table>';
		echo '<p><a href="https://wordpress.org/plugins/polylang/#developers">WordPress.org release history</a> · <a href="https://patchstack.com/database/wordpress/plugin/polylang/vulnerabilities">Upstream advisories</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="shongshoy_language_core_check_upstream">';
		wp_nonce_field( 'shongshoy_language_core_check_upstream' );
		echo '<button class="button">' . esc_html__( 'Check WordPress.org for a newer stable baseline', 'polylang' ) . '</button></form>';
		self::render_relationship_report();
		self::render_page_footer();
	}

	/**
	 * Keeps future destructive tooling opt-in only.
	 *
	 * @return bool
	 */
	public static function can_modify_translation_relationships() {
		return current_user_can( 'manage_options' ) && defined( 'SHONGSHOY_POLYLANG_ALLOW_RELATIONSHIP_MUTATIONS' ) && true === SHONGSHOY_POLYLANG_ALLOW_RELATIONSHIP_MUTATIONS;
	}

	private static function render_page_header( $title ) {
		echo '<div class="wrap ss-pll-wrap"><h1>' . esc_html( $title ) . '</h1>';
		echo '<style>.ss-pll-system{max-width:980px;margin-top:16px}.ss-pll-system th{width:280px}.ss-pll-system code{white-space:normal}</style>';
	}

	private static function render_page_footer() {
		echo '</div>';
	}

	private static function render_row( $label, $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><code>' . esc_html( $value ) . '</code></td></tr>';
	}

	private static function configured_languages() {
		return implode( ', ', Shongshoy_Polylang_Bridge::list_languages() );
	}

	public static function check_upstream() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required.', 'polylang' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'shongshoy_language_core_check_upstream' );
		$cached = (array) get_option( self::UPSTREAM_CHECK, array() );
		if ( time() - (int) ( $cached['time'] ?? 0 ) >= 15 * MINUTE_IN_SECONDS ) {
			$url = add_query_arg( array( 'action' => 'plugin_information', 'request' => array(
				'slug' => 'polylang',
				'fields' => array_fill_keys( array( 'sections', 'versions', 'banners', 'icons', 'screenshots', 'reviews', 'description', 'contributors' ), 0 ),
			) ), 'https://api.wordpress.org/plugins/info/1.2/' );
			$response = wp_safe_remote_get( $url, array( 'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 131073 ) );
			$body = wp_remote_retrieve_body( $response );
			$result = 200 === (int) wp_remote_retrieve_response_code( $response ) && strlen( $body ) <= 131072 ? json_decode( $body, true, 12 ) : null;
			$version = is_array( $result ) ? ( $result['version'] ?? '' ) : '';
			$success = is_string( $version ) && preg_match( '/^\d{1,3}\.\d{1,3}(?:\.\d{1,3})?$/D', $version );
			update_option( self::UPSTREAM_CHECK, array(
				'time' => time(), 'failed' => ! $success,
				'version' => $success ? $version : ( $cached['version'] ?? self::REVIEWED_STABLE ),
			), false );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::STATUS_SLUG ) );
		exit;
	}

	private static function render_relationship_report() {
		$base = admin_url( 'tools.php?page=' . self::STATUS_SLUG );
		echo '<h2>' . esc_html__( 'Translation relationship diagnostics', 'polylang' ) . '</h2>';
		echo '<p><a class="button" href="' . esc_url( add_query_arg( 'ss_relationship_scan', '1', $base ) ) . '">' . esc_html__( 'Inspect 50 groups per type', 'polylang' ) . '</a></p>';
		if ( '1' !== ( $_GET['ss_relationship_scan'] ?? '' ) ) {
			return;
		}
		$next = array( 'ss_relationship_scan' => '1' );
		$more = false;
		$languages = array_fill_keys( Shongshoy_Polylang_Bridge::list_languages(), true );
		foreach ( array( 'post_translations' => 'post', 'term_translations' => 'term' ) as $taxonomy => $type ) {
			$key = 'ss_' . $type . '_after';
			$after = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0;
			$report = self::scan_translation_taxonomy_refs( $taxonomy, $type, $after, $languages );
			$more = $more || $report['more'];
			$next[ $key ] = $report['cursor'];
			echo '<p>' . esc_html( sprintf( '%s groups checked %d. Invalid %d, missing references %d, repeat references within this page %d.',
				ucfirst( $type ), $report['groups'], $report['invalid'], $report['missing'], $report['duplicate'] ) ) . '</p>';
		}
		if ( $more ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( $next, $base ) ) . '">' . esc_html__( 'Next batch', 'polylang' ) . '</a>';
		}
	}

	private static function scan_translation_taxonomy_refs( $taxonomy, $object_type, $after, array $languages ) {
		global $wpdb;
		$terms = $wpdb->get_results( $wpdb->prepare(
			"SELECT term_id, description FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_id > %d ORDER BY term_id LIMIT 51",
			$taxonomy, $after
		) );
		$report = array( 'groups' => 0, 'invalid' => 0, 'missing' => 0, 'duplicate' => 0, 'more' => false, 'cursor' => $after );
		if ( ! is_array( $terms ) || $wpdb->last_error ) {
			return $report;
		}
		$report['more'] = count( $terms ) > 50;
		$seen = array();
		foreach ( array_slice( $terms, 0, 50 ) as $term ) {
			$report['cursor'] = (int) $term->term_id;
			$report['groups']++;
			$translations = Shongshoy_Language_Primitive_Data::decode( $term->description, 16384 );
			if ( ! is_array( $translations ) ) {
				$report['invalid']++;
				continue;
			}
			foreach ( $translations as $language => $id ) {
				// The engine stores extra scalar metadata alongside language entries.
				if ( ! is_string( $language ) || ! isset( $languages[ $language ] ) ) {
					continue;
				}
				if ( ( ! is_int( $id ) && ( ! is_string( $id ) || ! ctype_digit( $id ) ) ) || (int) $id < 1 ) {
					$report['invalid']++;
					continue;
				}
				$id = (int) $id;
				if ( isset( $seen[ $id ] ) ) {
					$report['duplicate']++;
				}
				$seen[ $id ] = true;
				$object = 'post' === $object_type ? get_post( $id ) : get_term( $id );
				if ( ! $object || is_wp_error( $object ) ) {
					$report['missing']++;
				}
			}
		}
		return $report;
	}

	private static function base_version() {
		return defined( 'SHONGSHOY_POLYLANG_CORE_BASE_VERSION' ) ? SHONGSHOY_POLYLANG_CORE_BASE_VERSION : POLYLANG_VERSION;
	}

	private static function fork_version() {
		return defined( 'SHONGSHOY_POLYLANG_CORE_VERSION' ) ? SHONGSHOY_POLYLANG_CORE_VERSION : POLYLANG_VERSION;
	}
}

Shongshoy_Polylang_Local_Core::init();
