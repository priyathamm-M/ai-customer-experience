<?php
/**
 * Visitor activity log (chat opened, page visits of chat visitors, contact
 * submissions, status changes).
 *
 * Only visitors who have used the chat have activity. Ordinary website
 * visitors are not tracked.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity repository.
 */
final class AICXA_Activity {

	/**
	 * Activity type labels.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'visitor_created'      => __( 'Opened the chat for the first time', 'ai-customer-experience' ),
			'page_view'            => __( 'Viewed a page', 'ai-customer-experience' ),
			'conversation_started' => __( 'Started a conversation', 'ai-customer-experience' ),
			'contact_submitted'    => __( 'Submitted contact details', 'ai-customer-experience' ),
			'details_submitted'    => __( 'Entered details before chatting', 'ai-customer-experience' ),
			'lead_status'          => __( 'Lead status changed', 'ai-customer-experience' ),
			'voice_opened'         => __( 'Opened the voice interface notice', 'ai-customer-experience' ),
			'lead_email'           => __( 'New-lead email', 'ai-customer-experience' ),
		);
	}

	/**
	 * Labels for the result of a new-lead email.
	 *
	 * @return array<string,string>
	 */
	public static function lead_email_labels() {
		return array(
			'sent'         => __( 'New-lead email handed to WordPress for sending', 'ai-customer-experience' ),
			'failed'       => __( 'New-lead email could not be sent (WordPress email failed)', 'ai-customer-experience' ),
			'no_recipient' => __( 'New-lead email not sent: no valid recipient address', 'ai-customer-experience' ),
		);
	}

	/**
	 * Adds an activity entry.
	 *
	 * @param string $type            Activity type.
	 * @param int    $visitor_id      Visitor ID.
	 * @param int    $conversation_id Conversation ID.
	 * @param string $url             Page URL (already cleaned).
	 * @param array  $meta            Extra data (stored as JSON).
	 * @return void
	 */
	public static function log( $type, $visitor_id, $conversation_id = 0, $url = '', array $meta = array() ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			AICXA_Database::table( 'activity' ),
			array(
				'visitor_id'      => (int) $visitor_id,
				'conversation_id' => (int) $conversation_id,
				'activity_type'   => sanitize_key( $type ),
				'source_url'      => '' === $url ? null : $url,
				'url_hash'        => '' === $url ? '' : md5( $url ),
				'metadata'        => $meta ? wp_json_encode( $meta ) : null,
				'created_at'      => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Most recent activity for a visitor.
	 *
	 * @param int $visitor_id Visitor ID.
	 * @param int $limit      Max rows.
	 * @return object[]
	 */
	public static function for_visitor( $visitor_id, $limit = 50 ) {
		global $wpdb;
		$t = AICXA_Database::table( 'activity' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE visitor_id = %d ORDER BY id DESC LIMIT %d", $visitor_id, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes activity older than a number of days, in batches.
	 *
	 * @param int $days  Age in days (0 = keep).
	 * @param int $batch Rows per query.
	 * @return int Rows deleted.
	 */
	public static function purge_older_than( $days, $batch = 5000 ) {
		global $wpdb;
		$days = (int) $days;
		if ( $days <= 0 ) {
			return 0;
		}
		$t      = AICXA_Database::table( 'activity' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$total  = 0;
		do {
			$n      = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_at < %s LIMIT %d", $cutoff, $batch ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$total += $n;
		} while ( $n === $batch && $total < 200000 );
		return $total;
	}
}
