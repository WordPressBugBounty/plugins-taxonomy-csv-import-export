<?php
/**
 * Impact review and confirmation before taxonomy terms are deleted.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deleting a term never happens from the terms list directly. The list opens
 * this review, which shows the impact; only its own nonce-checked form deletes.
 */
final class TermDeleteReview {

	/** Terms that can be reviewed and deleted in one request. */
	public const MAX_TERMS = 50;

	private const ACTION     = 'taxocsie_confirm_delete_terms';
	private const LIST_KEYS  = array( 'list_taxonomy', 'list_search', 'list_paged', 'list_per_page' );
	private const CONFIRM_TO = 'DELETE';

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_confirm' ) );
	}

	/**
	 * URL of the review screen. Opening it changes nothing.
	 *
	 * @param int[]                $term_ids Terms to review.
	 * @param array<string, mixed> $source   Request data holding the list_* context (taxonomy, search, page).
	 * @param string               $notice   Optional message key for the review screen.
	 */
	public static function review_url( array $term_ids, array $source = array(), string $notice = '' ): string {
		$args = array(
			'page'            => TAXOCSIE_PLUGIN_SLUG . '-all-terms',
			'taxocsie_review' => 'delete',
			'term_ids'        => implode( ',', array_map( 'absint', $term_ids ) ),
		);
		foreach ( self::LIST_KEYS as $key ) {
			if ( isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) && '' !== (string) $source[ $key ] ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( (string) $source[ $key ] ) );
			}
		}
		if ( '' !== $notice ) {
			$args['review_notice'] = sanitize_key( $notice );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Accept IDs as an array or a comma-separated string; reject anything else.
	 *
	 * @param mixed $raw Unslashed request value.
	 * @return int[]
	 */
	private static function parse_ids( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_scalar( $value ) || ! ctype_digit( trim( (string) $value ) ) ) {
				return array();
			}
			$ids[] = absint( $value );
		}
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids || in_array( 0, $ids, true ) || count( $ids ) > self::MAX_TERMS ) {
			return array();
		}

		return $ids;
	}

	/**
	 * Existing terms the current user may delete. Missing terms are skipped;
	 * a term the user may not delete stops the request.
	 *
	 * @param int[] $ids Term IDs.
	 * @return \WP_Term[]
	 */
	private static function load_terms( array $ids ): array {
		$terms = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$taxonomy = get_taxonomy( $term->taxonomy );
			if ( ! $taxonomy || ! $taxonomy->public || ! current_user_can( $taxonomy->cap->delete_terms ) ) {
				wp_die( esc_html__( 'You cannot delete one or more selected terms.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
			}
			$terms[] = $term;
		}

		return $terms;
	}

	/** Back to the terms list with the list's own filters and page. */
	private static function list_url( array $source, string $notice = '' ): string {
		$url = Menu::terms_return_url( $source, $notice );

		return '' === $notice ? remove_query_arg( 'taxocsie_notice', $url ) : $url;
	}

	/**
	 * Show the impact of deleting the requested terms.
	 *
	 * Read-only: the confirm form below posts to {@see self::handle_confirm()}.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only review; IDs are validated by parse_ids() and nothing is changed without the nonce-checked confirm form.
		$ids    = self::parse_ids( isset( $_GET['term_ids'] ) ? wp_unslash( $_GET['term_ids'] ) : array() );
		$notice = isset( $_GET['review_notice'] ) ? sanitize_key( wp_unslash( $_GET['review_notice'] ) ) : '';
		$source = $_GET; // Still slashed: review_url() and Menu::terms_return_url() unslash each value once.
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$terms    = self::load_terms( $ids );
		$back_url = self::list_url( $source );
		$skipped  = count( $ids ) - count( $terms );
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-delete-review">
			<?php
			AdminPage::header(
				array(
					'title'       => _n( 'Review before deleting this term', 'Review before deleting these terms', max( 1, count( $terms ) ), 'taxonomy-csv-import-export' ),
					'description' => $terms ? __( 'Nothing has been deleted yet. Check what each deletion changes, then confirm at the bottom of this page.', 'taxonomy-csv-import-export' ) : '',
					'actions'     => static function () use ( $back_url ) {
						?>
						<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to terms', 'taxonomy-csv-import-export' ); ?></a>
						<?php
					},
				)
			);
			?>
		<?php
		if ( ! $terms ) {
			?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The selected terms no longer exist, or no terms were selected.', 'taxonomy-csv-import-export' ); ?></p></div>
		</div>
			<?php
			return;
		}
		?>
		<?php if ( 'changed' === $notice ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Content or child terms changed after you opened this review, so nothing was deleted. Check the numbers below and confirm again.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php elseif ( 'confirm' === $notice ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'Type DELETE in the box to confirm. Nothing was deleted.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $skipped > 0 ) : ?>
			<div class="notice notice-info inline"><p><?php echo esc_html( sprintf( /* translators: %d: number of terms. */ _n( '%d selected term no longer exists and was skipped.', '%d selected terms no longer exist and were skipped.', $skipped, 'taxonomy-csv-import-export' ), $skipped ) ); ?></p></div>
		<?php endif; ?>
		<?php

		$deletable      = array();
		$total_content  = 0;
		$total_children = 0;
		foreach ( $terms as $term ) {
			$impact = TermImpact::analyze( $term );
			self::render_card( $term, $impact );
			if ( ! $impact['is_default'] ) {
				$deletable[ $term->term_id ] = $impact;
				$total_content              += $impact['relationships'];
				$total_children             += $impact['children'];
			}
		}

		if ( ! $deletable ) {
			?>
		</div>
			<?php
			return;
		}

		$needs_typing = $total_content > 0 || $total_children > 0;
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-ui-bar">
		<?php if ( count( $deletable ) > 1 ) : ?>
				<span class="taxocsie-ui-bar__note"><?php echo esc_html( sprintf( /* translators: 1: number of terms, 2: content assignments removed, 3: child terms moved. */ __( 'In total: %1$s terms deleted, %2$s content assignments removed, %3$s child terms moved up.', 'taxonomy-csv-import-export' ), number_format_i18n( count( $deletable ) ), number_format_i18n( $total_content ), number_format_i18n( $total_children ) ) ); ?></span>
		<?php endif; ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php foreach ( $deletable as $term_id => $impact ) : ?>
					<input type="hidden" name="terms[<?php echo esc_attr( (string) $term_id ); ?>][r]" value="<?php echo esc_attr( (string) $impact['relationships'] ); ?>">
					<input type="hidden" name="terms[<?php echo esc_attr( (string) $term_id ); ?>][c]" value="<?php echo esc_attr( (string) $impact['children'] ); ?>">
				<?php endforeach; ?>
				<?php foreach ( self::LIST_KEYS as $key ) : ?>
					<?php if ( isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) && '' !== (string) $source[ $key ] ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( sanitize_text_field( wp_unslash( (string) $source[ $key ] ) ) ); ?>">
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( $needs_typing ) : ?>
					<div class="taxocsie-ui-field taxocsie-ui-confirm">
						<label for="taxocsie-delete-confirmation"><?php echo esc_html( sprintf( /* translators: %s: the word to type. */ __( 'Type %s to confirm:', 'taxonomy-csv-import-export' ), self::CONFIRM_TO ) ); ?></label>
						<input id="taxocsie-delete-confirmation" name="confirmation" type="text" required pattern="<?php echo esc_attr( self::CONFIRM_TO ); ?>" autocomplete="off">
					</div>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></a>
				<button type="submit" class="button button-primary taxocsie-delete-review__confirm"><?php echo esc_html( sprintf( /* translators: %s: number of terms. */ _n( 'Delete %s term', 'Delete %s terms', count( $deletable ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $deletable ) ) ) ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * One term's impact.
	 *
	 * @param \WP_Term             $term   Term under review.
	 * @param array<string, mixed> $impact Result of TermImpact::analyze().
	 */
	private static function render_card( \WP_Term $term, array $impact ): void {
		$taxonomy = get_taxonomy( $term->taxonomy );
		$singular = $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy;
		$total    = (int) $impact['relationships'];
		?>
		<section class="taxocsie-ui-card taxocsie-delete-review__card">
			<h2>
				<?php echo esc_html( $term->name ); ?>
				<span class="taxocsie-all-terms__badge"><?php echo esc_html( $singular ); ?></span>
				<code><?php echo esc_html( $term->slug ); ?></code>
			</h2>
		<?php if ( $impact['is_default'] ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: %s: taxonomy name, such as Category. */ __( 'This is the default %s. WordPress does not allow deleting it. Choose another default first, then delete this term.', 'taxonomy-csv-import-export' ), $singular ) ); ?></p></div>
		</section>
			<?php
			return;
		endif;
		?>
			<ul class="taxocsie-delete-review__facts">
				<li>
		<?php if ( 0 === $total ) : ?>
					<?php esc_html_e( 'No content uses this term.', 'taxonomy-csv-import-export' ); ?>
		<?php else : ?>
					<strong><?php echo esc_html( sprintf( /* translators: %s: number of content items. */ _n( '%s item uses this term and will lose it.', '%s items use this term and will lose it.', $total, 'taxonomy-csv-import-export' ), number_format_i18n( $total ) ) ); ?></strong>
					<ul>
			<?php foreach ( $impact['post_types'] as $type ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: 1: content type, 2: total items, 3: published items. */ __( '%1$s: %2$s (%3$s published)', 'taxonomy-csv-import-export' ), $type['label'], number_format_i18n( $type['total'] ), number_format_i18n( $type['published'] ) ) ); ?></li>
			<?php endforeach; ?>
			<?php if ( $impact['other_objects'] > 0 ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: number of other items. */ __( 'Other items: %s', 'taxonomy-csv-import-export' ), number_format_i18n( $impact['other_objects'] ) ) ); ?></li>
			<?php endif; ?>
					</ul>
		<?php endif; ?>
				</li>
		<?php if ( $impact['orphaned'] > 0 ) : ?>
				<li>
			<?php
			if ( $impact['default_term'] ) {
				echo esc_html(
					sprintf(
						/* translators: 1: number of items, 2: taxonomy name, 3: default term name. */
						_n( '%1$s of these items has no other %2$s. WordPress will assign it the default term "%3$s".', '%1$s of these items have no other %2$s. WordPress will assign them the default term "%3$s".', $impact['orphaned'], 'taxonomy-csv-import-export' ),
						number_format_i18n( $impact['orphaned'] ),
						$singular,
						$impact['default_term']['name']
					)
				);
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: number of items, 2: taxonomy name. */
						_n( '%1$s of these items has no other %2$s and will be left without one.', '%1$s of these items have no other %2$s and will be left without one.', $impact['orphaned'], 'taxonomy-csv-import-export' ),
						number_format_i18n( $impact['orphaned'] ),
						$singular
					)
				);
			}
			?>
				</li>
		<?php endif; ?>
		<?php if ( is_taxonomy_hierarchical( $term->taxonomy ) ) : ?>
				<li>
			<?php if ( 0 === $impact['children'] ) : ?>
					<?php esc_html_e( 'No child terms.', 'taxonomy-csv-import-export' ); ?>
			<?php else : ?>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: direct child terms, 2: all descendant terms. */
							_n( '%1$s direct child term (%2$s in all) will move up one level', '%1$s direct child terms (%2$s in all) will move up one level', $impact['children'], 'taxonomy-csv-import-export' ),
							number_format_i18n( $impact['children'] ),
							number_format_i18n( $impact['descendants'] )
						)
					);
					echo ' ';
					echo esc_html(
						$impact['new_parent']
							? sprintf( /* translators: %s: parent term name. */ __( 'under "%s".', 'taxonomy-csv-import-export' ), $impact['new_parent']['name'] )
							: __( 'and become top-level terms.', 'taxonomy-csv-import-export' )
					);
					echo ' ';
					esc_html_e( 'Their archive URLs may change because their parent changes.', 'taxonomy-csv-import-export' );
					if ( ! empty( $impact['child_names'] ) ) {
						echo ' ';
						echo esc_html( sprintf( /* translators: %s: child term names. */ __( 'Children: %s', 'taxonomy-csv-import-export' ), implode( ', ', $impact['child_names'] ) . ( $impact['children'] > count( $impact['child_names'] ) ? '…' : '' ) ) );
					}
					?>
			<?php endif; ?>
				</li>
		<?php endif; ?>
		<?php if ( $impact['meta_keys'] > 0 ) : ?>
				<li><?php echo esc_html( sprintf( /* translators: %s: number of saved term fields. */ _n( '%s saved term field (such as an image or custom link) will be deleted.', '%s saved term fields (such as images or custom links) will be deleted.', $impact['meta_keys'], 'taxonomy-csv-import-export' ), number_format_i18n( $impact['meta_keys'] ) ) ); ?>
				<?php
				if ( ! empty( $impact['meta_sources'] ) ) {
					$parts = array();
					foreach ( $impact['meta_sources'] as $source => $count ) {
						$parts[] = $source . ' (' . $count . ')';
					}
					echo esc_html( ' ' . sprintf( /* translators: %s: plugin names with field counts. */ __( 'Likely from: %s.', 'taxonomy-csv-import-export' ), implode( ', ', $parts ) ) );
				}
				?>
				</li>
		<?php endif; ?>
		<?php if ( TermSnapshot::can_snapshot( $impact ) ) : ?>
				<li><?php esc_html_e( 'A snapshot is saved first. You can restore the term, its content assignments and its child terms from "Recent term changes" below the list. The restored term gets a new ID, and only the most recent snapshots are kept.', 'taxonomy-csv-import-export' ); ?></li>
		<?php else : ?>
				<li><strong><?php echo esc_html( sprintf( /* translators: 1: item limit, 2: child term limit. */ __( 'This term is too large to snapshot (more than %1$s items or %2$s child terms), so it cannot be restored after deletion.', 'taxonomy-csv-import-export' ), number_format_i18n( TermSnapshot::OBJECT_LIMIT ), number_format_i18n( TermSnapshot::CHILD_LIMIT ) ) ); ?></strong></li>
		<?php endif; ?>
		<?php if ( '' !== $impact['archive_url'] ) : ?>
				<li><?php esc_html_e( 'Its archive page will return a 404 error:', 'taxonomy-csv-import-export' ); ?> <code><?php echo esc_html( $impact['archive_url'] ); ?></code> <?php esc_html_e( 'Term Redirects covers edited and merged terms, not deleted ones.', 'taxonomy-csv-import-export' ); ?></li>
		<?php endif; ?>
			</ul>
		<?php if ( $impact['sample'] ) : ?>
			<details class="taxocsie-delete-review__sample">
				<summary><?php echo esc_html( sprintf( /* translators: 1: examples shown, 2: total items. */ __( 'Show examples (%1$s of %2$s)', 'taxonomy-csv-import-export' ), number_format_i18n( count( $impact['sample'] ) ), number_format_i18n( $total ) ) ); ?></summary>
				<ul>
			<?php foreach ( $impact['sample'] as $item ) : ?>
					<?php $status = get_post_status_object( $item['status'] ); ?>
					<li>
				<?php if ( '' !== $item['edit_url'] ) : ?>
						<a href="<?php echo esc_url( $item['edit_url'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
				<?php else : ?>
						<?php echo esc_html( $item['title'] ); ?>
				<?php endif; ?>
						<span class="description">&mdash; <?php echo esc_html( $item['type'] ); ?> · <?php echo esc_html( $status ? $status->label : $item['status'] ); ?></span>
					</li>
			<?php endforeach; ?>
				</ul>
			</details>
		<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Delete the reviewed terms after checking nothing changed since the review.
	 */
	public static function handle_confirm(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys are validated by parse_ids(); each value is cast to int below.
		$expected = isset( $_POST['terms'] ) && is_array( $_POST['terms'] ) ? wp_unslash( $_POST['terms'] ) : array();
		$ids      = self::parse_ids( array_keys( $expected ) );
		if ( ! $ids ) {
			self::redirect( Menu::terms_return_url( $_POST, 'bulk_error' ) );
		}

		$terms = self::load_terms( $ids );
		if ( ! $terms ) {
			self::redirect( Menu::terms_return_url( $_POST, count( $ids ) > 1 ? 'bulk_partial' : 'delete_error' ) );
		}

		// Compare with what the user saw; anything that moved needs a fresh review.
		$impacts        = array();
		$changed        = count( $terms ) !== count( $ids );
		$total_content  = 0;
		$total_children = 0;
		foreach ( $terms as $term ) {
			$impact = TermImpact::analyze( $term );
			$seen   = isset( $expected[ $term->term_id ] ) && is_array( $expected[ $term->term_id ] ) ? $expected[ $term->term_id ] : array();
			if ( ! isset( $seen['r'], $seen['c'] ) || (int) $seen['r'] !== $impact['relationships'] || (int) $seen['c'] !== $impact['children'] ) {
				$changed = true;
			}
			$impacts[ $term->term_id ] = $impact;
			$total_content            += $impact['relationships'];
			$total_children           += $impact['children'];
		}
		$found_ids = array_map(
			static function ( \WP_Term $term ): int {
				return (int) $term->term_id;
			},
			$terms
		);
		if ( $changed ) {
			self::redirect( self::review_url( $found_ids, $_POST, 'changed' ) );
		}

		$typed = isset( $_POST['confirmation'] ) && is_scalar( $_POST['confirmation'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['confirmation'] ) ) : '';
		if ( ( $total_content > 0 || $total_children > 0 ) && self::CONFIRM_TO !== $typed ) {
			self::redirect( self::review_url( $found_ids, $_POST, 'confirm' ) );
		}

		$deleted = 0;
		foreach ( $terms as $term ) {
			$impact  = $impacts[ $term->term_id ];
			$objects = TermImpact::affected_object_ids( $term );

			// A term small enough to snapshot is only deleted once its snapshot is saved, so the review's promise of a restore holds.
			$token    = '';
			$snapshot = TermSnapshot::capture( $term, $impact );
			if ( $snapshot ) {
				$token = TermSnapshot::save( $snapshot );
				if ( '' === $token ) {
					continue;
				}
			}

			// wp_delete_term() returns true on success; 0 for the default term, false or WP_Error otherwise.
			if ( true !== wp_delete_term( $term->term_id, $term->taxonomy ) ) {
				if ( '' !== $token ) {
					TermSnapshot::discard( $token );
				}
				continue;
			}
			++$deleted;
			if ( '' !== $token ) {
				TermSnapshot::mark( $token, 'deleted' );
			}
			TermAuditLog::record(
				array(
					'action'            => 'delete',
					'snapshot'          => $token,
					'taxonomy'          => $impact['taxonomy'],
					'term_id'           => $impact['term_id'],
					'name'              => $impact['name'],
					'slug'              => $impact['slug'],
					'parent'            => $impact['new_parent'] ? $impact['new_parent']['id'] : 0,
					'relationships'     => $impact['relationships'],
					'children'          => $impact['children'],
					'child_ids'         => $impact['child_ids'],
					'object_ids'        => $objects['ids'],
					'objects_truncated' => $objects['truncated'],
					'bulk'              => count( $terms ) > 1,
				)
			);
		}

		if ( 1 === count( $terms ) ) {
			$notice = $deleted ? 'deleted' : 'delete_error';
			self::redirect( Menu::terms_return_url( $_POST, $notice ) );
		}
		$url = Menu::terms_return_url( $_POST, count( $terms ) === $deleted ? 'bulk_deleted' : 'bulk_partial' );
		self::redirect(
			add_query_arg(
				array(
					'deleted_count'   => $deleted,
					'requested_count' => count( $terms ),
				),
				$url
			)
		);
	}

	private static function redirect( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}
}
