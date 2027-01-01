<?php
/** Desktop widths for ordinary posts. Values are CSS pixels. */
defined( 'ABSPATH' ) || exit;

function shongshoy_post_controls() {
	return array(
		'sj_post_width' => array( 'main', 1264, 640, 1600, __( 'Main content width (px)', 'shongshoy-premium' ), __( 'Maximum width of the post including its padding. The post shrinks to fit smaller screens.', 'shongshoy-premium' ) ),
		'sj_sidebar_width' => array( 'side', 320, 240, 520, __( 'Sidebar width (px)', 'shongshoy-premium' ), __( 'The right column can use up to 35% on narrower desktops.', 'shongshoy-premium' ) ),
		'sj_column_gap' => array( 'space', 16, 0, 80, __( 'Column gap (px)', 'shongshoy-premium' ), __( 'Space between the article and the sidebar.', 'shongshoy-premium' ) ),
		'sj_article_padding' => array( 'pad', 36, 0, 80, __( 'Article inner padding (px)', 'shongshoy-premium' ), __( 'Space to the left and right of the article text.', 'shongshoy-premium' ) ),
	);
}

function shongshoy_post_dimension( $value, $control ) {
	list( , $default, $min, $max ) = $control;
	return is_numeric( $value ) ? min( $max, max( $min, (int) $value ) ) : $default;
}

add_action( 'customize_register', static function ( $manager ) {
	foreach ( shongshoy_post_controls() as $key => $control ) {
		list( , $default, $min, $max, $label, $note ) = $control;
		$manager->add_setting( $key, array(
			'default' => $default,
			'sanitize_callback' => static fn( $value ) => shongshoy_post_dimension( $value, $control ),
		) );
		$manager->add_control( $key, array(
			'section' => 'shongshoy_layout', 'type' => 'number', 'label' => $label,
			'description' => $note, 'input_attrs' => array( 'min' => $min, 'max' => $max, 'step' => 1 ),
		) );
	}
}, 24 );

add_action( 'wp_enqueue_scripts', static function () {
	if ( ! is_singular( 'post' ) ) return;
	$vars = '';
	foreach ( shongshoy_post_controls() as $key => $control ) {
		$px = shongshoy_post_dimension( get_theme_mod( $key, $control[1] ), $control );
		$vars .= sprintf( '--sj-post-%s:%dpx;', $control[0], $px );
	}
	wp_add_inline_style( 'shongshoy-edition', '.single-post #sj-content{' . $vars . '}' );
}, 25 );
