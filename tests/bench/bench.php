<?php
/**
 * Retrieval benchmark (local test site only, synthetic data).
 * Usage: php bench.php <site_dir> <pages> [setup|run]
 * - setup: writes <pages> synthetic pages (about 3.4 chunks each) straight into the Knowledge Base tables,
 *   plus a prototype BM25 inverted index (bench_* tables) built with the plugin's own stemmer.
 * - run: times the 1.3.0 search (FULLTEXT path and LIKE-only path) and the prototype BM25 query;
 *   precision@1 = the top source page belongs to the question's topic.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
global $wpdb; mt_srand( 42 );
$N = (int) $argv[2]; $mode = $argv[3];
$K = AICXA_Database::table( 'knowledge' ); $C = AICXA_Database::table( 'knowledge_chunks' );

// Topics: distinctive service names, a synonym the visitor may use, and facet words.
$topics = array();
$names = array( 'local seo', 'email marketing', 'managed hosting', 'custom websites', 'pay per click', 'social media marketing', 'graphic design', 'video production', 'podcast production', 'marketing consulting', 'google business profile', 'content writing', 'link building', 'technical audit', 'conversion optimization', 'online reputation', 'ecommerce stores', 'mobile apps', 'cloud backups', 'firewall protection', 'domain registration', 'ssl certificates', 'payment gateways', 'inventory software', 'payroll services', 'tax preparation', 'bookkeeping services', 'legal documents', 'interior painting', 'roof repair', 'lawn care', 'pest control', 'plumbing repair', 'hvac maintenance', 'window cleaning', 'carpet cleaning', 'dog grooming', 'yoga classes', 'personal training', 'meal delivery', 'wedding photography', 'event catering', 'car detailing', 'tire replacement', 'dental cleaning', 'eye exams', 'physical therapy', 'tutoring sessions', 'language lessons', 'piano lessons', 'moving services', 'storage units', 'printing services', 'sign making', 'translation services', 'it support', 'data recovery', 'network setup', 'security cameras', 'solar panels' );
$syn = array( 'local seo' => 'local search', 'email marketing' => 'newsletters', 'managed hosting' => 'web hosting', 'custom websites' => 'website design', 'pay per click' => 'ppc', 'lawn care' => 'grass', 'roof repair' => 'roofing', 'it support' => 'tech support', 'car detailing' => 'auto detailing', 'moving services' => 'movers' );
$facets = array( 'price', 'cost', 'hours', 'warranty', 'process', 'timeline', 'requirements', 'benefits', 'guarantee', 'support' );

// Background English vocabulary with real frequencies (WooCommerce translation template).
$vocab = array();
preg_match_all( '/^msgid "(.+)"$/m', file_get_contents( $argv[1] . '/wp-content/plugins/woocommerce/i18n/languages/woocommerce.pot' ), $m );
foreach ( $m[1] as $s ) { foreach ( preg_split( '/[^a-z]+/', strtolower( $s ) ) as $w ) { if ( strlen( $w ) >= 3 ) { $vocab[ $w ] = ( $vocab[ $w ] ?? 0 ) + 1; } } }
arsort( $vocab ); $vocab = array_slice( $vocab, 0, 6000, true ); $cum = array(); $t = 0; foreach ( $vocab as $w => $c ) { $t += $c; $cum[] = array( $t, $w ); }
$pick = function () use ( $cum, $t ) { $r = mt_rand( 1, $t ); $lo = 0; $hi = count( $cum ) - 1; while ( $lo < $hi ) { $mid = ( $lo + $hi ) >> 1; if ( $cum[ $mid ][0] < $r ) { $lo = $mid + 1; } else { $hi = $mid; } } return $cum[ $lo ][1]; };
$sentence = function ( $topic, $density ) use ( $pick, $facets ) { $words = array(); $len = mt_rand( 10, 22 ); for ( $i = 0; $i < $len; $i++ ) { $r = mt_rand( 1, 1000 ) / 1000; $words[] = $r < $density ? $topic : ( $r < $density * 1.6 ? $facets[ mt_rand( 0, 9 ) ] : $pick() ); } return ucfirst( implode( ' ', $words ) ) . '.'; };

if ( 'setup' === $mode ) {
	$wpdb->query( "DELETE c FROM {$C} c INNER JOIN {$K} k ON k.id = c.knowledge_id WHERE k.sku = 'bench'" );
	$wpdb->query( "DELETE FROM {$K} WHERE sku = 'bench'" );
	$now = current_time( 'mysql', true ); $t0 = microtime( true ); $chunks = 0;
	for ( $p = 0; $p < $N; $p++ ) {
		$topic = $names[ $p % count( $names ) ]; $title = ucwords( $topic ) . ' ' . ( intdiv( $p, count( $names ) ) + 1 );
		$wpdb->insert( $K, array( 'post_id' => 900000 + $p, 'source_type' => 'post', 'post_type' => 'page', 'title' => $title, 'source_url' => home_url( '/bench-' . $p . '/' ), 'extracted_content' => '', 'indexing_status' => 'indexed', 'source_status' => 'publish', 'sku' => 'bench', 'last_indexed' => $now, 'created_at' => $now, 'updated_at' => $now ) );
		$kid = $wpdb->insert_id; $n = mt_rand( 2, 5 ); $vals = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$text = ''; while ( strlen( $text ) < 1000 ) { $text .= $sentence( $topic, $i ? 0.02 : 0.05 ) . ' '; }
			$heading = $i ? ucwords( $topic ) . ' › ' . ucfirst( $facets[ mt_rand( 0, 9 ) ] ) : ucwords( $topic );
			$vals[] = $wpdb->prepare( '(%d,%d,%s,%s,%d,%s,%s,%s)', $kid, $i, $heading, trim( $text ), strlen( $text ), hash( 'sha256', $text ), 'extracted', $now );
			$chunks++;
		}
		$wpdb->query( "INSERT INTO {$C} (knowledge_id,chunk_index,heading_path,content,char_count,chunk_hash,chunk_source,created_at) VALUES " . implode( ',', $vals ) );
	}
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$C}" );
	printf( "setup: %d pages, %d chunks written in %.1fs (all chunks in table: %d)\n", $N, $chunks, microtime( true ) - $t0, $total );

	// Prototype BM25 index: one row per (term, chunk) with field-weighted term frequency.
	$wpdb->query( 'DROP TABLE IF EXISTS bench_terms, bench_postings, bench_docs' );
	$wpdb->query( 'CREATE TABLE bench_terms (id int unsigned NOT NULL AUTO_INCREMENT, term varchar(64) NOT NULL, df int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (id), UNIQUE KEY term (term)) ENGINE=InnoDB' );
	$wpdb->query( 'CREATE TABLE bench_postings (term_id int unsigned NOT NULL, chunk_id bigint unsigned NOT NULL, tf smallint unsigned NOT NULL, PRIMARY KEY (term_id, chunk_id), KEY chunk (chunk_id)) ENGINE=InnoDB' );
	$wpdb->query( 'CREATE TABLE bench_docs (chunk_id bigint unsigned NOT NULL, len smallint unsigned NOT NULL, PRIMARY KEY (chunk_id)) ENGINE=InnoDB' );
	$t0 = microtime( true ); $ids = array(); $postings = 0; $last = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.content, c.heading_path, COALESCE(NULLIF(k.manual_title,''), k.title) AS title FROM {$C} c INNER JOIN {$K} k ON k.id = c.knowledge_id WHERE c.id > %d ORDER BY c.id LIMIT 500", $last ) );
		$post = array(); $docs = array();
		foreach ( $rows as $r ) {
			$last = (int) $r->id; $tf = array(); $len = 0;
			foreach ( array( array( $r->title, 3 ), array( $r->heading_path, 2 ), array( $r->content, 1 ) ) as $f ) {
				foreach ( AICXA_Lexicon::words( (string) $f[0] ) as $w ) { if ( in_array( $w, AICXA_Lexicon::STOP, true ) ) { continue; } $s = AICXA_Lexicon::stem( $w ); if ( strlen( $s ) < 2 || strlen( $s ) > 64 ) { continue; } $tf[ $s ] = ( $tf[ $s ] ?? 0 ) + $f[1]; $len += $f[1]; }
			}
			$docs[] = $wpdb->prepare( '(%d,%d)', $r->id, min( 65535, $len ) );
			foreach ( $tf as $s => $n ) { if ( ! isset( $ids[ $s ] ) ) { $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO bench_terms (term) VALUES (%s)', $s ) ); $ids[ $s ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM bench_terms WHERE term = %s', $s ) ); } $post[] = '(' . $ids[ $s ] . ',' . (int) $r->id . ',' . min( 65535, $n ) . ')'; $postings++; }
		}
		if ( $docs ) { $wpdb->query( 'INSERT INTO bench_docs VALUES ' . implode( ',', $docs ) ); foreach ( array_chunk( $post, 2000 ) as $part ) { $wpdb->query( 'INSERT INTO bench_postings VALUES ' . implode( ',', $part ) ); } }
	} while ( $rows );
	$wpdb->query( 'UPDATE bench_terms t SET df = (SELECT COUNT(*) FROM bench_postings p WHERE p.term_id = t.id)' );
	$wpdb->query( "ANALYZE TABLE bench_terms, bench_postings, bench_docs, {$C}, {$K}" );
	$size = $wpdb->get_row( "SELECT ROUND(SUM(data_length+index_length)/1048576,1) AS mb FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('bench_terms','bench_postings','bench_docs')" );
	$csize = $wpdb->get_row( "SELECT ROUND(SUM(data_length+index_length)/1048576,1) AS mb FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('{$C}','{$K}')" );
	printf( "bm25 index: %d terms, %d postings, built in %.1fs (%.2f ms per chunk); index size %s MB (knowledge + chunk tables %s MB)\n", count( $ids ), $postings, microtime( true ) - $t0, ( microtime( true ) - $t0 ) * 1000 / max( 1, $total ), $size->mb, $csize->mb );
	exit;
}

// Questions: topical (with a facet), synonym wording, and unrelated.
$qs = array();
foreach ( array_slice( $names, 0, 20 ) as $i => $n ) { $qs[] = array( 'How much does ' . $n . ' cost and what is the ' . $facets[ $i % 10 ] . '?', $n ); }
foreach ( $syn as $n => $s ) { $qs[] = array( 'Do you offer ' . $s . '?', $n ); }
foreach ( array( 'What is your favorite pizza?', 'Who won the football game yesterday?', 'Can you recommend a good novel?', 'What is the weather on Mars?', 'How tall is the Eiffel tower?' ) as $q ) { $qs[] = array( $q, '' ); }
$topic_of = function ( $url ) use ( $wpdb, $K, $names ) { $title = $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$K} WHERE source_url = %s LIMIT 1", $url ) ); foreach ( $names as $n ) { if ( 0 === stripos( (string) $title, $n ) ) { return $n; } } return '?'; };

$run_current = function ( $label ) use ( $qs, $topic_of ) {
	$times = array(); $hit = 0; $topical = 0; $false = 0;
	AICXA_Responder::answer( 'warm up the caches' );
	foreach ( $qs as $q ) {
		$t = microtime( true ); $r = AICXA_Responder::answer( $q[0] ); $times[] = ( microtime( true ) - $t ) * 1000;
		$url = $r['answer'] && ! empty( $r['answer']['links'] ) ? $r['answer']['links'][0]['url'] : '';
		if ( '' === $q[1] ) { $false += $r['answer'] && 'clarify' !== $r['status'] ? 1 : 0; continue; }
		$topical++; $hit += $url && $topic_of( $url ) === $q[1] ? 1 : 0;
	}
	sort( $times );
	printf( "%-34s median %6.1f ms  p95 %6.1f ms  max %6.1f ms | precision@1 %d/%d | unrelated questions answered: %d/5\n", $label, $times[ intdiv( count( $times ), 2 ) ], $times[ (int) floor( count( $times ) * 0.95 ) ], end( $times ), $hit, $topical, $false );
};
update_option( AICXA_Database::OPTION_FULLTEXT, 'yes' ); $run_current( '1.3.0 search (FULLTEXT + LIKE)' );
update_option( AICXA_Database::OPTION_FULLTEXT, 'no' );  $run_current( '1.3.0 search (LIKE only, no FULLTEXT)' );
update_option( AICXA_Database::OPTION_FULLTEXT, 'yes' );

// Prototype BM25 (k1 = 1.2, b = 0.75) over the inverted index, scored in MySQL.
$n_docs = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM bench_docs' ); $avg = (float) $wpdb->get_var( 'SELECT AVG(len) FROM bench_docs' );
$times = array(); $hit = 0; $topical = 0; $false = 0; $scores = array();
foreach ( $qs as $q ) {
	$t = microtime( true );
	$stems = array(); foreach ( AICXA_Lexicon::words( $q[0] ) as $w ) { if ( ! in_array( $w, AICXA_Lexicon::STOP, true ) && ! in_array( $w, AICXA_Lexicon::FILLER, true ) ) { $stems[] = AICXA_Lexicon::stem( $w ); foreach ( AICXA_Lexicon::expand( $w )['forms'] as $f ) { if ( empty( $f['phrase'] ) ) { $stems[] = $f['key']; } } } }
	$stems = array_slice( array_unique( $stems ), 0, 24 );
	$top = array();
	if ( $stems ) {
		$in = implode( ',', array_fill( 0, count( $stems ), '%s' ) );
		$top = $wpdb->get_results( $wpdb->prepare( "SELECT p.chunk_id, SUM( LN(1 + (%d - t.df + 0.5) / (t.df + 0.5)) * p.tf * 2.2 / (p.tf + 1.2 * (0.25 + 0.75 * d.len / %f)) ) AS score FROM bench_terms t INNER JOIN bench_postings p ON p.term_id = t.id INNER JOIN bench_docs d ON d.chunk_id = p.chunk_id WHERE t.term IN ({$in}) GROUP BY p.chunk_id ORDER BY score DESC LIMIT 20", array_merge( array( $n_docs, $avg ), $stems ) ) );
	}
	$times[] = ( microtime( true ) - $t ) * 1000;
	$best = $top ? (float) $top[0]->score : 0.0; $scores[] = array( $q[1], $best );
	$url = $top ? $wpdb->get_var( $wpdb->prepare( "SELECT k.source_url FROM {$C} c INNER JOIN {$K} k ON k.id = c.knowledge_id WHERE c.id = %d", $top[0]->chunk_id ) ) : '';
	if ( '' === $q[1] ) { continue; }
	$topical++; $hit += $url && $topic_of( $url ) === $q[1] ? 1 : 0;
}
sort( $times );
printf( "%-34s median %6.1f ms  p95 %6.1f ms  max %6.1f ms | precision@1 %d/%d\n", 'prototype BM25 (MySQL index)', $times[ intdiv( count( $times ), 2 ) ], $times[ (int) floor( count( $times ) * 0.95 ) ], end( $times ), $hit, $topical );
$rel = array_filter( $scores, function ( $s ) { return '' !== $s[0]; } ); $unrel = array_filter( $scores, function ( $s ) { return '' === $s[0]; } );
printf( "BM25 best score: topical questions min %.2f / median %.2f; unrelated questions max %.2f\n", min( array_column( $rel, 1 ) ), array_column( $rel, 1 )[ intdiv( count( $rel ), 2 ) ], max( array_column( $unrel, 1 ) ) );
