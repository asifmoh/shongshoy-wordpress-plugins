<?php

$options = array(
	'colormag_header_builder_social_heading' => array(
		'type'         => 'customind-accordion',
		'title'        => esc_html__( 'Social', 'shongshoy' ),
		'section'      => 'colormag_header_builder_socials',
		'sub_controls' => apply_filters(
			'colormag_header_builder_social_sub_controls',
			array(
				'colormag_header_socials_color_group' => array(
					'type'         => 'customind-color-group',
					'title'        => esc_html__( 'Color', 'shongshoy' ),
					'section'      => 'colormag_header_builder_primary_menu',
					'sub_controls' => array(
						'colormag_header_socials_color' => array(
							'default'   => '',
							'type'      => 'customind-color',
							'title'     => esc_html__( 'Normal', 'shongshoy' ),
							'transport' => 'postMessage',
							'section'   => 'colormag_header_builder_socials',
						),
					),
				),
				'colormag_header_socials_style'       => array(
					'default' => 'default',
					'type'    => 'customind-select',
					'title'   => esc_html__( 'Style', 'shongshoy' ),
					'section' => 'colormag_header_builder_socials',
					'choices' => array(
						'default' => esc_html__( 'Default', 'shongshoy' ),
						'style-1' => esc_html__( 'Style 1', 'shongshoy' ),
					),
				),
				'colormag_header_socials_separator'   => array(
					'default'   => 'pipe',
					'type'      => 'customind-select',
					'title'     => esc_html__( 'Separator', 'shongshoy' ),
					'section'   => 'colormag_header_builder_socials',
					'choices'   => array(
						'pipe'    => esc_html__( 'Pipe (|)', 'shongshoy' ),
						'dot'     => esc_html__( 'Dot (•)', 'shongshoy' ),
						'slash'   => esc_html__( 'Slash (/)', 'shongshoy' ),
						'bullet'  => esc_html__( 'Bullet (•)', 'shongshoy' ),
						'hyphen'  => esc_html__( 'Hyphen (-)', 'shongshoy' ),
						'chevron' => esc_html__( 'Chevron (›)', 'shongshoy' ),
						'arrow'   => esc_html__( 'Arrow (→)', 'shongshoy' ),
					),
					'condition' => array(
						'colormag_header_socials_style' => 'style-1',
					),
				),
				'colormag_header_socials'             => array(
					'type'    => 'customind-socials',
					'title'   => esc_html__( 'Social', 'shongshoy' ),
					'section' => 'colormag_header_builder_socials',
					'default' => array(
						array(
							'id'    => uniqid(),
							'label' => 'facebook',
							'url'   => '#',
							'icon'  => 'fa-brands fa-facebook',
						),
						array(
							'id'    => uniqid(),
							'label' => 'twitter',
							'url'   => '#',
							'icon'  => 'fa-brands fa-x-twitter',
						),
						array(
							'id'    => uniqid(),
							'label' => 'instagram',
							'url'   => '#',
							'icon'  => 'fa-brands fa-square-instagram',
						),
					),
				),
			)
		),
		'collapsible'  => apply_filters( 'colormag_header_builder_social_accordion_collapsible', false ),
	),
);

colormag_customind()->add_controls( $options );
