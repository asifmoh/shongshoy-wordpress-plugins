<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_Admin {
    public static function init() {
        add_action( 'load-settings_page_shongshoy-ai', array( __CLASS__, 'setup' ) );
        add_action( 'wp_ajax_shai_knowledgebase', array( __CLASS__, 'request' ) );
        add_action( 'wp_ajax_nopriv_shai_knowledgebase', array( __CLASS__, 'request' ) );
    }

    public static function setup() {
        if ( current_user_can( 'manage_options' ) ) {
            $result = SHAI_Index::setup();
            if ( is_wp_error( $result ) ) {
                add_action( 'admin_notices', static function () use ( $result ) {
                    printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $result->get_error_message() ) );
                } );
            }
        }
    }

    public static function request() {
        nocache_headers();
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'shai_knowledgebase', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Permission or security check failed.' ), 403 );
        }
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( array( 'message' => 'Method not allowed.' ), 405 );
        }
        $command = isset( $_POST['command'] ) && is_string( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
        $result = true;
        if ( SHAI_Cloud::active() && ! in_array( $command, array( 'limits', 'search', 'inspect', 'status' ), true ) ) {
            wp_send_json_error( array( 'message' => 'Manage synchronized content in Cloudflare Migration.' ), 400 );
        }
        switch ( $command ) {
            case 'pause':
                $result = SHAI_Config::save( array( 'paused' => 1 ) );
                break;
            case 'single':
                $id = absint( $_POST['post_id'] ?? 0 );
                if ( ! $id || ! get_post( $id ) ) { wp_send_json_error( array( 'message' => 'Article ID was not found.' ), 400 ); }
                SHAI_Index::enqueue( $id );
                $forced = (array) get_option( 'shai_force_posts', array() );
                $forced[ $id ] = true;
                update_option( 'shai_force_posts', $forced, false );
                break;
            case 'retry':
                global $wpdb;
                $queue = SHAI_Index::table( 'queue' );
                $wpdb->query( $wpdb->prepare( "UPDATE $queue SET attempts=0,ready_at=0 WHERE attempts>=%d", SHAI_Index::MAX_TRIES ) );
                break;
            case 'status':
                break;
            case 'resume':
            case 'changed':
            case 'rebuild':
                if ( 'rebuild' === $command && 'REBUILD' !== ( $_POST['confirmation'] ?? '' ) ) { wp_send_json_error( array( 'message' => 'Type REBUILD to confirm. Live index rows are retained until replacements are ready.' ), 400 ); }
                SHAI_Config::save( array( 'paused' => 0 ) );
                $result = SHAI_Index::start( $command );
                break;
            case 'batch':
                $result = SHAI_Index::tick();
                break;
            case 'limits':
                $chunks = isset( $_POST['chunks'] ) && is_string( $_POST['chunks'] ) ? absint( wp_unslash( $_POST['chunks'] ) ) : 4;
                $bytes = isset( $_POST['bytes'] ) && is_string( $_POST['bytes'] ) ? absint( wp_unslash( $_POST['bytes'] ) ) : 12000;
                if ( $chunks < 1 || $chunks > 8 || $bytes < 4096 || $bytes > 20000 ) {
                    wp_send_json_error( array( 'message' => 'Choose 1 to 8 chunks and 4,096 to 20,000 context bytes.' ), 400 );
                }
                SHAI_Config::save( array( 'chunks' => $chunks, 'context_bytes' => $bytes ) );
                break;
            case 'search':
                $question = isset( $_POST['question'] ) && is_string( $_POST['question'] ) ? sanitize_textarea_field( wp_unslash( $_POST['question'] ) ) : '';
                if ( '' === trim( $question ) || strlen( $question ) > 4000 ) {
                    wp_send_json_error( array( 'message' => 'Enter a search query up to 4,000 bytes.' ), 400 );
                }
                $policy = array();
                if ( SHAI_Cloud::active() ) {
                    $policy['language_filter'] = is_string( $_POST['language_filter'] ?? null ) ? sanitize_key( wp_unslash( $_POST['language_filter'] ) ) : '';
                    $policy['post_type'] = is_string( $_POST['content_type'] ?? null ) ? sanitize_key( wp_unslash( $_POST['content_type'] ) ) : '';
                }
                $result = SHAI_Search::find( $question, null, null, $policy );
                if ( ! is_wp_error( $result ) ) {
                    wp_send_json_success( array( 'matches' => array_map( static function ( $row ) use ( $question ) {
                        return array(
                            'title' => $row['title'], 'url' => $row['url'], 'heading' => $row['heading'],
                            'score' => $row['score'], 'excerpt' => SHAI_Relevance::passage( $row['body'], $question, 560 ),
                            'post_id' => (int) $row['post_id'], 'chunk_id' => (int) $row['id'], 'ordinal' => (int) $row['ordinal'], 'body' => $row['body'], 'components' => $row['components'],
                            'language' => $row['language'], 'type' => $row['post_type'], 'reasons' => $row['reasons'] ?? array(),
                        );
                    }, $result ) ) );
                }
                break;
            case 'inspect':
                $raw_id = $_POST['post_id'] ?? '';
                $raw_page = $_POST['audit_page'] ?? '1';
                if ( ! is_scalar( $raw_id ) || ! is_scalar( $raw_page ) || ! ctype_digit( (string) $raw_id ) || ! ctype_digit( (string) $raw_page ) ) {
                    wp_send_json_error( array( 'message' => 'Choose a valid article ID and page.' ), 400 );
                }
                $result = self::article_sections( (int) $raw_id, (int) $raw_page );
                if ( ! is_wp_error( $result ) ) { wp_send_json_success( array( 'audit' => $result ) ); }
                break;
            default:
                wp_send_json_error( array( 'message' => 'Unknown knowledgebase action.' ), 400 );
        }
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ), 'shai_busy' === $result->get_error_code() ? 409 : 503 );
        }
        wp_send_json_success( array( 'status' => SHAI_Index::status(), 'limits' => SHAI_Search::limits() ) );
    }

    public static function article_sections( $id, $page = 1 ) {
        global $wpdb;
        if ( SHAI_Cloud::active() ) { return SHAI_Cloud_Evidence::audit( $id, $page ); }
        if ( ! SHAI_Index::ready() ) { return new WP_Error( 'shai_index', 'The knowledgebase has not been initialized.' ); }
        $post = $wpdb->get_row( $wpdb->prepare( "SELECT ID,post_title,post_status,post_password,post_type,post_modified_gmt,OCTET_LENGTH(post_content) AS source_bytes FROM {$wpdb->posts} WHERE ID=%d", $id ) );
        if ( ! $post || ! SHAI_Index::eligible( new WP_Post( $post ), SHAI_Index::types() ) ) {
            return new WP_Error( 'shai_article', 'No eligible published article with this ID.' );
        }
        $chunks = SHAI_Index::table( 'chunks' ); $articles = SHAI_Index::table( 'articles' );
        $summary = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS chunks,COUNT(DISTINCT heading) AS headings FROM $chunks WHERE post_id=%d", $id ), ARRAY_A );
        if ( $wpdb->last_error || ! $summary ) { return new WP_Error( 'shai_search', 'Could not read the article index.' ); }
        $indexed = $wpdb->get_row( $wpdb->prepare( "SELECT indexed_at,modified FROM $articles WHERE post_id=%d", $id ), ARRAY_A );
        if ( $wpdb->last_error ) { return new WP_Error( 'shai_search', 'Could not read the article index.' ); }
        $pages = max( 1, (int) ceil( (int) $summary['headings'] / 50 ) );
        $page = max( 1, min( $pages, $page ) );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT heading,COUNT(*) AS chunks,MIN(ordinal) AS first_chunk,MAX(ordinal) AS last_chunk FROM $chunks WHERE post_id=%d GROUP BY heading ORDER BY MIN(ordinal) LIMIT 50 OFFSET %d", $id, ( $page - 1 ) * 50 ), ARRAY_A );
        if ( $wpdb->last_error ) { return new WP_Error( 'shai_search', 'Could not read the article index.' ); }
        $pending = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . SHAI_Index::table( 'queue' ) . ' WHERE post_id=%d', $id ) );
        if ( $wpdb->last_error ) { return new WP_Error( 'shai_search', 'Could not read the article index.' ); }
        return array( 'post_id' => $id, 'title' => html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'chunks' => (int) $summary['chunks'], 'headings' => (int) $summary['headings'], 'rows' => $rows, 'page' => $page, 'pages' => $pages, 'pending' => $pending, 'indexed_at' => (int) ( $indexed['indexed_at'] ?? 0 ), 'stale' => ! $indexed || $indexed['modified'] !== $post->post_modified_gmt );
    }

    public static function render() {
        $limits = SHAI_Search::limits();
        ?>
        <section class="shai-kb" id="shai-kb" aria-labelledby="shai-kb-title" data-nonce="<?php echo esc_attr( wp_create_nonce( 'shai_knowledgebase' ) ); ?>">
            <h2 id="shai-kb-title">Knowledgebase</h2>
            <dl class="shai-kb-counts">
                <div><dt>Published articles</dt><dd data-stat="discovered">&mdash;</dd></div>
                <div><dt>Indexed articles</dt><dd data-stat="articles">&mdash;</dd></div>
                <div><dt>Indexed chunks</dt><dd data-stat="chunks">&mdash;</dd></div>
                <div><dt>Pending updates</dt><dd data-stat="pending">&mdash;</dd></div>
            </dl>
            <dl class="shai-kb-detail">
                <div><dt>Index status</dt><dd data-stat="phase">&mdash;</dd></div>
                <div><dt>Last index change</dt><dd data-stat="last_label">&mdash;</dd></div>
                <div><dt>Discovered post types</dt><dd data-stat="types">&mdash;</dd></div>
                <div><dt>Failed articles</dt><dd data-stat="failed">&mdash;</dd></div>
                <div><dt>Current article</dt><dd data-stat="current">&mdash;</dd></div>
            </dl>
            <progress class="shai-kb-progress" aria-label="Indexing progress" hidden></progress>
            <p class="shai-kb-error" hidden></p>
            <div class="shai-kb-actions">
                <button class="button button-primary" type="button" data-command="resume">Start / Resume indexing</button>
                <button class="button" type="button" data-command="changed">Index changed articles</button>
                <button class="button" type="button" data-command="rebuild">Rebuild index</button>
                <button class="button" type="button" data-command="batch">Run next batch</button>
                <button class="button" type="button" data-command="pause">Pause</button>
                <button class="button" type="button" data-command="retry">Retry failed articles</button>
            </div>
            <p class="shai-kb-status" role="status"></p>
            <div class="shai-single-index"><label for="shai_single_id">Article ID</label><input type="number" min="1" id="shai_single_id" /><button class="button" type="button" data-command="single">Reindex article</button></div>
            <div class="shai-settings-section">
                <h3>Retrieval limits</h3>
                <form class="shai-kb-form" data-form="limits">
                    <div class="shai-settings-limits">
                        <div><label for="shai_max_chunks">Maximum chunks</label><input id="shai_max_chunks" name="chunks" type="number" min="1" max="8" required value="<?php echo esc_attr( $limits['chunks'] ); ?>"></div>
                        <div><label for="shai_context_bytes">Context bytes</label><input id="shai_context_bytes" name="bytes" type="number" min="4096" max="20000" required value="<?php echo esc_attr( $limits['bytes'] ); ?>"></div>
                    </div>
                    <button type="submit" class="button">Save retrieval limits</button>
                </form>
            </div>
            <div class="shai-settings-section">
                <h3>Search test</h3>
                <div class="shai-kb-search">
                    <form class="shai-kb-form" data-form="search">
                        <label for="shai_test_query">Test query</label>
                        <div class="shai-kb-search-row">
                            <input id="shai_test_query" type="search" name="question" required maxlength="1000">
                            <button type="submit" class="button">Search index</button>
                        </div>
                    </form>
                    <div class="shai-kb-results" aria-live="polite"></div>
                </div>
            </div>
        </section>
        <?php
    }
}
