<?php
/**
 * Milestone 2 scanner tests. Usage: php m2-test-scanner.php <site_dir> <step>
 * Steps: scan, change, controls, background
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
$step = $argv[2];
$GLOBALS['fails'] = 0; $GLOBALS['passes'] = 0;

function check( $cond, $label ) {
	echo ( $cond ? '  PASS ' : '  FAIL ' ) . $label . "\n";
	$cond ? $GLOBALS['passes']++ : $GLOBALS['fails']++;
}
function done() {
	echo ( $GLOBALS['fails'] ? "STEP FAILED ({$GLOBALS['fails']} failed, {$GLOBALS['passes']} passed)" : "STEP OK ({$GLOBALS['passes']} passed)" ) . "\n";
	exit( $GLOBALS['fails'] ? 1 : 0 );
}
function ids() { return get_option( 'aicxa_fixture_ids' ); }
function rec( $key_or_id ) {
	$id = is_int( $key_or_id ) ? $key_or_id : ids()[ $key_or_id ];
	wp_cache_flush();
	return AICXA_Knowledge_Base::find_by_post( $id );
}
function txt( $key ) { $r = rec( $key ); return $r ? (string) $r->extracted_content : ''; }
function sd( $key ) { $r = rec( $key ); return $r ? json_decode( (string) $r->structured_data, true ) : array(); }
function has( $key, $needle ) { return false !== strpos( txt( $key ), $needle ); }
function chunks( $key ) { $r = rec( $key ); return $r ? AICXA_Knowledge_Base::chunks( (int) $r->id ) : array(); }
function drain( $max = 500 ) {
	// Runs batches the way background processing would, until no work remains.
	for ( $i = 0; $i < $max; $i++ ) {
		$r = AICXA_Content_Scanner::run_batch( 20 );
		if ( ! $r['more'] && ! AICXA_Content_Scanner::is_running() ) { return $i + 1; }
	}
	return -1;
}
function set_settings( array $changes ) {
	$s = get_option( 'aicxa_settings' );
	update_option( 'aicxa_settings', array_merge( $s, $changes ) );
	AICXA_Settings::flush_cache();
}
function flush_changes() { return AICXA_Change_Detector::flush(); }

$ids = ids();

switch ( $step ) {

	case 'scan':
		set_settings( array( 'post_types' => array( 'page', 'post', 'product', 'service' ), 'excluded_ids' => array( $ids['excluded_setting'] ), 'auto_index' => true, 'auto_reindex' => true ) );
		update_option( 'aicxa_test_break', '1' );
		$t0 = microtime( true );
		check( true === AICXA_Content_Scanner::start( 'full' ), 'full scan started' );
		check( is_wp_error( AICXA_Content_Scanner::start( 'full' ) ), 'second start refused while running' );
		$batches = drain();
		$state   = AICXA_Content_Scanner::state();
		check( $batches > 0 && 'completed' === $state['status'], "scan completed ({$batches} batches, " . round( microtime( true ) - $t0, 1 ) . 's)' );
		check( '' !== get_option( 'aicxa_last_scan', '' ), 'last scan date stored' );
		$c = AICXA_Knowledge_Base::counts();
		echo "    counts: " . wp_json_encode( $c ) . "\n";

		// Gutenberg.
		$r = rec( 'gutenberg' );
		check( $r && 'indexed' === $r->indexing_status && 'blocks' === $r->extractor, 'Gutenberg page indexed by blocks extractor' );
		foreach ( array( '## Our Story', 'small bakery in Pune', '### What We Offer', '- Custom cakes', '  - Weddings', 'Day | Hours', 'Monday | 9am to 6pm', 'Do you deliver?', 'Yes, we deliver within 10 km.', 'Synced pattern text: call us on 555-0100.', 'Shortcode rendered text' ) as $n ) {
			check( has( 'gutenberg', $n ), "Gutenberg contains: {$n}" );
		}
		check( ! has( 'gutenberg', 'SCRIPT_SHOULD_NOT_APPEAR' ) && ! has( 'gutenberg', 'color:red' ), 'Gutenberg: scripts and styles removed' );
		check( 2 === count( sd( 'gutenberg' )['faq'] ) && 'faq' === rec( 'gutenberg' )->content_role, 'Gutenberg: 2 FAQ pairs from Details blocks, role faq' );
		check( 'gutenberg' === sd( 'gutenberg' )['editor'], 'Gutenberg: editor recorded' );
		$paths = wp_list_pluck( chunks( 'gutenberg' ), 'heading_path' );
		check( in_array( 'Our Story', $paths, true ) && in_array( 'Our Story › What We Offer', $paths, true ), 'Gutenberg: chunks carry heading paths (' . implode( ' | ', $paths ) . ')' );

		// Classic.
		foreach ( array( '## Delivery times', 'Orders ship within two business days.', 'International shipping takes 7 to 14 days.', '- Free shipping over ₹999', 'Shortcode rendered text', 'Echoed shortcode output' ) as $n ) {
			check( has( 'classic', $n ), "Classic contains: {$n}" );
		}
		check( ! has( 'classic', 'FORM_SHOULD_NOT_APPEAR' ) && ! has( 'classic', 'SR_ONLY_TEXT' ), 'Classic: form fields and screen-reader-only text removed' );
		check( 'classic' === sd( 'classic' )['editor'], 'Classic: detected as classic editor content' );

		// SEO FAQ blocks.
		$faq = sd( 'yoast_faq' )['faq'];
		check( 2 === count( $faq ) && 'How long is the warranty?' === $faq[0]['q'] && 'Two years.' === $faq[0]['a'], 'Yoast FAQ block: 2 pairs, HTML stripped from answer' );
		check( 'faq' === rec( 'yoast_faq' )->content_role, 'Yoast FAQ post: role faq' );
		$faq = sd( 'rankmath_faq' )['faq'];
		check( 1 === count( $faq ) && 'Is parking available?' === $faq[0]['q'], 'Rank Math FAQ block: hidden question skipped' );

		// Custom post type.
		$r = rec( 'service' );
		check( $r && 'service' === $r->post_type && 'service' === $r->content_role && has( 'service', 'fast WordPress websites' ), 'Custom post type "service" indexed, role service' );

		// Excluded content.
		foreach ( array( 'internal', 'draft', 'private', 'password', 'future', 'trash', 'noindex', 'excluded_setting', 'product_hidden', 'wc_cart', 'wc_checkout', 'wc_account', 'variation_6', 'variation_12' ) as $k ) {
			check( null === rec( $k ), "not indexed: {$k}" );
		}
		global $wpdb;
		$all = $wpdb->get_var( 'SELECT GROUP_CONCAT(extracted_content SEPARATOR " ") FROM ' . AICXA_Database::table( 'knowledge' ) );
		$all .= $wpdb->get_var( 'SELECT GROUP_CONCAT(content SEPARATOR " ") FROM ' . AICXA_Database::table( 'knowledge_chunks' ) );
		foreach ( array( 'INTERNAL_', 'DRAFT_', 'PRIVATE_', 'PASSWORD_', 'FUTURE_', 'TRASH_', 'NOINDEX_', 'EXCLUDED_SETTING_', 'HIDDEN_PRODUCT_', 'HIDDEN_SUPPLIER_', 'FORM_WIDGET_', 'IMAGE_URL_', 'EL_SCRIPT_', 'DYNAMIC_FALLBACK' ) as $marker ) {
			check( false === strpos( (string) $all, $marker ), "marker absent from whole knowledge base: {$marker}" );
		}

		// Failures and warnings.
		$r = rec( 'broken' );
		check( $r && 'failed' === $r->indexing_status && false !== strpos( $r->error_message, 'Simulated extraction failure' ), 'failing shortcode: status failed with error message' );
		$r = rec( 'empty' );
		check( $r && 'indexed' === $r->indexing_status && 0 === (int) $r->word_count && '' !== (string) $r->error_message, 'image-only page: indexed with "no readable text" warning' );
		$ch = chunks( 'long' );
		check( count( $ch ) >= 3 && max( wp_list_pluck( $ch, 'char_count' ) ) <= 2000, 'long page split into ' . count( $ch ) . ' chunks, all ≤ 2000 chars' );

		// Elementor (saved through Elementor 4.0.8's own API).
		$r = rec( 'elementor' );
		check( $r && 'elementor' === $r->extractor, 'Elementor page handled by Elementor extractor' );
		foreach ( array( '# Plumbing Services', 'We fix leaks fast.', '- Licensed plumbers', '- 24/7 emergency line', '### Do you work weekends?', 'Yes, Saturday and Sunday.', '### Residential', 'Homes and apartments.', '### Fast response', 'We arrive within one hour.', 'Best plumbers in town.', 'Asha Homeowner', 'Happy customers: 500+', 'Book a plumber' ) as $n ) {
			check( has( 'elementor', $n ), "Elementor contains: {$n}" );
		}
		check( 2 === count( sd( 'elementor' )['faq'] ), 'Elementor accordion produced 2 FAQ pairs' );
		foreach ( array( '## Atomic heading text', 'Atomic paragraph about solar panels.', 'Get a solar quote' ) as $n ) {
			check( has( 'atomic', $n ), "Elementor 4 atomic contains: {$n}" );
		}
		foreach ( array( '### Gold Plan', 'For growing teams', '$49 per month', '- Unlimited users', '- Priority support', 'Choose Gold', 'Haircut — $20: Wash and cut', '### Front title', 'Back text', 'We build websites / apps for you', '### Start today', 'No setup fee.', 'Carousel review text', 'Ravi CEO', '### What payment methods?', 'Cards and UPI.', 'Yes, cancel any time.', 'Third party addon title', 'Addon list item' ) as $n ) {
			check( has( 'elementor_pro', $n ), "Elementor Pro fixture contains: {$n}" );
		}
		check( ! has( 'elementor_pro', 'example.com' ) && ! has( 'elementor_pro', '#ff0000' ), 'unknown widget fallback skipped URL and colour settings' );
		check( 2 === count( sd( 'elementor_pro' )['faq'] ), 'nested accordion produced 2 FAQ pairs' );
		check( has( 'elementor_templates', 'Global widget heading text' ) && has( 'elementor_templates', 'Template widget body text' ), 'global widget and Template widget content resolved' );
		$r = rec( 'elementor_corrupt' );
		check( $r && 'indexed' === $r->indexing_status && has( 'elementor_corrupt', 'Plain text fallback copy' ) && '' !== (string) $r->error_message, 'corrupt Elementor data: fell back to post content, with warning' );

		// WooCommerce.
		$r  = rec( 'product_simple' );
		$pd = sd( 'product_simple' )['product'];
		check( $r && 'woocommerce' === $r->extractor && 'product' === $r->content_role, 'product indexed by WooCommerce extractor, role product' );
		echo '    price_text: ' . $pd['price_text'] . "\n";
		check( false !== strpos( $pd['price_text'], '999' ) && false !== strpos( $pd['price_text'], '1,200' ) && false === stripos( $pd['price_text'], 'original price was' ), 'sale price text readable (sale + regular, no screen-reader phrases)' );
		foreach ( array( 'Price: ', 'SKU: CAKE-001', 'Categories: Cakes', 'Tags: Bestseller', 'Flavour: Chocolate, Vanilla', 'Availability: In stock', '## Summary', 'Rich dark chocolate cake.', '## Description', 'Serves 8 people. Made fresh daily.' ) as $n ) {
			check( has( 'product_simple', $n ), "product contains: {$n}" );
		}
		check( 'CAKE-001' === $pd['sku'] && array( 'Cakes' ) === $pd['categories'], 'structured product data stored' );
		$pv = sd( 'product_variable' )['product'];
		check( false !== strpos( $pv['price_text'], '300' ) && false !== strpos( $pv['price_text'], '550' ) && has( 'product_variable', 'Size: 6, 12' ), 'variable product: price range ' . $pv['price_text'] . ', variation attribute' );
		check( has( 'product_oos', 'Availability: Out of stock' ), 'out-of-stock status indexed' );

		// Dashboard figures follow the knowledge base.
		$o = AICXA_Analytics::overview();
		check( $o['indexed_products'] === 3 && $o['indexed_pages'] === $c['indexed'] - 3, "dashboard: indexed products {$o['indexed_products']}, pages {$o['indexed_pages']}" );
		done();

	case 'change':
		// Gutenberg edit.
		wp_update_post( array( 'ID' => $ids['gutenberg'], 'post_content' => str_replace( 'small bakery', 'family bakery', get_post( $ids['gutenberg'] )->post_content ) ) );
		$s = flush_changes();
		$r = rec( 'gutenberg' );
		check( 1 === $s['queued'] && 'auto' === $r->queue_source && in_array( $r->indexing_status, array( 'pending', 'stale' ), true ), 'edit detected and queued automatically' );
		drain();
		check( has( 'gutenberg', 'family bakery' ) && ! has( 'gutenberg', 'small bakery' ), 'edited text reindexed, old text gone' );

		// New post published (auto index).
		$new = wp_insert_post( array( 'post_title' => 'Brand New Offer', 'post_content' => 'Ten percent off this week.', 'post_status' => 'publish', 'post_type' => 'post' ) );
		flush_changes(); drain();
		check( rec( $new ) && false !== strpos( rec( $new )->extracted_content, 'Ten percent off' ), 'new published post indexed automatically' );
		wp_update_post( array( 'ID' => $new, 'post_status' => 'draft' ) );
		flush_changes();
		check( null === rec( $new ), 'post switched to draft: record removed' );
		wp_update_post( array( 'ID' => $new, 'post_status' => 'private' ) );
		flush_changes();
		check( null === rec( $new ), 'private post: not indexed' );

		// Trash, restore, publish.
		wp_trash_post( $ids['service'] ); flush_changes();
		check( null === rec( 'service' ), 'trashed: record removed' );
		wp_untrash_post( $ids['service'] ); flush_changes();
		check( null === rec( 'service' ), 'restored from trash as draft: still not indexed' );
		wp_publish_post( $ids['service'] ); flush_changes(); drain();
		check( rec( 'service' ) && 'indexed' === rec( 'service' )->indexing_status, 'published again: indexed' );

		// Password protection.
		wp_update_post( array( 'ID' => $ids['classic'], 'post_password' => 'pw' ) ); flush_changes();
		check( null === rec( 'classic' ), 'password added: record removed' );
		wp_update_post( array( 'ID' => $ids['classic'], 'post_password' => '' ) ); flush_changes(); drain();
		check( rec( 'classic' ) && has( 'classic', 'Delivery times' ), 'password removed: indexed again' );

		// Permanent delete.
		$long_id = rec( 'long' )->id;
		wp_delete_post( $ids['long'], true );
		check( null === rec( 'long' ) && array() === AICXA_Knowledge_Base::chunks( (int) $long_id ), 'permanently deleted: record and chunks removed' );

		// SEO noindex added later.
		update_post_meta( $ids['yoast_faq'], '_yoast_wpseo_meta-robots-noindex', '1' ); flush_changes();
		check( null === rec( 'yoast_faq' ), 'noindex set by SEO plugin: record removed' );
		delete_post_meta( $ids['yoast_faq'], '_yoast_wpseo_meta-robots-noindex' ); flush_changes(); drain();
		check( null !== rec( 'yoast_faq' ), 'noindex removed: indexed again' );

		// WooCommerce changes.
		$p = wc_get_product( $ids['product_simple'] ); $p->set_sale_price( '' ); $p->set_regular_price( '1500' ); $p->save();
		flush_changes(); drain();
		check( false !== strpos( sd( 'product_simple' )['product']['price_text'], '1,500' ), 'product price change reindexed (' . sd( 'product_simple' )['product']['price_text'] . ')' );
		$var = wc_get_product( $ids['variation_12'] ); $var->set_regular_price( '600' ); $var->save();
		WC_Product_Variable::sync( $ids['product_variable'] );
		flush_changes(); drain();
		check( false !== strpos( sd( 'product_variable' )['product']['price_text'], '600' ), 'variation price change reindexed parent (' . sd( 'product_variable' )['product']['price_text'] . ')' );
		$o = wc_get_product( $ids['product_oos'] ); $o->set_stock_status( 'instock' ); $o->save();
		flush_changes(); drain();
		check( has( 'product_oos', 'Availability: In stock' ), 'stock status change reindexed' );
		$o = wc_get_product( $ids['product_oos'] ); $o->set_catalog_visibility( 'hidden' ); $o->save(); flush_changes();
		check( null === rec( 'product_oos' ), 'product hidden from catalog: record removed' );

		// Elementor edit through Elementor's document API.
		$doc  = \Elementor\Plugin::$instance->documents->get( $ids['elementor'], false );
		$data = $doc->get_elements_data();
		$data[0]['elements'][0]['settings']['title'] = 'Drain Cleaning Services';
		$doc->save( array( 'elements' => $data ) );
		update_post_meta( $ids['elementor'], '_elementor_edit_mode', 'builder' );
		flush_changes(); drain();
		check( has( 'elementor', '# Drain Cleaning Services' ) && ! has( 'elementor', 'Plumbing Services' ), 'Elementor edit detected and reindexed' );

		// Automatic reindexing off: change is marked but not processed.
		set_settings( array( 'auto_reindex' => false ) );
		wp_update_post( array( 'ID' => $ids['gutenberg'], 'post_content' => get_post( $ids['gutenberg'] )->post_content . '<!-- wp:paragraph --><p>Appended later.</p><!-- /wp:paragraph -->' ) );
		$s = flush_changes(); drain();
		$r = rec( 'gutenberg' );
		check( 1 === $s['marked'] && 'stale' === $r->indexing_status && '' === $r->queue_source && ! has( 'gutenberg', 'Appended later' ), 'auto-reindex off: marked "Needs reindex", not processed' );
		AICXA_Knowledge_Base::queue_manual( array( (int) $r->id ) ); drain();
		check( has( 'gutenberg', 'Appended later' ), 'manual reindex processes it' );
		set_settings( array( 'auto_reindex' => true ) );

		// Automatic indexing off: new content is not added.
		set_settings( array( 'auto_index' => false ) );
		$new2 = wp_insert_post( array( 'post_title' => 'Not auto indexed', 'post_content' => 'x', 'post_status' => 'publish' , 'post_type' => 'page' ) );
		flush_changes();
		check( null === rec( $new2 ), 'auto-index off: new page not added' );
		set_settings( array( 'auto_index' => true ) );
		wp_delete_post( $new2, true );

		// Settings changes take effect.
		set_settings( array( 'excluded_ids' => array( $ids['excluded_setting'], $ids['rankmath_faq'] ) ) );
		check( null === rec( 'rankmath_faq' ), 'adding an ID to excluded settings removes its record immediately' );
		set_settings( array( 'post_types' => array( 'page', 'post', 'product' ) ) );
		check( null === rec( 'service' ), 'deselecting a content type removes its records' );
		set_settings( array( 'index_prices' => false ) );
		check( (bool) get_option( 'aicxa_scanner_settings_changed' ), 'other scanner setting change flags "reindex needed"' );
		set_settings( array( 'index_prices' => true, 'post_types' => array( 'page', 'post', 'product', 'service' ), 'excluded_ids' => array( $ids['excluded_setting'] ) ) );
		done();

	case 'controls':
		global $wpdb;
		$kt = AICXA_Database::table( 'knowledge' );
		AICXA_Content_Scanner::start( 'full' ); drain();
		check( null !== rec( 'service' ) && null !== rec( 'rankmath_faq' ), 'full scan re-adds content after settings restored' );
		check( ! get_option( 'aicxa_scanner_settings_changed' ), 'starting a scan clears the "reindex needed" notice' );

		// Exclude / include.
		$r = rec( 'elementor' );
		AICXA_Knowledge_Base::set_excluded( array( (int) $r->id ), true );
		$r = rec( 'elementor' );
		check( 1 === (int) $r->is_excluded && '' !== (string) $r->extracted_content && 'indexed' === $r->indexing_status, 'exclude (M3 semantics): flagged excluded, scanner text and status kept' );
		AICXA_Content_Scanner::start( 'reindex' ); drain();
		check( 1 === (int) rec( 'elementor' )->is_excluded, 'exclusion survives "Reindex website"' );
		wp_update_post( array( 'ID' => $ids['elementor'], 'post_title' => 'Elementor Services Page' ) ); flush_changes(); drain();
		check( 1 === (int) rec( 'elementor' )->is_excluded, 'exclusion survives content edits' );
		AICXA_Knowledge_Base::set_excluded( array( (int) $r->id ), false ); drain();
		check( 'indexed' === rec( 'elementor' )->indexing_status && has( 'elementor', 'Licensed plumbers' ), 'include again: reindexed' );

		// Unchanged content is not rewritten.
		$r      = rec( 'gutenberg' );
		$before = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . AICXA_Database::table( 'knowledge_chunks' ) . ' WHERE knowledge_id = %d', $r->id ) );
		AICXA_Knowledge_Base::queue_manual( array( (int) $r->id ) );
		$claimed = AICXA_Knowledge_Base::claim( 1, array( 'manual' ) );
		$result  = AICXA_Indexer::index( $claimed[0] );
		$after   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . AICXA_Database::table( 'knowledge_chunks' ) . ' WHERE knowledge_id = %d', $r->id ) );
		check( 'unchanged' === $result && $before === $after, 'reindexing unchanged content keeps existing chunks (content hash match)' );

		// Retry failed.
		update_option( 'aicxa_test_break', '' );
		check( true === AICXA_Content_Scanner::start( 'failed' ), 'retry failed started' );
		drain();
		check( 'indexed' === rec( 'broken' )->indexing_status && has( 'broken', 'Broken shortcode is fixed now' ), 'retry failed: item indexed after cause fixed' );

		// Selected content.
		check( is_wp_error( AICXA_Content_Scanner::start( 'selected', array() ) ), 'selected scan with nothing selected is refused' );
		$before_g = rec( 'gutenberg' )->last_indexed;
		sleep( 1 );
		AICXA_Content_Scanner::start( 'selected', array( 'ids' => array( $ids['gutenberg'], $ids['draft'] ) ) );
		$st = AICXA_Content_Scanner::state();
		check( 1 === $st['discovered'] && 1 === $st['skipped'], 'selected IDs: eligible queued, ineligible skipped' );
		drain();
		check( rec( 'gutenberg' )->last_indexed > $before_g && null === rec( 'draft' ), 'selected ID reindexed; draft still excluded' );
		AICXA_Content_Scanner::start( 'selected', array( 'post_types' => array( 'service' ) ) ); drain();
		check( 'completed' === AICXA_Content_Scanner::state()['status'], 'selected content type scan completed' );

		// Stop.
		set_settings( array( 'batch_size' => 2 ) );
		AICXA_Content_Scanner::start( 'reindex' );
		for ( $i = 0; $i < 30 && 'index' !== AICXA_Content_Scanner::state()['phase']; $i++ ) { AICXA_Content_Scanner::run_batch( 0 ); }
		AICXA_Content_Scanner::run_batch( 0 ); // index a couple of items
		$queued_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kt} WHERE queue_source = 'scan'" );
		check( $queued_before > 0, "reindex in progress with {$queued_before} items queued" );
		check( true === AICXA_Content_Scanner::stop(), 'stop accepted' );
		$left     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kt} WHERE queue_source = 'scan'" );
		$pending  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kt} WHERE indexing_status IN ('pending','processing') AND last_indexed IS NOT NULL" );
		check( 0 === $left && 0 === $pending, 'after stop: no scan items queued, previously indexed items back to "indexed"' );
		$r = AICXA_Content_Scanner::run_batch( 5 );
		check( 0 === $r['processed'] && 'stopped' === AICXA_Content_Scanner::state()['status'], 'after stop: background runs do not continue the scan' );
		set_settings( array( 'batch_size' => 10 ) );

		// Lock.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('aicxa_scanner_lock', %s, 'off')", time() + 100 ) );
		$r = AICXA_Content_Scanner::run_batch( 1 );
		check( false === $r['ran'], 'held lock: concurrent batch does not run' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'aicxa_scanner_lock'", time() - 5 ) );
		$r = AICXA_Content_Scanner::run_batch( 1 );
		check( true === $r['ran'] && null === $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'aicxa_scanner_lock'" ), 'expired lock is taken over and released' );

		// Stuck processing.
		$r = rec( 'classic' );
		$wpdb->update( $kt, array( 'indexing_status' => 'processing', 'locked_until' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $r->id ) );
		AICXA_Knowledge_Base::release_stuck();
		check( 'stale' === rec( 'classic' )->indexing_status, 'item stuck in processing is returned to the queue' );
		AICXA_Knowledge_Base::queue_manual( array( (int) $r->id ) ); drain();

		// Daily maintenance catches edits that bypassed hooks.
		$wpdb->update( $wpdb->posts, array( 'post_content' => get_post( $ids['service'] )->post_content . ' Changed by direct import.', 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ), array( 'ID' => $ids['service'] ) );
		clean_post_cache( $ids['service'] );
		$n = AICXA_Content_Scanner::daily_maintenance();
		check( $n >= 1 && 'auto' === rec( 'service' )->queue_source, 'daily maintenance queued content changed outside WordPress hooks' );
		drain();
		check( has( 'service', 'Changed by direct import.' ), 'daily maintenance change reindexed' );

		// No content types.
		set_settings( array( 'post_types' => array() ) );
		check( is_wp_error( AICXA_Content_Scanner::start( 'full' ) ), 'scan refused when no content types are selected' );
		set_settings( array( 'post_types' => array( 'page', 'post', 'product', 'service' ) ) );
		done();

	case 'background':
		// Real background path: Action Scheduler (bundled with WooCommerce) runs the batches.
		check( 'action_scheduler' === AICXA_Content_Scanner::runner(), 'Action Scheduler detected (provided by WooCommerce)' );
		AICXA_Content_Scanner::start( 'reindex' );
		check( as_has_scheduled_action( 'aicxa_scanner_batch', array(), 'aicxa' ), 'batch enqueued in Action Scheduler group "aca"' );
		$runs = 0;
		for ( $i = 0; $i < 200 && AICXA_Content_Scanner::is_running(); $i++ ) {
			ActionScheduler_QueueRunner::instance()->run( 'ACA test' );
			$runs++;
		}
		check( 'completed' === AICXA_Content_Scanner::state()['status'], "reindex completed through Action Scheduler ({$runs} queue runs)" );
		$failed = AICXA_Knowledge_Base::counts()['failed'];
		check( 0 === $failed, 'no failed items' );
		done();
}
echo "unknown step\n";
exit( 2 );
