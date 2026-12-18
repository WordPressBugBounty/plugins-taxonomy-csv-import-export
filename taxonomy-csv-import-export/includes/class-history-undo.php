<?php
/**
 * Conflict-aware undo for term edits, bulk edits and moves recorded in the audit log.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An edit or move is undone only when every affected term still holds exactly
 * the value the change left behind. If anything was changed since (by anyone, in
 * any screen), nothing is written and the user is told what no longer matches.
 */
final class HistoryUndo {

	/** Longest single value kept exactly for undo; longer values make the change record-only. */
	public const FIELD_LIMIT = 2000;

	/** Fields an edit entry can restore. */
	private const FIELDS = array( 'name', 'slug', 'description' );

	/**
	 * Exact old and new values for the changed fields, or an empty array when a value is too long to keep.
	 *
	 * @param array<string, string> $before Values before the change.
	 * @param array<string, string> $after  Values after the change.
	 * @param string[]              $fields Changed field names.
	 * @return array<string, array{old: string, new: string}>
	 */
	public static function exact_values( array $before, array $after, array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			if ( ! in_array( $field, self::FIELDS, true ) || ! isset( $before[ $field ], $after[ $field ] ) ) {
				return array();
			}
			$old = (string) $before[ $field ];
			$new = (string) $after[ $field ];
			if ( mb_strlen( $old ) > self::FIELD_LIMIT || mb_strlen( $new ) > self::FIELD_LIMIT ) {
				return array();
			}
			$out[ $field ] = array(
				'old' => $old,
				'new' => $new,
			);
		}
		return $out;
	}

	/**
	 * Why an entry cannot be undone, or '' when it can (the real check still runs on undo).
	 *
	 * @param array<string, mixed> $entry Audit log entry.
	 */
	public static function blocked_reason( array $entry ): string {
		$plan = self::plan( $entry );
		return is_wp_error( $plan ) ? $plan->get_error_message() : '';
	}

	/**
	 * Operations that would reverse an entry.
	 *
	 * @param array<string, mixed> $entry Audit log entry.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private static function plan( array $entry ) {
		$action = (string) ( $entry['action'] ?? '' );
		if ( '' === (string) ( $entry['entry_id'] ?? '' ) ) {
			return new \WP_Error( 'legacy', __( 'Recorded before undo existed.', 'taxonomy-csv-import-export' ) );
		}
		if ( ! empty( $entry['undone'] ) ) {
			return new \WP_Error( 'undone', __( 'Already undone.', 'taxonomy-csv-import-export' ) );
		}
		$taxonomy = (string) ( $entry['taxonomy'] ?? '' );

		if ( 'edit' === $action ) {
			$restore = self::valid_restore( $entry['restore'] ?? null );
			if ( ! $restore ) {
				return new \WP_Error( 'no_restore', __( 'Too long to restore exactly, or recorded without exact values.', 'taxonomy-csv-import-export' ) );
			}
			return array(
				array(
					'term_id'  => (int) ( $entry['term_id'] ?? 0 ),
					'taxonomy' => $taxonomy,
					'fields'   => $restore,
					'parent'   => null,
				),
			);
		}

		if ( 'bulk_edit' === $action ) {
			if ( ! empty( $entry['truncated'] ) ) {
				return new \WP_Error( 'truncated', __( 'Too many terms were changed to undo as one step.', 'taxonomy-csv-import-export' ) );
			}
			$ops = array();
			foreach ( (array) ( $entry['terms'] ?? array() ) as $term ) {
				$restore = is_array( $term ) ? self::valid_restore( $term['restore'] ?? null ) : array();
				$parent  = is_array( $term ) && isset( $term['from'], $term['to'] ) ? array( (int) $term['from'], (int) $term['to'] ) : null;
				if ( ! $restore && ! $parent ) {
					return new \WP_Error( 'no_restore', __( 'Too long to restore exactly, or recorded without exact values.', 'taxonomy-csv-import-export' ) );
				}
				$ops[] = array(
					'term_id'  => (int) $term['id'],
					'taxonomy' => $taxonomy,
					'fields'   => $restore,
					'parent'   => $parent,
				);
			}
			return $ops ? $ops : new \WP_Error( 'no_restore', __( 'Nothing to undo.', 'taxonomy-csv-import-export' ) );
		}

		if ( 'move' === $action ) {
			if ( ! isset( $entry['from'], $entry['to'] ) ) {
				return new \WP_Error( 'no_restore', __( 'Recorded without the old parent.', 'taxonomy-csv-import-export' ) );
			}
			return array(
				array(
					'term_id'  => (int) ( $entry['term_id'] ?? 0 ),
					'taxonomy' => $taxonomy,
					'fields'   => array(),
					'parent'   => array( (int) $entry['from'], (int) $entry['to'] ),
				),
			);
		}

		return new \WP_Error( 'unsupported', __( 'Undo this on its own page.', 'taxonomy-csv-import-export' ) );
	}

	/**
	 * Keep only well-formed restore data.
	 *
	 * @param mixed $restore Stored value.
	 * @return array<string, array{old: string, new: string}>
	 */
	private static function valid_restore( $restore ): array {
		if ( ! is_array( $restore ) || ! $restore ) {
			return array();
		}
		$out = array();
		foreach ( $restore as $field => $pair ) {
			if ( ! in_array( $field, self::FIELDS, true ) || ! is_array( $pair ) || ! isset( $pair['old'], $pair['new'] ) || ! is_string( $pair['old'] ) || ! is_string( $pair['new'] ) ) {
				return array();
			}
			$out[ $field ] = array(
				'old' => $pair['old'],
				'new' => $pair['new'],
			);
		}
		return $out;
	}

	/** A parent as people read it: its name, or "(top level)". */
	private static function parent_label( int $term_id, string $taxonomy ): string {
		if ( $term_id <= 0 ) {
			return __( '(top level)', 'taxonomy-csv-import-export' );
		}
		$term = get_term( $term_id, $taxonomy );
		return $term instanceof \WP_Term ? Helper::term_text( $term->name ) : '#' . $term_id;
	}

	/** Current value of a restorable field, read the same way it was recorded. */
	private static function current_value( \WP_Term $term, string $field ): string {
		switch ( $field ) {
			case 'slug':
				return (string) $term->slug;
			case 'description':
				return Helper::term_text( $term->description );
			default:
				return Helper::term_text( $term->name );
		}
	}

	/**
	 * Check every operation against the live site. Writes nothing.
	 *
	 * @param array<int, array<string, mixed>> $ops Operations from plan().
	 * @return \WP_Error|null Conflict description, or null when all can be applied.
	 */
	private static function conflicts( array $ops ): ?\WP_Error {
		$problems = array();
		foreach ( $ops as $op ) {
			$term = get_term( $op['term_id'], $op['taxonomy'] );
			if ( ! $term instanceof \WP_Term ) {
				$problems[] = sprintf( /* translators: %d: term ID. */ __( 'Term #%d no longer exists.', 'taxonomy-csv-import-export' ), $op['term_id'] );
				continue;
			}
			foreach ( $op['fields'] as $field => $pair ) {
				if ( self::current_value( $term, $field ) !== $pair['new'] ) {
					$problems[] = sprintf( /* translators: 1: term name, 2: field name. */ __( '"%1$s": the %2$s was changed again after this edit.', 'taxonomy-csv-import-export' ), $term->name, $field );
				}
			}
			if ( isset( $op['fields']['slug'] ) ) {
				$other = get_term_by( 'slug', $op['fields']['slug']['old'], $op['taxonomy'] );
				if ( $other instanceof \WP_Term && (int) $other->term_id !== (int) $term->term_id ) {
					$problems[] = sprintf( /* translators: 1: term name, 2: slug. */ __( '"%1$s": the slug "%2$s" is now used by another term.', 'taxonomy-csv-import-export' ), $term->name, $op['fields']['slug']['old'] );
				}
			}
			if ( null !== $op['parent'] ) {
				list( $from, $to ) = $op['parent'];
				if ( (int) $term->parent !== $to ) {
					$problems[] = sprintf( /* translators: %s: term name. */ __( '"%s": the parent was changed again after this move.', 'taxonomy-csv-import-export' ), $term->name );
				}
				if ( $from > 0 ) {
					$parent_term = get_term( $from, $op['taxonomy'] );
					if ( ! $parent_term instanceof \WP_Term ) {
						$problems[] = sprintf( /* translators: %s: term name. */ __( '"%s": the old parent no longer exists.', 'taxonomy-csv-import-export' ), $term->name );
					} else {
						$descendants = get_term_children( (int) $term->term_id, $op['taxonomy'] );
						if ( is_array( $descendants ) && in_array( $from, array_map( 'intval', $descendants ), true ) ) {
							$problems[] = sprintf( /* translators: %s: term name. */ __( '"%s": the old parent is now one of its own children.', 'taxonomy-csv-import-export' ), $term->name );
						}
					}
				}
			}
		}
		return $problems ? new \WP_Error( 'conflict', implode( ' ', $problems ), $problems ) : null;
	}

	/**
	 * Undo one entry, or change nothing.
	 *
	 * @return array<string, mixed>|\WP_Error Result with 'terms' (number changed).
	 */
	public static function undo( string $entry_id ) {
		$entry = TermAuditLog::find( $entry_id );
		if ( ! $entry ) {
			return new \WP_Error( 'missing', __( 'That history entry no longer exists.', 'taxonomy-csv-import-export' ) );
		}
		$taxonomy = get_taxonomy( (string) ( $entry['taxonomy'] ?? '' ) );
		if ( ! $taxonomy instanceof \WP_Taxonomy || ! current_user_can( $taxonomy->cap->manage_terms ) || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot change terms in this taxonomy.', 'taxonomy-csv-import-export' ) );
		}
		$ops = self::plan( $entry );
		if ( is_wp_error( $ops ) ) {
			return $ops;
		}
		$conflict = self::conflicts( $ops );
		if ( $conflict ) {
			return $conflict;
		}

		$applied = array();
		$display = array();
		foreach ( $ops as $op ) {
			$args = array();
			foreach ( $op['fields'] as $field => $pair ) {
				$args[ $field ] = $pair['old'];
			}
			if ( null !== $op['parent'] ) {
				$args['parent'] = $op['parent'][0];
			}
			$result = wp_update_term( $op['term_id'], $op['taxonomy'], $args );
			if ( is_wp_error( $result ) ) {
				// Put back what this request already changed so an undo never ends half done.
				foreach ( array_reverse( $applied ) as $done ) {
					$back = array();
					foreach ( $done['fields'] as $field => $pair ) {
						$back[ $field ] = $pair['new'];
					}
					if ( null !== $done['parent'] ) {
						$back['parent'] = $done['parent'][1];
					}
					wp_update_term( $done['term_id'], $done['taxonomy'], $back );
				}
				return new \WP_Error( 'write_failed', sprintf( /* translators: %s: error message. */ __( 'Nothing was undone: %s', 'taxonomy-csv-import-export' ), $result->get_error_message() ) );
			}
			$applied[] = $op;
			foreach ( $op['fields'] as $field => $pair ) {
				$display[ $field ] = array( TermAuditLog::shorten( $pair['new'] ), TermAuditLog::shorten( $pair['old'] ) );
			}
			if ( null !== $op['parent'] ) {
				$display['parent'] = array( self::parent_label( $op['parent'][1], $op['taxonomy'] ), self::parent_label( $op['parent'][0], $op['taxonomy'] ) );
			}
		}

		TermAuditLog::patch( $entry_id, array( 'undone' => time() ) );
		$first = get_term( $ops[0]['term_id'], $ops[0]['taxonomy'] );
		TermAuditLog::record(
			array(
				'action'       => 'undo',
				'undid_action' => (string) $entry['action'],
				'undid_entry'  => $entry_id,
				'taxonomy'     => (string) $entry['taxonomy'],
				'term_id'      => (int) $ops[0]['term_id'],
				'name'         => $first instanceof \WP_Term ? Helper::term_text( $first->name ) : (string) ( $entry['name'] ?? '' ),
				'changes'      => 1 === count( $ops ) ? $display : array(),
				'count'        => count( $ops ),
			)
		);

		return array( 'terms' => count( $ops ) );
	}
}
