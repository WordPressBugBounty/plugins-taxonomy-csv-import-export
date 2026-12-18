<?php
/**
 * MCP Abilities add-on: offer chosen post types and taxonomies to AI agents.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers WordPress Abilities API abilities for the post types and taxonomies an
 * administrator picks. The WordPress MCP Adapter plugin turns public abilities into
 * MCP tools, so any post type or taxonomy registered by a plugin or theme can be
 * read (Free) or written (Pro) by an MCP client.
 *
 * Every ability runs as the signed-in user and checks that post type's or
 * taxonomy's own capabilities, so an agent can never do more than its user.
 */
final class McpAbilities {

	public const PAGE        = 'taxonomy-csv-import-export-mcp-abilities';
	public const SAVE_ACTION = 'taxocsie_mcp_abilities_save';
	public const OPTION      = 'taxocsie_mcp_abilities';
	public const FEATURE     = 'mcp_abilities';
	public const PREFIX      = 'taxocsie/';
	public const CATEGORY    = 'taxocsie-content';

	private const PER_PAGE     = 20;
	private const MAX_PER_PAGE = 100;

	/** WordPress internals that are not content an agent should edit. */
	private const HIDDEN_POST_TYPES = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' );
	private const HIDDEN_TAXONOMIES = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category' );

	public static function init(): void {
		// Without the MCP Adapter the add-on does nothing: no menu, no abilities.
		if ( ! AddonSettings::is_enabled( 'mcp_abilities' ) || ! self::is_ready() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 19 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		McpCommand::init();
	}

	/* -------------------------------------------------------
		Environment
	------------------------------------------------------- */

	/** The Abilities API is part of WordPress 6.9 and later. */
	public static function is_api_available(): bool {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' ) && function_exists( 'wp_get_abilities' );
	}

	/** Whether the WordPress MCP Adapter plugin is loaded. */
	public static function is_adapter_active(): bool {
		/*
		 * WooCommerce (and other plugins) ship the adapter library in their vendor folder, so
		 * an autoloading class_exists() is true even when no MCP server runs. Count the adapter
		 * as active only when its classes are already loaded (the MCP Adapter plugin loads
		 * them while it boots), when a newer adapter has defined its version, or when
		 * WooCommerce's own MCP feature, which starts its bundled adapter, is on.
		 */
		$active = class_exists( 'WP\\MCP\\Plugin', false )
			|| class_exists( 'WP\\MCP\\Core\\McpAdapter', false )
			|| defined( 'WP_MCP_VERSION' )
			|| self::is_woocommerce_mcp_enabled();
		/**
		 * Filters whether an MCP adapter is considered active.
		 *
		 * @since 2.6.0
		 *
		 * @param bool $active Whether the WordPress MCP Adapter was detected.
		 */
		return (bool) apply_filters( 'taxocsie_mcp_adapter_active', $active );
	}

	/** WooCommerce's "MCP integration" feature starts the adapter bundled with WooCommerce. */
	private static function is_woocommerce_mcp_enabled(): bool {
		if ( ! class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			return false;
		}
		try {
			return (bool) \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'mcp_integration' );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/** The add-on can be switched on and run only with the Abilities API and the MCP Adapter. */
	public static function is_ready(): bool {
		return self::is_api_available() && self::is_adapter_active();
	}

	/** Create, update and delete abilities need Pro. */
	public static function is_pro(): bool {
		return class_exists( 'TaxoCSIE\\Premium\\PremiumAccess' ) && ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_feature( self::FEATURE );
	}

	/* -------------------------------------------------------
		Settings
	------------------------------------------------------- */

	/**
	 * Saved choices: array( 'post_types' => array( slug => array( 'read' => bool, 'write' => bool ) ), 'taxonomies' => ... ).
	 *
	 * @return array{post_types: array<string, array{read: bool, write: bool}>, taxonomies: array<string, array{read: bool, write: bool}>}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$clean = array(
			'post_types' => array(),
			'taxonomies' => array(),
		);
		foreach ( array_keys( $clean ) as $group ) {
			$items = isset( $saved[ $group ] ) && is_array( $saved[ $group ] ) ? $saved[ $group ] : array();
			foreach ( $items as $slug => $access ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug || ! is_array( $access ) ) {
					continue;
				}
				$read  = ! empty( $access['read'] );
				$write = ! empty( $access['write'] );
				if ( $read || $write ) {
					$clean[ $group ][ $slug ] = array(
						'read'  => $read,
						'write' => $write,
					);
				}
			}
		}
		return $clean;
	}

	/** @return array<string, \WP_Post_Type> Post types an administrator can choose, by slug. */
	public static function selectable_post_types(): array {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $slug => $object ) {
			if ( in_array( $slug, self::HIDDEN_POST_TYPES, true ) || ( ! $object->public && ! $object->show_ui ) ) {
				continue;
			}
			$types[ $slug ] = $object;
		}
		ksort( $types );
		return $types;
	}

	/** @return array<string, \WP_Taxonomy> Taxonomies an administrator can choose, by slug. */
	public static function selectable_taxonomies(): array {
		$taxonomies = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $slug => $object ) {
			if ( in_array( $slug, self::HIDDEN_TAXONOMIES, true ) || ( ! $object->public && ! $object->show_ui ) ) {
				continue;
			}
			$taxonomies[ $slug ] = $object;
		}
		ksort( $taxonomies );
		return $taxonomies;
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$pro      = self::is_pro();
		$previous = self::settings();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each key and value is sanitized below.
		$raw      = isset( $_POST['taxocsie_mcp'] ) && is_array( $_POST['taxocsie_mcp'] ) ? wp_unslash( $_POST['taxocsie_mcp'] ) : array();
		$allowed  = array(
			'post_types' => self::selectable_post_types(),
			'taxonomies' => self::selectable_taxonomies(),
		);
		$settings = array(
			'post_types' => array(),
			'taxonomies' => array(),
		);
		foreach ( $allowed as $group => $objects ) {
			foreach ( array_keys( $objects ) as $slug ) {
				$row  = isset( $raw[ $group ][ $slug ] ) && is_array( $raw[ $group ][ $slug ] ) ? $raw[ $group ][ $slug ] : array();
				$read = ! empty( $row['read'] );
				// Without Pro the write box is locked; keep what was saved so a lapsed license does not wipe choices.
				$write = $pro ? ! empty( $row['write'] ) : ! empty( $previous[ $group ][ $slug ]['write'] );
				if ( $read || $write ) {
					$settings[ $group ][ $slug ] = array(
						'read'  => $read,
						'write' => $write,
					);
				}
			}
			// Keep choices for items whose plugin is switched off right now.
			foreach ( $previous[ $group ] as $slug => $access ) {
				if ( ! isset( $objects[ $slug ] ) ) {
					$settings[ $group ][ $slug ] = $access;
				}
			}
		}
		update_option( self::OPTION, $settings, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/* -------------------------------------------------------
		Admin page
	------------------------------------------------------- */

	public static function add_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'MCP Abilities', 'taxonomy-csv-import-export' ),
			__( 'MCP Abilities', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE,
			array( McpAbilitiesView::class, 'render' )
		);
	}

	public static function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || false === strpos( $hook, self::PAGE ) ) {
			return;
		}
		$css = TAXOCSIE_ASSETS_DIR_PATH . '/css/mcp-abilities.css';
		wp_enqueue_style( 'taxocsie-mcp-abilities', TAXOCSIE_ASSETS_URI . '/css/mcp-abilities.css', array(), (string) filemtime( $css ) );
	}

	/* -------------------------------------------------------
		Ability names
	------------------------------------------------------- */

	/** Ability names allow only lowercase letters, digits and dashes. */
	public static function name_part( string $slug ): string {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $slug ) ), '-' );
	}

	/**
	 * Ability names for one post type, grouped by access level.
	 *
	 * @return array{read: array<string, string>, write: array<string, string>}
	 */
	public static function post_type_ability_names( string $slug ): array {
		$part = self::name_part( $slug );
		return array(
			'read'  => array(
				'list' => self::PREFIX . 'list-' . $part . '-posts',
				'get'  => self::PREFIX . 'get-' . $part . '-post',
			),
			'write' => array(
				'create' => self::PREFIX . 'create-' . $part . '-post',
				'update' => self::PREFIX . 'update-' . $part . '-post',
				'delete' => self::PREFIX . 'delete-' . $part . '-post',
			),
		);
	}

	/**
	 * Ability names for one taxonomy, grouped by access level.
	 *
	 * @return array{read: array<string, string>, write: array<string, string>}
	 */
	public static function taxonomy_ability_names( string $slug ): array {
		$part = self::name_part( $slug );
		return array(
			'read'  => array(
				'list' => self::PREFIX . 'list-' . $part . '-terms',
				'get'  => self::PREFIX . 'get-' . $part . '-term',
			),
			'write' => array(
				'create' => self::PREFIX . 'create-' . $part . '-term',
				'update' => self::PREFIX . 'update-' . $part . '-term',
				'delete' => self::PREFIX . 'delete-' . $part . '-term',
				'assign' => self::PREFIX . 'assign-' . $part . '-terms',
			),
		);
	}

	/**
	 * Abilities registered by other plugins that already cover a post type or taxonomy.
	 * A match is an ability whose name contains the slug as a whole word, or whose input
	 * lists the slug as an allowed post_type or taxonomy value. It is a hint, not proof.
	 *
	 * @param string $slug  Post type or taxonomy slug.
	 * @param string $field 'post_type' or 'taxonomy'.
	 * @return string[] Ability names.
	 */
	public static function existing_abilities( string $slug, string $field ): array {
		static $abilities = null;
		if ( null === $abilities ) {
			$abilities = self::is_api_available() ? wp_get_abilities() : array();
		}
		$part    = self::name_part( $slug );
		$pattern = '~(^|[/-])' . preg_quote( $part, '~' ) . 's?([/-]|$)~';
		$found   = array();
		foreach ( $abilities as $ability ) {
			$name = $ability->get_name();
			if ( 0 === strpos( $name, self::PREFIX ) ) {
				continue;
			}
			$schema = $ability->get_input_schema();
			$enum   = isset( $schema['properties'][ $field ]['enum'] ) && is_array( $schema['properties'][ $field ]['enum'] ) ? $schema['properties'][ $field ]['enum'] : array();
			if ( preg_match( $pattern, $name ) || in_array( $slug, $enum, true ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/* -------------------------------------------------------
		Registration
	------------------------------------------------------- */

	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) || ! function_exists( 'wp_has_ability_category' ) || wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Content (WP Taxonomy Manager)', 'taxonomy-csv-import-export' ),
				'description' => __( 'Read and manage posts of chosen post types and terms of chosen taxonomies.', 'taxonomy-csv-import-export' ),
			)
		);
	}

	public static function register_abilities(): void {
		if ( ! self::is_api_available() || ! function_exists( 'wp_has_ability_category' ) || ! wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		$settings = self::settings();
		$pro      = self::is_pro();
		$used     = array();

		foreach ( $settings['post_types'] as $slug => $access ) {
			$object = get_post_type_object( $slug );
			$part   = 'post:' . self::name_part( $slug );
			if ( ! $object || in_array( $slug, self::HIDDEN_POST_TYPES, true ) || isset( $used[ $part ] ) ) {
				continue;
			}
			$used[ $part ] = true;
			$names         = self::post_type_ability_names( $slug );
			if ( $access['read'] ) {
				self::register_post_read( $object, $names['read'] );
			}
			if ( $pro && $access['write'] ) {
				self::register_post_write( $object, $names['write'] );
			}
		}

		foreach ( $settings['taxonomies'] as $slug => $access ) {
			$object = get_taxonomy( $slug );
			$part   = 'tax:' . self::name_part( $slug );
			if ( ! $object || in_array( $slug, self::HIDDEN_TAXONOMIES, true ) || isset( $used[ $part ] ) ) {
				continue;
			}
			$used[ $part ] = true;
			$names         = self::taxonomy_ability_names( $slug );
			if ( $access['read'] ) {
				self::register_term_read( $object, $names['read'] );
			}
			if ( $pro && $access['write'] ) {
				self::register_term_write( $object, $names['write'] );
			}
		}
	}

	/**
	 * Register one ability as public, so the REST API and the MCP Adapter offer it.
	 *
	 * @param string               $name        Ability name.
	 * @param array<string, mixed> $args        Ability arguments.
	 * @param array<string, bool>  $annotations Behaviour hints.
	 */
	private static function add( string $name, array $args, array $annotations ): void {
		if ( ! function_exists( 'wp_has_ability' ) || wp_has_ability( $name ) ) {
			return;
		}
		$args['category'] = self::CATEGORY;
		$args['meta']     = array(
			'annotations'  => $annotations,
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);
		wp_register_ability( $name, $args );
	}

	/* -------------------------------------------------------
		Post abilities
	------------------------------------------------------- */

	private static function register_post_read( \WP_Post_Type $type, array $names ): void {
		$slug     = $type->name;
		$label    = $type->labels->name;
		$singular = $type->labels->singular_name;
		$statuses = array_values( array_diff( array_keys( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ), array( 'auto-draft' ) ) );

		$list_props = array(
			'search'   => array(
				'type'        => 'string',
				'description' => __( 'Search words in the title and content.', 'taxonomy-csv-import-export' ),
			),
			'status'   => array(
				'type'        => 'string',
				'enum'        => array_merge( array( 'any' ), $statuses ),
				'description' => __( 'Only items with this status. Default: any.', 'taxonomy-csv-import-export' ),
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => self::MAX_PER_PAGE,
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'orderby'  => array(
				'type' => 'string',
				'enum' => array( 'date', 'modified', 'title', 'menu_order', 'id' ),
			),
			'order'    => array(
				'type' => 'string',
				'enum' => array( 'asc', 'desc' ),
			),
		);
		if ( $type->hierarchical ) {
			$list_props['parent'] = array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Only children of this item ID. Use 0 for top-level items.', 'taxonomy-csv-import-export' ),
			);
		}
		$filter_taxonomies = self::post_type_taxonomies( $slug );
		if ( $filter_taxonomies ) {
			$list_props['term'] = array(
				'type'                 => 'object',
				'description'          => __( 'Only items that have one of these terms, as { "taxonomy": "term slug or ID" }.', 'taxonomy-csv-import-export' ),
				'properties'           => array(
					'taxonomy' => array(
						'type' => 'string',
						'enum' => $filter_taxonomies,
					),
					'terms'    => array(
						'type'  => 'array',
						'items' => array( 'type' => array( 'string', 'integer' ) ),
					),
				),
				'required'             => array( 'taxonomy', 'terms' ),
				'additionalProperties' => false,
			);
		}

		self::add(
			$names['list'],
			array(
				/* translators: %s: post type plural name, such as "Books". */
				'label'               => sprintf( __( 'List %s', 'taxonomy-csv-import-export' ), $label ),
				/* translators: 1: post type plural name, 2: post type slug. */
				'description'         => sprintf( __( 'Lists %1$s (post type "%2$s") with search, status, term and paging filters. Returns IDs, titles, statuses, dates and links; use the matching get ability for the full content.', 'taxonomy-csv-import-export' ), $label, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $list_props,
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => self::list_output_schema( self::post_summary_schema() ),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					return self::list_posts( $slug, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => static function () use ( $type ): bool {
					return current_user_can( $type->cap->edit_posts );
				},
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		self::add(
			$names['get'],
			array(
				/* translators: %s: post type singular name, such as "Book". */
				'label'               => sprintf( __( 'Get %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: post type singular name, 2: post type slug. */
				'description'         => sprintf( __( 'Returns one %1$s (post type "%2$s") by ID: title, raw content, excerpt, status, parent, author, terms of every taxonomy, and the custom fields the site shares through the REST API.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::post_full_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					$post = self::typed_post( $input, $slug );
					return is_wp_error( $post ) ? $post : self::post_full( $post );
				},
				'permission_callback' => static function ( $input = array() ) use ( $type ): bool {
					$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
					return current_user_can( $type->cap->edit_posts ) && ( $id <= 0 || current_user_can( 'read_post', $id ) );
				},
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
	}

	private static function register_post_write( \WP_Post_Type $type, array $names ): void {
		$slug     = $type->name;
		$singular = $type->labels->singular_name;
		$fields   = self::post_write_properties( $type );

		self::add(
			$names['create'],
			array(
				/* translators: %s: post type singular name, such as "Book". */
				'label'               => sprintf( __( 'Create %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: post type singular name, 2: post type slug. */
				'description'         => sprintf( __( 'Creates a %1$s (post type "%2$s"). It is saved as a draft unless another status is given. Terms are given per taxonomy as names, slugs or IDs and must already exist.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $fields,
					'required'             => array( 'title' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::post_full_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $type ) {
					return self::save_post( $type, is_array( $input ) ? $input : array(), 0 );
				},
				'permission_callback' => static function () use ( $type ): bool {
					return self::is_pro() && current_user_can( $type->cap->create_posts );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			)
		);

		self::add(
			$names['update'],
			array(
				/* translators: %s: post type singular name, such as "Book". */
				'label'               => sprintf( __( 'Update %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: post type singular name, 2: post type slug. */
				'description'         => sprintf( __( 'Updates a %1$s (post type "%2$s") by ID. Only the fields given are changed. Terms given for a taxonomy replace that taxonomy\'s current terms.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					) + $fields,
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::post_full_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $type ) {
					$post = self::typed_post( $input, $type->name );
					return is_wp_error( $post ) ? $post : self::save_post( $type, $input, $post->ID );
				},
				'permission_callback' => static function ( $input = array() ): bool {
					$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
					return self::is_pro() && $id > 0 && current_user_can( 'edit_post', $id );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		self::add(
			$names['delete'],
			array(
				/* translators: %s: post type singular name, such as "Book". */
				'label'               => sprintf( __( 'Delete %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: post type singular name, 2: post type slug. */
				'description'         => sprintf( __( 'Moves a %1$s (post type "%2$s") to the Trash. Set force to true to delete it permanently instead.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'force' => array(
							'type'        => 'boolean',
							'description' => __( 'Delete permanently instead of moving to the Trash. Default: false.', 'taxonomy-csv-import-export' ),
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'trashed' => array( 'type' => 'boolean' ),
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					$post = self::typed_post( $input, $slug );
					if ( is_wp_error( $post ) ) {
						return $post;
					}
					$force = ! empty( $input['force'] ) || ! EMPTY_TRASH_DAYS;
					if ( ! $force && 'trash' === $post->post_status ) {
						return new \WP_Error( 'taxocsie_mcp_already_trashed', __( 'This item is already in the Trash. Use force to delete it permanently.', 'taxonomy-csv-import-export' ) );
					}
					$result = $force ? wp_delete_post( $post->ID, true ) : wp_trash_post( $post->ID );
					if ( ! $result ) {
						return new \WP_Error( 'taxocsie_mcp_delete_failed', __( 'The item could not be deleted.', 'taxonomy-csv-import-export' ) );
					}
					return array(
						'id'      => $post->ID,
						'trashed' => ! $force,
						'deleted' => $force,
					);
				},
				'permission_callback' => static function ( $input = array() ): bool {
					$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
					return self::is_pro() && $id > 0 && current_user_can( 'delete_post', $id );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => false,
			)
		);
	}

	/** @return string[] Taxonomies attached to a post type that are not hidden internals. */
	private static function post_type_taxonomies( string $post_type ): array {
		return array_values( array_diff( get_object_taxonomies( $post_type ), self::HIDDEN_TAXONOMIES ) );
	}

	/** Custom fields shared through the REST API, which their plugin marked safe to expose. */
	private static function post_meta_keys( string $post_type ): array {
		$keys = array();
		foreach ( array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) ) as $key => $args ) {
			if ( ! empty( $args['show_in_rest'] ) ) {
				$keys[ $key ] = $args;
			}
		}
		return $keys;
	}

	/** Fields accepted by create and update. */
	private static function post_write_properties( \WP_Post_Type $type ): array {
		$statuses = array( 'draft', 'pending', 'private', 'publish', 'future' );
		$props    = array(
			'title'   => array( 'type' => 'string' ),
			'content' => array(
				'type'        => 'string',
				'description' => __( 'HTML or block markup.', 'taxonomy-csv-import-export' ),
			),
			'excerpt' => array( 'type' => 'string' ),
			'status'  => array(
				'type' => 'string',
				'enum' => $statuses,
			),
			'slug'    => array( 'type' => 'string' ),
			'date'    => array(
				'type'        => 'string',
				'description' => __( 'Publish date in the site\'s time zone, such as 2026-12-31 09:00:00. Needed for the future status.', 'taxonomy-csv-import-export' ),
			),
		);
		if ( $type->hierarchical ) {
			$props['parent'] = array(
				'type'    => 'integer',
				'minimum' => 0,
			);
		}
		if ( post_type_supports( $type->name, 'page-attributes' ) ) {
			$props['menu_order'] = array( 'type' => 'integer' );
		}
		$taxonomies = self::post_type_taxonomies( $type->name );
		if ( $taxonomies ) {
			$term_props = array();
			foreach ( $taxonomies as $taxonomy ) {
				$term_props[ $taxonomy ] = array(
					'type'  => 'array',
					'items' => array( 'type' => array( 'string', 'integer' ) ),
				);
			}
			$props['terms'] = array(
				'type'                 => 'object',
				'description'          => __( 'Terms per taxonomy, as names, slugs or IDs. Replaces that taxonomy\'s terms.', 'taxonomy-csv-import-export' ),
				'properties'           => $term_props,
				'additionalProperties' => false,
			);
		}
		$meta = self::post_meta_keys( $type->name );
		if ( $meta ) {
			$props['meta'] = array(
				'type'                 => 'object',
				'description'          => __( 'Custom fields to set.', 'taxonomy-csv-import-export' ),
				'properties'           => array_map( array( __CLASS__, 'meta_schema' ), $meta ),
				'additionalProperties' => false,
			);
		}
		return $props;
	}

	/** JSON schema of a registered meta key. */
	public static function meta_schema( array $args ): array {
		$type   = isset( $args['type'] ) && in_array( $args['type'], array( 'string', 'boolean', 'integer', 'number', 'array', 'object' ), true ) ? $args['type'] : 'string';
		$schema = is_array( $args['show_in_rest'] ) && isset( $args['show_in_rest']['schema'] ) && is_array( $args['show_in_rest']['schema'] ) ? $args['show_in_rest']['schema'] : array();
		$schema = array_merge( array( 'type' => $type ), $schema );
		if ( empty( $args['single'] ) ) {
			$schema = array(
				'type'  => 'array',
				'items' => $schema,
			);
		}
		if ( ! empty( $args['description'] ) ) {
			$schema['description'] = (string) $args['description'];
		}
		return $schema;
	}

	/** @return \WP_Post|\WP_Error The post with the input ID, only if it has the expected type. */
	private static function typed_post( $input, string $post_type ) {
		$id   = is_array( $input ) && isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || $post->post_type !== $post_type || 'auto-draft' === $post->post_status ) {
			return new \WP_Error( 'taxocsie_mcp_not_found', __( 'No item of this type has that ID.', 'taxonomy-csv-import-export' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	private static function list_posts( string $post_type, array $input ): array {
		$per_page = isset( $input['per_page'] ) ? max( 1, min( self::MAX_PER_PAGE, (int) $input['per_page'] ) ) : self::PER_PAGE;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$orderby  = isset( $input['orderby'] ) ? (string) $input['orderby'] : 'date';
		$args     = array(
			'post_type'           => $post_type,
			'post_status'         => isset( $input['status'] ) ? (string) $input['status'] : 'any',
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => 'id' === $orderby ? 'ID' : $orderby,
			'order'               => isset( $input['order'] ) ? strtoupper( (string) $input['order'] ) : ( 'title' === $orderby || 'menu_order' === $orderby ? 'ASC' : 'DESC' ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
			'suppress_filters'    => false,
		);
		if ( isset( $input['search'] ) && '' !== trim( (string) $input['search'] ) ) {
			$args['s'] = (string) $input['search'];
		}
		if ( isset( $input['parent'] ) ) {
			$args['post_parent'] = (int) $input['parent'];
		}
		if ( isset( $input['term']['taxonomy'], $input['term']['terms'] ) && in_array( $input['term']['taxonomy'], self::post_type_taxonomies( $post_type ), true ) ) {
			$ids = array();
			foreach ( (array) $input['term']['terms'] as $value ) {
				$term = self::find_term( $value, (string) $input['term']['taxonomy'] );
				if ( $term ) {
					$ids[] = $term->term_id;
				}
			}
			// Unknown terms match nothing instead of silently dropping the filter.
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Requested filter.
				array(
					'taxonomy' => (string) $input['term']['taxonomy'],
					'field'    => 'term_id',
					'terms'    => $ids ? $ids : array( 0 ),
				),
			);
		}
		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( $post instanceof \WP_Post && current_user_can( 'read_post', $post->ID ) ) {
				$items[] = self::post_summary( $post );
			}
		}
		return array(
			'items' => $items,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'page'  => $page,
		);
	}

	private static function post_summary( \WP_Post $post ): array {
		return array(
			'id'       => $post->ID,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'slug'     => $post->post_name,
			'date'     => (string) mysql2date( 'c', $post->post_date, false ),
			'modified' => (string) mysql2date( 'c', $post->post_modified, false ),
			'link'     => (string) get_permalink( $post ),
		);
	}

	private static function post_full( \WP_Post $post, array $warnings = array() ): array {
		$terms = array();
		foreach ( self::post_type_taxonomies( $post->post_type ) as $taxonomy ) {
			$assigned           = get_the_terms( $post, $taxonomy );
			$terms[ $taxonomy ] = is_array( $assigned ) ? array_map( array( __CLASS__, 'term_ref' ), $assigned ) : array();
		}
		$meta = array();
		foreach ( self::post_meta_keys( $post->post_type ) as $key => $args ) {
			if ( ! is_protected_meta( $key, 'post' ) || current_user_can( 'edit_post_meta', $post->ID, $key ) ) {
				$meta[ $key ] = get_post_meta( $post->ID, $key, ! empty( $args['single'] ) );
			}
		}
		$data = self::post_summary( $post ) + array(
			'content'        => $post->post_content,
			'excerpt'        => $post->post_excerpt,
			'author'         => (int) $post->post_author,
			'parent'         => (int) $post->post_parent,
			'menu_order'     => (int) $post->menu_order,
			'featured_image' => (int) get_post_thumbnail_id( $post ),
			'terms'          => (object) $terms,
			'meta'           => (object) $meta,
		);
		if ( $warnings ) {
			$data['warnings'] = $warnings;
		}
		return $data;
	}

	/**
	 * Create (when $post_id is 0) or update a post of one type.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function save_post( \WP_Post_Type $type, array $input, int $post_id ) {
		$data = array();
		if ( $post_id ) {
			$data['ID'] = $post_id;
		} else {
			$data['post_type']   = $type->name;
			$data['post_status'] = 'draft';
		}
		$map = array(
			'title'      => 'post_title',
			'content'    => 'post_content',
			'excerpt'    => 'post_excerpt',
			'slug'       => 'post_name',
			'menu_order' => 'menu_order',
		);
		foreach ( $map as $field => $column ) {
			if ( array_key_exists( $field, $input ) ) {
				$data[ $column ] = 'menu_order' === $field ? (int) $input[ $field ] : (string) $input[ $field ];
			}
		}
		if ( isset( $input['slug'] ) ) {
			$data['post_name'] = sanitize_title( (string) $input['slug'] );
		}

		if ( isset( $input['status'] ) ) {
			$status = (string) $input['status'];
			if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
				return new \WP_Error( 'taxocsie_mcp_cannot_publish', __( 'You are not allowed to publish items of this type. Use draft or pending.', 'taxonomy-csv-import-export' ), array( 'status' => 403 ) );
			}
			$data['post_status'] = $status;
		}
		if ( isset( $input['date'] ) ) {
			$timestamp = strtotime( (string) $input['date'] );
			if ( false === $timestamp ) {
				return new \WP_Error( 'taxocsie_mcp_bad_date', __( 'The date could not be read. Use a format such as 2026-12-31 09:00:00.', 'taxonomy-csv-import-export' ) );
			}
			$data['post_date']     = gmdate( 'Y-m-d H:i:s', $timestamp );
			$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
			$data['edit_date']     = true;
		}
		if ( array_key_exists( 'parent', $input ) && $type->hierarchical ) {
			$parent = (int) $input['parent'];
			if ( $parent > 0 ) {
				$parent_post = get_post( $parent );
				if ( ! $parent_post || $parent_post->post_type !== $type->name || $parent === $post_id ) {
					return new \WP_Error( 'taxocsie_mcp_bad_parent', __( 'The parent must be another item of the same type.', 'taxonomy-csv-import-export' ) );
				}
			}
			$data['post_parent'] = $parent;
		}

		// Resolve every term before anything is saved, so a typo cannot leave a half-saved item.
		$terms = array();
		if ( isset( $input['terms'] ) && is_array( $input['terms'] ) ) {
			foreach ( $input['terms'] as $taxonomy => $values ) {
				$taxonomy = (string) $taxonomy;
				if ( ! in_array( $taxonomy, self::post_type_taxonomies( $type->name ), true ) ) {
					continue;
				}
				$tax_object = get_taxonomy( $taxonomy );
				if ( ! $tax_object || ! current_user_can( $tax_object->cap->assign_terms ) ) {
					/* translators: %s: taxonomy slug. */
					return new \WP_Error( 'taxocsie_mcp_cannot_assign', sprintf( __( 'You are not allowed to assign terms of "%s".', 'taxonomy-csv-import-export' ), $taxonomy ), array( 'status' => 403 ) );
				}
				$resolved = self::resolve_terms( (array) $values, $taxonomy );
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
				$terms[ $taxonomy ] = $resolved;
			}
		}

		$meta     = isset( $input['meta'] ) && is_array( $input['meta'] ) ? $input['meta'] : array();
		$allowed  = self::post_meta_keys( $type->name );
		$warnings = array();

		$result = $post_id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$post_id = (int) $result;

		foreach ( $terms as $taxonomy => $ids ) {
			$set = wp_set_object_terms( $post_id, $ids, $taxonomy );
			if ( is_wp_error( $set ) ) {
				$warnings[] = $set->get_error_message();
			}
		}
		foreach ( $meta as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $allowed[ $key ] ) || ! current_user_can( 'edit_post_meta', $post_id, $key ) ) {
				/* translators: %s: custom field key. */
				$warnings[] = sprintf( __( 'The custom field "%s" was not saved: you are not allowed to edit it.', 'taxonomy-csv-import-export' ), $key );
				continue;
			}
			if ( ! empty( $allowed[ $key ]['single'] ) ) {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			} else {
				delete_post_meta( $post_id, $key );
				foreach ( (array) $value as $item ) {
					add_post_meta( $post_id, $key, wp_slash( $item ) );
				}
			}
		}

		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? self::post_full( $post, $warnings ) : new \WP_Error( 'taxocsie_mcp_save_failed', __( 'The item could not be saved.', 'taxonomy-csv-import-export' ) );
	}

	/* -------------------------------------------------------
		Term abilities
	------------------------------------------------------- */

	private static function register_term_read( \WP_Taxonomy $taxonomy, array $names ): void {
		$slug     = $taxonomy->name;
		$label    = $taxonomy->labels->name;
		$singular = $taxonomy->labels->singular_name;

		$props = array(
			'search'     => array( 'type' => 'string' ),
			'hide_empty' => array(
				'type'        => 'boolean',
				'description' => __( 'Leave out terms with no items. Default: false.', 'taxonomy-csv-import-export' ),
			),
			'per_page'   => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => self::MAX_PER_PAGE,
			),
			'page'       => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'orderby'    => array(
				'type' => 'string',
				'enum' => array( 'name', 'slug', 'count', 'id' ),
			),
			'order'      => array(
				'type' => 'string',
				'enum' => array( 'asc', 'desc' ),
			),
		);
		if ( $taxonomy->hierarchical ) {
			$props['parent'] = array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Only direct children of this term ID. Use 0 for top-level terms.', 'taxonomy-csv-import-export' ),
			);
		}

		self::add(
			$names['list'],
			array(
				/* translators: %s: taxonomy plural name, such as "Genres". */
				'label'               => sprintf( __( 'List %s', 'taxonomy-csv-import-export' ), $label ),
				/* translators: 1: taxonomy plural name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Lists terms of %1$s (taxonomy "%2$s") with ID, name, slug, parent, description and item count.', 'taxonomy-csv-import-export' ), $label, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $props,
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => self::list_output_schema( self::term_schema() ),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					return self::list_terms( $slug, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => static function () use ( $taxonomy ): bool {
					return current_user_can( $taxonomy->cap->assign_terms );
				},
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		self::add(
			$names['get'],
			array(
				/* translators: %s: taxonomy singular name, such as "Genre". */
				'label'               => sprintf( __( 'Get %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: taxonomy singular name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Returns one %1$s term (taxonomy "%2$s") by ID, slug or exact name, with its archive link and the term fields the site shares through the REST API.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'term' => array(
							'type'        => array( 'integer', 'string' ),
							'description' => __( 'Term ID, slug or exact name.', 'taxonomy-csv-import-export' ),
						),
					),
					'required'             => array( 'term' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::term_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					$term = self::find_term( $input['term'] ?? '', $slug );
					return $term ? self::term_data( $term, true ) : self::term_not_found();
				},
				'permission_callback' => static function () use ( $taxonomy ): bool {
					return current_user_can( $taxonomy->cap->assign_terms );
				},
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
	}

	private static function register_term_write( \WP_Taxonomy $taxonomy, array $names ): void {
		$slug     = $taxonomy->name;
		$singular = $taxonomy->labels->singular_name;
		$label    = $taxonomy->labels->name;
		$fields   = array(
			'name'        => array( 'type' => 'string' ),
			'slug'        => array( 'type' => 'string' ),
			'description' => array( 'type' => 'string' ),
		);
		if ( $taxonomy->hierarchical ) {
			$fields['parent'] = array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Parent term ID, or 0 for a top-level term.', 'taxonomy-csv-import-export' ),
			);
		}

		self::add(
			$names['create'],
			array(
				/* translators: %s: taxonomy singular name, such as "Genre". */
				'label'               => sprintf( __( 'Create %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: taxonomy singular name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Creates a %1$s term (taxonomy "%2$s"). Fails if a term with the same name already exists under the same parent.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => $fields,
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::term_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $taxonomy ) {
					return self::create_term( $taxonomy, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => static function () use ( $taxonomy ): bool {
					return self::is_pro() && current_user_can( $taxonomy->cap->manage_terms );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			)
		);

		self::add(
			$names['update'],
			array(
				/* translators: %s: taxonomy singular name, such as "Genre". */
				'label'               => sprintf( __( 'Update %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: taxonomy singular name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Updates a %1$s term (taxonomy "%2$s") by ID. Only the fields given are changed. A new slug changes the term\'s archive URL. The change is recorded in History.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					) + $fields,
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => self::term_schema(),
				'execute_callback'    => static function ( $input = array() ) use ( $taxonomy ) {
					return self::update_term( $taxonomy, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => static function ( $input = array() ): bool {
					$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
					return self::is_pro() && $id > 0 && current_user_can( 'edit_term', $id );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		self::add(
			$names['delete'],
			array(
				/* translators: %s: taxonomy singular name, such as "Genre". */
				'label'               => sprintf( __( 'Delete %s', 'taxonomy-csv-import-export' ), $singular ),
				/* translators: 1: taxonomy singular name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Permanently deletes a %1$s term (taxonomy "%2$s") by ID. Items keep their other terms; child terms move up to the deleted term\'s parent. The default term cannot be deleted.', 'taxonomy-csv-import-export' ), $singular, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'deleted' => array( 'type' => 'boolean' ),
					),
				),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					$term = self::find_term( isset( $input['id'] ) ? (int) $input['id'] : 0, $slug );
					if ( ! $term ) {
						return self::term_not_found();
					}
					if ( self::is_default_term( $term ) ) {
						return new \WP_Error( 'taxocsie_mcp_default_term', __( 'The default term of this taxonomy cannot be deleted.', 'taxonomy-csv-import-export' ), array( 'status' => 403 ) );
					}
					$result = wp_delete_term( $term->term_id, $slug );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					if ( true !== $result ) {
						return new \WP_Error( 'taxocsie_mcp_delete_failed', __( 'The term could not be deleted.', 'taxonomy-csv-import-export' ) );
					}
					return array(
						'id'      => $term->term_id,
						'deleted' => true,
					);
				},
				'permission_callback' => static function ( $input = array() ): bool {
					$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
					return self::is_pro() && $id > 0 && current_user_can( 'delete_term', $id );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => false,
			)
		);

		self::add(
			$names['assign'],
			array(
				/* translators: %s: taxonomy plural name, such as "Genres". */
				'label'               => sprintf( __( 'Assign %s to an item', 'taxonomy-csv-import-export' ), $label ),
				/* translators: 1: taxonomy plural name, 2: taxonomy slug. */
				'description'         => sprintf( __( 'Adds, removes or replaces the %1$s (taxonomy "%2$s") of one post or other item. Terms are names, slugs or IDs and must already exist.', 'taxonomy-csv-import-export' ), $label, $slug ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'terms'   => array(
							'type'  => 'array',
							'items' => array( 'type' => array( 'string', 'integer' ) ),
						),
						'mode'    => array(
							'type'        => 'string',
							'enum'        => array( 'add', 'remove', 'replace' ),
							'description' => __( 'Default: add.', 'taxonomy-csv-import-export' ),
						),
					),
					'required'             => array( 'post_id', 'terms' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'terms'   => array(
							'type'  => 'array',
							'items' => self::term_ref_schema(),
						),
					),
				),
				'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
					return self::assign_terms( $slug, is_array( $input ) ? $input : array() );
				},
				'permission_callback' => static function ( $input = array() ) use ( $taxonomy ): bool {
					$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
					return self::is_pro() && $post_id > 0 && current_user_can( 'edit_post', $post_id ) && current_user_can( $taxonomy->cap->assign_terms );
				},
			),
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
	}

	/**
	 * A term of one taxonomy by ID, slug or exact name.
	 *
	 * @param mixed $value Term ID, slug or name.
	 */
	private static function find_term( $value, string $taxonomy ): ?\WP_Term {
		$term = null;
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			$term = get_term( (int) $value, $taxonomy );
		} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
			$term = get_term_by( 'slug', sanitize_title( $value ), $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				$term = get_term_by( 'name', $value, $taxonomy );
			}
		}
		return $term instanceof \WP_Term && $term->taxonomy === $taxonomy ? $term : null;
	}

	/**
	 * Term IDs for a list of names, slugs or IDs, or an error naming the ones not found.
	 *
	 * @param array<int, mixed> $values Names, slugs or IDs.
	 * @return int[]|\WP_Error
	 */
	private static function resolve_terms( array $values, string $taxonomy ) {
		$ids     = array();
		$missing = array();
		foreach ( $values as $value ) {
			$term = self::find_term( $value, $taxonomy );
			if ( $term ) {
				$ids[] = $term->term_id;
			} else {
				$missing[] = is_scalar( $value ) ? (string) $value : '?';
			}
		}
		if ( $missing ) {
			return new \WP_Error(
				'taxocsie_mcp_unknown_terms',
				/* translators: 1: taxonomy slug, 2: comma-separated term names. */
				sprintf( __( 'These %1$s terms do not exist: %2$s. Create them first or check the spelling.', 'taxonomy-csv-import-export' ), $taxonomy, implode( ', ', $missing ) )
			);
		}
		return array_values( array_unique( $ids ) );
	}

	private static function is_default_term( \WP_Term $term ): bool {
		$default = 'category' === $term->taxonomy ? (int) get_option( 'default_category' ) : (int) get_option( 'default_term_' . $term->taxonomy );
		return $default > 0 && $default === (int) $term->term_id;
	}

	private static function term_not_found(): \WP_Error {
		return new \WP_Error( 'taxocsie_mcp_term_not_found', __( 'No term in this taxonomy matches.', 'taxonomy-csv-import-export' ), array( 'status' => 404 ) );
	}

	private static function list_terms( string $taxonomy, array $input ): array {
		$per_page = isset( $input['per_page'] ) ? max( 1, min( self::MAX_PER_PAGE, (int) $input['per_page'] ) ) : self::PER_PAGE;
		$page     = isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1;
		$orderby  = isset( $input['orderby'] ) ? (string) $input['orderby'] : 'name';
		$args     = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => ! empty( $input['hide_empty'] ),
			'orderby'    => 'id' === $orderby ? 'term_id' : $orderby,
			'order'      => isset( $input['order'] ) ? strtoupper( (string) $input['order'] ) : ( 'count' === $orderby ? 'DESC' : 'ASC' ),
		);
		if ( isset( $input['search'] ) && '' !== trim( (string) $input['search'] ) ) {
			$args['search'] = (string) $input['search'];
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}
		$total = (int) wp_count_terms( $args );
		$terms = get_terms(
			$args + array(
				'number' => $per_page,
				'offset' => ( $page - 1 ) * $per_page,
			)
		);
		$items = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof \WP_Term ) {
				$items[] = self::term_data( $term, false );
			}
		}
		return array(
			'items' => $items,
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	private static function term_data( \WP_Term $term, bool $with_meta ): array {
		$link = get_term_link( $term );
		$data = array(
			'id'          => (int) $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'parent'      => (int) $term->parent,
			'description' => $term->description,
			'count'       => (int) $term->count,
			'link'        => is_wp_error( $link ) ? '' : $link,
		);
		if ( $with_meta ) {
			$meta = array();
			foreach ( array_merge( get_registered_meta_keys( 'term' ), get_registered_meta_keys( 'term', $term->taxonomy ) ) as $key => $args ) {
				if ( ! empty( $args['show_in_rest'] ) ) {
					$meta[ $key ] = get_term_meta( $term->term_id, $key, ! empty( $args['single'] ) );
				}
			}
			$data['meta'] = (object) $meta;
		}
		return $data;
	}

	private static function term_ref( \WP_Term $term ): array {
		return array(
			'id'   => (int) $term->term_id,
			'name' => $term->name,
			'slug' => $term->slug,
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	private static function create_term( \WP_Taxonomy $taxonomy, array $input ) {
		$name = isset( $input['name'] ) ? trim( (string) $input['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'taxocsie_mcp_empty_name', __( 'A term needs a name.', 'taxonomy-csv-import-export' ) );
		}
		$args = array();
		if ( isset( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( (string) $input['slug'] );
		}
		if ( isset( $input['description'] ) ) {
			$args['description'] = (string) $input['description'];
		}
		if ( $taxonomy->hierarchical && ! empty( $input['parent'] ) ) {
			if ( ! self::find_term( (int) $input['parent'], $taxonomy->name ) ) {
				return new \WP_Error( 'taxocsie_mcp_bad_parent', __( 'The parent term does not exist in this taxonomy.', 'taxonomy-csv-import-export' ) );
			}
			$args['parent'] = (int) $input['parent'];
		}
		$result = wp_insert_term( wp_slash( $name ), $taxonomy->name, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$term = get_term( (int) $result['term_id'], $taxonomy->name );
		return $term instanceof \WP_Term ? self::term_data( $term, true ) : self::term_not_found();
	}

	/** @return array<string, mixed>|\WP_Error */
	private static function update_term( \WP_Taxonomy $taxonomy, array $input ) {
		$term = self::find_term( isset( $input['id'] ) ? (int) $input['id'] : 0, $taxonomy->name );
		if ( ! $term ) {
			return self::term_not_found();
		}
		$args = array();
		if ( isset( $input['name'] ) ) {
			$name = trim( (string) $input['name'] );
			if ( '' === $name ) {
				return new \WP_Error( 'taxocsie_mcp_empty_name', __( 'A term needs a name.', 'taxonomy-csv-import-export' ) );
			}
			$args['name'] = $name;
		}
		if ( isset( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( (string) $input['slug'] );
		}
		if ( isset( $input['description'] ) ) {
			$args['description'] = (string) $input['description'];
		}
		if ( $taxonomy->hierarchical && array_key_exists( 'parent', $input ) ) {
			$parent = (int) $input['parent'];
			if ( $parent > 0 && ( $parent === (int) $term->term_id || ! self::find_term( $parent, $taxonomy->name ) || term_is_ancestor_of( $term, $parent, $taxonomy->name ) ) ) {
				return new \WP_Error( 'taxocsie_mcp_bad_parent', __( 'The parent must be another term of this taxonomy that is not one of its own children.', 'taxonomy-csv-import-export' ) );
			}
			$args['parent'] = $parent;
		}
		if ( ! $args ) {
			return self::term_data( $term, true );
		}
		$result = wp_update_term( $term->term_id, $taxonomy->name, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$updated = get_term( $term->term_id, $taxonomy->name );
		if ( ! $updated instanceof \WP_Term ) {
			return self::term_not_found();
		}
		self::log_term_edit( $term, $updated );
		return self::term_data( $updated, true );
	}

	/** Record name, slug and parent changes in the plugin's History, like an edit in All Terms. */
	private static function log_term_edit( \WP_Term $before, \WP_Term $after ): void {
		$changes = array();
		if ( $before->name !== $after->name ) {
			$changes['name'] = array( TermAuditLog::shorten( $before->name ), TermAuditLog::shorten( $after->name ) );
		}
		if ( $before->slug !== $after->slug ) {
			$changes['slug'] = array( $before->slug, $after->slug );
		}
		if ( (int) $before->parent !== (int) $after->parent ) {
			$changes['parent'] = array( (string) $before->parent, (string) $after->parent );
		}
		if ( $before->description !== $after->description ) {
			$changes['description'] = array( TermAuditLog::shorten( $before->description ), TermAuditLog::shorten( $after->description ) );
		}
		if ( ! $changes ) {
			return;
		}
		TermAuditLog::record(
			array(
				'action'   => 'edit',
				'taxonomy' => $after->taxonomy,
				'term_id'  => (int) $after->term_id,
				'name'     => $after->name,
				'changes'  => $changes,
				'source'   => 'mcp',
			)
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	private static function assign_terms( string $taxonomy, array $input ) {
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$post    = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			return new \WP_Error( 'taxocsie_mcp_not_found', __( 'No item with that ID uses this taxonomy.', 'taxonomy-csv-import-export' ), array( 'status' => 404 ) );
		}
		$ids = self::resolve_terms( isset( $input['terms'] ) ? (array) $input['terms'] : array(), $taxonomy );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$mode   = isset( $input['mode'] ) ? (string) $input['mode'] : 'add';
		$result = 'remove' === $mode ? wp_remove_object_terms( $post_id, $ids, $taxonomy ) : wp_set_object_terms( $post_id, $ids, $taxonomy, 'add' === $mode );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$assigned = get_the_terms( $post_id, $taxonomy );
		return array(
			'post_id' => $post_id,
			'terms'   => is_array( $assigned ) ? array_map( array( __CLASS__, 'term_ref' ), $assigned ) : array(),
		);
	}

	/* -------------------------------------------------------
		Output schemas
	------------------------------------------------------- */

	private static function list_output_schema( array $item ): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'items' => array(
					'type'  => 'array',
					'items' => $item,
				),
				'total' => array( 'type' => 'integer' ),
				'pages' => array( 'type' => 'integer' ),
				'page'  => array( 'type' => 'integer' ),
			),
		);
	}

	private static function post_summary_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'       => array( 'type' => 'integer' ),
				'title'    => array( 'type' => 'string' ),
				'status'   => array( 'type' => 'string' ),
				'slug'     => array( 'type' => 'string' ),
				'date'     => array( 'type' => 'string' ),
				'modified' => array( 'type' => 'string' ),
				'link'     => array( 'type' => 'string' ),
			),
		);
	}

	private static function post_full_schema(): array {
		$schema                                 = self::post_summary_schema();
		$schema['properties']['content']        = array( 'type' => 'string' );
		$schema['properties']['excerpt']        = array( 'type' => 'string' );
		$schema['properties']['author']         = array( 'type' => 'integer' );
		$schema['properties']['parent']         = array( 'type' => 'integer' );
		$schema['properties']['menu_order']     = array( 'type' => 'integer' );
		$schema['properties']['featured_image'] = array( 'type' => 'integer' );
		$schema['properties']['terms']          = array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type'  => 'array',
				'items' => self::term_ref_schema(),
			),
		);
		$schema['properties']['meta']           = array( 'type' => 'object' );
		$schema['properties']['warnings']       = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		return $schema;
	}

	private static function term_ref_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'   => array( 'type' => 'integer' ),
				'name' => array( 'type' => 'string' ),
				'slug' => array( 'type' => 'string' ),
			),
		);
	}

	private static function term_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'          => array( 'type' => 'integer' ),
				'name'        => array( 'type' => 'string' ),
				'slug'        => array( 'type' => 'string' ),
				'parent'      => array( 'type' => 'integer' ),
				'description' => array( 'type' => 'string' ),
				'count'       => array( 'type' => 'integer' ),
				'link'        => array( 'type' => 'string' ),
				'meta'        => array( 'type' => 'object' ),
			),
		);
	}
}
