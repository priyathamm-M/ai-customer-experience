<?php
/**
 * Content extractor contract.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An extractor turns one WordPress post into HTML plus structured data.
 *
 * The first extractor whose supports() returns true is used. Register more
 * with the 'aicxa_extractors' filter.
 */
interface AICXA_Extractor_Interface {

	/**
	 * Short identifier stored with the record, e.g. 'blocks', 'elementor'.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Whether this extractor handles the post.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function supports( WP_Post $post );

	/**
	 * Extracts content.
	 *
	 * @param WP_Post $post Post.
	 * @return array {
	 *     @type string $html       HTML to normalize.
	 *     @type array  $structured Structured data (faq, product, …).
	 * }
	 */
	public function extract( WP_Post $post );
}
