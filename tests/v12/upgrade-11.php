<?php
/**
 * Upgrade 1.1.0 -> 1.2.0 with chat data. Usage: php upgrade-11.php <site> before|after|rolledback|reupgraded
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.150';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function digest() { global $wpdb; $o = array(); foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) { $tbl = $wpdb->prefix . 'aicxa_' . $t; $o[ $t ] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tbl" ), md5( json_encode( $wpdb->get_results( "SELECT * FROM $tbl ORDER BY id", ARRAY_N ) ) ) ); } $o['settings'] = get_option( 'aicxa_settings' ); $o['db'] = get_option( 'aicxa_db_version' ); return $o; }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" );
$state = '/tmp/v12-upgrade11.json';
wp_set_current_user( 0 );
switch ( $argv[2] ) {
	case 'before':
		check( '1.1.0' === AICXA_VERSION, 'site runs 1.1.0 (the published release asset)' );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Upgrade Bot'; $s['welcome_message'] = 'Custom welcome kept.'; $s['kb_answers'] = true; $s['contact_require_consent'] = false; update_option( 'aicxa_settings', $s );
		list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $anon = array( 'visitor' => $a['visitor'], 'token' => $a['token'] );
		list( , $m ) = call( 'message', $anon + array( 'message' => 'Do you work weekends?' ) ); $anon['conversation'] = $m['conversation'];
		list( , $b ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); $lead = array( 'visitor' => $b['visitor'], 'token' => $b['token'] );
		list( , $m ) = call( 'message', $lead + array( 'message' => 'Is there parking?' ) ); $lead['conversation'] = $m['conversation'];
		list( $st ) = call( 'contact', $lead + array( 'name' => 'Old Lead', 'email' => 'old.lead@example.com', 'message' => 'Call me' ) );
		check( 200 === $st, '1.1.0 data: one anonymous chat visitor, one lead from the contact form' );
		file_put_contents( $state, json_encode( array( 'fp' => digest(), 'anon' => $anon, 'lead' => $lead ) ) );
		break;
	case 'after':
		$o = json_decode( file_get_contents( $state ), true ); $now = digest();
		check( '1.2.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin is 1.2.0 and still active' );
		check( '1.3.0' === $now['db'] && $o['fp']['db'] === $now['db'] && AICXA_Database::is_healthy() && false === get_option( 'aicxa_db_last_error' ), 'no database change (schema 1.3.0), healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) {
			check( $o['fp'][ $t ] === $now[ $t ], "$t: all {$now[ $t ][0]} rows identical" );
		}
		check( $o['fp']['settings'] == $now['settings'], 'stored settings unchanged' );
		check( true === (bool) AICXA_Settings::get( 'require_details' ) && 'Custom welcome kept.' === AICXA_Settings::get( 'welcome_message' ), 'new setting on by default; custom settings kept' );
		list( , $s ) = call( 'session', $o['lead'] );
		check( false === $s['details_required'] && count( $s['messages'] ) >= 3, 'the lead from 1.1.0 (name + email) is not asked again and keeps the conversation' );
		list( $st ) = call( 'message', $o['lead'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, 'the lead can keep chatting' );
		list( , $s ) = call( 'session', $o['anon'] );
		check( true === $s['details_required'] && count( $s['messages'] ) >= 2, 'the anonymous 1.1.0 visitor is asked for details; history still there' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'More please' ) );
		check( 403 === $st, 'that visitor cannot send messages before giving details' );
		list( $st, $d ) = call( 'details', $o['anon'] + array( 'name' => 'Former Anonymous', 'phone' => '4025550123' ) );
		check( 200 === $st && $d['conversation'] === $o['anon']['conversation'], 'after giving details the visitor continues in the same conversation' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, 'and can chat again' );
		file_put_contents( $state . '.after', json_encode( array( 'fp' => digest(), 'anon' => $o['anon'] ) ) );
		break;
	case 'rolledback':
		$o = json_decode( file_get_contents( $state . '.after' ), true ); $now = digest();
		check( '1.1.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'rolled back to 1.1.0 with "Replace current with uploaded"; healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'knowledge' ) as $t ) { check( $o['fp'][ $t ][0] === $now[ $t ][0], "$t rows kept ({$now[ $t ][0]})" ); }
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, '1.1.0 works with the data written by 1.2.0' );
		break;
	case 'reupgraded':
		$o = json_decode( file_get_contents( $state . '.after' ), true );
		check( '1.2.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'upgraded to 1.2.0 again' );
		list( , $s ) = call( 'session', $o['anon'] );
		check( false === $s['details_required'], 'details given before the rollback are still recognised' );
		break;
}
echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
