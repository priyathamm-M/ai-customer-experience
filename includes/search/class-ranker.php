<?php
/**
 * Candidate retrieval and BM25 scoring on the compact search index (1.4.0).
 *
 * Used by AICXA_Retriever when the index is ready. Candidates come from a
 * FULLTEXT search on the stemmed tokens (or LIKE on them when the server has
 * no FULLTEXT support), filtered at query time by the same rules as the 1.3.0
 * search: included, published, indexed, an allowed content type
 * (AICXA_Knowledge_Base::answer_where()), plus: not flagged as possible
 * personal information (unless approved) and of the current index version.
 * The passage must still exist in the chunk table, so a stale index row can
 * never be returned.
 *
 * Scoring is BM25 (k1 = 1.2, b = 0.75) with Knowledge Base–wide statistics.
 * Deterministic and local: no AI, no external service.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BM25 ranker.
 */
final class AICXA_Ranker {

	const K1 = 1.2;
	const B  = 0.75;

	/** Candidates scored per question. */
	const CANDIDATES = 150;

	/** Query terms used at most. */
	const MAX_TERMS = 24;

	/**
	 * Index terms for the concepts of a question.
	 *
	 * @param array $concepts Concepts with forms (key, weight, phrase).
	 * @return array<string,float> Term => best weight.
	 */
	public static function terms( array $concepts ) {
		$terms = array();
		foreach ( array( 1.0, 0.0 ) as $min ) {
			foreach ( $concepts as $concept ) {
				foreach ( $concept['forms'] as $form ) {
					if ( (float) $form['weight'] < $min ) {
						continue;
					}
					// A phrase is searched as one token and by its words (phrases added to
					// Related words after indexing have no phrase token yet).
					$keys = array( $form['key'] );
					if ( ! empty( $form['phrase'] ) ) {
						$keys = array_merge( $keys, explode( ' ', $form['key'] ) );
					}
					foreach ( $keys as $key ) {
						$term = AICXA_Tokenizer::term( $key );
						if ( '' !== $term && mb_strlen( $term ) >= 2 && ( ! isset( $terms[ $term ] ) || $terms[ $term ] < (float) $form['weight'] ) ) {
							$terms[ $term ] = (float) $form['weight'];
						}
						if ( count( $terms ) >= self::MAX_TERMS ) {
							return $terms;
						}
					}
				}
			}
		}
		return $terms;
	}

	/**
	 * Candidate passages from the index.
	 *
	 * @param array $concepts Concepts (see AICXA_Retriever::search()).
	 * @param int[] $pages    Knowledge IDs of the previous answer (follow-ups).
	 * @return array{rows:object[],df:array<string,int>,stats:array}|null Null on a database error.
	 */
	public static function candidates( array $concepts, array $pages ) {
		global $wpdb;
		$terms = self::terms( $concepts );
		if ( ! $terms ) {
			return array(
				'rows'  => array(),
				'df'    => array(),
				'stats' => AICXA_Search_Index::stats(),
			);
		}
		$s     = AICXA_Search_Index::t( 'search_index' );
		$k     = AICXA_Search_Index::t( 'knowledge' );
		$c     = AICXA_Search_Index::t( 'knowledge_chunks' );
		$where = AICXA_Knowledge_Base::answer_where() . ' AND s.index_version = ' . (int) AICXA_Search_Index::VERSION . ' AND s.pii_flag <> 1 AND s.chunk_hash = c.chunk_hash';
		$cols  = "c.id, c.knowledge_id, c.chunk_index, c.heading_path, c.content, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url, s.tokens, s.token_count";

		$wpdb->last_error = '';
		$suppress         = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( 'yes' === get_option( AICXA_Database::OPTION_SEARCH_FULLTEXT ) ) {
			$against = implode(
				' ',
				array_map(
					function ( $term ) {
						return AICXA_Tokenizer::PREFIX . $term;
					},
					array_keys( $terms )
				)
			);
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT {$cols}, m.rel FROM (SELECT chunk_id, MATCH(tokens) AGAINST (%s IN NATURAL LANGUAGE MODE) AS rel FROM {$s} WHERE MATCH(tokens) AGAINST (%s IN NATURAL LANGUAGE MODE) ORDER BY rel DESC LIMIT 400) m
					INNER JOIN {$s} s ON s.chunk_id = m.chunk_id INNER JOIN {$c} c ON c.id = s.chunk_id INNER JOIN {$k} k ON k.id = c.knowledge_id
					WHERE {$where} ORDER BY m.rel DESC LIMIT %d",
					$against,
					$against,
					self::CANDIDATES
				)
			);
		} else {
			$or   = array();
			$vals = array();
			foreach ( array_keys( $terms ) as $term ) {
				$or[]   = 's.tokens LIKE %s';
				$vals[] = '% ' . $wpdb->esc_like( AICXA_Tokenizer::PREFIX . $term ) . ' %';
			}
			$vals[] = 400;
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$s} s INNER JOIN {$c} c ON c.id = s.chunk_id INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND (" . implode( ' OR ', $or ) . ') LIMIT %d', $vals ) );
		}
		$error = $wpdb->last_error;
		if ( '' === $error && $pages && ! AICXA_Search_Index::is_bench() ) {
			$in    = implode( ',', array_map( 'intval', array_slice( $pages, 0, 6 ) ) );
			$extra = $wpdb->get_results( "SELECT {$cols} FROM {$s} s INNER JOIN {$c} c ON c.id = s.chunk_id INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND c.knowledge_id IN ({$in}) ORDER BY c.knowledge_id, c.chunk_index LIMIT 200" );
			$error = $wpdb->last_error;
			if ( is_array( $extra ) && is_array( $rows ) ) {
				$rows = array_merge( $rows, $extra );
			}
		}
		// phpcs:enable
		$wpdb->suppress_errors( $suppress );
		if ( '' !== $error || ! is_array( $rows ) ) {
			AICXA_Search_Index::record_fallback( 'error', $error );
			return null;
		}

		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		$all = array();
		foreach ( $concepts as $concept ) {
			foreach ( $concept['forms'] as $form ) {
				foreach ( array_merge( array( $form['key'] ), ! empty( $form['phrase'] ) ? explode( ' ', $form['key'] ) : array() ) as $key ) {
					$term = AICXA_Tokenizer::term( $key );
					if ( '' !== $term ) {
						$all[] = $term;
					}
				}
			}
		}
		return array(
			'rows'  => array_values( $by_id ),
			'df'    => AICXA_Search_Index::df( $all ),
			'stats' => AICXA_Search_Index::stats(),
		);
	}

	/**
	 * Weighted frequency of a form in a passage: its own token, or for a phrase
	 * without a phrase token, the least frequent of its words (approximation).
	 *
	 * @param string $tokens Token string.
	 * @param array  $form   Form (key, phrase).
	 * @param array  $df     Document frequencies.
	 * @param int    $n      Passages.
	 * @return array{tf:int,idf:float}
	 */
	public static function form_tf( $tokens, array $form, array $df, $n ) {
		$term = AICXA_Tokenizer::term( $form['key'] );
		$tf   = '' === $term ? 0 : AICXA_Tokenizer::tf( $tokens, $term );
		$d    = isset( $df[ $term ] ) ? $df[ $term ] : 0;
		if ( 0 === $tf && ! empty( $form['phrase'] ) ) {
			$min  = null;
			$dmax = 0;
			foreach ( explode( ' ', $form['key'] ) as $word ) {
				$w    = AICXA_Tokenizer::term( $word );
				$t    = '' === $w ? 0 : AICXA_Tokenizer::tf( $tokens, $w );
				$min  = null === $min ? $t : min( $min, $t );
				$dmax = max( $dmax, isset( $df[ $w ] ) ? $df[ $w ] : 0 );
			}
			$tf = (int) $min;
			$d  = $d > 0 ? $d : $dmax;
		}
		return array(
			'tf'  => $tf,
			'idf' => self::idf( max( $n, $d ), $d ),
		);
	}

	/**
	 * Inverse document frequency (BM25, never negative).
	 *
	 * @param int $n  Passages.
	 * @param int $df Passages containing the term.
	 * @return float
	 */
	public static function idf( $n, $df ) {
		return log( 1 + ( max( 0, $n - $df ) + 0.5 ) / ( $df + 0.5 ) );
	}

	/**
	 * BM25 contribution of one term in one passage.
	 *
	 * @param int   $tf  Weighted term frequency.
	 * @param int   $len Passage length (weighted).
	 * @param float $avg Average passage length.
	 * @param float $idf IDF.
	 * @return float
	 */
	public static function bm25( $tf, $len, $avg, $idf ) {
		if ( $tf <= 0 ) {
			return 0.0;
		}
		return $idf * $tf * ( self::K1 + 1 ) / ( $tf + self::K1 * ( 1 - self::B + self::B * $len / max( 1.0, $avg ) ) );
	}
}
