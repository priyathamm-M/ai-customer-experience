<?php
/**
 * Admin actions for Visitors & Leads and Conversations.
 *
 * Permissions:
 * - Viewing, editing contact details, lead status, visitor status, conversation
 *   status and notes: aicxa_view_conversations.
 * - Deleting visitors or conversations: aicxa_manage.
 * Every action verifies a nonce.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visitors, leads and conversations controller.
 */
final class AICXA_Admin_Crm {

	/**
	 * Registers admin-post handlers (logged-in users only; no nopriv variants).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_aicxa_visitor_save', array( __CLASS__, 'visitor_save' ) );
		add_action( 'admin_post_aicxa_visitor_action', array( __CLASS__, 'visitor_action' ) );
		add_action( 'admin_post_aicxa_visitor_bulk', array( __CLASS__, 'visitor_bulk' ) );
		add_action( 'admin_post_aicxa_conversation_action', array( __CLASS__, 'conversation_action' ) );
		add_action( 'admin_post_aicxa_conversation_bulk', array( __CLASS__, 'conversation_bulk' ) );
		add_action( 'admin_post_aicxa_note_add', array( __CLASS__, 'note_add' ) );
		add_action( 'admin_post_aicxa_note_delete', array( __CLASS__, 'note_delete' ) );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Capability and nonce check; dies on failure.
	 *
	 * @param string $cap    Capability.
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function gate( $cap, $action ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirects to a plugin admin page with a notice.
	 *
	 * The target comes from a "return" field but is accepted only when it is a
	 * Visitors or Conversations screen of this site.
	 *
	 * @param string $notice Notice key.
	 * @param int    $count  Count shown in the notice.
	 * @param string $fallback Fallback page slug.
	 * @return void
	 */
	private static function back( $notice, $count = 0, $fallback = 'aicxa-visitors' ) {
		$target = isset( $_REQUEST['return'] ) ? esc_url_raw( wp_unslash( $_REQUEST['return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in gate().
		$allow  = array( admin_url( 'admin.php?page=aicxa-visitors' ), admin_url( 'admin.php?page=aicxa-conversations' ) );
		$ok     = false;
		foreach ( $allow as $prefix ) {
			if ( 0 === strpos( $target, $prefix ) ) {
				$ok = true;
			}
		}
		if ( ! $ok ) {
			$target = admin_url( 'admin.php?page=' . $fallback );
		}
		$target = remove_query_arg( array( 'aicxa_notice', 'aicxa_count' ), $target );
		wp_safe_redirect(
			add_query_arg(
				array(
					'aicxa_notice' => $notice,
					'aicxa_count'  => (int) $count,
				),
				$target
			)
		);
		exit;
	}

	/**
	 * Notice texts for this controller.
	 *
	 * @param int $count Count.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function notices( $count ) {
		return array(
			'visitor_saved'         => array( 'success', __( 'Visitor details saved.', 'ai-customer-experience' ) ),
			/* translators: %d: number of visitors. */
			'visitors_updated'      => array( 'success', sprintf( _n( '%d visitor updated.', '%d visitors updated.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of visitors. */
			'visitors_deleted'      => array( 'success', sprintf( _n( '%d visitor and their conversations were deleted.', '%d visitors and their conversations were deleted.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of conversations. */
			'conversations_updated' => array( 'success', sprintf( _n( '%d conversation updated.', '%d conversations updated.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of conversations. */
			'conversations_deleted' => array( 'success', sprintf( _n( '%d conversation deleted.', '%d conversations deleted.', $count, 'ai-customer-experience' ), $count ) ),
			'note_added'            => array( 'success', __( 'Note added.', 'ai-customer-experience' ) ),
			'note_deleted'          => array( 'success', __( 'Note deleted.', 'ai-customer-experience' ) ),
			'note_empty'            => array( 'error', __( 'The note is empty.', 'ai-customer-experience' ) ),
			'invalid_email'         => array( 'error', __( 'The email address is not valid; the other details were saved.', 'ai-customer-experience' ) ),
			'nothing_selected'      => array( 'error', __( 'Select at least one item and an action.', 'ai-customer-experience' ) ),
		);
	}

	/**
	 * Admin-post URL for a GET action (with nonce).
	 *
	 * @param string $action admin-post action.
	 * @param array  $args   Query args.
	 * @param string $return_url Return URL.
	 * @return string
	 */
	public static function action_url( $action, array $args, $return_url ) {
		$args = array_merge(
			array(
				'action' => $action,
				'return' => rawurlencode( $return_url ),
			),
			$args
		);
		$key  = $action . '_' . ( isset( $args['id'] ) ? (int) $args['id'] : 0 );
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $key );
	}

	/* ------------------------------------------------------------------ */

	/*
	 * Every handler below calls self::gate() (capability check + check_admin_referer())
	 * before it uses any submitted value. Only the object ID is read first, to
	 * build the nonce action name; it is cast with absint().
	 */
	// phpcs:disable WordPress.Security.NonceVerification

	/**
	 * Saves contact details, lead status and visitor status.
	 *
	 * @return void
	 */
	public static function visitor_save() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_visitor_save_' . $id );
		$visitor = AICXA_Visitors::find( $id );
		if ( ! $visitor ) {
			wp_die( esc_html__( 'Visitor not found.', 'ai-customer-experience' ), 404 );
		}

		$fields = array();
		foreach ( array( 'name', 'email', 'phone', 'company' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$fields[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		$bad_email = isset( $fields['email'] ) && '' !== $fields['email'] && ! is_email( $fields['email'] );
		if ( $bad_email ) {
			unset( $fields['email'] );
		}
		AICXA_Visitors::update_contact( $id, $fields );

		$lead = isset( $_POST['lead_status'] ) ? sanitize_key( wp_unslash( $_POST['lead_status'] ) ) : (string) $visitor->lead_status;
		if ( 'none' === $lead ) {
			$lead = '';
		}
		AICXA_Visitors::set_lead_status( $id, $lead, 'manual', get_current_user_id() );

		$status = isset( $_POST['visitor_status'] ) ? sanitize_key( wp_unslash( $_POST['visitor_status'] ) ) : '';
		if ( in_array( $status, AICXA_Visitors::STATUSES, true ) ) {
			AICXA_Visitors::set_status( $id, $status );
		}

		self::back( $bad_email ? 'invalid_email' : 'visitor_saved' );
	}

	/**
	 * Single visitor actions (GET): delete.
	 *
	 * @return void
	 */
	public static function visitor_action() {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next.
		$task = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'delete' !== $task ) {
			wp_die( esc_html__( 'Unknown action.', 'ai-customer-experience' ), 400 );
		}
		self::gate( AICXA_Capabilities::MANAGE, 'aicxa_visitor_action_' . $id );
		$n = AICXA_Visitors::delete( array( $id ) );
		// The visitor no longer exists, so return to the list.
		$_REQUEST['return'] = admin_url( 'admin.php?page=aicxa-visitors' );
		self::back( 'visitors_deleted', $n );
	}

	/**
	 * Bulk visitor actions.
	 *
	 * @return void
	 */
	public static function visitor_bulk() {
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_visitor_bulk' );
		$task = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$ids  = array_values( array_filter( $ids ) );
		if ( ! $ids || '' === $task ) {
			self::back( 'nothing_selected' );
		}

		if ( 'delete' === $task ) {
			if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
				wp_die( esc_html__( 'You do not have permission to delete visitors.', 'ai-customer-experience' ), 403 );
			}
			self::back( 'visitors_deleted', AICXA_Visitors::delete( $ids ) );
		}

		$n = 0;
		foreach ( $ids as $id ) {
			if ( 0 === strpos( $task, 'lead_' ) ) {
				$status = substr( $task, 5 );
				$status = 'none' === $status ? '' : $status;
				$n     += AICXA_Visitors::set_lead_status( $id, $status, 'manual', get_current_user_id() ) ? 1 : 0;
			} elseif ( 'block' === $task || 'unblock' === $task ) {
				$n += AICXA_Visitors::set_status( $id, 'block' === $task ? 'blocked' : 'active' ) ? 1 : 0;
			}
		}
		self::back( 'visitors_updated', $n );
	}

	/**
	 * Single conversation actions (GET): close, reopen, archive, delete.
	 *
	 * @return void
	 */
	public static function conversation_action() {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next.
		$task = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'close'   => 'closed',
			'reopen'  => 'open',
			'archive' => 'archived',
		);
		if ( 'delete' === $task ) {
			self::gate( AICXA_Capabilities::MANAGE, 'aicxa_conversation_action_' . $id );
			$n                  = AICXA_Conversations::delete( array( $id ) );
			$_REQUEST['return'] = admin_url( 'admin.php?page=aicxa-conversations' );
			self::back( 'conversations_deleted', $n, 'aicxa-conversations' );
		}
		if ( ! isset( $map[ $task ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'ai-customer-experience' ), 400 );
		}
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_conversation_action_' . $id );
		self::back( 'conversations_updated', AICXA_Conversations::set_status( array( $id ), $map[ $task ] ), 'aicxa-conversations' );
	}

	/**
	 * Bulk conversation actions.
	 *
	 * @return void
	 */
	public static function conversation_bulk() {
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_conversation_bulk' );
		$task = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) ) : array();
		$map  = array(
			'close'   => 'closed',
			'reopen'  => 'open',
			'archive' => 'archived',
		);
		if ( ! $ids || ( ! isset( $map[ $task ] ) && 'delete' !== $task ) ) {
			self::back( 'nothing_selected', 0, 'aicxa-conversations' );
		}
		if ( 'delete' === $task ) {
			if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
				wp_die( esc_html__( 'You do not have permission to delete conversations.', 'ai-customer-experience' ), 403 );
			}
			self::back( 'conversations_deleted', AICXA_Conversations::delete( $ids ), 'aicxa-conversations' );
		}
		self::back( 'conversations_updated', AICXA_Conversations::set_status( $ids, $map[ $task ] ), 'aicxa-conversations' );
	}

	/**
	 * Adds an internal note to a visitor or conversation.
	 *
	 * @return void
	 */
	public static function note_add() {
		$type = isset( $_POST['object_type'] ) ? sanitize_key( wp_unslash( $_POST['object_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next.
		$id   = isset( $_POST['object_id'] ) ? absint( $_POST['object_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_note_add_' . $type . '_' . $id );
		$exists = 'visitor' === $type ? AICXA_Visitors::find( $id ) : ( 'conversation' === $type ? AICXA_Conversations::find( $id ) : null );
		if ( ! $exists ) {
			wp_die( esc_html__( 'Item not found.', 'ai-customer-experience' ), 404 );
		}
		$text = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$note = AICXA_Notes::add( $type, $id, $text, get_current_user_id() );
		self::back( $note ? 'note_added' : 'note_empty', 0, 'visitor' === $type ? 'aicxa-visitors' : 'aicxa-conversations' );
	}

	/**
	 * Deletes a note (GET with nonce).
	 *
	 * @return void
	 */
	public static function note_delete() {
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next.
		$type = isset( $_GET['object_type'] ) ? sanitize_key( wp_unslash( $_GET['object_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$obj  = isset( $_GET['object_id'] ) ? absint( $_GET['object_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::gate( AICXA_Capabilities::VIEW, 'aicxa_note_delete_' . $id );
		$ok = AICXA_Notes::delete( $id, $type, $obj );
		self::back( $ok ? 'note_deleted' : 'nothing_selected', 0, 'visitor' === $type ? 'aicxa-visitors' : 'aicxa-conversations' );
	}

	// phpcs:enable WordPress.Security.NonceVerification

	/* ------------------------------------------------------------------ */

	/**
	 * Renders the notes card for an object.
	 *
	 * @param string $type   visitor|conversation.
	 * @param int    $id     Object ID.
	 * @param string $return_url Return URL.
	 * @return void
	 */
	public static function render_notes( $type, $id, $return_url ) {
		$notes = AICXA_Notes::for_object( $type, $id );
		?>
		<section class="aicxa-card aicxa-notes">
			<header class="aicxa-card__head">
				<h3><?php esc_html_e( 'Internal notes', 'ai-customer-experience' ); ?></h3>
				<span class="aicxa-muted"><?php esc_html_e( 'Only visible to administrators', 'ai-customer-experience' ); ?></span>
			</header>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aicxa-note-form">
				<input type="hidden" name="action" value="aicxa_note_add">
				<input type="hidden" name="object_type" value="<?php echo esc_attr( $type ); ?>">
				<input type="hidden" name="object_id" value="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="return" value="<?php echo esc_attr( $return_url ); ?>">
				<?php wp_nonce_field( 'aicxa_note_add_' . $type . '_' . $id ); ?>
				<label class="screen-reader-text" for="aicxa-note-<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'New note', 'ai-customer-experience' ); ?></label>
				<textarea id="aicxa-note-<?php echo esc_attr( $type ); ?>" name="note" rows="3" class="large-text" maxlength="5000" placeholder="<?php esc_attr_e( 'Add a note…', 'ai-customer-experience' ); ?>"></textarea>
				<p><button type="submit" class="button"><?php esc_html_e( 'Add note', 'ai-customer-experience' ); ?></button></p>
			</form>
			<?php if ( $notes ) : ?>
				<ul class="aicxa-note-list">
					<?php foreach ( $notes as $note ) : ?>
						<?php $author = $note->user_id ? get_userdata( (int) $note->user_id ) : null; ?>
						<li>
							<div class="aicxa-note-list__text"><?php echo nl2br( esc_html( $note->note ) ); ?></div>
							<div class="aicxa-muted aicxa-small">
								<?php echo esc_html( ( $author ? $author->display_name : __( 'Unknown user', 'ai-customer-experience' ) ) . ' · ' . AICXA_Admin::format_datetime( $note->created_at ) ); ?>
								· <a class="aicxa-link-danger" href="
								<?php
								echo esc_url(
									self::action_url(
										'aicxa_note_delete',
										array(
											'id'          => (int) $note->id,
											'object_type' => $type,
											'object_id'   => $id,
										),
										$return_url
									)
								);
								?>
																		" data-aicxa-confirm="<?php esc_attr_e( 'Delete this note?', 'ai-customer-experience' ); ?>"><?php esc_html_e( 'Delete', 'ai-customer-experience' ); ?></a>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Pagination links.
	 *
	 * @param int    $pages Total pages.
	 * @param int    $page  Current page.
	 * @param string $base  Base URL.
	 * @return void
	 */
	public static function pagination( $pages, $page, $base ) {
		if ( $pages < 2 ) {
			return;
		}
		echo '<nav class="aicxa-pagination" aria-label="' . esc_attr__( 'Pagination', 'ai-customer-experience' ) . '">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', $base ),
					'format'    => '',
					'current'   => $page,
					'total'     => $pages,
					'prev_text' => __( '‹ Previous', 'ai-customer-experience' ),
					'next_text' => __( 'Next ›', 'ai-customer-experience' ),
				)
			)
		);
		echo '</nav>';
	}

	/**
	 * Request filters for a list screen (GET, read-only).
	 *
	 * @param string[] $keys Allowed keys.
	 * @return array<string,string>
	 */
	public static function filters( array $keys ) {
		$out = array();
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filters.
			$out[ $key ] = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		}
		return $out;
	}
}
