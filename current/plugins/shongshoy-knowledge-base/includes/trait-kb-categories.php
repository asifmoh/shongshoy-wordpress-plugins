<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait ShongshoyKbCategories {
	public function boot_category_hooks() {
		add_action( self::TAXONOMY . '_add_form_fields', array( $this, 'category_add_fields' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( $this, 'category_edit_fields' ) );
		add_action( 'created_' . self::TAXONOMY, array( $this, 'save_category_fields' ) );
		add_action( 'edited_' . self::TAXONOMY, array( $this, 'save_category_fields' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'category_admin_assets' ) );
		add_action( 'admin_post_ss_kb_category_order', array( $this, 'handle_category_order' ) );
		add_filter( 'manage_edit-' . self::TAXONOMY . '_columns', array( $this, 'category_columns' ) );
		add_filter( 'manage_' . self::TAXONOMY . '_custom_column', array( $this, 'category_column' ), 10, 3 );
		add_filter( 'pll_copy_term_metas', array( $this, 'category_translation_metas' ), 100, 2 );
	}

	private function category_meta_fields() {
		return array(
			'seo_title'       => __( 'KB SEO title', 'shongshoy-kb' ),
			'seo_description' => __( 'KB meta description', 'shongshoy-kb' ),
			'social_image'    => __( 'KB social image URL', 'shongshoy-kb' ),
			'intro'           => __( 'Category introduction', 'shongshoy-kb' ),
		);
	}

	public function category_add_fields() {
		$this->category_fields();
	}

	public function category_edit_fields( $term ) {
		$this->category_fields( $term );
	}

	private function category_fields( $term = null ) {
		$editing = $term instanceof WP_Term;
		$term_id = $editing ? $term->term_id : 0;
		$fields  = array_merge( array( 'position' => __( 'Display order', 'shongshoy-kb' ) ), $this->category_meta_fields() );
		foreach ( $fields as $key => $label ) {
			$value = $term_id ? get_term_meta( $term_id, 'position' === $key ? 'basepress_position' : '_ss_kb_' . $key, true ) : '';
			$value = is_scalar( $value ) ? (string) $value : '';
			$id = 'ss-kb-category-' . $key;
			echo $editing ? '<tr class="form-field ss-kb-category-field"><th scope="row">' : '<div class="form-field ss-kb-category-field">';
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			if ( $editing ) { echo '</th><td>'; }
			if ( 'position' === $key ) {
				wp_nonce_field( 'ss_kb_category_fields', 'ss_kb_category_nonce' );
				echo '<input type="hidden" name="ss_kb_category[position_original]" value="' . esc_attr( $value ) . '">';
				echo '<input type="number" min="0" max="1000000" step="1" name="ss_kb_category[position]" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '">';
			} elseif ( in_array( $key, array( 'seo_description', 'intro' ), true ) ) {
				echo '<textarea rows="' . ( 'intro' === $key ? '7' : '3' ) . '" class="large-text" name="ss_kb_category[' . esc_attr( $key ) . ']" id="' . esc_attr( $id ) . '"' . ( 'seo_description' === $key ? ' maxlength="500"' : '' ) . '>' . esc_textarea( $value ) . '</textarea>';
			} else {
				echo '<input type="' . ( 'social_image' === $key ? 'url' : 'text' ) . '" class="large-text" name="ss_kb_category[' . esc_attr( $key ) . ']" id="' . esc_attr( $id ) . '" value="' . esc_attr( $value ) . '"' . ( 'seo_title' === $key ? ' maxlength="200"' : '' ) . '>';
				if ( 'social_image' === $key ) {
					echo ' <button type="button" class="button ss-kb-select-image" title="' . esc_attr__( 'Choose social image', 'shongshoy-kb' ) . '"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Choose social image', 'shongshoy-kb' ) . '</span></button>';
				}
			}
			echo $editing ? '</td></tr>' : '</div>';
		}
	}

	public function save_category_fields( $term_id ) {
		if ( ! isset( $_POST['ss_kb_category_nonce'] ) || ! is_string( $_POST['ss_kb_category_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ss_kb_category_nonce'] ) ), 'ss_kb_category_fields' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$term = get_term( $term_id, self::TAXONOMY );
		$input = isset( $_POST['ss_kb_category'] ) && is_array( $_POST['ss_kb_category'] ) ? wp_unslash( $_POST['ss_kb_category'] ) : array();
		if ( ! $term instanceof WP_Term ) { return; }
		foreach ( array_merge( array( 'position' ), array_keys( $this->category_meta_fields() ) ) as $key ) {
			if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { continue; }
			$value = trim( $input[ $key ] );
			$meta_key = 'position' === $key ? 'basepress_position' : '_ss_kb_' . $key;
			if ( 'position' === $key ) {
				if ( '' !== $value && ( ! ctype_digit( $value ) || (float) $value > 1000000 ) ) { continue; }
				if ( ! isset( $input['position_original'] ) || ! is_string( $input['position_original'] ) ) { continue; }
				$this->save_manual_serial( 'term', $term_id, $meta_key, $input['position_original'], '' === $value ? '' : (string) (int) $value );
				continue;
			} elseif ( 'social_image' === $key ) {
				$value = esc_url_raw( $value, array( 'http', 'https' ) );
				if ( ! wp_parse_url( $value, PHP_URL_HOST ) || ! in_array( wp_parse_url( $value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) { $value = ''; }
			} elseif ( 'intro' === $key ) {
				$value = wp_kses_post( $value );
			} else {
				$value = wp_html_excerpt( sanitize_text_field( $value ), 'seo_title' === $key ? 200 : 500, '' );
			}
			if ( '' === $value ) {
				delete_term_meta( $term_id, $meta_key );
			} else {
				update_term_meta( $term_id, $meta_key, $value );
			}
		}
	}

	public function category_translation_metas( $metas, $sync = false ) {
		$excluded = array_map( static function ( $key ) { return '_ss_kb_' . $key; }, array_keys( $this->category_meta_fields() ) );
		$excluded[] = self::MANUAL_ORDER_META;
		if ( $sync ) { $excluded[] = 'basepress_position'; }
		return is_array( $metas ) ? array_values( array_diff( $metas, $excluded ) ) : $metas;
	}

	public function category_columns( $columns ) {
		$columns['ss_kb_position'] = __( 'Order', 'shongshoy-kb' );
		return $columns;
	}

	public function category_column( $content, $column, $term_id ) {
		if ( 'ss_kb_position' === $column ) {
			$value = get_term_meta( $term_id, 'basepress_position', true );
			return esc_html( is_scalar( $value ) && '' !== (string) $value ? $value : '-' );
		}
		return $content;
	}

	public function category_admin_assets() {
		$screen = get_current_screen();
		if ( ! $screen || self::TAXONOMY !== $screen->taxonomy ) { return; }
		wp_enqueue_style( 'ss-kb-categories', SHONGSHOY_KB_URL . 'assets/css/categories.css', array(), SHONGSHOY_KB_VERSION );
		wp_enqueue_script( 'ss-kb-categories', SHONGSHOY_KB_URL . 'assets/js/categories.js', array(), SHONGSHOY_KB_VERSION, true );
		wp_enqueue_media();
	}

	public function save_category_order( array $input ) {
		$result = $this->save_order( 'category', $input );
		return is_wp_error( $result ) ? $result : true;
	}

	public function handle_category_order() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( esc_html__( 'POST required.', 'shongshoy-kb' ), '', array( 'response' => 405 ) ); }
		check_admin_referer( 'ss_kb_category_order' );
		$input = wp_unslash( $_POST );
		$result = $this->save_category_order( $input );
		$this->order_notice( is_wp_error( $result ) ? $result->get_error_message() : __( 'Order saved.', 'shongshoy-kb' ) );
		$scope = $this->order_scope( 'category', $input );
		$url = add_query_arg( array_merge( array( 'post_type' => self::POST_TYPE, 'page' => self::CATEGORY_ORDER_PAGE ), is_wp_error( $scope ) ? array() : $scope ), admin_url( 'edit.php' ) );
		wp_safe_redirect( $url );
		exit;
	}
}
