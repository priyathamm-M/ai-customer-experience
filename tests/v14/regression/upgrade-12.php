<?php
/**
 * Upgrade 1.2.0 (develop build, never released) -> 1.3.0 with chat data. Usage: php upgrade-12.php <site> before|after|rolledback|reupgraded
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.150';
require $argv[1] . '/wp-load.php';
wp_cache_flush(); // Read options from the database: a WP-cron request started by the upgrade may have just updated them.
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function digest() { global $wpdb; $o = array(); foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) { $tbl = $wpdb->prefix . 'aicxa_' . $t; $o[ $t ] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tbl" ), md5( json_encode( $wpdb->get_results( "SELECT * FROM $tbl ORDER BY id", ARRAY_N ) ) ) ); } $o['settings'] = get_option( 'aicxa_settings' ); $o['db'] = get_option( 'aicxa_db_version' ); return $o; }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" );
$state = '/tmp/v14r-upgrade12.json';
wp_set_current_user( 0 );
switch ( $argv[2] ) {
	case 'before':
		check( '1.2.0' === AICXA_VERSION, 'site runs 1.2.0 (details before chatting, on by default)' );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Upgrade Bot'; $s['welcome_message'] = 'Custom welcome kept.'; $s['kb_answers'] = true; $s['contact_require_consent'] = false; update_option( 'aicxa_settings', $s );
		list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $anon = array( 'visitor' => $a['visitor'], 'token' => $a['token'] );
		list( $st ) = call( 'details', $anon + array( 'name' => 'Pre Chat', 'email' => 'pre.chat@example.com' ) );
		list( , $m ) = call( 'message', $anon + array( 'message' => 'Do you work weekends?' ) ); $anon['conversation'] = $m['conversation'];
		check( 200 === $st && ! empty( $anon['conversation'] ), '1.2.0 data: a visitor who entered details before chatting, with a conversation' );
		list( , $b ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $lead = array( 'visitor' => $b['visitor'], 'token' => $b['token'] );
		call( 'details', $lead + array( 'name' => 'Old Lead', 'email' => 'old.lead@example.com' ) );
		list( , $m ) = call( 'message', $lead + array( 'message' => 'Is there parking?' ) ); $lead['conversation'] = $m['conversation'];
		file_put_contents( $state, json_encode( array( 'fp' => digest(), 'anon' => $anon, 'lead' => $lead ) ) );
		break;
	case 'after':
		$o = json_decode( file_get_contents( $state ), true ); $now = digest();
		check( '1.4.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin is 1.4.0 and still active' );
		check( '1.4.0' === $now['db'] && AICXA_Database::is_healthy(), 'schema 1.4.0 (search tables added; existing tables unchanged), healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) {
			check( $o['fp'][ $t ] === $now[ $t ], "$t: all {$now[ $t ][0]} rows identical" );
		}
		$changed = array(); foreach ( $o['fp']['settings'] as $k => $v ) { if ( $now['settings'][ $k ] != $v ) { $changed[] = $k; } } sort( $changed );
		check( array( 'contact_form_prompt', 'fallback_reply' ) === $changed && 'Upgrade Bot' === $now['settings']['assistant_name'], 'stored settings unchanged, except the untouched old default reply and contact form prompt (replaced by the new defaults): ' . implode( ',', $changed ) );
		check( true === (bool) AICXA_Settings::get( 'require_details' ), 'a saved "Ask for visitor details before chatting" value is kept (switch it off in Settings for guest-first chat)' );
		list( , $s ) = call( 'session', $o['anon'] );
		check( false === $s['details_required'] && count( $s['messages'] ) >= 2, 'the visitor with details keeps the conversation' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'What are your opening hours?' ) );
		check( 200 === $st, 'and can keep chatting' );
		$s = get_option( 'aicxa_settings' ); $s['require_details'] = false; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
		list( , $c ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $guest = array( 'visitor' => $c['visitor'], 'token' => $c['token'] );
		list( $st ) = call( 'message', $guest + array( 'message' => 'What are your opening hours?' ) );
		check( false === $c['details_required'] && 200 === $st, 'with the setting switched off, a new visitor chats as a guest' );
		file_put_contents( $state . '.after', json_encode( array( 'fp' => digest(), 'anon' => $o['anon'] ) ) );
		break;
	case 'rolledback':
		$o = json_decode( file_get_contents( $state . '.after' ), true ); $now = digest();
		check( '1.2.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'rolled back to 1.2.0 with "Replace current with uploaded"; healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'knowledge' ) as $t ) { check( $o['fp'][ $t ][0] === $now[ $t ][0], "$t rows kept ({$now[ $t ][0]})" ); }
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, '1.2.0 works with the data written by 1.3.0' );
		break;
	case 'reupgraded':
		$o = json_decode( file_get_contents( $state . '.after' ), true );
		check( '1.4.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'upgraded to 1.4.0 again' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'What are your opening hours?' ) );
		check( 200 === $st, 'guest chat still works after the second upgrade' );
		break;
}
echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
