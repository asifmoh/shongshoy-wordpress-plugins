<?php
// Standalone mocked Cloudflare pagination and safety tests. No network.
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', __DIR__ );
class WP_Error {
	private $message;
	public function __construct( $code, $message ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_parse_url( $v, $part = -1 ) { return parse_url( $v, $part ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option( $k, $v, $autoload = false ) { $GLOBALS['opts'][$k] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][$k] ); return true; }
function wp_remote_retrieve_response_code( $r ) { return $r['status']; }
function wp_remote_retrieve_body( $r ) { return json_encode( $r['body'] ); }
function wp_safe_remote_request( $url, $args ) {
	$fixture = array_shift( $GLOBALS['fixtures'] );
	if ( ! $fixture || $url !== $fixture['url'] || 'GET' !== $args['method'] ) {
		throw new RuntimeException( 'Unexpected mocked HTTP call: ' . $url );
	}
	++$GLOBALS['calls'];
	return array( 'status' => 200, 'body' => $fixture['body'] );
}
function check( $ok, $message ) { if ( ! $ok ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); } }
require __DIR__ . '/../includes/class-ssi-cloudflare-redirects.php';
$cfg = array( 'account' => str_repeat( 'a', 32 ), 'list' => str_repeat( 'b', 32 ), 'token' => str_repeat( 'c', 32 ) );
$url = 'https://api.cloudflare.com/client/v4/accounts/' . $cfg['account'] . '/rules/lists/' . $cfg['list'];
$meta = array( 'id' => $cfg['list'], 'kind' => 'redirect', 'name' => SSI_Cloudflare_Redirects::LIST_NAME, 'description' => SSI_Cloudflare_Redirects::MARKER, 'num_items' => 2, 'modified_on' => '2026-12-01T00:00:00Z' );
$entry = static fn( $path, $id ) => array( 'id' => str_repeat( $id, 32 ), 'redirect' => array( 'source_url' => 'www.shongshoy.com/' . $path, 'target_url' => 'https://www.shongshoy.com/new/', 'status_code' => 301 ), 'comment' => 'test' );
$fixture = static fn( $u, $result, $after = '' ) => array( 'url' => $u, 'body' => array( 'success' => true, 'result' => $result, 'result_info' => array( 'cursors' => array( 'after' => $after ) ) ) );
$GLOBALS['opts'] = array();
$GLOBALS['calls'] = 0;
$GLOBALS['fixtures'] = array(
	$fixture( $url, $meta ),
	$fixture( $url . '/items?per_page=500', array( $entry( '%e0%a6%95', 'd' ) ), 'next' ),
	$fixture( $url . '/items?per_page=500&cursor=next', array( $entry( 'old', 'e' ) ) ),
	$fixture( $url, $meta ),
);
$scan = new ReflectionMethod( SSI_Cloudflare_Redirects::class, 'scan_remote' );
$scan->setAccessible( true );
$job = array( 'job_id' => 'test-job', 'current' => 'digest' );
$ids = array();
for ( $i = 1; $i <= 3; ++$i ) {
	$args = array( $cfg, $job, 'before', &$ids );
	check( null === $scan->invokeArgs( null, $args ), 'scan remains pending until final metadata' );
	check( $i === $GLOBALS['calls'], 'one request per scan step' );
}
$args = array( $cfg, $job, 'before', &$ids );
$result = $scan->invokeArgs( null, $args );
check( is_array( $result ) && 2 === count( $result ) && 4 === $GLOBALS['calls'], 'all pages and metadata read' );
check( isset( $ids['www.shongshoy.com/%E0%A6%95'] ), 'percent escapes normalized consistently' );
check( ! isset( $GLOBALS['opts'][SSI_Cloudflare_Redirects::SCAN] ), 'scan storage cleared' );
$meta2 = $meta;
$meta2['modified_on'] = '2026-12-01T00:00:01Z';
$GLOBALS['fixtures'] = array(
	$fixture( $url, $meta ),
	$fixture( $url . '/items?per_page=500', array( $entry( 'one', 'd' ), $entry( 'two', 'e' ) ) ),
	$fixture( $url, $meta2 ),
);
$args = array( $cfg, $job, 'before', &$ids );
check( null === $scan->invokeArgs( null, $args ), 'new scan initialized' );
check( null === $scan->invokeArgs( null, $args ), 'page staged' );
check( is_wp_error( $scan->invokeArgs( null, $args ) ), 'concurrent remote modification rejected' );
echo "Cloudflare mocked pagination tests passed.\n";
