<?php
/**
 * Term cloud and term list for any public taxonomy: the [taxocsie_term_cloud] shortcode
 * and the taxocsie/term-cloud block. Part of the Auto Links add-on.
 *
 * Both are registered all the time so saved content stays valid; they print nothing while the add-on is off.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TermCloud {

	private const UNITS      = array( 'px', 'pt', 'em', 'rem', '%' );
	private const POOL_LIMIT = 1000;

	public static function init(): void {
		add_shortcode( 'taxocsie_term_cloud', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ), 20 );
		add_action(
			'widgets_init',
			static function (): void {
				register_widget( TermCloudWidget::class );
			}
		);
	}

	/** @param array<string, mixed>|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		return self::render( shortcode_atts( self::defaults(), is_array( $atts ) ? $atts : array(), 'taxocsie_term_cloud' ) );
	}

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'taxonomy'     => 'post_tag',
			'number'       => 45,
			'orderby'      => 'name',
			'order'        => 'ASC',
			'smallest'     => 12,
			'largest'      => 28,
			'unit'         => 'px',
			'format'       => 'flat',
			'show_count'   => 0,
			'hide_empty'   => 1,
			'min_usage'    => 0,
			'include'      => '',
			'exclude'      => '',
			'parent'       => '',
			'display'      => 'all',
			'post_type'    => '',
			'limit_days'   => 0,
			'current_post' => 0,
			'min_color'    => '',
			'max_color'    => '',
			'title'        => '',
			'empty_text'   => '',
			'class'        => '',
			'link_class'   => '',
		);
	}

	/**
	 * Clean attributes from a shortcode or block.
	 *
	 * @param array<string, mixed> $atts Raw attributes.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $atts ): array {
		$atts       = array_merge( self::defaults(), $atts );
		$orderby    = sanitize_key( (string) $atts['orderby'] );
		$order      = strtoupper( sanitize_key( (string) $atts['order'] ) );
		$unit       = (string) $atts['unit'];
		$display    = sanitize_key( (string) $atts['display'] );
		$smallest   = max( 1, min( 100, (int) $atts['smallest'] ) );
		$largest    = max( $smallest, min( 200, (int) $atts['largest'] ) );
		$classes    = static function ( $value ): string {
			return implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', trim( (string) $value ) ) ?: array() ) ) );
		};
		$post_types = array();
		// A saved widget keeps the cleaned list, a shortcode gives text.
		$type_text = is_array( $atts['post_type'] ) ? implode( ',', array_map( 'strval', $atts['post_type'] ) ) : (string) $atts['post_type'];
		foreach ( preg_split( '/[\s,]+/', $type_text ) ?: array() as $type ) {
			$type = sanitize_key( $type );
			if ( '' !== $type && post_type_exists( $type ) && count( $post_types ) < 10 ) {
				$post_types[ $type ] = $type;
			}
		}
		if ( 'random' === $orderby ) {
			$orderby = 'name';
			$order   = 'RAND';
		}
		return array(
			'taxonomy'     => sanitize_key( (string) $atts['taxonomy'] ),
			'number'       => max( 1, min( 200, (int) $atts['number'] ) ),
			'orderby'      => in_array( $orderby, array( 'count', 'slug', 'custom' ), true ) ? $orderby : 'name',
			'order'        => in_array( $order, array( 'ASC', 'DESC', 'RAND' ), true ) ? $order : 'ASC',
			'smallest'     => $smallest,
			'largest'      => $largest,
			'unit'         => in_array( $unit, self::UNITS, true ) ? $unit : 'px',
			'format'       => 'list' === (string) $atts['format'] ? 'list' : 'flat',
			'show_count'   => filter_var( $atts['show_count'], FILTER_VALIDATE_BOOLEAN ) ? 1 : 0,
			'hide_empty'   => filter_var( $atts['hide_empty'], FILTER_VALIDATE_BOOLEAN ) ? 1 : 0,
			'min_usage'    => max( 0, min( 100000, (int) $atts['min_usage'] ) ),
			'include'      => mb_substr( sanitize_text_field( (string) $atts['include'] ), 0, 500 ),
			'exclude'      => mb_substr( sanitize_text_field( (string) $atts['exclude'] ), 0, 500 ),
			'parent'       => '' === trim( (string) $atts['parent'] ) ? '' : absint( $atts['parent'] ),
			'display'      => in_array( $display, array( 'parents_only', 'children_only' ), true ) ? $display : 'all',
			'post_type'    => array_values( $post_types ),
			'limit_days'   => max( 0, min( 3650, (int) $atts['limit_days'] ) ),
			'current_post' => filter_var( $atts['current_post'], FILTER_VALIDATE_BOOLEAN ) ? 1 : 0,
			'min_color'    => (string) sanitize_hex_color( (string) $atts['min_color'] ),
			'max_color'    => (string) sanitize_hex_color( (string) $atts['max_color'] ),
			'title'        => mb_substr( sanitize_text_field( (string) $atts['title'] ), 0, 150 ),
			'empty_text'   => mb_substr( sanitize_text_field( (string) $atts['empty_text'] ), 0, 200 ),
			'class'        => $classes( $atts['class'] ),
			'link_class'   => $classes( $atts['link_class'] ),
		);
	}

	/**
	 * Terms named by ID, slug or name, separated by commas.
	 *
	 * @return array<int, int>
	 */
	private static function resolve_terms( string $list, string $taxonomy ): array {
		$ids = array();
		foreach ( array_slice( array_filter( array_map( 'trim', explode( ',', $list ) ), 'strlen' ), 0, 50 ) as $token ) {
			if ( ctype_digit( $token ) ) {
				$ids[ (int) $token ] = (int) $token;
				continue;
			}
			$term = get_term_by( 'slug', sanitize_title( $token ), $taxonomy );
			$term = $term instanceof \WP_Term ? $term : get_term_by( 'name', $token, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$ids[ (int) $term->term_id ] = (int) $term->term_id;
			}
		}
		return array_values( $ids );
	}

	/** The post the visitor is reading: the one in the loop, or the queried one on a single page. */
	private static function current_post_id(): int {
		if ( ! in_the_loop() && is_singular() ) {
			return (int) get_queried_object_id();
		}
		return (int) get_the_ID();
	}

	/**
	 * How many published posts of the given types (and, optionally, from the last days) use each term.
	 *
	 * @param array<int, string> $post_types Post types; empty means any.
	 * @return array<int, int> Term ID => post count, most used first.
	 */
	private static function usage_counts( string $taxonomy, array $post_types, int $days ): array {
		global $wpdb;
		$key = 'cloud_' . md5( (string) wp_json_encode( array( $taxonomy, $post_types, $days ) ) ) . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' );
		$hit = wp_cache_get( $key, 'taxocsie' );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$sql  = "SELECT tt.term_id AS term_id, COUNT(DISTINCT p.ID) AS total FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND p.post_status = 'publish'";
		$args = array( $taxonomy );
		if ( $post_types ) {
			$sql .= ' AND p.post_type IN (' . implode( ',', array_fill( 0, count( $post_types ), '%s' ) ) . ')';
			$args = array_merge( $args, $post_types );
		}
		if ( $days > 0 ) {
			$sql   .= ' AND p.post_date_gmt >= %s';
			$args[] = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		}
		$sql .= ' GROUP BY tt.term_id ORDER BY total DESC LIMIT ' . self::POOL_LIMIT;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Cached above; every value is a placeholder.
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (int) $row->term_id ] = (int) $row->total;
		}
		wp_cache_set( $key, $counts, 'taxocsie', 300 );
		return $counts;
	}

	/**
	 * Pick the terms to show: the most used first, cut to the requested number.
	 *
	 * @param array<string, mixed> $atts Clean attributes from sanitize().
	 * @return array<int, array{term:\WP_Term,count:int}>
	 */
	private static function pick_terms( array $atts ): array {
		$taxonomy = (string) $atts['taxonomy'];
		$include  = self::resolve_terms( (string) $atts['include'], $taxonomy );
		$exclude  = self::resolve_terms( (string) $atts['exclude'], $taxonomy );
		if ( ! empty( $atts['current_post'] ) ) {
			// Only the terms the post being read has. "Only these" and "leave out" still narrow them down.
			$post_id  = self::current_post_id();
			$assigned = $post_id ? wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) ) : array();
			if ( is_wp_error( $assigned ) || empty( $assigned ) ) {
				return array();
			}
			$assigned = array_map( 'intval', $assigned );
			$include  = $include ? array_values( array_intersect( $include, $assigned ) ) : $assigned;
			$include  = array_values( array_diff( $include, $exclude ) );
			if ( empty( $include ) ) {
				return array();
			}
		}
		$custom = ! empty( $atts['post_type'] ) || (int) $atts['limit_days'] > 0;
		$query  = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => ! $custom && ! empty( $atts['hide_empty'] ),
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => self::POOL_LIMIT,
			'exclude'    => $exclude,
		);
		$counts = array();
		if ( $custom ) {
			$counts = self::usage_counts( $taxonomy, (array) $atts['post_type'], (int) $atts['limit_days'] );
			if ( $include ) {
				$counts = array_intersect_key( $counts, array_flip( $include ) );
			}
			if ( empty( $counts ) ) {
				return array();
			}
			$query['include'] = array_keys( $counts );
			$query['number']  = 0;
		} elseif ( $include ) {
			$query['include'] = $include;
		}
		if ( 'parents_only' === $atts['display'] ) {
			$query['parent'] = 0;
		} elseif ( '' !== $atts['parent'] ) {
			$query['parent'] = (int) $atts['parent'];
		}

		$terms = get_terms( $query );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$min   = max( (int) $atts['min_usage'], ! empty( $atts['hide_empty'] ) ? 1 : 0 );
		$items = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term || ( 'children_only' === $atts['display'] && 0 === (int) $term->parent ) ) {
				continue;
			}
			$count = $custom ? ( $counts[ (int) $term->term_id ] ?? 0 ) : (int) $term->count;
			if ( $count < $min ) {
				continue;
			}
			$items[] = array(
				'term'  => $term,
				'count' => $count,
			);
		}
		usort(
			$items,
			static function ( array $a, array $b ): int {
				return $b['count'] <=> $a['count'];
			}
		);
		return array_slice( $items, 0, (int) $atts['number'] );
	}

	/** Mix two #rgb or #rrggbb colours. $ratio 0 gives $from, 1 gives $to. */
	private static function mix_colors( string $from, string $to, float $ratio ): string {
		$parse = static function ( string $hex ): array {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		};
		$a     = $parse( $from );
		$b     = $parse( $to );
		$out   = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$out .= str_pad( dechex( (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $ratio ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * Build the cloud or list.
	 *
	 * @param array<string, mixed> $atts Attributes from defaults().
	 */
	public static function render( array $atts ): string {
		if ( ! AddonSettings::is_enabled( 'auto_links' ) ) {
			return '';
		}
		$atts     = self::sanitize( $atts );
		$taxonomy = taxonomy_exists( $atts['taxonomy'] ) ? get_taxonomy( $atts['taxonomy'] ) : false;
		if ( ! $taxonomy instanceof \WP_Taxonomy || ! $taxonomy->public ) {
			return '';
		}
		$items = self::pick_terms( $atts );
		$class = trim( 'taxocsie-term-cloud taxocsie-term-cloud--' . $atts['format'] . ' ' . $atts['class'] );
		if ( empty( $items ) ) {
			return '' === $atts['empty_text'] ? '' : '<div class="' . esc_attr( $class ) . ' taxocsie-term-cloud--empty"><p>' . esc_html( $atts['empty_text'] ) . '</p></div>';
		}

		// Show in the requested order.
		if ( 'RAND' === $atts['order'] ) {
			shuffle( $items );
		} else {
			$direction = 'DESC' === $atts['order'] ? -1 : 1;
			usort(
				$items,
				static function ( array $a, array $b ) use ( $atts, $direction ): int {
					if ( 'count' === $atts['orderby'] ) {
						$result = $a['count'] <=> $b['count'];
					} elseif ( 'slug' === $atts['orderby'] ) {
						$result = strnatcasecmp( $a['term']->slug, $b['term']->slug );
					} elseif ( 'custom' === $atts['orderby'] ) {
						// The order saved by drag and drop in Term Ordering. Terms without one come last, by name.
						$saved_a = get_term_meta( (int) $a['term']->term_id, '_taxocsie_order', true );
						$saved_b = get_term_meta( (int) $b['term']->term_id, '_taxocsie_order', true );
						$result  = ( '' === $saved_a ? PHP_INT_MAX : (int) $saved_a ) <=> ( '' === $saved_b ? PHP_INT_MAX : (int) $saved_b );
						if ( 0 === $result ) {
							$result = strnatcasecmp( remove_accents( $a['term']->name ), remove_accents( $b['term']->name ) );
						}
					} else {
						$result = strnatcasecmp( remove_accents( $a['term']->name ), remove_accents( $b['term']->name ) );
					}
					return $direction * $result;
				}
			);
		}

		$counts = array_column( $items, 'count' );
		$low    = min( $counts );
		$spread = max( $counts ) - $low;
		$colors = '' !== $atts['min_color'] && '' !== $atts['max_color'];
		$links  = array();
		foreach ( $items as $item ) {
			$term = $item['term'];
			$url  = get_term_link( $term );
			if ( is_wp_error( $url ) ) {
				continue;
			}
			$scale = $spread > 0 ? ( $item['count'] - $low ) / $spread : 0.0;
			$size  = round( $atts['smallest'] + ( $atts['largest'] - $atts['smallest'] ) * $scale, 2 );
			$style = 'font-size:' . $size . $atts['unit'] . ';';
			if ( $colors ) {
				$style .= 'color:' . self::mix_colors( $atts['min_color'], $atts['max_color'], $scale ) . ';';
			}
			$count_text = sprintf(
				/* translators: %s: number of items using the term. */
				_n( '%s item', '%s items', $item['count'], 'taxonomy-csv-import-export' ),
				number_format_i18n( $item['count'] )
			);
			$link_class = trim( 'tag-cloud-link taxocsie-term-cloud__link taxocsie-scale-' . (int) round( $scale * 10 ) . ' ' . $atts['link_class'] );
			$links[]    = '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $link_class ) . '" style="' . esc_attr( $style ) . '" aria-label="' . esc_attr( $term->name . ' (' . $count_text . ')' ) . '">'
				. esc_html( $term->name )
				. ( $atts['show_count'] ? ' <span class="tag-link-count">(' . esc_html( number_format_i18n( $item['count'] ) ) . ')</span>' : '' )
				. '</a>';
		}
		if ( empty( $links ) ) {
			return '';
		}

		$body = 'list' === $atts['format']
			? '<ul class="taxocsie-term-cloud__list" role="list"><li>' . implode( '</li><li>', $links ) . '</li></ul>'
			: implode( ' ', $links );
		$head = '' !== $atts['title'] ? '<h3 class="taxocsie-term-cloud__title">' . esc_html( $atts['title'] ) . '</h3>' : '';
		return '<div class="' . esc_attr( $class ) . '">' . $head . $body . '</div>';
	}

	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		$file = TAXOCSIE_ASSETS_DIR_PATH . '/js/term-cloud-block.js';
		wp_register_script(
			'taxocsie-term-cloud-block',
			TAXOCSIE_ASSETS_URI . '/js/term-cloud-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			is_readable( $file ) ? (string) filemtime( $file ) : TAXOCSIE_VERSION,
			true
		);
		$choices = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$choices[] = array(
				'value' => $taxonomy->name,
				'label' => $taxonomy->labels->name,
			);
		}
		wp_localize_script( 'taxocsie-term-cloud-block', 'taxocsieTermCloud', array( 'taxonomies' => $choices ) );
		wp_set_script_translations( 'taxocsie-term-cloud-block', 'taxonomy-csv-import-export', TAXOCSIE_ROOT_DIR_PATH . 'languages' );

		$string = static function ( string $default = '' ): array {
			return array(
				'type'    => 'string',
				'default' => $default,
			);
		};
		$number = static function ( int $default ): array {
			return array(
				'type'    => 'number',
				'default' => $default,
			);
		};
		register_block_type(
			'taxocsie/term-cloud',
			array(
				'editor_script'   => 'taxocsie-term-cloud-block',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'taxonomy'    => $string( 'post_tag' ),
					'number'      => $number( 45 ),
					'orderby'     => $string( 'name' ),
					'order'       => $string( 'ASC' ),
					'smallest'    => $number( 12 ),
					'largest'     => $number( 28 ),
					'format'      => $string( 'flat' ),
					'showCount'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'minUsage'    => $number( 0 ),
					'limitDays'   => $number( 0 ),
					'currentPost' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'display'     => $string( 'all' ),
					'postType'    => $string(),
					'include'     => $string(),
					'exclude'     => $string(),
					'minColor'    => $string(),
					'maxColor'    => $string(),
					'title'       => $string(),
					'emptyText'   => $string(),
				),
			)
		);
	}

	/** @param array<string, mixed> $attributes Block attributes. */
	public static function render_block( array $attributes ): string {
		$html = self::render(
			array(
				'taxonomy'     => $attributes['taxonomy'] ?? 'post_tag',
				'number'       => $attributes['number'] ?? 45,
				'orderby'      => $attributes['orderby'] ?? 'name',
				'order'        => $attributes['order'] ?? 'ASC',
				'smallest'     => $attributes['smallest'] ?? 12,
				'largest'      => $attributes['largest'] ?? 28,
				'format'       => $attributes['format'] ?? 'flat',
				'show_count'   => ! empty( $attributes['showCount'] ),
				'min_usage'    => $attributes['minUsage'] ?? 0,
				'limit_days'   => $attributes['limitDays'] ?? 0,
				'current_post' => ! empty( $attributes['currentPost'] ),
				'display'      => $attributes['display'] ?? 'all',
				'post_type'    => $attributes['postType'] ?? '',
				'include'      => $attributes['include'] ?? '',
				'exclude'      => $attributes['exclude'] ?? '',
				'min_color'    => $attributes['minColor'] ?? '',
				'max_color'    => $attributes['maxColor'] ?? '',
				'title'        => $attributes['title'] ?? '',
				'empty_text'   => $attributes['emptyText'] ?? '',
			)
		);
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
