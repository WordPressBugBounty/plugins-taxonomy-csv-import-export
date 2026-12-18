<?php
/**
 * Floating help button and help panel on plugin screens.
 *
 * The panel only shows information: links to the documentation and the
 * contact page, and the site details to copy into a message. Nothing is
 * sent from the site.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SupportRequest {
	private const DOCS_URL    = 'https://wp-taxonomy-manager.com/docs/';
	private const CONTACT_URL = 'https://wp-taxonomy-manager.com/contact/';

	public static function init(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_footer', array( __CLASS__, 'render' ) );
	}

	/** Plugin screens only; the in-page frame is skipped because its outer page shows the button. */
	private static function is_visible(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$embedded = isset( $_GET['taxocsie_embed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['taxocsie_embed'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return ! $embedded && isset( Menu::navigation_pages()[ $page ] );
	}

	private static function docs_url(): string {
		/**
		 * Filters the documentation link in the help panel.
		 *
		 * @param string $url Documentation URL.
		 */
		$url = apply_filters( 'taxocsie_support_docs_url', self::DOCS_URL );
		return is_string( $url ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
	}

	private static function contact_url(): string {
		/**
		 * Filters the contact page link in the help panel.
		 *
		 * @param string $url Contact page URL.
		 */
		$url = apply_filters( 'taxocsie_support_contact_url', self::CONTACT_URL );
		return is_string( $url ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
	}

	/**
	 * Site details people can copy into a support message.
	 *
	 * @return array<string, string> Label => value.
	 */
	public static function site_details(): array {
		return array(
			__( 'Site', 'taxonomy-csv-import-export' )     => home_url( '/' ),
			__( 'Plugin version', 'taxonomy-csv-import-export' ) => defined( 'TAXOCSIE_VERSION' ) ? TAXOCSIE_VERSION : '',
			__( 'Plan', 'taxonomy-csv-import-export' )     => Freemius::can_use_premium_code() ? 'Pro' : 'Free',
			__( 'WordPress', 'taxonomy-csv-import-export' ) => get_bloginfo( 'version' ),
			__( 'PHP', 'taxonomy-csv-import-export' )      => PHP_VERSION,
			__( 'Language', 'taxonomy-csv-import-export' ) => get_locale(),
		);
	}

	/** The site details as plain "Label: value" lines. */
	public static function site_details_text(): string {
		$lines = array();
		foreach ( self::site_details() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	public static function enqueue(): void {
		if ( ! self::is_visible() ) {
			return;
		}
		$style  = TAXOCSIE_ASSETS_DIR_PATH . '/css/support.css';
		$script = TAXOCSIE_ASSETS_DIR_PATH . '/js/support.js';
		wp_enqueue_style( 'taxocsie-support', TAXOCSIE_ASSETS_URI . '/css/support.css', array(), (string) filemtime( $style ) );
		wp_enqueue_script( 'taxocsie-support', TAXOCSIE_ASSETS_URI . '/js/support.js', array(), (string) filemtime( $script ), true );
		wp_localize_script(
			'taxocsie-support',
			'taxocsieSupport',
			array(
				'contactUrl' => self::contact_url(),
				'copied'     => __( 'Copied', 'taxonomy-csv-import-export' ),
				'copy'       => __( 'Copy details', 'taxonomy-csv-import-export' ),
			)
		);
	}

	private static function icon(): string {
		return '<svg class="taxocsie-support-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">'
			. '<path d="M5.2 10.4a6.8 6.8 0 0 1 13.6 0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>'
			. '<rect x="3.6" y="9.2" width="3.2" height="5.4" rx="1.6" fill="currentColor"/>'
			. '<rect x="17.2" y="9.2" width="3.2" height="5.4" rx="1.6" fill="currentColor"/>'
			. '<circle cx="12" cy="10.6" r="4.1" fill="currentColor"/>'
			. '<path d="M18.8 14c0 1.7-1.4 2.6-3.2 2.6h-1.4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>'
			. '<rect x="11.2" y="15.8" width="3.2" height="1.6" rx=".8" fill="currentColor"/>'
			. '<path d="M4.4 22.4c.7-2.9 3.8-4.4 7.6-4.4s6.9 1.5 7.6 4.4z" fill="currentColor"/>'
			. '</svg>';
	}

	public static function render(): void {
		if ( ! self::is_visible() ) {
			return;
		}
		$docs    = self::docs_url();
		$contact = self::contact_url();
		?>
		<button type="button" class="taxocsie-support-launcher" aria-haspopup="dialog" aria-controls="taxocsie-support-dialog" data-support-open>
			<?php echo self::icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?>
			<span class="taxocsie-support-launcher__label"><?php esc_html_e( 'Help', 'taxonomy-csv-import-export' ); ?></span>
		</button>

		<dialog id="taxocsie-support-dialog" class="taxocsie-support" aria-labelledby="taxocsie-support-title">
			<div class="taxocsie-support__header">
				<span class="taxocsie-support__icon"><?php echo self::icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup. ?></span>
				<div>
					<h2 id="taxocsie-support-title"><?php esc_html_e( 'Need help?', 'taxonomy-csv-import-export' ); ?></h2>
					<p><?php esc_html_e( 'Most answers are in the documentation. For anything else, contact us from our website.', 'taxonomy-csv-import-export' ); ?></p>
				</div>
				<button type="button" class="taxocsie-support__close" data-support-close aria-label="<?php esc_attr_e( 'Close', 'taxonomy-csv-import-export' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</div>

			<div class="taxocsie-support__body">
				<?php if ( '' !== $docs ) : ?>
					<a class="taxocsie-support__link" href="<?php echo esc_url( $docs ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-book" aria-hidden="true"></span>
						<span><strong><?php esc_html_e( 'Read the documentation', 'taxonomy-csv-import-export' ); ?></strong><?php esc_html_e( 'Step-by-step guides for every screen.', 'taxonomy-csv-import-export' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( '' !== $contact ) : ?>
					<a class="taxocsie-support__link" href="<?php echo esc_url( $contact ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
						<span><strong><?php esc_html_e( 'Contact us', 'taxonomy-csv-import-export' ); ?></strong><?php esc_html_e( 'Send your question from our contact page. We reply by email.', 'taxonomy-csv-import-export' ); ?></span>
					</a>
				<?php endif; ?>

				<div class="taxocsie-support__details">
					<label for="taxocsie-support-details"><?php esc_html_e( 'Your site details', 'taxonomy-csv-import-export' ); ?></label>
					<p class="taxocsie-support__hint"><?php esc_html_e( 'Add these to your message so we can help faster. Nothing is sent from here.', 'taxonomy-csv-import-export' ); ?></p>
					<textarea id="taxocsie-support-details" rows="6" readonly data-support-details><?php echo esc_textarea( self::site_details_text() ); ?></textarea>
				</div>
			</div>

			<div class="taxocsie-support__actions">
				<button type="button" class="taxocsie-support__button" data-support-copy><?php esc_html_e( 'Copy details', 'taxonomy-csv-import-export' ); ?></button>
				<button type="button" class="taxocsie-support__button taxocsie-support__button--primary" data-support-close><?php esc_html_e( 'Close', 'taxonomy-csv-import-export' ); ?></button>
			</div>
		</dialog>
		<?php
	}
}
