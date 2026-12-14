<?php
/**
 * Detects content changes and keeps the knowledge base in sync.
 *
 * Changes are collected during the request and applied once at shutdown, so
 * an editor save that triggers many hooks queues the post only once:
 * - published / updated and eligible → queued (or marked "Needs reindex"
 *   when automatic reindexing is off);
 * - unpublished, trashed, deleted, made private, password-protected,
 *   hidden or excluded → record removed.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content change detector.
 */
final class AICXA_Change_Detector {

	/**
	 * Post IDs changed in this request.
	 *
	 * @var array<int,bool>
	 */
	private static $changed = array();

	/**
	 * Whether the shutdown handler is registered.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_post' ), 20, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 1 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_post' ), 20, 1 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 20, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 20, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta' ), 20, 3 );

		// WooCommerce: product saves through its data stores, stock changes, variations.
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_post' ), 20, 1 );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_post' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'on_variation' ), 20, 1 );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'on_variation' ), 20, 1 );

		// Elementor: document saved in the editor.
		add_action( 'elementor/document/after_save', array( __CLASS__, 'on_elementor_save' ), 20, 1 );
	}

	/**
	 * Records a changed post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::$changed[ $post_id ] = true;
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
		}
	}

	/**
	 * Meta changes that affect indexing.
	 *
	 * @param int|int[] $meta_id  Meta ID(s).
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 * @return void
	 */
	public static function on_meta( $meta_id, $post_id, $meta_key ) {
		$watched = array(
			'_elementor_data',
			'_elementor_edit_mode',
			'_price',
			'_regular_price',
			'_sale_price',
			'_stock_status',
			'_sku',
			'_visibility',
			'_yoast_wpseo_meta-robots-noindex',
			'rank_math_robots',
			'_seopress_robots_index',
			'_product_attributes',
		);
		if ( in_array( $meta_key, $watched, true ) ) {
			self::on_post( $post_id );
		}
	}

	/**
	 * A product variation changed: reindex its parent product.
	 *
	 * @param int $variation_id Variation ID.
	 * @return void
	 */
	public static function on_variation( $variation_id ) {
		$parent = wp_get_post_parent_id( (int) $variation_id );
		if ( $parent ) {
			self::on_post( $parent );
		}
	}

	/**
	 * Elementor document saved.
	 *
	 * @param object $document Elementor document.
	 * @return void
	 */
	public static function on_elementor_save( $document ) {
		if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
			self::on_post( (int) $document->get_main_id() );
		}
	}

	/**
	 * Post about to be permanently deleted: remove its record now.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_delete( $post_id ) {
		AICXA_Knowledge_Base::delete_for_post( (int) $post_id );
		unset( self::$changed[ (int) $post_id ] );
	}

	/**
	 * Applies collected changes. Runs on shutdown; also callable directly (tests, imports).
	 *
	 * @return array{queued:int,removed:int,marked:int}
	 */
	public static function flush() {
		$ids           = array_keys( self::$changed );
		self::$changed = array();
		self::$hooked  = false;

		$summary = array(
			'queued'  => 0,
			'removed' => 0,
			'marked'  => 0,
		);
		if ( ! $ids ) {
			return $summary;
		}

		$auto_index   = (bool) AICXA_Settings::get( 'auto_index' );
		$auto_reindex = (bool) AICXA_Settings::get( 'auto_reindex' );

		foreach ( $ids as $post_id ) {
			clean_post_cache( $post_id );
			$post = get_post( $post_id );
			if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'product_variation' ), true ) ) {
				continue;
			}

			$eligible = AICXA_Eligibility::check( $post );
			$existing = AICXA_Knowledge_Base::find_by_post( $post_id );

			if ( true !== $eligible ) {
				if ( $existing && 'none' !== AICXA_Knowledge_Base::source_unavailable( $post_id, $eligible ) ) {
					++$summary['removed'];
				}
				continue;
			}

			if ( $existing ) {
				if ( (int) $existing->is_excluded ) {
					continue;
				}
				if ( $auto_reindex ) {
					AICXA_Knowledge_Base::upsert( $post, true, 'auto' );
					++$summary['queued'];
				} else {
					AICXA_Knowledge_Base::mark_stale( $post );
					++$summary['marked'];
				}
			} elseif ( $auto_index ) {
				AICXA_Knowledge_Base::upsert( $post, true, 'auto' );
				++$summary['queued'];
			}
		}

		if ( $summary['queued'] > 0 ) {
			// Short delay so several quick saves are indexed once.
			AICXA_Content_Scanner::schedule( 15 );
		}

		/**
		 * Fires after content changes were applied to the knowledge base.
		 *
		 * @param array $summary queued, removed, marked counts.
		 * @param int[] $ids     Post IDs.
		 */
		do_action( 'aicxa_content_changes_applied', $summary, $ids );

		return $summary;
	}
}
