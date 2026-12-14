<?php
/**
 * Plugin activation.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs on activation.
 */
final class AICXA_Activator {

	/**
	 * Activation entry point.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			wp_die(
				esc_html__( 'AI Customer Experience Assistant must be activated on each site individually. Network-wide activation is not supported. Activate it from the Plugins screen of each site that needs it.', 'ai-customer-experience' ),
				esc_html__( 'Plugin activation error', 'ai-customer-experience' ),
				array( 'back_link' => true )
			);
		}

		$errors = AICXA_Requirements::errors();
		if ( ! empty( $errors ) ) {
			wp_die(
				esc_html( implode( ' ', $errors ) ),
				esc_html__( 'Plugin activation error', 'ai-customer-experience' ),
				array( 'back_link' => true )
			);
		}

		AICXA_Database::install();
		// Before defaults: migrated settings must win over default settings.
		AICXA_Migration::maybe_run();
		AICXA_Capabilities::add();
		AICXA_Settings::install_defaults();

		if ( false === get_option( 'aicxa_installed_at', false ) ) {
			add_option( 'aicxa_installed_at', current_time( 'mysql', true ), '', false );
		}
		update_option( 'aicxa_version', AICXA_VERSION, true );

		/**
		 * Fires after the plugin has been activated and its tables installed.
		 */
		do_action( 'aicxa_activated' );
	}
}
