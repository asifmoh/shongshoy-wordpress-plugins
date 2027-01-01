<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Dashboard {
    const PAGES = array( 'overview' => 'Overview', 'access' => 'Access Control', 'usage' => 'Usage & Limits', 'knowledgebase' => 'Knowledgebase', 'search' => 'Search & RAG', 'model' => 'AI Model & Connection', 'chat' => 'Chat Interface', 'privacy' => 'Privacy & Retention', 'diagnostics' => 'Diagnostics & Health', 'feedback' => 'Feedback Review', 'quality' => 'Quality Analytics', 'evaluation' => 'AI Evaluation', 'learning' => 'Learning & Quality Settings' );

    public static function init() {
        add_action( 'admin_post_shai_dashboard_save', array( __CLASS__, 'save' ) );
        add_action( 'wp_ajax_shai_dashboard_action', array( __CLASS__, 'action' ) );
        add_action( 'wp_ajax_nopriv_shai_dashboard_action', array( __CLASS__, 'action' ) );
        add_action( 'admin_post_shai_diagnostics_download', array( __CLASS__, 'download' ) );
    }

    public static function migrate() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $result = SHAI_Runtime::setup();
        if ( is_wp_error( $result ) ) {
            add_action( 'admin_notices', static function () use ( $result ) { echo '<div class="notice notice-error"><p>' . esc_html( $result->get_error_message() ) . '</p></div>'; } );
        }
        $index=SHAI_Index::setup();
        if(is_wp_error($index))add_action('admin_notices',static function(){echo '<div class="notice notice-error"><p>Index migration is incomplete. Existing article data was retained; check database permissions and retry.</p></div>';});
        SHAI_Runtime::cleanup();
        SHAI_Runtime::accounting_baseline();
        $quality = SHAI_Quality::setup();
        $review=SHAI_Review_Log::setup();
        if(is_wp_error($review))add_action('admin_notices',static function(){echo '<div class="notice notice-error"><p>Review record storage migration is incomplete. Existing records were retained.</p></div>';});
        if ( is_wp_error( $quality ) ) { add_action( 'admin_notices', static function () { echo '<div class="notice notice-error"><p>Quality storage is unavailable. Existing chat and index tables were retained.</p></div>'; } ); }
    }

    public static function menu() {
        add_menu_page( 'Shongshoy AI', 'Shongshoy AI', 'manage_options', 'shongshoy-ai-overview', array( __CLASS__, 'render' ), 'dashicons-format-chat', 58 );
        foreach ( self::PAGES as $key => $label ) { add_submenu_page( 'shongshoy-ai-overview', $label, $label, 'manage_options', 'shongshoy-ai-' . $key, array( __CLASS__, 'render' ) ); }
    }

    private static function page() {
        $page = isset( $_REQUEST['page'] ) && is_string( $_REQUEST['page'] ) ? sanitize_key( $_REQUEST['page'] ) : 'shongshoy-ai-overview';
        $page = str_replace( 'shongshoy-ai-', '', $page );
        return isset( self::PAGES[ $page ] ) ? $page : 'overview';
    }

    private static function begin( $group ) {
        echo '<form class="shai-control-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="shai_dashboard_save"><input type="hidden" name="group" value="' . esc_attr( $group ) . '">';
        wp_nonce_field( 'shai_dashboard_save' );
    }
    private static function end() { submit_button( 'Save changes' ); echo '</form>'; }

    private static function field( $key, $label, $kind = 'number', $min = 0, $max = 10000, $step = 1 ) {
        $value = SHAI_Config::get( $key ); $id = 'shai_setting_' . $key;
        echo '<div class="shai-control"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
        if ( 'checkbox' === $kind ) {
            echo '<input type="hidden" name="config[' . esc_attr( $key ) . ']" value="0"><input id="' . esc_attr( $id ) . '" type="checkbox" name="config[' . esc_attr( $key ) . ']" value="1" ' . checked( $value, 1, false ) . '>';
        } elseif ( 'textarea' === $kind ) {
            echo '<textarea id="' . esc_attr( $id ) . '" name="config[' . esc_attr( $key ) . ']" rows="5" maxlength="2000">' . esc_textarea( $value ) . '</textarea>';
        } elseif ( is_array( $kind ) ) {
            echo '<select id="' . esc_attr( $id ) . '" name="config[' . esc_attr( $key ) . ']">';
            foreach ( $kind as $option => $name ) { echo '<option value="' . esc_attr( $option ) . '" ' . selected( $value, $option, false ) . '>' . esc_html( $name ) . '</option>'; }
            echo '</select>';
        } else {
            echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $kind ) . '" name="config[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . ( 'number' === $kind ? ' min="' . (float) $min . '" max="' . (float) $max . '" step="' . (float) $step . '"' : '' ) . '>';
        }
        echo '</div>';
    }

    private static function buttons( $actions ) {
        echo '<div class="shai-operational-actions">';
        foreach ( $actions as $action => $label ) { echo '<button class="button" type="button" data-shai-action="' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button>'; }
        echo '</div><p class="shai-action-result" role="status"></p><pre class="shai-diagnostic-output" hidden></pre>';
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Insufficient permissions.' ); }
        self::migrate();
        $page = self::page();
        echo '<div class="wrap shai-settings shai-dashboard" data-admin-nonce="' . esc_attr( wp_create_nonce( 'shai_dashboard' ) ) . '" data-ajax-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
        echo '<header class="shai-admin-header"><div><p>SHONGSHOY AI · ' . esc_html( Shongshoy_AI::VERSION ) . '</p><h1>' . esc_html( self::PAGES[ $page ] ) . '</h1></div><a class="button" href="' . esc_url( admin_url( 'admin.php?page=shongshoy-ai-diagnostics' ) ) . '">System health</a></header>';
        if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success"><p>Changes saved.</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification
        if ( 'overview' === $page ) { self::overview(); }
        elseif ( 'access' === $page ) { self::access(); }
        elseif ( 'usage' === $page ) { self::usage(); }
        elseif ( 'knowledgebase' === $page ) { self::knowledgebase(); }
        elseif ( 'search' === $page ) { self::search(); }
        elseif ( 'model' === $page ) { self::model(); }
        elseif ( 'chat' === $page ) { self::chat(); }
        elseif ( 'privacy' === $page ) { self::privacy(); }
        elseif ( 'diagnostics' === $page ) { self::diagnostics(); }
        elseif ( in_array( $page, array( 'feedback', 'quality', 'evaluation', 'learning' ), true ) ) { SHAI_Quality::render( $page ); }
        echo '</div>';
    }

    private static function overview() {
        global $wpdb;
        $index = SHAI_Index::status();
        $health = SHAI_Service::health_snapshot();
        $today = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SHAI_Runtime::table( 'daily' ) . ' WHERE day=%s', wp_date( 'Ymd' ) ), ARRAY_A ) ?: array();
        $cloud = SHAI_Cloud::active();
        echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . SHAI_Migration::SLUG ) ) . '">' . ( $cloud ? 'Cloudflare · Manage index' : 'Cloudflare · Activate existing index' ) . '</a></p>';
        $metrics = array(
            'Worker connectivity' => empty( $health['time'] ) ? 'Not tested for current configuration' : ( $health['ok'] ? 'Verified · ' . wp_date( 'Y-m-d H:i', $health['time'] ) : 'Failed · ' . $health['code'] ),
            'AI service status' => ! get_option( 'shongshoy_ai_api_secret', '' ) ? 'Not configured' : ( ( get_option( 'shai_last_success', array() )['config'] ?? '' ) === SHAI_Service::connection_fingerprint() ? 'Inference has succeeded · see last response time' : 'Inference not yet verified for current configuration' ),
            'Active model' => SHAI_Config::get( 'model' ), 'Chat availability' => SHAI_Config::get( 'available' ) ? 'Enabled' : 'Suspended',
            'Published articles' => $index['discovered'], 'Indexed articles' => $index['articles'], ( $cloud ? 'AI Search documents' : 'Indexed chunks' ) => $index['chunks'],
            'Index completion' => $index['percent'] . '%', 'Pending updates' => $index['pending'], 'Failed indexing jobs' => $index['failed'],
            'Questions today' => SHAI_Config::get( 'statistics' ) ? ( $today['questions'] ?? 0 ) : 'Statistics disabled',
            'Successful AI answers today' => $today['success'] ?? 0, 'Failed AI requests today' => $today['failed'] ?? 0,
            'Average AI response time' => ! empty( $today['requests'] ) ? round( $today['duration'] / $today['requests'] ) . ' ms' : 'Not measured',
            'Daily AI request quota' => SHAI_Runtime::usage() . ' / ' . (int) get_option( 'shongshoy_ai_global_limit', 50 ),
        );
        if ( ! SHAI_Config::get( 'statistics' ) ) {
            foreach ( array( 'Questions today', 'Successful AI answers today', 'Failed AI requests today', 'Average AI response time' ) as $key ) { $metrics[ $key ] = 'Statistics disabled'; }
        }
        echo '<dl class="shai-overview-metrics">';
        foreach ( $metrics as $label => $value ) { echo '<div><dt>' . esc_html( $label ) . '</dt><dd data-metric="' . esc_attr( sanitize_key( $label ) ) . '">' . esc_html( $value ) . '</dd></div>'; }
        echo '</dl>';
        foreach ( array( 'success' => 'Last successful AI response', 'failure' => 'Most recent failure' ) as $key => $label ) {
            $event = get_option( 'shai_last_' . $key, array() );
            echo '<p><strong>' . esc_html( $label ) . ':</strong> <span data-last="' . esc_attr( $key ) . '">' . esc_html( $event ? wp_date( 'Y-m-d H:i:s T', $event['stamp'] ) . ' · ' . $event['code'] . ' · ' . $event['id'] : 'Not recorded' ) . '</span></p>';
        }
        self::buttons( array( 'test' => 'Test AI Connection', 'health' => 'Check Worker connectivity', 'timeout30' => 'Use 30-second timeout' ) );
        $accounting = SHAI_Runtime::accounting();
        echo '<p>Quota reservations: ' . (int) $accounting['quota_reserved'] . ' · recorded since accounting upgrade: ' . (int) $accounting['new_recorded'] . ' · new reservations without outcome: ' . (int) $accounting['new_not_recorded'] . ' · legacy unexplained difference: ' . (int) $accounting['unclassified_legacy_gap'] . '</p>';
    }

    private static function access() {
        self::begin( 'access' );
        echo '<h2>Guest Mode</h2><div class="shai-control-grid">';self::field('guest_enabled','Allow chat without signing in','checkbox');self::field('guest_daily','Guest AI requests per day · per network','number',1,100);self::field('guest_site_daily','Total guest AI requests per day','number',1,SHAI_Config::MAX_SITE_REQUESTS);self::field('guest_minute','Guest requests per minute · per network','number',1,20);echo '</div><p>Guest quotas also count toward the site-wide limit. Shared networks may share limits. Temporary chat memory only; guest review records and feedback submission are not enabled. Actual AI usage can incur provider charges.</p>';
        echo '<h2>Roles</h2><input type="hidden" name="config[roles][]" value=""><div class="shai-role-grid">';
        foreach ( wp_roles()->roles as $key => $role ) {
            echo '<label><input type="checkbox" name="config[roles][]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, (array) SHAI_Config::get( 'roles' ), true ), true, false ) . '> ' . esc_html( translate_user_role( $role['name'] ) ) . '</label>';
        }
        echo '</div>'; self::end();
        $search = isset( $_GET['user_search'] ) && is_string( $_GET['user_search'] ) ? sanitize_text_field( wp_unslash( $_GET['user_search'] ) ) : '';
        $filter = sanitize_key( is_string( $_GET['access_filter'] ?? null ) ? $_GET['access_filter'] : '' );
        $page = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $args = array( 'number' => 20, 'paged' => $page, 'search' => $search ? '*' . $search . '*' : '', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ), 'orderby' => 'display_name', 'order' => 'ASC' );
        if ( 'overrides' === $filter ) { $args['meta_key'] = SHAI_Access::META; }
        elseif ( isset( wp_roles()->roles[ $filter ] ) ) { $args['role'] = $filter; }
        $users = new WP_User_Query( $args );
        echo '<h2>Individual access</h2><form method="get" class="shai-filter"><input type="hidden" name="page" value="shongshoy-ai-access"><label for="shai_user_search">User search</label><input id="shai_user_search" name="user_search" type="search" value="' . esc_attr( $search ) . '"><select name="access_filter" aria-label="Access filter"><option value="">All users</option><option value="overrides" ' . selected( $filter, 'overrides', false ) . '>With overrides</option>';
        foreach ( wp_roles()->roles as $key => $role ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $filter, $key, false ) . '>' . esc_html( $role['name'] ) . '</option>'; }
        echo '</select><button class="button">Filter</button></form><div class="shai-table-scroll"><table class="widefat striped"><thead><tr><th>User</th><th>Role</th><th>AI Access</th><th>Daily Limit</th><th>Usage Today</th><th>Expires · site time</th><th>Action</th></tr></thead><tbody>';
        foreach ( $users->get_results() as $user ) {
            $rule = SHAI_Access::rule( $user ); $override = get_user_meta( $user->ID, SHAI_Access::META, true );
            $form = 'shai-user-' . $user->ID;
            echo '<tr><td>' . esc_html( $user->display_name ) . '<small>' . esc_html( $user->user_login ) . '</small></td><td>' . esc_html( implode( ', ', $user->roles ) ) . '</td><td>' . ( $rule['allowed'] ? 'Allowed' : 'Denied' ) . '<small>' . esc_html( $rule['reason'] ) . '</small></td><td><input aria-label="Daily limit" form="' . $form . '" name="user_limit" type="number" min="1" max="10000" placeholder="' . (int) SHAI_Access::limit( $user ) . '" value="' . esc_attr( ! empty( $override['limit'] ) ? $override['limit'] : '' ) . '"></td><td>' . (int) SHAI_Runtime::usage( $user->ID ) . ' / ' . (int) SHAI_Access::limit( $user ) . '</td><td><input aria-label="Access expiration" form="' . $form . '" type="datetime-local" name="expires" value="' . esc_attr( ! empty( $override['expires'] ) ? wp_date( 'Y-m-d\TH:i', $override['expires'] ) : '' ) . '"></td><td><form id="' . $form . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="shai_dashboard_save"><input type="hidden" name="group" value="user"><input type="hidden" name="user_id" value="' . (int) $user->ID . '">';
            wp_nonce_field( 'shai_dashboard_save' );
            echo '<select name="mode" aria-label="Access mode">';
            foreach ( array( 'role' => 'Role-based / revoke override', 'allow' => 'Allow', 'deny' => 'Deny', 'suspend' => 'Suspend' ) as $mode => $label ) { echo '<option value="' . $mode . '" ' . selected( $override['mode'] ?? 'role', $mode, false ) . '>' . esc_html( $label ) . '</option>'; }
            echo '</select><button class="button">Apply</button></form></td></tr>';
        }
        if ( ! $users->get_results() ) { echo '<tr><td colspan="7">No matching users.</td></tr>'; }
        echo '</tbody></table></div><nav class="tablenav-pages" aria-label="User pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( array( 'page' => 'shongshoy-ai-access', 'user_search' => $search, 'access_filter' => $filter, 'paged' => '%#%' ), admin_url( 'admin.php' ) ), 'total' => max( 1, (int) ceil( $users->get_total() / 20 ) ), 'current' => $page ) ) ) . '</nav>';
    }

    private static function usage() {
        self::begin( 'usage' );
        echo '<div class="shai-control-grid"><div class="shai-control"><label for="shai_global_daily">Global AI requests per day</label><input id="shai_global_daily" name="global_limit" type="number" min="1" max="'.SHAI_Config::MAX_SITE_REQUESTS.'" value="' . (int) get_option( 'shongshoy_ai_global_limit', 50 ) . '"></div><div class="shai-control"><label for="shai_default_daily">Default daily limit per user</label><input id="shai_default_daily" name="user_limit" type="number" min="1" max="10000" value="' . (int) get_option( 'shongshoy_ai_user_limit', 5 ) . '"></div>';
        foreach ( array( 'minute_limit' => array( 'Requests per minute per user', 1, 60 ), 'simultaneous' => array( 'Maximum simultaneous requests', 1, 10 ), 'question_length' => array( 'Question characters', 100, 2000 ), 'response_length' => array( 'Response UTF-8 bytes', 1000, 24000 ), 'history_bytes' => array( 'Conversation context bytes', 1000, 12000 ), 'history_turns' => array( 'Maximum recent conversation turns', 1, 10 ), 'context_bytes' => array( 'Retrieved context bytes', 4096, 20000 ) ) as $key => $field ) { self::field( $key, $field[0], 'number', $field[1], $field[2] ); }
        echo '</div><h2>Daily role limits</h2><div class="shai-control-grid">';
        foreach ( wp_roles()->roles as $key => $role ) { echo '<div class="shai-control"><label for="shai-role-limit-' . esc_attr( $key ) . '">' . esc_html( $role['name'] ) . '</label><input id="shai-role-limit-' . esc_attr( $key ) . '" name="config[role_limits][' . esc_attr( $key ) . ']" type="number" min="1" max="10000" value="' . esc_attr( SHAI_Config::get( 'role_limits' )[ $key ] ?? '' ) . '" placeholder="Default"></div>'; }
        echo '</div><p>Quota day: ' . esc_html( wp_date( 'Y-m-d T' ) ) . ' · resets at ' . esc_html( wp_date( 'Y-m-d H:i T', ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->getTimestamp() ) ) . '</p>'; self::end();
    }

    private static function knowledgebase() {
        self::begin( 'knowledgebase' );
        echo '<h2>Included public post types</h2><input type="hidden" name="config[post_types][]" value=""><div class="shai-role-grid">';
        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
            if ( 'attachment' === $type->name || ! is_post_type_viewable( $type ) ) { continue; }
            echo '<label><input type="checkbox" name="config[post_types][]" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, SHAI_Index::types(), true ), true, false ) . '>' . esc_html( $type->label ) . ' <code>' . esc_html( $type->name ) . '</code></label>';
        }
        echo '</div>'; self::end();
        if ( SHAI_Cloud::active() ) {
            echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . SHAI_Migration::SLUG ) ) . '">Manage Cloudflare synchronization</a></p>';
            return;
        }
        SHAI_Admin::render();
        $status = SHAI_Index::status();
        echo '<h2>Active large-article checkpoints</h2><div class="shai-table-scroll"><table class="widefat"><thead><tr><th>Article</th><th>Source bytes read</th><th>Staged chunks</th><th>Last checkpoint</th></tr></thead><tbody>';
        foreach ( $status['building'] as $build ) { echo '<tr><td>' . (int) $build['post_id'] . '</td><td>' . (int) $build['bytes_read'] . ' / ' . (int) $build['source_bytes'] . '</td><td>' . (int) $build['chunks_staged'] . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i:s', $build['updated'] ) ) . '</td></tr>'; }
        echo '</tbody></table></div>';
        global $wpdb;
        $errors = $wpdb->get_results( 'SELECT * FROM ' . SHAI_Runtime::table( 'index_errors' ) . ' ORDER BY stamp DESC LIMIT 50', ARRAY_A );
        echo '<h2>Index failures</h2>';
        foreach ( $errors as $error ) { echo '<p><strong>#' . (int) $error['post_id'] . '</strong> ' . esc_html( $error['message'] ) . '</p>'; }
        if ( ! $errors ) { echo '<p>No recorded indexing failures.</p>'; }
        echo '<h2>Recent indexing batches</h2><div class="shai-table-scroll"><table class="widefat"><thead><tr><th>Time</th><th>Articles scanned</th><th>Processed work items</th><th>Duration</th></tr></thead><tbody>';
        foreach ( array_reverse( array_slice( (array) get_option( 'shai_batch_history', array() ), -10 ) ) as $batch ) { echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i:s', $batch['time'] ) ) . '</td><td>' . (int) $batch['scanned'] . '</td><td>' . (int) $batch['processed'] . '</td><td>' . (int) $batch['duration_ms'] . ' ms</td></tr>'; }
        echo '</tbody></table></div>';
    }

    private static function search() {
        self::begin( 'search' ); echo '<div class="shai-control-grid">';
        foreach ( array( 'chunks' => array( 'Retrieved chunks', 1, 8, 1 ), 'context_bytes' => array( 'Context bytes', 4096, 20000, 1 ), 'min_score' => array( 'Minimum relevance score', 0, 100, 1 ), 'title_weight' => array( 'Title-match weight', 0, 10, 0.1 ), 'heading_weight' => array( 'Heading-match weight', 0, 10, 0.1 ), 'phrase_weight' => array( 'Exact phrase weight', 0, 100, 1 ), 'reference_weight' => array( 'Exact reference weight', 0, 200, 1 ), 'language_bonus' => array( 'Same-language preference multiplier', 1, 2, 0.05 ) ) as $key => $field ) { self::field( $key, $field[0], 'number', $field[1], $field[2], $field[3] ); }
        self::field( 'deduplicate', 'Filter duplicate excerpts', 'checkbox' );
        self::field( 'fresh_only', 'Only fresh indexed content in search', 'checkbox' );
        echo '</div>'; self::end();
        echo '<section id="shai-kb" class="shai-kb" data-nonce="' . esc_attr( wp_create_nonce( 'shai_knowledgebase' ) ) . '"><h2>Search Test</h2><div class="shai-kb-search"><form class="shai-kb-form" data-form="search"><label for="shai_test_query">Query</label><div class="shai-kb-search-row"><input id="shai_test_query" type="search" name="question" maxlength="2000" required><button class="button">Search index</button></div>';
        if ( SHAI_Cloud::active() ) {
            echo '<p><label>Language <select name="language_filter"><option value="">All languages</option><option value="bn">Bengali</option><option value="en">English</option></select></label> <label>Content type <select name="content_type"><option value="">All types</option>';
            foreach ( SHAI_Index::types() as $type ) {
                $object = get_post_type_object( $type );
                printf( '<option value="%s">%s</option>', esc_attr( $type ), esc_html( $object->label ?? $type ) );
            }
            echo '</select></label></p>';
        }
        echo '</form><div class="shai-kb-results" aria-live="polite"></div></div><p class="shai-kb-status" role="status"></p></section>';
        echo '<section class="shai-section-audit"><h2>Article Section Audit</h2><form id="shai-audit-form"><label for="shai_audit_id">Article ID</label><div class="shai-kb-search-row"><input id="shai_audit_id" name="post_id" type="number" min="1" required><button class="button">Inspect indexed headings</button></div></form><div class="shai-audit-results" aria-live="polite"></div></section>';
    }

    private static function model() {
        $health = SHAI_Service::health_snapshot();
        if ( ! empty( $health['ok'] ) ) { echo '<p>Verified Worker hard caps: ' . (int) ( $health['max_output_tokens'] ?? 0 ) . ' completion tokens · ' . (int) ( $health['timeout_ms'] ?? 0 ) . ' ms</p>'; }
        echo '<p>Current WordPress inference budget: ' . (int) SHAI_Config::get( 'timeout' ) . ' seconds. Maximum end-to-end inference window: 40 seconds. Existing saved timeouts are preserved.</p>';
        self::begin( 'model' );
        echo '<div class="shai-control-grid"><div class="shai-control"><label for="shai_worker_url">Worker HTTPS /chat URL</label><input id="shai_worker_url" name="worker_url" type="url" required value="' . esc_attr( get_option( 'shongshoy_ai_worker_url', Shongshoy_AI::DEFAULT_WORKER_URL ) ) . '"></div><div class="shai-control"><label for="shai_api_secret">API secret · blank keeps saved value</label><input id="shai_api_secret" type="password" name="api_secret" autocomplete="new-password" value=""></div>';
        self::field( 'model', 'Text model', SHAI_Models::choices() );
        self::field( 'fallback_model', 'Cloudflare fallback model', array( '' => 'Disabled' ) + SHAI_Models::choices() );
        self::field( 'allow_paid_models', 'Permit models requiring paid Cloudflare access', 'checkbox' );
        self::field('reasoning_effort','GPT reasoning effort',array('low'=>'Low','medium'=>'Medium','high'=>'High'));
        self::field('gpt_token_budget','GPT total tokens (answer + reasoning)', 'number',1024,16384);
        self::field( 'answer_style', 'Default answer style', array( 'auto' => 'Auto · adapt to the question', 'concise' => 'Short', 'balanced' => 'Balanced (Auto in chat)', 'detailed' => 'Research' ) );
        self::field( 'timeout', 'Inference timeout · seconds', 'number', 5, 40 );
        self::field( 'output_tokens', 'Completion tokens · subject to Worker hard cap', 'number', 128, 2048 );
        self::field( 'temperature', 'Temperature', 'number', 0, 1, 0.05 );
        self::field( 'retry_once', 'Allow one quota-counted retry for missing citations or incomplete output', 'checkbox' );
        echo '</div><h2>Optional free APIs</h2>';
        echo '<p>External services are off by default. Keep the primary model on Cloudflare. Add keys only in Worker Secrets. Set ENABLE_EXTERNAL_AI=true and confirm your free plan before enabling any service. Every external question requires a separate opt-in. The external service receives the current question and public excerpts, without chat history. Review its terms, privacy settings and billing limits first.</p>';
        echo '<div class="shai-control-grid">';
        self::field( 'allow_external_ai', 'Enable per-question external model selection', 'checkbox' );
        self::field( 'enable_openrouter', 'OpenRouter · free only (NVIDIA, Free Router, Gemma and GLM)', 'checkbox' );
        self::field( 'enable_groq', 'Groq · GPT-OSS 120B and Qwen 3.8 27B · free project only', 'checkbox' );
        self::field( 'external_members', 'Also offer to signed-in readers with chat access (otherwise administrators only)', 'checkbox' );
        echo '</div><p>Save, then click <strong>Check Worker connectivity</strong> to refresh available models. The Groq switch also requires GROQ_FREE_PLAN_CONFIRMED=true in the Worker. No guest access or automatic external failover.</p>';
        echo '<p>Chat Worker: <strong>' . esc_html( ! empty( $health['dialogue_v2'] ) ? ( ( $health['release'] ?? '' ) ?: 'v2' ) . ' · Auto ready' : 'Legacy mode or connectivity check needed' ) . '</strong></p>';
        if ( SHAI_Config::get( 'allow_external_ai' ) ) {
            $models = SHAI_Providers::available();
            echo '<p>Available external choices: ' . esc_html( $models ? implode( ', ', $models ) : 'None. Check the Worker release, secrets, switches and connectivity.' ) . '</p>';
        }
        echo '<h2>Prompt extensions</h2>';
        echo '<p>Each extension allows 2,000 UTF-8 bytes. The Worker already includes Bengali editorial guidance.</p><div class="shai-control-grid">';
        foreach ( array( 'system_prompt' => 'Editorial instructions', 'rag_prompt' => 'RAG instructions', 'bn_prompt' => 'Bengali response instructions', 'en_prompt' => 'English response instructions' ) as $key => $label ) { self::field( $key, $label, 'textarea' ); }
        echo '</div>'; self::end(); self::buttons( array( 'test' => 'Test selected model', 'health' => 'Check Worker connectivity' ) );
        echo '<h2>Model rates · USD</h2><div class="shai-table-scroll"><table class="widefat striped"><thead><tr><th>Model</th><th>Input / 1M tokens</th><th>Output / 1M tokens</th><th>1,000 questions estimate</th><th>Access</th></tr></thead><tbody>';
        foreach ( SHAI_Models::all() as $id => $model ) {
            $url=strpos($model['page'],'https://')===0?$model['page']:'https://developers.cloudflare.com/workers-ai/models/'.$model['page'].'/';
            $access=strpos($id,'openai/')===0?'AI Gateway billing or default stored OpenAI key':($model['paid']?'Paid plan or prepaid credits':'Standard free allocation may apply');
            echo '<tr><td><a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html($model['name']).'</a></td><td>$'.esc_html(number_format($model['input'],4)).'</td><td>$'.esc_html(number_format($model['output'],4)).'</td><td>$'.esc_html(number_format(1000*SHAI_Models::estimate($id,4000,600),2)).'</td><td>'.esc_html($access).'</td></tr>';
        }
        echo '</tbody></table></div><p class="description">Rates checked ' . esc_html( SHAI_Models::CHECKED ) . '. Estimate: 4,000 input + 600 output tokens per question, before any free allocation; excludes cached-token discounts, retries, reasoning-token variation, taxes and plan charges. Not a bill or spending cap.</p>';
        echo '<p><a href="https://developers.cloudflare.com/ai-gateway/features/unified-billing/" target="_blank" rel="noopener noreferrer">GPT billing setup</a>: configure AI_GATEWAY_ID on the Worker, then Unified Billing credits or a default stored OpenAI key on that gateway. Workers Paid alone does not include GPT usage. High reasoning can exceed the current hosting timeout. Temperature and legacy completion-token settings apply only to Workers AI models; GPT uses its separate total-token budget. Fallback is disabled by default. Choosing an approved fallback allows a single additional quota-counted attempt for specified provider errors in Cloudflare mode.</p>';
    }

    private static function chat() {
        self::begin( 'chat' );
        echo '<div class="shai-control-grid">';
        self::field( 'available', 'AI chat enabled', 'checkbox' );
        self::field( 'width', 'Widget width · px', 'number', 300, 640 ); self::field( 'height', 'Widget height · px', 'number', 360, 800 );
        self::field( 'theme', 'Presentation', array( 'light' => 'Light', 'dark' => 'Dark', 'auto' => 'System' ) );
        self::field( 'citation_style', 'Source presentation', array( 'expanded' => 'Title, heading and excerpt', 'compact' => 'Compact titles' ) );
        echo '<div class="shai-control"><label for="shai_launcher_position">Launcher position</label><select id="shai_launcher_position" name="launcher_position"><option value="right" ' . selected( get_option( 'shongshoy_ai_launcher_position', 'right' ), 'right', false ) . '>Bottom right</option><option value="left" ' . selected( get_option( 'shongshoy_ai_launcher_position' ), 'left', false ) . '>Bottom left</option></select></div></div>';
        SHAI_Appearance::fields();
        echo '<div class="shai-control-grid">';
        foreach ( array( 'notice_bn' => 'Availability notice · বাংলা', 'notice_en' => 'Availability notice · English', 'login_bn' => 'Login prompt · বাংলা', 'login_en' => 'Login prompt · English', 'related_bn' => 'Related article label · বাংলা', 'related_en' => 'Related article label · English' ) as $key => $label ) { self::field( $key, $label, 'text' ); }
        echo '</div>'; self::end();
    }

    private static function privacy() {
        self::begin( 'privacy' ); echo '<div class="shai-control-grid">';
        self::field( 'session_minutes', 'Conversation inactivity expiration · minutes', 'number', 5, 60 );
        self::field( 'counter_days', 'Usage-counter retention · days', 'number', 1, 7 );
        self::field( 'log_days', 'Diagnostic retention · days', 'number', 1, 30 );
        self::field( 'statistics', 'Anonymized operational statistics', 'checkbox' );
        echo '</div>'; self::end();
        self::buttons( array( 'expired' => 'Clear expired metadata', 'clear_logs' => 'Clear diagnostics' ) );
        echo '<p>Public privacy notice: questions, bounded temporary conversation context and matching public excerpts are sent to the configured Cloudflare Worker. Optional external APIs receive only the current question and selected public passages after explicit per-question approval. Conversations expire after inactivity. Diagnostics do not contain chat text.</p>';
        $review = SHAI_Consent::bootstrap();
        echo '<h2>Optional AI review permission</h2><p>Separate review permission: ' . ( $review['available'] ? 'available' : 'disabled' ) . '. Independent of the cookie plugin version, separate from analytics and cookie acceptance, defaults off, and also requires permission for each text submission. The optional Pressidium 1.9.2 settings link is an enhancement only. Normal chat does not require review permission.</p>';
        echo '<p><a href="' . esc_url( home_url( '/#shai-review-settings' ) ) . '">Manage my review permission</a> · <a href="' . esc_url( admin_url( 'admin.php?page=pressidium-cookie-consent' ) ) . '">Pressidium settings</a></p>';
    }

    public static function report() {
        global $wpdb;
        $tables = array();
        foreach ( SHAI_Cloud::legacy_allowed() ? array( 'articles', 'chunks', 'terms', 'queue' ) : array() as $name ) {
            $table = SHAI_Index::table( $name );
            $tables[ $name ] = SHAI_Schema::verify($name,$table);
        }
        foreach ( array( 'counters', 'leases', 'events', 'daily', 'builds', 'stage', 'stage_terms', 'index_errors' ) as $name ) {
            if ( ! SHAI_Cloud::legacy_allowed() && in_array( $name, array( 'builds', 'stage', 'stage_terms', 'index_errors' ), true ) ) { continue; }
            $table = SHAI_Runtime::table( $name );
            $tables[ $name ] = SHAI_Schema::verify($name,$table);
        }
        $feedback = SHAI_Quality::table();
        $tables['feedback'] = SHAI_Schema::verify('feedback',$feedback);
        $tables['review_log']=SHAI_Schema::verify('review_log',SHAI_Review_Log::table());
        $index = SHAI_Index::status();
        return array(
            'plugin' => Shongshoy_AI::VERSION, 'php' => PHP_VERSION, 'wordpress' => get_bloginfo( 'version' ),
            'ajax' => 'Authorized diagnostic request reached WordPress', 'worker' => SHAI_Service::health_snapshot(),
            'last_success' => get_option( 'shai_last_success', array() ), 'last_failure' => get_option( 'shai_last_failure', array() ),
            'current_inference_verified' => ( get_option( 'shai_last_success', array() )['config'] ?? '' ) === SHAI_Service::connection_fingerprint(),
            'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON, 'next_index_tick' => wp_next_scheduled( SHAI_Index::TICK ),
            'next_housekeeping_tick' => wp_next_scheduled( 'shai_runtime_cleanup' ),
            'index' => array_intersect_key( $index, array_flip( array( 'phase', 'paused', 'discovered', 'articles', 'chunks', 'pending', 'pending_due', 'pending_delayed', 'next_retry', 'failed', 'percent', 'last_batch', 'building', 'failure_details' ) ) ),
            'tables' => $tables, 'runtime_schema' => (int) get_option( 'shai_runtime_schema' ),
            'guest_client_address'=>SHAI_Client_IP::diagnostic(),
            'daily_usage' => SHAI_Runtime::usage(), 'daily_limit' => (int) get_option( 'shongshoy_ai_global_limit', 50 ),
            'statistics_enabled' => (bool) SHAI_Config::get( 'statistics' ),
            'accounting' => SHAI_Runtime::accounting(), 'quality_schema' => (int) get_option( 'shai_quality_schema' ),
            'selected_model' => SHAI_Config::get( 'model' ), 'answer_style' => SHAI_Config::get( 'answer_style' ), 'paid_models_permitted' => (bool) SHAI_Config::get( 'allow_paid_models' ), 'model_rates_checked' => SHAI_Models::CHECKED,
            'review_consent' => array( 'available' => SHAI_Consent::available(), 'mode' => 'separate-purpose', 'policy' => SHAI_Consent::policy() ),
            'today' => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . SHAI_Runtime::table( 'daily' ) . ' WHERE day=%s', wp_date( 'Ymd' ) ), ARRAY_A ) ?: array(),
            'events' => $wpdb->get_results( 'SELECT * FROM ' . SHAI_Runtime::table( 'events' ) . ' ORDER BY stamp DESC LIMIT 30', ARRAY_A ),
        );
    }

    private static function diagnostics() {
        self::buttons( array( 'diagnostics' => 'Run Diagnostics', 'test' => 'Test AI Connection', 'copy' => 'Copy Sanitized Report', 'clear_logs' => 'Clear Diagnostic Logs' ) );
        echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shai_diagnostics_download' ), 'shai_diagnostics_download' ) ) . '">Download Sanitized Report</a></p>';
        echo '<pre class="shai-health-report">' . esc_html( wp_json_encode( self::report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Insufficient permissions.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'shai_dashboard_save' );
        $group = sanitize_key( is_string( $_POST['group'] ?? '' ) ? $_POST['group'] : '' );
        if ( ! isset( self::PAGES[ $group ] ) && 'user' !== $group ) { wp_die( 'Unknown settings section.' ); }
        $result = true;
        if ( 'user' === $group ) {
            foreach ( array( 'user_id', 'mode', 'expires', 'user_limit' ) as $key ) { if ( isset( $_POST[ $key ] ) && ! is_scalar( $_POST[ $key ] ) ) { wp_die( 'Invalid user access input.', '', array( 'response' => 400 ) ); } }
            $result = SHAI_Access::save( absint( $_POST['user_id'] ?? 0 ), sanitize_key( $_POST['mode'] ?? '' ), sanitize_text_field( wp_unslash( $_POST['expires'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['user_limit'] ?? '' ) ) );
        } else {
            if ( 'model' === $group ) {
                $old_connection = SHAI_Service::connection_fingerprint();
                $url = is_string( $_POST['worker_url'] ?? '' ) ? trim( wp_unslash( $_POST['worker_url'] ) ) : '';
                $parts = wp_parse_url( $url );
                if ( ! $parts || 'https' !== ( $parts['scheme'] ?? '' ) || '/chat' !== ( $parts['path'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ( $url !== get_option( 'shongshoy_ai_worker_url' ) && ! wp_http_validate_url( $url ) ) ) { wp_die( 'Invalid HTTPS Worker /chat URL.', '', array( 'response' => 400 ) ); }
                $secret = is_string( $_POST['api_secret'] ?? '' ) ? trim( wp_unslash( $_POST['api_secret'] ) ) : '';
                if ( $secret && ( strlen( $secret ) < 32 || strlen( $secret ) > 256 || preg_match( '/\s/', $secret ) ) ) { wp_die( 'Secret must contain 32–256 non-whitespace characters.' ); }
            }
            $result = SHAI_Config::save( is_array( $_POST['config'] ?? null ) ? wp_unslash( $_POST['config'] ) : array() );
            if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) ); }
            if ( 'model' === $group ) {
                update_option( 'shongshoy_ai_worker_url', esc_url_raw( $url ), false );
                if ( $secret ) { update_option( 'shongshoy_ai_api_secret', $secret, false ); }
                if ( $old_connection !== SHAI_Service::connection_fingerprint() ) { delete_option( 'shai_worker_health' ); }
            }
            if ( 'usage' === $group ) {
                foreach ( array( 'user_limit', 'global_limit' ) as $key ) { if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) { update_option( 'shongshoy_ai_' . $key, max( 1, min( $key==='global_limit'?SHAI_Config::MAX_SITE_REQUESTS:10000, (int) $_POST[ $key ] ) ), false ); } }
            }
            if ( 'chat' === $group ) {
                if ( is_array( $_POST['appearance'] ?? null ) ) { SHAI_Appearance::save( wp_unslash( $_POST['appearance'] ) ); }
                if ( in_array( $_POST['launcher_position'] ?? '', array( 'left', 'right' ), true ) ) { update_option( 'shongshoy_ai_launcher_position', $_POST['launcher_position'], false ); }
            }
        }
        if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) ); }
        wp_safe_redirect( admin_url( 'admin.php?page=shongshoy-ai-' . ( 'user' === $group ? 'access' : $group ) . '&saved=1' ) ); exit;
    }

    public static function action() {
        SHAI_Service::guard( 'shai_dashboard', true );
        $command = sanitize_key( is_string( $_POST['command'] ?? '' ) ? $_POST['command'] : '' );
        if ( 'timeout30' === $command ) {
            $result = SHAI_Config::save( array( 'timeout' => 30 ) );
            wp_send_json_success( array( 'result' => array( 'ok' => ! is_wp_error( $result ), 'timeout_seconds' => (int) SHAI_Config::get( 'timeout' ) ), 'report' => self::report() ) );
        }
        if ( 'health' === $command || 'diagnostics' === $command ) {
            $health = SHAI_Service::health();
            wp_send_json_success( array( 'result' => $health, 'report' => self::report() ) );
        }
        if ( 'test' === $command ) {
            $health = SHAI_Service::health();
            if ( ! $health['ok'] ) { wp_send_json_success( array( 'result' => $health ) ); }
            $result = SHAI_Service::infer( array( 'question' => 'Reply with the single word OK.', 'language' => 'en' ) );
            wp_send_json_success( array( 'result' => is_wp_error( $result ) ? array( 'ok' => false, 'code' => $result->get_error_code() ) : array( 'ok' => true, 'inference_tested' => true, 'answer' => $result['answer'], 'diagnostic' => $result['diagnostic'] ), 'report' => self::report() ) );
        }
        global $wpdb;
        if ( 'clear_logs' === $command ) {
            $wpdb->query( 'DELETE FROM ' . SHAI_Runtime::table( 'events' ) );
            delete_option( 'shai_last_success' ); delete_option( 'shai_last_failure' ); delete_option( SHAI_Chat_State::DIAGNOSTIC );
            wp_send_json_success( array( 'result' => array( 'cleared' => true ) ) );
        }
        if ( 'expired' === $command ) {
            SHAI_Runtime::cleanup( true );
            if ( ! wp_using_ext_object_cache() ) {
                $prefix = $wpdb->esc_like( '_transient_timeout_shai_turn_' ) . '%';
                $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED)<%d LIMIT 1000", $prefix, time() ) );
                foreach ( $names as $name ) { delete_transient( substr( $name, strlen( '_transient_timeout_' ) ) ); }
            }
            wp_send_json_success( array( 'result' => array( 'expired_metadata_cleared' => true ) ) );
        }
        if ( 'report' === $command ) { wp_send_json_success( array( 'report' => self::report() ) ); }
        wp_send_json_error( array( 'message' => 'Unknown operation.' ), 400 );
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Insufficient permissions.', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'shai_diagnostics_download' );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="shongshoy-ai-diagnostics.json"' );
        echo wp_json_encode( self::report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); exit;
    }
}
