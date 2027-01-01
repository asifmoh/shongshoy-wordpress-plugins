<?php
defined( 'ABSPATH' ) || exit;
if ( post_password_required() ) { return; }
?>
<section id="comments" class="sj-comments">
	<?php if ( have_comments() ) : ?>
		<h2 class="sj-heading"><?php comments_number(); ?></h2>
		<ol><?php wp_list_comments( array( 'style' => 'ol', 'avatar_size' => 40, 'short_ping' => true ) ); ?></ol>
		<?php the_comments_pagination(); ?>
		<?php if ( ! comments_open() ) : ?><p><?php esc_html_e( 'Comments are closed.', 'shongshoy-premium' ); ?></p><?php endif; ?>
	<?php endif; ?>
	<?php comment_form(); ?>
</section>
