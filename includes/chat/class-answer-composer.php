<?php
/**
 * Builds a readable chat answer from retrieved website passages.
 *
 * The answer uses a small, safe text format that the widget and the admin
 * transcript render (never as HTML):
 *   "## Title"   section heading
 *   "### Title"  sub-heading
 *   "- item"     list item
 *   blank line   paragraph break
 *
 * Every sentence of an answer is either copied from indexed website content
 * or a fixed, translatable connecting sentence from this class. Nothing is
 * invented: no specifications, prices or claims are written here.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answer composer.
 */
final class AICXA_Answer_Composer {

	/** Maximum length of an answer text. */
	const MAX_LENGTH = 3200;

	/**
	 * Builds the answer.
	 *
	 * @param array $query   Analysed question (AICXA_Query_Analyzer::analyze()).
	 * @param array $result  Retriever result.
	 * @param array $context topic (string), shown (int[] chunk IDs already shown), followup (bool).
	 * @return array{text:string,links:array,chunks:int[],pages:int[],complete:bool}|null Null when there is nothing to say.
	 */
	public static function compose( array $query, array $result, array $context = array() ) {
		$intent   = (string) $query['intent'];
		$flags    = (array) $query['flags'];
		$topic    = isset( $context['topic'] ) && '' !== $context['topic'] ? (string) $context['topic'] : self::subject( (array) $query['terms'] );
		$shown    = isset( $context['shown'] ) ? array_map( 'intval', (array) $context['shown'] ) : array();
		$followup = ! empty( $context['followup'] );
		$ranked   = (array) $result['ranked'];

		if ( 'none' === $result['status'] || ! $ranked ) {
			return null;
		}

		// Passages that are relevant enough to use.
		$best = $ranked[0];
		// Broad answers (details, summaries) may use looser passages than a direct answer.
		$spread    = in_array( $intent, array( 'detail', 'summary', 'technical', 'compare', 'link' ), true ) ? 0.3 : 0.2;
		$floor     = max( AICXA_Retriever::needed( count( $result['concepts'] ) ) - 0.1, $best['coverage'] - $spread );
		$usable    = array_values(
			array_filter(
				$ranked,
				function ( $item ) use ( $floor, $best ) {
					return $item['coverage'] >= $floor && $item['score'] >= $best['score'] * 0.55;
				}
			)
		);
		$lead      = '';
		$closing   = '';
		$limit     = 3;
		$budget    = 700;
		$expand    = false;
		$bullets   = false;
		$per_page  = 0;
		$max_pages = 0;

		switch ( $intent ) {
			case 'link':
				$pages = self::pages(
					array_filter(
						$usable,
						function ( $item ) use ( $best ) {
							return $item['coverage'] >= $best['coverage'] - 0.15;
						}
					),
					5
				);
				return array(
					/* translators: %s: what the visitor asked about. */
					'text'     => sprintf( __( 'These pages on our website cover %s:', 'ai-customer-experience' ), $topic ),
					'links'    => self::links( $pages, 5 ),
					'chunks'   => array(),
					'pages'    => wp_list_pluck( $pages, 'kid' ),
					'complete' => true,
					'sources'  => true,
				);

			case 'summary':
				/* translators: %s: what the visitor asked about. */
				$lead    = sprintf( __( 'In short, this is what our website says about %s:', 'ai-customer-experience' ), $topic );
				$limit   = 5;
				$bullets = true;
				break;

			case 'compare':
				$limit     = 6;
				$per_page  = 2;
				$max_pages = max( 2, min( 3, count( $result['concepts'] ) - 1 ) );
				$budget    = 600;
				break;

			case 'example':
				$examples = array_values(
					array_filter(
						$usable,
						function ( $item ) {
							return (bool) preg_match( '/\b(for example|for instance|example|case study|such as)\b/u', AICXA_Lexicon::normalize( $item['heading'] . ' ' . $item['content'] . ' ' . $item['title'] ) );
						}
					)
				);
				if ( $examples ) {
					$usable = $examples;
					$lead   = __( 'Here is an example from our website:', 'ai-customer-experience' );
				} else {
					/* translators: %s: what the visitor asked about. */
					$lead = sprintf( __( 'I could not find a specific example about %s on this website. Here is the most relevant information it gives:', 'ai-customer-experience' ), $topic );
				}
				$limit  = 2;
				$budget = 900;
				break;

			case 'advantages':
				$has = self::filter_text( $usable, '/\b(benefits?|advantages?|why choose|pros)\b/u' );
				/* translators: %s: what the visitor asked about. */
				$lead   = $has ? sprintf( __( 'Our website mentions these benefits of %s:', 'ai-customer-experience' ), $topic ) : sprintf( __( 'Our website does not list advantages of %s as such. Here is what it says:', 'ai-customer-experience' ), $topic );
				$usable = $has ? array_merge( $has, $usable ) : $usable;
				$limit  = 3;
				break;

			case 'disadvantages':
				/* translators: %s: what the visitor asked about. */
				$lead  = sprintf( __( 'I could not find drawbacks or limitations of %s described on this website. Here is what it says, so you can judge for yourself:', 'ai-customer-experience' ), $topic );
				$limit = 3;
				break;

			case 'technical':
				$has = self::filter_text( $usable, '/(\d+\s?(gb|tb|mb|ghz|gbps|mbps|cores?|vcpu)\b|\b(specifications?|hardware|processor|cpu|memory|ram|storage|raid|ssd|nvme|technical|network|architecture|requirements?)\b)/u' );
				if ( $has ) {
					$usable = $has;
					/* translators: %s: what the visitor asked about. */
					$lead = sprintf( __( 'Here are the technical details our website gives about %s:', 'ai-customer-experience' ), $topic );
				} else {
					/* translators: %s: what the visitor asked about. */
					$lead = sprintf( __( 'I could not find technical details about %s on this website. Here is what it says:', 'ai-customer-experience' ), $topic );
				}
				$limit  = 3;
				$budget = 900;
				break;

			case 'detail':
				$limit  = 6;
				$budget = 800;
				$expand = true;
				break;
		}

		if ( '' === $lead ) {
			/* translators: %s: what the visitor asked about. */
			$lead = sprintf( __( 'Here is what our website says about %s:', 'ai-customer-experience' ), $topic );
		}
		if ( 'partial' === $result['status'] ) {
			$missing = array();
			foreach ( $result['concepts'] as $concept ) {
				if ( ! $concept['matched'] ) {
					$missing[] = $concept['term'];
				}
			}
			$found_subject = false;
			foreach ( $result['concepts'] as $concept ) {
				$found_subject = $found_subject || ( $concept['matched'] && ! $concept['facet'] );
			}
			$all_facets = true;
			foreach ( $result['concepts'] as $concept ) {
				if ( ! $concept['matched'] && ! $concept['facet'] ) {
					$all_facets = false;
				}
			}
			if ( $found_subject && $all_facets ) {
				$lead = sprintf(
					/* translators: 1: attribute words that were not found (e.g. "opening hours"), 2: the subject (e.g. "data centers"). */
					__( 'I could not find %1$s mentioned for %2$s on this website. Here is what it says about %2$s:', 'ai-customer-experience' ),
					'"' . implode( ' ', $missing ) . '"',
					self::topic( $result['concepts'], false )
				);
			} else {
				$lead = sprintf(
					/* translators: 1: words that were not found, 2: words that were found. */
					__( 'I could not find anything about %1$s on this website. Here is what it says about %2$s:', 'ai-customer-experience' ),
					'"' . implode( ' ', $missing ) . '"',
					self::topic( $result['concepts'], false )
				);
			}
		}

		// For "tell me more" style follow-ups, skip what was already shown.
		if ( $followup && $shown && in_array( $intent, array( 'detail', 'general' ), true ) ) {
			$fresh = array_values(
				array_filter(
					$usable,
					function ( $item ) use ( $shown ) {
						return ! in_array( $item['id'], $shown, true );
					}
				)
			);
			if ( $expand ) {
				$fresh = self::expand( $fresh ? $fresh : $usable, $shown, 8 );
			}
			if ( ! $fresh ) {
				return array(
					/* translators: %s: what the visitor asked about. */
					'text'     => sprintf( __( 'That is everything I found about %s on this website. For more detail, the team can help.', 'ai-customer-experience' ), $topic ),
					'links'    => self::links( self::pages( $usable, 3 ), 3 ),
					'chunks'   => array(),
					'pages'    => array_values( array_unique( wp_list_pluck( $usable, 'kid' ) ) ),
					'complete' => false,
					'sources'  => true,
				);
			}
			$usable = $fresh;
		} elseif ( $expand ) {
			$usable = self::expand( $usable, array(), 8 );
		}

		$selected = self::select( $usable, $limit, $per_page, $max_pages );
		if ( 'compare' === $intent ) {
			$page_ids = array_values( array_unique( wp_list_pluck( $selected, 'kid' ) ) );
			if ( count( $page_ids ) >= 2 ) {
				$lead    = __( 'Here is how our website describes each option:', 'ai-customer-experience' );
				$closing = __( 'The team can help you decide which option suits you best.', 'ai-customer-experience' );
			} else {
				$lead = __( 'I found information about only one of these on this website, so I cannot compare them. Here is what it says:', 'ai-customer-experience' );
			}
			if ( ! empty( $result['missing'] ) ) {
				$lead = sprintf(
					/* translators: %s: things that were not found. */
					__( 'I could not find anything about %s on this website.', 'ai-customer-experience' ),
					'"' . implode( '", "', $result['missing'] ) . '"'
				) . ' ' . $lead;
			}
		}

		$focus = in_array( $intent, array( 'general', 'advantages', 'disadvantages', 'example' ), true ) ? self::forms( (array) $query['terms'] ) : array();
		$text  = $lead . "\n\n" . self::render( $selected, $budget, $bullets, $focus );
		if ( '' !== $closing ) {
			$text .= "\n\n" . $closing;
		}
		$text = self::truncate( $text, self::MAX_LENGTH );

		$pages = self::pages( $selected, 3 );
		return array(
			'text'     => $text,
			'links'    => self::links( $pages, 3 ),
			'chunks'   => wp_list_pluck( $selected, 'id' ),
			'pages'    => array_values( array_unique( wp_list_pluck( $selected, 'kid' ) ) ),
			'complete' => 'partial' !== $result['status'],
			'sources'  => true,
		);
	}

	/**
	 * The visitor's subject words, quoted, leaving out attribute words such as
	 * "price" or "hardware" when there is a subject ("vps", "dedicated servers").
	 *
	 * @param string[] $terms Subject words.
	 * @return string
	 */
	public static function subject( array $terms ) {
		$main = array();
		foreach ( $terms as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			if ( ! $expanded['facet'] ) {
				$main[] = $term;
			}
		}
		return '"' . implode( ' ', $main ? $main : $terms ) . '"';
	}

	/**
	 * Human-readable topic: the visitor's subject words.
	 *
	 * @param array $concepts Concepts.
	 * @param bool  $all      All concepts (true) or only found ones.
	 * @return string
	 */
	public static function topic( array $concepts, $all ) {
		$words = array();
		foreach ( $concepts as $concept ) {
			if ( $all || $concept['matched'] ) {
				$words[] = $concept['term'];
			}
		}
		return '"' . implode( ' ', $words ) . '"';
	}

	/**
	 * Items whose text matches a pattern.
	 *
	 * @param array  $items   Items.
	 * @param string $pattern Regex on normalised text.
	 * @return array
	 */
	private static function filter_text( array $items, $pattern ) {
		return array_values(
			array_filter(
				$items,
				function ( $item ) use ( $pattern ) {
					return (bool) preg_match( $pattern, AICXA_Lexicon::normalize( $item['heading'] . ' ' . $item['content'] ) );
				}
			)
		);
	}

	/**
	 * Adds the other passages of the best pages, so a detailed answer covers
	 * a page section by section.
	 *
	 * @param array $items Ranked items.
	 * @param int[] $skip  Chunk IDs to leave out.
	 * @param int   $max   Maximum items.
	 * @return array
	 */
	private static function expand( array $items, array $skip, $max ) {
		$top = array_slice( array_values( array_unique( wp_list_pluck( $items, 'kid' ) ) ), 0, 2 );
		$out = array();
		$ids = array();
		foreach ( $items as $item ) {
			if ( in_array( $item['kid'], $top, true ) && ! in_array( $item['id'], $skip, true ) ) {
				$out[]              = $item;
				$ids[ $item['id'] ] = true;
			}
		}
		foreach ( AICXA_Retriever::page_chunks( $top ) as $chunk ) {
			if ( ! isset( $ids[ $chunk['id'] ] ) && ! in_array( $chunk['id'], $skip, true ) ) {
				// Rank page passages after the matching ones, keeping page order.
				$chunk['score']      = -1;
				$out[]               = $chunk;
				$ids[ $chunk['id'] ] = true;
			}
		}
		// Other relevant pages after the top two.
		foreach ( $items as $item ) {
			if ( ! isset( $ids[ $item['id'] ] ) && ! in_array( $item['id'], $skip, true ) ) {
				$out[]              = $item;
				$ids[ $item['id'] ] = true;
			}
		}
		return array_slice( $out, 0, $max );
	}

	/**
	 * Picks passages: best first, no near-duplicates, optional limit per page.
	 *
	 * @param array $items    Items.
	 * @param int   $limit    Maximum passages.
	 * @param int   $per_page  Maximum passages per page (0 = no limit).
	 * @param int   $max_pages Maximum pages (0 = no limit).
	 * @return array Selected items, grouped by page (best page first), in page order.
	 */
	private static function select( array $items, $limit, $per_page, $max_pages = 0 ) {
		$chosen   = array();
		$lines    = array();
		$per      = array();
		$page_ids = array();
		foreach ( $items as $item ) {
			if ( count( $chosen ) >= $limit ) {
				break;
			}
			if ( isset( $chosen[ $item['id'] ] ) ) {
				continue;
			}
			if ( $per_page && isset( $per[ $item['kid'] ] ) && $per[ $item['kid'] ] >= $per_page ) {
				continue;
			}
			if ( $max_pages && ! isset( $per[ $item['kid'] ] ) && count( $per ) >= $max_pages ) {
				continue;
			}
			$item_lines = self::lines( $item['content'] );
			$keys       = array_map( array( 'AICXA_Lexicon', 'normalize' ), $item_lines );
			$known      = count( array_intersect( $keys, array_keys( $lines ) ) );
			if ( ! $item_lines || $known >= max( 1, (int) ceil( count( $keys ) * 0.7 ) ) ) {
				continue; // Empty or repeats what is already chosen.
			}
			foreach ( $keys as $key ) {
				$lines[ $key ] = true;
			}
			$chosen[ $item['id'] ] = $item;
			$per[ $item['kid'] ]   = isset( $per[ $item['kid'] ] ) ? $per[ $item['kid'] ] + 1 : 1;
			if ( ! in_array( $item['kid'], $page_ids, true ) ) {
				$page_ids[] = $item['kid'];
			}
		}
		$out = array();
		foreach ( $page_ids as $kid ) {
			$group = array_values(
				array_filter(
					$chosen,
					function ( $item ) use ( $kid ) {
						return $item['kid'] === $kid;
					}
				)
			);
			usort(
				$group,
				function ( $a, $b ) {
					return $a['index'] - $b['index'];
				}
			);
			foreach ( $group as $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Renders selected passages in the chat text format.
	 *
	 * @param array $items   Selected items (grouped by page).
	 * @param int   $budget  Characters per passage.
	 * @param bool  $bullets Summarise each passage as one bullet.
	 * @param array $focus   Word forms: in long, mixed passages keep only the lines about them.
	 * @return string
	 */
	private static function render( array $items, $budget, $bullets, array $focus = array() ) {
		$blocks = array();
		$pages  = count( array_unique( wp_list_pluck( $items, 'kid' ) ) );
		$last   = 0;
		$seen   = array();
		foreach ( $items as $item ) {
			$lines = self::lines( $item['content'] );
			// Leave out lines already shown in this answer.
			$lines = array_values(
				array_filter(
					$lines,
					function ( $line ) use ( &$seen ) {
						$key = AICXA_Lexicon::normalize( $line );
						if ( '' === $key || isset( $seen[ $key ] ) ) {
							return false;
						}
						$seen[ $key ] = true;
						return true;
					}
				)
			);
			if ( ! $lines ) {
				continue;
			}
			$heading = self::heading( $item['heading'] );
			if ( $focus && ! self::matches( $heading . ' ' . $item['title'], $focus ) ) {
				$lines = self::focus( $lines, $focus );
			}

			if ( $bullets ) {
				$first = self::first_sentence( $lines );
				$label = $pages > 1 || '' === $heading ? $item['title'] : $heading;
				if ( '' !== $heading && '?' === substr( $heading, -1 ) ) {
					$label = $heading;
				}
				$blocks[] = '- ' . $label . ': ' . $first;
				continue;
			}

			if ( $item['kid'] !== $last ) {
				$blocks[] = '## ' . self::clean( $item['title'] );
				$last     = $item['kid'];
			}
			if ( '' !== $heading && AICXA_Lexicon::normalize( $heading ) !== AICXA_Lexicon::normalize( $item['title'] ) ) {
				$blocks[] = '### ' . $heading;
			}
			$blocks[] = self::passage( $lines, $budget );
		}
		$glue = $bullets ? "\n" : "\n\n";
		return implode( $glue, $blocks );
	}

	/**
	 * Word forms of the visitor's subject words (for keeping relevant lines).
	 *
	 * @param string[] $terms Words.
	 * @return array Forms.
	 */
	private static function forms( array $terms ) {
		$forms = array();
		foreach ( $terms as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			if ( ! $expanded['facet'] ) {
				$forms = array_merge( $forms, $expanded['forms'] );
			}
		}
		return $forms;
	}

	/**
	 * Whether a text contains any of the forms.
	 *
	 * @param string $text  Text.
	 * @param array  $forms Forms.
	 * @return bool
	 */
	private static function matches( $text, array $forms ) {
		$words  = array_map( array( 'AICXA_Lexicon', 'stem' ), AICXA_Lexicon::words( $text ) );
		$stems  = array_fill_keys( $words, true );
		$joined = implode( ' ', $words );
		foreach ( $forms as $form ) {
			if ( AICXA_Lexicon::has_form( $form, $stems, $joined ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * In a long passage that covers several topics (an "About us" section),
	 * keeps the lines about the subject and the line after each (the answer
	 * to an FAQ question, the next list item). Short or single-topic
	 * passages are kept whole.
	 *
	 * @param string[] $lines Lines.
	 * @param array    $forms Forms.
	 * @return string[]
	 */
	private static function focus( array $lines, array $forms ) {
		if ( count( $lines ) < 5 ) {
			return $lines;
		}
		$keep = array();
		foreach ( $lines as $i => $line ) {
			if ( self::matches( $line, $forms ) ) {
				$keep[ $i ] = true;
				if ( isset( $lines[ $i + 1 ] ) && ( '?' === substr( $line, -1 ) || ':' === substr( $line, -1 ) ) ) {
					$keep[ $i + 1 ] = true;
				}
			}
		}
		if ( ! $keep ) {
			return $lines;
		}
		return array_values( array_intersect_key( $lines, $keep ) );
	}

	/**
	 * Last part of a heading path.
	 *
	 * @param string $path Heading path ("A › B").
	 * @return string
	 */
	private static function heading( $path ) {
		$parts = explode( ' › ', (string) $path );
		return self::clean( (string) end( $parts ) );
	}

	/**
	 * Passage lines: one per paragraph or list item, without Markdown markers.
	 *
	 * @param string $content Chunk text.
	 * @return string[] Lines; list items keep a leading "- ".
	 */
	private static function lines( $content ) {
		$out = array();
		foreach ( preg_split( '/\R+/u', (string) $content ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$item = (bool) preg_match( '/^([-*•]|\d+[.)])\s+/u', $line );
			$line = preg_replace( '/^(#+|[-*•]|\d+[.)])\s*/u', '', $line );
			$line = self::clean( $line );
			if ( '' === $line ) {
				continue;
			}
			$out[] = ( $item ? '- ' : '' ) . $line;
		}
		return $out;
	}

	/**
	 * Single-line, marker-free text (so website text can never create
	 * headings or other structure by itself).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		$text = preg_replace( '/\s+/u', ' ', (string) $text );
		$text = preg_replace( '/^(#+|-)\s*/u', '', trim( (string) $text ) );
		return trim( (string) $text );
	}

	/**
	 * Joins passage lines within a character budget.
	 *
	 * @param string[] $lines  Lines.
	 * @param int      $budget Characters.
	 * @return string
	 */
	private static function passage( array $lines, $budget ) {
		$out  = array();
		$used = 0;
		foreach ( $lines as $line ) {
			$len = mb_strlen( $line );
			if ( $used + $len > $budget ) {
				if ( ! $out ) {
					$out[] = self::shorten( $line, $budget );
				} elseif ( $used < $budget * 0.6 ) {
					$out[] = self::shorten( $line, (int) ( $budget - $used ) );
				}
				break;
			}
			$out[] = $line;
			$used += $len;
		}
		// Paragraphs are separated by blank lines; consecutive list items stay together.
		$text = '';
		foreach ( $out as $i => $line ) {
			if ( $i ) {
				$both_items = 0 === strpos( $line, '- ' ) && 0 === strpos( $out[ $i - 1 ], '- ' );
				$text      .= $both_items ? "\n" : "\n\n";
			}
			$text .= $line;
		}
		return $text;
	}

	/**
	 * Cuts a line at a sentence or word boundary.
	 *
	 * @param string $line   Line.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	private static function shorten( $line, $length ) {
		if ( mb_strlen( $line ) <= $length ) {
			return $line;
		}
		$length = max( 80, $length );
		$cut    = mb_substr( $line, 0, $length );
		$stop   = max( (int) mb_strrpos( $cut, '. ' ), (int) mb_strrpos( $cut, '! ' ), (int) mb_strrpos( $cut, '? ' ) );
		if ( $stop > $length * 0.5 ) {
			return mb_substr( $cut, 0, $stop + 1 );
		}
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( $space ? mb_substr( $cut, 0, $space ) : $cut, ' ,;:' ) . '…';
	}

	/**
	 * First sentence of a passage (for summaries).
	 *
	 * @param string[] $lines Lines.
	 * @return string
	 */
	private static function first_sentence( array $lines ) {
		$items = array();
		foreach ( $lines as $line ) {
			if ( 0 === strpos( $line, '- ' ) ) {
				$items[] = substr( $line, 2 );
			}
		}
		// A list: name its first items.
		if ( count( $items ) >= 2 && 0 === strpos( $lines[0], '- ' ) ) {
			return self::shorten( implode( '; ', array_slice( $items, 0, 3 ) ), 220 );
		}
		$line = preg_replace( '/^- /u', '', $lines[0] );
		if ( preg_match( '/^(.{20,}?[.!?])(\s|$)/u', $line, $m ) ) {
			return self::shorten( $m[1], 220 );
		}
		return self::shorten( $line, 220 );
	}

	/**
	 * Distinct pages of items, best first.
	 *
	 * @param array $items Items.
	 * @param int   $max   Maximum pages.
	 * @return array Items (first per page).
	 */
	private static function pages( array $items, $max ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! isset( $out[ $item['kid'] ] ) && '' !== $item['url'] ) {
				$out[ $item['kid'] ] = $item;
			}
		}
		return array_slice( array_values( $out ), 0, $max );
	}

	/**
	 * Links for items.
	 *
	 * @param array $items Items (one per page).
	 * @param int   $max   Maximum links.
	 * @return array<int,array{title:string,url:string}>
	 */
	private static function links( array $items, $max ) {
		$out = array();
		foreach ( array_slice( $items, 0, $max ) as $item ) {
			$out[] = array(
				'title' => (string) $item['title'],
				'url'   => (string) $item['url'],
			);
		}
		return $out;
	}

	/**
	 * Truncates a formatted answer at a block boundary.
	 *
	 * @param string $text   Text.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	private static function truncate( $text, $length ) {
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}
		$cut  = mb_substr( $text, 0, $length );
		$stop = mb_strrpos( $cut, "\n" );
		$cut  = rtrim( $stop ? mb_substr( $cut, 0, $stop ) : $cut );
		// Do not end on a heading without content.
		$cut = preg_replace( '/\n+#{2,3} [^\n]*$/u', '', $cut );
		return rtrim( (string) $cut ) . "\n\n…";
	}
}
