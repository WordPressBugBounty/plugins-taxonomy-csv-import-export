<?php
/**
 * Quality & Governance Audit add-on: a read-only health report for each taxonomy.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Free: the scan, ignore list and metadata inventory. Pro: naming rules,
 * required fields, CSV report and an optional weekly email summary.
 * Nothing on this page changes a term; every issue links to the normal edit screen.
 */
final class QualityAudit {

	public const PAGE = 'taxonomy-csv-import-export-quality-audit';

	private const RULES_OPTION   = 'taxocsie_audit_rules';
	private const IGNORED_OPTION = 'taxocsie_audit_ignored';
	private const IGNORED_LIMIT  = 1000;
	public const IGNORE_ACTION   = 'taxocsie_audit_ignore';
	public const RULES_ACTION    = 'taxocsie_audit_save_rules';
	public const CSV_ACTION      = 'taxocsie_audit_csv';
	private const CRON_HOOK      = 'taxocsie_quality_audit_weekly';

	public static function init(): void {
		if ( ! AddonSettings::is_enabled( 'quality_audit' ) ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 19 );
		add_action( 'admin_post_' . self::IGNORE_ACTION, array( __CLASS__, 'handle_ignore' ) );
		add_action( 'wp_ajax_' . self::IGNORE_ACTION, array( __CLASS__, 'handle_ignore_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_' . self::RULES_ACTION, array( __CLASS__, 'handle_save_rules' ) );
		add_action( 'admin_post_' . self::CSV_ACTION, array( __CLASS__, 'handle_csv' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'send_weekly' ) );
	}

	/** Whether the Pro parts (rules, CSV, weekly email) are available. */
	public static function is_pro(): bool {
		return class_exists( 'TaxoCSIE\\Premium\\PremiumAccess' ) && ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_feature( 'quality_audit_rules' );
	}

	public static function add_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'Quality Audit', 'taxonomy-csv-import-export' ),
			__( 'Quality Audit', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE,
			array( QualityAuditView::class, 'render' )
		);
	}

	/** Rules saved by an administrator; always empty without Pro. */
	public static function rules(): array {
		if ( ! self::is_pro() ) {
			return array();
		}
		$rules = get_option( self::RULES_OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Clean rules from a form submission.
	 *
	 * @param array<string, mixed> $raw Unslashed request values.
	 */
	public static function sanitize_rules( array $raw ): array {
		$case      = isset( $raw['name_case'] ) ? sanitize_key( (string) $raw['name_case'] ) : '';
		$meta      = array();
		$key_parts = preg_split( '/[\s,]+/', isset( $raw['required_meta'] ) ? (string) $raw['required_meta'] : '' );
		foreach ( false === $key_parts ? array() : $key_parts as $key ) {
			$key = trim( sanitize_text_field( $key ) );
			if ( '' !== $key && count( $meta ) < 20 ) {
				$meta[] = $key;
			}
		}
		$names = array();
		$lines = preg_split( '/\r\n|\r|\n/', isset( $raw['vocabulary'] ) ? (string) $raw['vocabulary'] : '' );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' !== $line && count( $names ) < 500 ) {
				$names[] = $line;
			}
		}
		$vocab_tax = isset( $raw['vocabulary_taxonomy'] ) ? sanitize_key( (string) $raw['vocabulary_taxonomy'] ) : '';
		return array(
			'max_name_length'     => isset( $raw['max_name_length'] ) ? min( 500, absint( $raw['max_name_length'] ) ) : 0,
			'name_case'           => in_array( $case, array( 'lower', 'title' ), true ) ? $case : '',
			'forbidden_chars'     => mb_substr( isset( $raw['forbidden_chars'] ) ? sanitize_text_field( (string) $raw['forbidden_chars'] ) : '', 0, 50 ),
			'require_description' => ! empty( $raw['require_description'] ) ? 1 : 0,
			'required_meta'       => $meta,
			'vocabulary_taxonomy' => taxonomy_exists( $vocab_tax ) ? $vocab_tax : '',
			'vocabulary'          => $names,
			'weekly_email'        => ! empty( $raw['weekly_email'] ) ? 1 : 0,
		);
	}

	/** Rules that apply to one taxonomy. */
	public static function rules_for( string $taxonomy ): array {
		$rules = self::rules();
		if ( ( $rules['vocabulary_taxonomy'] ?? '' ) !== $taxonomy ) {
			unset( $rules['vocabulary'] );
		}
		return $rules;
	}

	/** @return array<string, int> Ignored issue keys and when they were ignored. */
	public static function ignored(): array {
		$ignored = get_option( self::IGNORED_OPTION, array() );
		return is_array( $ignored ) ? array_map( 'intval', $ignored ) : array();
	}

	/** Taxonomies the current user may audit. */
	public static function taxonomies(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			if ( current_user_can( $taxonomy->cap->manage_terms ) ) {
				$out[ $taxonomy->name ] = $taxonomy;
			}
		}
		return $out;
	}

	public static function page_url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/** Load the page's own styles and script, only on this page. */
	public static function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || false === strpos( $hook, self::PAGE ) ) {
			return;
		}
		$css = TAXOCSIE_ASSETS_DIR_PATH . '/css/quality-audit.css';
		$js  = TAXOCSIE_ASSETS_DIR_PATH . '/js/quality-audit.js';
		wp_enqueue_style( 'taxocsie-quality-audit', TAXOCSIE_ASSETS_URI . '/css/quality-audit.css', array( 'taxocsie-style' ), (string) filemtime( $css ) );
		wp_enqueue_script( 'taxocsie-quality-audit', TAXOCSIE_ASSETS_URI . '/js/quality-audit.js', array( 'jquery', 'taxocsie-scripts' ), (string) filemtime( $js ), true );
		wp_localize_script(
			'taxocsie-quality-audit',
			'taxocsieAudit',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::IGNORE_ACTION,
				'nonce'   => wp_create_nonce( self::IGNORE_ACTION ),
				'i18n'    => array(
					/* translators: %s: term name. */
					'ignored'  => __( 'Ignored "%s".', 'taxonomy-csv-import-export' ),
					/* translators: %s: term name. */
					'restored' => __( 'Stopped ignoring "%s".', 'taxonomy-csv-import-export' ),
					'undo'     => __( 'Undo', 'taxonomy-csv-import-export' ),
					'failed'   => __( 'Could not save that. Reload the page and try again.', 'taxonomy-csv-import-export' ),
					'ignore'   => __( 'Ignore', 'taxonomy-csv-import-export' ),
					'unignore' => __( 'Stop ignoring', 'taxonomy-csv-import-export' ),
					/* translators: 1: rows that match the filters, 2: rows in the table. */
					'showing'  => __( 'Showing %1$s of %2$s', 'taxonomy-csv-import-export' ),
				),
			)
		);
	}

	/**
	 * Ignore an issue, or stop ignoring it.
	 *
	 * @param string $key    Issue key (check|taxonomy|term).
	 * @param bool   $ignore True to ignore, false to restore.
	 * @return bool Whether the key was valid and the change was saved.
	 */
	public static function set_ignored( string $key, bool $ignore ): bool {
		if ( ! preg_match( '/^[a-z_]+\|[A-Za-z0-9_\-]+\|[A-Za-z0-9_\-]+$/', $key ) ) {
			return false;
		}
		$ignored = self::ignored();
		if ( $ignore ) {
			$ignored[ $key ] = time();
			arsort( $ignored );
			$ignored = array_slice( $ignored, 0, self::IGNORED_LIMIT, true );
		} else {
			unset( $ignored[ $key ] );
		}
		update_option( self::IGNORED_OPTION, $ignored, false );
		return true;
	}

	/** Same as the form handler, for the page's no-reload Ignore button. */
	public static function handle_ignore_ajax(): void {
		check_ajax_referer( self::IGNORE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot do this.', 'taxonomy-csv-import-export' ) ), 403 );
		}
		$key    = isset( $_POST['issue_key'] ) && is_scalar( $_POST['issue_key'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_key'] ) ) : '';
		$ignore = ! isset( $_POST['mode'] ) || 'restore' !== $_POST['mode'];
		if ( ! self::set_ignored( $key, $ignore ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown issue.', 'taxonomy-csv-import-export' ) ), 400 );
		}
		wp_send_json_success(
			array(
				'ignored' => $ignore,
				'total'   => count( self::ignored() ),
			)
		);
	}

	/**
	 * Every saved term field, grouped by key and taxonomy.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, truncated: bool}
	 */
	public static function inventory(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read-only inventory over core tables; no user input is used.
		$found     = $wpdb->get_results(
			"SELECT tm.meta_key, tt.taxonomy, COUNT(*) AS total FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id GROUP BY tm.meta_key, tt.taxonomy ORDER BY total DESC, tm.meta_key ASC LIMIT 401",
			ARRAY_A
		);
		$truncated = count( (array) $found ) > 400;
		$found     = array_slice( (array) $found, 0, 400 );

		$keys = array();
		foreach ( $found as $row ) {
			$keys[ $row['meta_key'] ] = true;
		}
		$acf = array();
		foreach ( array_keys( $keys ) as $key ) {
			$key = (string) $key;
			if ( '_' !== substr( $key, 0, 1 ) && isset( $keys[ '_' . $key ] ) ) {
				$ref = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s LIMIT 1", '_' . $key ) );
				if ( 0 === strpos( $ref, 'field_' ) ) {
					$acf[ $key ] = true;
				}
			}
		}

		$rows    = array();
		$shapes  = array();
		$sampled = 0;
		foreach ( $found as $row ) {
			$key = (string) $row['meta_key'];
			// ACF's hidden reference rows are bookkeeping, not fields.
			if ( '_' === substr( $key, 0, 1 ) && isset( $acf[ substr( $key, 1 ) ] ) ) {
				continue;
			}
			if ( ! isset( $shapes[ $key ] ) ) {
				if ( $sampled++ >= 150 ) {
					$shapes[ $key ] = 'unknown';
				} else {
					$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 20", $key ) );
					$kinds  = array();
					foreach ( (array) $values as $value ) {
						$kinds[ TermMetaSources::shape( (string) $value ) ] = true;
					}
					$complex        = array_filter( array_keys( $kinds ), array( TermMetaSources::class, 'is_complex' ) );
					$shapes[ $key ] = $complex ? (string) reset( $complex ) : ( $kinds ? (string) key( $kinds ) : 'empty' );
				}
			}
			$rows[] = array(
				'key'      => $key,
				'taxonomy' => (string) $row['taxonomy'],
				'terms'    => (int) $row['total'],
				'source'   => TermMetaSources::source( $key, isset( $acf[ $key ] ) ),
				'shape'    => $shapes[ $key ],
			);
		}
		// phpcs:enable
		return array(
			'rows'      => $rows,
			'truncated' => $truncated,
		);
	}

	/** Whether Term Meta Transfer would carry a field, in words. */
	public static function transfer_status( array $row ): string {
		$labels = array(
			'unknown'      => __( 'Not checked (long list)', 'taxonomy-csv-import-export' ),
			'complex'      => __( 'Not carried: arrays and serialized values are skipped', 'taxonomy-csv-import-export' ),
			'acf_ready'    => __( 'Yes, with the ACF Term Fields add-on', 'taxonomy-csv-import-export' ),
			'acf_needs'    => __( 'Needs the ACF Term Fields add-on and ACF', 'taxonomy-csv-import-export' ),
			'computed'     => __( 'Not needed: WooCommerce rebuilds it', 'taxonomy-csv-import-export' ),
			'registered'   => __( 'Yes (registered field)', 'taxonomy-csv-import-export' ),
			'unregistered' => __( 'No: the field is not registered', 'taxonomy-csv-import-export' ),
		);
		return $labels[ self::transfer_state( $row ) ];
	}

	/**
	 * Whether Term Meta Transfer would carry a field, as a state: unknown, complex, acf_ready,
	 * acf_needs, computed, registered or unregistered. A field is left behind in the states complex,
	 * acf_needs and unregistered.
	 */
	public static function transfer_state( array $row ): string {
		if ( 'unknown' === $row['shape'] ) {
			return 'unknown';
		}
		if ( TermMetaSources::is_complex( $row['shape'] ) ) {
			return 'complex';
		}
		if ( 'ACF' === $row['source'] ) {
			return AddonSettings::is_acf_ready() ? 'acf_ready' : 'acf_needs';
		}
		// WooCommerce keeps running item counts in term meta; they are recalculated, so leaving them behind loses nothing.
		if ( 0 === strpos( $row['key'], 'product_count_' ) ) {
			return 'computed';
		}
		$registered = function_exists( 'get_registered_meta_keys' ) ? get_registered_meta_keys( 'term', $row['taxonomy'] ) + get_registered_meta_keys( 'term' ) : array();
		return isset( $registered[ $row['key'] ] ) ? 'registered' : 'unregistered';
	}

	/** Whether a field would be left behind by Term Meta Transfer. */
	public static function is_at_risk( array $row ): bool {
		return in_array( self::transfer_state( $row ), array( 'complex', 'acf_needs', 'unregistered' ), true );
	}

	public static function handle_ignore(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::IGNORE_ACTION );
		$key  = isset( $_POST['issue_key'] ) && is_scalar( $_POST['issue_key'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_key'] ) ) : '';
		$mode = isset( $_POST['mode'] ) && 'restore' === $_POST['mode'] ? 'restore' : 'ignore';
		$tax  = isset( $_POST['return_taxonomy'] ) && is_scalar( $_POST['return_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['return_taxonomy'] ) ) : '';
		self::set_ignored( $key, 'restore' !== $mode );
		wp_safe_redirect(
			self::page_url(
				array_filter(
					array(
						'taxonomy' => $tax,
						'notice'   => 'ignored',
					)
				)
			)
		);
		exit;
	}

	public static function handle_save_rules(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_pro() ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::RULES_ACTION );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cleaned in sanitize_rules().
		$rules = self::sanitize_rules( wp_unslash( $_POST ) );
		update_option( self::RULES_OPTION, $rules, false );
		$scheduled = wp_next_scheduled( self::CRON_HOOK );
		if ( $rules['weekly_email'] && ! $scheduled ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON_HOOK );
		} elseif ( ! $rules['weekly_email'] && $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'    => 'rules',
					'notice' => 'rules_saved',
				)
			)
		);
		exit;
	}

	public static function handle_csv(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_pro() ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );
		$taxonomies = self::taxonomies();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified above.
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		if ( ! isset( $taxonomies[ $taxonomy ] ) ) {
			wp_die( esc_html__( 'Unknown taxonomy.', 'taxonomy-csv-import-export' ), '', array( 'response' => 400 ) );
		}
		$scan    = AuditScanner::scan( $taxonomy, self::rules_for( $taxonomy ) );
		$ignored = self::ignored();
		$checks  = AuditScanner::checks();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="taxonomy-audit-' . $taxonomy . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array( 'severity', 'issue', 'taxonomy', 'term_id', 'term', 'found', 'suggested_fix', 'ignored' ) );
		foreach ( $scan['issues'] as $issue ) {
			fputcsv(
				$out,
				array(
					$issue['severity'],
					HistoryPage::cell( $checks[ $issue['check'] ]['label'] ),
					$issue['taxonomy'],
					$issue['term_id'],
					HistoryPage::cell( $issue['name'] ),
					HistoryPage::cell( $issue['message'] ),
					HistoryPage::cell( $issue['fix'] ),
					isset( $ignored[ $issue['key'] ] ) ? 'yes' : 'no',
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/** Weekly cron: email issue counts (never term names) to the site admin. */
	public static function send_weekly(): void {
		if ( ! AddonSettings::is_enabled( 'quality_audit' ) || ! self::is_pro() || empty( self::rules()['weekly_email'] ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}
		$ignored = self::ignored();
		$lines   = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			$scan = AuditScanner::scan( $taxonomy->name, self::rules_for( $taxonomy->name ) );
			$open = array(
				'high'   => 0,
				'medium' => 0,
				'low'    => 0,
			);
			foreach ( $scan['issues'] as $issue ) {
				if ( ! isset( $ignored[ $issue['key'] ] ) ) {
					++$open[ $issue['severity'] ];
				}
			}
			if ( array_sum( $open ) > 0 ) {
				$lines[] = sprintf( '%s: %d high, %d medium, %d low', $taxonomy->labels->name, $open['high'], $open['medium'], $open['low'] );
			}
		}
		$body = $lines ? implode( "\n", $lines ) : __( 'No open issues.', 'taxonomy-csv-import-export' );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Weekly taxonomy audit', 'taxonomy-csv-import-export' ), wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
		wp_mail( (string) get_option( 'admin_email' ), $subject, $body . "\n\n" . self::page_url() );
	}
}
