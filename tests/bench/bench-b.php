<?php
/**
 * Option B prototype: stemmed text per chunk (tokens prefixed "x" so InnoDB FULLTEXT keeps 2-letter stems and
 * ignores its stopword list) + FULLTEXT for candidates + corpus document frequencies + BM25 in PHP.
 * Usage: php bench-b.php <site_dir> setup|run   (after bench.php setup)
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
global $wpdb;
$K = AICXA_Database::table( 'knowledge' ); $C = AICXA_Database::table( 'knowledge_chunks' );
$tok = function ( $text, $weight, &$tf, &$len ) { foreach ( AICXA_Lexicon::words( (string) $text ) as $w ) { if ( in_array( $w, AICXA_Lexicon::STOP, true ) ) { continue; } $s = AICXA_Lexicon::stem( $w ); if ( strlen( $s ) < 2 || strlen( $s ) > 40 ) { continue; } $tf[ $s ] = ( $tf[ $s ] ?? 0 ) + $weight; $len += $weight; } };
if ( 'setup' === $argv[2] ) {
	$wpdb->query( 'DROP TABLE IF EXISTS bench_stems, bench_df' );
	$wpdb->query( 'CREATE TABLE bench_stems (chunk_id bigint unsigned NOT NULL, len smallint unsigned NOT NULL, stems mediumtext NOT NULL, PRIMARY KEY (chunk_id)) ENGINE=InnoDB' );
	$wpdb->query( 'CREATE TABLE bench_df (term varchar(40) NOT NULL, df int unsigned NOT NULL, PRIMARY KEY (term)) ENGINE=InnoDB' );
	$t0 = microtime( true ); $last = 0; $df = array();
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.content, c.heading_path, COALESCE(NULLIF(k.manual_title,''), k.title) AS title FROM {$C} c INNER JOIN {$K} k ON k.id = c.knowledge_id WHERE c.id > %d ORDER BY c.id LIMIT 500", $last ) );
		$vals = array();
		foreach ( $rows as $r ) {
			$last = (int) $r->id; $tf = array(); $len = 0;
			$tok( $r->title, 3, $tf, $len ); $tok( $r->heading_path, 2, $tf, $len ); $tok( $r->content, 1, $tf, $len );
			$parts = array(); foreach ( $tf as $s => $n ) { $parts[] = str_repeat( 'x' . $s . ' ', min( $n, 20 ) ); $df[ $s ] = ( $df[ $s ] ?? 0 ) + 1; }
			$vals[] = $wpdb->prepare( '(%d,%d,%s)', $r->id, min( 65535, $len ), trim( implode( '', $parts ) ) );
		}
		if ( $vals ) { $wpdb->query( 'INSERT INTO bench_stems VALUES ' . implode( ',', $vals ) ); }
	} while ( $rows );
	foreach ( array_chunk( $df, 1000, true ) as $part ) { $v = array(); foreach ( $part as $s => $n ) { $v[] = $wpdb->prepare( '(%s,%d)', $s, $n ); } $wpdb->query( 'INSERT INTO bench_df VALUES ' . implode( ',', $v ) ); }
	$t1 = microtime( true );
	$wpdb->query( 'ALTER TABLE bench_stems ADD FULLTEXT KEY ft_stems (stems)' );
	$t2 = microtime( true );
	$wpdb->query( 'ANALYZE TABLE bench_stems, bench_df' );
	$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM bench_stems' );
	$mb = $wpdb->get_var( "SELECT ROUND(SUM(data_length+index_length)/1048576,1) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('bench_stems','bench_df')" );
	$ft = $wpdb->get_var( "SELECT ROUND(SUM(stat_value*@@innodb_page_size)/1048576,1) FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name LIKE 'fts\\_%' AND stat_name = 'size'" );
	printf( "option B: %d chunks; stems + df built in %.1fs (%.2f ms per chunk), FULLTEXT index built in %.1fs; tables %s MB (+ FULLTEXT auxiliary tables %s MB); %d distinct terms\n", $n, $t1 - $t0, ( $t1 - $t0 ) * 1000 / max( 1, $n ), $t2 - $t1, $mb, $ft ?: '?', count( $df ) );
	exit;
}
$names = array( 'local seo', 'email marketing', 'managed hosting', 'custom websites', 'pay per click', 'social media marketing', 'graphic design', 'video production', 'podcast production', 'marketing consulting', 'google business profile', 'content writing', 'link building', 'technical audit', 'conversion optimization', 'online reputation', 'ecommerce stores', 'mobile apps', 'cloud backups', 'firewall protection' );
$facets = array( 'price', 'cost', 'hours', 'warranty', 'process', 'timeline', 'requirements', 'benefits', 'guarantee', 'support' );
$syn = array( 'local seo' => 'local search', 'email marketing' => 'newsletters', 'managed hosting' => 'web hosting', 'custom websites' => 'website design', 'pay per click' => 'ppc', 'lawn care' => 'grass', 'roof repair' => 'roofing', 'it support' => 'tech support', 'car detailing' => 'auto detailing', 'moving services' => 'movers' );
$qs = array(); foreach ( $names as $i => $n ) { $qs[] = array( 'How much does ' . $n . ' cost and what is the ' . $facets[ $i % 10 ] . '?', $n ); }
foreach ( $syn as $n => $s ) { $qs[] = array( 'Do you offer ' . $s . '?', $n ); }
foreach ( array( 'What is your favorite pizza?', 'Who won the football game yesterday?', 'Can you recommend a good novel?', 'What is the weather on Mars?', 'How tall is the Eiffel tower?' ) as $q ) { $qs[] = array( $q, '' ); }
$N = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM bench_stems' ); $avg = (float) $wpdb->get_var( 'SELECT AVG(len) FROM bench_stems' );
$times = array(); $hit = 0; $topical = 0; $scores = array(); $cands = array();
foreach ( $qs as $q ) {
	$t = microtime( true );
	$stems = array(); foreach ( AICXA_Lexicon::words( $q[0] ) as $w ) { if ( in_array( $w, AICXA_Lexicon::STOP, true ) || in_array( $w, AICXA_Lexicon::FILLER, true ) ) { continue; } foreach ( AICXA_Lexicon::expand( $w )['forms'] as $f ) { if ( empty( $f['phrase'] ) ) { $stems[ $f['key'] ] = max( $stems[ $f['key'] ] ?? 0, $f['weight'] ); } } }
	$best = array(); $rows = array();
	if ( $stems ) {
		$against = implode( ' ', array_map( function ( $s ) { return 'x' . $s; }, array_keys( $stems ) ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT chunk_id, len, stems FROM bench_stems WHERE MATCH(stems) AGAINST (%s IN NATURAL LANGUAGE MODE) LIMIT 150', $against ) );
		$in = implode( ',', array_fill( 0, count( $stems ), '%s' ) );
		$df = $wpdb->get_results( $wpdb->prepare( "SELECT term, df FROM bench_df WHERE term IN ({$in})", array_keys( $stems ) ), OBJECT_K );
		foreach ( $rows as $r ) {
			$score = 0.0; $text = ' ' . $r->stems . ' ';
			foreach ( $stems as $s => $wgt ) { if ( ! isset( $df[ $s ] ) ) { continue; } $tf = substr_count( $text, ' x' . $s . ' ' ); if ( ! $tf ) { continue; } $idf = log( 1 + ( $N - $df[ $s ]->df + 0.5 ) / ( $df[ $s ]->df + 0.5 ) ); $score += $wgt * $idf * $tf * 2.2 / ( $tf + 1.2 * ( 0.25 + 0.75 * $r->len / $avg ) ); }
			$best[ $r->chunk_id ] = $score;
		}
		arsort( $best );
	}
	$times[] = ( microtime( true ) - $t ) * 1000; $cands[] = count( $rows );
	$top = key( $best ); $scores[] = array( $q[1], $best ? reset( $best ) : 0.0 );
	if ( '' === $q[1] ) { continue; }
	$title = $top ? $wpdb->get_var( $wpdb->prepare( "SELECT k.title FROM {$C} c INNER JOIN {$K} k ON k.id = c.knowledge_id WHERE c.id = %d", $top ) ) : '';
	$topical++; $hit += 0 === stripos( (string) $title, $q[1] ) ? 1 : 0;
}
sort( $times );
printf( "option B (FULLTEXT on stems + PHP BM25) median %6.1f ms  p95 %6.1f ms  max %6.1f ms | precision@1 %d/%d | candidates per question: median %d\n", $times[ intdiv( count( $times ), 2 ) ], $times[ (int) floor( count( $times ) * 0.95 ) ], end( $times ), $hit, $topical, $cands[ intdiv( count( $cands ), 2 ) ] );
$rel = array_values( array_filter( $scores, function ( $s ) { return '' !== $s[0]; } ) ); $un = array_filter( $scores, function ( $s ) { return '' === $s[0]; } );
$r1 = array_column( $rel, 1 ); sort( $r1 );
printf( "BM25 best score: topical questions with a match min %.2f / median %.2f; unrelated questions max %.2f\n", min( array_filter( $r1 ) ), $r1[ intdiv( count( $r1 ), 2 ) ], max( array_column( $un, 1 ) ) );
