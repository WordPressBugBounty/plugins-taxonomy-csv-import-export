<?php
/**
 * Plugin feature settings.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

use TaxoCSIE\Premium\PremiumAccess;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers, sanitizes, and exposes operational plugin settings.
 */
final class Settings {
	private const ADVANCED_IMPORT_FEATURE = 'advanced_csv_import';

	/** Stored option name. */
	public const OPTION_NAME = 'taxocsie_settings';

	/** Settings API group. */
	public const OPTION_GROUP = 'taxocsie_feature_settings';

	/** Settings screen slug. */
	public const PAGE = 'taxonomy-csv-import-export-settings';

	/** Register settings and runtime filters. */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'taxocsie_premium_dry_run_max_file_size', array( __CLASS__, 'filter_dry_run_max_file_size' ) );
		add_filter( 'taxocsie_premium_dry_run_max_rows', array( __CLASS__, 'filter_dry_run_max_rows' ) );
	}

	/** Load the settings screen styles. */
	public static function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page routing only.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		$file = TAXOCSIE_ASSETS_DIR_PATH . '/css/settings-page.css';
		wp_enqueue_style( 'taxocsie-settings-page', TAXOCSIE_ASSETS_URI . '/css/settings-page.css', array( 'dashicons' ), (string) filemtime( $file ) );
	}

	/**
	 * Default feature settings.
	 *
	 * @return array<string,int>
	 */
	public static function defaults(): array {
		return array(
			'dry_run_max_file_size_mb'     => 5,
			'dry_run_max_rows'             => 5000,
			'hide_third_party_notices'     => 1,
			'enable_custom_term_links'     => 1,
			'show_term_icons_frontend'     => 0,
			'remote_sync_history_limit'    => 30,
			'term_order_admin_sort'        => 0,
			'term_order_admin_only'        => 0,
			'term_order_hidden_post_types' => array(),
			'custom_meta_keys'             => '',
		);
	}

	/**
	 * Custom term meta keys configured for import, export and Term Meta Transfer.
	 *
	 * @return string[]
	 */
	public static function custom_meta_keys(): array {
		$value = self::get_all()['custom_meta_keys'] ?? '';

		return is_string( $value ) ? self::clean_meta_keys( $value ) : array();
	}

	/**
	 * Validate a newline-separated list of term meta keys.
	 *
	 * Keys starting with an underscore or "taxocsie_" are rejected, so private and
	 * plugin-owned meta can never be targeted.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string[] Unique valid keys, at most 20.
	 */
	public static function clean_meta_keys( string $raw ): array {
		$keys = array();
		foreach ( preg_split( '/\R/', $raw ) as $line ) {
			$key = trim( $line );
			if ( ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_\-]{0,63}$/', $key ) || str_starts_with( $key, 'taxocsie_' ) ) {
				continue;
			}
			$keys[ $key ] = $key;
			if ( count( $keys ) >= 20 ) {
				break;
			}
		}

		return array_values( $keys );
	}

	/**
	 * Register the configured keys as term meta so Term Meta Transfer lists them.
	 *
	 * Hooked from the Premium bootstrap, and re-checks Pro access.
	 */
	public static function register_custom_meta_keys(): void {
		if ( ! self::can_use_pro_setting( self::ADVANCED_IMPORT_FEATURE ) ) {
			return;
		}
		$keys = self::custom_meta_keys();
		if ( ! $keys ) {
			return;
		}
		foreach ( get_taxonomies() as $taxonomy ) {
			foreach ( $keys as $key ) {
				if ( registered_meta_key_exists( 'term', $key, $taxonomy ) ) {
					continue;
				}
				register_term_meta(
					$taxonomy,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'sanitize_callback' => 'sanitize_text_field',
						'show_in_rest'      => false,
					)
				);
			}
		}
	}

	/**
	 * Return all feature settings merged with defaults.
	 *
	 * @return array<string,int>
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_NAME, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Return one feature setting.
	 *
	 * @param string $key Setting key.
	 * @return int|null
	 */
	public static function get( string $key ) {
		$settings = self::get_all();

		return isset( $settings[ $key ] ) ? (int) $settings[ $key ] : null;
	}

	/** Whether plugin pages should suppress external notices. */
	public static function should_hide_third_party_notices(): bool {
		return 1 === self::get( 'hide_third_party_notices' );
	}

	/** Whether a licensed Premium setting can be shown and changed. */
	private static function can_use_pro_setting( string $feature ): bool {
		return class_exists( PremiumAccess::class )
			&& ( new PremiumAccess() )->can_use_feature( $feature );
	}

	private static function can_use_remote_sync_setting(): bool {
		return class_exists( AddonSettings::class )
			&& AddonSettings::is_enabled( 'remote_sync' )
			&& self::can_use_pro_setting( 'scheduled_remote_csv_sync' );
	}

	/** Whether Pro term order should also apply to admin term lists. */
	public static function term_order_admin_sort_enabled(): bool {
		return 1 === self::get( 'term_order_admin_sort' );
	}

	/** Whether term ordering is limited to administrators. */
	public static function term_order_requires_admin(): bool {
		return 1 === self::get( 'term_order_admin_only' );
	}

	/**
	 * Post types whose taxonomies are hidden from the ordering screen.
	 *
	 * @return string[]
	 */
	public static function term_order_hidden_post_types(): array {
		$value = self::get_all()['term_order_hidden_post_types'] ?? array();

		return is_array( $value ) ? array_values( array_map( 'sanitize_key', $value ) ) : array();
	}

	/**
	 * Drop taxonomies whose post types are all hidden from term ordering.
	 *
	 * @param \WP_Taxonomy[] $taxonomies Taxonomy objects.
	 * @return \WP_Taxonomy[]
	 */
	public static function visible_ordering_taxonomies( array $taxonomies ): array {
		$hidden = self::term_order_hidden_post_types();
		if ( ! $hidden ) {
			return $taxonomies;
		}

		return array_filter(
			$taxonomies,
			static function ( $taxonomy ) use ( $hidden ): bool {
				$types = (array) $taxonomy->object_type;

				return ! $types || (bool) array_diff( $types, $hidden );
			}
		);
	}

	/** Whether custom taxonomy term links should replace generated archive links. */
	public static function custom_term_links_enabled(): bool {
		return 1 === self::get( 'enable_custom_term_links' );
	}

	/** Whether term icons are added in front of term links on the site. */
	public static function term_icons_frontend_enabled(): bool {
		return 1 === self::get( 'show_term_icons_frontend' );
	}

	/** Register Settings API fields. */
	public static function register(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'default'           => self::defaults(),
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);

		if ( self::can_use_pro_setting( self::ADVANCED_IMPORT_FEATURE ) ) {
			add_settings_section(
				'taxocsie_import_safety',
				__( 'Dry import preview', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_import_section' ),
				self::PAGE
			);

			add_settings_field(
				'dry_run_max_file_size_mb',
				__( 'Maximum CSV size', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_file_size_field' ),
				self::PAGE,
				'taxocsie_import_safety',
				array( 'label_for' => 'taxocsie-setting-dry-run-max-file-size' )
			);

			add_settings_field(
				'dry_run_max_rows',
				__( 'Maximum preview rows', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_max_rows_field' ),
				self::PAGE,
				'taxocsie_import_safety',
				array( 'label_for' => 'taxocsie-setting-dry-run-max-rows' )
			);

			add_settings_field(
				'custom_meta_keys',
				__( 'Custom term meta keys', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_custom_meta_keys_field' ),
				self::PAGE,
				'taxocsie_import_safety',
				array( 'label_for' => 'taxocsie-setting-custom-meta-keys' )
			);
		}

		add_settings_section(
			'taxocsie_admin_interface',
			__( 'Admin interface', 'taxonomy-csv-import-export' ),
			array( __CLASS__, 'render_interface_section' ),
			self::PAGE
		);

		add_settings_field(
			'hide_third_party_notices',
			__( 'Admin notices', 'taxonomy-csv-import-export' ),
			array( __CLASS__, 'render_notices_field' ),
			self::PAGE,
			'taxocsie_admin_interface'
		);

		add_settings_section(
			'taxocsie_term_links',
			__( 'Term links', 'taxonomy-csv-import-export' ),
			array( __CLASS__, 'render_term_links_section' ),
			self::PAGE
		);

		add_settings_field(
			'enable_custom_term_links',
			__( 'Custom term links', 'taxonomy-csv-import-export' ),
			array( __CLASS__, 'render_custom_links_field' ),
			self::PAGE,
			'taxocsie_term_links'
		);

		add_settings_field(
			'show_term_icons_frontend',
			__( 'Term icons', 'taxonomy-csv-import-export' ),
			array( __CLASS__, 'render_term_icons_field' ),
			self::PAGE,
			'taxocsie_term_links'
		);

		if ( self::can_use_pro_setting( 'taxonomy_ordering' ) ) {
			add_settings_section(
				'taxocsie_term_ordering',
				__( 'Term ordering', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_term_ordering_section' ),
				self::PAGE
			);
			add_settings_field( 'term_order_admin_sort', __( 'Admin sort', 'taxonomy-csv-import-export' ), array( __CLASS__, 'render_term_order_admin_sort_field' ), self::PAGE, 'taxocsie_term_ordering' );
			add_settings_field( 'term_order_admin_only', __( 'Who can order', 'taxonomy-csv-import-export' ), array( __CLASS__, 'render_term_order_admin_only_field' ), self::PAGE, 'taxocsie_term_ordering' );
			add_settings_field( 'term_order_hidden_post_types', __( 'Hide for post types', 'taxonomy-csv-import-export' ), array( __CLASS__, 'render_term_order_hidden_field' ), self::PAGE, 'taxocsie_term_ordering' );
		}

		if ( self::can_use_remote_sync_setting() ) {
			add_settings_section(
				'taxocsie_remote_sync',
				__( 'Remote CSV Sync', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_remote_sync_section' ),
				self::PAGE
			);

			add_settings_field(
				'remote_sync_history_limit',
				__( 'Run history', 'taxonomy-csv-import-export' ),
				array( __CLASS__, 'render_remote_sync_history_field' ),
				self::PAGE,
				'taxocsie_remote_sync',
				array( 'label_for' => 'taxocsie-setting-remote-sync-history' )
			);
		}
	}

	/**
	 * Sanitize the complete option array.
	 *
	 * @param mixed $input Submitted value.
	 * @return array<string,int>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();

		$existing      = self::get_all();
		$file_size     = self::can_use_pro_setting( self::ADVANCED_IMPORT_FEATURE ) && isset( $input['dry_run_max_file_size_mb'] )
			? absint( $input['dry_run_max_file_size_mb'] ) : (int) $existing['dry_run_max_file_size_mb'];
		$max_rows      = self::can_use_pro_setting( self::ADVANCED_IMPORT_FEATURE ) && isset( $input['dry_run_max_rows'] )
			? absint( $input['dry_run_max_rows'] ) : (int) $existing['dry_run_max_rows'];
		$history_limit = self::can_use_remote_sync_setting() && isset( $input['remote_sync_history_limit'] )
			? absint( $input['remote_sync_history_limit'] ) : (int) $existing['remote_sync_history_limit'];

		$ordering_ok  = self::can_use_pro_setting( 'taxonomy_ordering' );
		$hidden_types = array();
		if ( $ordering_ok && isset( $input['term_order_hidden_post_types'] ) && is_array( $input['term_order_hidden_post_types'] ) ) {
			$hidden_types = array_values( array_intersect( array_map( 'sanitize_key', $input['term_order_hidden_post_types'] ), get_post_types() ) );
		}

		$meta_keys = self::can_use_pro_setting( self::ADVANCED_IMPORT_FEATURE ) && isset( $input['custom_meta_keys'] ) && is_scalar( $input['custom_meta_keys'] )
			? self::clean_meta_keys( (string) $input['custom_meta_keys'] ) : self::clean_meta_keys( (string) $existing['custom_meta_keys'] );

		return array(
			'custom_meta_keys'             => implode( "\n", $meta_keys ),
			'dry_run_max_file_size_mb'     => max( 1, min( 100, $file_size ) ),
			'dry_run_max_rows'             => max( 100, min( 50000, $max_rows ) ),
			'hide_third_party_notices'     => empty( $input['hide_third_party_notices'] ) ? 0 : 1,
			'enable_custom_term_links'     => empty( $input['enable_custom_term_links'] ) ? 0 : 1,
			'show_term_icons_frontend'     => empty( $input['show_term_icons_frontend'] ) ? 0 : 1,
			'remote_sync_history_limit'    => max( 10, min( 100, $history_limit ) ),
			'term_order_admin_sort'        => $ordering_ok ? ( empty( $input['term_order_admin_sort'] ) ? 0 : 1 ) : (int) $existing['term_order_admin_sort'],
			'term_order_admin_only'        => $ordering_ok ? ( empty( $input['term_order_admin_only'] ) ? 0 : 1 ) : (int) $existing['term_order_admin_only'],
			'term_order_hidden_post_types' => $ordering_ok ? $hidden_types : (array) $existing['term_order_hidden_post_types'],
		);
	}

	/**
	 * Icon and badge for each settings category.
	 *
	 * @return array<string,array{icon:string,pro:bool}>
	 */
	private static function category_meta(): array {
		return array(
			'taxocsie_import_safety'   => array(
				'icon' => 'dashicons-upload',
				'pro'  => true,
			),
			'taxocsie_admin_interface' => array(
				'icon' => 'dashicons-admin-appearance',
				'pro'  => false,
			),
			'taxocsie_term_links'      => array(
				'icon' => 'dashicons-admin-links',
				'pro'  => false,
			),
			'taxocsie_remote_sync'     => array(
				'icon' => 'dashicons-update',
				'pro'  => true,
			),
			'taxocsie_term_ordering'   => array(
				'icon' => 'dashicons-sort',
				'pro'  => true,
			),
		);
	}

	/**
	 * Render the feature settings form: one card per category.
	 *
	 * Sections and fields still come from the Settings API, so add-ons and tests that register
	 * their own sections for this page keep working; only the markup around them is custom.
	 */
	public static function render_form(): void {
		global $wp_settings_sections, $wp_settings_fields;

		$sections = isset( $wp_settings_sections[ self::PAGE ] ) ? (array) $wp_settings_sections[ self::PAGE ] : array();
		$fields   = isset( $wp_settings_fields[ self::PAGE ] ) ? (array) $wp_settings_fields[ self::PAGE ] : array();
		$meta     = self::category_meta();
		?>
		<div class="taxocsie-settings">
			<header class="taxocsie-settings__header">
				<span class="taxocsie-settings__header-icon dashicons dashicons-admin-settings" aria-hidden="true"></span>
				<div>
					<h2><?php esc_html_e( 'Feature settings', 'taxonomy-csv-import-export' ); ?></h2>
					<p><?php esc_html_e( 'Configure available WP Taxonomy Manager features and the admin experience.', 'taxonomy-csv-import-export' ); ?></p>
				</div>
			</header>
			<?php settings_errors(); ?>
			<form action="options.php" method="post" class="taxocsie-settings__form">
				<?php settings_fields( self::OPTION_GROUP ); ?>
				<div class="taxocsie-settings__grid">
					<?php foreach ( $sections as $section ) : ?>
						<?php
						$section_id = (string) $section['id'];
						$info       = $meta[ $section_id ] ?? array(
							'icon' => 'dashicons-admin-generic',
							'pro'  => false,
						);
						$intro      = '';
						if ( ! empty( $section['callback'] ) ) {
							ob_start();
							call_user_func( $section['callback'], $section );
							$intro = (string) ob_get_clean();
						}
						?>
						<section class="taxocsie-settings-card" id="<?php echo esc_attr( $section_id ); ?>" aria-labelledby="<?php echo esc_attr( $section_id ); ?>-title">
							<header class="taxocsie-settings-card__head">
								<span class="taxocsie-settings-card__icon" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $info['icon'] ); ?>"></span></span>
								<div class="taxocsie-settings-card__heading">
									<h3 id="<?php echo esc_attr( $section_id ); ?>-title">
										<?php echo esc_html( (string) $section['title'] ); ?>
										<?php if ( $info['pro'] ) : ?>
											<span class="taxocsie-settings-pro">PRO</span>
										<?php endif; ?>
									</h3>
									<?php echo wp_kses_post( $intro ); ?>
								</div>
							</header>
							<div class="taxocsie-settings-card__body">
								<?php foreach ( (array) ( $fields[ $section_id ] ?? array() ) as $field ) : ?>
									<?php $label_for = isset( $field['args']['label_for'] ) ? (string) $field['args']['label_for'] : ''; ?>
									<div class="taxocsie-settings-row">
										<div class="taxocsie-settings-row__title">
											<?php if ( '' !== $label_for ) : ?>
												<label for="<?php echo esc_attr( $label_for ); ?>"><?php echo esc_html( (string) $field['title'] ); ?></label>
											<?php else : ?>
												<span><?php echo esc_html( (string) $field['title'] ); ?></span>
											<?php endif; ?>
										</div>
										<div class="taxocsie-settings-row__control">
											<?php call_user_func( $field['callback'], (array) $field['args'] ); ?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>
				<div class="taxocsie-settings__footer">
					<?php submit_button( __( 'Save feature settings', 'taxonomy-csv-import-export' ), 'primary', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}

	/** Render import settings description. */
	public static function render_import_section(): void {
		echo '<p>' . esc_html__( 'Set server-side limits for the Premium dry-run analyzer. Larger limits require more memory and processing time.', 'taxonomy-csv-import-export' ) . '</p>';
	}

	/** Render interface settings description. */
	public static function render_interface_section(): void {
		echo '<p>' . esc_html__( 'Choose how WP Taxonomy Manager pages behave inside WordPress admin.', 'taxonomy-csv-import-export' ) . '</p>';
	}

	/** Render term link settings description. */
	public static function render_term_links_section(): void {
		echo '<p>' . esc_html__( 'Control how links to your term archive pages are generated.', 'taxonomy-csv-import-export' ) . '</p>';
	}

	/** Render term ordering settings description. */
	public static function render_term_ordering_section(): void {
		echo '<p>' . esc_html__( 'Control where custom term order applies and who can change it. Polylang, WooCommerce attribute and Co-Authors Plus taxonomies are always left alone.', 'taxonomy-csv-import-export' ) . '</p>';
	}

	/** Render the admin sort toggle. */
	public static function render_term_order_admin_sort_field(): void {
		?>
		<label class="taxocsie-switch">
			<span class="taxocsie-switch__text"><?php esc_html_e( 'Show custom order in WordPress admin term lists', 'taxonomy-csv-import-export' ); ?></span>
			<input class="taxocsie-switch__input" type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[term_order_admin_sort]" value="1" <?php checked( self::term_order_admin_sort_enabled() ); ?>>
			<span class="taxocsie-switch__track" aria-hidden="true"></span>
		</label>
		<p class="description"><?php esc_html_e( 'Applies only to taxonomies where you enabled the custom order, and only when no column sort is chosen.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render the administrator-only toggle. */
	public static function render_term_order_admin_only_field(): void {
		?>
		<label class="taxocsie-switch">
			<span class="taxocsie-switch__text"><?php esc_html_e( 'Only administrators can order terms', 'taxonomy-csv-import-export' ); ?></span>
			<input class="taxocsie-switch__input" type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[term_order_admin_only]" value="1" <?php checked( self::term_order_requires_admin() ); ?>>
			<span class="taxocsie-switch__track" aria-hidden="true"></span>
		</label>
		<p class="description"><?php esc_html_e( 'Off: anyone who can manage the taxonomy\'s terms can order them.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render the per-post-type hide checkboxes. */
	public static function render_term_order_hidden_field(): void {
		$hidden = self::term_order_hidden_post_types();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $post_type ) {
			if ( ! get_object_taxonomies( $post_type->name ) ) {
				continue;
			}
			?>
			<label style="display:block;margin-bottom:4px;">
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[term_order_hidden_post_types][]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, $hidden, true ) ); ?>>
				<?php echo esc_html( $post_type->label ); ?>
			</label>
			<?php
		}
		?>
		<p class="description"><?php esc_html_e( 'Checked post types no longer list their taxonomies on the Taxonomy Order screen. A taxonomy shared with a visible post type stays listed.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render remote sync settings description. */
	public static function render_remote_sync_section(): void {
		echo '<p>' . esc_html__( 'Control how much recent sync activity is kept for the Pro Remote CSV Sync add-on.', 'taxonomy-csv-import-export' ) . '</p>';
	}

	/** Render the number of recent remote sync runs to keep. */
	public static function render_remote_sync_history_field(): void {
		$value = self::get( 'remote_sync_history_limit' );
		?>
		<span class="taxocsie-input-group">
			<input id="taxocsie-setting-remote-sync-history" type="number" min="10" max="100" step="1" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[remote_sync_history_limit]" value="<?php echo esc_attr( (string) $value ); ?>">
			<span class="taxocsie-input-group__unit"><?php esc_html_e( 'runs', 'taxonomy-csv-import-export' ); ?></span>
		</span>
		<p class="description"><?php esc_html_e( 'Keep the latest 10–100 run results (default: 30). A new limit takes effect on the next sync run.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render maximum file size field. */
	public static function render_file_size_field(): void {
		$value = self::get( 'dry_run_max_file_size_mb' );
		?>
		<span class="taxocsie-input-group">
			<input id="taxocsie-setting-dry-run-max-file-size" type="number" min="1" max="100" step="1" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[dry_run_max_file_size_mb]" value="<?php echo esc_attr( (string) $value ); ?>">
			<span class="taxocsie-input-group__unit"><?php esc_html_e( 'MB', 'taxonomy-csv-import-export' ); ?></span>
		</span>
		<p class="description"><?php esc_html_e( 'Allowed range: 1–100 MB. The web server upload limit may be lower.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render maximum preview rows field. */
	public static function render_max_rows_field(): void {
		$value = self::get( 'dry_run_max_rows' );
		?>
		<span class="taxocsie-input-group">
			<input id="taxocsie-setting-dry-run-max-rows" type="number" min="100" max="50000" step="100" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[dry_run_max_rows]" value="<?php echo esc_attr( (string) $value ); ?>">
			<span class="taxocsie-input-group__unit"><?php esc_html_e( 'rows', 'taxonomy-csv-import-export' ); ?></span>
		</span>
		<p class="description"><?php esc_html_e( 'Allowed range: 100–50,000 CSV data rows.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render the custom term meta keys field. */
	public static function render_custom_meta_keys_field(): void {
		$value = implode( "\n", self::custom_meta_keys() );
		?>
		<textarea id="taxocsie-setting-custom-meta-keys" class="code" rows="3" cols="30" style="width:100%;max-width:22em;" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[custom_meta_keys]" placeholder="voxel_icon"><?php echo esc_textarea( $value ); ?></textarea>
		<p class="description"><?php esc_html_e( 'One key per line, up to 20 (for example voxel_icon). Keys starting with _ or taxocsie_ are ignored. Empty CSV cells never erase an existing value.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render notice suppression field. */
	public static function render_notices_field(): void {
		$checked = self::should_hide_third_party_notices();
		?>
		<label class="taxocsie-switch">
			<span class="taxocsie-switch__text"><?php esc_html_e( 'Hide third-party notices on WP Taxonomy Manager pages', 'taxonomy-csv-import-export' ); ?></span>
			<input class="taxocsie-switch__input" type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[hide_third_party_notices]" value="1" <?php checked( $checked ); ?>>
			<span class="taxocsie-switch__track" aria-hidden="true"></span>
		</label>
		<p class="description"><?php esc_html_e( 'Notices remain visible everywhere else in WordPress admin.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render the custom taxonomy term link toggle. */
	public static function render_custom_links_field(): void {
		$checked = self::custom_term_links_enabled();
		?>
		<label class="taxocsie-switch">
			<span class="taxocsie-switch__text"><?php esc_html_e( 'Use each term\'s custom URL when WordPress generates its term link', 'taxonomy-csv-import-export' ); ?></span>
			<input class="taxocsie-switch__input" type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_custom_term_links]" value="1" <?php checked( $checked ); ?>>
			<span class="taxocsie-switch__track" aria-hidden="true"></span>
		</label>
		<p class="description"><?php esc_html_e( 'Turning this off preserves saved URLs but restores normal taxonomy archive links.', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Render the front-end term icon toggle. */
	public static function render_term_icons_field(): void {
		$checked = self::term_icons_frontend_enabled();
		?>
		<label class="taxocsie-switch">
			<span class="taxocsie-switch__text"><?php esc_html_e( 'Show each term\'s icon in front of its name where a post lists its terms and in category lists and tag clouds such as the Categories and Tag Cloud widgets', 'taxonomy-csv-import-export' ); ?></span>
			<input class="taxocsie-switch__input" type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[show_term_icons_frontend]" value="1" <?php checked( $checked ); ?>>
			<span class="taxocsie-switch__track" aria-hidden="true"></span>
		</label>
		<p class="description"><?php esc_html_e( 'Off by default. You can also place an icon anywhere with the [taxocsie_term_icon] shortcode, for example [taxocsie_term_icon taxonomy="category" term="news"].', 'taxonomy-csv-import-export' ); ?></p>
		<?php
	}

	/** Apply the configured dry-run file-size limit. */
	public static function filter_dry_run_max_file_size( $default ): int {
		$megabytes = self::get( 'dry_run_max_file_size_mb' );

		return max( MB_IN_BYTES, (int) $megabytes * MB_IN_BYTES );
	}

	/** Apply the configured dry-run row limit. */
	public static function filter_dry_run_max_rows( $default ): int {
		return max( 100, (int) self::get( 'dry_run_max_rows' ) );
	}
}
