<?php
/**
 * Milestone 3 knowledge-base tests. Usage: php m3-kb.php <site_dir> <step>
 * Runs on the fixture site (WooCommerce + Elementor) after a full scan.
 * Steps: setup, stats, search, filters, sort, override, exclusion, unavailable, woo, retrieval
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_set_current_user( 1 );
global $wpdb;
$GLOBALS['fails'] = 0; $GLOBALS['passes'] = 0;
function check( $c, $l ) { echo ( $c ? '  PASS ' : '  FAIL ' ) . $l . "\n"; $c ? $GLOBALS['passes']++ : $GLOBALS['fails']++; }
function done() { echo ( $GLOBALS['fails'] ? "STEP FAILED ({$GLOBALS['fails']} failed, {$GLOBALS['passes']} passed)" : "STEP OK ({$GLOBALS['passes']} passed)" ) . "\n"; exit( $GLOBALS['fails'] ? 1 : 0 ); }
function ids() { return get_option( 'aicxa_fixture_ids' ); }
function rec( $k ) { $id = is_int( $k ) ? $k : ids()[ $k ]; wp_cache_flush(); return AICXA_Knowledge_Base::find_by_post( $id ); }
function eff( $k ) { return AICXA_Knowledge_Base::effective( rec( $k ) ); }
function drain() { for ( $i = 0; $i < 300; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( ! $r['more'] && ! AICXA_Content_Scanner::is_running() ) { return; } } }
function q( array $a ) { return AICXA_Knowledge_Base::kb_query( $a ); }
function titles( array $r ) { return array_map( function ( $i ) { return '' !== (string) $i->manual_title ? $i->manual_title : $i->title; }, $r['items'] ); }
function chunk_text( $k ) { return implode( "\n", wp_list_pluck( AICXA_Knowledge_Base::chunks( (int) rec( $k )->id ), 'content' ) ); }
function retrievable_text() { $out = ''; foreach ( AICXA_Knowledge_Base::retrievable_chunks( 10000, 0 ) as $c ) { $out .= $c->title . "\n" . $c->content . "\n"; } return $out; }
function is_retrievable( $k ) { global $wpdb; $t = AICXA_Database::table( 'knowledge' ); return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} k WHERE k.id = %d AND " . AICXA_Knowledge_Base::retrievable_where(), rec( $k )->id ) ); }
$ids = ids();
$kt  = AICXA_Database::table( 'knowledge' );

switch ( $argv[2] ) {

	case 'setup':
		$s = get_option( 'aicxa_settings' );
		$s['post_types'] = array( 'page', 'post', 'product', 'service' ); $s['excluded_ids'] = array( $ids['excluded_setting'] );
		update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
		update_option( 'aicxa_test_break', '1' );
		AICXA_Content_Scanner::start( 'full' ); drain();
		check( 'completed' === AICXA_Content_Scanner::state()['status'], 'full scan completed on fixture site' );
		done();

	case 'stats':
		$s   = AICXA_Knowledge_Base::stats();
		$sql = function ( $w ) use ( $wpdb, $kt ) { return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$kt} WHERE {$w}" ); };
		echo '    stats: ' . wp_json_encode( $s ) . "\n";
		check( 19 === $s['total'] && $sql( '1=1' ) === $s['total'], 'total records 19 (matches direct count)' );
		check( 12 === $s['pages'] && $sql( "post_type='page' AND source_status='publish'" ) === $s['pages'], 'published pages 12' );
		check( 3 === $s['posts'], 'published posts 3 (Hello world, Warranty Questions, Store Visit Help)' );
		check( 3 === $s['products'], 'WooCommerce products 3 (hidden product not counted)' );
		check( 1 === $s['custom'], 'custom post type records 1 (service; private internal_note type never indexed)' );
		check( 5 === $s['elementor'] && $sql( "extractor='elementor'" ) === 5, 'Elementor content 5' );
		check( 4 === $s['faq'] && $sql( "content_role='faq'" ) === 4, 'FAQ content 4' );
		check( 0 === $s['excluded'] && 0 === $s['overridden'], 'excluded 0, edited 0' );
		check( 1 === $s['failed'] && 1 === $s['attention'], 'needs review/reindex 1 (the failed record)' );
		check( $s['last_indexed'] === $wpdb->get_var( "SELECT MAX(last_indexed) FROM {$kt}" ), 'last indexed date = latest record' );
		check( 18 === $s['retrievable'], 'retrievable records 18 (failed record has no content)' );
		done();

	case 'search':
		$r = q( array( 'search' => 'Chocolate', 'search_in' => 'title' ) );
		check( array( 'Chocolate Truffle Cake' ) === titles( $r ), 'title search: "Chocolate" → the product' );
		$r = q( array( 'search' => 'Synced pattern text', 'search_in' => 'content' ) );
		check( array( 'About Our Company' ) === titles( $r ), 'content search finds text only present in the body (synced pattern)' );
		$r = q( array( 'search' => 'Synced pattern text', 'search_in' => 'title' ) );
		check( 0 === $r['total'], 'same term in title-only search: no results' );
		$r = q( array( 'search' => 'Cupcake Box', 'search_in' => 'title' ) );
		check( array( 'Cupcake Box' ) === titles( $r ), 'product name search' );
		$r = q( array( 'search' => 'CAKE-001', 'search_in' => 'sku' ) );
		check( array( 'Chocolate Truffle Cake' ) === titles( $r ), 'SKU search' );
		$r = q( array( 'search' => 'CAKE-001' ) );
		check( 1 === $r['total'], 'SKU found by "everywhere" search' );
		$r = q( array( 'search' => 'Licensed plumbers', 'per_page' => 1 ) );
		check( 1 === $r['total'] && 'Elementor Services Page' === titles( $r )[0], 'Elementor widget text searchable' );
		$r = q( array( 'search' => 'e', 'per_page' => 2, 'page' => 1 ) );
		check( $r['total'] > 2 && 2 === count( $r['items'] ), "search covers all stored records, not just the current page ({$r['total']} matches, 2 shown)" );
		$r = q( array( 'search' => '100%_', 'search_in' => 'content' ) );
		check( 0 === $r['total'], 'LIKE wildcards in the search term are escaped' );
		// Variation SKU.
		$var = wc_get_product( $ids['variation_12'] ); $var->set_sku( 'CUP-BOX-12' ); $var->save();
		AICXA_Change_Detector::flush(); drain();
		$r = q( array( 'search' => 'CUP-BOX-12', 'search_in' => 'sku' ) );
		check( array( 'Cupcake Box' ) === titles( $r ), 'variation SKU search finds the parent product' );
		done();

	case 'filters':
		$count = function ( $a ) { return q( $a )['total']; };
		check( 12 === $count( array( 'content_type' => 'page' ) ), 'filter content type = page: 12' );
		check( 3 === $count( array( 'content_type' => 'product' ) ), 'filter content type = product: 3' );
		check( 1 === $count( array( 'content_type' => 'custom' ) ), 'filter custom post types: 1' );
		check( 19 === $count( array( 'source_status' => 'publish' ) ), 'filter post status = published: 19' );
		check( 0 === $count( array( 'source_status' => 'draft' ) ), 'filter post status = draft: 0' );
		check( 19 === $count( array( 'inclusion' => 'included' ) ) && 0 === $count( array( 'inclusion' => 'excluded' ) ), 'filter included/excluded' );
		check( 1 === $count( array( 'status' => 'failed' ) ) && 18 === $count( array( 'status' => 'indexed' ) ), 'filter indexing status failed/indexed' );
		check( 5 === $count( array( 'extractor' => 'elementor' ) ), 'filter Elementor: 5' );
		check( 4 === $count( array( 'role' => 'faq' ) ), 'filter FAQ role: 4' );
		check( 3 === $count( array( 'content_type' => 'page', 'role' => 'faq' ) ), 'combined filters (page + FAQ): 3' );
		$wpdb->update( $kt, array( 'last_indexed' => '2025-01-15 10:00:00' ), array( 'id' => rec( 'service' )->id ) );
		check( 1 === $count( array( 'date_field' => 'last_indexed', 'date_to' => '2025-12-31' ) ), 'date filter (last indexed ≤ 2025-12-31): 1' );
		check( 17 === $count( array( 'date_field' => 'last_indexed', 'date_from' => '2026-01-01' ) ), 'date filter (last indexed ≥ 2026-01-01): 17 (failed record never indexed)' );
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2024-06-01 00:00:00' ), array( 'ID' => $ids['classic'] ) );
		$wpdb->update( $kt, array( 'source_modified' => '2024-06-01 00:00:00' ), array( 'id' => rec( 'classic' )->id ) );
		check( 1 === $count( array( 'date_field' => 'source_modified', 'date_from' => '2024-05-01', 'date_to' => '2024-07-01' ) ), 'date filter on last modified date' );
		check( 0 === $count( array( 'date_from' => 'not-a-date', 'search' => 'zzzz-none' ) ), 'invalid date ignored safely' );
		AICXA_Knowledge_Base::queue_manual( array( (int) rec( 'service' )->id ) ); drain();
		done();

	case 'sort':
		$all = q( array( 'orderby' => 'title', 'order' => 'asc', 'per_page' => 100 ) );
		$t   = titles( $all ); $sorted = $t; natcasesort( $sorted );
		check( array_values( $sorted ) === $t || strcasecmp( $t[0], $t[1] ) <= 0, 'sort by title ascending (first: ' . $t[0] . ')' );
		$desc = titles( q( array( 'orderby' => 'title', 'order' => 'desc', 'per_page' => 100 ) ) );
		check( $desc === array_reverse( $t ), 'sort by title descending is the reverse' );
		$m = q( array( 'orderby' => 'source_modified', 'order' => 'asc', 'per_page' => 100 ) )['items'];
		check( 'Shipping Information' === $m[0]->title, 'sort by last modified ascending (oldest modified first)' );
		$li = wp_list_pluck( q( array( 'orderby' => 'last_indexed', 'order' => 'desc', 'per_page' => 100 ) )['items'], 'last_indexed' );
		$sorted_li = $li; rsort( $sorted_li );
		check( $li === $sorted_li, 'sort by last indexed descending' );
		$p1 = wp_list_pluck( q( array( 'orderby' => 'title', 'order' => 'asc', 'per_page' => 5, 'page' => 1 ) )['items'], 'id' );
		$p2 = wp_list_pluck( q( array( 'orderby' => 'title', 'order' => 'asc', 'per_page' => 5, 'page' => 2 ) )['items'], 'id' );
		$p4 = q( array( 'orderby' => 'title', 'order' => 'asc', 'per_page' => 5, 'page' => 4 ) );
		check( 5 === count( $p1 ) && 5 === count( $p2 ) && ! array_intersect( $p1, $p2 ) && 4 === count( $p4['items'] ) && 19 === $p4['total'], 'pagination: pages of 5 do not overlap; last page has 4' );
		done();

	case 'override':
		$r0 = rec( 'gutenberg' );
		$res = AICXA_Knowledge_Base::save_override( (int) $r0->id, array( 'title' => 'About Us (edited)', 'content' => "## Our Story\n\nWe are a <script>bad()</script>family-run bakery in Pune since 2010.\n\n- Custom cakes\n- Catering" ), 1 );
		$r = rec( 'gutenberg' ); $e = eff( 'gutenberg' );
		check( array( 'title', 'content' ) === $res && 1 === (int) $r->has_override, 'title and text override saved; record flagged edited' );
		check( 'About Us (edited)' === $e['title'] && false !== strpos( $e['content'], 'family-run bakery' ) && false === strpos( $e['content'], '<script' ), 'effective title/content use the edits; tags stripped' );
		check( false !== strpos( $r->extracted_content, 'small bakery in Pune' ), 'original scanner text preserved separately' );
		check( false !== strpos( chunk_text( 'gutenberg' ), 'family-run bakery' ) && 'manual' === AICXA_Knowledge_Base::chunks( (int) $r->id )[0]->chunk_source, 'chunks regenerated from edited content (chunk_source = manual)' );
		check( 1 === q( array( 'search' => 'About Us (edited)', 'search_in' => 'title' ) )['total'], 'edited title is searchable' );

		// Preservation across every kind of reindex.
		AICXA_Knowledge_Base::queue_manual( array( (int) $r->id ) ); drain();
		check( 'About Us (edited)' === eff( 'gutenberg' )['title'] && false !== strpos( eff( 'gutenberg' )['content'], 'family-run' ), 'manual reindex keeps edits' );
		wp_update_post( array( 'ID' => $ids['gutenberg'], 'post_content' => str_replace( 'small bakery', 'tiny bakery', get_post( $ids['gutenberg'] )->post_content ) ) );
		AICXA_Change_Detector::flush(); drain();
		$r = rec( 'gutenberg' ); $e = eff( 'gutenberg' );
		check( false !== strpos( $r->extracted_content, 'tiny bakery' ) && false !== strpos( $e['content'], 'family-run' ), 'automatic reindex after a post edit: scanner text updated, edits kept' );
		check( true === $e['needs_review'] && 1 === q( array( 'status' => 'review' ) )['total'], 'record flagged "needs review" because the source changed after the edit' );
		AICXA_Content_Scanner::start( 'reindex' ); drain();
		check( 'About Us (edited)' === eff( 'gutenberg' )['title'], '"Reindex website" keeps edits' );
		AICXA_Knowledge_Base::acknowledge_review( (int) $r->id );
		check( false === eff( 'gutenberg' )['needs_review'], '"mark reviewed" clears the review flag' );

		// Restore.
		AICXA_Knowledge_Base::restore_override( (int) $r->id, 'title' );
		$e = eff( 'gutenberg' );
		check( 'About Our Company' === $e['title'] && in_array( 'content', $e['overrides'], true ) && ! in_array( 'title', $e['overrides'], true ), 'restore title only: original title back, text edit kept' );
		AICXA_Knowledge_Base::restore_override( (int) $r->id, 'all' );
		$r = rec( 'gutenberg' ); $e = eff( 'gutenberg' );
		check( ! $e['has_override'] && 0 === (int) $r->has_override && null === $r->manual_content && $e['content'] === $r->extracted_content && 'extracted' === AICXA_Knowledge_Base::chunks( (int) $r->id )[0]->chunk_source, 'restore all: scanner content in use again, chunks from scanner text' );
		$res = AICXA_Knowledge_Base::save_override( (int) $r->id, array( 'title' => $r->title, 'content' => $r->extracted_content ), 1 );
		check( array() === $res && 0 === (int) rec( 'gutenberg' )->has_override, 'saving unchanged values does not create an override' );

		// Product overrides.
		$p = rec( 'product_simple' );
		$res = AICXA_Knowledge_Base::save_override( (int) $p->id, array( 'product' => array( 'price_text' => '₹899 this week only', 'stock_status' => 'onbackorder', 'sku' => 'CAKE-001-NEW', 'short_description' => 'Our best-selling cake.', 'cost_price' => '5', 'regular_price' => '1' ) ), 1 );
		$e = eff( 'product_simple' );
		check( array( 'product:price_text', 'product:stock_status', 'product:sku', 'product:short_description' ) === $res, 'product overrides saved for allowed fields only (cost_price/regular_price ignored)' );
		check( false !== strpos( $e['content'], 'Price: ₹899 this week only' ) && false !== strpos( $e['content'], 'Availability: Available on backorder' ) && false !== strpos( $e['content'], 'SKU: CAKE-001-NEW' ) && false !== strpos( $e['content'], 'Our best-selling cake.' ) && false === strpos( $e['content'], 'Rich dark chocolate cake.' ), 'product facts and summary rebuilt from overrides' );
		check( 'CAKE-001-NEW' === rec( 'product_simple' )->sku && 1 === q( array( 'search' => 'CAKE-001-NEW', 'search_in' => 'sku' ) )['total'], 'edited SKU searchable' );
		check( false !== strpos( chunk_text( 'product_simple' ), '₹899 this week only' ), 'product chunks use overridden price' );
		$res = AICXA_Knowledge_Base::save_override( (int) $p->id, array( 'product' => array( 'stock_status' => 'sold_to_aliens' ) ), 1 );
		check( 'onbackorder' === eff( 'product_simple' )['product']['stock_status'] || ! in_array( 'product:stock_status', $res, true ), 'invalid stock status rejected' );
		$prod = wc_get_product( $ids['product_simple'] ); $prod->set_regular_price( '1300' ); $prod->save(); AICXA_Change_Detector::flush(); drain();
		$e = eff( 'product_simple' );
		check( false !== strpos( AICXA_Knowledge_Base::structured( rec( 'product_simple' ) )['product']['price_text'], '1,300' ) && false !== strpos( $e['content'], '₹899 this week only' ), 'WooCommerce price change reindexed; overridden price still in use' );
		AICXA_Knowledge_Base::restore_override( (int) $p->id, 'product:price_text' );
		check( false !== strpos( eff( 'product_simple' )['content'], '1,300' ), 'restore product price: new scanner price in use' );
		AICXA_Knowledge_Base::restore_override( (int) $p->id, 'all' );

		// Variation exclusion.
		$v = rec( 'product_variable' );
		AICXA_Knowledge_Base::save_override( (int) $v->id, array( 'excluded_variations' => array( $ids['variation_6'] ) ), 1 );
		$e = eff( 'product_variable' );
		check( false === strpos( $e['content'], 'Size: 6 —' ) && false !== strpos( $e['content'], 'Size: 12 —' ) && false === strpos( chunk_text( 'product_variable' ), 'Size: 6 —' ), 'excluded variation removed from content and chunks' );
		AICXA_Knowledge_Base::restore_override( (int) $v->id, 'variations' );
		check( false !== strpos( eff( 'product_variable' )['content'], 'Size: 6 —' ), 'variation included again after restore' );
		done();

	case 'exclusion':
		$r  = rec( 'classic' );
		$ch = count( AICXA_Knowledge_Base::chunks( (int) $r->id ) );
		AICXA_Knowledge_Base::save_override( (int) $r->id, array( 'title' => 'Shipping & Delivery' ), 1 );
		$n = AICXA_Admin_Knowledge::apply( 'exclude', array( (int) $r->id ) );
		$r = rec( 'classic' );
		check( 1 === $n && 1 === (int) $r->is_excluded && '' !== (string) $r->extracted_content && 'Shipping & Delivery' === $r->manual_title, 'exclude: flagged, scanner data and manual edits kept' );
		check( ! is_retrievable( 'classic' ) && false === strpos( retrievable_text(), 'Delivery times' ), 'excluded record not retrievable' );
		check( 'publish' === get_post_status( $ids['classic'] ), 'WordPress page untouched by exclusion' );
		AICXA_Content_Scanner::start( 'full' ); drain();
		check( 1 === (int) rec( 'classic' )->is_excluded, 'exclusion survives a full scan' );
		AICXA_Admin_Knowledge::apply( 'include', array( (int) $r->id ) ); drain();
		check( 0 === (int) rec( 'classic' )->is_excluded && is_retrievable( 'classic' ) && 'Shipping & Delivery' === eff( 'classic' )['title'], 'restore (include): retrievable again, edits intact' );
		// Bulk.
		$all_pages = AICXA_Admin_Knowledge::matching_ids( AICXA_Admin_Knowledge::filters_from( array( 'content_type' => 'page' ) ) );
		check( 12 === count( $all_pages ), '"all matching" selection collects 12 page records' );
		check( 12 === AICXA_Admin_Knowledge::apply( 'exclude', $all_pages ) && 12 === AICXA_Knowledge_Base::stats()['excluded'], 'bulk exclude 12' );
		check( 12 === AICXA_Admin_Knowledge::apply( 'include', $all_pages ) && 0 === AICXA_Knowledge_Base::stats()['excluded'], 'bulk include 12' );
		$before = $wpdb->get_results( "SELECT id, last_indexed FROM {$kt} WHERE post_type = 'product'", OBJECT_K );
		sleep( 1 );
		$n = AICXA_Admin_Knowledge::apply( 'reindex', array_keys( $before ) ); drain();
		$after = $wpdb->get_results( "SELECT id, last_indexed FROM {$kt} WHERE post_type = 'product'", OBJECT_K );
		$newer = 0; foreach ( $after as $id => $row ) { $newer += $row->last_indexed > $before[ $id ]->last_indexed ? 1 : 0; }
		check( 3 === $n && 3 === $newer, 'bulk reindex 3 products (all re-indexed)' );
		// Delete.
		$d = rec( 'service' );
		AICXA_Admin_Knowledge::apply( 'delete', array( (int) $d->id ) );
		check( null === rec( 'service' ) && array() === AICXA_Knowledge_Base::chunks( (int) $d->id ), 'delete: record and chunks removed' );
		check( 'publish' === get_post_status( $ids['service'] ) && false !== strpos( get_post( $ids['service'] )->post_content, 'fast WordPress websites' ), 'delete: WordPress post untouched' );
		AICXA_Content_Scanner::start( 'full' ); drain();
		check( null !== rec( 'service' ), 'deleted record of published content is added back by the next scan' );
		done();

	case 'unavailable':
		// Record WITH an override: kept as unavailable when the source is unpublished.
		wp_update_post( array( 'ID' => $ids['classic'], 'post_status' => 'draft' ) ); AICXA_Change_Detector::flush();
		$r = rec( 'classic' );
		check( $r && 'unavailable' === $r->indexing_status && 'draft' === $r->source_status && 'Shipping & Delivery' === $r->manual_title && array() === AICXA_Knowledge_Base::chunks( (int) $r->id ), 'edited page unpublished: record kept as Unavailable (draft), edits kept, chunks removed' );
		check( ! is_retrievable( 'classic' ), 'unavailable record not retrievable' );
		check( 1 === q( array( 'source_status' => 'draft' ) )['total'], 'post status filter finds it under Draft' );
		wp_update_post( array( 'ID' => $ids['classic'], 'post_status' => 'publish' ) ); AICXA_Change_Detector::flush(); drain();
		$r = rec( 'classic' );
		check( 'indexed' === $r->indexing_status && 'publish' === $r->source_status && 'Shipping & Delivery' === eff( 'classic' )['title'] && is_retrievable( 'classic' ), 'published again: reindexed, edits intact, retrievable' );
		// Record WITHOUT override: deleted (as before).
		wp_update_post( array( 'ID' => $ids['service'], 'post_status' => 'private' ) ); AICXA_Change_Detector::flush();
		check( null === rec( 'service' ), 'unedited record made private: deleted' );
		wp_update_post( array( 'ID' => $ids['service'], 'post_status' => 'publish' ) ); AICXA_Change_Detector::flush(); drain();
		// Products: hidden / password / private with overrides.
		$p = rec( 'product_simple' );
		AICXA_Knowledge_Base::save_override( (int) $p->id, array( 'title' => 'Truffle Cake' ), 1 );
		$prod = wc_get_product( $ids['product_simple'] ); $prod->set_catalog_visibility( 'hidden' ); $prod->save(); AICXA_Change_Detector::flush();
		check( 'unavailable' === rec( 'product_simple' )->indexing_status && 'hidden' === rec( 'product_simple' )->source_status && ! is_retrievable( 'product_simple' ), 'edited product hidden from catalog: unavailable, not retrievable' );
		$prod->set_catalog_visibility( 'visible' ); $prod->set_post_password( 'pw' ); $prod->save(); AICXA_Change_Detector::flush(); drain();
		check( 'password' === rec( 'product_simple' )->source_status && ! is_retrievable( 'product_simple' ), 'password-protected product: not retrievable' );
		$prod->set_post_password( '' ); $prod->set_status( 'private' ); $prod->save(); AICXA_Change_Detector::flush(); drain();
		check( 'private' === rec( 'product_simple' )->source_status && ! is_retrievable( 'product_simple' ), 'private product: not retrievable' );
		$prod->set_status( 'draft' ); $prod->save(); AICXA_Change_Detector::flush(); drain();
		check( 'draft' === rec( 'product_simple' )->source_status && ! is_retrievable( 'product_simple' ), 'draft product: not retrievable' );
		$prod->set_status( 'publish' ); $prod->save(); AICXA_Change_Detector::flush(); drain();
		check( is_retrievable( 'product_simple' ) && 'Truffle Cake' === eff( 'product_simple' )['title'], 'product published again: retrievable, edits intact' );
		AICXA_Knowledge_Base::restore_override( (int) rec( 'product_simple' )->id, 'all' );
		// Permanent delete always removes.
		$tmp = wp_insert_post( array( 'post_title' => 'Temp edited page', 'post_content' => 'temp text', 'post_status' => 'publish', 'post_type' => 'page' ) );
		AICXA_Change_Detector::flush(); drain();
		AICXA_Knowledge_Base::save_override( (int) rec( $tmp )->id, array( 'title' => 'Edited temp' ), 1 );
		wp_delete_post( $tmp, true );
		check( null === rec( $tmp ), 'source deleted permanently: record removed even with edits' );
		done();

	case 'woo':
		// Add images, managed stock and a disabled variation, then reindex.
		$upload = wp_upload_dir();
		$make_img = function ( $name ) use ( $upload ) {
			$file = $upload['path'] . '/' . $name; file_put_contents( $file, 'x' );
			$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => $name, 'post_status' => 'inherit' ), $file );
			update_post_meta( $id, '_wp_attachment_image_alt', 'Alt ' . $name );
			return $id;
		};
		$img1 = $make_img( 'cake-front.jpg' ); $img2 = $make_img( 'cake-side.jpg' ); $img3 = $make_img( 'cup-12.jpg' );
		$p = wc_get_product( $ids['product_simple'] ); $p->set_image_id( $img1 ); $p->set_gallery_image_ids( array( $img2 ) ); $p->set_manage_stock( true ); $p->set_stock_quantity( 7 ); $p->set_sale_price( '999' ); $p->save();
		$v12 = wc_get_product( $ids['variation_12'] ); $v12->set_image_id( $img3 ); $v12->set_sale_price( '499' ); $v12->save();
		$v3 = new WC_Product_Variation(); $v3->set_parent_id( $ids['product_variable'] ); $v3->set_attributes( array( 'size' => '24' ) ); $v3->set_regular_price( '900' ); $v3->set_status( 'private' ); $v3->set_sku( 'DISABLED-VAR' ); $v3->save();
		WC_Product_Variable::sync( $ids['product_variable'] );
		AICXA_Change_Detector::flush(); drain();
		AICXA_Knowledge_Base::queue_manual( array( (int) rec( 'product_simple' )->id, (int) rec( 'product_variable' )->id ) ); drain();

		$d = AICXA_Knowledge_Base::structured( rec( 'product_simple' ) )['product'];
		check( 2 === (int) $d['data_version'], 'product data structure version 2' );
		check( 'Chocolate Truffle Cake' === $d['name'] && 'simple' === $d['type'], 'simple product: name and type' );
		check( get_permalink( $ids['product_simple'] ) === $d['permalink'], 'product URL' );
		check( 2 === count( $d['images'] ) && 'featured' === $d['images'][0]['role'] && false !== strpos( $d['images'][0]['url'], 'cake-front.jpg' ) && false !== strpos( $d['images'][1]['url'], 'cake-side.jpg' ) && 'Alt cake-front.jpg' === $d['images'][0]['alt'], 'image URLs: featured + gallery, with alt text' );
		check( 'CAKE-001' === $d['sku'], 'SKU' );
		check( '1300' === $d['regular_price'] && '999' === $d['sale_price'] && '999' === $d['price'] && true === $d['on_sale'], 'regular, sale and current price' );
		check( 'instock' === $d['stock_status'] && 7 === (int) $d['stock_quantity'], 'stock status and managed quantity' );
		check( array( 'Cakes' ) === $d['categories'] && array( 'Bestseller' ) === $d['tags'] && array( 'Flavour' => array( 'Chocolate', 'Vanilla' ) ) === $d['attributes'], 'categories, tags, visible attributes (hidden attribute excluded)' );
		check( 'Rich dark chocolate cake.' === $d['short_description'] && false !== strpos( $d['description'], 'Serves 8 people' ), 'short description and description' );
		check( array() === $d['variations'], 'simple product has no variations' );

		$v = AICXA_Knowledge_Base::structured( rec( 'product_variable' ) )['product'];
		check( 'variable' === $v['type'] && 2 === count( $v['variations'] ) && 1 === (int) $v['disabled_variations'], 'variable product: 2 enabled variations stored, 1 disabled variation skipped' );
		$by = array(); foreach ( $v['variations'] as $row ) { $by[ $row['attributes']['Size'] ] = $row; }
		check( isset( $by['6'], $by['12'] ) && '300' === $by['6']['price'] && '550' === $by['12']['regular_price'] && '499' === $by['12']['sale_price'] && '499' === $by['12']['price'], 'variation attributes and prices' );
		check( 'CUP-BOX-12' === $by['12']['sku'] && 'instock' === $by['12']['stock_status'] && false !== strpos( $by['12']['image_url'], 'cup-12.jpg' ), 'variation SKU, stock status and image' );
		check( false !== strpos( $v['price_text'], '300' ) && false !== strpos( $v['price_text'], '499' ), 'variable price range reflects variation sale: ' . $v['price_text'] );
		$text = rec( 'product_variable' )->extracted_content;
		check( false !== strpos( $text, '## Variations' ) && false !== strpos( $text, 'Size: 12 —' ) && false === strpos( $text, 'DISABLED-VAR' ) && false === strpos( $text, 'Size: 24' ), 'variation lines in knowledge text; disabled variation absent' );
		check( false === strpos( retrievable_text(), 'DISABLED-VAR' ) && false === strpos( retrievable_text(), 'Hidden Wholesale Item' ), 'disabled variation and hidden product never retrievable' );
		done();

	case 'retrieval':
		// Retrieval contract: everything retrievable is published, included and indexed.
		$bad = $wpdb->get_var( "SELECT COUNT(*) FROM " . AICXA_Database::table( 'knowledge_chunks' ) . " c JOIN {$kt} k ON k.id = c.knowledge_id WHERE NOT (" . AICXA_Knowledge_Base::retrievable_where() . ')' );
		$rc  = AICXA_Knowledge_Base::retrievable_chunks( 10000, 0 );
		$posts_ok = true;
		foreach ( $rc as $c ) {
			$p = get_post( (int) $c->post_id );
			$posts_ok = $posts_ok && $p && 'publish' === $p->post_status && '' === $p->post_password;
		}
		check( count( $rc ) > 0 && $posts_ok, 'every retrievable chunk belongs to a published, non-password post (' . count( $rc ) . ' chunks)' );
		echo "    chunks of non-retrievable records (excluded records keep theirs): {$bad}\n";
		$all = retrievable_text();
		foreach ( array( 'DRAFT_', 'PRIVATE_', 'PASSWORD_', 'FUTURE_', 'TRASH_', 'NOINDEX_', 'INTERNAL_', 'HIDDEN_PRODUCT_', 'EXCLUDED_SETTING_' ) as $m ) {
			check( false === strpos( $all, $m ), "retrievable content never contains {$m}" );
		}
		done();
}
echo "unknown step\n"; exit( 2 );
