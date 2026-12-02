<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbOrderAdmin {
	public function boot_order_admin_hooks() {
		add_action( 'admin_menu', array( $this, 'order_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'order_admin_assets' ) );
		add_action( 'wp_ajax_ss_kb_save_order', array( $this, 'ajax_save_order' ) );
		add_action( 'admin_notices', array( $this, 'render_order_notice' ) );
	}

	private function order_capability( $kind ) {
		$object = 'category' === $kind ? get_taxonomy( self::TAXONOMY ) : get_post_type_object( self::POST_TYPE );
		return $object ? ( 'category' === $kind ? $object->cap->manage_terms : $object->cap->edit_posts ) : '';
	}

	public function order_admin_menu() {
		$parent = 'edit.php?post_type=' . self::POST_TYPE;
		$article_cap = $this->order_capability( 'article' );
		$category_cap = $this->order_capability( 'category' );
		if ( $article_cap ) {
			$label = __( 'Article Order', 'shongshoy-kb' );
			add_submenu_page( $parent, $label, $label, $article_cap, self::ARTICLE_ORDER_PAGE, array( $this, 'render_article_order' ) );
		}
		if ( $category_cap ) {
			$label = __( 'Category Order', 'shongshoy-kb' );
			add_submenu_page( $parent, $label, $label, $category_cap, self::CATEGORY_ORDER_PAGE, array( $this, 'render_category_order' ) );
		}
	}

	public function order_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( self::POST_TYPE . '_page_' . self::ARTICLE_ORDER_PAGE, self::POST_TYPE . '_page_' . self::CATEGORY_ORDER_PAGE ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ss-kb-order', SHONGSHOY_KB_URL . 'assets/css/order.css', array(), SHONGSHOY_KB_VERSION );
		wp_enqueue_script( 'ss-kb-order', SHONGSHOY_KB_URL . 'assets/js/order.js', array(), SHONGSHOY_KB_VERSION, true );
		wp_localize_script( 'ss-kb-order', 'ShongshoyKbOrder', array(
			'url'     => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'ss_kb_save_order' ),
			'saving'  => __( 'Saving order…', 'shongshoy-kb' ),
			'saved'   => __( 'Order saved.', 'shongshoy-kb' ),
			'failed'  => __( 'The order could not be saved. Try again.', 'shongshoy-kb' ),
			'reload'  => __( 'This list changed. Reload it to continue.', 'shongshoy-kb' ),
		) );
	}

	private function order_notice( $message ) {
		set_transient( 'ss_kb_order_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
	}

	public function render_order_notice() {
		$message = get_transient( 'ss_kb_order_notice_' . get_current_user_id() );
		if ( is_string( $message ) && '' !== $message ) {
			delete_transient( 'ss_kb_order_notice_' . get_current_user_id() );
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	private function order_scope( $kind, array $input ) {
		$lang = $input['order_lang'] ?? $this->default_language();
		$languages = function_exists( 'pll_languages_list' ) ? $this->available_languages() : array( '' );
		if ( ! is_string( $lang ) || ( '' !== $lang && ! in_array( $lang, $languages, true ) ) ) {
			return new WP_Error( 'scope', __( 'Choose an available language.', 'shongshoy-kb' ) );
		}
		$lang = $lang ?: $this->default_language();
		$field = 'category' === $kind ? 'parent' : 'category';
		$value = $input[ $field ] ?? '';
		if ( ! ( is_int( $value ) && $value >= 0 ) && ( ! is_string( $value ) || ( '' !== $value && ! ctype_digit( $value ) ) ) ) {
			return new WP_Error( 'scope', __( 'Choose a valid category.', 'shongshoy-kb' ) );
		}
		$id = (int) $value;
		if ( 'category' === $kind && '' === $value ) {
			$root = $this->root_container_term( $lang );
			if ( $root instanceof WP_Term && $this->child_terms( $root->term_id, $lang ) ) {
				$id = (int) $root->term_id;
			}
		}
		if ( $id ) {
			$term = get_term( $id, self::TAXONOMY );
			if ( ! $term instanceof WP_Term || ( $lang && function_exists( 'pll_get_term_language' ) && $lang !== pll_get_term_language( $id, 'slug' ) ) ) {
				return new WP_Error( 'scope', __( 'Choose a category in the selected language.', 'shongshoy-kb' ) );
			}
		}
		return array( 'order_lang' => $lang, $field => $id );
	}

	private function category_order_items( array $scope ) {
		$terms = get_terms( array(
			'taxonomy' => self::TAXONOMY, 'parent' => $scope['parent'], 'hide_empty' => false,
			'lang' => $scope['order_lang'], 'number' => self::TERM_ORDER_LIMIT + 2,
		) );
		if ( is_wp_error( $terms ) ) { return $terms; }
		$terms = $this->terms_for_language( $terms, $scope['order_lang'] );
		$terms = array_values( array_filter( $terms, function ( $term ) use ( $scope ) {
			return (int) $term->parent === $scope['parent'] && ! $this->is_root_container_term( $term );
		} ) );
		return $this->sort_terms( $terms );
	}

	private function order_rows( $kind, array $scope ) {
		$categories = 'category' === $kind;
		$limit = $categories ? self::TERM_ORDER_LIMIT : self::ARTICLE_ORDER_LIMIT;
		$items = $categories ? $this->category_order_items( $scope ) : ( $scope['category']
			? $this->posts_for_term( $scope['category'], $limit + 1, false, $scope['order_lang'], $limit + 1, true ) : array() );
		if ( is_wp_error( $items ) ) { return $items; }
		if ( count( $items ) > $limit ) {
			return new WP_Error( 'limit', __( 'This group is too large to reorder in one list.', 'shongshoy-kb' ) );
		}
		$rows = array();
		foreach ( $items as $item ) {
			$id = (int) ( $categories ? $item->term_id : $item->ID );
			$rows[ $id ] = array(
				'id'     => $id,
				'name'   => $categories ? $item->name : ( $item->post_title ?: __( '(Untitled)', 'shongshoy-kb' ) ),
				'serial' => (string) ( $categories ? get_term_meta( $id, 'basepress_position', true ) : get_post_meta( $id, 'kb_serial', true ) ),
			);
		}
		return $rows;
	}

	private function order_snapshot( $kind, array $scope, array $rows ) {
		return wp_hash( wp_json_encode( array( $kind, $scope, wp_list_pluck( $rows, 'serial', 'id' ) ) ) );
	}

	public function render_article_order() {
		$this->render_order_page( 'article' );
	}

	public function render_category_order() {
		$this->render_order_page( 'category' );
	}

	private function render_order_page( $kind ) {
		$cap = $this->order_capability( $kind );
		if ( ! $cap || ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Permission denied.', 'shongshoy-kb' ), '', array( 'response' => 403 ) );
		}
		$categories = 'category' === $kind;
		$title = $categories ? __( 'Category Order', 'shongshoy-kb' ) : __( 'Article Order', 'shongshoy-kb' );
		$scope = $this->order_scope( $kind, wp_unslash( $_GET ) );
		$selection = is_wp_error( $scope ) ? $this->order_scope( $kind, array() ) : $scope;
		echo '<div class="wrap ss-kb-order-wrap"><h1>' . esc_html( $title ) . '</h1>';
		echo '<p class="ss-kb-order-help">' . esc_html( $categories
			? __( 'Drag categories within the selected language and parent. Changes save automatically.', 'shongshoy-kb' )
			: __( 'Drag published articles in the selected category. Serial numbers update and save automatically. An article assigned to several categories uses the same serial in all of them.', 'shongshoy-kb' ) ) . '</p>';
		if ( ! is_wp_error( $selection ) ) { $this->render_order_filter( $categories, $selection ); }
		if ( is_wp_error( $scope ) ) {
			echo '<p class="notice notice-error">' . esc_html( $scope->get_error_message() ) . '</p></div>';
			return;
		}
		$rows = $this->order_rows( $kind, $scope );
		if ( is_wp_error( $rows ) || ! $rows ) {
			$message = is_wp_error( $rows ) ? $rows->get_error_message() : ( $categories
				? __( 'No categories in this group.', 'shongshoy-kb' )
				: ( $scope['category'] ? __( 'This category has no directly assigned published articles.', 'shongshoy-kb' ) : __( 'Choose a category to see its published articles.', 'shongshoy-kb' ) ) );
			echo '<p>' . esc_html( $message ) . '</p></div>';
			return;
		}
		$editable = true;
		foreach ( array_keys( $rows ) as $id ) {
			$editable = $editable && current_user_can( $categories ? 'edit_term' : 'edit_post', $id );
		}
		if ( ! $editable ) {
			echo '<p class="notice notice-warning">' . esc_html__( 'Reordering requires permission to edit every item in this list.', 'shongshoy-kb' ) . '</p>';
		}
		$this->render_order_rows( $kind, $scope, $rows, $editable && count( $rows ) > 1 );
		echo '</div>';
	}

	private function render_order_filter( $categories, array $scope ) {
		$field = $categories ? 'parent' : 'category';
		echo '<form method="get" class="ss-kb-order-filter"><input type="hidden" name="post_type" value="' . esc_attr( self::POST_TYPE ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( $categories ? self::CATEGORY_ORDER_PAGE : self::ARTICLE_ORDER_PAGE ) . '">';
		if ( function_exists( 'pll_languages_list' ) ) {
			echo '<label>' . esc_html__( 'Language', 'shongshoy-kb' ) . '<select name="order_lang">';
			foreach ( $this->available_languages() as $lang ) {
				echo '<option value="' . esc_attr( $lang ) . '"' . selected( $scope['order_lang'], $lang, false ) . '>' . esc_html( strtoupper( $lang ) ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<label>' . esc_html( $categories ? __( 'Parent category', 'shongshoy-kb' ) : __( 'Category', 'shongshoy-kb' ) ) . '<select name="' . esc_attr( $field ) . '">';
		echo '<option value="">' . esc_html( $categories ? __( 'Public archive categories', 'shongshoy-kb' ) : __( 'Choose a category', 'shongshoy-kb' ) ) . '</option>';
		if ( $categories ) {
			echo '<option value="0"' . selected( $scope[ $field ], 0, false ) . '>' . esc_html__( 'Top level', 'shongshoy-kb' ) . '</option>';
		}
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false, 'lang' => $scope['order_lang'] ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $this->terms_for_language( $terms, $scope['order_lang'] ) as $term ) {
				printf( '<option value="%d"%s>%s</option>', (int) $term->term_id, selected( $scope[ $field ], $term->term_id, false ), esc_html( $term->name . ' · ' . $term->slug ) );
			}
		}
		echo '</select></label><button class="button" type="submit">' . esc_html__( 'Show order', 'shongshoy-kb' ) . '</button></form>';
	}

	private function render_order_rows( $kind, array $scope, array $rows, $editable ) {
		$categories = 'category' === $kind;
		$data = array( 'kind' => $kind, 'scope' => $scope, 'snapshot' => $this->order_snapshot( $kind, $scope, $rows ), 'step' => $categories ? 10 : 1 );
		echo '<section class="ss-kb-order-panel" data-kb-order="' . esc_attr( wp_json_encode( $data ) ) . '">';
		if ( $editable ) {
			echo '<div class="ss-kb-order-feedback"><p role="status" aria-live="polite" data-order-status></p>';
			echo '<button type="button" class="button" data-order-retry hidden>' . esc_html__( 'Retry save', 'shongshoy-kb' ) . '</button>';
			echo '<button type="button" class="button" data-order-reload hidden>' . esc_html__( 'Reload list', 'shongshoy-kb' ) . '</button></div>';
			echo '<noscript><p>' . esc_html__( 'Enable JavaScript to reorder this list. You can also edit serial numbers on individual items.', 'shongshoy-kb' ) . '</p></noscript>';
		}
		echo '<ol class="ss-kb-sort-list" role="list"' . ( $editable ? ' data-order-editable' : '' ) . '>';
		foreach ( $rows as $row ) {
			printf( '<li class="ss-kb-sort-row" data-order-id="%d">', $row['id'] );
			if ( $editable ) { $this->order_button( 'drag', 'menu', __( 'Drag or use the up and down arrow keys', 'shongshoy-kb' ), $row['name'] ); }
			echo '<span class="ss-kb-sort-serial" data-order-serial title="' . esc_attr__( 'Serial number', 'shongshoy-kb' ) . '">' . esc_html( $row['serial'] === '' ? '—' : $row['serial'] ) . '</span>';
			echo '<span class="ss-kb-sort-title">' . esc_html( $row['name'] ) . '</span>';
			echo '<span class="ss-kb-sort-actions">';
			if ( $editable ) {
				$this->order_button( 'up', 'arrow-up-alt2', __( 'Move up', 'shongshoy-kb' ), $row['name'] );
				$this->order_button( 'down', 'arrow-down-alt2', __( 'Move down', 'shongshoy-kb' ), $row['name'] );
			}
			$link = $categories ? get_edit_term_link( $row['id'], self::TAXONOMY ) : get_edit_post_link( $row['id'] );
			if ( $link ) { echo '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit', 'shongshoy-kb' ) . '</a>'; }
			echo '</span></li>';
		}
		echo '</ol></section>';
	}

	private function order_button( $action, $icon, $label, $name ) {
		printf(
			'<button type="button" class="button ss-kb-sort-%1$s" data-order-move="%1$s" title="%2$s" aria-label="%3$s"><span class="dashicons dashicons-%4$s" aria-hidden="true"></span></button>',
			esc_attr( $action ), esc_attr( $label ), esc_attr( $label . ' — ' . $name ), esc_attr( $icon )
		);
	}

	private function with_order_lock( callable $callback ) {
		global $wpdb;
		$lock = 'ss_kb_order_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 36 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,2)', $lock ) ) ) {
			return new WP_Error( 'busy', __( 'The order is busy. Try saving again.', 'shongshoy-kb' ) );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private function write_order( $kind, array $scope, array $ids ) {
		global $wpdb;
		$categories = 'category' === $kind;
		$meta_type = $categories ? 'term' : 'post';
		$meta_key = $categories ? 'basepress_position' : 'kb_serial';
		$step = $categories ? 10 : 1;
		$mark_manual = ! $categories;
		$tables = $categories ? array( $wpdb->termmeta ) : array( $wpdb->postmeta );
		if ( $mark_manual ) { $tables[] = $wpdb->termmeta; }
		$placeholders = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
		$engine_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($placeholders) AND ENGINE='InnoDB'",
			$tables
		) );
		if ( (int) $engine_count !== count( $tables ) ) {
			return new WP_Error( 'storage', __( 'The database must support transactions for bulk reordering.', 'shongshoy-kb' ) );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'write', __( 'The order could not be saved. Try again.', 'shongshoy-kb' ) );
		}
		$committed = false;
		try {
			foreach ( $ids as $index => $id ) {
				$serial = (string) ( ( $index + 1 ) * $step );
				if ( $serial === (string) get_metadata( $meta_type, $id, $meta_key, true ) ) { continue; }
				if ( ! update_metadata( $meta_type, $id, $meta_key, $serial ) || $serial !== (string) get_metadata( $meta_type, $id, $meta_key, true ) ) {
					return new WP_Error( 'write', __( 'The order could not be saved. Try again.', 'shongshoy-kb' ) );
				}
			}
			if ( $mark_manual && '1' !== (string) get_term_meta( $scope['category'], self::MANUAL_ORDER_META, true ) ) {
				update_term_meta( $scope['category'], self::MANUAL_ORDER_META, 1 );
				if ( '1' !== (string) get_term_meta( $scope['category'], self::MANUAL_ORDER_META, true ) ) {
					return new WP_Error( 'write', __( 'The article order could not be saved. Try again.', 'shongshoy-kb' ) );
				}
			}
			$committed = false !== $wpdb->query( 'COMMIT' );
		} catch ( Throwable $error ) {
			return new WP_Error( 'write', __( 'The order could not be saved. Try again.', 'shongshoy-kb' ) );
		} finally {
			if ( ! $committed ) { $wpdb->query( 'ROLLBACK' ); }
			foreach ( $ids as $id ) { wp_cache_delete( $id, $meta_type . '_meta' ); }
			if ( $mark_manual ) { wp_cache_delete( $scope['category'], 'term_meta' ); }
		}
		return $committed ? true : new WP_Error( 'write', __( 'The order could not be saved. Try again.', 'shongshoy-kb' ) );
	}

	private function save_order( $kind, array $input ) {
		$cap = $this->order_capability( $kind );
		if ( ! $cap || ! current_user_can( $cap ) ) { return new WP_Error( 'permission', __( 'Permission denied.', 'shongshoy-kb' ) ); }
		$scope = $this->order_scope( $kind, $input );
		if ( is_wp_error( $scope ) ) { return $scope; }
		$ids = isset( $input['ordered_ids'] ) && is_string( $input['ordered_ids'] ) && strlen( $input['ordered_ids'] ) <= 50000
			? json_decode( $input['ordered_ids'] ) : null;
		$snapshot = $input['snapshot'] ?? '';
		if ( ! is_array( $ids ) || ! $ids || ! is_string( $snapshot ) || strlen( $snapshot ) > 128 ) {
			return new WP_Error( 'invalid', __( 'Invalid order. Reload the list and try again.', 'shongshoy-kb' ) );
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) { return new WP_Error( 'invalid', __( 'Invalid order.', 'shongshoy-kb' ) ); }
		}
		if ( count( $ids ) > self::ARTICLE_ORDER_LIMIT || count( $ids ) !== count( array_unique( $ids ) ) ) {
			return new WP_Error( 'invalid', __( 'Invalid order.', 'shongshoy-kb' ) );
		}
		return $this->with_order_lock( function () use ( $kind, $scope, $ids, $snapshot ) {
			$rows = $this->order_rows( $kind, $scope );
			if ( is_wp_error( $rows ) ) { return $rows; }
			if ( count( $rows ) !== count( $ids ) || array_diff( $ids, array_keys( $rows ) ) ) {
				return new WP_Error( 'stale', __( 'This list changed. Reload it to continue.', 'shongshoy-kb' ) );
			}
			$categories = 'category' === $kind;
			foreach ( $ids as $id ) {
				if ( ! current_user_can( $categories ? 'edit_term' : 'edit_post', $id ) ) {
					return new WP_Error( 'permission', __( 'Reordering requires permission to edit every item.', 'shongshoy-kb' ) );
				}
			}
			$current_snapshot = $this->order_snapshot( $kind, $scope, $rows );
			if ( $ids !== array_keys( $rows ) ) {
				if ( ! hash_equals( $current_snapshot, $snapshot ) ) {
					return new WP_Error( 'stale', __( 'This list changed. Reload it to continue.', 'shongshoy-kb' ) );
				}
				$result = $this->write_order( $kind, $scope, $ids );
				if ( is_wp_error( $result ) ) { return $result; }
				$step = $categories ? 10 : 1;
				$ordered = array();
				foreach ( $ids as $index => $id ) {
					$rows[ $id ]['serial'] = (string) ( ( $index + 1 ) * $step );
					$ordered[ $id ] = $rows[ $id ];
				}
				$rows = $ordered;
				$current_snapshot = $this->order_snapshot( $kind, $scope, $rows );
				do_action( $categories ? 'ss_kb_category_order_saved' : 'ss_kb_article_order_saved', $ids, $scope );
			}
			return array( 'snapshot' => $current_snapshot, 'serials' => wp_list_pluck( $rows, 'serial', 'id' ) );
		} );
	}

	public function ajax_save_order() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( null, 405 ); }
		if ( ! check_ajax_referer( 'ss_kb_save_order', 'nonce', false ) ) { wp_send_json_error( array( 'code' => 'nonce' ), 403 ); }
		$input = wp_unslash( $_POST );
		$kind = $input['kind'] ?? '';
		if ( ! in_array( $kind, array( 'article', 'category' ), true ) ) { wp_send_json_error( array( 'code' => 'invalid' ), 400 ); }
		$result = $this->save_order( $kind, $input );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$status = array( 'permission' => 403, 'stale' => 409, 'busy' => 503, 'write' => 500, 'storage' => 503 )[ $code ] ?? 400;
			wp_send_json_error( array( 'code' => $code, 'message' => $result->get_error_message() ), $status );
		}
		wp_send_json_success( $result );
	}
}
