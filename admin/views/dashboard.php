<?php
/**
 * Dashboard overview. All figures come from AICXA_Analytics::overview().
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_stats  = AICXA_Analytics::overview();
$aicxa_health = AICXA_Database::is_healthy();
$aicxa_labels = AICXA_Analytics::indexing_status_labels();

$aicxa_cards = array(
	array(
		'label' => __( 'Total visitors', 'ai-customer-experience' ),
		'value' => $aicxa_stats['visitors'],
		'icon'  => 'users',
	),
	array(
		'label' => __( 'Conversations', 'ai-customer-experience' ),
		'value' => $aicxa_stats['conversations'],
		'icon'  => 'chat',
	),
	array(
		'label' => __( 'Messages', 'ai-customer-experience' ),
		'value' => $aicxa_stats['messages'],
		'icon'  => 'chat',
	),
	array(
		'label' => __( 'Total leads', 'ai-customer-experience' ),
		'value' => $aicxa_stats['leads_total'],
		'icon'  => 'users',
	),
	array(
		'label' => __( 'New leads', 'ai-customer-experience' ),
		'value' => $aicxa_stats['leads']['new'],
		'icon'  => 'users',
	),
	array(
		'label' => __( 'Qualified leads', 'ai-customer-experience' ),
		'value' => $aicxa_stats['leads']['qualified'],
		'icon'  => 'check',
	),
	array(
		'label' => __( 'Converted leads', 'ai-customer-experience' ),
		'value' => $aicxa_stats['leads']['converted'],
		'icon'  => 'check',
	),
	array(
		'label' => __( 'Indexed pages', 'ai-customer-experience' ),
		'value' => $aicxa_stats['indexed_pages'],
		'icon'  => 'book',
	),
	array(
		'label' => __( 'Indexed products', 'ai-customer-experience' ),
		'value' => $aicxa_stats['indexed_products'],
		'icon'  => 'book',
	),
);
?>

<?php if ( ! $aicxa_health ) : ?>
	<div class="aicxa-notice aicxa-notice--error" role="alert">
		<p>
			<?php esc_html_e( 'One or more plugin database tables are missing or incomplete.', 'ai-customer-experience' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-settings&tab=status' ) ); ?>"><?php esc_html_e( 'Open System Status', 'ai-customer-experience' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<section class="aicxa-grid aicxa-grid--stats" aria-label="<?php esc_attr_e( 'Key figures', 'ai-customer-experience' ); ?>">
	<?php foreach ( $aicxa_cards as $aicxa_card ) : ?>
		<div class="aicxa-card aicxa-stat">
			<span class="aicxa-stat__icon"><?php echo wp_kses( AICXA_Admin::icon( $aicxa_card['icon'] ), AICXA_Admin::svg_kses() ); ?></span>
			<span class="aicxa-stat__label"><?php echo esc_html( $aicxa_card['label'] ); ?></span>
			<span class="aicxa-stat__value"><?php echo esc_html( number_format_i18n( $aicxa_card['value'] ) ); ?></span>
		</div>
	<?php endforeach; ?>
</section>

<div class="aicxa-grid aicxa-grid--two">
	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Content indexing status', 'ai-customer-experience' ); ?></h3>
		</header>
		<?php if ( 0 === $aicxa_stats['knowledge_total'] ) : ?>
			<div class="aicxa-empty">
				<?php echo wp_kses( AICXA_Admin::icon( 'scan' ), AICXA_Admin::svg_kses() ); ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No content indexed yet', 'ai-customer-experience' ); ?></p>
				<p><?php esc_html_e( 'Scan your website to build the knowledge base from your pages, posts and products.', 'ai-customer-experience' ); ?></p>
				<?php if ( current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-scanner' ) ); ?>"><?php esc_html_e( 'Open Content Scanner', 'ai-customer-experience' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<ul class="aicxa-statuslist">
				<?php foreach ( $aicxa_stats['indexing'] as $aicxa_status => $aicxa_count ) : ?>
					<li>
						<span class="aicxa-pill aicxa-pill--<?php echo esc_attr( $aicxa_status ); ?>"><?php echo esc_html( $aicxa_labels[ $aicxa_status ] ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $aicxa_count ) ); ?></strong>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $aicxa_stats['last_indexed'] ) : ?>
				<p class="aicxa-muted">
					<?php
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'Last indexed: %s', 'ai-customer-experience' ), AICXA_Admin::format_datetime( $aicxa_stats['last_indexed'] ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Lead pipeline', 'ai-customer-experience' ); ?></h3>
		</header>
		<?php if ( 0 === $aicxa_stats['leads_total'] ) : ?>
			<div class="aicxa-empty">
				<?php echo wp_kses( AICXA_Admin::icon( 'users' ), AICXA_Admin::svg_kses() ); ?>
				<p class="aicxa-empty__title"><?php esc_html_e( 'No leads yet', 'ai-customer-experience' ); ?></p>
				<p><?php esc_html_e( 'Visitors become leads when they share contact details in the chat or when you assign them a lead status.', 'ai-customer-experience' ); ?></p>
			</div>
		<?php else : ?>
			<ul class="aicxa-bars">
				<?php foreach ( AICXA_Analytics::lead_status_labels() as $aicxa_status => $aicxa_label ) : ?>
					<?php $aicxa_pct = $aicxa_stats['leads_total'] ? round( 100 * $aicxa_stats['leads'][ $aicxa_status ] / $aicxa_stats['leads_total'] ) : 0; ?>
					<li>
						<span class="aicxa-bars__label"><?php echo esc_html( $aicxa_label ); ?></span>
						<span class="aicxa-bars__track"><span class="aicxa-bars__fill" style="width:<?php echo esc_attr( $aicxa_pct ); ?>%"></span></span>
						<span class="aicxa-bars__value"><?php echo esc_html( number_format_i18n( $aicxa_stats['leads'][ $aicxa_status ] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>

<?php
$aicxa_settings = AICXA_Settings::all();
$aicxa_updates  = AICXA_Updater::status();
$aicxa_checks   = array(
	array(
		'done' => $aicxa_health,
		'text' => __( 'Database tables verified', 'ai-customer-experience' ),
		'link' => admin_url( 'admin.php?page=aicxa-settings&tab=status' ),
	),
	array(
		'done' => $aicxa_stats['indexed_pages'] + $aicxa_stats['indexed_products'] > 0,
		'text' => __( 'Website content scanned into the Knowledge Base', 'ai-customer-experience' ),
		'link' => admin_url( 'admin.php?page=aicxa-scanner' ),
	),
	array(
		'done' => ! empty( $aicxa_settings['enabled'] ) && 'admins' !== $aicxa_settings['widget_visibility'],
		'text' => 'admins' === $aicxa_settings['widget_visibility']
			? __( 'Chat widget is visible to administrators only (preview) — switch to "All visitors" to go live', 'ai-customer-experience' )
			: __( 'Chat widget enabled on the website', 'ai-customer-experience' ),
		'link' => admin_url( 'admin.php?page=aicxa-settings&tab=general' ),
	),
	array(
		'done' => '' !== trim( (string) $aicxa_settings['predefined_replies'] ),
		'text' => __( 'Predefined replies added for common questions (optional)', 'ai-customer-experience' ),
		'link' => admin_url( 'admin.php?page=aicxa-chat-widget' ),
	),
	array(
		'done' => $aicxa_updates['configured'],
		'text' => __( 'Automatic update source (GitHub repository) configured', 'ai-customer-experience' ),
		'link' => admin_url( 'admin.php?page=aicxa-settings&tab=status' ),
	),
);
?>
<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Setup checklist', 'ai-customer-experience' ); ?></h3>
	</header>
	<ul class="aicxa-checklist">
		<?php foreach ( $aicxa_checks as $aicxa_check ) : ?>
			<li class="<?php echo $aicxa_check['done'] ? 'is-done' : ''; ?>">
				<?php echo wp_kses( AICXA_Admin::icon( $aicxa_check['done'] ? 'check' : 'clock' ), AICXA_Admin::svg_kses() ); ?>
				<span><?php echo esc_html( $aicxa_check['text'] ); ?></span>
				<?php if ( ! $aicxa_check['done'] && current_user_can( AICXA_Capabilities::MANAGE ) ) : ?>
					<a href="<?php echo esc_url( $aicxa_check['link'] ); ?>"><?php esc_html_e( 'Open', 'ai-customer-experience' ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
