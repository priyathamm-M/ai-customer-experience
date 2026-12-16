<?php
// 1.3.0 copy of v12/details.php: the details-before-chat setting is off by default; the suite switches it on explicitly.
/**
 * 1.2 mandatory visitor details: REST API, validation, storage, ownership, privacy, admin data.
 * Usage: php details.php <site_dir>
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.120';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); $d = $res->get_data(); if ( $res->is_error() ) { $e = $res->as_error(); $d = array( 'code' => $e->get_error_code(), 'message' => $e->get_error_message(), 'fields' => isset( $e->get_error_data()['fields'] ) ? $e->get_error_data()['fields'] : array() ); } return array( $res->get_status(), $d ); }
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( $s, $values ) ); AICXA_Settings::flush_cache(); }
function limits() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" ); wp_cache_flush(); }
function visitor() { list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); return array( 'visitor' => $a['visitor'], 'token' => $a['token'], '_session' => $a ); }
function cred( $v ) { unset( $v['_session'] ); return $v; }
function row( $v ) { return AICXA_Visitors::find_by_uuid( $v['visitor'] ); }
function vcount() { global $wpdb; return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_visitors" ); }
$mails = array();
add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );
wp_set_current_user( 0 ); limits();
set( array( 'enabled' => true, 'widget_visibility' => 'everyone', 'kb_answers' => true, 'contact_form_enabled' => true, 'contact_require_consent' => false, 'lead_notification' => true, 'lead_notification_email' => 'owner@example.com' ) );

echo "--- defaults and configuration\n";
$s = get_option( 'aicxa_settings' ); unset( $s['require_details'], $s['details_intro'] ); update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
check( false === (bool) AICXA_Settings::get( 'require_details' ), '1.3: asking for details before chatting is OFF by default (guest-first), also for sites upgraded without the setting' );
set( array( 'require_details' => true ) ); // The rest of this suite tests the optional setting switched on.
$cfg = AICXA_Frontend::config();
check( is_array( $cfg['details'] ) && false !== strpos( $cfg['details']['intro'], 'Before we get started' ) && isset( $cfg['endpoints']['details'] ), 'widget configuration has the details form, the welcome text and the endpoint' );
check( false === strpos( wp_json_encode( $cfg ), '"details_required"' ), 'whether a visitor still has to give details is not in the cached page configuration' );

echo "--- a new visitor must give details first\n";
$a = visitor();
check( true === $a['_session']['details_required'], 'new visitor: session says details are required' );
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages" );
list( $st, $d ) = call( 'message', cred( $a ) + array( 'message' => 'Do you work weekends?' ) );
check( 403 === $st && 'aicxa_details_required' === $d['code'], 'sending a message without details is refused by the server (403 aicxa_details_required)' );
check( $before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages" ), 'nothing was stored for the refused message' );

echo "--- validation (server side)\n";
$cases = array(
	array( array(), array( 'name', 'email', 'phone' ), 'nothing entered' ),
	array( array( 'name' => 'Jane Doe' ), array( 'email', 'phone' ), 'name without email or phone' ),
	array( array( 'email' => 'jane@example.com' ), array( 'name' ), 'email without a name' ),
	array( array( 'name' => '   ', 'phone' => '4025550100' ), array( 'name' ), 'name of spaces only' ),
	array( array( 'name' => 'J', 'phone' => '4025550100' ), array( 'name' ), 'one-letter name' ),
	array( array( 'name' => str_repeat( 'a', 101 ), 'phone' => '4025550100' ), array( 'name' ), 'name over 100 characters' ),
	array( array( 'name' => 'Jane Doe', 'email' => 'jane@' ), array( 'email' ), 'incomplete email' ),
	array( array( 'name' => 'Jane Doe', 'email' => 'jane doe@example.com' ), array( 'email' ), 'email with a space' ),
	array( array( 'name' => 'Jane Doe', 'email' => 'jane@example.com<script>' ), array( 'email' ), 'email with markup' ),
	array( array( 'name' => 'Jane Doe', 'phone' => '12345' ), array( 'phone' ), 'phone with 5 digits' ),
	array( array( 'name' => 'Jane Doe', 'phone' => '1234567890123456' ), array( 'phone' ), 'phone with 16 digits' ),
	array( array( 'name' => 'Jane Doe', 'phone' => 'call me' ), array( 'phone' ), 'phone with letters' ),
	array( array( 'name' => 'Jane Doe', 'phone' => '402-555-0100 ext 5' ), array( 'phone' ), 'phone with text' ),
	array( array( 'name' => 'Jane Doe', 'email' => 'jane@', 'phone' => '4025550100' ), array( 'email' ), 'valid phone but invalid email: both must be valid if entered' ),
	array( array( 'name' => '<img src=x onerror=alert(1)>', 'phone' => '4025550100' ), array( 'name' ), 'HTML in the name' ),
	array( array( 'name' => "Robert'); DROP TABLE wp_users;--", 'phone' => '4025550100' ), array( 'name' ), 'SQL-like text in the name' ),
	array( array( 'name' => 'http://spam.example', 'phone' => '4025550100' ), array( 'name' ), 'a web address as name' ),
	array( array( 'name' => 'Jane123', 'phone' => '4025550100' ), array( 'name' ), 'digits in the name' ),
);
foreach ( $cases as $case ) {
	limits();
	list( $st, $d ) = call( 'details', cred( $a ) + $case[0] );
	$got = array_keys( (array) $d['fields'] ); sort( $got ); $want = $case[1]; sort( $want );
	check( 400 === $st && $want === $got, 'refused: ' . $case[2] . ' → ' . implode( ', ', $got ) );
}
check( '' === (string) row( $a )->name && '' === (string) row( $a )->lead_status, 'nothing was saved by the refused submissions' );
list( $st, $d ) = call( 'message', cred( $a ) + array( 'message' => 'hello' ) );
check( 403 === $st, 'still blocked after refused submissions' );
limits();
set( array( 'contact_require_consent' => true ) );
list( $st, $d ) = call( 'details', cred( $a ) + array( 'name' => 'Jane Doe', 'email' => 'jane@example.com' ) );
check( 400 === $st && array( 'consent' ) === array_keys( $d['fields'] ), 'consent required by the settings: refused without it' );
set( array( 'contact_require_consent' => false ) );
list( $st, $d ) = call( 'details', cred( $a ) + array( 'name' => 'Jane Doe', 'email' => 'jane@example.com', 'website' => 'http://bot' ) );
check( 400 === $st && '' === (string) row( $a )->name, 'honeypot filled in (bot): refused, nothing saved' );

echo "--- valid details\n";
$n_visitors = vcount(); $mails = array();
list( $st, $d ) = call( 'details', cred( $a ) + array( 'name' => "  Jane   O'Neil-Smith ", 'email' => 'Jane.ONeil@Example.com', 'page_url' => home_url( '/pricing/' ) ) );
$v = row( $a );
check( 200 === $st && true === $d['ok'] && false === $d['details_required'] && '' !== $d['conversation'], 'name and email: accepted' );
check( "Jane O'Neil-Smith" === $v->name && 'Jane.ONeil@Example.com' === $v->email && '' === (string) $v->phone, 'saved as entered (spaces tidied): ' . $v->name . ' / ' . $v->email );
check( 'new' === $v->lead_status && 'pre_chat' === $v->lead_source && ! empty( $v->lead_at ), 'recorded as a new lead, source "Details form before chatting"' );
check( $n_visitors === vcount(), 'no extra visitor record created' );
$conv = AICXA_Conversations::for_visitor( $d['conversation'], (int) $v->id );
$cm   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aicxa_messages WHERE conversation_id = %d AND message_type = 'contact'", $conv->id ) );
$meta = json_decode( $cm->metadata, true );
check( $conv && $cm && 'pre_chat' === $meta['source'] && 'jane.oneil@example.com' === strtolower( $meta['contact']['email'] ), 'details linked to the visitor\'s conversation (shown at the start of the transcript)' );
$act = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aicxa_activity WHERE visitor_id = %d AND activity_type = 'details_submitted'", $v->id ) );
check( $act && (int) $act->conversation_id === (int) $conv->id && false === strpos( $act->metadata, 'Jane' ) && false === strpos( $act->metadata, '@' ), 'activity recorded with the conversation; no personal data in the activity log' );
check( 1 === count( $mails ) && 'owner@example.com' === $mails[0]['to'] && false !== strpos( $mails[0]['message'], "Jane O'Neil-Smith" ), 'lead notification email sent once' );
list( , $s2 ) = call( 'session', cred( $a ) );
check( false === $s2['details_required'] && true === $s2['is_lead'], 'session now: no details needed' );
list( $st, $d ) = call( 'message', cred( $a ) + array( 'conversation' => $conv->conversation_uuid, 'message' => 'Do you work weekends?' ) );
check( 200 === $st && false !== strpos( end( $d['messages'] )['text'], 'Saturday and Sunday' ), 'chat unlocked: questions are answered from the Knowledge Base' );
list( , $s3 ) = call( 'session', cred( $a ) );
check( false === $s3['details_required'] && $s3['conversation'] === $conv->conversation_uuid && count( $s3['messages'] ) >= 3, 'reopening or reloading: no form again; the same conversation with its history' );

echo "--- second submission does not overwrite\n";
list( $st, $d ) = call( 'details', cred( $a ) + array( 'name' => 'Mallory', 'email' => 'mallory@example.com', 'phone' => '4025550199' ) );
$v2 = row( $a );
check( 200 === $st && "Jane O'Neil-Smith" === $v2->name && 'Jane.ONeil@Example.com' === $v2->email && '' === (string) $v2->phone, 'details already given: a second submission changes nothing' );
check( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_activity WHERE visitor_id = %d AND activity_type = 'details_submitted'", $v->id ) ) && 1 === count( $mails ), 'no duplicate lead, activity or email' );

echo "--- phone only, and all three\n";
$b = visitor(); $mails = array();
list( $st, $d ) = call( 'details', cred( $b ) + array( 'name' => 'José Álvarez', 'phone' => '+1 (402) 555-0100' ) );
$vb = row( $b );
check( 200 === $st && 'José Álvarez' === $vb->name && '+1 (402) 555-0100' === $vb->phone && '' === (string) $vb->email, 'name and phone without email: accepted (accented name kept)' );
check( 1 === count( $mails ) && false === strpos( $mails[0]['message'], 'Email:' ) && false !== strpos( $mails[0]['message'], 'Phone: +1 (402) 555-0100' ), 'lead email for a phone-only lead has no empty "Email:" line' );
$c = visitor();
list( $st, $d ) = call( 'details', cred( $c ) + array( 'name' => 'Li Wei', 'email' => 'li@example.com', 'phone' => '020 7946 0958' ) );
$vc = row( $c );
check( 200 === $st && 'li@example.com' === $vc->email && '020 7946 0958' === $vc->phone, 'name, email and phone: all saved' );

echo "--- ownership and other visitors\n";
list( $st ) = call( 'details', array( 'visitor' => $c['visitor'], 'token' => str_repeat( 'f', 64 ), 'name' => 'Eve', 'email' => 'eve@example.com' ) );
check( 401 === $st, 'wrong token: refused (401)' );
list( $st ) = call( 'details', array( 'visitor' => wp_generate_uuid4(), 'token' => str_repeat( 'a', 64 ), 'name' => 'Eve', 'email' => 'eve@example.com' ) );
check( 401 === $st, 'unknown visitor: refused (401)' );
$e = visitor();
list( $st, $d ) = call( 'details', cred( $e ) + array( 'conversation' => $s3['conversation'], 'name' => 'Eve Example', 'email' => 'jane.oneil@example.com' ) );
check( 404 === $st && '' === (string) row( $e )->name, 'another visitor sending Jane\'s conversation ID: refused (404), nothing saved' );
list( $st, $d ) = call( 'details', cred( $e ) + array( 'name' => 'Eve Example', 'email' => 'jane.oneil@example.com' ) );
check( 200 === $st && $d['conversation'] !== $s3['conversation'], 'without it, that visitor gets their own conversation' );
check( "Jane O'Neil-Smith" === row( $a )->name && (int) row( $e )->id !== (int) row( $a )->id, 'entering Jane\'s email address does not give access to Jane\'s record or merge visitors' );
list( , $se ) = call( 'session', cred( $e ) );
check( false === strpos( wp_json_encode( $se ), 'Saturday' ) && false === strpos( wp_json_encode( $se ), "O'Neil" ), 'the other visitor sees none of Jane\'s conversation or details' );
check( ! isset( $d['name'] ) && ! isset( $d['email'] ) && ! isset( $d['phone'] ), 'the details response contains no personal data' );

echo "--- rate limit\n";
limits(); $r = visitor(); $codes = array();
for ( $i = 0; $i < 11; $i++ ) { list( $st ) = call( 'details', cred( $r ) + array( 'name' => 'X' ) ); $codes[] = $st; }
check( 400 === $codes[0] && 429 === end( $codes ), 'more than 10 submissions an hour from one visitor: 429' );
limits();

echo "--- setting off: 1.1 behaviour\n";
set( array( 'require_details' => false ) );
$o = visitor();
check( false === $o['_session']['details_required'], 'session: no details needed' );
list( $st ) = call( 'message', cred( $o ) + array( 'message' => 'Do you work weekends?' ) );
check( 200 === $st, 'messages work without details' );
check( false === AICXA_Frontend::config()['details'], 'no form in the widget configuration' );
set( array( 'require_details' => true ) );
list( , $o2 ) = call( 'session', cred( $o ) );
check( true === $o2['details_required'], 'switched back on: that visitor is asked for details before the next message' );

echo "--- visitors from 1.1.0 who already left details\n";
$old = visitor();
AICXA_Visitors::update_contact( (int) row( $old )->id, array( 'name' => 'Old Lead', 'email' => 'old@example.com' ) );
list( , $so ) = call( 'session', cred( $old ) );
check( false === $so['details_required'], 'a visitor who left name and email through the 1.1 contact form is not asked again' );
$half = visitor();
AICXA_Visitors::update_contact( (int) row( $half )->id, array( 'name' => 'Only Name' ) );
list( $st, $d ) = call( 'details', cred( $half ) + array( 'name' => 'Different Name', 'phone' => '4025550111' ) );
check( 200 === $st && 'Only Name' === row( $half )->name && '4025550111' === row( $half )->phone, 'existing name kept; only the missing phone filled in' );

echo "--- privacy\n";
$exp = apply_filters( 'wp_privacy_personal_data_exporters', array() );
$found = false;
foreach ( $exp as $x ) { if ( false !== stripos( (string) $x['exporter_friendly_name'], 'chat' ) || false !== stripos( (string) $x['exporter_friendly_name'], 'customer' ) ) { $out = call_user_func( $x['callback'], 'li@example.com', 1 ); $found = $found || false !== strpos( wp_json_encode( $out ), '020 7946 0958' ); } }
check( $found, 'personal data export by email includes the phone number' );
$era = apply_filters( 'wp_privacy_personal_data_erasers', array() );
foreach ( $era as $x ) { if ( false !== stripos( (string) $x['eraser_friendly_name'], 'chat' ) || false !== stripos( (string) $x['eraser_friendly_name'], 'customer' ) ) { call_user_func( $x['callback'], 'li@example.com', 1 ); } }
$gone = row( $c );
check( ! $gone || ( '' === (string) $gone->email && '' === (string) $gone->phone ), 'erasure removes the details' );
list( $st, $sx ) = call( 'session', cred( $c ) );
check( 200 === $st && ( true === $sx['details_required'] ), 'after erasure the visitor is asked for details again' );

echo "--- admin data, export, analytics\n";
check( 'Details form before chatting' === AICXA_Visitors::lead_source_labels()['pre_chat'], 'lead source label shown in Visitors & Leads' );
$cols = AICXA_Export::columns( 'conversations', true );
check( isset( $cols['phone'] ) && isset( AICXA_Export::columns( 'visitors', true )['lead_source'] ), 'CSV export: conversations include the visitor phone; visitors include the lead source' );
$out = fopen( 'php://memory', 'w+' ); AICXA_Export::write( $out, 'conversations', array( 'contact' => true ) ); rewind( $out ); $csv = stream_get_contents( $out );
check( false !== strpos( $csv, 'Visitor phone' ) && false !== strpos( $csv, '+1 (402) 555-0100' ), 'conversations CSV contains the phone-only lead\'s phone number' );
$out = fopen( 'php://memory', 'w+' ); AICXA_Export::write( $out, 'leads', array( 'contact' => true ) ); rewind( $out ); $csv = stream_get_contents( $out );
check( false !== strpos( $csv, 'pre_chat' ) && false !== strpos( $csv, 'José Álvarez' ), 'leads CSV contains the new leads with source pre_chat' );
$dr = AICXA_Analytics::date_range( '7' ); $rep = AICXA_Analytics::range( $dr['from'], $dr['to'] );
check( isset( $rep['details_forms'] ) && $rep['details_forms'] >= 4, 'analytics counts details forms: ' . ( isset( $rep['details_forms'] ) ? $rep['details_forms'] : 'missing' ) );

echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
