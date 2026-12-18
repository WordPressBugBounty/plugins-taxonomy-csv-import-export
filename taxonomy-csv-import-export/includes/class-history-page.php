<?php
/**
 * One History page for every term operation, with filters, CSV export and undo.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the shared audit log (edits, moves, deletes, restores, merges, cleanups,
 * import undos). It shows what each entry can do next: undo here, restore from
 * its snapshot, or undo on its own page.
 */
final class HistoryPage {

	public const PAGE = 'taxonomy-csv-import-export-history';

	private const PER_PAGE    = 25;
	private const UNDO_ACTION = 'taxocsie_history_undo';
	private const CSV_ACTION  = 'taxocsie_history_export';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 19 );
		add_action( 'admin_post_' . self::UNDO_ACTION, array( __CLASS__, 'handle_undo' ) );
		add_action( 'admin_post_' . self::CSV_ACTION, array( __CLASS__, 'handle_export' ) );
	}

	public static function add_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'History', 'taxonomy-csv-import-export' ),
			__( 'History', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Filters taken from the request, already sanitized.
	 *
	 * @param array<string, mixed> $source Request values.
	 * @return array{action: string, taxonomy: string, s: string, paged: int}
	 */
	private static function filters( array $source ): array {
		return array(
			'action'   => isset( $source['entry_action'] ) && is_scalar( $source['entry_action'] ) ? sanitize_key( (string) $source['entry_action'] ) : '',
			'taxonomy' => isset( $source['taxonomy'] ) && is_scalar( $source['taxonomy'] ) ? sanitize_key( (string) $source['taxonomy'] ) : '',
			's'        => isset( $source['s'] ) && is_scalar( $source['s'] ) ? sanitize_text_field( (string) $source['s'] ) : '',
			'paged'    => isset( $source['paged'] ) && is_scalar( $source['paged'] ) ? max( 1, absint( $source['paged'] ) ) : 1,
		);
	}

	/**
	 * Visible entries that match the filters.
	 *
	 * @param array{action: string, taxonomy: string, s: string, paged: int} $filters Filters.
	 * @return array<int, array{0: array<string, mixed>, 1: \WP_Taxonomy|false}>
	 */
	private static function matching( array $filters ): array {
		$rows = array();
		foreach ( TermAuditLog::visible() as $row ) {
			list( $entry ) = $row;
			if ( '' !== $filters['action'] && ( $entry['action'] ?? '' ) !== $filters['action'] ) {
				continue;
			}
			if ( '' !== $filters['taxonomy'] && ( $entry['taxonomy'] ?? '' ) !== $filters['taxonomy'] ) {
				continue;
			}
			if ( '' !== $filters['s'] ) {
				$haystack = (string) ( $entry['name'] ?? '' ) . ' ' . implode( ' ', array_map( 'strval', (array) ( $entry['names'] ?? array() ) ) ) . ' ' . (string) ( $entry['source_name'] ?? '' );
				if ( false === mb_stripos( $haystack, $filters['s'] ) ) {
					continue;
				}
			}
			$rows[] = $row;
		}
		return $rows;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot access this page.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$filters = self::filters( $_GET );
		$all     = TermAuditLog::visible();
		$rows    = self::matching( $filters );
		$total   = count( $rows );
		$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged   = min( $filters['paged'], $pages );
		$slice   = array_slice( $rows, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$labels  = TermAuditLog::labels();
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		$taxonomies = array();
		foreach ( $all as $row ) {
			$slug = (string) ( $row[0]['taxonomy'] ?? '' );
			if ( '' !== $slug ) {
				$taxonomies[ $slug ] = $row[1] ? $row[1]->labels->singular_name : $slug;
			}
		}
		asort( $taxonomies );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only result codes.
		$result = isset( $_GET['undo_result'] ) ? sanitize_key( wp_unslash( $_GET['undo_result'] ) ) : '';
		$detail = isset( $_GET['undo_message'] ) ? sanitize_text_field( wp_unslash( $_GET['undo_message'] ) ) : '';
		// phpcs:enable
		$base = admin_url( 'admin.php' );
		?>
		<div class="wrap taxocsie-ui">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'History', 'taxonomy-csv-import-export' ),
					'description' => __( 'What changed, who did it, and what you can undo.', 'taxonomy-csv-import-export' ),
					'actions'     => static function () use ( $filters ) {
						?>
						<a class="button" href="<?php echo esc_url( self::export_url( $filters ) ); ?>"><?php esc_html_e( 'Download CSV', 'taxonomy-csv-import-export' ); ?></a>
						<?php
					},
				)
			);
			?>

			<?php if ( 'ok' === $result ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'The change was undone.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php elseif ( '' !== $result ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( '' !== $detail ? $detail : __( 'Nothing was undone.', 'taxonomy-csv-import-export' ) ); ?></p></div>
			<?php endif; ?>

			<section class="taxocsie-ui-card">
			<form method="get" action="<?php echo esc_url( $base ); ?>" class="taxocsie-ui-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<div class="taxocsie-ui-field">
					<label for="taxocsie-history-action"><?php esc_html_e( 'Action', 'taxonomy-csv-import-export' ); ?></label>
					<select name="entry_action" id="taxocsie-history-action">
						<option value=""><?php esc_html_e( 'All actions', 'taxonomy-csv-import-export' ); ?></option>
						<?php foreach ( $labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['action'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="taxocsie-ui-field">
					<label for="taxocsie-history-taxonomy"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></label>
					<select name="taxonomy" id="taxocsie-history-taxonomy">
						<option value=""><?php esc_html_e( 'All taxonomies', 'taxonomy-csv-import-export' ); ?></option>
						<?php foreach ( $taxonomies as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $filters['taxonomy'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="taxocsie-ui-field">
					<label for="taxocsie-history-search"><?php esc_html_e( 'Search term name', 'taxonomy-csv-import-export' ); ?></label>
					<input type="search" name="s" id="taxocsie-history-search" value="<?php echo esc_attr( $filters['s'] ); ?>">
				</div>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'taxonomy-csv-import-export' ); ?></button>
				<?php if ( $filters['action'] || $filters['taxonomy'] || $filters['s'] ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'page', self::PAGE, $base ) ); ?>"><?php esc_html_e( 'Clear', 'taxonomy-csv-import-export' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( ! $slice ) : ?>
				<p class="taxocsie-ui-empty"><?php echo esc_html( $all ? __( 'No entries match these filters.', 'taxonomy-csv-import-export' ) : __( 'Nothing has been recorded yet.', 'taxonomy-csv-import-export' ) ); ?></p>
			<?php else : ?>
				<div class="taxocsie-audit__scroll taxocsie-audit taxocsie-audit--flush">
				<table class="widefat">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'User', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Action', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Term', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Details', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Recovery', 'taxonomy-csv-import-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $slice as $row ) :
						list( $entry, $taxonomy ) = $row;
						$action                   = (string) ( $entry['action'] ?? '' );
						$user                     = get_userdata( (int) ( $entry['user'] ?? 0 ) );
						$tax                      = $taxonomy ? $taxonomy->labels->singular_name : (string) ( $entry['taxonomy'] ?? '' );
						$multi                    = in_array( $action, array( 'bulk_edit', 'cleanup', 'cleanup_restore', 'import_undo' ), true ) || ( 'undo' === $action && (int) ( $entry['count'] ?? 0 ) > 1 );
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'When', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( wp_date( $format, (int) ( $entry['time'] ?? 0 ) ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'User', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $user ? $user->display_name : sprintf( /* translators: %d: user ID. */ __( 'User #%d', 'taxonomy-csv-import-export' ), (int) ( $entry['user'] ?? 0 ) ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Action', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $labels[ $action ] ?? ucfirst( str_replace( '_', ' ', $action ) ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Term', 'taxonomy-csv-import-export' ); ?>">
							<?php if ( $multi ) : ?>
								<strong><?php echo esc_html( sprintf( /* translators: %s: number of terms. */ _n( '%s term', '%s terms', (int) ( $entry['count'] ?? 0 ), 'taxonomy-csv-import-export' ), number_format_i18n( (int) ( $entry['count'] ?? 0 ) ) ) ); ?></strong>
								<span class="description"><?php echo esc_html( $tax ); ?></span>
							<?php else : ?>
								<strong><?php echo esc_html( (string) ( $entry['name'] ?? '' ) ); ?></strong>
								<span class="description"><?php echo esc_html( $tax ); ?> · #<?php echo esc_html( (string) (int) ( $entry['term_id'] ?? 0 ) ); ?></span>
							<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Details', 'taxonomy-csv-import-export' ); ?>"><?php TermAuditLog::render_details( $action, $entry ); ?></td>
							<td data-label="<?php esc_attr_e( 'Recovery', 'taxonomy-csv-import-export' ); ?>"><?php self::render_recovery( $action, $entry ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										'paged',
										'%#%',
										add_query_arg(
											array_filter(
												array(
													'page' => self::PAGE,
													'entry_action' => $filters['action'],
													'taxonomy' => $filters['taxonomy'],
													's'    => $filters['s'],
												)
											),
											$base
										)
									),
									'format'    => '',
									'current'   => $paged,
									'total'     => $pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div></div>
				<?php endif; ?>
				<p class="taxocsie-ui-hint"><?php echo esc_html( sprintf( /* translators: %s: number of entries. */ _n( '%s entry. The newest 200 are kept.', '%s entries. The newest 200 are kept.', $total, 'taxonomy-csv-import-export' ), number_format_i18n( $total ) ) ); ?></p>
			<?php endif; ?>
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'Edits and moves can be undone here while nothing has changed them again; a deleted term can be restored from its snapshot; merges, unused-term cleanups and imports are undone on their own pages.', 'taxonomy-csv-import-export' ); ?></p>
			</section>
		</div>
		<?php
	}

	/** What can be done next with one entry. */
	private static function render_recovery( string $action, array $entry ): void {
		if ( ! empty( $entry['undone'] ) ) {
			echo esc_html( sprintf( /* translators: %s: date and time. */ __( 'Undone %s', 'taxonomy-csv-import-export' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['undone'] ) ) );
			return;
		}
		if ( in_array( $action, array( 'edit', 'bulk_edit', 'move' ), true ) ) {
			$reason = HistoryUndo::blocked_reason( $entry );
			if ( '' !== $reason ) {
				?>
				<span class="description"><?php echo esc_html( sprintf( /* translators: %s: reason. */ __( 'Record only. %s', 'taxonomy-csv-import-export' ), $reason ) ); ?></span>
				<?php
				return;
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::UNDO_ACTION ); ?>">
				<input type="hidden" name="entry_id" value="<?php echo esc_attr( (string) $entry['entry_id'] ); ?>">
				<?php wp_nonce_field( self::UNDO_ACTION . '_' . $entry['entry_id'] ); ?>
				<button type="submit" class="button button-small"><?php esc_html_e( 'Undo', 'taxonomy-csv-import-export' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'Works only if nothing has changed these terms since.', 'taxonomy-csv-import-export' ); ?></p>
			<?php
			return;
		}
		if ( 'delete' === $action ) {
			esc_html_e( 'Restore from the button in Details, while the snapshot is kept.', 'taxonomy-csv-import-export' );
			return;
		}
		if ( 'merge' === $action ) {
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=taxonomy-csv-import-export-duplicates' ) ); ?>"><?php esc_html_e( 'Undo on Duplicate Terms', 'taxonomy-csv-import-export' ); ?></a>
			<?php
			return;
		}
		if ( 'cleanup' === $action ) {
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=taxonomy-csv-import-export-unused' ) ); ?>"><?php esc_html_e( 'Restore on Unused Terms', 'taxonomy-csv-import-export' ); ?></a>
			<?php
			return;
		}
		echo '&mdash;';
	}

	/** Download link for the current filters. */
	private static function export_url( array $filters ): string {
		return wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action'       => self::CSV_ACTION,
						'entry_action' => $filters['action'],
						'taxonomy'     => $filters['taxonomy'],
						's'            => $filters['s'],
					)
				),
				admin_url( 'admin-post.php' )
			),
			self::CSV_ACTION
		);
	}

	public static function handle_undo(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		$entry_id = isset( $_POST['entry_id'] ) && is_scalar( $_POST['entry_id'] ) ? sanitize_key( wp_unslash( $_POST['entry_id'] ) ) : '';
		check_admin_referer( self::UNDO_ACTION . '_' . $entry_id );

		$result = HistoryUndo::undo( $entry_id );
		$args   = array( 'page' => self::PAGE );
		if ( is_wp_error( $result ) ) {
			$args['undo_result']  = $result->get_error_code();
			$args['undo_message'] = rawurlencode( wp_strip_all_tags( $result->get_error_message() ) );
		} else {
			$args['undo_result'] = 'ok';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** One plain-text sentence about an entry, for the CSV. */
	public static function summary( array $entry ): string {
		$parts = array();
		switch ( (string) ( $entry['action'] ?? '' ) ) {
			case 'edit':
			case 'undo':
				foreach ( (array) ( $entry['changes'] ?? array() ) as $field => $pair ) {
					if ( is_array( $pair ) && 2 === count( $pair ) ) {
						$parts[] = $field . ': ' . $pair[0] . ' -> ' . $pair[1];
					}
				}
				break;
			case 'bulk_edit':
				foreach ( (array) ( $entry['terms'] ?? array() ) as $term ) {
					foreach ( (array) ( $term['changes'] ?? array() ) as $field => $pair ) {
						if ( is_array( $pair ) && 2 === count( $pair ) ) {
							$parts[] = '#' . (int) ( $term['id'] ?? 0 ) . ' ' . $field . ': ' . $pair[0] . ' -> ' . $pair[1];
						}
					}
				}
				break;
			case 'move':
				$parts[] = 'parent: ' . ( '' !== (string) ( $entry['from_name'] ?? '' ) ? $entry['from_name'] : '(top level)' ) . ' -> ' . ( '' !== (string) ( $entry['to_name'] ?? '' ) ? $entry['to_name'] : '(top level)' );
				break;
			case 'delete':
				$parts[] = (int) ( $entry['relationships'] ?? 0 ) . ' items, ' . (int) ( $entry['children'] ?? 0 ) . ' child terms';
				break;
			case 'merge':
			case 'merge_undo':
				$parts[] = 'source: ' . (string) ( $entry['source_name'] ?? '' ) . ', items: ' . (int) ( $entry['items'] ?? 0 );
				break;
			case 'cleanup':
			case 'cleanup_restore':
			case 'import_undo':
				$parts[] = implode( '; ', array_map( 'strval', (array) ( $entry['names'] ?? array() ) ) );
				break;
		}
		if ( ! empty( $entry['url_old'] ) && ! empty( $entry['url_new'] ) ) {
			$parts[] = 'url: ' . $entry['url_old'] . ' -> ' . $entry['url_new'];
		}
		return implode( ' | ', $parts );
	}

	/** A cell that a spreadsheet will not run as a formula. */
	public static function cell( string $value ): string {
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	public static function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$rows   = self::matching( self::filters( $_GET ) );
		$labels = TermAuditLog::labels();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="term-history-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array( 'time', 'user', 'action', 'taxonomy', 'term_id', 'term', 'details', 'undone', 'entry_id' ) );
		foreach ( $rows as $row ) {
			list( $entry ) = $row;
			$user          = get_userdata( (int) ( $entry['user'] ?? 0 ) );
			fputcsv(
				$out,
				array(
					gmdate( 'Y-m-d H:i:s', (int) ( $entry['time'] ?? 0 ) ),
					self::cell( $user ? $user->user_login : 'user-' . (int) ( $entry['user'] ?? 0 ) ),
					self::cell( $labels[ $entry['action'] ?? '' ] ?? (string) ( $entry['action'] ?? '' ) ),
					self::cell( (string) ( $entry['taxonomy'] ?? '' ) ),
					(int) ( $entry['term_id'] ?? 0 ),
					self::cell( (string) ( $entry['name'] ?? '' ) ),
					self::cell( self::summary( $entry ) ),
					! empty( $entry['undone'] ) ? gmdate( 'Y-m-d H:i:s', (int) $entry['undone'] ) : '',
					(string) ( $entry['entry_id'] ?? '' ),
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
