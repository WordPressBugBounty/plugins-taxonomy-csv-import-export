<?php
/**
 * Review step for term edits that change archive URLs.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves an edit directly when no archive URL changes. When the slug change
 * would move the term (and possibly its children) to new URLs, or clashes with
 * another term, the edit waits on a review screen until the user confirms.
 */
final class TermEditReview {

	private const ACTION    = 'taxocsie_confirm_edit_term';
	private const PENDING   = 'taxocsie_edit_review_';
	private const LIST_KEYS = array( 'list_taxonomy', 'list_search', 'list_paged', 'list_per_page' );

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_confirm' ) );
	}

	/**
	 * Save the edit or send the user to the review screen.
	 *
	 * @param \WP_Term             $term   Term as saved now.
	 * @param array<string,string> $change Proposed name, slug and description (plain text).
	 * @param array<string, mixed> $source Request data holding the slashed list_* context.
	 * @return string URL to redirect to.
	 */
	public static function submit( \WP_Term $term, array $change, array $source ): string {
		$analysis = $change['slug'] !== $term->slug ? TermUrlImpact::analyze( $term, $change['slug'] ) : null;

		if ( $analysis && ( $analysis['urls_change'] || $analysis['conflict'] ) ) {
			$list = array();
			foreach ( self::LIST_KEYS as $key ) {
				if ( isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ) {
					$list[ $key ] = (string) $source[ $key ];
				}
			}
			$token = str_replace( '-', '', wp_generate_uuid4() );
			set_transient(
				self::PENDING . $token,
				array(
					'user'    => get_current_user_id(),
					'term_id' => (int) $term->term_id,
					'change'  => $change,
					'list'    => $list,
				),
				30 * MINUTE_IN_SECONDS
			);

			return self::review_url( $token );
		}

		$result = self::apply( $term, $change, $analysis );

		return Menu::terms_return_url( $source, is_wp_error( $result ) ? 'update_error' : 'updated' );
	}

	/**
	 * Write the change and record it in the audit log.
	 *
	 * @param \WP_Term                  $term     Term before the change.
	 * @param array<string,string>      $change   Proposed name, slug and description (plain text).
	 * @param array<string, mixed>|null $analysis Result of TermUrlImpact::analyze() for the slug change, if one was made.
	 * @return array<string, int>|\WP_Error
	 */
	public static function apply( \WP_Term $term, array $change, ?array $analysis = null ) {
		$result = wp_update_term(
			$term->term_id,
			$term->taxonomy,
			array(
				'name'        => $change['name'],
				'slug'        => $change['slug'],
				'description' => $change['description'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$before  = array(
			'name'        => Helper::term_text( $term->name ),
			'slug'        => $term->slug,
			'description' => Helper::term_text( $term->description ),
		);
		$changes = array();
		foreach ( $before as $field => $old ) {
			if ( $old !== $change[ $field ] ) {
				$changes[ $field ] = array( TermAuditLog::shorten( $old ), TermAuditLog::shorten( $change[ $field ] ) );
			}
		}
		if ( $changes ) {
			$entry = array(
				'action'   => 'edit',
				'taxonomy' => $term->taxonomy,
				'term_id'  => (int) $term->term_id,
				'name'     => $change['name'],
				'changes'  => $changes,
			);
			// Exact values (the display copy above is shortened) so the change can be undone safely.
			$restore = HistoryUndo::exact_values( $before, $change, array_keys( $changes ) );
			if ( $restore ) {
				$entry['restore'] = $restore;
			}
			if ( $analysis && $analysis['changed'] ) {
				$entry['url_old'] = $analysis['old_url'];
				$entry['url_new'] = $analysis['new_url'];
			}
			if ( $analysis && $analysis['descendants_changed'] ) {
				$entry['descendants'] = $analysis['descendants'];
			}
			TermAuditLog::record( $entry );
		}

		return $result;
	}

	private static function review_url( string $token, string $notice = '' ): string {
		$args = array(
			'page'            => TAXOCSIE_PLUGIN_SLUG . '-all-terms',
			'taxocsie_review' => 'edit',
			'token'           => $token,
		);
		if ( '' !== $notice ) {
			$args['review_notice'] = sanitize_key( $notice );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The saved proposal for a token, only for the user who made it.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function pending( string $token ): ?array {
		if ( '' === $token ) {
			return null;
		}
		$pending = get_transient( self::PENDING . $token );
		if ( ! is_array( $pending ) || (int) ( $pending['user'] ?? 0 ) !== get_current_user_id() || empty( $pending['change'] ) || ! is_array( $pending['change'] ) ) {
			return null;
		}

		return $pending;
	}

	/** The term for a pending edit; stops the request if the user may not edit it. */
	private static function pending_term( array $pending ): ?\WP_Term {
		$term = get_term( (int) ( $pending['term_id'] ?? 0 ) );
		if ( ! $term instanceof \WP_Term ) {
			return null;
		}
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( ! $taxonomy || ! $taxonomy->public || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			wp_die( esc_html__( 'You cannot manage this term.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}

		return $term;
	}

	private static function list_url( array $pending ): string {
		return remove_query_arg( 'taxocsie_notice', Menu::terms_return_url( (array) ( $pending['list'] ?? array() ), '' ) );
	}

	/** Show what the pending edit would change. Read-only. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only review of a saved proposal; saving needs the nonce-checked confirm form.
		$token  = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		$notice = isset( $_GET['review_notice'] ) ? sanitize_key( wp_unslash( $_GET['review_notice'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$pending = self::pending( $token );
		$term    = $pending ? self::pending_term( $pending ) : null;
		?>
		<div class="taxocsie-wrap taxocsie-delete-review tw-py-6 tw-pr-5">
		<?php
		if ( ! $pending || ! $term ) {
			?>
			<p><a href="<?php echo esc_url( Menu::terms_return_url( array(), '' ) ); ?>">&larr; <?php esc_html_e( 'Back to terms', 'taxonomy-csv-import-export' ); ?></a></p>
			<h1><?php esc_html_e( 'Review before changing this term', 'taxonomy-csv-import-export' ); ?></h1>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'This review has expired or the term no longer exists. Nothing was changed. Open Edit on the term again to start over.', 'taxonomy-csv-import-export' ); ?></p></div>
		</div>
			<?php
			return;
		}

		$change   = $pending['change'];
		$analysis = TermUrlImpact::analyze( $term, (string) $change['slug'] );
		$taxonomy = get_taxonomy( $term->taxonomy );
		$back_url = self::list_url( $pending );
		?>
			<p><a href="<?php echo esc_url( $back_url ); ?>">&larr; <?php esc_html_e( 'Back to terms', 'taxonomy-csv-import-export' ); ?></a></p>
			<h1><?php esc_html_e( 'Review before changing this term\'s URL', 'taxonomy-csv-import-export' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Nothing has been saved yet. Check what the new slug changes, then confirm at the bottom of this page.', 'taxonomy-csv-import-export' ); ?></p>
		<?php if ( 'changed' === $notice ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The term or its child terms changed after you opened this review, so nothing was saved. Check the details below and confirm again.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php endif; ?>
			<section class="taxocsie-delete-review__card">
				<h2>
					<?php echo esc_html( $term->name ); ?>
					<span class="taxocsie-all-terms__badge"><?php echo esc_html( $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy ); ?></span>
					<code><?php echo esc_html( $term->slug ); ?></code> &rarr; <code><?php echo esc_html( (string) $change['slug'] ); ?></code>
				</h2>
		<?php if ( $analysis['conflict'] ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: 1: slug, 2: name of the term using it. */ __( 'The slug "%1$s" is already used by "%2$s". Go back and choose a different slug.', 'taxonomy-csv-import-export' ), (string) $change['slug'], Helper::term_text( $analysis['conflict']['name'] ) ) ); ?></p></div>
			</section>
		</div>
			<?php
			return;
		endif;
		?>
				<ul class="taxocsie-delete-review__facts">
		<?php if ( $analysis['changed'] ) : ?>
					<li><?php esc_html_e( 'Archive URL:', 'taxonomy-csv-import-export' ); ?> <code><?php echo esc_html( $analysis['old_url'] ); ?></code> &rarr; <code><?php echo esc_html( $analysis['new_url'] ); ?></code></li>
			<?php if ( $analysis['redirect'] ) : ?>
					<li><?php esc_html_e( 'A 301 redirect from the old URL to the new one is saved automatically (see Term Redirects). It runs only while the old URL is a 404.', 'taxonomy-csv-import-export' ); ?></li>
			<?php else : ?>
					<li><strong><?php esc_html_e( 'No redirect will be saved for this term, so links to the old URL may stop working.', 'taxonomy-csv-import-export' ); ?></strong></li>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $analysis['descendants_changed'] ) : ?>
					<li>
						<?php echo esc_html( sprintf( /* translators: %s: number of child terms. */ _n( '%s child term also gets a new archive URL, because the slug is part of its URL.', '%s child terms also get new archive URLs, because the slug is part of their URLs.', $analysis['descendants'], 'taxonomy-csv-import-export' ), number_format_i18n( $analysis['descendants'] ) ) ); ?>
						<?php esc_html_e( 'Their old URLs usually keep working, because WordPress finds a child term by its own slug.', 'taxonomy-csv-import-export' ); ?>
						<ul>
			<?php foreach ( $analysis['descendant_sample'] as $row ) : ?>
							<li><code><?php echo esc_html( $row['old'] ); ?></code> &rarr; <code><?php echo esc_html( $row['new'] ); ?></code></li>
			<?php endforeach; ?>
						</ul>
					</li>
		<?php endif; ?>
		<?php if ( $analysis['content_urls'] && $analysis['relationships'] > 0 ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: %s: number of items. */ __( 'Your permalink structure includes this taxonomy, so URLs of up to %s items may change too. This plugin does not redirect those.', 'taxonomy-csv-import-export' ), number_format_i18n( $analysis['relationships'] ) ) ); ?></li>
		<?php endif; ?>
		<?php if ( Helper::term_text( $term->name ) !== $change['name'] ) : ?>
					<li><?php echo esc_html( sprintf( /* translators: 1: old name, 2: new name. */ __( 'Name: "%1$s" becomes "%2$s".', 'taxonomy-csv-import-export' ), Helper::term_text( $term->name ), (string) $change['name'] ) ); ?></li>
		<?php endif; ?>
		<?php if ( Helper::term_text( $term->description ) !== $change['description'] ) : ?>
					<li><?php esc_html_e( 'The description will be updated.', 'taxonomy-csv-import-export' ); ?></li>
		<?php endif; ?>
				</ul>
			</section>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-delete-review__form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
				<input type="hidden" name="seen_slug" value="<?php echo esc_attr( $term->slug ); ?>">
				<input type="hidden" name="seen_parent" value="<?php echo esc_attr( (string) (int) $term->parent ); ?>">
				<input type="hidden" name="seen_children" value="<?php echo esc_attr( (string) $analysis['descendants'] ); ?>">
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	/** Save the reviewed edit if the term is still as it was when the review was shown. */
	public static function handle_confirm(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$token   = isset( $_POST['token'] ) && is_scalar( $_POST['token'] ) ? sanitize_key( wp_unslash( (string) $_POST['token'] ) ) : '';
		$pending = self::pending( $token );
		$term    = $pending ? self::pending_term( $pending ) : null;
		if ( ! $pending || ! $term ) {
			wp_safe_redirect( Menu::terms_return_url( array(), 'update_error' ) );
			exit;
		}

		$change   = $pending['change'];
		$analysis = TermUrlImpact::analyze( $term, (string) $change['slug'] );
		$seen     = static function ( string $key ): string {
			return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
		};
		// A slug taken since the review is shown there as an error, without the "changed" notice.
		if ( $analysis['conflict'] ) {
			wp_safe_redirect( self::review_url( $token ) );
			exit;
		}
		// Anything else that differs from what the user reviewed needs a fresh review.
		if ( $seen( 'seen_slug' ) !== $term->slug || $seen( 'seen_parent' ) !== (string) (int) $term->parent || $seen( 'seen_children' ) !== (string) $analysis['descendants'] ) {
			wp_safe_redirect( self::review_url( $token, 'changed' ) );
			exit;
		}

		$result = self::apply( $term, $change, $analysis );
		delete_transient( self::PENDING . $token );
		wp_safe_redirect( Menu::terms_return_url( (array) ( $pending['list'] ?? array() ), is_wp_error( $result ) ? 'update_error' : 'updated' ) );
		exit;
	}
}
