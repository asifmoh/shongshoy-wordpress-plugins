<?php
/**
 * Language-specific site identity and SEO fallbacks for Shongshoy.
 *
 * WordPress stores the site title and tagline as global options. Polylang can
 * translate those strings, but an empty translation falls back to the global
 * value. This layer provides an explicit fallback for each configured language
 * and keeps SEO integrations consistent with the visible site name.
 *
 * @package Polylang
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/shongshoy-site-identity-context.php';

final class Shongshoy_Polylang_Site_Identity {
	const OPTION_NAME = 'shongshoy_polylang_site_identity';
	const PAGE_SLUG   = 'shongshoy-polylang-site-identity';
	const LOGO_WIDTH_DESKTOP = 320;
	const LOGO_WIDTH_TABLET  = 280;
	const LOGO_WIDTH_MOBILE  = 240;

	public static function init() {
		add_filter( 'option_blogname', array( __CLASS__, 'filter_blogname' ), 999 );
		add_filter( 'option_blogdescription', array( __CLASS__, 'filter_blogdescription' ), 999 );
		add_filter( 'theme_mod_custom_logo', array( __CLASS__, 'filter_custom_logo' ), 999 );
		add_filter( 'theme_mod_colormag_retina_logo', array( __CLASS__, 'filter_retina_logo' ), 999 );
		add_action( 'wp_head', array( __CLASS__, 'print_logo_size_css' ), 99 );
		add_filter( 'rest_index', array( __CLASS__, 'localized_rest_index' ), 20, 2 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 40 );
			add_action( 'admin_post_shongshoy_save_site_identity', array( __CLASS__, 'save' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		}
	}

	/**
	 * Keeps admin, AJAX and REST responses on the stored WordPress value.
	 *
	 * @return bool
	 */
	private static function is_frontend_request() {
		return ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	private static function current_language() {
		return Shongshoy_Site_Identity_Context::language();
	}

	private static function identities() {
		$value = get_option( self::OPTION_NAME, array() );
		return is_array( $value ) ? $value : array();
	}

	private static function text_value( $value ) {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	private static function image_id( $value ) {
		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	private static function identity_for( $lang ) {
		$identities = self::identities();
		$value      = isset( $identities[ $lang ] ) && is_array( $identities[ $lang ] ) ? $identities[ $lang ] : array();
		$logo_id    = isset( $value['logo_id'] ) ? self::image_id( $value['logo_id'] ) : 0;

		// In .13 the optional custom-header field could render beside the theme
		// logo. Treat that stored image as the language logo when no explicit
		// logo was selected, without rewriting the option during a frontend hit.
		if ( ! $logo_id && isset( $value['header_image_id'] ) ) {
			$logo_id = self::image_id( $value['header_image_id'] );
		}
		$retina_logo_id = isset( $value['retina_logo_id'] ) ? self::image_id( $value['retina_logo_id'] ) : 0;
		if ( ! $retina_logo_id && $logo_id ) {
			$retina_logo_id = $logo_id;
		}

		return array(
			'title'           => isset( $value['title'] ) ? self::text_value( $value['title'] ) : '',
			'tagline'         => isset( $value['tagline'] ) ? self::text_value( $value['tagline'] ) : '',
			'description'     => isset( $value['description'] ) ? self::text_value( $value['description'] ) : '',
			'logo_id'         => $logo_id,
			'retina_logo_id'  => $retina_logo_id,
			'logo_width_desktop' => self::sanitize_logo_width( isset( $value['logo_width_desktop'] ) ? $value['logo_width_desktop'] : 0, self::LOGO_WIDTH_DESKTOP ),
			'logo_width_tablet'  => self::sanitize_logo_width( isset( $value['logo_width_tablet'] ) ? $value['logo_width_tablet'] : 0, self::LOGO_WIDTH_TABLET ),
			'logo_width_mobile'  => self::sanitize_logo_width( isset( $value['logo_width_mobile'] ) ? $value['logo_width_mobile'] : 0, self::LOGO_WIDTH_MOBILE ),
		);
	}

	private static function current_identity() {
		return self::for_language( self::current_language() );
	}

	public static function for_language( $lang ) {
		$lang = is_string( $lang ) ? sanitize_key( $lang ) : '';
		$identity = self::identity_for( $lang );

		foreach ( array( 'title' => 'blogname', 'tagline' => 'blogdescription' ) as $field => $option ) {
			if ( '' === $identity[ $field ] ) {
				$value = self::raw_wp_option( $option );
				$identity[ $field ] = $value && $lang && function_exists( 'pll_translate_string' ) && did_action( 'pll_pre_init' )
					? pll_translate_string( $value, $lang )
					: $value;
			}
		}
		if ( '' === $identity['description'] ) {
			$identity['description'] = $identity['tagline'];
		}

		return $identity;
	}

	private static function raw_wp_option( $name ) {
		// WordPress caches raw option strings by site. Avoid applying option
		// filters recursively while resolving an explicit identity fallback.
		$autoloaded = wp_load_alloptions();
		$value = $autoloaded[ $name ] ?? wp_cache_get( $name, 'options' );
		if ( is_string( $value ) ) {
			return $value;
		}

		// A site can explicitly opt either WordPress setting out of autoload.
		global $wpdb;
		static $uncached = array();
		$cache_key = get_current_blog_id() . ':' . $name;
		if ( ! array_key_exists( $cache_key, $uncached ) ) {
			$uncached[ $cache_key ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		}
		return $uncached[ $cache_key ];
	}

	public static function localized_rest_index( $response, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request ) {
			return $response;
		}
		$language = $request->get_param( 'lang' );
		if ( ! is_string( $language ) || ! Shongshoy_Polylang_Bridge::language_exists( $language ) ) {
			return $response;
		}
		$data = $response->get_data();
		$identity = Shongshoy_Polylang_Bridge::site_identity( $language );
		$data['name'] = $identity['title'];
		$data['description'] = $identity['tagline'];
		$response->set_data( $data );
		return $response;
	}

	public static function filter_blogname( $value ) {
		if ( ! self::is_frontend_request() ) {
			return $value;
		}

		$identity = self::identity_for( self::current_language() );
		return '' !== $identity['title'] ? $identity['title'] : $value;
	}

	public static function filter_blogdescription( $value ) {
		if ( ! self::is_frontend_request() ) {
			return $value;
		}

		$identity = self::identity_for( self::current_language() );
		return '' !== $identity['tagline'] ? $identity['tagline'] : $value;
	}

	/**
	 * Overrides the theme's custom-logo attachment only when this language owns one.
	 *
	 * @param mixed $value Current theme mod value.
	 * @return mixed
	 */
	public static function filter_custom_logo( $value ) {
		if ( ! self::is_frontend_request() ) {
			return $value;
		}

		$identity = self::current_identity();
		return self::valid_image_id( $identity['logo_id'] ) ? $identity['logo_id'] : $value;
	}

	/**
	 * Keeps the theme's optional retina source in the same language as the logo.
	 *
	 * A separate retina image is optional; the language logo itself is used when
	 * it is already large enough for a high-density display.
	 *
	 * @param mixed $value Current theme retina-logo value.
	 * @return mixed
	 */
	public static function filter_retina_logo( $value ) {
		if ( ! self::is_frontend_request() ) {
			return $value;
		}

		$identity = self::current_identity();
		if ( ! self::valid_image_id( $identity['logo_id'] ) ) {
			return $value;
		}

		return self::valid_image_id( $identity['retina_logo_id'] ) ? $identity['retina_logo_id'] : $identity['logo_id'];
	}

	/**
	 * Prints responsive dimensions for the active language logo.
	 *
	 * The source attachment may remain large enough for high-density displays,
	 * while its visual width stays controlled and its height remains automatic.
	 *
	 * @return void
	 */
	public static function print_logo_size_css() {
		if ( ! self::is_frontend_request() ) {
			return;
		}

		$identity = self::current_identity();
		if ( ! self::valid_image_id( $identity['logo_id'] ) ) {
			return;
		}

		$desktop = absint( $identity['logo_width_desktop'] );
		$tablet  = absint( $identity['logo_width_tablet'] );
		$mobile  = absint( $identity['logo_width_mobile'] );
		echo '<style id="shongshoy-polylang-logo-size">';
		echo '.custom-logo-link .custom-logo,.site-branding .custom-logo{width:' . esc_html( $desktop ) . 'px!important;max-width:100%!important;height:auto!important;}';
		echo '@media(max-width:1024px){.custom-logo-link .custom-logo,.site-branding .custom-logo{width:' . esc_html( $tablet ) . 'px!important;}}';
		echo '@media(max-width:600px){.custom-logo-link .custom-logo,.site-branding .custom-logo{width:' . esc_html( $mobile ) . 'px!important;}}';
		echo '</style>';
	}

	/**
	 * Returns a verified image attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int
	 */
	private static function valid_image_id( $attachment_id ) {
		$attachment_id = self::image_id( $attachment_id );
		return $attachment_id && wp_attachment_is_image( $attachment_id ) ? $attachment_id : 0;
	}

	/**
	 * Bounds administrator-provided display widths to practical logo sizes.
	 *
	 * @param mixed $value Submitted width.
	 * @param int   $default Default width.
	 * @return int
	 */
	private static function sanitize_logo_width( $value, $default ) {
		$value = is_scalar( $value ) ? absint( $value ) : 0;
		if ( ! $value ) {
			$value = absint( $default );
		}

		return max( 120, min( 800, $value ) );
	}

	public static function filter_document_title_parts( $parts ) {
		if ( ! self::is_frontend_request() || ! is_array( $parts ) ) {
			return $parts;
		}

		$identity = self::current_identity();
		if ( '' !== $identity['title'] && isset( $parts['site'] ) ) {
			$parts['site'] = $identity['title'];
		}

		return $parts;
	}

	public static function filter_rank_math_title( $title ) {
		// Compatibility method: never rewrite literal/manual title suffixes.
		// The optional Rank Math adapter localizes variable replacements instead.
		return $title;
	}

	public static function filter_rank_math_description( $description ) {
		if ( ! self::is_frontend_request() || ! is_string( $description ) ) {
			return $description;
		}
		if ( function_exists( 'is_singular' ) && is_singular() && '' !== (string) get_post_meta( get_queried_object_id(), 'rank_math_description', true ) ) {
			return $description;
		}

		$identity = self::current_identity();
		$global   = get_bloginfo( 'description' );
		if ( '' !== $identity['description'] && ( '' === $description || $description === $global ) ) {
			return $identity['description'];
		}

		return $description;
	}

	public static function filter_social_metadata( $data ) {
		if ( ! self::is_frontend_request() || ! is_array( $data ) ) {
			return $data;
		}

		$identity = self::current_identity();
		if ( isset( $data['site_name'] ) && '' !== $identity['title'] ) {
			$data['site_name'] = $identity['title'];
		}
		if ( isset( $data['title'] ) ) {
			$data['title'] = self::filter_rank_math_title( $data['title'] );
		}
		if ( isset( $data['description'] ) ) {
			$data['description'] = self::filter_rank_math_description( $data['description'] );
		}

		return $data;
	}

	public static function filter_json_ld( $data ) {
		if ( ! self::is_frontend_request() || ! is_array( $data ) ) {
			return $data;
		}

		return self::localize_json_node( $data, self::current_identity() );
	}

	private static function localize_json_node( $node, array $identity ) {
		if ( ! is_array( $node ) || array_key_exists( '@value', $node ) ) {
			return $node;
		}

		$types = self::schema_types( isset( $node['@type'] ) ? $node['@type'] : null );
		$is_brand = (bool) array_intersect( $types, array( 'WebSite', 'Organization', 'EducationalOrganization' ) );
		$is_page = (bool) array_intersect( $types, array( 'WebPage', 'CollectionPage' ) );
		if ( ( $is_brand || $is_page ) && ! in_array( 'Person', $types, true ) && self::is_site_schema_node( $node, $identity, $is_brand ) ) {
			if ( '' !== $identity['title'] && isset( $node['name'] ) && is_string( $node['name'] ) ) {
				$node['name'] = $is_page ? self::filter_rank_math_title( $node['name'] ) : $identity['title'];
			}
			if ( '' !== $identity['title'] && isset( $node['caption'] ) && is_string( $node['caption'] ) && ! $is_page ) {
				$node['caption'] = $identity['title'];
			}
			if ( isset( $node['description'] ) && is_string( $node['description'] ) ) {
				$node['description'] = self::filter_rank_math_description( $node['description'] );
			}
			if ( $is_brand && '' !== $identity['title'] && isset( $node['logo'] ) && is_array( $node['logo'] ) && ! isset( $node['logo']['@value'] ) && isset( $node['logo']['caption'] ) && is_string( $node['logo']['caption'] ) ) {
				$node['logo']['caption'] = $identity['title'];
			}
		}

		foreach ( $node as $key => $value ) {
			// Contexts, type lists and structured text are data, not nested entities.
			if ( is_array( $value ) && ! in_array( $key, array( '@context', '@type', 'name', 'description', 'caption' ), true ) ) {
				$node[ $key ] = self::localize_json_node( $value, $identity );
			}
		}

		return $node;
	}

	private static function schema_types( $value ) {
		$values = is_string( $value ) ? array( $value ) : ( is_array( $value ) && array_values( $value ) === $value ? $value : array() );
		$types = array();
		foreach ( $values as $type ) {
			if ( is_string( $type ) ) { $types[] = preg_replace( '#^https?://schema\.org/#', '', $type ); }
		}
		return $types;
	}

	private static function is_site_schema_node( array $node, array $identity, $home_only ) {
		$has_url = false;
		foreach ( array( '@id', 'url' ) as $key ) {
			if ( empty( $node[ $key ] ) || ! is_string( $node[ $key ] ) ) { continue; }
			$has_url = true;
			if ( in_array( $node[ $key ], array( '#website', '#organization', '#webpage' ), true ) ) { return true; }
			$url = wp_parse_url( $node[ $key ] );
			if ( ! is_array( $url ) || empty( $url['host'] ) ) { continue; }
			foreach ( array( get_option( 'home', '' ), home_url( '/' ) ) as $home ) {
				$base = is_string( $home ) ? wp_parse_url( $home ) : false;
				if ( ! is_array( $base ) || empty( $base['host'] ) || strtolower( $url['host'] ) !== strtolower( $base['host'] ) || ( $url['port'] ?? null ) !== ( $base['port'] ?? null ) ) { continue; }
				$path = '/' . trim( $url['path'] ?? '', '/' );
				$base_path = '/' . trim( $base['path'] ?? '', '/' );
				if ( $home_only ? $path === $base_path : ( '/' === $base_path || $path === $base_path || 0 === strpos( $path, $base_path . '/' ) ) ) { return true; }
			}
		}
		// Older generators can omit IDs. Only a known site name identifies those nodes.
		return ! $has_url && isset( $node['name'] ) && is_string( $node['name'] ) && in_array( $node['name'], array_filter( array( self::raw_wp_option( 'blogname' ), $identity['title'] ), 'strlen' ), true );
	}

	public static function admin_menu() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_submenu_page( 'mlang', __( 'Shongshoy Site Identity', 'polylang' ), __( 'Site Identity', 'polylang' ), 'manage_options', self::PAGE_SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Loads Media Library controls only on this settings page.
	 *
	 * @return void
	 */
	public static function enqueue_admin_assets() {
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		wp_enqueue_media();
		$asset_url = plugin_dir_url( POLYLANG_FILE ) . 'assets/';
		wp_enqueue_style( 'shongshoy-polylang-site-identity', $asset_url . 'site-identity-admin.css', array(), SHONGSHOY_POLYLANG_CORE_VERSION );
		wp_enqueue_script( 'shongshoy-polylang-site-identity', $asset_url . 'site-identity-admin.js', array( 'jquery' ), SHONGSHOY_POLYLANG_CORE_VERSION, true );
		wp_localize_script(
			'shongshoy-polylang-site-identity',
			'ShongshoyPolylangSiteIdentity',
			array(
				'choose'       => __( 'Choose image', 'polylang' ),
				'use'          => __( 'Use this image', 'polylang' ),
				'themeDefault' => __( 'Theme default', 'polylang' ),
			)
		);
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage site identity.', 'polylang' ) );
		}

		check_admin_referer( 'shongshoy_save_site_identity' );
		$submitted = isset( $_POST['shongshoy_identity'] ) ? wp_unslash( $_POST['shongshoy_identity'] ) : null;
		$clean = self::sanitize_submission( $submitted );
		if ( is_wp_error( $clean ) ) { wp_die( esc_html( $clean->get_error_message() ), '', array( 'response' => 400 ) ); }
		$saved = update_option( self::OPTION_NAME, $clean, false );
		if ( ! $saved && get_option( self::OPTION_NAME ) !== $clean ) {
			wp_die( esc_html__( 'Site identity could not be saved. Existing settings were retained; please try again.', 'polylang' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE_SLUG, 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function sanitize_submission( $submitted ) {
		if ( ! is_array( $submitted ) || empty( $submitted ) ) {
			return new WP_Error( 'invalid_identity', __( 'No valid language identities were submitted. Existing settings were retained.', 'polylang' ) );
		}
		$clean = self::identities();
		$processed = false;
		foreach ( self::language_slugs() as $slug ) {
			if ( ! array_key_exists( $slug, $submitted ) ) { continue; }
			$fields = $submitted[ $slug ];
			if ( ! is_array( $fields ) ) { return new WP_Error( 'invalid_identity', __( 'Invalid language identity. Existing settings were retained.', 'polylang' ) ); }
			foreach ( array( 'title', 'tagline', 'description', 'logo_id', 'retina_logo_id', 'logo_width_desktop', 'logo_width_tablet', 'logo_width_mobile' ) as $key ) {
				if ( array_key_exists( $key, $fields ) && ! is_scalar( $fields[ $key ] ) ) { return new WP_Error( 'invalid_identity', __( 'Invalid site identity field. Existing settings were retained.', 'polylang' ) ); }
			}
			$previous = isset( $clean[ $slug ] ) && is_array( $clean[ $slug ] ) ? $clean[ $slug ] : array();
			if ( array_key_exists( 'logo_id', $fields ) ) { unset( $previous['header_image_id'] ); }
			$fields = array_replace( $previous, $fields );
			$clean[ $slug ] = array_replace( $previous, array(
				'title'           => isset( $fields['title'] ) ? sanitize_text_field( self::text_value( $fields['title'] ) ) : '',
				'tagline'         => isset( $fields['tagline'] ) ? sanitize_textarea_field( self::text_value( $fields['tagline'] ) ) : '',
				'description'     => isset( $fields['description'] ) ? sanitize_textarea_field( self::text_value( $fields['description'] ) ) : '',
				'logo_id'         => self::valid_image_id( isset( $fields['logo_id'] ) ? $fields['logo_id'] : 0 ),
				'retina_logo_id'  => self::valid_image_id( isset( $fields['retina_logo_id'] ) ? $fields['retina_logo_id'] : 0 ),
				'logo_width_desktop' => self::sanitize_logo_width( isset( $fields['logo_width_desktop'] ) ? $fields['logo_width_desktop'] : 0, self::LOGO_WIDTH_DESKTOP ),
				'logo_width_tablet'  => self::sanitize_logo_width( isset( $fields['logo_width_tablet'] ) ? $fields['logo_width_tablet'] : 0, self::LOGO_WIDTH_TABLET ),
				'logo_width_mobile'  => self::sanitize_logo_width( isset( $fields['logo_width_mobile'] ) ? $fields['logo_width_mobile'] : 0, self::LOGO_WIDTH_MOBILE ),
			) );
			$processed = true;
		}
		return $processed ? $clean : new WP_Error( 'invalid_identity', __( 'No configured language was submitted. Existing settings were retained.', 'polylang' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage site identity.', 'polylang' ) );
		}

		$identities = self::identities();
		echo '<div class="wrap"><h1>' . esc_html__( 'Shongshoy Site Identity', 'polylang' ) . '</h1>';
		echo '<p>' . esc_html__( 'Set a separate site title, tagline, SEO fallback and logo for each language. Blank text fields use WordPress Settings → General; a blank logo keeps the active theme logo.', 'polylang' ) . '</p>';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Language-specific site identity saved.', 'polylang' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="shongshoy_save_site_identity" />';
		wp_nonce_field( 'shongshoy_save_site_identity' );
		echo '<div class="ss-pll-identity-grid">';

		foreach ( self::language_data() as $language ) {
			$slug  = $language['slug'];
			$value = isset( $identities[ $slug ] ) && is_array( $identities[ $slug ] ) ? $identities[ $slug ] : array();
			$value = array_replace( $value, self::identity_for( $slug ) );
			$logo_id = isset( $value['logo_id'] ) ? self::image_id( $value['logo_id'] ) : 0;
			if ( ! $logo_id && isset( $value['header_image_id'] ) ) {
				$logo_id = self::image_id( $value['header_image_id'] );
			}
			echo '<section class="ss-pll-identity-card"><div class="ss-pll-identity-card__head"><h2>' . esc_html( $language['name'] ) . '</h2><code>' . esc_html( $slug ) . '</code></div><div class="ss-pll-identity-card__body">';
			echo '<div class="ss-pll-identity-copy"><label><span>' . esc_html__( 'Site title', 'polylang' ) . '</span><input class="large-text" type="text" name="shongshoy_identity[' . esc_attr( $slug ) . '][title]" value="' . esc_attr( isset( $value['title'] ) ? $value['title'] : '' ) . '"></label>';
			echo '<label><span>' . esc_html__( 'Tagline', 'polylang' ) . '</span><textarea rows="3" class="large-text" name="shongshoy_identity[' . esc_attr( $slug ) . '][tagline]">' . esc_textarea( isset( $value['tagline'] ) ? $value['tagline'] : '' ) . '</textarea></label>';
			echo '<label><span>' . esc_html__( 'SEO fallback description', 'polylang' ) . '</span><textarea rows="4" class="large-text" name="shongshoy_identity[' . esc_attr( $slug ) . '][description]">' . esc_textarea( isset( $value['description'] ) ? $value['description'] : '' ) . '</textarea></label></div>';
			echo '<div class="ss-pll-identity-media">';
			self::render_media_field( $slug, 'logo_id', __( 'Header logo', 'polylang' ), __( 'Replaces the theme Custom Logo for this language. It does not add a second header image.', 'polylang' ), $logo_id );
			self::render_media_field( $slug, 'retina_logo_id', __( 'Retina logo', 'polylang' ), __( 'Optional. Leave blank to use the language logo as both the normal and high-density source.', 'polylang' ), isset( $value['retina_logo_id'] ) ? absint( $value['retina_logo_id'] ) : 0, __( 'Uses language logo', 'polylang' ) );
			self::render_logo_size_fields( $slug, $value );
			echo '</div></div></section>';
		}

		echo '</div><p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save language identities', 'polylang' ) . '</button></p></form></div>';
	}

	/**
	 * Renders one safe Media Library field.
	 *
	 * @param string $slug Language slug.
	 * @param string $key Field key.
	 * @param string $label Field label.
	 * @param string $description Field description.
	 * @param int    $attachment_id Current attachment ID.
	 * @param string $empty_label Label shown when no image is selected.
	 * @return void
	 */
	private static function render_media_field( $slug, $key, $label, $description, $attachment_id, $empty_label = '' ) {
		$attachment_id = self::valid_image_id( $attachment_id );
		$image         = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
		$empty_label   = '' !== $empty_label ? $empty_label : __( 'Theme default', 'polylang' );
		echo '<div class="ss-pll-media-field" data-ss-pll-media-field data-ss-pll-media-empty="' . esc_attr( $empty_label ) . '"><strong>' . esc_html( $label ) . '</strong><div class="ss-pll-media-field__preview" data-ss-pll-media-preview>';
		if ( $image ) {
			echo '<img src="' . esc_url( $image ) . '" alt="">';
		} else {
			echo '<span>' . esc_html( $empty_label ) . '</span>';
		}
		echo '</div><input type="hidden" data-ss-pll-media-id name="shongshoy_identity[' . esc_attr( $slug ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $attachment_id ) . '"><p><button type="button" class="button" data-ss-pll-media-choose>' . esc_html__( 'Choose image', 'polylang' ) . '</button> <button type="button" class="button-link-delete" data-ss-pll-media-remove' . ( $attachment_id ? '' : ' hidden' ) . '>' . esc_html__( 'Use theme default', 'polylang' ) . '</button></p><p class="description">' . esc_html( $description ) . '</p></div>';
	}

	/**
	 * Renders responsive maximum-width controls for one language logo.
	 *
	 * @param string $slug Language slug.
	 * @param array  $value Stored identity values.
	 * @return void
	 */
	private static function render_logo_size_fields( $slug, array $value ) {
		$fields = array(
			'logo_width_desktop' => array( __( 'Desktop width', 'polylang' ), self::LOGO_WIDTH_DESKTOP ),
			'logo_width_tablet'  => array( __( 'Tablet width', 'polylang' ), self::LOGO_WIDTH_TABLET ),
			'logo_width_mobile'  => array( __( 'Mobile width', 'polylang' ), self::LOGO_WIDTH_MOBILE ),
		);

		echo '<fieldset class="ss-pll-logo-size"><legend>' . esc_html__( 'Logo display size', 'polylang' ) . '</legend><div class="ss-pll-logo-size__fields">';
		foreach ( $fields as $key => $field ) {
			$current = self::sanitize_logo_width( isset( $value[ $key ] ) ? $value[ $key ] : 0, $field[1] );
			echo '<label><span>' . esc_html( $field[0] ) . '</span><span class="ss-pll-number"><input type="number" min="120" max="800" step="10" name="shongshoy_identity[' . esc_attr( $slug ) . '][' . esc_attr( $key ) . ']" value="' . esc_attr( $current ) . '"><span>px</span></span></label>';
		}
		echo '</div><p class="description">' . esc_html__( 'The image keeps its aspect ratio. Recommended: 320px desktop, 280px tablet and 240px mobile.', 'polylang' ) . '</p></fieldset>';
	}

	private static function language_slugs() {
		$slugs = function_exists( 'pll_languages_list' ) ? pll_languages_list( array( 'fields' => 'slug' ) ) : array();
		return is_array( $slugs ) ? array_values( array_filter( array_map( 'sanitize_key', array_filter( $slugs, 'is_string' ) ) ) ) : array();
	}

	private static function language_data() {
		$slugs = self::language_slugs();
		$names = function_exists( 'pll_languages_list' ) ? pll_languages_list( array( 'fields' => 'name' ) ) : array();
		$data  = array();

		foreach ( $slugs as $index => $slug ) {
			$data[] = array( 'slug' => $slug, 'name' => is_array( $names ) && isset( $names[ $index ] ) && is_string( $names[ $index ] ) ? $names[ $index ] : strtoupper( $slug ) );
		}

		return $data;
	}
}

Shongshoy_Polylang_Site_Identity::init();
