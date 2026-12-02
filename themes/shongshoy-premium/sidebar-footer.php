<?php
/**
 * Modern footer widget areas for Shongshoy child theme.
 *
 * Preserves the existing ColorMag footer widget sidebars and their content,
 * but renders them in one clean responsive grid.
 *
 * @package ColorMag_Child
 */

defined( 'ABSPATH' ) || exit;

$footer_sidebars = array(
	'colormag_footer_sidebar_one_upper',
	'colormag_footer_sidebar_two_upper',
	'colormag_footer_sidebar_three_upper',
	'colormag_footer_sidebar_one',
	'colormag_footer_sidebar_two',
	'colormag_footer_sidebar_three',
	'colormag_footer_sidebar_four',
);

$resolved_footer_sidebars = array_map(
	static function ( $sidebar_id ) {
		if ( function_exists( 'shongshoy_premium_polylang_sidebar_id' ) ) {
			return shongshoy_premium_polylang_sidebar_id( $sidebar_id );
		}

		return $sidebar_id;
	},
	$footer_sidebars
);

$active_sidebars = array_values(
	array_filter(
		$resolved_footer_sidebars,
		static function ( $sidebar_id ) {
			return is_active_sidebar( $sidebar_id );
		}
	)
);

$full_width_sidebar = function_exists( 'shongshoy_premium_polylang_sidebar_id' )
	? shongshoy_premium_polylang_sidebar_id( 'colormag_footer_sidebar_full_width' )
	: 'colormag_footer_sidebar_full_width';
$has_full_width     = is_active_sidebar( $full_width_sidebar );

if ( empty( $active_sidebars ) && ! $has_full_width ) {
	return;
}
?>

<div class="cm-footer-cols ss-footer-main">
	<div class="cm-container">

		<?php if ( ! empty( $active_sidebars ) ) : ?>
			<div class="ss-footer-grid">
				<?php foreach ( $active_sidebars as $sidebar_id ) : ?>
					<div class="ss-footer-column">
						<?php dynamic_sidebar( $sidebar_id ); ?>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $has_full_width ) : ?>
			<div class="ss-footer-full">
				<?php dynamic_sidebar( $full_width_sidebar ); ?>
			</div>
		<?php endif; ?>

	</div>
</div>
