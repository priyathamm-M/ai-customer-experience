<?php
/**
 * Large knowledge-base performance test (5,000+ records). Usage: php m3-large.php <site_dir>
 * Expects the site to have been seeded with m2-cron-large.php seed 5000.
 */
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
wp_set_current_user( 1 );
global $wpdb;
$f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function timed( $fn ) { $t = microtime( true ); $r = $fn(); return array( $r, round( ( microtime( true ) - $t ) * 1000 ) ); }

$s = get_option( 'aicxa_settings' ); $s['post_types'] = array( 'page', 'post' ); $s['batch_size'] = 25; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
list( , $ms ) = timed( function () { AICXA_Content_Scanner::start( 'full' ); for ( $i = 0; $i < 2000 && AICXA_Content_Scanner::is_running(); $i++ ) { AICXA_Content_Scanner::run_batch( 20 ); } } );
$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . AICXA_Database::table( 'knowledge' ) );
check( $total >= 5000, "scanned {$total} records in " . round( $ms / 1000, 1 ) . 's' );
$mem0 = memory_get_peak_usage( true );

$limits = array();
$q = function ( $label, $args, $max_ms, $expect = null ) use ( &$limits ) {
	list( $r, $ms ) = timed( function () use ( $args ) { return AICXA_Knowledge_Base::kb_query( $args ); } );
	$ok = $ms <= $max_ms && ( null === $expect || $expect( $r ) );
	check( $ok, sprintf( '%-48s %5d ms (limit %d) total=%d', $label, $ms, $max_ms, $r['total'] ) );
	return $r;
};
$q( 'list, default sort, page 1', array(), 500 );
$q( 'list, sort by title, page 200 (deep)', array( 'orderby' => 'title', 'order' => 'asc', 'page' => 200, 'per_page' => 25 ), 800, function ( $r ) { return 25 === count( $r['items'] ); } );
$q( 'search everywhere "LIBMARK4321"', array( 'search' => 'LIBMARK4321' ), 1500, function ( $r ) { return 1 === $r['total']; } );
$q( 'search content "practical advice"', array( 'search' => 'practical advice', 'search_in' => 'content', 'per_page' => 20 ), 1500, function ( $r ) { return $r['total'] >= 5000; } );
$q( 'search title "Library item 25"', array( 'search' => 'Library item 25', 'search_in' => 'title' ), 500, function ( $r ) { return $r['total'] >= 1; } );
$q( 'search SKU "NO-SUCH-SKU"', array( 'search' => 'NO-SUCH-SKU', 'search_in' => 'sku' ), 500, function ( $r ) { return 0 === $r['total']; } );
$q( 'filter type=page + status=indexed', array( 'content_type' => 'page', 'status' => 'indexed' ), 500, function ( $r ) { return $r['total'] >= 1000; } );
$q( 'filter last indexed date range', array( 'date_field' => 'last_indexed', 'date_from' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ), 500 );
$q( 'per_page 1000 requested (capped)', array( 'per_page' => 1000 ), 800, function ( $r ) { return 100 === count( $r['items'] ); } );

list( $stats, $ms ) = timed( function () { return AICXA_Knowledge_Base::stats(); } );
check( $ms <= 500 && $stats['total'] === $total, sprintf( '%-48s %5d ms', 'dashboard statistics', $ms ) );

list( $ids, $ms ) = timed( function () { return AICXA_Admin_Knowledge::matching_ids( AICXA_Admin_Knowledge::filters_from( array() ) ); } );
check( count( $ids ) === $total && $ms <= 15000, sprintf( '%-48s %5d ms (%d ids)', '"all matching" selection', $ms, count( $ids ) ) );
list( $n, $ms ) = timed( function () use ( $ids ) { return AICXA_Admin_Knowledge::apply( 'exclude', $ids ); } );
check( $n === $total && $ms <= 15000, sprintf( '%-48s %5d ms (%d)', 'bulk exclude all', $ms, $n ) );
list( $n, $ms ) = timed( function () use ( $ids ) { return AICXA_Admin_Knowledge::apply( 'include', $ids ); } );
check( $n === $total && $ms <= 15000, sprintf( '%-48s %5d ms (%d)', 'bulk include all', $ms, $n ) );
list( $n, $ms ) = timed( function () use ( $ids ) { return AICXA_Knowledge_Base::queue_manual( $ids ); } );
check( $n === $total && $ms <= 15000, sprintf( '%-48s %5d ms (%d)', 'bulk reindex all (queue)', $ms, $n ) );
list( , $ms ) = timed( function () { for ( $i = 0; $i < 2000; $i++ ) { if ( ! AICXA_Content_Scanner::run_batch( 20 )['more'] ) { break; } } } );
$left = AICXA_Knowledge_Base::counts()['queued_other'];
check( 0 === $left, sprintf( 'bulk reindex of %d records processed in background batches: %.1fs', $total, $ms / 1000 ) );

// Record view data and override save on a large site.
$id = (int) $ids[ (int) floor( count( $ids ) / 2 ) ];
list( , $ms ) = timed( function () use ( $id ) { $r = AICXA_Knowledge_Base::get( $id ); AICXA_Knowledge_Base::effective( $r ); AICXA_Knowledge_Base::chunks( $id ); } );
check( $ms <= 200, sprintf( '%-48s %5d ms', 'record view data', $ms ) );
list( , $ms ) = timed( function () use ( $id ) { AICXA_Knowledge_Base::save_override( $id, array( 'title' => 'Edited on a big site' ), 1 ); } );
check( $ms <= 500 && 1 === AICXA_Knowledge_Base::kb_query( array( 'status' => 'overridden' ) )['total'], sprintf( '%-48s %5d ms', 'save override', $ms ) );

$peak = memory_get_peak_usage( true );
check( $peak <= 256 * 1048576, sprintf( 'peak memory %.0f MB for the whole run (after scan: %.0f MB)', $peak / 1048576, $mem0 / 1048576 ) );
echo $f ? "LARGE FAILED ($f failed, $p passed)\n" : "LARGE OK ($p passed)\n";
exit( $f ? 1 : 0 );
