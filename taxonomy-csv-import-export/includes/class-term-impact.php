<?php
/**
 * Read-only impact analysis for deleting taxonomy terms.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describes what deleting a term would change, without changing anything.
 */
final class TermImpact {

	/** Content rows shown as examples on the review screen. */
	public const SAMPLE_LIMIT = 10;

	/** Object and child IDs kept per audit entry. */
	public const ID_LIMIT = 100;

	/**
	 * Measure the effect of deleting a term.
	 *
	 * Counts include every post status, so they can be higher than the public
	 * term count that WordPress shows (that count only covers published items).
	 *
	 * @param \WP_Term $term Term to analyze.
	 * @return array<string, mixed>
	 */
	public static function analyze( \WP_Term $term ): array {
		global $wpdb;

		$taxonomy = $term->taxonomy;
		$tt_id    = (int) $term->term_taxonomy_id;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read-only counts over WordPress core relationship tables; results change with every edit, so they must not be cached.
		$relationships = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $tt_id ) );

		$post_types = array();
		$post_total = 0;
		$orphaned   = 0;
		$sample     = array();

		if ( $relationships > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.post_type, p.post_status, COUNT(*) AS total FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tr.term_taxonomy_id = %d GROUP BY p.post_type, p.post_status",
					$tt_id
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$type  = (string) $row['post_type'];
				$count = (int) $row['total'];
				if ( ! isset( $post_types[ $type ] ) ) {
					$object              = get_post_type_object( $type );
					$post_types[ $type ] = array(
						'label'     => $object ? $object->labels->name : $type,
						'total'     => 0,
						'published' => 0,
					);
				}
				$post_types[ $type ]['total'] += $count;
				if ( 'publish' === $row['post_status'] ) {
					$post_types[ $type ]['published'] += $count;
				}
				$post_total += $count;
			}
			uasort(
				$post_types,
				static function ( array $a, array $b ): int {
					return $b['total'] <=> $a['total'];
				}
			);

			// Objects whose only term in this taxonomy is the one being deleted.
			$orphaned = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr WHERE tr.term_taxonomy_id = %d AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr2 INNER JOIN {$wpdb->term_taxonomy} tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id WHERE tr2.object_id = tr.object_id AND tt2.taxonomy = %s AND tr2.term_taxonomy_id <> %d )",
					$tt_id,
					$taxonomy,
					$tt_id
				)
			);

			$sample_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_type, p.post_status FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tr.term_taxonomy_id = %d ORDER BY p.ID DESC LIMIT %d",
					$tt_id,
					self::SAMPLE_LIMIT
				),
				ARRAY_A
			);
			foreach ( (array) $sample_rows as $row ) {
				$post_id  = (int) $row['ID'];
				$object   = get_post_type_object( (string) $row['post_type'] );
				$title    = '' !== trim( (string) $row['post_title'] ) ? (string) $row['post_title'] : sprintf( /* translators: %d: post ID. */ __( '(no title) #%d', 'taxonomy-csv-import-export' ), $post_id );
				$sample[] = array(
					'id'       => $post_id,
					'title'    => $title,
					'type'     => $object ? $object->labels->singular_name : (string) $row['post_type'],
					'status'   => (string) $row['post_status'],
					'edit_url' => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
				);
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$children    = 0;
		$descendants = 0;
		$child_ids   = array();
		$child_names = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$count    = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'parent'     => $term->term_id,
					'hide_empty' => false,
					'fields'     => 'count',
				)
			);
			$children = is_wp_error( $count ) ? 0 : (int) $count;
			if ( $children > 0 ) {
				$ids       = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'parent'     => $term->term_id,
						'hide_empty' => false,
						'fields'     => 'ids',
						'number'     => self::ID_LIMIT,
					)
				);
				$child_ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
				foreach ( array_slice( $child_ids, 0, self::SAMPLE_LIMIT ) as $child_id ) {
					$child = get_term( $child_id, $taxonomy );
					if ( $child instanceof \WP_Term ) {
						$child_names[] = Helper::term_text( $child->name );
					}
				}
				$all         = get_term_children( $term->term_id, $taxonomy );
				$descendants = is_wp_error( $all ) ? $children : count( $all );
			}
		}

		$default_id  = (int) get_option( 'default_' . $taxonomy );
		$is_default  = $default_id > 0 && $default_id === (int) $term->term_id;
		$default     = ( $default_id > 0 && ! $is_default ) ? get_term( $default_id, $taxonomy ) : null;
		$parent_term = $term->parent ? get_term( (int) $term->parent, $taxonomy ) : null;
		$link        = get_term_link( $term );

		return array(
			'term_id'       => (int) $term->term_id,
			'taxonomy'      => $taxonomy,
			'name'          => $term->name,
			'slug'          => $term->slug,
			'relationships' => $relationships,
			'post_types'    => $post_types,
			'other_objects' => max( 0, $relationships - $post_total ),
			'orphaned'      => $orphaned,
			'default_term'  => $default instanceof \WP_Term ? array(
				'id'   => (int) $default->term_id,
				'name' => $default->name,
			) : null,
			'is_default'    => $is_default,
			'children'      => $children,
			'descendants'   => max( $children, $descendants ),
			'child_ids'     => $child_ids,
			'child_names'   => $child_names,
			'meta_sources'  => TermMetaSources::summarize_term( (int) $term->term_id ),
			'new_parent'    => $parent_term instanceof \WP_Term ? array(
				'id'   => (int) $parent_term->term_id,
				'name' => $parent_term->name,
			) : null,
			'meta_keys'     => count( get_term_meta( $term->term_id ) ),
			'custom_link'   => '' !== TermCustomLinks::get( (int) $term->term_id ),
			'archive_url'   => is_wp_error( $link ) ? '' : (string) $link,
			'sample'        => $sample,
		);
	}

	/**
	 * Object IDs currently assigned to a term, capped for audit storage.
	 *
	 * @param \WP_Term $term Term to inspect.
	 * @return array{ids: int[], truncated: bool}
	 */
	public static function affected_object_ids( \WP_Term $term ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Point-in-time read used only to record an audit entry.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d ORDER BY object_id ASC LIMIT %d",
				(int) $term->term_taxonomy_id,
				self::ID_LIMIT + 1
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		return array(
			'ids'       => array_slice( $ids, 0, self::ID_LIMIT ),
			'truncated' => count( $ids ) > self::ID_LIMIT,
		);
	}
}
