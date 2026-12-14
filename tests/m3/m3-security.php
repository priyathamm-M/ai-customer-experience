<?php
/**
 * Capability and nonce protection of every Milestone 3 management action.
 * Usage: php m3-security.php <site_dir>
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';
define( 'WP_ADMIN', true );
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
global $wpdb;
$f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }

class AICXA_Test_Die extends Exception {}
class AICXA_Test_Redirect extends Exception {}
add_filter( 'wp_die_handler', function () { return function ( $message, $title = '', $args = array() ) { $code = is_array( $args ) && isset( $args['response'] ) ? $args['response'] : ( is_int( $title ) ? $title : 500 ); throw new AICXA_Test_Die( (string) $code . ' ' . ( is_string( $message ) ? wp_strip_all_tags( $message ) : '' ) ); }; } );
add_filter( 'wp_redirect', function ( $location ) { throw new AICXA_Test_Redirect( $location ); } );

$editor = wp_insert_user( array( 'user_login' => 'sec_ed_' . wp_rand(), 'user_pass' => 'x-pass-123', 'role' => 'editor', 'user_email' => wp_rand() . '@e.test' ) );
$kt     = AICXA_Database::table( 'knowledge' );
$rec    = (int) $wpdb->get_var( "SELECT id FROM {$kt} WHERE is_excluded = 0 ORDER BY id LIMIT 1" );
$before = $wpdb->get_row( $wpdb->prepare( "SELECT is_excluded, manual_title FROM {$kt} WHERE id = %d", $rec ), ARRAY_A );

$handlers = array(
	'kb bulk exclude'   => array( 'aicxa_kb_bulk', array( 'AICXA_Admin_Knowledge', 'handle_bulk' ), 'POST', array( 'bulk_action' => 'exclude', 'ids' => array( $rec ) ) ),
	'kb single exclude' => array( 'aicxa_kb_action', array( 'AICXA_Admin_Knowledge', 'handle_action' ), 'GET', array( 'do' => 'exclude', 'id' => $rec ) ),
	'kb single delete'  => array( 'aicxa_kb_action', array( 'AICXA_Admin_Knowledge', 'handle_action' ), 'GET', array( 'do' => 'delete', 'id' => $rec ) ),
	'kb save override'  => array( 'aicxa_kb_save', array( 'AICXA_Admin_Knowledge', 'handle_save' ), 'POST', array( 'id' => $rec, 'kb_title' => 'HACKED TITLE', 'kb_content' => '' ) ),
	'retry migration'   => array( 'aicxa_retry_migration', array( aicxa()->admin ? aicxa()->admin : new AICXA_Admin(), 'handle_retry_migration' ), 'POST', array() ),
	'remove legacy'     => array( 'aicxa_cleanup_legacy', array( aicxa()->admin ? aicxa()->admin : new AICXA_Admin(), 'handle_cleanup_legacy' ), 'POST', array() ),
	'sync legacy'       => array( 'aicxa_sync_legacy', array( aicxa()->admin ? aicxa()->admin : new AICXA_Admin(), 'handle_sync_legacy' ), 'POST', array() ),
	'repair tables'     => array( 'aicxa_repair_db', array( aicxa()->admin ? aicxa()->admin : new AICXA_Admin(), 'handle_repair_db' ), 'POST', array() ),
);

// Every handler must actually be reachable through admin-post.php.
foreach ( array( 'aicxa_kb_bulk', 'aicxa_kb_action', 'aicxa_kb_save', 'aicxa_retry_migration', 'aicxa_cleanup_legacy', 'aicxa_sync_legacy', 'aicxa_repair_db' ) as $a ) {
	check( false !== has_action( 'admin_post_' . $a ), "admin-post action {$a} is registered" );
	check( false === has_action( 'admin_post_nopriv_' . $a ), "admin-post action {$a} is not available to logged-out visitors" );
}

$call = function ( $h, $user, $nonce_mode ) {
	list( $action, $cb, $method, $params ) = $h;
	wp_set_current_user( $user );
	$_GET = $_POST = $_REQUEST = array();
	$nonce = 'valid' === $nonce_mode ? wp_create_nonce( $action ) : 'bad-nonce';
	$data  = array_merge( $params, array( '_wpnonce' => $nonce ) );
	if ( 'GET' === $method ) { $_GET = $data; } else { $_POST = $data; }
	$_REQUEST = $data;
	try {
		call_user_func( $cb );
		return 'returned';
	} catch ( AICXA_Test_Die $e ) {
		return 'died:' . $e->getMessage();
	} catch ( AICXA_Test_Redirect $e ) {
		return 'redirect:' . $e->getMessage();
	}
};

foreach ( $handlers as $label => $h ) {
	$r = $call( $h, $editor, 'valid' );
	check( 0 === strpos( $r, 'died:403' ), "{$label}: editor with a valid nonce is refused (HTTP 403)" );
	$r = $call( $h, 1, 'bad' );
	check( 0 === strpos( $r, 'died:' ) && false === strpos( $r, 'died:403 You do not' ), "{$label}: administrator with an invalid nonce is refused" );
}
$after = $wpdb->get_row( $wpdb->prepare( "SELECT is_excluded, manual_title FROM {$kt} WHERE id = %d", $rec ), ARRAY_A );
check( $before === $after && null !== $after, 'record unchanged after all refused requests (not excluded, not deleted, not edited)' );

// Valid requests work.
$r = $call( $handlers['kb single exclude'], 1, 'valid' );
check( 0 === strpos( $r, 'redirect:' ) && 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT is_excluded FROM {$kt} WHERE id = %d", $rec ) ), 'administrator with a valid nonce: exclude succeeds and redirects' );
$h = $handlers['kb single exclude']; $h[3]['do'] = 'include';
$call( $h, 1, 'valid' );
// Open redirect protection.
$h = $handlers['kb bulk exclude']; $h[3]['redirect_to'] = 'https://evil.example/steal'; $h[3]['ids'] = array( $rec );
$r = $call( $h, 1, 'valid' );
check( 0 === strpos( $r, 'redirect:' . admin_url( 'admin.php?page=aicxa-knowledge' ) ), 'redirect_to pointing off-site is replaced with the Knowledge Base screen' );
$h = $handlers['kb bulk exclude']; $h[3]['ids'] = array( $rec ); $call( $h, 1, 'valid' );
$h = $handlers['kb single exclude']; $h[3]['do'] = 'include'; $call( $h, 1, 'valid' );
// Unknown actions.
$h = $handlers['kb bulk exclude']; $h[3]['bulk_action'] = 'drop_tables';
$r = $call( $h, 1, 'valid' );
check( false !== strpos( $r, 'kb_no_action' ), 'unknown bulk action rejected' );
// Admin pages.
wp_set_current_user( $editor );
check( ! current_user_can( AICXA_Capabilities::MANAGE ) && ! current_user_can( AICXA_Capabilities::VIEW ), 'editor has no plugin capabilities (menu and pages unavailable)' );
// REST.
wp_set_current_user( $editor );
foreach ( array( array( 'GET', '/aicxa/v1/scanner/status' ), array( 'POST', '/aicxa/v1/scanner/items' ), array( 'GET', '/aicxa/v1/scanner/items/' . $rec ) ) as $r ) {
	$req = new WP_REST_Request( $r[0], $r[1] );
	if ( 'POST' === $r[0] ) { $req->set_param( 'action', 'exclude' ); $req->set_param( 'ids', array( $rec ) ); }
	$st = rest_do_request( $req )->get_status();
	check( 403 === $st, "REST {$r[0]} {$r[1]} as editor → {$st}" );
}
wp_set_current_user( 0 );
$st = rest_do_request( new WP_REST_Request( 'GET', '/aicxa/v1/scanner/items/' . $rec ) )->get_status();
check( 401 === $st, "REST record detail as anonymous visitor → {$st}" );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );
echo $f ? "SECURITY FAILED ($f failed, $p passed)\n" : "SECURITY OK ($p passed)\n";
exit( $f ? 1 : 0 );
