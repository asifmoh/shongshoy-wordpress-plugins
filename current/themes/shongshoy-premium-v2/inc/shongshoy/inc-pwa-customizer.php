<?php
/** Appearance controls for the installed app. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function shongshoy_pwa_register_menu() {
	register_nav_menu( 'ss_pwa_drawer', __( 'PWA Right Drawer', 'shongshoy-premium' ) );
}
add_action( 'after_setup_theme', 'shongshoy_pwa_register_menu', 30 );

function shongshoy_pwa_customize( $customize ) {
	$section = 'ss_pwa';
	$customize->add_section( $section, array(
		'title'       => __( 'Shongshoy PWA', 'shongshoy-premium' ),
		'description' => __( 'Set the installed app appearance. Assign the drawer menu under Menus → View All Locations → PWA Right Drawer.', 'shongshoy-premium' ),
		'priority'    => 55,
	) );

	$checkboxes = array(
		'ss_pwa_enabled'       => array( true, __( 'Enable the theme PWA', 'shongshoy-premium' ), '' ),
		'ss_pwa_preview'       => array( false, __( 'Preview the app layout here', 'shongshoy-premium' ), __( 'Applies only in the Customizer preview.', 'shongshoy-premium' ) ),
		'ss_pwa_use_site_icon' => array( false, __( 'Use the WordPress Site Icon', 'shongshoy-premium' ), __( 'Set a square image under Site Identity. The bundled Shongshoy icon is used by default.', 'shongshoy-premium' ) ),
		'ss_pwa_featured'     => array( true, __( 'Show the editor’s pick on the app home', 'shongshoy-premium' ), '' ),
		'ss_pwa_install_link' => array( true, __( 'Show the install button in the header', 'shongshoy-premium' ), '' ),
	);
	foreach ( $checkboxes as $name => [ $default, $label, $description ] ) {
		$customize->add_setting( $name, array( 'default' => $default, 'sanitize_callback' => 'wp_validate_boolean' ) );
		$customize->add_control( $name, array( 'section' => $section, 'label' => $label, 'description' => $description, 'type' => 'checkbox' ) );
	}

	$customize->add_setting( 'ss_pwa_name', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
	$customize->add_control( 'ss_pwa_name', array(
		'section'     => $section,
		'label'       => __( 'App name', 'shongshoy-premium' ),
		'description' => __( 'Used for the app icon label and the app header. Leave empty for Shongshoy.', 'shongshoy-premium' ),
		'type'        => 'text',
	) );

	$colors = array(
		'ss_pwa_accent' => array( '#245642', __( 'App accent color', 'shongshoy-premium' ) ),
		'ss_pwa_background' => array( '#f8f6f0', __( 'App background color', 'shongshoy-premium' ) ),
	);
	foreach ( $colors as $name => [ $default, $label ] ) {
		$customize->add_setting( $name, array( 'default' => $default, 'sanitize_callback' => 'sanitize_hex_color' ) );
		$customize->add_control( new WP_Customize_Color_Control( $customize, $name, array( 'section' => $section, 'label' => $label ) ) );
	}
}
add_action( 'customize_register', 'shongshoy_pwa_customize' );
