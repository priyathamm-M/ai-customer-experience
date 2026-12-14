<?php
/**
 * Renders the chat's small text format as safe HTML for the admin transcript.
 * The widget has its own JavaScript renderer with the same rules.
 *
 *   "## Title"   section heading
 *   "### Title"  sub-heading
 *   "- item"     list item
 *   blank line   paragraph break
 *   other lines  text (line breaks kept)
 *
 * All text is escaped; no HTML from a message is ever output.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rich text renderer.
 */
final class AICXA_Rich_Text {

	/**
	 * Parses text into blocks.
	 *
	 * @param string $text Text.
	 * @return array<int,array{type:string,text?:string,items?:string[],lines?:string[]}>
	 */
	public static function blocks( $text ) {
		$blocks = array();
		$para   = array();
		$list   = array();
		$flush  = function () use ( &$blocks, &$para, &$list ) {
			if ( $para ) {
				$blocks[] = array(
					'type'  => 'p',
					'lines' => $para,
				);
				$para     = array();
			}
			if ( $list ) {
				$blocks[] = array(
					'type'  => 'ul',
					'items' => $list,
				);
				$list     = array();
			}
		};
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$trim = trim( $line );
			if ( '' === $trim ) {
				$flush();
				continue;
			}
			if ( preg_match( '/^(#{2,3})\s+(.+)$/u', $trim, $m ) ) {
				$flush();
				$blocks[] = array(
					'type' => 2 === strlen( $m[1] ) ? 'h2' : 'h3',
					'text' => $m[2],
				);
				continue;
			}
			if ( preg_match( '/^[-•]\s+(.+)$/u', $trim, $m ) ) {
				if ( $para ) {
					$items = $list;
					$list  = array();
					$flush();
					$list = $items;
				}
				$list[] = $m[1];
				continue;
			}
			if ( $list ) {
				$flush();
			}
			$para[] = $trim;
		}
		$flush();
		return $blocks;
	}

	/**
	 * Safe HTML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function to_html( $text ) {
		$html = '';
		foreach ( self::blocks( $text ) as $block ) {
			switch ( $block['type'] ) {
				case 'h2':
					$html .= '<p class="aicxa-rt-h2"><strong>' . esc_html( $block['text'] ) . '</strong></p>';
					break;
				case 'h3':
					$html .= '<p class="aicxa-rt-h3"><em>' . esc_html( $block['text'] ) . '</em></p>';
					break;
				case 'ul':
					$html .= '<ul class="aicxa-rt-ul">';
					foreach ( $block['items'] as $item ) {
						$html .= '<li>' . esc_html( $item ) . '</li>';
					}
					$html .= '</ul>';
					break;
				default:
					$html .= '<p>' . implode( '<br>', array_map( 'esc_html', $block['lines'] ) ) . '</p>';
			}
		}
		return $html;
	}
}
