<?php

$panel_options_id = array(
    'colormag_global_panel'     => array(
        'title' => esc_html__('Global', 'shongshoy'),
    ),
    'colormag_front_page_panel' => array(
        'title' => esc_html__('Front Page', 'shongshoy'),
    ),
    'colormag_header_panel'     => array(
        'title' => esc_html__('Header & Navigation', 'shongshoy'),
    ),
    'colormag_header_builder'   => array(
        'title' => esc_html__('Header', 'shongshoy'),
    ),
    'colormag_content_panel'    => array(
        'title' => esc_html__('Post Types', 'shongshoy'),
    ),
    'colormag_footer_panel'     => array(
        'title' => esc_html__('Footer', 'shongshoy'),
    ),
    'colormag_footer_builder'   => array(
        'title' => esc_html__('Footer', 'shongshoy'),
    ),
    'colormag_additional_panel' => array(
        'title' => esc_html__('Additional', 'shongshoy'),
    ),
    'title_tagline'             => array(
        'title' => esc_html__('Site Identity', 'shongshoy'),
    ),
    'header_image'              => array(
        'title'    => esc_html__('Header Media', 'shongshoy'),
        'priority' => 40,
    ),

);

$section_option_id = array(
	'colormag_builder'                             => array(
		'title'    => esc_html__( 'Builder', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 1,
	),
	'colormag_global_typography_section'           => array(
		'title'    => esc_html__( 'Typography', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 10,
	),
	'colormag_global_colors_section'               => array(
		'title'    => esc_html__( 'Colors', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 10,
	),
	'colormag_category_colors_section'             => array(
		'title'    => esc_html__( 'Category Colors', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 20,
	),
	'colormag_global_layout_section'               => array(
		'title'    => esc_html__( 'Layouts', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 30,
	),
	'colormag_global_sidebar_section'              => array(
		'title'    => esc_html__( 'Sidebar', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 40,
	),
	'colormag_button_section'                      => array(
		'title'    => esc_html__( 'Button', 'shongshoy' ),
		'panel'    => 'colormag_global_panel',
		'priority' => 60,
	),
	'colormag_front_page_general_section'          => array(
		'title'    => esc_html__( 'General', 'shongshoy' ),
		'panel'    => 'colormag_front_page_panel',
		'priority' => 10,
	),
	'colormag_top_bar_section'                     => array(
		'title'    => esc_html__( 'Top Bar', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 10,
	),
	'colormag_news_ticker_section'                 => array(
		'title'    => esc_html__( 'News Ticker', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 20,
	),
	'colormag_primary_header_section'              => array(
		'title'    => esc_html__( 'Main Header', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 40,
	),
	'colormag_primary_menu_section'                => array(
		'title'    => esc_html__( 'Primary Menu', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 50,
	),
	'colormag_header_action_section'               => array(
		'title'    => esc_html__( 'Header Action', 'shongshoy' ),
		'panel'    => 'colormag_header_panel',
		'priority' => 60,
	),
	'colormag_sticky_header_section'               => array(
		'title'    => esc_html__( 'Sticky Header', 'shongshoy' ),
		'panel'    => colormag_maybe_enable_builder() ? 'colormag_header_builder' : 'colormag_header_panel',
		'priority' => 80,
	),
	'colormag_blog_archive_section'                => array(
		'title'    => esc_html__( 'Blog', 'shongshoy' ),
		'panel'    => 'colormag_content_panel',
		'priority' => 10,
	),
	'colormag_single_post_section'                 => array(
		'title'    => esc_html__( 'Single Post', 'shongshoy' ),
		'panel'    => 'colormag_content_panel',
		'priority' => 20,
	),
	'colormag_post_meta_section'                   => array(
		'title'    => esc_html__( 'Post Meta', 'shongshoy' ),
		'panel'    => 'colormag_content_panel',
		'priority' => 30,
	),
	'colormag_page_section'                        => array(
		'title'    => esc_html__( 'Page', 'shongshoy' ),
		'panel'    => 'colormag_content_panel',
		'priority' => 40,
	),
	'colormag_search_page_section'                  => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Search Page', 'shongshoy' ),
		'panel'    => 'colormag_content_panel',
		'priority' => 50,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-26' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
	'colormag_footer_column_section'               => array(
		'title'    => esc_html__( 'Footer Column', 'shongshoy' ),
		'panel'    => 'colormag_footer_panel',
		'priority' => 10,
	),
	'colormag_footer_bar_section'                  => array(
		'title'    => esc_html__( 'Footer Bar', 'shongshoy' ),
		'panel'    => 'colormag_footer_panel',
		'priority' => 20,
	),
	'colormag_social_icons_section'                => array(
		'title'    => esc_html__( 'Social Icons', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 10,
	),
	'colormag_breadcrumb_section'                  => array(
		'title'    => esc_html__( 'Breadcrumb', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 70,
	),
	'colormag_additional_performance_section'      => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Performance', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 80,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-additional-1' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
	'colormag_api_integrations_section'            => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Integrations', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 90,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-additional-2' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
	'colormag_scroll_to_top_section'               => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Scroll to Top', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 100,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-additional-3' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
	'colormag_accessibility_section'               => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Accessibility', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 110,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-additional-4' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
	'colormag_widget_section'                      => array(
		'type'     => 'customind-locked-section',
		'title'    => esc_html__( 'Widgets', 'shongshoy' ),
		'panel'    => 'colormag_additional_panel',
		'priority' => 120,
		'url'      => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-additional-5' ),
		'badge'    => esc_html__( 'PRO', 'shongshoy' ),
	),
		'colormag_header_builder_logo'                 => array(
		'title'    => esc_html__( 'Logo', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_toggle_button'        => array(
		'title'    => esc_html__( 'Toggle Button', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_mobile_menu'          => array(
		'title'    => esc_html__( 'Mobile Menu', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_primary_menu'         => array(
		'title'    => esc_html__( 'Primary Menu', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_secondary_menu'       => array(
		'title'    => esc_html__( 'Secondary Menu', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_button_1'             => array(
		'title'    => esc_html__( 'Header Button', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_search'               => array(
		'title'    => esc_html__( 'Search', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_html_1'               => array(
		'title'    => esc_html__( 'HTML 1', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_html_2'               => array(
		'title'    => esc_html__( 'HTML 2', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_widget_1'             => array(
		'title'    => esc_html__( 'Widget 1', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_widget_2'             => array(
		'title'    => esc_html__( 'Widget 2', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_socials'              => array(
		'title'    => esc_html__( 'Social', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_random'               => array(
		'title'    => esc_html__( 'Random', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_home_icon'            => array(
		'title'    => esc_html__( 'Home Icon', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_offset_area'          => array(
		'title'    => esc_html__( 'Offset Area', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_section'              => array(
		'title'    => esc_html__( 'Header Builder', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 15,
	),
	'colormag_header_builder_top_area'             => array(
		'title'    => esc_html__( 'Top Area', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_main_area'            => array(
		'title'    => esc_html__( 'Main Area', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_bottom_area'          => array(
		'title'    => esc_html__( 'Bottom Area', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_date'                 => array(
		'title'    => esc_html__( 'Date', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_header_builder_news_ticker'          => array(
		'title'    => esc_html__( 'News Ticker', 'shongshoy' ),
		'panel'    => 'colormag_header_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_section'              => array(
		'title'    => esc_html__( 'Footer Builder', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 15,
	),
	'colormag_footer_builder_socials'              => array(
		'title'    => esc_html__( 'Socials', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 45,
	),
	'colormag_footer_builder_copyright'            => array(
		'title'    => esc_html__( 'Copyright', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 45,
	),
	'colormag_footer_builder_footer_menu'          => array(
		'title'    => esc_html__( 'Menu 1', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_footer_menu_2'        => array(
		'title'    => esc_html__( 'Menu 2', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_1'             => array(
		'title'    => esc_html__( 'Widget 1', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_2'             => array(
		'title'    => esc_html__( 'Widget 2', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_3'             => array(
		'title'    => esc_html__( 'Widget 3', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_4'             => array(
		'title'    => esc_html__( 'Widget 4', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_5'             => array(
		'title'    => esc_html__( 'Widget 5', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_6'             => array(
		'title'    => esc_html__( 'Widget 6', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_widget_7'             => array(
		'title'    => esc_html__( 'Widget 6', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_top_area'             => array(
		'title'    => esc_html__( 'Top Area', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_main_area'            => array(
		'title'    => esc_html__( 'Main Area', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_bottom_area'          => array(
		'title'    => esc_html__( 'Bottom Area', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_html_1'               => array(
		'title'    => esc_html__( 'HTML 1', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_footer_builder_html_2'               => array(
		'title'    => esc_html__( 'HTML 2', 'shongshoy' ),
		'panel'    => 'colormag_footer_builder',
		'priority' => 10,
	),
	'colormag_customize_upsell_section'            => array(
		'type'             => 'upsell-section',
		'title'            => esc_html__( 'More Features in Pro', 'shongshoy' ),
		'url'              => 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-20',
		'section_callback' => \Customind\Core\Types\UpsellSection::class,
		'priority'         => 1,
	),
	'colormag_customize_fb_section'                => array(
		'type'             => 'upsell-section',
		'title'            => esc_html__( 'Join Facebook Community', 'shongshoy' ),
		'url'              => 'https://www.facebook.com/groups/628387942515455/',
		'section_callback' => \Customind\Core\Types\UpsellSection::class,
		'priority'         => 10000000,
	),
	'colormag_customize_global_section'            => array(
		'type'             => 'customind-upgrade-section',
		'description'      => esc_html__( 'Upgrade to Pro for more features!', 'shongshoy' ),
		'label'            => esc_html__( 'Upgrade to Pro', 'shongshoy' ),
		'url'              => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-21' ),
		'points'           => array(
			esc_html__( 'Form element options', 'shongshoy' ),
			esc_html__( 'Accessibility options', 'shongshoy' ),
			esc_html__( 'Widget title markup and typography', 'shongshoy' ),
			esc_html__( 'View all color, background and typography', 'shongshoy' ),
		),
		'section_callback' => \Customind\Core\Types\UpgradeSection::class,
		'panel'            => 'colormag_global_panel',
		'priority'         => 100,
	),
	'colormag_customize_front_section'             => array(
		'type'             => 'customind-upgrade-section',
		'description'      => esc_html__( 'Upgrade to Pro for more features!', 'shongshoy' ),
		'label'            => esc_html__( 'Upgrade to Pro', 'shongshoy' ),
		'url'              => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-22' ),
		'points'           => array(
			esc_html__( 'Unique post system', 'shongshoy' ),
			esc_html__( 'Front Page: Top Full Width Container', 'shongshoy' ),
			esc_html__( 'Front page widget title markup', 'shongshoy' ),
			esc_html__( 'Front page view all text', 'shongshoy' ),
		),
		'section_callback' => \Customind\Core\Types\UpgradeSection::class,
		'panel'            => 'colormag_front_page_panel',
		'priority'         => 100,
	),
	// 'colormag_customize_header_navigation_section' => array(
	// 	'type'             => 'customind-upgrade-section',
	// 	'description'      => esc_html__( 'Upgrade to Pro for more features!', 'shongshoy' ),
	// 	'label'            => esc_html__( 'Upgrade to Pro', 'shongshoy' ),
	// 	'url'              => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-23' ),
	// 	'points'           => array(
	// 		esc_html__( 'Transparent Header', 'shongshoy' ),
	// 	),
	// 	'section_callback' => \Customind\Core\Types\UpgradeSection::class,
	// 	'panel'            => colormag_maybe_enable_builder() ? 'colormag_header_builder' : 'colormag_header_panel',
	// 	'priority'         => 100,
	// ),
	'colormag_customize_content_section'           => array(
		'type'             => 'customind-upgrade-section',
		'description'      => esc_html__( 'Upgrade to Pro for more features!', 'shongshoy' ),
		'label'            => esc_html__( 'Upgrade to Pro', 'shongshoy' ),
		'url'              => esc_url_raw( 'https://themegrill.com/themes/colormag-upgrade/?utm_source=cmag-free&utm_medium=upgrade-link&utm_campaign=ui-element-24' ),
		'points'           => array(
			esc_html__( 'Search Page Layout', 'shongshoy' ),
			esc_html__( 'Layout and Pagination Options', 'shongshoy' ),
			esc_html__( 'Post Display Settings', 'shongshoy' ),
			esc_html__( 'Author and Meta Information', 'shongshoy' ),
			esc_html__( 'Related Posts and Navigation', 'shongshoy' ),
			esc_html__( 'Media and Image Settings', 'shongshoy' ),
			esc_html__( 'Interactive Features', 'shongshoy' ),
			esc_html__( 'Read More and Text Customization', 'shongshoy' ),
		),
		'section_callback' => \Customind\Core\Types\UpgradeSection::class,
		'panel'            => 'colormag_content_panel',
		'priority'         => 100,
	),
);

colormag_customind()->add_panels($panel_options_id);
colormag_customind()->add_sections($section_option_id);
