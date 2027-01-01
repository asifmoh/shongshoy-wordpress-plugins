<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Appearance {
    const OPTION = 'shai_chat_appearance';
    const COLORS = array( 'primary' => '#123e36', 'accent' => '#176557' );

    public static function language() {
        $slug = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
        if ( ! $slug ) {
            $slug = strtolower( substr( get_locale(), 0, 2 ) );
        }
        return 'en' === $slug ? 'en' : 'bn';
    }

    private static function defaults() {
        return array(
            'bn' => array( 'name' => 'সংশয় AI', 'subtitle' => 'যুক্তি, তথ্য ও প্রমাণভিত্তিক প্রশ্নোত্তর', 'welcome' => 'সংশয় AI এ আপনাকে স্বাগতম। আপনাকে কীভাবে সাহায্য করতে পারি?' ),
            'en' => array( 'name' => 'Shongshoy AI', 'subtitle' => 'Reason, science and evidence', 'welcome' => 'Welcome. What would you like to know?' ),
        );
    }

    public static function migrate_copy() {
        if ( ! current_user_can( 'manage_options' ) || get_option( 'shai_copy_version' ) === '0.4.1' ) { return; }
        $saved = get_option( self::OPTION, array() );
        if ( is_array( $saved ) ) {
            $old = array( 'subtitle' => 'যুক্তি, বিজ্ঞান ও প্রমাণভিত্তিক প্রশ্নোত্তর', 'welcome' => 'স্বাগতম। আপনি কী জানতে চান?' );
            foreach ( $old as $field => $value ) {
                if ( ( $saved['bn'][ $field ] ?? '' ) === $value ) { $saved['bn'][ $field ] = self::defaults()['bn'][ $field ]; }
            }
            update_option( self::OPTION, $saved, false );
        }
        update_option( 'shai_copy_version', '0.4.1', false );
    }

    private static function logo( $id ) {
        if ( ! $id || ! in_array( get_post_mime_type( $id ), array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif' ), true ) ) {
            return '';
        }
        return (string) wp_get_attachment_image_url( $id, 'medium' );
    }

    public static function save( $input ) {
        $saved = array();
        foreach ( self::defaults() as $lang => $fields ) {
            foreach ( $fields as $field => $default ) {
                $raw = $input[ $lang ][ $field ] ?? '';
                if ( ! is_string( $raw ) ) {
                    continue;
                }
                $value = 'welcome' === $field ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
                $saved[ $lang ][ $field ] = SHAI_Text::cut( $value, array( 'name' => 160, 'subtitle' => 400, 'welcome' => 1200 )[ $field ] );
            }
        }
        foreach ( self::COLORS as $key => $default ) {
            $saved[ $key ] = self::color( $input[ $key ] ?? null ) ?: $default;
        }
        $id = isset( $input['logo'] ) && is_scalar( $input['logo'] ) ? absint( $input['logo'] ) : 0;
        $saved['logo'] = self::logo( $id ) ? $id : 0;
        update_option( self::OPTION, $saved, false );
    }

    private static function color( $value ) {
        return is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/iD', $value ) ? $value : '';
    }

    private static function luminance( $hex ) {
        $rgb = array_map( static function ( $value ) {
            $value = hexdec( $value ) / 255;
            return $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
        }, str_split( substr( $hex, 1 ), 2 ) );
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }

    public static function widget( $lang ) {
        $saved = (array) get_option( self::OPTION, array() );
        $settings = self::defaults()[ $lang ];
        foreach ( $settings as $field => $default ) {
            $settings[ $field ] = ! empty( $saved[ $lang ][ $field ] ) ? $saved[ $lang ][ $field ] : $default;
        }
        $settings['logo'] = self::logo( $saved['logo'] ?? 0 );
        $settings['css'] = '';
        foreach ( self::COLORS as $key => $default ) {
            $color = self::color( $saved[ $key ] ?? null );
            if ( $color && $color !== $default ) {
                $var = 'primary' === $key ? 'deep' : 'accent';
                $settings['css'] .= '--shai-' . $var . ':' . $color . ';--shai-on-' . $var . ':' . ( self::luminance( $color ) > 0.179 ? '#000' : '#fff' ) . ';';
                if ( 'accent' === $key ) {
                    $text = $color;
                    while ( self::luminance( $text ) > 0.13 ) {
                        $rgb = array_map( static function ( $channel ) { return (int) ( hexdec( $channel ) * 0.86 ); }, str_split( substr( $text, 1 ), 2 ) );
                        $text = vsprintf( '#%02x%02x%02x', $rgb );
                    }
                    $settings['css'] .= '--shai-link:' . $text . ';';
                }
            }
        }
        return $settings;
    }

    public static function fields() {
        $saved = (array) get_option( self::OPTION, array() );
        $logo = self::logo( $saved['logo'] ?? 0 );
        $labels = array( 'name' => 'Chat name', 'subtitle' => 'Subtitle', 'welcome' => 'Welcome message' );
        ?>
        <div class="shai-branding">
            <?php foreach ( self::defaults() as $lang => $fields ) : ?>
                <fieldset class="shai-brand-language" lang="<?php echo esc_attr( $lang ); ?>">
                    <legend><?php echo 'bn' === $lang ? 'বাংলা' : 'English'; ?></legend>
                    <?php foreach ( $fields as $field => $default ) :
                        $id = 'shai_' . $lang . '_' . $field;
                        $name = 'appearance[' . $lang . '][' . $field . ']';
                        $value = $saved[ $lang ][ $field ] ?? '';
                        ?>
                        <div>
                            <label for="<?php echo esc_attr( $id ); ?>" lang="en"><?php echo esc_html( $labels[ $field ] ); ?></label>
                            <?php if ( 'welcome' === $field ) : ?>
                                <textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" maxlength="400" placeholder="<?php echo esc_attr( $default ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
                            <?php else : ?>
                                <input id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" type="text" maxlength="<?php echo 'name' === $field ? '50' : '125'; ?>" placeholder="<?php echo esc_attr( $default ); ?>" value="<?php echo esc_attr( $value ); ?>" />
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
            <div class="shai-brand-assets">
                <div class="shai-brand-logo">
                    <label for="shai_choose_logo">Chat logo</label>
                    <input type="hidden" id="shai_logo_id" name="appearance[logo]" value="<?php echo $logo ? (int) $saved['logo'] : 0; ?>" />
                    <img id="shai_logo_preview" <?php if ( $logo ) : ?>src="<?php echo esc_url( $logo ); ?>"<?php else : ?>hidden<?php endif; ?> alt="" width="56" height="56" />
                    <div class="shai-logo-buttons">
                        <button type="button" class="button" id="shai_choose_logo">Choose logo</button>
                        <button type="button" class="button" id="shai_remove_logo" <?php disabled( ! $logo ); ?>>Remove</button>
                    </div>
                </div>
                <div class="shai-brand-colors">
                    <?php foreach ( self::COLORS as $key => $default ) : ?>
                        <div>
                            <label for="shai_color_<?php echo esc_attr( $key ); ?>"><?php echo 'primary' === $key ? 'Header color' : 'Accent color'; ?></label>
                            <input id="shai_color_<?php echo esc_attr( $key ); ?>" type="color" name="appearance[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( self::color( $saved[ $key ] ?? null ) ?: $default ); ?>" data-default="<?php echo esc_attr( $default ); ?>" />
                        </div>
                    <?php endforeach; ?>
                    <button class="button" id="shai_reset_colors" type="button">Reset colors</button>
                </div>
            </div>
        </div>
        <?php
    }
}
