<?php
/** Final ZIP with its built-in repository (no override). Usage: php real-config.php <site_dir> <host:port> */
$_SERVER['HTTP_HOST'] = $argv[2]; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }
$log = array();
// Record (and answer locally) every outgoing request; this environment cannot reach GitHub.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$log ) {
	$log[] = array( $url, $args['user-agent'] ?? '' );
	return array( 'headers' => array(), 'body' => '{"message":"Not Found"}', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
$c = AICXA_Updater::checker();
check( 'https://github.com/priyathamm-M/ai-customer-experience/' === AICXA_UPDATE_REPOSITORY && AICXA_Updater::is_configured(), 'repository built into the plugin: ' . AICXA_UPDATE_REPOSITORY );
check( null !== $c, 'update checker active (no override needed)' );
check( 'ai-customer-experience' === $c->slug, 'plugin slug: ' . $c->slug );
check( '1.3.0' === $c->getInstalledVersion(), 'installed version detected: ' . $c->getInstalledVersion() );
check( 'ai-customer-experience/ai-customer-experience.php' === plugin_basename( $c->pluginAbsolutePath ), 'tied to the plugin file ai-customer-experience/ai-customer-experience.php' );
$api = $c->getVcsApi();
$rp  = new ReflectionProperty( get_class( $api ), 'assetFilterRegex' ); $rp->setAccessible( true );
$pp  = new ReflectionProperty( get_class( $api ), 'releaseAssetPreference' ); $pp->setAccessible( true );
check( '/^ai\-customer\-experience\.zip$/i' === $rp->getValue( $api ) && 2 === $pp->getValue( $api ), 'release asset: exactly "ai-customer-experience.zip", required (no source-ZIP fallback)' );
$strategies = apply_filters( 'puc_vcs_update_detection_strategies-ai-customer-experience', array( 'latest_release' => 1, 'latest_tag' => 2, 'branch' => 3 ), 'ai-customer-experience' );
check( array( 'latest_release' ) === array_keys( $strategies ), 'only published stable releases are considered (no tag or branch fallback)' );
$c->checkForUpdates();
$urls = wp_list_pluck( $log, 0 );
check( in_array( 'https://api.github.com/repos/priyathamm-M/ai-customer-experience/releases/latest', $urls, true ), 'update check asks GitHub for: /repos/priyathamm-M/ai-customer-experience/releases/latest' );
check( 1 === count( array_unique( array_map( function ( $u ) { return wp_parse_url( $u, PHP_URL_HOST ); }, $urls ) ) ) && ! array_filter( $urls, function ( $u ) { return false === strpos( $u, 'priyathamm-M/ai-customer-experience' ); } ), 'no other URLs were requested (' . count( $urls ) . ' request(s))' );
check( ! array_filter( $log, function ( $e ) { return false !== strpos( $e[1], home_url() ) || false !== strpos( $e[1], '127.0.0.1' ); } ), 'user agent does not contain the site address: ' . ( $log[0][1] ?? '' ) );
$t = get_site_transient( 'update_plugins' );
check( ! isset( $t->response['ai-customer-experience/ai-customer-experience.php'] ), 'no release yet: no update offered' );
echo $f ? "REAL CONFIG FAILED ($f failed, $p passed)\n" : "REAL CONFIG OK ($p passed)\n";
