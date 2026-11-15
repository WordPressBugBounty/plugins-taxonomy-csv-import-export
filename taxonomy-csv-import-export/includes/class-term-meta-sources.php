<?php
/**
 * Works out which plugin a saved term field belongs to, and whether Term Meta Transfer can carry it.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only reads. A source is a best guess from the key's shape and, for ACF, from
 * the hidden "_key" reference ACF stores next to every field value.
 */
final class TermMetaSources {

	/** Key prefixes and exact keys, mapped to a source label. */
	private const PREFIXES = array(
		'rank_math_'     => 'Rank Math',
		'_rank_math_'    => 'Rank Math',
		'_yoast_wpseo_'  => 'Yoast SEO',
		'wpseo_'         => 'Yoast SEO',
		'_seopress_'     => 'SEOPress',
		'_aioseo_'       => 'All in One SEO',
		'taxocsie_'      => 'WP Taxonomy Manager',
		'_taxocsie_'     => 'WP Taxonomy Manager',
		'order_pa_'      => 'WooCommerce',
		'product_count_' => 'WooCommerce',
		'_pll_'          => 'Polylang',
		'_wpml_'         => 'WPML',
	);

	private const WOOCOMMERCE_KEYS = array( 'thumbnail_id', 'display_type', 'order', 'brand_thumbnail_id', 'pa_color_value' );

	/**
	 * Source label for one field.
	 *
	 * @param string $key       Meta key.
	 * @param bool   $has_acf   Whether a hidden "_<key>" reference starting with "field_" exists for it.
	 */
	public static function source( string $key, bool $has_acf = false ): string {
		if ( $has_acf ) {
			return 'ACF';
		}
		foreach ( self::PREFIXES as $prefix => $label ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return $label;
			}
		}
		if ( in_array( $key, self::WOOCOMMERCE_KEYS, true ) ) {
			return 'WooCommerce';
		}
		return 'Other or unknown';
	}

	/**
	 * Shape of a stored value: what a transfer would have to carry.
	 *
	 * @param string $value Raw stored value.
	 * @return string One of empty, serialized, json, url, number, text.
	 */
	public static function shape( string $value ): string {
		if ( '' === $value ) {
			return 'empty';
		}
		if ( is_serialized( $value ) ) {
			return 'serialized';
		}
		$first = $value[0];
		if ( ( '{' === $first || '[' === $first ) && null !== json_decode( $value ) ) {
			return 'json';
		}
		if ( preg_match( '#^https?://#i', $value ) ) {
			return 'url';
		}
		if ( is_numeric( $value ) ) {
			return 'number';
		}
		return 'text';
	}

	/** Shapes Term Meta Transfer cannot carry (see the Term Meta Transfer notes). */
	public static function is_complex( string $shape ): bool {
		return 'serialized' === $shape || 'json' === $shape;
	}

	/**
	 * Source counts for the fields saved on one term, for example array( 'ACF' => 3 ).
	 *
	 * @return array<string, int>
	 */
	public static function summarize_term( int $term_id ): array {
		$meta   = get_term_meta( $term_id );
		$counts = array();
		foreach ( array_keys( is_array( $meta ) ? $meta : array() ) as $key ) {
			$key = (string) $key;
			// ACF's own reference rows are not separate fields.
			if ( '_' === substr( $key, 0, 1 ) && isset( $meta[ substr( $key, 1 ) ] ) && is_string( $meta[ $key ][0] ?? null ) && 0 === strpos( $meta[ $key ][0], 'field_' ) ) {
				continue;
			}
			$ref              = $meta[ '_' . $key ][0] ?? '';
			$label            = self::source( $key, is_string( $ref ) && 0 === strpos( $ref, 'field_' ) );
			$counts[ $label ] = ( $counts[ $label ] ?? 0 ) + 1;
		}
		arsort( $counts );
		return $counts;
	}
}
