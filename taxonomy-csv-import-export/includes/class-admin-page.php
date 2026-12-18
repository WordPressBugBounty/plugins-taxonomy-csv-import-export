<?php
/** The page header shared by every WP Taxonomy Manager admin screen. */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the white header bar: title, one-line description, actions and tabs.
 * Its look lives in assets/css/admin-ui.css. Print it first inside an element
 * with the "taxocsie-ui" class.
 */
final class AdminPage {

	/**
	 * Print the header.
	 *
	 * @param array{title: string, description?: string, pro?: bool, actions?: callable, tabs?: array<int,array{label: string, url: string, active?: bool, pro?: bool}>} $args Header parts. "actions" prints its own escaped markup.
	 */
	public static function header( array $args ): void {
		$description = (string) ( $args['description'] ?? '' );
		$tabs        = (array) ( $args['tabs'] ?? array() );
		?>
		<header class="taxocsie-page-header<?php echo $tabs ? ' has-tabs' : ''; ?>">
			<div class="taxocsie-page-header__top">
				<div class="taxocsie-page-header__text">
					<h1><?php echo esc_html( $args['title'] ); ?><?php self::pro_badge( ! empty( $args['pro'] ) ); ?></h1>
					<?php if ( '' !== $description ) : ?>
						<p><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( isset( $args['actions'] ) && is_callable( $args['actions'] ) ) : ?>
					<div class="taxocsie-page-header__actions"><?php call_user_func( $args['actions'] ); ?></div>
				<?php endif; ?>
			</div>
			<?php if ( $tabs ) : ?>
				<nav class="taxocsie-page-header__tabs" aria-label="<?php echo esc_attr( $args['title'] ); ?>">
					<?php foreach ( $tabs as $tab ) : ?>
						<a class="taxocsie-page-header__tab<?php echo empty( $tab['active'] ) ? '' : ' is-active'; ?>" href="<?php echo esc_url( $tab['url'] ); ?>"<?php echo empty( $tab['active'] ) ? '' : ' aria-current="page"'; ?>><?php echo esc_html( $tab['label'] ); ?><?php self::pro_badge( ! empty( $tab['pro'] ) ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</header>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Print the progress line of a screen that works in steps.
	 *
	 * @param string[] $labels  Step names in order.
	 * @param int      $current Current step, counted from 1.
	 */
	public static function steps( array $labels, int $current ): void {
		echo '<ol class="taxocsie-ui-steps">';
		foreach ( array_values( $labels ) as $index => $label ) {
			$number = $index + 1;
			echo '<li' . ( $number <= $current ? ' class="is-done"' : '' ) . ( $number === $current ? ' aria-current="step"' : '' ) . '>' . esc_html( $number . '. ' . $label ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Print a status label.
	 *
	 * @param string $text Visible text.
	 * @param string $tone One of ok, high, medium, low.
	 */
	public static function pill( string $text, string $tone = 'low' ): void {
		echo '<span class="taxocsie-ui-pill is-' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function pro_badge( bool $show ): void {
		if ( $show ) {
			echo ' <span class="taxocsie-action-pro">' . esc_html( __( 'PRO', 'taxonomy-csv-import-export' ) ) . '</span>';
		}
	}
}
