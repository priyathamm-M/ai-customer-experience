<?php
/**
 * CSV exports of visitors, leads, conversations, messages and knowledge-base records.
 *
 * - Requires the aicxa_export capability and a nonce (admin-post, POST only).
 * - Rows are streamed in batches of 500 by ID, so large exports do not load
 *   everything into memory.
 * - Values that a spreadsheet could interpret as a formula (=, +, -, @, tab,
 *   carriage return) are prefixed with an apostrophe (CSV injection protection).
 * - Contact details (name, email, phone, company) are only included when the
 *   administrator ticks "Include contact details".
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV exporter.
 */
final class AICXA_Export {

	const BATCH = 500;

	/**
	 * Registers the download handler.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_aicxa_export', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Export types.
	 *
	 * @return array<string,array{label:string,description:string,contact:bool}>
	 */
	public static function types() {
		return array(
			'visitors'      => array(
				'label'       => __( 'Visitors', 'ai-customer-experience' ),
				'description' => __( 'Everyone who opened the chat in the period (by first visit).', 'ai-customer-experience' ),
				'contact'     => true,
			),
			'leads'         => array(
				'label'       => __( 'Leads', 'ai-customer-experience' ),
				'description' => __( 'Visitors with a lead status (by the date they became a lead).', 'ai-customer-experience' ),
				'contact'     => true,
			),
			'conversations' => array(
				'label'       => __( 'Conversations', 'ai-customer-experience' ),
				'description' => __( 'One row per conversation (by start date).', 'ai-customer-experience' ),
				'contact'     => true,
			),
			'messages'      => array(
				'label'       => __( 'Messages', 'ai-customer-experience' ),
				'description' => __( 'Every message with its conversation and visitor (by message date).', 'ai-customer-experience' ),
				'contact'     => true,
			),
			'knowledge'     => array(
				'label'       => __( 'Knowledge Base records', 'ai-customer-experience' ),
				'description' => __( 'Indexed content: title, type, URL, status and the text in use (date filter not applied).', 'ai-customer-experience' ),
				'contact'     => false,
			),
		);
	}

	/**
	 * Streams the requested CSV file.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! current_user_can( AICXA_Capabilities::EXPORT ) ) {
			wp_die( esc_html__( 'You do not have permission to export data.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_export' );

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		if ( ! array_key_exists( $type, self::types() ) ) {
			wp_die( esc_html__( 'Unknown export type.', 'ai-customer-experience' ), 400 );
		}
		$args = array(
			'from'        => isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '',
			'to'          => isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '',
			'lead_status' => isset( $_POST['lead_status'] ) ? sanitize_key( wp_unslash( $_POST['lead_status'] ) ) : '',
			'contact'     => ! empty( $_POST['contact'] ),
		);

		$filename = sprintf( 'ai-customer-experience-%s-%s.csv', $type, wp_date( 'Y-m-d' ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		// Large exports may take a while; the output is streamed.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for spreadsheet apps.
		self::write( $out, $type, $args );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Writes all rows of an export to a stream.
	 *
	 * @param resource $out  Stream.
	 * @param string   $type Export type.
	 * @param array    $args from, to, lead_status, contact.
	 * @return int Rows written (excluding the header).
	 */
	public static function write( $out, $type, array $args ) {
		$contact = ! empty( $args['contact'] );
		$columns = self::columns( $type, $contact );
		self::put( $out, array_values( $columns ) );
		$rows = 0;
		$last = 0;
		do {
			$batch = self::batch( $type, $args, $last );
			$count = count( $batch );
			foreach ( $batch as $row ) {
				$last = (int) $row['_id'];
				$line = array();
				foreach ( array_keys( $columns ) as $key ) {
					$line[] = isset( $row[ $key ] ) ? $row[ $key ] : '';
				}
				self::put( $out, $line );
				++$rows;
			}
			if ( function_exists( 'flush' ) ) {
				flush();
			}
		} while ( self::BATCH === $count );
		return $rows;
	}

	/**
	 * Column keys and headings.
	 *
	 * @param string $type    Export type.
	 * @param bool   $contact Include contact details.
	 * @return array<string,string>
	 */
	public static function columns( $type, $contact ) {
		$visitor_contact = $contact ? array(
			'name'    => __( 'Name', 'ai-customer-experience' ),
			'email'   => __( 'Email', 'ai-customer-experience' ),
			'phone'   => __( 'Phone', 'ai-customer-experience' ),
			'company' => __( 'Company', 'ai-customer-experience' ),
		) : array();

		switch ( $type ) {
			case 'visitors':
			case 'leads':
				return array_merge(
					array( 'id' => __( 'Visitor ID', 'ai-customer-experience' ) ),
					$visitor_contact,
					array(
						'lead_status'        => __( 'Lead status', 'ai-customer-experience' ),
						'lead_source'        => __( 'Lead source', 'ai-customer-experience' ),
						'lead_at'            => __( 'Became a lead (UTC)', 'ai-customer-experience' ),
						'visitor_status'     => __( 'Chat access', 'ai-customer-experience' ),
						'conversation_count' => __( 'Conversations', 'ai-customer-experience' ),
						'message_count'      => __( 'Messages sent', 'ai-customer-experience' ),
						'page_views'         => __( 'Pages viewed', 'ai-customer-experience' ),
						'device_type'        => __( 'Device', 'ai-customer-experience' ),
						'first_page_url'     => __( 'First page', 'ai-customer-experience' ),
						'last_page_url'      => __( 'Last page', 'ai-customer-experience' ),
						'first_seen'         => __( 'First visit (UTC)', 'ai-customer-experience' ),
						'last_seen'          => __( 'Last visit (UTC)', 'ai-customer-experience' ),
						'consent_at'         => __( 'Consent given (UTC)', 'ai-customer-experience' ),
					)
				);
			case 'conversations':
				return array_merge(
					array(
						'conversation_uuid' => __( 'Conversation', 'ai-customer-experience' ),
						'visitor_id'        => __( 'Visitor ID', 'ai-customer-experience' ),
					),
					$contact ? array(
						'name'  => __( 'Visitor name', 'ai-customer-experience' ),
						'email' => __( 'Visitor email', 'ai-customer-experience' ),
						'phone' => __( 'Visitor phone', 'ai-customer-experience' ),
					) : array(),
					array(
						'lead_status'     => __( 'Lead status', 'ai-customer-experience' ),
						'status'          => __( 'Status', 'ai-customer-experience' ),
						'message_count'   => __( 'Messages', 'ai-customer-experience' ),
						'source_title'    => __( 'Started on page', 'ai-customer-experience' ),
						'source_url'      => __( 'Page URL', 'ai-customer-experience' ),
						'started_at'      => __( 'Started (UTC)', 'ai-customer-experience' ),
						'last_message_at' => __( 'Last message (UTC)', 'ai-customer-experience' ),
						'ended_at'        => __( 'Ended (UTC)', 'ai-customer-experience' ),
					)
				);
			case 'messages':
				return array_merge(
					array(
						'id'                => __( 'Message ID', 'ai-customer-experience' ),
						'conversation_uuid' => __( 'Conversation', 'ai-customer-experience' ),
						'visitor_id'        => __( 'Visitor ID', 'ai-customer-experience' ),
					),
					$contact ? array(
						'name'  => __( 'Visitor name', 'ai-customer-experience' ),
						'email' => __( 'Visitor email', 'ai-customer-experience' ),
					) : array(),
					array(
						'sender_type'     => __( 'Sender', 'ai-customer-experience' ),
						'message_type'    => __( 'Type', 'ai-customer-experience' ),
						'reply_source'    => __( 'Reply source', 'ai-customer-experience' ),
						'message_content' => __( 'Message', 'ai-customer-experience' ),
						'created_at'      => __( 'Sent (UTC)', 'ai-customer-experience' ),
					)
				);
			case 'knowledge':
				return array(
					'id'              => __( 'Record ID', 'ai-customer-experience' ),
					'post_id'         => __( 'WordPress ID', 'ai-customer-experience' ),
					'post_type'       => __( 'Content type', 'ai-customer-experience' ),
					'title'           => __( 'Title', 'ai-customer-experience' ),
					'source_url'      => __( 'URL', 'ai-customer-experience' ),
					'sku'             => __( 'SKU', 'ai-customer-experience' ),
					'source_status'   => __( 'Post status', 'ai-customer-experience' ),
					'indexing_status' => __( 'Indexing status', 'ai-customer-experience' ),
					'included'        => __( 'Included', 'ai-customer-experience' ),
					'manually_edited' => __( 'Manually edited', 'ai-customer-experience' ),
					'word_count'      => __( 'Words', 'ai-customer-experience' ),
					'source_modified' => __( 'Last modified (UTC)', 'ai-customer-experience' ),
					'last_indexed'    => __( 'Last indexed (UTC)', 'ai-customer-experience' ),
					'content'         => __( 'Text in use', 'ai-customer-experience' ),
				);
		}
		return array();
	}

	/**
	 * One batch of rows after a given ID.
	 *
	 * @param string $type Export type.
	 * @param array  $args Filters.
	 * @param int    $after Last ID written.
	 * @return array[] Rows with a "_id" key used for paging.
	 */
	private static function batch( $type, array $args, $after ) {
		global $wpdb;
		$t      = AICXA_Database::tables();
		$bounds = AICXA_Visitors::date_bounds( isset( $args['from'] ) ? $args['from'] : '', isset( $args['to'] ) ? $args['to'] : '' );
		$where  = array();
		$vals   = array();
		$date   = '';

		switch ( $type ) {
			case 'visitors':
				$date = 'first_seen';
				$sql  = "SELECT id AS _id, v.* FROM {$t['visitors']} v WHERE id > %d";
				break;
			case 'leads':
				$date    = 'lead_at';
				$sql     = "SELECT id AS _id, v.* FROM {$t['visitors']} v WHERE id > %d AND lead_status <> ''";
				$allowed = AICXA_Analytics::LEAD_STATUSES;
				if ( ! empty( $args['lead_status'] ) && in_array( $args['lead_status'], $allowed, true ) ) {
					$where[] = 'lead_status = %s';
					$vals[]  = $args['lead_status'];
				}
				break;
			case 'conversations':
				$date = 'c.started_at';
				$sql  = "SELECT c.id AS _id, c.*, v.name, v.email, v.phone, v.lead_status FROM {$t['conversations']} c LEFT JOIN {$t['visitors']} v ON v.id = c.visitor_id WHERE c.id > %d";
				break;
			case 'messages':
				$date = 'm.created_at';
				$sql  = "SELECT m.id AS _id, m.*, c.conversation_uuid, c.visitor_id, v.name, v.email FROM {$t['messages']} m LEFT JOIN {$t['conversations']} c ON c.id = m.conversation_id LEFT JOIN {$t['visitors']} v ON v.id = c.visitor_id WHERE m.id > %d";
				break;
			case 'knowledge':
				$sql = "SELECT id AS _id, id, post_id, post_type, COALESCE(NULLIF(manual_title,''), title) AS title, source_url, sku, source_status, indexing_status, is_excluded, has_override, word_count, source_modified, last_indexed, COALESCE(NULLIF(manual_content,''), extracted_content) AS content FROM {$t['knowledge']} WHERE id > %d";
				break;
			default:
				return array();
		}

		if ( $date ) {
			foreach ( $bounds as $op => $value ) {
				$where[] = "{$date} {$op} %s";
				$vals[]  = $value;
			}
		}
		$id_col = 'messages' === $type ? 'm.id' : ( 'conversations' === $type ? 'c.id' : 'id' );
		$sql   .= ( $where ? ' AND ' . implode( ' AND ', $where ) : '' ) . " ORDER BY {$id_col} ASC LIMIT %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- built from constants; values are placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( (int) $after ), $vals, array( self::BATCH ) ) ), ARRAY_A );

		foreach ( $rows as &$row ) {
			if ( 'messages' === $type ) {
				$meta                = ! empty( $row['metadata'] ) ? json_decode( $row['metadata'], true ) : array();
				$row['reply_source'] = is_array( $meta ) && isset( $meta['source'] ) ? $meta['source'] : '';
			}
			if ( 'knowledge' === $type ) {
				$row['included']        = (int) $row['is_excluded'] ? 'no' : 'yes';
				$row['manually_edited'] = (int) $row['has_override'] ? 'yes' : 'no';
			}
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Writes one CSV line with formula-injection protection.
	 *
	 * @param resource $out    Stream.
	 * @param array    $fields Values.
	 * @return void
	 */
	private static function put( $out, array $fields ) {
		$clean = array();
		foreach ( $fields as $value ) {
			$clean[] = self::cell( $value );
		}
		fputcsv( $out, $clean, ',', '"', '' );
	}

	/**
	 * Neutralizes values that spreadsheets would run as formulas.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function cell( $value ) {
		$value = null === $value ? '' : (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}
}
