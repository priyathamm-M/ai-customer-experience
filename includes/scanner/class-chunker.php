<?php
/**
 * Splits a document into retrieval-sized chunks along heading boundaries.
 *
 * Plain text processing only — no embeddings or external services. Each chunk
 * records its heading path (e.g. "Pricing › Enterprise") so a future retrieval
 * step (Phase 2) can show where an answer came from.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Document chunker.
 */
final class AICXA_Chunker {

	const TARGET = 1200;
	const MAX    = 2000;

	/**
	 * Splits nodes into chunks.
	 *
	 * @param array $nodes Nodes from AICXA_Html_Normalizer.
	 * @return array[] Each: heading_path, content, char_count, chunk_hash.
	 */
	public static function chunk( array $nodes ) {
		/**
		 * Filters chunk size targets in characters.
		 *
		 * @param array $sizes target and max.
		 */
		$sizes  = apply_filters(
			'aicxa_chunk_sizes',
			array(
				'target' => self::TARGET,
				'max'    => self::MAX,
			)
		);
		$target = max( 200, (int) $sizes['target'] );
		$max    = max( $target, (int) $sizes['max'] );

		$chunks  = array();
		$stack   = array();
		$current = '';
		$path    = '';

		$flush = function () use ( &$chunks, &$current, &$path ) {
			$text = trim( $current );
			if ( '' !== $text ) {
				$chunks[] = array(
					'heading_path' => $path,
					'content'      => $text,
					'char_count'   => function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text ),
					'chunk_hash'   => hash( 'sha256', $path . "\n" . $text ),
				);
			}
			$current = '';
		};

		foreach ( $nodes as $node ) {
			if ( 'heading' === $node['type'] ) {
				$flush();
				while ( $stack && end( $stack )['level'] >= $node['level'] ) {
					array_pop( $stack );
				}
				$stack[] = array(
					'level' => $node['level'],
					'text'  => $node['text'],
				);
				$path    = implode( ' › ', wp_list_pluck( $stack, 'text' ) );
				continue;
			}

			$block = AICXA_Html_Normalizer::node_text( $node );
			foreach ( self::split_long( $block, $max ) as $piece ) {
				if ( '' !== $current && self::len( $current ) + self::len( $piece ) + 2 > $max ) {
					$flush();
				}
				$current .= ( '' === $current ? '' : "\n\n" ) . $piece;
				if ( self::len( $current ) >= $target ) {
					$flush();
				}
			}
		}
		$flush();

		foreach ( $chunks as $i => $chunk ) {
			$chunks[ $i ]['chunk_index'] = $i;
		}

		return $chunks;
	}

	/**
	 * Splits text longer than $max at sentence, then word boundaries.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters.
	 * @return string[]
	 */
	private static function split_long( $text, $max ) {
		if ( self::len( $text ) <= $max ) {
			return array( $text );
		}
		$sentences = preg_split( '/(?<=[.!?])\s+/u', $text );
		$out       = array();
		$buf       = '';
		foreach ( $sentences as $sentence ) {
			if ( self::len( $sentence ) > $max ) {
				foreach ( self::split_words( $sentence, $max ) as $part ) {
					if ( '' !== $buf ) {
						$out[] = $buf;
						$buf   = '';
					}
					$out[] = $part;
				}
				continue;
			}
			if ( '' !== $buf && self::len( $buf ) + self::len( $sentence ) + 1 > $max ) {
				$out[] = $buf;
				$buf   = '';
			}
			$buf .= ( '' === $buf ? '' : ' ' ) . $sentence;
		}
		if ( '' !== $buf ) {
			$out[] = $buf;
		}
		return $out;
	}

	/**
	 * Splits at word boundaries.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters.
	 * @return string[]
	 */
	private static function split_words( $text, $max ) {
		$out = array();
		$buf = '';
		foreach ( preg_split( '/\s+/u', $text ) as $word ) {
			if ( '' !== $buf && self::len( $buf ) + self::len( $word ) + 1 > $max ) {
				$out[] = $buf;
				$buf   = '';
			}
			$buf .= ( '' === $buf ? '' : ' ' ) . $word;
		}
		if ( '' !== $buf ) {
			$out[] = $buf;
		}
		return $out;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function len( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
