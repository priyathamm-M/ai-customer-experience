<?php
/**
 * Public chat widget: visibility rules, asset loading and the footer mount point.
 *
 * The widget is rendered by public/js/widget.js inside a Shadow DOM, so theme,
 * page-builder and plugin styles cannot change it and its styles cannot leak
 * into the page. Configuration is passed in a data attribute rather than an
 * inline script, which keeps it working with page caching and JS minification.
 * No visitor-specific data is printed into the page, so cached pages are safe.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend controller.
 */
final class AICXA_Frontend {

	const HANDLE = 'aicxa-widget';

	/**
	 * Whether the mount point was printed (prevents duplicates).
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 50 );
	}

	/**
	 * Whether the chat may be used by the current request (settings and audience).
	 *
	 * Also used by the public REST endpoints.
	 *
	 * @return bool
	 */
	public static function chat_available() {
		$settings = AICXA_Settings::all();
		if ( empty( $settings['enabled'] ) ) {
			return false;
		}
		switch ( $settings['widget_visibility'] ) {
			case 'logged_in':
				$ok = is_user_logged_in();
				break;
			case 'admins':
				$ok = current_user_can( AICXA_Capabilities::MANAGE );
				break;
			default:
				// 'everyone' and 'logged_out': logged-out pages may be cached, so this cannot be enforced per request.
				$ok = true;
		}

		/**
		 * Filters whether the chat is available for this request.
		 *
		 * @param bool $ok Availability.
		 */
		return (bool) apply_filters( 'aicxa_chat_available', $ok );
	}

	/**
	 * Whether the widget should be printed on the current page.
	 *
	 * @return bool
	 */
	public static function should_render() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_embed() || is_robots() || is_trackback() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		// Page-builder editing previews (Elementor editor iframe, Beaver Builder, Divi visual builder).
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['et_fb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		if ( ! self::chat_available() ) {
			return false;
		}
		$settings = AICXA_Settings::all();
		if ( 'logged_out' === $settings['widget_visibility'] && is_user_logged_in() ) {
			return false;
		}
		if ( empty( $settings['show_on_desktop'] ) && empty( $settings['show_on_mobile'] ) ) {
			return false;
		}

		/**
		 * Filters whether the chat widget is shown on the current page.
		 *
		 * Example: return false on checkout pages.
		 *
		 * @param bool $show Whether to show the widget.
		 */
		return (bool) apply_filters( 'aicxa_show_widget', true );
	}

	/**
	 * Enqueues the widget script on pages that show the widget.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::should_render() ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			AICXA_PLUGIN_URL . 'public/js/widget.js',
			array(),
			AICXA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Prints the mount point with its configuration (once per page).
	 *
	 * @return void
	 */
	public static function render() {
		if ( self::$rendered || ! wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		self::$rendered = true;

		printf(
			'<div id="aicxa-chat-root" class="aicxa-chat-root" data-aicxa-config="%s"></div>' . "\n",
			esc_attr( wp_json_encode( self::config() ) )
		);
	}

	/**
	 * Widget configuration (no visitor-specific data).
	 *
	 * @return array
	 */
	public static function config() {
		$s      = AICXA_Settings::all();
		$avatar = $s['avatar_id'] ? wp_get_attachment_image_url( (int) $s['avatar_id'], 'thumbnail' ) : '';

		$config = array(
			'version'        => AICXA_VERSION,
			'css'            => AICXA_PLUGIN_URL . 'public/css/widget.css?ver=' . rawurlencode( AICXA_VERSION ),
			'endpoints'      => array(
				'session' => rest_url( AICXA_Chat_Api::NS . '/chat/session' ),
				'message' => rest_url( AICXA_Chat_Api::NS . '/chat/message' ),
				'contact' => rest_url( AICXA_Chat_Api::NS . '/chat/contact' ),
				'details' => rest_url( AICXA_Chat_Api::NS . '/chat/details' ),
				'close'   => rest_url( AICXA_Chat_Api::NS . '/chat/close' ),
				'ping'    => rest_url( AICXA_Chat_Api::NS . '/chat/ping' ),
			),
			// Separate storage per site, also for sites in subdirectories of one domain.
			'storageKey'     => 'aicxa_' . substr( md5( home_url( '/' ) ), 0, 12 ),
			'name'           => (string) $s['assistant_name'],
			'welcome'        => (string) $s['welcome_message'],
			// Public business contact options (settings), the same for every visitor.
			'welcomeActions' => empty( $s['welcome_contact_links'] ) ? array() : AICXA_Contact_Options::actions( 'full' ),
			'launcher'       => array(
				'x'         => (int) $s['launcher_offset_x'],
				'y'         => (int) $s['launcher_offset_y'],
				'keepClear' => (string) $s['launcher_keep_clear'],
			),
			'avatar'         => $avatar ? $avatar : '',
			'position'       => 'bottom-left' === $s['position'] ? 'left' : 'right',
			'icon'           => (string) $s['launcher_icon'],
			'colors'         => array(
				'primary'     => (string) $s['primary_color'],
				'onPrimary'   => self::contrast( $s['primary_color'] ),
				'secondary'   => (string) $s['secondary_color'],
				'onSecondary' => self::contrast( $s['secondary_color'] ),
				'voice'       => (string) $s['voice_accent_color'],
				'onVoice'     => self::contrast( $s['voice_accent_color'] ),
			),
			'desktop'        => ! empty( $s['show_on_desktop'] ),
			'mobile'         => ! empty( $s['show_on_mobile'] ),
			'notice'         => ! empty( $s['demo_notice'] ),
			'contact'        => empty( $s['contact_form_enabled'] ) ? false : array(
				'prompt'  => (string) $s['contact_form_prompt'],
				'phone'   => (string) $s['contact_phone'],
				'consent' => empty( $s['contact_require_consent'] ) ? '' : (string) $s['consent_text'],
				'privacy' => (string) get_privacy_policy_url(),
			),
			// Details asked before chatting. Whether this visitor still has to give
			// them comes from the session request, never from this cached page data.
			'details'        => empty( $s['require_details'] ) ? false : array(
				'intro'   => (string) $s['details_intro'],
				'consent' => empty( $s['contact_require_consent'] ) ? '' : (string) $s['consent_text'],
				'privacy' => (string) get_privacy_policy_url(),
			),
			'voice'          => empty( $s['voice_enabled'] ) ? false : array(
				'placement' => (string) $s['voice_display'],
				'text'      => (string) $s['voice_placeholder'],
			),
			'i18n'           => self::strings( $s ),
		);

		// Login-restricted audiences need the REST nonce so the endpoints can see the user.
		if ( in_array( $s['widget_visibility'], array( 'logged_in', 'admins' ), true ) ) {
			$config['nonce'] = wp_create_nonce( 'wp_rest' );
		}

		/**
		 * Filters the public widget configuration.
		 *
		 * @param array $config Configuration.
		 */
		return (array) apply_filters( 'aicxa_widget_config', $config );
	}

	/**
	 * Visitor-facing strings.
	 *
	 * @param array $s Settings.
	 * @return array<string,string>
	 */
	private static function strings( array $s ) {
		return array(
			/* translators: %s: assistant name. */
			'open'           => sprintf( __( 'Open chat with %s', 'ai-customer-experience' ), $s['assistant_name'] ),
			'close'          => __( 'Close chat', 'ai-customer-experience' ),
			/* translators: %s: assistant name. */
			'dialog'         => sprintf( __( 'Chat with %s', 'ai-customer-experience' ), $s['assistant_name'] ),
			'status'         => __( 'Automated replies', 'ai-customer-experience' ),
			'notice'         => __( 'Replies in this chat are automated. They come from approved answers and a search of this website, not from a person or AI. To reach the team, use the contact options.', 'ai-customer-experience' ),
			'automated'      => __( 'Automated reply', 'ai-customer-experience' ),
			'you'            => __( 'You', 'ai-customer-experience' ),
			'placeholder'    => __( 'Type your message…', 'ai-customer-experience' ),
			'inputLabel'     => __( 'Your message', 'ai-customer-experience' ),
			'send'           => __( 'Send', 'ai-customer-experience' ),
			'sending'        => __( 'Sending…', 'ai-customer-experience' ),
			'typing'         => __( 'Preparing a reply…', 'ai-customer-experience' ),
			'loading'        => __( 'Loading conversation…', 'ai-customer-experience' ),
			'error'          => __( 'Something went wrong. Please try again.', 'ai-customer-experience' ),
			'offline'        => __( 'You appear to be offline. Check your connection and try again.', 'ai-customer-experience' ),
			'retry'          => __( 'Try again', 'ai-customer-experience' ),
			'notSent'        => __( 'Not sent', 'ai-customer-experience' ),
			'related'        => __( 'Pages on this website', 'ai-customer-experience' ),
			'sources'        => __( 'Sources on this website', 'ai-customer-experience' ),
			'newChat'        => __( 'Start a new conversation', 'ai-customer-experience' ),
			'newChatDone'    => __( 'New conversation started.', 'ai-customer-experience' ),
			'leaveDetails'   => __( 'Ask the team to follow up', 'ai-customer-experience' ),
			'contactTitle'   => __( 'Request a follow-up', 'ai-customer-experience' ),
			'contactOptions' => __( 'Contact options', 'ai-customer-experience' ),
			'needEmail'      => __( 'Please enter your email address.', 'ai-customer-experience' ),
			'needPhone'      => __( 'Please enter your phone number.', 'ai-customer-experience' ),
			'name'           => __( 'Name', 'ai-customer-experience' ),
			'email'          => __( 'Email', 'ai-customer-experience' ),
			'phone'          => __( 'Phone', 'ai-customer-experience' ),
			'optional'       => __( '(optional)', 'ai-customer-experience' ),
			'message'        => __( 'Message', 'ai-customer-experience' ),
			'privacy'        => __( 'Privacy policy', 'ai-customer-experience' ),
			'submit'         => __( 'Send request', 'ai-customer-experience' ),
			'cancel'         => __( 'Cancel', 'ai-customer-experience' ),
			'required'       => __( 'This field is required.', 'ai-customer-experience' ),
			'invalidEmail'   => __( 'Please enter a valid email address.', 'ai-customer-experience' ),
			'consentNeeded'  => __( 'Please confirm the consent statement.', 'ai-customer-experience' ),
			'detailsSent'    => __( 'Your details were sent.', 'ai-customer-experience' ),
			'voice'          => __( 'Voice conversation', 'ai-customer-experience' ),
			'voiceTitle'     => __( 'Voice is not available yet', 'ai-customer-experience' ),
			'voiceBack'      => __( 'Type a message instead', 'ai-customer-experience' ),
			'empty'          => __( 'Ask a question to get started.', 'ai-customer-experience' ),
			'detailsTitle'   => __( 'Your details', 'ai-customer-experience' ),
			'fullName'       => __( 'Full name', 'ai-customer-experience' ),
			'emailAddress'   => __( 'Email address', 'ai-customer-experience' ),
			'phoneNumber'    => __( 'Phone number', 'ai-customer-experience' ),
			'contactHint'    => __( 'Enter an email address, a phone number, or both.', 'ai-customer-experience' ),
			'requiredMark'   => __( '(required)', 'ai-customer-experience' ),
			'continueChat'   => __( 'Continue to Chat', 'ai-customer-experience' ),
			'continuing'     => __( 'Please wait…', 'ai-customer-experience' ),
			'needName'       => __( 'Please enter your full name.', 'ai-customer-experience' ),
			'badName'        => __( 'Please enter your name using letters only (2 to 100 characters).', 'ai-customer-experience' ),
			'needContact'    => __( 'Please enter an email address or a phone number.', 'ai-customer-experience' ),
			'badEmail'       => __( 'Please enter a valid email address, for example name@example.com.', 'ai-customer-experience' ),
			'badPhone'       => __( 'Please enter a valid phone number (7 to 15 digits; spaces, dashes, brackets and a leading + are allowed).', 'ai-customer-experience' ),
			'fixFields'      => __( 'Please check the highlighted fields.', 'ai-customer-experience' ),
			'detailsLocked'  => __( 'Please enter your details above to start chatting.', 'ai-customer-experience' ),
		);
	}

	/**
	 * Readable text color (dark or white) for a background color (WCAG luminance).
	 *
	 * @param string $hex Background color #rrggbb.
	 * @return string
	 */
	public static function contrast( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return '#ffffff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		// Contrast against white vs. against #111827.
		$white = 1.05 / ( $lum + 0.05 );
		$dark  = ( $lum + 0.05 ) / ( 0.0089 + 0.05 );
		return $white >= $dark ? '#ffffff' : '#111827';
	}
}
