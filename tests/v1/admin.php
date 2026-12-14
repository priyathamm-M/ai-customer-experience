<?php
/**
 * Admin actions over HTTP (real cookies + nonces), exports, analytics, privacy, maintenance.
 * Usage: php admin.php <site_dir>   (site served at http://127.0.0.1:8082)
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$t = AICXA_Database::tables();
$base = 'http://127.0.0.1:8082';
// WooCommerce's one-time redirect to its setup wizard on the first admin page view.
delete_transient( '_wc_activation_redirect' );
delete_transient( 'elementor_activation_redirect' ); // Elementor's one-time onboarding redirect.
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );

// ---- users -----------------------------------------------------------------
add_role( 'aicxa_agent', 'Chat agent', array( 'read' => true, 'aicxa_view_conversations' => true ) );
add_role( 'aicxa_exporter', 'Exporter', array( 'read' => true, 'aicxa_export' => true ) );
function make_user( $role ) {
	$login = $role . wp_rand( 1000, 99999 );
	return wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
$users = array( 'admin' => 1, 'agent' => make_user( 'aicxa_agent' ), 'exporter' => make_user( 'aicxa_exporter' ), 'subscriber' => make_user( 'subscriber' ) );
$sessions = array();
function login_as( $who ) {
	global $users, $sessions;
	$uid = $users[ $who ];
	if ( ! isset( $sessions[ $who ] ) ) {
		$exp   = time() + 3600;
		$token = WP_Session_Tokens::get_instance( $uid )->create( $exp );
		$sessions[ $who ] = array(
			'token'  => $token,
			'cookie' => array( LOGGED_IN_COOKIE => wp_generate_auth_cookie( $uid, $exp, 'logged_in', $token ), AUTH_COOKIE => wp_generate_auth_cookie( $uid, $exp, 'auth', $token ) ),
		);
	}
	$_COOKIE[ LOGGED_IN_COOKIE ] = $sessions[ $who ]['cookie'][ LOGGED_IN_COOKIE ];
	wp_set_current_user( $uid );
	return $sessions[ $who ]['cookie'];
}
function http( $who, $method, $path, $body = array() ) {
	global $base;
	$cookies = $who ? login_as( $who ) : array();
	$jar = array();
	foreach ( $cookies as $k => $v ) { $jar[] = new WP_Http_Cookie( array( 'name' => $k, 'value' => $v ) ); }
	$r = wp_remote_request( $base . $path, array( 'method' => $method, 'body' => $body, 'cookies' => $jar, 'redirection' => 0, 'timeout' => 60 ) );
	if ( is_wp_error( $r ) ) { return array( 0, '', '' ); }
	return array( (int) wp_remote_retrieve_response_code( $r ), wp_remote_retrieve_body( $r ), (string) wp_remote_retrieve_header( $r, 'location' ) );
}
function post_action( $who, $action, $nonce_action, $fields = array(), $bad_nonce = false ) {
	login_as( $who ?: 'admin' );
	$nonce = $bad_nonce ? 'deadbeef00' : wp_create_nonce( $nonce_action );
	return http( $who, 'POST', '/wp-admin/admin-post.php', array_merge( array( 'action' => $action, '_wpnonce' => $nonce ), $fields ) );
}
function get_action( $who, $action, $nonce_action, $args ) {
	login_as( $who );
	$args = array_merge( array( 'action' => $action, '_wpnonce' => wp_create_nonce( $nonce_action ) ), $args );
	return http( $who, 'GET', '/wp-admin/admin-post.php?' . http_build_query( $args ) );
}

// ---- data ------------------------------------------------------------------
function visitor( $name, $email, $lead = '', $first = '-5 days' ) {
	list( $v ) = AICXA_Visitors::create( array( 'page_url' => home_url( '/' ), 'device_type' => 'desktop' ) );
	if ( $name || $email ) { AICXA_Visitors::update_contact( (int) $v->id, array( 'name' => $name, 'email' => $email ) ); }
	if ( $lead ) { AICXA_Visitors::set_lead_status( (int) $v->id, $lead, 'contact_form' ); }
	global $wpdb;
	$when = gmdate( 'Y-m-d H:i:s', strtotime( $first ) );
	$wpdb->update( AICXA_Database::table( 'visitors' ), array( 'first_seen' => $when, 'created_at' => $when ), array( 'id' => $v->id ) );
	return AICXA_Visitors::find( (int) $v->id );
}
function conversation( $v, $msgs, $started = '-2 days' ) {
	$c = AICXA_Conversations::create( (int) $v->id, array( 'page_url' => home_url( '/shop/' ), 'page_title' => 'Shop' ) );
	foreach ( $msgs as $m ) { AICXA_Conversations::add_message( $c, $m[0], $m[1], 'text', 'bot' === $m[0] ? array( 'source' => $m[2] ?? 'fallback' ) : array() ); }
	global $wpdb;
	$when = gmdate( 'Y-m-d H:i:s', strtotime( $started ) );
	$wpdb->update( AICXA_Database::table( 'conversations' ), array( 'started_at' => $when, 'last_message_at' => $when ), array( 'id' => $c->id ) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . AICXA_Database::table( 'messages' ) . ' SET created_at = %s WHERE conversation_id = %d', $when, $c->id ) );
	return AICXA_Conversations::find( (int) $c->id );
}
foreach ( $t as $k => $table ) { if ( 'knowledge' !== $k && 'knowledge_chunks' !== $k ) { $wpdb->query( "DELETE FROM $table" ); } }
$v1 = visitor( 'Ann Lead', 'ann@example.com', 'new' );
$v2 = visitor( '=HYPERLINK("http://evil.example","x")', 'formula@example.com', 'qualified' );
$v3 = visitor( '', '', '', '-40 days' );
$c1 = conversation( $v1, array( array( 'visitor', 'Do you deliver?' ), array( 'bot', 'We deliver.', 'knowledge' ) ) );
$c2 = conversation( $v2, array( array( 'visitor', '+cmd|calc' ), array( 'bot', 'Fallback', 'fallback' ) ), '-1 day' );
$c3 = conversation( $v3, array( array( 'visitor', 'old question' ) ), '-40 days' );

echo "--- permissions and nonces\n";
$home_cap = array();
foreach ( array( 'admin', 'agent', 'exporter', 'subscriber' ) as $who ) {
	list( $st ) = http( $who, 'GET', '/wp-admin/admin.php?page=aicxa-visitors' );
	list( $st2 ) = http( $who, 'GET', '/wp-admin/admin.php?page=aicxa-export' );
	list( $st3 ) = http( $who, 'GET', '/wp-admin/admin.php?page=aicxa-knowledge' );
	$home_cap[ $who ] = "$st/$st2/$st3";
}
check( '200/200/200' === $home_cap['admin'] && '200/403/403' === $home_cap['agent'] && '403/200/403' === $home_cap['exporter'] && '403/403/403' === $home_cap['subscriber'], 'screen access by role (visitors/export/knowledge): ' . json_encode( $home_cap ) );
list( $st ) = post_action( 'agent', 'aicxa_visitor_save', 'aicxa_visitor_save_' . $v1->id, array( 'id' => $v1->id, 'lead_status' => 'qualified' ), true );
check( 403 === $st && 'new' === AICXA_Visitors::find( $v1->id )->lead_status, 'invalid nonce rejected (403), nothing changed' );
list( $st ) = post_action( 'subscriber', 'aicxa_visitor_save', 'aicxa_visitor_save_' . $v1->id, array( 'id' => $v1->id, 'lead_status' => 'qualified' ) );
check( 403 === $st && 'new' === AICXA_Visitors::find( $v1->id )->lead_status, 'subscriber cannot change a visitor (403)' );
list( $st, , $loc ) = http( null, 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_visitor_bulk', 'bulk_action' => 'delete', 'ids' => array( $v1->id ) ) );
check( AICXA_Visitors::find( $v1->id ) && ( 302 === $st || 400 === $st || 200 === $st ), 'logged-out request does nothing (no nopriv handlers); status ' . $st );
$nopriv = 0;
foreach ( array( 'visitor_save', 'visitor_action', 'visitor_bulk', 'conversation_action', 'conversation_bulk', 'note_add', 'note_delete', 'export', 'check_updates' ) as $a ) {
	$nopriv += has_action( 'admin_post_nopriv_aicxa_' . $a ) ? 1 : 0;
}
check( 0 === $nopriv, 'no admin-post action is registered for logged-out users' );

echo "--- visitors and leads\n";
$ret = admin_url( 'admin.php?page=aicxa-visitors&visitor=' . $v1->id );
list( $st, , $loc ) = post_action( 'agent', 'aicxa_visitor_save', 'aicxa_visitor_save_' . $v1->id, array( 'id' => $v1->id, 'name' => 'Ann L.', 'email' => 'ann@new.example', 'phone' => '555 0100', 'company' => 'Acme', 'lead_status' => 'qualified', 'visitor_status' => 'active', 'return' => $ret ) );
$v = AICXA_Visitors::find( $v1->id );
check( 302 === $st && 0 === strpos( $loc, $ret ) && false !== strpos( $loc, 'aicxa_notice=visitor_saved' ), 'agent saves visitor; redirected back with a notice' );
check( 'Ann L.' === $v->name && 'ann@new.example' === $v->email && 'Acme' === $v->company && 'qualified' === $v->lead_status, 'contact details and lead status updated' );
$log = $wpdb->get_row( $wpdb->prepare( "SELECT metadata FROM {$t['activity']} WHERE visitor_id = %d AND activity_type = 'lead_status' ORDER BY id DESC", $v1->id ) );
check( $log && false !== strpos( $log->metadata, '"from":"new","to":"qualified","user":' . $users['agent'] ), 'lead status change logged with old/new status and user' );
list( $st, , $loc ) = post_action( 'agent', 'aicxa_visitor_save', 'aicxa_visitor_save_' . $v1->id, array( 'id' => $v1->id, 'email' => 'not valid', 'lead_status' => 'qualified', 'return' => $ret ) );
check( false !== strpos( $loc, 'invalid_email' ) && 'ann@new.example' === AICXA_Visitors::find( $v1->id )->email, 'invalid email rejected, previous email kept' );
list( $st, , $loc ) = post_action( 'agent', 'aicxa_visitor_save', 'aicxa_visitor_save_' . $v3->id, array( 'id' => $v3->id, 'lead_status' => 'new', 'return' => 'https://evil.example/' ) );
$v = AICXA_Visitors::find( $v3->id );
check( 'new' === $v->lead_status && 'manual' === $v->lead_source, 'administrator can manually make a visitor a lead (source: manual)' );
check( 0 === strpos( $loc, admin_url( 'admin.php?page=aicxa-visitors' ) ), 'redirect target outside the plugin screens is ignored (no open redirect)' );
list( $st, , $loc ) = post_action( 'agent', 'aicxa_visitor_bulk', 'aicxa_visitor_bulk', array( 'bulk_action' => 'lead_converted', 'ids' => array( $v1->id, $v3->id ) ) );
check( 'converted' === AICXA_Visitors::find( $v1->id )->lead_status && 'converted' === AICXA_Visitors::find( $v3->id )->lead_status && false !== strpos( $loc, 'aicxa_count=2' ), 'bulk: mark two leads Converted' );
list( $st ) = post_action( 'agent', 'aicxa_visitor_bulk', 'aicxa_visitor_bulk', array( 'bulk_action' => 'lead_none', 'ids' => array( $v3->id ) ) );
$v = AICXA_Visitors::find( $v3->id );
check( '' === $v->lead_status && null === $v->lead_at, 'bulk: remove lead status ("Not a lead")' );
post_action( 'agent', 'aicxa_visitor_bulk', 'aicxa_visitor_bulk', array( 'bulk_action' => 'block', 'ids' => array( $v3->id ) ) );
check( 'blocked' === AICXA_Visitors::find( $v3->id )->visitor_status, 'bulk: block visitor' );
list( $st ) = post_action( 'agent', 'aicxa_visitor_bulk', 'aicxa_visitor_bulk', array( 'bulk_action' => 'delete', 'ids' => array( $v3->id ) ) );
check( 403 === $st && AICXA_Visitors::find( $v3->id ), 'agent cannot delete visitors (403)' );

echo "--- notes\n";
$ret = admin_url( 'admin.php?page=aicxa-visitors&visitor=' . $v1->id );
post_action( 'agent', 'aicxa_note_add', 'aicxa_note_add_visitor_' . $v1->id, array( 'object_type' => 'visitor', 'object_id' => $v1->id, 'note' => "Called back <b>Tuesday</b>\nInterested", 'return' => $ret ) );
$note = AICXA_Notes::for_object( 'visitor', $v1->id );
check( 1 === count( $note ) && "Called back Tuesday\nInterested" === $note[0]->note && (int) $users['agent'] === (int) $note[0]->user_id, 'note added (tags stripped, author recorded)' );
list( , , $loc ) = get_action( 'agent', 'aicxa_note_delete', 'aicxa_note_delete_' . $note[0]->id, array( 'id' => $note[0]->id, 'object_type' => 'visitor', 'object_id' => $v2->id ) );
check( 1 === count( AICXA_Notes::for_object( 'visitor', $v1->id ) ), 'a note cannot be deleted through another visitor' );
get_action( 'agent', 'aicxa_note_delete', 'aicxa_note_delete_' . $note[0]->id, array( 'id' => $note[0]->id, 'object_type' => 'visitor', 'object_id' => $v1->id ) );
check( 0 === count( AICXA_Notes::for_object( 'visitor', $v1->id ) ), 'note deleted' );
post_action( 'agent', 'aicxa_note_add', 'aicxa_note_add_conversation_' . $c1->id, array( 'object_type' => 'conversation', 'object_id' => $c1->id, 'note' => 'Conversation note' ) );
check( 1 === count( AICXA_Notes::for_object( 'conversation', $c1->id ) ), 'conversation note added' );

echo "--- conversations\n";
get_action( 'agent', 'aicxa_conversation_action', 'aicxa_conversation_action_' . $c1->id, array( 'id' => $c1->id, 'task' => 'close' ) );
$c = AICXA_Conversations::find( $c1->id );
check( 'closed' === $c->status && $c->ended_at, 'close a conversation (end time recorded)' );
get_action( 'agent', 'aicxa_conversation_action', 'aicxa_conversation_action_' . $c1->id, array( 'id' => $c1->id, 'task' => 'reopen' ) );
check( 'open' === AICXA_Conversations::find( $c1->id )->status && null === AICXA_Conversations::find( $c1->id )->ended_at, 'reopen' );
post_action( 'agent', 'aicxa_conversation_bulk', 'aicxa_conversation_bulk', array( 'bulk_action' => 'archive', 'ids' => array( $c1->id, $c2->id ) ) );
check( 'archived' === AICXA_Conversations::find( $c1->id )->status && 'archived' === AICXA_Conversations::find( $c2->id )->status, 'bulk archive' );
list( $st ) = get_action( 'agent', 'aicxa_conversation_action', 'aicxa_conversation_action_' . $c2->id, array( 'id' => $c2->id, 'task' => 'delete' ) );
check( 403 === $st && AICXA_Conversations::find( $c2->id ), 'agent cannot delete conversations (403)' );
$q = AICXA_Conversations::query( array( 'search' => 'deliver' ) );
check( 1 === $q['total'] && (int) $q['items'][0]->id === (int) $c1->id && 'Do you deliver?' === $q['items'][0]->first_message, 'conversation search finds message text; list shows first visitor message' );
$q = AICXA_Conversations::query( array( 'status' => 'active' ) );
check( 1 === $q['total'], 'default view hides archived conversations' );
$q = AICXA_Visitors::query( array( 'view' => 'leads' ) );
check( 2 === $q['total'], 'visitors "Leads" view lists only leads' );
$q = AICXA_Visitors::query( array( 'search' => 'formula@' ) );
check( 1 === $q['total'], 'visitor search by email' );

echo "--- analytics (figures equal database records)\n";
$range = AICXA_Analytics::date_range( '30' );
$r     = AICXA_Analytics::range( $range['from'], $range['to'] );
check( 2 === $r['visitors'], 'new visitors in the last 30 days: 2 (one visitor is 40 days old)' );
check( 2 === $r['conversations'] && 2 === $r['visitor_messages'] && 2 === $r['bot_messages'], 'conversations 2, visitor messages 2, automated replies 2 in range' );
check( 1 === $r['sources']['knowledge'] && 1 === $r['sources']['fallback'], 'reply sources counted (knowledge 1, fallback 1)' );
$sum = 0; foreach ( $r['daily'] as $d ) { $sum += $d['conversations']; }
check( 30 === count( $r['daily'] ) && 2 === $sum, 'daily series covers 30 days and adds up to the total' );
$all = AICXA_Analytics::overview();
check( 3 === $all['visitors'] && 3 === $all['conversations'] && 5 === $all['messages'], 'all-time totals match the tables' );
$r = AICXA_Analytics::range( gmdate( 'Y-m-d', strtotime( '-45 days' ) ), gmdate( 'Y-m-d', strtotime( '-35 days' ) ) );
check( 1 === $r['visitors'] && 1 === $r['conversations'], 'custom range finds the old visitor and conversation' );

echo "--- CSV export\n";
login_as( 'exporter' );
list( $st, $csv ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'visitors', 'contact' => '1' ) );
$lines = array_map( 'str_getcsv', array_filter( explode( "\n", trim( substr( $csv, 3 ) ) ) ) );
check( 200 === $st && "\xEF\xBB\xBF" === substr( $csv, 0, 3 ) && 'Visitor ID' === $lines[0][0], 'visitors CSV downloads with UTF-8 BOM and header row' );
check( 4 === count( $lines ), 'one row per visitor (3) plus header' );
check( false !== strpos( $csv, "'=HYPERLINK" ) && false === strpos( $csv, ',=HYPERLINK' ) && false === strpos( $csv, '"=HYPERLINK' ), 'formula in a name is neutralised (prefixed with an apostrophe)' );
list( , $csv2 ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'visitors' ) );
check( false === strpos( $csv2, 'ann@' ) && false === strpos( $csv2, 'Email' ), 'without "Include contact details" no names or emails are exported' );
list( , $csv3 ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'messages', 'contact' => '1', 'from' => gmdate( 'Y-m-d', strtotime( '-30 days' ) ), 'to' => gmdate( 'Y-m-d' ) ) );
$ml = array_map( 'str_getcsv', array_filter( explode( "\n", trim( substr( $csv3, 3 ) ) ) ) );
check( 5 === count( $ml ) && false !== strpos( $csv3, "'+cmd|calc" ), 'messages CSV with date filter: 4 messages in range; "+cmd" neutralised' );
list( , $csv4 ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'leads', 'lead_status' => 'qualified', 'contact' => '1' ) );
check( 2 === count( array_filter( explode( "\n", trim( $csv4 ) ) ) ) && false !== strpos( $csv4, 'formula@example.com' ), 'leads CSV filtered by status' );
list( , $csv5 ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'conversations', 'contact' => '1' ) );
list( , $csv6 ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'knowledge' ) );
$krows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['knowledge']}" );
$kcsv  = fopen( 'php://memory', 'r+' ); fwrite( $kcsv, substr( $csv6, 3 ) ); rewind( $kcsv ); $kn = -1; while ( false !== fgetcsv( $kcsv, 0, ',', '"', '' ) ) { $kn++; }
check( 4 === count( array_filter( explode( "\n", trim( $csv5 ) ) ) ) && $kn === $krows, "conversations CSV (3 rows) and Knowledge Base CSV ($kn of $krows records, multi-line text kept in quoted cells)" );
list( $st ) = http( 'agent', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => wp_create_nonce( 'aicxa_export' ), 'type' => 'visitors' ) );
check( 403 === $st, 'user without the export capability cannot export (403)' );
login_as( 'exporter' );
list( $st ) = http( 'exporter', 'POST', '/wp-admin/admin-post.php', array( 'action' => 'aicxa_export', '_wpnonce' => 'bad', 'type' => 'visitors' ) );
check( 403 === $st, 'export with an invalid nonce refused' );

echo "--- privacy tools\n";
$exp = AICXA_Privacy::export( 'formula@example.com', 1 );
check( 1 === count( $exp['data'] ) && 'aicxa-visitor' === $exp['data'][0]['group_id'] && false === $exp['done'], 'personal data export page 1: profile' );
$exp2 = AICXA_Privacy::export( 'formula@example.com', 2 );
check( 'aicxa-conversations' === $exp2['data'][0]['group_id'] && 2 === count( $exp2['data'][0]['data'] ) && true === $exp2['done'], 'page 2: the conversation with its 2 messages; done' );
check( array() === AICXA_Privacy::export( 'nobody@example.com', 1 )['data'], 'unknown email exports nothing' );
$er = AICXA_Privacy::erase( 'formula@example.com', 1 );
check( 1 === $er['items_removed'] && ! AICXA_Visitors::find( $v2->id ) && ! AICXA_Conversations::find( $c2->id ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['messages']} WHERE conversation_id = %d", $c2->id ) ), 'erasure removes the visitor, conversations and messages' );
$ex = apply_filters( 'wp_privacy_personal_data_exporters', array() );
$es = apply_filters( 'wp_privacy_personal_data_erasers', array() );
check( isset( $ex['ai-customer-experience'], $es['ai-customer-experience'] ), 'exporter and eraser registered with WordPress' );

echo "--- delete cascade and maintenance\n";
login_as( 'admin' );
list( $st, , $loc ) = post_action( 'admin', 'aicxa_visitor_bulk', 'aicxa_visitor_bulk', array( 'bulk_action' => 'delete', 'ids' => array( $v3->id ) ) );
check( ! AICXA_Visitors::find( $v3->id ) && ! AICXA_Conversations::find( $c3->id ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['activity']} WHERE visitor_id = %d", $v3->id ) ), 'administrator deletes a visitor: conversations, messages and activity removed too' );
$old = conversation( $v1, array( array( 'visitor', 'stale' ) ), '-3 days' );
$s = get_option( 'aicxa_settings' ); $s['auto_close_hours'] = 24; $s['conversation_retention_days'] = 0; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
$res = AICXA_Maintenance::run();
check( 'closed' === AICXA_Conversations::find( $old->id )->status && $res['closed'] >= 1, 'inactive open conversations closed automatically after 24 hours' );
$ancient = conversation( $v1, array( array( 'visitor', 'ancient' ) ), '-400 days' );
$s['conversation_retention_days'] = 365; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
$res = AICXA_Maintenance::run();
check( ! AICXA_Conversations::find( $ancient->id ) && AICXA_Conversations::find( $old->id ) && 1 === $res['expired'], 'retention deletes conversations older than 365 days only' );
$s['conversation_retention_days'] = 0; update_option( 'aicxa_settings', $s );
list( $st ) = get_action( 'admin', 'aicxa_conversation_action', 'aicxa_conversation_action_' . $c1->id, array( 'id' => $c1->id, 'task' => 'delete' ) );
check( ! AICXA_Conversations::find( $c1->id ) && 0 === count( AICXA_Notes::for_object( 'conversation', $c1->id ) ), 'administrator deletes a conversation with its notes' );
check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['messages']} m LEFT JOIN {$t['conversations']} c ON c.id = m.conversation_id WHERE c.id IS NULL" ), 'no orphaned messages left' );

echo $f ? "ADMIN FAILED ($f failed, $p passed)\n" : "ADMIN OK ($p passed)\n";
