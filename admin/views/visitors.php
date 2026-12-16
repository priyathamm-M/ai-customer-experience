<?php
/**
 * Visitors & Leads: list and single-visitor view.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_lead_labels   = AICXA_Analytics::lead_status_labels();
$aicxa_status_labels = AICXA_Visitors::status_labels();
$aicxa_visitor_id    = isset( $_GET['visitor'] ) ? absint( $_GET['visitor'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

/* ---------------------------------------------------------------------
 * Single visitor.
 * ------------------------------------------------------------------- */
if ( $aicxa_visitor_id ) :
	$aicxa_v = AICXA_Visitors::find( $aicxa_visitor_id );
	if ( ! $aicxa_v ) {
		AICXA_Admin::notice( __( 'This visitor no longer exists.', 'ai-customer-experience' ), 'error' );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=aicxa-visitors' ) ) . '">' . esc_html__( '← All visitors', 'ai-customer-experience' ) . '</a></p>';
		return;
	}
	$aicxa_here          = admin_url( 'admin.php?page=aicxa-visitors&visitor=' . $aicxa_visitor_id );
	$aicxa_conversations = AICXA_Conversations::for_visitor_list( $aicxa_visitor_id );
	$aicxa_activity      = AICXA_Activity::for_visitor( $aicxa_visitor_id, 50 );
	$aicxa_activity_map  = AICXA_Activity::labels();
	$aicxa_conv_labels   = AICXA_Conversations::status_labels();
	$aicxa_sources       = AICXA_Visitors::lead_source_labels();
	?>
	<p class="aicxa-breadcrumb"><a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-visitors' ) ); ?>"><?php esc_html_e( '← Visitors & Leads', 'ai-customer-experience' ); ?></a></p>

	<section class="aicxa-card aicxa-record-head">
		<div>
			<h3 class="aicxa-record-head__title"><?php echo esc_html( AICXA_Visitors::display_name( $aicxa_v ) ); ?></h3>
			<p class="aicxa-kb-badges">
				<?php if ( '' !== $aicxa_v->lead_status ) : ?>
					<span class="aicxa-pill aicxa-pill--lead-<?php echo esc_attr( $aicxa_v->lead_status ); ?>">
						<?php
						/* translators: %s: lead status. */
						echo esc_html( sprintf( __( 'Lead: %s', 'ai-customer-experience' ), $aicxa_lead_labels[ $aicxa_v->lead_status ] ?? $aicxa_v->lead_status ) );
						?>
					</span>
				<?php else : ?>
					<span class="aicxa-pill aicxa-pill--neutral"><?php esc_html_e( 'Visitor (not a lead)', 'ai-customer-experience' ); ?></span>
				<?php endif; ?>
				<?php if ( 'blocked' === $aicxa_v->visitor_status ) : ?>
					<span class="aicxa-pill aicxa-pill--failed"><?php esc_html_e( 'Blocked', 'ai-customer-experience' ); ?></span>
				<?php endif; ?>
			</p>
		</div>
		<?php if ( current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
			<div class="aicxa-actions">
				<a class="button aicxa-button-danger" href="
				<?php
				echo esc_url(
					AICXA_Admin_Crm::action_url(
						'aicxa_visitor_action',
						array(
							'id'   => $aicxa_visitor_id,
							'task' => 'delete',
						),
						$aicxa_here
					)
				);
				?>
															" data-aicxa-confirm="<?php esc_attr_e( 'Delete this visitor with all their conversations, messages, activity and notes? This cannot be undone.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete visitor', 'ai-customer-experience' ); ?></a>
			</div>
		<?php endif; ?>
	</section>

	<div class="aicxa-grid aicxa-grid--two">
		<section class="aicxa-card">
			<header class="aicxa-card__head"><h3><?php esc_html_e( 'Contact details and status', 'ai-customer-experience' ); ?></h3></header>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aicxa-form aicxa-form--compact">
				<input type="hidden" name="action" value="aicxa_visitor_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $aicxa_visitor_id ); ?>">
				<input type="hidden" name="return" value="<?php echo esc_attr( $aicxa_here ); ?>">
				<?php wp_nonce_field( 'aicxa_visitor_save_' . $aicxa_visitor_id ); ?>
				<?php
				$aicxa_inputs = array(
					'name'    => array( __( 'Name', 'ai-customer-experience' ), 'text' ),
					'email'   => array( __( 'Email', 'ai-customer-experience' ), 'email' ),
					'phone'   => array( __( 'Phone', 'ai-customer-experience' ), 'tel' ),
					'company' => array( __( 'Company', 'ai-customer-experience' ), 'text' ),
				);
				foreach ( $aicxa_inputs as $aicxa_key => $aicxa_input ) :
					?>
					<p class="aicxa-form-row">
						<label for="aicxa-v-<?php echo esc_attr( $aicxa_key ); ?>"><?php echo esc_html( $aicxa_input[0] ); ?></label>
						<input type="<?php echo esc_attr( $aicxa_input[1] ); ?>" id="aicxa-v-<?php echo esc_attr( $aicxa_key ); ?>" name="<?php echo esc_attr( $aicxa_key ); ?>" value="<?php echo esc_attr( (string) $aicxa_v->$aicxa_key ); ?>" class="regular-text">
					</p>
				<?php endforeach; ?>
				<p class="aicxa-form-row">
					<label for="aicxa-v-lead"><?php esc_html_e( 'Lead status', 'ai-customer-experience' ); ?></label>
					<select id="aicxa-v-lead" name="lead_status">
						<option value="none" <?php selected( '', $aicxa_v->lead_status ); ?>><?php esc_html_e( 'Not a lead', 'ai-customer-experience' ); ?></option>
						<?php foreach ( $aicxa_lead_labels as $aicxa_key => $aicxa_label ) : ?>
							<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_key, $aicxa_v->lead_status ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="aicxa-form-row">
					<label for="aicxa-v-status"><?php esc_html_e( 'Chat access', 'ai-customer-experience' ); ?></label>
					<select id="aicxa-v-status" name="visitor_status">
						<option value="active" <?php selected( 'active', $aicxa_v->visitor_status ); ?>><?php esc_html_e( 'Active', 'ai-customer-experience' ); ?></option>
						<option value="blocked" <?php selected( 'blocked', $aicxa_v->visitor_status ); ?>><?php esc_html_e( 'Blocked — cannot send messages', 'ai-customer-experience' ); ?></option>
					</select>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'ai-customer-experience' ); ?></button></p>
			</form>
		</section>

		<section class="aicxa-card">
			<header class="aicxa-card__head"><h3><?php esc_html_e( 'Visitor details', 'ai-customer-experience' ); ?></h3></header>
			<dl class="aicxa-deflist">
				<dt><?php esc_html_e( 'Visitor ID', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( '#' . $aicxa_v->id ); ?></dd>
				<dt><?php esc_html_e( 'First visit', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_v->first_seen ) ); ?></dd>
				<dt><?php esc_html_e( 'Last visit', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_v->last_seen ) ); ?></dd>
				<dt><?php esc_html_e( 'First page', 'ai-customer-experience' ); ?></dt><dd><?php echo $aicxa_v->first_page_url ? '<a class="aicxa-url" href="' . esc_url( $aicxa_v->first_page_url ) . '">' . esc_html( $aicxa_v->first_page_url ) . '</a>' : '—'; ?></dd>
				<dt><?php esc_html_e( 'Last page', 'ai-customer-experience' ); ?></dt><dd><?php echo $aicxa_v->last_page_url ? '<a class="aicxa-url" href="' . esc_url( $aicxa_v->last_page_url ) . '">' . esc_html( $aicxa_v->last_page_url ) . '</a>' : '—'; ?></dd>
				<dt><?php esc_html_e( 'Pages viewed after opening the chat', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $aicxa_v->page_views ) ); ?></dd>
				<dt><?php esc_html_e( 'Conversations / messages sent', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $aicxa_v->conversation_count ) . ' / ' . number_format_i18n( (int) $aicxa_v->message_count ) ); ?></dd>
				<dt><?php esc_html_e( 'Device', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( 'mobile' === $aicxa_v->device_type ? __( 'Mobile', 'ai-customer-experience' ) : ( 'desktop' === $aicxa_v->device_type ? __( 'Desktop', 'ai-customer-experience' ) : '—' ) ); ?></dd>
				<dt><?php esc_html_e( 'Became a lead', 'ai-customer-experience' ); ?></dt>
				<dd>
					<?php
					echo esc_html(
						$aicxa_v->lead_at
							? AICXA_Admin::format_datetime( $aicxa_v->lead_at ) . ( isset( $aicxa_sources[ $aicxa_v->lead_source ] ) ? ' — ' . $aicxa_sources[ $aicxa_v->lead_source ] : '' )
							: '—'
					);
					?>
				</dd>
				<dt><?php esc_html_e( 'Consent given', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( $aicxa_v->consent_at ? AICXA_Admin::format_datetime( $aicxa_v->consent_at ) : __( 'No', 'ai-customer-experience' ) ); ?></dd>
			</dl>
		</section>
	</div>

	<section class="aicxa-card">
		<header class="aicxa-card__head"><h3><?php esc_html_e( 'Conversations', 'ai-customer-experience' ); ?></h3></header>
		<?php if ( ! $aicxa_conversations ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'This visitor opened the chat but has not sent a message.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table aicxa-table--items">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Started', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'ai-customer-experience' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Messages', 'ai-customer-experience' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Started on page', 'ai-customer-experience' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'ai-customer-experience' ); ?></span></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $aicxa_conversations as $aicxa_c ) : ?>
							<tr>
								<td><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_c->started_at ) ); ?></td>
								<td><span class="aicxa-pill aicxa-pill--conv-<?php echo esc_attr( $aicxa_c->status ); ?>"><?php echo esc_html( $aicxa_conv_labels[ $aicxa_c->status ] ?? $aicxa_c->status ); ?></span></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_c->message_count ) ); ?></td>
								<td><?php echo esc_html( $aicxa_c->source_title ? $aicxa_c->source_title : (string) $aicxa_c->source_url ); ?></td>
								<td class="aicxa-col-actions"><a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-conversations&conversation=' . (int) $aicxa_c->id ) ); ?>"><?php esc_html_e( 'View', 'ai-customer-experience' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<div class="aicxa-grid aicxa-grid--two">
		<section class="aicxa-card">
			<header class="aicxa-card__head"><h3><?php esc_html_e( 'Activity', 'ai-customer-experience' ); ?></h3><span class="aicxa-muted"><?php esc_html_e( 'Latest 50', 'ai-customer-experience' ); ?></span></header>
			<?php if ( ! $aicxa_activity ) : ?>
				<p class="aicxa-muted"><?php esc_html_e( 'No activity recorded.', 'ai-customer-experience' ); ?></p>
			<?php else : ?>
				<ul class="aicxa-timeline">
					<?php foreach ( $aicxa_activity as $aicxa_a ) : ?>
						<?php
						$aicxa_meta  = $aicxa_a->metadata ? json_decode( $aicxa_a->metadata, true ) : array();
						$aicxa_label = $aicxa_activity_map[ $aicxa_a->activity_type ] ?? $aicxa_a->activity_type;
						if ( 'lead_status' === $aicxa_a->activity_type && is_array( $aicxa_meta ) ) {
							$aicxa_to    = isset( $aicxa_meta['to'] ) && '' !== $aicxa_meta['to'] ? ( $aicxa_lead_labels[ $aicxa_meta['to'] ] ?? $aicxa_meta['to'] ) : __( 'Not a lead', 'ai-customer-experience' );
							$aicxa_label = sprintf( /* translators: %s: new status. */ __( 'Lead status changed to %s', 'ai-customer-experience' ), $aicxa_to );
						}
						if ( 'lead_email' === $aicxa_a->activity_type && is_array( $aicxa_meta ) && isset( $aicxa_meta['status'] ) ) {
							$aicxa_label = AICXA_Activity::lead_email_labels()[ $aicxa_meta['status'] ] ?? $aicxa_label;
						}
						?>
						<li>
							<span class="aicxa-timeline__what"><?php echo esc_html( $aicxa_label ); ?></span>
							<?php if ( $aicxa_a->source_url ) : ?>
								<a class="aicxa-url aicxa-small" href="<?php echo esc_url( $aicxa_a->source_url ); ?>"><?php echo esc_html( is_array( $aicxa_meta ) && ! empty( $aicxa_meta['title'] ) ? $aicxa_meta['title'] : $aicxa_a->source_url ); ?></a>
							<?php endif; ?>
							<span class="aicxa-muted aicxa-small"><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_a->created_at ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php AICXA_Admin_Crm::render_notes( 'visitor', $aicxa_visitor_id, $aicxa_here ); ?>
	</div>
	<?php
	return;
endif;

/* ---------------------------------------------------------------------
 * List.
 * ------------------------------------------------------------------- */
$aicxa_f        = AICXA_Admin_Crm::filters( array( 's', 'view', 'lead_status', 'visitor_status', 'date_field', 'date_from', 'date_to', 'orderby', 'order', 'per_page' ) );
$aicxa_paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$aicxa_per_page = in_array( (int) $aicxa_f['per_page'], array( 20, 50, 100 ), true ) ? (int) $aicxa_f['per_page'] : 20;
$aicxa_base     = admin_url( 'admin.php?page=aicxa-visitors' );
$aicxa_here     = add_query_arg( array_filter( $aicxa_f ), $aicxa_base );
$aicxa_result   = AICXA_Visitors::query(
	array(
		'search'         => $aicxa_f['s'],
		'view'           => $aicxa_f['view'],
		'lead_status'    => $aicxa_f['lead_status'],
		'visitor_status' => $aicxa_f['visitor_status'],
		'date_field'     => $aicxa_f['date_field'],
		'date_from'      => $aicxa_f['date_from'],
		'date_to'        => $aicxa_f['date_to'],
		'orderby'        => $aicxa_f['orderby'] ? $aicxa_f['orderby'] : 'last_seen',
		'order'          => $aicxa_f['order'] ? $aicxa_f['order'] : 'desc',
		'page'           => $aicxa_paged,
		'per_page'       => $aicxa_per_page,
	)
);
$aicxa_stats    = AICXA_Analytics::overview();
$aicxa_cards    = array(
	array( __( 'Visitors', 'ai-customer-experience' ), $aicxa_stats['visitors'], array(), 'users' ),
	array( __( 'Leads', 'ai-customer-experience' ), $aicxa_stats['leads_total'], array( 'view' => 'leads' ), 'users' ),
	array( __( 'New leads', 'ai-customer-experience' ), $aicxa_stats['leads']['new'], array( 'lead_status' => 'new' ), 'users' ),
	array( __( 'Qualified leads', 'ai-customer-experience' ), $aicxa_stats['leads']['qualified'], array( 'lead_status' => 'qualified' ), 'check' ),
	array( __( 'Converted leads', 'ai-customer-experience' ), $aicxa_stats['leads']['converted'], array( 'lead_status' => 'converted' ), 'check' ),
);
$aicxa_views    = array(
	''          => __( 'All visitors', 'ai-customer-experience' ),
	'leads'     => __( 'Leads', 'ai-customer-experience' ),
	'anonymous' => __( 'Not leads', 'ai-customer-experience' ),
);
$aicxa_sort     = function ( $key, $label ) use ( $aicxa_f, $aicxa_here ) {
	$active = ( $aicxa_f['orderby'] ? $aicxa_f['orderby'] : 'last_seen' ) === $key;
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
<section class="aicxa-grid aicxa-grid--stats" aria-label="<?php esc_attr_e( 'Visitor and lead totals', 'ai-customer-experience' ); ?>">
	<?php foreach ( $aicxa_cards as $aicxa_card ) : ?>
		<a class="aicxa-card aicxa-stat aicxa-stat--link" href="<?php echo esc_url( add_query_arg( $aicxa_card[2], $aicxa_base ) ); ?>">
			<span class="aicxa-stat__icon"><?php echo wp_kses( AICXA_Admin::icon( $aicxa_card[3] ), AICXA_Admin::svg_kses() ); ?></span>
			<span class="aicxa-stat__label"><?php echo esc_html( $aicxa_card[0] ); ?></span>
			<span class="aicxa-stat__value" data-aicxa-stat="<?php echo esc_attr( sanitize_title( $aicxa_card[0] ) ); ?>"><?php echo esc_html( number_format_i18n( $aicxa_card[1] ) ); ?></span>
		</a>
	<?php endforeach; ?>
</section>

<section class="aicxa-card">
	<header class="aicxa-card__head">
		<nav class="aicxa-tabs" aria-label="<?php esc_attr_e( 'Visitor views', 'ai-customer-experience' ); ?>">
			<?php foreach ( $aicxa_views as $aicxa_key => $aicxa_label ) : ?>
				<a class="aicxa-tabs__tab<?php echo $aicxa_key === $aicxa_f['view'] ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'view', $aicxa_key ? $aicxa_key : false, $aicxa_base ) ); ?>"<?php echo $aicxa_key === $aicxa_f['view'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $aicxa_label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<span class="aicxa-muted" data-aicxa-total><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s visitor', '%s visitors', $aicxa_result['total'], 'ai-customer-experience' ), number_format_i18n( $aicxa_result['total'] ) ) ); ?></span>
	</header>

	<form method="get" class="aicxa-filters" role="search">
		<input type="hidden" name="page" value="aicxa-visitors">
		<?php if ( $aicxa_f['view'] ) : ?>
			<input type="hidden" name="view" value="<?php echo esc_attr( $aicxa_f['view'] ); ?>">
		<?php endif; ?>
		<div class="aicxa-filters__row">
			<label class="screen-reader-text" for="aicxa-v-s"><?php esc_html_e( 'Search visitors', 'ai-customer-experience' ); ?></label>
			<input type="search" id="aicxa-v-s" name="s" value="<?php echo esc_attr( $aicxa_f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone, company or visitor ID', 'ai-customer-experience' ); ?>" class="regular-text">
			<label><span class="screen-reader-text"><?php esc_html_e( 'Lead status', 'ai-customer-experience' ); ?></span>
				<select name="lead_status">
					<option value=""><?php esc_html_e( 'Any lead status', 'ai-customer-experience' ); ?></option>
					<?php foreach ( $aicxa_lead_labels as $aicxa_key => $aicxa_label ) : ?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f['lead_status'], $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Chat access', 'ai-customer-experience' ); ?></span>
				<select name="visitor_status">
					<option value=""><?php esc_html_e( 'Any access', 'ai-customer-experience' ); ?></option>
					<?php foreach ( $aicxa_status_labels as $aicxa_key => $aicxa_label ) : ?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_f['visitor_status'], $aicxa_key ); ?>><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<div class="aicxa-filters__row">
			<label><span class="screen-reader-text"><?php esc_html_e( 'Date field', 'ai-customer-experience' ); ?></span>
				<select name="date_field">
					<option value="last_seen" <?php selected( $aicxa_f['date_field'], 'last_seen' ); ?>><?php esc_html_e( 'Last visit', 'ai-customer-experience' ); ?></option>
					<option value="first_seen" <?php selected( $aicxa_f['date_field'], 'first_seen' ); ?>><?php esc_html_e( 'First visit', 'ai-customer-experience' ); ?></option>
					<option value="lead_at" <?php selected( $aicxa_f['date_field'], 'lead_at' ); ?>><?php esc_html_e( 'Became a lead', 'ai-customer-experience' ); ?></option>
				</select>
			</label>
			<label><?php esc_html_e( 'from', 'ai-customer-experience' ); ?> <input type="date" name="date_from" value="<?php echo esc_attr( $aicxa_f['date_from'] ); ?>"></label>
			<label><?php esc_html_e( 'to', 'ai-customer-experience' ); ?> <input type="date" name="date_to" value="<?php echo esc_attr( $aicxa_f['date_to'] ); ?>"></label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'ai-customer-experience' ); ?></button>
			<?php if ( array_filter( array( $aicxa_f['s'], $aicxa_f['lead_status'], $aicxa_f['visitor_status'], $aicxa_f['date_from'], $aicxa_f['date_to'] ) ) ) : ?>
				<a class="button-link" href="<?php echo esc_url( add_query_arg( 'view', $aicxa_f['view'] ? $aicxa_f['view'] : false, $aicxa_base ) ); ?>"><?php esc_html_e( 'Clear filters', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</div>
	</form>

	<?php if ( ! $aicxa_result['items'] ) : ?>
		<div class="aicxa-empty">
			<?php echo wp_kses( AICXA_Admin::icon( 'users' ), AICXA_Admin::svg_kses() ); ?>
			<?php if ( 0 === $aicxa_stats['visitors'] ) : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No visitors yet', 'ai-customer-experience' ); ?></p>
				<p><?php esc_html_e( 'A visitor appears here when someone opens the chat on your website. Visitors become leads when they leave contact details or when you assign a lead status.', 'ai-customer-experience' ); ?></p>
			<?php else : ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No visitors match these filters', 'ai-customer-experience' ); ?></p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-aicxa-bulk-form>
			<input type="hidden" name="action" value="aicxa_visitor_bulk">
			<input type="hidden" name="return" value="<?php echo esc_attr( $aicxa_here ); ?>">
			<?php wp_nonce_field( 'aicxa_visitor_bulk' ); ?>
			<div class="aicxa-bulk">
				<label class="screen-reader-text" for="aicxa-v-bulk"><?php esc_html_e( 'Bulk action', 'ai-customer-experience' ); ?></label>
				<select id="aicxa-v-bulk" name="bulk_action">
					<option value=""><?php esc_html_e( 'Bulk actions', 'ai-customer-experience' ); ?></option>
					<optgroup label="<?php esc_attr_e( 'Set lead status', 'ai-customer-experience' ); ?>">
						<?php foreach ( $aicxa_lead_labels as $aicxa_key => $aicxa_label ) : ?>
							<option value="lead_<?php echo esc_attr( $aicxa_key ); ?>"><?php echo esc_html( $aicxa_label ); ?></option>
						<?php endforeach; ?>
						<option value="lead_none"><?php esc_html_e( 'Not a lead', 'ai-customer-experience' ); ?></option>
					</optgroup>
					<option value="block"><?php esc_html_e( 'Block from chat', 'ai-customer-experience' ); ?></option>
					<option value="unblock"><?php esc_html_e( 'Unblock', 'ai-customer-experience' ); ?></option>
					<?php if ( current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
						<option value="delete" data-aicxa-danger="<?php esc_attr_e( 'Delete the selected visitors with all their conversations, messages, activity and notes? This cannot be undone.', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete', 'ai-customer-experience' ); ?></option>
					<?php endif; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Apply', 'ai-customer-experience' ); ?></button>
			</div>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table aicxa-table--items">
					<thead>
						<tr>
							<td class="aicxa-col-check"><input type="checkbox" data-aicxa-check-all aria-label="<?php esc_attr_e( 'Select all on this page', 'ai-customer-experience' ); ?>"></td>
							<th scope="col"><?php echo $aicxa_sort( 'name', __( 'Visitor', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></th>
							<th scope="col"><?php esc_html_e( 'Lead status', 'ai-customer-experience' ); ?></th>
							<th scope="col" class="num"><?php echo $aicxa_sort( 'conversations', __( 'Conversations', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Messages', 'ai-customer-experience' ); ?></th>
							<th scope="col"><?php echo $aicxa_sort( 'first_seen', __( 'First visit', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col"><?php echo $aicxa_sort( 'last_seen', __( 'Last visit', 'ai-customer-experience' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $aicxa_result['items'] as $aicxa_item ) : ?>
							<?php $aicxa_name = AICXA_Visitors::display_name( $aicxa_item ); ?>
							<tr>
								<td class="aicxa-col-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $aicxa_item->id ); ?>" data-aicxa-check aria-label="<?php echo esc_attr( sprintf( /* translators: %s: visitor. */ __( 'Select %s', 'ai-customer-experience' ), $aicxa_name ) ); ?>"></td>
								<td class="aicxa-col-title">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-visitors&visitor=' . (int) $aicxa_item->id ) ); ?>"><strong><?php echo esc_html( $aicxa_name ); ?></strong></a>
									<?php if ( $aicxa_item->email && $aicxa_item->name ) : ?>
										<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_item->email ); ?></span>
									<?php endif; ?>
									<?php if ( $aicxa_item->phone ) : ?>
										<br><span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_item->phone ); ?></span>
									<?php endif; ?>
									<?php if ( 'blocked' === $aicxa_item->visitor_status ) : ?>
										<span class="aicxa-pill aicxa-pill--failed"><?php esc_html_e( 'Blocked', 'ai-customer-experience' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( '' !== $aicxa_item->lead_status ) : ?>
										<span class="aicxa-pill aicxa-pill--lead-<?php echo esc_attr( $aicxa_item->lead_status ); ?>"><?php echo esc_html( $aicxa_lead_labels[ $aicxa_item->lead_status ] ?? $aicxa_item->lead_status ); ?></span>
									<?php else : ?>
										<span class="aicxa-muted">—</span>
									<?php endif; ?>
								</td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_item->conversation_count ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_item->message_count ) ); ?></td>
								<td><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_item->first_seen ) ); ?></td>
								<td><?php echo esc_html( AICXA_Admin::format_datetime( $aicxa_item->last_seen ) ); ?></td>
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
				<input type="hidden" name="page" value="aicxa-visitors">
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
