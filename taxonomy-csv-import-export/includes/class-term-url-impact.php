<?php
/**
 * Read-only preview of how renaming or moving a term changes archive URLs.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out the old and new archive URL of a term, and of its children when the
 * taxonomy puts parent slugs in the URL, without saving anything.
 */
final class TermUrlImpact {

	/** Child terms listed as examples. */
	public const SAMPLE_LIMIT = 5;

	/**
	 * Preview a slug and/or parent change.
	 *
	 * @param \WP_Term $term       Term as it is saved now.
	 * @param string   $new_slug   Proposed slug; an empty string keeps the current slug.
	 * @param int|null $new_parent Proposed parent term ID (0 for top level); null keeps the current parent.
	 * @return array<string, mixed>
	 */
	public static function analyze( \WP_Term $term, string $new_slug = '', ?int $new_parent = null ): array {
		$taxonomy   = $term->taxonomy;
		$new_slug   = '' !== $new_slug ? $new_slug : $term->slug;
		$new_parent = null === $new_parent ? (int) $term->parent : $new_parent;
		$old_chain  = self::chain( $term );
		$new_chain  = self::proposed_chain( $term, $new_slug, $new_parent );

		$old_url = self::url( $term );
		$new_url = self::swap( $old_url, $old_chain, $new_chain );

		$conflict = null;
		if ( $new_slug !== $term->slug ) {
			$other = get_term_by( 'slug', $new_slug, $taxonomy );
			if ( $other instanceof \WP_Term && (int) $other->term_id !== (int) $term->term_id ) {
				$conflict = array(
					'id'   => (int) $other->term_id,
					'name' => $other->name,
				);
			}
		}

		$descendants = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$found       = get_term_children( $term->term_id, $taxonomy );
			$descendants = is_wp_error( $found ) ? array() : array_map( 'intval', $found );
		}
		$sample = array();
		if ( $descendants && self::hierarchical_urls( $taxonomy ) && $old_chain !== $new_chain ) {
			foreach ( array_slice( $descendants, 0, self::SAMPLE_LIMIT ) as $child_id ) {
				$child = get_term( $child_id, $taxonomy );
				if ( ! $child instanceof \WP_Term ) {
					continue;
				}
				$child_old_chain = self::chain( $child );
				$child_new_chain = array_merge( $new_chain, array_slice( $child_old_chain, count( $old_chain ) ) );
				$child_old       = self::url( $child );
				$sample[]        = array(
					'name' => $child->name,
					'old'  => $child_old,
					'new'  => self::swap( $child_old, $child_old_chain, $child_new_chain ),
				);
			}
		}
		$descendants_changed = (bool) array_filter(
			$sample,
			static function ( array $row ): bool {
				return $row['old'] !== $row['new'];
			}
		);

		$changed      = $old_url !== $new_url;
		$slug_changed = $new_slug !== $term->slug;
		$embeds       = ( $changed || $descendants_changed ) && self::permalink_embeds_term( $taxonomy );
		// A redirect only helps when the term's own slug changes: the old URL is then a 404. When just the parent
		// path changes, WordPress still finds the term by its own slug, so the old URL keeps working.
		$redirect     = $slug_changed && $changed && '' !== TermRedirects::term_path( (int) $term->term_id, $taxonomy );

		return array(
			'term_id'              => (int) $term->term_id,
			'taxonomy'             => $taxonomy,
			'name'                 => $term->name,
			'old_slug'             => $term->slug,
			'new_slug'             => $new_slug,
			'old_parent'           => (int) $term->parent,
			'new_parent'           => $new_parent,
			'old_url'              => $old_url,
			'new_url'              => $new_url,
			'changed'              => $changed,
			'urls_change'          => $changed || $descendants_changed,
			'conflict'             => $conflict,
			'descendants'          => count( $descendants ),
			'descendants_changed'  => $descendants_changed,
			'descendant_sample'    => $sample,
			'slug_changed'         => $slug_changed,
			'redirect'             => $redirect,
			'content_urls'         => $embeds,
			'relationships'        => $embeds ? self::relationship_count( $term ) : 0,
		);
	}

	/**
	 * Plain-text summary for a confirmation dialog.
	 *
	 * @param array<int, array<string, mixed>> $impacts Results of analyze() that change URLs.
	 */
	public static function confirm_message( array $impacts ): string {
		$terms    = count( $impacts );
		$children = 0;
		$items    = 0;
		$redirect = false;
		$renamed  = false;
		$lines    = array();
		foreach ( $impacts as $impact ) {
			$children += $impact['descendants_changed'] ? (int) $impact['descendants'] : 0;
			$items    += (int) $impact['relationships'];
			$redirect  = $redirect || $impact['redirect'];
			$renamed   = $renamed || $impact['slug_changed'];
			if ( $impact['changed'] && count( $lines ) < self::SAMPLE_LIMIT ) {
				$lines[] = self::path( $impact['old_url'] ) . ' → ' . self::path( $impact['new_url'] );
			}
		}

		$parts = array(
			sprintf(
				/* translators: %d: number of terms. */
				_n( '%d term will get a new archive URL.', '%d terms will get new archive URLs.', max( 1, $terms ), 'taxonomy-csv-import-export' ),
				$terms
			),
		);
		if ( $children > 0 ) {
			/* translators: %d: number of child terms. */
			$parts[] = sprintf( _n( '%d child term also gets a new URL.', '%d child terms also get new URLs.', $children, 'taxonomy-csv-import-export' ), $children );
		}
		if ( $redirect ) {
			$parts[] = __( 'A 301 redirect from the old URL of each renamed term is saved automatically (see Term Redirects).', 'taxonomy-csv-import-export' );
		} elseif ( $renamed ) {
			$parts[] = __( 'No redirect is saved for this change, so links to the old URL may stop working.', 'taxonomy-csv-import-export' );
		} else {
			$parts[] = __( 'Old URLs usually keep working, because WordPress finds a term by its own slug. WordPress itself links to the new URL.', 'taxonomy-csv-import-export' );
		}
		if ( $items > 0 ) {
			/* translators: %d: number of items. */
			$parts[] = sprintf( __( 'Your permalink structure includes this taxonomy, so URLs of up to %d items may change too.', 'taxonomy-csv-import-export' ), $items );
		}
		$message = implode( ' ', $parts );
		if ( $lines ) {
			$message .= "\n\n" . implode( "\n", $lines );
		}

		return $message . "\n\n" . __( 'Continue?', 'taxonomy-csv-import-export' );
	}

	/** Path part of a URL, for compact display. */
	private static function path( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		return '' !== $path ? $path . ( '' !== $query ? '?' . $query : '' ) : $url;
	}

	/** Archive URL as WordPress builds it, or an empty string. */
	private static function url( \WP_Term $term ): string {
		$url = get_term_link( $term );

		return is_string( $url ) ? $url : '';
	}

	/** Whether the taxonomy's rewrite rules put parent slugs in term URLs. */
	private static function hierarchical_urls( string $taxonomy ): bool {
		$object = get_taxonomy( $taxonomy );

		return $object && ! empty( $object->rewrite['hierarchical'] );
	}

	/**
	 * Slugs that make up a term's URL segment, outermost first.
	 *
	 * @return string[]
	 */
	private static function chain( \WP_Term $term ): array {
		$slugs = array();
		if ( self::hierarchical_urls( $term->taxonomy ) ) {
			foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
				$ancestor = get_term( (int) $ancestor_id, $term->taxonomy );
				if ( $ancestor instanceof \WP_Term ) {
					$slugs[] = $ancestor->slug;
				}
			}
		}
		$slugs[] = $term->slug;

		return $slugs;
	}

	/**
	 * The chain the term would have after the change.
	 *
	 * @return string[]
	 */
	private static function proposed_chain( \WP_Term $term, string $new_slug, int $new_parent ): array {
		if ( ! self::hierarchical_urls( $term->taxonomy ) ) {
			return array( $new_slug );
		}
		if ( $new_parent === (int) $term->parent ) {
			$chain                    = self::chain( $term );
			$chain[ count( $chain ) - 1 ] = $new_slug;

			return $chain;
		}
		$parent = $new_parent > 0 ? get_term( $new_parent, $term->taxonomy ) : null;

		return array_merge( $parent instanceof \WP_Term ? self::chain( $parent ) : array(), array( $new_slug ) );
	}

	/**
	 * Replace the trailing slug chain in a URL. Plain permalinks (?cat=3) do not
	 * contain the chain, so those URLs are returned unchanged.
	 *
	 * @param string[] $from Chain in the current URL.
	 * @param string[] $to   Chain in the new URL.
	 */
	private static function swap( string $url, array $from, array $to ): string {
		if ( '' === $url || $from === $to ) {
			return $url;
		}
		$needle   = implode( '/', $from );
		$position = strrpos( $url, $needle );

		return false === $position ? $url : substr_replace( $url, implode( '/', $to ), $position, strlen( $needle ) );
	}

	/** Whether the site's permalink structure includes this taxonomy in post URLs. */
	private static function permalink_embeds_term( string $taxonomy ): bool {
		if ( false !== strpos( (string) get_option( 'permalink_structure' ), '%' . $taxonomy . '%' ) ) {
			return true;
		}
		if ( 'product_cat' === $taxonomy ) {
			$woo = get_option( 'woocommerce_permalinks' );

			return is_array( $woo ) && false !== strpos( (string) ( $woo['product_base'] ?? '' ), '%product_cat%' );
		}

		return false;
	}

	/** Items assigned to the term, every status. */
	private static function relationship_count( \WP_Term $term ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count that must reflect the current state.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", (int) $term->term_taxonomy_id ) );
	}
}
