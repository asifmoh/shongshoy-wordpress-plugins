<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$term       = get_queried_object();
$page_posts = is_array( $wp_query->posts ) ? $wp_query->posts : array();
$page_ids   = wp_list_pluck( $page_posts, 'ID' );
?>
<main id="ssn-main" class="<?php echo esc_attr( ssnr_newsroom_classes( array( 'ssn-taxonomy-news' ) ) ); ?>">
    <div id="cm-content" class="cm-content">
        <div class="cm-container">
            <div class="ssn-shell">
                <?php ssnr_render_masthead( $term instanceof WP_Term && 'ssn_topic' === $term->taxonomy ? $term->term_id : 0 ); ?>

                <div class="<?php echo esc_attr( ssnr_content_grid_class() ); ?>">
                    <div id="cm-primary" class="cm-primary ssn-primary">
                        <header class="ssn-page-header">
                            <p class="ssn-page-header__eyebrow"><?php echo esc_html( $term instanceof WP_Term && 'ssn_region' === $term->taxonomy ? __( 'অঞ্চল', 'shongshoy-newsroom' ) : __( 'সংবাদের বিষয়', 'shongshoy-newsroom' ) ); ?></p>
                            <h2><?php single_term_title(); ?></h2>
                            <?php if ( term_description() ) : ?><div class="ssn-page-header__description"><?php echo wp_kses_post( term_description() ); ?></div><?php endif; ?>
                        </header>

                        <?php if ( $page_posts ) : ?>
                            <div class="ssn-grid ssn-grid--archive">
                                <?php foreach ( $page_posts as $news_post ) : ?><?php ssnr_render_news_card( $news_post, 'grid', 3 ); ?><?php endforeach; ?>
                            </div>
                            <?php if ( $wp_query->max_num_pages > 1 ) : ?><div class="ssn-pagination"><?php ssnr_render_pagination(); ?></div><?php endif; ?>
                        <?php else : ?>
                            <section class="ssn-empty-state"><h2><?php esc_html_e( 'এই বিভাগে কোনো সংবাদ নেই', 'shongshoy-newsroom' ); ?></h2><p><a href="<?php echo esc_url( ssnr_news_archive_url() ); ?>"><?php esc_html_e( 'সকল সংবাদ দেখুন', 'shongshoy-newsroom' ); ?></a></p></section>
                        <?php endif; ?>
                    </div>

                    <?php ssnr_render_news_sidebar( $page_ids ); ?>
                </div>
            </div>
        </div>
    </div>
</main>
<?php get_footer(); ?>
