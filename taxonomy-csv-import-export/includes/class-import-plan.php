<?php
/**
 * Stands in for the term tables while an import file is checked, so the check
 * finds the same terms as the import without writing anything.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Saved terms of one taxonomy plus the terms the checked file would create. Planned terms have negative IDs. */
final class ImportPlan {

	private string $taxonomy;

	/** @var array<int, array{slug: string, parent: int}> */
	private array $terms = array();

	/** @var array<string, int> Planned term ID by slug. */
	private array $by_slug = array();

	/** @var array<string, int[]> Planned term IDs by lower-case name. */
	private array $by_name = array();

	public function __construct( string $taxonomy ) {
		$this->taxonomy = $taxonomy;
	}

	/** Same answer as get_term_by( 'slug' ); 0 when nothing has this slug. */
	public function id_by_slug( string $slug ): int {
		if ( '' === $slug ) {
			return 0;
		}
		if ( isset( $this->by_slug[ $slug ] ) ) {
			return $this->by_slug[ $slug ];
		}
		$term = get_term_by( 'slug', $slug, $this->taxonomy );
		return $term instanceof \WP_Term ? (int) $term->term_id : 0;
	}

	/**
	 * Same answer as term_exists(): a slug or name match, optionally under one parent.
	 *
	 * @param int|null $parent_id Parent term ID, 0 for top level, or null for the whole taxonomy.
	 */
	public function id_by_name( string $name, ?int $parent_id = null ): int {
		// Only planned terms can sit under a planned parent.
		if ( null === $parent_id || $parent_id >= 0 ) {
			$found = null === $parent_id ? term_exists( $name, $this->taxonomy ) : term_exists( $name, $this->taxonomy, $parent_id );
			if ( $found ) {
				return (int) ( is_array( $found ) ? $found['term_id'] : $found );
			}
		}
		$ids  = $this->by_name[ self::name_key( $name ) ] ?? array();
		$slug = sanitize_title( $name );
		if ( isset( $this->by_slug[ $slug ] ) ) {
			$ids[] = $this->by_slug[ $slug ];
		}
		foreach ( $ids as $id ) {
			if ( null === $parent_id || $parent_id === $this->terms[ $id ]['parent'] ) {
				return $id;
			}
		}
		return 0;
	}

	/** Remember a term the import would create. */
	public function add( string $name, string $slug, int $parent_id ): int {
		$id   = -1 - count( $this->terms );
		$slug = '' !== $slug ? $slug : sanitize_title( $name );
		if ( $this->id_by_slug( $slug ) ) {
			// WordPress adds the parent slug when another branch already uses this one.
			$slug .= '-' . $this->slug_of( $parent_id );
		}
		$this->terms[ $id ]                       = array(
			'slug'   => $slug,
			'parent' => $parent_id,
		);
		$this->by_slug[ $slug ]                   = $id;
		$this->by_name[ self::name_key( $name ) ][] = $id;
		return $id;
	}

	private function slug_of( int $term_id ): string {
		if ( $term_id < 0 ) {
			return $this->terms[ $term_id ]['slug'];
		}
		$term = $term_id ? get_term( $term_id, $this->taxonomy ) : null;
		return $term instanceof \WP_Term ? $term->slug : '';
	}

	private static function name_key( string $name ): string {
		return mb_strtolower( $name );
	}
}
