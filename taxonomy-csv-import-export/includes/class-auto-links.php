<?php
/**
 * Auto Links add-on: link keywords in post content to term archives or custom URLs.
 *
 * Links are added when a post is displayed. Nothing is written to the post, so turning the
 * add-on off, or changing a rule, changes every page at once and leaves no stray markup behind.
 *
 * A site can keep several "sets". Each set has its own taxonomies, post types, limits and places
 * (content, excerpts, titles, custom fields). Sets run one after the other; text that an earlier set
 * linked is never linked again by a later one.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AutoLinks {

	public const PAGE          = 'taxonomy-csv-import-export-auto-links';
	public const PAGE_CLOUD    = 'taxonomy-csv-import-export-term-cloud';
	public const PAGE_RELATED  = 'taxonomy-csv-import-export-related-posts';
	public const SAVE_ACTION   = 'taxocsie_save_auto_links';
	public const ADD_ACTION    = 'taxocsie_add_auto_links_set';
	public const DELETE_ACTION = 'taxocsie_delete_auto_links_set';
	/** Older single switch ("do not link this post"). Still honoured. */
	public const META_OFF = '_taxocsie_auto_links_off';
	/** Per-post override: "enabled" links this post even if its type is not selected, "disabled" never does. */
	public const META_STATUS = '_taxocsie_auto_links_status';
	/** The default set. Extra sets live in SETS_OPTION. */
	public const OPTION      = 'taxocsie_auto_links';
	public const SETS_OPTION = 'taxocsie_auto_links_sets';
	public const DEFAULT_SET = 'default';

	/** Comment markers that keep text out of linking. Added around chosen blocks and shortcodes. */
	private const MARK_START = '<!--taxocsie-skip-start-->';
	private const MARK_END   = '<!--taxocsie-skip-end-->';

	private const REV_OPTION    = 'taxocsie_auto_links_rev';
	private const CACHE_PREFIX  = 'taxocsie_al_rules_';
	private const NONCE_METABOX = 'taxocsie_auto_links_metabox';
	private const RULE_LIMIT    = 1500;
	private const TERM_LIMIT    = 1000;
	private const CONTENT_LIMIT = 400000;
	private const CUSTOM_LIMIT  = 200;
	private const LIST_LIMIT    = 30;

	/** Elements whose text is never linked. Headings are added by the "skip headings" option. */
	private const SKIP_TAGS = array( 'a', 'script', 'style', 'code', 'pre', 'kbd', 'samp', 'button', 'textarea', 'select', 'option', 'label', 'svg', 'math', 'iframe', 'noscript', 'title', 'head', 'figcaption' );

	/** Elements with no closing tag; a class or id on them can never hide text. */
	private const VOID_TAGS = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr' );

	/** @var array<int, array{blocks:array<int,string>,shortcodes:array<int,string>}|false> What to mark, one entry per running the_content. */
	private static $marking = array();

	/** @var bool Guards against get_post_metadata calling itself. */
	private static $in_meta = false;

	public static function init(): void {
		// Keep the rules cache fresh even while the add-on is off, so switching it on never shows stale links.
		add_action( 'created_term', array( __CLASS__, 'bump_revision' ) );
		add_action( 'edited_term', array( __CLASS__, 'bump_revision' ) );
		add_action( 'delete_term', array( __CLASS__, 'bump_revision' ) );

		if ( ! AddonSettings::is_enabled( 'auto_links' ) ) {
			return;
		}
		add_filter( 'the_content', array( __CLASS__, 'start_marking' ), 1 );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_filter( 'the_content', array( __CLASS__, 'finish_marking' ), 99 );
		add_filter( 'render_block', array( __CLASS__, 'mark_block' ), 10, 2 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'mark_shortcode' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'filter_excerpt' ), 20, 2 );
		add_filter( 'the_title', array( __CLASS__, 'filter_title' ), 20, 2 );
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_meta' ), 20, 5 );
		// Elementor builds page content without the_content.
		add_filter( 'elementor/frontend/the_content', array( __CLASS__, 'filter_content' ), 20 );
		TermAutoLinkKeywords::init();
		AutoLinksStats::init();
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 19 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* -------------------------------------------------------
		Settings and sets
	------------------------------------------------------- */

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'name'            => __( 'Default', 'taxonomy-csv-import-export' ),
			'enabled'         => 1,
			'taxonomies'      => array( 'post_tag' ),
			'post_types'      => array( 'post' ),
			'scope'           => 'all',
			'boundary'        => 'whole',
			'min_length'      => 3,
			'min_usage'       => 0,
			'max_per_target'  => 1,
			'max_total'       => 10,
			'case_sensitive'  => 0,
			'hide_empty'      => 1,
			'in_excerpt'      => 0,
			'in_title'        => 0,
			'custom_fields'   => array(),
			'skip_headings'   => 1,
			'skip_tags'       => array(),
			'skip_selectors'  => array(),
			'skip_blocks'     => array(),
			'skip_shortcodes' => array(),
			'new_tab'         => 0,
			'nofollow'        => 0,
			'track_clicks'    => 0,
			'link_class'      => '',
			'title_template'  => '',
			'custom_rules'    => array(),
			'excluded'        => array(),
		);
	}

	/**
	 * Settings of one set (the default set when no ID is given), merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings( string $set_id = self::DEFAULT_SET ): array {
		if ( self::DEFAULT_SET === $set_id ) {
			$saved = get_option( self::OPTION, array() );
		} else {
			$sets  = get_option( self::SETS_OPTION, array() );
			$saved = is_array( $sets ) && isset( $sets[ $set_id ] ) && is_array( $sets[ $set_id ] ) ? $sets[ $set_id ] : array();
		}
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Every set, the default one first.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all_sets(): array {
		$sets = array( self::DEFAULT_SET => self::settings() );
		if ( self::is_pro() ) {
			// Extra sets are Pro. Saved ones stay in the database and come back with a licence.
			$sets += Premium\AutoLinksSets::extra();
		}
		return $sets;
	}

	/** Whether several sets are available (Pro code present and licensed). The default set is always free. */
	public static function is_pro(): bool {
		return class_exists( 'TaxoCSIE\\Premium\\AutoLinksSets' ) && Premium\AutoLinksSets::is_pro();
	}

	/** Whether the Related posts step is available (Pro code present and licensed). */
	public static function related_available(): bool {
		return class_exists( 'TaxoCSIE\\Premium\\RelatedPosts' ) && Premium\RelatedPosts::is_pro();
	}

	/** @return array<string, array<string, mixed>> Sets that are switched on. */
	public static function active_sets(): array {
		return array_filter(
			self::all_sets(),
			static function ( array $set ): bool {
				return ! empty( $set['enabled'] );
			}
		);
	}

	/** Save one set. The default set keeps using the original option so older sites and code keep working. */
	public static function save_set( string $set_id, array $settings ): bool {
		if ( self::DEFAULT_SET === $set_id ) {
			update_option( self::OPTION, $settings, false );
			self::bump_revision();
			return true;
		}
		// Extra sets are Pro and live in the premium folder.
		return self::is_pro() && Premium\AutoLinksSets::save( $set_id, $settings );
	}

	public static function delete_set( string $set_id ): bool {
		return self::DEFAULT_SET !== $set_id && self::is_pro() && Premium\AutoLinksSets::delete( $set_id );
	}

	/**
	 * Clean settings from a form submission.
	 *
	 * @param array<string, mixed> $raw Unslashed request values.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( array $raw ): array {
		$taxonomies = array();
		foreach ( (array) ( $raw['taxonomies'] ?? array() ) as $slug ) {
			$slug = is_scalar( $slug ) ? sanitize_key( (string) $slug ) : '';
			if ( '' !== $slug && taxonomy_exists( $slug ) && count( $taxonomies ) < 10 ) {
				$taxonomies[ $slug ] = $slug;
			}
		}
		$post_types = array();
		foreach ( (array) ( $raw['post_types'] ?? array() ) as $slug ) {
			$slug = is_scalar( $slug ) ? sanitize_key( (string) $slug ) : '';
			if ( '' !== $slug && post_type_exists( $slug ) && count( $post_types ) < 20 ) {
				$post_types[ $slug ] = $slug;
			}
		}
		$scope    = isset( $raw['scope'] ) && is_scalar( $raw['scope'] ) ? sanitize_key( (string) $raw['scope'] ) : 'all';
		$boundary = isset( $raw['boundary'] ) && is_scalar( $raw['boundary'] ) ? sanitize_key( (string) $raw['boundary'] ) : 'whole';
		$number   = static function ( $value, int $min, int $max, int $fallback ): int {
			return is_scalar( $value ) && is_numeric( $value ) ? max( $min, min( $max, (int) $value ) ) : $fallback;
		};
		$text     = static function ( string $key ) use ( $raw ): string {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		};
		$name     = trim( mb_substr( sanitize_text_field( $text( 'name' ) ), 0, 60 ) );

		return array(
			'name'            => '' !== $name ? $name : __( 'Default', 'taxonomy-csv-import-export' ),
			'enabled'         => ! empty( $raw['enabled'] ) ? 1 : 0,
			'taxonomies'      => array_values( $taxonomies ),
			'post_types'      => array_values( $post_types ),
			'scope'           => in_array( $scope, array( 'all', 'assigned' ), true ) ? $scope : 'all',
			'boundary'        => in_array( $boundary, array( 'whole', 'start' ), true ) ? $boundary : 'whole',
			'min_length'      => $number( $raw['min_length'] ?? null, 1, 50, 3 ),
			'min_usage'       => $number( $raw['min_usage'] ?? null, 0, 1000, 0 ),
			'max_per_target'  => $number( $raw['max_per_target'] ?? null, 1, 10, 1 ),
			'max_total'       => $number( $raw['max_total'] ?? null, 0, 100, 10 ),
			'case_sensitive'  => ! empty( $raw['case_sensitive'] ) ? 1 : 0,
			'hide_empty'      => ! empty( $raw['hide_empty'] ) ? 1 : 0,
			'in_excerpt'      => ! empty( $raw['in_excerpt'] ) ? 1 : 0,
			'in_title'        => ! empty( $raw['in_title'] ) ? 1 : 0,
			'custom_fields'   => self::parse_token_list( $text( 'custom_fields' ), '/^[A-Za-z0-9_\-]{1,60}$/', false ),
			'skip_headings'   => ! empty( $raw['skip_headings'] ) ? 1 : 0,
			'skip_tags'       => self::parse_token_list( $text( 'skip_tags' ), '/^[a-z][a-z0-9]{0,15}$/', true ),
			'skip_selectors'  => self::parse_token_list( $text( 'skip_selectors' ), '/^[.#][A-Za-z0-9_\-]{1,50}$/', false ),
			'skip_blocks'     => self::parse_token_list( $text( 'skip_blocks' ), '/^[a-z0-9\-]+(?:\/[a-z0-9\-]+)?$/', true ),
			'skip_shortcodes' => self::parse_token_list( $text( 'skip_shortcodes' ), '/^[A-Za-z0-9_\-]+$/', false ),
			'new_tab'         => ! empty( $raw['new_tab'] ) ? 1 : 0,
			'nofollow'        => ! empty( $raw['nofollow'] ) ? 1 : 0,
			'track_clicks'    => ! empty( $raw['track_clicks'] ) ? 1 : 0,
			'link_class'      => implode( ' ', self::parse_token_list( $text( 'link_class' ), '/^[A-Za-z_][A-Za-z0-9_\-]{0,40}$/', false, '/[\s,]+/' ) ),
			'title_template'  => mb_substr( sanitize_text_field( $text( 'title_template' ) ), 0, 100 ),
			'custom_rules'    => self::parse_custom_rules( $text( 'custom_rules' ) ),
			'excluded'        => self::parse_keyword_list( $text( 'excluded' ) ),
		);
	}

	/**
	 * Split text into tokens (lines, commas or spaces) and keep those that match a pattern.
	 *
	 * @return array<int, string>
	 */
	private static function parse_token_list( string $text, string $pattern, bool $lowercase, string $split = '/[\s,]+/' ): array {
		$out = array();
		foreach ( preg_split( $split, $text ) ?: array() as $token ) {
			$token = trim( sanitize_text_field( $token ) );
			$token = $lowercase ? strtolower( $token ) : $token;
			if ( '' !== $token && 1 === preg_match( $pattern, $token ) ) {
				$out[ $token ] = $token;
			}
			if ( count( $out ) >= self::LIST_LIMIT ) {
				break;
			}
		}
		return array_values( $out );
	}

	/**
	 * Read "keyword | URL" lines. Lines with no keyword or an unusable URL are dropped.
	 *
	 * @return array<int, array{keyword:string,url:string}>
	 */
	public static function parse_custom_rules( string $text ): array {
		$rules = array();
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		foreach ( false === $lines ? array() : $lines as $line ) {
			$pos = strpos( $line, '|' );
			if ( false === $pos ) {
				continue;
			}
			$keyword = trim( sanitize_text_field( substr( $line, 0, $pos ) ) );
			$url     = self::normalize_url( trim( substr( $line, $pos + 1 ) ) );
			if ( '' === $keyword || '' === $url || mb_strlen( $keyword ) > 100 ) {
				continue;
			}
			if ( ! isset( $rules[ mb_strtolower( $keyword ) ] ) ) {
				$rules[ mb_strtolower( $keyword ) ] = array(
					'keyword' => $keyword,
					'url'     => $url,
				);
			}
			if ( count( $rules ) >= self::CUSTOM_LIMIT ) {
				break;
			}
		}
		return array_values( $rules );
	}

	/** @return array<int, string> Keywords from lines or commas. */
	public static function parse_keyword_list( string $text ): array {
		$out   = array();
		$parts = preg_split( '/[\r\n,]+/', $text );
		foreach ( false === $parts ? array() : $parts as $part ) {
			$part = trim( sanitize_text_field( $part ) );
			if ( '' !== $part && mb_strlen( $part ) <= 100 ) {
				$out[ mb_strtolower( $part ) ] = $out[ mb_strtolower( $part ) ] ?? $part;
			}
			if ( count( $out ) >= self::CUSTOM_LIMIT ) {
				break;
			}
		}
		return array_values( $out );
	}

	/** Only http(s) URLs and site-relative paths are linked. */
	public static function normalize_url( string $url ): string {
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			return esc_url_raw( home_url( $url ) );
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/* -------------------------------------------------------
		Rules
	------------------------------------------------------- */

	public static function bump_revision(): void {
		update_option( self::REV_OPTION, (string) microtime( true ), false );
	}

	/**
	 * Keywords and where they link, longest keyword first so "New York City" wins over "New York".
	 *
	 * @param array<string, mixed> $settings Settings from settings().
	 * @return array<int, array{keyword:string,url:string,term_id:int,taxonomy:string}>
	 */
	public static function get_rules( array $settings ): array {
		$key    = self::CACHE_PREFIX . md5( (string) wp_json_encode( $settings ) . '|' . (string) get_option( self::REV_OPTION, '' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rules = self::build_rules( $settings );
		set_transient( $key, $rules, 12 * HOUR_IN_SECONDS );
		return $rules;
	}

	/** @return array<int, array{keyword:string,url:string,term_id:int,taxonomy:string}> */
	public static function build_rules( array $settings ): array {
		$min       = (int) $settings['min_length'];
		$min_usage = (int) ( $settings['min_usage'] ?? 0 );
		$excluded  = array();
		foreach ( (array) $settings['excluded'] as $word ) {
			$excluded[ mb_strtolower( (string) $word ) ] = true;
		}

		$rules    = array();
		$synonyms = array();
		foreach ( (array) $settings['custom_rules'] as $rule ) {
			$keyword = (string) ( $rule['keyword'] ?? '' );
			$url     = (string) ( $rule['url'] ?? '' );
			if ( '' === $keyword || '' === $url || isset( $excluded[ mb_strtolower( $keyword ) ] ) ) {
				continue;
			}
			$rules[] = array(
				'keyword'  => $keyword,
				'url'      => $url,
				'term_id'  => 0,
				'taxonomy' => '',
			);
		}

		foreach ( (array) $settings['taxonomies'] as $taxonomy ) {
			$object = taxonomy_exists( (string) $taxonomy ) ? get_taxonomy( (string) $taxonomy ) : false;
			if ( ! $object instanceof \WP_Taxonomy || ! $object->public ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $object->name,
					'hide_empty' => ! empty( $settings['hide_empty'] ),
					'number'     => self::TERM_LIMIT,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			if ( ! empty( $terms ) ) {
				update_termmeta_cache( wp_list_pluck( $terms, 'term_id' ) );
			}
			foreach ( $terms as $term ) {
				$name = trim( html_entity_decode( (string) $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( '' === $name || mb_strlen( $name ) < $min || ( $min_usage > 0 && (int) $term->count < $min_usage ) || isset( $excluded[ mb_strtolower( $name ) ] ) ) {
					continue;
				}
				// "Never link this term" is set on the term's own edit screen.
				if ( TermAutoLinkKeywords::is_disabled( (int) $term->term_id ) ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) || '' === (string) $link ) {
					continue;
				}
				$rules[] = array(
					'keyword'  => $name,
					'url'      => (string) $link,
					'term_id'  => (int) $term->term_id,
					'taxonomy' => $object->name,
				);
				// Extra keywords for this term link to the same place. They are added after every term name below, so a real term name wins a clash.
				foreach ( TermAutoLinkKeywords::get( (int) $term->term_id ) as $extra ) {
					if ( ! isset( $excluded[ mb_strtolower( $extra ) ] ) ) {
						$synonyms[] = array(
							'keyword'  => $extra,
							'url'      => (string) $link,
							'term_id'  => (int) $term->term_id,
							'taxonomy' => $object->name,
						);
					}
				}
			}
		}

		$rules = array_merge( $rules, $synonyms );
		// The first rule for a keyword wins: custom rules, then term names (most used first), then extra keywords.
		$unique = array();
		foreach ( $rules as $rule ) {
			$id = mb_strtolower( $rule['keyword'] );
			if ( ! isset( $unique[ $id ] ) ) {
				$unique[ $id ] = $rule;
			}
		}
		$rules = array_values( $unique );
		usort(
			$rules,
			static function ( array $a, array $b ): int {
				return mb_strlen( $b['keyword'] ) <=> mb_strlen( $a['keyword'] );
			}
		);

		/**
		 * Filters the Auto Links rules before they are cached.
		 *
		 * @param array<int, array{keyword:string,url:string,term_id:int,taxonomy:string}> $rules    Rules, longest keyword first.
		 * @param array<string, mixed>                                                      $settings Auto Links settings.
		 */
		$rules = apply_filters( 'taxocsie_auto_links_rules', $rules, $settings );
		return array_slice( is_array( $rules ) ? array_values( $rules ) : array(), 0, self::RULE_LIMIT );
	}

	/**
	 * The rule behind a link that was clicked, if any tracking set has it. Used to ignore made-up clicks.
	 *
	 * @return array{keyword:string,url:string}|null
	 */
	public static function find_tracked_rule( string $keyword, string $url ): ?array {
		foreach ( self::active_sets() as $set ) {
			if ( empty( $set['track_clicks'] ) ) {
				continue;
			}
			foreach ( self::get_rules( $set ) as $rule ) {
				if ( esc_url_raw( $rule['url'] ) === esc_url_raw( $url ) && 0 === strcasecmp( $rule['keyword'], $keyword ) ) {
					return array(
						'keyword' => $rule['keyword'],
						'url'     => $rule['url'],
					);
				}
			}
		}
		return null;
	}

	/* -------------------------------------------------------
		Linking
	------------------------------------------------------- */

	/**
	 * Link keywords in an HTML string.
	 *
	 * Only text is changed. Tags, attributes, comments, existing links, code, scripts, chosen elements
	 * (by tag, class or id), chosen blocks and shortcodes, and (optionally) headings are left alone.
	 * Words are matched as whole words using Unicode letters, so scripts such as Bengali work; the
	 * "start" boundary also matches inflected forms that continue after the keyword.
	 *
	 * @param string                                                                      $html    HTML, such as post content.
	 * @param array<int, array{keyword:string,url:string,term_id?:int,taxonomy?:string}> $rules   Rules, longest keyword first.
	 * @param array<string, mixed>                                                        $options Settings from settings(), plus optional current_url.
	 * @param array<string, array{url:string,count:int}>|null                            $report  Receives keyword, URL and how many times it was linked.
	 */
	public static function link_html( string $html, array $rules, array $options, ?array &$report = null ): string {
		$report = array();
		if ( '' === trim( $html ) || empty( $rules ) ) {
			return str_replace( array( self::MARK_START, self::MARK_END ), '', $html );
		}

		$case_sensitive = ! empty( $options['case_sensitive'] );
		$max_per_target = max( 1, (int) ( $options['max_per_target'] ?? 1 ) );
		$max_total      = max( 0, (int) ( $options['max_total'] ?? 0 ) );
		$current_url    = isset( $options['current_url'] ) ? untrailingslashit( (string) $options['current_url'] ) : '';
		$new_tab        = ! empty( $options['new_tab'] );
		$nofollow       = ! empty( $options['nofollow'] );
		$track          = ! empty( $options['track_clicks'] );
		$extra_class    = trim( (string) ( $options['link_class'] ?? '' ) );
		$title_template = (string) ( $options['title_template'] ?? '' );
		$trailing       = 'start' === ( $options['boundary'] ?? 'whole' ) ? '' : '(?![\p{L}\p{M}\p{N}_])';

		$map      = array();
		$patterns = array();
		foreach ( $rules as $rule ) {
			$keyword = (string) ( $rule['keyword'] ?? '' );
			$url     = (string) ( $rule['url'] ?? '' );
			if ( '' === $keyword || '' === $url || ( '' !== $current_url && untrailingslashit( $url ) === $current_url ) ) {
				continue;
			}
			// Text in HTML has "&" written as "&amp;", so match that spelling too.
			foreach ( array_unique( array( $keyword, str_replace( '&', '&amp;', $keyword ) ) ) as $variant ) {
				$id = $case_sensitive ? $variant : mb_strtolower( $variant );
				if ( isset( $map[ $id ] ) ) {
					continue;
				}
				$map[ $id ] = array(
					'keyword' => $keyword,
					'url'     => $url,
				);
				$patterns[] = preg_quote( $variant, '/' );
			}
		}
		if ( empty( $patterns ) ) {
			return str_replace( array( self::MARK_START, self::MARK_END ), '', $html );
		}

		// "&" and "#" before a match would put it inside an entity such as &nbsp; or &#8217;.
		$regex = '/(?<![\p{L}\p{M}\p{N}_&#])(?:' . implode( '|', $patterns ) . ')' . $trailing . '/u' . ( $case_sensitive ? '' : 'i' );

		$skip = array_flip( self::SKIP_TAGS );
		if ( ! empty( $options['skip_headings'] ) ) {
			foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $heading ) {
				$skip[ $heading ] = true;
			}
		}
		foreach ( (array) ( $options['skip_tags'] ?? array() ) as $tag_name ) {
			$skip[ strtolower( (string) $tag_name ) ] = true;
		}
		$skip_classes = array();
		$skip_ids     = array();
		foreach ( (array) ( $options['skip_selectors'] ?? array() ) as $selector ) {
			$selector = (string) $selector;
			if ( '.' === ( $selector[0] ?? '' ) ) {
				$skip_classes[ substr( $selector, 1 ) ] = true;
			} elseif ( '#' === ( $selector[0] ?? '' ) ) {
				$skip_ids[ substr( $selector, 1 ) ] = true;
			}
		}

		$parts = preg_split( '/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return str_replace( array( self::MARK_START, self::MARK_END ), '', $html );
		}

		$depth    = array();
		$inside   = 0;
		$selected = array(); // Elements skipped because of a class or id: name and nesting depth.
		$counts   = array();
		$total    = 0;
		$failed   = false;
		$void     = array_flip( self::VOID_TAGS );

		foreach ( $parts as $index => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( 1 === $index % 2 ) {
				if ( self::MARK_START === $part ) {
					++$inside;
				} elseif ( self::MARK_END === $part ) {
					$inside = max( 0, $inside - 1 );
				} elseif ( 0 !== strpos( $part, '<!--' ) && preg_match( '/^<\s*(\/)?\s*([a-zA-Z][a-zA-Z0-9:-]*)/', $part, $tag ) ) {
					$name    = strtolower( $tag[2] );
					$closing = '/' === $tag[1];
					$self    = '/>' === substr( rtrim( $part ), -2 );

					// Keep counting inside an element that was skipped because of its class or id.
					if ( $selected && end( $selected )['name'] === $name && ! isset( $void[ $name ] ) && ! $self ) {
						$top = count( $selected ) - 1;
						if ( $closing ) {
							--$selected[ $top ]['depth'];
							if ( $selected[ $top ]['depth'] <= 0 ) {
								array_pop( $selected );
								$inside = max( 0, $inside - 1 );
							}
						} else {
							++$selected[ $top ]['depth'];
						}
					} elseif ( ! $closing && ! $self && ! isset( $void[ $name ] ) && ( $skip_classes || $skip_ids ) && 0 === $inside && self::matches_selector( $part, $skip_classes, $skip_ids ) ) {
						$selected[] = array(
							'name'  => $name,
							'depth' => 1,
						);
						++$inside;
					}

					if ( isset( $skip[ $name ] ) ) {
						if ( $closing ) {
							if ( ! empty( $depth[ $name ] ) ) {
								--$depth[ $name ];
								--$inside;
							}
						} elseif ( ! $self ) {
							$depth[ $name ] = ( $depth[ $name ] ?? 0 ) + 1;
							++$inside;
						}
					}
				}
				continue;
			}
			if ( $inside > 0 || ( $max_total > 0 && $total >= $max_total ) ) {
				continue;
			}
			$replaced = preg_replace_callback(
				$regex,
				static function ( array $match ) use ( &$counts, &$total, &$report, $map, $case_sensitive, $max_per_target, $max_total, $new_tab, $nofollow, $track, $extra_class, $title_template ): string {
					$id = $case_sensitive ? $match[0] : mb_strtolower( $match[0] );
					if ( ! isset( $map[ $id ] ) || ( $max_total > 0 && $total >= $max_total ) ) {
						return $match[0];
					}
					$rule = $map[ $id ];
					$url  = $rule['url'];
					if ( ( $counts[ $url ] ?? 0 ) >= $max_per_target ) {
						return $match[0];
					}
					$counts[ $url ] = ( $counts[ $url ] ?? 0 ) + 1;
					++$total;
					$report[ $rule['keyword'] ] = array(
						'url'   => $url,
						'count' => ( $report[ $rule['keyword'] ]['count'] ?? 0 ) + 1,
					);

					$rel = array();
					if ( $nofollow ) {
						$rel[] = 'nofollow';
					}
					if ( $new_tab ) {
						$rel[] = 'noopener';
						$rel[] = 'noreferrer';
					}
					$title = '' !== $title_template ? str_replace( '%s', html_entity_decode( $match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $title_template ) : '';
					return '<a href="' . esc_url( $url ) . '" class="' . esc_attr( trim( 'taxocsie-auto-link ' . $extra_class ) ) . '"'
						. ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' )
						. ( $rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '' )
						. ( $new_tab ? ' target="_blank"' : '' )
						. ( $track ? ' data-taxocsie-kw="' . esc_attr( $rule['keyword'] ) . '"' : '' )
						. '>' . $match[0] . '</a>';
				},
				$part
			);
			if ( null === $replaced ) {
				$failed = true;
				break;
			}
			$parts[ $index ] = $replaced;
		}

		if ( $failed ) {
			// The regular expression failed (for example on a huge keyword list). Show the original content.
			$report = array();
			return str_replace( array( self::MARK_START, self::MARK_END ), '', $html );
		}
		return str_replace( array( self::MARK_START, self::MARK_END ), '', implode( '', $parts ) );
	}

	/** Whether an opening tag has a class or id the site wants left unlinked. */
	private static function matches_selector( string $tag, array $classes, array $ids ): bool {
		if ( $classes && preg_match( '/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
			foreach ( preg_split( '/\s+/', trim( (string) ( '' !== ( $m[1] ?? '' ) ? $m[1] : ( $m[2] ?? '' ) ) ) ) ?: array() as $class ) {
				if ( isset( $classes[ $class ] ) ) {
					return true;
				}
			}
		}
		if ( $ids && preg_match( '/\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
			return isset( $ids[ trim( (string) ( '' !== ( $m[1] ?? '' ) ? $m[1] : ( $m[2] ?? '' ) ) ) ] );
		}
		return false;
	}

	/* -------------------------------------------------------
		Where the filters run
	------------------------------------------------------- */

	/**
	 * Per-post choice: "enabled" (link even if the post type is not selected), "disabled", or "default".
	 *
	 * @return string One of enabled, disabled, default.
	 */
	public static function post_status( int $post_id ): string {
		$status = get_post_meta( $post_id, self::META_STATUS, true );
		if ( 'disabled' === $status || get_post_meta( $post_id, self::META_OFF, true ) ) {
			return 'disabled';
		}
		return 'enabled' === $status ? 'enabled' : 'default';
	}

	/**
	 * Whether a post may receive links from a set on the current request.
	 *
	 * @param array<string, mixed> $settings Settings of one set.
	 */
	public static function is_eligible( \WP_Post $post, array $settings ): bool {
		$status = self::post_status( (int) $post->ID );
		if ( 'disabled' === $status || post_password_required( $post ) ) {
			return false;
		}
		if ( 'enabled' !== $status && ! in_array( $post->post_type, (array) $settings['post_types'], true ) ) {
			return false;
		}
		/**
		 * Filters whether Auto Links runs on a post.
		 *
		 * @param bool     $enabled Whether to link this post.
		 * @param \WP_Post $post    The post being displayed.
		 */
		return (bool) apply_filters( 'taxocsie_auto_links_enabled_for_post', true, $post );
	}

	/** The main post on its own page. */
	private static function is_main_post_view(): bool {
		return ! is_admin() && ! is_feed() && is_singular() && in_the_loop() && is_main_query();
	}

	/**
	 * Run every active set over some HTML, one after the other.
	 *
	 * @param string                                          $context content, excerpt, title or field.
	 * @param string                                          $field   Meta key when the context is "field".
	 * @param array<string, array{url:string,count:int}>|null $report  Receives what was linked.
	 */
	public static function apply_sets( string $html, \WP_Post $post, string $context, string $field = '', ?array &$report = null ): string {
		$report = array();
		foreach ( self::active_sets() as $set ) {
			if ( ( 'excerpt' === $context && empty( $set['in_excerpt'] ) )
				|| ( 'title' === $context && empty( $set['in_title'] ) )
				|| ( 'field' === $context && ! in_array( $field, (array) $set['custom_fields'], true ) )
				|| ! self::is_eligible( $post, $set ) ) {
				continue;
			}
			$set['current_url'] = (string) get_permalink( $post );
			$set_report         = array();
			$html               = self::link_html( $html, self::rules_for_post( $post, $set ), $set, $set_report );
			foreach ( $set_report as $keyword => $row ) {
				$report[ $keyword ] = array(
					'url'   => $row['url'],
					'count' => ( $report[ $keyword ]['count'] ?? 0 ) + $row['count'],
				);
			}
		}
		return $html;
	}

	/** Mark the blocks and shortcodes the site chose to keep unlinked, only while the main post is built. */
	public static function start_marking( $content ) {
		$post = self::is_main_post_view() ? get_post() : null;
		$plan = false;
		if ( $post instanceof \WP_Post ) {
			$blocks     = array();
			$shortcodes = array();
			foreach ( self::active_sets() as $set ) {
				if ( ( ! empty( $set['skip_blocks'] ) || ! empty( $set['skip_shortcodes'] ) ) && self::is_eligible( $post, $set ) ) {
					$blocks     = array_merge( $blocks, (array) $set['skip_blocks'] );
					$shortcodes = array_merge( $shortcodes, (array) $set['skip_shortcodes'] );
				}
			}
			if ( $blocks || $shortcodes ) {
				$plan = array(
					'blocks'     => array_values( array_unique( $blocks ) ),
					'shortcodes' => array_values( array_unique( $shortcodes ) ),
				);
			}
		}
		self::$marking[] = $plan;
		return $content;
	}

	public static function finish_marking( $content ) {
		array_pop( self::$marking );
		// Nothing should remain after link_html(), but never leave markers in the page.
		return is_string( $content ) && false !== strpos( $content, self::MARK_START ) ? str_replace( array( self::MARK_START, self::MARK_END ), '', $content ) : $content;
	}

	/**
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function mark_block( $html, $block ) {
		$plan = end( self::$marking );
		if ( ! is_string( $html ) || '' === $html || ! $plan ) {
			return $html;
		}
		$name = (string) ( $block['blockName'] ?? '' );
		if ( '' === $name ) {
			return $html;
		}
		foreach ( $plan['blocks'] as $skip ) {
			$skip = false === strpos( (string) $skip, '/' ) ? 'core/' . $skip : (string) $skip;
			if ( $skip === $name ) {
				return self::MARK_START . $html . self::MARK_END;
			}
		}
		return $html;
	}

	/** @param string $output Shortcode output. @param string $tag Shortcode name. */
	public static function mark_shortcode( $output, $tag ) {
		$plan = end( self::$marking );
		if ( ! is_string( $output ) || '' === $output || ! $plan ) {
			return $output;
		}
		return in_array( (string) $tag, $plan['shortcodes'], true ) ? self::MARK_START . $output . self::MARK_END : $output;
	}

	/** The_content filter: link the main post on its own page. */
	public static function filter_content( $content ) {
		if ( ! is_string( $content ) || '' === $content || ! self::is_main_post_view() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof \WP_Post || strlen( $content ) > self::CONTENT_LIMIT ) {
			return $content;
		}
		return self::apply_sets( $content, $post, 'content' );
	}

	/**
	 * Excerpts show in archives, search and related lists, so this does not need a single post page.
	 * A set only links them when "also link excerpts" is ticked.
	 *
	 * @param string        $excerpt Excerpt text.
	 * @param \WP_Post|null $post    Post the excerpt belongs to.
	 */
	public static function filter_excerpt( $excerpt, $post = null ) {
		if ( ! is_string( $excerpt ) || '' === $excerpt || is_admin() || is_feed() || ! $post instanceof \WP_Post || strlen( $excerpt ) > self::CONTENT_LIMIT ) {
			return $excerpt;
		}
		return self::apply_sets( $excerpt, $post, 'excerpt' );
	}

	/**
	 * The title of the main post, on its own page, when a set asks for it. Never in the page head,
	 * because a link inside the document title or a meta tag would break the page.
	 *
	 * @param string $title   Post title.
	 * @param int    $post_id Post ID.
	 */
	public static function filter_title( $title, $post_id = 0 ) {
		if ( ! is_string( $title ) || '' === $title || doing_action( 'wp_head' ) || ! self::is_main_post_view() || (int) get_the_ID() !== (int) $post_id ) {
			return $title;
		}
		$post = get_post( (int) $post_id );
		return $post instanceof \WP_Post ? self::apply_sets( $title, $post, 'title' ) : $title;
	}

	/**
	 * Text saved in a chosen custom field, on the main post's own page. Saved data is never changed.
	 *
	 * @param mixed  $value     Short-circuit value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether one value is asked for.
	 * @param string $meta_type Object type.
	 * @return mixed
	 */
	public static function filter_meta( $value, $object_id, $meta_key, $single, $meta_type = 'post' ) {
		if ( null !== $value || self::$in_meta || ! $single || 'post' !== $meta_type || ! is_string( $meta_key ) || '' === $meta_key
			|| is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $value;
		}
		$wanted = false;
		foreach ( self::active_sets() as $set ) {
			if ( in_array( $meta_key, (array) $set['custom_fields'], true ) ) {
				$wanted = true;
				break;
			}
		}
		if ( ! $wanted || ! self::is_main_post_view() || (int) get_the_ID() !== (int) $object_id ) {
			return $value;
		}
		self::$in_meta = true;
		$raw           = get_post_meta( (int) $object_id, $meta_key, true );
		self::$in_meta = false;
		// Only plain text and HTML. Skip structured data, and a value that is just a URL.
		if ( ! is_string( $raw ) || '' === trim( $raw ) || is_serialized( $raw ) || null !== json_decode( $raw ) || 1 === preg_match( '~^\s*https?://\S+\s*$~i', $raw ) ) {
			return $value;
		}
		$post = get_post( (int) $object_id );
		if ( ! $post instanceof \WP_Post ) {
			return $value;
		}
		$linked = self::apply_sets( $raw, $post, 'field', $meta_key );
		return $linked === $raw ? $value : $linked;
	}

	/**
	 * Rules for one post. With the "assigned" scope, only terms the post has (and custom keywords) apply.
	 *
	 * @param array<string, mixed> $settings Settings of one set.
	 * @return array<int, array{keyword:string,url:string,term_id:int,taxonomy:string}>
	 */
	public static function rules_for_post( \WP_Post $post, array $settings ): array {
		$rules = self::get_rules( $settings );
		if ( 'assigned' !== $settings['scope'] ) {
			return $rules;
		}
		$assigned = array();
		foreach ( (array) $settings['taxonomies'] as $taxonomy ) {
			$terms = get_the_terms( $post, (string) $taxonomy );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$assigned[ (int) $term->term_id ] = true;
				}
			}
		}
		return array_values(
			array_filter(
				$rules,
				static function ( array $rule ) use ( $assigned ): bool {
					return 0 === (int) $rule['term_id'] || isset( $assigned[ (int) $rule['term_id'] ] );
				}
			)
		);
	}

	/* -------------------------------------------------------
		Editor switch for one post
	------------------------------------------------------- */

	public static function add_meta_box(): void {
		// Every public type gets the switch, because a post can be set to always link even when its type is not selected.
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}
			add_meta_box( 'taxocsie-auto-links', __( 'Auto Links', 'taxonomy-csv-import-export' ), array( __CLASS__, 'render_meta_box' ), $post_type, 'side', 'low' );
		}
	}

	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_METABOX, '_taxocsie_auto_links_nonce' );
		$status = self::post_status( (int) $post->ID );
		?>
		<p>
			<label for="taxocsie-auto-links-status" class="screen-reader-text"><?php esc_html_e( 'Auto Links for this post', 'taxonomy-csv-import-export' ); ?></label>
			<select id="taxocsie-auto-links-status" name="taxocsie_auto_links_status" style="width:100%">
				<option value="default" <?php selected( $status, 'default' ); ?>><?php esc_html_e( 'Use the site settings', 'taxonomy-csv-import-export' ); ?></option>
				<option value="enabled" <?php selected( $status, 'enabled' ); ?>><?php esc_html_e( 'Always add links to this post', 'taxonomy-csv-import-export' ); ?></option>
				<option value="disabled" <?php selected( $status, 'disabled' ); ?>><?php esc_html_e( 'Never add links to this post', 'taxonomy-csv-import-export' ); ?></option>
			</select>
		</p>
		<?php
	}

	public static function save_meta_box( int $post_id, \WP_Post $post ): void {
		unset( $post );
		if ( ! isset( $_POST['_taxocsie_auto_links_nonce'] ) || ! is_scalar( $_POST['_taxocsie_auto_links_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['_taxocsie_auto_links_nonce'] ) ), self::NONCE_METABOX ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$status = isset( $_POST['taxocsie_auto_links_status'] ) && is_scalar( $_POST['taxocsie_auto_links_status'] ) ? sanitize_key( wp_unslash( (string) $_POST['taxocsie_auto_links_status'] ) ) : 'default';
		delete_post_meta( $post_id, self::META_OFF );
		if ( in_array( $status, array( 'enabled', 'disabled' ), true ) ) {
			update_post_meta( $post_id, self::META_STATUS, $status );
		} else {
			delete_post_meta( $post_id, self::META_STATUS );
		}
	}

	/* -------------------------------------------------------
		Settings page
	------------------------------------------------------- */

	public static function add_page(): void {
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'Auto Links', 'taxonomy-csv-import-export' ),
			__( 'Auto Links', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE,
			array( AutoLinksView::class, 'render' )
		);
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'Term Cloud', 'taxonomy-csv-import-export' ),
			__( 'Term Cloud', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE_CLOUD,
			array( AutoLinksView::class, 'render_cloud_page' )
		);
		add_submenu_page(
			TAXOCSIE_PLUGIN_SLUG,
			__( 'Related Posts', 'taxonomy-csv-import-export' ),
			__( 'Related Posts', 'taxonomy-csv-import-export' ),
			'manage_options',
			self::PAGE_RELATED,
			array( AutoLinksView::class, 'render_related_page' )
		);
	}

	/** Address of one of the three pages. */
	public static function url_for( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	public static function page_url( array $args = array() ): string {
		return self::url_for( self::PAGE, $args );
	}

	public static function enqueue( $hook ): void {
		$on_our_page = false;
		foreach ( array( self::PAGE, self::PAGE_CLOUD, self::PAGE_RELATED ) as $slug ) {
			if ( is_string( $hook ) && false !== strpos( $hook, $slug ) ) {
				$on_our_page = true;
			}
		}
		if ( ! $on_our_page ) {
			return;
		}
		$css = TAXOCSIE_ASSETS_DIR_PATH . '/css/auto-links.css';
		wp_enqueue_style( 'taxocsie-auto-links', TAXOCSIE_ASSETS_URI . '/css/auto-links.css', array(), is_readable( $css ) ? (string) filemtime( $css ) : TAXOCSIE_VERSION );
		$js = TAXOCSIE_ASSETS_DIR_PATH . '/js/auto-links.js';
		wp_enqueue_script( 'taxocsie-auto-links', TAXOCSIE_ASSETS_URI . '/js/auto-links.js', array(), is_readable( $js ) ? (string) filemtime( $js ) : TAXOCSIE_VERSION, true );
	}

	/** A set ID from a request, only if the set exists. */
	private static function requested_set(): string {
		$id = isset( $_POST['set'] ) && is_scalar( $_POST['set'] ) ? sanitize_key( wp_unslash( (string) $_POST['set'] ) ) : self::DEFAULT_SET; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by the caller.
		return isset( self::all_sets()[ $id ] ) ? $id : self::DEFAULT_SET;
	}

	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SAVE_ACTION );
		$set_id = self::requested_set();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cleaned in sanitize_settings().
		self::save_set( $set_id, self::sanitize_settings( wp_unslash( $_POST ) ) );
		wp_safe_redirect(
			self::page_url(
				array(
					'set'    => $set_id,
					'notice' => 'saved',
				)
			)
		);
		exit;
	}
}
