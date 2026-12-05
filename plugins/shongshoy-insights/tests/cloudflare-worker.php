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
function wp_next_scheduled( $hook ) { return false; }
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
$remote = new ReflectionMethod( SSI_Cloudflare_Redirects::class, 'remote' );
$submit = new ReflectionMethod( SSI_Cloudflare_Redirects::class, 'submit' );
$activation = new ReflectionMethod( SSI_Cloudflare_Redirects::class, 'check_activation' );
if ( PHP_VERSION_ID < 80100 ) {
	foreach ( array( $scan, $remote, $submit, $activation ) as $method ) {
		$method->setAccessible( true );
	}
}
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

$GLOBALS['fixtures'] = array(
	$fixture( $url, $meta ),
	$fixture( $url . '/items?per_page=500', array( $entry( 'one', 'd' ), $entry( 'two', 'e' ) ) ),
	$fixture( $url, $meta2 ),
);
check( is_wp_error( $remote->invoke( null, $cfg ) ), 'preview rejects same-count changes during readback' );
check( ! $GLOBALS['fixtures'], 'preview rechecks list metadata after final page' );
$GLOBALS['fixtures'] = array(
	$fixture( $url, $meta ),
	$fixture( $url . '/items?per_page=500', array( $entry( 'one', 'd' ) ), '0' ),
	$fixture( $url . '/items?per_page=500&cursor=0', array( $entry( 'two', 'e' ) ) ),
	$fixture( $url, $meta ),
);
$result = $remote->invoke( null, $cfg );
check( is_array( $result ) && 2 === count( $result ) && ! $GLOBALS['fixtures'], 'opaque cursor zero can be followed' );

$GLOBALS['opts'][SSI_Cloudflare_Redirects::DIRTY] = '1';
$result = $submit->invoke( null, $cfg, array(), array(), 'sync', array() );
$state = get_option( SSI_Cloudflare_Redirects::STATE );
check( is_string( $result ) && 'verified' === ( $state['status'] ?? '' ) && 'sync' === $state['kind'], 'matching inventories establish an automatic sync baseline' );
check( '0' === get_option( SSI_Cloudflare_Redirects::DIRTY ) && ! get_option( SSI_Cloudflare_Redirects::BACKUP ), 'matching inventories clear dirty status and need no snapshot' );

$rule = array(
	'action' => 'redirect',
	'enabled' => true,
	'action_parameters' => array( 'from_list' => array( 'name' => SSI_Cloudflare_Redirects::LIST_NAME, 'key' => 'http.request.full_uri' ) ),
	'expression' => '(http.host in {"shongshoy.com" "www.shongshoy.com"} and http.request.method in {"GET" "HEAD"} and http.request.full_uri in $ssi_shongshoy_redirects)',
);
$ruleset_url = 'https://api.cloudflare.com/client/v4/accounts/' . $cfg['account'] . '/rulesets/phases/http_request_redirect/entrypoint';
$GLOBALS['fixtures'] = array( $fixture( $ruleset_url, array( 'rules' => array( $rule ) ) ) );
check( is_string( $activation->invoke( null, $cfg ) ), 'documented activation rule is accepted' );
$rule['expression'] = str_replace( '"GET"', '"G ET"', $rule['expression'] );
$GLOBALS['fixtures'] = array( $fixture( $ruleset_url, array( 'rules' => array( $rule ) ) ) );
check( is_wp_error( $activation->invoke( null, $cfg ) ), 'whitespace inside a rule literal changes the expression' );

echo "Cloudflare mocked pagination, sync baseline and activation tests passed.\n";
