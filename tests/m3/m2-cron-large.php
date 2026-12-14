<?php
/**
 * WP-Cron path, large library and REST permission tests (site without WooCommerce).
 * Usage: php m2-cron-large.php <site_dir> <step> [n]   steps: seed, start, status, rest
 */
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
wp_set_current_user( 1 );
global $wpdb;
$f = 0; $p = 0;
function check( $c, $l ) { global $f, $p; echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $p++ : $f++; }

switch ( $argv[2] ) {
	case 'seed':
		$n = (int) $argv[3];
		wp_defer_term_counting( true );
		wp_suspend_cache_addition( true );
		$t0 = microtime( true );
		$para = str_repeat( 'Our team helps local businesses grow with practical advice and friendly support. ', 6 );
		for ( $i = 1; $i <= $n; $i++ ) {
			$type = 0 === $i % 5 ? 'page' : 'post';
			wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => "Library item $i", 'post_content' => "<!-- wp:heading --><h2 class=\"wp-block-heading\">Topic $i</h2><!-- /wp:heading -->\n<!-- wp:paragraph --><p>Unique marker LIBMARK$i. $para</p><!-- /wp:paragraph -->\n<!-- wp:list --><ul class=\"wp-block-list\"><!-- wp:list-item --><li>Point A $i</li><!-- /wp:list-item --></ul><!-- /wp:list -->" ) );
		}
		wp_defer_term_counting( false );
		echo "seeded $n posts in " . round( microtime( true ) - $t0, 1 ) . "s\n";
		break;

	case 'start':
		$s = get_option( 'aicxa_settings' ); $s['post_types'] = array( 'page', 'post' ); $s['batch_size'] = 10; update_option( 'aicxa_settings', $s );
		check( 'wp_cron' === AICXA_Content_Scanner::runner(), 'runner is WP-Cron (no Action Scheduler on this site)' );
		check( true === AICXA_Content_Scanner::start( 'full' ), 'full scan started' );
		check( false !== wp_next_scheduled( 'aicxa_scanner_batch' ), 'WP-Cron event aicxa_scanner_batch scheduled' );
		break;

	case 'status':
		$st = AICXA_Content_Scanner::state(); $c = AICXA_Knowledge_Base::counts();
		echo wp_json_encode( array( 'status' => $st['status'], 'phase' => $st['phase'], 'indexed' => $c['indexed'], 'failed' => $c['failed'], 'total' => $c['total'], 'next' => wp_next_scheduled( 'aicxa_scanner_batch' ) ) ) . "\n";
		exit( 0 );

	case 'verify':
		$n  = (int) $argv[3];
		$c  = AICXA_Knowledge_Base::counts();
		$pub = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='publish' AND post_password='' AND post_type IN ('page','post')" );
		check( 'completed' === AICXA_Content_Scanner::state()['status'], 'scan completed through WP-Cron' );
		check( $c['indexed'] === $pub && 0 === $c['failed'], "all {$pub} published pages/posts indexed, 0 failed" );
		$probe = (int) floor( $n / 2 );
		$hit = $wpdb->get_var( $wpdb->prepare( 'SELECT k.title FROM ' . AICXA_Database::table( 'knowledge_chunks' ) . ' c JOIN ' . AICXA_Database::table( 'knowledge' ) . ' k ON k.id = c.knowledge_id WHERE MATCH(c.content) AGAINST (%s IN BOOLEAN MODE) LIMIT 1', 'LIBMARK' . $probe ) );
		check( "Library item {$probe}" === $hit, 'full-text search finds a specific item among the library' );
		break;

	case 'rest':
		AICXA_Rest_Admin::routes();
		$editor = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => 'x-pass-123', 'role' => 'editor', 'user_email' => wp_rand() . '@e.test' ) );
		foreach ( array( 0 => 'anonymous', $editor => 'editor', 1 => 'administrator' ) as $uid => $label ) {
			wp_set_current_user( $uid );
			foreach ( array( array( 'GET', '/aicxa/v1/scanner/status' ), array( 'POST', '/aicxa/v1/scanner/start' ), array( 'POST', '/aicxa/v1/scanner/stop' ), array( 'POST', '/aicxa/v1/scanner/tick' ), array( 'POST', '/aicxa/v1/scanner/items' ), array( 'GET', '/aicxa/v1/scanner/items/1' ) ) as $r ) {
				$req = new WP_REST_Request( $r[0], $r[1] );
				if ( '/aicxa/v1/scanner/start' === $r[1] ) { $req->set_param( 'mode', 'selected' ); $req->set_param( 'ids', array( 1 ) ); }
				if ( '/aicxa/v1/scanner/items' === $r[1] ) { $req->set_param( 'action', 'reindex' ); $req->set_param( 'ids', array( 1 ) ); }
				$status = rest_do_request( $req )->get_status();
				$ok = 'administrator' === $label ? $status < 400 || 404 === $status || 409 === $status : in_array( $status, array( 401, 403 ), true );
				check( $ok, "{$label} {$r[0]} {$r[1]} → HTTP {$status}" );
			}
		}
		wp_set_current_user( 1 );
		$req = new WP_REST_Request( 'POST', '/aicxa/v1/scanner/start' ); $req->set_param( 'mode', 'delete_everything' );
		check( 400 === rest_do_request( $req )->get_status(), 'invalid scan mode rejected by schema validation (HTTP 400)' );
		$req = new WP_REST_Request( 'POST', '/aicxa/v1/scanner/items' ); $req->set_param( 'action', 'drop' ); $req->set_param( 'ids', array( 1 ) );
		check( 400 === rest_do_request( $req )->get_status(), 'invalid item action rejected (HTTP 400)' );
		AICXA_Content_Scanner::stop();
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $editor );
		break;
}
echo $f ? "STEP FAILED ($f failed, $p passed)\n" : "STEP OK ($p passed)\n";
exit( $f ? 1 : 0 );
