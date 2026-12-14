<?php
/**
 * Elementor and Elementor Pro extractor.
 *
 * Reads the saved Elementor JSON (_elementor_data) directly, so it does not
 * depend on Elementor's front-end rendering and works in background jobs.
 * Supports classic widgets (Elementor 3.x), Elementor Pro widgets, nested
 * elements, Elementor 4 atomic elements (typed "$$type" values), global
 * widgets and Pro "Template" widgets. Unknown third-party widgets fall back
 * to a conservative scan of text-like settings.
 *
 * Limitations: dynamic tags (e.g. ACF fields shown via Pro dynamic content)
 * are stored as tokens, not text, and are skipped. Loop/posts widgets render
 * other posts and are skipped (those posts are indexed on their own).
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor JSON extractor.
 */
class AICXA_Extractor_Elementor implements AICXA_Extractor_Interface {

	const MAX_TEMPLATE_DEPTH = 3;

	/**
	 * Collected HTML fragments.
	 *
	 * @var string[]
	 */
	private $html = array();

	/**
	 * Collected FAQ pairs.
	 *
	 * @var array[]
	 */
	private $faq = array();

	/**
	 * Widget types seen, for diagnostics.
	 *
	 * @var array<string,int>
	 */
	private $widgets = array();

	/**
	 * Template IDs being walked (loop protection).
	 *
	 * @var int[]
	 */
	private $template_stack = array();

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'elementor';
	}

	/**
	 * Whether the post was built with Elementor.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function supports( WP_Post $post ) {
		return 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true )
			&& '' !== (string) get_post_meta( $post->ID, '_elementor_data', true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post Post.
	 * @throws RuntimeException When the Elementor data cannot be read and there is no fallback content.
	 */
	public function extract( WP_Post $post ) {
		$this->html           = array();
		$this->faq            = array();
		$this->widgets        = array();
		$this->template_stack = array( (int) $post->ID );

		$elements = self::read_data( $post->ID );

		if ( null === $elements ) {
			// Corrupt or unreadable JSON: Elementor keeps a plain-text copy in post_content.
			$fallback                        = new AICXA_Extractor_Blocks();
			$result                          = $fallback->extract( $post );
			$result['structured']['editor']  = 'elementor';
			$result['structured']['warning'] = 'Elementor data could not be parsed; used the plain-text copy in post content.';
			return $result;
		}

		$this->walk( $elements );

		return array(
			'html'       => implode( "\n", $this->html ),
			'structured' => array(
				'editor'  => 'elementor',
				'faq'     => array_values( array_filter( $this->faq ) ),
				'widgets' => $this->widgets,
			),
		);
	}

	/**
	 * Reads and decodes Elementor data for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null Elements, or null when unreadable.
	 */
	public static function read_data( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = json_decode( wp_unslash( $raw ), true );
		}
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Walks a list of elements.
	 *
	 * @param array $elements Elements.
	 * @return void
	 */
	private function walk( array $elements ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			$children = isset( $element['elements'] ) && is_array( $element['elements'] ) ? $element['elements'] : array();
			$el_type  = isset( $element['elType'] ) ? (string) $element['elType'] : '';
			$type     = isset( $element['widgetType'] ) && '' !== $element['widgetType'] ? (string) $element['widgetType'] : $el_type;

			if ( 'widget' === $el_type || 0 === strpos( $type, 'e-' ) ) {
				$this->widgets[ $type ] = isset( $this->widgets[ $type ] ) ? $this->widgets[ $type ] + 1 : 1;
				if ( $this->widget( $type, $settings, $children, $element ) ) {
					continue; // Widget handled its own children.
				}
			}

			if ( $children ) {
				$this->walk( $children );
			}
		}
	}

	/**
	 * Extracts one widget. Returns true when it consumed its child elements.
	 *
	 * @param string $type     Widget type.
	 * @param array  $s        Settings.
	 * @param array  $children Child elements.
	 * @param array  $element  Full element.
	 * @return bool
	 */
	private function widget( $type, array $s, array $children, array $element ) {
		/**
		 * Lets extensions extract custom widgets. Return an HTML string to use it,
		 * or null to continue with the built-in handling.
		 *
		 * @param string|null $html     HTML.
		 * @param string      $type     Widget type.
		 * @param array       $settings Widget settings.
		 */
		$custom = apply_filters( 'aicxa_elementor_widget_html', null, $type, $s );
		if ( is_string( $custom ) ) {
			$this->html[] = $custom;
			return false;
		}

		switch ( $type ) {
			case 'heading':
				$this->heading( self::text( $s, 'title' ), self::text( $s, 'header_size' ) );
				return false;

			case 'e-heading':
				$this->heading( self::text( $s, 'title' ), self::text( $s, 'tag' ) );
				return false;

			case 'text-editor':
				$this->raw( self::text( $s, 'editor' ) );
				return false;

			case 'e-paragraph':
				$this->p( self::text( $s, 'paragraph' ) );
				return false;

			case 'button':
			case 'e-button':
				$this->p( self::text( $s, 'text' ) );
				return false;

			case 'icon-list':
				$this->items( $s, 'icon_list', 'text' );
				return false;

			case 'accordion':
			case 'toggle':
				$this->faq_repeater( $s, 'tabs', 'tab_title', 'tab_content' );
				return false;

			case 'tabs':
				foreach ( self::rows( $s, 'tabs' ) as $row ) {
					$this->heading( self::text( $row, 'tab_title' ), 'h3' );
					$this->raw( self::text( $row, 'tab_content' ) );
				}
				return false;

			case 'nested-accordion':
			case 'nested-tabs':
				$this->nested_items( $s, $children, 'nested-accordion' === $type );
				return true;

			case 'icon-box':
			case 'image-box':
				$this->heading( self::text( $s, 'title_text' ), self::text( $s, 'title_size' ) ? self::text( $s, 'title_size' ) : 'h3' );
				$this->raw( self::text( $s, 'description_text' ) );
				return false;

			case 'testimonial':
				$this->raw( self::text( $s, 'testimonial_content' ) );
				$this->p( trim( self::text( $s, 'testimonial_name' ) . ' ' . self::text( $s, 'testimonial_job' ) ) );
				return false;

			case 'alert':
				$this->heading( self::text( $s, 'alert_title' ), 'h4' );
				$this->raw( self::text( $s, 'alert_description' ) );
				return false;

			case 'counter':
				$value = self::text( $s, 'prefix' ) . self::text( $s, 'ending_number' ) . self::text( $s, 'suffix' );
				$this->p( trim( self::text( $s, 'title' ) . ': ' . $value, ': ' ) );
				return false;

			case 'progress':
				$this->p( self::text( $s, 'title' ) );
				return false;

			case 'blockquote':
				$this->raw( self::text( $s, 'blockquote_content' ) );
				$this->p( self::text( $s, 'author_name' ) );
				return false;

			case 'call-to-action':
				$this->heading( self::text( $s, 'title' ), 'h3' );
				$this->raw( self::text( $s, 'description' ) );
				$this->p( self::text( $s, 'button' ) );
				return false;

			case 'price-table':
				$this->heading( self::text( $s, 'heading' ), 'h3' );
				$this->p( self::text( $s, 'sub_heading' ) );
				$symbol = self::currency_symbol( $s );
				$price  = trim( $symbol . self::text( $s, 'price' ) . ' ' . self::text( $s, 'period' ) );
				if ( 'yes' === self::text( $s, 'sale' ) && '' !== self::text( $s, 'original_price' ) ) {
					$price .= ' (was ' . $symbol . self::text( $s, 'original_price' ) . ')';
				}
				$this->p( $price );
				$this->items( $s, 'features_list', 'item_text' );
				$this->p( self::text( $s, 'button_text' ) );
				$this->p( self::text( $s, 'footer_additional_info' ) );
				return false;

			case 'price-list':
				$lines = array();
				foreach ( self::rows( $s, 'price_list' ) as $row ) {
					$line    = trim( self::text( $row, 'title' ) . ' — ' . self::text( $row, 'price' ), ' —' );
					$desc    = self::text( $row, 'item_description' );
					$lines[] = $desc ? $line . ': ' . $desc : $line;
				}
				$this->list_html( $lines );
				return false;

			case 'flip-box':
				$this->heading( self::text( $s, 'title_text_a' ), 'h3' );
				$this->raw( self::text( $s, 'description_text_a' ) );
				$this->heading( self::text( $s, 'title_text_b' ), 'h3' );
				$this->raw( self::text( $s, 'description_text_b' ) );
				$this->p( self::text( $s, 'button_text' ) );
				return false;

			case 'animated-headline':
				$middle = 'rotate' === self::text( $s, 'headline_style' )
					? implode( ' / ', array_filter( array_map( 'trim', explode( "\n", self::text( $s, 'rotating_text' ) ) ) ) )
					: self::text( $s, 'highlighted_text' );
				$this->heading( trim( self::text( $s, 'before_text' ) . ' ' . $middle . ' ' . self::text( $s, 'after_text' ) ), self::text( $s, 'tag' ) );
				return false;

			case 'testimonial-carousel':
			case 'reviews':
				foreach ( self::rows( $s, 'slides' ) as $row ) {
					$this->raw( self::text( $row, 'content' ) );
					$this->p( trim( self::text( $row, 'name' ) . ' ' . self::text( $row, 'title' ) ) );
				}
				return false;

			case 'shortcode':
				$code = self::text( $s, 'shortcode' );
				if ( '' !== $code ) {
					$this->raw( do_shortcode( $code ) );
				}
				return false;

			case 'html':
				$this->raw( self::text( $s, 'html' ) );
				return false;

			case 'global':
				$this->template( isset( $element['templateID'] ) ? (int) $element['templateID'] : 0, true );
				return false;

			case 'template':
				$this->template( (int) self::text( $s, 'template_id' ), false );
				return false;
		}

		if ( in_array( $type, self::skipped_widgets(), true ) ) {
			return false;
		}

		$this->generic( $s );
		return false;
	}

	/**
	 * Elementor Pro price table stores a currency key; map it to the symbol shown on the page.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function currency_symbol( array $s ) {
		$key = self::text( $s, 'currency_symbol' );
		if ( 'custom' === $key ) {
			return self::text( $s, 'currency_symbol_custom' );
		}
		$map = array(
			'dollar'       => '$',
			'euro'         => '€',
			'baht'         => '฿',
			'franc'        => '₣',
			'guilder'      => 'ƒ',
			'krona'        => 'kr',
			'lira'         => '₤',
			'peseta'       => '₧',
			'peso'         => '₱',
			'pound'        => '£',
			'real'         => 'R$',
			'ruble'        => '₽',
			'rupee'        => '₨',
			'indian_rupee' => '₹',
			'shekel'       => '₪',
			'won'          => '₩',
			'yen'          => '¥',
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : '';
	}

	/**
	 * Widgets that carry no indexable text of their own.
	 *
	 * @return string[]
	 */
	public static function skipped_widgets() {
		return apply_filters(
			'aicxa_elementor_skipped_widgets',
			array(
				'image',
				'e-image',
				'e-svg',
				'e-divider',
				'e-youtube',
				'e-self-hosted-video',
				'e-form',
				'video',
				'spacer',
				'divider',
				'google_maps',
				'icon',
				'image-gallery',
				'image-carousel',
				'menu-anchor',
				'sidebar',
				'social-icons',
				'rating',
				'star-rating',
				'audio',
				'read-more',
				'form',
				'login',
				'search-form',
				'search',
				'nav-menu',
				'mega-menu',
				'posts',
				'portfolio',
				'loop-grid',
				'loop-carousel',
				'archive-posts',
				'post-navigation',
				'post-comments',
				'share-buttons',
				'sitemap',
				'table-of-contents',
				'lottie',
				'hotspot',
				'code-highlight',
				'media-carousel',
				'slides',
				'countdown',
				'facebook-button',
				'facebook-comments',
				'facebook-embed',
				'facebook-page',
				'paypal-button',
				'stripe-button',
				'theme-site-logo',
				'theme-site-title',
				'theme-page-title',
				'theme-post-title',
				'theme-post-content',
				'theme-post-excerpt',
				'theme-post-featured-image',
				'theme-archive-title',
				'author-box',
				'post-info',
				'breadcrumbs',
				'woocommerce-products',
				'wc-elements',
				'wc-categories',
				'wc-add-to-cart',
				'woocommerce-menu-cart',
				'progress-tracker',
				'link-in-bio',
			)
		);
	}

	/**
	 * Nested accordion / tabs: item titles plus the content of the matching child container.
	 *
	 * @param array $s        Settings.
	 * @param array $children Child containers, one per item.
	 * @param bool  $as_faq   Whether items are question/answer pairs.
	 * @return void
	 */
	private function nested_items( array $s, array $children, $as_faq ) {
		foreach ( self::rows( $s, 'items' ) as $i => $row ) {
			$title = self::text( $row, 'item_title' );
			$this->heading( $title, 'h3' );

			if ( ! isset( $children[ $i ] ) || ! is_array( $children[ $i ] ) ) {
				continue;
			}
			$before = count( $this->html );
			$this->walk( array( $children[ $i ] ) );
			if ( $as_faq ) {
				$answer_html = implode( "\n", array_slice( $this->html, $before ) );
				$this->faq[] = AICXA_Extractor_Blocks::pair( $title, $answer_html );
			}
		}
		// Children beyond the item list (should not happen) are still walked.
		$extra = array_slice( $children, count( self::rows( $s, 'items' ) ) );
		if ( $extra ) {
			$this->walk( $extra );
		}
	}

	/**
	 * Accordion/toggle repeater as headings + content and FAQ pairs.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Repeater key.
	 * @param string $q_key Title field.
	 * @param string $a_key Content field.
	 * @return void
	 */
	private function faq_repeater( array $s, $key, $q_key, $a_key ) {
		foreach ( self::rows( $s, $key ) as $row ) {
			$q = self::text( $row, $q_key );
			$a = self::text( $row, $a_key );
			$this->heading( $q, 'h3' );
			$this->raw( $a );
			$this->faq[] = AICXA_Extractor_Blocks::pair( $q, $a );
		}
	}

	/**
	 * Walks a referenced Elementor template (global widget or Template widget).
	 *
	 * @param int  $template_id Template post ID.
	 * @param bool $is_global   Global widget (stores a single widget).
	 * @return void
	 */
	private function template( $template_id, $is_global ) {
		if ( $template_id <= 0 || in_array( $template_id, $this->template_stack, true ) || count( $this->template_stack ) > self::MAX_TEMPLATE_DEPTH ) {
			return;
		}
		$template = get_post( $template_id );
		if ( ! $template || 'publish' !== $template->post_status ) {
			return;
		}
		$data = self::read_data( $template_id );
		if ( ! $data ) {
			return;
		}
		$this->template_stack[] = $template_id;
		$this->walk( $data );
		array_pop( $this->template_stack );
		unset( $is_global );
	}

	/**
	 * Conservative extraction for unknown widgets: text-like setting keys only.
	 *
	 * @param array $settings Settings.
	 * @param int   $depth    Recursion depth.
	 * @return void
	 */
	private function generic( array $settings, $depth = 0 ) {
		if ( $depth > 3 ) {
			return;
		}
		foreach ( $settings as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key || '_' === $key[0] ) {
				continue; // __dynamic__, __globals__, _css_classes, _id …
			}
			if ( is_array( $value ) && ! isset( $value['$$type'] ) ) {
				$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
				if ( $is_list ) {
					foreach ( $value as $row ) {
						if ( is_array( $row ) ) {
							$this->generic( $row, $depth + 1 );
						}
					}
				}
				continue;
			}
			if ( ! preg_match( '/(title|text|heading|content|description|editor|caption|label|question|answer|paragraph)/i', $key )
				|| preg_match( '/(link|url|css|class|color|colour|size|_id$|^id$|icon|align|font|typography|animation|style|position|width|height|margin|padding|border|background|tag$|selector|motion|hover|transition|duration|delay|shadow|gap|radius|opacity|view|layout|ratio|_type$|source|separator)/i', $key ) ) {
				continue;
			}
			$text = self::unwrap( $value );
			if ( ! is_string( $text ) ) {
				continue;
			}
			$plain = trim( wp_strip_all_tags( $text ) );
			if ( strlen( $plain ) < 2 || ! preg_match( '/\p{L}/u', $plain ) || preg_match( '#^(https?:|/|\#|\{|\[)#', $plain ) ) {
				continue;
			}
			$this->raw( $text );
		}
	}

	/* --------------------------------------------------------------------
	 * Output helpers.
	 * ------------------------------------------------------------------ */

	/**
	 * Adds a heading.
	 *
	 * @param string $text Heading text.
	 * @param string $tag  h1–h6 (defaults to h2).
	 * @return void
	 */
	private function heading( $text, $tag = 'h2' ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' === $text ) {
			return;
		}
		$tag          = preg_match( '/^h[1-6]$/', (string) $tag ) ? $tag : 'h2';
		$this->html[] = '<' . $tag . '>' . esc_html( $text ) . '</' . $tag . '>';
	}

	/**
	 * Adds a plain-text paragraph.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function p( $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' !== $text ) {
			$this->html[] = '<p>' . esc_html( $text ) . '</p>';
		}
	}

	/**
	 * Adds an HTML fragment (scripts and styles are removed by the normalizer).
	 *
	 * @param string $html HTML.
	 * @return void
	 */
	private function raw( $html ) {
		$html = trim( (string) $html );
		if ( '' !== $html ) {
			$this->html[] = '<div>' . $html . '</div>';
		}
	}

	/**
	 * Adds a list from a repeater field.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Repeater key.
	 * @param string $field Text field in each row.
	 * @return void
	 */
	private function items( array $s, $key, $field ) {
		$lines = array();
		foreach ( self::rows( $s, $key ) as $row ) {
			$lines[] = wp_strip_all_tags( self::text( $row, $field ) );
		}
		$this->list_html( $lines );
	}

	/**
	 * Adds a list.
	 *
	 * @param string[] $lines Lines.
	 * @return void
	 */
	private function list_html( array $lines ) {
		$lines = array_filter( array_map( 'trim', $lines ), 'strlen' );
		if ( $lines ) {
			$this->html[] = '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		}
	}

	/* --------------------------------------------------------------------
	 * Settings readers.
	 * ------------------------------------------------------------------ */

	/**
	 * A setting as text, unwrapping Elementor 4 typed values.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Key.
	 * @return string
	 */
	public static function text( array $settings, $key ) {
		if ( ! array_key_exists( $key, $settings ) ) {
			return '';
		}
		// A dynamic tag replaces this value on the page; the stored static text is never shown.
		if ( isset( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) && ! empty( $settings['__dynamic__'][ $key ] ) ) {
			return '';
		}
		$value = self::unwrap( $settings[ $key ] );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Unwraps Elementor 4 typed props: {"$$type": "...", "value": ...}, including
	 * html-v3 values shaped {"content": {...}, "children": [...]}.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Recursion guard.
	 * @return mixed
	 */
	public static function unwrap( $value, $depth = 0 ) {
		if ( $depth > 6 || ! is_array( $value ) ) {
			return $value;
		}
		if ( array_key_exists( '$$type', $value ) && array_key_exists( 'value', $value ) ) {
			return self::unwrap( $value['value'], $depth + 1 );
		}
		if ( array_key_exists( 'content', $value ) && ( array_key_exists( 'children', $value ) || 1 === count( $value ) ) ) {
			return self::unwrap( $value['content'], $depth + 1 );
		}
		return $value;
	}

	/**
	 * Repeater rows.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      Repeater key.
	 * @return array[]
	 */
	public static function rows( array $settings, $key ) {
		$rows = isset( $settings[ $key ] ) ? self::unwrap( $settings[ $key ] ) : array();
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_values(
			array_filter(
				array_map(
					function ( $row ) {
						$row = self::unwrap( $row );
						return is_array( $row ) ? $row : null;
					},
					$rows
				)
			)
		);
	}
}
