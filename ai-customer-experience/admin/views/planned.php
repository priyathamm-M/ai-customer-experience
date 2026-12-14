<?php
/**
 * Planned-section state for modules delivered in later milestones.
 *
 * This is deliberately not a mock-up: it states what the section will contain
 * and when, without showing fake data.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="aicxa-card aicxa-planned">
	<div class="aicxa-empty aicxa-empty--large">
		<?php echo wp_kses( AICXA_Admin::icon( $section['icon'] ), AICXA_Admin::svg_kses() ); ?>
		<p class="aicxa-empty__title">
			<?php
			/* translators: 1: section title, 2: milestone number. */
			echo esc_html( sprintf( __( '%1$s will be available in Milestone %2$d', 'ai-customer-experience' ), $section['title'], $section['milestone'] ) );
			?>
		</p>
		<p><?php echo esc_html( $section['summary'] ); ?></p>
	</div>
</section>
