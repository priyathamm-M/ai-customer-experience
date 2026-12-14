<?php
/**
 * A single settings section shown as its own page (Chat Widget, Voice Interface).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$aicxa_settings_section = $section['section'];

if ( 'voice' === $aicxa_settings_section ) {
	AICXA_Admin::notice( __( 'Live voice conversations are a Phase 2 feature. In Phase 1 the voice interface is a visual placeholder: it never requests microphone access and never processes audio.', 'ai-customer-experience' ), 'info' );
}

require AICXA_PLUGIN_DIR . 'admin/views/partials/settings-form.php';
