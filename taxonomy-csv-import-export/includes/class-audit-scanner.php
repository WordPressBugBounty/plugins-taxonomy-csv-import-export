<?php
/**
 * Read-only taxonomy quality scan.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks at one taxonomy and reports problems. It never changes anything.
 *
 * Each issue: check, severity (high, medium, low), taxonomy, term_id, name,
 * message, fix and key (an ID that stays the same between scans, used to ignore it).
 */
final class AuditScanner {

	/** Terms read per taxonomy; beyond this the report says it is partial. */
	public const TERM_LIMIT = 5000;

	/** Items on one term before it is called overloaded. */
	public const OVERLOADED = 500;

	/**
	 * Every check the scan can report.
	 *
	 * @return array<string, array{label: string, severity: string, pro: bool}>
	 */
	public static function checks(): array {
		return array(
			'duplicate'      => array(
				'label'    => __( 'Duplicate names', 'taxonomy-csv-import-export' ),
				'severity' => 'high',
				'pro'      => false,
			),
			'hierarchy'      => array(
				'label'    => __( 'Broken hierarchy', 'taxonomy-csv-import-export' ),
				'severity' => 'high',
				'pro'      => false,
			),
			'post_type'      => array(
				'label'    => __( 'Used by unsupported content', 'taxonomy-csv-import-export' ),
				'severity' => 'high',
				'pro'      => false,
			),
			'slug_suffix'    => array(
				'label'    => __( 'Numbered slug', 'taxonomy-csv-import-export' ),
				'severity' => 'medium',
				'pro'      => false,
			),
			'spacing'        => array(
				'label'    => __( 'Extra spaces', 'taxonomy-csv-import-export' ),
				'severity' => 'low',
				'pro'      => false,
			),
			'empty'          => array(
				'label'    => __( 'Unused term', 'taxonomy-csv-import-export' ),
				'severity' => 'low',
				'pro'      => false,
			),
			'overloaded'     => array(
				'label'    => __( 'Very large term', 'taxonomy-csv-import-export' ),
				'severity' => 'low',
				'pro'      => false,
			),
			'name_length'    => array(
				'label'    => __( 'Name too long', 'taxonomy-csv-import-export' ),
				'severity' => 'medium',
				'pro'      => true,
			),
			'name_case'      => array(
				'label'    => __( 'Capitalization rule', 'taxonomy-csv-import-export' ),
				'severity' => 'low',
				'pro'      => true,
			),
			'forbidden'      => array(
				'label'    => __( 'Forbidden character', 'taxonomy-csv-import-export' ),
				'severity' => 'medium',
				'pro'      => true,
			),
			'vocabulary'     => array(
				'label'    => __( 'Not in allowed list', 'taxonomy-csv-import-export' ),
				'severity' => 'medium',
				'pro'      => true,
			),
			'no_description' => array(
				'label'    => __( 'Missing description', 'taxonomy-csv-import-export' ),
				'severity' => 'low',
				'pro'      => true,
			),
			'required_meta'  => array(
				'label'    => __( 'Missing required field', 'taxonomy-csv-import-export' ),
				'severity' => 'medium',
				'pro'      => true,
			),
		);
	}

	/** Lower-case, accent-free, single-spaced copy of a name for comparing. */
	public static function normalize( string $name ): string {
		$name = html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		return mb_strtolower( remove_accents( $name ) );
	}

	/**
	 * Scan one taxonomy.
	 *
	 * @param string               $taxonomy Taxonomy name.
	 * @param array<string, mixed> $rules    Optional naming rules (Pro): max_name_length, name_case, forbidden_chars, require_description, required_meta (string[]), vocabulary (string[]).
	 * @return array{issues: array<int, array<string, mixed>>, scanned: int, truncated: bool}
	 */
	public static function scan( string $taxonomy, array $rules = array() ): array {
		global $wpdb;
		$result = array(
			'issues'    => array(),
			'scanned'   => 0,
			'truncated' => false,
		);
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return $result;
		}
		$terms = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => false,
				'number'                 => self::TERM_LIMIT + 1,
				'orderby'                => 'term_id',
				'update_term_meta_cache' => false,
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			return $result;
		}
		if ( count( $terms ) > self::TERM_LIMIT ) {
			$result['truncated'] = true;
			$terms               = array_slice( $terms, 0, self::TERM_LIMIT );
		}
		$result['scanned'] = count( $terms );

		$by_id    = array();
		$by_slug  = array();
		$children = array();
		foreach ( $terms as $term ) {
			$by_id[ (int) $term->term_id ]   = $term;
			$by_slug[ $term->slug ]          = $term;
			$children[ (int) $term->parent ] = ( $children[ (int) $term->parent ] ?? 0 ) + 1;
		}

		// Live item counts (every status), not the published-only count WordPress caches.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read-only report over core tables; results must be current.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, COUNT(tr.object_id) AS total FROM {$wpdb->term_taxonomy} tt LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s GROUP BY tt.term_taxonomy_id, tt.term_id",
				$taxonomy
			),
			ARRAY_A
		);
		// phpcs:enable
		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[ (int) $row['term_id'] ] = (int) $row['total'];
		}

		$default_id = (int) get_option( 'default_' . $taxonomy );
		$threshold  = max( 2, (int) apply_filters( 'taxocsie_audit_overloaded_threshold', self::OVERLOADED, $taxonomy ) );
		$add        = static function ( string $check, \WP_Term $term, string $message, string $fix ) use ( &$result, $taxonomy ): void {
			$checks             = self::checks();
			$result['issues'][] = array(
				'check'    => $check,
				'severity' => $checks[ $check ]['severity'],
				'taxonomy' => $taxonomy,
				'term_id'  => (int) $term->term_id,
				'name'     => Helper::term_text( $term->name ),
				'message'  => $message,
				'fix'      => $fix,
				'key'      => $check . '|' . $taxonomy . '|' . (int) $term->term_id,
			);
		};

		// Duplicate names under the same parent.
		$groups = array();
		foreach ( $terms as $term ) {
			$groups[ (int) $term->parent . '|' . self::normalize( $term->name ) ][] = $term;
		}
		foreach ( $groups as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			$names = array_map( static fn( $t ) => Helper::term_text( $t->name ) . ' (#' . $t->term_id . ')', $group );
			foreach ( $group as $term ) {
				$add( 'duplicate', $term, sprintf( /* translators: %s: list of terms. */ __( 'Same name as: %s', 'taxonomy-csv-import-export' ), implode( ', ', $names ) ), __( 'Review the Duplicate Terms add-on to merge them safely.', 'taxonomy-csv-import-export' ) );
			}
		}

		foreach ( $terms as $term ) {
			$id   = (int) $term->term_id;
			$name = Helper::term_text( $term->name );

			// Hierarchy.
			if ( $term->parent ) {
				$parent = (int) $term->parent;
				if ( $parent === $id ) {
					$add( 'hierarchy', $term, __( 'The term is its own parent.', 'taxonomy-csv-import-export' ), __( 'Move it to a different parent or to the top level.', 'taxonomy-csv-import-export' ) );
				} elseif ( ! isset( $by_id[ $parent ] ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only existence check.
					$other = $wpdb->get_var( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id = %d LIMIT 1", $parent ) );
					if ( null === $other ) {
						$add( 'hierarchy', $term, sprintf( /* translators: %d: parent term ID. */ __( 'The parent (#%d) does not exist.', 'taxonomy-csv-import-export' ), $parent ), __( 'Move the term to an existing parent or to the top level.', 'taxonomy-csv-import-export' ) );
					} elseif ( $other !== $taxonomy ) {
						$add( 'hierarchy', $term, sprintf( /* translators: 1: parent term ID, 2: its taxonomy. */ __( 'The parent (#%1$d) belongs to a different taxonomy (%2$s).', 'taxonomy-csv-import-export' ), $parent, $other ), __( 'Move the term to a parent in this taxonomy.', 'taxonomy-csv-import-export' ) );
					}
				} else {
					$seen = array( $id => true );
					$walk = $parent;
					$loop = false;
					for ( $depth = 0; $depth < 100 && $walk && isset( $by_id[ $walk ] ); $depth++ ) {
						if ( isset( $seen[ $walk ] ) ) {
							$loop = true;
							break;
						}
						$seen[ $walk ] = true;
						$walk          = (int) $by_id[ $walk ]->parent;
					}
					if ( $loop ) {
						$add( 'hierarchy', $term, __( 'The term is part of a parent loop.', 'taxonomy-csv-import-export' ), __( 'Move one term in the loop to the top level.', 'taxonomy-csv-import-export' ) );
					}
				}
			}

			// Numbered slug that has an unnumbered twin.
			if ( preg_match( '/^(.+)-\d+$/', $term->slug, $match ) && isset( $by_slug[ $match[1] ] ) && (int) $by_slug[ $match[1] ]->term_id !== $id ) {
				$add( 'slug_suffix', $term, sprintf( /* translators: %s: slug of the other term. */ __( 'The slug looks like a copy of "%s".', 'taxonomy-csv-import-export' ), $match[1] ), __( 'Check whether this is a duplicate of that term.', 'taxonomy-csv-import-export' ) );
			}

			// Spacing.
			if ( trim( (string) preg_replace( '/\s+/u', ' ', $name ) ) !== $name ) {
				$add( 'spacing', $term, __( 'The name has leading, trailing or repeated spaces.', 'taxonomy-csv-import-export' ), __( 'Edit the name to remove the extra spaces.', 'taxonomy-csv-import-export' ) );
			}

			// Usage.
			$count = $items[ $id ] ?? 0;
			if ( 0 === $count && empty( $children[ $id ] ) && $id !== $default_id ) {
				$add( 'empty', $term, __( 'No content uses this term and it has no child terms.', 'taxonomy-csv-import-export' ), __( 'Keep it if it is planned, or remove it with Unused Terms.', 'taxonomy-csv-import-export' ) );
			}
			if ( $count >= $threshold ) {
				$add( 'overloaded', $term, sprintf( /* translators: %s: number of items. */ __( '%s items use this term.', 'taxonomy-csv-import-export' ), number_format_i18n( $count ) ), __( 'Consider splitting it into more specific terms.', 'taxonomy-csv-import-export' ) );
			}

			// Naming rules.
			$max = (int) ( $rules['max_name_length'] ?? 0 );
			if ( $max > 0 && mb_strlen( $name ) > $max ) {
				$add( 'name_length', $term, sprintf( /* translators: 1: length, 2: limit. */ __( 'The name has %1$d characters; the limit is %2$d.', 'taxonomy-csv-import-export' ), mb_strlen( $name ), $max ), __( 'Shorten the name.', 'taxonomy-csv-import-export' ) );
			}
			$case = (string) ( $rules['name_case'] ?? '' );
			if ( 'lower' === $case && mb_strtolower( $name ) !== $name ) {
				$add( 'name_case', $term, __( 'The rule is lower case.', 'taxonomy-csv-import-export' ), __( 'Change the name to lower case.', 'taxonomy-csv-import-export' ) );
			} elseif ( 'title' === $case && mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' ) !== $name ) {
				$add( 'name_case', $term, __( 'The rule is Title Case.', 'taxonomy-csv-import-export' ), __( 'Change the name to Title Case.', 'taxonomy-csv-import-export' ) );
			}
			$forbidden = (string) ( $rules['forbidden_chars'] ?? '' );
			if ( '' !== $forbidden ) {
				$chars = preg_split( '//u', $forbidden, -1, PREG_SPLIT_NO_EMPTY );
				foreach ( false === $chars ? array() : $chars as $char ) {
					if ( false !== mb_strpos( $name, $char ) ) {
						$add( 'forbidden', $term, sprintf( /* translators: %s: the character. */ __( 'The name contains "%s".', 'taxonomy-csv-import-export' ), $char ), __( 'Remove the character from the name.', 'taxonomy-csv-import-export' ) );
						break;
					}
				}
			}
			$vocabulary = array_map( array( __CLASS__, 'normalize' ), array_map( 'strval', (array) ( $rules['vocabulary'] ?? array() ) ) );
			if ( $vocabulary && ! in_array( self::normalize( $name ), $vocabulary, true ) ) {
				$add( 'vocabulary', $term, __( 'The name is not in the allowed list.', 'taxonomy-csv-import-export' ), __( 'Rename it to an allowed name, or add it to the list.', 'taxonomy-csv-import-export' ) );
			}
			if ( ! empty( $rules['require_description'] ) && '' === trim( wp_strip_all_tags( $term->description ) ) ) {
				$add( 'no_description', $term, __( 'The description is empty.', 'taxonomy-csv-import-export' ), __( 'Write a short description.', 'taxonomy-csv-import-export' ) );
			}
			foreach ( array_map( 'strval', (array) ( $rules['required_meta'] ?? array() ) ) as $meta_key ) {
				if ( '' === $meta_key ) {
					continue;
				}
				$value = get_term_meta( $id, $meta_key, true );
				if ( '' === $value || array() === $value || null === $value || false === $value ) {
					$add( 'required_meta', $term, sprintf( /* translators: %s: field key. */ __( 'The field "%s" is empty.', 'taxonomy-csv-import-export' ), $meta_key ), __( 'Fill in the field.', 'taxonomy-csv-import-export' ) );
				}
			}
		}

		// Content types that should not carry this taxonomy at all.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read-only report over core tables.
		$types = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_type, COUNT(*) AS total FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s GROUP BY p.post_type",
				$taxonomy
			),
			ARRAY_A
		);
		// phpcs:enable
		foreach ( (array) $types as $row ) {
			$type = (string) $row['post_type'];
			if ( 'revision' === $type || 'nav_menu_item' === $type || is_object_in_taxonomy( $type, $taxonomy ) ) {
				continue;
			}
			$result['issues'][] = array(
				'check'    => 'post_type',
				'severity' => 'high',
				'taxonomy' => $taxonomy,
				'term_id'  => 0,
				'name'     => $type,
				'message'  => sprintf( /* translators: 1: number of items, 2: content type. */ __( '%1$s "%2$s" items have terms from this taxonomy, but that content type does not support it.', 'taxonomy-csv-import-export' ), number_format_i18n( (int) $row['total'] ), $type ),
				'fix'      => __( 'Register the taxonomy for that content type, or remove the assignments.', 'taxonomy-csv-import-export' ),
				'key'      => 'post_type|' . $taxonomy . '|' . $type,
			);
		}

		$order = array(
			'high'   => 0,
			'medium' => 1,
			'low'    => 2,
		);
		usort(
			$result['issues'],
			static function ( $a, $b ) use ( $order ) {
				$by_severity = $order[ $a['severity'] ] <=> $order[ $b['severity'] ];
				return 0 !== $by_severity ? $by_severity : strcmp( $a['check'] . $a['name'], $b['check'] . $b['name'] );
			}
		);

		return $result;
	}
}
