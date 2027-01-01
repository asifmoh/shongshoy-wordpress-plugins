<?php
/**
 * Safe editorial fixes for links discovered in post content.
 *
 * @package ShongshoyInsights
 */

defined( 'ABSPATH' ) || exit;

final class SSI_Link_Editor {
	private const CAPABILITY = 'ssi_manage_insights';

	public static function boot() {
		add_action( 'admin_post_ssi_replace_link', array( __CLASS__, 'handle_replace' ) );
		add_action( 'admin_post_ssi_bulk_links', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_post_ssi_restore_links', array( __CLASS__, 'restore' ) );
	}

	public static function handle_replace() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ( ! current_user_can( self::CAPABILITY ) && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'You are not allowed to update links.', 'shongshoy-insights' ) );
		}

		check_admin_referer( 'ssi_replace_link' );
		$relation_id = isset( $_POST['relation_id'] ) ? absint( $_POST['relation_id'] ) : 0;
		$replacement = isset( $_POST['replacement_url'] ) ? wp_unslash( $_POST['replacement_url'] ) : '';
		$result      = self::replace_relation( $relation_id, $replacement );

		if ( is_wp_error( $result ) ) {
			set_transient( 'ssi_link_error_' . get_current_user_id(), sanitize_text_field( $result->get_error_message() ), MINUTE_IN_SECONDS );
			$notice = 'link_update_error';
		} else {
			set_transient(
				'ssi_link_success_' . get_current_user_id(),
				sprintf(
					/* translators: %d: number of matching anchors updated. */
					_n( '%d matching link was updated. WordPress revision settings apply.', '%d matching links were updated. WordPress revision settings apply.', $result['replacements'], 'shongshoy-insights' ),
					$result['replacements']
				) . ( ! empty( $result['queued'] ) ? ' The new URL was queued for checking.' : '' ) . ( ! empty( $result['warning'] ) ? ' ' . $result['warning'] : '' ),
				MINUTE_IN_SECONDS
			);
			$notice = 'link_updated';
		}

		$referer = wp_get_referer();
		$target  = $referer && false !== strpos( $referer, 'page=shongshoy-insights-links' ) ? $referer : admin_url( 'admin.php?page=shongshoy-insights-links' );
		wp_safe_redirect( add_query_arg( 'ssi_notice', $notice, $target ) );
		exit;
	}

	public static function replace_relation( $relation_id, $replacement_url, $deadline = 0 ) {
		global $wpdb;
		$deadline = $deadline ?: microtime( true ) + 18;

		$relation_id = absint( $relation_id );
		$row = $relation_id ? $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id,source_post_id,target_hash,target_url FROM ' . SSI_DB::table( 'links' ) . ' WHERE id=%d LIMIT 1',
				$relation_id
			),
			ARRAY_A
		) : null;
		if ( ! is_array( $row ) ) {
			return new WP_Error( 'ssi_link_missing', __( 'The selected link relation no longer exists. Refresh the report and try again.', 'shongshoy-insights' ) );
		}

		$post_id = absint( $row['source_post_id'] );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'ssi_link_edit_denied', __( 'You are not allowed to edit the source post.', 'shongshoy-insights' ) );
		}

		$replacement_url = self::validated_url( $replacement_url );
		if ( is_wp_error( $replacement_url ) ) {
			return $replacement_url;
		}
		if ( hash_equals( SSI_Utils::hash( $row['target_url'] ), SSI_Utils::hash( $replacement_url ) ) ) {
			return new WP_Error( 'ssi_link_unchanged', __( 'Enter a different replacement URL.', 'shongshoy-insights' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return new WP_Error( 'ssi_link_post_missing', __( 'The source post could not be loaded.', 'shongshoy-insights' ) );
		}
		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post_id ) ) {
			return new WP_Error( 'ssi_link_post_locked', __( 'Another editor is editing this post. Try again after they finish.', 'shongshoy-insights' ) );
		}
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return new WP_Error( 'ssi_link_processor_missing', __( 'This WordPress version cannot safely edit an individual HTML link.', 'shongshoy-insights' ) );
		}

		$processor    = new WP_HTML_Tag_Processor( (string) $post->post_content );
		$base_url     = get_permalink( $post_id );
		$old_hash     = SSI_Utils::hash( $row['target_url'] );
		$replacements = 0;
		$edit_deadline = min( $deadline, microtime( true ) + 8 );
		while ( $processor->next_tag() ) {
			if ( microtime( true ) >= $edit_deadline ) { return new WP_Error( 'ssi_link_budget', __( 'This post is too large for a dashboard link edit. Use the WordPress editor instead; no content was changed.', 'shongshoy-insights' ) ); }
			if ( ! in_array( $processor->get_tag(), array( 'A', 'IMG' ), true ) ) { continue; }
			$attribute = 'A' === $processor->get_tag() ? 'href' : 'src';
			$href = $processor->get_attribute( $attribute );
			if ( ! is_string( $href ) || '' === trim( $href ) ) {
				continue;
			}
			$absolute = SSI_Link_Checker::normalize_link_url( $href, $base_url );
			if ( $absolute && hash_equals( $old_hash, SSI_Utils::hash( $absolute ) ) ) {
				$fragment = wp_parse_url( $href, PHP_URL_FRAGMENT );
				$new_href = $replacement_url;
				if ( is_string( $fragment ) && '' !== $fragment && false === strpos( $new_href, '#' ) ) { $new_href .= '#' . $fragment; }
				$processor->set_attribute( $attribute, $new_href );
				++$replacements;
			}
		}

		if ( 0 === $replacements ) {
			return new WP_Error( 'ssi_link_not_in_content', __( 'The link has already changed or is no longer present in the post content.', 'shongshoy-insights' ) );
		}

		$fresh_content = $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $post_id ) );
		if ( $fresh_content !== $post->post_content ) { return new WP_Error( 'ssi_link_stale', __( 'The post changed while this link was being prepared. Refresh the report and try again.', 'shongshoy-insights' ) ); }
		$updated = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $processor->get_updated_html() ),
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$refreshed = microtime( true ) < $deadline - 2 ? SSI_Link_Checker::refresh_post_links( $post_id, $deadline ) : false;
		$queued = true === $refreshed && SSI_Link_Checker::queue_url_for_check( $replacement_url );
		self::delete_orphan_target( $old_hash );

		return array( 'post_id' => $post_id, 'replacements' => $replacements, 'url' => $replacement_url, 'queued' => (bool) $queued, 'warning' => $queued ? '' : __( 'The post was saved, but the link report or recheck queue is incomplete. Run Update now to retry it.', 'shongshoy-insights' ) );
	}

	public static function bulk() {
		self::bulk_guard( 'ssi_bulk_links' );
		$selected = $_POST['relations'] ?? array();
		if ( ! is_array( $selected ) || count( $selected ) > 5 || array_filter( $selected, 'is_scalar' ) !== $selected ) {
			self::bulk_finish( 'Select up to five verified links per batch.' );
		}
		$result = SSI_Scheduler::locked( static function () use ( $selected ) {
			global $wpdb;
			$links = SSI_DB::table( 'links' );
			$targets = SSI_DB::table( 'targets' );
			$job = SSI_DB::start_job( 'link_repair_backup' );
			if ( ! $job ) {
				return new WP_Error( 'ssi_link_backup', 'A revision backup could not be started.' );
			}
			$start = microtime( true );
			$deadline = $start + 18;
			$finished = array();
			$attempted = 0;
			foreach ( array_unique( array_map( 'absint', $selected ) ) as $id ) {
				++$attempted;
				if ( microtime( true ) >= $deadline - 3 ) {
					break;
				}
				$row = $wpdb->get_row( $wpdb->prepare(
					"SELECT l.source_post_id,t.final_url,t.status,t.http_code,t.last_checked FROM {$links} l
					 INNER JOIN {$targets} t ON t.target_hash=l.target_hash WHERE l.id=%d", $id
				), ARRAY_A );
				if ( ! $row || 'redirect' !== $row['status'] || 200 !== (int) $row['http_code']
					|| ! $row['final_url'] || strtotime( $row['last_checked'] ) < time() - WEEK_IN_SECONDS ) {
					continue;
				}
				$post_id = (int) $row['source_post_id'];
				$post = get_post( $post_id );
				if ( ! $post || ! current_user_can( 'edit_post', $post_id ) || ! wp_revisions_enabled( $post ) ) {
					continue;
				}
				$revision = $finished[ $post_id ]['revision'] ?? _wp_put_post_revision( $post );
				if ( ! is_int( $revision ) || ! $revision ) {
					continue;
				}
				$changed = self::replace_relation( $id, $row['final_url'], $deadline );
				if ( ! is_wp_error( $changed ) ) {
					$finished[ $post_id ] = array( 'revision' => $revision, 'after' => SSI_Utils::hash( get_post( $post_id )->post_content ) );
					SSI_DB::finish_job( $job, $start, array( 'posts' => $finished ), '', 'completed' );
				}
			}
			if ( ! $finished ) {
				SSI_DB::finish_job( $job, $start, array(), 'No verified change qualified.', 'failed' );
			}
			return sprintf( '%d post(s) updated. %d selected link(s) considered. Unverified or stale links were left for review.', count( $finished ), $attempted );
		} );
		self::bulk_finish( is_wp_error( $result ) ? $result->get_error_message() : (string) $result );
	}

	public static function latest_backup_id() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT id FROM ' . SSI_DB::table( 'jobs' ) . " WHERE job_key='link_repair_backup' AND status='completed' ORDER BY id DESC LIMIT 1" );
	}

	public static function restore() {
		$id = absint( $_POST['job'] ?? 0 );
		self::bulk_guard( 'ssi_restore_links_' . $id );
		global $wpdb;
		$table = SSI_DB::table( 'jobs' );
		$data = json_decode( (string) $wpdb->get_var( $wpdb->prepare(
			"SELECT summary_json FROM {$table} WHERE id=%d AND job_key='link_repair_backup' AND status='completed'", $id
		) ), true, 10 );
		$posts = $data['posts'] ?? array();
		$restored = 0;
		foreach ( array_slice( $posts, 0, 5, true ) as $post_id => $item ) {
			$post = get_post( $post_id );
			$revision = wp_get_post_revision( (int) $item['revision'] );
			if ( $post && $revision && (int) $revision->post_parent === (int) $post_id && current_user_can( 'edit_post', $post_id )
				&& hash_equals( $item['after'], SSI_Utils::hash( $post->post_content ) )
				&& ( ! function_exists( 'wp_check_post_lock' ) || ! wp_check_post_lock( $post_id ) )
				&& wp_restore_post_revision( $revision->ID, array( 'post_content' ) ) ) {
				++$restored;
				// The next incremental scan will refresh these relationships.
				$wpdb->update( SSI_DB::table( 'audit_state' ), array( 'link_hash' => null ), array( 'post_id' => $post_id ) );
			}
		}
		if ( $posts && count( $posts ) === $restored ) {
			$wpdb->update( $table, array( 'status' => 'rolled_back' ), array( 'id' => $id ) );
		}
		self::bulk_finish( sprintf( '%d post(s) restored. Posts changed after the repair were skipped.', $restored ) );
	}

	private static function bulk_guard( $nonce ) {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || '1' !== ( $_POST['confirm'] ?? '' )
			|| ( ! current_user_can( self::CAPABILITY ) && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Link-edit permission and explicit approval are required.', 'shongshoy-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function bulk_finish( $message ) {
		set_transient( 'ssi_link_result_' . get_current_user_id(), sanitize_text_field( $message ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-insights-references' ) );
		exit;
	}

	public static function suggested_replacement( array $row ) {
		$current = isset( $row['target_url'] ) ? esc_url_raw( $row['target_url'], array( 'http', 'https' ) ) : '';
		$final   = isset( $row['final_url'] ) ? esc_url_raw( $row['final_url'], array( 'http', 'https' ) ) : '';
		if ( (int) ( $row['http_code'] ?? 0 ) >= 200 && (int) ( $row['http_code'] ?? 0 ) < 400 && $final && $current && ! hash_equals( SSI_Utils::hash( $current ), SSI_Utils::hash( $final ) ) && wp_http_validate_url( $final ) ) {
			return $final;
		}

		$home_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$current_host = strtolower( (string) wp_parse_url( $current, PHP_URL_HOST ) );
		if ( ! $current || ! $home_host || $home_host !== $current_host ) {
			return '';
		}

		$post_id = absint( url_to_postid( $current ) );
		$path    = (string) wp_parse_url( $current, PHP_URL_PATH );
		if ( ! $post_id && preg_match( '#/(?:archives/)?([1-9][0-9]*)/?$#', $path, $matches ) ) {
			$post_id = absint( $matches[1] );
		}
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return '';
		}
		$permalink = get_permalink( $post );
		return $permalink && ! hash_equals( SSI_Utils::hash( $current ), SSI_Utils::hash( $permalink ) ) ? $permalink : '';
	}

	private static function validated_url( $url ) {
		if ( ! is_string( $url ) ) { return new WP_Error( 'ssi_link_invalid_url', __( 'Enter a valid public HTTP or HTTPS URL.', 'shongshoy-insights' ) ); }
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'ssi_link_invalid_url', __( 'Enter a valid public HTTP or HTTPS URL.', 'shongshoy-insights' ) );
		}
		return $url;
	}

	private static function delete_orphan_target( $target_hash ) {
		global $wpdb;
		$targets = SSI_DB::table( 'targets' );
		$links   = SSI_DB::table( 'links' );
		$wpdb->query(
			$wpdb->prepare(
				"DELETE t FROM {$targets} t LEFT JOIN {$links} l ON l.target_hash=t.target_hash WHERE t.target_hash=%s AND l.id IS NULL",
				$target_hash
			)
		);
	}
}
