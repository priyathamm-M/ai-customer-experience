<?php
/**
 * Knowledge Base screen: dashboard, filters and record list. Shows a single
 * record (knowledge-record.php) when ?record=ID is present.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen arguments.
if ( isset( $_GET['record'] ) ) {
	$aicxa_record_id = absint( $_GET['record'] );
	include AICXA_PLUGIN_DIR . 'admin/views/knowledge-record.php';
	return;
}

$aicxa_f        = AICXA_Admin_Knowledge::filters_from( $_GET );
$aicxa_paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$aicxa_per_page = isset( $_GET['per_page'] ) ? min( 100, max( 10, absint( $_GET['per_page'] ) ) ) : 20;
// phpcs:enable

$aicxa_stats  = AICXA_Knowledge_Base::stats();
$aicxa_args   = AICXA_Admin_Knowledge::query_args( $aicxa_f );
$aicxa_result = AICXA_Knowledge_Base::kb_query(
	array_merge(
		$aicxa_args,
		array(
			'page'     => $aicxa_paged,
			'per_page' => $aicxa_per_page,
		)
	)
);
$aicxa_pages  = max( 1, (int) ceil( $aicxa_result['total'] / $aicxa_per_page ) );
$aicxa_types  = AICXA_Settings::indexable_post_types();
$aicxa_labels = AICXA_Analytics::indexing_status_labels();
$aicxa_base   = admin_url( 'admin.php?page=aicxa-knowledge' );
$aicxa_here   = add_query_arg(
	array_filter(
		array_merge(
			$aicxa_f,
			array(
				'paged'    => $aicxa_paged > 1 ? $aicxa_paged : '',
				'per_page' => 20 !== $aicxa_per_page ? $aicxa_per_page : '',
			)
		)
	),
	$aicxa_base
);
$aicxa_active = array_filter( array_diff_assoc( $aicxa_f, AICXA_Admin_Knowledge::filters_from( array() ) ) );

$aicxa_source_statuses = array(
	'publish'  => __( 'Published', 'ai-customer-experience' ),
	'draft'    => __( 'Draft', 'ai-customer-experience' ),
	'pending'  => __( 'Pending review', 'ai-customer-experience' ),
	'private'  => __( 'Private', 'ai-customer-experience' ),
	'future'   => __( 'Scheduled', 'ai-customer-experience' ),
	'trash'    => __( 'Trash', 'ai-customer-experience' ),
	'password' => __( 'Password protected', 'ai-customer-experience' ),
	'hidden'   => __( 'Hidden product', 'ai-customer-experience' ),
	'noindex'  => __( 'Noindex', 'ai-customer-experience' ),
	'excluded' => __( 'Excluded in settings', 'ai-customer-experience' ),
	'type_off' => __( 'Type not indexed', 'ai-customer-experience' ),
);

$aicxa_cards = array(
	array( __( 'Total records', 'ai-customer-experience' ), $aicxa_stats['total'], array(), 'book' ),
	array(
		__( 'Published pages', 'ai-customer-experience' ),
		$aicxa_stats['pages'],
		array(
			'content_type'  => 'page',
			'source_status' => 'publish',
		),
		'book',
	),
	array(
		__( 'Published posts', 'ai-customer-experience' ),
		$aicxa_stats['posts'],
		array(
			'content_type'  => 'post',
			'source_status' => 'publish',
		),
		'book',
	),
	array(
		__( 'WooCommerce products', 'ai-customer-experience' ),
		$aicxa_stats['products'],
		array(
			'content_type'  => 'product',
			'source_status' => 'publish',
		),
		'book',
	),
	array(
		__( 'Custom post types', 'ai-customer-experience' ),
		$aicxa_stats['custom'],
		array(
			'content_type'  => 'custom',
			'source_status' => 'publish',
		),
		'book',
	),
	array( __( 'Elementor content', 'ai-customer-experience' ), $aicxa_stats['elementor'], array( 'extractor' => 'elementor' ), 'widget' ),
	array( __( 'FAQ content', 'ai-customer-experience' ), $aicxa_stats['faq'], array( 'role' => 'faq' ), 'chat' ),
	array( __( 'Excluded', 'ai-customer-experience' ), $aicxa_stats['excluded'], array( 'inclusion' => 'excluded' ), 'alert' ),
	array( __( 'Needs review or reindex', 'ai-customer-experience' ), $aicxa_stats['attention'], array( 'kb_status' => 'attention' ), 'alert' ),
	array( __( 'Manually edited', 'ai-customer-experience' ), $aicxa_stats['overridden'], array( 'kb_status' => 'overridden' ), 'check' ),
);

/**
 * Sort link for a column header.
 *
 * @param string $key   Order key.
 * @param string $label Label.
 * @param array  $f     Current filters.
 * @param string $base  Base URL.
 * @return string
 */
$aicxa_sort_link = function ( $key, $label, $f, $base ) use ( $aicxa_per_page ) {
	$active = $f['orderby'] === $key;
	$order  = $active && 'asc' === $f['order'] ? 'desc' : 'asc';
	// Sorting keeps the filters and the per-page choice, and starts at page 1.
	$url   = add_query_arg(
		array_filter(
			array_merge(
				$f,
				array(
					'orderby'  => $key,
					'order'    => $order,
					'per_page' => 20 !== $aicxa_per_page ? $aicxa_per_page : '',
				)
			)
		),
		$base
	);
	$arrow = $active ? ( 'asc' === $f['order'] ? ' ↑' : ' ↓' ) : '';
	return sprintf( '<a href="%s" class="aicxa-sort%s"%s>%s%s</a>', esc_url( $url ), $active ? ' is-active' : '', $active ? ' aria-sort="' . ( 'asc' === $f['order'] ? 'ascending' : 'descending' ) . '"' : '', esc_html( $label ), esc_html( $arrow ) );
};
?>

<section class="aicxa-grid aicxa-grid--stats aicxa-kb-stats" aria-label="<?php esc_attr_e( 'Knowledge base statistics', 'ai-customer-experience' ); ?>">
	<?php foreach ( $aicxa_cards as $aicxa_card ) : ?>
		<a class="aicxa-card aicxa-stat aicxa-stat--link" href="<?php echo esc_url( add_query_arg( $aicxa_card[2], $aicxa_base ) ); ?>">
			<span class="aicxa-stat__icon"><?php echo wp_kses( AICXA_Admin::icon( $aicxa_card[3] ), AICXA_Admin::svg_kses() ); ?></span>
			<span class="aicxa-stat__label"><?php echo esc_html( $aicxa_card[0] ); ?></span>
			<span class="aicxa-stat__value" data-aicxa-stat="<?php echo esc_attr( sanitize_title( $aicxa_card[0] ) ); ?>"><?php echo esc_html( number_format_i18n( $aicxa_card[1] ) ); ?></span>
		</a>
	<?php endforeach; ?>
	<div class="aicxa-card aicxa-stat">
		<span class="aicxa-stat__icon"><?php echo wp_kses( AICXA_Admin::icon( 'clock' ), AICXA_Admin::svg_kses() ); ?></span>
		<span class="aicxa-stat__label"><?php esc_html_e( 'Last indexed', 'ai-customer-experience' ); ?></span>
		<span class="aicxa-stat__value aicxa-stat__value--date" data-aicxa-stat="last-indexed"><?php echo esc_html( $aicxa_stats['last_indexed'] ? AICXA_Admin::format_datetime( $aicxa_stats['last_indexed'] ) : __( 'Never', 'ai-customer-experience' ) ); ?></span>
	</div>
</section>
<p class="aicxa-muted aicxa-kb-retrievable">
	<?php
	/* translators: %s: number of records. */
	echo esc_html( sprintf( __( '%s records are currently eligible for future visitor-facing use (included, published and indexed). Excluded, unpublished, private, password-protected and hidden content never is.', 'ai-customer-experience' ), number_format_i18n( $aicxa_stats['retrievable'] ) ) );
	?>
</p>

<section class="aicxa-card aicxa-kb-list">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Records', 'ai-customer-experience' ); ?></h3>
		<span class="aicxa-muted" data-aicxa-total>
			<?php
			/* translators: %s: number of records. */
			echo esc_html( sprintf( _n( '%s record', '%s records', $aicxa_result['total'], 'ai-customer-experience' ), number_format_i18n( $aicxa_result['total'] ) ) );
			?>
		</span>
	</header>

	<form method="get" class="aicxa-filters aicxa-filters--kb" role="search">
		<input type="hidden" name="page" value="aicxa-knowledge">
		<div class="aicxa-filters__row">
			<label class="screen-reader-text" for="aicxa-kb-s"><?php esc_html_e( 'Search', 'ai-customer-experience' ); ?></label>
			<input type="search" id="aicxa-kb-s" name="s" value="<?php echo esc_attr( $aicxa_f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search title, content, product name or SKU', 'ai-customer-experience' ); ?>">
			<label class="screen-reader-text" for="aicxa-kb-in"><?php esc_html_e( 'Search in', 'ai-customer-experience' ); ?></label>
			<select id="aicxa-kb-in" name="search_in">
				<option value="all" <?php selected( $aicxa_f['search_in'], 'all' ); ?>><?php esc_html_e( 'Everywhere', 'ai-customer-experience' ); ?></option>
				<option value="title" <?php selected( $aicxa_f['search_in'], 'title' ); ?>><?php esc_html_e( 'Title / product name', 'ai-customer-experience' ); ?></option>
				<option value="content" <?php selected( $aicxa_f['search_in'], 'content' ); ?>><?php esc_html_e( 'Content', 'ai-customer-experience' ); ?></option>
				<option value="sku" <?php selected( $aicxa_f['search_in'], 'sku' ); ?>><?php esc_html_e( 'SKU', 'ai-customer-experience' ); ?></option>
			</select>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Search', 'ai-customer-experience' ); ?></button>
			<?php if ( $aicxa_active ) : ?>
				<a class="button-link" href="<?php echo esc_url( $aicxa_base ); ?>"><?php esc_html_e( 'Clear all', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="aicxa-filters__row">
			<label><span class="screen-reader-text"><?php esc_html_e( 'Content type', 'ai-customer-experience' ); ?></span>
				<select name="content_type">
					<option value=""><?php esc_html_e( 'All content types', 'ai-customer-experience' ); ?></option>
					<?php foreach ( $aicxa_types as $aicxa_key => $aicxa_label ) : ?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f['content_type'], $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
					<option value="custom" <?php selected( $aicxa_f['content_type'], 'custom' ); ?>><?php esc_html_e( 'All custom post types', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Post status', 'ai-customer-experience' ); ?></span>
				<select name="source_status">
					<option value=""><?php esc_html_e( 'Any post status', 'ai-customer-experience' ); ?></option>
					<?php foreach ( $aicxa_source_statuses as $aicxa_key => $aicxa_label ) : ?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f['source_status'], $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Included or excluded', 'ai-customer-experience' ); ?></span>
				<select name="inclusion">
					<option value=""><?php esc_html_e( 'Included and excluded', 'ai-customer-experience' ); ?></option>
					<option value="included" <?php selected( $aicxa_f['inclusion'], 'included' ); ?>><?php esc_html_e( 'Included only', 'ai-customer-experience' ); ?></option>
					<option value="excluded" <?php selected( $aicxa_f['inclusion'], 'excluded' ); ?>><?php esc_html_e( 'Excluded only', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Indexing status', 'ai-customer-experience' ); ?></span>
				<select name="kb_status">
					<option value=""><?php esc_html_e( 'Any indexing status', 'ai-customer-experience' ); ?></option>
					<option value="attention" <?php selected( $aicxa_f['kb_status'], 'attention' ); ?>><?php esc_html_e( 'Needs review or reindex', 'ai-customer-experience' ); ?></option>
					<option value="review" <?php selected( $aicxa_f['kb_status'], 'review' ); ?>><?php esc_html_e( 'Edited, source changed since', 'ai-customer-experience' ); ?></option>
					<option value="overridden" <?php selected( $aicxa_f['kb_status'], 'overridden' ); ?>><?php esc_html_e( 'Manually edited', 'ai-customer-experience' ); ?></option>
					<?php foreach ( $aicxa_labels as $aicxa_key => $aicxa_label ) : ?>
						<?php
						if ( 'excluded' === $aicxa_key ) {
							continue; }
						?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f['kb_status'], $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Source', 'ai-customer-experience' ); ?></span>
				<select name="extractor">
					<option value=""><?php esc_html_e( 'Any editor', 'ai-customer-experience' ); ?></option>
					<option value="blocks" <?php selected( $aicxa_f['extractor'], 'blocks' ); ?>><?php esc_html_e( 'Block / Classic editor', 'ai-customer-experience' ); ?></option>
					<option value="elementor" <?php selected( $aicxa_f['extractor'], 'elementor' ); ?>><?php esc_html_e( 'Elementor', 'ai-customer-experience' ); ?></option>
					<option value="woocommerce" <?php selected( $aicxa_f['extractor'], 'woocommerce' ); ?>><?php esc_html_e( 'WooCommerce', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Role', 'ai-customer-experience' ); ?></span>
				<select name="role">
					<option value=""><?php esc_html_e( 'Any role', 'ai-customer-experience' ); ?></option>
					<option value="faq" <?php selected( $aicxa_f['role'], 'faq' ); ?>><?php esc_html_e( 'FAQ', 'ai-customer-experience' ); ?></option>
					<option value="service" <?php selected( $aicxa_f['role'], 'service' ); ?>><?php esc_html_e( 'Service', 'ai-customer-experience' ); ?></option>
					<option value="product" <?php selected( $aicxa_f['role'], 'product' ); ?>><?php esc_html_e( 'Product', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
		</div>
		<div class="aicxa-filters__row">
			<label><span class="screen-reader-text"><?php esc_html_e( 'Date field', 'ai-customer-experience' ); ?></span>
				<select name="date_field">
					<option value="last_indexed" <?php selected( $aicxa_f['date_field'], 'last_indexed' ); ?>><?php esc_html_e( 'Last indexed', 'ai-customer-experience' ); ?></option>
					<option value="source_modified" <?php selected( $aicxa_f['date_field'], 'source_modified' ); ?>><?php esc_html_e( 'Last modified', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><?php esc_html_e( 'from', 'ai-customer-experience' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $aicxa_f['date_from'] ); ?>"></label>
			<label><?php esc_html_e( 'to', 'ai-customer-experience' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $aicxa_f['date_to'] ); ?>"></label>
			<?php if ( 20 !== $aicxa_per_page ) : ?>
				<input type="hidden" name="per_page" value="<?php echo esc_attr( $aicxa_per_page ); ?>">
			<?php endif; ?>
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $aicxa_f['orderby'] ); ?>">
			<input type="hidden" name="order" value="<?php echo esc_attr( $aicxa_f['order'] ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Apply filters', 'ai-customer-experience' ); ?></button>
		</div>
	</form>

	<?php if ( 0 === $aicxa_result['total'] ) : ?>
		<div class="aicxa-empty">
			<?php echo wp_kses( AICXA_Admin::icon( 'book' ), AICXA_Admin::svg_kses() ); ?>
			<?php if ( $aicxa_active ) : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No records match these filters', 'ai-customer-experience' ); ?></p>
			<?php else : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'The knowledge base is empty', 'ai-customer-experience' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-scanner' ) ); ?>"><?php esc_html_e( 'Scan your website', 'ai-customer-experience' ); ?></a></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-aicxa-kb-bulk>
			<input type="hidden" name="action" value="aicxa_kb_bulk">
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $aicxa_here ); ?>">
			<?php wp_nonce_field( 'aicxa_kb_bulk' ); ?>
			<?php foreach ( $aicxa_f as $aicxa_key => $aicxa_value ) : ?>
				<input type="hidden" name="filters[<?php echo esc_attr( $aicxa_key ); ?>]" value="<?php echo esc_attr( $aicxa_value ); ?>">
			<?php endforeach; ?>
			<div class="aicxa-bulk">
				<label class="screen-reader-text" for="aicxa-kb-bulk-action"><?php esc_html_e( 'Bulk action', 'ai-customer-experience' ); ?></label>
				<select id="aicxa-kb-bulk-action" name="bulk_action">
					<option value=""><?php esc_html_e( 'Bulk actions', 'ai-customer-experience' ); ?></option>
					<option value="include"><?php esc_html_e( 'Include', 'ai-customer-experience' ); ?></option>
					<option value="exclude"><?php esc_html_e( 'Exclude', 'ai-customer-experience' ); ?></option>
					<option value="reindex"><?php esc_html_e( 'Reindex', 'ai-customer-experience' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete knowledge-base record', 'ai-customer-experience' ); ?></option>
				</select>
				<label class="aicxa-bulk__all">
					<input type="checkbox" name="select_all_matching" value="1" data-aicxa-select-all-matching>
					<?php
					/* translators: %s: number of records. */
					echo esc_html( sprintf( __( 'Apply to all %s matching records', 'ai-customer-experience' ), number_format_i18n( $aicxa_result['total'] ) ) );
					?>
				</label>
				<button type="submit" class="button" data-aicxa-kb-apply><?php esc_html_e( 'Apply', 'ai-customer-experience' ); ?></button>
			</div>

			<?php
			$aicxa_answer_types = array();
			foreach ( (array) AICXA_Settings::get( 'answer_post_types', array() ) as $aicxa_type ) {
				$aicxa_answer_types[] = isset( $aicxa_types[ $aicxa_type ] ) ? $aicxa_types[ $aicxa_type ] : $aicxa_type;
			}
			?>
			<p class="aicxa-kb-answers" data-aicxa-answer-count="<?php echo esc_attr( AICXA_Knowledge_Base::answer_count() ); ?>">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of records, 2: content type names. */
						__( '%1$s records are used in chat answers (published, included, indexed). Content types used in answers: %2$s.', 'ai-customer-experience' ),
						number_format_i18n( AICXA_Knowledge_Base::answer_count() ),
						$aicxa_answer_types ? implode( ', ', $aicxa_answer_types ) : __( 'none', 'ai-customer-experience' )
					)
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=scanner' ) ); ?>"><?php esc_html_e( 'Change', 'ai-customer-experience' ); ?></a>
			</p>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table aicxa-table--items aicxa-table--kb">
					<thead>
						<tr>
							<td class="aicxa-col-check"><input type="checkbox" data-aicxa-kb-check-all aria-label="<?php esc_attr_e( 'Select all on this page', 'ai-customer-experience' ); ?>"></td>
							<th scope="col"><?php echo $aicxa_sort_link( 'title', __( 'Title', 'ai-customer-experience' ), $aicxa_f, $aicxa_base ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'ai-customer-experience' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'ID', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Included', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php echo $aicxa_sort_link( 'source_modified', __( 'Last modified', 'ai-customer-experience' ), $aicxa_f, $aicxa_base ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></th>
							<th scope="col"><?php echo $aicxa_sort_link( 'last_indexed', __( 'Last indexed', 'ai-customer-experience' ), $aicxa_f, $aicxa_base ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ai-customer-experience' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aicxa_result['items'] as $aicxa_item ) : ?>
							<?php
							$aicxa_title = '' !== (string) $aicxa_item->manual_title ? $aicxa_item->manual_title : $aicxa_item->title;
							$aicxa_view  = add_query_arg( 'record', $aicxa_item->id, $aicxa_base );
							?>
							<tr data-aicxa-kb-row="<?php echo esc_attr( $aicxa_item->id ); ?>">
								<td class="aicxa-col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $aicxa_item->id ); ?>" data-aicxa-kb-check aria-label="<?php echo esc_attr( sprintf( /* translators: %s: title. */ __( 'Select %s', 'ai-customer-experience' ), $aicxa_title ) ); ?>"></td>
								<td class="aicxa-col-title">
									<a class="aicxa-kb-title" href="<?php echo esc_url( $aicxa_view ); ?>"><strong><?php echo esc_html( $aicxa_title ); ?></strong></a>
									<?php if ( (int) $aicxa_item->has_override ) : ?>
										<span class="aicxa-pill aicxa-pill--edited"><?php esc_html_e( 'Edited', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
									<?php if ( (int) $aicxa_item->needs_review ) : ?>
										<span class="aicxa-pill aicxa-pill--stale"><?php esc_html_e( 'Needs review', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
									<?php if ( $aicxa_item->source_url ) : ?>
										<a class="aicxa-url" href="<?php echo esc_url( $aicxa_item->source_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $aicxa_item->source_url ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'ai-customer-experience' ); ?></span></a>
									<?php endif; ?>
									<?php if ( '' !== (string) $aicxa_item->sku ) : ?>
										<span class="aicxa-muted aicxa-small"><?php echo esc_html( sprintf( /* translators: %s: SKU. */ __( 'SKU: %s', 'ai-customer-experience' ), $aicxa_item->sku ) ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( isset( $aicxa_types[ $aicxa_item->post_type ] ) ? $aicxa_types[ $aicxa_item->post_type ] : $aicxa_item->post_type ); ?>
									<?php if ( 'faq' === $aicxa_item->content_role ) : ?>
										<span class="aicxa-muted">· <?php esc_html_e( 'FAQ', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
									<?php if ( 'elementor' === $aicxa_item->extractor ) : ?>
										<br><span class="aicxa-muted aicxa-small"><?php esc_html_e( 'Elementor', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="num"><?php echo esc_html( $aicxa_item->post_id ); ?></td>
								<td>
									<span class="aicxa-pill aicxa-pill--<?php echo esc_attr( $aicxa_item->indexing_status ); ?>"><?php echo esc_html( isset( $aicxa_labels[ $aicxa_item->indexing_status ] ) ? $aicxa_labels[ $aicxa_item->indexing_status ] : $aicxa_item->indexing_status ); ?></span>
									<?php if ( 'publish' !== $aicxa_item->source_status ) : ?>
										<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( isset( $aicxa_source_statuses[ $aicxa_item->source_status ] ) ? $aicxa_source_statuses[ $aicxa_item->source_status ] : $aicxa_item->source_status ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( (int) $aicxa_item->is_excluded ) : ?>
										<span class="aicxa-pill aicxa-pill--excluded"><?php esc_html_e( 'Excluded', 'ai-customer-experience' ); ?></span>
									<?php else : ?>
										<span class="aicxa-included"><?php esc_html_e( 'Included', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
									<?php list( $aicxa_used, $aicxa_used_why ) = AICXA_Knowledge_Base::answer_status( $aicxa_item ); ?>
									<br><span class="aicxa-small <?php echo $aicxa_used ? 'aicxa-answers-yes' : 'aicxa-muted'; ?>" data-aicxa-answers="<?php echo $aicxa_used ? '1' : '0'; ?>" title="<?php echo esc_attr( $aicxa_used_why ); ?>"><?php echo $aicxa_used ? esc_html__( 'Used in chat answers', 'ai-customer-experience' ) : esc_html__( 'Not used in answers', 'ai-customer-experience' ); ?></span>
								</td>
								<td><?php echo esc_html( $aicxa_item->source_modified ? AICXA_Admin::format_datetime( $aicxa_item->source_modified ) : '—' ); ?></td>
								<td><?php echo esc_html( $aicxa_item->last_indexed ? AICXA_Admin::format_datetime( $aicxa_item->last_indexed ) : '—' ); ?></td>
								<td class="aicxa-col-actions">
									<a href="<?php echo esc_url( $aicxa_view ); ?>"><?php esc_html_e( 'View / edit', 'ai-customer-experience' ); ?></a>
									<?php if ( (int) $aicxa_item->is_excluded ) : ?>
										<a href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'include', $aicxa_item->id, $aicxa_here ) ); ?>"><?php esc_html_e( 'Restore', 'ai-customer-experience' ); ?></a>
									<?php else : ?>
										<a href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'reindex', $aicxa_item->id, $aicxa_here ) ); ?>"><?php esc_html_e( 'Reindex', 'ai-customer-experience' ); ?></a>
										<a href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'exclude', $aicxa_item->id, $aicxa_here ) ); ?>" data-aicxa-confirm="<?php esc_attr_e( 'Exclude this record? Its data and manual edits are kept, but it will not be used until you restore it. The WordPress content is not changed.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Exclude', 'ai-customer-experience' ); ?></a>
									<?php endif; ?>
									<a class="aicxa-link-danger" href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'delete', $aicxa_item->id, $aicxa_here ) ); ?>" data-aicxa-confirm="<?php esc_attr_e( 'Delete this knowledge-base record, including any manual edits? The WordPress content is not changed. If the content is still published, the next scan adds it back; use Exclude to keep it out permanently.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete', 'ai-customer-experience' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</form>

		<div class="aicxa-list-foot">
			<?php if ( $aicxa_pages > 1 ) : ?>
				<nav class="aicxa-pagination" aria-label="<?php esc_attr_e( 'Pagination', 'ai-customer-experience' ); ?>">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', $aicxa_here ),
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
			<form method="get" class="aicxa-per-page">
				<?php foreach ( array_filter( $aicxa_f ) as $aicxa_key => $aicxa_value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $aicxa_key ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>">
				<?php endforeach; ?>
				<input type="hidden" name="page" value="aicxa-knowledge">
				<label><?php esc_html_e( 'Per page', 'ai-customer-experience' ); ?>
					<select name="per_page" onchange="this.form.submit()">
						<?php foreach ( array( 20, 50, 100 ) as $aicxa_n ) : ?>
							<option value="<?php echo esc_attr( $aicxa_n ); ?>" <?php selected( $aicxa_per_page, $aicxa_n ); ?>><?php echo esc_html( $aicxa_n ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</form>
		</div>
	<?php endif; ?>
</section>
