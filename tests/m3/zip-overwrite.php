<?php
// Uploads a plugin ZIP with "Replace current with uploaded" (overwrite_package), as in Plugins > Add New > Upload.
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/misc.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php'; require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
wp_set_current_user( 1 );
$tmp = wp_tempnam( 'p.zip' ); copy( $argv[2], $tmp );
$r = ( new Plugin_Upgrader( new Automatic_Upgrader_Skin() ) )->install( $tmp, array( 'overwrite_package' => true ) );
$v = get_plugin_data( WP_PLUGIN_DIR . '/ai-customer-experience/ai-customer-experience.php', false, false )['Version'];
echo ( true === $r ? '  PASS' : '  FAIL' ) . " uploaded " . basename( $argv[2] ) . " with \"Replace current with uploaded\" → version $v, still active: " . ( is_plugin_active( 'ai-customer-experience/ai-customer-experience.php' ) ? 'yes' : 'no' ) . "\n";
