<?php
defined( 'ABSPATH' ) || exit;
get_header();
?>
<div class="sj-layout">
<main class="sj-main">
	<?php while ( have_posts() ) : the_post(); ?>
		<article <?php post_class( 'sj-article' ); ?> id="post-<?php the_ID(); ?>">
			<header class="sj-intro">
				<?php if ( is_single() ) { shongshoy_topics(); } ?>
				<h1><?php echo esc_html( shongshoy_title() ); ?></h1>
				<?php if ( is_single() ) { shongshoy_byline(); } ?>
			</header>
			<?php if ( get_theme_mod( 'shongshoy_show_cover', true ) && ! post_password_required() ) {
				the_post_thumbnail( 'large', array( 'class' => 'sj-cover', 'fetchpriority' => 'high', 'loading' => 'eager', 'sizes' => '(max-width: 900px) 100vw, 850px' ) );
			} ?>
			<?php shongshoy_reader_tools(); ?>
			<div class="entry-content" id="sj-text"><?php the_content(); wp_link_pages(); ?></div>
			<?php if ( function_exists( 'ss_ed_footer' ) ) ss_ed_footer( get_post() ); ?>
            <?php the_tags( '<div class="sj-tags">', ' ', '</div>' ); ?>
			<?php edit_post_link(); ?>
		</article>
		<?php shongshoy_author_box(); ?>
		<?php if ( is_single() ) { the_post_navigation( array(
			'prev_text' => '<small>← ' . esc_html( shongshoy_pwa_label( 'আগের লেখা', 'Previous' ) ) . '</small> %title',
			'next_text' => '<small>' . esc_html( shongshoy_pwa_label( 'পরের লেখা', 'Next' ) ) . ' →</small> %title',
		) ); } ?>
		<?php if ( comments_open() || get_comments_number() ) { comments_template(); } ?>
	<?php endwhile; ?>
</main>
<?php if ( get_theme_mod( 'shongshoy_show_rail', true ) ) { get_sidebar(); } ?>
</div>
<?php get_footer(); ?>
