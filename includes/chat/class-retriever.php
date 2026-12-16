<?php
/**
 * Local website search for the chat: finds and ranks passages (knowledge-base
 * chunks) for an analysed question.
 *
 * Ranking: every subject word of the question is a "concept" that matches its
 * own word forms (weight 1) or a related word (weight 0.75) in a passage's
 * page title, heading path or text. Rarer concepts count more (IDF over the
 * candidate passages). Coverage = weighted share of concepts a passage covers.
 * Small bonuses go to matches in headings/titles, to passages that fit the
 * kind of answer asked for (examples, advantages, technical details, prices)
 * and, for follow-up questions, to the pages of the previous answer.
 *
 * Only published, included and indexed content is searched
 * (AICXA_Knowledge_Base::answer_where(): also only the content types chosen
 * for chat answers). Runs locally: no AI, no
 * external requests, no embeddings.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passage retriever.
 */
final class AICXA_Retriever {

	/** Minimum coverage for a full answer. */
	const ANSWER_COVERAGE = 0.6;

	/**
	 * Minimum relevance (1.4.0 index): BM25 score of the best passages divided
	 * by the score of an ideal passage that contains every question concept
	 * once at average length. Below it the website does not really talk about
	 * the question, so the default reply is used instead of a weak answer.
	 */
	const MIN_STRENGTH = 0.35;

	/** Weight of BM25 relevance in the ranking score (1.4.0 index). */
	const BM25_WEIGHT = 0.35;

	/**
	 * Searches the knowledge base.
	 *
	 * @param array $query   Result of AICXA_Query_Analyzer::analyze() (terms, soft, flags).
	 * @param array $options pages (int[] knowledge IDs to favour), extra_terms (string[] context
	 *                       words that help ranking but are not required).
	 * @return array{status:string,concepts:array,ranked:array,best:float}
	 */
	public static function search( array $query, array $options = array() ) {
		$terms = isset( $query['terms'] ) ? (array) $query['terms'] : array();
		$soft  = isset( $query['soft'] ) ? (array) $query['soft'] : array();
		$flags = isset( $query['flags'] ) ? (array) $query['flags'] : array();
		$pages = isset( $options['pages'] ) ? array_map( 'intval', (array) $options['pages'] ) : array();
		$extra = isset( $options['extra_terms'] ) ? (array) $options['extra_terms'] : array();

		$empty = array(
			'status'   => 'none',
			'concepts' => array(),
			'ranked'   => array(),
			'best'     => 0.0,
		);
		if ( ! $terms ) {
			return $empty;
		}

		$concepts = array();
		$groups   = array();
		foreach ( $terms as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			// "How much does it cost": one concept, not two.
			if ( $expanded['groups'] && array_intersect( $expanded['groups'], $groups ) ) {
				continue;
			}
			$groups     = array_merge( $groups, $expanded['groups'] );
			$concepts[] = array(
				'term'     => (string) $term,
				'forms'    => $expanded['forms'],
				'patterns' => $expanded['patterns'],
				'facet'    => $expanded['facet'],
				'df'       => 0,
				'idf'      => 0.0,
				'matched'  => false,
			);
		}
		$softs = array();
		foreach ( array_merge( $soft, $extra ) as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			$softs[]  = $expanded['forms'];
		}

		// 1.4.0: candidates and statistics from the compact search index when it is
		// complete; the 1.3.0 search otherwise (and if the index query fails).
		$index  = null;
		$engine = 'legacy';
		if ( AICXA_Search_Index::ready() ) {
			try {
				$index = AICXA_Ranker::candidates( $concepts, $pages );
			} catch ( Throwable $e ) {
				AICXA_Search_Index::record_fallback( 'error', $e->getMessage() );
				$index = null;
			}
			$engine = null === $index ? 'legacy' : 'index';
		} elseif ( ! AICXA_Search_Index::is_bench() && '' === AICXA_Search_Index::$force ) {
			AICXA_Search_Index::record_fallback( AICXA_Search_Index::not_ready_reason() );
		}
		$empty['engine'] = $engine;
		$rows            = 'index' === $engine ? $index['rows'] : self::drop_flagged( self::candidates( $terms, $pages ) );
		if ( ! $rows ) {
			return array_merge( $empty, array( 'concepts' => self::public_concepts( $concepts ) ) );
		}

		// Match every concept against every candidate.
		$matrix = array();
		foreach ( $rows as $r => $row ) {
			$fields             = array(
				'title'   => self::field( $row->title ),
				'heading' => self::field( str_replace( ' › ', ' ', (string) $row->heading_path ) ),
				'body'    => self::field( $row->content ),
			);
			$rows[ $r ]->fields = $fields;
			foreach ( $concepts as $c => $concept ) {
				$best = array(
					'm'     => 0.0,
					'where' => '',
				);
				foreach ( $concept['forms'] as $form ) {
					foreach ( array( 'heading', 'body', 'title' ) as $where ) {
						if ( AICXA_Lexicon::has_form( $form, $fields[ $where ]['stems'], $fields[ $where ]['joined'] ) ) {
							// A title match covers a page's opening passage fully, its other passages a little less.
							$m = $form['weight'] * ( 'title' === $where && (int) $row->chunk_index > 0 ? 0.85 : 1.0 );
							if ( $m > $best['m'] ) {
								$best = array(
									'm'     => $m,
									'where' => $where,
								);
							}
						}
					}
				}
				// Amounts ("$24 per month") answer price questions without the word "price".
				if ( $best['m'] < 0.9 ) {
					foreach ( $concept['patterns'] as $pattern ) {
						if ( preg_match( $pattern, (string) $row->content ) ) {
							$best = array(
								'm'     => 0.9,
								'where' => 'body',
							);
							break;
						}
					}
				}
				$matrix[ $r ][ $c ] = $best;
				if ( $best['m'] > 0 ) {
					++$concepts[ $c ]['df'];
				}
			}
		}

		$n       = max( count( $rows ), 20 );
		$subject = false;
		foreach ( $concepts as $concept ) {
			$subject = $subject || ! $concept['facet'];
		}
		$stats = 'index' === $engine ? $index['stats'] : array();
		foreach ( $concepts as $c => $concept ) {
			if ( 'index' === $engine ) {
				// Rarity across the whole Knowledge Base, not only the candidates.
				$own                   = AICXA_Ranker::form_tf( '', $concept['forms'][0], $index['df'], $stats['n'] );
				$concepts[ $c ]['idf'] = $concept['df'] > 0 ? min( $own['idf'], AICXA_Ranker::idf( max( $stats['n'], 1 ), 1 ) ) : $own['idf'];
			} else {
				$concepts[ $c ]['idf'] = log( 1 + $n / ( $concept['df'] + 0.5 ) );
			}
			$concepts[ $c ]['matched'] = $concept['df'] > 0;
			// "Warranty on cakes": the subject (cakes) matters more than the attribute (warranty).
			if ( $subject && $concept['facet'] ) {
				$concepts[ $c ]['idf'] *= 0.5;
			}
		}
		if ( 'index' === $engine && $subject ) {
			// An attribute (price, hours…) never weighs more than half the least rare
			// subject word, even when the attribute word itself is rare on the site.
			$min_subject = null;
			foreach ( $concepts as $concept ) {
				if ( ! $concept['facet'] ) {
					$min_subject = null === $min_subject ? $concept['idf'] : min( $min_subject, $concept['idf'] );
				}
			}
			foreach ( $concepts as $c => $concept ) {
				if ( $concept['facet'] ) {
					$concepts[ $c ]['idf'] = min( $concept['idf'], 0.5 * $min_subject );
				}
			}
		}
		$idf_total = array_sum( wp_list_pluck( $concepts, 'idf' ) );

		$ranked = array();
		foreach ( $rows as $r => $row ) {
			$covered = 0.0;
			$bonus   = 0.0;
			$hit     = array();
			foreach ( $concepts as $c => $concept ) {
				$match = $matrix[ $r ][ $c ];
				if ( $match['m'] <= 0 ) {
					continue;
				}
				$covered += $match['m'] * $concept['idf'];
				$hit[]    = $c;
				if ( 'heading' === $match['where'] ) {
					$bonus += 0.06;
				} elseif ( 'title' === $match['where'] ) {
					$bonus += 0.05;
				} elseif ( self::in_field( $concept['forms'], $row->fields['heading'] ) ) {
					$bonus += 0.06; // Text and heading both match.
				}
			}
			if ( ! $hit ) {
				continue;
			}
			$coverage = $idf_total > 0 ? $covered / $idf_total : 0.0;
			$bonus    = min( $bonus, 0.15 );

			// Soft words ("benefits", "pricing details") help when a heading or title uses them.
			foreach ( $softs as $forms ) {
				if ( self::in_field( $forms, $row->fields['heading'] ) || self::in_field( $forms, $row->fields['title'] ) ) {
					$bonus += 0.04;
				}
			}
			$bonus += self::intent_bonus( $flags, $row );
			if ( $pages && in_array( (int) $row->knowledge_id, $pages, true ) ) {
				$bonus += 0.08;
			}

			$strength = 'index' === $engine ? self::strength( $row, $concepts, $index ) : 0.0;
			$ranked[] = array(
				'strength' => round( $strength, 4 ),
				'id'       => (int) $row->id,
				'kid'      => (int) $row->knowledge_id,
				'index'    => (int) $row->chunk_index,
				'title'    => (string) $row->title,
				'url'      => (string) $row->source_url,
				'heading'  => (string) $row->heading_path,
				'content'  => (string) $row->content,
				'coverage' => round( $coverage, 4 ),
				'score'    => round( $coverage + $bonus + ( 'index' === $engine ? self::BM25_WEIGHT * min( 1.0, $strength ) : 0.0 ), 4 ),
				'hit'      => $hit,
			);
		}
		if ( ! $ranked ) {
			return array_merge( $empty, array( 'concepts' => self::public_concepts( $concepts ) ) );
		}
		usort(
			$ranked,
			function ( $a, $b ) {
				if ( $a['score'] !== $b['score'] ) {
					return $a['score'] < $b['score'] ? 1 : -1;
				}
				if ( $a['kid'] !== $b['kid'] ) {
					return $a['kid'] - $b['kid'];
				}
				return $a['index'] - $b['index'];
			}
		);
		$ranked = array_slice( $ranked, 0, 40 );
		$best   = max( wp_list_pluck( $ranked, 'coverage' ) );

		// Long questions contain incidental words, so they need a smaller share,
		// but the best passage must still match at least two of their subjects.
		$needed = self::needed( count( $concepts ) );
		$status = 'none';
		if ( $best >= $needed && ( count( $concepts ) < 3 || self::best_hits( $ranked ) >= 2 ) ) {
			$status = 'answer';
			// Attributes asked about that no passage on the subject mentions
			// ("opening hours" of the data centers): reported as missing.
			$top = $ranked[0];
			foreach ( $ranked as $item ) {
				if ( $item['coverage'] > $top['coverage'] ) {
					$top = $item;
				}
			}
			$subjects = array();
			foreach ( $concepts as $c => $concept ) {
				if ( ! $concept['facet'] && in_array( $c, $top['hit'], true ) ) {
					$subjects[] = $c;
				}
			}
			if ( $subjects ) {
				foreach ( $concepts as $c => $concept ) {
					if ( ! $concept['facet'] ) {
						continue;
					}
					$together = false;
					foreach ( $ranked as $item ) {
						if ( in_array( $c, $item['hit'], true ) && ! array_diff( $subjects, $item['hit'] ) ) {
							$together = true;
							break;
						}
					}
					if ( ! $together ) {
						$concepts[ $c ]['matched'] = false;
						$status                    = 'partial';
					}
				}
			}
		} else {
			// A partial answer: exactly one subject is missing from the website, at
			// least one other subject is found (not only an attribute such as price
			// or opening hours), and the best passage covers what was found well.
			$missing = 0;
			$found   = false;
			$idf     = 0.0;
			foreach ( $concepts as $concept ) {
				if ( ! $concept['matched'] ) {
					++$missing;
					continue;
				}
				$idf  += $concept['idf'];
				$found = $found || ! $concept['facet'];
			}
			if ( 1 === $missing && $found && count( $concepts ) >= 2 && $idf > 0 && $best * $idf_total / $idf >= self::ANSWER_COVERAGE ) {
				$status = 'partial';
				foreach ( $ranked as $i => $item ) {
					$ranked[ $i ]['coverage'] = round( $item['coverage'] * $idf_total / $idf, 4 ); // Coverage of the found subjects.
				}
				$best = max( wp_list_pluck( $ranked, 'coverage' ) );
			} else {
				// The website covers the subject but not the attribute asked about
				// ("opening hours of the data centers"): answer about the subject and say
				// which attribute is missing.
				$top = $ranked[0];
				foreach ( $ranked as $item ) {
					if ( $item['coverage'] > $top['coverage'] ) {
						$top = $item;
					}
				}
				$subjects = array();
				$facets   = array();
				foreach ( $concepts as $c => $concept ) {
					if ( $concept['facet'] ) {
						if ( ! in_array( $c, $top['hit'], true ) ) {
							$facets[] = $c;
						}
					} else {
						$subjects[] = $c;
					}
				}
				if ( $subjects && $facets && ! array_diff( $subjects, $top['hit'] ) ) {
					$status = 'partial';
					$keep   = 0.0;
					foreach ( $subjects as $c ) {
						$keep += $concepts[ $c ]['idf'];
					}
					foreach ( $ranked as $i => $item ) {
						$covered = 0.0;
						foreach ( $subjects as $c ) {
							$covered += in_array( $c, $item['hit'], true ) ? $concepts[ $c ]['idf'] : 0.0;
						}
						$ranked[ $i ]['coverage'] = round( $covered / $keep, 4 );
					}
					foreach ( $facets as $c ) {
						$concepts[ $c ]['matched'] = false; // Reported as missing.
					}
					$best = max( wp_list_pluck( $ranked, 'coverage' ) );
				}
			}
		}

		// 1.4.0 evidence check: enough of the question is covered (above), and the
		// best passages are relevant enough in absolute terms.
		$strength = 0.0;
		foreach ( array_slice( $ranked, 0, 3 ) as $item ) {
			$strength = max( $strength, (float) $item['strength'] );
		}
		if ( 'index' === $engine && in_array( $status, array( 'answer', 'partial' ), true ) && $strength < self::MIN_STRENGTH ) {
			$status = 'none';
		}

		return array(
			'status'   => $status,
			'concepts' => self::public_concepts( $concepts ),
			'ranked'   => $ranked,
			'best'     => (float) $best,
			'engine'   => $engine,
			'strength' => round( $strength, 4 ),
		);
	}

	/**
	 * Normalised BM25 relevance of a passage: the sum over concepts of the best
	 * form's weighted BM25 score, divided by the score of an ideal passage
	 * (every concept once, average length). Attributes (price, hours…) count half.
	 *
	 * @param object $row      Candidate with tokens and token_count.
	 * @param array  $concepts Concepts.
	 * @param array  $index    Ranker result (df, stats).
	 * @return float
	 */
	private static function strength( $row, array $concepts, array $index ) {
		if ( ! isset( $row->tokens ) ) {
			return 0.0;
		}
		$n      = max( 1, (int) $index['stats']['n'] );
		$avg    = (float) $index['stats']['avg'];
		$tokens = ' ' . trim( (string) $row->tokens ) . ' ';
		$score  = 0.0;
		$ideal  = 0.0;
		foreach ( $concepts as $concept ) {
			$best = 0.0;
			$own  = 0.0;
			foreach ( $concept['forms'] as $i => $form ) {
				$m = AICXA_Ranker::form_tf( $tokens, $form, $index['df'], $n );
				if ( 0 === $i ) {
					$own = $m['idf'];
				}
				$best = max( $best, (float) $form['weight'] * AICXA_Ranker::bm25( $m['tf'], (int) $row->token_count, $avg, $m['idf'] ) );
			}
			$weight = $concept['facet'] ? 0.5 : 1.0;
			$score += $weight * $best;
			$ideal += $weight * $own;
		}
		return $ideal > 0 ? $score / $ideal : 0.0;
	}

	/**
	 * 1.3.0 search path: drops passages flagged as possible personal
	 * information (not approved). Uses the index flags when the index exists,
	 * otherwise checks the passages directly (e.g. while the first build runs).
	 *
	 * @param object[] $rows Candidates.
	 * @return object[]
	 */
	public static function drop_flagged( array $rows ) {
		global $wpdb;
		if ( ! $rows || AICXA_Search_Index::is_bench() ) {
			return $rows;
		}
		$flagged = array();
		$checked = array();
		if ( AICXA_Search_Index::tables_installed() ) {
			$ids = array();
			foreach ( $rows as $row ) {
				$ids[] = (int) $row->id;
			}
			$s        = AICXA_Database::table( 'search_index' );
			$c        = AICXA_Database::table( 'knowledge_chunks' );
			$in       = implode( ',', $ids );
			$suppress = $wpdb->suppress_errors( true );
			try {
				// Index flags count only for unchanged passages; others are scanned below.
				$flags = (array) $wpdb->get_results( "SELECT s.chunk_id, s.pii_flag FROM {$s} s INNER JOIN {$c} c ON c.id = s.chunk_id AND c.chunk_hash = s.chunk_hash WHERE s.chunk_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer list.
			} catch ( Throwable $e ) {
				$flags = array();
			}
			foreach ( $flags as $r ) {
				$checked[ (int) $r->chunk_id ] = true;
				if ( 1 === (int) $r->pii_flag ) {
					$flagged[ (int) $r->chunk_id ] = true;
				}
			}
			$wpdb->suppress_errors( $suppress );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->id;
			if ( isset( $flagged[ $id ] ) ) {
				continue;
			}
			if ( ! isset( $checked[ $id ] ) && AICXA_Pii::scan( $row->content . ' ' . $row->heading_path ) ) {
				$c    = AICXA_Database::table( 'knowledge_chunks' );
				$hash = (string) $wpdb->get_var( $wpdb->prepare( "SELECT chunk_hash FROM {$c} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				if ( ! AICXA_Pii::approved( $hash ) ) {
					continue;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Coverage a passage needs for a full answer, by number of subject words.
	 *
	 * @param int $count Number of concepts.
	 * @return float
	 */
	public static function needed( $count ) {
		if ( $count <= 2 ) {
			return self::ANSWER_COVERAGE;
		}
		return max( 0.35, self::ANSWER_COVERAGE - 0.05 * ( $count - 2 ) );
	}

	/**
	 * Number of concepts the best passage matches.
	 *
	 * @param array $ranked Ranked items.
	 * @return int
	 */
	private static function best_hits( array $ranked ) {
		$top = $ranked[0];
		foreach ( $ranked as $item ) {
			if ( $item['coverage'] > $top['coverage'] ) {
				$top = $item;
			}
		}
		return count( $top['hit'] );
	}

	/**
	 * All retrievable chunks of some pages, in page order.
	 *
	 * @param int[] $knowledge_ids Knowledge record IDs.
	 * @return array<int,array> Items like those in search()['ranked'] (without scores).
	 */
	public static function page_chunks( array $knowledge_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $knowledge_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$k     = AICXA_Database::table( 'knowledge' );
		$c     = AICXA_Database::table( 'knowledge_chunks' );
		$where = AICXA_Knowledge_Base::answer_where();
		$in    = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- integer list and table names only.
		$rows = self::drop_flagged( (array) $wpdb->get_results( "SELECT c.id, c.knowledge_id, c.chunk_index, c.heading_path, c.content, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND c.knowledge_id IN ({$in}) ORDER BY c.knowledge_id, c.chunk_index LIMIT 200" ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'id'       => (int) $row->id,
				'kid'      => (int) $row->knowledge_id,
				'index'    => (int) $row->chunk_index,
				'title'    => (string) $row->title,
				'url'      => (string) $row->source_url,
				'heading'  => (string) $row->heading_path,
				'content'  => (string) $row->content,
				'coverage' => 0.0,
				'score'    => 0.0,
				'hit'      => array(),
			);
		}
		return $out;
	}

	/**
	 * Candidate chunks: FULLTEXT on the text (when available), LIKE on titles and
	 * headings, LIKE on the text when FULLTEXT is unavailable or finds little,
	 * and the chunks of favoured pages.
	 *
	 * @param string[] $terms Subject words.
	 * @param int[]    $pages Favoured knowledge IDs.
	 * @return object[]
	 */
	private static function candidates( array $terms, array $pages ) {
		global $wpdb;
		$k     = AICXA_Database::table( 'knowledge' );
		$c     = AICXA_Database::table( 'knowledge_chunks' );
		$where = AICXA_Knowledge_Base::answer_where();
		$cols  = "c.id, c.knowledge_id, c.chunk_index, c.heading_path, c.content, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url";

		$words = array();
		$likes = array();
		foreach ( $terms as $term ) {
			foreach ( AICXA_Lexicon::search_words( $term ) as $word ) {
				$words[] = $word;
			}
			$first   = explode( ' ', $term );
			$stem    = AICXA_Lexicon::stem( $first[0] );
			$likes[] = mb_strlen( $stem ) >= 3 ? $stem : $first[0];
		}
		$words         = array_slice( array_values( array_unique( $words ) ), 0, 40 );
		$synonym_likes = array();
		foreach ( $words as $word ) {
			if ( mb_strlen( $word ) >= 4 ) {
				$stem            = AICXA_Lexicon::stem( $word );
				$synonym_likes[] = mb_strlen( $stem ) >= 3 ? $stem : $word;
			}
		}
		$likes = array_slice( array_values( array_unique( array_merge( $likes, $synonym_likes ) ) ), 0, 16 );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows     = array();
		$fulltext = 'yes' === get_option( AICXA_Database::OPTION_FULLTEXT );
		if ( $fulltext && $words ) {
			$suppress = $wpdb->suppress_errors( true );
			$against  = implode( ' ', $words );
			$found    = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND MATCH(c.content) AGAINST (%s IN NATURAL LANGUAGE MODE) ORDER BY MATCH(c.content) AGAINST (%s IN NATURAL LANGUAGE MODE) DESC LIMIT 80", $against, $against ) );
			$wpdb->suppress_errors( $suppress );
			if ( is_array( $found ) ) {
				$rows = $found;
			} else {
				$fulltext = false;
			}
		}

		$or   = array();
		$vals = array();
		foreach ( $likes as $like ) {
			$pattern = '%' . $wpdb->esc_like( $like ) . '%';
			$or[]    = 'c.heading_path LIKE %s OR k.title LIKE %s OR k.manual_title LIKE %s';
			array_push( $vals, $pattern, $pattern, $pattern );
		}
		if ( $or ) {
			$rows = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND (" . implode( ' OR ', $or ) . ') LIMIT 200', $vals ) ) );
		}

		if ( ! $fulltext || count( $rows ) < 15 ) {
			$or   = array();
			$vals = array();
			foreach ( $likes as $like ) {
				$or[]   = 'c.content LIKE %s';
				$vals[] = '%' . $wpdb->esc_like( $like ) . '%';
			}
			if ( $or ) {
				$rows = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND (" . implode( ' OR ', $or ) . ') LIMIT 300', $vals ) ) );
			}
		}
		// phpcs:enable

		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		foreach ( self::page_chunks( array_slice( $pages, 0, 6 ) ) as $item ) {
			if ( ! isset( $by_id[ $item['id'] ] ) ) {
				$by_id[ $item['id'] ] = (object) array(
					'id'           => $item['id'],
					'knowledge_id' => $item['kid'],
					'chunk_index'  => $item['index'],
					'heading_path' => $item['heading'],
					'content'      => $item['content'],
					'title'        => $item['title'],
					'source_url'   => $item['url'],
				);
			}
		}
		return array_values( $by_id );
	}

	/**
	 * Stem set and joined stems of a text.
	 *
	 * @param string $text Text.
	 * @return array{stems:array<string,bool>,joined:string}
	 */
	private static function field( $text ) {
		$stems = array_map( array( 'AICXA_Lexicon', 'stem' ), AICXA_Lexicon::words( (string) $text ) );
		return array(
			'stems'  => array_fill_keys( $stems, true ),
			'joined' => implode( ' ', $stems ),
		);
	}

	/**
	 * Whether any form occurs in a field.
	 *
	 * @param array $forms Forms.
	 * @param array $field Field from field().
	 * @return bool
	 */
	private static function in_field( array $forms, array $field ) {
		foreach ( $forms as $form ) {
			if ( AICXA_Lexicon::has_form( $form, $field['stems'], $field['joined'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Bonus for passages that fit the kind of answer asked for.
	 *
	 * @param string[] $flags Intent flags.
	 * @param object   $row   Candidate row (with fields).
	 * @return float
	 */
	private static function intent_bonus( array $flags, $row ) {
		$text  = AICXA_Lexicon::normalize( $row->heading_path . ' ' . $row->content );
		$bonus = 0.0;
		if ( in_array( 'example', $flags, true ) && preg_match( '/\b(for example|for instance|example|case study|e g|such as|recently|one of our (clients|customers))\b/u', $text ) ) {
			$bonus += 0.15;
		}
		if ( in_array( 'advantages', $flags, true ) && preg_match( '/\b(benefits?|advantages?|why choose|pros|included|free|no extra cost|guarantee)\b/u', $text ) ) {
			$bonus += 0.1;
		}
		if ( in_array( 'disadvantages', $flags, true ) && preg_match( '/\b(limitations?|drawbacks?|not (included|available|supported)|does not|cannot|only)\b/u', $text ) ) {
			$bonus += 0.1;
		}
		if ( in_array( 'technical', $flags, true ) && preg_match( '/(\d+\s?(gb|tb|mb|ghz|gbps|mbps|cores?|vcpu|%)|\b(specifications?|hardware|processor|cpu|memory|ram|storage|raid|ssd|nvme|technical|network)\b)/u', $text ) ) {
			$bonus += 0.1;
		}
		if ( in_array( 'price', $flags, true ) && preg_match( '/([$€£¥₹]\s?\d|\d\s?(usd|eur|gbp|dollars?)\b|\b(per month|per year|monthly|price|pricing|from \d)\b)/u', $row->content . ' ' . $text ) ) {
			$bonus += 0.15;
		}
		return $bonus;
	}

	/**
	 * Concepts without internal data.
	 *
	 * @param array $concepts Concepts.
	 * @return array<int,array{term:string,matched:bool,facet:bool,idf:float}>
	 */
	private static function public_concepts( array $concepts ) {
		$out = array();
		foreach ( $concepts as $concept ) {
			$out[] = array(
				'term'    => $concept['term'],
				'matched' => (bool) $concept['matched'],
				'facet'   => (bool) $concept['facet'],
				'idf'     => (float) $concept['idf'],
			);
		}
		return $out;
	}
}
