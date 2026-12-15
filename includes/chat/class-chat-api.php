<?php
/**
 * Public REST API used by the chat widget (namespace aicxa/v1, routes /chat/*).
 *
 * Security model:
 * - The endpoints are public (visitors are not WordPress users), so they do not
 *   use WordPress nonces, which would also break full-page caching. Instead every
 *   request after the first must carry the visitor UUID and the secret visitor
 *   token issued by /chat/session. Only a hash of the token is stored.
 * - A conversation is only ever loaded together with the visitor that owns it,
 *   so one visitor cannot read or write another visitor's conversation.
 * - Nothing administrative is exposed: responses contain only the requesting
 *   visitor's own messages.
 * - Requests are rate limited per visitor and per IP address; the contact form
 *   also has a honeypot field.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chat REST controller.
 */
final class AICXA_Chat_Api {

	const NS = 'aicxa/v1';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Route definitions.
	 *
	 * @return void
	 */
	public static function routes() {
		$credentials = array(
			'visitor' => array(
				'type'     => 'string',
				'required' => false,
				'default'  => '',
			),
			'token'   => array(
				'type'     => 'string',
				'required' => false,
				'default'  => '',
			),
		);
		$page        = array(
			'page_url'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'page_title' => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_rest_route(
			self::NS,
			'/chat/session',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'session' ),
				// Public: visitors are anonymous. Access is controlled by the visitor token inside the callback.
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$credentials,
					$page,
					array(
						'device' => array(
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chat/message',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'message' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$credentials,
					$page,
					array(
						'conversation' => array(
							'type'    => 'string',
							'default' => '',
						),
						'message'      => array(
							'type'     => 'string',
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chat/contact',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'contact' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$credentials,
					$page,
					array(
						'conversation' => array(
							'type'    => 'string',
							'default' => '',
						),
						'name'         => array(
							'type'    => 'string',
							'default' => '',
						),
						'email'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'phone'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'message'      => array(
							'type'    => 'string',
							'default' => '',
						),
						'consent'      => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'website'      => array( // Honeypot: real visitors never fill this in.
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chat/details',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'details' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$credentials,
					$page,
					array(
						'conversation' => array(
							'type'    => 'string',
							'default' => '',
						),
						'name'         => array(
							'type'    => 'string',
							'default' => '',
						),
						'email'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'phone'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'consent'      => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'website'      => array( // Honeypot.
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chat/close',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'close' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge(
					$credentials,
					array(
						'conversation' => array(
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/chat/ping',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => '__return_true',
				'args'                => array_merge( $credentials, $page ),
			)
		);
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Common availability check.
	 *
	 * @return true|WP_Error
	 */
	private static function gate() {
		if ( ! AICXA_Frontend::chat_available() ) {
			return self::error( 'aicxa_unavailable', __( 'The chat is not available.', 'ai-customer-experience' ), 403 );
		}
		return true;
	}

	/**
	 * Authenticated visitor or an error.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return object|WP_Error
	 */
	private static function visitor( WP_REST_Request $request ) {
		$visitor = AICXA_Visitors::authenticate( (string) $request['visitor'], (string) $request['token'] );
		if ( ! $visitor ) {
			return self::error( 'aicxa_invalid_visitor', __( 'Your chat session has expired. Please reopen the chat.', 'ai-customer-experience' ), 401 );
		}
		if ( 'blocked' === $visitor->visitor_status ) {
			return self::error( 'aicxa_unavailable', __( 'The chat is not available.', 'ai-customer-experience' ), 403 );
		}
		return $visitor;
	}

	/**
	 * Error response helper (no internal details).
	 *
	 * @param string $code    Code.
	 * @param string $message Visitor-facing message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Rate-limit error.
	 *
	 * @return WP_Error
	 */
	private static function too_many() {
		return self::error( 'aicxa_rate_limited', __( 'You are sending messages too quickly. Please wait a moment and try again.', 'ai-customer-experience' ), 429 );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * POST /chat/session — resumes the visitor's chat or creates an anonymous visitor.
	 *
	 * Called when the visitor opens the chat window (not on page load).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function session( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$token   = '';
		$visitor = null;
		if ( '' !== (string) $request['visitor'] ) {
			$visitor = AICXA_Visitors::authenticate( (string) $request['visitor'], (string) $request['token'] );
		}
		if ( $visitor && 'blocked' === $visitor->visitor_status ) {
			return self::error( 'aicxa_unavailable', __( 'The chat is not available.', 'ai-customer-experience' ), 403 );
		}

		if ( ! $visitor ) {
			if ( ! AICXA_Rate_Limiter::hit( 'session_ip', AICXA_Rate_Limiter::client_ip() ) ) {
				return self::too_many();
			}
			$created = AICXA_Visitors::create(
				array(
					'page_url'    => (string) $request['page_url'],
					'device_type' => (string) $request['device'],
				)
			);
			if ( is_wp_error( $created ) ) {
				return self::error( 'aicxa_unavailable', $created->get_error_message(), 503 );
			}
			list( $visitor, $token ) = $created;
		} else {
			AICXA_Visitors::touch( (int) $visitor->id, (string) $request['page_url'] );
		}

		$conversation = AICXA_Conversations::latest_for_visitor( (int) $visitor->id );
		if ( $conversation && 'open' !== $conversation->status ) {
			$conversation = null;
		}

		$out = array(
			'visitor'          => $visitor->visitor_uuid,
			'conversation'     => $conversation ? $conversation->conversation_uuid : '',
			'messages'         => $conversation ? array_map( array( __CLASS__, 'public_message' ), AICXA_Conversations::messages( (int) $conversation->id, 100 ) ) : array(),
			'is_lead'          => '' !== (string) $visitor->lead_status,
			// True while this visitor still has to enter their details before chatting.
			'details_required' => self::details_required( $visitor ),
			'contact'          => array(
				'name'  => (string) $visitor->name,
				'email' => (string) $visitor->email,
			),
		);
		if ( '' !== $token ) {
			$out['token'] = $token; // Returned only once, when the visitor is created.
		}
		return self::no_cache( rest_ensure_response( $out ) );
	}

	/**
	 * POST /chat/message — stores a visitor message and returns the automated reply.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function message( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$visitor = self::visitor( $request );
		if ( is_wp_error( $visitor ) ) {
			return $visitor;
		}

		// Enforced here, not only in the widget: no message without the visitor's details.
		if ( self::details_required( $visitor ) ) {
			return self::error( 'aicxa_details_required', __( 'Please enter your details before chatting.', 'ai-customer-experience' ), 403 );
		}

		$text = self::clean_message( (string) $request['message'] );
		if ( '' === $text ) {
			return self::error( 'aicxa_empty', __( 'Please type a message.', 'ai-customer-experience' ), 400 );
		}

		$ip = AICXA_Rate_Limiter::client_ip();
		if ( ! AICXA_Rate_Limiter::hit( 'message_visitor', 'v' . $visitor->id ) || ! AICXA_Rate_Limiter::hit( 'message_day', 'v' . $visitor->id ) || ! AICXA_Rate_Limiter::hit( 'message_ip', $ip ) ) {
			return self::too_many();
		}

		$conversation = self::conversation_for( $request, $visitor );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		$stored = AICXA_Conversations::add_message( $conversation, 'visitor', $text );
		if ( ! $stored ) {
			return self::error( 'aicxa_unavailable', __( 'Your message could not be saved. Please try again.', 'ai-customer-experience' ), 503 );
		}
		AICXA_Visitors::touch( (int) $visitor->id, (string) $request['page_url'] );

		$reply = AICXA_Responder::reply(
			$text,
			array(
				'visitor'      => $visitor,
				'conversation' => $conversation,
			)
		);
		$bot   = AICXA_Conversations::add_message(
			$conversation,
			'bot',
			$reply['text'],
			'text',
			array(
				'source'       => $reply['source'],
				'links'        => $reply['links'],
				'show_contact' => $reply['show_contact'],
				'sources'      => $reply['sources'],
				'context'      => $reply['context'],
			)
		);

		return self::no_cache(
			rest_ensure_response(
				array(
					'conversation' => $conversation->conversation_uuid,
					'messages'     => array_values( array_filter( array( self::public_message( $stored ), $bot ? self::public_message( $bot ) : null ) ) ),
					'show_contact' => $reply['show_contact'] && '' === (string) $visitor->lead_status,
				)
			)
		);
	}

	/**
	 * POST /chat/contact — the visitor voluntarily submits contact details.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function contact( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$settings = AICXA_Settings::all();
		if ( empty( $settings['contact_form_enabled'] ) ) {
			return self::error( 'aicxa_contact_disabled', __( 'The contact form is not available.', 'ai-customer-experience' ), 403 );
		}
		$visitor = self::visitor( $request );
		if ( is_wp_error( $visitor ) ) {
			return $visitor;
		}
		if ( ! AICXA_Rate_Limiter::hit( 'contact_visitor', 'v' . $visitor->id ) || ! AICXA_Rate_Limiter::hit( 'contact_ip', AICXA_Rate_Limiter::client_ip() ) ) {
			return self::too_many();
		}

		// Honeypot filled in: answer as if successful, store nothing.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
		}

		$name    = AICXA_Visitors::clean_contact( 'name', $request['name'] );
		$email   = AICXA_Visitors::clean_contact( 'email', $request['email'] );
		$phone   = AICXA_Visitors::clean_contact( 'phone', $request['phone'] );
		$message = self::clean_message( (string) $request['message'] );
		$errors  = array();

		if ( '' === $name ) {
			$errors['name'] = __( 'Please enter your name.', 'ai-customer-experience' );
		}
		if ( '' === $email ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'ai-customer-experience' );
		}
		$phone_mode = (string) $settings['contact_phone'];
		if ( 'hidden' === $phone_mode ) {
			$phone = '';
		} elseif ( 'required' === $phone_mode && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			$errors['phone'] = __( 'Please enter your phone number.', 'ai-customer-experience' );
		} elseif ( '' !== $phone && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			$errors['phone'] = __( 'Please enter a valid phone number.', 'ai-customer-experience' );
		}
		$consent = rest_sanitize_boolean( $request['consent'] );
		if ( ! empty( $settings['contact_require_consent'] ) && ! $consent ) {
			$errors['consent'] = __( 'Please confirm the consent statement.', 'ai-customer-experience' );
		}
		if ( $errors ) {
			return new WP_Error(
				'aicxa_invalid_contact',
				__( 'Please check the highlighted fields.', 'ai-customer-experience' ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}

		$conversation = self::conversation_for( $request, $visitor );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		$was_lead = '' !== (string) $visitor->lead_status;
		AICXA_Visitors::update_contact(
			(int) $visitor->id,
			array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			)
		);
		$consent_text = ! empty( $settings['contact_require_consent'] ) ? (string) $settings['consent_text'] : '';
		if ( $consent ) {
			AICXA_Visitors::record_consent( (int) $visitor->id );
		}
		if ( ! $was_lead ) {
			AICXA_Visitors::set_lead_status( (int) $visitor->id, 'new', 'contact_form' );
		}

		$fields = array_filter(
			array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			)
		);
		AICXA_Conversations::add_message(
			$conversation,
			'visitor',
			'' !== $message ? $message : __( 'Contact details submitted.', 'ai-customer-experience' ),
			'contact',
			array(
				'contact' => $fields,
				'consent' => $consent ? $consent_text : '',
			)
		);
		AICXA_Activity::log(
			'contact_submitted',
			(int) $visitor->id,
			(int) $conversation->id,
			AICXA_Visitors::clean_url( (string) $request['page_url'] ),
			array(
				'consent'      => (bool) $consent,
				'consent_text' => $consent_text,
			)
		);
		$confirmation = AICXA_Conversations::add_message(
			$conversation,
			'bot',
			__( 'Thank you! Your details were sent to the team, who will get back to you.', 'ai-customer-experience' ),
			'notice',
			array( 'source' => 'contact' )
		);

		if ( ! $was_lead ) {
			self::notify_new_lead( (int) $visitor->id, $message );
		}

		return self::no_cache(
			rest_ensure_response(
				array(
					'ok'           => true,
					'conversation' => $conversation->conversation_uuid,
					'messages'     => $confirmation ? array( self::public_message( $confirmation ) ) : array(),
				)
			)
		);
	}

	/**
	 * Whether the visitor must enter their details before chatting.
	 *
	 * @param object $visitor Visitor row.
	 * @return bool
	 */
	public static function details_required( $visitor ) {
		return (bool) AICXA_Settings::get( 'require_details' ) && ! AICXA_Visitors::has_details( $visitor );
	}

	/**
	 * POST /chat/details — the details a visitor enters before chatting.
	 *
	 * Identity comes only from the visitor ID and its secret token (never from the
	 * email address or phone number entered). Details already on the visitor
	 * record are not replaced; empty fields are filled in. The visitor becomes a
	 * lead and the details are linked to the open conversation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function details( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$visitor = self::visitor( $request );
		if ( is_wp_error( $visitor ) ) {
			return $visitor;
		}
		if ( ! AICXA_Rate_Limiter::hit( 'details_visitor', 'v' . $visitor->id ) || ! AICXA_Rate_Limiter::hit( 'details_ip', AICXA_Rate_Limiter::client_ip() ) ) {
			return self::too_many();
		}

		// Already given (for example in another tab): nothing to change.
		if ( AICXA_Visitors::has_details( $visitor ) ) {
			return self::no_cache(
				rest_ensure_response(
					array(
						'ok'               => true,
						'details_required' => false,
						'conversation'     => '',
					)
				)
			);
		}

		// Honeypot filled in: refuse quietly, store nothing.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return self::error( 'aicxa_invalid_details', __( 'Please check the highlighted fields.', 'ai-customer-experience' ), 400 );
		}

		$settings               = AICXA_Settings::all();
		list( $clean, $errors ) = AICXA_Visitors::validate_details( $request['name'], $request['email'], $request['phone'] );
		$consent                = rest_sanitize_boolean( $request['consent'] );
		if ( ! empty( $settings['contact_require_consent'] ) && ! $consent ) {
			$errors['consent'] = __( 'Please confirm the consent statement.', 'ai-customer-experience' );
		}
		if ( $errors ) {
			return new WP_Error(
				'aicxa_invalid_details',
				__( 'Please check the highlighted fields.', 'ai-customer-experience' ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}

		$conversation = self::conversation_for( $request, $visitor );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		// Fill in only what the record does not have yet.
		$fields = array();
		foreach ( array( 'name', 'email', 'phone' ) as $key ) {
			if ( '' !== $clean[ $key ] && '' === trim( (string) $visitor->{$key} ) ) {
				$fields[ $key ] = $clean[ $key ];
			}
		}
		if ( $fields && ! AICXA_Visitors::update_contact( (int) $visitor->id, $fields ) ) {
			return self::error( 'aicxa_unavailable', __( 'Your details could not be saved. Please try again.', 'ai-customer-experience' ), 503 );
		}
		if ( $consent ) {
			AICXA_Visitors::record_consent( (int) $visitor->id );
		}
		$was_lead = '' !== (string) $visitor->lead_status;
		if ( ! $was_lead ) {
			AICXA_Visitors::set_lead_status( (int) $visitor->id, 'new', 'pre_chat' );
		}
		$consent_text = ! empty( $settings['contact_require_consent'] ) ? (string) $settings['consent_text'] : '';
		AICXA_Conversations::add_message(
			$conversation,
			'visitor',
			__( 'Details entered before chatting.', 'ai-customer-experience' ),
			'contact',
			array(
				'contact' => array_filter( $clean ),
				'consent' => $consent ? $consent_text : '',
				'source'  => 'pre_chat',
			)
		);
		AICXA_Activity::log(
			'details_submitted',
			(int) $visitor->id,
			(int) $conversation->id,
			AICXA_Visitors::clean_url( (string) $request['page_url'] ),
			array(
				'fields'       => array_keys( array_filter( $clean ) ),
				'consent'      => (bool) $consent,
				'consent_text' => $consent_text,
			)
		);
		if ( ! $was_lead ) {
			self::notify_new_lead( (int) $visitor->id, '' );
		}

		$visitor = AICXA_Visitors::find( (int) $visitor->id );
		if ( ! AICXA_Visitors::has_details( $visitor ) ) {
			return self::error( 'aicxa_unavailable', __( 'Your details could not be saved. Please try again.', 'ai-customer-experience' ), 503 );
		}
		return self::no_cache(
			rest_ensure_response(
				array(
					'ok'               => true,
					'details_required' => false,
					'conversation'     => $conversation->conversation_uuid,
				)
			)
		);
	}

	/**
	 * POST /chat/close — the visitor ends the conversation ("Start a new conversation").
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function close( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$visitor = self::visitor( $request );
		if ( is_wp_error( $visitor ) ) {
			return $visitor;
		}
		$conversation = AICXA_Conversations::for_visitor( (string) $request['conversation'], (int) $visitor->id );
		if ( ! $conversation ) {
			return self::error( 'aicxa_not_found', __( 'Conversation not found.', 'ai-customer-experience' ), 404 );
		}
		if ( 'open' === $conversation->status ) {
			AICXA_Conversations::set_status( array( (int) $conversation->id ), 'closed' );
		}
		return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
	}

	/**
	 * POST /chat/ping — page view of a visitor who has used the chat before.
	 *
	 * The widget only sends this when it already holds a visitor token; ordinary
	 * visitors who never opened the chat are not tracked.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ping( WP_REST_Request $request ) {
		$gate = self::gate();
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$visitor = self::visitor( $request );
		if ( is_wp_error( $visitor ) ) {
			return $visitor;
		}
		if ( AICXA_Rate_Limiter::hit( 'ping_visitor', 'v' . $visitor->id ) ) {
			$url = AICXA_Visitors::clean_url( (string) $request['page_url'] );
			AICXA_Visitors::touch( (int) $visitor->id, $url, true );
			if ( '' !== $url ) {
				AICXA_Activity::log( 'page_view', (int) $visitor->id, 0, $url, array( 'title' => mb_substr( sanitize_text_field( (string) $request['page_title'] ), 0, 200 ) ) );
			}
		}
		return self::no_cache( rest_ensure_response( array( 'ok' => true ) ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * The conversation named in the request (owned by the visitor), or a new one.
	 *
	 * Archived or closed-by-admin conversations are not continued; a new one starts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param object          $visitor Visitor.
	 * @return object|WP_Error
	 */
	private static function conversation_for( WP_REST_Request $request, $visitor ) {
		$uuid = (string) $request['conversation'];
		if ( '' !== $uuid ) {
			$conversation = AICXA_Conversations::for_visitor( $uuid, (int) $visitor->id );
			if ( ! $conversation ) {
				return self::error( 'aicxa_not_found', __( 'Conversation not found.', 'ai-customer-experience' ), 404 );
			}
			if ( 'archived' !== $conversation->status ) {
				return $conversation;
			}
		}
		$conversation = AICXA_Conversations::create(
			(int) $visitor->id,
			array(
				'page_url'   => (string) $request['page_url'],
				'page_title' => (string) $request['page_title'],
			)
		);
		if ( ! $conversation ) {
			return self::error( 'aicxa_unavailable', __( 'The chat is temporarily unavailable.', 'ai-customer-experience' ), 503 );
		}
		return $conversation;
	}

	/**
	 * Plain-text visitor message, trimmed to the maximum length.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function clean_message( $text ) {
		$text = sanitize_textarea_field( $text );
		$text = trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
		return mb_substr( $text, 0, AICXA_Conversations::MAX_MESSAGE_LENGTH );
	}

	/**
	 * Message as returned to the visitor.
	 *
	 * @param object $message Message row.
	 * @return array
	 */
	public static function public_message( $message ) {
		$meta = $message->metadata ? json_decode( $message->metadata, true ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'id'      => (int) $message->id,
			'sender'  => 'visitor' === $message->sender_type ? 'visitor' : 'bot',
			'type'    => (string) $message->message_type,
			'text'    => (string) $message->message_content,
			'time'    => mysql_to_rfc3339( $message->created_at ), // phpcs:ignore PHPCompatibility.Extensions.RemovedExtensions -- mysql_to_rfc3339() is a WordPress function.
			'links'   => isset( $meta['links'] ) && is_array( $meta['links'] ) ? array_values( $meta['links'] ) : array(),
			'sources' => ! empty( $meta['sources'] ), // Links are the sources of the answer.
		);
	}

	/**
	 * Marks a response as private and uncacheable (page caches and CDNs).
	 *
	 * @param WP_REST_Response $response Response.
	 * @return WP_REST_Response
	 */
	private static function no_cache( $response ) {
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	/**
	 * Emails the site owner about a new lead, if enabled in the settings.
	 *
	 * @param int    $visitor_id Visitor ID.
	 * @param string $message    Message from the form.
	 * @return void
	 */
	private static function notify_new_lead( $visitor_id, $message ) {
		$settings = AICXA_Settings::all();
		if ( empty( $settings['lead_notification'] ) ) {
			return;
		}
		$to = is_email( $settings['lead_notification_email'] ) ? $settings['lead_notification_email'] : get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$visitor = AICXA_Visitors::find( $visitor_id );
		if ( ! $visitor ) {
			return;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] New lead from the website chat', 'ai-customer-experience' ), $site );
		$lines   = array(
			__( 'A visitor left their contact details in the website chat.', 'ai-customer-experience' ),
			'',
			/* translators: %s: name. */
			sprintf( __( 'Name: %s', 'ai-customer-experience' ), $visitor->name ),
		);
		if ( ! empty( $visitor->email ) ) {
			/* translators: %s: email. */
			$lines[] = sprintf( __( 'Email: %s', 'ai-customer-experience' ), $visitor->email );
		}
		if ( ! empty( $visitor->phone ) ) {
			/* translators: %s: phone. */
			$lines[] = sprintf( __( 'Phone: %s', 'ai-customer-experience' ), $visitor->phone );
		}
		if ( '' !== $message ) {
			$lines[] = '';
			/* translators: %s: message. */
			$lines[] = sprintf( __( 'Message: %s', 'ai-customer-experience' ), $message );
		}
		$lines[] = '';
		$lines[] = admin_url( 'admin.php?page=aicxa-visitors&visitor=' . (int) $visitor->id );

		wp_mail( $to, $subject, implode( "\n", $lines ), array(), array() );
	}
}
