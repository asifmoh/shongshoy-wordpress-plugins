<?php
/**
 * Widget areas and lightweight widgets.
 *
 * @package ShongshoyKB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'widgets_init',
	static function () {
		register_sidebar(
			array(
				'name'          => __( 'Knowledge Base Sidebar', 'shongshoy-kb' ),
				'id'            => 'basepress-sidebar',
				'description'   => __( 'Widgets shown on Shongshoy knowledge base pages. The ID is kept so existing sidebar assignments remain available.', 'shongshoy-kb' ),
				'before_widget' => '<section id="%1$s" class="widget %2$s">',
				'after_widget'  => '</section>',
				'before_title'  => '<h2 class="widget-title">',
				'after_title'   => '</h2>',
			)
		);

		register_sidebar(
			array(
				'name'          => __( 'Shongshoy KB Sidebar', 'shongshoy-kb' ),
				'id'            => 'ss-kb-sidebar',
				'description'   => __( 'Alternative sidebar for the new Shongshoy Knowledge Base.', 'shongshoy-kb' ),
				'before_widget' => '<section id="%1$s" class="widget %2$s">',
				'after_widget'  => '</section>',
				'before_title'  => '<h2 class="widget-title">',
				'after_title'   => '</h2>',
			)
		);
	},
	99
);
