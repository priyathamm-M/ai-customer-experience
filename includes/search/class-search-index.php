<?php
/**
 * Compact search index (1.4.0): one row per website passage with weighted
 * word stems, plus Knowledge Base–wide word statistics for BM25.
 *
 * - Derived data: always rebuildable from the knowledge tables. Losing it
 *   never loses customer data, and the 1.3.0 search answers meanwhile.
 * - Kept current with the existing scanner: every time a record's passages
 *   are saved, the record is synced; unpublished, excluded or deleted content
 *   is removed at once (and is filtered again at query time).
 * - Statistics: df per term (relative +1/−1 updates) and, in an option, the
 *   number of passages and their total weighted length. A daily rolling
 *   recount corrects drift.
 * - First build (upgrade from 1.3.0) and rebuilds after a tokenizer change run
 *   in batches with a time and memory budget, from cron and admin page loads.
 *
 * A second, isolated "benchmark" store ({prefix}aicxa_bench_* tables) holds
 * synthetic data for performance tests; visitor search never reads it.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search index manager.
 */
final class AICXA_Search_Index {

	/** Index format version: raise when the tokenizer changes (triggers a rebuild). */
	const VERSION = 1;

	const OPTION_BUILD       = 'aicxa_search_build';
	const OPTION_STATS       = 'aicxa_search_stats';
	const OPTION_FALLBACKS   = 'aicxa_search_fallbacks';
	const OPTION_RECOUNT     = 'aicxa_search_recount';
	const OPTION_BENCHMARK   = 'aicxa_search_benchmark';
	const OPTION_STORAGE     = 'aicxa_search_storage';
	const HOOK_BUILD         = 'aicxa_search_build';
	const OPTION_PII_RECHECK = 'aicxa_pii_recheck';

	/** Benchmark store tables (logical key => table key suffix). */
	const BENCH_TABLES = array( 'knowledge', 'knowledge_chunks', 'search_index', 'search_terms' );

	/**
	 * Active store: 'live' or 'bench'.
	 *
	 * @var string
	 */
	private static $store = 'live';

	/**
	 * Engine forced for this request (tests and benchmark): '', 'index' or 'legacy'.
	 *
	 * @var string
	 */
	public static $force = '';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'aicxa_knowledge_chunks_saved', array( __CLASS__, 'on_chunks_saved' ), 10, 1 );
		add_action( 'aicxa_knowledge_record_deleted', array( __CLASS__, 'on_record_deleted' ), 10, 1 );
		add_action( self::HOOK_BUILD, array( __CLASS__, 'run_background' ) );
		add_action( AICXA_Content_Scanner::HOOK_DAILY, array( __CLASS__, 'daily' ) );
		add_action( 'admin_init', array( __CLASS__, 'admin_tick' ) );
		add_action( 'update_option_' . AICXA_Settings::OPTION, array( __CLASS__, 'on_settings_changed' ), 30, 2 );
	}

	/* ------------------------------------------------------------------
	 * Stores and tables.
	 * ---------------------------------------------------------------- */

	/**
	 * Runs a callback with the benchmark store active.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function with_bench( $callback ) {
		$previous    = self::$store;
		self::$store = 'bench';
		try {
			return call_user_func( $callback );
		} finally {
			self::$store = $previous;
		}
	}

	/**
	 * Whether the benchmark store is active.
	 *
	 * @return bool
	 */
	public static function is_bench() {
		return 'bench' === self::$store;
	}

	/**
	 * Table name in the active store.
	 *
	 * @param string $key knowledge, knowledge_chunks, search_index, search_terms.
	 * @return string
	 */
	public static function t( $key ) {
		global $wpdb;
		if ( 'bench' === self::$store ) {
			return $wpdb->prefix . 'aicxa_bench_' . $key;
		}
		return AICXA_Database::table( $key );
	}

	/**
	 * Statistics option name in the active store.
	 *
	 * @return string
	 */
	private static function stats_option() {
		return 'bench' === self::$store ? 'aicxa_bench_stats' : self::OPTION_STATS;
	}

	/**
	 * Whether the search tables exist (schema 1.4.0 installed).
	 *
	 * @return bool
	 */
	public static function tables_installed() {
		return version_compare( (string) get_option( AICXA_Database::OPTION_DB_VERSION, '0' ), '1.4.0', '>=' );
	}

	/**
	 * Whether visitor search uses the new index in this request.
	 *
	 * @return bool
	 */
	public static function ready() {
		if ( 'legacy' === self::$force ) {
			return false;
		}
		if ( 'bench' === self::$store ) {
			return true;
		}
		if ( 'index' !== self::$force && 'legacy' === AICXA_Settings::get( 'search_engine', 'auto' ) ) {
			return false;
		}
		if ( ! self::tables_installed() ) {
			return false;
		}
		$build = self::build_state();
		return 'complete' === $build['status'] && self::VERSION === (int) $build['version'];
	}

	/**
	 * Why the 1.3.0 search is used (empty when the index is used).
	 *
	 * @return string
	 */
	public static function not_ready_reason() {
		if ( 'legacy' === AICXA_Settings::get( 'search_engine', 'auto' ) ) {
			return 'switched_off';
		}
		if ( ! self::tables_installed() ) {
			return 'not_installed';
		}
		$build = self::build_state();
		if ( self::VERSION !== (int) $build['version'] ) {
			return 'version';
		}
		return 'complete' === $build['status'] ? '' : 'building';
	}

	/**
	 * Build state.
	 *
	 * @return array{status:string,version:int,last_kid:int,done:int,total:int,started:int,finished:int}
	 */
	public static function build_state() {
		$state = get_option( self::OPTION_BUILD, array() );
		return array_merge(
			array(
				'status'   => 'none',
				'version'  => 0,
				'last_kid' => 0,
				'done'     => 0,
				'total'    => 0,
				'started'  => 0,
				'finished' => 0,
			),
			is_array( $state ) ? $state : array()
		);
	}

	/**
	 * Called by AICXA_Database::install() after the schema verified.
	 * New installs with an empty Knowledge Base are complete at once; sites
	 * with content (upgrade from 1.3.0) get a background build.
	 *
	 * @param string $from Schema version before this install ('' for a new install).
	 * @return void
	 */
	public static function after_schema_install( $from = '1.4.0' ) {
		$build = self::build_state();
		// Coming from a schema before 1.4.0 (new install, upgrade, or upgrade again
		// after a rollback during which the index was not maintained): rebuild.
		if ( version_compare( (string) $from, '1.4.0', '>=' ) && self::VERSION === (int) $build['version'] && in_array( $build['status'], array( 'complete', 'building', 'pending' ), true ) ) {
			return;
		}
		self::request_rebuild();
	}

	/**
	 * Schedules a full rebuild. The build starts from an empty index; the 1.3.0
	 * search answers until it completes. Used on upgrade, after an index format
	 * change, and from Settings → Search index.
	 *
	 * @return void
	 */
	public static function request_rebuild() {
		global $wpdb;
		$k     = AICXA_Database::table( 'knowledge' );
		$total = AICXA_Database::table_exists( $k ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$k} WHERE last_indexed IS NOT NULL" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		update_option(
			self::OPTION_BUILD,
			array(
				'status'   => 'pending',
				'version'  => self::VERSION,
				'last_kid' => 0,
				'done'     => 0,
				'total'    => $total,
				'started'  => time(),
				'finished' => 0,
			),
			true
		);
		if ( 0 === $total ) {
			self::build_batch( 2.0 ); // Empty Knowledge Base: completes at once.
		} else {
			self::schedule();
		}
	}

	/**
	 * Schedules the next background batch.
	 *
	 * @param int $delay Seconds.
	 * @return void
	 */
	public static function schedule( $delay = 5 ) {
		if ( ! wp_next_scheduled( self::HOOK_BUILD ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK_BUILD );
		}
	}

	/**
	 * Background batch (cron).
	 *
	 * @return void
	 */
	public static function run_background() {
		self::recheck_pii_batch( 10.0 );
		$state = self::build_batch( 20.0 );
		if ( in_array( $state['status'], array( 'pending', 'building' ), true ) ) {
			self::schedule( 30 );
		}
	}

	/**
	 * Small batch on admin page loads while a build is running (sites with
	 * unreliable cron still finish).
	 *
	 * @return void
	 */
	public static function admin_tick() {
		if ( wp_doing_ajax() || ! current_user_can( AICXA_Capabilities::MANAGE ) || ! self::tables_installed() ) {
			return;
		}
		self::recheck_pii_batch( 0.5 );
		$state = self::build_state();
		if ( in_array( $state['status'], array( 'pending', 'building' ), true ) ) {
			self::build_batch( 1.0 );
		}
	}

	/**
	 * Builds the index in a batch.
	 *
	 * @param float $seconds Time budget.
	 * @return array Build state afterwards.
	 */
	public static function build_batch( $seconds = 2.0 ) {
		global $wpdb;
		if ( ! self::tables_installed() ) {
			return self::build_state();
		}
		$lock = 'aicxa_search_build_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( time() - (int) get_option( $lock, 0 ) < 120 ) {
				return self::build_state();
			}
			update_option( $lock, time(), false );
		}
		try {
			$state = self::build_state();
			if ( 'pending' === $state['status'] ) {
				// The index is derived data: a build starts from empty tables.
				$wpdb->query( 'DELETE FROM ' . self::t( 'search_index' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
				$wpdb->query( 'DELETE FROM ' . self::t( 'search_terms' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
				update_option( self::stats_option(), self::empty_stats(), true );
				$state['status']   = 'building';
				$state['last_kid'] = 0;
				$state['done']     = 0;
			}
			if ( 'building' !== $state['status'] ) {
				return $state;
			}
			$start = microtime( true );
			$limit = self::memory_limit();
			$k     = AICXA_Database::table( 'knowledge' );
			do {
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$k} WHERE id > %d AND last_indexed IS NOT NULL ORDER BY id ASC LIMIT 25", $state['last_kid'] ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				foreach ( $ids as $id ) {
					self::sync_knowledge( $id );
					$state['last_kid'] = $id;
					++$state['done'];
					if ( microtime( true ) - $start > $seconds || ( $limit && memory_get_usage() > 0.7 * $limit ) ) {
						break 2;
					}
				}
			} while ( $ids );
			if ( ! $ids ) {
				$state['status']   = 'complete';
				$state['finished'] = time();
				self::recount_totals();
				self::record_storage();
			}
			update_option( self::OPTION_BUILD, $state, true );
			return $state;
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * PHP memory limit in bytes (0 = unlimited).
	 *
	 * @return int
	 */
	private static function memory_limit() {
		$value = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : 0;
		return $value > 0 ? $value : 0;
	}

	/* ------------------------------------------------------------------
	 * Sync and invalidation.
	 * ---------------------------------------------------------------- */

	/**
	 * After a record's passages are saved (indexing, override, rebuild).
	 *
	 * @param int $kid Knowledge record ID.
	 * @return void
	 */
	public static function on_chunks_saved( $kid ) {
		if ( self::tables_installed() ) {
			self::sync_knowledge( (int) $kid );
		}
	}

	/**
	 * After a record is deleted.
	 *
	 * @param int $kid Knowledge record ID.
	 * @return void
	 */
	public static function on_record_deleted( $kid ) {
		if ( self::tables_installed() ) {
			self::remove_knowledge( (int) $kid );
		}
	}

	/**
	 * Re-indexes one knowledge record: removes its rows, then adds its current
	 * passages if the record may be used for answers (included, published,
	 * indexed). Content types and PII flags are applied at query time.
	 *
	 * @param int $kid Knowledge record ID.
	 * @return int Passages indexed.
	 */
	public static function sync_knowledge( $kid ) {
		$locked = self::lock( $kid );
		try {
			return self::sync_unlocked( (int) $kid );
		} finally {
			if ( $locked ) {
				self::unlock( $kid );
			}
		}
	}

	/**
	 * Serialises index changes of one record across PHP processes (two saves of
	 * the same page at once would otherwise count its words twice). Uses a
	 * database named lock; if the lock cannot be taken within 10 seconds the
	 * change goes ahead and the daily recount corrects any difference.
	 *
	 * @param int $kid Knowledge record ID.
	 * @return bool Whether the lock was taken.
	 */
	private static function lock( $kid ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$got      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', self::lock_name( $kid ) ) );
		$wpdb->suppress_errors( $suppress );
		return 1 === $got;
	}

	/**
	 * Releases the record lock.
	 *
	 * @param int $kid Knowledge record ID.
	 * @return void
	 */
	private static function unlock( $kid ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $kid ) ) );
	}

	/**
	 * Lock name (unique per site and store; at most 64 characters).
	 *
	 * @param int $kid Knowledge record ID.
	 * @return string
	 */
	private static function lock_name( $kid ) {
		global $wpdb;
		return substr( 'aicxa_' . md5( DB_NAME . self::t( 'search_index' ) ), 0, 30 ) . '_' . (int) $kid;
	}

	/**
	 * Re-index without taking the lock (caller holds it).
	 *
	 * @param int $kid Knowledge record ID.
	 * @return int Passages indexed.
	 */
	private static function sync_unlocked( $kid ) {
		global $wpdb;
		self::remove_unlocked( $kid );
		$k   = self::t( 'knowledge' );
		$c   = self::t( 'knowledge_chunks' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, post_type, is_excluded, source_status, last_indexed, COALESCE(NULLIF(manual_title,''), title) AS title FROM {$k} WHERE id = %d", $kid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $row || (int) $row->is_excluded || 'publish' !== $row->source_status || empty( $row->last_indexed ) ) {
			return 0;
		}
		$chunks = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, heading_path, content, chunk_hash FROM {$c} WHERE knowledge_id = %d ORDER BY chunk_index ASC", $kid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $chunks ) {
			return 0;
		}
		$now    = current_time( 'mysql', true );
		$values = array();
		$df     = array();
		$len    = 0;
		foreach ( $chunks as $chunk ) {
			$doc  = AICXA_Tokenizer::document( (string) $row->title, (string) $chunk->heading_path, (string) $chunk->content );
			$pii  = self::is_bench() ? array() : AICXA_Pii::scan( $chunk->content . ' ' . $chunk->heading_path );
			$flag = $pii ? ( AICXA_Pii::approved( $chunk->chunk_hash ) ? 2 : 1 ) : 0;
			foreach ( $doc['tf'] as $term => $unused ) {
				$df[ $term ] = ( isset( $df[ $term ] ) ? $df[ $term ] : 0 ) + 1;
			}
			$len     += $doc['len'];
			$values[] = $wpdb->prepare(
				'(%d,%d,%s,%s,%s,%d,%d,%s,%d,%s,%s)',
				$chunk->id,
				$kid,
				(string) $row->post_type,
				self::heading_key( (string) $chunk->heading_path ),
				AICXA_Tokenizer::encode( $doc['tf'] ),
				$doc['len'],
				$flag,
				substr( implode( ',', $pii ), 0, 40 ),
				self::VERSION,
				(string) $chunk->chunk_hash,
				$now
			);
		}
		$s = self::t( 'search_index' );
		foreach ( array_chunk( $values, 50 ) as $part ) {
			$wpdb->query( "INSERT INTO {$s} (chunk_id,knowledge_id,post_type,heading_key,tokens,token_count,pii_flag,pii_reason,index_version,chunk_hash,updated_at) VALUES " . implode( ',', $part ) . ' ON DUPLICATE KEY UPDATE knowledge_id = VALUES(knowledge_id), post_type = VALUES(post_type), heading_key = VALUES(heading_key), tokens = VALUES(tokens), token_count = VALUES(token_count), pii_flag = VALUES(pii_flag), pii_reason = VALUES(pii_reason), index_version = VALUES(index_version), chunk_hash = VALUES(chunk_hash), updated_at = VALUES(updated_at)' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		self::change_df( $df, 1 );
		self::change_totals( count( $chunks ), $len );
		return count( $chunks );
	}

	/**
	 * Removes a record's passages from the index (unpublished, excluded,
	 * deleted, or before re-indexing). Immediate.
	 *
	 * @param int $kid Knowledge record ID.
	 * @return int Rows removed.
	 */
	public static function remove_knowledge( $kid ) {
		$locked = self::lock( $kid );
		try {
			return self::remove_unlocked( (int) $kid );
		} finally {
			if ( $locked ) {
				self::unlock( $kid );
			}
		}
	}

	/**
	 * Removal without taking the lock (caller holds it).
	 *
	 * @param int $kid Knowledge record ID.
	 * @return int Rows removed.
	 */
	private static function remove_unlocked( $kid ) {
		global $wpdb;
		$s    = self::t( 'search_index' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tokens, token_count FROM {$s} WHERE knowledge_id = %d", $kid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return 0;
		}
		$df  = array();
		$len = 0;
		foreach ( $rows as $r ) {
			foreach ( AICXA_Tokenizer::decode( $r->tokens ) as $term => $unused ) {
				$df[ $term ] = ( isset( $df[ $term ] ) ? $df[ $term ] : 0 ) + 1;
			}
			$len += (int) $r->token_count;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$s} WHERE knowledge_id = %d", $kid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		self::change_df( $df, -1 );
		self::change_totals( -count( $rows ), -$len );
		return count( $rows );
	}

	/**
	 * Removes several records (exclusion in the Knowledge Base).
	 *
	 * @param int[] $kids Knowledge record IDs.
	 * @param bool  $exclude True: removed; false: synced again.
	 * @return void
	 */
	public static function on_excluded( array $kids, $exclude ) {
		if ( ! self::tables_installed() ) {
			return;
		}
		foreach ( array_filter( array_map( 'intval', $kids ) ) as $kid ) {
			if ( $exclude ) {
				self::remove_knowledge( $kid );
			} else {
				self::sync_knowledge( $kid );
			}
		}
	}

	/**
	 * Normalised heading path for prefix searches.
	 *
	 * @param string $heading Heading path.
	 * @return string
	 */
	private static function heading_key( $heading ) {
		return mb_substr( implode( ' ', AICXA_Lexicon::words( str_replace( ' › ', ' ', $heading ) ) ), 0, 191 );
	}

	/**
	 * Applies relative df changes.
	 *
	 * @param array<string,int> $df   Term => passages.
	 * @param int               $sign 1 or -1.
	 * @return void
	 */
	private static function change_df( array $df, $sign ) {
		global $wpdb;
		if ( ! $df ) {
			return;
		}
		$t = self::t( 'search_terms' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( $sign > 0 ) {
			foreach ( array_chunk( $df, 500, true ) as $part ) {
				$values = array();
				foreach ( $part as $term => $count ) {
					$values[] = $wpdb->prepare( '(%s,%d)', $term, $count );
				}
				$wpdb->query( "INSERT INTO {$t} (term, df) VALUES " . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE df = df + VALUES(df)' );
			}
		} else {
			$by_count = array();
			foreach ( $df as $term => $count ) {
				$by_count[ (int) $count ][] = (string) $term;
			}
			foreach ( $by_count as $count => $terms ) {
				foreach ( array_chunk( $terms, 500 ) as $part ) {
					$in = implode( ',', array_fill( 0, count( $part ), '%s' ) );
					$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET df = IF(df > %d, df - %d, 0) WHERE term IN ({$in})", array_merge( array( $count, $count ), $part ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per term in $in.
				}
			}
		}
		// phpcs:enable
	}

	/* ------------------------------------------------------------------
	 * Statistics.
	 * ---------------------------------------------------------------- */

	/**
	 * Empty statistics.
	 *
	 * @return array{n:int,len:int}
	 */
	private static function empty_stats() {
		return array(
			'n'   => 0,
			'len' => 0,
		);
	}

	/**
	 * Statistics of the active store.
	 *
	 * @return array{n:int,len:int,avg:float}
	 */
	public static function stats() {
		$stats = get_option( self::stats_option(), array() );
		$stats = array_merge( self::empty_stats(), is_array( $stats ) ? $stats : array() );
		$n     = max( 0, (int) $stats['n'] );
		return array(
			'n'   => $n,
			'len' => max( 0, (int) $stats['len'] ),
			'avg' => $n > 0 ? max( 1.0, (int) $stats['len'] / $n ) : 1.0,
		);
	}

	/**
	 * Applies relative changes to the totals.
	 *
	 * @param int $n   Passages.
	 * @param int $len Weighted length.
	 * @return void
	 */
	private static function change_totals( $n, $len ) {
		global $wpdb;
		$build = self::build_state();
		if ( ! self::is_bench() && 'building' !== $build['status'] && 'pending' !== $build['status'] ) {
			// Live edits are rare: recount under a site-wide lock so that saves in
			// parallel requests cannot overwrite each other's totals.
			$name     = substr( 'aicxa_' . md5( DB_NAME . self::t( 'search_index' ) ), 0, 30 ) . '_totals';
			$suppress = $wpdb->suppress_errors( true );
			$locked   = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) );
			$wpdb->suppress_errors( $suppress );
			try {
				self::recount_totals();
			} finally {
				if ( $locked ) {
					$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
				}
			}
			return;
		}
		$stats        = self::stats();
		$stats['n']   = max( 0, $stats['n'] + $n );
		$stats['len'] = max( 0, $stats['len'] + $len );
		unset( $stats['avg'] );
		update_option( self::stats_option(), $stats, true );
	}

	/**
	 * Recounts the totals from the index table.
	 *
	 * @return void
	 */
	public static function recount_totals() {
		global $wpdb;
		$s   = self::t( 'search_index' );
		$row = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(token_count),0) AS len FROM {$s}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		update_option(
			self::stats_option(),
			array(
				'n'   => $row ? (int) $row->n : 0,
				'len' => $row ? (int) $row->len : 0,
			),
			true
		);
	}

	/**
	 * Document frequencies of terms.
	 *
	 * @param string[] $terms Terms.
	 * @return array<string,int>
	 */
	public static function df( array $terms ) {
		global $wpdb;
		$terms = array_values( array_unique( array_filter( array_map( 'strval', $terms ) ) ) );
		if ( ! $terms ) {
			return array();
		}
		$t   = self::t( 'search_terms' );
		$in  = implode( ',', array_fill( 0, count( $terms ), '%s' ) );
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT term, df FROM {$t} WHERE term IN ({$in})", $terms ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one placeholder per term in $in.
			$out[ (string) $r->term ] = (int) $r->df;
		}
		return $out;
	}

	/**
	 * Recounts df for a slice of terms (rolling, daily) and the totals.
	 *
	 * @param int $limit Terms per run.
	 * @return int Terms checked.
	 */
	public static function recount_batch( $limit = 0 ) {
		$limit = $limit > 0 ? $limit : ( 'yes' === get_option( AICXA_Database::OPTION_SEARCH_FULLTEXT ) ? 2000 : 200 );
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$t        = self::t( 'search_terms' );
		$s        = self::t( 'search_index' );
		$cursor   = (string) get_option( self::OPTION_RECOUNT, '' );
		$terms    = (array) $wpdb->get_col( $wpdb->prepare( "SELECT term FROM {$t} WHERE term > %s ORDER BY term ASC LIMIT %d", $cursor, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$fulltext = 'yes' === get_option( AICXA_Database::OPTION_SEARCH_FULLTEXT );
		foreach ( $terms as $term ) {
			$token = AICXA_Tokenizer::PREFIX . $term;
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$df = $fulltext
				? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$s} WHERE MATCH(tokens) AGAINST (%s IN BOOLEAN MODE)", '+' . $token ) )
				: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$s} WHERE tokens LIKE %s", '% ' . $wpdb->esc_like( $token ) . ' %' ) );
			// phpcs:enable
			if ( $df > 0 ) {
				$wpdb->update( $t, array( 'df' => $df ), array( 'term' => $term ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				$wpdb->delete( $t, array( 'term' => $term ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		update_option( self::OPTION_RECOUNT, count( $terms ) < $limit ? '' : (string) end( $terms ), false );
		self::recount_totals();
		return count( $terms );
	}

	/**
	 * Daily maintenance: rolling recount and storage record.
	 *
	 * @return void
	 */
	public static function daily() {
		if ( self::ready() ) {
			self::repair_batch();
			self::recount_batch();
			self::record_storage();
		}
	}

	/**
	 * Finds and re-syncs records whose index rows no longer match their
	 * passages (content changed without the plugin's hooks, e.g. by a direct
	 * database edit or another plugin). Until repaired, such rows are never
	 * used: the search requires the stored passage hash to match.
	 *
	 * @param int $limit Records per run.
	 * @return int Records re-synced.
	 */
	public static function repair_batch( $limit = 200 ) {
		global $wpdb;
		if ( ! self::tables_installed() ) {
			return 0;
		}
		$s = self::t( 'search_index' );
		$c = self::t( 'knowledge_chunks' );
		$k = self::t( 'knowledge' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$kids = array_merge(
			// Changed passages, and rows whose passage no longer exists.
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT s.knowledge_id FROM {$s} s LEFT JOIN {$c} c ON c.id = s.chunk_id WHERE c.id IS NULL OR c.chunk_hash <> s.chunk_hash OR c.knowledge_id <> s.knowledge_id OR s.index_version <> %d LIMIT %d", self::VERSION, $limit ) ),
			// Passages of answerable records missing from the index.
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT c.knowledge_id FROM {$c} c INNER JOIN {$k} k ON k.id = c.knowledge_id LEFT JOIN {$s} s ON s.chunk_id = c.id WHERE s.chunk_id IS NULL AND k.is_excluded = 0 AND k.source_status = 'publish' AND k.last_indexed IS NOT NULL LIMIT %d", $limit ) ),
			// Rows of records that may no longer be used (excluded or unpublished without the hooks).
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT s.knowledge_id FROM {$s} s LEFT JOIN {$k} k ON k.id = s.knowledge_id WHERE k.id IS NULL OR k.is_excluded <> 0 OR k.source_status <> 'publish' LIMIT %d", $limit ) )
		);
		// phpcs:enable
		$kids = array_slice( array_unique( array_map( 'intval', $kids ) ), 0, $limit );
		foreach ( $kids as $kid ) {
			self::sync_knowledge( $kid );
		}
		return count( $kids );
	}

	/**
	 * Settings changed. Synonyms ("Related words") are applied at query time, so
	 * no rebuild is needed (search keeps using the index). A change of the
	 * public contact details or the allow-list re-checks the personal-information
	 * flags in batches, without taking the index offline.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new_settings New settings.
	 * @return void
	 */
	public static function on_settings_changed( $old, $new_settings ) {
		AICXA_Settings::flush_cache();
		AICXA_Tokenizer::reset();
		AICXA_Pii::reset();
		$get = function ( $s, $key ) {
			return is_array( $s ) && isset( $s[ $key ] ) ? $s[ $key ] : '';
		};
		foreach ( array( 'pii_allowlist', 'business_email', 'business_phone' ) as $key ) {
			if ( $get( $old, $key ) !== $get( $new_settings, $key ) && self::tables_installed() ) {
				update_option( self::OPTION_PII_RECHECK, 0, false );
				self::recheck_pii_batch( 3.0 );
				return;
			}
		}
	}

	/**
	 * Re-checks personal-information flags of indexed passages, in batches
	 * (cursor in an option; continued by cron and admin page loads).
	 *
	 * @param float $seconds Time budget.
	 * @return bool Whether the re-check is complete.
	 */
	public static function recheck_pii_batch( $seconds = 2.0 ) {
		global $wpdb;
		$cursor = get_option( self::OPTION_PII_RECHECK, false );
		if ( false === $cursor ) {
			return true;
		}
		$s     = AICXA_Database::table( 'search_index' );
		$c     = AICXA_Database::table( 'knowledge_chunks' );
		$start = microtime( true );
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.chunk_id, s.pii_flag, c.content, c.heading_path, c.chunk_hash FROM {$s} s INNER JOIN {$c} c ON c.id = s.chunk_id WHERE s.chunk_id > %d ORDER BY s.chunk_id ASC LIMIT 200", (int) $cursor ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $r ) {
				$pii  = AICXA_Pii::scan( $r->content . ' ' . $r->heading_path );
				$flag = $pii ? ( AICXA_Pii::approved( $r->chunk_hash ) ? 2 : 1 ) : 0;
				if ( $flag !== (int) $r->pii_flag ) {
					$wpdb->update(
						$s,
						array(
							'pii_flag'   => $flag,
							'pii_reason' => substr( implode( ',', $pii ), 0, 40 ),
						),
						array( 'chunk_id' => $r->chunk_id )
					); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
				$cursor = (int) $r->chunk_id;
			}
		} while ( $rows && microtime( true ) - $start < $seconds );
		if ( ! $rows ) {
			delete_option( self::OPTION_PII_RECHECK );
			return true;
		}
		update_option( self::OPTION_PII_RECHECK, $cursor, false );
		self::schedule( 30 );
		return false;
	}

	/* ------------------------------------------------------------------
	 * Fallback and diagnostics records.
	 * ---------------------------------------------------------------- */

	/**
	 * Counts a request answered by the 1.3.0 search instead of the index.
	 *
	 * @param string $reason building, version, not_installed, switched_off, error.
	 * @param string $detail Error text (admin only; no visitor data).
	 * @return void
	 */
	public static function record_fallback( $reason, $detail = '' ) {
		if ( self::is_bench() ) {
			return;
		}
		$all = get_option( self::OPTION_FALLBACKS, array() );
		$all = is_array( $all ) ? $all : array();
		if ( ! isset( $all[ $reason ] ) ) {
			$all[ $reason ] = array(
				'count' => 0,
				'last'  => 0,
			);
		}
		++$all[ $reason ]['count'];
		$all[ $reason ]['last'] = time();
		if ( '' !== $detail ) {
			$all[ $reason ]['detail'] = mb_substr( sanitize_text_field( $detail ), 0, 300 );
		}
		update_option( self::OPTION_FALLBACKS, $all, false );
	}

	/**
	 * Flagged passages (possible personal information).
	 *
	 * @param int $limit Rows.
	 * @return object[] chunk_id, knowledge_id, pii_flag, pii_reason, title, source_url, heading_path.
	 */
	public static function flagged( $limit = 100 ) {
		global $wpdb;
		if ( ! self::tables_installed() ) {
			return array();
		}
		$s = AICXA_Database::table( 'search_index' );
		$k = AICXA_Database::table( 'knowledge' );
		$c = AICXA_Database::table( 'knowledge_chunks' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.chunk_id, s.knowledge_id, s.pii_flag, s.pii_reason, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url, c.heading_path FROM {$s} s INNER JOIN {$k} k ON k.id = s.knowledge_id INNER JOIN {$c} c ON c.id = s.chunk_id WHERE s.pii_flag > 0 ORDER BY s.pii_flag ASC, s.knowledge_id ASC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Sizes of all plugin tables (data + indexes), and of the FULLTEXT
	 * auxiliary tables where the server reports them.
	 *
	 * @return array{tables:array<string,array{rows:int,data:int,index:int}>,fulltext:array<string,int>|null,total:int,database:int}
	 */
	public static function storage() {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->prefix . 'aicxa_' ) . '%';
		$out  = array(
			'tables'   => array(),
			'fulltext' => null,
			'total'    => 0,
			'database' => 0,
		);
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT table_name AS name, table_rows AS r, data_length AS d, index_length AS i FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name LIKE %s', $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $r ) {
			$out['tables'][ (string) $r->name ] = array(
				'rows'  => (int) $r->r,
				'data'  => (int) $r->d,
				'index' => (int) $r->i,
			);
			$out['total']                      += (int) $r->d + (int) $r->i;
		}
		$out['database'] = (int) $wpdb->get_var( 'SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.TABLES WHERE table_schema = DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// FULLTEXT data lives in auxiliary InnoDB tables (FTS_<table id>_*). Reported
		// only where the database user may read InnoDB's metadata.
		$suppress = $wpdb->suppress_errors( true );
		$fts      = array();
		foreach ( array( 'information_schema.INNODB_SYS_TABLES', 'information_schema.INNODB_TABLES' ) as $meta ) {
			$ids = $wpdb->get_results( $wpdb->prepare( "SELECT NAME AS name, TABLE_ID AS id FROM {$meta} WHERE NAME LIKE %s", '%/' . $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( ! is_array( $ids ) || ! $ids ) {
				continue;
			}
			$space = 'information_schema.INNODB_SYS_TABLES' === $meta ? 'information_schema.INNODB_SYS_TABLESPACES' : 'information_schema.INNODB_TABLESPACES';
			foreach ( $ids as $t ) {
				$hex  = str_pad( strtolower( dechex( (int) $t->id ) ), 16, '0', STR_PAD_LEFT );
				$size = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(FILE_SIZE) FROM {$space} WHERE NAME LIKE %s", '%/fts\\_' . $hex . '\\_%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				if ( null === $size || false === $size ) {
					$size = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(FILE_SIZE) FROM {$space} WHERE NAME LIKE %s", '%/FTS\\_' . strtoupper( $hex ) . '\\_%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				}
				if ( $size ) {
					$fts[ substr( (string) $t->name, strpos( (string) $t->name, '/' ) + 1 ) ] = (int) $size;
				}
			}
			break;
		}
		$wpdb->suppress_errors( $suppress );
		if ( $fts ) {
			$out['fulltext'] = $fts;
			$out['total']   += array_sum( $fts );
		}
		return $out;
	}

	/**
	 * Stores the storage figures (after builds and daily) for the history.
	 *
	 * @return void
	 */
	public static function record_storage() {
		if ( self::is_bench() ) {
			return;
		}
		$history   = get_option( self::OPTION_STORAGE, array() );
		$history   = is_array( $history ) ? $history : array();
		$storage   = self::storage();
		$history[] = array(
			'time'     => time(),
			'total'    => $storage['total'],
			'database' => $storage['database'],
			'passages' => self::stats()['n'],
		);
		update_option( self::OPTION_STORAGE, array_slice( $history, -30 ), false );
	}

	/* ------------------------------------------------------------------
	 * Benchmark store (isolated synthetic data).
	 * ---------------------------------------------------------------- */

	/**
	 * Whether the benchmark tables exist.
	 *
	 * @return bool
	 */
	public static function bench_exists() {
		global $wpdb;
		return AICXA_Database::table_exists( $wpdb->prefix . 'aicxa_bench_search_index' );
	}

	/**
	 * Creates empty benchmark tables (same structure as the live ones).
	 *
	 * @return bool
	 */
	public static function create_benchmark_tables() {
		global $wpdb;
		self::drop_benchmark_tables();
		foreach ( self::BENCH_TABLES as $key ) {
			$ok = $wpdb->query( 'CREATE TABLE ' . $wpdb->prefix . 'aicxa_bench_' . $key . ' LIKE ' . AICXA_Database::table( $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
			if ( false === $ok ) {
				self::drop_benchmark_tables();
				return false;
			}
		}
		update_option( 'aicxa_bench_stats', self::empty_stats(), false );
		return true;
	}

	/**
	 * Drops the benchmark tables (only those).
	 *
	 * @return bool Whether none of them exists afterwards.
	 */
	public static function drop_benchmark_tables() {
		global $wpdb;
		foreach ( self::BENCH_TABLES as $key ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'aicxa_bench_' . $key ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_option( 'aicxa_bench_stats' );
		delete_option( 'aicxa_bench_state' );
		foreach ( self::BENCH_TABLES as $key ) {
			if ( AICXA_Database::table_exists( $wpdb->prefix . 'aicxa_bench_' . $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Options of the search index (uninstall).
	 *
	 * @return void
	 */
	public static function delete_options() {
		foreach ( array( self::OPTION_BUILD, self::OPTION_STATS, self::OPTION_FALLBACKS, self::OPTION_RECOUNT, self::OPTION_BENCHMARK, self::OPTION_STORAGE, self::OPTION_PII_RECHECK, AICXA_Pii::OPTION_APPROVALS, 'aicxa_search_build_lock', 'aicxa_bench_stats', 'aicxa_bench_state' ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( self::HOOK_BUILD );
	}
}
