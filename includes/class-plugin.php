<?php
/**
 * Main plugin class: wires modules to WordPress hooks.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin container.
 */
final class AICXA_Plugin {

	/**
	 * Admin controller (admin requests only).
	 *
	 * @var AICXA_Admin|null
	 */
	public $admin = null;

	/**
	 * Registers hooks. Called once on plugins_loaded.
	 *
	 * @return void
	 */
	public function boot() {
		AICXA_Database::maybe_upgrade();
		// Moves data from the legacy "aca_" prefix (plugin 0.1/0.2) once; no-op afterwards.
		AICXA_Migration::maybe_run();

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( 'AICXA_Settings', 'run_pending_upgrade' ), 20 );
		add_action( 'init', array( 'AICXA_Settings', 'upgrade_texts' ), 21 );
		add_filter( 'user_has_cap', array( 'AICXA_Capabilities', 'grant_to_option_managers' ) );
		add_filter( 'wpmu_drop_tables', array( 'AICXA_Database', 'filter_drop_tables' ) );
		add_action( 'admin_init', array( 'AICXA_Settings', 'register' ) );

		// Content scanner: background batches, change detection, admin REST API.
		AICXA_Content_Scanner::register();
		AICXA_Change_Detector::register();
		AICXA_Rest_Admin::register();
		AICXA_Search_Index::register();

		// Visitors, conversations and the public chat widget.
		AICXA_Chat_Api::register();
		AICXA_Frontend::register();
		AICXA_Maintenance::register();
		AICXA_Privacy::register();

		// Updates from GitHub releases (inactive until a repository is configured).
		AICXA_Updater::register();

		if ( is_admin() ) {
			$this->admin = new AICXA_Admin();
			$this->admin->register();
		}

		/**
		 * Fires after the plugin has registered its hooks.
		 * Extensions (including Phase 2 modules) should attach here.
		 *
		 * @param AICXA_Plugin $plugin Plugin instance.
		 */
		do_action( 'aicxa_loaded', $this );
	}

	/**
	 * Loads translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'ai-customer-experience', false, dirname( AICXA_PLUGIN_BASENAME ) . '/languages' );
	}
}
