<?php
/**
 * Click counts for Auto Links. Off unless a set turns on "count clicks".
 *
 * Only a keyword, its URL, a total and the last click time are kept. No visitor data, no IP addresses,
 * no cookies. A click is accepted only for a link the site's own rules could have produced.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AutoLinksStats {

	public const OPTION       = 'taxocsie_auto_link_clicks';
	public const RESET_ACTION = 'taxocsie_reset_auto_link_clicks';

	private const LIMIT      = 300;
	private const PER_MINUTE = 300;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_' . self::RESET_ACTION, array( __CLASS__, 'handle_reset' ) );
	}

	/** Whether any active set counts clicks. */
	public static function is_tracking(): bool {
		foreach ( AutoLinks::active_sets() as $set ) {
			if ( ! empty( $set['track_clicks'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function enqueue(): void {
		if ( is_admin() || ! self::is_tracking() ) {
			return;
		}
		$file = TAXOCSIE_ASSETS_DIR_PATH . '/js/auto-links-click.js';
		wp_enqueue_script( 'taxocsie-auto-links-click', TAXOCSIE_ASSETS_URI . '/js/auto-links-click.js', array(), is_readable( $file ) ? (string) filemtime( $file ) : TAXOCSIE_VERSION, true );
		wp_localize_script( 'taxocsie-auto-links-click', 'taxocsieLinkClicks', array( 'url' => esc_url_raw( rest_url( 'taxocsie/v1/link-click' ) ) ) );
	}

	public static function register_route(): void {
		register_rest_route(
			'taxocsie/v1',
			'/link-click',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_click' ),
				// Public on purpose: visitors are not logged in. The request is checked against the site's own rules and rate limited.
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle_click( \WP_REST_Request $request ): \WP_REST_Response {
		$empty   = new \WP_REST_Response( null, 204 );
		$params  = $request->get_json_params();
		$keyword = is_array( $params ) && isset( $params['keyword'] ) && is_string( $params['keyword'] ) ? trim( $params['keyword'] ) : '';
		$url     = is_array( $params ) && isset( $params['url'] ) && is_string( $params['url'] ) ? trim( $params['url'] ) : '';
		if ( '' === $keyword || mb_strlen( $keyword ) > 100 || '' === $url || strlen( $url ) > 2000 || ! self::is_tracking() ) {
			return $empty;
		}
		$rule = AutoLinks::find_tracked_rule( $keyword, $url );
		if ( null === $rule || ! self::within_rate() ) {
			return $empty;
		}
		self::record( $rule['keyword'], $rule['url'] );
		return $empty;
	}

	/** At most PER_MINUTE counted clicks per minute for the whole site, so the endpoint cannot be used to flood the database. */
	private static function within_rate(): bool {
		$key   = 'taxocsie_al_clicks_' . floor( time() / 60 );
		$count = (int) get_transient( $key );
		if ( $count >= self::PER_MINUTE ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/** Add one click. Keeps the most clicked LIMIT links. */
	public static function record( string $keyword, string $url ): void {
		$data = self::all();
		$key  = md5( mb_strtolower( $keyword ) . '|' . esc_url_raw( $url ) );
		if ( isset( $data[ $key ] ) ) {
			$data[ $key ]['c'] = (int) $data[ $key ]['c'] + 1;
			$data[ $key ]['t'] = time();
		} else {
			$data[ $key ] = array(
				'k' => $keyword,
				'u' => esc_url_raw( $url ),
				'c' => 1,
				't' => time(),
			);
			if ( count( $data ) > self::LIMIT ) {
				uasort(
					$data,
					static function ( array $a, array $b ): int {
						return array( $b['c'], $b['t'] ) <=> array( $a['c'], $a['t'] );
					}
				);
				$data = array_slice( $data, 0, self::LIMIT, true );
			}
		}
		update_option( self::OPTION, $data, false );
	}

	/** @return array<string, array{k:string,u:string,c:int,t:int}> */
	public static function all(): array {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/** @return array<int, array{k:string,u:string,c:int,t:int}> Most clicked first. */
	public static function top( int $limit = 50 ): array {
		$rows = array_values( self::all() );
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return array( $b['c'], $b['t'] ) <=> array( $a['c'], $a['t'] );
			}
		);
		return array_slice( $rows, 0, $limit );
	}

	public static function handle_reset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'taxonomy-csv-import-export' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::RESET_ACTION );
		delete_option( self::OPTION );
		wp_safe_redirect(
			AutoLinks::page_url(
				array(
					'tab'    => 'check',
					'notice' => 'clicks_reset',
				)
			)
		);
		exit;
	}
}
