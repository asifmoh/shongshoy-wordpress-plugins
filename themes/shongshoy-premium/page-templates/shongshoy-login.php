<?php
/**
 * Template Name: Shongshoy Login
 *
 * Modern standalone login page.
 *
 * @package Shongshoy_Premium
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="cm-row">
	<div id="cm-primary" class="cm-primary sshp-primary-full">
		<div class="cm-posts clearfix">
			<?php echo do_shortcode( '[shongshoy_login]' ); ?>
		</div>
	</div>
</div>
<?php
get_footer();
