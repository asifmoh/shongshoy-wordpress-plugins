<?php defined( 'ABSPATH' ) || exit; get_header(); ?>
<main class="sj-article">
	<h1><?php esc_html_e( 'Page not found', 'shongshoy-premium' ); ?></h1>
	<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return home', 'shongshoy-premium' ); ?></a></p>
	<?php get_search_form(); ?>
</main>
<?php get_footer(); ?>
