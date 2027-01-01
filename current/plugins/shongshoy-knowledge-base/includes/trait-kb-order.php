<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbOrder {
	private $owns_views_column = false;

	public function boot_order_hooks() {
		add_action( 'add_meta_boxes', array( $this, 'add_serial_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_serial_meta' ), 10, 2 );
		add_filter( 'pll_copy_post_metas', array( $this, 'article_translation_metas' ), 100, 3 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'add_serial_column' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_serial_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( $this, 'sortable_serial_column' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_category_filter' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'order_admin_posts' ), 20 );
		add_filter( 'posts_clauses', array( $this, 'order_admin_posts_by_views' ), 20, 2 );
		add_filter( 'posts_clauses', array( $this, 'order_admin_posts_by_serial' ), 20, 2 );
	}

	public function add_serial_meta_box() {
		add_meta_box( 'ss-kb-serial', __( 'KB Serial', 'shongshoy-kb' ), array( $this, 'render_serial_meta_box' ), self::POST_TYPE, 'side', 'high' );
	}

	public function render_serial_meta_box( $post ) {
		wp_nonce_field( 'ss_kb_serial_save', 'ss_kb_serial_nonce' );
		$value = get_post_meta( $post->ID, 'kb_serial', true );
		echo '<p><label for="ss-kb-serial-field">' . esc_html__( 'Lower numbers appear first.', 'shongshoy-kb' ) . '</label></p>';
		echo '<input type="hidden" name="kb_serial_original" value="' . esc_attr( $value ) . '">';
		echo '<input type="number" min="0" step="1" id="ss-kb-serial-field" name="kb_serial" value="' . esc_attr( $value ) . '" style="width:100%">';
	}

	public function save_serial_meta( $post_id, $post ) {
		if ( ! is_string( $_POST['ss_kb_serial_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ss_kb_serial_nonce'] ) ), 'ss_kb_serial_save' ) ) { return; }
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( ! is_string( $_POST['kb_serial'] ?? null ) || ! is_string( $_POST['kb_serial_original'] ?? null ) ) { return; }
		$value = trim( wp_unslash( $_POST['kb_serial'] ) );
		if ( '' !== $value && ! ctype_digit( $value ) ) { return; }
		$this->save_manual_serial( 'post', $post_id, 'kb_serial', wp_unslash( $_POST['kb_serial_original'] ), '' === $value ? '' : (string) absint( $value ) );
	}

	private function save_manual_serial( $type, $id, $key, $original, $value ) {
		if ( $original === $value ) { return; }
		$result = $this->with_order_lock( static function () use ( $type, $id, $key, $original, $value ) {
			wp_cache_delete( $id, $type . '_meta' );
			$current = (string) get_metadata( $type, $id, $key, true );
			if ( $current === $value ) { return true; }
			if ( $current !== $original ) {
				return new WP_Error( 'stale', __( 'The serial changed while you were editing. Reopen the item before changing its serial.', 'shongshoy-kb' ) );
			}
			$saved = '' === $value ? delete_metadata( $type, $id, $key ) : update_metadata( $type, $id, $key, $value );
			return $saved ? true : new WP_Error( 'write', __( 'The serial could not be saved. Try again.', 'shongshoy-kb' ) );
		} );
		if ( is_wp_error( $result ) ) { $this->order_notice( $result->get_error_message() ); }
	}

	public function article_translation_metas( $metas, $sync = false, $from = 0 ) {
		if ( $sync && is_array( $metas ) && self::POST_TYPE === get_post_type( $from ) ) {
			return array_values( array_diff( $metas, array( 'kb_serial' ) ) );
		}
		return $metas;
	}

	public function add_serial_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) { $out['kb_serial'] = __( 'Serial', 'shongshoy-kb' ); }
		}
		if ( ! isset( $out['post_views'] ) ) {
			$out['post_views']       = __( 'Total Views', 'shongshoy-kb' );
			$this->owns_views_column = true;
		}
		return $out;
	}

	public function render_serial_column( $column, $post_id ) {
		if ( 'kb_serial' === $column ) { echo esc_html( get_post_meta( $post_id, 'kb_serial', true ) ); }
		if ( 'post_views' === $column && $this->owns_views_column ) {
			$count = absint( get_post_meta( $post_id, $this->view_meta_key(), true ) );
			printf(
				/* translators: %s: number of article views. */
				esc_html( _n( '%s View', '%s Views', $count, 'shongshoy-kb' ) ),
				esc_html( number_format_i18n( $count ) )
			);
		}
	}

	public function sortable_serial_column( $columns ) {
		$columns['kb_serial']  = 'kb_serial';
		$columns['post_views'] = 'post_views';
		return $columns;
	}

	public function order_admin_posts( $query ) {
		if ( ! $this->is_kb_admin_query( $query ) ) { return; }

		$category_id = $this->selected_admin_category_id();
		if ( $category_id ) {
			$category_clause = array(
				'taxonomy' => self::TAXONOMY,
				'field'    => 'term_id',
				'terms'    => array( $category_id ),
			);
			$existing_tax_query = $query->get( 'tax_query' );
			if ( empty( $existing_tax_query ) ) {
				$query->set( 'tax_query', array( $category_clause ) );
			} else {
				$query->set(
					'tax_query',
					array(
						'relation' => 'AND',
						$existing_tax_query,
						$category_clause,
					)
				);
			}
		}
	}

	public function render_category_filter( $post_type, $which = 'top' ) {
		if ( self::POST_TYPE !== $post_type || 'top' !== $which ) { return; }

		wp_dropdown_categories(
			array(
				'show_option_all' => __( 'All Knowledge Base Categories', 'shongshoy-kb' ),
				'taxonomy'        => self::TAXONOMY,
				'name'            => 'ss_kb_category',
				'orderby'         => 'name',
				'selected'        => $this->selected_admin_category_id(),
				'hierarchical'    => true,
				'hide_empty'      => false,
				'value_field'     => 'term_id',
			)
		);
	}

	public function order_admin_posts_by_views( $clauses, $query ) {
		if ( ! $this->is_kb_admin_query( $query ) || 'post_views' !== $query->get( 'orderby' ) ) {
			return $clauses;
		}

		global $wpdb;

		$alias = 'ss_kb_views_meta';
		if ( false === strpos( $clauses['join'], " {$alias} " ) ) {
			$clauses['join'] .= $wpdb->prepare(
				" LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ({$wpdb->posts}.ID = {$alias}.post_id AND {$alias}.meta_key = %s)",
				$this->view_meta_key()
			);
		}

		$direction          = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$clauses['orderby'] = "CAST(COALESCE(NULLIF({$alias}.meta_value, ''), '0') AS UNSIGNED) {$direction}, {$wpdb->posts}.ID {$direction}";

		return $clauses;
	}

	public function order_admin_posts_by_serial( $clauses, $query ) {
		if ( ! $this->is_kb_admin_query( $query ) || 'kb_serial' !== $query->get( 'orderby' ) ) { return $clauses; }
		global $wpdb;
		$alias = 'ss_kb_serial_meta';
		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} {$alias} ON {$alias}.meta_id = (
				SELECT MIN(candidate.meta_id) FROM {$wpdb->postmeta} candidate WHERE candidate.post_id = {$wpdb->posts}.ID AND candidate.meta_key = %s
			)",
			'kb_serial'
		);
		$direction = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
		$value = "NULLIF({$alias}.meta_value, '')";
		$clauses['orderby'] = "($value IS NULL) ASC, CAST($value AS SIGNED) {$direction}, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";
		return $clauses;
	}

	private function selected_admin_category_id() {
		if ( ! isset( $_GET['ss_kb_category'] ) ) {
			return 0;
		}
		return absint( wp_unslash( $_GET['ss_kb_category'] ) );
	}

	private function is_kb_admin_query( $query ) {
		return is_admin()
			&& is_object( $query )
			&& method_exists( $query, 'is_main_query' )
			&& $query->is_main_query()
			&& self::POST_TYPE === $query->get( 'post_type' );
	}

	private function view_meta_key() {
		return sanitize_key( apply_filters( 'shongshoy_kb_view_meta_key', 'total_number_of_views' ) );
	}

	private function sort_kb_posts( array $posts ) {
		$serials = array();
		foreach ( $posts as $post ) {
			$serial = get_post_meta( $post->ID, 'kb_serial', true );
			$serials[ $post->ID ] = '' === (string) $serial ? PHP_INT_MAX : (int) $serial;
		}
		usort( $posts, static function ( $a, $b ) use ( $serials ) {
			return ( $serials[ $a->ID ] <=> $serials[ $b->ID ] )
				?: strnatcasecmp( $a->post_title, $b->post_title )
				?: ( $a->menu_order <=> $b->menu_order )
				?: ( $a->ID <=> $b->ID );
		} );
		return $posts;
	}
}
