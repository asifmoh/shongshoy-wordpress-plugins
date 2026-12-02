<?php
/**
 * Shongshoy Premium branding cleanup.
 *
 * Keeps legacy internal APIs/settings for compatibility, while removing
 * upgrade, upsell and promotional UI from the standalone Shongshoy theme.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove upgrade/upsell controls and sections after all legacy Customizer
 * components have registered.
 *
 * @param WP_Customize_Manager $wp_customize Customizer manager.
 */
function shongshoy_remove_legacy_customizer_promotions( $wp_customize ) {
	if ( ! $wp_customize instanceof WP_Customize_Manager ) {
		return;
	}

	foreach ( $wp_customize->sections() as $section_id => $section ) {
		$type = isset( $section->type ) ? (string) $section->type : '';
		$copy = '';
		foreach ( array( 'title', 'description', 'url', 'badge' ) as $property ) {
			if ( isset( $section->{$property} ) && is_scalar( $section->{$property} ) ) {
				$copy .= ' ' . (string) $section->{$property};
			}
		}
		$copy = wp_strip_all_tags( $copy );

		$is_promo_id = (
			false !== stripos( (string) $section_id, 'upgrade' )
			|| false !== stripos( (string) $section_id, 'upsell' )
		);
		$is_promo_link = false !== stripos( $copy, 'themegrill.com' );

		$is_promo_type = in_array(
			$type,
			array(
				'customind-upgrade-section',
				'customind-upsell-section',
				'upgrade-section',
				'upsell-section',
			),
			true
		);

		if ( $is_promo_id || $is_promo_type || $is_promo_link ) {
			$wp_customize->remove_section( $section_id );
		}
	}

	foreach ( $wp_customize->controls() as $control_id => $control ) {
		$type = isset( $control->type ) ? (string) $control->type : '';
		$copy = '';
		foreach ( array( 'label', 'description', 'link' ) as $property ) {
			if ( isset( $control->{$property} ) && is_scalar( $control->{$property} ) ) {
				$copy .= ' ' . (string) $control->{$property};
			}
		}

		$is_promo_id = (
			false !== stripos( (string) $control_id, 'upgrade' )
			|| false !== stripos( (string) $control_id, 'upsell' )
		);
		$is_promo_link = false !== stripos( $copy, 'themegrill.com' );

		$is_promo_type = in_array(
			$type,
			array(
				'customind-upgrade',
				'upgrade',
				'upsell',
			),
			true
		);

		if ( $is_promo_id || $is_promo_type || $is_promo_link ) {
			$wp_customize->remove_control( $control_id );
		}
	}
}
add_action( 'customize_register', 'shongshoy_remove_legacy_customizer_promotions', PHP_INT_MAX );

/**
	 * Remove the legacy dashboard submenu if any compatibility code adds it.
 */
function shongshoy_remove_legacy_theme_dashboard_menu() {
	remove_submenu_page( 'themes.php', 'shongshoy' );
}
add_action( 'admin_menu', 'shongshoy_remove_legacy_theme_dashboard_menu', PHP_INT_MAX );

/**
	 * Hide legacy promotional links that may be injected by bundled Customizer
	 * UI components. This is a final UI safeguard only.
 */
function shongshoy_customizer_branding_css() {
	?>
	<style id="shongshoy-customizer-branding-cleanup">
		.customind-upgrade-accordion-section,
		.customize-control-customind-upgrade,
		.customind-control[data-control-type="customind-upgrade"],
		.control-section-upsell,
		.control-section-customind-upgrade-section,
		a[href*="themegrill.com"] {
			display: none !important;
		}
	</style>
	<?php
}
add_action( 'customize_controls_print_styles', 'shongshoy_customizer_branding_css', 9999 );
