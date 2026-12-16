<?php
// 1.3.0 copy of v11/conversation.php: public messages also carry "actions" (contact options).
/**
 * 1.1 conversation tests: follow-up questions through the public chat API, context
 * across messages, ownership. Usage: php conversation.php <site_dir>
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.33';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( $s, $values ) ); AICXA_Settings::flush_cache(); }
function reset_limits() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" ); wp_cache_flush(); }
function visitor() { list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); return array( 'visitor' => $a['visitor'], 'token' => $a['token'] ); }
/** Sends a message; returns the bot message (public array) and updates the conversation in $cred. */
function say( &$cred, $text ) {
	list( $st, $m ) = call( 'message', $cred + array( 'message' => $text ) );
	if ( 200 !== $st ) { return array( 'status' => $st, 'text' => '', 'links' => array(), 'error' => $m ); }
	$cred['conversation'] = $m['conversation'];
	$bot = end( $m['messages'] );
	$bot['status'] = $st;
	$bot['show_contact'] = $m['show_contact'];
	return $bot;
}
function has( $b, $s ) { return false !== strpos( $b['text'], $s ); }
function titles( $b ) { return wp_list_pluck( $b['links'], 'title' ); }
wp_set_current_user( 0 );
reset_limits();
set( array( 'enabled' => true, 'widget_visibility' => 'everyone', 'contact_form_enabled' => true, 'kb_answers' => true, 'related_pages_search' => false, 'predefined_replies' => '', 'related_words' => '' ) );

echo "--- follow-up questions in one conversation\n";
$a = visitor();
$b = say( $a, 'Tell me about your dedicated servers' );
check( 200 === $b['status'] && has( $b, '## Dedicated Servers' ), 'first question answered' );
$first = $b['text'];
$b = say( $a, 'Explain that in more detail' );
check( has( $b, 'Hardware specifications' ) && has( $b, 'Management options' ) && has( $b, '"dedicated servers"' ), '"Explain that in more detail": more about the same subject' );
check( ! has( $b, 'physical machine that is not shared' ), 'more detail adds new passages instead of repeating the previous answer' );
$b = say( $a, 'What else should I know?' );
check( ( has( $b, 'everything I found' ) && $b['show_contact'] ) || ( has( $b, 'dedicated' ) && ! has( $b, 'Intel Xeon' ) ), '"What else should I know?": either new information or says that is everything and offers the team' );
$b = say( $a, 'Can you give me an example?' );
check( has( $b, 'example from our website' ) && has( $b, 'furniture retailer' ), '"Can you give me an example?": the case study about dedicated servers' );
$b = say( $a, 'What about the technical side?' );
check( has( $b, 'technical details' ) && has( $b, 'NVMe' ) && has( $b, '"dedicated servers"' ), '"What about the technical side?": hardware of the dedicated servers' );
$b = say( $a, 'And how much does it cost?' );
check( has( $b, '$149 per month' ) && ! has( $b, '$24' ) && ! has( $b, 'Cake' ), '"How much does it cost?": the price of the subject being discussed, not other prices' );
$b = say( $a, 'What are the advantages?' );
check( has( $b, 'does not list advantages of "dedicated servers"' ), '"What are the advantages?": honest when the page lists none' );
$b = say( $a, 'What about cloud VPS?' );
check( has( $b, '## Cloud VPS Hosting' ) && ! has( $b, 'Intel Xeon' ), 'a new subject replaces the old one' );
$b = say( $a, 'What are the advantages?' );
check( has( $b, 'mentions these benefits of "cloud vps"' ) && has( $b, 'Automatic daily snapshots' ), '"What are the advantages?" now refers to cloud VPS' );
$b = say( $a, 'Can you compare them?' );
check( has( $b, '## Cloud VPS Hosting' ) && has( $b, '## Dedicated Servers' ) && has( $b, 'each option' ), '"Can you compare them?": the last two subjects side by side' );
$b = say( $a, 'Does it include backups?' );
check( has( $b, 'snapshots' ), '"Does it include backups?": new word, same subject' );
$b = say( $a, 'thanks' );
check( 'You are welcome!' === $b['text'], 'thanks reply unchanged' );
$b = say( $a, 'Tell me more' );
check( has( $b, 'cloud vps' ) || has( $b, 'Cloud VPS' ), 'context survives small talk in between' );

echo "--- context is per conversation and per visitor\n";
$conv = AICXA_Conversations::for_visitor( $a['conversation'], (int) AICXA_Visitors::find_by_uuid( $a['visitor'] )->id );
$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metadata FROM {$wpdb->prefix}aicxa_messages WHERE conversation_id = %d AND sender_type = 'bot' ORDER BY id DESC LIMIT 1", $conv->id ) );
$meta = json_decode( $rows[0]->metadata, true );
check( isset( $meta['context']['terms'], $meta['context']['pages'], $meta['context']['chunks'] ) && ! isset( $meta['context']['text'] ), 'the subject is stored with the automated reply (terms and page/passage IDs only)' );
list( , $hist ) = call( 'session', array( 'visitor' => $a['visitor'], 'token' => $a['token'] ) );
$keys = array_keys( end( $hist['messages'] ) );
sort( $keys );
check( array( 'actions', 'id', 'links', 'sender', 'sources', 'text', 'time', 'type' ) === $keys, 'visitors never receive the stored context: ' . implode( ',', $keys ) );
$fresh = array( 'visitor' => $a['visitor'], 'token' => $a['token'], 'conversation' => '' );
list( , $closed ) = call( 'close', array( 'visitor' => $a['visitor'], 'token' => $a['token'], 'conversation' => $a['conversation'] ) );
unset( $fresh['conversation'] );
$b = say( $fresh, 'Explain that in more detail' );
check( $fresh['conversation'] !== $a['conversation'] && 'clarify' === $wpdb->get_var( $wpdb->prepare( "SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.source')) FROM {$wpdb->prefix}aicxa_messages WHERE id = %d", $b['id'] ) ), 'a new conversation starts without context (asks which topic)' );
$other = visitor();
$other['conversation'] = $a['conversation']; // Someone else's conversation ID.
list( $st, $m ) = call( 'message', $other + array( 'message' => 'Explain that in more detail' ) );
$bot = 200 === $st ? end( $m['messages'] ) : null;
check( 200 !== $st || ( $m['conversation'] !== $a['conversation'] && false === strpos( $bot['text'], 'Cloud VPS' ) && false === strpos( $bot['text'], 'Dedicated' ) ), 'another visitor cannot use a conversation ID to reach its context (status ' . $st . ')' );
check( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages WHERE conversation_id = %d", $conv->id ) ) === (int) $wpdb->get_var( $wpdb->prepare( "SELECT message_count FROM {$wpdb->prefix}aicxa_conversations WHERE id = %d", $conv->id ) ), 'nothing was added to the first visitor\'s conversation by the other visitor' );
$bad = array( 'visitor' => $a['visitor'], 'token' => str_repeat( 'c', 64 ), 'conversation' => $a['conversation'] );
list( $st, $m ) = call( 'message', $bad + array( 'message' => 'Tell me more' ) );
check( 200 !== $st || false === strpos( wp_json_encode( $m ), 'Cloud VPS' ), 'a wrong token cannot continue the conversation (status ' . $st . ')' );

echo "--- conversations from 1.0.0 (no stored context)\n";
$c = visitor();
$b = say( $c, 'What hardware do your dedicated servers have?' );
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}aicxa_messages SET metadata = JSON_REMOVE(metadata, '$.context') WHERE id = %d", $b['id'] ) );
$b = say( $c, 'Explain that in more detail' );
check( has( $b, 'Dedicated Servers' ), 'follow-up works from the visitor\'s previous question when no context was stored' );

echo "--- admin transcript\n";
wp_set_current_user( 1 );
$_GET = array( 'page' => 'aicxa-conversations', 'conversation' => (string) $conv->id );
ob_start();
$html = AICXA_Rich_Text::to_html( "Intro <b>x</b>\n\n## Title & more\n### Sub\n- one\n- two <script>alert(1)</script>\n\nLast" );
ob_end_clean();
check( false === strpos( $html, '<b>' ) && false === strpos( $html, '<script' ) && false !== strpos( $html, '&lt;script&gt;' ) && false !== strpos( $html, '<li>one</li>' ) && false !== strpos( $html, 'aicxa-rt-h2' ), 'admin transcript renders headings and lists, escapes everything else' );
wp_set_current_user( 0 );

echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
