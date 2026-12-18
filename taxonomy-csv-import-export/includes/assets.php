<?php

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Assets {

	public static function init() {
		$self = new self();
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue_taxocsie_taxonomy_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue_table_styles' ), 999 );
	}

	/** Load the shared table finish after page-specific admin styles. */
	public function enqueue_table_styles( $hook_suffix ) {
		if ( ! is_string( $hook_suffix ) || false === strpos( $hook_suffix, TAXOCSIE_PLUGIN_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'taxocsie-table-ui',
			TAXOCSIE_ASSETS_URI . '/css/table-ui.css',
			array( 'taxocsie-style' ),
			filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/table-ui.css' ),
			'all'
		);
	}

	/** Users side of the Data Manager. Uses the helpers that ajax.js shares as window.taxocsieManager. */
	private function enqueue_manager_users(): void {
		wp_enqueue_script( 'taxocsie-manager-users', TAXOCSIE_ASSETS_URI . '/dev-js/manager-users.js', array( 'taxocsie-scripts' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/dev-js/manager-users.js' ), true );
		wp_localize_script(
			'taxocsie-manager-users',
			'taxocsieUsers',
			array(
				'nonce'         => wp_create_nonce( ManagerUsers::NONCE_ACTION ),
				'limit'         => ManagerUsers::MAX_USERS,
				'fields'        => array(
					'ignore'        => __( 'Ignore this column', 'taxonomy-csv-import-export' ),
					'username'      => __( 'Username (required)', 'taxonomy-csv-import-export' ),
					'email'         => __( 'Email (required)', 'taxonomy-csv-import-export' ),
					'roles'         => __( 'Role', 'taxonomy-csv-import-export' ),
					'first_name'    => __( 'First name', 'taxonomy-csv-import-export' ),
					'last_name'     => __( 'Last name', 'taxonomy-csv-import-export' ),
					'password_hash' => __( 'Password or password hash', 'taxonomy-csv-import-export' ),
					'meta'          => __( 'User meta (JSON)', 'taxonomy-csv-import-export' ),
				),
				'mapRequired'   => __( 'Match one column with Username and one with Email.', 'taxonomy-csv-import-export' ),
				'wrongType'     => __( 'Choose a CSV, Excel or JSON file.', 'taxonomy-csv-import-export' ),
				/* translators: 1: number of users, 2: file format. */
				'downloadCount' => __( 'Download %1$d users (%2$s)', 'taxonomy-csv-import-export' ),
				'loading'       => __( 'Loading users…', 'taxonomy-csv-import-export' ),
				'noUsers'       => __( 'No users match this selection.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of users. */
				'found'         => __( 'Users: %d', 'taxonomy-csv-import-export' ),
				/* translators: %s: username. */
				'nameOf'        => __( 'Name of %s', 'taxonomy-csv-import-export' ),
				/* translators: %s: username. */
				'emailOf'       => __( 'Email of %s', 'taxonomy-csv-import-export' ),
				'changed'       => __( 'Changed', 'taxonomy-csv-import-export' ),
				'discard'       => __( 'Discard the unsaved user changes?', 'taxonomy-csv-import-export' ),
				'saving'        => __( 'Saving user changes…', 'taxonomy-csv-import-export' ),
				'emailConfirm'  => __( 'You changed an email address. WordPress tells the old address about it. Save the changes?', 'taxonomy-csv-import-export' ),
				/* translators: %d: maximum number of users. */
				'limitHint'     => __( 'Select up to %d users at once.', 'taxonomy-csv-import-export' ),
				'saveFirst'     => __( 'Save the current 100 changes before editing more users.', 'taxonomy-csv-import-export' ),
				'chooseRole'    => __( 'Choose a role first.', 'taxonomy-csv-import-export' ),
				/* translators: 1: number of users, 2: role name. */
				'roleConfirm'   => __( 'Give the selected users (%1$d) the role "%2$s"? It replaces all roles they have now.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of users. */
				'resetConfirm'  => __( 'Email a password reset link to the selected users (%d)?', 'taxonomy-csv-import-export' ),
			)
		);
	}

	/**
	 * Pro Field Builder fields per taxonomy, offered as destinations in the CSV import mapper.
	 *
	 * @return array<string,array<int,array{value:string,label:string,aliases:array}>>
	 */
	private static function builder_import_fields(): array {
		$map = array();
		if ( ! class_exists( \TaxoCSIE\Premium\Admin\TermMetaTransfer::class ) ) {
			return $map;
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			foreach ( \TaxoCSIE\Premium\Admin\TermMetaTransfer::builder_fields( $taxonomy ) as $column => $field ) {
				$map[ $taxonomy ][] = array(
					'value'   => 'field_' . $field['field'],
					'label'   => $field['label'],
					'aliases' => array( $field['field'], str_replace( '-', '_', sanitize_title( $field['label'] ) ), $column ),
				);
			}
		}
		// Custom term meta keys from Settings apply to every taxonomy.
		foreach ( \TaxoCSIE\Premium\Admin\TermMetaTransfer::custom_meta_fields() as $destination => $field ) {
			foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
				$map[ $taxonomy ][] = array(
					'value'   => $destination,
					'label'   => $field['key'],
					'display' => $field['label'],
					'aliases' => array( $field['key'], 'meta:' . $field['key'] ),
				);
			}
		}
		return $map;
	}

	public function enqueue_taxocsie_taxonomy_scripts( $hook_suffix ) {
		if ( ! is_string( $hook_suffix ) || false === strpos( $hook_suffix, TAXOCSIE_PLUGIN_SLUG ) ) {
			return;
		}
		if ( false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-unused' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-redirects' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-all-terms' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-history' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-quality-audit' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-site-compare' ) || false !== strpos( $hook_suffix, 'taxonomy-csv-import-export-multilingual-qa' ) ) {
			wp_enqueue_style( 'taxocsie-term-care', TAXOCSIE_ASSETS_URI . '/css/term-care.css', array(), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/term-care.css' ) );
		}

		wp_enqueue_script(
			'taxocsie-scripts',
			TAXOCSIE_ASSETS_URI . '/dev-js/ajax.js',
			array( 'jquery' ),
			filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/dev-js/ajax.js' ),
			true
		);

		// Main data object with all nonces
		wp_localize_script(
			'taxocsie-scripts',
			'taxocsieData',
			array(
				// Existing nonces
				'previewExportNonce'    => wp_create_nonce( 'taxocsie_preview_export' ),
				'getTermsNonce'         => wp_create_nonce( 'taxocsie_get_terms' ),
				'massTermEditorNonce'   => wp_create_nonce( 'taxocsie_mass_term_editor' ),
				'termOrderingNonce'     => wp_create_nonce( 'taxocsie_term_ordering' ),
				'ajaxCreateTermNonce'   => wp_create_nonce( 'taxocsie_ajax_create_term' ),
				'saveTaxonomyNonce'     => wp_create_nonce( 'taxocsie_save_taxonomy' ),
				'deleteTaxonomyNonce'   => wp_create_nonce( 'taxocsie_delete_taxonomy' ),
				'deleteTaxonomiesNonce' => wp_create_nonce( 'taxocsie_delete_taxonomies' ),
				/* translators: %d: number of selected taxonomy registrations. */
				'bulkDeleteConfirm'     => __( 'Delete %d selected taxonomy registrations? Existing terms will remain in the database.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of removed taxonomies. */
				'bulkDeleted'           => __( '%d taxonomies were removed.', 'taxonomy-csv-import-export' ),
				'premiumFormatsNonce'   => wp_create_nonce( 'taxocsie_premium_data_formats' ),
				'premiumExportAction'   => 'taxocsie_premium_prepare_export',
				'premiumImportAction'   => 'taxocsie_premium_import_terms',
				'premiumCheckAction'    => 'taxocsie_premium_check_import',

				// NEW: Demo Generator nonce
				'demoAjaxNonce'         => wp_create_nonce( 'taxocsie_demo_ajax' ),
				'demoBulkGenerate'      => __( 'Generate +10 for selected', 'taxonomy-csv-import-export' ),
				'demoBulkLimit'         => __( 'Select up to 10 taxonomies at a time.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of selected taxonomies. */
				'demoBulkConfirm'       => __( 'Generate 10 demo terms in each of %d selected taxonomies?', 'taxonomy-csv-import-export' ),
				/* translators: 1: created terms, 2: affected taxonomies. */
				'demoBulkSuccess'       => __( 'Created %1$d demo terms across %2$d taxonomies.', 'taxonomy-csv-import-export' ),
				/* translators: 1: completed taxonomies, 2: failed taxonomies. */
				'demoBulkPartial'       => __( '%1$d taxonomies completed; %2$d could not be completed.', 'taxonomy-csv-import-export' ),

				// NEW: AJAX URLs
				'ajaxUrl'               => admin_url( 'admin-ajax.php' ),

				// NEW: Localization strings for UI
				'importing'             => __( 'Importing...', 'taxonomy-csv-import-export' ),
				'error'                 => __( 'An error occurred. Please try again.', 'taxonomy-csv-import-export' ),
				'largeFileWarning'      => __( 'Large files may take longer to import.', 'taxonomy-csv-import-export' ),
				'mappingReady'          => __( 'Mapping ready', 'taxonomy-csv-import-export' ),
				'mappingReading'        => __( 'Reading CSV columns. Please wait a moment.', 'taxonomy-csv-import-export' ),
				'mappingNameRequired'   => __( 'Map one CSV column to Name.', 'taxonomy-csv-import-export' ),
				'mappingDuplicate'      => __( 'Each import field can only be mapped once.', 'taxonomy-csv-import-export' ),
				'headerReadFailed'      => __( 'The CSV header could not be read.', 'taxonomy-csv-import-export' ),
				'chooseDestination'     => __( 'Select a destination category, tag or taxonomy to continue.', 'taxonomy-csv-import-export' ),
				'chooseImportFile'      => __( 'Choose an import file to continue.', 'taxonomy-csv-import-export' ),
				'ignoreColumn'          => __( 'Ignore this column', 'taxonomy-csv-import-export' ),
				'fieldName'             => __( 'Name (required)', 'taxonomy-csv-import-export' ),
				'fieldSlug'             => __( 'Slug', 'taxonomy-csv-import-export' ),
				'fieldDescription'      => __( 'Description', 'taxonomy-csv-import-export' ),
				'fieldParent'           => __( 'Parent slug', 'taxonomy-csv-import-export' ),
				'fieldLink'             => __( 'Custom link', 'taxonomy-csv-import-export' ),
				'iconTransfer'          => TermIcons::transfer_available(),
				'imageTransfer'         => class_exists( 'TaxoCSIE\Premium\TermImageManager' ) && \TaxoCSIE\Premium\TermImageManager::is_available(),
				/* translators: %s: option label. */
				'proOnly'               => __( '%s (Pro)', 'taxonomy-csv-import-export' ),
				'fieldIcon'             => __( 'Icon (Dashicons class)', 'taxonomy-csv-import-export' ),
				'fieldImage'            => __( 'Image source', 'taxonomy-csv-import-export' ),
				'fieldKeywords'         => __( 'Auto Links keywords', 'taxonomy-csv-import-export' ),
				'fieldPath'             => __( 'Term path (Parent > Child)', 'taxonomy-csv-import-export' ),
				'builderFields'         => self::builder_import_fields(),
				/* translators: %s: custom term field label. */
				'fieldCustom'           => __( 'Custom field: %s', 'taxonomy-csv-import-export' ),
				'mappingNameOrPath'     => __( 'Map one CSV column to Name or Term path.', 'taxonomy-csv-import-export' ),
				'massChooseTaxonomy'    => __( 'Choose a taxonomy first.', 'taxonomy-csv-import-export' ),
				'massLoading'           => __( 'Loading terms...', 'taxonomy-csv-import-export' ),
				'massNoTerms'           => __( 'No matching terms were found.', 'taxonomy-csv-import-export' ),
				'orderItems'            => __( 'items', 'taxonomy-csv-import-export' ),
				'orderOpenChildren'     => __( 'Open children', 'taxonomy-csv-import-export' ),
				'orderMoveInto'         => __( 'Drop here to make a child', 'taxonomy-csv-import-export' ),
				'orderMoved'            => __( 'Term moved to its new parent.', 'taxonomy-csv-import-export' ),
				'orderMoveUp'           => __( 'Move up', 'taxonomy-csv-import-export' ),
				'orderMoveDown'         => __( 'Move down', 'taxonomy-csv-import-export' ),
				'orderPosition'         => __( 'Position', 'taxonomy-csv-import-export' ),
				'orderPage'             => __( 'Page', 'taxonomy-csv-import-export' ),
				'orderTerms'            => __( 'terms in this group', 'taxonomy-csv-import-export' ),
				'orderUnsaved'          => __( 'Unsaved changes', 'taxonomy-csv-import-export' ),
				'orderSaved'            => __( 'All changes saved', 'taxonomy-csv-import-export' ),
				'orderSaving'           => __( 'Saving batch', 'taxonomy-csv-import-export' ),
				'orderSaveComplete'     => __( 'Term order saved.', 'taxonomy-csv-import-export' ),
				'orderSaveFailed'       => __( 'The save stopped. Your changes are still here; try saving again.', 'taxonomy-csv-import-export' ),
				'massUnsavedConfirm'    => __( 'Discard the unsaved term changes?', 'taxonomy-csv-import-export' ),
				'massNoChanges'         => __( 'No term changes to save.', 'taxonomy-csv-import-export' ),
				'massSaving'            => __( 'Saving term changes...', 'taxonomy-csv-import-export' ),
				'massChecking'          => __( 'Checking URL changes...', 'taxonomy-csv-import-export' ),
				/* translators: 1: current page, 2: total pages. */
				'massPage'              => __( 'Page %1$d of %2$d', 'taxonomy-csv-import-export' ),
				'massSave'              => __( 'Save changes', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of changed rows. */
				'massSaveCount'         => __( 'Save changes (%d)', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of changed rows. */
				'massChanged'           => __( 'Changed rows: %d, not saved', 'taxonomy-csv-import-export' ),
				'massUnchanged'         => __( 'No changes yet. Type in any cell to edit.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of terms. */
				'massFound'             => __( 'Terms: %d', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of selected terms. */
				'massSelected'          => __( 'Selected: %d', 'taxonomy-csv-import-export' ),
				/* translators: %s: term name. */
				'massSelectTerm'        => __( 'Select %s', 'taxonomy-csv-import-export' ),
				/* translators: %s: term name. */
				'massNameOf'            => __( 'Name of %s', 'taxonomy-csv-import-export' ),
				/* translators: %s: term name. */
				'massSlugOf'            => __( 'Slug of %s', 'taxonomy-csv-import-export' ),
				/* translators: %d: maximum number of terms. */
				'massDeleteLimit'       => __( 'Select up to %d terms to delete at once.', 'taxonomy-csv-import-export' ),
				'massMergeHint'         => __( 'Select exactly 2 terms to merge.', 'taxonomy-csv-import-export' ),
				/* translators: %s: file format. */
				'exportDownload'        => __( 'Download (%s)', 'taxonomy-csv-import-export' ),
				/* translators: 1: number of terms, 2: file format. */
				'exportDownloadCount'   => __( 'Download %1$d terms (%2$s)', 'taxonomy-csv-import-export' ),
				/* translators: 1: visible terms, 2: all matching terms. */
				'exportShowing'         => __( 'Showing %1$d of %2$d', 'taxonomy-csv-import-export' ),
				'exportPreparing'       => __( 'Preparing…', 'taxonomy-csv-import-export' ),
				'exportWithImages'      => __( 'with images', 'taxonomy-csv-import-export' ),
				'exportAllUsers'        => __( 'All users', 'taxonomy-csv-import-export' ),
				'exportWithMeta'        => __( 'with user meta', 'taxonomy-csv-import-export' ),
				'exportWithHashes'      => __( 'with password hashes', 'taxonomy-csv-import-export' ),
				/* translators: %s: file format. */
				'importDrop'            => __( 'Drop your %s file here', 'taxonomy-csv-import-export' ),
				'importStart'           => __( 'Start import', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of ignored columns. */
				'importIgnored'         => __( '(ignored: %d)', 'taxonomy-csv-import-export' ),
				'importProFormat'       => __( 'Excel and JSON formats are available with Pro.', 'taxonomy-csv-import-export' ),
				'importWrongType'       => __( 'Choose a CSV, TXT, Excel or JSON file.', 'taxonomy-csv-import-export' ),
				'mappingMatched'        => __( 'Matched', 'taxonomy-csv-import-export' ),
				'mappingChoose'         => __( 'Needs your choice', 'taxonomy-csv-import-export' ),
				'mappingIgnored'        => __( 'Ignored', 'taxonomy-csv-import-export' ),
				'checkRunning'          => __( 'Checking your file…', 'taxonomy-csv-import-export' ),
				/* translators: %s: reasons with row counts. */
				'checkSkipped'          => __( 'Skipped rows: %s', 'taxonomy-csv-import-export' ),
				'parentTop'             => __( 'No parent (top level)', 'taxonomy-csv-import-export' ),
				/* translators: %d: maximum number of terms. */
				'parentLimit'           => __( 'Select up to %d terms to move at once.', 'taxonomy-csv-import-export' ),
				/* translators: 1: number of terms, 2: parent name. */
				'parentConfirm'         => __( 'Move the selected terms (%1$d) to "%2$s"?', 'taxonomy-csv-import-export' ),
			)
		);

		if ( false !== strpos( $hook_suffix, TAXOCSIE_PLUGIN_SLUG . '-manager' ) ) {
			$this->enqueue_manager_users();
		}

		if ( false !== strpos( $hook_suffix, TAXOCSIE_PLUGIN_SLUG . '-taxonomy' ) ) {
			wp_enqueue_script( 'taxocsie-register-taxonomy', TAXOCSIE_ASSETS_URI . '/js/register-taxonomy.js', array( 'taxocsie-scripts' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/js/register-taxonomy.js' ), true );
			wp_localize_script(
				'taxocsie-register-taxonomy',
				'taxocsieRegister',
				array(
					'english'        => 0 === strpos( get_user_locale(), 'en' ) ? 1 : 0,
					'sampleLabel'    => __( 'Genres', 'taxonomy-csv-import-export' ),
					'sampleSingular' => __( 'Genre', 'taxonomy-csv-import-export' ),
					/* translators: %s: singular taxonomy name. */
					'addNew'         => __( '+ Add new %s', 'taxonomy-csv-import-export' ),
					'noTypes'        => __( 'nothing selected', 'taxonomy-csv-import-export' ),
					'needBoth'       => __( 'Still needed: a name and at least one post type', 'taxonomy-csv-import-export' ),
					'needName'       => __( 'Still needed: a name', 'taxonomy-csv-import-export' ),
					'needTypes'      => __( 'Still needed: at least one post type', 'taxonomy-csv-import-export' ),
					'needSlug'       => __( 'Still needed: a slug in Latin letters, for example genre', 'taxonomy-csv-import-export' ),
					'ready'          => __( 'Ready to save', 'taxonomy-csv-import-export' ),
				)
			);
		}

		// Enqueue CSS
		wp_enqueue_style( 'taxocsie-style', TAXOCSIE_ASSETS_URI . '/css/menu.css', array( 'wp-components' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/menu.css' ), 'all' );
		wp_enqueue_style( 'taxocsie-tailwind', TAXOCSIE_ASSETS_URI . '/css/tailwind.css', array( 'taxocsie-style' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/tailwind.css' ), 'all' );
		if ( false !== strpos( $hook_suffix, TAXOCSIE_PLUGIN_SLUG . '-manager' ) ) {
			wp_enqueue_style( 'taxocsie-data-manager', TAXOCSIE_ASSETS_URI . '/css/data-manager.css', array( 'taxocsie-style', 'taxocsie-tailwind' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/data-manager.css' ) );
		}
		if ( 'toplevel_page_' . TAXOCSIE_PLUGIN_SLUG === $hook_suffix ) {
			wp_enqueue_style( 'taxocsie-dashboard', TAXOCSIE_ASSETS_URI . '/css/dashboard.css', array( 'taxocsie-style', 'taxocsie-tailwind' ), filemtime( TAXOCSIE_ASSETS_DIR_PATH . '/css/dashboard.css' ) );
		}

		// NEW: Enqueue dashicons for status icons
		wp_enqueue_style( 'dashicons' );
	}
}
