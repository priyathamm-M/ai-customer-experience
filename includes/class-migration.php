<?php
/**
 * Migration from the legacy "aca_" prefix (plugin 0.1.x / 0.2.x) to "aicxa_".
 *
 * Design:
 * - Non-destructive. Legacy tables, options and capabilities are never
 *   modified. They remain as a rollback copy until an administrator removes
 *   them with "Remove legacy data" after the migration has been verified.
 * - Idempotent. Rows are copied with their original IDs using INSERT IGNORE,
 *   so running the migration again never duplicates or overwrites rows.
 *   Options are only copied when the new option does not exist yet.
 * - Verified. Every legacy row must exist in the new table with identical
 *   values in every column both tables share (NULL-safe comparison) before
 *   the migration is marked "verified".
 * - Data-model updates for the new schema (e.g. the Milestone 3 exclusion
 *   model) are applied only to the new tables, after verification.
 *
 * Rollback: until legacy data is removed, reinstalling plugin 0.2.0 makes it
 * use the untouched "aca_" tables again (data created after the upgrade is
 * not in them).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy prefix migration.
 */
final class AICXA_Migration {

	const LEGACY_PREFIX = 'aca_';
	const STATE_OPTION  = 'aicxa_legacy_migration';
	const LOCK_OPTION   = 'aicxa_migration_lock';

	/**
	 * Legacy option => new option. Copied only when the new option is missing.
	 *
	 * @var array<string,string>
	 */
	const OPTIONS = array(
		'aca_settings'                 => 'aicxa_settings',
		'aca_installed_at'             => 'aicxa_installed_at',
		'aca_scan_state'               => 'aicxa_scan_state',
		'aca_last_scan'                => 'aicxa_last_scan',
		'aca_last_maintenance'         => 'aicxa_last_maintenance',
		'aca_scanner_settings_changed' => 'aicxa_scanner_settings_changed',
	);

	/**
	 * Legacy options removed by cleanup (in addition to OPTIONS keys).
	 *
	 * @var string[]
	 */
	const LEGACY_EXTRA_OPTIONS = array( 'aca_version', 'aca_db_version', 'aca_fulltext_support', 'aca_scanner_lock' );

	/**
	 * Legacy capability => new capability.
	 *
	 * @var array<string,string>
	 */
	const CAPS = array(
		'aca_manage'             => 'aicxa_manage',
		'aca_view_conversations' => 'aicxa_view_conversations',
		'aca_export'             => 'aicxa_export',
	);

	/**
	 * Legacy cron hooks (unscheduled after migration so they do not fire into nothing).
	 *
	 * @var string[]
	 */
	const LEGACY_HOOKS = array( 'aca_scanner_batch', 'aca_scanner_discover', 'aca_daily_maintenance' );

	/**
	 * Migration state.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Legacy table name for a logical key.
	 *
	 * @param string $key Logical key.
	 * @return string
	 */
	public static function legacy_table( $key ) {
		global $wpdb;
		return $wpdb->prefix . self::LEGACY_PREFIX . $key;
	}

	/**
	 * Legacy tables that exist on this site.
	 *
	 * @return array<string,string> key => table.
	 */
	public static function legacy_tables() {
		$out = array();
		foreach ( AICXA_Database::TABLES as $key ) {
			$table = self::legacy_table( $key );
			if ( AICXA_Database::table_exists( $table ) ) {
				$out[ $key ] = $table;
			}
		}
		return $out;
	}

	/**
	 * Runs the migration when needed. Cheap when already done (one autoloaded option read).
	 *
	 * @return array State after the check.
	 */
	public static function maybe_run() {
		$state  = self::state();
		$status = isset( $state['status'] ) ? $state['status'] : '';
		if ( in_array( $status, array( 'verified', 'cleaned', 'not_needed' ), true ) ) {
			return $state;
		}
		if ( ! self::legacy_tables() && false === get_option( 'aca_settings', false ) ) {
			$state = array(
				'status' => 'not_needed',
				'at'     => current_time( 'mysql', true ),
			);
			update_option( self::STATE_OPTION, $state, true );
			return $state;
		}
		return self::run();
	}

	/**
	 * Performs (or resumes) the migration.
	 *
	 * @return array State.
	 */
	public static function run() {
		global $wpdb;

		if ( ! self::lock() ) {
			return self::state();
		}

		$state = array(
			'status'         => 'running',
			'started_at'     => current_time( 'mysql', true ),
			'legacy_version' => (string) get_option( 'aca_db_version', '' ),
			'tables'         => array(),
			'options'        => array(),
			'errors'         => array(),
		);

		try {
			AICXA_Database::install();

			// 1. Copy rows (idempotent).
			foreach ( self::legacy_tables() as $key => $legacy ) {
				$new     = AICXA_Database::table( $key );
				$columns = self::common_columns( $legacy, $new );
				if ( ! $columns ) {
					$state['errors'][] = "No common columns for {$key}.";
					continue;
				}
				$list = '`' . implode( '`,`', $columns ) . '`';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- identifiers from SHOW COLUMNS of our own tables.
				$copied = $wpdb->query( "INSERT IGNORE INTO `{$new}` ({$list}) SELECT {$list} FROM `{$legacy}`" );
				if ( false === $copied ) {
					$state['errors'][] = "Copy failed for {$key}: " . $wpdb->last_error;
				}
				$state['tables'][ $key ] = array(
					'legacy'   => self::count( $legacy ),
					'new'      => self::count( $new ),
					'copied'   => (int) $copied,
					'verified' => false,
					'columns'  => count( $columns ),
				);
			}

			// 2. Verify every legacy row exists unchanged in the new table.
			$all_ok = empty( $state['errors'] );
			foreach ( self::legacy_tables() as $key => $legacy ) {
				$matched                             = self::verify_table( $legacy, AICXA_Database::table( $key ) );
				$ok                                  = $matched === $state['tables'][ $key ]['legacy'];
				$state['tables'][ $key ]['matched']  = $matched;
				$state['tables'][ $key ]['verified'] = $ok;
				$all_ok                              = $all_ok && $ok;
			}

			if ( ! $all_ok ) {
				$state['status'] = 'failed';
				if ( ! $state['errors'] ) {
					$state['errors'][] = 'Row verification failed: some legacy rows are missing or differ in the new tables.';
				}
				update_option( self::STATE_OPTION, $state, true );
				return $state;
			}

			// 3. Options (copied only when the new option is missing).
			foreach ( self::OPTIONS as $old => $new ) {
				$value = get_option( $old, null );
				if ( null === $value ) {
					continue;
				}
				if ( false === get_option( $new, false ) ) {
					add_option( $new, $value, '', 'aicxa_settings' === $new );
					$state['options'][ $old ] = 'copied';
				} else {
					$state['options'][ $old ] = 'kept existing';
				}
			}

			// 4. Capabilities: grant the new capability to every role that had the legacy one.
			foreach ( wp_roles()->roles as $role_name => $role_data ) {
				$role = get_role( $role_name );
				foreach ( self::CAPS as $old => $new ) {
					if ( $role && ! empty( $role_data['capabilities'][ $old ] ) ) {
						$role->add_cap( $new );
					}
				}
			}

			// 5. Stop legacy scheduled jobs.
			foreach ( self::LEGACY_HOOKS as $hook ) {
				wp_clear_scheduled_hook( $hook );
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( $hook, array(), 'aca' );
				}
			}

			// 6. Data-model updates for the new schema (new tables only).
			self::upgrade_data( $state['legacy_version'] );

			$state['status']           = 'verified';
			$state['verified_at']      = current_time( 'mysql', true );
			$state['legacy_checksums'] = self::legacy_checksums();
			update_option( self::STATE_OPTION, $state, true );
			AICXA_Settings::flush_cache();

			// A scan that was running continues under the new hooks.
			if ( class_exists( 'AICXA_Content_Scanner' ) && AICXA_Content_Scanner::is_running() ) {
				AICXA_Content_Scanner::schedule();
			}

			/**
			 * Fires after legacy data was migrated and verified.
			 *
			 * @param array $state Migration report.
			 */
			do_action( 'aicxa_legacy_migrated', $state );
		} finally {
			self::unlock();
		}

		return $state;
	}

	/**
	 * Data-model updates applied to migrated rows.
	 *
	 * @param string $legacy_version Legacy schema version.
	 * @return void
	 */
	public static function upgrade_data( $legacy_version ) {
		global $wpdb;
		$t = AICXA_Database::table( 'knowledge' );
		// Milestone 2 stored exclusion as indexing_status 'excluded' and cleared the text.
		// Milestone 3 keeps a separate is_excluded flag and the real indexing status.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "UPDATE {$t} SET indexing_status = IF(extracted_content IS NULL OR extracted_content = '', 'pending', 'stale'), is_excluded = 1, queue_source = '' WHERE indexing_status = 'excluded'" );
		unset( $legacy_version );
	}

	/**
	 * CHECKSUM TABLE of every legacy table.
	 *
	 * @return array<string,string>
	 */
	public static function legacy_checksums() {
		global $wpdb;
		$out = array();
		foreach ( self::legacy_tables() as $key => $legacy ) {
			$row         = $wpdb->get_row( "CHECKSUM TABLE `{$legacy}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$out[ $key ] = isset( $row['Checksum'] ) ? (string) $row['Checksum'] : '';
		}
		return $out;
	}

	/**
	 * Legacy tables that changed after the verified migration, which means
	 * plugin 0.2 was used again (rollback). Empty when nothing changed.
	 *
	 * @return string[] Logical table keys.
	 */
	public static function legacy_changed() {
		$state = self::state();
		if ( empty( $state['status'] ) || 'verified' !== $state['status'] || empty( $state['legacy_checksums'] ) ) {
			return array();
		}
		$changed = array();
		foreach ( self::legacy_checksums() as $key => $sum ) {
			if ( ! isset( $state['legacy_checksums'][ $key ] ) || $state['legacy_checksums'][ $key ] !== $sum ) {
				$changed[] = $key;
			}
		}
		return $changed;
	}

	/**
	 * Copies changes made in the legacy tables after the migration (e.g. while
	 * plugin 0.2 was reinstalled) into the current tables. Rows missing from the
	 * current tables are added; for rows present in both, the columns both
	 * tables share are updated from the legacy row. Columns that exist only in
	 * the current tables (manual edits, review data) are not touched.
	 *
	 * @return array|WP_Error Rows inserted or updated per table.
	 */
	public static function sync_from_legacy() {
		global $wpdb;
		$state = self::state();
		if ( empty( $state['status'] ) || 'verified' !== $state['status'] ) {
			return new WP_Error( 'aicxa_not_verified', __( 'Sync is only available after a verified migration.', 'ai-customer-experience' ) );
		}
		if ( ! self::lock() ) {
			return new WP_Error( 'aicxa_locked', __( 'A migration task is already running.', 'ai-customer-experience' ) );
		}
		$report = array();
		try {
			foreach ( self::legacy_tables() as $key => $legacy ) {
				if ( 'knowledge_chunks' === $key ) {
					continue; // Derived data: rebuilt from the synced records below.
				}
				$new     = AICXA_Database::table( $key );
				$columns = self::common_columns( $legacy, $new );
				$list    = '`' . implode( '`,`', $columns ) . '`';
				$updates = array();
				foreach ( $columns as $col ) {
					if ( 'id' !== $col ) {
						$updates[] = "`{$col}` = VALUES(`{$col}`)";
					}
				}
				// Identifiers only (own table and column names from SHOW COLUMNS); no user input.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
				$affected       = $wpdb->query( "INSERT INTO `{$new}` ({$list}) SELECT {$list} FROM `{$legacy}` ON DUPLICATE KEY UPDATE " . implode( ', ', $updates ) );
				$report[ $key ] = (int) $affected;
			}
			self::upgrade_data( '' );
			if ( class_exists( 'AICXA_Knowledge_Base' ) ) {
				// Chunks follow the effective content of every synced knowledge record.
				$ids = $wpdb->get_col( 'SELECT id FROM ' . AICXA_Database::table( 'knowledge' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
				foreach ( $ids as $id ) {
					AICXA_Knowledge_Base::rebuild_chunks( (int) $id );
				}
			}
			$state['legacy_checksums'] = self::legacy_checksums();
			$state['synced_at']        = current_time( 'mysql', true );
			$state['last_sync']        = $report;
			update_option( self::STATE_OPTION, $state, true );
		} finally {
			self::unlock();
		}
		return $report;
	}

	/**
	 * Removes legacy tables, options and capabilities. Only after verification.
	 *
	 * @return true|WP_Error
	 */
	public static function cleanup() {
		global $wpdb;
		$state = self::state();
		if ( empty( $state['status'] ) || 'verified' !== $state['status'] ) {
			return new WP_Error( 'aicxa_not_verified', __( 'Legacy data can only be removed after the migration has been verified.', 'ai-customer-experience' ) );
		}
		// Final guard right before deleting anything. Every legacy row was copied
		// and verified identical when the migration was verified; rows may have
		// changed or been deleted in the current tables since (normal use). Nothing
		// can be lost as long as the legacy data has not changed since the verified
		// migration or the last sync (checksums match).
		if ( self::legacy_changed() ) {
			return new WP_Error( 'aicxa_legacy_changed', __( 'Legacy data was not removed: it changed after the migration. Sync it first.', 'ai-customer-experience' ) );
		}
		foreach ( self::legacy_tables() as $legacy ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$legacy}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		foreach ( array_merge( array_keys( self::OPTIONS ), self::LEGACY_EXTRA_OPTIONS ) as $option ) {
			delete_option( $option );
		}
		foreach ( array_keys( wp_roles()->roles ) as $role_name ) {
			$role = get_role( $role_name );
			foreach ( array_keys( self::CAPS ) as $cap ) {
				if ( $role ) {
					$role->remove_cap( $cap );
				}
			}
		}
		$state['status']     = 'cleaned';
		$state['cleaned_at'] = current_time( 'mysql', true );
		update_option( self::STATE_OPTION, $state, true );
		return true;
	}

	/**
	 * Columns present in both tables.
	 *
	 * @param string $a Table.
	 * @param string $b Table.
	 * @return string[]
	 */
	private static function common_columns( $a, $b ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$ca = $wpdb->get_col( "SHOW COLUMNS FROM `{$a}`" );
		$cb = $wpdb->get_col( "SHOW COLUMNS FROM `{$b}`" );
		// phpcs:enable
		return array_values( array_intersect( $ca, $cb ) );
	}

	/**
	 * Number of legacy rows that exist in the new table with identical values in all shared columns.
	 *
	 * @param string $legacy    Legacy table.
	 * @param string $new_table New table.
	 * @return int
	 */
	public static function verify_table( $legacy, $new_table ) {
		global $wpdb;
		$columns = self::common_columns( $legacy, $new_table );
		$conds   = array();
		// Columns changed on purpose by upgrade_data() for rows Milestone 2 had excluded.
		$transformed = AICXA_Database::table( 'knowledge' ) === $new_table ? array( 'indexing_status', 'is_excluded', 'queue_source' ) : array();
		foreach ( $columns as $col ) {
			$conds[] = in_array( $col, $transformed, true )
				? "( l.`{$col}` <=> n.`{$col}` OR l.`indexing_status` = 'excluded' )"
				: "l.`{$col}` <=> n.`{$col}`";
		}
		if ( ! $conds ) {
			return 0;
		}
		// Identifiers only (own table and column names from SHOW COLUMNS); no user input.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$legacy}` l INNER JOIN `{$new_table}` n ON n.id = l.id WHERE " . implode( ' AND ', $conds ) );
	}

	/**
	 * Row count.
	 *
	 * @param string $table Table.
	 * @return int
	 */
	private static function count( $table ) {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Atomic lock so two requests do not migrate at the same time.
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, (string) ( time() + 300 ) ) );
		if ( 1 === (int) $ok ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$current = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( $current < time() ) {
			self::unlock();
			return self::lock();
		}
		return false;
	}

	/**
	 * Releases the lock.
	 *
	 * @return void
	 */
	private static function unlock() {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::LOCK_OPTION, 'options' );
	}
}
