<?php
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
foreach ( file( __DIR__ . '/benign.txt', FILE_IGNORE_NEW_LINES ) as $q ) {
	$r = AICXA_Responder::reply( $q );
	printf( "%-50s [%s] %s%s\n", $q, $r['source'], mb_substr( str_replace( "\n", ' / ', $r['text'] ), 0, 80 ), $r['open_contact'] ? ' OPENFORM' : '' );
}
