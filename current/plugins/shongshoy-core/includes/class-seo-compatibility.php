<?php
/** Bridges site-specific content to Jetpack's existing output. */
defined( 'ABSPATH' ) || exit;

final class Shongshoy_Core_SEO_Compatibility {
	private static $rank_math_verification = array();
	const SITEMAP_POLICY = 'shongshoy_core_jetpack_sitemap_v1';
	const SOCIAL_DEFAULT = 'shongshoy_core_jetpack_social_default_v1';
	const CANONICAL_META = '_shongshoy_core_seo_canonical';
	const ROBOTS_META = '_shongshoy_core_seo_robots';
	const ROBOTS_DIRECTIVES = array( 'nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'notranslate' );

	public static function boot( $core, $external_images, $rank_math ) {
		if ( ! is_admin() && ! defined( 'RANK_MATH_VERSION' ) ) {
			add_filter( 'get_canonical_url', array( __CLASS__, 'native_canonical' ), 20, 2 );
			add_filter( 'wp_robots', array( __CLASS__, 'native_robots' ), 20 );
		}
		if ( defined( 'JETPACK__VERSION' ) && class_exists( 'Jetpack' ) ) {
			if ( class_exists( 'Jetpack_SEO', false ) && ! is_admin() && ! defined( 'RANK_MATH_VERSION' ) ) {
				add_filter( 'jetpack_seo_meta_tags', array( __CLASS__, 'deduplicate_robots' ), 20 );
			}
			if ( $external_images ) {
				add_filter( 'jetpack_images_pre_get_images', array( __CLASS__, 'external_image' ), 15, 3 );
				add_filter( 'jetpack_open_graph_tags', array( __CLASS__, 'twitter_image' ), 19 );
				add_filter( 'jetpack_open_graph_tags', array( __CLASS__, 'open_graph_image' ), 19 );
			}
			add_filter( 'jetpack_og_default_site_image', array( __CLASS__, 'site_social_image' ), 15 );
			if ( Jetpack::is_module_active( 'sitemaps' ) ) {
				add_filter( 'jetpack_sitemap_post_types', array( __CLASS__, 'sitemap_post_types' ) );
				foreach ( array( 'jetpack_sitemap_skip_post', 'jetpack_sitemap_news_skip_post', 'jetpack_sitemap_image_skip_post', 'jetpack_sitemap_video_skip_post' ) as $filter ) {
					add_filter( $filter, array( __CLASS__, 'sitemap_skip' ), 20, 2 );
				}
			}
		}

		if ( defined( 'RANK_MATH_VERSION' ) && function_exists( 'jetpack_verification_print_meta' ) && ! is_admin() ) {
			self::boot_verification_transition();
		}
		if ( defined( 'RANK_MATH_VERSION' ) && $rank_math ) {
			add_filter( 'rank_math/opengraph/facebook/og_locale', array( $core, 'og_locale' ), 20 );
			add_filter( 'rank_math/frontend/description', array( $core, 'clean_seo_description' ), 20 );
			if ( $external_images ) {
				add_filter( 'rank_math/opengraph/facebook/image', array( $core, 'rankmath_social_image' ), 30 );
				add_filter( 'rank_math/opengraph/twitter/image', array( $core, 'rankmath_social_image' ), 30 );
			}
		}
	}

	public static function canonical_value( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 2048 ) {
			return '';
		}
		$value = trim( $value );
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] )
			|| preg_match( '/[\s\x00-\x1f\x7f]|\\\\/', $value ) ) {
			return '';
		}
		return esc_url_raw( $value, array( 'https', 'http' ) );
	}

	public static function native_canonical( $url, $post ) {
		if ( ! doing_action( 'wp_head' ) || false === has_action( 'wp_head', 'rel_canonical' ) || ! is_singular() || ! $post instanceof WP_Post
			|| get_queried_object_id() !== $post->ID || is_preview() || is_feed() || is_paged() || get_query_var( 'page' ) > 1 || get_query_var( 'cpage' )
			|| $url !== get_permalink( $post ) ) {
			return $url;
		}
		$custom = self::canonical_value( get_post_meta( $post->ID, self::CANONICAL_META, true ) );
		return $custom ?: $url;
	}

	public static function native_robots( $directives ) {
		if ( ! is_singular() || ! doing_action( 'wp_head' ) ) {
			return $directives;
		}
		$id = get_queried_object_id();
		if ( class_exists( 'Jetpack_SEO_Posts', false ) && Jetpack_SEO_Posts::get_post_noindex_setting( $id ) ) {
			$directives['noindex'] = true;
			unset( $directives['index'] );
		}
		$migrated = get_post_meta( $id, self::ROBOTS_META, true );
		foreach ( self::ROBOTS_DIRECTIVES as $directive ) {
			if ( is_array( $migrated ) && in_array( $directive, $migrated, true ) ) {
				$directives[ $directive ] = true;
			}
		}
		if ( ! empty( $directives['nofollow'] ) ) {
			unset( $directives['follow'] );
		}
		return $directives;
	}

	public static function deduplicate_robots( $meta ) {
		if ( is_array( $meta ) && 'noindex' === ( $meta['robots'] ?? '' ) && false !== has_action( 'wp_head', 'wp_robots' ) && is_singular()
			&& Jetpack_SEO_Posts::get_post_noindex_setting( get_queried_object_id() ) ) {
			unset( $meta['robots'] );
		}
		return $meta;
	}

	private static function boot_verification_transition() {
		$services = array( 'google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'pinterest' => 'p:domain_verify', 'yandex' => 'yandex-verification' );
		foreach ( $services as $key => $meta_name ) {
			add_filter( 'rank_math/webmaster/' . $key . '_verify', static function ( $value ) use ( $meta_name ) {
				if ( is_string( $value ) && '' !== trim( $value ) ) {
					self::$rank_math_verification[ $meta_name ] = true;
				}
				return $value;
			}, PHP_INT_MAX );
		}
		remove_action( 'wp_head', 'jetpack_verification_print_meta', 1 );
		add_action( 'wp_head', 'jetpack_verification_print_meta', 99 );
		add_filter( 'jetpack_site_verification_output', static function ( $tag ) {
			if ( preg_match( '/^<meta name="([^"]+)"/', $tag, $match ) && isset( self::$rank_math_verification[ $match[1] ] ) ) {
				return '';
			}
			return $tag;
		} );
	}

	public static function external_image( $images, $post_id, $args ) {
		if ( $images || ( isset( $args['from_thumbnail'] ) && ! $args['from_thumbnail'] ) ) {
			return $images;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || get_post_thumbnail_id( $post ) ) {
			return $images;
		}
		$core = Shongshoy_Core::instance();
		$url = $core->external_image_url( $post->ID );
		return $url ? array( array(
			'type'     => 'image',
			'from'     => 'thumbnail',
			'src'      => $url,
			'href'     => get_permalink( $post ),
			'alt_text' => $core->external_image_alt( $post->ID ),
		) ) : $images;
	}

	public static function twitter_image( $tags ) {
		if ( ! is_array( $tags ) || ! is_singular() || empty( $tags['twitter:card'] ) || ! empty( $tags['twitter:image:src'] ) ) {
			return $tags;
		}
		$image = $tags['twitter:image'] ?? '';
		$images = self::external_image( array(), get_queried_object_id(), array() );
		if ( ! $images || ( $image && ! self::is_default_twitter_image( $image ) ) ) {
			return $tags;
		}
		$tags['twitter:image'] = $images[0]['src'];
		unset( $tags['twitter:image:alt'] );
		if ( '' !== $images[0]['alt_text'] ) {
			$tags['twitter:image:alt'] = $images[0]['alt_text'];
		}
		return $tags;
	}

	private static function is_default_twitter_image( $image ) {
		$resource = self::image_resource( $image );
		if ( '' === $resource ) {
			return false;
		}
		$defaults = array( get_site_icon_url( 240 ) );
		if ( function_exists( 'jetpack_has_site_logo' ) && function_exists( 'jetpack_get_site_logo' ) && jetpack_has_site_logo() ) {
			$defaults[] = jetpack_get_site_logo( 'url' );
		}
		foreach ( $defaults as $default ) {
			if ( $resource === self::image_resource( $default ) ) {
				return true;
			}
		}
		return false;
	}

	private static function image_resource( $url ) {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		// Jetpack may proxy the same icon with a different size query string.
		return preg_match( '/^i[0-3]\.wp\.com$/D', $host ) ? ltrim( $parts['path'], '/' ) : $host . $parts['path'];
	}

	public static function open_graph_image( $tags ) {
		if ( ! is_array( $tags ) || ! is_singular() ) {
			return $tags;
		}
		$poster = $tags['og:image'] ?? '';
		$secure = $tags['og:image:secure_url'] ?? '';
		// Jetpack emits this HTTP/HTTPS pair for its automatic YouTube poster.
		// Leave editorial images and gallery arrays in place.
		if ( ! is_string( $poster ) || ! preg_match( '~^http://(?:img\.youtube\.com|i\.ytimg\.com)/vi(?:_webp)?/[A-Za-z0-9_-]{11}/[^/?#]+$~D', $poster )
			|| 'https://' . substr( $poster, 7 ) !== $secure ) {
			return $tags;
		}
		$images = self::external_image( array(), get_queried_object_id(), array() );
		if ( $images ) {
			$image = $images[0];
			$tags['og:image'] = $image['src'];
			unset( $tags['og:image:secure_url'], $tags['og:image:width'], $tags['og:image:height'], $tags['og:image:alt'] );
			if ( '' !== $image['alt_text'] ) {
				$tags['og:image:alt'] = $image['alt_text'];
			}
		}
		return $tags;
	}

	public static function site_social_image( $image ) {
		$url = get_option( self::SOCIAL_DEFAULT, '' );
		if ( empty( $image['src'] ) && Shongshoy_Core::instance()->is_public_url( $url ) ) {
			$image = array( 'src' => $url, 'width' => 0, 'height' => 0, 'type' => 'external' );
		}
		return $image;
	}

	public static function sitemap_post_types( $types ) {
		$policy = (array) get_option( self::SITEMAP_POLICY, array() );
		foreach ( $policy['types'] ?? array() as $type => $include ) {
			$object = get_post_type_object( $type );
			if ( $include && $object && is_post_type_viewable( $object ) ) {
				$types[] = $type;
			} elseif ( ! $include ) {
				$types = array_diff( $types, array( $type ) );
			}
		}
		return array_values( array_unique( $types ) );
	}

	public static function sitemap_skip( $skip, $post ) {
		if ( $skip || ! is_object( $post ) || empty( $post->ID ) ) {
			return $skip;
		}
		$id = (int) $post->ID;
		// Jetpack's image and video callbacks supply attachment records.
		if ( ! empty( $post->post_parent ) && 'attachment' === ( $post->post_type ?? '' ) ) {
			$id = (int) $post->post_parent;
		}
		$policy = (array) get_option( self::SITEMAP_POLICY, array() );
		return isset( $policy['exclude'][ $id ] ) || ! empty( $post->post_password )
			|| ( 'attachment' === ( $post->post_type ?? '' ) && $id !== (int) $post->ID && (bool) get_post_field( 'post_password', $id ) )
			|| (bool) get_post_meta( $id, 'jetpack_seo_noindex', true );
	}

	private static function jetpack_xmlrpc_request() {
		// Jetpack adds this core override only after installing its own
		// authentication and endpoint handler for the current XML-RPC request.
		return defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && defined( 'JETPACK__VERSION' )
			&& 'jetpack' === ( $_GET['for'] ?? '' )
			&& false !== has_filter( 'pre_option_enable_xmlrpc', '__return_true' );
	}

	public static function xmlrpc_enabled( $enabled ) {
		return $enabled && self::jetpack_xmlrpc_request();
	}

	public static function xmlrpc_methods( $methods ) {
		if ( ! self::jetpack_xmlrpc_request() ) {
			return array();
		}
		return array_filter( $methods, static function ( $method ) {
			return 0 === strpos( $method, 'jetpack.' );
		}, ARRAY_FILTER_USE_KEY );
	}
}
