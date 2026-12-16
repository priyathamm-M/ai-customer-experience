<?php
/**
 * Settings → Search index: index status, fallbacks, storage, flagged passages,
 * rebuild, built-in benchmark and synthetic benchmark data (1.4.0).
 *
 * Every action requires the aicxa_manage capability and a nonce (admin-post,
 * POST only).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search index admin actions.
 */
final class AICXA_Admin_Search {

	/** Actions handled here. */
	const ACTIONS = array( 'aicxa_search_rebuild', 'aicxa_search_build_now', 'aicxa_search_benchmark', 'aicxa_bench_create', 'aicxa_bench_continue', 'aicxa_bench_run', 'aicxa_bench_remove', 'aicxa_pii_approval', 'aicxa_search_reset_fallbacks' );

	/**
	 * Registers actions.
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'handle' ) );
		}
	}

	/**
	 * Notices for redirects.
	 *
	 * @param int $count Count from the URL.
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function notices( $count ) {
		return array(
			'search_rebuild'           => array( 'success', __( 'The search index is being rebuilt. The previous search answers visitors until it is complete.', 'ai-customer-experience' ) ),
			/* translators: %d: knowledge records processed. */
			'search_built'             => array( 'success', sprintf( __( 'Build step finished (%d records processed so far).', 'ai-customer-experience' ), $count ) ),
			'search_benchmark'         => array( 'success', __( 'Benchmark finished. See the results below.', 'ai-customer-experience' ) ),
			/* translators: %d: synthetic passages. */
			'bench_progress'           => array( 'info', sprintf( __( 'Creating synthetic benchmark data: %d passages so far…', 'ai-customer-experience' ), $count ) ),
			'bench_ready'              => array( 'success', __( 'Synthetic benchmark data is ready. Run the synthetic benchmark below.', 'ai-customer-experience' ) ),
			'bench_failed'             => array( 'error', __( 'The synthetic benchmark tables could not be created. Check that the database user can create tables.', 'ai-customer-experience' ) ),
			'bench_backup_needed'      => array( 'warning', __( 'Please confirm that you made a backup before creating synthetic data.', 'ai-customer-experience' ) ),
			'bench_removed'            => array( 'success', __( 'Synthetic benchmark data was removed (only the aicxa_bench_* tables were dropped).', 'ai-customer-experience' ) ),
			'bench_remove_failed'      => array( 'error', __( 'Some synthetic benchmark tables could not be removed.', 'ai-customer-experience' ) ),
			'pii_approved'             => array( 'success', __( 'The passage is approved and can be used in chat answers again (other rules still apply).', 'ai-customer-experience' ) ),
			'pii_revoked'              => array( 'success', __( 'Approval revoked: the passage is kept out of chat answers.', 'ai-customer-experience' ) ),
			'search_fallbacks_cleared' => array( 'success', __( 'Fallback counters were reset.', 'ai-customer-experience' ) ),
		);
	}

	/**
	 * Handles an action.
	 *
	 * @return void
	 */
	public static function handle() {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
		if ( ! in_array( $action, self::ACTIONS, true ) || ! current_user_can( AICXA_Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ai-customer-experience' ), 403 );
		}
		check_admin_referer( $action );
		$back   = admin_url( 'admin.php?page=aicxa-settings&tab=search' );
		$notice = '';
		$count  = 0;
		switch ( $action ) {
			case 'aicxa_search_rebuild':
				AICXA_Search_Index::request_rebuild();
				$notice = 'search_rebuild';
				break;
			case 'aicxa_search_build_now':
				$state  = AICXA_Search_Index::build_batch( 20.0 );
				$count  = (int) $state['done'];
				$notice = 'search_built';
				break;
			case 'aicxa_search_benchmark':
				AICXA_Search_Benchmark::run_live();
				$notice = 'search_benchmark';
				break;
			case 'aicxa_bench_create':
				if ( empty( $_POST['backup_confirmed'] ) ) {
					$notice = 'bench_backup_needed';
					break;
				}
				$size = isset( $_POST['passages'] ) ? absint( $_POST['passages'] ) : 0;
				if ( ! AICXA_Search_Benchmark::start( $size ) ) {
					$notice = 'bench_failed';
					break;
				}
				// Fall through: first batch.
			case 'aicxa_bench_continue':
				$state  = AICXA_Search_Benchmark::generate_batch( 15.0 );
				$count  = (int) $state['done'];
				$notice = 'complete' === $state['status'] ? 'bench_ready' : 'bench_progress';
				break;
			case 'aicxa_bench_run':
				AICXA_Search_Benchmark::run_synthetic();
				$notice = 'search_benchmark';
				break;
			case 'aicxa_bench_remove':
				$notice = AICXA_Search_Benchmark::remove() ? 'bench_removed' : 'bench_remove_failed';
				break;
			case 'aicxa_pii_approval':
				$chunk   = isset( $_POST['chunk'] ) ? absint( $_POST['chunk'] ) : 0;
				$approve = ! empty( $_POST['approve'] );
				AICXA_Pii::set_approval( $chunk, $approve );
				$notice = $approve ? 'pii_approved' : 'pii_revoked';
				if ( ! empty( $_POST['record'] ) ) {
					$back = admin_url( 'admin.php?page=aicxa-knowledge&record=' . absint( $_POST['record'] ) );
				}
				break;
			case 'aicxa_search_reset_fallbacks':
				delete_option( AICXA_Search_Index::OPTION_FALLBACKS );
				$notice = 'search_fallbacks_cleared';
				break;
		}
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					array(
						'aicxa_notice' => $notice,
						'aicxa_count'  => $count,
					)
				),
				$back
			)
		);
		exit;
	}

	/**
	 * A POST button for an action.
	 *
	 * @param string $action Action.
	 * @param string $label  Label.
	 * @param array  $fields Extra hidden fields.
	 * @param string $css_class Button class.
	 * @return void
	 */
	public static function button( $action, $label, array $fields = array(), $css_class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aicxa-inline-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<button type="submit" class="' . esc_attr( $css_class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Bytes as a readable size.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function size( $bytes ) {
		return size_format( max( 0, (int) $bytes ), $bytes >= 1048576 ? 1 : 0 );
	}
}
