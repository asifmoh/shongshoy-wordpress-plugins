<?php

$sidebar_layout_choices = apply_filters(
	'colormag_site_layout_choices',
	array(
		'right_sidebar'               => array(
			'label' => '',
			'url'   => COLORMAG_PARENT_URL . '/assets/img/sidebar/right-sidebar.svg',
		),
		'left_sidebar'                => array(
			'label' => '',
			'url'   => COLORMAG_PARENT_URL . '/assets/img/sidebar/left-sidebar.svg',
		),
		'no_sidebar_full_width'       => array(
			'label' => '',
			'url'   => COLORMAG_PARENT_URL . '/assets/img/sidebar/contained.svg',
		),
		'no_sidebar_content_centered' => array(
			'label' => '',
			'url'   => COLORMAG_PARENT_URL . '/assets/img/sidebar/centered.svg',
		),
	)
);

$options = apply_filters(
	'colormag_sidebar_options',
	array(
		'colormag_sidebar_layout_title' => array(
			'type'         => 'customind-accordion',
			'title'        => esc_html__( 'Layout', 'shongshoy' ),
			'section'      => 'colormag_global_sidebar_section',
			'sub_controls' => apply_filters(
				'colormag_sidebar_layout_title_sub_controls',
				array(
					'colormag_default_sidebar_layout' => array(
						'default'  => 'right_sidebar',
						'type'     => 'customind-radio-image',
						'title'    => esc_html__( 'Default Layout', 'shongshoy' ),
						'section'  => 'colormag_global_sidebar_section',
						'choices'  => $sidebar_layout_choices,
						'priority' => 5,
						'columns'  => 2,
					),
					'colormag_page_sidebar_layout'    => array(
						'default'  => 'right_sidebar',
						'type'     => 'customind-radio-image',
						'title'    => esc_html__( 'Default Layout for Pages', 'shongshoy' ),
						'section'  => 'colormag_global_sidebar_section',
						'choices'  => $sidebar_layout_choices,
						'priority' => 10,
						'columns'  => 2,
					),
					'colormag_post_sidebar_layout'    => array(
						'default'  => 'right_sidebar',
						'type'     => 'customind-radio-image',
						'title'    => esc_html__( 'Default Layout for Single Posts', 'shongshoy' ),
						'section'  => 'colormag_global_sidebar_section',
						'choices'  => $sidebar_layout_choices,
						'priority' => 25,
						'columns'  => 2,
					),
				)
			),
			'collapsible'  => apply_filters( 'colormag_global_sidebar_heading_accordion_collapsible', false ),
		),
		'colormag_sidebar_upgrade'      => array(
			'type'        => 'customind-upgrade',
			'description' => esc_html__( 'Upgrade to Pro for more features!', 'shongshoy' ),
			'label'       => esc_html__( 'Upgrade to Pro', 'shongshoy' ),
			'url'         => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-12' ),
			'points'      => array(
				esc_html__( 'Sticky sidebar', 'shongshoy' ),
				esc_html__( 'Sidebar widget title color and typography', 'shongshoy' ),
				esc_html__( 'Two sidebar layout', 'shongshoy' ),
			),
			'section'     => 'colormag_global_sidebar_section',
			'priority'    => 100,
		),
	)
);

colormag_customind()->add_controls( $options );
