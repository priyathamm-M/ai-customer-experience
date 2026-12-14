<?php
/**
 * Builds Milestone 2 fixture content. Usage: php m2-fixtures.php <site_dir>
 * Stores fixture IDs in the option aicxa_fixture_ids.
 */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
wp_set_current_user( 1 );
$ids = array();

function mk( $title, $content, $args = array() ) {
	$id = wp_insert_post( array_merge( array( 'post_title' => $title, 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'page' ), $args ), true );
	if ( is_wp_error( $id ) ) { echo 'ERR ' . $title . ': ' . $id->get_error_message() . "\n"; exit( 1 ); }
	return $id;
}
function eid() { return substr( md5( uniqid( '', true ) ), 0, 7 ); }

/* ---------- Gutenberg ---------- */
$pattern = wp_insert_post( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Contact pattern', 'post_content' => "<!-- wp:paragraph -->\n<p>Synced pattern text: call us on 555-0100.</p>\n<!-- /wp:paragraph -->" ) );
$ids['gutenberg'] = mk( 'About Our Company', <<<HTML
<!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Our Story</h2>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p>We started in 2010 as a <strong>small bakery</strong> in Pune.</p>
<!-- /wp:paragraph -->
<!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">What We Offer</h3>
<!-- /wp:heading -->
<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item --><li>Custom cakes</li><!-- /wp:list-item --><!-- wp:list-item --><li>Catering<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Weddings</li><!-- /wp:list-item --></ul><!-- /wp:list --></li><!-- /wp:list-item --></ul>
<!-- /wp:list -->
<!-- wp:table -->
<figure class="wp-block-table"><table><thead><tr><th>Day</th><th>Hours</th></tr></thead><tbody><tr><td>Monday</td><td>9am to 6pm</td></tr></tbody></table></figure>
<!-- /wp:table -->
<!-- wp:details -->
<details class="wp-block-details"><summary>Do you deliver?</summary><!-- wp:paragraph -->
<p>Yes, we deliver within 10 km.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
<!-- wp:details -->
<details class="wp-block-details"><summary>Do you offer vegan cakes?</summary><!-- wp:paragraph -->
<p>Yes, every cake has a vegan option.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
<!-- wp:block {"ref":$pattern} /-->
<!-- wp:html -->
<script>var secret = "SCRIPT_SHOULD_NOT_APPEAR";</script><style>.x{color:red}</style>
<!-- /wp:html -->
<!-- wp:shortcode -->
[aicxa_test_shortcode]
<!-- /wp:shortcode -->
HTML
);

/* ---------- Classic editor ---------- */
$ids['classic'] = mk( 'Shipping Information', "<h2>Delivery times</h2>\nOrders ship within two business days.\n\nInternational shipping takes 7&nbsp;to 14 days.\n\n<ul>\n<li>Free shipping over ₹999</li>\n</ul>\n[aicxa_test_shortcode]\n[aicxa_test_echo]\n<form><input value=\"FORM_SHOULD_NOT_APPEAR\"></form><span class=\"screen-reader-text\">SR_ONLY_TEXT</span>" );

/* ---------- Posts with SEO FAQ blocks ---------- */
$yoast_q = array( array( 'id' => 'faq-1', 'question' => array( 'How long is the warranty?' ), 'answer' => array( 'Two years.' ), 'jsonQuestion' => 'How long is the warranty?', 'jsonAnswer' => 'Two <strong>years</strong>.' ), array( 'id' => 'faq-2', 'jsonQuestion' => 'Can I return items?', 'jsonAnswer' => 'Within 30 days.' ) );
$ids['yoast_faq'] = mk( 'Warranty Questions', '<!-- wp:yoast/faq-block ' . wp_json_encode( array( 'questions' => $yoast_q ) ) . ' -->' . "\n" . '<div class="schema-faq wp-block-yoast-faq-block"><div class="schema-faq-section"><strong class="schema-faq-question">How long is the warranty?</strong><p class="schema-faq-answer">Two <strong>years</strong>.</p></div><div class="schema-faq-section"><strong class="schema-faq-question">Can I return items?</strong><p class="schema-faq-answer">Within 30 days.</p></div></div>' . "\n<!-- /wp:yoast/faq-block -->", array( 'post_type' => 'post' ) );
$rm_q = array( array( 'id' => 'rm-1', 'title' => 'Is parking available?', 'content' => 'Free parking behind the store.', 'visible' => true ), array( 'id' => 'rm-2', 'title' => 'Hidden question', 'content' => 'Not shown', 'visible' => false ) );
$ids['rankmath_faq'] = mk( 'Store Visit Help', '<!-- wp:rank-math/faq-block ' . wp_json_encode( array( 'questions' => $rm_q ) ) . ' -->' . "\n" . '<div class="wp-block-rank-math-faq-block"><div class="rank-math-faq-item"><h3 class="rank-math-question">Is parking available?</h3><div class="rank-math-answer">Free parking behind the store.</div></div></div>' . "\n<!-- /wp:rank-math/faq-block -->", array( 'post_type' => 'post' ) );

/* ---------- Custom post types ---------- */
$ids['service'] = mk( 'Website Design', '<!-- wp:paragraph --><p>We design fast WordPress websites for small businesses.</p><!-- /wp:paragraph -->', array( 'post_type' => 'service' ) );
$ids['internal'] = mk( 'Internal pricing note', 'INTERNAL_SHOULD_NOT_APPEAR', array( 'post_type' => 'internal_note' ) );

/* ---------- Must NOT be indexed ---------- */
$ids['draft']    = mk( 'Draft page', 'DRAFT_SHOULD_NOT_APPEAR', array( 'post_status' => 'draft' ) );
$ids['private']  = mk( 'Private page', 'PRIVATE_SHOULD_NOT_APPEAR', array( 'post_status' => 'private' ) );
$ids['password'] = mk( 'Password page', 'PASSWORD_SHOULD_NOT_APPEAR', array( 'post_password' => 'secret' ) );
$ids['future']   = mk( 'Scheduled page', 'FUTURE_SHOULD_NOT_APPEAR', array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) );
$ids['trash']    = mk( 'Trashed page', 'TRASH_SHOULD_NOT_APPEAR' );
wp_trash_post( $ids['trash'] );
$ids['noindex']  = mk( 'Noindex page', 'NOINDEX_SHOULD_NOT_APPEAR' );
update_post_meta( $ids['noindex'], '_yoast_wpseo_meta-robots-noindex', '1' );
$ids['excluded_setting'] = mk( 'Excluded by setting', 'EXCLUDED_SETTING_SHOULD_NOT_APPEAR' );
$ids['broken']   = mk( 'Broken shortcode page', '[aicxa_test_broken]' );
$ids['empty']    = mk( 'Image only page', '<!-- wp:image --><figure class="wp-block-image"><img src="x.jpg" alt=""/></figure><!-- /wp:image -->' );
$ids['long']     = mk( 'Long Guide', str_repeat( "<h2>Section heading</h2>\n<p>" . str_repeat( 'This sentence makes the guide long enough to need several chunks. ', 30 ) . "</p>\n", 4 ) );

/* ---------- Elementor (saved through Elementor's own document API) ---------- */
$el_page = mk( 'Elementor Services Page', '', array() );
$elements = array(
	array( 'id' => eid(), 'elType' => 'container', 'isInner' => false, 'settings' => array(), 'elements' => array(
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'heading', 'isInner' => false, 'settings' => array( 'title' => 'Plumbing Services', 'header_size' => 'h1' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'isInner' => false, 'settings' => array( 'editor' => '<p>We fix <em>leaks</em> fast.</p><script>alert("EL_SCRIPT_SHOULD_NOT_APPEAR")</script>' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'icon-list', 'isInner' => false, 'settings' => array( 'icon_list' => array( array( '_id' => eid(), 'text' => 'Licensed plumbers' ), array( '_id' => eid(), 'text' => '24/7 emergency line' ) ) ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'accordion', 'isInner' => false, 'settings' => array( 'tabs' => array( array( '_id' => eid(), 'tab_title' => 'Do you work weekends?', 'tab_content' => '<p>Yes, Saturday and Sunday.</p>' ), array( '_id' => eid(), 'tab_title' => 'Do you give quotes?', 'tab_content' => '<p>Free quotes on request.</p>' ) ) ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'tabs', 'isInner' => false, 'settings' => array( 'tabs' => array( array( '_id' => eid(), 'tab_title' => 'Residential', 'tab_content' => 'Homes and apartments.' ) ) ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'icon-box', 'isInner' => false, 'settings' => array( 'title_text' => 'Fast response', 'description_text' => 'We arrive within one hour.' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'testimonial', 'isInner' => false, 'settings' => array( 'testimonial_content' => 'Best plumbers in town.', 'testimonial_name' => 'Asha', 'testimonial_job' => 'Homeowner' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'counter', 'isInner' => false, 'settings' => array( 'ending_number' => 500, 'suffix' => '+', 'title' => 'Happy customers' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'button', 'isInner' => false, 'settings' => array( 'text' => 'Book a plumber' ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'image', 'isInner' => false, 'settings' => array( 'image' => array( 'url' => 'https://example.com/IMAGE_URL_SHOULD_NOT_APPEAR.jpg' ) ), 'elements' => array() ),
	) ),
);
$doc = \Elementor\Plugin::$instance->documents->get( $el_page );
$saved = $doc->save( array( 'elements' => $elements, 'settings' => array() ) );
update_post_meta( $el_page, '_elementor_edit_mode', 'builder' ); // Set by the editor's "Edit with Elementor".
$ids['elementor'] = $el_page;
echo 'elementor core save: ' . var_export( (bool) $saved, true ) . ' edit_mode=' . get_post_meta( $el_page, '_elementor_edit_mode', true ) . ' widgets_saved=' . substr_count( get_post_meta( $el_page, '_elementor_data', true ), '"widgetType"' ) . "\n";

/* Elementor 4 atomic elements, saved through the API. */
$at_page = mk( 'Atomic Elementor Page', '' );
$atomic = array(
	array( 'id' => eid(), 'elType' => 'e-div-block', 'isInner' => false, 'settings' => array(), 'elements' => array(
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'e-heading', 'isInner' => false, 'settings' => array( 'tag' => array( '$$type' => 'string', 'value' => 'h2' ), 'title' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => 'Atomic heading text' ), 'children' => array() ) ) ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'e-paragraph', 'isInner' => false, 'settings' => array( 'paragraph' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => 'Atomic paragraph about solar panels.' ), 'children' => array() ) ) ), 'elements' => array() ),
		array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'e-button', 'isInner' => false, 'settings' => array( 'text' => array( '$$type' => 'html-v3', 'value' => array( 'content' => array( '$$type' => 'string', 'value' => 'Get a solar quote' ), 'children' => array() ) ) ), 'elements' => array() ),
	) ),
);
$saved = \Elementor\Plugin::$instance->documents->get( $at_page )->save( array( 'elements' => $atomic, 'settings' => array() ) );
update_post_meta( $at_page, '_elementor_edit_mode', 'builder' );
$ids['atomic'] = $at_page;
$atomic_raw = get_post_meta( $at_page, '_elementor_data', true );
echo 'elementor atomic save: ' . var_export( (bool) $saved, true ) . ' has_atomic_heading=' . ( false !== strpos( $atomic_raw, 'Atomic heading text' ) ? 'yes' : 'no' ) . "\n";

/* Elementor Pro widgets: Pro is not installed, so Elementor (free) cannot save them.
   Write _elementor_data exactly as Elementor Pro stores it (fixture-based test). */
$pro_page = mk( 'Pricing (Elementor Pro widgets)', 'Elementor plain-text copy' );
$pro = array(
	array( 'id' => eid(), 'elType' => 'section', 'isInner' => false, 'settings' => array(), 'elements' => array(
		array( 'id' => eid(), 'elType' => 'column', 'isInner' => false, 'settings' => array( '_column_size' => 100 ), 'elements' => array(
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'price-table', 'settings' => array( 'heading' => 'Gold Plan', 'sub_heading' => 'For growing teams', 'currency_symbol' => 'dollar', 'price' => '49', 'period' => 'per month', 'features_list' => array( array( '_id' => eid(), 'item_text' => 'Unlimited users' ), array( '_id' => eid(), 'item_text' => 'Priority support' ) ), 'button_text' => 'Choose Gold' ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'price-list', 'settings' => array( 'price_list' => array( array( '_id' => eid(), 'title' => 'Haircut', 'price' => '$20', 'item_description' => 'Wash and cut' ) ) ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'flip-box', 'settings' => array( 'title_text_a' => 'Front title', 'description_text_a' => 'Front text', 'title_text_b' => 'Back title', 'description_text_b' => 'Back text', 'button_text' => 'Flip CTA' ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'animated-headline', 'settings' => array( 'headline_style' => 'rotate', 'before_text' => 'We build', 'rotating_text' => "websites\napps", 'after_text' => 'for you' ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'call-to-action', 'settings' => array( 'title' => 'Start today', 'description' => 'No setup fee.', 'button' => 'Sign up' ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'testimonial-carousel', 'settings' => array( 'slides' => array( array( '_id' => eid(), 'content' => 'Carousel review text', 'name' => 'Ravi', 'title' => 'CEO' ) ) ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'nested-accordion', 'settings' => array( 'items' => array( array( '_id' => eid(), 'item_title' => 'What payment methods?' ), array( '_id' => eid(), 'item_title' => 'Can I cancel anytime?' ) ) ), 'elements' => array(
				array( 'id' => eid(), 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => 'Cards and UPI.' ), 'elements' => array() ) ) ),
				array( 'id' => eid(), 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => 'Yes, cancel any time.' ), 'elements' => array() ) ) ),
			) ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'some-addon-widget', 'settings' => array( 'box_title' => 'Third party addon title', 'box_link' => array( 'url' => 'https://example.com' ), 'box_color' => '#ff0000', 'feature_items' => array( array( 'item_label' => 'Addon list item' ) ) ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'DYNAMIC_FALLBACK', '__dynamic__' => array( 'title' => '[elementor-tag id="1a2b3c4" name="post-title" settings="%7B%7D"]' ) ), 'elements' => array() ),
			array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'form', 'settings' => array( 'form_name' => 'FORM_WIDGET_SHOULD_NOT_APPEAR', 'button_text' => 'Send' ), 'elements' => array() ),
		) ),
	) ),
);
update_post_meta( $pro_page, '_elementor_edit_mode', 'builder' );
update_post_meta( $pro_page, '_elementor_data', wp_slash( wp_json_encode( $pro ) ) );
$ids['elementor_pro'] = $pro_page;

/* Global widget + Template widget referencing elementor_library posts. */
$global = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Global CTA' ) );
update_post_meta( $global, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'title' => 'Global widget heading text' ), 'elements' => array() ) ) ) ) );
$section_tpl = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'Reusable section' ) );
update_post_meta( $section_tpl, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => eid(), 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => 'Template widget body text' ), 'elements' => array() ) ) ) ) ) ) );
$ref_page = mk( 'Page using templates', '' );
update_post_meta( $ref_page, '_elementor_edit_mode', 'builder' );
update_post_meta( $ref_page, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => eid(), 'elType' => 'container', 'settings' => array(), 'elements' => array(
	array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'global', 'templateID' => $global, 'settings' => array(), 'elements' => array() ),
	array( 'id' => eid(), 'elType' => 'widget', 'widgetType' => 'template', 'settings' => array( 'template_id' => (string) $section_tpl ), 'elements' => array() ),
) ) ) ) ) );
$ids['elementor_templates'] = $ref_page;

/* Corrupt Elementor JSON: must fall back to the plain-text copy in post_content. */
$corrupt = mk( 'Corrupt Elementor page', '<p>Plain text fallback copy of the page.</p>' );
update_post_meta( $corrupt, '_elementor_edit_mode', 'builder' );
update_post_meta( $corrupt, '_elementor_data', '[{"id":"abc","elType":' );
$ids['elementor_corrupt'] = $corrupt;

/* ---------- WooCommerce ---------- */
$cat = wp_insert_term( 'Cakes', 'product_cat' );
$tag = wp_insert_term( 'Bestseller', 'product_tag' );
$attr_vis = new WC_Product_Attribute(); $attr_vis->set_name( 'Flavour' ); $attr_vis->set_options( array( 'Chocolate', 'Vanilla' ) ); $attr_vis->set_visible( true );
$attr_hid = new WC_Product_Attribute(); $attr_hid->set_name( 'Supplier' ); $attr_hid->set_options( array( 'HIDDEN_SUPPLIER_SHOULD_NOT_APPEAR' ) ); $attr_hid->set_visible( false );

$p = new WC_Product_Simple();
$p->set_name( 'Chocolate Truffle Cake' );
$p->set_regular_price( '1200' ); $p->set_sale_price( '999' );
$p->set_sku( 'CAKE-001' );
$p->set_short_description( 'Rich dark chocolate cake.' );
$p->set_description( "<!-- wp:paragraph --><p>Serves 8 people. Made fresh daily.</p><!-- /wp:paragraph -->" );
$p->set_category_ids( array( $cat['term_id'] ) ); $p->set_tag_ids( array( $tag['term_id'] ) );
$p->set_attributes( array( $attr_vis, $attr_hid ) );
$ids['product_simple'] = $p->save();

$v = new WC_Product_Variable(); $v->set_name( 'Cupcake Box' ); $v->set_description( 'Choose your box size.' );
$size = new WC_Product_Attribute(); $size->set_name( 'Size' ); $size->set_options( array( '6', '12' ) ); $size->set_visible( true ); $size->set_variation( true );
$v->set_attributes( array( $size ) ); $vid = $v->save();
foreach ( array( '6' => '300', '12' => '550' ) as $s => $price ) {
	$var = new WC_Product_Variation(); $var->set_parent_id( $vid ); $var->set_attributes( array( 'size' => $s ) ); $var->set_regular_price( $price ); $var->save();
	$ids[ 'variation_' . $s ] = $var->get_id();
}
WC_Product_Variable::sync( $vid );
$ids['product_variable'] = $vid;

$h = new WC_Product_Simple(); $h->set_name( 'Hidden Wholesale Item' ); $h->set_regular_price( '10' ); $h->set_description( 'HIDDEN_PRODUCT_SHOULD_NOT_APPEAR' ); $h->set_catalog_visibility( 'hidden' );
$ids['product_hidden'] = $h->save();
$o = new WC_Product_Simple(); $o->set_name( 'Seasonal Mango Cake' ); $o->set_regular_price( '800' ); $o->set_stock_status( 'outofstock' ); $o->set_description( 'Available in summer.' );
$ids['product_oos'] = $o->save();

$ids['wc_cart']     = (int) wc_get_page_id( 'cart' );
$ids['wc_checkout'] = (int) wc_get_page_id( 'checkout' );
$ids['wc_account']  = (int) wc_get_page_id( 'myaccount' );
$ids['wc_shop']     = (int) wc_get_page_id( 'shop' );

update_option( 'aicxa_fixture_ids', $ids, false );
echo 'fixtures created: ' . count( $ids ) . "\n";
