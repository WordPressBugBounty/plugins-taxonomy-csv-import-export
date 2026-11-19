<?php
/**
 * Extra Auto Links keywords (synonyms) for a term, saved as term meta.
 *
 * "Laptop" can then also link when a post says "notebook" or "ল্যাপটপ". The link goes to the same
 * place as the term name, including the term's Custom Link when that is switched on.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TermAutoLinkKeywords {

	public const META_KEY = '_taxocsie_auto_link_keywords';
	public const LIMIT    = 20;

	/** Set on a term to keep it, and its extra keywords, out of Auto Links. */
	public const META_OFF = '_taxocsie_auto_link_off';

	private const OFF_FIELD = 'taxocsie_auto_link_off';

	private const FIELD_NAME   = 'taxocsie_auto_link_keywords';
	private const NONCE_ACTION = 'taxocsie_save_term_auto_link_keywords';
	private const NONCE_FIELD  = 'taxocsie_auto_link_keywords_nonce';

	/** Add the field to the Add and Edit Term screens of the taxonomies Auto Links uses. */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_term_form_fields' ), 99 );
		add_action( 'created_term', array( __CLASS__, 'save' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'save' ), 10, 3 );
	}

	public static function register_term_form_fields(): void {
		foreach ( (array) AutoLinks::settings()['taxonomies'] as $slug ) {
			$taxonomy = taxonomy_exists( (string) $slug ) ? get_taxonomy( (string) $slug ) : false;
			if ( ! $taxonomy instanceof \WP_Taxonomy || ! $taxonomy->show_ui ) {
				continue;
			}
			add_action( $taxonomy->name . '_add_form_fields', array( __CLASS__, 'render_add_field' ) );
			add_action( $taxonomy->name . '_edit_form_fields', array( __CLASS__, 'render_edit_field' ), 10, 2 );
		}
	}

	public static function render_add_field(): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<div class="form-field term-taxocsie-auto-link-keywords-wrap">
			<label for="taxocsie-auto-link-keywords"><?php esc_html_e( 'Auto Links: extra keywords', 'taxonomy-csv-import-export' ); ?></label>
			<textarea id="taxocsie-auto-link-keywords" name="<?php echo esc_attr( self::FIELD_NAME ); ?>" rows="3"></textarea>
			<p><?php esc_html_e( 'Optional. One per line. Posts that contain these words link to this term, like the term name does.', 'taxonomy-csv-import-export' ); ?></p>
		</div>
		<div class="form-field term-taxocsie-auto-link-off-wrap">
			<label><input type="checkbox" name="<?php echo esc_attr( self::OFF_FIELD ); ?>" value="1"> <?php esc_html_e( 'Auto Links: never link this term', 'taxonomy-csv-import-export' ); ?></label>
		</div>
		<?php
	}

	/** @param \WP_Term $term Term being edited. */
	public static function render_edit_field( $term ): void {
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<tr class="form-field term-taxocsie-auto-link-keywords-wrap">
			<th scope="row"><label for="taxocsie-auto-link-keywords"><?php esc_html_e( 'Auto Links: extra keywords', 'taxonomy-csv-import-export' ); ?></label></th>
			<td>
				<textarea id="taxocsie-auto-link-keywords" class="large-text" rows="4" name="<?php echo esc_attr( self::FIELD_NAME ); ?>"><?php echo esc_textarea( implode( "\n", self::get( (int) $term->term_id ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Optional. One per line, for example a synonym, a plural or the same word in another language. Posts that contain these words link to this term, like the term name does. Up to 20.', 'taxonomy-csv-import-export' ); ?></p>
			</td>
		</tr>
		<tr class="form-field term-taxocsie-auto-link-off-wrap">
			<th scope="row"><?php esc_html_e( 'Auto Links: never link', 'taxonomy-csv-import-export' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( self::OFF_FIELD ); ?>" value="1" <?php checked( self::is_disabled( (int) $term->term_id ) ); ?>> <?php esc_html_e( 'Do not link this term or its extra keywords in posts', 'taxonomy-csv-import-export' ); ?></label></td>
		</tr>
		<?php
	}

	/**
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term-taxonomy ID (unused).
	 * @param string $taxonomy Taxonomy name.
	 */
	public static function save( $term_id, $tt_id, $taxonomy ): void {
		unset( $tt_id );
		if ( ! isset( $_POST[ self::NONCE_FIELD ], $_POST[ self::FIELD_NAME ] ) || ! is_scalar( $_POST[ self::NONCE_FIELD ] ) || ! is_scalar( $_POST[ self::FIELD_NAME ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		$object = get_taxonomy( sanitize_key( (string) $taxonomy ) );
		if ( ! current_user_can( $object instanceof \WP_Taxonomy ? (string) $object->cap->manage_terms : 'manage_categories' ) ) {
			return;
		}
		self::set( (int) $term_id, (string) wp_unslash( $_POST[ self::FIELD_NAME ] ) );
		if ( ! empty( $_POST[ self::OFF_FIELD ] ) ) {
			update_term_meta( (int) $term_id, self::META_OFF, 1 );
		} else {
			delete_term_meta( (int) $term_id, self::META_OFF );
		}
		AutoLinks::bump_revision();
	}

	/** Whether a term is kept out of Auto Links. */
	public static function is_disabled( int $term_id ): bool {
		return (bool) get_term_meta( $term_id, self::META_OFF, true );
	}

	/**
	 * Clean keywords from lines or "a | b | c" text.
	 *
	 * @return array<int, string>
	 */
	public static function parse( string $text ): array {
		$out   = array();
		$parts = preg_split( '/[\r\n|]+/', $text );
		foreach ( false === $parts ? array() : $parts as $part ) {
			$part = trim( sanitize_text_field( $part ) );
			if ( mb_strlen( $part ) >= 2 && mb_strlen( $part ) <= 100 ) {
				$out[ mb_strtolower( $part ) ] = $out[ mb_strtolower( $part ) ] ?? $part;
			}
			if ( count( $out ) >= self::LIMIT ) {
				break;
			}
		}
		return array_values( $out );
	}

	/** @return array<int, string> */
	public static function get( int $term_id ): array {
		$value = get_term_meta( $term_id, self::META_KEY, true );
		return is_string( $value ) && '' !== $value ? self::parse( $value ) : array();
	}

	/** Save keywords for a term; an empty list removes them. */
	public static function set( int $term_id, string $text ): void {
		$keywords = self::parse( $text );
		if ( empty( $keywords ) ) {
			delete_term_meta( $term_id, self::META_KEY );
		} else {
			update_term_meta( $term_id, self::META_KEY, implode( "\n", $keywords ) );
		}
		AutoLinks::bump_revision();
	}

	/** One CSV cell: keywords joined with " | ". */
	public static function to_cell( int $term_id ): string {
		return implode( ' | ', self::get( $term_id ) );
	}
}
