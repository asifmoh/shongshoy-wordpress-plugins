<?php
/**
 * Public author archive with the Shongshoy profile layout.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

$ss_author = ss_theme_author_profile();
if ( empty( $ss_author ) ) {
	get_template_part( 'archive' );
	return;
}

$ss_author_name  = $ss_author['name'];
$ss_author_bio   = $ss_author['bio'];
$ss_author_label = ss_theme_author_ui( 'author_kicker', 'Author profile' );
$ss_author_intro = ss_theme_author_ui( 'author_intro', 'Published work, biography and areas of interest.' );
$ss_author_posts = ss_theme_author_ui( 'author_articles', 'Articles by this author' );

get_header();
?>
<div class="cm-row ss-author-archive">
	<?php do_action( 'colormag_before_body_content' ); ?>

	<div id="cm-primary" class="cm-primary ss-author-primary">
		<header class="ss-author-hero cm-page-header">
			<div class="ss-author-hero-media">
				<?php echo get_avatar( $ss_author['id'], 112, '', $ss_author_name, array( 'class' => array( 'ss-author-avatar' ) ) ); ?>
			</div>
			<div class="ss-author-hero-content">
				<span class="ss-author-kicker"><?php echo esc_html( $ss_author_label ); ?></span>
				<h1><?php echo esc_html( $ss_author_name ); ?></h1>
				<?php if ( $ss_author_bio ) : ?>
					<div class="ss-author-bio"><?php echo wp_kses_post( wpautop( $ss_author_bio ) ); ?></div>
				<?php else : ?>
					<p class="ss-author-bio"><?php echo esc_html( $ss_author_intro ); ?></p>
				<?php endif; ?>

				<ul class="ss-author-facts" aria-label="<?php echo esc_attr( $ss_author_label ); ?>">
					<?php if ( $ss_author['country'] ) : ?>
						<li><strong><?php echo esc_html( ss_theme_author_ui( 'author_country', 'Country' ) ); ?>:</strong> <?php echo esc_html( $ss_author['country'] ); ?></li>
					<?php endif; ?>
					<?php if ( $ss_author['profession'] ) : ?>
						<li><strong><?php echo esc_html( ss_theme_author_ui( 'author_profession', 'Profession / identity' ) ); ?>:</strong> <?php echo esc_html( $ss_author['profession'] ); ?></li>
					<?php endif; ?>
					<?php if ( $ss_author['website'] ) : ?>
						<li><strong><?php echo esc_html( ss_theme_author_ui( 'author_website', 'Website' ) ); ?>:</strong> <a href="<?php echo esc_url( $ss_author['website'] ); ?>" rel="me noopener" target="_blank"><?php echo esc_html( wp_parse_url( $ss_author['website'], PHP_URL_HOST ) ); ?></a></li>
					<?php endif; ?>
				</ul>

				<?php if ( ! empty( $ss_author['topics'] ) ) : ?>
					<ul class="ss-author-topics" aria-label="<?php echo esc_attr( ss_theme_author_ui( 'author_topics', 'Areas of interest' ) ); ?>">
						<?php foreach ( $ss_author['topics'] as $ss_topic ) : ?>
							<li class="ss-author-topic"><?php echo esc_html( $ss_topic ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<ul class="ss-author-stats" aria-label="<?php echo esc_attr( $ss_author_posts ); ?>">
					<li class="ss-author-stat"><strong><?php echo esc_html( number_format_i18n( $ss_author['articles'] ) ); ?></strong><span><?php echo esc_html( ss_theme_author_ui( 'profile_articles', 'Articles' ) ); ?></span></li>
					<?php if ( $ss_author['opinions'] > 0 ) : ?>
						<li class="ss-author-stat"><strong><?php echo esc_html( number_format_i18n( $ss_author['opinions'] ) ); ?></strong><span><?php echo esc_html( ss_theme_author_ui( 'profile_opinions', 'Opinions' ) ); ?></span></li>
					<?php endif; ?>
				</ul>
			</div>
		</header>

		<h2 class="ss-author-section-title"><?php echo esc_html( $ss_author_posts ); ?></h2>
		<div class="ss-author-grid">
			<?php if ( have_posts() ) : ?>
				<?php while ( have_posts() ) : the_post(); ?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'ss-author-card' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<a class="ss-author-card-image" href="<?php the_permalink(); ?>" aria-label="<?php the_title_attribute(); ?>">
								<?php the_post_thumbnail( 'colormag-featured-image', array( 'loading' => 'lazy' ) ); ?>
							</a>
						<?php endif; ?>
						<div class="ss-author-card-body">
							<div class="ss-author-card-meta">
								<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
								<span aria-hidden="true">·</span>
								<span><?php echo esc_html( $ss_author_name ); ?></span>
							</div>
							<h3 class="ss-author-card-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
							<p class="ss-author-card-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 45 ) ); ?></p>
							<a class="ss-author-read-more" href="<?php the_permalink(); ?>">
								<?php echo esc_html( ss_theme_author_ui( 'read_more', 'Read more' ) ); ?> <span aria-hidden="true">→</span>
							</a>
						</div>
					</article>
				<?php endwhile; ?>
			<?php else : ?>
				<p class="ss-author-empty"><?php echo esc_html( ss_theme_author_ui( 'author_empty', 'No published articles were found for this author.' ) ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( get_theme_mod( 'colormag_enable_pagination', 1 ) ) : ?>
			<div class="ss-author-pagination" aria-label="<?php echo esc_attr( ss_theme_author_ui( 'author_articles', 'Articles by this author' ) ); ?>">
				<?php the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => '←', 'next_text' => '→' ) ); ?>
			</div>
		<?php endif; ?>
	</div>

	<?php colormag_sidebar_select(); ?>
	<?php do_action( 'colormag_after_body_content' ); ?>
</div>
<?php get_footer(); ?>
