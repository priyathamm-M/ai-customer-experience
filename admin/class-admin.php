<?php
/**
 * Admin controller: menus, page layout, assets and admin actions.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin interface.
 */
final class AICXA_Admin {

	const SLUG = 'aicxa-dashboard';

	/**
	 * Hook suffixes of plugin pages, used to load assets only where needed.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_aicxa_repair_db', array( $this, 'handle_repair_db' ) );
		add_action( 'admin_post_aicxa_retry_migration', array( $this, 'handle_retry_migration' ) );
		add_action( 'admin_post_aicxa_cleanup_legacy', array( $this, 'handle_cleanup_legacy' ) );
		add_action( 'admin_post_aicxa_sync_legacy', array( $this, 'handle_sync_legacy' ) );
		add_action( 'admin_notices', array( $this, 'migration_notice' ) );
		add_action( 'admin_notices', array( $this, 'lead_email_notice' ) );
		add_action( 'admin_post_aicxa_check_updates', array( $this, 'handle_check_updates' ) );
		AICXA_Admin_Search::register();
		AICXA_Admin_Knowledge::register();
		AICXA_Admin_Crm::register();
		AICXA_Export::register();
		add_filter( 'plugin_action_links_' . AICXA_PLUGIN_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		// WooCommerce sends users without "edit_posts" to My Account; staff with plugin capabilities need the admin.
		add_filter( 'woocommerce_prevent_admin_access', array( $this, 'allow_staff_admin_access' ) );
	}

	/**
	 * Lets users with a plugin capability (for example a "chat agent" role) open
	 * wp-admin on WooCommerce sites.
	 *
	 * @param bool $prevent Whether WooCommerce blocks admin access.
	 * @return bool
	 */
	public function allow_staff_admin_access( $prevent ) {
		foreach ( AICXA_Capabilities::all() as $cap ) {
			if ( current_user_can( $cap ) ) {
				return false;
			}
		}
		return $prevent;
	}

	/**
	 * Plugin sections in navigation order.
	 *
	 * Each section: slug, title, capability, icon and view.
	 *
	 * @return array<string,array>
	 */
	public static function sections() {
		return array(
			'dashboard'     => array(
				'slug'  => 'aicxa-dashboard',
				'title' => __( 'Overview', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::VIEW,
				'icon'  => 'dashboard',
				'view'  => 'dashboard',
			),
			'visitors'      => array(
				'slug'  => 'aicxa-visitors',
				'title' => __( 'Visitors & Leads', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::VIEW,
				'icon'  => 'users',
				'view'  => 'visitors',
			),
			'conversations' => array(
				'slug'  => 'aicxa-conversations',
				'title' => __( 'Conversations', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::VIEW,
				'icon'  => 'chat',
				'view'  => 'conversations',
			),
			'knowledge'     => array(
				'slug'  => 'aicxa-knowledge',
				'title' => __( 'Knowledge Base', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::MANAGE,
				'icon'  => 'book',
				'view'  => 'knowledge',
			),
			'scanner'       => array(
				'slug'  => 'aicxa-scanner',
				'title' => __( 'Content Scanner', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::MANAGE,
				'icon'  => 'scan',
				'view'  => 'scanner',
			),
			'chat'          => array(
				'slug'    => 'aicxa-chat-widget',
				'title'   => __( 'Chat Widget', 'ai-customer-experience' ),
				'cap'     => AICXA_Capabilities::MANAGE,
				'icon'    => 'widget',
				'view'    => 'settings-section',
				'section' => 'chat',
			),
			'voice'         => array(
				'slug'    => 'aicxa-voice',
				'title'   => __( 'Voice Interface', 'ai-customer-experience' ),
				'cap'     => AICXA_Capabilities::MANAGE,
				'icon'    => 'mic',
				'view'    => 'settings-section',
				'section' => 'voice',
			),
			'analytics'     => array(
				'slug'  => 'aicxa-analytics',
				'title' => __( 'Analytics', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::VIEW,
				'icon'  => 'chart',
				'view'  => 'analytics',
			),
			'export'        => array(
				'slug'  => 'aicxa-export',
				'title' => __( 'Export Data', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::EXPORT,
				'icon'  => 'download',
				'view'  => 'export',
			),
			'settings'      => array(
				'slug'  => 'aicxa-settings',
				'title' => __( 'Settings', 'ai-customer-experience' ),
				'cap'   => AICXA_Capabilities::MANAGE,
				'icon'  => 'settings',
				'view'  => 'settings',
			),
		);
	}

	/**
	 * Registers the admin menu and one submenu per section.
	 *
	 * @return void
	 */
	public function register_menu() {
		$sections = self::sections();

		$this->hooks[] = add_menu_page(
			__( 'AI Customer Experience', 'ai-customer-experience' ),
			__( 'Customer Experience', 'ai-customer-experience' ),
			AICXA_Capabilities::VIEW,
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-format-chat',
			58
		);

		foreach ( $sections as $section ) {
			$this->hooks[] = add_submenu_page(
				self::SLUG,
				$section['title'],
				$section['title'],
				$section['cap'],
				$section['slug'],
				array( $this, 'render_page' )
			);
		}
	}

	/**
	 * Section matching the current request.
	 *
	 * @return array|null
	 */
	public static function current_section() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( self::sections() as $key => $section ) {
			if ( $section['slug'] === $page ) {
				$section['key'] = $key;
				return $section;
			}
		}
		return null;
	}

	/**
	 * Whether the current admin screen belongs to the plugin.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return bool
	 */
	private function is_plugin_screen( $hook_suffix ) {
		return in_array( $hook_suffix, $this->hooks, true );
	}

	/**
	 * Enqueues admin assets on plugin screens only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( ! $this->is_plugin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style( 'aicxa-admin', AICXA_PLUGIN_URL . 'admin/css/admin.css', array(), AICXA_VERSION );
		wp_enqueue_script( 'aicxa-admin', AICXA_PLUGIN_URL . 'admin/js/admin.js', array(), AICXA_VERSION, true );

		$section = self::current_section();
		if ( $section && in_array( $section['view'], array( 'settings', 'settings-section' ), true ) ) {
			wp_enqueue_media();
		}
		if ( $section && 'scanner' === $section['view'] ) {
			wp_enqueue_script( 'aicxa-scanner', AICXA_PLUGIN_URL . 'admin/js/scanner.js', array( 'aicxa-admin' ), AICXA_VERSION, true );
			wp_localize_script(
				'aicxa-scanner',
				'aicxaScanner',
				array(
					'root'   => esc_url_raw( rest_url( AICXA_Rest_Admin::NS . '/scanner/' ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'status' => AICXA_Content_Scanner::status(),
					'i18n'   => array(
						'idle'           => __( 'Idle', 'ai-customer-experience' ),
						'running'        => __( 'Scanning…', 'ai-customer-experience' ),
						'completed'      => __( 'Completed', 'ai-customer-experience' ),
						'stopped'        => __( 'Stopped', 'ai-customer-experience' ),
						'discover'       => __( 'Discovering content', 'ai-customer-experience' ),
						'cleanup'        => __( 'Removing content that is no longer published', 'ai-customer-experience' ),
						'index'          => __( 'Extracting and indexing content', 'ai-customer-experience' ),
						'background'     => __( 'Processing content updates in the background', 'ai-customer-experience' ),
						'confirmReindex' => __( 'Reindex the whole website? Every page is extracted again. Exclusions are kept.', 'ai-customer-experience' ),
						'confirmExclude' => __( 'Exclude the selected items? Their extracted text is removed and they will be skipped by future scans until you include them again.', 'ai-customer-experience' ),
						'confirmStop'    => __( 'Stop the scan? Items already indexed are kept; the rest return to their previous status.', 'ai-customer-experience' ),
						'selectItems'    => __( 'Select at least one item first.', 'ai-customer-experience' ),
						'error'          => __( 'Something went wrong. Please try again.', 'ai-customer-experience' ),
						/* translators: %d: number of items. */
						'queuedCount'    => __( '%d item(s) updated.', 'ai-customer-experience' ),
						'noChunks'       => __( 'No chunks stored.', 'ai-customer-experience' ),
						'noContent'      => __( 'No extracted text.', 'ai-customer-experience' ),
						'loading'        => __( 'Loading…', 'ai-customer-experience' ),
					),
				)
			);
		}

		wp_localize_script(
			'aicxa-admin',
			'aicxaAdmin',
			array(
				'i18n' => array(
					'confirm'     => __( 'Are you sure?', 'ai-customer-experience' ),
					'selectItems' => __( 'Select at least one item.', 'ai-customer-experience' ),
					'chooseImage' => __( 'Choose avatar', 'ai-customer-experience' ),
					'useImage'    => __( 'Use this image', 'ai-customer-experience' ),
					'kb'          => array(
						'chooseAction'   => __( 'Choose an action.', 'ai-customer-experience' ),
						'selectRecords'  => __( 'Select at least one record.', 'ai-customer-experience' ),
						'confirmDelete'  => __( 'Delete the selected knowledge-base records, including any manual edits? WordPress content is not changed. Published content is added back by the next scan; use Exclude to keep it out.', 'ai-customer-experience' ),
						'confirmExclude' => __( 'Exclude the selected records? Their data and manual edits are kept and they can be restored at any time.', 'ai-customer-experience' ),
						'confirmAll'     => __( 'This applies to every record matching the current filters, not only this page.', 'ai-customer-experience' ),
					),
				),
			)
		);
	}

	/**
	 * Adds a body class on plugin screens for styling.
	 *
	 * @param string $classes Space-separated classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( self::current_section() ) {
			$classes .= ' aicxa-screen';
		}
		return $classes;
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=aicxa-settings' ) ),
				esc_html__( 'Settings', 'ai-customer-experience' )
			)
		);
		return $links;
	}

	/**
	 * Renders any plugin page inside the common layout.
	 *
	 * @return void
	 */
	public function render_page() {
		$section = self::current_section();
		if ( ! $section ) {
			$section        = self::sections()['dashboard'];
			$section['key'] = 'dashboard';
		}

		if ( ! current_user_can( $section['cap'] ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-customer-experience' ), 403 );
		}

		$view = AICXA_PLUGIN_DIR . 'admin/views/' . $section['view'] . '.php';

		include AICXA_PLUGIN_DIR . 'admin/views/partials/layout-start.php';
		if ( is_readable( $view ) ) {
			include $view;
		}
		include AICXA_PLUGIN_DIR . 'admin/views/partials/layout-end.php';
	}

	/**
	 * Re-runs table installation from the System Status tab.
	 *
	 * @return void
	 */
	public function handle_repair_db() {
		if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_repair_db' );

		AICXA_Database::install();
		$ok = AICXA_Database::is_healthy();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'aicxa-settings',
					'tab'          => 'status',
					'aicxa_notice' => $ok ? 'db_repaired' : 'db_repair_failed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Re-runs the legacy migration (non-destructive, idempotent).
	 *
	 * @return void
	 */
	public function handle_retry_migration() {
		if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_retry_migration' );
		delete_option( AICXA_Migration::STATE_OPTION );
		AICXA_Migration::maybe_run();
		wp_safe_redirect( admin_url( 'admin.php?page=aicxa-settings&tab=status&aicxa_notice=migration_retried' ) );
		exit;
	}

	/**
	 * Removes legacy "aca_" data after a verified migration.
	 *
	 * @return void
	 */
	public function handle_cleanup_legacy() {
		if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_cleanup_legacy' );
		$result = AICXA_Migration::cleanup();
		wp_safe_redirect( admin_url( 'admin.php?page=aicxa-settings&tab=status&aicxa_notice=' . ( is_wp_error( $result ) ? 'legacy_cleanup_failed' : 'legacy_cleaned' ) ) );
		exit;
	}

	/**
	 * Copies changes made in legacy tables after the migration (rollback period).
	 *
	 * @return void
	 */
	public function handle_sync_legacy() {
		if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_sync_legacy' );
		$result = AICXA_Migration::sync_from_legacy();
		wp_safe_redirect( admin_url( 'admin.php?page=aicxa-settings&tab=status&aicxa_notice=' . ( is_wp_error( $result ) ? 'legacy_sync_failed' : 'legacy_synced' ) ) );
		exit;
	}

	/**
	 * Runs a GitHub update check now (System Status).
	 *
	 * @return void
	 */
	public function handle_check_updates() {
		if ( ! current_user_can( 'update_plugins' ) || ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( 'aicxa_check_updates' );
		$result = AICXA_Updater::check_now();
		wp_safe_redirect( admin_url( 'admin.php?page=aicxa-settings&tab=status&aicxa_notice=' . ( $result['checked'] ? 'updates_checked' : 'updates_not_configured' ) ) );
		exit;
	}

	/**
	 * Warns administrators on plugin screens when the legacy migration failed.
	 *
	 * @return void
	 */
	public function migration_notice() {
		if ( ! self::current_section() || ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			return;
		}
		$state   = AICXA_Migration::state();
		$section = self::current_section();
		if ( in_array( $section['key'], array( 'dashboard', 'settings' ), true ) && AICXA_Migration::legacy_changed() ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Data in the legacy tables changed after the upgrade (plugin version 0.2 was used again). Those changes are not in the current data yet.', 'ai-customer-experience' ),
				esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=status' ) ),
				esc_html__( 'Review and sync', 'ai-customer-experience' )
			);
		}
		if ( isset( $state['status'] ) && 'failed' === $state['status'] ) {
			printf(
				'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Data from the previous plugin version could not be fully migrated. Your previous data is untouched.', 'ai-customer-experience' ),
				esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=status' ) ),
				esc_html__( 'View details', 'ai-customer-experience' )
			);
		}
	}

	/**
	 * Warns on the plugin dashboard and Chat settings when new-lead emails are on
	 * but cannot be delivered: no valid recipient, or the last email failed.
	 *
	 * @return void
	 */
	public function lead_email_notice() {
		$section = self::current_section();
		if ( ! $section || ! in_array( $section['key'], array( 'dashboard', 'settings', 'visitors' ), true ) || ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			return;
		}
		if ( empty( AICXA_Settings::get( 'lead_notification' ) ) ) {
			return;
		}
		$settings_url = admin_url( 'admin.php?page=aicxa-settings&tab=chat' );
		if ( '' === AICXA_Chat_Api::lead_recipient() ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'New-lead emails are on, but there is no valid address to send them to (the notification address and the site administration email are both empty or invalid). Leads are still saved under Visitors & Leads.', 'ai-customer-experience' ),
				esc_url( $settings_url ),
				esc_html__( 'Set the notification address', 'ai-customer-experience' )
			);
			return;
		}
		$last = get_option( AICXA_Chat_Api::LAST_LEAD_EMAIL );
		if ( is_array( $last ) && isset( $last['status'] ) && 'failed' === $last['status'] ) {
			printf(
				'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: %s: date and time. */
						__( 'The last new-lead email (%s) could not be sent: WordPress reported an email error. Check the site\'s email setup, for example with an SMTP plugin. The lead itself was saved under Visitors & Leads.', 'ai-customer-experience' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] )
					)
				),
				esc_url( admin_url( 'admin.php?page=aicxa-visitors' ) ),
				esc_html__( 'View leads', 'ai-customer-experience' )
			);
		}
	}

	/**
	 * Renders a notice requested via the aicxa_notice query arg.
	 *
	 * Only known notice keys are rendered, so the message text never comes from the URL.
	 *
	 * @return void
	 */
	public static function render_query_notice() {
		$key = isset( $_GET['aicxa_notice'] ) ? sanitize_key( wp_unslash( $_GET['aicxa_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$notices = array(
			'db_repaired'      => array( 'success', __( 'Database tables were checked and are up to date.', 'ai-customer-experience' ) ),
			'db_repair_failed' => array( 'error', __( 'Some database tables could not be created or updated. Check that the database user can create and alter tables.', 'ai-customer-experience' ) ),
		);
		$count   = isset( $_GET['aicxa_count'] ) ? absint( $_GET['aicxa_count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notices = array_merge(
			$notices,
			AICXA_Admin_Knowledge::notices( $count ),
			AICXA_Admin_Crm::notices( $count ),
			AICXA_Admin_Search::notices( $count ),
			array(
				'migration_retried'      => array( 'success', __( 'Migration check finished. See the result below.', 'ai-customer-experience' ) ),
				'legacy_cleaned'         => array( 'success', __( 'Legacy data from plugin version 0.2 and earlier was removed.', 'ai-customer-experience' ) ),
				'legacy_cleanup_failed'  => array( 'error', __( 'Legacy data was not removed because the migration could not be verified.', 'ai-customer-experience' ) ),
				'legacy_synced'          => array( 'success', __( 'Changes from the legacy data were copied.', 'ai-customer-experience' ) ),
				'legacy_sync_failed'     => array( 'error', __( 'Legacy changes could not be copied.', 'ai-customer-experience' ) ),
				'updates_checked'        => array( 'success', __( 'Update check finished. See the result below.', 'ai-customer-experience' ) ),
				'updates_not_configured' => array( 'warning', __( 'Update checks are not configured: no GitHub repository is set.', 'ai-customer-experience' ) ),
			)
		);

		if ( isset( $notices[ $key ] ) ) {
			self::notice( $notices[ $key ][1], $notices[ $key ][0] );
		}
	}

	/**
	 * Prints an inline notice in plugin style.
	 *
	 * @param string $message Message (plain text).
	 * @param string $type    success|error|warning|info.
	 * @return void
	 */
	public static function notice( $message, $type = 'info' ) {
		printf(
			'<div class="aicxa-notice aicxa-notice--%1$s" role="%2$s"><p>%3$s</p></div>',
			esc_attr( $type ),
			'error' === $type ? 'alert' : 'status',
			esc_html( $message )
		);
	}

	/**
	 * Returns an inline SVG icon. Icons are static markup defined here.
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
			'users'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'chat'      => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'book'      => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'scan'      => '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/>',
			'widget'    => '<rect x="3" y="3" width="18" height="14" rx="2"/><circle cx="18" cy="20" r="2"/><line x1="7" y1="8" x2="14" y2="8"/><line x1="7" y1="12" x2="11" y2="12"/>',
			'mic'       => '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M19 10v1a7 7 0 0 1-14 0v-1"/><line x1="12" y1="18" x2="12" y2="22"/>',
			'chart'     => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
			'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
			'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
			'check'     => '<polyline points="20 6 9 17 4 12"/>',
			'alert'     => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
			'clock'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="aicxa-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed SVG markup for wp_kses when echoing icons.
	 *
	 * @return array
	 */
	public static function svg_kses() {
		$common = array(
			'x'      => true,
			'y'      => true,
			'x1'     => true,
			'x2'     => true,
			'y1'     => true,
			'y2'     => true,
			'cx'     => true,
			'cy'     => true,
			'r'      => true,
			'rx'     => true,
			'width'  => true,
			'height' => true,
			'd'      => true,
			'points' => true,
		);
		return array(
			'svg'      => array(
				'class'           => true,
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'     => $common,
			'rect'     => $common,
			'circle'   => $common,
			'line'     => $common,
			'polyline' => $common,
		);
	}

	/**
	 * Formats a UTC MySQL datetime in the site's timezone and format.
	 *
	 * @param string $utc_datetime 'Y-m-d H:i:s' in UTC.
	 * @return string
	 */
	public static function format_datetime( $utc_datetime ) {
		if ( empty( $utc_datetime ) ) {
			return '';
		}
		$timestamp = strtotime( $utc_datetime . ' UTC' );
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
