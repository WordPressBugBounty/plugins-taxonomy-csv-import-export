<?php
/**
 * Auto Links settings page markup. The linking and saved settings live in AutoLinks.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AutoLinksView {

	/**
	 * The Auto Links steps, in order. The pages stay separate; the tabs and the bottom bar lead from one to the next.
	 *
	 * @return array<string, array{label:string,url:string,pro:bool}>
	 */
	private static function flow_steps(): array {
		return array(
			'links'   => array(
				'label' => __( 'Link words', 'taxonomy-csv-import-export' ),
				'url'   => AutoLinks::page_url(),
				'pro'   => false,
			),
			'cloud'   => array(
				'label' => __( 'Term cloud', 'taxonomy-csv-import-export' ),
				'url'   => AutoLinks::url_for( AutoLinks::PAGE_CLOUD ),
				'pro'   => false,
			),
			// Related posts are Pro: the code lives in the premium folder and is missing from the free plugin.
			'related' => array(
				'label' => __( 'Related posts', 'taxonomy-csv-import-export' ),
				'url'   => AutoLinks::url_for( AutoLinks::PAGE_RELATED ),
				'pro'   => ! AutoLinks::related_available(),
			),
			'check'   => array(
				'label' => __( 'Check & results', 'taxonomy-csv-import-export' ),
				'url'   => AutoLinks::page_url( array( 'tab' => 'check' ) ),
				'pro'   => false,
			),
		);
	}

	/**
	 * Shared header with the step tabs, then the notices.
	 *
	 * @param string $title Page title.
	 * @param string $lead  What this step does.
	 * @param string $step  Step key from flow_steps().
	 */
	private static function open_page( string $title, string $lead, string $step ): void {
		$tabs = array();
		foreach ( self::flow_steps() as $key => $tab ) {
			$tab['active'] = $key === $step;
			$tabs[]        = $tab;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice.
		$notice  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$notices = array(
			'saved'         => __( 'Auto Links settings saved.', 'taxonomy-csv-import-export' ),
			'deleted'       => __( 'The set was deleted.', 'taxonomy-csv-import-export' ),
			'clicks_reset'  => __( 'Click counts were cleared.', 'taxonomy-csv-import-export' ),
			'related_saved' => __( 'Related posts settings saved.', 'taxonomy-csv-import-export' ),
		);
		?>
		<div class="wrap taxocsie-ui taxocsie-al" data-unsaved="<?php esc_attr_e( 'You have unsaved changes on this step. Leave without saving?', 'taxonomy-csv-import-export' ); ?>">
			<?php
			AdminPage::header(
				array(
					'title'       => $title,
					'description' => $lead,
					'tabs'        => $tabs,
				)
			);
			?>
			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-success inline"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div>
			<?php elseif ( 'limit' === $notice ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'You can have up to 10 sets.', 'taxonomy-csv-import-export' ); ?></p></div>
			<?php endif; ?>
		<?php
	}

	/**
	 * The bottom bar: which step this is, its own action, and the steps before and after it.
	 *
	 * @param string               $current Current step key.
	 * @param array<string, mixed> $action  Optional: form (form id), label, hint, link (secondary [label, url]).
	 */
	private static function close_page( string $current, array $action = array() ): void {
		$steps = self::flow_steps();
		$keys  = array_keys( $steps );
		$index = (int) array_search( $current, $keys, true );
		$prev  = $keys[ $index - 1 ] ?? '';
		$next  = $keys[ $index + 1 ] ?? '';
		/* translators: 1: current step number, 2: number of steps. */
		$note = sprintf( __( 'Step %1$d of %2$d', 'taxonomy-csv-import-export' ), $index + 1, count( $keys ) );
		if ( ! empty( $action['hint'] ) ) {
			$note .= ' · ' . $action['hint'];
		}
		?>
			<div class="taxocsie-ui-bar">
				<span class="taxocsie-ui-bar__note"><?php echo esc_html( $note ); ?></span>
				<?php if ( '' !== $prev ) : ?>
					<a class="button taxocsie-al__prev-page" href="<?php echo esc_url( $steps[ $prev ]['url'] ); ?>"><?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $action['link'] ) ) : ?>
					<a class="button" href="<?php echo esc_url( (string) $action['link'][1] ); ?>"><?php echo esc_html( (string) $action['link'][0] ); ?></a>
				<?php endif; ?>
				<?php if ( ! empty( $action['form'] ) ) : ?>
					<button type="submit" form="<?php echo esc_attr( (string) $action['form'] ); ?>" class="button button-primary"><?php echo esc_html( (string) $action['label'] ); ?></button>
				<?php endif; ?>
				<?php if ( '' !== $next ) : ?>
					<a class="button taxocsie-al__next-page" href="<?php echo esc_url( $steps[ $next ]['url'] ); ?>">
						<?php
						/* translators: %s: name of the next step, such as Term cloud. */
						echo esc_html( sprintf( __( 'Next: %s', 'taxonomy-csv-import-export' ), $steps[ $next ]['label'] ) );
						?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot access this page.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
	}

	/** Page 1: link words in posts. */
	public static function render(): void {
		self::require_admin();
		$sets = AutoLinks::all_sets();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view routing.
		$set_id = isset( $_GET['set'] ) ? sanitize_key( wp_unslash( $_GET['set'] ) ) : AutoLinks::DEFAULT_SET;
		$set_id = isset( $sets[ $set_id ] ) ? $set_id : AutoLinks::DEFAULT_SET;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view routing.
		$tab = isset( $_GET['tab'] ) && 'check' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'check' : 'settings';
		if ( 'check' === $tab ) {
			self::open_page(
				__( 'Check & results', 'taxonomy-csv-import-export' ),
				__( 'Test a post and see which links get clicked. Nothing here changes your settings.', 'taxonomy-csv-import-export' ),
				'check'
			);
			self::render_check();
			self::render_clicks();
			self::close_page( 'check' );
			return;
		}
		self::open_page(
			__( 'Auto Links', 'taxonomy-csv-import-export' ),
			__( 'Turn words in posts into links to your terms. Your post content is never changed.', 'taxonomy-csv-import-export' ),
			'links'
		);
		?>
			<div class="taxocsie-ui-columns taxocsie-al__columns">
				<?php
				self::render_sets( $sets, $set_id );
				self::render_set_form( $set_id, AutoLinks::settings( $set_id ) );
				self::render_guide( $sets );
				?>
			</div>
		<?php
		self::close_page(
			'links',
			array(
				'form'  => 'taxocsie-al-form',
				'label' => __( 'Save settings', 'taxonomy-csv-import-export' ),
				'hint'  => __( 'Saving keeps every option of this set.', 'taxonomy-csv-import-export' ),
			)
		);
	}

	/**
	 * The list of sets, with a button to add one.
	 *
	 * @param array<string, array<string, mixed>> $sets   All sets.
	 * @param string                              $set_id The set being edited.
	 */
	private static function render_sets( array $sets, string $set_id ): void {
		$is_pro  = AutoLinks::is_pro();
		$upgrade = ! $is_pro && class_exists( 'TaxoCSIE\\Freemius' ) ? Freemius::get_upgrade_url() : '';
		?>
				<section class="taxocsie-ui-card taxocsie-ui-stack taxocsie-al__sets">
					<div>
						<h2><?php esc_html_e( 'Sets', 'taxonomy-csv-import-export' ); ?></h2>
						<p class="taxocsie-ui-hint"><?php echo esc_html( $is_pro ? __( 'Up to 10. Each has its own terms, content types and limits. Sets run in order; text one set links is not linked again by the next.', 'taxonomy-csv-import-export' ) : __( 'Your settings run as one default set. Pro adds more sets, each with its own terms, content types and limits.', 'taxonomy-csv-import-export' ) ); ?></p>
					</div>
					<nav class="taxocsie-ui-chips" aria-label="<?php esc_attr_e( 'Auto Links sets', 'taxonomy-csv-import-export' ); ?>">
						<?php foreach ( $sets as $id => $set ) : ?>
							<a class="taxocsie-al__set<?php echo $id === $set_id ? ' is-active' : ''; ?>" href="<?php echo esc_url( AutoLinks::page_url( array( 'set' => $id ) ) ); ?>"<?php echo $id === $set_id ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $set['name'] . ' · ' . ( empty( $set['enabled'] ) ? __( 'off', 'taxonomy-csv-import-export' ) : __( 'on', 'taxonomy-csv-import-export' ) ) ); ?></a>
						<?php endforeach; ?>
					</nav>
					<?php if ( $is_pro ) : ?>
						<?php \TaxoCSIE\Premium\AutoLinksSets::render_add_button( count( $sets ) ); ?>
					<?php elseif ( '' !== $upgrade ) : ?>
						<a class="button taxocsie-al__add" href="<?php echo esc_url( $upgrade ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( '+ Add a set', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span></a>
					<?php else : ?>
						<span class="button disabled taxocsie-al__add" aria-disabled="true"><?php esc_html_e( '+ Add a set', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span></span>
					<?php endif; ?>
					<?php if ( AutoLinks::DEFAULT_SET !== $set_id ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Delete this set?', 'taxonomy-csv-import-export' ) ); ?>');">
							<input type="hidden" name="action" value="<?php echo esc_attr( AutoLinks::DELETE_ACTION ); ?>">
							<input type="hidden" name="set" value="<?php echo esc_attr( $set_id ); ?>">
							<?php wp_nonce_field( AutoLinks::DELETE_ACTION ); ?>
							<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete this set', 'taxonomy-csv-import-export' ); ?></button>
						</form>
					<?php endif; ?>
				</section>
		<?php
	}

	/** Page 2: show terms as a cloud or list. */
	public static function render_cloud_page(): void {
		self::require_admin();
		self::open_page(
			__( 'Term Cloud', 'taxonomy-csv-import-export' ),
			__( 'Build a tag cloud or list for your site, then copy its shortcode.', 'taxonomy-csv-import-export' ),
			'cloud'
		);
		self::render_cloud();
		self::close_page(
			'cloud',
			array(
				'form'  => 'taxocsie-tc-form',
				'label' => __( 'Update preview', 'taxonomy-csv-import-export' ),
				'hint'  => __( 'Nothing is saved here.', 'taxonomy-csv-import-export' ),
				'link'  => array( __( 'Reset', 'taxonomy-csv-import-export' ), AutoLinks::url_for( AutoLinks::PAGE_CLOUD ) ),
			)
		);
	}

	/** Page 3: related posts. */
	public static function render_related_page(): void {
		self::require_admin();
		self::open_page(
			__( 'Related Posts', 'taxonomy-csv-import-export' ),
			__( 'Suggest more posts to read, without editing posts.', 'taxonomy-csv-import-export' ),
			'related'
		);
		self::render_related();
		self::close_page(
			'related',
			AutoLinks::related_available() ? array(
				'form'  => 'taxocsie-rp-form',
				'label' => __( 'Save changes', 'taxonomy-csv-import-export' ),
			) : array()
		);
	}

	/**
	 * Builder options read from the query string. Read-only preview, nothing is saved.
	 *
	 * @return array<string, mixed>
	 */
	private static function cloud_builder_options(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only preview options.
		$get      = static function ( string $key, string $default = '' ): string {
			return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : $default;
		};
		$taxonomy = sanitize_key( $get( 'taxonomy', 'post_tag' ) );
		$sort     = $get( 'sort', 'name' );
		$options  = array(
			'taxonomy'     => taxonomy_exists( $taxonomy ) ? $taxonomy : 'post_tag',
			'format'       => 'list' === $get( 'format' ) ? 'list' : 'flat',
			'number'       => max( 1, min( 200, (int) $get( 'number', '30' ) ) ),
			'sort'         => in_array( $sort, array( 'name', 'count', 'random' ), true ) ? $sort : 'name',
			'show_count'   => '' !== $get( 'show_count' ) ? 1 : 0,
			'smallest'     => max( 8, min( 40, (int) $get( 'smallest', '12' ) ) ),
			'largest'      => max( 10, min( 72, (int) $get( 'largest', '28' ) ) ),
			'colors'       => '' !== $get( 'colors' ) ? 1 : 0,
			'min_color'    => (string) ( sanitize_hex_color( $get( 'min_color', '#8a94a6' ) ) ?: '#8a94a6' ),
			'max_color'    => (string) ( sanitize_hex_color( $get( 'max_color', '#2271b1' ) ) ?: '#2271b1' ),
			'limit_days'   => max( 0, min( 3650, (int) $get( 'limit_days', '0' ) ) ),
			'current_post' => '' !== $get( 'current_post' ) ? 1 : 0,
		);
		// phpcs:enable
		return $options;
	}

	/**
	 * Shortcode attributes for the builder options. Values equal to the shortcode defaults are left out.
	 *
	 * @param array<string, mixed> $o Builder options.
	 * @return array<string, string>
	 */
	private static function cloud_builder_atts( array $o ): array {
		$sorts    = array(
			'name'   => array( 'name', 'ASC' ),
			'count'  => array( 'count', 'DESC' ),
			'random' => array( 'name', 'RAND' ),
		);
		$atts     = array(
			'taxonomy'     => (string) $o['taxonomy'],
			'format'       => (string) $o['format'],
			'number'       => (string) $o['number'],
			'orderby'      => $sorts[ $o['sort'] ][0],
			'order'        => $sorts[ $o['sort'] ][1],
			'show_count'   => $o['show_count'] ? '1' : '0',
			'smallest'     => (string) $o['smallest'],
			'largest'      => (string) $o['largest'],
			'min_color'    => $o['colors'] ? (string) $o['min_color'] : '',
			'max_color'    => $o['colors'] ? (string) $o['max_color'] : '',
			'limit_days'   => (string) $o['limit_days'],
			'current_post' => $o['current_post'] ? '1' : '0',
		);
		$defaults = TermCloud::defaults();
		foreach ( $atts as $key => $value ) {
			if ( (string) $defaults[ $key ] === $value || ( 'list' === $o['format'] && in_array( $key, array( 'smallest', 'largest', 'min_color', 'max_color' ), true ) ) ) {
				unset( $atts[ $key ] );
			}
		}
		return $atts;
	}

	/** The term cloud page: a shortcode builder with a preview, then the other ways to add it. */
	private static function render_cloud(): void {
		$o         = self::cloud_builder_options();
		$atts      = self::cloud_builder_atts( $o );
		$shortcode = '[taxocsie_term_cloud';
		foreach ( $atts as $key => $value ) {
			$shortcode .= ' ' . $key . '="' . $value . '"';
		}
		$shortcode .= ']';
		// There is no post on this screen, so the preview shows every term; on a post page the shortcode shows only that post's terms.
		$cloud      = TermCloud::render( array_merge( $atts, array( 'current_post' => '0' ) ) );
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		unset( $taxonomies['post_format'] );
		$is_list = 'list' === $o['format'];
		?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" id="taxocsie-tc-form" class="taxocsie-ui-columns is-form-first taxocsie-tc__builder" data-defaults="<?php echo esc_attr( (string) wp_json_encode( TermCloud::defaults() ) ); ?>">
				<div>
					<input type="hidden" name="page" value="<?php echo esc_attr( AutoLinks::PAGE_CLOUD ); ?>">
					<section class="taxocsie-ui-card taxocsie-ui-stack">
						<h2><?php esc_html_e( '1. Choose what to show', 'taxonomy-csv-import-export' ); ?></h2>
						<div class="taxocsie-al__pair">
							<div class="taxocsie-ui-field">
								<label for="taxocsie-tc-taxonomy"><?php esc_html_e( 'Terms from', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie-tc-taxonomy" name="taxonomy">
									<?php foreach ( $taxonomies as $taxonomy ) : ?>
										<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $o['taxonomy'], $taxonomy->name ); ?>><?php echo esc_html( $taxonomy->labels->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="taxocsie-ui-field">
								<label for="taxocsie-tc-number"><?php esc_html_e( 'How many terms', 'taxonomy-csv-import-export' ); ?></label>
								<input type="number" id="taxocsie-tc-number" name="number" min="1" max="200" value="<?php echo esc_attr( (string) $o['number'] ); ?>">
							</div>
						</div>
						<div class="taxocsie-al__pair">
							<div class="taxocsie-ui-field">
								<label for="taxocsie-tc-sort"><?php esc_html_e( 'Order', 'taxonomy-csv-import-export' ); ?></label>
								<select id="taxocsie-tc-sort" name="sort">
									<option value="name" <?php selected( $o['sort'], 'name' ); ?>><?php esc_html_e( 'Alphabetical (A to Z)', 'taxonomy-csv-import-export' ); ?></option>
									<option value="count" <?php selected( $o['sort'], 'count' ); ?>><?php esc_html_e( 'Most used first', 'taxonomy-csv-import-export' ); ?></option>
									<option value="random" <?php selected( $o['sort'], 'random' ); ?>><?php esc_html_e( 'Random', 'taxonomy-csv-import-export' ); ?></option>
								</select>
							</div>
							<div class="taxocsie-ui-field">
								<label for="taxocsie-tc-days"><?php esc_html_e( 'Only recent posts (days)', 'taxonomy-csv-import-export' ); ?></label>
								<input type="number" id="taxocsie-tc-days" name="limit_days" min="0" max="3650" value="<?php echo esc_attr( (string) $o['limit_days'] ); ?>">
								<p class="taxocsie-ui-hint"><?php esc_html_e( '0 means all posts.', 'taxonomy-csv-import-export' ); ?></p>
							</div>
						</div>
						<label class="taxocsie-al__check"><input type="checkbox" name="current_post" value="1" <?php checked( $o['current_post'] ); ?>> <?php esc_html_e( 'Only terms of the current post', 'taxonomy-csv-import-export' ); ?></label>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'On a post page, show just the terms that post has. The preview here shows all terms because this screen has no post.', 'taxonomy-csv-import-export' ); ?></p>
					</section>

					<section class="taxocsie-ui-card taxocsie-ui-stack">
						<h2><?php esc_html_e( '2. Choose the look', 'taxonomy-csv-import-export' ); ?></h2>
						<fieldset class="taxocsie-al__group">
							<legend><?php esc_html_e( 'Style', 'taxonomy-csv-import-export' ); ?></legend>
							<div class="taxocsie-ui-chips">
								<label class="taxocsie-ui-chip"><input type="radio" name="format" value="flat" <?php checked( ! $is_list ); ?>> <span><?php esc_html_e( 'Cloud', 'taxonomy-csv-import-export' ); ?></span></label>
								<label class="taxocsie-ui-chip"><input type="radio" name="format" value="list" <?php checked( $is_list ); ?>> <span><?php esc_html_e( 'List', 'taxonomy-csv-import-export' ); ?></span></label>
							</div>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'In a cloud, terms used more often look bigger.', 'taxonomy-csv-import-export' ); ?></p>
						</fieldset>
						<div class="taxocsie-al__pair taxocsie-tc__cloud-only"<?php echo $is_list ? ' hidden' : ''; ?>>
							<div class="taxocsie-ui-field">
								<span class="taxocsie-al__label"><?php esc_html_e( 'Text size (px)', 'taxonomy-csv-import-export' ); ?></span>
								<span class="taxocsie-al__unit">
									<label class="screen-reader-text" for="taxocsie-tc-smallest"><?php esc_html_e( 'Smallest', 'taxonomy-csv-import-export' ); ?></label>
									<input type="number" id="taxocsie-tc-smallest" name="smallest" min="8" max="40" value="<?php echo esc_attr( (string) $o['smallest'] ); ?>">
									<?php esc_html_e( 'to', 'taxonomy-csv-import-export' ); ?>
									<label class="screen-reader-text" for="taxocsie-tc-largest"><?php esc_html_e( 'Largest', 'taxonomy-csv-import-export' ); ?></label>
									<input type="number" id="taxocsie-tc-largest" name="largest" min="10" max="72" value="<?php echo esc_attr( (string) $o['largest'] ); ?>">
								</span>
								<p class="taxocsie-ui-hint"><?php esc_html_e( 'Least used to most used.', 'taxonomy-csv-import-export' ); ?></p>
							</div>
							<div class="taxocsie-al__group">
								<label class="taxocsie-al__check taxocsie-al__label"><input type="checkbox" name="colors" value="1" <?php checked( $o['colors'] ); ?>> <?php esc_html_e( 'Color by popularity', 'taxonomy-csv-import-export' ); ?></label>
								<span class="taxocsie-al__unit taxocsie-tc__colors">
									<label class="screen-reader-text" for="taxocsie-tc-min-color"><?php esc_html_e( 'Color for least used', 'taxonomy-csv-import-export' ); ?></label>
									<input type="color" id="taxocsie-tc-min-color" name="min_color" value="<?php echo esc_attr( (string) $o['min_color'] ); ?>">
									<?php esc_html_e( 'to', 'taxonomy-csv-import-export' ); ?>
									<label class="screen-reader-text" for="taxocsie-tc-max-color"><?php esc_html_e( 'Color for most used', 'taxonomy-csv-import-export' ); ?></label>
									<input type="color" id="taxocsie-tc-max-color" name="max_color" value="<?php echo esc_attr( (string) $o['max_color'] ); ?>">
								</span>
							</div>
						</div>
						<label class="taxocsie-al__check"><input type="checkbox" name="show_count" value="1" <?php checked( $o['show_count'] ); ?>> <?php esc_html_e( 'Show how many posts use each term', 'taxonomy-csv-import-export' ); ?></label>
					</section>
				</div>
				<div>
					<section class="taxocsie-ui-card taxocsie-ui-stack">
						<h2><?php esc_html_e( 'Preview', 'taxonomy-csv-import-export' ); ?></h2>
						<div class="taxocsie-tc__preview">
							<?php echo '' !== $cloud ? $cloud : '<p class="taxocsie-ui-hint">' . esc_html__( 'No terms to show with these options yet.', 'taxonomy-csv-import-export' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built in TermCloud::render(). ?>
						</div>
						<p class="taxocsie-tc__stale taxocsie-ui-hint" hidden><?php esc_html_e( 'Options changed. Click “Update preview” to see them.', 'taxonomy-csv-import-export' ); ?></p>
						<label class="taxocsie-al__label" for="taxocsie-tc-code"><?php esc_html_e( 'Your shortcode', 'taxonomy-csv-import-export' ); ?></label>
						<div class="taxocsie-tc__code">
							<input type="text" id="taxocsie-tc-code" readonly value="<?php echo esc_attr( $shortcode ); ?>" onclick="this.select();">
							<button type="button" class="button taxocsie-tc__copy" data-done="<?php esc_attr_e( 'Copied!', 'taxonomy-csv-import-export' ); ?>"><?php esc_html_e( 'Copy shortcode', 'taxonomy-csv-import-export' ); ?></button>
						</div>
						<p class="taxocsie-ui-hint"><?php esc_html_e( 'Paste it into any post, page or Shortcode block.', 'taxonomy-csv-import-export' ); ?></p>
					</section>
					<section class="taxocsie-ui-card taxocsie-ui-stack">
						<h2><?php esc_html_e( 'Other ways to add it', 'taxonomy-csv-import-export' ); ?></h2>
						<ul class="taxocsie-al__ways">
							<li><strong><?php esc_html_e( 'Block:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'in the editor, click + and add the "Term Cloud" block. Choose the options on the right.', 'taxonomy-csv-import-export' ); ?></li>
							<li><strong><?php esc_html_e( 'Widget:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'Appearance > Widgets > "Term Cloud (WP Taxonomy Manager)".', 'taxonomy-csv-import-export' ); ?></li>
						</ul>
					</section>
				</div>
			</form>
		<?php
	}

	/**
	 * What one set does right now, in plain words, and what is wrong if it does nothing.
	 *
	 * @param array<string, mixed> $set Settings of one set.
	 * @return array{ok:bool,lines:array<int,string>}
	 */
	public static function describe_set( array $set ): array {
		$labels     = static function ( array $slugs, string $kind ): string {
			$out = array();
			foreach ( $slugs as $slug ) {
				$object = 'taxonomy' === $kind ? get_taxonomy( (string) $slug ) : get_post_type_object( (string) $slug );
				if ( $object ) {
					$out[] = $object->labels->name;
				}
			}
			return implode( ', ', $out );
		};
		$taxonomies = $labels( (array) $set['taxonomies'], 'taxonomy' );
		$post_types = $labels( (array) $set['post_types'], 'post_type' );
		$custom     = count( (array) $set['custom_rules'] );
		$lines      = array();

		if ( empty( $set['enabled'] ) ) {
			return array(
				'ok'    => false,
				'lines' => array( __( 'This set is switched off. Tick "This set is on" and save.', 'taxonomy-csv-import-export' ) ),
			);
		}
		if ( '' === $taxonomies && 0 === $custom ) {
			$lines[] = __( 'Nothing to link yet. In "What to link" tick Tags or Categories, or add a custom keyword.', 'taxonomy-csv-import-export' );
		}
		if ( '' === $post_types ) {
			$lines[] = __( 'No content type chosen. In "Where to add links" tick Posts.', 'taxonomy-csv-import-export' );
		}
		if ( $lines ) {
			return array(
				'ok'    => false,
				'lines' => $lines,
			);
		}
		$count = count( AutoLinks::get_rules( $set ) );
		if ( 0 === $count ) {
			return array(
				'ok'    => false,
				'lines' => array( __( 'No words are ready to link. Your terms may have no posts yet, or they are shorter than the "Shortest term name". Try turning off "Skip terms that have no posts".', 'taxonomy-csv-import-export' ) ),
			);
		}
		/* translators: 1: number of words, 2: content types such as Posts. */
		$lines[] = sprintf( _n( '%1$s word is ready to link in: %2$s.', '%1$s words are ready to link in: %2$s.', $count, 'taxonomy-csv-import-export' ), number_format_i18n( $count ), $post_types );
		return array(
			'ok'    => true,
			'lines' => $lines,
		);
	}

	/**
	 * A short how-to and the live state of every set, so it is clear what to do and whether it works.
	 *
	 * @param array<string, array<string, mixed>> $sets All sets.
	 */
	private static function render_guide( array $sets ): void {
		?>
				<section class="taxocsie-ui-card taxocsie-ui-stack taxocsie-al__status" aria-live="polite">
					<h2><?php esc_html_e( 'Right now', 'taxonomy-csv-import-export' ); ?></h2>
					<?php foreach ( $sets as $id => $set ) : ?>
						<?php $state = self::describe_set( $set ); ?>
						<p class="taxocsie-al__status-row <?php echo $state['ok'] ? 'is-ok' : 'is-problem'; ?>">
							<span class="taxocsie-al__status-name"><?php echo esc_html( (string) $set['name'] ); ?>:</span>
							<span class="taxocsie-al__status-text"><?php echo esc_html( implode( ' ', $state['lines'] ) ); ?></span>
						</p>
					<?php endforeach; ?>
					<?php
					$sample = get_posts(
						array(
							'numberposts' => 1,
							'post_status' => 'publish',
							'post_type'   => (array) ( $sets[ AutoLinks::DEFAULT_SET ]['post_types'] ?: array( 'post' ) ),
						)
					);
					if ( $sample ) :
						?>
						<p><a class="button" href="<?php echo esc_url( get_permalink( $sample[0] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open a post to see the links', 'taxonomy-csv-import-export' ); ?></a></p>
					<?php endif; ?>
					<details class="taxocsie-al__guide">
						<summary><?php esc_html_e( 'How to use Auto Links', 'taxonomy-csv-import-export' ); ?></summary>
						<ol class="taxocsie-al__steps">
							<li><strong><?php esc_html_e( 'Choose what to link.', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'In "What to link" tick Tags (or Categories). Every tag name that appears in a post becomes a link to that tag\'s page.', 'taxonomy-csv-import-export' ); ?></li>
							<li><strong><?php esc_html_e( 'Choose where.', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'In "Where to add links" tick Posts (or Pages).', 'taxonomy-csv-import-export' ); ?></li>
							<li><strong><?php esc_html_e( 'Save, then open a post on your site.', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'The matching words are now links. Nothing is saved inside your posts, so you can change or switch this off any time.', 'taxonomy-csv-import-export' ); ?></li>
						</ol>
						<p><strong><?php esc_html_e( 'Example:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'you have a tag "WordPress". A post that says "I use WordPress every day" shows "WordPress" as a link to your WordPress tag page. By default each page is linked once per post.', 'taxonomy-csv-import-export' ); ?></p>
						<p><strong><?php esc_html_e( 'Link a word to a page you choose:', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'use "Custom keywords" and write one line like  pricing | /pricing/', 'taxonomy-csv-import-export' ); ?></p>
						<p><strong><?php esc_html_e( 'Not sure it works?', 'taxonomy-csv-import-export' ); ?></strong> <?php esc_html_e( 'Go to step 4, "Check & results": type a post ID and see which links it would get.', 'taxonomy-csv-import-export' ); ?></p>
					</details>
				</section>
		<?php
	}

	/** @param array<string, mixed> $settings Settings of one set. */
	private static function render_set_form( string $set_id, array $settings ): void {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		$custom_lines = array();
		foreach ( (array) $settings['custom_rules'] as $rule ) {
			$custom_lines[] = ( $rule['keyword'] ?? '' ) . ' | ' . ( $rule['url'] ?? '' );
		}
		?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="taxocsie-al-form" class="taxocsie-ui-card taxocsie-al__wizard" data-nothing="<?php esc_attr_e( 'Nothing chosen', 'taxonomy-csv-import-export' ); ?>" data-yes="<?php esc_attr_e( 'Yes', 'taxonomy-csv-import-export' ); ?>" data-no="<?php esc_attr_e( 'No', 'taxonomy-csv-import-export' ); ?>" data-unlimited="<?php esc_attr_e( 'No limit', 'taxonomy-csv-import-export' ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( AutoLinks::SAVE_ACTION ); ?>">
				<input type="hidden" name="set" value="<?php echo esc_attr( $set_id ); ?>">
				<?php wp_nonce_field( AutoLinks::SAVE_ACTION ); ?>

				<div class="taxocsie-al__setbar">
					<div class="taxocsie-ui-field">
						<label for="taxocsie-al-name"><?php esc_html_e( 'Set name', 'taxonomy-csv-import-export' ); ?></label>
						<input type="text" id="taxocsie-al-name" name="name" value="<?php echo esc_attr( (string) $settings['name'] ); ?>" maxlength="60">
					</div>
					<label class="taxocsie-al__switch"><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?>> <?php esc_html_e( 'This set is on', 'taxonomy-csv-import-export' ); ?></label>
				</div>

				<ol class="taxocsie-al__stepper" aria-label="<?php esc_attr_e( 'Steps', 'taxonomy-csv-import-export' ); ?>">
					<li><button type="button" data-go="0"><span class="taxocsie-al__num">1</span><span class="taxocsie-al__stepname"><?php esc_html_e( 'What to link', 'taxonomy-csv-import-export' ); ?></span></button></li>
					<li><button type="button" data-go="1"><span class="taxocsie-al__num">2</span><span class="taxocsie-al__stepname"><?php esc_html_e( 'Where', 'taxonomy-csv-import-export' ); ?></span></button></li>
					<li><button type="button" data-go="2"><span class="taxocsie-al__num">3</span><span class="taxocsie-al__stepname"><?php esc_html_e( 'Matching', 'taxonomy-csv-import-export' ); ?></span></button></li>
					<li><button type="button" data-go="3"><span class="taxocsie-al__num">4</span><span class="taxocsie-al__stepname"><?php esc_html_e( 'Style & safety', 'taxonomy-csv-import-export' ); ?></span></button></li>
					<li><button type="button" data-go="4"><span class="taxocsie-al__num">5</span><span class="taxocsie-al__stepname"><?php esc_html_e( 'Review', 'taxonomy-csv-import-export' ); ?></span></button></li>
				</ol>

				<!-- Step 1 -->
				<section class="taxocsie-al__step">
					<h2><?php esc_html_e( 'What do you want to link?', 'taxonomy-csv-import-export' ); ?></h2>
					<p class="taxocsie-ui-hint"><?php esc_html_e( 'Pick where the words come from. Each term name found in a post becomes a link to its archive page.', 'taxonomy-csv-import-export' ); ?></p>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Terms', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'Names from these taxonomies become links to their archive pages.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<fieldset class="taxocsie-al__group" data-sum="taxonomies" data-sum-label="<?php esc_attr_e( 'Link terms from', 'taxonomy-csv-import-export' ); ?>">
							<legend class="screen-reader-text"><?php esc_html_e( 'Link terms from', 'taxonomy-csv-import-export' ); ?></legend>
							<div class="taxocsie-ui-chips">
							<?php foreach ( $taxonomies as $taxonomy ) : ?>
								<label class="taxocsie-ui-chip"><input type="checkbox" name="taxonomies[]" value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php checked( in_array( $taxonomy->name, (array) $settings['taxonomies'], true ) ); ?>> <span><?php echo esc_html( $taxonomy->labels->name ); ?></span></label>
							<?php endforeach; ?>
							</div>
						</fieldset>
					</div>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Your own keywords', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-group__tag"><?php esc_html_e( 'Optional', 'taxonomy-csv-import-export' ); ?></span></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'Link any word to a page you choose.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-ui-field" data-sum="custom_rules" data-sum-label="<?php esc_attr_e( 'Your own keywords', 'taxonomy-csv-import-export' ); ?>">
							<label for="taxocsie-al-custom"><?php esc_html_e( 'Keywords and pages', 'taxonomy-csv-import-export' ); ?></label>
							<textarea id="taxocsie-al-custom" name="custom_rules" rows="4" placeholder="WP Taxonomy Manager | https://example.com/plugin&#10;pricing | /pricing/"><?php echo esc_textarea( implode( "\n", $custom_lines ) ); ?></textarea>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'One per line: keyword | URL. A URL may start with / for a page on this site. Up to 200 lines.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</div>
					<details class="taxocsie-al__more taxocsie-group">
						<summary class="taxocsie-group__head"><span class="taxocsie-group__title"><?php esc_html_e( 'Term filters', 'taxonomy-csv-import-export' ); ?></span> <span class="taxocsie-group__desc"><?php esc_html_e( 'Which terms count, and words to never link.', 'taxonomy-csv-import-export' ); ?></span></summary>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-scope"><?php esc_html_e( 'Which terms', 'taxonomy-csv-import-export' ); ?></label>
							<select id="taxocsie-al-scope" name="scope">
								<option value="all" <?php selected( $settings['scope'], 'all' ); ?>><?php esc_html_e( 'Any term, even if the post does not use it', 'taxonomy-csv-import-export' ); ?></option>
								<option value="assigned" <?php selected( $settings['scope'], 'assigned' ); ?>><?php esc_html_e( 'Only terms assigned to the post', 'taxonomy-csv-import-export' ); ?></option>
							</select>
						</div>
						<div class="taxocsie-al__check-row">
							<label><input type="checkbox" name="hide_empty" value="1" <?php checked( ! empty( $settings['hide_empty'] ) ); ?>> <?php esc_html_e( 'Skip terms that have no posts', 'taxonomy-csv-import-export' ); ?></label>
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-usage"><?php esc_html_e( 'Minimum posts a term needs', 'taxonomy-csv-import-export' ); ?></label>
							<span class="taxocsie-al__unit"><input type="number" id="taxocsie-al-usage" name="min_usage" min="0" max="1000" value="<?php echo esc_attr( (string) $settings['min_usage'] ); ?>"> <?php esc_html_e( 'posts (0 = any)', 'taxonomy-csv-import-export' ); ?></span>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Link only terms that are used enough to have a useful archive page.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-excluded"><?php esc_html_e( 'Never link these words', 'taxonomy-csv-import-export' ); ?></label>
							<textarea id="taxocsie-al-excluded" name="excluded" rows="3"><?php echo esc_textarea( implode( "\n", (array) $settings['excluded'] ) ); ?></textarea>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'One per line or separated by commas.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</details>
				</section>

				<!-- Step 2 -->
				<section class="taxocsie-al__step">
					<h2><?php esc_html_e( 'Where should links appear?', 'taxonomy-csv-import-export' ); ?></h2>
					<p class="taxocsie-ui-hint"><?php esc_html_e( 'Links are added to the content of these types. A single post can be switched on or off in its own editor.', 'taxonomy-csv-import-export' ); ?></p>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Content types', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'The main content of these types gets links.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<fieldset class="taxocsie-al__group" data-sum="post_types" data-sum-label="<?php esc_attr_e( 'Add links in', 'taxonomy-csv-import-export' ); ?>">
							<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'taxonomy-csv-import-export' ); ?></legend>
							<div class="taxocsie-ui-chips">
							<?php foreach ( $post_types as $post_type ) : ?>
								<label class="taxocsie-ui-chip"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, (array) $settings['post_types'], true ) ); ?>> <span><?php echo esc_html( $post_type->labels->name ); ?></span></label>
							<?php endforeach; ?>
							</div>
						</fieldset>
					</div>
					<details class="taxocsie-al__more taxocsie-group">
						<summary class="taxocsie-group__head"><span class="taxocsie-group__title"><?php esc_html_e( 'More places to link', 'taxonomy-csv-import-export' ); ?></span> <span class="taxocsie-group__desc"><?php esc_html_e( 'Excerpts, titles and custom fields.', 'taxonomy-csv-import-export' ); ?></span></summary>
						<div class="taxocsie-al__check-row">
							<label><input type="checkbox" name="in_excerpt" value="1" <?php checked( ! empty( $settings['in_excerpt'] ) ); ?>> <?php esc_html_e( 'Also link post excerpts (archives, search, lists)', 'taxonomy-csv-import-export' ); ?></label>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'If your theme wraps a whole post card in a link, links inside it can look odd. Check one archive page after turning this on.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__check-row">
							<label><input type="checkbox" name="in_title" value="1" <?php checked( ! empty( $settings['in_title'] ) ); ?>> <?php esc_html_e( 'Also link the post title on its own page', 'taxonomy-csv-import-export' ); ?></label>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Not every theme suits a link inside the title. Check the page after turning this on. Never used in the page head.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-fields"><?php esc_html_e( 'Custom fields', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-fields" name="custom_fields" value="<?php echo esc_attr( implode( ', ', (array) $settings['custom_fields'] ) ); ?>" placeholder="intro_text, summary">
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Meta keys of text fields to link on the post page. Only plain text and HTML are linked; saved data never changes. Use the key your theme or field plugin reads.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</details>
				</section>

				<!-- Step 3 -->
				<section class="taxocsie-al__step">
					<h2><?php esc_html_e( 'How should words be matched?', 'taxonomy-csv-import-export' ); ?></h2>
					<p class="taxocsie-ui-hint"><?php esc_html_e( 'The defaults suit most sites. Change them only if you need to.', 'taxonomy-csv-import-export' ); ?></p>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Word matching', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'How a word in a post must match a term name.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-ui-field" data-sum="boundary" data-sum-label="<?php esc_attr_e( 'Match', 'taxonomy-csv-import-export' ); ?>">
							<label for="taxocsie-al-boundary"><?php esc_html_e( 'Match', 'taxonomy-csv-import-export' ); ?></label>
							<select id="taxocsie-al-boundary" name="boundary">
								<option value="whole" <?php selected( $settings['boundary'], 'whole' ); ?>><?php esc_html_e( 'Whole words only', 'taxonomy-csv-import-export' ); ?></option>
								<option value="start" <?php selected( $settings['boundary'], 'start' ); ?>><?php esc_html_e( 'Word beginnings (inflected forms too)', 'taxonomy-csv-import-export' ); ?></option>
							</select>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Word beginnings also links a word that continues after the keyword, such as a Bengali suffix.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</div>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Limits', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'Too many links make a post hard to read.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__pair">
							<div class="taxocsie-ui-field" data-sum="max_per_target" data-sum-label="<?php esc_attr_e( 'Same page linked at most', 'taxonomy-csv-import-export' ); ?>">
								<label for="taxocsie-al-target"><?php esc_html_e( 'Links to the same page', 'taxonomy-csv-import-export' ); ?></label>
								<span class="taxocsie-al__unit"><input type="number" id="taxocsie-al-target" name="max_per_target" min="1" max="10" value="<?php echo esc_attr( (string) $settings['max_per_target'] ); ?>"> <?php esc_html_e( 'at most per post', 'taxonomy-csv-import-export' ); ?></span>
							</div>
							<div class="taxocsie-ui-field" data-sum="max_total" data-sum-label="<?php esc_attr_e( 'Links per post', 'taxonomy-csv-import-export' ); ?>">
								<label for="taxocsie-al-total"><?php esc_html_e( 'Links per post', 'taxonomy-csv-import-export' ); ?></label>
								<span class="taxocsie-al__unit"><input type="number" id="taxocsie-al-total" name="max_total" min="0" max="100" value="<?php echo esc_attr( (string) $settings['max_total'] ); ?>"> <?php esc_html_e( 'at most (0 = no limit)', 'taxonomy-csv-import-export' ); ?></span>
							</div>
						</div>
					</div>
					<details class="taxocsie-al__more taxocsie-group">
						<summary class="taxocsie-group__head"><span class="taxocsie-group__title"><?php esc_html_e( 'Fine tuning', 'taxonomy-csv-import-export' ); ?></span> <span class="taxocsie-group__desc"><?php esc_html_e( 'Shortest term name and letter case.', 'taxonomy-csv-import-export' ); ?></span></summary>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-min"><?php esc_html_e( 'Shortest term name', 'taxonomy-csv-import-export' ); ?></label>
							<span class="taxocsie-al__unit"><input type="number" id="taxocsie-al-min" name="min_length" min="1" max="50" value="<?php echo esc_attr( (string) $settings['min_length'] ); ?>"> <?php esc_html_e( 'characters', 'taxonomy-csv-import-export' ); ?></span>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Short names link too often. Custom keywords are not affected.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__check-row">
							<label><input type="checkbox" name="case_sensitive" value="1" <?php checked( ! empty( $settings['case_sensitive'] ) ); ?>> <?php esc_html_e( 'Match upper and lower case exactly', 'taxonomy-csv-import-export' ); ?></label>
						</div>
					</details>
				</section>

				<!-- Step 4 -->
				<section class="taxocsie-al__step">
					<h2><?php esc_html_e( 'How should links look, and what stays unlinked?', 'taxonomy-csv-import-export' ); ?></h2>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Link behaviour', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'What happens when a reader clicks a link.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__check-row" data-sum="new_tab" data-sum-label="<?php esc_attr_e( 'Open in a new tab', 'taxonomy-csv-import-export' ); ?>">
							<label><input type="checkbox" name="new_tab" value="1" <?php checked( ! empty( $settings['new_tab'] ) ); ?>> <?php esc_html_e( 'Open links in a new tab', 'taxonomy-csv-import-export' ); ?></label>
						</div>
						<div class="taxocsie-al__check-row" data-sum="nofollow" data-sum-label="<?php esc_attr_e( 'nofollow', 'taxonomy-csv-import-export' ); ?>">
							<label><input type="checkbox" name="nofollow" value="1" <?php checked( ! empty( $settings['nofollow'] ) ); ?>> <?php esc_html_e( 'Add rel="nofollow"', 'taxonomy-csv-import-export' ); ?></label>
						</div>
					</div>
					<div class="taxocsie-group">
						<div class="taxocsie-group__head">
							<h3 class="taxocsie-group__title"><?php esc_html_e( 'Safe areas', 'taxonomy-csv-import-export' ); ?></h3>
							<p class="taxocsie-group__desc"><?php esc_html_e( 'Existing links, code, buttons, captions and form fields are never changed.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__check-row" data-sum="skip_headings" data-sum-label="<?php esc_attr_e( 'Skip headings', 'taxonomy-csv-import-export' ); ?>">
							<label><input type="checkbox" name="skip_headings" value="1" <?php checked( ! empty( $settings['skip_headings'] ) ); ?>> <?php esc_html_e( 'Do not link inside headings', 'taxonomy-csv-import-export' ); ?></label>
						</div>
					</div>

					<details class="taxocsie-al__more taxocsie-group">
						<summary class="taxocsie-group__head"><span class="taxocsie-group__title"><?php esc_html_e( 'Link style & tracking', 'taxonomy-csv-import-export' ); ?></span> <span class="taxocsie-group__desc"><?php esc_html_e( 'CSS class, hover text and click counts. Links always have the class taxocsie-auto-link.', 'taxonomy-csv-import-export' ); ?></span></summary>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-class"><?php esc_html_e( 'Extra CSS class', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-class" name="link_class" value="<?php echo esc_attr( (string) $settings['link_class'] ); ?>" placeholder="my-link">
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-title"><?php esc_html_e( 'Hover text (title attribute)', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-title" name="title_template" value="<?php echo esc_attr( (string) $settings['title_template'] ); ?>" placeholder="<?php /* translators: %s: linked word. */ esc_attr_e( 'More about %s', 'taxonomy-csv-import-export' ); ?>">
							<p class="taxocsie-ui-hint"><?php /* translators: %s: literal placeholder, keep as is. */ esc_html_e( '%s becomes the linked word. Leave empty for no hover text.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-al__check-row">
							<label><input type="checkbox" name="track_clicks" value="1" <?php checked( ! empty( $settings['track_clicks'] ) ); ?>> <?php esc_html_e( 'Count clicks on these links', 'taxonomy-csv-import-export' ); ?></label>
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Keeps only the word, its address, a total and the last click time. No visitor data, IP addresses or cookies. Adds a very small script to your pages.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</details>

					<details class="taxocsie-al__more taxocsie-group">
						<summary class="taxocsie-group__head"><span class="taxocsie-group__title"><?php esc_html_e( 'Keep more things unlinked', 'taxonomy-csv-import-export' ); ?></span> <span class="taxocsie-group__desc"><?php esc_html_e( 'HTML elements, classes, blocks and shortcodes to skip.', 'taxonomy-csv-import-export' ); ?></span></summary>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-skip-tags"><?php esc_html_e( 'More HTML elements', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-skip-tags" name="skip_tags" value="<?php echo esc_attr( implode( ', ', (array) $settings['skip_tags'] ) ); ?>" placeholder="blockquote, table, li">
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-skip-selectors"><?php esc_html_e( 'CSS classes and IDs', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-skip-selectors" name="skip_selectors" value="<?php echo esc_attr( implode( ', ', (array) $settings['skip_selectors'] ) ); ?>" placeholder=".no-links, #disclaimer">
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Everything inside an element with one of these classes or IDs is left alone.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-skip-blocks"><?php esc_html_e( 'Blocks', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-skip-blocks" name="skip_blocks" value="<?php echo esc_attr( implode( ', ', (array) $settings['skip_blocks'] ) ); ?>" placeholder="quote, pullquote, my-plugin/box">
						</div>
						<div class="taxocsie-ui-field">
							<label for="taxocsie-al-skip-shortcodes"><?php esc_html_e( 'Shortcodes', 'taxonomy-csv-import-export' ); ?></label>
							<input type="text" id="taxocsie-al-skip-shortcodes" name="skip_shortcodes" value="<?php echo esc_attr( implode( ', ', (array) $settings['skip_shortcodes'] ) ); ?>" placeholder="gallery, my_form">
							<p class="taxocsie-ui-hint"><?php esc_html_e( 'Block names without a slash mean core blocks. Separate with commas or spaces. Blocks and shortcodes skipped by any set are skipped by all sets.', 'taxonomy-csv-import-export' ); ?></p>
						</div>
					</details>
				</section>

				<!-- Step 5 (shown only with the small script) -->
				<section class="taxocsie-al__step taxocsie-al__review">
					<h2><?php esc_html_e( 'Review and save', 'taxonomy-csv-import-export' ); ?></h2>
					<p class="taxocsie-ui-hint"><?php esc_html_e( 'This is what will happen. Use a step above to change anything, then save.', 'taxonomy-csv-import-export' ); ?></p>
					<div class="taxocsie-al__summary" aria-live="polite" data-edit="<?php esc_attr_e( 'Edit', 'taxonomy-csv-import-export' ); ?>"></div>
				</section>
				<div class="taxocsie-al__stepnav">
					<button type="button" class="button taxocsie-al__back" hidden>← <?php esc_html_e( 'Back', 'taxonomy-csv-import-export' ); ?></button>
					<span class="taxocsie-al__progress" aria-live="polite"></span>
					<button type="button" class="button taxocsie-al__next" hidden><?php esc_html_e( 'Next', 'taxonomy-csv-import-export' ); ?> →</button>
				</div>
			</form>
		<?php
	}

	/**
	 * Show which links a post would get from every set that is on, without changing anything.
	 */
	private static function render_check(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check; the post is permission checked below.
		$post_id = isset( $_GET['check_post'] ) ? absint( wp_unslash( $_GET['check_post'] ) ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;
		?>
		<section class="taxocsie-ui-card taxocsie-ui-stack">
			<div>
				<h2><?php esc_html_e( 'Test a post', 'taxonomy-csv-import-export' ); ?></h2>
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'See which links a post would receive from all sets that are on, with the saved settings. Nothing is changed.', 'taxonomy-csv-import-export' ); ?></p>
			</div>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="taxocsie-ui-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( AutoLinks::PAGE ); ?>">
				<input type="hidden" name="tab" value="check">
				<div class="taxocsie-ui-field">
					<label for="taxocsie-al-post"><?php esc_html_e( 'Post ID', 'taxonomy-csv-import-export' ); ?></label>
					<input type="number" min="1" id="taxocsie-al-post" name="check_post" value="<?php echo $post_id ? esc_attr( (string) $post_id ) : ''; ?>" placeholder="123" required>
				</div>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Test this post', 'taxonomy-csv-import-export' ); ?></button>
			</form>
			<?php
			if ( $post_id ) {
				if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post_id ) ) {
					echo '<p>' . esc_html__( 'That post was not found, or you cannot edit it.', 'taxonomy-csv-import-export' ) . '</p></section>';
					return;
				}
				$html   = wpautop( do_blocks( (string) $post->post_content ) );
				$report = array();
				AutoLinks::apply_sets( $html, $post, 'content', '', $report );
				echo '<p><strong>' . esc_html( get_the_title( $post ) ) . '</strong></p>';
				if ( 'disabled' === AutoLinks::post_status( $post_id ) ) {
					echo '<p>' . esc_html__( 'Auto Links is switched off for this post.', 'taxonomy-csv-import-export' ) . '</p>';
				} elseif ( empty( $report ) ) {
					echo '<p>' . esc_html__( 'No links would be added. Check that a set is on and that its content types include this post, or set the post to always link.', 'taxonomy-csv-import-export' ) . '</p>';
				} else {
					?>
					<div class="taxocsie-ui-scroll">
						<table class="widefat taxocsie-al__report">
							<thead><tr><th><?php esc_html_e( 'Keyword', 'taxonomy-csv-import-export' ); ?></th><th><?php esc_html_e( 'Links to', 'taxonomy-csv-import-export' ); ?></th><th><?php esc_html_e( 'Times', 'taxonomy-csv-import-export' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $report as $keyword => $row ) : ?>
								<tr><td><?php echo esc_html( (string) $keyword ); ?></td><td><a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['url'] ); ?></a></td><td><?php echo esc_html( number_format_i18n( (int) $row['count'] ) ); ?></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php
				}
			}
			?>
		</section>
		<?php
	}

	/** Click counts, shown once a set counts clicks or some were counted. */
	private static function render_clicks(): void {
		$rows = AutoLinksStats::top( 50 );
		if ( empty( $rows ) && ! AutoLinksStats::is_tracking() ) {
			return;
		}
		?>
		<section class="taxocsie-ui-card taxocsie-ui-stack" id="taxocsie-clicks">
			<h2><?php esc_html_e( 'Link clicks', 'taxonomy-csv-import-export' ); ?></h2>
			<?php if ( empty( $rows ) ) : ?>
				<p class="taxocsie-ui-hint"><?php esc_html_e( 'No clicks counted yet.', 'taxonomy-csv-import-export' ); ?></p>
			<?php else : ?>
				<div class="taxocsie-ui-scroll">
					<table class="widefat taxocsie-al__report">
						<thead><tr><th><?php esc_html_e( 'Keyword', 'taxonomy-csv-import-export' ); ?></th><th><?php esc_html_e( 'Links to', 'taxonomy-csv-import-export' ); ?></th><th><?php esc_html_e( 'Clicks', 'taxonomy-csv-import-export' ); ?></th><th><?php esc_html_e( 'Last click', 'taxonomy-csv-import-export' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr><td><?php echo esc_html( $row['k'] ); ?></td><td><a href="<?php echo esc_url( $row['u'] ); ?>"><?php echo esc_html( $row['u'] ); ?></a></td><td><?php echo esc_html( number_format_i18n( (int) $row['c'] ) ); ?></td><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['t'] ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( __( 'Clear all click counts?', 'taxonomy-csv-import-export' ) ); ?>');">
					<input type="hidden" name="action" value="<?php echo esc_attr( AutoLinksStats::RESET_ACTION ); ?>">
					<?php wp_nonce_field( AutoLinksStats::RESET_ACTION ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Clear click counts', 'taxonomy-csv-import-export' ); ?></button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/** The Related posts step. The settings form is Pro and lives in the premium folder. */
	private static function render_related(): void {
		if ( AutoLinks::related_available() ) {
			\TaxoCSIE\Premium\RelatedPosts::render_settings();
			return;
		}
		$upgrade = class_exists( 'TaxoCSIE\\Freemius' ) ? Freemius::get_upgrade_url() : '';
		?>
		<section class="taxocsie-ui-card taxocsie-ui-stack">
			<h2><?php esc_html_e( 'Related posts', 'taxonomy-csv-import-export' ); ?> <span class="taxocsie-action-pro"><?php esc_html_e( 'PRO', 'taxonomy-csv-import-export' ); ?></span></h2>
			<p><?php esc_html_e( 'Suggest posts that share the most terms with the one being read. Pro adds the automatic list after your content, the [taxocsie_related_posts] shortcode and the Related Posts block, with a heading, number of posts, taxonomies to match, featured image, date and excerpt.', 'taxonomy-csv-import-export' ); ?></p>
			<?php if ( '' !== $upgrade ) : ?>
				<div class="taxocsie-ui-actions"><a class="button button-primary" href="<?php echo esc_url( $upgrade ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'taxonomy-csv-import-export' ); ?></a></div>
			<?php endif; ?>
		</section>
		<?php
	}
}
