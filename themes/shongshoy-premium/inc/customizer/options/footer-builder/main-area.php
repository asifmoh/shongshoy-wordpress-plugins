<?php
$options = array(
	'colormag_footer_main_area_heading' => array(
		'type'         => 'customind-accordion',
		'title'        => esc_html__( 'Main Area', 'shongshoy' ),
		'section'      => 'colormag_footer_builder_main_area',
		'sub_controls' => apply_filters(
			'colormag_footer_main_area_sub_controls',
			array(
				'colormag_footer_main_area_cols'         => array(
					'type'        => 'customind-slider',
					'title'       => esc_html__( 'Main Area cols', 'shongshoy' ),
					'default'     => 4,
					'section'     => 'colormag_footer_builder_main_area',
					'input_attrs' => array(
						'min'  => 1,
						'max'  => 6,
						'step' => 1,
					),
				),
				'colormag_footer_main_area_container'    => array(
					'default'     => array(
						'size' => '',
						'unit' => 'px',
					),
					'type'        => 'customind-slider',
					'title'       => esc_html__( 'Container', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px' ),
					'defaultUnit' => 'px',
					'input_attrs' => array(
						'min'  => 400,
						'max'  => 1920,
						'step' => 1,
					),
				),
				'colormag_footer_main_area_height'       => array(
					'default'     => array(
						'size' => '',
						'unit' => 'px',
					),
					'type'        => 'customind-slider',
					'title'       => esc_html__( 'Height', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px' ),
					'defaultUnit' => 'px',
				),
				'colormag_footer_main_area_color'        => array(
					'title'     => esc_html__( 'Color', 'shongshoy' ),
					'default'   => '',
					'type'      => 'customind-color',
					'section'   => 'colormag_footer_builder_main_area',
					'transport' => 'postMessage',
				),
				'colormag_footer_main_area_link_color_group' => array(
					'type'         => 'customind-color-group',
					'title'        => esc_html__( 'Link Color', 'shongshoy' ),
					'section'      => 'colormag_footer_builder_main_area',
					'sub_controls' => apply_filters(
						'colormag_footer_main_area_link_sub_controls',
						array(
							'colormag_footer_main_area_link_color' => array(
								'default'   => '',
								'type'      => 'customind-color',
								'title'     => esc_html__( 'Normal', 'shongshoy' ),
								'transport' => 'postMessage',
								'section'   => 'colormag_footer_builder_main_area',
							),
							'colormag_footer_main_area_link_hover_color' => array(
								'default'   => '',
								'type'      => 'customind-color',
								'title'     => esc_html__( 'Hover', 'shongshoy' ),
								'transport' => 'postMessage',
								'section'   => 'colormag_footer_builder_main_area',
							),
						),
					),
				),
				'colormag_footer_main_area_background'   => array(
					'default'   => array(
						'background-color'      => '',
						'background-image'      => '',
						'background-repeat'     => 'repeat',
						'background-position'   => 'center center',
						'background-size'       => 'contain',
						'background-attachment' => 'scroll',
					),
					'type'      => 'customind-background',
					'title'     => esc_html__( 'Background', 'shongshoy' ),
					'transport' => 'postMessage',
					'section'   => 'colormag_footer_builder_main_area',
				),

				'colormag_footer_main_area_padding'      => array(
					'default'     => array(
						'top'    => '',
						'right'  => '',
						'bottom' => '',
						'left'   => '',
						'unit'   => 'px',
					),
					'type'        => 'customind-dimensions',
					'title'       => esc_html__( 'Padding', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px', 'em' ),
					'defaultUnit' => 'px',
				),

				'colormag_footer_main_area_margin'       => array(
					'default'     => array(
						'top'    => '',
						'right'  => '',
						'bottom' => '',
						'left'   => '',
						'unit'   => 'px',
					),
					'type'        => 'customind-dimensions',
					'title'       => esc_html__( 'Margin', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px', 'em' ),
					'defaultUnit' => 'px',
				),

				'colormag_footer_main_area_border_width' => array(
					'default'     => array(
						'top'    => '0',
						'right'  => '0',
						'bottom' => '0',
						'left'   => '0',
						'unit'   => 'px',
					),
					'type'        => 'customind-dimensions',
					'title'       => esc_html__( 'Border Width', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px', 'em' ),
					'defaultUnit' => 'px',
				),

				'colormag_footer_main_area_border_color' => array(
					'title'     => esc_html__( 'Border Color', 'shongshoy' ),
					'default'   => '',
					'type'      => 'customind-color',
					'section'   => 'colormag_footer_builder_main_area',
					'transport' => 'postMessage',
				),
				'colormag_footer_widget_border_divider'  => array(
					'type'    => 'customind-divider',
					'variant' => 'dashed',
					'section' => 'colormag_footer_builder_main_area',
				),
				'colormag_footer_main_area_widget_color_heading' => array(
					'title'   => esc_html__( 'Widget', 'shongshoy' ),
					'type'    => 'customind-title',
					'section' => 'colormag_footer_builder_main_area',
				),
				'colormag_footer_widgets_title_color'    => array(
					'title'     => esc_html__( 'Title Color', 'shongshoy' ),
					'default'   => '',
					'type'      => 'customind-color',
					'section'   => 'colormag_footer_builder_main_area',
					'transport' => 'postMessage',
				),
				'colormag_footer_widget_item_border_divider' => array(
					'type'    => 'customind-divider',
					'variant' => 'dashed',
					'section' => 'colormag_footer_builder_main_area',
				),
				'colormag_footer_main_area_widget_item_color_heading' => array(
					'title'   => esc_html__( 'Widget Item List', 'shongshoy' ),
					'type'    => 'customind-title',
					'section' => 'colormag_footer_builder_main_area',
				),
				'colormag_footer_widget_item_border_bottom_width' => array(
					'default'     => array(
						'size'  => '',
						'units' => 'px',
					),
					'type'        => 'customind-slider',
					'title'       => esc_html__( 'Border Bottom Width', 'shongshoy' ),
					'section'     => 'colormag_footer_builder_main_area',
					'transport'   => 'postMessage',
					'units'       => array( 'px' ),
					'defaultUnit' => 'px',
				),
				'colormag_footer_widgets_item_border_bottom_color' => array(
					'title'     => esc_html__( 'Border Bottom Color', 'shongshoy' ),
					'default'   => '',
					'type'      => 'customind-color',
					'section'   => 'colormag_footer_builder_main_area',
					'transport' => 'postMessage',
				),
				'colormag_footer_main_inner_element_layout_divider' => array(
					'type'    => 'customind-divider',
					'variant' => 'dashed',
					'section' => 'colormag_footer_builder_main_area',
					'tab'     => 'general',
				),
				'colormag_footer_main_inner_element_layout_heading' => array(
					'type'    => 'customind-title',
					'title'   => esc_html__( 'Inner Elements', 'shongshoy' ),
					'section' => 'colormag_footer_builder_main_area',
				),
				'colormag_footer_main_inner_element_layout' => array(
					'type'      => 'customind-toggle-button',
					'title'     => esc_html__( ' Layout', 'shongshoy' ),
					'section'   => 'colormag_footer_builder_main_area',
					'transport' => 'postMessage',
					'choices'   => array(
						'column' => esc_html__( 'Stack', 'shongshoy' ),
						'row'    => esc_html__( 'Inline', 'shongshoy' ),
					),
				),
			)
		),
		'collapsible'  => apply_filters( 'colormag_footer_main_area_background_accordion_collapsible', false ),
	),
);

colormag_customind()->add_controls( $options );
