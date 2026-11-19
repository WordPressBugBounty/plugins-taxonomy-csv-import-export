<?php
/**
 * Classic widget for the term cloud, for themes that still use widget areas.
 * Block themes can use the Term Cloud block instead; both draw the same output.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TermCloudWidget extends \WP_Widget {

	public function __construct() {
		parent::__construct(
			'taxocsie_term_cloud',
			__( 'Term Cloud (WP Taxonomy Manager)', 'taxonomy-csv-import-export' ),
			array(
				'classname'   => 'widget_taxocsie_term_cloud',
				'description' => __( 'The most used terms of a taxonomy as a cloud or a list.', 'taxonomy-csv-import-export' ),
			)
		);
	}

	/** @return array<string, mixed> */
	private static function defaults(): array {
		return array_merge(
			TermCloud::defaults(),
			array(
				'title'  => __( 'Popular terms', 'taxonomy-csv-import-export' ),
				'number' => 20,
			)
		);
	}

	/**
	 * @param array<string, mixed> $args     Widget area arguments.
	 * @param array<string, mixed> $instance Saved settings.
	 */
	public function widget( $args, $instance ): void {
		$instance = wp_parse_args( (array) $instance, self::defaults() );
		$title    = (string) $instance['title'];
		// The theme prints the widget title, so the cloud itself does not.
		$instance['title'] = '';
		$html              = TermCloud::render( $instance );
		if ( '' === $html ) {
			return;
		}
		echo wp_kses_post( $args['before_widget'] ?? '' );
		if ( '' !== $title ) {
			echo wp_kses_post( ( $args['before_title'] ?? '' ) . apply_filters( 'widget_title', $title, $instance, $this->id_base ) . ( $args['after_title'] ?? '' ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built in TermCloud::render().
		echo wp_kses_post( $args['after_widget'] ?? '' );
	}

	/**
	 * @param array<string, mixed> $new_instance New values.
	 * @param array<string, mixed> $old_instance Old values.
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		unset( $old_instance );
		$clean          = TermCloud::sanitize( (array) $new_instance );
		$clean['title'] = isset( $new_instance['title'] ) ? sanitize_text_field( (string) $new_instance['title'] ) : '';
		return $clean;
	}

	/** @param array<string, mixed> $instance Saved settings. */
	public function form( $instance ): string {
		$instance   = wp_parse_args( (array) $instance, self::defaults() );
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$text       = function ( string $key, string $label, string $type = 'text' ) use ( $instance ): void {
			?>
			<p><label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" type="<?php echo esc_attr( $type ); ?>" value="<?php echo esc_attr( (string) $instance[ $key ] ); ?>"></p>
			<?php
		};
		$text( 'title', __( 'Title', 'taxonomy-csv-import-export' ) );
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'taxonomy' ) ); ?>"><?php esc_html_e( 'Taxonomy', 'taxonomy-csv-import-export' ); ?></label>
		<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'taxonomy' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'taxonomy' ) ); ?>">
			<?php foreach ( $taxonomies as $taxonomy ) : ?>
				<option value="<?php echo esc_attr( $taxonomy->name ); ?>" <?php selected( $instance['taxonomy'], $taxonomy->name ); ?>><?php echo esc_html( $taxonomy->labels->name ); ?></option>
			<?php endforeach; ?>
		</select></p>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'current_post' ) ); ?>" value="1" <?php checked( ! empty( $instance['current_post'] ) ); ?>> <?php esc_html_e( 'Only terms of the current post', 'taxonomy-csv-import-export' ); ?></label></p>
		<?php
		$text( 'number', __( 'Number of terms', 'taxonomy-csv-import-export' ), 'number' );
		$text( 'min_usage', __( 'Minimum posts per term', 'taxonomy-csv-import-export' ), 'number' );
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'format' ) ); ?>"><?php esc_html_e( 'Layout', 'taxonomy-csv-import-export' ); ?></label>
		<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'format' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'format' ) ); ?>">
			<option value="flat" <?php selected( $instance['format'], 'flat' ); ?>><?php esc_html_e( 'Cloud', 'taxonomy-csv-import-export' ); ?></option>
			<option value="list" <?php selected( $instance['format'], 'list' ); ?>><?php esc_html_e( 'List', 'taxonomy-csv-import-export' ); ?></option>
		</select></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>"><?php esc_html_e( 'Sort by', 'taxonomy-csv-import-export' ); ?></label>
		<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'orderby' ) ); ?>">
			<option value="name" <?php selected( $instance['orderby'], 'name' ); ?>><?php esc_html_e( 'Name', 'taxonomy-csv-import-export' ); ?></option>
			<option value="count" <?php selected( $instance['orderby'], 'count' ); ?>><?php esc_html_e( 'Number of posts', 'taxonomy-csv-import-export' ); ?></option>
			<option value="custom" <?php selected( $instance['orderby'], 'custom' ); ?>><?php esc_html_e( 'Saved drag-and-drop order', 'taxonomy-csv-import-export' ); ?></option>
		</select></p>
		<p><label><input type="checkbox" name="<?php echo esc_attr( $this->get_field_name( 'show_count' ) ); ?>" value="1" <?php checked( ! empty( $instance['show_count'] ) ); ?>> <?php esc_html_e( 'Show post counts', 'taxonomy-csv-import-export' ); ?></label></p>
		<?php
		$text( 'min_color', __( 'Colour for the least used (hex, optional)', 'taxonomy-csv-import-export' ) );
		$text( 'max_color', __( 'Colour for the most used (hex, optional)', 'taxonomy-csv-import-export' ) );
		return '';
	}
}
