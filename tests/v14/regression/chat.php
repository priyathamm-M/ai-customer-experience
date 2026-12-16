<?php
// 1.3.0 copy of v12/chat.php: the reply to a request for a person changed (no claim of a transfer).
/**
 * Chat backend tests (public REST API, responder, leads). Usage: php chat.php <site_dir>
 * Expects a fixture site with the scanner fixtures indexed.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array(), $method = 'POST' ) {
	$r = new WP_REST_Request( $method, '/aicxa/v1/chat/' . $route );
	foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); }
	$res = rest_do_request( $r );
	return array( $res->get_status(), $res->get_data(), $res->get_headers() );
}
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( $s, $values ) ); AICXA_Settings::flush_cache(); }
function reset_limits() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" ); wp_cache_flush(); }
wp_set_current_user( 0 );
$home = home_url( '/' );
$t = AICXA_Database::tables();
reset_limits();

// Make sure content is indexed.
if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['knowledge']} WHERE indexing_status = 'indexed'" ) ) {
	AICXA_Content_Scanner::start( 'full' );
	for ( $i = 0; $i < 60; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
}
set( array( 'enabled' => true, 'widget_visibility' => 'everyone', 'contact_form_enabled' => true, 'contact_require_consent' => true, 'contact_phone' => 'optional', 'kb_answers' => true, 'related_pages_search' => false, 'predefined_replies' => '', 'lead_notification' => true, 'lead_notification_email' => '' ) );

echo "--- sessions and identity\n";
$visitors_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['visitors']}" );
list( $st, $a ) = call( 'session', array( 'page_url' => $home . 'shop/', 'device' => 'mobile' ) );
check( 200 === $st && preg_match( '/^[0-9a-f-]{36}$/', $a['visitor'] ) && preg_match( '/^[0-9a-f]{64}$/', $a['token'] ), 'opening the chat creates an anonymous visitor with a 256-bit token' );
$va = AICXA_Visitors::find_by_uuid( $a['visitor'] );
check( $va && hash( 'sha256', $a['token'] ) === $va->token_hash && false === strpos( json_encode( $va ), $a['token'] ), 'only the token hash is stored' );
check( '' === $va->lead_status && 'mobile' === $va->device_type && $home . 'shop/' === $va->first_page_url, 'new visitor is not a lead; device and first page recorded' );
check( array_keys( $a ) == array( 'visitor', 'conversation', 'messages', 'is_lead', 'details_required', 'contact', 'token' ), 'session response contains only the visitor\'s own state: ' . implode( ',', array_keys( $a ) ) );
list( $st, $a2 ) = call( 'session', array( 'visitor' => $a['visitor'], 'token' => $a['token'], 'page_url' => $home ) );
check( 200 === $st && $a2['visitor'] === $a['visitor'] && ! isset( $a2['token'] ), 'resuming with valid credentials returns the same visitor and never re-sends the token' );
list( $st, $x ) = call( 'session', array( 'visitor' => $a['visitor'], 'token' => str_repeat( 'b', 64 ) ) );
check( 200 === $st && $x['visitor'] !== $a['visitor'], 'a wrong token does not give access to that visitor (a new anonymous visitor is created instead)' );
check( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['visitors']}" ) === $visitors_before + 2, 'visitor records are created only by opening the chat' );
list( , , $headers ) = call( 'session', array( 'visitor' => $a['visitor'], 'token' => $a['token'] ) );
check( isset( $headers['Cache-Control'] ) && false !== strpos( $headers['Cache-Control'], 'no-store' ), 'chat responses are not cacheable (Cache-Control: no-store)' );
$cred = array( 'visitor' => $a['visitor'], 'token' => $a['token'] );

echo "--- messages and replies\n";
list( $st, $m ) = call( 'message', $cred + array( 'message' => 'Do you work weekends?', 'page_url' => $home . 'elementor-services-page/', 'page_title' => 'Services' ) );
check( 200 === $st && 2 === count( $m['messages'] ) && 'visitor' === $m['messages'][0]['sender'] && 'bot' === $m['messages'][1]['sender'], 'message stored and an automated reply returned' );
check( false !== strpos( $m['messages'][1]['text'], 'Yes, Saturday and Sunday' ) && 1 === count( $m['messages'][1]['links'] ), 'reply quotes the matching website content (Elementor FAQ) with a link to the page' );
$conv = AICXA_Conversations::for_visitor( $m['conversation'], (int) $va->id );
check( $conv && 'open' === $conv->status && 2 === (int) $conv->message_count && $home . 'elementor-services-page/' === $conv->source_url && 'Services' === $conv->source_title, 'conversation created with source page, status open and message count' );
$rows = $wpdb->get_results( $wpdb->prepare( "SELECT sender_type, provider, metadata, created_at FROM {$t['messages']} WHERE conversation_id = %d ORDER BY id", $conv->id ) );
check( 'visitor' === $rows[0]->sender_type && 'bot' === $rows[1]->sender_type && 'local' === $rows[1]->provider && preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $rows[0]->created_at ), 'messages stored with sender type, timestamp and provider "local" for automated replies' );
check( false !== strpos( $rows[1]->metadata, '"source":"knowledge"' ), 'reply source recorded (knowledge)' );
$cred['conversation'] = $m['conversation'];
list( , $m ) = call( 'message', $cred + array( 'message' => 'xqzv blorp' ) );
check( AICXA_Settings::get( 'fallback_reply' ) === $m['messages'][1]['text'] && true === $m['show_contact'], 'no match: configured fallback reply and the contact form is offered' );
list( , $m ) = call( 'message', $cred + array( 'message' => 'Can I speak to a human please' ) );
check( true === $m['show_contact'] && false !== stripos( $m['messages'][1]['text'], "can't connect you to a person" ), 'request for a person: no transfer is claimed; the follow-up form is offered (1.3 wording)' );
set( array( 'predefined_replies' => "opening hours, open today | We are open 9 to 5.\nparking | Free parking behind the store." ) );
list( , $m ) = call( 'message', $cred + array( 'message' => 'What are your opening hours?' ) );
check( 'We are open 9 to 5.' === $m['messages'][1]['text'], 'predefined reply matched by keyword' );
set( array( 'kb_answers' => false ) );
list( , $m ) = call( 'message', $cred + array( 'message' => 'Do you work weekends?' ) );
check( AICXA_Settings::get( 'fallback_reply' ) === $m['messages'][1]['text'], '"Answer from website content" off: no quoting of content' );
set( array( 'kb_answers' => true, 'related_pages_search' => true ) );
list( , $m ) = call( 'message', $cred + array( 'message' => 'chocolate cake flavour' ) );
check( count( $m['messages'][1]['links'] ) >= 1, 'related pages added when enabled (' . count( $m['messages'][1]['links'] ) . ' links)' );
list( $st ) = call( 'message', $cred + array( 'message' => '<script>alert(1)</script><img src=x onerror=alert(2)>' ) );
check( 400 === $st, 'a message consisting only of markup is rejected as empty' );
list( $st, $m ) = call( 'message', $cred + array( 'message' => 'Hello <script>alert(1)</script>there <b>friend</b> <img src=x onerror=alert(2)>' ) );
$stored = $wpdb->get_var( $wpdb->prepare( "SELECT message_content FROM {$t['messages']} WHERE id = %d", $m['messages'][0]['id'] ) );
check( 200 === $st && false === strpos( $stored, '<' ) && false === strpos( $stored, 'onerror' ) && false !== strpos( $stored, 'friend' ), 'HTML and scripts are stripped from visitor messages before storage: "' . $stored . '"' );
list( $st, $m ) = call( 'message', $cred + array( 'message' => str_repeat( 'a', 5000 ) ) );
check( 200 === $st && 1000 === mb_strlen( $m['messages'][0]['text'] ), 'messages are limited to 1,000 characters' );
list( $st ) = call( 'message', $cred + array( 'message' => "   \n " ) );
check( 400 === $st, 'empty message rejected (400)' );
list( , $m ) = call( 'message', $cred + array( 'message' => 'hello', 'page_url' => 'https://evil.example/phish' ) );
check( $home . 'elementor-services-page/' === AICXA_Visitors::find( $va->id )->last_page_url || 0 === strpos( AICXA_Visitors::find( $va->id )->last_page_url, $home ), 'page URLs from other domains are ignored' );

echo "--- ownership\n";
list( , $b ) = call( 'session', array() );
$credb = array( 'visitor' => $b['visitor'], 'token' => $b['token'] );
list( $st ) = call( 'message', $credb + array( 'conversation' => $cred['conversation'], 'message' => 'let me in' ) );
check( 404 === $st, 'visitor B cannot post into visitor A\'s conversation (404)' );
list( $st ) = call( 'close', $credb + array( 'conversation' => $cred['conversation'] ) );
check( 404 === $st, 'visitor B cannot close visitor A\'s conversation' );
list( $st, $bs ) = call( 'session', $credb );
check( 200 === $st && array() === $bs['messages'], 'visitor B\'s session shows none of A\'s messages' );
list( $st ) = call( 'message', array( 'visitor' => $a['visitor'], 'token' => $b['token'], 'conversation' => $cred['conversation'], 'message' => 'x' ) );
check( 401 === $st, 'A\'s visitor ID with B\'s token is rejected (401)' );
list( $st ) = call( 'message', array( 'visitor' => $a['visitor'], 'message' => 'x' ) );
check( 401 === $st, 'visitor ID without token is rejected (401)' );
check( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['messages']} WHERE message_content IN ('let me in','x')" ) ), 'rejected requests stored nothing' );

echo "--- contact form, consent and leads\n";
$mails = array();
add_filter( 'pre_wp_mail', function ( $r, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );
list( $st, $c ) = call( 'contact', $cred + array( 'name' => '', 'email' => 'not-an-email', 'phone' => '12', 'consent' => false ) );
check( 400 === $st && isset( $c['data']['fields']['name'], $c['data']['fields']['email'], $c['data']['fields']['consent'], $c['data']['fields']['phone'] ), 'invalid contact form: errors for name, email, phone and consent' );
check( '' === AICXA_Visitors::find( $va->id )->lead_status, 'invalid submission does not create a lead' );
list( $st, $c ) = call( 'contact', $cred + array( 'name' => 'Bot', 'email' => 'bot@example.com', 'consent' => true, 'website' => 'http://spam.example' ) );
check( 200 === $st && '' === AICXA_Visitors::find( $va->id )->lead_status && empty( AICXA_Visitors::find( $va->id )->email ), 'honeypot filled: answered as success, nothing stored' );
list( $st, $c ) = call( 'contact', $cred + array( 'name' => '  Jane <b>Doe</b> ', 'email' => 'Jane@Example.com', 'phone' => '+1 (402) 555-0100', 'message' => 'Call me after 5pm', 'consent' => true, 'page_url' => $home . 'shop/' ) );
$v = AICXA_Visitors::find( $va->id );
check( 200 === $st && true === $c['ok'], 'valid contact form accepted' );
check( 'Jane Doe' === $v->name && 'Jane@Example.com' === $v->email && '+1 (402) 555-0100' === $v->phone, 'contact details sanitized and stored' );
check( 'new' === $v->lead_status && 'contact_form' === $v->lead_source && $v->lead_at && $v->consent_at, 'visitor became a New lead (source: contact form) with consent time' );
$act = $wpdb->get_row( $wpdb->prepare( "SELECT metadata FROM {$t['activity']} WHERE visitor_id = %d AND activity_type = 'contact_submitted'", $va->id ) );
check( $act && false !== strpos( $act->metadata, AICXA_Settings::get( 'consent_text' ) ) && false !== strpos( $act->metadata, '"consent":true' ), 'consent and the exact consent text shown are recorded' );
$cm = $wpdb->get_row( $wpdb->prepare( "SELECT message_type, message_content FROM {$t['messages']} WHERE conversation_id = %d AND message_type = 'contact'", $conv->id ) );
check( $cm && 'Call me after 5pm' === $cm->message_content, 'contact message stored in the conversation' );
check( 1 === count( $mails ) && get_option( 'admin_email' ) === $mails[0]['to'] && false !== strpos( $mails[0]['message'], 'Jane@Example.com' ) && false !== strpos( $mails[0]['message'], 'page=aicxa-visitors&visitor=' . $va->id ), 'new-lead email sent to the admin address with details and a link' );
AICXA_Visitors::set_lead_status( $va->id, 'qualified', 'manual', 1 );
reset_limits();
list( $st ) = call( 'contact', $cred + array( 'name' => 'Jane D', 'email' => 'jane@example.com', 'consent' => true ) );
check( 200 === $st && 'qualified' === AICXA_Visitors::find( $va->id )->lead_status && 1 === count( $mails ), 'a second submission updates details but never downgrades the lead status or re-notifies' );
set( array( 'contact_require_consent' => false, 'contact_phone' => 'required' ) );
list( $st, $c ) = call( 'contact', $credb + array( 'name' => 'Sam', 'email' => 'sam@example.com', 'consent' => false ) );
check( 400 === $st && isset( $c['data']['fields']['phone'] ) && ! isset( $c['data']['fields']['consent'] ), 'consent not required when switched off; phone required when set to required' );
set( array( 'contact_form_enabled' => false ) );
list( $st ) = call( 'contact', $credb + array( 'name' => 'Sam', 'email' => 'sam@example.com', 'phone' => '4025550100' ) );
check( 403 === $st, 'contact endpoint refused when the contact form is disabled' );
list( , $m ) = call( 'message', $credb + array( 'message' => 'zzqx nothing' ) );
check( false === $m['show_contact'], 'contact form not offered when disabled' );
set( array( 'contact_form_enabled' => true, 'contact_require_consent' => true, 'contact_phone' => 'optional' ) );
check( '' === AICXA_Visitors::find_by_uuid( $b['visitor'] )->lead_status, 'chatting alone never makes a visitor a lead' );

echo "--- page views, close, resume\n";
list( $st ) = call( 'ping', $cred + array( 'page_url' => $home . 'shipping-information/', 'page_title' => 'Shipping' ) );
$v = AICXA_Visitors::find( $va->id );
check( 200 === $st && 1 === (int) $v->page_views && $home . 'shipping-information/' === $v->last_page_url, 'page view of a chat visitor recorded' );
list( $st ) = call( 'close', array( 'visitor' => $cred['visitor'], 'token' => $cred['token'] ) );
check( 404 === $st, 'close without a conversation ID: 404' );
list( $st ) = call( 'close', $cred + array( 'conversation' => $cred['conversation'] ) );
check( 200 === $st && 'closed' === AICXA_Conversations::for_visitor( $cred['conversation'], (int) $va->id )->status, 'visitor can close (start new) their conversation' );
list( , $s ) = call( 'session', $cred );
check( '' === $s['conversation'] && array() === $s['messages'] && true === $s['is_lead'], 'after closing, the chat opens empty; lead state returned' );
list( , $m ) = call( 'message', $cred + array( 'message' => 'Writing again', 'conversation' => $cred['conversation'] ) );
check( $m['conversation'] === $cred['conversation'] && 'open' === AICXA_Conversations::for_visitor( $cred['conversation'], (int) $va->id )->status, 'writing in a closed conversation reopens it' );
AICXA_Conversations::set_status( array( (int) $conv->id ), 'archived' );
list( , $m ) = call( 'message', $cred + array( 'message' => 'After archive', 'conversation' => $cred['conversation'] ) );
check( $m['conversation'] !== $cred['conversation'], 'an archived conversation is not continued; a new one starts' );

echo "--- availability, visibility and blocking\n";
set( array( 'enabled' => false ) );
list( $st ) = call( 'session', array() );
list( $st2 ) = call( 'message', $cred + array( 'message' => 'hi' ) );
check( 403 === $st && 403 === $st2, 'plugin features disabled: chat endpoints refuse (403)' );
set( array( 'enabled' => true, 'widget_visibility' => 'logged_in' ) );
list( $st ) = call( 'session', array() );
wp_set_current_user( 1 );
list( $st2 ) = call( 'session', array() );
wp_set_current_user( 0 );
check( 403 === $st && 200 === $st2, '"Logged-in users only": refused for anonymous requests, allowed for a logged-in user' );
set( array( 'widget_visibility' => 'admins' ) );
$sub = wp_insert_user( array( 'user_login' => 'sub' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
list( $st ) = call( 'session', array() );
wp_set_current_user( 1 );
list( $st2 ) = call( 'session', array() );
wp_set_current_user( 0 );
check( 403 === $st && 200 === $st2, '"Administrators only": subscriber refused, administrator allowed' );
set( array( 'widget_visibility' => 'everyone' ) );
AICXA_Visitors::set_status( (int) $va->id, 'blocked' );
list( $st ) = call( 'message', $cred + array( 'message' => 'blocked?' ) );
list( $st2 ) = call( 'session', $cred );
check( 403 === $st && 403 === $st2, 'blocked visitor cannot chat' );
AICXA_Visitors::set_status( (int) $va->id, 'active' );

echo "--- non-public content is never quoted\n";
$secret = 'zebrafinchquartz';
$draft  = wp_insert_post( array( 'post_title' => 'Draft ' . $secret, 'post_content' => "Internal $secret pricing", 'post_status' => 'draft', 'post_type' => 'page' ) );
$priv   = wp_insert_post( array( 'post_title' => 'Private ' . $secret, 'post_content' => "Private $secret notes", 'post_status' => 'private', 'post_type' => 'page' ) );
$pw     = wp_insert_post( array( 'post_title' => 'Locked ' . $secret, 'post_content' => "Locked $secret content", 'post_status' => 'publish', 'post_password' => 'pw', 'post_type' => 'page' ) );
$pub    = wp_insert_post( array( 'post_title' => 'Public ' . $secret, 'post_content' => "Public $secret details", 'post_status' => 'publish', 'post_type' => 'page' ) );
AICXA_Content_Scanner::start( 'full' );
for ( $i = 0; $i < 60; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
$rec = AICXA_Knowledge_Base::find_by_post( $pub );
AICXA_Knowledge_Base::set_excluded( array( (int) $rec->id ), true );
$r = AICXA_Responder::reply( $secret );
check( 'fallback' === $r['source'] && false === strpos( $r['text'], $secret ), 'draft, private, password-protected and excluded content are never quoted' );
AICXA_Knowledge_Base::set_excluded( array( (int) $rec->id ), false );
AICXA_Content_Scanner::start( 'full' );
for ( $i = 0; $i < 60; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
$r = AICXA_Responder::reply( $secret );
check( 'knowledge' === $r['source'] && false !== strpos( $r['text'], "Public $secret details" ), 'the same content is quoted once it is published and included' );
foreach ( array( $draft, $priv, $pw, $pub ) as $id ) { wp_delete_post( $id, true ); }

echo "--- rate limiting\n";
reset_limits();
add_filter( 'aicxa_rate_limits', function ( $l ) { $l['message_visitor'] = array( 3, 60 ); $l['session_ip'] = array( 2, 60 ); return $l; } );
$codes = array();
for ( $i = 0; $i < 5; $i++ ) { list( $codes[] ) = call( 'message', $credb + array( 'message' => "flood $i" ) ); }
check( array( 200, 200, 200, 429, 429 ) === $codes, 'message flood: 3 allowed, then 429 (' . implode( ',', $codes ) . ')' );
$codes = array();
for ( $i = 0; $i < 3; $i++ ) { list( $codes[] ) = call( 'session', array() ); }
check( array( 200, 200, 429 ) === $codes, 'new-visitor creation limited per IP (' . implode( ',', $codes ) . ')' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.8';
list( $st ) = call( 'session', array() );
check( 200 === $st, 'another IP is not affected' );
check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['visitors']} WHERE first_page_url LIKE '%198.51%'" ) && false === strpos( json_encode( $wpdb->get_results( "SELECT * FROM {$t['visitors']}" ) ), '198.51.100' ), 'IP addresses are not stored in the visitor table' );
reset_limits();

echo "--- admin display escapes stored content\n";
$xconv = AICXA_Conversations::create( (int) $va->id, array() );
$wpdb->insert( $t['messages'], array( 'conversation_id' => $xconv->id, 'sender_type' => 'visitor', 'message_content' => '<img src=x onerror=alert(3)>', 'created_at' => current_time( 'mysql', true ) ) );
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
$_GET = array( 'page' => 'aicxa-conversations', 'conversation' => $xconv->id );
ob_start(); ( new AICXA_Admin() )->render_page(); $html = ob_get_clean();
check( false !== strpos( $html, '&lt;img src=x onerror=alert(3)&gt;' ) && false === strpos( $html, '<img src=x' ), 'raw HTML stored directly in the database is escaped in the admin transcript' );

echo $f ? "CHAT FAILED ($f failed, $p passed)\n" : "CHAT OK ($p passed)\n";
