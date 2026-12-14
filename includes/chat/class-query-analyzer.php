<?php
/**
 * Works out what a visitor is asking for: the subject words, the kind of
 * answer wanted (explanation, link, summary, comparison, example…), and
 * whether the message is a follow-up to the previous answer.
 *
 * Rule-based and local. No AI.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query analyser.
 */
final class AICXA_Query_Analyzer {

	const MAX_TERMS = 12;

	/**
	 * Intents, checked in this order. The first match is the main intent;
	 * all matches are returned as flags.
	 *
	 * @var array<string,string>
	 */
	private static $patterns = array(
		'link'          => '/\b(links?|urls?|which pages?|what pages?|where can i (read|learn) more|where can i find (more )?(info|information|details)|send me (the|a) (link|page)|show me (the|a) (page|link)s?|web ?pages?)\b/u',
		'compare'       => '/\b(compare|comparing|comparison|difference|differences|differ|versus|vs|which (one )?is better|better than|which should i (choose|pick|get))\b/u',
		'example'       => '/\b(examples?|for instance|case stud(y|ies)|real world|sample)\b/u',
		'summary'       => '/\b(summary|summari[sz]e|in short|briefly|brief overview|overview|key points|tl ?dr|quick rundown|in a nutshell)\b/u',
		'advantages'    => '/\b(advantages?|benefits?|pros|why (should|would) (i|we)|why choose|what is good about|strengths?)\b/u',
		'disadvantages' => '/\b(disadvantages?|drawbacks?|cons|downsides?|limitations?)\b/u',
		'technical'     => '/\b(technical|technically|tech specs?|specs|specifications?|under the hood|how does (it|that|this) work)\b/u',
		'price'         => '/\b(price|prices|pricing|cost|costs|how much|fees?|rates?)\b/u',
		'detail'        => '/\b(more detail|in detail|detailed|details|elaborate|explain|explanation|expand|tell me more|more info|more information|go deeper|in depth|what else|anything else|everything|more about|describe)\b/u',
	);

	/**
	 * Analyses a message.
	 *
	 * @param string $message Visitor message.
	 * @return array{
	 *     text:string,
	 *     intent:string,
	 *     flags:string[],
	 *     terms:string[],
	 *     soft:string[],
	 *     references:bool,
	 *     followup:bool,
	 *     wants_text:bool,
	 *     sides:array<int,string[]>
	 * }
	 */
	public static function analyze( $message ) {
		$norm = AICXA_Lexicon::normalize( $message );

		// "Explain … instead of showing the pages" asks for text, not links.
		$wants_text = (bool) preg_match( '/\b(instead of|rather than|not just|without|don\'?t (just )?(show|give|send))( (just|only|showing|giving|sending|the|me|a|some))* (pages?|links?|urls?)\b/u', $norm );
		$scan       = $wants_text ? preg_replace( '/\b(instead of|rather than|not just|without|don\'?t (just )?(show|give|send))( (just|only|showing|giving|sending|the|me|a|some))* (pages?|links?|urls?)\b/u', ' ', $norm ) : $norm;

		$flags = array();
		foreach ( self::$patterns as $intent => $pattern ) {
			if ( preg_match( $pattern, (string) $scan ) ) {
				$flags[] = $intent;
			}
		}
		if ( $wants_text && ! in_array( 'detail', $flags, true ) ) {
			$flags[] = 'detail';
		}
		$intent = $flags ? $flags[0] : 'general';
		// "What are the pricing details?" is about price; plain words like price are a facet, not an answer style.
		if ( 'price' === $intent ) {
			$intent = count( $flags ) > 1 ? $flags[1] : 'general';
		}

		list( $terms, $soft ) = self::extract( $message );

		// "Compare dedicated servers and cloud VPS": the things to compare.
		$sides = array();
		if ( 'compare' === $intent ) {
			$body = preg_replace( '/\b(compare|comparing|comparison|difference|differences|differ|between|which (one )?is better|which should i (choose|pick|get))\b/u', ' ', (string) $scan );
			foreach ( preg_split( '/\b(and|vs|versus|or|with|to|than|compared)\b/u', (string) $body ) as $part ) {
				list( $part_terms ) = self::extract( $part );
				if ( $part_terms ) {
					$sides[] = $part_terms;
				}
			}
			if ( count( $sides ) < 2 ) {
				$sides = array();
			}
		}

		// Words that point back at the previous answer.
		$references = (bool) preg_match( '/\b(that|this|it|its|they|them|those|these|the same|above|previous|earlier|you (just )?(said|mentioned|wrote)|what about|how about|and what|both|either|each|one of them)\b/u', $norm );
		$bare       = ! $terms;
		$followup   = $bare || ( $references && count( $terms ) <= 2 );

		return array(
			'text'       => (string) $message,
			'intent'     => $intent,
			'flags'      => $flags,
			'terms'      => $terms,
			'soft'       => $soft,
			'references' => $references,
			'followup'   => $followup,
			'wants_text' => $wants_text,
			'sides'      => $sides,
		);
	}

	/**
	 * Subject words and soft (conversational) words of a text.
	 *
	 * @param string $text Text.
	 * @return array{0:string[],1:string[]}
	 */
	private static function extract( $text ) {
		$terms = array();
		$soft  = array();
		$words = AICXA_Lexicon::words( $text );
		$count = count( $words );
		for ( $i = 0; $i < $count; $i++ ) {
			$word = $words[ $i ];
			// Two-word related phrases ("data center", "how much").
			if ( $i + 1 < $count ) {
				$pair = $word . ' ' . $words[ $i + 1 ];
				if ( in_array( $pair, array( 'how much', 'data center', 'data centers', 'data centre', 'data centres', 'case study', 'case studies', 'credit card', 'money back', 'load time', 'opening hours', 'business hours', 'help desk', 'customer service' ), true ) ) {
					$terms[] = $pair;
					++$i;
					continue;
				}
			}
			if ( in_array( $word, AICXA_Lexicon::STOP, true ) ) {
				continue;
			}
			if ( in_array( $word, AICXA_Lexicon::FILLER, true ) ) {
				$soft[] = $word;
				continue;
			}
			if ( mb_strlen( $word ) < 2 || ( mb_strlen( $word ) < 3 && ! preg_match( '/\d/u', $word ) ) ) {
				continue;
			}
			$terms[] = $word;
		}
		return array(
			array_slice( self::unique_by_stem( $terms ), 0, self::MAX_TERMS ),
			array_slice( self::unique_by_stem( $soft ), 0, self::MAX_TERMS ),
		);
	}

	/**
	 * Removes words that share a stem with an earlier word.
	 *
	 * @param string[] $words Words.
	 * @return string[]
	 */
	private static function unique_by_stem( array $words ) {
		$seen = array();
		$out  = array();
		foreach ( $words as $word ) {
			$key = AICXA_Lexicon::key( $word );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $word;
		}
		return $out;
	}
}
