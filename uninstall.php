<?php
/**
 * Uninstall routine.
 *
 * Runs when the plugin is deleted from the Plugins screen. Data is removed
 * only on sites where "Delete all plugin data when the plugin is uninstalled"
 * is enabled. On multisite, each site's own setting is respected.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'AICXA_DB_VERSION' ) ) {
	define( 'AICXA_DB_VERSION', '1.2.0' );
}

require_once __DIR__ . '/includes/class-autoloader.php';
AICXA_Autoloader::register();

/**
 * Removes this plugin's data on the current site if the site opted in.
 *
 * @return void
 */
function aicxa_uninstall_current_site() {
	$settings = get_option( 'aicxa_settings', false );
	if ( false === $settings ) {
		// Plugin replaced and deleted before the migration ran: use the legacy setting.
		$settings = get_option( 'aca_settings', array() );
	}

	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	AICXA_Deactivator::clear_scheduled();
	AICXA_Database::drop_tables();
	AICXA_Capabilities::remove();

	// Legacy "aca_" data from plugin 0.1/0.2, if it was never cleaned up.
	global $wpdb;
	foreach ( AICXA_Database::TABLES as $aicxa_key ) {
		$aicxa_legacy = $wpdb->prefix . 'aca_' . $aicxa_key;
		$wpdb->query( "DROP TABLE IF EXISTS `{$aicxa_legacy}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	foreach ( array_merge( array_keys( AICXA_Migration::OPTIONS ), AICXA_Migration::LEGACY_EXTRA_OPTIONS ) as $aicxa_option ) {
		delete_option( $aicxa_option );
	}
	foreach ( array_keys( wp_roles()->roles ) as $aicxa_role_name ) {
		$aicxa_role = get_role( $aicxa_role_name );
		foreach ( array_keys( AICXA_Migration::CAPS ) as $aicxa_cap ) {
			if ( $aicxa_role ) {
				$aicxa_role->remove_cap( $aicxa_cap );
			}
		}
	}

	foreach ( array( 'aicxa_settings', 'aicxa_version', 'aicxa_installed_at', 'aicxa_scan_state', 'aicxa_scanner_lock', 'aicxa_last_scan', 'aicxa_last_maintenance', 'aicxa_scanner_settings_changed', 'aicxa_legacy_migration', 'aicxa_migration_lock', 'aicxa_db_upgrade_lock', 'aicxa_db_last_error', 'aicxa_update_last_error', 'external_updates-ai-customer-experience', 'aicxa_settings_upgrade_from', 'aicxa_settings_texts', 'aicxa_last_lead_email', 'aicxa_search_build', 'aicxa_search_stats', 'aicxa_search_fallbacks', 'aicxa_search_recount', 'aicxa_search_benchmark', 'aicxa_search_storage', 'aicxa_search_fulltext', 'aicxa_search_build_lock', 'aicxa_pii_approvals', 'aicxa_bench_stats', 'aicxa_bench_state', 'aicxa_pii_recheck' ) as $option ) {
		delete_option( $option );
	}

	// Known transients: delete through the API so persistent object caches are cleared too.
	foreach ( AICXA_Deactivator::TRANSIENTS as $transient ) {
		delete_transient( $transient );
	}

	global $wpdb;
	// Remove any remaining plugin transients stored in the options table.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_aicxa_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_aicxa_' ) . '%',
			$wpdb->esc_like( '_transient_aca_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_aca_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	$aicxa_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $aicxa_site_ids as $aicxa_site_id ) {
		switch_to_blog( $aicxa_site_id );
		aicxa_uninstall_current_site();
		restore_current_blog();
	}
} else {
	aicxa_uninstall_current_site();
}
