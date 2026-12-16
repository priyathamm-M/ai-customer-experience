<?php
/**
 * Detection of possible personal or secret information in website passages
 * (1.4.0). A passage with a match is excluded from public chat answers until
 * an administrator approves it. Approval clears only this check: excluded,
 * private, unpublished content and every other rule still apply.
 *
 * Detected: email addresses and phone numbers other than the configured public
 * business ones (and the administrator's allow-list), payment card numbers
 * (Luhn check), IBANs (mod-97 check) and API-key-like strings.
 * Only pattern names are stored, never the matched values.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal-information detector.
 */
final class AICXA_Pii {

	/** Option holding approvals: chunk hash => {user, time, kid}. */
	const OPTION_APPROVALS = 'aicxa_pii_approvals';

	/**
	 * Request cache of allowed values.
	 *
	 * @var array{emails:array<string,bool>,domains:array<string,bool>,phones:array<string,bool>}|null
	 */
	private static $allow = null;

	/**
	 * Clears request caches.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$allow = null;
	}

	/**
	 * Human-readable names of the patterns.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'email'  => __( 'email address', 'ai-customer-experience' ),
			'phone'  => __( 'phone number', 'ai-customer-experience' ),
			'card'   => __( 'payment card number', 'ai-customer-experience' ),
			'iban'   => __( 'bank account number (IBAN)', 'ai-customer-experience' ),
			'secret' => __( 'API key or password-like string', 'ai-customer-experience' ),
		);
	}

	/**
	 * Allowed public values: business email and phone (Contact Options) and the
	 * administrator's allow-list (one email, domain or phone per line).
	 *
	 * @return array
	 */
	private static function allow() {
		if ( null === self::$allow ) {
			$s           = AICXA_Settings::all();
			self::$allow = array(
				'emails'  => array(),
				'domains' => array(),
				'phones'  => array(),
			);
			$entries     = array_merge( array( (string) $s['business_email'], (string) $s['business_phone'] ), preg_split( '/[\r\n,]+/', (string) $s['pii_allowlist'] ) );
			foreach ( $entries as $entry ) {
				$entry = strtolower( trim( $entry ) );
				if ( '' === $entry ) {
					continue;
				}
				if ( false !== strpos( $entry, '@' ) ) {
					if ( '@' === $entry[0] ) {
						self::$allow['domains'][ substr( $entry, 1 ) ] = true;
					} else {
						self::$allow['emails'][ $entry ] = true;
					}
				} elseif ( preg_match( '/^\+?[0-9 ().-]+$/', $entry ) ) {
					$digits = preg_replace( '/\D/', '', $entry );
					if ( strlen( $digits ) >= 7 ) {
						self::$allow['phones'][ substr( $digits, -10 ) ] = true;
					}
				}
			}
		}
		return self::$allow;
	}

	/**
	 * Pattern names found in a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function scan( $text ) {
		$text  = (string) $text;
		$found = array();
		$allow = self::allow();

		if ( preg_match_all( '/[A-Z0-9._%+-]+@([A-Z0-9-]+\.)+[A-Z]{2,}/i', $text, $m ) ) {
			foreach ( $m[0] as $email ) {
				$email  = strtolower( $email );
				$domain = substr( $email, strpos( $email, '@' ) + 1 );
				if ( ! isset( $allow['emails'][ $email ] ) && ! isset( $allow['domains'][ $domain ] ) && ! preg_match( '/(^|\.)(example\.(com|org|net)|example)$/', $domain ) ) {
					$found['email'] = true;
					break;
				}
			}
		}

		if ( preg_match_all( '/(?<![\w.])\+?\(?\d[\d\s().-]{8,18}\d(?!\w|\.\d)/', $text, $m ) ) {
			foreach ( $m[0] as $number ) {
				$digits = preg_replace( '/\D/', '', $number );
				$len    = strlen( $digits );
				if ( $len >= 13 && $len <= 19 && self::luhn( $digits ) ) {
					$found['card'] = true;
					continue;
				}
				if ( $len >= 10 && $len <= 15 && preg_match( '/[\s().-]/', trim( $number ) ) && ! preg_match( '/^(19|20)\d\d\s?[-–]\s?(19|20)\d\d$/', trim( $number ) ) && ! isset( $allow['phones'][ substr( $digits, -10 ) ] ) && ! preg_match( '/555\D?01\d\d$/', $number ) ) {
					$found['phone'] = true;
				}
			}
		}

		if ( preg_match_all( '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,3})?\b/', $text, $m ) ) {
			foreach ( $m[0] as $iban ) {
				if ( self::iban( str_replace( ' ', '', $iban ) ) ) {
					$found['iban'] = true;
					break;
				}
			}
		}

		if ( preg_match( '/\b(?:sk|pk|rk)_(?:live|test)_[A-Za-z0-9]{16,}\b|\bAKIA[0-9A-Z]{16}\b|\bgh[pousr]_[A-Za-z0-9]{30,}\b|\bAIza[0-9A-Za-z_-]{35}\b|\bxox[abpr]-[A-Za-z0-9-]{20,}\b/', $text )
			|| preg_match( '/\b(?:password|passwd|api[ _-]?key|secret|token)\s*[:=]\s*\S{6,}/i', $text ) ) {
			$found['secret'] = true;
		}

		return array_keys( $found );
	}

	/**
	 * Luhn checksum.
	 *
	 * @param string $digits Digits.
	 * @return bool
	 */
	public static function luhn( $digits ) {
		$sum = 0;
		$alt = false;
		for ( $i = strlen( $digits ) - 1; $i >= 0; $i-- ) {
			$n = (int) $digits[ $i ];
			if ( $alt ) {
				$n *= 2;
				if ( $n > 9 ) {
					$n -= 9;
				}
			}
			$sum += $n;
			$alt  = ! $alt;
		}
		return 0 === $sum % 10 && ! preg_match( '/^(\d)\1+$/', $digits );
	}

	/**
	 * IBAN mod-97 check.
	 *
	 * @param string $iban IBAN without spaces.
	 * @return bool
	 */
	public static function iban( $iban ) {
		$iban = strtoupper( $iban );
		if ( strlen( $iban ) < 15 || strlen( $iban ) > 34 ) {
			return false;
		}
		$moved = substr( $iban, 4 ) . substr( $iban, 0, 4 );
		$num   = '';
		foreach ( str_split( $moved ) as $ch ) {
			$num .= ctype_alpha( $ch ) ? (string) ( ord( $ch ) - 55 ) : $ch;
		}
		$rem = 0;
		foreach ( str_split( $num, 7 ) as $part ) {
			$rem = (int) ( $rem . $part ) % 97;
		}
		return 1 === $rem;
	}

	/**
	 * Approvals.
	 *
	 * @return array<string,array{user:int,time:int,kid:int}>
	 */
	public static function approvals() {
		$value = get_option( self::OPTION_APPROVALS, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Whether a passage (by content hash) is approved.
	 *
	 * @param string $hash Chunk hash.
	 * @return bool
	 */
	public static function approved( $hash ) {
		return '' !== (string) $hash && isset( self::approvals()[ $hash ] );
	}

	/**
	 * Approves or revokes a passage. The search index row is updated at once.
	 *
	 * @param int  $chunk_id Chunk ID.
	 * @param bool $approve  Approve (true) or revoke.
	 * @return bool
	 */
	public static function set_approval( $chunk_id, $approve ) {
		global $wpdb;
		$c   = AICXA_Database::table( 'knowledge_chunks' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, knowledge_id, chunk_hash FROM {$c} WHERE id = %d", $chunk_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $row || '' === (string) $row->chunk_hash ) {
			return false;
		}
		$all = self::approvals();
		if ( $approve ) {
			$all[ $row->chunk_hash ] = array(
				'user' => get_current_user_id(),
				'time' => time(),
				'kid'  => (int) $row->knowledge_id,
			);
		} else {
			unset( $all[ $row->chunk_hash ] );
		}
		update_option( self::OPTION_APPROVALS, $all, false );
		$s = AICXA_Database::table( 'search_index' );
		if ( AICXA_Database::table_exists( $s ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$s} SET pii_flag = %d WHERE chunk_id = %d AND pii_flag > 0", $approve ? 2 : 1, $chunk_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		return true;
	}
}
