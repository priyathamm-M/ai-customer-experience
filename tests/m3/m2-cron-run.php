<?php
// Runs WordPress's real wp-cron.php once, as a server cron job would. Prints peak memory.
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/wp-cron.php';
$t0 = microtime( true ); register_shutdown_function( function () use ( &$t0 ) { fwrite( STDERR, sprintf( "cron run %.1fs peak %.1f MB\n", microtime( true ) - $t0, memory_get_peak_usage( true ) / 1048576 ) ); } );
require $argv[1] . '/wp-cron.php';
