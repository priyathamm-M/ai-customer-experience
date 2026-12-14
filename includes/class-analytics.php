<?php
/**
 * Locally calculated statistics.
 *
 * Every figure is a query against the plugin's own tables. There are no
 * placeholder or sample numbers anywhere.
 *
 * Lead definition: a visitor becomes a lead when lead_status is not empty.
 * Anonymous chat users have an empty status; it is set to "new" when they
 * submit contact details (Milestone 4/5) or when an admin assigns a status.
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
}
