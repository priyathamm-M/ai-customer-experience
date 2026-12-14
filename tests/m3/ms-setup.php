<?php
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
define( 'WP_INSTALLING', true );
require '/home/claude/sites/wpms/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/network.php';
wp_install( 'MS Main', 'admin', 'admin@example.test', false, '', 'admin-pass-123' );
update_option( 'siteurl', 'http://localhost' ); update_option( 'home', 'http://localhost' );
global $wpdb; foreach ( $wpdb->tables( 'ms_global' ) as $k => $v ) { $wpdb->$k = $v; } install_network();
$r = populate_network( 1, 'localhost', 'admin@example.test', 'MS Net', '/', false );
echo is_wp_error( $r ) ? 'ERR ' . $r->get_error_code() . "\n" : "network populated\n";
