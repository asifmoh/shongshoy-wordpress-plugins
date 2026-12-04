<?php
// Standalone deterministic tests, no WordPress boot or Cloudflare credentials.
// Run: php tests/cloudflare-compile.php
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', __DIR__ );
class WP_Error {
	public function __construct( $code, $message ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_parse_url( $value, $component = -1 ) { return parse_url( $value, $component ); }
class SSI_Redirects {
	public static function validate_target( $value ) {
		return str_starts_with( $value, 'https://www.shongshoy.com/' ) || str_starts_with( $value, 'https://assets.shongshoy.com/' )
			? $value : new WP_Error( 'target', 'invalid target' );
	}
}
require __DIR__ . '/../includes/class-ssi-redirect-path.php';
require __DIR__ . '/../includes/class-ssi-cloudflare-redirects.php';
require __DIR__ . '/../includes/class-ssi-cf-gsc-review.php';

function check( $ok, $message ) {
	if ( ! $ok ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}
function rule( $id, $path, $target, $overrides = array() ) {
	return array_merge( array(
		'id' => $id, 'source_path' => $path, 'target_url' => $target,
		'status_code' => 301, 'query_mode' => 'drop', 'match_type' => 'exact',
		'path_version' => 2, 'review_state' => 'approved',
	), $overrides );
}
$r = SSI_Cloudflare_Redirects::compile( array( rule( 1, '/পুরনো', 'https://www.shongshoy.com/new/' ) ) );
check( ! is_wp_error( $r ) && 4 === count( $r['items'] ) && ! $r['skipped'], 'Bengali path creates four entries' );
$key = 'www.shongshoy.com' . SSI_Redirect_Path::url_path( '/পুরনো' ) . '/';
check( isset( $r['items'][ $key ] ), 'encoded path and trailing slash' );
check( ! $r['items'][ $key ]['redirect']['include_subdomains'], 'no subdomain expansion' );
$r = SSI_Cloudflare_Redirects::compile( array(
	rule( 2, '/loop', 'https://www.shongshoy.com/loop/' ),
	rule( 3, '/regex', 'https://www.shongshoy.com/x/', array( 'match_type' => 'regex' ) ),
	rule( 4, '/gone', '', array( 'status_code' => 410 ) ),
	rule( 5, '/legacy', 'https://www.shongshoy.com/x/', array( 'path_version' => 1 ) ),
	rule( 6, '/media', 'https://assets.shongshoy.com/a.jpg', array( 'query_mode' => 'preserve' ) ),
	rule( 7, '/wp-admin', 'https://www.shongshoy.com/x/' ),
	rule( 8, '/a%2fb', 'https://www.shongshoy.com/x/' ),
	rule( 9, '/review', 'https://www.shongshoy.com/x/', array( 'review_state' => 'review' ) ),
) );
check( ! is_wp_error( $r ) && ! $r['items'] && 8 === count( $r['skipped'] ), 'unsafe and unsupported rules retained locally' );
$r = SSI_Cloudflare_Redirects::compile( array(
	rule( 10, '/old', 'https://www.shongshoy.com/final/', array( 'query_mode' => 'preserve' ) ),
) );
check( $r['items']['www.shongshoy.com/old']['redirect']['preserve_query_string'], 'query preservation' );
$r = SSI_Cloudflare_Redirects::compile( array(
	rule( 11, '/old', 'https://www.shongshoy.com/final/' ),
	rule( 12, '/old/', 'https://www.shongshoy.com/other/' ),
) );
check( is_wp_error( $r ), 'duplicate normalized source rejected' );
$f = fopen( 'php://temp', 'r+' );
fwrite( $f, "\xEF\xBB\xBFURL,Last crawled\nhttps://www.shongshoy.com/a/,2026-12-01\nhttps://www.shongshoy.com/a/,2026-12-01\nhttps://www.shongshoy.com/b/,bad\n" );
rewind( $f );
$r = SSI_CF_GSC_Review::parse( $f );
fclose( $f );
check( 2 === count( $r ) && '' === $r[1]['last_crawled'], 'GSC CSV BOM, deduplication and date validation' );
$a = array( 'old' => array( 'redirect' => array( 'target_url' => 'old' ) ), 'unchanged' => array( 'redirect' => array( 'target_url' => 'same' ) ) );
$b = array( 'old' => array( 'redirect' => array( 'target_url' => 'new' ) ), 'unchanged' => $a['unchanged'], 'new' => array( 'redirect' => array( 'target_url' => 'added' ) ) );
$d = SSI_Cloudflare_Redirects::delta( $a, $b, array( 'old' => 'id1', 'unchanged' => 'id2' ) );
check( 1 === count( $d['remove'] ) && 2 === count( $d['add'] ) && isset( $d['remove']['old'] ), 'incremental change and addition' );
$d = SSI_Cloudflare_Redirects::delta( $a, array(), array( 'old' => 'id1', 'unchanged' => 'id2' ) );
check( 2 === count( $d['remove'] ) && ! $d['add'], 'empty rollback diff' );
check( is_wp_error( SSI_Cloudflare_Redirects::delta( $a, array(), array() ) ), 'missing remote ID rejected' );
echo "Cloudflare compile, delta and GSC parser tests passed.\n";
