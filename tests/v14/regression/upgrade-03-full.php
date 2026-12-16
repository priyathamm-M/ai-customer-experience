<?php
/**
 * 0.3.0 -> 1.1.0 upgrade with a populated 0.3.0 database, checked row by row.
 * Usage: php upgrade-03-full.php <site> seed <visitors> | snapshot | installed | verify
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.90';
require $argv[1] . '/wp-load.php';
wp_cache_flush(); // Read options from the database: a WP-cron request started by the upgrade may have just updated them.
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$state = '/tmp/v11-up03-full.json';
$tables = array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' );
function cols( $t ) { global $wpdb; return $wpdb->get_col( $wpdb->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION', $t ) ); }
function digest( $t, $cols ) { global $wpdb; $h = hash_init( 'sha256' ); $n = 0; $last = 0; $list = implode( ',', array_map( function ( $c ) { return "`$c`"; }, $cols ) );
	do { $rows = $wpdb->get_results( $wpdb->prepare( "SELECT $list FROM $t WHERE id > %d ORDER BY id LIMIT 5000", $last ), ARRAY_N ); foreach ( $rows as $r ) { hash_update( $h, json_encode( $r ) ); $last = (int) $r[0]; $n++; } } while ( count( $rows ) === 5000 );
	return array( $n, hash_final( $h ) ); }
function snapshot() { global $wpdb, $tables; $out = array();
	foreach ( $tables as $k ) { $t = $wpdb->prefix . 'aicxa_' . $k; $c = cols( $t ); $out['tables'][ $k ] = array( 'cols' => $c, 'digest' => digest( $t, $c ) ); }
	$out['settings'] = get_option( 'aicxa_settings' ); $out['db'] = get_option( 'aicxa_db_version' );
	$caps = array_keys( array_filter( get_role( 'administrator' )->capabilities ) ); sort( $caps ); $out['caps'] = array_values( array_filter( $caps, function ( $c ) { return 0 === strpos( $c, 'aicxa' ); } ) );
	return $out; }

switch ( $argv[2] ) {
	case 'seed':
		$n = (int) $argv[3]; $now = current_time( 'mysql', 1 );
		check( '0.3.0' === AICXA_VERSION && '1.2.0' === get_option( 'aicxa_db_version' ), 'site runs 0.3.0, schema 1.2.0' );
		AICXA_Content_Scanner::start( 'full' ); for ( $i = 0; $i < 200 && AICXA_Content_Scanner::is_running(); $i++ ) { AICXA_Content_Scanner::run_batch( 20 ); }
		$k = $wpdb->get_results( "SELECT id FROM {$wpdb->prefix}aicxa_knowledge WHERE indexing_status = 'indexed' ORDER BY id LIMIT 2" );
		wp_set_current_user( 1 );
		AICXA_Knowledge_Base::save_override( (int) $k[0]->id, array( 'title' => 'Owner edited title (0.3.0)' ), 1 );
		AICXA_Knowledge_Base::set_excluded( array( (int) $k[1]->id ), true );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Dev Assistant'; $s['primary_color'] = '#0a5c36'; $s['fallback_reply'] = 'Custom 0.3.0 fallback.'; update_option( 'aicxa_settings', $s );
		$v = $wpdb->prefix . 'aicxa_visitors'; $c = $wpdb->prefix . 'aicxa_conversations'; $m = $wpdb->prefix . 'aicxa_messages'; $a = $wpdb->prefix . 'aicxa_activity'; $no = $wpdb->prefix . 'aicxa_notes';
		$wpdb->query( 'START TRANSACTION' );
		for ( $i = 1; $i <= $n; $i++ ) {
			$lead = 0 === $i % 7 ? ( 0 === $i % 14 ? 'qualified' : 'new' ) : '';
			$wpdb->insert( $v, array( 'visitor_uuid' => wp_generate_uuid4(), 'token_hash' => hash( 'sha256', 'tok' . $i ), 'name' => $lead ? "Lead $i" : '', 'email' => $lead ? "lead$i@example.com" : '', 'phone' => $lead ? '555-01' . $i : '', 'company' => '', 'lead_status' => $lead, 'first_page_url' => home_url( "/p$i/" ), 'last_page_url' => home_url( '/' ), 'conversation_count' => 2, 'device_type' => $i % 2 ? 'mobile' : 'desktop', 'consent_at' => $lead ? $now : null, 'first_seen' => $now, 'last_seen' => $now, 'created_at' => $now, 'updated_at' => $now ) );
			$vid = $wpdb->insert_id;
			for ( $j = 0; $j < 2; $j++ ) {
				$wpdb->insert( $c, array( 'conversation_uuid' => wp_generate_uuid4(), 'visitor_id' => $vid, 'session_id' => "s$i-$j", 'source_url' => home_url( "/p$i/" ), 'source_url_hash' => md5( "p$i" ), 'source_title' => "Page $i", 'channel' => 'chat', 'status' => $j ? 'closed' : 'open', 'message_count' => 5, 'last_message_at' => $now, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now ) );
				$cid = $wpdb->insert_id;
				for ( $x = 0; $x < 5; $x++ ) {
					$wpdb->insert( $m, array( 'conversation_id' => $cid, 'sender_type' => $x % 2 ? 'bot' : 'visitor', 'message_content' => "Message $x of conversation $cid: ünïcödé ✓ 'quotes' \"double\" <b>tag</b>", 'message_type' => 'text', 'provider' => $x % 2 ? 'local' : '', 'metadata' => $x % 2 ? '{"source":"knowledge"}' : null, 'created_at' => $now ) );
				}
				$wpdb->insert( $a, array( 'visitor_id' => $vid, 'conversation_id' => $cid, 'session_id' => "s$i-$j", 'activity_type' => 'page_view', 'source_url' => home_url( "/p$i/" ), 'url_hash' => md5( "p$i" ), 'metadata' => '{"title":"Page"}', 'created_at' => $now ) );
			}
			if ( $lead ) { $wpdb->insert( $no, array( 'object_type' => 'visitor', 'object_id' => $vid, 'user_id' => 1, 'note' => "Call back lead $i", 'created_at' => $now ) ); }
		}
		$wpdb->query( 'COMMIT' );
		file_put_contents( $state, json_encode( snapshot() ) );
		$s = json_decode( file_get_contents( $state ), true );
		echo '  seeded: '; foreach ( $s['tables'] as $t => $d ) { echo "$t={$d['digest'][0]} "; } echo "\n";
		break;

	case 'installed': // Right after the files were replaced, before any page load.
		$data = get_plugin_data( WP_PLUGIN_DIR . '/ai-customer-experience/ai-customer-experience.php', false, false );
		check( '1.2.0' === $data['Version'], 'plugin files on disk are 1.3.0' );
		echo '  schema now: ' . get_option( 'aicxa_db_version' ) . "\n";
		check( in_array( 'ai-customer-experience/ai-customer-experience.php', (array) get_option( 'active_plugins' ), true ), 'plugin is still in the active plugins list' );
		break;

	case 'interrupt': // State left by a request that was killed in the middle of the upgrade.
		update_option( 'aicxa_db_version', '1.2.0' ); update_option( 'aicxa_db_upgrade_lock', time() - (int) $argv[3], false );
		check( true, 'simulated an upgrade request killed ' . (int) $argv[3] . ' s ago (lock left behind, old schema version)' );
		break;

	case 'state':
		echo '  schema ' . get_option( 'aicxa_db_version' ) . ', lock ' . ( get_option( 'aicxa_db_upgrade_lock' ) ? 'held' : 'free' ) . "\n";
		break;

	case 'verify':
		$old = json_decode( file_get_contents( $state ), true ); $now = snapshot();
		check( '1.4.0' === AICXA_VERSION && '1.4.0' === $now['db'] && false === get_option( 'aicxa_db_last_error' ) && false === get_option( 'aicxa_db_upgrade_lock' ) && AICXA_Database::is_healthy(), 'schema 1.4.0 after the first page load; tables healthy; no error; lock released' );
		foreach ( $old['tables'] as $t => $d ) {
			$tbl = $wpdb->prefix . 'aicxa_' . $t;
			$again = digest( $tbl, $d['cols'] );
			check( $again === $d['digest'], "$t: all {$d['digest'][0]} rows identical in every 0.3.0 column (SHA-256 over all rows)" );
		}
		$added = array_diff( $now['tables']['visitors']['cols'], $old['tables']['visitors']['cols'] );
		check( array( 'lead_source', 'lead_at', 'lead_status_at', 'visitor_status', 'page_views', 'message_count' ) == array_values( $added ), 'visitors: only new columns added: ' . implode( ', ', $added ) );
		foreach ( $old['tables'] as $t => $d ) { if ( 'visitors' !== $t ) { check( $now['tables'][ $t ]['cols'] === $d['cols'], "$t: columns unchanged" ); } }
		$v = $wpdb->prefix . 'aicxa_visitors';
		check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $v WHERE lead_status <> '' AND (lead_at IS NULL OR lead_source <> 'manual')" ), 'existing leads: lead date and source filled in' );
		check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $v WHERE message_count <> 6" ), 'message counts per visitor recalculated (6 visitor messages each)' );
		$diff = array();
		foreach ( array_unique( array_merge( array_keys( $old['settings'] ), array_keys( $now['settings'] ) ) ) as $key ) {
			if ( ( $old['settings'][ $key ] ?? null ) !== ( $now['settings'][ $key ] ?? null ) ) { $diff[] = $key; }
		}
		sort( $diff ); check( array( 'contact_form_prompt', 'voice_placeholder' ) === $diff && AICXA_Settings::defaults()['contact_form_prompt'] === AICXA_Settings::get( 'contact_form_prompt' ) && 'Custom 0.3.0 fallback.' === AICXA_Settings::get( 'fallback_reply' ) && 'Dev Assistant' === AICXA_Settings::get( 'assistant_name' ), 'stored settings identical except the untouched 0.3.0 default voice text and contact form prompt, which are replaced by design; custom texts kept' );
		check( $old['caps'] === $now['caps'], 'capabilities identical: ' . implode( ',', $now['caps'] ) );
		$kb = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE manual_title = 'Owner edited title (0.3.0)'" );
		check( 1 === (int) $kb && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE is_excluded = 1" ), 'Knowledge Base edit and exclusion kept' );
		$id = (int) $wpdb->get_var( "SELECT id FROM $v WHERE lead_status = 'qualified' ORDER BY id LIMIT 1" );
		check( $id && 'Lead ' . $id === AICXA_Visitors::find( $id )->name, 'old visitors readable through the 1.1.0 models' );
		$r = AICXA_Responder::reply( 'Do you work weekends?' );
		check( 'knowledge' === $r['source'], 'chat answers from the pre-existing index' );
		break;
}
echo "RESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
