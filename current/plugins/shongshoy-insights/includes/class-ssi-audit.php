<?php
/** Incremental, read-only diagnostics of anonymous WordPress output. */
defined( 'ABSPATH' ) || exit;

final class SSI_Audit {
	private const CURSOR = 'ssi_render_audit_cursor';
	private const MAX_HTML = 262144;

	public static function provider() {
		if ( has_action( 'wp_head', 'rank_math/head' ) || has_action( 'rank_math/head' ) ) {
			return 'Rank Math output hooks';
		}
		if ( class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_module_active' )
			&& Jetpack::is_module_active( 'seo-tools' ) && ! apply_filters( 'jetpack_disable_seo_tools', false ) ) {
			return 'Jetpack SEO Tools';
		}
		return 'WordPress and companion routes';
	}

	public static function run( $deadline = 0 ) {
		global $wpdb;
		$deadline = $deadline ?: microtime( true ) + 15;
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		if ( ! $types ) {
			return array( 'state' => 'complete', 'checked' => 0 );
		}
		$cursor = absint( get_option( self::CURSOR, 0 ) );
		$limit = min( 15, max( 1, absint( SSI_Settings::get( 'audit_posts_per_run' ) ) ) );
		$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$posts = $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND post_status='publish' AND post_password='' AND post_type IN ({$marks}) ORDER BY ID LIMIT %d",
			array_merge( array( $cursor ), array_values( $types ), array( $limit ) )
		) );
		if ( $wpdb->last_error ) {
			return array( 'state' => 'error', 'message' => 'Published content could not be enumerated.' );
		}
		if ( ! $posts ) {
			update_option( self::CURSOR, 0, false );
			return array( 'state' => 'complete', 'checked' => 0 );
		}
		$sitemap_data = get_transient( 'ssi_sitemap_diagnostic' );
		if ( false === $sitemap_data && microtime( true ) < $deadline - 8 ) {
			$sitemap_data = self::check_sitemap( min( $deadline - 4, microtime( true ) + 7 ) );
		}
		$checked = 0;
		$failed = 0;
		$visited = 0;
		$audit_table = SSI_DB::table( 'audit_state' );
		$provider = self::provider();
		foreach ( $posts as $id ) {
			if ( microtime( true ) > $deadline - 2 ) {
				break;
			}
			++$visited;
			$cursor = (int) $id;
			$post = get_post( $id );
			$url = get_permalink( $id );
			if ( ! $post || ! $url || ! self::is_site_url( $url ) ) {
				continue;
			}
			$translations = self::translation_urls( $id );
			$settings_fingerprint = array( get_option( 'blog_public' ), get_option( 'permalink_structure' ), $provider, SSI_VERSION );
			$source = function_exists( 'shongshoy_core_get_external_featured_image_url' ) ? shongshoy_core_get_external_featured_image_url( $id ) : '';
			$fingerprint = SSI_Utils::hash( wp_json_encode( array( $post->post_modified_gmt, $url, $translations, $source,
				get_post_thumbnail_id( $id ), get_post_meta( $id, 'jetpack_seo_noindex', true ),
				get_post_meta( $id, 'advanced_seo_description', true ), get_post_meta( $id, 'jetpack_seo_html_title', true ),
				$settings_fingerprint,
			) ) );
			$seen = $wpdb->get_row( $wpdb->prepare( "SELECT fingerprint,checked_at FROM {$audit_table} WHERE post_id=%d", $id ), ARRAY_A );
			if ( $seen && $seen['fingerprint'] === $fingerprint && strtotime( (string) $seen['checked_at'] . ' UTC' ) > time() - WEEK_IN_SECONDS ) {
				continue;
			}
			$response = wp_safe_remote_get( $url, array(
				'timeout' => min( 4, max( 1, $deadline - microtime( true ) ) ),
				'redirection' => 0, 'limit_response_size' => self::MAX_HTML,
				'user-agent' => 'ShongshoyInsights/' . SSI_VERSION . ' Technical Audit',
			) );
			$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				++$failed;
				self::save_issue( $id, 'http', sprintf( 'The published permalink returned HTTP %d to the anonymous audit request. Check the responsible route or cache.', $code ), $url );
				continue;
			}
			$html = wp_remote_retrieve_body( $response );
			$head_end = stripos( $html, '</head' );
			if ( false === $head_end ) {
				++$failed;
				self::save_issue( $id, 'http', 'The audit response did not contain a complete HTML head within its byte budget.', $url );
				continue;
			}
			$robots_header = wp_remote_retrieve_header( $response, 'x-robots-tag' );
			$findings = self::analyze(
				substr( $html, 0, $head_end ), $url, $translations,
				get_option( 'blog_public' ) && ! get_post_meta( $id, 'jetpack_seo_noindex', true ),
				is_array( $robots_header ) ? implode( ',', $robots_header ) : (string) $robots_header, $source
			);
			if ( ! empty( $sitemap_data['complete'] ) && get_option( 'blog_public' )
				&& ! get_post_meta( $id, 'jetpack_seo_noindex', true )
				&& ! isset( $findings['robots'] ) && ! isset( $findings['canonical'] )
				&& ! in_array( SSI_Utils::hash( self::url_key( $url ) ), $sitemap_data['url_hashes'], true ) ) {
				$findings['sitemap'] = 'This permalink was absent from the complete, bounded sitemap set observed. Check the provider’s inclusion and indexing settings.';
			}
			foreach ( $findings as $issue => $message ) {
				if ( ! self::save_issue( $id, $issue, $message, $url ) ) {
					return array( 'state' => 'error', 'checked' => $checked, 'message' => 'A rendered audit finding could not be written.' );
				}
			}
			if ( ! self::resolve_other_findings( $id, array_keys( $findings ) ) || false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$audit_table} (post_id,fingerprint,checked_at) VALUES (%d,%s,%s) ON DUPLICATE KEY UPDATE fingerprint=VALUES(fingerprint),checked_at=VALUES(checked_at)", $id, $fingerprint, current_time( 'mysql', true ) ) ) ) {
				return array( 'state' => 'error', 'checked' => $checked, 'message' => 'The rendered audit checkpoint could not be saved.' );
			}
			++$checked;
		}
		update_option( self::CURSOR, $cursor, false );
		return array( 'state' => $failed || $visited < count( $posts ) ? 'partial' : 'complete', 'checked' => $checked, 'failed' => $failed );
	}

	public static function analyze( $head, $url, array $translations, $indexable, $robots_header = '', $external_image = '' ) {
		$document = new WP_HTML_Tag_Processor( $head );
		$titles = 0;
		$descriptions = array();
		$canonical = array();
		$alternates = array();
		$open_graph = array();
		$robots = $robots_header;
		while ( $document->next_tag() ) {
			switch ( $document->get_tag() ) {
				case 'TITLE':
					++$titles;
					break;
				case 'META':
					$name = strtolower( (string) $document->get_attribute( 'name' ) );
					$property = strtolower( (string) $document->get_attribute( 'property' ) );
					$content = trim( (string) $document->get_attribute( 'content' ) );
					if ( 'description' === $name ) {
						$descriptions[] = $content;
					} elseif ( 'robots' === $name || 'googlebot' === $name ) {
						$robots .= ',' . $content;
					}
					if ( $content && str_starts_with( $property, 'og:' ) ) {
						$open_graph[ $property ][] = $content;
					}
					break;
				case 'LINK':
					$rel = strtolower( (string) $document->get_attribute( 'rel' ) );
					$href = trim( (string) $document->get_attribute( 'href' ) );
					if ( 'canonical' === $rel ) {
						$canonical[] = $href;
					} elseif ( 'alternate' === $rel && $document->get_attribute( 'hreflang' ) ) {
						$alternates[ strtolower( (string) $document->get_attribute( 'hreflang' ) ) ][] = $href;
					}
					break;
			}
		}
		$issues = array();
		if ( 1 !== $titles || ! preg_match( '~<title\b[^>]*>\s*[^<\s]~i', $head ) ) {
			$issues['title'] = 'Check the title template in the active SEO provider and remove any competing title output.';
		}
		if ( 1 !== count( $descriptions ) || empty( $descriptions[0] ) ) {
			$issues['description'] = 'The rendered description is missing or duplicated. Check the SEO provider and companion output for this content.';
		}
		if ( 1 !== count( $canonical ) || self::url_key( $canonical[0] ?? '' ) !== self::url_key( $url ) ) {
			$issues['canonical'] = 'Check the canonical URL in the SEO provider and the route owner. It is missing, duplicated, or differs from the published permalink.';
		}
		$directives = array_map( 'trim', explode( ',', strtolower( $robots ) ) );
		if ( in_array( 'noindex', $directives, true ) && ( $indexable || in_array( 'index', $directives, true ) ) ) {
			$issues['robots'] = 'A noindex directive may be unexpected or conflicts with an index directive. Verify the intended indexing policy.';
		}
		if ( $translations ) {
			foreach ( $translations as $language => $translation ) {
				$matches = array();
				foreach ( $alternates as $locale => $hrefs ) {
					if ( $locale === $language || str_starts_with( $locale, $language . '-' ) ) {
						array_push( $matches, ...$hrefs );
					}
				}
				if ( 1 !== count( $matches ) || self::url_key( $matches[0] ) !== self::url_key( $translation ) ) {
					$issues['hreflang'] = 'Check the Polylang translation links and hreflang targets for this language pair.';
					break;
				}
			}
		}
		if ( empty( $open_graph['og:title'] ) || empty( $open_graph['og:url'] ) || empty( $open_graph['og:image'] ) ) {
			$issues['social'] = 'Required social-preview fields are missing. Check the SEO provider and the post’s featured image.';
		}
		if ( $external_image && empty( $open_graph['og:image'] ) ) {
			$issues['external_image'] = 'A Core external featured image is configured but the rendered social preview has no image.';
		}
		$ids = array();
		if ( preg_match_all( '~<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script\s*>~is', $head, $blocks ) ) {
			foreach ( array_slice( $blocks[1], 0, 20 ) as $json ) {
				$schema = json_decode( trim( $json ), true, 24 );
				if ( ! is_array( $schema ) || self::duplicate_schema_node( $schema, $ids ) ) {
					$issues['schema'] = 'Inspect the rendered JSON-LD for invalid data or duplicate typed entity IDs.';
					break;
				}
			}
		}
		return $issues;
	}

	private static function duplicate_schema_node( array $node, array &$ids ) {
		if ( is_string( $node['@id'] ?? null ) && isset( $node['@type'] ) ) {
			$id = $node['@id'];
			if ( isset( $ids[ $id ] ) ) {
				return true;
			}
			$ids[ $id ] = true;
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) && self::duplicate_schema_node( $child, $ids ) ) {
				return true;
			}
		}
		return false;
	}

	private static function translation_urls( $id ) {
		$urls = array();
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$posts = (array) pll_get_post_translations( $id );
			foreach ( count( $posts ) > 1 ? $posts : array() as $language => $post_id ) {
				if ( 'publish' === get_post_status( $post_id ) ) {
					$urls[ strtolower( $language ) ] = get_permalink( $post_id );
				}
			}
		}
		return $urls;
	}

	private static function is_site_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_home_url' ) ) {
			foreach ( array_slice( (array) pll_languages_list( array( 'fields' => 'slug' ) ), 0, 10 ) as $language ) {
				$hosts[] = strtolower( (string) wp_parse_url( pll_home_url( $language ), PHP_URL_HOST ) );
			}
		}
		return $host && in_array( $host, $hosts, true ) && wp_http_validate_url( $url );
	}

	private static function url_key( $url ) {
		if ( ! is_string( $url ) || ! preg_match( '~^https?://~i', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		return strtolower( $parts['scheme'] . '://' . ( $parts['host'] ?? '' ) )
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
			. SSI_Redirect_Path::normalize( SSI_Redirect_Path::extract_path( $url ) )
			. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	private static function save_issue( $id, $type, $message, $url ) {
		return false !== SSI_DB::upsert_insight( array(
			'type' => 'rendered_' . $type, 'severity' => 'medium', 'object_type' => 'post', 'object_id' => (int) $id,
			'identity' => (int) $id, 'title' => 'Rendered ' . str_replace( '_', ' ', $type ), 'message' => $message,
			'evidence' => array( 'url' => $url, 'source' => 'anonymous HTTP response' ),
		) );
	}

	private static function resolve_other_findings( $id, array $types ) {
		global $wpdb;
		$table = SSI_DB::table( 'insights' );
		$sql = $wpdb->prepare( "UPDATE {$table} SET status='resolved',last_seen=%s WHERE object_type='post' AND object_id=%d AND status='active' AND insight_type LIKE %s", current_time( 'mysql' ), $id, $wpdb->esc_like( 'rendered_' ) . '%' );
		if ( $types ) {
			$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$sql .= $wpdb->prepare( " AND insight_type NOT IN ({$marks})", array_map( static fn( $type ) => 'rendered_' . $type, $types ) );
		}
		return false !== $wpdb->query( $sql );
	}

	private static function check_sitemap( $deadline ) {
		$args = array( 'timeout' => 2, 'redirection' => 0, 'limit_response_size' => 65536 );
		$robots = wp_safe_remote_get( home_url( '/robots.txt' ), $args );
		$queue = array();
		if ( ! is_wp_error( $robots ) && 200 === (int) wp_remote_retrieve_response_code( $robots ) ) {
			preg_match_all( '/^sitemap:\s*(\S+)/mi', wp_remote_retrieve_body( $robots ), $matches );
			$queue = array_values( array_unique( $matches[1] ) );
		}
		$complete = (bool) $queue;
		$results = array();
		$seen = array();
		$hashes = array();
		while ( $queue && count( $results ) < 5 && microtime( true ) < $deadline - 1 ) {
			$path = array_shift( $queue );
			if ( isset( $seen[ $path ] ) ) {
				continue;
			}
			$seen[ $path ] = true;
			if ( ! self::is_site_url( $path ) ) {
				$complete = false;
				continue;
			}
			$result = wp_safe_remote_get( $path, $args );
			$code = is_wp_error( $result ) ? 0 : (int) wp_remote_retrieve_response_code( $result );
			$body = wp_remote_retrieve_body( $result );
			$recognized = 200 === $code && (bool) preg_match( '~<(?:sitemapindex|urlset)\b~i', $body );
			$results[] = array( 'url' => esc_url_raw( $path ), 'status' => $code, 'xml' => $recognized );
			if ( ! $recognized || ! preg_match( '~</(?:sitemapindex|urlset)>\s*$~i', $body ) ) {
				$complete = false;
				continue;
			}
			preg_match_all( '~<loc\b[^>]*>\s*([^<]+)\s*</loc>~i', $body, $locs );
			$values = array_map( static fn( $loc ) => html_entity_decode( trim( $loc ), ENT_QUOTES | ENT_XML1, 'UTF-8' ), $locs[1] );
			if ( preg_match( '~<sitemapindex\b~i', $body ) ) {
				$queue = array_values( array_unique( array_merge( $queue, $values ) ) );
				if ( count( $queue ) > 5 ) {
					$complete = false;
					$queue = array_slice( $queue, 0, 5 );
				}
			} else {
				foreach ( $values as $url ) {
					$hashes[ SSI_Utils::hash( self::url_key( $url ) ) ] = true;
					if ( count( $hashes ) >= 750 ) {
						$complete = false;
						break 2;
					}
				}
			}
		}
		$data = array( 'checked_at' => current_time( 'mysql' ), 'results' => $results, 'complete' => $complete && ! $queue && (bool) $hashes, 'url_hashes' => array_keys( $hashes ) );
		set_transient( 'ssi_sitemap_diagnostic', $data, 6 * HOUR_IN_SECONDS );
		return $data;
	}
}
