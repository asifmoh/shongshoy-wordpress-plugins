<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function ssnr_sanitize_status( $value ) {
    $value   = sanitize_key( (string) $value );
    $allowed = array_keys( ssnr_status_options() );
    return in_array( $value, $allowed, true ) ? $value : '';
}

function ssnr_sanitize_event_date( $value ) {
    $value = sanitize_text_field( (string) $value );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
        return '';
    }

    $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
    return $date instanceof DateTimeImmutable && $date->format( 'Y-m-d' ) === $value ? $value : '';
}

function ssnr_register_news_meta() {
    $string_meta = array(
        '_ssn_source_name' => 'sanitize_text_field',
        '_ssn_source_url'  => 'esc_url_raw',
        '_ssn_location'    => 'sanitize_text_field',
        '_ssn_status'      => 'ssnr_sanitize_status',
        '_ssn_event_date'  => 'ssnr_sanitize_event_date',
    );

    foreach ( $string_meta as $key => $sanitize_callback ) {
        register_post_meta(
            'shongshoy_news',
            $key,
            array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => $sanitize_callback,
                'auth_callback'     => static function() {
                    return current_user_can( 'edit_posts' );
                },
            )
        );
    }

    foreach ( array( '_ssn_breaking', '_ssn_featured' ) as $key ) {
        register_post_meta(
            'shongshoy_news',
            $key,
            array(
                'type'              => 'boolean',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'rest_sanitize_boolean',
                'auth_callback'     => static function() {
                    return current_user_can( 'edit_posts' );
                },
            )
        );
    }

    register_post_meta(
        'shongshoy_news',
        '_ssn_view_count',
        array(
            'type'              => 'integer',
            'single'            => true,
            'show_in_rest'      => false,
            'default'           => 0,
            'sanitize_callback' => 'absint',
            'auth_callback'     => static function() {
                return current_user_can( 'edit_posts' );
            },
        )
    );
}
add_action( 'init', 'ssnr_register_news_meta', 20 );

function ssnr_add_news_meta_box() {
    add_meta_box(
        'ssn-news-details',
        __( 'সংবাদ তথ্য', 'shongshoy-newsroom' ),
        'ssnr_render_news_meta_box',
        'shongshoy_news',
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes_shongshoy_news', 'ssnr_add_news_meta_box' );

function ssnr_render_news_meta_box( $post ) {
    wp_nonce_field( 'ssnr_save_news_meta', 'ssn_news_meta_nonce' );

    $source_name = ssnr_get_meta( $post->ID, '_ssn_source_name' );
    $source_url  = ssnr_get_meta( $post->ID, '_ssn_source_url' );
    $location    = ssnr_get_meta( $post->ID, '_ssn_location' );
    $status      = ssnr_get_meta( $post->ID, '_ssn_status' );
    $event_date  = ssnr_get_meta( $post->ID, '_ssn_event_date' );
    $breaking    = (bool) get_post_meta( $post->ID, '_ssn_breaking', true );
    $featured    = (bool) get_post_meta( $post->ID, '_ssn_featured', true );
    ?>
    <style>
        .ssn-meta-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 22px}.ssn-meta-field label{display:block;font-weight:600;margin-bottom:6px}.ssn-meta-field input,.ssn-meta-field select{width:100%}.ssn-meta-flags{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:22px;padding-top:4px}.ssn-meta-note{grid-column:1/-1;color:#646970;margin:0}@media(max-width:782px){.ssn-meta-grid{grid-template-columns:1fr}}
    </style>
    <div class="ssn-meta-grid">
        <div class="ssn-meta-field">
            <label for="ssn_source_name"><?php esc_html_e( 'মূল উৎসের নাম', 'shongshoy-newsroom' ); ?></label>
            <input type="text" id="ssn_source_name" name="ssn_source_name" value="<?php echo esc_attr( $source_name ); ?>">
        </div>
        <div class="ssn-meta-field">
            <label for="ssn_source_url"><?php esc_html_e( 'মূল উৎসের URL', 'shongshoy-newsroom' ); ?></label>
            <input type="url" id="ssn_source_url" name="ssn_source_url" value="<?php echo esc_attr( $source_url ); ?>" placeholder="https://">
        </div>
        <div class="ssn-meta-field">
            <label for="ssn_location"><?php esc_html_e( 'ঘটনাস্থল', 'shongshoy-newsroom' ); ?></label>
            <input type="text" id="ssn_location" name="ssn_location" value="<?php echo esc_attr( $location ); ?>">
        </div>
        <div class="ssn-meta-field">
            <label for="ssn_event_date"><?php esc_html_e( 'ঘটনার তারিখ', 'shongshoy-newsroom' ); ?></label>
            <input type="date" id="ssn_event_date" name="ssn_event_date" value="<?php echo esc_attr( $event_date ); ?>">
        </div>
        <div class="ssn-meta-field">
            <label for="ssn_status"><?php esc_html_e( 'যাচাই/মামলার অবস্থা', 'shongshoy-newsroom' ); ?></label>
            <select id="ssn_status" name="ssn_status">
                <option value=""><?php esc_html_e( 'নির্বাচন করুন', 'shongshoy-newsroom' ); ?></option>
                <?php foreach ( ssnr_status_options() as $value => $label ) : ?>
                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="ssn-meta-flags">
            <label><input type="checkbox" name="ssn_breaking" value="1" <?php checked( $breaking ); ?>> <?php esc_html_e( 'ব্রেকিং সংবাদ', 'shongshoy-newsroom' ); ?></label>
            <label><input type="checkbox" name="ssn_featured" value="1" <?php checked( $featured ); ?>> <?php esc_html_e( 'ফিচার্ড সংবাদ', 'shongshoy-newsroom' ); ?></label>
        </div>
        <p class="ssn-meta-note"><?php esc_html_e( 'সংবাদটির সংক্ষিপ্তসার Excerpt ঘরে লিখুন। এটি News archive, search ও taxonomy card-এ ব্যবহার হবে; Single News মূল থিমের স্বাভাবিক post layout অনুসরণ করবে।', 'shongshoy-newsroom' ); ?></p>
    </div>
    <?php
}

function ssnr_save_news_meta( $post_id ) {
    if ( ! isset( $_POST['ssn_news_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ssn_news_meta_nonce'] ) ), 'ssnr_save_news_meta' ) ) {
        return;
    }

    if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    $fields = array(
        '_ssn_source_name' => isset( $_POST['ssn_source_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ssn_source_name'] ) ) : '',
        '_ssn_source_url'  => isset( $_POST['ssn_source_url'] ) ? esc_url_raw( wp_unslash( $_POST['ssn_source_url'] ) ) : '',
        '_ssn_location'    => isset( $_POST['ssn_location'] ) ? sanitize_text_field( wp_unslash( $_POST['ssn_location'] ) ) : '',
        '_ssn_status'      => isset( $_POST['ssn_status'] ) ? ssnr_sanitize_status( wp_unslash( $_POST['ssn_status'] ) ) : '',
        '_ssn_event_date'  => isset( $_POST['ssn_event_date'] ) ? ssnr_sanitize_event_date( wp_unslash( $_POST['ssn_event_date'] ) ) : '',
    );

    foreach ( $fields as $key => $value ) {
        if ( '' === $value ) {
            delete_post_meta( $post_id, $key );
        } else {
            update_post_meta( $post_id, $key, $value );
        }
    }

    update_post_meta( $post_id, '_ssn_breaking', isset( $_POST['ssn_breaking'] ) ? 1 : 0 );
    update_post_meta( $post_id, '_ssn_featured', isset( $_POST['ssn_featured'] ) ? 1 : 0 );
}
add_action( 'save_post_shongshoy_news', 'ssnr_save_news_meta' );

function ssnr_news_admin_columns( $columns ) {
    $new = array();
    foreach ( $columns as $key => $label ) {
        $new[ $key ] = $label;
        if ( 'title' === $key ) {
            $new['ssn_flags']  = __( 'ধরন', 'shongshoy-newsroom' );
            $new['ssn_status'] = __( 'অবস্থা', 'shongshoy-newsroom' );
            $new['ssn_views']  = __( 'পাঠ', 'shongshoy-newsroom' );
            $new['ssn_source'] = __( 'উৎস', 'shongshoy-newsroom' );
        }
    }
    return $new;
}
add_filter( 'manage_shongshoy_news_posts_columns', 'ssnr_news_admin_columns' );

function ssnr_news_admin_column_content( $column, $post_id ) {
    if ( 'ssn_flags' === $column ) {
        $flags = array();
        if ( get_post_meta( $post_id, '_ssn_breaking', true ) ) {
            $flags[] = __( 'ব্রেকিং', 'shongshoy-newsroom' );
        }
        if ( get_post_meta( $post_id, '_ssn_featured', true ) ) {
            $flags[] = __( 'ফিচার্ড', 'shongshoy-newsroom' );
        }
        echo esc_html( $flags ? implode( ', ', $flags ) : '—' );
    } elseif ( 'ssn_status' === $column ) {
        echo esc_html( ssnr_status_label( ssnr_get_meta( $post_id, '_ssn_status' ) ) ?: '—' );
    } elseif ( 'ssn_views' === $column ) {
        echo esc_html( number_format_i18n( absint( get_post_meta( $post_id, '_ssn_view_count', true ) ) ) );
    } elseif ( 'ssn_source' === $column ) {
        $name = ssnr_get_meta( $post_id, '_ssn_source_name' );
        $url  = ssnr_get_meta( $post_id, '_ssn_source_url' );
        if ( $url ) {
            echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $name ?: ssnr_source_host( $url ) ) . '</a>';
        } else {
            echo esc_html( $name ?: '—' );
        }
    }
}
add_action( 'manage_shongshoy_news_posts_custom_column', 'ssnr_news_admin_column_content', 10, 2 );
