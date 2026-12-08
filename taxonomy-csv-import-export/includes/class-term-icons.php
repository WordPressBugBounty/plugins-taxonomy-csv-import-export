<?php
/**
 * Icon field for taxonomy terms.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a Dashicon field to term forms and shows the icon in the term list table.
 */
final class TermIcons {

	/** Term meta key used to store the Dashicon class. */
	public const META_KEY = '_taxocsie_term_icon';

	private const FIELD_NAME   = 'taxocsie_term_icon';
	private const NONCE_ACTION = 'taxocsie_save_term_icon';
	private const NONCE_FIELD  = 'taxocsie_term_icon_nonce';

	/** Whether icons can be exported and imported in CSV files (Pro). */
	public static function transfer_available(): bool {
		return class_exists( 'TaxoCSIE\Premium\PremiumAccess' ) && ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_term_icon_transfer();
	}

	/** Register hooks. */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_term_form_fields' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_font' ) );
		add_shortcode( 'taxocsie_term_icon', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_frontend_filters' ), 99 );
		add_action( 'created_term', array( __CLASS__, 'save' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'save' ), 10, 3 );
	}

	/** Load the bundled Font Awesome Free (solid) on term screens so fa-* icons show in the admin. */
	public static function enqueue_font( $hook ): void {
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}

		$base = TAXOCSIE_ASSETS_URI . '/vendor/fontawesome/css/';
		$dir  = TAXOCSIE_ASSETS_DIR_PATH . '/vendor/fontawesome/css/';
		wp_enqueue_style( 'taxocsie-fa', $base . 'fontawesome.min.css', array(), (string) filemtime( $dir . 'fontawesome.min.css' ) );
		wp_enqueue_style( 'taxocsie-fa-solid', $base . 'solid.min.css', array( 'taxocsie-fa' ), (string) filemtime( $dir . 'solid.min.css' ) );
	}

	/** Add icons to post term links for every public taxonomy, when the setting is on. */
	public static function register_frontend_filters(): void {
		if ( is_admin() || ! Settings::term_icons_frontend_enabled() ) {
			return;
		}

		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			add_filter( 'term_links-' . $taxonomy, array( __CLASS__, 'filter_term_links' ), 10, 1 );
		}

		// the_category() and get_the_category_list(), which do not use the term_links filter.
		add_filter( 'the_category', array( __CLASS__, 'filter_the_category' ), 10, 1 );

		// Category widget and wp_list_categories() lists.
		add_filter( 'wp_list_categories', array( __CLASS__, 'filter_list_categories' ), 10, 1 );

		// Tag Cloud widget and wp_tag_cloud().
		add_filter( 'wp_generate_tag_cloud', array( __CLASS__, 'filter_tag_cloud' ), 10, 1 );
	}

	/**
	 * Put the icon inside each link of the_category() output for the current post.
	 *
	 * @param string $links_html Category links HTML.
	 */
	public static function filter_the_category( $links_html ): string {
		$list = (string) $links_html;
		$cats = get_the_category( get_the_ID() );
		if ( ! is_array( $cats ) || '' === $list ) {
			return $list;
		}

		foreach ( $cats as $cat ) {
			$icon = self::render( (int) $cat->term_id );
			$link = get_category_link( $cat );
			if ( '' === $icon || is_wp_error( $link ) ) {
				continue;
			}
			$list = (string) preg_replace_callback(
				'/(<a\s[^>]*href="' . preg_quote( esc_url( $link ), '/' ) . '"[^>]*>)/',
				static function ( array $found ) use ( $icon ): string {
					return $found[1] . $icon;
				},
				$list,
				1
			);
		}

		return $list;
	}

	/**
	 * Put the icon inside each tag cloud link, before the term name.
	 *
	 * Cloud links carry a "tag-link-{term id}" class, which identifies the term.
	 *
	 * @param string|string[] $cloud Cloud HTML (flat or list format) or an array of links.
	 * @return string|string[]
	 */
	public static function filter_tag_cloud( $cloud ) {
		if ( is_array( $cloud ) ) {
			return array_map( array( __CLASS__, 'filter_tag_cloud' ), $cloud );
		}
		if ( ! is_string( $cloud ) || false === strpos( $cloud, 'tag-link-' ) ) {
			return $cloud;
		}

		return (string) preg_replace_callback(
			'/<a\s[^>]*class="[^"]*\btag-link-(\d+)\b[^"]*"[^>]*>/',
			static function ( array $found ): string {
				return $found[0] . self::render( (int) $found[1] );
			},
			$cloud
		);
	}

	/**
	 * Put the icon inside each link of a wp_list_categories() list, such as the Categories widget.
	 *
	 * Each item carries a "cat-item-{term id}" class, which identifies the term. Dropdowns are
	 * not built by wp_list_categories(), so they are left alone.
	 *
	 * @param string $html List HTML.
	 */
	public static function filter_list_categories( $html ): string {
		$html = (string) $html;
		if ( false === strpos( $html, 'cat-item-' ) ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'/<li\b[^>]*\bcat-item-(\d+)\b[^>]*>\s*<a\b[^>]*>/',
			static function ( array $found ): string {
				return $found[0] . self::render( (int) $found[1] );
			},
			$html
		);
	}

	/**
	 * Put the icon before each term link of the current post.
	 *
	 * @param string[] $links Term link HTML, in the same order as get_the_terms().
	 */
	public static function filter_term_links( $links ): array {
		$links    = (array) $links;
		$filter   = current_filter();
		$taxonomy = 0 === strpos( $filter, 'term_links-' ) ? substr( $filter, strlen( 'term_links-' ) ) : '';
		$terms    = '' !== $taxonomy ? get_the_terms( get_the_ID(), $taxonomy ) : false;
		if ( ! is_array( $terms ) || count( $terms ) !== count( $links ) ) {
			return $links;
		}

		$terms = array_values( $terms );
		foreach ( array_values( $links ) as $index => $link ) {
			$icon            = $terms[ $index ] instanceof \WP_Term ? self::render( (int) $terms[ $index ]->term_id ) : '';
			$links[ $index ] = '' !== $icon ? $icon . $link : $link;
		}

		return $links;
	}

	/**
	 * Shortcode: [taxocsie_term_icon term="news" taxonomy="category"] or [taxocsie_term_icon id="12"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'       => 0,
				'term'     => '',
				'taxonomy' => 'category',
			),
			$atts,
			'taxocsie_term_icon'
		);

		$term_id = (int) $atts['id'];
		if ( ! $term_id && '' !== $atts['term'] ) {
			$term    = get_term_by( 'slug', sanitize_title( $atts['term'] ), sanitize_key( $atts['taxonomy'] ) );
			$term_id = $term instanceof \WP_Term ? (int) $term->term_id : 0;
		}

		return $term_id ? self::render( $term_id ) : '';
	}

	/** Icon markup for a term on the site, or an empty string. Loads the icon font when needed. */
	public static function render( int $term_id ): string {
		$icon = self::get( $term_id );
		if ( '' === $icon ) {
			return '';
		}

		if ( 0 === strpos( $icon, 'dashicons-' ) ) {
			wp_enqueue_style( 'dashicons' );
		} elseif ( 0 === strpos( $icon, 'fa-' ) ) {
			self::enqueue_font( 'edit-tags.php' );
		}

		return self::glyph( $icon );
	}

	/** Attach the field and column to every taxonomy that has an admin UI. */
	public static function register_term_form_fields(): void {
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			if ( ! $taxonomy instanceof \WP_Taxonomy ) {
				continue;
			}

			add_action( $taxonomy->name . '_add_form_fields', array( __CLASS__, 'render_add_field' ) );
			add_action( $taxonomy->name . '_edit_form_fields', array( __CLASS__, 'render_edit_field' ), 10, 2 );
			add_filter( 'manage_edit-' . $taxonomy->name . '_columns', array( __CLASS__, 'add_list_table_column' ) );
			add_filter( 'manage_' . $taxonomy->name . '_custom_column', array( __CLASS__, 'render_list_table_column' ), 10, 3 );
		}
	}

	/** Add an Icon column after the slug column. */
	public static function add_list_table_column( array $columns ): array {
		$label   = __( 'Icon', 'taxonomy-csv-import-export' );
		$updated = array();
		foreach ( $columns as $key => $title ) {
			$updated[ $key ] = $title;
			if ( 'slug' === $key ) {
				$updated['taxocsie_term_icon'] = $label;
			}
		}

		if ( ! isset( $updated['taxocsie_term_icon'] ) ) {
			$updated['taxocsie_term_icon'] = $label;
		}

		return $updated;
	}

	/** Render the Icon list-table cell. */
	public static function render_list_table_column( $content, $column_name, $term_id ): string {
		if ( 'taxocsie_term_icon' !== $column_name ) {
			return (string) $content;
		}

		$icon = self::get( (int) $term_id );
		if ( '' === $icon ) {
			return '&mdash;';
		}

		return self::glyph( $icon ) . ' <code>' . esc_html( $icon ) . '</code>';
	}

	/** Render the field on the Add Term screen. */
	public static function render_add_field(): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<div class="form-field term-taxocsie-term-icon-wrap">
			<label for="taxocsie-term-icon"><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?></label>
			<input type="text" id="taxocsie-term-icon" name="<?php echo esc_attr( self::FIELD_NAME ); ?>" value="" placeholder="dashicons-tag or fa-solid fa-tag">
			<p><?php self::render_help(); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the field on the Edit Term screen.
	 *
	 * @param \WP_Term $term Term being edited.
	 */
	public static function render_edit_field( $term ): void {
		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$value = self::get( (int) $term->term_id );
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		?>
		<tr class="form-field term-taxocsie-term-icon-wrap">
			<th scope="row"><label for="taxocsie-term-icon"><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?></label></th>
			<td>
				<?php if ( '' !== $value ) : ?>
					<?php echo self::glyph( $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in glyph(). ?>
				<?php endif; ?>
				<input type="text" class="regular-text" id="taxocsie-term-icon" name="<?php echo esc_attr( self::FIELD_NAME ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="dashicons-tag or fa-solid fa-tag">
				<p class="description"><?php self::render_help(); ?></p>
			</td>
		</tr>
		<?php
	}

	/** Help text with a link to the Dashicons list. */
	private static function render_help(): void {
		printf(
			/* translators: %s: link to the Dashicons list. */
			esc_html__( 'Optional. A Dashicons class such as dashicons-tag, or a Font Awesome Free class such as fa-graduation-cap. See the %s.', 'taxonomy-csv-import-export' ),
			'<a href="https://developer.wordpress.org/resource/dashicons/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Dashicons list', 'taxonomy-csv-import-export' ) . '</a>'
		);
	}

	/**
	 * Save or delete the term icon.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term-taxonomy ID (unused).
	 * @param string $taxonomy Taxonomy name.
	 */
	public static function save( $term_id, $tt_id, $taxonomy ): void {
		unset( $tt_id );

		if ( ! isset( $_POST[ self::NONCE_FIELD ], $_POST[ self::FIELD_NAME ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$taxonomy_object = get_taxonomy( sanitize_key( $taxonomy ) );
		$capability      = $taxonomy_object instanceof \WP_Taxonomy ? (string) $taxonomy_object->cap->manage_terms : 'manage_categories';
		if ( ! current_user_can( $capability ) ) {
			return;
		}

		$icon = self::sanitize_icon( sanitize_text_field( wp_unslash( $_POST[ self::FIELD_NAME ] ) ) );
		if ( '' === $icon ) {
			delete_term_meta( (int) $term_id, self::META_KEY );
			return;
		}

		update_term_meta( (int) $term_id, self::META_KEY, $icon );
	}

	/** Get a stored icon class. */
	public static function get( int $term_id ): string {
		$icon = get_term_meta( $term_id, self::META_KEY, true );

		return is_string( $icon ) ? self::sanitize_icon( $icon ) : '';
	}

	/** Set an icon from a trusted workflow such as CSV import. */
	public static function set( int $term_id, string $icon ): bool {
		$icon = self::sanitize_icon( $icon );
		if ( '' === $icon ) {
			return false;
		}

		return false !== update_term_meta( $term_id, self::META_KEY, $icon );
	}

	/** The CSS classes that draw an icon: dashicons-* gets the dashicons base class, fa-* defaults to solid. */
	public static function css_class( string $icon ): string {
		if ( '' === $icon ) {
			return '';
		}
		if ( 0 === strpos( $icon, 'dashicons-' ) ) {
			return 'dashicons ' . $icon;
		}
		if ( 0 === strpos( $icon, 'fa-' ) && ! preg_match( '/(^| )(fa|fas|far|fab|fa-solid|fa-regular|fa-brands)( |$)/', $icon ) ) {
			return 'fa-solid ' . $icon;
		}

		return $icon;
	}

	/** Icon markup: a Dashicon renders in the admin; other classes (Font Awesome etc.) render if that font is loaded. */
	private static function glyph( string $icon ): string {
		if ( '' === $icon ) {
			return '';
		}
		$class = self::css_class( $icon );

		return '<span class="' . esc_attr( $class ) . '" aria-hidden="true" style="margin-right:6px;vertical-align:middle;"></span>';
	}

	/** Keep icon class names only: letters, digits, dash and underscore, space separated. */
	public static function sanitize_icon( string $icon ): string {
		$icon = strtolower( trim( $icon ) );
		if ( '' === $icon || strlen( $icon ) > 100 ) {
			return '';
		}

		return 1 === preg_match( '/^[a-z0-9_-]+( [a-z0-9_-]+)*$/', $icon ) ? $icon : '';
	}
}
