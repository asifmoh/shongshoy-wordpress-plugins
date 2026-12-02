<?php
/**
 * The template for displaying comments (Child Theme)
 */

if ( post_password_required() ) {
	return;
}
?>

<div id="comments" class="comments-area ss-comments-wrapper" itemprop="mainEntity" itemscope itemtype="https://schema.org/CreativeWork">

	<?php if ( have_comments() ) : ?>
		<h3 class="comments-title">
			<?php
			$comment_count = get_comments_number();
			if ( '1' === $comment_count ) {
				esc_html_e( 'One thought on', 'shongshoy' );
			} else {
				printf( 
					esc_html( _nx( '%1$s thought on', '%1$s thoughts on', $comment_count, 'comments title', 'shongshoy' ) ),
					number_format_i18n( $comment_count )
				);
			}
			?>
		</h3>

		<ol class="comment-list">
			<?php
			wp_list_comments( array(
				'callback'    => 'ss_child_comment', // এটি আপনার inc ফাইলে ডিফাইন করা আছে
				'style'       => 'ol',
				'short_ping'  => true,
				'avatar_size' => 50,
			) );
			?>
		</ol>

		<?php the_comments_navigation(); ?>

	<?php endif; // have_comments() ?>

	<?php
	// কমেন্ট বন্ধ থাকলে সেটি জানানোর জন্য
	if ( ! comments_open() && get_comments_number() && post_type_supports( get_post_type(), 'comments' ) ) :
		?>
		<p class="no-comments"><?php esc_html_e( 'Comments are closed.', 'shongshoy' ); ?></p>
	<?php endif; ?>

	<?php 
    // মডার্ন ফর্ম আর্গুমেন্টসহ ফর্ম লোড করা
    comment_form( ss_child_comment_form_args() ); 
    ?>

</div>