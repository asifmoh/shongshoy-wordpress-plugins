<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function ssnr_sanitize_options( $input ) {
    $defaults = ssnr_default_options();
    $input    = is_array( $input ) ? $input : array();
    $output   = $defaults;

    foreach ( array( 'title', 'tagline', 'desk_name' ) as $key ) {
        $output[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : $defaults[ $key ];
    }

    $output['topic_sections']  = min( 12, max( 3, absint( $input['topic_sections'] ?? $defaults['topic_sections'] ) ) );
    $output['latest_count']    = min( 20, max( 5, absint( $input['latest_count'] ?? $defaults['latest_count'] ) ) );
    $output['search_results']  = min( 30, max( 6, absint( $input['search_results'] ?? $defaults['search_results'] ) ) );
    $output['sidebar_count']   = min( 10, max( 3, absint( $input['sidebar_count'] ?? $defaults['sidebar_count'] ) ) );
    $output['container_width'] = min( 1600, max( 1100, absint( $input['container_width'] ?? $defaults['container_width'] ) ) );
    $output['radius']          = min( 24, max( 0, absint( $input['radius'] ?? $defaults['radius'] ) ) );

    foreach ( array( 'accent', 'ink', 'muted', 'paper', 'soft', 'dark' ) as $key ) {
        $output[ $key ] = sanitize_hex_color( $input[ $key ] ?? '' ) ?: $defaults[ $key ];
    }

    $allowed_font = array( 'inherit', 'system', 'serif' );
    $allowed_density = array( 'compact', 'comfortable' );
    $allowed_hero = array( 'split', 'stacked' );

    $output['font_mode']  = in_array( $input['font_mode'] ?? '', $allowed_font, true ) ? $input['font_mode'] : $defaults['font_mode'];
    $output['density']    = in_array( $input['density'] ?? '', $allowed_density, true ) ? $input['density'] : $defaults['density'];
    $output['hero_style'] = in_array( $input['hero_style'] ?? '', $allowed_hero, true ) ? $input['hero_style'] : $defaults['hero_style'];

    foreach ( array( 'show_breaking', 'show_sidebar', 'show_topics' ) as $key ) {
        $output[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
    }

    $output['custom_css'] = isset( $input['custom_css'] ) ? wp_strip_all_tags( wp_unslash( $input['custom_css'] ) ) : '';

    return $output;
}

function ssnr_register_settings() {
    register_setting(
        'ssn_newsroom_settings',
        'ssn_newsroom_options',
        array(
            'type'              => 'array',
            'sanitize_callback' => 'ssnr_sanitize_options',
            'default'           => ssnr_default_options(),
        )
    );
}
add_action( 'admin_init', 'ssnr_register_settings' );

function ssnr_add_settings_pages() {
    add_submenu_page(
        'edit.php?post_type=shongshoy_news',
        __( 'সংবাদ সেটিংস', 'shongshoy-newsroom' ),
        __( 'সেটিংস', 'shongshoy-newsroom' ),
        'manage_options',
        'ssn-newsroom-settings',
        'ssnr_render_settings_page'
    );
}
add_action( 'admin_menu', 'ssnr_add_settings_pages' );

function ssnr_settings_number( $options, $key, $label, $min, $max, $description = '' ) {
    ?>
    <tr>
        <th scope="row"><label for="ssn-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
        <td>
            <input class="small-text" type="number" id="ssn-<?php echo esc_attr( $key ); ?>" name="ssn_newsroom_options[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $options[ $key ] ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>">
            <?php if ( $description ) : ?><p class="description"><?php echo esc_html( $description ); ?></p><?php endif; ?>
        </td>
    </tr>
    <?php
}

function ssnr_settings_checkbox( $options, $key, $label, $description = '' ) {
    ?>
    <tr>
        <th scope="row"><?php echo esc_html( $label ); ?></th>
        <td>
            <label><input type="checkbox" name="ssn_newsroom_options[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $options[ $key ] ) ); ?>> <?php echo esc_html( $description ); ?></label>
        </td>
    </tr>
    <?php
}

function ssnr_settings_color( $options, $key, $label ) {
    ?>
    <tr>
        <th scope="row"><label for="ssn-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
        <td><input type="color" id="ssn-<?php echo esc_attr( $key ); ?>" name="ssn_newsroom_options[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $options[ $key ] ); ?>"></td>
    </tr>
    <?php
}

function ssnr_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $options = ssnr_get_options();
    ?>
    <div class="wrap ssn-settings-page">
        <h1><?php esc_html_e( 'সংশয় সংবাদ সেটিংস', 'shongshoy-newsroom' ); ?></h1>
        <p><?php esc_html_e( 'News archive/search-এর layout ও branding নিয়ন্ত্রণ করুন। Single News-এর article design সম্পূর্ণভাবে সক্রিয় থিম থেকে আসে; সেখানে dedicated News sidebar সবসময় দেখানো হয়।', 'shongshoy-newsroom' ); ?></p>

        <form method="post" action="options.php">
            <?php settings_fields( 'ssn_newsroom_settings' ); ?>

            <h2><?php esc_html_e( 'পরিচয়', 'shongshoy-newsroom' ); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="ssn-title"><?php esc_html_e( 'নিউজরুমের নাম', 'shongshoy-newsroom' ); ?></label></th>
                    <td><input class="regular-text" type="text" id="ssn-title" name="ssn_newsroom_options[title]" value="<?php echo esc_attr( $options['title'] ); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ssn-tagline"><?php esc_html_e( 'ট্যাগলাইন', 'shongshoy-newsroom' ); ?></label></th>
                    <td><input class="large-text" type="text" id="ssn-tagline" name="ssn_newsroom_options[tagline]" value="<?php echo esc_attr( $options['tagline'] ); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ssn-desk-name"><?php esc_html_e( 'ডেস্কের নাম', 'shongshoy-newsroom' ); ?></label></th>
                    <td><input class="regular-text" type="text" id="ssn-desk-name" name="ssn_newsroom_options[desk_name]" value="<?php echo esc_attr( $options['desk_name'] ); ?>"></td>
                </tr>
            </table>

            <h2><?php esc_html_e( 'কনটেন্ট ও মডিউল', 'shongshoy-newsroom' ); ?></h2>
            <table class="form-table" role="presentation">
                <?php ssnr_settings_number( $options, 'topic_sections', __( 'নেভিগেশনে বিভাগ', 'shongshoy-newsroom' ), 3, 12 ); ?>
                <?php ssnr_settings_number( $options, 'latest_count', __( 'প্রথম আর্কাইভ পৃষ্ঠায় অতিরিক্ত সর্বশেষ সংবাদ', 'shongshoy-newsroom' ), 5, 20, __( 'Hero-র পাঁচটি সংবাদের বাইরে কতটি সংবাদ দেখানো হবে।', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_number( $options, 'search_results', __( 'সার্চ/বিভাগে প্রতি পৃষ্ঠায় সংবাদ', 'shongshoy-newsroom' ), 6, 30 ); ?>
                <?php ssnr_settings_number( $options, 'sidebar_count', __( 'প্রতি সাইডবার উইজেটে সংবাদ', 'shongshoy-newsroom' ), 3, 10 ); ?>
                <?php ssnr_settings_checkbox( $options, 'show_breaking', __( 'ব্রেকিং টিকার', 'shongshoy-newsroom' ), __( 'আর্কাইভের ওপরে ব্রেকিং সংবাদ দেখান।', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_checkbox( $options, 'show_sidebar', __( 'Archive/Search-এর ডান সাইডবার', 'shongshoy-newsroom' ), __( 'News archive, search ও taxonomy page-এ sidebar দেখান। Single News-এর দুই-widget sidebar এই setting দিয়ে বন্ধ হবে না।', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_checkbox( $options, 'show_topics', __( 'বিষয়ভিত্তিক বিভাগ', 'shongshoy-newsroom' ), __( 'প্রথম আর্কাইভ পৃষ্ঠায় সংবাদ বিভাগের লিংক দেখান।', 'shongshoy-newsroom' ) ); ?>
            </table>

            <h2><?php esc_html_e( 'Archive/Search লেআউট ও রং', 'shongshoy-newsroom' ); ?></h2>
            <table class="form-table" role="presentation">
                <?php ssnr_settings_number( $options, 'container_width', __( 'সর্বোচ্চ নিউজরুম প্রস্থ (px)', 'shongshoy-newsroom' ), 1100, 1600, __( 'সাইটের মূল container-এর ভেতরে এই সীমা কার্যকর হবে।', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_number( $options, 'radius', __( 'কার্ডের গোলাকার কোণ (px)', 'shongshoy-newsroom' ), 0, 24 ); ?>
                <tr>
                    <th scope="row"><label for="ssn-font-mode"><?php esc_html_e( 'Archive/Search ফন্ট', 'shongshoy-newsroom' ); ?></label></th>
                    <td>
                        <select id="ssn-font-mode" name="ssn_newsroom_options[font_mode]">
                            <option value="inherit" <?php selected( $options['font_mode'], 'inherit' ); ?>><?php esc_html_e( 'মূল থিমের ফন্ট', 'shongshoy-newsroom' ); ?></option>
                            <option value="system" <?php selected( $options['font_mode'], 'system' ); ?>><?php esc_html_e( 'System Sans', 'shongshoy-newsroom' ); ?></option>
                            <option value="serif" <?php selected( $options['font_mode'], 'serif' ); ?>><?php esc_html_e( 'Serif', 'shongshoy-newsroom' ); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ssn-density"><?php esc_html_e( 'ঘনত্ব', 'shongshoy-newsroom' ); ?></label></th>
                    <td><select id="ssn-density" name="ssn_newsroom_options[density]"><option value="comfortable" <?php selected( $options['density'], 'comfortable' ); ?>><?php esc_html_e( 'স্বাচ্ছন্দ্যপূর্ণ', 'shongshoy-newsroom' ); ?></option><option value="compact" <?php selected( $options['density'], 'compact' ); ?>><?php esc_html_e( 'সংক্ষিপ্ত', 'shongshoy-newsroom' ); ?></option></select></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ssn-hero-style"><?php esc_html_e( 'Hero লেআউট', 'shongshoy-newsroom' ); ?></label></th>
                    <td><select id="ssn-hero-style" name="ssn_newsroom_options[hero_style]"><option value="split" <?php selected( $options['hero_style'], 'split' ); ?>><?php esc_html_e( 'একটি বড় + চারটি ছোট', 'shongshoy-newsroom' ); ?></option><option value="stacked" <?php selected( $options['hero_style'], 'stacked' ); ?>><?php esc_html_e( 'Stacked', 'shongshoy-newsroom' ); ?></option></select></td>
                </tr>
                <?php ssnr_settings_color( $options, 'accent', __( 'Accent', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_color( $options, 'ink', __( 'মূল লেখা', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_color( $options, 'muted', __( 'হালকা লেখা', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_color( $options, 'paper', __( 'কার্ড ব্যাকগ্রাউন্ড', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_color( $options, 'soft', __( 'হালকা ব্যাকগ্রাউন্ড', 'shongshoy-newsroom' ) ); ?>
                <?php ssnr_settings_color( $options, 'dark', __( 'ডার্ক মোড ব্যাকগ্রাউন্ড', 'shongshoy-newsroom' ) ); ?>
            </table>

            <h2><?php esc_html_e( 'Custom CSS', 'shongshoy-newsroom' ); ?></h2>
            <p class="description"><?php esc_html_e( 'শুধু News archive/search/taxonomy-এর জন্য CSS লিখুন। Selector হিসেবে .ssn-newsroom ব্যবহার করুন। Single News article-এ এই CSS লোড হয় না।', 'shongshoy-newsroom' ); ?></p>
            <textarea name="ssn_newsroom_options[custom_css]" rows="12" class="large-text code"><?php echo esc_textarea( $options['custom_css'] ); ?></textarea>

            <?php submit_button( __( 'সেটিংস সংরক্ষণ করুন', 'shongshoy-newsroom' ) ); ?>
        </form>
    </div>
    <?php
}
