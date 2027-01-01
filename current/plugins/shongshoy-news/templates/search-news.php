<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$page_posts = is_array( $wp_query->posts ) ? $wp_query->posts : array();
$page_ids   = wp_list_pluck( $page_posts, 'ID' );
?>
<main id="ssn-main" class="<?php echo esc_attr( ssnr_newsroom_classes( array( 'ssn-search-news' ) ) ); ?>">
    <div id="cm-content" class="cm-content">
        <div class="cm-container">
            <div class="ssn-shell">
                <?php ssnr_render_masthead(); ?>

                <div class="<?php echo esc_attr( ssnr_content_grid_class() ); ?>">
                    <div id="cm-primary" class="cm-primary ssn-primary">
                        <header class="ssn-page-header">
                            <p class="ssn-page-header__eyebrow"><?php esc_html_e( 'সংবাদ অনুসন্ধান', 'shongshoy-newsroom' ); ?></p>
                            <h2><?php printf( esc_html__( '“%s” এর ফলাফল', 'shongshoy-newsroom' ), esc_html( get_search_query() ) ); ?></h2>
                            <div class="ssn-page-search"><?php ssnr_render_search_form( 'results' ); ?></div>
                        </header>

                        <?php if ( $page_posts ) : ?>
                            <div class="ssn-list ssn-list--search">
                                <?php foreach ( $page_posts as $news_post ) : ?><?php ssnr_render_news_card( $news_post, 'list', 3 ); ?><?php endforeach; ?>
                            </div>
                            <?php if ( $wp_query->max_num_pages > 1 ) : ?><div class="ssn-pagination"><?php ssnr_render_pagination(); ?></div><?php endif; ?>
                        <?php else : ?>
                            <section class="ssn-empty-state"><h2><?php esc_html_e( 'কোনো সংবাদ পাওয়া যায়নি', 'shongshoy-newsroom' ); ?></h2><p><?php esc_html_e( 'অন্য শব্দ দিয়ে আবার অনুসন্ধান করুন।', 'shongshoy-newsroom' ); ?></p></section>
                        <?php endif; ?>
                    </div>

                    <?php ssnr_render_news_sidebar( $page_ids ); ?>
                </div>
            </div>
        </div>
    </div>
</main>
<?php get_footer(); ?>
