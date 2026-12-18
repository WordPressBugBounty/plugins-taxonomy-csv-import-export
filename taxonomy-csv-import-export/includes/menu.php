<?php
namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use TaxoCSIE\Helper;
use TaxoCSIE\Premium\DataFormats;

class Menu {

	public static function init() {
		$self = new self();
		add_action( 'admin_menu', array( $self, 'add_taxocsie_menu_page' ) );
		add_action( 'admin_menu', array( $self, 'add_taxocsie_addons_menu_page' ), 20 );
		add_action( 'admin_menu', array( $self, 'order_submenu' ), 999 );
		add_action( 'in_admin_header', array( $self, 'render_admin_navigation' ) );
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue_navigation_assets' ), 1000 );
		add_filter( 'admin_body_class', array( $self, 'add_admin_body_class' ) );
		add_filter( 'admin_footer_text', '__return_empty_string', 11 );
		add_action( 'admin_post_taxocsie_update_term', array( $self, 'handle_update_term' ) );
		add_action( 'admin_post_taxocsie_delete_term', array( $self, 'handle_delete_term' ) );
		add_action( 'admin_post_taxocsie_bulk_delete_terms', array( $self, 'handle_bulk_delete_terms' ) );
		add_action( 'admin_post_taxocsie_toggle_addon', array( $self, 'handle_toggle_addon' ) );
		add_action( 'wp_ajax_taxocsie_toggle_addon', array( $self, 'handle_toggle_addon_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue_addon_toggle_script' ) );
	}

	/**
	 * Add page-specific classes so workspace screens can manage their own scrolling.
	 */
	public function add_admin_body_class( string $classes ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		// Shared page gutters in admin-navigation.css apply to every plugin screen.
		if ( isset( $this->navigation_pages()[ $current_page ] ) ) {
			$classes .= ' taxocsie-admin-page';
		}
		if ( TAXOCSIE_PLUGIN_SLUG . '-license-account' === $current_page ) {
			$classes .= ' taxocsie-account-admin-page';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation mode only.
		if ( isset( $_GET['taxocsie_embed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['taxocsie_embed'] ) ) ) {
			$classes .= ' taxocsie-embedded-admin';
		}

		return $classes;
	}

	public function add_taxocsie_menu_page() {
		$icon_url   = $this->tcie_encode_svg_to_base64( TAXOCSIE_ASSETS_DIR_PATH . '/images/menu-button.svg' );
		$page_title = __( 'WP Taxonomy Manager', 'taxonomy-csv-import-export' );
		add_menu_page( $page_title, __( 'WP Taxonomy', 'taxonomy-csv-import-export' ), 'manage_options', TAXOCSIE_PLUGIN_SLUG, array( $this, 'get_taxocsie_dashboard_function' ), $icon_url, 41 );
		foreach ( Helper::taxoscie_main_menu_title() as $item_key => $item ) {
			add_submenu_page( $item['parent_slug'], $item['title'], $item['title'], $item['capability'], $item_key, array( $this, $item['callback'] ) );
		}
		// Create Term is listed in the sidebar like the header does: sidebar-auto-tagging.js
		// groups it under All Terms. WordPress highlights it on its own page.
	}

	/** Place Add-ons after the other feature pages in the plugin submenu. */
	public function add_taxocsie_addons_menu_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'Add-ons', 'taxonomy-csv-import-export' ),
			__( 'Add-ons', 'taxonomy-csv-import-export' ),
			'manage_options',
			TAXOCSIE_PLUGIN_SLUG . '-addons',
			array( $this, 'get_taxocsie_addons_function' )
		);
	}

	/** Load the no-reload controls only on the Add-ons page. */
	public function enqueue_addon_toggle_script( $hook ): void {
		if ( ! is_string( $hook ) || false === strpos( $hook, TAXOCSIE_PLUGIN_SLUG . '-addons' ) ) {
			return;
		}
		$file = TAXOCSIE_ASSETS_DIR_PATH . '/js/addon-toggle.js';
		wp_enqueue_script( 'taxocsie-addon-toggle', TAXOCSIE_ASSETS_URI . '/js/addon-toggle.js', array(), (string) filemtime( $file ), true );
		wp_localize_script(
			'taxocsie-addon-toggle',
			'taxocsieAddonToggle',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'on'            => __( 'On', 'taxonomy-csv-import-export' ),
				'off'           => __( 'Off', 'taxonomy-csv-import-export' ),
				'onAction'      => /* translators: %s: add-on name. */ __( 'Turn on %s', 'taxonomy-csv-import-export' ),
				'offAction'     => /* translators: %s: add-on name. */ __( 'Turn off %s', 'taxonomy-csv-import-export' ),
				'saved'         => __( 'Setting saved.', 'taxonomy-csv-import-export' ),
				'error'         => __( 'Could not save this setting. Please try again.', 'taxonomy-csv-import-export' ),
				'serverError'   => __( 'The site had an error and could not save this setting. Another plugin may be causing it. Reload the page and try again.', 'taxonomy-csv-import-export' ),
				'networkError'  => __( 'Could not reach the site. Check your connection and try again.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of add-ons matching the search. */
				'searchResult'  => __( '%d add-on found.', 'taxonomy-csv-import-export' ),
				/* translators: %d: number of add-ons matching the search. */
				'searchResults' => __( '%d add-ons found.', 'taxonomy-csv-import-export' ),
				'searchNone'    => __( 'No add-ons match your search.', 'taxonomy-csv-import-export' ),
			)
		);
	}

	/** Validate and save either the standard form or AJAX request. */
	private function save_addon_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to change add-ons.', 'taxonomy-csv-import-export' ), array( 'status' => 403 ) );
		}
		$key = isset( $_POST['addon'] ) && is_scalar( $_POST['addon'] ) ? sanitize_key( wp_unslash( $_POST['addon'] ) ) : '';
		if ( ! AddonSettings::is_supported( $key ) ) {
			return new \WP_Error( 'invalid_addon', __( 'Unknown add-on.', 'taxonomy-csv-import-export' ), array( 'status' => 400 ) );
		}
		$nonce = isset( $_POST['_wpnonce'] ) && is_scalar( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'taxocsie_toggle_addon_' . $key ) ) {
			return new \WP_Error( 'invalid_nonce', __( 'This form has expired. Refresh the page and try again.', 'taxonomy-csv-import-export' ), array( 'status' => 403 ) );
		}
		$feature = AddonSettings::features()[ $key ];
		if ( ! AddonSettings::is_free( $key ) && ( ! class_exists( \TaxoCSIE\Premium\PremiumAccess::class ) || ! ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_feature( $feature ) ) ) {
			return new \WP_Error( 'license_required', __( 'An active Pro license is required.', 'taxonomy-csv-import-export' ), array( 'status' => 403 ) );
		}
		$value = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) ? (string) wp_unslash( $_POST['enabled'] ) : '';
		if ( ! in_array( $value, array( '0', '1' ), true ) ) {
			return new \WP_Error( 'invalid_state', __( 'Invalid add-on setting.', 'taxonomy-csv-import-export' ), array( 'status' => 400 ) );
		}
		$enabled = '1' === $value;
		if ( $enabled && 'woocommerce' === $key && ! class_exists( 'WooCommerce' ) ) {
			return new \WP_Error( 'woocommerce_required', __( 'Activate WooCommerce before turning on this add-on.', 'taxonomy-csv-import-export' ), array( 'status' => 409 ) );
		}
		if ( $enabled && 'acf' === $key && ! AddonSettings::is_acf_available() ) {
			return new \WP_Error( 'acf_required', __( 'Activate Advanced Custom Fields before turning on this add-on.', 'taxonomy-csv-import-export' ), array( 'status' => 409 ) );
		}
		if ( $enabled && 'mcp_abilities' === $key && ! McpAbilities::is_ready() ) {
			return new \WP_Error( 'mcp_adapter_required', __( 'Install and activate the WordPress MCP Adapter plugin before turning on this add-on.', 'taxonomy-csv-import-export' ), array( 'status' => 409 ) );
		}
		if ( $enabled && 'remote_sync' === $key && ! class_exists( \TaxoCSIE\Premium\RemoteSync::class ) ) {
			return new \WP_Error( 'premium_code_missing', __( 'The Pro module is unavailable. Reinstall the Premium package.', 'taxonomy-csv-import-export' ), array( 'status' => 409 ) );
		}
		AddonSettings::set_enabled( $key, $enabled );
		if ( 'remote_sync' === $key ) {
			if ( $enabled ) {
				( new \TaxoCSIE\Premium\RemoteSync() )->ensure_schedule();
			} elseif ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( 'taxocsie_remote_csv_sync', array(), 'taxocsie-remote-sync' );
			}
		}
		return array(
			'key'     => $key,
			'enabled' => $enabled,
		);
	}

	/** Keep the normal form as a fallback when JavaScript is unavailable. */
	public function handle_toggle_addon(): void {
		$result = $this->save_addon_toggle();
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => (int) $result->get_error_data()['status'] ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-addons&updated=1' ) );
		exit;
	}

	public function handle_toggle_addon_ajax(): void {
		$result = $this->save_addon_toggle();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), (int) $result->get_error_data()['status'] );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Menu order by feature priority: daily term work first, then data tools,
	 * maintenance and reports, with Add-ons, Settings and Account last.
	 * Pages not listed here keep their order and sit between the two ends.
	 */
	public static function menu_priority(): array {
		$base = TAXOCSIE_PLUGIN_SLUG;
		return array(
			$base,
			$base . '-all-terms',
			$base . '-create',
			$base . '-demo',
			$base . '-auto-tagging',
			$base . '-auto-tagging-ai',
			$base . '-term-fields',
			$base . '-manager',
			$base . '-advanced-import',
			$base . '-remote-sync',
			$base . '-taxonomy',
			'taxocsie-term-meta-transfer',
			'taxocsie-term-maintenance',
			$base . '-redirects',
			$base . '-unused',
			$base . '-duplicates',
			$base . '-post-order',
			$base . '-bulk-assign',
			$base . '-auto-links',
			$base . '-term-cloud',
			$base . '-related-posts',
		);
	}

	/** Sort the plugin submenu (the sidebar) by menu_priority(). */
	public function order_submenu(): void {
		global $submenu;
		if ( empty( $submenu[ TAXOCSIE_PLUGIN_SLUG ] ) ) {
			return;
		}
		$base  = TAXOCSIE_PLUGIN_SLUG;
		$rank  = array_flip( self::menu_priority() );
		$tail  = array_flip( array( $base . '-addons', $base . '-settings', $base . '-license-account' ) );
		$items = array_values( $submenu[ TAXOCSIE_PLUGIN_SLUG ] );
		$keyed = array();
		foreach ( $items as $position => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( isset( $rank[ $slug ] ) ) {
				$weight = $rank[ $slug ];
			} elseif ( isset( $tail[ $slug ] ) ) {
				$weight = 200 + $tail[ $slug ];
			} elseif ( preg_match( '~^https?://~i', $slug ) ) {
				$weight = 300;
			} else {
				$weight = 100;
			}
			$keyed[] = array( $weight, $position, $item );
		}
		usort(
			$keyed,
			static function ( $a, $b ) {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);
		$submenu[ TAXOCSIE_PLUGIN_SLUG ] = array_column( $keyed, 2 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/** Registered plugin pages, including menus supplied by enabled add-ons. */
	public static function navigation_pages(): array {
		global $submenu;
		$pages = array();
		foreach ( $submenu[ TAXOCSIE_PLUGIN_SLUG ] ?? array() as $item ) {
			if ( ! isset( $item[0], $item[1], $item[2] ) || ! current_user_can( $item[1] ) || preg_match( '~^https?://~i', $item[2] ) ) {
				continue;
			}
			$pages[ $item[2] ] = wp_strip_all_tags( $item[0] );
		}
		return $pages;
	}

	/** Load navigation assets on every registered plugin screen. */
	public function enqueue_navigation_assets(): void {
		$sidebar_style  = TAXOCSIE_ASSETS_DIR_PATH . '/css/sidebar-auto-tagging.css';
		$sidebar_script = TAXOCSIE_ASSETS_DIR_PATH . '/js/sidebar-auto-tagging.js';
		wp_enqueue_style( 'taxocsie-sidebar-auto-tagging', TAXOCSIE_ASSETS_URI . '/css/sidebar-auto-tagging.css', array(), (string) filemtime( $sidebar_style ) );
		wp_enqueue_script( 'taxocsie-sidebar-auto-tagging', TAXOCSIE_ASSETS_URI . '/js/sidebar-auto-tagging.js', array(), (string) filemtime( $sidebar_script ), true );
		wp_localize_script(
			'taxocsie-sidebar-auto-tagging',
			'taxocsieSidebarAutoTagging',
			array(
				'title'         => __( 'Auto Tagging', 'taxonomy-csv-import-export' ),
				'manual'        => __( 'Manually', 'taxonomy-csv-import-export' ),
				'ai'            => __( 'AI Suggestions', 'taxonomy-csv-import-export' ),
				'termTools'     => __( 'Term Tools', 'taxonomy-csv-import-export' ),
				'allTerms'      => __( 'All Terms', 'taxonomy-csv-import-export' ),
				'autoLinks'     => __( 'Auto Links', 'taxonomy-csv-import-export' ),
				'linkWords'     => __( 'Link Words', 'taxonomy-csv-import-export' ),
				'termCloud'     => __( 'Term Cloud', 'taxonomy-csv-import-export' ),
				'relatedPosts'  => __( 'Related Posts', 'taxonomy-csv-import-export' ),
				'mcp'           => __( 'MCP', 'taxonomy-csv-import-export' ),
				'mcpAbilities'  => __( 'Abilities', 'taxonomy-csv-import-export' ),
				'mcpCommand'    => __( 'AI Command', 'taxonomy-csv-import-export' ),
				'toggleSubmenu' => __( 'Toggle submenu', 'taxonomy-csv-import-export' ),
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! isset( $this->navigation_pages()[ $page ] ) ) {
			return;
		}
		$file = TAXOCSIE_ASSETS_DIR_PATH . '/css/admin-navigation.css';
		wp_enqueue_style( 'taxocsie-admin-navigation', TAXOCSIE_ASSETS_URI . '/css/admin-navigation.css', array( 'dashicons' ), (string) filemtime( $file ) );
		$script = TAXOCSIE_ASSETS_DIR_PATH . '/js/admin-navigation.js';
		wp_enqueue_script( 'taxocsie-admin-navigation', TAXOCSIE_ASSETS_URI . '/js/admin-navigation.js', array(), (string) filemtime( $script ), true );
		// Last on purpose: the shared page look sits on top of the page styles.
		$ui_style = TAXOCSIE_ASSETS_DIR_PATH . '/css/admin-ui.css';
		wp_enqueue_style( 'taxocsie-admin-ui', TAXOCSIE_ASSETS_URI . '/css/admin-ui.css', array( 'taxocsie-admin-navigation' ), (string) filemtime( $ui_style ) );
		GlobalSearch::enqueue( $this->navigation_pages() );
	}

	/** Show the same navigation above every plugin page. */
	public function render_admin_navigation(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation mode only.
		if ( isset( $_GET['taxocsie_embed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['taxocsie_embed'] ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$pages = $this->navigation_pages();
		if ( ! isset( $pages[ $page ] ) ) {
			return;
		}

		$base               = TAXOCSIE_PLUGIN_SLUG;
		$term_tools         = array( 'taxocsie-term-meta-transfer', 'taxocsie-term-maintenance', $base . '-redirects', $base . '-unused', $base . '-duplicates' );
		$visible_term_tools = array_values(
			array_filter(
				$term_tools,
				static function ( $slug ) use ( $pages ) {
					return isset( $pages[ $slug ] );
				}
			)
		);

		$post_tools         = array( $base . '-post-order', $base . '-bulk-assign' );
		$visible_post_tools = array_values(
			array_filter(
				$post_tools,
				static function ( $slug ) use ( $pages ) {
					return isset( $pages[ $slug ] );
				}
			)
		);
		// Same priority as the sidebar (see menu_priority()): Dashboard, All Terms, Data Manager,
		// Register Taxonomy, Term Tools, Post Tools, More, then Add-ons, Settings and Account.
		$groups = array(
			array(
				'slug'     => $base,
				'children' => array(),
			),
			array(
				'slug'     => $base . '-all-terms',
				'children' => array( $base . '-create', $base . '-demo', $base . '-auto-tagging', $base . '-auto-tagging-ai', $base . '-term-fields' ),
			),
			array(
				'slug'     => $base . '-manager',
				'children' => array( $base . '-advanced-import', $base . '-remote-sync' ),
			),
			array(
				'slug'     => $base . '-auto-links',
				'children' => array( $base . '-term-cloud', $base . '-related-posts' ),
			),
			array(
				'slug'     => $base . '-taxonomy',
				'children' => array(),
			),
			array(
				'slug'     => $base . '-mcp-abilities',
				'children' => array( $base . '-mcp-command' ),
			),
			array(
				'slug'     => $base . '-addons',
				'children' => array(),
			),
			array(
				'slug'     => $base . '-settings',
				'children' => array(),
			),
			array(
				'slug'     => $base . '-license-account',
				'children' => array(),
			),
		);
		// Work out which pages the named groups cover so "More" can sit before Add-ons.
		$used = array();
		foreach ( $groups as $group ) {
			$used[ $group['slug'] ] = true;
			foreach ( $group['children'] as $child ) {
				$used[ $child ] = true;
			}
		}
		foreach ( array_merge( $term_tools, $post_tools ) as $tool_slug ) {
			$used[ $tool_slug ] = true;
		}
		$other_pages = array_diff_key( $pages, $used );
		?>
		<header class="taxocsie-admin-navigation">
			<span class="taxocsie-admin-navigation__brand" aria-hidden="true"><span class="dashicons dashicons-category"></span></span>
			<nav class="taxocsie-admin-navigation__tabs" aria-label="<?php esc_attr_e( 'WP Taxonomy Manager navigation', 'taxonomy-csv-import-export' ); ?>">
				<?php
				foreach ( $groups as $group ) :
					$slug = $group['slug'];
					if ( ! isset( $pages[ $slug ] ) ) {
						continue;
					}
					$used[ $slug ] = true;
					$children      = array_values(
						array_filter(
							$group['children'],
							static function ( $child ) use ( $pages ) {
								return isset( $pages[ $child ] );
							}
						)
					);
					$is_active     = $page === $slug || in_array( $page, $children, true );
					if ( $children ) :
						?>
						<details class="taxocsie-admin-navigation__group<?php echo $is_active ? ' is-active' : ''; ?>">
							<summary class="taxocsie-admin-navigation__tab"><?php echo esc_html( $pages[ $slug ] ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
							<div class="taxocsie-admin-navigation__dropdown">
								<?php foreach ( array_merge( array( $slug ), $children ) as $child ) : ?>
									<?php if ( $child === $base . '-auto-tagging' && isset( $pages[ $base . '-auto-tagging-ai' ] ) ) : ?>
										<div class="taxocsie-admin-navigation__subgroup"><a class="taxocsie-admin-navigation__subgroup-title" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $child ) ); ?>"><?php esc_html_e( 'Auto Tagging', 'taxonomy-csv-import-export' ); ?></a>
											<a class="taxocsie-admin-navigation__link<?php echo $page === $child ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $child ) ); ?>" <?php echo $page === $child ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Manually', 'taxonomy-csv-import-export' ); ?></a>
											<a class="taxocsie-admin-navigation__link<?php echo $page === $base . '-auto-tagging-ai' ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $base . '-auto-tagging-ai' ) ); ?>" <?php echo $page === $base . '-auto-tagging-ai' ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'AI Suggestions', 'taxonomy-csv-import-export' ); ?></a>
										</div>
									<?php elseif ( $child !== $base . '-auto-tagging-ai' ) : ?>
										<a class="taxocsie-admin-navigation__link<?php echo $page === $child ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $child ) ); ?>" <?php echo $page === $child ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $base . '-auto-links' === $child ? __( 'Link Words', 'taxonomy-csv-import-export' ) : $pages[ $child ] ); ?></a>
									<?php endif; ?>
								<?php endforeach; ?>
							</div>
						</details>
					<?php else : ?>
						<a class="taxocsie-admin-navigation__tab<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" <?php echo $is_active ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $pages[ $slug ] ); ?></a>
						<?php
					endif;
					if ( $slug === $base . '-taxonomy' && $visible_term_tools ) :
						?>
						<details class="taxocsie-admin-navigation__group<?php echo in_array( $page, $visible_term_tools, true ) ? ' is-active' : ''; ?>">
							<summary class="taxocsie-admin-navigation__tab"><?php esc_html_e( 'Term Tools', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
							<div class="taxocsie-admin-navigation__dropdown">
								<?php
								foreach ( $visible_term_tools as $tool_slug ) :
									$used[ $tool_slug ] = true;
									?>
									<a class="taxocsie-admin-navigation__link<?php echo $page === $tool_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tool_slug ) ); ?>" <?php echo $page === $tool_slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $pages[ $tool_slug ] ); ?></a>
								<?php endforeach; ?>
							</div>
						</details>
						<?php
						endif;
					if ( $slug === $base . '-taxonomy' && $visible_post_tools ) :
						?>
						<details class="taxocsie-admin-navigation__group<?php echo in_array( $page, $visible_post_tools, true ) ? ' is-active' : ''; ?>">
							<summary class="taxocsie-admin-navigation__tab"><?php esc_html_e( 'Post Tools', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
							<div class="taxocsie-admin-navigation__dropdown">
								<?php
								foreach ( $visible_post_tools as $tool_slug ) :
									$used[ $tool_slug ] = true;
									?>
									<a class="taxocsie-admin-navigation__link<?php echo $page === $tool_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tool_slug ) ); ?>" <?php echo $page === $tool_slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $pages[ $tool_slug ] ); ?></a>
								<?php endforeach; ?>
							</div>
						</details>
						<?php
						endif;
					if ( $slug === $base . '-taxonomy' && $other_pages ) :
						?>
						<details class="taxocsie-admin-navigation__group<?php echo isset( $other_pages[ $page ] ) ? ' is-active' : ''; ?>">
							<summary class="taxocsie-admin-navigation__tab"><?php esc_html_e( 'More', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
							<div class="taxocsie-admin-navigation__dropdown">
								<?php foreach ( $other_pages as $other_slug => $label ) : ?>
									<a class="taxocsie-admin-navigation__link<?php echo $page === $other_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $other_slug ) ); ?>" <?php echo $page === $other_slug ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
								<?php endforeach; ?>
							</div>
						</details>
						<?php
					endif;
				endforeach;
				?>
			</nav>
			<div class="taxocsie-admin-navigation__tools">
				<?php GlobalSearch::render_trigger(); ?>
				<a class="taxocsie-admin-navigation__help" href="<?php echo esc_url( 'https://wp-taxonomy-manager.com/docs/' ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Help documentation (opens in a new tab)', 'taxonomy-csv-import-export' ); ?>">
				<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Help', 'taxonomy-csv-import-export' ); ?></span>
			</a>
			</div>
		</header>
		<?php
		PromoBanner::render( true );
	}

	/* -------------------------------------------------------
		Taxonomy — Import / Export (MODIFIED with Dry Run)
	------------------------------------------------------- */
	public function get_taxocsie_export_function() {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

		$default_mode        = 'export';
		$default_user_action = 'export';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested_view = isset( $_GET['manager_view'] ) ? sanitize_key( wp_unslash( $_GET['manager_view'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested_user_action = isset( $_GET['manager_action'] ) ? sanitize_key( wp_unslash( $_GET['manager_action'] ) ) : '';
		if ( in_array( $requested_user_action, ManagerUsers::can_manage() ? array( 'export', 'import', 'edit' ) : array( 'export', 'import' ), true ) ) {
			$default_user_action = $requested_user_action;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['user-imported'] ) ) {
			$default_mode        = 'users';
			$default_user_action = 'import';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_GET['imported'] ) ) {
			$default_mode = 'import';
		} elseif ( in_array( $requested_view, array( 'export', 'import', 'edit', 'order', 'users' ), true ) ) {
			$default_mode = $requested_view;
		}

		$term_images_available     = class_exists( 'TaxoCSIE\\Premium\\TermImageManager' )
			&& \TaxoCSIE\Premium\TermImageManager::is_available();
		$premium_formats_available = class_exists( DataFormats::class ) && DataFormats::is_available();
		$term_ordering_available   = class_exists( 'TaxoCSIE\\Premium\\TermOrdering' ) && \TaxoCSIE\Premium\TermOrdering::is_available();
		$term_merge_available      = class_exists( 'TaxoCSIE\\Premium\\DuplicateTerms' )
			&& class_exists( 'TaxoCSIE\\Premium\\PremiumAccess' )
			&& ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_feature( 'duplicate_term_merge' );
		$upgrade_url               = Freemius::get_upgrade_url();
		$is_users                  = 'users' === $default_mode;
		$term_tabs                 = array(
			'export' => array( 'taxocsie-export-panel', __( 'Export', 'taxonomy-csv-import-export' ) ),
			'import' => array( 'taxocsie-import-panel', __( 'Import', 'taxonomy-csv-import-export' ) ),
			'edit'   => array( 'taxocsie-mass-edit-panel', __( 'Edit', 'taxonomy-csv-import-export' ) ),
			'order'  => array( 'taxocsie-order-panel', __( 'Order · PRO', 'taxonomy-csv-import-export' ) ),
		);
		$user_tabs                 = array(
			'export' => array( 'taxocsie-user-export-panel', __( 'Export', 'taxonomy-csv-import-export' ) ),
			'import' => array( 'taxocsie-user-import-panel', __( 'Import', 'taxonomy-csv-import-export' ) ),
		);
		if ( ManagerUsers::can_manage() ) {
			$user_tabs['edit'] = array( 'taxocsie-user-edit-panel', __( 'Edit', 'taxonomy-csv-import-export' ) );
		}
		?>
		<div class="taxocsie-wrap taxocsie-manager-wrap">

			<header class="taxocsie-manager-header">
				<div class="taxocsie-manager-header__top">
					<h1><?php esc_html_e( 'Data Manager', 'taxonomy-csv-import-export' ); ?></h1>
					<div class="taxocsie-manager-switch" role="group" aria-label="<?php esc_attr_e( 'Data type', 'taxonomy-csv-import-export' ); ?>">
						<button type="button" class="taxocsie-manager-section<?php echo $is_users ? '' : ' is-active'; ?>" data-manager-section="terms" aria-pressed="<?php echo $is_users ? 'false' : 'true'; ?>"><?php esc_html_e( 'Terms', 'taxonomy-csv-import-export' ); ?></button>
						<button type="button" class="taxocsie-manager-section<?php echo $is_users ? ' is-active' : ''; ?>" data-manager-section="users" aria-pressed="<?php echo $is_users ? 'true' : 'false'; ?>"><?php esc_html_e( 'Users', 'taxonomy-csv-import-export' ); ?></button>
					</div>
				</div>
				<div class="taxocsie-manager-actions" data-manager-actions="terms" role="tablist" aria-label="<?php esc_attr_e( 'Taxonomy term actions', 'taxonomy-csv-import-export' ); ?>"<?php echo $is_users ? ' hidden' : ''; ?>>
					<?php
					foreach ( $term_tabs as $tab => $tab_data ) {
						$this->render_manager_tab( 'terms', $tab, $tab_data[0], $tab_data[1], $tab === $default_mode, $is_users ? 'export' === $tab : $tab === $default_mode );
					}
					?>
				</div>
				<div class="taxocsie-manager-actions" data-manager-actions="users" role="tablist" aria-label="<?php esc_attr_e( 'User actions', 'taxonomy-csv-import-export' ); ?>"<?php echo $is_users ? '' : ' hidden'; ?>>
					<?php
					foreach ( $user_tabs as $tab => $tab_data ) {
						$this->render_manager_tab( 'users', $tab, $tab_data[0], $tab_data[1], $is_users && $tab === $default_user_action, $tab === $default_user_action );
					}
					?>
				</div>
			</header>

			<!-- Export Panel -->
			<div id="taxocsie-export-panel" role="tabpanel" aria-labelledby="taxocsie-tab-export" class="taxocsie-manager-panel"<?php echo 'export' !== $default_mode ? ' hidden' : ''; ?>>
				<form id="taxocsie-export-form" method="post">
					<?php wp_nonce_field( 'taxonomy_csv_export', 'taxonomy_csv_export_nonce' ); ?>
					<input type="hidden" name="taxonomy_export_csv" value="1">

					<div class="taxocsie-manager-columns">
						<div class="taxocsie-manager-card taxocsie-export-options">
							<fieldset class="taxocsie-export-sources">
								<legend class="taxocsie-manager-card__title"><?php esc_html_e( 'What do you want to export?', 'taxonomy-csv-import-export' ); ?></legend>
								<div class="taxocsie-export-sources__list">
									<?php
									$is_first = true;
									foreach ( $taxonomies as $taxonomy ) :
										$term_total = wp_count_terms(
											array(
												'taxonomy' => $taxonomy->name,
												'hide_empty' => false,
											)
										);
										$term_total = is_wp_error( $term_total ) ? 0 : absint( $term_total );
										?>
										<label class="taxocsie-export-source">
											<input type="radio" name="taxocsie_type" value="<?php echo esc_attr( $taxonomy->name ); ?>" data-label="<?php echo esc_attr( $taxonomy->label ); ?>" required <?php checked( $is_first ); ?>>
											<span class="taxocsie-export-source__name"><?php echo esc_html( $taxonomy->label ); ?><small><?php echo esc_html( $taxonomy->name ); ?></small></span>
											<span class="taxocsie-export-source__count"><?php echo esc_html( number_format_i18n( $term_total ) ); ?></span>
										</label>
										<?php
										$is_first = false;
									endforeach;
									?>
								</div>
							</fieldset>

							<div id="taxocsie-export-images-option">
								<label class="taxocsie-manager-check" for="taxocsie-include-images">
									<input type="checkbox" id="taxocsie-include-images" data-available="<?php echo $term_images_available ? '1' : '0'; ?>" name="taxocsie_include_images" value="1" <?php checked( $term_images_available ); ?> <?php disabled( ! $term_images_available ); ?>>
									<span><?php esc_html_e( 'Include term images', 'taxonomy-csv-import-export' ); ?></span>
									<?php if ( ! $term_images_available ) : ?>
										<span class="taxocsie-manager-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span>
									<?php endif; ?>
								</label>
							</div>

							<div class="taxocsie-manager-field">
								<label for="taxocsie-export-format"><?php esc_html_e( 'File format', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie-export-format" name="taxocsie_format">
									<?php $this->render_format_options( $premium_formats_available, __( 'CSV (.csv)', 'taxonomy-csv-import-export' ) ); ?>
								</select>
							</div>

							<?php if ( ! $premium_formats_available || ! $term_images_available ) : ?>
								<p class="taxocsie-manager-hint"><?php esc_html_e( 'Excel, JSON and term images are available with Pro.', 'taxonomy-csv-import-export' ); ?> <a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a></p>
							<?php endif; ?>

							<details class="taxocsie-export-filters">
								<summary><?php esc_html_e( 'Filters (optional)', 'taxonomy-csv-import-export' ); ?></summary>
								<div class="taxocsie-export-filters__fields">
									<div class="taxocsie-manager-field">
										<label for="taxocsie-filter-name"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></label>
										<div class="taxocsie-export-filters__pair">
											<select name="taxocsie_filter_name_match" aria-label="<?php esc_attr_e( 'Name matching method', 'taxonomy-csv-import-export' ); ?>">
												<option value="contains"><?php esc_html_e( 'Contains', 'taxonomy-csv-import-export' ); ?></option>
												<option value="prefix"><?php esc_html_e( 'Starts with', 'taxonomy-csv-import-export' ); ?></option>
											</select>
											<input type="search" id="taxocsie-filter-name" name="taxocsie_filter_name" placeholder="<?php esc_attr_e( 'Term name', 'taxonomy-csv-import-export' ); ?>">
										</div>
									</div>
									<div class="taxocsie-manager-field">
										<label for="taxocsie-filter-parent"><?php esc_html_e( 'Parent', 'taxonomy-csv-import-export' ); ?></label>
										<select id="taxocsie-filter-parent" name="taxocsie_filter_parent">
											<option value="any"><?php esc_html_e( 'Any parent', 'taxonomy-csv-import-export' ); ?></option>
											<option value="root"><?php esc_html_e( 'Top-level terms only', 'taxonomy-csv-import-export' ); ?></option>
										</select>
									</div>
									<div class="taxocsie-manager-field">
										<span class="taxocsie-manager-field__label" id="taxocsie-filter-count-label"><?php esc_html_e( 'Term count', 'taxonomy-csv-import-export' ); ?></span>
										<div class="taxocsie-export-filters__pair" role="group" aria-labelledby="taxocsie-filter-count-label">
											<input type="number" min="0" name="taxocsie_filter_count_min" aria-label="<?php esc_attr_e( 'Minimum term count', 'taxonomy-csv-import-export' ); ?>" placeholder="<?php esc_attr_e( 'Minimum', 'taxonomy-csv-import-export' ); ?>">
											<input type="number" min="0" name="taxocsie_filter_count_max" aria-label="<?php esc_attr_e( 'Maximum term count', 'taxonomy-csv-import-export' ); ?>" placeholder="<?php esc_attr_e( 'Maximum', 'taxonomy-csv-import-export' ); ?>">
										</div>
									</div>
									<label class="taxocsie-manager-check">
										<input type="checkbox" name="taxocsie_filter_hide_empty" value="1">
										<span><?php esc_html_e( 'Hide empty terms', 'taxonomy-csv-import-export' ); ?></span>
									</label>
								</div>
							</details>
						</div>

						<section class="taxocsie-manager-card taxocsie-export-preview" aria-labelledby="taxocsie-export-preview-title">
							<div class="taxocsie-manager-card__head">
								<h2 class="taxocsie-manager-card__title" id="taxocsie-export-preview-title"><?php esc_html_e( 'Live preview', 'taxonomy-csv-import-export' ); ?></h2>
								<span id="taxocsie-export-preview-note" class="taxocsie-manager-muted" role="status"></span>
							</div>
							<div id="export-preview-container" class="taxocsie-manager-scroll">
								<table class="dm-table">
									<thead><tr>
										<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Parent', 'taxonomy-csv-import-export' ); ?></th>
										<th scope="col"><?php esc_html_e( 'Count', 'taxonomy-csv-import-export' ); ?></th>
									</tr></thead>
									<tbody id="taxocsie-export-preview-rows"></tbody>
								</table>
							</div>
							<p id="taxocsie-export-preview-empty" class="taxocsie-manager-empty" hidden></p>
						</section>
					</div>

					<div class="taxocsie-manager-bar">
						<span id="taxocsie-export-summary" class="taxocsie-manager-bar__note"></span>
						<button type="submit" class="dm-button dm-button--primary dm-button--large taxocsie-panel__btn-submit"><?php esc_html_e( 'Download', 'taxonomy-csv-import-export' ); ?></button>
					</div>
				</form>
			</div>

			<!-- Import Panel -->
			<div id="taxocsie-import-panel" role="tabpanel" aria-labelledby="taxocsie-tab-import" class="taxocsie-manager-panel"<?php echo 'import' !== $default_mode ? ' hidden' : ''; ?>>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['imported'] ) ) {
					$this->render_import_results();
				}
				?>
				<div class="taxocsie-import-steps" aria-label="<?php esc_attr_e( 'Import progress', 'taxonomy-csv-import-export' ); ?>">
					<button type="button" class="taxocsie-import-step is-active" data-import-step="1" aria-current="step"><?php esc_html_e( '1. Upload', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="taxocsie-import-step" data-import-step="2"><?php esc_html_e( '2. Match columns', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="taxocsie-import-step" data-import-step="3"><?php esc_html_e( '3. Check', 'taxonomy-csv-import-export' ); ?></button>
				</div>

				<form id="taxocsie-import-wizard-form" class="taxocsie-manager-card taxocsie-import-form" method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'taxonomy_csv_import', 'taxonomy_csv_import_nonce' ); ?>
					<input type="hidden" name="taxonomy_import_csv" value="1">

					<section class="taxocsie-import-stage is-active" data-import-stage="1" aria-labelledby="taxocsie-import-upload-title">
						<h2 class="screen-reader-text" id="taxocsie-import-upload-title"><?php esc_html_e( 'Upload your file', 'taxonomy-csv-import-export' ); ?></h2>
						<div class="taxocsie-import-fields">
							<div class="taxocsie-manager-field">
								<label for="taxonomy"><?php esc_html_e( 'Import into', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxonomy" name="taxocsie_type" required>
									<option value=""><?php esc_html_e( 'Select taxonomy', 'taxonomy-csv-import-export' ); ?></option>
									<?php foreach ( $taxonomies as $taxonomy ) : ?>
										<option value="<?php echo esc_attr( $taxonomy->name ); ?>"><?php echo esc_html( $taxonomy->label . ' (' . $taxonomy->name . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="taxocsie-manager-field">
								<label for="taxocsie-import-format"><?php esc_html_e( 'File format', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie-import-format" name="taxocsie_format">
									<?php $this->render_format_options( $premium_formats_available, __( 'CSV (.csv or .txt)', 'taxonomy-csv-import-export' ) ); ?>
								</select>
							</div>
						</div>

						<div id="taxocsie-upload-section" class="taxocsie-upload-section">
							<h3 id="taxocsie-upload-heading"><?php esc_html_e( 'Drop your CSV file here', 'taxonomy-csv-import-export' ); ?></h3>
							<input type="file" name="csv_file" id="csv_file" class="taxocsie-upload-section__input" accept=".csv,.txt,text/csv,text/plain" aria-describedby="file-status" required>
							<label class="dm-button dm-button--primary" for="csv_file"><?php esc_html_e( 'Choose file', 'taxonomy-csv-import-export' ); ?></label>
							<div id="file-status" class="taxocsie-file-status" aria-live="polite"></div>
							<p class="taxocsie-csv-only-note taxocsie-manager-muted">
								<?php
								echo wp_kses(
									sprintf(
										/* translators: %s: link to the sample CSV file. */
										__( 'or %s', 'taxonomy-csv-import-export' ),
										'<a href="' . esc_url( TAXOCSIE_ASSETS_URI . '/templates/taxonomy-import-template.csv' ) . '" download>' . esc_html__( 'download a sample CSV', 'taxonomy-csv-import-export' ) . '</a>'
									),
									array(
										'a' => array(
											'href'     => true,
											'download' => true,
										),
									)
								);
								?>
							</p>
						</div>

						<?php if ( ! $premium_formats_available ) : ?>
							<p class="taxocsie-manager-hint"><?php esc_html_e( 'Excel and JSON formats are available with Pro.', 'taxonomy-csv-import-export' ); ?> <a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a></p>
						<?php endif; ?>

						<details class="taxocsie-csv-only-note taxocsie-import-help">
							<summary><?php esc_html_e( 'Which columns can I use?', 'taxonomy-csv-import-export' ); ?></summary>
							<ul>
								<li><?php esc_html_e( 'A name column is required. Slug, description and parent slug are optional.', 'taxonomy-csv-import-export' ); ?></li>
								<li><?php esc_html_e( 'Parent rows can appear anywhere in the file; they are created before their children. A term path column such as "Clothing > Men > Shirts" creates missing parents.', 'taxonomy-csv-import-export' ); ?></li>
								<li><?php esc_html_e( 'Add an optional custom_link column with an internal or external HTTP(S) URL. Imported links replace the normal term archive URL.', 'taxonomy-csv-import-export' ); ?></li>
								<?php
								$custom_meta_keys = class_exists( \TaxoCSIE\Premium\Admin\TermMetaTransfer::class ) ? array_column( \TaxoCSIE\Premium\Admin\TermMetaTransfer::custom_meta_fields(), 'key' ) : array();
								if ( $custom_meta_keys ) :
									?>
									<li>
										<?php
										/* translators: %s: comma-separated term meta keys. */
										echo esc_html( sprintf( __( 'Custom meta columns from Settings are also accepted: %s.', 'taxonomy-csv-import-export' ), implode( ', ', $custom_meta_keys ) ) );
										?>
									</li>
								<?php endif; ?>
								<?php if ( $term_images_available ) : ?>
									<li><?php esc_html_e( 'Add an image_source column with a public HTTP or HTTPS image URL. Images are downloaded into the Media Library and generated during import.', 'taxonomy-csv-import-export' ); ?></li>
								<?php else : ?>
									<li><?php esc_html_e( 'Image URLs in CSV files require Pro. Terms will still import without images.', 'taxonomy-csv-import-export' ); ?> <a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade', 'taxonomy-csv-import-export' ); ?></a></li>
								<?php endif; ?>
							</ul>
						</details>

						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button dm-button--primary taxocsie-wizard-next" data-next-step="2"><?php esc_html_e( 'Continue', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>

					<section class="taxocsie-import-stage" data-import-stage="2" aria-labelledby="taxocsie-column-mapper-title" hidden>
						<div class="taxocsie-manager-card__head">
							<h2 id="taxocsie-column-mapper-title"><?php esc_html_e( 'We matched your columns. Fix only what is wrong.', 'taxonomy-csv-import-export' ); ?></h2>
							<span id="taxocsie-column-mapper-status" class="taxocsie-column-mapper__status" role="status"></span>
						</div>
						<div id="taxocsie-column-mapper" class="taxocsie-manager-scroll" hidden>
							<table class="dm-table dm-table--mapper">
								<thead class="screen-reader-text"><tr><th scope="col"><?php esc_html_e( 'CSV column', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Import as', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'taxonomy-csv-import-export' ); ?></th></tr></thead>
								<tbody id="taxocsie-column-mapping-rows"></tbody>
							</table>
						</div>
						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button taxocsie-wizard-back" data-previous-step="1"><?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></button>
							<button type="button" class="dm-button dm-button--primary taxocsie-wizard-next" data-next-step="3"><?php esc_html_e( 'Continue', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>

					<section class="taxocsie-import-stage" data-import-stage="3" aria-labelledby="taxocsie-import-check-title" hidden>
						<h2 id="taxocsie-import-check-title"><?php esc_html_e( 'Check before importing', 'taxonomy-csv-import-export' ); ?></h2>
						<dl class="taxocsie-import-review">
							<div><dt><?php esc_html_e( 'Import into', 'taxonomy-csv-import-export' ); ?></dt><dd id="taxocsie-review-taxonomy">&mdash;</dd></div>
							<div><dt><?php esc_html_e( 'File', 'taxonomy-csv-import-export' ); ?></dt><dd id="taxocsie-review-file">&mdash;</dd></div>
							<div class="taxocsie-csv-only-note"><dt><?php esc_html_e( 'Columns to import', 'taxonomy-csv-import-export' ); ?></dt><dd id="taxocsie-review-columns">&mdash;</dd></div>
						</dl>
						<?php $this->render_import_check( 'taxocsie-import-check', __( 'new terms', 'taxonomy-csv-import-export' ) ); ?>
						<p class="taxocsie-manager-hint taxocsie-csv-only-note"><?php esc_html_e( 'This creates new terms. Existing names or slugs are skipped; use Advanced Import to update them. You can undo a CSV import from Recent CSV imports.', 'taxonomy-csv-import-export' ); ?></p>
						<p class="taxocsie-manager-hint taxocsie-pro-format-note" hidden><?php esc_html_e( 'This creates new terms. On existing terms only the custom meta fields in the file are updated.', 'taxonomy-csv-import-export' ); ?></p>
						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button taxocsie-wizard-back" data-previous-step="2"><?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></button>
							<button type="submit" class="dm-button dm-button--primary taxocsie-import-wizard__submit"><?php esc_html_e( 'Start import', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>
				</form>

				<?php ImportHistory::render(); ?>
			</div>

			<!-- Inline term editor -->
			<div id="taxocsie-mass-edit-panel" role="tabpanel" aria-labelledby="taxocsie-tab-edit" class="taxocsie-manager-panel"<?php echo 'edit' !== $default_mode ? ' hidden' : ''; ?>>
				<div class="taxocsie-manager-card">
					<div class="taxocsie-mass-editor__top">
						<fieldset class="taxocsie-mass-editor__chips">
							<legend class="screen-reader-text"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></legend>
							<?php
							$taxonomy_labels = array_count_values( wp_list_pluck( $taxonomies, 'label' ) );
							$is_first        = true;
							foreach ( $taxonomies as $taxonomy ) :
								?>
								<label class="taxocsie-mass-chip">
									<input type="radio" name="taxocsie_mass_taxonomy" value="<?php echo esc_attr( $taxonomy->name ); ?>" data-hierarchical="<?php echo $taxonomy->hierarchical ? '1' : '0'; ?>" <?php checked( $is_first ); ?>>
									<span><?php echo esc_html( $taxonomy->label ); ?><?php if ( $taxonomy_labels[ $taxonomy->label ] > 1 ) : ?>
										<small><?php echo esc_html( $taxonomy->name ); ?></small>
									<?php endif; ?></span>
								</label>
								<?php
								$is_first = false;
							endforeach;
							?>
						</fieldset>
						<input type="search" id="taxocsie-mass-search" class="taxocsie-mass-search" aria-label="<?php esc_attr_e( 'Search terms', 'taxonomy-csv-import-export' ); ?>" placeholder="<?php esc_attr_e( 'Search name or slug', 'taxonomy-csv-import-export' ); ?>">
					</div>

					<div id="taxocsie-mass-bulk" class="taxocsie-mass-editor__bulk" data-delete-url="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-all-terms&taxocsie_review=delete' ) ); ?>" data-delete-limit="<?php echo esc_attr( TermDeleteReview::MAX_TERMS ); ?>"<?php echo $term_merge_available ? ' data-merge-url="' . esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-duplicates' ) ) . '"' : ''; ?> hidden>
						<strong><?php esc_html_e( 'Bulk actions', 'taxonomy-csv-import-export' ); ?></strong>
						<span id="taxocsie-mass-bulk-hint" class="taxocsie-mass-hint taxocsie-manager-muted"></span>
						<button type="button" class="dm-button" id="taxocsie-mass-parent" aria-expanded="false" aria-controls="taxocsie-mass-parent-form"><?php esc_html_e( 'Change parent', 'taxonomy-csv-import-export' ); ?></button>
						<?php if ( $term_merge_available ) : ?>
							<a class="dm-button" id="taxocsie-mass-merge" href="#"><?php esc_html_e( 'Merge', 'taxonomy-csv-import-export' ); ?></a>
						<?php endif; ?>
						<a class="dm-button" id="taxocsie-mass-delete" href="#"><?php esc_html_e( 'Delete…', 'taxonomy-csv-import-export' ); ?></a>
						<div id="taxocsie-mass-parent-form" class="taxocsie-mass-editor__bulk-form" hidden>
							<label for="taxocsie-mass-new-parent"><?php esc_html_e( 'New parent', 'taxonomy-csv-import-export' ); ?></label>
							<select id="taxocsie-mass-new-parent"></select>
							<button type="button" class="dm-button dm-button--primary" id="taxocsie-mass-parent-apply"><?php esc_html_e( 'Move terms', 'taxonomy-csv-import-export' ); ?></button>
							<button type="button" class="dm-button" id="taxocsie-mass-parent-cancel"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</div>

					<div id="taxocsie-mass-table-wrap" class="taxocsie-manager-scroll" hidden>
						<table class="dm-table dm-table--edit">
							<thead><tr>
								<th scope="col"><input type="checkbox" id="taxocsie-mass-select-all" aria-label="<?php esc_attr_e( 'Select all terms on this page', 'taxonomy-csv-import-export' ); ?>"></th>
								<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Parent', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Count', 'taxonomy-csv-import-export' ); ?></th>
							</tr></thead>
							<tbody id="taxocsie-mass-rows"></tbody>
						</table>
					</div>
					<p id="taxocsie-mass-empty" class="taxocsie-manager-empty" hidden></p>

					<div id="taxocsie-mass-table-controls" class="taxocsie-manager-pager" hidden>
						<span class="taxocsie-pager-status taxocsie-manager-muted" id="taxocsie-mass-status" role="status" aria-live="polite"></span>
						<label for="taxocsie-mass-per-page"><?php esc_html_e( 'Rows per page', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-mass-per-page"><option value="5">5</option><option value="10" selected>10</option><option value="20">20</option><option value="50">50</option></select>
						<button type="button" id="taxocsie-mass-prev" class="dm-button dm-button--icon" aria-label="<?php esc_attr_e( 'Previous page', 'taxonomy-csv-import-export' ); ?>" disabled>&larr;</button>
						<span id="taxocsie-mass-page-label"></span>
						<button type="button" id="taxocsie-mass-next" class="dm-button dm-button--icon" aria-label="<?php esc_attr_e( 'Next page', 'taxonomy-csv-import-export' ); ?>" disabled>&rarr;</button>
					</div>
				</div>

				<div id="taxocsie-mass-footer" class="taxocsie-manager-bar">
					<span id="taxocsie-mass-changes" class="taxocsie-manager-bar__note" role="status"><?php esc_html_e( 'No changes yet. Type in any cell to edit.', 'taxonomy-csv-import-export' ); ?></span>
					<button type="button" id="taxocsie-mass-discard" class="dm-button" disabled><?php esc_html_e( 'Discard', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" id="taxocsie-mass-save" class="dm-button dm-button--primary" disabled><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button>
				</div>
			</div>

			<div id="taxocsie-order-panel" role="tabpanel" aria-labelledby="taxocsie-tab-order" class="taxocsie-manager-panel"<?php echo 'order' !== $default_mode ? ' hidden' : ''; ?>>
				<div class="taxocsie-manager-card">
				<?php if ( $term_ordering_available ) : ?>
					<div class="taxocsie-manager-card__head">
						<div class="taxocsie-order-title">
							<label class="taxocsie-manager-card__title" for="taxocsie-order-taxonomy"><?php esc_html_e( 'Set the order of', 'taxonomy-csv-import-export' ); ?></label>
							<select id="taxocsie-order-taxonomy">
								<?php foreach ( Settings::visible_ordering_taxonomies( $taxonomies ) as $taxonomy ) : ?>
									<option value="<?php echo esc_attr( $taxonomy->name ); ?>"><?php echo esc_html( $taxonomy->label . ' (' . $taxonomy->name . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<span class="taxocsie-manager-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span>
					</div>
					<div id="taxocsie-order-navigation" hidden>
						<p class="taxocsie-manager-muted"><?php esc_html_e( 'Drag a row, use the arrows, or type a position. Child terms move with their parent.', 'taxonomy-csv-import-export' ); ?></p>
						<nav id="taxocsie-order-breadcrumbs" class="taxocsie-order-breadcrumbs" aria-label="<?php esc_attr_e( 'Term hierarchy', 'taxonomy-csv-import-export' ); ?>"></nav>
					</div>
					<ul id="taxocsie-order-list" class="taxocsie-order-list" hidden></ul>
					<p id="taxocsie-order-empty" class="taxocsie-manager-empty" hidden><?php esc_html_e( 'No terms in this group yet. Return to the previous level or choose another taxonomy.', 'taxonomy-csv-import-export' ); ?></p>
					<div id="taxocsie-order-pagination" class="taxocsie-manager-pager" hidden><button type="button" id="taxocsie-order-prev" class="dm-button"><?php esc_html_e( 'Previous', 'taxonomy-csv-import-export' ); ?></button><span id="taxocsie-order-page-label"></span><button type="button" id="taxocsie-order-next" class="dm-button"><?php esc_html_e( 'Next', 'taxonomy-csv-import-export' ); ?></button></div>
				<?php else : ?>
					<div class="taxocsie-order-locked"><span class="dashicons dashicons-lock" aria-hidden="true"></span><h2><?php esc_html_e( 'Taxonomy ordering is a Pro feature', 'taxonomy-csv-import-export' ); ?></h2><p><?php esc_html_e( 'Activate Pro to save drag-and-drop term order and optionally apply it on the frontend.', 'taxonomy-csv-import-export' ); ?></p><a class="dm-button dm-button--primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Pro options', 'taxonomy-csv-import-export' ); ?></a></div>
				<?php endif; ?>
				</div>
				<?php if ( $term_ordering_available ) : ?>
					<div id="taxocsie-order-footer" class="taxocsie-manager-bar">
						<span id="taxocsie-order-status" class="taxocsie-manager-bar__note" role="status"></span>
						<label class="taxocsie-manager-check"><input type="checkbox" id="taxocsie-order-frontend"> <span><?php esc_html_e( 'Use this order on the site', 'taxonomy-csv-import-export' ); ?></span></label>
						<button type="button" id="taxocsie-order-sort" class="dm-button" disabled><?php esc_html_e( 'Sort A to Z', 'taxonomy-csv-import-export' ); ?></button>
						<button type="button" id="taxocsie-order-save" class="dm-button dm-button--primary" disabled><?php esc_html_e( 'Save order', 'taxonomy-csv-import-export' ); ?></button>
					</div>
				<?php endif; ?>
			</div>

			<?php $this->render_users_manager_panel( $default_mode, $default_user_action ); ?>
		</div>

		<?php
	}

	/** One tab button of the Data Manager header. */
	private function render_manager_tab( string $section, string $tab, string $panel, string $label, bool $active, bool $focusable ): void {
		printf(
			'<button type="button" id="taxocsie-tab-%1$s" class="taxocsie-manager-action%2$s" data-manager-section="%3$s" data-action="%4$s" data-panel="%5$s" role="tab" aria-controls="%5$s" aria-selected="%6$s" tabindex="%7$s">%8$s</button>',
			esc_attr( 'users' === $section ? 'user-' . $tab : $tab ),
			$active ? ' is-active' : '',
			esc_attr( $section ),
			esc_attr( $tab ),
			esc_attr( $panel ),
			$active ? 'true' : 'false',
			$focusable ? '0' : '-1',
			esc_html( $label )
		);
	}

	/** Counts of the "Check" step, filled by the import check request. */
	private function render_import_check( string $id, string $new_label ): void {
		$tiles = array(
			'new'     => $new_label,
			'updated' => __( 'will be updated', 'taxonomy-csv-import-export' ),
			'skipped' => __( 'will be skipped', 'taxonomy-csv-import-export' ),
		);
		?>
		<div id="<?php echo esc_attr( $id ); ?>" class="taxocsie-import-check">
			<div class="taxocsie-import-tiles taxocsie-import-tiles--check" hidden>
				<?php foreach ( $tiles as $key => $label ) : ?>
					<div class="taxocsie-import-tile taxocsie-import-tile--<?php echo esc_attr( $key ); ?>"><strong data-check="<?php echo esc_attr( $key ); ?>">0</strong><span><?php echo esc_html( $label ); ?></span></div>
				<?php endforeach; ?>
			</div>
			<p class="taxocsie-import-check__note taxocsie-manager-muted" role="status" hidden></p>
		</div>
		<?php
	}

	/** File format choices shared by term export and import. */
	private function render_format_options( bool $premium_available, string $csv_label ): void {
		?>
		<option value="csv"><?php echo esc_html( $csv_label ); ?></option>
		<option value="xlsx" <?php disabled( ! $premium_available ); ?>><?php echo esc_html( $premium_available ? __( 'Excel (.xlsx)', 'taxonomy-csv-import-export' ) : __( 'Excel (.xlsx) — Pro', 'taxonomy-csv-import-export' ) ); ?></option>
		<option value="json" <?php disabled( ! $premium_available ); ?>><?php echo esc_html( $premium_available ? __( 'JSON (.json)', 'taxonomy-csv-import-export' ) : __( 'JSON (.json) — Pro', 'taxonomy-csv-import-export' ) ); ?></option>
		<?php
	}

	/** Result of the CSV import that just redirected back here. */
	private function render_import_results(): void {
		$csv_data     = get_transient( 'taxoscie_csv_data' );
		$skipped_data = get_transient( 'taxoscie_csv_skipped' );
		$has_images   = (bool) get_transient( 'taxoscie_csv_has_images' );
		$image_errors = get_transient( 'taxoscie_csv_image_errors' );
		$has_links    = (bool) get_transient( 'taxoscie_csv_has_custom_links' );
		$has_icons    = (bool) get_transient( 'taxoscie_csv_has_icons' );
		$link_errors  = get_transient( 'taxoscie_csv_link_errors' );
		$field_errors = get_transient( 'taxoscie_csv_field_errors' );
		$field_saved  = (int) get_transient( 'taxoscie_csv_field_saved' );
		$extra_heads  = get_transient( 'taxoscie_csv_extra_columns' );
		$extra_heads  = is_array( $extra_heads ) ? $extra_heads : array();

		$csv_data     = is_array( $csv_data ) ? $csv_data : array();
		$skipped_data = is_array( $skipped_data ) ? $skipped_data : array();
		$image_errors = is_array( $image_errors ) ? $image_errors : array();
		$link_errors  = is_array( $link_errors ) ? $link_errors : array();
		$field_errors = is_array( $field_errors ) ? $field_errors : array();

		$imported_count = count( $csv_data );
		$skipped_count  = count( $skipped_data );
		?>
		<section class="taxocsie-manager-card taxocsie-import-results">
			<h2><?php esc_html_e( 'Import finished', 'taxonomy-csv-import-export' ); ?></h2>
			<div class="taxocsie-import-tiles">
				<div class="taxocsie-import-tile taxocsie-import-tile--new"><strong><?php echo esc_html( number_format_i18n( $imported_count ) ); ?></strong><span><?php esc_html_e( 'new terms', 'taxonomy-csv-import-export' ); ?></span></div>
				<div class="taxocsie-import-tile taxocsie-import-tile--skipped"><strong><?php echo esc_html( number_format_i18n( $skipped_count ) ); ?></strong><span><?php esc_html_e( 'skipped: already exist or could not be imported', 'taxonomy-csv-import-export' ); ?></span></div>
			</div>

			<div class="notice notice-success taxocsie-panel__notice">
				<p>
					<?php
					printf(
						/* translators: 1: imported count, 2: skipped count. */
						esc_html__(
							'Import finished: %1$d new term(s) created; %2$d existing or invalid term(s) skipped.',
							'taxonomy-csv-import-export'
						),
						esc_html( $imported_count ),
						esc_html( $skipped_count )
					);
					?>
				</p>
			</div>

			<?php if ( ! empty( $image_errors ) ) : ?>
				<div class="notice notice-warning taxocsie-panel__notice">
					<p><strong><?php esc_html_e( 'Some terms were imported, but their images could not be generated:', 'taxonomy-csv-import-export' ); ?></strong></p>
					<ul>
						<?php foreach ( $image_errors as $image_error ) : ?>
							<li><?php echo esc_html( ( $image_error['term'] ?? '' ) . ': ' . ( $image_error['message'] ?? '' ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( $field_saved > 0 ) : ?>
				<div class="notice notice-info taxocsie-panel__notice">
					<p>
						<?php
						printf(
							/* translators: %d: number of saved custom field values. */
							esc_html__( 'Custom field values saved: %d.', 'taxonomy-csv-import-export' ),
							esc_html( $field_saved )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $field_errors ) ) : ?>
				<div class="notice notice-warning taxocsie-panel__notice">
					<strong><?php esc_html_e( 'Some terms were imported, but these custom field values were rejected:', 'taxonomy-csv-import-export' ); ?></strong>
					<?php
					// The notice becomes a toast showing only its first paragraph, so keep the details together there.
					$field_error_lines = array_map(
						static function ( $field_error ) {
							return ( $field_error['term'] ?? '' ) . ' - ' . ( $field_error['message'] ?? '' );
						},
						array_slice( $field_errors, 0, 5 )
					);
					$field_error_more  = count( $field_errors ) - count( $field_error_lines );
					?>
					<p>
						<?php
						echo esc_html( implode( '; ', $field_error_lines ) );
						if ( $field_error_more > 0 ) {
							/* translators: %d: number of further rejected values. */
							echo esc_html( ' ' . sprintf( __( '(+%d more)', 'taxonomy-csv-import-export' ), $field_error_more ) );
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $link_errors ) ) : ?>
				<div class="notice notice-warning taxocsie-panel__notice">
					<p><strong><?php esc_html_e( 'Some terms were imported, but their custom links were rejected:', 'taxonomy-csv-import-export' ); ?></strong></p>
					<ul>
						<?php foreach ( $link_errors as $link_error ) : ?>
							<li><?php echo esc_html( ( $link_error['term'] ?? '' ) . ': ' . ( $link_error['message'] ?? '' ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $csv_data ) ) : ?>

				<h3 class="taxocsie-result__title">
					<?php
					printf(
						/* translators: %d: imported count. */
						esc_html__(
							'Imported Terms (%d)',
							'taxonomy-csv-import-export'
						),
						esc_html( $imported_count )
					);
					?>
				</h3>

				<div class="taxocsie-panel__tablewrap">
					<table class="widefat striped taxocsie-panel__table taxocsie-enhanced-table">
						<thead>
							<tr>
								<th>
									<?php esc_html_e( 'Title', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Description', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Parent Slug', 'taxonomy-csv-import-export' ); ?>
								</th>
								<?php if ( $has_links ) : ?>
									<th><?php esc_html_e( 'Custom Link', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php if ( $has_icons ) : ?>
									<th><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php if ( $has_images ) : ?>
									<th><?php esc_html_e( 'Image Source', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php foreach ( $extra_heads as $extra_head ) : ?>
									<th><?php echo esc_html( $extra_head ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>

						<tbody>
							<?php foreach ( $csv_data as $row ) : ?>
								<tr>
									<?php foreach ( $row as $cell ) : ?>
										<td>
											<?php
											echo esc_html(
												html_entity_decode( $cell )
											);
											?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			<?php endif; ?>

			<?php if ( ! empty( $skipped_data ) ) : ?>

				<div class="notice notice-warning taxocsie-panel__notice">
					<p>
						<?php
						printf(
							/* translators: %d: skipped count. */
							esc_html__(
								'%d term(s) were skipped because they already exist or could not be imported.',
								'taxonomy-csv-import-export'
							),
							esc_html( $skipped_count )
						);
						?>
					</p>
				</div>

				<h3 class="taxocsie-result__title taxocsie-result__title--skipped">
					<?php
					printf(
						/* translators: %d: skipped count. */
						esc_html__(
							'Skipped Terms (%d)',
							'taxonomy-csv-import-export'
						),
						esc_html( $skipped_count )
					);
					?>
				</h3>

				<div class="taxocsie-panel__tablewrap">
					<table class="widefat striped taxocsie-panel__table taxocsie-panel__table--skipped taxocsie-enhanced-table">
						<thead>
							<tr>
								<th>
									<?php esc_html_e( 'Title', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Description', 'taxonomy-csv-import-export' ); ?>
								</th>
								<th>
									<?php esc_html_e( 'Parent Slug', 'taxonomy-csv-import-export' ); ?>
								</th>
								<?php if ( $has_links ) : ?>
									<th><?php esc_html_e( 'Custom Link', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php if ( $has_icons ) : ?>
									<th><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php if ( $has_images ) : ?>
									<th><?php esc_html_e( 'Image Source', 'taxonomy-csv-import-export' ); ?></th>
								<?php endif; ?>
								<?php foreach ( $extra_heads as $extra_head ) : ?>
									<th><?php echo esc_html( $extra_head ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>

						<tbody>
							<?php foreach ( $skipped_data as $row ) : ?>
								<tr>
									<?php foreach ( $row as $cell ) : ?>
										<td>
											<?php
											echo esc_html(
												html_entity_decode( $cell )
											);
											?>
										</td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render the plugin Dashboard.
	 */
	public function get_taxocsie_dashboard_function(): void {
		$stats                = Dashboard::get_stats();
		$show_upgrade         = ! Freemius::can_use_premium_code();
		$upgrade_url          = $show_upgrade ? Freemius::get_upgrade_url() : '';
		$show_sync_summary    = ! $show_upgrade
			&& AddonSettings::is_enabled( 'remote_sync' )
			&& class_exists( \TaxoCSIE\Premium\PremiumAccess::class )
			&& ( new \TaxoCSIE\Premium\PremiumAccess() )->can_use_feature( 'scheduled_remote_csv_sync' );
		$sync_config          = $show_sync_summary ? get_option( 'taxocsie_remote_sync_config', array() ) : array();
		$sync_config          = is_array( $sync_config ) ? $sync_config : array();
		$sync_logs            = $show_sync_summary ? get_option( 'taxocsie_remote_sync_log', array() ) : array();
		$sync_logs            = is_array( $sync_logs ) ? $sync_logs : array();
		$last_sync            = isset( $sync_logs[0] ) && is_array( $sync_logs[0] ) ? $sync_logs[0] : array();
		$sync_scheduler_ready = function_exists( 'as_schedule_recurring_action' )
			&& function_exists( 'as_has_scheduled_action' )
			&& function_exists( 'as_unschedule_all_actions' )
			&& did_action( 'action_scheduler_init' );
		$sync_status_labels   = array(
			'success'                    => __( 'Completed', 'taxonomy-csv-import-export' ),
			'partial'                    => __( 'Completed with skipped rows', 'taxonomy-csv-import-export' ),
			'fetch_error'                => __( 'Fetch failed', 'taxonomy-csv-import-export' ),
			'size_error'                 => __( 'File too large', 'taxonomy-csv-import-export' ),
			'csv_open_error'             => __( 'CSV could not be opened', 'taxonomy-csv-import-export' ),
			'csv_header_error'           => __( 'Invalid CSV header', 'taxonomy-csv-import-export' ),
			'csv_limit_or_columns_error' => __( 'CSV row limit or columns invalid', 'taxonomy-csv-import-export' ),
		);
		$last_sync_status     = sanitize_key( $last_sync['status'] ?? '' );
		$pro_features         = array(
			__( 'Advanced CSV import with dry-run diagnostics, import modes, and resumable batches', 'taxonomy-csv-import-export' ),
			__( 'Excel and JSON import and export', 'taxonomy-csv-import-export' ),
			__( 'Term images with Media Library controls', 'taxonomy-csv-import-export' ),
			__( 'Drag-and-drop term ordering, also in admin lists and on the frontend', 'taxonomy-csv-import-export' ),
			__( 'Duplicate term finder, merge, and restore', 'taxonomy-csv-import-export' ),
			__( 'Bulk Assign: add, remove, or replace terms on many posts, with undo', 'taxonomy-csv-import-export' ),
			__( 'Post Order drag and drop, quick sort, and undo', 'taxonomy-csv-import-export' ),
			__( 'Term Maintenance and Term Meta Transfer', 'taxonomy-csv-import-export' ),
			__( 'Custom term fields for text, color, image, select, and URL values', 'taxonomy-csv-import-export' ),
			__( 'Linked terms that are added together', 'taxonomy-csv-import-export' ),
			__( 'AI-assisted tag suggestions from existing terms', 'taxonomy-csv-import-export' ),
			__( 'MCP write abilities: AI agents and AI Command can create, update, and delete posts and terms', 'taxonomy-csv-import-export' ),
			__( 'Auto Links related posts and several sets of settings', 'taxonomy-csv-import-export' ),
			__( 'Quality Audit rules, CSV report, and weekly email', 'taxonomy-csv-import-export' ),
			__( 'Site Compare and Multilingual QA add-ons', 'taxonomy-csv-import-export' ),
			__( 'Scheduled remote CSV sync with authentication and run history', 'taxonomy-csv-import-export' ),
			__( 'WooCommerce brand logos and attribute swatches (WooCommerce required)', 'taxonomy-csv-import-export' ),
		);

		$manager_url    = admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-manager' );
		$export_url     = add_query_arg( 'manager_view', 'export', $manager_url );
		$import_url     = add_query_arg( 'manager_view', 'import', $manager_url );
		$action_groups  = array(
			array(
				'title'   => __( 'Move data', 'taxonomy-csv-import-export' ),
				'actions' => array(
					array(
						'label'       => __( 'Export taxonomy', 'taxonomy-csv-import-export' ),
						'description' => __( 'Preview and download taxonomy terms as CSV.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-download',
						'url'         => $export_url,
					),
					array(
						'label'       => __( 'Import taxonomy', 'taxonomy-csv-import-export' ),
						'description' => __( 'Upload taxonomy terms from a CSV file.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-upload',
						'url'         => $import_url,
					),
					array(
						'label'       => __( 'Manage users', 'taxonomy-csv-import-export' ),
						'description' => __( 'Import or export WordPress users by role.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-groups',
						'url'         => add_query_arg( 'manager_view', 'users', $manager_url ),
					),
				),
			),
			array(
				'title'   => __( 'Build and organize', 'taxonomy-csv-import-export' ),
				'actions' => array(
					array(
						'label'       => __( 'All terms', 'taxonomy-csv-import-export' ),
						'description' => __( 'Search, edit, and organize terms across taxonomies.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-category',
						'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-all-terms' ),
					),
					array(
						'label'       => __( 'Create a term', 'taxonomy-csv-import-export' ),
						'description' => __( 'Add a new term to any available taxonomy.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-plus-alt2',
						'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-create' ),
					),
					array(
						'label'       => __( 'Register taxonomy', 'taxonomy-csv-import-export' ),
						'description' => __( 'Build a custom taxonomy without writing code.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-tag',
						'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-taxonomy' ),
						'meta'        => $stats['registered_taxonomies'] > 0 ? sprintf(
							/* translators: %s: Number of taxonomies registered with this plugin. */
							_n( '%s registered', '%s registered', $stats['registered_taxonomies'], 'taxonomy-csv-import-export' ),
							number_format_i18n( $stats['registered_taxonomies'] )
						) : '',
					),
					array(
						'label'       => __( 'Generate demo terms', 'taxonomy-csv-import-export' ),
						'description' => __( 'Create realistic sample terms for testing.', 'taxonomy-csv-import-export' ),
						'icon'        => 'dashicons-lightbulb',
						'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-demo' ),
					),
				),
			),
		);
		$metric_cards   = array(
			array(
				'label' => __( 'Terms on this site', 'taxonomy-csv-import-export' ),
				'value' => $stats['total_terms'],
				'note'  => sprintf(
					/* translators: %s: Number of available public taxonomies. */
					_n( 'Across %s public taxonomy', 'Across %s public taxonomies', $stats['available_taxonomies'], 'taxonomy-csv-import-export' ),
					number_format_i18n( $stats['available_taxonomies'] )
				),
				'icon'  => 'dashicons-category',
			),
			array(
				'label' => __( 'Imported items', 'taxonomy-csv-import-export' ),
				'value' => $stats['imported_items'],
				'note'  => __( 'Terms and users processed', 'taxonomy-csv-import-export' ),
				'icon'  => 'dashicons-upload',
			),
			array(
				'label' => __( 'Exported items', 'taxonomy-csv-import-export' ),
				'value' => $stats['exported_items'],
				'note'  => __( 'Terms and users downloaded', 'taxonomy-csv-import-export' ),
				'icon'  => 'dashicons-download',
			),
			array(
				'label' => __( 'Created / generated', 'taxonomy-csv-import-export' ),
				'value' => $stats['created_items'],
				'note'  => __( 'Terms added here or as demo data', 'taxonomy-csv-import-export' ),
				'icon'  => 'dashicons-plus-alt2',
			),
		);
		$recent_imports = array_slice( ImportHistory::recent(), 0, 5 );
		$date_format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-dashboard">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Dashboard', 'taxonomy-csv-import-export' ),
					'description' => __( 'Import, export, and organize the taxonomy terms on this site.', 'taxonomy-csv-import-export' ),
					'actions'     => static function () use ( $export_url, $import_url ) {
						?>
						<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export terms', 'taxonomy-csv-import-export' ); ?></a>
						<a class="button button-primary" href="<?php echo esc_url( $import_url ); ?>"><?php esc_html_e( 'Import CSV', 'taxonomy-csv-import-export' ); ?></a>
						<?php
					},
				)
			);
			?>

			<?php OnboardingChecklist::render( $stats, $import_url, $export_url ); ?>

			<div class="taxocsie-dashboard__metrics" role="group" aria-label="<?php esc_attr_e( 'Activity overview', 'taxonomy-csv-import-export' ); ?>">
				<?php foreach ( $metric_cards as $card ) : ?>
					<div class="taxocsie-dashboard__metric">
						<div class="taxocsie-dashboard__metric-top">
							<p class="taxocsie-dashboard__metric-label"><?php echo esc_html( $card['label'] ); ?></p>
							<span class="taxocsie-dashboard__metric-icon"><span class="dashicons <?php echo esc_attr( $card['icon'] ); ?>" aria-hidden="true"></span></span>
						</div>
						<p class="taxocsie-dashboard__metric-value"><?php echo esc_html( number_format_i18n( $card['value'] ) ); ?></p>
						<p class="taxocsie-dashboard__metric-note"><?php echo esc_html( $card['note'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>

			<?php // Row 1: quick actions (beside the Pro card on Free). Row 2: recent imports beside the guide. ?>
			<div class="taxocsie-dashboard__layout<?php echo $show_upgrade ? ' taxocsie-dashboard__layout--with-pro' : ''; ?>">
					<section class="taxocsie-dashboard__panel taxocsie-dashboard__actions" aria-labelledby="taxocsie-dashboard-actions-title">
						<div class="taxocsie-dashboard__panel-header">
							<div>
								<h2 id="taxocsie-dashboard-actions-title"><?php esc_html_e( 'Quick actions', 'taxonomy-csv-import-export' ); ?></h2>
								<p><?php esc_html_e( 'Jump directly to the task you want to complete.', 'taxonomy-csv-import-export' ); ?></p>
							</div>
							<a class="taxocsie-dashboard__panel-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Settings', 'taxonomy-csv-import-export' ); ?></a>
						</div>

						<div class="taxocsie-dashboard__groups">
							<?php foreach ( $action_groups as $group ) : ?>
								<div class="taxocsie-dashboard__group">
									<h3 class="taxocsie-dashboard__group-title"><?php echo esc_html( $group['title'] ); ?></h3>
									<ul class="taxocsie-dashboard__action-list">
										<?php foreach ( $group['actions'] as $action ) : ?>
											<li>
												<a class="taxocsie-dashboard__action" href="<?php echo esc_url( $action['url'] ); ?>">
													<span class="taxocsie-dashboard__action-icon"><span class="dashicons <?php echo esc_attr( $action['icon'] ); ?>" aria-hidden="true"></span></span>
													<span class="taxocsie-dashboard__action-copy">
														<strong><?php echo esc_html( $action['label'] ); ?>
														<?php
														if ( ! empty( $action['meta'] ) ) :
															?>
															<em class="taxocsie-dashboard__action-meta"><?php echo esc_html( $action['meta'] ); ?></em><?php endif; ?></strong>
														<span><?php echo esc_html( $action['description'] ); ?></span>
													</span>
													<span class="dashicons dashicons-arrow-right-alt2 taxocsie-dashboard__action-arrow" aria-hidden="true"></span>
												</a>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>
							<?php endforeach; ?>
						</div>
					</section>

					<?php if ( $show_upgrade ) : ?>
						<section class="taxocsie-pro-card" aria-labelledby="taxocsie-pro-card-title">
							<div class="taxocsie-pro-card__header">
								<span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
								<h2 id="taxocsie-pro-card-title"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></h2>
							</div>
							<div class="taxocsie-pro-card__body">
								<p><?php esc_html_e( 'Manage complex taxonomy workflows with these Pro tools:', 'taxonomy-csv-import-export' ); ?></p>
								<ul>
									<?php foreach ( $pro_features as $feature ) : ?>
										<li>
											<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
											<span><?php echo esc_html( $feature ); ?></span>
										</li>
									<?php endforeach; ?>
								</ul>
								<?php if ( '' !== $upgrade_url ) : ?>
									<a class="taxocsie-pro-card__button" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?>
										<span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span>
									</a>
								<?php endif; ?>
							</div>
						</section>
					<?php endif; ?>

					<section class="taxocsie-dashboard__panel taxocsie-dashboard__imports-panel" aria-labelledby="taxocsie-dashboard-imports-title">
						<div class="taxocsie-dashboard__panel-header">
							<div>
								<h2 id="taxocsie-dashboard-imports-title"><?php esc_html_e( 'Recent CSV imports', 'taxonomy-csv-import-export' ); ?></h2>
								<p><?php esc_html_e( 'Review what each import created, or undo it.', 'taxonomy-csv-import-export' ); ?></p>
							</div>
							<?php if ( $recent_imports ) : ?>
								<a class="taxocsie-dashboard__panel-link" href="<?php echo esc_url( ImportHistory::review_url() ); ?>"><?php esc_html_e( 'View all', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
							<?php endif; ?>
						</div>

						<?php if ( $recent_imports ) : ?>
							<ul class="taxocsie-dashboard__imports">
								<?php foreach ( $recent_imports as $job ) : ?>
									<?php
									$job_taxonomy = get_taxonomy( $job['taxonomy'] );
									$job_status   = (string) $job['status'];
									$job_created  = count( (array) $job['terms'] );
									?>
									<li class="taxocsie-dashboard__import">
										<span class="taxocsie-dashboard__import-icon"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span></span>
										<span class="taxocsie-dashboard__import-copy">
											<strong><?php echo esc_html( '' !== $job['file'] ? $job['file'] : __( 'CSV file', 'taxonomy-csv-import-export' ) ); ?></strong>
											<span>
												<?php
												echo esc_html(
													implode(
														' · ',
														array(
															$job_taxonomy ? $job_taxonomy->label : $job['taxonomy'],
															/* translators: %s: Number of terms created by one import. */
															sprintf( _n( '%s term created', '%s terms created', $job_created, 'taxonomy-csv-import-export' ), number_format_i18n( $job_created ) ),
															wp_date( $date_format, (int) $job['time'] ),
														)
													)
												);
												?>
											</span>
										</span>
										<span class="taxocsie-dashboard__status taxocsie-dashboard__status--<?php echo esc_attr( $job_status ); ?>"><?php echo esc_html( ImportHistory::status_label( $job_status ) ); ?></span>
										<?php if ( 'undone' !== $job_status ) : ?>
											<a class="taxocsie-dashboard__import-link" href="<?php echo esc_url( ImportHistory::review_url( (string) $job['id'] ) ); ?>"><?php esc_html_e( 'Review', 'taxonomy-csv-import-export' ); ?><span class="screen-reader-text"> <?php echo esc_html( $job['file'] ); ?></span></a>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php else : ?>
							<div class="taxocsie-dashboard__empty">
								<span class="taxocsie-dashboard__empty-icon"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span></span>
								<p><strong><?php esc_html_e( 'No CSV imports yet', 'taxonomy-csv-import-export' ); ?></strong></p>
								<p><?php esc_html_e( 'Imports appear here so you can check the created terms or undo an import.', 'taxonomy-csv-import-export' ); ?></p>
								<a class="taxocsie-dashboard__button" href="<?php echo esc_url( $import_url ); ?>"><span class="dashicons dashicons-upload" aria-hidden="true"></span><?php esc_html_e( 'Import CSV', 'taxonomy-csv-import-export' ); ?></a>
							</div>
						<?php endif; ?>
					</section>

				<aside class="taxocsie-dashboard__aside">
					<?php if ( $show_sync_summary ) : ?>
						<section class="taxocsie-dashboard__card" aria-labelledby="taxocsie-dashboard-sync-title">
							<div class="taxocsie-dashboard__card-header">
								<h2 id="taxocsie-dashboard-sync-title"><?php esc_html_e( 'Remote CSV Sync', 'taxonomy-csv-import-export' ); ?></h2>
								<a class="taxocsie-dashboard__panel-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-remote-sync' ) ); ?>"><?php esc_html_e( 'Manage sync', 'taxonomy-csv-import-export' ); ?></a>
							</div>
							<dl class="taxocsie-dashboard__facts">
								<div>
									<dt><?php esc_html_e( 'Schedule', 'taxonomy-csv-import-export' ); ?></dt>
									<dd><?php echo esc_html( ! empty( $sync_config['enabled'] ) ? ( $sync_scheduler_ready ? __( 'Active', 'taxonomy-csv-import-export' ) : __( 'Scheduler unavailable', 'taxonomy-csv-import-export' ) ) : __( 'Paused', 'taxonomy-csv-import-export' ) ); ?></dd>
								</div>
								<div>
									<dt><?php esc_html_e( 'Last run', 'taxonomy-csv-import-export' ); ?></dt>
									<dd><?php echo ! empty( $last_sync['time'] ) ? esc_html( wp_date( $date_format, (int) $last_sync['time'] ) ) : esc_html__( 'Not yet run', 'taxonomy-csv-import-export' ); ?></dd>
								</div>
								<div>
									<dt><?php esc_html_e( 'Last result', 'taxonomy-csv-import-export' ); ?></dt>
									<dd><?php echo esc_html( $last_sync ? ( $sync_status_labels[ $last_sync_status ] ?? ucwords( str_replace( '_', ' ', $last_sync_status ) ) ) : __( 'No result yet', 'taxonomy-csv-import-export' ) ); ?></dd>
								</div>
							</dl>
						</section>
					<?php endif; ?>

					<section class="taxocsie-dashboard__card taxocsie-dashboard__guide" aria-labelledby="taxocsie-getting-started-title">
						<div class="taxocsie-dashboard__card-header">
							<h2 id="taxocsie-getting-started-title"><?php esc_html_e( 'Moving categories to another site?', 'taxonomy-csv-import-export' ); ?></h2>
						</div>
						<ol class="taxocsie-dashboard__steps">
							<li><?php esc_html_e( 'Export Categories on the original site.', 'taxonomy-csv-import-export' ); ?></li>
							<li><?php esc_html_e( 'Import that CSV into Categories on the new site.', 'taxonomy-csv-import-export' ); ?></li>
							<li><?php esc_html_e( 'Check the results in All Terms.', 'taxonomy-csv-import-export' ); ?></li>
						</ol>
						<p class="taxocsie-dashboard__guide-note"><?php esc_html_e( 'CSV moves the category names and details. It does not move posts or their category assignments.', 'taxonomy-csv-import-export' ); ?></p>
						<a class="taxocsie-dashboard__panel-link" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Start with export', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}

	/** Preserve only list filters after a term action; never trust a posted URL. */
	public static function terms_return_url( array $source, string $notice ): string {
		$args = array(
			'page'            => TAXOCSIE_PLUGIN_SLUG . '-all-terms',
			'taxocsie_notice' => $notice,
		);
		if ( ! empty( $source['list_taxonomy'] ) ) {
			$args['taxonomy'] = sanitize_key( wp_unslash( $source['list_taxonomy'] ) );
		}
		if ( ! empty( $source['list_search'] ) ) {
			$args['s'] = sanitize_text_field( wp_unslash( $source['list_search'] ) );
		}
		if ( ! empty( $source['list_paged'] ) ) {
			$args['paged'] = max( 1, absint( $source['list_paged'] ) );
		}
		if ( ! empty( $source['list_per_page'] ) && in_array( absint( $source['list_per_page'] ), array( 5, 10, 20, 50 ), true ) ) {
			$args['per_page'] = absint( $source['list_per_page'] );
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Verify a posted term belongs to an editable public taxonomy. */
	private function posted_term( string $capability ): \WP_Term {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		$taxonomy_name = isset( $_POST['taxonomy_name'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy_name'] ) ) : '';
		$term_id       = isset( $_POST['term_id'] ) ? absint( wp_unslash( $_POST['term_id'] ) ) : 0;
		$taxonomy      = get_taxonomy( $taxonomy_name );
		if ( ! $term_id || ! $taxonomy || ! $taxonomy->public || ! current_user_can( $taxonomy->cap->$capability ) ) {
			wp_die( esc_html__( 'You cannot manage this term.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'taxocsie_' . ( 'delete_terms' === $capability ? 'delete' : 'update' ) . '_term_' . $term_id );
		$term = get_term( $term_id, $taxonomy_name );
		if ( ! $term instanceof \WP_Term ) {
			wp_die( esc_html__( 'Term not found.', 'taxonomy-csv-import-export' ), '', array( 'response' => 404 ) );
		}
		return $term;
	}

	/**
	 * Save the icon and image from the inline edit form.
	 *
	 * Written straight away, not through the slug review, because neither changes a term's URL.
	 * The nonce and capability were checked by posted_term().
	 */
	private function save_posted_term_extras( \WP_Term $term ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in posted_term().
		if ( isset( $_POST['term_icon'] ) && is_scalar( $_POST['term_icon'] ) ) {
			$icon = TermIcons::sanitize_icon( sanitize_text_field( wp_unslash( $_POST['term_icon'] ) ) );
			if ( '' === $icon ) {
				delete_term_meta( (int) $term->term_id, TermIcons::META_KEY );
			} else {
				TermIcons::set( (int) $term->term_id, $icon );
			}
		}

		if ( ! empty( $_POST['term_image_present'] ) && class_exists( 'TaxoCSIE\Premium\TermImageManager' ) && \TaxoCSIE\Premium\TermImageManager::is_available() ) {
			$attachment_id = isset( $_POST['taxocsie_term_image_id'] ) && is_scalar( $_POST['taxocsie_term_image_id'] ) ? absint( $_POST['taxocsie_term_image_id'] ) : 0;
			\TaxoCSIE\Premium\TermImageManager::set_attachment_id( (int) $term->term_id, $term->taxonomy, $attachment_id );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public function handle_update_term(): void {
		$term        = $this->posted_term( 'edit_terms' );
		$name        = isset( $_POST['term_name'] ) ? sanitize_text_field( wp_unslash( $_POST['term_name'] ) ) : '';
		$slug        = isset( $_POST['term_slug'] ) ? sanitize_title( wp_unslash( $_POST['term_slug'] ) ) : '';
		$description = isset( $_POST['term_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['term_description'] ) ) : '';
		$this->save_posted_term_extras( $term );
		if ( '' === $name || '' === $slug ) {
			wp_safe_redirect( $this->terms_return_url( $_POST, 'update_error' ) );
			exit;
		}
		// Saves directly, unless the new slug changes archive URLs or clashes with another term: then a review comes first.
		wp_safe_redirect(
			TermEditReview::submit(
				$term,
				array(
					'name'        => $name,
					'slug'        => $slug,
					'description' => $description,
				),
				$_POST
			)
		);
		exit;
	}

	/**
	 * Kept for forms rendered before the review step existed (for example a tab
	 * left open during an update): it never deletes, it opens the impact review.
	 */
	public function handle_delete_term(): void {
		$term = $this->posted_term( 'delete_terms' );
		wp_safe_redirect( TermDeleteReview::review_url( array( (int) $term->term_id ), $_POST ) );
		exit;
	}

	/** Same as above for a bulk selection; the review enforces the term limit and permissions. */
	public function handle_bulk_delete_terms(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot perform this action.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'taxocsie_bulk_delete_terms' );
		$posted_ids = isset( $_POST['term_ids'] ) && is_array( $_POST['term_ids'] ) ? wp_unslash( $_POST['term_ids'] ) : array();
		$ids        = array();
		foreach ( $posted_ids as $posted_id ) {
			if ( ! is_scalar( $posted_id ) || ! ctype_digit( (string) $posted_id ) ) {
				wp_safe_redirect( $this->terms_return_url( $_POST, 'bulk_error' ) );
				exit;
			}
			$ids[] = absint( $posted_id );
		}
		$ids = array_unique( $ids );
		if ( ! $ids || count( $ids ) > TermDeleteReview::MAX_TERMS || in_array( 0, $ids, true ) ) {
			wp_safe_redirect( $this->terms_return_url( $_POST, 'bulk_error' ) );
			exit;
		}
		wp_safe_redirect( TermDeleteReview::review_url( $ids, $_POST ) );
		exit;
	}

	/** Search and manage public taxonomy terms without loading the entire catalog. */
	public function get_taxocsie_all_terms_function(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only impact review; deleting needs its own nonce-checked form.
		if ( isset( $_GET['taxocsie_review'] ) && 'delete' === sanitize_key( wp_unslash( $_GET['taxocsie_review'] ) ) ) {
			TermDeleteReview::render();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only review; saving needs its own nonce-checked form.
		if ( isset( $_GET['taxocsie_review'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['taxocsie_review'] ) ) ) {
			TermEditReview::render();
			return;
		}
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$selected_taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page size.
		$requested_per_page = isset( $_GET['per_page'] ) ? absint( $_GET['per_page'] ) : 10;
		if ( ! isset( $taxonomies[ $selected_taxonomy ] ) ) {
			$selected_taxonomy = '';
		}
		$taxonomy_names = $selected_taxonomy ? array( $selected_taxonomy ) : array_keys( $taxonomies );
		$per_page       = in_array( $requested_per_page, array( 5, 10, 20, 50 ), true ) ? $requested_per_page : 10;
		$query          = array(
			'taxonomy'   => $taxonomy_names,
			'hide_empty' => false,
			'search'     => $search,
		);
		$total          = $taxonomy_names ? get_terms( $query + array( 'fields' => 'count' ) ) : 0;
		$total          = is_wp_error( $total ) ? 0 : (int) $total;
		$pages          = max( 1, (int) ceil( $total / $per_page ) );
		$paged          = min( $paged, $pages );
		$terms          = $taxonomy_names ? get_terms(
			$query + array(
				'number'  => $per_page,
				'offset'  => ( $paged - 1 ) * $per_page,
				'orderby' => 'name',
				'order'   => 'ASC',
			)
		) : array();
		$terms          = is_wp_error( $terms ) ? array() : $terms;
		$list_url       = add_query_arg(
			array_filter(
				array(
					'page'     => TAXOCSIE_PLUGIN_SLUG . '-all-terms',
					'taxonomy' => $selected_taxonomy,
					's'        => $search,
					'per_page' => $per_page,
				)
			),
			admin_url( 'admin.php' )
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status following a nonce-checked POST.
		$notice   = isset( $_GET['taxocsie_notice'] ) ? sanitize_key( wp_unslash( $_GET['taxocsie_notice'] ) ) : '';
		$messages = array(
			'updated'                  => __( 'Term updated successfully.', 'taxonomy-csv-import-export' ),
			'deleted'                  => __( 'Term deleted successfully.', 'taxonomy-csv-import-export' ),
			'update_error'             => __( 'Could not update the term. Check its name and slug, then try again.', 'taxonomy-csv-import-export' ),
			'delete_error'             => __( 'Could not delete this term. It may be protected by WordPress.', 'taxonomy-csv-import-export' ),
			'bulk_error'               => __( 'Select up to 50 terms on this page before deleting.', 'taxonomy-csv-import-export' ),
			'bulk_deleted'             => __( 'Selected terms deleted successfully.', 'taxonomy-csv-import-export' ),
			'bulk_partial'             => __( 'Some selected terms could not be deleted. WordPress may protect them.', 'taxonomy-csv-import-export' ),
			'term_restored'            => __( 'Term restored. It has a new ID.', 'taxonomy-csv-import-export' ),
			'restore_unavailable'      => __( 'This term can no longer be restored. Its snapshot was used or removed.', 'taxonomy-csv-import-export' ),
			'restore_slug_taken'       => __( 'The term was not restored because another term now uses its slug. Rename or delete that term first.', 'taxonomy-csv-import-export' ),
			'restore_parent_missing'   => __( 'The term was not restored because its parent term no longer exists.', 'taxonomy-csv-import-export' ),
			'restore_taxonomy_missing' => __( 'The term was not restored because its taxonomy is no longer registered.', 'taxonomy-csv-import-export' ),
			'restore_failed'           => __( 'WordPress could not recreate the term. Nothing was changed.', 'taxonomy-csv-import-export' ),
		);
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-all-terms">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'All Terms', 'taxonomy-csv-import-export' ),
					'description' => __( 'Every term from every taxonomy in one list.', 'taxonomy-csv-import-export' ),
					'actions'     => static function () {
						?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-unused' ) ); ?>"><?php esc_html_e( 'Review unused terms', 'taxonomy-csv-import-export' ); ?></a>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-redirects' ) ); ?>"><?php esc_html_e( 'View term redirects', 'taxonomy-csv-import-export' ); ?></a>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-create' ) ); ?>"><?php esc_html_e( 'Add term', 'taxonomy-csv-import-export' ); ?></a>
						<?php
					},
				)
			);
			?>
			<?php if ( isset( $messages[ $notice ] ) ) : ?>
				<div class="notice <?php echo esc_attr( in_array( $notice, array( 'updated', 'deleted', 'bulk_deleted', 'term_restored' ), true ) ? 'notice-success' : 'notice-error' ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ] ); ?>
				<?php
				if ( 'term_restored' === $notice ) :
					?>
					<?php echo esc_html( sprintf( /* translators: 1: items reassigned, 2: items skipped, 3: child terms moved back. */ __( '%1$s items reassigned, %2$s skipped, %3$s child terms moved back.', 'taxonomy-csv-import-export' ), number_format_i18n( isset( $_GET['restored_items'] ) ? absint( $_GET['restored_items'] ) : 0 ), number_format_i18n( isset( $_GET['restored_skipped'] ) ? absint( $_GET['restored_skipped'] ) : 0 ), number_format_i18n( isset( $_GET['restored_children'] ) ? absint( $_GET['restored_children'] ) : 0 ) ) ); ?><?php endif; ?>
					<?php
					if ( in_array( $notice, array( 'bulk_deleted', 'bulk_partial' ), true ) ) :
						?>
										<?php echo esc_html( sprintf( /* translators: 1: deleted terms, 2: selected terms. */ __( '%1$d of %2$d deleted.', 'taxonomy-csv-import-export' ), isset( $_GET['deleted_count'] ) ? absint( $_GET['deleted_count'] ) : 0, isset( $_GET['requested_count'] ) ? absint( $_GET['requested_count'] ) : 0 ) ); ?><?php endif; ?></p></div>
			<?php endif; ?>
			<div class="taxocsie-panel taxocsie-all-terms__panel">
				<div class="taxocsie-all-terms__toolbar">
					<div><h2><?php esc_html_e( 'Registered terms', 'taxonomy-csv-import-export' ); ?></h2><p><?php echo esc_html( sprintf( /* translators: %s: formatted number of terms. */ _n( '%s term found', '%s terms found', $total, 'taxonomy-csv-import-export' ), number_format_i18n( $total ) ) ); ?></p></div>
					<form method="get" class="taxocsie-all-terms__filters">
						<input type="hidden" name="page" value="<?php echo esc_attr( TAXOCSIE_PLUGIN_SLUG . '-all-terms' ); ?>">
						<input type="hidden" name="per_page" value="<?php echo esc_attr( $per_page ); ?>">
						<label class="screen-reader-text" for="taxocsie-term-search"><?php esc_html_e( 'Search terms', 'taxonomy-csv-import-export' ); ?></label>
						<input id="taxocsie-term-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search terms…', 'taxonomy-csv-import-export' ); ?>">
						<label class="screen-reader-text" for="taxocsie-filter-taxonomy"><?php esc_html_e( 'Filter by taxonomy', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-filter-taxonomy" name="taxonomy"><option value=""><?php esc_html_e( 'All taxonomies', 'taxonomy-csv-import-export' ); ?></option>
						<?php
						foreach ( $taxonomies as $taxonomy ) :
							?>
							<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $selected_taxonomy, $taxonomy->name ); ?>><?php echo esc_html( $taxonomy->label ); ?></option><?php endforeach; ?></select>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'taxonomy-csv-import-export' ); ?></button>
						<?php
						if ( $search || $selected_taxonomy ) :
							?>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-all-terms' ) ); ?>"><?php esc_html_e( 'Clear', 'taxonomy-csv-import-export' ); ?></a><?php endif; ?>
					</form>
				</div>
				<div class="taxocsie-all-terms__controls taxocsie-table-controls" aria-label="<?php esc_attr_e( 'Terms table controls', 'taxonomy-csv-import-export' ); ?>">
					<div class="taxocsie-table-total-wrap"><span class="dashicons dashicons-list-view" aria-hidden="true"></span><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong><span><?php esc_html_e( 'total', 'taxonomy-csv-import-export' ); ?></span></div>
					<?php // Opens the read-only impact review (GET); deleting happens only on the review screen after confirmation. ?>
					<form id="taxocsie-terms-bulk-form" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="<?php echo esc_attr( TAXOCSIE_PLUGIN_SLUG . '-all-terms' ); ?>"><input type="hidden" name="taxocsie_review" value="delete"><input type="hidden" name="list_taxonomy" value="<?php echo esc_attr( $selected_taxonomy ); ?>"><input type="hidden" name="list_search" value="<?php echo esc_attr( $search ); ?>"><input type="hidden" name="list_paged" value="<?php echo esc_attr( $paged ); ?>"><input type="hidden" name="list_per_page" value="<?php echo esc_attr( $per_page ); ?>"><button type="submit" class="button taxocsie-delete-selected" disabled><span class="dashicons dashicons-trash" aria-hidden="true"></span><span><?php esc_html_e( 'Delete selected', 'taxonomy-csv-import-export' ); ?></span><span class="taxocsie-delete-selected__count">0</span></button></form>
				<div class="taxocsie-table-pagination"><label for="taxocsie-terms-per-page"><?php esc_html_e( 'Rows per page', 'taxonomy-csv-import-export' ); ?></label><select id="taxocsie-terms-per-page" class="taxocsie-table-per-page" aria-label="<?php esc_attr_e( 'Rows per page', 'taxonomy-csv-import-export' ); ?>">
				<?php
				foreach ( array( 5, 10, 20, 50 ) as $size ) :
					?>
					<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $per_page, $size ); ?>><?php echo esc_html( $size ); ?></option><?php endforeach; ?></select><span class="taxocsie-page-status"><span><?php echo esc_html( $paged ); ?></span> <?php esc_html_e( 'of', 'taxonomy-csv-import-export' ); ?> <span><?php echo esc_html( $pages ); ?></span></span><div class="taxocsie-pagination-buttons"><button type="button" class="taxocsie-terms-page-prev" aria-label="<?php esc_attr_e( 'Previous page', 'taxonomy-csv-import-export' ); ?>" data-url="<?php echo esc_url( add_query_arg( 'paged', max( 1, $paged - 1 ), $list_url ) ); ?>" <?php disabled( $paged <= 1 ); ?>><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></button><button type="button" class="taxocsie-terms-page-next" aria-label="<?php esc_attr_e( 'Next page', 'taxonomy-csv-import-export' ); ?>" data-url="<?php echo esc_url( add_query_arg( 'paged', min( $pages, $paged + 1 ), $list_url ) ); ?>" <?php disabled( $paged >= $pages ); ?>><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button></div></div>
				</div>
				<?php
				$show_image_column = class_exists( 'TaxoCSIE\Premium\TermImageManager' ) && \TaxoCSIE\Premium\TermImageManager::is_available();
				$table_columns     = $show_image_column ? 10 : 9;
				?>
				<div class="taxocsie-all-terms__scroll"><table class="wp-list-table widefat taxocsie-all-terms__table">
					<thead><tr><th scope="col" class="taxocsie-select-column"><input type="checkbox" class="taxocsie-terms-select-all" aria-label="<?php esc_attr_e( 'Select all terms on this page', 'taxonomy-csv-import-export' ); ?>" <?php disabled( ! $terms ); ?>></th><th scope="col"><?php esc_html_e( 'ID', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Term', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Parent', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?></th><?php if ( $show_image_column ) : ?>
<th scope="col"><?php esc_html_e( 'Image', 'taxonomy-csv-import-export' ); ?></th>
<?php endif; ?>
<th scope="col"><?php esc_html_e( 'Count', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'taxonomy-csv-import-export' ); ?></th></tr></thead>
					<tbody>
					<?php
					if ( ! $terms ) :
						?>
						<tr><td colspan="<?php echo esc_attr( $table_columns ); ?>" class="taxocsie-all-terms__empty"><span class="dashicons dashicons-search" aria-hidden="true"></span><strong><?php esc_html_e( 'No terms found', 'taxonomy-csv-import-export' ); ?></strong><span><?php esc_html_e( 'Try a different search or taxonomy, or create a new term.', 'taxonomy-csv-import-export' ); ?></span></td></tr><?php endif; ?>
					<?php
					$last_term_key = array_key_last( $terms ); foreach ( $terms as $term_key => $term ) :
						$taxonomy   = $taxonomies[ $term->taxonomy ];
						$parent     = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;
						$can_edit   = current_user_can( $taxonomy->cap->edit_terms );
						$can_delete = current_user_can( $taxonomy->cap->delete_terms );
						$edit_id    = 'taxocsie-term-edit-' . $term->term_id;
						$image_id   = class_exists( 'TaxoCSIE\\Premium\\TermImageManager' )
							? \TaxoCSIE\Premium\TermImageManager::get_attachment_id( (int) $term->term_id, $term->taxonomy )
							: 0;
						$image_html = $image_id ? wp_get_attachment_image(
							$image_id,
							'thumbnail',
							false,
							array(
								'class'   => 'taxocsie-all-terms__image',
								'alt'     => '',
								'loading' => 'lazy',
							)
						) : '';
						?>
					<tr class="taxocsie-all-terms__row<?php echo $term_key === $last_term_key ? ' taxocsie-all-terms__row--last' : ''; ?>">
						<td class="taxocsie-select-column"><input type="checkbox" class="taxocsie-term-select" form="taxocsie-terms-bulk-form" name="term_ids[]" value="<?php echo esc_attr( $term->term_id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: term or taxonomy name. */ __( 'Select %s', 'taxonomy-csv-import-export' ), $term->name ) ); ?>" <?php disabled( ! $can_delete ); ?>></td>
						<td><?php echo esc_html( $term->term_id ); ?></td>
						<td><span class="taxocsie-all-terms__title"><strong><?php echo esc_html( $term->name ); ?></strong></span>
						<?php
						if ( $term->description ) :
							?>
							<span class="taxocsie-all-terms__description"><?php echo esc_html( wp_trim_words( $term->description, 14 ) ); ?></span><?php endif; ?></td>
						<td><span class="taxocsie-all-terms__badge"><?php echo esc_html( $taxonomy->label ); ?></span></td>
						<td><code><?php echo esc_html( $term->slug ); ?></code></td>
						<td><?php echo esc_html( $parent instanceof \WP_Term ? $parent->name : '—' ); ?></td>
						<td><?php echo '' !== TermIcons::get( (int) $term->term_id ) ? TermIcons::render( (int) $term->term_id ) . '<code>' . esc_html( TermIcons::get( (int) $term->term_id ) ) . '</code>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in TermIcons. ?></td>
						<?php if ( $show_image_column ) : ?>
						<td><?php echo '' !== $image_html ? wp_kses_post( $image_html ) : '—'; ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( number_format_i18n( $term->count ) ); ?></td>
						<td><div class="taxocsie-all-terms__actions">
							<?php
							if ( $can_edit ) :
								?>
								<button type="button" class="button-link taxocsie-term-edit-toggle" data-target="<?php echo esc_attr( $edit_id ); ?>" aria-controls="<?php echo esc_attr( $edit_id ); ?>" aria-expanded="false"><?php esc_html_e( 'Edit', 'taxonomy-csv-import-export' ); ?></button><?php endif; ?>
							<?php
							if ( $can_delete ) :
								?>
								<a class="button-link taxocsie-all-terms__delete" href="
								<?php
								echo esc_url(
									TermDeleteReview::review_url(
										array( (int) $term->term_id ),
										array(
											'list_taxonomy' => $selected_taxonomy,
											'list_search' => $search,
											'list_paged'  => $paged,
											'list_per_page' => $per_page,
										)
									)
								);
								?>
								"><?php esc_html_e( 'Delete', 'taxonomy-csv-import-export' ); ?></a><?php endif; ?>
						</div></td>
					</tr>
						<?php
						if ( $can_edit ) :
							?>
							<tr id="<?php echo esc_attr( $edit_id ); ?>" class="taxocsie-term-edit-row" hidden><td colspan="<?php echo esc_attr( $table_columns ); ?>"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="taxocsie_update_term"><input type="hidden" name="term_id" value="<?php echo esc_attr( $term->term_id ); ?>"><input type="hidden" name="taxonomy_name" value="<?php echo esc_attr( $term->taxonomy ); ?>"><input type="hidden" name="list_taxonomy" value="<?php echo esc_attr( $selected_taxonomy ); ?>"><input type="hidden" name="list_search" value="<?php echo esc_attr( $search ); ?>"><input type="hidden" name="list_paged" value="<?php echo esc_attr( $paged ); ?>"><input type="hidden" name="list_per_page" value="<?php echo esc_attr( $per_page ); ?>"><?php wp_nonce_field( 'taxocsie_update_term_' . $term->term_id ); ?>
						<div class="taxocsie-term-edit-fields"><label><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?><input type="text" name="term_name" value="<?php echo esc_attr( $term->name ); ?>" required></label><label><?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?><input type="text" name="term_slug" value="<?php echo esc_attr( $term->slug ); ?>" required></label><label class="taxocsie-term-edit-fields__description"><?php esc_html_e( 'Description', 'taxonomy-csv-import-export' ); ?><textarea name="term_description" rows="2"><?php echo esc_textarea( $term->description ); ?></textarea></label>
						<label class="taxocsie-term-edit-fields__icon"><?php esc_html_e( 'Icon', 'taxonomy-csv-import-export' ); ?><span class="taxocsie-term-edit-icon"><?php echo TermIcons::render( (int) $term->term_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in TermIcons. ?><input type="text" name="term_icon" value="<?php echo esc_attr( TermIcons::get( (int) $term->term_id ) ); ?>" placeholder="dashicons-tag or fa-solid fa-tag"></span><span class="description"><?php esc_html_e( 'A Dashicons or Font Awesome class. Leave empty for no icon.', 'taxonomy-csv-import-export' ); ?></span></label>
							<?php if ( $show_image_column ) : ?>
						<div class="taxocsie-term-image-field taxocsie-term-edit-fields__image"><span class="taxocsie-term-edit-fields__label"><?php esc_html_e( 'Term image', 'taxonomy-csv-import-export' ); ?></span>
							<input type="hidden" name="term_image_present" value="1"><input type="hidden" name="taxocsie_term_image_id" value="<?php echo esc_attr( (string) (int) $image_id ); ?>">
							<div class="taxocsie-term-image-preview"<?php echo $image_id ? '' : ' hidden'; ?>><?php echo wp_kses_post( $image_id ? wp_get_attachment_image( $image_id, 'thumbnail' ) : '' ); ?></div>
							<div class="taxocsie-term-image-actions"><button type="button" class="button taxocsie-select-term-image"><?php esc_html_e( 'Select image', 'taxonomy-csv-import-export' ); ?></button> <button type="button" class="button-link-delete taxocsie-remove-term-image"<?php echo $image_id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove image', 'taxonomy-csv-import-export' ); ?></button></div>
						</div>
						<?php endif; ?></div>
						<div class="taxocsie-term-edit-footer"><span><?php esc_html_e( 'To change the parent or advanced fields, use WordPress edit.', 'taxonomy-csv-import-export' ); ?>
							<?php
							$native_url = get_edit_term_link( $term->term_id, $term->taxonomy ); if ( $native_url ) :
								?>
							<a href="<?php echo esc_url( $native_url ); ?>"><?php esc_html_e( 'Advanced edit', 'taxonomy-csv-import-export' ); ?></a><?php endif; ?></span><div><button type="button" class="button taxocsie-term-edit-cancel"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></button> <button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button></div></div></form></td></tr><?php endif; ?>
					<?php endforeach; ?>
					</tbody></table></div>
			</div>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only: how many history rows to show.
			TermAuditLog::render_recent( isset( $_GET['taxocsie_history'] ) ? 50 : 10 );
			?>
		</div>
		<?php
	}

	/* -------------------------------------------------------
		Add-ons
	------------------------------------------------------- */
	public function get_taxocsie_addons_function(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'taxonomy-csv-import-export' ) );
		}
		OnboardingChecklist::mark_addons_seen();

		/**
		 * Filters the add-ons displayed in the catalog.
		 *
		 * Each add-on may contain name, description, icon, url, and docs_url values.
		 * Add-ons are intentionally registered separately from this page so the
		 * catalog can be populated when the product list is ready.
		 *
		 * @since 1.5.0
		 *
		 * @param array<int, array<string, string>> $addons Add-on definitions.
		 */
		$addons = apply_filters(
			'taxocsie_addons_catalog',
			array(
				array(
					'key'          => 'acf',
					'name'         => __( 'ACF Term Fields', 'taxonomy-csv-import-export' ),
					'description'  => __( 'Import and export ACF taxonomy fields with CSV. Supports scalar fields and local Media Library image IDs.', 'taxonomy-csv-import-export' ),
					'icon'         => 'dashicons-admin-generic',
					'feature'      => 'advanced_csv_import',
					'requires_acf' => true,
					'url'          => admin_url( 'admin.php?page=taxocsie-term-meta-transfer' ),
					// No page of its own yet; the Add-ons page describes it.
					'docs_url'     => 'https://wp-taxonomy-manager.com/docs/add-ons/',
				),
				array(
					'key'         => 'duplicate_terms',
					'name'        => __( 'Duplicate Terms', 'taxonomy-csv-import-export' ),
					'description' => __( 'Find likely duplicates, preview the impact, and merge with an audit trail and restore action.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-admin-page',
					'feature'     => 'duplicate_term_merge',
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-duplicates' ),
					'docs_url'    => 'https://wp-taxonomy-manager.com/docs/duplicate-terms-pro-add-on/',
				),
				array(
					'key'         => 'remote_sync',
					'name'        => __( 'Remote CSV Sync', 'taxonomy-csv-import-export' ),
					'description' => __( 'Schedule authenticated CSV imports and review recent runs.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-update',
					'feature'     => 'scheduled_remote_csv_sync',
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-remote-sync' ),
					'docs_url'    => 'https://wp-taxonomy-manager.com/docs/remote-csv-sync-pro-add-on/',
				),
				array(
					'key'                  => 'woocommerce',
					'name'                 => __( 'WooCommerce Brands & Swatches', 'taxonomy-csv-import-export' ),
					'description'          => __( 'Configure brand logos and product attribute colors or images in Term Fields.', 'taxonomy-csv-import-export' ),
					'icon'                 => 'dashicons-products',
					'feature'              => 'dynamic_term_meta',
					'requires_woocommerce' => true,
					'url'                  => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-term-fields' ),
					'docs_url'             => 'https://wp-taxonomy-manager.com/docs/woocommerce-brands-swatches-pro-add-on/',
				),
				array(
					'key'         => 'post_order',
					'name'        => __( 'Post Order', 'taxonomy-csv-import-export' ),
					'description' => __( 'Order the posts of a category with numbers, rename titles in place, and auto-fill the Order field in the editor. Drag and drop, quick sort and undo are Pro.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-sort',
					'feature'     => 'post_ordering',
					'free'        => true,
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-post-order' ),
					'docs_url'    => 'https://wp-taxonomy-manager.com/docs/post-order-complete-user-guide/',
				),
				array(
					'key'         => 'bulk_assign',
					'name'        => __( 'Bulk Assign', 'taxonomy-csv-import-export' ),
					'description' => __( 'Select many posts and add, remove or replace their categories, tags or custom terms in one step.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-tag',
					'feature'     => 'bulk_term_assign',
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-bulk-assign' ),
				),
				array(
					'key'         => 'quality_audit',
					'name'        => __( 'Quality Audit', 'taxonomy-csv-import-export' ),
					'description' => __( 'A read-only health check for each taxonomy: duplicate names, broken hierarchy, unused or oversized terms, and an inventory of saved term fields. Pro adds naming rules, required fields, a CSV report and a weekly email summary.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-yes-alt',
					'feature'     => 'quality_audit_rules',
					'free'        => true,
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-quality-audit' ),
				),
				array(
					'key'         => 'auto_links',
					'name'        => __( 'Auto Links & Term Cloud', 'taxonomy-csv-import-export' ),
					'description' => __( 'Automatically link words in posts to their category, tag or custom term, or to URLs you choose, and show terms as a cloud or list, or related posts, with a shortcode, block or widget. Content is never rewritten: links are added when a post is shown.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-admin-links',
					'feature'     => 'auto_links',
					'free'        => true,
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-auto-links' ),
				),
				array(
					'key'                  => 'mcp_abilities',
					'name'                 => __( 'MCP Abilities', 'taxonomy-csv-import-export' ),
					'description'          => __( 'Let AI agents such as Claude work with any post type or taxonomy on the site, including ones from other plugins or your theme, through the WordPress MCP Adapter. Reading is free; creating, updating and deleting is Pro.', 'taxonomy-csv-import-export' ),
					'icon'                 => 'dashicons-rest-api',
					'feature'              => 'mcp_abilities',
					'free'                 => true,
					'requires_mcp_adapter' => true,
					'docs_url'             => 'https://github.com/WordPress/mcp-adapter',
					'url'                  => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-mcp-abilities' ),
				),
				array(
					'key'         => 'site_compare',
					'name'        => __( 'Site Compare', 'taxonomy-csv-import-export' ),
					'description' => __( 'Compare the taxonomies of two sites (for example staging and production) with an exported file: missing, extra, renamed and moved terms. Read-only, no connection between the sites.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-randomize',
					'feature'     => 'site_compare',
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-site-compare' ),
				),
				array(
					'key'         => 'multilingual_qa',
					'name'        => __( 'Multilingual QA', 'taxonomy-csv-import-export' ),
					'description' => __( 'Check translated terms in WPML or Polylang: missing translations, terms with no language, mismatched parents. Read-only.', 'taxonomy-csv-import-export' ),
					'icon'        => 'dashicons-translation',
					'feature'     => 'multilingual_qa',
					'url'         => admin_url( 'admin.php?page=' . TAXOCSIE_PLUGIN_SLUG . '-multilingual-qa' ),
				),
			)
		);
		$addons = is_array( $addons ) ? $addons : array();
		// Add-ons that own a sidebar menu entry, so switching them on or off can add or remove it live.
		$menu_suffixes = array(
			'duplicate_terms' => '-duplicates',
			'remote_sync'     => '-remote-sync',
			'post_order'      => '-post-order',
			'bulk_assign'     => '-bulk-assign',
			'quality_audit'   => '-quality-audit',
			'auto_links'      => '-auto-links',
			'mcp_abilities'   => '-mcp-abilities',
			'site_compare'    => '-site-compare',
			'multilingual_qa' => '-multilingual-qa',
		);

		$has_premium = Freemius::can_use_premium_code();
		$access      = class_exists( 'TaxoCSIE\\Premium\\PremiumAccess' ) ? new \TaxoCSIE\Premium\PremiumAccess() : null;
		$upgrade_url = Freemius::get_upgrade_url();
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-addons-page">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Add-ons', 'taxonomy-csv-import-export' ),
					'description' => __( 'Turn on only what you use. The menu shows only those.', 'taxonomy-csv-import-export' ),
					'actions'     => static function () use ( $addons ): void {
						if ( empty( $addons ) ) {
							return;
						}
						?>
						<div class="taxocsie-addons-search" data-addon-search hidden>
							<label class="screen-reader-text" for="taxocsie-addon-search"><?php esc_html_e( 'Search add-ons', 'taxonomy-csv-import-export' ); ?></label>
							<input type="search" id="taxocsie-addon-search" placeholder="<?php esc_attr_e( 'Search add-ons', 'taxonomy-csv-import-export' ); ?>" autocomplete="off" aria-controls="taxocsie-addons-grid">
						</div>
						<?php
					},
				)
			);
			?>
			<?php if ( isset( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['updated'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Add-on setting saved.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php endif; ?>

			<section aria-labelledby="taxocsie-addons-title">
				<h2 id="taxocsie-addons-title" class="screen-reader-text"><?php esc_html_e( 'Add-on catalog', 'taxonomy-csv-import-export' ); ?></h2>
				<?php if ( empty( $addons ) ) : ?>
					<div class="taxocsie-ui-card taxocsie-ui-stack">
						<h3><?php esc_html_e( 'Add-ons are coming soon', 'taxonomy-csv-import-export' ); ?></h3>
						<p><?php esc_html_e( 'The catalog is ready and will be populated as add-ons become available.', 'taxonomy-csv-import-export' ); ?></p>
						<?php if ( ! $has_premium && '' !== $upgrade_url ) : ?>
							<div><a class="button button-primary" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a></div>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<div class="taxocsie-addons-grid" id="taxocsie-addons-grid">
						<?php foreach ( $addons as $addon ) : ?>
							<?php
							if ( ! is_array( $addon ) || empty( $addon['name'] ) ) {
								continue;
							}

							$name        = (string) $addon['name'];
							$description = isset( $addon['description'] ) ? (string) $addon['description'] : '';
							$icon        = isset( $addon['icon'] ) ? sanitize_html_class( $addon['icon'] ) : 'dashicons-admin-plugins';
							$addon_url   = isset( $addon['url'] ) ? esc_url( $addon['url'] ) : '';
							$docs_url    = isset( $addon['docs_url'] ) ? esc_url( $addon['docs_url'] ) : '';
							$addon_key   = isset( $addon['key'] ) ? sanitize_key( $addon['key'] ) : '';
							$toggleable  = AddonSettings::is_supported( $addon_key );
							$feature     = $toggleable ? AddonSettings::features()[ $addon_key ] : ( isset( $addon['feature'] ) ? sanitize_key( $addon['feature'] ) : '' );
							$unlocked    = $toggleable && AddonSettings::is_free( $addon_key ) ? true : ( $feature && $access ? $access->can_use_feature( $feature ) : $has_premium );
							$needs_woo   = ! empty( $addon['requires_woocommerce'] ) && ! class_exists( 'WooCommerce' );
							$needs_acf   = ! empty( $addon['requires_acf'] ) && ! AddonSettings::is_acf_available();
							$needs_mcp   = ! empty( $addon['requires_mcp_adapter'] ) && ! McpAbilities::is_ready();
							$unavailable = $needs_woo || $needs_acf || $needs_mcp;
							$enabled     = ( $toggleable ? AddonSettings::is_enabled( $addon_key ) : true ) && ! $unavailable;
							?>
							<article class="taxocsie-addon-card" data-addon-search-text="<?php echo esc_attr( $name . ' ' . $description ); ?>"<?php echo $toggleable ? ' data-addon-card="' . esc_attr( $addon_key ) . '" data-requires-woocommerce="' . ( $needs_woo ? '1' : '0' ) . '" data-requires-acf="' . ( $needs_acf ? '1' : '0' ) . '" data-requires-mcp="' . ( $needs_mcp ? '1' : '0' ) . '"' : ''; ?>>
								<div class="taxocsie-addon-card__header">
									<span class="taxocsie-addon-card__icon is-tile" data-tile="<?php echo esc_attr( '' !== $addon_key ? $addon_key : 'default' ); ?>">
										<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
									</span>
								<?php if ( $toggleable && $unlocked ) : ?>
									<div class="taxocsie-addon-card__status">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-addon-toggle-form data-addon-name="<?php echo esc_attr( $name ); ?>"<?php echo isset( $menu_suffixes[ $addon_key ] ) ? ' data-menu-slug="' . esc_attr( TAXOCSIE_PLUGIN_SLUG . $menu_suffixes[ $addon_key ] ) . '" data-menu-url="' . esc_url( $addon_url ) . '"' . ( 'auto_links' === $addon_key ? ' data-menu-reload="1"' : '' ) : ''; ?>>
											<input type="hidden" name="action" value="taxocsie_toggle_addon">
											<input type="hidden" name="addon" value="<?php echo esc_attr( $addon_key ); ?>">
											<input type="hidden" name="enabled" value="<?php echo $enabled ? '0' : '1'; ?>">
											<?php wp_nonce_field( 'taxocsie_toggle_addon_' . $addon_key ); ?>
											<button type="submit" class="taxocsie-addon-toggle<?php echo $enabled ? ' is-on' : ''; ?>" aria-pressed="<?php echo $enabled ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $needs_woo ? __( 'Activate WooCommerce to turn on this add-on', 'taxonomy-csv-import-export' ) : ( $needs_acf ? __( 'Activate Advanced Custom Fields to turn on this add-on', 'taxonomy-csv-import-export' ) : ( $needs_mcp ? __( 'Activate the WordPress MCP Adapter to turn on this add-on', 'taxonomy-csv-import-export' ) : sprintf( $enabled ? /* translators: %s: add-on name. */ __( 'Turn off %s', 'taxonomy-csv-import-export' ) : /* translators: %s: add-on name. */ __( 'Turn on %s', 'taxonomy-csv-import-export' ), $name ) ) ) ); ?>" <?php disabled( $unavailable ); ?>><?php echo esc_html( $enabled ? __( 'On', 'taxonomy-csv-import-export' ) : __( 'Off', 'taxonomy-csv-import-export' ) ); ?></button>
										</form>
										<span class="taxocsie-addon-feedback tw-text-xs" role="status" aria-live="polite" data-addon-feedback></span>
									</div>
								<?php else : ?>
									<span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span>
								<?php endif; ?>
								</div>
								<div class="taxocsie-addon-card__body">
									<div class="taxocsie-addon-card__title">
										<h3><?php echo esc_html( $name ); ?></h3>
										<?php if ( '' !== $docs_url ) : ?>
											<a class="taxocsie-addon-card__link" href="<?php echo esc_url( $docs_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: add-on name. */ __( 'Read documentation for %s', 'taxonomy-csv-import-export' ), $name ) ); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
										<?php elseif ( ! $unlocked && '' !== $upgrade_url ) : ?>
											<a class="taxocsie-addon-card__link" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: add-on name. */ __( 'Upgrade to use %s', 'taxonomy-csv-import-export' ), $name ) ); ?>"><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
										<?php elseif ( '' !== $addon_url ) : ?>
											<a class="taxocsie-addon-card__link" <?php echo $toggleable ? 'data-addon-open ' : ''; ?>href="<?php echo esc_url( $addon_url ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: add-on name. */ __( 'Open %s', 'taxonomy-csv-import-export' ), $name ) ); ?>"<?php echo $toggleable && ( ! $enabled || $unavailable ) ? ' hidden' : ''; ?>><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
										<?php endif; ?>
									</div>
									<?php if ( '' !== $description ) : ?>
										<p><?php echo esc_html( $description ); ?></p>
									<?php endif; ?>
								</div>
								<?php if ( $toggleable && $unlocked ) : ?>
									<div class="taxocsie-addon-card__footer">
										<?php if ( '' !== $docs_url && '' !== $addon_url ) : ?>
											<a class="taxocsie-addon-card__tool-link" data-addon-open href="<?php echo esc_url( $addon_url ); ?>"<?php echo ! $enabled || $unavailable ? ' hidden' : ''; ?>><?php esc_html_e( 'Open tool', 'taxonomy-csv-import-export' ); ?></a>
										<?php endif; ?>
										<span class="taxocsie-addon-card__hint" data-addon-off<?php echo $enabled || $unavailable ? ' hidden' : ''; ?>><?php esc_html_e( 'Turn on to open this add-on', 'taxonomy-csv-import-export' ); ?></span>
										<span class="taxocsie-addon-card__hint taxocsie-addon-card__hint--warning" data-addon-needs-woo<?php echo ! $needs_woo ? ' hidden' : ''; ?>><?php esc_html_e( 'Activate WooCommerce to use this add-on', 'taxonomy-csv-import-export' ); ?></span>
										<span class="taxocsie-addon-card__hint taxocsie-addon-card__hint--warning" data-addon-needs-acf<?php echo ! $needs_acf ? ' hidden' : ''; ?>><?php esc_html_e( 'Activate Advanced Custom Fields to use this add-on', 'taxonomy-csv-import-export' ); ?></span>
											<span class="taxocsie-addon-card__hint taxocsie-addon-card__hint--warning" data-addon-needs-mcp<?php echo ! $needs_mcp ? ' hidden' : ''; ?>><?php esc_html_e( 'Install and activate the WordPress MCP Adapter plugin to use this add-on', 'taxonomy-csv-import-export' ); ?></span>
									</div>
								<?php endif; ?>
							</article>
						<?php endforeach; ?>
					</div>
					<p class="screen-reader-text" role="status" aria-live="polite" data-addon-search-status></p>
					<div class="taxocsie-ui-card taxocsie-ui-stack" data-addon-search-empty hidden>
						<p><strong><?php esc_html_e( 'No add-ons match your search', 'taxonomy-csv-import-export' ); ?></strong></p>
						<p><?php esc_html_e( 'Try a different word, such as a feature or plugin name.', 'taxonomy-csv-import-export' ); ?></p>
						<div><button type="button" class="button" data-addon-search-clear><?php esc_html_e( 'Clear search', 'taxonomy-csv-import-export' ); ?></button></div>
					</div>
					<?php if ( '' !== $upgrade_url ) : ?>
						<p class="taxocsie-addons-note">
							<?php esc_html_e( 'Add-ons are part of WP Taxonomy Manager Pro. There is no separate plugin to install.', 'taxonomy-csv-import-export' ); ?>
							<a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View Pro features', 'taxonomy-csv-import-export' ); ?></a>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<?php $this->render_studio_plugins(); ?>
		</div>
		<?php
	}

	/**
	 * Plugins published by Auvrenth Studio, shown as a section on the Add-ons page.
	 *
	 * Installed state is detected by each plugin's text domain, so it works
	 * regardless of the folder name the plugin was installed under.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function get_studio_plugins(): array {
		$plugins = array(
			array(
				'slug'        => 'auvrenth-health-monitor',
				'text_domain' => 'auvrenth-health-monitor',
				'name'        => __( 'Auvrenth Health Monitor', 'taxonomy-csv-import-export' ),
				'description' => __( 'Read-only site health diagnostics, history and secure agency monitoring.', 'taxonomy-csv-import-export' ),
				'icon'        => 'dashicons-heart',
				'image'       => 'health-monitor.svg',
			),
			array(
				'slug'        => 'auvrenth-text-to-speech-reader',
				'text_domain' => 'auvrenth-text-to-speech-reader',
				'name'        => __( 'Auvrenth Text-to-Speech Reader', 'taxonomy-csv-import-export' ),
				'description' => __( 'Add a listen button to posts so visitors can hear them read aloud. No API key needed.', 'taxonomy-csv-import-export' ),
				'icon'        => 'dashicons-controls-volumeon',
				'image'       => 'text-to-speech-reader.svg',
			),
			array(
				'slug'        => 'auvrenth-cod-profit-return-tracker',
				'text_domain' => 'auvrenth-cprt',
				'name'        => __( 'Auvrenth COD Profit & Return Tracker', 'taxonomy-csv-import-export' ),
				'description' => __( 'See the real net profit of every WooCommerce COD order after product cost, courier charge, fees and returns.', 'taxonomy-csv-import-export' ),
				'icon'        => 'dashicons-chart-line',
				'image'       => 'cod-profit-return-tracker.svg',
			),
			array(
				'slug'        => 'auvrenth-linkwise',
				'text_domain' => 'auvrenth-linkwise',
				'name'        => __( 'Auvrenth Linkwise', 'taxonomy-csv-import-export' ),
				'description' => __( 'Find and fix broken links, add internal links automatically, and compress images to WebP or AVIF on upload or in bulk. No API key needed.', 'taxonomy-csv-import-export' ),
				'icon'        => 'dashicons-format-image',
				'image'       => 'linkwise.svg',
			),
		);

		/**
		 * Filters the Auvrenth Studio plugins listed on the Add-ons page.
		 *
		 * `image` is a file in assets/images/studio/ with the product's own icon;
		 * `icon` is the Dashicon used when there is no image.
		 *
		 * @param array $plugins Plugin definitions (slug, text_domain, name, description, icon, image).
		 */
		$plugins = apply_filters( 'taxocsie_studio_plugins', $plugins );

		return is_array( $plugins ) ? $plugins : array();
	}

	/**
	 * Render the "More from Auvrenth Studio" section.
	 */
	private function render_studio_plugins(): void {
		$plugins = $this->get_studio_plugins();
		if ( empty( $plugins ) ) {
			return;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Map text domain => plugin file for everything already on the site.
		$installed = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( ! empty( $data['TextDomain'] ) ) {
				$installed[ $data['TextDomain'] ] = $file;
			}
		}

		$can_install  = current_user_can( 'install_plugins' );
		$can_activate = current_user_can( 'activate_plugins' );
		?>
		<section aria-labelledby="taxocsie-studio-title">
			<div class="taxocsie-addons-intro">
				<h2 id="taxocsie-studio-title"><?php esc_html_e( 'More from Auvrenth Studio', 'taxonomy-csv-import-export' ); ?></h2>
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'Separate plugins by the same team. Install only what you need.', 'taxonomy-csv-import-export' ); ?></p>
			</div>
			<div class="taxocsie-addons-grid">
				<?php foreach ( $plugins as $plugin ) : ?>
					<?php
					if ( ! is_array( $plugin ) || empty( $plugin['name'] ) || empty( $plugin['slug'] ) ) {
						continue;
					}

					$slug        = sanitize_key( $plugin['slug'] );
					$domain      = isset( $plugin['text_domain'] ) ? (string) $plugin['text_domain'] : $slug;
					$icon        = isset( $plugin['icon'] ) ? sanitize_html_class( $plugin['icon'] ) : 'dashicons-admin-plugins';
					$image       = isset( $plugin['image'] ) && is_string( $plugin['image'] ) ? sanitize_file_name( $plugin['image'] ) : '';
					$image_url   = '' !== $image && is_readable( TAXOCSIE_ASSETS_DIR_PATH . '/images/studio/' . $image ) ? TAXOCSIE_ASSETS_URI . '/images/studio/' . $image : '';
					$plugin_file = $installed[ $domain ] ?? '';
					$is_active   = '' !== $plugin_file && is_plugin_active( $plugin_file );
					$action_url  = '';
					$action_text = '';

					if ( '' !== $plugin_file && ! $is_active && $can_activate ) {
						$action_url  = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_file ) ), 'activate-plugin_' . $plugin_file );
						$action_text = __( 'Activate', 'taxonomy-csv-import-export' );
					} elseif ( '' === $plugin_file && $can_install ) {
						$action_url  = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . $slug ), 'install-plugin_' . $slug );
						$action_text = __( 'Install', 'taxonomy-csv-import-export' );
					}
					?>
					<article class="taxocsie-addon-card">
						<div class="taxocsie-addon-card__header">
							<?php if ( '' !== $image_url ) : ?>
								<span class="taxocsie-addon-card__icon has-image">
									<img src="<?php echo esc_url( $image_url ); ?>" alt="" width="44" height="44" loading="lazy" decoding="async">
								</span>
							<?php else : ?>
								<span class="taxocsie-addon-card__icon">
									<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
								</span>
							<?php endif; ?>
							<?php if ( '' !== $plugin_file ) : ?>
								<span class="taxocsie-ui-pill<?php echo $is_active ? ' is-ok' : ''; ?>"><?php echo esc_html( $is_active ? __( 'Active', 'taxonomy-csv-import-export' ) : __( 'Installed', 'taxonomy-csv-import-export' ) ); ?></span>
							<?php endif; ?>
						</div>
						<div class="taxocsie-addon-card__body">
							<div class="taxocsie-addon-card__title">
								<h3><?php echo esc_html( $plugin['name'] ); ?></h3>
							</div>
							<?php if ( ! empty( $plugin['description'] ) ) : ?>
								<p><?php echo esc_html( $plugin['description'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( '' !== $action_url ) : ?>
							<div class="taxocsie-addon-card__footer">
								<a class="button" href="<?php echo esc_url( $action_url ); ?>"><?php echo esc_html( $action_text ); ?></a>
							</div>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/* -------------------------------------------------------
		Create Term
	------------------------------------------------------- */
	public function get_taxocsie_create_term_function() {
		$taxonomies            = get_taxonomies( array( 'public' => true ), 'objects' );
		$first_taxonomy        = ! empty( $taxonomies ) ? reset( $taxonomies ) : null;
		$term_images_available = class_exists( 'TaxoCSIE\\Premium\\TermImageManager' )
			&& \TaxoCSIE\Premium\TermImageManager::is_available();
		$upgrade_url           = Freemius::get_upgrade_url();
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-create-page">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Create Term', 'taxonomy-csv-import-export' ),
					'description' => __( 'Add one category, tag or custom term.', 'taxonomy-csv-import-export' ),
				)
			);
			?>
			<div class="taxocsie-create-shell">


			<div class="taxocsie-create-workspace" data-taxonomy="<?php echo $first_taxonomy ? esc_attr( $first_taxonomy->name ) : ''; ?>">
				<aside class="taxocsie-create-selector" aria-labelledby="taxocsie-taxonomy-heading">
					<div class="taxocsie-create-section-header">
						<span class="taxocsie-create-step">1</span>
						<div>
							<h2 id="taxocsie-taxonomy-heading"><?php esc_html_e( 'Choose a taxonomy', 'taxonomy-csv-import-export' ); ?></h2>
							<p><?php esc_html_e( 'Select where your new term belongs.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</div>

					<div class="taxocsie-taxonomy-list" role="listbox" aria-label="<?php esc_attr_e( 'Available taxonomies', 'taxonomy-csv-import-export' ); ?>">
						<?php
						foreach ( $taxonomies as $taxonomy ) :
							$is_selected   = $first_taxonomy && $taxonomy->name === $first_taxonomy->name;
							$taxonomy_icon = $taxonomy->hierarchical ? 'dashicons-category' : 'dashicons-filter';

							if ( 'post_tag' === $taxonomy->name ) {
								$taxonomy_icon = 'dashicons-tag';
							} elseif ( 'post_format' === $taxonomy->name ) {
								$taxonomy_icon = 'dashicons-admin-appearance';
							}
							?>
							<button type="button" class="taxocsie-taxonomy-choice<?php echo $is_selected ? ' is-selected' : ''; ?>" data-taxonomy="<?php echo esc_attr( $taxonomy->name ); ?>" data-label="<?php echo esc_attr( $taxonomy->label ); ?>" role="option" aria-selected="<?php echo $is_selected ? 'true' : 'false'; ?>">
								<span class="taxocsie-taxonomy-choice__icon dashicons <?php echo esc_attr( $taxonomy_icon ); ?>" aria-hidden="true"></span>
								<span class="taxocsie-taxonomy-choice__content">
									<strong><?php echo esc_html( $taxonomy->label ); ?></strong>
									<code><?php echo esc_html( $taxonomy->name ); ?></code>
								</span>
								<span class="taxocsie-taxonomy-choice__check dashicons dashicons-yes-alt" aria-hidden="true"></span>
							</button>
						<?php endforeach; ?>
						<?php if ( empty( $taxonomies ) ) : ?>
							<p class="taxocsie-create-empty"><?php esc_html_e( 'No public taxonomies are available.', 'taxonomy-csv-import-export' ); ?></p>
						<?php endif; ?>
					</div>
				</aside>

				<section class="taxocsie-create-form" aria-labelledby="taxocsie-term-heading">
					<div class="taxocsie-create-section-header taxocsie-create-section-header--form">
						<span class="taxocsie-create-step">2</span>
						<div>
							<h2 id="taxocsie-term-heading"><?php esc_html_e( 'Create your term', 'taxonomy-csv-import-export' ); ?></h2>
							<p><?php esc_html_e( 'Adding to', 'taxonomy-csv-import-export' ); ?> <strong class="taxocsie-selected-taxonomy"><?php echo $first_taxonomy ? esc_html( $first_taxonomy->label ) : esc_html__( 'No taxonomy selected', 'taxonomy-csv-import-export' ); ?></strong></p>
						</div>
					</div>

					<div class="taxocsie-create-form__body">
						<div class="taxocsie-panel__field">
							<label class="taxocsie-panel__field-label" for="taxocsie-term-title"><?php esc_html_e( 'Term name', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-required">*</span></label>
							<input id="taxocsie-term-title" class="taxocsie-panel__input taxocsie-row-title" type="text" placeholder="<?php esc_attr_e( 'e.g. Product updates', 'taxonomy-csv-import-export' ); ?>" autocomplete="off">
							<span class="taxocsie-field-hint"><?php esc_html_e( 'Use a clear, concise name. WordPress will generate the slug.', 'taxonomy-csv-import-export' ); ?></span>
						</div>

						<div class="taxocsie-panel__field">
							<label class="taxocsie-panel__field-label" for="taxocsie-term-description"><?php esc_html_e( 'Description', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-optional"><?php esc_html_e( 'Optional', 'taxonomy-csv-import-export' ); ?></span></label>
							<textarea id="taxocsie-term-description" class="taxocsie-panel__textarea taxocsie-row-desc" rows="5" placeholder="<?php esc_attr_e( 'Explain what this term is used for...', 'taxonomy-csv-import-export' ); ?>"></textarea>
						</div>

						<div class="taxocsie-panel__field">
							<label class="taxocsie-panel__field-label" for="taxocsie-term-link"><?php esc_html_e( 'Custom link', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-optional"><?php esc_html_e( 'Optional', 'taxonomy-csv-import-export' ); ?></span></label>
							<div class="taxocsie-create-url-field">
								<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
								<input id="taxocsie-term-link" class="taxocsie-panel__input taxocsie-row-custom-link" type="url" inputmode="url" placeholder="https://example.com/page">
							</div>
							<span class="taxocsie-field-hint"><?php esc_html_e( 'Send visitors to a specific URL when they open this term.', 'taxonomy-csv-import-export' ); ?></span>
						</div>

						<div class="taxocsie-panel__field taxocsie-create-image-field">
							<div class="taxocsie-create-image-field__heading"><span class="taxocsie-panel__field-label"><?php esc_html_e( 'Term image', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-optional"><?php esc_html_e( 'Optional', 'taxonomy-csv-import-export' ); ?></span></span><span class="taxocsie-create-image-field__pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span></div>
							<?php if ( $term_images_available ) : ?>
								<div class="taxocsie-term-image-field">
									<input type="hidden" name="taxocsie_term_image_id" value="" class="taxocsie-create-image-id">
									<div class="taxocsie-term-image-preview" hidden></div>
									<div class="taxocsie-term-image-actions"><button type="button" class="button taxocsie-select-term-image"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><path d="m3 17 5-5 4 4 3-3 6 6"></path></svg><?php esc_html_e( 'Choose image', 'taxonomy-csv-import-export' ); ?></button><button type="button" class="button taxocsie-remove-term-image taxocsie-create-image-remove" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"></path></svg><?php esc_html_e( 'Remove image', 'taxonomy-csv-import-export' ); ?></button></div>
								</div>
								<span class="taxocsie-field-hint"><?php esc_html_e( 'Choose or upload an image from the WordPress Media Library.', 'taxonomy-csv-import-export' ); ?></span>
							<?php else : ?>
								<div class="taxocsie-create-image-field__locked"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span><?php esc_html_e( 'Add an image to this term with Pro.', 'taxonomy-csv-import-export' ); ?></span>
									<?php if ( $upgrade_url ) : ?>
										<a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Unlock Pro', 'taxonomy-csv-import-export' ); ?></a>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>

					<div class="taxocsie-create-form__footer">
						<div class="taxocsie-row-feedback" role="status" aria-live="polite" style="display:none;"></div>
						<button type="button" class="button button-primary taxocsie-panel__btn-submit taxocsie-row-create-btn" <?php disabled( empty( $taxonomies ) ); ?>>
							<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
							<?php esc_html_e( 'Create term', 'taxonomy-csv-import-export' ); ?>
						</button>
					</div>
				</section>
			</div>
			</div>

		</div>
		<?php
	}

	/* -------------------------------------------------------
		Register Taxonomy
	------------------------------------------------------- */
	public function get_taxocsie_register_taxonomy_function() {
		$post_types       = get_post_types( array( 'public' => true ), 'objects' );
		$saved_taxonomies = TaxonomyCreator::get_saved();
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-register-page">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Register Taxonomy', 'taxonomy-csv-import-export' ),
					'description' => __( 'Creates a new group such as Genres. For a normal category, use Create Term instead.', 'taxonomy-csv-import-export' ),
				)
			);
			?>

			<div class="taxocsie-ui-card taxocsie-register-list" id="taxocsie-reg-panel"<?php echo $saved_taxonomies ? '' : ' hidden'; ?>>
				<div class="taxocsie-register-list__header">
					<div>
						<h2><?php esc_html_e( 'Registered taxonomies', 'taxonomy-csv-import-export' ); ?></h2>
						<p><?php esc_html_e( 'Custom taxonomies currently managed by this plugin.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
					<div class="taxocsie-register-list__actions">
						<button type="button" class="button taxocsie-delete-selected" id="taxocsie-delete-selected" disabled>
							<span class="dashicons dashicons-trash" aria-hidden="true"></span>
							<span><?php esc_html_e( 'Delete selected', 'taxonomy-csv-import-export' ); ?></span>
							<span class="taxocsie-delete-selected__count" id="taxocsie-selected-count">0</span>
						</button>
						<button type="button" class="button button-primary taxocsie-new-taxonomy" id="taxocsie-new-taxonomy" aria-controls="taxocsie-register-card" aria-expanded="false">
							<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
							<?php esc_html_e( 'New taxonomy', 'taxonomy-csv-import-export' ); ?>
						</button>
					</div>
				</div>
				<div class="taxocsie-table-controls" aria-label="<?php esc_attr_e( 'Taxonomy table controls', 'taxonomy-csv-import-export' ); ?>">
					<div class="taxocsie-table-total-wrap">
						<span class="dashicons dashicons-list-view" aria-hidden="true"></span>
						<strong id="taxocsie-table-total"><?php echo esc_html( count( $saved_taxonomies ) ); ?></strong>
						<span><?php esc_html_e( 'total', 'taxonomy-csv-import-export' ); ?></span>
					</div>
					<div class="taxocsie-table-pagination">
						<label for="taxocsie-per-page"><?php esc_html_e( 'Rows per page', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-per-page" class="taxocsie-table-per-page">
							<option value="5">5</option>
							<option value="10" selected>10</option>
							<option value="20">20</option>
							<option value="50">50</option>
						</select>
						<span class="taxocsie-page-status"><span id="taxocsie-current-page">1</span> <?php esc_html_e( 'of', 'taxonomy-csv-import-export' ); ?> <span id="taxocsie-total-pages">1</span></span>
						<div class="taxocsie-pagination-buttons">
							<button type="button" id="taxocsie-page-prev" aria-label="<?php esc_attr_e( 'Previous page', 'taxonomy-csv-import-export' ); ?>" disabled>
								<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
							</button>
							<button type="button" id="taxocsie-page-next" aria-label="<?php esc_attr_e( 'Next page', 'taxonomy-csv-import-export' ); ?>" disabled>
								<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
							</button>
						</div>
					</div>
				</div>
				<div class="taxocsie-panel__tablewrap taxocsie-panel__tablewrap--flush">
					<table class="widefat striped taxocsie-panel__table" id="taxocsie-reg-table">
						<thead>
							<tr>
								<th class="taxocsie-select-column"><input type="checkbox" id="taxocsie-select-all" aria-label="<?php esc_attr_e( 'Select all registered taxonomies', 'taxonomy-csv-import-export' ); ?>" <?php disabled( empty( $saved_taxonomies ) ); ?>></th>
								<th class="taxocsie-sortable-column" data-sort-column="0" aria-sort="none"><button type="button"><?php esc_html_e( 'Label', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-sort" aria-hidden="true"></span></button></th>
								<th class="taxocsie-sortable-column" data-sort-column="1" aria-sort="none"><button type="button"><?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-sort" aria-hidden="true"></span></button></th>
								<th class="taxocsie-sortable-column" data-sort-column="2" aria-sort="none"><button type="button"><?php esc_html_e( 'Type', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-sort" aria-hidden="true"></span></button></th>
								<th class="taxocsie-sortable-column" data-sort-column="3" aria-sort="none"><button type="button"><?php esc_html_e( 'Post Types', 'taxonomy-csv-import-export' ); ?><span class="dashicons dashicons-sort" aria-hidden="true"></span></button></th>
								<th><?php esc_html_e( 'Actions', 'taxonomy-csv-import-export' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $saved_taxonomies ) ) : ?>
								<tr class="taxocsie-empty-taxonomies">
									<td colspan="6">
										<div class="taxocsie-empty-taxonomies__content">
											<span class="taxocsie-empty-taxonomies__icon dashicons dashicons-category" aria-hidden="true"></span>
											<div>
												<strong><?php esc_html_e( 'No custom taxonomies yet', 'taxonomy-csv-import-export' ); ?></strong>
												<span><?php esc_html_e( 'Create your first taxonomy to organize content with custom tags or categories.', 'taxonomy-csv-import-export' ); ?></span>
											</div>
										</div>
									</td>
								</tr>
							<?php endif; ?>
							<?php foreach ( $saved_taxonomies as $slug => $tax ) : ?>
								<tr data-slug="<?php echo esc_attr( $slug ); ?>">
									<td class="taxocsie-select-column"><input type="checkbox" class="taxocsie-select-taxonomy" value="<?php echo esc_attr( $slug ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: term or taxonomy name. */ __( 'Select %s', 'taxonomy-csv-import-export' ), $tax['label'] ) ); ?>"></td>
									<td><strong class="taxocsie-taxonomy-label"><?php echo esc_html( $tax['label'] ); ?></strong></td>
									<td><code><?php echo esc_html( $slug ); ?></code></td>
									<td><span class="taxocsie-taxonomy-type-badge"><?php echo ! empty( $tax['hierarchical'] ) ? esc_html__( 'Categories', 'taxonomy-csv-import-export' ) : esc_html__( 'Tags', 'taxonomy-csv-import-export' ); ?></span></td>
									<td><span class="taxocsie-post-types-value"><?php echo esc_html( implode( ', ', $tax['post_types'] ) ); ?></span></td>
									<td>
										<div class="taxocsie-row-actions">
											<button type="button" class="taxocsie-row-actions__toggle" aria-haspopup="menu" aria-expanded="false">
												<span class="taxocsie-row-actions__dots" aria-hidden="true"></span>
												<span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %s: taxonomy name. */ __( 'Open actions for %s', 'taxonomy-csv-import-export' ), $tax['label'] ) ); ?></span>
											</button>
											<div class="taxocsie-row-actions__menu" role="menu" hidden>
												<button
													type="button"
													class="taxocsie-edit-taxonomy"
													role="menuitem"
													data-slug="<?php echo esc_attr( $slug ); ?>"
													data-label="<?php echo esc_attr( $tax['label'] ); ?>"
													data-singular="<?php echo esc_attr( $tax['singular_label'] ?? $tax['label'] ); ?>"
													data-description="<?php echo esc_attr( $tax['description'] ?? '' ); ?>"
													data-hierarchical="<?php echo ! empty( $tax['hierarchical'] ) ? '1' : '0'; ?>"
													data-post-types="<?php echo esc_attr( wp_json_encode( $tax['post_types'] ) ); ?>"
												>
													<span class="dashicons dashicons-edit" aria-hidden="true"></span>
													<?php esc_html_e( 'Edit', 'taxonomy-csv-import-export' ); ?>
												</button>
												<button type="button" class="taxocsie-delete-taxonomy" role="menuitem" data-slug="<?php echo esc_attr( $slug ); ?>">
													<span class="dashicons dashicons-trash" aria-hidden="true"></span>
													<?php esc_html_e( 'Delete', 'taxonomy-csv-import-export' ); ?>
												</button>
											</div>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="taxocsie-reg" id="taxocsie-register-card"<?php echo $saved_taxonomies ? ' hidden' : ''; ?>>
				<div class="taxocsie-reg__intro">
					<h2 id="taxocsie-register-form-title"><?php esc_html_e( 'New taxonomy', 'taxonomy-csv-import-export' ); ?></h2>
					<p id="taxocsie-register-form-description"><?php esc_html_e( 'Define its labels, structure, and where it should appear.', 'taxonomy-csv-import-export' ); ?></p>
				</div>

				<div class="taxocsie-reg__columns" id="taxocsie-reg-form">
					<div class="taxocsie-reg__main">
						<section class="taxocsie-ui-card" aria-labelledby="taxocsie-reg-name-title">
							<h3 id="taxocsie-reg-name-title"><?php esc_html_e( '1. Name it', 'taxonomy-csv-import-export' ); ?></h3>
							<div class="taxocsie-ui-field">
								<label for="reg-label"><?php esc_html_e( 'Plural name (required)', 'taxonomy-csv-import-export' ); ?></label>
								<input type="text" id="reg-label" required placeholder="<?php esc_attr_e( 'e.g. Genres', 'taxonomy-csv-import-export' ); ?>">
							</div>
							<details class="taxocsie-reg__more" id="taxocsie-reg-more">
								<summary><span><?php esc_html_e( 'Singular name and slug fill in automatically.', 'taxonomy-csv-import-export' ); ?></span> <strong><?php esc_html_e( 'Edit slug and more', 'taxonomy-csv-import-export' ); ?></strong></summary>
								<div class="taxocsie-reg__pair">
									<div class="taxocsie-ui-field">
										<label for="reg-singular"><?php esc_html_e( 'Singular name', 'taxonomy-csv-import-export' ); ?></label>
										<input type="text" id="reg-singular" placeholder="<?php esc_attr_e( 'e.g. Genre', 'taxonomy-csv-import-export' ); ?>">
									</div>
									<div class="taxocsie-ui-field">
										<label for="reg-slug"><?php esc_html_e( 'Slug', 'taxonomy-csv-import-export' ); ?></label>
										<input type="text" id="reg-slug" aria-describedby="taxocsie-reg-slug-hint" placeholder="<?php esc_attr_e( 'e.g. genre', 'taxonomy-csv-import-export' ); ?>">
										<p class="taxocsie-ui-hint" id="taxocsie-reg-slug-hint"><?php esc_html_e( 'Lowercase letters, numbers, hyphens and underscores.', 'taxonomy-csv-import-export' ); ?></p>
									</div>
								</div>
								<div class="taxocsie-ui-field">
									<label for="reg-description"><?php esc_html_e( 'Description (optional)', 'taxonomy-csv-import-export' ); ?></label>
									<textarea id="reg-description" rows="3" placeholder="<?php esc_attr_e( 'Describe what this taxonomy is used for…', 'taxonomy-csv-import-export' ); ?>"></textarea>
								</div>
							</details>
						</section>

						<section class="taxocsie-ui-card" aria-labelledby="taxocsie-taxonomy-type-label">
							<h3 id="taxocsie-taxonomy-type-label"><?php esc_html_e( '2. How are terms organized?', 'taxonomy-csv-import-export' ); ?></h3>
							<div class="taxocsie-reg__types" role="radiogroup" aria-labelledby="taxocsie-taxonomy-type-label">
								<label class="taxocsie-ui-choice">
									<input type="radio" name="reg-type" value="0" checked>
									<strong><?php esc_html_e( 'Tags', 'taxonomy-csv-import-export' ); ?></strong>
									<span><?php esc_html_e( 'Flat list', 'taxonomy-csv-import-export' ); ?></span>
								</label>
								<label class="taxocsie-ui-choice">
									<input type="radio" name="reg-type" value="1">
									<strong><?php esc_html_e( 'Categories', 'taxonomy-csv-import-export' ); ?></strong>
									<span><?php esc_html_e( 'Parent and child', 'taxonomy-csv-import-export' ); ?></span>
								</label>
							</div>
						</section>

						<section class="taxocsie-ui-card" aria-labelledby="taxocsie-post-types-label">
							<div class="taxocsie-reg__head">
								<h3 id="taxocsie-post-types-label"><?php esc_html_e( '3. Where should it appear?', 'taxonomy-csv-import-export' ); ?></h3>
								<input type="search" id="taxocsie-reg-type-search" aria-label="<?php esc_attr_e( 'Search post types', 'taxonomy-csv-import-export' ); ?>" placeholder="<?php esc_attr_e( 'Search post types', 'taxonomy-csv-import-export' ); ?>">
							</div>
							<?php foreach ( self::group_post_types( $post_types ) as $group_label => $group_types ) : ?>
								<fieldset class="taxocsie-reg__group">
									<legend><?php echo esc_html( $group_label ); ?></legend>
									<div class="taxocsie-ui-chips">
										<?php foreach ( $group_types as $pt ) : ?>
											<label class="taxocsie-ui-chip" title="<?php echo esc_attr( $pt->name ); ?>">
												<input type="checkbox" class="reg-post-type" value="<?php echo esc_attr( $pt->name ); ?>">
												<span><?php echo esc_html( $pt->label ); ?></span>
											</label>
										<?php endforeach; ?>
									</div>
								</fieldset>
							<?php endforeach; ?>
							<p class="taxocsie-ui-hint" id="taxocsie-reg-no-types" role="status" hidden><?php esc_html_e( 'No post types match your search.', 'taxonomy-csv-import-export' ); ?></p>
						</section>
					</div>

					<aside class="taxocsie-ui-card taxocsie-reg__preview" aria-labelledby="taxocsie-reg-preview-title">
						<h3 id="taxocsie-reg-preview-title"><?php esc_html_e( 'Preview', 'taxonomy-csv-import-export' ); ?></h3>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'How it shows in the edit screen', 'taxonomy-csv-import-export' ); ?></p>
						<div class="taxocsie-reg__box">
							<strong data-reg-preview="label"><?php esc_html_e( 'Genres', 'taxonomy-csv-import-export' ); ?></strong>
							<div class="taxocsie-reg__sample-tags" data-reg-preview="tags"><span><?php esc_html_e( 'tag one', 'taxonomy-csv-import-export' ); ?></span><span><?php esc_html_e( 'tag two', 'taxonomy-csv-import-export' ); ?></span></div>
							<ul class="taxocsie-reg__sample-tree" data-reg-preview="tree" hidden><li><?php esc_html_e( 'Parent', 'taxonomy-csv-import-export' ); ?><ul><li><?php esc_html_e( 'Child', 'taxonomy-csv-import-export' ); ?></li></ul></li></ul>
							<span class="taxocsie-reg__add" data-reg-preview="add"></span>
						</div>
						<p><?php esc_html_e( 'Slug:', 'taxonomy-csv-import-export' ); ?> <strong data-reg-preview="slug">—</strong></p>
						<p><?php esc_html_e( 'Appears on:', 'taxonomy-csv-import-export' ); ?> <strong data-reg-preview="types"><?php esc_html_e( 'nothing selected', 'taxonomy-csv-import-export' ); ?></strong></p>
					</aside>
				</div>

				<div class="taxocsie-ui-bar">
					<div class="taxocsie-ui-bar__note">
						<span id="taxocsie-reg-status" role="status" aria-live="polite"></span>
						<div id="taxocsie-reg-feedback" class="taxocsie-reg-feedback" role="alert" style="display:none;"></div>
					</div>
					<button type="button" id="taxocsie-reg-cancel" class="button"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" id="taxocsie-reg-submit" class="button button-primary"><span id="taxocsie-reg-submit-label"><?php esc_html_e( 'Register Taxonomy', 'taxonomy-csv-import-export' ); ?></span></button>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * Post types grouped by where they come from, for the Register Taxonomy form.
	 *
	 * @param array<string,\WP_Post_Type> $post_types Public post types.
	 * @return array<string,array<int,\WP_Post_Type>> Group label => post types; empty groups are left out.
	 */
	private static function group_post_types( array $post_types ): array {
		$groups = array(
			__( 'WordPress', 'taxonomy-csv-import-export' ) => array(),
			__( 'Store', 'taxonomy-csv-import-export' )   => array(),
			__( 'Academy', 'taxonomy-csv-import-export' ) => array(),
			__( 'Other', 'taxonomy-csv-import-export' )   => array(),
		);
		$labels = array_keys( $groups );
		foreach ( $post_types as $post_type ) {
			if ( $post_type->_builtin ) {
				$groups[ $labels[0] ][] = $post_type;
			} elseif ( 'product' === $post_type->name ) {
				$groups[ $labels[1] ][] = $post_type;
			} elseif ( 0 === strpos( $post_type->name, 'academy' ) ) {
				$groups[ $labels[2] ][] = $post_type;
			} else {
				$groups[ $labels[3] ][] = $post_type;
			}
		}
		return array_filter( $groups );
	}

	/* -------------------------------------------------------
		Users — Export / Import / Edit
	------------------------------------------------------- */
	private function render_users_manager_panel( string $default_mode, string $default_user_action = 'export' ): void {
		$roles      = wp_roles()->get_names();
		$can_manage = ManagerUsers::can_manage();
		// Counting roles reads every account, so very large sites go without the numbers.
		$user_counts = wp_is_large_user_count() ? null : count_users();
		?>
		<div id="taxocsie-users-panel" class="taxocsie-manager-panel"<?php echo 'users' !== $default_mode ? ' hidden' : ''; ?>>

			<!-- Export -->
			<div id="taxocsie-user-export-panel" class="taxocsie-user-action-panel" role="tabpanel" aria-labelledby="taxocsie-tab-user-export"<?php echo 'export' !== $default_user_action ? ' hidden' : ''; ?>>
				<form id="taxocsie-user-export-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="taxocsie_export_users">
					<?php wp_nonce_field( 'taxocsie_export_users', 'taxocsie_export_users_nonce' ); ?>

					<div class="taxocsie-manager-columns">
						<div class="taxocsie-manager-card">
							<fieldset class="taxocsie-export-sources">
								<legend class="taxocsie-manager-card__title"><?php esc_html_e( 'Which users do you want to export?', 'taxonomy-csv-import-export' ); ?></legend>
								<p class="taxocsie-manager-muted"><?php esc_html_e( 'Leave all unchecked to export every user.', 'taxonomy-csv-import-export' ); ?></p>
								<div class="taxocsie-export-sources__list">
									<?php foreach ( $roles as $key => $label ) : ?>
										<label class="taxocsie-export-source">
											<input type="checkbox" name="roles[]" value="<?php echo esc_attr( $key ); ?>" data-label="<?php echo esc_attr( translate_user_role( $label ) ); ?>">
											<span class="taxocsie-export-source__name"><?php echo esc_html( translate_user_role( $label ) ); ?></span>
											<?php if ( null !== $user_counts ) : ?>
												<span class="taxocsie-export-source__count"><?php echo esc_html( number_format_i18n( $user_counts['avail_roles'][ $key ] ?? 0 ) ); ?></span>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
								</div>
							</fieldset>
							<label class="taxocsie-manager-check">
								<input type="checkbox" name="include_meta" value="1">
								<span><?php esc_html_e( 'Include user meta', 'taxonomy-csv-import-export' ); ?></span>
							</label>
							<label class="taxocsie-manager-check">
								<input type="checkbox" name="include_passwords" value="1">
								<span><?php esc_html_e( 'Include password hashes', 'taxonomy-csv-import-export' ); ?></span>
							</label>
							<p class="taxocsie-manager-hint"><?php esc_html_e( 'Off by default. Turn on only when moving users to another site, and keep the file private. Without hashes, imported users get a new random password.', 'taxonomy-csv-import-export' ); ?></p>
							<div class="taxocsie-manager-field">
								<label for="taxocsie_user_export_format"><?php esc_html_e( 'File format', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie_user_export_format" name="user_format">
									<?php $this->render_format_options( true, __( 'CSV (.csv)', 'taxonomy-csv-import-export' ) ); ?>
								</select>
							</div>
						</div>

						<?php if ( $can_manage ) : ?>
							<div class="taxocsie-manager-card taxocsie-export-preview">
								<div class="taxocsie-manager-card__head">
									<h2><?php esc_html_e( 'Live preview of your file', 'taxonomy-csv-import-export' ); ?></h2>
									<span id="taxocsie-user-preview-count" class="taxocsie-manager-muted" role="status"></span>
								</div>
								<div class="taxocsie-manager-scroll">
									<table class="dm-table">
										<thead><tr>
											<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Role', 'taxonomy-csv-import-export' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Posts', 'taxonomy-csv-import-export' ); ?></th>
										</tr></thead>
										<tbody id="taxocsie-user-preview-rows"></tbody>
									</table>
								</div>
							</div>
						<?php endif; ?>
					</div>

					<div class="taxocsie-manager-bar">
						<span id="taxocsie-user-export-summary" class="taxocsie-manager-bar__note"></span>
						<button type="submit" id="taxocsie-user-export-submit" class="dm-button dm-button--primary dm-button--large"><?php esc_html_e( 'Download users', 'taxonomy-csv-import-export' ); ?></button>
					</div>
				</form>
			</div>

			<!-- Import -->
			<div id="taxocsie-user-import-panel" class="taxocsie-user-action-panel" role="tabpanel" aria-labelledby="taxocsie-tab-user-import"<?php echo 'import' !== $default_user_action ? ' hidden' : ''; ?>>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['user-imported'] ) && $_GET['user-imported'] === 'success' ) :
					?>
					<div class="notice notice-success taxocsie-panel__notice">
						<p><?php esc_html_e( 'Users imported successfully!', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				<?php endif; ?>
				<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['user-imported'] ) && $_GET['user-imported'] === 'error' ) :
					?>
					<div class="notice notice-error taxocsie-panel__notice">
						<p><?php esc_html_e( 'User import failed. Check the selected file type, file structure, and required user fields, then try again.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
				<?php endif; ?>

				<div class="taxocsie-import-steps" aria-label="<?php esc_attr_e( 'Import progress', 'taxonomy-csv-import-export' ); ?>">
					<button type="button" class="taxocsie-import-step is-active" data-import-step="1" aria-current="step"><?php esc_html_e( '1. Upload', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="taxocsie-import-step" data-import-step="2"><?php esc_html_e( '2. Match columns', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" class="taxocsie-import-step" data-import-step="3"><?php esc_html_e( '3. Check', 'taxonomy-csv-import-export' ); ?></button>
				</div>

				<form id="taxocsie-user-import-form" class="taxocsie-manager-card taxocsie-import-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'taxocsie_import_users_nonce', 'taxocsie_nonce' ); ?>
					<input type="hidden" name="taxocsie_import_users" value="1">

					<section class="taxocsie-import-stage is-active" data-import-stage="1" aria-labelledby="taxocsie-user-upload-title">
						<h2 class="screen-reader-text" id="taxocsie-user-upload-title"><?php esc_html_e( 'Upload your file', 'taxonomy-csv-import-export' ); ?></h2>
						<div class="taxocsie-manager-field">
							<label for="taxocsie_user_import_format"><?php esc_html_e( 'File format', 'taxonomy-csv-import-export' ); ?></label>
							<select id="taxocsie_user_import_format" name="user_format">
								<?php $this->render_format_options( true, __( 'CSV (.csv)', 'taxonomy-csv-import-export' ) ); ?>
							</select>
						</div>
						<div class="taxocsie-upload-section">
							<h3><?php esc_html_e( 'Drop your CSV, Excel or JSON file here', 'taxonomy-csv-import-export' ); ?></h3>
							<input type="file" id="taxocsie_import_file" class="taxocsie-upload-section__input" name="taxocsie_import_file" accept=".csv,.xlsx,.json,text/csv,application/json,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" aria-describedby="taxocsie-user-file-status taxocsie-user-import-columns" required>
							<label class="dm-button dm-button--primary" for="taxocsie_import_file"><?php esc_html_e( 'Choose file', 'taxonomy-csv-import-export' ); ?></label>
							<div id="taxocsie-user-file-status" class="taxocsie-file-status" aria-live="polite"></div>
							<p class="taxocsie-manager-muted" id="taxocsie-user-import-columns"><?php esc_html_e( 'Max 10 MB. A username and an email are required for every user.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button dm-button--primary" data-go-step="2"><?php esc_html_e( 'Continue', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>

					<section class="taxocsie-import-stage" data-import-stage="2" aria-labelledby="taxocsie-user-mapper-title" hidden>
						<div class="taxocsie-manager-card__head">
							<h2 id="taxocsie-user-mapper-title"><?php esc_html_e( 'We matched your columns. Fix only what is wrong.', 'taxonomy-csv-import-export' ); ?></h2>
							<span id="taxocsie-user-mapper-status" class="taxocsie-column-mapper__status" role="status"></span>
						</div>
						<div class="taxocsie-manager-scroll">
							<table class="dm-table dm-table--mapper">
								<thead class="screen-reader-text"><tr><th scope="col"><?php esc_html_e( 'CSV column', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Import as', 'taxonomy-csv-import-export' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'taxonomy-csv-import-export' ); ?></th></tr></thead>
								<tbody id="taxocsie-user-mapping-rows"></tbody>
							</table>
						</div>
						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button" data-go-step="1"><?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></button>
							<button type="button" class="dm-button dm-button--primary" data-go-step="3"><?php esc_html_e( 'Continue', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>

					<section class="taxocsie-import-stage" data-import-stage="3" aria-labelledby="taxocsie-user-check-title" hidden>
						<h2 id="taxocsie-user-check-title"><?php esc_html_e( 'Check before importing', 'taxonomy-csv-import-export' ); ?></h2>
						<dl class="taxocsie-import-review">
							<div><dt><?php esc_html_e( 'File', 'taxonomy-csv-import-export' ); ?></dt><dd id="taxocsie-user-review-file">&mdash;</dd></div>
							<div id="taxocsie-user-review-columns-row"><dt><?php esc_html_e( 'Columns to import', 'taxonomy-csv-import-export' ); ?></dt><dd id="taxocsie-user-review-columns">&mdash;</dd></div>
						</dl>
						<?php $this->render_import_check( 'taxocsie-user-import-check', __( 'new users', 'taxonomy-csv-import-export' ) ); ?>
						<p class="taxocsie-manager-hint"><?php esc_html_e( 'Existing users are found by username, then by email. They keep their password and roles. New users without a role you may assign get the default role of this site.', 'taxonomy-csv-import-export' ); ?></p>
						<div class="taxocsie-import-stage__actions">
							<button type="button" class="dm-button" data-go-step="2"><?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></button>
							<button type="submit" class="dm-button dm-button--primary"><?php esc_html_e( 'Start import', 'taxonomy-csv-import-export' ); ?></button>
						</div>
					</section>
				</form>
			</div>

			<?php
			if ( $can_manage ) {
				$this->render_users_edit_panel( $roles, $user_counts, 'edit' === $default_user_action );
			}
			?>
		</div>
		<?php
	}

	/** Inline user editor with bulk actions. */
	private function render_users_edit_panel( array $roles, ?array $user_counts, bool $active ): void {
		$can_promote = current_user_can( 'promote_users' );
		$delete_url  = ManagerUsers::delete_url();
		?>
			<!-- Edit -->
			<div id="taxocsie-user-edit-panel" class="taxocsie-user-action-panel" role="tabpanel" aria-labelledby="taxocsie-tab-user-edit"<?php echo $active ? '' : ' hidden'; ?>>
				<div class="taxocsie-manager-card">
					<div class="taxocsie-mass-editor__top">
						<fieldset class="taxocsie-mass-editor__chips">
							<legend class="screen-reader-text"><?php esc_html_e( 'Role', 'taxonomy-csv-import-export' ); ?></legend>
							<label class="taxocsie-mass-chip">
								<input type="radio" name="taxocsie_users_role" value="" checked>
								<span><?php esc_html_e( 'All users', 'taxonomy-csv-import-export' ); ?></span>
							</label>
							<?php
							foreach ( $roles as $key => $label ) :
								// Roles nobody has would only add empty filters.
								if ( null !== $user_counts && empty( $user_counts['avail_roles'][ $key ] ) ) {
									continue;
								}
								?>
								<label class="taxocsie-mass-chip">
									<input type="radio" name="taxocsie_users_role" value="<?php echo esc_attr( $key ); ?>">
									<span><?php echo esc_html( translate_user_role( $label ) ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<input type="search" id="taxocsie-users-search" class="taxocsie-mass-search" aria-label="<?php esc_attr_e( 'Search users', 'taxonomy-csv-import-export' ); ?>" placeholder="<?php esc_attr_e( 'Search name, username or email', 'taxonomy-csv-import-export' ); ?>">
					</div>

					<div id="taxocsie-users-bulk" class="taxocsie-mass-editor__bulk" hidden>
						<strong><?php esc_html_e( 'Bulk actions', 'taxonomy-csv-import-export' ); ?></strong>
						<span id="taxocsie-users-bulk-hint" class="taxocsie-mass-hint taxocsie-manager-muted"></span>
						<?php if ( $can_promote ) : ?>
							<button type="button" class="dm-button" id="taxocsie-users-role" aria-expanded="false" aria-controls="taxocsie-users-role-form"><?php esc_html_e( 'Change role', 'taxonomy-csv-import-export' ); ?></button>
						<?php endif; ?>
						<button type="button" class="dm-button" id="taxocsie-users-reset"><?php esc_html_e( 'Send password reset', 'taxonomy-csv-import-export' ); ?></button>
						<?php if ( $delete_url ) : ?>
							<a class="dm-button" id="taxocsie-users-delete" target="_top" data-url="<?php echo esc_url( $delete_url ); ?>" href="#"><?php esc_html_e( 'Delete…', 'taxonomy-csv-import-export' ); ?></a>
						<?php endif; ?>
						<?php if ( $can_promote ) : ?>
							<div id="taxocsie-users-role-form" class="taxocsie-mass-editor__bulk-form" hidden>
								<label for="taxocsie-users-new-role"><?php esc_html_e( 'New role', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie-users-new-role">
									<option value=""><?php esc_html_e( 'Choose a role', 'taxonomy-csv-import-export' ); ?></option>
									<?php foreach ( get_editable_roles() as $key => $role ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( translate_user_role( $role['name'] ) ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="button" class="dm-button dm-button--primary" id="taxocsie-users-role-apply"><?php esc_html_e( 'Change role', 'taxonomy-csv-import-export' ); ?></button>
								<button type="button" class="dm-button" id="taxocsie-users-role-cancel"><?php esc_html_e( 'Cancel', 'taxonomy-csv-import-export' ); ?></button>
							</div>
						<?php endif; ?>
					</div>

					<div id="taxocsie-users-table-wrap" class="taxocsie-manager-scroll" hidden>
						<table class="dm-table dm-table--edit">
							<thead><tr>
								<th scope="col"><input type="checkbox" id="taxocsie-users-select-all" aria-label="<?php esc_attr_e( 'Select all users on this page', 'taxonomy-csv-import-export' ); ?>"></th>
								<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Email', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Role', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Posts', 'taxonomy-csv-import-export' ); ?></th>
							</tr></thead>
							<tbody id="taxocsie-users-rows"></tbody>
						</table>
					</div>
					<p id="taxocsie-users-empty" class="taxocsie-manager-empty" hidden><?php esc_html_e( 'No matching users were found.', 'taxonomy-csv-import-export' ); ?></p>

					<div class="taxocsie-manager-pager">
						<span class="taxocsie-pager-status taxocsie-manager-muted" id="taxocsie-users-status" role="status" aria-live="polite"></span>
						<label for="taxocsie-users-per-page"><?php esc_html_e( 'Rows per page', 'taxonomy-csv-import-export' ); ?></label>
						<select id="taxocsie-users-per-page"><option value="5">5</option><option value="10" selected>10</option><option value="20">20</option><option value="50">50</option></select>
						<button type="button" id="taxocsie-users-prev" class="dm-button dm-button--icon" aria-label="<?php esc_attr_e( 'Previous page', 'taxonomy-csv-import-export' ); ?>" disabled>&larr;</button>
						<span id="taxocsie-users-page-label"></span>
						<button type="button" id="taxocsie-users-next" class="dm-button dm-button--icon" aria-label="<?php esc_attr_e( 'Next page', 'taxonomy-csv-import-export' ); ?>" disabled>&rarr;</button>
					</div>
				</div>

				<div class="taxocsie-manager-bar">
					<span id="taxocsie-users-changes" class="taxocsie-manager-bar__note" role="status"><?php esc_html_e( 'No changes yet. Type in any cell to edit.', 'taxonomy-csv-import-export' ); ?></span>
					<button type="button" id="taxocsie-users-discard" class="dm-button" disabled><?php esc_html_e( 'Discard', 'taxonomy-csv-import-export' ); ?></button>
					<button type="button" id="taxocsie-users-save" class="dm-button dm-button--primary" disabled><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button>
				</div>
			</div>
		<?php
	}

	/* -------------------------------------------------------
		Helpers (UNCHANGED)
	------------------------------------------------------- */
	public function tcie_encode_svg_to_base64( string $path ) {
		if ( ! file_exists( $path ) ) {
			return false;
		}
		$svg = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( $svg === false ) {
			return false;
		}
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/* -------------------------------------------------------
		NEW: Demo Generator - Create Demo Categories/Tags
	------------------------------------------------------- */
	public function get_taxocsie_demo_generator_function() {
		$taxonomies  = get_taxonomies( array( 'public' => true ), 'objects' );
		$demo_status = $this->handle_demo_generation();
		?>
		<div class="taxocsie-wrap taxocsie-ui taxocsie-demo-page">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'Demo Generator', 'taxonomy-csv-import-export' ),
					'description' => __( 'Create sample terms for testing.', 'taxonomy-csv-import-export' ),
				)
			);
			?>

			<?php if ( $demo_status ) : ?>
				<div class="notice notice-<?php echo esc_attr( $demo_status['type'] ); ?> is-dismissible taxocsie-panel__notice">
					<p><?php echo wp_kses_post( $demo_status['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="taxocsie-demo-grid">
				<!-- Quick Generate Panel -->
				<div class="taxocsie-panel taxocsie-panel--demo">
					<h2 class="taxocsie-panel__title">
						<span class="dashicons dashicons-lightbulb"></span>
						<?php esc_html_e( 'Quick Generate', 'taxonomy-csv-import-export' ); ?>
					</h2>
					
					<form class="taxocsie-panel__form" method="post" id="taxocsie-demo-form">
						<?php wp_nonce_field( 'taxocsie_demo_generate', 'taxocsie_demo_nonce' ); ?>
						
						<div class="taxocsie-demo-row">
							<div class="taxocsie-panel__field">
								<label class="taxocsie-panel__field-label" for="demo_taxonomy">
									<?php esc_html_e( 'Select Taxonomy', 'taxonomy-csv-import-export' ); ?>
									<span class="taxocsie-required">*</span>
								</label>
								<select class="taxocsie-panel__select" id="demo_taxonomy" name="demo_taxonomy" required>
									<option value=""><?php esc_html_e( 'Choose a taxonomy', 'taxonomy-csv-import-export' ); ?></option>
									<?php foreach ( $taxonomies as $taxonomy ) : ?>
										<option value="<?php echo esc_attr( $taxonomy->name ); ?>" data-hierarchical="<?php echo esc_attr( $taxonomy->hierarchical ? '1' : '0' ); ?>">
											<?php
											echo esc_html(
												$taxonomy->label . ' — ' .
												( $taxonomy->hierarchical
													? __( 'Hierarchical', 'taxonomy-csv-import-export' )
													: __( 'Flat', 'taxonomy-csv-import-export' ) )
											);
											?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="taxocsie-panel__field">
								<label class="taxocsie-panel__field-label" for="demo_count">
									<?php esc_html_e( 'Terms', 'taxonomy-csv-import-export' ); ?>
									<span class="taxocsie-required">*</span>
									<span class="taxocsie-demo-count-range"><?php esc_html_e( '1–500', 'taxonomy-csv-import-export' ); ?></span>
								</label>
								<div class="taxocsie-demo-count-wrapper">
									<input class="taxocsie-panel__input" type="number" id="demo_count" name="demo_count" 
										min="1" max="500" value="10" required>
								</div>
							</div>
						</div>

						<div class="taxocsie-demo-row">
							<div class="taxocsie-panel__field">
								<label class="taxocsie-panel__field-label">
									<?php esc_html_e( 'Term Structure', 'taxonomy-csv-import-export' ); ?>
								</label>
								<div class="taxocsie-demo-structure-options">
									<label class="taxocsie-checkbox-label">
										<input type="radio" name="demo_structure" value="flat" checked>
										<span><?php esc_html_e( 'Flat terms', 'taxonomy-csv-import-export' ); ?></span>
									</label>
									<label class="taxocsie-checkbox-label">
										<input type="radio" name="demo_structure" value="hierarchical">
										<span><?php esc_html_e( 'Parent / child', 'taxonomy-csv-import-export' ); ?></span>
									</label>
								</div>
								<p class="description" style="margin-top: 5px; font-size: 12px; color: #666;">
									<?php esc_html_e( 'Hierarchical creates a tree structure with random parent-child relationships.', 'taxonomy-csv-import-export' ); ?>
								</p>
							</div>
						</div>

						<div class="taxocsie-demo-row">
							<div class="taxocsie-panel__field">
								<label class="taxocsie-panel__field-label">
									<?php esc_html_e( 'Name Format', 'taxonomy-csv-import-export' ); ?>
								</label>
								<div class="taxocsie-demo-name-options">
									<label class="taxocsie-checkbox-label">
										<input type="radio" name="demo_name_format" value="prefix" checked>
										<span><?php esc_html_e( 'Prefix', 'taxonomy-csv-import-export' ); ?></span>
									</label>
									<label class="taxocsie-checkbox-label">
										<input type="radio" name="demo_name_format" value="plain">
										<span><?php esc_html_e( 'Plain', 'taxonomy-csv-import-export' ); ?></span>
									</label>
									<label class="taxocsie-checkbox-label">
										<input type="radio" name="demo_name_format" value="random">
										<span><?php esc_html_e( 'Random Words', 'taxonomy-csv-import-export' ); ?></span>
									</label>
								</div>
							</div>
						</div>

						<div class="taxocsie-demo-row">
							<div class="taxocsie-panel__field">
								<label class="taxocsie-panel__field-label">
									<?php esc_html_e( 'Options', 'taxonomy-csv-import-export' ); ?>
								</label>
								<label class="taxocsie-checkbox-label">
									<input type="checkbox" name="demo_add_description" value="1" checked>
									<span><?php esc_html_e( 'Descriptions', 'taxonomy-csv-import-export' ); ?></span>
								</label>
								<br>
								<label class="taxocsie-checkbox-label">
									<input type="checkbox" name="demo_skip_existing" value="1" checked>
									<span><?php esc_html_e( 'Skip existing', 'taxonomy-csv-import-export' ); ?></span>
								</label>
							</div>
						</div>

						<div class="taxocsie-panel__actions">
							<button type="submit" name="taxocsie_demo_generate" class="button button-primary taxocsie-panel__btn-submit" id="taxocsie-demo-btn">
								<span class="dashicons dashicons-controls-play taxocsie-demo-generate-icon" aria-hidden="true"></span>
								<?php esc_html_e( 'Generate Demo Terms', 'taxonomy-csv-import-export' ); ?>
							</button>
							<span class="spinner" style="float: none; margin-left: 10px;"></span>
						</div>
					</form>
				</div>

				<!-- Stats Panel -->
				<div class="taxocsie-panel taxocsie-panel--demo-stats">
					<h2 class="taxocsie-panel__title">
						<span class="dashicons dashicons-chart-bar"></span>
						<?php esc_html_e( 'Current Taxonomy Stats', 'taxonomy-csv-import-export' ); ?>
					</h2>
					
					<div id="taxocsie-demo-stats">
						<?php $this->render_demo_stats(); ?>
					</div>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * Handle demo generation form submission
	 */
	private function handle_demo_generation() {
		if ( ! isset( $_POST['taxocsie_demo_generate'] ) ) {
			return false;
		}

		$nonce = isset( $_POST['taxocsie_demo_nonce'] ) && is_scalar( $_POST['taxocsie_demo_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['taxocsie_demo_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'taxocsie_demo_generate' ) ) {
			return array(
				'type'    => 'error',
				'message' => __( 'Security check failed. Please try again.', 'taxonomy-csv-import-export' ),
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return array(
				'type'    => 'error',
				'message' => __( 'You do not have permission to perform this action.', 'taxonomy-csv-import-export' ),
			);
		}

		$taxonomy        = isset( $_POST['demo_taxonomy'] ) && is_scalar( $_POST['demo_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['demo_taxonomy'] ) ) : '';
		$count           = isset( $_POST['demo_count'] ) && is_scalar( $_POST['demo_count'] ) ? intval( wp_unslash( $_POST['demo_count'] ) ) : 10;
		$structure       = isset( $_POST['demo_structure'] ) && is_scalar( $_POST['demo_structure'] ) ? sanitize_key( wp_unslash( $_POST['demo_structure'] ) ) : 'flat';
		$name_format     = isset( $_POST['demo_name_format'] ) && is_scalar( $_POST['demo_name_format'] ) ? sanitize_key( wp_unslash( $_POST['demo_name_format'] ) ) : 'prefix';
		$add_description = isset( $_POST['demo_add_description'] );
		$skip_existing   = isset( $_POST['demo_skip_existing'] );
		$taxonomy_obj    = get_taxonomy( $taxonomy );
		if ( ! $taxonomy_obj || ! $taxonomy_obj->public || ! current_user_can( $taxonomy_obj->cap->edit_terms ) ) {
			return array(
				'type'    => 'error',
				'message' => __( 'Invalid taxonomy selected.', 'taxonomy-csv-import-export' ),
			);
		}

		if ( $count < 1 || $count > 500 ) {
			return array(
				'type'    => 'error',
				'message' => __( 'Please enter a number between 1 and 500.', 'taxonomy-csv-import-export' ),
			);
		}
		if ( ! in_array( $structure, array( 'flat', 'hierarchical' ), true ) || ! in_array( $name_format, array( 'prefix', 'plain', 'random' ), true ) || ( 'hierarchical' === $structure && ! $taxonomy_obj->hierarchical ) ) {
			return array(
				'type'    => 'error',
				'message' => __( 'Invalid demo generator options.', 'taxonomy-csv-import-export' ),
			);
		}

		// Generate the terms
		$results = $this->generate_demo_terms( $taxonomy, $count, $structure, $name_format, $add_description, $skip_existing );

		$message = sprintf(
			/* translators: %1$d is the number of terms created, %2$s is the taxonomy name */
			esc_html__( 'Generated <strong>%1$d</strong> terms in <strong>%2$s</strong>.', 'taxonomy-csv-import-export' ),
			$results['created'],
			$taxonomy
		);

		if ( $results['skipped'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %1$d is the number of skipped terms */
				esc_html__( 'Skipped <strong>%1$d</strong> existing terms.', 'taxonomy-csv-import-export' ),
				$results['skipped']
			);
		}

		if ( $results['errors'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %1$d is the number of errors */
				esc_html__( '<strong>%1$d</strong> errors occurred.', 'taxonomy-csv-import-export' ),
				$results['errors']
			);
			return array(
				'type'    => 'warning',
				'message' => $message,
			);
		}

		return array(
			'type'    => 'success',
			'message' => $message,
		);
	}

	/**
	 * Generate demo terms
	 */
	public function generate_demo_terms( $taxonomy, $count, $structure, $name_format, $add_description, $skip_existing ) {
		$results = array(
			'created' => 0,
			'skipped' => 0,
			'errors'  => 0,
			'terms'   => array(),
		);

		$taxonomy_obj    = get_taxonomy( $taxonomy );
		$is_hierarchical = $taxonomy_obj->hierarchical;

		// Prepare word lists for random generation
		$words = array(
			'Technology',
			'Design',
			'Development',
			'Marketing',
			'Business',
			'Creative',
			'Digital',
			'Social',
			'Media',
			'Content',
			'Strategy',
			'Innovation',
			'Solutions',
			'Services',
			'Products',
			'Community',
			'Education',
			'Health',
			'Finance',
			'Travel',
			'Food',
			'Fashion',
			'Art',
			'Music',
			'Sports',
			'Science',
			'Nature',
			'Culture',
			'History',
			'Future',
		);

		$descriptions = array(
			'This is a demo term created for testing purposes.',
			'A sample term to demonstrate the taxonomy structure.',
			'Used for development and testing scenarios.',
			'Example term with descriptive content.',
			'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
			'Praesent commodo cursus magna, vel scelerisque nisl consectetur et.',
			'Nullam id dolor id nibh ultricies vehicula ut id elit.',
			'Cras justo odio, dapibus ac facilisis in, egestas eget quam.',
			'Vestibulum id ligula porta felis euismod semper.',
			'Duis mollis, est non commodo luctus, nisi erat porttitor ligula.',
		);

		$existing_slugs = array();
		$created_terms  = array();

		for ( $i = 1; $i <= $count; $i++ ) {
			// Generate name based on format
			switch ( $name_format ) {
				case 'prefix':
					$name = 'Demo ' . $this->generate_demo_name( $i );
					break;
				case 'plain':
					$name = 'Demo Term ' . $i;
					break;
				case 'random':
					$name = $words[ array_rand( $words ) ] . ' ' . $words[ array_rand( $words ) ];
					break;
				default:
					$name = 'Demo Term ' . $i;
			}

			// Check the original candidate before making a unique replacement.
			$original_name = $name;
			$original_slug = sanitize_title( $name );
			if ( $skip_existing && ( term_exists( $original_slug, $taxonomy ) || term_exists( $name, $taxonomy ) ) ) {
				++$results['skipped'];
				continue;
			}

			$slug    = $original_slug;
			$counter = 1;
			while ( term_exists( $slug, $taxonomy ) || term_exists( $name, $taxonomy ) || in_array( $slug, $existing_slugs, true ) ) {
				$name = $original_name . ' ' . $counter;
				$slug = $original_slug . '-' . $counter;
				++$counter;
			}
			$existing_slugs[] = $slug;

			// Determine parent for hierarchical structure
			$parent = 0;
			if ( $is_hierarchical && $structure === 'hierarchical' && $i > 1 ) {
				//phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand
				if ( mt_rand( 1, 100 ) <= 60 && ! empty( $created_terms ) ) {
					$parent_key = array_rand( $created_terms );
					$parent     = $created_terms[ $parent_key ];
				}
			}

			// Generate description
			$description = '';
			if ( $add_description ) {
				$description = $descriptions[ array_rand( $descriptions ) ];
				if ( $i % 3 === 0 ) {
					$description .= ' ' . $descriptions[ array_rand( $descriptions ) ];
				}
			}

			// Insert term
			$args = array(
				'slug'        => $slug,
				'description' => $description,
				'parent'      => $parent,
			);

			$result = wp_insert_term( $name, $taxonomy, $args );

			if ( is_wp_error( $result ) ) {
				++$results['errors'];
				continue;
			}

			++$results['created'];
			$created_terms[]    = $result['term_id'];
			$results['terms'][] = array(
				'id'   => $result['term_id'],
				'name' => $name,
				'slug' => $slug,
			);
		}

		Dashboard::increment( Dashboard::CREATED_ITEMS, $results['created'] );

		return $results;
	}

	/**
	 * Generate a demo name with number
	 */
	private function generate_demo_name( $number ) {
		$suffixes = array( 'Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta', 'Iota', 'Kappa' );
		$index    = ( $number - 1 ) % count( $suffixes );
		return $suffixes[ $index ] . ' ' . $number;
	}

	/**
	 * Render demo stats
	 */
	private function render_demo_stats() {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		?>
		<table class="widefat striped taxocsie-panel__table taxocsie-enhanced-table">
			<thead>
				<tr>
					<th scope="col" class="taxocsie-demo-select-column" data-no-sort="true"><input type="checkbox" class="taxocsie-demo-select-page" aria-label="<?php esc_attr_e( 'Select taxonomies on this page', 'taxonomy-csv-import-export' ); ?>" <?php disabled( ! $taxonomies ); ?>></th>
					<th><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></th>
					<th><?php esc_html_e( 'Type', 'taxonomy-csv-import-export' ); ?></th>
					<th><?php esc_html_e( 'Total Terms', 'taxonomy-csv-import-export' ); ?></th>
					<th data-no-sort="true"><?php esc_html_e( 'Actions', 'taxonomy-csv-import-export' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $taxonomies as $taxonomy ) :
					$term_count = wp_count_terms(
						array(
							'taxonomy'   => $taxonomy->name,
							'hide_empty' => false,
						)
					);
					$term_count = is_wp_error( $term_count ) ? 0 : absint( $term_count );
					$type_label = $taxonomy->hierarchical ? esc_html__( 'Hierarchical', 'taxonomy-csv-import-export' ) : esc_html__( 'Flat', 'taxonomy-csv-import-export' );
					?>
					<tr>
						<td class="taxocsie-demo-select-column"><input type="checkbox" class="taxocsie-demo-select-taxonomy" value="<?php echo esc_attr( $taxonomy->name ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: term or taxonomy name. */ __( 'Select %s', 'taxonomy-csv-import-export' ), $taxonomy->label ) ); ?>"></td>
						<td><strong class="taxocsie-demo-taxonomy-name"><?php echo esc_html( $taxonomy->label ); ?></strong>
							<code><?php echo esc_html( $taxonomy->name ); ?></code>
						</td>
						<td>
							<span class="taxocsie-demo-type <?php echo esc_attr( $taxonomy->hierarchical ? 'is-hierarchical' : 'is-flat' ); ?>">
								<?php echo esc_html( $type_label ); ?>
							</span>
						</td>
						<td><strong class="taxocsie-demo-term-count"><?php echo esc_html( number_format_i18n( $term_count ) ); ?></strong></td>
						<td>
							<div class="taxocsie-demo-table-actions">
								<button type="button" class="button taxocsie-quick-btn" data-taxonomy="<?php echo esc_attr( $taxonomy->name ); ?>" data-count="10">
									+10
								</button>
								<button type="button" class="button taxocsie-quick-btn" data-taxonomy="<?php echo esc_attr( $taxonomy->name ); ?>" data-count="25">
									+25
								</button>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
