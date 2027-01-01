<?php
/** Lightweight page available even before any articles are visited. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( shongshoy_pwa_label( 'অফলাইন | সংশয়', 'Offline | Shongshoy' ) ); ?></title>
<?php if ( shongshoy_use_local_bangla() ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', SHONGSHOY_EDITION_VERSION, get_parent_theme_file_uri( 'assets/type.css' ) ) ); ?>">
<?php endif; ?>
<style>
:root{color-scheme:light dark;font:1rem/1.6 system-ui,sans-serif;background:#f8f6f0;color:#202c26}
:root:lang(bn){font-family:var(--sj-bangla,system-ui);font-size:1.25rem}
:root:lang(bn) :is(h1,h2){font-weight:400}
@media(prefers-color-scheme:dark){:root{background:#181d1b;color:#f3f4ea}}
body{margin:0;padding:24px;min-height:90vh;display:grid;place-items:center}
main{width:min(100%,36rem)}h1{line-height:1.3}a{color:inherit}li{margin-block:8px}
</style>
</head>
<body>
<main>
<h1><?php echo esc_html( shongshoy_pwa_label( 'আপনি এখন অফলাইনে আছেন', 'You are offline' ) ); ?></h1>
<p><?php echo esc_html( shongshoy_pwa_label( 'আগে খোলা কিছু লেখা এই ডিভাইসে পাওয়া যেতে পারে।', 'Some pages you previously opened may be available on this device.' ) ); ?></p>
<p><a href="<?php echo esc_url( shongshoy_pwa_base_url() ); ?>"><?php echo esc_html( shongshoy_pwa_label( 'মূলপাতায় ফিরুন', 'Back to home' ) ); ?></a></p>
<section id="ss-pwa-offline-recent" hidden>
	<h2><?php echo esc_html( shongshoy_pwa_label( 'অফলাইনে পাওয়া যাবে', 'Available offline' ) ); ?></h2>
	<ul></ul>
</section>
<script src="<?php echo esc_url( shongshoy_pwa_asset( 'offline.js' ) ); ?>" defer></script>
</main>
</body>
</html>
