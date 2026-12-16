<?php
/**
 * Failed 1.4.0 table creation, retry, uninstall. Usage: php migration-failure.php <site> block|blocked|unblock|uninstall-keep|uninstall-delete
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REMOTE_ADDR'] = '198.51.100.152';
require $argv[1] . '/wp-load.php';
wp_cache_flush();
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$t = $wpdb->prefix . 'aicxa_search_index';
$q = 'What hardware do your dedicated servers have?';
switch ( $argv[2] ) {
	case 'block': // On 1.3.0: a view occupies the new table's name, so CREATE TABLE fails.
		$wpdb->query( "CREATE VIEW {$t} AS SELECT 1 AS chunk_id" );
		check( (bool) $wpdb->get_var( "SHOW FULL TABLES WHERE Table_type = 'VIEW' AND Tables_in_" . DB_NAME . " = '{$t}'" ), 'a view named like the new table exists (simulated failure)' );
		break;
	case 'blocked':
		check( '1.4.0' === AICXA_VERSION, 'plugin files are 1.4.0' );
		check( '1.3.0' === get_option( 'aicxa_db_version' ), 'schema version not raised after the failed table creation (' . get_option( 'aicxa_db_version' ) . ')' );
		check( ! empty( get_option( 'aicxa_db_last_error' ) ), 'the error is recorded for Diagnostics' );
		check( ! AICXA_Search_Index::ready() && 'not_installed' === AICXA_Search_Index::not_ready_reason(), 'index not used' );
		wp_set_current_user( 0 );
		$r = AICXA_Responder::reply( $q );
		check( 'knowledge' === $r['source'] && false !== strpos( $r['text'], 'Intel Xeon' ), 'chat still answers with the 1.3.0 search' );
		$e = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q ) );
		check( 'legacy' === $e['engine'], 'engine: 1.3.0 search' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'knowledge', 'knowledge_chunks' ) as $tt ) { check( null !== $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_{$tt}" ), "existing table {$tt} intact" ); }
		check( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_knowledge_chunks" ) > 0, 'Knowledge Base passages kept' );
		break;
	case 'unblock':
		$wpdb->query( "DROP VIEW {$t}" );
		delete_transient( 'aicxa_db_retry' );
		delete_transient( AICXA_Database::RETRY_TRANSIENT );
		AICXA_Database::maybe_upgrade();
		wp_cache_flush();
		check( '1.4.0' === get_option( 'aicxa_db_version' ) && AICXA_Database::is_healthy(), 'after the cause is removed, the upgrade completes on retry' );
		do { $b = AICXA_Search_Index::build_batch( 2 ); } while ( 'complete' !== $b['status'] );
		$e = AICXA_Retriever::search( AICXA_Query_Analyzer::analyze( $q ) );
		check( 'index' === $e['engine'] && 'answer' === $e['status'], 'index built and used' );
		break;
	case 'uninstall-keep':
	case 'uninstall-delete':
		$delete = 'uninstall-delete' === $argv[2];
		$s = get_option( 'aicxa_settings' ); $s['delete_data_on_uninstall'] = $delete; update_option( 'aicxa_settings', $s );
		AICXA_Search_Index::create_benchmark_tables();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_set_current_user( 1 );
		deactivate_plugins( 'ai-customer-experience/ai-customer-experience.php' );
		uninstall_plugin( 'ai-customer-experience/ai-customer-experience.php' );
		wp_cache_flush();
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'aicxa_' ) . '%' ) );
		$opts   = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'aicxa\\_%' AND option_name NOT LIKE '\\_transient%' AND option_name <> 'aicxa_fixture_ids'" ); // aicxa_fixture_ids: written by the test fixtures, not the plugin.
		if ( $delete ) {
			check( ! $tables, 'delete data on uninstall: every plugin table removed, including search and synthetic tables (' . implode( ',', $tables ) . ')' );
			check( ! $opts, 'every plugin option removed (' . implode( ',', $opts ) . ')' );
		} else {
			check( in_array( $wpdb->prefix . 'aicxa_search_index', $tables, true ) && in_array( $wpdb->prefix . 'aicxa_messages', $tables, true ), 'keep data on uninstall: all tables kept' );
			check( in_array( 'aicxa_settings', $opts, true ), 'settings kept' );
			check( ! wp_next_scheduled( 'aicxa_search_build' ), 'no scheduled search build left behind' );
		}
		break;
}
echo "RESULT: {$p} passed, {$f} failed\n";
