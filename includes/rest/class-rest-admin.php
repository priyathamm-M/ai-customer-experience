<?php
/**
 * Admin REST endpoints (namespace aicxa/v1). Internal plugin operations only.
 *
 * Every route requires the aicxa_manage capability and a valid REST nonce
 * (cookie authentication). Nothing here is reachable by visitors.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin REST controller.
 */
final class AICXA_Rest_Admin {

	const NS = 'aicxa/v1';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Permission check for all admin routes.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage() {
		if ( current_user_can( AICXA_Capabilities::MANAGE ) ) {
			return true;
		}
		return new WP_Error( 'aicxa_forbidden', __( 'You do not have permission to manage the content scanner.', 'ai-customer-experience' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public static function routes() {
		$perm = array( __CLASS__, 'can_manage' );

		register_rest_route(
			self::NS,
			'/scanner/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			self::NS,
			'/scanner/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'start' ),
				'permission_callback' => $perm,
				'args'                => array(
					'mode'       => array(
						'type'     => 'string',
						'enum'     => array( 'full', 'reindex', 'selected', 'failed' ),
						'required' => true,
					),
					'post_types' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'ids'        => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/scanner/stop',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'stop' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			self::NS,
			'/scanner/tick',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'tick' ),
				'permission_callback' => $perm,
			)
		);

		register_rest_route(
			self::NS,
			'/scanner/items',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'items_action' ),
				'permission_callback' => $perm,
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'reindex', 'exclude', 'include' ),
						'required' => true,
					),
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/scanner/items/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'item' ),
				'permission_callback' => $perm,
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * GET scanner/status.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		return rest_ensure_response( AICXA_Content_Scanner::status() );
	}

	/**
	 * POST scanner/start.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start( WP_REST_Request $request ) {
		$result = AICXA_Content_Scanner::start(
			$request['mode'],
			array(
				'post_types' => (array) $request['post_types'],
				'ids'        => (array) $request['ids'],
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 409 ) );
			return $result;
		}
		// Do a first batch right away so the admin sees progress immediately.
		AICXA_Content_Scanner::run_batch( 5 );
		return rest_ensure_response( AICXA_Content_Scanner::status() );
	}

	/**
	 * POST scanner/stop.
	 *
	 * @return WP_REST_Response
	 */
	public static function stop() {
		AICXA_Content_Scanner::stop();
		return rest_ensure_response( AICXA_Content_Scanner::status() );
	}

	/**
	 * POST scanner/tick — the admin screen drives a short batch.
	 *
	 * @return WP_REST_Response
	 */
	public static function tick() {
		$run            = AICXA_Content_Scanner::run_batch( 8 );
		$status         = AICXA_Content_Scanner::status();
		$status['tick'] = $run;
		return rest_ensure_response( $status );
	}

	/**
	 * POST scanner/items — bulk or single item actions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function items_action( WP_REST_Request $request ) {
		$ids = array_slice( array_filter( array_map( 'absint', (array) $request['ids'] ) ), 0, 500 );
		switch ( $request['action'] ) {
			case 'exclude':
				$changed = AICXA_Knowledge_Base::set_excluded( $ids, true );
				break;
			case 'include':
				$changed = AICXA_Knowledge_Base::set_excluded( $ids, false );
				AICXA_Content_Scanner::schedule();
				break;
			default:
				$changed = AICXA_Knowledge_Base::queue_manual( $ids );
				AICXA_Content_Scanner::schedule();
		}
		$status            = AICXA_Content_Scanner::status();
		$status['changed'] = $changed;
		return rest_ensure_response( $status );
	}

	/**
	 * GET scanner/items/{id} — extracted text and chunks for review.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function item( WP_REST_Request $request ) {
		$row = AICXA_Knowledge_Base::get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'aicxa_not_found', __( 'Record not found.', 'ai-customer-experience' ), array( 'status' => 404 ) );
		}
		$structured = json_decode( (string) $row->structured_data, true );
		return rest_ensure_response(
			array(
				'id'           => (int) $row->id,
				'post_id'      => (int) $row->post_id,
				'title'        => $row->title,
				'url'          => $row->source_url,
				'edit_url'     => get_edit_post_link( (int) $row->post_id, 'raw' ),
				'post_type'    => $row->post_type,
				'role'         => $row->content_role,
				'extractor'    => $row->extractor,
				'status'       => $row->indexing_status,
				'message'      => (string) $row->error_message,
				'word_count'   => (int) $row->word_count,
				'last_indexed' => $row->last_indexed ? AICXA_Admin::format_datetime( $row->last_indexed ) : '',
				'content'      => (string) $row->extracted_content,
				'faq'          => isset( $structured['faq'] ) ? $structured['faq'] : array(),
				'product'      => isset( $structured['product'] ) ? $structured['product'] : null,
				'chunks'       => AICXA_Knowledge_Base::chunks( (int) $row->id ),
			)
		);
	}
}
