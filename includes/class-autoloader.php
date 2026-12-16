<?php
/**
 * Class autoloader.
 *
 * Maps AICXA_* class names to WordPress-style file names, e.g.
 * AICXA_Content_Scanner => includes/class-content-scanner.php
 * AICXA_Response_Provider_Interface => includes/.../interface-response-provider.php
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autoloader for plugin classes.
 */
final class AICXA_Autoloader {

	/**
	 * Directories searched, relative to the plugin root.
	 *
	 * @var string[]
	 */
	private static $dirs = array(
		'includes/',
		'includes/models/',
		'includes/scanner/',
		'includes/scanner/extractors/',
		'includes/chat/',
		'includes/search/',
		'includes/rest/',
		'admin/',
	);

	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Loads a class file if it belongs to this plugin.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		if ( 0 !== strpos( $class_name, 'AICXA_' ) ) {
			return;
		}

		$name = strtolower( str_replace( '_', '-', substr( $class_name, 6 ) ) );
		$file = 'class-' . $name . '.php';

		if ( '-interface' === substr( $name, -10 ) ) {
			$file = 'interface-' . substr( $name, 0, -10 ) . '.php';
		}

		$root = dirname( __DIR__ ) . '/';
		foreach ( self::$dirs as $dir ) {
			$path = $root . $dir . $file;
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
