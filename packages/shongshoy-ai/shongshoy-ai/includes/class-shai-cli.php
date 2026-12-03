<?php
defined( 'ABSPATH' ) || exit;

final class SHAI_CLI {
    private static function check( $result ) {
        if ( is_wp_error( $result ) ) {
            WP_CLI::error( $result->get_error_message() );
        }
    }

    /**
     * Start or resume a changed-article scan.
     *
     * [--rebuild]
     * : Reindex each published article even if its fingerprint is unchanged.
     *
     * [--changed]
     * : Restart a scan and skip unchanged articles.
     */
    public function start( $args, $flags ) {
        self::check( SHAI_Runtime::setup() );
        SHAI_Config::save( array( 'paused' => 0 ) );
        self::check( SHAI_Index::setup() );
        self::check( SHAI_Index::start( isset( $flags['rebuild'] ) ? 'rebuild' : ( isset( $flags['changed'] ) ? 'changed' : 'resume' ) ) );
        WP_CLI::success( 'Index scan queued. WP-Cron or the run command will process small batches.' );
    }

    /**
     * Process due work in bounded batches.
     *
     * [--batches=<count>]
     * : Maximum number of batches in this invocation. Default: 25.
     */
    public function run( $args, $flags ) {
        self::check( SHAI_Runtime::setup() );
        self::check( SHAI_Index::setup() );
        if ( SHAI_Config::get( 'paused' ) ) { WP_CLI::warning( 'Indexing is paused. Run wp shongshoy-ai index resume first.' ); return; }
        $limit = max( 1, min( 500, (int) ( $flags['batches'] ?? 25 ) ) );
        $count = 0;
        while ( $count < $limit && SHAI_Index::work_due() ) {
            self::check( SHAI_Index::tick() );
            ++$count;
        }
        WP_CLI::log( 'Processed batches: ' . $count );
        $this->status();
    }

    /** Show index counts, checkpoint and errors. */
    public function status() {
        WP_CLI::log( wp_json_encode( SHAI_Index::status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
    }

    /** Pause automatic and manual batches. */
    public function pause() { SHAI_Config::save( array( 'paused' => 1 ) ); WP_CLI::success( 'Indexing paused.' ); }

    /** Resume without resetting an existing checkpoint. */
    public function resume() { SHAI_Config::save( array( 'paused' => 0 ) ); self::check( SHAI_Index::setup() ); WP_CLI::success( 'Indexing resumed.' ); }

    /**
     * Queue one article for reindexing.
     *
     * <id>
     * : WordPress article ID.
     */
    public function article( $args ) {
        self::check( SHAI_Runtime::setup() );
        $id = absint( $args[0] ?? 0 );
        if ( ! $id || ! get_post( $id ) ) { WP_CLI::error( 'Article not found.' ); }
        $forced = (array) get_option( 'shai_force_posts', array() ); $forced[ $id ] = true;
        update_option( 'shai_force_posts', $forced, false );
        SHAI_Index::enqueue( $id );
        WP_CLI::success( 'Article queued.' );
    }
}
