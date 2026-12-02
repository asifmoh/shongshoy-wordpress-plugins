<?php
/** Regression scenarios for a disposable local-only WordPress fixture. */
if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'LANG318_RUN_TESTS' ) || ! isset( $argv[1] ) || ! is_file( $argv[1] ) ) {
	exit( 2 );
}
define( 'WP_ADMIN', true );
$_GET['page'] = 'mlang';
$_SERVER['HTTP_HOST'] = '127.0.0.1:8418';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
require $argv[1];
if ( 'local' !== wp_get_environment_type() || ! is_array( get_option( 'lang318_fixture' ) ) ) {
	fwrite( STDERR, "Use only the dedicated local regression fixture.\n" );
	exit( 2 );
}
require ABSPATH . 'wp-admin/includes/admin.php';

function lang318_check( $ok, $case ) {
	if ( ! $ok ) {
		throw new RuntimeException( $case );
	}
	echo "PASS $case\n";
}

function method( $class, $method, ...$args ) {
	$ref = new ReflectionMethod( $class, $method );
	return $ref->invoke( null, ...$args );
}

$ids = get_option( 'lang318_fixture' );
$class = 'Shongshoy_Polylang_Browser_Translator';
lang318_check( 'polylang/polylang.php' === POLYLANG_BASENAME && '3.9.2' === POLYLANG_VERSION && '3.9.2-shongshoy.18' === SHONGSHOY_POLYLANG_CORE_VERSION, 'stable installed basename and provenance constants' );
lang318_check( $ids['post'] == Shongshoy_Polylang_Bridge::get_post_translations( $ids['post']['bn'] ) && $ids['terms'] == Shongshoy_Polylang_Bridge::get_term_translations( $ids['terms']['en'] ), 'unchanged post and term relationship IDs' );
lang318_check( array( 'bn', 'en' ) === Shongshoy_Polylang_Bridge::list_languages() && 'bn' === Shongshoy_Polylang_Bridge::get_default_language(), 'configured and default language' );
lang318_check( Shongshoy_Polylang_Bridge::site_identity( 'en' )['title'] === 'Shongshoy English'
	&& Shongshoy_Polylang_Bridge::site_identity( '', get_post( $ids['post']['bn'] ) )['title'] === 'সংশয়', 'independent identity with explicit language and object context' );
lang318_check( Shongshoy_Language_Primitive_Data::decode( serialize( array( 'bn' => 3, 'en' => 9 ) ) ) === array( 'bn' => 3, 'en' => 9 ), 'legacy primitive relationship representation remains readable' );
lang318_check( null === Shongshoy_Language_Primitive_Data::decode( serialize( new stdClass() ) ), 'object-valued records fail the primitive decoder' );
lang318_check( null === Shongshoy_Language_Primitive_Data::decode( serialize( array( 'bn' => new stdClass() ) ) ), 'nested object-valued records fail the primitive decoder' );
lang318_check( is_wp_error( Shongshoy_Polylang_Bridge::validate_post_translation_relationship( array( 'bn' => array( 1 ) ) ) ), 'malformed relationship values are rejected' );
function context_for( $class, $post_id, $nonce = null ) {
	$_POST = array( 'post_id' => (string) $post_id, 'target_lang' => 'en', 'nonce' => $nonce ?? wp_create_nonce( $class::NONCE_ACTION . $post_id ) );
	return method( $class, 'request_context' );
}
foreach ( array( 'contributor', 'author', 'editor', 'administrator' ) as $role ) {
	$user = 'administrator' === $role ? 1 : $ids['users'][ $role ];
	wp_set_current_user( $user );
	$context = context_for( $class, $ids['drafts'][ $role ] );
	lang318_check( is_array( $context ), "$role can request own assigned draft" );
	lang318_check( is_wp_error( context_for( $class, $ids['drafts'][ $role ], 'expired-fixture-nonce' ) ), "$role rejects invalid nonce" );
	if ( in_array( $role, array( 'contributor', 'author' ), true ) ) {
		lang318_check( is_wp_error( context_for( $class, $ids['private'] ) ), "$role cannot request administrator private post" );
		lang318_check( ! Shongshoy_Polylang_Bridge::set_post_language( $ids['private'], 'en' ), "$role cannot change administrator post language" );
	}
}
wp_set_current_user( 0 );
lang318_check( is_wp_error( context_for( $class, $ids['drafts']['contributor'] ) ) && ! has_action( 'wp_ajax_nopriv_shongshoy_polylang_browser_translation_source' ), 'anonymous source request is denied' );

wp_set_current_user( 1 );
$scratch = wp_insert_post( array(
	'post_status' => 'draft',
	'post_author' => 1,
	'post_title' => 'Language Core test source',
	'post_content' => '<p>Fixture source.</p>',
) );
pll_set_post_language( $scratch, 'bn' );
$context = context_for( $class, $scratch );
lang318_check( is_array( $context ), 'administrator can use the authorized draft workflow' );
$_POST += array( 'title' => 'Translated editor draft', 'content' => '<p>Translated fixture draft.</p>', 'excerpt' => '',
	'source_signature' => method( $class, 'source_signature', $context['post'] ),
);
$result = method( $class, 'create_linked_draft', $context );
if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}
lang318_check( 'draft' === get_post_status( $result['postId'] ) && Shongshoy_Polylang_Bridge::get_translated_post_id( $context['post']->ID, 'en' ) === $result['postId'], 'authorized translation creates and links only a draft' );
lang318_check( is_wp_error( context_for( $class, $ids['post']['bn'] ) ) && 'publish' === get_post_status( $ids['post']['en'] ), 'existing published translation cannot be replaced' );

$cloud = 'Shongshoy_Polylang_Cloud_Translator';
lang318_check( ! $cloud::valid_url( 'https://127.0.0.1/translate' ) && ! $cloud::valid_url( 'https://example.test/translate?x=1' )
	&& $cloud::valid_url( 'https://translation.example.test/translate' ), 'Cloudflare relay URL constraints' );
$previous_connection = get_option( $cloud::OPTION, null );
$previous_usage = get_option( $cloud::USAGE, null );
delete_option( $cloud::USAGE );
$secret = substr( hash( 'sha256', 'local-translation-mock' ), 0, 40 );
$worker = 'https://translation.example.test/translate';
lang318_check( true === $cloud::save_connection( array( 'url' => $worker, 'secret' => $secret ) ) && ! str_contains( serialize( get_option( $cloud::OPTION ) ), $secret ), 'test Worker secret is stored encrypted' );
$http = 0;
add_filter( 'pre_http_request', static function ( $preempt, $args, $url ) use ( $worker, $secret, &$http ) {
	if ( $url !== $worker ) { return $preempt; }
	$http++;
	lang318_check( 0 === $args['redirection'] && 'Bearer ' . $secret === $args['headers']['Authorization'], 'relay request authenticated and redirects disabled' );
	return array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( array(
		'success' => true, 'worker_version' => '1.0.0', 'model' => '@cf/meta/m2m100-1.2b', 'translated_text' => 'Local fixture translation.',
	) ) );
}, 90, 3 );
lang318_check( 'Local fixture translation.' === $cloud::call( 'বাংলা বার্তা', 'bn', 'en' ) && 1 === $http, 'M2M100 protocol exercised with stub transport' );
lang318_check( 1 === get_option( $cloud::USAGE )['requests'] && ! get_option( 'shongshoy_polylang_cloud_last_result' ), 'one budget debit and no intermediate diagnostics option' );

foreach ( array( $cloud::OPTION => $previous_connection, $cloud::USAGE => $previous_usage ) as $key => $previous ) {
	if ( null === $previous ) {
		delete_option( $key );
	} else {
		update_option( $key, $previous, false );
	}
}
wp_delete_post( $result['postId'], true );
wp_delete_post( $scratch, true );
