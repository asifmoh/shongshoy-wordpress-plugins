<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
// Reserve the compact layout before deferred scripts run. Fail open without JS.
document.documentElement.classList.add('sj-boot');
window.addEventListener('load', () => document.documentElement.classList.remove('sj-boot'), {once:true});
// Match the reader's saved preference before the first paint.
try {
	const appearance = localStorage.getItem('shongshoy-appearance');
	if (appearance === 'dark' || (!appearance && matchMedia('(prefers-color-scheme: dark)').matches)) {
		document.documentElement.classList.add('ss-dark-mode');
	}
} catch (error) {}
</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="screen-reader-text sj-skip" href="#sj-content"><?php esc_html_e( 'Skip to content', 'shongshoy-premium' ); ?></a>
<?php do_action( 'shongshoy_before_header' ); ?>
<?php $sj_show_banner = shongshoy_has_header_banner(); ?>
<header id="sj-masthead"<?php if ( $sj_show_banner ) echo ' class="sj-has-banner"'; ?>>
	<div class="sj-wrap sj-brand-row">
		<div class="sj-identity">
			<?php if ( $shongshoy_logo = get_custom_logo() ) : ?>
				<?php echo $shongshoy_logo; ?>
			<?php else : ?>
				<a class="sj-name" href="<?php echo esc_url( shongshoy_pwa_home_url() ); ?>" rel="home"><?php shongshoy_icon( 'book' ); ?><span><?php bloginfo( 'name' ); ?></span></a>
				<span class="sj-tagline"><?php bloginfo( 'description' ); ?></span>
			<?php endif; ?>
		</div>
		<details class="sj-find">
			<summary class="sj-button" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'সংশয়ে খুঁজুন', 'Search Shongshoy' ) ); ?>"><?php shongshoy_icon( 'search' ); ?><span><?php echo esc_html( shongshoy_pwa_label( 'সংশয়ে খুঁজুন', 'Search Shongshoy' ) ); ?></span><kbd>/</kbd></summary>
			<div class="sj-find-box"><?php get_search_form(); ?></div>
		</details>
		<?php shongshoy_language_tool(); ?>
		<button class="sj-button sj-hamburger" hidden aria-controls="sj-nav" aria-expanded="false" aria-label="<?php esc_attr_e( 'Menu', 'shongshoy-premium' ); ?>" type="button"><?php shongshoy_icon( 'menu' ); shongshoy_icon( 'close' ); ?></button>
	</div>
	<?php if ( get_theme_mod( 'sj_header_extra', false ) && is_active_sidebar( 'shongshoy_header_extra' ) ) : ?>
		<div class="sj-wrap"><?php dynamic_sidebar( 'shongshoy_header_extra' ); ?></div>
	<?php endif; ?>
	<?php if ( $sj_show_banner ) shongshoy_header_banner(); ?>
	<nav id="sj-nav" aria-label="<?php esc_attr_e( 'Main navigation', 'shongshoy-premium' ); ?>">
		<div class="sj-wrap sj-nav-row">
			<div class="sj-nav-main"><?php wp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'menu_class' => 'sj-menu', 'fallback_cb' => 'shongshoy_nav_fallback' ) ); ?></div>
			<div class="sj-tools">
				<?php do_action( 'shongshoy_tools' ); ?>
				<?php shongshoy_saved_button(); ?>
				<button class="sj-button sj-night" type="button" data-ss-dark-toggle hidden aria-pressed="false" aria-label="<?php esc_attr_e( 'Dark mode', 'shongshoy-premium' ); ?>"><?php shongshoy_icon( 'dark' ); shongshoy_icon( 'sun' ); ?></button>
			</div>
		</div>
	</nav>
	<?php if ( has_nav_menu( 'menu-secondary' ) ) : ?><div class="sj-wrap"><?php wp_nav_menu( array( 'theme_location' => 'menu-secondary', 'container' => false, 'menu_class' => 'sj-utility', 'depth' => 1, 'fallback_cb' => false ) ); ?></div><?php endif; ?>
</header>
<div id="sj-content" tabindex="-1" class="sj-wrap">
<?php do_action( 'shongshoy_before_content' ); ?>
