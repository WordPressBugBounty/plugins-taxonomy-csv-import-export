<?php
/**
 * Global search in the plugin header: pages, settings, actions and terms.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pages, settings and Data Manager actions are indexed up front (small, no request while
 * typing); terms are looked up over AJAX because there can be thousands.
 */
final class GlobalSearch {

	private const ACTION     = 'taxocsie_global_search';
	private const MIN_CHARS  = 2;
	private const TERM_LIMIT = 8;

	public static function init(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/** Header button. The dialog itself is built by the script. */
	public static function render_trigger(): void {
		?>
		<button type="button" class="taxocsie-gs__trigger" data-taxocsie-search-open aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'Search pages, settings and terms (press /)', 'taxonomy-csv-import-export' ); ?>">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<span class="taxocsie-gs__trigger-label"><?php esc_html_e( 'Search', 'taxonomy-csv-import-export' ); ?></span>
			<kbd aria-hidden="true">/</kbd>
		</button>
		<?php
	}

	/**
	 * Load the script and hand it the index.
	 *
	 * @param array<string,string> $pages Registered plugin pages (slug => label) the user may open.
	 */
	public static function enqueue( array $pages ): void {
		$css = TAXOCSIE_ASSETS_DIR_PATH . '/css/global-search.css';
		$js  = TAXOCSIE_ASSETS_DIR_PATH . '/js/global-search.js';
		wp_enqueue_style( 'taxocsie-global-search', TAXOCSIE_ASSETS_URI . '/css/global-search.css', array( 'dashicons' ), (string) filemtime( $css ) );
		wp_enqueue_script( 'taxocsie-global-search', TAXOCSIE_ASSETS_URI . '/js/global-search.js', array(), (string) filemtime( $js ), true );
		wp_localize_script(
			'taxocsie-global-search',
			'taxocsieSearch',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => self::ACTION,
				'nonce'    => wp_create_nonce( self::ACTION ),
				'minChars' => self::MIN_CHARS,
				'items'    => self::items( $pages ),
				'text'     => array(
					'title'       => __( 'Search WP Taxonomy Manager', 'taxonomy-csv-import-export' ),
					'placeholder' => __( 'Search pages, settings and terms…', 'taxonomy-csv-import-export' ),
					'pages'       => __( 'Pages', 'taxonomy-csv-import-export' ),
					'actions'     => __( 'Actions and settings', 'taxonomy-csv-import-export' ),
					'terms'       => __( 'Terms', 'taxonomy-csv-import-export' ),
					'searching'   => __( 'Searching terms…', 'taxonomy-csv-import-export' ),
					'noResults'   => __( 'Nothing found. Try another word.', 'taxonomy-csv-import-export' ),
					'failed'      => __( 'Terms could not be searched. Try again.', 'taxonomy-csv-import-export' ),
					'edit'        => __( 'Edit', 'taxonomy-csv-import-export' ),
					'itemsCount'  => /* translators: %d: number of items. */ __( '%d items', 'taxonomy-csv-import-export' ),
					'hint'        => __( '↑ ↓ to move · Enter to open · Esc to close', 'taxonomy-csv-import-export' ),
				),
			)
		);
	}

	/**
	 * Pages, Data Manager actions and settings the current user can open.
	 *
	 * @param array<string,string> $pages Slug => label.
	 * @return array<int,array<string,string>>
	 */
	private static function items( array $pages ): array {
		$base     = TAXOCSIE_PLUGIN_SLUG;
		$words    = array(
			$base                          => 'home overview start',
			$base . '-create'              => 'add new create term category tag',
			$base . '-all-terms'           => 'list edit delete terms categories tags',
			$base . '-taxonomy'            => 'register custom taxonomy new group',
			$base . '-manager'             => 'import export csv excel json users',
			$base . '-advanced-import'     => 'csv dry run mapping update',
			$base . '-settings'            => 'options preferences',
			$base . '-redirects'           => '301 redirect old url',
			$base . '-unused'              => 'cleanup empty delete',
			$base . '-duplicates'          => 'merge duplicate',
			$base . '-bulk-assign'         => 'posts assign add remove replace',
			$base . '-post-order'          => 'sort posts order',
			$base . '-term-fields'         => 'meta custom fields shortcode',
			$base . '-demo'                => 'demo sample generate dummy',
			$base . '-auto-tagging'        => 'tag keyword rules automatic',
			$base . '-auto-tagging-ai'     => 'ai suggestions automatic',
			$base . '-addons'              => 'add-ons extensions toggle',
			$base . '-remote-sync'         => 'schedule remote csv url',
			$base . '-license-account'     => 'license account pro upgrade',
			'taxocsie-term-meta-transfer'  => 'acf meta transfer fields',
			'taxocsie-term-maintenance'    => 'bulk description image convert move copy taxonomy',
		);
		$items    = array();
		$page_url = static function ( string $slug, array $args = array() ): string {
			return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
		};

		foreach ( $pages as $slug => $label ) {
			$items[] = array(
				'group'    => 'pages',
				'title'    => (string) $label,
				'desc'     => __( 'Page', 'taxonomy-csv-import-export' ),
				'url'      => $page_url( (string) $slug ),
				'icon'     => 'dashicons-admin-page',
				'keywords' => $words[ $slug ] ?? '',
			);
		}

		if ( isset( $pages[ $base . '-manager' ] ) ) {
			$manager = array(
				'export' => array( __( 'Export terms', 'taxonomy-csv-import-export' ), 'dashicons-download', 'export csv excel json download' ),
				'import' => array( __( 'Import terms', 'taxonomy-csv-import-export' ), 'dashicons-upload', 'import csv upload' ),
				'edit'   => array( __( 'Edit terms in bulk', 'taxonomy-csv-import-export' ), 'dashicons-edit', 'inline mass rename slug' ),
				'order'  => array( __( 'Order terms', 'taxonomy-csv-import-export' ), 'dashicons-sort', 'drag sort position parent move' ),
				'users'  => array( __( 'Export or import users', 'taxonomy-csv-import-export' ), 'dashicons-admin-users', 'users accounts csv' ),
			);
			foreach ( $manager as $view => $info ) {
				$items[] = array(
					'group'    => 'actions',
					'title'    => $info[0],
					'desc'     => $pages[ $base . '-manager' ],
					'url'      => $page_url( $base . '-manager', array( 'manager_view' => $view ) ),
					'icon'     => $info[1],
					'keywords' => $info[2],
				);
			}
		}

		// Settings: every registered field, linked to its category card.
		global $wp_settings_sections, $wp_settings_fields;
		if ( isset( $pages[ Settings::PAGE ], $wp_settings_sections[ Settings::PAGE ] ) ) {
			foreach ( (array) $wp_settings_sections[ Settings::PAGE ] as $section ) {
				foreach ( (array) ( $wp_settings_fields[ Settings::PAGE ][ $section['id'] ] ?? array() ) as $field ) {
					$items[] = array(
						'group'    => 'actions',
						'title'    => wp_strip_all_tags( (string) $field['title'] ),
						'desc'     => sprintf( /* translators: %s: settings category. */ __( 'Settings · %s', 'taxonomy-csv-import-export' ), wp_strip_all_tags( (string) $section['title'] ) ),
						'url'      => $page_url( Settings::PAGE ) . '#' . $section['id'],
						'icon'     => 'dashicons-admin-settings',
						'keywords' => 'setting option',
					);
				}
			}
		}

		return $items;
	}

	/** Find terms by name or slug in every taxonomy the user can manage. */
	public static function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot do this.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$query = isset( $_POST['q'] ) && is_scalar( $_POST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['q'] ) ) : '';
		if ( mb_strlen( $query ) < self::MIN_CHARS ) {
			wp_send_json_success( array( 'terms' => array() ) );
		}

		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( current_user_can( $taxonomy->cap->manage_terms ) ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy;
			}
		}
		if ( ! $taxonomies ) {
			wp_send_json_success( array( 'terms' => array() ) );
		}

		$found = get_terms(
			array(
				'taxonomy'   => array_keys( $taxonomies ),
				'search'     => $query,
				'hide_empty' => false,
				'number'     => self::TERM_LIMIT,
				'orderby'    => 'name',
			)
		);
		$terms = array();
		foreach ( is_wp_error( $found ) ? array() : $found as $term ) {
			$name      = Helper::term_text( $term->name );
			$edit_link = get_edit_term_link( $term->term_id, $term->taxonomy );
			$terms[]   = array(
				'id'       => (int) $term->term_id,
				'name'     => $name,
				'slug'     => $term->slug,
				'taxonomy' => $taxonomies[ $term->taxonomy ]->labels->singular_name,
				'count'    => (int) $term->count,
				'url'      => add_query_arg(
					array(
						'page'     => TAXOCSIE_PLUGIN_SLUG . '-all-terms',
						'taxonomy' => $term->taxonomy,
						's'        => $name,
					),
					admin_url( 'admin.php' )
				),
				'editUrl'  => $edit_link ? (string) $edit_link : '',
			);
		}

		wp_send_json_success( array( 'terms' => $terms ) );
	}
}
