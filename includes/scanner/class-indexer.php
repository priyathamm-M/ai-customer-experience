<?php
/**
 * Indexes one knowledge record: eligibility → extract → normalize → chunk → save.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single-record indexer.
 */
final class AICXA_Indexer {

	/**
	 * Registered extractors, most specific first.
	 *
	 * @return AICXA_Extractor_Interface[]
	 */
	public static function extractors() {
		$extractors = array(
			new AICXA_Extractor_Woocommerce(),
			new AICXA_Extractor_Elementor(),
			new AICXA_Extractor_Blocks(),
		);

		/**
		 * Filters the extractor chain. The first extractor whose supports()
		 * returns true handles the post; keep AICXA_Extractor_Blocks last as the
		 * catch-all.
		 *
		 * @param AICXA_Extractor_Interface[] $extractors Extractors.
		 */
		return apply_filters( 'aicxa_extractors', $extractors );
	}

	/**
	 * Picks the extractor for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return AICXA_Extractor_Interface
	 */
	public static function extractor_for( WP_Post $post ) {
		foreach ( self::extractors() as $extractor ) {
			if ( $extractor instanceof AICXA_Extractor_Interface && $extractor->supports( $post ) ) {
				return $extractor;
			}
		}
		return new AICXA_Extractor_Blocks();
	}

	/**
	 * Extracts a post without saving. Used by the indexer and by tests.
	 *
	 * @param WP_Post $post Post.
	 * @return array{nodes:array,text:string,structured:array,extractor:string,role:string}
	 */
	public static function extract( WP_Post $post ) {
		$extractor = self::extractor_for( $post );
		$result    = $extractor->extract( $post );
		$nodes     = AICXA_Html_Normalizer::to_nodes( isset( $result['html'] ) ? $result['html'] : '' );

		/**
		 * Filters the normalized document before it is stored.
		 *
		 * @param array   $nodes Document nodes.
		 * @param WP_Post $post  Source post.
		 */
		$nodes      = apply_filters( 'aicxa_extracted_document', $nodes, $post );
		$structured = isset( $result['structured'] ) && is_array( $result['structured'] ) ? $result['structured'] : array();

		// Products: facts section generated from structured data (same builder the
		// knowledge base uses for overrides) followed by the description body.
		if ( isset( $structured['product'] ) && is_array( $structured['product'] ) ) {
			$structured['body_text'] = AICXA_Html_Normalizer::to_text( $nodes );
			$nodes                   = array_merge( AICXA_Product_Facts::nodes( $structured['product'] ), $nodes );
		}

		$structured['headings'] = array_values(
			array_map(
				function ( $node ) {
					return array(
						'level' => $node['level'],
						'text'  => $node['text'],
					);
				},
				array_filter(
					$nodes,
					function ( $node ) {
						return 'heading' === $node['type'];
					}
				)
			)
		);

		return array(
			'nodes'      => $nodes,
			'text'       => AICXA_Html_Normalizer::to_text( $nodes ),
			'structured' => $structured,
			'extractor'  => $extractor->get_id(),
			'role'       => self::role( $post, $structured ),
		);
	}

	/**
	 * Content role used to organize the knowledge base.
	 *
	 * @param WP_Post $post       Post.
	 * @param array   $structured Structured data.
	 * @return string faq|product|service|page|post|other
	 */
	public static function role( WP_Post $post, array $structured ) {
		$haystack = strtolower( $post->post_type . ' ' . $post->post_name . ' ' . $post->post_title );
		if ( 'product' === $post->post_type ) {
			$role = 'product';
		} elseif ( ( ! empty( $structured['faq'] ) && count( $structured['faq'] ) >= 2 ) || preg_match( '/\b(faq|faqs)\b|frequently[- ]asked/', $haystack ) ) {
			$role = 'faq';
		} elseif ( preg_match( '/\bservices?\b/', str_replace( array( '-', '_' ), ' ', $haystack ) ) ) {
			$role = 'service';
		} elseif ( 'page' === $post->post_type || 'post' === $post->post_type ) {
			$role = $post->post_type;
		} else {
			$role = 'other';
		}

		/**
		 * Filters the content role.
		 *
		 * @param string  $role       Role.
		 * @param WP_Post $post       Post.
		 * @param array   $structured Structured data.
		 */
		return (string) apply_filters( 'aicxa_content_role', $role, $post, $structured );
	}

	/**
	 * Indexes a claimed record.
	 *
	 * @param int $id Record ID.
	 * @return string indexed|unchanged|removed|failed|missing
	 */
	public static function index( $id ) {
		$row = AICXA_Knowledge_Base::get( $id );
		if ( ! $row ) {
			return 'missing';
		}

		$post = get_post( (int) $row->post_id );
		$ok   = $post ? AICXA_Eligibility::check( $post ) : 'not_found';
		if ( true !== $ok ) {
			return 'kept' === AICXA_Knowledge_Base::source_unavailable( (int) $row->post_id, $ok ) ? 'unavailable' : 'removed';
		}

		try {
			$result = self::extract( $post );
		} catch ( Throwable $e ) {
			AICXA_Knowledge_Base::mark_failed( (int) $row->id, self::error_message( $e ) );
			return 'failed';
		}

		$structured_json = wp_json_encode( $result['structured'] );
		$title           = AICXA_Knowledge_Base::post_title( $post );
		$hash            = hash( 'sha256', $title . "\n" . $result['text'] . "\n" . $structured_json );
		$url             = get_permalink( $post );
		$words           = '' === $result['text'] ? 0 : count( preg_split( '/\s+/u', trim( preg_replace( '/^#+\s/m', '', $result['text'] ) ) ) );
		$warning         = '';
		if ( 0 === $words ) {
			$warning = __( 'No readable text was found. The page may be built from images, embeds or dynamic content.', 'ai-customer-experience' );
		} elseif ( ! empty( $result['structured']['warning'] ) ) {
			$warning = (string) $result['structured']['warning'];
		}

		$data = array(
			'title'             => $title,
			'source_url'        => $url ? $url : '',
			'post_type'         => $post->post_type,
			'content_role'      => $result['role'],
			'extracted_content' => $result['text'],
			'structured_data'   => $structured_json,
			'content_hash'      => $hash,
			'word_count'        => $words,
			'extractor'         => $result['extractor'],
			'source_modified'   => $post->post_modified_gmt,
			'warning'           => $warning,
		);

		$unchanged = ( $hash === $row->content_hash ) && ! empty( $row->extracted_content );
		AICXA_Knowledge_Base::save_indexed( (int) $row->id, $data, $unchanged ? null : $result['nodes'] );

		return $unchanged ? 'unchanged' : 'indexed';
	}

	/**
	 * Admin-friendly error message.
	 *
	 * @param Throwable $e Error.
	 * @return string
	 */
	private static function error_message( Throwable $e ) {
		$file = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $e->getFile() ) );
		return sprintf( '%s (%s:%d)', $e->getMessage(), $file, $e->getLine() );
	}
}
