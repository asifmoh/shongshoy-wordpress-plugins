<?php
/**
 * Opinion archive: uses the Shongshoy Premium archive shell with a focused card grid.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="cm-row ss-opinion-archive">
	<?php do_action( 'colormag_before_body_content' ); ?>

	<div id="cm-primary" class="cm-primary">
		<header class="ss-opinion-hero cm-page-header">
			<span class="ss-opinion-kicker"><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_kicker', 'সংশয়ের মতামত' ) ); ?></span>
			<h1><?php post_type_archive_title(); ?></h1>
			<p><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_intro', 'লেখকের নিজস্ব মতামত, বিশ্লেষণ ও অবস্থানের পৃথক সংগ্রহ।' ) ); ?></p>
		</header>

		<div class="ss-opinion-grid">
			<?php if ( have_posts() ) : ?>
				<?php while ( have_posts() ) : the_post(); ?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'ss-opinion-card' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<a class="ss-opinion-card-image" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
								<?php the_post_thumbnail( 'colormag-featured-image', array( 'loading' => 'lazy' ) ); ?>
							</a>
						<?php endif; ?>
						<div class="ss-opinion-card-body">
							<div class="ss-opinion-meta">
								<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
								<span aria-hidden="true">·</span>
								<span><?php echo esc_html( get_the_author() ); ?></span>
							</div>
							<h2 class="ss-opinion-card-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
							<div class="ss-opinion-excerpt"><?php echo wp_kses_post( wpautop( wp_trim_words( get_the_excerpt(), 45 ) ) ); ?></div>
							<a class="ss-opinion-read-more" href="<?php the_permalink(); ?>"><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_read_more', 'পড়ুন' ) ); ?> <span aria-hidden="true">→</span></a>
						</div>
					</article>
				<?php endwhile; ?>
			<?php else : ?>
				<p class="ss-opinion-empty"><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_empty', 'এখনও কোনো মতামত প্রকাশিত হয়নি।' ) ); ?></p>
			<?php endif; ?>
		</div>

		<div class="ss-opinion-pagination">
			<?php the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => '← ' . shongshoy_premium_polylang_ui_text( 'opinion_previous', 'আগের' ), 'next_text' => shongshoy_premium_polylang_ui_text( 'opinion_next', 'পরের' ) . ' →' ) ); ?>
		</div>
	</div>

	<?php colormag_sidebar_select(); ?>
	<?php do_action( 'colormag_after_body_content' ); ?>
</div>
<?php get_footer(); ?>
