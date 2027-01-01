<?php
/**
 * Single News template.
 *
 * This intentionally mirrors ColorMag's native single.php flow and delegates
 * the complete article markup to the active theme's content-single template.
 * The only deliberate difference is the dedicated News sidebar.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();
?>

<div class="cm-row">
    <?php
    /**
     * Hook: colormag_before_body_content.
     */
    do_action( 'colormag_before_body_content' );
    ?>

    <div id="cm-primary" class="cm-primary">
        <div class="cm-posts clearfix">
            <?php
            /**
             * Keep the same hook sequence used by the normal ColorMag single
             * post template so share/print and other theme integrations remain
             * in their original locations.
             */
            do_action( 'colormag_before_single_post_page_loop' );

            while ( have_posts() ) :
                the_post();

                // Child-theme override is loaded first, exactly as on posts.
                get_template_part( 'template-parts/content', 'single' );
            endwhile;

            do_action( 'colormag_after_single_post_page_loop' );
            ?>
        </div><!-- .cm-posts -->

        <?php
        if ( true === apply_filters( 'colormag_single_post_page_navigation_filter', true ) ) {
            get_template_part( 'navigation', 'single' );
        }

        if ( ! class_exists( 'Auto_Load_Next_Post' ) ) {
            /**
             * Normal ColorMag author box and related-post hooks.
             */
            do_action( 'colormag_action_after_single_post_content' );
        }

        do_action( 'colormag_before_comments_template' );
        do_action( 'colormag_action_comments' );
        do_action( 'colormag_after_comments_template' );
        ?>
    </div><!-- #cm-primary -->

    <?php ssnr_render_news_sidebar( array( get_queried_object_id() ), true ); ?>
</div><!-- .cm-row -->

<?php
/**
 * Hook: colormag_after_body_content.
 */
do_action( 'colormag_after_body_content' );

get_footer();
