<?php
// argv[1] = step, argv[2] = request path (selects site)
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = $argv[2] ?? '/';
require '/home/claude/sites/wpms/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
const PLUGIN = 'ai-customer-experience/ai-customer-experience.php';
global $wpdb; $f = 0;
function check( $c, $l ) { global $f; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; if ( ! $c ) $f++; }
function texists( $t ) { global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t; }
wp_set_current_user( 1 );
echo "[{$argv[1]}] blog_id=" . get_current_blog_id() . " prefix={$wpdb->prefix} multisite=" . ( is_multisite() ? 'yes' : 'no' ) . "\n";
switch ( $argv[1] ) {
	case 'create-site':
		$id = wp_insert_site( array( 'domain' => 'localhost', 'path' => '/site2/', 'title' => 'Site 2', 'user_id' => 1 ) );
		check( ! is_wp_error( $id ) && 2 === $id, 'site 2 created' );
		break;
	case 'network-activate':
		activate_plugin( PLUGIN, '', true );
		echo "  (should not reach here)\n"; $f++;
		break;
	case 'check-not-network':
		check( ! is_plugin_active_for_network( PLUGIN ), 'plugin NOT network-active after refused network activation' );
		check( ! texists( 'wp_aicxa_visitors' ) && ! texists( 'wp_2_aicxa_visitors' ), 'no tables created by refused network activation' );
		break;
	case 'site-activate':
		$r = activate_plugin( PLUGIN );
		check( null === $r, 'per-site activation on blog ' . get_current_blog_id() );
		check( AICXA_Database::is_healthy(), 'tables verified for ' . $wpdb->prefix );
		check( texists( 'wp_2_aicxa_visitors' ) && ! texists( 'wp_aicxa_visitors' ), 'tables use site prefix wp_2_; main site has none' );
		check( is_plugin_active( PLUGIN ) && ! is_plugin_active_for_network( PLUGIN ), 'active on this site only' );
		break;
	case 'main-site-unaffected':
		check( ! is_plugin_active( PLUGIN ), 'plugin inactive on main site' );
		break;
	case 'uninstall':
		switch_to_blog( 2 ); $s = get_option( 'aicxa_settings' ); $s['delete_data_on_uninstall'] = true; update_option( 'aicxa_settings', $s ); deactivate_plugins( PLUGIN ); restore_current_blog();
		uninstall_plugin( PLUGIN );
		check( ! texists( 'wp_2_aicxa_visitors' ), 'site 2 tables dropped on network uninstall (site opted in)' );
		break;
}
echo $f ? "STEP FAILED\n" : "STEP OK\n";
