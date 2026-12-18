<?php

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use TaxoCSIE\Helper;
use TaxoCSIE\Premium\TermImageManager;
use TaxoCSIE\Premium\Admin\TermMetaTransfer;

class Admin {

	private function can_use_taxonomy( string $taxonomy, string $capability = 'manage_terms' ): bool {
		$object = taxonomy_exists( $taxonomy ) ? get_taxonomy( $taxonomy ) : false;
		return $object instanceof \WP_Taxonomy
			&& ! empty( $object->cap->$capability )
			&& current_user_can( $object->cap->$capability );
	}

	public static function init() {
		$self = new self();
		add_action( 'admin_init', array( $self, 'handle_taxocsie_import_export' ) );
		add_action( 'admin_post_taxocsie_export_users', array( $self, 'taxocsie_export_users' ) );
		add_action( 'admin_head', array( $self, 'taxocsie_admin_notice_remove' ), PHP_INT_MAX );
		add_action( 'in_admin_header', array( $self, 'taxocsie_admin_notice_remove' ), PHP_INT_MAX );
		add_action( 'wp_ajax_taxocsie_preview_export', array( $self, 'handle_preview_export' ) );
		add_action( 'wp_ajax_taxocsie_get_parent_terms', array( $self, 'handle_get_parent_terms' ) );
		add_action( 'wp_ajax_taxocsie_ajax_create_term', array( $self, 'handle_ajax_create_term' ) );
		add_action( 'wp_ajax_taxocsie_mass_get_terms', array( $self, 'handle_mass_get_terms' ) );
		add_action( 'wp_ajax_taxocsie_mass_update_terms', array( $self, 'handle_mass_update_terms' ) );
		add_action( 'wp_ajax_taxocsie_mass_preview_terms', array( $self, 'handle_mass_preview_terms' ) );
		add_action( 'wp_ajax_taxocsie_mass_set_parent', array( $self, 'handle_mass_set_parent' ) );
		add_action( 'wp_ajax_taxocsie_check_import', array( $self, 'handle_check_import' ) );

		// NEW: Add AJAX handler for demo generator
		add_action( 'wp_ajax_taxocsie_ajax_demo_generate', array( $self, 'handle_ajax_demo_generate' ) );
	}

	public function handle_taxocsie_import_export() {
		if ( isset( $_POST['taxonomy_export_csv'] ) ) {
			$this->taxocsie_export_csv();
		} elseif ( isset( $_POST['taxonomy_import_csv'] ) && isset( $_FILES['csv_file'] ) ) {
			if ( isset( $_POST['tcie_dry_run'] ) ) {
				wp_die( esc_html__( 'The legacy dry-run importer is unavailable. Use Advanced Import instead.', 'taxonomy-csv-import-export' ) );
			}

			$this->taxocsie_import_csv();
		} elseif ( isset( $_POST['taxocsie_import_users'] ) && isset( $_FILES['taxocsie_import_file'] ) ) {
			$this->taxocsie_import_users();
		} elseif ( isset( $_POST['taxocsie_create_term'] ) ) {
			$this->taxocsie_create_term();
		}
	}

	/**
	 * Validate and return a safe CSV upload temp path.
	 *
	 * @param string $field_name Uploaded file field name.
	 * @return string|false Temp file path or false.
	 */
	private function validate_csv_upload( $field_name = 'csv_file' ) {
		if ( ! isset( $_FILES[ $field_name ] ) || ! is_array( $_FILES[ $field_name ] ) ) {
			return false;
		}

		if ( empty( $_FILES[ $field_name ]['tmp_name'] ) || ! is_uploaded_file( $_FILES[ $field_name ]['tmp_name'] ) ) {
			return false;
		}

		if ( ! empty( $_FILES[ $field_name ]['error'] ) ) {
			return false;
		}

		$basename = isset( $_FILES[ $field_name ]['name'] ) ? sanitize_file_name( wp_basename( wp_unslash( $_FILES[ $field_name ]['name'] ) ) ) : '';
		$filetype = wp_check_filetype(
			$basename,
			array(
				'csv' => 'text/csv',
				'txt' => 'text/plain',
			)
		);
		if ( ! in_array( $filetype['ext'], array( 'csv', 'txt' ), true ) ) {
			return false;
		}

		if ( ! file_exists( $_FILES[ $field_name ]['tmp_name'] ) || ! is_readable( $_FILES[ $field_name ]['tmp_name'] ) ) {
			return false;
		}

		return $_FILES[ $field_name ]['tmp_name'];
	}

	public function taxocsie_export_csv() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'taxonomy_csv_export', 'taxonomy_csv_export_nonce' ) ) {
			wp_die( 'Unauthorized export request.' );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$taxonomy = isset( $_POST['taxocsie_type'] ) && is_scalar( $_POST['taxocsie_type'] )
			? sanitize_key( wp_unslash( $_POST['taxocsie_type'] ) )
			: '';
		if ( ! $this->can_use_taxonomy( $taxonomy ) ) {
			wp_die( 'Invalid taxonomy.' );
		}

		$include_images = isset( $_POST['taxocsie_include_images'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['taxocsie_include_images'] ) )
			&& class_exists( TermImageManager::class )
			&& TermImageManager::is_available();

		$terms = TermQueryFilters::get_terms( $taxonomy, $_POST );

		if ( is_wp_error( $terms ) ) {
			wp_die( esc_html__( 'Unable to export taxonomy terms.', 'taxonomy-csv-import-export' ) );
		}

		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="' . $taxonomy . '-terms.csv"' );

		$output        = fopen( 'php://output', 'w' );
		$include_icons = TermIcons::transfer_available();
		$headers       = array( 'name', 'slug', 'description', 'parent_slug', 'custom_link' );
		if ( $include_icons ) {
			$headers[] = 'icon';
		}
		if ( $include_images ) {
			$headers[] = 'image_source';
		}
		$include_keywords = AddonSettings::is_enabled( 'auto_links' );
		if ( $include_keywords ) {
			$headers[] = 'auto_link_keywords';
		}
		// Custom term meta keys (Settings) export as one column per key.
		$meta_columns = class_exists( TermMetaTransfer::class ) ? TermMetaTransfer::custom_meta_fields() : array();
		// Read-only reference columns; every import ignores them.
		$headers[] = 'term_id';
		$headers[] = 'count';
		foreach ( $meta_columns as $meta_field ) {
			$headers[] = $meta_field['key'];
		}
		fputcsv( $output, $headers, ',', '"', '' );

		foreach ( $terms as $term ) {
			$parent_term = $term->parent ? get_term( $term->parent, $taxonomy ) : null;
			$parent_slug = $parent_term instanceof \WP_Term ? $parent_term->slug : '';
			$row         = array( Helper::term_text( $term->name ), $term->slug, Helper::term_text( $term->description ), $parent_slug, TermCustomLinks::get( (int) $term->term_id ) );
			if ( $include_icons ) {
				$row[] = TermIcons::get( (int) $term->term_id );
			}
			if ( $include_images ) {
				$row[] = TermImageManager::get_source( (int) $term->term_id, $taxonomy );
			}
			if ( $include_keywords ) {
				$row[] = TermAutoLinkKeywords::to_cell( (int) $term->term_id );
			}
			$row[] = (int) $term->term_id;
			$row[] = (int) $term->count;
			foreach ( $meta_columns as $meta_field ) {
				$meta_value = get_term_meta( (int) $term->term_id, $meta_field['key'], true );
				$row[]      = is_scalar( $meta_value ) ? (string) $meta_value : '';
			}
			fputcsv( $output, array_map( array( Helper::class, 'csv_safe_cell' ), $row ), ',', '"', '' );
		}
		Dashboard::increment( Dashboard::EXPORTED_ITEMS, count( $terms ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
		exit;
	}

	/**
	 * Read an uploaded CSV with the submitted column mapping.
	 *
	 * @return array{headers: string[], builder_dest: array, rows: array[], order: int[], hierarchical: bool, unnamed: int}|\WP_Error
	 */
	private function read_import_csv( string $path, string $taxonomy ) {
		// Excel files may use semicolons or tabs and UTF-16 or Windows-1252 text.
		$csv = CsvReader::open( $path );
		if ( false === $csv ) {
			return new \WP_Error( 'taxocsie_csv', __( 'The CSV file could not be opened.', 'taxonomy-csv-import-export' ) );
		}
		$handle    = $csv['handle'];
		$delimiter = $csv['delimiter'];

		$raw_headers = fgetcsv( $handle, 0, $delimiter, '"', '' );
		if ( ! is_array( $raw_headers ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new \WP_Error( 'taxocsie_csv', __( 'The CSV file is empty.', 'taxonomy-csv-import-export' ) );
		}

		$aliases      = array(
			'name'               => 'name',
			'term_name'          => 'name',
			'title'              => 'name',
			'slug'               => 'slug',
			'term_slug'          => 'slug',
			'description'        => 'description',
			'desc'               => 'description',
			'parent'             => 'parent_slug',
			'parent_slug'        => 'parent_slug',
			'image'              => 'image_source',
			'image_url'          => 'image_source',
			'image_source'       => 'image_source',
			'custom_link'        => 'custom_link',
			'custom_url'         => 'custom_link',
			'term_link'          => 'custom_link',
			'icon'               => 'icon',
			'term_icon'          => 'icon',
			'dashicon'           => 'icon',
			'auto_link_keywords' => 'auto_link_keywords',
			'keywords'           => 'auto_link_keywords',
			'synonyms'           => 'auto_link_keywords',
			'term_path'          => 'path',
			'category_path'      => 'path',
		);
		$destinations = array( 'name', 'slug', 'description', 'parent_slug', 'image_source', 'custom_link', 'icon', 'auto_link_keywords', 'path' );
		if ( ! TermIcons::transfer_available() ) {
			// Icon import is a Pro feature.
			$destinations = array_values( array_diff( $destinations, array( 'icon' ) ) );
			$aliases      = array_diff( $aliases, array( 'icon' ) );
		}
		if ( ! ( class_exists( TermImageManager::class ) && TermImageManager::is_available() ) ) {
			// Term image import is a Pro feature.
			$destinations = array_values( array_diff( $destinations, array( 'image_source' ) ) );
			$aliases      = array_diff( $aliases, array( 'image_source' ) );
		}

		// Pro Field Builder fields of this taxonomy are extra destinations named "field_<key>".
		$builder_dest = array();
		if ( class_exists( TermMetaTransfer::class ) ) {
			foreach ( TermMetaTransfer::builder_fields( $taxonomy ) as $builder_field ) {
				$builder_dest[ 'field_' . $builder_field['field'] ] = $builder_field;
				$destinations[]                                     = 'field_' . $builder_field['field'];
				// A column named like the field key, its label, or "field:key" maps automatically.
				foreach ( array( $builder_field['field'], str_replace( '-', '_', sanitize_title( $builder_field['label'] ) ), 'field:' . $builder_field['field'] ) as $alias ) {
					if ( '' !== $alias && ! isset( $aliases[ $alias ] ) ) {
						$aliases[ $alias ] = 'field_' . $builder_field['field'];
					}
				}
			}
		}
		// Custom term meta keys from Settings: destinations "meta_<key>", matched by "<key>" or "meta:<key>".
		if ( class_exists( TermMetaTransfer::class ) ) {
			foreach ( TermMetaTransfer::custom_meta_fields() as $destination => $meta_field ) {
				$builder_dest[ $destination ] = $meta_field;
				$destinations[]               = $destination;
				foreach ( array( $meta_field['key'], 'meta:' . $meta_field['key'] ) as $alias ) {
					$alias = str_replace( array( ' ', '-' ), '_', strtolower( $alias ) );
					if ( ! isset( $aliases[ $alias ] ) ) {
						$aliases[ $alias ] = $destination;
					}
				}
			}
		}
		$submitted_mapping = isset( $_POST['column_mapping'] ) && is_array( $_POST['column_mapping'] )
			? wp_unslash( $_POST['column_mapping'] )
			: array();
		$headers           = array();
		foreach ( $raw_headers as $index => $header ) {
			$header = (string) $header;
			if ( 0 === $index ) {
				$header = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$key    = str_replace( array( ' ', '-' ), '_', strtolower( trim( $header ) ) );
			$mapped = isset( $aliases[ $key ] ) ? $aliases[ $key ] : 'ignore';

			if ( array_key_exists( $index, $submitted_mapping ) && is_scalar( $submitted_mapping[ $index ] ) ) {
				$mapped = sanitize_key( (string) $submitted_mapping[ $index ] );
			}

			if ( 'ignore' === $mapped || '' === $mapped ) {
				$headers[] = 'ignored_' . $index;
				continue;
			}

			if ( ! in_array( $mapped, $destinations, true ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return new \WP_Error( 'taxocsie_csv', __( 'The submitted column mapping is invalid.', 'taxonomy-csv-import-export' ) );
			}

			if ( in_array( $mapped, $headers, true ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return new \WP_Error( 'taxocsie_csv', __( 'Each import field can only be mapped once.', 'taxonomy-csv-import-export' ) );
			}

			$headers[] = $mapped;
		}

		if ( ! in_array( 'name', $headers, true ) && ! in_array( 'path', $headers, true ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new \WP_Error( 'taxocsie_csv', __( 'The CSV must include a name or term path column.', 'taxonomy-csv-import-export' ) );
		}

		$rows         = array();
		$unnamed      = 0;
		$hierarchical = is_taxonomy_hierarchical( $taxonomy );

		while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) {
			$row = array_map( array( Helper::class, 'csv_original_cell' ), $row );
			if ( array() === array_filter(
				$row,
				static function ( $value ) {
					return '' !== trim( (string) $value ); }
			) ) {
				continue;
			}

			$data = array();
			foreach ( $headers as $index => $header ) {
				if ( 0 !== strpos( $header, 'ignored_' ) ) {
					$data[ $header ] = isset( $row[ $index ] ) ? $row[ $index ] : '';
				}
			}

			// "Clothing > Men > Shirts": the last part is the term, earlier parts are its parents.
			$term_path = array_values( array_filter( array_map( 'sanitize_text_field', Helper::split_term_path( (string) ( $data['path'] ?? '' ) ) ), 'strlen' ) );
			$name      = sanitize_text_field( $data['name'] ?? '' );
			if ( '' === $name && $term_path ) {
				$name = end( $term_path );
			}
			if ( empty( $name ) ) {
				++$unnamed;
				continue;
			}
			$ancestors = $hierarchical ? array_slice( $term_path, 0, -1 ) : array();

			$slug   = sanitize_title( $data['slug'] ?? '' );
			$rows[] = array(
				'name'               => $name,
				'slug'               => $slug,
				'slug_key'           => $term_path ? self::path_key( array_merge( $ancestors, array( $name ) ) ) : ( '' !== $slug ? $slug : sanitize_title( $name ) ),
				'description'        => sanitize_textarea_field( $data['description'] ?? '' ),
				'parent_slug'        => sanitize_title( $data['parent_slug'] ?? '' ),
				'parent_key'         => $term_path ? self::path_key( $ancestors ) : sanitize_title( $data['parent_slug'] ?? '' ),
				'has_path'           => (bool) $term_path,
				'ancestors'          => $ancestors,
				'image_source'       => sanitize_text_field( $data['image_source'] ?? '' ),
				'custom_link'        => sanitize_text_field( $data['custom_link'] ?? '' ),
				'icon'               => sanitize_text_field( $data['icon'] ?? '' ),
				'auto_link_keywords' => (string) ( $data['auto_link_keywords'] ?? '' ),
				'fields'             => array_intersect_key( array_map( 'strval', $data ), $builder_dest ),
			);
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// A path row waits for its nearest ancestor row in the file, not only its direct parent.
		$row_keys = array_fill_keys( array_column( $rows, 'slug_key' ), true );
		foreach ( $rows as &$item ) {
			for ( $depth = count( $item['ancestors'] ); $item['has_path'] && $depth > 1; $depth-- ) {
				$key = self::path_key( array_slice( $item['ancestors'], 0, $depth ) );
				if ( isset( $row_keys[ $key ] ) ) {
					break;
				}
				$item['parent_key'] = self::path_key( array_slice( $item['ancestors'], 0, $depth - 1 ) );
			}
		}
		unset( $item );

		/*
		* Create parents listed later in the file before their children.
		*/
		$order = $hierarchical
			? Helper::parent_first_order(
				array_map(
					static function ( $item ) {
						return array(
							'slug'   => $item['slug_key'],
							'parent' => $item['parent_key'],
						);
					},
					$rows
				)
			)
			: array_keys( $rows );

		return array(
			'headers'      => $headers,
			'builder_dest' => $builder_dest,
			'rows'         => $rows,
			'order'        => $order,
			'hierarchical' => $hierarchical,
			'unnamed'      => $unnamed,
		);
	}

	/** Say what the CSV import would do. Read-only; the import itself runs the same checks again. */
	public function handle_check_import(): void {
		check_ajax_referer( 'taxonomy_csv_import', 'taxonomy_csv_import_nonce' );

		$taxonomy   = isset( $_POST['taxocsie_type'] ) ? sanitize_text_field( wp_unslash( $_POST['taxocsie_type'] ) ) : '';
		$csv_upload = $this->validate_csv_upload( 'csv_file' );
		if ( ! current_user_can( 'manage_options' ) || ! $this->can_use_taxonomy( $taxonomy ) || ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) || false === $csv_upload ) {
			wp_send_json_error( array( 'message' => __( 'The file could not be checked.', 'taxonomy-csv-import-export' ) ), 400 );
		}
		$file = $this->read_import_csv( $csv_upload, $taxonomy );
		if ( is_wp_error( $file ) ) {
			wp_send_json_error( array( 'message' => $file->get_error_message() ), 400 );
		}

		$plan     = new ImportPlan( $taxonomy );
		$new      = 0;
		$existing = 0;
		$too_long = 0;
		foreach ( $file['order'] as $row_index ) {
			$row       = $file['rows'][ $row_index ];
			$parent_id = 0;
			if ( $row['has_path'] ) {
				foreach ( $row['ancestors'] as $ancestor ) {
					$found = $plan->id_by_name( $ancestor, $parent_id );
					if ( ! $found ) {
						$found = $plan->add( $ancestor, '', $parent_id );
						++$new;
					}
					$parent_id = $found;
				}
				$found = $plan->id_by_name( $row['name'], $file['hierarchical'] ? $parent_id : null );
			} else {
				$parent_id = $plan->id_by_slug( $row['parent_slug'] );
				$found     = $plan->id_by_name( $row['name'], $file['hierarchical'] && $parent_id ? $parent_id : null );
			}
			if ( $found || $plan->id_by_slug( $row['slug'] ) ) {
				++$existing;
				continue;
			}
			// The name column of the terms table holds 200 characters; WordPress refuses longer names.
			if ( mb_strlen( $row['name'] ) > 200 ) {
				++$too_long;
				continue;
			}
			$plan->add( $row['name'], $row['slug'], $parent_id );
			++$new;
		}

		wp_send_json_success(
			array(
				'new'     => $new,
				'updated' => 0,
				'skipped' => $existing + $file['unnamed'] + $too_long,
				'reasons' => self::skip_reasons( $existing, $file['unnamed'], $too_long ),
			)
		);
	}

	/**
	 * Why rows will be skipped, in words.
	 *
	 * @return string[]
	 */
	private static function skip_reasons( int $existing, int $unnamed, int $too_long ): array {
		$reasons = array();
		if ( $existing ) {
			/* translators: %d: number of rows. */
			$reasons[] = sprintf( __( 'already exist: %d', 'taxonomy-csv-import-export' ), $existing );
		}
		if ( $unnamed ) {
			/* translators: %d: number of rows. */
			$reasons[] = sprintf( __( 'name is empty: %d', 'taxonomy-csv-import-export' ), $unnamed );
		}
		if ( $too_long ) {
			/* translators: %d: number of rows. */
			$reasons[] = sprintf( __( 'name is too long: %d', 'taxonomy-csv-import-export' ), $too_long );
		}
		return $reasons;
	}

	public function taxocsie_import_csv() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'taxonomy_csv_import', 'taxonomy_csv_import_nonce' ) ) {
			wp_die( 'Unauthorized import request.' );
		}

		$taxonomy = isset( $_POST['taxocsie_type'] )
			? sanitize_text_field( wp_unslash( $_POST['taxocsie_type'] ) )
			: '';

		$csv_upload = $this->validate_csv_upload( 'csv_file' );

		if ( ! $this->can_use_taxonomy( $taxonomy ) || ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) || false === $csv_upload ) {
			wp_die( 'Invalid import request.' );
		}

		$file = $this->read_import_csv( $csv_upload, $taxonomy );
		if ( is_wp_error( $file ) ) {
			wp_die( esc_html( $file->get_error_message() ) );
		}
		$headers      = $file['headers'];
		$builder_dest = $file['builder_dest'];
		$rows         = $file['rows'];
		$order        = $file['order'];
		$hierarchical = $file['hierarchical'];

		$images_available = class_exists( TermImageManager::class ) && TermImageManager::is_available();
		$has_image_column = in_array( 'image_source', $headers, true );
		$has_link_column  = in_array( 'custom_link', $headers, true );
		$has_icon_column  = in_array( 'icon', $headers, true );
		$imported         = array();
		$skipped          = array();
		$image_errors     = array();
		$link_errors      = array();
		$field_errors     = array();
		$field_saved      = 0;

		// Extra report columns: auto link keywords, Field Builder fields and custom meta mapped in this file.
		$extra_columns = array();
		if ( in_array( 'auto_link_keywords', $headers, true ) ) {
			$extra_columns['auto_link_keywords'] = __( 'Auto Link Keywords', 'taxonomy-csv-import-export' );
		}
		foreach ( $builder_dest as $destination => $extra_field ) {
			if ( in_array( $destination, $headers, true ) ) {
				$extra_columns[ $destination ] = 0 === strpos( $destination, 'meta_' ) ? $extra_field['key'] : $extra_field['label'];
			}
		}
		$extra_blank = array_fill( 0, count( $extra_columns ), '' );

		$created_ids = array();
		$sequence    = 0;
		foreach ( $order as $row_index ) {
			$name         = $rows[ $row_index ]['name'];
			$slug         = $rows[ $row_index ]['slug'];
			$description  = $rows[ $row_index ]['description'];
			$parent_slug  = $rows[ $row_index ]['parent_slug'];
			$image_source = $rows[ $row_index ]['image_source'];
			$custom_link  = $rows[ $row_index ]['custom_link'];
			$parent_id    = 0;

			/*
			* Resolve a term path, creating missing parents level by level.
			*/
			if ( $rows[ $row_index ]['has_path'] ) {
				$path_failed = false;
				foreach ( $rows[ $row_index ]['ancestors'] as $ancestor ) {
					$found = term_exists( $ancestor, $taxonomy, $parent_id );
					if ( $found ) {
						$parent_id = (int) $found['term_id'];
						continue;
					}
					$created = wp_insert_term( $ancestor, $taxonomy, array( 'parent' => $parent_id ) );
					if ( is_wp_error( $created ) ) {
						$path_failed = true;
						break;
					}
					$created_term  = get_term( (int) $created['term_id'], $taxonomy );
					$created_ids[] = (int) $created['term_id'];
					$imported[]    = array( $row_index, $sequence++, array_merge( $this->import_display_row( $ancestor, $created_term instanceof \WP_Term ? $created_term->slug : '', '', $this->term_slug( $parent_id, $taxonomy ), $has_link_column, $has_image_column, '', '', $has_icon_column ), $extra_blank ) );
					$parent_id     = (int) $created['term_id'];
				}
				$parent_slug = $this->term_slug( $parent_id, $taxonomy );
				$display_row = array_merge( $this->import_display_row( $name, $slug, $description, $parent_slug, $has_link_column, $has_image_column, $custom_link, $image_source, $has_icon_column, $rows[ $row_index ]['icon'] ), $this->import_extra_cells( $extra_columns, $rows[ $row_index ] ) );

				if ( $path_failed ) {
					$skipped[] = array( $row_index, $sequence++, $display_row );
					continue;
				}

				// A path names one exact position, so only that level is checked.
				$existing_term = $hierarchical
					? term_exists( $name, $taxonomy, $parent_id )
					: term_exists( $name, $taxonomy );
			} else {
				$display_row = array_merge( $this->import_display_row( $name, $slug, $description, $parent_slug, $has_link_column, $has_image_column, $custom_link, $image_source, $has_icon_column, $rows[ $row_index ]['icon'] ), $this->import_extra_cells( $extra_columns, $rows[ $row_index ] ) );

				/*
				* Resolve parent slug to ID.
				*/
				if ( ! empty( $parent_slug ) ) {
					$parent_term = get_term_by(
						'slug',
						$parent_slug,
						$taxonomy
					);

					if ( $parent_term && ! is_wp_error( $parent_term ) ) {
						$parent_id = (int) $parent_term->term_id;
					}
				}

				/*
				* Check if term already exists by name. A resolved parent limits the
				* check to its children, so equal names under different parents import.
				*/
				$existing_term = $hierarchical && $parent_id
					? term_exists( $name, $taxonomy, $parent_id )
					: term_exists( $name, $taxonomy );
			}

			if ( $existing_term ) {
				$skipped[] = array( $row_index, $sequence++, $display_row );
				continue;
			}

			/*
			* Check if term already exists by slug.
			*/
			if ( ! empty( $slug ) ) {
				$existing_slug = get_term_by(
					'slug',
					$slug,
					$taxonomy
				);

				if ( $existing_slug && ! is_wp_error( $existing_slug ) ) {
					$skipped[] = array( $row_index, $sequence++, $display_row );
					continue;
				}
			}

			/*
			* Insert only unique terms.
			*/
			$inserted = wp_insert_term(
				$name,
				$taxonomy,
				array(
					'slug'        => $slug,
					'description' => $description,
					'parent'      => $parent_id,
				)
			);

			if ( is_wp_error( $inserted ) ) {
				$skipped[] = array( $row_index, $sequence++, $display_row );
				continue;
			}
			$created_ids[] = (int) $inserted['term_id'];

			if ( $images_available && '' !== $image_source ) {
				$image_result = TermImageManager::import_from_source( (int) $inserted['term_id'], $taxonomy, $image_source, $name );
				if ( is_wp_error( $image_result ) ) {
					$image_errors[] = array(
						'term'    => $name,
						'message' => $image_result->get_error_message(),
					);
				}
			}

			if ( '' !== $custom_link ) {
				$normalized_link = TermCustomLinks::sanitize_link( $custom_link );
				if ( '' === $normalized_link || ! TermCustomLinks::set( (int) $inserted['term_id'], $normalized_link ) ) {
					$link_errors[] = array(
						'term'    => $name,
						'message' => __( 'The custom link is not a valid HTTP or HTTPS URL.', 'taxonomy-csv-import-export' ),
					);
				}
			}

			if ( '' !== trim( $rows[ $row_index ]['icon'] ) ) {
				TermIcons::set( (int) $inserted['term_id'], $rows[ $row_index ]['icon'] );
			}

			if ( '' !== trim( $rows[ $row_index ]['auto_link_keywords'] ) ) {
				TermAutoLinkKeywords::set( (int) $inserted['term_id'], $rows[ $row_index ]['auto_link_keywords'] );
			}

			// Pro Field Builder values: validated like Term Meta Transfer; a rejected value only warns.
			foreach ( $rows[ $row_index ]['fields'] as $destination => $raw_value ) {
				$builder_field = $builder_dest[ $destination ];
				$clean_value   = TermMetaTransfer::clean_value( $raw_value, $builder_field );
				if ( is_wp_error( $clean_value ) ) {
					$field_errors[] = array(
						'term'    => $name,
						'message' => $builder_field['label'] . ': ' . $clean_value->get_error_message(),
					);
				} elseif ( 'meta' === $builder_field['kind'] && ! current_user_can( 'edit_term_meta', (int) $inserted['term_id'], $builder_field['key'] ) ) {
					$field_errors[] = array(
						'term'    => $name,
						'message' => $builder_field['label'] . ': ' . __( 'You cannot edit this field.', 'taxonomy-csv-import-export' ),
					);
				} elseif ( '' !== (string) $clean_value ) {
					update_term_meta( (int) $inserted['term_id'], $builder_field['key'], wp_slash( $clean_value ) );
					++$field_saved;
				}
			}

			$imported[] = array( $row_index, $sequence++, $display_row );
		}

		// Report rows in file order, as before; created path parents precede their row.
		$imported = $this->sort_import_report( $imported );
		$skipped  = $this->sort_import_report( $skipped );

		// sanitize_file_name() also strips path separators.
		$file_name = isset( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ) : '';
		$job_id    = ImportHistory::record( $taxonomy, $file_name, $created_ids );

		/*
		* Store only successfully imported rows.
		*/
		set_transient(
			'taxoscie_csv_data',
			$imported,
			60
		);

		Dashboard::increment( Dashboard::IMPORTED_ITEMS, count( $imported ) );

		set_transient(
			'taxoscie_csv_skipped',
			$skipped,
			60
		);

		set_transient( 'taxoscie_csv_has_images', $has_image_column, 60 );
		set_transient( 'taxoscie_csv_image_errors', $image_errors, 60 );
		set_transient( 'taxoscie_csv_has_custom_links', $has_link_column, 60 );
		set_transient( 'taxoscie_csv_has_icons', $has_icon_column, 60 );
		set_transient( 'taxoscie_csv_extra_columns', array_values( $extra_columns ), 60 );
		set_transient( 'taxoscie_csv_link_errors', $link_errors, 60 );
		set_transient( 'taxoscie_csv_field_errors', $field_errors, 60 );
		set_transient( 'taxoscie_csv_field_saved', $field_saved, 60 );

		wp_safe_redirect(
			admin_url(
				'admin.php?page=taxonomy-csv-import-export-manager&imported=1' . ( '' !== $job_id ? '&import_job=' . $job_id : '' )
			)
		);

		exit;
	}

	/** Build one row of the import result table. */
	private function import_display_row( string $name, string $slug, string $description, string $parent_slug, bool $has_link_column, bool $has_image_column, string $custom_link = '', string $image_source = '', bool $has_icon_column = false, string $icon = '' ): array {
		$row = array( $name, $slug, $description, $parent_slug );
		if ( $has_link_column ) {
			$row[] = $custom_link;
		}
		if ( $has_icon_column ) {
			$row[] = $icon;
		}
		if ( $has_image_column ) {
			$row[] = $image_source;
		}
		return $row;
	}

	/** Report cells for the extra columns, as written in the CSV row. */
	private function import_extra_cells( array $columns, array $row ): array {
		$cells = array();
		foreach ( array_keys( $columns ) as $destination ) {
			$cells[] = 'auto_link_keywords' === $destination ? (string) $row['auto_link_keywords'] : (string) ( $row['fields'][ $destination ] ?? '' );
		}
		return $cells;
	}

	private function term_slug( int $term_id, string $taxonomy ): string {
		$term = $term_id ? get_term( $term_id, $taxonomy ) : null;
		return $term instanceof \WP_Term ? $term->slug : '';
	}

	/** Comparable key for a term path such as Clothing > Men. */
	private static function path_key( array $segments ): string {
		return $segments ? 'path:' . implode( '/', array_map( 'sanitize_title', $segments ) ) : '';
	}

	/**
	 * Sort report entries by file row, then by the order they were produced.
	 *
	 * @param array[] $entries Entries of [ row index, sequence, display row ].
	 */
	private function sort_import_report( array $entries ): array {
		usort(
			$entries,
			static function ( $a, $b ) {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);
		return array_map(
			static function ( $entry ) {
				return $entry[2];
			},
			$entries
		);
	}

	public function taxocsie_import_users() {
		if ( ! ManagerUsers::can_import() ) {
			return;
		}

		if (
			! isset( $_POST['taxocsie_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['taxocsie_nonce'] ) ), 'taxocsie_import_users_nonce' )
		) {
			wp_safe_redirect( admin_url( 'admin.php?page=taxonomy-csv-import-export-manager&manager_view=users&manager_action=import&user-imported=error' ) );
			exit;
		}

		$format = isset( $_POST['user_format'] ) && is_string( $_POST['user_format'] )
			? sanitize_key( wp_unslash( $_POST['user_format'] ) ) : 'csv';
		$file   = UserFormats::uploaded_file( 'taxocsie_import_file', $format );
		if ( false === $file ) {
			wp_safe_redirect( admin_url( 'admin.php?page=taxonomy-csv-import-export-manager&manager_view=users&manager_action=import&user-imported=error' ) );
			exit;
		}

		$imported = UserFormats::import( $file, $format, UserFormats::submitted_mapping() );
		if ( is_wp_error( $imported ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=taxonomy-csv-import-export-manager&manager_view=users&manager_action=import&user-imported=error' ) );
			exit;
		}
		Dashboard::increment( Dashboard::IMPORTED_ITEMS, $imported );

		wp_safe_redirect( admin_url( 'admin.php?page=taxonomy-csv-import-export-manager&manager_view=users&manager_action=import&user-imported=success' ) );
		exit;
	}

	public function taxocsie_export_users() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'list_users' ) || ! current_user_can( 'edit_users' ) ) {
			wp_die( esc_html__( 'You do not have permission to export users.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'taxocsie_export_users', 'taxocsie_export_users_nonce' );

		$roles = isset( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array();
		if ( ! is_array( $roles ) ) {
			wp_die( esc_html__( 'Invalid role filter.', 'taxonomy-csv-import-export' ), '', array( 'response' => 400 ) );
		}

		$available_roles = wp_roles()->roles;
		$selected_roles  = array();
		foreach ( $roles as $role ) {
			if ( ! is_string( $role ) || ! isset( $available_roles[ $role ] ) ) {
				wp_die( esc_html__( 'Invalid role filter.', 'taxonomy-csv-import-export' ), '', array( 'response' => 400 ) );
			}
			$selected_roles[] = $role;
		}

		$format = isset( $_POST['user_format'] ) && is_string( $_POST['user_format'] )
			? sanitize_key( wp_unslash( $_POST['user_format'] ) ) : 'csv';
		if ( ! UserFormats::supported( $format ) ) {
			wp_die( esc_html__( 'Unsupported user export format.', 'taxonomy-csv-import-export' ), '', array( 'response' => 400 ) );
		}
		Helper::export_users(
			$selected_roles,
			$format,
			! empty( $_POST['include_passwords'] ),
			! empty( $_POST['include_meta'] )
		);
	}

	public function taxocsie_create_term() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'taxocsie_create_term', 'taxocsie_create_term_nonce' ) ) {
			wp_die( 'Unauthorized.' );
		}

		$taxonomy    = sanitize_text_field( wp_unslash( $_POST['taxocsie_create_taxonomy'] ?? '' ) );
		$name        = sanitize_text_field( wp_unslash( $_POST['term_name'] ?? '' ) );
		$slug        = sanitize_title( wp_unslash( $_POST['term_slug'] ?? '' ) );
		$description = sanitize_textarea_field( wp_unslash( $_POST['term_description'] ?? '' ) );
		$raw_link    = sanitize_text_field( wp_unslash( $_POST['term_custom_link'] ?? '' ) );
		$custom_link = '' !== $raw_link ? TermCustomLinks::sanitize_link( $raw_link ) : '';
		$parent      = absint( $_POST['term_parent'] ?? 0 );

		$base = admin_url( 'admin.php?page=taxonomy-csv-import-export-create' );

		if ( ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) ) {
			wp_safe_redirect( $base . '&create_error=' . rawurlencode( 'Invalid taxonomy selected.' ) );
			exit;
		}

		if ( empty( $name ) ) {
			wp_safe_redirect( $base . '&create_error=' . rawurlencode( 'Term name is required.' ) );
			exit;
		}

		if ( '' !== $raw_link && '' === $custom_link ) {
			wp_safe_redirect( $base . '&create_error=' . rawurlencode( 'Custom link must be a valid HTTP or HTTPS URL.' ) );
			exit;
		}

		$args = array(
			'description' => $description,
			'parent'      => $parent,
		);
		if ( ! empty( $slug ) ) {
			$args['slug'] = $slug;
		}

		$result = wp_insert_term( $name, $taxonomy, $args );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( $base . '&create_error=' . rawurlencode( $result->get_error_message() ) );
			exit;
		}

		if ( '' !== $custom_link ) {
			TermCustomLinks::set( (int) $result['term_id'], $custom_link );
		}

		Dashboard::increment( Dashboard::CREATED_ITEMS );

		wp_safe_redirect( $base . '&term_created=1&created_taxonomy=' . rawurlencode( $taxonomy ) );
		exit;
	}

	public function handle_ajax_create_term() {
		check_ajax_referer( 'taxocsie_ajax_create_term', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$taxonomy     = sanitize_text_field( wp_unslash( $_POST['taxonomy'] ?? '' ) );
		$name         = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$description  = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
		$raw_link     = sanitize_text_field( wp_unslash( $_POST['custom_link'] ?? '' ) );
		$custom_link  = '' !== $raw_link ? TermCustomLinks::sanitize_link( $raw_link ) : '';
		$raw_image_id = isset( $_POST['image_id'] ) ? sanitize_text_field( wp_unslash( $_POST['image_id'] ) ) : '';
		$image_id     = 0;

		if ( ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) ) {
			wp_send_json_error( esc_html__( 'Invalid taxonomy.', 'taxonomy-csv-import-export' ) );
		}

		if ( empty( $name ) ) {
			wp_send_json_error( esc_html__( 'Term name is required.', 'taxonomy-csv-import-export' ) );
		}

		if ( '' !== $raw_link && '' === $custom_link ) {
			wp_send_json_error( esc_html__( 'Custom link must be a valid HTTP or HTTPS URL.', 'taxonomy-csv-import-export' ) );
		}

		if ( '' !== $raw_image_id ) {
			if ( ! is_scalar( $raw_image_id ) || ! ctype_digit( (string) $raw_image_id ) || 0 === absint( $raw_image_id ) ) {
				wp_send_json_error( esc_html__( 'Choose a valid image from the Media Library.', 'taxonomy-csv-import-export' ) );
			}
			if ( ! class_exists( TermImageManager::class ) || ! TermImageManager::is_available() ) {
				wp_send_json_error( esc_html__( 'Term images require an active Pro license.', 'taxonomy-csv-import-export' ) );
			}
			$image_id = absint( $raw_image_id );
			if ( ! wp_attachment_is_image( $image_id ) ) {
				wp_send_json_error( esc_html__( 'Choose a valid image from the Media Library.', 'taxonomy-csv-import-export' ) );
			}
		}

		$result = wp_insert_term( $name, $taxonomy, array( 'description' => $description ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( esc_html( $result->get_error_message() ) );
		}

		if ( '' !== $custom_link ) {
			TermCustomLinks::set( (int) $result['term_id'], $custom_link );
		}
		$image_warning = '';
		if ( $image_id ) {
			$image_result = TermImageManager::set_attachment_id( (int) $result['term_id'], $taxonomy, $image_id );
			if ( is_wp_error( $image_result ) ) {
				$image_warning = $image_result->get_error_message();
			}
		}

		Dashboard::increment( Dashboard::CREATED_ITEMS );

		$term = get_term( $result['term_id'], $taxonomy );
		wp_send_json_success(
			array(
				'term_id'       => $result['term_id'],
				'name'          => Helper::term_text( $term->name ),
				'slug'          => $term->slug,
				'image_warning' => $image_warning,
			)
		);
	}

	public function handle_get_parent_terms() {
		check_ajax_referer( 'taxocsie_get_terms', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$taxonomy = sanitize_text_field( wp_unslash( $_POST['taxonomy'] ?? '' ) );

		if ( ! $this->can_use_taxonomy( $taxonomy ) ) {
			wp_send_json_error( esc_html__( 'Invalid taxonomy.', 'taxonomy-csv-import-export' ) );
		}

		$tax_obj = get_taxonomy( $taxonomy );
		$terms   = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		$items = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$items[] = array(
					'id'   => $term->term_id,
					'name' => Helper::term_text( $term->name ),
				);
			}
		}

		wp_send_json_success(
			array(
				'hierarchical' => (bool) $tax_obj->hierarchical,
				'terms'        => $items,
			)
		);
	}

	public function handle_preview_export() {
		check_ajax_referer( 'taxocsie_preview_export', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'Unauthorized.', 'taxonomy-csv-import-export' ) );
		}

		$taxonomy = sanitize_text_field( wp_unslash( $_POST['taxonomy'] ?? '' ) );

		if ( ! $this->can_use_taxonomy( $taxonomy ) ) {
			wp_send_json_error( esc_html__( 'Invalid taxonomy.', 'taxonomy-csv-import-export' ) );
		}

		$include_images = isset( $_POST['include_images'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['include_images'] ) )
			&& class_exists( TermImageManager::class )
			&& TermImageManager::is_available();

		$terms = TermQueryFilters::get_terms( $taxonomy, $_POST );

		if ( is_wp_error( $terms ) ) {
			wp_send_json_error( esc_html__( 'Failed to fetch terms.', 'taxonomy-csv-import-export' ) );
		}

		$include_icons = TermIcons::transfer_available();
		$meta_columns  = class_exists( TermMetaTransfer::class ) ? TermMetaTransfer::custom_meta_fields() : array();

		$include_keywords = AddonSettings::is_enabled( 'auto_links' );

		$rows = array();
		foreach ( $terms as $term ) {
			$parent_term = $term->parent ? get_term( $term->parent, $taxonomy ) : null;
			$row         = array(
				'name'        => Helper::term_text( $term->name ),
				'slug'        => $term->slug,
				'description' => Helper::term_text( $term->description ),
				'parent_slug' => ( $parent_term && ! is_wp_error( $parent_term ) ) ? $parent_term->slug : '',
				'custom_link' => TermCustomLinks::get( (int) $term->term_id ),
			);
			if ( $include_icons ) {
				$row['icon'] = TermIcons::get( (int) $term->term_id );
			}
			if ( $include_images ) {
				$row['image_source'] = TermImageManager::get_source( (int) $term->term_id, $taxonomy );
			}
			if ( $include_keywords ) {
				$row['auto_link_keywords'] = TermAutoLinkKeywords::to_cell( (int) $term->term_id );
			}
			$row['term_id'] = (int) $term->term_id;
			$row['count']   = (int) $term->count;
			foreach ( $meta_columns as $meta_field ) {
				$meta_value                        = get_term_meta( (int) $term->term_id, $meta_field['key'], true );
				$row['meta'][ $meta_field['key'] ] = is_scalar( $meta_value ) ? (string) $meta_value : '';
			}
			$rows[] = $row;
		}

		wp_send_json_success( $rows );
	}

	/** Return one editable page of terms for the Manager workspace. */
	public function handle_mass_get_terms(): void {
		check_ajax_referer( 'taxocsie_mass_term_editor', 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$tax_obj  = taxonomy_exists( $taxonomy ) ? get_taxonomy( $taxonomy ) : null;
		if ( ! $tax_obj || empty( $tax_obj->cap->manage_terms ) || ! current_user_can( $tax_obj->cap->manage_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit terms in this taxonomy.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$page               = max( 1, isset( $_POST['page_number'] ) ? absint( $_POST['page_number'] ) : 1 );
		$requested_per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 10;
		$per_page           = in_array( $requested_per_page, array( 5, 10, 20, 50 ), true ) ? $requested_per_page : 10;
		$search             = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$count_args         = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'fields'     => 'count',
		);
		if ( '' !== $search ) {
			$count_args['search'] = $search;
		}
		$total_result = get_terms( $count_args );
		if ( is_wp_error( $total_result ) ) {
			wp_send_json_error( array( 'message' => $total_result->get_error_message() ) );
		}
		$total       = (int) $total_result;
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$page        = min( $page, $total_pages );
		$args        = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			wp_send_json_error( array( 'message' => $terms->get_error_message() ) );
		}

		$rows = array();
		foreach ( $terms as $term ) {
			$parent = $term->parent ? get_term( $term->parent, $taxonomy ) : null;
			$rows[] = array(
				'id'     => (int) $term->term_id,
				'name'   => Helper::term_text( $term->name ),
				'slug'   => $term->slug,
				'parent' => $parent instanceof \WP_Term ? $parent->name : '',
				'count'  => (int) $term->count,
			);
		}

		wp_send_json_success(
			array(
				'rows'       => $rows,
				'page'       => $page,
				'total'      => $total,
				'totalPages' => $total_pages,
			)
		);
	}

	/**
	 * Preview what the mass editor's pending slug changes do to archive URLs.
	 * Read-only: it saves nothing and the save request still validates everything.
	 */
	public function handle_mass_preview_terms(): void {
		check_ajax_referer( 'taxocsie_mass_term_editor', 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$tax_obj  = taxonomy_exists( $taxonomy ) ? get_taxonomy( $taxonomy ) : null;
		if ( ! $tax_obj || empty( $tax_obj->cap->manage_terms ) || ! current_user_can( $tax_obj->cap->manage_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit terms in this taxonomy.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$raw_rows = isset( $_POST['terms'] ) && is_string( $_POST['terms'] ) ? json_decode( wp_unslash( $_POST['terms'] ), true ) : array();
		if ( ! is_array( $raw_rows ) || count( $raw_rows ) > 100 ) {
			wp_send_json_error( array( 'message' => __( 'The update request is invalid or too large.', 'taxonomy-csv-import-export' ) ) );
		}

		$impacts    = array();
		$conflicts  = array();
		$batch_slug = array();
		foreach ( $raw_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$term_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$name    = isset( $row['name'] ) && is_scalar( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '';
			$slug    = isset( $row['slug'] ) && is_scalar( $row['slug'] ) ? sanitize_title( (string) $row['slug'] ) : '';
			$term    = $term_id ? get_term( $term_id, $taxonomy ) : null;
			if ( ! $term instanceof \WP_Term || '' === $name ) {
				continue;
			}
			$slug = '' !== $slug ? $slug : sanitize_title( $name );
			if ( $slug === $term->slug ) {
				continue;
			}
			$impact = TermUrlImpact::analyze( $term, $slug );
			if ( $impact['conflict'] ) {
				/* translators: 1: slug, 2: name of the term that already uses it. */
				$conflicts[ $term_id ] = sprintf( __( 'The slug "%1$s" is already used by "%2$s".', 'taxonomy-csv-import-export' ), $slug, Helper::term_text( $impact['conflict']['name'] ) );
				continue;
			}
			if ( isset( $batch_slug[ $slug ] ) ) {
				$conflicts[ $term_id ] = __( 'Another term in this batch already uses this slug.', 'taxonomy-csv-import-export' );
				continue;
			}
			$batch_slug[ $slug ] = true;
			if ( $impact['urls_change'] ) {
				$impacts[] = $impact;
			}
		}

		wp_send_json_success(
			array(
				'conflicts'     => (object) $conflicts,
				'needs_confirm' => (bool) $impacts,
				'message'       => $impacts ? TermUrlImpact::confirm_message( $impacts ) : '',
			)
		);
	}

	/** Validate and save changed term names/slugs in one bounded request. */
	public function handle_mass_update_terms(): void {
		check_ajax_referer( 'taxocsie_mass_term_editor', 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$tax_obj  = taxonomy_exists( $taxonomy ) ? get_taxonomy( $taxonomy ) : null;
		if ( ! $tax_obj || empty( $tax_obj->cap->manage_terms ) || ! current_user_can( $tax_obj->cap->manage_terms ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit terms in this taxonomy.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$raw_rows = isset( $_POST['terms'] ) && is_string( $_POST['terms'] ) ? json_decode( wp_unslash( $_POST['terms'] ), true ) : array();
		if ( ! is_array( $raw_rows ) || count( $raw_rows ) > 100 ) {
			wp_send_json_error( array( 'message' => __( 'The update request is invalid or too large.', 'taxonomy-csv-import-export' ) ) );
		}

		$updated = array();
		$errors  = array();
		$logged  = array();
		foreach ( $raw_rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$term_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			$name    = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			$slug    = isset( $row['slug'] ) ? sanitize_title( $row['slug'] ) : '';
			$term    = $term_id ? get_term( $term_id, $taxonomy ) : null;

			if ( ! $term instanceof \WP_Term || '' === $name ) {
				$errors[ $term_id ] = __( 'A valid term and non-empty name are required.', 'taxonomy-csv-import-export' );
				continue;
			}

			$new_slug = '' !== $slug ? $slug : sanitize_title( $name );
			$old_name = Helper::term_text( $term->name );
			$result   = wp_update_term(
				$term_id,
				$taxonomy,
				array(
					'name' => $name,
					'slug' => $new_slug,
				)
			);
			if ( is_wp_error( $result ) ) {
				$errors[ $term_id ] = $result->get_error_message();
				continue;
			}

			$updated[] = $term_id;
			$changes   = array();
			if ( $old_name !== $name ) {
				$changes['name'] = array( TermAuditLog::shorten( $old_name ), TermAuditLog::shorten( $name ) );
			}
			if ( $term->slug !== $new_slug ) {
				$changes['slug'] = array( $term->slug, $new_slug );
			}
			if ( $changes ) {
				$logged[] = array_filter(
					array(
						'id'      => $term_id,
						'name'    => $name,
						'changes' => $changes,
						'restore' => HistoryUndo::exact_values(
							array(
								'name' => $old_name,
								'slug' => $term->slug,
							),
							array(
								'name' => $name,
								'slug' => $new_slug,
							),
							array_keys( $changes )
						),
					)
				);
			}
		}

		// One entry per saved batch keeps the log readable when many terms change at once.
		if ( 1 === count( $logged ) ) {
			TermAuditLog::record(
				array(
					'action'   => 'edit',
					'taxonomy' => $taxonomy,
					'term_id'  => $logged[0]['id'],
					'name'     => $logged[0]['name'],
					'changes'  => $logged[0]['changes'],
				) + ( isset( $logged[0]['restore'] ) ? array( 'restore' => $logged[0]['restore'] ) : array() )
			);
		} elseif ( $logged ) {
			TermAuditLog::record(
				array(
					'action'    => 'bulk_edit',
					'taxonomy'  => $taxonomy,
					'count'     => count( $logged ),
					'terms'     => array_slice( $logged, 0, TermAuditLog::BULK_ROWS ),
					'truncated' => count( $logged ) > TermAuditLog::BULK_ROWS,
				)
			);
		}

		wp_send_json_success(
			array(
				'updated' => $updated,
				'errors'  => $errors,
				'message' => sprintf(
				/* translators: %d: number of updated terms. */
					_n( '%d term updated.', '%d terms updated.', count( $updated ), 'taxonomy-csv-import-export' ),
					count( $updated )
				),
			)
		);
	}

	/**
	 * Move the selected terms under one parent (0 = top level).
	 *
	 * Without "confirmed" nothing is saved: the answer says how many terms move and which URLs change.
	 */
	public function handle_mass_set_parent(): void {
		check_ajax_referer( 'taxocsie_mass_term_editor', 'nonce' );

		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		if ( ! $this->can_use_taxonomy( $taxonomy ) || ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit terms in this taxonomy.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$parent_id = isset( $_POST['parent'] ) ? absint( wp_unslash( $_POST['parent'] ) ) : 0;
		$term_ids  = isset( $_POST['term_ids'] ) && is_array( $_POST['term_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['term_ids'] ) ) ) ) ) : array();
		$parent    = $parent_id ? get_term( $parent_id, $taxonomy ) : null;
		if ( ! is_taxonomy_hierarchical( $taxonomy ) || ! $term_ids || count( $term_ids ) > 100 || ( $parent_id && ! $parent instanceof \WP_Term ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose up to 100 terms and an available parent.', 'taxonomy-csv-import-export' ) ), 400 );
		}

		$blocked = $parent_id ? array_merge( array( $parent_id ), get_ancestors( $parent_id, $taxonomy, 'taxonomy' ) ) : array();
		$moves   = array();
		$impacts = array();
		foreach ( $term_ids as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				wp_send_json_error( array( 'message' => __( 'A selected term no longer exists. Reload the list and try again.', 'taxonomy-csv-import-export' ) ), 409 );
			}
			if ( in_array( $term_id, $blocked, true ) ) {
				/* translators: %s: term name. */
				wp_send_json_error( array( 'message' => sprintf( __( '"%s" cannot be moved inside itself or one of its children. Choose another parent.', 'taxonomy-csv-import-export' ), Helper::term_text( $term->name ) ) ), 400 );
			}
			if ( (int) $term->parent === $parent_id ) {
				continue;
			}
			$moves[] = $term;
			$impact  = TermUrlImpact::analyze( $term, '', $parent_id );
			if ( $impact['urls_change'] ) {
				$impacts[] = $impact;
			}
		}

		if ( empty( $_POST['confirmed'] ) ) {
			wp_send_json_success(
				array(
					'moves'         => count( $moves ),
					'needs_confirm' => (bool) $impacts,
					'message'       => $impacts ? TermUrlImpact::confirm_message( $impacts ) : __( 'The selected terms already have this parent.', 'taxonomy-csv-import-export' ),
				)
			);
		}

		$top    = __( '(top level)', 'taxonomy-csv-import-export' );
		$to     = $parent ? Helper::term_text( $parent->name ) : $top;
		$logged = array();
		$errors = array();
		foreach ( $moves as $term ) {
			$name       = Helper::term_text( $term->name );
			$old_parent = $term->parent ? get_term( (int) $term->parent, $taxonomy ) : null;
			$result     = wp_update_term( (int) $term->term_id, $taxonomy, array( 'parent' => $parent_id ) );
			if ( is_wp_error( $result ) ) {
				$errors[] = $name . ': ' . $result->get_error_message();
				continue;
			}
			$logged[] = array(
				'id'      => (int) $term->term_id,
				'name'    => $name,
				'changes' => array( 'parent' => array( $old_parent instanceof \WP_Term ? Helper::term_text( $old_parent->name ) : $top, $to ) ),
				'from'    => (int) $term->parent,
				'to'      => $parent_id,
			);
		}

		// Same log entries as one edit or one saved batch, so History can undo them.
		if ( 1 === count( $logged ) ) {
			TermAuditLog::record(
				array(
					'action'    => 'move',
					'taxonomy'  => $taxonomy,
					'term_id'   => $logged[0]['id'],
					'name'      => $logged[0]['name'],
					'from'      => $logged[0]['from'],
					'to'        => $parent_id,
					'from_name' => $logged[0]['from'] ? $logged[0]['changes']['parent'][0] : '',
					'to_name'   => $parent ? $to : '',
				)
			);
		} elseif ( $logged ) {
			TermAuditLog::record(
				array(
					'action'    => 'bulk_edit',
					'taxonomy'  => $taxonomy,
					'count'     => count( $logged ),
					'terms'     => array_slice( $logged, 0, TermAuditLog::BULK_ROWS ),
					'truncated' => count( $logged ) > TermAuditLog::BULK_ROWS,
				)
			);
		}

		/* translators: %d: number of moved terms. */
		$message = sprintf( _n( '%d term moved.', '%d terms moved.', count( $logged ), 'taxonomy-csv-import-export' ), count( $logged ) );
		wp_send_json_success(
			array(
				'moved'   => count( $logged ),
				'failed'  => count( $errors ),
				'message' => trim( $message . ' ' . implode( ' ', array_slice( $errors, 0, 3 ) ) ),
			)
		);
	}

	/**
	 * Remove third-party notices from every WP Taxonomy Manager screen.
	 *
	 * Match the plugin slug family and the two Pro pages with legacy slugs.
	 * Other WordPress screens are intentionally left untouched.
	 *
	 * @return void
	 */
	public function taxocsie_admin_notice_remove() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$slug = defined( 'TAXOCSIE_PLUGIN_SLUG' ) ? TAXOCSIE_PLUGIN_SLUG : 'taxonomy-csv-import-export';

		$plugin_pages = array( 'taxocsie-term-maintenance', 'taxocsie-term-meta-transfer' );
		if ( $slug !== $page && 0 !== strpos( $page, $slug . '-' ) && ! in_array( $page, $plugin_pages, true ) ) {
			return;
		}

		if ( class_exists( 'TaxoCSIE\\Settings' ) && ! Settings::should_hide_third_party_notices() ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
		add_action( 'admin_notices', array( PromoBanner::class, 'render_notice' ) );
		add_action( 'admin_notices', array( ReviewPrompt::class, 'render' ) );
		add_action( 'admin_notices', array( UpdatesOptin::class, 'render' ) );
	}

	/**
	 * AJAX: Quick generate demo terms
	 */
	public function handle_ajax_demo_generate() {
		// Check nonce
		if ( ! isset( $_POST['nonce'] ) || ! is_scalar( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'taxocsie_demo_ajax' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed. Please refresh the page and try again.', 'taxonomy-csv-import-export' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'taxonomy-csv-import-export' ) ) );
		}

		$taxonomy_input    = $_POST['demo_taxonomy'] ?? $_POST['taxonomy'] ?? '';
		$count_input       = $_POST['demo_count'] ?? $_POST['count'] ?? 0;
		$structure_input   = $_POST['demo_structure'] ?? $_POST['structure'] ?? 'flat';
		$name_format_input = $_POST['demo_name_format'] ?? $_POST['name_format'] ?? 'prefix';
		$taxonomy          = is_scalar( $taxonomy_input ) ? sanitize_key( wp_unslash( $taxonomy_input ) ) : '';
		$count             = is_scalar( $count_input ) ? intval( wp_unslash( $count_input ) ) : 0;
		$structure         = is_scalar( $structure_input ) ? sanitize_key( wp_unslash( $structure_input ) ) : '';
		$name_format       = is_scalar( $name_format_input ) ? sanitize_key( wp_unslash( $name_format_input ) ) : '';
		$add_description   = isset( $_POST['demo_add_description'] ) || ( isset( $_POST['add_description'] ) && is_scalar( $_POST['add_description'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['add_description'] ) ) );
		$skip_existing     = isset( $_POST['demo_skip_existing'] ) || ( isset( $_POST['skip_existing'] ) && is_scalar( $_POST['skip_existing'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['skip_existing'] ) ) );

		$taxonomy_obj = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_obj || ! $taxonomy_obj->public || ! $this->can_use_taxonomy( $taxonomy, 'edit_terms' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid taxonomy selected.', 'taxonomy-csv-import-export' ) ) );
		}

		if ( $count < 1 || $count > 500 ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Please enter a number between 1 and 500.', 'taxonomy-csv-import-export' ) ) );
		}
		if ( ! in_array( $structure, array( 'flat', 'hierarchical' ), true ) || ! in_array( $name_format, array( 'prefix', 'plain', 'random' ), true ) || ( 'hierarchical' === $structure && ! $taxonomy_obj->hierarchical ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid demo generator options.', 'taxonomy-csv-import-export' ) ) );
		}

		// Use the menu's generation method
		$menu    = new Menu();
		$results = $menu->generate_demo_terms( $taxonomy, $count, $structure, $name_format, $add_description, $skip_existing );

		if ( $results['created'] === 0 && $results['errors'] === 0 ) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'No terms were created. All terms might already exist.', 'taxonomy-csv-import-export' ),
					'results' => $results,
				)
			);
		}

		$message = sprintf(
			// translators: 1: Number of terms created, 2: Taxonomy name
			esc_html__( 'Generated %1$d terms in "%2$s".', 'taxonomy-csv-import-export' ),
			$results['created'],
			$taxonomy
		);

		if ( $results['skipped'] > 0 ) {
			$message .= ' ' . sprintf(
				// translators: 1: Number of skipped terms
				esc_html__( 'Skipped %1$d existing terms.', 'taxonomy-csv-import-export' ),
				$results['skipped']
			);
		}

		if ( $results['errors'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: 1: Number of errors */
				esc_html__( '%1$d errors occurred.', 'taxonomy-csv-import-export' ),
				$results['errors']
			);
		}

		wp_send_json_success(
			array(
				'message' => $message,
				'results' => $results,
			)
		);
	}
}
