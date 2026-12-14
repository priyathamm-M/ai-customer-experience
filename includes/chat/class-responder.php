<?php
/**
 * Local automated replies (no AI, no external services).
 *
 * Order of evaluation for a visitor message:
 * 1. Predefined replies configured by the site owner (keyword → reply).
 * 2. Built-in replies for greetings, thanks and requests to be contacted.
 * 3. Keyword search of the website's knowledge base: quotes the best matching
 *    passage with a link to its page (only published, included, indexed content).
 * 4. The configured fallback reply.
 * Optionally, up to three related pages from the same keyword search are added
 * as "Website search results".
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
		$reply    = null;

		$predefined = self::match_predefined( $message, (string) $settings['predefined_replies'] );
		if ( null !== $predefined ) {
			$reply = array(
				'text'         => $predefined,
				'source'       => 'predefined',
				'links'        => array(),
				'show_contact' => false,
			);
		}

		if ( null === $reply ) {
			$reply = self::builtin( $message, $contact );
		}

		$search = null;
		if ( null === $reply || 'contact' !== $reply['source'] ) {
			if ( ! empty( $settings['kb_answers'] ) || ! empty( $settings['related_pages_search'] ) ) {
				$search = self::search( $message );
			}
		}

		if ( null === $reply && $search && ! empty( $settings['kb_answers'] ) && $search['best'] ) {
			$best  = $search['best'];
			$reply = array(
				'text'         => sprintf(
					/* translators: 1: page title, 2: passage from the page. */
					__( 'From our page "%1$s": %2$s', 'ai-customer-experience' ),
					$best['title'],
					$best['snippet']
				),
				'source'       => 'knowledge',
				'links'        => array(
					array(
						'title' => $best['title'],
						'url'   => $best['url'],
					),
				),
				'show_contact' => false,
			);
		}

		if ( null === $reply ) {
			$reply = array(
				'text'         => (string) $settings['fallback_reply'],
				'source'       => 'fallback',
				'links'        => array(),
				'show_contact' => $contact,
			);
		}

		if ( $search && ! empty( $settings['related_pages_search'] ) && $search['related'] ) {
			$known = wp_list_pluck( $reply['links'], 'url' );
			foreach ( $search['related'] as $link ) {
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
		 * @param array  $reply   text, source, links (title, url), show_contact.
		 * @param string $message Visitor message.
		 * @param array  $context visitor, conversation.
		 */
		$reply = (array) apply_filters( 'aicxa_chat_reply', $reply, $message, $context );

		$reply['text']         = mb_substr( sanitize_textarea_field( isset( $reply['text'] ) ? (string) $reply['text'] : '' ), 0, 2000 );
		$reply['source']       = isset( $reply['source'] ) ? sanitize_key( $reply['source'] ) : 'local';
		$reply['show_contact'] = $contact && ! empty( $reply['show_contact'] );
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
		$reply['links'] = array_slice( $links, 0, 3 );
		return $reply;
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
		$haystack = ' ' . self::normalize( $message ) . ' ';
		foreach ( self::parse_rules( $rules ) as $rule ) {
			foreach ( $rule['keywords'] as $keyword ) {
				if ( false !== strpos( $haystack, ' ' . $keyword . ' ' ) ) {
					return $rule['reply'];
				}
			}
		}
		return null;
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
		$text  = ' ' . self::normalize( $message ) . ' ';
		$words = str_word_count( trim( $text ) );

		$contact_phrases = array( 'contact', 'call me', 'call back', 'callback', 'phone number', 'email address', 'speak to', 'talk to', 'speak with', 'talk with', 'human', 'real person', 'agent', 'representative', 'get in touch', 'quote', 'reach you' );
		foreach ( $contact_phrases as $phrase ) {
			if ( false !== strpos( $text, ' ' . $phrase . ' ' ) ) {
				return array(
					'text'         => $contact
						? __( 'You can leave your contact details with the form below and the team will get back to you.', 'ai-customer-experience' )
						: (string) AICXA_Settings::get( 'fallback_reply' ),
					'source'       => 'contact',
					'links'        => array(),
					'show_contact' => $contact,
				);
			}
		}

		if ( $words <= 4 && preg_match( '/^ (hi|hello|hey|hiya|good (morning|afternoon|evening)|greetings)\b/', $text ) ) {
			return array(
				'text'         => __( 'Hello! Ask a question about our website, products or services. These are automated replies; you can also leave your details for the team.', 'ai-customer-experience' ),
				'source'       => 'greeting',
				'links'        => array(),
				'show_contact' => false,
			);
		}

		if ( $words <= 5 && preg_match( '/\b(thanks|thank you|thx|cheers)\b/', $text ) ) {
			return array(
				'text'         => __( 'You are welcome!', 'ai-customer-experience' ),
				'source'       => 'thanks',
				'links'        => array(),
				'show_contact' => false,
			);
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
