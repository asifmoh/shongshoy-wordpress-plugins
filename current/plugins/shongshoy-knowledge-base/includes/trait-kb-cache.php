<?php
defined( 'ABSPATH' ) || exit;

trait ShongshoyKbCache {
	private $cache_revision = null;
	private $cache_values = array();
	private $cache_changes = 0;

	private function boot_cache_hooks() {
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'invalidate_kb_cache' ) );
		add_action( 'deleted_post', array( $this, 'invalidate_deleted_article' ), 10, 2 );
		add_action( 'post_updated', array( $this, 'invalidate_article_type_change' ), 10, 3 );
		add_action( 'clean_term_cache', array( $this, 'invalidate_kb_terms' ), 10, 2 );
		add_action( 'set_object_terms', array( $this, 'invalidate_kb_relationships' ), 10, 4 );
		add_action( 'deleted_term_relationships', array( $this, 'invalidate_removed_relationships' ), 10, 3 );
		foreach ( array( self::OPTION, 'polylang', 'shongshoy_core_jetpack_sitemap_v1' ) as $option ) {
			foreach ( array( 'add', 'update', 'delete' ) as $action ) {
				add_action( $action . '_option_' . $option, array( $this, 'invalidate_kb_cache' ) );
			}
		}
		foreach ( array( 'added', 'updated', 'deleted' ) as $action ) {
			add_action( $action . '_post_meta', array( $this, 'invalidate_kb_post_meta' ), 10, 3 );
			add_action( $action . '_term_meta', array( $this, 'invalidate_kb_term_meta' ), 10, 3 );
		}
	}

	public function invalidate_kb_cache() {
		$this->cache_values = array();
		$this->article_urls = array();
		$this->term_urls = array();
		$this->category_icons = null;
		$this->primed_tree = array();
		if ( 1 === ++$this->cache_changes ) {
			$this->advance_kb_cache_revision();
			add_action( 'shutdown', array( $this, 'finish_kb_cache_invalidation' ), PHP_INT_MAX );
		}
	}

	public function finish_kb_cache_invalidation() {
		if ( $this->cache_changes > 1 ) {
			$this->advance_kb_cache_revision();
		}
	}

	private function advance_kb_cache_revision() {
		$this->cache_revision = wp_generate_uuid4();
		update_option( 'ss_kb_cache_revision', $this->cache_revision, false );
	}

	public function invalidate_deleted_article( $post_id, $post ) {
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			$this->invalidate_kb_cache();
		}
	}

	public function invalidate_article_type_change( $post_id, $after, $before ) {
		if ( self::POST_TYPE === $before->post_type && self::POST_TYPE !== $after->post_type ) {
			$this->invalidate_kb_cache();
		}
	}

	public function invalidate_removed_relationships( $object_id, $term_taxonomy_ids, $taxonomy ) {
		$this->invalidate_kb_relationships( $object_id, array(), $term_taxonomy_ids, $taxonomy );
	}

	public function invalidate_kb_terms( $ids, $taxonomy ) {
		if ( in_array( $taxonomy, array( self::TAXONOMY, 'language', 'term_language', 'term_translations' ), true ) ) {
			$this->invalidate_kb_cache();
		}
	}

	public function invalidate_kb_relationships( $object_id, $terms, $term_taxonomy_ids, $taxonomy ) {
		if ( self::TAXONOMY === $taxonomy
			|| ( in_array( $taxonomy, array( 'language', 'post_translations' ), true ) && self::POST_TYPE === get_post_type( $object_id ) )
			|| ( in_array( $taxonomy, array( 'term_language', 'term_translations' ), true ) && get_term( $object_id, self::TAXONOMY ) instanceof WP_Term ) ) {
			$this->invalidate_kb_cache();
		}
	}

	public function invalidate_kb_post_meta( $meta_id, $post_id, $key ) {
		if ( in_array( $key, array( 'kb_serial', 'jetpack_seo_noindex' ), true ) && self::POST_TYPE === get_post_type( $post_id ) ) {
			$this->invalidate_kb_cache();
		}
	}

	public function invalidate_kb_term_meta( $meta_id, $term_id, $key ) {
		if ( in_array( $key, array( self::MANUAL_ORDER_META, 'basepress_position' ), true ) && get_term( $term_id, self::TAXONOMY ) instanceof WP_Term ) {
			$this->invalidate_kb_cache();
		}
	}

	private function cached_kb_data( $name, array $context, callable $build ) {
		$key = 'ss_kb_' . $name . '_' . md5( wp_json_encode( $context ) );
		if ( array_key_exists( $key, $this->cache_values ) ) {
			return $this->cache_values[ $key ];
		}
		// During an edit, keep partially written relationships out of shared cache.
		if ( $this->cache_changes ) {
			return $this->cache_values[ $key ] = $build();
		}
		$revision = SHONGSHOY_KB_VERSION . ':' . ( $this->cache_revision ?? ( $this->cache_revision = get_option( 'ss_kb_cache_revision', '' ) ) );
		$data = get_transient( $key );
		if ( is_array( $data ) && ( $data['revision'] ?? '' ) === $revision ) {
			return $this->cache_values[ $key ] = $data['value'];
		}
		$value = $build();
		set_transient( $key, array( 'revision' => $revision, 'value' => $value ), 10 * MINUTE_IN_SECONDS );
		return $this->cache_values[ $key ] = $value;
	}
}
