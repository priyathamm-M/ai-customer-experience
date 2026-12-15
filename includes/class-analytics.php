<?php
/**
 * Locally calculated statistics.
 *
 * Every figure is a query against the plugin's own tables. There are no
 * placeholder or sample numbers anywhere.
 *
 * Lead definition: a visitor becomes a lead when lead_status is not empty.
 * Anonymous chat users have an empty status; it is set to "new" when they
 * submit contact details in the chat or when an admin assigns a status.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Statistics service.
 */
final class AICXA_Analytics {

	const LEAD_STATUSES = array( 'new', 'qualified', 'contacted', 'converted', 'closed' );

	/**
	 * Translated lead status labels.
	 *
	 * @return array<string,string>
	 */
	public static function lead_status_labels() {
		return array(
			'new'       => __( 'New', 'ai-customer-experience' ),
			'qualified' => __( 'Qualified', 'ai-customer-experience' ),
			'contacted' => __( 'Contacted', 'ai-customer-experience' ),
			'converted' => __( 'Converted', 'ai-customer-experience' ),
			'closed'    => __( 'Closed', 'ai-customer-experience' ),
		);
	}

	/**
	 * Translated indexing status labels.
	 *
	 * @return array<string,string>
	 */
	public static function indexing_status_labels() {
		return array(
			'indexed'     => __( 'Indexed', 'ai-customer-experience' ),
			'pending'     => __( 'Pending', 'ai-customer-experience' ),
			'processing'  => __( 'Processing', 'ai-customer-experience' ),
			'stale'       => __( 'Needs reindex', 'ai-customer-experience' ),
			'failed'      => __( 'Failed', 'ai-customer-experience' ),
			'unavailable' => __( 'Unavailable', 'ai-customer-experience' ),
			'excluded'    => __( 'Excluded', 'ai-customer-experience' ),
		);
	}

	/**
	 * Dashboard overview figures.
	 *
	 * @return array<string,mixed>
	 */
	public static function overview() {
		global $wpdb;

		$t = AICXA_Database::tables();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$visitors      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['visitors']}" );
		$conversations = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['conversations']}" );
		$messages      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['messages']}" );

		$lead_rows = $wpdb->get_results( "SELECT lead_status, COUNT(*) AS c FROM {$t['visitors']} WHERE lead_status <> '' GROUP BY lead_status", ARRAY_A );

		$index_rows = $wpdb->get_results( "SELECT IF(is_excluded = 1, 'excluded', indexing_status) AS indexing_status, COUNT(*) AS c FROM {$t['knowledge']} GROUP BY 1", ARRAY_A );

		$indexed_products = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['knowledge']} WHERE indexing_status = 'indexed' AND is_excluded = 0 AND post_type = 'product'" );
		$indexed_pages    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['knowledge']} WHERE indexing_status = 'indexed' AND is_excluded = 0 AND post_type <> 'product'" );
		$last_indexed     = $wpdb->get_var( "SELECT MAX(last_indexed) FROM {$t['knowledge']}" );
		// phpcs:enable

		$leads = array_fill_keys( self::LEAD_STATUSES, 0 );
		foreach ( (array) $lead_rows as $row ) {
			if ( isset( $leads[ $row['lead_status'] ] ) ) {
				$leads[ $row['lead_status'] ] = (int) $row['c'];
			}
		}

		$indexing = array_fill_keys( array_keys( self::indexing_status_labels() ), 0 );
		foreach ( (array) $index_rows as $row ) {
			if ( isset( $indexing[ $row['indexing_status'] ] ) ) {
				$indexing[ $row['indexing_status'] ] = (int) $row['c'];
			}
		}

		return array(
			'visitors'         => $visitors,
			'conversations'    => $conversations,
			'messages'         => $messages,
			'leads_total'      => array_sum( $leads ),
			'leads'            => $leads,
			'indexed_pages'    => $indexed_pages,
			'indexed_products' => $indexed_products,
			'indexing'         => $indexing,
			'knowledge_total'  => array_sum( $indexing ),
			'last_indexed'     => $last_indexed ? $last_indexed : '',
		);
	}

	/**
	 * Conversations per status (all time).
	 *
	 * @return array<string,int>
	 */
	public static function conversation_status_counts() {
		global $wpdb;
		$t    = AICXA_Database::table( 'conversations' );
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$t} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array_fill_keys( AICXA_Conversations::STATUSES, 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['status'] ] ) ) {
				$out[ $row['status'] ] = (int) $row['c'];
			}
		}
		return $out;
	}

	/**
	 * Normalized date range in site time.
	 *
	 * @param string $range 7|30|90|365|custom.
	 * @param string $from  Y-m-d (custom).
	 * @param string $to    Y-m-d (custom).
	 * @return array{from:string,to:string,days:int,range:string} Inclusive Y-m-d bounds.
	 */
	public static function date_range( $range, $from = '', $to = '' ) {
		$tz    = wp_timezone();
		$today = new DateTimeImmutable( 'now', $tz );
		if ( 'custom' === $range && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $to ) ) {
			$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $tz );
			$end   = DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $tz );
			if ( $start && $end ) {
				if ( $start > $end ) {
					list( $start, $end ) = array( $end, $start );
				}
				$days = (int) $start->diff( $end )->days + 1;
				if ( $days > 731 ) {
					$start = $end->modify( '-730 days' );
					$days  = 731;
				}
				return array(
					'from'  => $start->format( 'Y-m-d' ),
					'to'    => $end->format( 'Y-m-d' ),
					'days'  => $days,
					'range' => 'custom',
				);
			}
		}
		$days = in_array( (int) $range, array( 7, 30, 90, 365 ), true ) ? (int) $range : 30;
		return array(
			'from'  => $today->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ),
			'to'    => $today->format( 'Y-m-d' ),
			'days'  => $days,
			'range' => (string) $days,
		);
	}

	/**
	 * Statistics for a date range (site time, inclusive).
	 *
	 * Daily buckets use the site's current UTC offset.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<string,mixed>
	 */
	public static function range( $from, $to ) {
		global $wpdb;
		$t      = AICXA_Database::tables();
		$bounds = AICXA_Visitors::date_bounds( $from, $to );
		$start  = isset( $bounds['>='] ) ? $bounds['>='] : '1970-01-01 00:00:00';
		$end    = isset( $bounds['<'] ) ? $bounds['<'] : '2999-01-01 00:00:00';
		$offset = (int) wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out = array(
			'visitors'         => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['visitors']} WHERE first_seen >= %s AND first_seen < %s", $start, $end ) ),
			'conversations'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['conversations']} WHERE started_at >= %s AND started_at < %s", $start, $end ) ),
			'visitor_messages' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['messages']} WHERE sender_type = 'visitor' AND created_at >= %s AND created_at < %s", $start, $end ) ),
			'bot_messages'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['messages']} WHERE sender_type <> 'visitor' AND created_at >= %s AND created_at < %s", $start, $end ) ),
			'leads'            => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['visitors']} WHERE lead_at >= %s AND lead_at < %s", $start, $end ) ),
			'details_forms'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['activity']} WHERE activity_type = 'details_submitted' AND created_at >= %s AND created_at < %s", $start, $end ) ),
			'contact_forms'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['activity']} WHERE activity_type = 'contact_submitted' AND created_at >= %s AND created_at < %s", $start, $end ) ),
			'page_views'       => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['activity']} WHERE activity_type = 'page_view' AND created_at >= %s AND created_at < %s", $start, $end ) ),
		);

		$daily_rows = array(
			'conversations' => $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(started_at, INTERVAL %d SECOND)) AS d, COUNT(*) AS c FROM {$t['conversations']} WHERE started_at >= %s AND started_at < %s GROUP BY d", $offset, $start, $end ), ARRAY_A ),
			'messages'      => $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, COUNT(*) AS c FROM {$t['messages']} WHERE sender_type = 'visitor' AND created_at >= %s AND created_at < %s GROUP BY d", $offset, $start, $end ), ARRAY_A ),
			'leads'         => $wpdb->get_results( $wpdb->prepare( "SELECT DATE(DATE_ADD(lead_at, INTERVAL %d SECOND)) AS d, COUNT(*) AS c FROM {$t['visitors']} WHERE lead_at >= %s AND lead_at < %s GROUP BY d", $offset, $start, $end ), ARRAY_A ),
		);

		$top_pages = $wpdb->get_results( $wpdb->prepare( "SELECT source_url, MAX(source_title) AS title, COUNT(*) AS c FROM {$t['conversations']} WHERE started_at >= %s AND started_at < %s AND source_url_hash <> '' GROUP BY source_url_hash, source_url ORDER BY c DESC LIMIT 10", $start, $end ), ARRAY_A );

		$sources = array();
		foreach ( array( 'knowledge', 'predefined', 'fallback', 'contact', 'greeting', 'thanks' ) as $source ) {
			$sources[ $source ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['messages']} WHERE sender_type = 'bot' AND message_type = 'text' AND created_at >= %s AND created_at < %s AND metadata LIKE %s", $start, $end, '%"source":"' . $source . '"%' ) );
		}
		// phpcs:enable

		// Fill every day of the range so the chart has no gaps.
		$days = array();
		$cur  = DateTimeImmutable::createFromFormat( '!Y-m-d', $from, wp_timezone() );
		$last = DateTimeImmutable::createFromFormat( '!Y-m-d', $to, wp_timezone() );
		while ( $cur && $last && $cur <= $last ) {
			$days[ $cur->format( 'Y-m-d' ) ] = array(
				'conversations' => 0,
				'messages'      => 0,
				'leads'         => 0,
			);
			$cur                             = $cur->modify( '+1 day' );
		}
		foreach ( $daily_rows as $key => $rows ) {
			foreach ( (array) $rows as $row ) {
				if ( isset( $days[ $row['d'] ] ) ) {
					$days[ $row['d'] ][ $key ] = (int) $row['c'];
				}
			}
		}

		$out['daily']     = $days;
		$out['top_pages'] = (array) $top_pages;
		$out['sources']   = $sources;
		return $out;
	}
}
