<?php
/**
 * Content Scanner screen.
 *
 * Server-rendered; admin/js/scanner.js adds live progress, controls and item actions.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
$aicxa_status   = AICXA_Content_Scanner::status();
$aicxa_counts   = $aicxa_status['counts'];
$aicxa_types    = AICXA_Settings::indexable_post_types();
$aicxa_enabled  = AICXA_Eligibility::enabled_post_types();
$aicxa_labels   = AICXA_Analytics::indexing_status_labels();
$aicxa_search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$aicxa_f_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
// "content_type", not "post_type": WordPress's admin.php reserves post_type for post-type menus.
$aicxa_f_type = isset( $_GET['content_type'] ) ? sanitize_key( wp_unslash( $_GET['content_type'] ) ) : '';
$aicxa_paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable

if ( ! in_array( $aicxa_f_status, array_merge( array( '', 'queued' ), AICXA_Knowledge_Base::STATUSES ), true ) ) {
	$aicxa_f_status = '';
}

$aicxa_per_page         = 20;
$aicxa_result           = AICXA_Knowledge_Base::query(
	array(
		'search'    => $aicxa_search,
		'status'    => $aicxa_f_status,
		'post_type' => $aicxa_f_type,
		'page'      => $aicxa_paged,
		'per_page'  => $aicxa_per_page,
	)
);
$aicxa_pages            = max( 1, (int) ceil( $aicxa_result['total'] / $aicxa_per_page ) );
$aicxa_role_labels      = array(
	'page'    => __( 'Page', 'ai-customer-experience' ),
	'post'    => __( 'Post', 'ai-customer-experience' ),
	'product' => __( 'Product', 'ai-customer-experience' ),
	'faq'     => __( 'FAQ', 'ai-customer-experience' ),
	'service' => __( 'Service', 'ai-customer-experience' ),
	'other'   => __( 'Other', 'ai-customer-experience' ),
);
$aicxa_extractor_labels = array(
	'blocks'      => __( 'Block / Classic editor', 'ai-customer-experience' ),
	'elementor'   => __( 'Elementor', 'ai-customer-experience' ),
	'woocommerce' => __( 'WooCommerce', 'ai-customer-experience' ),
);
$aicxa_base_url         = admin_url( 'admin.php?page=aicxa-scanner' );
?>

<div id="aicxa-scanner" class="aicxa-scanner" data-running="<?php echo $aicxa_status['running'] ? '1' : '0'; ?>">

	<?php if ( $aicxa_status['settings_changed'] ) : ?>
		<div class="aicxa-notice aicxa-notice--warning" role="status" data-aicxa-settings-notice>
			<p><?php esc_html_e( 'Scanner settings changed since the last scan. Run "Reindex website" to apply them to content that is already indexed.', 'ai-customer-experience' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( empty( $aicxa_enabled ) ) : ?>
		<div class="aicxa-notice aicxa-notice--warning" role="status">
			<p>
				<?php esc_html_e( 'No content types are selected for indexing.', 'ai-customer-experience' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=scanner' ) ); ?>"><?php esc_html_e( 'Choose content types', 'ai-customer-experience' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<div class="aicxa-live" aria-live="polite" data-aicxa-live></div>

	<section class="aicxa-card aicxa-scanner__control">
		<header class="aicxa-card__head">
			<div>
				<h3><?php esc_html_e( 'Website scan', 'ai-customer-experience' ); ?></h3>
				<p class="aicxa-muted aicxa-scanner__phase" data-aicxa-phase>&nbsp;</p>
			</div>
			<span class="aicxa-pill aicxa-pill--neutral" data-aicxa-state><?php echo esc_html( ucfirst( $aicxa_status['state']['status'] ) ); ?></span>
		</header>

		<div class="aicxa-progress" data-aicxa-progress-wrap>
			<div class="aicxa-progress__bar" role="progressbar" aria-label="<?php esc_attr_e( 'Indexing progress', 'ai-customer-experience' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $aicxa_status['progress'] ); ?>" data-aicxa-progress>
				<span style="width: <?php echo esc_attr( $aicxa_status['progress'] ); ?>%"></span>
			</div>
			<span class="aicxa-progress__value" data-aicxa-progress-text><?php echo esc_html( $aicxa_status['progress'] ); ?>%</span>
		</div>

		<dl class="aicxa-counters">
			<div><dt><?php esc_html_e( 'Discovered', 'ai-customer-experience' ); ?></dt><dd data-aicxa-count="total"><?php echo esc_html( number_format_i18n( $aicxa_counts['total'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Indexed', 'ai-customer-experience' ); ?></dt><dd data-aicxa-count="indexed"><?php echo esc_html( number_format_i18n( $aicxa_counts['indexed'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Waiting', 'ai-customer-experience' ); ?></dt><dd data-aicxa-count="queued"><?php echo esc_html( number_format_i18n( $aicxa_status['queued'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Failed', 'ai-customer-experience' ); ?></dt><dd data-aicxa-count="failed" class="<?php echo $aicxa_counts['failed'] ? 'is-bad' : ''; ?>"><?php echo esc_html( number_format_i18n( $aicxa_counts['failed'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Excluded', 'ai-customer-experience' ); ?></dt><dd data-aicxa-count="excluded"><?php echo esc_html( number_format_i18n( $aicxa_counts['excluded'] ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Last scan', 'ai-customer-experience' ); ?></dt><dd data-aicxa-last-scan class="aicxa-counters__date"><?php echo esc_html( $aicxa_status['last_scan_h'] ? $aicxa_status['last_scan_h'] : __( 'Never', 'ai-customer-experience' ) ); ?></dd></div>
		</dl>

		<div class="aicxa-actions">
			<button type="button" class="button button-primary" data-aicxa-start="full"><?php esc_html_e( 'Scan website', 'ai-customer-experience' ); ?></button>
			<button type="button" class="button" data-aicxa-open-select><?php esc_html_e( 'Scan selected content', 'ai-customer-experience' ); ?></button>
			<button type="button" class="button" data-aicxa-start="reindex"><?php esc_html_e( 'Reindex website', 'ai-customer-experience' ); ?></button>
			<button type="button" class="button" data-aicxa-start="failed"<?php echo $aicxa_counts['failed'] ? '' : ' hidden'; ?>><?php esc_html_e( 'Retry failed items', 'ai-customer-experience' ); ?></button>
			<button type="button" class="button aicxa-button-danger" data-aicxa-stop hidden><?php esc_html_e( 'Stop scanning', 'ai-customer-experience' ); ?></button>
		</div>
		<p class="aicxa-muted aicxa-scanner__runner">
			<?php
			echo esc_html(
				'action_scheduler' === $aicxa_status['runner']
					? __( 'Background processing: Action Scheduler. Scans continue after you leave this page.', 'ai-customer-experience' )
					: __( 'Background processing: WP-Cron. Scans continue after you leave this page when your site receives traffic or a server cron job runs; keeping this page open speeds them up.', 'ai-customer-experience' )
			);
			?>
		</p>
	</section>

	<section class="aicxa-card aicxa-scanner__items">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Indexed content', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted">
				<?php
				/* translators: %s: number of items. */
				echo esc_html( sprintf( _n( '%s item', '%s items', $aicxa_result['total'], 'ai-customer-experience' ), number_format_i18n( $aicxa_result['total'] ) ) );
				?>
			</span>
		</header>

		<form method="get" class="aicxa-filters" role="search">
			<input type="hidden" name="page" value="aicxa-scanner">
			<label class="screen-reader-text" for="aicxa-filter-s"><?php esc_html_e( 'Search content', 'ai-customer-experience' ); ?></label>
			<input type="search" id="aicxa-filter-s" name="s" value="<?php echo esc_attr( $aicxa_search ); ?>" placeholder="<?php esc_attr_e( 'Search by title or URL', 'ai-customer-experience' ); ?>">
			<label class="screen-reader-text" for="aicxa-filter-status"><?php esc_html_e( 'Filter by status', 'ai-customer-experience' ); ?></label>
			<select id="aicxa-filter-status" name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'ai-customer-experience' ); ?></option>
				<option value="queued" <?php selected( $aicxa_f_status, 'queued' ); ?>><?php esc_html_e( 'Waiting (pending, needs reindex, processing)', 'ai-customer-experience' ); ?></option>
				<?php foreach ( $aicxa_labels as $aicxa_key => $aicxa_label ) : ?>
					<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f_status, $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="aicxa-filter-type"><?php esc_html_e( 'Filter by content type', 'ai-customer-experience' ); ?></label>
			<select id="aicxa-filter-type" name="content_type">
				<option value=""><?php esc_html_e( 'All content types', 'ai-customer-experience' ); ?></option>
				<?php foreach ( $aicxa_types as $aicxa_key => $aicxa_label ) : ?>
					<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f_type, $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'ai-customer-experience' ); ?></button>
			<?php if ( $aicxa_search || $aicxa_f_status || $aicxa_f_type ) : ?>
				<a class="button-link" href="<?php echo esc_url( $aicxa_base_url ); ?>"><?php esc_html_e( 'Clear filters', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</form>

		<div id="aicxa-items" data-aicxa-items>
			<?php if ( 0 === $aicxa_result['total'] ) : ?>
				<div class="aicxa-empty">
					<?php echo wp_kses( AICXA_Admin::icon( 'scan' ), AICXA_Admin::svg_kses() ); ?>
					<?php if ( $aicxa_search || $aicxa_f_status || $aicxa_f_type ) : ?>
						<p class="aicxa-empty__title"><?php esc_html_e( 'No items match these filters', 'ai-customer-experience' ); ?></p>
					<?php else : ?>
						<p class="aicxa-empty__title"><?php esc_html_e( 'Nothing indexed yet', 'ai-customer-experience' ); ?></p>
						<p><?php esc_html_e( 'Click "Scan website" to discover and index your published content.', 'ai-customer-experience' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="aicxa-bulk">
					<label class="screen-reader-text" for="aicxa-bulk-action"><?php esc_html_e( 'Bulk action', 'ai-customer-experience' ); ?></label>
					<select id="aicxa-bulk-action" data-aicxa-bulk-action>
						<option value=""><?php esc_html_e( 'Bulk actions', 'ai-customer-experience' ); ?></option>
						<option value="reindex"><?php esc_html_e( 'Reindex', 'ai-customer-experience' ); ?></option>
						<option value="exclude"><?php esc_html_e( 'Exclude', 'ai-customer-experience' ); ?></option>
						<option value="include"><?php esc_html_e( 'Include again', 'ai-customer-experience' ); ?></option>
					</select>
					<button type="button" class="button" data-aicxa-bulk-apply><?php esc_html_e( 'Apply', 'ai-customer-experience' ); ?></button>
				</div>
				<div class="aicxa-table-wrap">
					<table class="aicxa-table aicxa-table--items">
						<thead>
							<tr>
								<td class="aicxa-col-check"><input type="checkbox" data-aicxa-check-all aria-label="<?php esc_attr_e( 'Select all', 'ai-customer-experience' ); ?>"></td>
								<th scope="col"><?php esc_html_e( 'Title', 'ai-customer-experience' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Type', 'ai-customer-experience' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th>
								<th scope="col" class="num"><?php esc_html_e( 'Words', 'ai-customer-experience' ); ?></th>
								<th scope="col" class="num"><?php esc_html_e( 'Chunks', 'ai-customer-experience' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last indexed', 'ai-customer-experience' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ai-customer-experience' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $aicxa_result['items'] as $aicxa_item ) : ?>
								<?php
								$aicxa_type_label = isset( $aicxa_types[ $aicxa_item->post_type ] ) ? $aicxa_types[ $aicxa_item->post_type ] : $aicxa_item->post_type;
								$aicxa_is_warn    = 'failed' !== $aicxa_item->indexing_status;
								?>
								<tr data-aicxa-row="<?php echo esc_attr( $aicxa_item->id ); ?>">
									<td class="aicxa-col-check"><input type="checkbox" value="<?php echo esc_attr( $aicxa_item->id ); ?>" data-aicxa-check aria-label="<?php echo esc_attr( sprintf( /* translators: %s: title. */ __( 'Select %s', 'ai-customer-experience' ), $aicxa_item->title ) ); ?>"></td>
									<td class="aicxa-col-title">
										<a class="aicxa-kb-title" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-knowledge&record=' . (int) $aicxa_item->id ) ); ?>"><strong><?php echo esc_html( '' !== (string) $aicxa_item->manual_title ? $aicxa_item->manual_title : $aicxa_item->title ); ?></strong></a>
										<?php if ( $aicxa_item->source_url ) : ?>
											<a class="aicxa-url" href="<?php echo esc_url( $aicxa_item->source_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( wp_parse_url( $aicxa_item->source_url, PHP_URL_PATH ) ? wp_parse_url( $aicxa_item->source_url, PHP_URL_PATH ) : $aicxa_item->source_url ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ai-customer-experience' ); ?></span></a>
										<?php endif; ?>
										<?php if ( '' !== (string) $aicxa_item->error_message ) : ?>
											<span class="aicxa-item-message<?php echo $aicxa_is_warn ? ' is-warning' : ' is-error'; ?>"><?php echo esc_html( $aicxa_item->error_message ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php echo esc_html( $aicxa_type_label ); ?>
										<?php if ( in_array( $aicxa_item->content_role, array( 'faq', 'service' ), true ) ) : ?>
											<span class="aicxa-muted">· <?php echo esc_html( $aicxa_role_labels[ $aicxa_item->content_role ] ); ?></span>
										<?php endif; ?>
										<?php if ( $aicxa_item->extractor && isset( $aicxa_extractor_labels[ $aicxa_item->extractor ] ) ) : ?>
											<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_extractor_labels[ $aicxa_item->extractor ] ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( (int) $aicxa_item->is_excluded ) : ?>
											<span class="aicxa-pill aicxa-pill--excluded"><?php esc_html_e( 'Excluded', 'ai-customer-experience' ); ?></span>
										<?php else : ?>
											<span class="aicxa-pill aicxa-pill--<?php echo esc_attr( $aicxa_item->indexing_status ); ?>"><?php echo esc_html( isset( $aicxa_labels[ $aicxa_item->indexing_status ] ) ? $aicxa_labels[ $aicxa_item->indexing_status ] : $aicxa_item->indexing_status ); ?></span>
										<?php endif; ?>
									</td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_item->word_count ) ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_item->chunk_count ) ); ?></td>
									<td><?php echo esc_html( $aicxa_item->last_indexed ? AICXA_Admin::format_datetime( $aicxa_item->last_indexed ) : '—' ); ?></td>
									<td class="aicxa-col-actions">
										<button type="button" class="button-link" data-aicxa-view="<?php echo esc_attr( $aicxa_item->id ); ?>"><?php esc_html_e( 'View', 'ai-customer-experience' ); ?></button>
										<?php if ( (int) $aicxa_item->is_excluded ) : ?>
											<button type="button" class="button-link" data-aicxa-item-action="include" data-id="<?php echo esc_attr( $aicxa_item->id ); ?>"><?php esc_html_e( 'Include', 'ai-customer-experience' ); ?></button>
										<?php else : ?>
											<button type="button" class="button-link" data-aicxa-item-action="reindex" data-id="<?php echo esc_attr( $aicxa_item->id ); ?>"><?php esc_html_e( 'Reindex', 'ai-customer-experience' ); ?></button>
											<button type="button" class="button-link aicxa-link-danger" data-aicxa-item-action="exclude" data-id="<?php echo esc_attr( $aicxa_item->id ); ?>"><?php esc_html_e( 'Exclude', 'ai-customer-experience' ); ?></button>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $aicxa_pages > 1 ) : ?>
					<nav class="aicxa-pagination" aria-label="<?php esc_attr_e( 'Pagination', 'ai-customer-experience' ); ?>">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $aicxa_paged,
									'total'     => $aicxa_pages,
									'prev_text' => __( '‹ Previous', 'ai-customer-experience' ),
									'next_text' => __( 'Next ›', 'ai-customer-experience' ),
								)
							)
						);
						?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</section>

	<dialog class="aicxa-dialog" data-aicxa-select-dialog aria-labelledby="aicxa-select-title">
		<form method="dialog" class="aicxa-dialog__body" data-aicxa-select-form>
			<h3 id="aicxa-select-title"><?php esc_html_e( 'Scan selected content', 'ai-customer-experience' ); ?></h3>
			<p class="aicxa-muted"><?php esc_html_e( 'Choose content types to scan, enter specific post IDs, or both. Selected content is extracted again even if it has not changed.', 'ai-customer-experience' ); ?></p>
			<fieldset class="aicxa-checkgroup">
				<legend><?php esc_html_e( 'Content types', 'ai-customer-experience' ); ?></legend>
				<?php foreach ( $aicxa_enabled as $aicxa_key ) : ?>
					<label><input type="checkbox" name="post_types" value="<?php echo esc_attr( $aicxa_key ); ?>"> <?php echo esc_html( isset( $aicxa_types[ $aicxa_key ] ) ? $aicxa_types[ $aicxa_key ] : $aicxa_key ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<p>
				<label for="aicxa-select-ids"><strong><?php esc_html_e( 'Post IDs (optional)', 'ai-customer-experience' ); ?></strong></label><br>
				<input type="text" id="aicxa-select-ids" name="ids" class="regular-text" inputmode="numeric" placeholder="12, 48, 105">
			</p>
			<p class="aicxa-dialog__error" data-aicxa-select-error hidden></p>
			<div class="aicxa-dialog__actions">
				<button type="button" class="button" data-aicxa-dialog-close><?php esc_html_e( 'Cancel', 'ai-customer-experience' ); ?></button>
				<button type="submit" class="button button-primary" value="scan"><?php esc_html_e( 'Start scan', 'ai-customer-experience' ); ?></button>
			</div>
		</form>
	</dialog>

	<dialog class="aicxa-dialog aicxa-dialog--wide" data-aicxa-view-dialog aria-labelledby="aicxa-view-title">
		<div class="aicxa-dialog__body">
			<div class="aicxa-dialog__head">
				<h3 id="aicxa-view-title" data-aicxa-view-title><?php esc_html_e( 'Extracted content', 'ai-customer-experience' ); ?></h3>
				<button type="button" class="button-link" data-aicxa-dialog-close aria-label="<?php esc_attr_e( 'Close', 'ai-customer-experience' ); ?>">✕</button>
			</div>
			<div data-aicxa-view-body><?php esc_html_e( 'Loading…', 'ai-customer-experience' ); ?></div>
		</div>
	</dialog>

	<dialog class="aicxa-dialog" data-aicxa-confirm-dialog aria-labelledby="aicxa-confirm-title">
		<form method="dialog" class="aicxa-dialog__body">
			<h3 id="aicxa-confirm-title"><?php esc_html_e( 'Please confirm', 'ai-customer-experience' ); ?></h3>
			<p data-aicxa-confirm-text></p>
			<div class="aicxa-dialog__actions">
				<button type="submit" class="button" value="cancel"><?php esc_html_e( 'Cancel', 'ai-customer-experience' ); ?></button>
				<button type="submit" class="button button-primary" value="ok" data-aicxa-confirm-ok><?php esc_html_e( 'Continue', 'ai-customer-experience' ); ?></button>
			</div>
		</form>
	</dialog>
</div>
