<?php
/**
 * Upgrade 1.1.0 -> 1.3.0 with chat data. Usage: php upgrade-11.php <site> before|after|rolledback|reupgraded
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.150';
require $argv[1] . '/wp-load.php';
wp_cache_flush(); // Read options from the database: a WP-cron request started by the upgrade may have just updated them.
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function digest() { global $wpdb; $o = array(); foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) { $tbl = $wpdb->prefix . 'aicxa_' . $t; $o[ $t ] = array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tbl" ), md5( json_encode( $wpdb->get_results( "SELECT * FROM $tbl ORDER BY id", ARRAY_N ) ) ) ); } $o['settings'] = get_option( 'aicxa_settings' ); $o['db'] = get_option( 'aicxa_db_version' ); return $o; }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" );
$state = '/tmp/v13-upgrade11.json';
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
		check( '1.3.0' === AICXA_VERSION && is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ), 'plugin is 1.3.0 and still active' );
		check( '1.3.0' === $now['db'] && $o['fp']['db'] === $now['db'] && AICXA_Database::is_healthy() && false === get_option( 'aicxa_db_last_error' ), 'no database change (schema 1.3.0), healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'activity', 'notes', 'knowledge', 'knowledge_chunks' ) as $t ) {
			check( $o['fp'][ $t ] === $now[ $t ], "$t: all {$now[ $t ][0]} rows identical" );
		}
		$old_s = $o['fp']['settings']; $new_s = $now['settings']; $changed = array();
		foreach ( $old_s as $k => $v ) { if ( $new_s[ $k ] != $v ) { $changed[] = $k; } }
		check( array( 'contact_form_prompt', 'fallback_reply' ) === ( sort( $changed ) ? $changed : $changed ) && AICXA_Settings::defaults()['fallback_reply'] === $new_s['fallback_reply'] && AICXA_Settings::defaults()['contact_form_prompt'] === $new_s['contact_form_prompt'] && false !== strpos( $old_s['fallback_reply'], 'get back to you' ), 'stored settings unchanged, except the untouched 1.1 default reply and contact form prompt, replaced by the new defaults: ' . implode( ',', $changed ) );
		check( 'Upgrade Bot' === AICXA_Settings::get( 'assistant_name' ) && 'Custom welcome kept.' === AICXA_Settings::get( 'welcome_message' ), 'custom settings kept' );
		check( false === (bool) AICXA_Settings::get( 'require_details' ) && '' === AICXA_Settings::get( 'business_phone' ) && array( 'page', 'post', 'product' ) === AICXA_Settings::get( 'answer_post_types' ), 'new settings take their defaults: guest-first (no details before chatting), contact options empty, all content types used in answers' );
		list( , $s ) = call( 'session', $o['anon'] );
		check( false === $s['details_required'] && count( $s['messages'] ) >= 2, 'the anonymous 1.1.0 visitor keeps the conversation and is not asked for details' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, 'the anonymous visitor can keep chatting as a guest' );
		list( , $s ) = call( 'session', $o['lead'] );
		check( count( $s['messages'] ) >= 3, 'the 1.1.0 lead keeps the conversation' );
		$mails = array(); add_filter( 'pre_wp_mail', function ( $n, $a ) use ( &$mails ) { $mails[] = $a; return true; }, 10, 2 );
		list( $st ) = call( 'contact', $o['lead'] + array( 'name' => 'Old Lead', 'phone' => '402-555-0124', 'consent' => true ) );
		$v = AICXA_Visitors::find_by_uuid( $o['lead']['visitor'] );
		check( 200 === $st && 'old.lead@example.com' === $v->email && '402-555-0124' === $v->phone && 0 === count( $mails ), 'a 1.1.0 lead who asks again: phone added, email kept, no second new-lead email' );
		file_put_contents( $state . '.after', json_encode( array( 'fp' => digest(), 'anon' => $o['anon'] ) ) );
		break;
	case 'rolledback':
		$o = json_decode( file_get_contents( $state . '.after' ), true ); $now = digest();
		check( '1.1.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'rolled back to 1.1.0 with "Replace current with uploaded"; healthy' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'knowledge' ) as $t ) { check( $o['fp'][ $t ][0] === $now[ $t ][0], "$t rows kept ({$now[ $t ][0]})" ); }
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'Do you work weekends?' ) );
		check( 200 === $st, '1.1.0 works with the data written by 1.3.0' );
		break;
	case 'reupgraded':
		$o = json_decode( file_get_contents( $state . '.after' ), true );
		check( '1.3.0' === AICXA_VERSION && AICXA_Database::is_healthy(), 'upgraded to 1.3.0 again' );
		list( $st ) = call( 'message', $o['anon'] + array( 'message' => 'What are your opening hours?' ) );
		check( 200 === $st, 'guest chat still works after the second upgrade' );
		break;
}
echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
