<?php
/**
 * Contextual internal-link injection for virtual/reference pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Shongshoy_Core_Internal_Links {
	private $internal_link_cache = null;

	private const LINK_REFRESH = 'shongshoy_core_refresh_link_rules';
	private const LINK_CACHE = 'shongshoy_core_link_rules_v2';
	private const LINK_BYTES = 524288;
	private const LINK_RULES = 300;

	private function boot_internal_links() {
		if ( $this->enabled( 'internal_links' ) ) {
			add_action( self::LINK_REFRESH, array( $this, 'refresh_internal_link_rules' ) );
			add_filter( 'the_content', array( $this, 'inject_internal_links' ), 18 );
			if ( is_admin() || wp_doing_cron() ) {
				$this->schedule_internal_link_refresh();
			}
		}
	}

	private function schedule_internal_link_refresh() {
		$url = $this->normalise_internal_links_rules_url( $this->setting( 'internal_links_rules_url', '' ) );
		if ( ! $url || ! $this->enabled( 'internal_links' ) || wp_next_scheduled( self::LINK_REFRESH ) ) {
			return;
		}
		$cache = get_option( self::LINK_CACHE, array() );
		$next = ( $cache['url'] ?? '' ) === $url ? ( $cache['next'] ?? 0 ) : 0;
		wp_schedule_single_event( max( time() + 30, $next ), self::LINK_REFRESH );
	}

	public function refresh_internal_link_rules() {
		global $wpdb;
		if ( ! wp_doing_cron() && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$url = $this->normalise_internal_links_rules_url( $this->setting( 'internal_links_rules_url', '' ) );
		if ( ! $url || ! $this->enabled( 'internal_links' ) ) {
			return;
		}
		$lock = 'ss_core_links_' . md5( $wpdb->options );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			$this->schedule_internal_link_refresh();
			return;
		}
		try {
			$cache = (array) get_option( self::LINK_CACHE, array() );
			$max_age = 12 * HOUR_IN_SECONDS;
			if ( ( $cache['url'] ?? '' ) !== $url ) {
				$cache = array( 'url' => $url, 'next' => 0, 'failures' => 0, 'rules' => null );
			}
			if ( $cache['next'] > time() ) {
				return;
			}
			$response = wp_safe_remote_get( $url, array(
				'timeout'             => 4,
				'redirection'         => 0,
				'limit_response_size' => self::LINK_BYTES + 1,
				'headers'             => array( 'Accept' => 'application/json' ),
			) );
			$body = wp_remote_retrieve_body( $response );
			$content_type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
			$rules = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
				&& preg_match( '~^application/(?:json|[a-z0-9.+-]+\+json|octet-stream)(?:\s*;|$)~', $content_type ) ? $this->validate_internal_link_rules( $body ) : null;
			if ( is_array( $rules ) ) {
				$cache['rules'] = $rules;
				$cache['failures'] = 0;
				$cache['next'] = time() + $max_age;
			} else {
				$cache['failures'] = min( 8, $cache['failures'] + 1 );
				$cache['next'] = time() + min( $max_age, ( 2 ** $cache['failures'] ) * 5 * MINUTE_IN_SECONDS );
			}
			update_option( self::LINK_CACHE, $cache, false );
			$this->internal_link_cache = null;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			$this->schedule_internal_link_refresh();
		}
	}

	private function internal_link_rules() {
		if ( null !== $this->internal_link_cache ) {
			return $this->internal_link_cache;
		}
		$url = (string) $this->setting( 'internal_links_rules_url', '' );
		$remote = $url ? (array) get_option( self::LINK_CACHE, array() ) : array();
		$data = ( $remote['url'] ?? '' ) === $url ? ( $remote['rules'] ?? null ) : null;
		if ( null === $data && $url ) {
			$old = get_transient( 'ss_core_ilr_' . md5( $url ) );
			$data = is_array( $old ) && empty( $old['_ss_core_remote_failure'] ) ? $this->validate_internal_link_rules( wp_json_encode( $old ) ) : null;
		}
		$data = $data ?? $this->validate_internal_link_rules( (string) $this->setting( 'internal_links_rules_json', '[]' ) );
		$this->internal_link_cache = array();
		foreach ( $data ?? array() as $rule ) {
			if ( ! $rule['enabled'] ) {
				continue;
			}
			$terms = $rule['keywords'];
			usort( $terms, static function ( $a, $b ) { return strlen( $b ) <=> strlen( $a ); } );
			$pattern = implode( '|', array_map( static function ( $value ) { return preg_quote( $value, '/' ); }, $terms ) );
			$rule['pattern'] = '/(*LIMIT_MATCH=10000)(?<![\x1F\p{L}\p{M}\p{N}&])(?:' . $pattern . ')(?![\p{L}\p{M}\p{N};])/iu';
			$rule['target'] = $this->internal_link_target_key( $rule['url'] );
			$this->internal_link_cache[] = $rule;
		}
		return $this->internal_link_cache;
	}

	private function normalise_internal_links_rules_url( $url ) {
		$url = is_string( $url ) ? esc_url_raw( trim( $url ), array( 'https' ) ) : '';
		$parts = wp_parse_url( $url );
		return ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ( $parts['port'] ?? 443 ) === 443 ? $url : '';
	}

	private function internal_link_is_first_party( $url ) {
		$home_host = preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$url_host = preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		return ! $url_host || $url_host === $home_host;
	}


	private function internal_link_allowed_context( $post_id ) {
		if ( ! $post_id || ! is_singular() || ! in_the_loop() || ! is_main_query() || ! $this->is_front_context() ) {
			return false;
		}
		return in_array( get_post_type( $post_id ), $this->list_setting( 'internal_links_post_types' ), true );
	}

	public function inject_internal_links( $content ) {
		$post_id = get_the_ID();
		if ( ! is_string( $content ) || strlen( $content ) > self::LINK_BYTES || false !== strpos( $content, 'ss-core-internal-link' ) || ! $this->internal_link_allowed_context( $post_id ) || false === strpos( $content, '<' ) ) {
			return $content;
		}
		$rules = $this->internal_link_rules();
		if ( empty( $rules ) ) {
			return $content;
		}
		$limit = min( 10, max( 0, absint( $this->setting( 'internal_links_max', 5 ) ) ) );
		$used = array();
		$used_targets = array();
		$links = 0;
		$skip = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'script', 'style', 'textarea', 'button', 'svg', 'math', 'select', 'option', 'nav' );
		$canonical = wp_get_canonical_url( $post_id ) ?: get_permalink( $post_id );
		$used_targets[ $this->internal_link_target_key( $canonical ) ] = true;
		$language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id, 'slug' ) : '';
		$translations = $this->translation_group_ids( $post_id );
		$rules = array_filter( $rules, static function ( $rule ) use ( $language, $translations ) {
			if ( in_array( $rule['post_id'], $translations, true ) || ( $language && $rule['lang'] && $language !== $rule['lang'] ) ) {
				return false;
			}
			return ! $language || ! $rule['post_id'] || $language === pll_get_post_language( $rule['post_id'], 'slug' );
		} );
		$budget = 1200;
		$stack = array();
		$inserted = array();
		if ( preg_match_all( '/<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>/iu', $content, $existing_links ) ) {
			foreach ( $existing_links[2] as $existing_url ) {
				$used_targets[ $this->internal_link_target_key( $existing_url ) ] = true;
			}
		}
		$parts = wp_html_split( $content );
		foreach ( $parts as $index => $part ) {
			if ( '' === $part || $links >= $limit ) {
				continue;
			}
			if ( '<' === substr( $part, 0, 1 ) ) {
				if ( preg_match( '/^<\/?([a-z0-9]+)\b/i', $part, $tag ) ) {
					$name = strtolower( $tag[1] );
					if ( '/' === substr( trim( $part ), 1, 1 ) ) {
						$pos = array_search( $name, array_reverse( $stack, true ), true );
						if ( false !== $pos ) {
							array_splice( $stack, $pos );
						}
					} elseif ( in_array( $name, $skip, true ) && ! preg_match( '/\/\s*>$/', $part ) ) {
						$stack[] = $name;
					}
				}
				continue;
			}
			if ( $stack || $budget < 1 ) {
				continue;
			}
			foreach ( $rules as $rule ) {
				$target_key = $rule['target'];
				if ( $links >= $limit || isset( $used[ $rule['id'] ] ) || isset( $used_targets[ $target_key ] ) ) {
					continue;
				}
				if ( --$budget < 0 ) {
					break;
				}
				$replacement = preg_replace_callback( $rule['pattern'], function ( $match ) use ( $rule, &$links, &$inserted, $limit ) {
					if ( $links >= $limit ) {
						return $match[0];
					}
					$links++;
					$key = "\x1F" . count( $inserted ) . "\x1F";
					$inserted[ $key ] = '<a class="ss-core-internal-link" href="' . esc_url( $rule['url'] ) . '">' . esc_html( $match[0] ) . '</a>';
					return $key;
				}, $part, 1 );
				if ( null !== $replacement && $replacement !== $part ) {
					$parts[ $index ] = $replacement;
					$part = $replacement;
					$used[ $rule['id'] ] = true;
					$used_targets[ $target_key ] = true;
				}
			}
		}
		$output = implode( '', $parts );
		return $inserted ? strtr( $output, $inserted ) : $output;
	}

	private function normalise_internal_links_json( $raw ) {
		return wp_json_encode( $this->validate_internal_link_rules( $raw ) ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}

	private function validate_internal_link_rules( $raw ) {
		if ( ! is_string( $raw ) || strlen( $raw ) > self::LINK_BYTES ) {
			return null;
		}
		$data = json_decode( $raw, true, 10 );
		$data = $data['rules'] ?? $data;
		if ( ! is_array( $data ) || array_values( $data ) !== $data ) {
			return null;
		}
		$out = array();
		foreach ( array_slice( $data, 0, self::LINK_RULES ) as $rule ) {
			if ( ! is_array( $rule ) || ! is_string( $rule['url'] ?? null ) || strlen( $rule['url'] ) > 2048 ) {
				continue;
			}
			$url = esc_url_raw( $rule['url'], array( 'http', 'https' ) );
			if ( ! $url || ! $this->internal_link_is_first_party( $url ) || wp_parse_url( $url, PHP_URL_USER ) || wp_parse_url( $url, PHP_URL_PASS ) ) {
				continue;
			}
			$terms = array_merge( array_slice( (array) ( $rule['keywords'] ?? array() ), 0, 20 ), array_slice( (array) ( $rule['variants'] ?? array() ), 0, 20 ), array( $rule['keyword'] ?? '' ) );
			$keywords = array();
			foreach ( $terms as $term ) {
				if ( is_string( $term ) && strlen( $term ) <= 160 ) {
					$term = sanitize_text_field( $term );
					if ( '' !== $term ) {
						$keywords[] = $term;
					}
				}
			}
			if ( $keywords ) {
				$out[] = array(
					'id'       => sanitize_key( $rule['id'] ?? '' ) ?: md5( $url ),
					'enabled'  => ! isset( $rule['enabled'] ) || ! empty( $rule['enabled'] ),
					'url'      => $url,
					'post_id'  => is_numeric( $rule['post_id'] ?? null ) ? absint( $rule['post_id'] ) : 0,
					'lang'     => sanitize_key( $rule['lang'] ?? '' ),
					'label'    => sanitize_text_field( $rule['label'] ?? '' ),
					'keywords' => array_values( array_unique( $keywords ) ),
				);
			}
		}
		return $data && ! $out ? null : $out;
	}

	private function internal_link_target_key( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) ) {
			return md5( (string) $url );
		}
		$host = preg_replace( '/^www\./i', '', strtolower( (string) ( $parts['host'] ?? '' ) ) );
		if ( '' === $host ) {
			$host = preg_replace( '/^www\./i', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		}
		$path  = rawurldecode( (string) ( $parts['path'] ?? '/' ) );
		$query = (string) ( $parts['query'] ?? '' );
		return md5( $host . '/' . trim( $path, '/' ) . ( $query ? '?' . $query : '' ) );
	}
}
