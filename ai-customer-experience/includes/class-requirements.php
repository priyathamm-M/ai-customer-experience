<?php
/**
 * Environment requirement checks.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks PHP and WordPress versions before the plugin boots.
 */
final class AICXA_Requirements {

	/**
	 * Whether the current environment can run the plugin.
	 *
	 * @return bool
	 */
	public static function met() {
		return empty( self::errors() );
	}

	/**
	 * Lists unmet requirements.
	 *
	 * @return string[]
	 */
	public static function errors() {
		global $wp_version;

		$errors = array();

		if ( version_compare( PHP_VERSION, AICXA_MIN_PHP, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'AI Customer Experience Assistant requires PHP %1$s or newer. This site runs PHP %2$s.', 'ai-customer-experience' ),
				AICXA_MIN_PHP,
				PHP_VERSION
			);
		}

		if ( isset( $wp_version ) && version_compare( $wp_version, AICXA_MIN_WP, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'AI Customer Experience Assistant requires WordPress %1$s or newer. This site runs WordPress %2$s.', 'ai-customer-experience' ),
				AICXA_MIN_WP,
				$wp_version
			);
		}

		return $errors;
	}

	/**
	 * Shows unmet requirements to administrators.
	 *
	 * @return void
	 */
	public static function maybe_render_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		foreach ( self::errors() as $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}
	}
}
