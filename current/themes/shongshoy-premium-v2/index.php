<?php
defined( 'ABSPATH' ) || exit;
get_header();
$shongshoy_featured = is_home() && ! is_paged() && get_theme_mod( 'shongshoy_show_lead', true );
?>
<div class="sj-layout">
<main class="sj-main">
	<?php if ( is_archive() ) : ?>
		<header class="sj-archive">
			<?php if ( is_author() && $shongshoy_profile = ss_theme_author_profile() ) : ?>
				<?php echo get_avatar( $shongshoy_profile['id'], 96 ); ?>
				<small><?php echo esc_html( ss_theme_author_ui( 'author_kicker', 'Author profile' ) ); ?></small>
				<h1><?php echo esc_html( $shongshoy_profile['name'] ); ?></h1>
				<?php if ( $shongshoy_profile['bio'] ) echo wp_kses_post( wpautop( $shongshoy_profile['bio'] ) ); ?>
				<div class="sj-author-info">
				<?php foreach ( array( 'profession', 'country' ) as $shongshoy_field ) {
					if ( $shongshoy_profile[ $shongshoy_field ] ) echo '<span>' . esc_html( $shongshoy_profile[ $shongshoy_field ] ) . '</span>';
				} ?>
				<?php if ( $shongshoy_profile['website'] ) : ?><a rel="me noopener" href="<?php echo esc_url( $shongshoy_profile['website'] ); ?>"><?php echo esc_html( wp_parse_url( $shongshoy_profile['website'], PHP_URL_HOST ) ); ?></a><?php endif; ?>
				<?php foreach ( array( 'articles', 'opinions' ) as $shongshoy_field ) {
					if ( $shongshoy_profile[ $shongshoy_field ] ) echo '<span>' . esc_html( shongshoy_local_number( $shongshoy_profile[ $shongshoy_field ] ) . ' ' . ss_theme_author_ui( 'profile_' . $shongshoy_field, $shongshoy_field ) ) . '</span>';
				} ?>
				</div>
				<?php if ( $shongshoy_profile['topics'] ) echo '<p>' . esc_html( implode( ' · ', $shongshoy_profile['topics'] ) ) . '</p>'; ?>
			<?php elseif ( is_post_type_archive( 'opinion' ) ) : ?>
				<small><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_kicker', 'Opinion' ) ); ?></small>
				<h1><?php post_type_archive_title(); ?></h1>
				<p><?php echo esc_html( shongshoy_premium_polylang_ui_text( 'opinion_intro' ) ); ?></p>
			<?php else : ?>
				<?php if ( is_category() || is_tag() ) : ?>
					<small><?php echo esc_html( shongshoy_premium_polylang_ui_text( is_category() ? 'taxonomy_category_kicker' : 'taxonomy_tag_kicker' ) ); ?></small>
					<h1><?php single_term_title(); ?></h1>
				<?php else : the_archive_title( '<h1>', '</h1>' ); endif; ?>
				<?php the_archive_description( '<div class="sj-description">', '</div>' ); ?>
			<?php endif; ?>
		</header>
	<?php elseif ( is_search() ) : ?>
		<h1 class="sj-heading"><?php esc_html_e( 'Search results', 'shongshoy-premium' ); ?> · <?php echo esc_html( get_search_query( false ) ); ?></h1>
		<?php get_search_form(); ?>
	<?php else : ?>
		<h1 class="screen-reader-text"><?php echo esc_html( wp_get_document_title() ); ?></h1>
	<?php endif; ?>
	<?php if ( have_posts() ) : ?>
		<?php if ( $shongshoy_featured ) : ?>
			<div class="sj-leads"><?php
			for ( $shongshoy_position = 0; $shongshoy_position < 5 && have_posts(); $shongshoy_position++ ) {
				the_post();
				get_template_part( 'template-parts/card', null, array( 'lead' => true, 'priority' => 0 === $shongshoy_position ) );
				if ( $GLOBALS['wp_query']->current_post + 1 >= $GLOBALS['wp_query']->post_count ) {
					break;
				}
			}
			?></div>
		<?php endif; ?>
		<?php if ( have_posts() ) : ?>
			<?php if ( is_home() ) : ?><h2 class="sj-heading"><?php esc_html_e( 'Latest articles', 'shongshoy-premium' ); ?></h2><?php endif; ?>
			<div class="sj-grid"><?php while ( have_posts() ) {
				the_post();
				get_template_part( 'template-parts/card' );
			} ?></div>
		<?php endif; ?>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<h2><?php esc_html_e( 'No articles found', 'shongshoy-premium' ); ?></h2>
		<?php if ( ! is_search() ) get_search_form(); ?>
	<?php endif; ?>
</main>
<?php if ( get_theme_mod( 'shongshoy_show_rail', true ) ) { get_sidebar(); } ?>
</div>
<?php get_footer(); ?>
