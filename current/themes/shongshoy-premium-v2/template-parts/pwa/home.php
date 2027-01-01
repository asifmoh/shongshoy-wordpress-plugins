<?php
/** Compact editorial homepage for the installed app. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$args = array(
	'post_type'              => 'post',
	'post_status'            => 'publish',
	'has_password'           => false,
	'posts_per_page'         => 1,
	'ignore_sticky_posts'    => true,
	'no_found_rows'          => true,
	'update_post_meta_cache' => false,
);
$editorial = function_exists( 'shongshoy_premium_polylang_category_id' ) ? shongshoy_premium_polylang_category_id( 'editorial' ) : 0;
$featured  = get_theme_mod( 'ss_pwa_featured', true )
	? get_posts( $args + ( $editorial ? array( 'cat' => $editorial ) : array( 'category_name' => 'editorial' ) ) + array( 'suppress_filters' => false ) )
	: array();
$pick = $featured ? (int) $featured[0]->ID : 0;
list( $latest, $next ) = shongshoy_app_batch( null, $pick, 5 );
// Read the six covers as one batch. Template content stays inert on web pages.
$items = array_merge( $featured, $latest );
if ( $items ) {
	update_meta_cache( 'post', wp_list_pluck( $items, 'ID' ) );
}
$cover = static function ( $item, $hero = false ) {
	$image = get_the_post_thumbnail( $item, $hero ? 'large' : 'medium', array(
		'loading' => 'lazy', 'decoding' => 'async', 'alt' => '',
		'sizes' => $hero ? '(max-width: 860px) 94vw, 820px' : '96px',
		'data-ss-image-slot' => $hero ? 'pwa-lead' : 'pwa-small',
		'data-ss-target-width' => $hero ? 900 : 200,
	) );
	if ( $image ) {
		echo '<template data-ss-app-cover><span class="ss-app-image" aria-hidden="true">' . $image . '</span></template>';
	}
};
?>
<section class="ss-pwa-only ss-pwa-home" role="main" aria-labelledby="ss-pwa-home-title">
	<span class="screen-reader-text" role="heading" aria-level="1" id="ss-pwa-home-title"><?php echo esc_html( shongshoy_pwa_label( 'মূলপাতা', 'Home' ) ); ?></span>
	<?php if ( $featured ) : $post_item = $featured[0]; ?>
		<a class="ss-pwa-feature" href="<?php echo esc_url( get_permalink( $post_item ) ); ?>">
			<?php $cover( $post_item, true ); ?>
			<span class="ss-pwa-meta"><?php echo esc_html( shongshoy_pwa_label( 'সম্পাদকের নির্বাচন', 'Editor’s pick' ) ); ?></span>
			<h2><?php echo esc_html( get_the_title( $post_item ) ); ?></h2>
			<span class="ss-pwa-byline"><?php echo esc_html( apply_filters( 'shongshoy_author_name', get_the_author_meta( 'display_name', $post_item->post_author ), $post_item->post_author ) ); ?></span>
			<?php shongshoy_pwa_icon( 'arrow' ); ?>
		</a>
	<?php endif; ?>
	<nav class="ss-app-topics" hidden aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'বিষয়ভিত্তিক বিভাগ', 'Sections' ) ); ?>"></nav>
	<h2 class="ss-pwa-latest-title"><?php echo esc_html( shongshoy_pwa_label( 'সাম্প্রতিক লেখা', 'Latest articles' ) ); ?></h2>
	<?php if ( $latest ) : ?>
		<ul class="ss-pwa-latest">
			<?php foreach ( $latest as $post_item ) : ?>
				<li data-post-id="<?php echo (int) $post_item->ID; ?>"><a href="<?php echo esc_url( get_permalink( $post_item ) ); ?>">
					<?php $cover( $post_item ); ?>
					<span>
						<time class="ss-pwa-meta" datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $post_item ) ); ?>"><?php echo esc_html( shongshoy_local_number( get_the_date( '', $post_item ) ) ); ?></time>
						<strong><?php echo esc_html( get_the_title( $post_item ) ); ?></strong>
					</span>
					<?php shongshoy_pwa_icon( 'chevron' ); ?>
				</a></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $next ) : ?>
			<div class="ss-app-pager"
				data-feed="<?php echo esc_url( add_query_arg( 'shongshoy_pwa', 'feed', shongshoy_pwa_home_url() ) ); ?>"
				data-next="<?php echo esc_attr( $next ); ?>" data-pick="<?php echo (int) $pick; ?>"
				data-language="<?php echo esc_attr( shongshoy_premium_polylang_language() ); ?>">
				<button type="button" class="ss-app-more"><?php echo esc_html( shongshoy_pwa_label( 'আরও লেখা দেখুন', 'Load more articles' ) ); ?></button>
				<span class="ss-app-status" role="status" aria-live="polite"></span>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<p><?php echo esc_html( shongshoy_pwa_label( 'প্রকাশিত লেখা এখানে দেখা যাবে।', 'Published articles will appear here.' ) ); ?></p>
	<?php endif; ?>
</section>
