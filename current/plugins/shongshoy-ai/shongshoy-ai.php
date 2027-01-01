<?php
/**
 * Plugin Name: Shongshoy AI
 * Plugin URI: https://www.shongshoy.com/
 * Description: Authenticated AI chat with role/user access controls, indexed public knowledge, source-aware responses and operational diagnostics.
 * Version: 2.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Shongshoy
 * License: GPLv2 or later
 * Text Domain: shongshoy-ai
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/includes/class-shai-text.php';
require_once __DIR__ . '/includes/class-shai-schema.php';
require_once __DIR__ . '/includes/class-shai-article-hints.php';
require_once __DIR__ . '/includes/class-shai-index.php';
require_once __DIR__ . '/includes/class-shai-cloud.php';
require_once __DIR__ . '/includes/class-shai-cloud-export.php';
require_once __DIR__ . '/includes/class-shai-cloud-evidence.php';
require_once __DIR__ . '/includes/trait-shai-cutover.php';
require_once __DIR__ . '/includes/class-shai-migration.php';
require_once __DIR__ . '/includes/class-shai-search.php';
require_once __DIR__ . '/includes/class-shai-admin.php';
require_once __DIR__ . '/includes/class-shai-appearance.php';
require_once __DIR__ . '/includes/class-shai-chat-state.php';
require_once __DIR__ . '/includes/class-shai-query.php';
require_once __DIR__ . '/includes/class-shai-models.php';
require_once __DIR__ . '/includes/class-shai-config.php';
require_once __DIR__ . '/includes/class-shai-providers.php';
require_once __DIR__ . '/includes/class-shai-claims.php';
require_once __DIR__ . '/includes/class-shai-guest.php';
require_once __DIR__ . '/includes/class-shai-client-ip.php';
require_once __DIR__ . '/includes/class-shai-relevance.php';
require_once __DIR__ . '/includes/class-shai-runtime.php';
require_once __DIR__ . '/includes/class-shai-access.php';
require_once __DIR__ . '/includes/class-shai-service.php';
require_once __DIR__ . '/includes/class-shai-large.php';
require_once __DIR__ . '/includes/class-shai-dashboard.php';
require_once __DIR__ . '/includes/class-shai-quality.php';
require_once __DIR__ . '/includes/class-shai-consent.php';
require_once __DIR__ . '/includes/class-shai-replies.php';
require_once __DIR__ . '/includes/class-shai-article-route.php';
require_once __DIR__ . '/includes/class-shai-review-log.php';

final class Shongshoy_AI {
    const VERSION             = '2.0.0';
    const SETTINGS_PAGE       = 'shongshoy-ai';
    const OPT_WORKER_URL      = 'shongshoy_ai_worker_url';
    const OPT_API_SECRET      = 'shongshoy_ai_api_secret';
    const OPT_USER_LIMIT      = 'shongshoy_ai_user_limit';
    const OPT_GLOBAL_LIMIT    = 'shongshoy_ai_global_limit';
    const OPT_POSITION        = 'shongshoy_ai_launcher_position';
    const DEFAULT_WORKER_URL  = 'https://shongshoy-ai-chat-api.asifmohiuddin.workers.dev/chat';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_settings_style' ) );
        add_action( 'admin_post_shongshoy_ai_save', array( __CLASS__, 'save_settings' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend' ) );
        add_action( 'wp_footer', array( __CLASS__, 'render_widget' ) );

        add_action( 'wp_ajax_shongshoy_ai_bootstrap', array( 'SHAI_Service', 'bootstrap' ) );
        add_action( 'wp_ajax_nopriv_shongshoy_ai_bootstrap', array( 'SHAI_Service', 'bootstrap' ) );
        add_action( 'wp_ajax_shongshoy_ai_chat', array( 'SHAI_Service', 'chat' ) );
        add_action( 'wp_ajax_nopriv_shongshoy_ai_chat', array( 'SHAI_Service', 'chat' ) );
        add_action( 'wp_ajax_shongshoy_ai_finish_edge', array( 'SHAI_Service', 'finish_edge' ) );
        add_action( 'wp_ajax_nopriv_shongshoy_ai_finish_edge', array( 'SHAI_Service', 'finish_edge' ) );
        add_action( 'wp_ajax_shongshoy_ai_new_chat', array( 'SHAI_Service', 'new_chat' ) );
        add_action( 'wp_ajax_nopriv_shongshoy_ai_new_chat', array( 'SHAI_Service', 'new_chat' ) );
        add_action( 'admin_init', array( 'SHAI_Dashboard', 'migrate' ) );
        add_action( 'admin_init', array( 'SHAI_Appearance', 'migrate_copy' ) );
        add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_settings' ) );
        add_action( 'shai_runtime_cleanup', array( 'SHAI_Runtime', 'cleanup' ) );

        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'plugin_action_links' ) );
        SHAI_Index::init();
        SHAI_Cloud::init();
        SHAI_Migration::init();
        SHAI_Admin::init();
        SHAI_Dashboard::init();
        SHAI_Quality::init();
        SHAI_Consent::init();
        add_action('shai_runtime_cleanup',array('SHAI_Review_Log','cleanup'));
        add_action('admin_post_shai_review_records',array('SHAI_Review_Log','action'));
        add_action('admin_post_shai_replies_save',array('SHAI_Replies','save'));
        add_action('wp_ajax_shai_replies_test',array('SHAI_Replies','test'));
        add_action('deleted_user',array('SHAI_Review_Log','purge'));
        add_filter('wp_privacy_personal_data_erasers',static function($items){$items['shai-review-records']=array('eraser_friendly_name'=>'Shongshoy AI review records','callback'=>array('SHAI_Review_Log','erase'));return $items;});
        add_filter('wp_privacy_personal_data_exporters',static function($items){$items['shai-review-records']=array('exporter_friendly_name'=>'Shongshoy AI review records','callback'=>array('SHAI_Review_Log','export_personal'));return $items;});
        add_action('admin_menu',static function(){
            add_submenu_page('shongshoy-ai-overview','Article Suggestions','Article Suggestions','manage_options','shongshoy-ai-article-hints',array('SHAI_Article_Hints','page'));
            add_submenu_page('shongshoy-ai-overview','Prepared Replies','Prepared Replies','manage_options','shongshoy-ai-replies',array('SHAI_Replies','page'));
            add_submenu_page('shongshoy-ai-overview','Review Records','Review Records','manage_options','shongshoy-ai-records',array('SHAI_Review_Log','page'));
        });
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            require_once __DIR__ . '/includes/class-shai-cli.php';
            WP_CLI::add_command( 'shongshoy-ai index', 'SHAI_CLI' );
        }
    }

    public static function activate() {
        add_option( self::OPT_WORKER_URL, self::DEFAULT_WORKER_URL, '', false );
        add_option( self::OPT_USER_LIMIT, 5, '', false );
        add_option( self::OPT_GLOBAL_LIMIT, 50, '', false );
        SHAI_Index::setup();
        SHAI_Runtime::setup();
        SHAI_Quality::setup();
        SHAI_Review_Log::setup();
        if ( SHAI_Cloud::configured() ) { SHAI_Cloud::setup(); }
    }

    public static function plugin_action_links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=shongshoy-ai-overview' ) ) . '">' . esc_html__( 'Settings', 'shongshoy-ai' ) . '</a>' );
        return $links;
    }

    public static function register_settings_page() {
        self::redirect_legacy_settings();
        SHAI_Dashboard::menu();
    }

    public static function redirect_legacy_settings() {
        global $pagenow;
        if ( current_user_can( 'manage_options' ) && in_array( $pagenow, array( 'options-general.php', 'admin.php' ), true ) && ( $_GET['page'] ?? '' ) === self::SETTINGS_PAGE ) {
            wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-ai-overview' ) ); exit;
        }
    }

    public static function enqueue_settings_style( $hook ) {
        if ( 'settings_page_' . self::SETTINGS_PAGE === $hook || false !== strpos( $hook, 'shongshoy-ai-' ) ) {
            wp_enqueue_style( 'shongshoy-ai-settings', plugins_url( 'assets/settings.css', __FILE__ ), array(), self::VERSION );
            if ( false !== strpos( $hook, 'knowledgebase' ) || false !== strpos( $hook, 'search' ) || 'settings_page_' . self::SETTINGS_PAGE === $hook ) {
                wp_enqueue_script( 'shongshoy-ai-kb', plugins_url( 'assets/knowledgebase.js', __FILE__ ), array(), self::VERSION, true );
            }
            if ( false !== strpos( $hook, 'shongshoy-ai-chat' ) || 'settings_page_' . self::SETTINGS_PAGE === $hook ) {
                wp_enqueue_media();
                wp_enqueue_script( 'shongshoy-ai-appearance', plugins_url( 'assets/appearance.js', __FILE__ ), array( 'media-editor' ), self::VERSION, true );
            }
            wp_enqueue_script( 'shongshoy-ai-dashboard', plugins_url( 'assets/dashboard.js', __FILE__ ), array(), self::VERSION, true );
            if(false!==strpos($hook,'shongshoy-ai-replies'))wp_enqueue_script('shai-replies',plugins_url('assets/replies.js',__FILE__),array(),self::VERSION,true);
        }
    }

    public static function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'shongshoy-ai' ) );
        }
        $url = get_option( self::OPT_WORKER_URL, self::DEFAULT_WORKER_URL );
        $configured = (bool) get_option( self::OPT_API_SECRET, '' );
        $user_limit = (int) get_option( self::OPT_USER_LIMIT, 5 );
        $global_limit = (int) get_option( self::OPT_GLOBAL_LIMIT, 50 );
        ?>
        <div class="wrap shai-settings">
            <div class="shai-settings-header">
                <div class="shai-settings-identity">
                    <span class="shai-settings-mark"><?php self::render_icon( 'chat' ); ?></span>
                    <div><h1>Shongshoy AI</h1><p>Cloudflare Workers AI</p></div>
                </div>
                <span class="shai-settings-status<?php echo $configured ? ' is-configured' : ''; ?>">
                    <?php echo $configured ? esc_html__( 'API secret saved', 'shongshoy-ai' ) : esc_html__( 'API secret missing', 'shongshoy-ai' ); ?>
                </span>
            </div>
            <?php if ( isset( $_GET['saved'] ) && '1' === $_GET['saved'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
            <?php endif; ?>
            <?php if ( ! $configured ) : ?>
                <div class="notice notice-warning"><p>Enter the same API_SECRET that you already saved under your Cloudflare Worker's Variables and Secrets.</p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="shongshoy_ai_save" />
                <?php wp_nonce_field( 'shongshoy_ai_save_settings', 'shongshoy_ai_settings_nonce' ); ?>
                <section class="shai-settings-section" aria-labelledby="shai-connection-title">
                    <h2 id="shai-connection-title">Connection</h2>
                    <div class="shai-settings-fields">
                        <div>
                            <label for="shai_worker_url">Cloudflare Worker URL</label>
                            <input id="shai_worker_url" name="worker_url" type="url" required aria-describedby="shai-worker-help" value="<?php echo esc_attr( $url ); ?>" />
                            <p id="shai-worker-help" class="description">Full HTTPS URL ending in <code>/chat</code>.</p>
                        </div>
                        <div>
                            <label for="shai_api_secret">API secret</label>
                            <input id="shai_api_secret" name="api_secret" type="password" autocomplete="new-password" value="" aria-describedby="shai-secret-help" placeholder="<?php echo $configured ? esc_attr( 'Secret saved' ) : esc_attr( 'API_SECRET' ); ?>" />
                            <p id="shai-secret-help" class="description">Leave blank to keep the saved secret. The existing value is never displayed.</p>
                        </div>
                    </div>
                </section>
                <section class="shai-settings-section" aria-labelledby="shai-limits-title">
                    <h2 id="shai-limits-title">Daily limits</h2>
                    <div class="shai-settings-fields">
                        <div class="shai-settings-limits">
                            <div>
                                <label for="shai_user_limit">Per Subscriber</label>
                                <input id="shai_user_limit" name="user_limit" type="number" min="1" max="100" value="<?php echo esc_attr( $user_limit ); ?>" />
                            </div>
                            <div>
                                <label for="shai_global_limit">Entire website</label>
                                <input id="shai_global_limit" name="global_limit" type="number" min="1" max="<?php echo SHAI_Config::MAX_SITE_REQUESTS; ?>" value="<?php echo esc_attr( $global_limit ); ?>" />
                            </div>
                        </div>
                        <p class="description">Request limits are separate from Cloudflare billing limits.</p>
                    </div>
                </section>
                <section class="shai-settings-section" aria-labelledby="shai-display-title">
                    <h2 id="shai-display-title">Chat display</h2>
                    <div class="shai-settings-fields">
                        <div>
                            <label for="shai_launcher_position">Launcher position</label>
                            <select id="shai_launcher_position" name="launcher_position">
                                <option value="right" <?php selected( self::position(), 'right' ); ?>>Bottom right</option>
                                <option value="left" <?php selected( self::position(), 'left' ); ?>>Bottom left</option>
                            </select>
                        </div>
                        <?php SHAI_Appearance::fields(); ?>
                    </div>
                </section>
                <div class="shai-settings-actions"><?php submit_button( 'Save Settings', 'primary', 'submit', false ); ?></div>
            </form>
            <div class="shai-settings-privacy">
                <?php self::render_icon( 'lock' ); ?>
                <p><strong>Privacy.</strong> Questions and matching public excerpts go to the configured Worker. Only the last question and its match references are kept for up to 30 minutes per chat; there is no permanent chat history.</p>
            </div>
            <?php $issue = get_option( SHAI_Chat_State::DIAGNOSTIC, array() ); ?>
            <section class="shai-settings-section" aria-labelledby="shai-diagnostic-title">
                <h2 id="shai-diagnostic-title">Chat diagnostics</h2>
                <?php if ( ! empty( $issue['time'] ) ) : ?>
                    <p><?php echo esc_html( wp_date( 'Y-m-d H:i T', (int) $issue['time'] ) ); ?> &middot; <code><?php echo esc_html( $issue['code'] ); ?></code><?php if ( ! empty( $issue['status'] ) ) : ?> &middot; HTTP <?php echo (int) $issue['status']; ?><?php endif; ?></p>
                <?php else : ?>
                    <p>No chat failures recorded.</p>
                <?php endif; ?>
            </section>
            <?php SHAI_Admin::render(); ?>
        </div>
        <?php
    }

    public static function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions.', '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'shongshoy_ai_save_settings', 'shongshoy_ai_settings_nonce' );

        $raw_url = isset( $_POST['worker_url'] ) && is_string( $_POST['worker_url'] ) ? trim( wp_unslash( $_POST['worker_url'] ) ) : '';
        $parsed  = wp_parse_url( $raw_url );
        if (
            ! is_array( $parsed ) ||
            ! isset( $parsed['scheme'], $parsed['host'], $parsed['path'] ) ||
            'https' !== strtolower( $parsed['scheme'] ) ||
            '/chat' !== $parsed['path'] ||
            isset( $parsed['user'] ) || isset( $parsed['pass'] ) ||
            isset( $parsed['fragment'] ) || isset( $parsed['query'] ) ||
            ( get_option( self::OPT_WORKER_URL, self::DEFAULT_WORKER_URL ) !== $raw_url && ! wp_http_validate_url( $raw_url ) )
        ) {
            wp_die( 'Enter a valid, public HTTPS Worker URL ending in /chat.', '', array( 'response' => 400 ) );
        }
        $secret = isset( $_POST['api_secret'] ) && is_string( $_POST['api_secret'] ) ? trim( wp_unslash( $_POST['api_secret'] ) ) : '';
        if ( '' !== $secret ) {
            if ( strlen( $secret ) < 32 || strlen( $secret ) > 256 || preg_match( '/[\r\n\x00-\x1f\x7f\s]/', $secret ) ) {
                wp_die( 'API secret must contain 32–256 non-whitespace characters.', '', array( 'response' => 400 ) );
            }
            update_option( self::OPT_API_SECRET, $secret, false );
        }
        update_option( self::OPT_WORKER_URL, esc_url_raw( $raw_url ), false );

        if ( isset( $_POST['user_limit'] ) && is_string( $_POST['user_limit'] ) ) {
            update_option( self::OPT_USER_LIMIT, max( 1, min( 100, absint( $_POST['user_limit'] ) ) ), false );
        }
        if ( isset( $_POST['global_limit'] ) && is_string( $_POST['global_limit'] ) ) {
            update_option( self::OPT_GLOBAL_LIMIT, max( 1, min( SHAI_Config::MAX_SITE_REQUESTS, absint( $_POST['global_limit'] ) ) ), false );
        }
        if ( isset( $_POST['launcher_position'] ) && is_string( $_POST['launcher_position'] ) ) {
            $position = sanitize_key( wp_unslash( $_POST['launcher_position'] ) );
            if ( in_array( $position, array( 'left', 'right' ), true ) ) {
                update_option( self::OPT_POSITION, $position, false );
            }
        }
        if ( isset( $_POST['appearance'] ) && is_array( $_POST['appearance'] ) ) {
            SHAI_Appearance::save( wp_unslash( $_POST['appearance'] ) );
        }

        wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE . '&saved=1' ) );
        exit;
    }

    public static function enqueue_frontend() {
        wp_enqueue_style(
            'shongshoy-ai-chat',
            plugins_url( 'assets/chat.css', __FILE__ ),
            array(),
            self::VERSION
        );
        wp_enqueue_script( 'shongshoy-ai-launcher', plugins_url( 'assets/launcher.js', __FILE__ ), array(), self::VERSION, true );
        $scripts = array( 'vendor/marked.umd.js' => '18.2.0', 'vendor/purify.min.js' => '3.4.17',
            'sources.js' => self::VERSION, 'chat.js' => self::VERSION );
        $urls = array();
        foreach ( $scripts as $asset => $version ) {
            $urls[] = add_query_arg( 'ver', $version, plugins_url( 'assets/' . $asset, __FILE__ ) );
        }
        // Do not embed WordPress nonces or credentials here: HTML may be publicly cached.
        wp_add_inline_script(
            'shongshoy-ai-launcher',
            'window.ShongshoyAIConfig = ' . wp_json_encode( array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'scripts' => $urls,
                'loginUrl' => wp_login_url( home_url( '/' ) ),
                'maxQuestion' => (int) SHAI_Config::get( 'question_length' ),
                'memoryMinutes' => (int) SHAI_Config::get( 'session_minutes' ),
            ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS ) . ';',
            'before'
        );
    }

    private static function render_icon( $name ) {
        // Static Lucide icon geometry; see assets/LICENSE-ICONS.txt.
        $icons = array(
            'chat' => '<path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719"/><path d="M8 12h.01M12 12h.01M16 12h.01"/>',
            'lock' => '<circle cx="12" cy="16" r="1"/><rect x="3" y="10" width="18" height="12" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3"/>',
            'close' => '<path d="m18 6-12 12M6 6l12 12"/>',
            'send' => '<path d="M12 19V5m-7 7 7-7 7 7"/>',
        );
        if ( isset( $icons[ $name ] ) ) {
            echo '<svg class="shai-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup.
        }
    }

    private static function position() {
        return 'left' === get_option( self::OPT_POSITION, 'right' ) ? 'left' : 'right';
    }

    public static function render_widget() {
        $language = SHAI_Appearance::language();
        $appearance = SHAI_Appearance::widget( $language );
        $copy = static function ( $bn, $en ) use ( $language ) {
            return esc_html( 'en' === $language ? $en : $bn );
        };
        $logo = static function () use ( $appearance ) {
            if ( $appearance['logo'] ) {
                echo '<img class="shai-brand-image" src="' . esc_url( $appearance['logo'] ) . '" alt="" width="36" height="36" decoding="async" />';
            } else {
                self::render_icon( 'chat' );
            }
        };
        ?>
        <div id="shongshoy-ai-root" class="shai-root" lang="<?php echo esc_attr( $language ); ?>" data-name="<?php echo esc_attr( $appearance['name'] ); ?>" data-welcome="<?php echo esc_attr( $appearance['welcome'] ); ?>" data-login="<?php echo esc_attr( SHAI_Config::get( 'login_' . $language ) ); ?>" data-notice="<?php echo esc_attr( SHAI_Config::get( 'notice_' . $language ) ); ?>" data-related="<?php echo esc_attr( SHAI_Config::get( 'related_' . $language ) ); ?>" data-theme="<?php echo esc_attr( SHAI_Config::get( 'theme' ) ); ?>" data-citations="<?php echo esc_attr( SHAI_Config::get( 'citation_style' ) ); ?>" data-position="<?php echo esc_attr( self::position() ); ?>" style="<?php echo esc_attr( $appearance['css'] . '--shai-width:' . (int) SHAI_Config::get( 'width' ) . 'px;--shai-height:' . (int) SHAI_Config::get( 'height' ) . 'px;' ); ?>">
            <button class="shai-launcher" type="button" aria-controls="shai-chat-panel" aria-expanded="false" aria-label="<?php echo $copy( 'চ্যাট খুলুন', 'Open chat' ); ?>">
                <span class="shai-launcher-icon"><?php $logo(); ?></span>
                <span class="shai-launcher-name"><?php echo esc_html( $appearance['name'] ); ?></span>
            </button>
            <section id="shai-chat-panel" class="shai-panel" role="region" aria-labelledby="shai-chat-title" hidden>
                <div class="shai-header">
                    <span class="shai-header-mark"><?php $logo(); ?></span>
                    <div class="shai-heading"><strong id="shai-chat-title"><?php echo esc_html( $appearance['name'] ); ?></strong><span><?php echo esc_html( $appearance['subtitle'] ); ?></span></div>
                    <button type="button" class="shai-new-chat shai-close" hidden aria-label="<?php echo $copy( 'নতুন চ্যাট', 'New chat' ); ?>" title="<?php echo $copy( 'নতুন চ্যাট', 'New chat' ); ?>"><span aria-hidden="true">+</span></button>
                    <button type="button" class="shai-close" aria-label="<?php echo $copy( 'চ্যাট বন্ধ করুন', 'Close chat' ); ?>" title="<?php echo $copy( 'চ্যাট বন্ধ করুন', 'Close chat' ); ?>"><?php self::render_icon( 'close' ); ?></button>
                    <button type="button" class="shai-expand" aria-pressed="false" aria-label="<?php echo $copy('চ্যাট বড় করুন','Expand chat'); ?>" title="<?php echo $copy('চ্যাট বড় করুন','Expand chat'); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5"/></svg></button>
                </div>
                <div class="shai-messages" role="log" aria-label="<?php echo $copy( 'কথোপকথন', 'Conversation' ); ?>" aria-live="polite" aria-relevant="additions text"></div>
                <div class="shai-notice" hidden>
                    <span class="shai-notice-mark"><?php self::render_icon( 'lock' ); ?></span>
                    <div class="shai-notice-copy" role="status">
                        <strong class="shai-notice-title"></strong>
                        <p class="shai-notice-text"></p>
                    </div>
                    <a class="shai-login" hidden><?php echo $copy( 'লগইন করুন', 'Log in' ); ?></a>
                </div>
                <form class="shai-form" hidden>
                    <div class="shai-answer-mode">
                        <label for="shai-answer-mode"><?php echo $copy('উত্তরের ধরন', 'Answer format'); ?></label>
                        <select id="shai-answer-mode" name="answer_mode">
                            <?php foreach (SHAI_Config::chat_modes() as $mode => $labels) : ?>
                                <option value="<?php echo esc_attr($mode); ?>" <?php selected($mode, SHAI_Config::default_mode()); ?>><?php echo esc_html($copy($labels[0], $labels[1])); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="shai-external" hidden>
                        <div class="shai-answer-mode">
                            <label for="shai-provider"><?php echo $copy('এই প্রশ্নের মডেল','Model for this question'); ?></label>
                            <select id="shai-provider" name="external_model" autocomplete="off">
                                <option value=""><?php echo $copy('সংশয় AI · মূল মডেল','Shongshoy AI · Default'); ?></option>
                            </select>
                        </div>
                        <label class="shai-external-notice" hidden>
                            <input type="checkbox" name="external_consent" value="1" autocomplete="off" />
                            <span></span>
                        </label>
                    </div>
                    <?php if(SHAI_Config::get('feedback')): ?><label class="shai-record-consent"><input type="checkbox" name="review_record" value="1"> <?php echo $copy('এই প্রশ্নোত্তর পর্যালোচনার জন্য রাখুন। আলাদা অনুমতিও প্রয়োজন।','I consent to retaining this question and answer for administrator review. Separate Review permission is also required.'); ?></label><?php endif; ?>
                    <label class="shai-label" for="shai-question"><?php echo $copy( 'আপনার প্রশ্ন লিখুন', 'Write your question' ); ?></label>
                    <div class="shai-composer">
                        <textarea id="shai-question" name="question" rows="2" maxlength="<?php echo (int) SHAI_Config::get( 'question_length' ); ?>" aria-describedby="shai-limit" required placeholder="<?php echo $copy( 'আপনার প্রশ্ন লিখুন...', 'Write your question...' ); ?>"></textarea>
                        <div class="shai-form-bottom">
                            <small id="shai-limit"><?php echo $copy( 'অক্ষরসীমা: ', 'Character limit: ' ) . (int) SHAI_Config::get( 'question_length' ); ?></small>
                            <button type="submit" class="shai-send" aria-label="<?php echo $copy( 'প্রশ্ন পাঠান', 'Send question' ); ?>" title="<?php echo $copy( 'প্রশ্ন পাঠান', 'Send question' ); ?>"><?php self::render_icon( 'send' ); ?></button>
                        </div>
                    </div>
                </form>
                <p class="shai-footnote"><?php echo $copy( 'প্রশ্ন, আলাপের প্রাসঙ্গিক অংশ ও প্রকাশ্য উৎস Cloudflare-এ যায়। গুরুত্বপূর্ণ তথ্য মূল উৎসে মিলিয়ে নিন।', 'Cloudflare processes questions, limited context and public excerpts. Verify important claims in the sources.' ); ?></p>
                <?php if ( SHAI_Config::get( 'feedback' ) ) : ?><button type="button" class="shai-review-settings" data-shai-review-settings hidden><?php echo $copy( 'পর্যালোচনার অনুমতি', 'Review permission' ); ?></button><?php endif; ?>
            </section>
        </div>
        <?php
    }

    public static function ajax_bootstrap() { SHAI_Service::bootstrap(); }

    public static function ajax_chat() { SHAI_Service::chat(); }
}

register_activation_hook( __FILE__, array( 'Shongshoy_AI', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SHAI_Index', 'deactivate' ) );
Shongshoy_AI::init();
