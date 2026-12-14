<?php
/** Adds a small "hosting company" website (Gutenberg pages) used by the retrieval tests. Usage: php fixtures-hosting.php <site_dir> */
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
function blocks( array $parts ) {
	$out = '';
	foreach ( $parts as $p ) {
		if ( 'h' === $p[0] ) { $out .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">{$p[1]}</h2>\n<!-- /wp:heading -->\n"; }
		if ( 'p' === $p[0] ) { $out .= "<!-- wp:paragraph -->\n<p>{$p[1]}</p>\n<!-- /wp:paragraph -->\n"; }
		if ( 'ul' === $p[0] ) { $out .= "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( '', array_map( function ( $i ) { return "<!-- wp:list-item --><li>$i</li><!-- /wp:list-item -->"; }, $p[1] ) ) . "</ul>\n<!-- /wp:list -->\n"; }
	}
	return $out;
}
$pages = array(
	'Dedicated Servers' => array(
		array( 'p', 'Our dedicated servers give your business a physical machine that is not shared with any other customer. They suit busy online stores, databases and applications that need consistent performance.' ),
		array( 'h', 'Hardware specifications' ),
		array( 'ul', array( 'Intel Xeon E-2388G processor with 8 cores', '64 GB ECC memory', 'Two 1 TB NVMe SSD drives in RAID 1', '1 Gbps unmetered network port' ) ),
		array( 'h', 'Management options' ),
		array( 'p', 'Choose fully managed servers, where our engineers handle operating system updates, security patches and 24/7 monitoring, or self-managed servers with full root access.' ),
		array( 'h', 'Pricing' ),
		array( 'p', 'Dedicated servers start at $149 per month with free setup.' ),
	),
	'Cloud VPS Hosting' => array(
		array( 'p', 'A cloud VPS is a virtual private server running on our redundant cloud platform. It is a cost-effective choice for websites, development environments and small applications.' ),
		array( 'h', 'Benefits of cloud VPS' ),
		array( 'ul', array( 'Scale CPU and memory up or down within minutes', 'Automatic daily snapshots', '99.9% uptime service level agreement', 'Pay monthly with no long-term contract' ) ),
		array( 'h', 'Plans' ),
		array( 'p', 'Plans start at 2 vCPU and 4 GB memory for $24 per month.' ),
	),
	'Our Data Centers' => array(
		array( 'p', 'All servers are hosted in our two data centers in Omaha and Chicago.' ),
		array( 'h', 'Physical security' ),
		array( 'p', 'The facilities are protected by biometric access control, video surveillance and security staff on site around the clock.' ),
		array( 'h', 'Power and cooling' ),
		array( 'p', 'Each data center has N+1 UPS systems, diesel generators and redundant cooling.' ),
	),
	'Server Security' => array(
		array( 'p', 'Every server plan includes DDoS protection and a network firewall at no extra cost.' ),
		array( 'h', 'Security features' ),
		array( 'ul', array( 'Always-on DDoS mitigation up to 40 Gbps', 'Network firewall with custom rules', 'Free SSL certificates', 'Optional malware scanning' ) ),
	),
	'Case Study: Online Store Migration' => array(
		array( 'p', 'For example, a regional furniture retailer moved its online store from shared hosting to one of our managed dedicated servers. Page load times fell from 4.2 seconds to 1.1 seconds, and the store handled its holiday sale traffic without downtime.' ),
	),
	'Business Email Hosting' => array(
		array( 'p', 'Professional email addresses on your own domain, with spam filtering and 50 GB mailboxes.' ),
	),
);
$ids = array();
foreach ( $pages as $title => $parts ) {
	$existing = get_page_by_title( $title, OBJECT, 'page' );
	if ( $existing ) { wp_delete_post( $existing->ID, true ); }
	$ids[] = wp_insert_post( array( 'post_title' => $title, 'post_content' => blocks( $parts ), 'post_status' => 'publish', 'post_type' => 'page' ) );
}
AICXA_Content_Scanner::start( 'full' );
for ( $i = 0; $i < 80; $i++ ) { $r = AICXA_Content_Scanner::run_batch( 20 ); if ( empty( $r['more'] ) ) break; }
echo 'hosting pages: ' . count( $ids ) . ', indexed records: ' . AICXA_Analytics::overview()['indexed_pages'] . "\n";
