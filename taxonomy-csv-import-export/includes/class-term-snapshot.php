<?php
/**
 * Snapshots of deleted terms, and restoring them.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Before a term is deleted from the review screen, its data, content
 * assignments and child terms are saved. Restoring creates the term again with a
 * new ID (WordPress cannot reuse the old one) and puts back what still exists.
 */
final class TermSnapshot {

	/** Items a snapshot can hold; larger terms are deleted without a snapshot. */
	public const OBJECT_LIMIT = 1000;

	/** Direct child terms a snapshot can hold. */
	public const CHILD_LIMIT = 200;

	/** Snapshots kept; the oldest are removed first. */
	public const KEEP = 20;

	private const PREFIX = 'taxocsie_term_snapshot_';
	private const INDEX  = 'taxocsie_term_snapshot_index';
	private const ACTION = 'taxocsie_restore_term';

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_restore' ) );
	}

	/**
	 * Whether a term is small enough to snapshot.
	 *
	 * @param array<string, mixed> $impact Result of TermImpact::analyze().
	 */
	public static function can_snapshot( array $impact ): bool {
		return (int) $impact['relationships'] <= self::OBJECT_LIMIT && (int) $impact['children'] <= self::CHILD_LIMIT;
	}

	/**
	 * Collect everything needed to bring the term back, or null when it is too large.
	 *
	 * @param \WP_Term             $term   Term about to be deleted.
	 * @param array<string, mixed> $impact Result of TermImpact::analyze().
	 * @return array<string, mixed>|null
	 */
	public static function capture( \WP_Term $term, array $impact ): ?array {
		global $wpdb;

		if ( ! self::can_snapshot( $impact ) ) {
			return null;
		}
		$taxonomy = $term->taxonomy;
		$tt_id    = (int) $term->term_taxonomy_id;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Point-in-time reads of core relationship tables taken just before a deletion.
		$objects  = $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d ORDER BY object_id ASC LIMIT %d", $tt_id, self::OBJECT_LIMIT + 1 ) );
		$orphaned = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT tr.object_id FROM {$wpdb->term_relationships} tr WHERE tr.term_taxonomy_id = %d AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr2 INNER JOIN {$wpdb->term_taxonomy} tt2 ON tt2.term_taxonomy_id = tr2.term_taxonomy_id WHERE tr2.object_id = tr.object_id AND tt2.taxonomy = %s AND tr2.term_taxonomy_id <> %d ) ORDER BY tr.object_id ASC LIMIT %d",
				$tt_id,
				$taxonomy,
				$tt_id,
				self::OBJECT_LIMIT + 1
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$children = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$found = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'parent'     => $term->term_id,
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => self::CHILD_LIMIT + 1,
				)
			);
			if ( is_wp_error( $found ) ) {
				return null;
			}
			$children = array_map( 'intval', $found );
		}
		// The term grew between the review and now.
		if ( count( $objects ) > self::OBJECT_LIMIT || count( $orphaned ) > self::OBJECT_LIMIT || count( $children ) > self::CHILD_LIMIT ) {
			return null;
		}

		return array(
			'time'       => time(),
			'user'       => get_current_user_id(),
			'status'     => 'pending',
			'taxonomy'   => $taxonomy,
			'term_id'    => (int) $term->term_id,
			'term'       => array(
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'parent'      => (int) $term->parent,
			),
			'meta'       => get_term_meta( $term->term_id ),
			'objects'    => array_map( 'intval', $objects ),
			'orphaned'   => array_map( 'intval', $orphaned ),
			'children'   => $children,
			'default_id' => (int) get_option( 'default_' . $taxonomy ),
		);
	}

	/**
	 * Store a snapshot and drop the oldest ones.
	 *
	 * @param array<string, mixed> $snapshot Result of capture().
	 * @return string Token, or an empty string when it could not be saved.
	 */
	public static function save( array $snapshot ): string {
		$token = str_replace( '-', '', wp_generate_uuid4() );
		if ( ! update_option( self::PREFIX . $token, $snapshot, false ) ) {
			return '';
		}
		$index = self::index();
		array_unshift( $index, $token );
		foreach ( array_slice( $index, self::KEEP ) as $old ) {
			delete_option( self::PREFIX . $old );
		}
		update_option( self::INDEX, array_slice( $index, 0, self::KEEP ), false );

		return $token;
	}

	/** Remove a snapshot, for example when the deletion it was taken for failed. */
	public static function discard( string $token ): void {
		delete_option( self::PREFIX . $token );
		update_option( self::INDEX, array_values( array_diff( self::index(), array( $token ) ) ), false );
	}

	/** @return string[] */
	private static function index(): array {
		$index = get_option( self::INDEX, array() );

		return is_array( $index ) ? array_values( array_filter( array_map( 'sanitize_key', $index ) ) ) : array();
	}

	/** @return array<string, mixed>|null */
	public static function load( string $token ): ?array {
		if ( '' === $token || ! in_array( $token, self::index(), true ) ) {
			return null;
		}
		$snapshot = get_option( self::PREFIX . $token, null );

		return is_array( $snapshot ) ? $snapshot : null;
	}

	/** Set a snapshot's status: pending, deleted or restored. */
	public static function mark( string $token, string $status, array $extra = array() ): void {
		$snapshot = self::load( $token );
		if ( $snapshot ) {
			update_option( self::PREFIX . $token, array_merge( $snapshot, $extra, array( 'status' => $status ) ), false );
		}
	}

	/**
	 * Recreate a deleted term and put back what still exists.
	 *
	 * @return array<string, mixed> 'status' is ok, unavailable, taxonomy_missing, slug_taken, parent_missing or failed.
	 */
	public static function restore( string $token ): array {
		$snapshot = self::load( $token );
		if ( ! $snapshot || 'deleted' !== ( $snapshot['status'] ?? '' ) ) {
			return array( 'status' => 'unavailable' );
		}
		$taxonomy = (string) $snapshot['taxonomy'];
		$data     = (array) $snapshot['term'];
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array( 'status' => 'taxonomy_missing' );
		}
		if ( get_term_by( 'slug', (string) $data['slug'], $taxonomy ) instanceof \WP_Term ) {
			return array( 'status' => 'slug_taken' );
		}
		$parent = (int) $data['parent'];
		if ( $parent > 0 && ! get_term( $parent, $taxonomy ) instanceof \WP_Term ) {
			return array( 'status' => 'parent_missing' );
		}

		$created = wp_insert_term(
			(string) $data['name'],
			$taxonomy,
			array(
				'slug'        => (string) $data['slug'],
				'description' => (string) $data['description'],
				'parent'      => $parent,
			)
		);
		if ( is_wp_error( $created ) ) {
			return array( 'status' => 'failed' );
		}
		$new_id = (int) $created['term_id'];

		// Marked first so a second click cannot create a second copy.
		self::mark(
			$token,
			'restored',
			array(
				'restored_id'   => $new_id,
				'restored_time' => time(),
			)
		);

		foreach ( (array) $snapshot['meta'] as $key => $values ) {
			foreach ( (array) $values as $value ) {
				add_term_meta( $new_id, (string) $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}

		$wanted   = array_map( 'intval', (array) $snapshot['objects'] );
		$existing = self::existing_objects( $taxonomy, $wanted );
		$assigned = 0;
		foreach ( $existing as $object_id ) {
			if ( ! is_wp_error( wp_set_object_terms( $object_id, array( $new_id ), $taxonomy, true ) ) ) {
				++$assigned;
			}
		}

		// Items that only got the default term because of the deletion lose it again.
		$default = (int) ( $snapshot['default_id'] ?? 0 );
		if ( $default > 0 && $default !== $new_id ) {
			foreach ( array_intersect( array_map( 'intval', (array) $snapshot['orphaned'] ), $existing ) as $object_id ) {
				$current = wp_get_object_terms( $object_id, $taxonomy, array( 'fields' => 'ids' ) );
				if ( is_array( $current ) && 2 === count( $current ) && in_array( $default, array_map( 'intval', $current ), true ) && in_array( $new_id, array_map( 'intval', $current ), true ) ) {
					wp_remove_object_terms( $object_id, array( $default ), $taxonomy );
				}
			}
		}

		// Child terms move back only if they are still where the deletion left them.
		$moved = 0;
		foreach ( array_map( 'intval', (array) $snapshot['children'] ) as $child_id ) {
			$child = get_term( $child_id, $taxonomy );
			if ( $child instanceof \WP_Term && (int) $child->parent === $parent && ! is_wp_error( wp_update_term( $child_id, $taxonomy, array( 'parent' => $new_id ) ) ) ) {
				++$moved;
			}
		}

		return array(
			'status'   => 'ok',
			'term_id'  => $new_id,
			'old_id'   => (int) $snapshot['term_id'],
			'name'     => Helper::term_text( (string) $data['name'] ),
			'taxonomy' => $taxonomy,
			'items'    => $assigned,
			'skipped'  => count( $wanted ) - $assigned,
			'children' => $moved,
		);
	}

	/**
	 * Which of the saved object IDs still exist: posts, or users for user taxonomies.
	 *
	 * @param int[] $ids Object IDs.
	 * @return int[]
	 */
	private static function existing_objects( string $taxonomy, array $ids ): array {
		global $wpdb;

		$found = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Existence check; the placeholder list is built from the chunk size.
			$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ($placeholders)", $chunk ) );
			$found = array_merge( $found, array_map( 'intval', $rows ) );
		}
		$object = get_taxonomy( $taxonomy );
		if ( $object && in_array( 'user', (array) $object->object_type, true ) ) {
			foreach ( array_diff( $ids, $found ) as $id ) {
				if ( get_userdata( $id ) ) {
					$found[] = $id;
				}
			}
		}

		return $found;
	}

	/** Snapshot status for an audit entry's token, or '' when it is gone. */
	public static function status( string $token ): string {
		$snapshot = self::load( $token );

		return $snapshot ? (string) ( $snapshot['status'] ?? '' ) : '';
	}

	/**
	 * Restore button (or "Restored as #N") for a delete entry in the audit table.
	 *
	 * @param array<string, mixed> $entry Audit entry.
	 */
	public static function render_control( array $entry ): void {
		$token    = isset( $entry['snapshot'] ) && is_scalar( $entry['snapshot'] ) ? sanitize_key( (string) $entry['snapshot'] ) : '';
		$snapshot = self::load( $token );
		if ( ! $snapshot ) {
			return;
		}
		$taxonomy = get_taxonomy( (string) $snapshot['taxonomy'] );
		if ( 'restored' === $snapshot['status'] ) {
			?>
			<div class="description"><?php echo esc_html( sprintf( /* translators: %d: ID of the restored term. */ __( 'Restored as term #%d', 'taxonomy-csv-import-export' ), (int) ( $snapshot['restored_id'] ?? 0 ) ) ); ?></div>
			<?php
			return;
		}
		if ( 'deleted' !== $snapshot['status'] || ! $taxonomy || ! current_user_can( 'manage_options' ) || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-audit__restore">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
			<button type="submit" class="button button-small"><?php esc_html_e( 'Restore this term', 'taxonomy-csv-import-export' ); ?></button>
		</form>
		<?php
	}

	/** Restore a deleted term from the audit table. */
	public static function handle_restore(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$token    = isset( $_POST['token'] ) && is_scalar( $_POST['token'] ) ? sanitize_key( wp_unslash( (string) $_POST['token'] ) ) : '';
		$snapshot = self::load( $token );
		$taxonomy = $snapshot ? get_taxonomy( (string) $snapshot['taxonomy'] ) : null;
		if ( $snapshot && ( ! $taxonomy || ! $taxonomy->public || ! current_user_can( $taxonomy->cap->manage_terms ) || ! current_user_can( $taxonomy->cap->edit_terms ) ) ) {
			wp_die( esc_html__( 'You cannot manage this term.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}

		$result = $snapshot ? self::restore( $token ) : array( 'status' => 'unavailable' );
		$args   = array();
		if ( 'ok' === $result['status'] ) {
			TermAuditLog::record(
				array(
					'action'      => 'restore',
					'taxonomy'    => $result['taxonomy'],
					'term_id'     => $result['term_id'],
					'old_term_id' => $result['old_id'],
					'name'        => $result['name'],
					'items'       => $result['items'],
					'skipped'     => $result['skipped'],
					'children'    => $result['children'],
				)
			);
			$args = array(
				'restored_items'    => $result['items'],
				'restored_skipped'  => $result['skipped'],
				'restored_children' => $result['children'],
			);
		}

		$notice = 'ok' === $result['status'] ? 'term_restored' : 'restore_' . $result['status'];
		wp_safe_redirect( add_query_arg( $args, Menu::terms_return_url( array(), $notice ) ) );
		exit;
	}
}
