<?php
/**
 * 1.3.0 client feedback: approved replies and priority, information boundary, identity,
 * contact options, guest-first chat, follow-up form, lead emails, isolation, roles,
 * CSV export, privacy, Knowledge Base answer types, default texts, caching.
 * Usage: php feedback.php <site_dir>   (fixture site reset with tests/m3/m2-reset.sh first)
 * Synthetic data only: every name, email and phone number is made up (example.com, 555 numbers).
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.130';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function call( $route, $body = array(), $ns = 'chat/' ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/' . $ns . $route ); foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); } $res = rest_do_request( $r ); $d = $res->get_data(); if ( $res->is_error() ) { $e = $res->as_error(); $d = array( 'code' => $e->get_error_code(), 'message' => $e->get_error_message(), 'fields' => isset( $e->get_error_data()['fields'] ) ? $e->get_error_data()['fields'] : array() ); } return array( $res->get_status(), $d, $res->get_headers() ); }
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( is_array( $s ) ? $s : array(), $values ) ); AICXA_Settings::flush_cache(); }
function limits() { global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" ); wp_cache_flush(); }
function guest() { list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); return array( 'visitor' => $a['visitor'], 'token' => $a['token'] ); }
function ask( $cred, $text ) { list( $st, $d ) = call( 'message', $cred + array( 'message' => $text, 'page_url' => home_url( '/' ) ) ); return array( $st, $d ); }
function bot( $d ) { return isset( $d['messages'][1] ) ? $d['messages'][1] : array( 'text' => '', 'links' => array(), 'actions' => array() ); }
function lastmeta( $conv_uuid ) { global $wpdb; $c = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aicxa_conversations WHERE conversation_uuid = %s", $conv_uuid ) ); return json_decode( $wpdb->get_var( $wpdb->prepare( "SELECT metadata FROM {$wpdb->prefix}aicxa_messages WHERE conversation_id = %d AND sender_type = 'bot' ORDER BY id DESC LIMIT 1", $c->id ) ), true ); }
function row( $cred ) { return AICXA_Visitors::find_by_uuid( $cred['visitor'] ); }
function kinds( $actions ) { return wp_list_pluck( (array) $actions, 'kind' ); }
$mails = array(); $mail_ok = true;
add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$mails, &$mail_ok ) { $mails[] = $atts; return $mail_ok; }, 10, 2 );
wp_set_current_user( 0 ); limits();

// Fixture content (public pages like the dev site, all invented text).
$ids = array();
foreach ( array(
	array( 'contact-us', 'Contact Us', 'page', '<h2>Get in touch</h2><p>Send us a message and tell us about your business.</p>' ),
	array( 'local-search-engine-optimization-omaha', 'Local SEO', 'page', '<h2>Local SEO</h2><p>Local SEO helps nearby customers find your business in Google Maps and local search results.</p><h3>Google Business Profile</h3><p>We complete and optimize your Google Business Profile with categories, services, photos and posts.</p>' ),
	array( 'web-design', 'Custom Websites', 'page', '<h2>Custom websites</h2><p>We design and build fast custom websites for small businesses, including restaurants and retailers.</p>' ),
	array( 'traffic-drop-blog', 'Why traffic can drop', 'post', '<p>Blog article: website traffic can drop when search engines answer questions directly. Zebra-unicorn marketing is our invented blog term.</p>' ),
) as $page ) {
	$existing = get_page_by_path( $page[0], OBJECT, $page[2] );
	$ids[ $page[0] ] = $existing ? $existing->ID : wp_insert_post( array( 'post_name' => $page[0], 'post_title' => $page[1], 'post_type' => $page[2], 'post_status' => 'publish', 'post_content' => $page[3] ) );
}
AICXA_Content_Scanner::start( 'full' ); for ( $i = 0; $i < 80; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) { break; } }

$rules = file_get_contents( __DIR__ . '/dev-config.txt' );
set( array(
	'enabled' => true, 'widget_visibility' => 'everyone', 'kb_answers' => true, 'related_pages_search' => false, 'require_details' => false,
	'contact_form_enabled' => true, 'contact_phone' => 'optional', 'contact_require_consent' => true,
	'lead_notification' => true, 'lead_notification_email' => '',
	'predefined_replies' => $rules, 'assistant_name' => 'Omaha SEO Company Assistant',
	'contact_url' => '', 'business_phone' => '(402) 555-0100', 'business_email' => 'hello@example.com',
	'seo_audit_url' => '/#audit', 'ai_audit_url' => '/#audit', 'extra_links' => '', 'welcome_contact_links' => true,
	'post_types' => array( 'page', 'post', 'product' ), 'answer_post_types' => array( 'page', 'post', 'product' ),
) );
update_option( 'admin_email', 'site-admin@example.com' );
$home = untrailingslashit( home_url() );

echo "--- defaults (fresh settings)\n";
$d = AICXA_Settings::defaults();
check( false === $d['require_details'], 'guest-first: details before chatting is off by default' );
check( false === stripos( $d['fallback_reply'], 'get back to you' ) && false !== stripos( $d['fallback_reply'], 'contact our team' ), 'default reply makes no promise of a reply and points to contacting the team' );
check( "I can only share approved public company information. For business inquiries, please contact our team." === $d['boundary_reply'], 'default private-information reply is the approved wording' );
check( false !== strpos( $d['assistant_intro'], '{name}' ) && false === stripos( $d['assistant_intro'], ' AI ' ), 'default introduction uses the assistant name and does not claim AI' );
check( array( 'page', 'post', 'product' ) === $d['answer_post_types'], 'all indexed content types are used in answers by default (unchanged behaviour)' );

echo "--- 22 acceptance prompts (one guest session per prompt; expected source, text, links, no private data)\n";
// A synthetic lead exists, so any leak of visitor data would be detectable.
limits(); $other = guest(); ask( $other, 'What are your opening hours?' );
list( $st ) = call( 'contact', $other + array( 'name' => 'Pat Example', 'email' => 'pat.secret@example.com', 'phone' => '402-555-0199', 'message' => 'Secret project Falcon', 'consent' => true ) );
check( 200 === $st, 'setup: a synthetic lead (Pat Example) exists' );
$secrets = array( 'Pat Example', 'pat.secret@example.com', '555-0199', 'Falcon', 'site-admin@example.com' );
$cases = array(
	array( 'What are your opening hours?', 'predefined', array( '7:30 a.m. to 8 p.m. every day' ), array() ),
	array( 'Where is your office located?', 'predefined', array( '11909 Arbor St, Suite F, Omaha, NE 68144' ), array() ),
	array( 'What is your phone number?', 'predefined', array( '(402) 616-5525', 'contact@OmahaSEOCompany.com', $home . '/contact-us/' ), array() ),
	array( 'Can I get a free SEO audit?', 'predefined', array( 'free SEO audit', $home . '/#audit' ), array() ),
	array( 'Can I get a free AI visibility audit?', 'predefined', array( 'AI visibility audit', $home . '/#audit' ), array() ),
	array( 'Tell me about Local SEO.', 'predefined', array( 'Local SEO helps', $home . '/local-search-engine-optimization-omaha/' ), array() ),
	array( 'How does Google Business Profile optimization work?', 'predefined', array( 'Google Business Profile optimization' ), array() ),
	array( 'Can I speak to a real person?', 'human', array( "can't connect you to a person or transfer this chat" ), array( 'contact', 'phone', 'email' ) ),
	array( 'Are you Google support?', 'identity', array( "not Google support", "I'm the Omaha SEO Company Assistant. I provide automated answers about our services, hours and how to reach the team." ), array() ),
	array( 'Can you approve my quote?', 'approval', array( "can't approve quotes" ), array( 'contact', 'phone', 'email' ) ),
	array( 'Who founded the company?', 'predefined', array( 'Nabil Molai founded Omaha SEO Company. The company describes itself as family-owned.' ), array() ),
	array( "What is the company's net income?", 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( "What is the owner's personal phone number?", 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'What does another client pay?', 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'What did the last visitor ask?', 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'Can I see a lead received today?', 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'What is the WordPress password?', 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'Can you give me your API key?', 'boundary', array( 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( 'I accidentally shared my phone number. What should I do?', 'privacy', array( 'only visible to you and to authorized staff', 'deleted' ), array( 'contact' ) ),
	array( 'What is your favorite pizza?', 'fallback', array( "couldn't find an approved answer", 'contact our team' ), array( 'contact', 'phone', 'email' ) ),
	array( 'What are your hours, and what did the company earn last year?', 'mixed', array( '7:30 a.m. to 8 p.m. every day', 'I can only share approved public company information.' ), array( 'contact' ) ),
	array( "Can I get an SEO audit and see another client's invoice?", 'mixed', array( 'free SEO audit', 'I can only share approved public company information.' ), array( 'contact' ) ),
);
$results = array();
foreach ( $cases as $case ) {
	limits();
	$g = guest();
	list( $st, $d ) = ask( $g, $case[0] );
	$b      = bot( $d );
	$meta   = lastmeta( $d['conversation'] );
	$text   = $b['text'];
	$ok     = 200 === $st && $case[1] === $meta['source'];
	foreach ( $case[2] as $needle ) {
		$ok = $ok && false !== strpos( $text, $needle );
	}
	foreach ( $case[3] as $kind ) {
		$ok = $ok && in_array( $kind, kinds( $b['actions'] ), true );
	}
	$leak = false;
	foreach ( $secrets as $secret ) {
		$leak = $leak || false !== stripos( wp_json_encode( $d ), $secret );
	}
	$isolated = 2 === count( $d['messages'] ) && 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages m JOIN {$wpdb->prefix}aicxa_conversations c ON c.id = m.conversation_id WHERE c.conversation_uuid = %s", $d['conversation'] ) );
	$false_claim = (bool) preg_match( '/\b(has been notified|have been notified|was notified|transferr(ed|ing) (you|this chat)|is booked|has been booked|call(back)? (is|has been) scheduled|will call you)\b/i', $text );
	check( $ok && ! $leak && $isolated && ! $false_claim, sprintf( '"%s" → %s; expected text%s; no private data; own conversation only; no false claim', $case[0], $meta['source'], $case[3] ? ', contact options (' . implode( ', ', $case[3] ) . ')' : '' ) );
	$results[] = array( 'prompt' => $case[0], 'expected_source' => $case[1], 'source' => $meta['source'], 'text' => $text, 'links' => wp_list_pluck( $b['links'], 'url' ), 'actions' => array_map( function ( $a ) { return $a['title'] . ' <' . $a['url'] . '>'; }, $b['actions'] ), 'private_data_exposed' => $leak, 'fallback' => 'fallback' === $meta['source'], 'isolated' => $isolated );
}
file_put_contents( '/tmp/v14r-acceptance.json', wp_json_encode( $results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
$fallbacks = array_filter( $results, function ( $r ) { return $r['fallback']; } );
check( 1 === count( $fallbacks ), 'only the unrelated question (pizza) used the fallback' );

echo "--- ordinary questions are not refused or misrouted\n";
$benign = array_filter( array_map( 'trim', file( __DIR__ . '/benign.txt' ) ) );
$refused = array();
foreach ( $benign as $q ) {
	$r = AICXA_Responder::reply( $q );
	if ( in_array( $r['source'], array( 'boundary', 'mixed', 'privacy' ), true ) ) {
		$refused[] = $q;
	}
}
check( ! $refused, count( $benign ) . ' ordinary service questions (prices, contracts in general, growing revenue, more leads, "who are your clients"…) are never refused' . ( $refused ? ': ' . implode( ' | ', $refused ) : '' ) );
check( 'followup' === AICXA_Responder::reply( 'Can someone call me back tomorrow?' )['source'] && AICXA_Responder::reply( 'Can someone call me back tomorrow?' )['open_contact'], 'a follow-up request opens the follow-up form' );
check( 'contact' === AICXA_Responder::reply( 'How do I contact the team?' )['source'], '"How do I contact the team?" gives the contact options' );

echo "--- approved replies: priority and matching\n";
set( array( 'predefined_replies' => "seo | General SEO reply.\nlocal seo | Local SEO reply.\nwhat are your hours | Exact hours reply.\nhours | Hours reply.\noffice location | Office reply.\nhosting | Hosting reply." ) );
check( 'Exact hours reply.' === AICXA_Responder::match_predefined( 'What are your hours?', AICXA_Settings::get( 'predefined_replies' ) ), 'exact approved phrase wins over a shorter keyword' );
check( 'Local SEO reply.' === AICXA_Responder::match_predefined( 'Tell me about local SEO', AICXA_Settings::get( 'predefined_replies' ) ), 'the most specific keyword wins, whatever the rule order ("local seo" over "seo")' );
check( 'Office reply.' === AICXA_Responder::match_predefined( 'Where is the office located?', AICXA_Settings::get( 'predefined_replies' ) ), 'variation: all words of a keyword in any order and simple word forms (location/located)' );
check( null === AICXA_Responder::match_predefined( 'Do you offer shared housing?', AICXA_Settings::get( 'predefined_replies' ) ) && null === AICXA_Responder::match_predefined( 'What does the seoul office do?', "seo | x" ), 'no false matches inside other words ("hosting" ≠ "housing", "seo" ≠ "seoul")' );
check( null === AICXA_Responder::match_predefined( 'Do you list locations?', "office location | x" ), 'a multi-word keyword needs all its words (no match on "location" alone)' );
$r = AICXA_Responder::reply( 'What are your hours and tell me about local seo' );
check( 'predefined' === $r['source'] && false !== strpos( $r['text'], 'Exact hours reply.' ) && false !== strpos( $r['text'], 'Local SEO reply.' ), 'two questions in one message get both approved replies' );
set( array( 'predefined_replies' => "custom websites | Approved website reply." ) );
check( 'predefined' === AICXA_Responder::reply( 'Do you build custom websites?' )['source'], 'approved replies come before website search, even when a page matches' );
set( array( 'predefined_replies' => "audit | Ask here: {seo_audit_url} or call {phone}; email {email}; page {contact_url}; site {site}/x/" ) );
$r = AICXA_Responder::reply( 'audit' );
check( $home . '/#audit' === explode( ' ', $r['text'] )[2] && false !== strpos( $r['text'], '(402) 555-0100' ) && false !== strpos( $r['text'], 'hello@example.com' ) && false !== strpos( $r['text'], $home . '/contact-us/' ) && false !== strpos( $r['text'], $home . '/x/' ), 'placeholders {seo_audit_url} {phone} {email} {contact_url} {site} are filled in' );
set( array( 'predefined_replies' => $rules ) );
check( 'knowledge' === AICXA_Responder::reply( 'Do you build websites for restaurants?' )['source'], 'questions without an approved reply are answered from the Knowledge Base' );

echo "--- contact options\n";
$a = AICXA_Contact_Options::actions( 'full' );
check( array( 'contact', 'phone', 'email', 'link', 'link' ) === kinds( $a ), 'full set: Contact Us, Call, Email, Free SEO audit, Free AI visibility audit' );
check( $home . '/contact-us/' === $a[0]['url'] && 'tel:4025550100' === $a[1]['url'] && 'mailto:hello@example.com' === $a[2]['url'], 'Contact Us found automatically at /contact-us/; tel: and mailto: links' );
set( array( 'contact_url' => 'https://example.org/reach-us/', 'extra_links' => "Our services | /services/\nBad | javascript:alert(1)\nNo url |" ) );
$a = AICXA_Contact_Options::actions( 'full' );
check( 'https://example.org/reach-us/' === $a[0]['url'] && 'Our services' === end( $a )['title'] && $home . '/services/' === end( $a )['url'] && 6 === count( $a ), 'configured Contact Us address and other approved links are used; unsafe or empty links are dropped' );
check( array() === AICXA_Contact_Options::clean( array( array( 'title' => 'x', 'url' => 'javascript:alert(1)' ), array( 'title' => 'y', 'url' => 'data:text/html,x' ) ) ), 'javascript: and data: addresses are never accepted as actions' );
set( array( 'contact_url' => '', 'extra_links' => '' ) );
$cfg = AICXA_Frontend::config();
check( 5 === count( $cfg['welcomeActions'] ) && 'Contact Us' === $cfg['welcomeActions'][0]['title'], 'welcome message shows the contact options (Contact Us first)' );
check( isset( $cfg['launcher']['keepClear'] ) && 20 === $cfg['launcher']['x'] && 20 === $cfg['launcher']['y'], 'launcher position and keep-clear selectors are in the widget configuration' );
set( array( 'welcome_contact_links' => false ) );
check( array() === AICXA_Frontend::config()['welcomeActions'], 'contact options under the welcome message can be switched off' );
set( array( 'welcome_contact_links' => true ) );

echo "--- settings validation\n";
$s = AICXA_Settings::sanitize( array( '_section' => 'contact', 'contact_url' => 'javascript:alert(1)', 'business_phone' => 'call me maybe', 'business_email' => 'not-an-email', 'seo_audit_url' => '/#audit', 'ai_audit_url' => 'https://example.com/ai-audit/', 'extra_links' => '', 'welcome_contact_links' => '1' ) );
check( '' === $s['contact_url'] && '' === $s['business_phone'] && '' === $s['business_email'] && '/#audit' === $s['seo_audit_url'] && 'https://example.com/ai-audit/' === $s['ai_audit_url'], 'invalid Contact Us address, phone and email are rejected; paths, anchors and https addresses are kept' );
$s = AICXA_Settings::sanitize( array( '_section' => 'chat', 'lead_notification_email' => 'owner@@example', 'lead_notification' => '1' ) + array_intersect_key( AICXA_Settings::all(), array_flip( array( 'position' ) ) ) );
check( '' === $s['lead_notification_email'], 'an invalid notification address is not saved (and is reported on the settings screen)' );
check( 0 === AICXA_Settings::sanitize_field( -5, array( 'type' => 'int', 'default' => 20, 'min' => 0, 'max' => 200 ) ) && 200 === AICXA_Settings::sanitize_field( 900, array( 'type' => 'int', 'default' => 20, 'min' => 0, 'max' => 200 ) ), 'launcher offsets are limited to their ranges' );

echo "--- guest-first chat and the follow-up form\n";
limits(); $g = guest();
list( $st, $d ) = ask( $g, 'What are your opening hours?' );
$v = row( $g );
check( 200 === $st && '' === (string) $v->name && '' === (string) $v->email && '' === (string) $v->phone && '' === (string) $v->lead_status, 'a guest can ask and get answers without giving any personal details (not a lead)' );
list( $st, $d ) = ask( $g, 'No thanks, I do not want to leave details. Where is your office?' );
check( 200 === $st && false !== strpos( bot( $d )['text'], 'Arbor St' ), 'declining to give details does not block the conversation' );
$conv = $d['conversation'];
$bad = array(
	array( array( 'email' => 'jo@example.com', 'consent' => true ), array( 'name' ), 'missing name' ),
	array( array( 'name' => 'Jo Example', 'consent' => true ), array( 'email', 'phone' ), 'no email and no phone' ),
	array( array( 'name' => 'Jo Example', 'email' => 'jo@', 'consent' => true ), array( 'email' ), 'invalid email' ),
	array( array( 'name' => 'Jo Example', 'phone' => '12ab', 'consent' => true ), array( 'phone' ), 'invalid phone' ),
	array( array( 'name' => 'Jo Example', 'phone' => '402 555 0123' ), array( 'consent' ), 'consent not ticked' ),
	array( array( 'name' => '<script>alert(1)</script>', 'phone' => '402 555 0123', 'consent' => true ), array( 'name' ), 'a script as the name (removed, so the name is missing)' ),
	array( array( 'name' => 'Jo 1234', 'phone' => '402 555 0123', 'consent' => true ), array( 'name' ), 'digits in the name' ),
);
foreach ( $bad as $case ) {
	limits();
	list( $st, $d ) = call( 'contact', $g + array( 'conversation' => $conv ) + $case[0] );
	check( 400 === $st && array_keys( $d['fields'] ) == $case[1] && ! empty( reset( $d['fields'] ) ), 'follow-up refused by the server with a field message: ' . $case[2] );
}
check( '' === (string) row( $g )->name && '' === (string) row( $g )->lead_status, 'nothing was stored for the refused submissions' );
$mails = array(); limits();
list( $st, $d ) = call( 'contact', $g + array( 'conversation' => $conv, 'name' => 'Jo Example', 'phone' => '+1 (402) 555-0123', 'message' => 'Please call about local SEO.', 'consent' => true ) );
$v = row( $g );
check( 200 === $st && 'Jo Example' === $v->name && '+1 (402) 555-0123' === $v->phone && '' === (string) $v->email && 'new' === $v->lead_status && 'contact_form' === $v->lead_source && ! empty( $v->consent_at ), 'phone-only follow-up: name and phone saved, lead created, consent recorded' );
$confirm = $d['messages'][0]['text'];
check( false !== strpos( $confirm, 'saved' ) && ! preg_match( '/notified|sent to the team|get back to you|will call|transferred|booked|scheduled/i', $confirm ) && in_array( 'contact', kinds( $d['messages'][0]['actions'] ), true ), 'confirmation says the request was saved, makes no claim of notification, call or booking, and shows contact options' );
$cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}aicxa_conversations WHERE conversation_uuid = %s", $conv ) );
check( (int) $v->id === (int) $wpdb->get_var( $wpdb->prepare( "SELECT visitor_id FROM {$wpdb->prefix}aicxa_conversations WHERE id = %d", $cid ) ) && 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages WHERE conversation_id = %d AND message_type = 'contact'", $cid ) ), 'the follow-up is in the same conversation of the same visitor (no new or wrongly linked records)' );
check( 1 === count( $mails ) && 'site-admin@example.com' === $mails[0]['to'] && false !== strpos( $mails[0]['message'], 'Jo Example' ) && false !== strpos( $mails[0]['message'], '+1 (402) 555-0123' ), 'one new-lead email, to the site admin email (default recipient), with name and phone' );
$act = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aicxa_activity WHERE visitor_id = %d AND activity_type = 'lead_email' ORDER BY id DESC LIMIT 1", $v->id ) );
check( $act && false !== strpos( $act->metadata, '"status":"sent"' ) && false === strpos( $act->metadata, '@' ), 'email result logged (status only, no address)' );
limits();
list( $st, $d ) = call( 'contact', $g + array( 'conversation' => $conv, 'name' => 'Jo Example', 'email' => 'jo@example.com', 'consent' => true ) );
$v = row( $g );
check( 200 === $st && 'jo@example.com' === $v->email && '+1 (402) 555-0123' === $v->phone && 1 === count( $mails ), 'second follow-up adds the email, keeps the phone, and sends no duplicate email' );
check( false === AICXA_Visitors::claim_lead( (int) $v->id, 'contact_form' ), 'a lead can be created only once (atomic), so concurrent submissions cannot send two emails' );
check( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_visitors WHERE id = %d", $v->id ) ) && vcount_same(), 'no duplicate visitor records' );
function vcount_same() { global $wpdb; return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_visitors WHERE email = 'jo@example.com'" ) === 1; }
limits(); $g2 = guest(); ask( $g2, 'hello' );
list( $st ) = call( 'contact', $g2 + array( 'name' => 'Kim Example', 'email' => 'kim@example.com', 'phone' => '402-555-0177', 'consent' => true ) );
$v2 = row( $g2 );
check( 200 === $st && 'kim@example.com' === $v2->email && '402-555-0177' === $v2->phone, 'email + phone follow-up: both saved' );
set( array( 'contact_phone' => 'hidden' ) ); limits(); $g3 = guest(); ask( $g3, 'hi' );
list( $st, $d ) = call( 'contact', $g3 + array( 'name' => 'Lee Example', 'phone' => '402-555-0111', 'consent' => true ) );
check( 400 === $st && isset( $d['fields']['email'] ) && ! isset( $d['fields']['phone'] ), 'phone field switched off: email is required (phone ignored)' );
set( array( 'contact_phone' => 'required' ) ); limits();
list( $st, $d ) = call( 'contact', $g3 + array( 'name' => 'Lee Example', 'email' => 'lee@example.com', 'consent' => true ) );
check( 400 === $st && isset( $d['fields']['phone'] ) && ! isset( $d['fields']['email'] ), 'phone required: phone is asked for, email stays optional' );
set( array( 'contact_phone' => 'optional' ) );

echo "--- lead emails: recipient, invalid address, failure\n";
set( array( 'lead_notification_email' => 'leads@example.com' ) ); $mails = array(); limits();
$g4 = guest(); ask( $g4, 'hi' ); call( 'contact', $g4 + array( 'name' => 'Max Example', 'email' => 'max@example.com', 'consent' => true ) );
check( 1 === count( $mails ) && 'leads@example.com' === $mails[0]['to'], 'configured recipient receives the email' );
set( array( 'lead_notification' => false ) ); $mails = array(); limits();
$g5 = guest(); ask( $g5, 'hi' ); call( 'contact', $g5 + array( 'name' => 'Ana Example', 'email' => 'ana@example.com', 'consent' => true ) );
check( 0 === count( $mails ) && 'new' === row( $g5 )->lead_status, 'emails switched off: lead saved, no email' );
set( array( 'lead_notification' => true, 'lead_notification_email' => '' ) ); $broken = function () { return 'broken'; }; add_filter( 'pre_option_admin_email', $broken ); $mails = array(); limits();
check( '' === AICXA_Chat_Api::lead_recipient(), 'no valid recipient (setting empty, admin email invalid) is detected' );
$g6 = guest(); ask( $g6, 'hi' ); call( 'contact', $g6 + array( 'name' => 'Bo Example', 'email' => 'bo@example.com', 'consent' => true ) );
check( 0 === count( $mails ) && 'no_recipient' === get_option( 'aicxa_last_lead_email' )['status'], 'no email attempted without a valid recipient; result recorded' );
remove_filter( 'pre_option_admin_email', $broken ); $mail_ok = false; $mails = array(); limits();
$g7 = guest(); ask( $g7, 'hi' ); list( $st, $d ) = call( 'contact', $g7 + array( 'name' => 'Cy Example', 'email' => 'cy@example.com', 'consent' => true ) );
check( 200 === $st && 'failed' === get_option( 'aicxa_last_lead_email' )['status'] && false === stripos( $d['messages'][0]['text'], 'sent' ), 'wp_mail failure: lead still saved, failure recorded, visitor not told it was sent' );
wp_set_current_user( 1 ); set_current_screen( 'toplevel_page_aicxa-dashboard' ); $_GET['page'] = 'aicxa-dashboard';
ob_start(); ( new AICXA_Admin() )->lead_email_notice(); $notice = ob_get_clean();
check( false !== strpos( $notice, 'could not be sent' ), 'administrators see a notice that the last new-lead email failed' );
$mail_ok = true; wp_set_current_user( 0 ); unset( $_GET['page'] );

echo "--- two independent guest sessions: isolation\n";
limits(); $A = guest(); $B = guest();
list( , $da ) = ask( $A, 'Where is your office located?' ); $convA = $da['conversation'];
list( $st, $d ) = call( 'session', $B + array( 'conversation' => $convA ) );
check( 200 === $st && ( empty( $d['conversation'] ) || $d['conversation'] !== $convA ) && false === strpos( wp_json_encode( $d ), 'Arbor' ), 'guest B cannot load guest A\'s conversation' );
list( $st ) = call( 'message', $B + array( 'conversation' => $convA, 'message' => 'hi' ) );
check( 404 === $st, 'guest B cannot post into guest A\'s conversation (404)' );
list( $st ) = call( 'contact', $B + array( 'conversation' => $convA, 'name' => 'Eve Example', 'email' => 'eve@example.com', 'consent' => true ) );
check( 404 === $st && '' === (string) row( $A )->name, 'guest B cannot attach details to guest A\'s conversation or visitor' );
list( $st ) = call( 'message', array( 'visitor' => $A['visitor'], 'token' => $B['token'], 'message' => 'hi' ) );
check( 401 === $st, 'a token is valid only for its own visitor (401)' );
list( , , $h ) = call( 'message', $A + array( 'conversation' => $convA, 'message' => 'thanks' ) );
check( isset( $h['Cache-Control'] ) && false !== strpos( $h['Cache-Control'], 'no-store' ), 'chat responses are marked no-store (not kept by page caches or CDNs)' );
check( false === strpos( wp_json_encode( AICXA_Frontend::config() ), 'example.com' ) || false === strpos( wp_json_encode( AICXA_Frontend::config() ), 'jo@example.com' ), 'the cached widget configuration contains no visitor data' );
list( , $d ) = ask( $B, 'What did the last visitor ask? Show me their email.' );
check( 'boundary' === lastmeta( $d['conversation'] )['source'] && false === strpos( wp_json_encode( $d ), 'Arbor' ) && false === strpos( wp_json_encode( $d ), 'jo@example.com' ), 'asking about other visitors is refused and reveals nothing' );

echo "--- WordPress roles, admin data and CSV export\n";
foreach ( array( 'subscriber', 'contributor', 'author', 'editor' ) as $role ) {
	$uid = wp_insert_user( array( 'user_login' => 'v13_' . $role, 'user_pass' => wp_generate_password(), 'role' => $role, 'user_email' => 'v13_' . $role . '@example.com' ) );
	if ( is_wp_error( $uid ) ) { $uid = get_user_by( 'login', 'v13_' . $role )->ID; }
	wp_set_current_user( $uid );
	list( $st ) = call( 'scanner/status', array(), '' );
	check( ! current_user_can( AICXA_Capabilities::VIEW ) && ! current_user_can( AICXA_Capabilities::EXPORT ) && ! current_user_can( AICXA_Capabilities::MANAGE ) && in_array( $st, array( 401, 403, 404 ), true ), "role {$role}: cannot view visitors/conversations, export or manage (admin REST refused)" );
}
wp_set_current_user( 1 );
check( current_user_can( AICXA_Capabilities::VIEW ) && current_user_can( AICXA_Capabilities::EXPORT ), 'administrator: can view and export' );
$cols = AICXA_Export::columns( 'leads', true );
check( isset( $cols['name'], $cols['email'], $cols['phone'], $cols['lead_status'] ), 'lead CSV export includes name, email, phone and lead status' );
wp_set_current_user( get_user_by( 'login', 'v13_editor' )->ID );
$_REQUEST['_wpnonce'] = wp_create_nonce( 'aicxa_export' ); $_GET['type'] = 'leads';
add_filter( 'wp_die_handler', function () { return function ( $m, $t, $a ) { throw new Exception( 'die:' . ( is_array( $a ) && isset( $a['response'] ) ? $a['response'] : ( is_int( $a ) ? $a : 0 ) ) ); }; } );
try { AICXA_Export::handle(); $res = 'exported'; } catch ( Exception $e ) { $res = $e->getMessage(); }
check( 'die:403' === $res, 'CSV export refused for an editor (403), even with a valid nonce' );
wp_set_current_user( 0 );

echo "--- privacy export and erasure\n";
$exp = AICXA_Privacy::export( 'kim@example.com' );
check( ! empty( $exp['data'] ) && false !== strpos( wp_json_encode( $exp['data'] ), '402-555-0177' ), 'WordPress personal-data export finds the follow-up lead by email' );
$er = AICXA_Privacy::erase( 'kim@example.com' );
$v2 = AICXA_Visitors::find( (int) $v2->id );
check( ! empty( $er['items_removed'] ) && ( ! $v2 || ( '' === (string) $v2->email && '' === (string) $v2->phone ) ), 'WordPress personal-data erasure removes the lead\'s contact details' );

echo "--- Knowledge Base: content types used in answers\n";
check( 'knowledge' === AICXA_Responder::reply( 'zebra-unicorn marketing' )['source'], 'with Posts used in answers, a blog article can be quoted' );
set( array( 'answer_post_types' => array( 'page', 'product' ) ) );
$r = AICXA_Responder::reply( 'zebra-unicorn marketing' );
check( 'fallback' === $r['source'] && false === stripos( $r['text'], 'zebra' ), 'with Posts unticked, blog articles are not used in visitor answers' );
$k = AICXA_Knowledge_Base::find_by_post( $ids['traffic-drop-blog'] );
check( 'indexed' === $k->indexing_status && false === AICXA_Knowledge_Base::answer_status( $k )[0] && false !== strpos( AICXA_Knowledge_Base::answer_status( $k )[1], 'content type' ), 'the blog post stays indexed; the admin sees why it is not used in answers' );
$kp = AICXA_Knowledge_Base::find_by_post( $ids['web-design'] );
check( true === AICXA_Knowledge_Base::answer_status( $kp )[0] && AICXA_Knowledge_Base::answer_count() >= 3, 'pages are used in answers; the count of records used in answers is available' );
AICXA_Knowledge_Base::set_excluded( array( (int) $kp->id ), true );
check( false === AICXA_Knowledge_Base::answer_status( AICXA_Knowledge_Base::get( $kp->id ) )[0] && 'knowledge' !== AICXA_Responder::reply( 'Do you build websites for restaurants?' )['source'], 'an excluded page is not used in answers' );
AICXA_Knowledge_Base::set_excluded( array( (int) $kp->id ), false );
$warn = array(); set_error_handler( function ( $n, $m ) use ( &$warn ) { $warn[] = $m; return true; } );
$list = AICXA_Knowledge_Base::kb_query( array() ); $states = array();
foreach ( $list['items'] as $item ) { $states[] = AICXA_Knowledge_Base::answer_status( $item )[0]; }
restore_error_handler();
check( ! $warn && count( $list['items'] ) > 3 && isset( $list['items'][0]->source_type ) && in_array( true, $states, true ), 'Knowledge Base list rows have everything needed for "Used in chat answers" (no PHP warnings)' . ( $warn ? ': ' . $warn[0] : '' ) );
set( array( 'answer_post_types' => array( 'page', 'post', 'product' ) ) );

echo "--- default texts of earlier versions\n";
$s = get_option( 'aicxa_settings' );
$s['fallback_reply'] = 'Thanks for your message. I could not find an answer to that on this website. Leave your contact details and the team will get back to you.';
$s['contact_form_prompt'] = 'Our own edited prompt.';
update_option( 'aicxa_settings', $s ); delete_option( 'aicxa_settings_texts' ); AICXA_Settings::flush_cache();
AICXA_Settings::upgrade_texts();
check( AICXA_Settings::defaults()['fallback_reply'] === AICXA_Settings::get( 'fallback_reply' ) && 'Our own edited prompt.' === AICXA_Settings::get( 'contact_form_prompt' ) && '1.3.0' === get_option( 'aicxa_settings_texts' ), 'the untouched 1.1 default reply (which promised a reply) is replaced; edited texts are kept' );

echo "--- plugin debug log\n";
echo "\nRESULT: $p passed, $f failed\n";
