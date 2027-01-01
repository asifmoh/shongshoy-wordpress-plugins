<?php
/** Compact footer for the installed app. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$links = shongshoy_pwa_policy_links();
?>
<footer class="ss-pwa-only ss-pwa-footer" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'অ্যাপ ফুটার', 'App footer' ) ); ?>">
	<span>© <?php echo esc_html( wp_date( 'Y' ) . ' ' . shongshoy_pwa_name() ); ?></span>
	<?php if ( $links || has_nav_menu( 'footer' ) ) : ?>
		<button type="button" class="ss-pwa-footer-link" data-ss-pwa-open data-ss-pwa-footer-menu aria-controls="ss-pwa-drawer" aria-expanded="false">
			<?php echo esc_html( shongshoy_pwa_label( 'সাইটের তথ্য ও নীতিমালা', 'Site information and policies' ) ); ?>
		</button>
	<?php endif; ?>
</footer>
