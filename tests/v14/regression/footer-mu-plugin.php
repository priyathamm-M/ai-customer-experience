<?php
/**
 * Test fixture: with ?v13footer=1, prints a footer like the dev site's (social icons at the
 * bottom right, in the page flow) so the launcher keep-clear behaviour can be tested.
 */
add_action( 'wp_footer', function () {
	if ( empty( $_GET['v13footer'] ) ) { return; }
	echo '<div style="height:1400px"></div><footer class="v13-footer" style="background:#0b1a2e;color:#cbd5e1;padding:24px;display:flex;justify-content:space-between;align-items:center;min-height:72px;box-sizing:border-box">'
		. '<span>&copy; Example footer</span><span class="v13-social" style="display:flex;gap:18px">'
		. '<a href="https://www.facebook.com/example" aria-label="Facebook" style="display:inline-block;width:24px;height:24px;background:#fff"></a>'
		. '<a href="https://x.com/example" aria-label="X" style="display:inline-block;width:24px;height:24px;background:#fff"></a>'
		. '<a href="https://www.youtube.com/example" aria-label="YouTube" style="display:inline-block;width:24px;height:24px;background:#fff"></a>'
		. '<a href="https://www.pinterest.com/example" aria-label="Pinterest" style="display:inline-block;width:24px;height:24px;background:#fff"></a>'
		. '<a href="https://www.google.com/maps/search/?api=1&query=example" aria-label="Map" style="display:inline-block;width:24px;height:24px;background:#fff"></a>'
		. '</span></footer>';
}, 99 );
