<?php
// Standalone deterministic tests, no WordPress boot or Cloudflare credentials.
// Run: php tests/cloudflare-compile.php
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
	public function __construct( $code, $message ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_parse_url( $value, $component = -1 ) { return parse_url( $value, $component ); }
function sanitize_title_for_query( $value ) { return $value; }
function get_post_types( $args, $output ) { return array( 'post' ); }
function get_post_meta( $id, $key, $single ) { return array( 'old' ); }
function get_permalink( $post ) { return 'https://www.shongshoy.com/current/'; }
class SSI_DB {
	public static function table( $name ) { return $name; }
}
class SSI_Utils {
	public static function is_bot_probe_path( $path ) { return false; }
}
class WP_Query {
	public $posts;
	public function __construct( $args ) {
		$current = (object) array( 'ID' => 1, 'post_name' => 'old' );
		$historical = (object) array( 'ID' => 2, 'post_name' => 'current' );
		$this->posts = isset( $args['post_name__in'] )
			? ( $GLOBALS['truncate_current_slugs'] ? array_fill( 0, $args['posts_per_page'], $current ) : array() )
			: array( $historical );
	}
}
class SSI_Redirects {
	public static function suggested_target( $path ) { return ''; }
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
	rule( 13, '/old:article', 'https://www.shongshoy.com/x/' ),
) );
check( ! is_wp_error( $r ) && ! $r['items'] && 9 === count( $r['skipped'] ), 'unsafe and unsupported rules retained locally, including paths whose encoding changes the match' );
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
$GLOBALS['wpdb'] = new class {
	public $last_error = '';
	public function get_results( $query, $format ) { return array(); }
};
$candidates = new ReflectionMethod( SSI_CF_GSC_Review::class, 'candidates' );
if ( PHP_VERSION_ID < 80100 ) {
	$candidates->setAccessible( true );
}
$reported = array( array( 'url' => 'https://www.shongshoy.com/old/' ) );
$GLOBALS['truncate_current_slugs'] = true;
$r = $candidates->invoke( null, $reported );
check( '' === $r[0]['candidate'], 'truncated current slug search cannot suggest a historical match' );
$GLOBALS['truncate_current_slugs'] = false;
$r = $candidates->invoke( null, $reported );
check( 'https://www.shongshoy.com/current/' === $r[0]['candidate'], 'a complete current slug search allows a unique historical match' );
$a = array( 'old' => array( 'redirect' => array( 'target_url' => 'old' ) ), 'unchanged' => array( 'redirect' => array( 'target_url' => 'same' ) ) );
$b = array( 'old' => array( 'redirect' => array( 'target_url' => 'new' ) ), 'unchanged' => $a['unchanged'], 'new' => array( 'redirect' => array( 'target_url' => 'added' ) ) );
$d = SSI_Cloudflare_Redirects::delta( $a, $b, array( 'old' => 'id1', 'unchanged' => 'id2' ) );
check( 1 === count( $d['remove'] ) && 2 === count( $d['add'] ) && isset( $d['remove']['old'] ), 'incremental change and addition' );
$d = SSI_Cloudflare_Redirects::delta( $a, array(), array( 'old' => 'id1', 'unchanged' => 'id2' ) );
check( 2 === count( $d['remove'] ) && ! $d['add'], 'empty rollback diff' );
check( is_wp_error( SSI_Cloudflare_Redirects::delta( $a, array(), array() ) ), 'missing remote ID rejected' );
echo "Cloudflare compile, delta and GSC parser tests passed.\n";
