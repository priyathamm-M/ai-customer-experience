<?php
/**
 * Decides whether a post may be indexed.
 *
 * Never indexed: drafts, pending, scheduled, private, password-protected and
 * trashed content; non-public post types; WooCommerce cart/checkout/account
 * pages; hidden products; IDs excluded in settings; and (optionally) content
 * marked noindex by Yoast SEO, Rank Math or SEOPress.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indexing eligibility rules.
 */
final class AICXA_Eligibility {

	/**
	 * Checks a post.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return true|string True when indexable, otherwise a reason code.
	 */
	public static function check( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post ) {
			return 'not_found';
		}
		if ( 'publish' !== $post->post_status ) {
			return 'not_published';
		}
		if ( '' !== (string) $post->post_password ) {
			return 'password_protected';
		}
		if ( ! in_array( $post->post_type, self::enabled_post_types(), true ) ) {
			return 'post_type_not_selected';
		}
		if ( in_array( (int) $post->ID, array_map( 'intval', (array) AICXA_Settings::get( 'excluded_ids', array() ) ), true ) ) {
			return 'excluded_in_settings';
		}
		if ( in_array( (int) $post->ID, self::woocommerce_system_pages(), true ) ) {
			return 'store_system_page';
		}
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product && 'hidden' === $product->get_catalog_visibility() ) {
				return 'hidden_product';
			}
		}
		if ( AICXA_Settings::get( 'respect_noindex' ) && self::is_noindex( $post->ID ) ) {
			return 'noindex';
		}

		/**
		 * Filters whether a post is indexable.
		 *
		 * @param true|string $result True or a reason code.
		 * @param WP_Post     $post   Post.
		 */
		return apply_filters( 'aicxa_is_indexable', true, $post );
	}

	/**
	 * Human-readable reason.
	 *
	 * @param string $code Reason code.
	 * @return string
	 */
	public static function reason_label( $code ) {
		$labels = array(
			'not_found'              => __( 'Content no longer exists.', 'ai-customer-experience' ),
			'not_published'          => __( 'Content is not published.', 'ai-customer-experience' ),
			'password_protected'     => __( 'Content is password-protected.', 'ai-customer-experience' ),
			'post_type_not_selected' => __( 'This content type is not selected for indexing.', 'ai-customer-experience' ),
			'excluded_in_settings'   => __( 'Excluded in scanner settings.', 'ai-customer-experience' ),
			'store_system_page'      => __( 'WooCommerce cart, checkout or account page.', 'ai-customer-experience' ),
			'hidden_product'         => __( 'Product is hidden from the catalog.', 'ai-customer-experience' ),
			'noindex'                => __( 'Marked "noindex" by an SEO plugin.', 'ai-customer-experience' ),
		);
		return isset( $labels[ $code ] ) ? $labels[ $code ] : (string) $code;
	}

	/**
	 * Post types selected in settings that are still registered and public.
	 *
	 * @return string[]
	 */
	public static function enabled_post_types() {
		$selected = (array) AICXA_Settings::get( 'post_types', array() );
		$public   = array_keys( AICXA_Settings::indexable_post_types() );
		return array_values( array_intersect( $selected, $public ) );
	}

	/**
	 * WooCommerce cart, checkout and my-account page IDs.
	 *
	 * @return int[]
	 */
	public static function woocommerce_system_pages() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return array();
		}
		return array_values(
			array_filter(
				array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) ),
				function ( $id ) {
					return $id > 0;
				}
			)
		);
	}

	/**
	 * Whether an SEO plugin marks the post noindex.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		// Yoast SEO: '1' = noindex, '2' = index, '' = use post type default.
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		// Rank Math: array of robots directives.
		$rank_math = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}
		// SEOPress: 'yes' = noindex.
		if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}
		return false;
	}
}
