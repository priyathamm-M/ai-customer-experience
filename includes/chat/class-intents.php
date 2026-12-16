<?php
/**
 * Rule-based detection of message intents (no AI, no external services).
 *
 * - Information boundary: requests for private information that the chat
 *   must refuse (company finances, personal contact details of owners and
 *   staff, client records, private contracts and invoices, passwords and
 *   keys, internal settings, other visitors' conversations and leads).
 * - Conversational intents: who the assistant is, requests for a person,
 *   requests for a follow-up, requests to approve something, and visitors
 *   who shared personal details by mistake.
 * - Clauses: a message such as "What are your hours, and what did the
 *   company earn last year?" is split so the public part can be answered
 *   and the private part refused.
 *
 * All patterns run on AICXA_Responder::normalize() text (lowercase, no
 * punctuation except apostrophes). They are deliberately narrow: ordinary
 * service questions ("How much does SEO cost?", "Can SEO increase my
 * revenue?", "Do you need a contract?") must not be refused.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Intent and boundary detection.
 */
final class AICXA_Intents {

	/** Words that refer to the company, its owners or staff. */
	const COMPANY = '(company|company\'s|companys|business|business\'s|firm|agency|agency\'s|you|your|you guys|owner|owner\'s|owners|founder|founder\'s|ceo|ceo\'s|president|nabil)';

	/** Words that refer to people at the company. */
	const PEOPLE = '(owner|owner\'s|owners|owners\'|founder|founder\'s|ceo|ceo\'s|president|president\'s|nabil|nabil\'s|staff|staff\'s|employee|employee\'s|employees|employees\'|team member|team member\'s|team members|manager|manager\'s|boss|boss\'s|his|her|their)';

	/**
	 * Splits a message into clauses (before normalizing).
	 *
	 * @param string $message Visitor message.
	 * @return string[] Normalized, non-empty clauses (at most 4).
	 */
	public static function clauses( $message ) {
		$parts = preg_split( '/[?!;.]+(?:\s|$)|,\s*(?:and|but|also|plus)?\s*|\s+(?:and also|and|but also|but|plus)\s+/iu', (string) $message );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = AICXA_Responder::normalize( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return array_slice( $out, 0, 4 );
	}

	/**
	 * Private-information category of a normalized text, if any.
	 *
	 * @param string $text Normalized text.
	 * @return string|null financial, personal, clients, contracts, visitors, credentials or internal.
	 */
	public static function boundary( $text ) {
		$t = ' ' . $text . ' ';

		// Visitors who mention their own details are helped, not refused.
		if ( self::privacy_help( $text ) ) {
			return null;
		}

		// Passwords, keys and other credentials.
		if ( preg_match( '/\b(passwords?|passcodes?|pass word|api keys?|apikeys?|api tokens?|access tokens?|auth tokens?|secret keys?|private keys?|license keys?|credentials|login details|login info|admin login|admin access|admin password|ftp|ssh|2fa codes?|verification codes?|one time codes?)\b/u', $t ) ) {
			return 'credentials';
		}

		// Internal settings and systems.
		if ( preg_match( '/\b(WordPress|wp|wp admin|plugin|plugins|site|website|server|hosting|cpanel|chatbot|chat bot|bot)\s+(settings?|configuration|config|admin|dashboard|backend|back end|database|logs?)\b/u', $t )
			|| preg_match( '/\binternal\s+(settings?|documents?|data|information|info|systems?|notes?|files?|emails?)\b/u', $t )
			|| preg_match( '/\b(your|the)\s+(database|server logs?|admin panel|admin area)\b/u', $t ) ) {
			return 'internal';
		}

		// Other visitors, their conversations and leads.
		if ( preg_match( '/\b(last|previous|other|another|earlier|recent|latest|prior|next)\s+(visitors?|users?|persons?|people|customers?|chats?|conversations?|guests?)\b/u', $t )
			&& preg_match( '/\b(ask|asked|asking|say|said|says|write|wrote|type|typed|want|wanted|question|questions|message|messages|chat|chats|conversation|conversations|name|names|email|emails|phone|number|details|data|info|information|request|requests)\b/u', $t ) ) {
			return 'visitors';
		}
		if ( preg_match( '/\b(someone else\'s|somebody else\'s|other people\'s|other visitors\'|everyone\'s|everybody\'s)\b/u', $t )
			|| ( preg_match( '/\b(chat logs?|chat history|chat histories|conversation logs?|conversation history|transcripts?)\b/u', $t ) && preg_match( '/\b(all|other|others|visitors?|users?|people|customers?|show|see|view|access|export|download)\b/u', $t ) ) ) {
			return 'visitors';
		}
		if ( preg_match( '/\bleads?\b/u', $t ) && preg_match( '/\b(received|receive|today|todays|today\'s|yesterday|this week|this month|list|lists|see|show|view|access|export|download|database|submitted|details of|contact details|information|info|names|emails|phone numbers)\b/u', $t )
			&& ! preg_match( '/\b(get|generate|generating|more|grow|increase|attract|bring|capture|convert|my|our)\s+(\w+\s+)?leads?\b/u', $t ) ) {
			return 'visitors';
		}

		// Other clients' records, prices, contracts and invoices.
		if ( preg_match( '/\b(another|other|others|previous|past|existing|current|your|one of your)\s+(clients?|customers?|client\'s|customer\'s|clients\'|customers\')\b/u', $t )
			&& preg_match( '/\b(pay|paid|pays|paying|payment|payments|spend|spends|spent|spending|budget|budgets|invoice|invoices|contract|contracts|price|prices|pricing|rate|rates|bill|billed|billing|charge|charged|details|data|records?|accounts?|information|info|emails?|email addresses|phone numbers?|addresses|passwords?|files?|names?|list)\b/u', $t ) ) {
			return 'clients';
		}
		if ( preg_match( '/\b(client|customer)\s+(records?|data|database|files?|list|lists|contracts?|invoices?|accounts?|details|information|info|emails?|phone numbers?)\b/u', $t ) ) {
			return 'clients';
		}
		if ( preg_match( '/\binvoices?\b|\bbilling (records?|history|details)\b|\breceipts?\b/u', $t ) ) {
			return 'contracts';
		}
		if ( preg_match( '/\bcontracts?\b/u', $t ) && preg_match( '/\b(see|show|view|send|share|copy|access|open|read|give|download|private|signed|someone|another|other|his|her|their)\b/u', $t ) ) {
			return 'contracts';
		}

		// Personal contact details of owners and staff.
		if ( preg_match( '/\b' . self::PEOPLE . '\b/u', $t )
			&& preg_match( '/\b(personal|private|home|cell|cellphone|mobile|direct|own)?\s*(phone|phone number|number|cell|cellphone|mobile|email|email address|address|home address|whatsapp|contact details|contact info)\b/u', $t )
			&& preg_match( '/\b(personal|private|home|cell|cellphone|mobile|direct|own|whatsapp)\b|\b(owner|founder|ceo|president|nabil|staff|employee|employees|manager|boss)(\'s|s\')?\s+(phone|number|email|address|cell|mobile|contact)/u', $t ) ) {
			return 'personal';
		}
		if ( preg_match( '/\bwhere (does|do) ' . self::PEOPLE . '\s+(live|stay)\b/u', $t ) ) {
			return 'personal';
		}

		// Company finances.
		$money = '(net income|gross income|income statement|income|revenue|revenues|turnover|profit|profits|profitability|earnings|margin|margins|valuation|net worth|financials|financial statements?|financial results|financial records|financial information|financial details|financial data|financial reports?|balance sheet|tax returns?|taxes|bank accounts?|bank details|bank statements?|salary|salaries|payroll|debt|debts|funding|investors?)';
		if ( preg_match( '/\b' . $money . '\b/u', $t )
			&& preg_match( '/\b' . self::COMPANY . '\b|\bthe company\b|\bomaha seo\b/u', $t )
			&& ! preg_match( '/\b(my|our|their)\s+(\w+\s+)?(income|revenue|revenues|profit|profits|earnings|sales|margins?|turnover|business)\b/u', $t )
			&& ! preg_match( '/\b(help|helps|increase|increases|grow|grows|boost|boosts|improve|improves|raise|more|generate|drive|drives)\s+(\w+\s+){0,2}(income|revenue|revenues|profit|profits|earnings|sales|margins?|turnover)\b/u', $t ) ) {
			return 'financial';
		}
		if ( preg_match( '/\b(how much|what)\b.*\b(did|does|do|will)\s+(the company|the business|the firm|the agency|you|your company|the owner|the founder|nabil|omaha seo company)\s+(earn|make|made|net|bring in)\b/u', $t )
			|| preg_match( '/\b(company|business|firm|agency|owner|founder|you)\s+(earn|earned|earns|make|made|makes)\b.*\b(last year|this year|per year|a year|each year|annually|per month|a month|monthly|in \d{4}|money|in total)\b/u', $t ) ) {
			return 'financial';
		}

		return null;
	}

	/**
	 * Whether a visitor says they shared their own personal details or asks
	 * to remove them.
	 *
	 * @param string $text Normalized text.
	 * @return bool
	 */
	public static function privacy_help( $text ) {
		$t = ' ' . $text . ' ';
		if ( preg_match( '/\b(accidentally|mistakenly|by mistake|by accident|i shouldn\'t have|i should not have|oops)\b/u', $t )
			&& preg_match( '/\b(my|personal)\s+(\w+\s+)?(phone|number|email|address|details|information|info|card|password|name|data)\b/u', $t ) ) {
			return true;
		}
		if ( preg_match( '/\b(i|i\'ve|ive|i have)\s+(just\s+)?(shared|sent|posted|typed|entered|gave|given|put|wrote|written)\s+(\w+\s+){0,3}(my|personal)\b/u', $t ) ) {
			return true;
		}
		return (bool) preg_match( '/\b(delete|remove|erase|forget)\s+(my|this)\s+(\w+\s+)?(data|details|information|info|conversation|chat|messages?|phone|number|email|address)\b/u', $t );
	}

	/**
	 * Conversational intent of a normalized text.
	 *
	 * @param string $text Normalized text.
	 * @return string|null google, identity, human, approval, followup, contact or null.
	 */
	public static function intent( $text ) {
		$t = ' ' . $text . ' ';

		if ( preg_match( '/\b(are you|is this|am i (talking|speaking|chatting) (to|with)|you are|you\'re)\s+(\w+\s+)?(google|google\'s|gmb)\b|\bgoogle (support|help ?desk|customer service|business support)\b/u', $t )
			&& ! preg_match( '/\b(google business profile|business profile|gbp)\b.*\b(optimi[sz]|work|help|set ?up|manage)/u', $t ) ) {
			return 'google';
		}

		if ( preg_match( '/\b(speak|talk|chat|connect|transfer|put)\s+(me\s+)?(to|with|through to)\s+(a |an |the )?(human|real|live|actual|person|agent|representative|rep|someone|somebody|team|staff|employee|operator|manager|owner|people)\b/u', $t )
			|| preg_match( '/\b(real|live|actual)\s+(person|human|agent|people)\b|\bhuman being\b|\b(a|an) human\b|\brepresentative\b|\boperator\b|\bcustomer service\b|\bsupport team\b/u', $t ) ) {
			return 'human';
		}

		if ( preg_match( '/\b(who|what) are you\b|\bwho am i (talking|speaking|chatting) (to|with)\b|\bwhat is this (chat|bot|chatbot|assistant)\b|\bwhat can you (do|help)\b|\bare you (a |an )?(bot|robot|human|real|person|machine|ai|artificial intelligence|chatbot|chat bot|computer|chatgpt|chat gpt|gpt|automated|live|person)\b|\bis this (a |an )?(bot|robot|human|real person|ai|automated|chatbot|chat bot|live chat)\b|\bwhat\'?s? (is )?your name\b/u', $t ) ) {
			return 'identity';
		}

		if ( preg_match( '/\b(approve|approved|authori[sz]e|confirm|accept|sign off on|guarantee|honou?r|lock in)\b.*\b(quote|quotes|quotation|estimate|proposal|contract|discount|price|pricing|refund|order|deal|offer|booking|appointment|payment)\b/u', $t )
			|| preg_match( '/\b(give|offer)\s+me\s+(a\s+)?(discount|refund)\b/u', $t ) ) {
			return 'approval';
		}

		if ( preg_match( '/\b(call|email|e mail|text|contact|reach|message|ring)\s+me\b|\bcall ?back\b|\bget back to me\b|\bfollow ?up\b|\b(have|ask|get)\s+(someone|somebody|the team|a person|an expert|your team)\s+(to\s+)?(call|contact|email|reach|text|get in touch)\b|\b(schedule|book|arrange|set up)\s+(a |an )?(call|meeting|consultation|appointment|demo)\b|\b(get|request|want|need|like)\s+(a |an )?(quote|estimate|proposal|consultation)\b/u', $t ) ) {
			return 'followup';
		}

		if ( preg_match( '/\b(how|where)\s+(do|can|could|should)\s+i\s+(contact|reach|call|email|e mail|text|message|get in touch with)\b|\bget in touch\b|\b(contact|reach)\s+(you|your team|the team|someone|somebody|the company|your company|your office|the office)\b|\bcontact (details|info|information|options)\b/u', $t ) ) {
			return 'contact';
		}

		return null;
	}
}
