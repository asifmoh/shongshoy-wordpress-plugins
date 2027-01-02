<?php defined( 'ABSPATH' ) || exit; ?>
</div>
<footer id="sj-footer">
	<div class="sj-wrap">
		<?php dynamic_sidebar( shongshoy_area( 'shongshoy_advertisement_above_the_footer_sidebar' ) ); ?>
		<?php foreach ( array( array( 'one_upper', 'two_upper', 'three_upper' ), array( 'one', 'two', 'three', 'four' ), array( 'full_width' ) ) as $shongshoy_group ) : ?>
			<div class="sj-footer-widgets"><?php foreach ( $shongshoy_group as $shongshoy_slot ) {
				$shongshoy_id = shongshoy_area( 'shongshoy_footer_sidebar_' . $shongshoy_slot );
				if ( is_active_sidebar( $shongshoy_id ) ) {
					echo '<div>';
					dynamic_sidebar( $shongshoy_id );
					echo '</div>';
				}
			} ?></div>
		<?php endforeach; ?>
		<?php echo wp_kses_post( get_theme_mod( 'shongshoy_footer_html_1', '' ) ); ?>
		<div class="sj-colophon">
			<div><?php echo wp_kses_post( get_theme_mod( 'shongshoy_footer_copyright', shongshoy_pwa_label( 'কপিরাইট', 'Copyright' ) . ' © ' . shongshoy_local_number( wp_date( 'Y' ) ) . ' ' . get_bloginfo( 'name' ) . '. ' . shongshoy_premium_polylang_ui_text( 'copyright_suffix', 'All rights reserved.' ) ) ); ?></div>
			<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'sj-links', 'depth' => 1, 'fallback_cb' => false ) ); ?>
			<?php
			$shongshoy_privacy = get_privacy_policy_url();
			if ( $shongshoy_privacy && in_array( shongshoy_premium_polylang_language(), array( 'de', 'ar' ), true ) ) {
				printf( '<a class="privacy-policy-link" rel="privacy-policy" href="%s">%s</a>', esc_url( $shongshoy_privacy ), esc_html( shongshoy_pwa_label( 'গোপনীয়তা নীতি', 'Privacy policy' ) ) );
			} else {
				the_privacy_policy_link();
			}
			?>
			<a href="#sj-masthead" class="sj-button" aria-label="<?php echo esc_attr( shongshoy_edition_ui( 'Back to top', __( 'Back to top', 'shongshoy-premium' ) ) ); ?>"><?php shongshoy_icon( 'up' ); ?></a>
		</div>
	</div>
</footer>
<?php do_action( 'shongshoy_after_footer' ); ?>
<?php wp_footer(); ?>
</body>
</html>
