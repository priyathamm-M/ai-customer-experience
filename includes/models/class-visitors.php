<?php
/**
 * Visitors and leads.
 *
 * Definitions used throughout the plugin:
 * - Visitor: anyone who opens or uses the chat widget. A visitor record is
 *   created only when the widget is opened, never for ordinary page views.
 * - Lead: a visitor who submitted contact details through the chat contact
 *   form, or whom an administrator assigned a lead status. lead_status is
 *   empty for every other visitor; visitors are never classified automatically.
 * - Qualified / Converted: set manually by an administrator.
 *
 * Identity: each visitor gets a random UUID and a separate random 256-bit
 * secret token. Only a SHA-256 hash of the token is stored. Every public
 * request must present both; the UUID alone grants nothing.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visitor repository.
 */
final class AICXA_Visitors {

	const STATUSES = array( 'active', 'blocked' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function t() {
		return AICXA_Database::table( 'visitors' );
	}

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql', true );
	}

	/**
	 * Visitor status labels.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			'active'  => __( 'Active', 'ai-customer-experience' ),
			'blocked' => __( 'Blocked', 'ai-customer-experience' ),
		);
	}

	/**
	 * Lead source labels.
	 *
	 * @return array<string,string>
	 */
	public static function lead_source_labels() {
		return array(
			'contact_form' => __( 'Chat contact form', 'ai-customer-experience' ),
			'pre_chat'     => __( 'Details form before chatting', 'ai-customer-experience' ),
			'manual'       => __( 'Assigned by an administrator', 'ai-customer-experience' ),
		);
	}

	/**
	 * Hash of a visitor token.
	 *
	 * @param string $token Plain token.
	 * @return string
	 */
	public static function hash_token( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Creates an anonymous visitor.
	 *
	 * @param array $context page_url, device_type.
	 * @return array{0:object,1:string}|WP_Error Visitor row and plain token (returned once).
	 */
	public static function create( array $context = array() ) {
		global $wpdb;

		$token = bin2hex( random_bytes( 32 ) );
		$now   = self::now();
		$url   = isset( $context['page_url'] ) ? self::clean_url( $context['page_url'] ) : '';
		$row   = array(
			'visitor_uuid'   => wp_generate_uuid4(),
			'token_hash'     => self::hash_token( $token ),
			'lead_status'    => '',
			'visitor_status' => 'active',
			'first_page_url' => $url,
			'last_page_url'  => $url,
			'page_views'     => 0,
			'device_type'    => self::clean_device( isset( $context['device_type'] ) ? $context['device_type'] : '' ),
			'first_seen'     => $now,
			'last_seen'      => $now,
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		if ( ! $wpdb->insert( self::t(), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new WP_Error( 'aicxa_db', __( 'The chat is temporarily unavailable.', 'ai-customer-experience' ) );
		}

		$visitor = self::find( (int) $wpdb->insert_id );
		AICXA_Activity::log( 'visitor_created', (int) $visitor->id, 0, $url );

		return array( $visitor, $token );
	}

	/**
	 * Returns the visitor when the UUID and token match, otherwise null.
	 *
	 * @param string $uuid  Visitor UUID.
	 * @param string $token Plain token.
	 * @return object|null
	 */
	public static function authenticate( $uuid, $token ) {
		$uuid  = (string) $uuid;
		$token = (string) $token;
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', $uuid ) || ! preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			return null;
		}
		$visitor = self::find_by_uuid( $uuid );
		if ( ! $visitor || ! hash_equals( (string) $visitor->token_hash, self::hash_token( $token ) ) ) {
			return null;
		}
		return $visitor;
	}

	/**
	 * Visitor by ID.
	 *
	 * @param int $id Visitor ID.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Visitor by UUID.
	 *
	 * @param string $uuid UUID.
	 * @return object|null
	 */
	public static function find_by_uuid( $uuid ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE visitor_uuid = %s", $uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Visitors with a given email address.
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	public static function find_by_email( $email ) {
		global $wpdb;
		$t = self::t();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s ORDER BY id ASC", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Records that a known visitor is on a page (page view or chat activity).
	 *
	 * @param int    $id        Visitor ID.
	 * @param string $page_url  Page URL.
	 * @param bool   $page_view Whether this is a new page view.
	 * @return void
	 */
	public static function touch( $id, $page_url = '', $page_view = false ) {
		global $wpdb;
		$t   = self::t();
		$url = self::clean_url( $page_url );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( '' !== $url ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET last_seen = %s, last_page_url = %s, page_views = page_views + %d WHERE id = %d", self::now(), $url, $page_view ? 1 : 0, $id ) );
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET last_seen = %s WHERE id = %d", self::now(), $id ) );
		}
		// phpcs:enable
	}

	/**
	 * Updates contact fields (only the keys given).
	 *
	 * @param int   $id     Visitor ID.
	 * @param array $fields name, email, phone, company.
	 * @return bool
	 */
	public static function update_contact( $id, array $fields ) {
		global $wpdb;
		$data = array();
		foreach ( array( 'name', 'email', 'phone', 'company' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$value        = self::clean_contact( $key, $fields[ $key ] );
				$data[ $key ] = '' === $value ? null : $value;
			}
		}
		if ( ! $data ) {
			return false;
		}
		$data['updated_at'] = self::now();
		return false !== $wpdb->update( self::t(), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Sanitizes one contact field.
	 *
	 * @param string $key   Field.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public static function clean_contact( $key, $value ) {
		$value = trim( (string) $value );
		switch ( $key ) {
			case 'email':
				$value = sanitize_email( $value );
				return is_email( $value ) ? mb_substr( $value, 0, 191 ) : '';
			case 'phone':
				$value = preg_replace( '/[^0-9+().\-\s]/', '', $value );
				return mb_substr( trim( preg_replace( '/\s+/', ' ', $value ) ), 0, 50 );
			default:
				return mb_substr( sanitize_text_field( $value ), 0, 191 );
		}
	}

	/**
	 * Validates the details a visitor enters before chatting: a full name, and
	 * an email address or a phone number (or both). Values are checked as typed;
	 * nothing is silently changed into a different address or number.
	 *
	 * @param mixed $name  Name.
	 * @param mixed $email Email address.
	 * @param mixed $phone Phone number.
	 * @return array{0:array{name:string,email:string,phone:string},1:array<string,string>} Clean values and errors by field.
	 */
	public static function validate_details( $name, $email, $phone ) {
		$errors = array();
		$name   = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $name ) ) );
		$email  = trim( (string) $email );
		$phone  = trim( preg_replace( '/\s+/u', ' ', (string) $phone ) );

		$length = mb_strlen( $name );
		if ( '' === $name ) {
			$errors['name'] = __( 'Please enter your full name.', 'ai-customer-experience' );
		} elseif ( $length < 2 || $length > 100 || ! preg_match( '/^[\p{L}\p{M}][\p{L}\p{M} .\'’,-]*$/u', $name ) ) {
			$errors['name'] = __( 'Please enter your name using letters only (2 to 100 characters).', 'ai-customer-experience' );
		}

		if ( '' !== $email && ( mb_strlen( $email ) > 100 || ! is_email( $email ) || sanitize_email( $email ) !== $email ) ) {
			$errors['email'] = __( 'Please enter a valid email address, for example name@example.com.', 'ai-customer-experience' );
		}

		if ( '' !== $phone ) {
			$digits = strlen( preg_replace( '/\D/', '', $phone ) );
			if ( mb_strlen( $phone ) > 30 || ! preg_match( '/^\+?[0-9][0-9 ().-]*$/', $phone ) || $digits < 7 || $digits > 15 ) {
				$errors['phone'] = __( 'Please enter a valid phone number (7 to 15 digits; spaces, dashes, brackets and a leading + are allowed).', 'ai-customer-experience' );
			}
		}

		if ( '' === $email && '' === $phone ) {
			$message         = __( 'Please enter an email address or a phone number.', 'ai-customer-experience' );
			$errors['email'] = $message;
			$errors['phone'] = $message;
		}

		return array(
			array(
				'name'  => isset( $errors['name'] ) ? '' : $name,
				'email' => isset( $errors['email'] ) ? '' : $email,
				'phone' => isset( $errors['phone'] ) ? '' : $phone,
			),
			$errors,
		);
	}

	/**
	 * Whether a visitor has given the details asked for before chatting:
	 * a name, and an email address or a phone number.
	 *
	 * @param object|null $visitor Visitor row.
	 * @return bool
	 */
	public static function has_details( $visitor ) {
		return $visitor && '' !== trim( (string) $visitor->name ) && ( '' !== trim( (string) $visitor->email ) || '' !== trim( (string) $visitor->phone ) );
	}

	/**
	 * Records the consent time.
	 *
	 * @param int $id Visitor ID.
	 * @return void
	 */
	public static function record_consent( $id ) {
		global $wpdb;
		$wpdb->update( self::t(), array( 'consent_at' => self::now() ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Makes a visitor a new lead, once. Atomic: of two simultaneous requests
	 * for the same visitor, only one succeeds, so a lead is created (and the
	 * notification email sent) only once.
	 *
	 * @param int    $id     Visitor ID.
	 * @param string $source Lead source key.
	 * @return bool True when this call made the visitor a lead.
	 */
	public static function claim_lead( $id, $source ) {
		global $wpdb;
		$now    = self::now();
		$source = array_key_exists( $source, self::lead_source_labels() ) ? $source : 'manual';
		$t      = self::t();
		$done   = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE {$t} SET lead_status = 'new', lead_status_at = %s, lead_at = COALESCE(lead_at, %s), lead_source = IF(lead_source = '', %s, lead_source), updated_at = %s WHERE id = %d AND lead_status = ''", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				$now,
				$source,
				$now,
				(int) $id
			)
		);
		if ( 1 !== (int) $done ) {
			return false;
		}
		AICXA_Activity::log(
			'lead_status',
			(int) $id,
			0,
			'',
			array(
				'from' => '',
				'to'   => 'new',
				'user' => 0,
			)
		);
		return true;
	}

	/**
	 * Sets the lead status.
	 *
	 * '' removes lead status (the visitor is no longer a lead). The first time a
	 * visitor gets a status, lead_at and lead_source are recorded.
	 *
	 * @param int    $id     Visitor ID.
	 * @param string $status Lead status or ''.
	 * @param string $source contact_form|manual.
	 * @param int    $user   Acting user ID (0 for the visitor).
	 * @return bool Whether the status changed.
	 */
	public static function set_lead_status( $id, $status, $source = 'manual', $user = 0 ) {
		global $wpdb;
		$visitor = self::find( $id );
		if ( ! $visitor ) {
			return false;
		}
		$status = (string) $status;
		if ( '' !== $status && ! in_array( $status, AICXA_Analytics::LEAD_STATUSES, true ) ) {
			return false;
		}
		if ( $status === (string) $visitor->lead_status ) {
			return false;
		}

		$now  = self::now();
		$data = array(
			'lead_status'    => $status,
			'lead_status_at' => '' === $status ? null : $now,
			'updated_at'     => $now,
		);
		if ( '' !== $status && empty( $visitor->lead_at ) ) {
			$data['lead_at']     = $now;
			$data['lead_source'] = array_key_exists( $source, self::lead_source_labels() ) ? $source : 'manual';
		}
		if ( '' === $status ) {
			$data['lead_at']     = null;
			$data['lead_source'] = '';
		}
		$wpdb->update( self::t(), $data, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		AICXA_Activity::log(
			'lead_status',
			(int) $id,
			0,
			'',
			array(
				'from' => (string) $visitor->lead_status,
				'to'   => $status,
				'user' => (int) $user,
			)
		);
		return true;
	}

	/**
	 * Sets the visitor status (active or blocked).
	 *
	 * @param int    $id     Visitor ID.
	 * @param string $status Status.
	 * @return bool
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		return (bool) $wpdb->update(
			self::t(),
			array(
				'visitor_status' => $status,
				'updated_at'     => self::now(),
			),
			array( 'id' => (int) $id )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Refreshes the stored conversation and message counters.
	 *
	 * @param int $id Visitor ID.
	 * @return void
	 */
	public static function refresh_counts( $id ) {
		global $wpdb;
		$t = self::t();
		$c = AICXA_Database::table( 'conversations' );
		$m = AICXA_Database::table( 'messages' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET conversation_count = (SELECT COUNT(*) FROM {$c} WHERE visitor_id = %d), message_count = (SELECT COUNT(*) FROM {$m} mm INNER JOIN {$c} cc ON cc.id = mm.conversation_id WHERE cc.visitor_id = %d AND mm.sender_type = 'visitor') WHERE id = %d", $id, $id, $id ) );
	}

	/**
	 * Deletes visitors with their conversations, messages, activity and notes.
	 *
	 * @param int[] $ids Visitor IDs.
	 * @return int Visitors deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$n   = 0;
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$in    = implode( ',', $chunk );
			$convs = $wpdb->get_col( 'SELECT id FROM ' . AICXA_Database::table( 'conversations' ) . " WHERE visitor_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- $in is a list of absint() IDs.
			if ( $convs ) {
				AICXA_Conversations::delete( array_map( 'intval', $convs ) );
			}
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( 'DELETE FROM ' . AICXA_Database::table( 'activity' ) . " WHERE visitor_id IN ({$in})" );
			$wpdb->query( 'DELETE FROM ' . AICXA_Database::table( 'notes' ) . " WHERE object_type = 'visitor' AND object_id IN ({$in})" );
			$n += (int) $wpdb->query( 'DELETE FROM ' . self::t() . " WHERE id IN ({$in})" );
			// phpcs:enable
		}
		return $n;
	}

	/**
	 * Display name: contact name, email, or "Visitor #ID".
	 *
	 * @param object $visitor Visitor row.
	 * @return string
	 */
	public static function display_name( $visitor ) {
		if ( ! empty( $visitor->name ) ) {
			return (string) $visitor->name;
		}
		if ( ! empty( $visitor->email ) ) {
			return (string) $visitor->email;
		}
		/* translators: %d: visitor ID. */
		return sprintf( __( 'Visitor #%d', 'ai-customer-experience' ), (int) $visitor->id );
	}

	/**
	 * Filtered, paged visitor list.
	 *
	 * @param array $args search, view (all|leads|anonymous), lead_status, visitor_status,
	 *                    date_field (first_seen|last_seen|lead_at), date_from, date_to (Y-m-d, site time),
	 *                    orderby, order, page, per_page.
	 * @return array{items:object[],total:int,pages:int,page:int,per_page:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$t     = self::t();
		$args  = wp_parse_args(
			$args,
			array(
				'search'         => '',
				'view'           => 'all',
				'lead_status'    => '',
				'visitor_status' => '',
				'date_field'     => 'last_seen',
				'date_from'      => '',
				'date_to'        => '',
				'orderby'        => 'last_seen',
				'order'          => 'desc',
				'page'           => 1,
				'per_page'       => 20,
			)
		);
		$where = array( '1=1' );
		$vals  = array();

		if ( 'leads' === $args['view'] ) {
			$where[] = "lead_status <> ''";
		} elseif ( 'anonymous' === $args['view'] ) {
			$where[] = "lead_status = ''";
		}
		if ( in_array( $args['lead_status'], AICXA_Analytics::LEAD_STATUSES, true ) ) {
			$where[] = 'lead_status = %s';
			$vals[]  = $args['lead_status'];
		}
		if ( in_array( $args['visitor_status'], self::STATUSES, true ) ) {
			$where[] = 'visitor_status = %s';
			$vals[]  = $args['visitor_status'];
		}
		$search = trim( (string) $args['search'] );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR company LIKE %s OR visitor_uuid = %s OR id = %d)';
			array_push( $vals, $like, $like, $like, $like, $search, absint( ltrim( $search, '#' ) ) );
		}
		$date_field = in_array( $args['date_field'], array( 'first_seen', 'last_seen', 'lead_at' ), true ) ? $args['date_field'] : 'last_seen';
		foreach ( self::date_bounds( $args['date_from'], $args['date_to'] ) as $op => $value ) {
			$where[] = "{$date_field} {$op} %s";
			$vals[]  = $value;
		}

		$orderby_map = array(
			'last_seen'     => 'last_seen',
			'first_seen'    => 'first_seen',
			'name'          => 'COALESCE(NULLIF(name,\'\'), NULLIF(email,\'\'), \'~\')',
			'lead_at'       => 'lead_at',
			'conversations' => 'conversation_count',
		);
		$orderby     = isset( $orderby_map[ $args['orderby'] ] ) ? $orderby_map[ $args['orderby'] ] : 'last_seen';
		$order       = 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page    = max( 1, min( 100, (int) $args['per_page'] ) );
		$page        = max( 1, (int) $args['page'] );
		$where_sql   = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $count_sql, $vals ) : $count_sql );
		$list_sql  = "SELECT id, visitor_uuid, name, email, phone, company, lead_status, lead_source, lead_at, visitor_status, conversation_count, message_count, page_views, device_type, first_page_url, last_page_url, first_seen, last_seen, consent_at FROM {$t} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";
		$items     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $vals, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable

		return array(
			'items'    => (array) $items,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $per_page ),
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Converts site-time Y-m-d bounds to UTC datetime comparisons.
	 *
	 * @param string $from Y-m-d or ''.
	 * @param string $to   Y-m-d or ''.
	 * @return array<string,string> operator => UTC datetime.
	 */
	public static function date_bounds( $from, $to ) {
		$out = array();
		$tz  = wp_timezone();
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from ) ) {
			$d = date_create_immutable( $from . ' 00:00:00', $tz );
			if ( $d ) {
				$out['>='] = $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $to ) ) {
			$d = date_create_immutable( $to . ' 00:00:00', $tz );
			if ( $d ) {
				$out['<'] = $d->modify( '+1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}
		return $out;
	}

	/**
	 * Sanitizes a page URL (same-site http/https only, no fragments), max 2000 chars.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function clean_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$hosts = array_unique(
			array(
				strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ),
			)
		);
		// Page URLs are reported by the browser; anything not on this site is discarded.
		if ( ! in_array( $host, $hosts, true ) ) {
			return '';
		}
		$url = preg_replace( '/#.*$/', '', $url );
		return mb_substr( $url, 0, 2000 );
	}

	/**
	 * Allowed device type.
	 *
	 * @param string $type Raw.
	 * @return string mobile|desktop|''.
	 */
	public static function clean_device( $type ) {
		return in_array( $type, array( 'mobile', 'desktop' ), true ) ? $type : '';
	}
}
