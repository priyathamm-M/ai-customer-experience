<?php
/**
 * Centralized settings: schema, defaults, sanitization and access.
 *
 * Every setting is declared once in schema(). Admin forms are rendered from
 * the schema and every saved value passes through a type-specific sanitizer.
 * There are intentionally no API key, provider or model settings in Phase 1.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings manager.
 */
final class AICXA_Settings {

	const OPTION = 'aicxa_settings';
	const GROUP  = 'aicxa_settings_group';

	const PENDING_UPGRADE = 'aicxa_settings_upgrade_from';

	/** Plugin version whose default-text updates have been applied. */
	const TEXTS_VERSION = 'aicxa_settings_texts';

	/**
	 * Request-level cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Settings sections (tabs) in display order.
	 *
	 * @return array<string,string>
	 */
	public static function sections() {
		return array(
			'general' => __( 'General', 'ai-customer-experience' ),
			'chat'    => __( 'Chat', 'ai-customer-experience' ),
			'contact' => __( 'Contact options', 'ai-customer-experience' ),
			'voice'   => __( 'Voice', 'ai-customer-experience' ),
			'scanner' => __( 'Content Scanner', 'ai-customer-experience' ),
			'data'    => __( 'Data & Privacy', 'ai-customer-experience' ),
		);
	}

	/**
	 * Settings schema.
	 *
	 * Keys per field: section, type, default, label, description, and for some
	 * types: options, min, max.
	 *
	 * @return array<string,array>
	 */
	public static function schema() {
		return array(
			// General.
			'enabled'                     => array(
				'section'     => 'general',
				'type'        => 'bool',
				'default'     => true,
				'label'       => __( 'Enable plugin features', 'ai-customer-experience' ),
				'description' => __( 'When off, the chat widget and voice interface are not shown on the website. Admin screens and stored data remain available.', 'ai-customer-experience' ),
			),
			'assistant_name'              => array(
				'section'     => 'general',
				'type'        => 'text',
				'default'     => __( 'Assistant', 'ai-customer-experience' ),
				'label'       => __( 'Assistant display name', 'ai-customer-experience' ),
				'description' => __( 'Shown to visitors in the chat header.', 'ai-customer-experience' ),
			),
			'assistant_intro'             => array(
				'section'     => 'general',
				'type'        => 'textarea',
				'default'     => __( "I'm the {name}. I provide automated answers about our services, hours and how to reach the team.", 'ai-customer-experience' ),
				'label'       => __( 'Assistant introduction', 'ai-customer-experience' ),
				'description' => __( 'Reply to "Who are you?", "Are you a person?", "Are you Google support?" and similar questions. {name} is replaced by the assistant display name. Do not describe the assistant as AI: replies are local and automated.', 'ai-customer-experience' ),
			),
			'welcome_message'             => array(
				'section' => 'general',
				'type'    => 'textarea',
				'default' => __( 'Hi! How can we help you today?', 'ai-customer-experience' ),
				'label'   => __( 'Default welcome message', 'ai-customer-experience' ),
			),
			'widget_visibility'           => array(
				'section' => 'general',
				'type'    => 'select',
				'default' => 'everyone',
				'options' => array(
					'everyone'   => __( 'All visitors', 'ai-customer-experience' ),
					'logged_out' => __( 'Logged-out visitors only', 'ai-customer-experience' ),
					'logged_in'  => __( 'Logged-in users only', 'ai-customer-experience' ),
					'admins'     => __( 'Administrators only (preview before going live)', 'ai-customer-experience' ),
				),
				'label'   => __( 'Widget visibility', 'ai-customer-experience' ),
			),

			// Chat.
			'position'                    => array(
				'section' => 'chat',
				'type'    => 'select',
				'default' => 'bottom-right',
				'options' => array(
					'bottom-right' => __( 'Bottom right', 'ai-customer-experience' ),
					'bottom-left'  => __( 'Bottom left', 'ai-customer-experience' ),
				),
				'label'   => __( 'Widget position', 'ai-customer-experience' ),
			),
			'launcher_offset_x'           => array(
				'section' => 'chat',
				'type'    => 'int',
				'default' => 20,
				'min'     => 0,
				'max'     => 200,
				'label'   => __( 'Launcher distance from the side (px)', 'ai-customer-experience' ),
			),
			'launcher_offset_y'           => array(
				'section' => 'chat',
				'type'    => 'int',
				'default' => 20,
				'min'     => 0,
				'max'     => 300,
				'label'   => __( 'Launcher distance from the bottom (px)', 'ai-customer-experience' ),
			),
			'launcher_keep_clear'         => array(
				'section'     => 'chat',
				'type'        => 'selector',
				'default'     => 'footer a, footer button, [role="contentinfo"] a, .back-to-top, #back-to-top, .scroll-to-top, #scroll-top',
				'label'       => __( 'Keep the launcher clear of', 'ai-customer-experience' ),
				'description' => __( 'CSS selectors of website controls the launcher must not cover, such as footer social links or a back-to-top button. When one of them is under the launcher, the launcher moves up just far enough to uncover it. Leave empty to turn this off.', 'ai-customer-experience' ),
			),
			'primary_color'               => array(
				'section'     => 'chat',
				'type'        => 'color',
				'default'     => '#2563eb',
				'label'       => __( 'Primary color', 'ai-customer-experience' ),
				'description' => __( 'Launcher, header and visitor messages.', 'ai-customer-experience' ),
			),
			'secondary_color'             => array(
				'section'     => 'chat',
				'type'        => 'color',
				'default'     => '#f1f5f9',
				'label'       => __( 'Secondary color', 'ai-customer-experience' ),
				'description' => __( 'Assistant message background.', 'ai-customer-experience' ),
			),
			'avatar_id'                   => array(
				'section'     => 'chat',
				'type'        => 'image',
				'default'     => 0,
				'label'       => __( 'Assistant avatar', 'ai-customer-experience' ),
				'description' => __( 'Square image, at least 96×96 px. Leave empty to use the default icon.', 'ai-customer-experience' ),
			),
			'launcher_icon'               => array(
				'section' => 'chat',
				'type'    => 'select',
				'default' => 'chat',
				'options' => array(
					'chat'    => __( 'Chat bubble', 'ai-customer-experience' ),
					'message' => __( 'Message', 'ai-customer-experience' ),
					'help'    => __( 'Question mark', 'ai-customer-experience' ),
					'headset' => __( 'Headset', 'ai-customer-experience' ),
				),
				'label'   => __( 'Launcher icon', 'ai-customer-experience' ),
			),
			'show_on_desktop'             => array(
				'section' => 'chat',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show on desktop', 'ai-customer-experience' ),
			),
			'show_on_mobile'              => array(
				'section' => 'chat',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Show on mobile', 'ai-customer-experience' ),
			),
			'demo_notice'                 => array(
				'section'     => 'chat',
				'type'        => 'bool',
				'default'     => true,
				'label'       => __( 'Show "automated replies" notice in the chat window', 'ai-customer-experience' ),
				'description' => __( 'Every reply is always labelled "Automated reply". This adds a banner at the top of the chat window explaining that replies are automated and not written by a person or by AI.', 'ai-customer-experience' ),
			),
			'fallback_reply'              => array(
				'section'     => 'chat',
				'type'        => 'textarea',
				'default'     => __( "I couldn't find an approved answer to that. I can help with questions about our services, opening hours and how to reach the team. For anything else, please contact our team.", 'ai-customer-experience' ),
				'label'       => __( 'Default reply (no answer found)', 'ai-customer-experience' ),
				'description' => __( 'Sent when no predefined reply or website content matches, and for questions unrelated to the business. The contact options (Contact Options tab) are added below it. Do not promise that someone will reply, call back or has been notified.', 'ai-customer-experience' ),
			),
			'boundary_reply'              => array(
				'section'     => 'chat',
				'type'        => 'textarea',
				'default'     => __( 'I can only share approved public company information. For business inquiries, please contact our team.', 'ai-customer-experience' ),
				'label'       => __( 'Reply to requests for private information', 'ai-customer-experience' ),
				'description' => __( 'Sent instead of searching when a visitor asks for private information: company finances, personal contact details of owners or staff, client records, contracts, invoices, passwords, API keys, internal settings, or other visitors\' conversations and leads. When the same message also asks something public, the public part is answered first.', 'ai-customer-experience' ),
			),
			'kb_answers'                  => array(
				'section'     => 'chat',
				'type'        => 'bool',
				'default'     => true,
				'label'       => __( 'Answer from website content', 'ai-customer-experience' ),
				'description' => __( 'When a question matches indexed content, answer with the most relevant passages and link to their pages as sources. Uses a local search of the Knowledge Base (published, included content only); no AI.', 'ai-customer-experience' ),
			),
			'predefined_replies'          => array(
				'section'     => 'chat',
				'type'        => 'rules',
				'default'     => '',
				'label'       => __( 'Predefined replies', 'ai-customer-experience' ),
				'description' => __( 'One per line: keywords separated by commas, a vertical bar, then the reply. Example: opening hours, open today | We are open Monday to Friday, 9am to 5pm. Checked before website content.', 'ai-customer-experience' ),
			),
			'related_words'               => array(
				'section'     => 'chat',
				'type'        => 'rules',
				'default'     => '',
				'label'       => __( 'Related words', 'ai-customer-experience' ),
				'placeholder' => __( 'lawn, grass, turf', 'ai-customer-experience' ),
				'description' => __( 'Optional. One group per line, words separated by commas, for example: lawn, grass, turf. The chat treats words in a group as related when it searches your website content. Common English words (price, cost; security, protection; shipping, delivery…) are already included.', 'ai-customer-experience' ),
			),
			'related_pages_search'        => array(
				'section'     => 'chat',
				'type'        => 'bool',
				'default'     => false,
				'label'       => __( 'Suggest related pages (website search)', 'ai-customer-experience' ),
				'description' => __( 'Adds more links from the same local search of the indexed knowledge base (up to three links in total). It is ordinary search, not AI.', 'ai-customer-experience' ),
			),
			'require_details'             => array(
				'section'     => 'chat',
				'type'        => 'bool',
				'default'     => false,
				'label'       => __( 'Ask for visitor details before chatting', 'ai-customer-experience' ),
				'description' => __( 'Off by default: visitors can ask questions as guests and are asked for details only when they request a follow-up. When on, visitors must enter their name and an email address or phone number before they can send a message (asked once per visitor).', 'ai-customer-experience' ),
			),
			'details_intro'               => array(
				'section' => 'chat',
				'type'    => 'textarea',
				'default' => __( 'Hi! Welcome. Before we get started, please share a few details so we can assist you better.', 'ai-customer-experience' ),
				'label'   => __( 'Message above the details form', 'ai-customer-experience' ),
			),
			'contact_form_enabled'        => array(
				'section' => 'chat',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Offer optional contact form', 'ai-customer-experience' ),
			),
			'contact_form_prompt'         => array(
				'section' => 'chat',
				'type'    => 'textarea',
				'default' => __( 'Want the team to follow up with you? Leave your name and an email address or phone number.', 'ai-customer-experience' ),
				'label'   => __( 'Contact form prompt', 'ai-customer-experience' ),
			),
			'contact_phone'               => array(
				'section' => 'chat',
				'type'    => 'select',
				'default' => 'optional',
				'options' => array(
					'hidden'   => __( 'Do not ask', 'ai-customer-experience' ),
					'optional' => __( 'Optional', 'ai-customer-experience' ),
					'required' => __( 'Required', 'ai-customer-experience' ),
				),
				'label'   => __( 'Phone number field', 'ai-customer-experience' ),
			),
			'contact_require_consent'     => array(
				'section' => 'chat',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Require consent checkbox on contact form', 'ai-customer-experience' ),
			),
			'consent_text'                => array(
				'section' => 'chat',
				'type'    => 'textarea',
				'default' => __( 'I agree that my details and this conversation are stored so the team can contact me.', 'ai-customer-experience' ),
				'label'   => __( 'Consent text', 'ai-customer-experience' ),
			),

			'lead_notification'           => array(
				'section'     => 'chat',
				'type'        => 'bool',
				'default'     => true,
				'label'       => __( 'Email me when a visitor leaves contact details', 'ai-customer-experience' ),
				'description' => __( 'Sent with WordPress email (wp_mail) when a visitor becomes a new lead through the chat contact form.', 'ai-customer-experience' ),
			),
			'lead_notification_email'     => array(
				'section'     => 'chat',
				'type'        => 'email',
				'default'     => '',
				'label'       => __( 'Notification email address', 'ai-customer-experience' ),
				'description' => __( 'Leave empty to use the site administration email address.', 'ai-customer-experience' ),
			),

			// Contact options.
			'contact_url'                 => array(
				'section'     => 'contact',
				'type'        => 'url',
				'default'     => '',
				'label'       => __( 'Contact Us page', 'ai-customer-experience' ),
				'description' => __( 'Full address or a path such as /contact-us/. Leave empty to use the published page at /contact-us/ or /contact/, if there is one.', 'ai-customer-experience' ),
			),
			'business_phone'              => array(
				'section'     => 'contact',
				'type'        => 'phone',
				'default'     => '',
				'label'       => __( 'Public business phone number', 'ai-customer-experience' ),
				'description' => __( 'Shown as a "Call" link. Only enter the public business number.', 'ai-customer-experience' ),
			),
			'business_email'              => array(
				'section'     => 'contact',
				'type'        => 'email',
				'default'     => '',
				'label'       => __( 'Public business email address', 'ai-customer-experience' ),
				'description' => __( 'Optional. Shown as an "Email" link.', 'ai-customer-experience' ),
			),
			'seo_audit_url'               => array(
				'section'     => 'contact',
				'type'        => 'url',
				'default'     => '',
				'label'       => __( 'Free SEO audit page', 'ai-customer-experience' ),
				'description' => __( 'Optional. Full address, a path, or a link to a section such as /#audit.', 'ai-customer-experience' ),
			),
			'ai_audit_url'                => array(
				'section'     => 'contact',
				'type'        => 'url',
				'default'     => '',
				'label'       => __( 'Free AI visibility audit page', 'ai-customer-experience' ),
				'description' => __( 'Optional.', 'ai-customer-experience' ),
			),
			'extra_links'                 => array(
				'section'     => 'contact',
				'type'        => 'rules',
				'default'     => '',
				'label'       => __( 'Other approved links', 'ai-customer-experience' ),
				'placeholder' => __( 'Our services | /services/', 'ai-customer-experience' ),
				'description' => __( 'Optional, up to 5. One per line: label, a vertical bar, then the address. Shown with the other contact options.', 'ai-customer-experience' ),
			),
			'welcome_contact_links'       => array(
				'section'     => 'contact',
				'type'        => 'bool',
				'default'     => true,
				'label'       => __( 'Show contact options under the welcome message', 'ai-customer-experience' ),
				'description' => __( 'Contact options are always added to the default reply, to replies about private information and to requests to speak to a person. In predefined replies, you can also write {contact_url}, {phone}, {email}, {seo_audit_url}, {ai_audit_url} and {site} (the address of this site, for example {site}/services/); web addresses, email addresses and phone numbers in replies become links.', 'ai-customer-experience' ),
			),

			// Voice.
			'voice_enabled'               => array(
				'section'     => 'voice',
				'type'        => 'bool',
				'default'     => false,
				'label'       => __( 'Show voice interface', 'ai-customer-experience' ),
				'description' => __( 'Shows a voice button that explains voice conversations are not available yet. No microphone access is requested and no audio is recorded or processed.', 'ai-customer-experience' ),
			),
			'voice_display'               => array(
				'section' => 'voice',
				'type'    => 'select',
				'default' => 'in_chat',
				'options' => array(
					'in_chat'  => __( 'Button inside the chat window', 'ai-customer-experience' ),
					'launcher' => __( 'Separate launcher button', 'ai-customer-experience' ),
				),
				'label'   => __( 'Voice interface placement', 'ai-customer-experience' ),
			),
			'voice_accent_color'          => array(
				'section' => 'voice',
				'type'    => 'color',
				'default' => '#7c3aed',
				'label'   => __( 'Voice accent color', 'ai-customer-experience' ),
			),
			'voice_placeholder'           => array(
				'section' => 'voice',
				'type'    => 'textarea',
				'default' => __( 'Voice conversations are not available yet. Please type your message instead.', 'ai-customer-experience' ),
				'label'   => __( 'Placeholder message', 'ai-customer-experience' ),
			),

			// Content scanner.
			'auto_index'                  => array(
				'section' => 'scanner',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Index new content automatically', 'ai-customer-experience' ),
			),
			'auto_reindex'                => array(
				'section' => 'scanner',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Reindex content automatically when it changes', 'ai-customer-experience' ),
			),
			'post_types'                  => array(
				'section'     => 'scanner',
				'type'        => 'post_types',
				'default'     => array( 'page', 'post', 'product' ),
				'label'       => __( 'Content types to index', 'ai-customer-experience' ),
				'description' => __( 'Only public content types are listed. Drafts, private, password-protected and trashed content is never indexed.', 'ai-customer-experience' ),
			),
			'search_engine'               => array(
				'section'     => 'scanner',
				'type'        => 'select',
				'default'     => 'auto',
				'options'     => array(
					'auto'   => __( 'Search index (1.4.0) when it is complete', 'ai-customer-experience' ),
					'legacy' => __( 'Previous search (1.3.0) only', 'ai-customer-experience' ),
				),
				'label'       => __( 'Search engine for chat answers', 'ai-customer-experience' ),
				'description' => __( 'The search index ranks website content with BM25 (a local, deterministic relevance formula). While it is being built, or if it fails, the previous search answers automatically. Choose "Previous search only" as an emergency switch. Details: Settings → Search index.', 'ai-customer-experience' ),
			),
			'pii_allowlist'               => array(
				'section'     => 'scanner',
				'type'        => 'rules',
				'default'     => '',
				'label'       => __( 'Public contact details on your pages', 'ai-customer-experience' ),
				'placeholder' => "info@example.com\n@example.com\n(402) 555-0100",
				'description' => __( 'Passages with email addresses or phone numbers are kept out of chat answers until you approve them (they may be personal information). The public business email and phone under Contact Options are always allowed. List other public ones here, one per line: an email address, @domain for all addresses of a domain, or a phone number.', 'ai-customer-experience' ),
			),
			'answer_post_types'           => array(
				'section'     => 'scanner',
				'type'        => 'post_types',
				'default'     => array( 'page', 'post', 'product' ),
				'label'       => __( 'Content types used in chat answers', 'ai-customer-experience' ),
				'description' => __( 'Indexed content of these types can be quoted in chat answers. Untick Posts to keep blog articles out of visitor answers while they stay indexed. Predefined replies are not affected.', 'ai-customer-experience' ),
			),
			'excluded_ids'                => array(
				'section'     => 'scanner',
				'type'        => 'id_list',
				'default'     => array(),
				'label'       => __( 'Excluded pages or posts', 'ai-customer-experience' ),
				'description' => __( 'Comma-separated post IDs that should never be indexed.', 'ai-customer-experience' ),
			),
			'batch_size'                  => array(
				'section'     => 'scanner',
				'type'        => 'int',
				'default'     => 10,
				'min'         => 1,
				'max'         => 100,
				'label'       => __( 'Indexing batch size', 'ai-customer-experience' ),
				'description' => __( 'Items processed per background request. Lower this on slow hosting.', 'ai-customer-experience' ),
			),
			'respect_noindex'             => array(
				'section' => 'scanner',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Skip content marked "noindex" by SEO plugins', 'ai-customer-experience' ),
			),
			'index_prices'                => array(
				'section' => 'scanner',
				'type'    => 'bool',
				'default' => true,
				'label'   => __( 'Index public product prices', 'ai-customer-experience' ),
			),
			'render_mode'                 => array(
				'section' => 'scanner',
				'type'    => 'select',
				'default' => 'blocks',
				'options' => array(
					'blocks'      => __( 'Blocks and shortcodes only (recommended)', 'ai-customer-experience' ),
					'the_content' => __( 'Full the_content filter (includes output added by other plugins)', 'ai-customer-experience' ),
				),
				'label'   => __( 'Content rendering', 'ai-customer-experience' ),
			),

			// Data & privacy.
			'conversation_retention_days' => array(
				'section'     => 'data',
				'type'        => 'int',
				'default'     => 0,
				'min'         => 0,
				'max'         => 3650,
				'label'       => __( 'Delete conversations older than (days)', 'ai-customer-experience' ),
				'description' => __( '0 keeps conversations until you delete them.', 'ai-customer-experience' ),
			),
			'auto_close_hours'            => array(
				'section'     => 'data',
				'type'        => 'int',
				'default'     => 24,
				'min'         => 0,
				'max'         => 8760,
				'label'       => __( 'Close inactive conversations after (hours)', 'ai-customer-experience' ),
				'description' => __( 'Open conversations with no new message for this long are marked Closed. A visitor writing again reopens them. 0 never closes them automatically.', 'ai-customer-experience' ),
			),
			'activity_retention_days'     => array(
				'section'     => 'data',
				'type'        => 'int',
				'default'     => 365,
				'min'         => 0,
				'max'         => 3650,
				'label'       => __( 'Delete activity records older than (days)', 'ai-customer-experience' ),
				'description' => __( '0 keeps activity records indefinitely.', 'ai-customer-experience' ),
			),
			'delete_data_on_uninstall'    => array(
				'section'     => 'data',
				'type'        => 'bool',
				'default'     => false,
				'label'       => __( 'Delete all plugin data when the plugin is uninstalled', 'ai-customer-experience' ),
				'description' => __( 'Removes all plugin tables and settings when you delete the plugin from the Plugins screen. Deactivating never deletes data.', 'ai-customer-experience' ),
			),
		);
	}

	/**
	 * Default values for every setting.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::schema() as $key => $field ) {
			$out[ $key ] = $field['default'];
		}
		return $out;
	}

	/**
	 * All settings merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting value.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Clears the request cache. Called after the option changes.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
		if ( class_exists( 'AICXA_Lexicon', false ) ) {
			AICXA_Lexicon::reset(); // Related words come from the settings.
		}
		if ( class_exists( 'AICXA_Contact_Options', false ) ) {
			AICXA_Contact_Options::reset();
		}
	}

	/**
	 * Stores defaults if the option does not exist yet. Never overwrites.
	 *
	 * @return void
	 */
	public static function install_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
	}

	/**
	 * Runs a settings upgrade recorded by the schema upgrade (hooked on "init",
	 * because default texts must be translated after translations are loaded).
	 *
	 * @return void
	 */
	public static function run_pending_upgrade() {
		$from = get_option( self::PENDING_UPGRADE, false );
		if ( false === $from ) {
			return;
		}
		self::upgrade_defaults( (string) $from );
		delete_option( self::PENDING_UPGRADE );
	}

	/**
	 * Replaces default texts of earlier plugin versions that an administrator
	 * never changed, once per plugin version (hooked on "init"). Texts that
	 * were edited are kept. Runs without a database schema change.
	 *
	 * 1.3.0: the default reply and the contact form prompt no longer promise
	 * that the team will get back to the visitor.
	 *
	 * @return void
	 */
	public static function upgrade_texts() {
		$done = (string) get_option( self::TEXTS_VERSION, '' );
		if ( '' !== $done && version_compare( $done, '1.3.0', '>=' ) ) {
			return;
		}
		$saved = get_option( self::OPTION );
		if ( ! is_array( $saved ) ) {
			return; // Nothing stored yet (new install in progress): check again on a later request.
		}
		$old     = array(
			'fallback_reply'      => array(
				'Thanks for your message. I could not find an answer to that on this website. Leave your contact details and the team will get back to you.',
				'Thanks for your message. This chat is in demo mode, so replies are predefined. Leave your contact details and our team will get back to you.',
			),
			'contact_form_prompt' => array( 'Want us to follow up? Leave your details (optional).' ),
		);
		$changed = false;
		foreach ( $old as $key => $texts ) {
			if ( isset( $saved[ $key ] ) && in_array( $saved[ $key ], $texts, true ) ) {
				$saved[ $key ] = self::defaults()[ $key ];
				$changed       = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $saved );
			self::flush_cache();
		}
		update_option( self::TEXTS_VERSION, '1.3.0', true );
	}

	/**
	 * Updates stored values that still equal a previous version's default text.
	 *
	 * Only untouched defaults are replaced; text an administrator changed is kept.
	 *
	 * @param string $from Schema version before the upgrade ('' for new installs).
	 * @return void
	 */
	public static function upgrade_defaults( $from ) {
		if ( '' === (string) $from || version_compare( $from, '1.3.0', '>=' ) ) {
			return;
		}
		$saved = get_option( self::OPTION );
		if ( ! is_array( $saved ) ) {
			return;
		}
		$old     = array(
			'fallback_reply'    => 'Thanks for your message. This chat is in demo mode, so replies are predefined. Leave your contact details and our team will get back to you.',
			'voice_placeholder' => 'Voice conversations are coming soon. For now, please type your message below.',
		);
		$changed = false;
		foreach ( $old as $key => $text ) {
			if ( isset( $saved[ $key ] ) && $text === $saved[ $key ] ) {
				$saved[ $key ] = self::defaults()[ $key ];
				$changed       = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $saved );
			self::flush_cache();
		}
	}

	/**
	 * Registers the option with the Settings API.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
		// Let users with aicxa_manage save through options.php (default requires manage_options).
		add_filter(
			'option_page_capability_' . self::GROUP,
			function () {
				return AICXA_Capabilities::MANAGE;
			}
		);
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Sanitizes a submitted settings form.
	 *
	 * Each settings tab submits only its own section. Values for other
	 * sections are kept from the stored option, so saving one tab never
	 * resets another (important for unchecked checkboxes).
	 *
	 * @param mixed $input Raw submitted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ) {
		$current = self::all();
		$input   = is_array( $input ) ? $input : array();

		$section = isset( $input['_section'] ) ? sanitize_key( $input['_section'] ) : '';
		if ( ! array_key_exists( $section, self::sections() ) ) {
			// Programmatic update (e.g. update_option with a full array): sanitize every known key present.
			$section = '';
		}

		$out = $current;
		foreach ( self::schema() as $key => $field ) {
			if ( '' !== $section && $field['section'] !== $section ) {
				continue;
			}
			if ( '' === $section && ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$raw         = array_key_exists( $key, $input ) ? $input[ $key ] : null;
			$out[ $key ] = self::sanitize_field( $raw, $field );
		}

		// Drop unknown keys.
		return array_intersect_key( $out, self::schema() );
	}

	/**
	 * Sanitizes one value according to its field definition.
	 *
	 * @param mixed $value Raw value. Null means "not submitted" (unchecked checkbox).
	 * @param array $field Field definition.
	 * @return mixed
	 */
	public static function sanitize_field( $value, array $field ) {
		switch ( $field['type'] ) {
			case 'bool':
				return ! empty( $value ) && '0' !== $value;

			case 'int':
				$int = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				if ( isset( $field['min'] ) ) {
					$int = max( (int) $field['min'], $int );
				}
				if ( isset( $field['max'] ) ) {
					$int = min( (int) $field['max'], $int );
				}
				return $int;

			case 'text':
				$text = sanitize_text_field( (string) $value );
				return '' === $text ? $field['default'] : mb_substr( $text, 0, 100 );

			case 'textarea':
				return mb_substr( sanitize_textarea_field( (string) $value ), 0, 1000 );

			case 'rules':
				return mb_substr( sanitize_textarea_field( (string) $value ), 0, 10000 );

			case 'email':
				$email = sanitize_email( (string) $value );
				if ( '' !== trim( (string) $value ) && ! is_email( $email ) ) {
					self::field_error( $field, __( 'is not a valid email address and was not saved.', 'ai-customer-experience' ) );
				}
				return is_email( $email ) ? $email : '';

			case 'url':
				$url = trim( (string) $value );
				if ( '' === $url ) {
					return '';
				}
				if ( preg_match( '~^(/|#)~', $url ) && ! preg_match( '~^//~', $url ) ) {
					// Path or anchor on this site, kept relative so it survives a domain change.
					return mb_substr( preg_replace( '/[\s<>"\'`]/', '', $url ), 0, 500 );
				}
				$clean = esc_url_raw( $url, array( 'http', 'https' ) );
				if ( '' === $clean ) {
					self::field_error( $field, __( 'must be a web address starting with https://, http:// or /. It was not saved.', 'ai-customer-experience' ) );
				}
				return mb_substr( $clean, 0, 500 );

			case 'phone':
				$phone = trim( sanitize_text_field( (string) $value ) );
				if ( '' === $phone ) {
					return '';
				}
				$digits = strlen( preg_replace( '/\D/', '', $phone ) );
				if ( ! preg_match( '/^\+?[0-9 ().-]+$/', $phone ) || $digits < 7 || $digits > 15 ) {
					self::field_error( $field, __( 'is not a valid phone number and was not saved.', 'ai-customer-experience' ) );
					return '';
				}
				return mb_substr( $phone, 0, 30 );

			case 'selector':
				return mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, 300 );

			case 'color':
				$color = sanitize_hex_color( (string) $value );
				return $color ? $color : $field['default'];

			case 'select':
				$value = (string) $value;
				return array_key_exists( $value, $field['options'] ) ? $value : $field['default'];

			case 'image':
				$id = absint( $value );
				return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;

			case 'post_types':
				$allowed = array_keys( self::indexable_post_types() );
				$value   = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
				// Keep stored types that belong to plugins currently inactive (e.g. WooCommerce off).
				return array_values(
					array_unique(
						array_filter(
							$value,
							function ( $type ) use ( $allowed ) {
								return in_array( $type, $allowed, true ) || ! post_type_exists( $type );
							}
						)
					)
				);

			case 'id_list':
				if ( is_array( $value ) ) {
					$value = implode( ',', $value );
				}
				$ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) $value ) ) );
				return array_values( array_unique( $ids ) );
		}

		return $field['default'];
	}

	/**
	 * Reports an invalid value on the settings screen.
	 *
	 * @param array  $field   Field definition.
	 * @param string $problem What is wrong, starting lowercase.
	 * @return void
	 */
	private static function field_error( array $field, $problem ) {
		if ( function_exists( 'add_settings_error' ) && did_action( 'admin_init' ) ) {
			$label = isset( $field['label'] ) ? $field['label'] : '';
			add_settings_error( self::OPTION, 'aicxa_invalid_' . sanitize_key( $label ), $label . ' ' . $problem, 'error' );
		}
	}

	/**
	 * Absolute address for a 'url' setting (paths and anchors are on this site).
	 *
	 * @param string $value Stored value.
	 * @return string Empty when not set.
	 */
	public static function absolute_url( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		if ( '#' === $value[0] ) {
			return home_url( '/' ) . $value;
		}
		if ( '/' === $value[0] ) {
			return home_url( $value );
		}
		return $value;
	}

	/**
	 * Public post types that can be indexed.
	 *
	 * @return array<string,string> name => label.
	 */
	public static function indexable_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$skip  = array( 'attachment', 'elementor_library', 'e-landing-page', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' );
		$out   = array();

		foreach ( $types as $name => $object ) {
			if ( in_array( $name, $skip, true ) ) {
				continue;
			}
			$out[ $name ] = $object->labels->name;
		}

		/**
		 * Filters the post types offered for indexing.
		 *
		 * @param array<string,string> $out name => label.
		 */
		return apply_filters( 'aicxa_indexable_post_types', $out );
	}
}
