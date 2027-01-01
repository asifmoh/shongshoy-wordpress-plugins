<?php
/** App header, bottom navigation and right-side drawer. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$home    = shongshoy_pwa_home_url();
$kb      = shongshoy_pwa_kb_url();
$profile = shongshoy_pwa_url( 'profile' );
$brand   = shongshoy_pwa_name();
$account_icon = is_user_logged_in() ? 'profile' : 'login';
$labels  = array(
	'home'    => shongshoy_pwa_label( 'মূল', 'Home' ),
	'kb'      => shongshoy_pwa_label( 'জ্ঞানকোষ', 'Knowledge' ),
	'ai'      => shongshoy_pwa_label( 'সংশয় AI', 'Shongshoy AI' ),
	'profile' => shongshoy_pwa_account_label(),
);
$active  = 'profile' === shongshoy_pwa_request() ? 'profile' : ( is_front_page() ? 'home' : '' );
$kb_path      = untrailingslashit( (string) wp_parse_url( $kb, PHP_URL_PATH ) );
$current_path = untrailingslashit( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) );
if ( is_singular( 'knowledgebase' ) || is_post_type_archive( 'knowledgebase' ) || is_tax( 'knowledgebase_cat' )
	|| ( '' !== $kb_path && ( $current_path === $kb_path || str_starts_with( $current_path, $kb_path . '/' ) ) ) ) {
	$active = 'kb';
}
?>
<header class="ss-pwa-only ss-pwa-header">
	<div class="ss-pwa-header-inner">
		<a class="ss-pwa-brand" href="<?php echo esc_url( $home ); ?>">
			<img src="<?php echo esc_url( shongshoy_pwa_icon_url( 192 ) ); ?>" width="34" height="34" alt="">
			<span><?php echo esc_html( $brand ); ?></span>
		</a>
		<?php shongshoy_saved_button(); ?>
		<span class="ss-network" role="status" hidden><?php echo esc_html( shongshoy_pwa_label( 'অফলাইন', 'Offline' ) ); ?></span>
		<button class="ss-pwa-button" type="button" data-ss-pwa-open aria-controls="ss-pwa-drawer" aria-expanded="false" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'মেনু খুলুন', 'Open menu' ) ); ?>">
			<?php shongshoy_pwa_icon( 'menu' ); ?>
		</button>
	</div>
</header>

<nav class="ss-pwa-only ss-pwa-tabs" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'অ্যাপ নেভিগেশন', 'App navigation' ) ); ?>">
	<?php foreach ( array( 'home' => $home, 'kb' => $kb, 'ai' => '', 'profile' => $profile ) as $key => $url ) : ?>
		<?php if ( 'ai' === $key ) : ?>
			<button type="button" data-ss-pwa-ai>
				<?php shongshoy_pwa_icon( $key ); ?>
				<span><?php echo esc_html( $labels[ $key ] ); ?></span>
			</button>
		<?php else : ?>
			<a href="<?php echo esc_url( $url ); ?>" <?php if ( 'profile' === $key ) echo 'data-ss-pwa-account'; ?> <?php if ( $active === $key ) echo 'aria-current="page"'; ?>>
				<?php shongshoy_pwa_icon( 'profile' === $key ? $account_icon : $key ); ?>
				<span><?php echo esc_html( $labels[ $key ] ); ?></span>
			</a>
		<?php endif; ?>
	<?php endforeach; ?>
</nav>

<dialog id="ss-pwa-drawer" class="ss-pwa-dialog ss-pwa-drawer" aria-labelledby="ss-pwa-drawer-title">
	<div class="ss-pwa-dialog-heading">
		<h2 id="ss-pwa-drawer-title"><?php echo esc_html( shongshoy_pwa_label( 'মেনু', 'Menu' ) ); ?></h2>
		<button class="ss-pwa-button" type="button" data-ss-pwa-close autofocus aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'বন্ধ করুন', 'Close' ) ); ?>">
			<?php shongshoy_pwa_icon( 'close' ); ?>
		</button>
	</div>
	<form class="ss-pwa-search" role="search" method="get" action="<?php echo esc_url( $home ); ?>">
		<input type="search" name="s" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'সংশয়ে খুঁজুন', 'Search Shongshoy' ) ); ?>" placeholder="<?php echo esc_attr( shongshoy_pwa_label( 'সংশয়ে খুঁজুন', 'Search Shongshoy' ) ); ?>">
		<button class="ss-pwa-button" type="submit" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'খুঁজুন', 'Search' ) ); ?>"><?php shongshoy_pwa_icon( 'search' ); ?></button>
	</form>
	<?php if ( shortcode_exists( 'shongshoy_language_switcher' ) ) : ?>
		<?php $language_switcher = do_shortcode( '[shongshoy_language_switcher layout="dropdown" format="flag_name"]' ); ?>
		<?php if ( '' !== trim( $language_switcher ) ) : ?>
			<section class="ss-pwa-drawer-language" aria-labelledby="ss-pwa-language-title">
				<h3 id="ss-pwa-language-title"><?php echo esc_html( shongshoy_pwa_label( 'ভাষা', 'Language' ) ); ?></h3>
				<?php echo $language_switcher; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered language switcher shortcode. ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>
	<details class="ss-library" data-ss-library hidden>
		<summary><?php echo esc_html( shongshoy_pwa_label( 'অফলাইনে পড়ুন', 'Read offline' ) ); ?></summary>
		<p role="status" data-empty="<?php echo esc_attr( shongshoy_pwa_label( 'এখনও কোনো লেখা সংরক্ষিত নেই।', 'No articles saved yet.' ) ); ?>" data-error="<?php echo esc_attr( shongshoy_pwa_label( 'সংরক্ষিত লেখা পাওয়া যায়নি।', 'Offline storage unavailable.' ) ); ?>"></p>
		<ul class="ss-pwa-menu"></ul>
		<button class="ss-pwa-button" type="button" data-clear hidden><?php echo esc_html( shongshoy_pwa_label( 'সংরক্ষিত লেখা ও ছবি মুছুন', 'Clear saved articles and images' ) ); ?></button>
	</details>
	<nav class="ss-pwa-drawer-nav"  aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'সাইট নেভিগেশন', 'Site navigation' ) ); ?>">
		<?php
		$location = has_nav_menu( 'ss_pwa_drawer' ) ? 'ss_pwa_drawer' : 'primary';
		wp_nav_menu( array( 'theme_location' => $location, 'container' => false, 'menu_class' => 'ss-pwa-menu', 'depth' => 3, 'fallback_cb' => false ) );
		?>
		<ul class="ss-pwa-menu ss-pwa-menu-account">
			<?php if ( ! has_nav_menu( $location ) ) : ?>
				<li><a href="<?php echo esc_url( $home ); ?>"><?php echo esc_html( $labels['home'] ); ?></a></li>
				<li><a href="<?php echo esc_url( $kb ); ?>"><?php echo esc_html( $labels['kb'] ); ?></a></li>
			<?php endif; ?>
			<li><a href="<?php echo esc_url( $profile ); ?>"><?php echo esc_html( $labels['profile'] ); ?></a></li>
			<li data-ss-pwa-dark-row hidden><button type="button" data-ss-pwa-dark aria-pressed="false"><?php echo esc_html( shongshoy_pwa_label( 'ডার্ক মোড', 'Dark mode' ) ); ?></button></li>
		</ul>
	</nav>
	<?php $policy_links = shongshoy_pwa_policy_links(); ?>
	<?php if ( $policy_links || has_nav_menu( 'footer' ) ) : ?>
		<nav class="ss-pwa-drawer-footer" aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'সাইটের তথ্য ও নীতিমালা', 'Site information and policies' ) ); ?>">
			<?php if ( $policy_links ) : ?>
				<ul class="ss-pwa-menu">
					<?php foreach ( $policy_links as $policy ) : ?>
						<li><a href="<?php echo esc_url( $policy['url'] ); ?>"><?php echo esc_html( $policy['label'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'ss-pwa-menu', 'depth' => 1, 'fallback_cb' => false ) ); ?>
		</nav>
	<?php endif; ?>
</dialog>

<dialog id="ss-pwa-message" class="ss-pwa-dialog ss-pwa-message" aria-labelledby="ss-pwa-message-title">
	<div class="ss-pwa-dialog-heading">
		<h2 id="ss-pwa-message-title"></h2>
		<button class="ss-pwa-button" type="button" data-ss-pwa-close autofocus aria-label="<?php echo esc_attr( shongshoy_pwa_label( 'বন্ধ করুন', 'Close' ) ); ?>"><?php shongshoy_pwa_icon( 'close' ); ?></button>
	</div>
	<p></p>
</dialog>
<div data-ss-pwa-messages hidden
	data-install-title="<?php echo esc_attr( shongshoy_pwa_label( 'সংশয় ইনস্টল করুন', 'Install Shongshoy' ) ); ?>"
	data-apple-mobile="<?php echo esc_attr( shongshoy_pwa_label( 'Safari-তে Share মেনু থেকে Add to Home Screen বেছে নিন। Open as Web App চালু করে Add চাপুন।', 'In Safari, choose Share, then Add to Home Screen. Turn on Open as Web App and tap Add.' ) ); ?>"
	data-apple-desktop="<?php echo esc_attr( shongshoy_pwa_label( 'Mac-এ Safari থেকে File মেনু খুলে Add to Dock বেছে নিন।', 'In Safari on Mac, choose File, then Add to Dock.' ) ); ?>"
	data-browser="<?php echo esc_attr( shongshoy_pwa_label( 'Chrome বা Edge-এর মেনুতে Install app বা Add to Home Screen অপশনটি দেখুন।', 'Look for Install app or Add to Home Screen in the Chrome or Edge menu.' ) ); ?>"
	data-ai-title="<?php echo esc_attr( $labels['ai'] ); ?>"
	data-ai-offline="<?php echo esc_attr( shongshoy_pwa_label( 'চ্যাট ব্যবহার করতে ইন্টারনেট সংযোগ প্রয়োজন।', 'Connect to the internet to use the chat.' ) ); ?>"
	data-ai-unavailable="<?php echo esc_attr( shongshoy_pwa_label( 'এই পাতায় সংশয় AI পাওয়া যাচ্ছে না।', 'Shongshoy AI is unavailable on this page.' ) ); ?>"
></div>
