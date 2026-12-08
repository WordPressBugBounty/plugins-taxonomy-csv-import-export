<?php

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TaxonomyCreator {

	const OPTION_KEY = 'taxocsie_custom_taxonomies';

	public static function init() {
		$self = new self();
		add_action( 'init', array( $self, 'register_saved_taxonomies' ), 5 );
		add_action( 'wp_ajax_taxocsie_save_taxonomy', array( $self, 'handle_ajax_save_taxonomy' ) );
		add_action( 'wp_ajax_taxocsie_delete_taxonomy', array( $self, 'handle_ajax_delete_taxonomy' ) );
		add_action( 'wp_ajax_taxocsie_delete_taxonomies', array( $self, 'handle_ajax_delete_taxonomies' ) );
	}

	public function register_saved_taxonomies() {
		$taxonomies = get_option( self::OPTION_KEY, array() );
		foreach ( $taxonomies as $slug => $data ) {
			if ( taxonomy_exists( $slug ) ) {
				continue;
			}
			register_taxonomy(
				$slug,
				$data['post_types'],
				array(
					'labels'       => self::build_labels( (string) $data['label'], (string) ( $data['singular_label'] ?? $data['label'] ), (bool) $data['hierarchical'] ),
					'description'  => $data['description'] ?? '',
					'hierarchical' => (bool) $data['hierarchical'],
					'public'       => true,
					'show_ui'      => true,
					'show_in_menu' => true,
					'show_in_rest' => true,
					'rewrite'      => array( 'slug' => $slug ),
				)
			);
		}
	}

	/**
	 * Full label set for a registered taxonomy.
	 *
	 * With only name and singular_name, WordPress fills every other label with its
	 * "Category" (hierarchical) or "Tag" wording, so a "Topics" taxonomy would show
	 * "Add Category" and "Search Categories".
	 *
	 * @param string $plural       Plural label, for example "Topics".
	 * @param string $singular     Singular label, for example "Topic".
	 * @param bool   $hierarchical Whether the taxonomy behaves like categories.
	 * @return array<string,string>
	 */
	public static function build_labels( string $plural, string $singular, bool $hierarchical ): array {
		$plural   = '' !== $plural ? $plural : $singular;
		$singular = '' !== $singular ? $singular : $plural;
		/* translators: %s: plural taxonomy label, for example Topics. */
		$search = sprintf( __( 'Search %s', 'taxonomy-csv-import-export' ), $plural );
		$labels = array(
			'name'                       => $plural,
			'singular_name'              => $singular,
			'menu_name'                  => $plural,
			'search_items'               => $search,
			/* translators: %s: plural taxonomy label. */
			'all_items'                  => sprintf( __( 'All %s', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: singular taxonomy label. */
			'edit_item'                  => sprintf( __( 'Edit %s', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'view_item'                  => sprintf( __( 'View %s', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'update_item'                => sprintf( __( 'Update %s', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'add_new_item'               => sprintf( __( 'Add %s', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'new_item_name'              => sprintf( __( 'New %s Name', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: plural taxonomy label. */
			'not_found'                  => sprintf( __( 'No %s found.', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: plural taxonomy label. */
			'no_terms'                   => sprintf( __( 'No %s', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: singular taxonomy label. */
			'filter_by_item'             => sprintf( __( 'Filter by %s', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: plural taxonomy label. */
			'items_list'                 => sprintf( __( '%s list', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: plural taxonomy label. */
			'items_list_navigation'      => sprintf( __( '%s list navigation', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: plural taxonomy label. */
			'back_to_items'              => sprintf( __( '&larr; Go to %s', 'taxonomy-csv-import-export' ), $plural ),
			/* translators: %s: singular taxonomy label. */
			'item_link'                  => sprintf( __( '%s Link', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'item_link_description'      => sprintf( __( 'A link to a %s.', 'taxonomy-csv-import-export' ), $singular ),
			/* translators: %s: singular taxonomy label. */
			'name_admin_bar'             => $singular,
		);
		if ( $hierarchical ) {
			/* translators: %s: singular taxonomy label. */
			$labels['parent_item'] = sprintf( __( 'Parent %s', 'taxonomy-csv-import-export' ), $singular );
			/* translators: %s: singular taxonomy label. */
			$labels['parent_item_colon'] = sprintf( __( 'Parent %s:', 'taxonomy-csv-import-export' ), $singular );
		} else {
			/* translators: %s: plural taxonomy label. */
			$labels['popular_items'] = sprintf( __( 'Popular %s', 'taxonomy-csv-import-export' ), $plural );
			/* translators: %s: plural taxonomy label. */
			$labels['separate_items_with_commas'] = sprintf( __( 'Separate %s with commas', 'taxonomy-csv-import-export' ), $plural );
			/* translators: %s: plural taxonomy label. */
			$labels['add_or_remove_items'] = sprintf( __( 'Add or remove %s', 'taxonomy-csv-import-export' ), $plural );
			/* translators: %s: plural taxonomy label. */
			$labels['choose_from_most_used'] = sprintf( __( 'Choose from the most used %s', 'taxonomy-csv-import-export' ), $plural );
			/* translators: %s: plural taxonomy label. */
			$labels['most_used'] = sprintf( __( 'Most Used %s', 'taxonomy-csv-import-export' ), $plural );
		}
		return $labels;
	}

	public function handle_ajax_save_taxonomy() {
		check_ajax_referer( 'taxocsie_save_taxonomy', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$label          = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
		$singular_label = sanitize_text_field( wp_unslash( $_POST['singular_label'] ?? '' ) );
		$slug           = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
		$description    = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
		$hierarchical   = ! empty( $_POST['hierarchical'] ) && $_POST['hierarchical'] === '1';
		$original_slug  = sanitize_key( wp_unslash( $_POST['original_slug'] ?? '' ) );
		$post_types     = isset( $_POST['post_types'] )
			? array_values( array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) ) )
			: array();

		if ( empty( $label ) ) {
			wp_send_json_error( __( 'Label is required.', 'taxonomy-csv-import-export' ) );
		}
		if ( empty( $slug ) ) {
			wp_send_json_error( __( 'Slug is required.', 'taxonomy-csv-import-export' ) );
		}
		if ( empty( $post_types ) ) {
			wp_send_json_error( __( 'Please select at least one post type.', 'taxonomy-csv-import-export' ) );
		}

		$saved   = get_option( self::OPTION_KEY, array() );
		$is_edit = ! empty( $original_slug );

		if ( $is_edit && ! isset( $saved[ $original_slug ] ) ) {
			wp_send_json_error( __( 'The taxonomy you are editing could not be found.', 'taxonomy-csv-import-export' ) );
		}
		if ( isset( $saved[ $slug ] ) && ( ! $is_edit || $slug !== $original_slug ) ) {
			wp_send_json_error( __( 'A custom taxonomy with this slug already exists.', 'taxonomy-csv-import-export' ) );
		}
		if ( taxonomy_exists( $slug ) && ( ! $is_edit || $slug !== $original_slug ) ) {
			wp_send_json_error( __( 'This slug is already used by WordPress or another plugin.', 'taxonomy-csv-import-export' ) );
		}

		if ( $is_edit && $slug !== $original_slug ) {
			unset( $saved[ $original_slug ] );
		}

		$saved[ $slug ] = array(
			'label'          => $label,
			'singular_label' => $singular_label ?: $label,
			'description'    => $description,
			'hierarchical'   => $hierarchical,
			'post_types'     => $post_types,
		);

		update_option( self::OPTION_KEY, $saved );

		wp_send_json_success(
			array(
				'slug'           => $slug,
				'original_slug'  => $original_slug,
				'label'          => $label,
				'singular_label' => $singular_label ?: $label,
				'description'    => $description,
				'hierarchical'   => $hierarchical,
				'post_types'     => $post_types,
				'updated'        => $is_edit,
			)
		);
	}

	public function handle_ajax_delete_taxonomy() {
		check_ajax_referer( 'taxocsie_delete_taxonomy', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$slug = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
		if ( empty( $slug ) ) {
			wp_send_json_error( __( 'Invalid slug.', 'taxonomy-csv-import-export' ) );
		}

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! isset( $saved[ $slug ] ) ) {
			wp_send_json_error( __( 'Taxonomy not found.', 'taxonomy-csv-import-export' ) );
		}

		unset( $saved[ $slug ] );
		update_option( self::OPTION_KEY, $saved );

		wp_send_json_success( array( 'slug' => $slug ) );
	}

	/** Delete selected plugin-managed taxonomies in one update. */
	public function handle_ajax_delete_taxonomies() {
		check_ajax_referer( 'taxocsie_delete_taxonomies', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$requested = isset( $_POST['slugs'] ) ? wp_unslash( $_POST['slugs'] ) : array();
		if ( ! is_array( $requested ) || empty( $requested ) ) {
			wp_send_json_error( __( 'Select at least one taxonomy.', 'taxonomy-csv-import-export' ) );
		}

		$slugs = array();
		foreach ( $requested as $requested_slug ) {
			if ( ! is_string( $requested_slug ) || '' === $requested_slug ) {
				wp_send_json_error( __( 'Invalid taxonomy selection.', 'taxonomy-csv-import-export' ) );
			}
			$slug = sanitize_key( $requested_slug );
			if ( '' === $slug || $slug !== $requested_slug ) {
				wp_send_json_error( __( 'Invalid taxonomy selection.', 'taxonomy-csv-import-export' ) );
			}
			$slugs[ $slug ] = $slug;
		}

		$saved = get_option( self::OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( $slugs as $slug ) {
			if ( ! isset( $saved[ $slug ] ) ) {
				wp_send_json_error( __( 'One or more selected taxonomies were not found. Refresh the page and try again.', 'taxonomy-csv-import-export' ) );
			}
		}

		foreach ( $slugs as $slug ) {
			unset( $saved[ $slug ] );
		}
		update_option( self::OPTION_KEY, $saved );

		wp_send_json_success( array( 'slugs' => array_values( $slugs ) ) );
	}

	public static function get_saved() {
		return (array) get_option( self::OPTION_KEY, array() );
	}
}
