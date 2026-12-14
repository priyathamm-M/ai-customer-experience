<?php
define( 'DB_NAME', '__DB__' );
define( 'DB_USER', 'wp' );
define( 'DB_PASSWORD', 'wp' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'AUTH_KEY', 'test1' ); define( 'SECURE_AUTH_KEY', 'test2' ); define( 'LOGGED_IN_KEY', 'test3' ); define( 'NONCE_KEY', 'test4' );
define( 'AUTH_SALT', 'test5' ); define( 'SECURE_AUTH_SALT', 'test6' ); define( 'LOGGED_IN_SALT', 'test7' ); define( 'NONCE_SALT', 'test8' );
$table_prefix = getenv( 'WP_PREFIX' ) ? getenv( 'WP_PREFIX' ) : 'wp_';
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '/tmp/wp-debug-__DB__.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISALLOW_FILE_MODS', false );
/*__EXTRA__*/
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
