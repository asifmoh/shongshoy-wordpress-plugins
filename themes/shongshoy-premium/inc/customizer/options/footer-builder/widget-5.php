<?php

$options = array(
	'colormag_footer_builder_widget_5_heading' => array(
		'type'         => 'customind-accordion',
		'title'        => esc_html__( 'Widget 5', 'shongshoy' ),
		'section'      => 'colormag_footer_builder_widget_5',
		'sub_controls' => apply_filters(
			'colormag_footer_builder_widget_5_sub_controls',
			array(
				'colormag_footer_widget_5_title_color'   => array(
					'default'   => '',
					'type'      => 'customind-color',
					'title'     => esc_html__( 'Title Color', 'shongshoy' ),
					'transport' => 'postMessage',
					'section'   => 'colormag_footer_builder_widget_5',
				),
				'colormag_footer_widget_5_title_typography' => array(
					'default'   => array(
						'font-family'    => 'default',
						'font-weight'    => '500',
						'font-size'      => array(
							'desktop' => array(
								'size' => '2',
								'unit' => 'rem',
							),
							'tablet'  => array(
								'size' => '',
								'unit' => '',
							),
							'mobile'  => array(
								'size' => '',
								'unit' => '',
							),
						),
						'line-height'    => array(
							'desktop' => array(
								'size' => '1.3',
								'unit' => '-',
							),
							'tablet'  => array(
								'size' => '',
								'unit' => '',
							),
							'mobile'  => array(
								'size' => '',
								'unit' => '',
							),
						),
						'font-style'     => 'normal',
						'text-transform' => 'none',
					),
					'type'      => 'customind-typography',
					'transport' => 'postMessage',
					'title'     => esc_html__( 'Title Typography', 'shongshoy' ),
					'section'   => 'colormag_footer_builder_widget_5',
				),
				'colormag_footer_widget_5_link_divider'  => array(
					'type'    => 'customind-divider',
					'variant' => 'dashed',
					'section' => 'colormag_footer_builder_widget_5',
				),
				'colormag_footer_widget_5_link_color_group' => array(
					'type'         => 'customind-color-group',
					'title'        => esc_html__( 'Link', 'shongshoy' ),
					'section'      => 'colormag_footer_builder_widget_5',
					'sub_controls' => array(
						'colormag_footer_widget_5_link_color'    => array(
							'default'   => '',
							'type'      => 'customind-color',
							'title'     => esc_html__( 'Normal', 'shongshoy' ),
							'transport' => 'postMessage',
							'section'   => 'colormag_footer_builder_widget_5',
						),
						'colormag_footer_widget_5_link_hover_color'    => array(
							'default'   => '',
							'type'      => 'customind-color',
							'title'     => esc_html__( 'Hover', 'shongshoy' ),
							'transport' => 'postMessage',
							'section'   => 'colormag_footer_builder_widget_5',
						),
					),
				),
				'colormag_footer_widget_5_content_color_divider' => array(
					'type'    => 'customind-divider',
					'variant' => 'dashed',
					'section' => 'colormag_footer_builder_widget_5',
				),
				'colormag_footer_widget_5_content_color' => array(
					'default'   => '',
					'type'      => 'customind-color',
					'title'     => esc_html__( 'Content Color', 'shongshoy' ),
					'transport' => 'postMessage',
					'section'   => 'colormag_footer_builder_widget_5',
				),
				'colormag_footer_widget_5_content_typography' => array(
					'default'   => array(
						'font-family'    => 'default',
						'font-weight'    => '500',
						'font-size'      => array(
							'desktop' => array(
								'size' => '1.5',
								'unit' => 'rem',
							),
							'tablet'  => array(
								'size' => '',
								'unit' => '',
							),
							'mobile'  => array(
								'size' => '',
								'unit' => '',
							),
						),
						'line-height'    => array(
							'desktop' => array(
								'size' => '1.8',
								'unit' => '-',
							),
							'tablet'  => array(
								'size' => '',
								'unit' => '',
							),
							'mobile'  => array(
								'size' => '',
								'unit' => '',
							),
						),
						'font-style'     => 'normal',
						'text-transform' => 'none',
					),
					'type'      => 'customind-typography',
					'transport' => 'postMessage',
					'title'     => esc_html__( 'Content Typography', 'shongshoy' ),
					'section'   => 'colormag_footer_builder_widget_5',
				),
			)
		),
		'collapsible'  => apply_filters( 'colormag_footer_builder_widget_5_accordion_collapsible', false ),
	),
);

colormag_customind()->add_controls( $options );
