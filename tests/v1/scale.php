<?php
/** Large data: 20k visitors, 40k conversations, 200k messages (+ 5k-record knowledge base). Usage: php scale.php <site> seed|measure */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function timed( $fn ) { $t = microtime( true ); $r = $fn(); return array( $r, (int) round( ( microtime( true ) - $t ) * 1000 ) ); }
$t = AICXA_Database::tables();
if ( 'seed' === $argv[2] ) {
	$wpdb->query( "SET SESSION unique_checks=0" );
	$now = time();
	for ( $b = 0; $b < 20; $b++ ) {
		$rows = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$n = $b * 1000 + $i;
			$d = gmdate( 'Y-m-d H:i:s', $now - ( $n % 365 ) * DAY_IN_SECONDS - $n );
			$lead = 0 === $n % 10 ? array( 'new', 'qualified', 'contacted', 'converted', 'closed' )[ $n % 5 ] : '';
			$rows[] = $wpdb->prepare( '(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)', wp_generate_uuid4(), hash( 'sha256', 'v' . $n ), $lead ? "Lead $n" : null, $lead ? "lead$n@example.com" : null, $lead, $lead ? $d : null, $lead ? 'contact_form' : '', $d, $d, $d, $d );
		}
		$wpdb->query( "INSERT INTO {$t['visitors']} (visitor_uuid, token_hash, name, email, lead_status, lead_at, lead_source, first_seen, last_seen, created_at, updated_at) VALUES " . implode( ',', $rows ) );
	}
	$min = (int) $wpdb->get_var( "SELECT MIN(id) FROM {$t['visitors']}" );
	for ( $b = 0; $b < 40; $b++ ) {
		$rows = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$n = $b * 1000 + $i;
			$d = gmdate( 'Y-m-d H:i:s', $now - ( $n % 365 ) * DAY_IN_SECONDS - $n );
			$rows[] = $wpdb->prepare( '(%s,%d,%s,%s,%s,%s,%d,%s,%s,%s,%s)', wp_generate_uuid4(), $min + ( $n % 20000 ), home_url( '/page-' . ( $n % 50 ) . '/' ), md5( home_url( '/page-' . ( $n % 50 ) . '/' ) ), 'Page ' . ( $n % 50 ), 0 === $n % 3 ? 'closed' : 'open', 5, $d, $d, $d, $d );
		}
		$wpdb->query( "INSERT INTO {$t['conversations']} (conversation_uuid, visitor_id, source_url, source_url_hash, source_title, status, message_count, last_message_at, started_at, created_at, updated_at) VALUES " . implode( ',', $rows ) );
	}
	$cmin = (int) $wpdb->get_var( "SELECT MIN(id) FROM {$t['conversations']}" );
	$words = array( 'delivery', 'price', 'opening', 'hours', 'refund', 'warranty', 'parking', 'cake', 'order', 'booking' );
	for ( $b = 0; $b < 200; $b++ ) {
		$rows = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$n = $b * 1000 + $i;
			$c = $cmin + intdiv( $n, 5 );
			$d = gmdate( 'Y-m-d H:i:s', $now - ( intdiv( $n, 5 ) % 365 ) * DAY_IN_SECONDS - $n );
			$vis = 0 === $n % 2;
			$rows[] = $wpdb->prepare( '(%d,%s,%s,%s,%s,%s)', $c, $vis ? 'visitor' : 'bot', $vis ? 'Question about ' . $words[ $n % 10 ] . " number $n" : 'Automated answer', 'text', $vis ? null : '{"source":"' . ( 0 === $n % 3 ? 'knowledge' : 'fallback' ) . '"}', $d );
		}
		$wpdb->query( "INSERT INTO {$t['messages']} (conversation_id, sender_type, message_content, message_type, metadata, created_at) VALUES " . implode( ',', $rows ) );
	}
	$wpdb->query( "UPDATE {$t['visitors']} v SET conversation_count = (SELECT COUNT(*) FROM {$t['conversations']} c WHERE c.visitor_id = v.id)" );
	echo 'seeded: visitors ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$t['visitors']}" ) . ', conversations ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$t['conversations']}" ) . ', messages ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$t['messages']}" ) . "\n";
	exit;
}
$limit = function ( $ms, $max ) { return $ms <= $max; };
list( $r, $ms ) = timed( function () { return AICXA_Visitors::query( array() ); } );
check( 20000 <= $r['total'] && $limit( $ms, 300 ), "visitors list, page 1 of {$r['total']}: {$ms} ms" );
list( $r, $ms ) = timed( function () { return AICXA_Visitors::query( array( 'page' => 900, 'orderby' => 'name', 'order' => 'asc' ) ); } );
check( $limit( $ms, 800 ), "visitors list sorted by name, page 900: {$ms} ms" );
list( $r, $ms ) = timed( function () { return AICXA_Visitors::query( array( 'view' => 'leads', 'lead_status' => 'new', 'search' => 'lead1' ) ); } );
check( $r['total'] > 0 && $limit( $ms, 500 ), "visitor search + lead filter ({$r['total']} found): {$ms} ms" );
list( $r, $ms ) = timed( function () { return AICXA_Conversations::query( array( 'status' => 'active' ) ); } );
check( 40000 <= $r['total'] && 20 === count( $r['items'] ) && $limit( $ms, 800 ), "conversations list, page 1 of {$r['total']} (with first message): {$ms} ms" );
list( $r, $ms ) = timed( function () { return AICXA_Conversations::query( array( 'search' => 'opening number 1002' ) ); } );
check( $r['total'] >= 1 && $limit( $ms, 3000 ), "conversation search in 200,000 message texts ({$r['total']} found): {$ms} ms" );
list( $r, $ms ) = timed( function () { $x = AICXA_Analytics::date_range( '365' ); return AICXA_Analytics::range( $x['from'], $x['to'] ); } );
check( $r['conversations'] > 30000 && $limit( $ms, 3000 ), "analytics for 12 months ({$r['conversations']} conversations, {$r['visitor_messages']} visitor messages): {$ms} ms" );
list( $r, $ms ) = timed( function () { return AICXA_Analytics::overview(); } );
check( $limit( $ms, 1000 ), "dashboard totals: {$ms} ms" );
$mem0 = memory_get_usage( true );
list( $rows, $ms ) = timed( function () { $out = fopen( '/tmp/v1-export-messages.csv', 'w' ); $n = AICXA_Export::write( $out, 'messages', array( 'contact' => true ) ); fclose( $out ); return $n; } );
$peak = round( memory_get_peak_usage( true ) / 1048576 );
check( 200000 <= $rows && $limit( $ms, 120000 ), "CSV export of {$rows} messages: " . round( $ms / 1000, 1 ) . ' s, ' . round( filesize( '/tmp/v1-export-messages.csv' ) / 1048576, 1 ) . ' MB file' );
check( $peak < 256, "export memory stays bounded (peak {$peak} MB for the whole run)" );
list( $rows, $ms ) = timed( function () { $out = fopen( 'php://memory', 'w' ); $n = AICXA_Export::write( $out, 'visitors', array( 'contact' => true ) ); fclose( $out ); return $n; } );
check( 20000 <= $rows && $limit( $ms, 30000 ), "CSV export of {$rows} visitors: {$ms} ms" );
$kb = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['knowledge']} WHERE indexing_status = 'indexed'" );
$times = array();
foreach ( array( 'Do you work weekends?', 'How much is the chocolate truffle cake?', 'what are your shipping options', 'tell me about library item 2500', 'xqzv nothing matches' ) as $q ) {
	list( $r, $ms ) = timed( function () use ( $q ) { return AICXA_Responder::reply( $q ); } );
	$times[] = $ms;
}
check( max( $times ) <= 1500, "chat reply time with {$kb} indexed records: " . implode( ', ', $times ) . ' ms' );
$s = get_option( 'aicxa_settings' ); $s['auto_close_hours'] = 24; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
$wpdb->query( "UPDATE {$t['conversations']} SET status = 'open', ended_at = NULL" ); // repeatable
list( $r, $ms ) = timed( function () { return AICXA_Maintenance::close_inactive(); } );
check( $r > 20000 && $limit( $ms, 60000 ), "maintenance closes {$r} inactive conversations in batches: " . round( $ms / 1000, 1 ) . ' s' );
$open = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['conversations']} WHERE status = 'open' AND last_message_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)" );
check( 0 === $open, 'no inactive open conversations left' );
echo 'peak memory: ' . round( memory_get_peak_usage( true ) / 1048576 ) . " MB\n";
echo $f ? "SCALE FAILED ($f failed, $p passed)\n" : "SCALE OK ($p passed)\n";
