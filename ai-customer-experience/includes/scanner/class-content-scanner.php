<?php
/**
 * Content scanner: scan state, background batches, runners and maintenance.
 *
 * Work is done in small batches, never the whole site in one request:
 *   1. discover — page through published posts of the selected types (200 IDs per step)
 *   2. cleanup  — remove records whose source is gone or no longer eligible (full scans)
 *   3. index    — extract queued records, batch_size per step
 *
 * Batches run through Action Scheduler when another plugin provides it,
 * otherwise WP-Cron; while the Content Scanner screen is open, the screen
 * itself also drives batches, so scans progress on sites where cron is
 * unreliable. A database lock prevents two batches from running at once.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content scanner.
 */
final class AICXA_Content_Scanner {

	const STATE_OPTION    = 'aicxa_scan_state';
	const LOCK_OPTION     = 'aicxa_scanner_lock';
	const LAST_MAINT      = 'aicxa_last_maintenance';
	const SETTINGS_NOTICE = 'aicxa_scanner_settings_changed';
	const HOOK_BATCH      = 'aicxa_scanner_batch';
	const HOOK_DAILY      = 'aicxa_daily_maintenance';
	const AS_GROUP        = 'aicxa';
	const DISCOVER_STEP   = 200;
	const LOCK_TTL        = 120;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK_BATCH, array( __CLASS__, 'run_background' ) );
		add_action( self::HOOK_DAILY, array( __CLASS__, 'daily_maintenance' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_daily_schedule' ) );
		add_action( 'update_option_' . AICXA_Settings::OPTION, array( __CLASS__, 'on_settings_changed' ), 20, 2 );
	}

	/* --------------------------------------------------------------------
	 * State.
	 * ------------------------------------------------------------------ */

	/**
	 * Default state.
	 *
	 * @return array
	 */
	public static function default_state() {
		return array(
			'status'      => 'idle', // idle|running|completed|stopped.
			'mode'        => '',     // full|reindex|selected|failed.
			'phase'       => '',     // discover|cleanup|index.
			'post_types'  => array(),
			'type_index'  => 0,
			'last_id'     => 0,
			'cleanup_id'  => 0,
			'force'       => false,
			'discovered'  => 0,
			'removed'     => 0,
			'indexed'     => 0,
			'unchanged'   => 0,
			'failed'      => 0,
			'started_at'  => '',
			'finished_at' => '',
			'last_run'    => '',
			'runner'      => '',
		);
	}

	/**
	 * Current state, read fresh from the database (another request may have changed it).
	 *
	 * @return array
	 */
	public static function state() {
		wp_cache_delete( self::STATE_OPTION, 'options' );
		$state = get_option( self::STATE_OPTION, array() );
		return array_merge( self::default_state(), is_array( $state ) ? $state : array() );
	}

	/**
	 * Saves state.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function save_state( array $state ) {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Whether a scan is running.
	 *
	 * @return bool
	 */
	public static function is_running() {
		return 'running' === self::state()['status'];
	}

	/* --------------------------------------------------------------------
	 * Commands.
	 * ------------------------------------------------------------------ */

	/**
	 * Starts a scan.
	 *
	 * @param string $mode Mode: full (Scan website), reindex (Reindex website), selected, failed.
	 * @param array  $args post_types (string[]) and ids (int[]) for "selected".
	 * @return true|WP_Error
	 */
	public static function start( $mode, array $args = array() ) {
		if ( ! in_array( $mode, array( 'full', 'reindex', 'selected', 'failed' ), true ) ) {
			return new WP_Error( 'aicxa_bad_mode', __( 'Unknown scan type.', 'ai-customer-experience' ) );
		}
		if ( self::is_running() ) {
			return new WP_Error( 'aicxa_running', __( 'A scan is already running. Stop it first or wait for it to finish.', 'ai-customer-experience' ) );
		}

		$enabled             = AICXA_Eligibility::enabled_post_types();
		$state               = self::default_state();
		$state['status']     = 'running';
		$state['mode']       = $mode;
		$state['started_at'] = AICXA_Knowledge_Base::now();
		$state['runner']     = self::runner();

		if ( 'failed' === $mode ) {
			global $wpdb;
			$t = AICXA_Database::table( 'knowledge' );
			$wpdb->query( "UPDATE {$t} SET indexing_status = 'pending', queue_source = 'scan' WHERE indexing_status = 'failed'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$state['phase'] = 'index';
		} elseif ( 'selected' === $mode ) {
			$types = isset( $args['post_types'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) $args['post_types'] ), $enabled ) ) : array();
			$ids   = isset( $args['ids'] ) ? array_filter( array_map( 'absint', (array) $args['ids'] ) ) : array();
			if ( ! $types && ! $ids ) {
				return new WP_Error( 'aicxa_nothing_selected', __( 'Select at least one content type or enter at least one ID.', 'ai-customer-experience' ) );
			}
			$skipped = 0;
			foreach ( $ids as $id ) {
				$post   = get_post( $id );
				$reason = $post ? AICXA_Eligibility::check( $post ) : 'not_found';
				if ( true === $reason ) {
					AICXA_Knowledge_Base::upsert( $post, true, 'scan' );
					++$state['discovered'];
				} else {
					++$skipped;
					AICXA_Knowledge_Base::source_unavailable( $id, $reason );
				}
			}
			$state['skipped']    = $skipped;
			$state['post_types'] = $types;
			$state['force']      = true;
			$state['phase']      = $types ? 'discover' : 'index';
		} else {
			if ( ! $enabled ) {
				return new WP_Error( 'aicxa_no_types', __( 'No content types are selected for indexing. Choose them in Settings → Content Scanner.', 'ai-customer-experience' ) );
			}
			$state['post_types'] = $enabled;
			$state['force']      = ( 'reindex' === $mode );
			$state['phase']      = 'discover';
		}

		delete_option( self::SETTINGS_NOTICE );
		self::save_state( $state );
		self::schedule();

		/**
		 * Fires when a scan starts.
		 *
		 * @param string $mode Mode.
		 * @param array  $state State.
		 */
		do_action( 'aicxa_scan_started', $mode, $state );

		return true;
	}

	/**
	 * Stops a running scan. Items queued by the scan return to their previous
	 * status; items being processed right now finish normally.
	 *
	 * @return bool Whether a scan was running.
	 */
	public static function stop() {
		$state = self::state();
		if ( 'running' !== $state['status'] ) {
			return false;
		}
		$state['status']      = 'stopped';
		$state['finished_at'] = AICXA_Knowledge_Base::now();
		self::save_state( $state );

		global $wpdb;
		$t = AICXA_Database::table( 'knowledge' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "UPDATE {$t} SET indexing_status = CASE WHEN attempts > 0 THEN 'failed' WHEN last_indexed IS NULL THEN 'pending' WHEN source_modified > last_indexed THEN 'stale' ELSE 'indexed' END, queue_source = '' WHERE queue_source = 'scan' AND indexing_status IN ('pending','stale')" );

		self::unschedule();
		return true;
	}

	/* --------------------------------------------------------------------
	 * Runners.
	 * ------------------------------------------------------------------ */

	/**
	 * Which background runner is in use.
	 *
	 * @return string action_scheduler|wp_cron
	 */
	public static function runner() {
		return function_exists( 'as_enqueue_async_action' ) ? 'action_scheduler' : 'wp_cron';
	}

	/**
	 * Schedules the next background batch.
	 *
	 * @param int $delay Seconds from now.
	 * @return void
	 */
	public static function schedule( $delay = 0 ) {
		if ( 'action_scheduler' === self::runner() ) {
			// as_next_scheduled_action() returns a timestamp for a pending action and
			// true for one that is running right now. Only a pending action makes a new
			// one unnecessary: when called from inside the running batch, the next batch
			// must still be queued.
			$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( self::HOOK_BATCH, array(), self::AS_GROUP ) : false;
			if ( is_int( $next ) ) {
				if ( $next <= time() + $delay ) {
					return; // A pending batch will run soon enough.
				}
				// A later batch is pending (e.g. a debounced update); replace it with an earlier one.
				as_unschedule_all_actions( self::HOOK_BATCH, array(), self::AS_GROUP );
			}
			if ( $delay > 0 ) {
				as_schedule_single_action( time() + $delay, self::HOOK_BATCH, array(), self::AS_GROUP );
			} else {
				as_enqueue_async_action( self::HOOK_BATCH, array(), self::AS_GROUP );
			}
			return;
		}

		$next = wp_next_scheduled( self::HOOK_BATCH );
		if ( $next && $next <= time() + $delay ) {
			return;
		}
		if ( $next ) {
			wp_unschedule_event( $next, self::HOOK_BATCH );
		}
		wp_schedule_single_event( time() + $delay, self::HOOK_BATCH );
	}

	/**
	 * Removes scheduled batches.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK_BATCH );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK_BATCH, array(), self::AS_GROUP );
		}
	}

	/**
	 * Background entry point (Action Scheduler or WP-Cron).
	 *
	 * @return void
	 */
	public static function run_background() {
		self::run_batch( 20 );
	}

	/**
	 * Runs work for up to $seconds while holding the lock.
	 * With $seconds <= 0 exactly one step runs (one discovery page or one batch).
	 *
	 * @param int $seconds Time budget.
	 * @return array{ran:bool,processed:int,more:bool}
	 */
	public static function run_batch( $seconds ) {
		if ( ! self::acquire_lock() ) {
			return array(
				'ran'       => false,
				'processed' => 0,
				'more'      => true,
			);
		}

		$single    = (int) $seconds <= 0;
		$deadline  = microtime( true ) + max( 1, (int) $seconds );
		$processed = 0;
		$more      = false;

		try {
			AICXA_Knowledge_Base::release_stuck();
			do {
				$state = self::state();
				if ( 'running' === $state['status'] ) {
					$step = self::step_scan( $state );
				} else {
					$step = self::step_queue( array( 'auto', 'manual' ) );
				}
				$processed += $step['processed'];
				$more       = $step['more'];
			} while ( $more && ! $single && microtime( true ) < $deadline );
		} finally {
			self::release_lock();
		}

		if ( $more ) {
			self::schedule( 'running' === self::state()['status'] ? 0 : 5 );
		}

		return array(
			'ran'       => true,
			'processed' => $processed,
			'more'      => $more,
		);
	}

	/**
	 * One step of a running scan.
	 *
	 * @param array $state State.
	 * @return array{processed:int,more:bool}
	 */
	private static function step_scan( array $state ) {
		$state['last_run'] = AICXA_Knowledge_Base::now();

		if ( 'discover' === $state['phase'] ) {
			$state = self::discover_step( $state );
			self::save_state( $state );
			return array(
				'processed' => 0,
				'more'      => true,
			);
		}

		if ( 'cleanup' === $state['phase'] ) {
			$state = self::cleanup_step( $state );
			self::save_state( $state );
			return array(
				'processed' => 0,
				'more'      => true,
			);
		}

		$result = self::step_queue( array( 'scan', 'manual', 'auto' ), $state );
		if ( ! $result['more'] ) {
			$fresh = self::state();
			if ( 'running' === $fresh['status'] ) {
				$fresh                = array_merge( $fresh, array_intersect_key( $result['state'], array_flip( array( 'indexed', 'unchanged', 'failed', 'removed' ) ) ) );
				$fresh['status']      = 'completed';
				$fresh['finished_at'] = AICXA_Knowledge_Base::now();
				self::save_state( $fresh );
				update_option( 'aicxa_last_scan', $fresh['finished_at'], false );

				/**
				 * Fires when a scan completes.
				 *
				 * @param array $state Final state.
				 */
				do_action( 'aicxa_scan_completed', $fresh );
			}
		}
		return array(
			'processed' => $result['processed'],
			'more'      => $result['more'],
		);
	}

	/**
	 * Indexes one batch of queued records.
	 *
	 * @param string[]   $sources Allowed queue sources.
	 * @param array|null $state   Scan state to update with counters.
	 * @return array{processed:int,more:bool,state:array}
	 */
	private static function step_queue( array $sources, $state = null ) {
		$batch = max( 1, (int) AICXA_Settings::get( 'batch_size', 10 ) );
		$ids   = AICXA_Knowledge_Base::claim( $batch, $sources );
		$done  = 0;

		foreach ( $ids as $id ) {
			// Honour Stop between items: return unprocessed scan items to the queue state stop() expects.
			if ( null !== $state && 'running' !== self::state()['status'] ) {
				AICXA_Knowledge_Base::release_stuck_ids( array_slice( $ids, $done ) );
				return array(
					'processed' => $done,
					'more'      => false,
					'state'     => (array) $state,
				);
			}
			$result = AICXA_Indexer::index( $id );
			++$done;
			if ( null !== $state && isset( $state[ 'removed' === $result ? 'removed' : $result ] ) ) {
				++$state[ 'removed' === $result ? 'removed' : $result ];
			}
		}

		if ( null !== $state && $ids ) {
			$fresh = self::state();
			if ( 'running' === $fresh['status'] ) {
				foreach ( array( 'indexed', 'unchanged', 'failed', 'removed' ) as $k ) {
					$fresh[ $k ] = $state[ $k ];
				}
				$fresh['last_run'] = AICXA_Knowledge_Base::now();
				self::save_state( $fresh );
			}
		}

		$more = count( $ids ) === $batch;
		return array(
			'processed' => $done,
			'more'      => $more,
			'state'     => (array) $state,
		);
	}

	/**
	 * Discovers the next page of posts for the current post type.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function discover_step( array $state ) {
		global $wpdb;

		if ( ! isset( $state['post_types'][ $state['type_index'] ] ) ) {
			$state['phase'] = in_array( $state['mode'], array( 'full', 'reindex' ), true ) ? 'cleanup' : 'index';
			return $state;
		}

		$type = $state['post_types'][ $state['type_index'] ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", $type, (int) $state['last_id'], self::DISCOVER_STEP ) );

		if ( ! $ids ) {
			++$state['type_index'];
			$state['last_id'] = 0;
			return $state;
		}

		_prime_post_caches( array_map( 'intval', $ids ), false, true );

		foreach ( $ids as $id ) {
			$post   = get_post( (int) $id );
			$result = $post ? AICXA_Eligibility::check( $post ) : 'not_found';
			if ( true === $result ) {
				AICXA_Knowledge_Base::upsert( $post, (bool) $state['force'], 'scan' );
				++$state['discovered'];
			} elseif ( 'deleted' === AICXA_Knowledge_Base::source_unavailable( (int) $id, $result ) ) {
				++$state['removed'];
			}
			$state['last_id'] = (int) $id;
		}

		return $state;
	}

	/**
	 * Removes records whose source is gone or no longer eligible.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function cleanup_step( array $state ) {
		global $wpdb;
		$t = AICXA_Database::table( 'knowledge' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id FROM {$t} WHERE source_type = 'post' AND id > %d ORDER BY id ASC LIMIT %d", (int) $state['cleanup_id'], self::DISCOVER_STEP ) );

		if ( ! $rows ) {
			$state['phase'] = 'index';
			return $state;
		}

		_prime_post_caches( array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) ), false, true );

		foreach ( $rows as $row ) {
			$reason = AICXA_Eligibility::check( (int) $row->post_id );
			if ( true !== $reason && 'deleted' === AICXA_Knowledge_Base::source_unavailable( (int) $row->post_id, $reason ) ) {
				++$state['removed'];
			}
			$state['cleanup_id'] = (int) $row->id;
		}
		return $state;
	}

	/* --------------------------------------------------------------------
	 * Lock.
	 * ------------------------------------------------------------------ */

	/**
	 * Acquires the scanner lock. Atomic: relies on the unique option_name key.
	 *
	 * @return bool
	 */
	private static function acquire_lock() {
		global $wpdb;
		$now    = time();
		$expiry = $now + self::LOCK_TTL;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::LOCK_OPTION, (string) $expiry ) );
		if ( 1 === (int) $inserted ) {
			return true;
		}

		// Lock exists: take it over only if it expired (compare-and-swap on the old value).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( null !== $current && (int) $current < $now ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$swapped = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $expiry, self::LOCK_OPTION, $current ) );
			return 1 === (int) $swapped;
		}
		return false;
	}

	/**
	 * Releases the scanner lock.
	 *
	 * @return void
	 */
	private static function release_lock() {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::LOCK_OPTION, 'options' );
	}

	/* --------------------------------------------------------------------
	 * Status for the admin screen.
	 * ------------------------------------------------------------------ */

	/**
	 * Status summary.
	 *
	 * @return array
	 */
	public static function status() {
		$state  = self::state();
		$counts = AICXA_Knowledge_Base::counts();
		$done   = $counts['done'];
		$total  = $counts['total'];

		return array(
			'state'            => $state,
			'running'          => 'running' === $state['status'],
			'counts'           => $counts,
			'queued'           => $counts['pending'] + $counts['stale'] + $counts['processing'],
			'background'       => $counts['queued_other'],
			'progress'         => $total > 0 ? (int) floor( 100 * $done / $total ) : 0,
			'last_scan'        => (string) get_option( 'aicxa_last_scan', '' ),
			'last_scan_h'      => get_option( 'aicxa_last_scan' ) ? AICXA_Admin::format_datetime( get_option( 'aicxa_last_scan' ) ) : '',
			'runner'           => self::runner(),
			'settings_changed' => (bool) get_option( self::SETTINGS_NOTICE ),
		);
	}

	/* --------------------------------------------------------------------
	 * Maintenance.
	 * ------------------------------------------------------------------ */

	/**
	 * Makes sure the daily maintenance event is scheduled.
	 *
	 * @return void
	 */
	public static function ensure_daily_schedule() {
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
		}
	}

	/**
	 * Daily safety net:
	 * - returns stuck items to the queue;
	 * - queues records whose source changed without triggering a save hook
	 *   (imports, direct database edits);
	 * - queues products whose scheduled sale started or ended since the last run
	 *   (WooCommerce changes the price without saving the product).
	 *
	 * @return int Records queued.
	 */
	public static function daily_maintenance() {
		global $wpdb;
		AICXA_Knowledge_Base::release_stuck();

		$t      = AICXA_Database::table( 'knowledge' );
		$source = AICXA_Settings::get( 'auto_reindex' ) ? 'auto' : '';
		$queued = 0;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$queued += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} k INNER JOIN {$wpdb->posts} p ON p.ID = k.post_id SET k.indexing_status = 'stale', k.queue_source = %s, k.source_modified = p.post_modified_gmt WHERE k.source_type = 'post' AND k.indexing_status = 'indexed' AND k.is_excluded = 0 AND p.post_modified_gmt > k.last_indexed", $source ) );

		$last    = (int) get_option( self::LAST_MAINT, time() - DAY_IN_SECONDS );
		$now     = time();
		$queued += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} k INNER JOIN {$wpdb->postmeta} m ON m.post_id = k.post_id SET k.indexing_status = 'stale', k.queue_source = %s WHERE k.post_type = 'product' AND k.indexing_status = 'indexed' AND k.is_excluded = 0 AND m.meta_key IN ('_sale_price_dates_from','_sale_price_dates_to') AND m.meta_value <> '' AND CAST(m.meta_value AS UNSIGNED) BETWEEN %d AND %d", $source, $last, $now ) );
		// phpcs:enable

		update_option( self::LAST_MAINT, $now, false );

		if ( $queued && 'auto' === $source ) {
			self::schedule( 5 );
		}
		return $queued;
	}

	/**
	 * Applies scanner setting changes that remove content immediately
	 * (new exclusions, deselected content types) and flags others for reindexing.
	 *
	 * @param mixed $old_settings Old settings.
	 * @param mixed $new_settings New settings.
	 * @return void
	 */
	public static function on_settings_changed( $old_settings, $new_settings ) {
		$old_settings = is_array( $old_settings ) ? $old_settings : array();
		$new_settings = is_array( $new_settings ) ? $new_settings : array();

		$get = function ( $arr, $key ) {
			return isset( $arr[ $key ] ) ? $arr[ $key ] : ( isset( AICXA_Settings::defaults()[ $key ] ) ? AICXA_Settings::defaults()[ $key ] : null );
		};

		$newly_excluded = array_diff( (array) $get( $new_settings, 'excluded_ids' ), (array) $get( $old_settings, 'excluded_ids' ) );
		foreach ( $newly_excluded as $post_id ) {
			AICXA_Knowledge_Base::source_unavailable( (int) $post_id, 'excluded_in_settings' );
		}

		$removed_types = array_diff( (array) $get( $old_settings, 'post_types' ), (array) $get( $new_settings, 'post_types' ) );
		if ( $removed_types ) {
			global $wpdb;
			$t  = AICXA_Database::table( 'knowledge' );
			$in = implode( ',', array_fill( 0, count( $removed_types ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
			$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$t} WHERE post_type IN ({$in})", array_values( $removed_types ) ) );
			foreach ( $post_ids as $post_id ) {
				AICXA_Knowledge_Base::source_unavailable( (int) $post_id, 'post_type_not_selected' );
			}
		}

		$needs_reindex = false;
		foreach ( array( 'respect_noindex', 'index_prices', 'render_mode' ) as $key ) {
			if ( $get( $old_settings, $key ) !== $get( $new_settings, $key ) ) {
				$needs_reindex = true;
			}
		}
		if ( array_diff( (array) $get( $new_settings, 'post_types' ), (array) $get( $old_settings, 'post_types' ) ) || array_diff( (array) $get( $old_settings, 'excluded_ids' ), (array) $get( $new_settings, 'excluded_ids' ) ) ) {
			$needs_reindex = true; // Newly selected types or un-excluded IDs need a scan.
		}
		if ( $needs_reindex && AICXA_Knowledge_Base::counts()['total'] > 0 ) {
			update_option( self::SETTINGS_NOTICE, 1, false );
		}
	}
}
