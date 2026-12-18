<?php
/**
 * Short audit trail for term deletions, edits and moves.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the newest entries in one option: when, who, what, and affected IDs.
 *
 * Entry actions: 'delete', 'edit' (one term), 'bulk_edit' (one saved batch from
 * the mass editor) and 'move' (new parent). The log is a record for review and
 * manual recovery. It is not a snapshot, so a deleted term cannot be restored
 * from it.
 */
final class TermAuditLog {

	private const OPTION = 'taxocsie_term_audit_log';
	private const LIMIT  = 200;

	/** Terms listed inside one bulk-edit entry. */
	public const BULK_ROWS = 25;

	/**
	 * Add an entry. Time and user are filled in automatically.
	 *
	 * @param array<string, mixed> $entry Entry data.
	 */
	public static function record( array $entry ): void {
		$entry = array_merge(
			array(
				'entry_id' => str_replace( '-', '', wp_generate_uuid4() ),
				'time'     => time(),
				'user'     => get_current_user_id(),
			),
			$entry
		);
		$log   = self::entries();
		array_unshift( $log, $entry );
		update_option( self::OPTION, array_slice( $log, 0, self::LIMIT ), false );
	}

	/** One entry by its ID, or null (entries written before IDs existed have none). */
	public static function find( string $entry_id ): ?array {
		if ( '' === $entry_id ) {
			return null;
		}
		foreach ( self::entries() as $entry ) {
			if ( ( $entry['entry_id'] ?? '' ) === $entry_id ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Merge fields into one entry (for example to mark it undone).
	 *
	 * @param array<string, mixed> $patch Fields to set.
	 */
	public static function patch( string $entry_id, array $patch ): bool {
		$log   = self::entries();
		$found = false;
		foreach ( $log as $i => $entry ) {
			if ( '' !== $entry_id && ( $entry['entry_id'] ?? '' ) === $entry_id ) {
				$log[ $i ] = array_merge( $entry, $patch );
				$found     = true;
				break;
			}
		}
		if ( $found ) {
			update_option( self::OPTION, $log, false );
		}
		return $found;
	}

	/**
	 * Entries the current user may see, newest first, each as array( entry, taxonomy object or false ).
	 *
	 * @return array<int, array{0: array<string, mixed>, 1: \WP_Taxonomy|false}>
	 */
	public static function visible(): array {
		$visible = array();
		foreach ( self::entries() as $entry ) {
			$taxonomy = get_taxonomy( (string) ( $entry['taxonomy'] ?? '' ) );
			// A taxonomy that is no longer registered cannot be permission-checked, so only administrators see it.
			if ( $taxonomy ? ! current_user_can( $taxonomy->cap->manage_terms ) : ! current_user_can( 'manage_options' ) ) {
				continue;
			}
			$visible[] = array( $entry, $taxonomy );
		}
		return $visible;
	}

	/** Display names for every entry action. */
	public static function labels(): array {
		return array(
			'delete'          => __( 'Deleted', 'taxonomy-csv-import-export' ),
			'restore'         => __( 'Restored', 'taxonomy-csv-import-export' ),
			'edit'            => __( 'Edited', 'taxonomy-csv-import-export' ),
			'bulk_edit'       => __( 'Bulk edited', 'taxonomy-csv-import-export' ),
			'move'            => __( 'Moved', 'taxonomy-csv-import-export' ),
			'merge'           => __( 'Merged', 'taxonomy-csv-import-export' ),
			'merge_undo'      => __( 'Merge undone', 'taxonomy-csv-import-export' ),
			'cleanup'         => __( 'Unused cleanup', 'taxonomy-csv-import-export' ),
			'cleanup_restore' => __( 'Cleanup undone', 'taxonomy-csv-import-export' ),
			'import_undo'     => __( 'Import undone', 'taxonomy-csv-import-export' ),
			'undo'            => __( 'Change undone', 'taxonomy-csv-import-export' ),
		);
	}

	/**
	 * Newest entries first.
	 *
	 * @param int $limit Maximum number of entries.
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries( int $limit = self::LIMIT ): array {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}
		$log = array_values( array_filter( $log, 'is_array' ) );

		return array_slice( $log, 0, max( 1, $limit ) );
	}

	/** Trim a stored value so one long description cannot bloat the log. */
	public static function shorten( string $value, int $length = 120 ): string {
		$value = trim( preg_replace( '/\s+/', ' ', $value ) ?? '' );

		return mb_strlen( $value ) > $length ? mb_substr( $value, 0, $length ) . '…' : $value;
	}

	/**
	 * Print the newest entries the current user may see.
	 *
	 * @param int $limit Maximum number of rows.
	 */
	public static function render_recent( int $limit = 10 ): void {
		$visible = self::visible();
		if ( ! $visible ) {
			return;
		}
		$rows     = array_slice( $visible, 0, $limit );
		$expanded = count( $rows ) > 10;

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$labels = self::labels();
		?>
		<section class="taxocsie-audit taxocsie-ui-card" id="taxocsie-term-history" aria-labelledby="taxocsie-audit-title">
			<h2 id="taxocsie-audit-title"><?php esc_html_e( 'Recent term changes', 'taxonomy-csv-import-export' ); ?></h2>
			<p class="description"><?php esc_html_e( 'One record of who deleted, edited, moved, merged or cleaned up terms. A deleted term can be restored while its snapshot is kept; other changes are only recorded here. Merges, unused-term cleanups and imports have their own undo on their own pages.', 'taxonomy-csv-import-export' ); ?></p>
			<div class="taxocsie-audit__scroll">
			<table class="widefat">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'When', 'taxonomy-csv-import-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'taxonomy-csv-import-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'taxonomy-csv-import-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Term', 'taxonomy-csv-import-export' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Details', 'taxonomy-csv-import-export' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php
				foreach ( $rows as $row ) :
					list( $entry, $taxonomy ) = $row;
					$action                   = (string) ( $entry['action'] ?? '' );
					$user                     = get_userdata( (int) ( $entry['user'] ?? 0 ) );
					$tax                      = $taxonomy ? $taxonomy->labels->singular_name : (string) ( $entry['taxonomy'] ?? '' );
					?>
					<tr>
						<td data-label="<?php esc_attr_e( 'When', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( wp_date( $format, (int) ( $entry['time'] ?? 0 ) ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'User', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $user ? $user->display_name : sprintf( /* translators: %d: user ID. */ __( 'User #%d', 'taxonomy-csv-import-export' ), (int) ( $entry['user'] ?? 0 ) ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Action', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $labels[ $action ] ?? ucfirst( str_replace( '_', ' ', $action ) ) ); ?></td>
						<td data-label="<?php esc_attr_e( 'Term', 'taxonomy-csv-import-export' ); ?>">
						<?php if ( in_array( $action, array( 'bulk_edit', 'cleanup', 'cleanup_restore', 'import_undo' ), true ) ) : ?>
							<strong><?php echo esc_html( sprintf( /* translators: %s: number of terms. */ _n( '%s term', '%s terms', (int) ( $entry['count'] ?? 0 ), 'taxonomy-csv-import-export' ), number_format_i18n( (int) ( $entry['count'] ?? 0 ) ) ) ); ?></strong>
							<span class="description"><?php echo esc_html( $tax ); ?></span>
						<?php else : ?>
							<strong><?php echo esc_html( (string) ( $entry['name'] ?? '' ) ); ?></strong>
							<span class="description"><?php echo esc_html( $tax ); ?> · #<?php echo esc_html( (string) (int) ( $entry['term_id'] ?? 0 ) ); ?></span>
						<?php endif; ?>
						</td>
						<td data-label="<?php esc_attr_e( 'Details', 'taxonomy-csv-import-export' ); ?>"><?php self::render_details( $action, $entry ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		<?php if ( count( $visible ) > 10 ) : ?>
			<p>
			<?php if ( $expanded ) : ?>
				<a href="<?php echo esc_url( remove_query_arg( 'taxocsie_history' ) . '#taxocsie-term-history' ); ?>"><?php esc_html_e( 'Show fewer', 'taxonomy-csv-import-export' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'taxocsie_history', 'all' ) . '#taxocsie-term-history' ); ?>"><?php echo esc_html( sprintf( /* translators: %s: number of entries. */ __( 'Show all %s entries', 'taxonomy-csv-import-export' ), number_format_i18n( count( $visible ) ) ) ); ?></a>
			<?php endif; ?>
			</p>
		<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Action-specific details cell.
	 *
	 * @param string               $action Entry action.
	 * @param array<string, mixed> $entry  Entry data.
	 */
	public static function render_details( string $action, array $entry ): void {
		if ( 'undo' === $action ) {
			echo esc_html( sprintf( /* translators: %s: what was undone, for example "Edited". */ __( 'Undid an earlier change (%s).', 'taxonomy-csv-import-export' ), (string) ( self::labels()[ $entry['undid_action'] ?? '' ] ?? ( $entry['undid_action'] ?? '' ) ) ) );
			foreach ( (array) ( $entry['changes'] ?? array() ) as $field => $pair ) {
				if ( is_array( $pair ) && 2 === count( $pair ) ) {
					?>
					<div><?php echo esc_html( ucfirst( (string) $field ) ); ?>: <code><?php echo esc_html( (string) $pair[0] ); ?></code> &rarr; <code><?php echo esc_html( (string) $pair[1] ); ?></code></div>
					<?php
				}
			}
			return;
		}

		if ( 'delete' === $action ) {
			$ids = array_map( 'intval', (array) ( $entry['object_ids'] ?? array() ) );
			echo esc_html( sprintf( /* translators: 1: content items, 2: child terms. */ __( '%1$s items, %2$s child terms', 'taxonomy-csv-import-export' ), number_format_i18n( (int) ( $entry['relationships'] ?? 0 ) ), number_format_i18n( (int) ( $entry['children'] ?? 0 ) ) ) );
			if ( $ids ) {
				?>
				<details>
					<summary><?php esc_html_e( 'Affected IDs', 'taxonomy-csv-import-export' ); ?></summary>
					<p><?php echo esc_html( implode( ', ', $ids ) ); ?><?php echo ! empty( $entry['objects_truncated'] ) ? esc_html( sprintf( /* translators: %d: number of IDs listed. */ __( ' … (first %d shown)', 'taxonomy-csv-import-export' ), count( $ids ) ) ) : ''; ?></p>
				</details>
				<?php
			}
			TermSnapshot::render_control( $entry );
			return;
		}

		if ( 'restore' === $action ) {
			echo esc_html(
				sprintf(
					/* translators: 1: new term ID, 2: old term ID, 3: items reassigned, 4: items skipped, 5: child terms moved back. */
					__( 'Restored as term #%1$d (was #%2$d). %3$s items reassigned, %4$s skipped (no longer exist), %5$s child terms moved back.', 'taxonomy-csv-import-export' ),
					(int) ( $entry['term_id'] ?? 0 ),
					(int) ( $entry['old_term_id'] ?? 0 ),
					number_format_i18n( (int) ( $entry['items'] ?? 0 ) ),
					number_format_i18n( (int) ( $entry['skipped'] ?? 0 ) ),
					number_format_i18n( (int) ( $entry['children'] ?? 0 ) )
				)
			);
			return;
		}

		if ( 'merge' === $action ) {
			echo esc_html(
				sprintf(
					/* translators: 1: merged term name, 2: items moved, 3: child terms moved. */
					__( '"%1$s" was merged into this term: %2$s items and %3$s child terms moved. Undo it on the Duplicate Terms page.', 'taxonomy-csv-import-export' ),
					(string) ( $entry['source_name'] ?? '' ),
					number_format_i18n( (int) ( $entry['items'] ?? 0 ) ),
					number_format_i18n( (int) ( $entry['children'] ?? 0 ) )
				)
			);
			return;
		}

		if ( 'merge_undo' === $action ) {
			echo esc_html( sprintf( /* translators: %s: merged term name. */ __( 'The merge of "%s" into this term was undone.', 'taxonomy-csv-import-export' ), (string) ( $entry['source_name'] ?? '' ) ) );
			return;
		}

		if ( 'cleanup' === $action || 'cleanup_restore' === $action || 'import_undo' === $action ) {
			$names = array_map( 'strval', (array) ( $entry['names'] ?? array() ) );
			if ( 'cleanup' === $action ) {
				esc_html_e( 'Unused terms deleted. Restore them on the Unused Terms page.', 'taxonomy-csv-import-export' );
			} elseif ( 'cleanup_restore' === $action ) {
				esc_html_e( 'Unused terms restored with new IDs.', 'taxonomy-csv-import-export' );
			} else {
				echo esc_html( sprintf( /* translators: 1: terms kept, 2: import file name. */ __( 'Terms created by an import were deleted; %1$s kept. File: %2$s', 'taxonomy-csv-import-export' ), number_format_i18n( (int) ( $entry['kept'] ?? 0 ) ), (string) ( $entry['file'] ?? '' ) ) );
			}
			if ( $names ) {
				?>
				<details>
					<summary><?php esc_html_e( 'Show terms', 'taxonomy-csv-import-export' ); ?></summary>
					<p><?php echo esc_html( implode( ', ', $names ) ); ?><?php echo ! empty( $entry['truncated'] ) ? esc_html( sprintf( /* translators: %d: number of names listed. */ __( ' … (first %d shown)', 'taxonomy-csv-import-export' ), count( $names ) ) ) : ''; ?></p>
				</details>
				<?php
			}
			return;
		}

		if ( 'edit' === $action ) {
			foreach ( (array) ( $entry['changes'] ?? array() ) as $field => $pair ) {
				if ( is_array( $pair ) && 2 === count( $pair ) ) {
					?>
					<div><?php echo esc_html( ucfirst( (string) $field ) ); ?>: <code><?php echo esc_html( (string) $pair[0] ); ?></code> &rarr; <code><?php echo esc_html( (string) $pair[1] ); ?></code></div>
					<?php
				}
			}
			self::render_url_change( $entry );
			return;
		}

		if ( 'move' === $action ) {
			?>
			<div><?php echo esc_html( sprintf( /* translators: 1: old parent, 2: new parent. */ __( 'Parent: %1$s → %2$s', 'taxonomy-csv-import-export' ), self::parent_label( (string) ( $entry['from_name'] ?? '' ) ), self::parent_label( (string) ( $entry['to_name'] ?? '' ) ) ) ); ?></div>
			<?php
			self::render_url_change( $entry );
			return;
		}

		if ( 'bulk_edit' === $action ) {
			$terms = (array) ( $entry['terms'] ?? array() );
			?>
			<details>
				<summary><?php esc_html_e( 'Show changes', 'taxonomy-csv-import-export' ); ?></summary>
				<?php foreach ( $terms as $term ) : ?>
					<?php if ( is_array( $term ) ) : ?>
						<div>
						<?php foreach ( (array) ( $term['changes'] ?? array() ) as $field => $pair ) : ?>
							<?php if ( is_array( $pair ) && 2 === count( $pair ) ) : ?>
								<?php echo esc_html( ucfirst( (string) $field ) ); ?>: <code><?php echo esc_html( (string) $pair[0] ); ?></code> &rarr; <code><?php echo esc_html( (string) $pair[1] ); ?></code>
							<?php endif; ?>
						<?php endforeach; ?>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( ! empty( $entry['truncated'] ) ) : ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %d: number of terms listed. */ __( '… (first %d shown)', 'taxonomy-csv-import-export' ), count( $terms ) ) ); ?></p>
				<?php endif; ?>
			</details>
			<?php
		}
	}

	/**
	 * Old and new archive URL, when the entry recorded them.
	 *
	 * @param array<string, mixed> $entry Entry data.
	 */
	private static function render_url_change( array $entry ): void {
		if ( empty( $entry['url_old'] ) || empty( $entry['url_new'] ) ) {
			return;
		}
		?>
		<div><?php esc_html_e( 'URL:', 'taxonomy-csv-import-export' ); ?> <code><?php echo esc_html( (string) $entry['url_old'] ); ?></code> &rarr; <code><?php echo esc_html( (string) $entry['url_new'] ); ?></code></div>
		<?php
		if ( ! empty( $entry['descendants'] ) ) {
			?>
			<div class="description"><?php echo esc_html( sprintf( /* translators: %s: number of child terms. */ _n( '%s child term URL changed too.', '%s child term URLs changed too.', (int) $entry['descendants'], 'taxonomy-csv-import-export' ), number_format_i18n( (int) $entry['descendants'] ) ) ); ?></div>
			<?php
		}
	}

	private static function parent_label( string $name ): string {
		return '' !== $name ? $name : __( '(top level)', 'taxonomy-csv-import-export' );
	}
}
