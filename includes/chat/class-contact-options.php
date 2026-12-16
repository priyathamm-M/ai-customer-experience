<?php
/**
 * Public contact options shown in the chat: Contact Us page, business phone,
 * business email, free audit pages and other approved links.
 *
 * Values come from the "Contact options" settings only. Nothing here is
 * personal data: administrators enter public business details.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact options for replies and the welcome message.
 */
final class AICXA_Contact_Options {

	/** Maximum number of "Other approved links". */
	const MAX_EXTRA = 5;

	/**
	 * Request cache of the resolved Contact Us address.
	 *
	 * @var string|null
	 */
	private static $contact_url = null;

	/**
	 * Clears the request cache (tests, settings changes).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$contact_url = null;
	}

	/**
	 * Contact Us address: the setting, otherwise a published page at
	 * /contact-us/ or /contact/.
	 *
	 * @return string Empty when there is none.
	 */
	public static function contact_url() {
		if ( null !== self::$contact_url ) {
			return self::$contact_url;
		}
		$url = AICXA_Settings::absolute_url( (string) AICXA_Settings::get( 'contact_url', '' ) );
		if ( '' === $url ) {
			foreach ( array( 'contact-us', 'contact' ) as $path ) {
				$page = get_page_by_path( $path );
				if ( $page && 'publish' === $page->post_status && '' === (string) $page->post_password ) {
					$url = (string) get_permalink( $page );
					break;
				}
			}
		}
		self::$contact_url = $url;
		return $url;
	}

	/**
	 * tel: address for a phone number as entered.
	 *
	 * @param string $phone Phone number.
	 * @return string
	 */
	public static function tel( $phone ) {
		$digits = preg_replace( '/[^0-9+]/', '', (string) $phone );
		return '' === $digits ? '' : 'tel:' . $digits;
	}

	/**
	 * Contact options as chat actions.
	 *
	 * @param string $set "basic" (Contact Us, Call, Email) or "full" (also the
	 *                    audit pages and other approved links).
	 * @return array<int,array{title:string,url:string,kind:string}>
	 */
	public static function actions( $set = 'basic' ) {
		$s   = AICXA_Settings::all();
		$out = array();

		$contact = self::contact_url();
		if ( '' !== $contact ) {
			$out[] = array(
				'title' => __( 'Contact Us', 'ai-customer-experience' ),
				'url'   => $contact,
				'kind'  => 'contact',
			);
		}
		if ( '' !== (string) $s['business_phone'] ) {
			$out[] = array(
				/* translators: %s: business phone number. */
				'title' => sprintf( __( 'Call %s', 'ai-customer-experience' ), $s['business_phone'] ),
				'url'   => self::tel( $s['business_phone'] ),
				'kind'  => 'phone',
			);
		}
		if ( '' !== (string) $s['business_email'] ) {
			$out[] = array(
				/* translators: %s: business email address. */
				'title' => sprintf( __( 'Email %s', 'ai-customer-experience' ), $s['business_email'] ),
				'url'   => 'mailto:' . $s['business_email'],
				'kind'  => 'email',
			);
		}
		if ( 'full' === $set ) {
			if ( '' !== (string) $s['seo_audit_url'] ) {
				$out[] = array(
					'title' => __( 'Free SEO audit', 'ai-customer-experience' ),
					'url'   => AICXA_Settings::absolute_url( $s['seo_audit_url'] ),
					'kind'  => 'link',
				);
			}
			if ( '' !== (string) $s['ai_audit_url'] ) {
				$out[] = array(
					'title' => __( 'Free AI visibility audit', 'ai-customer-experience' ),
					'url'   => AICXA_Settings::absolute_url( $s['ai_audit_url'] ),
					'kind'  => 'link',
				);
			}
			foreach ( self::extra_links() as $link ) {
				$out[] = $link;
			}
		}

		/**
		 * Filters the contact options shown in the chat.
		 *
		 * @param array  $out Actions: title, url, kind.
		 * @param string $set "basic" or "full".
		 */
		return self::clean( (array) apply_filters( 'aicxa_contact_actions', $out, $set ) );
	}

	/**
	 * "Other approved links" setting, parsed.
	 *
	 * @return array<int,array{title:string,url:string,kind:string}>
	 */
	public static function extra_links() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) AICXA_Settings::get( 'extra_links', '' ) ) as $line ) {
			if ( false === strpos( $line, '|' ) ) {
				continue;
			}
			list( $label, $url ) = array_map( 'trim', explode( '|', $line, 2 ) );
			$url                 = AICXA_Settings::sanitize_field(
				$url,
				array(
					'type'    => 'url',
					'default' => '',
				)
			);
			if ( '' !== $label && '' !== $url ) {
				$out[] = array(
					'title' => $label,
					'url'   => AICXA_Settings::absolute_url( $url ),
					'kind'  => 'link',
				);
			}
			if ( count( $out ) >= self::MAX_EXTRA ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Validates actions: http(s), tel and mailto addresses only.
	 *
	 * @param array $actions Actions.
	 * @return array<int,array{title:string,url:string,kind:string}>
	 */
	public static function clean( array $actions ) {
		$out = array();
		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) || empty( $action['url'] ) ) {
				continue;
			}
			$url = esc_url_raw( (string) $action['url'], array( 'http', 'https', 'tel', 'mailto' ) );
			if ( '' === $url ) {
				continue;
			}
			$kind  = isset( $action['kind'] ) ? sanitize_key( $action['kind'] ) : 'link';
			$out[] = array(
				'title' => mb_substr( sanitize_text_field( isset( $action['title'] ) ? (string) $action['title'] : $url ), 0, 100 ),
				'url'   => $url,
				'kind'  => in_array( $kind, array( 'contact', 'phone', 'email', 'link', 'followup' ), true ) ? $kind : 'link',
			);
			if ( count( $out ) >= 10 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Replaces {contact_url}, {phone}, {email}, {seo_audit_url},
	 * {ai_audit_url}, {name} and {site} (the site address) in an administrator's
	 * reply text.
	 *
	 * @param string $text Reply text.
	 * @return string
	 */
	public static function expand( $text ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$s = AICXA_Settings::all();
		return strtr(
			$text,
			array(
				'{contact_url}'   => self::contact_url(),
				'{phone}'         => (string) $s['business_phone'],
				'{email}'         => (string) $s['business_email'],
				'{seo_audit_url}' => AICXA_Settings::absolute_url( $s['seo_audit_url'] ),
				'{ai_audit_url}'  => AICXA_Settings::absolute_url( $s['ai_audit_url'] ),
				'{name}'          => (string) $s['assistant_name'],
				'{site}'          => untrailingslashit( home_url() ),
			)
		);
	}
}
