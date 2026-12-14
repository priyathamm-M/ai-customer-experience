<?php
/* Test-only fixtures for the ACA scanner test suite. Not part of the plugin. */
add_action( 'init', function () {
	register_post_type( 'service', array( 'public' => true, 'label' => 'Services', 'supports' => array( 'title', 'editor' ), 'show_in_rest' => true ) );
	register_post_type( 'internal_note', array( 'public' => false, 'label' => 'Internal notes' ) );
} );
add_shortcode( 'aicxa_test_shortcode', function () { return '<p>Shortcode rendered text: opening hours are 9 to 5.</p>'; } );
add_shortcode( 'aicxa_test_echo', function () { echo 'Echoed shortcode output'; return ''; } );
add_shortcode( 'aicxa_test_broken', function () {
	if ( get_option( 'aicxa_test_break', '1' ) ) { throw new RuntimeException( 'Simulated extraction failure' ); }
	return 'Broken shortcode is fixed now';
} );
// Test-only: slows extraction so the UI Stop button can be exercised.
add_filter( 'aicxa_extracted_document', function ( $nodes ) { if ( get_option( 'aicxa_test_slow' ) ) { usleep( 600000 ); } return $nodes; } );
