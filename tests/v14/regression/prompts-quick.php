<?php
$_SERVER['HTTP_HOST'] = '127.0.0.1:8082'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
$s = get_option( 'aicxa_settings' );
$s = array_merge( $s, array( 'predefined_replies' => file_get_contents( __DIR__ . '/dev-config.txt' ), 'assistant_name' => 'Omaha SEO Company Assistant', 'business_phone' => '(402) 616-5525', 'business_email' => 'contact@OmahaSEOCompany.com', 'contact_url' => '/contact-us/', 'seo_audit_url' => '/#audit', 'ai_audit_url' => '/#audit', 'kb_answers' => true, 'contact_form_enabled' => true ) );
update_option( 'aicxa_settings', $s ); AICXA_Settings::flush_cache();
foreach ( file( __DIR__ . '/prompts.txt', FILE_IGNORE_NEW_LINES ) as $q ) {
	if ( '' === trim( $q ) ) continue;
	$r = AICXA_Responder::reply( $q );
	printf( "%-62s [%s] %s | actions:%d%s\n", $q, $r['source'], mb_substr( str_replace( "\n", ' / ', $r['text'] ), 0, 110 ), count( $r['actions'] ), $r['open_contact'] ? ' OPENFORM' : '' );
}
