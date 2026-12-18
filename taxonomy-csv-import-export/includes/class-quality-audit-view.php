<?php
/**
 * Quality Audit screens: the audit table, the term fields inventory and the rules form.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup only. The scan and the saved settings live in QualityAudit and AuditScanner.
 *
 * Filtering is instant and happens in the browser (assets/js/quality-audit.js). It marks rows
 * with data-taxocsie-filtered and asks the shared table (taxocsie-enhanced-table) to redraw,
 * so sorting, rows per page and the pager keep working on the filtered rows.
 */
final class QualityAuditView {

	/** Issues written into the page; the scan itself can report more. */
	private const ROW_LIMIT = 2000;

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot access this page.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view routing.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'audit';
		$tab = in_array( $tab, array( 'audit', 'metadata', 'rules' ), true ) ? $tab : 'audit';
		$pro = QualityAudit::is_pro();

		$tabs = array();
		foreach ( array(
			'audit'    => __( 'Audit', 'taxonomy-csv-import-export' ),
			'metadata' => __( 'Term fields', 'taxonomy-csv-import-export' ),
			'rules'    => __( 'Rules', 'taxonomy-csv-import-export' ),
		) as $key => $label ) {
			$tabs[] = array(
				'label'  => $label,
				'url'    => QualityAudit::page_url( 'audit' === $key ? array() : array( 'tab' => $key ) ),
				'active' => $tab === $key,
				'pro'    => 'rules' === $key && ! $pro,
			);
		}
		$taxonomies = QualityAudit::taxonomies();
		?>
		<div class="wrap taxocsie-ui taxocsie-qa">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Quality Audit', 'taxonomy-csv-import-export' ),
					'description' => __( 'Scan a taxonomy and fix the most important problems first. The scan never changes a term.', 'taxonomy-csv-import-export' ),
					'tabs'        => $tabs,
					'actions'     => 'audit' === $tab && $taxonomies ? static function () use ( $pro, $taxonomies ) {
						self::report_button( $pro, self::selected_taxonomy( $taxonomies ) );
					} : null,
				)
			);
			?>
			<?php
			if ( 'metadata' === $tab ) {
				self::render_metadata();
			} elseif ( 'rules' === $tab ) {
				self::render_rules( $pro );
			} else {
				self::render_audit( $pro );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The taxonomy chosen in the URL, or the first one the user manages.
	 *
	 * @param array<string,\WP_Taxonomy> $taxonomies Taxonomies the user manages, by name.
	 */
	private static function selected_taxonomy( array $taxonomies ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : 'category';
		return isset( $taxonomies[ $taxonomy ] ) ? $taxonomy : (string) key( $taxonomies );
	}

	/** Download link in the page header; without Pro it opens the Rules tab, which explains Pro. */
	private static function report_button( bool $pro, string $taxonomy ): void {
		$url = $pro ? wp_nonce_url(
			add_query_arg(
				array(
					'action'   => QualityAudit::CSV_ACTION,
					'taxonomy' => $taxonomy,
				),
				admin_url( 'admin-post.php' )
			),
			QualityAudit::CSV_ACTION
		) : QualityAudit::page_url( array( 'tab' => 'rules' ) );
		?>
		<a class="button" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $pro ? __( 'Download CSV report', 'taxonomy-csv-import-export' ) : __( 'CSV report and rules: Pro', 'taxonomy-csv-import-export' ) ); ?></a>
		<?php
	}

	/** A short label for a severity. */
	private static function severity_label( string $severity ): string {
		$labels = array(
			'high'   => __( 'High', 'taxonomy-csv-import-export' ),
			'medium' => __( 'Medium', 'taxonomy-csv-import-export' ),
			'low'    => __( 'Low', 'taxonomy-csv-import-export' ),
		);
		return $labels[ $severity ] ?? $severity;
	}

	/** Another plugin screen that helps fix a kind of issue, if it is available. */
	private static function tool_link( string $check ): ?array {
		if ( in_array( $check, array( 'duplicate', 'slug_suffix' ), true ) && AddonSettings::is_enabled( 'duplicate_terms' ) && class_exists( 'TaxoCSIE\\Premium\\DuplicateTerms' ) ) {
			return array( __( 'Duplicate Terms', 'taxonomy-csv-import-export' ), admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-duplicates' ) );
		}
		if ( 'empty' === $check ) {
			return array( __( 'Unused Terms', 'taxonomy-csv-import-export' ), admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-unused' ) );
		}
		return null;
	}

	private static function render_audit( bool $pro ): void {
		$taxonomies = QualityAudit::taxonomies();
		if ( ! $taxonomies ) {
			self::empty_state( 'dashicons-info-outline', __( 'No taxonomies to audit', 'taxonomy-csv-import-export' ), __( 'You do not manage terms in any taxonomy that has an admin screen.', 'taxonomy-csv-import-export' ) );
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$taxonomy = self::selected_taxonomy( $taxonomies );
		$notice   = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		// phpcs:enable

		$scan    = AuditScanner::scan( $taxonomy, QualityAudit::rules_for( $taxonomy ) );
		$ignored = QualityAudit::ignored();
		$checks  = AuditScanner::checks();
		$issues  = $scan['issues'];

		$open_by_sev   = array(
			'high'   => 0,
			'medium' => 0,
			'low'    => 0,
		);
		$open_by_check = array();
		$ignored_count = 0;
		foreach ( $issues as $issue ) {
			if ( isset( $ignored[ $issue['key'] ] ) ) {
				++$ignored_count;
				continue;
			}
			++$open_by_sev[ $issue['severity'] ];
			$open_by_check[ $issue['check'] ] = ( $open_by_check[ $issue['check'] ] ?? 0 ) + 1;
		}
		$open_total = array_sum( $open_by_sev );
		$rendered   = array_slice( $issues, 0, self::ROW_LIMIT );
		$nonce      = wp_create_nonce( QualityAudit::IGNORE_ACTION );
		$tax_label  = $taxonomies[ $taxonomy ]->labels->name;
		?>
		<?php if ( 'ignored' === $notice ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Saved.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="taxocsie-qa__scanbar taxocsie-ui-card" data-qa-scanbar>
			<input type="hidden" name="page" value="<?php echo esc_attr( QualityAudit::PAGE ); ?>">
			<div class="taxocsie-qa__field">
				<label for="taxocsie-qa-taxonomy"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></label>
				<select name="taxonomy" id="taxocsie-qa-taxonomy">
					<?php foreach ( $taxonomies as $slug => $tax ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $taxonomy, $slug ); ?>><?php echo esc_html( $tax->labels->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Scan again', 'taxonomy-csv-import-export' ); ?></button>
			<p class="taxocsie-qa__scaninfo">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of terms, 2: time of the scan. */
						_n( 'Scanned %1$s term at %2$s', 'Scanned %1$s terms at %2$s', $scan['scanned'], 'taxonomy-csv-import-export' ),
						number_format_i18n( $scan['scanned'] ),
						wp_date( get_option( 'time_format' ) )
					)
				);
				?>
			</p>
		</form>

		<?php if ( $scan['truncated'] ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( /* translators: %s: term limit. */ __( 'This taxonomy has more than %s terms, so only the first terms were checked.', 'taxonomy-csv-import-export' ), number_format_i18n( AuditScanner::TERM_LIMIT ) ) ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $issues ) : ?>
			<?php
			self::empty_state(
				$scan['scanned'] ? 'dashicons-yes-alt' : 'dashicons-info-outline',
				$scan['scanned'] ? __( 'All clear', 'taxonomy-csv-import-export' ) : __( 'No terms yet', 'taxonomy-csv-import-export' ),
				$scan['scanned']
					? sprintf( /* translators: %s: taxonomy name. */ __( 'The scan found nothing to fix in %s.', 'taxonomy-csv-import-export' ), $tax_label )
					: sprintf( /* translators: %s: taxonomy name. */ __( '%s has no terms, so there is nothing to check.', 'taxonomy-csv-import-export' ), $tax_label ),
				'is-good'
			);
			?>
			<?php return; ?>
		<?php endif; ?>

		<div class="taxocsie-qa-filterable" data-qa-root="audit" data-qa-ignored-total="<?php echo esc_attr( (string) $ignored_count ); ?>">
			<div class="taxocsie-qa__tiles" role="group" aria-label="<?php esc_attr_e( 'Filter by severity', 'taxonomy-csv-import-export' ); ?>">
				<button type="button" class="taxocsie-qa__tile is-all" data-qa-sev="" aria-pressed="true">
					<span class="taxocsie-qa__tile-count" data-qa-count="all" data-count="<?php echo esc_attr( (string) $open_total ); ?>"><?php echo esc_html( number_format_i18n( $open_total ) ); ?></span>
					<span class="taxocsie-qa__tile-label"><?php esc_html_e( 'Open issues', 'taxonomy-csv-import-export' ); ?></span>
				</button>
				<?php foreach ( array( 'high', 'medium', 'low' ) as $sev ) : ?>
					<button type="button" class="taxocsie-qa__tile is-<?php echo esc_attr( $sev ); ?>" data-qa-sev="<?php echo esc_attr( $sev ); ?>" aria-pressed="false">
						<span class="taxocsie-qa__tile-count" data-qa-count="<?php echo esc_attr( $sev ); ?>" data-count="<?php echo esc_attr( (string) $open_by_sev[ $sev ] ); ?>"><?php echo esc_html( number_format_i18n( $open_by_sev[ $sev ] ) ); ?></span>
						<span class="taxocsie-qa__tile-label"><?php echo esc_html( self::severity_label( $sev ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<?php if ( 0 === $open_by_sev['high'] + $open_by_sev['medium'] && $open_total > 0 ) : ?>
				<p class="taxocsie-qa__good"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'No high or medium issues. What is left is housekeeping.', 'taxonomy-csv-import-export' ); ?></p>
			<?php endif; ?>

			<section class="taxocsie-ui-card">
			<div class="taxocsie-qa__filters" role="search" aria-label="<?php esc_attr_e( 'Filter the issues', 'taxonomy-csv-import-export' ); ?>">
				<div class="taxocsie-qa__field taxocsie-qa__field--grow">
					<label for="taxocsie-qa-search"><?php esc_html_e( 'Search', 'taxonomy-csv-import-export' ); ?></label>
					<input type="search" id="taxocsie-qa-search" data-qa-search placeholder="<?php esc_attr_e( 'Term name or text…', 'taxonomy-csv-import-export' ); ?>" autocomplete="off">
				</div>
				<div class="taxocsie-qa__field">
					<label for="taxocsie-qa-check"><?php esc_html_e( 'Issue type', 'taxonomy-csv-import-export' ); ?></label>
					<select id="taxocsie-qa-check" data-qa-select="check">
						<option value=""><?php esc_html_e( 'All types', 'taxonomy-csv-import-export' ); ?></option>
						<?php foreach ( $checks as $key => $info ) : ?>
							<?php
							if ( $info['pro'] && ! $pro ) {
								continue;
							}
							$count = $open_by_check[ $key ] ?? 0;
							?>
							<option value="<?php echo esc_attr( $key ); ?>" data-label="<?php echo esc_attr( $info['label'] ); ?>" data-count="<?php echo esc_attr( (string) $count ); ?>"><?php echo esc_html( $info['label'] . ' (' . $count . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<fieldset class="taxocsie-qa__field taxocsie-qa__segment">
					<legend><?php esc_html_e( 'Show', 'taxonomy-csv-import-export' ); ?></legend>
					<label><input type="radio" name="taxocsie_qa_status" value="open" data-qa-status checked> <span><?php esc_html_e( 'Open', 'taxonomy-csv-import-export' ); ?></span></label>
					<label><input type="radio" name="taxocsie_qa_status" value="ignored" data-qa-status> <span><?php esc_html_e( 'Ignored', 'taxonomy-csv-import-export' ); ?> (<b data-qa-count="ignored"><?php echo esc_html( (string) $ignored_count ); ?></b>)</span></label>
					<label><input type="radio" name="taxocsie_qa_status" value="all" data-qa-status> <span><?php esc_html_e( 'All', 'taxonomy-csv-import-export' ); ?></span></label>
				</fieldset>
				<button type="button" class="button-link taxocsie-qa__reset" data-qa-reset hidden><?php esc_html_e( 'Reset filters', 'taxonomy-csv-import-export' ); ?></button>
			</div>

			<p class="taxocsie-qa__result" data-qa-result aria-live="polite"></p>
			<p class="taxocsie-qa__status" data-qa-status-line role="status" aria-live="polite" tabindex="-1"></p>

			<?php if ( count( $issues ) > self::ROW_LIMIT ) : ?>
				<p class="description"><?php echo esc_html( sprintf( /* translators: 1: rows shown, 2: issues found. */ __( 'The table lists the first %1$s of %2$s issues, most severe first. Ignore noisy checks or set rules to narrow it down.', 'taxonomy-csv-import-export' ), number_format_i18n( self::ROW_LIMIT ), number_format_i18n( count( $issues ) ) ) ); ?></p>
			<?php endif; ?>

			<div class="taxocsie-audit__scroll taxocsie-audit taxocsie-audit--flush taxocsie-qa__tablewrap">
				<table class="widefat taxocsie-enhanced-table taxocsie-qa-table taxocsie-qa-table--audit" data-page-sizes="10,25,50,100" data-page-size="10">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Severity', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Issue', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Term', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What we found', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Suggested fix', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col" data-no-sort="true"><?php esc_html_e( 'Actions', 'taxonomy-csv-import-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rendered as $issue ) : ?>
						<?php
						$is_ignored = isset( $ignored[ $issue['key'] ] );
						$edit       = $issue['term_id'] ? get_edit_term_link( (int) $issue['term_id'], $taxonomy ) : '';
						$label      = $checks[ $issue['check'] ]['label'];
						$rank       = array_search( $issue['severity'], array( 'high', 'medium', 'low' ), true );
						$tool       = self::tool_link( $issue['check'] );
						$haystack   = mb_strtolower( $issue['name'] . ' ' . $label . ' ' . $issue['message'] . ' ' . $issue['fix'] );
						?>
						<tr data-severity="<?php echo esc_attr( $issue['severity'] ); ?>" data-check="<?php echo esc_attr( $issue['check'] ); ?>" data-ignored="<?php echo $is_ignored ? '1' : '0'; ?>" data-key="<?php echo esc_attr( $issue['key'] ); ?>" data-term="<?php echo esc_attr( $issue['name'] ); ?>" data-search="<?php echo esc_attr( $haystack ); ?>"<?php echo $is_ignored ? ' class="is-ignored"' : ''; ?>>
							<td data-label="<?php esc_attr_e( 'Severity', 'taxonomy-csv-import-export' ); ?>" data-sort="<?php echo esc_attr( (string) $rank ); ?>"><span class="taxocsie-qa-badge taxocsie-qa-badge--<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( self::severity_label( $issue['severity'] ) ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Issue', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $label ); ?></td>
							<td data-label="<?php esc_attr_e( 'Term', 'taxonomy-csv-import-export' ); ?>" data-sort="<?php echo esc_attr( $issue['name'] ); ?>">
								<?php if ( $edit ) : ?>
									<a class="taxocsie-qa__term" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $issue['name'] ); ?></a>
									<span class="taxocsie-qa__id">#<?php echo esc_html( (string) $issue['term_id'] ); ?></span>
								<?php else : ?>
									<span class="taxocsie-qa__term"><?php echo esc_html( $issue['name'] ); ?></span>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'What we found', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $issue['message'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Suggested fix', 'taxonomy-csv-import-export' ); ?>" class="taxocsie-qa__fix"><?php echo esc_html( $issue['fix'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Actions', 'taxonomy-csv-import-export' ); ?>" class="taxocsie-qa__actions">
								<div class="taxocsie-qa__actionlist">
									<?php if ( $edit ) : ?>
										<a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit term', 'taxonomy-csv-import-export' ); ?></a>
									<?php endif; ?>
									<?php if ( $tool ) : ?>
										<a class="taxocsie-qa__toollink" href="<?php echo esc_url( $tool[1] ); ?>"><?php echo esc_html( $tool[0] ); ?></a>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-qa__ignore" data-qa-ignore-form>
										<input type="hidden" name="action" value="<?php echo esc_attr( QualityAudit::IGNORE_ACTION ); ?>">
										<input type="hidden" name="issue_key" value="<?php echo esc_attr( $issue['key'] ); ?>">
										<input type="hidden" name="mode" value="<?php echo $is_ignored ? 'restore' : 'ignore'; ?>">
										<input type="hidden" name="return_taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>">
										<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
										<button type="submit" class="button-link taxocsie-qa__ignore-btn" data-qa-ignore-btn><?php echo esc_html( $is_ignored ? __( 'Stop ignoring', 'taxonomy-csv-import-export' ) : __( 'Ignore', 'taxonomy-csv-import-export' ) ); ?></button>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="taxocsie-qa__nomatch" data-qa-nomatch hidden>
				<?php self::empty_state( 'dashicons-filter', __( 'Nothing matches these filters', 'taxonomy-csv-import-export' ), __( 'Try a different word, or clear the filters to see every issue.', 'taxonomy-csv-import-export' ), '', true ); ?>
			</div>
			</section>
		</div>
		<?php
	}

	/**
	 * A centred message with an icon.
	 *
	 * @param string $icon         Dashicons class.
	 * @param string $title        Heading.
	 * @param string $text         Explanation.
	 * @param string $tone         Extra modifier class, for example is-good.
	 * @param bool   $reset_button Whether to add a "Reset filters" button the page script wires up.
	 */
	private static function empty_state( string $icon, string $title, string $text, string $tone = '', bool $reset_button = false ): void {
		?>
		<div class="taxocsie-qa__empty <?php echo esc_attr( $tone ); ?>">
			<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $text ); ?></p>
			<?php if ( $reset_button ) : ?>
				<button type="button" class="button" data-qa-reset><?php esc_html_e( 'Clear filters', 'taxonomy-csv-import-export' ); ?></button>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_metadata(): void {
		$inventory = QualityAudit::inventory();
		$rows      = $inventory['rows'];
		$shapes    = array(
			'empty'      => __( 'empty', 'taxonomy-csv-import-export' ),
			'serialized' => __( 'serialized array', 'taxonomy-csv-import-export' ),
			'json'       => __( 'JSON', 'taxonomy-csv-import-export' ),
			'url'        => __( 'URL', 'taxonomy-csv-import-export' ),
			'number'     => __( 'number or ID', 'taxonomy-csv-import-export' ),
			'text'       => __( 'text', 'taxonomy-csv-import-export' ),
			'unknown'    => __( 'not sampled', 'taxonomy-csv-import-export' ),
		);
		?>
		<p class="taxocsie-qa__intro"><?php esc_html_e( 'Every field saved on terms, the plugin it most likely belongs to (a guess from the key), the kind of value it holds, and whether Term Meta Transfer can carry it. Check it before you move terms to another site so nothing is lost silently.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
		if ( ! $rows ) {
			self::empty_state( 'dashicons-database', __( 'No term fields saved', 'taxonomy-csv-import-export' ), __( 'No term on this site has saved fields yet.', 'taxonomy-csv-import-export' ) );
			return;
		}
		$sources    = array();
		$taxonomies = array();
		$at_risk    = 0;
		foreach ( $rows as $row ) {
			$sources[ $row['source'] ]      = ( $sources[ $row['source'] ] ?? 0 ) + 1;
			$taxonomies[ $row['taxonomy'] ] = true;
			if ( QualityAudit::is_at_risk( $row ) ) {
				++$at_risk;
			}
		}
		ksort( $sources );
		?>
		<div class="taxocsie-qa__tiles taxocsie-qa__tiles--static">
			<div class="taxocsie-qa__tile is-all"><span class="taxocsie-qa__tile-count"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?></span><span class="taxocsie-qa__tile-label"><?php esc_html_e( 'Fields', 'taxonomy-csv-import-export' ); ?></span></div>
			<div class="taxocsie-qa__tile"><span class="taxocsie-qa__tile-count"><?php echo esc_html( number_format_i18n( count( $taxonomies ) ) ); ?></span><span class="taxocsie-qa__tile-label"><?php esc_html_e( 'Taxonomies', 'taxonomy-csv-import-export' ); ?></span></div>
			<div class="taxocsie-qa__tile <?php echo $at_risk ? 'is-high' : 'is-good'; ?>"><span class="taxocsie-qa__tile-count"><?php echo esc_html( number_format_i18n( $at_risk ) ); ?></span><span class="taxocsie-qa__tile-label"><?php esc_html_e( 'Would be left behind', 'taxonomy-csv-import-export' ); ?></span></div>
		</div>
		<?php if ( $inventory['truncated'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Only the 400 most used fields are listed.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php endif; ?>

		<div class="taxocsie-qa-filterable taxocsie-ui-card" data-qa-root="metadata">
			<div class="taxocsie-qa__filters" role="search" aria-label="<?php esc_attr_e( 'Filter the fields', 'taxonomy-csv-import-export' ); ?>">
				<div class="taxocsie-qa__field taxocsie-qa__field--grow">
					<label for="taxocsie-qa-search"><?php esc_html_e( 'Search', 'taxonomy-csv-import-export' ); ?></label>
					<input type="search" id="taxocsie-qa-search" data-qa-search placeholder="<?php esc_attr_e( 'Field key, taxonomy or source…', 'taxonomy-csv-import-export' ); ?>" autocomplete="off">
				</div>
				<div class="taxocsie-qa__field">
					<label for="taxocsie-qa-source"><?php esc_html_e( 'Likely source', 'taxonomy-csv-import-export' ); ?></label>
					<select id="taxocsie-qa-source" data-qa-select="source">
						<option value=""><?php esc_html_e( 'All sources', 'taxonomy-csv-import-export' ); ?></option>
						<?php foreach ( $sources as $source => $count ) : ?>
							<option value="<?php echo esc_attr( $source ); ?>"><?php echo esc_html( $source . ' (' . $count . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="taxocsie-qa__field taxocsie-qa__check">
					<label><input type="checkbox" data-qa-toggle="risk"> <span><?php esc_html_e( 'Only fields that would be left behind', 'taxonomy-csv-import-export' ); ?></span></label>
				</div>
				<button type="button" class="button-link taxocsie-qa__reset" data-qa-reset hidden><?php esc_html_e( 'Reset filters', 'taxonomy-csv-import-export' ); ?></button>
			</div>
			<p class="taxocsie-qa__result" data-qa-result aria-live="polite"></p>

			<div class="taxocsie-audit__scroll taxocsie-audit taxocsie-audit--flush taxocsie-qa__tablewrap">
				<table class="widefat taxocsie-enhanced-table taxocsie-qa-table" data-page-sizes="10,25,50,100" data-page-size="10">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Field key', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Terms', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Likely source', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Value type', 'taxonomy-csv-import-export' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Term Meta Transfer', 'taxonomy-csv-import-export' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$risk     = QualityAudit::is_at_risk( $row );
						$haystack = mb_strtolower( $row['key'] . ' ' . $row['taxonomy'] . ' ' . $row['source'] );
						?>
						<tr data-source="<?php echo esc_attr( $row['source'] ); ?>" data-risk="<?php echo $risk ? '1' : '0'; ?>" data-search="<?php echo esc_attr( $haystack ); ?>">
							<td data-label="<?php esc_attr_e( 'Field key', 'taxonomy-csv-import-export' ); ?>"><code><?php echo esc_html( $row['key'] ); ?></code></td>
							<td data-label="<?php esc_attr_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $row['taxonomy'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Terms', 'taxonomy-csv-import-export' ); ?>" data-sort="<?php echo esc_attr( str_pad( (string) $row['terms'], 9, '0', STR_PAD_LEFT ) ); ?>"><?php echo esc_html( number_format_i18n( $row['terms'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Likely source', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $row['source'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Value type', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( $shapes[ $row['shape'] ] ?? $row['shape'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Term Meta Transfer', 'taxonomy-csv-import-export' ); ?>"><span class="taxocsie-qa-badge taxocsie-qa-badge--<?php echo $risk ? 'high' : 'good'; ?>"><?php echo esc_html( QualityAudit::transfer_status( $row ) ); ?></span></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="taxocsie-qa__nomatch" data-qa-nomatch hidden>
				<?php self::empty_state( 'dashicons-filter', __( 'Nothing matches these filters', 'taxonomy-csv-import-export' ), __( 'Try a different word, or clear the filters to see every field.', 'taxonomy-csv-import-export' ), '', true ); ?>
			</div>
		</div>
		<?php
	}

	private static function render_rules( bool $pro ): void {
		if ( ! $pro ) {
			$url = class_exists( 'TaxoCSIE\\Freemius' ) ? Freemius::get_upgrade_url() : '';
			$all = array(
				array( __( 'Naming rules', 'taxonomy-csv-import-export' ), __( 'Set the longest name, a capitalization style and characters that must not appear.', 'taxonomy-csv-import-export' ) ),
				array( __( 'Allowed names', 'taxonomy-csv-import-export' ), __( 'Give one taxonomy a fixed vocabulary and flag every term outside it.', 'taxonomy-csv-import-export' ) ),
				array( __( 'Required content', 'taxonomy-csv-import-export' ), __( 'Require a description and chosen term fields on every term.', 'taxonomy-csv-import-export' ) ),
				array( __( 'Reports', 'taxonomy-csv-import-export' ), __( 'Download the findings as CSV and get an optional weekly email with counts.', 'taxonomy-csv-import-export' ) ),
			);
			?>
			<p class="taxocsie-qa__intro"><?php esc_html_e( 'The scan is free. Rules let you turn your own naming and content policy into audit checks.', 'taxonomy-csv-import-export' ); ?></p>
			<div class="taxocsie-qa__cards">
				<?php foreach ( $all as $card ) : ?>
					<section class="taxocsie-qa__card taxocsie-ui-card is-locked">
						<h2><?php echo esc_html( $card[0] ); ?> <span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span></h2>
						<p><?php echo esc_html( $card[1] ); ?></p>
					</section>
				<?php endforeach; ?>
			</div>
			<?php if ( '' !== $url ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a></p>
			<?php endif; ?>
			<?php
			return;
		}
		$rules      = QualityAudit::rules();
		$taxonomies = QualityAudit::taxonomies();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice.
		$saved = isset( $_GET['notice'] ) && 'rules_saved' === sanitize_key( wp_unslash( $_GET['notice'] ) );

		$active = array();
		if ( ! empty( $rules['max_name_length'] ) ) {
			/* translators: %d: character limit. */
			$active[] = sprintf( __( 'Names up to %d characters', 'taxonomy-csv-import-export' ), (int) $rules['max_name_length'] );
		}
		if ( ! empty( $rules['name_case'] ) ) {
			$active[] = 'lower' === $rules['name_case'] ? __( 'Lower case names', 'taxonomy-csv-import-export' ) : __( 'Title Case names', 'taxonomy-csv-import-export' );
		}
		if ( ! empty( $rules['forbidden_chars'] ) ) {
			$active[] = __( 'Forbidden characters', 'taxonomy-csv-import-export' );
		}
		if ( ! empty( $rules['vocabulary'] ) && ! empty( $rules['vocabulary_taxonomy'] ) ) {
			$active[] = __( 'Allowed names list', 'taxonomy-csv-import-export' );
		}
		if ( ! empty( $rules['require_description'] ) ) {
			$active[] = __( 'Description required', 'taxonomy-csv-import-export' );
		}
		if ( ! empty( $rules['required_meta'] ) ) {
			$active[] = __( 'Required term fields', 'taxonomy-csv-import-export' );
		}
		if ( ! empty( $rules['weekly_email'] ) ) {
			$active[] = __( 'Weekly email', 'taxonomy-csv-import-export' );
		}
		?>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Rules saved. They apply the next time you scan.', 'taxonomy-csv-import-export' ); ?></p></div>
		<?php endif; ?>
		<p class="taxocsie-qa__intro"><?php esc_html_e( 'Turn your naming and content policy into audit checks. Rules apply to every taxonomy unless a card says otherwise. Leave a field empty to switch that rule off.', 'taxonomy-csv-import-export' ); ?></p>
		<p class="taxocsie-qa__active">
			<strong><?php esc_html_e( 'Active rules:', 'taxonomy-csv-import-export' ); ?></strong>
			<?php if ( $active ) : ?>
				<?php foreach ( $active as $item ) : ?>
					<span class="taxocsie-qa-badge taxocsie-qa-badge--good"><?php echo esc_html( $item ); ?></span>
				<?php endforeach; ?>
			<?php else : ?>
				<span class="description"><?php esc_html_e( 'none yet', 'taxonomy-csv-import-export' ); ?></span>
			<?php endif; ?>
		</p>
		<form id="taxocsie-qa-rules" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( QualityAudit::RULES_ACTION ); ?>">
			<?php wp_nonce_field( QualityAudit::RULES_ACTION ); ?>
			<div class="taxocsie-qa__cards">
				<section class="taxocsie-qa__card taxocsie-ui-card">
					<h2><?php esc_html_e( 'Names', 'taxonomy-csv-import-export' ); ?></h2>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-max"><?php esc_html_e( 'Longest name', 'taxonomy-csv-import-export' ); ?></label>
						<span class="taxocsie-qa__unit"><input type="number" min="0" max="500" id="taxocsie-rule-max" name="max_name_length" value="<?php echo esc_attr( (string) ( $rules['max_name_length'] ?? 0 ) ); ?>" class="small-text"> <?php esc_html_e( 'characters (0 = no limit)', 'taxonomy-csv-import-export' ); ?></span>
					</div>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-case"><?php esc_html_e( 'Capitalization', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-rule-case" name="name_case">
							<option value=""><?php esc_html_e( 'No rule', 'taxonomy-csv-import-export' ); ?></option>
							<option value="lower" <?php selected( $rules['name_case'] ?? '', 'lower' ); ?>><?php esc_html_e( 'all lower case', 'taxonomy-csv-import-export' ); ?></option>
							<option value="title" <?php selected( $rules['name_case'] ?? '', 'title' ); ?>><?php esc_html_e( 'Title Case', 'taxonomy-csv-import-export' ); ?></option>
						</select>
					</div>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-forbidden"><?php esc_html_e( 'Forbidden characters', 'taxonomy-csv-import-export' ); ?></label>
						<input type="text" id="taxocsie-rule-forbidden" name="forbidden_chars" value="<?php echo esc_attr( (string) ( $rules['forbidden_chars'] ?? '' ) ); ?>" class="regular-text" placeholder="/ | _">
						<p class="description"><?php esc_html_e( 'Any of these characters in a name is reported.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				</section>

				<section class="taxocsie-qa__card taxocsie-ui-card">
					<h2><?php esc_html_e( 'Content', 'taxonomy-csv-import-export' ); ?></h2>
					<div class="taxocsie-qa__field taxocsie-qa__check">
						<label><input type="checkbox" name="require_description" value="1" <?php checked( ! empty( $rules['require_description'] ) ); ?>> <span><?php esc_html_e( 'Every term needs a description', 'taxonomy-csv-import-export' ); ?></span></label>
					</div>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-meta"><?php esc_html_e( 'Required term fields', 'taxonomy-csv-import-export' ); ?></label>
						<input type="text" id="taxocsie-rule-meta" name="required_meta" value="<?php echo esc_attr( implode( ', ', (array) ( $rules['required_meta'] ?? array() ) ) ); ?>" class="regular-text" placeholder="brand_color, seo_title">
						<p class="description"><?php esc_html_e( 'Meta keys separated by commas. The Term fields tab lists the keys on your site.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				</section>

				<section class="taxocsie-qa__card taxocsie-ui-card">
					<h2><?php esc_html_e( 'Allowed names', 'taxonomy-csv-import-export' ); ?></h2>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-vocab-tax"><?php esc_html_e( 'Apply to', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-rule-vocab-tax" name="vocabulary_taxonomy">
							<option value=""><?php esc_html_e( 'No allowed list', 'taxonomy-csv-import-export' ); ?></option>
							<?php foreach ( $taxonomies as $slug => $tax ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $rules['vocabulary_taxonomy'] ?? '', $slug ); ?>><?php echo esc_html( $tax->labels->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="taxocsie-qa__field">
						<label for="taxocsie-rule-vocab"><?php esc_html_e( 'Allowed names, one per line', 'taxonomy-csv-import-export' ); ?></label>
						<textarea id="taxocsie-rule-vocab" name="vocabulary" rows="6" class="large-text"><?php echo esc_textarea( implode( "\n", (array) ( $rules['vocabulary'] ?? array() ) ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Terms in the chosen taxonomy that are not on the list are reported.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				</section>

				<section class="taxocsie-qa__card taxocsie-ui-card">
					<h2><?php esc_html_e( 'Weekly summary', 'taxonomy-csv-import-export' ); ?></h2>
					<div class="taxocsie-qa__field taxocsie-qa__check">
						<label><input type="checkbox" name="weekly_email" value="1" <?php checked( ! empty( $rules['weekly_email'] ) ); ?>> <span><?php echo esc_html( sprintf( /* translators: %s: site admin email address. */ __( 'Email issue counts to %s every week', 'taxonomy-csv-import-export' ), (string) get_option( 'admin_email' ) ) ); ?></span></label>
						<p class="description"><?php esc_html_e( 'Only counts are sent, never term names. Off unless you tick it.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				</section>
			</div>
		</form>
		<div class="taxocsie-ui-bar">
			<span class="taxocsie-ui-bar__note"><?php esc_html_e( 'Rules apply the next time you scan.', 'taxonomy-csv-import-export' ); ?></span>
			<button type="submit" form="taxocsie-qa-rules" class="button button-primary"><?php esc_html_e( 'Save rules', 'taxonomy-csv-import-export' ); ?></button>
		</div>
		<?php
	}
}
