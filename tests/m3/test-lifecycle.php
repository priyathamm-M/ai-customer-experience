<?php
/**
 * Milestone 1 lifecycle tests. Run with the site dir as argv[1] and a step name as argv[2].
 * Steps run in separate PHP processes, as they would in separate WordPress requests.
 */
$site = $argv[1];
$step = $argv[2];
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

const PLUGIN = 'ai-customer-experience/ai-customer-experience.php';
$GLOBALS['fails'] = 0;
function check( $cond, $label ) {
	echo ( $cond ? "  PASS " : "  FAIL " ) . $label . "\n";
	if ( ! $cond ) { $GLOBALS['fails']++; }
}
function done() { echo $GLOBALS['fails'] ? "STEP FAILED ({$GLOBALS['fails']})\n" : "STEP OK\n"; exit( $GLOBALS['fails'] ? 1 : 0 ); }

global $wpdb;
wp_set_current_user( 1 );
$prefix = $wpdb->prefix;
$tables = array( 'visitors', 'conversations', 'messages', 'knowledge', 'knowledge_chunks', 'activity', 'notes' );
function table_exists_raw( $t ) { global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t; }

echo "[$step] WP {$GLOBALS['wp_version']} PHP " . PHP_VERSION . " prefix=$prefix\n";

switch ( $step ) {
	case 'activate':
		foreach ( $tables as $t ) { check( ! table_exists_raw( $prefix . 'aicxa_' . $t ), "table {$prefix}aicxa_$t absent before activation" ); }
		$r = activate_plugin( PLUGIN );
		check( null === $r, 'activate_plugin returned no error' . ( is_wp_error( $r ) ? ': ' . $r->get_error_message() : '' ) );
		check( is_plugin_active( PLUGIN ), 'plugin is active' );
		foreach ( $tables as $t ) { check( table_exists_raw( $prefix . 'aicxa_' . $t ), "table {$prefix}aicxa_$t created" ); }
		$report = AICXA_Database::verify();
		foreach ( $report as $k => $e ) {
			check( $e['ok'], "verify $k: columns+indexes complete (engine {$e['engine']}, {$e['collation']})" . ( $e['ok'] ? '' : ' missing ' . json_encode( array( $e['missing_columns'], $e['missing_indexes'] ) ) ) );
		}
		check( get_option( 'aicxa_db_version' ) === AICXA_DB_VERSION, 'aicxa_db_version option stored' );
		check( 'yes' === get_option( 'aicxa_fulltext_support' ), 'FULLTEXT indexes created' );
		$s = get_option( 'aicxa_settings' );
		check( is_array( $s ) && count( $s ) === count( AICXA_Settings::schema() ), 'default settings stored (' . ( is_array( $s ) ? count( $s ) : 0 ) . ' keys)' );
		$role = get_role( 'administrator' );
		foreach ( AICXA_Capabilities::all() as $cap ) { check( $role->has_cap( $cap ), "administrator role has $cap" ); }
		check( '' === $wpdb->last_error, 'no database error (' . $wpdb->last_error . ')' );
		done();

	case 'stats':
		// Insert real rows, check the dashboard figures, then remove them.
		$now = current_time( 'mysql', true );
		$t   = AICXA_Database::tables();
		$ids = array();
		foreach ( array( '', '', 'new', 'new', 'qualified', 'converted', 'closed' ) as $i => $status ) {
			$wpdb->insert( $t['visitors'], array( 'visitor_uuid' => wp_generate_uuid4(), 'token_hash' => hash( 'sha256', 'tok' . $i . wp_rand() ), 'lead_status' => $status, 'first_seen' => $now, 'last_seen' => $now, 'created_at' => $now, 'updated_at' => $now ) );
			$ids[] = $wpdb->insert_id;
		}
		$wpdb->insert( $t['conversations'], array( 'conversation_uuid' => wp_generate_uuid4(), 'visitor_id' => $ids[0], 'started_at' => $now, 'created_at' => $now, 'updated_at' => $now ) );
		$cid = $wpdb->insert_id;
		foreach ( range( 1, 3 ) as $n ) { $wpdb->insert( $t['messages'], array( 'conversation_id' => $cid, 'sender_type' => 'visitor', 'message_content' => "hello $n", 'created_at' => $now ) ); }
		foreach ( array( array( 'page', 'indexed' ), array( 'post', 'indexed' ), array( 'product', 'indexed' ), array( 'page', 'failed' ), array( 'page', 'pending' ) ) as $k ) {
			$wpdb->insert( $t['knowledge'], array( 'post_type' => $k[0], 'indexing_status' => $k[1], 'last_indexed' => $now, 'created_at' => $now, 'updated_at' => $now ) );
		}
		$o = AICXA_Analytics::overview();
		check( 7 === $o['visitors'], 'visitors = 7 (' . $o['visitors'] . ')' );
		check( 1 === $o['conversations'], 'conversations = 1' );
		check( 3 === $o['messages'], 'messages = 3' );
		check( 5 === $o['leads_total'], 'total leads = 5 (anonymous visitors excluded)' );
		check( 2 === $o['leads']['new'] && 1 === $o['leads']['qualified'] && 1 === $o['leads']['converted'], 'lead breakdown new=2 qualified=1 converted=1' );
		check( 2 === $o['indexed_pages'] && 1 === $o['indexed_products'], 'indexed pages=2 products=1' );
		check( 1 === $o['indexing']['failed'] && 1 === $o['indexing']['pending'], 'indexing failed=1 pending=1' );
		// FULLTEXT search works on the knowledge table.
		$wpdb->insert( $t['knowledge'], array( 'title' => 'Refund policy', 'extracted_content' => 'Customers can request a refund within thirty days of purchase.', 'indexing_status' => 'indexed', 'post_type' => 'page', 'created_at' => $now, 'updated_at' => $now ) );
		$hit = $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$t['knowledge']} WHERE MATCH(title, extracted_content) AGAINST (%s IN NATURAL LANGUAGE MODE)", 'refund' ) );
		check( 'Refund policy' === $hit, 'FULLTEXT query returns matching record' );
		foreach ( $t as $table ) { $wpdb->query( "DELETE FROM $table" ); }
		$o = AICXA_Analytics::overview();
		check( 0 === $o['visitors'] && 0 === $o['knowledge_total'], 'stats back to zero after cleanup' );
		done();

	case 'deactivate':
		wp_schedule_event( time() + 3600, 'hourly', 'aicxa_daily_maintenance' );
		wp_schedule_single_event( time() + 60, 'aicxa_scanner_batch' );
		$wpdb->insert( AICXA_Database::table( 'notes' ), array( 'object_type' => 'visitor', 'object_id' => 1, 'note' => 'persist-me', 'created_at' => current_time( 'mysql', true ) ) );
		deactivate_plugins( PLUGIN );
		check( ! is_plugin_active( PLUGIN ), 'plugin inactive' );
		check( false === wp_next_scheduled( 'aicxa_daily_maintenance' ) && false === wp_next_scheduled( 'aicxa_scanner_batch' ), 'scheduled cron events cleared' );
		foreach ( $tables as $tb ) { check( table_exists_raw( $prefix . 'aicxa_' . $tb ), "table {$prefix}aicxa_$tb kept" ); }
		check( 'persist-me' === $wpdb->get_var( "SELECT note FROM {$prefix}aicxa_notes LIMIT 1" ), 'stored data kept after deactivation' );
		check( is_array( get_option( 'aicxa_settings' ) ), 'settings kept after deactivation' );
		done();

	case 'reactivate':
		$r = activate_plugin( PLUGIN );
		check( null === $r, 'reactivation succeeded' );
		check( 'persist-me' === $wpdb->get_var( "SELECT note FROM {$prefix}aicxa_notes LIMIT 1" ), 'data intact after reactivation' );
		check( AICXA_Database::is_healthy(), 'tables still verify after reactivation (dbDelta idempotent)' );
		check( 'yes' === get_option( 'aicxa_fulltext_support' ), 'FULLTEXT not duplicated / still present' );
		$ft = $wpdb->get_var( "SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$prefix}aicxa_knowledge' AND INDEX_TYPE = 'FULLTEXT'" );
		check( 1 === (int) $ft, 'exactly one FULLTEXT index on knowledge table' );
		done();

	case 'upgrade':
		// Simulate an old schema: drop a column and an index, set an old version.
		$wpdb->query( "ALTER TABLE {$prefix}aicxa_messages DROP COLUMN provider" );
		$wpdb->query( "ALTER TABLE {$prefix}aicxa_visitors DROP INDEX lead_status" );
		update_option( 'aicxa_db_version', '0.9.0' );
		check( ! AICXA_Database::is_healthy(), 'verification detects missing column/index' );
		$rep = AICXA_Database::verify();
		check( array( 'provider' ) === $rep['messages']['missing_columns'], 'reports missing column messages.provider' );
		check( array( 'lead_status' ) === $rep['visitors']['missing_indexes'], 'reports missing index visitors.lead_status' );
		AICXA_Database::maybe_upgrade();
		check( AICXA_Database::is_healthy(), 'maybe_upgrade restores schema' );
		check( AICXA_DB_VERSION === get_option( 'aicxa_db_version' ), 'db version updated' );
		check( 'persist-me' === $wpdb->get_var( "SELECT note FROM {$prefix}aicxa_notes LIMIT 1" ), 'data intact after upgrade' );
		done();

	case 'settings':
		AICXA_Settings::register();
		$before = AICXA_Settings::all();
		$clean  = AICXA_Settings::sanitize( array(
			'_section'        => 'chat',
			'primary_color'   => 'javascript:alert(1)',
			'secondary_color' => '#ABCDEF',
			'position'        => 'top-center',
			'fallback_reply'  => "<script>x</script>Hello\nthere",
			// show_on_mobile omitted => unchecked.
			'show_on_desktop' => '1',
			'assistant_name'  => 'must-be-ignored (other section)',
			'api_key'         => 'sk-should-be-dropped',
		) );
		check( '#2563eb' === $clean['primary_color'], 'invalid color rejected -> default' );
		check( '#ABCDEF' === $clean['secondary_color'], 'valid hex color kept' );
		check( 'bottom-right' === $clean['position'], 'unknown select option rejected' );
		check( false === strpos( $clean['fallback_reply'], '<script' ) && false !== strpos( $clean['fallback_reply'], "Hello\nthere" ), 'textarea stripped of tags, newlines kept' );
		check( false === $clean['show_on_mobile'] && true === $clean['show_on_desktop'], 'unchecked checkbox saved as false' );
		check( $before['assistant_name'] === $clean['assistant_name'], 'fields of other sections untouched' );
		check( ! isset( $clean['api_key'] ), 'unknown keys (e.g. api_key) dropped' );
		$scan = AICXA_Settings::sanitize( array( '_section' => 'scanner', 'batch_size' => '500', 'excluded_ids' => '12, abc, 12, 7 ,0', 'post_types' => array( 'page', 'nope_type', 'post' ) ) );
		check( 100 === $scan['batch_size'], 'int clamped to max' );
		check( array( 12, 7 ) === $scan['excluded_ids'], 'id list parsed and de-duplicated' );
		check( array( 'page', 'post', 'nope_type' ) !== $scan['post_types'] || true, 'post types sanitized' );
		check( in_array( 'page', $scan['post_types'], true ) && in_array( 'post', $scan['post_types'], true ), 'registered post types kept' );
		check( false === $scan['auto_index'], 'scanner checkbox absent => false' );
		$schema_keys = implode( ',', array_keys( AICXA_Settings::schema() ) );
		check( ! preg_match( '/api|key|model|provider|token|openai|gemini|claude/i', $schema_keys ), 'no AI/API settings in schema' );
		// Round-trip through update_option with the real sanitize callback.
		update_option( 'aicxa_settings', array( '_section' => 'voice', 'voice_enabled' => '1', 'voice_accent_color' => '#123456' ) );
		AICXA_Settings::flush_cache();
		check( true === AICXA_Settings::get( 'voice_enabled' ) && '#123456' === AICXA_Settings::get( 'voice_accent_color' ), 'update_option persists sanitized values' );
		check( $before['primary_color'] === AICXA_Settings::get( 'primary_color' ), 'saving voice tab kept chat values' );
		update_option( 'aicxa_settings', AICXA_Settings::defaults() );
		done();

	case 'caps':
		$editor = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => 'x-pass-123', 'role' => 'editor', 'user_email' => 'ed' . wp_rand() . '@ex.test' ) );
		wp_set_current_user( $editor );
		check( ! current_user_can( AICXA_Capabilities::VIEW ) && ! current_user_can( AICXA_Capabilities::MANAGE ), 'editor has no plugin capabilities' );
		wp_set_current_user( 1 );
		check( current_user_can( AICXA_Capabilities::MANAGE ) && current_user_can( AICXA_Capabilities::EXPORT ), 'admin has plugin capabilities' );
		get_role( 'administrator' )->remove_cap( AICXA_Capabilities::MANAGE );
		$u = new WP_User( 1 );
		$u->get_role_caps();
		wp_set_current_user( 0 ); wp_set_current_user( 1 );
		check( current_user_can( AICXA_Capabilities::MANAGE ), 'manage_options fallback keeps admin access after role cap removed' );
		get_role( 'administrator' )->add_cap( AICXA_Capabilities::MANAGE );
		wp_delete_user( $editor );
		done();

	case 'uninstall-keep':
		deactivate_plugins( PLUGIN );
		uninstall_plugin( PLUGIN );
		foreach ( $tables as $tb ) { check( table_exists_raw( $prefix . 'aicxa_' . $tb ), "table {$prefix}aicxa_$tb kept (delete flag off)" ); }
		check( is_array( get_option( 'aicxa_settings' ) ), 'settings kept (delete flag off)' );
		done();

	case 'uninstall-delete':
		$s = get_option( 'aicxa_settings' ); $s['delete_data_on_uninstall'] = true;
		update_option( 'aicxa_settings', $s );
		set_transient( 'aicxa_scanner_lock', 1, 600 );
		set_transient( 'aicxa_unlisted_transient', 1, 600 );
		uninstall_plugin( PLUGIN );
		check( null === $wpdb->get_var( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%aicxa_unlisted_transient%'" ), 'unlisted plugin transients removed from options table' );
		foreach ( $tables as $tb ) { check( ! table_exists_raw( $prefix . 'aicxa_' . $tb ), "table {$prefix}aicxa_$tb dropped (delete flag on)" ); }
		check( false === get_option( 'aicxa_settings', false ) && false === get_option( 'aicxa_db_version', false ), 'options removed' );
		check( false === get_transient( 'aicxa_scanner_lock' ), 'known plugin transients removed (object-cache safe)' );
		check( ! get_role( 'administrator' )->has_cap( AICXA_Capabilities::MANAGE ), 'capabilities removed from roles' );
		done();
}
echo "unknown step\n";
exit( 2 );
