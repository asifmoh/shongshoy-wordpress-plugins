<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the News post type and its taxonomies.
 */
function ssnr_register_post_type_and_taxonomies() {
    $labels = array(
        'name'                  => __( 'সংবাদ', 'shongshoy-newsroom' ),
        'singular_name'         => __( 'সংবাদ', 'shongshoy-newsroom' ),
        'menu_name'             => __( 'সংবাদ', 'shongshoy-newsroom' ),
        'name_admin_bar'        => __( 'সংবাদ', 'shongshoy-newsroom' ),
        'add_new'               => __( 'নতুন সংবাদ', 'shongshoy-newsroom' ),
        'add_new_item'          => __( 'নতুন সংবাদ যোগ করুন', 'shongshoy-newsroom' ),
        'new_item'              => __( 'নতুন সংবাদ', 'shongshoy-newsroom' ),
        'edit_item'             => __( 'সংবাদ সম্পাদনা করুন', 'shongshoy-newsroom' ),
        'view_item'             => __( 'সংবাদ দেখুন', 'shongshoy-newsroom' ),
        'all_items'             => __( 'সকল সংবাদ', 'shongshoy-newsroom' ),
        'search_items'          => __( 'সংবাদ খুঁজুন', 'shongshoy-newsroom' ),
        'parent_item_colon'     => __( 'মূল সংবাদ:', 'shongshoy-newsroom' ),
        'not_found'             => __( 'কোনো সংবাদ পাওয়া যায়নি', 'shongshoy-newsroom' ),
        'not_found_in_trash'    => __( 'Trash-এ কোনো সংবাদ পাওয়া যায়নি', 'shongshoy-newsroom' ),
        'featured_image'        => __( 'সংবাদের প্রধান ছবি', 'shongshoy-newsroom' ),
        'set_featured_image'    => __( 'প্রধান ছবি নির্ধারণ করুন', 'shongshoy-newsroom' ),
        'remove_featured_image' => __( 'প্রধান ছবি সরান', 'shongshoy-newsroom' ),
        'use_featured_image'    => __( 'প্রধান ছবি হিসেবে ব্যবহার করুন', 'shongshoy-newsroom' ),
        'archives'              => __( 'সংবাদ আর্কাইভ', 'shongshoy-newsroom' ),
    );

    register_post_type(
        'shongshoy_news',
        array(
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'exclude_from_search'  => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'show_in_admin_bar'  => true,
            'show_in_nav_menus'  => true,
            'show_in_rest'       => true,
            'menu_position'      => 5,
            'menu_icon'          => 'dashicons-megaphone',
            'capability_type'    => 'post',
            'map_meta_cap'       => true,
            'hierarchical'       => false,
            'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions', 'comments' ),
            'has_archive'        => 'news',
            'rewrite'            => array(
                'slug'       => 'news',
                'with_front' => false,
            ),
            'query_var'          => true,
            'taxonomies'         => array( 'ssn_topic', 'ssn_region' ),
            'rest_base'          => 'news',
        )
    );

    register_taxonomy(
        'ssn_topic',
        array( 'shongshoy_news' ),
        array(
            'labels' => array(
                'name'              => __( 'সংবাদের বিষয়', 'shongshoy-newsroom' ),
                'singular_name'     => __( 'বিষয়', 'shongshoy-newsroom' ),
                'menu_name'         => __( 'বিষয়', 'shongshoy-newsroom' ),
                'search_items'      => __( 'বিষয় খুঁজুন', 'shongshoy-newsroom' ),
                'all_items'         => __( 'সকল বিষয়', 'shongshoy-newsroom' ),
                'parent_item'       => __( 'মূল বিষয়', 'shongshoy-newsroom' ),
                'parent_item_colon' => __( 'মূল বিষয়:', 'shongshoy-newsroom' ),
                'edit_item'         => __( 'বিষয় সম্পাদনা করুন', 'shongshoy-newsroom' ),
                'update_item'       => __( 'বিষয় আপডেট করুন', 'shongshoy-newsroom' ),
                'add_new_item'      => __( 'নতুন বিষয় যোগ করুন', 'shongshoy-newsroom' ),
                'new_item_name'     => __( 'নতুন বিষয়ের নাম', 'shongshoy-newsroom' ),
            ),
            'public'            => true,
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'query_var'         => true,
            'rewrite'           => array(
                'slug'       => 'news/topic',
                'with_front' => false,
            ),
        )
    );

    register_taxonomy(
        'ssn_region',
        array( 'shongshoy_news' ),
        array(
            'labels' => array(
                'name'              => __( 'অঞ্চল', 'shongshoy-newsroom' ),
                'singular_name'     => __( 'অঞ্চল', 'shongshoy-newsroom' ),
                'menu_name'         => __( 'অঞ্চল', 'shongshoy-newsroom' ),
                'search_items'      => __( 'অঞ্চল খুঁজুন', 'shongshoy-newsroom' ),
                'all_items'         => __( 'সকল অঞ্চল', 'shongshoy-newsroom' ),
                'parent_item'       => __( 'মূল অঞ্চল', 'shongshoy-newsroom' ),
                'parent_item_colon' => __( 'মূল অঞ্চল:', 'shongshoy-newsroom' ),
                'edit_item'         => __( 'অঞ্চল সম্পাদনা করুন', 'shongshoy-newsroom' ),
                'update_item'       => __( 'অঞ্চল আপডেট করুন', 'shongshoy-newsroom' ),
                'add_new_item'      => __( 'নতুন অঞ্চল যোগ করুন', 'shongshoy-newsroom' ),
                'new_item_name'     => __( 'নতুন অঞ্চলের নাম', 'shongshoy-newsroom' ),
            ),
            'public'            => true,
            'hierarchical'      => true,
            'show_ui'           => true,
            'show_admin_column' => true,
            'show_in_rest'      => true,
            'query_var'         => true,
            'rewrite'           => array(
                'slug'       => 'news/region',
                'with_front' => false,
            ),
        )
    );
}
add_action( 'init', 'ssnr_register_post_type_and_taxonomies' );

/**
 * Seed a sensible starter taxonomy. Existing terms are never overwritten.
 */
function ssnr_seed_default_terms() {
    $topics = array(
        __( 'জিহাদি সন্ত্রাসবাদ', 'shongshoy-newsroom' ),
        __( 'ইসলামি উগ্রবাদ', 'shongshoy-newsroom' ),
        __( 'হিন্দুত্ববাদী সহিংসতা', 'shongshoy-newsroom' ),
        __( 'অন্যান্য ধর্মীয় উগ্রবাদ', 'shongshoy-newsroom' ),
        __( 'ধর্মীয় নিপীড়ন', 'shongshoy-newsroom' ),
        __( 'ধর্মত্যাগ ও ব্লাসফেমি', 'shongshoy-newsroom' ),
        __( 'বিচার ও দণ্ড', 'shongshoy-newsroom' ),
    );

    $regions = array(
        __( 'বাংলাদেশ', 'shongshoy-newsroom' ),
        __( 'ভারত', 'shongshoy-newsroom' ),
        __( 'পাকিস্তান', 'shongshoy-newsroom' ),
        __( 'আফগানিস্তান', 'shongshoy-newsroom' ),
        __( 'মধ্যপ্রাচ্য', 'shongshoy-newsroom' ),
        __( 'ইউরোপ', 'shongshoy-newsroom' ),
        __( 'আফ্রিকা', 'shongshoy-newsroom' ),
        __( 'উত্তর আমেরিকা', 'shongshoy-newsroom' ),
    );

    foreach ( $topics as $topic ) {
        if ( ! term_exists( $topic, 'ssn_topic' ) ) {
            wp_insert_term( $topic, 'ssn_topic' );
        }
    }

    foreach ( $regions as $region ) {
        if ( ! term_exists( $region, 'ssn_region' ) ) {
            wp_insert_term( $region, 'ssn_region' );
        }
    }
}
