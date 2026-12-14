<?php
/** Multisite: per-site activation and data isolation. Usage: php multisite.php (network at sites/wpms) */
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require '/home/claude/sites/wpms/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wpdb; $f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
const PL = 'ai-customer-experience/ai-customer-experience.php';
$s2 = get_blog_id_from_url( 'localhost', '/site2/' ) ?: wp_insert_site( array( 'domain' => 'localhost', 'path' => '/site2/', 'title' => 'Site 2', 'user_id' => 1 ) );
$s3 = get_blog_id_from_url( 'localhost', '/site3/' ) ?: wp_insert_site( array( 'domain' => 'localhost', 'path' => '/site3/', 'title' => 'Site 3', 'user_id' => 1 ) );
wp_set_current_user( 1 );
foreach ( array( $s2, $s3 ) as $b ) { switch_to_blog( $b ); activate_plugin( PL ); restore_current_blog(); }
switch_to_blog( $s2 );
check( AICXA_Database::is_healthy() && $wpdb->prefix === "wp_{$s2}_", "site $s2 has its own verified tables ({$wpdb->prefix}aicxa_*)" );
list( $v2, $tok2 ) = AICXA_Visitors::create( array( 'page_url' => home_url( '/' ) ) );
$c2 = AICXA_Conversations::create( (int) $v2->id, array() );
AICXA_Conversations::add_message( $c2, 'visitor', 'site two private message' );
$s = get_option( 'aicxa_settings' ); $s['assistant_name'] = 'Site Two Bot'; update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
$name2 = AICXA_Frontend::config()['name'];
$key2  = AICXA_Frontend::config()['storageKey'];
restore_current_blog();
switch_to_blog( $s3 );
AICXA_Settings::flush_cache();
check( null === AICXA_Visitors::authenticate( $v2->visitor_uuid, $tok2 ), 'a visitor of site 2 does not exist on site 3 (token rejected)' );
check( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages" ), "site 3 has no messages from site 2 ({$wpdb->prefix}aicxa_messages empty)" );
check( 'Site Two Bot' === $name2 && 'Site Two Bot' !== AICXA_Frontend::config()['name'], 'settings are per site' );
check( $key2 !== AICXA_Frontend::config()['storageKey'], 'browser storage key differs per site' );
check( 0 === strpos( AICXA_Frontend::config()['endpoints']['session'], home_url() ), 'REST endpoints point to the current site' );
restore_current_blog();
check( ! is_plugin_active_for_network( PL ) && ! is_plugin_active( PL ), 'main site unaffected (plugin not active there; not network-active)' );
echo $f ? "MULTISITE FAILED ($f failed, $p passed)\n" : "MULTISITE OK ($p passed)\n";
