<?php
/**
 * Converts rendered HTML into a clean, structured document.
 *
 * Output is a list of nodes:
 *   array( 'type' => 'heading',   'level' => 2, 'text' => '…' )
 *   array( 'type' => 'paragraph', 'text' => '…' )
 *   array( 'type' => 'list',      'items' => array( '…', '  nested …' ) )
 *   array( 'type' => 'table',     'rows'  => array( 'cell | cell', … ) )
 *
 * Scripts, styles, forms, navigation, embeds and screen-reader-only text are
 * removed. No network access: DOMDocument is loaded with LIBXML_NONET.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML to document normalizer.
 */
final class AICXA_Html_Normalizer {

	/**
	 * Elements removed entirely, including their text.
	 *
	 * @var string[]
	 */
	const REMOVE = array( 'script', 'style', 'noscript', 'iframe', 'form', 'nav', 'svg', 'template', 'object', 'embed', 'canvas', 'select', 'textarea', 'input', 'button', 'audio', 'video', 'map', 'head', 'link', 'meta' );

	/**
	 * Elements producing one paragraph each.
	 *
	 * @var string[]
	 */
	const PARAGRAPHS = array( 'p', 'pre', 'address', 'figcaption', 'summary', 'dt', 'dd', 'caption', 'li' );

	/**
	 * Containers that break paragraphs but whose children are walked.
	 *
	 * @var string[]
	 */
	const CONTAINERS = array( 'div', 'section', 'article', 'main', 'header', 'footer', 'aside', 'figure', 'details', 'dl', 'blockquote', 'center', 'body', 'html', 'fieldset', 'hgroup', 'hr' );

	/**
	 * Text buffer for inline content.
	 *
	 * @var string
	 */
	private $buffer = '';

	/**
	 * Collected nodes.
	 *
	 * @var array
	 */
	private $nodes = array();

	/**
	 * Normalizes an HTML fragment into document nodes.
	 *
	 * @param string $html HTML fragment.
	 * @return array
	 */
	public static function to_nodes( $html ) {
		$instance = new self();
		return $instance->parse( (string) $html );
	}

	/**
	 * Parses HTML.
	 *
	 * @param string $html HTML fragment.
	 * @return array
	 */
	private function parse( $html ) {
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return '' === trim( $html ) ? array() : self::fallback( $html );
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$wrapped  = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>';
		$loaded   = $doc->loadHTML( $wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return self::fallback( $html );
		}

		$this->strip( $doc );

		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return self::fallback( $html );
		}

		$this->walk( $body );
		$this->flush();

		return self::dedupe( $this->nodes );
	}

	/**
	 * Removes unwanted elements.
	 *
	 * @param DOMDocument $doc Document.
	 * @return void
	 */
	private function strip( DOMDocument $doc ) {
		$xpath   = new DOMXPath( $doc );
		$queries = array();
		foreach ( self::REMOVE as $tag ) {
			$queries[] = '//' . $tag;
		}
		$queries[] = "//*[contains(concat(' ', normalize-space(@class), ' '), ' screen-reader-text ')]";
		$queries[] = "//*[contains(concat(' ', normalize-space(@class), ' '), ' elementor-screen-only ')]";
		$queries[] = '//*[@hidden]';
		$queries[] = "//*[@aria-hidden='true']";

		$remove = array();
		foreach ( $xpath->query( implode( ' | ', $queries ) ) as $node ) {
			$remove[] = $node;
		}
		foreach ( $remove as $node ) {
			if ( $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$node->parentNode->removeChild( $node ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}
	}

	/**
	 * Walks child nodes.
	 *
	 * @param DOMNode $parent_node Parent node.
	 * @return void
	 */
	private function walk( DOMNode $parent_node ) {
		foreach ( $parent_node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$this->buffer .= $child->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				continue;
			}
			if ( XML_ELEMENT_NODE !== $child->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				continue;
			}

			$tag = strtolower( $child->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$this->flush();
				$this->push(
					array(
						'type'  => 'heading',
						'level' => (int) $m[1],
						'text'  => self::clean( $child->textContent ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					)
				); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			} elseif ( 'ul' === $tag || 'ol' === $tag ) {
				$this->flush();
				$items = $this->list_items( $child, 0 );
				if ( $items ) {
					$this->nodes[] = array(
						'type'  => 'list',
						'items' => $items,
					);
				}
			} elseif ( 'table' === $tag ) {
				$this->flush();
				$rows = $this->table_rows( $child );
				if ( $rows ) {
					$this->nodes[] = array(
						'type' => 'table',
						'rows' => $rows,
					);
				}
			} elseif ( in_array( $tag, self::PARAGRAPHS, true ) ) {
				$this->flush();
				// Paragraph-like elements may still contain block children (e.g. a <p> wrapping a <div> after bad HTML).
				$this->walk( $child );
				$this->flush();
			} elseif ( in_array( $tag, self::CONTAINERS, true ) ) {
				$this->flush();
				$this->walk( $child );
				$this->flush();
			} elseif ( 'br' === $tag ) {
				$this->buffer .= ' ';
			} elseif ( 'img' === $tag ) {
				continue;
			} else {
				// Inline element (span, a, strong, …): text joins the current paragraph.
				$this->walk( $child );
			}
		}
	}

	/**
	 * List items, with nested lists indented.
	 *
	 * @param DOMNode $list_node ul/ol element.
	 * @param int     $depth Nesting depth.
	 * @return string[]
	 */
	private function list_items( DOMNode $list_node, $depth ) {
		$items = array();
		foreach ( $list_node->childNodes as $li ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( XML_ELEMENT_NODE !== $li->nodeType || 'li' !== strtolower( $li->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				continue;
			}
			$own    = '';
			$nested = array();
			foreach ( $li->childNodes as $c ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$name = strtolower( $c->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( 'ul' === $name || 'ol' === $name ) {
					$nested = array_merge( $nested, $this->list_items( $c, $depth + 1 ) );
				} else {
					$own .= ' ' . $c->textContent; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			}
			$own = self::clean( $own );
			if ( '' !== $own ) {
				$items[] = str_repeat( '  ', $depth ) . $own;
			}
			$items = array_merge( $items, $nested );
		}
		return $items;
	}

	/**
	 * Table rows as "cell | cell" strings.
	 *
	 * @param DOMNode $table Table element.
	 * @return string[]
	 */
	private function table_rows( DOMNode $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$name = strtolower( $cell->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( 'td' === $name || 'th' === $name ) {
					$cells[] = self::clean( $cell->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			}
			$cells = array_filter( $cells, 'strlen' );
			if ( $cells ) {
				$rows[] = implode( ' | ', $cells );
			}
		}
		return $rows;
	}

	/**
	 * Emits buffered inline text as a paragraph.
	 *
	 * @return void
	 */
	private function flush() {
		$text         = self::clean( $this->buffer );
		$this->buffer = '';
		if ( '' !== $text ) {
			$this->push(
				array(
					'type' => 'paragraph',
					'text' => $text,
				)
			);
		}
	}

	/**
	 * Adds a text node if it has content.
	 *
	 * @param array $node Node.
	 * @return void
	 */
	private function push( array $node ) {
		if ( '' !== $node['text'] ) {
			$this->nodes[] = $node;
		}
	}

	/**
	 * Normalizes whitespace and non-breaking spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), array( ' ', '' ), (string) $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Removes consecutive duplicate nodes (e.g. responsive duplicates).
	 *
	 * @param array $nodes Nodes.
	 * @return array
	 */
	private static function dedupe( array $nodes ) {
		$out  = array();
		$prev = null;
		foreach ( $nodes as $node ) {
			$key = wp_json_encode( $node );
			if ( $key !== $prev ) {
				$out[] = $node;
			}
			$prev = $key;
		}
		return $out;
	}

	/**
	 * Fallback when DOM parsing is unavailable: plain text paragraphs.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	private static function fallback( $html ) {
		$text  = wp_strip_all_tags( preg_replace( '#<(br|/p|/div|/h[1-6]|/li)[^>]*>#i', "\n", $html ) );
		$nodes = array();
		foreach ( preg_split( '/\n+/', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) as $line ) {
			$line = self::clean( $line );
			if ( '' !== $line ) {
				$nodes[] = array(
					'type' => 'paragraph',
					'text' => $line,
				);
			}
		}
		return $nodes;
	}

	/**
	 * Renders a node as plain text (markdown-like).
	 *
	 * @param array $node Node.
	 * @return string
	 */
	public static function node_text( array $node ) {
		switch ( $node['type'] ) {
			case 'heading':
				return str_repeat( '#', max( 1, min( 6, (int) $node['level'] ) ) ) . ' ' . $node['text'];
			case 'list':
				return implode(
					"\n",
					array_map(
						function ( $item ) {
							$indent = strlen( $item ) - strlen( ltrim( $item ) );
							return str_repeat( ' ', $indent ) . '- ' . ltrim( $item );
						},
						$node['items']
					)
				);
			case 'table':
				return implode( "\n", $node['rows'] );
			default:
				return $node['text'];
		}
	}

	/**
	 * Parses plain text in the format produced by to_text() back into nodes.
	 * Used for manually edited text: "#"-prefixed lines are headings, "- "
	 * lines are list items, other blocks are paragraphs.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function from_text( $text ) {
		$nodes = array();
		$para  = array();
		$list  = array();
		$flush = function () use ( &$nodes, &$para, &$list ) {
			if ( $para ) {
				$nodes[] = array(
					'type' => 'paragraph',
					'text' => self::clean( implode( ' ', $para ) ),
				);
				$para    = array();
			}
			if ( $list ) {
				$nodes[] = array(
					'type'  => 'list',
					'items' => $list,
				);
				$list    = array();
			}
		};
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				$flush();
				continue;
			}
			if ( preg_match( '/^(#{1,6})\s+(.+)$/', trim( $line ), $m ) ) {
				$flush();
				$nodes[] = array(
					'type'  => 'heading',
					'level' => strlen( $m[1] ),
					'text'  => self::clean( $m[2] ),
				);
				continue;
			}
			if ( preg_match( '/^(\s*)[-*•]\s+(.+)$/u', $line, $m ) ) {
				if ( $para ) {
					$flush();
				}
				$list[] = str_repeat( '  ', (int) floor( strlen( $m[1] ) / 2 ) ) . self::clean( $m[2] );
				continue;
			}
			if ( $list ) {
				$flush();
			}
			$para[] = trim( $line );
		}
		$flush();
		return array_values(
			array_filter(
				$nodes,
				function ( $n ) {
					return 'list' === $n['type'] ? ! empty( $n['items'] ) : '' !== $n['text'];
				}
			)
		);
	}

	/**
	 * Renders all nodes as plain text separated by blank lines.
	 *
	 * @param array $nodes Nodes.
	 * @return string
	 */
	public static function to_text( array $nodes ) {
		return implode( "\n\n", array_map( array( __CLASS__, 'node_text' ), $nodes ) );
	}
}
