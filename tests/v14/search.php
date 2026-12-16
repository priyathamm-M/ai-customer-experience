<?php
/**
 * 1.4.0 local search index tests (Milestone 1).
 * Usage: php search.php <site_dir>
 * Expects the scanner fixtures plus fixtures-hosting.php, indexed (see /tmp/quick14.sh).
 * All content created here is synthetic (Zorblax/Quintar words, example phone numbers).
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.44';
require $argv[1] . '/wp-load.php';
global $wpdb; $f = 0; $p = 0;
$site = $argv[1];
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
function set( $values ) { $s = get_option( 'aicxa_settings' ); update_option( 'aicxa_settings', array_merge( $s, $values ) ); AICXA_Settings::flush_cache(); AICXA_Lexicon::reset(); AICXA_Pii::reset(); }
function index_all() { AICXA_Change_Detector::flush(); for ( $i = 0; $i < 80; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; } }
function T( $k ) { return AICXA_Database::table( $k ); }
function rows_for( $kid ) { global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d', $kid ) ); }
function kid( $post_id ) { $r = AICXA_Knowledge_Base::find_by_post( $post_id ); return $r ? (int) $r->id : 0; }
function search( $q, $engine = 'index' ) { AICXA_Search_Index::$force = $engine; $r = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q ) ); AICXA_Search_Index::$force = ''; return $r; }
/** The page is the top result of an answer or partial answer. */
function found( $q, $title, $engine = 'index' ) { $r = search( $q, $engine ); return $r['ranked'] && $r['ranked'][0]['title'] === $title && in_array( $r['status'], array( 'answer', 'partial' ), true ); }
function ask( $q, $engine = 'index' ) { AICXA_Search_Index::$force = $engine; $r = AICXA_Responder::reply( $q ); AICXA_Search_Index::$force = ''; return $r; }
function page( $title, $content, $status = 'publish', $extra = array() ) { $id = wp_insert_post( array_merge( array( 'post_type' => 'page', 'post_title' => $title, 'post_content' => $content, 'post_status' => $status ), $extra ) ); index_all(); return $id; }
function fallbacks( $reason ) { $all = get_option( AICXA_Search_Index::OPTION_FALLBACKS, array() ); return isset( $all[ $reason ] ) ? (int) $all[ $reason ]['count'] : 0; }
/** df from the index rows themselves (ground truth). */
function true_df() { global $wpdb; $df = array(); foreach ( $wpdb->get_col( 'SELECT tokens FROM ' . T( 'search_index' ) ) as $tokens ) { foreach ( AICXA_Tokenizer::decode( $tokens ) as $t => $u ) { $df[ $t ] = ( isset( $df[ $t ] ) ? $df[ $t ] : 0 ) + 1; } } ksort( $df ); return $df; }
function stored_df() { global $wpdb; $df = array(); foreach ( $wpdb->get_results( 'SELECT term, df FROM ' . T( 'search_terms' ) . ' WHERE df > 0' ) as $r ) { $df[ $r->term ] = (int) $r->df; } ksort( $df ); return $df; }
function df_diff() { $a = true_df(); $b = stored_df(); $n = 0; foreach ( $a + $b as $t => $u ) { if ( ( isset( $a[ $t ] ) ? $a[ $t ] : 0 ) !== ( isset( $b[ $t ] ) ? $b[ $t ] : 0 ) ) $n++; } return $n; }
function totals_ok() { global $wpdb; $st = AICXA_Search_Index::stats(); $row = $wpdb->get_row( 'SELECT COUNT(*) n, COALESCE(SUM(token_count),0) len FROM ' . T( 'search_index' ) ); return (int) $row->n === $st['n'] && (int) $row->len === $st['len']; }

wp_set_current_user( 0 );
set( array( 'enabled' => true, 'contact_form_enabled' => true, 'kb_answers' => true, 'related_pages_search' => false, 'predefined_replies' => '', 'related_words' => '', 'search_engine' => 'auto', 'pii_allowlist' => '' ) );

echo "--- schema and build\n";
check( '1.4.0' === get_option( 'aicxa_db_version' ) && AICXA_Search_Index::tables_installed(), 'schema 1.4.0 installed' );
foreach ( array( 'search_index', 'search_terms' ) as $t ) { check( T( $t ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', T( $t ) ) ), "table {$t} exists" ); }
$cols = $wpdb->get_col( 'SHOW COLUMNS FROM ' . T( 'search_index' ) );
check( ! array_diff( array( 'chunk_id', 'knowledge_id', 'post_type', 'heading_key', 'tokens', 'token_count', 'pii_flag', 'pii_reason', 'index_version', 'chunk_hash', 'updated_at' ), $cols ), 'search_index has the designed columns' );
$ft = 'yes' === get_option( AICXA_Database::OPTION_SEARCH_FULLTEXT );
check( ! $ft || $wpdb->get_var( 'SHOW INDEX FROM ' . T( 'search_index' ) . " WHERE Key_name = 'ft_tokens'" ), 'FULLTEXT ft_tokens present when reported (' . ( $ft ? 'yes' : 'no' ) . ')' );
check( $wpdb->get_var( 'SHOW INDEX FROM ' . T( 'knowledge_chunks' ) . " WHERE Index_type = 'FULLTEXT'" ), 'the 1.3.0 FULLTEXT index on passages is kept (fallback)' );
$b = AICXA_Search_Index::build_state();
check( 'complete' === $b['status'] && 1 === (int) $b['version'] && AICXA_Search_Index::ready(), 'index build complete, version 1, ready' );
$eligible = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . T( 'knowledge_chunks' ) . ' c JOIN ' . T( 'knowledge' ) . " k ON k.id = c.knowledge_id WHERE k.is_excluded = 0 AND k.source_status = 'publish' AND k.last_indexed IS NOT NULL" );
check( $eligible > 0 && $eligible === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . T( 'search_index' ) ), "every eligible passage is indexed ({$eligible})" );
check( 0 === df_diff() && totals_ok(), 'df and totals match the index rows after the build' );

echo "--- tokenizer\n";
$d = AICXA_Tokenizer::document( 'Zorblax pricing', 'Plans', 'The zorblax plan costs money. Zorblax!' );
$z = AICXA_Tokenizer::term( AICXA_Lexicon::key( 'zorblax' ) );
check( isset( $d['tf'][ $z ] ) && $d['tf'][ $z ] === 3 + 2, 'title words count three times, body words once (zorblax tf ' . ( isset( $d['tf'][ $z ] ) ? $d['tf'][ $z ] : 0 ) . ')' );
$enc = AICXA_Tokenizer::encode( $d['tf'] );
check( AICXA_Tokenizer::decode( $enc ) == $d['tf'] && ' ' === $enc[0] && ' ' === substr( $enc, -1 ), 'encode/decode round trip, tokens padded by spaces' );
check( AICXA_Tokenizer::tf( $enc, $z ) === $d['tf'][ $z ] && 0 === AICXA_Tokenizer::tf( $enc, 'zorbl' ), 'tf() counts whole tokens only (no prefix matches)' );
$many = AICXA_Tokenizer::document( 'x', '', str_repeat( 'quintar ', 200 ) );
check( max( $many['tf'] ) <= AICXA_Tokenizer::CAP, 'a repeated word is capped at ' . AICXA_Tokenizer::CAP . ' (keyword stuffing)' );
check( 'price_list' === AICXA_Tokenizer::term( 'price list' ) && '' === AICXA_Tokenizer::term( '%%' ) && '' === AICXA_Tokenizer::term( 'a"b' ) . AICXA_Tokenizer::term( 'a-b' ), 'terms contain only letters, digits and _ (phrases joined with _)' );
set( array( 'related_words' => 'rack space, colocation' ) ); AICXA_Tokenizer::reset();
$d = AICXA_Tokenizer::document( 'Hosting', '', 'We rent rack space by the unit.' );
check( (bool) preg_grep( '/_/', array_keys( $d['tf'] ) ), 'an owner phrase is also stored as one token' );
set( array( 'related_words' => '' ) ); AICXA_Tokenizer::reset();
check( 'हिन्दी' === AICXA_Tokenizer::term( 'हिन्दी' ) || '' !== AICXA_Tokenizer::term( AICXA_Lexicon::key( 'हिन्दी' ) ), 'non-Latin words are kept as terms' );

echo "--- personal information detection\n";
check( array( 'email' ) === AICXA_Pii::scan( 'Write to dana.private@gmail.com' ), 'private email flagged' );
check( array() === AICXA_Pii::scan( 'Write to hello@example.com or call 402-555-0142' ), 'example.com and 555-01xx numbers ignored' );
check( array( 'phone' ) === AICXA_Pii::scan( 'Call me on 402-319-7788' ) && array( 'phone' ) === AICXA_Pii::scan( 'Her mobile is (402) 319-7788.' ), 'phone number flagged (also at the end of a sentence)' );
check( array() === AICXA_Pii::scan( 'Version 2.4.1, price 1,234.56, call 1-800-CONTACT' ), 'version numbers and amounts not flagged' );
check( array() === AICXA_Pii::scan( 'Founded 1998-2004, order 12345678' ), 'year ranges and plain numbers not flagged' );
check( array( 'card' ) === AICXA_Pii::scan( 'Card 4111 1111 1111 1111' ) && array() === AICXA_Pii::scan( 'Ref 4111 1111 1111 1112' ), 'card numbers by Luhn checksum only' );
check( in_array( 'iban', AICXA_Pii::scan( 'IBAN GB82WEST12345698765432' ), true ) && ! in_array( 'iban', AICXA_Pii::scan( 'IBAN GB83WEST12345698765432' ), true ), 'IBAN by mod-97 only' );
check( array( 'secret' ) === AICXA_Pii::scan( 'password: hunter2xyz' ) && array( 'secret' ) === AICXA_Pii::scan( 'key sk_live_' . str_repeat( 'a1', 10 ) ), 'passwords and API keys flagged' );
set( array( 'business_email' => 'office@riverbend.test', 'pii_allowlist' => "@partners.test\n(402) 319-7788" ) );
check( array() === AICXA_Pii::scan( 'office@riverbend.test, anna@partners.test, 402-319-7788' ), 'business email, allowed domain and allowed phone not flagged' );
set( array( 'business_email' => '', 'pii_allowlist' => '' ) );

echo "--- sync and immediate invalidation\n";
$pid = page( 'Zorblax Services', '<p>We install glimmer panels for offices. Glimmer panels need a yearly check.</p>' );
$k = kid( $pid );
check( $k && rows_for( $k ) > 0 && found( 'Do you install glimmer panels?', 'Zorblax Services' ), 'new page: indexed and found' );
wp_update_post( array( 'ID' => $pid, 'post_content' => '<p>We install quintar boilers for offices. Quintar boilers need a yearly check.</p>' ) ); index_all();
$old = search( 'Do you install glimmer panels?' );
check( found( 'Do you install quintar boilers?', 'Zorblax Services' ) && 'answer' !== $old['status'], 'updated page: new words found, removed words no longer answer (' . $old['status'] . ')' );
check( 0 === df_diff() && totals_ok(), 'df and totals correct after the update' );
foreach ( array( 'draft' => array( 'post_status' => 'draft' ), 'private' => array( 'post_status' => 'private' ), 'password' => array( 'post_status' => 'publish', 'post_password' => 'pw' ) ) as $label => $change ) {
	wp_update_post( array_merge( array( 'ID' => $pid, 'post_password' => '' ), $change ) ); index_all();
	check( 0 === rows_for( $k ) && ( ! kid( $pid ) || 0 === rows_for( kid( $pid ) ) ) && ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), "{$label}: removed from the index at once" );
	wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish', 'post_password' => '' ) ); index_all(); $k = kid( $pid );
	check( rows_for( $k ) > 0 && found( 'Do you install quintar boilers?', 'Zorblax Services' ), "{$label} → published again: back in the index" );
}
AICXA_Knowledge_Base::set_excluded( array( $k ), true );
check( 0 === rows_for( $k ) && ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'excluded in the Knowledge Base: removed at once' );
AICXA_Knowledge_Base::set_excluded( array( $k ), false );
check( rows_for( $k ) > 0 && found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'included again: back at once' );
set( array( 'excluded_ids' => array( $pid ) ) ); index_all();
check( ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'excluded by page ID in the settings: not used' );
set( array( 'excluded_ids' => array() ) ); AICXA_Content_Scanner::start( 'full' ); index_all(); $k = kid( $pid );
check( found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'removed from the excluded IDs: used again' );
$types = AICXA_Settings::get( 'answer_post_types' );
set( array( 'answer_post_types' => array_values( array_diff( (array) $types, array( 'page' ) ) ) ) );
check( rows_for( $k ) > 0 && ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'pages switched off as an answer content type: not used (applied at query time)' );
set( array( 'answer_post_types' => $types ) );
check( found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'content type on again: used' );
$txt = 'Owner text: we fit vortane valves.';
AICXA_Knowledge_Base::replace_chunks( $k, array( array( 'chunk_index' => 0, 'heading_path' => 'Override', 'content' => $txt, 'char_count' => strlen( $txt ), 'chunk_hash' => md5( $txt ) ) ), 'manual' );
check( found( 'Do you fit vortane valves?', 'Zorblax Services' ) && ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'passages replaced (owner override path): index follows at once' );
AICXA_Knowledge_Base::rebuild_chunks( $k ); index_all();
wp_trash_post( $pid ); index_all();
check( 0 === rows_for( $k ) && ! found( 'Do you install quintar boilers?', 'Zorblax Services' ), 'trashed: removed at once' );
wp_untrash_post( $pid ); wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' ) ); index_all(); $k = kid( $pid );
check( $k && rows_for( $k ) > 0, 'restored from the trash: indexed again' );
wp_delete_post( $pid, true ); index_all();
check( 0 === rows_for( $k ) && 0 === df_diff() && totals_ok(), 'deleted: rows removed; df and totals still exact' );

echo "--- changes made without the plugin's hooks\n";
$pid = page( 'Hookless Page', '<p>Our merovian tiles are fired twice.</p>' ); $k = kid( $pid );
$chunk = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . T( 'knowledge_chunks' ) . ' WHERE knowledge_id = %d LIMIT 1', $k ) );
$wpdb->update( T( 'knowledge_chunks' ), array( 'content' => 'Our tessaline tiles are glazed by hand.', 'chunk_hash' => md5( 'direct edit' ) ), array( 'id' => $chunk->id ) );
$r = search( 'Are your merovian tiles fired twice?' );
check( ! in_array( 'Hookless Page', wp_list_pluck( array_slice( $r['ranked'], 0, 5 ), 'title' ), true ), 'passage edited directly in the database: its outdated index row is never used' );
check( AICXA_Search_Index::repair_batch() >= 1 && found( 'Are your tessaline tiles glazed by hand?', 'Hookless Page' ), 'daily repair re-syncs it: the new text is found' );
$wpdb->update( T( 'knowledge' ), array( 'is_excluded' => 1 ), array( 'id' => $k ) );
check( ! found( 'Are your tessaline tiles glazed by hand?', 'Hookless Page' ), 'record excluded directly in the database: not used at once (checked at query time)' );
AICXA_Search_Index::repair_batch();
check( 0 === rows_for( $k ) && 0 === df_diff(), 'daily repair removes its rows and corrects df' );
$wpdb->update( T( 'knowledge' ), array( 'is_excluded' => 0 ), array( 'id' => $k ) );
AICXA_Search_Index::repair_batch();
check( rows_for( $k ) > 0, 'included again directly: repair adds it back' );
remove_all_actions( 'aicxa_knowledge_chunks_saved' );
wp_update_post( array( 'ID' => $pid, 'post_content' => '<p>Our pelurine bricks are kiln dried.</p>' ) ); index_all();
check( ! found( 'Are your tessaline tiles glazed by hand?', 'Hookless Page' ), 'hook removed by another plugin: old text is not answered (hash check)' );
AICXA_Search_Index::repair_batch();
check( found( 'Are your pelurine bricks kiln dried?', 'Hookless Page' ) && 0 === df_diff() && totals_ok(), 'repair catches up; df and totals exact' );
AICXA_Search_Index::register();
wp_delete_post( $pid, true ); index_all(); AICXA_Search_Index::repair_batch();

echo "--- df under concurrent updates\n";
$ids = array(); for ( $i = 0; $i < 8; $i++ ) { $ids[] = kid( page( "Concurrency {$i}", "<p>Concurrency page {$i}: shared vortane words and unique word cq{$i}x.</p>" ) ); }
$script = '/tmp/aicxa-conc.php';
file_put_contents( $script, '<?php $_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require $argv[1]."/wp-load.php"; $ids=explode(",",$argv[2]); for($r=0;$r<15;$r++){ foreach($ids as $id){ AICXA_Search_Index::sync_knowledge((int)$id); } }' );
$procs = array();
foreach ( array( array_slice( $ids, 0, 4 ), array_slice( $ids, 4 ), $ids, array_reverse( $ids ) ) as $set ) { $procs[] = proc_open( array( PHP_BINARY, $script, $site, implode( ',', $set ) ), array(), $pipes ); }
foreach ( $procs as $pr ) { proc_close( $pr ); }
wp_cache_flush();
$diff = df_diff();
check( 0 === $diff, "4 processes re-syncing the same 8 records at once: df exact ({$diff} terms differ)" );
check( totals_ok(), 'passage totals exact after concurrent syncs' );
if ( $diff ) { AICXA_Search_Index::recount_batch( 100000 ); check( 0 === df_diff(), 'daily recount repairs df' ); }
foreach ( $ids as $kk ) { $r = AICXA_Knowledge_Base::get( $kk ); wp_delete_post( $r->post_id, true ); } index_all();

echo "--- ranking and evidence\n";
check( AICXA_Ranker::bm25( 3, 50, 50, 2.0 ) > AICXA_Ranker::bm25( 1, 50, 50, 2.0 ), 'BM25: more occurrences score higher' );
check( AICXA_Ranker::bm25( 2, 30, 60, 2.0 ) > AICXA_Ranker::bm25( 2, 200, 60, 2.0 ), 'BM25: shorter passages score higher for the same count' );
check( AICXA_Ranker::idf( 100, 2 ) > AICXA_Ranker::idf( 100, 60 ) && AICXA_Ranker::idf( 100, 100 ) >= 0, 'idf: rare words weigh more, never negative' );
$a = page( 'Ostrel Repair', '<p>Ostrel repair. We repair ostrel units. Ostrel repair takes one day.</p>' );
$b2 = page( 'Company News', '<p>In other news we mention ostrel once among many other words about our team, our office move, our holiday party and the weather.</p>' );
$r = search( 'Do you repair ostrel units?' );
check( 'Ostrel Repair' === $r['ranked'][0]['title'] && 'index' === $r['engine'], 'the passage about the subject ranks above a passing mention' );
check( $r['strength'] >= AICXA_Retriever::MIN_STRENGTH, 'evidence strength reported (' . round( $r['strength'], 2 ) . ')' );
$r = search( 'Do you sell ostrel insurance in Brazil?' );
check( 'answer' !== $r['status'], 'question with an unsupported part is not a full answer (' . $r['status'] . ')' );
$r = search( 'Can I book a quantum chess lesson?' );
check( 'none' === $r['status'], 'unrelated question: no website answer' );
wp_delete_post( $a, true ); wp_delete_post( $b2, true ); index_all();

echo "--- fallback to the 1.3.0 search\n";
delete_option( AICXA_Search_Index::OPTION_FALLBACKS );
$q = 'What hardware do your dedicated servers have?';
$r = ask( $q, '' );
check( 'knowledge' === $r['source'], 'baseline answer (index)' );
$state = AICXA_Search_Index::build_state();
update_option( AICXA_Search_Index::OPTION_BUILD, array_merge( $state, array( 'status' => 'building' ) ) );
$s = search( $q, '' );
check( 'legacy' === $s['engine'] && 'knowledge' === ask( $q, '' )['source'] && fallbacks( 'building' ) >= 1, 'while the index builds: 1.3.0 search answers, fallback recorded' );
update_option( AICXA_Search_Index::OPTION_BUILD, array_merge( $state, array( 'version' => 0 ) ) );
check( 'legacy' === search( $q, '' )['engine'] && fallbacks( 'version' ) >= 1, 'index of an older format: 1.3.0 search answers' );
update_option( AICXA_Search_Index::OPTION_BUILD, $state );
set( array( 'search_engine' => 'legacy' ) );
check( 'legacy' === search( $q, '' )['engine'] && 'knowledge' === ask( $q, '' )['source'] && fallbacks( 'switched_off' ) >= 1, 'emergency switch (Search engine: 1.3.0): 1.3.0 search answers' );
set( array( 'search_engine' => 'auto' ) );
check( 'index' === search( $q, '' )['engine'], 'switch back: index used again' );
$wpdb->query( 'RENAME TABLE ' . T( 'search_index' ) . ' TO ' . T( 'search_index' ) . '_moved' );
$s = search( $q, '' ); $r = ask( $q, '' );
$wpdb->query( 'RENAME TABLE ' . T( 'search_index' ) . '_moved TO ' . T( 'search_index' ) );
check( 'legacy' === $s['engine'] && 'knowledge' === $r['source'] && fallbacks( 'error' ) >= 1, 'search table missing: database error caught, 1.3.0 search answers' );
$throw = function ( $sql ) { if ( false !== strpos( $sql, 'aicxa_search_index' ) ) { throw new RuntimeException( 'simulated failure' ); } return $sql; };
add_filter( 'query', $throw );
$s = search( $q, '' ); $r = ask( $q, '' );
remove_filter( 'query', $throw );
check( 'legacy' === $s['engine'] && 'knowledge' === $r['source'], 'exception inside the index search: caught, 1.3.0 search answers' );
update_option( AICXA_Database::OPTION_SEARCH_FULLTEXT, 'no' );
$s = search( $q, '' );
update_option( AICXA_Database::OPTION_SEARCH_FULLTEXT, $ft ? 'yes' : 'no' );
check( 'index' === $s['engine'] && 'answer' === $s['status'], 'without FULLTEXT support: index answers through its LIKE path' );
check( ! preg_match( '/SELECT|aicxa_|simulated/i', $r['text'] ), 'no database or error text reaches the visitor' );

echo "--- personal information in content\n";
$pid = page( 'Team Contacts', '<p>Our office manager Dana handles bookings for the stravine workshop. Her private mobile is 402-319-7788.</p>' ); $k = kid( $pid );
$flag = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(pii_flag) FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d', $k ) );
check( 1 === $flag, 'passage with a private phone number flagged at index time' );
$ra = ask( 'Who handles bookings for the stravine workshop?' ); $rl = ask( 'Who handles bookings for the stravine workshop?', 'legacy' );
check( false === strpos( $ra['text'] . $rl['text'], '319-7788' ) && ! in_array( 'Team Contacts', wp_list_pluck( $ra['links'], 'title' ), true ), 'flagged passage never used (index and 1.3.0 search)' );
check( 1 === count( array_filter( AICXA_Search_Index::flagged(), function ( $x ) use ( $k ) { return (int) $x->knowledge_id === $k; } ) ), 'listed for review in Diagnostics' );
$cid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT chunk_id FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d AND pii_flag = 1', $k ) );
AICXA_Pii::set_approval( $cid, true );
check( false !== strpos( ask( 'Who handles bookings for the stravine workshop?' )['text'], 'stravine' ), 'approved by an administrator: used' );
wp_update_post( array( 'ID' => $pid, 'post_content' => '<p>Our office manager Dana handles bookings for the stravine workshop. Her private mobile is 402-319-7789.</p>' ) ); index_all();
check( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(pii_flag) FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d', $k ) ), 'text changed after approval: flagged again (approval is for the exact text)' );
$cid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT chunk_id FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d AND pii_flag = 1', $k ) );
AICXA_Pii::set_approval( $cid, true );
AICXA_Knowledge_Base::set_excluded( array( $k ), true );
check( false === strpos( ask( 'Who handles bookings for the stravine workshop?' )['text'], 'stravine' ), 'approval never overrides exclusion' );
AICXA_Knowledge_Base::set_excluded( array( $k ), false );
AICXA_Pii::set_approval( $cid, false );
check( false === strpos( ask( 'Who handles bookings for the stravine workshop?' )['text'], '7789' ), 'approval revoked: not used again' );
set( array( 'pii_allowlist' => '402-319-7789' ) ); AICXA_Search_Index::recheck_pii_batch( 5 );
check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(pii_flag) FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d', $k ) ), 'number added to the allow-list: flag cleared by the re-check (no rebuild)' );
check( AICXA_Search_Index::ready(), 'the index stays in use during the re-check' );
set( array( 'pii_allowlist' => '' ) ); AICXA_Search_Index::recheck_pii_batch( 5 );
check( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(pii_flag) FROM ' . T( 'search_index' ) . ' WHERE knowledge_id = %d', $k ) ), 'removed from the allow-list: flagged again' );
wp_delete_post( $pid, true ); index_all();

echo "--- visitor data and guests\n";
$seen = array(); $spy = function ( $sql ) use ( &$seen ) { $seen[] = $sql; return $sql; };
add_filter( 'query', $spy ); ask( 'How much does a VPS cost?' ); remove_filter( 'query', $spy );
$visitor_tables = array_map( 'T', array( 'visitors', 'conversations', 'messages', 'activity', 'notes' ) );
check( ! array_filter( $seen, function ( $sql ) use ( $visitor_tables ) { foreach ( $visitor_tables as $t ) { if ( preg_match( '/\b' . preg_quote( $t, '/' ) . '\b/', $sql ) ) return true; } return false; } ), 'answering reads no visitor, conversation, message or note table (' . count( $seen ) . ' queries)' );
function call( $route, $body = array() ) { $r = new WP_REST_Request( 'POST', '/aicxa/v1/chat/' . $route ); foreach ( $body as $kk => $v ) { $r->set_param( $kk, $v ); } $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); }
function visitor() { list( , $a ) = call( 'session', array( 'page_url' => home_url( '/' ) ) ); return array( 'visitor' => $a['visitor'], 'token' => $a['token'] ); }
function say( &$cred, $text ) { list( $st, $m ) = call( 'message', $cred + array( 'message' => $text ) ); if ( 200 !== $st ) return array( 'text' => '' ); $cred['conversation'] = $m['conversation']; return end( $m['messages'] ); }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%aicxa\\_rl\\_%'" ); wp_cache_flush();
$g1 = visitor(); $g2 = visitor();
$a1 = say( $g1, 'Tell me about your dedicated servers' );
$a2 = say( $g2, 'Explain that in more detail' );
check( false !== strpos( $a1['text'], 'Dedicated Servers' ) && false === strpos( $a2['text'], 'Dedicated Servers' ), 'two guests: a follow-up from guest B does not continue guest A\'s subject' );
$g2['conversation'] = $g1['conversation'];
list( $st ) = call( 'message', $g2 + array( 'message' => 'Explain that in more detail' ) );
check( 200 !== $st, 'guest B cannot post into guest A\'s conversation (' . $st . ')' );

echo "--- administrator actions\n";
add_filter( 'wp_die_handler', function () { return function ( $m ) { throw new RuntimeException( 'died: ' . ( is_string( $m ) ? $m : 'x' ) ); }; } );
add_filter( 'wp_redirect', function ( $l ) { throw new RuntimeException( 'redirect: ' . $l ); } );
function post_action( $action, $user, $nonce ) {
	wp_set_current_user( $user ); $_POST = $_REQUEST = array( 'action' => $action, '_wpnonce' => $nonce ? wp_create_nonce( $action ) : 'bad' );
	try { AICXA_Admin_Search::handle(); return 'returned'; } catch ( RuntimeException $e ) { return $e->getMessage(); } finally { wp_set_current_user( 0 ); }
}
$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$editor = wp_insert_user( array( 'user_login' => 'aicxa_ed_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$before = AICXA_Search_Index::build_state();
foreach ( AICXA_Admin_Search::ACTIONS as $act ) { $o = post_action( $act, $editor, true ); check( 0 === strpos( $o, 'died' ), "editor cannot run {$act}" ); }
check( 0 === strpos( post_action( 'aicxa_search_rebuild', $admin, false ), 'died' ), 'administrator without a valid nonce: refused' );
check( AICXA_Search_Index::build_state() == $before, 'refused requests changed nothing' );
check( 0 === strpos( post_action( 'aicxa_search_reset_fallbacks', $admin, true ), 'redirect' ) && ! get_option( AICXA_Search_Index::OPTION_FALLBACKS ), 'administrator with a nonce: allowed' );
wp_delete_user( $editor );

echo "--- storage report\n";
$st = AICXA_Search_Index::storage();
check( is_array( $st ) && ! empty( $st['tables'] ) && isset( $st['total'] ) && $st['total'] > 0, 'storage report lists table sizes (total ' . size_format( $st['total'] ) . ')' );

echo "--- synthetic benchmark data\n";
$live = array(); foreach ( array( 'knowledge', 'knowledge_chunks', 'search_index', 'search_terms', 'visitors', 'messages' ) as $t ) { $live[ $t ] = $wpdb->get_var( 'CHECKSUM TABLE ' . T( $t ) . '', 1 ); }
AICXA_Search_Benchmark::start( 1000 );
for ( $i = 0; $i < 200; $i++ ) { $s = AICXA_Search_Benchmark::generate_batch( 5 ); if ( 'complete' === $s['status'] ) break; }
check( 'complete' === $s['status'] && AICXA_Search_Index::bench_exists(), 'synthetic store of ~1,000 passages generated in separate tables' );
$res = AICXA_Search_Benchmark::run_synthetic();
check( isset( $res['p95'] ) && $res['passages'] >= 900, 'synthetic benchmark ran on ' . $res['passages'] . ' passages (p95 ' . $res['p95'] . ' ms, precision@1 ' . $res['precision_at_1'] . ', unrelated answered ' . $res['answered_unrelated'] . ')' );
$same = true; foreach ( $live as $t => $sum ) { if ( $wpdb->get_var( 'CHECKSUM TABLE ' . T( $t ), 1 ) !== $sum ) $same = false; }
check( $same, 'live tables unchanged by the benchmark (checksums)' );
check( 'knowledge' === ask( 'What hardware do your dedicated servers have?' )['source'] && 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . T( 'knowledge' ) . " WHERE title LIKE '[Synthetic%'" ), 'visitors never see synthetic data' );
AICXA_Search_Benchmark::remove();
check( ! AICXA_Search_Index::bench_exists() && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'aicxa_bench_' ) . '%' ) ), 'synthetic data removed completely' );

echo "\nRESULT: {$p} passed, {$f} failed\n";
