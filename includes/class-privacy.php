<?php
/**
 * Integration with WordPress privacy tools (Tools → Export / Erase Personal Data)
 * and the suggested privacy policy text.
 *
 * Personal data is found by the email address a visitor entered in the chat
 * contact form. Anonymous visitors who never gave an email cannot be found
 * this way; administrators can delete them from the Visitors & Leads screen.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy integration.
 */
final class AICXA_Privacy {

	const PER_PAGE = 20;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['ai-customer-experience'] = array(
			'exporter_friendly_name' => __( 'Website chat (AI Customer Experience Assistant)', 'ai-customer-experience' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['ai-customer-experience'] = array(
			'eraser_friendly_name' => __( 'Website chat (AI Customer Experience Assistant)', 'ai-customer-experience' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports visitor profiles and their messages for an email address.
	 *
	 * Page 1 exports the profiles; each following page exports one conversation.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email, $page = 1 ) {
		$visitors = AICXA_Visitors::find_by_email( sanitize_email( $email ) );
		$data     = array();

		if ( 1 === (int) $page ) {
			foreach ( $visitors as $visitor ) {
				$fields = array(
					array(
						'name'  => __( 'Name', 'ai-customer-experience' ),
						'value' => (string) $visitor->name,
					),
					array(
						'name'  => __( 'Email', 'ai-customer-experience' ),
						'value' => (string) $visitor->email,
					),
					array(
						'name'  => __( 'Phone', 'ai-customer-experience' ),
						'value' => (string) $visitor->phone,
					),
					array(
						'name'  => __( 'First visit', 'ai-customer-experience' ),
						'value' => (string) $visitor->first_seen,
					),
					array(
						'name'  => __( 'Last visit', 'ai-customer-experience' ),
						'value' => (string) $visitor->last_seen,
					),
					array(
						'name'  => __( 'Consent given', 'ai-customer-experience' ),
						'value' => (string) $visitor->consent_at,
					),
				);
				$data[] = array(
					'group_id'    => 'aicxa-visitor',
					'group_label' => __( 'Website chat profile', 'ai-customer-experience' ),
					'item_id'     => 'aicxa-visitor-' . $visitor->id,
					'data'        => array_values(
						array_filter(
							$fields,
							function ( $field ) {
								return '' !== $field['value'];
							}
						)
					),
				);
			}
		}

		$conversations = array();
		foreach ( $visitors as $visitor ) {
			$conversations = array_merge( $conversations, AICXA_Conversations::for_visitor_list( (int) $visitor->id ) );
		}
		$index = (int) $page - 2;
		if ( $index >= 0 && isset( $conversations[ $index ] ) ) {
			$conversation = $conversations[ $index ];
			$fields       = array();
			foreach ( AICXA_Conversations::messages( (int) $conversation->id, 2000 ) as $message ) {
				$fields[] = array(
					'name'  => $message->created_at . ' — ' . ( 'visitor' === $message->sender_type ? __( 'Visitor', 'ai-customer-experience' ) : __( 'Automated reply', 'ai-customer-experience' ) ),
					'value' => (string) $message->message_content,
				);
			}
			$data[] = array(
				'group_id'    => 'aicxa-conversations',
				'group_label' => __( 'Website chat conversations', 'ai-customer-experience' ),
				'item_id'     => 'aicxa-conversation-' . $conversation->id,
				'data'        => $fields,
			);
		}

		return array(
			'data' => $data,
			'done' => ( (int) $page - 1 ) >= count( $conversations ),
		);
	}

	/**
	 * Erases visitors (with conversations, messages, activity and notes) for an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{items_removed:int,items_retained:bool,messages:array,done:bool}
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- signature required by WordPress; each call erases the next batch.
		$visitors = AICXA_Visitors::find_by_email( sanitize_email( $email ) );
		$ids      = array_slice( wp_list_pluck( $visitors, 'id' ), 0, self::PER_PAGE );
		$removed  = $ids ? AICXA_Visitors::delete( array_map( 'intval', $ids ) ) : 0;
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $visitors ) <= self::PER_PAGE,
		);
	}

	/**
	 * Suggested privacy policy text (Settings → Privacy → Policy Guide).
	 *
	 * @return void
	 */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'When you use the chat on this website, the messages you write and the automated replies are stored on this website so the conversation can continue across pages and our team can review it.', 'ai-customer-experience' ) . '</p>'
			. '<p>' . esc_html__( 'A random identifier is saved in your browser (local storage) to recognise your chat on later visits. After you have opened the chat, the pages you view on this website are recorded with your chat history.', 'ai-customer-experience' ) . '</p>'
			. '<p>' . esc_html__( 'If you choose to leave your contact details (name, email, optionally phone), they are stored with your conversation so we can contact you. Your IP address is not stored; it is only used temporarily to prevent abuse.', 'ai-customer-experience' ) . '</p>'
			. '<p>' . esc_html__( 'Chat replies are automated: they come from predefined answers and a search of this website. No chat data is sent to external services.', 'ai-customer-experience' ) . '</p>';
		wp_add_privacy_policy_content( __( 'AI Customer Experience Assistant', 'ai-customer-experience' ), wp_kses_post( $text ) );
	}
}
