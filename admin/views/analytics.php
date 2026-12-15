<?php
/**
 * Analytics. Every figure is calculated from this site's plugin tables.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_f       = AICXA_Admin_Crm::filters( array( 'range', 'from', 'to' ) );
$aicxa_range   = AICXA_Analytics::date_range( $aicxa_f['range'] ? $aicxa_f['range'] : '30', $aicxa_f['from'], $aicxa_f['to'] );
$aicxa_r       = AICXA_Analytics::range( $aicxa_range['from'], $aicxa_range['to'] );
$aicxa_all     = AICXA_Analytics::overview();
$aicxa_status  = AICXA_Analytics::conversation_status_counts();
$aicxa_ilabels = AICXA_Analytics::indexing_status_labels();
$aicxa_fmt     = get_option( 'date_format' );
$aicxa_label   = function ( $ymd ) use ( $aicxa_fmt ) {
	$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, wp_timezone() );
	return $d ? wp_date( $aicxa_fmt, $d->getTimestamp() ) : $ymd;
};
$aicxa_sources = array(
	'knowledge'  => __( 'Answered from website content', 'ai-customer-experience' ),
	'predefined' => __( 'Predefined replies', 'ai-customer-experience' ),
	'fallback'   => __( 'Default reply (no match found)', 'ai-customer-experience' ),
	'contact'    => __( 'Requests to be contacted', 'ai-customer-experience' ),
	'greeting'   => __( 'Greetings', 'ai-customer-experience' ),
	'thanks'     => __( 'Thanks', 'ai-customer-experience' ),
);
?>
<section class="aicxa-card">
	<form method="get" class="aicxa-filters aicxa-range" aria-label="<?php esc_attr_e( 'Date range', 'ai-customer-experience' ); ?>">
		<input type="hidden" name="page" value="aicxa-analytics">
		<div class="aicxa-filters__row">
			<label><?php esc_html_e( 'Period', 'ai-customer-experience' ); ?>
				<select name="range" data-aicxa-range>
					<?php
					$aicxa_options = array(
						'7'      => __( 'Last 7 days', 'ai-customer-experience' ),
						'30'     => __( 'Last 30 days', 'ai-customer-experience' ),
						'90'     => __( 'Last 90 days', 'ai-customer-experience' ),
						'365'    => __( 'Last 12 months', 'ai-customer-experience' ),
						'custom' => __( 'Custom dates', 'ai-customer-experience' ),
					);
					foreach ( $aicxa_options as $aicxa_key => $aicxa_text ) :
						?>
						<option value="<?php echo esc_attr( $aicxa_key ); ?>" <?php selected( $aicxa_range['range'], (string) $aicxa_key ); ?>><?php echo esc_html( $aicxa_text ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'from', 'ai-customer-experience' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $aicxa_range['from'] ); ?>"></label>
			<label><?php esc_html_e( 'to', 'ai-customer-experience' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $aicxa_range['to'] ); ?>"></label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Show', 'ai-customer-experience' ); ?></button>
			<span class="aicxa-muted">
				<?php
				/* translators: 1: start date, 2: end date. */
				echo esc_html( sprintf( __( '%1$s – %2$s', 'ai-customer-experience' ), $aicxa_label( $aicxa_range['from'] ), $aicxa_label( $aicxa_range['to'] ) ) );
				?>
			</span>
		</div>
	</form>
</section>

<?php
$aicxa_cards = array(
	array( __( 'New visitors', 'ai-customer-experience' ), $aicxa_r['visitors'], 'users', __( 'Opened the chat for the first time', 'ai-customer-experience' ) ),
	array( __( 'Conversations started', 'ai-customer-experience' ), $aicxa_r['conversations'], 'chat', '' ),
	array( __( 'Visitor messages', 'ai-customer-experience' ), $aicxa_r['visitor_messages'], 'chat', '' ),
	array( __( 'Automated replies', 'ai-customer-experience' ), $aicxa_r['bot_messages'], 'chat', '' ),
	array( __( 'New leads', 'ai-customer-experience' ), $aicxa_r['leads'], 'users', '' ),
	array( __( 'Details entered before chatting', 'ai-customer-experience' ), isset( $aicxa_r['details_forms'] ) ? $aicxa_r['details_forms'] : 0, 'check', '' ),
	array( __( 'Contact forms submitted', 'ai-customer-experience' ), $aicxa_r['contact_forms'], 'check', '' ),
);
?>
<section class="aicxa-grid aicxa-grid--stats" aria-label="<?php esc_attr_e( 'Figures for the selected period', 'ai-customer-experience' ); ?>">
	<?php foreach ( $aicxa_cards as $aicxa_card ) : ?>
		<div class="aicxa-card aicxa-stat"<?php echo $aicxa_card[3] ? ' title="' . esc_attr( $aicxa_card[3] ) . '"' : ''; ?>>
			<span class="aicxa-stat__icon"><?php echo wp_kses( AICXA_Admin::icon( $aicxa_card[2] ), AICXA_Admin::svg_kses() ); ?></span>
			<span class="aicxa-stat__label"><?php echo esc_html( $aicxa_card[0] ); ?></span>
			<span class="aicxa-stat__value" data-aicxa-stat="<?php echo esc_attr( sanitize_title( $aicxa_card[0] ) ); ?>"><?php echo esc_html( number_format_i18n( $aicxa_card[1] ) ); ?></span>
		</div>
	<?php endforeach; ?>
</section>

<section class="aicxa-card">
	<header class="aicxa-card__head">
		<h3><?php esc_html_e( 'Conversation activity', 'ai-customer-experience' ); ?></h3>
		<span class="aicxa-legend">
			<span class="aicxa-legend__item aicxa-legend__item--conv"><?php esc_html_e( 'Conversations', 'ai-customer-experience' ); ?></span>
			<span class="aicxa-legend__item aicxa-legend__item--lead"><?php esc_html_e( 'New leads', 'ai-customer-experience' ); ?></span>
		</span>
	</header>
	<?php
	$aicxa_days  = $aicxa_r['daily'];
	$aicxa_max   = 1;
	$aicxa_total = 0;
	foreach ( $aicxa_days as $aicxa_day ) {
		$aicxa_max    = max( $aicxa_max, $aicxa_day['conversations'], $aicxa_day['leads'] );
		$aicxa_total += $aicxa_day['conversations'] + $aicxa_day['leads'];
	}
	// Long ranges are grouped by week so the bars stay readable.
	$aicxa_bucket = count( $aicxa_days ) > 92 ? 7 : 1;
	$aicxa_bars   = array();
	$aicxa_i      = 0;
	foreach ( $aicxa_days as $aicxa_ymd => $aicxa_day ) {
		$aicxa_k = (int) floor( $aicxa_i / $aicxa_bucket );
		if ( ! isset( $aicxa_bars[ $aicxa_k ] ) ) {
			$aicxa_bars[ $aicxa_k ] = array(
				'label'         => $aicxa_ymd,
				'conversations' => 0,
				'leads'         => 0,
			);
		}
		$aicxa_bars[ $aicxa_k ]['conversations'] += $aicxa_day['conversations'];
		$aicxa_bars[ $aicxa_k ]['leads']         += $aicxa_day['leads'];
		++$aicxa_i;
	}
	$aicxa_max = 1;
	foreach ( $aicxa_bars as $aicxa_bar ) {
		$aicxa_max = max( $aicxa_max, $aicxa_bar['conversations'], $aicxa_bar['leads'] );
	}
	?>
	<?php if ( 0 === $aicxa_total ) : ?>
		<div class="aicxa-empty">
			<?php echo wp_kses( AICXA_Admin::icon( 'chart' ), AICXA_Admin::svg_kses() ); ?>
			<p class="aicxa-empty__title"><?php esc_html_e( 'No conversations in this period', 'ai-customer-experience' ); ?></p>
		</div>
	<?php else : ?>
		<?php
		$aicxa_n     = count( $aicxa_bars );
		$aicxa_w     = 720;
		$aicxa_h     = 180;
		$aicxa_slot  = $aicxa_w / max( 1, $aicxa_n );
		$aicxa_bar_w = max( 1.5, min( 18, $aicxa_slot * 0.36 ) );
		?>
		<svg class="aicxa-chart" viewBox="0 0 <?php echo esc_attr( $aicxa_w ); ?> <?php echo esc_attr( $aicxa_h + 24 ); ?>" role="img" aria-label="<?php esc_attr_e( 'Conversations and new leads per day. The same figures are in the table below.', 'ai-customer-experience' ); ?>" preserveAspectRatio="none">
			<line x1="0" y1="<?php echo esc_attr( $aicxa_h ); ?>" x2="<?php echo esc_attr( $aicxa_w ); ?>" y2="<?php echo esc_attr( $aicxa_h ); ?>" class="aicxa-chart__axis"/>
			<?php foreach ( array_values( $aicxa_bars ) as $aicxa_idx => $aicxa_bar ) : ?>
				<?php
				$aicxa_x  = $aicxa_idx * $aicxa_slot + ( $aicxa_slot - 2 * $aicxa_bar_w ) / 2;
				$aicxa_hc = round( ( $aicxa_bar['conversations'] / $aicxa_max ) * ( $aicxa_h - 10 ), 1 );
				$aicxa_hl = round( ( $aicxa_bar['leads'] / $aicxa_max ) * ( $aicxa_h - 10 ), 1 );
				?>
				<g>
					<title><?php echo esc_html( $aicxa_label( $aicxa_bar['label'] ) . ': ' . sprintf( /* translators: 1: conversations, 2: leads. */ __( '%1$d conversations, %2$d new leads', 'ai-customer-experience' ), $aicxa_bar['conversations'], $aicxa_bar['leads'] ) ); ?></title>
					<rect class="aicxa-chart__conv" x="<?php echo esc_attr( round( $aicxa_x, 1 ) ); ?>" y="<?php echo esc_attr( $aicxa_h - $aicxa_hc ); ?>" width="<?php echo esc_attr( round( $aicxa_bar_w, 1 ) ); ?>" height="<?php echo esc_attr( $aicxa_hc ); ?>" rx="2"/>
					<rect class="aicxa-chart__lead" x="<?php echo esc_attr( round( $aicxa_x + $aicxa_bar_w, 1 ) ); ?>" y="<?php echo esc_attr( $aicxa_h - $aicxa_hl ); ?>" width="<?php echo esc_attr( round( $aicxa_bar_w, 1 ) ); ?>" height="<?php echo esc_attr( $aicxa_hl ); ?>" rx="2"/>
				</g>
			<?php endforeach; ?>
			<text x="0" y="<?php echo esc_attr( $aicxa_h + 18 ); ?>" class="aicxa-chart__label"><?php echo esc_html( $aicxa_label( $aicxa_range['from'] ) ); ?></text>
			<text x="<?php echo esc_attr( $aicxa_w ); ?>" y="<?php echo esc_attr( $aicxa_h + 18 ); ?>" text-anchor="end" class="aicxa-chart__label"><?php echo esc_html( $aicxa_label( $aicxa_range['to'] ) ); ?></text>
		</svg>
		<details class="aicxa-chart-table">
			<summary><?php echo esc_html( 7 === $aicxa_bucket ? __( 'Show weekly figures as a table', 'ai-customer-experience' ) : __( 'Show daily figures as a table', 'ai-customer-experience' ) ); ?></summary>
			<div class="aicxa-table-wrap">
				<table class="aicxa-table">
					<thead><tr>
						<th scope="col"><?php echo esc_html( 7 === $aicxa_bucket ? __( 'Week starting', 'ai-customer-experience' ) : __( 'Date', 'ai-customer-experience' ) ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Conversations', 'ai-customer-experience' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'New leads', 'ai-customer-experience' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( $aicxa_bars as $aicxa_bar ) : ?>
							<tr>
								<td><?php echo esc_html( $aicxa_label( $aicxa_bar['label'] ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $aicxa_bar['conversations'] ) ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $aicxa_bar['leads'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</details>
	<?php endif; ?>
</section>

<div class="aicxa-grid aicxa-grid--two">
	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Lead pipeline', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php esc_html_e( 'All time', 'ai-customer-experience' ); ?></span>
		</header>
		<?php if ( 0 === $aicxa_all['leads_total'] ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'No leads yet.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<ul class="aicxa-bars">
				<?php foreach ( AICXA_Analytics::lead_status_labels() as $aicxa_status_key => $aicxa_text ) : ?>
					<?php $aicxa_pct = round( 100 * $aicxa_all['leads'][ $aicxa_status_key ] / $aicxa_all['leads_total'] ); ?>
					<li>
						<a class="aicxa-bars__label" href="<?php echo esc_url( admin_url( 'admin.php?page=aicxa-visitors&lead_status=' . $aicxa_status_key ) ); ?>"><?php echo esc_html( $aicxa_text ); ?></a>
						<span class="aicxa-bars__track"><span class="aicxa-bars__fill" style="width:<?php echo esc_attr( $aicxa_pct ); ?>%"></span></span>
						<span class="aicxa-bars__value"><?php echo esc_html( number_format_i18n( $aicxa_all['leads'][ $aicxa_status_key ] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="aicxa-muted aicxa-small">
				<?php
				$aicxa_conv_rate = $aicxa_all['leads_total'] ? round( 100 * $aicxa_all['leads']['converted'] / $aicxa_all['leads_total'], 1 ) : 0;
				/* translators: 1: total leads, 2: converted percentage. */
				echo esc_html( sprintf( __( '%1$s leads in total; %2$s%% marked as converted.', 'ai-customer-experience' ), number_format_i18n( $aicxa_all['leads_total'] ), number_format_i18n( $aicxa_conv_rate, 1 ) ) );
				?>
			</p>
		<?php endif; ?>
	</section>

	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'How visitor messages were answered', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php esc_html_e( 'Selected period', 'ai-customer-experience' ); ?></span>
		</header>
		<?php $aicxa_src_total = array_sum( $aicxa_r['sources'] ); ?>
		<?php if ( 0 === $aicxa_src_total ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'No automated replies in this period.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<ul class="aicxa-bars">
				<?php foreach ( $aicxa_sources as $aicxa_key => $aicxa_text ) : ?>
					<?php $aicxa_pct = round( 100 * $aicxa_r['sources'][ $aicxa_key ] / $aicxa_src_total ); ?>
					<li>
						<span class="aicxa-bars__label"><?php echo esc_html( $aicxa_text ); ?></span>
						<span class="aicxa-bars__track"><span class="aicxa-bars__fill" style="width:<?php echo esc_attr( $aicxa_pct ); ?>%"></span></span>
						<span class="aicxa-bars__value"><?php echo esc_html( number_format_i18n( $aicxa_r['sources'][ $aicxa_key ] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="aicxa-muted aicxa-small"><?php esc_html_e( 'A high share of default replies means visitors ask about things your pages or predefined replies do not cover yet.', 'ai-customer-experience' ); ?></p>
		<?php endif; ?>
	</section>
</div>

<div class="aicxa-grid aicxa-grid--two">
	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Pages where conversations start', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php esc_html_e( 'Selected period', 'ai-customer-experience' ); ?></span>
		</header>
		<?php if ( ! $aicxa_r['top_pages'] ) : ?>
			<p class="aicxa-muted"><?php esc_html_e( 'No conversations in this period.', 'ai-customer-experience' ); ?></p>
		<?php else : ?>
			<table class="aicxa-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Page', 'ai-customer-experience' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Conversations', 'ai-customer-experience' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $aicxa_r['top_pages'] as $aicxa_page ) : ?>
						<tr>
							<td><a class="aicxa-url" href="<?php echo esc_url( $aicxa_page['source_url'] ); ?>"><?php echo esc_html( $aicxa_page['title'] ? $aicxa_page['title'] : $aicxa_page['source_url'] ); ?></a></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $aicxa_page['c'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>

	<section class="aicxa-card">
		<header class="aicxa-card__head">
			<h3><?php esc_html_e( 'Totals', 'ai-customer-experience' ); ?></h3>
			<span class="aicxa-muted"><?php esc_html_e( 'All time', 'ai-customer-experience' ); ?></span>
		</header>
		<dl class="aicxa-deflist">
			<dt><?php esc_html_e( 'Visitors', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $aicxa_all['visitors'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Conversations', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( sprintf( /* translators: 1: total, 2: open, 3: closed, 4: archived. */ __( '%1$s (open %2$s, closed %3$s, archived %4$s)', 'ai-customer-experience' ), number_format_i18n( $aicxa_all['conversations'] ), number_format_i18n( $aicxa_status['open'] ), number_format_i18n( $aicxa_status['closed'] ), number_format_i18n( $aicxa_status['archived'] ) ) ); ?></dd>
			<dt><?php esc_html_e( 'Messages', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $aicxa_all['messages'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Leads', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $aicxa_all['leads_total'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Indexed pages and posts', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $aicxa_all['indexed_pages'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Indexed products', 'ai-customer-experience' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $aicxa_all['indexed_products'] ) ); ?></dd>
		</dl>
		<h4 class="aicxa-subhead"><?php esc_html_e( 'Content indexing status', 'ai-customer-experience' ); ?></h4>
		<ul class="aicxa-statuslist">
			<?php foreach ( $aicxa_all['indexing'] as $aicxa_key => $aicxa_count ) : ?>
				<li>
					<span class="aicxa-pill aicxa-pill--<?php echo esc_attr( $aicxa_key ); ?>"><?php echo esc_html( $aicxa_ilabels[ $aicxa_key ] ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $aicxa_count ) ); ?></strong>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>
