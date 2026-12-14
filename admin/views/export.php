<?php
/**
 * Export Data screen.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_types  = AICXA_Export::types();
$aicxa_counts = AICXA_Analytics::overview();
$aicxa_totals = array(
	'visitors'      => $aicxa_counts['visitors'],
	'leads'         => $aicxa_counts['leads_total'],
	'conversations' => $aicxa_counts['conversations'],
	'messages'      => $aicxa_counts['messages'],
	'knowledge'     => $aicxa_counts['knowledge_total'],
);
?>
<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Download a CSV file', 'ai-customer-experience' ); ?></h3>
	</header>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aicxa-export">
		<input type="hidden" name="action" value="aicxa_export">
		<?php wp_nonce_field( 'aicxa_export' ); ?>
		<fieldset class="aicxa-export__types">
			<legend class="aicxa-field__title"><?php esc_html_e( 'What to export', 'ai-customer-experience' ); ?></legend>
			<?php $aicxa_first = true; ?>
			<?php foreach ( $aicxa_types as $aicxa_key => $aicxa_type ) : ?>
				<label class="aicxa-export__type">
					<input type="radio" name="type" value="<?php echo esc_attr( $aicxa_key ); ?>" <?php checked( $aicxa_first ); ?> data-aicxa-export-type data-contact="<?php echo $aicxa_type['contact'] ? '1' : '0'; ?>" data-dated="<?php echo 'knowledge' === $aicxa_key ? '0' : '1'; ?>" data-leads="<?php echo 'leads' === $aicxa_key ? '1' : '0'; ?>">
					<span>
						<strong><?php echo esc_html( $aicxa_type['label'] ); ?></strong>
						<span class="aicxa-muted">(<?php echo esc_html( sprintf( /* translators: %s: number of records. */ __( '%s in total', 'ai-customer-experience' ), number_format_i18n( $aicxa_totals[ $aicxa_key ] ) ) ); ?>)</span><br>
						<span class="aicxa-muted aicxa-small"><?php echo esc_html( $aicxa_type['description'] ); ?></span>
					</span>
				</label>
				<?php $aicxa_first = false; ?>
			<?php endforeach; ?>
		</fieldset>

		<div class="aicxa-filters__row" data-aicxa-export-dates>
			<span class="aicxa-field__title"><?php esc_html_e( 'Period', 'ai-customer-experience' ); ?></span>
			<label><?php esc_html_e( 'from', 'ai-customer-experience' ); ?> <input type="date" name="from" value=""></label>
			<label><?php esc_html_e( 'to', 'ai-customer-experience' ); ?> <input type="date" name="to" value=""></label>
			<span class="aicxa-muted aicxa-small"><?php esc_html_e( 'Leave both empty to export everything.', 'ai-customer-experience' ); ?></span>
		</div>

		<div class="aicxa-filters__row" data-aicxa-export-leads hidden>
			<label><span class="aicxa-field__title"><?php esc_html_e( 'Lead status', 'ai-customer-experience' ); ?></span>
				<select name="lead_status">
					<option value=""><?php esc_html_e( 'All lead statuses', 'ai-customer-experience' ); ?></option>
					<?php foreach ( AICXA_Analytics::lead_status_labels() as $aicxa_key => $aicxa_label ) : ?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>"><?php echo esc_html( $aicxa_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>

		<div class="aicxa-filters__row" data-aicxa-export-contact>
			<label>
				<input type="checkbox" name="contact" value="1">
				<?php esc_html_e( 'Include contact details (name, email, phone, company)', 'ai-customer-experience' ); ?>
			</label>
		</div>
		<p class="aicxa-muted aicxa-small"><?php esc_html_e( 'Exports contain personal data when contact details or message text are included. Store and share the file securely and delete it when no longer needed. Times are in UTC.', 'ai-customer-experience' ); ?></p>

		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Download CSV', 'ai-customer-experience' ); ?></button></p>
	</form>
</section>

<section class="aicxa-card">
	<header class="aicxa-card__head"><h3><?php esc_html_e( 'Personal data requests', 'ai-customer-experience' ); ?></h3></header>
	<p><?php esc_html_e( 'To export or erase the chat data of one person who gave their email address in the chat, use the WordPress privacy tools. Chat profiles and conversations are included automatically.', 'ai-customer-experience' ); ?></p>
	<?php if ( current_user_can( 'export_others_personal_data' ) ) : ?>
		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Export Personal Data', 'ai-customer-experience' ); ?></a>
			<?php if ( current_user_can( 'erase_others_personal_data' ) ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'erase-personal-data.php' ) ); ?>"><?php esc_html_e( 'Erase Personal Data', 'ai-customer-experience' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</section>
