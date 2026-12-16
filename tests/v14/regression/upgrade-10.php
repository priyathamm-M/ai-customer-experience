<?php
/**
 * Upgrade 1.0.0 -> 1.3.0 with existing chat data. Usage: php upgrade-10.php <site> before|after
 * "before" runs on 1.0.0 (creates visitors, conversations, a lead, notes, settings, a Knowledge
 * Base edit); "after" runs on 1.1.0 and compares everything.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.44';
require $argv[1] . '/wp-load.php';
wp_cache_flush(); // Read options from the database: a WP-cron request started by the upgrade may have just updated them.
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function fingerprint() {
	global $wpdb;
	$out = array( 'settings' => get_option( 'aicxa_settings' ), 'db' => get_option( 'aicxa_db_version' ), 'caps' => array_keys( array_filter( get_role( 'administrator' )->capabilities ) ) );
	foreach ( AICXA_Database::tables() as $k => $table ) {
		$out[ $k ] = md5( json_encode( $wpdb->get_results( "SELECT * FROM $table ORDER BY id", ARRAY_A ) ) );
		$out[ $k . '_n' ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
	}
	sort( $out['caps'] );
	return $out;
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" );
$state = '/tmp/v11-upgrade10.json';

switch ( $argv[2] ) {
	case 'before':
		check( '1.0.0' === AICXA_VERSION, 'site runs 1.0.0' );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Upgrade Bot'; $s['fallback_reply'] = 'Custom fallback kept.'; $s['predefined_replies'] = 'parking | Free parking behind the store.'; $s['kb_answers'] = true; update_option( 'aicxa_settings', $s );
		wp_set_current_user( 0 );
		list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) );
		$cred = array( 'visitor' => $a['visitor'], 'token' => $a['token'] );
		list( , $m ) = call( 'message', $cred + array( 'message' => 'Do you work weekends?' ) );
		$cred['conversation'] = $m['conversation'];
		call( 'message', $cred + array( 'message' => 'Is there parking?' ) );
		list( $st ) = call( 'contact', $cred + array( 'name' => 'Upgrade Lead', 'email' => 'lead@example.com', 'message' => 'Call me', 'consent' => '1' ) );
		check( 200 === $st, 'lead created through the chat on 1.0.0' );
		wp_set_current_user( 1 );
		$v = AICXA_Visitors::find_by_uuid( $a['visitor'] );
		AICXA_Notes::add( 'visitor', (int) $v->id, 'Note kept across the upgrade', 1 );
		$k = $wpdb->get_row( "SELECT id FROM {$wpdb->prefix}aicxa_knowledge WHERE indexing_status = 'indexed' AND post_type = 'page' ORDER BY id LIMIT 1" );
		$r = AICXA_Knowledge_Base::save_override( (int) $k->id, array( 'title' => 'Edited title kept' ), 1 );
		check( ! is_wp_error( $r ), 'Knowledge Base edit saved on 1.0.0' );
		file_put_contents( $state, json_encode( array( 'fp' => fingerprint(), 'cred' => $cred, 'k' => (int) $k->id ) ) );
		break;

	case 'after':
		$old = json_decode( file_get_contents( $state ), true );
		$now = fingerprint();
		check( '1.4.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin files are 1.4.0, still active' );
		check( '1.4.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy() && false === get_option( 'aicxa_db_last_error' ), 'schema upgraded to 1.4.0 (search tables added; existing tables unchanged), healthy, no upgrade error' );
		$exp = $old['fp']['settings']; if ( 'Want us to follow up? Leave your details (optional).' === $exp['contact_form_prompt'] ) { $exp['contact_form_prompt'] = AICXA_Settings::defaults()['contact_form_prompt']; }
		check( $exp == $now['settings'], 'stored settings unchanged, except the untouched old contact form prompt (1.3: replaced by the new default)' );
		check( '' === AICXA_Settings::get( 'related_words' ) && 'Upgrade Bot' === AICXA_Settings::get( 'assistant_name' ) && 'Custom fallback kept.' === AICXA_Settings::get( 'fallback_reply' ), 'new setting uses its default; custom settings kept' );
		check( $old['fp']['caps'] == $now['caps'], 'capabilities unchanged' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'notes', 'activity', 'knowledge', 'knowledge_chunks' ) as $t ) {
			if ( isset( $old['fp'][ $t ] ) ) {
				check( $old['fp'][ $t ] === $now[ $t ] && $old['fp'][ $t . '_n' ] === $now[ $t . '_n' ], "$t table unchanged ({$now[ $t . '_n' ]} rows)" );
			}
		}
		check( 'Edited title kept' === AICXA_Knowledge_Base::effective( AICXA_Knowledge_Base::get( $old['k'] ) )['title'], 'Knowledge Base edit kept' );
		wp_set_current_user( 0 );
		list( $st, $s ) = call( 'session', $old['cred'] );
		check( 200 === $st && $s['visitor'] === $old['cred']['visitor'] && $s['is_lead'] && count( $s['messages'] ) >= 4, 'the visitor resumes the 1.0.0 conversation with its history' );
		list( $st, $m ) = call( 'message', $old['cred'] + array( 'message' => 'Is there parking?' ) );
		check( 200 === $st && 'Free parking behind the store.' === end( $m['messages'] )['text'], 'predefined replies still work' );
		list( $st, $m ) = call( 'message', $old['cred'] + array( 'message' => 'Do you work weekends? Explain in detail please' ) );
		check( 200 === $st && false !== strpos( end( $m['messages'] )['text'], 'Saturday and Sunday' ), 'website answers work in the old conversation' );
		file_put_contents( $state . '.after', json_encode( array( 'fp' => fingerprint(), 'cred' => $old['cred'] ) ) );
		break;

	case 'rolledback':
		$old = json_decode( file_get_contents( $state . '.after' ), true );
		$now = fingerprint();
		check( '1.0.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'rolled back to 1.0.0 with "Replace current with uploaded", still active' );
		check( '1.3.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy(), 'schema 1.3.0, healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) {
			check( $old['fp'][ $t . '_n' ] === $now[ $t . '_n' ], "$t rows kept after rollback ({$now[ $t . '_n' ]})" );
		}
		$exp = $old['fp']['settings']; if ( 'Want us to follow up? Leave your details (optional).' === $exp['contact_form_prompt'] ) { $exp['contact_form_prompt'] = $now['settings']['contact_form_prompt']; }
		check( $exp == $now['settings'], 'settings kept after rollback' );
		wp_set_current_user( 0 );
		list( $st, $s ) = call( 'session', $old['cred'] );
		check( 200 === $st && count( $s['messages'] ) >= 8, '1.0.0 shows the conversation, including replies written by 1.1.0' );
		list( $st, $m ) = call( 'message', $old['cred'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st && false !== strpos( end( $m['messages'] )['text'], 'Saturday and Sunday' ), 'chat works on 1.0.0 after the rollback' );
		break;

	case 'reupgraded':
		check( '1.4.0' === AICXA_VERSION && AICXA_Database::is_healthy() && false === get_option( 'aicxa_db_last_error' ), 'upgraded to 1.4.0 again: healthy' );
		$st = json_decode( file_get_contents( $state . '.after' ), true );
		wp_set_current_user( 0 );
		list( $code, $m ) = call( 'message', $st['cred'] + array( 'message' => 'Explain that in more detail' ) );
		check( 200 === $code && false !== strpos( end( $m['messages'] )['text'], 'Saturday' ), 'follow-ups work again, also after messages written by 1.0.0' );
		break;
}
echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
