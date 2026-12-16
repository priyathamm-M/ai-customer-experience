<?php
/**
 * Upgrade 0.3.0 -> 1.3.0 with existing data. Usage: php upgrade-03.php <site> before|after|interrupt
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
wp_cache_flush(); // Read options from the database: a WP-cron request started by the upgrade may have just updated them.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$state = '/tmp/v1-upgrade-state.json';
// Fingerprint of everything that must survive: each table's rows (checksum), settings, caps, KB overrides.
function fingerprint() {
	global $wpdb;
	$out = array();
	foreach ( array( 'visitors', 'conversations', 'messages', 'knowledge', 'knowledge_chunks', 'activity', 'notes' ) as $t ) {
		$name = $wpdb->prefix . 'aicxa_' . $t;
		$out[ $t . '_rows' ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $name" );
	}
	$out['knowledge_data'] = md5( json_encode( $wpdb->get_results( "SELECT id, post_id, title, extracted_content, structured_data, manual_title, manual_content, manual_data, has_override, is_excluded, indexing_status, content_hash, last_indexed FROM {$wpdb->prefix}aicxa_knowledge ORDER BY id", ARRAY_A ) ) );
	$out['overrides']      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE has_override = 1" );
	$out['excluded']       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE is_excluded = 1" );
	$out['chunks_data']    = md5( json_encode( $wpdb->get_results( "SELECT knowledge_id, chunk_index, content FROM {$wpdb->prefix}aicxa_knowledge_chunks ORDER BY knowledge_id, chunk_index", ARRAY_A ) ) );
	$out['caps']           = array_values( array_filter( array_keys( get_role( 'administrator' )->capabilities ), function ( $c ) { return 0 === strpos( $c, 'aicxa_' ); } ) );
	sort( $out['caps'] );
	$out['tables']         = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'aicxa_' ) . '%' ) );
	$out['scan_state']     = get_option( 'aicxa_scan_state' );
	return $out;
}

switch ( $argv[2] ) {
	case 'before':
		check( '0.3.0' === AICXA_VERSION && '1.2.0' === get_option( 'aicxa_db_version' ), 'site runs 0.3.0, schema 1.2.0' );
		AICXA_Content_Scanner::start( 'full' );
		for ( $i = 0; $i < 60; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
		$ids = $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}aicxa_knowledge WHERE indexing_status = 'indexed' ORDER BY id LIMIT 3" );
		AICXA_Knowledge_Base::save_override( (int) $ids[0], array( 'title' => 'Edited title before upgrade', 'content' => "## Edited\n\nManual text kept across upgrade." ), 1 );
		AICXA_Knowledge_Base::set_excluded( array( (int) $ids[1] ), true );
		// Visitor data as stored by 0.3.0's schema (rows created directly; 0.3.0 had no widget).
		$now = current_time( 'mysql', true );
		$wpdb->insert( $wpdb->prefix . 'aicxa_visitors', array( 'visitor_uuid' => wp_generate_uuid4(), 'token_hash' => str_repeat( 'a', 64 ), 'name' => 'Old Lead', 'email' => 'old@example.com', 'lead_status' => 'qualified', 'first_seen' => $now, 'last_seen' => $now, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => $now ) );
		$vid = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->prefix . 'aicxa_conversations', array( 'conversation_uuid' => wp_generate_uuid4(), 'visitor_id' => $vid, 'status' => 'open', 'message_count' => 3, 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now ) );
		$cid = (int) $wpdb->insert_id;
		foreach ( array( 'visitor', 'bot', 'visitor' ) as $sender ) {
			$wpdb->insert( $wpdb->prefix . 'aicxa_messages', array( 'conversation_id' => $cid, 'sender_type' => $sender, 'message_content' => 'old message', 'created_at' => $now ) );
		}
		$wpdb->insert( $wpdb->prefix . 'aicxa_notes', array( 'object_type' => 'visitor', 'object_id' => $vid, 'user_id' => 1, 'note' => 'Old note', 'created_at' => $now ) );
		$s = get_option( 'aicxa_settings' );
		$s['voice_placeholder'] = 'Our own voice text';      // customised: must be kept
		$s['assistant_name']    = 'Bakery Helper';           // customised: must be kept
		$s['primary_color']     = '#aa3355';
		update_option( 'aicxa_settings', $s );
		$s = get_option( 'aicxa_settings' );
		check( 0 === strpos( $s['fallback_reply'], 'Thanks for your message. This chat is in demo mode' ), 'fallback reply is the untouched 0.3.0 default' );
		$fp = fingerprint();
		$fp['settings'] = $s;
		file_put_contents( $state, json_encode( $fp ) );
		check( $fp['overrides'] >= 1 && $fp['excluded'] >= 1 && $fp['knowledge_rows'] > 10, "data prepared: {$fp['knowledge_rows']} KB records, {$fp['overrides']} edited, {$fp['excluded']} excluded" );
		break;

	case 'after':
		$old = json_decode( file_get_contents( $state ), true );
		$now = fingerprint();
		check( '1.4.0' === AICXA_VERSION, 'plugin files are 1.4.0' );
		check( is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin still active after replacing the files' );
		check( '1.4.0' === get_option( 'aicxa_db_version' ), 'schema upgraded to 1.4.0 on first load' );
		check( AICXA_Database::is_healthy(), 'all tables verify (columns and indexes)' );
		check( 9 === count( $now['tables'] ) && ! array_diff( $old['tables'], $now['tables'] ) && ! array_diff( $now['tables'], array_merge( $old['tables'], array( $GLOBALS['wpdb']->prefix . 'aicxa_search_index', $GLOBALS['wpdb']->prefix . 'aicxa_search_terms' ) ) ), 'the 7 existing tables kept, plus the 2 search tables of 1.4.0, no duplicates: ' . implode( ', ', $now['tables'] ) );
		foreach ( array( 'knowledge_rows', 'knowledge_chunks_rows', 'visitors_rows', 'conversations_rows', 'messages_rows', 'notes_rows' ) as $k ) {
			check( $old[ $k ] === $now[ $k ], "$k unchanged ({$now[$k]})" );
		}
		check( $old['knowledge_data'] === $now['knowledge_data'], 'Knowledge Base records byte-identical (titles, text, product data, overrides, exclusions, statuses)' );
		check( $old['chunks_data'] === $now['chunks_data'], 'chunks byte-identical' );
		check( $old['overrides'] === $now['overrides'] && $old['excluded'] === $now['excluded'], 'manual overrides and exclusions kept' );
		check( $old['caps'] === $now['caps'], 'capabilities kept: ' . implode( ', ', $now['caps'] ) );
		check( $old['scan_state'] == $now['scan_state'], 'scanner state kept' );
		$s = get_option( 'aicxa_settings' );
		foreach ( $old['settings'] as $k => $v ) {
			if ( 'fallback_reply' === $k ) {
				continue;
			}
			if ( 'contact_form_prompt' === $k && 'Want us to follow up? Leave your details (optional).' === $v ) {
				check( AICXA_Settings::defaults()['contact_form_prompt'] === $s[ $k ], '1.3: the untouched old contact form prompt is replaced by the new default' );
				continue;
			}
			if ( $s[ $k ] !== $v ) {
				check( false, "setting $k changed" );
			}
		}
		check( 'Our own voice text' === $s['voice_placeholder'] && 'Bakery Helper' === $s['assistant_name'] && '#aa3355' === $s['primary_color'], 'customised settings kept' );
		check( AICXA_Settings::defaults()['fallback_reply'] === $s['fallback_reply'], 'untouched old default fallback text replaced by the new default' );
		check( true === AICXA_Settings::get( 'kb_answers' ) && 'optional' === AICXA_Settings::get( 'contact_phone' ), 'new settings available with defaults' );
		check( false === get_option( 'aicxa_db_last_error' ) && false === get_option( 'aicxa_db_upgrade_lock' ), 'no upgrade error recorded; lock released' );
		$old_lead = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}aicxa_visitors WHERE email = 'old@example.com'" );
		check( $old_lead && 'qualified' === $old_lead->lead_status && '2026-01-02 03:04:05' === $old_lead->lead_at && 'manual' === $old_lead->lead_source && 2 === (int) $old_lead->message_count && 'active' === $old_lead->visitor_status, 'existing lead kept; lead date, source and message count filled in by the data upgrade' );
		$edited = $wpdb->get_row( "SELECT manual_title FROM {$wpdb->prefix}aicxa_knowledge WHERE has_override = 1 LIMIT 1" );
		check( $edited && 'Edited title before upgrade' === $edited->manual_title, 'manual title still in place' );
		// Reindex after the upgrade must keep the override.
		AICXA_Knowledge_Base::queue_manual( $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}aicxa_knowledge" ) );
		for ( $i = 0; $i < 60; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
		$edited = $wpdb->get_row( "SELECT manual_title, manual_content FROM {$wpdb->prefix}aicxa_knowledge WHERE has_override = 1 LIMIT 1" );
		check( $edited && 'Edited title before upgrade' === $edited->manual_title && false !== strpos( $edited->manual_content, 'Manual text kept' ), 'override survives a full reindex after upgrading' );
		break;

	case 'rolledback':
		// Runs on 0.3.0 code after "Replace current with uploaded" with the 0.3.0 ZIP.
		$old = json_decode( file_get_contents( $state ), true );
		check( '0.3.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'rollback: 0.3.0 runs and is active' );
		check( AICXA_Database::is_healthy(), 'rollback: 0.3.0 table verification passes (extra 1.3.0 columns are harmless)' );
		$kb = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE has_override = 1 AND manual_title = 'Edited title before upgrade'" );
		check( 1 === (int) $kb && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge" ) === $old['knowledge_rows'], 'rollback: Knowledge Base and manual edits intact' );
		check( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_visitors WHERE email = 'old@example.com'" ), 'rollback: visitor data intact' );
		check( 'Bakery Helper' === get_option( 'aicxa_settings' )['assistant_name'], 'rollback: settings intact' );
		break;

	case 'reupgraded':
		check( '1.4.0' === AICXA_VERSION && '1.4.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy(), 're-upgrade to 1.4.0: schema 1.4.0 again, tables healthy' );
		check( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge WHERE has_override = 1 AND manual_title = 'Edited title before upgrade'" ) && 'Bakery Helper' === AICXA_Settings::get( 'assistant_name' ), 're-upgrade: data and settings intact' );
		break;

	case 'interrupt':
		// Simulate an interrupted / failing schema upgrade on a site at 1.2.0.
		update_option( 'aicxa_db_version', '1.2.0' );
		delete_transient( AICXA_Database::RETRY_TRANSIENT );
		$wpdb->query( "ALTER TABLE {$wpdb->prefix}aicxa_visitors DROP COLUMN page_views" );
		// A concurrent request holds the lock: the upgrade must wait.
		update_option( AICXA_Database::OPTION_LOCK, time() );
		AICXA_Database::maybe_upgrade();
		check( '1.2.0' === get_option( 'aicxa_db_version' ), 'second request skips the upgrade while another holds the lock' );
		update_option( AICXA_Database::OPTION_LOCK, time() - 3600 );
		// Make the ALTER on the visitors table fail once.
		$fail = function ( $q ) { return ( false !== stripos( $q, 'ALTER TABLE' ) && false !== stripos( $q, 'aicxa_visitors' ) ) ? 'SELECT broken syntax FROM' : $q; };
		add_filter( 'query', $fail );
		AICXA_Database::maybe_upgrade();
		remove_filter( 'query', $fail );
		$err = get_option( AICXA_Database::OPTION_LAST_ERROR );
		check( '1.2.0' === get_option( 'aicxa_db_version' ), 'failed upgrade keeps the old schema version (will retry)' );
		check( is_array( $err ) && '1.2.0' === $err['from'] && ! empty( $err['errors'] ), 'failure logged for System Status: ' . ( is_array( $err ) ? implode( ' | ', $err['errors'] ) : '' ) );
		check( (bool) get_transient( AICXA_Database::RETRY_TRANSIENT ), 'automatic retry waits an hour (no dbDelta on every page load)' );
		check( false === get_option( AICXA_Database::OPTION_LOCK ), 'lock released after the failed attempt' );
		$rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge" );
		// Administrator presses "Repair database tables".
		check( true === AICXA_Database::install(), 'repair completes the upgrade' );
		check( '1.4.0' === get_option( 'aicxa_db_version' ) && false === get_option( AICXA_Database::OPTION_LAST_ERROR ) && AICXA_Database::is_healthy(), 'schema 1.4.0, error cleared, tables healthy' );
		check( $rows === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge" ), 'no data lost' );
		check( true === AICXA_Database::install() && '1.4.0' === get_option( 'aicxa_db_version' ), 'running the upgrade again is harmless (idempotent)' );
		break;
}
echo $f ? "STEP FAILED ($f failed, $p passed)\n" : "STEP OK ($p passed)\n";
