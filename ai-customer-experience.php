<?php
/**
 * Plugin Name:       AI Customer Experience Assistant
 * Description:       Website chat widget with local automated replies, visitor and lead management, conversation history, website content indexing and knowledge base, analytics and CSV export. All data stays on this website; no external AI services are used.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Omaha SEO Company
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-customer-experience
 * Domain Path:       /languages
 * Update URI:        false
 *
 * Updates are delivered from the GitHub repository configured below
 * (AICXA_UPDATE_REPOSITORY), not from WordPress.org. "Update URI: false"
 * stops WordPress.org from offering an unrelated plugin with the same slug.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AICXA_VERSION', '1.0.0' );
define( 'AICXA_DB_VERSION', '1.3.0' );
define( 'AICXA_PLUGIN_FILE', __FILE__ );
define( 'AICXA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AICXA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AICXA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'AICXA_MIN_PHP', '7.4' );
define( 'AICXA_MIN_WP', '6.6' );

/*
 * GitHub repository that publishes releases of this plugin.
 * Replace the placeholder with the real repository before building a release,
 * or define AICXA_UPDATE_REPOSITORY in wp-config.php to override it on one site.
 * While the placeholder is in place, update checks are switched off.
 */
if ( ! defined( 'AICXA_UPDATE_REPOSITORY' ) ) {
	define( 'AICXA_UPDATE_REPOSITORY', 'https://github.com/YOUR-GITHUB-USERNAME/ai-customer-experience/' );
}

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
