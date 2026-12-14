<?php
/**
 * Plugin Name:       AI Customer Experience Assistant
 * Plugin URI:        https://example.com/ai-customer-experience
 * Description:       Customer experience foundation: website content indexing, local knowledge base, visitor and lead management, conversations, chat widget and voice interface. Phase 1 contains no AI or external API integrations.
 * Version:           0.3.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Your Company
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-customer-experience
 * Domain Path:       /languages
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AICXA_VERSION', '0.3.0' );
define( 'AICXA_DB_VERSION', '1.2.0' );
define( 'AICXA_PLUGIN_FILE', __FILE__ );
define( 'AICXA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AICXA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AICXA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'AICXA_MIN_PHP', '7.4' );
define( 'AICXA_MIN_WP', '6.6' );

require_once AICXA_PLUGIN_DIR . 'includes/class-autoloader.php';
AICXA_Autoloader::register();

register_activation_hook( __FILE__, array( 'AICXA_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'AICXA_Deactivator', 'deactivate' ) );

/**
 * Returns the plugin instance, booting it on first call.
 *
 * @return AICXA_Plugin|null Null when the environment does not meet requirements.
 */
function aicxa() {
	static $instance = null;

	if ( null === $instance && AICXA_Requirements::met() ) {
		$instance = new AICXA_Plugin();
		$instance->boot();
	}

	return $instance;
}

add_action( 'plugins_loaded', 'aicxa', 5 );
add_action( 'admin_notices', array( 'AICXA_Requirements', 'maybe_render_notice' ) );
