<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SS_SPP_Frontend {
	private $rendering_print_view = false;

	public function __construct() {
		add_shortcode( 'ss_share_print', array( $this, 'shortcode' ) );
		add_filter( 'the_content', array( $this, 'auto_insert' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'init', array( $this, 'maybe_add_rewrite' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle_shortlink' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_render_print_view' ), 1 );
	}

	public static function allowed_platforms() {
		return array( 'facebook', 'twitter', 'whatsapp', 'linkedin', 'telegram', 'reddit', 'copylink', 'print' );
	}

	public static function add_shortlink_rewrite_rule( $prefix ) {
		$prefix = sanitize_title( $prefix ? $prefix : 's' );
		$prefix = preg_replace( '/[^a-z0-9\-_]/', '', strtolower( $prefix ) );
		$prefix = $prefix ? $prefix : 's';
		add_rewrite_rule( '^' . preg_quote( $prefix, '/' ) . '/([A-Za-z0-9]+)/?$', 'index.php?ss_s=$matches[1]', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = 'ss_print';
		$vars[] = 'ss_s';
		return $vars;
	}

	private function get_options() {
		return ss_spp_get_options();
	}

	/**
	 * Resolve the post being viewed to the current Polylang translation.
	 * This keeps share, copy, print, and shortlink URLs on the same language.
	 */
	private function resolve_share_post_id( $post_id = 0 ) {
		$post_id = $post_id ? absint( $post_id ) : get_the_ID();
		$options = $this->get_options();

		if ( ! $post_id || 'current' !== ( $options['language_link_mode'] ?? 'current' ) ) {
			return $post_id;
		}

		if ( function_exists( 'pll_current_language' ) && function_exists( 'pll_get_post' ) ) {
			$language = pll_current_language( 'slug' );
			if ( ! $language && function_exists( 'pll_get_post_language' ) ) {
				$language = pll_get_post_language( $post_id, 'slug' );
			}
			if ( $language ) {
				$translated_id = absint( pll_get_post( $post_id, $language ) );
				if ( $translated_id ) {
					$post_id = $translated_id;
				}
			}
		}

		return (int) apply_filters( 'ss_spp_resolved_post_id', $post_id, $options );
	}

	public function assets() {
		if ( is_admin() || $this->is_print_request() ) {
			return;
		}

		if ( ! is_singular() && ! ss_spp_is_shortcode_present_on_current_post() ) {
			return;
		}

		wp_enqueue_style( 'ss-spp-frontend', SS_SPP_URL . 'assets/css/frontend.css', array(), SS_SPP_VERSION );
		wp_enqueue_script( 'ss-spp-frontend', SS_SPP_URL . 'assets/js/frontend.js', array(), SS_SPP_VERSION, true );
		wp_localize_script(
			'ss-spp-frontend',
			'SS_SPP',
			array(
				'copy_success' => __( 'Link copied!', 'ss-share-print-pro' ),
				'copy_failed'  => __( 'Could not copy link.', 'ss-share-print-pro' ),
				'tracking_enabled' => ! empty( $this->get_options()['tracking_enabled'] ),
			)
		);
	}

	public function maybe_add_rewrite() {
		$options = $this->get_options();
		self::add_shortlink_rewrite_rule( $options['shortlink_prefix'] );
	}

	private function is_print_request() {
		return (bool) absint( get_query_var( 'ss_print' ) );
	}

	private function base62_encode( $num ) {
		$num   = absint( $num );
		$chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$base  = strlen( $chars );

		if ( 0 === $num ) {
			return '0';
		}

		$encoded = '';
		while ( $num > 0 ) {
			$encoded = $chars[ $num % $base ] . $encoded;
			$num     = (int) floor( $num / $base );
		}

		return $encoded;
	}

	private function base62_decode( $str ) {
		$str   = preg_replace( '/[^A-Za-z0-9]/', '', (string) $str );
		$chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$base  = strlen( $chars );
		$num   = 0;
		$len   = strlen( $str );

		for ( $i = 0; $i < $len; $i++ ) {
			$pos = strpos( $chars, $str[ $i ] );
			if ( false === $pos ) {
				return 0;
			}
			$num = ( $num * $base ) + $pos;
		}

		return absint( $num );
	}

	private function get_short_url( $post_id ) {
		$post_id = $this->resolve_share_post_id( $post_id );
		$options = $this->get_options();

		if ( 'core' === $options['shortlink_method'] ) {
			$shortlink = wp_get_shortlink( $post_id );
			if ( $shortlink ) {
				return $shortlink;
			}
		}

		$prefix = $options['shortlink_prefix'] ? $options['shortlink_prefix'] : 's';
		return home_url( '/' . rawurlencode( $prefix ) . '/' . $this->base62_encode( $post_id ) . '/' );
	}

	public function maybe_handle_shortlink() {
		$code = get_query_var( 'ss_s' );
		if ( empty( $code ) ) {
			return;
		}

		$post_id = $this->base62_decode( sanitize_text_field( wp_unslash( $code ) ) );
		// The base62 code already identifies one exact translated post. Resolving it
		// again against the request language would send an English shortlink to the
		// default-language post when the /s/ route has no language prefix.
		$url     = $post_id ? get_permalink( $post_id ) : '';

		if ( $url ) {
			$params = array();
			if ( ! empty( $_GET ) && is_array( $_GET ) ) {
				$params = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' );
				unset( $params['ss_s'] );
			}

			if ( ! empty( $params ) ) {
				$url = add_query_arg( $params, $url );
			}

			wp_safe_redirect( $url, 301 );
			exit;
		}

		wp_safe_redirect( home_url( '/' ), 302 );
		exit;
	}

	public function auto_insert( $content ) {
		if ( is_admin() || $this->rendering_print_view || $this->is_print_request() ) {
			return $content;
		}

		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$options = $this->get_options();
		if ( 'shortcode-only' === $options['position'] ) {
			return $content;
		}

		$post_type = get_post_type();
		if ( ! in_array( $post_type, $options['enabled_post_types'], true ) ) {
			return $content;
		}

		$buttons = $this->render_buttons();
		if ( '' === $buttons ) {
			return $content;
		}

		switch ( $options['position'] ) {
			case 'before':
				return $buttons . $content;
			case 'both':
				return $buttons . $content . $buttons;
			case 'after':
			default:
				return $content . $buttons;
		}
	}

	public function shortcode() {
		if ( $this->is_print_request() ) {
			return '';
		}
		return $this->render_buttons();
	}

	private function platform_url( $platform, $permalink, $title ) {
		$url  = rawurlencode( $permalink );
		$text = rawurlencode( $title );

		switch ( $platform ) {
			case 'facebook':
				return "https://www.facebook.com/sharer/sharer.php?u={$url}";
			case 'twitter':
				return "https://twitter.com/intent/tweet?text={$text}&url={$url}";
			case 'whatsapp':
				return "https://api.whatsapp.com/send?text={$text}%20{$url}";
			case 'linkedin':
				return "https://www.linkedin.com/sharing/share-offsite/?url={$url}";
			case 'telegram':
				return "https://t.me/share/url?url={$url}&text={$text}";
			case 'reddit':
				return "https://www.reddit.com/submit?url={$url}&title={$text}";
			default:
				return '';
		}
	}

	private function get_print_url( $post_id = 0 ) {
		$post_id = $this->resolve_share_post_id( $post_id ? absint( $post_id ) : get_the_ID() );
		$url     = $post_id ? get_permalink( $post_id ) : home_url( '/' );
		return add_query_arg( 'ss_print', '1', $url );
	}

	public function render_buttons() {
		$post_id = $this->resolve_share_post_id( get_the_ID() );
		if ( ! $post_id ) {
			return '';
		}

		$options = $this->get_options();
		$enabled = array_values( array_intersect( self::allowed_platforms(), $options['enabled_platforms'] ) );
		if ( empty( $enabled ) ) {
			return '';
		}

		$shape     = in_array( $options['button_shape'], array( 'pill', 'square', 'circle' ), true ) ? $options['button_shape'] : 'pill';
		$style     = in_array( $options['button_style'] ?? 'brand', array( 'neutral', 'brand', 'soft' ), true ) ? $options['button_style'] : 'brand';
		$labels    = in_array( $options['button_labels'] ?? 'icon-only', array( 'icon-only', 'compact', 'label' ), true ) ? $options['button_labels'] : 'icon-only';
		$mobile    = in_array( $options['mobile_behavior'] ?? 'wrap', array( 'wrap', 'scroll', 'sticky' ), true ) ? $options['mobile_behavior'] : 'wrap';
		$size      = max( 12, min( 64, absint( $options['icon_size'] ) ) );
		$new_tab   = ! empty( $options['open_new_tab'] );
		$label     = $options['prepend_text'];
		$permalink = get_permalink( $post_id );
		$title     = wp_strip_all_tags( get_the_title( $post_id ) );
		$short_url = $this->get_short_url( $post_id );

		ob_start();
		?>
		<div class="ss-spp ss-spp-<?php echo esc_attr( $shape ); ?> ss-spp-style-<?php echo esc_attr( $style ); ?> ss-spp-labels-<?php echo esc_attr( $labels ); ?> ss-spp-mobile-<?php echo esc_attr( $mobile ); ?>" role="group" aria-label="<?php esc_attr_e( 'Share and print tools', 'ss-share-print-pro' ); ?>">
			<?php if ( '' !== $label ) : ?>
				<span class="ss-spp-label"><?php echo esc_html( $label ); ?></span>
			<?php endif; ?>
			<div class="ss-spp-buttons">
				<?php foreach ( $enabled as $platform ) : ?>
					<?php if ( 'copylink' === $platform ) : ?>
						<button type="button" class="ss-spp-btn ss-spp-copy" data-action="copy" data-platform="copylink" data-url="<?php echo esc_url( $short_url ); ?>" aria-label="<?php esc_attr_e( 'Copy short link', 'ss-share-print-pro' ); ?>" title="<?php esc_attr_e( 'Copy short link', 'ss-share-print-pro' ); ?>">
							<?php echo $this->svg( 'copy', $size ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php if ( 'icon-only' !== $labels ) : ?><span class="ss-spp-button-text"><?php esc_html_e( 'Copy', 'ss-share-print-pro' ); ?></span><?php endif; ?>
						</button>
					<?php elseif ( 'print' === $platform ) : ?>
						<button type="button" class="ss-spp-btn ss-spp-print" data-action="print" data-platform="print" data-print-url="<?php echo esc_url( $this->get_print_url( $post_id ) ); ?>" aria-label="<?php esc_attr_e( 'Open print view', 'ss-share-print-pro' ); ?>" title="<?php esc_attr_e( 'Open print view', 'ss-share-print-pro' ); ?>">
							<?php echo $this->svg( 'print', $size ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php if ( 'icon-only' !== $labels ) : ?><span class="ss-spp-button-text"><?php esc_html_e( 'Print', 'ss-share-print-pro' ); ?></span><?php endif; ?>
						</button>
					<?php else : ?>
						<?php $href = $this->platform_url( $platform, $permalink, $title ); ?>
						<?php if ( $href ) : ?>
							<a class="ss-spp-btn ss-spp-<?php echo esc_attr( $platform ); ?>" data-platform="<?php echo esc_attr( $platform ); ?>" href="<?php echo esc_url( $href ); ?>"<?php echo $new_tab ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> aria-label="<?php echo esc_attr( $this->platform_label( $platform ) ); ?>" title="<?php echo esc_attr( $this->platform_label( $platform ) ); ?>">
								<?php echo $this->svg( $platform, $size ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php if ( 'icon-only' !== $labels ) : ?><span class="ss-spp-button-text"><?php echo esc_html( 'compact' === $labels ? $this->platform_short_label( $platform ) : $this->platform_label( $platform ) ); ?></span><?php endif; ?>
							</a>
						<?php endif; ?>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	private function platform_label( $platform ) {
		$labels = array(
			'facebook' => __( 'Share on Facebook', 'ss-share-print-pro' ),
			'twitter'  => __( 'Share on X', 'ss-share-print-pro' ),
			'whatsapp' => __( 'Share on WhatsApp', 'ss-share-print-pro' ),
			'linkedin' => __( 'Share on LinkedIn', 'ss-share-print-pro' ),
			'telegram' => __( 'Share on Telegram', 'ss-share-print-pro' ),
			'reddit'   => __( 'Share on Reddit', 'ss-share-print-pro' ),
		);
		return $labels[ $platform ] ?? ucfirst( $platform );
	}

	private function platform_short_label( $platform ) {
		$labels = array(
			'facebook' => __( 'Facebook', 'ss-share-print-pro' ),
			'twitter'  => __( 'X', 'ss-share-print-pro' ),
			'whatsapp' => __( 'WhatsApp', 'ss-share-print-pro' ),
			'linkedin' => __( 'LinkedIn', 'ss-share-print-pro' ),
			'telegram' => __( 'Telegram', 'ss-share-print-pro' ),
			'reddit'   => __( 'Reddit', 'ss-share-print-pro' ),
		);
		return $labels[ $platform ] ?? ucfirst( $platform );
	}

	private function regex_linkify_media( $html ) {
		$html = preg_replace_callback(
			'#<(iframe|video|audio)[^>]*(?:src=["\']([^"\']+)["\'])?[^>]*>(.*?)</\1>#is',
			function( $matches ) {
				$src = ! empty( $matches[2] ) ? $matches[2] : '';
				if ( ! $src && ! empty( $matches[3] ) && preg_match( '#<source[^>]+src=["\']([^"\']+)["\']#i', $matches[3], $source ) ) {
					$src = $source[1];
				}
				if ( ! $src ) {
					return '';
				}
				$url = esc_url( $src );
				return '<p class="ssp-media-link"><a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $src ) . '</a></p>';
			},
			$html
		);
		return $html;
	}

	private function process_content_for_print( $html, $linkify = true ) {
		if ( ! class_exists( 'DOMDocument' ) || ! class_exists( 'DOMXPath' ) ) {
			if ( $linkify ) {
				$html = $this->regex_linkify_media( $html );
			}
			return array( $html, array() );
		}

		$toc = array();
		$dom = new DOMDocument( '1.0', get_bloginfo( 'charset' ) );
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div id="ss-spp-print-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );

		if ( $linkify ) {
			foreach ( array( '//iframe', '//video', '//audio' ) as $query ) {
				$nodes = $xpath->query( $query );
				if ( ! $nodes ) {
					continue;
				}
				foreach ( iterator_to_array( $nodes ) as $node ) {
					$src = $node->getAttribute( 'src' );
					if ( ! $src ) {
						$sources = $node->getElementsByTagName( 'source' );
						if ( $sources->length ) {
							$src = $sources->item( 0 )->getAttribute( 'src' );
						}
					}
					if ( ! $src || ! $node->parentNode ) {
						continue;
					}
					$p = $dom->createElement( 'p' );
					$p->setAttribute( 'class', 'ssp-media-link' );
					$a = $dom->createElement( 'a', $src );
					$a->setAttribute( 'href', esc_url_raw( $src ) );
					$a->setAttribute( 'target', '_blank' );
					$a->setAttribute( 'rel', 'noopener noreferrer' );
					$p->appendChild( $a );
					$node->parentNode->replaceChild( $p, $node );
				}
			}
		}

		$heading_nodes = $xpath->query( '//h2|//h3' );
		if ( $heading_nodes ) {
			$index = 1;
			foreach ( $heading_nodes as $heading ) {
				$text = trim( $heading->textContent );
				if ( '' === $text ) {
					continue;
				}
				$id = $heading->getAttribute( 'id' );
				if ( '' === $id ) {
					$id = 'ssp-heading-' . $index . '-' . substr( md5( $text ), 0, 8 );
					$heading->setAttribute( 'id', $id );
				}
				$toc[] = array(
					'id'    => $id,
					'text'  => $text,
					'level' => strtolower( $heading->nodeName ),
				);
				$index++;
			}
		}

		$root  = $dom->getElementById( 'ss-spp-print-root' );
		$inner = '';
		if ( $root ) {
			foreach ( $root->childNodes as $child ) {
				$inner .= $dom->saveHTML( $child );
			}
		} else {
			$inner = $dom->saveHTML();
		}

		$inner = preg_replace( '/^<\?xml[^>]+>/', '', $inner );
		return array( $inner, $toc );
	}

	private function render_toc_html( $toc, $heading = 'Table of Contents' ) {
		if ( empty( $toc ) ) {
			return '';
		}

		$out = '<nav class="ssp-print-toc" aria-label="' . esc_attr__( 'Table of contents', 'ss-share-print-pro' ) . '">';
		$out .= '<h2>' . esc_html( $heading ) . '</h2><ol>';
		foreach ( $toc as $item ) {
			$class = 'h3' === $item['level'] ? ' class="depth-2"' : '';
			$out  .= '<li' . $class . '><a href="#' . esc_attr( $item['id'] ) . '">' . esc_html( $item['text'] ) . '</a></li>';
		}
		$out .= '</ol></nav>';
		return $out;
	}

	public function maybe_render_print_view() {
		if ( ! $this->is_print_request() || ! is_singular() ) {
			return;
		}

		global $post;
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$resolved_post_id = $this->resolve_share_post_id( $post->ID );
		if ( $resolved_post_id && $resolved_post_id !== (int) $post->ID ) {
			$translated_post = get_post( $resolved_post_id );
			if ( $translated_post instanceof WP_Post ) {
				$post = $translated_post;
			}
		}

		$this->rendering_print_view = true;
		remove_filter( 'the_content', array( $this, 'auto_insert' ), 20 );

		setup_postdata( $post );
		$options     = $this->get_options();
		$content_raw = apply_filters( 'the_content', get_the_content( null, false, $post ) );
		list( $content_processed, $toc ) = $this->process_content_for_print( $content_raw, ! empty( $options['linkify_media'] ) );

		add_filter( 'the_content', array( $this, 'auto_insert' ), 20 );
		$this->rendering_print_view = false;

		$logo        = ! empty( $options['print_logo_url'] ) ? esc_url( $options['print_logo_url'] ) : '';
		$show_toc    = ! empty( $options['print_show_toc'] );
		$toc_heading = $options['toc_heading'] ?: __( 'Table of Contents', 'ss-share-print-pro' );
		$toc_html    = $show_toc ? $this->render_toc_html( $toc, $toc_heading ) : '';
		$featured    = get_the_post_thumbnail_url( $post, 'large' );
		$extra_css   = $this->sanitize_inline_css_for_output( $options['additional_css'] );
		$footer_html = wp_kses_post( $options['copyright_html'] );
		$site_name   = get_bloginfo( 'name' );

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,follow">
<title><?php echo esc_html( get_the_title( $post ) . ' – ' . $site_name ); ?></title>
<style>
:root { color-scheme: light; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #fff; color: #111; }
body { font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, "Noto Sans Bengali", "Noto Sans", sans-serif; line-height: 1.65; font-size: 16px; }
a { color: inherit; text-decoration: underline; overflow-wrap: anywhere; }
img, video { max-width: 100%; height: auto; }
.ssp-print-cover { min-height: 100vh; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 2.5cm 2cm; break-after: page; page-break-after: always; }
.ssp-print-cover h1 { font-size: clamp(30px, 6vw, 56px); line-height: 1.18; margin: 0 0 18px; max-width: 1100px; }
.ssp-print-meta { color: #555; margin: 0 0 10px; }
.ssp-print-author { font-weight: 700; margin: 0 0 18px; }
.ssp-print-logo img { max-width: 260px; max-height: 120px; object-fit: contain; margin-top: 20px; }
.ssp-print-wrapper { max-width: 900px; margin: 0 auto; padding: 2cm 1.6cm; }
.ssp-print-featured { text-align: center; margin: 0 0 32px; break-after: page; page-break-after: always; }
.ssp-print-featured img { max-height: 75vh; object-fit: contain; }
.ssp-print-toc { break-after: page; page-break-after: always; border: 1px solid #ddd; padding: 24px 28px; margin: 0 0 32px; }
.ssp-print-toc h2 { margin-top: 0; }
.ssp-print-toc ol { padding-left: 1.4rem; margin-bottom: 0; }
.ssp-print-toc li { margin: 0 0 8px; }
.ssp-print-toc li.depth-2 { margin-left: 1rem; font-size: 95%; }
.ssp-print-content h1, .ssp-print-content h2, .ssp-print-content h3 { line-height: 1.25; break-after: avoid; page-break-after: avoid; }
.ssp-print-content h2 { margin-top: 2rem; padding-top: .5rem; border-top: 1px solid #eee; }
.ssp-print-content blockquote { border-left: 4px solid #ccc; padding-left: 16px; margin-left: 0; color: #333; }
.ssp-print-content table { width: 100%; border-collapse: collapse; }
.ssp-print-content th, .ssp-print-content td { border: 1px solid #ddd; padding: 8px; vertical-align: top; }
.ssp-media-link { font-size: 90%; padding: 10px 12px; background: #f6f6f6; border: 1px solid #e5e5e5; }
.ssp-print-footer { border-top: 1px solid #ddd; margin-top: 42px; padding-top: 16px; color: #555; font-size: 90%; }
.ssp-print-actions { position: fixed; top: 16px; right: 16px; display: flex; gap: 8px; z-index: 99999; }
.ssp-print-actions button { border: 1px solid #ccc; background: #fff; border-radius: 999px; padding: 8px 14px; cursor: pointer; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
@media print {
	@page { size: A4; margin: 1.6cm; }
	body { font-size: 12pt; }
	.ssp-print-actions { display: none !important; }
	.ssp-print-cover { padding: 0; }
	.ssp-print-wrapper { max-width: none; padding: 0; }
	a { text-decoration: none; }
	a[href]::after { content: "" !important; }
}
<?php echo $extra_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</style>
</head>
<body class="ssp-print-view">
	<div class="ssp-print-actions ss-spp-no-print">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'ss-share-print-pro' ); ?></button>
		<button type="button" onclick="window.close()"><?php esc_html_e( 'Close', 'ss-share-print-pro' ); ?></button>
	</div>

	<section class="ssp-print-cover">
		<h1><?php echo esc_html( get_the_title( $post ) ); ?></h1>
		<p class="ssp-print-meta"><?php echo esc_html( get_the_date( '', $post ) ); ?></p>
		<p class="ssp-print-author"><?php echo esc_html( get_the_author_meta( 'display_name', (int) $post->post_author ) ); ?></p>
		<?php if ( $logo ) : ?>
			<div class="ssp-print-logo"><img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $site_name ); ?>"></div>
		<?php endif; ?>
	</section>

	<main class="ssp-print-wrapper">
		<?php if ( $featured ) : ?>
			<section class="ssp-print-featured"><img src="<?php echo esc_url( $featured ); ?>" alt="<?php echo esc_attr( get_the_title( $post ) ); ?>"></section>
		<?php endif; ?>

		<?php echo $toc_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

		<article class="ssp-print-content">
			<?php echo $content_processed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</article>

		<?php if ( $footer_html ) : ?>
			<footer class="ssp-print-footer"><?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></footer>
		<?php endif; ?>
	</main>
</body>
</html>
		<?php
		wp_reset_postdata();
		exit;
	}

	private function sanitize_inline_css_for_output( $css ) {
		$css = wp_strip_all_tags( (string) $css );
		$css = str_ireplace( array( '</style', '<style', '<?php', '?>' ), '', $css );
		return trim( $css );
	}

	private function svg( $icon, $size ) {
		$size = max( 12, min( 64, absint( $size ) ) );
		$attrs = 'class="ss-spp-icon" data-icon="' . esc_attr( $icon ) . '" width="' . esc_attr( $size ) . '" height="' . esc_attr( $size ) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"';

		switch ( $icon ) {
			case 'facebook':
				$path = '<path d="M22 12.06C22 6.48 17.52 2 11.94 2S2 6.48 2 12.06c0 5.03 3.68 9.2 8.49 9.94v-7.03H7.97v-2.91h2.52V9.84c0-2.49 1.48-3.86 3.74-3.86 1.08 0 2.21.19 2.21.19v2.43h-1.24c-1.23 0-1.61.76-1.61 1.54v1.85h2.74l-.44 2.91h-2.3V22c4.81-.74 8.41-4.91 8.41-9.94z"/>';
				break;
			case 'twitter':
				$path = '<path d="M18.9 2.5h3.3l-7.2 8.2 8.5 10.8h-6.7l-5.2-6.6-6 6.6H2.3l7.7-8.5L1.9 2.5h6.8l4.7 6 5.5-6zm-1.2 17.1h1.8L7.7 4.3H5.8l11.9 15.3z"/>';
				break;
			case 'whatsapp':
				$path = '<path d="M20.5 3.5A11.8 11.8 0 0 0 2.3 18l-1.3 4.8 4.9-1.3A11.8 11.8 0 0 0 20.5 3.5zm-8.4 16.3c-1.7 0-3.3-.5-4.7-1.4l-.3-.2-2.9.8.8-2.8-.2-.3a8.8 8.8 0 1 1 7.3 3.9zm4.8-6.6c-.3-.1-1.6-.8-1.8-.9-.2-.1-.4-.1-.6.1-.2.3-.7.9-.8 1.1-.2.2-.3.2-.6.1-.3-.1-1.1-.4-2.1-1.3-.8-.7-1.3-1.5-1.5-1.8-.2-.3 0-.4.1-.5l.4-.5c.1-.2.2-.3.3-.5.1-.2.1-.4 0-.5 0-.1-.6-1.4-.8-1.9-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.2.3-.9.9-.9 2.1s.9 2.4 1 2.6c.1.2 1.8 2.8 4.4 3.9.6.3 1.1.4 1.5.5.6.2 1.2.2 1.6.1.5-.1 1.6-.7 1.8-1.3.2-.6.2-1.2.2-1.3-.1 0-.2-.1-.5-.2z"/>';
				break;
			case 'linkedin':
				$path = '<path d="M4.98 3.5C4.98 4.88 3.86 6 2.5 6S0 4.88 0 3.5 1.12 1 2.5 1s2.48 1.12 2.48 2.5zM.35 8h4.3v15h-4.3V8zm7.1 0h4.1v2.05h.06c.57-1.08 1.96-2.22 4.04-2.22 4.32 0 5.12 2.84 5.12 6.54V23h-4.3v-7.66c0-1.83-.03-4.18-2.55-4.18-2.55 0-2.94 1.99-2.94 4.04V23h-4.3V8z" transform="translate(1.5 0) scale(.94)"/>';
				break;
			case 'telegram':
				$path = '<path d="M21.7 3.3 2.8 10.6c-1.3.5-1.3 1.2-.2 1.5l4.8 1.5 1.9 5.8c.2.6.1.8.7.8.4 0 .7-.2 1-.5l2.4-2.4 5 3.7c.9.5 1.6.3 1.9-.9l3.4-16c.3-1.4-.6-2-1.9-1.4zM8.1 13.2l10.6-6.7c.5-.3.9-.1.6.2l-9.1 8.2-.4 3.5-1.7-5.2z"/>';
				break;
			case 'reddit':
				$path = '<path d="M24 11.8c0-1.4-1.1-2.5-2.5-2.5-.7 0-1.3.3-1.8.7-1.7-1.2-4-2-6.6-2.1l1.1-5.1 3.6.8c.1 1 .9 1.8 1.9 1.8 1.1 0 2-.9 2-2s-.9-2-2-2c-.8 0-1.5.5-1.8 1.2l-4.1-.9c-.3-.1-.6.1-.7.4l-1.2 5.8c-2.7.1-5.1.8-6.8 2.1-.5-.5-1.1-.7-1.8-.7C1.9 9.3.8 10.4.8 11.8c0 .9.5 1.7 1.2 2.1 0 .2-.1.5-.1.7 0 3.7 4.5 6.7 10.1 6.7s10.1-3 10.1-6.7c0-.2 0-.5-.1-.7.8-.4 1.3-1.2 1.3-2.1zM6.7 13.5c0-1 .8-1.8 1.8-1.8s1.8.8 1.8 1.8-.8 1.8-1.8 1.8-1.8-.8-1.8-1.8zm9.7 4.2c-1.3 1.3-3.8 1.4-4.4 1.4s-3.1-.1-4.4-1.4c-.2-.2-.2-.6 0-.8s.6-.2.8 0c.8.8 2.5 1 3.6 1s2.8-.2 3.6-1c.2-.2.6-.2.8 0s.2.6 0 .8zm-.9-2.4c-1 0-1.8-.8-1.8-1.8s.8-1.8 1.8-1.8 1.8.8 1.8 1.8-.8 1.8-1.8 1.8z"/>';
				break;
			case 'copy':
				$path = '<path d="M16 1H4c-1.1 0-2 .9-2 2v12h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z"/>';
				break;
			case 'print':
				$path = '<path d="M19 8H5c-1.7 0-3 1.3-3 3v6h4v4h12v-4h4v-6c0-1.7-1.3-3-3-3zM8 19v-5h8v5H8zm11-4h-1v-3H6v3H5v-4c0-.6.4-1 1-1h12c.6 0 1 .4 1 1v4zM17 3H7v4h10V3z"/>';
				break;
			default:
				$path = '<circle cx="12" cy="12" r="10"/>';
		}

		return '<svg ' . $attrs . ' xmlns="http://www.w3.org/2000/svg">' . $path . '</svg>';
	}
}

if ( ! function_exists( 'ss_spp_is_shortcode_present_on_current_post' ) ) {
	function ss_spp_is_shortcode_present_on_current_post() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_post();
		return $post instanceof WP_Post && has_shortcode( $post->post_content, 'ss_share_print' );
	}
}
