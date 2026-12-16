<?php
// 1.3.0 copy of v11/retrieval.php: partial answers no longer push the contact form; requests for a person have source "human".
/**
 * 1.1 chat retrieval tests (local search, answers, fallback, settings, privacy of content).
 * Usage: php retrieval.php <site_dir>
 * Expects the scanner fixtures plus fixtures-hosting.php, indexed.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.21';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( $s, $values ) ); AICXA_Settings::flush_cache(); }
function ask( $q ) { return AICXA_Responder::reply( $q ); }
function has( $r, $s ) { return false !== strpos( $r['text'], $s ); }
function titles( $r ) { return wp_list_pluck( $r['links'], 'title' ); }
function page_id( $title ) { $p = get_page_by_title( $title, OBJECT, 'page' ); return $p ? $p->ID : 0; }
function rec_for( $title ) { return AICXA_Knowledge_Base::find_by_post( page_id( $title ) ); }
function index_all() { for ( $i = 0; $i < 80; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; } }
function retrievable_text() { global $wpdb; $k = AICXA_Database::table( 'knowledge' ); $c = AICXA_Database::table( 'knowledge_chunks' ); return implode( "\n", $wpdb->get_col( "SELECT CONCAT(COALESCE(NULLIF(k.manual_title,''),k.title), '\n', c.heading_path, '\n', c.content) FROM {$c} c JOIN {$k} k ON k.id = c.knowledge_id WHERE " . AICXA_Knowledge_Base::retrievable_where() ) ); }
/** Every content line of an answer must come from indexed content (nothing invented). */
function only_indexed( $r ) {
	$corpus = AICXA_Lexicon::normalize( retrievable_text() );
	$lines  = preg_split( '/\R/u', $r['text'] );
	array_shift( $lines ); // Connecting sentence written by the plugin.
	foreach ( $lines as $line ) {
		$line = trim( preg_replace( '/^(#{2,3}|-)\s+/u', '', trim( $line ) ) );
		if ( '' === $line || '…' === $line || 0 === strpos( $line, 'The team can help' ) ) {
			continue;
		}
		$line = rtrim( $line, '…' );
		if ( false === strpos( $corpus, AICXA_Lexicon::normalize( $line ) ) ) {
			echo "      not in indexed content: $line\n";
			return false;
		}
	}
	return true;
}
wp_set_current_user( 0 );
set( array( 'enabled' => true, 'contact_form_enabled' => true, 'kb_answers' => true, 'related_pages_search' => false, 'predefined_replies' => '', 'related_words' => '' ) );
AICXA_Lexicon::reset();

echo "--- the reported problem\n";
$r = ask( 'Can you explain the servers more in detail instead of showing the pages?' );
check( 'knowledge' === $r['source'], 'the exact question from the report is answered (was the fallback in 1.0.0): ' . $r['source'] );
check( has( $r, '## Dedicated Servers' ) && has( $r, 'Intel Xeon E-2388G' ) && has( $r, 'Management options' ) && has( $r, 'fully managed servers' ), 'the answer explains the servers in detail, section by section' );
check( mb_strlen( $r['text'] ) > 600 && substr_count( $r['text'], "\n- " ) >= 3, 'long, structured answer (headings, paragraphs, list): ' . mb_strlen( $r['text'] ) . ' chars' );
check( in_array( 'Dedicated Servers', titles( $r ), true ) && $r['sources'] && count( $r['links'] ) <= 3, 'source pages are listed as references, not as the whole answer' );
check( only_indexed( $r ), 'every line of the answer is text from indexed pages (nothing invented)' );
check( ! preg_match( '/knowledge_id|chunk|heading_path|\{|\}|›|SELECT|<[a-z]/i', $r['text'] ), 'no raw index or database data in the answer' );
check( ! $r['show_contact'], 'no contact prompt for a complete answer' );

echo "--- exact, related and long wording\n";
$r = ask( 'What hardware do your dedicated servers have?' );
check( 'knowledge' === $r['source'] && has( $r, 'Intel Xeon E-2388G' ) && has( $r, '64 GB ECC memory' ) && ! has( $r, '$24' ), 'exact question: the hardware list from the Dedicated Servers page, nothing about VPS' );
check( only_indexed( $r ), 'exact question: only indexed text' );
$r = ask( 'Is my site protected against attacks?' );
check( 'knowledge' === $r['source'] && has( $r, 'DDoS' ) && in_array( 'Server Security', titles( $r ), true ), 'related words: "protected against attacks" finds DDoS protection and the firewall' );
$r = ask( 'How much does a VPS cost?' );
check( has( $r, '$24 per month' ) && ! has( $r, '$149' ) && array( 'Cloud VPS Hosting' ) === titles( $r ), '"how much … cost" finds the VPS plan price ($24 per month), not other prices' );
$r = ask( 'What are your dedicated server prices?' );
check( has( $r, '$149 per month' ) && ! has( $r, '$24' ), 'word forms: "server prices" finds "Pricing … $149 per month"' );
$r = ask( 'Do you offer data backups for VPS?' );
check( has( $r, 'Automatic daily snapshots' ), 'related words: backups → snapshots' );
$r = ask( 'Hello there, I run a small furniture business and I am thinking about moving my online shop somewhere faster. I was wondering if you could tell me what you know about the migration you did for a furniture retailer and how it went?' );
check( 'knowledge' === $r['source'] && has( $r, '4.2 seconds to 1.1 seconds' ), 'long conversational question: filler words ignored, case study found' );
$r = ask( 'Where are your data centers?' );
check( has( $r, 'Omaha and Chicago' ) && array( 'Our Data Centers' ) === titles( $r ), 'multi-word phrase "data centers" matched as one term' );

echo "--- intents: detail, summary, comparison, example, advantages, technical, link\n";
$r = ask( 'Explain dedicated servers in detail' );
check( has( $r, 'Hardware specifications' ) && has( $r, 'Management options' ) && has( $r, 'Pricing' ) && has( $r, 'physical machine' ), 'more detail: several passages of the page, in page order' );
check( strpos( $r['text'], 'physical machine' ) < strpos( $r['text'], 'Hardware specifications' ) && strpos( $r['text'], 'Hardware specifications' ) < strpos( $r['text'], 'Pricing' ), 'passages of a page keep the page order' );
$r = ask( 'Summarize your cloud VPS' );
check( 0 === strpos( $r['text'], 'In short' ) && substr_count( $r['text'], "\n- " ) >= 2 && ! has( $r, '## ' ), 'summary: short bullet points' );
$r = ask( 'Compare dedicated servers and cloud VPS' );
check( has( $r, '## Dedicated Servers' ) && has( $r, '## Cloud VPS Hosting' ) && has( $r, 'each option' ), 'comparison: one section per option' );
check( array( 'Dedicated Servers', 'Cloud VPS Hosting' ) === titles( $r ), 'comparison: both pages as sources' );
$r = ask( 'What is the difference between dedicated servers and pizza?' );
check( has( $r, 'could not find anything about "pizza"' ) && has( $r, 'only one of these' ), 'comparison with something not on the website says so' );
$r = ask( 'Can you give me an example of a migration?' );
check( has( $r, 'example from our website' ) && has( $r, 'furniture retailer' ), 'example: the case study passage' );
$r = ask( 'Can you give me an example of firewall rules?' );
check( has( $r, 'could not find a specific example' ), 'no example on the website: says so before the relevant information' );
$r = ask( 'What are the advantages of cloud VPS?' );
check( has( $r, 'mentions these benefits' ) && has( $r, 'Scale CPU and memory' ), 'advantages: the benefits list' );
$r = ask( 'What are the advantages of dedicated servers?' );
check( has( $r, 'does not list advantages' ), 'advantages not listed on the website: not invented, says so' );
$r = ask( 'What are the technical specifications of the dedicated servers?' );
check( has( $r, 'technical details' ) && has( $r, 'NVMe' ) && ! has( $r, 'Pricing' ), 'technical: hardware passage only' );
$r = ask( 'Can you send me the link to the cloud VPS page?' );
check( false === strpos( $r['text'], "\n" ) && array( 'Cloud VPS Hosting' ) === titles( $r ), 'link request: a short sentence and the page link, no passage' );
$r = ask( 'Tell me about server security and your data centers' );
check( in_array( 'Server Security', titles( $r ), true ) && in_array( 'Our Data Centers', titles( $r ), true ), 'multi-page answer: passages and sources from two pages' );

echo "--- partial answers and the fallback\n";
$r = ask( 'Do you have GPU servers?' );
check( 'knowledge_partial' === $r['source'] && has( $r, 'could not find anything about "gpu"' ) && has( $r, 'servers' ) && ! $r['show_contact'], 'partial: explains that GPU is not mentioned, gives what exists; the follow-up form is not pushed (1.3: only on request)' );
$r = ask( 'What are the opening hours of your data centers?' );
check( 'knowledge_partial' === $r['source'] && has( $r, '"opening hours" mentioned for "data centers"' ) && has( $r, 'Omaha' ), 'partial: attribute not on the website (opening hours of the data centers)' );
foreach ( array( 'Do you sell pizza?', 'What is the price of pizza?', 'Tell me about quantum entanglement', 'xqzv blorp', 'Do you repair motorcycles in Dallas?' ) as $q ) {
	$r = ask( $q );
	check( 'fallback' === $r['source'] && AICXA_Settings::get( 'fallback_reply' ) === $r['text'] && $r['show_contact'] && ! $r['links'], 'unrelated question gets the fallback, not unrelated content: ' . $q );
}
$r = ask( 'Can you give me an example?' );
check( 'clarify' === $r['source'] && ! $r['show_contact'], 'follow-up without any earlier subject: asks which topic is meant' );

echo "--- existing behaviour kept\n";
$r = ask( 'Do you work weekends?' );
check( 'knowledge' === $r['source'] && has( $r, 'Yes, Saturday and Sunday' ) && has( $r, 'Do you work weekends?' ), 'Elementor FAQ answered with its question' );
set( array( 'predefined_replies' => "dedicated, servers | Call us for server advice." ) );
$r = ask( 'Tell me about dedicated servers' );
check( 'predefined' === $r['source'] && 'Call us for server advice.' === $r['text'], 'predefined replies are checked first' );
set( array( 'predefined_replies' => '' ) );
$r = ask( 'Can I speak to a human?' );
check( 'human' === $r['source'] && $r['show_contact'], 'requests for a person still offer the follow-up form (1.3 source "human")' );
set( array( 'kb_answers' => false ) );
$r = ask( 'What hardware do your dedicated servers have?' );
check( 'fallback' === $r['source'] && ! $r['links'], 'website answers switched off: fallback' );
set( array( 'related_pages_search' => true ) );
$r = ask( 'What hardware do your dedicated servers have?' );
check( 'fallback' === $r['source'] && in_array( 'Dedicated Servers', titles( $r ), true ) && count( $r['links'] ) <= 3, 'answers off, related pages on: fallback with page links (1.0 behaviour)' );
set( array( 'kb_answers' => true ) );
$r = ask( 'Is my site protected against attacks?' );
check( count( $r['links'] ) <= 3 && count( array_unique( wp_list_pluck( $r['links'], 'url' ) ) ) === count( $r['links'] ), 'related pages on: at most three distinct links' );
set( array( 'related_pages_search' => false ) );

echo "--- owner-defined related words\n";
$r = ask( 'Do you have baremetal machines?' );
check( 'knowledge' !== $r['source'], 'before: "baremetal" is unknown (' . $r['source'] . ')' );
set( array( 'related_words' => "baremetal, dedicated\nrack space, colocation, dedicated servers" ) );
$r = ask( 'Do you have baremetal machines?' );
check( 'knowledge' === $r['source'] && has( $r, 'physical machine' ), 'after adding "baremetal, dedicated" to Related words: answered from the Dedicated Servers page' );
$r = ask( 'Do you sell rack space?' );
check( 'knowledge' === $r['source'] && in_array( 'Dedicated Servers', titles( $r ), true ), 'an owner-defined phrase ("rack space") is matched as one term' );
set( array( 'related_words' => '' ) );
$r = ask( 'Do you have baremetal machines?' );
check( 'knowledge' !== $r['source'], 'removing the related words takes effect immediately' );

echo "--- only published, included, indexed content\n";
$sec = rec_for( 'Server Security' );
AICXA_Knowledge_Base::set_excluded( array( (int) $sec->id ), true );
$r = ask( 'Do you have DDoS protection and a firewall?' );
check( ! has( $r, 'DDoS mitigation' ) && ! in_array( 'Server Security', titles( $r ), true ), 'excluded page is never used in answers' );
AICXA_Knowledge_Base::set_excluded( array( (int) $sec->id ), false );
$r = ask( 'Do you have DDoS protection and a firewall?' );
check( has( $r, 'DDoS' ) && in_array( 'Server Security', titles( $r ), true ), 'included again: used again' );
$dc = page_id( 'Our Data Centers' );
wp_update_post( array( 'ID' => $dc, 'post_status' => 'draft' ) ); AICXA_Change_Detector::flush();
$r = ask( 'Where are your data centers?' );
check( ! has( $r, 'Omaha' ), 'page switched to draft: no longer used, immediately' );
wp_update_post( array( 'ID' => $dc, 'post_status' => 'private' ) ); AICXA_Change_Detector::flush();
$r = ask( 'Where are your data centers?' );
check( ! has( $r, 'Omaha' ), 'private page: not used' );
wp_update_post( array( 'ID' => $dc, 'post_status' => 'publish' ) ); AICXA_Change_Detector::flush();
index_all();
$r = ask( 'Where are your data centers?' );
check( has( $r, 'Omaha' ), 'published again and re-indexed: used again' );
$vps = page_id( 'Cloud VPS Hosting' );
$post = get_post( $vps );
wp_update_post( array( 'ID' => $vps, 'post_content' => $post->post_content . "\n<!-- wp:paragraph --><p>Windows licences are available.</p><!-- /wp:paragraph -->" ) );
AICXA_Change_Detector::flush();
$row = AICXA_Knowledge_Base::find_by_post( $vps );
check( in_array( $row->indexing_status, array( 'pending', 'stale' ), true ), 'edited page waits for re-indexing (status ' . $row->indexing_status . ')' );
$r = ask( 'How much does a VPS cost?' );
check( has( $r, '$24 per month' ), 'edited page stays searchable until re-indexed (1.0.0 hid it from the chat)' );
index_all();
$r = ask( 'Do you offer Windows licences on VPS?' );
check( has( $r, 'Windows licences are available' ), 're-indexed: the new text is used' );
$res = AICXA_Knowledge_Base::save_override( (int) AICXA_Knowledge_Base::find_by_post( $vps )->id, array( 'content' => "A cloud VPS is a virtual private server.\n\n## Plans\n\nPlans start at 2 vCPU and 4 GB memory for \$19 per month (owner edit)." ), 1 );
check( ! is_wp_error( $res ), 'Knowledge Base edit saved' );
$r = ask( 'How much does a VPS cost?' );
check( has( $r, '$19 per month (owner edit)' ) && ! has( $r, '$24' ), 'answers use the owner\'s Knowledge Base edits' );
AICXA_Knowledge_Base::restore_override( (int) AICXA_Knowledge_Base::find_by_post( $vps )->id, 'content' );
$r = ask( 'How much does a VPS cost?' );
check( has( $r, '$24 per month' ), 'restoring the original text restores the answer' );
$ht = AICXA_Knowledge_Base::find_by_post( page_id( 'Business Email Hosting' ) );
$r  = ask( 'Do you have a hidden wholesale item?' );
check( false === strpos( $r['text'], 'Hidden Wholesale' ), 'hidden products are never used' );
$r = ask( 'What is the password page about?' );
check( false === stripos( $r['text'], 'secret' ), 'password-protected content is never used' );

$GLOBALS['id'] = 424242; unset( $GLOBALS['pages'] );
wp_update_post( array( 'ID' => page_id( 'Business Email Hosting' ), 'post_content' => get_post( page_id( 'Business Email Hosting' ) )->post_content . ' ' ) ); AICXA_Change_Detector::flush();
AICXA_Knowledge_Base::queue_manual( array( (int) AICXA_Knowledge_Base::find_by_post( page_id( 'Business Email Hosting' ) )->id ) );
index_all();
check( 424242 === $GLOBALS['id'] && ! isset( $GLOBALS['pages'] ), 'indexing restores WordPress post globals exactly (1.0.0 left $id set, which could affect code running later in the same request)' );

echo "--- formatting safety\n";
$id = wp_insert_post( array( 'post_title' => 'Markup Test', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => "<!-- wp:paragraph --><p>Zebrafinch care: &lt;img src=x onerror=alert(1)&gt; and &lt;script&gt;alert(2)&lt;/script&gt; text.</p><!-- /wp:paragraph -->\n<!-- wp:paragraph --><p>## Zebrafinch fake heading in text</p><!-- /wp:paragraph -->" ) );
AICXA_Change_Detector::flush();
index_all();
$r = ask( 'Tell me about zebrafinch care' );
check( 'knowledge' === $r['source'] && ! preg_match( '/<img|<script/i', $r['text'] ), 'HTML in page text never reaches the reply as markup: ' . str_replace( "\n", ' / ', mb_substr( $r['text'], 0, 160 ) ) );
check( false === strpos( $r['text'], "\n## Zebrafinch fake" ), 'text from a page cannot create headings in the reply' );
wp_delete_post( $id, true ); AICXA_Change_Detector::flush();

echo "--- speed\n";
$t = microtime( true );
foreach ( array( 'Can you explain the servers more in detail instead of showing the pages?', 'Is my site protected against attacks?', 'Compare dedicated servers and cloud VPS', 'Do you sell pizza?' ) as $q ) { ask( $q ); }
$ms = ( microtime( true ) - $t ) * 1000 / 4;
check( $ms < 400, sprintf( 'average reply time %.0f ms on this site', $ms ) );

echo "\nRESULT: $p passed, $f failed\n";
exit( $f ? 1 : 0 );
