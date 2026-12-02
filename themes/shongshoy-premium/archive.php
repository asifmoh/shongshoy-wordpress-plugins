<?php
/**
 * The template for displaying Archive page.
 *
 * @package ColorMag
 *
 * @since   ColorMag 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ss_is_taxonomy_archive = is_category() || is_tag();

get_header();
?>
<div class="cm-row <?php echo $ss_is_taxonomy_archive ? 'ss-taxonomy-archive' : ''; ?>">
	<?php

	/**
	 * Hook: colormag_before_body_content.
	 */
	do_action( 'colormag_before_body_content' );
	?>
	<?php if ( $ss_is_taxonomy_archive ) : ?>
		<?php
		$ss_archive_labels     = array(
			'category_kicker' => shongshoy_premium_polylang_ui_text( 'taxonomy_category_kicker', 'বিষয়ভিত্তিক সংগ্রহ' ),
			'tag_kicker'      => shongshoy_premium_polylang_ui_text( 'taxonomy_tag_kicker', 'ট্যাগভিত্তিক সংগ্রহ' ),
			'category_intro'  => shongshoy_premium_polylang_ui_text( 'taxonomy_category_intro', 'এই বিষয়ের অধীনে প্রকাশিত লেখাগুলো একসাথে দেখুন।' ),
			'tag_intro'       => shongshoy_premium_polylang_ui_text( 'taxonomy_tag_intro', 'এই ট্যাগের অধীনে প্রকাশিত লেখাগুলো একসাথে দেখুন।' ),
			'read_more'       => shongshoy_premium_polylang_ui_text( 'read_more', 'পড়ুন' ),
			'empty'           => shongshoy_premium_polylang_ui_text( 'no_articles', 'এখনও এখানে কোনো লেখা প্রকাশিত হয়নি।' ),
		);
		$ss_archive_title       = single_term_title( '', false );
		$ss_archive_description = term_description();
		$ss_archive_kicker      = is_tag() ? $ss_archive_labels['tag_kicker'] : $ss_archive_labels['category_kicker'];
		$ss_archive_intro       = is_tag() ? $ss_archive_labels['tag_intro'] : $ss_archive_labels['category_intro'];
		?>

		<div id="cm-primary" class="cm-primary ss-taxonomy-primary">
			<header class="ss-archive-hero cm-page-header">
				<span class="ss-archive-kicker"><?php echo esc_html( $ss_archive_kicker ); ?></span>
				<h1><?php echo esc_html( $ss_archive_title ); ?></h1>
				<?php if ( $ss_archive_description ) : ?>
					<div class="ss-archive-intro"><?php echo wp_kses_post( $ss_archive_description ); ?></div>
				<?php else : ?>
					<p class="ss-archive-intro"><?php echo esc_html( $ss_archive_intro ); ?></p>
				<?php endif; ?>
			</header>

			<div class="ss-archive-grid">
				<?php if ( have_posts() ) : ?>
					<?php while ( have_posts() ) : the_post(); ?>
						<article id="post-<?php the_ID(); ?>" <?php post_class( 'ss-archive-card' ); ?>>
							<?php if ( has_post_thumbnail() ) : ?>
								<a class="ss-archive-card-image" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
									<?php the_post_thumbnail( 'colormag-featured-image', array( 'loading' => 'lazy' ) ); ?>
								</a>
							<?php endif; ?>
							<div class="ss-archive-card-body">
								<div class="ss-archive-meta">
									<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
									<span aria-hidden="true">·</span>
									<span><?php echo esc_html( get_the_author() ); ?></span>
								</div>
								<h2 class="ss-archive-card-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
								<p class="ss-archive-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 45 ) ); ?></p>
								<a class="ss-archive-read-more" href="<?php the_permalink(); ?>">
									<?php echo esc_html( $ss_archive_labels['read_more'] ); ?> <span aria-hidden="true">→</span>
								</a>
							</div>
						</article>
					<?php endwhile; ?>
				<?php else : ?>
					<p class="ss-archive-empty"><?php echo esc_html( $ss_archive_labels['empty'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( get_theme_mod( 'colormag_enable_pagination', 1 ) ) : ?>
				<div class="ss-archive-pagination"><?php colormag_pagination(); ?></div>
			<?php endif; ?>
		</div>

		<?php colormag_sidebar_select(); ?>
		<?php do_action( 'colormag_after_body_content' ); ?>
	</div>
	<?php get_footer(); ?>
	<?php return; ?>
	<?php endif; ?>

		<div id="cm-primary" class="cm-primary">

			<?php

			$grid_layout = 'layout-2';

			$style = 'cm-layout-2-style-1';

			$col = 'col-2';

			/**
			 * Functions hooked into colormag_action_archive_header action.
			 *
			 * @hooked colormag_archive_header - 10
			 */
			do_action( 'colormag_action_archive_header' );

			$pagination_enable = get_theme_mod( 'colormag_enable_pagination', 1 );
			$pagination_type   = get_theme_mod( 'colormag_pagination_type', 'default' );
			?>

			<div class="cm-posts <?php echo esc_attr( 'cm-' . $grid_layout . ' ' . $style . ' ' . $col ); ?>" >
				<?php
				if ( have_posts() ) :

					/**
					 * Hook: colormag_before_archive_page_loop.
					 */
					do_action( 'colormag_before_archive_page_loop' );
					?>
						<?php
						while ( have_posts() ) :
							the_post();

							/**
							 * Include the Post-Type-specific template for the content.
							 * If you want to override this in a child theme, then include a file
							 * called content-___.php (where ___ is the Post Type name) and that will be used instead.
							 */
							get_template_part( 'template-parts/content', 'archive' );
						endwhile;
						?>

					<?php
					/**
					 * Hook: colormag_after_archive_page_loop.
					 */
					do_action( 'colormag_after_archive_page_loop' );

				else :
					if ( true === apply_filters( 'colormag_archive_page_no_results_filter', true ) ) {
						get_template_part( 'template-parts/no-results', 'archive' );
					}
				endif; // if ( have_posts() ) :
				?>
			</div><!-- .cm-posts -->

			<?php
			if ( 1 == $pagination_enable ) :
				colormag_pagination();
			endif;
			?>
		</div><!-- #cm-primary -->

	<?php

	colormag_sidebar_select();

	/**
	 * Hook: colormag_after_body_content.
	 */
	do_action( 'colormag_after_body_content' );
	?>

</div>

<?php
get_footer();
