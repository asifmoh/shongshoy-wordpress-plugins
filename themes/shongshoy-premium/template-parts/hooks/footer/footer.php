<?php
/**
 * Footer hooks.
 *
 * @package ColorMag
 *
 * Shongshoy child theme optimized footer.
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'colormag_main_section_inner_end' ) ) :
	function colormag_main_section_inner_end() {
		?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_after_inner_content', 'colormag_main_section_inner_end', 10 );

if ( ! function_exists( 'colormag_main_section_end' ) ) :
	function colormag_main_section_end() {
		?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_after_content', 'colormag_main_section_end', 10 );

if ( ! function_exists( 'colormag_advertisement_above_footer_sidebar' ) ) :
	function colormag_advertisement_above_footer_sidebar() {
		$sidebar = function_exists( 'shongshoy_premium_polylang_sidebar_id' ) ? shongshoy_premium_polylang_sidebar_id( 'colormag_advertisement_above_the_footer_sidebar' ) : 'colormag_advertisement_above_the_footer_sidebar';

		if ( is_active_sidebar( $sidebar ) ) :
			?>
			<div class="advertisement_above_footer">
				<div class="inner-wrap">
					<?php dynamic_sidebar( $sidebar ); ?>
				</div>
			</div>
			<?php
		endif;
	}
endif;
add_action( 'colormag_action_after_content', 'colormag_advertisement_above_footer_sidebar', 15 );

if ( ! function_exists( 'colormag_footer_start' ) ) :
	function colormag_footer_start() {
		?>
		<footer id="cm-footer" class="cm-footer ss-site-footer <?php echo esc_attr( colormag_footer_layout_class() ); ?>">
		<?php
	}
endif;
add_action( 'colormag_action_before_footer', 'colormag_footer_start', 10 );

if ( ! function_exists( 'colormag_footer_sidebar' ) ) :
	function colormag_footer_sidebar() {
		get_sidebar( 'footer' );
	}
endif;
add_action( 'colormag_action_before_footer', 'colormag_footer_sidebar', 15 );

if ( ! function_exists( 'colormag_footer_socket_inner_wrapper_start' ) ) :
	function colormag_footer_socket_inner_wrapper_start() {
		?>
		<div class="cm-footer-bar <?php echo esc_attr( colormag_copyright_alignment_class() ); ?>">
			<div class="cm-container">
				<div class="cm-row">
		<?php
	}
endif;
add_action( 'colormag_action_before_inner_footer', 'colormag_footer_socket_inner_wrapper_start', 10 );

if ( ! function_exists( 'colormag_footer_socket_area_start' ) ) :
	function colormag_footer_socket_area_start() {
		?>
		<div class="cm-footer-bar-area">
		<?php
	}
endif;
add_action( 'colormag_action_footer', 'colormag_footer_socket_area_start', 10 );

if ( ! function_exists( 'colormag_footer_socket_right_section' ) ) :
	function colormag_footer_socket_right_section() {
		?>
		<div class="cm-footer-bar__1">
			<div class="social-links" aria-label="<?php esc_attr_e( 'Social links', 'shongshoy' ); ?>">
				<ul>
					<li>
						<a href="https://www.facebook.com/shongshoydotcom" target="_blank" rel="noopener noreferrer" aria-label="Facebook" title="Facebook">
							<i class="fa fa-facebook-f" aria-hidden="true"></i>
						</a>
					</li>
					<li>
						<a href="https://x.com/IamAsifM" target="_blank" rel="noopener noreferrer" aria-label="X" title="X">
							<i class="fa-brands fa-x-twitter" aria-hidden="true"></i>
						</a>
					</li>
					<li>
						<a href="https://www.youtube.com/@asif.mohiuddin" target="_blank" rel="noopener noreferrer" aria-label="YouTube" title="YouTube">
							<i class="fa-brands fa-youtube" aria-hidden="true"></i>
						</a>
					</li>
				</ul>
			</div>

			<?php if ( has_nav_menu( 'footer' ) ) : ?>
				<nav class="cm-footer-menu" aria-label="<?php esc_attr_e( 'Footer menu', 'shongshoy' ); ?>">
					<?php
					wp_nav_menu(
						array(
							'theme_location' => 'footer',
							'depth'          => -1,
						)
					);
					?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_footer', 'colormag_footer_socket_right_section', 15 );

if ( ! function_exists( 'colormag_footer_socket_left_section' ) ) :
	function colormag_footer_socket_left_section() {
		?>
		<div class="cm-footer-bar__2">
			<?php do_action( 'colormag_footer_copyright' ); ?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_footer', 'colormag_footer_socket_left_section', 20 );

if ( ! function_exists( 'colormag_footer_socket_area_end' ) ) :
	function colormag_footer_socket_area_end() {
		?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_footer', 'colormag_footer_socket_area_end', 25 );

if ( ! function_exists( 'colormag_footer_socket_inner_wrapper_end' ) ) :
	function colormag_footer_socket_inner_wrapper_end() {
		?>
				</div>
			</div>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_after_inner_footer', 'colormag_footer_socket_inner_wrapper_end', 10 );

if ( ! function_exists( 'colormag_footer_end' ) ) :
	function colormag_footer_end() {
		?>
		</footer>
		<?php
	}
endif;
add_action( 'colormag_action_after_footer', 'colormag_footer_end', 10 );

if ( ! function_exists( 'colormag_scroll_top_button' ) ) :
	function colormag_scroll_top_button() {
		?>
		<a href="#cm-masthead" id="scroll-up" aria-label="<?php esc_attr_e( 'Back to top', 'shongshoy' ); ?>">
			<i class="fa fa-chevron-up" aria-hidden="true"></i>
		</a>
		<?php
	}
endif;
add_action( 'colormag_action_after_footer', 'colormag_scroll_top_button', 15 );

if ( ! function_exists( 'colormag_page_end' ) ) :
	function colormag_page_end() {
		?>
		</div>
		<?php
	}
endif;
add_action( 'colormag_action_after', 'colormag_page_end', 10 );

if ( ! function_exists( 'colormag_footer_copyright' ) ) :
	function colormag_footer_copyright() {
		$site_link = '<a href="' . esc_url( function_exists( 'shongshoy_premium_polylang_home_url' ) ? shongshoy_premium_polylang_home_url() : home_url( '/' ) ) . '" title="' . esc_attr( get_bloginfo( 'name', 'display' ) ) . '"><span>' . esc_html( get_bloginfo( 'name', 'display' ) ) . '</span></a>';

		$default_footer_value = sprintf(
			'%1$s &copy; %2$s %3$s. %4$s',
			function_exists( 'shongshoy_premium_polylang_ui_text' ) ? shongshoy_premium_polylang_ui_text( 'copyright_prefix', 'কপিরাইট' ) : 'কপিরাইট',
			wp_date( 'Y' ),
			$site_link,
			function_exists( 'shongshoy_premium_polylang_ui_text' ) ? shongshoy_premium_polylang_ui_text( 'copyright_suffix', 'সর্বসত্ত্ব মানুষের জন্য সংরক্ষিত.' ) : 'সর্বসত্ত্ব মানুষের জন্য সংরক্ষিত.'
		);
		$footer_value = get_theme_mod( 'colormag_footer_copyright', $default_footer_value );

		echo wp_kses_post( '<div class="copyright custom-copyright">' . do_shortcode( $footer_value ) . '</div>' );
	}
endif;
add_action( 'colormag_footer_copyright', 'colormag_footer_copyright', 10 );
