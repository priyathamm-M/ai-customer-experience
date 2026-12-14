<?php
/**
 * Conversations: list and transcript view.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_conv_labels = AICXA_Conversations::status_labels();
$aicxa_lead_labels = AICXA_Analytics::lead_status_labels();
$aicxa_conv_id     = isset( $_GET['conversation'] ) ? absint( $_GET['conversation'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

/* ---------------------------------------------------------------------
 * Transcript.
 * ------------------------------------------------------------------- */
if ( $aicxa_conv_id ) :
	$aicxa_c = AICXA_Conversations::find( $aicxa_conv_id );
	if ( ! $aicxa_c ) {
		AICXA_Admin::notice( __( 'This conversation no longer exists.', 'ai-customer-experience' ), 'error' );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=aicxa-conversations' ) ) . '">' . esc_html__( '← All conversations', 'ai-customer-experience' ) . '</a></p>';
		return;
	}
	$aicxa_v        = AICXA_Visitors::find( (int) $aicxa_c->visitor_id );
	$aicxa_messages = AICXA_Conversations::messages( $aicxa_conv_id, 1000 );
	$aicxa_here     = admin_url( 'admin.php?page=aicxa-conversations&conversation=' . $aicxa_conv_id );
	$aicxa_sources  = array(
		'predefined'        => __( 'Predefined reply', 'ai-customer-experience' ),
		'knowledge'         => __( 'Website content (local search)', 'ai-customer-experience' ),
		'knowledge_partial' => __( 'Website content, partial (local search)', 'ai-customer-experience' ),
		'clarify'           => __( 'Asked to clarify', 'ai-customer-experience' ),
		'fallback'          => __( 'Default reply', 'ai-customer-experience' ),
		'contact'           => __( 'Contact request', 'ai-customer-experience' ),
		'greeting'          => __( 'Greeting', 'ai-customer-experience' ),
		'thanks'            => __( 'Thanks', 'ai-customer-experience' ),
	);
	$aicxa_actions  = array(
		'close'   => __( 'Close', 'ai-customer-experience' ),
		'reopen'  => __( 'Reopen', 'ai-customer-experience' ),
		'archive' => __( 'Archive', 'ai-customer-experience' ),
	);
	?>
	<p class="aicxa-breadcrumb"><a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-conversations' ) ); ?>"><?php esc_html_e( '← Conversations', 'ai-customer-experience' ); ?></a></p>

	<section class="aicxa-card aicxa-record-head">
		<div>
			<h3 class="aicxa-record-head__title">
				<?php
				/* translators: %s: visitor name. */
				echo esc_html( sprintf( __( 'Conversation with %s', 'ai-customer-experience' ), $aicxa_v ? AICXA_Visitors::display_name( $aicxa_v ) : __( 'a deleted visitor', 'ai-customer-experience' ) ) );
				?>
			</h3>
			<p class="aicxa-kb-badges">
				<span class="aicxa-pill aicxa-pill--conv-<?php echo esc_attr( $aicxa_c->status ); ?>"><?php echo esc_html( $aicxa_conv_labels[ $aicxa_c->status ] ?? $aicxa_c->status ); ?></span>
				<span class="aicxa-muted"><?php echo esc_html( sprintf( /* translators: 1: date, 2: number of messages. */ __( 'Started %1$s · %2$s messages', 'ai-customer-experience' ), AICXA_Admin::format_datetime( $aicxa_c->started_at ), number_format_i18n( (int) $aicxa_c->message_count ) ) ); ?></span>
			</p>
		</div>
		<div class="aicxa-actions">
			<?php foreach ( $aicxa_actions as $aicxa_task => $aicxa_label ) : ?>
				<?php
				if ( ( 'close' === $aicxa_task && 'closed' === $aicxa_c->status ) || ( 'reopen' === $aicxa_task && 'open' === $aicxa_c->status ) || ( 'archive' === $aicxa_task && 'archived' === $aicxa_c->status ) ) {
					continue;
				}
				?>
				<a class="button" href="
				<?php
				echo esc_url(
					AICXA_Admin_Crm::action_url(
						'aicxa_conversation_action',
						array(
							'id'   => $aicxa_conv_id,
							'task' => $aicxa_task,
						),
						$aicxa_here
					)
				);
				?>
										"><?php echo esc_html( $aicxa_label ); ?></a>
			<?php endforeach; ?>
			<?php if ( current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
				<a class="button aicxa-button-danger" href="
				<?php
				echo esc_url(
					AICXA_Admin_Crm::action_url(
						'aicxa_conversation_action',
						array(
							'id'   => $aicxa_conv_id,
							'task' => 'delete',
						),
						$aicxa_here
					)
				);
				?>
															" data-aicxa-confirm="<?php esc_attr_e( 'Delete this conversation and all its messages? This cannot be undone.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</div>
	</section>

	<div class="aicxa-conversation-layout">
		<section class="aicxa-card aicxa-transcript" aria-label="<?php esc_attr_e( 'Messages', 'ai-customer-experience' ); ?>">
			<?php if ( ! $aicxa_messages ) : ?>
				<p class="aicxa-muted"><?php esc_html_e( 'No messages.', 'ai-customer-experience' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $aicxa_messages as $aicxa_m ) : ?>
				<?php
				$aicxa_meta    = $aicxa_m->metadata ? json_decode( $aicxa_m->metadata, true ) : array();
				$aicxa_meta    = is_array( $aicxa_meta ) ? $aicxa_meta : array();
				$aicxa_visitor = 'visitor' === $aicxa_m->sender_type;
				?>
				<article class="aicxa-msg aicxa-msg--<?php echo esc_attr( $aicxa_visitor ? 'visitor' : 'bot' ); ?>">
					<header class="aicxa-msg__head">
						<strong><?php echo esc_html( $aicxa_visitor ? ( $aicxa_v ? AICXA_Visitors::display_name( $aicxa_v ) : __( 'Visitor', 'ai-customer-experience' ) ) : __( 'Automated reply', 'ai-customer-experience' ) ); ?></strong>
						<?php if ( ! $aicxa_visitor && ! empty( $aicxa_meta['source'] ) && isset( $aicxa_sources[ $aicxa_meta['source'] ] ) ) : ?>
							<span class="aicxa-pill aicxa-pill--neutral"><?php echo esc_html( $aicxa_sources[ $aicxa_meta['source'] ] ); ?></span>
						<?php endif; ?>
						<?php if ( 'contact' === $aicxa_m->message_type ) : ?>
							<span class="aicxa-pill aicxa-pill--lead-new"><?php esc_html_e( 'Contact form', 'ai-customer-experience' ); ?></span>
						<?php endif; ?>
						<?php /* phpcs:ignore PHPCompatibility.Extensions.RemovedExtensions -- mysql_to_rfc3339() is a WordPress function. */ ?><time class="aicxa-muted aicxa-small" datetime="<?php echo esc_attr( mysql_to_rfc3339( $aicxa_m->created_at ) ); ?>"><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_m->created_at ) ); ?></time>
					</header>
					<div class="aicxa-msg__body"><?php echo AICXA_Rich_Text::to_html( $aicxa_m->message_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every piece of text is escaped in to_html(). ?></div>
					<?php if ( ! empty( $aicxa_meta['contact'] ) && is_array( $aicxa_meta['contact'] ) ) : ?>
						<dl class="aicxa-msg__contact">
							<?php foreach ( $aicxa_meta['contact'] as $aicxa_key => $aicxa_value ) : ?>
								<dt><?php echo esc_html( ucfirst( (string) $aicxa_key ) ); ?></dt><dd><?php echo esc_html( (string) $aicxa_value ); ?></dd>
							<?php endforeach; ?>
							<?php if ( ! empty( $aicxa_meta['consent'] ) ) : ?>
								<dt><?php esc_html_e( 'Consent', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( (string) $aicxa_meta['consent'] ); ?></dd>
							<?php endif; ?>
						</dl>
					<?php endif; ?>
					<?php if ( ! empty( $aicxa_meta['links'] ) && is_array( $aicxa_meta['links'] ) ) : ?>
						<ul class="aicxa-msg__links">
							<?php foreach ( $aicxa_meta['links'] as $aicxa_link ) : ?>
								<?php
								if ( ! is_array( $aicxa_link ) || empty( $aicxa_link['url'] ) ) {
									continue;
								}
								?>
								<li><a href="<?php echo esc_url( $aicxa_link['url'] ); ?>"><?php echo esc_html( isset( $aicxa_link['title'] ) ? $aicxa_link['title'] : $aicxa_link['url'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</section>

		<div class="aicxa-conversation-side">
			<section class="aicxa-card">
				<header class="aicxa-card__head"><h3><?php esc_html_e( 'Visitor', 'ai-customer-experience' ); ?></h3></header>
				<?php if ( $aicxa_v ) : ?>
					<dl class="aicxa-deflist">
						<dt><?php esc_html_e( 'Name', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( $aicxa_v->name ? $aicxa_v->name : '—' ); ?></dd>
						<dt><?php esc_html_e( 'Email', 'ai-customer-experience' ); ?></dt><dd><?php echo $aicxa_v->email ? '<a href="' . esc_url( 'mailto:' . $aicxa_v->email ) . '">' . esc_html( $aicxa_v->email ) . '</a>' : '—'; ?></dd>
						<dt><?php esc_html_e( 'Phone', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( $aicxa_v->phone ? $aicxa_v->phone : '—' ); ?></dd>
						<dt><?php esc_html_e( 'Lead status', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( '' !== $aicxa_v->lead_status ? ( $aicxa_lead_labels[ $aicxa_v->lead_status ] ?? $aicxa_v->lead_status ) : __( 'Not a lead', 'ai-customer-experience' ) ); ?></dd>
					</dl>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-visitors&visitor=' . (int) $aicxa_v->id ) ); ?>"><?php esc_html_e( 'Open visitor profile', 'ai-customer-experience' ); ?></a></p>
				<?php else : ?>
					<p class="aicxa-muted"><?php esc_html_e( 'The visitor record was deleted.', 'ai-customer-experience' ); ?></p>
				<?php endif; ?>
			</section>
			<section class="aicxa-card">
				<header class="aicxa-card__head"><h3><?php esc_html_e( 'Details', 'ai-customer-experience' ); ?></h3></header>
				<dl class="aicxa-deflist">
					<dt><?php esc_html_e( 'Started on', 'ai-customer-experience' ); ?></dt>
					<dd><?php echo $aicxa_c->source_url ? '<a class="aicxa-url" href="' . esc_url( $aicxa_c->source_url ) . '">' . esc_html( $aicxa_c->source_title ? $aicxa_c->source_title : $aicxa_c->source_url ) . '</a>' : '—'; ?></dd>
					<dt><?php esc_html_e( 'Last message', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( $aicxa_c->last_message_at ? AICXA_Admin::format_datetime( $aicxa_c->last_message_at ) : '—' ); ?></dd>
					<dt><?php esc_html_e( 'Ended', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( $aicxa_c->ended_at ? AICXA_Admin::format_datetime( $aicxa_c->ended_at ) : '—' ); ?></dd>
					<dt><?php esc_html_e( 'Reference', 'ai-customer-experience' ); ?></dt><dd><code><?php echo esc_html( $aicxa_c->conversation_uuid ); ?></code></dd>
				</dl>
			</section>
			<?php AICXA_Admin_Crm::render_notes( 'conversation', $aicxa_conv_id, $aicxa_here ); ?>
		</div>
	</div>
	<?php
	return;
endif;

/* ---------------------------------------------------------------------
 * List.
 * ------------------------------------------------------------------- */
$aicxa_f        = AICXA_Admin_Crm::filters( array( 's', 'status', 'lead', 'date_from', 'date_to', 'orderby', 'order', 'per_page' ) );
$aicxa_paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$aicxa_per_page = in_array( (int) $aicxa_f['per_page'], array( 20, 50, 100 ), true ) ? (int) $aicxa_f['per_page'] : 20;
$aicxa_base     = admin_url( 'admin.php?page=aicxa-conversations' );
$aicxa_here     = add_query_arg( array_filter( $aicxa_f ), $aicxa_base );
$aicxa_status   = '' === $aicxa_f['status'] ? 'active' : $aicxa_f['status'];
$aicxa_result   = AICXA_Conversations::query(
	array(
		'search'    => $aicxa_f['s'],
		'status'    => 'all' === $aicxa_status ? '' : $aicxa_status,
		'lead'      => $aicxa_f['lead'],
		'date_from' => $aicxa_f['date_from'],
		'date_to'   => $aicxa_f['date_to'],
		'orderby'   => $aicxa_f['orderby'] ? $aicxa_f['orderby'] : 'last_message_at',
		'order'     => $aicxa_f['order'] ? $aicxa_f['order'] : 'desc',
		'page'      => $aicxa_paged,
		'per_page'  => $aicxa_per_page,
	)
);
$aicxa_counts   = AICXA_Analytics::conversation_status_counts();
$aicxa_tabs     = array(
	'active'   => array( __( 'Open and closed', 'ai-customer-experience' ), $aicxa_counts['open'] + $aicxa_counts['closed'] ),
	'open'     => array( __( 'Open', 'ai-customer-experience' ), $aicxa_counts['open'] ),
	'closed'   => array( __( 'Closed', 'ai-customer-experience' ), $aicxa_counts['closed'] ),
	'archived' => array( __( 'Archived', 'ai-customer-experience' ), $aicxa_counts['archived'] ),
	'all'      => array( __( 'All', 'ai-customer-experience' ), array_sum( $aicxa_counts ) ),
);
$aicxa_sort     = function ( $key, $label ) use ( $aicxa_f, $aicxa_here ) {
	$active = ( $aicxa_f['orderby'] ? $aicxa_f['orderby'] : 'last_message_at' ) === $key;
	$order  = $active && 'asc' !== $aicxa_f['order'] ? 'asc' : 'desc';
	$url    = add_query_arg(
		array(
			'orderby' => $key,
			'order'   => $order,
			'paged'   => false,
		),
		$aicxa_here
	);
	$arrow  = $active ? ( 'asc' === $aicxa_f['order'] ? ' ↑' : ' ↓' ) : '';
	return sprintf( '<a href="%s" class="aicxa-sort%s">%s%s</a>', esc_url( $url ), $active ? ' is-active' : '', esc_html( $label ), esc_html( $arrow ) );
};
?>
<section class="aicxa-card">
	<header class="aicxa-card__head">
		<nav class="aicxa-tabs" aria-label="<?php esc_attr_e( 'Conversation status', 'ai-customer-experience' ); ?>">
			<?php foreach ( $aicxa_tabs as $aicxa_key => $aicxa_tab ) : ?>
				<a class="aicxa-tabs__tab<?php echo $aicxa_key === $aicxa_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', 'active' === $aicxa_key ? false : $aicxa_key, $aicxa_base ) ); ?>"<?php echo $aicxa_key === $aicxa_status ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $aicxa_tab[0] ); ?> <span class="aicxa-muted">(<?php echo esc_html( number_format_i18n( $aicxa_tab[1] ) ); ?>)</span></a>
			<?php endforeach; ?>
		</nav>
		<span class="aicxa-muted" data-aicxa-total><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s conversation', '%s conversations', $aicxa_result['total'], 'ai-customer-experience' ), number_format_i18n( $aicxa_result['total'] ) ) ); ?></span>
	</header>

	<form method="get" class="aicxa-filters" role="search">
		<input type="hidden" name="page" value="aicxa-conversations">
		<?php if ( $aicxa_f['status'] ) : ?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $aicxa_f['status'] ); ?>">
		<?php endif; ?>
		<div class="aicxa-filters__row">
			<label class="screen-reader-text" for="aicxa-c-s"><?php esc_html_e( 'Search conversations', 'ai-customer-experience' ); ?></label>
			<input type="search" id="aicxa-c-s" name="s" value="<?php echo esc_attr( $aicxa_f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Message text, visitor name or email, page', 'ai-customer-experience' ); ?>" class="regular-text">
			<label><span class="screen-reader-text"><?php esc_html_e( 'Visitor type', 'ai-customer-experience' ); ?></span>
				<select name="lead">
					<option value=""><?php esc_html_e( 'All visitors', 'ai-customer-experience' ); ?></option>
					<option value="leads" <?php selected( $aicxa_f['lead'], 'leads' ); ?>><?php esc_html_e( 'Leads only', 'ai-customer-experience' ); ?></option>
					<option value="anonymous" <?php selected( $aicxa_f['lead'], 'anonymous' ); ?>><?php esc_html_e( 'Visitors who are not leads', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><?php esc_html_e( 'Started from', 'ai-customer-experience' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $aicxa_f['date_from'] ); ?>"></label>
			<label><?php esc_html_e( 'to', 'ai-customer-experience' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $aicxa_f['date_to'] ); ?>"></label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'ai-customer-experience' ); ?></button>
			<?php if ( array_filter( array( $aicxa_f['s'], $aicxa_f['lead'], $aicxa_f['date_from'], $aicxa_f['date_to'] ) ) ) : ?>
				<a class="button-link" href="<?php echo esc_url( add_query_arg( 'status', $aicxa_f['status'] ? $aicxa_f['status'] : false, $aicxa_base ) ); ?>"><?php esc_html_e( 'Clear filters', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</div>
	</form>

	<?php if ( ! $aicxa_result['items'] ) : ?>
		<div class="aicxa-empty">
			<?php echo wp_kses( AICXA_Admin::icon( 'chat' ), AICXA_Admin::svg_kses() ); ?>
			<?php if ( 0 === array_sum( $aicxa_counts ) ) : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No conversations yet', 'ai-customer-experience' ); ?></p>
				<p><?php esc_html_e( 'Conversations appear here when visitors send a message in the chat on your website.', 'ai-customer-experience' ); ?></p>
			<?php else : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No conversations match these filters', 'ai-customer-experience' ); ?></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-aicxa-bulk-form>
			<input type="hidden" name="action" value="aicxa_conversation_bulk">
			<input type="hidden" name="return" value="<?php echo esc_attr( $aicxa_here ); ?>">
			<?php wp_nonce_field( 'aicxa_conversation_bulk' ); ?>
			<div class="aicxa-bulk">
				<label class="screen-reader-text" for="aicxa-c-bulk"><?php esc_html_e( 'Bulk action', 'ai-customer-experience' ); ?></label>
				<select id="aicxa-c-bulk" name="bulk_action">
					<option value=""><?php esc_html_e( 'Bulk actions', 'ai-customer-experience' ); ?></option>
					<option value="close"><?php esc_html_e( 'Close', 'ai-customer-experience' ); ?></option>
					<option value="reopen"><?php esc_html_e( 'Reopen', 'ai-customer-experience' ); ?></option>
					<option value="archive"><?php esc_html_e( 'Archive', 'ai-customer-experience' ); ?></option>
					<?php if ( current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
						<option value="delete" data-aicxa-danger="<?php esc_attr_e( 'Delete the selected conversations and all their messages? This cannot be undone.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete', 'ai-customer-experience' ); ?></option>
					<?php endif; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'ai-customer-experience' ); ?></button>
			</div>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table aicxa-table--items">
					<thead>
						<tr>
							<td class="aicxa-col-check"><input type="checkbox" data-aicxa-check-all aria-label="<?php esc_attr_e( 'Select all on this page', 'ai-customer-experience' ); ?>"></td>
							<th scope="col"><?php esc_html_e( 'Visitor', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php esc_html_e( 'First message', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th>
							<th scope="col" class="num"><?php echo $aicxa_sort( 'message_count', __( 'Messages', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></th>
							<th scope="col"><?php echo $aicxa_sort( 'started_at', __( 'Started', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col"><?php echo $aicxa_sort( 'last_message_at', __( 'Last message', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aicxa_result['items'] as $aicxa_item ) : ?>
							<?php
							$aicxa_who  = $aicxa_item->name ? $aicxa_item->name : ( $aicxa_item->email ? $aicxa_item->email : sprintf( /* translators: %d: visitor ID. */ __( 'Visitor #%d', 'ai-customer-experience' ), (int) $aicxa_item->visitor_id ) );
							$aicxa_link = admin_url( 'admin.php?page=aicxa-conversations&conversation=' . (int) $aicxa_item->id );
							?>
							<tr>
								<td class="aicxa-col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $aicxa_item->id ); ?>" data-aicxa-check aria-label="<?php echo esc_attr( sprintf( /* translators: %s: visitor. */ __( 'Select conversation with %s', 'ai-customer-experience' ), $aicxa_who ) ); ?>"></td>
								<td class="aicxa-col-title">
									<a href="<?php echo esc_url( $aicxa_link ); ?>"><strong><?php echo esc_html( $aicxa_who ); ?></strong></a>
									<?php if ( ! empty( $aicxa_item->lead_status ) ) : ?>
										<span class="aicxa-pill aicxa-pill--lead-<?php echo esc_attr( $aicxa_item->lead_status ); ?>"><?php echo esc_html( $aicxa_lead_labels[ $aicxa_item->lead_status ] ?? $aicxa_item->lead_status ); ?></span>
									<?php endif; ?>
									<?php if ( $aicxa_item->source_title ) : ?>
										<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_item->source_title ); ?></span>
									<?php endif; ?>
								</td>
								<td class="aicxa-col-preview"><a href="<?php echo esc_url( $aicxa_link ); ?>"><?php echo esc_html( $aicxa_item->first_message ? wp_trim_words( $aicxa_item->first_message, 14, '…' ) : __( '(no message yet)', 'ai-customer-experience' ) ); ?></a></td>
								<td><span class="aicxa-pill aicxa-pill--conv-<?php echo esc_attr( $aicxa_item->status ); ?>"><?php echo esc_html( $aicxa_conv_labels[ $aicxa_item->status ] ?? $aicxa_item->status ); ?></span></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_item->message_count ) ); ?></td>
								<td><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_item->started_at ) ); ?></td>
								<td><?php echo esc_html( $aicxa_item->last_message_at ? AICXA_Admin::format_datetime( $aicxa_item->last_message_at ) : '—' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</form>
		<div class="aicxa-list-foot">
			<?php AICXA_Admin_Crm::pagination( $aicxa_result['pages'], $aicxa_result['page'], $aicxa_here ); ?>
			<form method="get" class="aicxa-per-page">
				<?php foreach ( array_filter( $aicxa_f ) as $aicxa_key => $aicxa_value ) : ?>
					<?php
					if ( 'per_page' === $aicxa_key ) {
						continue;
					}
					?>
					<input type="hidden" name="<?php echo esc_attr( $aicxa_key ); ?>" value="<?php echo esc_attr( $aicxa_value ); ?>">
				<?php endforeach; ?>
				<input type="hidden" name="page" value="aicxa-conversations">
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
