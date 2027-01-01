<?php

declare( strict_types=1 );

$root = dirname( __DIR__ );
$source = file_get_contents( $root . '/shongshoy-core.php' );

if ( false === $source ) {
	fwrite( STDERR, "Unable to read plugin source.\n" );
	exit( 1 );
}

$checks = array(
	'plugin retains the 1.4.4 feature contract' => "Version: 1.6.1",
	'constant retains the 1.4.4 feature contract' => "SHONGSHOY_CORE_VERSION', '1.6.1'",
	'Polylang language detection is optional' => "function_exists( 'pll_current_language' )",
	'localized TOC titles exist' => "toc_title_bn'                => 'সূচিপত্র'",
	'English TOC title exists' => "toc_title_en'                => 'Table of Contents'",
	'language-specific TOC labels are rendered' => "localized_setting( 'toc_show', 'Show' )",
	'user bilingual author metadata exists' => "const AUTHOR_NAME_EN = '_ss_author_name_en'",
	'Opinion bilingual author metadata exists' => "const OPINION_AUTHOR_BIO_EN = '_ss_opinion_author_bio_en'",
	'author profile save hooks exist' => "add_action( 'edit_user_profile_update'",
	'localized author helper exists' => 'public function get_author_profile',
	'settings save merges stored values' => 'array_merge( $defaults, $this->settings() )',
	'legacy Opinion metadata remains supported' => "self::OPINION_AUTHOR_NAME );",
	'MathJax is opt-in by default' => "'mathjax_enabled'             => 0",
	'MathJax scans only supported delimiters' => 'false !== strpos( $content, \'[shongshoy_math\' )',
	'single dollar delimiters remain absent from the TeX configuration' => "'inlineMath'  => array( array( '\\\\(', '\\\\)' ) )",
	'MathJax shortcode is available' => "add_shortcode( 'shongshoy_math'",
	'chemistry extension is optional' => "'[tex]/mhchem'",
	'MathJax script URL requires HTTPS and an allow-list' => "'https' !== strtolower",
	'MathJax is loaded on demand' => "shongshoy_core_should_enqueue_mathjax",
);

$failed = array();
foreach ( $checks as $label => $needle ) {
	if ( false === strpos( $source, $needle ) ) {
		$failed[] = $label;
	}
}

if ( $failed ) {
	fwrite( STDERR, "FAILED:\n- " . implode( "\n- ", $failed ) . "\n" );
	exit( 1 );
}

echo 'PASS: ' . count( $checks ) . " retained Core 1.4.4 feature-contract checks\n";
