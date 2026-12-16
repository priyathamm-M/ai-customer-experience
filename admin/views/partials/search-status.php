<?php
/**
 * Settings → Search index (1.4.0).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_build     = AICXA_Search_Index::build_state();
$aicxa_stats     = AICXA_Search_Index::stats();
$aicxa_reason    = AICXA_Search_Index::not_ready_reason();
$aicxa_ft        = get_option( AICXA_Database::OPTION_SEARCH_FULLTEXT );
$aicxa_fallbacks = get_option( AICXA_Search_Index::OPTION_FALLBACKS, array() );
$aicxa_fallbacks = is_array( $aicxa_fallbacks ) ? $aicxa_fallbacks : array();
$aicxa_storage   = AICXA_Search_Index::storage();
$aicxa_bench     = get_option( AICXA_Search_Index::OPTION_BENCHMARK, array() );
$aicxa_bench     = is_array( $aicxa_bench ) ? $aicxa_bench : array();
$aicxa_synth     = AICXA_Search_Benchmark::state();
$aicxa_flagged   = AICXA_Search_Index::flagged( 100 );
$aicxa_pii       = AICXA_Pii::labels();
$aicxa_reasons   = array(
	'building'      => __( 'the index is being built', 'ai-customer-experience' ),
	'version'       => __( 'the index format changed and is being rebuilt', 'ai-customer-experience' ),
	'not_installed' => __( 'the search index tables are not installed (database upgrade pending or failed)', 'ai-customer-experience' ),
	'switched_off'  => __( 'the previous search was chosen in Settings → Content Scanner', 'ai-customer-experience' ),
	'error'         => __( 'a database error in the index query (the previous search answered instead)', 'ai-customer-experience' ),
);
$aicxa_threshold = 250 * 1048576; // Warning: over 250 MB, or over 25% of the database once the plugin tables exceed 25 MB (small sites are not warned).
?>
<div class="aicxa-search-status">
	<section class="aicxa-card">
		<h3><?php esc_html_e( 'Search engine', 'ai-customer-experience' ); ?></h3>
		<p>
			<?php esc_html_e( 'Chat answers come from approved replies, fixed rules and a local search of your published website content. The search index ranks passages with BM25, a deterministic relevance formula. No AI service or external API is used, and nothing is sent anywhere.', 'ai-customer-experience' ); ?>
		</p>
		<dl class="aicxa-dl">
			<dt><?php esc_html_e( 'Used for chat answers now', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-engine="<?php echo esc_attr( '' === $aicxa_reason ? 'index' : 'legacy' ); ?>">
				<?php
				if ( '' === $aicxa_reason ) {
					esc_html_e( 'Search index (1.4.0)', 'ai-customer-experience' );
				} else {
					/* translators: %s: reason. */
					echo esc_html( sprintf( __( 'Previous search (1.3.0), because %s', 'ai-customer-experience' ), $aicxa_reasons[ $aicxa_reason ] ?? $aicxa_reason ) );
				}
				?>
			</dd>
			<dt><?php esc_html_e( 'Index status', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-build="<?php echo esc_attr( $aicxa_build['status'] ); ?>">
				<?php
				echo esc_html( ucfirst( $aicxa_build['status'] ) );
				if ( in_array( $aicxa_build['status'], array( 'pending', 'building' ), true ) && $aicxa_build['total'] ) {
					/* translators: 1: done, 2: total. */
					echo ' — ' . esc_html( sprintf( __( '%1$s of %2$s records', 'ai-customer-experience' ), number_format_i18n( $aicxa_build['done'] ), number_format_i18n( $aicxa_build['total'] ) ) );
				}
				if ( $aicxa_build['finished'] ) {
					echo ' · ' . esc_html( AICXA_Admin::format_datetime( gmdate( 'Y-m-d H:i:s', (int) $aicxa_build['finished'] ) ) );
				}
				?>
			</dd>
			<dt><?php esc_html_e( 'Indexed passages', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( number_format_i18n( $aicxa_stats['n'] ) ); ?> · <?php echo esc_html( sprintf( /* translators: %s: average. */ __( 'average weighted length %s', 'ai-customer-experience' ), number_format_i18n( $aicxa_stats['avg'], 1 ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Candidate search', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo 'yes' === $aicxa_ft ? esc_html__( 'MySQL FULLTEXT on the index (fast)', 'ai-customer-experience' ) : esc_html__( 'Degraded mode: LIKE on the index (this server could not add a FULLTEXT index; results are the same, slower on large sites)', 'ai-customer-experience' ); ?></dd>
		</dl>
		<p class="aicxa-actions-row">
			<?php
			if ( in_array( $aicxa_build['status'], array( 'pending', 'building' ), true ) ) {
				AICXA_Admin_Search::button( 'aicxa_search_build_now', __( 'Continue building now', 'ai-customer-experience' ), array(), 'button button-primary' );
			}
			AICXA_Admin_Search::button( 'aicxa_search_rebuild', __( 'Rebuild the search index', 'ai-customer-experience' ) );
			?>
		</p>
	</section>

	<section class="aicxa-card">
		<h3><?php esc_html_e( 'Fallbacks to the previous search', 'ai-customer-experience' ); ?></h3>
		<?php if ( ! $aicxa_fallbacks ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'None recorded.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<div class="aicxa-table-wrap">
			<table class="aicxa-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Reason', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chat questions', 'ai-customer-experience' ); ?></th><th scope="col"><?php esc_html_e( 'Last', 'ai-customer-experience' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $aicxa_fallbacks as $aicxa_key => $aicxa_f ) : ?>
					<tr>
						<td><?php echo esc_html( $aicxa_reasons[ $aicxa_key ] ?? $aicxa_key ); ?><?php echo ! empty( $aicxa_f['detail'] ) ? '<br><code class="aicxa-small">' . esc_html( $aicxa_f['detail'] ) . '</code>' : ''; ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_f['count'] ) ); ?></td>
						<td><?php echo esc_html( AICXA_Admin::format_datetime( gmdate( 'Y-m-d H:i:s', (int) $aicxa_f['last'] ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<?php AICXA_Admin_Search::button( 'aicxa_search_reset_fallbacks', __( 'Reset counters', 'ai-customer-experience' ) ); ?>
		<?php endif; ?>
	</section>

	<section class="aicxa-card" data-aicxa-flagged="<?php echo esc_attr( count( $aicxa_flagged ) ); ?>">
		<h3><?php esc_html_e( 'Passages that may contain personal information', 'ai-customer-experience' ); ?></h3>
		<p><?php esc_html_e( 'These passages contain an email address, phone number, card or bank number, or a key-like string that is not one of your public contact details. They are kept out of chat answers until you approve them. Approval only lifts this check: excluded, private or unpublished content stays out of answers.', 'ai-customer-experience' ); ?></p>
		<?php if ( ! $aicxa_flagged ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'No flagged passages.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<div class="aicxa-table-wrap">
			<table class="aicxa-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Page and section', 'ai-customer-experience' ); ?></th><th scope="col"><?php esc_html_e( 'Found', 'ai-customer-experience' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ai-customer-experience' ); ?></span></th></tr></thead>
				<tbody>
				<?php foreach ( $aicxa_flagged as $aicxa_row ) : ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-knowledge&record=' . (int) $aicxa_row->knowledge_id ) ); ?>"><?php echo esc_html( $aicxa_row->title ); ?></a>
							<?php if ( $aicxa_row->heading_path ) : ?>
								<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_row->heading_path ); ?></span>
							<?php endif; ?>
						</td>
						<td>
						<?php
						echo esc_html(
							implode(
								', ',
								array_map(
									function ( $r ) use ( $aicxa_pii ) {
										return $aicxa_pii[ $r ] ?? $r;
									},
									array_filter( explode( ',', (string) $aicxa_row->pii_reason ) )
								)
							)
						);
						?>
							</td>
						<td><?php echo 2 === (int) $aicxa_row->pii_flag ? esc_html__( 'Approved', 'ai-customer-experience' ) : esc_html__( 'Kept out of answers', 'ai-customer-experience' ); ?></td>
						<td>
							<?php
							if ( 2 === (int) $aicxa_row->pii_flag ) {
								AICXA_Admin_Search::button( 'aicxa_pii_approval', __( 'Revoke approval', 'ai-customer-experience' ), array( 'chunk' => (int) $aicxa_row->chunk_id ) );
							} else {
								AICXA_Admin_Search::button(
									'aicxa_pii_approval',
									__( 'Approve', 'ai-customer-experience' ),
									array(
										'chunk'   => (int) $aicxa_row->chunk_id,
										'approve' => 1,
									)
								);
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="aicxa-card" data-aicxa-storage="<?php echo esc_attr( $aicxa_storage['total'] ); ?>">
		<h3><?php esc_html_e( 'Database storage', 'ai-customer-experience' ); ?></h3>
		<?php if ( $aicxa_storage['total'] > $aicxa_threshold || ( $aicxa_storage['database'] && $aicxa_storage['total'] > 25 * 1048576 && $aicxa_storage['total'] > 0.25 * $aicxa_storage['database'] ) ) : ?>
			<p class="aicxa-notice aicxa-notice--warning"><?php esc_html_e( 'The plugin tables are larger than 250 MB or 25% of the database. Consider excluding content types or pages that do not need to be answered in the chat.', 'ai-customer-experience' ); ?></p>
		<?php endif; ?>
		<div class="aicxa-table-wrap">
		<table class="aicxa-table">
			<thead><tr><th scope="col"><?php esc_html_e( 'Table', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Rows (estimate)', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Data', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Indexes', 'ai-customer-experience' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $aicxa_storage['tables'] as $aicxa_name => $aicxa_t ) : ?>
				<tr><td><code><?php echo esc_html( $aicxa_name ); ?></code></td><td class="num"><?php echo esc_html( number_format_i18n( $aicxa_t['rows'] ) ); ?></td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_t['data'] ) ); ?></td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_t['index'] ) ); ?></td></tr>
			<?php endforeach; ?>
			<?php if ( is_array( $aicxa_storage['fulltext'] ) ) : ?>
				<?php foreach ( $aicxa_storage['fulltext'] as $aicxa_name => $aicxa_bytes ) : ?>
					<tr><td><?php echo esc_html( sprintf( /* translators: %s: table. */ __( 'FULLTEXT data of %s', 'ai-customer-experience' ), $aicxa_name ) ); ?></td><td></td><td></td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_bytes ) ); ?></td></tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
			<tfoot><tr><th scope="row"><?php esc_html_e( 'Total plugin storage', 'ai-customer-experience' ); ?></th><td></td><td></td><td class="num"><strong><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_storage['total'] ) ); ?></strong></td></tr></tfoot>
		</table>
		</div>
		<p class="aicxa-muted aicxa-small">
			<?php
			echo is_array( $aicxa_storage['fulltext'] )
				? esc_html__( 'FULLTEXT index data is stored in separate InnoDB files and is included in the total.', 'ai-customer-experience' )
				: esc_html__( 'This database server does not report the size of FULLTEXT index files to this user; the total does not include them.', 'ai-customer-experience' );
			/* translators: %s: database size. */
			echo ' ' . esc_html( sprintf( __( 'Whole database: %s.', 'ai-customer-experience' ), AICXA_Admin_Search::size( $aicxa_storage['database'] ) ) );
			?>
		</p>
	</section>

	<section class="aicxa-card">
		<h3><?php esc_html_e( 'Benchmark on this server', 'ai-customer-experience' ); ?></h3>
		<p><?php esc_html_e( 'Answers 40 generic questions and 5 unrelated ones with the search index and with the previous search, and measures the time and memory per question. Questions are not stored as conversations.', 'ai-customer-experience' ); ?></p>
		<?php AICXA_Admin_Search::button( 'aicxa_search_benchmark', __( 'Run benchmark', 'ai-customer-experience' ), array(), 'button button-primary' ); ?>
		<?php if ( ! empty( $aicxa_bench['live'] ) ) : ?>
			<?php $aicxa_l = $aicxa_bench['live']; ?>
			<div class="aicxa-table-wrap">
			<table class="aicxa-table" data-aicxa-benchmark="live">
				<caption class="aicxa-small aicxa-muted"><?php echo esc_html( sprintf( /* translators: 1: date, 2: passages, 3: PHP version. */ __( '%1$s · %2$s indexed passages · PHP %3$s', 'ai-customer-experience' ), AICXA_Admin::format_datetime( gmdate( 'Y-m-d H:i:s', (int) $aicxa_l['time'] ) ), number_format_i18n( (int) $aicxa_l['passages'] ), $aicxa_l['php'] ) ); ?></caption>
				<thead><tr><th scope="col"><?php esc_html_e( 'Engine', 'ai-customer-experience' ); ?></th><th scope="col" class="num">p50</th><th scope="col" class="num">p95</th><th scope="col" class="num"><?php esc_html_e( 'Max', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Memory p95', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Answered', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Unrelated answered', 'ai-customer-experience' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $aicxa_l['engines'] as $aicxa_e => $aicxa_r ) : ?>
					<tr><td><?php echo 'index' === $aicxa_e ? esc_html__( 'Search index (1.4.0)', 'ai-customer-experience' ) : esc_html__( 'Previous search (1.3.0)', 'ai-customer-experience' ); ?></td><td class="num"><?php echo esc_html( $aicxa_r['p50'] ); ?> ms</td><td class="num"><?php echo esc_html( $aicxa_r['p95'] ); ?> ms</td><td class="num"><?php echo esc_html( $aicxa_r['max'] ); ?> ms</td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_r['memory_p95'] ) ); ?></td><td class="num"><?php echo esc_html( $aicxa_r['answered'] ); ?>/40</td><td class="num"><?php echo esc_html( $aicxa_r['answered_unrelated'] ); ?>/5</td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="aicxa-card" data-aicxa-synthetic="<?php echo esc_attr( $aicxa_synth['status'] ); ?>">
		<h3><?php esc_html_e( 'Synthetic benchmark data (large Knowledge Bases)', 'ai-customer-experience' ); ?></h3>
		<p><?php esc_html_e( 'Creates generated text (no real content) in separate tables named aicxa_bench_*, to measure the search on 1,000 to 20,000 passages. Visitor chat, the Knowledge Base screens, exports and analytics never use these tables. Removing the data drops only these tables. Make a database backup first.', 'ai-customer-experience' ); ?></p>
		<?php if ( 'building' === $aicxa_synth['status'] ) : ?>
			<p><?php echo esc_html( sprintf( /* translators: 1: done, 2: target. */ __( 'Creating: %1$s of %2$s passages.', 'ai-customer-experience' ), number_format_i18n( $aicxa_synth['done'] ), number_format_i18n( $aicxa_synth['target'] ) ) ); ?></p>
			<?php AICXA_Admin_Search::button( 'aicxa_bench_continue', __( 'Continue', 'ai-customer-experience' ), array(), 'button button-primary' ); ?>
		<?php elseif ( 'complete' === $aicxa_synth['status'] ) : ?>
			<p><strong><?php esc_html_e( 'Synthetic benchmark data exists.', 'ai-customer-experience' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %s: passages. */ __( '%s passages.', 'ai-customer-experience' ), number_format_i18n( $aicxa_synth['done'] ) ) ); ?></p>
			<p class="aicxa-actions-row">
				<?php AICXA_Admin_Search::button( 'aicxa_bench_run', __( 'Run synthetic benchmark', 'ai-customer-experience' ), array(), 'button button-primary' ); ?>
				<?php AICXA_Admin_Search::button( 'aicxa_bench_remove', __( 'Remove synthetic data', 'ai-customer-experience' ), array(), 'button aicxa-button-danger' ); ?>
			</p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aicxa_bench_create">
				<?php wp_nonce_field( 'aicxa_bench_create' ); ?>
				<label><?php esc_html_e( 'Size', 'ai-customer-experience' ); ?>
					<select name="passages">
						<?php foreach ( AICXA_Search_Benchmark::SIZES as $aicxa_size ) : ?>
							<option value="<?php echo esc_attr( $aicxa_size ); ?>"><?php echo esc_html( sprintf( /* translators: %s: passages. */ __( '%s passages', 'ai-customer-experience' ), number_format_i18n( $aicxa_size ) ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><input type="checkbox" name="backup_confirmed" value="1"> <?php esc_html_e( 'I made a database backup', 'ai-customer-experience' ); ?></label>
				<button type="submit" class="button"><?php esc_html_e( 'Create synthetic data', 'ai-customer-experience' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( ! empty( $aicxa_bench['synthetic'] ) ) : ?>
			<?php $aicxa_s = $aicxa_bench['synthetic']; ?>
			<div class="aicxa-table-wrap">
			<table class="aicxa-table" data-aicxa-benchmark="synthetic">
				<thead><tr><th scope="col"><?php esc_html_e( 'Passages', 'ai-customer-experience' ); ?></th><th scope="col" class="num">p50</th><th scope="col" class="num">p95</th><th scope="col" class="num"><?php esc_html_e( 'Memory p95', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Precision@1', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Unrelated answered', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Storage', 'ai-customer-experience' ); ?></th></tr></thead>
				<tbody><tr><td><?php echo esc_html( number_format_i18n( (int) $aicxa_s['passages'] ) ); ?></td><td class="num"><?php echo esc_html( $aicxa_s['p50'] ); ?> ms</td><td class="num"><?php echo esc_html( $aicxa_s['p95'] ); ?> ms</td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_s['memory_p95'] ) ); ?></td><td class="num"><?php echo esc_html( round( $aicxa_s['precision_at_1'] * 100 ) ); ?>%</td><td class="num"><?php echo esc_html( $aicxa_s['answered_unrelated'] ); ?>/5</td><td class="num"><?php echo esc_html( AICXA_Admin_Search::size( $aicxa_s['storage'] ) ); ?></td></tr></tbody>
			</table>
			</div>
		<?php endif; ?>
	</section>
</div>
