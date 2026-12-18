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
		<div class="wrap taxocsie-ui taxocsie-mcp">
			<?php
			AdminPage::header(
				array(
					'title'       => __( 'MCP Abilities', 'taxonomy-csv-import-export' ),
					'description' => __( 'Choose what AI tools may read or change. They act as the signed-in user and can never do more than that user.', 'taxonomy-csv-import-export' ),
					'tabs'        => self::tabs( McpAbilities::PAGE ),
				)
			);
			?>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'MCP settings saved.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php endif; ?>

			<div class="taxocsie-mcp__status">
				<section class="taxocsie-ui-card taxocsie-ui-stack">
					<h2><?php esc_html_e( 'Abilities API', 'taxonomy-csv-import-export' ); ?></h2>
					<div><?php AdminPage::pill( $api ? __( 'Available', 'taxonomy-csv-import-export' ) : __( 'Not available', 'taxonomy-csv-import-export' ), $api ? 'ok' : 'medium' ); ?></div>
					<?php if ( ! $api ) : ?>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'Needs WordPress 6.9 or later. Update WordPress to use this add-on.', 'taxonomy-csv-import-export' ); ?></p>
					<?php endif; ?>
				</section>
				<section class="taxocsie-ui-card taxocsie-ui-stack">
					<h2><?php esc_html_e( 'MCP Adapter', 'taxonomy-csv-import-export' ); ?></h2>
					<div><?php AdminPage::pill( $adapter ? __( 'Active', 'taxonomy-csv-import-export' ) : __( 'Not active', 'taxonomy-csv-import-export' ), $adapter ? 'ok' : 'medium' ); ?></div>
					<?php if ( ! $adapter ) : ?>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'Install and activate the WordPress MCP Adapter plugin; this add-on does nothing without it.', 'taxonomy-csv-import-export' ); ?></p>
						<div><a class="button" href="https://github.com/WordPress/mcp-adapter" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get the MCP Adapter', 'taxonomy-csv-import-export' ); ?></a></div>
					<?php endif; ?>
				</section>
			</div>

			<?php if ( ! $api ) : ?>
				</div>
				<?php
				return;
			endif;
			?>

			<form method="post" id="taxocsie-mcp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taxocsie-ui-card taxocsie-ui-stack">
				<input type="hidden" name="action" value="<?php echo esc_attr( McpAbilities::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( McpAbilities::SAVE_ACTION ); ?>
				<div class="taxocsie-ui-card__head">
					<div>
						<h2><?php esc_html_e( 'Shared abilities', 'taxonomy-csv-import-export' ); ?></h2>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'Nothing is shared until you tick it.', 'taxonomy-csv-import-export' ); ?></p>
					</div>
					<?php
					/* translators: %s: number of abilities. */
					AdminPage::pill( sprintf( _n( '%s ability shared', '%s abilities shared', count( $enabled ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $enabled ) ) ), $enabled ? 'ok' : 'low' );
					?>
				</div>
				<div class="taxocsie-ui-scroll">
					<table class="widefat taxocsie-mcp__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Type', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Read', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col">
									<?php esc_html_e( 'Write', 'taxonomy-csv-import-export' ); ?>
									<?php if ( ! $pro ) : ?>
										<span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span>
									<?php endif; ?>
								</th>
								<th scope="col"><?php esc_html_e( 'Registered by', 'taxonomy-csv-import-export' ); ?></th>
								<th scope="col"><?php esc_html_e( 'MCP status', 'taxonomy-csv-import-export' ); ?></th>
							</tr>
						</thead>
						<?php
						self::render_rows( 'post_types', McpAbilities::selectable_post_types(), $settings['post_types'], $pro );
						self::render_rows( 'taxonomies', McpAbilities::selectable_taxonomies(), $settings['taxonomies'], $pro );
						?>
					</table>
				</div>
				<ul class="taxocsie-mcp__legend taxocsie-ui-hint">
					<li><strong><?php esc_html_e( 'Post types:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'Read: list and get items with their content, terms and shared custom fields. Write: create, update and delete items.', 'taxonomy-csv-import-export' ); ?></li>
					<li><strong><?php esc_html_e( 'Taxonomies:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'Read: list and get terms. Write: create, update and delete terms, and add or remove them on posts.', 'taxonomy-csv-import-export' ); ?></li>
				</ul>
				<?php if ( ! $pro ) : ?>
					<p>
						<?php esc_html_e( 'Reading is free. Creating, updating and deleting posts and terms, and assigning terms to posts, need Pro.', 'taxonomy-csv-import-export' ); ?>
						<a href="<?php echo esc_url( Freemius::get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a>
					</p>
				<?php endif; ?>
			</form>

			<?php self::render_connect( $enabled, $adapter ); ?>

			<div class="taxocsie-ui-bar">
				<span class="taxocsie-ui-bar__note"><?php esc_html_e( 'Write access lets AI change content.', 'taxonomy-csv-import-export' ); ?></span>
				<button type="submit" form="taxocsie-mcp-form" class="button button-primary"><?php esc_html_e( 'Save changes', 'taxonomy-csv-import-export' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Header tabs shared by MCP Abilities and AI Command.
	 *
	 * @return array<int, array{label: string, url: string, active: bool}>
	 */
	public static function tabs( string $current ): array {
		$pages = array(
			McpAbilities::PAGE => __( 'Abilities', 'taxonomy-csv-import-export' ),
			McpCommand::PAGE   => __( 'AI Command', 'taxonomy-csv-import-export' ),
		);
		$tabs  = array();
		foreach ( $pages as $page => $label ) {
			$tabs[] = array(
				'label'  => $label,
				'url'    => admin_url( 'admin.php?page=' . $page ),
				'active' => $page === $current,
			);
		}
		return $tabs;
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

	/**
	 * Table rows for the post types or the taxonomies.
	 *
	 * @param string                                             $group   'post_types' or 'taxonomies'.
	 * @param array<string, \WP_Post_Type|\WP_Taxonomy>          $objects Selectable items.
	 * @param array<string, array{read: bool, write: bool}>      $saved   Saved choices.
	 * @param bool                                               $pro     Whether Pro is active.
	 */
	private static function render_rows( string $group, array $objects, array $saved, bool $pro ): void {
		if ( ! $objects ) {
			return;
		}
		$is_types = 'post_types' === $group;
		$type     = $is_types ? __( 'Post type', 'taxonomy-csv-import-export' ) : __( 'Taxonomy', 'taxonomy-csv-import-export' );
		?>
		<tbody>
			<?php foreach ( $objects as $slug => $object ) : ?>
				<?php
				$read     = ! empty( $saved[ $slug ]['read'] );
				$write    = ! empty( $saved[ $slug ]['write'] );
				$existing = McpAbilities::existing_abilities( $slug, $is_types ? 'post_type' : 'taxonomy' );
				$name     = 'taxocsie_mcp[' . $group . '][' . $slug . ']';
				$label    = $object->labels->name ?? $object->label;
				?>
				<tr>
					<td>
						<?php echo esc_html( $label ); ?>
						<small class="taxocsie-ui-hint"><?php echo esc_html( $slug ); ?></small>
					</td>
					<td><?php echo esc_html( $type ); ?></td>
					<td>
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
					<td>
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
					<td><?php echo esc_html( self::source_label( $object, $is_types ) ); ?></td>
					<td>
						<?php if ( $read || ( $write && $pro ) ) : ?>
							<?php AdminPage::pill( __( 'Shared here', 'taxonomy-csv-import-export' ), 'ok' ); ?>
						<?php elseif ( $existing ) : ?>
							<span title="<?php echo esc_attr( implode( ', ', $existing ) ); ?>">
								<?php
								/* translators: %s: number of abilities. */
								AdminPage::pill( sprintf( _n( 'Has %s ability from another plugin', 'Has %s abilities from another plugin', count( $existing ), 'taxonomy-csv-import-export' ), number_format_i18n( count( $existing ) ) ) );
								?>
							</span>
						<?php else : ?>
							<?php AdminPage::pill( __( 'Not shared', 'taxonomy-csv-import-export' ) ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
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
		<section class="taxocsie-ui-card taxocsie-ui-stack" aria-labelledby="taxocsie-mcp-connect">
			<div>
				<h2 id="taxocsie-mcp-connect"><?php esc_html_e( 'Connect an MCP client', 'taxonomy-csv-import-export' ); ?></h2>
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'With the MCP Adapter active, connect your client to the adapter\'s default server. Use an application password of a user with the right permissions for HTTP connections. The client finds these abilities through the adapter\'s discover and execute tools.', 'taxonomy-csv-import-export' ); ?></p>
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
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'The MCP Adapter is not active, so the first two will not answer yet.', 'taxonomy-csv-import-export' ); ?></p>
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
