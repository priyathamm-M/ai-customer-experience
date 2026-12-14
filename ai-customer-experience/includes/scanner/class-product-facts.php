<?php
/**
 * Builds the "facts" section of a product's knowledge text from structured
 * product data. Used by the indexer (scanner data) and by the knowledge base
 * when an administrator overrides product fields, so both produce the same
 * format.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product facts formatter.
 */
final class AICXA_Product_Facts {

	/**
	 * Product fields an administrator may override.
	 *
	 * @return array<string,string> key => label.
	 */
	public static function overridable_fields() {
		return array(
			'price_text'        => __( 'Price (as shown to visitors)', 'ai-customer-experience' ),
			'stock_status'      => __( 'Stock status', 'ai-customer-experience' ),
			'sku'               => __( 'SKU', 'ai-customer-experience' ),
			'short_description' => __( 'Short description', 'ai-customer-experience' ),
		);
	}

	/**
	 * Stock status labels.
	 *
	 * @return array<string,string>
	 */
	public static function stock_labels() {
		return array(
			'instock'     => __( 'In stock', 'ai-customer-experience' ),
			'outofstock'  => __( 'Out of stock', 'ai-customer-experience' ),
			'onbackorder' => __( 'Available on backorder', 'ai-customer-experience' ),
		);
	}

	/**
	 * Fact lines for a product.
	 *
	 * @param array $p Product data (structured_data['product'], possibly with overrides merged).
	 * @return array Nodes.
	 */
	public static function nodes( array $p ) {
		$stock = self::stock_labels();
		$facts = array();

		if ( ! empty( $p['price_text'] ) ) {
			/* translators: %s: product price. */
			$facts[] = sprintf( __( 'Price: %s', 'ai-customer-experience' ), $p['price_text'] );
		}
		if ( ! empty( $p['stock_status'] ) && isset( $stock[ $p['stock_status'] ] ) ) {
			/* translators: %s: stock status. */
			$facts[] = sprintf( __( 'Availability: %s', 'ai-customer-experience' ), $stock[ $p['stock_status'] ] );
		}
		if ( ! empty( $p['sku'] ) ) {
			/* translators: %s: SKU. */
			$facts[] = sprintf( __( 'SKU: %s', 'ai-customer-experience' ), $p['sku'] );
		}
		if ( ! empty( $p['categories'] ) ) {
			/* translators: %s: comma-separated category names. */
			$facts[] = sprintf( __( 'Categories: %s', 'ai-customer-experience' ), implode( ', ', (array) $p['categories'] ) );
		}
		if ( ! empty( $p['tags'] ) ) {
			/* translators: %s: comma-separated tag names. */
			$facts[] = sprintf( __( 'Tags: %s', 'ai-customer-experience' ), implode( ', ', (array) $p['tags'] ) );
		}
		foreach ( (array) ( isset( $p['attributes'] ) ? $p['attributes'] : array() ) as $label => $values ) {
			$facts[] = $label . ': ' . implode( ', ', (array) $values );
		}

		$nodes = array();
		if ( $facts ) {
			$nodes[] = array(
				'type'  => 'list',
				'items' => $facts,
			);
		}

		$variations = self::visible_variations( $p );
		if ( $variations ) {
			$nodes[] = array(
				'type'  => 'heading',
				'level' => 2,
				'text'  => __( 'Variations', 'ai-customer-experience' ),
			);
			$lines   = array();
			foreach ( $variations as $v ) {
				$parts = array();
				foreach ( (array) $v['attributes'] as $label => $value ) {
					$parts[] = $label . ': ' . $value;
				}
				$line = implode( ', ', $parts );
				if ( ! empty( $v['price_text'] ) ) {
					$line .= ' — ' . $v['price_text'];
				}
				if ( ! empty( $v['stock_status'] ) && isset( $stock[ $v['stock_status'] ] ) ) {
					$line .= ' — ' . $stock[ $v['stock_status'] ];
				}
				if ( ! empty( $v['sku'] ) ) {
					/* translators: %s: SKU. */
					$line .= ' — ' . sprintf( __( 'SKU: %s', 'ai-customer-experience' ), $v['sku'] );
				}
				$lines[] = $line;
			}
			$nodes[] = array(
				'type'  => 'list',
				'items' => $lines,
			);
		}

		return $nodes;
	}

	/**
	 * Variations not excluded by an administrator.
	 *
	 * @param array $p Product data.
	 * @return array[]
	 */
	public static function visible_variations( array $p ) {
		$excluded = isset( $p['excluded_variations'] ) ? array_map( 'intval', (array) $p['excluded_variations'] ) : array();
		$out      = array();
		foreach ( (array) ( isset( $p['variations'] ) ? $p['variations'] : array() ) as $v ) {
			if ( ! in_array( (int) $v['id'], $excluded, true ) ) {
				$out[] = $v;
			}
		}
		return $out;
	}
}
