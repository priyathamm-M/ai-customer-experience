<?php
/**
 * Common admin layout: opening markup with sidebar navigation.
 *
 * Expects $section (current section array).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_sections = AICXA_Admin::sections();
?>
<div class="wrap aicxa-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( $section['title'] ); ?></h1>
	<?php // Core admin notices attach after the first heading in .wrap; this keeps them above the app frame. ?>
	<hr class="wp-header-end">
	<div class="aicxa-app">
		<nav class="aicxa-sidebar" aria-label="<?php esc_attr_e( 'Customer Experience navigation', 'ai-customer-experience' ); ?>">
			<div class="aicxa-brand">
				<span class="aicxa-brand__mark" aria-hidden="true"><?php echo wp_kses( AICXA_Admin::icon( 'chat' ), AICXA_Admin::svg_kses() ); ?></span>
				<span class="aicxa-brand__text">
					<strong><?php esc_html_e( 'Customer Experience', 'ai-customer-experience' ); ?></strong>
					<small><?php echo esc_html( sprintf( /* translators: %s: version. */ __( 'Version %s', 'ai-customer-experience' ), AICXA_VERSION ) ); ?></small>
				</span>
			</div>
			<ul class="aicxa-nav">
				<?php foreach ( $aicxa_sections as $aicxa_key => $aicxa_item ) : ?>
					<?php
					if ( ! current_user_can( $aicxa_item['cap'] ) ) {
						continue;
					}
					$aicxa_active = ( $aicxa_key === $section['key'] );
					?>
					<li>
						<a class="aicxa-nav__link<?php echo $aicxa_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $aicxa_item['slug'] ) ); ?>"<?php echo $aicxa_active ? ' aria-current="page"' : ''; ?>>
							<?php echo wp_kses( AICXA_Admin::icon( $aicxa_item['icon'] ), AICXA_Admin::svg_kses() ); ?>
							<span><?php echo esc_html( $aicxa_item['title'] ); ?></span>
							<?php if ( ! empty( $aicxa_item['milestone'] ) ) : ?>
								<span class="aicxa-nav__soon"><?php esc_html_e( 'Soon', 'ai-customer-experience' ); ?></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="aicxa-sidebar__foot">
				<span class="aicxa-pill aicxa-pill--neutral"><?php esc_html_e( 'Phase 1 · Local data only', 'ai-customer-experience' ); ?></span>
			</div>
		</nav>
		<main class="aicxa-main">
			<header class="aicxa-header">
				<div>
					<h2 class="aicxa-header__title"><?php echo esc_html( $section['title'] ); ?></h2>
				</div>
			</header>
			<?php AICXA_Admin::render_query_notice(); ?>
