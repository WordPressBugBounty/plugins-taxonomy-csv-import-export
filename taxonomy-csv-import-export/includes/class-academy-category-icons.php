<?php
/**
 * Shows term icons on the Academy LMS course category screen.
 *
 * Academy draws its category list with its own React screen, so the normal term
 * list column never appears there. This adds the icon in front of each name.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds term icons to the Academy course category admin table. */
final class AcademyCategoryIcons {

	private const TAXONOMY = 'academy_courses_category';

	/** Register hooks. */
	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Load the script on Academy admin screens only. */
	public static function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, 'academy' ) || ! taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}

		$icons = self::icons();
		if ( empty( $icons ) ) {
			return;
		}

		$has_fa = false;
		foreach ( $icons as $icon ) {
			if ( 0 === strpos( $icon, 'fa-' ) ) {
				$has_fa = true;
				break;
			}
		}
		wp_enqueue_style( 'dashicons' );
		if ( $has_fa ) {
			TermIcons::enqueue_font( 'edit-tags.php' );
		}

		$file = TAXOCSIE_ASSETS_DIR_PATH . '/js/academy-category-icons.js';
		wp_enqueue_script( 'taxocsie-academy-icons', TAXOCSIE_ASSETS_URI . '/js/academy-category-icons.js', array(), (string) filemtime( $file ), true );
		wp_localize_script( 'taxocsie-academy-icons', 'taxocsieAcademyIcons', array( 'icons' => $icons ) );
	}

	/**
	 * Term ID => ready-to-use icon class, for every category that has an icon.
	 *
	 * @return array<string,string>
	 */
	private static function icons(): array {
		$term_ids = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => TermIcons::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small admin-only lookup.
			)
		);
		if ( ! is_array( $term_ids ) ) {
			return array();
		}

		$icons = array();
		foreach ( $term_ids as $term_id ) {
			$class = TermIcons::css_class( TermIcons::get( (int) $term_id ) );
			if ( '' !== $class ) {
				$icons[ (string) $term_id ] = $class;
			}
		}

		return $icons;
	}
}
