<?php
/**
 * Conversations and their messages.
 *
 * Every conversation belongs to exactly one visitor. Public code paths only
 * load a conversation through for_visitor(), which checks that ownership.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conversation repository.
 */
final class AICXA_Conversations {

	const STATUSES = array( 'open', 'closed', 'archived' );

	const SENDERS = array( 'visitor', 'bot', 'system' );

	const MAX_MESSAGE_LENGTH = 1000;

	/**
	 * Conversations table.
	 *
	 * @return string
	 */
	private static function t() {
		return AICXA_Database::table( 'conversations' );
	}

	/**
	 * Messages table.
	 *
	 * @return string
	 */
	private static function m() {
		return AICXA_Database::table( 'messages' );
	}

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels() {
		return array(
			'open'     => __( 'Open', 'ai-customer-experience' ),
			'closed'   => __( 'Closed', 'ai-customer-experience' ),
			'archived' => __( 'Archived', 'ai-customer-experience' ),
		);
	}

	/**
	 * Sender labels (admin).
	 *
	 * @return array<string,string>
	 */
	public static function sender_labels() {
		return array(
			'visitor' => __( 'Visitor', 'ai-customer-experience' ),
			'bot'     => __( 'Automated reply', 'ai-customer-experience' ),
			'system'  => __( 'System', 'ai-customer-experience' ),
		);
	}

	/**
	 * Creates a conversation for a visitor.
	 *
	 * @param int   $visitor_id Visitor ID.
	 * @param array $context    page_url, page_title, channel.
	 * @return object|null
	 */
	public static function create( $visitor_id, array $context = array() ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$url = isset( $context['page_url'] ) ? AICXA_Visitors::clean_url( $context['page_url'] ) : '';
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t(),
			array(
				'conversation_uuid' => wp_generate_uuid4(),
				'visitor_id'        => (int) $visitor_id,
				'source_url'        => '' === $url ? null : $url,
				'source_url_hash'   => '' === $url ? '' : md5( $url ),
				'source_title'      => isset( $context['page_title'] ) ? mb_substr( sanitize_text_field( (string) $context['page_title'] ), 0, 255 ) : '',
				'channel'           => 'chat',
				'status'            => 'open',
				'message_count'     => 0,
				'started_at'        => $now,
				'created_at'        => $now,
				'updated_at'        => $now,
			)
		);
		if ( ! $ok ) {
			return null;
		}
		$id = (int) $wpdb->insert_id;
		AICXA_Activity::log( 'conversation_started', (int) $visitor_id, $id, $url );
		AICXA_Visitors::refresh_counts( (int) $visitor_id );
		return self::find( $id );
	}

	/**
	 * Conversation by ID (admin use).
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Conversation by UUID, only if it belongs to the visitor.
	 *
	 * @param string $uuid       Conversation UUID.
	 * @param int    $visitor_id Visitor ID that must own it.
	 * @return object|null
	 */
	public static function for_visitor( $uuid, $visitor_id ) {
		global $wpdb;
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', (string) $uuid ) ) {
			return null;
		}
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE conversation_uuid = %s AND visitor_id = %d", $uuid, $visitor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The visitor's most recent conversation that is not archived.
	 *
	 * @param int $visitor_id Visitor ID.
	 * @return object|null
	 */
	public static function latest_for_visitor( $visitor_id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE visitor_id = %d AND status <> 'archived' ORDER BY id DESC LIMIT 1", $visitor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Conversations of a visitor (admin).
	 *
	 * @param int $visitor_id Visitor ID.
	 * @return object[]
	 */
	public static function for_visitor_list( $visitor_id ) {
		global $wpdb;
		$t = self::t();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE visitor_id = %d ORDER BY id DESC", $visitor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Stores a message and updates counters. Reopens a closed conversation
	 * when the visitor writes again.
	 *
	 * @param object $conversation Conversation row.
	 * @param string $sender       visitor|bot|system.
	 * @param string $content      Plain text.
	 * @param string $type         text|contact|notice.
	 * @param array  $meta         Extra data (JSON).
	 * @return object|null Stored message.
	 */
	public static function add_message( $conversation, $sender, $content, $type = 'text', array $meta = array() ) {
		global $wpdb;
		if ( ! in_array( $sender, self::SENDERS, true ) ) {
			return null;
		}
		$content = (string) $content;
		$now     = current_time( 'mysql', true );
		$ok      = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::m(),
			array(
				'conversation_id' => (int) $conversation->id,
				'sender_type'     => $sender,
				'message_content' => $content,
				'message_type'    => sanitize_key( $type ),
				'provider'        => 'bot' === $sender ? 'local' : '',
				'metadata'        => $meta ? wp_json_encode( $meta ) : null,
				'created_at'      => $now,
			)
		);
		if ( ! $ok ) {
			return null;
		}
		$id     = (int) $wpdb->insert_id;
		$t      = self::t();
		$status = ( 'visitor' === $sender && 'closed' === $conversation->status ) ? 'open' : $conversation->status;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET message_count = message_count + 1, last_message_at = %s, updated_at = %s, status = %s, ended_at = IF(%s = 'open', NULL, ended_at) WHERE id = %d", $now, $now, $status, $status, $conversation->id ) );
		$conversation->status = $status;

		if ( 'visitor' === $sender ) {
			$v = AICXA_Database::table( 'visitors' );
			$wpdb->query( $wpdb->prepare( "UPDATE {$v} SET message_count = message_count + 1, last_seen = %s WHERE id = %d", $now, $conversation->visitor_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}

		$m = self::m();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$m} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Messages of a conversation in order.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $limit           Max messages (latest N, returned oldest first).
	 * @return object[]
	 */
	public static function messages( $conversation_id, $limit = 500 ) {
		global $wpdb;
		$m    = self::m();
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$m} WHERE conversation_id = %d ORDER BY id DESC LIMIT %d", $conversation_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return array_reverse( $rows );
	}

	/**
	 * Changes the status.
	 *
	 * @param int[]  $ids    Conversation IDs.
	 * @param string $status open|closed|archived.
	 * @return int Rows changed.
	 */
	public static function set_status( array $ids, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$n   = 0;
		$now = current_time( 'mysql', true );
		$t   = self::t();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$n += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s, ended_at = IF(%s = 'open', NULL, COALESCE(ended_at, %s)), updated_at = %s WHERE id IN ({$in}) AND status <> %s", $status, $status, $now, $now, $status ) );
		}
		return $n;
	}

	/**
	 * Deletes conversations with their messages, activity and notes.
	 *
	 * @param int[] $ids Conversation IDs.
	 * @return int Conversations deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids      = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$n        = 0;
		$visitors = array();
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$in       = implode( ',', $chunk );
			$t        = self::t();
			$visitors = array_merge( $visitors, (array) $wpdb->get_col( "SELECT DISTINCT visitor_id FROM {$t} WHERE id IN ({$in})" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( 'DELETE FROM ' . self::m() . " WHERE conversation_id IN ({$in})" );
			$wpdb->query( 'DELETE FROM ' . AICXA_Database::table( 'activity' ) . " WHERE conversation_id IN ({$in})" );
			$wpdb->query( 'DELETE FROM ' . AICXA_Database::table( 'notes' ) . " WHERE object_type = 'conversation' AND object_id IN ({$in})" );
			$n += (int) $wpdb->query( "DELETE FROM {$t} WHERE id IN ({$in})" );
			// phpcs:enable
		}
		foreach ( array_unique( array_map( 'intval', $visitors ) ) as $visitor_id ) {
			AICXA_Visitors::refresh_counts( $visitor_id );
		}
		return $n;
	}

	/**
	 * IDs of conversations whose last activity is older than a cutoff.
	 *
	 * @param string $field   last_message_at|started_at.
	 * @param string $cutoff  UTC datetime.
	 * @param string $status  Optional status the conversation must have.
	 * @param int    $limit   Max IDs.
	 * @return int[]
	 */
	public static function ids_older_than( $field, $cutoff, $status = '', $limit = 500 ) {
		global $wpdb;
		$t     = self::t();
		$field = 'started_at' === $field ? 'started_at' : 'COALESCE(last_message_at, started_at)';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( '' !== $status ) {
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE {$field} < %s AND status = %s ORDER BY id ASC LIMIT %d", $cutoff, $status, $limit ) ) );
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE {$field} < %s ORDER BY id ASC LIMIT %d", $cutoff, $limit ) ) );
		// phpcs:enable
	}

	/**
	 * Filtered, paged conversation list for the admin.
	 *
	 * @param array $args search, status, lead (''|leads|anonymous), visitor_id, date_from, date_to,
	 *                    orderby (last_message_at|started_at|message_count), order, page, per_page.
	 * @return array{items:object[],total:int,pages:int,page:int,per_page:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$t    = self::t();
		$v    = AICXA_Database::table( 'visitors' );
		$m    = self::m();
		$args = wp_parse_args(
			$args,
			array(
				'search'     => '',
				'status'     => '',
				'lead'       => '',
				'visitor_id' => 0,
				'date_from'  => '',
				'date_to'    => '',
				'orderby'    => 'last_message_at',
				'order'      => 'desc',
				'page'       => 1,
				'per_page'   => 20,
			)
		);

		$where = array( '1=1' );
		$vals  = array();
		if ( in_array( $args['status'], self::STATUSES, true ) ) {
			$where[] = 'c.status = %s';
			$vals[]  = $args['status'];
		} elseif ( 'active' === $args['status'] ) {
			$where[] = "c.status <> 'archived'";
		}
		if ( 'leads' === $args['lead'] ) {
			$where[] = "v.lead_status <> ''";
		} elseif ( 'anonymous' === $args['lead'] ) {
			$where[] = "(v.lead_status = '' OR v.lead_status IS NULL)";
		}
		if ( (int) $args['visitor_id'] ) {
			$where[] = 'c.visitor_id = %d';
			$vals[]  = (int) $args['visitor_id'];
		}
		foreach ( AICXA_Visitors::date_bounds( $args['date_from'], $args['date_to'] ) as $op => $value ) {
			$where[] = "c.started_at {$op} %s";
			$vals[]  = $value;
		}
		$search = trim( (string) $args['search'] );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = "(v.name LIKE %s OR v.email LIKE %s OR c.source_title LIKE %s OR c.conversation_uuid = %s OR EXISTS (SELECT 1 FROM {$m} sm WHERE sm.conversation_id = c.id AND sm.message_content LIKE %s))";
			array_push( $vals, $like, $like, $like, $search, $like );
		}

		$orderby_map = array(
			'last_message_at' => 'COALESCE(c.last_message_at, c.started_at)',
			'started_at'      => 'c.started_at',
			'message_count'   => 'c.message_count',
		);
		$orderby     = isset( $orderby_map[ $args['orderby'] ] ) ? $orderby_map[ $args['orderby'] ] : $orderby_map['last_message_at'];
		$order       = 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page    = max( 1, min( 100, (int) $args['per_page'] ) );
		$page        = max( 1, (int) $args['page'] );
		$where_sql   = implode( ' AND ', $where );
		$from        = "{$t} c LEFT JOIN {$v} v ON v.id = c.visitor_id";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$count_sql = "SELECT COUNT(*) FROM {$from} WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $vals ? $wpdb->prepare( $count_sql, $vals ) : $count_sql );
		$list_sql  = "SELECT c.*, v.name, v.email, v.lead_status, v.visitor_uuid,
			(SELECT fm.message_content FROM {$m} fm WHERE fm.conversation_id = c.id AND fm.sender_type = 'visitor' ORDER BY fm.id ASC LIMIT 1) AS first_message
			FROM {$from} WHERE {$where_sql} ORDER BY {$orderby} {$order}, c.id {$order} LIMIT %d OFFSET %d";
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
}
