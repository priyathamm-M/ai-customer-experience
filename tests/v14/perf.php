<?php
/**
 * 1.4.0 performance comparison: 1.3.0 search vs the local index at several
 * Knowledge Base sizes, through the full visitor reply path (AICXA_Responder::reply()).
 * Synthetic data only (aicxa_bench_* tables). For the comparison both engines read
 * the synthetic tables: every query to the live knowledge tables is redirected.
 * Usage: php perf.php <site_dir> [sizes, e.g. 100,1000,5000,20000] [runs]
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.45';
require $argv[1] . '/wp-load.php';
global $wpdb;
$sizes = isset( $argv[2] ) ? array_map( 'intval', explode( ',', $argv[2] ) ) : array( 100, 1000, 5000, 20000 );
$runs  = isset( $argv[3] ) ? (int) $argv[3] : 3;
wp_set_current_user( 0 );

$map = array();
foreach ( array( 'knowledge_chunks', 'knowledge', 'search_index', 'search_terms' ) as $t ) {
	$map[ '/`?\b' . preg_quote( AICXA_Database::table( $t ), '/' ) . '\b`?/' ] = $wpdb->prefix . 'aicxa_bench_' . $t;
}
$redirect = function ( $sql ) use ( $map ) { return preg_replace( array_keys( $map ), array_values( $map ), $sql ); };

function pct( array $v, $p ) { sort( $v ); return $v ? $v[ (int) floor( ( count( $v ) - 1 ) * $p ) ] : 0; }
function table_bytes( $name ) {
	global $wpdb;
	$wpdb->query( "ANALYZE TABLE {$name}" );
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT data_length d, index_length i FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name = %s', $name ) );
	return $r ? (int) $r->d + (int) $r->i : 0;
}
/** InnoDB FULLTEXT auxiliary tables (not included in information_schema.TABLES). */
function fts_bytes( $name ) {
	global $wpdb;
	$s  = $wpdb->suppress_errors( true );
	$id = $wpdb->get_var( $wpdb->prepare( 'SELECT TABLE_ID FROM information_schema.INNODB_SYS_TABLES WHERE NAME = %s', DB_NAME . '/' . $name ) );
	$sys = 'INNODB_SYS_TABLESPACES';
	if ( null === $id ) { $id = $wpdb->get_var( $wpdb->prepare( 'SELECT TABLE_ID FROM information_schema.INNODB_TABLES WHERE NAME = %s', DB_NAME . '/' . $name ) ); $sys = 'INNODB_TABLESPACES'; }
	$bytes = 0;
	if ( null !== $id ) {
		$hex   = sprintf( '%016x', (int) $id );
		$bytes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(ALLOCATED_SIZE),0) FROM information_schema.{$sys} WHERE NAME LIKE %s", DB_NAME . '/fts\\_' . $hex . '\\_%' ) );
		if ( ! $bytes ) { $bytes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(FILE_SIZE),0) FROM information_schema.{$sys} WHERE NAME LIKE %s", DB_NAME . '/fts\\_' . $hex . '\\_%' ) ); }
	}
	$wpdb->suppress_errors( $s );
	return $bytes;
}

list( $live_q, $unrelated ) = AICXA_Search_Benchmark::live_questions();
$questions = array();
foreach ( array_slice( AICXA_Search_Benchmark::TOPICS, 0, 30 ) as $i => $topic ) {
	$questions[] = array( 'How much does ' . $topic . ' cost and what is the ' . AICXA_Search_Benchmark::FACETS[ $i % 10 ] . '?', $topic );
	$questions[] = array( 'Tell me about your ' . $topic, $topic );
}
foreach ( $unrelated as $q ) { $questions[] = array( $q, '' ); }

$report = array();
echo "PHP " . PHP_VERSION . ', ' . $wpdb->db_server_info() . ', memory_limit ' . ini_get( 'memory_limit' ) . ', ' . count( $questions ) . " questions x {$runs} runs per engine\n";
foreach ( $sizes as $size ) {
	AICXA_Search_Benchmark::remove();
	$t0 = microtime( true );
	AICXA_Search_Benchmark::start( 1000 );
	update_option( AICXA_Search_Benchmark::OPTION_STATE, array_merge( AICXA_Search_Benchmark::state(), array( 'target' => $size ) ), false );
	do { $s = AICXA_Search_Benchmark::generate_batch( 30 ); } while ( 'complete' !== $s['status'] );
	$gen = microtime( true ) - $t0;
	$wpdb->query( "OPTIMIZE TABLE {$wpdb->prefix}aicxa_bench_knowledge_chunks, {$wpdb->prefix}aicxa_bench_search_index" );
	$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_bench_search_index" );
	// Totals of the synthetic store into the live statistics option for the redirected run (restored afterwards).
	$live_stats = get_option( AICXA_Search_Index::OPTION_STATS );
	update_option( AICXA_Search_Index::OPTION_STATS, get_option( 'aicxa_bench_stats' ) );
	$row = array( 'size' => $n, 'generate_s' => round( $gen, 1 ) );
	add_filter( 'query', $redirect );
	foreach ( array( 'legacy', 'index' ) as $engine ) {
		AICXA_Search_Index::$force = $engine;
		AICXA_Responder::reply( 'warm up question about local seo' );
		$times = array(); $mem = array(); $hits = 0; $count = 0; $false = 0; $engines = array();
		for ( $r = 0; $r < $runs; $r++ ) {
			foreach ( $questions as $q ) {
				if ( function_exists( 'memory_reset_peak_usage' ) ) { memory_reset_peak_usage(); }
				$before = memory_get_usage();
				$start  = microtime( true );
				$a      = AICXA_Responder::reply( $q[0] );
				$times[] = ( microtime( true ) - $start ) * 1000;
				$mem[]   = memory_get_peak_usage() - $before;
				if ( 0 === $r ) {
					$res = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q[0] ) );
					$engines[ $res['engine'] ] = true;
					if ( '' === $q[1] ) { $false += 'knowledge' === $a['source'] ? 1 : 0; continue; }
					$count++;
					$hits += ( $res['ranked'] && false !== stripos( $res['ranked'][0]['title'], $q[1] ) ) ? 1 : 0;
				}
			}
		}
		$row[ $engine ] = array(
			'engine'             => implode( ',', array_keys( $engines ) ),
			'p50'                => round( pct( $times, 0.5 ), 1 ),
			'p95'                => round( pct( $times, 0.95 ), 1 ),
			'max'                => round( max( $times ), 1 ),
			'mem_p95_mb'         => round( pct( $mem, 0.95 ) / 1048576, 2 ),
			'mem_max_mb'         => round( max( $mem ) / 1048576, 2 ),
			'precision_at_1'     => $count ? round( $hits / $count, 3 ) : 0,
			'answered_unrelated' => $false,
		);
	}
	AICXA_Search_Index::$force = '';
	remove_filter( 'query', $redirect );
	update_option( AICXA_Search_Index::OPTION_STATS, $live_stats );
	$chunks = $wpdb->prefix . 'aicxa_bench_knowledge_chunks';
	$index  = $wpdb->prefix . 'aicxa_bench_search_index';
	$terms  = $wpdb->prefix . 'aicxa_bench_search_terms';
	$row['storage'] = array(
		'passages_table_mb'   => round( table_bytes( $chunks ) / 1048576, 2 ),
		'old_fulltext_mb'     => round( fts_bytes( $chunks ) / 1048576, 2 ),
		'index_table_mb'      => round( ( table_bytes( $index ) + table_bytes( $terms ) ) / 1048576, 2 ),
		'new_fulltext_mb'     => round( fts_bytes( $index ) / 1048576, 2 ),
		'terms'               => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$terms}" ),
	);
	$report[] = $row;
	printf( "%6d passages | 1.3.0 p50 %6.1f p95 %6.1f max %6.1f ms mem %5.2f MB P@1 %.2f unrel %d | index p50 %6.1f p95 %6.1f max %6.1f ms mem %5.2f MB P@1 %.2f unrel %d | storage passages %.2f+%.2f MB, index %.2f+%.2f MB (%d terms) | generated in %.0f s\n",
		$n, $row['legacy']['p50'], $row['legacy']['p95'], $row['legacy']['max'], $row['legacy']['mem_max_mb'], $row['legacy']['precision_at_1'], $row['legacy']['answered_unrelated'],
		$row['index']['p50'], $row['index']['p95'], $row['index']['max'], $row['index']['mem_max_mb'], $row['index']['precision_at_1'], $row['index']['answered_unrelated'],
		$row['storage']['passages_table_mb'], $row['storage']['old_fulltext_mb'], $row['storage']['index_table_mb'], $row['storage']['new_fulltext_mb'], $row['storage']['terms'], $gen );
	echo '        engines used: 1.3.0=' . $row['legacy']['engine'] . ' index=' . $row['index']['engine'] . "\n";
}
AICXA_Search_Benchmark::remove();
file_put_contents( '/tmp/aicxa-perf-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.json', wp_json_encode( $report, JSON_PRETTY_PRINT ) );
