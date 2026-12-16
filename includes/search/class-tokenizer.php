<?php
/**
 * Tokenizer for the compact search index (1.4.0).
 *
 * Turns a passage (title, heading path, text) into weighted word stems for the
 * search index, using exactly the same words and stemmer as the rest of the
 * chat (AICXA_Lexicon), so questions and content always match the same way.
 *
 * Format of the indexed token string: " xstem xstem xother xphrase_key … "
 * - every stem is prefixed with "x", so two-letter stems stay above the
 *   minimum FULLTEXT token length and MySQL's own stop-word list never
 *   drops them;
 * - a stem is repeated by its field-weighted frequency (title ×3, heading ×2,
 *   text ×1), capped at 20, which BM25 reads as the term frequency;
 * - known multi-word phrases (from the lexicon) are added as one token with
 *   "_" between their stems ("xlocal_seo").
 *
 * Runs locally; no external service.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Index and query tokenizer.
 */
final class AICXA_Tokenizer {

	/** Token prefix. */
	const PREFIX = 'x';

	/** Maximum stored frequency per token and passage. */
	const CAP = 20;

	/** Field weights (BM25F approximation). */
	const WEIGHTS = array(
		'title'   => 3,
		'heading' => 2,
		'body'    => 1,
	);

	/**
	 * Request cache of phrase keys.
	 *
	 * @var array<string,bool>|null
	 */
	private static $phrases = null;

	/**
	 * Stop words as a set.
	 *
	 * @var array<string,bool>|null
	 */
	private static $stop = null;

	/**
	 * Clears request caches (after settings change and in tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$phrases = null;
	}

	/**
	 * Stemmed phrase keys of the lexicon ("data center" → "data center" stems).
	 *
	 * @return array<string,bool>
	 */
	public static function phrase_keys() {
		if ( null === self::$phrases ) {
			self::$phrases = array();
			foreach ( array_keys( AICXA_Lexicon::phrases() ) as $phrase ) {
				$key = AICXA_Lexicon::key( $phrase );
				if ( false !== strpos( $key, ' ' ) ) {
					self::$phrases[ $key ] = true;
				}
			}
		}
		return self::$phrases;
	}

	/**
	 * Index term for a stem or a stemmed phrase ("local seo" → "local_seo").
	 *
	 * @param string $key Stem or space-separated stems.
	 * @return string Empty when not indexable.
	 */
	public static function term( $key ) {
		$term = str_replace( array( ' ', "'" ), array( '_', '' ), trim( (string) $key ) );
		if ( '' === $term || mb_strlen( $term ) > 40 || ! preg_match( '/^[\p{L}\p{N}_]+$/u', $term ) ) {
			return '';
		}
		return $term;
	}

	/**
	 * Weighted term frequencies and length of one passage.
	 *
	 * @param string $title   Page title.
	 * @param string $heading Heading path.
	 * @param string $body    Passage text.
	 * @return array{tf:array<string,int>,len:int}
	 */
	public static function document( $title, $heading, $body ) {
		if ( null === self::$stop ) {
			self::$stop = array_fill_keys( AICXA_Lexicon::STOP, true );
		}
		$phrases = self::phrase_keys();
		$tf      = array();
		$len     = 0;
		foreach ( array(
			'title'   => $title,
			'heading' => str_replace( ' › ', ' ', (string) $heading ),
			'body'    => $body,
		) as $field => $text ) {
			$weight = self::WEIGHTS[ $field ];
			$stems  = array();
			foreach ( AICXA_Lexicon::words( (string) $text ) as $word ) {
				$stem    = AICXA_Lexicon::stem( $word );
				$stems[] = $stem;
				if ( isset( self::$stop[ $word ] ) || mb_strlen( $stem ) < 2 ) {
					continue;
				}
				$term = self::term( $stem );
				if ( '' === $term ) {
					continue;
				}
				$tf[ $term ] = ( isset( $tf[ $term ] ) ? $tf[ $term ] : 0 ) + $weight;
				$len        += $weight;
			}
			if ( $phrases ) {
				$count = count( $stems );
				for ( $i = 0; $i < $count - 1; $i++ ) {
					foreach ( array( 2, 3 ) as $n ) {
						if ( $i + $n > $count ) {
							continue;
						}
						$key = implode( ' ', array_slice( $stems, $i, $n ) );
						if ( isset( $phrases[ $key ] ) ) {
							$term = self::term( $key );
							if ( '' !== $term ) {
								$tf[ $term ] = ( isset( $tf[ $term ] ) ? $tf[ $term ] : 0 ) + $weight;
							}
						}
					}
				}
			}
		}
		foreach ( $tf as $term => $count ) {
			$tf[ $term ] = min( self::CAP, $count );
		}
		return array(
			'tf'  => $tf,
			'len' => min( 65535, $len ),
		);
	}

	/**
	 * Token string stored in the index.
	 *
	 * @param array<string,int> $tf Term frequencies.
	 * @return string
	 */
	public static function encode( array $tf ) {
		$out = '';
		foreach ( $tf as $term => $count ) {
			$out .= str_repeat( self::PREFIX . $term . ' ', (int) $count );
		}
		return ' ' . $out;
	}

	/**
	 * Distinct terms of a stored token string.
	 *
	 * @param string $tokens Token string.
	 * @return array<string,int> Term => frequency.
	 */
	public static function decode( $tokens ) {
		$out = array();
		foreach ( preg_split( '/\s+/', trim( (string) $tokens ), -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
			$term         = substr( $token, strlen( self::PREFIX ) );
			$out[ $term ] = ( isset( $out[ $term ] ) ? $out[ $term ] : 0 ) + 1;
		}
		return $out;
	}

	/**
	 * Frequency of a term in a stored token string.
	 *
	 * @param string $tokens Token string (with leading and trailing space).
	 * @param string $term   Term.
	 * @return int
	 */
	public static function tf( $tokens, $term ) {
		// Repeated tokens share their separating spaces, so substr_count() of
		// " xterm " would count only every second one.
		return (int) preg_match_all( '/(?<= )' . preg_quote( self::PREFIX . $term, '/' ) . '(?= )/', (string) $tokens );
	}
}
