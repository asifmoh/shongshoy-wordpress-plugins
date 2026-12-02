<?php
/**
 * Modern comments markup + comment form args (Child theme)
 *
 * File: inc/inc-comments-modern.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Internal renderer (shared by ss_* and cm_* wrappers)
 */
if ( ! function_exists( 'ss_modern_render_comment' ) ) {
	function ss_modern_render_comment( $comment, $args, $depth ) {

		// Ensure global is set (some WP functions rely on it)
		$GLOBALS['comment'] = $comment;

		// Pingbacks / Trackbacks
		if ( 'pingback' === $comment->comment_type || 'trackback' === $comment->comment_type ) : ?>
			<li <?php comment_class( 'ss-cm ss-cm--ping' ); ?> id="comment-<?php comment_ID(); ?>">
				<div class="ss-cm__body">
					<span class="ss-cm__meta">
						<?php esc_html_e( 'Pingback:', 'shongshoy' ); ?>
						<?php comment_author_link(); ?>
						<?php edit_comment_link( esc_html__( 'Edit', 'shongshoy' ), ' · <span class="ss-cm__edit">', '</span>' ); ?>
					</span>
				</div>
			</li>
			<?php
			return;
		endif;

		$style = isset( $args['style'] ) ? (string) $args['style'] : 'ol';
		$tag   = ( 'div' === $style ) ? 'div' : 'li';

		$post_author_id = (int) get_post_field( 'post_author', get_the_ID() );
		$is_post_author = ( (int) $comment->user_id > 0 && (int) $comment->user_id === $post_author_id );

		$avatar_size = ! empty( $args['avatar_size'] ) ? (int) $args['avatar_size'] : 48;
		$max_depth   = isset( $args['max_depth'] ) ? (int) $args['max_depth'] : 3;
		?>

		<<?php echo esc_html( $tag ); ?> <?php comment_class( 'ss-cm' ); ?> id="comment-<?php comment_ID(); ?>">
			<article class="ss-cm__card" itemprop="comment" itemscope itemtype="https://schema.org/Comment">
				<div class="ss-cm__avatar">
					<?php echo get_avatar( $comment, $avatar_size ); ?>
				</div>

				<div class="ss-cm__content">
					<header class="ss-cm__header">
						<div class="ss-cm__author" itemprop="author" itemscope itemtype="https://schema.org/Person">
							<span class="ss-cm__name" itemprop="name">
								<?php comment_author_link(); ?>
							</span>

							<?php if ( $is_post_author ) : ?>
								<span class="ss-cm__badge"><?php esc_html_e( 'Author', 'shongshoy' ); ?></span>
							<?php endif; ?>
						</div>

						<time class="ss-cm__time" datetime="<?php echo esc_attr( get_comment_time( 'c' ) ); ?>" itemprop="datePublished">
							<a href="<?php echo esc_url( get_comment_link( $comment ) ); ?>">
								<?php echo esc_html( get_comment_date() . ' · ' . get_comment_time() ); ?>
							</a>
						</time>
					</header>

					<?php if ( '0' === (string) $comment->comment_approved ) : ?>
						<p class="ss-cm__moderation">
							<?php esc_html_e( 'Your comment is awaiting moderation.', 'shongshoy' ); ?>
						</p>
					<?php endif; ?>

					<div class="ss-cm__text" itemprop="text">
						<?php comment_text(); ?>
					</div>

					<footer class="ss-cm__actions">
						<?php
						comment_reply_link(
							array_merge(
								$args,
								array(
									'depth'      => $depth,
									'max_depth'  => $max_depth,
									'reply_text' => esc_html__( 'Reply', 'shongshoy' ),
									// Targets #comment-{ID} because our wrapper uses id="comment-ID"
									'add_below'  => 'comment',
								)
							)
						);

						edit_comment_link(
							esc_html__( 'Edit', 'shongshoy' ),
							' <span class="ss-cm__edit">',
							'</span>'
						);
						?>
					</footer>
				</div>
			</article>
		</<?php echo esc_html( $tag ); ?>>

		<?php
	}
}

/**
 * Public callbacks (both names supported)
 */
if ( ! function_exists( 'ss_child_comment' ) ) {
	function ss_child_comment( $comment, $args, $depth ) {
		ss_modern_render_comment( $comment, $args, $depth );
	}
}

if ( ! function_exists( 'cm_child_comment' ) ) {
	function cm_child_comment( $comment, $args, $depth ) {
		ss_modern_render_comment( $comment, $args, $depth );
	}
}

/**
 * Shared form args builder
 */
if ( ! function_exists( 'ss_modern_comment_form_args' ) ) {
	function ss_modern_comment_form_args() {
		$commenter = wp_get_current_commenter();
		$req       = (bool) get_option( 'require_name_email' );
		$aria_req  = $req ? " aria-required='true' required" : '';

		$fields = array(
			'author' =>
				'<p class="comment-form-author ss-cm-field">' .
				'<label for="author">' . esc_html__( 'Name', 'shongshoy' ) . ( $req ? ' <span class="required">*</span>' : '' ) . '</label>' .
				'<input id="author" name="author" type="text" value="' . esc_attr( $commenter['comment_author'] ) . '" placeholder="' . esc_attr__( 'Your name', 'shongshoy' ) . '"' . $aria_req . ' />' .
				'</p>',

			'email'  =>
				'<p class="comment-form-email ss-cm-field">' .
				'<label for="email">' . esc_html__( 'Email', 'shongshoy' ) . ( $req ? ' <span class="required">*</span>' : '' ) . '</label>' .
				'<input id="email" name="email" type="email" value="' . esc_attr( $commenter['comment_author_email'] ) . '" placeholder="' . esc_attr__( 'you@example.com', 'shongshoy' ) . '"' . $aria_req . ' />' .
				'</p>',

			'url'    =>
				'<p class="comment-form-url ss-cm-field">' .
				'<label for="url">' . esc_html__( 'Website', 'shongshoy' ) . '</label>' .
				'<input id="url" name="url" type="url" value="' . esc_attr( $commenter['comment_author_url'] ) . '" placeholder="' . esc_attr__( 'https://', 'shongshoy' ) . '" />' .
				'</p>',
		);

		return array(
			'title_reply'        => esc_html__( 'Leave a comment', 'shongshoy' ),
			'title_reply_before' => '<h3 id="reply-title" class="comment-reply-title ss-cm-form__title">',
			'title_reply_after'  => '</h3>',

			'class_form'   => 'ss-cm-form',
			'class_submit' => 'submit ss-cm-btn',
			'label_submit' => esc_html__( 'Post Comment', 'shongshoy' ),

			'comment_notes_before' => '<p class="comment-notes ss-cm-form__note">' . esc_html__( 'Your email will not be published.', 'shongshoy' ) . '</p>',
			'comment_notes_after'  => '',

			'comment_field' =>
				'<p class="comment-form-comment ss-cm-field ss-cm-field--full">' .
				'<label for="comment">' . esc_html__( 'Comment', 'shongshoy' ) . ' <span class="required">*</span></label>' .
				'<textarea id="comment" name="comment" placeholder="' . esc_attr__( 'Write your comment…', 'shongshoy' ) . '" rows="5" aria-required="true" required></textarea>' .
				'</p>',

			'fields' => $fields,
			'format' => 'html5',
		);
	}
}

/**
 * Public form-args functions (both names supported)
 */
if ( ! function_exists( 'ss_child_comment_form_args' ) ) {
	function ss_child_comment_form_args() {
		return ss_modern_comment_form_args();
	}
}

if ( ! function_exists( 'cm_child_comment_form_args' ) ) {
	function cm_child_comment_form_args() {
		return ss_modern_comment_form_args();
	}
}