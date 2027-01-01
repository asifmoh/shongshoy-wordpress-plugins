<?php
defined( 'ABSPATH' ) || exit;
$shongshoy_lead = ! empty( $args['lead'] );
$shongshoy_priority = ! empty( $args['priority'] ) || ( ( is_search() || is_archive() ) && 0 === ( $GLOBALS['wp_query']->current_post ?? -1 ) );
$shongshoy_attributes = array( 'decoding' => 'async', 'sizes' => '(max-width: 700px) 100vw, 35vw' );
if ( $shongshoy_priority ) {
	$shongshoy_attributes = array( 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 800px) 100vw, 55vw' );
}
?>
<article <?php post_class( 'sj-card' ); ?> id="post-<?php the_ID(); ?>">
	<div class="sj-art"><?php echo shongshoy_card_image( get_the_ID(), $shongshoy_priority ? 'large' : 'medium_large', $shongshoy_attributes ); ?></div>
	<div class="sj-copy">
		<?php shongshoy_topic(); ?>
		<h2><a href="<?php the_permalink(); ?>"><?php echo esc_html( shongshoy_title() ); ?></a></h2>
		<?php if ( ! $shongshoy_lead || $shongshoy_priority ) { shongshoy_byline(); } ?>
		<?php if ( ! $shongshoy_lead ) : ?>
			<p><?php echo esc_html( shongshoy_card_summary( get_the_ID() ) ); ?></p>
		<?php endif; ?>
	</div>
</article>
