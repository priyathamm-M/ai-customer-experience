<?php
/**
 * Upgrade 1.3.0 -> 1.4.0 with data, answers during the build, rollback, upgrade again.
 * Usage: php upgrade-13.php <site> before|after|rolledback|reupgraded
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.151';
require $argv[1] . '/wp-load.php';
wp_cache_flush();
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
/** Rows of every 1.3.0 table (count + checksum of all columns), settings, schema version. */
function digest() { global $wpdb; $o = array(); foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) { $tbl = $wpdb->prefix . 'aicxa_' . $t; $o[ $t ] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tbl" ), md5( json_encode( $wpdb->get_results( "SELECT * FROM $tbl ORDER BY id", ARRAY_N ) ) ) ); } $o['settings'] = get_option( 'aicxa_settings' ); return $o; }
function say( &$cred, $text ) { list( $st, $m ) = call( 'message', $cred + array( 'message' => $text ) ); if ( 200 !== $st ) return array( 'text' => '', 'status' => $st ); $cred['conversation'] = $m['conversation']; $b = end( $m['messages'] ); $b['status'] = $st; return $b; }
function engine( $q ) { $r = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q ) ); return $r['engine']; }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" );
$state = '/tmp/v14-upgrade13.json';
$q = 'What hardware do your dedicated servers have?';
wp_set_current_user( 0 );
switch ( $argv[2] ) {
	case 'before':
		check( '1.3.0' === AICXA_VERSION && '1.3.0' === get_option( 'aicxa_db_version' ), 'site runs 1.3.0 (schema 1.3.0)' );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Upgrade Bot'; $s['related_words'] = "baremetal, dedicated"; $s['kb_answers'] = true; $s['contact_require_consent'] = false; update_option( 'aicxa_settings', $s );
		list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $g = array( 'visitor' => $a['visitor'], 'token' => $a['token'] );
		$b = say( $g, $q );
		check( 200 === $b['status'] && false !== strpos( $b['text'], 'Intel Xeon' ), '1.3.0 answers from website content' );
		list( $st ) = call( 'details', $g + array( 'name' => 'Upgrade Lead', 'email' => 'upgrade.lead@example.com' ) );
		$k = $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}aicxa_knowledge ORDER BY id LIMIT 1" );
		AICXA_Knowledge_Base::set_excluded( array( (int) $k ), true );
		check( 200 === $st, '1.3.0 data: guest conversation, lead details, an excluded record' );
		file_put_contents( $state, json_encode( array( 'fp' => digest(), 'g' => $g, 'answer' => $b['text'], 'excluded' => (int) $k ) ) );
		break;
	case 'after':
		$o = json_decode( file_get_contents( $state ), true ); $now = digest();
		check( '1.4.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin is 1.4.0 and still active' );
		check( '1.4.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy(), 'schema upgraded to 1.4.0, healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) { check( $o['fp'][ $t ] === $now[ $t ], "table {$t}: every row unchanged ({$now[$t][0]} rows)" ); }
		$missing = array_diff_key( $o['fp']['settings'], $now['settings'] ); $changed = array_filter( array_keys( $o['fp']['settings'] ), function ( $k ) use ( $o, $now ) { return isset( $now['settings'][ $k ] ) && $now['settings'][ $k ] !== $o['fp']['settings'][ $k ]; } );
		check( ! $missing && ! $changed, 'all 1.3.0 settings kept with their values' );
		check( 'auto' === AICXA_Settings::get( 'search_engine' ) && '' === AICXA_Settings::get( 'pii_allowlist' ), 'new settings have their defaults' );
		foreach ( array( 'search_index', 'search_terms' ) as $t ) { check( (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aicxa_' . $t ) ), "new table {$t} created" ); }
		$b = AICXA_Search_Index::build_state();
		check( in_array( $b['status'], array( 'pending', 'building' ), true ), 'index build queued in the background (' . $b['status'] . ')' );
		check( 'legacy' === engine( $q ), 'during the build: the 1.3.0 search is used' );
		$g = $o['g'];
		$bot = say( $g, $q );
		check( 200 === $bot['status'] && $bot['text'] === $o['answer'], 'during the build: same answer as 1.3.0, in the existing conversation' );
		$steps = 0; do { $b = AICXA_Search_Index::build_batch( 0.0001 ); $steps++; if ( 'building' === $b['status'] && 1 === $steps ) { check( 'legacy' === engine( $q ), 'build half-way: still the 1.3.0 search (' . $b['done'] . ' records done)' ); } } while ( 'complete' !== $b['status'] && $steps < 500 );
		check( 'complete' === $b['status'] && 'index' === engine( $q ), "build complete in {$steps} batches: the index is used" );
		$bot = say( $g, $q );
		check( false !== strpos( $bot['text'], 'Intel Xeon' ), 'after the build: answered from the index' );
		check( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_search_index WHERE knowledge_id = %d", $o['excluded'] ) ), 'the record excluded in 1.3.0 is not indexed' );
		break;
	case 'rolledback':
		$o = json_decode( file_get_contents( $state ), true ); $now = digest();
		check( '1.3.0' === AICXA_VERSION && '1.3.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy(), 'rolled back to 1.3.0: schema check passes' );
		foreach ( array( 'visitors', 'knowledge', 'knowledge_chunks' ) as $t ) { check( $now[ $t ][0] >= $o['fp'][ $t ][0], "table {$t} kept ({$now[$t][0]} rows)" ); }
		$g = $o['g']; $bot = say( $g, $q );
		check( 200 === $bot['status'] && false !== strpos( $bot['text'], 'Intel Xeon' ), '1.3.0 still answers after the rollback' );
		check( (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aicxa_search_index' ) ), '1.4.0 tables left in place (unused by 1.3.0)' );
		// Content changes while 1.3.0 runs: the index is not maintained.
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Rollback Page', 'post_status' => 'publish', 'post_content' => '<p>During the rollback we started selling florinite crates.</p>' ) );
		AICXA_Change_Detector::flush(); for ( $i = 0; $i < 20; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
		break;
	case 'reupgraded':
		check( '1.4.0' === AICXA_VERSION && '1.4.0' === get_option( 'aicxa_db_version' ), 'upgraded again to 1.4.0' );
		$b = AICXA_Search_Index::build_state();
		check( in_array( $b['status'], array( 'pending', 'building' ), true ), 'index rebuilt after the rollback (' . $b['status'] . ')' );
		do { $b = AICXA_Search_Index::build_batch( 2 ); } while ( 'complete' !== $b['status'] );
		$r = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( 'Do you sell florinite crates?' ) );
		check( 'index' === $r['engine'] && $r['ranked'] && 'Rollback Page' === $r['ranked'][0]['title'], 'content added while 1.3.0 ran is in the index' );
		break;
}
echo "RESULT: {$p} passed, {$f} failed\n";
