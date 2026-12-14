<?php
/**
 * Gutenberg (block editor) and Classic Editor extractor.
 *
 * Renders post content the way the front end would — dynamic blocks,
 * synced patterns and shortcodes included — without loading the theme.
 * Also reads FAQ blocks (Yoast, Rank Math, core Details) into structured data.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks / classic content extractor. Used for every post type unless a more
 * specific extractor (Elementor, WooCommerce) claims the post.
 */
class AICXA_Extractor_Blocks implements AICXA_Extractor_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'blocks';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post Post.
	 */
	public function supports( WP_Post $post ) {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post Post.
	 */
	public function extract( WP_Post $post ) {
		$content   = (string) $post->post_content;
		$is_blocks = has_blocks( $content );

		return array(
			'html'       => self::render( $content, $post ),
			'structured' => array(
				'editor' => $is_blocks ? 'gutenberg' : 'classic',
				'faq'    => $is_blocks ? self::faq_from_blocks( parse_blocks( $content ) ) : array(),
			),
		);
	}

	/**
	 * Renders content to HTML with the post set up as the global post.
	 *
	 * In "blocks" mode only core content filters run (blocks, autop,
	 * shortcodes). In "the_content" mode the full filter runs, which includes
	 * output other plugins append (related posts, share buttons, …).
	 *
	 * @param string  $content Raw content.
	 * @param WP_Post $source  Post providing context to blocks and shortcodes.
	 * @return string
	 */
	public static function render( $content, WP_Post $source ) {
		if ( '' === trim( $content ) ) {
			return '';
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- temporarily set and restored below.
		global $post;
		$previous_post = $post;
		// setup_postdata() also sets these globals; they are put back exactly as they were.
		$keys    = array( 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		$globals = array();
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $GLOBALS ) ) {
				$globals[ $key ] = $GLOBALS[ $key ];
			}
		}
		$post = $source;
		setup_postdata( $post );
		// phpcs:enable

		ob_start();
		try {
			if ( 'the_content' === AICXA_Settings::get( 'render_mode' ) ) {
				$html = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			} elseif ( has_blocks( $content ) ) {
				$html = do_shortcode( shortcode_unautop( do_blocks( $content ) ) );
			} else {
				$html = do_shortcode( shortcode_unautop( wpautop( $content ) ) );
			}
		} finally {
			// Shortcodes that echo instead of returning still produce content.
			$echoed = (string) ob_get_clean();
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
			$post = $previous_post;
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $globals ) ) {
					$GLOBALS[ $key ] = $globals[ $key ]; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- restores core globals.
				} else {
					unset( $GLOBALS[ $key ] );
				}
			}
			// phpcs:enable
		}

		return $html . $echoed;
	}

	/**
	 * Collects question/answer pairs from FAQ blocks, recursively.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array[] Each: q, a.
	 */
	public static function faq_from_blocks( array $blocks ) {
		$faq = array();

		foreach ( $blocks as $block ) {
			$name  = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			if ( 'yoast/faq-block' === $name && ! empty( $attrs['questions'] ) && is_array( $attrs['questions'] ) ) {
				foreach ( $attrs['questions'] as $item ) {
					$faq[] = self::pair(
						isset( $item['jsonQuestion'] ) ? $item['jsonQuestion'] : ( isset( $item['question'] ) ? $item['question'] : '' ),
						isset( $item['jsonAnswer'] ) ? $item['jsonAnswer'] : ( isset( $item['answer'] ) ? $item['answer'] : '' )
					);
				}
			} elseif ( 'rank-math/faq-block' === $name && ! empty( $attrs['questions'] ) && is_array( $attrs['questions'] ) ) {
				foreach ( $attrs['questions'] as $item ) {
					if ( isset( $item['visible'] ) && false === $item['visible'] ) {
						continue;
					}
					$faq[] = self::pair(
						isset( $item['title'] ) ? $item['title'] : '',
						isset( $item['content'] ) ? $item['content'] : ''
					);
				}
			} elseif ( 'core/details' === $name ) {
				$html = render_block( $block );
				if ( preg_match( '#<summary[^>]*>(.*?)</summary>(.*)</details>#is', $html, $m ) ) {
					$faq[] = self::pair( $m[1], $m[2] );
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && 'core/details' !== $name ) {
				$faq = array_merge( $faq, self::faq_from_blocks( $block['innerBlocks'] ) );
			}
		}

		return array_values( array_filter( $faq ) );
	}

	/**
	 * Builds a clean question/answer pair, or null if either side is empty.
	 *
	 * @param string $question Question (may contain HTML).
	 * @param string $answer   Answer (may contain HTML).
	 * @return array|null
	 */
	public static function pair( $question, $answer ) {
		$q = AICXA_Html_Normalizer::clean( wp_strip_all_tags( html_entity_decode( (string) $question, ENT_QUOTES, 'UTF-8' ) ) );
		$a = AICXA_Html_Normalizer::to_text( AICXA_Html_Normalizer::to_nodes( (string) $answer ) );
		return ( '' !== $q && '' !== $a ) ? array(
			'q' => $q,
			'a' => $a,
		) : null;
	}
}
