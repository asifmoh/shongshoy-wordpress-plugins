<?php
/**
 * Plugin Name: Shongshoy Taxonomy Permissions
 * Description: Restricts creation of categories and post tags to administrators.
 * Version: 1.0.0
 * Requires at least: 6.1
 * Requires PHP: 7.4
 * Text Domain: shongshoy-taxonomy-permissions
 */

namespace Shongshoy\Taxonomy_Permissions;

defined( 'ABSPATH' ) || exit;

function is_restricted_taxonomy( $taxonomy ) {
	return in_array( $taxonomy, array( 'category', 'post_tag' ), true );
}

function can_create_terms() {
	$user = wp_get_current_user();

	return $user->exists() && (
		in_array( 'administrator', (array) $user->roles, true )
		|| ( is_multisite() && is_super_admin( $user->ID ) )
	);
}

function creation_denied() {
	return new \WP_Error(
		'shongshoy_term_creation_forbidden',
		__( 'Only administrators can create categories or tags.', 'shongshoy-taxonomy-permissions' ),
		array( 'status' => 403 )
	);
}

function restrict_term_insertion( $term, $taxonomy ) {
	if ( is_wp_error( $term ) || ! is_restricted_taxonomy( $taxonomy ) || can_create_terms() ) {
		return $term;
	}

	return creation_denied();
}

add_filter( 'pre_insert_term', __NAMESPACE__ . '\restrict_term_insertion', PHP_INT_MAX, 2 );

function restrict_rest_term_creation( $endpoints ) {
	foreach ( array( '/wp/v2/categories', '/wp/v2/tags' ) as $route ) {
		foreach ( $endpoints[ $route ] ?? array() as $key => $handler ) {
			if ( \WP_REST_Server::CREATABLE !== ( $handler['methods'] ?? null ) || empty( $handler['permission_callback'] ) ) {
				continue;
			}

			$permission = $handler['permission_callback'];
			$endpoints[ $route ][ $key ]['permission_callback'] = static function ( $request ) use ( $permission ) {
				return can_create_terms() ? $permission( $request ) : creation_denied();
			};
		}
	}

	return $endpoints;
}

add_filter( 'rest_endpoints', __NAMESPACE__ . '\restrict_rest_term_creation', 20 );

function hide_classic_creation_controls() {
	if ( can_create_terms() ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}

	if ( 'edit-tags' === $screen->base && is_restricted_taxonomy( $screen->taxonomy ) ) {
		echo '<style>#col-left{display:none}#col-right{float:none;width:100%}</style>';
	} elseif ( 'post' === $screen->base ) {
		echo '<style>#category-adder{display:none}</style>';
	}
}

add_action( 'admin_head', __NAMESPACE__ . '\hide_classic_creation_controls' );
