<?php
/**
 * Daily housekeeping for chat data (runs on the existing daily cron event):
 * closes inactive conversations and applies the retention settings.
 *
 * All deletions are batched so large sites are not locked up.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maintenance tasks.
 */
final class AICXA_Maintenance {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( AICXA_Content_Scanner::HOOK_DAILY, array( __CLASS__, 'run' ), 20 );
	}

	/**
	 * Runs all tasks.
	 *
	 * @return array<string,int> Counts per task.
	 */
	public static function run() {
		return array(
			'closed'     => self::close_inactive(),
			'expired'    => self::expire_conversations(),
			'activities' => AICXA_Activity::purge_older_than( (int) AICXA_Settings::get( 'activity_retention_days', 0 ) ),
		);
	}

	/**
	 * Closes open conversations without new messages for the configured hours.
	 *
	 * @return int Conversations closed.
	 */
	public static function close_inactive() {
		$hours = (int) AICXA_Settings::get( 'auto_close_hours', 0 );
		if ( $hours <= 0 ) {
			return 0;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $hours * HOUR_IN_SECONDS );
		$total  = 0;
		for ( $i = 0; $i < 100; $i++ ) {
			$ids = AICXA_Conversations::ids_older_than( 'last_message_at', $cutoff, 'open', 500 );
			if ( ! $ids ) {
				break;
			}
			$total += AICXA_Conversations::set_status( $ids, 'closed' );
		}
		return $total;
	}

	/**
	 * Deletes conversations (with messages) older than the retention period.
	 *
	 * @return int Conversations deleted.
	 */
	public static function expire_conversations() {
		$days = (int) AICXA_Settings::get( 'conversation_retention_days', 0 );
		if ( $days <= 0 ) {
			return 0;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$total  = 0;
		for ( $i = 0; $i < 100; $i++ ) {
			$ids = AICXA_Conversations::ids_older_than( 'last_message_at', $cutoff, '', 200 );
			if ( ! $ids ) {
				break;
			}
			$total += AICXA_Conversations::delete( $ids );
		}
		return $total;
	}
}
