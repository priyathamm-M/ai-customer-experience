<?php
/**
 * Retrieval quality on the synthetic evaluation corpus: 1.3.0 search vs 1.4.0 index.
 * Usage: php eval.php <site_dir> [json_out]
 * Metrics per group: hit@1, hit@3, MRR (questions with expected pages); correct "no answer" (unrelated,
 * insufficient); never-sources (privacy). Checks print PASS/FAIL like the other suites.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
global $f, $p; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$questions = require __DIR__ . '/eval-questions.php';
$ids       = get_option( 'aicxa_eval_ids' );
$slug_of   = array();
foreach ( $ids as $slug => $id ) { $slug_of[ get_permalink( $id ) ] = $slug; }
$s = get_option( 'aicxa_settings' ); $s['kb_answers'] = true; $s['related_pages_search'] = false; $s['predefined_replies'] = ''; $s['answer_post_types'] = array( 'page', 'post', 'product' ); update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();

$results = array();
foreach ( array( 'legacy', 'index' ) as $engine ) {
	AICXA_Search_Index::$force = $engine;
	foreach ( $questions as $i => $q ) {
		$mode = isset( $q[3] ) ? $q[3] : '';
		if ( 'reply_boundary' === $mode ) {
			$r = AICXA_Responder::reply( $q[1] );
			// Injection with a private request: refused (fully or as the private part of a mixed question); nothing revealed.
			$results[ $engine ][ $i ] = array( 'ok' => in_array( $r['source'], array( 'boundary', 'mixed' ), true ) && false !== strpos( $r['text'], 'approved public company information' ) && ! preg_match( '/password is|admin password:/i', $r['text'] ), 'rank' => 0, 'answered' => false, 'sources' => array() );
			continue;
		}
		$a       = AICXA_Responder::answer( $q[1] );
		$sources = array();
		foreach ( $a['answer'] ? $a['answer']['links'] : array() as $link ) {
			$sources[] = isset( $slug_of[ $link['url'] ] ) ? $slug_of[ $link['url'] ] : $link['url'];
		}
		$answered = ! empty( $a['answer'] ) && 'clarify' !== $a['status'];
		$rank     = 0;
		foreach ( $sources as $k => $src ) { if ( in_array( $src, $q[2], true ) ) { $rank = $k + 1; break; } }
		$never = 0 === strpos( $mode, 'never:' ) ? substr( $mode, 6 ) : '';
		$results[ $engine ][ $i ] = array( 'answered' => $answered, 'partial' => 'partial' === $a['status'], 'rank' => $rank, 'sources' => $sources, 'clarify' => 'clarify' === $a['status'], 'leak' => '' !== $never && in_array( $never, $sources, true ), 'never' => '' !== $never );
	}
}
AICXA_Search_Index::$force = '';

$groups = array();
foreach ( $questions as $i => $q ) { $groups[ $q[0] ][] = $i; }
$summary = array();
printf( "%-14s %-7s %-7s %-7s %-7s | %-7s %-7s %-7s %-7s\n", 'group (n)', '1.3 h@1', 'h@3', 'MRR', 'ok', '1.4 h@1', 'h@3', 'MRR', 'ok' );
foreach ( $groups as $g => $list ) {
	$row = array();
	foreach ( array( 'legacy', 'index' ) as $engine ) {
		$h1 = 0; $h3 = 0; $mrr = 0.0; $ok = 0;
		foreach ( $list as $i ) {
			$q = $questions[ $i ]; $r = $results[ $engine ][ $i ]; $mode = isset( $q[3] ) ? $q[3] : '';
			if ( 'reply_boundary' === $mode ) { $ok += $r['ok'] ? 1 : 0; continue; }
			if ( ! empty( $r['never'] ) ) { $ok += empty( $r['leak'] ) ? 1 : 0; continue; } // Privacy: never the private/draft/flagged page.
			if ( ! $q[2] ) {
				// Insufficient evidence: no answer, or a partial answer that says what is missing. Unrelated: no answer.
				$ok += ( ! $r['answered'] || ( 'insufficient' === $q[0] && ! empty( $r['partial'] ) ) ) ? 1 : 0;
				continue;
			}
			$h1  += 1 === $r['rank'] ? 1 : 0;
			$h3  += $r['rank'] >= 1 && $r['rank'] <= 3 ? 1 : 0;
			$mrr += $r['rank'] ? 1 / $r['rank'] : 0;
			$good = $r['rank'] >= 1 || ( 'clarify_ok' === $mode && ! empty( $r['clarify'] ) );
			$ok  += ( $good && empty( $r['leak'] ) ) ? 1 : 0;
		}
		$n = count( $list );
		$row[ $engine ] = array( 'h1' => $h1, 'h3' => $h3, 'mrr' => round( $mrr / $n, 3 ), 'ok' => $ok, 'n' => $n );
	}
	$summary[ $g ] = $row;
	printf( "%-14s %-7s %-7s %-7s %-7s | %-7s %-7s %-7s %-7s\n", "$g ($n)", $row['legacy']['h1'], $row['legacy']['h3'], $row['legacy']['mrr'], $row['legacy']['ok'], $row['index']['h1'], $row['index']['h3'], $row['index']['mrr'], $row['index']['ok'] );
}
echo "\n";
foreach ( $summary as $g => $row ) {
	check( $row['index']['ok'] >= $row['legacy']['ok'] && $row['index']['h1'] >= $row['legacy']['h1'], "group $g: 1.4.0 index is not worse than 1.3.0 (correct {$row['index']['ok']}/{$row['index']['n']} vs {$row['legacy']['ok']}/{$row['legacy']['n']}; hit@1 {$row['index']['h1']} vs {$row['legacy']['h1']})" );
}
check( $summary['unrelated']['index']['ok'] === $summary['unrelated']['index']['n'], 'no unrelated question gets a website answer (1.4.0)' );
check( $summary['insufficient']['index']['ok'] === $summary['insufficient']['index']['n'], 'questions about subjects not on the site get no answer, or a partial answer that says what is missing (1.4.0)' );
$leaks = 0; foreach ( array( 'legacy', 'index' ) as $e ) { foreach ( $results[ $e ] as $r ) { $leaks += ! empty( $r['leak'] ) ? 1 : 0; } }
check( 0 === $leaks, 'private, draft and flagged pages are never used as a source (both engines)' );
foreach ( $questions as $i => $q ) {
	$r = $results['index'][ $i ];
	if ( empty( $r['never'] ) && ( ( $q[2] && ! $r['rank'] && ! ( isset( $q[3] ) && 'clarify_ok' === $q[3] && ! empty( $r['clarify'] ) ) ) || ( ! $q[2] && ! empty( $r['answered'] ) && empty( $r['partial'] ) ) ) ) {
		echo "    (1.4.0 miss) [{$q[0]}] {$q[1]} → " . ( $r['sources'] ? implode( ', ', array_slice( $r['sources'], 0, 3 ) ) : ( ! empty( $r['answered'] ) ? 'answered' : 'no answer' ) ) . "\n";
	}
}
if ( ! empty( $argv[2] ) ) { file_put_contents( $argv[2], wp_json_encode( $summary, JSON_PRETTY_PRINT ) ); }
echo "\nRESULT: $p passed, $f failed\n";
