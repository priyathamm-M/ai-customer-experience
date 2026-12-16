<?php
/**
 * Single knowledge-base record: details, product data, overrides editor.
 *
 * Expects $aicxa_record_id.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_row  = AICXA_Knowledge_Base::get( $aicxa_record_id );
$aicxa_base = admin_url( 'admin.php?page=aicxa-knowledge' );

if ( ! $aicxa_row ) {
	AICXA_Admin::notice( __( 'That record no longer exists.', 'ai-customer-experience' ), 'error' );
	printf( '<p><a href="%s">%s</a></p>', esc_url( $aicxa_base ), esc_html__( '← Back to the knowledge base', 'ai-customer-experience' ) );
	return;
}

$aicxa_here       = add_query_arg( 'record', $aicxa_row->id, $aicxa_base );
$aicxa_structured = AICXA_Knowledge_Base::structured( $aicxa_row );
$aicxa_manual     = AICXA_Knowledge_Base::manual_data( $aicxa_row );
$aicxa_eff        = AICXA_Knowledge_Base::effective( $aicxa_row );
$aicxa_chunks     = AICXA_Knowledge_Base::chunks( (int) $aicxa_row->id );
$aicxa_labels     = AICXA_Analytics::indexing_status_labels();
$aicxa_types      = AICXA_Settings::indexable_post_types();
$aicxa_product    = isset( $aicxa_structured['product'] ) ? $aicxa_structured['product'] : null;
$aicxa_editable_p = $aicxa_product && AICXA_Knowledge_Base::product_supports_overrides( $aicxa_structured );
$aicxa_over       = array_flip( $aicxa_eff['overrides'] );
$aicxa_editor     = $aicxa_row->manual_user_id ? get_userdata( (int) $aicxa_row->manual_user_id ) : null;

global $wpdb;
$aicxa_kt = AICXA_Database::table( 'knowledge' );
// retrievable_where() is a constant SQL condition; the record ID is prepared.
$aicxa_retrievable = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$aicxa_kt} k WHERE k.id = %d AND " . AICXA_Knowledge_Base::retrievable_where(), $aicxa_row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

list( $aicxa_in_answers, $aicxa_answer_why ) = AICXA_Knowledge_Base::answer_status( $aicxa_row );
if ( $aicxa_retrievable ) {
	$aicxa_why = __( 'Yes — included, published and indexed.', 'ai-customer-experience' );
} elseif ( (int) $aicxa_row->is_excluded ) {
	$aicxa_why = __( 'No — excluded by an administrator.', 'ai-customer-experience' );
} elseif ( 'publish' !== $aicxa_row->source_status ) {
	$aicxa_why = __( 'No — the source content is not public.', 'ai-customer-experience' ) . ( $aicxa_row->error_message ? ' ' . $aicxa_row->error_message : '' );
} else {
	$aicxa_why = __( 'No — not indexed yet.', 'ai-customer-experience' );
}

/**
 * Renders a value, or an explicit "not available" explanation.
 *
 * @param mixed  $value  Value.
 * @param string $reason Explanation when empty.
 * @return void
 */
$aicxa_val = function ( $value, $reason ) {
	if ( is_array( $value ) ) {
		$value = implode( ', ', array_map( 'strval', $value ) );
	}
	if ( null === $value || '' === (string) $value ) {
		printf( '<span class="aicxa-unavailable">%s</span>', esc_html( $reason ) );
	} else {
		echo esc_html( (string) $value );
	}
};

$aicxa_v1_reason = __( 'Not captured: this record was indexed by plugin 0.2.0, which did not store this field. Reindex the record to capture it.', 'ai-customer-experience' );
$aicxa_is_v2     = $aicxa_product && isset( $aicxa_product['data_version'] ) && (int) $aicxa_product['data_version'] >= 2;
$aicxa_no_prices = $aicxa_product && isset( $aicxa_product['prices_indexed'] ) && ! $aicxa_product['prices_indexed'];
$aicxa_price_why = function ( $empty_reason ) use ( $aicxa_is_v2, $aicxa_no_prices, $aicxa_v1_reason ) {
	if ( $aicxa_no_prices ) {
		return __( 'Not stored: price indexing is turned off in Settings → Content Scanner.', 'ai-customer-experience' );
	}
	return $aicxa_is_v2 ? $empty_reason : $aicxa_v1_reason;
};
?>

<p class="aicxa-breadcrumb"><a href="<?php echo esc_url( $aicxa_base ); ?>"><?php esc_html_e( '← Knowledge base', 'ai-customer-experience' ); ?></a></p>

<section class="aicxa-card aicxa-kb-head">
	<div class="aicxa-kb-head__title">
		<h3 data-aicxa-record-title><?php echo esc_html( $aicxa_eff['title'] ); ?></h3>
		<div class="aicxa-kb-badges">
			<span class="aicxa-pill aicxa-pill--<?php echo esc_attr( $aicxa_row->indexing_status ); ?>"><?php echo esc_html( isset( $aicxa_labels[ $aicxa_row->indexing_status ] ) ? $aicxa_labels[ $aicxa_row->indexing_status ] : $aicxa_row->indexing_status ); ?></span>
			<?php if ( (int) $aicxa_row->is_excluded ) : ?>
				<span class="aicxa-pill aicxa-pill--excluded" data-aicxa-badge="excluded"><?php esc_html_e( 'Excluded', 'ai-customer-experience' ); ?></span>
			<?php else : ?>
				<span class="aicxa-pill aicxa-pill--indexed" data-aicxa-badge="included"><?php esc_html_e( 'Included', 'ai-customer-experience' ); ?></span>
			<?php endif; ?>
			<?php if ( $aicxa_eff['has_override'] ) : ?>
				<span class="aicxa-pill aicxa-pill--edited" data-aicxa-badge="edited"><?php esc_html_e( 'Manually edited', 'ai-customer-experience' ); ?></span>
			<?php endif; ?>
		</div>
	</div>
	<div class="aicxa-actions">
		<?php if ( $aicxa_row->source_url ) : ?>
			<a class="button" href="<?php echo esc_url( $aicxa_row->source_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'ai-customer-experience' ); ?></a>
		<?php endif; ?>
		<?php if ( get_post( (int) $aicxa_row->post_id ) && current_user_can( 'edit_post', (int) $aicxa_row->post_id ) ) : ?>
			<a class="button" href="<?php echo esc_url( get_edit_post_link( (int) $aicxa_row->post_id ) ); ?>"><?php esc_html_e( 'Edit in WordPress', 'ai-customer-experience' ); ?></a>
		<?php endif; ?>
		<?php if ( (int) $aicxa_row->is_excluded ) : ?>
			<a class="button button-primary" href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'include', $aicxa_row->id, $aicxa_here ) ); ?>" data-aicxa-record-action="include"><?php esc_html_e( 'Restore (include)', 'ai-customer-experience' ); ?></a>
		<?php else : ?>
			<a class="button" href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'reindex', $aicxa_row->id, $aicxa_here ) ); ?>" data-aicxa-record-action="reindex"><?php esc_html_e( 'Reindex', 'ai-customer-experience' ); ?></a>
			<a class="button" href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'exclude', $aicxa_row->id, $aicxa_here ) ); ?>" data-aicxa-record-action="exclude" data-aicxa-confirm="<?php esc_attr_e( 'Exclude this record? Its data and manual edits are kept, but it will not be used until you restore it. The WordPress content is not changed.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Exclude', 'ai-customer-experience' ); ?></a>
		<?php endif; ?>
		<a class="button aicxa-button-danger" href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'delete', $aicxa_row->id, $aicxa_here ) ); ?>" data-aicxa-record-action="delete" data-aicxa-confirm="<?php esc_attr_e( 'Delete this knowledge-base record, including any manual edits? The WordPress content is not changed. If the content is still published, the next scan adds it back; use Exclude to keep it out permanently.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete record', 'ai-customer-experience' ); ?></a>
	</div>
</section>

<?php if ( $aicxa_eff['needs_review'] ) : ?>
	<div class="aicxa-notice aicxa-notice--warning" role="status" data-aicxa-needs-review>
		<p>
			<?php esc_html_e( 'The source content changed after this record was edited. Your edits are still in use. Compare them with the new scanner text below, then keep them or restore the original.', 'ai-customer-experience' ); ?>
			<a href="<?php echo esc_url( AICXA_Admin_Knowledge::action_url( 'acknowledge', $aicxa_row->id, $aicxa_here ) ); ?>"><?php esc_html_e( 'Keep my edits (mark reviewed)', 'ai-customer-experience' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<div class="aicxa-grid aicxa-grid--two aicxa-kb-cols">
	<section class="aicxa-card">
		<header class="aicxa-card__head"><h3><?php esc_html_e( 'Record', 'ai-customer-experience' ); ?></h3></header>
		<dl class="aicxa-deflist" data-aicxa-record-meta>
			<dt><?php esc_html_e( 'Content type', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( isset( $aicxa_types[ $aicxa_row->post_type ] ) ? $aicxa_types[ $aicxa_row->post_type ] : $aicxa_row->post_type ); ?> <code><?php echo esc_html( $aicxa_row->post_type ); ?></code></dd>
			<dt><?php esc_html_e( 'WordPress ID', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( $aicxa_row->post_id ); ?></dd>
			<dt><?php esc_html_e( 'URL', 'ai-customer-experience' ); ?></dt>
			<dd>
			<?php
			if ( $aicxa_row->source_url ) :
				?>
				<a href="<?php echo esc_url( $aicxa_row->source_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $aicxa_row->source_url ); ?></a>
				<?php
else :
	?>
				—<?php endif; ?></dd>
			<dt><?php esc_html_e( 'Source status', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( $aicxa_row->source_status ); ?></dd>
			<dt><?php esc_html_e( 'Indexing status', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( isset( $aicxa_labels[ $aicxa_row->indexing_status ] ) ? $aicxa_labels[ $aicxa_row->indexing_status ] : $aicxa_row->indexing_status ); ?><?php echo $aicxa_row->error_message ? ' — ' . esc_html( $aicxa_row->error_message ) : ''; ?></dd>
			<dt><?php esc_html_e( 'Extracted by', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( $aicxa_row->extractor ? $aicxa_row->extractor : '—' ); ?><?php echo $aicxa_row->content_role ? ' · ' . esc_html( $aicxa_row->content_role ) : ''; ?></dd>
			<dt><?php esc_html_e( 'Words / chunks', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( number_format_i18n( (int) $aicxa_row->word_count ) . ' / ' . number_format_i18n( count( $aicxa_chunks ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Last modified', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( $aicxa_row->source_modified ? AICXA_Admin::format_datetime( $aicxa_row->source_modified ) : '—' ); ?></dd>
			<dt><?php esc_html_e( 'Last indexed', 'ai-customer-experience' ); ?></dt>
			<dd><?php echo esc_html( $aicxa_row->last_indexed ? AICXA_Admin::format_datetime( $aicxa_row->last_indexed ) : '—' ); ?></dd>
			<dt><?php esc_html_e( 'Manual edits', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-overrides>
				<?php
				if ( $aicxa_eff['has_override'] ) {
					echo esc_html(
						sprintf(
							/* translators: 1: list of fields, 2: user, 3: date. */
							__( '%1$s — by %2$s on %3$s', 'ai-customer-experience' ),
							implode( ', ', $aicxa_eff['overrides'] ),
							$aicxa_editor ? $aicxa_editor->display_name : __( 'unknown user', 'ai-customer-experience' ),
							AICXA_Admin::format_datetime( $aicxa_row->manual_updated_at )
						)
					);
				} else {
					esc_html_e( 'None — scanner content is used.', 'ai-customer-experience' );
				}
				?>
			</dd>
			<dt><?php esc_html_e( 'Eligible for visitor-facing use', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-retrievable="<?php echo $aicxa_retrievable ? '1' : '0'; ?>"><?php echo esc_html( $aicxa_why ); ?></dd>
			<dt><?php esc_html_e( 'Chat answers', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-answers="<?php echo $aicxa_in_answers ? '1' : '0'; ?>"><?php echo esc_html( $aicxa_answer_why ); ?></dd>
			<?php
			$aicxa_pii_rows = array();
			if ( AICXA_Search_Index::tables_installed() ) {
				$aicxa_si       = AICXA_Database::table( 'search_index' );
				$aicxa_pii_rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT s.chunk_id, s.pii_flag, s.pii_reason, c.heading_path, c.chunk_index, c.chunk_hash FROM {$aicxa_si} s INNER JOIN {$aicxa_kt}_chunks c ON c.id = s.chunk_id WHERE s.knowledge_id = %d AND s.pii_flag > 0 ORDER BY c.chunk_index", $aicxa_row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			}
			$aicxa_approvals = AICXA_Pii::approvals();
			?>
			<?php if ( $aicxa_pii_rows ) : ?>
				<dt><?php esc_html_e( 'Possible personal information', 'ai-customer-experience' ); ?></dt>
				<dd data-aicxa-pii="<?php echo esc_attr( count( $aicxa_pii_rows ) ); ?>">
					<ul class="aicxa-list">
						<?php foreach ( $aicxa_pii_rows as $aicxa_p ) : ?>
							<li>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: passage number, 2: heading, 3: what was found. */
										__( 'Passage %1$d (%2$s): %3$s.', 'ai-customer-experience' ),
										(int) $aicxa_p->chunk_index + 1,
										'' !== (string) $aicxa_p->heading_path ? $aicxa_p->heading_path : __( 'no heading', 'ai-customer-experience' ),
										implode(
											', ',
											array_map(
												function ( $r ) {
													$l = AICXA_Pii::labels();
													return $l[ $r ] ?? $r;
												},
												array_filter( explode( ',', (string) $aicxa_p->pii_reason ) )
											)
										)
									)
								);
								echo ' ';
								if ( 2 === (int) $aicxa_p->pii_flag ) {
									$aicxa_ap   = isset( $aicxa_approvals[ $aicxa_p->chunk_hash ] ) ? $aicxa_approvals[ $aicxa_p->chunk_hash ] : null;
									$aicxa_user = $aicxa_ap ? get_userdata( (int) $aicxa_ap['user'] ) : null;
									echo esc_html(
										$aicxa_ap
											/* translators: 1: user, 2: date. */
											? sprintf( __( 'Approved for chat answers by %1$s on %2$s.', 'ai-customer-experience' ), $aicxa_user ? $aicxa_user->display_name : __( 'unknown user', 'ai-customer-experience' ), AICXA_Admin::format_datetime( gmdate( 'Y-m-d H:i:s', (int) $aicxa_ap['time'] ) ) )
											: __( 'Approved for chat answers.', 'ai-customer-experience' )
									);
									AICXA_Admin_Search::button(
										'aicxa_pii_approval',
										__( 'Revoke approval', 'ai-customer-experience' ),
										array(
											'chunk'  => (int) $aicxa_p->chunk_id,
											'record' => (int) $aicxa_row->id,
										)
									);
								} else {
									esc_html_e( 'Kept out of chat answers.', 'ai-customer-experience' );
									AICXA_Admin_Search::button(
										'aicxa_pii_approval',
										__( 'Approve', 'ai-customer-experience' ),
										array(
											'chunk'   => (int) $aicxa_p->chunk_id,
											'approve' => 1,
											'record'  => (int) $aicxa_row->id,
										)
									);
								}
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				</dd>
			<?php endif; ?>
		</dl>
	</section>

	<section class="aicxa-card">
		<header class="aicxa-card__head"><h3><?php esc_html_e( 'Headings and FAQ', 'ai-customer-experience' ); ?></h3></header>
		<?php $aicxa_headings = isset( $aicxa_structured['headings'] ) ? (array) $aicxa_structured['headings'] : array(); ?>
		<?php if ( $aicxa_headings ) : ?>
			<ul class="aicxa-headings">
				<?php foreach ( $aicxa_headings as $aicxa_h ) : ?>
					<li class="aicxa-headings__h<?php echo esc_attr( (int) $aicxa_h['level'] ); ?>"><?php echo esc_html( $aicxa_h['text'] ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'No headings found.', 'ai-customer-experience' ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $aicxa_structured['faq'] ) ) : ?>
			<h4><?php echo esc_html( sprintf( /* translators: %d: count. */ __( 'FAQ (%d)', 'ai-customer-experience' ), count( $aicxa_structured['faq'] ) ) ); ?></h4>
			<dl class="aicxa-faq">
				<?php foreach ( $aicxa_structured['faq'] as $aicxa_pair ) : ?>
					<dt><?php echo esc_html( $aicxa_pair['q'] ); ?></dt>
					<dd><?php echo esc_html( $aicxa_pair['a'] ); ?></dd>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>
	</section>
</div>

<?php if ( $aicxa_product ) : ?>
	<?php $aicxa_p = $aicxa_eff['product']; ?>
	<section class="aicxa-card" data-aicxa-product>
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Product information', 'ai-customer-experience' ); ?></h3>
			<?php if ( ! $aicxa_is_v2 ) : ?>
				<span class="aicxa-pill aicxa-pill--stale"><?php esc_html_e( 'Indexed by 0.2.0 — reindex for full product data', 'ai-customer-experience' ); ?></span>
			<?php endif; ?>
		</header>
		<dl class="aicxa-deflist aicxa-product-facts">
			<dt><?php esc_html_e( 'Product name', 'ai-customer-experience' ); ?></dt>
			<dd><?php $aicxa_val( isset( $aicxa_p['name'] ) ? $aicxa_p['name'] : '', __( 'Not available', 'ai-customer-experience' ) ); ?></dd>
			<dt><?php esc_html_e( 'Product type', 'ai-customer-experience' ); ?></dt>
			<dd><?php $aicxa_val( isset( $aicxa_p['type'] ) ? $aicxa_p['type'] : '', __( 'Not available', 'ai-customer-experience' ) ); ?></dd>
			<dt><?php esc_html_e( 'Product URL', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="permalink">
				<?php if ( ! empty( $aicxa_p['permalink'] ) ) : ?>
					<a href="<?php echo esc_url( $aicxa_p['permalink'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $aicxa_p['permalink'] ); ?></a>
				<?php else : ?>
					<?php $aicxa_val( '', $aicxa_is_v2 ? __( 'Not available', 'ai-customer-experience' ) : $aicxa_v1_reason ); ?>
				<?php endif; ?>
			</dd>
			<dt><?php esc_html_e( 'Product images', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="images">
				<?php if ( ! empty( $aicxa_p['images'] ) ) : ?>
					<ul class="aicxa-images">
						<?php foreach ( $aicxa_p['images'] as $aicxa_img ) : ?>
							<li><img src="<?php echo esc_url( $aicxa_img['url'] ); ?>" alt="<?php echo esc_attr( $aicxa_img['alt'] ); ?>" width="40" height="40" loading="lazy"> <a href="<?php echo esc_url( $aicxa_img['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $aicxa_img['url'] ); ?></a> <span class="aicxa-muted">(<?php echo esc_html( $aicxa_img['role'] ); ?>)</span></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<?php $aicxa_val( '', $aicxa_is_v2 ? __( 'No product image is set in WooCommerce.', 'ai-customer-experience' ) : $aicxa_v1_reason ); ?>
				<?php endif; ?>
			</dd>
			<dt><?php esc_html_e( 'SKU', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="sku"><?php $aicxa_val( isset( $aicxa_p['sku'] ) ? $aicxa_p['sku'] : '', __( 'No SKU is set in WooCommerce.', 'ai-customer-experience' ) ); ?><?php echo isset( $aicxa_over['product:sku'] ) ? ' <span class="aicxa-pill aicxa-pill--edited">' . esc_html__( 'Edited', 'ai-customer-experience' ) . '</span>' : ''; ?></dd>
			<dt><?php esc_html_e( 'Current price', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="price"><?php $aicxa_val( isset( $aicxa_p['price'] ) && '' !== $aicxa_p['price'] ? $aicxa_p['price'] . ' ' . ( isset( $aicxa_p['currency'] ) ? $aicxa_p['currency'] : '' ) : '', $aicxa_price_why( __( 'No price is set in WooCommerce.', 'ai-customer-experience' ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Regular price', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="regular_price"><?php $aicxa_val( isset( $aicxa_p['regular_price'] ) ? $aicxa_p['regular_price'] : '', $aicxa_price_why( 'variable' === ( isset( $aicxa_p['type'] ) ? $aicxa_p['type'] : '' ) ? __( 'Set per variation (see below).', 'ai-customer-experience' ) : __( 'No regular price is set.', 'ai-customer-experience' ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Sale price', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="sale_price"><?php $aicxa_val( isset( $aicxa_p['sale_price'] ) ? $aicxa_p['sale_price'] : '', $aicxa_price_why( __( 'Not on sale.', 'ai-customer-experience' ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Price as shown', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="price_text"><?php $aicxa_val( isset( $aicxa_p['price_text'] ) ? $aicxa_p['price_text'] : '', $aicxa_price_why( __( 'No price is set in WooCommerce.', 'ai-customer-experience' ) ) ); ?><?php echo isset( $aicxa_over['product:price_text'] ) ? ' <span class="aicxa-pill aicxa-pill--edited">' . esc_html__( 'Edited', 'ai-customer-experience' ) . '</span>' : ''; ?></dd>
			<dt><?php esc_html_e( 'Stock status', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="stock_status">
				<?php
				$aicxa_stock_labels = AICXA_Product_Facts::stock_labels();
				$aicxa_val( isset( $aicxa_p['stock_status'], $aicxa_stock_labels[ $aicxa_p['stock_status'] ] ) ? $aicxa_stock_labels[ $aicxa_p['stock_status'] ] : '', __( 'Not available', 'ai-customer-experience' ) );
				if ( isset( $aicxa_p['stock_quantity'] ) && null !== $aicxa_p['stock_quantity'] ) {
					echo esc_html( ' (' . sprintf( /* translators: %d: quantity. */ __( '%d in stock', 'ai-customer-experience' ), (int) $aicxa_p['stock_quantity'] ) . ')' );
				}
				echo isset( $aicxa_over['product:stock_status'] ) ? ' <span class="aicxa-pill aicxa-pill--edited">' . esc_html__( 'Edited', 'ai-customer-experience' ) . '</span>' : '';
				?>
			</dd>
			<dt><?php esc_html_e( 'Categories', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="categories"><?php $aicxa_val( isset( $aicxa_p['categories'] ) ? $aicxa_p['categories'] : array(), __( 'No categories assigned.', 'ai-customer-experience' ) ); ?></dd>
			<dt><?php esc_html_e( 'Tags', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="tags"><?php $aicxa_val( isset( $aicxa_p['tags'] ) ? $aicxa_p['tags'] : array(), __( 'No tags assigned.', 'ai-customer-experience' ) ); ?></dd>
			<dt><?php esc_html_e( 'Attributes', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="attributes">
				<?php
				$aicxa_attrs = array();
				foreach ( (array) ( isset( $aicxa_p['attributes'] ) ? $aicxa_p['attributes'] : array() ) as $aicxa_l => $aicxa_vs ) {
					$aicxa_attrs[] = $aicxa_l . ': ' . implode( ', ', (array) $aicxa_vs );
				}
				$aicxa_val( implode( ' · ', $aicxa_attrs ), __( 'No visible attributes.', 'ai-customer-experience' ) );
				?>
			</dd>
			<dt><?php esc_html_e( 'Short description', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="short_description"><?php $aicxa_val( isset( $aicxa_p['short_description'] ) ? $aicxa_p['short_description'] : '', $aicxa_is_v2 ? __( 'No short description.', 'ai-customer-experience' ) : $aicxa_v1_reason ); ?><?php echo isset( $aicxa_over['product:short_description'] ) ? ' <span class="aicxa-pill aicxa-pill--edited">' . esc_html__( 'Edited', 'ai-customer-experience' ) . '</span>' : ''; ?></dd>
			<dt><?php esc_html_e( 'Description', 'ai-customer-experience' ); ?></dt>
			<dd data-aicxa-field="description"><?php $aicxa_val( isset( $aicxa_p['description'] ) ? wp_trim_words( $aicxa_p['description'], 60 ) : '', $aicxa_is_v2 ? __( 'No description.', 'ai-customer-experience' ) : $aicxa_v1_reason ); ?></dd>
		</dl>

		<h4><?php esc_html_e( 'Variations', 'ai-customer-experience' ); ?></h4>
		<?php if ( ! $aicxa_is_v2 ) : ?>
			<p><?php $aicxa_val( '', $aicxa_v1_reason ); ?></p>
		<?php elseif ( 'variable' !== $aicxa_p['type'] ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'Not applicable: this is not a variable product.', 'ai-customer-experience' ); ?></p>
		<?php elseif ( empty( $aicxa_p['variations'] ) ) : ?>
			<p><?php $aicxa_val( '', __( 'This variable product has no enabled variations.', 'ai-customer-experience' ) ); ?></p>
		<?php else : ?>
			<?php $aicxa_excl = isset( $aicxa_manual['excluded_variations'] ) ? array_map( 'intval', (array) $aicxa_manual['excluded_variations'] ) : array(); ?>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table aicxa-table--variations" data-aicxa-variations>
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'ID', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Attributes', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'SKU', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Price', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Regular', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sale', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Stock', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Image', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'In knowledge base', 'ai-customer-experience' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $aicxa_p['variations'] as $aicxa_v ) : ?>
							<?php
							$aicxa_attr_text = array();
							foreach ( (array) $aicxa_v['attributes'] as $aicxa_l => $aicxa_vv ) {
								$aicxa_attr_text[] = $aicxa_l . ': ' . $aicxa_vv;
							}
							?>
							<tr data-aicxa-variation="<?php echo esc_attr( $aicxa_v['id'] ); ?>">
								<td><?php echo esc_html( $aicxa_v['id'] ); ?></td>
								<td><?php echo esc_html( implode( ', ', $aicxa_attr_text ) ); ?></td>
								<td><?php $aicxa_val( $aicxa_v['sku'], '—' ); ?></td>
								<td><?php $aicxa_val( $aicxa_v['price_text'], $aicxa_no_prices ? __( 'Not stored', 'ai-customer-experience' ) : '—' ); ?></td>
								<td><?php $aicxa_val( $aicxa_v['regular_price'], '—' ); ?></td>
								<td><?php $aicxa_val( $aicxa_v['sale_price'], __( 'Not on sale', 'ai-customer-experience' ) ); ?></td>
								<td><?php echo esc_html( isset( $aicxa_stock_labels[ $aicxa_v['stock_status'] ] ) ? $aicxa_stock_labels[ $aicxa_v['stock_status'] ] : $aicxa_v['stock_status'] ); ?></td>
								<td>
								<?php
								if ( $aicxa_v['image_url'] ) :
									?>
									<a href="<?php echo esc_url( $aicxa_v['image_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Image', 'ai-customer-experience' ); ?></a>
									<?php
else :
	?>
									<span class="aicxa-muted"><?php esc_html_e( 'Uses product image', 'ai-customer-experience' ); ?></span><?php endif; ?></td>
								<td><?php echo in_array( (int) $aicxa_v['id'], $aicxa_excl, true ) ? '<span class="aicxa-pill aicxa-pill--excluded">' . esc_html__( 'Excluded', 'ai-customer-experience' ) . '</span>' : esc_html__( 'Included', 'ai-customer-experience' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( ! empty( $aicxa_p['disabled_variations'] ) ) : ?>
				<p class="aicxa-muted"><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( '%d disabled variation is not public and was not indexed.', '%d disabled variations are not public and were not indexed.', (int) $aicxa_p['disabled_variations'], 'ai-customer-experience' ), (int) $aicxa_p['disabled_variations'] ) ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>
<?php endif; ?>

<section class="aicxa-card" id="aicxa-edit">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Edit knowledge-base content', 'ai-customer-experience' ); ?></h3>
		<span class="aicxa-muted"><?php esc_html_e( 'Edits are stored separately from the scanner data and are kept when the content is reindexed. The WordPress content is not changed.', 'ai-customer-experience' ); ?></span>
	</header>
	<?php if ( $aicxa_product && ! $aicxa_editable_p ) : ?>
		<?php AICXA_Admin::notice( __( 'Product fields can be edited after this product is reindexed with the current plugin version (it was indexed by 0.2.0). Title and text can be edited now.', 'ai-customer-experience' ), 'info' ); ?>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aicxa-kb-edit" data-aicxa-kb-edit>
		<input type="hidden" name="action" value="aicxa_kb_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( $aicxa_row->id ); ?>">
		<input type="hidden" name="redirect_to" value="<?php echo esc_url( $aicxa_here ); ?>">
		<?php wp_nonce_field( 'aicxa_kb_save' ); ?>

		<div class="aicxa-field">
			<div class="aicxa-field__label">
				<label class="aicxa-field__title" for="aicxa-kb-title"><?php esc_html_e( 'Title', 'ai-customer-experience' ); ?></label>
				<?php if ( isset( $aicxa_over['title'] ) ) : ?>
					<span class="aicxa-pill aicxa-pill--edited"><?php esc_html_e( 'Edited', 'ai-customer-experience' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="aicxa-field__control">
				<input type="text" id="aicxa-kb-title" name="kb_title" class="large-text" value="<?php echo esc_attr( $aicxa_eff['title'] ); ?>">
				<p class="aicxa-field__desc"><?php esc_html_e( 'Scanner title:', 'ai-customer-experience' ); ?> <em><?php echo esc_html( $aicxa_row->title ); ?></em>
					<?php if ( isset( $aicxa_over['title'] ) ) : ?>
						<button type="submit" name="restore" value="title" class="button-link"><?php esc_html_e( 'Restore original title', 'ai-customer-experience' ); ?></button>
					<?php endif; ?>
				</p>
			</div>
		</div>

		<?php if ( $aicxa_editable_p ) : ?>
			<?php foreach ( AICXA_Product_Facts::overridable_fields() as $aicxa_key => $aicxa_label ) : ?>
				<?php
				$aicxa_orig = isset( $aicxa_product[ $aicxa_key ] ) ? (string) $aicxa_product[ $aicxa_key ] : '';
				$aicxa_cur  = isset( $aicxa_eff['product'][ $aicxa_key ] ) ? (string) $aicxa_eff['product'][ $aicxa_key ] : '';
				$aicxa_fid  = 'aicxa-kb-p-' . str_replace( '_', '-', $aicxa_key );
				?>
				<div class="aicxa-field">
					<div class="aicxa-field__label">
						<label class="aicxa-field__title" for="<?php echo esc_attr( $aicxa_fid ); ?>"><?php echo esc_html( $aicxa_label ); ?></label>
						<?php if ( isset( $aicxa_over[ 'product:' . $aicxa_key ] ) ) : ?>
							<span class="aicxa-pill aicxa-pill--edited"><?php esc_html_e( 'Edited', 'ai-customer-experience' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="aicxa-field__control">
						<?php if ( 'stock_status' === $aicxa_key ) : ?>
							<select id="<?php echo esc_attr( $aicxa_fid ); ?>" name="kb_product[stock_status]">
								<?php foreach ( AICXA_Product_Facts::stock_labels() as $aicxa_sk => $aicxa_sl ) : ?>
									<option value="<?php echo esc_attr( $aicxa_sk ); ?>" <?php selected( $aicxa_cur, $aicxa_sk ); ?>><?php echo esc_html( $aicxa_sl ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php elseif ( 'short_description' === $aicxa_key ) : ?>
							<textarea id="<?php echo esc_attr( $aicxa_fid ); ?>" name="kb_product[short_description]" rows="3" class="large-text"><?php echo esc_textarea( $aicxa_cur ); ?></textarea>
						<?php else : ?>
							<input type="text" id="<?php echo esc_attr( $aicxa_fid ); ?>" name="kb_product[<?php echo esc_attr( $aicxa_key ); ?>]" class="regular-text" value="<?php echo esc_attr( $aicxa_cur ); ?>">
						<?php endif; ?>
						<p class="aicxa-field__desc"><?php esc_html_e( 'Scanner value:', 'ai-customer-experience' ); ?> <em><?php echo esc_html( '' !== $aicxa_orig ? ( 'stock_status' === $aicxa_key && isset( AICXA_Product_Facts::stock_labels()[ $aicxa_orig ] ) ? AICXA_Product_Facts::stock_labels()[ $aicxa_orig ] : $aicxa_orig ) : __( '(empty)', 'ai-customer-experience' ) ); ?></em>
							<?php if ( isset( $aicxa_over[ 'product:' . $aicxa_key ] ) ) : ?>
								<button type="submit" name="restore" value="<?php echo esc_attr( 'product:' . $aicxa_key ); ?>" class="button-link"><?php esc_html_e( 'Restore original', 'ai-customer-experience' ); ?></button>
							<?php endif; ?>
						</p>
					</div>
				</div>
			<?php endforeach; ?>
			<?php if ( ! empty( $aicxa_product['variations'] ) ) : ?>
				<div class="aicxa-field">
					<div class="aicxa-field__label">
						<span class="aicxa-field__title"><?php esc_html_e( 'Variations to include', 'ai-customer-experience' ); ?></span>
						<?php if ( isset( $aicxa_over['variations'] ) ) : ?>
							<span class="aicxa-pill aicxa-pill--edited"><?php esc_html_e( 'Edited', 'ai-customer-experience' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="aicxa-field__control aicxa-checkgroup">
						<input type="hidden" name="kb_has_variations" value="1">
						<?php $aicxa_excl = isset( $aicxa_manual['excluded_variations'] ) ? array_map( 'intval', (array) $aicxa_manual['excluded_variations'] ) : array(); ?>
						<?php foreach ( $aicxa_product['variations'] as $aicxa_v ) : ?>
							<?php
							$aicxa_attr_text = array();
							foreach ( (array) $aicxa_v['attributes'] as $aicxa_l => $aicxa_vv ) {
								$aicxa_attr_text[] = $aicxa_l . ': ' . $aicxa_vv;
							}
							?>
							<input type="hidden" name="kb_variation_ids[]" value="<?php echo esc_attr( $aicxa_v['id'] ); ?>">
							<label><input type="checkbox" name="kb_variations_included[]" value="<?php echo esc_attr( $aicxa_v['id'] ); ?>" <?php checked( ! in_array( (int) $aicxa_v['id'], $aicxa_excl, true ) ); ?>> <?php echo esc_html( implode( ', ', $aicxa_attr_text ) . ( $aicxa_v['price_text'] ? ' — ' . $aicxa_v['price_text'] : '' ) ); ?></label>
						<?php endforeach; ?>
						<?php if ( isset( $aicxa_over['variations'] ) ) : ?>
							<button type="submit" name="restore" value="variations" class="button-link"><?php esc_html_e( 'Include all variations again', 'ai-customer-experience' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php
		$aicxa_text_is_body = $aicxa_editable_p;
		$aicxa_text_value   = null !== $aicxa_row->manual_content && '' !== $aicxa_row->manual_content ? $aicxa_row->manual_content : ( $aicxa_text_is_body ? (string) $aicxa_structured['body_text'] : (string) $aicxa_row->extracted_content );
		?>
		<div class="aicxa-field">
			<div class="aicxa-field__label">
				<label class="aicxa-field__title" for="aicxa-kb-content"><?php echo esc_html( $aicxa_text_is_body ? __( 'Description text', 'ai-customer-experience' ) : __( 'Extracted text', 'ai-customer-experience' ) ); ?></label>
				<?php if ( isset( $aicxa_over['content'] ) ) : ?>
					<span class="aicxa-pill aicxa-pill--edited"><?php esc_html_e( 'Edited', 'ai-customer-experience' ); ?></span>
				<?php endif; ?>
				<span class="aicxa-muted aicxa-small"><?php esc_html_e( 'Use "## " for headings and "- " for list items.', 'ai-customer-experience' ); ?></span>
			</div>
			<div class="aicxa-field__control">
				<textarea id="aicxa-kb-content" name="kb_content" rows="14" class="large-text code"><?php echo esc_textarea( $aicxa_text_value ); ?></textarea>
				<?php if ( $aicxa_text_is_body ) : ?>
					<p class="aicxa-field__desc"><?php esc_html_e( 'The product facts (price, stock, SKU, categories, attributes, variations) are added above this text automatically from the fields above.', 'ai-customer-experience' ); ?></p>
				<?php endif; ?>
				<?php if ( isset( $aicxa_over['content'] ) ) : ?>
					<p><button type="submit" name="restore" value="content" class="button-link"><?php esc_html_e( 'Restore original text', 'ai-customer-experience' ); ?></button></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="aicxa-form__actions">
			<button type="submit" class="button button-primary" data-aicxa-kb-save><?php esc_html_e( 'Save changes', 'ai-customer-experience' ); ?></button>
			<?php if ( $aicxa_eff['has_override'] ) : ?>
				<button type="submit" name="restore" value="all" class="button" data-aicxa-confirm="<?php esc_attr_e( 'Remove all manual edits and use the scanner content again?', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Restore all original content', 'ai-customer-experience' ); ?></button>
			<?php endif; ?>
		</div>
	</form>
</section>

<div class="aicxa-grid aicxa-grid--two aicxa-kb-cols">
	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Content in use', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php echo esc_html( $aicxa_eff['has_override'] ? __( 'Scanner content with your edits applied', 'ai-customer-experience' ) : __( 'Scanner content', 'ai-customer-experience' ) ); ?></span>
		</header>
		<pre class="aicxa-extracted" data-aicxa-effective><?php echo esc_html( '' !== $aicxa_eff['content'] ? $aicxa_eff['content'] : __( 'No text.', 'ai-customer-experience' ) ); ?></pre>
	</section>
	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Original scanner text', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php esc_html_e( 'Never changed by manual edits', 'ai-customer-experience' ); ?></span>
		</header>
		<pre class="aicxa-extracted" data-aicxa-original><?php echo esc_html( '' !== (string) $aicxa_row->extracted_content ? $aicxa_row->extracted_content : __( 'No text.', 'ai-customer-experience' ) ); ?></pre>
	</section>
</div>

<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php echo esc_html( sprintf( /* translators: %d: count. */ __( 'Chunks (%d)', 'ai-customer-experience' ), count( $aicxa_chunks ) ) ); ?></h3>
		<span class="aicxa-muted"><?php esc_html_e( 'Sections used by the chat\'s website search. Generated from the content in use.', 'ai-customer-experience' ); ?></span>
	</header>
	<?php if ( ! $aicxa_chunks ) : ?>
		<p class="aicxa-muted"><?php esc_html_e( 'No chunks: the record is unavailable, empty or not indexed yet.', 'ai-customer-experience' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $aicxa_chunks as $aicxa_c ) : ?>
		<div class="aicxa-chunk" data-aicxa-chunk-source="<?php echo esc_attr( $aicxa_c->chunk_source ); ?>">
			<div class="aicxa-chunk__head">#<?php echo esc_html( (int) $aicxa_c->chunk_index + 1 ); ?><?php echo $aicxa_c->heading_path ? ' · ' . esc_html( $aicxa_c->heading_path ) : ''; ?> · <?php echo esc_html( $aicxa_c->char_count ); ?> chars · <?php echo esc_html( 'manual' === $aicxa_c->chunk_source ? __( 'includes manual edits', 'ai-customer-experience' ) : __( 'scanner', 'ai-customer-experience' ) ); ?></div>
			<div class="aicxa-chunk__body"><?php echo esc_html( $aicxa_c->content ); ?></div>
		</div>
	<?php endforeach; ?>
</section>

<section class="aicxa-card">
	<details>
		<summary><strong><?php esc_html_e( 'Metadata (structured data stored by the scanner)', 'ai-customer-experience' ); ?></strong></summary>
		<pre class="aicxa-extracted"><?php echo esc_html( wp_json_encode( $aicxa_structured, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
	</details>
</section>
