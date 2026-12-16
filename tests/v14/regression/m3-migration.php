<?php
// 1.3.0 copy of tests/m3/m3-migration.php: untouched old default texts may be replaced (1.3.0 text update).
/**
 * Prefix migration tests (plugin 0.2.0 / 0.1.0 → 0.3.0) on a copy of a real database.
 * Usage: php m3-migration.php <site_dir> <step>
 *
 * Legacy steps (run while 0.2.0 or 0.1.0 is installed): legacy-seed
 * After upgrading to 0.3.0: verify, idempotent, partial, mismatch, cleanup-guard, activity, cleanup
 * Rollback: rollback-check (0.2.0 reinstalled), reupgrade-check (0.3.0 again), sync
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
global $wpdb;
$f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$SNAP   = '/tmp/aicxa-mig-snapshot.json';
$KEYS   = array( 'visitors', 'conversations', 'messages', 'knowledge', 'knowledge_chunks', 'activity', 'notes' );
$legacy = function ( $k ) use ( $wpdb ) { return $wpdb->prefix . 'aca_' . $k; };
$new    = function ( $k ) use ( $wpdb ) { return $wpdb->prefix . 'aicxa_' . $k; };
$rows   = function ( $t ) use ( $wpdb ) { return $wpdb->get_results( "SELECT * FROM `{$t}` ORDER BY id", ARRAY_A ); };
$exists = function ( $t ) use ( $wpdb ) { return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t; };
$step   = $argv[2];

switch ( $step ) {

	case 'legacy-seed':
		// Runs under plugin 0.2.0 (or 0.1.0): real scan + visitor data + M2-style exclusion.
		$ver = get_option( 'aca_version' );
		if ( class_exists( 'ACA_Content_Scanner' ) ) {
			$s = get_option( 'aca_settings' ); $s['post_types'] = array( 'page', 'post', 'product', 'service' ); $s['assistant_name'] = 'Legacy Helper'; $s['primary_color'] = '#aa3300';
			update_option( 'aca_settings', $s );
			ACA_Content_Scanner::start( 'full' );
			for ( $i = 0; $i < 300 && ACA_Content_Scanner::is_running(); $i++ ) { ACA_Content_Scanner::run_batch( 20 ); }
			$ids = get_option( 'aca_fixture_ids' );
			$el  = ACA_Knowledge_Base::find_by_post( $ids['elementor'] );
			ACA_Knowledge_Base::set_excluded( array( (int) $el->id ), true );
		} else {
			$s = get_option( 'aca_settings' ); $s['assistant_name'] = 'Legacy Helper'; update_option( 'aca_settings', $s );
		}
		$now = current_time( 'mysql', true );
		for ( $i = 1; $i <= 25; $i++ ) {
			$wpdb->insert( $legacy( 'visitors' ), array( 'visitor_uuid' => wp_generate_uuid4(), 'token_hash' => hash( 'sha256', "legacy$i" ), 'name' => "Visitor $i — Ünïcødé", 'email' => "v$i@example.test", 'phone' => null, 'lead_status' => 0 === $i % 3 ? 'qualified' : '', 'first_page_url' => 'https://example.test/?a=1&b=2', 'first_seen' => $now, 'last_seen' => $now, 'created_at' => $now, 'updated_at' => $now ) );
			$vid = $wpdb->insert_id;
			$wpdb->insert( $legacy( 'conversations' ), array( 'conversation_uuid' => wp_generate_uuid4(), 'visitor_id' => $vid, 'session_id' => "s$i", 'source_url' => 'https://example.test/', 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now ) );
			$cid = $wpdb->insert_id;
			$wpdb->insert( $legacy( 'messages' ), array( 'conversation_id' => $cid, 'sender_type' => 'visitor', 'message_content' => "Line one\nLine two 'quoted' \"double\" \\ backslash $i", 'metadata' => '{"k":' . $i . '}', 'created_at' => $now ) );
			$wpdb->insert( $legacy( 'activity' ), array( 'visitor_id' => $vid, 'conversation_id' => $cid, 'activity_type' => 'conversation_start', 'created_at' => $now ) );
			$wpdb->insert( $legacy( 'notes' ), array( 'object_type' => 'visitor', 'object_id' => $vid, 'user_id' => 1, 'note' => "Note $i", 'created_at' => $now ) );
		}
		$snap = array( 'version' => $ver, 'options' => array(), 'tables' => array() );
		foreach ( $KEYS as $k ) { $snap['tables'][ $k ] = $rows( $legacy( $k ) ); }
		foreach ( array( 'aca_settings', 'aca_installed_at', 'aca_scan_state', 'aca_last_scan', 'aca_db_version', 'aca_version' ) as $o ) { $snap['options'][ $o ] = get_option( $o, null ); }
		file_put_contents( $SNAP, wp_json_encode( $snap ) );
		$counts = array(); foreach ( $KEYS as $k ) { $counts[] = $k . '=' . count( $snap['tables'][ $k ] ); }
		check( count( $snap['tables']['visitors'] ) >= 25, "legacy {$ver} data seeded: " . implode( ', ', $counts ) );
		break;

	case 'verify':
		$snap  = json_decode( file_get_contents( $SNAP ), true );
		$state = AICXA_Migration::state();
		check( 'verified' === $state['status'], "migration ran automatically on first load and was verified (from schema {$state['legacy_version']})" );
		check( is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ) && AICXA_DB_VERSION === get_option( 'aicxa_db_version' ), 'plugin active, new schema ' . AICXA_DB_VERSION . '' );
		check( AICXA_Database::is_healthy(), 'all 7 new tables verify' );
		foreach ( $KEYS as $k ) {
			$old   = $snap['tables'][ $k ];
			$cur   = $rows( $new( $k ) );
			$byid  = array(); foreach ( $cur as $r ) { $byid[ $r['id'] ] = $r; }
			$same  = count( $old ) === count( $cur );
			foreach ( $old as $r ) {
				foreach ( $r as $col => $val ) {
					if ( 'knowledge' === $k && 'excluded' === $r['indexing_status'] && in_array( $col, array( 'indexing_status', 'is_excluded', 'queue_source' ), true ) ) { continue; }
					$same = $same && isset( $byid[ $r['id'] ] ) && array_key_exists( $col, $byid[ $r['id'] ] ) && $byid[ $r['id'] ][ $col ] === $val;
				}
			}
			check( $same, "{$k}: all " . count( $old ) . ' rows copied with identical IDs and values' );
			$untouched = $rows( $legacy( $k ) ) === $old;
			check( $untouched, "{$k}: legacy table still present and byte-identical (rollback copy)" );
		}
		$ex = $wpdb->get_row( "SELECT * FROM {$new( 'knowledge' )} WHERE is_excluded = 1", ARRAY_A );
		if ( $snap['version'] === '0.2.0' ) {
			check( $ex && in_array( $ex['indexing_status'], array( 'pending', 'stale' ), true ) && '' === $ex['queue_source'], 'Milestone 2 exclusion converted: is_excluded = 1, real indexing status' );
		}
		$exp = $snap['options']['aca_settings']; $replaced = array();
		// 1.3.0 replaces two old default texts that promised a reply, only if they were never edited.
		foreach ( array( 'fallback_reply' => array( 'Thanks for your message. I could not find an answer to that on this website. Leave your contact details and the team will get back to you.', 'Thanks for your message. This chat is in demo mode, so replies are predefined. Leave your contact details and our team will get back to you.' ), 'contact_form_prompt' => array( 'Want us to follow up? Leave your details (optional).' ) ) as $k => $olds ) {
			if ( isset( $exp[ $k ] ) && in_array( $exp[ $k ], $olds, true ) ) { $exp[ $k ] = AICXA_Settings::defaults()[ $k ]; $replaced[] = $k; }
		}
		wp_cache_flush();
		check( get_option( 'aicxa_settings' ) === $exp && 'Legacy Helper' === AICXA_Settings::get( 'assistant_name' ), 'settings migrated unchanged' . ( $replaced ? ' (except untouched old default texts, replaced in 1.3: ' . implode( ', ', $replaced ) . ')' : '' ) );
		check( get_option( 'aca_settings' ) === $snap['options']['aca_settings'], 'legacy settings option left in place' );
		wp_cache_flush(); wp_roles()->for_site(); // Roles from the database: the migration may have run in a concurrent WP-cron request.
		check( get_role( 'administrator' )->has_cap( 'aicxa_manage' ) && get_role( 'administrator' )->has_cap( 'aca_manage' ), 'new capabilities granted; legacy capabilities kept until cleanup' );
		check( false === wp_next_scheduled( 'aca_daily_maintenance' ) && false === wp_next_scheduled( 'aca_scanner_batch' ), 'legacy scheduled jobs removed' );
		check( ! empty( $state['legacy_checksums'] ) && array() === AICXA_Migration::legacy_changed(), 'legacy checksums recorded; no changes detected' );
		break;

	case 'idempotent':
		$before = array(); foreach ( $KEYS as $k ) { $before[ $k ] = $rows( $new( $k ) ); }
		$s1 = AICXA_Migration::maybe_run();
		check( 'verified' === $s1['status'], 'second load: migration not repeated (already verified)' );
		delete_option( AICXA_Migration::STATE_OPTION );
		$s2 = AICXA_Migration::maybe_run();
		$after = array(); foreach ( $KEYS as $k ) { $after[ $k ] = $rows( $new( $k ) ); }
		check( 'verified' === $s2['status'] && $before === $after, 'forced re-run: verified again, no duplicate or changed rows' );
		break;

	case 'partial':
		$snap = json_decode( file_get_contents( $SNAP ), true );
		$wpdb->query( "DELETE FROM {$new( 'visitors' )} WHERE id IN (SELECT id FROM (SELECT id FROM {$new( 'visitors' )} ORDER BY id DESC LIMIT 5) x)" );
		$wpdb->query( "DELETE FROM {$new( 'messages' )} ORDER BY id DESC LIMIT 3" );
		delete_option( AICXA_Migration::STATE_OPTION );
		$s = AICXA_Migration::maybe_run();
		check( 'verified' === $s['status'] && count( $snap['tables']['visitors'] ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new( 'visitors' )}" ) && count( $snap['tables']['messages'] ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new( 'messages' )}" ), 'interrupted migration (rows missing) resumes: missing rows restored, verified' );
		break;

	case 'mismatch':
		$id  = (int) $wpdb->get_var( "SELECT MIN(id) FROM {$new( 'visitors' )}" );
		$old = $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$new( 'visitors' )} WHERE id = %d", $id ) );
		$wpdb->update( $new( 'visitors' ), array( 'email' => 'corrupted@example.test' ), array( 'id' => $id ) );
		delete_option( AICXA_Migration::STATE_OPTION );
		$s = AICXA_Migration::maybe_run();
		check( 'failed' === $s['status'] && false === $s['tables']['visitors']['verified'] && $s['tables']['visitors']['matched'] === $s['tables']['visitors']['legacy'] - 1, 'a differing row is detected: status failed, visitors 1 row mismatch' );
		check( $old === $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$legacy( 'visitors' )} WHERE id = %d", $id ) ), 'failed migration did not touch legacy data' );
		$wpdb->update( $new( 'visitors' ), array( 'email' => $old ), array( 'id' => $id ) );
		delete_option( AICXA_Migration::STATE_OPTION );
		check( 'verified' === AICXA_Migration::maybe_run()['status'], 'after fixing the row, retry verifies' );
		break;

	case 'cleanup-guard':
		$st = AICXA_Migration::state();
		update_option( AICXA_Migration::STATE_OPTION, array_merge( $st, array( 'status' => 'failed' ) ) );
		$r = AICXA_Migration::cleanup();
		check( is_wp_error( $r ) && $exists( $legacy( 'visitors' ) ), 'cleanup refused unless migration is verified; legacy tables kept' );
		update_option( AICXA_Migration::STATE_OPTION, $st );
		break;

	case 'activity':
		// The migrated data works with Milestone 3.
		AICXA_Content_Scanner::start( 'reindex' );
		for ( $i = 0; $i < 300 && AICXA_Content_Scanner::is_running(); $i++ ) { AICXA_Content_Scanner::run_batch( 20 ); }
		check( 'completed' === AICXA_Content_Scanner::state()['status'], 'reindex of migrated knowledge base completes' );
		$ids = get_option( 'aca_fixture_ids' );
		if ( $ids ) {
			$prow = AICXA_Knowledge_Base::find_by_post( $ids['product_variable'] );
			$d    = AICXA_Knowledge_Base::structured( $prow )['product'];
			check( 2 === (int) $d['data_version'] && 2 === count( $d['variations'] ), 'migrated product upgraded to full product data on reindex' );
			$el = AICXA_Knowledge_Base::find_by_post( $ids['elementor'] );
			check( 1 === (int) $el->is_excluded, 'record excluded in 0.2.0 still excluded' );
			AICXA_Knowledge_Base::set_excluded( array( (int) $el->id ), false );
			for ( $i = 0; $i < 50; $i++ ) { if ( ! AICXA_Content_Scanner::run_batch( 20 )['more'] ) { break; } }
			$el = AICXA_Knowledge_Base::find_by_post( $ids['elementor'] );
			check( 'indexed' === $el->indexing_status && false !== strpos( $el->extracted_content, 'Licensed plumbers' ), 'restoring it re-extracts the content 0.2.0 had cleared' );
		}
		check( 25 <= AICXA_Analytics::overview()['visitors'], 'dashboard reads migrated visitors (' . AICXA_Analytics::overview()['visitors'] . ')' );
		break;

	case 'cleanup':
		// Guard: unsynced legacy changes block cleanup.
		$now = current_time( 'mysql', true );
		$wpdb->insert( $legacy( 'notes' ), array( 'object_type' => 'visitor', 'object_id' => 1, 'user_id' => 1, 'note' => 'late legacy note', 'created_at' => $now ) );
		$r = AICXA_Migration::cleanup();
		check( is_wp_error( $r ) && 'aicxa_legacy_changed' === $r->get_error_code() && $exists( $legacy( 'notes' ) ), 'cleanup refused while legacy data has unsynced changes' );
		AICXA_Migration::sync_from_legacy();
		$counts = array(); foreach ( $KEYS as $k ) { $counts[ $k ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new( $k )}" ); }
		$r = AICXA_Migration::cleanup();
		$gone = true; foreach ( $KEYS as $k ) { $gone = $gone && ! $exists( $legacy( $k ) ); }
		check( true === $r && $gone, 'cleanup removed all legacy aca_ tables' );
		check( false === get_option( 'aca_settings', false ) && false === get_option( 'aca_db_version', false ), 'legacy options removed' );
		check( ! get_role( 'administrator' )->has_cap( 'aca_manage' ) && get_role( 'administrator' )->has_cap( 'aicxa_manage' ), 'legacy capabilities removed, new ones kept' );
		$same = true; foreach ( $KEYS as $k ) { $same = $same && $counts[ $k ] === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new( $k )}" ); }
		check( $same && 'cleaned' === AICXA_Migration::state()['status'], 'current data unaffected; state "cleaned"' );
		check( 'cleaned' === AICXA_Migration::maybe_run()['status'], 'later loads do nothing' );
		break;

	case 'rollback-check':
		// Plugin 0.2.0 reinstalled over 0.3.0.
		$snap = json_decode( file_get_contents( $SNAP ), true );
		check( class_exists( 'ACA_Plugin' ) && ! class_exists( 'AICXA_Plugin' ) && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'rollback: plugin 0.2.0 active again' );
		$same = true; foreach ( $KEYS as $k ) { $same = $same && $rows( $legacy( $k ) ) === $snap['tables'][ $k ]; }
		check( $same && get_option( 'aca_settings' ) === $snap['options']['aca_settings'], 'rollback: 0.2.0 finds its data exactly as before the upgrade' );
		check( ACA_Database::is_healthy(), 'rollback: 0.2.0 table verification passes' );
		ACA_Content_Scanner::start( 'reindex' );
		for ( $i = 0; $i < 300 && ACA_Content_Scanner::is_running(); $i++ ) { ACA_Content_Scanner::run_batch( 20 ); }
		check( 'completed' === ACA_Content_Scanner::state()['status'], 'rollback: 0.2.0 scanner works' );
		$now = current_time( 'mysql', true );
		$wpdb->insert( $legacy( 'visitors' ), array( 'visitor_uuid' => wp_generate_uuid4(), 'token_hash' => hash( 'sha256', 'during-rollback' ), 'name' => 'Added during rollback', 'first_seen' => $now, 'last_seen' => $now, 'created_at' => $now, 'updated_at' => $now ) );
		break;

	case 'reupgrade-check':
		check( 'verified' === AICXA_Migration::state()['status'], 're-upgrade: earlier verified migration kept' );
		$changed = AICXA_Migration::legacy_changed();
		check( in_array( 'visitors', $changed, true ) && in_array( 'knowledge', $changed, true ), 're-upgrade: changes made under 0.2.0 detected (' . implode( ', ', $changed ) . ')' );
		check( null === $wpdb->get_var( "SELECT id FROM {$new( 'visitors' )} WHERE name = 'Added during rollback'" ), 're-upgrade: rollback-period data not copied silently' );
		// An override made in 0.3.0 before the rollback must survive the sync.
		$k = $wpdb->get_row( "SELECT id FROM {$new( 'knowledge' )} WHERE post_type = 'page' AND is_excluded = 0 LIMIT 1" );
		AICXA_Knowledge_Base::save_override( (int) $k->id, array( 'title' => 'Edited in 0.3.0' ), 1 );
		$r = AICXA_Migration::sync_from_legacy();
		check( is_array( $r ) && null !== $wpdb->get_var( "SELECT id FROM {$new( 'visitors' )} WHERE name = 'Added during rollback'" ), 'sync copies rows added during the rollback' );
		$lk = $wpdb->get_row( $wpdb->prepare( "SELECT last_indexed FROM {$legacy( 'knowledge' )} WHERE id = %d", $k->id ) );
		$nk = AICXA_Knowledge_Base::get( (int) $k->id );
		check( $lk->last_indexed === $nk->last_indexed && 'Edited in 0.3.0' === $nk->manual_title, 'sync updates scanner fields from legacy and keeps 0.3.0 manual edits' );
		check( array() === AICXA_Migration::legacy_changed(), 'after sync no pending legacy changes' );
		break;
}
echo $f ? "STEP FAILED ($f failed, $p passed)\n" : "STEP OK ($p passed)\n";
exit( $f ? 1 : 0 );
