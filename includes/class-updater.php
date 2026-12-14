<?php
/**
 * Update delivery from GitHub releases (Plugin Update Checker v6).
 *
 * How it works:
 * - The repository is AICXA_UPDATE_REPOSITORY (main plugin file or wp-config.php),
 *   optionally changed with the "aicxa_update_repository" filter.
 * - Only stable (non-draft, non-pre-release) GitHub releases are considered.
 * - Only the release asset named exactly "ai-customer-experience.zip" is installed.
 *   GitHub's automatically generated source ZIP is never used: a release without
 *   that asset is treated as "no update".
 * - Updates appear on Dashboard → Updates and the Plugins screen like any other
 *   plugin update. Whether they install automatically is decided by each site's
 *   own "Enable auto-updates" setting; the plugin never forces it.
 *
 * The update check is a read-only request to the GitHub API. It sends no visitor,
 * chat or settings data, and uses a generic user agent instead of WordPress'
 * default one (which contains the site address).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GitHub update checker wrapper.
 */
final class AICXA_Updater {

	const SLUG       = 'ai-customer-experience';
	const ASSET_NAME = 'ai-customer-experience.zip';
	const LAST_ERROR = 'aicxa_update_last_error';

	/**
	 * Plugin Update Checker instance (null when not configured).
	 *
	 * @var object|null
	 */
	private static $checker = null;

	/**
	 * Configured repository URL (filtered, trimmed).
	 *
	 * @return string
	 */
	public static function repository() {
		$repo = defined( 'AICXA_UPDATE_REPOSITORY' ) ? (string) AICXA_UPDATE_REPOSITORY : '';

		/**
		 * Filters the GitHub repository URL used for plugin updates.
		 *
		 * @param string $repo Repository URL, e.g. https://github.com/owner/ai-customer-experience/.
		 */
		return trim( (string) apply_filters( 'aicxa_update_repository', $repo ) );
	}

	/**
	 * Whether the repository is a real GitHub repository URL (not the placeholder).
	 *
	 * @param string|null $repo Repository URL; defaults to the configured one.
	 * @return bool
	 */
	public static function is_configured( $repo = null ) {
		$repo = null === $repo ? self::repository() : $repo;
		if ( '' === $repo || false !== stripos( $repo, 'YOUR-GITHUB-USERNAME' ) ) {
			return false;
		}
		return (bool) preg_match( '#^https://github\.com/[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]+/?$#', $repo );
	}

	/**
	 * Starts the update checker when a repository is configured.
	 *
	 * @return void
	 */
	public static function register() {
		if ( null !== self::$checker || ! self::is_configured() ) {
			return;
		}

		$library = AICXA_PLUGIN_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
		if ( ! is_readable( $library ) ) {
			return;
		}
		require_once $library;

		if ( ! class_exists( '\YahnisElsts\PluginUpdateChecker\v6\PucFactory' ) ) {
			return;
		}

		self::$checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
			trailingslashit( self::repository() ),
			AICXA_PLUGIN_FILE,
			self::SLUG
		);

		// Only the packaged release asset; never fall back to GitHub's source ZIP.
		self::$checker->getVcsApi()->enableReleaseAssets(
			'/^' . preg_quote( self::ASSET_NAME, '/' ) . '$/i',
			\YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::REQUIRE_RELEASE_ASSETS
		);

		/*
		 * Optional token for a private repository, defined in wp-config.php only.
		 * It is never stored in the plugin files or the database. See the
		 * documentation for the safer proxy approach.
		 */
		if ( defined( 'AICXA_GITHUB_TOKEN' ) && is_string( AICXA_GITHUB_TOKEN ) && '' !== AICXA_GITHUB_TOKEN ) {
			self::$checker->setAuthentication( AICXA_GITHUB_TOKEN );
		}

		/*
		 * Only published, stable GitHub releases count. Plugin Update Checker would otherwise
		 * fall back to the highest git tag and then to the default branch, both of which
		 * install GitHub's source ZIP and would ship unreleased code.
		 */
		self::$checker->addFilter( 'vcs_update_detection_strategies', array( __CLASS__, 'releases_only' ), 999 );

		// Do not reveal the site address to GitHub (WordPress' default user agent contains it).
		add_filter( 'http_request_args', array( __CLASS__, 'anonymize_request' ), 10, 2 );

		// Keep the last API error so System Status can explain a failed check.
		add_action( 'puc_api_error', array( __CLASS__, 'record_error' ), 10, 4 );
		self::$checker->addFilter( 'request_info_result', array( __CLASS__, 'clear_error' ) );
	}

	/**
	 * Keeps only the "latest release" update detection strategy.
	 *
	 * @param array $strategies Strategy key => callable.
	 * @return array
	 */
	public static function releases_only( $strategies ) {
		$key = \YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::STRATEGY_LATEST_RELEASE;
		return isset( $strategies[ $key ] ) ? array( $key => $strategies[ $key ] ) : array();
	}

	/**
	 * Uses a generic user agent for requests to the update repository
	 * (API calls and the package download).
	 *
	 * @param array  $args HTTP request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public static function anonymize_request( $args, $url ) {
		$path = wp_parse_url( untrailingslashit( self::repository() ), PHP_URL_PATH );
		if ( ! $path || ! is_string( $url ) ) {
			return $args;
		}
		$path = strtolower( trim( $path, '/' ) );
		$url  = strtolower( $url );
		if ( 0 === strpos( $url, 'https://api.github.com/repos/' . $path . '/' ) || 0 === strpos( $url, 'https://github.com/' . $path . '/' ) ) {
			$args['user-agent'] = 'WordPress; ai-customer-experience/' . AICXA_VERSION;
		}
		return $args;
	}

	/**
	 * The update checker instance, or null.
	 *
	 * @return object|null
	 */
	public static function checker() {
		return self::$checker;
	}

	/**
	 * Records a GitHub API error (message only, no request data).
	 *
	 * @param WP_Error $error    Error.
	 * @param mixed    $response HTTP response.
	 * @param string   $url      Request URL.
	 * @param string   $slug     Plugin slug.
	 * @return void
	 */
	public static function record_error( $error, $response = null, $url = '', $slug = '' ) {
		if ( self::SLUG !== $slug || ! is_wp_error( $error ) ) {
			return;
		}
		update_option(
			self::LAST_ERROR,
			array(
				'message' => sanitize_text_field( $error->get_error_message() ),
				'time'    => time(),
			),
			false
		);
	}

	/**
	 * Clears the stored error after a successful check.
	 *
	 * @param mixed $info Update information.
	 * @return mixed
	 */
	public static function clear_error( $info ) {
		if ( $info ) {
			delete_option( self::LAST_ERROR );
		}
		return $info;
	}

	/**
	 * Runs an update check now (System Status button).
	 *
	 * @return array{checked:bool,version:string,error:string}
	 */
	public static function check_now() {
		if ( ! self::$checker ) {
			return array(
				'checked' => false,
				'version' => '',
				'error'   => '',
			);
		}
		self::$checker->checkForUpdates();
		$update = self::$checker->getUpdate();
		$error  = get_option( self::LAST_ERROR );
		return array(
			'checked' => true,
			'version' => $update ? (string) $update->version : '',
			'error'   => is_array( $error ) && ! empty( $error['message'] ) ? $error['message'] : '',
		);
	}

	/**
	 * Status information for the System Status screen.
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$out = array(
			'repository'  => self::repository(),
			'configured'  => self::is_configured(),
			'active'      => null !== self::$checker,
			'installed'   => AICXA_VERSION,
			'available'   => '',
			'last_check'  => 0,
			'auto_update' => self::auto_update_enabled(),
			'error'       => '',
			'private'     => defined( 'AICXA_GITHUB_TOKEN' ) && '' !== AICXA_GITHUB_TOKEN,
		);
		if ( self::$checker ) {
			$state = self::$checker->getUpdateState();
			if ( $state ) {
				$out['last_check'] = (int) $state->getLastCheck();
				$update            = $state->getUpdate();
				if ( $update && version_compare( $update->version, AICXA_VERSION, '>' ) ) {
					$out['available'] = (string) $update->version;
				}
			}
			$error = get_option( self::LAST_ERROR );
			if ( is_array( $error ) && ! empty( $error['message'] ) ) {
				$out['error'] = $error['message'];
			}
		}
		return $out;
	}

	/**
	 * Whether the site administrator enabled WordPress auto-updates for this plugin.
	 *
	 * @return bool
	 */
	public static function auto_update_enabled() {
		$enabled = (array) get_site_option( 'auto_update_plugins', array() );
		return in_array( AICXA_PLUGIN_BASENAME, $enabled, true );
	}
}
