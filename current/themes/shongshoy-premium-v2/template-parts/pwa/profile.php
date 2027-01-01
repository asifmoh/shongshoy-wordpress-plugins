<?php
/** Frontend account screen reached from the app tab. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
?>
<main class="ss-pwa-profile"><h1 class="screen-reader-text"><?php echo esc_html( shongshoy_pwa_account_label() ); ?></h1>
	<?php echo do_shortcode( '[shongshoy_account]' ); ?>
</main>
<?php
get_footer();
