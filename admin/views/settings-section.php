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
	AICXA_Admin::notice( __( 'Voice conversations are not available in this version. When enabled, the voice button only tells visitors that voice is not available yet: it never requests microphone access and never records or processes audio.', 'ai-customer-experience' ), 'info' );
}
if ( 'chat' === $aicxa_settings_section ) {
	AICXA_Admin::notice( __( 'Replies are automated: predefined replies, answers built from passages found by a local search of your Knowledge Base, and the default reply. No AI service is used, and every reply is labelled "Automated reply" for visitors.', 'ai-customer-experience' ), 'info' );
}

require AICXA_PLUGIN_DIR . 'admin/views/partials/settings-form.php';
