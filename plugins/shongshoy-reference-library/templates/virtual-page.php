<?php
/**
 * Virtual Islam reference page template.
 *
 * @package Shongshoy_Reference_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<div class="cm-row ss-islam-theme-row ss-islam-no-sidebar">
	<?php
	if ( has_action( 'colormag_before_body_content' ) ) {
		do_action( 'colormag_before_body_content' );
	}
	?>

	<div id="cm-primary" class="cm-primary ss-islam-primary-full">
		<div class="cm-posts clearfix">
			<?php shongshoy_reference_library()->render_view(); ?>
		</div>
	</div>

	<?php
	if ( has_action( 'colormag_after_body_content' ) ) {
		do_action( 'colormag_after_body_content' );
	}
	?>
</div>

<?php
get_footer();
