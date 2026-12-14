<?php
/**
 * Word handling for the local website search: normalisation, a light English
 * stemmer and groups of related words (synonyms).
 *
 * Everything here runs locally. No external service, no AI and no embeddings.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lexicon used by the query analyser and the retriever.
 */
final class AICXA_Lexicon {

	/**
	 * Grammatical words that never carry meaning on their own.
	 *
	 * @var string[]
	 */
	const STOP = array( 'a', 'about', 'above', 'after', 'again', 'all', 'also', 'am', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'been', 'being', 'but', 'by', 'can', 'could', 'did', 'do', 'does', 'doing', 'for', 'from', 'had', 'has', 'have', 'having', 'he', 'her', 'here', 'hers', 'him', 'his', 'how', 'i', 'i\'d', 'i\'m', 'i\'ve', 'if', 'in', 'into', 'is', 'it', 'it\'s', 'its', 'just', 'me', 'might', 'my', 'no', 'not', 'of', 'on', 'or', 'our', 'ours', 'out', 'over', 'she', 'should', 'so', 'some', 'than', 'that', 'that\'s', 'the', 'their', 'them', 'then', 'there', 'these', 'they', 'this', 'those', 'to', 'too', 'up', 'us', 'very', 'was', 'we', 'were', 'what', 'what\'s', 'when', 'where', 'which', 'while', 'who', 'whom', 'why', 'will', 'with', 'would', 'yes', 'you', 'you\'re', 'your', 'yours', 'hi', 'hey', 'hello', 'ok', 'okay', 'please', 'thanks', 'thank', 'yeah', 'yep', 'nope', 'cheers', 'dear', 'mine', 'whose', 'whats', 'im', 'ive', 'dont', 'don\'t', 'doesn\'t', 'isn\'t', 'aren\'t', 'can\'t', 'cannot', 'won\'t', 'got', 'get', 'gets', 'getting', 'let', 'let\'s', 'lets', 'much', 'many', 'against', 'between', 'under', 'within', 'without', 'across', 'through', 'during', 'before', 'behind', 'near', 'around', 'via', 'per', 'onto', 'upon', 'toward', 'towards', 'off', 'down', 'because', 'since', 'until', 'whether', 'though', 'although', 'shall', 'may', 'must' );

	/**
	 * Conversational words: they say how to answer, not what about.
	 * They never decide whether a passage is relevant, but a match in a
	 * heading or title still helps the ranking a little.
	 *
	 * @var string[]
	 */
	const FILLER = array( 'explain', 'explained', 'explaining', 'explanation', 'detail', 'details', 'detailed', 'elaborate', 'describe', 'describing', 'instead', 'show', 'showing', 'shown', 'page', 'pages', 'link', 'links', 'url', 'urls', 'webpage', 'website', 'site', 'info', 'information', 'example', 'examples', 'instance', 'sample', 'advantage', 'advantages', 'benefit', 'benefits', 'pros', 'cons', 'disadvantage', 'disadvantages', 'drawback', 'drawbacks', 'downside', 'downsides', 'technical', 'technically', 'side', 'compare', 'comparing', 'comparison', 'difference', 'differences', 'different', 'versus', 'vs', 'summary', 'summarize', 'summarise', 'overview', 'briefly', 'brief', 'short', 'else', 'thing', 'things', 'stuff', 'kind', 'kinds', 'sort', 'sorts', 'type', 'types', 'option', 'options', 'tell', 'know', 'want', 'wanted', 'need', 'needs', 'like', 'would', 'love', 'interested', 'interest', 'wondering', 'wonder', 'curious', 'question', 'questions', 'answer', 'looking', 'look', 'find', 'see', 'give', 'giving', 'provide', 'providing', 'provides', 'offer', 'offers', 'offering', 'sell', 'sells', 'selling', 'send', 'make', 'go', 'going', 'come', 'say', 'says', 'said', 'mean', 'means', 'talking', 'mentioned', 'mention', 'something', 'anything', 'everything', 'nothing', 'really', 'actually', 'exactly', 'possible', 'able', 'way', 'ways', 'bit', 'little', 'lot', 'lots', 'more', 'most', 'other', 'others', 'another', 'same', 'one', 'ones', 'kindly', 'right', 'well', 'sure', 'great', 'good', 'nice', 'cool', 'fine', 'help', 'deeper', 'further', 'better', 'best', 'work', 'works', 'include', 'includes', 'included', 'including', 'available', 'use', 'used', 'using', 'now', 'currently', 'today', 'still', 'already', 'ever', 'yet', 'maybe', 'perhaps', 'only', 'each', 'every', 'both', 'either', 'such', 'own', 'specific', 'specifically', 'general', 'generally', 'basically', 'simply', 'regarding', 'went', 'goes', 'gone', 'done', 'thinking', 'think', 'thought', 'somewhere', 'someone', 'somebody', 'anyone', 'anybody', 'hoping', 'hope', 'related', 'relating', 'concerning', 'side', 'part', 'parts', 'aspect', 'aspects' );

	/**
	 * Built-in groups of related words. The first entry names the group.
	 * Groups marked as facets describe an attribute (price, hours…) rather
	 * than a subject, so they cannot justify a partial answer on their own.
	 *
	 * @var array<int,array{words:string[],facet:bool}>
	 */
	private static $default_groups = array(
		array(
			'facet'   => true,
			'words'   => array( 'price', 'prices', 'pricing', 'priced', 'cost', 'costs', 'fee', 'fees', 'rate', 'rates', 'charge', 'charges', 'how much', 'expensive', 'cheap', 'affordable', 'budget', 'tariff' ),
			// Amounts such as "$24", "24 €", "49 USD", "per month" also answer a price question.
			'pattern' => '/([$€£¥₹]\s?\d|\d\s?(€|£|usd|eur|gbp|inr|aud|cad)\b|\b(per|a|each) (month|year|hour|night|person)\b|\/(mo|month|yr|year)\b)/iu',
		),
		array(
			'facet' => false,
			'words' => array( 'security', 'secure', 'protect', 'protection', 'protected', 'safe', 'safety', 'attack', 'attacks', 'ddos', 'firewall', 'malware', 'hack', 'hacker', 'hackers', 'threat', 'threats' ),
		),
		array(
			'facet' => false,
			'words' => array( 'server', 'servers', 'hosting', 'host', 'hosted' ),
		),
		array(
			'facet' => false,
			'words' => array( 'vps', 'virtual private server', 'virtual server', 'cloud server' ),
		),
		array(
			'facet' => true,
			'words' => array( 'speed', 'fast', 'faster', 'performance', 'quick', 'quickly', 'load time', 'latency', 'slow' ),
		),
		array(
			'facet' => true,
			'words' => array( 'support', 'assistance', 'helpdesk', 'help desk', 'customer service' ),
		),
		array(
			'facet' => true,
			'words' => array( 'buy', 'purchase', 'order', 'ordering', 'checkout' ),
		),
		array(
			'facet' => true,
			'words' => array( 'shipping', 'ship', 'ships', 'shipped', 'delivery', 'deliver', 'delivered', 'dispatch', 'postage', 'courier' ),
		),
		array(
			'facet' => true,
			'words' => array( 'return', 'returns', 'refund', 'refunds', 'exchange', 'money back' ),
		),
		array(
			'facet' => true,
			'words' => array( 'hours', 'opening hours', 'open', 'opening', 'closing', 'business hours', 'opening times' ),
		),
		array(
			'facet' => true,
			'words' => array( 'location', 'locations', 'address', 'located', 'directions', 'office', 'offices' ),
		),
		array(
			'facet' => true,
			'words' => array( 'warranty', 'guarantee', 'guaranteed' ),
		),
		array(
			'facet' => true,
			'words' => array( 'advantage', 'advantages', 'benefit', 'benefits', 'pros', 'why choose', 'strength', 'strengths' ),
		),
		array(
			'facet' => true,
			'words' => array( 'feature', 'features', 'capability', 'capabilities', 'functionality' ),
		),
		array(
			'facet' => true,
			'words' => array( 'specification', 'specifications', 'specs', 'hardware', 'cpu', 'processor', 'cores', 'memory', 'ram', 'storage', 'disk', 'ssd', 'nvme', 'bandwidth', 'configuration' ),
		),
		array(
			'facet' => true,
			'words' => array( 'backup', 'backups', 'snapshot', 'snapshots', 'restore' ),
		),
		array(
			'facet' => false,
			'words' => array( 'migration', 'migrate', 'migrating', 'transfer', 'moving', 'move' ),
		),
		array(
			'facet' => false,
			'words' => array( 'email', 'e-mail', 'mail', 'mailbox', 'mailboxes', 'inbox' ),
		),
		array(
			'facet' => true,
			'words' => array( 'appointment', 'appointments', 'booking', 'book', 'reservation', 'reserve' ),
		),
		array(
			'facet' => true,
			'words' => array( 'cancel', 'cancellation', 'cancelling', 'canceling' ),
		),
		array(
			'facet' => true,
			'words' => array( 'payment', 'payments', 'pay', 'paying', 'billing', 'invoice', 'invoices', 'credit card', 'paypal' ),
		),
		array(
			'facet' => true,
			'words' => array( 'uptime', 'reliability', 'reliable', 'availability', 'sla', 'downtime', 'redundant', 'redundancy' ),
		),
		array(
			'facet' => true,
			'words' => array( 'managed', 'management', 'maintenance', 'maintain', 'administration', 'monitoring' ),
		),
		array(
			'facet' => false,
			'words' => array( 'data center', 'data centers', 'datacenter', 'datacenters', 'data centre', 'data centres', 'facility', 'facilities' ),
		),
		array(
			'facet' => true,
			'words' => array( 'install', 'installation', 'setup', 'set up', 'configure', 'onboarding' ),
		),
		array(
			'facet' => true,
			'words' => array( 'contract', 'commitment', 'term', 'terms' ),
		),
		array(
			'facet' => true,
			'words' => array( 'discount', 'discounts', 'coupon', 'coupons', 'promo', 'promotion', 'sale' ),
		),
		array(
			'facet' => false,
			'words' => array( 'shop', 'shops', 'store', 'stores', 'online shop', 'online store', 'ecommerce', 'e-commerce', 'webshop' ),
		),
		array(
			'facet' => false,
			'words' => array( 'staff', 'team', 'employees', 'engineers', 'experts', 'specialists' ),
		),
	);

	/**
	 * Cached lookup: stem → list of group indexes.
	 *
	 * @var array<string,int[]>|null
	 */
	private static $index = null;

	/**
	 * Cached groups (built-in, owner-defined and filtered).
	 *
	 * @var array|null
	 */
	private static $groups = null;

	/**
	 * Lowercase text with punctuation removed and single spaces.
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

	/**
	 * Words of a text, normalised.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function words( $text ) {
		$out = array();
		foreach ( preg_split( '/[^\p{L}\p{N}\']+/u', self::normalize( $text ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$word = trim( $word, "'" );
			if ( '' !== $word ) {
				$out[] = $word;
			}
		}
		return $out;
	}

	/**
	 * Light English stemmer: maps related word forms to one key
	 * (servers → server, hosting/hosted → host, protection → protect,
	 * security/secure → secur, pricing/prices → pric). Words in other
	 * languages pass through mostly unchanged and still match exactly.
	 *
	 * @param string $word Normalised word.
	 * @return string
	 */
	public static function stem( $word ) {
		$w = (string) $word;
		if ( "'s" === mb_substr( $w, -2 ) ) {
			$w = mb_substr( $w, 0, -2 );
		}
		if ( mb_strlen( $w ) <= 3 || ! preg_match( '/^[a-z]+$/', $w ) ) {
			return $w;
		}
		// Plurals.
		if ( preg_match( '/ies$/', $w ) && strlen( $w ) > 4 ) {
			$w = substr( $w, 0, -3 ) . 'y';
		} elseif ( ! preg_match( '/(ss|us|is)$/', $w ) ) { // Keep glass, status, analysis.
			if ( preg_match( '/(xes|ches|shes|sses|zes)$/', $w ) ) {
				$w = substr( $w, 0, -2 );
			} elseif ( 's' === substr( $w, -1 ) ) {
				$w = substr( $w, 0, -1 );
			}
		}
		// Derivational suffixes, longest first.
		$rules = array(
			'izations' => 'ize',
			'ization'  => 'ize',
			'ational'  => 'ate',
			'ations'   => 'ate',
			'ation'    => 'ate',
			'iveness'  => '',
			'fulness'  => '',
			'ments'    => '',
			'ment'     => '',
			'ness'     => '',
			'ities'    => '',
			'ity'      => '',
			'ions'     => '',
			'ion'      => '',
			'ive'      => '',
			'ingly'    => '',
			'edly'     => '',
			'ings'     => '',
			'ing'      => '',
			'ed'       => '',
			'ly'       => '',
			'er'       => '',
		);
		foreach ( $rules as $suffix => $replace ) {
			$len = strlen( $suffix );
			if ( strlen( $w ) - $len >= 3 && substr( $w, -$len ) === $suffix ) {
				// "-er" only for longer words (server → serv would hurt; keep it).
				if ( 'er' === $suffix ) {
					break;
				}
				$rest = substr( $w, 0, -$len );
				// Inflections need a vowel left ("string" stays) and keep "-eed" words ("speed", "need").
				if ( in_array( $suffix, array( 'ed', 'edly', 'ing', 'ings', 'ingly' ), true ) && ( ! preg_match( '/[aeiouy]/', $rest ) || ( 'e' === substr( $rest, -1 ) && 'ed' === $suffix ) ) ) {
					break;
				}
				$w = $rest . $replace;
				break;
			}
		}
		if ( strlen( $w ) > 3 && 'e' === substr( $w, -1 ) ) {
			$w = substr( $w, 0, -1 );
		}
		if ( strlen( $w ) > 3 && preg_match( '/([b-df-hj-np-tv-z])\1$/', $w ) && ! preg_match( '/(ll|ss|zz|ff)$/', $w ) ) {
			$w = substr( $w, 0, -1 );
		}
		return $w;
	}

	/**
	 * Stems of all words of a text, as a set (stem => true).
	 *
	 * @param string $text Text.
	 * @return array<string,bool>
	 */
	public static function stem_set( $text ) {
		$set = array();
		foreach ( self::words( $text ) as $word ) {
			$set[ self::stem( $word ) ] = true;
		}
		return $set;
	}

	/**
	 * All groups of related words: built-in, plus the owner's "Related words"
	 * setting, plus the "aicxa_synonyms" filter.
	 *
	 * @return array<int,array{words:string[],facet:bool,pattern:string}>
	 */
	public static function groups() {
		if ( null !== self::$groups ) {
			return self::$groups;
		}
		$groups = self::$default_groups;
		$custom = class_exists( 'AICXA_Settings' ) ? (string) AICXA_Settings::get( 'related_words' ) : '';
		foreach ( preg_split( '/\R/u', $custom ) as $line ) {
			$words = array_values( array_filter( array_map( array( __CLASS__, 'normalize' ), explode( ',', $line ) ) ) );
			if ( count( $words ) >= 2 ) {
				$groups[] = array(
					'facet' => false,
					'words' => array_slice( $words, 0, 30 ),
				);
			}
		}
		/**
		 * Filters the groups of related words used by the local website search.
		 *
		 * @param array $groups List of array( 'words' => string[], 'facet' => bool ).
		 */
		$groups       = (array) apply_filters( 'aicxa_synonyms', $groups );
		self::$groups = array();
		foreach ( $groups as $group ) {
			if ( is_array( $group ) && ! empty( $group['words'] ) && is_array( $group['words'] ) ) {
				self::$groups[] = array(
					'facet'   => ! empty( $group['facet'] ),
					'words'   => array_values( array_filter( array_map( array( __CLASS__, 'normalize' ), $group['words'] ) ) ),
					'pattern' => isset( $group['pattern'] ) && is_string( $group['pattern'] ) && false !== @preg_match( $group['pattern'], '' ) ? $group['pattern'] : '', // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- validates a filtered regex.
				);
			}
		}
		self::$index = null;
		return self::$groups;
	}

	/**
	 * Multi-word entries of all groups ("data center", "how much", the owner's
	 * own phrases), so a question can use them as one term.
	 *
	 * @return array<string,bool> Normalised phrase => true.
	 */
	public static function phrases() {
		$out = array();
		foreach ( self::groups() as $group ) {
			foreach ( $group['words'] as $word ) {
				$count = substr_count( $word, ' ' );
				if ( $count >= 1 && $count <= 2 ) {
					$out[ $word ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Clears cached groups (after settings change and in tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$groups = null;
		self::$index  = null;
	}

	/**
	 * Group indexes a word or phrase belongs to.
	 *
	 * @param string $term Normalised word or phrase.
	 * @return int[]
	 */
	private static function groups_of( $term ) {
		if ( null === self::$index ) {
			self::$index = array();
			foreach ( self::groups() as $i => $group ) {
				foreach ( $group['words'] as $word ) {
					self::$index[ self::key( $word ) ][] = $i;
				}
			}
		}
		$key = self::key( $term );
		return isset( self::$index[ $key ] ) ? array_values( array_unique( self::$index[ $key ] ) ) : array();
	}

	/**
	 * Lookup key of a word or phrase: the stems of its words.
	 *
	 * @param string $term Word or phrase.
	 * @return string
	 */
	public static function key( $term ) {
		return implode( ' ', array_map( array( __CLASS__, 'stem' ), self::words( $term ) ) );
	}

	/**
	 * Forms to look for when a visitor uses a word: the word itself (weight 1)
	 * and its related words (weight 0.75).
	 *
	 * @param string $term Normalised word or phrase.
	 * @return array{forms:array<int,array{key:string,weight:float,phrase:bool}>,facet:bool,patterns:string[],groups:int[]}
	 */
	public static function expand( $term ) {
		$own      = self::key( $term );
		$forms    = array(
			$own => array(
				'key'    => $own,
				'weight' => 1.0,
				'phrase' => false !== strpos( $own, ' ' ),
			),
		);
		$facet    = false;
		$patterns = array();
		$groups   = array();
		foreach ( self::groups_of( $term ) as $i ) {
			$group    = self::groups()[ $i ];
			$facet    = $facet || $group['facet'];
			$groups[] = $i;
			if ( '' !== $group['pattern'] ) {
				$patterns[] = $group['pattern'];
			}
			foreach ( $group['words'] as $word ) {
				$key = self::key( $word );
				if ( '' !== $key && ! isset( $forms[ $key ] ) ) {
					$forms[ $key ] = array(
						'key'    => $key,
						'weight' => 0.75,
						'phrase' => false !== strpos( $key, ' ' ),
					);
				}
			}
		}
		return array(
			'forms'    => array_values( $forms ),
			'facet'    => $facet,
			'patterns' => $patterns,
			'groups'   => $groups,
		);
	}

	/**
	 * Plain words (not stems) worth sending to a MySQL FULLTEXT search for a term.
	 *
	 * @param string $term Term.
	 * @return string[]
	 */
	public static function search_words( $term ) {
		$words = array();
		$all   = array( $term );
		foreach ( self::groups_of( $term ) as $i ) {
			foreach ( self::groups()[ $i ]['words'] as $word ) {
				$all[] = $word;
			}
		}
		// Phrases ("dedicated servers") are searched by their words.
		foreach ( $all as $entry ) {
			foreach ( explode( ' ', $entry ) as $word ) {
				if ( mb_strlen( $word ) >= 3 && ! in_array( $word, self::STOP, true ) ) {
					$words[] = $word;
				}
			}
		}
		foreach ( explode( ' ', $term ) as $word ) {
			$stem = self::stem( $word );
			if ( $stem !== $word && mb_strlen( $stem ) >= 3 ) {
				$words[] = $stem;
			}
		}
		return array_values( array_unique( $words ) );
	}

	/**
	 * Whether a stem set or normalised text contains a form.
	 *
	 * @param array{key:string,phrase:bool} $form     Form from expand().
	 * @param array<string,bool>            $stems    Stem set.
	 * @param string                        $stemmed  Space-joined stems of the text (for phrases).
	 * @return bool
	 */
	public static function has_form( array $form, array $stems, $stemmed ) {
		if ( $form['phrase'] ) {
			return false !== strpos( ' ' . $stemmed . ' ', ' ' . $form['key'] . ' ' );
		}
		if ( isset( $stems[ $form['key'] ] ) ) {
			return true;
		}
		// Compound words and longer forms: "webhosting", "securities".
		if ( mb_strlen( $form['key'] ) >= 5 ) {
			foreach ( $stems as $stem => $unused ) {
				if ( 0 === strpos( (string) $stem, $form['key'] ) && strlen( (string) $stem ) <= strlen( $form['key'] ) + 4 ) {
					return true;
				}
			}
		}
		return false;
	}
}
