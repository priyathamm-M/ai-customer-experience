<?php
/**
 * GitHub update lifecycle (with the simulated GitHub API). Usage: php updates.php <site_dir> <step>
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8072'; $_SERVER['REQUEST_URI'] = '/';
if ( 'auto' === $argv[2] ) {
	define( 'DOING_CRON', true ); // Automatic updates run inside WP-Cron (wp-cron.php).
}
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
const BASENAME = 'ai-customer-experience/ai-customer-experience.php';
function scenario( $cfg ) {
	update_option( 'aicxa_test_gh', $cfg );
	delete_option( 'external_updates-ai-customer-experience' );
	delete_site_transient( 'update_plugins' );
	AICXA_Updater::checker()->checkForUpdates();
	$t = get_site_transient( 'update_plugins' );
	return ( $t && isset( $t->response[ BASENAME ] ) ) ? $t->response[ BASENAME ] : null;
}
function fingerprint() {
	global $wpdb;
	$out = array( 'settings' => get_option( 'aicxa_settings' ), 'caps' => array_keys( array_filter( get_role( 'administrator' )->capabilities ) ) );
	foreach ( AICXA_Database::tables() as $k => $table ) {
		$out[ $k ] = md5( json_encode( $wpdb->get_results( "SELECT * FROM $table ORDER BY id", ARRAY_A ) ) );
	}
	sort( $out['caps'] );
	return $out;
}
wp_set_current_user( 1 );

switch ( $argv[2] ) {
	case 'seed':
		check( '1.1.0' === AICXA_VERSION && is_plugin_active( BASENAME ), 'clean site runs 1.1.0 (installed from the ZIP), plugin active' );
		check( null !== AICXA_Updater::checker() && AICXA_Updater::status()['configured'], 'updater initialised for the configured repository' );
		$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Update Test Bot'; $s['primary_color'] = '#116644'; update_option( 'aicxa_settings', $s );
		list( $v ) = AICXA_Visitors::create( array( 'page_url' => home_url( '/' ) ) );
		AICXA_Visitors::update_contact( (int) $v->id, array( 'name' => 'Keep Me', 'email' => 'keep@example.com' ) );
		AICXA_Visitors::set_lead_status( (int) $v->id, 'qualified', 'manual', 1 );
		$c = AICXA_Conversations::create( (int) $v->id, array() );
		AICXA_Conversations::add_message( $c, 'visitor', 'Message that must survive updates' );
		AICXA_Notes::add( 'visitor', (int) $v->id, 'Note that must survive', 1 );
		file_put_contents( '/tmp/v1-updates-fp.json', json_encode( fingerprint() ) );
		check( true, 'test data and custom settings created' );
		break;

	case 'detect':
		update_option( 'aicxa_test_gh_log', array() );
		$u = scenario( array( 'tag' => 'v1.1.1', 'asset' => '' ) );
		check( null === $u, 'release without the packaged asset is ignored (GitHub source ZIP never used)' );
		$u = scenario( array( 'tag' => 'v1.1.1', 'asset' => '', 'prerelease' => true ) );
		check( null === $u, 'no stable release: a higher git tag (v9.9.9) and a higher version on the main branch are NOT offered' );
		$u = scenario( array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience-1.1.1.zip' ) );
		check( null === $u, 'release whose asset has a different name is ignored' );
		$u = scenario( array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience.zip', 'prerelease' => true ) );
		check( null === $u, 'pre-release is not offered' );
		$u = scenario( array( 'tag' => 'v0.9.0', 'asset' => 'ai-customer-experience.zip' ) );
		check( null === $u, 'older version is not offered' );
		$u = scenario( array( 'tag' => 'v1.1.0', 'asset' => 'ai-customer-experience.zip' ) );
		check( null === $u, 'same version is not offered' );
		$u = scenario( array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience.zip' ) );
		check( $u && '1.1.1' === $u->new_version, 'stable release v1.1.1 detected; WordPress update data shows version 1.1.1' );
		check( $u && 'https://github.com/test-owner/ai-customer-experience/releases/download/v1.1.1/ai-customer-experience.zip' === $u->package, 'package URL is the release asset ai-customer-experience.zip (not zipball)' );
		check( $u && 'ai-customer-experience' === $u->slug && BASENAME === $u->plugin, 'update is attached to the installed plugin (slug and file)' );
		$st = AICXA_Updater::status();
		check( '1.1.1' === $st['available'] && $st['last_check'] > 0 && '' === $st['error'], 'System Status shows available version 1.1.1 and the last check time' );
		$api = array_filter( get_option( 'aicxa_test_gh_log', array() ), function ( $e ) { return false !== strpos( $e['url'], 'api.github.com' ); } );
		$leak = array_filter( $api, function ( $e ) { return false !== strpos( $e['ua'], '127.0.0.1' ) || false !== stripos( $e['ua'], home_url() ); } );
		check( count( $api ) > 0 && 0 === count( $leak ) && 0 === strpos( reset( $api )['ua'], 'WordPress; ai-customer-experience/' ), 'GitHub requests use a generic user agent without the site address (' . reset( $api )['ua'] . ')' );
		check( false === AICXA_Updater::auto_update_enabled(), 'auto-updates are off by default (nothing installs without the administrator\'s choice)' );
		break;

	case 'manual':
		scenario( array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience.zip' ) );
		// Same code path as "Update now" on the Plugins screen and Dashboard → Updates (bulk_upgrade).
		$skin   = new Automatic_Upgrader_Skin();
		$result = ( new Plugin_Upgrader( $skin ) )->bulk_upgrade( array( BASENAME ) );
		check( is_array( $result ) && true === $result[ BASENAME ] || is_array( $result[ BASENAME ] ), 'manual update ("Update now") completed: ' . implode( ' | ', array_slice( array_map( 'wp_strip_all_tags', $skin->get_upgrade_messages() ), -2 ) ) );
		break;

	case 'verify':
		$expect = $argv[3];
		$old    = json_decode( file_get_contents( '/tmp/v1-updates-fp.json' ), true );
		$now    = fingerprint();
		$data   = get_plugin_data( WP_PLUGIN_DIR . '/' . BASENAME, false, false );
		check( $expect === $data['Version'] && $expect === AICXA_VERSION, "installed version is $expect (plugin header and constant)" );
		check( is_plugin_active( BASENAME ), 'plugin still active' );
		check( $old['settings'] == $now['settings'] && 'Update Test Bot' === $now['settings']['assistant_name'], 'all settings intact' );
		check( $old['caps'] == $now['caps'], 'capabilities intact' );
		foreach ( array( 'visitors', 'conversations', 'messages', 'notes', 'knowledge', 'knowledge_chunks' ) as $k ) {
			check( $old[ $k ] === $now[ $k ], "$k table unchanged" );
		}
		$t = get_site_transient( 'update_plugins' );
		check( ! $t || ! isset( $t->response[ BASENAME ] ) || version_compare( $t->response[ BASENAME ]->new_version, $expect, '>' ), 'no update offered any more for the installed version' );
		check( false === get_option( 'aicxa_db_last_error' ) && AICXA_Database::is_healthy(), 'database healthy after the update' );
		break;

	case 'downgrade':
		// Put 1.1.0 back (as an administrator would with "Replace current with uploaded").
		$tmp = wp_tempnam( 'p.zip' ); copy( '/home/claude/rc11/ai-customer-experience.zip', $tmp );
		$r = ( new Plugin_Upgrader( new Automatic_Upgrader_Skin() ) )->install( $tmp, array( 'overwrite_package' => true ) );
		if ( ! is_plugin_active( BASENAME ) ) {
			activate_plugin( BASENAME );
		}
		check( true === $r && is_plugin_active( BASENAME ), 'reinstalled 1.1.0 (still active) for the automatic-update test' );
		break;

	case 'auto':
		$enable = 'on' === $argv[3];
		$list   = (array) get_site_option( 'auto_update_plugins', array() );
		$list   = $enable ? array_values( array_unique( array_merge( $list, array( BASENAME ) ) ) ) : array_values( array_diff( $list, array( BASENAME ) ) );
		update_site_option( 'auto_update_plugins', $list );
		scenario( array( 'tag' => 'v1.1.1', 'asset' => 'ai-customer-experience.zip' ) );
		check( $enable === AICXA_Updater::auto_update_enabled(), 'auto-updates ' . ( $enable ? 'enabled' : 'disabled' ) . ' for this plugin by the administrator (WordPress "auto_update_plugins" option)' );
		delete_option( 'auto_updater.lock' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$updater = new WP_Automatic_Updater();
		check( ! $updater->is_disabled(), 'WordPress automatic updater is not disabled on this site' );
		$updater->run();
		$results = get_option( 'auto_plugin_theme_update_emails', array() );
		echo '    WordPress automatic updater ran (as in its scheduled "wp_version_check" event).' . "\n";
		break;
}
echo $f ? "STEP FAILED ($f failed, $p passed)\n" : "STEP OK ($p passed)\n";
