<?php
/**
 * WooCommerce product extractor.
 *
 * Reads product data through the WooCommerce product API: name, type, URL,
 * images, descriptions, SKU, current/regular/sale price (optional), stock,
 * categories, tags, visible attributes and enabled variations. Orders,
 * customers, disabled variations and attributes hidden from the product page
 * are never read.
 *
 * The facts section of the knowledge text is generated from this data by
 * AICXA_Product_Facts (in the indexer), so administrator overrides use the
 * same format.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce product extractor.
 */
class AICXA_Extractor_Woocommerce implements AICXA_Extractor_Interface {

	/**
	 * Version of the product data structure. 2 = Milestone 3 (images, variations, current price).
	 */
	const DATA_VERSION = 2;

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post Post.
	 */
	public function supports( WP_Post $post ) {
		return 'product' === $post->post_type && function_exists( 'wc_get_product' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param WP_Post $post Post.
	 * @throws RuntimeException When WooCommerce cannot load the product.
	 */
	public function extract( WP_Post $post ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			throw new RuntimeException( 'WooCommerce could not load this product.' );
		}

		$with_prices = (bool) AICXA_Settings::get( 'index_prices' );
		$short       = (string) $product->get_short_description();
		$description = (string) $product->get_description();

		$short_html = '' !== trim( $short ) ? AICXA_Extractor_Blocks::render( $short, $post ) : '';
		$desc_html  = '' !== trim( $description ) ? AICXA_Extractor_Blocks::render( $description, $post ) : '';

		$data = array(
			'data_version'        => self::DATA_VERSION,
			'name'                => $product->get_name(),
			'type'                => $product->get_type(),
			'permalink'           => (string) get_permalink( $post ),
			'sku'                 => (string) $product->get_sku(),
			'prices_indexed'      => $with_prices,
			'price'               => '',
			'regular_price'       => '',
			'sale_price'          => '',
			'on_sale'             => false,
			'currency'            => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'price_text'          => '',
			'stock_status'        => (string) $product->get_stock_status(),
			'stock_quantity'      => $product->managing_stock() ? $product->get_stock_quantity() : null,
			'categories'          => self::term_names( $post->ID, 'product_cat' ),
			'tags'                => self::term_names( $post->ID, 'product_tag' ),
			'attributes'          => self::attributes( $product ),
			'images'              => self::images( $product ),
			'short_description'   => AICXA_Html_Normalizer::to_text( AICXA_Html_Normalizer::to_nodes( $short_html ) ),
			'description'         => AICXA_Html_Normalizer::to_text( AICXA_Html_Normalizer::to_nodes( $desc_html ) ),
			'variations'          => array(),
			'disabled_variations' => 0,
		);

		if ( $with_prices && '' !== (string) $product->get_price() ) {
			$data['price']         = (string) $product->get_price();
			$data['regular_price'] = (string) $product->get_regular_price();
			$data['sale_price']    = (string) $product->get_sale_price();
			$data['on_sale']       = (bool) $product->is_on_sale();
			$data['price_text']    = self::price_text( $product );
		}

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation || 'publish' !== get_post_status( $child_id ) ) {
					++$data['disabled_variations']; // Disabled variations are not public.
					continue;
				}
				$data['variations'][] = self::variation( $variation, $product, $with_prices );
			}
		}

		$body = array();
		if ( '' !== $short_html ) {
			$body[] = '<h2>' . esc_html__( 'Summary', 'ai-customer-experience' ) . '</h2>';
			$body[] = $short_html;
		}
		$faq = array();
		if ( '' !== $desc_html ) {
			$body[] = '<h2>' . esc_html__( 'Description', 'ai-customer-experience' ) . '</h2>';
			$body[] = $desc_html;
			if ( has_blocks( $description ) ) {
				$faq = AICXA_Extractor_Blocks::faq_from_blocks( parse_blocks( $description ) );
			}
		}

		return array(
			'html'       => implode( "\n", $body ),
			'structured' => array(
				'editor'  => 'woocommerce',
				'product' => $data,
				'faq'     => $faq,
			),
		);
	}

	/**
	 * One variation's public data.
	 *
	 * @param WC_Product_Variation $variation   Variation.
	 * @param WC_Product           $parent_product Parent product.
	 * @param bool                 $with_prices Whether prices are indexed.
	 * @return array
	 */
	private static function variation( $variation, $parent_product, $with_prices ) {
		$attributes = array();
		foreach ( $variation->get_variation_attributes() as $key => $value ) {
			$taxonomy = str_replace( 'attribute_', '', $key );
			$label    = wc_attribute_label( $taxonomy, $parent_product );
			if ( '' === (string) $value ) {
				$value = __( 'Any', 'ai-customer-experience' );
			} elseif ( taxonomy_exists( $taxonomy ) ) {
				$term  = get_term_by( 'slug', $value, $taxonomy );
				$value = $term ? $term->name : $value;
			}
			$attributes[ html_entity_decode( $label ) ] = (string) $value;
		}

		$image_id = $variation->get_image_id();
		$row      = array(
			'id'             => $variation->get_id(),
			'sku'            => (string) $variation->get_sku(),
			'attributes'     => $attributes,
			'price'          => '',
			'regular_price'  => '',
			'sale_price'     => '',
			'price_text'     => '',
			'stock_status'   => (string) $variation->get_stock_status(),
			'stock_quantity' => $variation->managing_stock() ? $variation->get_stock_quantity() : null,
			'image_url'      => $image_id ? (string) wp_get_attachment_url( $image_id ) : '',
		);
		if ( $with_prices && '' !== (string) $variation->get_price() ) {
			$row['price']         = (string) $variation->get_price();
			$row['regular_price'] = (string) $variation->get_regular_price();
			$row['sale_price']    = (string) $variation->get_sale_price();
			$row['price_text']    = self::price_text( $variation );
		}
		return $row;
	}

	/**
	 * Readable price, built from product data rather than get_price_html(),
	 * whose markup contains screen-reader phrases ("Original price was: …").
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function price_text( $product ) {
		$fmt = function ( $amount ) {
			return AICXA_Html_Normalizer::clean( html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		};

		if ( $product->is_type( 'variable' ) ) {
			$min = $product->get_variation_price( 'min', true );
			$max = $product->get_variation_price( 'max', true );
			if ( '' === (string) $min ) {
				return '';
			}
			return (string) $min === (string) $max ? $fmt( $min ) : $fmt( $min ) . ' – ' . $fmt( $max );
		}

		if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
			/* translators: 1: sale price, 2: regular price. */
			return sprintf( __( '%1$s (regular price %2$s)', 'ai-customer-experience' ), $fmt( $product->get_sale_price() ), $fmt( $product->get_regular_price() ) );
		}

		return $fmt( $product->get_price() );
	}

	/**
	 * Featured image and gallery image URLs.
	 *
	 * @param WC_Product $product Product.
	 * @return array[] Each: id, url, alt, role.
	 */
	private static function images( $product ) {
		$out = array();
		$ids = array();
		if ( $product->get_image_id() ) {
			$ids[ (int) $product->get_image_id() ] = 'featured';
		}
		foreach ( $product->get_gallery_image_ids() as $id ) {
			if ( ! isset( $ids[ (int) $id ] ) ) {
				$ids[ (int) $id ] = 'gallery';
			}
		}
		foreach ( $ids as $id => $role ) {
			$url = wp_get_attachment_url( $id );
			if ( $url ) {
				$out[] = array(
					'id'   => $id,
					'url'  => (string) $url,
					'alt'  => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'role' => $role,
				);
			}
		}
		return $out;
	}

	/**
	 * Term names for a taxonomy.
	 *
	 * @param int    $post_id  Product ID.
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	private static function term_names( $post_id, $taxonomy ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		return array_values( array_map( 'html_entity_decode', wp_list_pluck( $terms, 'name' ) ) );
	}

	/**
	 * Attributes marked "visible on the product page".
	 *
	 * @param WC_Product $product Product.
	 * @return array<string,string[]>
	 */
	private static function attributes( $product ) {
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_object( $attribute ) || ! $attribute->get_visible() ) {
				continue;
			}
			$label = wc_attribute_label( $attribute->get_name(), $product );
			if ( $attribute->is_taxonomy() ) {
				$values = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );
			} else {
				$values = $attribute->get_options();
			}
			$values = array_values( array_filter( array_map( 'strval', (array) $values ), 'strlen' ) );
			if ( $values ) {
				$out[ html_entity_decode( $label ) ] = $values;
			}
		}
		return $out;
	}
}
