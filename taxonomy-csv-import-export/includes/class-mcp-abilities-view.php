<?php
/**
 * MCP Abilities screen: choose which post types and taxonomies AI agents can use.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Markup only; settings and abilities live in McpAbilities. */
final class McpAbilitiesView {

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot access this page.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		$api      = McpAbilities::is_api_available();
		$adapter  = McpAbilities::is_adapter_active();
		$pro      = McpAbilities::is_pro();
		$settings = McpAbilities::settings();
		$enabled  = self::enabled_ability_names( $settings, $pro );
		?>
		<div class="wrap taxocsie-mcp">
			<header class="taxocsie-mcp__head">
				<h1><?php esc_html_e( 'MCP Abilities', 'taxonomy-csv-import-export' ); ?></h1>
				<p class="taxocsie-mcp__lead"><?php esc_html_e( 'Let AI agents such as Claude work with any post type or taxonomy on this site, including ones registered by other plugins or your theme. Pick what to share below. The WordPress MCP Adapter turns each choice into tools an MCP client can call. Agents act as the signed-in user, so they can never do more than that user is allowed to.', 'taxonomy-csv-import-export' ); ?></p>
			</header>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'MCP settings saved.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php endif; ?>

			<div class="taxocsie-mcp__status">
				<?php
				self::status_tile(
					$api,
					__( 'Abilities API', 'taxonomy-csv-import-export' ),
					$api ? __( 'Available in this WordPress version.', 'taxonomy-csv-import-export' ) : __( 'Needs WordPress 6.9 or later. Update WordPress to use this add-on.', 'taxonomy-csv-import-export' )
				);
				self::status_tile(
					$adapter,
					__( 'MCP Adapter', 'taxonomy-csv-import-export' ),
					$adapter ? __( 'Active. Your choices are offered as MCP tools.', 'taxonomy-csv-import-export' ) : __( 'Not detected. Install and activate the WordPress MCP Adapter plugin; this add-on does nothing without it.', 'taxonomy-csv-import-export' ),
					$adapter ? '' : 'https://github.com/WordPress/mcp-adapter'
				);
				self::status_tile(
					count( $enabled ) > 0,
					__( 'Shared abilities', 'taxonomy-csv-import-export' ),
					/* translators: %s: number of abilities. */
					sprintf( _n( '%s ability is shared.', '%s abilities are shared.', count( $enabled ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $enabled ) ) )
				);
				?>
			</div>

			<?php if ( ! $api ) : ?>
				</div>
				<?php
				return;
			endif;
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-mcp__form">
				<input type="hidden" name="action" value="<?php echo esc_attr( McpAbilities::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( McpAbilities::SAVE_ACTION ); ?>

				<?php
				self::render_table( 'post_types', McpAbilities::selectable_post_types(), $settings['post_types'], $pro );
				self::render_table( 'taxonomies', McpAbilities::selectable_taxonomies(), $settings['taxonomies'], $pro );
				?>

				<div class="taxocsie-mcp__footer">
					<?php if ( ! $pro ) : ?>
						<p class="taxocsie-mcp__pro-note">
							<span class="taxocsie-mcp__pro"><?php esc_html_e( 'Pro', 'taxonomy-csv-import-export' ); ?></span>
							<?php esc_html_e( 'Reading is free. Creating, updating and deleting posts and terms, and assigning terms to posts, need Pro.', 'taxonomy-csv-import-export' ); ?>
							<a href="<?php echo esc_url( Freemius::get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a>
						</p>
					<?php endif; ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button>
				</div>
			</form>

			<?php self::render_connect( $enabled, $adapter ); ?>
		</div>
		<?php
	}

	/**
	 * Names of abilities this add-on registers with the saved settings.
	 *
	 * @return string[]
	 */
	private static function enabled_ability_names( array $settings, bool $pro ): array {
		$names = array();
		foreach ( $settings['post_types'] as $slug => $access ) {
			if ( ! post_type_exists( $slug ) ) {
				continue;
			}
			$all   = McpAbilities::post_type_ability_names( $slug );
			$names = array_merge( $names, $access['read'] ? array_values( $all['read'] ) : array(), $pro && $access['write'] ? array_values( $all['write'] ) : array() );
		}
		foreach ( $settings['taxonomies'] as $slug => $access ) {
			if ( ! taxonomy_exists( $slug ) ) {
				continue;
			}
			$all   = McpAbilities::taxonomy_ability_names( $slug );
			$names = array_merge( $names, $access['read'] ? array_values( $all['read'] ) : array(), $pro && $access['write'] ? array_values( $all['write'] ) : array() );
		}
		return array_values( array_unique( $names ) );
	}

	private static function status_tile( bool $ok, string $title, string $text, string $link = '' ): void {
		?>
		<div class="taxocsie-mcp__tile <?php echo $ok ? 'is-ok' : 'is-warn'; ?>">
			<span class="dashicons <?php echo $ok ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
			<div>
				<strong><?php echo esc_html( $title ); ?></strong>
				<p>
					<?php echo esc_html( $text ); ?>
					<?php if ( '' !== $link ) : ?>
						<a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get the MCP Adapter', 'taxonomy-csv-import-export' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * One table of post types or taxonomies.
	 *
	 * @param string                                             $group   'post_types' or 'taxonomies'.
	 * @param array<string, \WP_Post_Type|\WP_Taxonomy>          $objects Selectable items.
	 * @param array<string, array{read: bool, write: bool}>      $saved   Saved choices.
	 * @param bool                                               $pro     Whether Pro is active.
	 */
	private static function render_table( string $group, array $objects, array $saved, bool $pro ): void {
		$is_types = 'post_types' === $group;
		$field    = $is_types ? 'post_type' : 'taxonomy';
		?>
		<section class="taxocsie-mcp__card" aria-labelledby="taxocsie-mcp-<?php echo esc_attr( $group ); ?>">
			<div class="taxocsie-mcp__card-head">
				<h2 id="taxocsie-mcp-<?php echo esc_attr( $group ); ?>"><?php echo $is_types ? esc_html__( 'Post types', 'taxonomy-csv-import-export' ) : esc_html__( 'Taxonomies', 'taxonomy-csv-import-export' ); ?></h2>
				<p>
					<?php
					echo $is_types
						? esc_html__( 'Read: list and get items with their content, terms and shared custom fields. Write: create, update and delete items.', 'taxonomy-csv-import-export' )
						: esc_html__( 'Read: list and get terms. Write: create, update and delete terms, and add or remove them on posts.', 'taxonomy-csv-import-export' );
					?>
				</p>
			</div>
			<?php if ( ! $objects ) : ?>
				<p class="taxocsie-mcp__empty"><?php esc_html_e( 'Nothing to choose from.', 'taxonomy-csv-import-export' ); ?></p>
			<?php else : ?>
				<div class="taxocsie-mcp__table-wrap">
					<table class="widefat taxocsie-mcp__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Registered by', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'MCP status', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col" class="taxocsie-mcp__check-col"><?php esc_html_e( 'Read', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col" class="taxocsie-mcp__check-col">
									<?php esc_html_e( 'Write', 'taxonomy-csv-import-export' ); ?>
									<?php if ( ! $pro ) : ?>
										<span class="taxocsie-mcp__pro"><?php esc_html_e( 'Pro', 'taxonomy-csv-import-export' ); ?></span>
									<?php endif; ?>
								</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $objects as $slug => $object ) : ?>
								<?php
								$read     = ! empty( $saved[ $slug ]['read'] );
								$write    = ! empty( $saved[ $slug ]['write'] );
								$existing = McpAbilities::existing_abilities( $slug, $field );
								$name     = 'taxocsie_mcp[' . $group . '][' . $slug . ']';
								$label    = $object->labels->name ?? $object->label;
								?>
								<tr>
									<td data-label="<?php esc_attr_e( 'Name', 'taxonomy-csv-import-export' ); ?>">
										<strong><?php echo esc_html( $label ); ?></strong>
										<code><?php echo esc_html( $slug ); ?></code>
									</td>
									<td data-label="<?php esc_attr_e( 'Registered by', 'taxonomy-csv-import-export' ); ?>"><?php echo esc_html( self::source_label( $object, $is_types ) ); ?></td>
									<td data-label="<?php esc_attr_e( 'MCP status', 'taxonomy-csv-import-export' ); ?>">
										<?php if ( $read || ( $write && $pro ) ) : ?>
											<span class="taxocsie-mcp__badge is-on"><?php esc_html_e( 'Shared here', 'taxonomy-csv-import-export' ); ?></span>
										<?php elseif ( $existing ) : ?>
											<span class="taxocsie-mcp__badge is-other" title="<?php echo esc_attr( implode( ', ', $existing ) ); ?>">
												<?php
												/* translators: %s: number of abilities. */
												echo esc_html( sprintf( _n( 'Has %s ability from another plugin', 'Has %s abilities from another plugin', count( $existing ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $existing ) ) ) );
												?>
											</span>
										<?php else : ?>
											<span class="taxocsie-mcp__badge is-off"><?php esc_html_e( 'Not MCP ready', 'taxonomy-csv-import-export' ); ?></span>
										<?php endif; ?>
									</td>
									<td class="taxocsie-mcp__check-col" data-label="<?php esc_attr_e( 'Read', 'taxonomy-csv-import-export' ); ?>">
										<label>
											<span class="screen-reader-text">
												<?php
												/* translators: %s: post type or taxonomy name. */
												echo esc_html( sprintf( __( 'Share %s for reading', 'taxonomy-csv-import-export' ), $label ) );
												?>
											</span>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[read]" value="1" <?php checked( $read ); ?>>
										</label>
									</td>
									<td class="taxocsie-mcp__check-col" data-label="<?php esc_attr_e( 'Write', 'taxonomy-csv-import-export' ); ?>">
										<label>
											<span class="screen-reader-text">
												<?php
												/* translators: %s: post type or taxonomy name. */
												echo esc_html( sprintf( __( 'Share %s for writing', 'taxonomy-csv-import-export' ), $label ) );
												?>
											</span>
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[write]" value="1" <?php checked( $write ); ?> <?php disabled( ! $pro ); ?>>
										</label>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/** Who registered a post type or taxonomy, as far as WordPress tells. */
	private static function source_label( $object, bool $is_type ): string {
		if ( ! empty( $object->_builtin ) ) {
			return __( 'WordPress', 'taxonomy-csv-import-export' );
		}
		if ( ! $is_type && isset( TaxonomyCreator::get_saved()[ $object->name ] ) ) {
			return __( 'WP Taxonomy Manager', 'taxonomy-csv-import-export' );
		}
		if ( 0 === strpos( $object->name, 'product' ) || 0 === strpos( $object->name, 'pa_' ) || 0 === strpos( $object->name, 'shop_' ) ) {
			if ( class_exists( 'WooCommerce' ) ) {
				return 'WooCommerce';
			}
		}
		return __( 'A plugin or theme', 'taxonomy-csv-import-export' );
	}

	/**
	 * How to connect an MCP client, and the list of shared abilities.
	 *
	 * @param string[] $enabled Ability names.
	 */
	private static function render_connect( array $enabled, bool $adapter ): void {
		?>
		<section class="taxocsie-mcp__card" aria-labelledby="taxocsie-mcp-connect">
			<div class="taxocsie-mcp__card-head">
				<h2 id="taxocsie-mcp-connect"><?php esc_html_e( 'Connect an MCP client', 'taxonomy-csv-import-export' ); ?></h2>
				<p><?php esc_html_e( 'With the MCP Adapter active, connect your client to the adapter\'s default server. Use an application password of a user with the right permissions for HTTP connections. The client finds these abilities through the adapter\'s discover and execute tools.', 'taxonomy-csv-import-export' ); ?></p>
			</div>
			<dl class="taxocsie-mcp__connect">
				<dt><?php esc_html_e( 'HTTP endpoint', 'taxonomy-csv-import-export' ); ?></dt>
				<dd><code><?php echo esc_html( rest_url( 'mcp/mcp-adapter-default-server' ) ); ?></code></dd>
				<dt><?php esc_html_e( 'WP-CLI (local)', 'taxonomy-csv-import-export' ); ?></dt>
				<dd><code>wp mcp-adapter serve --server=mcp-adapter-default-server --user=admin</code></dd>
				<dt><?php esc_html_e( 'REST API (without the adapter)', 'taxonomy-csv-import-export' ); ?></dt>
				<dd><code><?php echo esc_html( rest_url( 'wp-abilities/v1/abilities' ) ); ?></code></dd>
			</dl>
			<?php if ( ! $adapter ) : ?>
				<p class="taxocsie-mcp__muted"><?php esc_html_e( 'The MCP Adapter is not active, so the first two will not answer yet.', 'taxonomy-csv-import-export' ); ?></p>
			<?php endif; ?>
			<?php if ( $enabled ) : ?>
				<details class="taxocsie-mcp__names">
					<summary>
						<?php
						/* translators: %s: number of abilities. */
						echo esc_html( sprintf( _n( 'Show the %s shared ability', 'Show the %s shared abilities', count( $enabled ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $enabled ) ) ) );
						?>
					</summary>
					<ul>
						<?php foreach ( $enabled as $ability_name ) : ?>
							<li><code><?php echo esc_html( $ability_name ); ?></code></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</section>
		<?php
	}
}
