<?php
// Usage: php install-wp.php <site_dir> <url>
$_SERVER['HTTP_HOST'] = parse_url( $argv[2], PHP_URL_HOST ) . ':' . parse_url( $argv[2], PHP_URL_PORT );
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_INSTALLING', true );
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if ( is_blog_installed() ) { echo "already installed\n"; exit; }
$r = wp_install( 'ACA Test Site', 'admin', 'admin@example.test', false, '', 'admin-pass-123' );
update_option( 'siteurl', $argv[2] ); update_option( 'home', $argv[2] );
echo "installed user_id={$r['user_id']} wp=" . $GLOBALS['wp_version'] . " prefix=" . $GLOBALS['wpdb']->prefix . "\n";
