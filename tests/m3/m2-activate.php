<?php
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
foreach ( array_slice( $argv, 2 ) as $p ) {
	$r = activate_plugin( $p );
	echo $p . ': ' . ( is_wp_error( $r ) ? 'ERROR ' . $r->get_error_message() : 'active' ) . "\n";
}
