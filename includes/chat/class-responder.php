<?php
/**
 * Local automated replies (no AI, no external services).
 *
 * Order of evaluation for a visitor message:
 * 0. Safety: a visitor who shared their own details by mistake gets privacy
 *    help; requests for private information (AICXA_Intents::boundary()) are
 *    refused with the approved reply. When a message mixes a public question
 *    and a private request, the public part is answered and the private part
 *    refused.
 * 1. Predefined replies configured by the site owner (keyword → reply):
 *    exact match first, then the keyword phrase inside the message, then all
 *    words of a multi-word keyword in any order. The most specific rule wins.
 *    A message with several questions can get several predefined replies.
 * 2. Built-in replies: greetings, thanks, who the assistant is, requests for
 *    a person, requests to approve something, requests for a follow-up.
 * 3. Local search of the website's knowledge base (AICXA_Query_Analyzer,
 *    AICXA_Retriever, AICXA_Answer_Composer): a structured answer built from
 *    the most relevant passages, with their pages as sources. Follow-up
 *    questions reuse the subject of the same conversation. Only published,
 *    included, indexed content is used.
 * 4. The configured fallback reply.
 * Contact options (Contact Us, phone, email…) are added as actions to the
 * fallback, to refused requests and to requests for a person. No reply ever
 * claims that someone was notified, a chat was transferred, or a call or
 * booking was arranged.
 * Optionally, related pages from the same search are added as links.
 *
 * search(), terms() and snippet() are the 1.0 keyword search, kept for
 * backward compatibility; reply() no longer uses them.
 *
 * Every reply is labelled as automated in the widget and stored with
 * provider "local". Phase 2 can replace or extend this through the
 * "aicxa_chat_reply" filter.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local reply engine.
 */
final class AICXA_Responder {

	const SNIPPET_LENGTH = 420;

	/** Maximum stored length of an automated reply. */
	const MAX_REPLY_LENGTH = 4000;

	/**
	 * Builds a reply for a visitor message.
	 *
	 * @param string $message Visitor message (plain text).
	 * @param array  $context visitor (object), conversation (object).
	 * @return array{text:string,source:string,links:array,show_contact:bool}
	 */
	public static function reply( $message, array $context = array() ) {
		$settings = AICXA_Settings::all();
		$contact  = ! empty( $settings['contact_form_enabled'] );
		$text     = self::normalize( $message );
		$reply    = null;
		$found    = null;

		if ( AICXA_Intents::privacy_help( $text ) ) {
			$reply = self::make( 'privacy', __( "Don't worry. This conversation is only visible to you and to authorized staff of this website. If you want the details you shared removed, please contact our team and ask for your chat data to be deleted.", 'ai-customer-experience' ), 'basic' );
		}

		if ( null === $reply ) {
			$reply = self::boundary_reply( $message, $text, $context );
		}

		if ( null === $reply ) {
			$reply = self::combined_predefined( $message, (string) $settings['predefined_replies'] );
		}

		if ( null === $reply ) {
			$predefined = self::match_predefined( $message, (string) $settings['predefined_replies'] );
			if ( null !== $predefined ) {
				$reply = self::make( 'predefined', AICXA_Contact_Options::expand( $predefined ) );
			}
		}

		if ( null === $reply ) {
			$reply = self::builtin( $message, $contact );
		}

		$kb      = ! empty( $settings['kb_answers'] );
		$related = ! empty( $settings['related_pages_search'] );
		if ( null === $reply && ( $kb || $related ) ) {
			$found = self::answer( $message, $context );
		}

		if ( null === $reply && $kb && $found && $found['answer'] ) {
			$reply = array(
				'text'         => $found['answer']['text'],
				'source'       => 'partial' === $found['status'] ? 'knowledge_partial' : 'knowledge',
				'links'        => $found['answer']['links'],
				'actions'      => $found['answer']['complete'] ? array() : AICXA_Contact_Options::actions( 'basic' ),
				'show_contact' => false,
				'sources'      => true,
				'context'      => $found['context'],
			);
		}

		if ( null === $reply && $kb && $found && 'clarify' === $found['status'] ) {
			$reply = self::make( 'clarify', __( 'Could you tell me which service, product or topic you mean? Then I can look it up on this website.', 'ai-customer-experience' ) );
		}

		if ( null === $reply ) {
			$reply                 = self::make( 'fallback', AICXA_Contact_Options::expand( (string) $settings['fallback_reply'] ), 'basic' );
			$reply['show_contact'] = $contact;
		}

		if ( $found && $related && $found['related'] && in_array( $reply['source'], array( 'knowledge', 'knowledge_partial', 'fallback' ), true ) ) {
			$known = wp_list_pluck( $reply['links'], 'url' );
			foreach ( $found['related'] as $link ) {
				if ( count( $reply['links'] ) >= 3 ) {
					break;
				}
				if ( ! in_array( $link['url'], $known, true ) ) {
					$reply['links'][] = $link;
					$known[]          = $link['url'];
				}
			}
		}

		/**
		 * Filters the automated reply. Phase 2 integrations can replace it here.
		 * Replies must stay clearly labelled for visitors.
		 *
		 * @param array  $reply   text, source, links (title, url), show_contact, sources (bool),
		 *                        context (terms, pages, chunks used — stored for follow-up questions).
		 * @param string $message Visitor message.
		 * @param array  $context visitor, conversation.
		 */
		$reply = (array) apply_filters( 'aicxa_chat_reply', $reply, $message, $context );

		$reply['text']         = mb_substr( sanitize_textarea_field( isset( $reply['text'] ) ? (string) $reply['text'] : '' ), 0, self::MAX_REPLY_LENGTH );
		$reply['source']       = isset( $reply['source'] ) ? sanitize_key( $reply['source'] ) : 'local';
		$reply['show_contact'] = $contact && ! empty( $reply['show_contact'] );
		$reply['sources']      = ! empty( $reply['sources'] );
		$links                 = array();
		foreach ( isset( $reply['links'] ) ? (array) $reply['links'] : array() as $link ) {
			if ( is_array( $link ) && ! empty( $link['url'] ) ) {
				$url = esc_url_raw( (string) $link['url'], array( 'http', 'https' ) );
				if ( $url ) {
					$links[] = array(
						'title' => mb_substr( sanitize_text_field( isset( $link['title'] ) ? (string) $link['title'] : $url ), 0, 200 ),
						'url'   => $url,
					);
				}
			}
		}
		$reply['links']        = array_slice( $links, 0, 5 );
		$reply['actions']      = AICXA_Contact_Options::clean( isset( $reply['actions'] ) ? (array) $reply['actions'] : array() );
		$reply['open_contact'] = $contact && ! empty( $reply['open_contact'] );
		$reply['context']      = self::clean_context( isset( $reply['context'] ) ? $reply['context'] : array() );
		return $reply;
	}

	/**
	 * Answers from the website content, using the conversation for follow-ups.
	 *
	 * @param string $message Visitor message.
	 * @param array  $context visitor, conversation.
	 * @return array{status:string,answer:array|null,related:array,context:array}
	 */
	public static function answer( $message, array $context = array() ) {
		$query   = AICXA_Query_Analyzer::analyze( $message );
		$history = self::history( $context, $message );
		$search  = $query;
		$options = array();
		$compose = array(
			'followup' => false,
			'shown'    => array(),
		);

		if ( $query['followup'] && $history['terms'] ) {
			$options['pages']    = $history['pages'];
			$compose['followup'] = true;
			if ( ! $query['terms'] ) {
				// "Explain that in more detail", "Can you compare them?": same subject as before.
				$search['terms']  = $history['terms'];
				$compose['topic'] = AICXA_Answer_Composer::topic(
					array_map(
						function ( $term ) {
							return array(
								'term'    => $term,
								'matched' => true,
							);
						},
						$history['terms']
					),
					true
				);
				$compose['shown'] = $history['shown'];
			} elseif ( self::only_facets( $query['terms'] ) ) {
				// "How much does it cost?": an attribute of the same subject.
				$search['terms']  = array_slice( array_merge( $history['terms'], $query['terms'] ), 0, AICXA_Query_Analyzer::MAX_TERMS );
				$compose['topic'] = AICXA_Answer_Composer::subject( $history['terms'] );
			} else {
				// "Does it include backups?": new words about the same subject.
				$options['extra_terms'] = $history['terms'];
			}
		} elseif ( ! $query['terms'] ) {
			return array(
				'status'  => $query['followup'] ? 'clarify' : 'none',
				'answer'  => null,
				'related' => array(),
				'context' => array(),
			);
		}

		if ( 'compare' === $query['intent'] && ( $query['sides'] || ( $compose['followup'] && count( $history['compare'] ) >= 2 ) ) ) {
			$result = self::compare( $query['sides'], $query['sides'] ? array() : $history['compare'] );
		} else {
			$result = AICXA_Retriever::search( $search, $options );
		}
		$answer = AICXA_Answer_Composer::compose( $search, $result, $compose );

		// Related pages for the optional "website search" links.
		$related = array();
		foreach ( $result['ranked'] as $item ) {
			if ( count( $related ) >= 3 ) {
				break;
			}
			if ( $item['coverage'] >= 0.5 && '' !== $item['url'] && ! in_array( $item['url'], wp_list_pluck( $related, 'url' ), true ) ) {
				$related[] = array(
					'title' => $item['title'],
					'url'   => $item['url'],
				);
			}
		}

		return array(
			'status'  => $answer ? $result['status'] : 'none',
			'answer'  => $answer,
			'related' => $related,
			'context' => $answer ? array(
				'terms'  => self::subject_terms( $search['terms'] ),
				'pages'  => $answer['pages'],
				'chunks' => $answer['chunks'],
				'intent' => $search['intent'],
			) : array(),
		);
	}

	/**
	 * Search result for a comparison: the best page for each side
	 * ("dedicated servers" and "cloud VPS"), or the pages of the previous
	 * answer ("Can you compare them?").
	 *
	 * @param array<int,string[]> $sides Subject words of each side.
	 * @param int[]               $pages Knowledge IDs from the previous answer.
	 * @return array Retriever-style result (status, concepts, ranked, best, missing).
	 */
	private static function compare( array $sides, array $pages ) {
		$ranked   = array();
		$concepts = array();
		$missing  = array();
		$used     = array();
		$score    = 100;
		$add      = function ( array $items, $kid ) use ( &$ranked, &$score ) {
			$count = 0;
			foreach ( $items as $item ) {
				if ( $item['kid'] !== $kid || $count >= 2 ) {
					continue;
				}
				$item['coverage'] = 1.0;
				$item['score']    = $score--;
				$ranked[]         = $item;
				++$count;
			}
		};
		foreach ( array_slice( $sides, 0, 3 ) as $terms ) {
			$found = AICXA_Retriever::search(
				array(
					'terms' => $terms,
					'soft'  => array(),
					'flags' => array(),
				)
			);
			foreach ( $terms as $term ) {
				$concepts[] = array(
					'term'    => $term,
					'matched' => 'answer' === $found['status'],
					'facet'   => false,
					'idf'     => 1.0,
				);
			}
			$kid = null;
			if ( 'answer' === $found['status'] ) {
				foreach ( $found['ranked'] as $item ) {
					if ( ! in_array( $item['kid'], $used, true ) ) {
						$kid = $item['kid'];
						break;
					}
				}
			}
			if ( null === $kid ) {
				$missing[] = implode( ' ', $terms );
				continue;
			}
			$used[] = $kid;
			$add( $found['ranked'], $kid );
		}
		if ( ! $sides ) {
			$chunks = AICXA_Retriever::page_chunks( array_slice( $pages, 0, 3 ) );
			foreach ( array_slice( $pages, 0, 3 ) as $kid ) {
				$add( $chunks, (int) $kid );
			}
		}
		return array(
			'status'   => $ranked ? 'answer' : 'none',
			'concepts' => $concepts,
			'ranked'   => $ranked,
			'best'     => $ranked ? 1.0 : 0.0,
			'missing'  => $missing,
		);
	}

	/**
	 * The subject of the conversation so far: from the latest automated answer
	 * that recorded one, otherwise from the visitor's previous messages. Only
	 * this conversation is read; the chat API has already checked that it
	 * belongs to the visitor.
	 *
	 * @param array  $context visitor, conversation.
	 * @param string $message Current message (excluded).
	 * @return array{terms:string[],pages:int[],shown:int[],compare:int[]}
	 */
	private static function history( array $context, $message ) {
		$out = array(
			'terms'   => array(),
			'pages'   => array(),
			'shown'   => array(),
			'compare' => array(),
		);
		if ( empty( $context['conversation'] ) || ! is_object( $context['conversation'] ) || empty( $context['conversation']->id ) ) {
			return $out;
		}
		$messages = array_reverse( AICXA_Conversations::messages( (int) $context['conversation']->id, 20 ) );
		// The newest visitor message is the one being answered.
		if ( $messages && 'visitor' === $messages[0]->sender_type && trim( (string) $messages[0]->message_content ) === trim( (string) $message ) ) {
			array_shift( $messages );
		}
		foreach ( $messages as $row ) {
			if ( 'bot' === $row->sender_type ) {
				$meta = $row->metadata ? json_decode( (string) $row->metadata, true ) : array();
				$ctx  = is_array( $meta ) && isset( $meta['context'] ) && is_array( $meta['context'] ) ? self::clean_context( $meta['context'] ) : array();
				if ( empty( $ctx['terms'] ) ) {
					continue;
				}
				// "Compare them": the main page of each of the last answers about different subjects.
				if ( count( $out['compare'] ) < 3 && $ctx['pages'] && ( ! $out['terms'] || $ctx['terms'] !== $out['terms'] ) && ! in_array( $ctx['pages'][0], $out['compare'], true ) ) {
					$out['compare'][] = $ctx['pages'][0];
				}
				if ( ! $out['terms'] ) {
					$out['terms'] = $ctx['terms'];
					$out['pages'] = $ctx['pages'];
				}
				if ( $ctx['terms'] === $out['terms'] ) {
					$out['shown'] = array_merge( $out['shown'], $ctx['chunks'] );
					continue;
				}
				// Older answers about other subjects only add pages to compare.
				if ( count( $out['compare'] ) >= 2 ) {
					break;
				}
			}
			if ( 'visitor' === $row->sender_type && ! $out['terms'] ) {
				// Conversations from before 1.1.0 have no recorded subject.
				$previous = AICXA_Query_Analyzer::analyze( (string) $row->message_content );
				if ( $previous['terms'] ) {
					$out['terms'] = $previous['terms'];
					break;
				}
			}
		}
		$out['shown'] = array_values( array_unique( $out['shown'] ) );
		if ( count( $out['compare'] ) < 2 ) {
			$out['compare'] = $out['pages']; // One subject: compare the pages of the last answer.
		}
		return $out;
	}

	/**
	 * The subject words to remember for follow-ups: attribute words (price,
	 * hours…) are left out when there is a subject.
	 *
	 * @param string[] $terms Words.
	 * @return string[]
	 */
	private static function subject_terms( array $terms ) {
		$out = array();
		foreach ( $terms as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			if ( ! $expanded['facet'] ) {
				$out[] = $term;
			}
		}
		return $out ? $out : $terms;
	}

	/**
	 * Whether all words name attributes (price, hours, specifications…) rather than a subject.
	 *
	 * @param string[] $terms Words.
	 * @return bool
	 */
	private static function only_facets( array $terms ) {
		foreach ( $terms as $term ) {
			$expanded = AICXA_Lexicon::expand( $term );
			if ( ! $expanded['facet'] ) {
				return false;
			}
		}
		return (bool) $terms;
	}

	/**
	 * Sanitises a stored reply context.
	 *
	 * @param mixed $context Context.
	 * @return array{terms:string[],pages:int[],chunks:int[],intent:string}|array
	 */
	private static function clean_context( $context ) {
		if ( ! is_array( $context ) || empty( $context['terms'] ) ) {
			return array();
		}
		return array(
			'terms'  => array_slice( array_values( array_filter( array_map( array( __CLASS__, 'normalize' ), (array) $context['terms'] ) ) ), 0, AICXA_Query_Analyzer::MAX_TERMS ),
			'pages'  => array_slice( array_values( array_filter( array_map( 'absint', isset( $context['pages'] ) ? (array) $context['pages'] : array() ) ) ), 0, 10 ),
			'chunks' => array_slice( array_values( array_filter( array_map( 'absint', isset( $context['chunks'] ) ? (array) $context['chunks'] : array() ) ) ), 0, 30 ),
			'intent' => isset( $context['intent'] ) ? sanitize_key( (string) $context['intent'] ) : '',
		);
	}

	/**
	 * Matches the owner's predefined replies.
	 *
	 * Format, one per line: "keyword, another phrase | Reply text".
	 *
	 * @param string $message Visitor message.
	 * @param string $rules   Rules text.
	 * @return string|null Reply text.
	 */
	public static function match_predefined( $message, $rules ) {
		$match = self::best_predefined( self::normalize( $message ), self::parse_rules( $rules ) );
		return $match ? $match['reply'] : null;
	}

	/**
	 * The most specific predefined rule for a normalized text.
	 *
	 * Levels: 3 = the message is the keyword, 2 = the keyword phrase occurs in
	 * the message (whole words), 1 = every word of a keyword with two or more
	 * meaningful words occurs in the message, in any order and allowing simple
	 * word forms (location/located, hours/hour). Ties go to the keyword with
	 * more meaningful words, then the longer keyword, then the earlier rule.
	 *
	 * @param string $text  Normalized message.
	 * @param array  $rules Parsed rules.
	 * @return array{index:int,reply:string,level:int}|null
	 */
	public static function best_predefined( $text, array $rules ) {
		if ( '' === $text || ! $rules ) {
			return null;
		}
		$haystack = ' ' . $text . ' ';
		$stems    = array_flip( self::stems( $text ) );
		$best     = null;
		$score    = 0;
		foreach ( $rules as $index => $rule ) {
			foreach ( $rule['keywords'] as $keyword ) {
				$words = self::stems( $keyword );
				$level = 0;
				if ( $text === $keyword ) {
					$level = 3;
				} elseif ( false !== strpos( $haystack, ' ' . $keyword . ' ' ) ) {
					$level = 2;
				} elseif ( count( $words ) >= 2 && ! array_diff( $words, array_keys( $stems ) ) ) {
					$level = 1;
				}
				if ( ! $level ) {
					continue;
				}
				$candidate = $level * 100000 + count( $words ) * 1000 + min( 999, strlen( $keyword ) );
				if ( $candidate > $score ) {
					$score = $candidate;
					$best  = array(
						'index' => (int) $index,
						'reply' => $rule['reply'],
						'level' => $level,
					);
				}
			}
		}
		return $best;
	}

	/**
	 * Meaningful word stems of a normalized text (for predefined variations).
	 *
	 * @param string $text Normalized text.
	 * @return string[]
	 */
	public static function stems( $text ) {
		static $stop = null;
		if ( null === $stop ) {
			$stop = array_flip( explode( ' ', 'a an the is are am was were be been your you yours my me i we our us what whats where wheres when how who which do does did can could would will please tell about of to for in on at it its this that there any have has get with and or so just like some me hi hello hey thanks' ) );
		}
		$out = array();
		foreach ( explode( ' ', str_replace( "'", ' ', (string) $text ) ) as $word ) {
			if ( '' === $word || isset( $stop[ $word ] ) ) {
				continue;
			}
			foreach ( array( 'ations', 'ation', 'ions', 'ion', 'ings', 'ing', 'ers', 'er', 'ed', 'es', 's', 'ly' ) as $suffix ) {
				$cut = strlen( $word ) - strlen( $suffix );
				if ( $cut >= 4 && substr( $word, $cut ) === $suffix && ( 's' !== $suffix || 's' !== substr( $word, $cut - 1, 1 ) ) ) {
					$word = substr( $word, 0, $cut );
					break;
				}
			}
			if ( strlen( $word ) > 4 && 'e' === substr( $word, -1 ) ) {
				$word = substr( $word, 0, -1 );
			}
			$out[ $word ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Several predefined replies for a message with several questions
	 * ("What are your hours and where is your office?").
	 *
	 * @param string $message Visitor message.
	 * @param string $rules   Rules text.
	 * @return array|null Reply, when at least two different rules match different questions.
	 */
	private static function combined_predefined( $message, $rules ) {
		$clauses = AICXA_Intents::clauses( $message );
		if ( count( $clauses ) < 2 ) {
			return null;
		}
		$parsed  = self::parse_rules( $rules );
		$replies = array();
		foreach ( $clauses as $clause ) {
			$match = self::best_predefined( $clause, $parsed );
			if ( $match ) {
				$replies[ $match['index'] ] = AICXA_Contact_Options::expand( $match['reply'] );
			}
		}
		return count( $replies ) >= 2 ? self::make( 'predefined', implode( "\n\n", $replies ) ) : null;
	}

	/**
	 * Refuses requests for private information; answers the public part of
	 * a message that also contains such a request.
	 *
	 * @param string $message Visitor message.
	 * @param string $text    Normalized message.
	 * @param array  $context visitor, conversation.
	 * @return array|null
	 */
	private static function boundary_reply( $message, $text, array $context ) {
		$private = array();
		$public  = array();
		foreach ( AICXA_Intents::clauses( $message ) as $clause ) {
			$category = AICXA_Intents::boundary( $clause );
			if ( null !== $category ) {
				$private[] = $category;
			} else {
				$public[] = $clause;
			}
		}
		if ( ! $private ) {
			$category = AICXA_Intents::boundary( $text );
			if ( null === $category ) {
				return null;
			}
			$private = array( $category );
			$public  = array();
		}

		$answer = $public ? self::public_answer( $public, $context ) : null;
		$refuse = AICXA_Contact_Options::expand( (string) AICXA_Settings::get( 'boundary_reply', '' ) );
		$reply  = self::make( $answer ? 'mixed' : 'boundary', $answer ? $answer['text'] . "\n\n" . $refuse : $refuse, 'basic' );
		if ( $answer ) {
			$reply['links']   = isset( $answer['links'] ) ? $answer['links'] : array();
			$reply['sources'] = ! empty( $answer['sources'] );
		}
		$reply['private'] = array_values( array_unique( $private ) ); // Categories only, stored for the transcript.
		return $reply;
	}

	/**
	 * Answer to the public questions of a mixed message: predefined replies,
	 * built-in replies or a complete website answer. Never the fallback.
	 *
	 * @param string[] $clauses Normalized public clauses.
	 * @param array    $context visitor, conversation.
	 * @return array|null
	 */
	private static function public_answer( array $clauses, array $context ) {
		$settings = AICXA_Settings::all();
		$parsed   = self::parse_rules( (string) $settings['predefined_replies'] );
		$replies  = array();
		foreach ( $clauses as $clause ) {
			$match = self::best_predefined( $clause, $parsed );
			if ( $match ) {
				$replies[ $match['index'] ] = AICXA_Contact_Options::expand( $match['reply'] );
			}
		}
		if ( $replies ) {
			return self::make( 'predefined', implode( "\n\n", $replies ) );
		}
		$joined = implode( '. ', $clauses );
		$intent = AICXA_Intents::intent( $joined );
		if ( in_array( $intent, array( 'google', 'identity', 'human', 'approval', 'followup', 'contact' ), true ) ) {
			return self::builtin( $joined, false );
		}
		if ( empty( $settings['kb_answers'] ) || count( self::stems( $joined ) ) < 1 ) {
			return null;
		}
		$found = self::answer( $joined, $context );
		if ( $found && $found['answer'] && 'answer' === $found['status'] && $found['answer']['complete'] ) {
			return array(
				'text'    => $found['answer']['text'],
				'links'   => $found['answer']['links'],
				'sources' => true,
			);
		}
		return null;
	}

	/**
	 * A reply array.
	 *
	 * @param string $source  Source key.
	 * @param string $text    Reply text.
	 * @param string $actions '' (none), "basic" or "full" contact options.
	 * @return array
	 */
	private static function make( $source, $text, $actions = '' ) {
		return array(
			'text'         => $text,
			'source'       => $source,
			'links'        => array(),
			'actions'      => '' === $actions ? array() : AICXA_Contact_Options::actions( $actions ),
			'show_contact' => false,
		);
	}

	/**
	 * Parses predefined reply rules.
	 *
	 * @param string $rules Rules text.
	 * @return array<int,array{keywords:string[],reply:string}>
	 */
	public static function parse_rules( $rules ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $rules ) as $line ) {
			if ( false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $keys, $reply ) = array_map( 'trim', explode( '|', $line, 2 ) );
			$keywords             = array_values( array_filter( array_map( array( __CLASS__, 'normalize' ), explode( ',', $keys ) ) ) );
			if ( $keywords && '' !== $reply ) {
				$out[] = array(
					'keywords' => $keywords,
					'reply'    => $reply,
				);
			}
		}
		return $out;
	}

	/**
	 * Built-in replies.
	 *
	 * @param string $message Visitor message.
	 * @param bool   $contact Whether the contact form is enabled.
	 * @return array|null
	 */
	private static function builtin( $message, $contact ) {
		$text  = self::normalize( $message );
		$words = str_word_count( $text );
		$intro = AICXA_Contact_Options::expand( (string) AICXA_Settings::get( 'assistant_intro', '' ) );

		switch ( AICXA_Intents::intent( $text ) ) {
			case 'google':
				return self::make( 'identity', trim( __( "No. I'm not Google support, and this chat is not connected to Google.", 'ai-customer-experience' ) . ' ' . $intro ) );

			case 'identity':
				return self::make( 'identity', $intro );

			case 'human':
				$reply                 = self::make( 'human', __( "I'm an automated assistant, so I can't connect you to a person or transfer this chat. You can reach the team directly:", 'ai-customer-experience' ), 'basic' );
				$reply['show_contact'] = $contact;
				return $reply;

			case 'approval':
				return self::make( 'approval', __( "I can't approve quotes, prices, contracts or bookings. Please contact our team about it:", 'ai-customer-experience' ), 'basic' );

			case 'followup':
				if ( $contact ) {
					$reply                 = self::make( 'followup', __( "I can't arrange calls or contact you myself. If you'd like the team to follow up, leave your name and an email address or phone number in the form below. You can also contact us directly:", 'ai-customer-experience' ), 'basic' );
					$reply['show_contact'] = true;
					$reply['open_contact'] = true;
					return $reply;
				}
				return self::make( 'followup', __( "I can't arrange calls or contact you myself. Please contact our team directly:", 'ai-customer-experience' ), 'basic' );

			case 'contact':
				$reply                 = self::make( 'contact', __( 'You can reach the team here:', 'ai-customer-experience' ), 'full' );
				$reply['show_contact'] = $contact;
				return $reply;
		}

		$text = ' ' . $text . ' ';
		if ( $words <= 4 && preg_match( '/^ (hi|hello|hey|hiya|good (morning|afternoon|evening)|greetings)\b/', $text ) ) {
			return self::make( 'greeting', __( 'Hello! Ask a question about our services, opening hours or how to reach the team. Replies are automated.', 'ai-customer-experience' ) );
		}

		if ( $words <= 5 && preg_match( '/\b(thanks|thank you|thx|cheers)\b/', $text ) ) {
			return self::make( 'thanks', __( 'You are welcome!', 'ai-customer-experience' ) );
		}

		return null;
	}

	/**
	 * Keyword search of retrievable knowledge-base chunks.
	 *
	 * @param string $message Visitor message.
	 * @return array{best:array|null,related:array}|null
	 */
	public static function search( $message ) {
		global $wpdb;
		$terms = self::terms( $message );
		if ( ! $terms ) {
			return null;
		}

		$k     = AICXA_Database::table( 'knowledge' );
		$c     = AICXA_Database::table( 'knowledge_chunks' );
		$where = AICXA_Knowledge_Base::retrievable_where();
		$cols  = "c.id, c.knowledge_id, c.heading_path, c.content, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows     = array();
		$fulltext = 'yes' === get_option( AICXA_Database::OPTION_FULLTEXT );
		if ( $fulltext ) {
			$suppress = $wpdb->suppress_errors( true );
			$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$cols}, MATCH(c.content) AGAINST (%s IN NATURAL LANGUAGE MODE) AS score FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND MATCH(c.content) AGAINST (%s IN NATURAL LANGUAGE MODE) ORDER BY score DESC LIMIT 40", implode( ' ', $terms ), implode( ' ', $terms ) ) );
			$wpdb->suppress_errors( $suppress );
		}

		// Headings (e.g. FAQ questions) and page titles, plus the text itself when FULLTEXT is unavailable.
		$likes = array();
		$vals  = array();
		foreach ( array_slice( $terms, 0, 8 ) as $term ) {
			$like    = '%' . $wpdb->esc_like( $term ) . '%';
			$likes[] = 'c.heading_path LIKE %s OR k.title LIKE %s OR k.manual_title LIKE %s';
			array_push( $vals, $like, $like, $like );
			if ( ! $fulltext ) {
				$likes[] = 'c.content LIKE %s';
				$vals[]  = $like;
			}
		}
		// The OR-list holds one %s placeholder per value in $vals.
		$more = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id WHERE {$where} AND (" . implode( ' OR ', $likes ) . ') LIMIT 200', $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders are in the imploded OR-list.
		// phpcs:enable

		$by_id = array();
		foreach ( array_merge( $rows, $more ) as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		$rows = array_values( $by_id );

		$scored = array();
		foreach ( (array) $rows as $row ) {
			$haystack = self::normalize( $row->title . ' ' . $row->heading_path . ' ' . $row->content );
			$hits     = 0;
			foreach ( $terms as $term ) {
				if ( self::contains_term( $haystack, $term ) ) {
					++$hits;
				}
			}
			$coverage = $hits / count( $terms );
			if ( $hits < 1 ) {
				continue;
			}
			$title_hit = 0;
			$title     = self::normalize( $row->title );
			foreach ( $terms as $term ) {
				if ( self::contains_term( $title, $term ) ) {
					$title_hit = 1;
					break;
				}
			}
			$scored[] = array(
				'row'      => $row,
				'coverage' => $coverage,
				'hits'     => $hits,
				'title'    => $title_hit,
			);
		}
		if ( ! $scored ) {
			return array(
				'best'    => null,
				'related' => array(),
			);
		}
		usort(
			$scored,
			function ( $a, $b ) {
				if ( $a['coverage'] !== $b['coverage'] ) {
					return $a['coverage'] < $b['coverage'] ? 1 : -1;
				}
				if ( $a['title'] !== $b['title'] ) {
					return $b['title'] - $a['title'];
				}
				return (int) $a['row']->id - (int) $b['row']->id;
			}
		);

		// A passage is quoted only when it covers most of the question's keywords
		// (for one- or two-word questions: all of them, or one that names the page).
		$needed = count( $terms ) <= 2 ? ( $scored[0]['title'] ? 0.5 : 1.0 ) : 0.6;
		$best   = null;
		if ( $scored[0]['coverage'] >= $needed ) {
			$row     = $scored[0]['row'];
			$parts   = explode( ' › ', (string) $row->heading_path );
			$heading = trim( (string) end( $parts ) );
			$snippet = self::snippet( (string) $row->content, $terms );
			if ( '' !== $heading && '?' === substr( $heading, -1 ) ) {
				$snippet = $heading . "\n" . $snippet; // FAQ: show the question with its answer.
			}
			$best = array(
				'title'   => (string) $row->title,
				'url'     => (string) $row->source_url,
				'snippet' => $snippet,
				'id'      => (int) $row->knowledge_id,
			);
		}

		$related = array();
		$seen    = $best ? array( $best['id'] => true ) : array();
		foreach ( $scored as $item ) {
			if ( $item['coverage'] < 0.5 || count( $related ) >= 3 ) {
				continue;
			}
			$id = (int) $item['row']->knowledge_id;
			if ( isset( $seen[ $id ] ) || empty( $item['row']->source_url ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$related[]   = array(
				'title' => (string) $item['row']->title,
				'url'   => (string) $item['row']->source_url,
			);
		}

		return array(
			'best'    => $best,
			'related' => $related,
		);
	}

	/**
	 * Meaningful search terms of a message.
	 *
	 * @param string $message Message.
	 * @return string[]
	 */
	public static function terms( $message ) {
		$stop  = array( 'the', 'and', 'for', 'are', 'you', 'your', 'our', 'with', 'what', 'when', 'where', 'which', 'who', 'how', 'can', 'could', 'would', 'should', 'does', 'did', 'have', 'has', 'had', 'there', 'this', 'that', 'these', 'those', 'from', 'about', 'into', 'any', 'some', 'tell', 'know', 'want', 'need', 'please', 'hello', 'thanks', 'thank', 'also', 'more', 'much', 'many', 'will', 'just', 'like', 'get', 'got', 'its', 'it\'s', 'i\'m', 'not', 'but', 'all', 'was', 'were', 'they', 'them', 'their', 'than', 'then', 'out', 'use', 'is', 'do', 'me', 'my', 'we', 'us', 'an', 'a', 'to', 'of', 'in', 'on', 'or', 'it', 'be', 'at', 'by', 'if', 'so', 'as', 'up', 'no', 'yes', 'hi', 'hey' );
		$words = preg_split( '/[^\p{L}\p{N}\']+/u', self::normalize( $message ), -1, PREG_SPLIT_NO_EMPTY );
		$terms = array();
		foreach ( (array) $words as $word ) {
			$word = trim( $word, "'" );
			if ( mb_strlen( $word ) < 3 || in_array( $word, $stop, true ) ) {
				continue;
			}
			$terms[] = $word;
		}
		return array_slice( array_values( array_unique( $terms ) ), 0, 12 );
	}

	/**
	 * Whether a term (or its simple singular form) occurs as a word prefix.
	 *
	 * @param string $haystack Normalized text.
	 * @param string $term     Term.
	 * @return bool
	 */
	private static function contains_term( $haystack, $term ) {
		$forms = array( $term );
		if ( mb_strlen( $term ) > 4 && 's' === mb_substr( $term, -1 ) ) {
			$forms[] = mb_substr( $term, 0, -1 );
		}
		foreach ( $forms as $form ) {
			if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $form, '/' ) . '/u', $haystack ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Short passage around the first matching sentence.
	 *
	 * @param string   $content Chunk text.
	 * @param string[] $terms   Terms.
	 * @return string
	 */
	public static function snippet( $content, array $terms ) {
		// Keep one line per list item or paragraph; drop Markdown markers.
		$lines = array();
		foreach ( preg_split( '/\R+/u', (string) $content ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', preg_replace( '/^(#+|-)\s*/u', '', trim( $line ) ) ) );
			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}
		$start = 0;
		foreach ( $lines as $i => $line ) {
			$norm = self::normalize( $line );
			foreach ( $terms as $term ) {
				if ( self::contains_term( $norm, $term ) ) {
					$start = $i;
					break 2;
				}
			}
		}
		// Start a little earlier for short list items so related facts stay together.
		if ( $start > 0 && mb_strlen( $lines[ $start ] ) < 60 ) {
			$start = max( 0, $start - 2 );
		}
		$out = '';
		foreach ( array_slice( $lines, $start ) as $line ) {
			$candidate = '' === $out ? $line : $out . "\n" . $line;
			if ( mb_strlen( $candidate ) > self::SNIPPET_LENGTH ) {
				if ( '' === $out ) {
					$cut   = mb_substr( $line, 0, self::SNIPPET_LENGTH );
					$space = mb_strrpos( $cut, ' ' );
					$out   = rtrim( $space ? mb_substr( $cut, 0, $space ) : $cut ) . '…';
				}
				break;
			}
			$out = $candidate;
		}
		return $out;
	}

	/**
	 * Lowercase, single-spaced text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = mb_strtolower( wp_strip_all_tags( (string) $text ) );
		$text = str_replace( array( '’', '‘' ), "'", $text );
		$text = preg_replace( '/[^\p{L}\p{N}\'\s]+/u', ' ', $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}
}
