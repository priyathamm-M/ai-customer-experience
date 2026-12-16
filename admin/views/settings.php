<?php
/**
 * Settings page with tabs, plus System Status.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_tabs           = AICXA_Settings::sections();
$aicxa_tabs['search'] = __( 'Search index', 'ai-customer-experience' );
$aicxa_tabs['status'] = __( 'System Status', 'ai-customer-experience' );

$aicxa_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( ! isset( $aicxa_tabs[ $aicxa_tab ] ) ) {
	$aicxa_tab = 'general';
}
?>
<nav class="aicxa-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'ai-customer-experience' ); ?>">
	<?php foreach ( $aicxa_tabs as $aicxa_key => $aicxa_label ) : ?>
		<a class="aicxa-tabs__tab<?php echo $aicxa_key === $aicxa_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=' . $aicxa_key ) ); ?>"<?php echo $aicxa_key === $aicxa_tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $aicxa_label ); ?></a>
	<?php endforeach; ?>
</nav>

<?php
if ( 'status' === $aicxa_tab ) {
	include AICXA_PLUGIN_DIR . 'admin/views/partials/system-status.php';
} elseif ( 'search' === $aicxa_tab ) {
	include AICXA_PLUGIN_DIR . 'admin/views/partials/search-status.php';
} else {
	$aicxa_settings_section = $aicxa_tab;
	include AICXA_PLUGIN_DIR . 'admin/views/partials/settings-form.php';
}
