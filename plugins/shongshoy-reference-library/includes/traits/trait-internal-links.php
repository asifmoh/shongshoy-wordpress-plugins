<?php
/**
 * Lightweight, rule-based internal linking for remote virtual content.
 *
 * @package Shongshoy_Reference_Library
 */

trait Shongshoy_Reference_Library_Internal_Links {

	private $ss_internal_link_rules_cache = null;
	private $ss_internal_link_used_urls = array();
	private $ss_internal_link_matches = array();

	private function internal_links_enabled() {
		return (bool) absint( get_option( self::OPTION_INTERNAL_LINKS_ENABLED, 0 ) );
	}

	private function internal_links_max() {
		return min( 4, max( 2, absint( get_option( self::OPTION_INTERNAL_LINKS_MAX, 3 ) ) ) );
	}

	private function internal_links_related_enabled() {
		return (bool) absint( get_option( self::OPTION_INTERNAL_LINKS_RELATED_ENABLED, 1 ) );
	}

	private function internal_links_related_title() {
		$title = trim( (string) get_option( self::OPTION_INTERNAL_LINKS_RELATED_TITLE, 'সংশয়ের প্রাসঙ্গিক লেখা' ) );
		return '' === $title ? 'সংশয়ের প্রাসঙ্গিক লেখা' : $title;
	}

	private function internal_link_section_for_view() {
		return 0 === strpos( $this->get_view(), 'books_' ) ? 'books' : 'islam';
	}

	private function get_internal_link_rules() {
		if ( is_array( $this->ss_internal_link_rules_cache ) ) {
			return $this->ss_internal_link_rules_cache;
		}

		$raw = get_option( self::OPTION_INTERNAL_LINKS_RULES, '[]' );
		$rules = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		$remote_url = trim( (string) get_option( self::OPTION_INTERNAL_LINKS_RULES_URL, '' ) );
		if ( $remote_url ) {
			$remote = $this->get_remote_json( $remote_url, 'internal_link_rules_' . $remote_url );
			if ( is_array( $remote ) ) {
				$rules = isset( $remote['rules'] ) && is_array( $remote['rules'] ) ? $remote['rules'] : $remote;
			}
		}
		$this->ss_internal_link_rules_cache = array();
		foreach ( (array) $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['enabled'] ) || empty( $rule['url'] ) ) {
				continue;
			}
			$url = esc_url( $rule['url'] );
			if ( ! $url || ! $this->is_internal_link_url( $url ) ) {
				continue;
			}
			$keywords = array();
			foreach ( array( 'keywords', 'variants' ) as $key ) {
				$values = isset( $rule[ $key ] ) ? $rule[ $key ] : array();
				if ( is_string( $values ) ) {
					$values = preg_split( '/[,\r\n]+/u', $values );
				}
				$keywords = array_merge( $keywords, (array) $values );
			}
			$keywords = array_values( array_unique( array_filter( array_map( static function ( $keyword ) {
				return trim( wp_strip_all_tags( (string) $keyword ) );
			}, $keywords ) ) ) );
			if ( empty( $keywords ) ) {
				continue;
			}
			usort( $keywords, function ( $a, $b ) {
				return ( function_exists( 'mb_strlen' ) ? mb_strlen( $b, 'UTF-8' ) : strlen( $b ) ) <=> ( function_exists( 'mb_strlen' ) ? mb_strlen( $a, 'UTF-8' ) : strlen( $a ) );
			} );
			$this->ss_internal_link_rules_cache[] = array(
				'id'       => sanitize_key( isset( $rule['id'] ) ? $rule['id'] : md5( $url ) ),
				'label'    => sanitize_text_field( isset( $rule['label'] ) ? $rule['label'] : $url ),
				'url'      => $url,
				'section'  => in_array( $rule['section'] ?? 'all', array( 'all', 'islam', 'books' ), true ) ? $rule['section'] : 'all',
				'related'  => ! isset( $rule['related'] ) || ! empty( $rule['related'] ),
				'keywords' => array_values( array_unique( $keywords ) ),
			);
		}
		return $this->ss_internal_link_rules_cache;
	}

	private function is_internal_link_url( $url ) {
		$home_host = strtolower( (string) wp_parse_url( $this->get_root_home_url(), PHP_URL_HOST ) );
		$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home_host = preg_replace( '/^www\./i', '', $home_host );
		$url_host  = preg_replace( '/^www\./i', '', $url_host );
		return ! $url_host || $url_host === $home_host;
	}

	private function is_current_internal_link_url( $url ) {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$current = $this->get_root_home_url( strtok( (string) $request_uri, '?' ) );
		$normalise = static function ( $value ) {
			$parts = wp_parse_url( (string) $value );
			if ( ! is_array( $parts ) ) {
				return '';
			}
			$host = preg_replace( '/^www\./i', '', strtolower( (string) ( $parts['host'] ?? '' ) ) );
			$path = rawurldecode( (string) ( $parts['path'] ?? '/' ) );
			return $host . '/' . trim( $path, '/' );
		};
		return $normalise( $url ) === $normalise( $current );
	}

	private function apply_internal_links_to_html( $html, $section = 'all' ) {
		if ( ! $this->internal_links_enabled() || '' === trim( (string) $html ) ) {
			return (string) $html;
		}

		$rules = $this->get_internal_link_rules();
		if ( empty( $rules ) || count( $this->ss_internal_link_used_urls ) >= $this->internal_links_max() ) {
			return (string) $html;
		}

		$parts = preg_split( '/(<[^>]+>)/u', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$blocked = array();
		$inserted = array();
		foreach ( $parts as $index => $part ) {
			if ( '' === $part || '<' === substr( $part, 0, 1 ) ) {
				if ( preg_match( '/^<\/?([a-z0-9]+)\b/i', $part, $tag ) ) {
					$name = strtolower( $tag[1] );
					if ( preg_match( '/^<\/(a|h[1-6]|blockquote|code|pre|script|style|textarea)\b/i', $part ) ) {
						unset( $blocked[ $name ] );
					} elseif ( preg_match( '/^<(a|h[1-6]|blockquote|code|pre|script|style|textarea)\b/i', $part ) && ! preg_match( '/\/\s*>$/', $part ) ) {
						$blocked[ $name ] = true;
					}
				}
				continue;
			}
			if ( ! empty( $blocked ) || count( $this->ss_internal_link_used_urls ) >= $this->internal_links_max() ) {
				continue;
			}

			foreach ( $rules as $rule ) {
				if ( isset( $this->ss_internal_link_used_urls[ $rule['url'] ] ) || $this->is_current_internal_link_url( $rule['url'] ) || ( 'all' !== $rule['section'] && $rule['section'] !== $section ) ) {
					continue;
				}
				$variants = $rule['keywords'];
				$pattern = '/(?<![\p{L}\p{N}\p{M}])(?:' . implode( '|', array_map( 'preg_quote', $variants ) ) . ')(?![\p{L}\p{N}\p{M}])/iu';
				$replaced = false;
				$parts[ $index ] = preg_replace_callback( $pattern, function ( $match ) use ( $rule, &$replaced, &$inserted ) {
					if ( $replaced ) { return $match[0]; }
					$replaced = true;
					$this->ss_internal_link_used_urls[ $rule['url'] ] = true;
					$this->ss_internal_link_matches[] = array( 'label' => $rule['label'], 'url' => $rule['url'], 'keyword' => $match[0], 'section' => $rule['section'] );
					$placeholder = "\x1Fss-virtual-link-" . count( $inserted ) . "\x1F";
					$inserted[ $placeholder ] = '<a class="ss-virtual-internal-link" href="' . esc_url( $rule['url'] ) . '">' . esc_html( $match[0] ) . '</a>';
					return $placeholder;
				}, $parts[ $index ], 1 );
				if ( $replaced || count( $this->ss_internal_link_used_urls ) >= $this->internal_links_max() ) { break; }
			}
		}
		$output = implode( '', $parts );
		return $inserted ? strtr( $output, $inserted ) : $output;
	}

	private function render_internal_related_links( $plain_text, $section = 'all' ) {
		if ( ! $this->internal_links_enabled() || ! $this->internal_links_related_enabled() ) { return; }
		$matched = array();
		foreach ( $this->get_internal_link_rules() as $rule ) {
			if ( ! $rule['related'] || $this->is_current_internal_link_url( $rule['url'] ) || ( 'all' !== $rule['section'] && $rule['section'] !== $section ) ) { continue; }
			foreach ( $rule['keywords'] as $keyword ) {
				$haystack = wp_strip_all_tags( (string) $plain_text );
				$position = function_exists( 'mb_stripos' ) ? mb_stripos( $haystack, $keyword ) : stripos( $haystack, $keyword );
				if ( false !== $position ) { $matched[ $rule['url'] ] = $rule; break; }
			}
		}
		if ( empty( $matched ) ) { return; }
		?>
		<section class="ss-virtual-related-links ss-islam-panel" aria-labelledby="ss-virtual-related-title">
			<h2 id="ss-virtual-related-title"><?php echo esc_html( $this->internal_links_related_title() ); ?></h2>
			<ul><?php foreach ( array_slice( array_values( $matched ), 0, 6 ) as $rule ) : ?><li><a href="<?php echo esc_url( $rule['url'] ); ?>"><?php echo esc_html( $rule['label'] ); ?></a></li><?php endforeach; ?></ul>
		</section>
		<?php
	}

	private function internal_links_debug_enabled() {
		return current_user_can( 'manage_options' ) && isset( $_GET['ss_link_debug'] ) && '1' === (string) $_GET['ss_link_debug'];
	}

	private function render_internal_links_debug_panel() {
		if ( ! $this->internal_links_debug_enabled() ) { return; }
		?>
		<aside class="ss-virtual-links-debug" aria-label="Internal link debug"><strong>Internal-link audit</strong><p>এই পাতায় বসানো লিঙ্ক: <?php echo esc_html( count( $this->ss_internal_link_matches ) ); ?></p><ul><?php foreach ( $this->ss_internal_link_matches as $match ) : ?><li><?php echo esc_html( $match['keyword'] . ' → ' . $match['label'] . ' (' . $match['url'] . ')' ); ?></li><?php endforeach; ?></ul></aside>
		<?php
	}
}
