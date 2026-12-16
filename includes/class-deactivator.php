<?php
/**
 * Plugin deactivation.
 *
 * Deactivation stops background work only. It never deletes tables, settings
 * or stored data; that happens only in uninstall.php when the admin opted in.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs on deactivation.
 */
final class AICXA_Deactivator {

	/**
	 * WP-Cron hooks the plugin may schedule. Later milestones add to this list.
	 *
	 * @var string[]
	 */
	const CRON_HOOKS = array(
		'aicxa_scanner_batch',
		'aicxa_scanner_discover',
		'aicxa_daily_maintenance',
		'aicxa_search_build',
	);

	/**
	 * Transients the plugin may set. Later milestones add to this list.
	 *
	 * @var string[]
	 */
	const TRANSIENTS = array(
		'aicxa_scanner_lock',
	);

	/**
	 * Action Scheduler group used for all plugin actions.
	 */
	const AS_GROUP = 'aicxa';

	/**
	 * Deactivation entry point.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// A running scan is stopped; its queued items return to their previous status.
		if ( class_exists( 'AICXA_Content_Scanner' ) ) {
			AICXA_Content_Scanner::stop();
		}
		self::clear_scheduled();
		delete_option( 'aicxa_scanner_lock' );
		foreach ( self::TRANSIENTS as $transient ) {
			delete_transient( $transient );
		}

		/**
		 * Fires after the plugin has stopped its background work.
		 */
		do_action( 'aicxa_deactivated' );
	}

	/**
	 * Removes all scheduled plugin jobs from WP-Cron and Action Scheduler.
	 *
	 * @return void
	 */
	public static function clear_scheduled() {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			foreach ( self::CRON_HOOKS as $hook ) {
				as_unschedule_all_actions( $hook, array(), self::AS_GROUP );
			}
		}
	}
}
