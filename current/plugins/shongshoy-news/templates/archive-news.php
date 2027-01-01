<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$paged      = max( 1, get_query_var( 'paged' ) );
$page_posts = is_array( $wp_query->posts ) ? $wp_query->posts : array();
$page_ids   = wp_list_pluck( $page_posts, 'ID' );
?>
<main id="ssn-main" class="<?php echo esc_attr( ssnr_newsroom_classes( array( 'ssn-archive-news' ) ) ); ?>">
    <div id="cm-content" class="cm-content">
        <div class="cm-container">
            <div class="ssn-shell">
                <?php ssnr_render_masthead(); ?>
                <?php if ( 1 === $paged ) : ?><?php ssnr_render_breaking_ticker(); ?><?php endif; ?>

                <div class="<?php echo esc_attr( ssnr_content_grid_class() ); ?>">
                    <div id="cm-primary" class="cm-primary ssn-primary">
                        <?php if ( $page_posts ) : ?>
                            <?php if ( 1 === $paged ) : ?>
                                <?php
                                $featured = array();
                                $regular  = array();
                                foreach ( $page_posts as $news_post ) {
                                    if ( count( $featured ) < 5 && get_post_meta( $news_post->ID, '_ssn_featured', true ) ) {
                                        $featured[] = $news_post;
                                    } else {
                                        $regular[] = $news_post;
                                    }
                                }
                                $ordered = array_merge( $featured, $regular );
                                $hero    = array_slice( $ordered, 0, 5 );
                                $latest  = array_slice( $ordered, 5 );
                                ?>

                                <?php if ( $hero ) : ?>
                                    <section class="ssn-hero" aria-label="<?php echo esc_attr__( 'প্রধান সংবাদ', 'shongshoy-newsroom' ); ?>">
                                        <div class="ssn-hero__lead"><?php ssnr_render_news_card( $hero[0], 'lead', 2 ); ?></div>
                                        <?php if ( count( $hero ) > 1 ) : ?>
                                            <div class="ssn-hero__stack">
                                                <?php foreach ( array_slice( $hero, 1 ) as $hero_post ) : ?><?php ssnr_render_news_card( $hero_post, 'compact', 3 ); ?><?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </section>
                                <?php endif; ?>

                                <?php if ( $latest ) : ?>
                                    <section class="ssn-section" aria-labelledby="ssn-latest-title">
                                        <div class="ssn-section-heading"><h2 id="ssn-latest-title"><?php esc_html_e( 'সর্বশেষ সংবাদ', 'shongshoy-newsroom' ); ?></h2></div>
                                        <div class="ssn-list">
                                            <?php foreach ( $latest as $latest_post ) : ?><?php ssnr_render_news_card( $latest_post, 'list', 3 ); ?><?php endforeach; ?>
                                        </div>
                                    </section>
                                <?php endif; ?>

                                <?php ssnr_render_topic_directory(); ?>
                            <?php else : ?>
                                <header class="ssn-page-header"><h2><?php printf( esc_html__( 'সর্বশেষ সংবাদ — পৃষ্ঠা %s', 'shongshoy-newsroom' ), esc_html( number_format_i18n( $paged ) ) ); ?></h2></header>
                                <div class="ssn-grid ssn-grid--archive">
                                    <?php foreach ( $page_posts as $news_post ) : ?><?php ssnr_render_news_card( $news_post, 'grid', 3 ); ?><?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ( $wp_query->max_num_pages > 1 ) : ?><div class="ssn-pagination"><?php ssnr_render_pagination(); ?></div><?php endif; ?>
                        <?php else : ?>
                            <section class="ssn-empty-state"><h2><?php esc_html_e( 'কোনো সংবাদ পাওয়া যায়নি', 'shongshoy-newsroom' ); ?></h2><p><?php esc_html_e( 'প্রকাশিত সংবাদ পাওয়া গেলে এখানে দেখা যাবে।', 'shongshoy-newsroom' ); ?></p></section>
                        <?php endif; ?>
                    </div>

                    <?php ssnr_render_news_sidebar( $page_ids ); ?>
                </div>
            </div>
        </div>
    </div>
</main>
<?php get_footer(); ?>
