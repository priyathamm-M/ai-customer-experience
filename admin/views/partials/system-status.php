<?php
/**
 * System status: environment and database table verification.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb, $wp_version;

$aicxa_report  = AICXA_Database::verify();
$aicxa_healthy = true;
foreach ( $aicxa_report as $aicxa_entry ) {
	$aicxa_healthy = $aicxa_healthy && $aicxa_entry['ok'];
}

$aicxa_env = array(
	__( 'Plugin version', 'ai-customer-experience' )       => AICXA_VERSION,
	__( 'Database schema version', 'ai-customer-experience' ) => (string) get_option( AICXA_Database::OPTION_DB_VERSION, '—' ),
	__( 'WordPress version', 'ai-customer-experience' )    => $wp_version,
	__( 'PHP version', 'ai-customer-experience' )          => PHP_VERSION,
	__( 'Database server', 'ai-customer-experience' )      => $wpdb->db_server_info(),
	__( 'Table prefix', 'ai-customer-experience' )         => $wpdb->prefix,
	__( 'Full-text search indexes', 'ai-customer-experience' ) => 'yes' === get_option( AICXA_Database::OPTION_FULLTEXT ) ? __( 'Available', 'ai-customer-experience' ) : __( 'Not available — keyword search will use slower LIKE queries', 'ai-customer-experience' ),
	__( 'Background processing', 'ai-customer-experience' ) => function_exists( 'as_enqueue_async_action' ) ? __( 'Action Scheduler (provided by another plugin)', 'ai-customer-experience' ) : __( 'WP-Cron with admin-page fallback', 'ai-customer-experience' ),
	__( 'WP-Cron', 'ai-customer-experience' )              => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? __( 'Disabled by DISABLE_WP_CRON (a server cron job must call wp-cron.php)', 'ai-customer-experience' ) : __( 'Enabled', 'ai-customer-experience' ),
	__( 'Multisite', 'ai-customer-experience' )            => is_multisite() ? __( 'Yes — this site has its own tables', 'ai-customer-experience' ) : __( 'No', 'ai-customer-experience' ),
	__( 'External AI services', 'ai-customer-experience' ) => __( 'None. Phase 1 makes no external AI or API requests.', 'ai-customer-experience' ),
);
?>
<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Database tables', 'ai-customer-experience' ); ?></h3>
		<?php if ( $aicxa_healthy ) : ?>
			<span class="aicxa-pill aicxa-pill--indexed"><?php esc_html_e( 'All tables verified', 'ai-customer-experience' ); ?></span>
		<?php else : ?>
			<span class="aicxa-pill aicxa-pill--failed"><?php esc_html_e( 'Problems found', 'ai-customer-experience' ); ?></span>
		<?php endif; ?>
	</header>
	<div class="aicxa-table-wrap">
		<table class="aicxa-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Table', 'ai-customer-experience' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Engine', 'ai-customer-experience' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Collation', 'ai-customer-experience' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Rows', 'ai-customer-experience' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'ai-customer-experience' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $aicxa_report as $aicxa_entry ) : ?>
					<tr>
						<td><code><?php echo esc_html( $aicxa_entry['name'] ); ?></code></td>
						<td>
							<?php if ( $aicxa_entry['ok'] ) : ?>
								<span class="aicxa-pill aicxa-pill--indexed"><?php esc_html_e( 'OK', 'ai-customer-experience' ); ?></span>
							<?php elseif ( ! $aicxa_entry['exists'] ) : ?>
								<span class="aicxa-pill aicxa-pill--failed"><?php esc_html_e( 'Missing', 'ai-customer-experience' ); ?></span>
							<?php else : ?>
								<span class="aicxa-pill aicxa-pill--stale"><?php esc_html_e( 'Incomplete', 'ai-customer-experience' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $aicxa_entry['engine'] ); ?></td>
						<td><?php echo esc_html( $aicxa_entry['collation'] ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $aicxa_entry['rows'] ) ); ?></td>
						<td>
							<?php
							$aicxa_details = array();
							if ( $aicxa_entry['missing_columns'] ) {
								/* translators: %s: column names. */
								$aicxa_details[] = sprintf( __( 'Missing columns: %s', 'ai-customer-experience' ), implode( ', ', $aicxa_entry['missing_columns'] ) );
							}
							if ( $aicxa_entry['missing_indexes'] ) {
								/* translators: %s: index names. */
								$aicxa_details[] = sprintf( __( 'Missing indexes: %s', 'ai-customer-experience' ), implode( ', ', $aicxa_entry['missing_indexes'] ) );
							}
							echo esc_html( $aicxa_details ? implode( ' · ', $aicxa_details ) : '—' );
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aicxa-inline-form">
		<input type="hidden" name="action" value="aicxa_repair_db">
		<?php wp_nonce_field( 'aicxa_repair_db' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Check and repair tables', 'ai-customer-experience' ); ?></button>
		<span class="aicxa-muted"><?php esc_html_e( 'Creates missing tables, columns and indexes. Existing data is not changed.', 'ai-customer-experience' ); ?></span>
	</form>
</section>

<?php
$aicxa_mig        = AICXA_Migration::state();
$aicxa_mig_status = isset( $aicxa_mig['status'] ) ? $aicxa_mig['status'] : '';
$aicxa_legacy     = AICXA_Migration::legacy_tables();
?>
<section class="aicxa-card" data-aicxa-migration="<?php echo esc_attr( $aicxa_mig_status ); ?>">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Data from plugin version 0.2 and earlier', 'ai-customer-experience' ); ?></h3>
		<?php
		$aicxa_mig_labels = array(
			'verified'   => array( 'indexed', __( 'Migrated and verified', 'ai-customer-experience' ) ),
			'cleaned'    => array( 'indexed', __( 'Migrated; legacy data removed', 'ai-customer-experience' ) ),
			'not_needed' => array( 'neutral', __( 'Nothing to migrate', 'ai-customer-experience' ) ),
			'failed'     => array( 'failed', __( 'Migration incomplete', 'ai-customer-experience' ) ),
			'running'    => array( 'processing', __( 'Migrating…', 'ai-customer-experience' ) ),
		);
		if ( isset( $aicxa_mig_labels[ $aicxa_mig_status ] ) ) {
			printf( '<span class="aicxa-pill aicxa-pill--%s">%s</span>', esc_attr( $aicxa_mig_labels[ $aicxa_mig_status ][0] ), esc_html( $aicxa_mig_labels[ $aicxa_mig_status ][1] ) );
		}
		?>
	</header>
	<p class="aicxa-muted"><?php esc_html_e( 'Versions 0.1 and 0.2 stored data under the "aca_" prefix. It is copied to the current "aicxa_" tables, every row is verified, and the old data is left untouched as a rollback copy until you remove it.', 'ai-customer-experience' ); ?></p>
	<?php if ( ! empty( $aicxa_mig['tables'] ) ) : ?>
		<div class="aicxa-table-wrap">
			<table class="aicxa-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Table', 'ai-customer-experience' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Legacy rows', 'ai-customer-experience' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Verified identical', 'ai-customer-experience' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Result', 'ai-customer-experience' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $aicxa_mig['tables'] as $aicxa_key => $aicxa_t ) : ?>
						<tr>
							<td><code><?php echo esc_html( $aicxa_key ); ?></code></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $aicxa_t['legacy'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( isset( $aicxa_t['matched'] ) ? $aicxa_t['matched'] : 0 ) ); ?></td>
							<td><?php echo ! empty( $aicxa_t['verified'] ) ? '<span class="aicxa-pill aicxa-pill--indexed">' . esc_html__( 'OK', 'ai-customer-experience' ) . '</span>' : '<span class="aicxa-pill aicxa-pill--failed">' . esc_html__( 'Mismatch', 'ai-customer-experience' ) . '</span>'; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<?php if ( ! empty( $aicxa_mig['errors'] ) ) : ?>
		<?php foreach ( (array) $aicxa_mig['errors'] as $aicxa_err ) : ?>
			<?php AICXA_Admin::notice( $aicxa_err, 'error' ); ?>
		<?php endforeach; ?>
	<?php endif; ?>
	<div class="aicxa-inline-form">
		<?php if ( 'failed' === $aicxa_mig_status ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aicxa_retry_migration">
				<?php wp_nonce_field( 'aicxa_retry_migration' ); ?>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Retry migration', 'ai-customer-experience' ); ?></button>
			</form>
		<?php endif; ?>
		<?php $aicxa_changed = 'verified' === $aicxa_mig_status ? AICXA_Migration::legacy_changed() : array(); ?>
		<?php if ( $aicxa_changed ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-aicxa-confirm="<?php esc_attr_e( 'Copy changes from the legacy tables? New legacy rows are added. For rows that exist in both, the scanner and visitor fields are updated from the legacy data; manual knowledge-base edits are kept.', 'ai-customer-experience' ); ?>">
				<input type="hidden" name="action" value="aicxa_sync_legacy">
				<?php wp_nonce_field( 'aicxa_sync_legacy' ); ?>
				<button type="submit" class="button button-primary" data-aicxa-sync-legacy><?php esc_html_e( 'Sync from legacy data', 'ai-customer-experience' ); ?></button>
			</form>
			<span class="aicxa-muted">
				<?php
				/* translators: %s: comma-separated table keys. */
				echo esc_html( sprintf( __( 'Changed after the upgrade: %s', 'ai-customer-experience' ), implode( ', ', $aicxa_changed ) ) );
				?>
			</span>
		<?php endif; ?>
		<?php if ( 'verified' === $aicxa_mig_status && $aicxa_legacy ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-aicxa-confirm="<?php esc_attr_e( 'Permanently remove the legacy aca_ tables, options and capabilities? Your current data is not affected, but you can no longer roll back to plugin version 0.2.', 'ai-customer-experience' ); ?>">
				<input type="hidden" name="action" value="aicxa_cleanup_legacy">
				<?php wp_nonce_field( 'aicxa_cleanup_legacy' ); ?>
				<button type="submit" class="button" data-aicxa-cleanup-legacy><?php esc_html_e( 'Remove legacy data', 'ai-customer-experience' ); ?></button>
			</form>
			<span class="aicxa-muted">
				<?php
				/* translators: %s: comma-separated table names. */
				echo esc_html( sprintf( __( 'Legacy tables kept as a rollback copy: %s', 'ai-customer-experience' ), implode( ', ', $aicxa_legacy ) ) );
				?>
			</span>
		<?php endif; ?>
	</div>
</section>

<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Environment', 'ai-customer-experience' ); ?></h3>
	</header>
	<dl class="aicxa-deflist">
		<?php foreach ( $aicxa_env as $aicxa_label => $aicxa_value ) : ?>
			<dt><?php echo esc_html( $aicxa_label ); ?></dt>
			<dd><?php echo esc_html( $aicxa_value ); ?></dd>
		<?php endforeach; ?>
	</dl>
</section>
