<?php
/**
 * Knowledge Base admin actions (admin-post handlers).
 *
 * Every handler checks the aicxa_manage capability and a nonce before doing
 * anything. Actions never modify WordPress posts or products: they only
 * change knowledge-base records.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Knowledge Base admin controller.
 */
final class AICXA_Admin_Knowledge {

	const PAGE = 'aicxa-knowledge';

	/**
	 * Registers handlers.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_aicxa_kb_bulk', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_aicxa_kb_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_aicxa_kb_save', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Filter arguments accepted by the list, read from a request array.
	 *
	 * @param array $src Request data ($_GET or posted "filters").
	 * @return array
	 */
	public static function filters_from( array $src ) {
		$get = function ( $key, $fallback = '' ) use ( $src ) {
			return isset( $src[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $src[ $key ] ) ) : $fallback;
		};
		$f   = array(
			's'             => $get( 's' ),
			'search_in'     => $get( 'search_in', 'all' ),
			'content_type'  => sanitize_key( $get( 'content_type' ) ),
			'source_status' => sanitize_key( $get( 'source_status' ) ),
			'inclusion'     => sanitize_key( $get( 'inclusion' ) ),
			'kb_status'     => sanitize_key( $get( 'kb_status' ) ),
			'extractor'     => sanitize_key( $get( 'extractor' ) ),
			'role'          => sanitize_key( $get( 'role' ) ),
			'date_field'    => sanitize_key( $get( 'date_field', 'last_indexed' ) ),
			'date_from'     => $get( 'date_from' ),
			'date_to'       => $get( 'date_to' ),
			'orderby'       => sanitize_key( $get( 'orderby', 'last_indexed' ) ),
			'order'         => sanitize_key( $get( 'order', 'desc' ) ),
		);
		if ( ! in_array( $f['search_in'], array( 'all', 'title', 'content', 'sku' ), true ) ) {
			$f['search_in'] = 'all';
		}
		if ( ! in_array( $f['inclusion'], array( '', 'included', 'excluded' ), true ) ) {
			$f['inclusion'] = '';
		}
		if ( ! in_array( $f['date_field'], array( 'last_indexed', 'source_modified' ), true ) ) {
			$f['date_field'] = 'last_indexed';
		}
		if ( ! in_array( $f['orderby'], array( 'title', 'source_modified', 'last_indexed' ), true ) ) {
			$f['orderby'] = 'last_indexed';
		}
		if ( ! in_array( $f['order'], array( 'asc', 'desc' ), true ) ) {
			$f['order'] = 'desc';
		}
		foreach ( array( 'date_from', 'date_to' ) as $d ) {
			if ( '' !== $f[ $d ] && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f[ $d ] ) ) {
				$f[ $d ] = '';
			}
		}
		return $f;
	}

	/**
	 * Converts list filters to AICXA_Knowledge_Base::kb_query() arguments.
	 *
	 * @param array $f Filters.
	 * @return array
	 */
	public static function query_args( array $f ) {
		return array(
			'search'        => $f['s'],
			'search_in'     => $f['search_in'],
			'content_type'  => $f['content_type'],
			'source_status' => $f['source_status'],
			'inclusion'     => $f['inclusion'],
			'status'        => $f['kb_status'],
			'extractor'     => $f['extractor'],
			'role'          => $f['role'],
			'date_field'    => $f['date_field'],
			'date_from'     => $f['date_from'],
			'date_to'       => $f['date_to'],
			'orderby'       => $f['orderby'],
			'order'         => $f['order'],
		);
	}

	/**
	 * Permission and nonce gate.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private static function gate( $nonce_action ) {
		if ( ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the knowledge base.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Safe redirect back to a Knowledge Base screen.
	 *
	 * @param array $args Query args to add (notice, count).
	 * @return void
	 */
	private static function back( array $args ) {
		// Only called after gate() verified the nonce and capability.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		$to = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : ( isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '' );
		// phpcs:enable
		$base = admin_url( 'admin.php?page=' . self::PAGE );
		if ( 0 !== strpos( $to, $base ) ) {
			$to = $base;
		}
		$to = remove_query_arg( array( 'aicxa_notice', 'aicxa_count' ), $to );
		wp_safe_redirect( add_query_arg( $args, $to ) );
		exit;
	}

	/**
	 * Bulk actions on selected records or on every record matching the filters.
	 *
	 * @return void
	 */
	public static function handle_bulk() {
		self::gate( 'aicxa_kb_bulk' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in gate().
		$action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$all    = ! empty( $_POST['select_all_matching'] );
		$ids    = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array();
		$filter = isset( $_POST['filters'] ) && is_array( $_POST['filters'] ) ? self::filters_from( wp_unslash( $_POST['filters'] ) ) : self::filters_from( array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per key in filters_from().
		// phpcs:enable

		if ( ! in_array( $action, array( 'include', 'exclude', 'reindex', 'delete' ), true ) ) {
			self::back( array( 'aicxa_notice' => 'kb_no_action' ) );
		}
		if ( $all ) {
			$ids = self::matching_ids( $filter );
		}
		if ( ! $ids ) {
			self::back( array( 'aicxa_notice' => 'kb_none_selected' ) );
		}

		$count = self::apply( $action, $ids );
		self::back(
			array(
				'aicxa_notice' => 'kb_' . $action,
				'aicxa_count'  => $count,
			)
		);
	}

	/**
	 * IDs of every record matching the filters, read in pages of 500.
	 *
	 * @param array $filter Filters.
	 * @return int[]
	 */
	public static function matching_ids( array $filter ) {
		$ids  = array();
		$page = 1;
		do {
			$args             = self::query_args( $filter );
			$args['page']     = $page;
			$args['per_page'] = 100;
			$result           = AICXA_Knowledge_Base::kb_query( $args );
			foreach ( $result['items'] as $item ) {
				$ids[] = (int) $item->id;
			}
			++$page;
			$fetched = count( $result['items'] );
		} while ( 100 === $fetched && $page <= 2000 );
		return $ids;
	}

	/**
	 * Applies an action to records.
	 *
	 * @param string $action include|exclude|reindex|delete.
	 * @param int[]  $ids    Record IDs.
	 * @return int Records affected.
	 */
	public static function apply( $action, array $ids ) {
		switch ( $action ) {
			case 'exclude':
				return AICXA_Knowledge_Base::set_excluded( $ids, true );
			case 'include':
				$n = AICXA_Knowledge_Base::set_excluded( $ids, false );
				AICXA_Content_Scanner::schedule();
				return $n;
			case 'delete':
				foreach ( $ids as $id ) {
					AICXA_Knowledge_Base::delete( (int) $id );
				}
				return count( $ids );
			case 'reindex':
				$n = AICXA_Knowledge_Base::queue_manual( $ids );
				AICXA_Content_Scanner::schedule();
				if ( $n <= 20 ) {
					AICXA_Content_Scanner::run_batch( 10 ); // Small requests: show the result right away.
				}
				return $n;
		}
		return 0;
	}

	/**
	 * Single-record actions from links: include, exclude, reindex, delete, acknowledge.
	 *
	 * @return void
	 */
	public static function handle_action() {
		self::gate( 'aicxa_kb_action' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in gate().
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		// phpcs:enable
		if ( ! $id || ! AICXA_Knowledge_Base::get( $id ) ) {
			self::back( array( 'aicxa_notice' => 'kb_not_found' ) );
		}
		if ( 'acknowledge' === $do ) {
			AICXA_Knowledge_Base::acknowledge_review( $id );
			self::back( array( 'aicxa_notice' => 'kb_acknowledged' ) );
		}
		if ( ! in_array( $do, array( 'include', 'exclude', 'reindex', 'delete' ), true ) ) {
			self::back( array( 'aicxa_notice' => 'kb_no_action' ) );
		}
		$count = self::apply( $do, array( $id ) );
		$args  = array(
			'aicxa_notice' => 'kb_' . $do,
			'aicxa_count'  => $count,
		);
		if ( 'delete' === $do ) {
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) ) );
			exit;
		}
		self::back( $args );
	}

	/**
	 * Saves overrides, or restores one/all original values.
	 *
	 * @return void
	 */
	public static function handle_save() {
		self::gate( 'aicxa_kb_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in gate().
		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$restore = isset( $_POST['restore'] ) ? sanitize_text_field( wp_unslash( $_POST['restore'] ) ) : '';
		if ( ! $id || ! AICXA_Knowledge_Base::get( $id ) ) {
			self::back( array( 'aicxa_notice' => 'kb_not_found' ) );
		}

		if ( '' !== $restore ) {
			$result = AICXA_Knowledge_Base::restore_override( $id, $restore );
			self::back( array( 'aicxa_notice' => is_wp_error( $result ) ? 'kb_error' : 'kb_restored' ) );
		}

		$input = array(
			'title'   => isset( $_POST['kb_title'] ) ? wp_unslash( $_POST['kb_title'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in save_override().
			'content' => isset( $_POST['kb_content'] ) ? wp_unslash( $_POST['kb_content'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in save_override().
		);
		if ( isset( $_POST['kb_product'] ) && is_array( $_POST['kb_product'] ) ) {
			$input['product'] = wp_unslash( $_POST['kb_product'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field in save_override().
		}
		if ( isset( $_POST['kb_has_variations'] ) ) {
			$shown                        = isset( $_POST['kb_variation_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['kb_variation_ids'] ) ) : array();
			$included                     = isset( $_POST['kb_variations_included'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['kb_variations_included'] ) ) : array();
			$input['excluded_variations'] = array_values( array_diff( $shown, $included ) );
		}
		// phpcs:enable

		$result = AICXA_Knowledge_Base::save_override( $id, $input, get_current_user_id() );
		self::back( array( 'aicxa_notice' => is_wp_error( $result ) ? 'kb_error' : 'kb_saved' ) );
	}

	/**
	 * Notice texts for redirects.
	 *
	 * @param int $count Count from the query string.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function notices( $count ) {
		return array(
			/* translators: %d: number of records. */
			'kb_include'       => array( 'success', sprintf( _n( '%d record included in the knowledge base.', '%d records included in the knowledge base.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of records. */
			'kb_exclude'       => array( 'success', sprintf( _n( '%d record excluded. Its data is kept and it can be restored at any time.', '%d records excluded. Their data is kept and they can be restored at any time.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of records. */
			'kb_reindex'       => array( 'success', sprintf( _n( '%d record queued for reindexing. Manual edits are kept.', '%d records queued for reindexing. Manual edits are kept.', $count, 'ai-customer-experience' ), $count ) ),
			/* translators: %d: number of records. */
			'kb_delete'        => array( 'success', sprintf( _n( '%d knowledge-base record deleted. The WordPress content was not changed.', '%d knowledge-base records deleted. The WordPress content was not changed.', $count, 'ai-customer-experience' ), $count ) ),
			'kb_saved'         => array( 'success', __( 'Changes saved. They are kept when the content is reindexed.', 'ai-customer-experience' ) ),
			'kb_restored'      => array( 'success', __( 'Original scanner content restored.', 'ai-customer-experience' ) ),
			'kb_acknowledged'  => array( 'success', __( 'Marked as reviewed.', 'ai-customer-experience' ) ),
			'kb_none_selected' => array( 'warning', __( 'Select at least one record.', 'ai-customer-experience' ) ),
			'kb_no_action'     => array( 'warning', __( 'Choose an action.', 'ai-customer-experience' ) ),
			'kb_not_found'     => array( 'error', __( 'That record no longer exists.', 'ai-customer-experience' ) ),
			'kb_error'         => array( 'error', __( 'The change could not be saved.', 'ai-customer-experience' ) ),
		);
	}

	/**
	 * Signed URL for a single-record action.
	 *
	 * @param string $task        Action.
	 * @param int    $id          Record ID.
	 * @param string $redirect_to Where to return.
	 * @return string
	 */
	public static function action_url( $task, $id, $redirect_to ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'      => 'aicxa_kb_action',
					'do'          => $task,
					'id'          => (int) $id,
					'redirect_to' => rawurlencode( $redirect_to ),
				),
				admin_url( 'admin-post.php' )
			),
			'aicxa_kb_action'
		);
	}
}
