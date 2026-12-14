<?php
/**
 * Database schema, installation, upgrades and verification.
 *
 * All tables use $wpdb->prefix, so custom prefixes and per-site multisite
 * prefixes work. Relationships are indexed columns; cascading deletes are
 * performed in application code (dbDelta does not manage FOREIGN KEYs).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database manager.
 */
final class AICXA_Database {

	const OPTION_DB_VERSION = 'aicxa_db_version';
	const OPTION_FULLTEXT   = 'aicxa_fulltext_support';
	const OPTION_LOCK       = 'aicxa_db_upgrade_lock';
	const OPTION_LAST_ERROR = 'aicxa_db_last_error';
	const RETRY_TRANSIENT   = 'aicxa_db_upgrade_retry';

	/**
	 * Logical table keys (without prefix).
	 *
	 * @var string[]
	 */
	const TABLES = array( 'visitors', 'conversations', 'messages', 'knowledge', 'knowledge_chunks', 'activity', 'notes' );

	/**
	 * Full table name for a logical key, e.g. 'visitors' => 'wp_aicxa_visitors'.
	 *
	 * @param string $key Logical table key.
	 * @return string
	 */
	public static function table( $key ) {
		global $wpdb;
		return $wpdb->prefix . 'aicxa_' . $key;
	}

	/**
	 * All full table names keyed by logical key.
	 *
	 * @return array<string,string>
	 */
	public static function tables() {
		$out = array();
		foreach ( self::TABLES as $key ) {
			$out[ $key ] = self::table( $key );
		}
		return $out;
	}

	/**
	 * CREATE TABLE statements in dbDelta format.
	 *
	 * @return array<string,string> Keyed by logical table key.
	 */
	public static function schema() {
		global $wpdb;

		$collate = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = array();

		$sql['visitors'] = "CREATE TABLE {$t['visitors']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor_uuid char(36) NOT NULL,
  token_hash char(64) NOT NULL,
  name varchar(191) DEFAULT NULL,
  email varchar(191) DEFAULT NULL,
  phone varchar(50) DEFAULT NULL,
  company varchar(191) DEFAULT NULL,
  lead_status varchar(20) NOT NULL DEFAULT '',
  lead_source varchar(20) NOT NULL DEFAULT '',
  lead_at datetime DEFAULT NULL,
  lead_status_at datetime DEFAULT NULL,
  visitor_status varchar(20) NOT NULL DEFAULT 'active',
  page_views int(10) unsigned NOT NULL DEFAULT 0,
  message_count int(10) unsigned NOT NULL DEFAULT 0,
  first_page_url text DEFAULT NULL,
  last_page_url text DEFAULT NULL,
  conversation_count int(10) unsigned NOT NULL DEFAULT 0,
  device_type varchar(10) NOT NULL DEFAULT '',
  consent_at datetime DEFAULT NULL,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY visitor_uuid (visitor_uuid),
  UNIQUE KEY token_hash (token_hash),
  KEY email (email),
  KEY lead_status (lead_status),
  KEY lead_at (lead_at),
  KEY visitor_status (visitor_status),
  KEY last_seen (last_seen),
  KEY created_at (created_at)
) $collate;";

		$sql['conversations'] = "CREATE TABLE {$t['conversations']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_uuid char(36) NOT NULL,
  visitor_id bigint(20) unsigned NOT NULL,
  session_id varchar(64) NOT NULL DEFAULT '',
  source_url text DEFAULT NULL,
  source_url_hash char(32) NOT NULL DEFAULT '',
  source_title varchar(255) NOT NULL DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT 'chat',
  status varchar(20) NOT NULL DEFAULT 'open',
  message_count int(10) unsigned NOT NULL DEFAULT 0,
  last_message_at datetime DEFAULT NULL,
  started_at datetime NOT NULL,
  ended_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY conversation_uuid (conversation_uuid),
  KEY visitor_id (visitor_id),
  KEY session_id (session_id),
  KEY status (status),
  KEY channel (channel),
  KEY started_at (started_at),
  KEY source_url_hash (source_url_hash)
) $collate;";

		$sql['messages'] = "CREATE TABLE {$t['messages']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL,
  sender_type varchar(20) NOT NULL,
  message_content text NOT NULL,
  message_type varchar(20) NOT NULL DEFAULT 'text',
  provider varchar(40) NOT NULL DEFAULT '',
  metadata longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY conversation_created (conversation_id,created_at),
  KEY sender_type (sender_type),
  KEY created_at (created_at)
) $collate;";

		$sql['knowledge'] = "CREATE TABLE {$t['knowledge']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_type varchar(20) NOT NULL DEFAULT 'post',
  post_type varchar(40) NOT NULL DEFAULT '',
  content_role varchar(20) NOT NULL DEFAULT '',
  title text DEFAULT NULL,
  source_url text DEFAULT NULL,
  url_hash char(32) NOT NULL DEFAULT '',
  extracted_content longtext DEFAULT NULL,
  structured_data longtext DEFAULT NULL,
  manual_content longtext DEFAULT NULL,
  manual_title text DEFAULT NULL,
  manual_data longtext DEFAULT NULL,
  manual_updated_at datetime DEFAULT NULL,
  manual_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  manual_base_hash char(64) NOT NULL DEFAULT '',
  has_override tinyint(1) unsigned NOT NULL DEFAULT 0,
  is_locked tinyint(1) unsigned NOT NULL DEFAULT 0,
  is_excluded tinyint(1) unsigned NOT NULL DEFAULT 0,
  indexing_status varchar(20) NOT NULL DEFAULT 'pending',
  queue_source varchar(10) NOT NULL DEFAULT '',
  extractor varchar(20) NOT NULL DEFAULT '',
  source_status varchar(20) NOT NULL DEFAULT 'publish',
  sku varchar(100) NOT NULL DEFAULT '',
  error_message text DEFAULT NULL,
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  locked_until datetime DEFAULT NULL,
  content_hash char(64) NOT NULL DEFAULT '',
  source_modified datetime DEFAULT NULL,
  word_count int(10) unsigned NOT NULL DEFAULT 0,
  last_indexed datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY source (source_type,post_id),
  KEY post_type (post_type),
  KEY content_role (content_role),
  KEY indexing_status (indexing_status),
  KEY status_queue (indexing_status,queue_source),
  KEY url_hash (url_hash),
  KEY last_indexed (last_indexed),
  KEY source_modified (source_modified),
  KEY source_status (source_status),
  KEY is_excluded (is_excluded),
  KEY has_override (has_override),
  KEY sku (sku)
) $collate;";

		$sql['knowledge_chunks'] = "CREATE TABLE {$t['knowledge_chunks']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  knowledge_id bigint(20) unsigned NOT NULL,
  chunk_index smallint(5) unsigned NOT NULL DEFAULT 0,
  heading_path text DEFAULT NULL,
  content text NOT NULL,
  char_count int(10) unsigned NOT NULL DEFAULT 0,
  chunk_hash char(64) NOT NULL DEFAULT '',
  chunk_source varchar(10) NOT NULL DEFAULT 'extracted',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY knowledge_chunk (knowledge_id,chunk_index),
  KEY chunk_hash (chunk_hash)
) $collate;";

		$sql['activity'] = "CREATE TABLE {$t['activity']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  session_id varchar(64) NOT NULL DEFAULT '',
  activity_type varchar(40) NOT NULL,
  source_url text DEFAULT NULL,
  url_hash char(32) NOT NULL DEFAULT '',
  metadata longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY visitor_id (visitor_id),
  KEY conversation_id (conversation_id),
  KEY activity_type (activity_type),
  KEY url_hash (url_hash),
  KEY created_at (created_at)
) $collate;";

		$sql['notes'] = "CREATE TABLE {$t['notes']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY object (object_type,object_id),
  KEY user_id (user_id)
) $collate;";

		return $sql;
	}

	/**
	 * Expected columns per table, derived from the schema.
	 *
	 * @return array<string,string[]>
	 */
	public static function expected_columns() {
		$out = array();
		foreach ( self::schema() as $key => $sql ) {
			preg_match_all( '/^\s{2}([a-z_]+)\s+(?:bigint|char|varchar|text|longtext|int|tinyint|smallint|datetime)/m', $sql, $m );
			$out[ $key ] = $m[1];
		}
		return $out;
	}

	/**
	 * Expected index names per table, derived from the schema.
	 *
	 * @return array<string,string[]>
	 */
	public static function expected_indexes() {
		$out = array();
		foreach ( self::schema() as $key => $sql ) {
			preg_match_all( '/^\s{2}(?:UNIQUE )?KEY ([a-z_]+) \(/m', $sql, $m );
			$out[ $key ] = array_merge( array( 'PRIMARY' ), $m[1] );
		}
		return $out;
	}

	/**
	 * FULLTEXT indexes added after dbDelta when the server supports them.
	 *
	 * @return array<string,array<string,string>> table key => index name => column list.
	 */
	public static function fulltext_indexes() {
		return array(
			'knowledge'        => array( 'ft_content' => 'title,extracted_content' ),
			'knowledge_chunks' => array( 'ft_chunk' => 'content' ),
		);
	}

	/**
	 * Creates or updates all tables (idempotent; dbDelta only adds).
	 *
	 * @return bool Whether all tables verified afterwards.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// One upgrade at a time: a second request arriving mid-upgrade skips it.
		if ( ! add_option( self::OPTION_LOCK, time(), '', false ) ) {
			if ( ( time() - (int) get_option( self::OPTION_LOCK, 0 ) ) < 600 ) {
				return false;
			}
			update_option( self::OPTION_LOCK, time(), false ); // Stale lock from an interrupted request.
		}

		$from   = (string) get_option( self::OPTION_DB_VERSION, '' );
		$errors = array();
		foreach ( self::schema() as $key => $sql ) {
			$wpdb->last_error = '';
			dbDelta( $sql );
			if ( '' !== $wpdb->last_error ) {
				$errors[] = $key . ': ' . $wpdb->last_error;
			}
		}

		self::maybe_add_fulltext();

		$healthy = self::is_healthy();
		if ( $healthy ) {
			self::upgrade_data( $from );
			update_option( self::OPTION_DB_VERSION, AICXA_DB_VERSION, true );
			delete_option( self::OPTION_LAST_ERROR );
			delete_transient( self::RETRY_TRANSIENT );
		} else {
			// Keep the old version so the upgrade is retried; wait an hour between automatic attempts.
			update_option(
				self::OPTION_LAST_ERROR,
				array(
					'from'   => $from,
					'to'     => AICXA_DB_VERSION,
					'time'   => time(),
					'errors' => array_map( 'sanitize_text_field', $errors ),
				),
				false
			);
			set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
		}

		delete_option( self::OPTION_LOCK );

		return $healthy;
	}

	/**
	 * Data changes that accompany a schema upgrade. Each step is idempotent.
	 *
	 * @param string $from Previous schema version ('' for a new install).
	 * @return void
	 */
	private static function upgrade_data( $from ) {
		global $wpdb;
		if ( '' === (string) $from ) {
			return;
		}
		if ( version_compare( $from, '1.3.0', '<' ) ) {
			$v = self::table( 'visitors' );
			$c = self::table( 'conversations' );
			$m = self::table( 'messages' );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			// Visitors that already had a lead status keep it; record when they became a lead.
			$wpdb->query( "UPDATE {$v} SET lead_at = created_at, lead_source = 'manual' WHERE lead_status <> '' AND lead_at IS NULL" );
			$wpdb->query( "UPDATE {$v} vv SET message_count = (SELECT COUNT(*) FROM {$m} mm INNER JOIN {$c} cc ON cc.id = mm.conversation_id WHERE cc.visitor_id = vv.id AND mm.sender_type = 'visitor')" );
			// phpcs:enable
			// Default texts are translated strings, so they are compared after "init" (see AICXA_Settings::run_pending_upgrade()).
			update_option( AICXA_Settings::PENDING_UPGRADE, $from, false );
		}
	}

	/**
	 * Runs install() when the stored schema version differs from the code.
	 *
	 * Activation hooks do not run on plugin updates, so this is checked on
	 * every load (a single autoloaded option read). Schema changes are
	 * additive (dbDelta adds columns and indexes, never drops them), so an
	 * interrupted upgrade is completed by the next run.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::OPTION_DB_VERSION ) !== AICXA_DB_VERSION && ! get_transient( self::RETRY_TRANSIENT ) ) {
			self::install();
		}
	}

	/**
	 * Adds FULLTEXT indexes when supported; records the result.
	 *
	 * Failure is not fatal: search falls back to LIKE queries.
	 *
	 * @return bool Whether all FULLTEXT indexes exist.
	 */
	public static function maybe_add_fulltext() {
		global $wpdb;

		$all_ok = true;

		foreach ( self::fulltext_indexes() as $key => $indexes ) {
			$table = self::table( $key );
			foreach ( $indexes as $name => $columns ) {
				if ( self::index_exists( $table, $name ) ) {
					continue;
				}
				$suppress = $wpdb->suppress_errors( true );
				// Table, index and column names come from constants above, not user input.
				$result = $wpdb->query( "ALTER TABLE `{$table}` ADD FULLTEXT KEY `{$name}` ({$columns})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				$wpdb->suppress_errors( $suppress );
				if ( false === $result ) {
					$all_ok = false;
				}
			}
		}

		update_option( self::OPTION_FULLTEXT, $all_ok ? 'yes' : 'no', true );

		return $all_ok;
	}

	/**
	 * Whether an index exists on a table.
	 *
	 * @param string $table Full table name.
	 * @param string $name  Index name.
	 * @return bool
	 */
	public static function index_exists( $table, $name ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return null !== $row;
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	public static function table_exists( $table ) {
		global $wpdb;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $found === $table;
	}

	/**
	 * Compares the live database with the expected schema.
	 *
	 * @return array<string,array> Per logical table: name, exists, rows, missing_columns, missing_indexes, ok.
	 */
	public static function verify() {
		global $wpdb;

		$report   = array();
		$columns  = self::expected_columns();
		$indexes  = self::expected_indexes();
		$fulltext = 'yes' === get_option( self::OPTION_FULLTEXT );

		foreach ( self::tables() as $key => $table ) {
			$entry = array(
				'name'            => $table,
				'exists'          => self::table_exists( $table ),
				'rows'            => 0,
				'engine'          => '',
				'collation'       => '',
				'missing_columns' => array(),
				'missing_indexes' => array(),
				'ok'              => false,
			);

			if ( $entry['exists'] ) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				$live_cols     = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
				$live_idx      = array_unique( $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 ) );
				$status        = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
				$entry['rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
				// phpcs:enable

				$expected_idx = $indexes[ $key ];
				if ( $fulltext && isset( self::fulltext_indexes()[ $key ] ) ) {
					$expected_idx = array_merge( $expected_idx, array_keys( self::fulltext_indexes()[ $key ] ) );
				}

				$entry['missing_columns'] = array_values( array_diff( $columns[ $key ], $live_cols ) );
				$entry['missing_indexes'] = array_values( array_diff( $expected_idx, $live_idx ) );
				$entry['engine']          = $status ? (string) $status->Engine : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$entry['collation']       = $status ? (string) $status->Collation : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$entry['ok']              = empty( $entry['missing_columns'] ) && empty( $entry['missing_indexes'] );
			}

			$report[ $key ] = $entry;
		}

		return $report;
	}

	/**
	 * Whether every table passes verification.
	 *
	 * @return bool
	 */
	public static function is_healthy() {
		foreach ( self::verify() as $entry ) {
			if ( ! $entry['ok'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Drops all plugin tables. Used only by uninstall when the admin opted in.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_option( self::OPTION_DB_VERSION );
		delete_option( self::OPTION_FULLTEXT );
		delete_option( self::OPTION_LOCK );
		delete_option( self::OPTION_LAST_ERROR );
	}

	/**
	 * Adds plugin tables to the list WordPress drops when a multisite site is deleted.
	 *
	 * @param string[] $tables Tables to drop.
	 * @return string[]
	 */
	public static function filter_drop_tables( $tables ) {
		return array_merge( $tables, array_values( self::tables() ) );
	}
}
